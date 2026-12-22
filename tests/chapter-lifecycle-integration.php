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
$parents = array();
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'owner', 'player', 'other' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-chapter-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( ! is_wp_error( $id ), 'Fixture user failed.' );
		$users[ $role ] = (int) $id;
	}
	get_userdata( $users['owner'] )->add_cap( 'ps_pen_paper_create_campaigns' );
	wp_set_current_user( $users['owner'] );
	$universe = ps_pen_paper_save_universe( 0, array( 'name' => 'World', 'description' => '' ), '0' );
	$check( is_int( $universe ), 'Universe creation failed.' );
	$parents[] = $universe;
	$check( true === ps_pen_paper_save_universe_chapter( $universe, '', 'Chapter', '', '1' ), 'Chapter creation failed.' );
	$document = ps_pen_paper_universe_document( $universe );
	$chapter = array_key_first( $document['chapters'] );
	$campaign = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_title' => 'Campaign', 'post_author' => $users['owner'] ), true );
	$check( is_int( $campaign ) && $campaign > 0, 'Campaign creation failed.' );
	$parents[] = $campaign;
	add_post_meta( $campaign, '_pspp_player', (string) $users['player'] );
	add_post_meta( $campaign, '_pspp_gm', (string) $users['other'] );
	add_post_meta( $campaign, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe, 'name' => 'World', 'chapter' => $chapter ) );
	$round = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_title' => 'Round', 'post_author' => $users['owner'] ), true );
	$check( is_int( $round ) && $round > 0, 'Round creation failed.' );
	$parents[] = $round;
	add_post_meta( $round, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe, 'name' => 'World', 'chapter' => $chapter ) );
	add_post_meta( $round, '_pspp_play_round', array( 'revision' => 1, 'source_id' => $campaign, 'mode' => 'guided', 'status' => 'lobby',
		'host_id' => $users['owner'], 'adventure_id' => 0, 'run_id' => 0, 'participants' => array() ) );
	$round2 = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_title' => 'Second round', 'post_author' => $users['player'] ), true );
	$check( is_int( $round2 ) && $round2 > 0, 'Second round creation failed.' ); $parents[] = $round2;
	add_post_meta( $round2, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe, 'name' => 'World', 'chapter' => $chapter ) );
	add_post_meta( $round2, '_pspp_play_round', array( 'revision' => 1, 'source_id' => $campaign, 'mode' => 'guided', 'status' => 'lobby',
		'host_id' => $users['owner'], 'adventure_id' => 0, 'run_id' => 0, 'participants' => array() ) );
	ob_start();
	ps_pen_paper_render_universe_chapters( ps_pen_paper_get_universe( $universe ), $document, array( ps_pen_paper_get_campaign( $campaign ) ), 0 );
	$html = ob_get_clean();
	$check( false !== strpos( $html, 'change_universe_chapter_lifecycle' ) &&
		false !== strpos( $html, 'Kampagnen und Spielrunden einem Kapitel zuordnen' ) &&
		false !== strpos( $html, 'value="' . $round . '"' ), 'Chapter lifecycle or round reassignment form missing.' );
	$rule_id = wp_generate_uuid4();
	add_post_meta( $campaign, '_pspp_rulebook', array( 'revision' => 1, 'categories' => array(), 'entries' => array(
		$rule_id => array( 'name' => 'Rule', 'text' => 'Public rule', 'category' => '', 'visibility' => 'group', 'physics' => array() ),
	) ) );
	$policy = ps_pen_paper_wiki_sync_default(); $policy['rules'] = 'prepare';
	$wiki_sources = static function () use ( $universe, $campaign, $policy ) {
		return ps_pen_paper_wiki_sync_sources( ps_pen_paper_get_universe( $universe ), array( $campaign ), $policy );
	};
	$check( 1 === count( $wiki_sources() ), 'Active campaign rule missing from wiki sources.' );
	$article = wp_insert_post( array( 'post_type' => 'psource_wiki', 'post_status' => 'publish', 'post_title' => 'Published rule' ), true );
	$check( is_int( $article ) && $article > 0, 'Wiki article creation failed.' );
	$parents[] = $article;
	add_post_meta( $article, '_pspp_wiki_managed', array( 'owner' => array( $universe, $campaign, 'rule:fixture' ),
		'domain' => 'rules', 'title' => 'Published rule', 'section_hash' => str_repeat( 'a', 64 ), 'hash' => str_repeat( 'b', 64 ),
		'terms' => array(), 'pending' => null, 'published' => true ) );
	wp_set_current_user( $users['player'] );
	$check( ps_pen_paper_get_campaign( $campaign ) && is_wp_error( ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'draft', '2', '' ) ), 'Player authorization failed.' );
	wp_set_current_user( $users['owner'] );
	$blocked = ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'draft', '2', '' );
	$check( is_wp_error( $blocked ) && 'wiki_published' === $blocked->get_error_code(), 'Published wiki article did not block draft.' );
	wp_update_post( array( 'ID' => $article, 'post_status' => 'draft' ) );
	$categories = array();
	foreach ( ps_pen_paper_wiki_categories() as $key => $name ) { $categories[ $key ] = array( 'id' => 1, 'name' => $name ); }
	add_post_meta( $universe, '_pspp_wiki', array( 'revision' => 1, 'enabled' => true, 'name' => 'Wiki', 'root_id' => 1, 'categories' => $categories, 'sync' => $policy ) );
	$check( true === ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'draft', '2', '' ), 'Draft transition failed.' );
	$check( ps_pen_paper_valid_wiki_sync_job( get_post_meta( $universe, '_pspp_wiki_sync_dirty', true ) ), 'Draft chapter did not queue Wiki synchronization.' );
	$check( array() === $wiki_sources(), 'Draft chapter campaign remained a wiki source.' );
	$check( is_wp_error( ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'publish', '2', '' ) ), 'Stale chapter revision accepted.' );
	$document = ps_pen_paper_universe_document( $universe );
	$check( 'draft' === ps_pen_paper_chapter_status( $document['chapters'][ $chapter ] ) && ps_pen_paper_get_campaign( $campaign ), 'Draft status or GM access failed.' );
	$check( ps_pen_paper_prepare_import_validate_known( '_pspp_universe', $document, array( 'parent_id' => 0 ), array() ), 'Draft chapter cannot be imported.' );
	wp_set_current_user( $users['other'] );
	$check( ps_pen_paper_get_campaign( $campaign ) && ps_pen_paper_get_campaign( $round ), 'Other campaign GM lost access to the draft round.' );
	wp_set_current_user( $users['player'] );
	$check( ! ps_pen_paper_get_campaign( $campaign ) && ! ps_pen_paper_get_campaign( $round ) && ! ps_pen_paper_get_campaigns(), 'Draft chapter leaked its campaign or round.' );
	wp_set_current_user( $users['owner'] );
	$check( true === ps_pen_paper_save_universe_chapter( $universe, $chapter, 'Renamed', 'tag', '3' ), 'Draft edit failed.' );
	$check( 'draft' === ps_pen_paper_chapter_status( ps_pen_paper_universe_document( $universe )['chapters'][ $chapter ] ), 'Edit discarded draft status.' );
	$keep = ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'trash', '4', 'keep' );
	$check( is_wp_error( $keep ) && 'chapter_campaigns_attached' === $keep->get_error_code(), 'Attached campaign was silently kept.' );
	$foreign = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['other'], 'post_title' => 'Other campaign' ), true );
	$check( is_int( $foreign ), 'Foreign campaign fixture failed.' ); $parents[] = $foreign;
	add_post_meta( $foreign, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe, 'name' => 'World', 'chapter' => $chapter ) );
	$blocked = ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'trash', '4', 'trash' );
	$check( is_wp_error( $blocked ) && 'forbidden' === $blocked->get_error_code() &&
		'active' === ps_pen_paper_campaign_lifecycle( $campaign )['status'] &&
		'draft' === ps_pen_paper_chapter_status( ps_pen_paper_universe_document( $universe )['chapters'][ $chapter ] ),
		'A foreign campaign was trashed or other changes survived the failed cascade.' );
	wp_delete_post( $foreign, true );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $campaign, 'draft', '0' ), 'Campaign draft preparation failed.' );
	$check( true === ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'trash', '4', 'trash' ), 'Trash transition failed.' );
	$check( 'trash' === ps_pen_paper_campaign_lifecycle( $campaign )['status'] &&
		$chapter === ps_pen_paper_campaign_lifecycle( $campaign )['trash_chapter'] &&
		'draft' === ps_pen_paper_campaign_lifecycle( $campaign )['previous'] &&
		'trash' === ps_pen_paper_campaign_lifecycle( $round )['status'] &&
		'trash' === ps_pen_paper_campaign_lifecycle( $round2 )['status'], 'Chapter cascade did not independently trash campaign and rounds.' );
	$document = ps_pen_paper_universe_document( $universe );
	ob_start();
	ps_pen_paper_render_chapter_lifecycle( ps_pen_paper_get_universe( $universe ), $document, 0, $chapter, $document['chapters'][ $chapter ] );
	$html = ob_get_clean();
	$check( false !== strpos( $html, 'Kapitel endgültig löschen' ) && false !== strpos( $html, 'name="chapter_confirmation"' ), 'Permanent deletion confirmation is missing.' );
	$blocked = ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'delete', '5', '', 'confirmed' );
	$check( is_wp_error( $blocked ) && 'chapter_campaigns_attached' === $blocked->get_error_code(), 'Attached campaigns did not block permanent deletion.' );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $campaign, 'restore', '2' ), 'An individual campaign could not be restored.' );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $round2, 'restore', '1' ), 'A campaign GM could not restore a round authored by someone else.' );
	$check( true === ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'restore', '5', '' ), 'Restore failed.' );
	$check( 'draft' === ps_pen_paper_campaign_lifecycle( $campaign )['status'] &&
		'active' === ps_pen_paper_campaign_lifecycle( $round )['status'], 'Restoring the chapter did not restore its cascaded children.' );
	$check( true === ps_pen_paper_change_campaign_lifecycle( $campaign, 'publish', '3' ), 'Restored campaign draft could not be published.' );
	$check( 'draft' === ps_pen_paper_chapter_status( ps_pen_paper_universe_document( $universe )['chapters'][ $chapter ] ), 'Restore lost draft status.' );
	delete_post_meta( $universe, '_pspp_wiki_sync_dirty' );
	$check( true === ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'publish', '6', '' ), 'Publish failed.' );
	$check( ps_pen_paper_valid_wiki_sync_job( get_post_meta( $universe, '_pspp_wiki_sync_dirty', true ) ), 'Published chapter did not queue Wiki synchronization.' );
	wp_set_current_user( $users['player'] );
	$check( (bool) ps_pen_paper_get_campaign( $campaign ), 'Published campaign did not return.' );
	wp_set_current_user( $users['owner'] );
	$epoch = ps_pen_paper_scope_epoch( $universe );
	$check( true === ps_pen_paper_set_campaign_chapter( $universe, $campaign, '', '7', '1', $epoch ), 'Campaign reassignment failed.' );
	$keep = ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'trash', '7', 'keep' );
	$check( is_wp_error( $keep ) && 'chapter_campaigns_attached' === $keep->get_error_code(), 'Attached round was ignored.' );
	$check( true === ps_pen_paper_set_campaign_chapter( $universe, $round, '', '7', '1', $epoch ), 'Round reassignment failed.' );
	$check( true === ps_pen_paper_set_campaign_chapter( $universe, $round2, '', '7', '1', $epoch ), 'Second round reassignment failed.' );
	$check( true === ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'trash', '7', 'keep' ), 'Empty chapter could not be trashed while keeping campaigns.' );
	wp_set_current_user( $users['player'] );
	$check( (bool) ps_pen_paper_get_campaign( $campaign ), 'Kept campaign was hidden after reassignment.' );
	wp_set_current_user( $users['owner'] );
	$check( true === ps_pen_paper_save_universe_chapter( $universe, '', 'Other chapter', '', '8' ), 'Second chapter creation failed.' );
	$chapters = ps_pen_paper_universe_document( $universe )['chapters'];
	$other = array_values( array_diff( array_keys( $chapters ), array( $chapter ) ) )[0];
	$check( true === ps_pen_paper_set_campaign_chapter( $universe, $campaign, $other, '9', '2', $epoch ), 'Second chapter assignment failed.' );
	add_post_meta( $round, '_pspp_rulebook', get_post_meta( $campaign, '_pspp_rulebook', true ) );
	$managed = get_post_meta( $article, '_pspp_wiki_managed', true ); $managed['owner'][1] = $round;
	update_post_meta( $article, '_pspp_wiki_managed', $managed );
	wp_update_post( array( 'ID' => $article, 'post_status' => 'publish' ) );
	$blocked = ps_pen_paper_change_universe_chapter_lifecycle( $universe, $other, 'draft', '9', '' );
	$check( is_wp_error( $blocked ) && 'wiki_published' === $blocked->get_error_code(), 'Published article of a round outside the chapter was overlooked.' );
	wp_update_post( array( 'ID' => $article, 'post_status' => 'draft' ) );
	$check( true === ps_pen_paper_change_universe_chapter_lifecycle( $universe, $other, 'draft', '9', '' ), 'Second chapter draft failed.' );
	$round_sources = ps_pen_paper_wiki_sync_sources( ps_pen_paper_get_universe( $universe ), array( $round ), $policy );
	$check( array() === $round_sources, 'Round of a hidden campaign remained a wiki source.' );
	$check( is_wp_error( ps_pen_paper_change_universe_chapter_lifecycle( $universe, $other, 'delete', '10', '', 'confirmed' ) ), 'A chapter outside the trash was deleted.' );
	$check( is_wp_error( ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'delete', '10', '' ) ), 'Unconfirmed permanent deletion was accepted.' );
	$check( is_wp_error( ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'delete', '9', '', 'confirmed' ) ), 'Stale permanent deletion was accepted.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'delete', '10', '', 'confirmed' ) ), 'A player deleted a chapter.' );
	wp_set_current_user( $users['owner'] );
	$check( true === ps_pen_paper_change_universe_chapter_lifecycle( $universe, $chapter, 'delete', '10', '', 'confirmed' ), 'Unreferenced trashed chapter could not be deleted.' );
	$document = ps_pen_paper_universe_document( $universe );
	$check( ! is_wp_error( $document ) && ! isset( $document['chapters'][ $chapter ] ) && isset( $document['chapters'][ $other ] ), 'Permanent deletion damaged the universe or another chapter.' );
	echo "Chapter lifecycle integration passed.\n";
} finally {
	wp_set_current_user( $original_user );
	foreach ( $parents as $id ) {
		foreach ( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'any', 'post_parent' => $id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $event ) { wp_delete_post( $event, true ); }
		wp_delete_post( $id, true );
	}
	foreach ( $users as $id ) { wp_delete_user( $id ); }
}
