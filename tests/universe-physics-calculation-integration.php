<?php
/**
 * Run with WP-CLI.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';

$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$terms = array(
	array( 'operator' => 'add', 'type' => 'dice', 'value' => 'W6' ),
	array( 'operator' => 'add', 'type' => 'variable', 'value' => 'weapon' ),
	array( 'operator' => 'add', 'type' => 'variable', 'value' => 'skill' ),
	array( 'operator' => 'subtract', 'type' => 'variable', 'value' => 'armor' ),
);
$result = ps_pen_paper_universe_physics_calculate( $terms, array( 'weapon' => 3, 'skill' => 2, 'armor' => 4 ), array( '6' ) );
$check( ! is_wp_error( $result ) && 4 === count( $result['steps'] ) &&
	$result['total'] === $result['steps'][0]['roll']['groups'][0]['rolls'][0] + 1 &&
	$result['steps'][3]['total'] === $result['total'], 'Dice and variable calculation lost its trace.' );
$check( is_wp_error( ps_pen_paper_universe_physics_calculate( $terms, array( 'weapon' => 3, 'skill' => 2 ), array( '6' ) ) ), 'Missing variable was accepted.' );
$check( is_wp_error( ps_pen_paper_universe_physics_calculate( $terms, array( 'weapon' => 3, 'skill' => 2, 'armor' => 4 ), array( '20' ) ) ), 'Disallowed die was accepted.' );
$check( is_wp_error( ps_pen_paper_universe_physics_calculate( array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => 1000000 ),
	array( 'operator' => 'add', 'type' => 'constant', 'value' => 1 ),
), array(), array( '6' ) ) ), 'Out-of-bounds intermediate result was accepted.' );
$check( is_wp_error( ps_pen_paper_universe_physics_calculate( array(
	array( 'operator' => 'add', 'type' => 'dice', 'value' => '60W6' ),
	array( 'operator' => 'subtract', 'type' => 'dice', 'value' => '41W6' ),
), array(), array( '6' ) ) ), 'Combined dice limit was not enforced.' );
$check( is_wp_error( ps_pen_paper_universe_physics_calculate( array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => '2' ),
), array(), array( '6' ) ) ), 'Unvalidated input was accepted.' );
$product = ps_pen_paper_universe_physics_calculate( array(
	array( 'operator' => 'add', 'type' => 'used_item', 'value' => 'Stufe' ),
	array( 'operator' => 'multiply', 'type' => 'constant', 'value' => -3 ),
	array( 'operator' => 'add', 'type' => 'constant', 'value' => 1 ),
), array(), array( '6' ), array( 'used_item:Stufe' => 2 ) );
$check( ! is_wp_error( $product ) && -5 === $product['total'] && -6 === $product['steps'][1]['total'], 'Multiplication did not use sequential item-source values.' );
$check( is_wp_error( ps_pen_paper_universe_physics_calculate( array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => 1000000 ),
	array( 'operator' => 'multiply', 'type' => 'constant', 'value' => 2 ),
), array(), array( '6' ) ) ), 'Out-of-bounds product was accepted.' );

foreach ( array(
	array( 5, 2, 'down', 2 ), array( 5, 2, 'up', 3 ), array( 5, 2, 'nearest', 3 ),
	array( -5, 2, 'down', -3 ), array( -5, 2, 'up', -2 ), array( -5, 2, 'nearest', -3 ),
	array( 5, -2, 'down', -3 ), array( -5, -2, 'up', 3 ), array( 4, 2, 'nearest', 2 ),
) as $case ) {
	list( $numerator, $divisor, $rounding, $expected ) = $case;
	$division = ps_pen_paper_universe_physics_calculate( array(
		array( 'operator' => 'add', 'type' => 'constant', 'value' => $numerator ),
		array( 'operator' => 'divide', 'type' => 'constant', 'value' => $divisor, 'rounding' => $rounding ),
	), array(), array( '6' ) );
	$check( ! is_wp_error( $division ) && $expected === $division['total'] && $expected === $division['steps'][1]['total'], 'Division or rounding failed.' );
}
$zero = ps_pen_paper_universe_physics_calculate( array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => 5 ),
	array( 'operator' => 'divide', 'type' => 'variable', 'value' => 'divisor', 'rounding' => 'down' ),
), array( 'divisor' => 0 ), array( '6' ) );
$check( is_wp_error( $zero ) && 'physics_division_by_zero' === $zero->get_error_code(), 'Division by zero did not produce an explicit error.' );
$check( ! ps_pen_paper_physics_valid_term_shape( array( 'operator' => 'divide', 'type' => 'constant', 'value' => 2 ) ) &&
	! ps_pen_paper_physics_valid_term_shape( array( 'operator' => 'divide', 'type' => 'constant', 'value' => 2, 'rounding' => 'other' ) ),
	'Division accepted missing or invalid rounding.' );
$posted = ps_pen_paper_universe_physics_prepare_formula( array( 'name' => 'Division', 'terms' => array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => '5', 'rounding' => 'nearest' ),
	array( 'operator' => 'divide', 'type' => 'constant', 'value' => '2', 'rounding' => 'down' ),
) ) );
$check( ! is_wp_error( $posted ) && ! isset( $posted['terms'][0]['rounding'] ) && 'down' === $posted['terms'][1]['rounding'] &&
	2 === ps_pen_paper_universe_physics_calculate( $posted['terms'], array(), array( '6' ) )['total'], 'Posted division was not preserved.' );
$invalid_input = array( 'name' => 'Division', 'terms' => array(
	array( 'operator' => 'divide', 'type' => 'constant', 'value' => '0', 'rounding' => 'down' ),
) );
$invalid_division = ps_pen_paper_universe_physics_prepare_formula( $invalid_input );
$check( is_wp_error( $invalid_division ) && 'physics_formula[terms][0][value]' === $invalid_division->get_error_data()['field'], 'Zero divisor was not marked at its field.' );

$commented_input = array( 'name' => 'Dokumentiert', 'terms' => array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => '5', 'comment' => "  Wenn x < 5\n<script>nur Text</script>\n" ),
	array( 'operator' => 'add', 'type' => 'constant', 'value' => '' ),
	array( 'operator' => 'subtract', 'type' => 'constant', 'value' => '2', 'comment' => 'Abzug' ),
), 'condition' => array( 'operator' => 'always', 'value' => '0' ), 'effects' => array(
	array( 'role' => 'actor', 'field' => wp_generate_uuid4(), 'operator' => 'add', 'comment' => 'Wirkung' ),
) );
$commented = ps_pen_paper_universe_physics_prepare_formula( $commented_input );
$check( ! is_wp_error( $commented ) && array( 'terms' => array( "  Wenn x < 5\n<script>nur Text</script>\n", 'Abzug' ), 'effects' => array( 'Wirkung' ) ) === $commented['editor_comments'] &&
	3 === ps_pen_paper_universe_physics_calculate( $commented['terms'], array(), array( '6' ) )['total'], 'Comments did not follow nonempty steps or affected calculation.' );
$malformed_comments = $commented; $malformed_comments['editor_comments']['terms'][] = 'Unexpected';
$check( ! ps_pen_paper_universe_physics_valid_formula( $malformed_comments ), 'Misaligned comments were accepted.' );
$malformed_comments = $commented; $malformed_comments['editor_comments']['effects'] = null;
$check( ! ps_pen_paper_universe_physics_valid_formula( $malformed_comments ), 'Malformed comments were accepted.' );
$commented_input['terms'][1]['comment'] = 'Ohne Schritt';
$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $commented_input ) ), 'Comment on an empty step was silently discarded.' );
$commented_input['terms'][1]['comment'] = '';
$commented_input['effects'][0]['field'] = '';
$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $commented_input ) ), 'Comment on an empty effect was silently discarded.' );
$commented_input['effects'][0]['field'] = wp_generate_uuid4();
$commented_input['terms'][0]['comment'] = str_repeat( 'x', 2001 );
$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $commented_input ) ), 'Oversized comment was accepted.' );
$output_input = array( 'name' => 'Ausgabe', 'terms' => array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => '2' ),
), 'output_visibility' => 'group', 'output_text' => '{regel}: {schritt_1} = {ergebnis}' );
$with_output = ps_pen_paper_universe_physics_prepare_formula( $output_input );
$check( ! is_wp_error( $with_output ) && ps_pen_paper_universe_physics_valid_formula( $with_output ), 'Valid output was not retained.' );
foreach ( array( '{schritt_2}', '{wirkung_1_vorher}', '{unbekannt}', '{ergebnis' ) as $bad_placeholder ) {
	$output_input['output_text'] = $bad_placeholder;
	$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $output_input ) ), 'Invalid output placeholder was accepted.' );
}
$output_input['output_text'] = '';
$without_output = ps_pen_paper_universe_physics_prepare_formula( $output_input );
$check( ! is_wp_error( $without_output ) && ! isset( $without_output['output'] ), 'Empty output should not add an output configuration.' );

$global_input = array( 'name' => 'Globaler Entwurf', 'terms' => array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => '1' ),
), 'condition' => array( 'operator' => 'always', 'value' => '0' ), 'effects' => array(
	array( 'role' => 'actor', 'field' => wp_generate_uuid4(), 'operator' => 'add' ),
), 'status' => 'draft', 'global' => 'yes' );
$global_draft = ps_pen_paper_universe_physics_prepare_formula( $global_input );
$check( ! is_wp_error( $global_draft ) && true === $global_draft['global'] && ps_pen_paper_universe_physics_valid_formula( $global_draft ), 'Global draft was not preserved.' );
$global_input['status'] = 'active';
$global_active = ps_pen_paper_universe_physics_prepare_formula( $global_input );
$check( is_wp_error( $global_active ) && 'physics_global_unavailable' === $global_active->get_error_code(), 'Unsupported global activation was not rejected.' );
$forged_global = $global_draft; $forged_global['active'] = true;
$check( ! ps_pen_paper_universe_physics_valid_formula( $forged_global ), 'Unsupported active global formula was accepted.' );
$global_input['global'] = 'no';
$local_active = ps_pen_paper_universe_physics_prepare_formula( $global_input );
$check( ! is_wp_error( $local_active ) && false === $local_active['global'], 'Explicit non-global active formula was rejected.' );
$global_input['global'] = 'invalid';
$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $global_input ) ), 'Invalid global value was accepted.' );
$global_input['global'] = null;
$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $global_input ) ), 'Null global value was silently ignored.' );
$category_input = array( 'name' => 'Kategorie', 'terms' => array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => '1' ),
), 'category' => 'Heilung & Schutz' );
$categorized = ps_pen_paper_universe_physics_prepare_formula( $category_input );
$check( ! is_wp_error( $categorized ) && 'Heilung & Schutz' === $categorized['category'] &&
	ps_pen_paper_universe_physics_valid_formula( $categorized ), 'Rule category was not preserved.' );
$category_input['category'] = str_repeat( 'ä', 41 );
$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $category_input ) ), 'Oversized category was accepted.' );
$category_input['category'] = null;
$check( is_wp_error( ps_pen_paper_universe_physics_prepare_formula( $category_input ) ), 'Invalid category was silently ignored.' );

$bounded_input = array( 'name' => 'Begrenzte Wirkung', 'terms' => array(
	array( 'operator' => 'add', 'type' => 'constant', 'value' => '1' ),
), 'condition' => array( 'operator' => 'always', 'value' => '0' ), 'effects' => array(
	array( 'role' => 'actor', 'field' => wp_generate_uuid4(), 'operator' => 'add', 'minimum' => '0', 'maximum' => '10' ),
) );
$bounded = ps_pen_paper_universe_physics_prepare_formula( $bounded_input );
$check( ! is_wp_error( $bounded ) && array( 'min' => 0, 'max' => 10 ) === ( $bounded['effects'][0]['bounds'] ?? null ),
	'Bounds without optional source fields were silently discarded.' );
$many_formulas = array();
for ( $i = 0; $i < 250; $i++ ) { $many_formulas[ wp_generate_uuid4() ] = $categorized; }
$check( ps_pen_paper_universe_physics_valid_formulas( $many_formulas ), 'More than 50 valid rules were rejected.' );
$many_formulas[ wp_generate_uuid4() ] = array( 'name' => 'Broken', 'terms' => array() );
$check( ! ps_pen_paper_universe_physics_valid_formulas( $many_formulas ), 'An invalid rule in a large collection was accepted.' );

$entry_tag = wp_generate_uuid4();
$input = array( 'name' => 'Einzelner Gegenstand', 'event' => 'item_use', 'tags' => '', 'property' => '', 'operator' => 'any', 'value' => '0',
	'any_tags' => '', 'exclude_tags' => '', 'kind' => '', 'categories' => '', 'entry_tag' => $entry_tag );
$trigger = ps_pen_paper_prepare_physics_trigger( $input );
$formula = array( 'trigger' => 'item_use', 'trigger_definition' => array( 'definition' => $trigger ) );
$check( ! is_wp_error( $trigger ) && $entry_tag === $trigger['entry_tag'] &&
	true === ps_pen_paper_physics_matches_game_event( 'item_use', $formula, array(), array(), null, null, 'supply', array(), $entry_tag ) &&
	false === ps_pen_paper_physics_matches_game_event( 'item_use', $formula, array(), array(), null, null, 'supply', array(), wp_generate_uuid4() ) &&
	is_wp_error( ps_pen_paper_physics_matches_game_event( 'item_use', $formula, array(), array(), null, null, 'supply', array() ) ),
	'Entry identity trigger did not match, reject a different entry, or report a missing legacy identity.' );
$input['entry_tag'] = 'not-a-uuid';
$check( is_wp_error( ps_pen_paper_prepare_physics_trigger( $input ) ), 'Invalid entry tag was accepted.' );

$literal = static function ( $value ) { return array( 'type' => 'literal', 'value' => $value ); };
$source = static function ( $key ) { return array( 'type' => 'source', 'value' => $key ); };
$macro_id = wp_generate_uuid4();
$macro = array( 'version' => 2, 'name' => 'Zusatzwirkung', 'description' => 'Verändert Leben.', 'steps' => array(
	array( 'type' => 'value', 'operand' => $literal( 2 ) ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'add' ),
) );
$program = array( 'version' => 2, 'name' => 'Probe', 'description' => 'Prüft die Reihenfolge.', 'steps' => array(
	array( 'type' => 'value', 'operand' => $source( 'item:poison' ) ),
	array( 'type' => 'condition', 'operator' => 'eq', 'operand' => $literal( true ), 'then' => array(
		array( 'type' => 'value', 'operand' => $source( 'actor:life' ) ),
		array( 'type' => 'math', 'operator' => 'add', 'operand' => $literal( 3 ), 'rounding' => 'nearest' ),
		array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'set' ),
	), 'else' => array() ),
	array( 'type' => 'macro', 'id' => $macro_id ),
	array( 'type' => 'value', 'operand' => $source( 'actor:life' ) ),
	array( 'type' => 'limit', 'min' => null, 'max' => 8 ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'set' ),
) );
$original_state = array( 'actor:life' => 4 );
$preview = ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array( 'item:poison' => true ), $original_state, array( '6' ) );
$check( ! is_wp_error( $preview ) && 8 === $preview['state']['actor:life'] && 8 === $preview['value'] &&
	$original_state === $preview['before'] && array( 'item:poison' => true ) === $preview['facts'] &&
	4 === $original_state['actor:life'] && $preview['macros'][ $macro_id ] === $macro,
	'Program did not combine ordered effects, sources, conditions and a frozen macro without changing input.' );
$variable = static function ( $name ) { return array( 'type' => 'variable', 'value' => $name ); };
$variable_macro_id = wp_generate_uuid4();
$variable_macro = array( 'version' => 2, 'name' => 'Bonus', 'description' => 'Verwendet und aktualisiert eine Variable.', 'steps' => array(
	array( 'type' => 'value', 'operand' => $variable( 'Bonus' ) ),
	array( 'type' => 'math', 'operator' => 'multiply', 'operand' => $literal( 2 ), 'rounding' => 'nearest' ),
	array( 'type' => 'variable', 'name' => 'Bonus' ),
) );
$variable_program = array( 'version' => 2, 'name' => 'Variable', 'description' => 'Übergibt einen Wert an ein Makro.', 'steps' => array(
	array( 'type' => 'value', 'operand' => $literal( 3 ) ),
	array( 'type' => 'variable', 'name' => 'Bonus' ),
	array( 'type' => 'macro', 'id' => $variable_macro_id ),
	array( 'type' => 'value', 'operand' => $variable( 'Bonus' ) ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'add' ),
) );
$variable_preview = ps_pen_paper_physics_program_preview( $variable_program, array( $variable_macro_id => $variable_macro ), array(), $original_state, array( '6' ) );
$check( ! is_wp_error( $variable_preview ) && 10 === $variable_preview['state']['actor:life'] &&
	6 === $variable_preview['value'] && 4 === $original_state['actor:life'],
	'Variables were not shared and updated across a macro call, or changed the input.' );
$variable_replay = ps_pen_paper_physics_program_preview( $variable_program, $variable_preview['macros'], array(), $original_state,
	array( '6' ), null, null, array(), count( $variable_preview['trace'] ) );
$check( $variable_preview === $variable_replay, 'Variable-containing macro did not replay deterministically.' );
$missing_variable = $variable_program; array_shift( $missing_variable['steps'] ); array_shift( $missing_variable['steps'] );
$error = ps_pen_paper_physics_program_preview( $missing_variable, array( $variable_macro_id => $variable_macro ), array(), $original_state, array( '6' ) );
$check( is_wp_error( $error ) && 'root/1/macro/1' === $error->get_error_data()['path'],
	'An unset variable was accepted or not located inside its macro.' );
$empty_variable = $variable_program; $empty_variable['steps'] = array( array( 'type' => 'variable', 'name' => 'Bonus' ) );
$check( is_wp_error( ps_pen_paper_physics_program_preview( $empty_variable, array(), array(), array(), array( '6' ) ) ),
	'Saving a variable without a current value was accepted.' );
$macro['steps'][0]['operand']['value'] = 3;
$later = ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array( 'item:poison' => false ), $original_state, array( '6' ) );
$check( ! is_wp_error( $later ) && 7 === $later['state']['actor:life'] &&
	2 === $preview['macros'][ $macro_id ]['steps'][0]['operand']['value'] && 3 === $later['macros'][ $macro_id ]['steps'][0]['operand']['value'],
	'Future previews did not resolve live macros or changed a prior snapshot.' );
$check( is_wp_error( ps_pen_paper_physics_program_preview( $program, array(), array( 'item:poison' => true ), $original_state, array( '6' ) ) ),
	'Missing macro was accepted.' );
$macro['steps'][] = array( 'type' => 'macro', 'id' => $macro_id );
$check( is_wp_error( ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array( 'item:poison' => true ), $original_state, array( '6' ) ) ),
	'Recursive macro was accepted.' );
array_pop( $macro['steps'] );
$root_id = wp_generate_uuid4();
$macro['steps'][] = array( 'type' => 'macro', 'id' => $root_id );
$old_root = $program; $old_root['steps'] = array();
$check( is_wp_error( ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro, $root_id => $old_root ),
	array( 'item:poison' => true ), $original_state, array( '6' ), $root_id ) ),
	'Cycle through a changed root was accepted using its stale saved version.' );
array_pop( $macro['steps'] );
$error = ps_pen_paper_physics_program_preview( $program, array( $macro_id => $macro ), array(), $original_state, array( '6' ) );
$check( is_wp_error( $error ) && 'root/1' === $error->get_error_data()['path'], 'Missing source was accepted or not located.' );
$division = array( 'version' => 2, 'name' => 'Division', 'description' => 'Null prüfen.', 'steps' => array(
	array( 'type' => 'value', 'operand' => $literal( 4 ) ),
	array( 'type' => 'math', 'operator' => 'divide', 'operand' => $literal( 0 ), 'rounding' => 'nearest' ),
) );
$error = ps_pen_paper_physics_program_preview( $division, array(), array(), array(), array( '6' ) );
$check( is_wp_error( $error ) && 'physics_division_by_zero' === $error->get_error_code() &&
	'root/2' === $error->get_error_data()['path'], 'Program division error did not identify its step.' );
$roll = array( 'version' => 2, 'name' => 'Wurf', 'description' => 'Würfelt einmal.', 'steps' => array(
	array( 'type' => 'roll', 'expression' => 'W6' ),
) );
$rolled = ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ) );
$check( ! is_wp_error( $rolled ) && $rolled['value'] === $rolled['trace'][0]['roll']['total'] &&
	is_wp_error( ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '20' ) ) ),
	'Program dice were not recorded or respected the available dice.' );
$replayed = ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null, array( $rolled['trace'][0]['roll'] ) );
$check( $rolled === $replayed, 'Replay did not retain the original dice and result.' );
$check( is_wp_error( ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null,
	null, null, null, null, array( 'pool' ) ) ) &&
	is_wp_error( ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null,
	array( $rolled['trace'][0]['roll'] ), null, null, null, array( 'pool' ) ) ),
	'An implicit sum bypassed the dice mechanic settings in a new preview or execution replay.' );
$check( $rolled === ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null,
	array( $rolled['trace'][0]['roll'] ), null, null, null, array( 'pool' ), true ) &&
	is_wp_error( ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null,
	null, null, null, null, array( 'pool' ), true ) ),
	'Historical implicit sums could not be replayed safely.' );
$multi_roll = $roll;
$multi_roll['steps'] = array(
	array( 'type' => 'value', 'operand' => $literal( 1 ) ),
	array( 'type' => 'roll', 'expression' => 'W6' ),
	array( 'type' => 'math', 'operator' => 'add', 'operand' => $literal( 2 ), 'rounding' => 'nearest' ),
	array( 'type' => 'roll', 'expression' => 'W6' ),
);
$multi_rolled = ps_pen_paper_physics_program_preview( $multi_roll, array(), array(), array(), array( '6' ) );
$rolls = array( $multi_rolled['trace'][1]['roll'], $multi_rolled['trace'][3]['roll'] );
$check( ! is_wp_error( $multi_rolled ) &&
	$multi_rolled === ps_pen_paper_physics_program_preview( $multi_roll, array(), array(), array(), array( '6' ), null, null, $rolls ),
	'Replay rejected multiple rolls or intervening non-roll steps.' );
$empty = $roll; $empty['steps'] = array();
$check( is_wp_error( ps_pen_paper_physics_program_preview( $empty, array(), array(), array(), array( '6' ), null, null, $rolls ) ),
	'Replay accepted surplus rolls in an empty program.' );
$bad_roll = $rolled['trace'][0]['roll']; $bad_roll['total']++;
$check( is_wp_error( ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null, array( $bad_roll ) ) ) &&
	is_wp_error( ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null, array() ) ) &&
	is_wp_error( ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null,
		array( $rolled['trace'][0]['roll'], $rolled['trace'][0]['roll'] ) ) ), 'Replay accepted malformed, missing or surplus rolls.' );
$bad_roll = $rolled['trace'][0]['roll']; $bad_roll['unexpected'] = true;
$check( is_wp_error( ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, null, array( $bad_roll ) ) ),
	'Replay accepted an unexpected roll field.' );
$mechanic_program = $roll;
$mechanic_roll = array( 'expression' => '4W6', 'modifier' => 0, 'total' => 15,
	'groups' => array( array( 'sides' => 6, 'rolls' => array( 1, 3, 5, 6 ) ) ) );
foreach ( array( 'pool' => 2, 'highest' => 6, 'lowest' => 1 ) as $mechanic => $expected ) {
	$mechanic_program['steps'] = array( array( 'type' => 'roll', 'expression' => '4W6', 'mechanic' => $mechanic, 'threshold' => 'pool' === $mechanic ? 5 : null ) );
	$result = ps_pen_paper_physics_program_preview( $mechanic_program, array(), array(), array(), array( '6' ), null, null,
		array( $mechanic_roll ), null, null, null, array( $mechanic ) );
	$check( ! is_wp_error( $result ) && $expected === $result['value'] && $mechanic_roll === $result['trace'][0]['roll'],
		'The selected dice mechanic or replay did not use the original dice.' );
	$check( is_wp_error( ps_pen_paper_physics_program_preview( $mechanic_program, array(), array(), array(), array( '6' ), null, null,
		array( $mechanic_roll ), null, null, null, array( 'sum' ) ) ), 'A disallowed dice mechanic was accepted.' );
}
$mechanic_program['steps'][0] = array( 'type' => 'roll', 'expression' => '4W6', 'mechanic' => 'pool', 'threshold' => 5 );
$tampered_roll = $mechanic_roll; $tampered_roll['groups'][0]['rolls'][0] = 7;
$check( is_wp_error( ps_pen_paper_physics_program_preview( $mechanic_program, array(), array(), array(), array( '6' ), null, null,
	array( $tampered_roll ), null, null, null, array( 'pool' ) ) ), 'Tampered pool dice were accepted.' );
foreach ( array(
	array( 'type' => 'roll', 'expression' => '4W6', 'mechanic' => 'pool', 'threshold' => 7 ),
	array( 'type' => 'roll', 'expression' => '4W6 + 1', 'mechanic' => 'pool', 'threshold' => 5 ),
	array( 'type' => 'roll', 'expression' => 'W6 + W6', 'mechanic' => 'highest', 'threshold' => null ),
	array( 'type' => 'roll', 'expression' => 'W6', 'mechanic' => null, 'threshold' => null ),
) as $invalid_step ) {
	$mechanic_program['steps'] = array( $invalid_step );
	$check( ! ps_pen_paper_physics_program_valid( $mechanic_program ), 'An invalid dice mechanic configuration was accepted.' );
}
$invalid_program = $program;
$invalid_program['steps'][1]['then'][0]['operand']['value'] = '';
$error = ps_pen_paper_physics_program_validation_error( $invalid_program );
$check( is_wp_error( $error ) && 'root/2/then/1' === $error->get_error_data()['path'],
	'Invalid nested block was not located.' );
$error = ps_pen_paper_physics_program_preview( $roll, array(), array(), array(), array( '6' ), null, microtime( true ) - 1 );
$check( is_wp_error( $error ), 'Expired preview resource budget was ignored.' );

$triggers = ps_pen_paper_physics_trigger_defaults();
$item_trigger = 'a10a0001-0000-4000-8000-000000000001';
$global_id = '00000000-0000-4000-8000-000000000001';
$second_id = '00000000-0000-4000-8000-000000000002';
$event = array( 'event' => 'item_use', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
	'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null );
$global = array( 'version' => 2, 'name' => 'Globale Heilung', 'description' => 'Wirkt vor der Aktion.', 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => $item_trigger, 'priority' => 'before' ),
	array( 'type' => 'value', 'operand' => $literal( 2 ) ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'add' ),
) );
$local = array( 'version' => 2, 'name' => 'Aktion', 'description' => 'Verändert Leben.', 'steps' => array(
	array( 'type' => 'value', 'operand' => $literal( 3 ) ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'add' ),
) );
$simulate = static function ( $program, $programs, $event, $triggers ) {
	return ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, ps_pen_paper_physics_event_tag_defaults(),
		$event, array(), array( 'actor:life' => 4 ), array( '6' ), null, INF );
};
$global_preview = $simulate( $local, array( $global_id => $global ), $event, $triggers );
$check( ! is_wp_error( $global_preview ) && 9 === $global_preview['result']['state']['actor:life'] &&
	6 === $global_preview['global_runs'][0]['result']['state']['actor:life'] &&
	$global_preview['global_runs'][0]['trigger'] === $triggers[ $item_trigger ], 'Matching global rule did not run before the local rule.' );
$rolled_global = $global; $rolled_global['steps'][1] = array( 'type' => 'roll', 'expression' => 'W6' );
$rolled_local = $local; $rolled_local['steps'][0] = array( 'type' => 'roll', 'expression' => 'W6' );
$catalog = array( $global_id => $rolled_global );
$recorded = $simulate( $rolled_local, $catalog, $event, $triggers );
$replay_event = static function ( $saved, $catalog, $triggers ) use ( $rolled_local, $event ) {
	return ps_pen_paper_physics_program_event_replay( $rolled_local, $catalog, $triggers, ps_pen_paper_physics_event_tag_defaults(),
		$event, array(), array( 'actor:life' => 4 ), array( '6' ), null, $saved, INF );
};
$check( ! is_wp_error( $recorded ) && $recorded === $replay_event( $recorded, $catalog, $triggers ),
	'The global and local dice could not be replayed deterministically.' );
$pool_global = $rolled_global;
$pool_global['steps'][1] = array( 'type' => 'roll', 'expression' => '4W6', 'mechanic' => 'pool', 'threshold' => 5 );
$pool_catalog = array( $global_id => $pool_global );
$pool_sequence = ps_pen_paper_physics_program_event_preview( $local, $pool_catalog, $triggers, ps_pen_paper_physics_event_tag_defaults(),
	$event, array(), array( 'actor:life' => 4 ), array( '6' ), null, INF, null, array( 'pool' ) );
$check( ! is_wp_error( $pool_sequence ) && $pool_sequence === ps_pen_paper_physics_program_event_replay( $local, $pool_catalog,
	$triggers, ps_pen_paper_physics_event_tag_defaults(), $event, array(), array( 'actor:life' => 4 ), array( '6' ),
	null, $pool_sequence, INF, array( 'pool' ) ), 'A global pool roll could not be replayed.' );
$pool_tampered = $pool_sequence; $pool_tampered['global_runs'][0]['result']['trace'][1]['value']++;
$check( is_wp_error( ps_pen_paper_physics_program_event_replay( $local, $pool_catalog, $triggers,
	ps_pen_paper_physics_event_tag_defaults(), $event, array(), array( 'actor:life' => 4 ), array( '6' ),
	null, $pool_tampered, INF, array( 'pool' ) ) ), 'A changed global pool result was accepted.' );
$check( is_wp_error( ps_pen_paper_physics_program_event_preview( $local, $pool_catalog, $triggers,
	ps_pen_paper_physics_event_tag_defaults(), $event, array(), array( 'actor:life' => 4 ), array( '6' ),
	null, INF, null, array( 'sum' ) ) ), 'An unapproved global dice mechanic was accepted.' );
$tampered = $recorded; $tampered['global_runs'][0]['result']['trace'][1]['roll']['total']++;
$check( is_wp_error( $replay_event( $tampered, $catalog, $triggers ) ), 'An altered global roll was accepted.' );
$tampered = $recorded; $tampered['result']['trace'][0]['roll']['total']++;
$check( is_wp_error( $replay_event( $tampered, $catalog, $triggers ) ), 'An altered local roll was accepted.' );
$tampered = $recorded; $tampered['global_runs'] = array();
$check( is_wp_error( $replay_event( $tampered, $catalog, $triggers ) ), 'An omitted matching global rule was accepted.' );
$tampered = $recorded; array_pop( $tampered['global_runs'][0]['result']['trace'] );
$check( is_wp_error( $replay_event( $tampered, $catalog, $triggers ) ), 'A truncated global trace was accepted.' );
$changed_catalog = $catalog; $changed_catalog[ $global_id ]['steps'][1] = array( 'type' => 'value', 'operand' => $literal( 1 ) );
$check( is_wp_error( $replay_event( $recorded, $changed_catalog, $triggers ) ) &&
	$recorded === $replay_event( $recorded, $catalog, $triggers ), 'Replay failed to preserve the frozen global catalog.' );
$unmatched = $event; $unmatched['event'] = 'npc_decision'; $unmatched['reaction_total'] = 1; $unmatched['success'] = true;
$result = $simulate( $local, array( $global_id => $global ), $unmatched, $triggers );
$check( ! is_wp_error( $result ) && array() === $result['global_runs'] && 7 === $result['result']['state']['actor:life'],
	'An unmatched global rule was run.' );
$triggers[ $item_trigger ]['tags'] = array( 'Gift' );
$result = $simulate( $local, array( $global_id => $global ), $event, $triggers );
$check( ! is_wp_error( $result ) && array() === $result['global_runs'], 'Global trigger tags were ignored.' );
$event['tags'] = array( 'Gift' );
$result = $simulate( $local, array( $global_id => $global ), $event, $triggers );
$check( ! is_wp_error( $result ) && 9 === $result['result']['state']['actor:life'], 'Matching trigger tags did not activate the global rule.' );
$property_triggers = $triggers;
$property_triggers[ $item_trigger ]['property'] = 'Stärke';
$property_triggers[ $item_trigger ]['operator'] = 'gte';
$property_triggers[ $item_trigger ]['value'] = 3;
$check( is_wp_error( $simulate( $local, array( $global_id => $global ), $event, $property_triggers ) ),
	'Missing trigger property was silently treated as a non-match.' );
$property_event = $event; $property_event['properties'] = array( 'Stärke' => '3' );
$result = $simulate( $local, array( $global_id => $global ), $property_event, $property_triggers );
$check( ! is_wp_error( $result ) && 9 === $result['result']['state']['actor:life'], 'Global trigger property was not evaluated.' );
$changed_global = $global; $changed_global['steps'][1]['operand']['value'] = 4;
$result = $simulate( $local, array( $global_id => $changed_global ), $event, $triggers );
$check( ! is_wp_error( $result ) && 11 === $result['result']['state']['actor:life'] &&
	9 === $global_preview['result']['state']['actor:life'], 'Future simulation did not use the updated global rule or altered a previous snapshot.' );
$global['steps'][0]['priority'] = 'protect';
$error = $simulate( $local, array( $global_id => $global ), $event, $triggers );
$check( is_wp_error( $error ) && false !== strpos( $error->get_error_message(), 'Globale Heilung' ), 'Protected global value did not report a conflict.' );
$other = $global; $other['name'] = 'Zweite Regel'; $other['steps'][0]['priority'] = 'before';
$error = $simulate( $local, array( $second_id => $other, $global_id => $global ), $event, $triggers );
$check( is_wp_error( $error ) && false !== strpos( $error->get_error_message(), 'Zweite Regel' ), 'Global rules did not conflict in deterministic order.' );
$global['steps'][0]['enabled'] = false;
$result = $simulate( $local, array( $global_id => $global ), $event, $triggers );
$check( ! is_wp_error( $result ) && array() === $result['global_runs'], 'Disabled global rule was executed.' );
$global['steps'][0]['enabled'] = true;
$global['steps'][0]['trigger'] = wp_generate_uuid4();
$check( is_wp_error( $simulate( $local, array( $global_id => $global ), $event, $triggers ) ), 'Missing global trigger was ignored.' );
$global['steps'][0]['trigger'] = $item_trigger;
$nested = $local; $nested['steps'][] = array( 'type' => 'condition', 'operator' => 'eq', 'operand' => $literal( 1 ),
	'then' => array( $global['steps'][0] ), 'else' => array() );
$duplicate = $global; $duplicate['steps'][] = $global['steps'][0];
$check( ! ps_pen_paper_physics_program_valid( $nested ) && ! ps_pen_paper_physics_program_valid( $duplicate ),
	'Nested or duplicate global parameters were accepted.' );
$local_id = '00000000-0000-4000-8000-000000000003';
$dependent_global = $global; $dependent_global['steps'][] = array( 'type' => 'macro', 'id' => $local_id );
$cyclic_local = $local; $cyclic_local['steps'][] = array( 'type' => 'macro', 'id' => $global_id );
$check( is_wp_error( ps_pen_paper_physics_program_event_preview( $cyclic_local, array( $global_id => $dependent_global, $local_id => $local ),
	$triggers, ps_pen_paper_physics_event_tag_defaults(), $event, array(), array( 'actor:life' => 4 ), array( '6' ), $local_id, INF ) ),
	'The unsaved local program was not used to detect a global macro cycle.' );
$global['steps'][0]['priority'] = 'before';
$global['steps'][] = array( 'type' => 'roll', 'expression' => '60W6' );
$local['steps'][] = array( 'type' => 'roll', 'expression' => '41W6' );
$check( is_wp_error( $simulate( $local, array( $global_id => $global ), $event, $triggers ) ), 'The combined global and local dice limit was ignored.' );
$invalid_event = $event; $invalid_event['properties'] = 'invalid';
$check( is_wp_error( $simulate( $local, array(), $invalid_event, $triggers ) ), 'An invalid event context was accepted.' );
$check( 2 === $global_preview['global_runs'][0]['result']['program']['steps'][1]['operand']['value'],
	'A later change altered an earlier global snapshot.' );

$event_program = array( 'version' => 2, 'name' => 'Ereigniswert', 'description' => 'Liest die verwendete Eigenschaft.', 'steps' => array(
	array( 'type' => 'event', 'source' => 'property', 'key' => 'Stärke' ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'add' ),
) );
$item_event = array( 'event' => 'item_use', 'tags' => array( 'Gift' ), 'properties' => array( 'Stärke' => '3' ),
	'reaction_total' => null, 'success' => null, 'kind' => 'supply', 'categories' => array( 'Trank' ), 'entry_tag' => null );
$event_tags = ps_pen_paper_physics_event_tag_defaults();
$event_result = ps_pen_paper_physics_program_event_preview( $event_program, array(), $triggers, $event_tags, $item_event,
	array(), array( 'actor:life' => 4 ), array( '6' ), null, INF );
$check( ! is_wp_error( $event_result ) && 7 === $event_result['result']['state']['actor:life'] &&
	3 === $event_result['result']['trace'][0]['value'], 'Item property was not resolved as an event value.' );
$check( $event_result === ps_pen_paper_physics_program_event_replay( $event_program, array(), $triggers, $event_tags, $item_event,
	array(), array( 'actor:life' => 4 ), array( '6' ), null, $event_result, INF ), 'Item event values were not replayed.' );
$changed_event = $item_event; $changed_event['properties']['Stärke'] = '4';
$check( is_wp_error( ps_pen_paper_physics_program_event_replay( $event_program, array(), $triggers, $event_tags, $changed_event,
	array(), array( 'actor:life' => 4 ), array( '6' ), null, $event_result, INF ) ), 'Changed event property was accepted during replay.' );
$missing_event = $item_event; $missing_event['properties'] = array();
$missing = ps_pen_paper_physics_program_event_preview( $event_program, array(), $triggers, $event_tags, $missing_event,
	array(), array( 'actor:life' => 4 ), array( '6' ), null, INF );
$check( is_wp_error( $missing ) && 'root/1' === $missing->get_error_data()['path'] &&
	is_wp_error( ps_pen_paper_physics_program_preview( $event_program, array(), array(), array( 'actor:life' => 4 ), array( '6' ) ) ),
	'An absent event or property did not report the failing block.' );
$invalid_event_program = $event_program; $invalid_event_program['steps'][0]['key'] = '';
$check( ! ps_pen_paper_physics_program_valid( $invalid_event_program ), 'Empty event property key was accepted.' );
$npc_event = array( 'event' => 'npc_decision', 'tags' => array(), 'properties' => array(), 'reaction_total' => 8,
	'success' => false, 'kind' => 'human', 'categories' => array( 'Wache' ), 'entry_tag' => null );
$npc_program = array( 'version' => 2, 'name' => 'NPC-Reaktion', 'description' => 'Liest Ereigniswerte.', 'steps' => array(
	array( 'type' => 'event', 'source' => 'tag', 'key' => 'Misserfolg' ),
	array( 'type' => 'condition', 'operator' => 'eq', 'operand' => $literal( true ), 'then' => array(
		array( 'type' => 'event', 'source' => 'npc_total', 'key' => '' ),
	), 'else' => array() ),
) );
$npc_result = ps_pen_paper_physics_program_event_preview( $npc_program, array(), $triggers, $event_tags, $npc_event,
	array(), array(), array( '6' ), null, INF );
$check( ! is_wp_error( $npc_result ) && 8 === $npc_result['result']['value'] &&
	true === $npc_result['result']['trace'][0]['value'], 'NPC outcome tags or total were not available to the engine.' );
$npc_program['steps'][0] = array( 'type' => 'event', 'source' => 'npc_success', 'key' => '' );
$npc_program['steps'] = array( $npc_program['steps'][0] );
$npc_result = ps_pen_paper_physics_program_event_preview( $npc_program, array(), $triggers, $event_tags, $npc_event,
	array(), array(), array( '6' ), null, INF );
$check( ! is_wp_error( $npc_result ) && false === $npc_result['result']['value'], 'NPC failure was not represented as false.' );

WP_CLI::success( 'Universe physics calculation validates terms, resolves values and records dice and steps without changing game state.' );
