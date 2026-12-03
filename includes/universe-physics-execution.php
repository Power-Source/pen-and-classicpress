<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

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
		? array_merge( array_column( $result['global_runs'], 'result' ), array( $result['result'] ) )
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
				$character = ps_pen_paper_get_character( $scope, $participants[ $audience ] ?? 0 );
				if ( ! $character ) {
					return new WP_Error( 'physics_output_recipient_missing', __( 'Für die Nachricht fehlt die gewählte handelnde oder betroffene Figur. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
				}
				$recipient = (int) $character->post_author;
				if ( $recipient < 1 ) {
					return new WP_Error( 'physics_output_recipient_missing', __( 'Für die Nachricht fehlt ein gültiger Empfänger. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
				}
				$visibility = 'owner';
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
			$gear = ps_pen_paper_gear_state( (int) $row->ID );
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

function ps_pen_paper_valid_physics_execution_event( $event ) {
	if ( ! is_array( $event ) || 'gm' !== ( $event['visibility'] ?? null ) || 0 !== ( $event['recipient_id'] ?? null ) ||
		array( 'revision' => 0 ) !== ( $event['before'] ?? null ) || array( 'revision' => 0 ) !== ( $event['after'] ?? null ) ||
		array() !== ( $event['fields'] ?? null ) || ! isset( $event['physics'] ) || ! is_array( $event['physics'] ) ) { return false; }
	$data = $event['physics'];
	if ( ! in_array( $data['version'] ?? null, array( 2, 3, 4, 5, 6 ), true ) ||
		( $event['rules_revision'] ?? null ) !== ( $data['rules']['revision'] ?? null ) ) { return false; }
	return 2 === $data['version'] ? ps_pen_paper_valid_program_execution_receipt( $data ) :
		ps_pen_paper_valid_program_sequence_receipt( $data );
}

function ps_pen_paper_valid_program_execution_receipt( $data, $event = null, $event_tags = null, $facts = array(), $symbols = array() ) {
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
		if ( 2 !== count( $parts ) || ! in_array( $parts[0], array( 'actor', 'target' ), true ) || ! $field ||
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
		count( $data['result']['trace'] ), $event, $event_tags, ps_pen_paper_allowed_dice_mechanics( $data['rules'] ), true, $symbols );
	return ! is_wp_error( $result ) && $result === $data['result'];
}

function ps_pen_paper_valid_program_sequence_receipt( $data ) {
	$keys = array( 'version', 'id', 'program_id', 'rules', 'bounds', 'result', 'programs', 'triggers', 'sequence' );
	if ( is_array( $data ) && in_array( $data['version'] ?? null, array( 4, 5, 6 ), true ) ) { $keys[] = 'catalogue_sources'; }
	if ( is_array( $data ) && in_array( $data['version'] ?? null, array( 5, 6 ), true ) ) { $keys[] = 'symbols'; }
	if ( ! is_array( $data ) || $keys !== array_keys( $data ) ||
		! in_array( $data['version'], array( 3, 4, 5, 6 ), true ) || ! is_string( $data['id'] ) || ! wp_is_uuid( $data['id'] ) ||
		! is_string( $data['program_id'] ) || ! wp_is_uuid( $data['program_id'] ) ||
		! is_array( $data['programs'] ) || ! is_array( $data['triggers'] ) || ! is_array( $data['sequence'] ) ||
		array( 'event', 'event_tags', 'global_runs', 'result' ) !== array_keys( $data['sequence'] ) ||
		! is_array( $data['sequence']['global_runs'] ) ||
		array_values( $data['sequence']['global_runs'] ) !== $data['sequence']['global_runs'] ||
		$data['result'] !== $data['sequence']['result'] ||
		( $data['programs'][ $data['program_id'] ] ?? null ) !== ( $data['result']['program'] ?? null ) ||
		! ps_pen_paper_physics_program_event_valid( $data['sequence']['event'], $data['sequence']['event_tags'] ) ) { return false; }
	$facts = array();
	$symbols = in_array( $data['version'], array( 5, 6 ), true ) ? $data['symbols'] : array();
	$selected = null;
	if ( 6 === $data['version'] ) {
		$selected = ps_pen_paper_physics_program_event_selection( $data['result']['program'], $data['programs'], $data['triggers'],
			$data['sequence']['event_tags'], $data['sequence']['event'], $data['program_id'] );
		if ( is_wp_error( $selected ) ) { return false; }
		$relevant = ps_pen_paper_physics_program_event_relevant( $data['result']['program'], $data['programs'], $selected, $data['program_id'] );
		if ( is_wp_error( $relevant ) ) { return false; }
	}
	if ( in_array( $data['version'], array( 5, 6 ), true ) ) {
		$snapshot = ps_pen_paper_physics_program_symbol_snapshot( $data['result']['program'], 6 === $data['version'] ? $relevant : $data['programs'], $symbols );
		if ( is_wp_error( $snapshot ) || $snapshot !== $symbols ) { return false; }
	}
	if ( in_array( $data['version'], array( 4, 5, 6 ), true ) ) {
		if ( ! ps_pen_paper_physics_program_valid( $data['result']['program'] ?? null ) ||
			! ps_pen_paper_physics_programs_valid( $data['programs'] ) ) { return false; }
		$source_keys = ps_pen_paper_physics_program_catalogue_keys( $data['result']['program'], $data['programs'], $data['triggers'],
			$data['program_id'], 'program_execution' !== $data['sequence']['event']['event'], $symbols, $selected );
		if ( is_wp_error( $source_keys ) || ( 4 === $data['version'] && ! $source_keys ) ) { return false; }
		$facts = ps_pen_paper_physics_program_catalogue_facts( $source_keys, $data['catalogue_sources'] );
		if ( is_wp_error( $facts ) ) { return false; }
	}
	$runs = $data['sequence']['global_runs'];
	foreach ( $runs as $run ) {
		if ( ! is_array( $run ) || ! is_string( $run['id'] ?? null ) || ! is_array( $run['result'] ?? null ) ||
			! ps_pen_paper_valid_program_execution_receipt( array( 'version' => 2, 'id' => $data['id'], 'program_id' => $run['id'],
				'rules' => $data['rules'], 'bounds' => $data['bounds'], 'result' => $run['result'] ),
				$data['sequence']['event'], $data['sequence']['event_tags'], $facts, $symbols ) ) { return false; }
	}
	if ( ! ps_pen_paper_valid_program_execution_receipt( array( 'version' => 2, 'id' => $data['id'], 'program_id' => $data['program_id'],
		'rules' => $data['rules'], 'bounds' => $data['bounds'], 'result' => $data['result'] ),
		$data['sequence']['event'], $data['sequence']['event_tags'], $facts, $symbols ) ) { return false; }
	$first = $runs ? $runs[0]['result'] : $data['result'];
	$seconds = (int) ini_get( 'max_execution_time' );
	$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
	$replay = ps_pen_paper_physics_program_event_replay( $data['result']['program'], $data['programs'], $data['triggers'],
		$data['sequence']['event_tags'], $data['sequence']['event'], $first['facts'], $first['before'], $data['rules']['dice'],
		$data['program_id'], $data['sequence'], $deadline, ps_pen_paper_allowed_dice_mechanics( $data['rules'] ), true, $symbols );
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

function ps_pen_paper_prepare_program_character_execution( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $result_type = null ) {
	$details = ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, true );
	if ( is_wp_error( $details ) ) { return $details; }
	if ( null !== $result_type ) {
		$valid = ps_pen_paper_validate_program_result_type( $details['result'], $result_type );
		if ( is_wp_error( $valid ) ) { return $valid; }
	}
	$token = wp_generate_uuid4();
	$preview = array( 'user_id' => get_current_user_id(), 'universe_id' => $universe_id, 'expires' => time() + 5 * MINUTE_IN_SECONDS,
		'program_id' => $program_id, 'program' => $program, 'revision' => $revision, 'epoch' => $epoch, 'participants' => $participants, 'details' => $details,
		'result_type' => $result_type );
	if ( ! set_transient( 'pspp_program_preview_' . $token, $preview, 5 * MINUTE_IN_SECONDS ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die verbindliche Vorschau konnte nicht gespeichert werden. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
	}
	return array( 'result' => $details['sequence'] ?? $details['result'], 'token' => $token );
}

function ps_pen_paper_execute_program_character_preview( $universe_id, $token, $program, $participants, $deadline, $expected_program_id = null, $result_type = null ) {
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
		! is_string( $preview['revision'] ?? null ) || ! is_string( $preview['epoch'] ?? null ) ) { return ps_pen_paper_physics_conflict(); }
	$universe = ps_pen_paper_get_universe( $universe_id );
	if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) { return ps_pen_paper_physics_conflict(); }
	$ids = array_keys( $preview['details']['states'] );
	$aliases = array_keys( $preview['details']['aliases'] );
	$event_ids = array();
	try {
		return ps_pen_paper_adventure_action_transaction( $universe, array_merge( $ids, $aliases, array( $universe_id ) ), $universe_id,
			function () use ( $wpdb, $universe_id, $token, $program, $participants, $deadline, $preview, &$event_ids ) {
				$universe = ps_pen_paper_get_universe( $universe_id );
				if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) || $preview['expires'] < time() ) { return ps_pen_paper_physics_conflict(); }
				$rows = $wpdb->get_col( $wpdb->prepare(
					"SELECT m.meta_value FROM $wpdb->postmeta m JOIN $wpdb->posts p ON p.ID=m.post_id
					WHERE p.post_type='pspp_event' AND p.post_parent=%d AND m.meta_key='_pspp_event' AND m.meta_value LIKE %s",
					$universe_id, '%' . $wpdb->esc_like( $token ) . '%'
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
					$preview['details']['sequence'] ?? null );
				if ( is_wp_error( $details ) ) { return $details; }
				if ( $details !== $preview['details'] ) { return ps_pen_paper_physics_conflict(); }
				$physics = array( 'version' => 6, 'id' => $token, 'program_id' => $preview['program_id'],
					'rules' => $details['rules'], 'bounds' => $details['bounds'], 'result' => $details['result'],
					'programs' => $details['programs'], 'triggers' => $details['triggers'], 'sequence' => $details['sequence'],
					'catalogue_sources' => $details['catalogue_sources'], 'symbols' => $details['symbols'] );
				$event = array( 'version' => 1, 'kind' => 'physics_executed', 'visibility' => 'gm', 'recipient_id' => 0,
					'actor_name' => wp_get_current_user()->display_name, 'object_id' => $universe_id,
					'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(),
					'rules_revision' => $details['rules']['revision'], 'physics' => $physics );
				if ( ! ps_pen_paper_valid_physics_execution_event( $event ) ) { return ps_pen_paper_physics_conflict(); }
				$written = ps_pen_paper_write_physics_states_locked( $universe, $universe, $details['states'], $details['effects'], $participants, array(), $token, $event_ids );
				if ( is_wp_error( $written ) ) { return $written; }
				foreach ( $details['effects']['states'] as $id => $state ) {
					$character = ps_pen_paper_get_character( $universe, $id );
					$valid = ps_pen_paper_check_character_gear( $universe, $character, $state, true );
					if ( is_wp_error( $valid ) ) { return $valid; }
				}
				foreach ( $details['aliases'] as $id => $alias ) {
					$scope = ps_pen_paper_record_post( $alias['scope_id'] );
					$character = ps_pen_paper_record_post( $id );
					$state = ps_pen_paper_resolve_character_state( $scope, $character, false );
					if ( is_wp_error( $state ) ) { return $state; }
					$valid = ps_pen_paper_context_snapshot( $state['active'], $alias['rules'] );
					if ( is_wp_error( $valid ) ) { return $valid; }
					if ( $valid !== $state['active'] ) { return ps_pen_paper_physics_conflict(); }
					$valid = ps_pen_paper_check_character_gear( $scope, $character, $state['active'], true );
					if ( is_wp_error( $valid ) ) { return $valid; }
					$valid = ps_pen_paper_resolve_character_state( $scope, $character );
					if ( is_wp_error( $valid ) ) { return $valid; }
				}
				$record = ps_pen_paper_insert_record( 'pspp_event', $universe_id, array(
					'_pspp_event' => $event, '_pspp_visibility' => 'gm', '_pspp_recipient' => '0', '_pspp_actor' => (string) get_current_user_id(),
				) );
				if ( is_int( $record ) ) { $event_ids[] = $record; }
				$outputs = ps_pen_paper_write_program_output_events_locked( $universe, $details['sequence'] ?? $details['result'], $participants, $token, $event_ids );
				if ( is_wp_error( $outputs ) ) { return $outputs; }
				return $record;
			}
		);
	} finally {
		foreach ( array_merge( $ids, $aliases, $event_ids ) as $id ) { clean_post_cache( $id ); }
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
				$base = ps_pen_paper_get_character( $universe, $base_id );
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

function ps_pen_paper_execute_physics_game_event_locked( $scope, $universe, $character, $raw, $event, $context ) {
	if ( ! $scope || ! $universe || ! $character || ! is_array( $raw ) || ! is_array( $context ) ||
		! isset( $context['aliases'] ) || ! is_array( $context['aliases'] ) ) {
		return ps_pen_paper_physics_conflict();
	}
	$raw = ps_pen_paper_raw_character_state( (int) $character->ID );
	if ( is_wp_error( $raw ) ) { return $raw; }
	$document = ps_pen_paper_universe_document( (int) $universe->ID );
	$rules = ps_pen_paper_get_rules( (int) $scope->ID );
	if ( is_wp_error( $document ) ) { return $document; }
	if ( ! is_array( $rules ) || ! ps_pen_paper_valid_rules_document( $rules ) ) {
		return ps_pen_paper_physics_program_error( __( 'Das Regelwerk für das Spielereignis ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	if ( ps_pen_paper_character_schema( $rules ) !== ps_pen_paper_character_schema( ps_pen_paper_get_rules( (int) $universe->ID ) ) ) {
		return ps_pen_paper_physics_conflict();
	}
	$event_tags = ps_pen_paper_physics_event_tags( $document );
	if ( ! ps_pen_paper_physics_program_event_valid( $event, $event_tags ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Spielereignis-Kontext ist ungültig.', 'ps-pen-paper' ) );
	}
	$resolved = ps_pen_paper_resolve_character_state( $scope, $character, false );
	if ( is_wp_error( $resolved ) ) { return $resolved; }
	if ( ! $resolved['active'] || null !== $raw['pending'] ) {
		return ps_pen_paper_physics_conflict();
	}
	$program = array( 'version' => 2, 'name' => __( 'Spielereignis', 'ps-pen-paper' ),
		'description' => __( 'Führt alle passenden globalen Physikregeln aus.', 'ps-pen-paper' ), 'steps' => array() );
	$program_id = wp_generate_uuid4();
	$programs = $document['physics_programs'] ?? array();
	$source_index = ps_pen_paper_physics_source_index( (int) $universe->ID, true, true, null, true );
	if ( is_wp_error( $source_index ) ) { return $source_index; }
	$programs[ $program_id ] = $program;
	$triggers = ps_pen_paper_physics_program_triggers( $document );
	$selected = ps_pen_paper_physics_program_event_selection( $program, $programs, $triggers, $event_tags, $event, $program_id );
	if ( is_wp_error( $selected ) ) { return $selected; }
	$relevant = ps_pen_paper_physics_program_event_relevant( $program, $programs, $selected, $program_id );
	if ( is_wp_error( $relevant ) ) { return $relevant; }
	$symbols = ps_pen_paper_physics_program_symbol_snapshot( $program, $relevant, $source_index['symbols'] );
	if ( is_wp_error( $symbols ) ) { return $symbols; }
	$source_keys = ps_pen_paper_physics_program_catalogue_keys( $program, $programs, $triggers, $program_id, true, $symbols, $selected );
	if ( is_wp_error( $source_keys ) ) { return $source_keys; }
	$sources = ps_pen_paper_physics_program_catalogue_sources( (int) $universe->ID, $source_keys, true );
	if ( is_wp_error( $sources ) ) { return $sources; }
	$facts = ps_pen_paper_physics_program_catalogue_facts( $source_keys, $sources );
	if ( is_wp_error( $facts ) ) { return $facts; }
	$state = array(); $bounds = array();
	foreach ( $rules['fields'] as $field ) {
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
	$seconds = (int) ini_get( 'max_execution_time' );
	$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
	$sequence = ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event,
		$facts, $state, $rules['dice'], $program_id, $deadline, null, ps_pen_paper_allowed_dice_mechanics( $rules ), false, $symbols );
	if ( is_wp_error( $sequence ) ) { return $sequence; }
	$effect_steps = array(); $changed = false;
	$runs = array_column( $sequence['global_runs'], 'result' );
	$runs[] = $sequence['result'];
	foreach ( $runs as $run ) {
		foreach ( $run['trace'] as $step ) {
			if ( 'effect' !== $step['type'] ) { continue; }
			if ( ! isset( $bounds[ $step['target'] ] ) || 'actor:' !== substr( $step['target'], 0, 6 ) ||
				$step['after'] < $bounds[ $step['target'] ]['min'] || $step['after'] > $bounds[ $step['target'] ]['max'] ) {
				return ps_pen_paper_physics_program_step_error( $step['path'], __( 'Die Spielereigniswirkung überschreitet die Grenzen des Figurenfelds.', 'ps-pen-paper' ) );
			}
			$effect_steps[] = array( 'role' => 'actor', 'field_id' => substr( $step['target'], 6 ),
				'before' => $step['before'], 'after' => $step['after'] );
			$changed = true;
		}
	}
	$effect_states = array();
	if ( $changed ) {
		$snapshot = $resolved['active'];
		foreach ( $rules['fields'] as $field ) {
			$key = 'actor:' . $field['id'];
			if ( ! array_key_exists( $key, $sequence['result']['state'] ) ) { continue; }
			if ( 'resource' === $field['type'] ) { $snapshot['values'][ $field['id'] ]['current'] = $sequence['result']['state'][ $key ]; }
			else { $snapshot['values'][ $field['id'] ] = $sequence['result']['state'][ $key ]; }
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
	$physics = array( 'version' => 6, 'id' => $token, 'program_id' => $program_id, 'rules' => $rules,
		'bounds' => $bounds, 'result' => $sequence['result'], 'programs' => $programs, 'triggers' => $triggers,
		'sequence' => $sequence, 'catalogue_sources' => $sources, 'symbols' => $symbols );
	$receipt_event = array( 'version' => 1, 'kind' => 'physics_executed', 'visibility' => 'gm', 'recipient_id' => 0,
		'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $scope->ID,
		'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(),
		'rules_revision' => $rules['revision'], 'physics' => $physics );
	if ( ! ps_pen_paper_valid_physics_execution_event( $receipt_event ) ) { return ps_pen_paper_physics_conflict(); }
	$event_ids = array();
	$effects = array( 'states' => $effect_states, 'steps' => $effect_steps );
	$written = ps_pen_paper_write_physics_states_locked( $scope, $universe,
		array( (int) $character->ID => $raw ), $effects, array( 'actor' => (int) $character->ID, 'target' => 0 ),
		$shared_bases, $token, $event_ids );
	if ( is_wp_error( $written ) ) { return $written; }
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
	$outputs = ps_pen_paper_write_program_output_events_locked( $scope, $sequence, array( 'actor' => (int) $character->ID, 'target' => 0 ), $token, $event_ids );
	if ( is_wp_error( $outputs ) ) { return $outputs; }
	return $physics;
}
