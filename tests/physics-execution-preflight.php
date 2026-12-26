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
function wp_convert_hr_to_bytes( $value ) { return $GLOBALS['test_memory_limit'] ?? 0; }
function get_current_user_id() { return 1; }
function set_transient( $key, $value, $expiration ) { $GLOBALS['transient'][ $key ] = $value; return true; }
function get_transient( $key ) { return $GLOBALS['transient'][ $key ] ?? false; }
function ps_pen_paper_physics_program_valid( $program ) { return is_array( $program ); }
function ps_pen_paper_physics_program_error( $message ) { return new WP_Error( 'invalid_program', $message ); }
function ps_pen_paper_get_universe( $id ) { $GLOBALS['universe_checks']++; return null; }
function ps_pen_paper_get_characters( $campaign ) { return array( (object) array( 'ID' => 7 ), (object) array( 'ID' => 8 ) ); }
function ps_pen_paper_raw_character_state( $id ) { return array( 'active' => true, 'pending' => null ); }
function ps_pen_paper_npc_records( $campaign ) { return array( 9 => array( 'status' => 'figure' ) ); }
function ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $details ) {
	if ( isset( $program['selector'] ) ) {
		$id = $participants['target'];
		$result = array( 'value' => $GLOBALS['candidate_scores'][ $id ], 'trace' => $GLOBALS['candidate_traces'][ $id ] ?? array() );
		return array( 'result' => $result, 'sequence' => array( 'global_runs' => array(), 'result' => $result ) );
	}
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

require dirname( __DIR__ ) . '/includes/physics/universe-physics-execution.php';
require dirname( __DIR__ ) . '/includes/physics/target-selection.php';
require dirname( __DIR__ ) . '/includes/adventure/adventure-actions.php';

function check_preflight( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}

check_preflight( 7 === ps_pen_paper_physics_select_candidate( array( 9 => -1, 7 => 2, 8 => 2 ) ),
	'Selection did not choose the highest priority deterministically.' );
check_preflight( 8 === ps_pen_paper_physics_select_candidate( array( 7 => false, 8 => true ) ),
	'Boolean selection did not exclude the rejected candidate.' );
check_preflight( is_wp_error( ps_pen_paper_physics_select_candidate( array( 7 => false ) ) ) &&
	is_wp_error( ps_pen_paper_physics_select_candidate( array( 7 => '2' ) ) ),
	'Invalid or empty candidate selections must fail explicitly.' );

$context = array( 'campaign' => (object) array( 'ID' => 2 ), 'universe' => (object) array( 'ID' => 1 ),
	'library_programs' => array( 'rule' => array( 'selector' => true ) ), 'revision' => '1', 'epoch' => 'e' );
$GLOBALS['candidate_scores'] = array( 8 => 1, 9 => 3 );
$selection = ps_pen_paper_physics_target_preview( $context, 'round', 'rule', 7, 1, INF );
check_preflight( 9 === $selection['target'] && array( 8, 9 ) === array_keys( $selection['previews'] ),
	'Selection did not evaluate other characters and NPCs.' );
$GLOBALS['candidate_scores'][9] = 0;
check_preflight( is_wp_error( ps_pen_paper_physics_target_preview( $context, 'round', 'rule', 7, 1, INF, $selection['previews'] ) ),
	'A changed candidate snapshot was accepted.' );
$GLOBALS['candidate_traces'][8] = array( array( 'type' => 'effect' ) );
check_preflight( is_wp_error( ps_pen_paper_physics_target_preview( $context, 'round', 'rule', 7, 1, INF ) ),
	'A target rule with side effects was accepted.' );
$GLOBALS['candidate_traces'][8] = array( array( 'type' => 'roll' ), array( 'type' => 'event' ) );
check_preflight( ! is_wp_error( ps_pen_paper_physics_target_preview( $context, 'round', 'rule', 7, 1, INF ) ),
	'Read-only dice or event sources were rejected.' );
check_preflight( is_wp_error( ps_pen_paper_physics_target_preview( $context, 'round', 'rule', 7, 1, 0 ) ),
	'Selection exceeded its time limit without an error.' );
$GLOBALS['test_memory_limit'] = 1;
check_preflight( is_wp_error( ps_pen_paper_physics_target_preview( $context, 'round', 'rule', 7, 1, INF ) ),
	'Selection exceeded its memory limit without an error.' );
unset( $GLOBALS['test_memory_limit'] );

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
