<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	public $code;
	public function __construct( $code, $message = '', $data = null ) { $this->code = $code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function sanitize_text_field( $text ) { return $text; }
function wp_check_invalid_utf8( $text ) { return $text; }
function wp_is_uuid( $value ) { return is_string( $value ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value ); }
function wp_generate_uuid4() {
	static $next = 1;
	return sprintf( '00000000-0000-4000-8000-%012x', $next++ );
}
function ps_pen_paper_get_universe( $id ) { return (object) array( 'ID' => $id ); }
function ps_pen_paper_can_manage_universe( $universe ) { return true; }
function ps_pen_paper_universe_document( $id ) { return $GLOBALS['document']; }
function ps_pen_paper_scope_epoch( $id ) { return 'epoch'; }
function ps_pen_paper_get_rules( $id ) { return $GLOBALS['rules']; }
function ps_pen_paper_valid_rules_document( $rules ) { return true; }
function ps_pen_paper_character_policy( $id ) { return array(); }
function ps_pen_paper_equipment_schema( $universe ) { return array(); }
function ps_pen_paper_currency_document( $id ) { return array( 'revision' => 0 ); }
function ps_pen_paper_item_catalogue( $universe ) { return $GLOBALS['items']; }
function ps_pen_paper_npc_records( $universe ) { return array(); }
function ps_pen_paper_equipment_display_slots( $equipment ) { return array(); }
function ps_pen_paper_gallery_settings( $policy ) { return array( 'tags' => array() ); }
function ps_pen_paper_catalogue_categories( $policy, $kind ) { return array(); }
function ps_pen_paper_allowed_dice_mechanics( $rules ) { return array( 'sum' ); }
function ps_pen_paper_valid_gallery_tags( $tags ) { return true; }
function ps_pen_paper_valid_physics_symbols( $symbols ) { return true; }
function ps_pen_paper_atomic_event( $id, $callback ) {
	$before = $GLOBALS['document'];
	$result = $callback();
	if ( is_wp_error( $result ) || ! is_int( $result ) || $result < 0 ) {
		$GLOBALS['document'] = $before;
		return is_wp_error( $result ) ? $result : new WP_Error( 'save_failed' );
	}
	if ( ! empty( $GLOBALS['fail_commit'] ) ) {
		$GLOBALS['document'] = $before;
		return new WP_Error( 'commit_failed' );
	}
	return true;
}
function ps_pen_paper_write_document_event( $scope, $id, $key, $before, $after, $event, $publish ) {
	if ( $before !== $GLOBALS['document'] ) { return new WP_Error( 'conflict' ); }
	$GLOBALS['document'] = $after;
	return 1;
}

require dirname( __DIR__ ) . '/includes/universe-physics-triggers.php';
require dirname( __DIR__ ) . '/includes/universe-physics-program.php';

function check_sync( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
function find_source( $index, $value ) {
	foreach ( $index['symbols'] as $symbol ) {
		if ( 'source' === $symbol['kind'] && $value === $symbol['value'] ) { return $symbol; }
	}
	return null;
}

$GLOBALS['document'] = array( 'revision' => 1 );
$GLOBALS['rules'] = array( 'revision' => 1, 'fields' => array(
	array( 'id' => 'strength', 'label' => 'Kraft', 'type' => 'attribute' ),
), 'dice' => array() );
$GLOBALS['items'] = array();

$index = ps_pen_paper_sync_physics_symbol_index( 1, '1', 'epoch' );
check_sync( is_array( $index ) && ! $index['symbol_index_sync_required'] && 2 === $GLOBALS['document']['revision'], 'Initial synchronization did not commit.' );
$source = find_source( $index, 'actor:strength' );
check_sync( $source && $source['active'] && isset( $GLOBALS['document']['physics_symbols'][ $source['id'] ] ), 'Source UUID was not persisted.' );
$GLOBALS['fail_commit'] = true;
$failed = ps_pen_paper_create_physics_symbol( 1, 'tag', 'universe', 'Rollback', 'Rollback', '2', 'epoch' );
check_sync( is_wp_error( $failed ) && 'commit_failed' === $failed->code && 2 === $GLOBALS['document']['revision'],
	'A failed commit returned a successful index or retained its changes.' );
$GLOBALS['fail_commit'] = false;
$index = ps_pen_paper_sync_physics_symbol_index( 1, '2', 'epoch' );
check_sync( is_array( $index ) && 2 === $GLOBALS['document']['revision'], 'Unchanged synchronization was not idempotent.' );

$GLOBALS['rules']['fields'][] = array( 'id' => 'speed', 'label' => 'Tempo', 'type' => 'number' );
check_sync( ps_pen_paper_physics_source_index( 1 )['symbol_index_sync_required'], 'New source was not detected.' );
$index = ps_pen_paper_sync_physics_symbol_index( 1, '2', 'epoch' );
check_sync( is_array( $index ) && ! $index['symbol_index_sync_required'] && find_source( $index, 'actor:speed' ), 'New source was not synchronized.' );
check_sync( $source['id'] === find_source( $index, 'actor:strength' )['id'], 'Existing source UUID changed.' );

$GLOBALS['rules']['fields'] = array( $GLOBALS['rules']['fields'][1] );
$index = ps_pen_paper_physics_source_index( 1 );
check_sync( ! find_source( $index, 'actor:strength' )['active'], 'Removed source was not marked inactive.' );
$GLOBALS['rules']['fields'][] = array( 'id' => 'strength', 'label' => 'Kraft', 'type' => 'attribute' );
$index = ps_pen_paper_physics_source_index( 1 );
check_sync( find_source( $index, 'actor:strength' )['active'] && $source['id'] === find_source( $index, 'actor:strength' )['id'], 'Restored source lost its UUID.' );

$index = ps_pen_paper_create_physics_symbol( 1, 'tag', 'universe', 'Test', 'Test', '3', 'epoch' );
check_sync( is_array( $index ) && 4 === $GLOBALS['document']['revision'], 'Creating a symbol did not commit.' );
$tag = array_values( array_filter( $index['symbols'], static function ( $symbol ) { return 'tag' === $symbol['kind'] && 'Test' === $symbol['value']; } ) )[0];
$index = ps_pen_paper_create_physics_symbol( 1, 'tag', 'universe', 'Test', 'Test', '4', 'epoch' );
check_sync( is_array( $index ) && 4 === $GLOBALS['document']['revision'], 'Creating an existing symbol was not idempotent.' );
$index = ps_pen_paper_rename_physics_symbol( 1, $tag['id'], 'Neu', '4', 'epoch' );
check_sync( is_array( $index ) && 5 === $GLOBALS['document']['revision'] && 'Neu' === $GLOBALS['document']['physics_symbols'][ $tag['id'] ]['label'], 'Renaming a symbol did not commit.' );
$index = ps_pen_paper_rename_physics_symbol( 1, $tag['id'], 'Neu', '5', 'epoch' );
check_sync( is_array( $index ) && 5 === $GLOBALS['document']['revision'], 'Unchanged rename was not idempotent.' );
check_sync( is_wp_error( ps_pen_paper_sync_physics_symbol_index( 1, '4', 'epoch' ) ), 'Stale synchronization was accepted.' );

$GLOBALS['items'] = array( array( 'revision' => 1, 'item' => array(
	'entry_tag' => $source['id'], 'name' => 'Collision', 'kind' => 'item', 'properties' => array(),
) ) );
$collision = ps_pen_paper_physics_source_index( 1 );
check_sync( is_wp_error( $collision ) && 'physics_symbol_collision' === $collision->code, 'Symbol collisions were not reported.' );
$before_collision = $GLOBALS['document'];
$collision = ps_pen_paper_sync_physics_symbol_index( 1, '5', 'epoch' );
check_sync( is_wp_error( $collision ) && 'physics_symbol_collision' === $collision->code && $before_collision === $GLOBALS['document'],
	'Synchronization did not roll back after an index collision.' );

echo "Physics symbol synchronization passed.\n";
