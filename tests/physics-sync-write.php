<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	public $code;
	public function __construct( $code, $message = '', $data = null ) { $this->code = $code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function wp_slash( $value ) { return $value; }
function get_current_user_id() { return 1; }
function wp_get_current_user() { return (object) array( 'display_name' => 'Test' ); }
function ps_pen_paper_record_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function wp_insert_post( $post, $error = false ) {
	$id = $GLOBALS['next_post']++;
	$GLOBALS['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => $post['post_type'], 'post_status' => $post['post_status'] );
	$GLOBALS['meta'][ $id ] = $post['meta_input'];
	return $id;
}
function wp_update_post( $post, $error = false ) {
	$GLOBALS['posts'][ $post['ID'] ]->post_status = $post['post_status'];
	return $post['ID'];
}
function get_post_status( $id ) { return $GLOBALS['posts'][ $id ]->post_status; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function add_post_meta( $id, $key, $value, $unique = false ) { $GLOBALS['meta'][ $id ][ $key ] = $value; return true; }
function update_post_meta( $id, $key, $value, $before ) {
	if ( get_post_meta( $id, $key, true ) !== $before ) { return false; }
	$GLOBALS['meta'][ $id ][ $key ] = $value;
	return true;
}
function wp_delete_post( $id, $force = false ) { unset( $GLOBALS['posts'][ $id ], $GLOBALS['meta'][ $id ] ); return true; }
function ps_pen_paper_physics_reconcile_universe_document( $id, $document ) {
	$GLOBALS['reconciled'][] = $id;
	if ( ! empty( $GLOBALS['fail_reconcile'] ) ) { return new WP_Error( 'sync_failed' ); }
	$document['physics_symbols'] = array( 'indexed' );
	return $document;
}
function ps_pen_paper_physics_sync_written_source( $id ) {
	$GLOBALS['synced'][] = array( $id, get_post_meta( 3, '_pspp_item', true ), get_post_status( 3 ) );
	return ! empty( $GLOBALS['fail_sync'] ) ? new WP_Error( 'sync_failed' ) : 0;
}
function ps_pen_paper_physics_sync_local_source( $scope, $key, $data, $before ) { return 0; }
function ps_pen_paper_wiki_sync_queue( $scope_id, $key, $before, $after ) { return true; }
function ps_pen_paper_shared_gear_target( $id ) { return null; }

require dirname( __DIR__ ) . '/includes/events/events.php';

function check_write( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}

$GLOBALS['posts'] = array(
	1 => (object) array( 'ID' => 1, 'post_type' => 'pspp_universe', 'post_status' => 'private' ),
	2 => (object) array( 'ID' => 2, 'post_type' => 'pspp_campaign', 'post_status' => 'private' ),
	3 => (object) array( 'ID' => 3, 'post_type' => 'pspp_item', 'post_status' => 'draft' ),
	4 => (object) array( 'ID' => 4, 'post_type' => 'pspp_universe', 'post_status' => 'draft' ),
);
$GLOBALS['meta'] = array( 1 => array( '_pspp_universe' => array( 'revision' => 1 ) ) );
$GLOBALS['next_post'] = 10;
$GLOBALS['reconciled'] = array();
$GLOBALS['synced'] = array();
$event = array( 'kind' => 'item_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 );
$before = array( 'revision' => 0 );
$after = array( 'revision' => 1, 'item' => 'new' );
$result = ps_pen_paper_write_document_event( 1, 3, '_pspp_item', $before, $after, $event, true );
check_write( is_int( $result ) && $GLOBALS['synced'] === array( array( 1, $after, 'private' ) ),
	'Universe source was not synchronized after publication.' );
foreach ( array( '_pspp_rules', '_pspp_character_policy', '_pspp_equipment_schema', '_pspp_npc', '_pspp_gear' ) as $key ) {
	$count = count( $GLOBALS['synced'] );
	$result = ps_pen_paper_write_document_event( 1, 3, $key, array( 'revision' => 0 ), array( 'revision' => 1 ), $event, false );
	check_write( is_int( $result ) && count( $GLOBALS['synced'] ) === $count + 1, 'Universe source was not synchronized: ' . $key );
}
$count = count( $GLOBALS['synced'] );
$currency = array( 'revision' => 0, 'currency_id' => '', 'name' => '', 'symbol' => '' );
$currency_after = array( 'revision' => 1, 'currency_id' => 'coin', 'name' => 'Coin', 'symbol' => 'C' );
$result = ps_pen_paper_write_document_event( 1, 3, '_pspp_currency', $currency, $currency_after, $event, false );
check_write( is_int( $result ) && count( $GLOBALS['synced'] ) === $count + 1, 'Currency definition was not synchronized.' );
$count = count( $GLOBALS['synced'] );
$currency_frozen = $currency_after; $currency_frozen['revision']++; $currency_frozen['in_use'] = true;
$result = ps_pen_paper_write_document_event( 1, 3, '_pspp_currency', $currency_after, $currency_frozen, $event, false );
check_write( is_int( $result ) && count( $GLOBALS['synced'] ) === $count, 'Freezing an unchanged currency triggered synchronization.' );

$before = array( 'revision' => 1 );
$after = array( 'revision' => 2 );
$result = ps_pen_paper_write_document_event( 1, 1, '_pspp_universe', $before, $after, $event, false );
check_write( is_int( $result ) && $GLOBALS['reconciled'] === array( 1 ) &&
	$GLOBALS['meta'][1]['_pspp_universe']['physics_symbols'] === array( 'indexed' ),
	'Universe changes were not reconciled in the same document revision.' );
$recorded = $GLOBALS['meta'][ $result ]['_pspp_event'];
check_write( $recorded['after'] === $GLOBALS['meta'][1]['_pspp_universe'], 'The event did not record the reconciled document.' );

$GLOBALS['meta'][2]['_pspp_rules'] = array( 'revision' => 1 );
$count = count( $GLOBALS['synced'] );
$result = ps_pen_paper_write_document_event( 2, 2, '_pspp_rules', array( 'revision' => 1 ), array( 'revision' => 2 ), $event, false );
check_write( is_int( $result ) && count( $GLOBALS['synced'] ) === $count && count( $GLOBALS['reconciled'] ) === 1,
	'A campaign write triggered a universe synchronization.' );

$result = ps_pen_paper_write_document_event( 4, 4, '_pspp_universe', array( 'revision' => 0 ), array( 'revision' => 1 ), $event, true );
check_write( is_int( $result ) && $GLOBALS['reconciled'] === array( 1, 4 ) &&
	$GLOBALS['meta'][4]['_pspp_universe']['physics_symbols'] === array( 'indexed' ) && 'private' === get_post_status( 4 ),
	'The initial universe document was not synchronized before publication.' );

$before = $GLOBALS['meta'][1]['_pspp_universe'];
$GLOBALS['fail_reconcile'] = true;
$result = ps_pen_paper_write_document_event( 1, 1, '_pspp_universe', $before, array( 'revision' => 3 ), $event, false );
check_write( is_wp_error( $result ) && $GLOBALS['meta'][1]['_pspp_universe'] === $before,
	'A failed universe reconciliation changed the document.' );
$GLOBALS['fail_reconcile'] = false;

$GLOBALS['fail_sync'] = true;
$result = ps_pen_paper_write_document_event( 1, 3, '_pspp_item', array( 'revision' => 1, 'item' => 'new' ),
	array( 'revision' => 2, 'item' => 'changed' ), $event, false );
check_write( is_wp_error( $result ) && 'sync_failed' === $result->code, 'A synchronization failure was not propagated to the transaction.' );

echo "Physics write synchronization passed.\n";
