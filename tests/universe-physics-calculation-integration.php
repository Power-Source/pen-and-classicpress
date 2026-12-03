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

WP_CLI::success( 'Universe physics calculation validates terms, resolves values and records dice and steps without changing game state.' );
