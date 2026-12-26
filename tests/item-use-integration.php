<?php
/** Run serially with WP-CLI --skip-plugins --skip-themes on the development site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once dirname( __DIR__ ) . '/includes/inventory/item-use.php';
require_once dirname( __DIR__ ) . '/includes/inventory/item-use-ui.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( ! defined( 'CPC_CORE_PLUGINS' ) ) { define( 'CPC_CORE_PLUGINS', 'core-profile,core-activity' ); }
require_once dirname( __DIR__, 2 ) . '/ps-community/activity/cpc_profile_tabs.php';
foreach ( array( 'campaign', 'universe', 'character', 'item', 'roll', 'event' ) as $type ) { call_user_func( 'ps_pen_paper_register_' . $type . '_type' ); }
$original_user = get_current_user_id();
$users = array();
$campaign_id = 0;
$world_id = 0;
$page_id = 0;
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
	$rules['character_mode'] = 'direct'; update_post_meta( $campaign_id, '_pspp_rules', $rules );
	$character_id = ps_pen_paper_save_character( $campaign_id, 0, $users['player'], array( 'name' => 'Use hero', 'values' => array( $attribute => '5', $resource => array( 'current' => '3', 'maximum' => '10' ) ) ), '0', '1' );
	$check( is_int( $character_id ), 'Character fixture failed.', $character_id );
	$character = get_post( $character_id );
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
	$page_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inline inventory fixture', 'post_content' => '[ps_pen_paper]' ), true );
	$check( is_int( $page_id ), 'Inline inventory page failed.', $page_id );
	$inline_uuid = $grant( 'immediate', array( $resource => 1 ) );
	$state = ps_pen_paper_character_state( $campaign, $character, false );
	$inline = array( 'pspp_operation' => 'use_item', 'pspp_scope_epoch' => ps_pen_paper_scope_epoch( $campaign_id ),
		'pspp_player_view' => '1', 'pspp_frontend_page' => (string) $page_id, 'character_id' => (string) $character_id,
		'equipment_revision' => (string) ps_pen_paper_gear_state( $character_id )['revision'], 'equipment_complete' => 'complete',
		'equipment' => array( 'instance_id' => $inline_uuid, 'character_revision' => ps_pen_paper_item_use_character_revision( $state ),
			'rules_revision' => (string) ps_pen_paper_get_rules( $campaign_id )['revision'],
			'round_revision' => (string) ps_pen_paper_game_round( $campaign_id )['revision'],
			'policy_revision' => (string) ps_pen_paper_item_action_policy( $campaign )['revision'] ) );
	rest_get_server();
	ps_pen_paper_register_table_routes();
	$inline_call = static function ( $data ) use ( $campaign_id ) {
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $campaign_id . '/inventory' );
		$request->set_header( 'Content-Type', 'application/x-www-form-urlencoded' );
		$request->set_body( http_build_query( $data ) );
		parse_str( $request->get_body(), $params );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	};
	$inline_before = ps_pen_paper_raw_character_state( $character_id );
	wp_set_current_user( $users['player'] );
	$inline_current = $value( $resource )['current'];
	$invalid = $inline; $invalid['pspp_player_view'] = '0';
	$response = $inline_call( $invalid );
	$check( 403 === $response->get_status(), 'Player accessed inventory management: ' . wp_json_encode( $response->get_data() ) );
	$invalid = $inline; $invalid['pspp_operation'] = 'grant_item';
	$check( 200 !== $inline_call( $invalid )->get_status(), 'Player granted an item through the table.' );
	$invalid = $inline; $invalid['pspp_scope_epoch'] = wp_generate_uuid4();
	$check( 409 === $inline_call( $invalid )->get_status() && $inline_before === ps_pen_paper_raw_character_state( $character_id ), 'Stale inventory request changed a restored scope.' );
	$invalid = $inline; $invalid['equipment_revision'] = '0';
	$check( 200 !== $inline_call( $invalid )->get_status() && $inline_before === ps_pen_paper_raw_character_state( $character_id ), 'Stale inventory revision was accepted.' );
	wp_set_current_user( $users['gm'] );
	$check( 403 === $inline_call( $inline )->get_status(), 'GM in player view accessed another player inventory.' );
	wp_set_current_user( $users['player'] );
	$response = $inline_call( $inline );
	$check( 200 === $response->get_status(), 'Inline item use failed: ' . wp_json_encode( $response->get_data() ) );
	$check( $inline_current + 1 === $value( $resource )['current'] && false !== strpos( $response->get_data()['inventory_html'], 'data-character-inventory' ) &&
		isset( ps_pen_paper_gear_state( $character_id )['uses']['receipts'][ $inline_uuid ] ), 'Inline item use did not apply and render the existing engine result.' );
	$check( 200 !== $inline_call( $inline )->get_status() && $inline_current + 1 === $value( $resource )['current'], 'Inline item use was replayed.' );
	wp_set_current_user( $users['gm'] );
	$world_id = wp_insert_post( array( 'post_type' => 'pspp_universe', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Basis inventory fixture' ), true );
	$check( is_int( $world_id ), 'Universe fixture failed.', $world_id );
	add_post_meta( $world_id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Basis inventory fixture', 'description' => '' ) );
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
	wp_set_current_user( $users['gm'] );
	$trigger = array( 'name' => 'Gegenstand benutzt', 'event' => 'item_use', 'tags' => array(), 'property' => '', 'operator' => 'any', 'value' => 0 );
	$document = ps_pen_paper_universe_document( $world_id );
	$trigger_result = ps_pen_paper_save_physics_trigger( $world_id, '', $trigger, (string) $document['revision'] );
	$check( true === $trigger_result, 'Could not save V2 item-use trigger.', $trigger_result );
	$document = ps_pen_paper_universe_document( $world_id );
	$trigger_id = key( $document['physics_triggers'] );
	$program = array( 'version' => 2, 'name' => 'Gegenstandswirkung', 'description' => 'Wendet eine Regel beim Benutzen an.', 'steps' => array(
		array( 'type' => 'global', 'enabled' => true, 'trigger' => $trigger_id, 'priority' => 'before' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
		array( 'type' => 'effect', 'target' => 'actor:' . $attribute, 'operator' => 'add' ),
	) );
	$program_id = ps_pen_paper_save_universe_physics_program( $world_id, '', $program, (string) $document['revision'] );
	$check( is_string( $program_id ), 'Could not save V2 item-use program.' );
	$physics_item = $resource_item; $physics_item['name'] = 'V2-Physiktrank';
	$physics_item['use'] = array( 'condition' => 'immediate', 'expression' => '', 'attribute' => '', 'threshold' => '0',
		'failure' => 'keep', 'effects' => array( $resource => '1' ), 'temporary' => 'permanent', 'rounds' => '0' );
	$physics_item_id = ps_pen_paper_save_item( $world, 0, $physics_item, '0' );
	$check( is_int( $physics_item_id ), 'Could not save V2 item.' );
	$physics_uuid = $issue( $world, $basis, $physics_item_id );
	$before_physics = ps_pen_paper_raw_character_state( $basis_id );
	wp_set_current_user( $users['player'] );
	$success = $scoped_use( $world, $basis, $physics_uuid );
	$after_physics = ps_pen_paper_raw_character_state( $basis_id );
	$physics_gear = ps_pen_paper_gear_state( $basis_id );
	$physics_receipt = $physics_gear['uses']['receipts'][ $physics_uuid ]['physics'] ?? null;
	$check( true === $success && $after_physics['active']['values'][ $attribute ] === $before_physics['active']['values'][ $attribute ] + 1 &&
		$after_physics['active']['values'][ $resource ]['current'] === $before_physics['active']['values'][ $resource ]['current'] + 1 &&
		'item_use' === ( $physics_receipt['sequence']['event']['event'] ?? null ) &&
		true === ps_pen_paper_valid_physics_execution_event( array( 'visibility' => 'gm', 'recipient_id' => 0,
			'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(),
			'rules_revision' => $physics_receipt['rules']['revision'] ?? null, 'physics' => $physics_receipt ) ) &&
		true === ps_pen_paper_prepare_import_validate_known( '_pspp_gear', $physics_gear, array( 'parent_id' => $world_id ), array() ),
		'Item use did not dispatch and persist the V2 game event atomically.', $success );
	ob_start();
	ps_pen_paper_render_item_effects( $world, $basis, $physics_gear, 0, 'profile' );
	$player_output = ob_get_clean();
	$check( false !== strpos( $player_output, 'Wurf und Rechenweg sind verborgen' ) &&
		false !== strpos( $player_output, 'Attribute:' ) && false === strpos( $player_output, 'Gegenstandswirkung' ),
		'V2 item receipt exposed GM-only details or hid its visible effect.' );
	$check( is_wp_error( $scoped_use( $world, $basis, $physics_uuid ) ) && $after_physics === ps_pen_paper_raw_character_state( $basis_id ),
		'V2 item-use event replayed.' );
	wp_set_current_user( $users['gm'] );
	$world_events = ps_pen_paper_get_events( $world );
	$check( ! is_wp_error( $world_events ), 'Universe item-use journal failed native validation.', $world_events );
	$campaign_events = ps_pen_paper_get_events( $campaign );
	$check( ! is_wp_error( $campaign_events ), 'Native journal rejected new documents.', $campaign_events );
	WP_CLI::success( 'Item-use prerequisites, profile policy, replay/conflict, atomic rollback, resource bounds and temporary expiry passed.' );
} finally {
	wp_set_current_user( $original_user );
	if ( $page_id ) { wp_delete_post( $page_id, true ); }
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
