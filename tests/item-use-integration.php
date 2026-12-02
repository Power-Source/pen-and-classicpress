<?php
/** Run serially with WP-CLI --skip-plugins --skip-themes on the development site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once dirname( __DIR__ ) . '/includes/item-use.php';
require_once dirname( __DIR__ ) . '/includes/item-use-ui.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( ! defined( 'CPC_CORE_PLUGINS' ) ) { define( 'CPC_CORE_PLUGINS', 'core-profile,core-activity' ); }
require_once dirname( __DIR__, 2 ) . '/ps-community/activity/cpc_profile_tabs.php';
foreach ( array( 'campaign', 'universe', 'character', 'item', 'roll', 'event' ) as $type ) { call_user_func( 'ps_pen_paper_register_' . $type . '_type' ); }
$original_user = get_current_user_id();
$users = array();
$campaign_id = 0;
$world_id = 0;
$check = function ( $condition, $message, $result = null ) {
	if ( ! $condition ) { throw new RuntimeException( $message . ( is_wp_error( $result ) ? ' ' . $result->get_error_code() . ': ' . $result->get_error_message() : '' ) ); }
};
$fixture_success = function ( $result, $message ) use ( $check ) { $check( true === $result, $message, $result ); };
try {
	foreach ( array( 'gm', 'player', 'outsider', 'witness', 'member' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-use-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( is_int( $id ), 'User fixture failed.', $id ); $users[ $role ] = $id;
	}
	wp_set_current_user( $users['gm'] );
	$campaign_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Item use fixture' ), true );
	$check( is_int( $campaign_id ), 'Campaign fixture failed.', $campaign_id );
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['player'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['witness'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['member'] );
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$rules = ps_pen_paper_save_rules( $campaign_id, array( 'name' => 'Use rules', 'description' => '', 'dice' => array( '6' ), 'fields' => array(
		array( 'id' => '', 'label' => 'Attribute', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '10', 'start' => '5' ),
		array( 'id' => '', 'label' => 'Resource', 'type' => 'resource', 'description' => '', 'min' => '0', 'max' => '10', 'start' => '3' ),
	) ), '0' );
	$check( ! is_wp_error( $rules ), 'Rules fixture failed.', $rules );
	$attribute = $rules['fields'][0]['id']; $resource = $rules['fields'][1]['id'];
	$rules['character_mode'] = 'direct'; $rules['roll_visibilities'] = array( 'group', 'private', 'gm' ); update_post_meta( $campaign_id, '_pspp_rules', $rules );
	$character_id = ps_pen_paper_save_character( $campaign_id, 0, $users['player'], array( 'name' => 'Use hero', 'values' => array( $attribute => '5', $resource => array( 'current' => '3', 'maximum' => '10' ) ) ), '0', '1' );
	$check( is_int( $character_id ), 'Character fixture failed.', $character_id );
	$character = get_post( $character_id );
	$roll = ps_pen_paper_evaluate_dice( ps_pen_paper_parse_dice( 'W6', array( '6' ) ) );
	$roll_result = array( 'steps' => array( array( 'roll' => $roll ) ) );
	$roll_ids = array();
	wp_set_current_user( $users['player'] );
	foreach ( array( 'group', 'private', 'gm' ) as $visibility ) {
		$check( true === ps_pen_paper_write_physics_roll_event_locked( $campaign, array( 'roll_visibility' => $visibility ), $roll_result, $users['witness'], $roll_ids ), 'Could not record physics roll.' );
	}
	$check( 3 === count( $roll_ids ), 'Physics rolls were not written.' );
	$restricted_rules = $rules; $restricted_rules['roll_visibilities'] = array( 'private', 'gm' );
	update_post_meta( $campaign_id, '_pspp_rules', $restricted_rules );
	$check( is_wp_error( ps_pen_paper_write_physics_roll_event_locked( $campaign, array( 'roll_visibility' => 'group' ), $roll_result, $users['witness'], $roll_ids ) ) &&
		3 === count( $roll_ids ), 'A disallowed physics roll visibility was published.' );
	update_post_meta( $campaign_id, '_pspp_rules', $rules );
	$check( ! is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[1] ) ) && is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[2] ) ), 'Roller access is incorrect.' );
	wp_set_current_user( $users['witness'] );
	$check( ! is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[0] ) ) && ! is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[1] ) ) &&
		is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[2] ) ), 'Target owner access is incorrect.' );
	wp_set_current_user( $users['member'] );
	$check( ! is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[0] ) ) && is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[1] ) ) &&
		is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[2] ) ), 'Uninvolved group member read a hidden roll.' );
	wp_set_current_user( $users['player'] );
	$check( ! is_wp_error( ps_pen_paper_get_events( $campaign ) ), 'Private physics roll broke the player journal.' );
	wp_set_current_user( $users['outsider'] );
	$check( is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[0] ) ), 'Outsider read a group roll.' );
	wp_set_current_user( $users['gm'] );
	$check( ! is_wp_error( ps_pen_paper_get_event( $campaign, $roll_ids[2] ) ), 'Game master cannot read a GM-only roll.' );
	$roll_event = get_post_meta( $roll_ids[0], '_pspp_event', true );
	$check( ps_pen_paper_prepare_import_validate_event( $roll_event, array( 'parent_id' => $campaign_id ), array( 'records' => array( $campaign_id => array( 'type' => 'pspp_campaign' ) ) ) ), 'Physics roll was rejected by import validation.' );
	$roll_event['physics_rolls'][0]['secret'] = 'hidden';
	$check( ! ps_pen_paper_valid_physics_roll_event( $roll_event ), 'Unexpected data accepted in published physics roll.' );
	foreach ( $roll_ids as $roll_id ) { wp_delete_post( $roll_id, true ); }
	$grant = function ( $condition, $effects, $temporary = false, $rounds = 0, $threshold = 0, $failure = 'keep', $outside = 'inherit', $expression = '', $outcomes = null, $experience_field = null ) use ( $campaign, $character_id, $attribute, $check ) {
		$uuid = wp_generate_uuid4();
		$item = array( 'name' => 'Native consumable', 'description' => '', 'kind' => 'configured_item', 'rarity' => 'normal', 'rarity_label' => 'Normal', 'color' => '#718096',
			'asset_id' => 0, 'properties' => array(), 'bonuses' => array(), 'binding' => 'bound', 'outside' => $outside,
			'use_rule' => array( 'condition' => $condition, 'expression' => $expression, 'attribute' => 'test' === $condition && '' === $expression ? $attribute : '', 'threshold' => $threshold,
				'failure' => $failure, 'effects' => $effects, 'temporary' => $temporary, 'rounds' => $rounds ) );
		if ( null !== $outcomes ) { $item['use_rule']['outcomes'] = $outcomes; }
		if ( null !== $experience_field ) { $item['use_rule']['experience_field'] = $experience_field; }
		$check( ps_pen_paper_validate_item( $item ), 'Native item fixture invalid.' );
		$gear = ps_pen_paper_gear_state( $character_id ); $gear['revision']++;
		$instance = array( 'source_id' => 1, 'scope_id' => (int) $campaign->ID, 'revision' => 1, 'item' => $item );
		$gear['active']['items'][ $uuid ] = $instance;
		if ( $gear['pending'] ) { $gear['pending']['items'][ $uuid ] = $instance; }
		update_post_meta( $character_id, '_pspp_gear', $gear );
		return $uuid;
	};
	$use = function ( $uuid, $operation = 'use_item', $context = 'game', $decision = '', $revision = null ) use ( $campaign, $character, $character_id ) {
		$state = ps_pen_paper_character_state( $campaign, $character, false );
		if ( is_wp_error( $state ) ) { throw new RuntimeException( 'Unexpected character state: ' . $state->get_error_code() . ': ' . $state->get_error_message() ); }
		$input = array( 'instance_id' => $uuid, 'character_revision' => ps_pen_paper_item_use_character_revision( $state ), 'rules_revision' => (string) ps_pen_paper_get_rules( $campaign->ID )['revision'] );
		$input['round_revision'] = (string) ps_pen_paper_game_round( $campaign->ID )['revision'];
		$input['policy_revision'] = (string) ps_pen_paper_item_action_policy( $campaign )['revision'];
		if ( $decision ) { $input['decision'] = $decision; }
		return ps_pen_paper_use_item( $campaign, $character_id, $operation, $input, null === $revision ? (string) ps_pen_paper_gear_state( $character_id )['revision'] : $revision, $context );
	};
	$value = function ( $id ) use ( $campaign, $character ) {
		$state = ps_pen_paper_character_state( $campaign, $character );
		if ( is_wp_error( $state ) ) { throw new RuntimeException( 'Unexpected effective state: ' . $state->get_error_code() . ': ' . $state->get_error_message() ); }
		return $state['active']['values'][ $id ];
	};
	$experience = wp_generate_uuid4(); $level = wp_generate_uuid4();
	$experience_field = $rules['fields'][0]; $experience_field['id'] = $experience; $experience_field['label'] = 'Erfahrung'; $experience_field['max'] = 1000; $experience_field['start'] = 0;
	$level_field = $rules['fields'][0]; $level_field['id'] = $level; $level_field['label'] = 'Stufe'; $level_field['max'] = 10; $level_field['start'] = 1;
	$progression_rules = $rules; $progression_rules['fields'][] = $experience_field; $progression_rules['fields'][] = $level_field;
	$progression_rules['progression'] = array( 'experience_field' => $experience, 'level_field' => $level,
		'thresholds' => array( array( 'experience' => 0, 'level' => 1 ), array( 'experience' => 100, 'level' => 2 ) ) );
	update_post_meta( $campaign_id, '_pspp_rules', $progression_rules );
	$progression_raw = ps_pen_paper_raw_character_state( $character_id );
	$progression_raw['active']['values'][ $experience ] = 0; $progression_raw['active']['values'][ $level ] = 1;
	$progression_raw['revision']++; update_post_meta( $character_id, '_pspp_character', $progression_raw );
	$gain = $grant( 'immediate', array( $experience => 120 ), false, 0, 0, 'keep', 'inherit', '', null, $experience );
	wp_set_current_user( $users['player'] );
	$check( true === $use( $gain ) && 120 === $value( $experience ) && 2 === $value( $level ), 'Item experience gain did not persist and calculate level.' );
	$check( is_wp_error( $use( $gain ) ) && 120 === $value( $experience ), 'Item experience gain replayed.' );
	$loss = $grant( 'immediate', array( $experience => -80 ), false, 0, 0, 'keep', 'inherit', '', null, $experience );
	$check( true === $use( $loss ) && 40 === $value( $experience ) && 1 === $value( $level ), 'Item experience loss did not calculate level.' );
	$parsed_experience = ps_pen_paper_parse_item_use_rule( $campaign, array( 'condition' => 'immediate', 'expression' => '', 'attribute' => '',
		'threshold' => '0', 'failure' => 'keep', 'temporary' => 'permanent', 'rounds' => '0', 'effects' => array( $experience => '10' ) ) );
	$check( ! is_wp_error( $parsed_experience ) && $experience === $parsed_experience['experience_field'], 'Item editor did not preserve the experience field.' );
	$temporary_input = array( 'condition' => 'immediate', 'expression' => '', 'attribute' => '', 'threshold' => '0',
		'failure' => 'keep', 'temporary' => 'temporary', 'rounds' => '0', 'effects' => array( $experience => '10' ) );
	$check( 'temporary_experience' === ps_pen_paper_parse_item_use_rule( $campaign, $temporary_input )->get_error_code(), 'Item editor accepted temporary experience.' );
	$experience_outcomes = array( array( 'min' => 0, 'max' => 10, 'label' => 'Erkenntnis', 'consume' => true,
		'effects' => array( $experience => 60 ), 'temporary' => false, 'rounds' => 0, 'texts' => array() ) );
	$outcome_experience = $grant( 'test', array(), false, 0, 0, 'keep', 'inherit', '', $experience_outcomes, $experience );
	$check( true === $use( $outcome_experience ) && 100 === $value( $experience ) && 2 === $value( $level ), 'Item outcome did not grant experience and recalculate level.' );
	$invalid_experience = array( 'condition' => 'immediate', 'expression' => '', 'attribute' => '', 'threshold' => 0, 'failure' => 'keep',
		'effects' => array( $experience => 1 ), 'temporary' => true, 'rounds' => 0, 'experience_field' => $experience );
	$check( ! ps_pen_paper_validate_item_use_for_rules( $invalid_experience, $progression_rules ), 'Temporary experience effect was accepted.' );
	$invalid_experience['temporary'] = false;
	$disabled_rules = $progression_rules; $disabled_rules['progression'] = null;
	$check( ! ps_pen_paper_validate_item_use_for_rules( $invalid_experience, $disabled_rules ), 'Experience item remained usable after progression was disabled.' );
	update_post_meta( $campaign_id, '_pspp_rules', $disabled_rules );
	$stale_input = $temporary_input; $stale_input['temporary'] = 'permanent'; $stale_input['effects'] = array(); $stale_input['original_experience_field'] = $experience;
	$check( 'item_experience_rules_changed' === ps_pen_paper_parse_item_use_rule( $campaign, $stale_input )->get_error_code(), 'Editing silently discarded an unavailable experience effect.' );
	update_post_meta( $campaign_id, '_pspp_rules', $progression_rules );
	$resolved = ps_pen_paper_character_state( $campaign, $character, false );
	$check( is_wp_error( ps_pen_paper_check_item_experience_change( $campaign, array( 'context' => array( 'mode' => 'shared' ) ), $resolved, array( $experience => 1 ) ) ), 'Shared character experience changed without supported propagation.' );
	$underflow = $grant( 'immediate', array( $experience => -101 ), false, 0, 0, 'keep', 'inherit', '', null, $experience );
	$gear_before = ps_pen_paper_gear_state( $character_id ); $raw_before = ps_pen_paper_raw_character_state( $character_id );
	$check( is_wp_error( $use( $underflow ) ) && $gear_before === ps_pen_paper_gear_state( $character_id ) &&
		$raw_before === ps_pen_paper_raw_character_state( $character_id ), 'Invalid experience change did not roll back.' );
	$gear = ps_pen_paper_gear_state( $character_id ); unset( $gear['active']['items'][ $underflow ] ); update_post_meta( $character_id, '_pspp_gear', $gear );
	$progression_rules['allocation'] = array( 'points' => 5, 'fields' => array( $attribute ), 'per_level' => 1 );
	update_post_meta( $campaign_id, '_pspp_rules', $progression_rules );
	$progression_raw = ps_pen_paper_raw_character_state( $character_id ); $progression_raw['active']['values'][ $attribute ] = 6;
	$progression_raw['revision']++; update_post_meta( $character_id, '_pspp_character', $progression_raw );
	$overallocated = $grant( 'immediate', array( $experience => -1 ), false, 0, 0, 'keep', 'inherit', '', null, $experience );
	$gear_before = ps_pen_paper_gear_state( $character_id ); $raw_before = ps_pen_paper_raw_character_state( $character_id );
	$check( is_wp_error( $use( $overallocated ) ) && $gear_before === ps_pen_paper_gear_state( $character_id ) &&
		$raw_before === ps_pen_paper_raw_character_state( $character_id ), 'Level loss allowed more allocated points than the new budget.' );
	$gear = ps_pen_paper_gear_state( $character_id ); unset( $gear['active']['items'][ $overallocated ] ); update_post_meta( $character_id, '_pspp_gear', $gear );
	$progression_raw = ps_pen_paper_raw_character_state( $character_id );
	$progression_raw['active']['values'][ $attribute ] = 5;
	unset( $progression_raw['active']['values'][ $experience ], $progression_raw['active']['values'][ $level ] );
	$progression_raw['revision']++; update_post_meta( $character_id, '_pspp_character', $progression_raw );
	update_post_meta( $campaign_id, '_pspp_rules', $rules );
	wp_set_current_user( $users['gm'] );
	$outcomes = array(
		array( 'min' => 0, 'max' => 4, 'label' => 'Misserfolg', 'consume' => true, 'effects' => array(), 'temporary' => false, 'rounds' => 0, 'texts' => array( 'Zerbrochen.' ) ),
		array( 'min' => 5, 'max' => 5, 'label' => 'Teilerfolg', 'consume' => false, 'effects' => array( $attribute => 1 ), 'temporary' => true, 'rounds' => 0, 'texts' => array( 'Erster Text.', 'Zweiter Text.' ) ),
		array( 'min' => 6, 'max' => 10, 'label' => 'Erfolg', 'consume' => true, 'effects' => array( $resource => 1 ), 'temporary' => false, 'rounds' => 0, 'texts' => array( 'Gelungen.' ) ),
	);
	$reusable = $grant( 'test', array(), false, 0, 0, 'keep', 'inherit', '', $outcomes );
	wp_set_current_user( $users['player'] );
	$check( true === $use( $reusable ) && 6 === $value( $attribute ), 'Reusable outcome was not applied.' );
	$gear = ps_pen_paper_gear_state( $character_id );
	$attempt_ids = array_keys( $gear['uses']['receipts'] ); $attempt = end( $attempt_ids );
	$receipt = $gear['uses']['receipts'][ $attempt ];
	$check( isset( $gear['active']['items'][ $reusable ] ) && $receipt['result']['instance_id'] === $reusable &&
		'Teilerfolg' === $receipt['result']['label'] && in_array( $receipt['result']['text'], $outcomes[1]['texts'], true ), 'Reusable outcome receipt is incorrect.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $use( $attempt, 'end_item_effect' ) && 5 === $value( $attribute ), 'Reusable effect did not end.' );
	wp_set_current_user( $users['player'] );
	$check( true === $use( $reusable ), 'Retained item was not reusable.' );
	$gear = ps_pen_paper_gear_state( $character_id ); $attempt_ids = array_keys( $gear['uses']['receipts'] ); $second = end( $attempt_ids );
	$check( $attempt !== $second && $gear['uses']['receipts'][ $attempt ] === $receipt, 'A later use overwrote its previous result.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $use( $second, 'end_item_effect' ) && 5 === $value( $attribute ), 'Second reusable effect did not end.' );
	$bad_outcomes = $outcomes; $bad_outcomes[1]['min'] = 6;
	$bad_rule = $gear['active']['items'][ $reusable ]['item']['use_rule']; $bad_rule['outcomes'] = $bad_outcomes;
	$check( ! ps_pen_paper_validate_item_use_rule( $bad_rule ), 'A gap or overlap in outcome ranges was accepted.' );
	$unsafe_outcomes = $outcomes; $unsafe_outcomes[2]['effects'][ $resource ] = 8;
	$unsafe = $grant( 'test', array(), false, 0, 0, 'keep', 'inherit', '', $unsafe_outcomes );
	$before = ps_pen_paper_gear_state( $character_id ); $raw = ps_pen_paper_raw_character_state( $character_id );
	$blocked = $use( $unsafe );
	$check( is_wp_error( $blocked ) && 'item_outcome_range' === $blocked->get_error_code() &&
		$before === ps_pen_paper_gear_state( $character_id ) && $raw === ps_pen_paper_raw_character_state( $character_id ), 'An invalid possible outcome allowed a roll or changed state.' );
	$broken = $grant( 'test', array(), false, 0, 0, 'keep', 'inherit', '', $outcomes );
	$raw = ps_pen_paper_raw_character_state( $character_id ); $raw['active']['values'][ $attribute ] = 4; $raw['revision']++; update_post_meta( $character_id, '_pspp_character', $raw );
	$check( true === $use( $broken ) && ! isset( ps_pen_paper_gear_state( $character_id )['active']['items'][ $broken ] ) && 4 === $value( $attribute ), 'Failure outcome did not consume without effect.' );
	$success = $grant( 'test', array(), false, 0, 0, 'keep', 'inherit', '', $outcomes );
	$raw = ps_pen_paper_raw_character_state( $character_id ); $raw['active']['values'][ $attribute ] = 6; $raw['revision']++; update_post_meta( $character_id, '_pspp_character', $raw );
	$check( true === $use( $success ) && ! isset( ps_pen_paper_gear_state( $character_id )['active']['items'][ $success ] ) &&
		4 === $value( $resource )['current'], 'Success outcome did not consume and apply its resource effect.' );
	$raw = ps_pen_paper_raw_character_state( $character_id ); $raw['active']['values'][ $attribute ] = 5; $raw['active']['values'][ $resource ]['current'] = 3; $raw['revision']++; update_post_meta( $character_id, '_pspp_character', $raw );
	wp_set_current_user( $users['player'] );
	$failed = $grant( 'test', array( $attribute => 1 ), false, 0, 10 );
	wp_set_current_user( $users['player'] );
	$check( true === $use( $failed ) && 5 === $value( $attribute ) && isset( ps_pen_paper_gear_state( $character_id )['active']['items'][ $failed ] ), 'Failed test consumed/applied.' );
	$check( 'failed' === ps_pen_paper_gear_state( $character_id )['uses']['receipts'][ $failed ]['outcome'] && is_wp_error( $use( $failed ) ), 'Failed attempt replayed.' );
	$dice_failed = $grant( 'test', array( $attribute => 1 ), false, 0, 7, 'consume', 'inherit', 'W6' );
	$check( true === $use( $dice_failed ) && ! isset( ps_pen_paper_gear_state( $character_id )['active']['items'][ $dice_failed ] ) && 5 === $value( $attribute ), 'Configured failed-test consumption wrong.' );
	$approval = $grant( 'approval', array( $attribute => 1 ) );
	$check( true === $use( $approval ) && 5 === $value( $attribute ) && is_wp_error( $use( $approval ) ), 'Approval prerequisite bypassed.' );
	$changed_rules = $rules; $changed_rules['fields'] = array_values( array_filter( $rules['fields'], static function ( $field ) use ( $attribute ) { return $field['id'] !== $attribute; } ) );
	$check( is_wp_error( ps_pen_paper_check_character_gear_for_rules( $campaign, $character, ps_pen_paper_raw_character_state( $character_id )['active'], null, $changed_rules ) ),
		'Migration accepted an incompatible pending item-use request.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $use( $approval, 'review_item_use', 'game', 'approve' ) && 6 === $value( $attribute ), 'Approval did not atomically apply.' );
	$permanent = $grant( 'immediate', array( $resource => 2 ) );
	$authorized_state = ps_pen_paper_character_state( $campaign, $character, false );
	$unauthorized_input = array( 'instance_id' => $permanent, 'character_revision' => ps_pen_paper_item_use_character_revision( $authorized_state ),
		'rules_revision' => (string) $rules['revision'], 'round_revision' => (string) ps_pen_paper_game_round( $campaign_id )['revision'], 'policy_revision' => (string) ps_pen_paper_item_action_policy( $campaign )['revision'] );
	$unauthorized_revision = (string) ps_pen_paper_gear_state( $character_id )['revision'];
	wp_set_current_user( $users['outsider'] );
	$unauthorized = ps_pen_paper_use_item( $campaign, $character_id, 'use_item', $unauthorized_input, $unauthorized_revision );
	$check( is_wp_error( $unauthorized ) && 'forbidden' === $unauthorized->get_error_code(), 'Outsider consumed item or did not get native forbidden error.' );
	wp_set_current_user( $users['player'] );
	$stale = (string) ps_pen_paper_gear_state( $character_id )['revision'];
	$check( true === $use( $permanent ) && 5 === $value( $resource )['current'], 'Resource restore failed.' );
	$check( 5 === get_post_meta( $character_id, '_pspp_character', true )['active']['values'][ $resource ]['current'], 'Permanent resource was not native.' );
	$check( is_wp_error( $use( $permanent, 'use_item', 'game', '', $stale ) ) && is_wp_error( $use( $permanent ) ), 'Stale concurrent/replayed consumption succeeded.' );
	$range = $grant( 'immediate', array( $resource => 6 ) );
	$before = ps_pen_paper_gear_state( $character_id ); $raw = ps_pen_paper_raw_character_state( $character_id );
	$check( is_wp_error( $use( $range ) ) && $before === ps_pen_paper_gear_state( $character_id ) && $raw === ps_pen_paper_raw_character_state( $character_id ), 'Resource overflow did not roll back.' );
	$atomic = $grant( 'immediate', array( $attribute => 1, $resource => 1 ) );
	$before = ps_pen_paper_gear_state( $character_id ); $raw = ps_pen_paper_raw_character_state( $character_id );
	$failure = function ( $data, $postarr ) {
		$event = isset( $postarr['ID'] ) ? get_post_meta( $postarr['ID'], '_pspp_event', true ) : array();
		if ( 'pspp_event' === $data['post_type'] && 'private' === $data['post_status'] && 'gear_saved' === ( $event['kind'] ?? null ) ) { $data['post_status'] = 'draft'; }
		return $data;
	};
	add_filter( 'wp_insert_post_data', $failure, 10, 2 );
	try { $check( is_wp_error( $use( $atomic ) ), 'Audit failure accepted.' ); } finally { remove_filter( 'wp_insert_post_data', $failure ); }
	$check( $before === ps_pen_paper_gear_state( $character_id ) && $raw === ps_pen_paper_raw_character_state( $character_id ), 'Consume/effect journal rollback was partial.' );
	$temp = $grant( 'immediate', array( $attribute => 2 ), true );
	$check( true === $use( $temp ) && 8 === $value( $attribute ), 'Temporary effect missing.' );
	$migration_snapshot = ps_pen_paper_raw_character_state( $character_id )['active'];
	$changed_rules = $rules; $changed_rules['fields'] = array_values( array_filter( $rules['fields'], static function ( $field ) use ( $attribute ) { return $field['id'] !== $attribute; } ) );
	$check( is_wp_error( ps_pen_paper_check_character_gear_for_rules( $campaign, $character, $migration_snapshot, null, $changed_rules ) ),
		'Migration accepted removal of a field used by an active temporary effect.' );
	$changed_rules = $rules; $changed_rules['fields'][0]['max'] = 7;
	$check( is_wp_error( ps_pen_paper_check_character_gear_for_rules( $campaign, $character, $migration_snapshot, null, $changed_rules ) ),
		'Migration accepted a range excluding an active temporary effect.' );
	$check( true === ps_pen_paper_check_character_gear_for_rules( $campaign, $character, $migration_snapshot, null, $rules ),
		'Compatible temporary effect blocked migration.' );
	$pending_snapshot = $migration_snapshot; $pending_snapshot['values'][ $attribute ] = 9;
	$check( is_wp_error( ps_pen_paper_check_character_gear_for_rules( $campaign, $character, $migration_snapshot, $pending_snapshot, $rules ) ),
		'Migration ignored an incompatible pending character with active gear.' );
	$context_state = ps_pen_paper_raw_character_state( $character_id );
	$with_context = $context_state;
	$with_context['context'] = array( 'universe_id' => 1, 'source_id' => 1, 'source_revision' => 1, 'mode' => 'copy',
		'overrides' => array( $attribute => 8 ), 'note' => '' );
	update_post_meta( $character_id, '_pspp_character', $with_context );
	try {
		$changed_rules = $rules; $changed_rules['fields'][0]['max'] = 9;
		$check( is_wp_error( ps_pen_paper_check_character_gear_for_rules( $campaign, $character, $migration_snapshot, null, $changed_rules ) ),
			'Migration ignored effective context overrides with active item effects.' );
	} finally { update_post_meta( $character_id, '_pspp_character', $context_state ); }
	wp_set_current_user( $users['gm'] );
	$migration_input = ps_pen_paper_inheritance_rules_input( $rules ); $migration_input['fields'][0]['max'] = '7';
	$preview = ps_pen_paper_preview_rules_migration( $campaign_id, $migration_input, (string) $rules['revision'] );
	$check( is_wp_error( $preview ) && 'equipment_conflict' === $preview->get_error_code(),
		'The actual migration preview accepted an out-of-range active effect.' );
	$migration_input['fields'][0]['max'] = '9';
	$preview = ps_pen_paper_preview_rules_migration( $campaign_id, $migration_input, (string) $rules['revision'] );
	$check( ! is_wp_error( $preview ) && $migration_snapshot === ps_pen_paper_raw_character_state( $character_id )['active'],
		'Compatible migration preview failed or changed the character.' );
	$raw = ps_pen_paper_raw_character_state( $character_id ); $raw['active']['values'][ $attribute ] = 7; $raw['revision']++; update_post_meta( $character_id, '_pspp_character', $raw );
	$check( true === $use( $temp, 'end_item_effect' ) && 7 === $value( $attribute ) && true === $use( $temp, 'end_item_effect' ), 'Temporary ending undid unrelated later edit or replay was not idempotent.' );
	$round_item = $grant( 'round', array( $attribute => 1 ), true, 1 );
	$check( is_wp_error( $use( $round_item ) ), 'Round prerequisite ran with no session.' );
	$check( true === ps_pen_paper_control_game_round( $campaign, 'start_game_session', '0' ), 'Session start failed.' );
	$check( true === $use( $round_item ) && is_wp_error( $use( $round_item ) ) && 7 === $value( $attribute ), 'Round click bypassed sitting out.' );
	$check( true === ps_pen_paper_character_sitting_out( $campaign, $character_id ) && is_wp_error( ps_pen_paper_require_character_game_action( $campaign, $character_id ) ), 'Sit-out request did not block gameplay action guard.' );
	wp_set_current_user( $users['player'] );
	$movement = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $campaign_id . '/map' );
	$movement->set_url_params( array( 'id' => (string) $campaign_id ) );
	$movement->set_header( 'Content-Type', 'application/json' );
	$movement->set_body( wp_json_encode( array( 'operation' => 'move', 'character_id' => 0, 'context' => 'profile', 'x' => 1, 'y' => 1 ) ) );
	$blocked_movement = ps_pen_paper_table_guard_map_callback( null, $movement, $movement->get_route(), array( 'callback' => 'ps_pen_paper_map_request' ) );
	$check( is_wp_error( $blocked_movement ) && 'character_sitting_out' === $blocked_movement->get_error_code(), 'Native map callback did not block user-owned markers under sit-out locks, or trusted posted context.' );
	$blocked_response = rest_do_request( $movement );
	$check( 409 === $blocked_response->get_status() && 'character_sitting_out' === $blocked_response->get_data()['code'],
		'REST dispatch bypassed the sit-out movement guard.' );
	$roll_input = array( 'expression' => 'W6', 'visibility' => 'group', 'character' => ps_pen_paper_character_token( $character, ps_pen_paper_character_state( $campaign, $character ) ), 'attribute' => '', 'label' => 'Sit-out rejection' );
	$blocked_roll = ps_pen_paper_roll_dice( $campaign_id, $roll_input, '1' );
	$check( is_wp_error( $blocked_roll ) && 'character_sitting_out' === $blocked_roll->get_error_code(), 'Native dice action was not blocked by sitting out: ' . ( is_wp_error( $blocked_roll ) ? $blocked_roll->get_error_message() : '' ) );
	wp_set_current_user( $users['gm'] );
	$check( true === ps_pen_paper_control_game_round( $campaign, 'advance_game_round', '1' ) && true === $use( $round_item ) && 8 === $value( $attribute ), 'Round advance did not satisfy prerequisite.' );
	$check( true === ps_pen_paper_require_character_game_action( $campaign, $character_id ), 'Explicit round advance did not release gameplay action guard.' );
	wp_set_current_user( $users['player'] );
	$roll_input['character'] = ps_pen_paper_character_token( $character, ps_pen_paper_character_state( $campaign, $character ) );
	$roll_input['label'] = 'Explicit round re-enable';
	$enabled_roll = ps_pen_paper_roll_dice( $campaign_id, $roll_input, '1' );
	$check( is_int( $enabled_roll ) && $enabled_roll > 0, 'Explicit GM round advance did not re-enable native dice: ' . ( is_wp_error( $enabled_roll ) ? $enabled_roll->get_error_message() : '' ) );
	wp_set_current_user( $users['gm'] );
	$check( true === ps_pen_paper_control_game_round( $campaign, 'advance_game_round', '2' ) && 7 === $value( $attribute ), 'Configured expiry did not end effect.' );
	$profile = $grant( 'test', array( $attribute => 1 ), false, 0, 100 );
	$check( is_wp_error( $use( $profile, 'use_item', 'profile' ) ), 'Profile gate not explicit.' );
	$check( true === ps_pen_paper_save_item_action_policy( $campaign, array( 'enabled' => 'yes', 'equip' => 'allow', 'use' => 'allow' ), '0' ), 'Profile policy save failed.' );
	$check( is_wp_error( $use( $profile, 'use_item', 'profile' ) ), 'Active session allowed profile bypass.' );
	$check( true === ps_pen_paper_control_game_round( $campaign, 'end_game_session', '3' ), 'Session end failed.' );
	wp_set_current_user( $users['player'] );
	$check( true === $use( $profile, 'use_item', 'profile' ) && 8 === $value( $attribute ), 'Allowed profile use demanded impossible game probe.' );
	$denied = $grant( 'immediate', array( $attribute => 1 ), false, 0, 0, 'keep', 'deny' );
	$check( is_wp_error( $use( $denied, 'use_item', 'profile' ) ), 'Item deny did not override campaign allow.' );
	wp_set_current_user( $users['gm'] );
	$check( true === ps_pen_paper_save_gear( $campaign, $character_id, 'set_item_outside', array( 'instance_id' => $denied, 'outside' => 'allow' ), (string) ps_pen_paper_gear_state( $character_id )['revision'] ), 'GM could not configure an already-issued instance outside policy.' );
	wp_set_current_user( $users['player'] );
	$check( 'allow' === ps_pen_paper_item_action_permission( $campaign, 'profile', 'use', array( ps_pen_paper_gear_state( $character_id )['active']['items'][ $denied ]['item'] ) ) &&
		is_wp_error( ps_pen_paper_save_gear( $campaign, $character_id, 'set_item_outside', array( 'instance_id' => $denied, 'outside' => 'deny' ), (string) ps_pen_paper_gear_state( $character_id )['revision'] ) ), 'Issued policy did not update or player changed GM policy.' );
	$profile_round = $grant( 'round', array( $resource => 1 ) );
	$check( true === $use( $profile_round, 'use_item', 'profile' ) && 6 === $value( $resource )['current'], 'Profile round rule was not replaced by permitted immediate use.' );
	$temp_resource = $grant( 'immediate', array( $resource => 2 ), true );
	$check( true === $use( $temp_resource ) && 8 === $value( $resource )['current'], 'Temporary resource not available natively.' );
	$changed_rules = $rules; $changed_rules['fields'][1]['min'] = 7;
	$check( is_wp_error( ps_pen_paper_check_character_gear_for_rules( $campaign, $character, ps_pen_paper_raw_character_state( $character_id )['active'], null, $changed_rules ) ),
		'Migration accepted bounds preventing a temporary resource effect from ending.' );
	$cost = ps_pen_paper_character_resource_cost( $campaign, $character, $resource, 3 );
	$spent = ps_pen_paper_with_character_resource_locks( $campaign, $character, $cost, function () use ( $campaign, $character, $cost ) {
		return ps_pen_paper_atomic_event( $character->ID, function () use ( $campaign, $character, $cost ) { return ps_pen_paper_write_character_resource_cost( $campaign, $character, $cost ); } );
	} );
	$check( true === $spent && 5 === $value( $resource )['current'], 'Normal resource spending could not spend temporary restoration.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $use( $temp_resource, 'end_item_effect' ) && 3 === $value( $resource )['current'], 'Ending resource effect undid unrelated later spending.' );
	$profile_approval = $grant( 'test', array( $attribute => 1 ), false, 0, 100, 'keep', 'approval', 'W6' );
	wp_set_current_user( $users['player'] );
	$check( true === $use( $profile_approval, 'use_item', 'profile' ) && 8 === $value( $attribute ) && is_wp_error( $use( $profile_approval ) ), 'Profile approval bypassed prerequisite or changed its trusted context.' );
	wp_set_current_user( $users['gm'] );
	$dice_change = ps_pen_paper_inheritance_rules_input( $rules ); $dice_change['dice'] = array( '20' );
	$blocked = ps_pen_paper_save_rules( $campaign_id, $dice_change, (string) $rules['revision'] );
	$check( is_wp_error( $blocked ) && 'equipment_conflict' === $blocked->get_error_code() &&
		$rules === ps_pen_paper_get_rules( $campaign_id ), 'Removing a die broke an open item-use approval.' );
	$check( true === $use( $profile_approval, 'review_item_use', 'game', 'approve' ) && 9 === $value( $attribute ) &&
		'profile' === ps_pen_paper_gear_state( $character_id )['uses']['receipts'][ $profile_approval ]['context'], 'GM gameplay review reinterpreted profile prerequisite or log origin.' );
	$ending_range = $grant( 'immediate', array( $resource => 2 ), true );
	$check( true === $use( $ending_range ), 'Range-ending fixture failed.' );
	$raw = ps_pen_paper_raw_character_state( $character_id ); $raw['active']['values'][ $resource ]['current'] = 1; $raw['revision']++; update_post_meta( $character_id, '_pspp_character', $raw );
	$gear_before = ps_pen_paper_gear_state( $character_id );
	$check( is_wp_error( $use( $ending_range, 'end_item_effect' ) ) && $raw === ps_pen_paper_raw_character_state( $character_id ) && $gear_before === ps_pen_paper_gear_state( $character_id ), 'Invalid temporary ending violated bounds or partially rolled back.' );
	$world_id = wp_insert_post( array( 'post_type' => 'pspp_universe', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Basis inventory fixture' ), true );
	$check( is_int( $world_id ), 'Universe fixture failed.', $world_id );
	$world = ps_pen_paper_get_universe( $world_id );
	update_post_meta( $world_id, '_pspp_rules', $rules );
	update_post_meta( $world_id, '_pspp_universe_members', array( 'revision' => 1, 'users' => array( $users['player'] ) ) );
	$basis_id = ps_pen_paper_save_character( $world_id, 0, $users['player'], array( 'name' => 'Independent basis', 'values' => array( $attribute => '5', $resource => array( 'current' => '3', 'maximum' => '10' ) ) ), '0', '1' );
	$check( is_int( $basis_id ), 'Universe basis creation failed.', $basis_id );
	$basis = get_post( $basis_id );
	$fixture_success( ps_pen_paper_save_equipment_schema( $world, array( 'slots' => 'kopf | Kopf | hat', 'rarities' => 'normal | Normal | #718096' ), '0' ), 'Universe slot configuration failed.' );
	$fixture_success( ps_pen_paper_save_item_action_policy( $world, array( 'enabled' => 'yes', 'equip' => 'allow', 'use' => 'allow' ), '0' ), 'Universe outside policy failed.' );
	$fixture_success( ps_pen_paper_save_character_policy( $world_id, array( 'max_characters' => '1', 'creation_access' => 'site', 'custom_portraits' => 'disabled', 'member_invites' => 'approval',
		'catalogue_categories' => array( 'npc' => 'Monster', 'item' => 'Rüstungen, Waffen' ) ), '0' ), 'Catalogue categories failed.' );
	$hat_input = array( 'name' => 'Basis hat', 'description' => '', 'kind' => 'hat', 'rarity' => 'normal', 'properties' => '', 'binding' => 'bound', 'bonuses' => array( $attribute => '2' ),
		'categories_complete' => 'complete', 'categories' => array( 'Rüstungen' ) );
	$hat_id = ps_pen_paper_save_item( $world, 0, $hat_input, '0' );
	$check( is_int( $hat_id ) && array( 'Rüstungen' ) === ps_pen_paper_get_item( $world, $hat_id )['item']['categories'], 'Universe item creation or category failed.', $hat_id );
	$bad_hat = $hat_input; $bad_hat['name'] = 'Invalid category hat'; $bad_hat['categories'] = array( 'Unbekannt' );
	$check( is_wp_error( ps_pen_paper_save_item( $world, 0, $bad_hat, '0' ) ), 'Unconfigured item category accepted.' );
	$issue = function ( $scope, $post, $item_id, $revision = '1' ) use ( $check ) {
		$before = ps_pen_paper_gear_state( $post->ID );
		$result = ps_pen_paper_save_gear( $scope, $post->ID, 'grant_item', array( 'item_id' => (string) $item_id, 'item_revision' => $revision ), (string) $before['revision'] );
		$check( true === $result, 'Native scoped issuance failed.', $result );
		$new = array_diff( array_keys( ps_pen_paper_gear_state( $post->ID )['active']['items'] ), array_keys( $before['active']['items'] ) );
		return reset( $new );
	};
	$scoped_input = function ( $scope, $post, $uuid ) {
		$state = ps_pen_paper_character_state( $scope, $post, false );
		if ( is_wp_error( $state ) ) { throw new RuntimeException( 'Unexpected scoped state: ' . $state->get_error_code() . ': ' . $state->get_error_message() ); }
		return array( 'instance_id' => $uuid, 'character_revision' => ps_pen_paper_item_use_character_revision( $state ), 'rules_revision' => (string) ps_pen_paper_get_rules( $scope->ID )['revision'],
			'round_revision' => (string) ps_pen_paper_game_round( $scope->ID )['revision'], 'policy_revision' => (string) ps_pen_paper_item_action_policy( $scope )['revision'] );
	};
	$scoped_use = function ( $scope, $post, $uuid, $operation = 'use_item', $context = 'profile', $decision = '' ) use ( $scoped_input ) {
		$input = $scoped_input( $scope, $post, $uuid );
		if ( $decision ) { $input['decision'] = $decision; }
		return ps_pen_paper_use_item( $scope, $post->ID, $operation, $input, (string) ps_pen_paper_gear_state( $post->ID )['revision'], $context );
	};
	$basis_hat = $issue( $world, $basis, $hat_id );
	wp_set_current_user( $users['player'] );
	$check( true === ps_pen_paper_save_gear( $world, $basis_id, 'equip_items', array( 'slots' => array( 'kopf' => $basis_hat ) ), '1', 'profile' ) &&
		7 === ps_pen_paper_character_state( $world, $basis )['active']['values'][ $attribute ], 'Member could not equip a universe basis before campaign admission.' );
	$check( is_wp_error( ps_pen_paper_save_gear( $world, $basis_id, 'equip_items', array(), '2', 'game' ) ), 'Universe member forged game context to bypass profile policy.' );
	wp_set_current_user( $users['gm'] );
	$resource_item = $hat_input; $resource_item['name'] = 'Basis consumable'; $resource_item['kind'] = 'supply'; $resource_item['bonuses'] = array();
	$resource_item['use'] = array( 'condition' => 'test', 'expression' => 'W6', 'attribute' => '', 'threshold' => '7', 'failure' => 'keep', 'effects' => array( $resource => '2' ), 'temporary' => 'permanent', 'rounds' => '0' );
	$resource_item_id = ps_pen_paper_save_item( $world, 0, $resource_item, '0' );
	$check( is_int( $resource_item_id ), 'Universe consumable template failed.', $resource_item_id );
	$basis_restore = $issue( $world, $basis, $resource_item_id );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $basis, $basis_restore ) && 5 === ps_pen_paper_character_state( $world, $basis )['active']['values'][ $resource ]['current'], 'Basis profile restore demanded a failing game probe or did not update native resource.' );
	wp_set_current_user( $users['gm'] );
	$temp_item = $resource_item; $temp_item['name'] = 'Temporary consumable'; $temp_item['outside'] = 'approval'; $temp_item['use']['effects'] = array( $attribute => '1' ); $temp_item['use']['temporary'] = 'temporary'; $temp_item['use']['rounds'] = '2';
	$temp_item_id = ps_pen_paper_save_item( $world, 0, $temp_item, '0' );
	$check( is_int( $temp_item_id ), 'Basis temporary template failed.', $temp_item_id );
	$basis_temp = $issue( $world, $basis, $temp_item_id );
	$basis_input = $scoped_input( $world, $basis, $basis_temp ); $basis_revision = (string) ps_pen_paper_gear_state( $basis_id )['revision'];
	update_post_meta( $world_id, '_pspp_universe_members', array( 'revision' => 2, 'users' => array() ) );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( ps_pen_paper_use_item( $world, $basis_id, 'use_item', $basis_input, $basis_revision, 'profile' ) ) &&
		is_wp_error( ps_pen_paper_save_gear( $world, $basis_id, 'equip_items', array(), $basis_revision, 'profile' ) ), 'Preserved owner read access granted revoked membership mutation rights.' );
	wp_set_current_user( $users['gm'] );
	update_post_meta( $world_id, '_pspp_universe_members', array( 'revision' => 3, 'users' => array( $users['player'] ) ) );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $basis, $basis_temp ) && 7 === ps_pen_paper_character_state( $world, $basis )['active']['values'][ $attribute ] &&
		'profile' === ps_pen_paper_gear_state( $basis_id )['uses']['pending'][ $basis_temp ]['context'], 'Basis profile approval applied before GM consent.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $scoped_use( $world, $basis, $basis_temp, 'review_item_use', 'game', 'approve' ) && 8 === ps_pen_paper_character_state( $world, $basis )['active']['values'][ $attribute ] &&
		0 === ps_pen_paper_gear_state( $basis_id )['uses']['effects'][ $basis_temp ]['expires'], 'Basis GM approval demanded the game probe or did not support explicit temporary ending.' );
	$changed_rules = $rules; $changed_rules['fields'][0]['max'] = 7;
	$check( is_wp_error( ps_pen_paper_check_character_gear_for_rules( $world, $basis, ps_pen_paper_raw_character_state( $basis_id )['active'], null, $changed_rules ) ),
		'Universe migration accepted combined equipment and temporary effect outside the range.' );
	$link = array( 'revision' => 1, 'universe_id' => $world_id, 'name' => 'Basis inventory fixture', 'economy_mode' => 'local' );
	$check( ps_pen_paper_valid_universe_link( $link ), 'Shared universe link fixture is not native-valid.' );
	update_post_meta( $campaign_id, '_pspp_universe_link', $link );
	$alias_id = ps_pen_paper_attach_base_character( $campaign_id, $basis_id, (string) ps_pen_paper_raw_character_state( $basis_id )['revision'], '1', 'shared', 'confirmed' );
	$check( is_int( $alias_id ), 'Shared alias fixture failed.', $alias_id ); $alias = get_post( $alias_id );
	$alias_state = ps_pen_paper_character_state( $campaign, $alias );
	$check( ! is_wp_error( $alias_state ) && 5 === $alias_state['active']['values'][ $attribute ] && 5 === $alias_state['active']['values'][ $resource ]['current'], 'Shared alias duplicated basis equipment/temporary numeric modifiers or lost native restoration.', $alias_state );
	$fixture_success( ps_pen_paper_save_equipment_schema( $campaign, array( 'slots' => 'kopf | Kopf | hat', 'rarities' => 'normal | Normal | #718096' ), '0' ), 'Alias equipment schema failed.' );
	$alias_hat_input = $hat_input; $alias_hat_input['name'] = 'Alias hat'; $alias_hat_input['bonuses'][ $attribute ] = '4';
	$alias_hat_id = ps_pen_paper_save_item( $world, 0, $alias_hat_input, '0' ); $check( is_int( $alias_hat_id ), 'Alias hat fixture failed.', $alias_hat_id );
	$alias_hat = $issue( $campaign, $alias, $alias_hat_id );
	$fixture_success( ps_pen_paper_save_gear( $campaign, $alias_id, 'equip_items', array( 'slots' => array( 'kopf' => $alias_hat ) ), '1' ), 'Alias equipment failed.' );
	$blocked_restore = $issue( $world, $basis, $resource_item_id );
	$round_revision = (string) ps_pen_paper_game_round( $campaign_id )['revision'];
	$fixture_success( ps_pen_paper_control_game_round( $campaign, 'start_game_session', $round_revision ), 'Shared active session fixture failed.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( $scoped_use( $world, $basis, $blocked_restore ) ), 'Basis profile bypassed active shared campaign session gate.' );
	wp_set_current_user( $users['gm'] );
	$fixture_success( ps_pen_paper_save_item_action_policy( $world, array( 'enabled' => 'yes', 'during_active' => 'yes', 'equip' => 'allow', 'use' => 'allow' ), '1' ), 'Explicit active-play basis policy failed.' );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $basis, $blocked_restore ) && 7 === ps_pen_paper_character_state( $campaign, $alias )['active']['values'][ $resource ]['current'] &&
		9 === ps_pen_paper_character_state( $campaign, $alias )['active']['values'][ $attribute ], 'Shared native effect was applied twice or inherited unrelated basis bonuses.' );
	wp_set_current_user( $users['gm'] );
	$overflow_item = $resource_item; $overflow_item['name'] = 'Overflow consumable'; $overflow_item['use']['effects'] = array( $attribute => '2' );
	$overflow_item_id = ps_pen_paper_save_item( $world, 0, $overflow_item, '0' ); $check( is_int( $overflow_item_id ), 'Coupled-range template failed.', $overflow_item_id );
	$coupled = $issue( $world, $basis, $overflow_item_id ); $basis_before = ps_pen_paper_raw_character_state( $basis_id ); $gear_before = ps_pen_paper_gear_state( $basis_id );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( $scoped_use( $world, $basis, $coupled ) ) && $basis_before === ps_pen_paper_raw_character_state( $basis_id ) &&
		$gear_before === ps_pen_paper_gear_state( $basis_id ), 'Basis mutation stranded an equipped shared alias or consumed on coupled bounds failure.' );
	$wrong_scope = ps_pen_paper_use_item( $campaign, $basis_id, 'use_item', $scoped_input( $world, $basis, $coupled ), (string) $gear_before['revision'], 'profile' );
	$check( is_wp_error( $wrong_scope ) && 'forbidden' === $wrong_scope->get_error_code(), 'Universe basis was silently rerouted to a campaign.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $scoped_use( $world, $basis, $basis_temp, 'end_item_effect', 'game' ) &&
		7 === ps_pen_paper_character_state( $world, $basis )['active']['values'][ $attribute ] &&
		9 === ps_pen_paper_character_state( $campaign, $alias )['active']['values'][ $attribute ], 'Explicit basis ending changed an independent alias loadout.' );
	$required_hat = $hat_input;
	$required_hat['name'] = 'Required hat';
	$required_hat['bonuses'] = array();
	$required_hat['requirement'] = array( 'field' => $attribute, 'minimum' => '8' );
	$required_hat_id = ps_pen_paper_save_item( $world, 0, $required_hat, '0' );
	$check( is_int( $required_hat_id ), 'Required equipment template failed.', $required_hat_id );
	$required_hat_uuid = $issue( $world, $basis, $required_hat_id );
	$before = ps_pen_paper_gear_state( $basis_id );
	$equipping = ps_pen_paper_save_gear( $world, $basis_id, 'equip_items', array( 'slots' => array( 'kopf' => $required_hat_uuid ) ), (string) $before['revision'], 'profile' );
	$check( is_wp_error( $equipping ) && 'item_requirement_not_met' === $equipping->get_error_code() && $before === ps_pen_paper_gear_state( $basis_id ), 'Insufficient equipment requirement changed gear.', $equipping );
	$required_use = $resource_item;
	$required_use['name'] = 'Required consumable';
	$required_use['requirement'] = array( 'field' => $attribute, 'minimum' => '8' );
	$required_use_id = ps_pen_paper_save_item( $world, 0, $required_use, '0' );
	$check( is_int( $required_use_id ), 'Required consumable template failed.', $required_use_id );
	$required_use_uuid = $issue( $world, $basis, $required_use_id );
	$before = ps_pen_paper_gear_state( $basis_id );
	$raw_before = ps_pen_paper_raw_character_state( $basis_id );
	wp_set_current_user( $users['player'] );
	$denied_requirement = $scoped_use( $world, $basis, $required_use_uuid );
	$check( is_wp_error( $denied_requirement ) && 'item_requirement_not_met' === $denied_requirement->get_error_code() &&
		$before === ps_pen_paper_gear_state( $basis_id ) && $raw_before === ps_pen_paper_raw_character_state( $basis_id ), 'Insufficient use requirement consumed or changed state.', $denied_requirement );
	wp_set_current_user( $users['gm'] );
	$required_use['requirement']['minimum'] = '7';
	$required_use['name'] = 'Allowed consumable';
	$allowed_use_id = ps_pen_paper_save_item( $world, 0, $required_use, '0' );
	$check( is_int( $allowed_use_id ), 'Allowed consumable template failed.', $allowed_use_id );
	$allowed_use_uuid = $issue( $world, $basis, $allowed_use_id );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $basis, $allowed_use_uuid ) && 9 === ps_pen_paper_character_state( $world, $basis )['active']['values'][ $resource ]['current'], 'Effective equipped value did not satisfy consumable requirement.' );
	wp_set_current_user( $users['gm'] );
	$approval_use = $required_use;
	$approval_use['name'] = 'Approval consumable';
	$approval_use['outside'] = 'approval';
	$approval_id = ps_pen_paper_save_item( $world, 0, $approval_use, '0' );
	$check( is_int( $approval_id ), 'Required approval item failed.', $approval_id );
	$approval_uuid = $issue( $world, $basis, $approval_id );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $basis, $approval_uuid ), 'Qualified approval request failed.' );
	$raw = ps_pen_paper_raw_character_state( $basis_id );
	$raw['active']['values'][ $attribute ] = 4;
	$raw['revision']++;
	update_post_meta( $basis_id, '_pspp_character', $raw );
	wp_set_current_user( $users['gm'] );
	$before = ps_pen_paper_gear_state( $basis_id );
	$approval_result = $scoped_use( $world, $basis, $approval_uuid, 'review_item_use', 'game', 'approve' );
	$check( is_wp_error( $approval_result ) && 'item_requirement_not_met' === $approval_result->get_error_code() &&
		$before === ps_pen_paper_gear_state( $basis_id ), 'Approval ignored the changed character value or altered inventory.', $approval_result );
	$check( true === $scoped_use( $world, $basis, $approval_uuid, 'review_item_use', 'game', 'reject' ), 'Unqualified request could not be rejected.' );
	$required_hat['requirement']['minimum'] = '6';
	$required_hat['name'] = 'Swap hat';
	$swap_id = ps_pen_paper_save_item( $world, 0, $required_hat, '0' );
	$check( is_int( $swap_id ), 'Swap requirement template failed.', $swap_id );
	$swap_uuid = $issue( $world, $basis, $swap_id );
	$before = ps_pen_paper_gear_state( $basis_id );
	$swap = ps_pen_paper_save_gear( $world, $basis_id, 'equip_items', array( 'slots' => array( 'kopf' => $swap_uuid ) ), (string) $before['revision'], 'profile' );
	$check( is_wp_error( $swap ) && 'item_requirement_not_met' === $swap->get_error_code() && $before === ps_pen_paper_gear_state( $basis_id ), 'Removed equipment bonus satisfied swap requirement.', $swap );
	$required_hat['requirement']['minimum'] = '4';
	$required_hat['name'] = 'Allowed hat';
	$allowed_hat_id = ps_pen_paper_save_item( $world, 0, $required_hat, '0' );
	$check( is_int( $allowed_hat_id ), 'Allowed equipment template failed.', $allowed_hat_id );
	$allowed_hat_uuid = $issue( $world, $basis, $allowed_hat_id );
	$before = ps_pen_paper_gear_state( $basis_id );
	$check( true === ps_pen_paper_save_gear( $world, $basis_id, 'equip_items', array( 'slots' => array( 'kopf' => $allowed_hat_uuid ) ), (string) $before['revision'], 'profile' ), 'Equal post-swap value did not satisfy equipment requirement.' );
	$required_hat['outside'] = 'approval';
	$required_hat['name'] = 'Approval hat';
	$approval_hat_id = ps_pen_paper_save_item( $world, 0, $required_hat, '0' );
	$check( is_int( $approval_hat_id ), 'Equipment approval requirement template failed.', $approval_hat_id );
	$approval_hat_uuid = $issue( $world, $basis, $approval_hat_id );
	$before = ps_pen_paper_gear_state( $basis_id );
	wp_set_current_user( $users['player'] );
	$check( true === ps_pen_paper_save_gear( $world, $basis_id, 'equip_items', array( 'slots' => array( 'kopf' => $approval_hat_uuid ) ), (string) $before['revision'], 'profile' ), 'Qualified equipment request failed.' );
	$raw = ps_pen_paper_raw_character_state( $basis_id );
	$raw['active']['values'][ $attribute ] = 3;
	$raw['revision']++;
	update_post_meta( $basis_id, '_pspp_character', $raw );
	wp_set_current_user( $users['gm'] );
	$before = ps_pen_paper_gear_state( $basis_id );
	$approval_result = ps_pen_paper_save_gear( $world, $basis_id, 'review_gear', array( 'decision' => 'approve' ), (string) $before['revision'], 'profile' );
	$check( is_wp_error( $approval_result ) && 'item_requirement_not_met' === $approval_result->get_error_code() &&
		$before === ps_pen_paper_gear_state( $basis_id ), 'Equipment approval ignored the changed character value.', $approval_result );
	$check( true === ps_pen_paper_save_gear( $world, $basis_id, 'review_gear', array( 'decision' => 'reject' ), (string) $before['revision'], 'profile' ), 'Unqualified equipment request could not be rejected.' );
	$changed_rules = $rules;
	$changed_rules['fields'] = array_values( array_filter( $rules['fields'], static function ( $field ) use ( $attribute ) { return $field['id'] !== $attribute; } ) );
	$check( ! ps_pen_paper_inheritance_item_compatible( ps_pen_paper_get_item( $world, $required_hat_id )['item'], $changed_rules ), 'Removed requirement field accepted as compatible.' );
	wp_set_current_user( $users['gm'] );
	$range_input = $resource_item;
	$range_input['name'] = 'Reusable dice fixture';
	$range_input['use'] = array( 'condition' => 'test', 'expression' => 'W6', 'attribute' => '', 'threshold' => '0', 'failure' => 'keep',
		'effects' => array(), 'temporary' => 'permanent', 'rounds' => '0', 'outcome_mode' => 'ranges', 'outcomes' => array(
			array( 'min' => '1', 'max' => '6', 'label' => 'Story', 'consume' => 'no', 'effects' => array(),
				'temporary' => 'permanent', 'rounds' => '0', 'texts' => "Eine Variante.\nNoch eine Variante." ),
		) );
	$range_id = ps_pen_paper_save_item( $world, 0, $range_input, '0' );
	$check( is_int( $range_id ), 'Outcome template failed.', $range_id );
	$range_item = ps_pen_paper_get_item( $world, $range_id )['item'];
	$check( count( $range_item['use_rule']['outcomes'][0]['texts'] ) === 2, 'Outcome text variants not saved.' );
	$invalid_input = $range_input; $invalid_input['name'] = 'Invalid dice outcome'; $invalid_input['use']['outcomes'][0]['max'] = '5';
	$check( is_wp_error( ps_pen_paper_save_item( $world, 0, $invalid_input, '0' ) ), 'Incomplete dice outcome coverage accepted.' );
	$range_uuid = $issue( $world, $basis, $range_id );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $basis, $range_uuid ), 'Profile outcome use failed.' );
	$gear = ps_pen_paper_gear_state( $basis_id );
	$attempt_ids = array_keys( $gear['uses']['receipts'] ); $attempt = end( $attempt_ids );
	$receipt = $gear['uses']['receipts'][ $attempt ];
	$check( isset( $gear['active']['items'][ $range_uuid ] ) && $receipt['roll'] && $receipt['total'] === $receipt['roll']['total'] &&
		'Story' === $receipt['result']['label'] && in_array( $receipt['result']['text'], $range_item['use_rule']['outcomes'][0]['texts'], true ),
		'Profile did not roll or persist the selected outcome and text.' );
	$check( true === $scoped_use( $world, $basis, $range_uuid ) && $receipt === ps_pen_paper_gear_state( $basis_id )['uses']['receipts'][ $attempt ], 'Profile reuse changed a previous receipt.' );
	wp_set_current_user( $users['gm'] );
	$range_input['outside'] = 'approval';
	$range_input['name'] = 'Approval dice fixture';
	$approval_range_id = ps_pen_paper_save_item( $world, 0, $range_input, '0' );
	$check( is_int( $approval_range_id ), 'Profile outcome approval template failed.', $approval_range_id );
	$approval_range = $issue( $world, $basis, $approval_range_id );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $basis, $approval_range ), 'Profile outcome approval request failed.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $scoped_use( $world, $basis, $approval_range, 'review_item_use', 'game', 'reject' ), 'Profile outcome rejection failed.' );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $basis, $approval_range ), 'Rejected retained item could not be requested again.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $scoped_use( $world, $basis, $approval_range, 'review_item_use', 'game', 'approve' ), 'Approved profile outcome did not roll.' );
	$gear = ps_pen_paper_gear_state( $basis_id ); $attempt_ids = array_keys( $gear['uses']['receipts'] ); $attempt = end( $attempt_ids );
	$check( $gear['uses']['receipts'][ $attempt ]['roll'] && isset( $gear['active']['items'][ $approval_range ] ), 'Approval bypassed the outcome roll or consumed a reusable item.' );
	add_post_meta( $world_id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Basis inventory fixture', 'description' => '' ) );
	$formula = array( 'name' => 'Gegenstandsauslöser', 'terms' => array( array( 'operator' => 'add', 'type' => 'dice', 'value' => 'W6' ) ),
		'condition' => array( 'operator' => 'always', 'value' => 0 ), 'effects' => array(
			array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add', 'source' => 'constant', 'amount' => 1 ),
			array( 'role' => 'actor', 'field' => $resource, 'operator' => 'subtract', 'source' => 'constant', 'amount' => 1 ),
		), 'active' => true, 'roll_visibility' => 'gm', 'output' => array( 'visibility' => 'group', 'text' => 'Ausgabe: {ergebnis}' ) );
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, '', $formula, '1' ), 'Could not save item physics formula.' );
	$doc = ps_pen_paper_universe_document( $world_id ); $formula_id = key( $doc['physics_formulas'] );
	$physics_item = $resource_item; $physics_item['name'] = 'Physiktrank';
	$physics_item['use'] = array( 'condition' => 'immediate', 'expression' => '', 'attribute' => '', 'threshold' => '0',
		'failure' => 'keep', 'effects' => array(), 'temporary' => 'permanent', 'rounds' => '0', 'physics_formula' => $formula_id );
	$physics_item_id = ps_pen_paper_save_item( $world, 0, $physics_item, '0' );
	$check( is_int( $physics_item_id ), 'Could not save physics item.', $physics_item_id );
	$physics_character_id = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $world_id, 'post_author' => $users['player'] ), true );
	$physics_raw = ps_pen_paper_raw_character_state( $basis_id ); $physics_raw['revision'] = 1;
	$physics_raw['active']['values'][ $attribute ] = 5; $physics_raw['active']['values'][ $resource ]['current'] = 3;
	$physics_raw['pending'] = null;
	$check( is_int( $physics_character_id ) && add_post_meta( $physics_character_id, '_pspp_character', $physics_raw ), 'Physics item character fixture failed.' );
	$physics_character = get_post( $physics_character_id );
	$physics_uuid = $issue( $world, $physics_character, $physics_item_id );
	$physics_gear = ps_pen_paper_gear_state( $physics_character_id );
	$events_before = count( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $world_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
	$fail_gear = static function ( $result, $object_id, $key ) use ( $physics_character_id ) {
		return $physics_character_id === $object_id && '_pspp_gear' === $key ? false : $result;
	};
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( ps_pen_paper_parse_item_use_rule( $world, $physics_item['use'] ) ), 'Player attached a universe physics rule.' );
	$physics_input = $scoped_input( $world, $physics_character, $physics_uuid );
	wp_set_current_user( $users['outsider'] );
	$check( is_wp_error( ps_pen_paper_use_item( $world, $physics_character_id, 'use_item', $physics_input, (string) $physics_gear['revision'], 'profile' ) ) && $physics_raw === ps_pen_paper_raw_character_state( $physics_character_id ),
		'Outsider executed a physics item.' );
	wp_set_current_user( $users['player'] );
	add_filter( 'update_post_metadata', $fail_gear, 10, 3 );
	try { $failed = $scoped_use( $world, $physics_character, $physics_uuid ); }
	finally { remove_filter( 'update_post_metadata', $fail_gear, 10 ); }
	$check( is_wp_error( $failed ) && $physics_raw === ps_pen_paper_raw_character_state( $physics_character_id ) &&
		$physics_gear === ps_pen_paper_gear_state( $physics_character_id ) &&
		$events_before === count( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $world_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) ),
		'Physics, item consumption and events did not roll back together.', $failed );
	$success = $scoped_use( $world, $physics_character, $physics_uuid );
	$physics_after = ps_pen_paper_raw_character_state( $physics_character_id );
	$physics_receipt = ps_pen_paper_gear_state( $physics_character_id )['uses']['receipts'][ $physics_uuid ] ?? null;
	$check( true === $success && 6 === $physics_after['active']['values'][ $attribute ] && 2 === $physics_after['active']['values'][ $resource ]['current'] &&
		isset( $physics_receipt['physics']['result']['steps'][0]['roll'] ) && 2 === count( $physics_receipt['physics']['effects'] ), 'Item physics did not save its roll and ordered effects.', $success );
	$physics_messages = array_filter( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $world_id, 'posts_per_page' => -1 ) ),
		static function ( $post ) { return 'physics_output' === ( get_post_meta( $post->ID, '_pspp_event', true )['kind'] ?? '' ); } );
	$check( 1 === count( $physics_messages ), 'Automatic item output was not recorded.' );
	$physics_message = get_post_meta( reset( $physics_messages )->ID, '_pspp_event', true );
	$check( 'Ausgabe: verborgen' === $physics_message['physics_output']['text'], 'Automatic item output leaked a GM-only roll.' );
	ob_start();
	ps_pen_paper_render_item_effects( $world, $physics_character, ps_pen_paper_gear_state( $physics_character_id ), 0, 'profile' );
	$player_output = ob_get_clean();
	$check( false !== strpos( $player_output, 'Wurf und Rechenweg sind verborgen' ) && false === strpos( $player_output, 'Regel: Gegenstandsauslöser' ), 'GM-only physics details leaked in the item receipt.' );
	$reaction = array( 'name' => 'Wache', 'total' => 3, 'success' => true, 'text' => '', 'physics' => $physics_receipt['physics'] );
	$hidden_reaction = ps_pen_paper_adventure_reaction_label( $reaction, $world, $users['player'] );
	$check( false !== strpos( $hidden_reaction, 'Wurf und Rechenweg verborgen' ) &&
		false === strpos( $hidden_reaction, 'Gegenstandsauslöser =' ) &&
		false !== strpos( $hidden_reaction, ': 5 → 6' ), 'GM-only NPC physics leaked its result or hid its character effect.' );
	$reaction['physics']['formula']['roll_visibility'] = 'private';
	$check( false !== strpos( ps_pen_paper_adventure_reaction_label( $reaction, $world, $users['player'] ), 'Gegenstandsauslöser =' ), 'Private reaction hidden from its owner.' );
	$reaction['physics']['formula']['roll_visibility'] = 'group';
	wp_set_current_user( $users['witness'] );
	$check( false !== strpos( ps_pen_paper_adventure_reaction_label( $reaction, $campaign, $users['player'] ), 'Gegenstandsauslöser =' ), 'Group reaction hidden from another member.' );
	$reaction['physics']['formula']['roll_visibility'] = 'private';
	$check( false !== strpos( ps_pen_paper_adventure_reaction_label( $reaction, $campaign, $users['player'] ), 'Wurf und Rechenweg verborgen' ), 'Private reaction leaked to another member.' );
	wp_set_current_user( $users['gm'] );
	$reaction['physics']['formula']['roll_visibility'] = 'gm';
	$check( false !== strpos( ps_pen_paper_adventure_reaction_label( $reaction, $world, $users['player'] ), 'Gegenstandsauslöser =' ), 'GM cannot see hidden reaction physics.' );
	wp_set_current_user( $users['player'] );
	$valid_import = ps_pen_paper_prepare_import_validate_known( '_pspp_gear', ps_pen_paper_gear_state( $physics_character_id ), array( 'parent_id' => $world_id ), array() );
	$check( true === $valid_import, 'Physics item receipt failed import validation.', $valid_import );
	$check( is_wp_error( $scoped_use( $world, $physics_character, $physics_uuid ) ) &&
		$physics_after === ps_pen_paper_raw_character_state( $physics_character_id ), 'Physics item replayed.' );
	wp_set_current_user( $users['gm'] );
	$changed_formula = $formula; $changed_formula['effects'][0]['amount'] = 2;
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, $formula_id, $changed_formula, '2' ), 'Could not change saved physics rule.' );
	$approval_input = $physics_item; $approval_input['name'] = 'Approval physics potion'; $approval_input['outside'] = 'approval';
	$approval_physics_id = ps_pen_paper_save_item( $world, 0, $approval_input, '0' );
	$check( is_int( $approval_physics_id ), 'Could not save approval physics item.', $approval_physics_id );
	$approval_physics_uuid = $issue( $world, $physics_character, $approval_physics_id );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $physics_character, $approval_physics_uuid ) &&
		$physics_after === ps_pen_paper_raw_character_state( $physics_character_id ), 'Approval applied physics before review.' );
	wp_set_current_user( $users['gm'] );
	$check( true === $scoped_use( $world, $physics_character, $approval_physics_uuid, 'review_item_use', 'game', 'approve' ) &&
		8 === ps_pen_paper_raw_character_state( $physics_character_id )['active']['values'][ $attribute ], 'Approval did not execute the selected saved rule.' );
	$old_uuid = $issue( $world, $physics_character, $physics_item_id );
	$unmet_formula = $formula; $unmet_formula['condition'] = array( 'operator' => 'gte', 'value' => 7 );
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, $formula_id, $unmet_formula, '3' ), 'Could not save unmet physics condition.' );
	$physics_item['name'] = 'Unmet condition potion';
	$unmet_item_id = ps_pen_paper_save_item( $world, 0, $physics_item, '0' );
	$check( is_int( $unmet_item_id ), 'Could not save unmet-condition item.', $unmet_item_id );
	$unmet_uuid = $issue( $world, $physics_character, $unmet_item_id );
	wp_set_current_user( $users['player'] );
	$unmet_before = ps_pen_paper_raw_character_state( $physics_character_id );
	$check( true === $scoped_use( $world, $physics_character, $unmet_uuid ) &&
		$unmet_before === ps_pen_paper_raw_character_state( $physics_character_id ) &&
		array() === ps_pen_paper_gear_state( $physics_character_id )['uses']['receipts'][ $unmet_uuid ]['physics']['effects'],
		'Unmet physics condition changed the character or was not recorded.' );
	$check( true === $scoped_use( $world, $physics_character, $old_uuid ) &&
		9 === ps_pen_paper_raw_character_state( $physics_character_id )['active']['values'][ $attribute ],
		'An issued item silently adopted later changes to its physics rule.' );
	wp_set_current_user( $users['gm'] );
	$alias_for_physics = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $campaign_id, 'post_author' => $users['player'] ), true );
	$physics_base = ps_pen_paper_raw_character_state( $physics_character_id );
	$alias_raw = array( 'revision' => 1, 'active' => $physics_base['active'], 'pending' => null,
		'context' => array( 'universe_id' => $world_id, 'source_id' => $physics_character_id, 'source_revision' => $physics_base['revision'],
			'mode' => 'shared', 'overrides' => array(), 'note' => '', 'resources' => array( $resource => array( 'mode' => 'shared', 'maximum' => 0 ) ) ) );
	$check( is_int( $alias_for_physics ) && add_post_meta( $alias_for_physics, '_pspp_character', $alias_raw ), 'Physics alias fixture failed.' );
	$resource_formula = $formula;
	$resource_formula['effects'] = array( array( 'role' => 'actor', 'field' => $resource, 'operator' => 'add', 'source' => 'constant', 'amount' => 1 ) );
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, $formula_id, $resource_formula, '4' ), 'Could not save resource physics formula.' );
	$physics_item['name'] = 'Limited physics potion';
	$limited_id = ps_pen_paper_save_item( $world, 0, $physics_item, '0' );
	$check( is_int( $limited_id ), 'Could not save limited physics item.', $limited_id );
	$limited_uuid = $issue( $world, $physics_character, $limited_id );
	$limited_gear = ps_pen_paper_gear_state( $physics_character_id );
	wp_set_current_user( $users['player'] );
	$limited = $scoped_use( $world, $physics_character, $limited_uuid );
	$check( is_wp_error( $limited ) && $physics_base === ps_pen_paper_raw_character_state( $physics_character_id ) &&
		$limited_gear === ps_pen_paper_gear_state( $physics_character_id ) &&
		$alias_raw === ps_pen_paper_raw_character_state( $alias_for_physics ), 'Shared alias limit failed to roll back physics consumption.', $limited );
	wp_set_current_user( $users['gm'] );
	$alias_raw['context']['resources'][ $resource ]['maximum'] = 2;
	$alias_raw['revision']++;
	$check( update_post_meta( $alias_for_physics, '_pspp_character', $alias_raw ), 'Could not change physics alias limit.' );
	$physics_alias = get_post( $alias_for_physics );
	$alias_uuid = $issue( $campaign, $physics_alias, $limited_id );
	$alias_gear_before = ps_pen_paper_gear_state( $alias_for_physics );
	$fail_alias_gear = static function ( $result, $object_id, $key ) use ( $alias_for_physics ) {
		return $alias_for_physics === $object_id && '_pspp_gear' === $key ? false : $result;
	};
	wp_set_current_user( $users['player'] );
	add_filter( 'update_post_metadata', $fail_alias_gear, 10, 3 );
	try { $failed = $scoped_use( $campaign, $physics_alias, $alias_uuid, 'use_item', 'game' ); }
	finally { remove_filter( 'update_post_metadata', $fail_alias_gear, 10 ); }
	$check( is_wp_error( $failed ) && $physics_base === ps_pen_paper_raw_character_state( $physics_character_id ) &&
		$alias_raw === ps_pen_paper_raw_character_state( $alias_for_physics ) &&
		$alias_gear_before === ps_pen_paper_gear_state( $alias_for_physics ), 'Shared physics item did not roll back basis, alias and gear together.', $failed );
	$alias_result = $scoped_use( $campaign, $physics_alias, $alias_uuid, 'use_item', 'game' );
	$check( true === $alias_result && 1 === ps_pen_paper_raw_character_state( $physics_character_id )['active']['values'][ $resource ]['current'] &&
		1 === ps_pen_paper_character_state( $campaign, $physics_alias, false )['active']['values'][ $resource ]['current'],
		'Shared campaign physics item did not update the base and alias exactly once.', $alias_result );
	wp_set_current_user( $users['gm'] );
	$source_formula = $formula;
	$source_formula['terms'] = array( array( 'operator' => 'add', 'type' => 'actor_item', 'value' => 'Waffenwert', 'slot' => 'kopf' ) );
	$source_formula['effects'] = array( array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'subtract' ) );
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, $formula_id, $source_formula, '5' ), 'Could not save equipment-source formula.' );
	$physics_item['name'] = 'Equipment source potion';
	$source_id = ps_pen_paper_save_item( $world, 0, $physics_item, '0' );
	$source_hat = $hat_input; $source_hat['name'] = 'Equipment source hat'; $source_hat['bonuses'] = array(); $source_hat['properties'] = 'Waffenwert | 2';
	$source_hat_id = ps_pen_paper_save_item( $world, 0, $source_hat, '0' );
	$check( is_int( $source_id ) && is_int( $source_hat_id ), 'Equipment-source items could not be saved.' );
	$source_uuid = $issue( $world, $physics_character, $source_id );
	$source_hat_uuid = $issue( $world, $physics_character, $source_hat_id );
	$source_gear = ps_pen_paper_gear_state( $physics_character_id );
	$source_before = ps_pen_paper_raw_character_state( $physics_character_id );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( $scoped_use( $world, $physics_character, $source_uuid ) ) &&
		$source_gear === ps_pen_paper_gear_state( $physics_character_id ) && $source_before === ps_pen_paper_raw_character_state( $physics_character_id ),
		'Missing equipment source did not stop the entire item action.' );
	$check( true === ps_pen_paper_save_gear( $world, $physics_character_id, 'equip_items', array( 'slots' => array( 'kopf' => $source_hat_uuid ) ), (string) $source_gear['revision'], 'profile' ),
		'Could not equip physics source.' );
	$source_result = $scoped_use( $world, $physics_character, $source_uuid );
	$source_receipt = ps_pen_paper_gear_state( $physics_character_id )['uses']['receipts'][ $source_uuid ]['physics'] ?? null;
	$check( true === $source_result && 7 === ps_pen_paper_raw_character_state( $physics_character_id )['active']['values'][ $attribute ] &&
		( $source_receipt['item_sources'][0]['instance_id'] ?? null ) === $source_hat_uuid &&
		2 === ( $source_receipt['result']['total'] ?? null ), 'Equipped item property was not applied and recorded.', $source_result );
	wp_set_current_user( $users['gm'] );
	$alias_raw = ps_pen_paper_raw_character_state( $alias_for_physics );
	$alias_raw['context']['gear_shared'] = true; $alias_raw['revision']++;
	$check( update_post_meta( $alias_for_physics, '_pspp_character', $alias_raw ), 'Could not share the physics inventory.' );
	$shared_gear_uuid = $issue( $world, $physics_character, $source_id );
	$source_before = ps_pen_paper_raw_character_state( $physics_character_id );
	wp_set_current_user( $users['player'] );
	$shared_gear_result = $scoped_use( $campaign, $physics_alias, $shared_gear_uuid, 'use_item', 'game' );
	$check( true === $shared_gear_result && $source_before === ps_pen_paper_raw_character_state( $physics_character_id ) &&
		5 === ps_pen_paper_character_state( $campaign, $physics_alias, false )['active']['values'][ $attribute ] &&
		! isset( ps_pen_paper_gear_state( $physics_character_id )['active']['items'][ $shared_gear_uuid ] ) &&
		isset( ps_pen_paper_gear_state( $physics_character_id )['uses']['receipts'][ $shared_gear_uuid ]['physics'] ),
		'Shared play inventory and campaign override were not updated together.', $shared_gear_result );
	wp_set_current_user( $users['gm'] );
	$level_formula = $formula;
	$level_formula['name'] = 'Gegenstandsstufe multiplizieren';
	$level_formula['terms'] = array(
		array( 'operator' => 'add', 'type' => 'used_item', 'value' => 'Stufe' ),
		array( 'operator' => 'multiply', 'type' => 'constant', 'value' => 2 ),
	);
	$level_formula['effects'] = array( array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add' ) );
	unset( $level_formula['roll_visibility'], $level_formula['output'] );
	$level_formula['trigger'] = 'item_use';
	$level_formula['roll_visibility'] = 'gm';
	$document = ps_pen_paper_universe_document( $world_id );
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, '', $level_formula, (string) $document['revision'] ), 'Could not save reusable item-level formula.' );
	$document = ps_pen_paper_universe_document( $world_id );
	$level_formula_id = array_key_last( $document['physics_formulas'] );
	$level_character_id = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $world_id, 'post_author' => $users['player'] ), true );
	$level_raw = $physics_raw; $level_raw['active']['values'][ $attribute ] = 1;
	$check( is_int( $level_character_id ) && add_post_meta( $level_character_id, '_pspp_character', $level_raw ), 'Level character fixture failed.' );
	$level_character = get_post( $level_character_id );
	$preview = ps_pen_paper_create_universe_physics_preview( $world_id, (string) $document['revision'], $level_formula_id,
		array( '0' => '1' ), array( 'actor' => $level_character_id, 'target' => 0, 'npc' => 0 ), ps_pen_paper_scope_epoch( $world_id ) );
	$token = wp_generate_uuid4();
	$check( ! is_wp_error( $preview ) && 2 === $preview['result']['total'] &&
		set_transient( 'pspp_physics_preview_' . $token, $preview, 300 ) &&
		is_wp_error( ps_pen_paper_execute_universe_physics_preview( $world_id, $token ) ) &&
		$level_raw === ps_pen_paper_raw_character_state( $level_character_id ), 'Example item value was executable or preview failed.', $preview );
	delete_transient( 'pspp_physics_preview_' . $token );
	$check( is_wp_error( ps_pen_paper_create_universe_physics_preview( $world_id, (string) $document['revision'], $level_formula_id,
		array( '0' => '1.5' ), array( 'actor' => $level_character_id, 'target' => 0, 'npc' => 0 ), ps_pen_paper_scope_epoch( $world_id ) ) ),
		'Non-integer example item value was accepted.' );
	$level_item = $physics_item; $level_item['name'] = 'Level one'; $level_item['properties'] = 'Stufe | 1';
	$level_item['use']['physics_formula'] = $level_formula_id;
	$level_one_id = ps_pen_paper_save_item( $world, 0, $level_item, '0' );
	$level_item['name'] = 'Level two'; $level_item['properties'] = 'Stufe | 2';
	$level_two_id = ps_pen_paper_save_item( $world, 0, $level_item, '0' );
	$level_item['name'] = 'Missing level'; $level_item['properties'] = '';
	$missing_id = ps_pen_paper_save_item( $world, 0, $level_item, '0' );
	$level_item['name'] = 'Invalid level'; $level_item['properties'] = 'Stufe | 1.5';
	$invalid_id = ps_pen_paper_save_item( $world, 0, $level_item, '0' );
	$level_item['name'] = 'Out-of-range level'; $level_item['properties'] = 'Stufe | 1000001';
	$too_large_id = ps_pen_paper_save_item( $world, 0, $level_item, '0' );
	$check( is_int( $level_one_id ) && is_int( $level_two_id ) && is_int( $missing_id ) && is_int( $invalid_id ) && is_int( $too_large_id ), 'Could not save item-level templates.' );
	$one_uuid = $issue( $world, $level_character, $level_one_id );
	$two_uuid = $issue( $world, $level_character, $level_two_id );
	$missing_uuid = $issue( $world, $level_character, $missing_id );
	$invalid_uuid = $issue( $world, $level_character, $invalid_id );
	$too_large_uuid = $issue( $world, $level_character, $too_large_id );
	$level_item['name'] = 'Level one changed'; $level_item['properties'] = 'Stufe | 9';
	$check( $level_one_id === ps_pen_paper_save_item( $world, $level_one_id, $level_item, '1' ), 'Could not change item template.' );
	wp_set_current_user( $users['player'] );
	$level_gear = ps_pen_paper_gear_state( $level_character_id );
	$event_count = count( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $world_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
	foreach ( array( $missing_uuid, $invalid_uuid, $too_large_uuid ) as $bad_uuid ) {
		$bad_result = $scoped_use( $world, $level_character, $bad_uuid );
		$check( is_wp_error( $bad_result ) && 'physics_used_item_source_missing' === $bad_result->get_error_code() &&
			$level_raw === ps_pen_paper_raw_character_state( $level_character_id ) && $level_gear === ps_pen_paper_gear_state( $level_character_id ) &&
			$event_count === count( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $world_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) ),
			'Missing or non-integer item source did not roll back.', $bad_result );
	}
	$first = $scoped_use( $world, $level_character, $one_uuid );
	$first_receipt = ps_pen_paper_gear_state( $level_character_id )['uses']['receipts'][ $one_uuid ]['physics'] ?? null;
	$check( true === $first && 3 === ps_pen_paper_raw_character_state( $level_character_id )['active']['values'][ $attribute ] &&
		2 === ( $first_receipt['result']['total'] ?? null ) && $one_uuid === ( $first_receipt['item_sources'][0]['instance_id'] ?? null ),
		'First item did not use its issued snapshot.', $first );
	$second = $scoped_use( $world, $level_character, $two_uuid );
	$second_gear = ps_pen_paper_gear_state( $level_character_id );
	$second_receipt = $second_gear['uses']['receipts'][ $two_uuid ]['physics'] ?? null;
	$check( true === $second && 7 === ps_pen_paper_raw_character_state( $level_character_id )['active']['values'][ $attribute ] &&
		4 === ( $second_receipt['result']['total'] ?? null ) && $two_uuid === ( $second_receipt['item_sources'][0]['instance_id'] ?? null ) &&
		true === ps_pen_paper_prepare_import_validate_known( '_pspp_gear', $second_gear, array( 'parent_id' => $world_id ), array() ) &&
		is_wp_error( $scoped_use( $world, $level_character, $two_uuid ) ), 'Second item, import or replay failed.', $second );
	$tampered = $second_gear;
	$tampered['uses']['receipts'][ $two_uuid ]['physics']['item_sources'][0]['instance_id'] = wp_generate_uuid4();
	$check( true !== ps_pen_paper_prepare_import_validate_known( '_pspp_gear', $tampered, array( 'parent_id' => $world_id ), array() ),
		'Import accepted a receipt identifying a different used item.' );
	wp_set_current_user( $users['gm'] );
	$trigger_id = 'a10a0001-0000-4000-8000-000000000001';
	$trigger = array( 'name' => 'Stufe beim Benutzen', 'event' => 'item_use', 'tags' => array( 'Aktion', 'Benutzen' ),
		'property' => 'Stufe', 'operator' => 'gte', 'value' => 2,
		'any_tags' => array( 'Benutzen', 'Kampf' ), 'exclude_tags' => array( 'Gesperrt' ), 'kind' => 'supply', 'categories' => array( 'Waffen' ) );
	$document = ps_pen_paper_universe_document( $world_id );
	$check( true === ps_pen_paper_save_physics_trigger( $world_id, $trigger_id, $trigger, (string) $document['revision'] ) &&
		is_wp_error( ps_pen_paper_save_physics_trigger( $world_id, $trigger_id, $trigger, (string) $document['revision'] ) ), 'Trigger save or stale revision check failed.' );
	$document = ps_pen_paper_universe_document( $world_id );
	$tagged_formula = $level_formula;
	$tagged_formula['name'] = 'Bedingter Gegenstand';
	$tagged_formula['effects'] = array( array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'add', 'source' => 'constant', 'amount' => 1 ) );
	unset( $tagged_formula['roll_visibility'] );
	$tagged_formula['trigger_definition'] = array( 'id' => $trigger_id, 'definition' => $trigger );
	$tagged_formula['roll_visibility'] = 'gm';
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, '', $tagged_formula, (string) $document['revision'] ), 'Could not save formula with reusable trigger.' );
	$document = ps_pen_paper_universe_document( $world_id );
	$tagged_formula_id = array_key_last( $document['physics_formulas'] );
	$tagged_item = $physics_item; $tagged_item['use']['physics_formula'] = $tagged_formula_id;
	$tagged_item['categories_complete'] = 'complete'; $tagged_item['categories'] = array( 'Waffen' );
	$tagged_item['name'] = 'Trigger level one'; $tagged_item['properties'] = 'Stufe | 1';
	$tagged_one = ps_pen_paper_save_item( $world, 0, $tagged_item, '0' );
	$tagged_item['name'] = 'Trigger level two'; $tagged_item['properties'] = 'Stufe | 2';
	$tagged_two = ps_pen_paper_save_item( $world, 0, $tagged_item, '0' );
	$tagged_item['name'] = 'Trigger missing level'; $tagged_item['properties'] = '';
	$tagged_missing = ps_pen_paper_save_item( $world, 0, $tagged_item, '0' );
	$tagged_item['name'] = 'Trigger other kind'; $tagged_item['kind'] = 'tool';
	$tagged_other_kind = ps_pen_paper_save_item( $world, 0, $tagged_item, '0' );
	$tagged_item['name'] = 'Trigger other category'; $tagged_item['kind'] = 'supply'; $tagged_item['categories'] = array( 'Rüstungen' );
	$tagged_other_category = ps_pen_paper_save_item( $world, 0, $tagged_item, '0' );
	$check( is_int( $tagged_one ) && is_int( $tagged_two ) && is_int( $tagged_missing ) && is_int( $tagged_other_kind ) && is_int( $tagged_other_category ), 'Trigger item fixtures failed.' );
	$tagged_one_uuid = $issue( $world, $level_character, $tagged_one );
	$tagged_two_uuid = $issue( $world, $level_character, $tagged_two );
	$tagged_missing_uuid = $issue( $world, $level_character, $tagged_missing );
	$tagged_other_kind_uuid = $issue( $world, $level_character, $tagged_other_kind );
	$tagged_other_category_uuid = $issue( $world, $level_character, $tagged_other_category );
	$trigger['value'] = 3;
	$check( true === ps_pen_paper_save_physics_trigger( $world_id, $trigger_id, $trigger, (string) $document['revision'] ), 'Could not edit trigger.' );
	wp_set_current_user( $users['player'] );
	$before_missing = ps_pen_paper_gear_state( $level_character_id );
	$check( is_wp_error( $scoped_use( $world, $level_character, $tagged_missing_uuid ) ) && $before_missing === ps_pen_paper_gear_state( $level_character_id ), 'Missing trigger property did not roll back.' );
	$check( true === $scoped_use( $world, $level_character, $tagged_other_kind_uuid ) &&
		true === ( ps_pen_paper_gear_state( $level_character_id )['uses']['receipts'][ $tagged_other_kind_uuid ]['physics_skipped'] ?? null ) &&
		7 === ps_pen_paper_raw_character_state( $level_character_id )['active']['values'][ $attribute ], 'Other item kind triggered physics.' );
	$check( true === $scoped_use( $world, $level_character, $tagged_other_category_uuid ) &&
		true === ( ps_pen_paper_gear_state( $level_character_id )['uses']['receipts'][ $tagged_other_category_uuid ]['physics_skipped'] ?? null ) &&
		7 === ps_pen_paper_raw_character_state( $level_character_id )['active']['values'][ $attribute ], 'Other item category triggered physics.' );
	$check( true === $scoped_use( $world, $level_character, $tagged_one_uuid ) &&
		true === ( ps_pen_paper_gear_state( $level_character_id )['uses']['receipts'][ $tagged_one_uuid ]['physics_skipped'] ?? null ) &&
		7 === ps_pen_paper_raw_character_state( $level_character_id )['active']['values'][ $attribute ], 'Unmatched trigger did not skip physics.' );
	$check( true === $scoped_use( $world, $level_character, $tagged_two_uuid ) &&
		8 === ps_pen_paper_raw_character_state( $level_character_id )['active']['values'][ $attribute ], 'Edited trigger unexpectedly changed an issued snapshot.' );
	$tagged_gear = ps_pen_paper_gear_state( $level_character_id );
	$check( true === ps_pen_paper_prepare_import_validate_known( '_pspp_gear', $tagged_gear, array( 'parent_id' => $world_id ), array() ), 'Trigger receipts rejected by import validation.' );
	$forged_value = $tagged_gear;
	$forged_value['uses']['receipts'][ $tagged_one_uuid ]['physics_filter']['properties']['Stufe'] = '2';
	$check( ! ps_pen_paper_validate_item_uses( $forged_value['uses'] ), 'A skipped receipt accepted a matching property value.' );
	wp_set_current_user( $users['gm'] );
	$entry_tag = ps_pen_paper_get_item( $world, $tagged_two )['item']['entry_tag'];
	$identity_formula = $tagged_formula;
	$identity_formula['name'] = 'Nur dieser Gegenstand';
	$identity_formula['effects'][0]['amount'] = 0;
	$identity_formula['trigger_definition']['definition']['entry_tag'] = $entry_tag;
	$document = ps_pen_paper_universe_document( $world_id );
	$check( true === ps_pen_paper_save_physics_trigger( $world_id, $trigger_id, $identity_formula['trigger_definition']['definition'], (string) $document['revision'] ), 'Identity trigger save failed.' );
	$document = ps_pen_paper_universe_document( $world_id );
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, '', $identity_formula, (string) $document['revision'] ), 'Identity formula save failed.' );
	$document = ps_pen_paper_universe_document( $world_id ); $identity_formula_id = array_key_last( $document['physics_formulas'] );
	$identity_input = $tagged_item; $identity_input['kind'] = 'supply'; $identity_input['categories'] = array( 'Waffen' );
	$identity_input['properties'] = 'Stufe | 2'; $identity_input['use']['physics_formula'] = $identity_formula_id;
	$identity_input['name'] = 'Trigger level one';
	$check( $tagged_one === ps_pen_paper_save_item( $world, $tagged_one, $identity_input, '1' ), 'Could not attach identity formula to the other item.' );
	$identity_input['name'] = 'Renamed trigger level two';
	$check( $tagged_two === ps_pen_paper_save_item( $world, $tagged_two, $identity_input, '1' ) &&
		$entry_tag === ps_pen_paper_get_item( $world, $tagged_two )['item']['entry_tag'], 'Renaming changed the selected item identity.' );
	$identity_other = $issue( $world, $level_character, $tagged_one, '2' );
	$identity_selected = $issue( $world, $level_character, $tagged_two, '2' );
	$legacy_gear = ps_pen_paper_gear_state( $level_character_id );
	unset( $legacy_gear['active']['items'][ $identity_other ]['item']['entry_tag'],
		$legacy_gear['active']['items'][ $identity_selected ]['item']['entry_tag'] );
	$legacy_instance = $legacy_gear['active']['items'][ $identity_selected ];
	$check( $entry_tag === ps_pen_paper_legacy_item_entry_tag( $world, $world, $legacy_instance ), 'Legacy item origin did not resolve its entry identity.' );
	$legacy_instance['source_id'] = 999999999;
	$check( is_wp_error( ps_pen_paper_legacy_item_entry_tag( $world, $world, $legacy_instance ) ), 'Missing legacy item origin was guessed.' );
	update_post_meta( $tagged_two, '_pspp_item_origin', array( 'aliases' => array( 999999999 ) ) );
	$check( $entry_tag === ps_pen_paper_legacy_item_entry_tag( $world, $world, $legacy_instance ), 'Imported legacy item alias was not resolved.' );
	update_post_meta( $tagged_one, '_pspp_item_origin', array( 'aliases' => array( 999999999 ) ) );
	$check( is_wp_error( ps_pen_paper_legacy_item_entry_tag( $world, $world, $legacy_instance ) ), 'Ambiguous legacy item origin was accepted.' );
	delete_post_meta( $tagged_one, '_pspp_item_origin' ); delete_post_meta( $tagged_two, '_pspp_item_origin' );
	update_post_meta( $level_character_id, '_pspp_gear', $legacy_gear );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $level_character, $identity_other ) &&
		true === ( ps_pen_paper_gear_state( $level_character_id )['uses']['receipts'][ $identity_other ]['physics_skipped'] ?? null ) &&
		true === $scoped_use( $world, $level_character, $identity_selected ), 'Item identity did not select the intended template.' );
	$identity_gear = ps_pen_paper_gear_state( $level_character_id );
	$check( isset( $identity_gear['uses']['receipts'][ $identity_selected ]['physics'] ) &&
		$entry_tag === $identity_gear['uses']['receipts'][ $identity_selected ]['entry_tag'] &&
		isset( $identity_gear['uses']['receipts'][ $identity_other ]['physics_filter'] ) &&
		true === ps_pen_paper_prepare_import_validate_known( '_pspp_gear', $identity_gear, array( 'parent_id' => $world_id ), array() ),
		'Identity-selected item execution was not recorded or importable.' );
	$forged_identity = $identity_gear; $forged_identity['uses']['receipts'][ $identity_selected ]['entry_tag'] = wp_generate_uuid4();
	$check( ! ps_pen_paper_validate_item_uses( $forged_identity['uses'] ), 'Identity-selected receipt accepted a different item tag.' );
	$forged_skip = $identity_gear;
	$forged_skip['uses']['receipts'][ $identity_other ]['entry_tag'] = $entry_tag;
	$forged_skip['uses']['receipts'][ $identity_other ]['physics_filter']['entry_tag'] = $entry_tag;
	$check( ! ps_pen_paper_validate_item_uses( $forged_skip['uses'] ), 'A skipped receipt accepted context that matches its trigger.' );
	$legacy_skip = $identity_gear;
	unset( $legacy_skip['uses']['receipts'][ $identity_other ]['physics_filter'] );
	$check( ps_pen_paper_validate_item_uses( $legacy_skip['uses'] ), 'Existing skipped receipts without filter evidence became invalid.' );
	wp_set_current_user( $users['gm'] );
	$percent_formula = $level_formula; $percent_formula['name'] = 'Prozenttrank';
	$percent_formula['terms'] = array( array( 'operator' => 'add', 'type' => 'constant', 'value' => 25 ) );
	$percent_formula['effects'] = array( array( 'role' => 'actor', 'field' => $attribute, 'operator' => 'percent_add', 'basis' => 'current', 'rounding' => 'down' ) );
	$document = ps_pen_paper_universe_document( $world_id );
	$check( true === ps_pen_paper_save_universe_physics_formula( $world_id, '', $percent_formula, (string) $document['revision'] ), 'Could not save percent item formula.' );
	$document = ps_pen_paper_universe_document( $world_id ); $percent_id = array_key_last( $document['physics_formulas'] );
	$percent_item = $physics_item; $percent_item['name'] = 'Prozenttrank'; $percent_item['use']['physics_formula'] = $percent_id;
	$percent_item_id = ps_pen_paper_save_item( $world, 0, $percent_item, '0' );
	$check( is_int( $percent_item_id ), 'Could not save percent item.' );
	$percent_first = $issue( $world, $level_character, $percent_item_id );
	$percent_overflow = $issue( $world, $level_character, $percent_item_id );
	wp_set_current_user( $users['player'] );
	$check( true === $scoped_use( $world, $level_character, $percent_first ) &&
		10 === ps_pen_paper_raw_character_state( $level_character_id )['active']['values'][ $attribute ], 'Percent item did not update its actor.' );
	$percent_gear = ps_pen_paper_gear_state( $level_character_id ); $percent_before = ps_pen_paper_raw_character_state( $level_character_id );
	$check( 8 === $percent_gear['uses']['receipts'][ $percent_first ]['physics']['effects'][0]['basis_value'] &&
		true === ps_pen_paper_prepare_import_validate_known( '_pspp_gear', $percent_gear, array( 'parent_id' => $world_id ), array() ) &&
		is_wp_error( $scoped_use( $world, $level_character, $percent_overflow ) ) &&
		$percent_gear === ps_pen_paper_gear_state( $level_character_id ) && $percent_before === ps_pen_paper_raw_character_state( $level_character_id ),
		'Percent item receipt or out-of-bounds rollback failed.' );
	wp_set_current_user( $users['gm'] );
	$world_events = ps_pen_paper_get_events( $world );
	$check( ! is_wp_error( $world_events ), 'Universe item-use journal failed native validation.', $world_events );
	$campaign_events = ps_pen_paper_get_events( $campaign );
	$check( ! is_wp_error( $campaign_events ), 'Native journal rejected new documents.', $campaign_events );
	WP_CLI::success( 'Item-use prerequisites, profile policy, replay/conflict, atomic rollback, resource bounds and temporary expiry passed.' );
} finally {
	wp_set_current_user( $original_user );
	if ( $campaign_id ) {
		foreach ( get_posts( array( 'post_type' => array( 'pspp_character', 'pspp_item', 'pspp_roll', 'pspp_event' ), 'post_status' => 'any', 'post_parent' => $campaign_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) { wp_delete_post( $id, true ); }
		wp_delete_post( $campaign_id, true );
	}
	if ( $world_id ) {
		foreach ( get_posts( array( 'post_type' => array( 'pspp_character', 'pspp_item', 'pspp_asset', 'pspp_event' ), 'post_status' => 'any', 'post_parent' => $world_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) { wp_delete_post( $id, true ); }
		wp_delete_post( $world_id, true );
	}
	foreach ( $users as $id ) { wp_delete_user( $id ); }
}
