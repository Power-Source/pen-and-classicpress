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

WP_CLI::success( 'Universe physics calculation validates terms, resolves values and records dice and steps without changing game state.' );
