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
ps_pen_paper_register_npc_type();
global $wpdb;
$original_user = get_current_user_id(); $original_memory_limit = ini_get( 'memory_limit' ); $users = array(); $universe_id = 0; $campaign_id = 0; $play_fixture_id = 0; $copied_campaign = 0; $copied_universe = 0; $large_copy_campaign = 0; $large_copy_universe = 0; $token = ''; $action_token = ''; $limit_token = ''; $program_token = '';
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'owner', 'other', 'campaign' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-physics-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( ! is_wp_error( $id ), 'Fixture user failed.' ); $users[ $role ] = $id;
	}
	wp_set_current_user( $users['owner'] );
	get_userdata( $users['owner'] )->add_cap( 'ps_pen_paper_create_campaigns' );
	$universe_id = wp_insert_post( array( 'post_type' => 'pspp_universe', 'post_status' => 'private', 'post_title' => 'Physics fixture', 'post_author' => $users['owner'] ), true );
	$check( is_int( $universe_id ) && $universe_id > 0, 'Fixture universe failed.' );
	add_post_meta( $universe_id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Physics fixture', 'description' => '' ) );
	$input = array( 'name' => 'Angriff', 'category' => 'Kampf', 'terms' => array(
		array( 'operator' => 'add', 'type' => 'dice', 'value' => 'W6' ),
		array( 'operator' => 'add', 'type' => 'variable', 'value' => 'Waffenwert' ),
		array( 'operator' => 'subtract', 'type' => 'constant', 'value' => '2' ),
	) );
	$formula = ps_pen_paper_universe_physics_prepare_formula( $input );
	$described_input = $input; $described_input['description'] = "Ein Angriff\nmit Wurf.";
	$described = ps_pen_paper_universe_physics_prepare_formula( $described_input );
	$check( ! is_wp_error( $described ) && "Ein Angriff\nmit Wurf." === $described['description'] &&
		ps_pen_paper_universe_physics_valid_formula( $described ), 'Physics description was not retained.' );
	$described_input['description'] = '   ';
	$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $described_input ) ), 'Blank physics description accepted.' );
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
	$rules = ps_pen_paper_save_rules( $universe_id, array( 'name' => 'Physics rules', 'description' => '', 'dice' => array( '6' ),
		'dice_mechanics' => array( 'sum', 'pool', 'highest', 'lowest' ), 'fields' => array(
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
	$program = array( 'version' => 2, 'name' => 'Figurenvorschau', 'description' => 'Liest und verändert einen Zahlenwert.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:' . $attribute ) ),
		array( 'type' => 'effect', 'target' => 'target:' . $resource, 'operator' => 'add' ),
	) );
	$participants = array( 'actor' => $character, 'target' => $target_character );
	$epoch = ps_pen_paper_scope_epoch( $universe_id );
	$before_actor = ps_pen_paper_raw_character_state( $character ); $before_target = ps_pen_paper_raw_character_state( $target_character );
	$preview = ps_pen_paper_physics_program_character_preview( $universe_id, '3', '', $program, $participants, $epoch, INF );
	$check( ! is_wp_error( $preview ) && 8 === $preview['state'][ 'target:' . $resource ] &&
		$before_actor === ps_pen_paper_raw_character_state( $character ) && $before_target === ps_pen_paper_raw_character_state( $target_character ),
		'V2 preview did not use real character values or changed a character.' );
	$overflow = $program; $overflow['steps'][0]['operand'] = array( 'type' => 'literal', 'value' => 18 );
	$error = ps_pen_paper_physics_program_character_preview( $universe_id, '3', '', $overflow, $participants, $epoch, INF );
	$check( is_wp_error( $error ) && 'root/2' === $error->get_error_data()['path'], 'V2 preview accepted an out-of-bounds resource effect.' );
	$check( is_wp_error( ps_pen_paper_physics_program_character_preview( $universe_id, '2', '', $program, $participants, $epoch, INF ) ),
		'V2 character preview accepted a stale revision.' );
	$check( is_wp_error( ps_pen_paper_physics_program_character_preview( $universe_id, '3', '', $program,
		array( 'actor' => $character, 'target' => $character ), $epoch, INF ) ), 'V2 preview accepted overlapping character roles.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_physics_program_character_preview( $universe_id, '3', '', $program, $participants, $epoch, INF ) ),
		'Unauthorized V2 character preview was accepted.' );
	wp_set_current_user( $users['owner'] );
	$sourced = ps_pen_paper_universe_physics_prepare_formula( array( 'name' => 'Figurenwerte', 'terms' => array(
		array( 'operator' => 'add', 'type' => 'actor_field', 'value' => '', 'reference' => $attribute ),
		array( 'operator' => 'subtract', 'type' => 'target_field', 'value' => '', 'reference' => $resource ),
		array( 'operator' => 'add', 'type' => 'variable', 'value' => 'actor_field:' . $attribute, 'reference' => '' ),
	), 'condition' => array( 'operator' => 'gte', 'value' => '2' ), 'effects' => array(
		array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add' ),
		array( 'role' => 'target', 'field' => $resource, 'operator' => 'subtract' ),
		array( 'role' => 'target', 'field' => $resource, 'operator' => 'add' ),
	) ) );
	$sourced['active'] = true;
	$check( ! is_wp_error( $sourced ) && true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $sourced, '3' ), 'Sourced formula could not be saved.' );
	$source_document = ps_pen_paper_universe_document( $universe_id ); end( $source_document['physics_formulas'] ); $sourced_id = key( $source_document['physics_formulas'] );
	$impossible = $sourced; $impossible['effects'][0]['bounds'] = array( 'min' => 21, 'max' => null );
	$conflict = ps_pen_paper_save_universe_physics_formula( $universe_id, '', $impossible, (string) $source_document['revision'] );
	$check( is_wp_error( $conflict ) && 'physics_bounds_conflict' === $conflict->get_error_code() &&
		false !== strpos( $conflict->get_error_message(), '20' ) && $source_document === ps_pen_paper_universe_document( $universe_id ),
		'An impossible lower bound was not rejected with a correction.' );
	$impossible['effects'][0]['bounds'] = array( 'min' => null, 'max' => -1 );
	$conflict = ps_pen_paper_save_universe_physics_formula( $universe_id, '', $impossible, (string) $source_document['revision'] );
	$check( is_wp_error( $conflict ) && 'physics_bounds_conflict' === $conflict->get_error_code() &&
		false !== strpos( $conflict->get_error_message(), '0' ) && $source_document === ps_pen_paper_universe_document( $universe_id ),
		'An impossible upper bound was not rejected with a correction.' );
	$global_conflict = $impossible; $global_conflict['active'] = false; $global_conflict['global'] = true;
	$conflict = ps_pen_paper_save_universe_physics_formula( $universe_id, '', $global_conflict, (string) $source_document['revision'] );
	$check( is_wp_error( $conflict ) && 'physics_bounds_conflict' === $conflict->get_error_code() &&
		$source_document === ps_pen_paper_universe_document( $universe_id ), 'An impossible global draft was accepted.' );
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
	$executable = $sourced; $executable['name'] = 'Würfelwirkung';
	$executable['terms'] = array( array( 'operator' => 'add', 'type' => 'dice', 'value' => 'W6' ),
		array( 'operator' => 'divide', 'type' => 'constant', 'value' => 1, 'rounding' => 'down' ) );
	$executable['condition'] = array( 'operator' => 'always', 'value' => 0 );
	$executable['roll_visibility'] = 'private';
	$executable['effects'] = array(
		array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add' ),
		array( 'role' => 'target', 'field' => $attribute, 'operator' => 'add', 'source' => 'constant', 'amount' => 2 ),
		array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'subtract' ),
	);
	$executable['output'] = array( 'visibility' => 'group', 'text' => '{regel}: {schritt_1} + {schritt_2} = {ergebnis}; {wirkung_1_vorher} → {wirkung_1_nachher}' );
	$check( true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $executable, '4' ), 'Executable formula could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $executable_id = key( $document['physics_formulas'] );
	$action_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '5', $executable_id,
		array(), array( 'actor' => $character, 'target' => $target_character ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $action_preview ) && $action_preview['result']['total'] >= 1 && $action_preview['result']['total'] <= 6, 'Executable dice preview failed.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $action_preview, 300 ), 'Executable preview was not saved.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ), 'Unauthorized execution accepted.' );
	wp_set_current_user( $users['owner'] );
	$fail_second_write = static function ( $result, $object_id, $key ) use ( $target_character ) {
		return $target_character === $object_id && '_pspp_character' === $key ? false : $result;
	};
	add_filter( 'update_post_metadata', $fail_second_write, 10, 3 );
	try { $failed = ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ); }
	finally { remove_filter( 'update_post_metadata', $fail_second_write, 10 ); }
	$check( is_wp_error( $failed ) && $before_character === ps_pen_paper_raw_character_state( $character ) &&
		$before_target === ps_pen_paper_raw_character_state( $target_character ), 'Failed execution did not roll back all characters.' );
	$check( true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ), 'Physics execution failed.' );
	$after_character = ps_pen_paper_raw_character_state( $character );
	$after_target = ps_pen_paper_raw_character_state( $target_character );
	$check( 5 === $after_character['active']['values'][ $attribute ] && 7 === $after_target['active']['values'][ $attribute ] &&
		3 === $after_target['active']['values'][ $resource ]['current'] &&
		$after_character['revision'] === $before_character['revision'] + 1 && $after_target['revision'] === $before_target['revision'] + 1,
		'Physics execution did not apply all effects exactly once.' );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$after_character === ps_pen_paper_raw_character_state( $character ) && $after_target === ps_pen_paper_raw_character_state( $target_character ),
		'Repeated confirmation applied effects twice.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ), 'Formula document rejected on import validation.' );
	$document['physics_formulas'][ $id ]['terms'][0]['value'] = 'W6;system()';
	$check( ! ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ), 'Invalid imported formula accepted.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$document['physics_formulas'][ $sourced_id ]['effects'][0]['operator'] = 'execute';
	$check( ! ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ), 'Invalid imported effect accepted.' );
	$events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $universe_id ) );
	$check( ! is_wp_error( $events ), 'Formula save broke the event journal.' );
	$executions = array_values( array_filter( $events['events'], static function ( $event ) { return 'physics_executed' === $event['kind']; } ) );
	$check( 1 === count( $executions ) && $executions[0]['physics']['result'] === $action_preview['result'], 'Execution did not retain the confirmed roll.' );
	$roll_events = array_values( array_filter( $events['events'], static function ( $event ) { return 'physics_roll' === $event['kind']; } ) );
	$check( 1 === count( $roll_events ) && 'private' === $roll_events[0]['visibility'] &&
		$users['other'] === $roll_events[0]['recipient_id'] && array( $action_preview['result']['steps'][0]['roll'] ) === $roll_events[0]['physics_rolls'],
		'Private execution did not publish the confirmed dice to the target owner.' );
	$output_events = array_values( array_filter( $events['events'], static function ( $event ) { return 'physics_output' === $event['kind']; } ) );
	$check( 1 === count( $output_events ) && 'Würfelwirkung: verborgen + 1 = verborgen; verborgen → verborgen' === $output_events[0]['physics_output']['text'] &&
		'group' === $output_events[0]['visibility'], 'Group output did not redact private dice and character values.' );
	$forged = $executions[0]; $forged['physics']['result']['steps'][0]['roll']['total']++;
	$check( ! ps_pen_paper_valid_physics_execution_event( $forged ), 'Tampered dice history was accepted.' );
	$division_event = $executions[0];
	$check( ps_pen_paper_valid_physics_execution_event( $division_event ), 'Division execution receipt was rejected.' );
	$division_event['physics']['result']['steps'][1]['total']++;
	$check( ! ps_pen_paper_valid_physics_execution_event( $division_event ), 'Tampered division receipt was accepted.' );

	$stale_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '5', $executable_id,
		array(), array( 'actor' => $character, 'target' => $target_character ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $stale_preview ), 'Stale-preview fixture failed.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $stale_preview, 300 ), 'Stale preview was not saved.' );
	$check( $character === ps_pen_paper_save_character( $universe_id, $character, $users['owner'], array( 'name' => 'Physics hero', 'values' => array(
		$attribute => '5', $resource => array( 'current' => '7', 'maximum' => '20' ),
	) ), (string) $after_character['revision'], '1' ), 'Could not change preview participant revision.' );
	$after_character = ps_pen_paper_raw_character_state( $character );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$after_target === ps_pen_paper_raw_character_state( $target_character ), 'Stale participant preview executed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';

	$campaign_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_title' => 'Physics export', 'post_author' => $users['owner'] ), true );
	$check( is_int( $campaign_id ) && $campaign_id > 0, 'Fixture campaign failed.' );
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['owner'] );
	$linked = ps_pen_paper_save_universe_link( $campaign_id, $universe_id, '0', '5', 'confirmed' );
	$check( ! is_wp_error( $linked ), 'Universe link failed.' );
	$check( ! is_wp_error( ps_pen_paper_adopt_universe_rules( $campaign_id, '1', 'confirmed' ) ), 'Campaign rules could not be adopted.' );
	$shared_id = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $campaign_id, 'post_author' => $users['other'] ), true );
	$check( is_int( $shared_id ) && $shared_id > 0 && add_post_meta( $shared_id, '_pspp_character', array(
		'revision' => 1, 'active' => $after_target['active'], 'pending' => null,
		'context' => array( 'universe_id' => $universe_id, 'source_id' => $target_character, 'source_revision' => $after_target['revision'],
			'mode' => 'shared', 'overrides' => array(), 'note' => '' ),
	) ), 'Shared-character fixture failed.' );
	$copy_id = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $campaign_id, 'post_author' => $users['other'] ), true );
	$copy_raw = ps_pen_paper_raw_character_state( $shared_id ); $copy_raw['context']['mode'] = 'copy';
	$check( is_int( $copy_id ) && add_post_meta( $copy_id, '_pspp_character', $copy_raw ), 'Independent copy fixture failed.' );
	$shared_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '5', $executable_id,
		array(), array( 'actor' => $character, 'target' => $target_character ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $shared_preview ) && 1 === count( $shared_preview['shared_aliases'] ) &&
		isset( $shared_preview['shared_aliases'][ $shared_id ] ), 'Shared-character preview included an independent copy or omitted the shared character.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $shared_preview, 300 ), 'Shared preview was not saved.' );
	$shared_raw = ps_pen_paper_raw_character_state( $shared_id );
	$new_shared_id = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $campaign_id, 'post_author' => $users['other'] ), true );
	$check( is_int( $new_shared_id ) && add_post_meta( $new_shared_id, '_pspp_character', $shared_raw ), 'Second shared-character fixture failed.' );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$after_target === ps_pen_paper_raw_character_state( $target_character ), 'New shared connection did not invalidate the preview.' );
	$check( wp_delete_post( $new_shared_id, true ), 'Second shared-character fixture cleanup failed.' );
	$changed_raw = $shared_raw; $changed_raw['revision']++; $changed_raw['context']['note'] = 'Changed after preview';
	$check( update_post_meta( $shared_id, '_pspp_character', $changed_raw, $shared_raw ), 'Could not change shared fixture.' );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$after_character === ps_pen_paper_raw_character_state( $character ) && $after_target === ps_pen_paper_raw_character_state( $target_character ),
		'Stale shared-character preview was executed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$shared_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '5', $executable_id,
		array(), array( 'actor' => $character, 'target' => $target_character ), ps_pen_paper_scope_epoch( $universe_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $shared_preview ) && set_transient( 'pspp_physics_preview_' . $action_token, $shared_preview, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ), 'Shared-character execution failed.' );
	$shared_state = ps_pen_paper_resolve_character_state( ps_pen_paper_get_campaign( $campaign_id ), get_post( $shared_id ), false );
	$check( ! is_wp_error( $shared_state ) && 9 === $shared_state['active']['values'][ $attribute ] &&
		$changed_raw === ps_pen_paper_raw_character_state( $shared_id ), 'Shared campaign did not reflect the changed basis.' );
	$copy_state = ps_pen_paper_resolve_character_state( ps_pen_paper_get_campaign( $campaign_id ), get_post( $copy_id ), false );
	$check( ! is_wp_error( $copy_state ) && 7 === $copy_state['active']['values'][ $attribute ], 'Independent campaign copy changed with the basis.' );
	$after_character = ps_pen_paper_raw_character_state( $character );
	$after_target = ps_pen_paper_raw_character_state( $target_character );
	$changed_raw['context']['resources'] = array( $resource => array( 'mode' => 'shared', 'maximum' => 4 ) );
	$check( update_post_meta( $shared_id, '_pspp_character', $changed_raw ), 'Could not set shared resource limit.' );
	$resource_formula = ps_pen_paper_universe_physics_prepare_formula( array(
		'name' => 'Gemeinsame Ressource', 'terms' => array( array( 'operator' => 'add', 'type' => 'constant', 'value' => '1' ) ),
		'condition' => array( 'operator' => 'always', 'value' => '0' ),
		'effects' => array( array( 'role' => 'target', 'field' => $resource, 'operator' => 'add', 'source' => 'constant', 'amount' => '2' ) ),
		'status' => 'active',
	) );
	$check( ! is_wp_error( $resource_formula ) && true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $resource_formula, '5' ),
		'Shared resource formula could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $resource_formula_id = key( $document['physics_formulas'] );
	$resource_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $resource_formula_id,
		array(), array( 'target' => $target_character ), ps_pen_paper_scope_epoch( $universe_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $resource_preview ) && set_transient( 'pspp_physics_preview_' . $action_token, $resource_preview, 300 ) &&
		is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$after_target === ps_pen_paper_raw_character_state( $target_character ) && $changed_raw === ps_pen_paper_raw_character_state( $shared_id ),
		'Shared campaign resource limit did not roll back execution.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$direct_shared = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $executable_id, array(),
		array( 'actor' => $shared_id, 'target' => $shared_id ), ps_pen_paper_scope_epoch( $universe_id ),
		$campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $direct_shared ) && set_transient( 'pspp_physics_preview_' . $action_token, $direct_shared, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ), 'Direct shared campaign execution failed.' );
	$shared_after = ps_pen_paper_raw_character_state( $shared_id );
	$check( 11 === $shared_after['context']['overrides'][ $attribute ] &&
		$after_target === ps_pen_paper_raw_character_state( $target_character ), 'Shared attribute effect changed the basis instead of the campaign override.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$shared_after['context']['resources'][ $resource ] = array( 'mode' => 'local', 'current' => 2, 'maximum' => 4 );
	$shared_after['revision']++;
	$check( update_post_meta( $shared_id, '_pspp_character', $shared_after ), 'Shared local resource fixture failed.' );
	$direct_shared = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $resource_formula_id, array(),
		array( 'target' => $shared_id ), ps_pen_paper_scope_epoch( $universe_id ), $campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $direct_shared ) && set_transient( 'pspp_physics_preview_' . $action_token, $direct_shared, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ), 'Shared local resource execution failed.' );
	$shared_after = ps_pen_paper_raw_character_state( $shared_id );
	$check( 4 === $shared_after['context']['resources'][ $resource ]['current'] &&
		$after_target === ps_pen_paper_raw_character_state( $target_character ), 'Shared local resource changed the basis.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$shared_after['context']['resources'][ $resource ] = array( 'mode' => 'shared', 'maximum' => 6 );
	$shared_after['revision']++;
	$check( update_post_meta( $shared_id, '_pspp_character', $shared_after ), 'Shared resource fixture failed.' );
	$direct_shared = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $resource_formula_id, array(),
		array( 'target' => $shared_id ), ps_pen_paper_scope_epoch( $universe_id ), $campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $direct_shared ) && set_transient( 'pspp_physics_preview_' . $action_token, $direct_shared, 300 ), 'Shared resource preview failed.' );
	$changed_base = $after_target; $changed_base['revision']++;
	$check( update_post_meta( $target_character, '_pspp_character', $changed_base, $after_target ) &&
		is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$shared_after === ps_pen_paper_raw_character_state( $shared_id ), 'Changed shared basis did not invalidate campaign preview.' );
	$check( update_post_meta( $target_character, '_pspp_character', $after_target, $changed_base ), 'Shared basis fixture restore failed.' );
	$other_alias = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $campaign_id, 'post_author' => $users['other'] ), true );
	$other_raw = $shared_after; $other_raw['context']['resources'][ $resource ]['maximum'] = 4;
	$check( is_int( $other_alias ) && add_post_meta( $other_alias, '_pspp_character', $other_raw ), 'Second shared alias fixture failed.' );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ),
		'New shared alias did not invalidate campaign preview.' );
	$check( is_wp_error( ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $executable_id, array(),
		array( 'actor' => $shared_id, 'target' => $other_alias ), ps_pen_paper_scope_epoch( $universe_id ),
		$campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) ) ), 'Two aliases of the same basis were accepted.' );
	$limit_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $resource_formula_id, array(),
		array( 'target' => $shared_id ), ps_pen_paper_scope_epoch( $universe_id ), $campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$limit_token = wp_generate_uuid4();
	$check( ! is_wp_error( $limit_preview ) && set_transient( 'pspp_physics_preview_' . $limit_token, $limit_preview, 300 ) &&
		is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $limit_token ) ) &&
		$after_target === ps_pen_paper_raw_character_state( $target_character ) &&
		$shared_after === ps_pen_paper_raw_character_state( $shared_id ), 'Another shared alias limit did not roll back the campaign effect.' );
	delete_transient( 'pspp_physics_preview_' . $limit_token ); $limit_token = '';
	$check( wp_delete_post( $other_alias, true ), 'Second shared alias fixture cleanup failed.' );
	$fail_shared_write = static function ( $result, $object_id, $key ) use ( $shared_id ) {
		return $shared_id === $object_id && '_pspp_character' === $key ? false : $result;
	};
	add_filter( 'update_post_metadata', $fail_shared_write, 10, 3 );
	try { $failed = ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ); }
	finally { remove_filter( 'update_post_metadata', $fail_shared_write, 10 ); }
	$check( is_wp_error( $failed ) && $after_target === ps_pen_paper_raw_character_state( $target_character ) &&
		$shared_after === ps_pen_paper_raw_character_state( $shared_id ), 'Shared resource write failure did not roll back the basis.' );
	$check( true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ), 'Shared resource execution failed.' );
	$after_target = ps_pen_paper_raw_character_state( $target_character );
	$shared_state = ps_pen_paper_resolve_character_state( ps_pen_paper_get_campaign( $campaign_id ), get_post( $shared_id ), false );
	$check( 5 === $after_target['active']['values'][ $resource ]['current'] && ! is_wp_error( $shared_state ) &&
		5 === $shared_state['active']['values'][ $resource ]['current'] &&
		is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ), 'Shared resource was not propagated exactly once.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$copy_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $executable_id, array(),
		array( 'actor' => $copy_id, 'target' => $copy_id ), ps_pen_paper_scope_epoch( $universe_id ),
		$campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $copy_preview ) && set_transient( 'pspp_physics_preview_' . $action_token, $copy_preview, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ), 'Independent copy execution failed.' );
	$copy_state = ps_pen_paper_resolve_character_state( ps_pen_paper_get_campaign( $campaign_id ), get_post( $copy_id ), false );
	$check( ! is_wp_error( $copy_state ) && 9 === $copy_state['active']['values'][ $attribute ] &&
		$after_target === ps_pen_paper_raw_character_state( $target_character ), 'Independent copy execution changed its source or lost its result.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$copy_raw = ps_pen_paper_raw_character_state( $copy_id );
	$copy_raw['revision']++; $copy_raw['context']['resources'] = array( $resource => array( 'mode' => 'local', 'current' => 2, 'maximum' => 4 ) );
	$check( update_post_meta( $copy_id, '_pspp_character', $copy_raw ), 'Could not set copy resource override.' );
	$copy_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $resource_formula_id, array(),
		array( 'target' => $copy_id ), ps_pen_paper_scope_epoch( $universe_id ), $campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $copy_preview ) && set_transient( 'pspp_physics_preview_' . $action_token, $copy_preview, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ), 'Copy resource effect failed.' );
	$copy_after = ps_pen_paper_raw_character_state( $copy_id );
	$check( 4 === $copy_after['context']['resources'][ $resource ]['current'] &&
		$copy_raw['active'] === $copy_after['active'] && $after_target === ps_pen_paper_raw_character_state( $target_character ),
		'Copy resource effect changed the base instead of the local resource.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$check( (bool) add_post_meta( $campaign_id, '_pspp_player', (string) $users['campaign'] ), 'Campaign character membership failed.' );
	$campaign_character = ps_pen_paper_save_character( $campaign_id, 0, $users['campaign'], array( 'name' => 'Campaign hero', 'values' => array(
		$attribute => '5', $resource => array( 'current' => '7', 'maximum' => '20' ),
	) ), '0', '1' );
	$check( is_int( $campaign_character ), 'Campaign character fixture failed' . ( is_wp_error( $campaign_character ) ? ': ' . $campaign_character->get_error_message() : '.' ) );
	$campaign_before = ps_pen_paper_raw_character_state( $campaign_character );
	$copy_before = ps_pen_paper_raw_character_state( $copy_id );
	$multi_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $executable_id, array(),
		array( 'actor' => $copy_id, 'target' => $campaign_character ), ps_pen_paper_scope_epoch( $universe_id ),
		$campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $multi_preview ) && set_transient( 'pspp_physics_preview_' . $action_token, $multi_preview, 300 ), 'Multi-character campaign preview failed.' );
	$fail_campaign_write = static function ( $result, $object_id, $key ) use ( $campaign_character ) {
		return $campaign_character === $object_id && '_pspp_character' === $key ? false : $result;
	};
	add_filter( 'update_post_metadata', $fail_campaign_write, 10, 3 );
	try { $failed = ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ); }
	finally { remove_filter( 'update_post_metadata', $fail_campaign_write, 10 ); }
	$check( is_wp_error( $failed ) && $campaign_before === ps_pen_paper_raw_character_state( $campaign_character ) &&
		$copy_before === ps_pen_paper_raw_character_state( $copy_id ), 'Campaign write failure did not roll back both participants.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$check( add_post_meta( $campaign_id, '_pspp_gm', (string) $users['other'] ), 'Campaign-only GM fixture failed.' );
	wp_set_current_user( $users['other'] );
	$check( ps_pen_paper_can_manage_campaign( ps_pen_paper_get_campaign( $campaign_id ) ) &&
		is_wp_error( ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $executable_id, array(),
			array( 'actor' => $campaign_character, 'target' => $campaign_character ), ps_pen_paper_scope_epoch( $universe_id ),
			$campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) ) ), 'Campaign-only GM could preview universe physics.' );
	wp_set_current_user( $users['owner'] );
	$check( delete_post_meta( $campaign_id, '_pspp_gm', (string) $users['other'] ), 'Campaign-only GM fixture cleanup failed.' );
	$campaign_rules = get_post_meta( $campaign_id, '_pspp_rules', true );
	$changed_rules = $campaign_rules; $changed_rules['fields'][0]['max']--;
	$check( update_post_meta( $campaign_id, '_pspp_rules', $changed_rules, $campaign_rules ) &&
		is_wp_error( ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $executable_id, array(),
			array( 'actor' => $campaign_character, 'target' => $campaign_character ), ps_pen_paper_scope_epoch( $universe_id ),
			$campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) ) ), 'Incompatible campaign schema was accepted.' );
	$check( update_post_meta( $campaign_id, '_pspp_rules', $campaign_rules, $changed_rules ), 'Campaign rules fixture restore failed.' );
	$campaign_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $executable_id, array(),
		array( 'actor' => $campaign_character, 'target' => $campaign_character ), ps_pen_paper_scope_epoch( $universe_id ),
		$campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $campaign_preview ) && set_transient( 'pspp_physics_preview_' . $action_token, $campaign_preview, 300 ), 'Campaign preview failed.' );
	$check( $campaign_id === wp_update_post( array( 'ID' => $campaign_id, 'post_author' => $users['other'] ), true ) &&
		delete_post_meta( $campaign_id, '_pspp_gm', (string) $users['owner'] ), 'Universe-only owner fixture failed.' );
	$check( ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) &&
		! ps_pen_paper_can_manage_campaign( ps_pen_paper_get_campaign( $campaign_id ) ) &&
		is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$campaign_before === ps_pen_paper_raw_character_state( $campaign_character ), 'Execution accepted revoked campaign authority.' );
	$check( $campaign_id === wp_update_post( array( 'ID' => $campaign_id, 'post_author' => $users['owner'] ), true ) &&
		add_post_meta( $campaign_id, '_pspp_gm', (string) $users['owner'] ), 'Campaign owner fixture restore failed.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ), 'Unauthorized campaign execution accepted.' );
	wp_set_current_user( $users['owner'] );
	$check( true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) &&
		7 === ps_pen_paper_raw_character_state( $campaign_character )['active']['values'][ $attribute ] &&
		is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ), 'Campaign execution or replay protection failed.' );
	$campaign_result = $campaign_preview['result'];
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$campaign_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '6', $sourced_id, array( 2 => '2' ),
		array( 'actor' => $campaign_character, 'target' => $campaign_character ), ps_pen_paper_scope_epoch( $universe_id ),
		$campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$check( ! is_wp_error( $campaign_preview ) && 2 === $campaign_preview['result']['total'], 'Campaign character and resource sources did not resolve.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $campaign_preview, 300 ), 'Campaign stale preview was not saved.' );
	$campaign_state = ps_pen_paper_raw_character_state( $campaign_character );
	$check( $campaign_character === ps_pen_paper_save_character( $campaign_id, $campaign_character, $users['campaign'], array( 'name' => 'Campaign hero', 'values' => array(
		$attribute => '6', $resource => array( 'current' => '7', 'maximum' => '20' ),
	) ), (string) $campaign_state['revision'], '1' ), 'Could not change campaign character.' );
	$changed_campaign_state = ps_pen_paper_raw_character_state( $campaign_character );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$changed_campaign_state === ps_pen_paper_raw_character_state( $campaign_character ), 'Stale campaign preview was executed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$campaign_events = ps_pen_paper_get_events( ps_pen_paper_get_campaign( $campaign_id ) );
	$campaign_physics = is_wp_error( $campaign_events ) ? array() : array_values( array_filter( $campaign_events['events'], static function ( $event ) { return 'physics_executed' === $event['kind']; } ) );
	$check( 6 === count( $campaign_physics ) && in_array( $campaign_result, array_column( array_column( $campaign_physics, 'physics' ), 'result' ), true ), 'Campaign execution journal is unavailable.' );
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
		isset( $copied_document['physics_formulas'][ $id ], $copied_document['physics_formulas'][ $sourced_id ], $copied_document['physics_formulas'][ $executable_id ] ) &&
		$formula === $copied_document['physics_formulas'][ $id ] && $sourced === $copied_document['physics_formulas'][ $sourced_id ] &&
		$executable === $copied_document['physics_formulas'][ $executable_id ], 'Formula did not survive complete export and independent restore.' );
	$copied_events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $copied_universe ) );
	$check( ! is_wp_error( $copied_events ), 'Restored universe history cannot be read.' );
	$physics_events = array_values( array_filter( $copied_events['events'], static function ( $event ) { return 'physics_executed' === $event['kind']; } ) );
	$check( 2 === count( $physics_events ) && in_array( $action_preview['result'], array_column( array_column( $physics_events, 'physics' ), 'result' ), true ),
		'The confirmed dice roll did not survive execution and restore unchanged.' );
	$copied_campaign_events = ps_pen_paper_get_events( ps_pen_paper_get_campaign( $copied_campaign ) );
	$copied_campaign_physics = is_wp_error( $copied_campaign_events ) ? array() : array_values( array_filter( $copied_campaign_events['events'], static function ( $event ) { return 'physics_executed' === $event['kind']; } ) );
	$check( 6 === count( $copied_campaign_physics ) && in_array( $campaign_result, array_column( array_column( $copied_campaign_physics, 'physics' ), 'result' ), true ),
		'Campaign physics execution did not survive complete restore.' );

	if ( ! defined( 'CPC_CORE_PLUGINS' ) ) { define( 'CPC_CORE_PLUGINS', 'core-profile,core-activity' ); }
	require_once dirname( __DIR__, 2 ) . '/ps-community/activity/cpc_profile_tabs.php';
	$initial_index = ps_pen_paper_physics_source_index( $universe_id );
	$check( ! is_wp_error( $initial_index ) && array( 'kopf', 'beine', 'fuesse', 'brust', 'arme', 'haende' ) === array_keys( $initial_index['player_slots'] ),
		'The default player slots were omitted from the source index: ' . ( is_wp_error( $initial_index ) ? $initial_index->get_error_message() : wp_json_encode( $initial_index['player_slots'] ) ) );
	$check( true === ps_pen_paper_save_equipment_schema( $universe, array( 'slots' => 'hand | Hand | tool', 'rarities' => 'normal | Normal | #718096' ), '0' ), 'Physics equipment schema failed.' );
	$item = ps_pen_paper_save_item( $universe, 0, array( 'name' => 'Physics tool', 'description' => '', 'kind' => 'tool', 'rarity' => 'normal',
		'binding' => 'bound', 'tags' => 'avatar', 'properties' => 'Waffenwert | 4', 'bonuses' => array( $attribute => '2' ) ), '0' );
	$check( is_int( $item ), 'Physics item failed.' );
	$check( true === ps_pen_paper_save_gear( $universe, $character, 'grant_item', array( 'item_id' => (string) $item, 'item_revision' => '1' ), '0' ), 'Physics item grant failed.' );
	$gear = ps_pen_paper_gear_state( $character ); $instance = array_key_first( $gear['active']['items'] );
	$check( true === ps_pen_paper_save_gear( $universe, $character, 'equip_items', array( 'slots' => array( 'hand' => $instance ) ), '1' ), 'Physics item equip failed.' );
	$definition = array( 'id' => wp_generate_uuid4(), 'label' => 'Injury', 'description' => '', 'block_actions' => false,
		'block_join' => false, 'modifiers' => array( $attribute => -1 ), 'threshold' => null );
	$policy = ps_pen_paper_condition_policy_default(); $policy['revision'] = 1; $policy['definitions'][ $definition['id'] ] = $definition;
	$check( true === ps_pen_paper_save_condition_policy( $universe, $policy, '0' ) &&
		true === ps_pen_paper_change_character_condition( $universe, $character, $definition['id'], 'universe', 'set', (string) $after_character['revision'] ), 'Physics condition fixture failed.' );
	$effective = ps_pen_paper_universe_physics_resolve_fields( $universe, $sourced['terms'], array( 'actor' => $character, 'target' => $character ) );
	$check( ! is_wp_error( $effective ) && 6 === $effective[ 'actor_field:' . $attribute ], 'Physics source ignored equipment or condition modifiers.' );
	$item_formula = ps_pen_paper_universe_physics_prepare_formula( array(
		'name' => 'Ausrüstungsprobe',
		'terms' => array( array( 'operator' => 'add', 'type' => 'actor_item', 'value' => 'Waffenwert', 'slot' => 'hand' ) ),
		'condition' => array( 'operator' => 'always', 'value' => '0' ),
		'effects' => array( array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add', 'source' => 'constant', 'amount' => '1' ) ),
		'status' => 'active',
	) );
	$check( ! is_wp_error( $item_formula ) && true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $item_formula, '6' ),
		'Item-sourced formula could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $item_formula_id = key( $document['physics_formulas'] );
	$item_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '7', $item_formula_id, array(),
		array( 'actor' => $character, 'target' => 0 ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $item_preview ) && 4 === $item_preview['result']['total'], 'Equipped item property was not resolved.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $item_preview, 300 ), 'Item preview was not saved.' );
	$check( true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) &&
		6 === ps_pen_paper_raw_character_state( $character )['active']['values'][ $attribute ], 'Item-sourced execution failed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$item_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '7', $item_formula_id, array(),
		array( 'actor' => $character, 'target' => 0 ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $item_preview ), 'Second item preview failed.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $item_preview, 300 ), 'Second item preview was not saved.' );
	$check( true === ps_pen_paper_save_gear( $universe, $character, 'equip_items', array( 'slots' => array() ), '2' ), 'Could not change equipment for stale-preview test.' );
	$check( is_wp_error( ps_pen_paper_universe_physics_resolve_fields( $universe, $item_formula['terms'], array( 'actor' => $character ) ) ),
		'Missing equipped item was accepted.' );
	$check( true === ps_pen_paper_save_gear( $universe, $character, 'equip_items', array( 'slots' => array( 'hand' => $instance ) ), '3' ),
		'Could not restore equipment for stale-preview test.' );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$item_preview['states'][ $character ] === ps_pen_paper_raw_character_state( $character ), 'Stale item source was executed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$play_fixture_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_title' => 'Player physics fixture', 'post_author' => $users['owner'] ), true );
	$play_character = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $play_fixture_id, 'post_author' => $users['campaign'] ), true );
	$play_raw = ps_pen_paper_raw_character_state( $campaign_character );
	$play_gear = ps_pen_paper_gear_state( $character );
	$check( is_int( $play_fixture_id ) && is_int( $play_character ) && ! is_wp_error( $play_gear ) &&
		add_post_meta( $play_fixture_id, '_pspp_rules', ps_pen_paper_get_rules( $campaign_id ) ) &&
		add_post_meta( $play_fixture_id, '_pspp_equipment_schema', ps_pen_paper_equipment_schema( $universe ) ) &&
		add_post_meta( $play_character, '_pspp_character', $play_raw ) &&
		add_post_meta( $play_character, '_pspp_gear', $play_gear ) &&
		add_post_meta( $play_fixture_id, '_pspp_play_round', array( 'revision' => 1, 'source_id' => $campaign_id,
			'mode' => 'guided', 'status' => 'active', 'host_id' => $users['owner'], 'adventure_id' => 0, 'run_id' => 0,
			'participants' => array( array( 'user_id' => $users['campaign'], 'source_id' => $campaign_character, 'character_id' => $play_character, 'active' => true ) ) ) ),
		'Player physics fixture failed.' );
	$player_program = array( 'version' => 2, 'name' => 'Spielerprüfung', 'description' => 'Liest die eigene Figur.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:' . $attribute ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:resource:' . $resource . ':maximum' ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:avatar:present' ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:inventory:tag:avatar' ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:inventory:entry:' . $play_gear['active']['items'][ $instance ]['item']['entry_tag'] ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:slot:hand:occupied' ) ),
	) );
	$player_call = static function ( $input ) use ( $play_fixture_id ) {
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $play_fixture_id . '/player-physics-preview' );
		$request->set_header( 'Content-Type', 'application/json' ); $request->set_body( wp_json_encode( $input ) );
		return rest_do_request( $request );
	};
	$player_input = array( 'epoch' => ps_pen_paper_scope_epoch( $play_fixture_id ), 'program' => $player_program );
	$check( false !== ini_set( 'memory_limit', '512M' ), 'Could not configure player preview memory limit.' );
	wp_set_current_user( $users['campaign'] );
	$player_response = $player_call( $player_input );
	$check( 200 === $player_response->get_status() && true === $player_response->get_data()['value'] &&
		true === $player_response->get_data()['facts']['actor:inventory:tag:avatar'] &&
		true === $player_response->get_data()['facts']['actor:inventory:entry:' . $play_gear['active']['items'][ $instance ]['item']['entry_tag']] &&
		false === $player_response->get_data()['facts']['actor:avatar:present'] &&
		20 === $player_response->get_data()['facts']['actor:resource:' . $resource . ':maximum'] &&
		$play_raw['active']['values'][ $attribute ] + 2 === $player_response->get_data()['before'][ 'actor:' . $attribute ] &&
		$play_raw === ps_pen_paper_raw_character_state( $play_character ) && $play_gear === ps_pen_paper_gear_state( $play_character ),
		'Player preview did not use own equipment and effective values without writing: ' . wp_json_encode( array( $player_response->get_status(), $player_response->get_data() ) ) );
	$forged_player = $player_input; $forged_player['character_id'] = $character;
	$check( 400 === $player_call( $forged_player )->get_status(), 'Player preview accepted a client-selected character.' );
	$forged_player = $player_input; $forged_player['epoch'] = wp_generate_uuid4();
	$check( 409 === $player_call( $forged_player )->get_status(), 'Player preview accepted a stale epoch.' );
	$missing_player = $player_input; $missing_player['program']['steps'] = array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:inventory:tag:not-owned' ) ) );
	$check( false === $player_call( $missing_player )->get_data()['value'], 'Absent inventory tag did not evaluate to false.' );
	$missing_player['program']['steps'][0]['operand']['value'] = 'target:' . $attribute;
	$check( 400 === $player_call( $missing_player )->get_status(), 'Player preview exposed another participant.' );
	$forged_player = $player_input; $forged_player['program']['steps'][] = array( 'type' => 'effect', 'target' => 'actor:' . $attribute, 'operator' => 'add' );
	$check( 400 === $player_call( $forged_player )->get_status() && $play_raw === ps_pen_paper_raw_character_state( $play_character ),
		'Player preview accepted a character effect.' );
	wp_set_current_user( $users['other'] );
	$check( 403 === $player_call( $player_input )->get_status(), 'Outsider read player physics data.' );
	wp_set_current_user( $users['owner'] );
	$check( 409 === $player_call( $player_input )->get_status(), 'A game master without a participant read another player character.' );
	$shared_play_character = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $play_fixture_id, 'post_author' => $users['other'] ), true );
	$shared_fixture = ps_pen_paper_raw_character_state( $shared_id );
	$shared_fixture['context']['gear_shared'] = true;
	$play_round = ps_pen_paper_play_round( $play_fixture_id ); $updated_round = $play_round;
	$updated_round['participants'][] = array( 'user_id' => $users['other'], 'source_id' => $shared_id, 'character_id' => $shared_play_character, 'active' => true );
	$check( is_int( $shared_play_character ) && add_post_meta( $shared_play_character, '_pspp_character', $shared_fixture ) &&
		add_post_meta( $play_fixture_id, '_pspp_universe_link', get_post_meta( $campaign_id, '_pspp_universe_link', true ) ) &&
		add_post_meta( $campaign_id, '_pspp_player', (string) $users['other'] ) &&
		update_post_meta( $play_fixture_id, '_pspp_play_round', $updated_round, $play_round ),
		'Shared player fixture failed.' );
	$shared_input = $player_input;
	$shared_input['program']['steps'] = array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:name' ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:' . $attribute ) ),
	);
	wp_set_current_user( $users['other'] );
	$shared_result = $player_call( $shared_input );
	$base_now = ps_pen_paper_raw_character_state( $target_character );
	$shared_expected = $shared_fixture['context']['overrides'][ $attribute ] ?? $base_now['active']['values'][ $attribute ];
	$check( 200 === $shared_result->get_status() && $base_now['active']['name'] === $shared_result->get_data()['trace'][0]['value'] &&
		$shared_expected === $shared_result->get_data()['value'],
		'Shared player preview did not resolve its current base character: ' . wp_json_encode( $shared_result->get_data() ) );
	wp_set_current_user( $users['owner'] );
	$check( delete_post_meta( $campaign_id, '_pspp_player', (string) $users['other'] ), 'Shared player membership cleanup failed.' );
	ini_set( 'memory_limit', $original_memory_limit );
	$npc_input = array( 'kind' => 'enemy', 'name' => 'Physics guard', 'description' => '', 'secret' => '', 'scene_id' => '0',
		'tags' => 'avatar', 'properties' => "Rang | Wache\nKraft | 7", 'values' => 'Mut | 3', 'level' => '3', 'level_growth' => 'Mut | 2', 'level_steps' => '2 | Mut | 10' );
	$npc_id = ps_pen_paper_save_npc( $universe, 0, $npc_input, '0' );
	$check( is_int( $npc_id ), 'Bestiary source fixture failed.' );
	$index = ps_pen_paper_physics_source_index( $universe_id );
	$check( ! is_wp_error( $index ) && isset( $index['fields'][ $attribute ], $index['functions']['macro'], $index['functions']['condition'] ) &&
		'4' === $index['items'][ $item ]['properties']['Waffenwert'] &&
		array( 'avatar' ) === $index['items'][ $item ]['tags'] && array( 'avatar' ) === $index['npcs'][ $npc_id ]['tags'] &&
		wp_is_uuid( $index['items'][ $item ]['entry_tag'] ) && wp_is_uuid( $index['npcs'][ $npc_id ]['entry_tag'] ) &&
		3 === $index['npcs'][ $npc_id ]['level'] && 12 === $index['npcs'][ $npc_id ]['values'][0]['value'] &&
		isset( $index['event_tags']['item_use'], $index['gallery_tags'] ) && null === $index['currency'] &&
		$index['dice_mechanics'] === ps_pen_paper_allowed_dice_mechanics( $rules ),
		'Source index omitted fields, tags or catalogue values, or invented a currency.' );
	$npc_tag = $index['npcs'][ $npc_id ]['entry_tag'];
	$npc_level_key = 'npc:' . $npc_tag . ':level';
	$npc_property_key = 'npc:' . $npc_tag . ':property:Rang';
	$npc_numeric_property_key = 'npc:' . $npc_tag . ':property:Kraft';
	$source_program = array( 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => $npc_level_key ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => $npc_property_key ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => $npc_numeric_property_key ) ),
	) );
	$npc_keys = ps_pen_paper_physics_program_catalogue_keys( $source_program, array(), array(), null );
	$npc_sources = ps_pen_paper_physics_program_catalogue_sources( $universe_id, $npc_keys );
	$npc_facts = is_wp_error( $npc_sources ) ? $npc_sources : ps_pen_paper_physics_program_catalogue_facts( $npc_keys, $npc_sources );
	$check( ! is_wp_error( $npc_facts ) && 3 === ( $npc_facts[ $npc_level_key ] ?? null ) &&
		'Wache' === ( $npc_facts[ $npc_property_key ] ?? null ) && 7 === ( $npc_facts[ $npc_numeric_property_key ] ?? null ),
		'Bestiary level and property sources were not resolved.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_physics_source_index( $universe_id ) ), 'Unauthorized source index access accepted.' );
	wp_set_current_user( $users['owner'] );
	$npc_formula = ps_pen_paper_universe_physics_prepare_formula( array(
		'name' => 'Bestiariumsprobe', 'terms' => array( array( 'operator' => 'add', 'type' => 'npc_value', 'value' => 'Mut' ) ),
		'condition' => array( 'operator' => 'always', 'value' => '0' ),
		'effects' => array( array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add', 'source' => 'constant', 'amount' => '1' ) ),
		'status' => 'active',
	) );
	$check( ! is_wp_error( $npc_formula ) && true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $npc_formula, '7' ),
		'Bestiary formula could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $npc_formula_id = key( $document['physics_formulas'] );
	$missing_npc_formula = $npc_formula; $missing_npc_formula['terms'][0]['value'] = 'Unbekannt';
	$missing_npc_value = ps_pen_paper_universe_physics_resolve_fields( $universe, $missing_npc_formula['terms'], array( 'npc' => $npc_id ) );
	$check( is_wp_error( $missing_npc_value ) && 'physics_npc_source_missing' === $missing_npc_value->get_error_code(),
		'Missing bestiary value was accepted.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_universe_physics_resolve_fields( $universe, $npc_formula['terms'], array( 'npc' => $npc_id ) ) ),
		'Unauthorized bestiary source was accepted.' );
	wp_set_current_user( $users['owner'] );
	$npc_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '8', $npc_formula_id, array(),
		array( 'actor' => $character, 'npc' => $npc_id ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $npc_preview ) && 12 === $npc_preview['result']['total'], 'Level-dependent bestiary value was not resolved.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $npc_preview, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) &&
		7 === ps_pen_paper_raw_character_state( $character )['active']['values'][ $attribute ], 'Bestiary-sourced execution failed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token );
	$npc_preview = ps_pen_paper_create_universe_physics_preview( $universe_id, '8', $npc_formula_id, array(),
		array( 'actor' => $character, 'npc' => $npc_id ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $npc_preview ), 'Second bestiary preview failed.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $npc_preview, 300 ), 'Bestiary preview was not saved.' );
	$npc_input['level'] = '4';
	$check( $npc_id === ps_pen_paper_save_npc( $universe, $npc_id, $npc_input, '1' ), 'Could not change bestiary source.' );
	$changed_index = ps_pen_paper_physics_source_index( $universe_id );
	$check( ! is_wp_error( $changed_index ) && 4 === $changed_index['npcs'][ $npc_id ]['level'] &&
		14 === $changed_index['npcs'][ $npc_id ]['values'][0]['value'] &&
		12 === $index['npcs'][ $npc_id ]['values'][0]['value'], 'Source index did not refresh or changed an earlier snapshot.' );
	$check( is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ) &&
		$npc_preview['states'][ $character ] === ps_pen_paper_raw_character_state( $character ), 'Stale bestiary source was executed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$document = ps_pen_paper_universe_document( $universe_id );
	$revision = (string) $document['revision'];
	$tags = ps_pen_paper_physics_event_tag_defaults();
	$tags['item_use'] = array( 'Aktivieren', 'Trank' );
	$tags['npc_success'][] = 'Gelungen';
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_save_physics_event_tags( $universe_id, $tags, $revision ) ), 'Unauthorized event tag edit accepted.' );
	wp_set_current_user( $users['owner'] );
	$invalid_tags = $tags; $invalid_tags['item_use'][] = 'Trank';
	$check( is_wp_error( ps_pen_paper_save_physics_event_tags( $universe_id, $invalid_tags, $revision ) ) &&
		true === ps_pen_paper_save_physics_event_tags( $universe_id, $tags, $revision ) &&
		is_wp_error( ps_pen_paper_save_physics_event_tags( $universe_id, $tags, $revision ) ), 'Event tag validation, save or revision check failed.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$trigger_id = array_key_first( ps_pen_paper_physics_trigger_defaults() );
	$trigger = ps_pen_paper_physics_triggers( $document )[ $trigger_id ]; $trigger['tags'] = array( 'Trank' );
	$check( true === ps_pen_paper_save_physics_trigger( $universe_id, $trigger_id, $trigger, (string) $document['revision'] ), 'Could not save tag-based trigger.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$tagged = $item_formula; $tagged['active'] = false; $tagged['trigger'] = 'item_use';
	$tagged['trigger_definition'] = array( 'id' => $trigger_id, 'definition' => $trigger, 'event_tags' => $tags );
	$tagged['description'] = 'Gegenstand mit Ereignis-Tags.';
	$check( true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $tagged, (string) $document['revision'] ) &&
		true === ps_pen_paper_physics_trigger_matches( $tagged, array(), array() ), 'Configured event tag was not captured or matched.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $tagged_id = key( $document['physics_formulas'] );
	$changed_tags = $tags; $changed_tags['item_use'] = array( 'Andere Aktion' );
	$check( true === ps_pen_paper_save_physics_event_tags( $universe_id, $changed_tags, (string) $document['revision'] ), 'Could not update event tags.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$updated = $tagged; $updated['trigger_definition']['event_tags'] = $changed_tags;
	$legacy = $tagged; unset( $legacy['trigger_definition']['event_tags'] ); $legacy['trigger_definition']['definition']['tags'] = array( 'Benutzen' );
	$invalid = $tagged; $invalid['trigger_definition']['event_tags'] = null;
	$check( true === ps_pen_paper_physics_trigger_matches( $document['physics_formulas'][ $tagged_id ], array(), array() ) &&
		false === ps_pen_paper_physics_trigger_matches( $updated, array(), array() ) &&
		true === ps_pen_paper_physics_trigger_matches( $legacy, array(), array() ) &&
		! ps_pen_paper_universe_physics_valid_formula( $invalid ) &&
		is_wp_error( ps_pen_paper_save_universe_physics_formula( $universe_id, '', $tagged, (string) $document['revision'] ) ),
		'Event tag snapshots, legacy defaults or stale selection failed.' );
	$npc_trigger = $trigger; $npc_trigger['event'] = 'npc_decision'; $npc_trigger['tags'] = array( 'Gelungen' );
	$npc_tagged = $tagged; $npc_tagged['trigger'] = 'npc_decision'; $npc_tagged['trigger_definition']['definition'] = $npc_trigger;
	$check( true === ps_pen_paper_physics_trigger_matches( $npc_tagged, array(), array(), 4, true ) &&
		false === ps_pen_paper_physics_trigger_matches( $npc_tagged, array(), array(), 4, false ), 'NPC outcome tags did not match correctly.' );
	$npc_tagged['trigger_definition']['definition']['any_tags'] = array( 'Gelungen', 'Kritisch' );
	$npc_tagged['trigger_definition']['definition']['exclude_tags'] = array( 'Blockiert' );
	$check( true === ps_pen_paper_physics_trigger_matches( $npc_tagged, array(), array(), 4, true ) &&
		false === ps_pen_paper_physics_trigger_matches( $npc_tagged, array( 'Blockiert' ), array(), 4, true ) &&
		false === ps_pen_paper_physics_trigger_matches( $npc_tagged, array(), array(), 4, false ), 'NPC outcome and excluded tags did not combine correctly.' );
	$check( true === ps_pen_paper_physics_matches_game_event( 'item_use', $tagged, array(), array() ) &&
		false === ps_pen_paper_physics_matches_game_event( 'npc_decision', $tagged, array(), array(), 4, true ) &&
		false === ps_pen_paper_physics_matches_game_event( 'item_use', $npc_tagged, array(), array() ) &&
		true === ps_pen_paper_physics_matches_game_event( 'npc_decision', $npc_tagged, array(), array(), 4, true ) &&
		is_wp_error( ps_pen_paper_physics_matches_game_event( 'round', $tagged, array(), array() ) ) &&
		is_wp_error( ps_pen_paper_physics_matches_game_event( 'npc_decision', $npc_tagged, array(), array(), 4 ) ),
		'Game event routing did not check event identity or context.' );
	$npc_success = $npc_tagged; $npc_success['trigger'] = 'npc_success'; $npc_success['trigger_definition']['definition']['event'] = 'npc_success';
	$check( true === ps_pen_paper_physics_matches_game_event( 'npc_decision', $npc_success, array(), array(), 4, true ) &&
		false === ps_pen_paper_physics_matches_game_event( 'npc_decision', $npc_success, array(), array(), 4, false ),
		'NPC outcome event was routed incorrectly.' );
	$npc_failure = $npc_tagged; $npc_failure['trigger'] = 'npc_failure'; $npc_failure['trigger_definition']['definition']['event'] = 'npc_failure';
	$npc_failure['trigger_definition']['definition']['tags'] = array( 'Misserfolg' );
	$npc_failure['trigger_definition']['definition']['any_tags'] = array();
	$check( true === ps_pen_paper_physics_matches_game_event( 'npc_decision', $npc_failure, array(), array(), 4, false ) &&
		false === ps_pen_paper_physics_matches_game_event( 'npc_decision', $npc_failure, array(), array(), 4, true ),
		'NPC failure event was routed incorrectly.' );
	$legacy_item = $tagged; unset( $legacy_item['trigger'], $legacy_item['trigger_definition'] );
	$check( true === ps_pen_paper_physics_matches_game_event( 'item_use', $legacy_item, array(), array() ) &&
		false === ps_pen_paper_physics_matches_game_event( 'npc_decision', $legacy_item, array(), array(), 4, true ),
		'Legacy item binding did not retain its event behavior.' );
	$by_kind = $npc_tagged; $by_kind['trigger_definition']['definition']['kind'] = 'enemy';
	$check( ps_pen_paper_universe_physics_valid_formula( $by_kind ) &&
		true === ps_pen_paper_physics_matches_game_event( 'npc_decision', $by_kind, array(), array(), 4, true, 'enemy' ) &&
		false === ps_pen_paper_physics_matches_game_event( 'npc_decision', $by_kind, array(), array(), 4, true, 'npc' ) &&
		is_wp_error( ps_pen_paper_physics_matches_game_event( 'npc_decision', $by_kind, array(), array(), 4, true ) ),
		'Bestiary kind did not match the fixed event context.' );
	$by_kind['trigger_definition']['definition']['kind'] = 'unknown';
	$check( ! ps_pen_paper_universe_physics_valid_formula( $by_kind ), 'Unknown bestiary kind was accepted.' );
	$by_kind['trigger_definition']['definition']['kind'] = 'enemy';
	$by_kind['trigger_definition']['definition']['categories'] = array( 'Pflanzen', 'Bosse' );
	$check( ps_pen_paper_universe_physics_valid_formula( $by_kind ) &&
		true === ps_pen_paper_physics_matches_game_event( 'npc_decision', $by_kind, array(), array(), 4, true, 'enemy', array( 'Pflanzen', 'Bosse', 'Aliens' ) ) &&
		false === ps_pen_paper_physics_matches_game_event( 'npc_decision', $by_kind, array(), array(), 4, true, 'enemy', array( 'Pflanzen' ) ) &&
		is_wp_error( ps_pen_paper_physics_matches_game_event( 'npc_decision', $by_kind, array(), array(), 4, true, 'enemy' ) ),
		'Configured bestiary categories were not matched independently of free tags.' );
	$combined = $tagged;
	$combined['trigger_definition']['definition']['any_tags'] = array( 'Trank', 'Elixier' );
	$combined['trigger_definition']['definition']['exclude_tags'] = array( 'Gesperrt' );
	$check( ps_pen_paper_universe_physics_valid_formula( $combined ) &&
		true === ps_pen_paper_physics_trigger_matches( $combined, array(), array() ) &&
		false === ps_pen_paper_physics_trigger_matches( $combined, array( 'Gesperrt' ), array() ), 'Combined required, alternative and excluded tags did not match.' );
	$combined['trigger_definition']['definition']['any_tags'] = array( 'Waffe', 'Zauber' );
	$check( false === ps_pen_paper_physics_trigger_matches( $combined, array(), array() ) &&
		true === ps_pen_paper_physics_trigger_matches( $combined, array( 'Waffe' ), array() ), 'Alternative tags did not require a match.' );
	$combined['trigger_definition']['definition']['exclude_tags'] = array( 'Gesperrt', 'Gesperrt' );
	$check( ! ps_pen_paper_universe_physics_valid_formula( $combined ), 'Duplicate excluded tags accepted.' );
	$check( $universe_id === ps_pen_paper_save_universe( $universe_id, array( 'name' => 'Renamed', 'description' => '' ), (string) $document['revision'] ) &&
		$changed_tags === ps_pen_paper_universe_document( $universe_id )['physics_event_tags'], 'Universe edit removed event tags.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$original_post = $_POST;
	$_POST = wp_slash( array( 'physics_formula_complete' => 'complete', 'physics_formula' => array(
		'name' => 'Ereignisregel', 'description' => ' ', 'terms' => array( array( 'operator' => 'add', 'type' => 'constant', 'value' => '1', 'comment' => "Begründung\nzum Schritt" ) ),
		'condition' => array( 'operator' => 'always', 'value' => '0' ),
		'effects' => array( array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add', 'source' => 'constant', 'amount' => '1', 'comment' => '<script>Wirkung</script>' ) ),
		'status' => 'draft', 'trigger' => $trigger_id, 'roll_visibility' => 'gm',
		'output_text' => 'Ergebnis: {ergebnis}', 'output_visibility' => 'group',
	) ) );
	$check( is_wp_error( ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], '' ) ), 'Posted blank description accepted.' );
	$_POST['physics_formula']['description'] = 'Beschreibt die Regel.';
	$check( true === ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], '' ), 'Posted rule with description and trigger failed.' );
	$_POST = $original_post;
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $posted = current( $document['physics_formulas'] );
	$check( 'Beschreibt die Regel.' === $posted['description'] && $changed_tags === $posted['trigger_definition']['event_tags'] &&
		'gm' === $posted['roll_visibility'] && array( 'terms' => array( "Begründung\nzum Schritt" ), 'effects' => array( '<script>Wirkung</script>' ) ) === $posted['editor_comments'] &&
		array( 'visibility' => 'group', 'text' => 'Ergebnis: {ergebnis}' ) === $posted['output'] &&
		ps_pen_paper_universe_physics_valid_formula( $posted ), 'Posted rule lost description, comments, event tags or visibility.' );
	$active_commented = $posted; $active_commented['active'] = true;
	$check( ps_pen_paper_valid_item_physics( array( 'formula_id' => key( $document['physics_formulas'] ), 'formula' => $active_commented ) ),
		'Comments invalidated an automatic item binding.' );
	$check( ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ), 'Comments were not importable.' );
	$posted_id = key( $document['physics_formulas'] );
	ob_start();
	ps_pen_paper_render_universe_physics_formula_form( ps_pen_paper_get_universe( $universe_id ), 0, $document, $posted_id, $posted );
	$comment_form = ob_get_clean();
	$check( false !== strpos( $comment_form, "Begründung\nzum Schritt" ) && false !== strpos( $comment_form, '&lt;script&gt;Wirkung&lt;/script&gt;' ) &&
		false === strpos( $comment_form, '<script>Wirkung</script>' ), 'Stored comments were not safely rendered for editing.' );
	$item_archive = ps_pen_paper_export_campaign( $campaign_id, 'complete' );
	$check( ! is_wp_error( $item_archive ) && ! is_wp_error( ps_pen_paper_parse_import( wp_json_encode( $item_archive, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ),
		'Item- and bestiary-sourced executions could not be exported and parsed.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$revision = (string) $document['revision'];
	$original_post = $_POST;
	$_POST = array( 'physics_event_tags' => array_map( static function ( $list ) { return implode( ', ', $list ); }, $changed_tags ) );
	$_POST['physics_event_tags']['item_use'] = 'Doppelt, Doppelt';
	$error = ps_pen_paper_save_posted_physics_configuration( 'save_physics_event_tags', $universe_id, $revision );
	$check( is_wp_error( $error ) && 'physics_event_tags[item_use]' === $error->get_error_data()['field'] &&
		false !== strpos( $error->get_error_message(), 'Doppelt' ), 'Duplicate event tags were not identified.' );
	$_POST['physics_event_tags']['item_use'] = 'Neuer Tag';
	$check( true === ps_pen_paper_save_posted_physics_configuration( 'save_physics_event_tags', $universe_id, $revision ) &&
		is_wp_error( ps_pen_paper_save_posted_physics_configuration( 'save_physics_event_tags', $universe_id, $revision ) ), 'Posted event tags or revision conflict failed.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$revision = (string) $document['revision'];
	$_POST = array( 'physics_trigger_id' => '', 'physics_trigger' => array( 'name' => '', 'event' => 'item_use', 'tags' => 'Neuer Tag',
		'property' => '', 'operator' => 'any', 'value' => '0' ) );
	$check( is_wp_error( ps_pen_paper_save_posted_physics_configuration( 'save_physics_trigger', $universe_id, $revision ) ), 'Invalid posted trigger accepted.' );
	$_POST['physics_trigger']['name'] = 'Neuer Auslöser';
	$_POST['physics_trigger']['any_tags'] = 'Trank, Elixier';
	$_POST['physics_trigger']['exclude_tags'] = 'Gesperrt';
	$_POST['physics_trigger']['operator'] = 'eq';
	$error = ps_pen_paper_save_posted_physics_configuration( 'save_physics_trigger', $universe_id, $revision );
	$check( is_wp_error( $error ) && 'physics_trigger[property]' === $error->get_error_data()['field'], 'Missing trigger property was not identified.' );
	$_POST['physics_trigger']['operator'] = 'any';
	$_POST['physics_trigger']['kind'] = 'Bad Kind';
	$error = ps_pen_paper_save_posted_physics_configuration( 'save_physics_trigger', $universe_id, $revision );
	$check( is_wp_error( $error ) && 'physics_trigger[kind]' === $error->get_error_data()['field'], 'Invalid item kind was not identified.' );
	$_POST['physics_trigger']['kind'] = 'tool';
	$_POST['physics_trigger']['categories'] = 'Waffen, Waffen';
	$error = ps_pen_paper_save_posted_physics_configuration( 'save_physics_trigger', $universe_id, $revision );
	$check( is_wp_error( $error ) && 'physics_trigger[categories]' === $error->get_error_data()['field'], 'Duplicate categories were not identified.' );
	$_POST['physics_trigger']['categories'] = 'Waffen';
	$check( true === ps_pen_paper_save_posted_physics_configuration( 'save_physics_trigger', $universe_id, $revision ) &&
		is_wp_error( ps_pen_paper_save_posted_physics_configuration( 'save_physics_trigger', $universe_id, $revision ) ) &&
		is_wp_error( ps_pen_paper_save_posted_physics_configuration( 'unexpected', $universe_id, $revision ) ), 'Posted trigger, conflict or operation validation failed.' );
	$document = ps_pen_paper_universe_document( $universe_id ); $posted_trigger = end( $document['physics_triggers'] );
	$posted_trigger_id = key( $document['physics_triggers'] );
	$check( array( 'Trank', 'Elixier' ) === $posted_trigger['any_tags'] && array( 'Gesperrt' ) === $posted_trigger['exclude_tags'] && 'tool' === $posted_trigger['kind'] && array( 'Waffen' ) === $posted_trigger['categories'],
		'Posted alternative and excluded tags were not stored.' );
	$combined_snapshot = $tagged;
	$combined_snapshot['trigger_definition'] = array( 'id' => $posted_trigger_id, 'definition' => $posted_trigger, 'event_tags' => $document['physics_event_tags'] );
	$check( true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $combined_snapshot, (string) $document['revision'] ),
		'Combined trigger snapshot could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ) &&
		true === ps_pen_paper_physics_trigger_matches( $combined_snapshot, array( 'Trank' ), array() ) &&
		false === ps_pen_paper_physics_trigger_matches( $combined_snapshot, array( 'Trank', 'Gesperrt' ), array() ) &&
		true === ps_pen_paper_physics_matches_game_event( 'item_use', $combined_snapshot, array( 'Trank' ), array(), null, null, 'tool', array( 'Waffen' ) ) &&
		false === ps_pen_paper_physics_matches_game_event( 'item_use', $combined_snapshot, array( 'Trank' ), array(), null, null, 'supply', array( 'Waffen' ) ) &&
		false === ps_pen_paper_physics_matches_game_event( 'item_use', $combined_snapshot, array( 'Trank' ), array(), null, null, 'tool', array() ),
		'Combined trigger snapshot did not survive validation or matching.' );
	$_POST = $original_post;
	$percent_input = array( 'name' => 'Prozentprobe', 'terms' => array( array( 'operator' => 'add', 'type' => 'constant', 'value' => '25' ) ),
		'condition' => array( 'operator' => 'always', 'value' => '0' ), 'effects' => array(
			array( 'role' => 'actor', 'field' => $resource, 'operator' => 'percent_subtract', 'source' => 'result', 'amount' => '0', 'basis' => 'maximum', 'rounding' => 'down' ),
			array( 'role' => 'actor', 'field' => $resource, 'operator' => 'percent_add', 'source' => 'constant', 'amount' => '50', 'basis' => 'current', 'rounding' => 'up' ),
			array( 'role' => 'actor', 'field' => $resource, 'operator' => 'percent_subtract', 'source' => 'constant', 'amount' => '100', 'basis' => 'current', 'rounding' => 'nearest' ),
		), 'status' => 'active' );
	$percent_formula = ps_pen_paper_universe_physics_prepare_formula( $percent_input );
	$check( ! is_wp_error( $percent_formula ) && ps_pen_paper_universe_physics_valid_formula( $percent_formula ), 'Percent formula preparation failed.' );
	$ordinary_input = $percent_input; $ordinary_input['effects'] = array( $ordinary_input['effects'][0] ); $ordinary_input['effects'][0]['operator'] = 'add';
	$ordinary_formula = ps_pen_paper_universe_physics_prepare_formula( $ordinary_input );
	$check( ! is_wp_error( $ordinary_formula ) && array( 'role', 'field', 'operator' ) === array_keys( $ordinary_formula['effects'][0] ),
		'Ordinary posted effects retained percent-only fields.' );
	$rounding_effect = $percent_formula['effects'][0]; $rounding_effect['basis'] = 'current';
	$rounding_effect['rounding'] = 'down';
	$check( 3 === ps_pen_paper_physics_effect_after( $rounding_effect, 5, 25, 5 ), 'Negative percentage did not round down.' );
	$rounding_effect['rounding'] = 'up';
	$check( 4 === ps_pen_paper_physics_effect_after( $rounding_effect, 5, 25, 5 ), 'Negative percentage did not round up.' );
	$rounding_effect['rounding'] = 'nearest';
	$check( 4 === ps_pen_paper_physics_effect_after( $rounding_effect, 5, 25, 5 ) &&
		2 === ps_pen_paper_physics_effect_after( $rounding_effect, 5, 50, 5 ), 'Percentage rounding to nearest failed.' );
	$invalid_percent = $percent_formula; $invalid_percent['effects'][0]['basis'] = null;
	$check( ! ps_pen_paper_universe_physics_valid_formula( $invalid_percent ), 'Invalid percent basis accepted.' );
	$percent_owner = wp_insert_user( array( 'user_login' => 'pspp-percent-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
	$check( ! is_wp_error( $percent_owner ), 'Percent user fixture failed.' ); $users['percent'] = $percent_owner;
	$percent_character = ps_pen_paper_save_character( $universe_id, 0, $percent_owner, array( 'name' => 'Percent hero', 'values' => array(
		$attribute => '5', $resource => array( 'current' => '7', 'maximum' => '20' ),
	) ), '0', '1' );
	$check( is_int( $percent_character ), 'Percent character fixture failed: ' . ( is_wp_error( $percent_character ) ? $percent_character->get_error_message() : 'unknown error' ) );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $percent_formula, (string) $document['revision'] ), 'Percent formula could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $percent_id = key( $document['physics_formulas'] );
	$condition_id = wp_generate_uuid4();
	$policy = ps_pen_paper_condition_policy_document( $universe_id );
	$policy_revision = (string) $policy['revision']; $policy['revision']++;
	$policy['definitions'][ $condition_id ] = array( 'id' => $condition_id, 'label' => 'Gesperrt', 'description' => 'Keine Energie mehr.',
		'block_actions' => true, 'block_join' => false, 'modifiers' => array(), 'threshold' => array( 'resource' => $resource, 'maximum' => 0 ) );
	$check( true === ps_pen_paper_save_condition_policy( $universe, $policy, $policy_revision ) &&
		true === ps_pen_paper_require_character_conditions( $universe, $percent_character ), 'Percent threshold fixture failed.' );
	$preview = ps_pen_paper_create_universe_physics_preview( $universe_id, (string) $document['revision'], $percent_id, array(),
		array( 'actor' => $percent_character ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $preview ) && 2 === $preview['effects']['steps'][0]['after'] && 3 === $preview['effects']['steps'][1]['after'] &&
		0 === $preview['effects']['steps'][2]['after'] && 20 === $preview['effects']['steps'][0]['basis_value'],
		'Percent simulation did not use configured bases and rounding.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $preview, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) &&
		0 === ps_pen_paper_raw_character_state( $percent_character )['active']['values'][ $resource ]['current'] &&
		is_wp_error( ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) ), 'Percent execution or replay protection failed.' );
	$blocked = ps_pen_paper_require_character_conditions( $universe, $percent_character );
	$check( is_wp_error( $blocked ) && 'character_condition_blocked' === $blocked->get_error_code(),
		'Zero resource did not apply the configured action-blocking threshold.' );
	$events = ps_pen_paper_get_events( $universe );
	$check( ! is_wp_error( $events ), 'Percent execution invalidated the event journal.' );
	$percent_events = array_values( array_filter( $events['events'], static function ( $event ) use ( $percent_id ) {
		return 'physics_executed' === $event['kind'] && $percent_id === $event['physics']['formula_id'];
	} ) );
	$check( 1 === count( $percent_events ) && ps_pen_paper_valid_physics_execution_event( $percent_events[0] ), 'Percent execution receipt invalid.' );
	$forged = $percent_events[0]; $forged['physics']['effects'][1]['basis_value']++;
	$check( ! ps_pen_paper_valid_physics_execution_event( $forged ), 'Tampered current-value basis was accepted.' );
	$archive = ps_pen_paper_export_campaign( $campaign_id, 'complete' );
	$check( ! is_wp_error( $archive ) && ! is_wp_error( ps_pen_paper_parse_import( wp_json_encode( $archive, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ),
		'Percent formula or receipt could not be exported and parsed.' );
	$bounded_input = array( 'name' => 'Begrenzte Energie', 'terms' => array(
		array( 'operator' => 'add', 'type' => 'constant', 'value' => '1' ),
	), 'condition' => array( 'operator' => 'always', 'value' => '0' ), 'effects' => array(
		array( 'role' => 'actor', 'field' => $resource, 'operator' => 'add', 'source' => 'constant', 'amount' => '30', 'minimum' => '3', 'maximum' => '8' ),
		array( 'role' => 'actor', 'field' => $resource, 'operator' => 'subtract', 'source' => 'constant', 'amount' => '20', 'minimum' => '3', 'maximum' => '8' ),
		array( 'role' => 'actor', 'field' => $resource, 'operator' => 'add', 'source' => 'constant', 'amount' => '2', 'minimum' => '3', 'maximum' => '8' ),
	), 'status' => 'active' );
	$bounded_formula = ps_pen_paper_universe_physics_prepare_formula( $bounded_input );
	$check( ! is_wp_error( $bounded_formula ) && array( 'min' => 3, 'max' => 8 ) === $bounded_formula['effects'][0]['bounds'], 'Effect bounds were not preserved.' );
	$invalid_bounds = $bounded_input; $invalid_bounds['effects'][0]['minimum'] = '9';
	$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $invalid_bounds ) ), 'Reversed bounds were accepted.' );
	$invalid_bounds = $bounded_input; $invalid_bounds['effects'][0]['field'] = '';
	$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $invalid_bounds ) ), 'Bounds without a field were silently discarded.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $bounded_formula, (string) $document['revision'] ), 'Bounded formula save failed.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $bounded_id = key( $document['physics_formulas'] );
	$preview = ps_pen_paper_create_universe_physics_preview( $universe_id, (string) $document['revision'], $bounded_id, array(),
		array( 'actor' => $percent_character ), ps_pen_paper_scope_epoch( $universe_id ) );
	$check( ! is_wp_error( $preview ) && array( 8, 3, 5 ) === array_column( $preview['effects']['steps'], 'after' ),
		'Bounds did not clamp both sides or allow a later permitted change.' );
	$action_token = wp_generate_uuid4();
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $preview, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) &&
		5 === ps_pen_paper_raw_character_state( $percent_character )['active']['values'][ $resource ]['current'], 'Bounded execution failed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$events = ps_pen_paper_get_events( $universe );
	$bounded_events = is_wp_error( $events ) ? array() : array_values( array_filter( $events['events'], static function ( $event ) use ( $bounded_id ) {
		return 'physics_executed' === $event['kind'] && $bounded_id === $event['physics']['formula_id'];
	} ) );
	$check( 1 === count( $bounded_events ) && ps_pen_paper_valid_physics_execution_event( $bounded_events[0] ), 'Bounded execution receipt invalid.' );
	$forged = $bounded_events[0]; $forged['physics']['effects'][0]['after'] = 9;
	$check( ! ps_pen_paper_valid_physics_execution_event( $forged ), 'Tampered bounded execution was accepted.' );
	$outside_field = $bounded_formula;
	$outside_field['effects'][0]['bounds'] = array( 'min' => 30, 'max' => null );
	$rejected = ps_pen_paper_universe_physics_preview_effects( $universe, $outside_field, array( 'actor' => $percent_character ), 1 );
	$check( is_wp_error( $rejected ) && 'physics_effect_out_of_bounds' === $rejected->get_error_code(),
		'Configured bounds bypassed the character field limits.' );
	$archive = ps_pen_paper_export_campaign( $campaign_id, 'complete' );
	$check( ! is_wp_error( $archive ) && ! is_wp_error( ps_pen_paper_parse_import( wp_json_encode( $archive, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) ),
		'Bounded rule or receipt could not be exported and parsed.' );
	$original_get = $_GET; $original_post = $_POST;
	unset( $_GET['pspp_physics_rule'], $_GET['pspp_physics_template'] );
	$document = ps_pen_paper_universe_document( $universe_id );
	ob_start();
	ps_pen_paper_render_universe_physics( $universe, 0, $document );
	$overview_html = ob_get_clean();
	$dom = new DOMDocument(); $previous_errors = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $overview_html );
	libxml_clear_errors(); libxml_use_internal_errors( $previous_errors );
	$xpath = new DOMXPath( $dom );
	$check( count( $document['physics_formulas'] ) === $xpath->query( '//*[@data-physics-rule]' )->length &&
		1 === $xpath->query( '//*[@data-physics-wizard]' )->length &&
		count( $document['physics_formulas'] ) === $xpath->query( '//*[@data-physics-rule]//*[contains(@class,"pspp-physics-rule-description")]' )->length,
		'Overview did not render compact cards and a single new-rule editor.' );
	$check( 2 === $xpath->query( '//*[@id="pspp-physics-new"]//*[@data-physics-palette]//*[@data-physics-palette-effect and not(@data-physics-palette-bounds)]' )->length &&
		1 === $xpath->query( '//*[@id="pspp-physics-new"]//*[@data-physics-palette]//*[@data-physics-palette-bounds]' )->length &&
		4 === $xpath->query( '//*[@id="pspp-physics-new"]//*[@data-physics-palette]//*[@data-physics-palette-trigger]' )->length &&
		0 === $xpath->query( '//*[contains(@class,"pspp-physics-templates")]' )->length,
		'Starter templates and trigger defaults were not placed in the editor palette.' );
	$_GET['pspp_physics_rule'] = $percent_id;
	ob_start();
	ps_pen_paper_render_universe_physics( $universe, 0, $document );
	$selected_html = ob_get_clean();
	$dom = new DOMDocument(); $previous_errors = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $selected_html );
	libxml_clear_errors(); libxml_use_internal_errors( $previous_errors );
	$xpath = new DOMXPath( $dom );
	$check( 2 === $xpath->query( '//*[@data-physics-wizard]' )->length &&
		2 === $xpath->query( '//*[@id="pspp-physics-selected"]//input[@name="physics_formula_id" and @value="' . $percent_id . '"]' )->length &&
		1 === $xpath->query( '//*[@id="pspp-physics-selected"]//input[@name="pspp_operation" and @value="preview_physics_formula"]' )->length,
		'Selected rule did not expose its editor and simulation.' );
	unset( $_GET['pspp_physics_rule'] );
	foreach ( array( 'heal' => 1, 'attack' => -1 ) as $template => $change ) {
		$document = ps_pen_paper_universe_document( $universe_id );
		$before = ps_pen_paper_raw_character_state( $target_character );
		$_GET['pspp_physics_template'] = $template;
		ob_start();
		ps_pen_paper_render_universe_physics( $universe, 0, $document );
		$html = ob_get_clean();
		$check( $document === ps_pen_paper_universe_document( $universe_id ) && $before === ps_pen_paper_raw_character_state( $target_character ),
			'Opening a starter template changed saved data.' );
		$dom = new DOMDocument(); $previous_errors = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $html );
		libxml_clear_errors(); libxml_use_internal_errors( $previous_errors );
		$xpath = new DOMXPath( $dom );
		$form = $xpath->query( '//fieldset[@data-physics-preset-effect]/ancestor::form' )->item( 0 );
		$check( $form && 1 === $xpath->query( './/select[@name="physics_formula[effects][0][field]" and @required]', $form )->length,
			'Starter template did not request an explicit effect field.' );
		$pairs = array();
		foreach ( $xpath->query( './/input[@name] | .//textarea[@name] | .//select[@name]', $form ) as $control ) {
			$name = $control->getAttribute( 'name' );
			if ( 'select' === $control->tagName ) {
				$selected = $xpath->query( './/option[@selected]', $control )->item( 0 );
				if ( ! $selected ) { $selected = $xpath->query( './/option', $control )->item( 0 ); }
				$value = $selected ? $selected->getAttribute( 'value' ) : '';
			} else { $value = 'textarea' === $control->tagName ? $control->textContent : $control->getAttribute( 'value' ); }
			if ( 'physics_formula[effects][0][field]' === $name ) { $value = $resource; }
			if ( 'physics_formula[status]' === $name ) { $value = 'active'; }
			$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $value );
		}
		parse_str( implode( '&', $pairs ), $_POST ); $_POST = wp_slash( $_POST );
		$check( true === ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], '' ),
			'Starter template could not be saved as an active rule.' );
		$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $starter_id = key( $document['physics_formulas'] );
		$preview = ps_pen_paper_create_universe_physics_preview( $universe_id, (string) $document['revision'], $starter_id,
			array(), array( 'target' => $target_character ), ps_pen_paper_scope_epoch( $universe_id ) );
		$action_token = wp_generate_uuid4();
		$check( ! is_wp_error( $preview ) && set_transient( 'pspp_physics_preview_' . $action_token, $preview, 300 ) &&
			true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ) &&
			$before['active']['values'][ $resource ]['current'] + $change === ps_pen_paper_raw_character_state( $target_character )['active']['values'][ $resource ]['current'],
			'Starter rule did not apply its expected effect.' );
		delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	}
	$_GET = $original_get; $_POST = $original_post;
	$check( add_post_meta( $campaign_id, '_pspp_player', (string) $users['other'] ), 'Output witness membership failed.' );
	$output_formula = array( 'name' => 'Ausgabe-Test', 'terms' => array(
		array( 'operator' => 'add', 'type' => 'actor_field', 'value' => $attribute ),
		array( 'operator' => 'add', 'type' => 'target_field', 'value' => $attribute ),
		array( 'operator' => 'add', 'type' => 'constant', 'value' => 1 ),
	), 'condition' => array( 'operator' => 'always', 'value' => 0 ),
		'effects' => array( array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add', 'source' => 'constant', 'amount' => 1 ) ),
		'active' => true, 'output' => array( 'visibility' => 'actor', 'text' => '{schritt_1}/{schritt_2}/{schritt_3}/{ergebnis}/{wirkung_1_nachher}' ) );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $output_formula, (string) $document['revision'] ), 'Private output formula save failed.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $output_id = key( $document['physics_formulas'] );
	$preview = ps_pen_paper_create_universe_physics_preview( $universe_id, (string) $document['revision'], $output_id, array(),
		array( 'actor' => $campaign_character, 'target' => $copy_id ), ps_pen_paper_scope_epoch( $universe_id ), $campaign_id, ps_pen_paper_scope_epoch( $campaign_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $preview ) && set_transient( 'pspp_physics_preview_' . $action_token, $preview, 300 ) &&
		true === ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token ), 'Private output execution failed.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$events = ps_pen_paper_get_events( $campaign );
	$messages = is_wp_error( $events ) ? array() : array_values( array_filter( $events['events'], static function ( $event ) { return 'physics_output' === $event['kind'] && 'owner' === $event['visibility']; } ) );
	$check( 1 === count( $messages ) && $users['campaign'] === $messages[0]['recipient_id'] &&
		(string) $preview['result']['steps'][0]['value'] . '/verborgen/1/verborgen/verborgen' === $messages[0]['physics_output']['text'],
		'Private output did not redact the other character or derived values.' );
	$message_id = $messages[0]['id'];
	wp_set_current_user( $users['campaign'] );
	$check( ! is_wp_error( ps_pen_paper_get_event( $campaign, $message_id ) ) &&
		in_array( $message_id, array_column( ps_pen_paper_table_state( $campaign )['physics_messages'], 'id' ), true ), 'Recipient cannot see the private message.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_get_event( $campaign, $message_id ) ) &&
		! in_array( $message_id, array_column( ps_pen_paper_table_state( $campaign )['physics_messages'], 'id' ), true ), 'Private message leaked to another participant.' );
	wp_set_current_user( $users['owner'] );
	$check( ! is_wp_error( ps_pen_paper_get_event( $campaign, $message_id ) ) &&
		! in_array( $message_id, array_column( ps_pen_paper_table_state( $campaign, true )['physics_messages'], 'id' ), true ), 'GM or player-view visibility is incorrect.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$_POST = wp_slash( array( 'physics_formula_complete' => 'complete', 'physics_formula' => array(
		'name' => 'Globaler Test', 'description' => 'Globaler Entwurf', 'terms' => array(
			array( 'operator' => 'add', 'type' => 'constant', 'value' => '1' ),
		), 'condition' => array( 'operator' => 'always', 'value' => '0' ), 'effects' => array(
			array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add' ),
		), 'status' => 'draft', 'trigger' => array_key_first( ps_pen_paper_physics_trigger_defaults() ), 'global' => 'yes', 'category' => 'Heilung & Schutz',
	) ) );
	$check( true === ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], '' ), 'Global draft with trigger was not saved.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $global_id = key( $document['physics_formulas'] );
	$check( true === $document['physics_formulas'][ $global_id ]['global'] &&
		isset( $document['physics_formulas'][ $global_id ]['trigger_definition'] ) &&
		'Heilung & Schutz' === $document['physics_formulas'][ $global_id ]['category'], 'Global draft, category or its trigger was lost.' );
	ob_start(); ps_pen_paper_render_universe_physics( $universe, 0, $document ); $global_html = ob_get_clean();
	$dom = new DOMDocument(); $previous_errors = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $global_html );
	libxml_clear_errors(); libxml_use_internal_errors( $previous_errors );
	$xpath = new DOMXPath( $dom );
	$check( 1 === $xpath->query( '//*[@data-physics-rule and @data-physics-category="global"]' )->length,
		'Global draft was not listed in the global category.' );
	$check( 1 === $xpath->query( '//*[@data-physics-rule and @data-physics-rule-group="Heilung & Schutz"]' )->length &&
		$xpath->query( '//datalist/option[@value="Heilung & Schutz"]' )->length > 0 &&
		$xpath->query( '//details[@data-physics-palette-group]/button[@disabled and contains(text(), "Globaler Test")]' )->length > 0,
		'Rule category or disabled sidebar entry was not rendered.' );
	$_POST['physics_formula']['status'] = 'active';
	$activation = ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], $global_id );
	$check( is_wp_error( $activation ) && 'physics_global_unavailable' === $activation->get_error_code() &&
		$document === ps_pen_paper_universe_document( $universe_id ), 'Global activation was not safely rejected.' );
	$large_terms = array(); $large_effects = array();
	for ( $i = 0; $i < 150; $i++ ) {
		$large_terms[] = array( 'operator' => 'add', 'type' => $i < 25 ? 'dice' : 'constant', 'value' => $i < 25 ? 'W6' : '0',
			'reference' => '', 'slot' => '', 'rounding' => 'nearest', 'comment' => 149 === $i ? 'Ende \\ "Ä"' : '' );
	}
	for ( $i = 0; $i < 70; $i++ ) {
		$large_effects[] = array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add', 'source' => 'constant',
			'amount' => 69 === $i ? '1' : '0', 'basis' => 'current', 'rounding' => 'nearest', 'comment' => '', 'minimum' => '', 'maximum' => '' );
	}
	$large_input = array( 'physics_formula_complete' => 'complete', 'physics_formula' => array(
		'name' => 'Große Regel', 'description' => 'Viele Rechenschritte und Wirkungen.',
		'condition' => array( 'operator' => 'always', 'value' => '0' ), 'status' => 'active', 'roll_visibility' => 'group',
	), 'physics_formula_rows' => wp_json_encode( array( 'terms' => $large_terms, 'effects' => $large_effects ) ) );
	$_POST = wp_slash( $large_input );
	$_POST['physics_formula_rows'] = '{';
	$check( is_wp_error( ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], '' ) ) &&
		$document === ps_pen_paper_universe_document( $universe_id ), 'Malformed packed rows were accepted.' );
	$_POST = wp_slash( $large_input );
	$_POST['physics_formula']['terms'] = array();
	$check( is_wp_error( ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], '' ) ),
		'Mixed packed and ordinary rows were accepted.' );
	$_POST = wp_slash( $large_input );
	unset( $_POST['physics_formula_complete'] );
	$check( is_wp_error( ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], '' ) ),
		'Incomplete packed form was accepted.' );
	parse_str( http_build_query( $large_input ), $parsed_post );
	$_POST = wp_slash( $parsed_post );
	$check( true === ps_pen_paper_save_posted_physics_formula( $universe_id, (string) $document['revision'], '' ), 'Large packed rule could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id ); end( $document['physics_formulas'] ); $large_id = key( $document['physics_formulas'] );
	$large_formula = $document['physics_formulas'][ $large_id ];
	$check( 150 === count( $large_formula['terms'] ) && 70 === count( $large_formula['effects'] ) &&
		'Ende \\ "Ä"' === $large_formula['editor_comments']['terms'][149], 'Large rule lost rows or escaped text.' );
	$preview = ps_pen_paper_create_universe_physics_preview( $universe_id, (string) $document['revision'], $large_id, array(),
		array( 'actor' => $character ), ps_pen_paper_scope_epoch( $universe_id ) );
	$action_token = wp_generate_uuid4();
	$check( ! is_wp_error( $preview ), 'Large rule preview failed: ' . ( is_wp_error( $preview ) ? $preview->get_error_message() : '' ) );
	$check( 150 === count( $preview['result']['steps'] ) && 70 === count( $preview['effects']['steps'] ), 'Large rule preview lost steps.' );
	$check( set_transient( 'pspp_physics_preview_' . $action_token, $preview, 300 ), 'Large rule preview could not be stored.' );
	$before_large = ps_pen_paper_raw_character_state( $character );
	$executed = ps_pen_paper_execute_universe_physics_preview( $universe_id, $action_token );
	$check( true === $executed, 'Large rule execution failed: ' . ( is_wp_error( $executed ) ? $executed->get_error_message() : '' ) );
	$after_large = ps_pen_paper_raw_character_state( $character );
	$check( $before_large['active']['values'][ $attribute ] + 1 === $after_large['active']['values'][ $attribute ],
		'Large rule did not apply its final effect.' );
	delete_transient( 'pspp_physics_preview_' . $action_token ); $action_token = '';
	$roll_events = array(); $universe = ps_pen_paper_get_universe( $universe_id ); $page = 1;
	do {
		$events = ps_pen_paper_get_events( $universe, $page++ );
		$check( ! is_wp_error( $events ), 'Large rule event history could not be read: ' . ( is_wp_error( $events ) ? $events->get_error_message() : '' ) );
		foreach ( $events['events'] as $event ) {
			if ( 'physics_roll' === $event['kind'] && 25 === count( $event['physics_rolls'] ) ) { $roll_events[] = $event; }
		}
	} while ( $page <= $events['pages'] );
	$check( 1 === count( $roll_events ), 'Roll history count with more than 20 rolls: ' . count( $roll_events ) );
	$check( ps_pen_paper_valid_physics_roll_event( get_post_meta( $roll_events[0]['id'], '_pspp_event', true ) ),
		'Large roll event did not validate after reading.' );
	$_POST = $original_post;
	$impossible['effects'][0]['bounds'] = array( 'min' => 0, 'max' => 20 );
	$check( true === ps_pen_paper_save_universe_physics_formula( $universe_id, $sourced_id, $impossible, (string) $document['revision'] ),
		'Bounds matching field limits were rejected.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$program = array( 'version' => 2, 'name' => 'Gespeichertes Makro', 'description' => 'Ein Wert.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 3 ) ),
	) );
	$macro_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $program, (string) $document['revision'] );
	$check( is_string( $macro_id ) && wp_is_uuid( $macro_id ), 'V2 macro could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$caller = array( 'version' => 2, 'name' => 'Aufrufer', 'description' => 'Ruft das Makro auf.', 'steps' => array(
		array( 'type' => 'macro', 'id' => $macro_id ),
	) );
	$caller_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $caller, (string) $document['revision'] );
	$check( is_string( $caller_id ) && wp_is_uuid( $caller_id ), 'Live macro reference could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$cycle = $program; $cycle['steps'] = array( array( 'type' => 'macro', 'id' => $caller_id ) );
	$check( is_wp_error( ps_pen_paper_save_universe_physics_program( $universe_id, $macro_id, $cycle, (string) $document['revision'] ) ) &&
		$document === ps_pen_paper_universe_document( $universe_id ), 'Cyclic edit changed the stored programs.' );
	$check( is_wp_error( ps_pen_paper_save_universe_physics_program( $universe_id, $macro_id, $program, '1' ) ), 'Stale V2 edit was accepted.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_save_universe_physics_program( $universe_id, $macro_id, $program, (string) $document['revision'] ) ), 'Unauthorized V2 edit was accepted.' );
	wp_set_current_user( $users['owner'] );
	$program['steps'][0]['operand']['value'] = 7;
	$program['steps'][] = array( 'type' => 'global', 'enabled' => true, 'trigger' => wp_generate_uuid4(), 'priority' => 'before' );
	$check( is_wp_error( ps_pen_paper_save_universe_physics_program( $universe_id, $macro_id, $program, (string) $document['revision'] ) ) &&
		$document === ps_pen_paper_universe_document( $universe_id ), 'Missing global trigger was saved.' );
	$program['steps'][1]['trigger'] = 'a10a0001-0000-4000-8000-000000000001';
	$check( $macro_id === ps_pen_paper_save_universe_physics_program( $universe_id, $macro_id, $program, (string) $document['revision'] ), 'V2 macro update failed.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( $document['physics_programs'][ $macro_id ] === $program, 'Global rule parameter did not persist.' );
	$invalid_trigger_document = $document;
	$invalid_trigger_document['physics_programs'][ $macro_id ]['steps'][1]['trigger'] = wp_generate_uuid4();
	$check( ! ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $invalid_trigger_document, array( 'parent_id' => 0 ), array() ),
		'Import accepted a missing global trigger.' );
	$preview = ps_pen_paper_physics_program_preview( $caller, $document['physics_programs'], array(), array(), array( '6' ), $caller_id );
	$check( ! is_wp_error( $preview ) && 7 === $preview['value'], 'Saved macro did not resolve its live version.' );
	$check( $universe_id === ps_pen_paper_save_universe( $universe_id, array( 'name' => 'Renamed again', 'description' => '' ), (string) $document['revision'] ),
		'Universe edit with V2 programs failed.' );
	$updated_document = ps_pen_paper_universe_document( $universe_id );
	$check( $document['physics_programs'] === $updated_document['physics_programs'], 'Universe edit removed V2 programs.' );
	$document = $updated_document;
	$run_program = array( 'version' => 2, 'name' => 'Verbindliches Makro', 'description' => 'Würfelt und setzt Figurenwerte.', 'steps' => array(
		array( 'type' => 'roll', 'expression' => '2W6', 'mechanic' => 'pool', 'threshold' => 4 ),
		array( 'type' => 'macro', 'id' => $macro_id ),
		array( 'type' => 'roll', 'expression' => 'W6' ),
		array( 'type' => 'limit', 'min' => null, 'max' => 1 ),
		array( 'type' => 'effect', 'target' => 'actor:' . $attribute, 'operator' => 'set' ),
		array( 'type' => 'effect', 'target' => 'target:' . $resource, 'operator' => 'set' ),
		array( 'type' => 'variable', 'name' => 'Letzter Wert' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'variable', 'value' => 'Letzter Wert' ) ),
	) );
	$run_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $run_program, (string) $document['revision'] );
	$check( is_string( $run_id ), 'Executable V2 macro could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$revision = (string) $document['revision']; $epoch = ps_pen_paper_scope_epoch( $universe_id );
	$participants = array( 'actor' => $character, 'target' => $target_character );
	$details = ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $run_id, $run_program, $participants, $epoch, INF, true );
	$check( ! is_wp_error( $details ) && isset( $details['aliases'][ $shared_id ] ),
		'Executable V2 preview failed or omitted the shared character: ' . ( is_wp_error( $details ) ? $details->get_error_message() : '' ) );
	$variable_steps = array_values( array_filter( $details['result']['trace'], static function ( $step ) { return 'variable' === $step['type']; } ) );
	$check( 1 === $details['result']['value'] && 1 === count( $variable_steps ) && 'Letzter Wert' === $variable_steps[0]['name'],
		'The variable was not retained during the character preview.' );
	$program_token = wp_generate_uuid4();
	$program_preview = array( 'user_id' => get_current_user_id(), 'universe_id' => $universe_id, 'expires' => time() + 300,
		'program_id' => $run_id, 'revision' => $revision, 'epoch' => $epoch, 'participants' => $participants, 'details' => $details );
	$check( set_transient( 'pspp_program_preview_' . $program_token, $program_preview, 300 ), 'Executable V2 preview was not stored.' );
	$program_rolls = array_values( array_column( array_filter( $details['result']['trace'], static function ( $step ) { return 'roll' === $step['type']; } ), 'roll' ) );
	$recomputed = ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $run_id, $run_program, $participants, $epoch, INF, true, $program_rolls );
	$check( $details === $recomputed, 'V2 preview was not reproducible.' );
	$receipt_data = array( 'version' => 2, 'id' => $program_token, 'program_id' => $run_id, 'rules' => $details['rules'],
		'bounds' => $details['bounds'], 'result' => $details['result'] );
	$receipt_replay = ps_pen_paper_physics_program_preview( $run_program, $details['result']['macros'], $details['result']['facts'],
		$details['result']['before'], $details['rules']['dice'], $run_id, INF, $program_rolls, null, null, null,
		ps_pen_paper_allowed_dice_mechanics( $details['rules'] ) );
	$check( $details['result'] === $receipt_replay, 'V2 receipt replay failed: ' . ( is_wp_error( $receipt_replay ) ? $receipt_replay->get_error_message() : 'result mismatch' ) );
	$check( ps_pen_paper_valid_program_execution_receipt( $receipt_data ), 'V2 preview receipt did not validate before execution.' );
	$legacy_receipt = $receipt_data;
	$legacy_receipt['rules']['dice_mechanics'] = array( 'pool' );
	$check( ps_pen_paper_valid_program_execution_receipt( $legacy_receipt ), 'Historical implicit sum receipt no longer validates.' );
	$legacy_receipt['result']['program']['steps'][2] = array( 'type' => 'roll', 'expression' => 'W6', 'mechanic' => 'sum', 'threshold' => null );
	$check( ! ps_pen_paper_valid_program_execution_receipt( $legacy_receipt ), 'Historical exception accepted an explicit disallowed sum.' );
	$before_actor = ps_pen_paper_raw_character_state( $character ); $before_target = ps_pen_paper_raw_character_state( $target_character );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $run_program, $participants, INF ) ),
		'Unauthorized V2 execution accepted.' );
	wp_set_current_user( $users['owner'] );
	$forged = $run_program; $forged['steps'][3]['max'] = 2;
	$check( is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $forged, $participants, INF ) ) &&
		$before_actor === ps_pen_paper_raw_character_state( $character ) && $before_target === ps_pen_paper_raw_character_state( $target_character ),
		'Changed V2 program was executed.' );
	$stale = $program_preview; $stale['revision'] = '0';
	$check( set_transient( 'pspp_program_preview_' . $program_token, $stale, 300 ) &&
		is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $run_program, $participants, INF ) ) &&
		set_transient( 'pspp_program_preview_' . $program_token, $program_preview, 300 ), 'Stale V2 revision was accepted.' );
	$alias_before = ps_pen_paper_raw_character_state( $shared_id );
	$alias_changed = $alias_before; $alias_changed['revision']++; $alias_changed['context']['note'] = 'Changed after V2 preview';
	$check( update_post_meta( $shared_id, '_pspp_character', $alias_changed, $alias_before ) &&
		is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $run_program, $participants, INF ) ) &&
		update_post_meta( $shared_id, '_pspp_character', $alias_before, $alias_changed ), 'Changed shared V2 character was accepted.' );
	$fail_second_write = static function ( $result, $object_id, $key ) use ( $target_character ) {
		return $target_character === $object_id && '_pspp_character' === $key ? false : $result;
	};
	add_filter( 'update_post_metadata', $fail_second_write, 10, 3 );
	try { $failed = ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $run_program, $participants, INF ); }
	finally { remove_filter( 'update_post_metadata', $fail_second_write, 10 ); }
	$check( is_wp_error( $failed ) && $before_actor === ps_pen_paper_raw_character_state( $character ) &&
		$before_target === ps_pen_paper_raw_character_state( $target_character ), 'V2 failure did not roll back both characters.' );
	$executed = ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $run_program, $participants, INF );
	$check( true === $executed, 'V2 execution failed: ' . ( is_wp_error( $executed ) ? $executed->get_error_message() : '' ) );
	$after_actor = ps_pen_paper_raw_character_state( $character ); $after_target = ps_pen_paper_raw_character_state( $target_character );
	$resolved_shared = ps_pen_paper_resolve_character_state( ps_pen_paper_get_campaign( $campaign_id ), get_post( $shared_id ), false );
	$check( 1 === $after_actor['active']['values'][ $attribute ] && 1 === $after_target['active']['values'][ $resource ]['current'] &&
		! is_wp_error( $resolved_shared ) && 1 === $resolved_shared['active']['values'][ $resource ]['current'] &&
		$alias_before === ps_pen_paper_raw_character_state( $shared_id ) &&
		is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $run_program, $participants, INF ) ),
		'V2 effects or replay protection failed.' );
	$events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $universe_id ), 1 );
	$check( ! is_wp_error( $events ), 'V2 event history could not be read.' );
	$receipts = array_values( array_filter( $events['events'], static function ( $event ) use ( $program_token ) {
		return 'physics_executed' === $event['kind'] && $program_token === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $receipts ) && $details['result'] === $receipts[0]['physics']['result'] &&
		ps_pen_paper_valid_physics_execution_event( $receipts[0] ), 'V2 receipt did not preserve and validate the preview.' );
	$bad_receipt = $receipts[0]; $bad_receipt['physics']['result']['trace'][0]['roll']['total']++;
	$check( ! ps_pen_paper_valid_physics_execution_event( $bad_receipt ), 'Tampered V2 dice were accepted.' );
	$bad_receipt = $receipts[0]; array_pop( $bad_receipt['physics']['result']['trace'] );
	$check( ! ps_pen_paper_valid_physics_execution_event( $bad_receipt ), 'Truncated V2 trace was accepted.' );
	$bad_receipt = $receipts[0]; $bad_receipt['physics']['bounds'][ 'actor:' . $attribute ]['max']++;
	$check( ! ps_pen_paper_valid_physics_execution_event( $bad_receipt ), 'Tampered V2 field bounds were accepted.' );
	ob_start(); ps_pen_paper_render_event_details( $receipts[0] ); $receipt_html = ob_get_clean();
	$check( false !== strpos( $receipt_html, 'Verbindliches Makro' ), 'V2 receipt did not render.' );
	delete_transient( 'pspp_program_preview_' . $program_token ); $program_token = '';
	$check( false !== ini_set( 'memory_limit', '512M' ), 'Could not configure a memory limit for REST execution.' );
	$rest_call = static function ( $input ) use ( $universe_id ) {
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/universes/' . $universe_id . '/program-execution' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $input ) );
		return rest_do_request( $request );
	};
	$rest_input = array( 'operation' => 'prepare', 'program_id' => $run_id, 'program' => $run_program,
		'revision' => $revision, 'epoch' => $epoch, 'participants' => $participants, 'result_type' => 'number' );
	wp_set_current_user( $users['other'] );
	$check( 403 === $rest_call( $rest_input )->get_status(), 'Unauthorized user prepared a program through REST.' );
	wp_set_current_user( $users['owner'] );
	$invalid_input = $rest_input; $invalid_input['program']['steps'][3]['max'] = 2;
	$check( 409 === $rest_call( $invalid_input )->get_status(), 'REST accepted an unsaved program.' );
	$invalid_input = $rest_input; $invalid_input['epoch'] = wp_generate_uuid4();
	$check( 409 === $rest_call( $invalid_input )->get_status(), 'REST accepted a replaced universe epoch.' );
	$invalid_input = $rest_input; $invalid_input['result_type'] = null;
	$check( 400 === $rest_call( $invalid_input )->get_status(), 'REST accepted an invalid result requirement.' );
	$before_rest = ps_pen_paper_raw_character_state( $character );
	$invalid_input = $rest_input; $invalid_input['result_type'] = 'text';
	$invalid_result = $rest_call( $invalid_input );
	$check( 400 === $invalid_result->get_status() && 'root/8' === ( $invalid_result->get_data()['data']['path'] ?? null ) &&
		$before_rest === ps_pen_paper_raw_character_state( $character ), 'REST accepted an incompatible final result.' );
	$prepared_rest = $rest_call( $rest_input );
	$program_token = $prepared_rest->get_data()['token'] ?? '';
	$check( 200 === $prepared_rest->get_status() && isset( $prepared_rest->get_data()['token'], $prepared_rest->get_data()['result']['trace'] ) &&
		$before_rest === ps_pen_paper_raw_character_state( $character ),
		'REST preparation failed or changed a character: ' . wp_json_encode( $prepared_rest->get_data() ) );
	$typed_result = $prepared_rest->get_data()['result'];
	$typed_result['value'] = false;
	$check( true === ps_pen_paper_validate_program_result_type( $typed_result, 'boolean' ) &&
		is_wp_error( ps_pen_paper_validate_program_result_type( $typed_result, 'number' ) ), 'Boolean results were confused with numbers.' );
	$typed_result['value'] = 'Sumpf';
	$check( true === ps_pen_paper_validate_program_result_type( $typed_result, 'text' ) &&
		is_wp_error( ps_pen_paper_validate_program_result_type( $typed_result, 'boolean' ) ), 'Text or tag results were not type-checked.' );
	$typed_result['value'] = null;
	$check( is_wp_error( ps_pen_paper_validate_program_result_type( $typed_result, 'text' ) ),
		'A missing result was accepted as text.' );
	$check( is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $run_program, $participants, INF, wp_generate_uuid4(), 'number' ) ),
		'A prepared program was accepted with a different program identifier.' );
	$rest_input['operation'] = 'execute'; $rest_input['token'] = $program_token;
	$invalid_input = $rest_input; $invalid_input['result_type'] = 'any';
	$check( 409 === $rest_call( $invalid_input )->get_status(), 'REST accepted a changed result requirement.' );
	$invalid_input = $rest_input; $invalid_input['participants']['target'] = 0;
	$check( 409 === $rest_call( $invalid_input )->get_status() && $before_rest === ps_pen_paper_raw_character_state( $character ),
		'REST executed a preview with changed participants.' );
	$executed_rest = $rest_call( $rest_input );
	$check( 200 === $executed_rest->get_status() && array( 'executed' => true ) === $executed_rest->get_data() &&
		ps_pen_paper_raw_character_state( $character )['revision'] === $before_rest['revision'] + 1 &&
		409 === $rest_call( $rest_input )->get_status(), 'REST execution failed or allowed a repeated execution.' );
	$rest_events = ps_pen_paper_get_events( $universe, 1 );
	$rest_receipts = is_wp_error( $rest_events ) ? array() : array_values( array_filter( $rest_events['events'], static function ( $event ) use ( $program_token ) {
		return 'physics_executed' === $event['kind'] && $program_token === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $rest_receipts ) && ps_pen_paper_valid_physics_execution_event( $rest_receipts[0] ),
		'REST execution did not preserve a replayable receipt.' );
	delete_transient( 'pspp_program_preview_' . $program_token ); $program_token = '';
	ini_set( 'memory_limit', $original_memory_limit );
	$program['steps'][0]['operand']['value'] = 8;
	$check( $macro_id === ps_pen_paper_save_universe_physics_program( $universe_id, $macro_id, $program, (string) $document['revision'] ) &&
		ps_pen_paper_valid_physics_execution_event( $receipts[0] ) &&
		7 === $receipts[0]['physics']['result']['macros'][ $macro_id ]['steps'][0]['operand']['value'],
		'Changing a live macro invalidated its historical V2 receipt.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$event_program = array( 'version' => 2, 'name' => 'Manuelles Ereignis', 'description' => 'Fragt das Ereignis ab.', 'steps' => array(
		array( 'type' => 'event', 'source' => 'event', 'key' => '' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 0 ) ),
		array( 'type' => 'effect', 'target' => 'actor:' . $attribute, 'operator' => 'add' ),
	) );
	$event_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $event_program, (string) $document['revision'] );
	$check( is_string( $event_id ), 'Event-value macro could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$event_details = ps_pen_paper_physics_program_character_preview( $universe_id, (string) $document['revision'], $event_id,
		$event_program, array( 'actor' => $character, 'target' => 0 ), ps_pen_paper_scope_epoch( $universe_id ), INF, true );
	$check( ! is_wp_error( $event_details ) && array() === $event_details['sequence']['global_runs'] &&
		'program_execution' === $event_details['result']['trace'][0]['value'], 'Manual event was not available without global rules.' );
	$event_receipt = array( 'version' => 3, 'id' => wp_generate_uuid4(), 'program_id' => $event_id, 'rules' => $event_details['rules'],
		'bounds' => $event_details['bounds'], 'result' => $event_details['result'], 'programs' => $event_details['programs'],
		'triggers' => $event_details['triggers'], 'sequence' => $event_details['sequence'] );
	$check( ps_pen_paper_valid_program_sequence_receipt( $event_receipt ), 'Event value without global rules could not be replayed.' );
	$legacy_program = $event_program;
	array_unshift( $legacy_program['steps'], array( 'type' => 'roll', 'expression' => 'W6' ) );
	$legacy_id = wp_generate_uuid4();
	$legacy_programs = array( $legacy_id => $legacy_program );
	$legacy_sequence = ps_pen_paper_physics_program_event_preview( $legacy_program, $legacy_programs, $event_details['triggers'],
		$event_details['sequence']['event_tags'], $event_details['sequence']['event'], array(), $event_details['result']['before'],
		$event_details['rules']['dice'], $legacy_id, INF, null, array( 'sum' ) );
	$check( ! is_wp_error( $legacy_sequence ), 'Historical event fixture failed.' );
	$legacy_event_receipt = array( 'version' => 3, 'id' => wp_generate_uuid4(), 'program_id' => $legacy_id, 'rules' => $event_details['rules'],
		'bounds' => $event_details['bounds'], 'result' => $legacy_sequence['result'], 'programs' => $legacy_programs,
		'triggers' => $event_details['triggers'], 'sequence' => $legacy_sequence );
	$legacy_event_receipt['rules']['dice_mechanics'] = array( 'pool' );
	$check( ps_pen_paper_valid_program_sequence_receipt( $legacy_event_receipt ), 'Historical implicit sum sequence no longer validates.' );
	$legacy_event_receipt['sequence']['result']['trace'][0]['roll']['total']++;
	$legacy_event_receipt['result'] = $legacy_event_receipt['sequence']['result'];
	$check( ! ps_pen_paper_valid_program_sequence_receipt( $legacy_event_receipt ), 'Historical exception accepted a tampered roll.' );
	$bad_event_receipt = $event_receipt; $bad_event_receipt['sequence']['event']['event'] = 'item_use';
	$check( ! ps_pen_paper_valid_program_sequence_receipt( $bad_event_receipt ), 'Changed manual event was accepted in receipt.' );
	$manual_global = array( 'version' => 2, 'name' => 'Global vor Makro', 'description' => 'Setzt einen Figurenwert zuerst.', 'steps' => array(
		array( 'type' => 'global', 'enabled' => true, 'trigger' => 'b2000001-0000-4000-8000-000000000001', 'priority' => 'protect' ),
		array( 'type' => 'roll', 'expression' => 'W6' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
		array( 'type' => 'effect', 'target' => 'target:' . $resource, 'operator' => 'set' ),
	) );
	$manual_global_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $manual_global, (string) $document['revision'] );
	$check( is_string( $manual_global_id ), 'Manual global rule could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$manual_local = array( 'version' => 2, 'name' => 'Makro nach Global', 'description' => 'Erhöht den vorbereiteten Wert.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
		array( 'type' => 'effect', 'target' => 'target:' . $resource, 'operator' => 'add' ),
	) );
	$manual_local_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $manual_local, (string) $document['revision'] );
	$check( is_string( $manual_local_id ), 'Local manual macro could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$revision = (string) $document['revision']; $epoch = ps_pen_paper_scope_epoch( $universe_id );
	$manual_participants = array( 'actor' => $character, 'target' => $target_character );
	$before_manual = ps_pen_paper_raw_character_state( $target_character );
	$conflict = ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $manual_local_id,
		$manual_local, $manual_participants, $epoch, INF, true );
	$check( is_wp_error( $conflict ) && false !== strpos( $conflict->get_error_message(), 'Kritischer Konflikt' ) &&
		$before_manual === ps_pen_paper_raw_character_state( $target_character ), 'Protected global value did not block a conflicting manual execution.' );
	$manual_global['steps'][0]['priority'] = 'before';
	$check( $manual_global_id === ps_pen_paper_save_universe_physics_program( $universe_id, $manual_global_id, $manual_global, $revision ),
		'Manual global priority could not be changed.' );
	$document = ps_pen_paper_universe_document( $universe_id ); $revision = (string) $document['revision'];
	$manual_details = ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $manual_local_id,
		$manual_local, $manual_participants, $epoch, INF, true );
	$check( ! is_wp_error( $manual_details ) && 1 === count( $manual_details['sequence']['global_runs'] ) &&
		3 === $manual_details['result']['state'][ 'target:' . $resource ] && isset( $manual_details['aliases'][ $shared_id ] ),
		'Manual global rule did not run before the local program: ' . ( is_wp_error( $manual_details ) ? $manual_details->get_error_message() : '' ) );
	$program_token = wp_generate_uuid4();
	$manual_preview = array( 'user_id' => get_current_user_id(), 'universe_id' => $universe_id, 'expires' => time() + 300,
		'program_id' => $manual_local_id, 'revision' => $revision, 'epoch' => $epoch, 'participants' => $manual_participants, 'details' => $manual_details );
	$check( set_transient( 'pspp_program_preview_' . $program_token, $manual_preview, 300 ), 'Manual global preview was not stored.' );
	$tampered_preview = $manual_preview; $tampered_preview['details']['sequence']['global_runs'][0]['result']['trace'][1]['roll']['total']++;
	$check( set_transient( 'pspp_program_preview_' . $program_token, $tampered_preview, 300 ) &&
		is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $manual_local, $manual_participants, INF ) ) &&
		$before_manual === ps_pen_paper_raw_character_state( $target_character ) &&
		set_transient( 'pspp_program_preview_' . $program_token, $manual_preview, 300 ), 'Tampered global preview was executed.' );
	$fail_manual_write = static function ( $result, $object_id, $key ) use ( $target_character ) {
		return $target_character === $object_id && '_pspp_character' === $key ? false : $result;
	};
	add_filter( 'update_post_metadata', $fail_manual_write, 10, 3 );
	try { $failed = ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $manual_local, $manual_participants, INF ); }
	finally { remove_filter( 'update_post_metadata', $fail_manual_write, 10 ); }
	$check( is_wp_error( $failed ) && $before_manual === ps_pen_paper_raw_character_state( $target_character ), 'Global sequence did not roll back.' );
	$executed = ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $manual_local, $manual_participants, INF );
	$shared_after = ps_pen_paper_resolve_character_state( ps_pen_paper_get_campaign( $campaign_id ), get_post( $shared_id ), false );
	$check( true === $executed && 3 === ps_pen_paper_raw_character_state( $target_character )['active']['values'][ $resource ]['current'] &&
		! is_wp_error( $shared_after ) && 3 === $shared_after['active']['values'][ $resource ]['current'] &&
		is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $manual_local, $manual_participants, INF ) ),
		'Global manual sequence did not execute atomically or was repeated.' );
	$events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $universe_id ), 1 );
	$manual_receipts = is_wp_error( $events ) ? array() : array_values( array_filter( $events['events'], static function ( $event ) use ( $program_token ) {
		return 'physics_executed' === $event['kind'] && $program_token === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $manual_receipts ) && 3 === $manual_receipts[0]['physics']['version'] &&
		ps_pen_paper_valid_physics_execution_event( $manual_receipts[0] ), 'Global sequence receipt did not validate.' );
	$bad_global = $manual_receipts[0]; $bad_global['physics']['sequence']['global_runs'][0]['result']['trace'][1]['roll']['total']++;
	$check( ! ps_pen_paper_valid_physics_execution_event( $bad_global ), 'Tampered global receipt was accepted.' );
	ob_start(); ps_pen_paper_render_event_details( $manual_receipts[0] ); $manual_html = ob_get_clean();
	$check( false !== strpos( $manual_html, 'Global vor Makro' ) && false !== strpos( $manual_html, 'Makro nach Global' ),
		'Global and local macro traces were not rendered.' );
	delete_transient( 'pspp_program_preview_' . $program_token ); $program_token = '';
	$manual_global['steps'][2]['operand']['value'] = 4;
	$check( $manual_global_id === ps_pen_paper_save_universe_physics_program( $universe_id, $manual_global_id, $manual_global, $revision ) &&
		ps_pen_paper_valid_physics_execution_event( $manual_receipts[0] ), 'A later global edit invalidated a historical receipt.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$source_index = ps_pen_paper_physics_source_index( $universe_id );
	$item_tag = $source_index['items'][ $item ]['entry_tag']; $npc_tag = $source_index['npcs'][ $npc_id ]['entry_tag'];
	$item_key = 'item:' . $item_tag . ':property:Waffenwert'; $npc_key = 'npc:' . $npc_tag . ':value:Mut';
	$source_program = array( 'version' => 2, 'name' => 'Echte Katalogquellen', 'description' => 'Kombiniert Gegenstand und Bestiarium.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => $item_key ) ),
		array( 'type' => 'math', 'operator' => 'add', 'operand' => array( 'type' => 'source', 'value' => $npc_key ), 'rounding' => 'nearest' ),
		array( 'type' => 'limit', 'min' => null, 'max' => 5 ),
		array( 'type' => 'effect', 'target' => 'target:' . $resource, 'operator' => 'set' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => $npc_level_key ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => $npc_property_key ) ),
	) );
	$source_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $source_program, (string) $document['revision'] );
	$check( is_string( $source_id ), 'Catalogue-sourced macro could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id ); $source_revision = (string) $document['revision'];
	$source_epoch = ps_pen_paper_scope_epoch( $universe_id );
	$source_conflict = $source_program; array_splice( $source_conflict['steps'], 2, 1 );
	$conflict = ps_pen_paper_physics_program_character_preview( $universe_id, $source_revision, '', $source_conflict,
		$manual_participants, $source_epoch, INF );
	$check( is_wp_error( $conflict ) && 'resource_limit_conflict' === $conflict->get_error_code() &&
		false !== strpos( $conflict->get_error_message(), 'verbundenen Kampagnenbogen' ),
		'Preview did not expose a shared-character limit conflict.' );
	$source_details = ps_pen_paper_physics_program_character_preview( $universe_id, $source_revision, $source_id,
		$source_program, $manual_participants, $source_epoch, INF, true );
	$check( ! is_wp_error( $source_details ) && 4 === $source_details['result']['facts'][ $item_key ] &&
		14 === $source_details['result']['facts'][ $npc_key ] && 18 === $source_details['result']['trace'][1]['value'] &&
		4 === $source_details['result']['facts'][ $npc_level_key ] && 'Wache' === $source_details['result']['facts'][ $npc_property_key ] &&
		5 === $source_details['result']['state'][ 'target:' . $resource ],
		'V2 preview did not resolve real tagged catalogue values: ' . ( is_wp_error( $source_details ) ? $source_details->get_error_message() : '' ) );
	$program_token = wp_generate_uuid4();
	$source_preview = array( 'user_id' => get_current_user_id(), 'universe_id' => $universe_id, 'expires' => time() + 300,
		'program_id' => $source_id, 'revision' => $source_revision, 'epoch' => $source_epoch, 'participants' => $manual_participants, 'details' => $source_details );
	$check( set_transient( 'pspp_program_preview_' . $program_token, $source_preview, 300 ), 'Catalogue preview was not stored.' );
	$item_input = array( 'name' => 'Physics tool', 'description' => '', 'kind' => 'tool', 'rarity' => 'normal',
		'binding' => 'bound', 'tags' => 'avatar', 'properties' => 'Waffenwert | 5', 'bonuses' => array( $attribute => '2' ) );
	$before_source = ps_pen_paper_raw_character_state( $target_character );
	$check( $item === ps_pen_paper_save_item( $universe, $item, $item_input, '1' ) &&
		is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $source_program, $manual_participants, INF ) ) &&
		$before_source === ps_pen_paper_raw_character_state( $target_character ), 'Changed catalogue source was executed.' );
	$source_details = ps_pen_paper_physics_program_character_preview( $universe_id, $source_revision, $source_id,
		$source_program, $manual_participants, $source_epoch, INF, true );
	$check( ! is_wp_error( $source_details ) && 19 === $source_details['result']['trace'][1]['value'] &&
		5 === $source_details['result']['state'][ 'target:' . $resource ],
		'Updated catalogue source was not used.' );
	$source_preview['details'] = $source_details;
	$check( set_transient( 'pspp_program_preview_' . $program_token, $source_preview, 300 ), 'Updated catalogue preview was not stored.' );
	$source_execution = ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $source_program, $manual_participants, INF );
	$check( true === $source_execution, 'Catalogue-sourced execution failed: ' . ( is_wp_error( $source_execution ) ? $source_execution->get_error_code() . ': ' . $source_execution->get_error_message() : var_export( $source_execution, true ) ) );
	$check(
		5 === ps_pen_paper_raw_character_state( $target_character )['active']['values'][ $resource ]['current'] &&
		is_wp_error( ps_pen_paper_execute_program_character_preview( $universe_id, $program_token, $source_program, $manual_participants, INF ) ),
		'Catalogue-sourced execution did not update the character or was repeated.' );
	$events = ps_pen_paper_get_events( $universe, 1 );
	$source_receipts = is_wp_error( $events ) ? array() : array_values( array_filter( $events['events'], static function ( $event ) use ( $program_token ) {
		return 'physics_executed' === $event['kind'] && $program_token === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $source_receipts ) && 4 === $source_receipts[0]['physics']['version'] &&
		ps_pen_paper_valid_physics_execution_event( $source_receipts[0] ), 'Catalogue receipt did not validate.' );
	$bad_source = $source_receipts[0]; $bad_source['physics']['catalogue_sources']['items'][ $item_tag ]['properties']['Waffenwert'] = '9';
	$check( ! ps_pen_paper_valid_physics_execution_event( $bad_source ), 'Tampered catalogue source was accepted.' );
	$npc_input['level'] = '5';
	$check( $npc_id === ps_pen_paper_save_npc( $universe, $npc_id, $npc_input, '2' ) &&
		ps_pen_paper_valid_physics_execution_event( $source_receipts[0] ), 'Historical source receipt changed after a bestiary edit.' );
	$missing = $source_program; $missing['steps'][0]['operand']['value'] = 'item:' . wp_generate_uuid4() . ':property:Waffenwert';
	$check( is_wp_error( ps_pen_paper_physics_program_character_preview( $universe_id, $source_revision, '', $missing,
		$manual_participants, $source_epoch, INF ) ), 'Missing catalogue source was accepted.' );
	delete_transient( 'pspp_program_preview_' . $program_token ); $program_token = '';
	$invalid_document = $document; $invalid_document['physics_programs'][ $macro_id ] = $cycle;
	$check( ! ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $invalid_document, array( 'parent_id' => 0 ), array() ),
		'Import accepted cyclic V2 programs.' );
	$first_macro = array( 'version' => 2, 'name' => 'Betrag setzen', 'description' => 'Speichert einen Wert.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 10 ) ), array( 'type' => 'variable', 'name' => 'Betrag' ),
	) );
	$second_macro = array( 'version' => 2, 'name' => 'Betrag erhöhen', 'description' => 'Verwendet den gespeicherten Wert.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'variable', 'value' => 'Betrag' ) ),
		array( 'type' => 'math', 'operator' => 'add', 'operand' => array( 'type' => 'literal', 'value' => 5 ), 'rounding' => 'nearest' ),
	) );
	$document = ps_pen_paper_universe_document( $universe_id );
	$first_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $first_macro, (string) $document['revision'] );
	$document = ps_pen_paper_universe_document( $universe_id );
	$second_id = ps_pen_paper_save_universe_physics_program( $universe_id, '', $second_macro, (string) $document['revision'] );
	$check( is_string( $first_id ) && is_string( $second_id ), 'Container macro fixtures could not be saved.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$rule_call = static function ( $input ) use ( $universe_id ) {
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/universes/' . $universe_id . '/rule-containers' );
		$request->set_header( 'Content-Type', 'application/json' ); $request->set_body( wp_json_encode( $input ) );
		return rest_do_request( $request );
	};
	$container = array( 'version' => 1, 'name' => 'Rechenkette', 'description' => 'Berechnet einen Betrag.',
		'macros' => array( $first_id, $second_id ), 'result_type' => 'number' );
	$rule_request = array( 'operation' => 'save', 'rule_id' => '', 'revision' => (string) $document['revision'],
		'epoch' => ps_pen_paper_scope_epoch( $universe_id ), 'container' => $container );
	wp_set_current_user( $users['other'] );
	$check( 403 === $rule_call( $rule_request )->get_status(), 'Unauthorized rule save was accepted.' );
	wp_set_current_user( $users['owner'] );
	$bad_rule = $rule_request; $bad_rule['container']['macros'][] = wp_generate_uuid4();
	$check( 400 === $rule_call( $bad_rule )->get_status(), 'A missing container macro was accepted.' );
	$saved_rule = $rule_call( $rule_request );
	$check( 200 === $saved_rule->get_status() && wp_is_uuid( $saved_rule->get_data()['id'] ?? '' ), 'Rule container was not saved.' );
	$rule_id = $saved_rule->get_data()['id'];
	$check( 409 === $rule_call( $rule_request )->get_status(), 'A stale rule save was accepted.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( $container === $document['physics_rule_containers'][ $rule_id ] &&
		$universe_id === ps_pen_paper_save_universe( $universe_id, array( 'name' => $document['name'], 'description' => $document['description'] ), (string) $document['revision'] ),
		'Universe save did not preserve the rule container.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$rule_request = array( 'operation' => 'preview', 'rule_id' => $rule_id, 'revision' => (string) $document['revision'],
		'epoch' => ps_pen_paper_scope_epoch( $universe_id ), 'context' => array( 'facts' => array(), 'state' => array() ) );
	$check( false !== ini_set( 'memory_limit', '512M' ), 'Could not configure a memory limit for the rule preview.' );
	$rule_preview = $rule_call( $rule_request );
	$rule_data = $rule_preview->get_data(); $rule_trace = $rule_data['trace'] ?? array(); $last_rule_step = end( $rule_trace );
	$check( 200 === $rule_preview->get_status() && 15 === ( $rule_data['value'] ?? null ) &&
		'root/2/macro/2' === ( $last_rule_step['path'] ?? null ),
		'The rule did not run its macros in order with shared variables.' );
	$outer = array( 'version' => 2, 'name' => 'Verschachtelter Ablauf', 'description' => 'Berechnet ein Makroergebnis weiter.', 'steps' => array(
		array( 'type' => 'macro', 'id' => $first_id ),
		array( 'type' => 'math', 'operator' => 'add', 'operand' => array( 'type' => 'literal', 'value' => 5 ), 'rounding' => 'nearest' ),
		array( 'type' => 'condition', 'operator' => 'gte', 'operand' => array( 'type' => 'literal', 'value' => 15 ),
			'then' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 42 ) ) ),
			'else' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 0 ) ) ) ),
	) );
	$outer_result = ps_pen_paper_physics_program_preview( $outer, $document['physics_programs'], array(), array(), $rules['dice'] );
	$check( ! is_wp_error( $outer_result ) && 42 === $outer_result['value'] &&
		15 === $outer_result['trace'][3]['value'] && true === $outer_result['trace'][4]['matched'],
		'An embedded macro result was not passed through calculation and condition.' );
	$wrong_type = $container; $wrong_type['result_type'] = 'text';
	$error = ps_pen_paper_preview_physics_rule_container( $wrong_type, $document['physics_programs'],
		array(), array(), $rules['dice'], INF, ps_pen_paper_allowed_dice_mechanics( $rules ) );
	$check( is_wp_error( $error ) && 'root/2/macro/2' === $error->get_error_data()['path'],
		'The container accepted an incompatible final result without identifying the last step.' );
	$rule_edit = array( 'operation' => 'save', 'rule_id' => $rule_id, 'revision' => (string) $document['revision'],
		'epoch' => ps_pen_paper_scope_epoch( $universe_id ), 'container' => $wrong_type );
	$check( 200 === $rule_call( $rule_edit )->get_status(), 'An existing container could not be edited.' );
	$document = ps_pen_paper_universe_document( $universe_id ); $rule_request['revision'] = (string) $document['revision'];
	$wrong_preview = $rule_call( $rule_request );
	$check( 400 === $wrong_preview->get_status() && 'root/2/macro/2' === ( $wrong_preview->get_data()['data']['path'] ?? null ),
		'The rule preview API did not report the incompatible final result.' );
	$rule_edit['revision'] = (string) $document['revision']; $rule_edit['container'] = $container;
	$check( 200 === $rule_call( $rule_edit )->get_status(), 'The edited container could not be restored.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$empty_id = wp_generate_uuid4();
	$empty_program = array( 'version' => 2, 'name' => 'Leer', 'description' => 'Ohne Ergebnis.', 'steps' => array() );
	$empty_container = $container; $empty_container['macros'] = array( $empty_id ); $empty_container['result_type'] = 'any';
	$check( is_wp_error( ps_pen_paper_preview_physics_rule_container( $empty_container, array( $empty_id => $empty_program ),
		array(), array(), $rules['dice'], INF, ps_pen_paper_allowed_dice_mechanics( $rules ) ) ),
		'A container without a result or effect was accepted.' );
	$invalid_document = $document; unset( $invalid_document['physics_programs'][ $first_id ] );
	$check( ! ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $invalid_document, array( 'parent_id' => 0 ), array() ),
		'Import accepted a missing container macro.' );
	$chapter = ps_pen_paper_save_universe_chapter( $universe_id, '', 'Tagprobe', '123, Insel', (string) $document['revision'] );
	$index = ps_pen_paper_physics_source_index( $universe_id );
	$check( ! is_wp_error( $chapter ) && ! is_wp_error( $index ) && in_array( '123', $index['chapter_tags'], true ) &&
		in_array( 'Insel', $index['chapter_tags'], true ), 'Chapter tags were not available as named editor values.' );
	$currency_saved = ps_pen_paper_save_currency( $universe, array( 'name' => 'Taler', 'symbol' => 'T', 'wallet_mode' => 'universe' ), '0' );
	$index = ps_pen_paper_physics_source_index( $universe_id ); $currency = ps_pen_paper_currency_document( $universe_id );
	$check( true === $currency_saved && ! is_wp_error( $index ) && ! is_wp_error( $currency ) &&
		array( 'id' => $currency['currency_id'], 'name' => 'Taler', 'symbol' => 'T' ) === $index['currency'],
		'Configured currency was not made available to the editor.' );
	$check( update_post_meta( $universe_id, '_pspp_currency', 'invalid', $currency ), 'Corrupt currency fixture could not be prepared.' );
	$index = ps_pen_paper_physics_source_index( $universe_id );
	$check( is_wp_error( $index ) && 'invalid_currency' === $index->get_error_code(),
		'The editor source index did not report corrupt currency settings.' );
	$check( update_post_meta( $universe_id, '_pspp_currency', wp_slash( $currency ), 'invalid' ), 'Currency fixture could not be restored.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	ini_set( 'memory_limit', $original_memory_limit );
	$bulk = $document;
	while ( count( $bulk['physics_formulas'] ) < 250 ) {
		$bulk_formula = $formula;
		$bulk_formula['name'] = 'Mengenprüfung ' . count( $bulk['physics_formulas'] );
		$bulk['physics_formulas'][ wp_generate_uuid4() ] = $bulk_formula;
	}
	$bulk['revision']++;
	$check( update_post_meta( $universe_id, '_pspp_universe', wp_slash( $bulk ), $document ),
		'Large-rule fixture could not be prepared.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( ! is_wp_error( $document ) && 250 === count( $document['physics_formulas'] ) &&
		true === ps_pen_paper_save_universe_physics_formula( $universe_id, '', $formula, (string) $document['revision'] ),
		'Saving beyond 250 rules failed.' );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( ! is_wp_error( $document ) && 251 === count( $document['physics_formulas'] ), 'Large rule collection did not persist.' );
	ob_start(); ps_pen_paper_render_universe_physics( $universe, 0, $document ); $bulk_html = ob_get_clean();
	$dom = new DOMDocument(); $previous_errors = libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $bulk_html );
	libxml_clear_errors(); libxml_use_internal_errors( $previous_errors );
	$xpath = new DOMXPath( $dom );
	$check( 251 === $xpath->query( '//*[@data-physics-rule]' )->length, 'Large rule collection was not rendered.' );
	$archive = ps_pen_paper_export_campaign( $campaign_id, 'complete' );
	$json = is_wp_error( $archive ) ? '' : wp_json_encode( $archive, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	$parsed = ps_pen_paper_parse_import( $json );
	$check( ! is_wp_error( $parsed ), 'Large rule collection could not be exported and parsed: ' . ( is_wp_error( $parsed ) ? $parsed->get_error_message() : '' ) );
	$token = ps_pen_paper_create_import_preview( $json );
	$check( is_string( $token ), 'Large collection import preview failed.' );
	$options = array( 'operation' => 'copy', 'target_id' => 0, 'universe_mode' => 'copy', 'universe_id' => 0, 'users' => array(), 'bases' => array() );
	foreach ( $parsed['users'] as $user_id => $required ) { $options['users'][ $user_id ] = $users['owner']; }
	$stored = ps_pen_paper_get_import_preview( $token );
	$check( ! is_wp_error( $stored ), 'Large collection import preview disappeared.' );
	$stored['options'] = $options;
	$check( set_transient( ps_pen_paper_import_preview_key( $token ), $stored, $stored['expires'] - time() ), 'Large collection import configuration failed.' );
	$plan = ps_pen_paper_import_configuration( $parsed, $options );
	$check( ! is_wp_error( $plan ) && ! $plan['conflicts'], 'Large collection import plan failed.' );
	$restored = ps_pen_paper_restore_campaign( $token, ps_pen_paper_restore_fingerprint( $parsed, $options, $plan ), false, 'private' );
	$check( ! is_wp_error( $restored ), 'Large collection restore failed.' );
	$large_copy_campaign = $restored['campaign_id'];
	$large_copy_universe = ps_pen_paper_get_universe_link( $large_copy_campaign )['universe_id'];
	$large_copy_document = ps_pen_paper_universe_document( $large_copy_universe );
	$check( ! is_wp_error( $large_copy_document ) && $document['physics_formulas'] === $large_copy_document['physics_formulas'],
		'Large collection changed during restoration.' );
	$check( $document['physics_programs'] === $large_copy_document['physics_programs'], 'V2 programs changed during restoration.' );
	$check( $document['physics_rule_containers'] === $large_copy_document['physics_rule_containers'], 'Rule containers changed during restoration.' );
	$copied_receipts = array(); $copied_global_receipts = array(); $copied_source_receipts = array(); $page = 1;
	do {
		$copy_events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $large_copy_universe ), $page++ );
		$check( ! is_wp_error( $copy_events ), 'Restored V2 history could not be read.' );
		foreach ( $copy_events['events'] as $event ) {
			if ( 'physics_executed' === $event['kind'] && 2 === ( $event['physics']['version'] ?? null ) ) { $copied_receipts[] = $event; }
			if ( 'physics_executed' === $event['kind'] && 3 === ( $event['physics']['version'] ?? null ) ) { $copied_global_receipts[] = $event; }
			if ( 'physics_executed' === $event['kind'] && 4 === ( $event['physics']['version'] ?? null ) ) { $copied_source_receipts[] = $event; }
		}
	} while ( $page <= $copy_events['pages'] );
	$copied_original = array_values( array_filter( $copied_receipts, static function ( $event ) use ( $receipts ) {
		return $event['physics']['id'] === $receipts[0]['physics']['id'];
	} ) );
	$copied_rest = array_values( array_filter( $copied_receipts, static function ( $event ) use ( $rest_receipts ) {
		return $event['physics']['id'] === $rest_receipts[0]['physics']['id'];
	} ) );
	$check( 2 === count( $copied_receipts ) && 1 === count( $copied_original ) && 1 === count( $copied_rest ) &&
		$receipts[0]['physics'] === $copied_original[0]['physics'] && $rest_receipts[0]['physics'] === $copied_rest[0]['physics'] &&
		$large_copy_universe === $copied_original[0]['object_id'] && $large_copy_universe === $copied_rest[0]['object_id'] &&
		ps_pen_paper_valid_physics_execution_event( $copied_rest[0] ), 'V2 receipt changed or disappeared during restoration.' );
	$check( 1 === count( $copied_global_receipts ) && $manual_receipts[0]['physics'] === $copied_global_receipts[0]['physics'] &&
		$large_copy_universe === $copied_global_receipts[0]['object_id'] && ps_pen_paper_valid_physics_execution_event( $copied_global_receipts[0] ),
		'Global sequence receipt changed or disappeared during restoration.' );
	$check( 1 === count( $copied_source_receipts ) && $source_receipts[0]['physics'] === $copied_source_receipts[0]['physics'] &&
		ps_pen_paper_valid_physics_execution_event( $copied_source_receipts[0] ), 'Catalogue source receipt changed during restoration.' );
} finally {
	ini_set( 'memory_limit', $original_memory_limit );
	wp_set_current_user( $original_user );
	if ( is_string( $action_token ) && '' !== $action_token ) { delete_transient( 'pspp_physics_preview_' . $action_token ); }
	if ( is_string( $limit_token ) && '' !== $limit_token ) { delete_transient( 'pspp_physics_preview_' . $limit_token ); }
	if ( is_string( $program_token ) && '' !== $program_token ) { delete_transient( 'pspp_program_preview_' . $program_token ); }
	if ( is_string( $token ) && '' !== $token ) { delete_transient( ps_pen_paper_import_preview_key( $token ) ); }
	foreach ( array( $play_fixture_id, $campaign_id, $copied_campaign, $large_copy_campaign, $universe_id, $copied_universe, $large_copy_universe ) as $root ) {
		if ( ! is_int( $root ) || $root < 1 ) { continue; }
		$children = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_parent=%d AND post_type LIKE %s", $root, $wpdb->esc_like( 'pspp_' ) . '%' ) );
		foreach ( $children as $child ) { wp_delete_post( (int) $child, true ); }
		wp_delete_post( $root, true );
	}
	foreach ( $users as $id ) { is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id ); }
}
WP_CLI::success( 'Universe physics draft storage, authorization, conflicts and complete export/restore passed.' );
