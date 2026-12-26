<?php
// Isolated test: php tests/style-font-size.php
define( 'ABSPATH', __DIR__ . '/' );
class WP_Error {
	public $code;
	public function __construct( $code, $message = '' ) { $this->code = $code; }
}
function __( $message, $domain = '' ) { return $message; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function add_action( ...$args ) { $GLOBALS['hooks'][] = $args; }
function plugin_dir_url( $file ) { return '/plugin/'; }
function wp_register_style( ...$args ) { $GLOBALS['registered_style'] = $args; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['styles'][ $id ] ?? ''; }
function add_post_meta( $id, $key, $value, $unique ) {
	if ( isset( $GLOBALS['styles'][ $id ] ) ) { return false; }
	$GLOBALS['styles'][ $id ] = $value;
	return true;
}
function update_post_meta( $id, $key, $value, $previous ) {
	if ( $GLOBALS['styles'][ $id ] !== $previous ) { return false; }
	$GLOBALS['styles'][ $id ] = $value;
	return true;
}
function ps_pen_paper_get_character_scope( $id ) { return (object) array( 'post_type' => 3 === $id ? 'pspp_campaign' : 'pspp_universe' ); }
function ps_pen_paper_can_access_site() { return true; }
function ps_pen_paper_can_manage_character_scope( $scope ) { return true; }
function ps_pen_paper_get_universe_link( $id ) { return array( 'universe_id' => 1 ); }
function ps_pen_paper_get_universe( $id ) { return true; }
require dirname( __DIR__ ) . '/includes/design/styles.php';
require dirname( __DIR__ ) . '/includes/exchange/import-prepare.php';

function check_style( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
ps_pen_paper_register_game_style();
check_style( '0.30.29' === $GLOBALS['registered_style'][3] &&
	9 === $GLOBALS['hooks'][0][2] && 9 === $GLOBALS['hooks'][1][2], 'Shared stylesheet version registered before enqueue paths.' );
$colors = ps_pen_paper_style_defaults();
$GLOBALS['styles'] = array( 1 => array( 'revision' => 1, 'colors' => $colors ) );
check_style( 16 === ps_pen_paper_get_style( 1 )['font_size'], 'Legacy size default.' );
$appearance = ps_pen_paper_style_appearance_defaults();
check_style( $appearance === ps_pen_paper_get_style( 1 )['appearance'], 'Legacy appearance defaults.' );
$appearance['chrome'] = '#102030';
$appearance['chrome_text'] = '#fefefe';
$appearance['stage'] = '#112233';
$appearance['feed'] = '#223344';
$appearance['feed_text'] = '#ffffff';
$appearance['sheet'] = '#eff0e0';
$appearance['sheet_text'] = '#161616';
$appearance['group'] = '#203040';
$appearance['group_text'] = '#ffffff';
$appearance['session'] = '#112244';
$appearance['session_text'] = '#eeeeee';
$appearance['field'] = '#fefefe';
$appearance['field_text'] = '#112233';
$appearance['control'] = '#bcddee';
$appearance['control_text'] = '#101010';
$appearance['feed_border'] = '#123456';
$appearance['sheet_border'] = '#234567';
$appearance['group_border'] = '#345678';
$appearance['session_border'] = '#456789';
$appearance['control_border'] = '#56789a';
$appearance['field_border'] = '#6789ab';
$appearance['radius'] = 'rounded';
$appearance['density'] = 'compact';
$appearance['font'] = 'serif';
$appearance['markers'] = 'dots';
$designed = ps_pen_paper_save_style( 4, $colors, '0', '', '16', $appearance );
check_style( ! is_wp_error( $designed ) && $appearance === ps_pen_paper_get_style( 4 )['appearance'], 'Appearance saved and loaded.' );
check_style( $appearance === ps_pen_paper_save_style( 4, $colors, '1' )['appearance'], 'Omitted appearance preserved.' );
$invalid_appearance = $appearance;
$invalid_appearance['chrome'] = 'url(https://example.invalid)';
check_style( is_wp_error( ps_pen_paper_save_style( 4, $colors, '2', null, null, $invalid_appearance ) ), 'Invalid appearance rejected.' );
check_style( $appearance === ps_pen_paper_get_style( 4 )['appearance'], 'Invalid appearance did not alter saved design.' );
$variables = ps_pen_paper_style_variables( $colors, 16, $appearance );
check_style( false !== strpos( $variables, '--pspp-design-chrome:#102030' ) &&
	false !== strpos( $variables, '--pspp-design-group:#203040' ) &&
	false !== strpos( $variables, '--pspp-design-session:#112244' ) &&
	false !== strpos( $variables, '--pspp-design-feed-border:#123456' ) &&
	false !== strpos( $variables, '--pspp-design-sheet-border:#234567' ) &&
	false !== strpos( $variables, '--pspp-design-group-border:#345678' ) &&
	false !== strpos( $variables, '--pspp-design-session-border:#456789' ) &&
	false !== strpos( $variables, '--pspp-design-control-border:#56789a' ) &&
	false !== strpos( $variables, '--pspp-design-field-border:#6789ab' ) &&
	false !== strpos( $variables, '--pspp-design-field:#fefefe' ) &&
	false !== strpos( $variables, '--pspp-design-radius:16px' ) &&
	false !== strpos( $variables, '--pspp-design-markers:inline-flex' ), 'Appearance variables rendered.' );
$old_markers = $appearance;
unset( $old_markers['markers'] );
$GLOBALS['styles'][10] = array( 'revision' => 1, 'colors' => $colors, 'appearance' => $old_markers );
check_style( ps_pen_paper_valid_style_appearance( $old_markers ) &&
	'default' === ps_pen_paper_get_style( 10 )['appearance']['markers'], 'Older designs retain numeric-only attributes.' );
$GLOBALS['styles'][11] = array( 'revision' => 1, 'colors' => $colors, 'appearance' => $appearance );
$merged_markers = ps_pen_paper_save_style( 11, $colors, '1', null, null, $old_markers );
check_style( ! is_wp_error( $merged_markers ) && 'dots' === $merged_markers['appearance']['markers'],
	'An older editor preserves the selected attribute display.' );
$bad_markers = $appearance;
$bad_markers['markers'] = 'unknown';
check_style( ! ps_pen_paper_valid_style_appearance( $bad_markers ), 'Unknown attribute display rejected.' );
$old_appearance = $appearance;
unset( $old_appearance['group'], $old_appearance['group_text'], $old_appearance['session'], $old_appearance['session_text'],
	$old_appearance['control'], $old_appearance['control_text'], $old_appearance['field'], $old_appearance['field_text'],
	$old_appearance['feed_border'], $old_appearance['sheet_border'], $old_appearance['group_border'], $old_appearance['session_border'] );
$GLOBALS['styles'][5] = array( 'revision' => 1, 'colors' => $colors, 'appearance' => $old_appearance );
check_style( ps_pen_paper_valid_style_appearance( $old_appearance ) &&
	'' === ps_pen_paper_get_style( 5 )['appearance']['group'] && '' === ps_pen_paper_get_style( 5 )['appearance']['session'] &&
	! is_wp_error( ps_pen_paper_save_style( 5, $colors, '1' ) ), 'Older appearance fields load and save with inherited group colors.' );
$intermediate_appearance = $appearance;
unset( $intermediate_appearance['session'], $intermediate_appearance['session_text'],
	$intermediate_appearance['control'], $intermediate_appearance['control_text'], $intermediate_appearance['field'], $intermediate_appearance['field_text'],
	$intermediate_appearance['feed_border'], $intermediate_appearance['sheet_border'], $intermediate_appearance['group_border'], $intermediate_appearance['session_border'] );
check_style( ps_pen_paper_valid_style_appearance( $intermediate_appearance ) &&
	false !== strpos( ps_pen_paper_style_variables( $colors, 16, $intermediate_appearance ), '--pspp-design-group:#203040' ),
	'Previously saved group-only designs remain valid.' );
$previous_appearance = $appearance;
unset( $previous_appearance['feed_border'], $previous_appearance['sheet_border'], $previous_appearance['group_border'], $previous_appearance['session_border'] );
$GLOBALS['styles'][6] = array( 'revision' => 1, 'colors' => $colors, 'appearance' => $previous_appearance );
check_style( ps_pen_paper_valid_style_appearance( $previous_appearance ) &&
	'' === ps_pen_paper_get_style( 6 )['appearance']['feed_border'] &&
	! is_wp_error( ps_pen_paper_save_style( 6, $colors, '1' ) ), 'Designs saved before border colors remain valid.' );
$GLOBALS['styles'][7] = array( 'revision' => 1, 'colors' => $colors, 'appearance' => $appearance );
$previous_appearance['feed'] = '#010203';
$merged = ps_pen_paper_save_style( 7, $colors, '1', null, null, $previous_appearance );
check_style( ! is_wp_error( $merged ) && '#010203' === $merged['appearance']['feed'] &&
	'#123456' === $merged['appearance']['feed_border'] && '#234567' === $merged['appearance']['sheet_border'],
	'An older editor preserves border colors it does not submit.' );
$previous_appearance['feed_border'] = '';
$cleared = ps_pen_paper_save_style( 7, $colors, '2', null, null, $previous_appearance );
check_style( ! is_wp_error( $cleared ) && '' === $cleared['appearance']['feed_border'] &&
	'#234567' === $cleared['appearance']['sheet_border'], 'Explicitly clearing a border restores inheritance.' );
$previous_controls = $appearance;
unset( $previous_controls['control_border'], $previous_controls['field_border'] );
$GLOBALS['styles'][8] = array( 'revision' => 1, 'colors' => $colors, 'appearance' => $previous_controls );
check_style( ps_pen_paper_valid_style_appearance( $previous_controls ) &&
	'' === ps_pen_paper_get_style( 8 )['appearance']['control_border'] &&
	'' === ps_pen_paper_get_style( 8 )['appearance']['field_border'], 'Older designs inherit control and field borders.' );
$GLOBALS['styles'][9] = array( 'revision' => 1, 'colors' => $colors, 'appearance' => $appearance );
$previous_controls['control'] = '#aabbcc';
$merged_controls = ps_pen_paper_save_style( 9, $colors, '1', null, null, $previous_controls );
check_style( ! is_wp_error( $merged_controls ) && '#aabbcc' === $merged_controls['appearance']['control'] &&
	'#56789a' === $merged_controls['appearance']['control_border'] && '#6789ab' === $merged_controls['appearance']['field_border'],
	'An older editor preserves control and field borders.' );
$previous_controls['control_border'] = '';
$cleared_controls = ps_pen_paper_save_style( 9, $colors, '2', null, null, $previous_controls );
check_style( ! is_wp_error( $cleared_controls ) && '' === $cleared_controls['appearance']['control_border'] &&
	'#6789ab' === $cleared_controls['appearance']['field_border'], 'Clearing a control border restores inheritance.' );
$bad_border = $appearance;
$bad_border['sheet_border'] = 'red';
check_style( ! ps_pen_paper_valid_style_appearance( $bad_border ), 'Invalid border color rejected.' );
$unknown_appearance = $appearance;
$unknown_appearance['unrecognized'] = '#ffffff';
check_style( ! ps_pen_paper_valid_style_appearance( $unknown_appearance ), 'Unknown appearance fields are rejected.' );
$saved = ps_pen_paper_save_style( 1, $colors, '1', '.pspp-card { color: red; }', '22' );
check_style( ! is_wp_error( $saved ) && 22 === $saved['font_size'] && 2 === $saved['revision'], 'Save legacy style using raw CAS.' );
check_style( 22 === ps_pen_paper_effective_style( 3 )['font_size'], 'Campaign inheritance.' );
check_style( is_wp_error( ps_pen_paper_save_style( 1, $colors, '1', null, '14' ) ), 'Stale revision rejected.' );
foreach ( array( '13', '23', '16.0', '16px', '', array(), null ) as $bad ) {
	if ( null === $bad ) { continue; }
	check_style( is_wp_error( ps_pen_paper_save_style( 1, $colors, '2', null, $bad ) ), 'Invalid size rejected.' );
}
$saved = ps_pen_paper_save_style( 1, $colors, '2' );
check_style( 22 === $saved['font_size'] && false !== strpos( $saved['custom_css'], 'color: red' ), 'Omitted values preserved.' );
check_style( 16 === ps_pen_paper_get_style( 2 )['font_size'], 'Default for new scope.' );
check_style( ! is_wp_error( ps_pen_paper_save_style( 2, $colors, '0', '', '14' ) ), 'Lower bound accepted.' );
$GLOBALS['styles'][2]['font_size'] = '22';
check_style( is_wp_error( ps_pen_paper_get_style( 2 ) ), 'Invalid stored type rejected.' );
check_style( false !== strpos( ps_pen_paper_style_variables( $colors, 22 ), '--pspp-fullscreen-font-size:22px' ) &&
	false === strpos( ps_pen_paper_style_variables( $colors, '22px' ), '--pspp-fullscreen-font-size' ), 'Only valid sizes rendered.' );
$record = array( 'parent_id' => 0, 'type' => 'pspp_universe' );
check_style( ps_pen_paper_prepare_import_validate_known( '_pspp_style', $designed, $record, array() ), 'Appearance import accepted.' );
$bad_import = $designed; $bad_import['appearance']['font'] = 'invalid';
check_style( ! ps_pen_paper_prepare_import_validate_known( '_pspp_style', $bad_import, $record, array() ), 'Invalid appearance import rejected.' );
$bad_import = $designed; $bad_import['appearance']['feed_border'] = 'red';
check_style( ! ps_pen_paper_prepare_import_validate_known( '_pspp_style', $bad_import, $record, array() ), 'Invalid imported border color rejected.' );
$bad_import = $designed; $bad_import['appearance']['field_border'] = 'red';
check_style( ! ps_pen_paper_prepare_import_validate_known( '_pspp_style', $bad_import, $record, array() ), 'Invalid imported field border rejected.' );
check_style( ps_pen_paper_prepare_import_validate_known( '_pspp_style', $saved, $record, array() ) &&
	ps_pen_paper_prepare_import_validate_known( '_pspp_style', array( 'revision' => 1, 'colors' => $colors ), $record, array() ), 'New and legacy style imports accepted.' );
$invalid = $saved; $invalid['font_size'] = 23;
check_style( ! ps_pen_paper_prepare_import_validate_known( '_pspp_style', $invalid, $record, array() ), 'Invalid imported size rejected.' );
$roundtrip = unserialize( serialize( $saved ) );
check_style( 22 === $roundtrip['font_size'] && ps_pen_paper_prepare_import_validate_known( '_pspp_style', $roundtrip, $record, array() ), 'Raw metadata roundtrip.' );
echo "Style font-size isolated tests passed.\n";
