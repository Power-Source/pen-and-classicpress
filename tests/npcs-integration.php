<?php
/**
 * Run with WP-CLI against a disposable development site.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
foreach ( array( 'campaign', 'universe', 'npc', 'scene', 'folio', 'asset', 'event' ) as $type ) { call_user_func( 'ps_pen_paper_register_' . $type . '_type' ); }
$original_user = get_current_user_id();
$users = array();
$parents = array();
$path = '';
$check = function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$count = function ( $scope ) {
	return count( get_posts( array( 'post_type' => array( 'pspp_npc', 'pspp_asset', 'pspp_event' ), 'post_status' => array( 'private', 'draft' ), 'post_parent' => $scope->ID, 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
};
$failure = function ( $data, $postarr ) { if ( isset( $postarr['ID'] ) && 'pspp_event' === $data['post_type'] && 'private' === $data['post_status'] ) { $data['post_status'] = 'draft'; } return $data; };
try {
	foreach ( array( 'world', 'gm', 'other', 'player' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-npc-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( ! is_wp_error( $id ), 'Fixture account failed.' );
		$users[ $role ] = $id;
	}
	foreach ( array( 'pspp_universe' => 'world', 'pspp_campaign' => 'gm' ) as $type => $role ) {
		$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'private', 'post_author' => $users[ $role ], 'post_title' => 'NPC fixture' ), true );
		$check( is_int( $id ) && $id > 0, 'Scope fixture failed.' );
		$parents[] = $id;
	}
	$universe = ps_pen_paper_get_universe( $parents[0] );
	$campaign = ps_pen_paper_get_campaign( $parents[1] );
	update_post_meta( $universe->ID, '_pspp_universe', array( 'revision' => 1, 'name' => 'NPC fixture', 'description' => '' ) );
	$id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['other'], 'post_title' => 'Other NPC fixture' ), true );
	$check( is_int( $id ) && $id > 0, 'Other scope fixture failed.' );
	$parents[] = $id;
	$other = ps_pen_paper_get_campaign( $id );
	add_post_meta( $campaign->ID, '_pspp_player', (string) $users['player'] );
	$path = wp_tempnam( 'pspp-npc.png' );
	$check( false !== file_put_contents( $path, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=' ) ), 'Image fixture failed.' );
	$input = array( 'kind' => 'enemy', 'name' => 'PRIVATE_DOCK_GUARD', 'description' => 'VISIBLE_ONLY_TO_GMS', 'secret' => 'HIDDEN_IDENTITY', 'scene_id' => '0', 'properties' => "Fraktion | Hafenwache\n0 | Ziffernname", 'values' => "Mut | 3\nVorrat | 8", 'level' => '3', 'level_growth' => 'Mut | 2', 'level_steps' => '2 | Mut | 10' );
	wp_set_current_user( $users['gm'] );
	$scene = ps_pen_paper_save_scene( $campaign, 0, array( 'title' => 'Dock scene', 'text' => 'Public dock', 'secret' => '', 'grid' => '0' ), '0' );
	$check( is_int( $scene ), 'Scene fixture failed.' );
	$input['scene_id'] = (string) $scene;
	$npc = ps_pen_paper_save_npc( $campaign, 0, $input, '0', $path );
	$check( is_int( $npc ), 'NPC creation failed: ' . ( is_wp_error( $npc ) ? $npc->get_error_message() : '' ) );
	ob_start(); ps_pen_paper_render_folio( $campaign, 0 ); $folio_html = ob_get_clean();
	ob_start(); ps_pen_paper_render_folio( $campaign, 0, false ); $separate_folio_html = ob_get_clean();
	$check( 1 === substr_count( $folio_html, 'id="pspp-npcs"' ) &&
		0 === substr_count( $separate_folio_html, 'id="pspp-npcs"' ) &&
		false !== strpos( ps_pen_paper_npc_url( $campaign, 0, $npc ), '#pspp-npcs' ),
		'NPC management is missing from the regular folio, duplicated in a separate folio, or linked to the wrong section.' );
	ob_start(); ps_pen_paper_render_campaign_preparation( $campaign, 0 ); $preparation_html = ob_get_clean();
	$check( 1 === substr_count( $preparation_html, 'id="pspp-npcs"' ) &&
		false !== strpos( $preparation_html, 'href="#pspp-npcs"' ),
		'Campaign preparation must render and link to NPC management exactly once.' );
	$initial = ps_pen_paper_get_npc( $campaign, $npc );
	$check( 3 === $initial['npc']['values'][0]['value'] && '0' === $initial['npc']['properties'][1]['label'] && 3 === $initial['npc']['level'], 'Free structured values or level lost.' );
	$check( 12 === ps_pen_paper_npc_effective_values( $initial['npc'] )[0]['value'], 'NPC level growth and fixed step were not combined.' );
	$reaction = array( 'npc' => $npc . ':1:0', 'expression' => '', 'threshold' => '5', 'when' => 'decision',
		'success_text' => 'Success', 'failure_text' => 'Failure', 'confirmation' => 'confirmed' );
	$prepared = ps_pen_paper_prepare_adventure_reaction( $campaign, $reaction, array(), ps_pen_paper_get_rules( $campaign->ID ) );
	$check( ! is_wp_error( $prepared ) && 12 === $prepared['npc']['value']['value'] &&
		$initial['npc']['entry_tag'] === $prepared['npc']['entry_tag'], 'Storybuilder did not freeze the calculated NPC value and entry identity.' );
	$check( is_wp_error( ps_pen_paper_save_npc( $campaign, $npc, $input, '0' ) ) && is_wp_error( ps_pen_paper_get_npc( $other, $npc ) ), 'Stale or foreign record accepted.' );
	$check( is_wp_error( ps_pen_paper_transfer_npc( $campaign, $npc, '1', 'confirmed', true ) ), 'Standalone campaign offered NPC.' );
	foreach ( array( 'properties' => "Name | a\nName | b", 'values' => 'Mut | 1.5', 'name' => '', 'kind' => 'fixed_monster_class' ) as $key => $value ) {
		$bad = $input; $bad[ $key ] = $value;
		$check( is_wp_error( ps_pen_paper_save_npc( $campaign, $npc, $bad, '1' ) ), 'Malformed field accepted: ' . $key );
	}
	foreach ( array( '-1', '1.5', '1000001', 'not-a-level' ) as $bad_level ) {
		$bad = $input; $bad['level'] = $bad_level;
		$check( is_wp_error( ps_pen_paper_save_npc( $campaign, $npc, $bad, '1' ) ), 'Invalid NPC level accepted.' );
	}
	foreach ( array(
		array( 'level_growth' => 'Unknown | 1' ),
		array( 'level_growth' => "Mut | 1\nMut | 2" ),
		array( 'level_steps' => "2 | Mut | 4\n2 | Mut | 5" ),
		array( 'level_growth' => 'Mut | 1000000' ),
		array( 'level' => '' ),
	) as $invalid ) {
		$check( is_wp_error( ps_pen_paper_save_npc( $campaign, $npc, array_replace( $input, $invalid ), '1' ) ), 'Invalid level development accepted.' );
	}
	foreach ( array( $campaign, $other ) as $scope ) {
		update_post_meta( $scope->ID, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $universe->ID, 'name' => 'NPC fixture' ) );
	}
	$check( is_wp_error( ps_pen_paper_transfer_npc( $campaign, $npc, '1', '', true ) ), 'Unconfirmed sharing accepted.' );
	$template = ps_pen_paper_transfer_npc( $campaign, $npc, '1', 'confirmed', true );
	$check( is_int( $template ), 'Proposal failed: ' . ( is_wp_error( $template ) ? $template->get_error_message() : 'unexpected result' ) );
	$check( is_wp_error( ps_pen_paper_get_npc( $universe, $template, $campaign ) ) && array() === ps_pen_paper_npc_records( $universe, $campaign ), 'Pending proposal leaked to campaign catalogue.' );
	$check( 'npc_already_offered' === ps_pen_paper_transfer_npc( $campaign, $npc, '1', 'confirmed', true )->get_error_code(), 'Repeated offer duplicated the template.' );
	$check( is_wp_error( ps_pen_paper_review_npc( $universe, $template, '1', 'confirmed' ) ), 'Campaign GM approved universe proposal.' );
	wp_set_current_user( $users['world'] );
	$proposal = ps_pen_paper_get_npc( $universe, $template );
	$check( 'proposed' === $proposal['status'] && 0 === $proposal['npc']['scene_id'] && 3 === $proposal['npc']['level'] &&
		$initial['npc']['entry_tag'] === $proposal['npc']['entry_tag'] &&
		$proposal['npc']['asset_id'] !== $initial['npc']['asset_id'], 'Proposal did not freeze an independent snapshot/image, identity and level.' );
	$second = $input; unset( $second['level_growth'], $second['level_steps'] ); $second['scene_id'] = '0'; $second['name'] = 'SECOND_BESTIARY_ENTRY'; $second['tags'] = 'avatar';
	$second_id = ps_pen_paper_save_npc( $universe, 0, $second, '0' );
	$check( is_int( $second_id ), 'Second universe NPC fixture failed.' );
	$found_npc = ps_pen_paper_universe_search( $universe, 0, 'SECOND_BESTIARY_ENTRY', 'bestiary' );
	$check( ! is_wp_error( $found_npc ) && 1 === count( $found_npc['results'] ) &&
		false !== strpos( $found_npc['results'][0]['url'], 'pspp_npc=' . $second_id ),
		'Universe search missed the bestiary entry or its direct link.' );
	$policy = array( 'max_characters' => '1', 'creation_access' => 'site', 'custom_portraits' => 'disabled', 'member_invites' => 'approval',
		'gallery' => array( 'tags' => 'portrait', 'avatar_tag' => 'portrait' ),
		'catalogue_categories' => array( 'npc' => 'NPC, Monster', 'item' => 'Waffen, Anwendbar' ) );
	$second['categories_complete'] = 'complete'; $second['categories'] = array( 'NPC' );
	$removed_tag_npc = $second; $removed_tag_npc['name'] = 'Removed tag NPC';
	$check( true === ps_pen_paper_save_character_policy( $universe->ID, $policy, '0' ) &&
		$second_id === ps_pen_paper_save_npc( $universe, $second_id, $second, '1' ) &&
		ps_pen_paper_get_npc( $universe, $second_id )['npc']['tags'] === array( 'avatar' ) &&
		ps_pen_paper_get_npc( $universe, $second_id )['npc']['categories'] === array( 'NPC' ) &&
		is_wp_error( ps_pen_paper_save_npc( $universe, 0, $removed_tag_npc, '0' ) ), 'Removed NPC tag was lost or accepted on a new figure.' );
	$bad_category = $second; $bad_category['categories'] = array( 'Unbekannt' );
	$check( is_wp_error( ps_pen_paper_save_npc( $universe, $second_id, $bad_category, '2' ) ), 'Unconfigured NPC category accepted.' );
	$changed_policy = ps_pen_paper_character_policy( $universe->ID );
	$changed_policy['catalogue_categories']['npc'] = array( 'Monster' );
	$check( array( 'NPC' ) === ps_pen_paper_prepare_catalogue_categories( $second, $changed_policy, 'npc', array( 'NPC' ) ) &&
		array() === ps_pen_paper_prepare_catalogue_categories( array( 'categories_complete' => 'complete' ), $changed_policy, 'npc', array( 'NPC' ) ) &&
		is_wp_error( ps_pen_paper_prepare_catalogue_categories( $second, $changed_policy, 'npc', array() ) ),
		'Removed categories were not preserved for existing entries or rejected for new ones.' );
	$without_level = $second; unset( $without_level['level'], $without_level['categories'], $without_level['categories_complete'] );
	$check( $second_id === ps_pen_paper_save_npc( $universe, $second_id, $without_level, '2' ) &&
		3 === ps_pen_paper_get_npc( $universe, $second_id )['npc']['level'] &&
		array( 'NPC' ) === ps_pen_paper_get_npc( $universe, $second_id )['npc']['categories'], 'Saving without a level or category field removed existing data.' );
	$without_level['level'] = '';
	$check( $second_id === ps_pen_paper_save_npc( $universe, $second_id, $without_level, '3' ) &&
		! isset( ps_pen_paper_get_npc( $universe, $second_id )['npc']['level'] ), 'Explicitly clearing the NPC level failed.' );
	ob_start(); ps_pen_paper_render_npcs( $universe, 0 ); $gallery_html = ob_get_clean();
	$check( 2 === substr_count( $gallery_html, 'data-catalogue-entry ' ) &&
		false !== strpos( $gallery_html, 'data-catalogue-tag' ) &&
		false !== strpos( $gallery_html, 'data-catalogue-category' ) &&
		false !== strpos( $gallery_html, 'data-catalogue-categories' ) &&
		false !== strpos( $gallery_html, '<option value="avatar">avatar</option>' ) &&
		false !== strpos( $gallery_html, 'SECOND_BESTIARY_ENTRY' ) &&
		false !== strpos( $gallery_html, 'name="npc[tags]"' ) &&
		false !== strpos( $gallery_html, 'name="npc[character_values_complete]"' ), 'Bestiary gallery or editing form missing.' );
	$rules = ps_pen_paper_save_rules( $universe->ID, array( 'name' => 'Bestiary rules', 'description' => '', 'dice' => array(), 'fields' => array(
		array( 'id' => '', 'label' => 'Mut', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '10', 'start' => '2' ),
	) ), '0' );
	$check( ! is_wp_error( $rules ), 'Bestiary rule fixture failed.' );
	$field = $rules['fields'][0]['id'];
	$playable = $input; $playable['scene_id'] = '0'; $playable['kind'] = 'playable'; $playable['name'] = 'Playable fixture';
	$playable['character_values_complete'] = 'complete'; $playable['character_values'] = array( $field => '7' );
	$playable_id = ps_pen_paper_save_npc( $universe, 0, $playable, '0' );
	$check( is_int( $playable_id ), 'Playable template fixture failed.' );
	$projection = ps_pen_paper_playable_templates( $universe );
	$snapshot = array( 'name' => 'Independent character', 'values' => array( $field => 2 ) );
	$choice = array( 'bestiary_template' => $playable_id . ':1' );
	$applied = ps_pen_paper_apply_playable_template( $universe, $choice, $snapshot, $rules );
	$check( isset( $projection[ $playable_id ] ) && false === strpos( wp_json_encode( $projection ), 'HIDDEN_IDENTITY' ) &&
		! is_wp_error( $applied ) && 7 === $applied['values'][ $field ] && 2 === $snapshot['values'][ $field ], 'Playable projection leaked secrets or failed to copy values independently.' );
	$choice['bestiary_template'] = $playable_id . ':2';
	$check( is_wp_error( ps_pen_paper_apply_playable_template( $universe, $choice, $snapshot, $rules ) ), 'Stale playable template accepted.' );
	$choice['bestiary_template'] = $playable_id . ':1'; $changed_rules = $rules; $changed_rules['fields'][0]['max'] = 5;
	$check( is_wp_error( ps_pen_paper_apply_playable_template( $universe, $choice, $snapshot, $changed_rules ) ), 'Incompatible playable template accepted.' );
	$changed_rules = $rules; $changed_rules['fields'] = array();
	update_post_meta( $universe->ID, '_pspp_rules', $changed_rules );
	$playable['character_values'] = array();
	$check( $playable_id === ps_pen_paper_save_npc( $universe, $playable_id, $playable, '1' ) &&
		7 === ps_pen_paper_get_npc( $universe, $playable_id )['npc']['character_values'][ $field ], 'Rule change silently removed a template value.' );
	$playable['remove_character_values'] = array( $field );
	$check( $playable_id === ps_pen_paper_save_npc( $universe, $playable_id, $playable, '2' ) &&
		array() === ps_pen_paper_get_npc( $universe, $playable_id )['npc']['character_values'], 'Explicit removal of an obsolete template value failed.' );
	update_post_meta( $universe->ID, '_pspp_rules', $rules );
	$check( is_wp_error( ps_pen_paper_review_npc( $universe, $template, '0', 'confirmed' ) ), 'Stale admission accepted.' );
	add_filter( 'wp_insert_post_data', $failure, 10, 2 );
	try {
		$before_count = $count( $universe );
		$check( is_wp_error( ps_pen_paper_review_npc( $universe, $template, '1', 'confirmed' ) ) &&
			$proposal === ps_pen_paper_get_npc( $universe, $template ) && $before_count === $count( $universe ), 'Failed journal publication admitted the proposal.' );
	} finally { remove_filter( 'wp_insert_post_data', $failure, 10 ); }
	$check( true === ps_pen_paper_review_npc( $universe, $template, '1', 'confirmed' ), 'Admission failed.' );
	$check( is_wp_error( ps_pen_paper_get_npc( $campaign, $npc ) ), 'Universe GM gained campaign editing rights.' );
	$template_state = ps_pen_paper_get_npc( $universe, $template );
	wp_set_current_user( $users['other'] );
	$check( isset( ps_pen_paper_npc_records( $universe, $other )[ $template ] ), 'Approved template missing from linked campaign catalogue.' );
	$check( is_wp_error( ps_pen_paper_transfer_npc( $other, $template, '1', 'confirmed' ) ), 'Stale template copied.' );
	$copy = ps_pen_paper_transfer_npc( $other, $template, '2', 'confirmed' );
	$check( is_int( $copy ), 'Template reuse failed.' );
	$copied = ps_pen_paper_get_npc( $other, $copy );
	$check( 0 === $copied['npc']['scene_id'] && 2 === $copied['source']['revision'] && 3 === $copied['npc']['level'] && $copied['npc']['asset_id'] !== $template_state['npc']['asset_id'], 'Copy lost frozen provenance, level or image isolation.' );
	$changed = $input;
	$changed['scene_id'] = '0'; $changed['values'] = 'Mut | 1'; $changed['name'] = 'INJURED_LOCAL_COPY'; $changed['level'] = '0';
	$check( $copy === ps_pen_paper_save_npc( $other, $copy, $changed, '1' ), 'Local state edit failed.' );
	$changed['scene_id'] = (string) $scene;
	$check( is_wp_error( ps_pen_paper_save_npc( $other, $copy, $changed, '2' ) ), 'Foreign scene accepted.' );
	wp_set_current_user( $users['world'] );
	$check( $template_state === ps_pen_paper_get_npc( $universe, $template ), 'Local edit mutated universe template.' );
	$changed['scene_id'] = '0'; $changed['name'] = 'REVISED_UNIVERSE_TEMPLATE'; $changed['values'] = 'Mut | 9';
	$check( $template === ps_pen_paper_save_npc( $universe, $template, $changed, '2' ), 'Template update failed.' );
	wp_set_current_user( $users['other'] );
	$check( 1 === ps_pen_paper_get_npc( $other, $copy )['npc']['values'][0]['value'] && 0 === ps_pen_paper_get_npc( $other, $copy )['npc']['level'], 'Template edit rewrote existing figure.' );
	$duplicate_offer = ps_pen_paper_transfer_npc( $other, $copy, '2', 'confirmed', true );
	$check( is_wp_error( $duplicate_offer ) && 'catalogue_entry_tag_duplicate' === $duplicate_offer->get_error_code(),
		'A copied figure could create a second universe entry with the same identity.' );
	$before_count = $count( $other );
	add_filter( 'wp_insert_post_data', $failure, 10, 2 );
	try {
		$check( is_wp_error( ps_pen_paper_save_npc( $other, 0, $changed, '0', $path ) ) && $before_count === $count( $other ), 'Failed creation left figure, image or event.' );
		$check( is_wp_error( ps_pen_paper_save_npc( $other, $copy, $changed, '2' ) ) && 2 === ps_pen_paper_get_npc( $other, $copy )['revision'], 'Failed edit did not roll back.' );
		$check( is_wp_error( ps_pen_paper_transfer_npc( $other, $template, '3', 'confirmed' ) ) && $before_count === $count( $other ), 'Failed copy left figure/image/event.' );
	} finally { remove_filter( 'wp_insert_post_data', $failure, 10 ); }
	wp_set_current_user( $users['gm'] );
	$check( true === ps_pen_paper_publish_scene( $campaign, $scene, '1', 'confirmed' ) && true === ps_pen_paper_select_scene( $campaign, $scene, '0' ), 'Scene activation failed.' );
	ob_start(); ps_pen_paper_render_adventure_plan( $campaign, 27, ps_pen_paper_adventure_plan( $campaign ) ); $html = ob_get_clean();
	$check( false !== strpos( $html, 'HIDDEN_IDENTITY' ) && false !== strpos( $html, 'Figur öffnen' ), 'GM scene cues omitted linked figure.' );
	$event = ps_pen_paper_get_events( $campaign )['events'];
	$event = array_values( array_filter( $event, function ( $entry ) { return 'npc_saved' === $entry['kind']; } ) )[0];
	ob_start(); ps_pen_paper_render_event_details( $event ); $html = ob_get_clean();
	$check( false !== strpos( $html, 'HIDDEN_IDENTITY' ) && false !== strpos( $html, 'PRIVATE_DOCK_GUARD' ), 'NPC history lost snapshot details.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( ps_pen_paper_get_npc( $campaign, $npc ) ) && is_wp_error( ps_pen_paper_npc_records( $universe, $campaign ) ) && is_wp_error( ps_pen_paper_get_event( $campaign, $event['id'] ) ), 'Player accessed private figures/catalogue/history.' );
	$check( is_wp_error( ps_pen_paper_save_npc( $campaign, 0, $input, '0' ) ) && is_wp_error( ps_pen_paper_transfer_npc( $campaign, $npc, '1', 'confirmed', true ) ), 'Player changed figures.' );
	ob_start(); ps_pen_paper_render_npcs( $campaign, 27 ); ps_pen_paper_render_scene_npcs( $campaign, $scene, 27 ); $html = ob_get_clean();
	$check( '' === $html && false === strpos( wp_json_encode( ps_pen_paper_map_state( $campaign ) ), 'HIDDEN_IDENTITY' ), 'Player UI/map API leaked figures.' );
	$submission = $input; $submission['scene_id'] = '0'; $submission['name'] = 'INLINE_PROPOSAL';
	$epoch = ps_pen_paper_scope_epoch( $universe->ID );
	$check( is_wp_error( ps_pen_paper_submit_universe_npc( $campaign, $submission, $universe->ID, $epoch, '1' ) ), 'Player submitted a bestiary template.' );
	wp_set_current_user( $users['gm'] );
	ob_start(); ps_pen_paper_render_npcs( $campaign, 0 ); $inline_html = ob_get_clean();
	$check( false !== strpos( $inline_html, 'value="submit_universe_npc"' ) &&
		false !== strpos( $inline_html, 'name="npc[character_values_complete]"' ), 'Universe editor missing in campaign.' );
	$check( is_wp_error( ps_pen_paper_submit_universe_npc( $campaign, $submission, $universe->ID, $epoch, '0' ) ) &&
		is_wp_error( ps_pen_paper_submit_universe_npc( $campaign, $submission, $universe->ID + 1, $epoch, '1' ) ), 'Stale or foreign submission accepted.' );
	$inline = ps_pen_paper_submit_universe_npc( $campaign, $submission, $universe->ID, $epoch, '1', $path );
	$check( is_int( $inline ) && is_wp_error( ps_pen_paper_get_npc( $universe, $inline, $campaign ) ), 'Pending inline template was visible to campaign.' );
	wp_set_current_user( $users['world'] );
	$inline_state = ps_pen_paper_get_npc( $universe, $inline );
	$check( 'proposed' === $inline_state['status'] && $inline_state['npc']['asset_id'] > 0 &&
		(int) get_post_field( 'post_parent', $inline_state['npc']['asset_id'] ) === (int) $universe->ID,
		'Inline proposal or protected image was not stored in the universe.' );
	$policy['npc_creation'] = 'direct';
	$check( true === ps_pen_paper_save_character_policy( $universe->ID, $policy, '1' ), 'Independent NPC publication setting failed.' );
	wp_set_current_user( $users['gm'] );
	$submission['name'] = 'INLINE_DIRECT';
	$direct = ps_pen_paper_submit_universe_npc( $campaign, $submission, $universe->ID, $epoch, '2' );
	$check( is_int( $direct ) && 'template' === ps_pen_paper_get_npc( $universe, $direct, $campaign )['status'],
		'Direct bestiary creation did not publish the template.' );
	wp_set_current_user( $users['other'] );
	delete_post_meta( $other->ID, '_pspp_universe_link' );
	$check( is_wp_error( ps_pen_paper_get_npc( $universe, $template, $other ) ) && is_wp_error( ps_pen_paper_transfer_npc( $other, $template, '3', 'confirmed' ) ), 'Unlinked campaign retained library access.' );
	$check( ! is_wp_error( ps_pen_paper_get_npc( $other, $copy ) ), 'Unlinking destroyed independent figure.' );
	wp_set_current_user( 0 );
	$check( is_wp_error( ps_pen_paper_get_npc( $campaign, $npc ) ), 'Guest read NPC.' );
	WP_CLI::success( 'Private structured NPCs, free values, protected images, explicit universe admission, proposal privacy, duplicate offers, frozen independent reuse, scene cues, event rollback and revoked catalogue access passed.' );
} finally {
	wp_set_current_user( $original_user );
	foreach ( $parents as $parent ) {
		foreach ( get_posts( array( 'post_type' => array( 'pspp_npc', 'pspp_scene', 'pspp_asset', 'pspp_event' ), 'post_status' => array( 'private', 'draft' ), 'post_parent' => $parent, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) { wp_delete_post( $id, true ); }
		wp_delete_post( $parent, true );
	}
	if ( $path && is_file( $path ) ) { unlink( $path ); }
	foreach ( $users as $id ) { is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id ); }
}
