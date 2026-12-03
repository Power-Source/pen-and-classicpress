<?php

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {
	public function __construct( $code, $message = '', $data = null ) {}
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function wp_is_uuid( $value ) { return is_string( $value ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value ); }
function wp_generate_uuid4() { return '00000000-0000-4000-8000-000000000001'; }
function get_current_user_id() { return 1; }
function set_transient( $key, $value, $expiration ) { $GLOBALS['transient'][ $key ] = $value; return true; }
function get_transient( $key ) { return $GLOBALS['transient'][ $key ] ?? false; }
function ps_pen_paper_physics_program_valid( $program ) { return is_array( $program ); }
function ps_pen_paper_get_universe( $id ) { $GLOBALS['universe_checks']++; return null; }
function ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $details ) {
	$compiled = $program;
	$compiled['steps'][0]['operand'] = array( 'type' => 'source', 'value' => 'actor:life' );
	return array( 'result' => array( 'program' => $compiled, 'trace' => array() ), 'states' => array(), 'aliases' => array() );
}
function ps_pen_paper_record_post( $id ) { return (object) array( 'ID' => $id, 'post_type' => 'pspp_universe' ); }
function ps_pen_paper_adventure_locks( $locks, $callback ) { return $callback(); }
function ps_pen_paper_scope_lock( $id, $callback ) {
	$result = $callback(); $GLOBALS['transaction_order'][] = 'unlock'; return $result;
}
function ps_pen_paper_scope_observe( $id ) { return true; }
function ps_pen_paper_atomic_event( $id, $callback ) {
	$result = $callback(); $GLOBALS['transaction_order'][] = is_wp_error( $result ) ? 'rollback' : 'commit'; return $result;
}
function clean_post_cache( $id ) { $GLOBALS['transaction_order'][] = 'clean:' . $id; }

require dirname( __DIR__ ) . '/includes/universe-physics-execution.php';
require dirname( __DIR__ ) . '/includes/adventure-actions.php';

function check_preflight( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}

$program_id = '00000000-0000-4000-8000-000000000002';
$program = array( 'version' => 2, 'name' => 'Probe', 'description' => 'UUID', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => '00000000-0000-4000-8000-000000000003' ) ),
) );
$participants = array( 'actor' => 1, 'target' => 0 );
$prepared = ps_pen_paper_prepare_program_character_execution( 1, '1', $program_id, $program, $participants, 'epoch', null );
check_preflight( is_array( $prepared ) && isset( $prepared['token'] ), 'Preparation failed.' );
$GLOBALS['universe_checks'] = 0;
ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $program, $participants, null, $program_id );
check_preflight( 1 === $GLOBALS['universe_checks'], 'An unchanged UUID-based program was rejected before authorization.' );
$changed = $program; $changed['name'] = 'Geändert';
ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $changed, $participants, null, $program_id );
check_preflight( 1 === $GLOBALS['universe_checks'], 'A changed program passed the preview preflight.' );

foreach ( array( true, false ) as $success ) {
	$GLOBALS['transaction_order'] = array();
	$result = ps_pen_paper_adventure_action_transaction( (object) array( 'ID' => 1 ), array( 1 ), 1,
		static function ( &$cache_ids ) use ( $success ) {
			$cache_ids[] = 21; $cache_ids[] = 21;
			return $success ? 1 : new WP_Error( 'write_failed' );
		} );
	check_preflight( ( $success ? 1 === $result : is_wp_error( $result ) ) &&
		array( $success ? 'commit' : 'rollback', 'clean:21', 'unlock' ) === $GLOBALS['transaction_order'],
		'Catalogue cache invalidation did not follow transaction completion while the scope was locked.' );
}

echo "Physics execution preflight passed.\n";
