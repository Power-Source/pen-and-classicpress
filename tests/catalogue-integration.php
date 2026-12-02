<?php
/** Run serially with WP-CLI against a development site. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
foreach ( array( 'campaign', 'universe', 'character', 'item', 'npc', 'asset', 'event' ) as $type ) { call_user_func( 'ps_pen_paper_register_' . $type . '_type' ); }
define( 'CPC_CORE_PLUGINS', 'core-profile,core-activity' );
require_once dirname( __DIR__, 2 ) . '/ps-community/activity/cpc_profile_tabs.php';
$original_user = get_current_user_id(); $users = array(); $scopes = array();
$check = function ( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'owner', 'gm', 'outsider' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-catalogue-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( is_int( $id ), 'User fixture failed.' ); $users[ $role ] = $id;
	}
	get_userdata( $users['owner'] )->add_cap( 'ps_pen_paper_create_campaigns' );
	wp_set_current_user( $users['owner'] );
	$world = ps_pen_paper_save_universe( 0, array( 'name' => 'Catalogue world', 'description' => '' ), '0' );
	$check( is_int( $world ), 'Universe fixture failed.' ); $scopes[] = $world;
	$universe = ps_pen_paper_get_universe( $world );
	$campaign_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['owner'], 'post_title' => 'Catalogue campaign' ), true );
	$check( is_int( $campaign_id ), 'Campaign fixture failed.' ); $scopes[] = $campaign_id;
	$check( ! is_wp_error( ps_pen_paper_save_universe_link( $campaign_id, $world, '0', '1', 'confirmed', 'local' ) ), 'Campaign link failed.' );
	wp_update_post( array( 'ID' => $campaign_id, 'post_author' => $users['gm'] ) );
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$check( true === ps_pen_paper_save_equipment_schema( $universe, array( 'slots' => "left | Links | hand\nright | Rechts | hand", 'rarities' => 'normal | Normal | #abcdef' ), '0' ), 'Universe schema failed.' );
	$policy = array( 'max_characters' => '1', 'creation_access' => 'site', 'custom_portraits' => 'disabled', 'member_invites' => 'approval',
		'gallery' => array( 'tags' => 'avatar, armor', 'avatar_tag' => 'avatar' ), 'item_creation' => 'approval' );
	$check( true === ps_pen_paper_save_character_policy( $world, $policy, '0' ), 'Catalogue policy failed.' );
	$input = array( 'name' => 'Glove', 'description' => 'A fixture', 'kind' => 'hand', 'rarity' => 'normal', 'binding' => 'bound',
		'properties' => '', 'tags' => 'armor', 'allowed_slots_complete' => 'complete', 'allowed_slots' => array( 'left' ) );
	wp_set_current_user( $users['gm'] );
	$check( is_wp_error( ps_pen_paper_save_item( $campaign, 0, $input, '0' ) ), 'Campaign created a separate local item.' );
	$proposal = ps_pen_paper_submit_catalogue_item( $campaign, $input );
	$check( is_int( $proposal ) && (int) get_post_field( 'post_parent', $proposal ) === $world &&
		'proposed' === get_post_meta( $proposal, '_pspp_item', true )['status'] && ! isset( ps_pen_paper_item_catalogue( $campaign )[ $proposal ] ),
		'Proposal was not private and pending in the universe.' );
	$item_tag = ps_pen_paper_get_item( $universe, $proposal )['item']['entry_tag'] ?? null;
	$check( is_string( $item_tag ) && wp_is_uuid( $item_tag ), 'New item has no valid entry tag.' );
	$check( is_wp_error( ps_pen_paper_approve_catalogue_item( $universe, $proposal, '1' ) ), 'Campaign GM approved their own proposal.' );
	wp_set_current_user( $users['owner'] );
	$check( is_wp_error( ps_pen_paper_approve_catalogue_item( $universe, $proposal, '0' ) ) &&
		true === ps_pen_paper_approve_catalogue_item( $universe, $proposal, '1' ), 'Approval did not check the revision.' );
	$legacy = wp_insert_post( array( 'post_type' => 'pspp_item', 'post_status' => 'private', 'post_parent' => $campaign_id ), true );
	$check( is_int( $legacy ), 'Existing campaign item fixture failed.' );
	add_post_meta( $legacy, '_pspp_item', get_post_meta( $proposal, '_pspp_item', true ) );
	wp_set_current_user( $users['gm'] );
	$catalogue = ps_pen_paper_item_catalogue( $campaign );
	$check( isset( $catalogue[ $proposal ] ) && $catalogue[ $proposal ]['revision'] === 2, 'Approved item missing from campaign catalogue.' );
	$check( isset( $catalogue[ $legacy ] ) && $catalogue[ $legacy ]['scope_id'] === $campaign_id, 'Existing campaign item became inaccessible.' );
	$item = $catalogue[ $proposal ]['item']; $schema = ps_pen_paper_equipment_schema( $universe );
	$check( ps_pen_paper_item_fits_slot( $item, 'left', $schema['slots']['left'] ) && ! ps_pen_paper_item_fits_slot( $item, 'right', $schema['slots']['right'] ), 'Explicit slot restriction failed.' );
	$bad = $input; $bad['name'] = 'Unknown tags'; $bad['tags'] = 'unknown';
	$check( is_wp_error( ps_pen_paper_submit_catalogue_item( $campaign, $bad ) ), 'Unconfigured tag accepted.' );
	wp_set_current_user( $users['owner'] ); $policy['item_creation'] = 'direct';
	$check( true === ps_pen_paper_save_character_policy( $world, $policy, '1' ), 'Direct creation policy failed.' );
	wp_set_current_user( $users['gm'] );
	$duplicate = ps_pen_paper_submit_catalogue_item( $campaign, $input );
	$check( is_wp_error( $duplicate ) && 'catalogue_name_duplicate' === $duplicate->get_error_code() &&
		'equipment[name]' === $duplicate->get_error_data()['field'], 'Duplicate item name was not identified.' );
	$direct_input = $input; $direct_input['name'] = 'Direct glove';
	$direct = ps_pen_paper_submit_catalogue_item( $campaign, $direct_input );
	$check( is_int( $direct ) && isset( ps_pen_paper_item_catalogue( $campaign )[ $direct ] ), 'Delegated direct creation failed.' );
	wp_set_current_user( $users['owner'] );
	$rules = ps_pen_paper_save_rules( $world, array( 'name' => 'Catalogue rules', 'description' => '', 'dice' => array( '6' ), 'fields' => array(
		array( 'id' => '', 'label' => 'Mut', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '10', 'start' => '5' ),
	) ), '0' );
	$check( ! is_wp_error( $rules ), 'Item bonus rules failed.' );
	$field = $rules['fields'][0]['id'];
	$bonus_input = $input; $bonus_input['name'] = 'Courage glove'; $bonus_input['bonuses'] = array( $field => '2' );
	$bonus_item = ps_pen_paper_save_item( $universe, 0, $bonus_input, '0' );
	$npc_input = array( 'kind' => 'enemy', 'name' => 'Courage glove', 'description' => '', 'secret' => '', 'scene_id' => '0', 'properties' => '', 'values' => '' );
	$collision = ps_pen_paper_save_npc( $universe, 0, $npc_input, '0' );
	$check( is_wp_error( $collision ) && 'catalogue_name_duplicate' === $collision->get_error_code() &&
		'npc[name]' === $collision->get_error_data()['field'], 'Cross-catalogue NPC name collision was not identified.' );
	$npc_input['name'] = 'Keeper';
	$npc = ps_pen_paper_save_npc( $universe, 0, $npc_input, '0' );
	$npc_tag = ps_pen_paper_get_npc( $universe, $npc )['npc']['entry_tag'] ?? null;
	$check( is_string( $npc_tag ) && wp_is_uuid( $npc_tag ) && $npc_tag !== $item_tag, 'New NPC has no distinct entry tag.' );
	$collision_input = $input; $collision_input['name'] = 'keeper';
	$collision = ps_pen_paper_save_item( $universe, 0, $collision_input, '0' );
	$check( is_int( $npc ) && is_wp_error( $collision ) && 'catalogue_name_duplicate' === $collision->get_error_code(), 'Item name ignored NPC or case collision.' );
	$legacy_npc = wp_insert_post( array( 'post_type' => 'pspp_npc', 'post_status' => 'private', 'post_parent' => $world ), true );
	$legacy_state = get_post_meta( $npc, '_pspp_npc', true ); unset( $legacy_state['npc']['entry_tag'] );
	$check( is_int( $legacy_npc ) && add_post_meta( $legacy_npc, '_pspp_npc', $legacy_state ), 'Legacy duplicate fixture failed.' );
	$check( '' !== ps_pen_paper_catalogue_existing_name_warning( $universe, 'Keeper' ), 'Existing duplicate was not shown as a conflict.' );
	ob_start(); ps_pen_paper_render_npc_editor( $universe, 0, $npc, ps_pen_paper_get_npc( $universe, $npc ) ); $conflict_editor = ob_get_clean();
	$check( false !== strpos( $conflict_editor, 'Dieser bestehende Name hat keine eindeutige Kennung' ) &&
		false !== strpos( $conflict_editor, 'data-physics-ajax-action="pspp_save_catalogue"' ), 'Legacy conflict or AJAX editor was not rendered.' );
	$npc_input['description'] = 'Existing entry remains editable';
	$check( $npc === ps_pen_paper_save_npc( $universe, $npc, $npc_input, '1' ), 'Unchanged legacy duplicate could not be edited.' );
	$npc_input['name'] = 'Courage glove';
	$rename_collision = ps_pen_paper_save_npc( $universe, $npc, $npc_input, '2' );
	$check( is_wp_error( $rename_collision ) && 'catalogue_name_duplicate' === $rename_collision->get_error_code(), 'Renaming to an existing item was accepted.' );
	$npc_input['name'] = 'Renamed keeper';
	$check( $npc === ps_pen_paper_save_npc( $universe, $npc, $npc_input, '2' ) &&
		$npc_tag === ps_pen_paper_get_npc( $universe, $npc )['npc']['entry_tag'] &&
		'Keeper' === ps_pen_paper_get_npc( $universe, $legacy_npc )['npc']['name'], 'Resolving a legacy duplicate changed or removed the other entry.' );
	$legacy_input = $npc_input; $legacy_input['name'] = 'Keeper';
	$check( $legacy_npc === ps_pen_paper_save_npc( $universe, $legacy_npc, $legacy_input, '1' ) &&
		wp_is_uuid( ps_pen_paper_get_npc( $universe, $legacy_npc )['npc']['entry_tag'] ) &&
		$npc_tag !== ps_pen_paper_get_npc( $universe, $legacy_npc )['npc']['entry_tag'], 'Saving a legacy NPC did not assign a distinct identity.' );
	$character_id = ps_pen_paper_save_character( $world, 0, $users['owner'], array( 'name' => 'Test hero', 'values' => array( $field => '5' ) ), '0', '1' );
	$check( is_int( $bonus_item ) && is_int( $character_id ), 'Bonus item or character creation failed.' );
	$check( true === ps_pen_paper_save_gear( $universe, $character_id, 'grant_item', array( 'item_id' => (string) $bonus_item, 'item_revision' => '1' ), '0' ), 'Bonus item grant failed.' );
	$gear = ps_pen_paper_gear_state( $character_id ); $instance = array_key_first( $gear['active']['items'] );
	$check( 5 === ps_pen_paper_character_state( $universe, get_post( $character_id ) )['active']['values'][ $field ] &&
		true === ps_pen_paper_save_gear( $universe, $character_id, 'equip_items', array( 'slots' => array( 'left' => $instance ) ), '1' ) &&
		7 === ps_pen_paper_character_state( $universe, get_post( $character_id ) )['active']['values'][ $field ], 'Equipped item did not apply its bonus.' );
	$check( true === ps_pen_paper_save_gear( $universe, $character_id, 'equip_items', array(), '2' ) &&
		5 === ps_pen_paper_character_state( $universe, get_post( $character_id ) )['active']['values'][ $field ], 'Unequipping did not remove the derived bonus.' );
	$policy['gallery']['tags'] = 'avatar';
	$check( true === ps_pen_paper_save_character_policy( $world, $policy, '2' ), 'Removing configured tag failed.' );
	$check( $proposal === ps_pen_paper_save_item( $universe, $proposal, $input, '2' ) &&
		get_post_meta( $proposal, '_pspp_item', true )['item']['tags'] === array( 'armor' ) &&
		$item_tag === get_post_meta( $proposal, '_pspp_item', true )['item']['entry_tag'], 'Existing removed tag or entry identity was lost during editing.' );
	$removed_tag = $input; $removed_tag['name'] = 'Removed tag fixture';
	$check( is_wp_error( ps_pen_paper_save_item( $universe, 0, $removed_tag, '0' ) ), 'Removed tag was accepted on a new item.' );
	wp_set_current_user( $users['outsider'] );
	$check( is_wp_error( ps_pen_paper_submit_catalogue_item( $campaign, $input ) ), 'Outsider created a universe item.' );
	WP_CLI::success( 'Universe item proposals, approval, delegated creation, tags and slot restrictions passed.' );
} finally {
	wp_set_current_user( $original_user );
	foreach ( $scopes as $scope ) {
		foreach ( get_posts( array( 'post_type' => array( 'pspp_character', 'pspp_item', 'pspp_npc', 'pspp_asset', 'pspp_event' ), 'post_status' => array( 'private', 'draft' ), 'post_parent' => $scope, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) { wp_delete_post( $child, true ); }
		wp_delete_post( $scope, true );
	}
	foreach ( $users as $user ) { is_multisite() ? wpmu_delete_user( $user ) : wp_delete_user( $user ); }
}
