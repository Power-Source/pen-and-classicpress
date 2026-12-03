<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_physics_conflict() {
	return new WP_Error( 'physics_conflict', __( 'Die Vorschau ist abgelaufen oder ein beteiligter Stand wurde geändert. Bitte berechne sie erneut. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
}

function ps_pen_paper_physics_details_visible( $scope, $formula, $owner_id ) {
	$visibility = $formula['roll_visibility'] ?? null;
	if ( null === $visibility || 'group' === $visibility ) { return true; }
	if ( $scope && ps_pen_paper_can_manage_character_scope( $scope ) ) { return true; }
	return 'private' === $visibility && get_current_user_id() === (int) $owner_id;
}

function ps_pen_paper_valid_physics_roll_event( $event ) {
	$keys = array( 'version', 'kind', 'visibility', 'recipient_id', 'actor_name', 'object_id', 'before', 'after', 'fields', 'rules_revision', 'physics_rolls' );
	if ( isset( $event['id'] ) ) { $keys[] = 'id'; }
	if ( array_keys( $event ) !== $keys || ! in_array( $event['visibility'] ?? null, array( 'group', 'private', 'gm' ), true ) ||
		! is_int( $event['recipient_id'] ?? null ) ||
		( 'private' === $event['visibility'] ? $event['recipient_id'] < 1 : 0 !== $event['recipient_id'] ) ||
		array( 'revision' => 0 ) !== ( $event['before'] ?? null ) || array( 'revision' => 0 ) !== ( $event['after'] ?? null ) ||
		array() !== ( $event['fields'] ?? null ) || ! isset( $event['physics_rolls'] ) || ! is_array( $event['physics_rolls'] ) ||
		! $event['physics_rolls'] || array_values( $event['physics_rolls'] ) !== $event['physics_rolls'] ) { return false; }
	$dice_count = 0;
	foreach ( $event['physics_rolls'] as $roll ) {
		if ( ! is_array( $roll ) || array( 'expression', 'modifier', 'total', 'groups' ) !== array_keys( $roll ) ||
			! is_string( $roll['expression'] ) || ! is_array( $roll['groups'] ) || array_values( $roll['groups'] ) !== $roll['groups'] ) { return false; }
		foreach ( $roll['groups'] as $group ) {
			if ( ! is_array( $group ) || array( 'sides', 'rolls' ) !== array_keys( $group ) ||
				! is_array( $group['rolls'] ) || array_values( $group['rolls'] ) !== $group['rolls'] ) { return false; }
		}
		$parsed = ps_pen_paper_parse_dice( $roll['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
		if ( is_wp_error( $parsed ) || ! ps_pen_paper_valid_loot_roll( $roll, $parsed ) ) { return false; }
		foreach ( $parsed['groups'] as $group ) { $dice_count += $group['count']; }
		if ( $dice_count > 100 ) { return false; }
	}
	return true;
}

// Called inside the physics transaction; only dice, not character or NPC sources, are published.
function ps_pen_paper_write_physics_roll_event_locked( $scope, $formula, $result, $owner_id, &$event_ids ) {
	if ( ! isset( $formula['roll_visibility'] ) ) { return true; }
	$rolls = array();
	foreach ( $result['steps'] as $step ) { if ( null !== $step['roll'] ) { $rolls[] = $step['roll']; } }
	if ( ! $rolls ) { return true; }
	$visibility = $formula['roll_visibility'];
	$rules = ps_pen_paper_get_rules( $scope->ID );
	if ( ! in_array( $visibility, ps_pen_paper_allowed_roll_visibilities( $rules ), true ) ) {
		return new WP_Error( 'physics_visibility_forbidden', __( 'Die Sichtbarkeit dieses Physikwurfs ist im aktuellen Regelwerk nicht erlaubt. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
	}
	$recipient = 'private' === $visibility ? (int) $owner_id : 0;
	$event = array( 'version' => 1, 'kind' => 'physics_roll', 'visibility' => $visibility, 'recipient_id' => $recipient,
		'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $scope->ID,
		'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(),
		'rules_revision' => $rules['revision'], 'physics_rolls' => $rolls );
	if ( ! ps_pen_paper_valid_physics_roll_event( $event ) ) { return ps_pen_paper_physics_conflict(); }
	$record = ps_pen_paper_insert_record( 'pspp_event', (int) $scope->ID, array(
		'_pspp_event' => $event, '_pspp_visibility' => $visibility, '_pspp_recipient' => (string) $recipient,
		'_pspp_actor' => (string) get_current_user_id(),
	) );
	if ( is_wp_error( $record ) ) { return $record; }
	$event_ids[] = $record;
	return true;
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

// Messages are frozen after redaction; group records never contain private source values.
function ps_pen_paper_write_physics_output_event_locked( $scope, $physics, $participants, $roll_owner, &$event_ids ) {
	$formula = $physics['formula'];
	if ( ! isset( $formula['output'] ) ) { return true; }
	$audience = $formula['output']['visibility'];
	$owners = array();
	foreach ( array( 'actor', 'target' ) as $role ) {
		$character = ps_pen_paper_get_character( $scope, $participants[ $role ] ?? 0 );
		$owners[ $role ] = $character ? (int) $character->post_author : 0;
	}
	if ( in_array( $audience, array( 'actor', 'target' ), true ) && ! $owners[ $audience ] ) {
		return new WP_Error( 'physics_output_recipient_missing', __( 'Für die Nachricht fehlt die gewählte handelnde oder betroffene Figur. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
	}
	$recipient = $owners[ $audience ] ?? 0;
	$gm = 'gm' === $audience;
	$visibility = $gm ? 'gm' : ( 'group' === $audience ? 'group' : 'owner' );
	$hidden = __( 'verborgen', 'ps-pen-paper' );
	$values = array( 'regel' => $formula['name'] );
	$all_visible = true;
	foreach ( $formula['terms'] as $index => $term ) {
		$type = $term['type'];
		$visible = $gm || 'constant' === $type;
		if ( 'dice' === $type ) {
			$visible = $gm || 'group' === ( $formula['roll_visibility'] ?? null ) ||
				( 'private' === ( $formula['roll_visibility'] ?? null ) && $recipient && $recipient === (int) $roll_owner );
		} elseif ( in_array( $type, array( 'actor_field', 'actor_item', 'used_item', 'target_field', 'target_item' ), true ) ) {
			$role = in_array( $type, array( 'target_field', 'target_item' ), true ) ? 'target' : 'actor';
			$visible = $gm || ( $recipient && $owners[ $role ] === $recipient );
		}
		$all_visible = $all_visible && $visible;
		$values[ 'schritt_' . ( $index + 1 ) ] = $visible ? (string) $physics['result']['steps'][ $index ]['value'] : $hidden;
	}
	$values['ergebnis'] = $all_visible ? (string) $physics['result']['total'] : $hidden;
	foreach ( $formula['effects'] ?? array() as $index => $effect ) {
		$step = $physics['effects'][ $index ] ?? null;
		$visible = $gm || ( $recipient && $owners[ $effect['role'] ] === $recipient && $all_visible );
		foreach ( array( 'vorher' => 'before', 'nachher' => 'after', 'aenderung' => 'change' ) as $part => $key ) {
			$value = $hidden;
			if ( $visible ) {
				$value = ! $step ? __( 'nicht angewendet', 'ps-pen-paper' ) :
					(string) ( 'change' === $key ? $step['after'] - $step['before'] : $step[ $key ] );
			}
			$values[ 'wirkung_' . ( $index + 1 ) . '_' . $part ] = $value;
		}
	}
	$text = preg_replace_callback( '/\{([a-z0-9_]+)\}/', static function ( $match ) use ( $values ) { return $values[ $match[1] ]; }, $formula['output']['text'] );
	$rules = ps_pen_paper_get_rules( $scope->ID );
	$event = array( 'version' => 1, 'kind' => 'physics_output', 'visibility' => $visibility, 'recipient_id' => $recipient,
		'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $scope->ID,
		'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(),
		'rules_revision' => $rules['revision'], 'physics_output' => array( 'execution_id' => $physics['id'], 'text' => $text ) );
	if ( ! ps_pen_paper_valid_physics_output_event( $event ) ) { return ps_pen_paper_physics_conflict(); }
	$record = ps_pen_paper_insert_record( 'pspp_event', (int) $scope->ID, array(
		'_pspp_event' => $event, '_pspp_visibility' => $visibility, '_pspp_recipient' => (string) $recipient,
		'_pspp_actor' => (string) get_current_user_id(),
	) );
	if ( is_wp_error( $record ) ) { return $record; }
	$event_ids[] = $record;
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
	if ( in_array( $data['version'] ?? null, array( 2, 3, 4 ), true ) ) {
		return ( $event['rules_revision'] ?? null ) === ( $data['rules']['revision'] ?? null ) &&
			( 2 === $data['version'] ? ps_pen_paper_valid_program_execution_receipt( $data ) : ps_pen_paper_valid_program_sequence_receipt( $data ) );
	}
	$keys = array( 'id', 'formula_id', 'formula', 'result', 'effects' );
	if ( array_key_exists( 'item_sources', $data ) ) { $keys[] = 'item_sources'; }
	if ( array_key_exists( 'npc_sources', $data ) ) { $keys[] = 'npc_sources'; }
	if ( $keys !== array_keys( $data ) ||
		! is_string( $data['id'] ) || ! wp_is_uuid( $data['id'] ) || ! is_string( $data['formula_id'] ) || ! wp_is_uuid( $data['formula_id'] ) ||
		! ps_pen_paper_universe_physics_valid_formula( $data['formula'] ) || true !== ( $data['formula']['active'] ?? null ) || ! isset( $data['formula']['effects'] ) ||
		! is_array( $data['result'] ) || array( 'total', 'steps' ) !== array_keys( $data['result'] ) ||
		! is_int( $data['result']['total'] ) || ! is_array( $data['result']['steps'] ) ||
		count( $data['result']['steps'] ) !== count( $data['formula']['terms'] ) ||
		array_values( $data['result']['steps'] ) !== $data['result']['steps'] || ! is_array( $data['effects'] ) ||
		array_values( $data['effects'] ) !== $data['effects'] ) { return false; }
	$item_terms = array();
	foreach ( $data['formula']['terms'] as $index => $term ) {
		if ( in_array( $term['type'], array( 'actor_item', 'target_item', 'used_item' ), true ) ) { $item_terms[] = $index; }
	}
	$item_sources = $data['item_sources'] ?? array();
	if ( ! is_array( $item_sources ) || array_values( $item_sources ) !== $item_sources || count( $item_sources ) !== count( $item_terms ) ) { return false; }
	foreach ( $item_sources as $index => $source ) {
		if ( ! is_array( $source ) || array( 'term_index', 'instance_id', 'name' ) !== array_keys( $source ) ||
			$source['term_index'] !== $item_terms[ $index ] || ! is_string( $source['instance_id'] ) || ! wp_is_uuid( $source['instance_id'] ) ||
			! is_string( $source['name'] ) || '' === trim( $source['name'] ) || strlen( $source['name'] ) > 200 ) { return false; }
	}
	$npc_terms = array();
	foreach ( $data['formula']['terms'] as $index => $term ) { if ( 'npc_value' === $term['type'] ) { $npc_terms[] = $index; } }
	$npc_sources = $data['npc_sources'] ?? array();
	if ( ! is_array( $npc_sources ) || array_values( $npc_sources ) !== $npc_sources || count( $npc_sources ) !== count( $npc_terms ) ) { return false; }
	foreach ( $npc_sources as $index => $source ) {
		if ( ! is_array( $source ) || array( 'term_index', 'name', 'revision', 'level' ) !== array_keys( $source ) ||
			$source['term_index'] !== $npc_terms[ $index ] || ! is_string( $source['name'] ) || '' === trim( $source['name'] ) ||
			strlen( $source['name'] ) > 200 || ! is_int( $source['revision'] ) || $source['revision'] < 1 ||
			( null !== $source['level'] && ( ! is_int( $source['level'] ) || $source['level'] < 0 || $source['level'] > 1000000 ) ) ) { return false; }
	}
	$total = 0; $sources = array();
	foreach ( $data['result']['steps'] as $index => $step ) {
		$term = $data['formula']['terms'][ $index ];
		if ( ! is_array( $step ) || array( 'term', 'value', 'roll', 'total' ) !== array_keys( $step ) ||
			$term !== $step['term'] || ! is_int( $step['value'] ) || abs( $step['value'] ) > 1000000 || ! is_int( $step['total'] ) ) { return false; }
		if ( 'dice' === $term['type'] ) {
			$parsed = ps_pen_paper_parse_dice( $term['value'], array( '4', '6', '8', '10', '12', '20', '100' ) );
			if ( ! ps_pen_paper_valid_loot_roll( $step['roll'], $parsed ) || $step['value'] !== $step['roll']['total'] ) { return false; }
		} elseif ( null !== $step['roll'] ) { return false; }
		elseif ( 'constant' === $term['type'] && $step['value'] !== $term['value'] ) { return false; }
		elseif ( 'constant' !== $term['type'] ) {
			$key = ps_pen_paper_universe_physics_field_key( $term );
			if ( isset( $sources[ $key ] ) && $sources[ $key ] !== $step['value'] ) { return false; }
			$sources[ $key ] = $step['value'];
		}
		$total = ps_pen_paper_physics_apply_term( $total, $term, $step['value'] );
		if ( is_wp_error( $total ) || abs( $total ) > 1000000 || $step['total'] !== $total ) { return false; }
	}
	$condition = $data['formula']['condition'];
	$met = 'always' === $condition['operator'] || ( 'gte' === $condition['operator'] && $total >= $condition['value'] ) ||
		( 'lte' === $condition['operator'] && $total <= $condition['value'] );
	if ( $total !== $data['result']['total'] || count( $data['effects'] ) !== ( $met ? count( $data['formula']['effects'] ) : 0 ) ) { return false; }
	foreach ( $data['effects'] as $index => $step ) {
		$effect = $data['formula']['effects'][ $index ];
		$percent = isset( $effect['basis'] );
		$keys = array( 'role', 'field_id', 'name', 'field', 'before', 'after' );
		if ( $percent ) { $keys[] = 'basis_value'; }
		if ( ! is_array( $step ) || $keys !== array_keys( $step ) ||
			$step['role'] !== $effect['role'] || $step['field_id'] !== $effect['field'] ||
			! is_string( $step['name'] ) || ! is_string( $step['field'] ) ||
			strlen( $step['name'] ) > 1000 || strlen( $step['field'] ) > 1000 ||
			! is_int( $step['before'] ) || ! is_int( $step['after'] ) ) { return false; }
		if ( $percent && ( ! is_int( $step['basis_value'] ) || abs( $step['basis_value'] ) > 1000000 ||
			( 'current' === $effect['basis'] && $step['basis_value'] !== $step['before'] ) ) ) { return false; }
		$expected = ps_pen_paper_physics_effect_after( $effect, $step['before'], $total, $percent ? $step['basis_value'] : null );
		if ( is_wp_error( $expected ) || $step['after'] !== $expected ) { return false; }
	}
	return true;
}

function ps_pen_paper_valid_program_execution_receipt( $data, $event = null, $event_tags = null, $facts = array() ) {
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
		count( $data['result']['trace'] ), $event, $event_tags, ps_pen_paper_allowed_dice_mechanics( $data['rules'] ), true );
	return ! is_wp_error( $result ) && $result === $data['result'];
}

function ps_pen_paper_valid_program_sequence_receipt( $data ) {
	$keys = array( 'version', 'id', 'program_id', 'rules', 'bounds', 'result', 'programs', 'triggers', 'sequence' );
	if ( is_array( $data ) && 4 === ( $data['version'] ?? null ) ) { $keys[] = 'catalogue_sources'; }
	if ( ! is_array( $data ) || $keys !== array_keys( $data ) ||
		! in_array( $data['version'], array( 3, 4 ), true ) || ! is_string( $data['id'] ) || ! wp_is_uuid( $data['id'] ) ||
		! is_string( $data['program_id'] ) || ! wp_is_uuid( $data['program_id'] ) ||
		! is_array( $data['programs'] ) || ! is_array( $data['triggers'] ) || ! is_array( $data['sequence'] ) ||
		array( 'event', 'event_tags', 'global_runs', 'result' ) !== array_keys( $data['sequence'] ) ||
		! is_array( $data['sequence']['global_runs'] ) ||
		array_values( $data['sequence']['global_runs'] ) !== $data['sequence']['global_runs'] ||
		$data['result'] !== $data['sequence']['result'] ||
		( $data['programs'][ $data['program_id'] ] ?? null ) !== ( $data['result']['program'] ?? null ) ||
		array( 'event' => 'program_execution', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
			'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null ) !== $data['sequence']['event'] ) { return false; }
	$facts = array();
	if ( 4 === $data['version'] ) {
		if ( ! ps_pen_paper_physics_program_valid( $data['result']['program'] ?? null ) ||
			! ps_pen_paper_physics_programs_valid( $data['programs'] ) ) { return false; }
		$source_keys = ps_pen_paper_physics_program_catalogue_keys( $data['result']['program'], $data['programs'], $data['triggers'], $data['program_id'] );
		if ( ! $source_keys ) { return false; }
		$facts = ps_pen_paper_physics_program_catalogue_facts( $source_keys, $data['catalogue_sources'] );
		if ( is_wp_error( $facts ) ) { return false; }
	}
	$runs = $data['sequence']['global_runs'];
	foreach ( $runs as $run ) {
		if ( ! is_array( $run ) || ! is_string( $run['id'] ?? null ) || ! is_array( $run['result'] ?? null ) ||
			! ps_pen_paper_valid_program_execution_receipt( array( 'version' => 2, 'id' => $data['id'], 'program_id' => $run['id'],
				'rules' => $data['rules'], 'bounds' => $data['bounds'], 'result' => $run['result'] ),
				$data['sequence']['event'], $data['sequence']['event_tags'], $facts ) ) { return false; }
	}
	if ( ! ps_pen_paper_valid_program_execution_receipt( array( 'version' => 2, 'id' => $data['id'], 'program_id' => $data['program_id'],
		'rules' => $data['rules'], 'bounds' => $data['bounds'], 'result' => $data['result'] ),
		$data['sequence']['event'], $data['sequence']['event_tags'], $facts ) ) { return false; }
	$first = $runs ? $runs[0]['result'] : $data['result'];
	$seconds = (int) ini_get( 'max_execution_time' );
	$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
	$replay = ps_pen_paper_physics_program_event_replay( $data['result']['program'], $data['programs'], $data['triggers'],
		$data['sequence']['event_tags'], $data['sequence']['event'], $first['facts'], $first['before'], $data['rules']['dice'],
		$data['program_id'], $data['sequence'], $deadline, ps_pen_paper_allowed_dice_mechanics( $data['rules'] ), true );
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
				__( 'Das Endergebnis der Makrokette muss %s sein. Es wurde nichts übernommen.', 'ps-pen-paper' ), $labels[ $result_type ]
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
		'program_id' => $program_id, 'revision' => $revision, 'epoch' => $epoch, 'participants' => $participants, 'details' => $details,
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
		( $preview['participants'] ?? null ) !== $participants || ( $preview['details']['result']['program'] ?? null ) !== $program ||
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
				$physics = array( 'version' => 2, 'id' => $token, 'program_id' => $preview['program_id'],
					'rules' => $details['rules'], 'bounds' => $details['bounds'], 'result' => $details['result'] );
				if ( isset( $details['sequence'] ) ) {
					$physics['version'] = 3; $physics['programs'] = $details['programs'];
					$physics['triggers'] = $details['triggers']; $physics['sequence'] = $details['sequence'];
				}
				if ( isset( $details['catalogue_sources'] ) ) {
					$physics['version'] = 4; $physics['catalogue_sources'] = $details['catalogue_sources'];
				}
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

function ps_pen_paper_execute_universe_physics_preview( $universe_id, $token ) {
	if ( ! is_int( $universe_id ) || ! is_string( $token ) || ! wp_is_uuid( $token ) ) { return ps_pen_paper_physics_conflict(); }
	$preview = get_transient( 'pspp_physics_preview_' . $token );
	if ( ! is_array( $preview ) || ( $preview['user_id'] ?? null ) !== get_current_user_id() ||
		( $preview['universe_id'] ?? null ) !== $universe_id || ! isset( $preview['expires'] ) ||
		! is_int( $preview['expires'] ) || $preview['expires'] < time() || empty( $preview['states'] ) ||
		! isset( $preview['gear_snapshots'], $preview['item_sources'], $preview['npc_snapshots'], $preview['npc_sources'], $preview['shared_aliases'], $preview['shared_bases'] ) ||
		! is_array( $preview['gear_snapshots'] ) || ! is_array( $preview['item_sources'] ) || ! is_array( $preview['npc_snapshots'] ) || ! is_array( $preview['npc_sources'] ) || ! is_array( $preview['shared_aliases'] ) || ! is_array( $preview['shared_bases'] ) ||
		empty( $preview['effects']['met'] ) || true !== ( $preview['formula']['active'] ?? null ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) { return ps_pen_paper_physics_conflict(); }
	foreach ( $preview['formula']['terms'] as $term ) {
		if ( 'used_item' === $term['type'] ) { return ps_pen_paper_physics_conflict(); }
	}
	$ids = array_keys( $preview['states'] );
	foreach ( $ids as $id ) { if ( ! is_int( $id ) || $id < 1 ) { return ps_pen_paper_physics_conflict(); } }
	$npc_ids = array_keys( $preview['npc_snapshots'] );
	foreach ( $npc_ids as $id ) { if ( ! is_int( $id ) || $id < 1 ) { return ps_pen_paper_physics_conflict(); } }
	$alias_ids = array_keys( $preview['shared_aliases'] );
	foreach ( $alias_ids as $id ) { if ( ! is_int( $id ) || $id < 1 ) { return ps_pen_paper_physics_conflict(); } }
	$base_ids = array_keys( $preview['shared_bases'] );
	foreach ( $base_ids as $id ) { if ( ! is_int( $id ) || $id < 1 ) { return ps_pen_paper_physics_conflict(); } }
	$universe = ps_pen_paper_get_universe( $universe_id );
	$campaign_id = $preview['campaign_id'] ?? 0;
	if ( ! is_int( $campaign_id ) || $campaign_id < 0 ) { return ps_pen_paper_physics_conflict(); }
	$campaign = $campaign_id ? ps_pen_paper_get_campaign( $campaign_id ) : null;
	$scope = ps_pen_paper_physics_scope( $universe, $campaign );
	if ( ( $campaign_id && ! $campaign ) || is_wp_error( $scope ) ) { return ps_pen_paper_physics_conflict(); }
	$event_ids = array();
	try {
		return ps_pen_paper_adventure_action_transaction( $scope, array_merge( $ids, $npc_ids, $alias_ids, $base_ids, array( $universe_id ) ), (int) $scope->ID, function () use ( $universe_id, $campaign_id, $token, $preview, $ids, $npc_ids, $base_ids, &$event_ids ) {
			$universe = ps_pen_paper_get_universe( $universe_id );
			$campaign = $campaign_id ? ps_pen_paper_get_campaign( $campaign_id ) : null;
			$scope = ps_pen_paper_physics_scope( $universe, $campaign );
			if ( ( $campaign_id && ! $campaign ) || is_wp_error( $scope ) || $preview['expires'] < time() ||
				ps_pen_paper_scope_epoch( $universe_id ) !== $preview['epoch'] ||
				( $campaign_id && ps_pen_paper_scope_epoch( $campaign_id ) !== ( $preview['campaign_epoch'] ?? null ) ) ) { return ps_pen_paper_physics_conflict(); }
			$document = ps_pen_paper_universe_document( $universe_id );
			$rules = ps_pen_paper_get_rules( $scope->ID );
			if ( is_wp_error( $document ) || (string) $document['revision'] !== $preview['revision'] ||
				( $document['physics_formulas'][ $preview['formula_id'] ] ?? null ) !== $preview['formula'] || $rules !== $preview['rules'] ) {
				return ps_pen_paper_physics_conflict();
			}
			foreach ( $ids as $id ) {
				$character = ps_pen_paper_get_character( $scope, $id );
				$current = $character ? ps_pen_paper_raw_character_state( $id ) : null;
				if ( ! $character || is_wp_error( $current ) || $current !== $preview['states'][ $id ] ) { return ps_pen_paper_physics_conflict(); }
			}
			foreach ( $base_ids as $id ) {
				$base = ps_pen_paper_get_character( $universe, $id );
				$current = $base ? ps_pen_paper_raw_character_state( $id ) : null;
				if ( ! $base || is_wp_error( $current ) || $current !== $preview['shared_bases'][ $id ]['state'] ) { return ps_pen_paper_physics_conflict(); }
			}
			foreach ( $preview['gear_snapshots'] as $id => $previous_gear ) {
				$gear = ps_pen_paper_gear_state( $id );
				if ( is_wp_error( $gear ) || $gear !== $previous_gear ) { return ps_pen_paper_physics_conflict(); }
			}
			foreach ( $npc_ids as $id ) {
				$npc = ps_pen_paper_get_npc( $universe, $id );
				if ( is_wp_error( $npc ) || $npc !== $preview['npc_snapshots'][ $id ] ) { return ps_pen_paper_physics_conflict(); }
			}
			$fields = ps_pen_paper_universe_physics_resolve_fields( $universe, $preview['formula']['terms'], $preview['participants'], $campaign );
			if ( is_wp_error( $fields ) || $fields !== $preview['field_values'] ) { return ps_pen_paper_physics_conflict(); }
			$effects = ps_pen_paper_universe_physics_preview_effects( $universe, $preview['formula'], $preview['participants'], $preview['result']['total'], $campaign );
			if ( is_wp_error( $effects ) ) { return $effects; }
			if ( $effects !== $preview['effects'] || ! $effects['met'] ) { return ps_pen_paper_physics_conflict(); }
			$alias_sources = $campaign_id ? $base_ids : array_keys( $effects['states'] );
			$aliases = $alias_sources ? ps_pen_paper_physics_shared_sources( $universe_id, $alias_sources ) : array();
			if ( is_wp_error( $aliases ) ) { return $aliases; }
			if ( $aliases !== $preview['shared_aliases'] ) { return ps_pen_paper_physics_conflict(); }
			$event = array( 'version' => 1, 'kind' => 'physics_executed', 'visibility' => 'gm', 'recipient_id' => 0,
				'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $scope->ID,
				'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(), 'rules_revision' => $rules['revision'],
				'physics' => array( 'id' => $token, 'formula_id' => $preview['formula_id'], 'formula' => $preview['formula'],
					'result' => $preview['result'], 'effects' => $effects['steps'] ) );
			if ( $preview['item_sources'] ) { $event['physics']['item_sources'] = $preview['item_sources']; }
			if ( $preview['npc_sources'] ) { $event['physics']['npc_sources'] = $preview['npc_sources']; }
			if ( ! ps_pen_paper_valid_physics_execution_event( $event ) ) { return ps_pen_paper_physics_conflict(); }
			$recipient_character = ps_pen_paper_get_character( $scope, $preview['participants']['target'] ?? 0 );
			if ( ! $recipient_character ) { $recipient_character = ps_pen_paper_get_character( $scope, $preview['participants']['actor'] ?? 0 ); }
			$owner_id = $recipient_character ? (int) $recipient_character->post_author : get_current_user_id();
			$output = ps_pen_paper_write_physics_output_event_locked( $scope, $event['physics'], $preview['participants'], $owner_id, $event_ids );
			if ( is_wp_error( $output ) ) { return $output; }
			$roll_event = ps_pen_paper_write_physics_roll_event_locked( $scope, $preview['formula'], $preview['result'], $owner_id, $event_ids );
			if ( is_wp_error( $roll_event ) ) { return $roll_event; }
			$written = ps_pen_paper_write_physics_states_locked( $scope, $universe, $preview['states'], $effects, $preview['participants'], $preview['shared_bases'], $token, $event_ids );
			if ( is_wp_error( $written ) ) { return $written; }
			foreach ( $aliases as $id => $alias ) {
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
			$record = ps_pen_paper_insert_record( 'pspp_event', (int) $scope->ID, array(
				'_pspp_event' => $event, '_pspp_visibility' => 'gm', '_pspp_recipient' => '0', '_pspp_actor' => (string) get_current_user_id(),
			) );
			if ( is_int( $record ) ) { $event_ids[] = $record; }
			return $record;
		} );
	} finally {
		foreach ( $ids as $id ) { clean_post_cache( $id ); }
		foreach ( $base_ids as $id ) { clean_post_cache( $id ); }
		foreach ( $event_ids as $id ) { clean_post_cache( $id ); }
	}
}
