<?php
/**
 * Validates archived rolls, event snapshots and event records.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_prepare_import_validate_roll( $roll ) {
	if ( ! is_array( $roll ) || ! isset( $roll['version'], $roll['expression'], $roll['groups'], $roll['modifier'], $roll['total'],
		$roll['visibility'], $roll['recipient_id'], $roll['actor_name'], $roll['label'], $roll['rules_revision'] ) ||
		! array_key_exists( 'character', $roll ) || ! array_key_exists( 'attribute', $roll ) ||
		1 !== $roll['version'] || ! is_string( $roll['expression'] ) || ! is_array( $roll['groups'] ) ||
		! is_int( $roll['modifier'] ) || ! is_int( $roll['total'] ) ||
		! array_key_exists( $roll['visibility'], ps_pen_paper_roll_visibility_labels() ) ||
		! is_int( $roll['recipient_id'] ) || $roll['recipient_id'] < 0 ||
		! is_string( $roll['actor_name'] ) || ! is_string( $roll['label'] ) ||
		! ( null === $roll['character'] || is_array( $roll['character'] ) ) ||
		! ( null === $roll['attribute'] || is_array( $roll['attribute'] ) ) ||
		! is_int( $roll['rules_revision'] ) || $roll['rules_revision'] < 0 ) { return false; }
	$parsed = ps_pen_paper_parse_dice( $roll['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
	if ( is_wp_error( $parsed ) || $parsed['modifier'] !== $roll['modifier'] || count( $roll['groups'] ) !== count( $parsed['groups'] ) ) { return false; }
	foreach ( $parsed['groups'] as $index => $expected ) {
		$actual = $roll['groups'][ $index ];
		if ( ! is_array( $actual ) || array( 'sides', 'rolls' ) !== array_keys( $actual ) ||
			$expected['sides'] !== $actual['sides'] || ! is_array( $actual['rolls'] ) ||
			array_values( $actual['rolls'] ) !== $actual['rolls'] || count( $actual['rolls'] ) !== $expected['count'] ) { return false; }
		foreach ( $actual['rolls'] as $value ) {
			if ( ! is_int( $value ) || $value < 1 || $value > $expected['sides'] ) { return false; }
		}
	}
	if ( array_key_exists( 'mechanic', $roll ) !== array_key_exists( 'threshold', $roll ) ) { return false; }
	$mechanic = $roll['mechanic'] ?? 'sum';
	if ( array_key_exists( 'mechanic', $roll ) && ! is_string( $roll['mechanic'] ) ) { return false; }
	$total = ps_pen_paper_dice_total( $roll['groups'], $roll['modifier'], $mechanic, $roll['threshold'] ?? null );
	if ( is_wp_error( $total ) || ( 'pool' === $mechanic && null !== $roll['attribute'] ) ) { return false; }
	if ( null !== $roll['attribute'] ) {
		if ( ! is_array( $roll['attribute'] ) || ! isset( $roll['attribute']['id'], $roll['attribute']['label'], $roll['attribute']['value'] ) ||
			! is_string( $roll['attribute']['id'] ) || ! wp_is_uuid( $roll['attribute']['id'] ) ||
			! is_string( $roll['attribute']['label'] ) || ! is_int( $roll['attribute']['value'] ) ) { return false; }
		$total += $roll['attribute']['value'];
	}
	if ( null !== $roll['character'] ) {
		$character = $roll['character'];
		if ( ! isset( $character['id'], $character['name'], $character['owner_id'], $character['revision'] ) ||
			! is_int( $character['id'] ) || $character['id'] < 1 || ! is_string( $character['name'] ) ||
			! is_int( $character['owner_id'] ) || $character['owner_id'] < 1 || ! is_int( $character['revision'] ) || $character['revision'] < 1 ) { return false; }
		if ( isset( $character['context'] ) ) {
			$context = $character['context'];
			if ( ! is_array( $context ) || array( 'mode', 'source_id', 'source_revision', 'revision' ) !== array_keys( $context ) ||
				! in_array( $context['mode'], array( 'copy', 'shared' ), true ) || ! is_int( $context['source_id'] ) || $context['source_id'] < 1 ||
				! is_int( $context['source_revision'] ) || $context['source_revision'] < 1 ||
				! is_int( $context['revision'] ) || $context['revision'] < 1 ) { return false; }
		}
		if ( isset( $character['equipment'] ) ) {
			$equipment = $character['equipment'];
			if ( ! is_array( $equipment ) || ! isset( $equipment['revision'], $equipment['schema_revision'], $equipment['bonuses'] ) ||
				array( 'revision', 'schema_revision', 'bonuses' ) !== array_keys( $equipment ) ||
				! is_int( $equipment['revision'] ) || $equipment['revision'] < 0 ||
				! is_int( $equipment['schema_revision'] ) || $equipment['schema_revision'] < 0 ||
				! is_array( $equipment['bonuses'] ) || count( $equipment['bonuses'] ) > 30 ) { return false; }
			foreach ( $equipment['bonuses'] as $id => $bonus ) {
				if ( ! is_string( $id ) || ! is_int( $bonus ) || abs( $bonus ) > 30000000 ) { return false; }
			}
		}
	}
	return $total === $roll['total'];
}

function ps_pen_paper_prepare_import_event_snapshot_valid( $kind, $snapshot, $event, $record, $parsed, $side = null ) {
	if ( ! is_array( $snapshot ) ) { return false; }
	$document_key = array(
		'rules_saved' => '_pspp_rules', 'access_saved' => '_pspp_access', 'universe_saved' => '_pspp_universe',
		'campaign_lifecycle_saved' => '_pspp_campaign_lifecycle',
		'universe_linked' => '_pspp_universe_link', 'turn_changed' => '_pspp_turn',
		'character_created' => '_pspp_character', 'character_saved' => '_pspp_character',
		'character_requested' => '_pspp_character', 'character_approved' => '_pspp_character',
		'character_rejected' => '_pspp_character', 'character_context' => '_pspp_character',
		'character_resource_spent' => '_pspp_character',
		'character_condition_changed' => '_pspp_character', 'condition_policy_saved' => '_pspp_condition_policy',
		'play_result' => '_pspp_play_result',
		'physics_rules_saved' => '_pspp_physics',
		'rulebook_saved' => '_pspp_rulebook',
		'scene_saved' => '_pspp_scene', 'scene_published' => '_pspp_scene', 'scene_withdrawn' => '_pspp_scene',
		'map_moved' => '_pspp_scene', 'scene_selected' => '_pspp_scene_selection',
		'folio_saved' => '_pspp_folio', 'folio_published' => '_pspp_folio', 'folio_withdrawn' => '_pspp_folio',
		'npc_saved' => '_pspp_npc', 'npc_offered' => '_pspp_npc', 'npc_approved' => '_pspp_npc', 'npc_copied' => '_pspp_npc',
		'loot_table_saved' => '_pspp_loot_table', 'loot_rolled' => '_pspp_loot_run', 'loot_awarded' => '_pspp_loot_run',
		'trade_policy' => '_pspp_trade_policy', 'trade_changed' => '_pspp_trade',
		'adventure_saved' => '_pspp_adventure', 'adventure_published' => '_pspp_adventure', 'adventure_run' => '_pspp_adventure_run',
		'adventure_group' => '_pspp_adventure_group',
		'invitation_saved' => '_pspp_invitations', 'wiki_links_saved' => '_pspp_wiki_links',
		'wiki_configured' => '_pspp_wiki', 'wiki_prepared' => '_pspp_wiki_entry', 'wiki_published' => '_pspp_wiki_entry',
		'currency_saved' => '_pspp_currency', 'wallet_saved' => '_pspp_wallet',
		'portrait_saved' => '_pspp_portrait', 'sheet_style_saved' => '_pspp_sheet_style',
		'equipment_schema' => '_pspp_equipment_schema', 'item_saved' => '_pspp_item', 'gear_saved' => '_pspp_gear',
		'character_policy_saved' => '_pspp_character_policy', 'member_invitation_saved' => '_pspp_member_invitations', 'universe_members_saved' => '_pspp_universe_members',
		'game_round' => '_pspp_game_round', 'item_action_policy' => '_pspp_item_action_policy',
		'play_options' => '_pspp_play_options', 'play_round' => '_pspp_play_round', 'context_help_saved' => '_pspp_context_help',
	);
	if ( ! isset( $document_key[ $kind ] ) ) { return false; }
	$key = $document_key[ $kind ];
	if ( '_pspp_campaign_lifecycle' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return $snapshot === ps_pen_paper_campaign_lifecycle_default();
	}
	if ( '_pspp_character_policy' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		$defaults = ps_pen_paper_character_policy_defaults();
		$legacy_defaults = $defaults; $legacy_defaults['creation_access'] = 'members';
		return $snapshot === $defaults || $snapshot === $legacy_defaults;
	}
	if ( '_pspp_context_help' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision' => 0, 'texts' => array() ) === $snapshot;
	}
	if ( '_pspp_rules' === $key && isset( $snapshot['revision'] ) && 0 === $snapshot['revision'] ) {
		return array( 'revision', 'name', 'description', 'dice', 'fields' ) === array_keys( $snapshot ) &&
			'' === $snapshot['name'] && '' === $snapshot['description'] &&
			is_array( $snapshot['dice'] ) && ! $snapshot['dice'] && is_array( $snapshot['fields'] ) && ! $snapshot['fields'];
	}
	if ( '_pspp_access' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'visibility', 'admission', 'teaser' ) === array_keys( $snapshot ) &&
			'private' === $snapshot['visibility'] && 'closed' === $snapshot['admission'] && '' === $snapshot['teaser'];
	}
	if ( '_pspp_universe' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'name', 'description' ) === array_keys( $snapshot ) &&
			'' === $snapshot['name'] && '' === $snapshot['description'];
	}
	if ( '_pspp_universe_link' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'universe_id', 'name' ) === array_keys( $snapshot ) &&
			0 === $snapshot['universe_id'] && '' === $snapshot['name'];
	}
	if ( '_pspp_scene_selection' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'scene_id', 'name' ) === array_keys( $snapshot ) &&
			0 === $snapshot['scene_id'] && '' === $snapshot['name'];
	}
	if ( '_pspp_sheet_style' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'asset_id' ) === array_keys( $snapshot ) && 0 === $snapshot['asset_id'];
	}
	if ( '_pspp_scene' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) { return $snapshot === ps_pen_paper_scene_default(); }
	if ( '_pspp_folio' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) { return $snapshot === ps_pen_paper_folio_default(); }
	if ( '_pspp_npc' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		$scope = $parsed['records'][ $record['parent_id'] ] ?? null;
		$status = $scope && 'pspp_universe' === $scope['type'] ? 'template' : 'figure';
		return array( 'revision', 'status', 'source', 'npc' ) === array_keys( $snapshot ) &&
			$status === $snapshot['status'] && null === $snapshot['source'] && null === $snapshot['npc'];
	}
	if ( '_pspp_loot_table' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'table' ) === array_keys( $snapshot ) && null === $snapshot['table'];
	}
	if ( '_pspp_loot_run' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'proposal', 'award' ) === array_keys( $snapshot ) &&
			null === $snapshot['proposal'] && null === $snapshot['award'];
	}
	if ( '_pspp_equipment_schema' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'slots', 'rarities' ) === array_keys( $snapshot ) &&
			is_array( $snapshot['slots'] ) && ! $snapshot['slots'] &&
			is_array( $snapshot['rarities'] ) && ! $snapshot['rarities'];
	}
	if ( '_pspp_item' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'item' ) === array_keys( $snapshot ) && null === $snapshot['item'];
	}
	if ( '_pspp_gear' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'active', 'pending' ) === array_keys( $snapshot ) &&
			array( 'items' => array(), 'slots' => array() ) === $snapshot['active'] && null === $snapshot['pending'];
	}
	if ( '_pspp_portrait' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'active', 'pending' ) === array_keys( $snapshot ) &&
			array( 'asset_id' => 0 ) === $snapshot['active'] && null === $snapshot['pending'];
	}
	if ( '_pspp_trade' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'offer' ) === array_keys( $snapshot ) && null === $snapshot['offer'];
	}
	if ( '_pspp_wiki' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return function_exists( 'ps_pen_paper_wiki_default' ) && $snapshot === ps_pen_paper_wiki_default();
	}
	if ( '_pspp_character' === $key && 'character_created' === $kind && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return array( 'revision', 'active', 'pending' ) === array_keys( $snapshot ) &&
			null === $snapshot['active'] && null === $snapshot['pending'];
	}
	if ( '_pspp_character' === $key ) {
		if ( 'character_saved' === $kind && isset( $event['migration_rules_before'], $event['migration_rules_after'] ) ) {
			if ( ! in_array( $side, array( 'before', 'after' ), true ) ) { return false; }
			$rules = $event[ 'migration_rules_' . $side ];
			return ps_pen_paper_valid_rules_document( $rules ) && ps_pen_paper_import_character_valid( $snapshot, $rules );
		}
		$rules = ps_pen_paper_import_meta( $parsed, $record['parent_id'], '_pspp_rules' );
		if ( ! is_array( $rules ) && ! empty( $parsed['universe_id'] ) ) {
			$rules = ps_pen_paper_import_meta( $parsed, $parsed['universe_id'], '_pspp_rules' );
		}
		if ( ! is_array( $rules ) || ! is_array( $event['fields'] ) ) { return false; }
		$rules['revision'] = max( 1, $event['rules_revision'] );
		$rules['fields'] = $event['fields'];
		// The current campaign policy may refer to fields added after this historical event.
		unset( $rules['campaign_policy'] );
		if ( ! ps_pen_paper_import_rules_valid( $rules ) || ! ps_pen_paper_import_character_valid( $snapshot, $rules ) ) { return false; }
		return true;
	}
	if ( '_pspp_wiki_entry' === $key && 0 === ( $snapshot['revision'] ?? -1 ) ) {
		return function_exists( 'ps_pen_paper_wiki_entry_default' ) && $snapshot === ps_pen_paper_wiki_entry_default();
	}
	$validator = array(
		'_pspp_play_result' => 'ps_pen_paper_valid_play_result',
		'_pspp_scene' => 'ps_pen_paper_validate_scene_state', '_pspp_folio' => 'ps_pen_paper_validate_folio_state',
		'_pspp_npc' => 'ps_pen_paper_valid_npc_state', '_pspp_loot_table' => 'ps_pen_paper_valid_loot_table',
		'_pspp_loot_run' => 'ps_pen_paper_valid_loot_run', '_pspp_trade' => 'ps_pen_paper_valid_trade',
		'_pspp_adventure' => 'ps_pen_paper_valid_adventure_state', '_pspp_adventure_run' => 'ps_pen_paper_valid_adventure_run',
		'_pspp_adventure_group' => 'ps_pen_paper_valid_adventure_group',
		'_pspp_wiki_entry' => 'ps_pen_paper_valid_wiki_entry', '_pspp_wiki' => 'ps_pen_paper_valid_wiki_config',
		'_pspp_currency' => 'ps_pen_paper_valid_currency', '_pspp_wallet' => 'ps_pen_paper_valid_wallet',
		'_pspp_gear' => 'ps_pen_paper_validate_gear_state',
		'_pspp_invitations' => 'ps_pen_paper_valid_invitations', '_pspp_wiki_links' => 'ps_pen_paper_valid_wiki_links',
	);
	if ( isset( $validator[ $key ] ) ) {
		$valid = call_user_func( $validator[ $key ], $snapshot );
		return true === $valid || is_array( $valid );
	}
	$valid = ps_pen_paper_prepare_import_validate_known( $key, $snapshot, $record, $parsed );
	return true === $valid || is_array( $valid );
}

function ps_pen_paper_prepare_import_validate_event( $event, $record, $parsed ) {
	if ( ! is_array( $event ) || ! isset( $event['version'], $event['kind'], $event['visibility'], $event['recipient_id'],
		$event['actor_name'], $event['object_id'], $event['before'], $event['after'], $event['fields'], $event['rules_revision'] ) ||
		1 !== $event['version'] || ! is_string( $event['kind'] ) || ! isset( ps_pen_paper_event_labels()[ $event['kind'] ] ) ||
		! in_array( $event['visibility'], array( 'group', 'owner', 'gm' ), true ) ||
		! is_int( $event['recipient_id'] ) || $event['recipient_id'] < 0 ||
		! is_string( $event['actor_name'] ) || ! is_int( $event['object_id'] ) || $event['object_id'] < 1 ||
		! is_array( $event['before'] ) || ! is_array( $event['after'] ) || ! is_array( $event['fields'] ) ||
		! is_int( $event['rules_revision'] ) || $event['rules_revision'] < 0 ) { return false; }
	$kind = $event['kind'];
	if ( in_array( $kind, array( 'table_action_requested', 'table_action_decided' ), true ) ) {
		$scope = $parsed['records'][ $record['parent_id'] ] ?? null;
		return $scope && 'pspp_campaign' === $scope['type'] && $event['object_id'] === $record['parent_id'] &&
			ps_pen_paper_table_action_event_valid( $event );
	}
	if ( isset( $event['physics_execution_id'] ) && ( ! in_array( $kind, array( 'character_saved', 'character_condition_changed', 'item_saved', 'npc_saved', 'gear_saved' ), true ) || ! is_string( $event['physics_execution_id'] ) || ! wp_is_uuid( $event['physics_execution_id'] ) ) ) { return false; }
	if ( 'physics_output' === $kind ) {
		$scope = $parsed['records'][ $record['parent_id'] ] ?? null;
		return $scope && in_array( $scope['type'], array( 'pspp_universe', 'pspp_campaign' ), true ) &&
			$event['object_id'] === $record['parent_id'] && ps_pen_paper_valid_physics_output_event( $event );
	}
	if ( isset( ps_pen_paper_narration_kinds()[ $kind ] ) ) {
		$scope = $parsed['records'][ $record['parent_id'] ] ?? null;
		return $scope && 'pspp_campaign' === $scope['type'] && $event['object_id'] === $record['parent_id'] && ps_pen_paper_valid_narration_event( $event );
	}
	if ( 'physics_executed' === $kind ) {
		$scope = $parsed['records'][ $record['parent_id'] ] ?? null;
		return $scope && in_array( $scope['type'], array( 'pspp_universe', 'pspp_campaign' ), true ) && $event['object_id'] === $record['parent_id'] &&
			ps_pen_paper_valid_physics_execution_event( $event );
	}
	if ( array_key_exists( 'migration_rules_before', $event ) || array_key_exists( 'migration_rules_after', $event ) ) {
		if ( 'character_saved' !== $kind ||
			! isset( $event['migration_rules_before'], $event['migration_rules_after'] ) ||
			! ps_pen_paper_valid_rules_document( $event['migration_rules_before'] ) ||
			! ps_pen_paper_valid_rules_document( $event['migration_rules_after'] ) ||
			$event['migration_rules_after']['revision'] !== $event['migration_rules_before']['revision'] + 1 ||
			$event['rules_revision'] !== $event['migration_rules_after']['revision'] ||
			$event['fields'] !== $event['migration_rules_after']['fields'] ) { return false; }
	}
	if ( 'campaign_restored' === $kind ) {
		return 'gm' === $event['visibility'] && 0 === $event['recipient_id'] &&
			array( 'revision', 'source_hash', 'backup_id' ) === array_keys( $event['after'] ) &&
			array( 'revision' ) === array_keys( $event['before'] ) &&
			0 === $event['before']['revision'] && 1 === $event['after']['revision'] &&
			is_string( $event['after']['source_hash'] ) && preg_match( '/^[a-f0-9]{64}$/D', $event['after']['source_hash'] ) &&
			is_int( $event['after']['backup_id'] ) && $event['after']['backup_id'] >= 0;
	}
	$checks = array(
		'trade_policy' => 'gm', 'trade_changed' => 'gm', 'adventure_saved' => 'gm', 'adventure_published' => 'gm',
		'adventure_run' => 'owner', 'adventure_group' => 'gm', 'wiki_configured' => 'gm', 'wiki_prepared' => 'gm', 'wiki_published' => 'gm',
		'loot_table_saved' => 'gm', 'loot_rolled' => 'gm', 'loot_awarded' => 'gm', 'npc_saved' => 'gm',
		'npc_offered' => 'gm', 'npc_approved' => 'gm', 'npc_copied' => 'gm', 'currency_saved' => 'gm',
		'wallet_saved' => 'owner', 'rules_saved' => null, 'turn_changed' => 'group', 'access_saved' => 'gm',
		'universe_saved' => 'gm', 'universe_linked' => 'gm',
		'character_created' => 'owner', 'character_saved' => 'owner', 'character_requested' => 'owner',
		'character_approved' => 'owner', 'character_rejected' => 'owner', 'character_context' => 'owner',
		'character_resource_spent' => 'owner', 'scene_saved' => 'gm', 'scene_published' => 'gm',
		'character_condition_changed' => 'owner', 'condition_policy_saved' => 'gm',
		'play_result' => 'owner',
		'scene_withdrawn' => 'gm', 'scene_selected' => 'group', 'map_moved' => 'gm',
		'folio_saved' => 'gm', 'folio_published' => 'gm', 'folio_withdrawn' => 'gm',
		'portrait_saved' => 'owner', 'sheet_style_saved' => 'gm', 'equipment_schema' => 'gm',
		'item_saved' => 'gm', 'gear_saved' => 'owner',
		'invitation_saved' => 'gm', 'wiki_links_saved' => 'gm', 'campaign_lifecycle_saved' => 'gm',
		'character_policy_saved' => 'gm', 'member_invitation_saved' => 'gm', 'universe_members_saved' => 'gm',
		'game_round' => 'group', 'item_action_policy' => 'gm',
		'play_options' => 'gm', 'play_round' => 'group', 'context_help_saved' => 'gm',
	);
	if ( array_key_exists( $kind, $checks ) ) {
		$visibility = $checks[ $kind ];
		if ( ( null !== $visibility && $visibility !== $event['visibility'] ) ||
			! ps_pen_paper_prepare_import_event_snapshot_valid( $kind, $event['before'], $event, $record, $parsed, 'before' ) ||
			! ps_pen_paper_prepare_import_event_snapshot_valid( $kind, $event['after'], $event, $record, $parsed, 'after' ) ) { return false; }
		if ( 'rules_saved' === $kind ) {
			$scope = $parsed['records'][ $record['parent_id'] ] ?? null;
			$expected_visibility = $scope && 'pspp_universe' === $scope['type'] ? 'gm' : 'group';
			if ( $expected_visibility !== $event['visibility'] ||
				$event['after']['revision'] !== $event['rules_revision'] ||
				$event['after']['revision'] !== $event['before']['revision'] + 1 ) { return false; }
		}
	}
	if ( 'membership_saved' === $kind && ( 'gm' !== $event['visibility'] ||
		array( 'revision' ) !== array_keys( $event['before'] ) || array( 'revision' ) !== array_keys( $event['after'] ) ||
		! is_int( $event['before']['revision'] ) || ! is_int( $event['after']['revision'] ) ||
		$event['after']['revision'] !== $event['before']['revision'] + 1 ||
		! isset( $event['member_id'], $event['member_name'], $event['member_before'], $event['member_after'] ) ||
		! is_int( $event['member_id'] ) || $event['member_id'] < 1 || ! is_string( $event['member_name'] ) ||
		! ps_pen_paper_valid_membership_snapshot( $event['member_before'] ) || ! ps_pen_paper_valid_membership_snapshot( $event['member_after'] ) ) ) { return false; }
	if ( in_array( $kind, array( 'character_policy_saved', 'member_invitation_saved', 'universe_members_saved' ), true ) &&
		! ps_pen_paper_valid_policy_event( $event ) ) { return false; }
	if ( in_array( $kind, array( 'character_condition_changed', 'condition_policy_saved' ), true ) && ! ps_pen_paper_valid_condition_event( $event ) ) { return false; }
	if ( 'play_result' === $kind && ! ps_pen_paper_valid_play_result_event( $event ) ) { return false; }
	if ( 'context_help_saved' === $kind && ( $event['object_id'] !== $record['parent_id'] ||
		0 !== $event['recipient_id'] || $event['after']['revision'] !== $event['before']['revision'] + 1 ) ) { return false; }
	if ( in_array( $kind, array( 'game_round', 'item_action_policy', 'play_options', 'play_round' ), true ) &&
		( 0 !== $event['recipient_id'] || $event['after']['revision'] !== $event['before']['revision'] + 1 ) ) { return false; }
	if ( in_array( $kind, array( 'turn_changed', 'access_saved', 'universe_saved', 'universe_linked', 'character_created',
		'character_saved', 'character_requested', 'character_approved', 'character_rejected', 'character_context',
		'scene_saved', 'scene_published', 'scene_withdrawn', 'map_moved', 'scene_selected', 'folio_saved',
		'folio_published', 'folio_withdrawn', 'npc_saved', 'npc_offered', 'npc_approved', 'npc_copied',
		'loot_table_saved', 'loot_rolled', 'loot_awarded', 'trade_policy', 'trade_changed', 'adventure_saved',
		'adventure_published', 'adventure_run', 'adventure_group', 'wiki_configured', 'wiki_prepared', 'wiki_published',
		'portrait_saved', 'sheet_style_saved', 'equipment_schema', 'item_saved', 'gear_saved', 'currency_saved', 'wallet_saved' ), true ) &&
		isset( $event['before']['revision'], $event['after']['revision'] ) &&
		$event['after']['revision'] !== $event['before']['revision'] + 1 ) { return false; }
	if ( 'character_resource_spent' === $kind ) {
		$cost = $event['resource_cost'] ?? null;
		if ( 'owner' !== $event['visibility'] || ! ps_pen_paper_valid_character_resource_cost( $cost ) ||
			! isset( $event['before']['revision'], $event['after']['revision'], $event['before']['active'], $event['after']['active'] ) ||
			$event['before']['revision'] !== $cost['character_revision'] ||
			$event['after']['revision'] !== $cost['character_revision'] + 1 ||
			ps_pen_paper_resource_snapshot_current( $event['before'], $cost['id'] ) !== $cost['before'] ||
			ps_pen_paper_resource_snapshot_current( $event['after'], $cost['id'] ) !== $cost['after'] ) { return false; }
		if ( isset( $cost['shared_base'] ) &&
			( $cost['shared_base']['character_id'] !== $event['object_id'] ||
				$cost['shared_base']['universe_id'] !== $record['parent_id'] ||
				! isset( $parsed['records'][ $event['object_id'] ], $parsed['records'][ $record['parent_id'] ] ) ||
				'pspp_character' !== $parsed['records'][ $event['object_id'] ]['type'] ||
				$record['parent_id'] !== $parsed['records'][ $event['object_id'] ]['parent_id'] ||
				'pspp_universe' !== $parsed['records'][ $record['parent_id'] ]['type'] ) ) { return false; }
	}
	if ( 'wallet_saved' === $kind && ( ! isset( $event['reason'], $event['character_name'] ) ||
		! is_string( $event['reason'] ) || '' === trim( $event['reason'] ) || strlen( $event['reason'] ) > 1000 ||
		! is_string( $event['character_name'] ) ) ) { return false; }
	if ( 'character_context' === $kind ) {
		$rules = ps_pen_paper_import_meta( $parsed, $record['parent_id'], '_pspp_rules' );
		if ( ! is_array( $rules ) && ! empty( $parsed['universe_id'] ) ) {
			$rules = ps_pen_paper_import_meta( $parsed, $parsed['universe_id'], '_pspp_rules' );
		}
		if ( ! is_array( $rules ) ) { return false; }
		$rules['revision'] = max( 1, $event['rules_revision'] );
		$rules['fields'] = $event['fields'];
		if ( ! ps_pen_paper_import_rules_valid( $rules ) ||
			! isset( $event['effective_before'], $event['effective_after'] ) ||
			is_wp_error( $before = ps_pen_paper_context_snapshot( $event['effective_before'], $rules ) ) ||
			is_wp_error( $after = ps_pen_paper_context_snapshot( $event['effective_after'], $rules ) ) ||
			$before !== $event['effective_before'] || $after !== $event['effective_after'] ) { return false; }
	}
	return true;
}

