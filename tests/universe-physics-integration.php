<?php
/**
 * Run with WP-CLI against a development site.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
ps_pen_paper_register_universe_type();
ps_pen_paper_register_event_type();
ps_pen_paper_register_campaign_type();
ps_pen_paper_register_character_type();
ps_pen_paper_register_item_type();
global $wpdb;
$original_user = get_current_user_id(); $users = array(); $universe_id = 0; $campaign_id = 0; $copied_campaign = 0; $copied_universe = 0; $token = '';
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'owner', 'other' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-physics-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( ! is_wp_error( $id ), 'Fixture user failed.' ); $users[ $role ] = $id;
	}
	wp_set_current_user( $users['owner'] );
	get_userdata( $users['owner'] )->add_cap( 'ps_pen_paper_create_campaigns' );
	$universe_id = wp_insert_post( array( 'post_type' => 'pspp_universe', 'post_status' => 'private', 'post_title' => 'Physics fixture', 'post_author' => $users['owner'] ), true );
	$check( is_int( $universe_id ) && $universe_id > 0, 'Fixture universe failed.' );
	add_post_meta( $universe_id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Physics fixture', 'description' => '' ) );
	$input = array( 'name' => 'Angriff', 'terms' => array(
		array( 'operator' => 'add', 'type' => 'dice', 'value' => 'W6' ),
		array( 'operator' => 'add', 'type' => 'variable', 'value' => 'Waffenwert' ),
		array( 'operator' => 'subtract', 'type' => 'constant', 'value' => '2' ),
	) );
	$formula = ps_pen_paper_universe_physics_prepare_formula( $input );
	$check( ! is_wp_error( $formula ) && true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $formula, '1' ), 'Could not save formula.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( 2 === $document['revision'] && 1 === count( $document['physics_formulas'] ) &&
		$formula === reset( $document['physics_formulas'] ), 'Saved formula did not persist.' );
	$id = key( $document['physics_formulas'] );
	$check( is_wp_error( ps_pen_paper_save_universe_physics_formula( $universe_id, $id, $formula, '1' ) ), 'Stale save accepted.' );
	$bad = $input; $bad['terms'][0]['value'] = 'W6;system()';
	$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $bad ) ), 'Unsafe formula accepted.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_save_universe_physics_formula( $universe_id, $id, $formula, '2' ) ), 'Unauthorized formula edit accepted.' );
	wp_set_current_user( $users['owner'] );
	$check( $universe_id === ps_pen_paper_save_universe( $universe_id, array( 'name' => 'Renamed', 'description' => '' ), '2' ) &&
		$formula === ps_pen_paper_universe_document( $universe_id )['physics_formulas'][ $id ], 'Universe edit removed formula.' );
	$rules = ps_pen_paper_save_rules( $universe_id, array( 'name' => 'Physics rules', 'description' => '', 'dice' => array( '6' ), 'fields' => array(
		array( 'id' => '', 'label' => 'Geschick', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '20', 'start' => '5' ),
		array( 'id' => '', 'label' => 'Energie', 'type' => 'resource', 'description' => '', 'min' => '0', 'max' => '20', 'start' => '7' ),
	) ), '0' );
	$check( ! is_wp_error( $rules ), 'Physics rules fixture failed.' );
	$attribute = $rules['fields'][0]['id']; $resource = $rules['fields'][1]['id'];
	$character = ps_pen_paper_save_character( $universe_id, 0, $users['owner'], array( 'name' => 'Physics hero', 'values' => array(
		$attribute => '5', $resource => array( 'current' => '7', 'maximum' => '20' ),
	) ), '0', '1' );
	$check( is_int( $character ), 'Physics character fixture failed.' );
	$target_character = ps_pen_paper_save_character( $universe_id, 0, $users['other'], array( 'name' => 'Physics target', 'values' => array(
		$attribute => '5', $resource => array( 'current' => '7', 'maximum' => '20' ),
	) ), '0', '1' );
	$check( is_int( $target_character ) && $target_character === ps_pen_paper_save_character( $universe_id, $target_character, $users['other'],
		array( 'name' => 'Physics target', 'values' => array( $attribute => '5', $resource => array( 'current' => '3', 'maximum' => '20' ) ) ), '1', '1' ), 'Physics target fixture failed.' );
	$sourced = ps_pen_paper_universe_physics_prepare_formula( array( 'name' => 'Figurenwerte', 'terms' => array(
		array( 'operator' => 'add', 'type' => 'actor_field', 'value' => '', 'reference' => $attribute ),
		array( 'operator' => 'subtract', 'type' => 'target_field', 'value' => '', 'reference' => $resource ),
		array( 'operator' => 'add', 'type' => 'variable', 'value' => 'actor_field:' . $attribute, 'reference' => '' ),
	), 'condition' => array( 'operator' => 'gte', 'value' => '2' ), 'effects' => array(
		array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add' ),
		array( 'role' => 'target', 'field' => $resource, 'operator' => 'subtract' ),
		array( 'role' => 'target', 'field' => $resource, 'operator' => 'add' ),
	) ) );
	$check( ! is_wp_error( $sourced ) && true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $sourced, '3' ), 'Sourced formula could not be saved.' );
	$source_document = ps_pen_paper_universe_document( $universe_id ); end( $source_document['physics_formulas'] ); $sourced_id = key( $source_document['physics_formulas'] );
	$universe = ps_pen_paper_get_universe( $universe_id );
	$before_character = ps_pen_paper_raw_character_state( $character );
	$fields = ps_pen_paper_universe_physics_resolve_fields( $universe, $sourced['terms'], array( 'actor' => $character, 'target' => $target_character ) );
	$calculation = ps_pen_paper_universe_physics_calculate( $sourced['terms'], array( 'actor_field:' . $attribute => 10 ), $rules['dice'], $fields );
	$check( ! is_wp_error( $fields ) && ! is_wp_error( $calculation ) && 12 === $calculation['total'] &&
		$before_character === ps_pen_paper_raw_character_state( $character ), 'Character and resource sources did not resolve independently without changes.' );
	$before_target = ps_pen_paper_raw_character_state( $target_character );
	$effects = ps_pen_paper_universe_physics_preview_effects( $universe, $sourced, array( 'actor' => $character, 'target' => $target_character ), 2 );
	$check( ! is_wp_error( $effects ) && $effects['met'] && 3 === count( $effects['steps'] ) &&
		7 === $effects['steps'][0]['after'] && 1 === $effects['steps'][1]['after'] && 3 === $effects['steps'][2]['after'] &&
		$before_character === ps_pen_paper_raw_character_state( $character ) && $before_target === ps_pen_paper_raw_character_state( $target_character ),
		'Multiple effects were not simulated in order without changing characters.' );
	$effects = ps_pen_paper_universe_physics_preview_effects( $universe, $sourced, array( 'actor' => $character, 'target' => $target_character ), 1 );
	$check( ! is_wp_error( $effects ) && ! $effects['met'] && array() === $effects['steps'], 'Unmet condition simulated effects.' );
	$upper_bound = $sourced; $upper_bound['condition']['operator'] = 'lte';
	$effects = ps_pen_paper_universe_physics_preview_effects( $universe, $upper_bound, array( 'actor' => $character, 'target' => $target_character ), 2 );
	$check( ! is_wp_error( $effects ) && $effects['met'], 'Inclusive upper-bound condition failed.' );
	$effects = ps_pen_paper_universe_physics_preview_effects( $universe, $sourced, array( 'actor' => $character, 'target' => $character ), 2 );
	$check( ! is_wp_error( $effects ) && 7 === $effects['steps'][0]['after'] && 5 === $effects['steps'][1]['after'] &&
		7 === $effects['steps'][2]['after'], 'Same-character roles did not share the simulated snapshot.' );
	$check( is_wp_error( ps_pen_paper_universe_physics_preview_effects( $universe, $sourced, array( 'actor' => $character, 'target' => $target_character ), 4 ) ),
		'Out-of-bounds intermediate effect accepted.' );
	$check( is_wp_error( ps_pen_paper_universe_physics_preview_effects( $universe, $sourced, array( 'actor' => $character ), 2 ) ),
		'Missing effect participant accepted.' );
	$invalid_effect = $sourced; $invalid_effect['effects'][0]['field'] = wp_generate_uuid4();
	$check( is_wp_error( ps_pen_paper_universe_physics_preview_effects( $universe, $invalid_effect, array( 'actor' => $character, 'target' => $target_character ), 2 ) ),
		'Missing effect field accepted.' );
	$invalid_effect = $sourced; $invalid_effect['effects'] = null;
	$check( ! ps_pen_paper_universe_physics_valid_formula( $invalid_effect ), 'Malformed effects accepted.' );
	$check( is_wp_error( ps_pen_paper_universe_physics_resolve_fields( $universe, $sourced['terms'], array( 'actor' => $character, 'target' => 999999999 ) ) ), 'Missing target accepted.' );
	$missing = $sourced['terms']; $missing[0]['value'] = wp_generate_uuid4();
	$check( is_wp_error( ps_pen_paper_universe_physics_resolve_fields( $universe, $missing, array( 'actor' => $character, 'target' => $character ) ) ), 'Missing field accepted.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_universe_physics_resolve_fields( $universe, $sourced['terms'], array( 'actor' => $character, 'target' => $character ) ) ), 'Unauthorized character source accepted.' );
	$check( is_wp_error( ps_pen_paper_universe_physics_preview_effects( $universe, $sourced, array( 'actor' => $character, 'target' => $target_character ), 2 ) ), 'Unauthorized effect preview accepted.' );
	wp_set_current_user( $users['owner'] );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ), 'Formula document rejected on import validation.' );
	$document['physics_formulas'][ $id ]['terms'][0]['value'] = 'W6;system()';
	$check( ! ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ), 'Invalid imported formula accepted.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$document['physics_formulas'][ $sourced_id ]['effects'][0]['operator'] = 'execute';
	$check( ! ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ), 'Invalid imported effect accepted.' );
	$events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $universe_id ) );
	$check( ! is_wp_error( $events ), 'Formula save broke the event journal.' );

	$campaign_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_title' => 'Physics export', 'post_author' => $users['owner'] ), true );
	$check( is_int( $campaign_id ) && $campaign_id > 0, 'Fixture campaign failed.' );
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['owner'] );
	$linked = ps_pen_paper_save_universe_link( $campaign_id, $universe_id, '0', '4', 'confirmed' );
	$check( ! is_wp_error( $linked ), 'Universe link failed.' );
	$archive = ps_pen_paper_export_campaign( $campaign_id, 'complete' );
	$check( ! is_wp_error( $archive ), 'Physics export failed.' );
	$json = wp_json_encode( $archive, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$parsed = ps_pen_paper_parse_import( $json );
	$check( ! is_wp_error( $parsed ), 'Physics export could not be parsed.' );
	$token = ps_pen_paper_create_import_preview( $json );
	$check( is_string( $token ), 'Physics import preview failed.' );
	$options = array( 'operation' => 'copy', 'target_id' => 0, 'universe_mode' => 'copy', 'universe_id' => 0, 'users' => array(), 'bases' => array() );
	foreach ( $parsed['users'] as $user_id => $required ) { $options['users'][ $user_id ] = $users['owner']; }
	$stored = ps_pen_paper_get_import_preview( $token );
	$check( ! is_wp_error( $stored ), 'Physics import preview disappeared.' );
	$stored['options'] = $options;
	$check( set_transient( ps_pen_paper_import_preview_key( $token ), $stored, $stored['expires'] - time() ), 'Physics import configuration could not be saved.' );
	$plan = ps_pen_paper_import_configuration( $parsed, $options );
	$check( ! is_wp_error( $plan ) && ! $plan['conflicts'], 'Physics import configuration failed.' );
	$restored = ps_pen_paper_restore_campaign( $token, ps_pen_paper_restore_fingerprint( $parsed, $options, $plan ), false, 'private' );
	$check( ! is_wp_error( $restored ), 'Physics restore failed' . ( is_wp_error( $restored ) ? ': ' . $restored->get_error_message() : '' ) );
	$copied_campaign = $restored['campaign_id'];
	$copied_universe = ps_pen_paper_get_universe_link( $copied_campaign )['universe_id'];
	$copied_document = ps_pen_paper_universe_document( $copied_universe );
	$check( $copied_universe !== $universe_id && ! is_wp_error( $copied_document ) &&
		isset( $copied_document['physics_formulas'][ $id ], $copied_document['physics_formulas'][ $sourced_id ] ) &&
		$formula === $copied_document['physics_formulas'][ $id ] && $sourced === $copied_document['physics_formulas'][ $sourced_id ], 'Formula did not survive complete export and independent restore.' );
	$check( ! is_wp_error( ps_pen_paper_get_events( ps_pen_paper_get_universe( $copied_universe ) ) ), 'Restored universe history cannot be read.' );

	if ( ! defined( 'CPC_CORE_PLUGINS' ) ) { define( 'CPC_CORE_PLUGINS', 'core-profile,core-activity' ); }
	require_once dirname( __DIR__, 2 ) . '/ps-community/activity/cpc_profile_tabs.php';
	$check( true === ps_pen_paper_save_equipment_schema( $universe, array( 'slots' => 'hand | Hand | tool', 'rarities' => 'normal | Normal | #718096' ), '0' ), 'Physics equipment schema failed.' );
	$item = ps_pen_paper_save_item( $universe, 0, array( 'name' => 'Physics tool', 'description' => '', 'kind' => 'tool', 'rarity' => 'normal',
		'binding' => 'bound', 'properties' => '', 'bonuses' => array( $attribute => '2' ) ), '0' );
	$check( is_int( $item ), 'Physics item failed.' );
	$check( true === ps_pen_paper_save_gear( $universe, $character, 'grant_item', array( 'item_id' => (string) $item, 'item_revision' => '1' ), '0' ), 'Physics item grant failed.' );
	$gear = ps_pen_paper_gear_state( $character ); $instance = array_key_first( $gear['active']['items'] );
	$check( true === ps_pen_paper_save_gear( $universe, $character, 'equip_items', array( 'slots' => array( 'hand' => $instance ) ), '1' ), 'Physics item equip failed.' );
	$definition = array( 'id' => wp_generate_uuid4(), 'label' => 'Injury', 'description' => '', 'block_actions' => false,
		'block_join' => false, 'modifiers' => array( $attribute => -1 ), 'threshold' => null );
	$policy = ps_pen_paper_condition_policy_default(); $policy['revision'] = 1; $policy['definitions'][ $definition['id'] ] = $definition;
	$check( true === ps_pen_paper_save_condition_policy( $universe, $policy, '0' ) &&
		true === ps_pen_paper_change_character_condition( $universe, $character, $definition['id'], 'universe', 'set', '1' ), 'Physics condition fixture failed.' );
	$effective = ps_pen_paper_universe_physics_resolve_fields( $universe, $sourced['terms'], array( 'actor' => $character, 'target' => $character ) );
	$check( ! is_wp_error( $effective ) && 6 === $effective[ 'actor_field:' . $attribute ], 'Physics source ignored equipment or condition modifiers.' );
} finally {
	wp_set_current_user( $original_user );
	if ( is_string( $token ) && '' !== $token ) { delete_transient( ps_pen_paper_import_preview_key( $token ) ); }
	foreach ( array( $campaign_id, $copied_campaign, $universe_id, $copied_universe ) as $root ) {
		if ( ! is_int( $root ) || $root < 1 ) { continue; }
		$children = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_parent=%d AND post_type LIKE %s", $root, $wpdb->esc_like( 'pspp_' ) . '%' ) );
		foreach ( $children as $child ) { wp_delete_post( (int) $child, true ); }
		wp_delete_post( $root, true );
	}
	foreach ( $users as $id ) { is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id ); }
}
WP_CLI::success( 'Universe physics draft storage, authorization, conflicts and complete export/restore passed.' );
