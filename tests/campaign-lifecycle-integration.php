<?php
/**
 * Run with WP-CLI against a disposable development site.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
ps_pen_paper_register_campaign_type();
ps_pen_paper_register_event_type();
ps_pen_paper_register_universe_type();
register_post_type( 'psource_wiki', array( 'public' => false ) );
$original_user = get_current_user_id();
$users = array();
$posts = array();
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'gm', 'player', 'other' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-lifecycle-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( ! is_wp_error( $id ), 'User creation failed.' );
		$users[ $role ] = $id;
	}
	wp_set_current_user( $users['gm'] );
	$id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_title' => 'Lifecycle fixture', 'post_author' => $users['gm'] ), true );
	$check( ! is_wp_error( $id ) && $id > 0, 'Campaign creation failed.' );
	$id = (int) $id;
	$posts[] = $id;
	add_post_meta( $id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $id, '_pspp_player', (string) $users['player'] );
	add_post_meta( $id, '_pspp_invitations', array( 'revision' => 1, 'users' => array( $users['other'] ) ) );
	$round_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_title' => 'Lifecycle round', 'post_author' => $users['gm'] ), true );
	$check( ! is_wp_error( $round_id ) && $round_id > 0, 'Round creation failed.' );
	$round_id = (int) $round_id;
	$posts[] = $round_id;
	add_post_meta( $round_id, '_pspp_play_round', array( 'revision' => 1, 'source_id' => $id, 'mode' => 'guided', 'status' => 'lobby',
		'host_id' => $users['gm'], 'adventure_id' => 0, 'run_id' => 0, 'participants' => array() ) );
	$check( ps_pen_paper_campaign_lifecycle_default() === ps_pen_paper_campaign_lifecycle( $id ), 'Existing campaigns are not active.' );
	wp_set_current_user( $users['player'] );
	$check( ps_pen_paper_get_campaign( $id ) && is_wp_error( ps_pen_paper_change_campaign_lifecycle( $id, 'draft', '0' ) ), 'Player access or authorization failed.' );
	wp_set_current_user( $users['gm'] );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $id, 'draft', '0' ), 'Draft transition failed.' );
	$initial = ps_pen_paper_campaign_lifecycle_default();
	$draft = ps_pen_paper_campaign_lifecycle( $id );
	$record = array( 'parent_id' => $id );
	$check( ps_pen_paper_prepare_import_event_snapshot_valid( 'campaign_lifecycle_saved', $initial, array(), $record, array() ) &&
		ps_pen_paper_prepare_import_event_snapshot_valid( 'campaign_lifecycle_saved', $draft, array(), $record, array() ) &&
		in_array( '_pspp_campaign_lifecycle', ps_pen_paper_prepare_import_type_meta()['pspp_campaign'], true ),
		'Lifecycle metadata or history cannot be imported.' );
	$export = ps_pen_paper_export_campaign( $id, 'local' );
	$check( is_array( $export ), 'Draft campaign export failed.' );
	$roots = array_values( array_filter( $export['payload']['records'], static function ( $row ) use ( $id ) { return $id === $row['id']; } ) );
	$check( 1 === count( $roots ) && $draft === ps_pen_paper_export_meta( $roots[0], '_pspp_campaign_lifecycle' ), 'Draft status missing from export.' );
	$parsed = ps_pen_paper_parse_import( json_encode( $export, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	$check( is_array( $parsed ), 'Draft export could not be parsed.' );
	$options = array( 'operation' => 'copy', 'target_id' => 0, 'universe_mode' => 'none', 'universe_id' => 0, 'users' => array(), 'bases' => array() );
	foreach ( $parsed['users'] as $user_id => $requirement ) { $options['users'][ $user_id ] = $user_id; }
	$map = array(); $next = 100000;
	foreach ( array_keys( $parsed['records'] ) as $source_id ) { $map[ $source_id ] = $next++; }
	$prepared = ps_pen_paper_prepare_import( $parsed, $options, $map );
	$check( is_array( $prepared ), 'Draft export could not be prepared for import: ' . ( is_wp_error( $prepared ) ? $prepared->get_error_message() : '' ) );
	$prepared_meta = array_column( $prepared[ $id ]['meta'], 'value', 'key' );
	$check( $draft === $prepared_meta['_pspp_campaign_lifecycle'], 'Import preparation changed the draft status.' );
	$duplicate = array( 'revision' => 999, 'status' => 'active', 'previous' => '' );
	add_post_meta( $id, '_pspp_campaign_lifecycle', $duplicate );
	$check( is_wp_error( ps_pen_paper_campaign_lifecycle( $id ) ) && ! ps_pen_paper_get_campaign( $id ), 'Duplicate lifecycle metadata did not fail closed.' );
	delete_post_meta( $id, '_pspp_campaign_lifecycle', $duplicate );
	$check( $draft === ps_pen_paper_campaign_lifecycle( $id ), 'Removing duplicate fixture changed the stored lifecycle.' );
	$check( is_wp_error( ps_pen_paper_change_campaign_lifecycle( $id, 'publish', '0' ) ), 'Stale revision accepted.' );
	$check( ps_pen_paper_get_campaign( $id ) && ps_pen_paper_get_campaign( $round_id ), 'GM lost access to draft.' );
	wp_set_current_user( $users['player'] );
	$check( ! ps_pen_paper_get_campaign( $id ) && ! ps_pen_paper_get_campaign( $round_id ) && ! ps_pen_paper_get_campaigns(), 'Draft leaked to player or round remained accessible.' );
	wp_set_current_user( $users['other'] );
	$check( ! ps_pen_paper_profile_invitations()['received'], 'Draft leaked through invitations.' );
	wp_set_current_user( $users['gm'] );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $id, 'trash', '1' ), 'Trash transition failed.' );
	$check( 'draft' === ps_pen_paper_campaign_lifecycle( $id )['previous'], 'Previous status was not recorded.' );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $id, 'restore', '2' ), 'Restore failed.' );
	$check( 'draft' === ps_pen_paper_campaign_lifecycle( $id )['status'], 'Restore did not preserve draft.' );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $id, 'publish', '3' ), 'Publish failed.' );
	wp_set_current_user( $users['player'] );
	$check( ps_pen_paper_get_campaign( $id ) && ps_pen_paper_get_campaign( $round_id ), 'Published campaign did not become accessible.' );
	wp_set_current_user( $users['gm'] );
	$events = ps_pen_paper_get_events( ps_pen_paper_get_campaign( $id ) );
	$check( ! is_wp_error( $events ) && 'campaign_lifecycle_saved' === $events['events'][0]['kind'], 'Lifecycle event is missing or invalid.' );
	$universe_id = wp_insert_post( array( 'post_type' => 'pspp_universe', 'post_status' => 'private', 'post_title' => 'Wiki world', 'post_author' => $users['gm'] ), true );
	$check( ! is_wp_error( $universe_id ) && $universe_id > 0, 'Wiki universe creation failed.' );
	$universe_id = (int) $universe_id; $posts[] = $universe_id;
	add_post_meta( $universe_id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Wiki world', 'description' => '' ) );
	add_post_meta( $id, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe_id, 'name' => 'Wiki world' ) );
	$article_id = wp_insert_post( array( 'post_type' => 'psource_wiki', 'post_status' => 'publish', 'post_title' => 'Published rule' ), true );
	$check( ! is_wp_error( $article_id ) && $article_id > 0, 'Wiki article creation failed.' );
	$article_id = (int) $article_id; $posts[] = $article_id;
	add_post_meta( $article_id, '_pspp_wiki_sync_universe', (string) $universe_id );
	add_post_meta( $article_id, '_pspp_wiki_managed', array( 'owner' => array( $universe_id, $id, 'rule:fixture' ),
		'domain' => 'rules', 'title' => 'Published rule', 'section_hash' => str_repeat( 'a', 64 ), 'hash' => str_repeat( 'b', 64 ),
		'terms' => array(), 'pending' => null, 'published' => true ) );
	$managed = get_post_meta( $article_id, '_pspp_wiki_managed', true );
	$managed['owner'][1] = $round_id;
	update_post_meta( $article_id, '_pspp_wiki_managed', $managed );
	$result = ps_pen_paper_change_campaign_lifecycle( $id, 'draft', '4' );
	$check( is_wp_error( $result ) && 'wiki_published' === $result->get_error_code(), 'Published round article did not prevent the campaign draft.' );
	$managed['owner'][1] = $id;
	update_post_meta( $article_id, '_pspp_wiki_managed', $managed );
	$result = ps_pen_paper_change_campaign_lifecycle( $id, 'draft', '4' );
	$check( is_wp_error( $result ) && 'wiki_published' === $result->get_error_code() && 'active' === ps_pen_paper_campaign_lifecycle( $id )['status'],
		'Published wiki article did not prevent an unsafe draft transition.' );
	delete_post_meta( $id, '_pspp_universe_link' );
	$result = ps_pen_paper_change_campaign_lifecycle( $id, 'draft', '4' );
	$check( is_wp_error( $result ) && 'wiki_published' === $result->get_error_code(), 'Published article from a previous universe was overlooked.' );
	add_post_meta( $id, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe_id, 'name' => 'Wiki world' ) );
	wp_update_post( array( 'ID' => $article_id, 'post_status' => 'draft' ) );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $id, 'draft', '4' ), 'Draft remained blocked after the wiki article was withdrawn.' );
	echo "Campaign lifecycle integration passed.\n";
} finally {
	wp_set_current_user( $original_user );
	foreach ( $posts as $post_id ) {
		foreach ( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'any', 'post_parent' => $post_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $event_id ) { wp_delete_post( $event_id, true ); }
		wp_delete_post( $post_id, true );
	}
	foreach ( $users as $user_id ) { wp_delete_user( $user_id ); }
}
