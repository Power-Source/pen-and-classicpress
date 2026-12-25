<?php
/** Run with WP-CLI --skip-plugins --skip-themes against a development site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
foreach ( array( 'campaign', 'universe', 'event' ) as $type ) { call_user_func( 'ps_pen_paper_register_' . $type . '_type' ); }
$original_user = get_current_user_id();
$users = array(); $posts = array();
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'gm', 'player' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-help-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( is_int( $id ), 'Fixture account failed.' ); $users[ $role ] = $id;
	}
	get_userdata( $users['gm'] )->add_cap( 'ps_pen_paper_create_campaigns' );
	wp_set_current_user( $users['gm'] );
	$universe_id = ps_pen_paper_save_universe( 0, array( 'name' => 'Help fixture', 'description' => '' ), '0' );
	$check( is_int( $universe_id ), 'Universe fixture failed.' ); $posts[] = $universe_id;
	$universe = ps_pen_paper_get_universe( $universe_id );
	$campaign_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Help campaign fixture' ), true );
	$check( is_int( $campaign_id ), 'Campaign fixture failed.' ); $posts[] = $campaign_id;
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['player'] );
	add_post_meta( $campaign_id, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe_id, 'name' => 'Help fixture' ) );
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$other_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Other help fixture' ), true );
	$check( is_int( $other_id ), 'Other campaign fixture failed.' ); $posts[] = $other_id;
	$other = ps_pen_paper_get_campaign( $other_id );
	$round_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Help round fixture' ), true );
	$check( is_int( $round_id ), 'Round fixture failed.' ); $posts[] = $round_id;
	add_post_meta( $round_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $round_id, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe_id, 'name' => 'Help fixture' ) );
	add_post_meta( $round_id, '_pspp_play_round', array( 'revision' => 1, 'source_id' => $campaign_id, 'mode' => 'guided', 'status' => 'active',
		'host_id' => $users['gm'], 'adventure_id' => 0, 'run_id' => 0, 'participants' => array() ) );
	$round = ps_pen_paper_get_campaign( $round_id );
	$input = array_fill_keys( array_keys( ps_pen_paper_help_contexts() ), '' );
	$input['inventory'] = 'Welt & Ausrüstung';
	$input['map'] = 'Hinweis zur Karte';
	$check( ! is_wp_error( ps_pen_paper_save_context_help( $universe, $input, '0' ) ), 'Universe help save failed.' );
	$check( ! is_wp_error( ps_pen_paper_save_style( $universe_id, ps_pen_paper_style_defaults(), '0', '', '19' ) ), 'Universe font-size fixture failed.' );
	$local = array_fill_keys( array_keys( $input ), '' ); $local['inventory'] = 'Kampagnenhinweis';
	$check( ! is_wp_error( ps_pen_paper_save_context_help( $campaign, $local, '0' ) ), 'Campaign help save failed.' );
	$expected = array( 'universe' => 'Welt & Ausrüstung', 'campaign' => 'Kampagnenhinweis' );
	$check( $expected === ps_pen_paper_context_help_additions( $round, 'inventory' ), 'Round did not inherit both help layers.' );
	$check( array( 'universe' => '', 'campaign' => '' ) === ps_pen_paper_context_help_additions( $other, 'inventory' ), 'Help leaked into another campaign.' );
	add_post_meta( $other_id, '_pspp_context_help', array( 'revision' => 0, 'texts' => array() ) );
	$check( is_wp_error( ps_pen_paper_context_help_document( $other_id ) ), 'Invalid stored revision zero was accepted.' );
	delete_post_meta( $other_id, '_pspp_context_help' );
	$check( is_wp_error( ps_pen_paper_save_context_help( $round, $local, '0' ) ), 'Round accepted a separate help configuration.' );
	$check( is_wp_error( ps_pen_paper_save_context_help( $campaign, $local, '0' ) ), 'Stale revision was accepted.' );
	$local['unknown'] = 'invalid';
	$check( is_wp_error( ps_pen_paper_save_context_help( $campaign, $local, '1' ) ), 'Unknown help context was accepted.' );
	unset( $local['unknown'] );
	$too_long = $local; $too_long['map'] = str_repeat( 'ä', 2001 );
	$check( is_wp_error( ps_pen_paper_save_context_help( $campaign, $too_long, '1' ) ), 'Text exceeding the byte limit was accepted.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( ps_pen_paper_save_context_help( $campaign, $local, '1' ) ), 'Player changed campaign help.' );
	ob_start(); ps_pen_paper_render_context_help( $round, 'inventory' ); $html = ob_get_clean();
	$check( false !== strpos( $html, 'Welt &amp; Ausrüstung' ) && false !== strpos( $html, 'Kampagnenhinweis' ) &&
		false !== strpos( $html, 'data-pspp-popup' ), 'Help layers were not escaped and rendered in a popup.' );
	wp_set_current_user( $users['gm'] );
	$local['inventory'] = 'Aktualisierter Kampagnenhinweis';
	$check( ! is_wp_error( ps_pen_paper_save_context_help( $campaign, $local, '1' ) ), 'Campaign help update failed.' );
	$check( 'Aktualisierter Kampagnenhinweis' === ps_pen_paper_context_help_additions( $round, 'inventory' )['campaign'], 'Existing round did not see updated help.' );
	$round_export = ps_pen_paper_export_campaign( $round_id, 'complete' );
	$check( ! is_wp_error( $round_export ), 'Round help backup export failed.' );
	$round_parsed = ps_pen_paper_parse_import( wp_json_encode( $round_export ) );
	$check( ! is_wp_error( $round_parsed ), 'Round help backup parse failed.' );
	$round_help = ps_pen_paper_import_meta( $round_parsed, $round_id, '_pspp_context_help' );
	$check( is_array( $round_help ) && 'Aktualisierter Kampagnenhinweis' === $round_help['texts']['inventory'], 'Round backup did not snapshot current campaign help.' );
	$round_options = array( 'operation' => 'copy', 'target_id' => 0, 'universe_mode' => 'copy', 'universe_id' => 0, 'users' => array(), 'bases' => array() );
	foreach ( $round_parsed['users'] as $user_id => $requirement ) { $round_options['users'][ $user_id ] = $user_id; }
	$round_map = array(); $next = 2000000;
	foreach ( array_keys( $round_parsed['records'] ) as $record_id ) { $round_map[ $record_id ] = $next++; }
	$round_prepared = ps_pen_paper_prepare_import( $round_parsed, $round_options, $round_map, true );
	$check( ! is_wp_error( $round_prepared ), 'Round help backup preparation failed.' );
	$round_meta = array_column( $round_prepared[ $round_id ]['meta'], 'value', 'key' );
	$check( isset( $round_meta['_pspp_context_help'] ) && $round_meta['_pspp_context_help'] === $round_help, 'Round help was lost on import.' );
	$export = ps_pen_paper_export_campaign( $campaign_id, 'complete' );
	$check( ! is_wp_error( $export ), 'Help backup export failed.' );
	$parsed = ps_pen_paper_parse_import( wp_json_encode( $export ) );
	$check( ! is_wp_error( $parsed ), 'Help backup parse failed.' );
	$event_count = 0; $historical_event = null; $historical_record = null;
	foreach ( $parsed['records'] as $record ) {
		if ( 'pspp_event' !== $record['type'] ) { continue; }
		$event = ps_pen_paper_import_meta( $parsed, $record['id'], '_pspp_event' );
		if ( 'context_help_saved' === ( $event['kind'] ?? '' ) ) {
			++$event_count; $historical_event = $event; $historical_record = $record;
		}
	}
	$check( $event_count >= 3, 'Help history was omitted from backup.' );
	$check( ps_pen_paper_prepare_import_validate_event( $historical_event, $historical_record, $parsed ), 'Valid help event was rejected.' );
	$bad_event = $historical_event; $bad_event['visibility'] = 'group';
	$check( ! ps_pen_paper_prepare_import_validate_event( $bad_event, $historical_record, $parsed ), 'Invalid help event visibility was accepted.' );
	$options = array( 'operation' => 'copy', 'target_id' => 0, 'universe_mode' => 'copy', 'universe_id' => 0, 'users' => array(), 'bases' => array() );
	foreach ( $parsed['users'] as $user_id => $requirement ) { $options['users'][ $user_id ] = $user_id; }
	$map = array(); $next = 1000000;
	foreach ( array_keys( $parsed['records'] ) as $record_id ) { $map[ $record_id ] = $next++; }
	$prepared = ps_pen_paper_prepare_import( $parsed, $options, $map, true );
	$check( ! is_wp_error( $prepared ), 'Help backup preparation failed.' );
	foreach ( array( $campaign_id, $universe_id ) as $id ) {
		$metadata = array_column( $prepared[ $id ]['meta'], 'value', 'key' );
		$check( isset( $metadata['_pspp_context_help'] ), 'Help document was lost during import preparation.' );
	}
	$universe_meta = array_column( $prepared[ $universe_id ]['meta'], 'value', 'key' );
	$check( 19 === $universe_meta['_pspp_style']['font_size'], 'Font size was lost during backup preparation.' );
	WP_CLI::success( 'Context help permissions, inheritance, escaping and backup passed.' );
} finally {
	wp_set_current_user( $original_user );
	foreach ( $posts as $id ) {
		foreach ( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'any', 'post_parent' => $id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $event ) { wp_delete_post( $event, true ); }
		wp_delete_post( $id, true );
	}
	foreach ( $users as $id ) {
		if ( is_multisite() ) { wpmu_delete_user( $id ); } else { wp_delete_user( $id ); }
	}
}
