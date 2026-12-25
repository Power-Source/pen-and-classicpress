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
require dirname( __DIR__ ) . '/includes/styles.php';
require dirname( __DIR__ ) . '/includes/import-prepare.php';

function check_style( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
ps_pen_paper_register_game_style();
check_style( '0.30.14' === $GLOBALS['registered_style'][3] &&
	9 === $GLOBALS['hooks'][0][2] && 9 === $GLOBALS['hooks'][1][2], 'Shared stylesheet version registered before enqueue paths.' );
$colors = ps_pen_paper_style_defaults();
$GLOBALS['styles'] = array( 1 => array( 'revision' => 1, 'colors' => $colors ) );
check_style( 16 === ps_pen_paper_get_style( 1 )['font_size'], 'Legacy size default.' );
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
check_style( ps_pen_paper_prepare_import_validate_known( '_pspp_style', $saved, $record, array() ) &&
	ps_pen_paper_prepare_import_validate_known( '_pspp_style', array( 'revision' => 1, 'colors' => $colors ), $record, array() ), 'New and legacy style imports accepted.' );
$invalid = $saved; $invalid['font_size'] = 23;
check_style( ! ps_pen_paper_prepare_import_validate_known( '_pspp_style', $invalid, $record, array() ), 'Invalid imported size rejected.' );
$roundtrip = unserialize( serialize( $saved ) );
check_style( 22 === $roundtrip['font_size'] && ps_pen_paper_prepare_import_validate_known( '_pspp_style', $roundtrip, $record, array() ), 'Raw metadata roundtrip.' );
echo "Style font-size isolated tests passed.\n";
