<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/condition-effects.php';

function ps_pen_paper_physics_conflict() {
	return new WP_Error( 'physics_conflict', __( 'Die Vorschau ist abgelaufen oder ein beteiligter Stand wurde geändert. Bitte berechne sie erneut. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
}

function ps_pen_paper_valid_physics_output_event( $event ) {
	$keys = array( 'version', 'kind', 'visibility', 'recipient_id', 'actor_name', 'object_id', 'before', 'after', 'fields', 'rules_revision', 'physics_output' );
	if ( isset( $event['id'] ) ) { $keys[] = 'id'; }
	$output = $event['physics_output'] ?? null;
	return array_keys( $event ) === $keys && in_array( $event['visibility'] ?? null, array( 'group', 'owner', 'gm' ), true ) &&
		is_int( $event['recipient_id'] ?? null ) &&
		( 'owner' === $event['visibility'] ? $event['recipient_id'] > 0 : 0 === $event['recipient_id'] ) &&
		array( 'revision' => 0 ) === ( $event['before'] ?? null ) && array( 'revision' => 0 ) === ( $event['after'] ?? null ) &&
		array() === ( $event['fields'] ?? null ) && is_array( $output ) && array( 'execution_id', 'text' ) === array_keys( $output ) &&
		is_string( $output['execution_id'] ) && wp_is_uuid( $output['execution_id'] ) &&
		is_string( $output['text'] ) && '' !== trim( $output['text'] ) && strlen( $output['text'] ) <= 60000 &&
		wp_check_invalid_utf8( $output['text'] ) === $output['text'] && false === strpos( $output['text'], "\0" );
}

function ps_pen_paper_write_program_output_events_locked( $scope, $result, $participants, $execution_id, &$event_ids ) {
	$results = isset( $result['global_runs'] )
		? array_merge( array_column( $result['global_runs'], 'result' ), array( $result['result'] ), array_column( $result['chain_runs'] ?? array(), 'result' ) )
		: array( $result );
	$rules = ps_pen_paper_get_rules( $scope->ID );
	if ( is_wp_error( $rules ) || ! isset( $rules['revision'] ) || ! is_int( $rules['revision'] ) ) { return ps_pen_paper_physics_conflict(); }
	foreach ( $results as $program_result ) {
		foreach ( $program_result['trace'] as $entry ) {
			if ( 'message' !== $entry['type'] ) { continue; }
			$audience = $entry['visibility'];
			$recipient = 0;
			$visibility = 'gm' === $audience ? 'gm' : 'group';
			if ( in_array( $audience, array( 'actor', 'target' ), true ) ) {
				$id = $participants[ $audience ] ?? 0;
				$post = ps_pen_paper_record_post( $id );
				$npc = $post && 'pspp_npc' === $post->post_type ? ps_pen_paper_get_npc( $scope, $id ) : null;
				$character = null === $npc ? ps_pen_paper_get_character( $scope, $id ) : null;
				if ( is_wp_error( $npc ) ) { return $npc; }
				if ( ! $character && ! $npc ) {
					return new WP_Error( 'physics_output_recipient_missing', __( 'Für die Nachricht fehlt die gewählte handelnde oder betroffene Figur. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
				}
				$recipient = $character ? (int) $character->post_author : 0;
				if ( $character && $recipient < 1 ) {
					return new WP_Error( 'physics_output_recipient_missing', __( 'Für die Nachricht fehlt ein gültiger Empfänger. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
				}
				$visibility = $npc ? 'gm' : 'owner';
			}
			$event = array( 'version' => 1, 'kind' => 'physics_output', 'visibility' => $visibility, 'recipient_id' => $recipient,
				'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $scope->ID,
				'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(),
				'rules_revision' => $rules['revision'],
				'physics_output' => array( 'execution_id' => $execution_id, 'text' => $entry['message'] ) );
			if ( ! ps_pen_paper_valid_physics_output_event( $event ) ) { return ps_pen_paper_physics_conflict(); }
			$record = ps_pen_paper_insert_record( 'pspp_event', (int) $scope->ID, array(
				'_pspp_event' => $event, '_pspp_visibility' => $visibility, '_pspp_recipient' => (string) $recipient,
				'_pspp_actor' => (string) get_current_user_id(),
			) );
			if ( is_wp_error( $record ) ) { return $record; }
			$event_ids[] = $record;
		}
	}
	return true;
}

function ps_pen_paper_physics_shared_sources( $universe_id, $character_ids ) {
	global $wpdb;
	$aliases = array();
	foreach ( $character_ids as $character_id ) {
		$needle = 's:9:"source_id";i:' . $character_id . ';';
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT p.ID, p.post_parent, p.post_status, m.meta_value FROM $wpdb->postmeta m INNER JOIN $wpdb->posts p ON p.ID=m.post_id
			WHERE p.post_type=%s AND p.post_parent<>%d AND m.meta_key=%s AND m.meta_value LIKE %s",
			'pspp_character', $universe_id, '_pspp_character', '%' . $wpdb->esc_like( $needle ) . '%'
		) );
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			return new WP_Error( 'physics_shared_check_failed', __( 'Gemeinsame Charakterbögen konnten nicht sicher geprüft werden. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
		}
		foreach ( $rows as $row ) {
			$state = maybe_unserialize( $row->meta_value );
			if ( ! is_array( $state ) || ! isset( $state['context']['mode'], $state['context']['source_id'] ) ) {
				return new WP_Error( 'physics_shared_check_failed', __( 'Eine Charakterverbindung ist beschädigt. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			if ( $state['context']['source_id'] !== $character_id || 'copy' === $state['context']['mode'] ) { continue; }
			$scope = ps_pen_paper_record_post( (int) $row->post_parent );
			$character = ps_pen_paper_record_post( (int) $row->ID );
			if ( 'shared' !== $state['context']['mode'] || ( $state['context']['universe_id'] ?? null ) !== $universe_id ||
				'private' !== $row->post_status || ! $scope || 'pspp_campaign' !== $scope->post_type || ! $character ) {
				return new WP_Error( 'physics_shared_check_failed', __( 'Eine gemeinsame Charakterverbindung ist beschädigt. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			$raw = ps_pen_paper_raw_character_state( (int) $row->ID );
			$resolved = ps_pen_paper_resolve_character_state( $scope, $character );
			if ( is_wp_error( $resolved ) && 'physics_receipt_unavailable' === $resolved->get_error_code() ) { return $resolved; }
			$gear = ps_pen_paper_gear_state( (int) $row->ID );
			if ( is_wp_error( $gear ) && 'physics_receipt_unavailable' === $gear->get_error_code() ) { return $gear; }
			$rules = ps_pen_paper_get_rules( (int) $scope->ID );
			$epoch = ps_pen_paper_scope_epoch( (int) $scope->ID );
			if ( is_wp_error( $epoch ) ) { return $epoch; }
			if ( is_wp_error( $raw ) || is_wp_error( $resolved ) || is_wp_error( $gear ) || ! is_array( $rules ) ||
				null !== $raw['pending'] || ! $resolved['active'] ) {
				return new WP_Error( 'physics_shared_check_failed', __( 'Ein verbundener Kampagnenbogen ist nicht verwendbar. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			$aliases[ (int) $row->ID ] = array( 'scope_id' => (int) $scope->ID, 'epoch' => $epoch,
				'raw' => $raw, 'resolved' => $resolved, 'gear' => $gear, 'rules' => $rules );
		}
	}
	ksort( $aliases, SORT_NUMERIC );
	return $aliases;
}

function ps_pen_paper_valid_physics_execution_event( $event, &$resource_error = null ) {
	if ( ! is_array( $event ) || 'gm' !== ( $event['visibility'] ?? null ) || 0 !== ( $event['recipient_id'] ?? null ) ||
		array( 'revision' => 0 ) !== ( $event['before'] ?? null ) || array( 'revision' => 0 ) !== ( $event['after'] ?? null ) ||
		array() !== ( $event['fields'] ?? null ) || ! isset( $event['physics'] ) || ! is_array( $event['physics'] ) ) { return false; }
	$data = $event['physics'];
	if ( ! in_array( $data['version'] ?? null, array( 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16 ), true ) ||
		( $event['rules_revision'] ?? null ) !== ( $data['rules']['revision'] ?? null ) ) { return false; }
	if ( 16 === $data['version'] ) { return ps_pen_paper_valid_physics_target_receipt( $data, $resource_error ); }
	return 2 === $data['version'] ? ps_pen_paper_valid_program_execution_receipt( $data, null, null, array(), array(), array(), true, $resource_error ) :
		ps_pen_paper_valid_program_sequence_receipt( $data, null, $resource_error );
}

function ps_pen_paper_valid_program_execution_receipt( $data, $event = null, $event_tags = null, $facts = array(), $symbols = array(), $catalogue_bounds = array(), $legacy_implicit_sum = true, &$resource_error = null ) {
	if ( ! is_array( $data ) || array( 'version', 'id', 'program_id', 'rules', 'bounds', 'result' ) !== array_keys( $data ) ||
		2 !== $data['version'] || ! is_string( $data['id'] ) || ! wp_is_uuid( $data['id'] ) ||
		! is_string( $data['program_id'] ) || ! wp_is_uuid( $data['program_id'] ) ||
		! ps_pen_paper_valid_rules_document( $data['rules'] ) || ! is_array( $data['bounds'] ) || ! is_array( $data['result'] ) ||
		array( 'program', 'macros', 'facts', 'before', 'value', 'state', 'trace' ) !== array_keys( $data['result'] ) ||
		$facts !== $data['result']['facts'] || ! is_array( $data['result']['before'] ) || ! is_array( $data['result']['state'] ) ||
		array_keys( $data['bounds'] ) !== array_keys( $data['result']['before'] ) ||
		array_keys( $data['bounds'] ) !== array_keys( $data['result']['state'] ) ||
		! is_array( $data['result']['trace'] ) || array_values( $data['result']['trace'] ) !== $data['result']['trace'] ) { return false; }
	$fields = array_column( $data['rules']['fields'], null, 'id' );
	foreach ( $data['bounds'] as $key => $range ) {
		if ( ! is_string( $key ) ) { return false; }
		$parts = explode( ':', $key, 2 );
		$field = $fields[ $parts[1] ?? '' ] ?? null;
		if ( isset( $catalogue_bounds[ $key ] ) ) {
			$expected_range = 'actor:inventory:action_item:amount' === $key
				? array( 'min' => 0, 'max' => 1 ) : array( 'min' => -1000000, 'max' => 1000000 );
			if ( $range !== $expected_range ) { return false; }
		} elseif ( 2 !== count( $parts ) || ! in_array( $parts[0], array( 'actor', 'target' ), true ) || ! $field ||
			! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ||
			! is_array( $range ) || array( 'min', 'max' ) !== array_keys( $range ) || $range['min'] !== $field['min'] ||
			! is_int( $range['max'] ) || $range['max'] < $range['min'] || $range['max'] > $field['max'] ||
			( 'resource' !== $field['type'] && $range['max'] !== $field['max'] ) ) { return false; }
		foreach ( array( $data['result']['before'][ $key ], $data['result']['state'][ $key ] ) as $value ) {
			if ( ! is_int( $value ) || $value < $range['min'] || $value > $range['max'] ) { return false; }
		}
	}
	$rolls = array();
	foreach ( $data['result']['trace'] as $entry ) {
		if ( ! is_array( $entry ) || ! isset( $entry['type'] ) ) { return false; }
		if ( 'effect' === $entry['type'] ) {
			if ( ! is_string( $entry['target'] ?? null ) ) { return false; }
			$range = $data['bounds'][ $entry['target'] ] ?? null;
			if ( ! $range || ! is_int( $entry['after'] ?? null ) || $entry['after'] < $range['min'] || $entry['after'] > $range['max'] ) { return false; }
		}
		if ( 'roll' === $entry['type'] ) {
			if ( ! isset( $entry['roll'] ) ) { return false; }
			$rolls[] = $entry['roll'];
		}
	}
	$seconds = (int) ini_get( 'max_execution_time' );
	$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
	$result = ps_pen_paper_physics_program_preview( $data['result']['program'], $data['result']['macros'],
		$data['result']['facts'], $data['result']['before'], $data['rules']['dice'], $data['program_id'], $deadline, $rolls,
		count( $data['result']['trace'] ), $event, $event_tags, ps_pen_paper_allowed_dice_mechanics( $data['rules'] ), $legacy_implicit_sum, $symbols );
	if ( is_wp_error( $result ) && in_array( $result->get_error_data()['reason'] ?? null, array( 'time_limit', 'memory_limit' ), true ) ) { $resource_error = $result; }
	return ! is_wp_error( $result ) && $result === $data['result'];
}

function ps_pen_paper_valid_program_sequence_receipt( $data, $runtime_context = null, &$resource_error = null ) {
	if ( is_array( $data ) && in_array( $data['version'] ?? null, array( 12, 13, 14, 15 ), true ) ) {
		if ( array( 'base_version', 'runtime_context' ) !== array_slice( array_keys( $data ), -2 ) ||
			! in_array( $data['base_version'], array( 6, 7, 8, 9, 10, 11 ), true ) ||
			! is_array( $data['runtime_context'] ) ||
			( 15 === $data['version'] ) !== array_key_exists( 'adventure_ref', $data['runtime_context'] ) ) { return false; }
		if ( array_key_exists( 'action', $data['runtime_context'] ) ) {
			if ( ! in_array( $data['version'], array( 13, 14 ), true ) ) { return false; }
			$action = $data['runtime_context']['action'] ?? null;
			if ( ! ps_pen_paper_physics_program_action_context_valid( $action ) || ! isset( $action['item'] ) ) { return false; }
			if ( in_array( 'actor:inventory:action_item:amount', $data['runtime_context']['keys'] ?? array(), true ) &&
				! isset( $data['sequence']['event']['item_id'] ) ) { return false; }
			$event = ps_pen_paper_physics_program_action_event( $action );
			if ( ! isset( $data['sequence']['event']['item_id'] ) ) { unset( $event['item_id'] ); }
			if ( is_wp_error( $event ) || $event !== ( $data['sequence']['event'] ?? null ) ) { return false; }
		} elseif ( 13 === $data['version'] ) { return false; }
		$snapshot = $data['runtime_context']; $data['version'] = $data['base_version'];
		unset( $data['base_version'], $data['runtime_context'] );
		return ps_pen_paper_valid_program_sequence_receipt( $data, $snapshot, $resource_error );
	}
	$keys = array( 'version', 'id', 'program_id', 'rules', 'bounds', 'result', 'programs', 'triggers', 'sequence' );
	if ( is_array( $data ) && in_array( $data['version'] ?? null, array( 4, 5, 6, 7, 8, 9, 10, 11 ), true ) ) { $keys[] = 'catalogue_sources'; }
	if ( is_array( $data ) && in_array( $data['version'] ?? null, array( 5, 6, 7, 8, 9, 10, 11 ), true ) ) { $keys[] = 'symbols'; }
	if ( ( $data['version'] ?? null ) === 9 || ( in_array( $data['version'] ?? null, array( 10, 11 ), true ) && array_key_exists( 'time_snapshot', $data ) ) ) { $keys[] = 'time_snapshot'; }
	$has_chain = in_array( $data['version'] ?? null, array( 8, 10 ), true ) || ( in_array( $data['version'] ?? null, array( 9, 11 ), true ) && isset( $data['sequence']['chain_runs'] ) );
	$sequence_keys = $has_chain
		? array( 'event', 'event_tags', 'global_runs', 'result', 'chain_runs', 'final_state' )
		: array( 'event', 'event_tags', 'global_runs', 'result' );
	if ( ! is_array( $data ) || $keys !== array_keys( $data ) ||
		! in_array( $data['version'], array( 3, 4, 5, 6, 7, 8, 9, 10, 11 ), true ) || ! is_string( $data['id'] ) || ! wp_is_uuid( $data['id'] ) ||
		! is_string( $data['program_id'] ) || ! wp_is_uuid( $data['program_id'] ) ||
		! is_array( $data['programs'] ) || ! is_array( $data['triggers'] ) || ! is_array( $data['sequence'] ) ||
		$sequence_keys !== array_keys( $data['sequence'] ) ||
		! is_array( $data['sequence']['global_runs'] ) ||
		array_values( $data['sequence']['global_runs'] ) !== $data['sequence']['global_runs'] ||
		( $has_chain && ( ! is_array( $data['sequence']['chain_runs'] ) ||
			array_values( $data['sequence']['chain_runs'] ) !== $data['sequence']['chain_runs'] ||
			count( $data['sequence']['chain_runs'] ) > 100 ||
			! is_array( $data['sequence']['final_state'] ) ) ) ||
		$data['result'] !== $data['sequence']['result'] ||
		( $data['programs'][ $data['program_id'] ] ?? null ) !== ( $data['result']['program'] ?? null ) ||
		! ps_pen_paper_physics_program_event_valid( $data['sequence']['event'], $data['sequence']['event_tags'] ) ) { return false; }
	$facts = array();
	$symbols = in_array( $data['version'], array( 5, 6, 7, 8, 9, 10, 11 ), true ) ? $data['symbols'] : array();
	$selected = null;
	if ( in_array( $data['version'], array( 6, 7, 8, 9, 10, 11 ), true ) ) {
		$selected = ps_pen_paper_physics_program_event_selection( $data['result']['program'], $data['programs'], $data['triggers'],
			$data['sequence']['event_tags'], $data['sequence']['event'], $data['program_id'] );
		if ( is_wp_error( $selected ) ) { return false; }
		$relevant = ps_pen_paper_physics_program_event_relevant( $data['result']['program'], $data['programs'], $selected, $data['program_id'] );
		if ( is_wp_error( $relevant ) ) { return false; }
		if ( $has_chain || in_array( $data['version'], array( 9, 11 ), true ) ) {
			$chain = ps_pen_paper_physics_program_chain_relevant( $data['result']['program'], $data['programs'], $selected, $symbols, $data['program_id'] );
			if ( is_wp_error( $chain ) || $has_chain !== ( count( $chain['selected'] ) > count( $selected ) ) ) { return false; }
			$selected = $chain['selected']; $relevant = $chain['relevant'];
			if ( 11 !== $data['version'] && ( ( 10 === $data['version'] ) !== ( $has_chain && ps_pen_paper_physics_program_has_group_watchers( $selected, $symbols, $relevant ) ) ) ) { return false; }
		}
		if ( ( 11 === $data['version'] ) !== ps_pen_paper_physics_program_has_group_effects( $data['result']['program'], $relevant ) ) { return false; }
	}
	if ( in_array( $data['version'], array( 5, 6, 7, 8, 9, 10, 11 ), true ) ) {
		$snapshot = ps_pen_paper_physics_program_symbol_snapshot( $data['result']['program'], 5 === $data['version'] ? $data['programs'] : $relevant, $symbols );
		if ( is_wp_error( $snapshot ) || $snapshot !== $symbols ) { return false; }
	}
	$catalogue_bounds = array();
	if ( in_array( $data['version'], array( 4, 5, 6, 7, 8, 9, 10, 11 ), true ) ) {
		if ( ! ps_pen_paper_physics_program_valid( $data['result']['program'] ?? null ) ||
			! ps_pen_paper_physics_programs_valid( $data['programs'] ) ) { return false; }
		$source_keys = ps_pen_paper_physics_program_catalogue_keys( $data['result']['program'], $data['programs'], $data['triggers'],
			$data['program_id'], 'program_execution' !== $data['sequence']['event']['event'], $symbols, $selected );
		if ( is_wp_error( $source_keys ) || ( 4 === $data['version'] && ! $source_keys ) ) { return false; }
		$targets = array();
		if ( in_array( $data['version'], array( 7, 8, 9, 10, 11 ), true ) ) {
			$targets = ps_pen_paper_physics_program_catalogue_targets( $data['result']['program'], $relevant, $symbols );
			if ( is_wp_error( $targets ) ) { return false; }
			$source_keys = array_values( array_unique( array_merge( $source_keys, $targets ) ) );
			sort( $source_keys, SORT_STRING );
		}
		$facts = ps_pen_paper_physics_program_catalogue_facts( $source_keys, $data['catalogue_sources'] );
		if ( is_wp_error( $facts ) ) { return false; }
		if ( 11 === $data['version'] && ! ps_pen_paper_physics_program_group_sources_valid( $data['result']['program'], $relevant, $symbols, $data['catalogue_sources'] ) ) { return false; }
		if ( in_array( $data['version'], array( 7, 8, 9, 10, 11 ), true ) ) {
			$first = $data['sequence']['global_runs'] ? ( $data['sequence']['global_runs'][0]['result'] ?? null ) : $data['result'];
			if ( ! is_array( $first ) || ! is_array( $first['before'] ?? null ) ) { return false; }
			foreach ( $targets as $key ) {
				if ( ! isset( $facts[ $key ] ) || ! is_int( $facts[ $key ] ) ) { continue; }
				if ( ( $first['before'][ $key ] ?? null ) !== $facts[ $key ] ) { return false; }
				$catalogue_bounds[ $key ] = true;
				unset( $facts[ $key ] );
			}
		}
	}
	$first = $data['sequence']['global_runs'] ? ( $data['sequence']['global_runs'][0]['result'] ?? null ) : $data['result'];
	if ( ! is_array( $first ) || ! is_array( $first['facts'] ?? null ) ||
		! ps_pen_paper_valid_rules_document( $data['rules'] ?? null ) || ! is_array( $data['bounds'] ?? null ) ) { return false; }
	$facts = array_merge( $facts, ps_pen_paper_physics_program_resource_facts( $data['rules'], $data['bounds'], $first['facts'] ) );
	if ( 9 === $data['version'] || ( in_array( $data['version'], array( 10, 11 ), true ) && isset( $data['time_snapshot'] ) ) ) {
		$time_keys = ps_pen_paper_physics_program_time_keys( $data['result']['program'], $relevant, $symbols );
		if ( ! $time_keys || ( $data['time_snapshot']['keys'] ?? null ) !== $time_keys ) { return false; }
		$time_facts = ps_pen_paper_universe_time_facts( $data['time_snapshot'] );
		if ( is_wp_error( $time_facts ) ) { return false; }
		if ( 'time_reached' === $data['sequence']['event']['event'] ) {
			$time = ps_pen_paper_universe_time_read( $data['time_snapshot']['clock'], $data['time_snapshot']['at'] );
			if ( is_wp_error( $time ) || $time['tick'] !== (int) $data['sequence']['event']['properties']['at'] ) { return false; }
		}
		$facts = array_merge( $facts, $time_facts );
	}
	if ( null !== $runtime_context ) {
		$runtime_keys = ps_pen_paper_physics_context_keys( $data['result']['program'], $relevant, $symbols );
		if ( ( ! $runtime_keys && ! isset( $runtime_context['action'] ) && ! isset( $runtime_context['adventure_ref'] ) ) ||
			( $runtime_context['keys'] ?? null ) !== $runtime_keys ) { return false; }
		$runtime_facts = ps_pen_paper_physics_context_facts( $runtime_context, $data['rules'] );
		if ( is_wp_error( $runtime_facts ) ) { return false; }
		foreach ( ps_pen_paper_physics_context_effect_targets( $data['result']['program'], $relevant, $symbols ) as $key ) {
			if ( isset( $runtime_facts[ $key ] ) && is_int( $runtime_facts[ $key ] ) ) {
				if ( ( $first['before'][ $key ] ?? null ) !== $runtime_facts[ $key ] ) { return false; }
				$catalogue_bounds[ $key ] = true;
				unset( $runtime_facts[ $key ] );
			}
		}
		$facts = array_merge( $facts, $runtime_facts );
	}
	$runs = $data['sequence']['global_runs'];
	foreach ( $runs as $run ) {
		if ( ! is_array( $run ) || ! is_string( $run['id'] ?? null ) || ! is_array( $run['result'] ?? null ) ||
			! ps_pen_paper_valid_program_execution_receipt( array( 'version' => 2, 'id' => $data['id'], 'program_id' => $run['id'],
				'rules' => $data['rules'], 'bounds' => $data['bounds'], 'result' => $run['result'] ),
				$data['sequence']['event'], $data['sequence']['event_tags'], $facts, $symbols, $catalogue_bounds, ! in_array( $data['version'], array( 8, 9, 10, 11 ), true ), $resource_error ) ) { return false; }
	}
	if ( ! ps_pen_paper_valid_program_execution_receipt( array( 'version' => 2, 'id' => $data['id'], 'program_id' => $data['program_id'],
		'rules' => $data['rules'], 'bounds' => $data['bounds'], 'result' => $data['result'] ),
		$data['sequence']['event'], $data['sequence']['event_tags'], $facts, $symbols, $catalogue_bounds, ! in_array( $data['version'], array( 8, 9, 10, 11 ), true ), $resource_error ) ) { return false; }
	foreach ( $data['sequence']['chain_runs'] ?? array() as $run ) {
		if ( ! is_array( $run ) || ! is_string( $run['id'] ?? null ) || ! is_array( $run['result'] ?? null ) ||
			! ps_pen_paper_valid_program_execution_receipt( array( 'version' => 2, 'id' => $data['id'], 'program_id' => $run['id'],
				'rules' => $data['rules'], 'bounds' => $data['bounds'], 'result' => $run['result'] ),
				$run['event'] ?? null, $data['sequence']['event_tags'], $facts, $symbols, $catalogue_bounds, false, $resource_error ) ) { return false; }
	}
	$first = $runs ? $runs[0]['result'] : $data['result'];
	$seconds = (int) ini_get( 'max_execution_time' );
	$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
	$replay = ps_pen_paper_physics_program_event_replay( $data['result']['program'], $data['programs'], $data['triggers'],
		$data['sequence']['event_tags'], $data['sequence']['event'], $first['facts'], $first['before'], $data['rules']['dice'],
		$data['program_id'], $data['sequence'], $deadline, ps_pen_paper_allowed_dice_mechanics( $data['rules'] ), ! in_array( $data['version'], array( 8, 9, 10, 11 ), true ), $symbols, $data['catalogue_sources'] ?? array() );
	if ( is_wp_error( $replay ) && in_array( $replay->get_error_data()['reason'] ?? null, array( 'time_limit', 'memory_limit' ), true ) ) { $resource_error = $replay; }
	return ! is_wp_error( $replay );
}

function ps_pen_paper_validate_program_result_type( $result, $result_type ) {
	if ( ! is_array( $result ) || ! array_key_exists( 'value', $result ) || ! is_array( $result['trace'] ?? null ) ||
		! in_array( $result_type, array( 'any', 'number', 'text', 'boolean' ), true ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der erwartete Ergebnistyp ist ungültig.', 'ps-pen-paper' ) );
	}
	if ( 'any' !== $result_type ) {
		$value = $result['value'];
		$matches = ( 'number' === $result_type && is_int( $value ) ) ||
			( 'text' === $result_type && is_string( $value ) ) || ( 'boolean' === $result_type && is_bool( $value ) );
		if ( ! $matches ) {
			$labels = array( 'number' => __( 'eine Zahl', 'ps-pen-paper' ), 'text' => __( 'einen Text oder Tag', 'ps-pen-paper' ),
				'boolean' => __( 'Ja oder Nein', 'ps-pen-paper' ) );
			$trace = $result['trace'];
			$last = $trace ? end( $trace ) : null;
			return ps_pen_paper_physics_program_step_error( $last['path'] ?? 'root', sprintf(
				__( 'Das Endergebnis der Regelkette muss %s sein. Es wurde nichts übernommen.', 'ps-pen-paper' ), $labels[ $result_type ]
			) );
		}
	}
	return true;
}

function ps_pen_paper_physics_catalogue_numeric_value( $type, $state, $field, $label ) {
	$value = null;
	if ( 'item' === $type && 'property' === $field ) {
		$value = $state['item']['properties'][ $label ] ?? null;
	} elseif ( 'npc' === $type && in_array( $field, array( 'property', 'value' ), true ) ) {
		$fields = 'value' === $field ? ps_pen_paper_npc_effective_values( $state['npc'] ) : $state['npc']['properties'];
		if ( is_wp_error( $fields ) ) { return $fields; }
		foreach ( $fields as $entry ) {
			if ( $entry['label'] === $label ) { $value = $entry['value']; break; }
		}
	}
	if ( 'property' === $field && is_string( $value ) &&
		preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) && abs( (int) $value ) <= 1000000 ) { $value = (int) $value; }
	if ( ! is_int( $value ) || abs( $value ) > 1000000 ) {
		return ps_pen_paper_physics_program_error( __( 'Ein numerisches Vorlagenziel ist nicht mehr verfügbar. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
	}
	return $value;
}

function ps_pen_paper_physics_catalogue_set_numeric_value( $type, $state, $field, $label, $before, $after ) {
	$current = ps_pen_paper_physics_catalogue_numeric_value( $type, $state, $field, $label );
	if ( is_wp_error( $current ) ) { return $current; }
	if ( ! is_int( $before ) || ! is_int( $after ) || $current !== $before || abs( $after ) > 1000000 ) {
		return ps_pen_paper_physics_conflict();
	}
	if ( 'item' === $type ) {
		$state['item']['properties'][ $label ] = (string) $after;
	} elseif ( 'property' === $field ) {
		foreach ( $state['npc']['properties'] as &$entry ) {
			if ( $entry['label'] === $label ) { $entry['value'] = (string) $after; break; }
		}
		unset( $entry );
	} else {
		$npc = &$state['npc'];
		if ( isset( $npc['level'] ) ) {
			$step_index = null;
			foreach ( $npc['level_steps'] ?? array() as $index => $step ) {
				if ( $step['label'] === $label && $step['level'] === $npc['level'] ) { $step_index = $index; break; }
			}
			if ( null === $step_index ) {
				if ( ! isset( $npc['level_steps'] ) ) { $npc['level_steps'] = array(); }
				$npc['level_steps'][] = array( 'level' => $npc['level'], 'label' => $label, 'value' => $after );
			} else {
				$npc['level_steps'][ $step_index ]['value'] = $after;
			}
		} else {
			foreach ( $npc['values'] as &$entry ) {
				if ( $entry['label'] === $label ) { $entry['value'] = $after; break; }
			}
			unset( $entry );
		}
		unset( $npc );
	}
	$valid = 'item' === $type ? ps_pen_paper_valid_item_state( $state ) : ps_pen_paper_valid_npc_state( $state );
	if ( ! $valid ) {
		return ps_pen_paper_physics_program_error( __( 'Die Wirkung würde einen ungültigen Vorlagenstand erzeugen. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
	}
	$result = ps_pen_paper_physics_catalogue_numeric_value( $type, $state, $field, $label );
	if ( is_wp_error( $result ) ) { return $result; }
	return $result === $after ? $state : ps_pen_paper_physics_conflict();
}

function ps_pen_paper_physics_plan_catalogue_effects( $universe, $index, $sources, $operations, $internal = false ) {
	$plans = array();
	foreach ( $operations as $operation ) {
		$parts = explode( ':', $operation['target'], 4 );
		if ( 4 !== count( $parts ) || ! in_array( $parts[0], array( 'item', 'npc' ), true ) ||
			! wp_is_uuid( $parts[1] ) || ! in_array( $parts[2], array( 'property', 'value' ), true ) ) { continue; }
		$type = $parts[0]; $group = 'item' === $type ? 'items' : 'npcs'; $id = null;
		foreach ( $index[ $group ] as $candidate_id => $entry ) {
			if ( $entry['entry_tag'] !== $parts[1] ) { continue; }
			if ( null !== $id || ( $sources[ $group ][ $parts[1] ] ?? null ) !== $entry ) { return ps_pen_paper_physics_conflict(); }
			$id = (int) $candidate_id;
		}
		if ( ! $id ) { return ps_pen_paper_physics_conflict(); }
		if ( ! isset( $plans[ $id ] ) ) {
			$before = 'item' === $type ? ps_pen_paper_get_item( $universe, $id ) : ps_pen_paper_get_npc( $universe, $id, null, $internal );
			if ( is_wp_error( $before ) ) { return $before; }
			if ( $before['revision'] !== $sources[ $group ][ $parts[1] ]['revision'] ||
				( 'npc' === $type && 'template' !== $before['status'] ) ||
				( $before[ $type ]['entry_tag'] ?? null ) !== $parts[1] ) { return ps_pen_paper_physics_conflict(); }
			$plans[ $id ] = array( 'type' => $type, 'before' => $before, 'after' => $before );
		}
		if ( $plans[ $id ]['type'] !== $type ) { return ps_pen_paper_physics_conflict(); }
		if ( 'none' !== $operation['instance_propagation'] ) {
			return ps_pen_paper_physics_program_error( __( 'Die gewählte Weitergabe an bestehende Exemplare kann noch nicht verbindlich ausgeführt werden. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
		}
		$after = ps_pen_paper_physics_catalogue_set_numeric_value( $type, $plans[ $id ]['after'],
			$parts[2], $parts[3], $operation['before'], $operation['after'] );
		if ( is_wp_error( $after ) ) { return $after; }
		$plans[ $id ]['after'] = $after;
	}
	foreach ( $plans as &$plan ) { $plan['after']['revision']++; }
	unset( $plan );
	ksort( $plans, SORT_NUMERIC );
	return $plans;
}

function ps_pen_paper_write_physics_catalogue_locked( $universe_id, $rules, $plans, $token, &$event_ids ) {
	foreach ( $plans as $id => $plan ) {
		$item = 'item' === $plan['type'];
		try {
			$written = ps_pen_paper_write_document_event( $universe_id, $id, $item ? '_pspp_item' : '_pspp_npc',
				$plan['before'], $plan['after'], array(
					'kind' => $item ? 'item_saved' : 'npc_saved', 'visibility' => 'gm', 'recipient_id' => 0,
					'fields' => array(), 'rules_revision' => $item ? $rules['revision'] : 0,
					'physics_execution_id' => $token,
				), false );
		} finally {
			clean_post_cache( $id );
		}
		if ( is_wp_error( $written ) ) { return $written; }
		$event_ids[] = $written;
	}
	return true;
}

function ps_pen_paper_prepare_program_character_execution( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $result_type = null, $scheduled = null, $campaign_id = 0, $editor_scope = null, $map_tokens = null, $action = null, $intent_id = null, $selection = null ) {
	$intent = null;
	if ( null !== $intent_id ) {
		$campaign = $campaign_id ? ps_pen_paper_get_campaign( $campaign_id ) : null;
		if ( ! $campaign || null !== $scheduled ) { return ps_pen_paper_physics_conflict(); }
		$intent = ps_pen_paper_table_action_prepare( $campaign, $intent_id, $participants );
		if ( is_wp_error( $intent ) ) { return $intent; }
		if ( $intent['action'] !== $action ) { return ps_pen_paper_physics_conflict(); }
	}
	$details = ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, true, null, null, null, $scheduled, $campaign_id, $editor_scope, $map_tokens, $action );
	if ( is_wp_error( $details ) ) { return $details; }
	if ( null !== $result_type ) {
		$valid = ps_pen_paper_validate_program_result_type( $details['result'], $result_type );
		if ( is_wp_error( $valid ) ) { return $valid; }
	}
	$token = wp_generate_uuid4();
	$preview = array( 'user_id' => get_current_user_id(), 'universe_id' => $universe_id, 'expires' => time() + 5 * MINUTE_IN_SECONDS,
		'program_id' => $program_id, 'program' => $program, 'revision' => $revision, 'epoch' => $epoch, 'participants' => $participants, 'details' => $details,
		'result_type' => $result_type, 'scheduled' => $scheduled, 'action' => $action );
	if ( null !== $map_tokens ) { $preview['map_tokens'] = $map_tokens; }
	if ( null !== $intent ) { $preview['intent'] = $intent; }
	if ( null !== $selection ) {
		if ( ! $campaign_id || null === $scheduled || ! is_array( $selection ) ||
			( $selection['actor'] ?? null ) !== $participants['actor'] ||
			( $selection['target'] ?? null ) !== $participants['target'] ||
			! is_string( $selection['rule_id'] ?? null ) || ! wp_is_uuid( $selection['rule_id'] ) ||
			! is_array( $selection['previews'] ?? null ) || ! $selection['previews'] ) {
			return ps_pen_paper_physics_conflict();
		}
		$preview['selection'] = $selection;
	}
	if ( $campaign_id ) { $preview['campaign_id'] = $campaign_id; $preview['editor_scope'] = $editor_scope; }
	if ( ! set_transient( 'pspp_program_preview_' . $token, $preview, 5 * MINUTE_IN_SECONDS ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die verbindliche Vorschau konnte nicht gespeichert werden. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
	}
	return array( 'result' => $details['sequence'] ?? $details['result'], 'token' => $token );
}

function ps_pen_paper_execute_program_character_preview( $universe_id, $token, $program, $participants, $deadline, $expected_program_id = null, $result_type = null, $campaign_id = 0, $editor_scope = null, $map_tokens = null, $action = null, $intent_id = null ) {
	global $wpdb;
	if ( ! is_int( $universe_id ) || ! is_string( $token ) || ! wp_is_uuid( $token ) ||
		! ps_pen_paper_physics_program_valid( $program ) || ! is_array( $participants ) ||
		( null !== $expected_program_id && ( ! is_string( $expected_program_id ) || ! wp_is_uuid( $expected_program_id ) ) ) ) { return ps_pen_paper_physics_conflict(); }
	$preview = get_transient( 'pspp_program_preview_' . $token );
	if ( ! is_array( $preview ) || ( $preview['user_id'] ?? null ) !== get_current_user_id() ||
		( $preview['universe_id'] ?? null ) !== $universe_id || ! is_int( $preview['expires'] ?? null ) || $preview['expires'] < time() ||
		( $preview['participants'] ?? null ) !== $participants || ( $preview['program'] ?? null ) !== $program ||
		! is_array( $preview['details']['states'] ?? null ) || ! is_array( $preview['details']['aliases'] ?? null ) ||
		! is_string( $preview['program_id'] ?? null ) || ! wp_is_uuid( $preview['program_id'] ) ||
		( null !== $expected_program_id && $preview['program_id'] !== $expected_program_id ) ||
		( $preview['result_type'] ?? null ) !== $result_type ||
		( $preview['action'] ?? null ) !== $action ||
		( $preview['intent']['request']['id'] ?? null ) !== $intent_id ||
		( $preview['map_tokens'] ?? null ) !== $map_tokens ||
		( $preview['campaign_id'] ?? 0 ) !== $campaign_id || ( $preview['editor_scope'] ?? null ) !== $editor_scope ||
		! is_string( $preview['revision'] ?? null ) || ! is_string( $preview['epoch'] ?? null ) ) { return ps_pen_paper_physics_conflict(); }
	$universe = ps_pen_paper_get_universe( $universe_id );
	$editor = $campaign_id ? ps_pen_paper_physics_editor_context( $campaign_id, $editor_scope ) : null;
	if ( is_wp_error( $editor ) ) { return $editor; }
	if ( ! $universe || ( $editor ? (int) $editor['universe']->ID !== $universe_id : ! ps_pen_paper_can_manage_universe( $universe ) ) ) { return ps_pen_paper_physics_conflict(); }
	$scope = $editor ? $editor['campaign'] : $universe;
	if ( isset( $preview['intent'] ) ) {
		$intent = ps_pen_paper_table_action_prepare( $scope, $preview['intent']['request']['id'], $participants );
		if ( is_wp_error( $intent ) ) { return $intent; }
		if ( $intent !== $preview['intent'] ) { return ps_pen_paper_physics_conflict(); }
	}
	$scope_id = (int) $scope->ID;
	$ids = array_keys( $preview['details']['states'] );
	$aliases = array_keys( $preview['details']['aliases'] );
	$catalogue_ids = array_keys( $preview['details']['catalogue_plan'] ?? array() );
	$selection_locks = array();
	foreach ( $preview['selection']['previews'] ?? array() as $candidate ) {
		if ( ! is_array( $candidate ) || ! is_array( $candidate['states'] ?? null ) ||
			! is_array( $candidate['aliases'] ?? null ) || ! is_array( $candidate['lock_ids'] ?? null ) ) {
			return ps_pen_paper_physics_conflict();
		}
		$selection_locks = array_merge( $selection_locks, array_keys( $candidate['states'] ),
			array_keys( $candidate['aliases'] ), $candidate['lock_ids'] );
	}
	$event_ids = array();
	try {
		return ps_pen_paper_adventure_action_transaction( $scope, array_merge( $ids, $aliases, $catalogue_ids,
			$preview['details']['lock_ids'] ?? array(), $selection_locks, array( $universe_id, $scope_id ) ), $scope_id,
			function () use ( $wpdb, $universe_id, $scope_id, $campaign_id, $editor_scope, $token, $program, $participants, $deadline, $preview, &$event_ids ) {
				$universe = ps_pen_paper_get_universe( $universe_id );
				$editor = $campaign_id ? ps_pen_paper_physics_editor_context( $campaign_id, $editor_scope ) : null;
				if ( is_wp_error( $editor ) ) { return $editor; }
				if ( ! $universe || ( ! $editor && ! ps_pen_paper_can_manage_universe( $universe ) ) || $preview['expires'] < time() ) { return ps_pen_paper_physics_conflict(); }
				$scope = $editor ? $editor['campaign'] : $universe;
				if ( isset( $preview['intent'] ) ) {
					$intent = ps_pen_paper_table_action_prepare( $scope, $preview['intent']['request']['id'], $participants );
					if ( is_wp_error( $intent ) ) { return $intent; }
					if ( $intent !== $preview['intent'] ) { return ps_pen_paper_physics_conflict(); }
				}
				$scheduled = $preview['scheduled'] ?? null;
				if ( null !== $scheduled ) {
					$document = ps_pen_paper_universe_document( $universe_id );
					if ( is_wp_error( $document ) ) { return $document; }
					if ( $campaign_id ) {
						$round = ps_pen_paper_play_round( $campaign_id );
						if ( is_wp_error( $round ) ) { return $round; }
						if ( $round && 'active' !== $round['status'] ) { return ps_pen_paper_physics_conflict(); }
						$local = ps_pen_paper_scoped_physics( $campaign_id );
						if ( is_wp_error( $local ) ) { return $local; }
						$schedule_entry = $local['schedules'][ $preview['program_id'] ] ?? null;
						if ( ! is_array( $schedule_entry ) || $schedule_entry['scope'] !== $editor_scope ||
							$schedule_entry['owner_id'] !== get_current_user_id() || ! $schedule_entry['enabled'] ) { return ps_pen_paper_physics_conflict(); }
						$job = $schedule_entry['timing'];
					} else {
						$job = $document['physics_schedules'][ $preview['program_id'] ] ?? null;
					}
					$selection = $preview['selection'] ?? null;
					$selector_id = $schedule_entry['selector_id'] ?? null;
					if ( ! is_int( $scheduled ) || ! is_array( $job ) ||
						$job['actor'] !== $participants['actor'] ||
						( null === $selector_id && ( null !== $selection || $job['target'] !== $participants['target'] ) ) ||
						( null !== $selector_id && ( ! is_array( $selection ) ||
							$selector_id !== ( $selection['rule_id'] ?? null ) ||
							$participants['actor'] !== ( $selection['actor'] ?? null ) ||
							$participants['target'] !== ( $selection['target'] ?? null ) ) ) ||
						$job['next'] >= $job['count'] || $job['start'] + $job['next'] * $job['interval'] !== $scheduled ) {
						return ps_pen_paper_physics_conflict();
					}
					$current = ps_pen_paper_universe_time_read( $document['time'], time() );
					if ( is_wp_error( $current ) ) { return $current; }
					if ( $current['tick'] < $scheduled ) { return ps_pen_paper_physics_conflict(); }
					if ( null !== $selector_id ) {
						$rechecked = ps_pen_paper_physics_target_preview( $editor, $editor_scope, $selector_id,
							$participants['actor'], $scheduled, $deadline, $selection['previews'], $schedule_entry['candidate_ids'] ?? array() );
						if ( is_wp_error( $rechecked ) ) { return $rechecked; }
						if ( $rechecked['target'] !== $participants['target'] ) { return ps_pen_paper_physics_conflict(); }
					}
				}
				$rows = $wpdb->get_col( $wpdb->prepare(
					"SELECT m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID=m.post_id
					WHERE p.post_type='pspp_event' AND p.post_parent=%d AND m.meta_key='_pspp_event' AND m.meta_value LIKE %s",
					$scope_id, '%' . $wpdb->esc_like( $token ) . '%'
				) );
				if ( $wpdb->last_error || ! is_array( $rows ) ) { return ps_pen_paper_physics_conflict(); }
				foreach ( $rows as $row ) {
					$event = maybe_unserialize( $row );
					if ( is_array( $event ) && 'physics_executed' === ( $event['kind'] ?? null ) && $token === ( $event['physics']['id'] ?? null ) ) {
						return ps_pen_paper_physics_conflict();
					}
				}
				$rolls = array();
				foreach ( $preview['details']['result']['trace'] as $entry ) {
					if ( 'roll' === $entry['type'] ) { $rolls[] = $entry['roll']; }
				}
				$details = ps_pen_paper_physics_program_character_preview( $universe_id, $preview['revision'], $preview['program_id'],
					$program, $participants, $preview['epoch'], $deadline, true, isset( $preview['details']['sequence'] ) ? null : $rolls,
					$preview['details']['sequence'] ?? null, $preview['details']['time_snapshot'] ?? null, $scheduled, $campaign_id, $editor_scope, $preview['map_tokens'] ?? null, $preview['action'] ?? null );
				if ( is_wp_error( $details ) ) { return $details; }
				if ( $details !== $preview['details'] ) { return ps_pen_paper_physics_conflict(); }
				$physics = array( 'version' => $details['receipt_version'], 'id' => $token, 'program_id' => $preview['program_id'],
					'rules' => $details['rules'], 'bounds' => $details['bounds'], 'result' => $details['result'],
					'programs' => $details['programs'], 'triggers' => $details['triggers'], 'sequence' => $details['sequence'],
					'catalogue_sources' => $details['catalogue_sources'], 'symbols' => $details['symbols'] );
				if ( isset( $details['time_snapshot'] ) ) { $physics['time_snapshot'] = $details['time_snapshot']; }
				$physics = ps_pen_paper_physics_context_receipt( $physics, $details['runtime_context'] ?? null );
				if ( isset( $preview['selection'] ) ) {
					$physics = ps_pen_paper_physics_target_receipt( $physics, $preview['selection'], $token );
					if ( is_wp_error( $physics ) ) { return $physics; }
				}
				$event = array( 'version' => 1, 'kind' => 'physics_executed', 'visibility' => 'gm', 'recipient_id' => 0,
					'actor_name' => wp_get_current_user()->display_name, 'object_id' => $scope_id,
					'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(),
					'rules_revision' => $details['rules']['revision'], 'physics' => $physics );
				if ( ! ps_pen_paper_valid_physics_execution_event( $event ) ) { return ps_pen_paper_physics_conflict(); }
				$written = ps_pen_paper_write_physics_states_locked( $scope, $universe, $details['states'], $details['effects'], $participants, $details['shared_bases'] ?? array(), $token, $event_ids );
				if ( is_wp_error( $written ) ) { return $written; }
				$written = ps_pen_paper_write_physics_catalogue_locked( $universe_id, $details['rules'], $details['catalogue_plan'], $token, $event_ids );
				if ( is_wp_error( $written ) ) { return $written; }
				$written = ps_pen_paper_write_physics_inventory_locked( $scope, $details['inventory_plan'], $token, $event_ids );
				if ( is_wp_error( $written ) ) { return $written; }
				$written = ps_pen_paper_write_physics_catalogue_locked( (int) $scope->ID, $details['rules'], $details['npc_plan'], $token, $event_ids );
				if ( is_wp_error( $written ) ) { return $written; }
				$written = ps_pen_paper_write_physics_map_object_locked( $scope, $details['map_object_plan'] ?? null, $event_ids );
				if ( is_wp_error( $written ) ) { return $written; }
				$written = ps_pen_paper_write_physics_conditions_locked( $scope, $details['condition_plan'] ?? array(), null !== $scheduled, $token, $event_ids );
				if ( is_wp_error( $written ) ) { return $written; }
				foreach ( $details['effects']['states'] as $id => $state ) {
					$character = ps_pen_paper_get_character( $scope, $id );
					$valid = ps_pen_paper_check_character_gear( $scope, $character, $state, true );
					if ( is_wp_error( $valid ) ) { return $valid; }
				}
				foreach ( $details['aliases'] as $id => $alias ) {
					$alias_scope = ps_pen_paper_record_post( $alias['scope_id'] );
					$character = ps_pen_paper_record_post( $id );
					$state = ps_pen_paper_resolve_character_state( $alias_scope, $character, false );
					if ( is_wp_error( $state ) ) { return $state; }
					$valid = ps_pen_paper_context_snapshot( $state['active'], $alias['rules'] );
					if ( is_wp_error( $valid ) ) { return $valid; }
					if ( $valid !== $state['active'] ) { return ps_pen_paper_physics_conflict(); }
					$valid = ps_pen_paper_check_character_gear( $alias_scope, $character, $state['active'], true );
					if ( is_wp_error( $valid ) ) { return $valid; }
					$valid = ps_pen_paper_resolve_character_state( $alias_scope, $character );
					if ( is_wp_error( $valid ) ) { return $valid; }
				}
				$record = ps_pen_paper_insert_record( 'pspp_event', $scope_id, array(
					'_pspp_event' => $event, '_pspp_visibility' => 'gm', '_pspp_recipient' => '0', '_pspp_actor' => (string) get_current_user_id(),
				) );
				if ( is_int( $record ) ) { $event_ids[] = $record; }
				if ( is_wp_error( $record ) ) { return $record; }
				$outputs = ps_pen_paper_write_program_output_events_locked( $scope, $details['sequence'] ?? $details['result'], $participants, $token, $event_ids );
				if ( is_wp_error( $outputs ) ) { return $outputs; }
				if ( isset( $preview['intent'] ) ) {
					$request = $preview['intent']['request'];
					$decision = ps_pen_paper_table_action_write_locked( $scope, 'table_action_decided',
						array( 'id' => $request['id'], 'status' => 'executed', 'execution_id' => $token ), $request['user_id'] );
					if ( is_wp_error( $decision ) ) { return $decision; }
					$event_ids[] = $decision;
				}
				if ( null !== $scheduled ) {
					if ( $campaign_id ) {
						$before = ps_pen_paper_scoped_physics( $campaign_id );
						if ( is_wp_error( $before ) ) { return $before; }
						if ( ( $before['schedules'][ $preview['program_id'] ] ?? null ) !== $schedule_entry ) { return ps_pen_paper_physics_conflict(); }
						$after = $before; $after['revision']++; $after['schedules'][ $preview['program_id'] ]['timing']['next']++;
						$written = ps_pen_paper_write_document_event( $campaign_id, $campaign_id, '_pspp_physics', $before, $after, array(
							'kind' => 'physics_rules_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
						), false );
					} else {
						$before = ps_pen_paper_universe_document( $universe_id );
						if ( is_wp_error( $before ) ) { return $before; }
						if ( ( $before['physics_schedules'][ $preview['program_id'] ] ?? null ) !== $job ) { return ps_pen_paper_physics_conflict(); }
						$after = $before; $after['revision']++; $after['physics_schedules'][ $preview['program_id'] ]['next']++;
						$written = ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
							'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
						), false );
					}
					if ( is_wp_error( $written ) ) { return $written; }
					$event_ids[] = $written;
				}
				return $record;
			}
		);
	} finally {
		foreach ( array_merge( $ids, $aliases, $catalogue_ids, $event_ids, $preview['details']['lock_ids'] ?? array() ) as $id ) { clean_post_cache( $id ); }
	}
}

// Caller authorizes and rechecks snapshots and aliases under all affected locks and the event transaction.
function ps_pen_paper_write_physics_states_locked( $scope, $universe, $states, $effects, $participants, $shared_bases, $token, &$event_ids ) {
	$campaign_id = 'pspp_campaign' === $scope->post_type ? (int) $scope->ID : 0;
	$universe_id = (int) $universe->ID;
	$rules = ps_pen_paper_get_rules( $scope->ID );
	foreach ( $effects['states'] as $id => $snapshot ) {
		$character = ps_pen_paper_get_character( $scope, $id );
		$before = $states[ $id ]; $after = $before;
		if ( $campaign_id && isset( $before['context'] ) ) {
			$mode = $before['context']['mode'];
			if ( ! in_array( $mode, array( 'copy', 'shared' ), true ) ) { return ps_pen_paper_physics_conflict(); }
			$base_id = 'shared' === $mode ? $before['context']['source_id'] : 0;
			if ( $base_id && ( $shared_bases[ $base_id ]['character_id'] ?? null ) !== $id ) { return ps_pen_paper_physics_conflict(); }
			$base_before = $base_id ? $shared_bases[ $base_id ]['state'] : null;
			$base_after = $base_before;
			$fields_by_id = array_column( $rules['fields'], null, 'id' );
			foreach ( $effects['steps'] as $step ) {
				if ( ( $participants[ $step['role'] ] ?? 0 ) !== $id ) { continue; }
				$field_id = $step['field_id']; $field = $fields_by_id[ $field_id ];
				if ( 'resource' === $field['type'] ) {
					if ( 'local' === ( $after['context']['resources'][ $field_id ]['mode'] ?? '' ) ) {
						$after['context']['resources'][ $field_id ]['current'] = $step['after'];
					} elseif ( $base_id ) { $base_after['active']['values'][ $field_id ]['current'] = $step['after']; }
					else { $after['active']['values'][ $field_id ]['current'] = $step['after']; }
				} else {
					$after['context']['overrides'][ $field_id ] = $step['after'];
				}
			}
			$valid = ps_pen_paper_validate_context( $after['context'], $rules );
			if ( is_wp_error( $valid ) ) { return $valid; }
			$valid = ps_pen_paper_context_snapshot( $after['active'], $rules );
			if ( is_wp_error( $valid ) || $valid !== $after['active'] ) { return is_wp_error( $valid ) ? $valid : ps_pen_paper_physics_conflict(); }
			if ( $base_id && $base_after !== $base_before ) {
				$base_rules = ps_pen_paper_get_rules( $universe_id );
				$valid = ps_pen_paper_context_snapshot( $base_after['active'], $base_rules );
				if ( is_wp_error( $valid ) || $valid !== $base_after['active'] ) { return is_wp_error( $valid ) ? $valid : ps_pen_paper_physics_conflict(); }
				$base = ps_pen_paper_record_post( $base_id );
				if ( ! $base || 'pspp_character' !== $base->post_type || 'private' !== $base->post_status ||
					(int) $base->post_parent !== $universe_id || (int) $base->post_author !== (int) $character->post_author ) {
					return ps_pen_paper_physics_conflict();
				}
				$base_after['revision']++;
				$written = ps_pen_paper_write_document_event( $universe_id, $base_id, '_pspp_character', $base_before, $base_after, array(
					'kind' => 'character_saved', 'visibility' => 'owner', 'recipient_id' => (int) $base->post_author,
					'rules_revision' => $base_rules['revision'], 'fields' => $base_rules['fields'], 'physics_execution_id' => $token,
				), false );
				if ( is_wp_error( $written ) ) { return $written; }
				$event_ids[] = $written;
			}
		} else { $after['active'] = $snapshot; }
		$after['revision']++;
		$written = ps_pen_paper_write_document_event( (int) $scope->ID, $id, '_pspp_character', $before, $after, array(
			'kind' => 'character_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author,
			'rules_revision' => $rules['revision'], 'fields' => $rules['fields'], 'physics_execution_id' => $token,
		), false );
		if ( is_wp_error( $written ) ) { return $written; }
		$event_ids[] = $written;
		if ( $campaign_id && isset( $after['context'] ) ) {
			$resolved = ps_pen_paper_resolve_character_state( $scope, $character, false );
			if ( is_wp_error( $resolved ) ) { return $resolved; }
			if ( $resolved['active'] !== $snapshot ) { return ps_pen_paper_physics_conflict(); }
		}
	}
	return true;
}

function ps_pen_paper_execute_physics_game_event_locked( $scope, $universe, $character, $raw, $event, $context, &$cache_ids, &$adventure_map_result = null ) {
	if ( ! $scope || ! $universe || ( null !== $character && ! ( $character instanceof WP_Post ) ) || ! is_array( $raw ) || ! is_array( $context ) ||
		! isset( $context['aliases'] ) || ! is_array( $context['aliases'] ) ) {
		return ps_pen_paper_physics_conflict();
	}
	if ( ! $character && ( $raw || $context['aliases'] ||
		! in_array( $event['event'] ?? null, array( 'narration_choice', 'map_ping', 'map_marker' ), true ) ) ) {
		return ps_pen_paper_physics_conflict();
	}
	$character_id = $character ? (int) $character->ID : 0;
	if ( $character ) {
		$raw = ps_pen_paper_raw_character_state( $character_id );
		if ( is_wp_error( $raw ) ) { return $raw; }
	}
	$document = ps_pen_paper_universe_document( (int) $universe->ID );
	if ( ! is_wp_error( $document ) && 'pspp_campaign' === $scope->post_type ) {
		$document = ps_pen_paper_physics_campaign_document( $scope, $document );
	}
	$rules = ps_pen_paper_get_rules( (int) $scope->ID );
	$universe_rules = ps_pen_paper_get_rules( (int) $universe->ID );
	if ( is_wp_error( $document ) ) { return $document; }
	if ( ! is_array( $rules ) || ! ps_pen_paper_valid_rules_document( $rules ) ||
		! is_array( $universe_rules ) || ! ps_pen_paper_valid_rules_document( $universe_rules ) ) {
		return ps_pen_paper_physics_program_error( __( 'Das Regelwerk für das Spielereignis ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	if ( ps_pen_paper_character_schema( $rules ) !== ps_pen_paper_character_schema( $universe_rules ) ) {
		return ps_pen_paper_physics_conflict();
	}
	$event_tags = ps_pen_paper_physics_event_tags( $document );
	if ( ! ps_pen_paper_physics_program_event_valid( $event, $event_tags ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Spielereignis-Kontext ist ungültig.', 'ps-pen-paper' ) );
	}
	$resolved = null;
	if ( $character ) {
		$resolved = ps_pen_paper_resolve_character_state( $scope, $character, false );
		if ( is_wp_error( $resolved ) ) { return $resolved; }
		if ( ! $resolved['active'] || null !== $raw['pending'] ) {
			return ps_pen_paper_physics_conflict();
		}
	}
	$program = array( 'version' => 2, 'name' => __( 'Spielereignis', 'ps-pen-paper' ),
		'description' => __( 'Führt alle passenden globalen Physikregeln aus.', 'ps-pen-paper' ), 'steps' => array() );
	$program_id = wp_generate_uuid4();
	$programs = $document['physics_programs'] ?? array();
	if ( isset( $context['decision_program_id'] ) ) {
		$selected_id = $context['decision_program_id'];
		if ( 'program_execution' !== $event['event'] || ! is_string( $selected_id ) || ! wp_is_uuid( $selected_id ) ||
			! isset( $programs[ $selected_id ], $context['decision_program'] ) ||
			! ps_pen_paper_physics_program_valid( $context['decision_program'] ) ) { return ps_pen_paper_physics_conflict(); }
		$program_id = $selected_id;
		$program = $context['decision_program'];
	}
	$source_index = ps_pen_paper_physics_source_index( (int) $universe->ID, true, true, $document, true, $scope );
	if ( is_wp_error( $source_index ) ) { return $source_index; }
	$programs[ $program_id ] = $program;
	$triggers = ps_pen_paper_physics_program_triggers( $document );
	$selected = ps_pen_paper_physics_program_event_selection( $program, $programs, $triggers, $event_tags, $event, $program_id );
	if ( is_wp_error( $selected ) ) { return $selected; }
	if ( ! empty( $context['require_global'] ) && ! $selected ) {
		return ps_pen_paper_physics_program_error( __( 'Für diese Gegenstandsnutzung ist keine passende Physikregel aktiv. Es wurde nichts verändert.', 'ps-pen-paper' ) );
	}
	$chain = ps_pen_paper_physics_program_chain_relevant( $program, $programs, $selected, $source_index['symbols'], $program_id, true );
	if ( is_wp_error( $chain ) ) { return $chain; }
	$relevant = $chain['relevant']; $symbols = $chain['symbols']; $selected_with_chain = $chain['selected'];
	$has_chain = count( $selected_with_chain ) > count( $selected );
	$source_keys = ps_pen_paper_physics_program_catalogue_keys( $program, $programs, $triggers, $program_id, true, $symbols, $selected_with_chain );
	if ( is_wp_error( $source_keys ) ) { return $source_keys; }
	$catalogue_targets = ps_pen_paper_physics_program_catalogue_targets( $program, $relevant, $symbols );
	if ( is_wp_error( $catalogue_targets ) ) { return $catalogue_targets; }
	$source_keys = array_values( array_unique( array_merge( $source_keys, $catalogue_targets ) ) );
	sort( $source_keys, SORT_STRING );
	$sources = ps_pen_paper_physics_program_catalogue_sources( (int) $universe->ID, $source_keys, true );
	if ( is_wp_error( $sources ) ) { return $sources; }
	$facts = ps_pen_paper_physics_program_catalogue_facts( $source_keys, $sources );
	if ( is_wp_error( $facts ) ) { return $facts; }
	$state = array(); $bounds = array();
	foreach ( $character ? $rules['fields'] : array() as $field ) {
		if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ||
			! array_key_exists( $field['id'], $resolved['active']['values'] ) ) { continue; }
		$value = $resolved['active']['values'][ $field['id'] ];
		$maximum = $field['max'];
		if ( 'resource' === $field['type'] ) {
			$maximum = is_array( $value ) ? ( $value['maximum'] ?? null ) : null;
			$value = is_array( $value ) ? ( $value['current'] ?? null ) : null;
		}
		if ( ! is_int( $value ) || ! is_int( $maximum ) ) {
			return ps_pen_paper_physics_program_error( __( 'Ein Figurenwert für das Spielereignis ist ungültig.', 'ps-pen-paper' ) );
		}
		$key = 'actor:' . $field['id'];
		$state[ $key ] = $value;
		$bounds[ $key ] = array( 'min' => $field['min'], 'max' => $maximum );
	}
	foreach ( $catalogue_targets as $key ) {
		if ( isset( $facts[ $key ] ) && is_int( $facts[ $key ] ) ) {
			$state[ $key ] = $facts[ $key ];
			unset( $facts[ $key ] );
			$bounds[ $key ] = array( 'min' => -1000000, 'max' => 1000000 );
		}
	}
	$facts = array_merge( $facts, ps_pen_paper_physics_program_resource_facts( $rules, $bounds ) );
	$time_keys = ps_pen_paper_physics_program_time_keys( $program, $relevant, $symbols );
	$time_snapshot = ps_pen_paper_physics_program_time_snapshot( $document, $time_keys );
	if ( is_wp_error( $time_snapshot ) ) { return $time_snapshot; }
	if ( null !== $time_snapshot ) {
		$time_facts = ps_pen_paper_universe_time_facts( $time_snapshot );
		if ( is_wp_error( $time_facts ) ) { return $time_facts; }
		$facts = array_merge( $facts, $time_facts );
	}
	$adventure_map = $context['adventure_map'] ?? null;
	$runtime_context = ps_pen_paper_physics_context_snapshot( $scope, array( 'actor' => $character_id, 'target' => 0 ),
		ps_pen_paper_physics_context_keys( $program, $relevant, $symbols ),
		$adventure_map ? array( 'actor' => '', 'target' => $adventure_map['ref']['token_id'] ) : null, null,
		$adventure_map['scene'] ?? null, $adventure_map['ref'] ?? null );
	if ( is_wp_error( $runtime_context ) ) { return $runtime_context; }
	if ( null !== $runtime_context ) {
		$runtime_facts = ps_pen_paper_physics_context_facts( $runtime_context, $rules );
		if ( is_wp_error( $runtime_facts ) ) { return $runtime_facts; }
		$facts = array_merge( $facts, $runtime_facts );
	}
	$inventory_targets = ps_pen_paper_physics_context_effect_targets( $program, $relevant, $symbols );
	ps_pen_paper_physics_context_effect_state( $inventory_targets, $facts, $state, $bounds );
	$seconds = (int) ini_get( 'max_execution_time' );
	$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
	$sequence = ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event,
		$facts, $state, $rules['dice'], $program_id, $deadline, null, ps_pen_paper_allowed_dice_mechanics( $rules ), false, $symbols );
	if ( is_wp_error( $sequence ) ) { return $sequence; }
	if ( $has_chain ) {
		$sequence = ps_pen_paper_physics_program_chain_preview( $sequence, $programs, $triggers, $facts, $rules['dice'],
			$deadline, $symbols, ps_pen_paper_allowed_dice_mechanics( $rules ), null, $sources );
		if ( is_wp_error( $sequence ) ) { return $sequence; }
	}
	$condition_plan = ps_pen_paper_physics_plan_condition_effects( $scope, array( 'actor' => $character_id, 'target' => 0 ), $sequence, $symbols, true );
	if ( is_wp_error( $condition_plan ) ) { return $condition_plan; }
	$cache_ids = array_merge( $cache_ids, array_column( $condition_plan, 'target_id' ), array_column( $condition_plan, 'character_id' ) );
	$effect_steps = array(); $changed = false;
	$runs = array_column( $sequence['global_runs'], 'result' );
	$runs[] = $sequence['result'];
	$runs = array_merge( $runs, array_column( $sequence['chain_runs'] ?? array(), 'result' ) );
	foreach ( $runs as $run ) {
		foreach ( $run['trace'] as $step ) {
			if ( 'effect' !== $step['type'] ) { continue; }
			if ( ! isset( $bounds[ $step['target'] ] ) ||
				$step['after'] < $bounds[ $step['target'] ]['min'] || $step['after'] > $bounds[ $step['target'] ]['max'] ) {
				return ps_pen_paper_physics_program_step_error( $step['path'], __( 'Die Spielereigniswirkung überschreitet die Grenzen ihres Ziels.', 'ps-pen-paper' ) );
			}
			if ( in_array( $step['target'], $catalogue_targets, true ) ) { continue; }
			if ( in_array( $step['target'], $inventory_targets, true ) ) { continue; }
			if ( 'actor:' !== substr( $step['target'], 0, 6 ) ) { return ps_pen_paper_physics_conflict(); }
			$effect_steps[] = array( 'role' => 'actor', 'field_id' => substr( $step['target'], 6 ),
				'before' => $step['before'], 'after' => $step['after'] );
			$changed = true;
		}
	}
	$operations = ps_pen_paper_physics_program_effect_operations( $sequence, $program_id );
	if ( is_wp_error( $operations ) ) { return $operations; }
	$catalogue_plan = ps_pen_paper_physics_plan_catalogue_effects( $universe, $source_index, $sources, $operations, true );
	if ( is_wp_error( $catalogue_plan ) ) { return $catalogue_plan; }
	$inventory_plan = ps_pen_paper_physics_plan_inventory_effects( $scope, array( 'actor' => $character_id, 'target' => 0 ),
		$runtime_context, $operations, $context['resolving_item_use'] ?? null );
	if ( is_wp_error( $inventory_plan ) ) { return $inventory_plan; }
	$map_object_plan = null;
	if ( isset( $runtime_context['adventure_ref'] ) ) {
		$map_object_plan = ps_pen_paper_physics_plan_map_object_effects( $scope, $runtime_context, $operations );
		if ( is_wp_error( $map_object_plan ) ) { return $map_object_plan; }
		if ( $map_object_plan ) {
			$adventure_map_result = array( 'scene_id' => $map_object_plan['adventure_ref']['scene_id'],
				'token_id' => $map_object_plan['adventure_ref']['token_id'], 'object' => $map_object_plan['object'] );
		}
	}
	$cache_ids = array_merge( $cache_ids, array_keys( $catalogue_plan ) );
	$cache_ids = array_merge( $cache_ids, array_keys( $inventory_plan ) );
	$effect_states = array();
	if ( $changed ) {
		$snapshot = $resolved['active'];
		$final_state = $sequence['final_state'] ?? $sequence['result']['state'];
		foreach ( $rules['fields'] as $field ) {
			$key = 'actor:' . $field['id'];
			if ( ! array_key_exists( $key, $final_state ) ) { continue; }
			if ( 'resource' === $field['type'] ) { $snapshot['values'][ $field['id'] ]['current'] = $final_state[ $key ]; }
			else { $snapshot['values'][ $field['id'] ] = $final_state[ $key ]; }
		}
		$validated = ps_pen_paper_context_snapshot( $snapshot, $rules );
		if ( is_wp_error( $validated ) ) { return $validated; }
		if ( $validated !== $snapshot ) { return ps_pen_paper_physics_conflict(); }
		$effect_states[ (int) $character->ID ] = $snapshot;
	}
	$shared_bases = array();
	if ( 'shared' === ( $raw['context']['mode'] ?? null ) ) {
		$base_id = $raw['context']['source_id'];
		$base_state = ps_pen_paper_raw_character_state( $base_id );
		if ( is_wp_error( $base_state ) || ! $base_state['active'] || null !== $base_state['pending'] || isset( $base_state['context'] ) ) {
			return ps_pen_paper_physics_conflict();
		}
		$shared_bases[ $base_id ] = array( 'character_id' => (int) $character->ID, 'state' => $base_state );
	}
	$token = wp_generate_uuid4();
	$receipt_version = ps_pen_paper_physics_program_has_group_effects( $program, $relevant ) ? 11 :
		( $has_chain && ps_pen_paper_physics_program_has_group_watchers( $selected_with_chain, $symbols, $relevant )
			? 10 : ( $time_snapshot ? 9 : ( $has_chain ? 8 : ( $catalogue_targets ? 7 : 6 ) ) ) );
	$physics = array( 'version' => $receipt_version, 'id' => $token, 'program_id' => $program_id, 'rules' => $rules,
		'bounds' => $bounds, 'result' => $sequence['result'], 'programs' => $programs, 'triggers' => $triggers,
		'sequence' => $sequence, 'catalogue_sources' => $sources, 'symbols' => $symbols );
	if ( $time_snapshot ) { $physics['time_snapshot'] = $time_snapshot; }
	$physics = ps_pen_paper_physics_context_receipt( $physics, $runtime_context );
	$receipt_event = array( 'version' => 1, 'kind' => 'physics_executed', 'visibility' => 'gm', 'recipient_id' => 0,
		'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $scope->ID,
		'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(),
		'rules_revision' => $rules['revision'], 'physics' => $physics );
	if ( ! ps_pen_paper_valid_physics_execution_event( $receipt_event ) ) { return ps_pen_paper_physics_conflict(); }
	$event_ids = array();
	$effects = array( 'states' => $effect_states, 'steps' => $effect_steps );
	$written = ps_pen_paper_write_physics_states_locked( $scope, $universe,
		$character ? array( $character_id => $raw ) : array(), $effects, array( 'actor' => $character_id, 'target' => 0 ),
		$shared_bases, $token, $event_ids );
	if ( is_wp_error( $written ) ) { return $written; }
	$written = ps_pen_paper_write_physics_catalogue_locked( (int) $universe->ID, $universe_rules, $catalogue_plan, $token, $event_ids );
	if ( is_wp_error( $written ) ) { return $written; }
	$written = ps_pen_paper_write_physics_inventory_locked( $scope, $inventory_plan, $token, $event_ids );
	if ( is_wp_error( $written ) ) { return $written; }
	$written = ps_pen_paper_write_physics_conditions_locked( $scope, $condition_plan, true, $token, $event_ids );
	$cache_ids = array_merge( $cache_ids, $event_ids );
	if ( is_wp_error( $written ) ) { return $written; }
	if ( $map_object_plan && ! isset( $map_object_plan['adventure_ref'] ) ) {
		$written = ps_pen_paper_write_physics_map_object_locked( $scope, $map_object_plan, $event_ids );
		if ( is_wp_error( $written ) ) { return $written; }
	}
	if ( $effect_states ) {
		$valid = ps_pen_paper_check_character_gear( $scope, $character, reset( $effect_states ), true );
		if ( is_wp_error( $valid ) ) { return $valid; }
	}
	foreach ( $context['aliases'] as $id => $alias ) {
		$alias_scope = ps_pen_paper_record_post( $alias['scope_id'] );
		$alias_character = ps_pen_paper_record_post( $id );
		$alias_state = ps_pen_paper_resolve_character_state( $alias_scope, $alias_character, false );
		if ( is_wp_error( $alias_state ) ) { return $alias_state; }
		$validated = ps_pen_paper_context_snapshot( $alias_state['active'], $alias['rules'] );
		if ( is_wp_error( $validated ) ) { return $validated; }
		if ( $validated !== $alias_state['active'] ) { return ps_pen_paper_physics_conflict(); }
		$valid = ps_pen_paper_check_character_gear( $alias_scope, $alias_character, $alias_state['active'], true );
		if ( is_wp_error( $valid ) ) { return $valid; }
		$valid = ps_pen_paper_resolve_character_state( $alias_scope, $alias_character );
		if ( is_wp_error( $valid ) ) { return $valid; }
	}
	$record = ps_pen_paper_insert_record( 'pspp_event', (int) $scope->ID, array(
		'_pspp_event' => $receipt_event, '_pspp_visibility' => 'gm', '_pspp_recipient' => '0',
		'_pspp_actor' => (string) get_current_user_id(),
	) );
	if ( is_wp_error( $record ) ) { return $record; }
	$event_ids[] = $record;
	$outputs = ps_pen_paper_write_program_output_events_locked( $scope, $sequence, array( 'actor' => $character_id, 'target' => 0 ), $token, $event_ids );
	if ( is_wp_error( $outputs ) ) { return $outputs; }
	return $physics;
}
