<?php
/**
 * Run with WP-CLI against a development site. Removes its own fixtures.
 * Prüft, dass gespeicherte Physikregeln auf echte Karten-Pings und Gruppenmarkierungen reagieren.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
ps_pen_paper_register_campaign_type();
ps_pen_paper_register_character_type();
ps_pen_paper_register_scene_type();
ps_pen_paper_register_asset_type();
ps_pen_paper_register_event_type();

$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$ok = static function ( $result, $message ) use ( $check ) {
	$check( ! is_wp_error( $result ), $message . ( is_wp_error( $result ) ? ': ' . $result->get_error_message() : '' ) );
	return $result;
};
$call = static function ( $campaign_id, $input ) {
	$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $campaign_id . '/map' );
	$request->set_header( 'X-PSPP-View', 'lead' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $input ) );
	return rest_do_request( $request );
};
$original_user = get_current_user_id(); $users = array(); $parents = array(); $path = '';
try {
	foreach ( array( 'gm', 'player' ) as $role ) {
		$users[ $role ] = $ok( wp_insert_user( array( 'user_login' => 'pspp-mapphys-' . $role . '-' . wp_generate_password( 10, false ),
			'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) ), 'Create test account' );
	}
	wp_set_current_user( $users['gm'] ); wp_get_current_user()->add_cap( 'ps_pen_paper_create_campaigns' );
	$world_id = $ok( ps_pen_paper_save_universe( 0, array( 'name' => 'Map physics fixture', 'description' => '' ), '0' ), 'Create universe' );
	$parents[] = $world_id;
	$revision = static function () use ( $world_id ) { return (string) ps_pen_paper_universe_document( $world_id )['revision']; };
	$rules = $ok( ps_pen_paper_save_rules( $world_id, array( 'name' => 'Map rules', 'description' => '', 'dice' => array( '6' ), 'roll_visibilities' => array( 'group' ),
		'fields' => array( array( 'id' => '', 'label' => 'Mut', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '20', 'start' => '2' ) ) ), '0' ), 'Save rules' );
	$field = $rules['fields'][0]['id'];
	$campaign_id = $ok( wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Map physics campaign' ), true ), 'Create campaign' );
	$parents[] = $campaign_id;
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['player'] );
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$ok( ps_pen_paper_save_universe_link( $campaign_id, $world_id, '0', $revision(), 'confirmed' ), 'Link universe' );
	$ok( ps_pen_paper_adopt_universe_rules( $campaign_id, (string) ps_pen_paper_get_universe_link( $campaign_id )['revision'], 'confirmed' ), 'Adopt rules' );
	$character_id = $ok( ps_pen_paper_save_character( $campaign_id, 0, $users['player'], array( 'name' => 'Karten-Figur', 'values' => array( $field => '2' ) ), '0', '1' ), 'Create character' );
	if ( ps_pen_paper_character_state( $campaign, get_post( $character_id ) )['pending'] ?? null ) {
		$ok( ps_pen_paper_review_character( $campaign_id, $character_id, 'approve', '1' ), 'Approve character' );
	}
	$value = static function () use ( $character_id, $field ) { return ps_pen_paper_raw_character_state( $character_id )['active']['values'][ $field ]; };
	$check( 2 === $value(), 'Character did not start with the rule default.' );

	// Je Ereignis eine eigene Regel mit eigenem Wert, damit Verwechslungen auffallen.
	foreach ( array( 'map_ping' => 1, 'map_marker' => 5 ) as $event => $amount ) {
		$document = ps_pen_paper_universe_document( $world_id );
		$ok( ps_pen_paper_save_physics_trigger( $world_id, '', array( 'name' => 'Ereignis ' . $event, 'event' => $event, 'tags' => array(), 'property' => '', 'operator' => 'any', 'value' => 0 ), (string) $document['revision'] ), 'Save trigger ' . $event );
		$document = ps_pen_paper_universe_document( $world_id );
		$trigger_id = null;
		foreach ( $document['physics_triggers'] as $id => $trigger ) { if ( $event === $trigger['event'] && 'Ereignis ' . $event === $trigger['name'] ) { $trigger_id = $id; } }
		$check( is_string( $trigger_id ), 'Trigger id missing.' );
		$ok( ps_pen_paper_save_universe_physics_program( $world_id, '', array( 'version' => 2, 'name' => 'Wirkung ' . $event, 'description' => 'Reagiert auf ' . $event . '.', 'steps' => array(
			array( 'type' => 'global', 'enabled' => true, 'trigger' => $trigger_id, 'priority' => 'before' ),
			array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => $amount ) ),
			array( 'type' => 'effect', 'target' => 'actor:' . $field, 'operator' => 'add' ),
		) ), (string) $document['revision'] ), 'Save rule ' . $event );
	}

	$path = wp_tempnam( 'pspp-map-physics.png' );
	file_put_contents( $path, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=' ) );
	$input = array( 'title' => 'Physikszene', 'text' => '', 'secret' => '', 'grid' => '50', 'mode' => 'interactive', 'ping' => 'all', 'tokens' => array() );
	$scene_id = $ok( ps_pen_paper_save_scene( $campaign, 0, $input, '0', $path ), 'Create scene' );
	$state = ps_pen_paper_get_scene( $campaign, $scene_id );
	$ok( ps_pen_paper_publish_scene( $campaign, $scene_id, (string) $state['revision'], 'confirmed' ), 'Publish scene' );
	$ok( ps_pen_paper_select_scene( $campaign, $scene_id, (string) ps_pen_paper_map_selection( $campaign )['revision'] ), 'Select scene' );
	$view = ps_pen_paper_map_state( $campaign )['scene'];
	$base = array( 'scene_id' => $scene_id, 'publication' => $view['publication'], 'revision' => $view['revision'], 'x' => 2500, 'y' => 2500 );

	$ping = $call( $campaign_id, array_merge( $base, array( 'operation' => 'ping' ) ) );
	$check( 200 === $ping->get_status(), 'Ping failed: ' . wp_json_encode( $ping->get_data() ) );
	$check( 3 === $value(), 'A saved rule did not react to a real map ping (value ' . $value() . ').' );

	$marker = $call( $campaign_id, array_merge( $base, array( 'operation' => 'marker_add', 'label' => 'Gruppe Nord', 'color' => '#5aa9e6', 'size' => 10 ) ) );
	$check( 200 === $marker->get_status(), 'Marker failed: ' . wp_json_encode( $marker->get_data() ) );
	$check( 8 === $value(), 'A saved rule did not react to a real group marker (value ' . $value() . ').' );

	$events = ps_pen_paper_get_events( $campaign );
	$check( ! is_wp_error( $events ), 'Campaign journal failed validation.' );
	$receipt_events = array();
	for ( $page = 1; $page <= $events['pages']; $page++ ) {
		$journal = $ok( ps_pen_paper_get_events( $campaign, $page ), 'Read journal page' );
		foreach ( $journal['events'] as $event ) {
			if ( 'physics_executed' === $event['kind'] ) {
				$check( ps_pen_paper_valid_physics_execution_event( $event ), 'Invalid physics receipt.' );
				$receipt_events[] = $event['physics']['sequence']['event']['event'];
			}
		}
	}
	$receipt_counts = array_count_values( $receipt_events );
	$check( 1 === ( $receipt_counts['map_ping'] ?? 0 ) && 1 === ( $receipt_counts['map_marker'] ?? 0 ), 'The map physics receipts were missing or duplicated.' );
	WP_CLI::success( 'Saved physics rules react to real map pings and group markers through the shared engine.' );
} finally {
	wp_set_current_user( $original_user );
	$errors = array();
	foreach ( $parents as $parent ) {
		delete_transient( 'pspp_ping_' . $parent );
		foreach ( get_posts( array( 'post_type' => array( 'pspp_scene', 'pspp_event', 'pspp_asset', 'pspp_character' ), 'post_parent' => $parent, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			if ( ! wp_delete_post( $id, true ) ) { $errors[] = 'Cannot remove child ' . $id; }
		}
		if ( ! wp_delete_post( $parent, true ) ) { $errors[] = 'Cannot remove parent ' . $parent; }
	}
	foreach ( $users as $id ) { if ( ! ( is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id ) ) ) { $errors[] = 'Cannot remove user ' . $id; } }
	if ( $path && is_file( $path ) ) { unlink( $path ); }
	if ( $errors ) { WP_CLI::warning( implode( '; ', $errors ) ); }
}
