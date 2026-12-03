<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	public function __construct( $code, $message = '', $data = null ) {}
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function ps_pen_paper_community_available() { return false; }
function ps_pen_paper_can_access_site() { return false; }
function get_posts( $args ) { return $GLOBALS['posts']; }
function get_post_meta( $id, $key, $single = false ) { return array( 'broken' => true ); }
function ps_pen_paper_record_post( $id ) { return $GLOBALS['posts'][0] ?? null; }

require dirname( __DIR__ ) . '/includes/equipment.php';
require dirname( __DIR__ ) . '/includes/npcs.php';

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

echo "Physics catalogue synchronization passed.\n";
