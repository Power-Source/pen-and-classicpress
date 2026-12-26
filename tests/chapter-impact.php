<?php

define( 'ABSPATH', __DIR__ );
require dirname( __DIR__ ) . '/includes/physics/physics-applicability.php';

$document = array(
	'physics_programs' => array(
		'one' => array( 'name' => 'Nebel' ),
		'two' => array( 'name' => 'Gift' ),
		'three' => array( 'name' => 'Wetter' ),
		'four' => array( 'name' => 'Wahl' ),
	),
	'physics_applicability' => array(
		'one' => array( 'mode' => 'chapters', 'chapters' => array( 'a' ) ),
		'two' => array( 'mode' => 'chapters', 'chapters' => array( 'b' ) ),
		'three' => array( 'mode' => 'chapters', 'chapters' => array( 'a', 'b' ) ),
		'four' => array( 'mode' => 'campaigns', 'chapters' => array() ),
	),
);
$check = static function ( $actual, $expected ) {
	if ( $actual !== $expected ) { throw new RuntimeException( 'Chapter impact did not match expected rule changes.' ); }
};
$check( ps_pen_paper_chapter_rule_changes( $document, 'a', 'b' ), array(
	array( 'name' => 'Nebel', 'active' => false ),
	array( 'name' => 'Gift', 'active' => true ),
) );
$check( ps_pen_paper_chapter_rule_changes( $document, '', 'a' ), array(
	array( 'name' => 'Nebel', 'active' => true ),
	array( 'name' => 'Wetter', 'active' => true ),
) );
$check( ps_pen_paper_chapter_rule_changes( $document, 'a', '' ), array(
	array( 'name' => 'Nebel', 'active' => false ),
	array( 'name' => 'Wetter', 'active' => false ),
) );
$check( ps_pen_paper_chapter_rule_changes( $document, 'a', 'a' ), array() );
echo "Chapter rule impact passed.\n";
