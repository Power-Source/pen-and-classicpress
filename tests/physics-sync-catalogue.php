<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	public function __construct( $code, $message = '', $data = null ) {}
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function wp_is_uuid( $value ) { return is_string( $value ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value ); }
function ps_pen_paper_valid_gallery_tags( $tags ) { return is_array( $tags ); }
function ps_pen_paper_physics_program_error( $message ) { return new WP_Error( 'physics_program_invalid', $message ); }
function ps_pen_paper_community_available() { return false; }
function ps_pen_paper_can_access_site() { return false; }
function get_posts( $args ) { return $GLOBALS['posts']; }
function get_post_meta( $id, $key, $single = false ) { return array( 'broken' => true ); }
function ps_pen_paper_record_post( $id ) { return $GLOBALS['posts'][0] ?? null; }

require dirname( __DIR__ ) . '/includes/inventory/equipment.php';
require dirname( __DIR__ ) . '/includes/npc/npcs.php';
require dirname( __DIR__ ) . '/includes/physics/universe-physics-execution.php';

function check_catalogue( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}

$universe = (object) array( 'ID' => 1, 'post_type' => 'pspp_universe' );
$campaign = (object) array( 'ID' => 2, 'post_type' => 'pspp_campaign' );
$GLOBALS['posts'] = array();
check_catalogue( is_wp_error( ps_pen_paper_item_catalogue( $universe ) ) &&
	is_wp_error( ps_pen_paper_npc_records( $universe ) ), 'Normal catalogue access bypassed authorization.' );
check_catalogue( array() === ps_pen_paper_item_catalogue( $universe, true ) &&
	array() === ps_pen_paper_npc_records( $universe, null, true ), 'Internal synchronization could not read the universe catalogues.' );
check_catalogue( is_wp_error( ps_pen_paper_item_catalogue( $campaign, true ) ) &&
	is_wp_error( ps_pen_paper_npc_records( $campaign, null, true ) ), 'Internal synchronization accepted a campaign catalogue.' );
$GLOBALS['posts'] = array( (object) array( 'ID' => 3, 'post_type' => 'pspp_npc', 'post_status' => 'private', 'post_parent' => 1 ) );
check_catalogue( is_wp_error( ps_pen_paper_npc_records( $universe, null, true ) ), 'Internal synchronization accepted a corrupt bestiary record.' );
$GLOBALS['posts'][0]->post_type = 'pspp_item';
check_catalogue( is_wp_error( ps_pen_paper_item_catalogue( $universe, true ) ), 'Internal synchronization accepted a corrupt item record.' );

$npc = array( 'revision' => 1, 'status' => 'template', 'source' => null, 'npc' => array(
	'kind' => 'npc', 'name' => 'Wolf', 'description' => '', 'secret' => '', 'asset_id' => 0, 'scene_id' => 0,
	'properties' => array(), 'values' => array( array( 'label' => 'Angriff', 'value' => 4 ) ),
	'level' => 5, 'level_growth' => array( array( 'label' => 'Angriff', 'amount' => 2 ) ),
	'level_steps' => array( array( 'level' => 3, 'label' => 'Angriff', 'value' => 10 ) ),
) );
check_catalogue( ps_pen_paper_valid_npc_state( $npc ) && 14 === ps_pen_paper_npc_effective_values( $npc['npc'] )[0]['value'],
	'The level-dependent test NPC is invalid.' );
$changed = ps_pen_paper_physics_catalogue_set_numeric_value( 'npc', $npc, 'value', 'Angriff', 14, 17 );
check_catalogue( is_array( $changed ) && 17 === ps_pen_paper_npc_effective_values( $changed['npc'] )[0]['value'] &&
	$changed['npc']['level_steps'][0] === $npc['npc']['level_steps'][0], 'The current level effect damaged an earlier level step.' );
$earlier = $changed['npc']; $earlier['level'] = 4;
$later = $changed['npc']; $later['level'] = 6;
check_catalogue( 12 === ps_pen_paper_npc_effective_values( $earlier )[0]['value'] &&
	19 === ps_pen_paper_npc_effective_values( $later )[0]['value'], 'The changed level step did not preserve growth or earlier levels.' );
$changed_again = ps_pen_paper_physics_catalogue_set_numeric_value( 'npc', $changed, 'value', 'Angriff', 17, 15 );
check_catalogue( is_array( $changed_again ) && 2 === count( $changed_again['npc']['level_steps'] ) &&
	15 === ps_pen_paper_npc_effective_values( $changed_again['npc'] )[0]['value'], 'An existing current-level step was not updated.' );
check_catalogue( is_wp_error( ps_pen_paper_physics_catalogue_set_numeric_value( 'npc', $npc, 'value', 'Angriff', 13, 15 ) ),
	'A stale bestiary value was accepted.' );
$item = array( 'revision' => 1, 'item' => array(
	'name' => 'Schwert', 'description' => '', 'kind' => 'weapon', 'rarity' => 'common', 'rarity_label' => '',
	'color' => '#000000', 'asset_id' => 0, 'properties' => array( 'Schaden' => '3', 'Art' => 'Stich' ), 'bonuses' => array(),
) );
$changed_item = ps_pen_paper_physics_catalogue_set_numeric_value( 'item', $item, 'property', 'Schaden', 3, -2 );
check_catalogue( is_array( $changed_item ) && '-2' === $changed_item['item']['properties']['Schaden'] &&
	'Stich' === $changed_item['item']['properties']['Art'], 'An item effect did not preserve the other properties.' );
check_catalogue( is_wp_error( ps_pen_paper_physics_catalogue_set_numeric_value( 'item', $item, 'property', 'Art', 0, 1 ) ) &&
	is_wp_error( ps_pen_paper_physics_catalogue_set_numeric_value( 'item', $item, 'property', 'Schaden', 3, 1000001 ) ),
	'A nonnumeric or out-of-range item effect was accepted.' );

echo "Physics catalogue synchronization passed.\n";
