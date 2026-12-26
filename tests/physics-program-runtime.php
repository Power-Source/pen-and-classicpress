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
function wp_rand( $min, $max ) { $GLOBALS['roll_count'] = ( $GLOBALS['roll_count'] ?? 0 ) + 1; return $min; }
function ps_pen_paper_valid_gallery_tags( $tags ) { return is_array( $tags ); }

require dirname( __DIR__ ) . '/includes/game/dice.php';
require dirname( __DIR__ ) . '/includes/economy/loot.php';
require dirname( __DIR__ ) . '/includes/physics/universe-physics-triggers.php';
require dirname( __DIR__ ) . '/includes/character/character-conditions.php';
require dirname( __DIR__ ) . '/includes/physics/universe-physics-program.php';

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
	array( 1000000, 'percent', 100, 'nearest', 1000000 ),
	array( 7, 'percent', 50, 'down', 3 ),
	array( 7, 'percent', 50, 'up', 4 ),
	array( -7, 'percent', 50, 'nearest', -4 ),
	array( 7, 'percent', -50, 'down', -4 ),
	array( 7, 'percent', 0, 'up', 0 ),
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
$result = ps_pen_paper_physics_program_preview( arithmetic_program( 1000000, 'percent', 101 ), array(), array(), array(), array() );
check_runtime( is_wp_error( $result ) && 'root/2' === $result->get_error_data()['path'], 'Out-of-range percentage was accepted.' );

$percentage = array( 'version' => 2, 'name' => 'Lebensverlust', 'description' => 'Anteil des Maximums', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:resource:life:maximum' ) ),
	array( 'type' => 'math', 'operator' => 'percent', 'operand' => array( 'type' => 'literal', 'value' => 25 ), 'rounding' => 'nearest' ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'subtract' ),
) );
$result = ps_pen_paper_physics_program_preview( $percentage, array(), array( 'actor:resource:life:maximum' => 20 ),
	array( 'actor:life' => 8 ), array() );
check_runtime( ! is_wp_error( $result ) && 3 === $result['state']['actor:life'],
	'The percentage effect did not use the explicitly selected maximum as its basis.' );
$replay = ps_pen_paper_physics_program_preview( $percentage, $result['macros'], array( 'actor:resource:life:maximum' => 20 ),
	array( 'actor:life' => 8 ), array(), null, null, array(), count( $result['trace'] ) );
check_runtime( $result === $replay, 'The percentage effect could not be replayed.' );

$relative = array( 'version' => 2, 'name' => 'Lebensverlust', 'description' => 'Anteil des aktuellen Werts', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 50 ) ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'percent_subtract', 'rounding' => 'down' ),
) );
$result = ps_pen_paper_physics_program_preview( $relative, array(), array(), array( 'actor:life' => 7 ), array() );
check_runtime( ! is_wp_error( $result ) && 4 === $result['state']['actor:life'], 'The percentage effect did not round its target-relative amount down.' );
$relative['steps'][1]['rounding'] = 'up';
$result = ps_pen_paper_physics_program_preview( $relative, array(), array(), array( 'actor:life' => 7 ), array() );
check_runtime( ! is_wp_error( $result ) && 3 === $result['state']['actor:life'], 'The percentage effect did not round its target-relative amount up.' );
$relative['steps'][1]['operator'] = 'percent_add';
$relative['steps'][1]['rounding'] = 'down';
$result = ps_pen_paper_physics_program_preview( $relative, array(), array(), array( 'actor:life' => -7 ), array() );
check_runtime( ! is_wp_error( $result ) && -11 === $result['state']['actor:life'], 'The percentage addition did not round a negative target-relative amount down.' );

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

$decision_program = array( 'version' => 2, 'name' => 'NPC-Entscheidung', 'description' => 'Liest den freigegebenen NPC-Wert.', 'steps' => array(
	array( 'type' => 'event', 'source' => 'property', 'key' => 'npc_value' ),
) );
$decision_event = array( 'event' => 'program_execution', 'tags' => array(), 'properties' => array( 'npc_value' => '2' ),
	'reaction_total' => null, 'success' => null, 'kind' => 'npc', 'categories' => array(), 'entry_tag' => null );
$decision_sequence = ps_pen_paper_physics_program_event_preview( $decision_program, array(), array(), $event_tags, $decision_event,
	array(), array(), array(), null, null, null, array( 'sum' ) );
check_runtime( ! is_wp_error( $decision_sequence ) && 2 === $decision_sequence['result']['value'] &&
	$decision_sequence === ps_pen_paper_physics_program_event_replay( $decision_program, array(), array(), $event_tags, $decision_event,
		array(), array(), array(), null, $decision_sequence, null, array( 'sum' ) ),
	'The NPC decision property did not execute and replay in the shared interpreter.' );

$action_context = array( 'kind' => 'attack', 'tags' => array( 'Combat' ) );
$action_event = ps_pen_paper_physics_program_action_event( $action_context );
$action_trigger = array( 'name' => 'Angriff', 'event' => 'game_action', 'tags' => array( 'Combat' ),
	'property' => '', 'operator' => 'any', 'value' => 0, 'kind' => 'attack' );
check_runtime( ! is_wp_error( $action_event ) && ps_pen_paper_physics_program_event_valid( $action_event, $event_tags ) &&
	true === ps_pen_paper_physics_trigger_matches_event( $action_trigger, $event_tags, $action_event ),
	'A game action did not match its kind and tags in the shared trigger engine.' );
$legacy_event_tags = array_intersect_key( $event_tags, array_flip( array( 'item_use', 'npc_decision', 'npc_success', 'npc_failure' ) ) );
set_error_handler( static function ( $severity, $message, $file, $line ) { throw new ErrorException( $message, 0, $severity, $file, $line ); } );
try {
	check_runtime( ps_pen_paper_physics_program_event_valid( $action_event, $legacy_event_tags ) &&
		true === ps_pen_paper_physics_trigger_matches_event( $action_trigger, $legacy_event_tags, $action_event ),
		'An action with a legacy event-tag snapshot lost its explicit action tags.' );
	$missing_default_tag = $action_trigger; $missing_default_tag['tags'] = array( 'Aktion' );
	check_runtime( false === ps_pen_paper_physics_trigger_matches_event( $missing_default_tag, $legacy_event_tags, $action_event ),
		'An event tag absent from the legacy snapshot was silently invented.' );
} finally { restore_error_handler(); }
$action_trigger_id = '00000000-0000-4000-8000-000000000030';
$action_rule_id = '00000000-0000-4000-8000-000000000031';
$action_program = array( 'version' => 2, 'name' => 'Aktionswert', 'description' => 'Liest die Aktionsart.', 'steps' => array(
	array( 'type' => 'event', 'source' => 'kind', 'key' => '' ),
) );
$action_rule = array( 'version' => 2, 'name' => 'Angriffsregel', 'description' => 'Regel für Angriffe.', 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => $action_trigger_id, 'priority' => 'before' ),
) );
$selected_action_rules = ps_pen_paper_physics_program_event_selection( $action_program, array( $action_rule_id => $action_rule ),
	array( $action_trigger_id => $action_trigger ), $event_tags, $action_event );
check_runtime( is_array( $selected_action_rules ) && isset( $selected_action_rules[ $action_rule_id ] ),
	'A matching global action rule was not selected.' );
$legacy_action_sequence = ps_pen_paper_physics_program_event_preview( $action_program, array( $action_rule_id => $action_rule ),
	array( $action_trigger_id => $action_trigger ), $legacy_event_tags, $action_event, array(), array(), array(), null, null, null, array( 'sum' ) );
check_runtime( ! is_wp_error( $legacy_action_sequence ) && 1 === count( $legacy_action_sequence['global_runs'] ) &&
	$legacy_action_sequence === ps_pen_paper_physics_program_event_replay( $action_program, array( $action_rule_id => $action_rule ),
		array( $action_trigger_id => $action_trigger ), $legacy_event_tags, $action_event, array(), array(), array(), null,
		$legacy_action_sequence, null, array( 'sum' ) ), 'A legacy event-tag snapshot did not select and replay its action rule.' );
$action_sequence = ps_pen_paper_physics_program_event_preview( $action_program, array(), array(), $event_tags, $action_event,
	array(), array(), array(), null, null, null, array( 'sum' ) );
check_runtime( ! is_wp_error( $action_sequence ) && 'attack' === $action_sequence['result']['value'] &&
	$action_sequence === ps_pen_paper_physics_program_event_replay( $action_program, array(), array(), $event_tags, $action_event,
		array(), array(), array(), null, $action_sequence, null, array( 'sum' ) ),
	'Generic action values did not use the interpreter and replay path.' );
$changed_action = $action_event; $changed_action['kind'] = 'spell';
check_runtime( is_wp_error( ps_pen_paper_physics_program_event_replay( $action_program, array(), array(), $event_tags, $changed_action,
	array(), array(), array(), null, $action_sequence, null, array( 'sum' ) ) ),
	'A changed action context was accepted during replay.' );
check_runtime( ! ps_pen_paper_physics_program_action_context_valid( array( 'kind' => 'Attack!', 'tags' => array() ) ) &&
	! ps_pen_paper_physics_program_action_context_valid( array( 'kind' => 'attack', 'tags' => 'Bad,Tag' ) ),
	'An invalid action identifier or tag was accepted.' );

$lamp_tag = '00000000-0000-4000-8000-000000000032';
$lamp_trigger_id = '00000000-0000-4000-8000-000000000033';
$lamp_rule_id = '00000000-0000-4000-8000-000000000034';
$lamp_trigger = array( 'name' => 'Prüflampe', 'event' => 'item_use', 'tags' => array(),
	'property' => '', 'operator' => 'any', 'value' => 0, 'kind' => 'behaelter', 'entry_tag' => $lamp_tag );
$lamp_rule = array( 'version' => 2, 'name' => 'Prüflampe', 'description' => 'Nachricht bei Verwendung.', 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => $lamp_trigger_id, 'priority' => 'before' ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
	array( 'type' => 'message', 'text' => 'Die Prüflampe leuchtet.', 'visibility' => 'group' ),
) );
$lamp_event = array( 'event' => 'item_use', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
	'success' => null, 'kind' => 'behaelter', 'categories' => array(), 'entry_tag' => $lamp_tag );
$lamp_main = array( 'version' => 2, 'name' => 'Verwendung', 'description' => 'Verwendet den Gegenstand.', 'steps' => array() );
$lamp_rules = array( $lamp_rule_id => $lamp_rule );
$lamp_triggers = array( $lamp_trigger_id => $lamp_trigger );
$lamp_sequence = ps_pen_paper_physics_program_event_preview( $lamp_main, $lamp_rules, $lamp_triggers, $event_tags, $lamp_event,
	array(), array(), array(), null, null, null, array( 'sum' ) );
$lamp_trace = is_wp_error( $lamp_sequence ) ? array() : $lamp_sequence['global_runs'][0]['result']['trace'];
check_runtime( ! is_wp_error( $lamp_sequence ) && 1 === count( array_filter( $lamp_trace, static function ( $entry ) {
	return 'message' === $entry['type'] && 'Die Prüflampe leuchtet.' === $entry['message'] && 'group' === $entry['visibility'];
} ) ) && $lamp_sequence === ps_pen_paper_physics_program_event_replay( $lamp_main, $lamp_rules, $lamp_triggers, $event_tags,
	$lamp_event, array(), array(), array(), null, $lamp_sequence, null, array( 'sum' ) ),
	'The specific object message did not run and replay through the shared engine: ' .
		( is_wp_error( $lamp_sequence ) ? $lamp_sequence->get_error_message() : json_encode( $lamp_sequence['global_runs'] ) ) );
$other_lamp_event = $lamp_event; $other_lamp_event['entry_tag'] = '00000000-0000-4000-8000-000000000035';
$other_lamp = ps_pen_paper_physics_program_event_preview( $lamp_main, $lamp_rules, $lamp_triggers, $event_tags, $other_lamp_event,
	array(), array(), array(), null, null, null, array( 'sum' ) );
check_runtime( ! is_wp_error( $other_lamp ) && array() === $other_lamp['global_runs'], 'The object rule matched a different item.' );

$item_source = '00000000-0000-4000-8000-000000000020';
$npc_source = '00000000-0000-4000-8000-000000000021';
$world_source = '00000000-0000-4000-8000-000000000022';
$world_symbols = array(
	array( 'id' => $item_source, 'kind' => 'source', 'value' => 'item:example:damage', 'active' => true ),
	array( 'id' => $npc_source, 'kind' => 'source', 'value' => 'npc:example:attack', 'active' => true ),
	array( 'id' => $world_source, 'kind' => 'source', 'value' => 'world:weather:strength', 'active' => true ),
);
$world_program = array( 'version' => 2, 'name' => 'Wechselwirkung', 'description' => 'Verändert verschiedene Quellen.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'effect', 'target' => $item_source, 'operator' => 'add' ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $item_source ) ),
	array( 'type' => 'effect', 'target' => $npc_source, 'operator' => 'subtract' ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $npc_source ) ),
	array( 'type' => 'effect', 'target' => $world_source, 'operator' => 'set' ),
) );
$world_before = array( 'item:example:damage' => 3, 'npc:example:attack' => 9, 'world:weather:strength' => 0 );
$world_result = ps_pen_paper_physics_program_preview( $world_program, array(), array(), $world_before, array(),
	null, null, null, null, null, null, array( 'sum' ), false, $world_symbols );
check_runtime( is_array( $world_result ) && array( 'item:example:damage' => 5, 'npc:example:attack' => 4, 'world:weather:strength' => 4 ) === $world_result['state'],
	'Symbolic effects did not share state across different object domains.' );
$world_replay = ps_pen_paper_physics_program_preview( $world_program, array(), array(), $world_before, array(),
	null, null, array(), count( $world_result['trace'] ), null, null, array( 'sum' ), false, $world_symbols );
check_runtime( $world_replay === $world_result, 'Cross-domain symbolic effects did not replay.' );
$missing_state = $world_before; unset( $missing_state['npc:example:attack'] );
$failure = ps_pen_paper_physics_program_preview( $world_program, array(), array(), $missing_state, array(),
	null, null, null, null, null, null, array( 'sum' ), false, $world_symbols );
check_runtime( is_wp_error( $failure ) && 'root/4' === $failure->get_error_data()['path'],
	'An unavailable cross-domain effect target was accepted.' );

$life_id = '00000000-0000-4000-8000-000000000031';
$mana_id = '00000000-0000-4000-8000-000000000032';
$first_id = '00000000-0000-4000-8000-000000000033';
$second_id = '00000000-0000-4000-8000-000000000034';
$watch_trigger = 'b2000001-0000-4000-8000-000000000002';
$chain_symbols = array(
	array( 'id' => $life_id, 'kind' => 'source', 'value' => 'actor:life', 'active' => true ),
	array( 'id' => $mana_id, 'kind' => 'source', 'value' => 'actor:mana', 'active' => true ),
);
$start = array( 'version' => 2, 'name' => 'Start', 'description' => 'Startet die Kette.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
	array( 'type' => 'effect', 'target' => $life_id, 'operator' => 'add' ),
) );
$first = array( 'version' => 2, 'name' => 'Erste Regel', 'description' => 'Reagiert auf Leben.', 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => $watch_trigger, 'priority' => 'before', 'watch' => $life_id ),
	array( 'type' => 'event', 'source' => 'changed_after', 'key' => '' ),
	array( 'type' => 'effect', 'target' => $mana_id, 'operator' => 'add' ),
) );
$second = array( 'version' => 2, 'name' => 'Zweite Regel', 'description' => 'Reagiert auf Mana.', 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => $watch_trigger, 'priority' => 'before', 'watch' => $mana_id ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $life_id ) ),
	array( 'type' => 'condition', 'operator' => 'lt', 'operand' => array( 'type' => 'literal', 'value' => 6 ),
		'then' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
			array( 'type' => 'effect', 'target' => $life_id, 'operator' => 'add' ) ), 'else' => array() ),
) );
$chain_programs = array( $second_id => $second, $first_id => $first );
$chain_triggers = ps_pen_paper_physics_program_triggers( array() );
$manual_event = array( 'event' => 'program_execution', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
	'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null );
$initial = ps_pen_paper_physics_program_event_preview( $start, $chain_programs, $chain_triggers, $event_tags, $manual_event,
	array(), array( 'actor:life' => 4, 'actor:mana' => 0 ), array(), null, null, null, array( 'sum' ), false, $chain_symbols );
$chain = ps_pen_paper_physics_program_chain_preview( $initial, $chain_programs, $chain_triggers, array(), array(), null, $chain_symbols, array( 'sum' ) );
check_runtime( is_array( $chain ) && array( 'actor:life' => 6, 'actor:mana' => 11 ) === $chain['final_state'] &&
	array( $first_id, $second_id, $first_id, $second_id ) === array_column( $chain['chain_runs'], 'id' ),
	'The change chain did not re-run listeners deterministically until stable.' );
$also_watches_life = $first;
$also_watches_life['steps'][1] = array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) );
$ordered = ps_pen_paper_physics_program_chain_preview( $initial,
	array( $second_id => $also_watches_life, $first_id => $first ), $chain_triggers, array(), array(), null, $chain_symbols, array( 'sum' ) );
check_runtime( is_array( $ordered ) && array( $first_id, $second_id ) === array_column( $ordered['chain_runs'], 'id' ) &&
	6 === $ordered['final_state']['actor:mana'], 'Listeners for the same change did not run in UUID order on shared state.' );
$replay = ps_pen_paper_physics_program_chain_preview( $initial, $chain_programs, $chain_triggers, array(), array(), null,
	$chain_symbols, array( 'sum' ), $chain['chain_runs'] );
check_runtime( $replay === $chain, 'The change chain did not replay.' );
$tampered = $chain['chain_runs']; $tampered[0]['event']['properties']['after'] = '8';
check_runtime( is_wp_error( ps_pen_paper_physics_program_chain_preview( $initial, $chain_programs, $chain_triggers, array(), array(),
	null, $chain_symbols, array( 'sum' ), $tampered ) ), 'A tampered chain was accepted during replay.' );
$loop = $first;
$loop['steps'][1] = array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) );
$loop['steps'][2]['target'] = $life_id;
check_runtime( is_wp_error( ps_pen_paper_physics_program_chain_preview( $initial, array( $first_id => $loop ), $chain_triggers,
	array(), array(), null, $chain_symbols, array( 'sum' ) ) ), 'A self-triggering chain did not stop at its execution limit.' );
$no_change = $start;
$no_change['steps'][0]['operand']['value'] = 4;
$no_change['steps'][1]['operator'] = 'set';
$unchanged = ps_pen_paper_physics_program_event_preview( $no_change, $chain_programs, $chain_triggers, $event_tags, $manual_event,
	array(), array( 'actor:life' => 4, 'actor:mana' => 0 ), array(), null, null, null, array( 'sum' ), false, $chain_symbols );
$unchanged = ps_pen_paper_physics_program_chain_preview( $unchanged, $chain_programs, $chain_triggers, array(), array(), null,
	$chain_symbols, array( 'sum' ) );
check_runtime( is_array( $unchanged ) && array() === $unchanged['chain_runs'], 'An unchanged value triggered a chained rule.' );
$protect = $start;
array_unshift( $protect['steps'], array( 'type' => 'global', 'enabled' => true,
	'trigger' => 'b2000001-0000-4000-8000-000000000001', 'priority' => 'protect' ) );
$empty = $start; $empty['steps'] = array();
$protected_programs = array( $second_id => $protect, $first_id => $loop );
$protected = ps_pen_paper_physics_program_event_preview( $empty, $protected_programs, $chain_triggers, $event_tags, $manual_event,
	array(), array( 'actor:life' => 4, 'actor:mana' => 0 ), array(), null, null, null, array( 'sum' ), false, $chain_symbols );
check_runtime( is_wp_error( ps_pen_paper_physics_program_chain_preview( $protected, $protected_programs, $chain_triggers,
	array(), array(), null, $chain_symbols, array( 'sum' ) ) ), 'A chained rule changed a protected value.' );
$condition_id = '00000000-0000-4000-8000-000000000098';
$definition = array( 'id' => $condition_id, 'label' => 'Verletzt', 'description' => '', 'block_actions' => false,
	'block_join' => false, 'modifiers' => array(), 'threshold' => null );
$condition_symbols = array_merge( $chain_symbols, array( array( 'id' => $condition_id, 'kind' => 'condition',
	'value' => $condition_id, 'active' => true, 'definition' => $definition ) ) );
$condition_set = array( 'type' => 'condition_effect', 'condition' => $condition_id, 'role' => 'actor', 'scope' => 'local', 'operation' => 'set' );
$condition_remove = $condition_set; $condition_remove['operation'] = 'remove';
$condition_guard = $protect; $condition_guard['steps'] = array( $protect['steps'][0], $condition_set );
$condition_main = $empty; $condition_main['steps'] = array( $condition_remove );
$condition_rules = array( $second_id => $condition_guard );
$condition_sequence = ps_pen_paper_physics_program_event_preview( $condition_main, $condition_rules, $chain_triggers, $event_tags, $manual_event,
	array(), array( 'actor:life' => 4, 'actor:mana' => 0 ), array(), null, null, null, array( 'sum' ), false, $condition_symbols );
check_runtime( is_wp_error( $condition_sequence ), 'The main program changed a protected condition.' );
$condition_guard['steps'] = array_merge( $condition_guard['steps'], $start['steps'] );
$condition_listener = $first; $condition_listener['steps'] = array( $first['steps'][0], $condition_remove );
$condition_rules = array( $second_id => $condition_guard, $first_id => $condition_listener );
$condition_sequence = ps_pen_paper_physics_program_event_preview( $empty, $condition_rules, $chain_triggers, $event_tags, $manual_event,
	array(), array( 'actor:life' => 4, 'actor:mana' => 0 ), array(), null, null, null, array( 'sum' ), false, $condition_symbols );
check_runtime( ! is_wp_error( $condition_sequence ) && is_wp_error( ps_pen_paper_physics_program_chain_preview(
	$condition_sequence, $condition_rules, $chain_triggers, array(), array(), null, $condition_symbols, array( 'sum' ) ) ),
	'A chained program changed a protected condition.' );
$rolling = $first;
$rolling['steps'][1] = array( 'type' => 'roll', 'expression' => 'W6' );
$GLOBALS['roll_count'] = 0;
$rolled = ps_pen_paper_physics_program_chain_preview( $initial, array( $first_id => $rolling ), $chain_triggers, array(),
	array( '6' ), null, $chain_symbols, array( 'sum' ) );
$rolled_replay = ps_pen_paper_physics_program_chain_preview( $initial, array( $first_id => $rolling ), $chain_triggers, array(),
	array( '6' ), null, $chain_symbols, array( 'sum' ), $rolled['chain_runs'] );
check_runtime( $rolled === $rolled_replay && 1 === $GLOBALS['roll_count'] && 1 === $rolled['final_state']['actor:mana'],
	'A chained die roll was not replayed without rolling again.' );
$tampered_roll = $rolled['chain_runs']; $tampered_roll[0]['result']['trace'][1]['roll']['total']++;
check_runtime( is_wp_error( ps_pen_paper_physics_program_chain_preview( $initial, array( $first_id => $rolling ), $chain_triggers,
	array(), array( '6' ), null, $chain_symbols, array( 'sum' ), $tampered_roll ) ), 'A tampered chained die roll was accepted.' );

require dirname( __DIR__ ) . '/includes/physics/physics-applicability.php';
require dirname( __DIR__ ) . '/includes/game/table-actions.php';
function ps_pen_paper_get_universe_link( $id ) { return array( 'universe_id' => 1, 'chapter' => '' ); }
function ps_pen_paper_play_round( $id ) { return array( 'source_id' => 2 ); }
function ps_pen_paper_universe_document( $id ) { return $GLOBALS['action_catalog_document']; }
function ps_pen_paper_physics_campaign_document( $campaign, $document ) { return $document; }
function ps_pen_paper_scoped_physics( $id ) { return array( 'selection' => array() ); }

$trigger_id = 'd0000001-0000-4000-8000-000000000001';
$rule_id = 'd0000002-0000-4000-8000-000000000001';
$private_id = 'd0000002-0000-4000-8000-000000000002';
$inactive_id = 'd0000002-0000-4000-8000-000000000003';
$trigger = array( 'name' => 'Zaubern', 'event' => 'game_action', 'tags' => array( 'Zauber' ),
	'property' => '', 'operator' => 'any', 'value' => 0, 'any_tags' => array( 'Feuer', 'Eis', 'Gift' ),
	'exclude_tags' => array( 'Gift' ), 'kind' => 'spell' );
$rule = array( 'name' => 'Zauber', 'player_action' => true, 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => $trigger_id, 'priority' => 'before' ) ) );
$private = $rule; unset( $private['player_action'] );
$GLOBALS['action_catalog_document'] = array( 'physics_triggers' => array( $trigger_id => $trigger ),
	'physics_programs' => array( $rule_id => $rule, $private_id => $private, $inactive_id => $rule ),
	'physics_applicability' => array( $inactive_id => array( 'mode' => 'campaigns', 'chapters' => array() ) ) );
$campaign = (object) array( 'ID' => 3 );
$catalog = ps_pen_paper_table_action_catalog( $campaign );
check_runtime( array( $rule_id ) === array_keys( $catalog ) && array( 'Feuer', 'Eis' ) === $catalog[ $rule_id ]['variants'] &&
	'spell' === $catalog[ $rule_id ]['kind'] && '' === $catalog[ $rule_id ]['issue'],
	'The action catalog exposed private or inactive rules, or offered an excluded variant.' );
$event = ps_pen_paper_physics_program_action_event( array( 'kind' => $catalog[ $rule_id ]['kind'], 'tags' => array( 'Zauber', 'Eis' ) ) );
check_runtime( true === ps_pen_paper_physics_trigger_matches_event( $trigger, $catalog[ $rule_id ]['event_tags'], $event ),
	'A chosen variant did not satisfy its actual physics trigger.' );
$GLOBALS['action_catalog_document']['physics_triggers'][ $trigger_id ]['exclude_tags'][] = 'Zauber';
$catalog = ps_pen_paper_table_action_catalog( $campaign );
check_runtime( '' !== $catalog[ $rule_id ]['issue'], 'Contradictory action conditions were offered without an explanation.' );
$GLOBALS['action_catalog_document']['physics_triggers'][ $trigger_id ]['exclude_tags'] = array( 'Feuer', 'Eis', 'Gift' );
$catalog = ps_pen_paper_table_action_catalog( $campaign );
check_runtime( '' !== $catalog[ $rule_id ]['issue'], 'An action with no possible variant was offered without an explanation.' );

echo "Physics program runtime passed.\n";
