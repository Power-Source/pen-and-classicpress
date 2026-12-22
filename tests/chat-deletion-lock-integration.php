<?php
/** Run with WP-CLI against a disposable site with PS Chat and this plugin active. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
if ( ! function_exists( 'psource_chat_session_access' ) || ! function_exists( 'ps_pen_paper_chat_access' ) ) {
	throw new RuntimeException( 'PS Chat and PS Pen & Desktop must both be active.' );
}
global $wpdb;
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$original_user = get_current_user_id();
$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$check( ! empty( $admins ), 'An administrator is required for the fixture.' );
wp_set_current_user( (int) $admins[0] );
$id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => get_current_user_id(), 'post_title' => 'Chat lock integration fixture' ), true );
$check( is_int( $id ), 'Fixture campaign creation failed.' );
$connection = null;
$chat_id = ps_pen_paper_chat_id( $id );
$chat_table = $wpdb->base_prefix . 'psource_chat_message';
$upload = wp_get_upload_dir();
$directory = $upload['basedir'] . '/psource-chat-files/' . $chat_id;
$file = $directory . '/fixture.txt';
try {
	$parts = $wpdb->parse_db_host( DB_HOST );
	$check( is_array( $parts ), 'Could not parse test database connection.' );
	$connection = new mysqli( $parts[0], DB_USER, DB_PASSWORD, DB_NAME, $parts[1], $parts[2] );
	$check( ! $connection->connect_error, 'Second test connection failed.' );
	$lock = $connection->real_escape_string( ps_pen_paper_scope_lock_name( $id ) );
	$session = array( 'id' => $chat_id, 'blog_id' => get_current_blog_id(),
		'session_type' => 'page', 'access_provider' => 'ps-pen-paper' );
	if ( ! defined( 'DOING_AJAX' ) ) { define( 'DOING_AJAX', true ); }
	$check( psource_chat_session_access( $session ), 'PS Chat denied an authorized session.' );
	$result = $connection->query( "SELECT GET_LOCK('$lock',0)" )->fetch_row();
	$check( '0' === $result[0], 'The actual PS Chat access filter did not hold the campaign lock.' );
	ps_pen_paper_chat_release_scopes();
	$result = $connection->query( "SELECT GET_LOCK('$lock',0)" )->fetch_row();
	$check( '1' === $result[0] && ! psource_chat_session_access( $session ), 'PS Chat allowed access while deletion held the lock.' );
	$connection->query( "SELECT RELEASE_LOCK('$lock')" );
	$stored = $wpdb->insert( $chat_table, array(
		'blog_id' => get_current_blog_id(), 'chat_id' => $chat_id, 'session_type' => 'page',
		'name' => 'Test', 'avatar' => '', 'auth_hash' => 'test', 'user_type' => 'wordpress',
		'ip_address' => '', 'message' => 'Retained test message', 'log_id' => 0,
	) );
	$check( 1 === $stored, 'Real PS Chat message fixture failed: ' . $wpdb->last_error );
	$check( wp_mkdir_p( $directory ) && false !== file_put_contents( $file, 'Retained test file' ), 'Chat file fixture failed.' );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $id, 'trash', '0' ), 'Could not trash chat fixture campaign.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $id, 'pspp_campaign', '1', 'confirmed' ) ) && get_post( $id ),
		'Campaign with chat data was removed without retention confirmation.' );
	$check( 1 === $wpdb->delete( $chat_table, array( 'blog_id' => get_current_blog_id(), 'chat_id' => $chat_id, 'session_type' => 'page' ) ), 'Chat message fixture cleanup failed.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $id, 'pspp_campaign', '1', 'confirmed' ) ) && get_post( $id ),
		'An unindexed chat file was ignored.' );
	$check( 1 === $wpdb->insert( $chat_table, array(
		'blog_id' => get_current_blog_id(), 'chat_id' => $chat_id, 'session_type' => 'page',
		'name' => 'Test', 'avatar' => '', 'auth_hash' => 'test', 'user_type' => 'wordpress',
		'ip_address' => '', 'message' => 'Retained test message', 'log_id' => 0,
	) ), 'Chat message fixture recreation failed.' );
	$check( true === ps_pen_paper_permanently_delete( $id, 'pspp_campaign', '1', 'confirmed', false, false, false, true ) &&
		'1' === $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$chat_table` WHERE blog_id=%d AND chat_id=%s", get_current_blog_id(), $chat_id ) ) &&
		is_file( $file ) && 'Retained test file' === file_get_contents( $file ) &&
		! psource_chat_session_access( $session ), 'Confirmed deletion did not preserve the chat or revoke table access.' );
	echo "PS Chat deletion lock integration passed.\n";
} finally {
	ps_pen_paper_chat_release_scopes();
	if ( $connection ) { $connection->close(); }
	$wpdb->delete( $chat_table, array( 'blog_id' => get_current_blog_id(), 'chat_id' => $chat_id, 'session_type' => 'page' ) );
	if ( is_file( $file ) ) { unlink( $file ); }
	if ( is_dir( $directory ) ) { rmdir( $directory ); }
	if ( get_post( $id ) ) { wp_delete_post( $id, true ); }
	wp_set_current_user( $original_user );
}
