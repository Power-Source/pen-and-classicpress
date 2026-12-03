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
ps_pen_paper_register_character_type();

$check = static function ( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
};
$original_user = get_current_user_id();
$user_id = 0;
$universe_id = 0;
$token = '';

try {
	$user_id = wp_insert_user( array(
		'user_login' => 'pspp-physics-v2-' . wp_generate_password( 12, false ),
		'user_pass' => wp_generate_password( 40 ),
		'role' => 'subscriber',
	) );
	$check( ! is_wp_error( $user_id ), 'V2 test user could not be created.' );
	wp_set_current_user( $user_id );
	get_userdata( $user_id )->add_cap( 'ps_pen_paper_create_campaigns' );

	$universe_id = wp_insert_post( array(
		'post_type' => 'pspp_universe',
		'post_status' => 'private',
		'post_title' => 'Physics V2 fixture',
		'post_author' => $user_id,
	), true );
	$check( is_int( $universe_id ) && $universe_id > 0, 'V2 test universe could not be created.' );
	add_post_meta( $universe_id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Physics V2 fixture', 'description' => '' ) );

	$rules = ps_pen_paper_save_rules( $universe_id, array(
		'name' => 'V2 test rules',
		'description' => '',
		'dice' => array( '6' ),
		'fields' => array(
			array( 'id' => '', 'label' => 'Kraft', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '20', 'start' => '5' ),
		),
	), '0' );
	$check( ! is_wp_error( $rules ), 'V2 test rules could not be saved.' );
	$field_id = $rules['fields'][0]['id'];
	$document = ps_pen_paper_universe_document( $universe_id );
	$unsynced_index = ps_pen_paper_physics_source_index( $universe_id );
	$check( ! is_wp_error( $unsynced_index ) && $unsynced_index['symbol_index_sync_required'],
		'New universes did not report that their symbol index needs synchronization.' );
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
		'values' => array( $field_id => '5' ),
	), '0', '1' );
	$check( is_int( $character_id ), 'V2 test character could not be created.' );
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
	$check( ! is_wp_error( $details ) && 12 === $details['state'][ 'actor:' . $field_id ], 'V2 preview did not resolve UUID operands and effect targets.' );

	$token = wp_generate_uuid4();
	$preview = array(
		'user_id' => $user_id,
		'universe_id' => $universe_id,
		'expires' => time() + 300,
		'program_id' => $program_id,
		'revision' => $revision,
		'epoch' => $epoch,
		'participants' => $participants,
		'details' => $details,
	);
	$check( set_transient( 'pspp_program_preview_' . $token, $preview, 300 ), 'V2 preview could not be stored.' );
	$check( true === ps_pen_paper_execute_program_character_preview( $universe_id, $token, $program, $participants, INF ),
		'V2 preview execution failed.' );
	$state = ps_pen_paper_raw_character_state( $character_id );
	$check( 7 === $state['active']['values'][ $field_id ], 'V2 effect was not applied.' );

	$events = ps_pen_paper_get_events( ps_pen_paper_get_universe( $universe_id ) );
	$check( ! is_wp_error( $events ), 'V2 execution history could not be read.' );
	$receipts = array_values( array_filter( $events['events'], static function ( $event ) use ( $token ) {
		return 'physics_executed' === $event['kind'] && $token === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $receipts ) && ps_pen_paper_valid_physics_execution_event( $receipts[0] ),
		'V2 execution receipt was not persisted or validated.' );
} finally {
	wp_set_current_user( $original_user );
	if ( '' !== $token ) { delete_transient( 'pspp_program_preview_' . $token ); }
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
	if ( is_int( $user_id ) && $user_id > 0 ) { is_multisite() ? wpmu_delete_user( $user_id ) : wp_delete_user( $user_id ); }
}

WP_CLI::success( 'Universe physics V2 program, effect and receipt passed.' );
