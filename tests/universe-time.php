<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	public $code;
	public function __construct( $code, $message = '' ) { $this->code = $code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function sanitize_text_field( $value ) { return $value; }
function ps_pen_paper_get_universe( $id ) { return (object) array( 'ID' => $id ); }
function ps_pen_paper_can_manage_universe( $universe ) { return empty( $GLOBALS['forbidden'] ); }
function ps_pen_paper_scope_epoch( $id ) { return $GLOBALS['epoch']; }
function ps_pen_paper_universe_document( $id ) { return $GLOBALS['document']; }
function ps_pen_paper_write_document_event( $scope, $id, $key, $before, $after, $event, $publish ) {
	if ( $before !== $GLOBALS['document'] ) { return new WP_Error( 'conflict' ); }
	$GLOBALS['document'] = $after;
	return 1;
}
function ps_pen_paper_atomic_event( $id, $callback ) {
	$before = $GLOBALS['document'];
	$result = $callback();
	if ( is_wp_error( $result ) || ! empty( $GLOBALS['fail_commit'] ) ) {
		$GLOBALS['document'] = $before;
		return is_wp_error( $result ) ? $result : new WP_Error( 'commit_failed' );
	}
	return true;
}
require dirname( __DIR__ ) . '/includes/universe/universe-time.php';

function check_time( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}

$input = array( 'units' => "Stunde | 24\nTag | 30\nMonat | 12\nJahr", 'cycles' => 'Mond | Tag | 28 | 3',
	'position' => '0 | 0 | 0 | 1', 'numerator' => '0', 'denominator' => '1' );
$clock = ps_pen_paper_prepare_universe_time( $input, null, 100 );
check_time( is_array( $clock ) && 8640 === $clock['tick'], 'A custom year was not converted to base units.' );
$position = ps_pen_paper_universe_time_position( $clock, $clock['tick'] );
check_time( array( 0, 0, 0, 1 ) === $position['units'] && 27 === $position['cycles']['Mond'], 'Calendar units or the independent cycle were incorrect.' );
$sources = ps_pen_paper_universe_time_sources( $clock );
$year_key = $sources[3]['key']; $cycle_key = $sources[4]['key'];
$keys = array( $year_key, $cycle_key ); sort( $keys, SORT_STRING );
$snapshot = array( 'clock' => $clock, 'at' => 100, 'keys' => $keys );
$facts = ps_pen_paper_universe_time_facts( $snapshot );
check_time( is_array( $facts ) && 1 === $facts[ $year_key ] && 27 === $facts[ $cycle_key ], 'Time sources did not expose unit and cycle positions.' );
$day_count_key = 'universe:time:unit_count:' . hash( 'sha256', 'Tag' );
$cycle_count_key = 'universe:time:cycle_count:' . hash( 'sha256', 'Mond' );
$count_keys = array( $day_count_key, $cycle_count_key ); sort( $count_keys, SORT_STRING );
$count_snapshot = array( 'clock' => $clock, 'at' => 100, 'keys' => $count_keys );
$facts = ps_pen_paper_universe_time_facts( $count_snapshot );
check_time( 360 === $facts[ $day_count_key ] && 12 === $facts[ $cycle_count_key ],
	'Elapsed units and completed cycles were not derived from the configured calendar.' );
$count_snapshot['clock']['tick'] = 8640 + 3 * 28 * 24;
$later = ps_pen_paper_universe_time_facts( $count_snapshot );
check_time( 3 === $later[ $cycle_count_key ] - $facts[ $cycle_count_key ],
	'Three complete cycles did not advance the cycle count by three.' );
$count_snapshot['clock']['tick'] = -96;
$facts = ps_pen_paper_universe_time_facts( $count_snapshot );
check_time( -4 === $facts[ $day_count_key ] && -1 === $facts[ $cycle_count_key ],
	'Negative unit and cycle counts did not round down across the time origin.' );
$count_snapshot['clock']['tick'] = -72;
$facts = ps_pen_paper_universe_time_facts( $count_snapshot );
check_time( -3 === $facts[ $day_count_key ] && 0 === $facts[ $cycle_count_key ],
	'The cycle offset was not included at a negative-time boundary.' );
$count_snapshot['clock']['tick'] = 1000000000000;
check_time( is_wp_error( ps_pen_paper_universe_time_facts( $count_snapshot ) ),
	'An elapsed count outside the physics scalar range was accepted.' );
$invalid_snapshot = $snapshot; $invalid_snapshot['keys'][] = $year_key;
check_time( is_wp_error( ps_pen_paper_universe_time_facts( $invalid_snapshot ) ), 'Duplicate time sources were accepted.' );
$invalid_snapshot = $snapshot; $invalid_snapshot['keys'] = array( 'universe:time:cycle:unknown' );
check_time( is_wp_error( ps_pen_paper_universe_time_facts( $invalid_snapshot ) ), 'An unknown time source was accepted.' );
$invalid_snapshot = $snapshot; $invalid_snapshot['clock']['tick'] = 1000000000000;
check_time( is_wp_error( ps_pen_paper_universe_time_facts( $invalid_snapshot ) ), 'An out-of-range time source was accepted.' );
foreach ( array( -1000000000000, -8650, -1, 0, 1, 1000000000000 ) as $tick ) {
	$parts = ps_pen_paper_universe_time_position( $clock, $tick );
	check_time( ! is_wp_error( $parts ) && $tick === ps_pen_paper_universe_time_tick( $clock, $parts['units'] ),
		'A signed calendar position failed to round-trip.' );
}
check_time( is_wp_error( ps_pen_paper_universe_time_tick( $clock, array( 24, 0, 0, 1 ) ) ), 'An invalid unit position was accepted.' );
$input['position'] = ''; $input['numerator'] = '1'; $input['denominator'] = '3';
$clock = ps_pen_paper_prepare_universe_time( $input, $clock, 100 );
check_time( array( 'tick' => 8641, 'phase' => 1 ) === ps_pen_paper_universe_time_read( $clock, 104 ), 'The real-time rate lost its remainder.' );
$clock = ps_pen_paper_prepare_universe_time( $input, $clock, 104 );
check_time( array( 'tick' => 8642, 'phase' => 0 ) === ps_pen_paper_universe_time_read( $clock, 106 ), 'Saving the clock lost its fractional progress.' );
check_time( is_wp_error( ps_pen_paper_universe_time_read( $clock, 103 ) ), 'A backwards server clock was accepted.' );
$input['position'] = '0 | 0 | 0 | -1';
$clock = ps_pen_paper_prepare_universe_time( $input, $clock, 106 );
check_time( -8640 === $clock['tick'] && 0 === $clock['phase'], 'Manual time setting did not reset the clock anchor.' );
$invalid = $input; $invalid['units'] = "Tag | 24\nTag";
check_time( is_wp_error( ps_pen_paper_prepare_universe_time( $invalid, null, 100 ) ), 'Duplicate unit names were accepted.' );
$invalid = $input; $invalid['cycles'] = 'Mond | Unbekannt | 28 | 0';
check_time( is_wp_error( ps_pen_paper_prepare_universe_time( $invalid, null, 100 ) ), 'A cycle with an unknown unit was accepted.' );
$invalid = $input; $invalid['position'] = '0 | 30 | 0 | 1';
check_time( is_wp_error( ps_pen_paper_prepare_universe_time( $invalid, null, 100 ) ), 'A nonexistent date was accepted.' );
$clock['tick'] = 1000000000000; $clock['rate'] = array( 'numerator' => 1, 'denominator' => 1 ); $clock['anchor'] = 0;
check_time( is_wp_error( ps_pen_paper_universe_time_read( $clock, PHP_INT_MAX ) ), 'An overflowing clock was accepted.' );
check_time( is_array( ps_pen_paper_prepare_universe_time( $input, $clock, 100 ) ), 'An overflowing clock could not be manually reset.' );

$GLOBALS['document'] = array( 'revision' => 1, 'name' => 'Welt', 'description' => '' );
$GLOBALS['epoch'] = 'epoch';
$saved = ps_pen_paper_save_universe_time( 1, $input, '1', 'epoch' );
check_time( true === $saved && 2 === $GLOBALS['document']['revision'] && -8640 === $GLOBALS['document']['time']['tick'], 'The clock was not saved.' );
$before = $GLOBALS['document'];
check_time( is_wp_error( ps_pen_paper_save_universe_time( 1, $input, '1', 'epoch' ) ) && $before === $GLOBALS['document'], 'A stale clock save changed the universe.' );
check_time( is_wp_error( ps_pen_paper_save_universe_time( 1, $input, '2', 'old' ) ) && $before === $GLOBALS['document'], 'A restored universe accepted stale clock input.' );
$GLOBALS['fail_commit'] = true;
check_time( is_wp_error( ps_pen_paper_save_universe_time( 1, $input, '2', 'epoch' ) ) && $before === $GLOBALS['document'], 'A failed commit retained a clock change.' );
echo "Universe time tests passed.\n";
