<?php
/** Run with WP-CLI against a disposable development site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
ps_pen_paper_register_campaign_type();
ps_pen_paper_register_event_type();
ps_pen_paper_register_universe_type();
register_post_type( 'psource_wiki', array( 'public' => false ) );
$original_user = get_current_user_id(); $users = array(); $posts = array();
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'owner', 'player', 'other' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-world-life-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( is_int( $id ), 'User creation failed.' ); $users[ $role ] = $id;
	}
	get_userdata( $users['owner'] )->add_cap( 'ps_pen_paper_create_campaigns' );
	wp_set_current_user( $users['owner'] );
	$universe = ps_pen_paper_save_universe( 0, array( 'name' => 'Lifecycle world', 'description' => '' ), '0' );
	$check( is_int( $universe ), 'Universe creation failed.' ); $posts[] = $universe;
	$campaign = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['owner'], 'post_title' => 'Campaign' ), true );
	$check( is_int( $campaign ), 'Campaign creation failed.' ); $posts[] = $campaign;
	add_post_meta( $campaign, '_pspp_player', (string) $users['player'] );
	add_post_meta( $campaign, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe, 'name' => 'Lifecycle world' ) );
	$round = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['player'], 'post_title' => 'Round' ), true );
	$check( is_int( $round ), 'Round creation failed.' ); $posts[] = $round;
	add_post_meta( $round, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe, 'name' => 'Lifecycle world' ) );
	add_post_meta( $round, '_pspp_play_round', array( 'revision' => 1, 'source_id' => $campaign, 'mode' => 'guided', 'status' => 'lobby',
		'host_id' => $users['owner'], 'adventure_id' => 0, 'run_id' => 0, 'participants' => array() ) );
	add_post_meta( $universe, '_pspp_member_invitations', array( 'revision' => 1, 'entries' => array(
		array( 'user_id' => $users['other'], 'inviter_id' => $users['owner'], 'status' => 'offered' ),
	) ) );
	$article = wp_insert_post( array( 'post_type' => 'psource_wiki', 'post_status' => 'publish', 'post_title' => 'World wiki' ), true );
	$check( is_int( $article ), 'Wiki article creation failed.' ); $posts[] = $article;
	add_post_meta( $article, '_pspp_wiki_managed', array( 'owner' => array( $universe, $universe, 'rule:fixture' ),
		'domain' => 'rules', 'title' => 'Rule', 'section_hash' => str_repeat( 'a', 64 ), 'hash' => str_repeat( 'b', 64 ),
		'terms' => array(), 'pending' => null, 'published' => true ) );
	$blocked = ps_pen_paper_change_universe_lifecycle( $universe, 'draft', '1' );
	$check( is_wp_error( $blocked ) && 'wiki_published' === $blocked->get_error_code(), 'Published universe Wiki article did not block draft.' );
	$other_universe = ps_pen_paper_save_universe( 0, array( 'name' => 'Other world', 'description' => '' ), '0' );
	$check( is_int( $other_universe ), 'Other universe creation failed.' ); $posts[] = $other_universe;
	update_post_meta( $round, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $other_universe, 'name' => 'Other world' ) );
	update_post_meta( $article, '_pspp_wiki_managed', array( 'owner' => array( $other_universe, $round, 'rule:fixture' ),
		'domain' => 'rules', 'title' => 'Rule', 'section_hash' => str_repeat( 'a', 64 ), 'hash' => str_repeat( 'b', 64 ),
		'terms' => array(), 'pending' => null, 'published' => true ) );
	$blocked = ps_pen_paper_change_universe_lifecycle( $universe, 'draft', '1' );
	$check( is_wp_error( $blocked ) && 'wiki_published' === $blocked->get_error_code(), 'Published Wiki article for a round in another universe did not block draft.' );
	wp_update_post( array( 'ID' => $article, 'post_status' => 'draft' ) );
	update_post_meta( $round, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe, 'name' => 'Lifecycle world' ) );
	$legacy_document = get_post_meta( $universe, '_pspp_universe', true );
	$legacy_document['physics_formulas'] = array( 'outdated' => true );
	$check( update_post_meta( $universe, '_pspp_universe', $legacy_document ), 'Legacy universe document fixture failed.' );
	$check( update_post_meta( $universe, '_pspp_equipment_schema', array( 'revision' => 1, 'slots' => 'invalid', 'rarities' => array() ) ),
		'Invalid equipment schema fixture failed.' );
	$check( true === ps_pen_paper_change_universe_lifecycle( $universe, 'draft', '1' ), 'Universe draft failed.' );
	$doc = ps_pen_paper_universe_document( $universe );
	$check( ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $doc, array( 'parent_id' => 0 ), array() ), 'Universe draft cannot be imported.' );
	wp_set_current_user( $users['player'] );
	$check( ! ps_pen_paper_get_campaign( $campaign ) && ! ps_pen_paper_get_campaign( $round ) &&
		! ps_pen_paper_can_use_universe_characters( ps_pen_paper_get_universe( $universe ) ), 'Universe draft exposed its campaigns or characters.' );
	wp_set_current_user( $users['other'] );
	$check( ! ps_pen_paper_profile_invitations()['received'], 'Universe draft exposed its invitations.' );
	$check( is_wp_error( ps_pen_paper_change_universe_lifecycle( $universe, 'publish', '2' ) ), 'Unrelated user published universe.' );
	wp_set_current_user( $users['owner'] );
	$check( is_wp_error( ps_pen_paper_change_universe_lifecycle( $universe, 'trash', '2', 'keep' ) ), 'Unconfirmed universe trash accepted.' );
	$check( true === ps_pen_paper_change_universe_lifecycle( $universe, 'trash', '2', 'keep', 'confirmed' ), 'Universe trash with retained campaigns failed.' );
	wp_set_current_user( $users['player'] );
	$check( ps_pen_paper_get_campaign( $campaign ) && ps_pen_paper_can_use_universe_characters( ps_pen_paper_get_universe( $universe ) ), 'Retained campaign lost access to universe dependencies.' );
	wp_set_current_user( $users['other'] );
	$check( ! ps_pen_paper_can_use_universe_characters( ps_pen_paper_get_universe( $universe ) ), 'Retained universe exposed characters to an unrelated user.' );
	wp_set_current_user( $users['owner'] );
	$check( true === ps_pen_paper_change_universe_lifecycle( $universe, 'restore', '3' ) &&
		'draft' === ps_pen_paper_universe_lifecycle( $universe )['status'], 'Restore lost previous universe draft.' );
	$check( true === ps_pen_paper_change_universe_lifecycle( $universe, 'publish', '4' ), 'Universe publish failed.' );
	$foreign = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['other'], 'post_title' => 'Foreign campaign' ), true );
	$check( is_int( $foreign ), 'Foreign campaign failed.' ); $posts[] = $foreign;
	add_post_meta( $foreign, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe, 'name' => 'Lifecycle world' ) );
	$blocked = ps_pen_paper_change_universe_lifecycle( $universe, 'trash', '5', 'trash', 'confirmed' );
	$check( is_wp_error( $blocked ) && 'forbidden' === $blocked->get_error_code() &&
		'active' === ps_pen_paper_campaign_lifecycle( $campaign )['status'] && 'active' === ps_pen_paper_universe_lifecycle( $universe )['status'],
		'Foreign campaign or partial universe cascade was accepted.' );
	wp_delete_post( $foreign, true );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $campaign, 'draft', '0' ), 'Campaign draft failed.' );
	$check( true === ps_pen_paper_change_universe_lifecycle( $universe, 'trash', '5', 'trash', 'confirmed' ), 'Universe cascade failed.' );
	$check( 'trash' === ps_pen_paper_campaign_lifecycle( $campaign )['status'] && true === ps_pen_paper_campaign_lifecycle( $campaign )['trash_universe'] &&
		'trash' === ps_pen_paper_campaign_lifecycle( $round )['status'], 'Cascade did not independently trash children.' );
	$check( true === ps_pen_paper_change_universe_lifecycle( $universe, 'restore', '6' ) &&
		'draft' === ps_pen_paper_campaign_lifecycle( $campaign )['status'] &&
		'active' === ps_pen_paper_campaign_lifecycle( $round )['status'], 'Restore lost child states.' );
	$check( is_wp_error( ps_pen_paper_change_universe_lifecycle( $universe, 'draft', '6' ) ), 'Stale universe revision accepted.' );
	echo "Universe lifecycle integration passed.\n";
} finally {
	wp_set_current_user( $original_user );
	foreach ( $posts as $id ) {
		foreach ( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'any', 'post_parent' => $id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $event ) { wp_delete_post( $event, true ); }
		wp_delete_post( $id, true );
	}
	foreach ( $users as $id ) { wp_delete_user( $id ); }
}
