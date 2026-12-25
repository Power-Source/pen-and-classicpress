<?php
/**
 * Run with WP-CLI against a development site.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
if ( '1' === getenv( 'PSPP_TEST_EXISTING_ADMIN' ) && ! defined( 'CPC_CORE_PLUGINS' ) ) {
	define( 'CPC_CORE_PLUGINS', 'core-profile' );
	require_once dirname( __DIR__, 2 ) . '/ps-community/activity/cpc_profile_tabs.php';
}
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }

ps_pen_paper_register_universe_type();
ps_pen_paper_register_event_type();
ps_pen_paper_register_character_type();
ps_pen_paper_register_campaign_type();
ps_pen_paper_register_npc_type();

$check = static function ( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
};
$original_user = get_current_user_id();
$user_id = 0;
$universe_id = 0;
$campaign_id = 0;
$token = '';
$tokens = array();
$existing_admin = '1' === getenv( 'PSPP_TEST_EXISTING_ADMIN' );

try {
	if ( $existing_admin ) {
		$admins = get_users( array( 'role' => 'administrator', 'fields' => 'ID', 'number' => 1 ) );
		$check( ! empty( $admins ), 'An existing administrator is required.' );
		$user_id = (int) $admins[0];
	} else {
		$user_id = wp_insert_user( array(
			'user_login' => 'pspp-physics-v2-' . wp_generate_password( 12, false ),
			'user_pass' => wp_generate_password( 40 ),
			'role' => 'subscriber',
		) );
		$check( ! is_wp_error( $user_id ), 'V2 test user could not be created.' );
	}
	wp_set_current_user( $user_id );
	if ( ! $existing_admin ) { get_userdata( $user_id )->add_cap( 'ps_pen_paper_create_campaigns' ); }

	$universe_id = wp_insert_post( array(
		'post_type' => 'pspp_universe',
		'post_status' => 'private',
		'post_title' => 'Physics V2 fixture',
		'post_author' => $user_id,
	), true );
	$check( is_int( $universe_id ) && $universe_id > 0, 'V2 test universe could not be created.' );
	add_post_meta( $universe_id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Physics V2 fixture', 'description' => '' ) );
	$policy = ps_pen_paper_save_character_policy( $universe_id, array(
		'max_characters' => '2', 'creation_access' => 'site', 'custom_portraits' => 'disabled', 'member_invites' => 'approval',
	), '0' );
	$check( ! is_wp_error( $policy ), 'V2 fixture character policy could not be saved.' );

	$rules = ps_pen_paper_save_rules( $universe_id, array(
		'name' => 'V2 test rules',
		'description' => '',
		'dice' => array( '6' ),
		'fields' => array(
			array( 'id' => '', 'label' => 'Kraft', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '20', 'start' => '5' ),
			array( 'id' => '', 'label' => 'Herkunft', 'type' => 'choice', 'description' => '', 'choices' => array( '1', 'Andere' ), 'start' => '' ),
			array( 'id' => '', 'label' => 'Beruf', 'type' => 'text', 'description' => '', 'choices' => array( 'Heiler', 'Forscher' ), 'start' => '' ),
		),
	), '0' );
	$check( ! is_wp_error( $rules ), 'V2 test rules could not be saved.' );
	$field_id = $rules['fields'][0]['id'];
	$choice_id = $rules['fields'][1]['id'];
	$text_choice_id = $rules['fields'][2]['id'];
	$document = ps_pen_paper_universe_document( $universe_id );
	$automatic_index = ps_pen_paper_physics_source_index( $universe_id );
	if ( is_wp_error( $automatic_index ) ) { throw new RuntimeException( 'Physics index: ' . $automatic_index->get_error_message() ); }
	$check( ! is_wp_error( $automatic_index ) && ! $automatic_index['symbol_index_sync_required'],
		'Saving universe rules did not synchronize the symbol index.' );
	$sync_request = new WP_REST_Request( 'POST' );
	$sync_request->set_param( 'id', $universe_id );
	$sync_request->set_header( 'content-type', 'application/json' );
	$sync_request->set_body( wp_json_encode( array(
		'operation' => 'sync_index', 'revision' => (string) $document['revision'],
		'epoch' => ps_pen_paper_scope_epoch( $universe_id ),
	) ) );
	$sync_response = ps_pen_paper_physics_engine_request( $sync_request );
	$symbol_index = $sync_response instanceof WP_REST_Response ? $sync_response->get_data() : $sync_response;
	$check( ! is_wp_error( $symbol_index ) && isset( $symbol_index['symbol_index_version'], $symbol_index['symbols'] ) &&
		2 === $symbol_index['symbol_index_version'],
		'Physics engine API could not synchronize its symbol index.' );
	$symbol_ids = array_column( $symbol_index['symbols'], 'id' );
	$check( count( $symbol_ids ) === count( array_unique( $symbol_ids ) ), 'Physics symbol IDs are not unique.' );
	$tag_symbol = null;
	foreach ( $symbol_index['symbols'] as $symbol ) {
		if ( 'tag' === $symbol['kind'] && 'Aktion' === $symbol['label'] ) { $tag_symbol = $symbol; break; }
	}
	$check( is_array( $tag_symbol ) && wp_is_uuid( $tag_symbol['id'] ), 'Existing event tags were not indexed with stable IDs.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$renamed_index = ps_pen_paper_rename_physics_symbol( $universe_id, $tag_symbol['id'], 'Aktion neu', (string) $document['revision'] );
	$renamed_tag = null;
	if ( ! is_wp_error( $renamed_index ) ) {
		foreach ( $renamed_index['symbols'] as $symbol ) {
			if ( $tag_symbol['id'] === $symbol['id'] ) { $renamed_tag = $symbol; break; }
		}
	}
	$check( is_array( $renamed_tag ) && 'Aktion neu' === $renamed_tag['label'] && 'Aktion' === $renamed_tag['value'],
		'Renaming an indexed tag changed its canonical value or identity.' );
	$symbol_index = $renamed_index;
	$document = ps_pen_paper_universe_document( $universe_id );
	$unchanged_index = ps_pen_paper_sync_physics_symbol_index( $universe_id, (string) $document['revision'] );
	$check( ! is_wp_error( $unchanged_index ) && $unchanged_index['universe_revision'] === $symbol_index['universe_revision'],
		'Synchronizing an unchanged symbol index unexpectedly changed the universe revision.' );
	$catalogue_request = new WP_REST_Request( 'GET' );
	$catalogue_request->set_param( 'id', $universe_id );
	$catalogue_response = ps_pen_paper_physics_engine_request( $catalogue_request );
	$catalogue = $catalogue_response instanceof WP_REST_Response ? $catalogue_response->get_data() : array();
	$check( isset( $catalogue['api_version'], $catalogue['libraries']['player'], $catalogue['libraries']['math'] ) &&
		$catalogue['libraries']['player']['available'] &&
		in_array( 'roll', $catalogue['libraries']['math']['blocks'], true ) &&
		! $catalogue['libraries']['currency']['available'] && isset( $catalogue['symbols'] ) &&
		isset( $catalogue['symbol_index_sync_required'] ) && ! $catalogue['symbol_index_sync_required'],
		'Physics engine GET did not return the universe-specific libraries and symbol index.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$create_request = new WP_REST_Request( 'POST' );
	$create_request->set_param( 'id', $universe_id );
	$create_request->set_header( 'content-type', 'application/json' );
	$create_request->set_body( wp_json_encode( array(
		'operation' => 'create_symbol', 'kind' => 'tag', 'scope' => 'universe',
		'key' => 'Eigene Kraftprobe', 'label' => 'Eigene Kraftprobe',
		'revision' => (string) $document['revision'], 'epoch' => ps_pen_paper_scope_epoch( $universe_id ),
	) ) );
	$created_response = ps_pen_paper_physics_engine_request( $create_request );
	$created_index = $created_response instanceof WP_REST_Response ? $created_response->get_data() : $created_response;
	$custom_tag = null;
	$created_symbols = is_array( $created_index ) && isset( $created_index['symbols'] ) ? $created_index['symbols'] : array();
	foreach ( $created_symbols as $symbol ) {
		if ( 'tag' === $symbol['kind'] && 'Eigene Kraftprobe' === $symbol['value'] ) { $custom_tag = $symbol; break; }
	}
	$check( ! is_wp_error( $created_index ) && is_array( $custom_tag ) && wp_is_uuid( $custom_tag['id'] ) &&
		isset( $created_index['universe_revision'] ) && $created_index['universe_revision'] === $document['revision'] + 1,
		'The engine API could not create a persistent symbol for a new tag.' );
	$document = ps_pen_paper_universe_document( $universe_id );

	$character_id = ps_pen_paper_save_character( $universe_id, 0, $user_id, array(
		'name' => 'V2 test character',
		'values' => array( $field_id => '5', $choice_id => '1', $text_choice_id => 'Heiler' ),
	), '0', '1' );
	$check( is_int( $character_id ), 'V2 test character could not be created.' );
	$target_id = ps_pen_paper_save_character( $universe_id, 0, $user_id, array(
		'name' => 'V2 target', 'values' => array( $field_id => '5', $choice_id => 'Andere', $text_choice_id => '' ),
	), '0', '1' );
	$check( is_int( $target_id ), 'V2 target character could not be created.' );
	$before_upgrade = ps_pen_paper_raw_character_state( $character_id );
	$before_rules = ps_pen_paper_get_rules( $universe_id );
	$legacy_document = ps_pen_paper_universe_document( $universe_id );
	foreach ( $legacy_document['physics_symbols'] as $id => $symbol ) {
		if ( 'source' === $symbol['kind'] && 0 === strpos( $symbol['keys'][0], 'choice:' ) ) {
			unset( $legacy_document['physics_symbols'][ $id ] );
		}
	}
	update_post_meta( $universe_id, '_pspp_universe', $legacy_document );
	$legacy_index = ps_pen_paper_physics_source_index( $universe_id );
	$check( ! is_wp_error( $legacy_index ) && $legacy_index['symbol_index_sync_required'], 'Old rules did not request a symbol-index sync.' );
	$catalogue = ps_pen_paper_sync_physics_symbol_index( $universe_id, (string) $legacy_document['revision'] );
	$check( ! is_wp_error( $catalogue ) && ! $catalogue['symbol_index_sync_required'] &&
		$before_upgrade === ps_pen_paper_raw_character_state( $character_id ) &&
		$before_rules === ps_pen_paper_get_rules( $universe_id ), 'Index synchronization migrated a character or its rules.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$choice_symbols = array();
	foreach ( $catalogue['symbols'] as $symbol ) {
		if ( in_array( $symbol['value'], array( 'choice:actor:' . $choice_id, 'choice:target:' . $choice_id,
			'choice:target:' . $text_choice_id ), true ) ) { $choice_symbols[ $symbol['value'] ] = $symbol['id']; }
	}
	$check( 3 === count( $choice_symbols ), 'Choice sources were not exposed to the editor.' );
	$choice_program = array( 'version' => 2, 'name' => 'Auswahl', 'description' => 'Vergleicht Auswahlen.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $choice_symbols[ 'choice:actor:' . $choice_id ] ) ),
		array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => '1' ),
			'then' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $choice_symbols[ 'choice:target:' . $choice_id ] ) ) ),
			'else' => array() ),
	) );
	$choice_preview = ps_pen_paper_physics_program_character_preview( $universe_id, (string) $document['revision'], '',
		$choice_program, array( 'actor' => $character_id, 'target' => $target_id ), ps_pen_paper_scope_epoch( $universe_id ), INF );
	$check( ! is_wp_error( $choice_preview ) && 'Andere' === $choice_preview['value'] &&
		'1' === $choice_preview['facts'][ 'choice:actor:' . $choice_id ], 'Choice values were not resolved as typed text.' );
	$missing_target = ps_pen_paper_physics_program_character_preview( $universe_id, (string) $document['revision'], '',
		$choice_program, array( 'actor' => $character_id, 'target' => 0 ), ps_pen_paper_scope_epoch( $universe_id ), INF );
	$check( is_wp_error( $missing_target ), 'A missing target supplied a choice value.' );
	$numeric_comparison = $choice_program;
	$numeric_comparison['steps'][1]['operand']['value'] = 1;
	$numeric_comparison['steps'][1]['else'] = array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 'not equal' ) ),
	);
	$numeric_preview = ps_pen_paper_physics_program_character_preview( $universe_id, (string) $document['revision'], '',
		$numeric_comparison, array( 'actor' => $character_id, 'target' => $target_id ), ps_pen_paper_scope_epoch( $universe_id ), INF );
	$check( ! is_wp_error( $numeric_preview ) && 'not equal' === $numeric_preview['value'], 'A text choice equaled a number.' );
	$empty_choice = $choice_program;
	$empty_choice['steps'] = array( array( 'type' => 'value', 'operand' => array(
		'type' => 'symbol', 'value' => $choice_symbols[ 'choice:target:' . $text_choice_id ] ) ) );
	$empty_preview = ps_pen_paper_physics_program_character_preview( $universe_id, (string) $document['revision'], '',
		$empty_choice, array( 'actor' => $character_id, 'target' => $target_id ), ps_pen_paper_scope_epoch( $universe_id ), INF );
	$check( ! is_wp_error( $empty_preview ) && '' === $empty_preview['value'], 'An optional empty selection was not available as text.' );
	$case_choice = $choice_program;
	$case_choice['steps'][0]['operand']['value'] = $choice_symbols[ 'choice:target:' . $choice_id ];
	$case_choice['steps'][1]['operand']['value'] = 'andere';
	$case_choice['steps'][1]['else'] = array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 'case-sensitive' ) ),
	);
	$case_preview = ps_pen_paper_physics_program_character_preview( $universe_id, (string) $document['revision'], '',
		$case_choice, array( 'actor' => $character_id, 'target' => $target_id ), ps_pen_paper_scope_epoch( $universe_id ), INF );
	$check( ! is_wp_error( $case_preview ) && 'case-sensitive' === $case_preview['value'], 'Text choices compared without case sensitivity.' );
	$choice_effect = $choice_program;
	$choice_effect['steps'][1]['then'][] = array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 0 ) );
	$choice_effect['steps'][1]['then'][] = array( 'type' => 'effect', 'target' => 'actor:' . $field_id, 'operator' => 'add' );
	$choice_program_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $choice_effect, (string) $document['revision'] );
	$check( is_string( $choice_program_id ) && wp_is_uuid( $choice_program_id ), 'Choice physics could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$choice_participants = array( 'actor' => $character_id, 'target' => $target_id );
	$choice_prepared = ps_pen_paper_prepare_program_character_execution( $universe_id, (string) $document['revision'], $choice_program_id,
		$choice_effect, $choice_participants, ps_pen_paper_scope_epoch( $universe_id ), INF );
	$check( ! is_wp_error( $choice_prepared ) && wp_is_uuid( $choice_prepared['token'] ), 'Choice physics preparation failed.' );
	$token = $choice_prepared['token'];
	$tokens[] = $token;
	$check( true === ps_pen_paper_execute_program_character_preview( $universe_id, $token, $choice_effect, $choice_participants, INF ),
		'Choice physics execution failed.' );
	$choice_events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $universe_id ) );
	$choice_receipts = array_values( array_filter( $choice_events['events'], static function ( $event ) use ( $token ) {
		return 'physics_executed' === $event['kind'] && $token === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $choice_receipts ) && ps_pen_paper_valid_physics_execution_event( $choice_receipts[0] ),
		'Choice physics receipt did not replay.' );
	$choice_receipt = $choice_receipts[0];
	$context_actors = $choice_receipt['physics']['runtime_context']['actors'];
	$check( array( $choice_id => '1' ) === $context_actors['actor']['choices'] &&
		array( $choice_id => 'Andere' ) === $context_actors['target']['choices'] &&
		! isset( $choice_receipt['physics']['result']['facts'][ 'choice:actor:' . $text_choice_id ] ),
		'The receipt exposed an unreferenced character selection.' );
	$check( is_wp_error( ps_pen_paper_get_event( ps_pen_paper_get_universe( $universe_id ), $choice_receipt['id'], true ) ),
		'A player-view request exposed the GM-only physics receipt.' );
	$tampered = $choice_receipt;
	$tampered['physics']['runtime_context']['actors']['actor']['choices'][ $choice_id ] = 'Andere';
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'Changed frozen choice was accepted.' );
	$active_state = ps_pen_paper_raw_character_state( $character_id );
	$pending_state = $active_state;
	$pending_state['pending'] = $active_state['active'];
	$pending_state['pending']['values'][ $choice_id ] = 'Andere';
	update_post_meta( $character_id, '_pspp_character', $pending_state );
	$pending_context = ps_pen_paper_physics_context_snapshot( ps_pen_paper_get_universe( $universe_id ),
		array( 'actor' => $character_id, 'target' => 0 ), array( 'choice:actor:' . $choice_id ) );
	$pending_facts = is_wp_error( $pending_context ) ? $pending_context : ps_pen_paper_physics_context_facts( $pending_context, $rules );
	$check( ! is_wp_error( $pending_facts ) && '1' === $pending_facts[ 'choice:actor:' . $choice_id ],
		'The physics context exposed an unapproved choice.' );
	update_post_meta( $character_id, '_pspp_character', $active_state );
	$target_state = ps_pen_paper_raw_character_state( $target_id );
	$target_changed = ps_pen_paper_save_character( $universe_id, $target_id, $user_id, array(
		'name' => 'V2 target', 'values' => array( $field_id => '5', $choice_id => '1', $text_choice_id => '' ),
	), (string) $target_state['revision'], '1' );
	$check( ! is_wp_error( $target_changed ) && ps_pen_paper_valid_physics_execution_event( $choice_receipt ),
		'Changing a live selection invalidated the frozen receipt.' );
	$legacy_program = array( 'version' => 2, 'name' => 'Älterer Kontext', 'description' => 'Bisheriges Kontextformat.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:name' ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 0 ) ),
		array( 'type' => 'effect', 'target' => 'actor:' . $field_id, 'operator' => 'add' ),
	) );
	$document = ps_pen_paper_universe_document( $universe_id );
	$legacy_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $legacy_program, (string) $document['revision'] );
	$check( is_string( $legacy_id ) && wp_is_uuid( $legacy_id ), 'Legacy-context rule could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$legacy_participants = array( 'actor' => $character_id, 'target' => 0 );
	$legacy_prepared = ps_pen_paper_prepare_program_character_execution( $universe_id, (string) $document['revision'], $legacy_id,
		$legacy_program, $legacy_participants, ps_pen_paper_scope_epoch( $universe_id ), INF );
	$check( ! is_wp_error( $legacy_prepared ), 'Legacy-context preparation failed.' );
	$token = $legacy_prepared['token'];
	$tokens[] = $token;
	$check( true === ps_pen_paper_execute_program_character_preview( $universe_id, $token, $legacy_program, $legacy_participants, INF ),
		'Legacy-context execution failed.' );
	$legacy_events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $universe_id ) );
	$legacy_receipts = array_values( array_filter( $legacy_events['events'], static function ( $event ) use ( $token ) {
		return 'physics_executed' === $event['kind'] && $token === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $legacy_receipts ) && 12 === $legacy_receipts[0]['physics']['version'] &&
		! isset( $legacy_receipts[0]['physics']['runtime_context']['actors']['actor']['choices'] ) &&
		ps_pen_paper_valid_physics_execution_event( $legacy_receipts[0] ), 'A receipt in the old context format failed replay.' );

	$campaign_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private',
		'post_author' => $user_id, 'post_title' => 'Physics mixed context fixture' ), true );
	$check( is_int( $campaign_id ) && $campaign_id > 0, 'Mixed-context campaign fixture failed.' );
	add_post_meta( $campaign_id, '_pspp_rules', $rules );
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$campaign_character = ps_pen_paper_save_character( $campaign_id, 0, $user_id, array(
		'name' => 'Context character', 'values' => array( $field_id => '5', $choice_id => '1', $text_choice_id => 'Heiler' ),
	), '0', '1' );
	$npc_id = ps_pen_paper_save_npc( $campaign, 0, array(
		'kind' => 'npc', 'name' => 'Context NPC', 'description' => 'Hidden description', 'secret' => 'Hidden secret',
		'properties' => 'Farbe | Blau', 'values' => 'Mut | 9', 'scene_id' => '0',
	), '0' );
	$check( is_int( $campaign_character ) && is_int( $npc_id ), 'Mixed-context figures could not be created.' );
	$context_keys = array( 'choice:actor:' . $choice_id, 'target:npc:value:Mut' );
	$context = ps_pen_paper_physics_context_snapshot( $campaign, array( 'actor' => $campaign_character, 'target' => $npc_id ), $context_keys );
	$context_facts = is_wp_error( $context ) ? $context : ps_pen_paper_physics_context_facts( $context, $rules );
	$check( ! is_wp_error( $context_facts ) && '1' === $context_facts[ $context_keys[0] ] &&
		9 === $context_facts[ $context_keys[1] ] && '' === $context['actors']['target']['npc']['npc']['secret'] &&
		'' === $context['actors']['target']['npc']['npc']['description'], 'Mixed NPC/character context lost values or exposed secrets.' );
	$mixed_program = array( 'version' => 2, 'name' => 'Gemischter Kontext', 'description' => 'Nutzt zwei Figurentypen.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => $context_keys[0] ) ),
		array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => '1' ),
			'then' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => $context_keys[1] ) ) ),
			'else' => array() ),
	) );
	$mixed_result = ps_pen_paper_physics_program_preview( $mixed_program, array(), $context_facts, array(), $rules['dice'] );
	$check( ! is_wp_error( $mixed_result ) && 9 === $mixed_result['value'], 'Mixed NPC/character sources did not execute together.' );
	$reverse_keys = array( 'actor:npc:value:Mut', 'choice:target:' . $choice_id );
	$reverse = ps_pen_paper_physics_context_snapshot( $campaign, array( 'actor' => $npc_id, 'target' => $campaign_character ), $reverse_keys );
	$reverse_facts = is_wp_error( $reverse ) ? $reverse : ps_pen_paper_physics_context_facts( $reverse, $rules );
	$check( ! is_wp_error( $reverse_facts ) && 9 === $reverse_facts[ $reverse_keys[0] ] &&
		'1' === $reverse_facts[ $reverse_keys[1] ], 'Reversed NPC/character roles lost their typed sources.' );
	$bad_context = ps_pen_paper_physics_context_snapshot( $campaign, array( 'actor' => $npc_id, 'target' => $campaign_character ),
		array( 'choice:actor:' . $choice_id ) );
	$check( is_wp_error( $bad_context ), 'An NPC incorrectly supplied a character choice.' );
	$effect_symbol = null;
	foreach ( $catalogue['symbols'] as $symbol ) {
		if ( 'source' === $symbol['kind'] && 'actor:' . $field_id === $symbol['value'] && $symbol['active'] ) {
			$effect_symbol = $symbol; break;
		}
	}
	$check( is_array( $effect_symbol ) && wp_is_uuid( $effect_symbol['id'] ), 'Character sources were not exposed as indexed symbols.' );

	$program = array(
		'version' => 2,
		'name' => 'V2 Wirkung',
		'description' => 'Erhöht Kraft.',
		'steps' => array(
			array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
			array( 'type' => 'math', 'operator' => 'add', 'operand' => array( 'type' => 'symbol', 'value' => $effect_symbol['id'] ), 'rounding' => 'nearest' ),
			array( 'type' => 'effect', 'target' => $effect_symbol['id'], 'operator' => 'add' ),
			array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $custom_tag['id'] ) ),
		),
	);
	$document = ps_pen_paper_universe_document( $universe_id );
	$program_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $program, (string) $document['revision'] );
	$check( is_string( $program_id ) && wp_is_uuid( $program_id ), 'V2 program could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$invalid_program = $program;
	$invalid_program['steps'][1]['operand']['value'] = wp_generate_uuid4();
	$check( is_wp_error( ps_pen_paper_save_universe_physics_program( $universe_id, '', $invalid_program, (string) $document['revision'] ) ),
		'Saving a program with an unknown symbol ID was not rejected.' );
	$symbol_index = ps_pen_paper_physics_source_index( $universe_id );
	$rule_symbol = array_filter( $symbol_index['symbols'], static function ( $symbol ) use ( $program_id ) {
		return 'physics_rule' === $symbol['kind'] && $program_id === $symbol['id'];
	} );
	$check( 1 === count( $rule_symbol ), 'Saved physics rules were not exposed as indexed symbols.' );
	$revision = (string) $document['revision'];
	$epoch = ps_pen_paper_scope_epoch( $universe_id );
	$participants = array( 'actor' => $character_id, 'target' => 0 );
	$details = ps_pen_paper_physics_program_character_preview(
		$universe_id,
		$revision,
		$program_id,
		$program,
		$participants,
		$epoch,
		INF,
		true
	);
	$check( ! is_wp_error( $details ) && 12 === $details['result']['state'][ 'actor:' . $field_id ], 'V2 preview did not resolve UUID operands and effect targets.' );

	$prepared = ps_pen_paper_prepare_program_character_execution( $universe_id, $revision, $program_id, $program, $participants, $epoch, INF );
	$check( ! is_wp_error( $prepared ) && wp_is_uuid( $prepared['token'] ), 'V2 preview could not be stored.' );
	$token = $prepared['token'];
	$tokens[] = $token;
	$check( true === ps_pen_paper_execute_program_character_preview( $universe_id, $token, $program, $participants, INF ),
		'V2 preview execution failed.' );
	$state = ps_pen_paper_raw_character_state( $character_id );
	$check( 12 === $state['active']['values'][ $field_id ], 'V2 effect was not applied.' );

	$events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $universe_id ) );
	$check( ! is_wp_error( $events ), 'V2 execution history could not be read.' );
	$receipts = array_values( array_filter( $events['events'], static function ( $event ) use ( $token ) {
		return 'physics_executed' === $event['kind'] && $token === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $receipts ) && ps_pen_paper_valid_physics_execution_event( $receipts[0] ),
		'V2 execution receipt was not persisted or validated.' );
} finally {
	wp_set_current_user( $original_user );
	foreach ( $tokens as $saved_token ) { delete_transient( 'pspp_program_preview_' . $saved_token ); }
	if ( is_int( $universe_id ) && $universe_id > 0 ) {
		$children = get_posts( array(
			'post_parent' => $universe_id,
			'post_type' => 'any',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields' => 'ids',
		) );
		foreach ( $children as $child ) { wp_delete_post( (int) $child, true ); }
		wp_delete_post( $universe_id, true );
	}
	if ( is_int( $campaign_id ) && $campaign_id > 0 ) {
		$children = get_posts( array( 'post_parent' => $campaign_id, 'post_type' => 'any', 'post_status' => 'any',
			'numberposts' => -1, 'fields' => 'ids' ) );
		foreach ( $children as $child ) { wp_delete_post( (int) $child, true ); }
		wp_delete_post( $campaign_id, true );
	}
	if ( ! $existing_admin && is_int( $user_id ) && $user_id > 0 ) { is_multisite() ? wpmu_delete_user( $user_id ) : wp_delete_user( $user_id ); }
}

WP_CLI::success( 'Universe physics V2 program, effect and receipt passed.' );
