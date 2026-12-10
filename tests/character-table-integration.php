<?php
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
ps_pen_paper_register_campaign_type();
ps_pen_paper_register_universe_type();
ps_pen_paper_register_character_type();
ps_pen_paper_register_event_type();

$original_user = get_current_user_id();
$posts = array();
$users = array();
$check = static function ( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
};
try {
	foreach ( array( 'gm', 'player', 'other', 'outsider' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-sheet-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 32 ), 'role' => 'subscriber' ) );
		$check( ! is_wp_error( $id ), 'User fixture failed.' );
		$users[ $role ] = $id;
	}
	wp_set_current_user( $users['gm'] );
	$campaign_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Inline sheet fixture' ), true );
	$check( ! is_wp_error( $campaign_id ) && $campaign_id, 'Campaign fixture failed.' );
	$posts[] = $campaign_id;
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['player'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['other'] );
	$page_id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Inline sheet test', 'post_content' => '[ps_pen_paper]' ), true );
	$check( ! is_wp_error( $page_id ) && $page_id, 'Page fixture failed.' );
	$posts[] = $page_id;
	$rules = ps_pen_paper_save_rules( $campaign_id, array( 'name' => 'Test', 'description' => '', 'dice' => array( '6' ),
		'fields' => array( array( 'id' => '', 'label' => 'Mut', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '20', 'start' => '5' ) ) ), '0' );
	$check( ! is_wp_error( $rules ), 'Rule fixture failed.' );
	$field = $rules['fields'][0]['id'];
	$character = array( 'name' => 'Held', 'values' => array( $field => '5' ) );
	$character_id = ps_pen_paper_save_character( $campaign_id, 0, $users['player'], $character, '0', '1' );
	$check( ! is_wp_error( $character_id ), 'Character fixture failed.' );
	$posts[] = $character_id;
	$api = array( 'scope_epoch' => ps_pen_paper_scope_epoch( $campaign_id ), 'player_view' => true,
		'page_id' => $page_id, 'character_id' => $character_id, 'revision' => '1', 'rules_revision' => '1',
		'complete' => 'complete', 'character' => $character );
	$api['character']['values'][ $field ] = '8';
	rest_get_server();
	ps_pen_paper_register_table_routes();
	$call = static function ( $input ) use ( $campaign_id ) {
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $campaign_id . '/character-save' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $input ) );
		return rest_do_request( $request );
	};
	wp_set_current_user( $users['player'] );
	$stale = $api; $stale['scope_epoch'] = wp_generate_uuid4();
	$check( 409 === $call( $stale )->get_status(), 'Restored scope accepted an old edit.' );
	$incomplete = $api; $incomplete['complete'] = '';
	$check( 400 === $call( $incomplete )->get_status(), 'Incomplete sheet was accepted.' );
	$forged = $api; $forged['player_view'] = false;
	$check( 403 === $call( $forged )->get_status(), 'Player accessed management view.' );
	$result = $call( $api );
	$check( 200 === $result->get_status(), 'Inline save failed: ' . wp_json_encode( $result->get_data() ) );
	$data = $result->get_data();
	$state = ps_pen_paper_raw_character_state( $character_id );
	$check( '2' === $data['revision'] && $data['pending'] && 5 === $state['active']['values'][ $field ] &&
		8 === $state['pending']['values'][ $field ] && false !== strpos( $data['html'], 'Offener Antrag' ),
		'Player edit did not preserve the approved state or return the pending state.' );
	$again = $call( $api );
	$check( 200 !== $again->get_status() && 2 === ps_pen_paper_raw_character_state( $character_id )['revision'], 'Stale revision was saved twice.' );
	$review_call = static function ( $campaign, $input ) {
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $campaign . '/character-review' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $input ) );
		return rest_do_request( $request );
	};
	$review = array( 'scope_epoch' => $api['scope_epoch'], 'player_view' => false, 'page_id' => $page_id,
		'character_id' => $character_id, 'revision' => '2', 'decision' => 'reject' );
	$check( 403 === $review_call( $campaign_id, $review )->get_status(), 'Player reviewed a character request.' );
	wp_set_current_user( $users['gm'] );
	$wrong = $review; $wrong['player_view'] = true;
	$check( 403 === $review_call( $campaign_id, $wrong )->get_status(), 'Player view reviewed a character request.' );
	$wrong = $review; $wrong['scope_epoch'] = wp_generate_uuid4();
	$check( 409 === $review_call( $campaign_id, $wrong )->get_status(), 'Stale scope reviewed a request.' );
	$result = $review_call( $campaign_id, $review );
	$check( 200 === $result->get_status() && ! $result->get_data()['pending'] &&
		5 === ps_pen_paper_raw_character_state( $character_id )['active']['values'][ $field ], 'Inline rejection changed the approved value.' );
	$check( 200 !== $review_call( $campaign_id, $review )->get_status(), 'A stale review was repeated.' );
	wp_set_current_user( $users['player'] );
	$api['revision'] = '3';
	$check( 200 === $call( $api )->get_status(), 'Could not create second review request.' );
	wp_set_current_user( $users['gm'] );
	$review['revision'] = '4'; $review['decision'] = 'approve';
	$result = $review_call( $campaign_id, $review );
	$check( 200 === $result->get_status() && ! $result->get_data()['pending'] &&
		8 === ps_pen_paper_raw_character_state( $character_id )['active']['values'][ $field ], 'Inline approval did not activate the pending values.' );
	wp_set_current_user( $users['player'] );
	$api['revision'] = '5'; $api['character']['values'][ $field ] = '9';
	$check( 200 === $call( $api )->get_status(), 'Could not create third review request.' );
	$api['revision'] = '6';
	wp_set_current_user( $users['gm'] );
	$review_html = ps_pen_paper_table_character_response( ps_pen_paper_get_campaign( $campaign_id ), get_post( $character_id ), $page_id, false )->get_data()['html'];
	$check( false !== strpos( $review_html, 'name="pspp_view" value="lead"' ), 'Refreshed review form lost its management view.' );
	$check( 403 === $call( $api )->get_status(), 'GM in player view edited another character.' );
	$api['player_view'] = false;
	$result = $call( $api );
	$check( 200 === $result->get_status() && ! $result->get_data()['pending'] &&
		9 === ps_pen_paper_raw_character_state( $character_id )['active']['values'][ $field ],
		'Management save did not use the normal approval rules.' );
	wp_set_current_user( $users['other'] );
	$api['player_view'] = true; $api['revision'] = '7';
	$check( 403 === $call( $api )->get_status(), 'Another participant edited this character.' );
	wp_set_current_user( $users['outsider'] );
	$check( 403 === $call( $api )->get_status(), 'Outsider accessed the character endpoint.' );
	get_userdata( $users['gm'] )->add_cap( 'ps_pen_paper_create_campaigns' );
	wp_set_current_user( $users['gm'] );
	$universe_id = ps_pen_paper_save_universe( 0, array( 'name' => 'Inline universe', 'description' => '' ), '0' );
	$check( ! is_wp_error( $universe_id ), 'Universe fixture failed: ' . ( is_wp_error( $universe_id ) ? $universe_id->get_error_message() : '' ) );
	$posts[] = $universe_id;
	$universe_rules = ps_pen_paper_save_rules( $universe_id, array( 'name' => 'Universe', 'description' => '', 'dice' => array( '6' ),
		'fields' => array( array( 'id' => '', 'label' => 'Mut', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '20', 'start' => '5' ),
			array( 'id' => '', 'label' => 'Ausdauer', 'type' => 'resource', 'description' => '', 'min' => '0', 'max' => '100', 'start' => '10' ) ) ), '0' );
	$check( ! is_wp_error( $universe_rules ), 'Universe rules fixture failed.' );
	$universe_field = $universe_rules['fields'][0]['id'];
	$resource = $universe_rules['fields'][1]['id'];
	$base_input = array( 'name' => 'Basis', 'values' => array( $universe_field => '5', $resource => array( 'current' => '8', 'maximum' => '10' ) ) );
	$base_id = ps_pen_paper_save_character( $universe_id, 0, $users['player'], $base_input, '0', '1' );
	$check( ! is_wp_error( $base_id ), 'Base fixture failed.' );
	$posts[] = $base_id;
	$linked_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Shared context fixture' ), true );
	$check( ! is_wp_error( $linked_id ) && $linked_id, 'Linked campaign fixture failed.' );
	$posts[] = $linked_id;
	add_post_meta( $linked_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $linked_id, '_pspp_player', (string) $users['player'] );
	$document = ps_pen_paper_universe_document( $universe_id );
	$link = ps_pen_paper_save_universe_link( $linked_id, $universe_id, '0', (string) $document['revision'], 'confirmed' );
	$check( ! is_wp_error( $link ), 'Universe link failed: ' . ( is_wp_error( $link ) ? $link->get_error_message() : '' ) );
	$adopted = ps_pen_paper_adopt_universe_rules( $linked_id, '1', 'confirmed' );
	$check( ! is_wp_error( $adopted ), 'Rule adoption failed.' );
	$shared_id = ps_pen_paper_attach_base_character( $linked_id, $base_id, '1', '1', 'shared', 'confirmed' );
	$check( ! is_wp_error( $shared_id ), 'Shared character fixture failed.' );
	$posts[] = $shared_id;
	$context = array( 'scope_epoch' => ps_pen_paper_scope_epoch( $linked_id ), 'player_view' => false, 'page_id' => $page_id,
		'character_id' => $shared_id, 'revision' => '1', 'base_revision' => '1', 'rules_revision' => '1', 'complete' => 'complete',
		'overrides' => array( $universe_field => '7' ), 'note' => 'Auflage',
		'resources' => array( $resource => array( 'mode' => 'local', 'current' => '6', 'maximum' => '10' ) ) );
	$context_call = static function ( $input ) use ( $linked_id ) {
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $linked_id . '/character-context' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $input ) );
		return rest_do_request( $request );
	};
	$base_before = ps_pen_paper_raw_character_state( $base_id );
	$wrong = $context; $wrong['base_revision'] = '0';
	$check( 200 !== $context_call( $wrong )->get_status(), 'Stale base revision was accepted.' );
	$wrong = $context; $wrong['scope_epoch'] = wp_generate_uuid4();
	$check( 409 === $context_call( $wrong )->get_status(), 'Restored campaign accepted stale context.' );
	$wrong = $context; $wrong['player_view'] = true;
	$check( 403 === $context_call( $wrong )->get_status(), 'Player view edited campaign restrictions.' );
	wp_set_current_user( $users['player'] );
	$check( 403 === $context_call( $context )->get_status(), 'Player gained context management.' );
	wp_set_current_user( $users['gm'] );
	$result = $context_call( $context );
	$check( 200 === $result->get_status(), 'Inline context failed: ' . wp_json_encode( $result->get_data() ) );
	$data = $result->get_data();
	$check( '2' === $data['revision'] && 7 === $data['context']['overrides'][ $universe_field ] &&
		6 === $data['context']['resources'][ $resource ]['current'] && $base_before === ps_pen_paper_raw_character_state( $base_id ) &&
		false !== strpos( $data['html'], '7' ), 'Context save did not update the campaign or changed its base.' );
	$check( 200 !== $context_call( $context )->get_status(), 'Stale context revision was accepted.' );
	$request_campaign = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private',
		'post_author' => $users['gm'], 'post_title' => 'Shared request fixture' ), true );
	$check( ! is_wp_error( $request_campaign ) && $request_campaign, 'Request campaign fixture failed.' );
	$posts[] = $request_campaign;
	add_post_meta( $request_campaign, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $request_campaign, '_pspp_player', (string) $users['player'] );
	$document = ps_pen_paper_universe_document( $universe_id );
	$check( ! is_wp_error( ps_pen_paper_save_universe_link( $request_campaign, $universe_id, '0', (string) $document['revision'], 'confirmed' ) ),
		'Request campaign link failed.' );
	$check( ! is_wp_error( ps_pen_paper_adopt_universe_rules( $request_campaign, '1', 'confirmed' ) ), 'Request campaign rules failed.' );
	wp_set_current_user( $users['player'] );
	$request_id = ps_pen_paper_request_base_character( $request_campaign, $base_id, '1', '1' );
	$check( ! is_wp_error( $request_id ), 'Shared base request failed.' );
	$posts[] = $request_id;
	wp_set_current_user( $users['gm'] );
	$shared_review = array( 'scope_epoch' => ps_pen_paper_scope_epoch( $request_campaign ), 'player_view' => false,
		'page_id' => $page_id, 'character_id' => $request_id, 'revision' => '1', 'decision' => 'approve' );
	$result = $review_call( $request_campaign, $shared_review );
	$check( 200 === $result->get_status() && ! $result->get_data()['pending'] &&
		null !== ps_pen_paper_raw_character_state( $request_id )['active'] &&
		$base_before === ps_pen_paper_raw_character_state( $base_id ), 'Inline shared-base approval failed or modified the base.' );
	WP_CLI::success( 'Inline character saves preserve permissions, epochs, revisions and approval semantics.' );
} finally {
	wp_set_current_user( $original_user );
	$events = $posts ? get_posts( array( 'post_type' => 'pspp_event', 'post_status' => array( 'private', 'draft' ), 'post_parent__in' => $posts, 'posts_per_page' => -1, 'fields' => 'ids' ) ) : array();
	foreach ( $events as $id ) { wp_delete_post( $id, true ); }
	foreach ( array_reverse( $posts ) as $id ) { wp_delete_post( $id, true ); }
	foreach ( $users as $id ) { wp_delete_user( $id ); }
}
