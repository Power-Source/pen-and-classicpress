<?php
/**
 * Run with WP-CLI --skip-plugins --skip-themes against a development site.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
require_once ABSPATH . 'wp-admin/includes/template.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
ps_pen_paper_register_campaign_type();
ps_pen_paper_register_universe_type();
ps_pen_paper_register_asset_type();
$original_user = get_current_user_id();
$users = array();
$posts = array();
$temp_image = '';
$check = function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
try {
	foreach ( array( 'gm', 'outsider' ) as $role ) {
		$id = wp_insert_user( array( 'user_login' => 'pspp-style-' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( is_int( $id ), 'Style account fixture failed.' );
		$users[ $role ] = $id;
	}
	wp_set_current_user( $users['gm'] );
	foreach ( array( 'pspp_universe', 'pspp_universe', 'pspp_campaign' ) as $type ) {
		$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'PS Pen & Paper Universe' ), true );
		$check( is_int( $id ) && $id > 0, 'Style scope fixture failed.' );
		$posts[] = $id;
		if ( 'pspp_universe' === $type ) { update_post_meta( $id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Universe style fixture', 'description' => '' ) ); }
		else { add_post_meta( $id, '_pspp_gm', (string) $users['gm'] ); }
	}
	$world_id = $posts[0];
	$other_id = $posts[1];
	$campaign_id = $posts[2];
	$legacy = ps_pen_paper_style_defaults();
	$legacy['accent'] = '#123456';
	$check( ! is_wp_error( ps_pen_paper_save_style( $campaign_id, $legacy, '0' ) ), 'Legacy style fixture failed.' );
	update_post_meta( $campaign_id, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => $world_id, 'universe_revision' => 1, 'name' => 'Universe style fixture', 'economy_mode' => 'local' ) );
	$check( ps_pen_paper_effective_style( $campaign_id )['colors'] === ps_pen_paper_style_defaults(), 'Unconfigured universe did not supply standard colors.' );
	$colors = ps_pen_paper_style_defaults();
	$colors['background'] = '#182635';
	$colors['accent'] = '#e3b45f';
	$check( ! is_wp_error( ps_pen_paper_save_style( $world_id, $colors, '0' ) ), 'GM could not save universe colors.' );
	$css = ':root { --pspp-accent: #d97706; } .pspp-card { border-radius: 12px; }';
	$check( ! is_wp_error( ps_pen_paper_save_style( $world_id, $colors, '1', $css ) ), 'GM could not save custom CSS.' );
	$check( ps_pen_paper_effective_style( $campaign_id )['colors'] === $colors &&
		ps_pen_paper_effective_style( $campaign_id )['custom_css'] === ps_pen_paper_validate_custom_css( $css ) &&
		ps_pen_paper_effective_style( $other_id )['colors'] !== $colors &&
		ps_pen_paper_get_style( $campaign_id )['colors'] === $legacy, 'Inheritance leaked into another world or rewrote legacy colors.' );
	$appearance = ps_pen_paper_style_appearance_defaults();
	$appearance['chrome'] = '#162233';
	$appearance['chrome_text'] = '#ffffff';
	$appearance['feed'] = '#eeeeee';
	$appearance['sheet'] = '#f6e8cd';
	$appearance['sheet_border'] = '#876543';
	$appearance['feed_border'] = '#123456';
	$appearance['session'] = '#204060';
	$appearance['session_text'] = '#ffffff';
	$appearance['field'] = '#263d50';
	$appearance['field_text'] = '#ffffff';
	$appearance['control_border'] = '#456789';
	$appearance['field_border'] = '#6789ab';
	$appearance['font'] = 'serif';
	$appearance['markers'] = 'dots';
	$check( ! is_wp_error( ps_pen_paper_save_style( $world_id, $colors, '2', null, null, $appearance ) ) &&
		$appearance === ps_pen_paper_effective_style( $campaign_id )['appearance'] &&
		ps_pen_paper_style_appearance_defaults() === ps_pen_paper_effective_style( $other_id )['appearance'],
		'Detail design did not persist and inherit independently.' );
	$fields = array(
		array( 'id' => 'small', 'label' => 'Mut', 'type' => 'attribute', 'min' => 0, 'max' => 5 ),
		array( 'id' => 'signed', 'label' => 'Haltung', 'type' => 'attribute', 'min' => -2, 'max' => 5 ),
		array( 'id' => 'large', 'label' => 'Wissen', 'type' => 'attribute', 'min' => 0, 'max' => 11 ),
		array( 'id' => 'number', 'label' => 'Alter', 'type' => 'number', 'min' => 0, 'max' => 5 ),
	);
	ob_start();
	ps_pen_paper_render_character_snapshot( array( 'name' => 'Testfigur', 'values' => array(
		'small' => 3, 'signed' => 1, 'large' => 4, 'number' => 2,
	) ), array( 'fields' => $fields ) );
	$sheet = ob_get_clean();
	$check( 1 === substr_count( $sheet, 'class="pspp-character-markers" aria-hidden="true"' ) &&
		3 === substr_count( $sheet, 'class="is-filled"' ) && 5 === substr_count( $sheet, '<span' ) - 1 &&
		false !== strpos( $sheet, '>3 <span class="pspp-character-markers"' ),
		'Attribute markers lost their numeric value or appeared for unsupported fields.' );
	if ( ! function_exists( 'psource_chat_session_access' ) ) {
		function psource_chat_session_access( $session ) { return true; }
	}
	$original_chat = $GLOBALS['psource_chat'] ?? null;
	$GLOBALS['psource_chat'] = new class {
		public $settings;
		public function process_chat_shortcode( $settings ) { $this->settings = $settings; return ''; }
	};
	ob_start(); ps_pen_paper_render_chat( get_post( $campaign_id ) ); ob_end_clean();
	$chat_settings = $GLOBALS['psource_chat']->settings;
	$GLOBALS['psource_chat'] = $original_chat;
	$check( $chat_settings['row_name_color'] === $colors['accent'] &&
		$chat_settings['row_background_color'] === $colors['surface'] &&
		$chat_settings['row_message_input_background_color'] === $appearance['field'] &&
		$chat_settings['row_message_input_text_color'] === $appearance['field_text'], 'Chat did not inherit the universe design.' );
	$universe_meta = ps_pen_paper_prepare_import_type_meta()['pspp_universe'];
	$import_record = array( 'parent_id' => 0, 'type' => 'pspp_universe' );
	$check( in_array( '_pspp_backdrop', $universe_meta, true ) &&
		ps_pen_paper_prepare_import_validate_known( '_pspp_style', array( 'revision' => 1, 'colors' => $colors, 'custom_css' => $css ), $import_record, array() ) &&
		! ps_pen_paper_prepare_import_validate_known( '_pspp_style', array( 'revision' => 1, 'colors' => $colors, 'custom_css' => '.pspp-card { background: url(https://example.invalid); }' ), $import_record, array() ),
		'Universe style/backdrop imports did not validate custom CSS and metadata.' );
	$check( is_wp_error( ps_pen_paper_save_style( $campaign_id, $legacy, '1' ) ) &&
		is_wp_error( ps_pen_paper_save_style( $world_id, $colors, '3', '.pspp-card { background-image: url(https://example.invalid/x); }' ) ),
		'Campaign overwrote inherited styling or unsafe CSS was accepted.' );
	$scoped = ps_pen_paper_scoped_custom_css( $css, $world_id );
	$check( ! is_wp_error( $scoped ) && false !== strpos( $scoped, '[data-pspp-style-scope="' . $world_id . '"] .pspp-card' ) &&
		false !== strpos( $scoped, '[data-pspp-style-scope="' . $world_id . '"] { --pspp-accent: #d97706; }' ),
		'Custom CSS escaped or failed to scope to the universe.' );
	$temp_image = tempnam( sys_get_temp_dir(), 'pspp-style-' );
	$check( is_string( $temp_image ) && file_put_contents( $temp_image, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l3sAAAAASUVORK5CYII=', true ) ),
		'Backdrop image fixture could not be created.' );
	$world_backdrop = ps_pen_paper_save_backdrop( $world_id, $temp_image, '0' );
	$view = array( 'x' => 25, 'y' => 75, 'fit' => 'contain' );
	$check( ! is_wp_error( $world_backdrop ) &&
		true === ps_pen_paper_save_backdrop_view( $world_id, '1', $view ) &&
		ps_pen_paper_get_backdrop( $world_id )['view'] === $view &&
		ps_pen_paper_effective_backdrop( get_post( $campaign_id ) )['inherited'] &&
		false !== strpos( ps_pen_paper_backdrop_image( get_post( $campaign_id ) ), 'data:image/png;base64,' ),
		'Campaign did not inherit the protected universe backdrop.' );
	$campaign_backdrop = ps_pen_paper_save_backdrop( $campaign_id, $temp_image, '0' );
	$check( ! is_wp_error( $campaign_backdrop ) && ! ps_pen_paper_effective_backdrop( get_post( $campaign_id ) )['inherited'],
		'Campaign backdrop did not override the universe image.' );
	$check( ! is_wp_error( ps_pen_paper_save_backdrop( $campaign_id, null, '1' ) ) &&
		ps_pen_paper_effective_backdrop( get_post( $campaign_id ) )['inherited'],
		'Removing the campaign backdrop did not restore universe inheritance.' );
	ob_start();
	ps_pen_paper_render_style_settings( get_post( $world_id ) );
	ps_pen_paper_render_style_settings( get_post( $other_id ) );
	$html = ob_get_clean();
	preg_match_all( '/\bid="(pspp-style-[^"]+)"/', $html, $id_matches );
	preg_match_all( '/name="pspp_operation" value="save_universe_style"/', $html, $operation_matches );
	preg_match_all( '/name="style_colors\[[^\]]+\]"/', $html, $color_matches );
	preg_match_all( '/name="style_appearance\[[^\]]+\]"/', $html, $appearance_matches );
	preg_match_all( '/\bid="pspp-universe-backdrop-\d+"/', $html, $backdrop_section_ids );
	preg_match_all( '/\bid="pspp-universe-backdrop-\d+-file"/', $html, $backdrop_file_ids );
	foreach ( array( $world_id, $other_id ) as $editor_id ) {
		foreach ( array( 'chrome', 'group', 'stage', 'session', 'feed', 'sheet' ) as $area ) {
			$target = 'pspp-style-' . $editor_id . '-detail-' . $area;
			$check( false !== strpos( $html, 'data-design-edit="' . $area . '" aria-controls="' . $target . '"' ) &&
				false !== strpos( $html, 'id="' . $target . '"' ), 'Preview area does not point to its own editor field.' );
		}
	}
	$check( count( $id_matches[1] ) === count( array_unique( $id_matches[1] ) ), 'Multiple universe editors generated duplicate IDs.' );
	$check( 2 === count( $operation_matches[0] ) && 12 === count( $color_matches[0] ) && 50 === count( $appearance_matches[0] ) &&
		2 === substr_count( $html, 'name="style_appearance[control_border]"' ) &&
		2 === substr_count( $html, 'name="style_appearance[field_border]"' ) &&
		2 === substr_count( $html, 'name="style_appearance[markers]"' ) &&
		false !== strpos( $html, '<h3>Universe style fixture</h3>' ) &&
		false !== strpos( $html, '--pspp-design-chrome:#162233' ) &&
		2 === count( $backdrop_section_ids[0] ) && 2 === count( array_unique( $backdrop_section_ids[0] ) ) &&
		2 === count( $backdrop_file_ids[0] ) && 2 === count( array_unique( $backdrop_file_ids[0] ) ),
		'Universe forms or backdrop settings did not render unique IDs.' );
	wp_set_current_user( $users['outsider'] );
	$check( is_wp_error( ps_pen_paper_save_style( $world_id, $legacy, '1' ) ) &&
		ps_pen_paper_get_style( $world_id )['colors'] === $colors, 'Outsider changed universe colors.' );
} finally {
	wp_set_current_user( $original_user );
	$errors = array();
	foreach ( $posts as $id ) { if ( ! wp_delete_post( $id, true ) ) { $errors[] = 'Style fixture cleanup failed.'; } }
	foreach ( $users as $id ) { if ( ! ( is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id ) ) ) { $errors[] = 'Style user cleanup failed.'; } }
	if ( $temp_image && file_exists( $temp_image ) && ! unlink( $temp_image ) ) { $errors[] = 'Style image fixture cleanup failed.'; }
	if ( $errors ) { WP_CLI::error( implode( ' ', $errors ) ); }
}
WP_CLI::success( 'Universe styles inherit; CSS stays scoped and protected backdrops inherit, override, and restore correctly.' );
