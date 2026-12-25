<?php
// Isolated test: php tests/physics-editor-index-performance.php
define( 'ABSPATH', __DIR__ . '/' );
function is_wp_error( $value ) { return false; }
function ps_pen_paper_physics_source_index( ...$args ) {
	$symbols = array();
	foreach ( array( 'actor', 'target' ) as $role ) {
		foreach ( array( 'hand', 'belt' ) as $slot ) {
			$symbols[] = array( 'kind' => 'source', 'value' => $role . ':slot:' . $slot . ':item:name' );
		}
		$symbols[] = array( 'kind' => 'source', 'value' => $role . ':inventory:tag:fixture' );
		$symbols[] = array( 'kind' => 'source', 'value' => $role . ':inventory:category:fixture' );
	}
	return array( 'items' => array(), 'npcs' => array(), 'symbols' => $symbols );
}
function ps_pen_paper_get_characters( $campaign ) { return $GLOBALS['fixture_characters']; }
function ps_pen_paper_gear_state( $id ) { return array( 'active' => $GLOBALS['fixture_gear'] ); }
function ps_pen_paper_npc_records( $campaign ) { return $GLOBALS['fixture_npcs']; }
function ps_pen_paper_physics_npc_sources( $npc ) { return array(); }
function ps_pen_paper_physics_npc_numeric_sources( $npc ) { return array(); }
function ps_pen_paper_physics_npc_gear( $state ) { return array( 'active' => $state['npc']['inventory'] ); }
function ps_pen_paper_physics_inventory_numeric_sources( $active ) { return array(); }
function ps_pen_paper_physics_inventory_sources( $active ) { return array(); }
function ps_pen_paper_entity_tags( $item, $field = 'tags' ) { return $item[ $field ] ?? array(); }
function ps_pen_paper_physics_slot_item_sources( $role, $slot, $item ) {
	$GLOBALS['slot_source_calls']++;
	return array( $role . ':slot:' . $slot . ':item:name' => $item['name'] );
}
function ps_pen_paper_map_selection( $campaign ) { return array( 'scene_id' => 0 ); }
function ps_pen_paper_can_manage_universe( $universe ) { return true; }
function ps_pen_paper_physics_program_libraries( $index ) { return array(); }
require dirname( __DIR__ ) . '/includes/physics-scopes.php';

$items = array();
for ( $i = 0; $i < 40; $i++ ) {
	$items[ 'item-' . $i ] = array( 'item' => array( 'name' => 'Item ' . $i, 'tags' => array( 'fixture' ), 'categories' => array( 'fixture' ) ) );
}
$GLOBALS['fixture_characters'] = array( (object) array( 'ID' => 1 ) );
$GLOBALS['fixture_npcs'] = array();
$GLOBALS['fixture_gear'] = array( 'items' => $items, 'slots' => array( 'hand' => 'item-0', 'belt' => 'item-1' ) );
$GLOBALS['slot_source_calls'] = 0;
$context = array( 'universe' => (object) array( 'ID' => 2 ), 'campaign' => (object) array( 'ID' => 3 ), 'authoring' => array() );
$index = ps_pen_paper_physics_editor_index( $context );
$values = array_column( $index['symbols'], 'value' );
$expected = array( 'actor:slot:hand:item:name', 'target:slot:hand:item:name', 'actor:slot:belt:item:name', 'target:slot:belt:item:name',
	'actor:inventory:tag:fixture', 'target:inventory:tag:fixture', 'actor:inventory:category:fixture', 'target:inventory:category:fixture' );
sort( $values ); sort( $expected );
if ( $values !== $expected ) { throw new RuntimeException( 'Editor inventory sources differ from the expected set.' ); }
echo 'Slot source builds: ' . $GLOBALS['slot_source_calls'] . "\n";
if ( 4 !== $GLOBALS['slot_source_calls'] ) { throw new RuntimeException( 'Each equipped slot must be built once per participant role.' ); }
$GLOBALS['fixture_characters'] = array();
$GLOBALS['fixture_npcs'] = array( array( 'npc' => array( 'inventory' => $GLOBALS['fixture_gear'] ) ) );
$GLOBALS['slot_source_calls'] = 0;
$npc = ps_pen_paper_physics_editor_index( $context );
$npc_values = array_column( $npc['symbols'], 'value' ); sort( $npc_values );
if ( $npc_values !== $expected || 4 !== $GLOBALS['slot_source_calls'] ) { throw new RuntimeException( 'NPC inventory sources differ from character sources.' ); }
$GLOBALS['fixture_characters'] = array( (object) array( 'ID' => 1 ) );
$GLOBALS['fixture_npcs'] = array();
$GLOBALS['fixture_gear'] = array( 'items' => array(), 'slots' => array() );
$GLOBALS['slot_source_calls'] = 0;
$empty = ps_pen_paper_physics_editor_index( $context );
if ( $GLOBALS['slot_source_calls'] || $empty['symbols'] ) { throw new RuntimeException( 'Empty inventory exposed item sources.' ); }
echo "Physics editor inventory indexing passed.\n";
