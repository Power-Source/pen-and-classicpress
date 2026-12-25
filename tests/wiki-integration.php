<?php
/** Run with WP-CLI against a disposable development site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
foreach ( array( 'universe', 'campaign', 'npc', 'event', 'wiki', 'scene', 'item', 'character' ) as $type ) { call_user_func( 'ps_pen_paper_register_' . $type . '_type' ); }
$original_user = get_current_user_id(); $users = array(); $parents = array(); $native_ids = array(); $term_ids = array(); $tag_ids = array();
$check = function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'gm', 'other', 'admin' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-wiki-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'admin' === $role ? 'administrator' : 'subscriber' ) );
		$check( is_int( $id ), 'Fixture account failed.' ); $users[ $role ] = $id;
	}
	get_userdata( $users['gm'] )->add_cap( 'ps_pen_paper_create_campaigns' ); wp_set_current_user( $users['gm'] );
	$u = ps_pen_paper_save_universe( 0, array( 'name' => 'PRIVATE_WORLD', 'description' => 'PRIVATE_WORLD_SECRET' ), '0' );
	$check( is_int( $u ), 'Universe failed.' ); $parents[] = $u; $universe = ps_pen_paper_get_universe( $u );
	$config_input = array( 'name' => 'Public test world ' . wp_generate_uuid4(), 'categories' => ps_pen_paper_wiki_categories(), 'enabled' => '1' );
	$check( ! ps_pen_paper_wiki_available() && is_wp_error( ps_pen_paper_configure_wiki( $universe, $config_input, '0', 'confirmed' ) ), 'Missing integration gate failed.' );
	if ( ! defined( 'CPC_CORE_PLUGINS' ) ) { define( 'CPC_CORE_PLUGINS', 'core-profile,core-activity' ); }
	require_once dirname( __DIR__, 2 ) . '/ps-community/activity/cpc_profile_tabs.php';
	require_once dirname( __DIR__, 2 ) . '/ps-wiki/wiki.php';
	Wiki::get_instance()->settings = get_option( 'wiki_settings' );
	Wiki_Features::get_instance()->register_taxonomies(); Wiki::get_instance()->register_post_types();
	$check( ps_pen_paper_wiki_available(), 'Real native API unavailable.' );
	$check( is_wp_error( ps_pen_paper_configure_wiki( $universe, $config_input, '0', 'confirmed' ) ), 'Universe GM bypassed native Wiki activation rights.' );
	wp_set_current_user( $users['admin'] );
	$shortcode_ran = false;
	add_shortcode( 'pspp_wiki_probe', function () use ( &$shortcode_ran ) { $shortcode_ran = true; return 'EXECUTED'; } );
	do_shortcode( ps_pen_paper_wiki_public_html( '[pspp_wiki_probe]' ) );
	remove_shortcode( 'pspp_wiki_probe' );
	$check( ! $shortcode_ran, 'Plain article text executed a shortcode.' );
	$fail_kind = '';
	$fail = function ( $data, $postarr ) use ( &$fail_kind ) {
		if ( $fail_kind && isset( $postarr['ID'] ) && 'pspp_event' === $data['post_type'] && 'private' === $data['post_status'] ) {
			$event = get_post_meta( $postarr['ID'], '_pspp_event', true );
			if ( isset( $event['kind'] ) && $event['kind'] === $fail_kind ) { $data['post_status'] = 'draft'; }
		}
		return $data;
	};
	add_filter( 'wp_insert_post_data', $fail, 10, 2 );
	global $wpdb;
	$term_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->terms" );
	$fail_kind = 'wiki_configured';
	$check( is_wp_error( ps_pen_paper_configure_wiki( $universe, $config_input, '0', 'confirmed' ) ) &&
		$term_count === (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->terms" ) && ps_pen_paper_wiki_default() === ps_pen_paper_wiki_config( $universe ), 'Unlogged public categories survived rollback.' );
	$fail_kind = '';
	$check( true === ps_pen_paper_configure_wiki( $universe, $config_input, '0', 'confirmed' ), 'Lexicon setup failed.' );
	$config = ps_pen_paper_wiki_config( $universe );
	$term_ids = array_merge( array( $config['root_id'] ), array_column( $config['categories'], 'id' ) );
	$check( 7 === count( array_unique( $term_ids ) ) && ps_pen_paper_wiki_config_terms_valid( $config ), 'Scoped category tree failed.' );
	$check( is_wp_error( ps_pen_paper_configure_wiki( $universe, $config_input, '0', 'confirmed' ) ), 'Stale setup accepted.' );
	wp_set_current_user( $users['gm'] );
	$npc_input = array( 'kind' => 'npc', 'name' => 'PRIVATE_IDENTITY', 'description' => 'PRIVATE_DESCRIPTION', 'secret' => 'PRIVATE_SECRET',
		'properties' => 'PRIVATE_PROPERTY | PRIVATE_VALUE', 'values' => 'PRIVATE_STAT | 7', 'scene_id' => '0' );
	$npc = ps_pen_paper_save_npc( $universe, 0, $npc_input, '0' ); $check( is_int( $npc ), 'Template failed.' );
	$input = array( 'source_id' => (string) $npc, 'source_revision' => '1', 'title' => 'Public pilot', 'content' => 'Only this chosen public description.', 'category' => 'people' );
	$check( is_wp_error( ps_pen_paper_save_wiki_entry( $universe, 0, $input, '0', '1', '' ) ), 'Unconfirmed draft accepted.' );
	$before_native = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = %s", 'psource_wiki' ) );
	$fail_kind = 'wiki_prepared';
	$check( is_wp_error( ps_pen_paper_save_wiki_entry( $universe, 0, $input, '0', '1', 'confirmed' ) ) &&
		$before_native === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = %s", 'psource_wiki' ) ) &&
		array() === ps_pen_paper_wiki_entries( $universe ), 'Failed preparation left native article or mapping.' );
	$fail_kind = '';
	$entry = ps_pen_paper_save_wiki_entry( $universe, 0, $input, '0', '1', 'confirmed' ); $check( is_int( $entry ), 'Draft preparation failed.' );
	$state = ps_pen_paper_get_wiki_entry( $universe, $entry ); $wiki_id = $state['wiki_id']; $native_ids[] = $wiki_id;
	$check( 'draft' === get_post_status( $wiki_id ) && false === strpos( serialize( get_post( $wiki_id ) ), 'PRIVATE_' ), 'Draft published or private fields copied.' );
	$check( is_wp_error( ps_pen_paper_save_wiki_entry( $universe, 0, $input, '0', '1', 'confirmed' ) ), 'Duplicate template mapping accepted.' );
	$fail_kind = 'wiki_published';
	$check( is_wp_error( ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '1', '1', 'confirmed', true ) ) &&
		'draft' === get_post_status( $wiki_id ) && $state === ps_pen_paper_get_wiki_entry( $universe, $entry ), 'Unlogged publication survived rollback.' );
	$fail_kind = '';
	$check( $entry === ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '1', '1', 'confirmed', true ) &&
		'publish' === get_post_status( $wiki_id ), 'Explicit publication failed.' );
	$check( is_wp_error( ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '1', '1', 'confirmed', true ) ), 'Publication replay accepted.' );
	$c = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Wiki link fixture' ), true );
	$check( is_int( $c ), 'Campaign fixture failed.' ); $parents[] = $c; add_post_meta( $c, '_pspp_player', (string) $users['other'] );
	$campaign = ps_pen_paper_get_campaign( $c );
	$check( ! is_wp_error( ps_pen_paper_save_universe_link( $c, $u, '0', (string) ps_pen_paper_universe_document( $u )['revision'], 'confirmed' ) ), 'Universe link failed.' );
	$rules = ps_pen_paper_save_rules( $c, array( 'name' => 'Wiki links', 'description' => '', 'dice' => array( '6' ),
		'fields' => array( array( 'id' => '', 'label' => 'Lore', 'type' => 'text', 'description' => '' ) ) ), '0' );
	$scene = ps_pen_paper_save_scene( $campaign, 0, array( 'title' => 'PRIVATE_LINK_SCENE', 'text' => '', 'secret' => '', 'grid' => '0' ), '0' );
	$check( ! is_wp_error( $rules ) && is_int( $scene ), 'Wiki target fixtures failed.' );
	$field = 'field:' . $rules['fields'][0]['id']; $scene_target = 'scene:' . $scene;
	$rule_id = wp_generate_uuid4();
	update_post_meta( $c, '_pspp_physics', array( 'revision' => 1, 'programs' => array( $rule_id => array(
		'version' => 2, 'name' => 'Wiki-Regel', 'description' => 'Verknüpfte Regelbeschreibung.',
		'steps' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ) ),
	) ) ) );
	$check( true === ps_pen_paper_save_wiki_link( $campaign, $field, $entry, '0', '1' ) &&
		true === ps_pen_paper_save_wiki_link( $campaign, $scene_target, $entry, '1', '1' ) &&
		is_wp_error( ps_pen_paper_save_wiki_link( $campaign, $field, $entry, '1', '1' ) ), 'Wiki linking or revision conflict failed.' );
	$check( true === ps_pen_paper_save_wiki_link( $campaign, 'physics:' . $rule_id, $entry, '2', '1' ) &&
		'Public pilot' === ps_pen_paper_wiki_link_for_target( $campaign, 'physics:' . $rule_id )['title'] &&
		is_wp_error( ps_pen_paper_save_wiki_link( $campaign, 'physics:' . wp_generate_uuid4(), $entry, '3', '1' ) ),
		'Physics rule Wiki links did not validate the current table rules.' );
	wp_set_current_user( $users['other'] );
	$check( 'Public pilot' === ps_pen_paper_wiki_link_for_target( $campaign, $field )['title'] &&
		null === ps_pen_paper_wiki_link_for_target( $campaign, $scene_target ) &&
		null === ps_pen_paper_wiki_link_for_target( $campaign, 'physics:' . $rule_id ) &&
		is_wp_error( ps_pen_paper_wiki_links( $campaign ) ), 'Private scene, rule link or management leaked.' );
	$snapshot_rules = array( 'fields' => $rules['fields'] );
	$snapshot = array( 'name' => 'Wiki snapshot', 'values' => array( $rules['fields'][0]['id'] => 'known' ) );
	for ( $i = 0; $i < 5; $i++ ) {
		$id = wp_generate_uuid4();
		$snapshot_rules['fields'][] = array( 'id' => $id, 'label' => 'Unlinked ' . $i );
		$snapshot['values'][ $id ] = 'value';
	}
	$link_reads = 0;
	$count_link_reads = static function ( $value, $object_id, $key ) use ( &$link_reads, $c ) {
		if ( $object_id === $c && '_pspp_wiki_links' === $key ) { $link_reads++; }
		return $value;
	};
	add_filter( 'get_post_metadata', $count_link_reads, 10, 3 );
	ob_start();
	try { ps_pen_paper_render_character_snapshot( $snapshot, $snapshot_rules, $campaign ); $snapshot_html = ob_get_contents(); }
	finally { ob_end_clean(); remove_filter( 'get_post_metadata', $count_link_reads, 10 ); }
	$check( 2 === $link_reads && 1 === substr_count( $snapshot_html, 'Public pilot' ) &&
		false === strpos( $snapshot_html, 'Lexikonverknüpfung nicht verfügbar' ), 'Character snapshot repeated empty Wiki lookups or lost its public link.' );
	$wiki_links = get_post_meta( $c, '_pspp_wiki_links', true );
	update_post_meta( $c, '_pspp_wiki_links', array( 'invalid' ) );
	ob_start();
	try { ps_pen_paper_render_character_snapshot( $snapshot, $snapshot_rules, $campaign ); $invalid_links_html = ob_get_contents(); }
	finally { ob_end_clean(); update_post_meta( $c, '_pspp_wiki_links', $wiki_links ); }
	$check( 6 === substr_count( $invalid_links_html, 'Lexikonverknüpfung nicht verfügbar' ), 'Invalid Wiki links were silently hidden.' );
	wp_set_current_user( 0 );
	ob_start();
	try { ps_pen_paper_render_character_snapshot( $snapshot, $snapshot_rules, $campaign ); $forbidden_links_html = ob_get_contents(); }
	finally { ob_end_clean(); wp_set_current_user( $users['other'] ); }
	$check( 6 === substr_count( $forbidden_links_html, 'Lexikonverknüpfung nicht verfügbar' ) &&
		false === strpos( $forbidden_links_html, 'Public pilot' ), 'Character snapshot exposed a Wiki link without campaign access.' );
	wp_set_current_user( $users['gm'] );
	$check( true === ps_pen_paper_publish_scene( $campaign, $scene, '1', 'confirmed' ) &&
		true === ps_pen_paper_select_scene( $campaign, $scene, '0' ), 'Scene release failed.' );
	wp_set_current_user( $users['other'] );
	$check( 'Public pilot' === ps_pen_paper_wiki_link_for_target( $campaign, $scene_target )['title'], 'Released active scene link unavailable.' );
	wp_set_current_user( $users['gm'] );
	$public = get_post( $wiki_id )->post_content;
	$input['content'] = 'Prepared second public description.';
	$check( $entry === ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '2', '1', 'confirmed' ) &&
		$public === get_post( $wiki_id )->post_content && 'publish' === get_post_status( $wiki_id ), 'Preparing update changed public article.' );
	$check( $entry === ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '3', '1', 'confirmed', true ) &&
		ps_pen_paper_wiki_public_html( $input['content'] ) === get_post( $wiki_id )->post_content, 'Prepared update publication failed.' );
	$npc_input['name'] = 'PRIVATE_RENAMED';
	$check( $npc === ps_pen_paper_save_npc( $universe, $npc, $npc_input, '1' ), 'Template rename failed.' );
	$input['source_revision'] = '2'; $input['title'] = 'Renamed public pilot';
	$check( $entry === ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '4', '1', 'confirmed' ) &&
		$wiki_id === ps_pen_paper_get_wiki_entry( $universe, $entry )['wiki_id'], 'Rename lost stable article identity.' );
	$config_input['enabled'] = '0';
	wp_set_current_user( $users['admin'] );
	$check( true === ps_pen_paper_configure_wiki( $universe, $config_input, '1', 'confirmed' ) &&
		is_wp_error( ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '5', '2', 'confirmed', true ) ) &&
		'publish' === get_post_status( $wiki_id ), 'Pause changed public article or allowed writes.' );
	$config_input['enabled'] = '1';
	$check( true === ps_pen_paper_configure_wiki( $universe, $config_input, '2', 'confirmed' ), 'Reactivation failed.' );
	wp_set_current_user( $users['gm'] );
	wp_update_post( array( 'ID' => $wiki_id, 'post_content' => 'Native editorial addition.' ) );
	$check( is_wp_error( ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '5', '3', 'confirmed', true ) ) &&
		'Native editorial addition.' === get_post( $wiki_id )->post_content, 'Native editorial text overwritten.' );
	$log = ps_pen_paper_get_events( $universe ); $check( ! is_wp_error( $log ), 'Wiki history unreadable.' );
	foreach ( $log['events'] as $event ) { ob_start(); ps_pen_paper_render_event_details( $event, $universe ); ob_end_clean(); }
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_get_wiki_entry( $universe, $entry ) ) && is_wp_error( ps_pen_paper_wiki_config( $universe ) ) &&
		is_wp_error( ps_pen_paper_save_wiki_entry( $universe, $entry, $input, '5', '3', 'confirmed', true ) ), 'Foreign account accessed adapter.' );
	ob_start(); ps_pen_paper_render_wiki( $universe, 27 ); $html = ob_get_clean(); $check( '' === $html, 'Foreign UI leaked private source names.' );
	$policy = ps_pen_paper_wiki_sync_default(); $policy['rules'] = 'prepare';
	$check( is_wp_error( ps_pen_paper_configure_wiki_sync( $universe, $policy, '3', 'confirmed' ) ), 'Foreign account enabled managed publication.' );
	wp_set_current_user( $users['gm'] );
	$check( array() === ps_pen_paper_wiki_managed_articles( $u ), 'Unconfigured sync created articles.' );
	$check( is_wp_error( ps_pen_paper_configure_wiki_sync( $universe, $policy, '3', '' ) ), 'Unconfirmed sync enabled.' );
	$check( true === ps_pen_paper_configure_wiki_sync( $universe, $policy, '3', 'confirmed' ), 'Delegated universe owner could not configure sync.' );
	$cat_root = wp_generate_uuid4(); $cat_child = wp_generate_uuid4(); $rule_public = wp_generate_uuid4(); $rule_private = wp_generate_uuid4();
	$book = array( 'revision' => 1, 'categories' => array(
		$cat_root => array( 'name' => 'Movement', 'parent' => '' ), $cat_child => array( 'name' => 'Jumping', 'parent' => $cat_root ),
	), 'entries' => array(
		$rule_public => array( 'name' => 'Long jump', 'text' => 'A written rule without physics.', 'category' => $cat_child, 'visibility' => 'group', 'physics' => array() ),
		$rule_private => array( 'name' => 'NEVER_PUBLIC_RULE', 'text' => 'NEVER_PUBLIC_TEXT', 'category' => '', 'visibility' => 'gm', 'physics' => array() ),
	) );
	$check( add_post_meta( $u, '_pspp_rulebook', $book, true ), 'Rulebook fixture failed.' );
	$check( true === ps_pen_paper_run_wiki_sync( $u ), 'Initial managed preparation failed.' );
	$managed = ps_pen_paper_wiki_managed_articles( $u );
	$check( 1 === count( $managed ), 'Written rule missing or private rule leaked.' );
	$managed_id = (int) $managed[0]->ID; $native_ids[] = $managed_id;
	$managed_state = get_post_meta( $managed_id, '_pspp_wiki_managed', true );
	$check( 'draft' === get_post_status( $managed_id ) && null !== $managed_state['pending'] &&
		false === strpos( serialize( $managed ), 'NEVER_PUBLIC_' ), 'Prepare mode published or exposed a private rule.' );
	$leaf = get_term( $managed_state['terms'][0], 'psource_wiki_category' ); $middle = get_term( $leaf->parent, 'psource_wiki_category' );
	$check( 'Jumping' === $leaf->name && 'Movement' === $middle->name && (int) $middle->parent === $config['categories']['rules']['id'], 'Rule hierarchy not reflected in Wiki.' );
	$leaf_id = (int) $leaf->term_id; $middle_id = (int) $middle->term_id;
	$managed_revision = hash( 'sha256', serialize( $managed_state ) );
	$check( true === ps_pen_paper_run_wiki_sync( $u, $managed_id, $managed_revision ) && 'publish' === get_post_status( $managed_id ), 'Prepared section publication failed.' );
	$check( is_wp_error( ps_pen_paper_run_wiki_sync( $u, $managed_id, $managed_revision ) ), 'Managed publication replay accepted.' );
	$live_section = get_post( $managed_id )->post_content;
	$prose = '<p>Editorial text before.</p>' . $live_section . '<p>Editorial text after.</p>';
	$check( wp_update_post( array( 'ID' => $managed_id, 'post_content' => $prose, 'post_title' => 'Editor-selected title', 'post_excerpt' => 'Editorial excerpt.' ) ), 'Editorial fixture failed.' );
	$after_edit = ps_pen_paper_wiki_managed_articles( $u );
	$check( 1 === count( $after_edit ), 'Owned article identity/type changed after editorial update.' );
	$check( true === ps_pen_paper_save_rulebook_entry( $universe, 'entries', $rule_public, array(
		'name' => 'Long jump revised', 'text' => 'Use the actual rules.', 'category' => $cat_child, 'visibility' => 'group', 'physics' => array(),
	), '1' ), 'Real rule save failed.' );
	$check( ps_pen_paper_valid_wiki_sync_job( get_post_meta( $u, '_pspp_wiki_sync_dirty', true ) ), 'Source save did not persist sync work.' );
	ps_pen_paper_wiki_sync_tick( $u );
	$check( $prose === get_post( $managed_id )->post_content && ! get_post_meta( $u, '_pspp_wiki_sync_dirty', true ), 'Staging changed live prose or failed to acknowledge committed work.' );
	$managed_state = get_post_meta( $managed_id, '_pspp_wiki_managed', true );
	$check( isset( $managed_state['pending']['section'] ) && false !== strpos( $managed_state['pending']['section'], 'Use the actual rules.' ), 'Queued change not prepared.' );
	$stale = hash( 'sha256', serialize( $managed_state ) );
	$check( true === ps_pen_paper_save_rulebook_entry( $universe, 'categories', $cat_child, array( 'name' => 'Leaping', 'parent' => $cat_root ), '2' ), 'Category rename failed.' );
	$check( is_wp_error( ps_pen_paper_run_wiki_sync( $u, $managed_id, $stale ) ) && $prose === get_post( $managed_id )->post_content, 'Stale prepared source published.' );
	$policy['rules'] = 'publish';
	$check( true === ps_pen_paper_configure_wiki_sync( $universe, $policy, '4', 'confirmed' ), 'Automatic mode activation failed.' );
	$notification_callback = array( Wiki::get_instance()->notifications, 'send_notifications' ); $notification_suspended = false;
	$reject_managed = static function ( $data ) use ( $notification_callback, &$notification_suspended ) {
		if ( 'psource_wiki' === $data['post_type'] && 'publish' === $data['post_status'] ) {
			$notification_suspended = false === has_action( 'pre_post_update', $notification_callback ) && false === has_action( 'post_updated', $notification_callback );
			$data['post_status'] = 'draft';
		}
		return $data;
	};
	add_filter( 'wp_insert_post_data', $reject_managed );
	$check( is_wp_error( ps_pen_paper_run_wiki_sync( $u ) ) && $prose === get_post( $managed_id )->post_content &&
		'Jumping' === get_term( $leaf_id, 'psource_wiki_category' )->name, 'Failed sync did not roll back content and taxonomy.' );
	remove_filter( 'wp_insert_post_data', $reject_managed );
	$check( $notification_suspended && ( false !== has_action( 'pre_post_update', $notification_callback ) || false !== has_action( 'post_updated', $notification_callback ) ), 'Native notifications were not suspended/restored around the rollback.' );
	ps_pen_paper_wiki_sync_tick( $u );
	$updated = get_post( $managed_id )->post_content;
	$check( false !== strpos( $updated, 'Use the actual rules.' ) && 0 === strpos( $updated, '<p>Editorial text before.</p>' ) &&
		substr( $updated, -28 ) === '<p>Editorial text after.</p>' && 'publish' === get_post_status( $managed_id ), 'Auto-sync lost editorial prose.' );
	$managed_state = get_post_meta( $managed_id, '_pspp_wiki_managed', true );
	$check( array( $leaf_id ) === $managed_state['terms'] && 'Leaping' === get_term( $leaf_id, 'psource_wiki_category' )->name &&
		$middle_id === (int) get_term( $leaf_id, 'psource_wiki_category' )->parent, 'Category rename changed identity or hierarchy.' );
	wp_update_post( array( 'ID' => $managed_id, 'post_content' => str_replace( 'Use the actual rules.', 'Edited inside managed area.', $updated ) ) );
	ps_pen_paper_wiki_sync_queue( $u, '_pspp_rulebook', $book, $book ); ps_pen_paper_wiki_sync_tick( $u );
	$check( get_post_meta( $u, '_pspp_wiki_sync_error', true ) && get_post_meta( $u, '_pspp_wiki_sync_dirty', true ) &&
		false !== strpos( get_post( $managed_id )->post_content, 'Edited inside managed area.' ), 'Managed conflict was hidden, overwritten or lost its retry job.' );
	wp_update_post( array( 'ID' => $managed_id, 'post_content' => $updated ) ); ps_pen_paper_wiki_sync_tick( $u );
	$check( ! get_post_meta( $u, '_pspp_wiki_sync_error', true ) && ! get_post_meta( $u, '_pspp_wiki_sync_dirty', true ), 'Repair/retry did not clear the error and job.' );
	$check( is_wp_error( ps_pen_paper_atomic_event( $u, static function () use ( $u ) {
		$queued = ps_pen_paper_wiki_sync_queue( $u, '_pspp_rulebook', array(), array() );
		return is_wp_error( $queued ) ? $queued : new WP_Error( 'fixture_rollback', 'Expected rollback' );
	} ) ) && ! get_post_meta( $u, '_pspp_wiki_sync_dirty', true ), 'A rolled-back source transaction left a sync job.' );
	$probe_ran = false; add_shortcode( 'wiki_managed_probe', function () use ( &$probe_ran ) { $probe_ran = true; return 'EXECUTED'; } );
	do_shortcode( ps_pen_paper_wiki_sync_section( '[wiki_managed_probe]', '[wiki_managed_probe]', array( array( '[wiki_managed_probe]', '[wiki_managed_probe]' ) ) ) );
	remove_shortcode( 'wiki_managed_probe' ); $check( ! $probe_ran, 'A managed name, label or value executed a shortcode.' );
	$character_rules = ps_pen_paper_save_rules( $u, array( 'name' => 'Privacy test', 'description' => '', 'fields' => array(
		array( 'id' => '', 'label' => 'NEVER_PUBLIC_CHARACTER_FIELD', 'type' => 'text', 'description' => '' ),
	) ), '0' );
	$check( ! is_wp_error( $character_rules ), 'Privacy schema fixture failed.' ); $private_field = $character_rules['fields'][0]['id'];
	$character = ps_pen_paper_save_character( $u, 0, $users['gm'], array( 'name' => 'Public character name', 'values' => array( $private_field => 'NEVER_PUBLIC_CHARACTER_VALUE' ) ), '0', '1' );
	$check( is_int( $character ), 'Character fixture failed.' );
	$item_data = array( 'name' => 'Public staff', 'description' => 'A useful walking staff.', 'kind' => 'tool', 'rarity' => 'common', 'rarity_label' => 'Common', 'color' => '#ffffff', 'asset_id' => 0,
		'properties' => array( 'Length' => 'Two spans' ), 'bonuses' => array(), 'tags' => array( 'wood' ), 'categories' => array( 'Tools' ) );
	$item = wp_insert_post( array( 'post_type' => 'pspp_item', 'post_status' => 'private', 'post_parent' => $u, 'post_author' => $users['gm'] ), true );
	$check( is_int( $item ) && add_post_meta( $item, '_pspp_item', array( 'revision' => 1, 'item' => $item_data ), true ), 'Item fixture failed.' );
	$proposal = wp_insert_post( array( 'post_type' => 'pspp_item', 'post_status' => 'private', 'post_parent' => $u, 'post_author' => $users['gm'] ), true );
	$item_data['name'] = 'NEVER_PUBLIC_PROPOSAL';
	add_post_meta( $proposal, '_pspp_item', array( 'revision' => 1, 'item' => $item_data, 'status' => 'proposed' ), true );
	$policy['bestiary'] = 'prepare'; $policy['characters'] = 'publish'; $policy['items'] = 'publish';
	$check( true === ps_pen_paper_configure_wiki_sync( $universe, $policy, '5', 'confirmed' ), 'Other domain policies failed.' );
	$previous_identity = get_current_user_id(); wp_set_current_user( 0 );
	$check( true === ps_pen_paper_run_wiki_sync( $u ), 'Background sync needed an interactive user.' ); wp_set_current_user( $previous_identity );
	$managed = ps_pen_paper_wiki_managed_articles( $u ); $check( 4 === count( $managed ), 'Approved source adapters omitted or duplicated entries.' );
	$adopted_state = get_post_meta( $wiki_id, '_pspp_wiki_managed', true );
	$check( 'Native editorial addition.' === get_post( $wiki_id )->post_content && $adopted_state['pending'] &&
		'' === $adopted_state['section_hash'], 'Staged adoption changed an existing public article.' );
	$check( true === ps_pen_paper_run_wiki_sync( $u, $wiki_id, hash( 'sha256', serialize( $adopted_state ) ) ), 'Prepared adoption could not be published.' );
	$legacy_state = ps_pen_paper_get_wiki_entry( $universe, $entry );
	$legacy_write = ps_pen_paper_save_wiki_entry( $universe, $entry, $input, (string) $legacy_state['revision'], '6', 'confirmed' );
	$check( is_wp_error( $legacy_write ) && 'wiki_managed' === $legacy_write->get_error_code(), 'Legacy whole-text editor could overwrite a managed article.' );
	$check( false !== strpos( get_post( $wiki_id )->post_content, 'Native editorial addition.' ) &&
		false !== strpos( get_post( $wiki_id )->post_content, 'pspp:stammdaten:start' ) &&
		'Public pilot' === get_post( $wiki_id )->post_title, 'Existing source article was duplicated or its editorial content/title overwritten.' );
	$public_data = serialize( ps_pen_paper_wiki_managed_articles( $u ) );
	$check( false !== strpos( $public_data, 'Public character name' ) && false !== strpos( $public_data, 'Public staff' ) &&
		false !== strpos( $public_data, 'Two spans' ) && false !== strpos( $public_data, 'PRIVATE_RENAMED' ) &&
		false === strpos( $public_data, 'PRIVATE_SECRET' ) && false === strpos( $public_data, 'PRIVATE_WORLD_SECRET' ) &&
		false === strpos( $public_data, 'NEVER_PUBLIC_' ), 'Approved source adapters leaked private fields or proposals.' );
	$item_article = 0;
	foreach ( $managed as $article ) {
		if ( get_post_meta( $article->ID, '_pspp_wiki_managed', true )['owner'][2] === 'item:' . $item ) { $item_article = (int) $article->ID; }
	}
	$check( $item_article > 0, 'Item mapping missing.' );
	$item_term = get_post_meta( $item_article, '_pspp_wiki_managed', true )['terms'][0];
	$check( $npc === ps_pen_paper_save_npc( $universe, $npc, $npc_input, '2' ), 'Catalogue indexing fixture failed.' );
	$document = ps_pen_paper_universe_document( $u );
	$category_symbols = ps_pen_paper_physics_symbol_registry_lookup( $document['physics_symbols'] );
	$item_category_symbol = $category_symbols[ ps_pen_paper_physics_symbol_key( 'category', 'item', 'Tools' ) ];
	$rename = ps_pen_paper_rename_physics_symbol( $u, $item_category_symbol, 'Implements', (string) $document['revision'], ps_pen_paper_scope_epoch( $u ) );
	$check( ! is_wp_error( $rename ), 'Category symbol rename failed: ' . ( is_wp_error( $rename ) ? $rename->get_error_message() : '' ) );
	ps_pen_paper_wiki_sync_tick( $u );
	$check( array( $item_term ) === get_post_meta( $item_article, '_pspp_wiki_managed', true )['terms'] &&
		'Implements' === get_term( $item_term, 'psource_wiki_category' )->name, 'Index adoption/category rename churned the Wiki category ID.' );
	ob_start(); ps_pen_paper_render_source_wiki_link( $universe, 'item:' . $item ); $source_link = ob_get_clean();
	$check( false !== strpos( $source_link, esc_url( get_permalink( $item_article ) ) ), 'Source form did not link its public article.' );
	ps_pen_paper_wiki_sync_queue( $u, '_pspp_rulebook', array(), array() );
	$backup = ps_pen_paper_export_campaign( $c, 'complete' );
	$check( ! is_wp_error( $backup ) && false === strpos( serialize( $backup['payload']['records'] ), '_pspp_wiki_sync_dirty' ) &&
		false === strpos( serialize( $backup['payload']['records'] ), '_pspp_wiki_sync_error' ), 'Backup copied local sync work/errors.' );
	$parsed = ps_pen_paper_parse_import( wp_json_encode( $backup ) );
	$check( ! is_wp_error( $parsed ), 'Managed policy backup could not be parsed.' );
	$options = array( 'operation' => 'copy', 'target_id' => 0, 'universe_mode' => 'copy', 'universe_id' => 0, 'users' => array(), 'bases' => array() );
	foreach ( $parsed['users'] as $user_id => $requirement ) { $options['users'][ $user_id ] = $users['gm']; }
	$map = array(); $next = 1000000;
	foreach ( array_keys( $parsed['records'] ) as $source_id ) { $map[ $source_id ] = $next++; }
	$prepared = ps_pen_paper_prepare_import( $parsed, $options, $map );
	$check( ! is_wp_error( $prepared ), 'Managed policy backup could not be prepared: ' . ( is_wp_error( $prepared ) ? $prepared->get_error_message() : '' ) );
	foreach ( $prepared[ $u ]['meta'] as $meta ) {
		$check( '_pspp_wiki' !== $meta['key'], 'Import reactivated an external Wiki publication policy.' );
	}
	$check( true === ps_pen_paper_save_rulebook_entry( $universe, 'entries', $rule_public, array(
		'name' => 'Another source title', 'text' => 'Second public revision.', 'category' => $cat_child, 'visibility' => 'group', 'physics' => array(),
	), '3' ), 'Second source update failed.' ); ps_pen_paper_wiki_sync_tick( $u );
	$check( 'Editor-selected title' === get_post( $managed_id )->post_title && 'Editorial excerpt.' === get_post( $managed_id )->post_excerpt &&
		false !== strpos( get_post( $managed_id )->post_content, 'Second public revision.' ), 'Repeated sync overwrote editorial title/excerpt.' );
	$check( true === ps_pen_paper_save_rulebook_entry( $universe, 'entries', $rule_public, array(
		'name' => 'Now private', 'text' => 'Never update public text with this.', 'category' => $cat_child, 'visibility' => 'gm', 'physics' => array(),
	), '4' ), 'Visibility change failed.' );
	ps_pen_paper_wiki_sync_tick( $u );
	$check( 'draft' === get_post_status( $managed_id ) && false === strpos( get_post( $managed_id )->post_content, 'Never update public text' ), 'Withdrawn rule remained published or copied private text.' );
	wp_delete_post( $item, true ); ps_pen_paper_wiki_sync_tick( $u );
	$check( 'draft' === get_post_status( $item_article ), 'Deleted item kept its managed article public.' );
	ob_start(); ps_pen_paper_render_source_wiki_link( $universe, 'item:' . $item ); $source_link = ob_get_clean();
	$check( '' === $source_link, 'Source link cache retained a withdrawn article.' );
	$check( true === ps_pen_paper_save_rulebook_entry( $campaign, 'entries', '', array(
		'name' => 'Campaign public rule', 'text' => 'Scoped written rule.', 'category' => '', 'visibility' => 'group', 'physics' => array(),
	), '0' ), 'Campaign rule save failed.' ); ps_pen_paper_wiki_sync_tick( $u );
	$campaign_article = 0;
	foreach ( ps_pen_paper_wiki_managed_articles( $u ) as $article ) {
		if ( get_post_meta( $article->ID, '_pspp_wiki_managed', true )['owner'][1] === $c ) { $campaign_article = (int) $article->ID; }
	}
	$check( $campaign_article && 'publish' === get_post_status( $campaign_article ), 'Linked campaign rule was not synchronized.' );
	wp_update_post( array( 'ID' => $c, 'post_status' => 'trash' ) ); ps_pen_paper_wiki_sync_tick( $u );
	$check( 'draft' === get_post_status( $campaign_article ), 'Retired campaign kept its managed rules public.' );
	$config_before_pause = get_post_meta( $u, '_pspp_wiki', true );
	$check( true === ps_pen_paper_configure_wiki_sync( $universe, ps_pen_paper_wiki_sync_default(), '6', 'confirmed' ), 'Policy pause failed.' );
	ps_pen_paper_wiki_sync_tick( $u );
	$check( ! get_post_meta( $u, '_pspp_wiki_sync_dirty', true ), 'Paused work was not acknowledged.' );
	$log = ps_pen_paper_get_events( $universe ); $check( ! is_wp_error( $log ), 'Managed policy journal unreadable.' );
	foreach ( $log['events'] as $event ) { ob_start(); ps_pen_paper_render_event_details( $event, $universe ); ob_end_clean(); }
	$native = wp_insert_post( array( 'post_type' => 'psource_wiki', 'post_status' => 'publish', 'post_title' => 'Arschspalter',
		'post_content' => 'Eine gemeinsam erfundene Axt. [not_executable]' ), true );
	$check( is_int( $native ), 'Wiki-first article creation failed.' ); $native_ids[] = $native;
	$axes = wp_insert_term( 'Waffen - Äxte ' . wp_generate_uuid4(), 'psource_wiki_category', array( 'parent' => $config['categories']['items']['id'] ) );
	$tag = wp_insert_term( 'Wiki gadget ' . wp_generate_uuid4(), 'psource_wiki_tag' );
	$check( ! is_wp_error( $axes ) && ! is_wp_error( $tag ), 'Wiki-first taxonomy fixture failed.' );
	$term_ids[] = (int) $axes['term_id']; $tag_ids[] = (int) $tag['term_id'];
	wp_set_object_terms( $native, array( (int) $axes['term_id'] ), 'psource_wiki_category' );
	wp_set_object_terms( $native, array( (int) $tag['term_id'] ), 'psource_wiki_tag' );
	$binding = ps_pen_paper_wiki_entity_config( $universe );
	$source = ps_pen_paper_wiki_entity_source( $binding, $native );
	$check( ! is_wp_error( $source ), 'Public universe article was unavailable for explicit linking.' );
	$check( ! is_wp_error( ps_pen_paper_save_equipment_schema( $universe, array( 'slots' => '', 'rarities' => 'common | Common | #ffffff' ), '0' ) ), 'Wiki-first equipment schema failed.' );
	$wiki_input = array( 'name' => 'Overridden by selected Wiki title', 'description' => '', 'kind' => 'supply',
		'rarity' => 'common', 'binding' => 'tradeable', 'properties' => 'Reichweite | 4', 'bonuses' => array(),
		'wiki_article' => $native . ':' . $source['fingerprint'] );
	$schema = ps_pen_paper_equipment_schema( $universe );
	$wiki_input['rarity'] = array_key_first( $schema['rarities'] );
	$linked_item = ps_pen_paper_save_item( $universe, 0, $wiki_input, '0' );
	$check( is_int( $linked_item ), 'Wiki-first item creation failed: ' . ( is_wp_error( $linked_item ) ? $linked_item->get_error_message() : '' ) );
	$entity = ps_pen_paper_get_item( $universe, $linked_item )['item'];
	$check( 'Arschspalter' === $entity['name'] && '' === $entity['description'] &&
		$source['tags'] === ps_pen_paper_entity_tags( $entity ) && $source['categories'] === ps_pen_paper_entity_tags( $entity, 'categories' ) &&
		false === strpos( serialize( $entity ), '[not_executable]' ), 'Wiki text was copied/executed or structured facts were lost.' );
	$index = ps_pen_paper_physics_source_index( $u, true, true, null, true );
	$check( ! is_wp_error( $index ) && in_array( 'actor:inventory:tag:' . $source['tags'][0], array_column( $index['symbols'], 'value' ), true ),
		'Wiki tags did not reach actual engine symbol sources.' );
	$check( '' === get_post_meta( $native, '_pspp_wiki_managed', true ), 'Reading/linking a Wiki article implicitly activated publication.' );
	$renamed_tag = 'Renamed wiki gadget ' . wp_generate_uuid4();
	wp_update_term( $tag['term_id'], 'psource_wiki_tag', array( 'name' => $renamed_tag ) );
	$check( is_wp_error( ps_pen_paper_save_item( $universe, $linked_item, $wiki_input, '1' ) ), 'A stale Wiki source was silently imported.' );
	$renamed_source = ps_pen_paper_wiki_entity_source( $binding, $native );
	$wiki_input['wiki_article'] = $native . ':' . $renamed_source['fingerprint'];
	$check( $linked_item === ps_pen_paper_save_item( $universe, $linked_item, $wiki_input, '1' ), 'Explicit Wiki refresh failed.' );
	$entity = ps_pen_paper_get_item( $universe, $linked_item )['item'];
	$check( in_array( $renamed_tag, ps_pen_paper_entity_tags( $entity ), true ) && in_array( $source['tags'][0], ps_pen_paper_entity_tags( $entity ), true ),
		'Wiki term rename invalidated existing engine tag predicates.' );
	$registry = ps_pen_paper_universe_document( $u )['physics_symbols'];
	$lookup = ps_pen_paper_physics_symbol_registry_lookup( $registry );
	$check( $lookup[ ps_pen_paper_physics_symbol_key( 'tag', 'universe', $source['tags'][0] ) ] ===
		$lookup[ ps_pen_paper_physics_symbol_key( 'tag', 'universe', $renamed_tag ) ] &&
		$lookup[ ps_pen_paper_physics_symbol_key( 'source', 'runtime', 'actor:inventory:tag:' . $source['tags'][0] ) ] ===
		$lookup[ ps_pen_paper_physics_symbol_key( 'source', 'runtime', 'actor:inventory:tag:' . $renamed_tag ) ], 'Wiki tag rename replaced persistent symbol UUIDs.' );
	$fresh_input = ps_pen_paper_prepare_entity_wiki( $universe, $wiki_input, array(), 'item' );
	$check( ! is_wp_error( $fresh_input ) && in_array( $source['tags'][0], ps_pen_paper_entity_tags( $fresh_input ), true ),
		'New Wiki-linked entities lost the canonical keys of previously renamed tags.' );
	$native_npc = wp_insert_post( array( 'post_type' => 'psource_wiki', 'post_status' => 'publish',
		'post_title' => 'Improvisiertes Wesen', 'post_content' => 'Nur redaktioneller Text.' ), true );
	$check( is_int( $native_npc ), 'Wiki-first bestiary article failed.' ); $native_ids[] = $native_npc;
	wp_set_object_terms( $native_npc, array( $config['root_id'] ), 'psource_wiki_category' );
	wp_set_object_terms( $native_npc, array( (int) $tag['term_id'] ), 'psource_wiki_tag' );
	$npc_source = ps_pen_paper_wiki_entity_source( $binding, $native_npc );
	$check( ! is_wp_error( $npc_source ), 'Wiki-first bestiary source failed.' );
	$npc_wiki_input = array( 'kind' => 'enemy', 'name' => 'Ignored title', 'description' => '', 'secret' => 'Nur Spielleitung',
		'properties' => 'Gestalt | Chimäre', 'values' => 'Kraft | 9', 'scene_id' => '0',
		'wiki_article' => $native_npc . ':' . $npc_source['fingerprint'] );
	$linked_npc = ps_pen_paper_save_npc( $universe, 0, $npc_wiki_input, '0' );
	$check( is_int( $linked_npc ), 'Wiki-first bestiary save failed: ' . ( is_wp_error( $linked_npc ) ? $linked_npc->get_error_message() : '' ) );
	$npc_entity = ps_pen_paper_get_npc( $universe, $linked_npc )['npc'];
	$check( 'Improvisiertes Wesen' === $npc_entity['name'] && '' === $npc_entity['description'] &&
		9 === $npc_entity['values'][0]['value'] && in_array( $source['tags'][0], ps_pen_paper_entity_tags( $npc_entity ), true ) &&
		'' === get_post_meta( $native_npc, '_pspp_wiki_managed', true ), 'Bestiary source lost values/tag aliases or implicitly published data.' );
	$npc_wiki_input['wiki_article'] = 'detach'; $npc_wiki_input['name'] = 'Entkoppeltes Wesen';
	$check( $linked_npc === ps_pen_paper_save_npc( $universe, $linked_npc, $npc_wiki_input, '1' ) &&
		array() === ps_pen_paper_entity_tags( ps_pen_paper_get_npc( $universe, $linked_npc )['npc'] ), 'Detached bestiary entry retained Wiki-derived tags.' );
	$original_item = get_post_meta( $linked_item, '_pspp_item', true );
	$broken_item = $original_item;
	$broken_item['item']['wiki']['url'] = home_url( '/?psource_wiki=missing-' . wp_generate_uuid4() );
	update_post_meta( $linked_item, '_pspp_item', $broken_item );
	$articles_before = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = %s", 'psource_wiki' ) );
	$policy = ps_pen_paper_wiki_sync_default(); $policy['items'] = 'publish';
	$check( true === ps_pen_paper_configure_wiki_sync( $universe, $policy, '7', 'confirmed' ), 'Enable explicit publication for Wiki-first source.' );
	ps_pen_paper_wiki_sync_tick( $u );
	$check( get_post_meta( $u, '_pspp_wiki_sync_error', true ) && get_post_meta( $u, '_pspp_wiki_sync_dirty', true ) &&
		$articles_before === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_type = %s", 'psource_wiki' ) ),
		'An unresolved Wiki source was silently duplicated or its retry job was lost.' );
	update_post_meta( $linked_item, '_pspp_item', $original_item );
	ps_pen_paper_wiki_sync_tick( $u );
	$managed_source = get_post_meta( $native, '_pspp_wiki_managed', true );
	$check( ps_pen_paper_valid_wiki_managed_state( $managed_source ) && 'item:' . $linked_item === $managed_source['owner'][2] &&
		false !== strpos( get_post( $native )->post_content, 'Eine gemeinsam erfundene Axt.' ) &&
		false !== strpos( get_post( $native )->post_content, 'pspp:stammdaten:start' ), 'Wiki-first source was duplicated or editorial prose overwritten.' );
	$outside = wp_insert_post( array( 'post_type' => 'psource_wiki', 'post_status' => 'publish', 'post_title' => 'Outside universe', 'post_content' => 'Public but unrelated' ), true );
	$native_ids[] = $outside;
	$check( is_wp_error( ps_pen_paper_wiki_entity_source( $binding, $outside ) ), 'An unrelated Wiki article crossed the universe boundary.' );
	wp_set_object_terms( $native, array(), 'psource_wiki_tag' );
	$without_tag = ps_pen_paper_wiki_entity_source( $binding, $native );
	$wiki_input['wiki_article'] = $native . ':' . $without_tag['fingerprint'];
	$check( $linked_item === ps_pen_paper_save_item( $universe, $linked_item, $wiki_input, '2' ) &&
		array() === ps_pen_paper_entity_tags( ps_pen_paper_get_item( $universe, $linked_item )['item'] ), 'Removed Wiki tags survived through rename aliases.' );
	wp_set_current_user( 0 );
	$query = new WP_Query( array( 'post_type' => 'psource_wiki', 'post_status' => 'publish', 'p' => $wiki_id ) );
	$check( 1 === count( $query->posts ) && false === strpos( serialize( $query->posts ), 'PRIVATE_SECRET' ) &&
		false === strpos( serialize( $query->posts ), 'NEVER_PUBLIC_' ), 'Public article missing or leaked private fields.' );
	WP_CLI::success( 'Real PS Wiki manual/managed opt-in, domain permissions, prepare/publish, hierarchy identity, editorial preservation, stale approvals, transactional rollback, durable source updates/retries, shortcode safety, private-field filtering and withdrawal passed.' );
} finally {
	if ( isset( $fail ) ) { remove_filter( 'wp_insert_post_data', $fail, 10 ); }
	if ( isset( $reject_managed ) ) { remove_filter( 'wp_insert_post_data', $reject_managed ); }
	wp_set_current_user( $original_user );
	if ( isset( $u ) && is_int( $u ) && ps_pen_paper_wiki_available() ) {
		foreach ( ps_pen_paper_wiki_managed_articles( $u ) as $post ) { wp_delete_post( $post->ID, true ); }
		$managed_terms = get_terms( array( 'taxonomy' => 'psource_wiki_category', 'hide_empty' => false, 'meta_key' => '_pspp_wiki_sync_owner', 'meta_value' => $u . ':', 'meta_compare' => 'LIKE' ) );
		if ( ! is_wp_error( $managed_terms ) ) { foreach ( $managed_terms as $term ) {
			if ( 0 === strpos( get_term_meta( $term->term_id, '_pspp_wiki_sync_owner', true ), $u . ':' ) ) { wp_delete_term( $term->term_id, 'psource_wiki_category' ); }
		} }
	}
	foreach ( $native_ids as $id ) { wp_delete_post( $id, true ); }
	foreach ( $tag_ids as $id ) { wp_delete_term( $id, 'psource_wiki_tag' ); }
	foreach ( array_reverse( $term_ids ) as $id ) { wp_delete_term( $id, 'psource_wiki_category' ); }
	foreach ( $parents as $parent ) {
		foreach ( get_posts( array( 'post_type' => array( 'pspp_npc', 'pspp_wiki_entry', 'pspp_scene', 'pspp_event', 'pspp_item', 'pspp_character' ), 'post_status' => array( 'private', 'draft' ), 'post_parent' => $parent, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) { wp_delete_post( $child, true ); }
		wp_delete_post( $parent, true );
	}
	foreach ( $users as $user ) { is_multisite() ? wpmu_delete_user( $user ) : wp_delete_user( $user ); }
}
