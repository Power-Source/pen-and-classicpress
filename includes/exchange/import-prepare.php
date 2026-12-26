<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_prepare_import_error( $message = null ) {
	return new WP_Error( 'invalid_import', null === $message
		? __( 'Die Sicherungsdaten sind unvollständig, ungültig oder besitzen nicht auflösbare Verknüpfungen.', 'ps-pen-paper' )
		: $message );
}

function ps_pen_paper_prepare_import_known_meta() {
	return array(
		'_pspp_condition_policy', '_pspp_physics', '_pspp_rulebook',
		'_pspp_play_result',
		'_pspp_gm', '_pspp_player', '_pspp_access', '_pspp_membership', '_pspp_archived', '_pspp_rules', '_pspp_campaign_lifecycle',
		'_pspp_universe_link', '_pspp_universe', '_pspp_turn', '_pspp_scene_selection', '_pspp_backdrop',
		'_pspp_style', '_pspp_sheet_style', '_pspp_equipment_schema', '_pspp_currency', '_pspp_wallet', '_pspp_context_help',
		'_pspp_trade_policy', '_pspp_character', '_pspp_gear', '_pspp_portrait', '_pspp_event', '_pspp_roll',
		'_pspp_visibility', '_pspp_recipient', '_pspp_actor', '_pspp_scene', '_pspp_folio', '_pspp_npc',
		'_pspp_wiki', '_pspp_wiki_entry', '_pspp_wiki_owner', '_pspp_item', '_pspp_loot_table',
		'_pspp_loot_run', '_pspp_trade', '_pspp_adventure', '_pspp_adventure_run', '_pspp_adventure_group',
		'_pspp_import_epoch', '_pspp_import_receipt', '_pspp_import_backup', '_pspp_import_archive',
		'_pspp_invitations', '_pspp_wiki_links', '_pspp_handout_asset', '_pspp_gallery_key',
		'_pspp_item_origin', '_pspp_transfer_receipts',
		'_pspp_character_policy', '_pspp_member_invitations', '_pspp_universe_members',
		'_pspp_game_round', '_pspp_item_action_policy',
		'_pspp_play_options', '_pspp_play_round', '_pspp_play_token', '_pspp_play_origin',
	);
}

function ps_pen_paper_prepare_import_type_meta() {
	$campaign = array( '_pspp_condition_policy', '_pspp_physics', '_pspp_rulebook', '_pspp_gm', '_pspp_player', '_pspp_access', '_pspp_membership', '_pspp_archived', '_pspp_campaign_lifecycle',
		'_pspp_rules', '_pspp_invitations', '_pspp_wiki_links', '_pspp_universe_link', '_pspp_turn', '_pspp_scene_selection', '_pspp_backdrop',
		'_pspp_style', '_pspp_sheet_style', '_pspp_equipment_schema', '_pspp_currency', '_pspp_trade_policy', '_pspp_context_help',
		'_pspp_import_epoch', '_pspp_import_receipt', '_pspp_import_backup', '_pspp_import_archive', '_pspp_member_invitations', '_pspp_game_round', '_pspp_item_action_policy',
		'_pspp_play_options', '_pspp_play_round', '_pspp_play_token' );
	$universe = array( '_pspp_condition_policy', '_pspp_rulebook', '_pspp_rules', '_pspp_universe', '_pspp_backdrop', '_pspp_style', '_pspp_sheet_style', '_pspp_equipment_schema',
		'_pspp_currency', '_pspp_trade_policy', '_pspp_context_help', '_pspp_wiki', '_pspp_import_epoch', '_pspp_import_receipt',
		'_pspp_import_backup', '_pspp_import_archive', '_pspp_character_policy', '_pspp_member_invitations', '_pspp_universe_members', '_pspp_item_action_policy' );
	return array(
		'pspp_campaign' => $campaign,
		'pspp_universe' => $universe,
		'pspp_character' => array( '_pspp_character', '_pspp_play_result', '_pspp_gear', '_pspp_wallet', '_pspp_portrait', '_pspp_transfer_receipts', '_pspp_import_archive' ),
		'pspp_roll' => array( '_pspp_roll', '_pspp_visibility', '_pspp_recipient', '_pspp_actor', '_pspp_import_archive' ),
		'pspp_event' => array( '_pspp_event', '_pspp_visibility', '_pspp_recipient', '_pspp_actor', '_pspp_import_archive' ),
		'pspp_asset' => array( '_pspp_import_archive', '_pspp_handout_asset', '_pspp_gallery_key' ),
		'pspp_scene' => array( '_pspp_scene', '_pspp_import_archive' ),
		'pspp_folio' => array( '_pspp_folio', '_pspp_import_archive' ),
		'pspp_npc' => array( '_pspp_npc', '_pspp_import_archive' ),
		'pspp_wiki_entry' => array( '_pspp_wiki_entry', '_pspp_import_archive' ),
		'pspp_item' => array( '_pspp_item', '_pspp_item_origin', '_pspp_import_archive' ),
		'pspp_loot_table' => array( '_pspp_loot_table', '_pspp_import_archive' ),
		'pspp_loot_run' => array( '_pspp_loot_run', '_pspp_import_archive' ),
		'pspp_trade' => array( '_pspp_trade', '_pspp_import_archive' ),
		'pspp_adventure' => array( '_pspp_adventure', '_pspp_import_archive', '_pspp_play_origin' ),
		'pspp_adventure_run' => array( '_pspp_adventure_run', '_pspp_import_archive' ),
		'pspp_adventure_group' => array( '_pspp_adventure_group', '_pspp_import_archive' ),
	);
}

function ps_pen_paper_prepare_import_scope( $record, $records ) {
	if ( 'pspp_campaign' === $record['type'] ) { return $record['id']; }
	if ( 'pspp_universe' === $record['type'] ) { return $record['id']; }
	return isset( $records[ $record['parent_id'] ] ) ? $record['parent_id'] : 0;
}

function ps_pen_paper_prepare_import_mapped_user( $source_id, $options ) {
	if ( 0 === $source_id ) { return 0; }
	if ( ! isset( $options['users'][ $source_id ] ) ) { return new WP_Error( 'invalid_import', 'Missing user mapping.' ); }
	$mapped = $options['users'][ $source_id ];
	if ( -1 === $mapped ) {
		return ps_pen_paper_prepare_import_error();
	}
	return $mapped > 0 ? $mapped : ps_pen_paper_prepare_import_error();
}

function ps_pen_paper_prepare_import_historical_snapshot_user( $source_id, $options, &$archive, $path ) {
	if ( 0 === $source_id ) { return 0; }
	if ( ! isset( $options['users'][ $source_id ] ) ) { return ps_pen_paper_prepare_import_error(); }
	$mapped = $options['users'][ $source_id ];
	if ( -1 !== $mapped ) { return $mapped > 0 ? $mapped : ps_pen_paper_prepare_import_error(); }
	$archive['references'][] = array( 'kind' => 'historical_user', 'path' => $path, 'source_id' => $source_id );
	$archive['warnings'][] = __( 'Eine historische Benutzer-ID blieb ausschließlich als Herkunftsangabe erhalten; sie wird nicht als Zielkonto aufgelöst.', 'ps-pen-paper' );
	return $source_id;
}

function ps_pen_paper_prepare_import_historical_header_user( $source_id, $options, &$archive, $path ) {
	if ( 0 === $source_id ) { return 0; }
	if ( ! isset( $options['users'][ $source_id ] ) ) { return ps_pen_paper_prepare_import_error(); }
	if ( -1 === $options['users'][ $source_id ] ) {
		$archive['references'][] = array( 'kind' => 'unmapped_historical_user', 'path' => $path, 'source_id' => $source_id );
		$archive['warnings'][] = __( 'Ein nicht zugeordnetes historisches Konto wurde aus aktiven Protokollköpfen entfernt und nur als private Herkunftsreferenz archiviert.', 'ps-pen-paper' );
		return 0;
	}
	return ps_pen_paper_prepare_import_mapped_user( $source_id, $options );
}

function ps_pen_paper_prepare_import_id( $source_id, $expected_type, $records, $id_map, $source_scope = null ) {
	if ( ! is_int( $source_id ) || $source_id < 1 || ! isset( $id_map[ $source_id ] ) ||
		! is_int( $id_map[ $source_id ] ) || $id_map[ $source_id ] < 1 ) { return ps_pen_paper_prepare_import_error(); }
	if ( isset( $records[ $source_id ] ) ) {
		if ( $expected_type && $expected_type !== $records[ $source_id ]['type'] ) { return ps_pen_paper_prepare_import_error(); }
		if ( null !== $source_scope && $source_scope !== $records[ $source_id ]['parent_id'] &&
			$source_scope !== $records[ $source_id ]['id'] ) { return ps_pen_paper_prepare_import_error(); }
	}
	return $id_map[ $source_id ];
}

function ps_pen_paper_prepare_import_asset( $source_id, $scope_id, $records, $id_map ) {
	if ( 0 === $source_id ) { return 0; }
	if ( ! isset( $records[ $source_id ] ) || 'pspp_asset' !== $records[ $source_id ]['type'] ||
		'private' !== $records[ $source_id ]['status'] || $records[ $source_id ]['parent_id'] !== $scope_id ) { return ps_pen_paper_prepare_import_error(); }
	return ps_pen_paper_prepare_import_id( $source_id, 'pspp_asset', $records, $id_map, $scope_id );
}

function ps_pen_paper_prepare_import_asset_value( &$source_id, $scope_id, $records, $id_map, $options, &$archive, $path ) {
	if ( 0 === $source_id ) { return true; }
	if ( 'bind' === $options['universe_mode'] && isset( $records[ $scope_id ] ) &&
		$scope_id === (int) $records[ $scope_id ]['id'] &&
		'pspp_universe' === $records[ $scope_id ]['type'] ) {
		return new WP_Error( 'unresolved_bound_asset', __( 'Der Import verweist auf ein aktives Bild aus dem gebundenen, nicht überschriebenen Universum. Entferne oder ersetze diesen Bildverweis im Export oder importiere das Universum als Kopie; ein aktives Bild wird nicht stillschweigend entfernt.', 'ps-pen-paper' ) );
	}
	$asset = ps_pen_paper_prepare_import_asset( $source_id, $scope_id, $records, $id_map );
	if ( is_wp_error( $asset ) ) { return $asset; }
	$source_id = $asset;
	return true;
}

function ps_pen_paper_prepare_import_remap_item_snapshot( &$instance, $records, $id_map, $options, &$archive, $path ) {
	if ( ! is_array( $instance ) || ! isset( $instance['scope_id'], $instance['item']['asset_id'] ) ) {
		return ps_pen_paper_prepare_import_error();
	}
	$scope_id = $instance['scope_id'];
	if ( ! is_int( $scope_id ) || ! isset( $records[ $scope_id ] ) ||
		! in_array( $records[ $scope_id ]['type'], array( 'pspp_campaign', 'pspp_universe' ), true ) ||
		! isset( $id_map[ $scope_id ] ) ) { return ps_pen_paper_prepare_import_error(); }
	$result = ps_pen_paper_prepare_import_asset_value( $instance['item']['asset_id'], $scope_id,
		$records, $id_map, $options, $archive, $path . '.item.asset_id' );
	if ( is_wp_error( $result ) ) { return $result; }
	$instance['scope_id'] = $id_map[ $scope_id ];
	return true;
}

function ps_pen_paper_prepare_import_scene( $source_id, $scope_id, $records, $id_map ) {
	if ( 0 === $source_id ) { return 0; }
	if ( ! isset( $records[ $source_id ] ) || 'pspp_scene' !== $records[ $source_id ]['type'] ||
		'private' !== $records[ $source_id ]['status'] || $records[ $source_id ]['parent_id'] !== $scope_id ) { return ps_pen_paper_prepare_import_error(); }
	return ps_pen_paper_prepare_import_id( $source_id, 'pspp_scene', $records, $id_map, $scope_id );
}

function ps_pen_paper_prepare_import_scene_objects( &$snapshot, $records, $id_map, $options, &$archive, $path ) {
	foreach ( $snapshot['tokens'] ?? array() as $index => $token ) {
		foreach ( $token['object']['items'] ?? array() as $id => $instance ) {
			$result = ps_pen_paper_prepare_import_remap_item_snapshot( $snapshot['tokens'][ $index ]['object']['items'][ $id ],
				$records, $id_map, $options, $archive, $path . '.tokens.' . $index . '.object.items.' . $id );
			if ( is_wp_error( $result ) ) { return $result; }
		}
	}
	return true;
}

function ps_pen_paper_prepare_import_remap_scene_snapshot( &$snapshot, $scope_id, $records, $id_map, $options = null, &$archive = null, $path = '' ) {
	if ( ! is_array( $snapshot ) ) { return ps_pen_paper_prepare_import_error(); }
	if ( isset( $snapshot['asset_id'] ) ) {
		$asset = ps_pen_paper_prepare_import_asset( $snapshot['asset_id'], $scope_id, $records, $id_map );
		if ( is_wp_error( $asset ) ) { return $asset; }
		$snapshot['asset_id'] = $asset;
	}
	foreach ( $snapshot['tokens'] ?? array() as $index => $token ) {
		if ( $token['owner_id'] && null !== $options ) {
			$owner = ps_pen_paper_prepare_import_mapped_user( $token['owner_id'], $options );
			if ( is_wp_error( $owner ) ) { return $owner; }
			$snapshot['tokens'][ $index ]['owner_id'] = $owner;
		}
		if ( isset( $token['adventure_image'] ) ) {
			$asset = ps_pen_paper_prepare_import_asset( $token['adventure_image']['asset_id'], $scope_id, $records, $id_map );
			if ( is_wp_error( $asset ) ) { return $asset; }
			$snapshot['tokens'][ $index ]['adventure_image']['asset_id'] = $asset;
		}
		if ( ! isset( $token['entity_id'] ) ) { continue; }
		$type = 'player' === $token['type'] ? 'pspp_character' : 'pspp_npc';
		$source = $token['entity_id'];
		if ( ! isset( $records[ $source ] ) || 'private' !== $records[ $source ]['status'] ) { return ps_pen_paper_prepare_import_error(); }
		$mapped = ps_pen_paper_prepare_import_id( $source, $type, $records, $id_map, $scope_id );
		if ( is_wp_error( $mapped ) ) { return $mapped; }
		$snapshot['tokens'][ $index ]['entity_id'] = $mapped;
	}
	foreach ( $snapshot['tokens'] ?? array() as $token ) {
		if ( isset( $token['object'] ) && ( null === $options || null === $archive ) ) { return ps_pen_paper_prepare_import_error(); }
	}
	if ( null !== $options && null !== $archive ) {
		$result = ps_pen_paper_prepare_import_scene_objects( $snapshot, $records, $id_map, $options, $archive, $path );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	return true;
}

function ps_pen_paper_prepare_import_remap_adventure_graph( &$graph, $scope_id, $records, $id_map, $options = null, &$archive = null, $path = '' ) {
	if ( ! is_array( $graph ) || ! isset( $graph['start_scene'], $graph['edges'] ) || ! is_array( $graph['edges'] ) ) {
		return ps_pen_paper_prepare_import_error();
	}
	$scene_map = array();
	if ( isset( $graph['scenes'] ) ) {
		if ( ! is_array( $graph['scenes'] ) ) { return ps_pen_paper_prepare_import_error(); }
		foreach ( $graph['scenes'] as $scene_id => &$scene ) {
			$scene_id = (int) $scene_id;
			$mapped = ps_pen_paper_prepare_import_scene( $scene_id, $scope_id, $records, $id_map );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			$scene_map[ $scene_id ] = $mapped;
			$check = ps_pen_paper_prepare_import_remap_scene_snapshot( $scene, $scope_id, $records, $id_map, $options, $archive, $path . '.scenes.' . $scene_id );
			if ( is_wp_error( $check ) ) { return $check; }
		}
		unset( $scene );
		$scenes = array();
		foreach ( $graph['scenes'] as $scene_id => $scene ) { $scenes[ $scene_map[ (int) $scene_id ] ] = $scene; }
		$graph['scenes'] = $scenes;
	}
	$start = ps_pen_paper_prepare_import_scene( (int) $graph['start_scene'], $scope_id, $records, $id_map );
	if ( is_wp_error( $start ) ) { return $start; }
	$graph['start_scene'] = $start;
	if ( isset( $graph['scenario'] ) ) {
		if ( $graph['scenario']['chapter_id'] ) {
			$mapped = ps_pen_paper_prepare_import_id( $graph['scenario']['chapter_id'], 'pspp_folio', $records, $id_map, $scope_id );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			$graph['scenario']['chapter_id'] = $mapped;
		}
		foreach ( $graph['scenario']['prerequisites'] as &$row ) {
			$mapped = ps_pen_paper_prepare_import_id( $row['adventure_id'], 'pspp_adventure', $records, $id_map, $scope_id );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			$row['adventure_id'] = $mapped;
		}
		unset( $row );
	}
	foreach ( $graph['encounters'] ?? array() as $index => $encounter ) {
		foreach ( $encounter['phases'] as $phase => $id ) {
			$mapped = ps_pen_paper_prepare_import_scene( $id, $scope_id, $records, $id_map );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			$graph['encounters'][ $index ]['phases'][ $phase ] = $mapped;
		}
	}
	foreach ( $graph['edges'] as &$edge ) {
		foreach ( array( 'from_scene', 'success_scene', 'failure_scene' ) as $key ) {
			if ( ! isset( $edge[ $key ] ) || ! is_int( $edge[ $key ] ) ) { return ps_pen_paper_prepare_import_error(); }
			if ( 0 === $edge[ $key ] ) { continue; }
			$mapped = ps_pen_paper_prepare_import_scene( $edge[ $key ], $scope_id, $records, $id_map );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			$edge[ $key ] = $mapped;
		}
	}
	unset( $edge );
	return true;
}

function ps_pen_paper_prepare_import_remap_item_provenance_currency( &$value, $records, $id_map ) {
	if ( is_array( $value ) && isset( $value['scope_id'], $value['document'] ) && is_array( $value['document'] ) &&
		is_int( $value['scope_id'] ) && $value['scope_id'] > 0 ) {
		if ( isset( $id_map[ $value['scope_id'] ] ) && isset( $records[ $value['scope_id'] ] ) &&
			in_array( $records[ $value['scope_id'] ]['type'], array( 'pspp_campaign', 'pspp_universe' ), true ) ) {
			$value['scope_id'] = $id_map[ $value['scope_id'] ];
		} else { return ps_pen_paper_prepare_import_error(); }
	}
	return true;
}

function ps_pen_paper_prepare_import_source_currency( $source_scope, $parsed, $id_map, $options ) {
	if ( ! isset( $parsed['records'][ $source_scope ] ) ||
		! in_array( $parsed['records'][ $source_scope ]['type'], array( 'pspp_campaign', 'pspp_universe' ), true ) ||
		! isset( $id_map[ $source_scope ] ) ) { return ps_pen_paper_prepare_import_error(); }
	if ( 'bind' === $options['universe_mode'] && $source_scope === $parsed['universe_id'] ) {
		$currency = ps_pen_paper_currency_document( $id_map[ $source_scope ] );
	} else {
		$currency = ps_pen_paper_import_meta( $parsed, $source_scope, '_pspp_currency' );
	}
	if ( is_wp_error( $currency ) || ! ps_pen_paper_valid_currency( $currency ) || $currency['revision'] < 1 ) {
		return ps_pen_paper_prepare_import_error();
	}
	return $currency;
}

function ps_pen_paper_prepare_import_remap_reward( &$reward, $scope_id, $records, $id_map, $options, &$archive, $path ) {
	if ( null === $reward ) { return true; }
	if ( ! is_array( $reward ) || ! isset( $reward['source'] ) || ! is_array( $reward['source'] ) ) { return ps_pen_paper_prepare_import_error(); }
	$source =& $reward['source'];
	if ( 'table' === ( $source['kind'] ?? null ) ) {
		$table = ps_pen_paper_prepare_import_loot_id( $source['id'], $scope_id, $records, $id_map );
		if ( is_wp_error( $table ) ) { return $table; }
		$source['id'] = $table;
		$mapped = ps_pen_paper_prepare_import_loot_snapshot( $source['table'], $scope_id, $records, $id_map, $options, $archive, $path . '.source.table' );
		if ( is_wp_error( $mapped ) ) { return $mapped; }
		$source['table'] = $mapped;
	} elseif ( 'fixed' === ( $source['kind'] ?? null ) ) {
		if ( is_array( $source['currency'] ) ) {
			$currency = ps_pen_paper_prepare_import_remap_item_provenance_currency( $source['currency'], $records, $id_map );
			if ( is_wp_error( $currency ) ) { return $currency; }
		}
		if ( null !== $source['item'] ) {
			$result = ps_pen_paper_prepare_import_remap_item_snapshot( $source['item'], $records, $id_map, $options, $archive, $path . '.source.item' );
			if ( is_wp_error( $result ) ) { return $result; }
		}
	}
	return true;
}

function ps_pen_paper_prepare_import_loot_id( $id, $scope, $records, $id_map ) {
	$owner = $records[ $id ]['parent_id'] ?? $scope;
	if ( $owner !== $scope && ( 'pspp_campaign' !== ( $records[ $scope ]['type'] ?? '' ) ||
		'pspp_universe' !== ( $records[ $owner ]['type'] ?? '' ) ) ) { return ps_pen_paper_prepare_import_error(); }
	return ps_pen_paper_prepare_import_id( $id, 'pspp_loot_table', $records, $id_map, $owner );
}

function ps_pen_paper_prepare_import_loot_snapshot( $state, $scope, $records, $id_map, $options, &$archive, $path ) {
	return ps_pen_paper_loot_snapshot_map( $state,
		function ( &$item ) use ( $records, $id_map, $options, &$archive, $path ) {
			return ps_pen_paper_prepare_import_remap_item_snapshot( $item, $records, $id_map, $options, $archive, $path . '.item' );
		},
		function ( &$currency ) use ( $records, $id_map ) {
			return ps_pen_paper_prepare_import_remap_item_provenance_currency( $currency, $records, $id_map );
		},
		function ( &$id ) use ( $scope, $records, $id_map ) {
			$mapped = ps_pen_paper_prepare_import_loot_id( $id, $scope, $records, $id_map );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			$id = $mapped; return true;
		}
	);
}

function ps_pen_paper_prepare_import_loot_node( &$node, $scope, $records, $id_map, $options, &$archive, $path ) {
	$id = ps_pen_paper_prepare_import_loot_id( $node['table_id'], $scope, $records, $id_map );
	if ( is_wp_error( $id ) ) { return $id; }
	$node['table_id'] = $id;
	$mapped = ps_pen_paper_prepare_import_loot_snapshot( $node['table'], $scope, $records, $id_map, $options, $archive, $path . '.table' );
	if ( is_wp_error( $mapped ) ) { return $mapped; }
	$node['table'] = $mapped;
	if ( ! empty( $node['nested'] ) ) {
		return ps_pen_paper_prepare_import_loot_node( $node['nested'], $scope, $records, $id_map, $options, $archive, $path . '.nested' );
	}
	return true;
}

require_once __DIR__ . '/import-event-validation.php';

function ps_pen_paper_prepare_import_validate_known( $key, $value, $record, $parsed ) {
	$parent_id = $record['parent_id'];
	switch ( $key ) {
		case '_pspp_campaign_lifecycle': return ps_pen_paper_valid_campaign_lifecycle( $value ) && $value['revision'] > 0;
		case '_pspp_physics': return ps_pen_paper_valid_scoped_physics( $value );
		case '_pspp_rulebook': return ps_pen_paper_valid_rulebook( $value );
		case '_pspp_condition_policy': return ps_pen_paper_valid_condition_policy( $value );
		case '_pspp_play_result': return ps_pen_paper_valid_play_result( $value );
		case '_pspp_rules': return ps_pen_paper_import_rules_valid( $value );
		case '_pspp_universe':
			return is_array( $value ) && isset( $value['revision'], $value['name'], $value['description'] ) &&
				is_int( $value['revision'] ) && $value['revision'] > 0 && is_string( $value['name'] ) &&
				'' !== $value['name'] && is_string( $value['description'] ) &&
				( ! array_key_exists( 'introduction', $value ) || ( is_string( $value['introduction'] ) && strlen( $value['introduction'] ) <= 20000 ) ) &&
				( ! array_key_exists( 'lifecycle', $value ) || ps_pen_paper_valid_universe_lifecycle( $value['lifecycle'] ) ) &&
				( ! array_key_exists( 'chapters', $value ) || ps_pen_paper_valid_universe_chapters( $value['chapters'] ) ) &&
				( ! array_key_exists( 'physics_programs', $value ) || ps_pen_paper_physics_programs_valid( $value['physics_programs'] ) ) &&
				( ! array_key_exists( 'physics_applicability', $value ) || ps_pen_paper_valid_physics_applicability( $value['physics_applicability'], $value ) ) &&
				( ! array_key_exists( 'physics_triggers', $value ) || ps_pen_paper_valid_physics_triggers( $value['physics_triggers'] ) ) &&
				( ! isset( $value['physics_programs'] ) || ps_pen_paper_physics_program_triggers_valid( $value['physics_programs'], $value ) ) &&
				( ! array_key_exists( 'physics_event_tags', $value ) || ps_pen_paper_valid_physics_event_tags( $value['physics_event_tags'] ) ) &&
				( ! array_key_exists( 'table_design', $value ) || ps_pen_paper_valid_table_design( $value['table_design'] ) ) &&
				( ! array_key_exists( 'narration_catalog', $value ) || ps_pen_paper_valid_narration_catalog( $value['narration_catalog'] ) ) &&
				( ! array_key_exists( 'physics_symbols', $value ) || ps_pen_paper_valid_physics_symbols( $value['physics_symbols'] ) ) &&
				( ! array_key_exists( 'physics_schedules', $value ) || ( isset( $value['time'] ) &&
					ps_pen_paper_valid_physics_schedules( $value['physics_schedules'], $value['physics_programs'] ?? array() ) ) ) &&
				( ! array_key_exists( 'time', $value ) || ps_pen_paper_valid_universe_time( $value['time'] ) );
		case '_pspp_character':
			$rules = ps_pen_paper_import_meta( $parsed, $parent_id, '_pspp_rules' );
			return ps_pen_paper_import_rules_valid( $rules ) && ps_pen_paper_import_character_valid( $value, $rules );
		case '_pspp_event': return ps_pen_paper_prepare_import_validate_event( $value, $record, $parsed );
		case '_pspp_roll': return ps_pen_paper_prepare_import_validate_roll( $value );
		case '_pspp_backdrop':
		case '_pspp_sheet_style':
			return is_array( $value ) && isset( $value['revision'], $value['asset_id'] ) &&
				is_int( $value['revision'] ) && $value['revision'] > 0 && is_int( $value['asset_id'] ) && $value['asset_id'] >= 0 &&
				( ! isset( $value['view'] ) || ps_pen_paper_valid_image_view( $value['view'] ) );
		case '_pspp_portrait':
			if ( ! is_array( $value ) || ! isset( $value['revision'], $value['active'] ) || ! array_key_exists( 'pending', $value ) ||
				! is_int( $value['revision'] ) || $value['revision'] < 1 ) { return false; }
			foreach ( array( $value['active'], $value['pending'] ) as $snapshot ) {
				if ( null !== $snapshot && ( ! is_array( $snapshot ) || ! isset( $snapshot['asset_id'] ) ||
					! is_int( $snapshot['asset_id'] ) || $snapshot['asset_id'] < 0 ||
					( isset( $snapshot['view'] ) && ! ps_pen_paper_valid_image_view( $snapshot['view'] ) ) ||
					( isset( $snapshot['gallery_key'] ) && ( ! is_string( $snapshot['gallery_key'] ) || ! wp_is_uuid( $snapshot['gallery_key'] ) || ! $snapshot['asset_id'] ) ) ||
					( isset( $snapshot['family_key'] ) && ( ! is_string( $snapshot['family_key'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $snapshot['family_key'] ) ) ) ||
					( isset( $snapshot['share'] ) && ! is_bool( $snapshot['share'] ) ) ) ) { return false; }
			}
			return true;
		case '_pspp_style':
			return is_array( $value ) && isset( $value['revision'], $value['colors'] ) &&
				is_int( $value['revision'] ) && $value['revision'] > 0 &&
				! is_wp_error( ps_pen_paper_validate_colors( $value['colors'] ) ) &&
				( ! isset( $value['custom_css'] ) || ( is_string( $value['custom_css'] ) && ! is_wp_error( ps_pen_paper_validate_custom_css( $value['custom_css'] ) ) ) ) &&
				( ! array_key_exists( 'font_size', $value ) || ps_pen_paper_valid_style_font_size( $value['font_size'] ) ) &&
				( ! array_key_exists( 'appearance', $value ) || ps_pen_paper_valid_style_appearance( $value['appearance'] ) );
		case '_pspp_access':
			return is_array( $value ) && isset( $value['revision'], $value['visibility'], $value['admission'], $value['teaser'] ) &&
				is_int( $value['revision'] ) && $value['revision'] > 0 &&
				in_array( $value['visibility'], array( 'private', 'teaser' ), true ) &&
				in_array( $value['admission'], array( 'closed', 'approval' ), true ) &&
				is_string( $value['teaser'] ) && strlen( $value['teaser'] ) <= 6000;
		case '_pspp_membership': return is_array( $value ) && isset( $value['revision'] ) && is_int( $value['revision'] ) && $value['revision'] >= 1;
		case '_pspp_universe_link':
			return function_exists( 'ps_pen_paper_valid_universe_link' ) && ps_pen_paper_valid_universe_link( $value );
		case '_pspp_turn':
			if ( ! is_array( $value ) || ! isset( $value['revision'], $value['user_id'], $value['name'] ) ||
				! is_int( $value['revision'] ) || $value['revision'] < 0 || ! is_int( $value['user_id'] ) ||
				$value['user_id'] < 0 || ! is_string( $value['name'] ) ) { return false; }
			return true;
		case '_pspp_scene_selection':
			return is_array( $value ) && isset( $value['revision'], $value['scene_id'], $value['name'] ) &&
				is_int( $value['revision'] ) && $value['revision'] >= 1 && is_int( $value['scene_id'] ) &&
				$value['scene_id'] >= 0 && is_string( $value['name'] );
		case '_pspp_equipment_schema':
			$schema = ps_pen_paper_prepare_import_equipment_schema_valid( $value );
			return $schema;
		case '_pspp_currency': return ps_pen_paper_valid_currency( $value );
		case '_pspp_wallet': return ps_pen_paper_valid_wallet( $value );
		case '_pspp_transfer_receipts': return ps_pen_paper_valid_transfer_receipts( $value );
		case '_pspp_gear': return ! is_wp_error( ps_pen_paper_validate_gear_state( $value ) );
		case '_pspp_trade_policy': return ps_pen_paper_valid_trade_policy( $value );
		case '_pspp_scene': return ! is_wp_error( ps_pen_paper_validate_scene_state( $value ) );
		case '_pspp_folio': return ! is_wp_error( ps_pen_paper_validate_folio_state( $value ) );
		case '_pspp_npc': return ps_pen_paper_valid_npc_state( $value ) && $value['revision'] > 0;
		case '_pspp_item':
			return ps_pen_paper_valid_item_state( $value );
		case '_pspp_loot_table': return ps_pen_paper_valid_loot_table( $value ) && $value['revision'] > 0;
		case '_pspp_loot_run': return ps_pen_paper_valid_loot_run( $value ) && $value['revision'] > 0;
		case '_pspp_trade': return ps_pen_paper_valid_trade( $value ) && $value['revision'] > 0;
		case '_pspp_adventure': return ps_pen_paper_valid_adventure_state( $value ) && $value['revision'] > 0;
		case '_pspp_adventure_run': return ps_pen_paper_valid_adventure_run( $value ) && $value['revision'] > 0;
		case '_pspp_adventure_group': return ps_pen_paper_valid_adventure_group( $value ) && $value['revision'] > 0;
		case '_pspp_wiki':
			return ps_pen_paper_valid_wiki_config( $value );
		case '_pspp_invitations': return ps_pen_paper_valid_invitations( $value );
		case '_pspp_universe_members': return ps_pen_paper_valid_invitations( $value );
		case '_pspp_member_invitations': return ps_pen_paper_valid_member_invitations( $value );
		case '_pspp_character_policy': return ps_pen_paper_valid_character_policy( $value ) && $value['revision'] > 0;
		case '_pspp_game_round': return ps_pen_paper_validate_game_round( $value );
		case '_pspp_context_help': return ps_pen_paper_valid_context_help( $value ) && $value['revision'] > 0;
		case '_pspp_play_options': return ps_pen_paper_valid_play_options( $value );
		case '_pspp_play_round': return ps_pen_paper_valid_play_round( $value );
		case '_pspp_play_token': return is_string( $value ) && preg_match( '/^[a-f0-9]{64}$/D', $value );
		case '_pspp_play_origin':
			return is_array( $value ) && array_keys( $value ) === array( 'campaign_id', 'adventure_id' ) &&
				is_int( $value['campaign_id'] ) && $value['campaign_id'] > 0 && is_int( $value['adventure_id'] ) && $value['adventure_id'] > 0;
		case '_pspp_item_action_policy': return ps_pen_paper_validate_item_action_policy( $value );
		case '_pspp_wiki_links': return ps_pen_paper_valid_wiki_links( $value );
		case '_pspp_handout_asset': return '1' === $value;
		case '_pspp_gallery_key': return is_string( $value ) && wp_is_uuid( $value );
		case '_pspp_item_origin': return ps_pen_paper_valid_item_origin( $value );
		case '_pspp_wiki_entry':
			return ps_pen_paper_valid_wiki_entry( $value ) && $value['revision'] > 0;
		case '_pspp_visibility': return in_array( $value, array( 'group', 'owner', 'gm', 'private' ), true );
		case '_pspp_recipient':
		case '_pspp_actor':
			return is_string( $value ) && preg_match( '/^(0|[1-9]\d*)$/D', $value ) && (string) (int) $value === $value;
		case '_pspp_gm':
		case '_pspp_player':
			return is_string( $value ) && preg_match( '/^(0|[1-9]\d*)$/D', $value ) && (string) (int) $value === $value;
		case '_pspp_archived': return in_array( $value, array( '0', '1' ), true );
		case '_pspp_import_epoch': return is_string( $value ) && wp_is_uuid( $value );
		case '_pspp_import_receipt':
			if ( is_string( $value ) ) {
				$json = json_decode( $value, true, 16 );
				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $json ) ) { return false; }
				$value = $json;
			}
			if ( ! is_array( $value ) ) { return false; }
			$target_key = isset( $value['new_target_id'] ) ? 'new_target_id' : 'target_id';
			$has_extra_hash = isset( $value['request_hash'] ) || isset( $value['confirmation_hash'] );
			$has_target = isset( $value['new_target_id'] ) || isset( $value['target_id'] ) || isset( $value['confirmation_hash'] );
			$allowed = array( 'owner_id', 'blog_id', 'token_hash', 'request_hash', 'confirmation_hash', 'target_id', 'new_target_id', 'backup_id' );
			return ! array_diff( array_keys( $value ), $allowed ) && isset( $value['owner_id'], $value['blog_id'], $value['token_hash'], $value['backup_id'] ) &&
				$has_extra_hash && $has_target &&
				is_int( $value['owner_id'] ) && $value['owner_id'] > 0 &&
				is_int( $value['blog_id'] ) && $value['blog_id'] > 0 &&
				is_string( $value['token_hash'] ) && preg_match( '/^[a-f0-9]{64}$/D', $value['token_hash'] ) &&
				( ! isset( $value['request_hash'] ) || ( is_string( $value['request_hash'] ) && preg_match( '/^[a-f0-9]{64}$/D', $value['request_hash'] ) ) ) &&
				( ! isset( $value['confirmation_hash'] ) || ( is_string( $value['confirmation_hash'] ) && preg_match( '/^[a-f0-9]{64}$/D', $value['confirmation_hash'] ) ) ) &&
				( ! isset( $value['target_id'] ) || ( is_int( $value['target_id'] ) && $value['target_id'] > 0 ) ) &&
				( ! isset( $value['new_target_id'] ) || ( is_int( $value['new_target_id'] ) && $value['new_target_id'] > 0 ) ) &&
				is_int( $value['backup_id'] ) && $value['backup_id'] >= 0;
		case '_pspp_import_backup': return is_string( $value ) || is_array( $value );
		case '_pspp_import_archive': return is_array( $value );
		case '_pspp_wiki_owner':
			return is_array( $value ) && 2 === count( $value ) && array_values( $value ) === $value &&
				is_int( $value[0] ) && $value[0] > 0 && is_int( $value[1] ) && $value[1] > 0;
		default:
			if ( preg_match( '/^_pspp_join_([1-9]\d*)$/D', $key, $match ) ) {
				return array( 'pending' ) === array( $value );
			}
			return null;
	}
}

function ps_pen_paper_prepare_import_equipment_schema_valid( $value ) {
	return ! is_wp_error( ps_pen_paper_validate_equipment_schema( $value ) );
}

function ps_pen_paper_prepare_import_required_meta() {
	return array(
		'pspp_universe' => '_pspp_universe',
		'pspp_character' => '_pspp_character', 'pspp_roll' => '_pspp_roll', 'pspp_event' => '_pspp_event',
		'pspp_scene' => '_pspp_scene', 'pspp_folio' => '_pspp_folio', 'pspp_npc' => '_pspp_npc',
		'pspp_wiki_entry' => '_pspp_wiki_entry', 'pspp_item' => '_pspp_item',
		'pspp_loot_table' => '_pspp_loot_table', 'pspp_loot_run' => '_pspp_loot_run',
		'pspp_trade' => '_pspp_trade', 'pspp_adventure' => '_pspp_adventure',
		'pspp_adventure_run' => '_pspp_adventure_run',
		'pspp_adventure_group' => '_pspp_adventure_group',
	);
}

function ps_pen_paper_prepare_import_required_record_meta( $record, $meta ) {
	if ( isset( ps_pen_paper_prepare_import_required_meta()[ $record['type'] ] ) &&
		! isset( $meta[ ps_pen_paper_prepare_import_required_meta()[ $record['type'] ] ] ) ) { return false; }
	if ( in_array( $record['type'], array( 'pspp_event', 'pspp_roll' ), true ) ) {
		foreach ( array( '_pspp_visibility', '_pspp_recipient', '_pspp_actor' ) as $key ) {
			if ( ! isset( $meta[ $key ][0] ) ) { return false; }
		}
		$document_key = 'pspp_roll' === $record['type'] ? '_pspp_roll' : '_pspp_event';
		$document = $meta[ $document_key ][0] ?? null;
		if ( ! is_array( $document ) || ! isset( $document['visibility'], $document['recipient_id'] ) ||
			! is_string( $meta['_pspp_visibility'][0] ) || ! is_string( $meta['_pspp_recipient'][0] ) ) { return false; }
		if ( $meta['_pspp_visibility'][0] !== $document['visibility'] ||
			$meta['_pspp_recipient'][0] !== (string) $document['recipient_id'] ) { return false; }
	}
	return true;
}

function ps_pen_paper_prepare_import_adventure_items( &$edge, $records, $id_map, $options, &$archive, $path ) {
	foreach ( $edge['items']['rows'] ?? array() as $index => $row ) {
		$result = ps_pen_paper_prepare_import_remap_item_snapshot( $edge['items']['rows'][ $index ]['item'], $records, $id_map, $options, $archive,
			$path . '.items.rows.' . $index );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	return true;
}

function ps_pen_paper_prepare_import_adventure_snapshot( &$snapshot, $scope, $records, $id_map, $options, &$archive, $path ) {
	$result = ps_pen_paper_prepare_import_remap_adventure_graph( $snapshot, $scope, $records, $id_map, $options, $archive, $path );
	if ( is_wp_error( $result ) ) { return $result; }
	foreach ( $snapshot['edges'] as &$edge ) {
		$result = ps_pen_paper_prepare_import_adventure_items( $edge, $records, $id_map, $options, $archive, $path . '.edges.' . $edge['id'] );
		if ( is_wp_error( $result ) ) { return $result; }
		foreach ( array( 'reward', 'repeat_reward' ) as $reward_key ) {
			if ( ! isset( $edge[ $reward_key ] ) ) { continue; }
			$user = ps_pen_paper_prepare_import_mapped_user( $edge[ $reward_key ]['authorizer_id'], $options );
			if ( is_wp_error( $user ) ) { return $user; }
			$edge[ $reward_key ]['authorizer_id'] = $user;
			$result = ps_pen_paper_prepare_import_remap_reward( $edge[ $reward_key ], $scope, $records, $id_map, $options, $archive,
				$path . '.edges.' . $edge['id'] . '.' . $reward_key );
			if ( is_wp_error( $result ) ) { return $result; }
		}
	}
	unset( $edge );
	return true;
}

function ps_pen_paper_prepare_import_adventure_history( &$history, $owner, $scope, $parsed, $options, $id_map ) {
	$records = $parsed['records'];
	foreach ( $history as &$entry ) {
		foreach ( $entry['items']['rows'] ?? array() as $index => $row ) {
			if ( ! isset( $id_map[ $row['scope_id'] ], $records[ $row['scope_id'] ] ) ||
				! in_array( $records[ $row['scope_id'] ]['type'], array( 'pspp_campaign', 'pspp_universe' ), true ) ) { return ps_pen_paper_prepare_import_error(); }
			$entry['items']['rows'][ $index ]['scope_id'] = $id_map[ $row['scope_id'] ];
		}
		if ( isset( $entry['review'] ) ) {
			$reviewer = ps_pen_paper_prepare_import_mapped_user( $entry['review']['reviewer_id'], $options );
			if ( is_wp_error( $reviewer ) ) { return $reviewer; }
			$entry['review']['requester_id'] = $owner; $entry['review']['reviewer_id'] = $reviewer;
		}
		foreach ( array( 'source_scene', 'target_scene' ) as $field ) {
			if ( 0 === $entry[ $field ] ) { continue; }
			$scene = ps_pen_paper_prepare_import_scene( $entry[ $field ], $scope, $records, $id_map );
			if ( is_wp_error( $scene ) ) { return $scene; }
			$entry[ $field ] = $scene;
		}
		if ( isset( $entry['reward']['wallet']['character_id'] ) ) {
			$source = $entry['reward']['wallet']['character_id']; $character = $records[ $source ] ?? null;
			if ( ! $character || 'pspp_character' !== $character['type'] ||
				! in_array( $character['parent_id'], array( $scope, $parsed['universe_id'] ), true ) ) { return ps_pen_paper_prepare_import_error(); }
			$mapped = ps_pen_paper_prepare_import_id( $source, 'pspp_character', $records, $id_map );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			$entry['reward']['wallet']['character_id'] = $mapped;
			foreach ( array( 'before', 'after' ) as $slot ) {
				$source_scope = $entry['reward']['wallet'][ $slot ]['currency_scope_id'];
				if ( ! isset( $records[ $source_scope ] ) || ! in_array( $records[ $source_scope ]['type'], array( 'pspp_campaign', 'pspp_universe' ), true ) ) { return ps_pen_paper_prepare_import_error(); }
				$mapped_scope = ps_pen_paper_prepare_import_id( $source_scope, null, $records, $id_map );
				if ( is_wp_error( $mapped_scope ) ) { return $mapped_scope; }
				$entry['reward']['wallet'][ $slot ]['currency_scope_id'] = $mapped_scope;
			}
		}
	}
	unset( $entry );
	return true;
}

require_once __DIR__ . '/import-remap.php';

function ps_pen_paper_prepare_import( $parsed, $options, $id_map, $archive_unknown = false ) {
	if ( ! is_array( $parsed ) || ! isset( $parsed['records'], $parsed['meta'], $parsed['archive'], $parsed['universe_id'], $parsed['bases'] ) ||
		! is_array( $options ) || ! ps_pen_paper_import_keys( $options, array( 'operation', 'target_id', 'universe_mode', 'universe_id', 'users', 'bases' ) ) ||
		! in_array( $options['operation'], array( 'copy', 'replace' ), true ) ||
		! in_array( $options['universe_mode'], array( 'none', 'copy', 'bind' ), true ) ||
		! is_int( $options['target_id'] ) || $options['target_id'] < 0 || ! is_int( $options['universe_id'] ) || $options['universe_id'] < 0 ||
		! is_array( $options['users'] ) || ! is_array( $options['bases'] ) ||
		! is_array( $id_map ) || ! is_bool( $archive_unknown ) ) { return ps_pen_paper_prepare_import_error(); }
	$source_campaign = (int) $parsed['archive']['payload']['source']['campaign_id'];
	if ( ! isset( $parsed['records'][ $source_campaign ] ) || ! isset( $id_map[ $source_campaign ] ) ||
		! is_int( $id_map[ $source_campaign ] ) || $id_map[ $source_campaign ] < 1 ) { return ps_pen_paper_prepare_import_error(); }
	if ( 'replace' === $options['operation'] && $options['target_id'] !== $id_map[ $source_campaign ] ) { return ps_pen_paper_prepare_import_error(); }
	if ( 'copy' === $options['operation'] && $options['target_id'] ) { return ps_pen_paper_prepare_import_error(); }
	if ( 'bind' === $options['universe_mode'] && ( ! $options['universe_id'] ||
		( $parsed['universe_id'] && ( ! isset( $id_map[ $parsed['universe_id'] ] ) || $id_map[ $parsed['universe_id'] ] !== $options['universe_id'] ) ) ) ) { return ps_pen_paper_prepare_import_error(); }
	foreach ( $parsed['users'] as $user_id => $unused ) {
		if ( ! array_key_exists( $user_id, $options['users'] ) || ! is_int( $options['users'][ $user_id ] ) ||
			$options['users'][ $user_id ] < -1 ) { return ps_pen_paper_prepare_import_error(); }
	}
	foreach ( $parsed['records'] as $id => $record ) {
		if ( 'bind' === $options['universe_mode'] && $parsed['universe_id'] &&
			( $id === $parsed['universe_id'] || $record['parent_id'] === $parsed['universe_id'] ) ) { continue; }
		if ( ! isset( $id_map[ $id ] ) || ! is_int( $id_map[ $id ] ) || $id_map[ $id ] < 1 ) { return ps_pen_paper_prepare_import_error(); }
	}
	$document_report = ps_pen_paper_import_documents( $parsed );
	if ( ! empty( $document_report['conflicts'] ) ) { return ps_pen_paper_prepare_import_error(); }
	if ( 'copy' === $options['universe_mode'] && $parsed['universe_id'] ) {
		$tags = array();
		foreach ( $parsed['records'] as $source_id => $record ) {
			if ( $record['parent_id'] !== $parsed['universe_id'] || 'private' !== $record['status'] ||
				! in_array( $record['type'], array( 'pspp_item', 'pspp_npc' ), true ) ) { continue; }
			$is_item = 'pspp_item' === $record['type'];
			$state = ps_pen_paper_import_meta( $parsed, $source_id, $is_item ? '_pspp_item' : '_pspp_npc' );
			$tag = $state[ $is_item ? 'item' : 'npc' ]['entry_tag'] ?? null;
			if ( null === $tag ) { continue; }
			if ( ! is_string( $tag ) || ! wp_is_uuid( $tag ) ) { return ps_pen_paper_prepare_import_error(); }
			$tag = strtolower( $tag );
			if ( isset( $tags[ $tag ] ) ) {
				return ps_pen_paper_prepare_import_error( __( 'Der Universumskatalog der Sicherung enthält mehrfach dasselbe Eintrags-Tag. Der Import wurde nicht ausgeführt; bitte prüfe die Sicherung.', 'ps-pen-paper' ) );
			}
			$tags[ $tag ] = true;
		}
	}
	$known = ps_pen_paper_prepare_import_known_meta();
	$type_meta = ps_pen_paper_prepare_import_type_meta();
	$output = array();
	$source_universe = (int) $parsed['universe_id'];
	$bound = 'bind' === $options['universe_mode'];
	$warnings = array();
	if ( $bound ) {
		foreach ( $parsed['bases'] as $base_id => $base ) {
			if ( ! isset( $options['bases'][ $base_id ], $id_map[ $base_id ] ) ||
				! is_int( $options['bases'][ $base_id ] ) || $options['bases'][ $base_id ] < 1 ||
				$options['bases'][ $base_id ] !== $id_map[ $base_id ] ) { return ps_pen_paper_prepare_import_error(); }
		}
	}
	$destination_ids = array();
	foreach ( $parsed['records'] as $id => $record ) {
		if ( $bound && $source_universe && ( $id === $source_universe || $record['parent_id'] === $source_universe ) ) { continue; }
		if ( isset( $destination_ids[ $id_map[ $id ] ] ) ) { return ps_pen_paper_prepare_import_error(); }
		$destination_ids[ $id_map[ $id ] ] = true;
	}

	foreach ( $parsed['records'] as $source_id => $record ) {
		if ( $bound && $source_universe && $record['id'] === $source_universe ) { continue; }
		if ( $bound && $source_universe && $record['parent_id'] === $source_universe ) { continue; }
		if ( ! ps_pen_paper_prepare_import_required_record_meta( $record, $parsed['meta'][ $source_id ] ) ) { return ps_pen_paper_prepare_import_error(); }
		$archive = array( 'metadata' => array(), 'warnings' => array(), 'references' => array() );
		$author = 'pspp_character' === $record['type']
			? ps_pen_paper_prepare_import_mapped_user( $record['author_id'], $options )
			: ps_pen_paper_prepare_import_historical_header_user( $record['author_id'], $options, $archive, 'post_author' );
		if ( is_wp_error( $author ) ) { return ps_pen_paper_prepare_import_error(); }
		$parent = 0;
		if ( $record['parent_id'] ) {
			$parent = ps_pen_paper_prepare_import_id( $record['parent_id'], null, $parsed['records'], $id_map );
			if ( is_wp_error( $parent ) ) { return $parent; }
		}
		$dest = array(
			'type' => $record['type'], 'parent_id' => $parent, 'author_id' => $author, 'status' => $record['status'],
			'title' => $record['title'], 'content' => $record['content'], 'excerpt' => $record['excerpt'],
			'mime_type' => $record['mime_type'], 'date_gmt' => $record['date_gmt'], 'modified_gmt' => $record['modified_gmt'],
			'menu_order' => $record['menu_order'], 'meta' => array(),
		);
		$metadata = $parsed['records'][ $source_id ]['meta']; $meta_offsets = array();
		foreach ( $metadata as $entry ) {
			$key = $entry['key']; $offset = $meta_offsets[ $key ] ?? 0;
			$value = $parsed['meta'][ $source_id ][ $key ][ $offset ]; $meta_offsets[ $key ] = $offset + 1;
			if ( $source_id === (int) $parsed['archive']['payload']['source']['campaign_id'] && '_pspp_access' === $key ) {
				$archive['source_access'] = array( 'key' => $key, 'value' => $entry['value'] );
				$archive['warnings'][] = __( 'Die ursprünglichen Zugriffseinstellungen wurden als private Herkunftsdaten archiviert und nicht auf die Zielkampagne angewendet.', 'ps-pen-paper' );
			}
			if ( ! in_array( $key, $known, true ) && ! preg_match( '/^_pspp_join_[1-9]\d*$/D', $key ) ) {
				if ( ! $archive_unknown ) { return ps_pen_paper_prepare_import_error(); }
				$archive['metadata'][] = array( 'key' => $key, 'value' => $entry['value'] );
				$archive['warnings'][] = __( 'Unbekannte Metadaten wurden unverändert als private Herkunftsdaten archiviert und nicht aktiviert.', 'ps-pen-paper' );
				continue;
			}
			$allowed = isset( $type_meta[ $record['type'] ] ) && in_array( $key, $type_meta[ $record['type'] ], true );
			if ( preg_match( '/^_pspp_join_[1-9]\d*$/D', $key ) ) { $allowed = 'pspp_campaign' === $record['type']; }
			if ( ! $allowed ) { return ps_pen_paper_prepare_import_error(); }
			$valid = ps_pen_paper_prepare_import_validate_known( $key, $value, $record, $parsed );
			if ( null === $valid || ! $valid ) { return ps_pen_paper_prepare_import_error(); }
			if ( in_array( $key, array( '_pspp_play_round', '_pspp_play_token', '_pspp_play_origin' ), true ) ) {
				$archive['metadata'][] = array( 'key' => $key, 'value' => $entry['value'] );
				$archive['warnings'][] = __( 'Die importierte Runde wird als eigenständige Kampagne vorbereitet. Frühere Rundenverknüpfungen und Startkennungen werden nicht aktiviert.', 'ps-pen-paper' );
				continue;
			}
			if ( ! empty( $parsed['meta'][ $parsed['archive']['payload']['source']['campaign_id'] ]['_pspp_play_round'] ) &&
				( '_pspp_game_round' === $key || ( in_array( $key, array( '_pspp_adventure_run', '_pspp_adventure_group' ), true ) && 'active' === $value['status'] ) ) ) {
				$archive['metadata'][] = array( 'key' => $key, 'value' => $entry['value'] );
				if ( '_pspp_game_round' === $key ) { $value['active'] = false; }
				else { $value['status'] = 'paused'; }
				$archive['warnings'][] = __( 'Die frühere Spielsitzung wird beim Import nicht automatisch fortgesetzt.', 'ps-pen-paper' );
			}
			if ( '_pspp_import_epoch' === $key || '_pspp_import_receipt' === $key || '_pspp_import_backup' === $key ||
				'_pspp_wiki' === $key || '_pspp_wiki_entry' === $key || '_pspp_wiki_owner' === $key || '_pspp_wiki_links' === $key ) {
				$archive['metadata'][] = array( 'key' => $key, 'value' => $entry['value'] );
				if ( 0 === strpos( $key, '_pspp_wiki' ) ) {
					$archive['warnings'][] = __( 'Externe Wiki-Konfiguration und Artikelverknüpfungen wurden als private Herkunftsdaten archiviert und nicht aktiviert.', 'ps-pen-paper' );
				}
				continue;
			}
			$remapped = ps_pen_paper_prepare_import_remap_value( $key, $value, $record, $parsed, $options, $id_map, $archive );
			if ( is_wp_error( $remapped ) ) { return $remapped; }
			if ( is_array( $remapped ) && isset( $remapped['key'], $remapped['value'] ) ) {
				$dest['meta'][] = $remapped;
			} else {
				$dest['meta'][] = array( 'key' => $key, 'value' => $value );
			}
		}
		if ( $source_id === $source_campaign && $bound ) {
			$source_link = ps_pen_paper_import_meta( $parsed, $source_campaign, '_pspp_universe_link' );
			if ( empty( $source_link['universe_id'] ) ) {
				$universe = ps_pen_paper_get_universe( $options['universe_id'] );
				if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) { return ps_pen_paper_prepare_import_error(); }
				$document = ps_pen_paper_universe_document( $universe->ID );
				if ( is_wp_error( $document ) ) { return $document; }
				$dest['meta'] = array_values( array_filter( $dest['meta'], static function ( $entry ) { return '_pspp_universe_link' !== $entry['key']; } ) );
				$dest['meta'][] = array( 'key' => '_pspp_universe_link', 'value' => array(
					'revision' => ( $source_link['revision'] ?? 0 ) + 1, 'universe_id' => (int) $universe->ID,
					'name' => $document['name'], 'economy_mode' => 'local',
				) );
			}
		}
		if ( 'pspp_item' === $record['type'] ) {
			$origin = $parsed['meta'][ $source_id ]['_pspp_item_origin'][0] ?? array( 'aliases' => array() );
			if ( ! in_array( $source_id, $origin['aliases'], true ) ) { $origin['aliases'][] = $source_id; }
			if ( ! ps_pen_paper_valid_item_origin( $origin ) ) { return ps_pen_paper_prepare_import_error(); }
			$dest['meta'] = array_values( array_filter( $dest['meta'], function ( $entry ) { return '_pspp_item_origin' !== $entry['key']; } ) );
			$dest['meta'][] = array( 'key' => '_pspp_item_origin', 'value' => $origin );
		}
		$document_key = 'pspp_roll' === $record['type'] ? '_pspp_roll' : ( 'pspp_event' === $record['type'] ? '_pspp_event' : null );
		if ( $document_key ) {
			foreach ( $dest['meta'] as &$entry ) {
				if ( $document_key !== $entry['key'] ) { continue; }
				if ( 0 === $entry['value']['recipient_id'] &&
					( ( '_pspp_roll' === $document_key && 'private' === $entry['value']['visibility'] ) ||
						( '_pspp_event' === $document_key && in_array( $entry['value']['visibility'], array( 'owner', 'private' ), true ) ) ) ) {
					$entry['value']['visibility'] = 'gm';
				}
				$visibility = $entry['value']['visibility'];
				$recipient = (string) $entry['value']['recipient_id'];
			}
			unset( $entry );
			foreach ( $dest['meta'] as &$entry ) {
				if ( '_pspp_visibility' === $entry['key'] ) { $entry['value'] = $visibility; }
				if ( '_pspp_recipient' === $entry['key'] ) { $entry['value'] = $recipient; }
			}
			unset( $entry );
		}
		if ( $archive['metadata'] || $archive['warnings'] || $archive['references'] || isset( $archive['source_access'] ) ) {
			if ( isset( $parsed['meta'][ $source_id ]['_pspp_import_archive'][0] ) ) {
				$archive['previous'] = $parsed['meta'][ $source_id ]['_pspp_import_archive'][0];
			}
			$archive['version'] = 1;
			$dest['meta'][] = array( 'key' => '_pspp_import_archive', 'value' => $archive );
		} elseif ( isset( $parsed['meta'][ $source_id ]['_pspp_import_archive'][0] ) ) {
			$dest['meta'][] = array( 'key' => '_pspp_import_archive', 'value' => $parsed['meta'][ $source_id ]['_pspp_import_archive'][0] );
		}
		$output[ $source_id ] = $dest;
	}

	// Scope membership and exact live references are checked against the source graph before any values are returned.
	foreach ( $output as $source_id => &$record ) {
		foreach ( $record['meta'] as &$entry ) {
			$key =& $entry['key']; $value =& $entry['value'];
			if ( '_pspp_import_archive' === $key ) { unset( $key, $value ); continue; }
			if ( '_pspp_wiki' === $key || '_pspp_wiki_entry' === $key || '_pspp_wiki_owner' === $key ||
				'_pspp_import_epoch' === $key || '_pspp_import_receipt' === $key || '_pspp_import_backup' === $key ) {
				unset( $key, $value ); return ps_pen_paper_prepare_import_error();
			}
			unset( $key, $value );
		}
		unset( $entry );
	}
	unset( $record );
	return $output;
}
