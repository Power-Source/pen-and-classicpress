<?php
/** Run with WP-CLI against a disposable site with PS Chat active. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
ps_pen_paper_register_campaign_type();
if ( ! function_exists( 'psource_chat_session_access' ) || ! function_exists( 'ps_pen_paper_chat_access' ) ||
	! method_exists( 'PSOURCE_Chat', 'delete_session_data' ) || ! class_exists( 'PSource_Chat_Upload' ) ) {
	throw new RuntimeException( 'PS Chat and PS Pen & Desktop with session cleanup support must both be active.' );
}
global $wpdb;
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$count = static function ( $table, $column, $session_id, $blog_id = null ) use ( $wpdb ) {
	$query = "SELECT COUNT(*) FROM `$table` WHERE `$column`=%s";
	$args = array( $session_id );
	if ( null !== $blog_id ) { $query .= ' AND blog_id=%d'; $args[] = $blog_id; }
	return $wpdb->get_var( $wpdb->prepare( $query, $args ) );
};
$original_user = get_current_user_id();
$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
$check( ! empty( $admins ), 'An administrator is required for the fixture.' );
wp_set_current_user( (int) $admins[0] );
$id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => get_current_user_id(), 'post_title' => 'Chat deletion integration fixture' ), true );
$check( is_int( $id ), 'Fixture campaign creation failed.' );
$connection = null;
$blog_id = get_current_blog_id();
$chat_id = ps_pen_paper_chat_id( $id );
$unrelated_chat_id = 'pspp-' . $blog_id . '-' . ( $id + 1000000 );
$message_table = $wpdb->base_prefix . 'psource_chat_message';
$log_table = $wpdb->base_prefix . 'psource_chat_log';
$users_table = $wpdb->base_prefix . 'psource_chat_users';
$session_table = $wpdb->base_prefix . 'psource_chat_sessions';
$user_sessions_table = $wpdb->base_prefix . 'psource_chat_user_sessions';
$messages_table = $wpdb->base_prefix . 'psource_chat_messages';
$file_table = $wpdb->base_prefix . 'psource_chat_files';
$upload_dir = PSource_Chat_Upload::get_upload_dir();
$directory = trailingslashit( $upload_dir ) . $chat_id;
$file = $directory . '/fixture.txt';
$file_row_id = 'pspp-fixture-' . wp_generate_password( 12, false );
$optional_rows = array();
try {
	$parts = $wpdb->parse_db_host( DB_HOST );
	$check( is_array( $parts ), 'Could not parse test database connection.' );
	$connection = new mysqli( $parts[0], DB_USER, DB_PASSWORD, DB_NAME, $parts[1], $parts[2] );
	$check( ! $connection->connect_error, 'Second test connection failed.' );
	$lock = $connection->real_escape_string( ps_pen_paper_scope_lock_name( $id ) );
	$session = array( 'id' => $chat_id, 'blog_id' => $blog_id,
		'session_type' => 'page', 'access_provider' => 'ps-pen-paper' );
	if ( ! defined( 'DOING_AJAX' ) ) { define( 'DOING_AJAX', true ); }
	$check( psource_chat_session_access( $session ), 'PS Chat denied an authorized session.' );
	$result = $connection->query( "SELECT GET_LOCK('$lock',0)" )->fetch_row();
	$check( '0' === $result[0], 'The actual PS Chat access filter did not hold the campaign lock.' );
	ps_pen_paper_chat_release_scopes();
	$result = $connection->query( "SELECT GET_LOCK('$lock',0)" )->fetch_row();
	$check( '1' === $result[0] && ! psource_chat_session_access( $session ), 'PS Chat allowed access while deletion held the lock.' );
	$connection->query( "SELECT RELEASE_LOCK('$lock')" );

	$check( 1 === $wpdb->insert( $message_table, array(
		'blog_id' => $blog_id, 'chat_id' => $chat_id, 'session_type' => 'page',
		'name' => 'Test', 'avatar' => '', 'auth_hash' => 'fixture-' . wp_generate_password( 8, false ),
		'user_type' => 'wordpress', 'ip_address' => '', 'message' => 'Fixture chat message',
		'timestamp' => current_time( 'mysql' ), 'log_id' => 0,
	) ), 'Real PS Chat message fixture failed: ' . $wpdb->last_error );
	$check( 1 === $wpdb->insert( $log_table, array(
		'blog_id' => $blog_id, 'chat_id' => $chat_id, 'session_type' => 'page',
		'box_title' => 'Fixture', 'start' => current_time( 'mysql' ), 'end' => current_time( 'mysql' ),
		'deleted' => 'no', 'archived' => 'yes',
	) ), 'Real PS Chat archive fixture failed: ' . $wpdb->last_error );
	$check( 1 === $wpdb->insert( $users_table, array(
		'blog_id' => $blog_id, 'chat_id' => $chat_id, 'auth_hash' => 'fixture-' . wp_generate_password( 8, false ),
		'name' => 'Fixture', 'avatar' => '', 'moderator' => 'no', 'entered' => current_time( 'mysql' ),
		'user_type' => 'wordpress', 'ip_address' => '',
	) ), 'Real PS Chat presence fixture failed: ' . $wpdb->last_error );
	$check( 1 === $wpdb->insert( $message_table, array(
		'blog_id' => $blog_id, 'chat_id' => $unrelated_chat_id, 'session_type' => 'page',
		'name' => 'Other', 'avatar' => '', 'auth_hash' => 'other-' . wp_generate_password( 8, false ),
		'user_type' => 'wordpress', 'ip_address' => '', 'message' => 'Unrelated chat message',
		'timestamp' => current_time( 'mysql' ), 'log_id' => 0,
	) ), 'Unrelated chat fixture failed.' );

	foreach ( array(
		$session_table => array( 'session_id' => $chat_id, 'session_type' => 'page', 'session_status' => 'active', 'session_host' => 'fixture', 'blog_id' => $blog_id ),
		$user_sessions_table => array( 'session_id' => $chat_id, 'user_id' => 0, 'user_login' => '', 'user_name' => 'Fixture',
			'user_email' => '', 'user_ip' => '', 'session_status' => 'active', 'blog_id' => $blog_id ),
		$messages_table => array( 'session_id' => $chat_id, 'session_type' => 'page', 'message_type' => 'public',
			'user_id' => 0, 'user_login' => '', 'user_name' => 'Fixture', 'user_email' => '', 'user_ip' => '',
			'message_text' => 'Fixture message', 'blog_id' => $blog_id ),
	) as $table => $row ) {
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $exists === $table ) {
			$check( 1 === $wpdb->insert( $table, $row ), 'Auxiliary PS Chat fixture failed: ' . $wpdb->last_error );
			$optional_rows[ $table ] = isset( $row['chat_id'] ) ? array( 'chat_id', $chat_id ) : array( 'session_id', $chat_id );
		}
	}
	$file_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $file_table ) ) );
	if ( $file_exists === $file_table ) {
		$check( 1 === $wpdb->insert( $file_table, array(
			'id' => $file_row_id, 'session_id' => $chat_id, 'original_name' => 'fixture.txt',
			'stored_name' => 'fixture.txt', 'mime_type' => 'text/plain', 'file_size' => 15,
			'upload_time' => current_time( 'mysql' ), 'uploader_ip' => '',
		) ), 'PS Chat file metadata fixture failed: ' . $wpdb->last_error );
		$optional_rows[ $file_table ] = array( 'session_id', $chat_id );
	}
	$check( wp_mkdir_p( $directory ) && false !== file_put_contents( $file, 'Fixture file data' ), 'Chat file fixture failed.' );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $id, 'trash', '0' ), 'Could not trash chat fixture campaign.' );

	$fail = static function ( $query ) use ( $wpdb ) {
		return 0 === strpos( $query, "DELETE FROM `$wpdb->posts`" ) ? 'THIS IS AN INTENTIONAL INVALID QUERY' : $query;
	};
	add_filter( 'query', $fail );
	$old_suppress = $wpdb->suppress_errors( true );
	try {
		$failed = ps_pen_paper_permanently_delete( $id, 'pspp_campaign', '1', 'confirmed' );
	} finally {
		$wpdb->suppress_errors( $old_suppress );
		remove_filter( 'query', $fail );
	}
	$check( is_wp_error( $failed ) && get_post( $id ) &&
		'1' === $count( $message_table, 'chat_id', $chat_id, $blog_id ) &&
		'1' === $count( $log_table, 'chat_id', $chat_id, $blog_id ) &&
		'1' === $count( $users_table, 'chat_id', $chat_id, $blog_id ) && is_file( $file ),
		'Chat records or files were not restored after transaction rollback.' );
	foreach ( $optional_rows as $table => $row ) {
		$check( '1' === $count( $table, $row[0], $row[1], $table === $file_table ? null : $blog_id ),
			'An auxiliary Chat record was not restored after rollback in ' . $table );
	}

	$check( true === ps_pen_paper_permanently_delete( $id, 'pspp_campaign', '1', 'confirmed' ),
		'Permanent deletion did not remove the chat session.' );
	$check( ! get_post( $id ) &&
		'0' === $count( $message_table, 'chat_id', $chat_id, $blog_id ) &&
		'0' === $count( $log_table, 'chat_id', $chat_id, $blog_id ) &&
		'0' === $count( $users_table, 'chat_id', $chat_id, $blog_id ) &&
		'1' === $count( $message_table, 'chat_id', $unrelated_chat_id, $blog_id ) &&
		! file_exists( $directory ) && ! is_link( $directory ) &&
		! psource_chat_session_access( $session ), 'Chat session data was not scoped, fully deleted, or access remained open.' );
	foreach ( $optional_rows as $table => $row ) {
		$check( '0' === $count( $table, $row[0], $row[1], $table === $file_table ? null : $blog_id ),
			'An auxiliary Chat session record survived in ' . $table );
	}
	echo "PS Chat deletion lock integration passed.\n";
} finally {
	ps_pen_paper_chat_release_scopes();
	if ( $connection ) { $connection->close(); }
	if ( method_exists( 'PSOURCE_Chat', 'delete_session_data' ) ) {
		PSOURCE_Chat::delete_session_data( $blog_id, $chat_id );
		PSOURCE_Chat::delete_session_data( $blog_id, $unrelated_chat_id );
	}
	if ( class_exists( 'PSource_Chat_Upload' ) ) { PSource_Chat_Upload::cleanup_session_files( $chat_id ); }
	if ( is_file( $file ) ) { unlink( $file ); }
	if ( is_dir( $directory ) ) { rmdir( $directory ); }
	if ( get_post( $id ) ) { wp_delete_post( $id, true ); }
	wp_set_current_user( $original_user );
}
