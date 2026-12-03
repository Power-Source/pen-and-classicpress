<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = null ) {
		$this->code = $code; $this->message = $message; $this->data = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function sanitize_text_field( $text ) { return $text; }
function sanitize_textarea_field( $text ) { return $text; }
function wp_check_invalid_utf8( $text ) { return $text; }
function wp_is_uuid( $value ) { return is_string( $value ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value ); }
function ps_pen_paper_valid_gallery_tags( $tags ) { return is_array( $tags ); }

require dirname( __DIR__ ) . '/includes/dice.php';
require dirname( __DIR__ ) . '/includes/universe-physics-triggers.php';
require dirname( __DIR__ ) . '/includes/universe-physics-program.php';

function check_runtime( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
function arithmetic_program( $left, $operator, $right, $rounding = 'nearest' ) {
	return array( 'version' => 2, 'name' => 'Berechnung', 'description' => 'Arithmetik', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => $left ) ),
		array( 'type' => 'math', 'operator' => $operator, 'operand' => array( 'type' => 'literal', 'value' => $right ), 'rounding' => $rounding ),
	) );
}

$cases = array(
	array( 7, 'add', -2, 'nearest', 5 ),
	array( 7, 'subtract', -2, 'nearest', 9 ),
	array( -3, 'multiply', 4, 'nearest', -12 ),
	array( 5, 'divide', 2, 'down', 2 ),
	array( 5, 'divide', 2, 'up', 3 ),
	array( 5, 'divide', 2, 'nearest', 3 ),
	array( -5, 'divide', 2, 'down', -3 ),
	array( -5, 'divide', 2, 'up', -2 ),
	array( -5, 'divide', 2, 'nearest', -3 ),
	array( 5, 'divide', -2, 'down', -3 ),
	array( -5, 'divide', -2, 'up', 3 ),
	array( 4, 'divide', 2, 'up', 2 ),
	array( 4, 'divide', 3, 'nearest', 1 ),
);
foreach ( $cases as list( $left, $operator, $right, $rounding, $expected ) ) {
	$program = arithmetic_program( $left, $operator, $right, $rounding );
	$result = ps_pen_paper_physics_program_preview( $program, array(), array(), array(), array() );
	check_runtime( ! is_wp_error( $result ) && $expected === $result['value'], "Incorrect arithmetic: $left $operator $right ($rounding)" );
	$replay = ps_pen_paper_physics_program_preview( $program, $result['macros'], array(), array(), array(), null, null, array(), count( $result['trace'] ) );
	check_runtime( $result === $replay, 'Arithmetic result could not be replayed.' );
}
$result = ps_pen_paper_physics_program_preview( arithmetic_program( 4, 'divide', 0 ), array(), array(), array(), array() );
check_runtime( is_wp_error( $result ) && 'physics_division_by_zero' === $result->get_error_code() &&
	'root/2' === $result->get_error_data()['path'], 'Division by zero did not report its step.' );
$result = ps_pen_paper_physics_program_preview( arithmetic_program( 1000000, 'multiply', 2 ), array(), array(), array(), array() );
check_runtime( is_wp_error( $result ) && 'root/2' === $result->get_error_data()['path'], 'Out-of-range result was accepted.' );

$macro_id = '00000000-0000-4000-8000-000000000001';
$macro = arithmetic_program( 3, 'multiply', 2 );
$macro['steps'][] = array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'add' );
$root = array( 'version' => 2, 'name' => 'Ablauf', 'description' => 'Verkettung', 'steps' => array(
	array( 'type' => 'macro', 'id' => $macro_id ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:life' ) ),
) );
$result = ps_pen_paper_physics_program_preview( $root, array( $macro_id => $macro ), array(), array( 'actor:life' => 4 ), array() );
check_runtime( ! is_wp_error( $result ) && 10 === $result['value'] && 10 === $result['state']['actor:life'],
	'Arithmetic inside a called rule did not affect the shared state.' );

$source_id = '00000000-0000-4000-8000-000000000010';
$tag_id = '00000000-0000-4000-8000-000000000011';
$symbols = array(
	array( 'id' => $source_id, 'kind' => 'source', 'value' => 'actor:life', 'active' => true ),
	array( 'id' => $tag_id, 'kind' => 'tag', 'value' => 'Gift', 'active' => true ),
);
$macro = array( 'version' => 2, 'name' => 'Wirkung', 'description' => 'Symbolisches Ziel', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'effect', 'target' => $source_id, 'operator' => 'add' ),
) );
$program = array( 'version' => 2, 'name' => 'Symbole', 'description' => 'Symbolischer Ablauf', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $tag_id ) ),
	array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => 'Gift' ),
		'then' => array( array( 'type' => 'macro', 'id' => $macro_id ) ), 'else' => array() ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $source_id ) ),
) );
$result = ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array(), array( 'actor:life' => 4 ),
	array(), null, null, null, null, null, null, array( 'sum' ), false, $symbols );
check_runtime( ! is_wp_error( $result ) && 6 === $result['value'] && 6 === $result['state']['actor:life'] &&
	$result['program'] === $program && $result['macros'][ $macro_id ] === $macro,
	'Symbolic operands or effect targets failed, or the interpreter rewrote the programs.' );
$legacy_program = $program;
$legacy_program['steps'][0]['operand'] = array( 'type' => 'literal', 'value' => 'Gift' );
$legacy_program['steps'][2]['operand'] = array( 'type' => 'source', 'value' => 'actor:life' );
$legacy_macro = $macro;
$legacy_macro['steps'][1]['target'] = 'actor:life';
$legacy_result = ps_pen_paper_physics_program_preview( $legacy_program, array( $macro_id => $legacy_macro ),
	array(), array( 'actor:life' => 4 ), array() );
check_runtime( ! is_wp_error( $legacy_result ) && $legacy_result['value'] === $result['value'] &&
	$legacy_result['state'] === $result['state'] && $legacy_result['trace'] === $result['trace'],
	'Native symbol execution differed from the equivalent legacy rule.' );
$replay = ps_pen_paper_physics_program_preview( $program, $result['macros'], array(), array( 'actor:life' => 4 ), array(),
	null, null, array(), count( $result['trace'] ), null, null, array( 'sum' ), false, $symbols );
check_runtime( $result === $replay, 'Symbolic program did not replay with the same symbol snapshot.' );
$inactive = $symbols; $inactive[0]['active'] = false;
check_runtime( is_wp_error( ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array(), array( 'actor:life' => 4 ),
	array(), null, null, null, null, null, null, array( 'sum' ), false, $inactive ) ),
	'An inactive source symbol was accepted.' );
$duplicate = $symbols; $duplicate[] = $symbols[0];
check_runtime( is_wp_error( ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array(), array( 'actor:life' => 4 ),
	array(), null, null, null, null, null, null, array( 'sum' ), false, $duplicate ) ),
	'Duplicate symbol identities were accepted.' );
check_runtime( is_wp_error( ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array(), array( 'actor:life' => 4 ),
	array(), null, null, null, null, null, null, array( 'sum' ), false, array( $symbols[1] ) ) ),
	'An unknown source symbol was accepted.' );
$wrong_kind = $symbols; $wrong_kind[0]['kind'] = 'tag';
check_runtime( is_wp_error( ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array(), array( 'actor:life' => 4 ),
	array(), null, null, null, null, null, null, array( 'sum' ), false, $wrong_kind ) ),
	'An effect target of the wrong symbol kind was accepted.' );
$event_program = array( 'version' => 2, 'name' => 'Ereignis', 'description' => 'Symbolisches Ereignis-Tag', 'steps' => array(
	array( 'type' => 'event', 'source' => 'tag', 'key' => $tag_id ),
) );
$event = array( 'event' => 'item_use', 'tags' => array( 'Gift' ), 'properties' => array(), 'reaction_total' => null,
	'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null );
$event_tags = ps_pen_paper_physics_event_tag_defaults();
$sequence = ps_pen_paper_physics_program_event_preview( $event_program, array(), array(), $event_tags, $event,
	array(), array(), array(), null, null, null, array( 'sum' ), false, $symbols );
check_runtime( ! is_wp_error( $sequence ) && true === $sequence['result']['value'] &&
	$sequence['result']['program'] === $event_program, 'Symbolic event tag was not evaluated directly.' );
$replay = ps_pen_paper_physics_program_event_replay( $event_program, array(), array(), $event_tags, $event,
	array(), array(), array(), null, $sequence, null, array( 'sum' ), false, $symbols );
check_runtime( $sequence === $replay, 'Symbolic event did not replay with the same symbol snapshot.' );

echo "Physics program runtime passed.\n";
