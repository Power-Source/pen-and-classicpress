<?php
/** Run serially with WP-CLI against a disposable development site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
foreach ( array( 'campaign', 'universe', 'character', 'event', 'npc', 'item', 'asset' ) as $type ) { call_user_func( 'ps_pen_paper_register_' . $type . '_type' ); }
ps_pen_paper_register_wiki_type(); ps_pen_paper_register_loot_types();
$original_user = get_current_user_id(); $original_get = $_GET; $original_post = $_POST; $original_request = $_REQUEST;
$users = array(); $scopes = array(); $page = 0;
$check = function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$capture = function ( $page_id ) {
	ob_start();
	try { ps_pen_paper_render_settings_directory( $page_id ); return ob_get_contents(); }
	finally { ob_end_clean(); }
};
$xpath = function ( $html ) {
	$document = new DOMDocument(); $previous = libxml_use_internal_errors( true );
	try { $document->loadHTML( '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>' ); }
	finally { libxml_clear_errors(); libxml_use_internal_errors( $previous ); }
	return new DOMXPath( $document );
};
try {
	foreach ( array( 'gm', 'other', 'player' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-settings-' . wp_generate_password( 14, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( is_int( $id ), 'Fixture account creation failed.' ); $users[ $role ] = $id;
	}
	foreach ( array( 'gm', 'other' ) as $role ) { get_userdata( $users[ $role ] )->add_cap( 'ps_pen_paper_create_campaigns' ); }
	$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Settings test page', 'post_content' => '[ps_pen_paper]' ), true );
	$check( is_int( $page ), 'Fixture page failed.' );
	wp_set_current_user( $users['gm'] );
	$world_a = ps_pen_paper_save_universe( 0, array( 'name' => 'Settings world A', 'description' => '' ), '0' );
	$world_b = ps_pen_paper_save_universe( 0, array( 'name' => 'Settings world B', 'description' => '' ), '0' );
	$check( is_int( $world_a ) && is_int( $world_b ), 'Owned worlds failed.' ); $scopes[] = $world_a; $scopes[] = $world_b;
	ps_pen_paper_register_admin_menu();
	$menu_slugs = array_column( $GLOBALS['submenu']['ps-pen-paper'], 2 );
	$check( in_array( 'ps-pen-paper-universe-' . $world_a, $menu_slugs, true ) &&
		in_array( 'ps-pen-paper-universe-' . $world_b, $menu_slugs, true ), 'Managed universes did not get WordPress submenu entries.' );
	$check( ! in_array( 'ps-pen-paper-campaigns', $menu_slugs, true ) &&
		! in_array( 'ps-pen-paper-characters', $menu_slugs, true ), 'Cross-universe directories appeared in the main menu.' );
	$world_hook = get_plugin_page_hookname( 'ps-pen-paper-universe-' . $world_a, 'ps-pen-paper' );
	ps_pen_paper_enqueue_admin_assets( $world_hook );
	$check( wp_style_is( 'ps-pen-paper-equipment', 'enqueued' ) && wp_script_is( 'ps-pen-paper-admin', 'enqueued' ),
		'Universe admin page did not enqueue its assets.' );
	$campaign_a = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Campaign A' ), true );
	$check( is_int( $campaign_a ), 'Campaign A failed.' ); $scopes[] = $campaign_a;
	add_post_meta( $campaign_a, '_pspp_gm', (string) $users['gm'] );
	$check( ! is_wp_error( ps_pen_paper_link_new_campaign( $campaign_a, $world_a, '1' ) ), 'Campaign A association failed.' );
	foreach ( array( $world_a => 'Hero A', $world_b => 'Hero B' ) as $world_id => $name ) {
		$rules = ps_pen_paper_save_rules( $world_id, array( 'name' => 'Rules', 'description' => '', 'dice' => array( '6' ), 'fields' => array() ), '0' );
		$check( ! is_wp_error( $rules ), 'Character rules fixture failed.' );
		$character = ps_pen_paper_save_character( $world_id, 0, $users['gm'], array( 'name' => $name, 'values' => array() ), '0', '1' );
		$check( is_int( $character ), 'Character fixture failed.' );
	}
	ob_start();
	try { ps_pen_paper_render_dashboard(); $dashboard = ob_get_contents(); }
	finally { ob_end_clean(); }
	$check( false !== strpos( $dashboard, 'Settings world A' ) && false !== strpos( $dashboard, 'Settings world B' ),
		'Dashboard did not show managed universes.' );
	ob_start();
	try { ps_pen_paper_render_universe_characters( ps_pen_paper_get_universe( $world_a ), 0 ); $workspace = ob_get_contents(); }
	finally { ob_end_clean(); }
	$workspace_dom = $xpath( $workspace );
	$check( 9 === $workspace_dom->query( '//nav[@aria-label="Universumsbereiche"]/a[@title and svg[@aria-hidden="true"] and span[@class="pspp-universe-nav-label"]]' )->length,
		'Universe navigation icons or accessible labels are missing.' );
	$toolbar = '//*[@class="pspp-universe-toolbar"]';
	$check( 1 === $workspace_dom->query( $toolbar . '//button[@data-universe-menu-toggle]' )->length &&
		1 === $workspace_dom->query( $toolbar . '//nav[@aria-label="Universumsbereiche"]' )->length &&
		1 === $workspace_dom->query( $toolbar . '//form[contains(@class,"pspp-universe-search")]//input[@type="search" and @name="pspp_universe_search"]' )->length &&
		1 === $workspace_dom->query( $toolbar . '//form[contains(@class,"pspp-universe-search")]//input[@type="radio" and @name="pspp_universe_filter" and @value="bestiary"]' )->length &&
		2 === $workspace_dom->query( $toolbar . '//div[@class="pspp-universe-action"]/details/summary[svg and span[@class="pspp-visually-hidden"]]' )->length,
		'Compact toolbar lost its navigation, search filter or accessible quick actions.' );
	$check( 1 === $workspace_dom->query( '//*[@data-universe-tab="overview"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-tab="settings"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-tab="items"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-tab="bestiary"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-tab="physics"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-tab="chapters"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-tab="characters"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-tab="rules"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-tab="tools"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-panel="overview"]//a[contains(@href, "#pspp-universe-chapters")]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-panel="chapters"]//a[text()="Campaign A"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-panel="settings"]//form[input[@name="pspp_settings_return" and @value="workspace"]]//input[@name="universe[name]"]' )->length,
		'Universe overview, tabs or settings were not rendered.' );
	$check( 1 === $workspace_dom->query( '//*[@data-universe-panel="characters"]//a[text()="Hero A"]' )->length &&
		0 === $workspace_dom->query( '//*[@data-universe-panel="characters"]//a[text()="Hero B"]' )->length &&
		1 === $workspace_dom->query( '//*[@data-universe-panel="chapters"]//form[.//input[@name="pspp_operation" and @value="create"]]//select[@name="universe_id"]/option[@value="' . $world_a . '"]' )->length &&
		0 === $workspace_dom->query( '//*[@data-universe-panel="chapters"]//form[.//input[@name="pspp_operation" and @value="create"]]//select[@name="universe_id"]/option[@value="' . $world_b . '"]' )->length,
		'Universe character list or campaign creation was not scoped to the current world.' );
	$policy_form = '//*[@data-universe-settings]//form[.//input[@name="policy[max_characters]"]]';
	$check( 6 === $workspace_dom->query( '//*[@data-settings-nav]/button[@data-settings-tab]' )->length &&
		1 === $workspace_dom->query( $policy_form . '//*[@data-settings-panel="characters"]//input[@name="policy[max_characters]"]' )->length &&
		1 === $workspace_dom->query( $policy_form . '//*[@data-settings-panel="access"]//select[@name="policy[item_creation]"]' )->length &&
		1 === $workspace_dom->query( $policy_form . '//*[@data-settings-panel="gallery"]//input[@name="policy[gallery][tags]"]' )->length &&
		1 === $workspace_dom->query( $policy_form . '//input[@name="policy_complete"]' )->length &&
		0 === $workspace_dom->query( '//*[@data-settings-panel and @hidden]' )->length,
		'Settings tabs lost their shared policy form or no-JavaScript fallback.' );
	$_GET = array( 'page' => 'ps-pen-paper-universe-' . $world_a, 'pspp_universe_section' => 'settings' );
	ob_start();
	try { ps_pen_paper_render_universe_admin_page(); $admin_workspace = ob_get_contents(); }
	finally { ob_end_clean(); }
	$admin_dom = $xpath( $admin_workspace );
	$check( 1 === $admin_dom->query( '//nav[@aria-label="Universumsbereiche"]//a[@aria-current="page" and contains(@href, "pspp_universe_section=settings")]' )->length &&
		1 === $admin_dom->query( '//*[@data-universe-panel="settings"]//input[@name="universe[name]"]' )->length &&
		0 === $admin_dom->query( '//*[@data-universe-panel="overview" or @data-universe-panel="bestiary"]' )->length,
		'Universe admin sections did not render as separate pages.' );
	$universe = ps_pen_paper_get_universe( $world_a );
	$check( ! is_wp_error( ps_pen_paper_save_universe_chapter( $world_b, '', 'Grüne Küste', 'Segel', '1' ) ), 'Search chapter fixture failed.' );
	$chapter_id = array_key_first( ps_pen_paper_universe_document( $world_b )['chapters'] );
	$chapter_search = ps_pen_paper_universe_search( ps_pen_paper_get_universe( $world_b ), $page, 'GRUNE KUSTE', 'chapters' );
	$check( ! is_wp_error( $chapter_search ) && 1 === count( $chapter_search['results'] ) &&
		false !== strpos( $chapter_search['results'][0]['url'], '#pspp-universe-chapter-' . $chapter_id ),
		'Chapter search did not match accents or link to its card.' );
	$wiki_id = wp_insert_post( array( 'post_type' => 'pspp_wiki_entry', 'post_status' => 'private', 'post_parent' => $world_b, 'post_title' => 'Search wiki fixture' ), true );
	$loot_id = wp_insert_post( array( 'post_type' => 'pspp_loot_table', 'post_status' => 'private', 'post_parent' => $world_b, 'post_title' => 'Search loot fixture' ), true );
	$check( is_int( $wiki_id ) && is_int( $loot_id ), 'Wiki and loot search fixtures failed.' );
	add_post_meta( $wiki_id, '_pspp_wiki_entry', array( 'revision' => 1, 'source_id' => 0, 'source_revision' => 0, 'wiki_id' => 1,
		'title' => 'Search lexicon', 'content' => 'Wasserzeichen', 'category' => 'places', 'fingerprint' => str_repeat( 'a', 64 ), 'published' => false ) );
	add_post_meta( $loot_id, '_pspp_loot_table', array( 'revision' => 1, 'table' => array( 'name' => 'Search treasure', 'die' => '4',
		'rows' => array( array( 'from' => 1, 'to' => 4, 'label' => 'Wasserperle', 'item' => null, 'quantity' => '0', 'money' => '0' ) ), 'currency' => null ) ) );
	$wiki_search = ps_pen_paper_universe_search( ps_pen_paper_get_universe( $world_b ), 0, 'Wasserzeichen', 'wiki' );
	$loot_search = ps_pen_paper_universe_search( ps_pen_paper_get_universe( $world_b ), 0, 'Wasserperle', 'loot' );
	$check( 1 === count( $wiki_search['results'] ) && false !== strpos( $wiki_search['results'][0]['url'], 'pspp_wiki_entry=' . $wiki_id ) &&
		1 === count( $loot_search['results'] ) && false !== strpos( $loot_search['results'][0]['url'], 'pspp_loot_table=' . $loot_id ),
		'Wiki or loot content search did not link to its entry.' );
	$campaign_search = ps_pen_paper_universe_search( $universe, 0, 'Campaign A', 'campaigns' );
	$check( ! is_wp_error( $campaign_search ) && 1 === count( $campaign_search['results'] ) &&
		false !== strpos( $campaign_search['results'][0]['url'], 'campaign_id=' . $campaign_a ),
		'Campaign search did not link to the visible campaign.' );
	$visible = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['other'], 'post_title' => 'Visible player campaign', 'post_content' => 'CAMPAIGN_PRIVATE_SECRET' ), true );
	$hidden = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['other'], 'post_title' => 'HIDDEN_CAMPAIGN_NAME' ), true );
	$check( is_int( $visible ) && is_int( $hidden ), 'Search visibility fixtures failed.' ); $scopes[] = $visible; $scopes[] = $hidden;
	foreach ( array( $visible, $hidden ) as $id ) {
		add_post_meta( $id, '_pspp_gm', (string) $users['other'] );
		add_post_meta( $id, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $world_a, 'name' => 'Settings world A' ) );
	}
	add_post_meta( $visible, '_pspp_player', (string) $users['gm'] );
	$_GET = array( 'pspp_view' => 'universes' );
	$player_search = ps_pen_paper_universe_search( $universe, $page, 'Visible player campaign', 'campaigns' );
	$check( 1 === count( $player_search['results'] ) && false === strpos( $player_search['results'][0]['url'], 'pspp_view=' ) &&
		array() === ps_pen_paper_universe_search( $universe, $page, 'HIDDEN_CAMPAIGN_NAME', 'campaigns' )['results'] &&
		array() === ps_pen_paper_universe_search( $universe, $page, 'CAMPAIGN_PRIVATE_SECRET', 'campaigns' )['results'],
		'Search exposed campaign secrets or linked a player to a management-only view.' );
	$filtered_search = ps_pen_paper_universe_search( $universe, 0, 'Campaign A', 'chapters' );
	$check( array() === $filtered_search['results'] && is_wp_error( ps_pen_paper_universe_search( $universe, 0, 'x', 'invalid' ) ),
		'Universe search ignored its filter or accepted an invalid filter.' );
	foreach ( array( 'Handelsregeln' => 'economy', 'Galerie' => 'gallery', 'Einladungen' => 'access', 'Charakterzustände' => 'conditions' ) as $term => $target ) {
		$results = ps_pen_paper_universe_search( $universe, 0, $term, 'settings' );
		$check( ! is_wp_error( $results ), 'Settings search failed: ' . $term );
		$matches = array_filter( $results['results'], static function ( $result ) use ( $target ) {
			return false !== strpos( $result['url'], '#pspp-settings-' . $target );
		} );
		$check( $matches, 'Settings search did not link to the matching subtab: ' . $term );
	}
	$help = ps_pen_paper_handbook_html( '15-gegenstaende-ausruestung.md' );
	$check( is_string( $help ) && false !== strpos( $help, 'Community-Profil, Gegenstände und Ausrüstung' ) &&
		false !== strpos( $help, 'pspp-help-15-gegenstaende-ausruestung-voraussetzungen-und-privater-profil-tab' ) &&
		false !== strpos( $help, 'docs/images/42-eigener-slot.png' ) &&
		false !== strpos( $help, 'action=pspp_handbook' ) &&
		is_wp_error( ps_pen_paper_handbook_html( '../../ps-pen-paper.php' ) ),
		'Handbook rendering, relative links, anchors or path allowlist failed.' );
	$check( false !== strpos( ps_pen_paper_npc_url( $universe, 0 ), 'pspp_universe_section=bestiary' ) &&
		false !== strpos( ps_pen_paper_loot_url( $universe, 0 ), 'pspp_universe_section=tools' ) &&
		false !== strpos( ps_pen_paper_wiki_url( $universe, 0 ), 'pspp_universe_section=tools' ) &&
		false !== strpos( ps_pen_paper_universe_url( $world_a, $page ), 'pspp_universe=' . $world_a ),
		'Admin section links or frontend compatibility were lost.' );
	$_GET = array();
	wp_set_current_user( $users['other'] );
	$check( is_wp_error( ps_pen_paper_universe_search( $universe, 0, 'Grüne', '' ) ),
		'Universe search exposed another user’s universe.' );
	wp_set_current_user( $users['gm'] );
	$legacy = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Legacy fixture' ), true );
	$check( is_int( $legacy ), 'Legacy fixture failed.' ); $scopes[] = $legacy; add_post_meta( $legacy, '_pspp_gm', (string) $users['gm'] );
	$round = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Private runtime round' ), true );
	$check( is_int( $round ), 'Round fixture failed.' ); $scopes[] = $round;
	add_post_meta( $round, '_pspp_gm', (string) $users['gm'] ); add_post_meta( $round, '_pspp_play_round', array( 'fixture' => true ) );
	wp_set_current_user( $users['other'] );
	$world_c = ps_pen_paper_save_universe( 0, array( 'name' => 'External settings world', 'description' => 'WORLD_SECRET' ), '0' );
	$check( is_int( $world_c ), 'External world failed.' ); $scopes[] = $world_c;
	$GLOBALS['submenu']['ps-pen-paper'] = array();
	ps_pen_paper_register_admin_menu();
	$other_menu_slugs = array_column( $GLOBALS['submenu']['ps-pen-paper'], 2 );
	$check( in_array( 'ps-pen-paper-universe-' . $world_c, $other_menu_slugs, true ) &&
		! in_array( 'ps-pen-paper-universe-' . $world_a, $other_menu_slugs, true ),
		'A foreign universe appeared in the WordPress submenu.' );
	$_GET = array( 'page' => 'ps-pen-paper-universe-' . $world_a );
	$denied = false;
	$die_handler = static function () { return static function () { throw new RuntimeException( 'forbidden universe page' ); }; };
	add_filter( 'wp_die_handler', $die_handler );
	try {
		ob_start();
		try { ps_pen_paper_render_universe_admin_page(); }
		catch ( RuntimeException $error ) {
			if ( 'forbidden universe page' !== $error->getMessage() ) { throw $error; }
			$denied = true;
		} finally { ob_end_clean(); }
	} finally { remove_filter( 'wp_die_handler', $die_handler ); $_GET = array(); }
	$check( $denied, 'A foreign universe admin page was directly accessible.' );
	$campaign_c = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['other'], 'post_title' => 'Shared campaign' ), true );
	$check( is_int( $campaign_c ), 'Shared campaign failed.' ); $scopes[] = $campaign_c;
	add_post_meta( $campaign_c, '_pspp_gm', (string) $users['other'] ); add_post_meta( $campaign_c, '_pspp_gm', (string) $users['gm'] );
	$check( ! is_wp_error( ps_pen_paper_link_new_campaign( $campaign_c, $world_c, '1' ) ), 'Shared campaign association failed.' );
	$player_campaign = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['other'], 'post_title' => 'Player only campaign' ), true );
	$check( is_int( $player_campaign ), 'Player campaign failed.' ); $scopes[] = $player_campaign;
	add_post_meta( $player_campaign, '_pspp_gm', (string) $users['other'] ); add_post_meta( $player_campaign, '_pspp_player', (string) $users['gm'] );
	$check( ! is_wp_error( ps_pen_paper_link_new_campaign( $player_campaign, $world_c, '1' ) ), 'Player campaign association failed.' );
	wp_set_current_user( $users['gm'] );
	ob_start();
	try { ps_pen_paper_render_dashboard(); $dashboard = ob_get_contents(); }
	finally { ob_end_clean(); }
	$check( false !== strpos( $dashboard, 'Legacy fixture' ) && false !== strpos( $dashboard, 'Shared campaign' ) &&
		false === strpos( $dashboard, 'WORLD_SECRET' ) && false === strpos( $dashboard, 'Private runtime round' ),
		'Dashboard lost accessible legacy or external campaigns, or exposed private world data.' );
	foreach ( array( $page, 0 ) as $page_id ) {
		$html = $capture( $page_id ); $dom = $xpath( $html );
		$group_a = '//details[@data-settings-universe="' . $world_a . '"]';
		$group_b = '//details[@data-settings-universe="' . $world_b . '"]';
		$group_c = '//details[@data-settings-universe="' . $world_c . '"]';
		$check( 1 === $dom->query( $group_a . '/summary[text()="Settings world A"]' )->length &&
			1 === $dom->query( $group_b . '/summary[text()="Settings world B"]' )->length &&
			1 === $dom->query( $group_c . '/summary[text()="External settings world"]' )->length,
			'Worlds were not grouped by their actual universe.' );
		$check( 1 === $dom->query( $group_a . '//option[@value="' . $campaign_a . '"]' )->length &&
			0 === $dom->query( $group_b . '//option[@value="' . $campaign_a . '"]' )->length &&
			1 === $dom->query( $group_c . '//option[@value="' . $campaign_c . '"]' )->length &&
			0 === $dom->query( '//option[@value="' . $player_campaign . '" or @value="' . $round . '"]' )->length &&
			1 === $dom->query( '//option[@value="' . $legacy . '"]' )->length,
			'Campaign grouping, role filtering, runtime exclusion or legacy access failed.' );
		$check( 1 === $dom->query( $group_a . '//input[@name="universe[name]"]' )->length &&
			1 === $dom->query( $group_a . '//input[@name="policy[max_characters]"]' )->length &&
			1 === $dom->query( $group_a . '//form[input[@name="pspp_settings_return" and @value="universe"]]//input[@name="universe[name]"]' )->length &&
			0 === $dom->query( $group_c . '//input[@name="universe[name]" or @name="policy[max_characters]"]' )->length &&
			false === strpos( $html, 'WORLD_SECRET' ), 'Universe settings leaked or were missing.' );
		$name = $page_id ? 'pspp_campaign' : 'campaign_id';
		$check( 1 === $dom->query( $group_a . '//form[@method="get" and contains(@action,"#pspp-settings")]//select[@name="' . $name . '"]' )->length,
			'Campaign settings selector does not target the correct interface.' );
		$check( 1 === $dom->query( '//details[summary[text()="Sicherung und Wiederherstellung"] and not(@open)]//section[@id="pspp-import"]' )->length,
			'Import settings were not available in a collapsed section.' );
	}
	$_GET = array( 'pspp_import_preview' => 'invalid' );
	$dom = $xpath( $capture( $page ) );
	$check( 1 === $dom->query( '//details[@open and summary[text()="Sicherung und Wiederherstellung"]]//section[@id="pspp-import"]' )->length,
		'The import preview section did not reopen.' );
	$_GET = array();
	$redirect_url = ''; $finished = new RuntimeException( 'Redirect captured.' );
	$redirect = function ( $url ) use ( &$redirect_url, $finished ) { $redirect_url = $url; throw $finished; };
	add_filter( 'wp_redirect', $redirect, 0 );
	try {
		$_POST = array( 'universe_id' => (string) $world_a, 'universe_revision' => '1', 'universe_complete' => 'complete',
			'universe' => array( 'name' => 'Settings world A edited', 'description' => '' ),
			'pspp_settings_return' => 'universe', 'pspp_frontend_page' => (string) $page, '_wpnonce' => wp_create_nonce( 'pspp_universe_' . $world_a ) );
		$_REQUEST = $_POST;
		try { ps_pen_paper_handle_universe_action( 'save_universe' ); } catch ( RuntimeException $error ) { if ( $error !== $finished ) { throw $error; } }
		$check( 'Settings world A edited' === ps_pen_paper_universe_document( $world_a )['name'] &&
			false !== strpos( $redirect_url, 'pspp_view=settings' ) && false !== strpos( $redirect_url, 'pspp_settings_panel=world' ) &&
			false !== strpos( $redirect_url, '#pspp-settings-universe-' . $world_a ), 'World save did not return to its settings.' );
		$_GET = array( 'pspp_settings_universe' => (string) $world_a, 'pspp_settings_panel' => 'world' );
		$dom = $xpath( $capture( $page ) );
		$check( 1 === $dom->query( '//details[@data-settings-universe="' . $world_a . '" and @open]/details[@open]/summary[text()="Universum bearbeiten"]' )->length,
			'Saved world and its settings did not reopen.' );
		$redirect_url = '';
		$_POST = array( 'campaign_id' => (string) $world_a, 'policy_revision' => '0', 'policy_complete' => 'complete',
			'policy' => array( 'max_characters' => '2', 'creation_access' => 'site', 'custom_portraits' => 'disabled', 'member_invites' => 'approval' ),
			'pspp_settings_return' => 'universe', '_wpnonce' => wp_create_nonce( 'pspp_campaign_' . $world_a ) );
		$_REQUEST = $_POST;
		try { ps_pen_paper_handle_character_policy_action( 'save_character_policy' ); } catch ( RuntimeException $error ) { if ( $error !== $finished ) { throw $error; } }
		$check( 2 === ps_pen_paper_character_policy( $world_a )['max_characters'] &&
			false !== strpos( $redirect_url, 'page=ps-pen-paper-settings' ) && false !== strpos( $redirect_url, 'pspp_settings_panel=characters' ),
			'Backend character settings did not persist and return to the correct panel.' );
		$base_post = array( 'campaign_id' => (string) $world_a, 'pspp_frontend_page' => (string) $page,
			'pspp_settings_return' => 'universe', '_wpnonce' => wp_create_nonce( 'pspp_campaign_' . $world_a ) );
		$redirect_url = '';
		$_POST = $base_post + array( 'style_revision' => '0', 'style_complete' => 'complete', 'style_colors' => ps_pen_paper_style_defaults() ); $_REQUEST = $_POST;
		try { ps_pen_paper_handle_universe_style_action(); } catch ( RuntimeException $error ) { if ( $error !== $finished ) { throw $error; } }
		$check( 1 === ps_pen_paper_get_style( $world_a )['revision'] && false !== strpos( $redirect_url, 'pspp_settings_panel=style' ),
			'World colors did not persist and return to their panel.' );
		$redirect_url = '';
		$_POST = $base_post + array( 'condition_revision' => '0', 'conditions_complete' => 'complete', 'condition_policy' => array( 'definitions' => array() ) ); $_REQUEST = $_POST;
		try { ps_pen_paper_handle_condition_action( 'save_condition_policy', $page, $world_a ); } catch ( RuntimeException $error ) { if ( $error !== $finished ) { throw $error; } }
		$check( 1 === ps_pen_paper_condition_policy( ps_pen_paper_get_universe( $world_a ) )['revision'] &&
			false !== strpos( $redirect_url, 'pspp_settings_panel=conditions' ), 'Character conditions did not persist and return to their panel.' );
		$_GET = array( 'pspp_settings_universe' => (string) $world_a, 'pspp_settings_panel' => 'conditions' );
		$dom = $xpath( $capture( $page ) );
		$check( 1 === $dom->query( '//details[@data-settings-universe="' . $world_a . '" and @open]/details[@open]/details[@open]/summary[contains(text(),"Charakterzustände")]' )->length,
			'Saved condition settings did not reopen.' );
		define( 'CPC_CORE_PLUGINS', 'core-profile,core-activity' );
		require_once dirname( __DIR__, 2 ) . '/ps-community/activity/cpc_profile_tabs.php';
		$redirect_url = '';
		$_POST = $base_post + array( 'economy_complete' => 'complete', 'currency_revision' => '0',
			'currency' => array( 'name' => 'Test credits', 'symbol' => 'TC', 'wallet_mode' => 'campaign' ) ); $_REQUEST = $_POST;
		try { ps_pen_paper_handle_economy_action( 'save_currency' ); } catch ( RuntimeException $error ) { if ( $error !== $finished ) { throw $error; } }
		$check( 'Test credits' === ps_pen_paper_currency_document( $world_a )['name'] && false !== strpos( $redirect_url, 'pspp_settings_panel=economy' ),
			'Currency did not persist and return to its panel.' );
		$redirect_url = '';
		$_POST = $base_post + array( 'trade_complete' => 'complete', 'trade_policy_revision' => '0',
			'trade_policy' => array( 'kinds' => array( 'gift' ), 'approval' => '1' ) ); $_REQUEST = $_POST;
		try { ps_pen_paper_handle_trade_action( 'save_trade_policy' ); } catch ( RuntimeException $error ) { if ( $error !== $finished ) { throw $error; } }
		$check( array( 'gift' ) === ps_pen_paper_trade_policy( ps_pen_paper_get_universe( $world_a ) )['policy']['kinds'] &&
			false !== strpos( $redirect_url, 'pspp_settings_panel=economy' ), 'Trade settings did not persist and return to their panel.' );
		$_POST = array(); $check( '' === ps_pen_paper_settings_return_url( $world_a, $page, 'world' ), 'Other forms unexpectedly redirect to settings.' );
		$_POST = array( 'pspp_settings_return' => 'workspace' );
		$workspace_return = ps_pen_paper_settings_return_url( $world_a, $page, 'characters' );
		$check( false !== strpos( $workspace_return, 'pspp_universe=' . $world_a ) &&
			false !== strpos( $workspace_return, '#pspp-universe-settings' ), 'Workspace settings did not return to the selected universe.' );
		$_POST['pspp_universe_settings_tab'] = 'gallery';
		$check( false !== strpos( ps_pen_paper_settings_return_url( $world_a, $page, 'characters' ), '#pspp-settings-gallery' ),
			'Workspace settings did not return to the selected subtab.' );
		$_POST['pspp_universe_settings_tab'] = 'invalid';
		$check( false !== strpos( ps_pen_paper_settings_return_url( $world_a, $page, 'characters' ), '#pspp-universe-settings' ),
			'Workspace settings accepted an invalid subtab.' );
		$redirect_url = '';
		$_POST = array( 'universe_id' => (string) $world_a, 'universe_revision' => '2', 'universe_complete' => 'complete',
			'universe' => array( 'name' => 'Workspace world edited', 'description' => '' ),
			'pspp_settings_return' => 'workspace', 'pspp_frontend_page' => (string) $page, '_wpnonce' => wp_create_nonce( 'pspp_universe_' . $world_a ) );
		$_REQUEST = $_POST;
		try { ps_pen_paper_handle_universe_action( 'save_universe' ); } catch ( RuntimeException $error ) { if ( $error !== $finished ) { throw $error; } }
		$check( 'Workspace world edited' === ps_pen_paper_universe_document( $world_a )['name'] &&
			false !== strpos( $redirect_url, 'pspp_universe=' . $world_a ) &&
			false !== strpos( $redirect_url, '#pspp-universe-settings' ), 'Workspace edit did not save and return to the selected universe.' );
		$redirect_url = '';
		unset( $_POST['pspp_frontend_page'] );
		$_POST['universe_revision'] = '3'; $_REQUEST = $_POST;
		try { ps_pen_paper_handle_universe_action( 'save_universe' ); } catch ( RuntimeException $error ) { if ( $error !== $finished ) { throw $error; } }
		$check( false !== strpos( $redirect_url, 'page=ps-pen-paper-universe-' . $world_a ) &&
			false !== strpos( $redirect_url, 'pspp_universe_section=settings' ), 'Backend settings did not return to the universe settings page.' );
	} finally { remove_filter( 'wp_redirect', $redirect, 0 ); }
	wp_set_current_user( $users['player'] );
	$html = $capture( $page );
	$check( false === strpos( $html, 'Settings world A' ) && false === strpos( $html, 'Campaign A' ),
		'Unrelated player saw management settings.' );
	WP_CLI::success( 'Settings universe grouping, nested campaign selection, role separation, runtime exclusion and legacy access passed.' );
} finally {
	wp_set_current_user( $original_user );
	$_GET = $original_get; $_POST = $original_post; $_REQUEST = $original_request;
	foreach ( $scopes as $scope ) {
		foreach ( get_posts( array( 'post_type' => array( 'pspp_character', 'pspp_event', 'pspp_asset', 'pspp_wiki_entry', 'pspp_loot_table' ), 'post_status' => array( 'private', 'draft' ), 'post_parent' => $scope, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) { wp_delete_post( $child, true ); }
		wp_delete_post( $scope, true );
	}
	if ( $page ) { wp_delete_post( $page, true ); }
	foreach ( $users as $id ) { is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id ); }
}
