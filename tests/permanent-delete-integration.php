<?php
/** Run with WP-CLI against a disposable development site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
foreach ( array( 'campaign', 'universe', 'event', 'character', 'asset' ) as $type ) {
	call_user_func( 'ps_pen_paper_register_' . $type . '_type' );
}
register_post_type( 'psource_wiki', array( 'public' => false ) );
$original_user = get_current_user_id();
$posts = array(); $users = array();
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
global $wpdb;
try {
	foreach ( array( 'owner', 'other' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-delete-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( is_int( $id ), 'User creation failed.' ); $users[ $role ] = $id;
	}
	get_userdata( $users['owner'] )->add_cap( 'ps_pen_paper_create_campaigns' );
	wp_set_current_user( $users['owner'] );
	$world = ps_pen_paper_save_universe( 0, array( 'name' => 'Delete world', 'description' => '' ), '0' );
	$other_world = ps_pen_paper_save_universe( 0, array( 'name' => 'Other world', 'description' => '' ), '0' );
	$check( is_int( $world ) && is_int( $other_world ), 'World creation failed.' ); $posts[] = $world; $posts[] = $other_world;
	$campaign = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['owner'], 'post_title' => 'Delete campaign' ), true );
	$round = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['other'], 'post_title' => 'Delete round' ), true );
	$check( is_int( $campaign ) && is_int( $round ), 'Campaign or round creation failed.' ); $posts[] = $campaign; $posts[] = $round;
	add_post_meta( $campaign, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $world, 'name' => 'Delete world' ) );
	add_post_meta( $round, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $other_world, 'name' => 'Other world' ) );
	add_post_meta( $round, '_pspp_play_round', array( 'revision' => 1, 'source_id' => $campaign, 'mode' => 'guided', 'status' => 'lobby',
		'host_id' => $users['owner'], 'adventure_id' => 0, 'run_id' => 0, 'participants' => array() ) );
	$asset = wp_insert_post( array( 'post_type' => 'pspp_asset', 'post_status' => 'private', 'post_parent' => $round, 'post_title' => 'Fixture asset' ), true );
	$base = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $world, 'post_title' => 'Fixture base' ), true );
	$check( is_int( $asset ) && is_int( $base ), 'Child creation failed.' ); $posts[] = $asset; $posts[] = $base;
	add_post_meta( $asset, '_pspp_test', 'private fixture' ); add_post_meta( $base, '_pspp_test', 'private fixture' );
	$epoch_scope = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private',
		'post_author' => $users['owner'], 'post_title' => 'Epoch lookup fixture' ), true );
	$check( is_int( $epoch_scope ), 'Epoch scope creation failed.' ); $posts[] = $epoch_scope;
	$epoch_child = wp_insert_post( array( 'post_type' => 'pspp_asset', 'post_status' => 'private', 'post_parent' => $epoch_scope,
		'post_title' => 'Epoch child fixture' ), true );
	$check( is_int( $epoch_child ), 'Epoch child creation failed.' ); $posts[] = $epoch_child;
	$unrelated_child = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_parent' => $epoch_scope,
		'post_title' => 'Epoch unrelated fixture' ), true );
	$check( is_int( $unrelated_child ), 'Unrelated post creation failed.' ); $posts[] = $unrelated_child;
	add_post_meta( $epoch_child, '_pspp_test', 'old' );
	$check( 'old' === get_post_meta( $epoch_child, '_pspp_test', true ), 'Epoch fixture metadata failed.' );
	$check( 1 === $wpdb->update( $wpdb->postmeta, array( 'meta_value' => 'new' ),
		array( 'post_id' => $epoch_child, 'meta_key' => '_pspp_test' ) ), 'Direct metadata change failed.' );
	$before_queries = $wpdb->num_queries;
	$loaded_child = ps_pen_paper_record_post( $epoch_child );
	$lookup_queries = $wpdb->num_queries - $before_queries;
	$check( $loaded_child instanceof WP_Post && ! property_exists( $loaded_child, '__pspp_epoch_value' ) && 1 === $lookup_queries &&
		'new' === get_post_meta( $epoch_child, '_pspp_test', true ), 'Record lookup did not combine the epoch check or refresh metadata.' );
	$epoch = wp_generate_uuid4();
	add_post_meta( $epoch_scope, '_pspp_import_epoch', $epoch );
	$check( ! ps_pen_paper_record_post( $epoch_child ), 'Changed scope epoch was not detected.' );
	$check( ps_pen_paper_scope_observe( $epoch_scope, true ) && ps_pen_paper_record_post( $epoch_child ) &&
		ps_pen_paper_record_post( $epoch_scope ), 'Reset epoch was not accepted for both child and scope.' );
	add_post_meta( $epoch_scope, '_pspp_import_epoch', wp_generate_uuid4() );
	$check( ! ps_pen_paper_record_post( $epoch_child ) && ps_pen_paper_record_post( $unrelated_child ),
		'Duplicate epoch was accepted or affected an unrelated post type.' );
	delete_post_meta( $epoch_scope, '_pspp_import_epoch' );
	add_post_meta( $epoch_scope, '_pspp_import_epoch', 'invalid' );
	$check( ! ps_pen_paper_record_post( $epoch_scope ), 'Invalid scope epoch was accepted.' );
	delete_post_meta( $epoch_scope, '_pspp_import_epoch' );
	$check( ps_pen_paper_scope_observe( $epoch_scope, true ) && ps_pen_paper_record_post( $epoch_child ),
		'Record lookup did not recover after the epoch was reset.' );
	add_post_meta( $epoch_child, '_pspp_import_epoch', 'invalid' );
	$check( 1 === $wpdb->update( $wpdb->posts, array( 'post_type' => 'pspp_Campaign' ), array( 'ID' => $epoch_child ) ) &&
		ps_pen_paper_record_post( $epoch_child ), 'Mixed-case child type was treated as a scope root.' );
	$check( 1 === $wpdb->update( $wpdb->posts, array( 'post_type' => 'pspp_asset' ), array( 'ID' => $epoch_child ) ),
		'Could not restore the child fixture type.' );
	delete_post_meta( $epoch_child, '_pspp_import_epoch' );
	$check( ! ps_pen_paper_record_post( 0 ), 'Missing record was returned.' );
	$fail_lookup = static function ( $query ) {
		return false !== strpos( $query, '__pspp_epoch_id' ) ? 'THIS IS AN INTENTIONAL INVALID QUERY' : $query;
	};
	add_filter( 'query', $fail_lookup );
	$old_suppress = $wpdb->suppress_errors( true );
	try { $failed_lookup = ps_pen_paper_record_post( $epoch_child ); }
	finally { $wpdb->suppress_errors( $old_suppress ); remove_filter( 'query', $fail_lookup ); }
	$check( null === $failed_lookup, 'Failed record and epoch lookup returned a record.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '0', 'confirmed' ) ), 'Active campaign could be deleted.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '0', '' ) ), 'Unconfirmed deletion accepted.' );
	$check( true === ps_pen_paper_change_universe_lifecycle( $world, 'trash', '1', 'keep', 'confirmed' ), 'World trash failed.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $world, 'pspp_universe', '2', 'confirmed' ) ), 'World with retained campaign deleted.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $world, 'pspp_universe', '2', 'confirmed', true ) ), 'Active retained campaign deleted with world.' );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $campaign, 'trash', '0' ), 'Campaign trash failed.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '0', 'confirmed' ) ), 'Stale campaign deletion accepted.' );
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '1', 'confirmed' ) ), 'Unrelated user deleted campaign.' );
	wp_set_current_user( $users['owner'] );
	$wiki = wp_insert_post( array( 'post_type' => 'psource_wiki', 'post_status' => 'draft', 'post_title' => 'Independent Wiki article' ), true );
	$check( is_int( $wiki ), 'Wiki creation failed.' ); $posts[] = $wiki;
	add_post_meta( $wiki, '_pspp_wiki_managed', array( 'owner' => array( $other_world, $round, 'rule:fixture' ),
		'domain' => 'rules', 'title' => 'Rule', 'section_hash' => str_repeat( 'a', 64 ), 'hash' => str_repeat( 'b', 64 ),
		'terms' => array(), 'pending' => null, 'published' => false ) );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '1', 'confirmed' ) ) && get_post( $round ),
		'Linked foreign Wiki article was ignored or partial deletion occurred.' );
	$check( wp_delete_post( $wiki, true ) instanceof WP_Post, 'Wiki fixture cleanup failed.' );
	$shared = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $other_world, 'post_title' => 'Retained shared character' ), true );
	$check( is_int( $shared ), 'Shared character creation failed.' ); $posts[] = $shared;
	add_post_meta( $shared, '_pspp_character', array( 'context' => array( 'mode' => 'shared', 'universe_id' => $world, 'source_id' => $base ) ) );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $world, 'pspp_universe', '2', 'confirmed', true ) ) && get_post( $base ),
		'Retained shared character was ignored or its base was removed.' );
	$check( wp_delete_post( $shared, true ) instanceof WP_Post, 'Shared character fixture cleanup failed.' );
	$payload = array( 'fixture' => 'private backup' );
	$hash = hash( 'sha256', json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
	$backup = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'draft', 'post_title' => 'Protected backup',
		'post_content' => json_encode( array( 'payload' => $payload, 'payload_sha256' => $hash ) ) ), true );
	$check( is_int( $backup ), 'Backup creation failed.' ); $posts[] = $backup;
	add_post_meta( $backup, '_pspp_import_backup', array( 'campaign_id' => $campaign, 'owners' => array( $users['other'] ), 'payload_sha256' => $hash ) );
	add_post_meta( $backup, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $world, 'name' => 'Delete world' ) );
	$backup_child = wp_insert_post( array( 'post_type' => 'pspp_asset', 'post_status' => 'private', 'post_parent' => $backup, 'post_title' => 'Backup image' ), true );
	$check( is_int( $backup_child ), 'Backup child creation failed.' ); $posts[] = $backup_child;
	$check( ! in_array( $backup, ps_pen_paper_universe_lifecycle_campaigns( $world, false ), true ), 'Backup was treated as a live campaign.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '1', 'confirmed' ) ) && get_post( $campaign ),
		'Protected backup was ignored or the campaign was removed.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $world, 'pspp_universe', '2', 'confirmed', true ) ) && get_post( $world ) && get_post( $backup_child ),
		'World cascade deleted an unconfirmed backup or its contents.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '1', 'confirmed', false, true ) ) && get_post( $backup ),
		'Backup was deleted without its owner’s authorization.' );
	update_post_meta( $backup, '_pspp_import_backup', array( 'campaign_id' => $campaign, 'owners' => array( $users['owner'] ), 'payload_sha256' => $hash ) );
	$round_backup = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'draft', 'post_title' => 'Round backup',
		'post_content' => json_encode( array( 'payload' => $payload, 'payload_sha256' => $hash ) ) ), true );
	$check( is_int( $round_backup ), 'Round backup creation failed.' ); $posts[] = $round_backup;
	add_post_meta( $round_backup, '_pspp_import_backup', array( 'campaign_id' => $round, 'owners' => array( $users['owner'] ), 'payload_sha256' => $hash ) );
	add_post_meta( $round_backup, '_pspp_play_round', get_post_meta( $round, '_pspp_play_round', true ) );
	$foreign = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_parent' => $campaign, 'post_title' => 'Foreign child' ), true );
	$check( is_int( $foreign ), 'Foreign child creation failed.' ); $posts[] = $foreign;
	$check( is_wp_error( ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '1', 'confirmed', false, true ) ) && get_post( $foreign ),
		'Foreign child was ignored or removed.' );
	$check( wp_delete_post( $foreign, true ) instanceof WP_Post, 'Foreign child fixture cleanup failed.' );
	$fail = static function ( $query ) use ( $wpdb ) {
		return 0 === strpos( $query, "DELETE FROM `$wpdb->posts`" ) ? 'THIS IS AN INTENTIONAL INVALID QUERY' : $query;
	};
	add_filter( 'query', $fail );
	$old_suppress = $wpdb->suppress_errors( true );
	$failed = ps_pen_paper_permanently_delete( $campaign, 'pspp_campaign', '1', 'confirmed', false, true );
	$wpdb->suppress_errors( $old_suppress ); remove_filter( 'query', $fail );
	$check( is_wp_error( $failed ) && get_post( $campaign ) && get_post( $round ) && 'private fixture' === get_post_meta( $asset, '_pspp_test', true ),
		'Failed deletion did not roll back posts and metadata.' );
	$delete_order = array();
	$record_delete = static function ( $id ) use ( &$delete_order ) { $delete_order[] = $id; };
	add_action( 'deleted_post', $record_delete );
	$world_deleted = ps_pen_paper_permanently_delete( $world, 'pspp_universe', '2', 'confirmed', true, true );
	remove_action( 'deleted_post', $record_delete );
	$check( true === $world_deleted, 'Confirmed world cascade failed.' );
	$check( end( $delete_order ) === $world && false !== array_search( $asset, $delete_order, true ) &&
		false !== array_search( $round, $delete_order, true ) && false !== array_search( $backup_child, $delete_order, true ) &&
		false !== array_search( $backup, $delete_order, true ) && array_search( $asset, $delete_order, true ) < array_search( $round, $delete_order, true ) &&
		array_search( $backup_child, $delete_order, true ) < array_search( $backup, $delete_order, true ),
		'Deletion hooks did not observe children before roots or the selected universe last.' );
	foreach ( array( $world, $campaign, $round, $asset, $base, $backup, $backup_child, $round_backup ) as $removed ) {
		$check( ! get_post( $removed ) && ! get_post_meta( $removed ), 'Selected record or metadata survived: ' . $removed );
	}
	$check( get_post( $other_world ) && get_userdata( $users['other'] ), 'Foreign world or user account was removed.' );
	$single = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['owner'], 'post_title' => 'Single campaign' ), true );
	$check( is_int( $single ), 'Single campaign creation failed.' ); $posts[] = $single;
	$check( true === ps_pen_paper_change_campaign_lifecycle( $single, 'trash', '0' ), 'Single campaign trash failed.' );
	$mapping = wp_insert_post( array( 'post_type' => 'pspp_wiki_entry', 'post_status' => 'private', 'post_parent' => $single, 'post_title' => 'Wiki mapping' ), true );
	$detached = wp_insert_post( array( 'post_type' => 'psource_wiki', 'post_status' => 'draft', 'post_author' => $users['owner'],
		'post_title' => 'Preserved article', 'post_content' => 'Editorial content remains.' ), true );
	$check( is_int( $mapping ) && is_int( $detached ), 'Wiki detach fixtures failed.' ); $posts[] = $mapping; $posts[] = $detached;
	$managed = array( 'owner' => array( $other_world, $single, 'rule:fixture' ), 'domain' => 'rules', 'title' => 'Rule',
		'section_hash' => str_repeat( 'a', 64 ), 'hash' => str_repeat( 'b', 64 ), 'terms' => array(), 'pending' => null, 'published' => false );
	add_post_meta( $detached, '_pspp_wiki_managed', $managed );
	add_post_meta( $detached, '_pspp_wiki_owner', array( $other_world, $mapping ) );
	add_post_meta( $detached, '_pspp_wiki_sync_universe', (string) $other_world );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $single, 'pspp_campaign', '1', 'confirmed' ) ) && get_post( $single ),
		'Wiki relationship was removed without confirmation.' );
	$check( is_wp_error( ps_pen_paper_permanently_delete( $single, 'pspp_campaign', '1', 'confirmed', false, false, true ) ) &&
		get_post_meta( $detached, '_pspp_wiki_managed', true ) === $managed, 'Wiki relationship was removed without edit permission.' );
	wp_get_current_user()->add_cap( 'edit_posts' );
	add_filter( 'query', $fail ); $old_suppress = $wpdb->suppress_errors( true );
	$failed = ps_pen_paper_permanently_delete( $single, 'pspp_campaign', '1', 'confirmed', false, false, true );
	$wpdb->suppress_errors( $old_suppress ); remove_filter( 'query', $fail );
	$check( is_wp_error( $failed ) && get_post( $single ) && get_post_meta( $detached, '_pspp_wiki_managed', true ) === $managed,
		'Wiki relationship was not restored after a failed deletion.' );
	$veto = static function ( $delete, $post ) use ( $single ) { return $post->ID === $single ? false : $delete; };
	add_filter( 'pre_delete_post', $veto, 10, 2 );
	$denied = ps_pen_paper_permanently_delete( $single, 'pspp_campaign', '1', 'confirmed', false, false, true );
	remove_filter( 'pre_delete_post', $veto, 10 );
	$check( is_wp_error( $denied ) && get_post( $single ) && get_post( $mapping ) &&
		get_post_meta( $detached, '_pspp_wiki_managed', true ) === $managed, 'WordPress deletion veto was ignored or not rolled back.' );
	$notified = false;
	$notify = static function ( $id ) use ( $single, &$notified ) { if ( $id === $single ) { $notified = true; } };
	add_action( 'deleted_post', $notify );
	$detached_result = ps_pen_paper_permanently_delete( $single, 'pspp_campaign', '1', 'confirmed', false, false, true );
	remove_action( 'deleted_post', $notify );
	$check( true === $detached_result, 'Confirmed Wiki detach failed: ' . ( is_wp_error( $detached_result ) ? $detached_result->get_error_message() : 'unexpected result' ) );
	$check( $notified && ! get_post( $single ) &&
		'Editorial content remains.' === get_post( $detached )->post_content &&
		! metadata_exists( 'post', $detached, '_pspp_wiki_managed' ) &&
		! metadata_exists( 'post', $detached, '_pspp_wiki_owner' ) &&
		! metadata_exists( 'post', $detached, '_pspp_wiki_sync_universe' ),
		'Confirmed deletion did not preserve and detach the Wiki article.' );
	$check( true === ps_pen_paper_change_universe_lifecycle( $other_world, 'trash', '1', 'keep', 'confirmed' ) &&
		true === ps_pen_paper_permanently_delete( $other_world, 'pspp_universe', '2', 'confirmed' ) && ! get_post( $other_world ),
		'Confirmed deletion of an unreferenced universe failed.' );
	$chat_scope = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['owner'], 'post_title' => 'Chat lock scope' ), true );
	$check( is_int( $chat_scope ), 'Chat lock scope creation failed.' ); $posts[] = $chat_scope;
	$parts = $wpdb->parse_db_host( DB_HOST );
	$check( is_array( $parts ), 'Could not parse test database connection.' );
	$other_db = new mysqli( $parts[0], DB_USER, DB_PASSWORD, DB_NAME, $parts[1], $parts[2] );
	$check( ! $other_db->connect_error, 'Second test connection failed.' );
	$concurrent_epoch = wp_generate_uuid4();
	$insert_epoch = $other_db->prepare( "INSERT INTO $wpdb->postmeta (post_id, meta_key, meta_value) VALUES (?, '_pspp_import_epoch', ?)" );
	$check( false !== $insert_epoch && $insert_epoch->bind_param( 'is', $epoch_scope, $concurrent_epoch ) &&
		$insert_epoch->execute(), 'Concurrent epoch change failed.' );
	$insert_epoch->close();
	$check( ! ps_pen_paper_record_post( $epoch_child ) && ps_pen_paper_scope_observe( $epoch_scope, true ) &&
		ps_pen_paper_record_post( $epoch_child ), 'A concurrent epoch change was missed or could not be reset.' );
	$restored_epoch = wp_generate_uuid4();
	$check( $other_db->begin_transaction(), 'Could not start concurrent restoration.' );
	$committed = false;
	try {
		$update_record = $other_db->prepare( "UPDATE $wpdb->posts SET post_title = 'Restored epoch child' WHERE ID = ?" );
		$update_epoch = $other_db->prepare( "UPDATE $wpdb->postmeta SET meta_value = ? WHERE post_id = ? AND meta_key = '_pspp_import_epoch'" );
		$check( false !== $update_record && $update_record->bind_param( 'i', $epoch_child ) && $update_record->execute() &&
			false !== $update_epoch && $update_epoch->bind_param( 'si', $restored_epoch, $epoch_scope ) && $update_epoch->execute(),
			'Could not stage concurrent restoration.' );
		$update_record->close(); $update_epoch->close();
		$before_commit = ps_pen_paper_record_post( $epoch_child );
		$check( $before_commit && 'Epoch child fixture' === $before_commit->post_title,
			'Uncommitted restoration was visible.' );
		$check( $other_db->commit(), 'Could not commit concurrent restoration.' );
		$committed = true;
	} finally { if ( ! $committed ) { $other_db->rollback(); } }
	$check( ! ps_pen_paper_record_post( $epoch_child ) && ps_pen_paper_scope_observe( $epoch_scope, true ) &&
		'Restored epoch child' === ps_pen_paper_record_post( $epoch_child )->post_title,
		'Committed restoration was missed or the refreshed record was not returned.' );
	$lock_name = $other_db->real_escape_string( ps_pen_paper_scope_lock_name( $chat_scope ) );
	$session = array( 'id' => ps_pen_paper_chat_id( $chat_scope ), 'blog_id' => get_current_blog_id(), 'session_type' => 'page' );
	if ( ! defined( 'DOING_AJAX' ) ) { define( 'DOING_AJAX', true ); }
	$check( ps_pen_paper_chat_access( false, $session ), 'Authorized chat request was denied.' );
	$locked = $other_db->query( "SELECT GET_LOCK('$lock_name',0)" )->fetch_row();
	$check( '0' === $locked[0], 'A concurrent deletion could acquire an active chat scope.' );
	ps_pen_paper_chat_release_scopes();
	$locked = $other_db->query( "SELECT GET_LOCK('$lock_name',0)" )->fetch_row();
	$check( '1' === $locked[0] && ! ps_pen_paper_chat_access( false, $session ), 'Chat did not refuse a scope held by another request.' );
	$other_db->query( "SELECT RELEASE_LOCK('$lock_name')" );
	$check( '1' === $other_db->query( "SELECT GET_LOCK('$lock_name',0)" )->fetch_row()[0], 'Could not reserve scope for chat waiting test.' );
	$check( true === $other_db->query( "SELECT SLEEP(0.25), RELEASE_LOCK('$lock_name')", MYSQLI_ASYNC ), 'Could not schedule chat scope release.' );
	$started = microtime( true );
	$chat_allowed = ps_pen_paper_chat_access( false, $session );
	$elapsed = microtime( true ) - $started;
	$released = $other_db->reap_async_query();
	$check( $released && '1' === $released->fetch_row()[1] && $chat_allowed && $elapsed >= 0.15,
		'Chat did not wait for a short scope conflict.' );
	ps_pen_paper_chat_release_scopes();
	$check( '1' === $other_db->query( "SELECT GET_LOCK('$lock_name',0)" )->fetch_row()[0], 'Could not reserve scope for nested chat test.' );
	$started = microtime( true );
	$nested_chat = ps_pen_paper_scope_write( $single, static function () use ( $session ) {
		return ps_pen_paper_chat_access( false, $session );
	}, 1 );
	$elapsed = microtime( true ) - $started;
	$check( false === $nested_chat && $elapsed < 0.9, 'Chat waited while holding another scope lock.' );
	$other_db->query( "SELECT RELEASE_LOCK('$lock_name')" );
	$check( ps_pen_paper_chat_access( false, $session ), 'Chat could not reacquire its scope.' );
	$single_lock = $other_db->real_escape_string( ps_pen_paper_scope_lock_name( $single ) );
	$check( '1' === $other_db->query( "SELECT GET_LOCK('$single_lock',0)" )->fetch_row()[0], 'Could not reserve scope while chat holds another.' );
	$started = microtime( true );
	$nested_chat_lock = ps_pen_paper_chat_hold_scope( $single );
	$elapsed = microtime( true ) - $started;
	$check( ! $nested_chat_lock && $elapsed < 0.9, 'Chat waited for another scope while holding a chat scope lock.' );
	$started = microtime( true );
	$nested_scope = ps_pen_paper_scope_write( $single, static function () { return 'unexpected'; }, 1 );
	$elapsed = microtime( true ) - $started;
	$check( is_wp_error( $nested_scope ) && 'scope_busy' === $nested_scope->get_error_code() && $elapsed < 0.9,
		'A scope request waited while holding a chat scope lock.' );
	$other_db->query( "SELECT RELEASE_LOCK('$single_lock')" );
	ps_pen_paper_chat_release_scopes();
	$check( '1' === $other_db->query( "SELECT GET_LOCK('$lock_name',0)" )->fetch_row()[0], 'Could not reserve scope for waiting test.' );
	$check( true === $other_db->query( "SELECT SLEEP(0.25), RELEASE_LOCK('$lock_name')", MYSQLI_ASYNC ), 'Could not schedule scope release.' );
	$called = false;
	$started = microtime( true );
	$result = ps_pen_paper_scope_write( $chat_scope, static function () use ( &$called ) { $called = true; return 'ok'; }, 1 );
	$elapsed = microtime( true ) - $started;
	$released = $other_db->reap_async_query();
	$check( $released && '1' === $released->fetch_row()[1] && 'ok' === $result && $called && $elapsed >= 0.15,
		'The scope request did not wait for a concurrent operation to finish.' );
	$check( '1' === $other_db->query( "SELECT GET_LOCK('$lock_name',0)" )->fetch_row()[0], 'Could not reserve scope for nested-lock test.' );
	$started = microtime( true );
	$nested = ps_pen_paper_scope_write( $single, static function () use ( $chat_scope ) {
		return ps_pen_paper_scope_write( $chat_scope, static function () { return 'unexpected'; }, 1 );
	}, 1 );
	$elapsed = microtime( true ) - $started;
	$check( is_wp_error( $nested ) && 'scope_busy' === $nested->get_error_code() && $elapsed < 0.9,
		'A nested scope request waited while holding another scope lock.' );
	$called = false;
	$started = microtime( true );
	$timed_out = ps_pen_paper_scope_write( $chat_scope, static function () use ( &$called ) { $called = true; }, 1 );
	$elapsed = microtime( true ) - $started;
	$check( is_wp_error( $timed_out ) && 'scope_busy' === $timed_out->get_error_code() &&
		409 === $timed_out->get_error_data()['status'] && ! $called && $elapsed >= 0.8,
		'The scope request did not safely time out without running its operation.' );
	$other_db->query( "SELECT RELEASE_LOCK('$lock_name')" ); $other_db->close();
	$fail_scope = static function ( $query ) { return 0 === strpos( $query, 'SELECT GET_LOCK(' ) ? 'SELECT NULL' : $query; };
	add_filter( 'query', $fail_scope );
	try {
		$failed_scope = ps_pen_paper_scope_write( $chat_scope, static function () { return 'unexpected'; }, 1 );
		$check( is_wp_error( $failed_scope ) && 'scope_lock_failed' === $failed_scope->get_error_code() &&
			503 === $failed_scope->get_error_data()['status'], 'A database lock failure was reported as ordinary contention.' );
	} finally { remove_filter( 'query', $fail_scope ); }
	echo "Permanent deletion integration passed.\n";
} finally {
	ps_pen_paper_chat_release_scopes();
	wp_set_current_user( $original_user );
	foreach ( $posts as $id ) {
		foreach ( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'any', 'post_parent' => $id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $event ) { wp_delete_post( $event, true ); }
		if ( get_post( $id ) ) { wp_delete_post( $id, true ); }
	}
	foreach ( $users as $id ) { wp_delete_user( $id ); }
}
