<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_universe_time_error() {
	if ( PHP_INT_SIZE < 8 ) {
		return new WP_Error( 'universe_time_unsupported', __( 'Die Universumszeit benötigt eine 64-Bit-PHP-Umgebung.', 'ps-pen-paper' ) );
	}
	return new WP_Error( 'invalid_universe_time', __( 'Die Universumszeit oder ihre Einheiten sind ungültig. Es wurde nichts gespeichert.', 'ps-pen-paper' ) );
}

function ps_pen_paper_valid_universe_time( $clock ) {
	if ( PHP_INT_SIZE < 8 || ! is_array( $clock ) ||
		array( 'version', 'units', 'cycles', 'tick', 'anchor', 'rate', 'phase' ) !== array_keys( $clock ) ||
		1 !== $clock['version'] || ! is_array( $clock['units'] ) ||
		array_values( $clock['units'] ) !== $clock['units'] || ! $clock['units'] || count( $clock['units'] ) > 10 ||
		! is_array( $clock['cycles'] ) || array_values( $clock['cycles'] ) !== $clock['cycles'] || count( $clock['cycles'] ) > 50 ||
		! is_int( $clock['tick'] ) || abs( $clock['tick'] ) > 1000000000000 ||
		! is_int( $clock['anchor'] ) || $clock['anchor'] < 0 ||
		! is_array( $clock['rate'] ) || array( 'numerator', 'denominator' ) !== array_keys( $clock['rate'] ) ||
		! is_int( $clock['rate']['numerator'] ) || $clock['rate']['numerator'] < 0 || $clock['rate']['numerator'] > 1000000 ||
		! is_int( $clock['rate']['denominator'] ) || $clock['rate']['denominator'] < 1 || $clock['rate']['denominator'] > 1000000 ||
		! is_int( $clock['phase'] ) || $clock['phase'] < 0 || $clock['phase'] >= $clock['rate']['denominator'] ) { return false; }
	$names = array(); $scale = 1;
	foreach ( $clock['units'] as $index => $unit ) {
		if ( ! is_array( $unit ) || array( 'name', 'length' ) !== array_keys( $unit ) ||
			! is_string( $unit['name'] ) || '' === trim( $unit['name'] ) ||
			strlen( $unit['name'] ) > 200 || sanitize_text_field( $unit['name'] ) !== $unit['name'] ||
			false !== strpos( $unit['name'], '|' ) || trim( $unit['name'] ) !== $unit['name'] ||
			in_array( $unit['name'], $names, true ) ) { return false; }
		$names[] = $unit['name'];
		if ( $index === count( $clock['units'] ) - 1 ) {
			if ( null !== $unit['length'] ) { return false; }
		} else {
			if ( ! is_int( $unit['length'] ) || $unit['length'] < 1 || $unit['length'] > 1000000 ||
				$scale > intdiv( 1000000000000, $unit['length'] ) ) { return false; }
			$scale *= $unit['length'];
		}
	}
	$cycle_names = array();
	foreach ( $clock['cycles'] as $cycle ) {
		if ( ! is_array( $cycle ) || array( 'name', 'unit', 'length', 'offset' ) !== array_keys( $cycle ) ||
			! is_string( $cycle['name'] ) || '' === trim( $cycle['name'] ) || trim( $cycle['name'] ) !== $cycle['name'] ||
			strlen( $cycle['name'] ) > 200 || sanitize_text_field( $cycle['name'] ) !== $cycle['name'] ||
			false !== strpos( $cycle['name'], '|' ) || in_array( $cycle['name'], $cycle_names, true ) || ! is_string( $cycle['unit'] ) ||
			! in_array( $cycle['unit'], $names, true ) || ! is_int( $cycle['length'] ) ||
			$cycle['length'] < 1 || $cycle['length'] > 1000000 || ! is_int( $cycle['offset'] ) ||
			abs( $cycle['offset'] ) > 1000000 ) { return false; }
		$cycle_names[] = $cycle['name'];
	}
	return true;
}

function ps_pen_paper_universe_time_read( $clock, $now ) {
	if ( ! ps_pen_paper_valid_universe_time( $clock ) || ! is_int( $now ) || $now < $clock['anchor'] ) {
		return ps_pen_paper_universe_time_error();
	}
	$elapsed = $now - $clock['anchor'];
	$numerator = $clock['rate']['numerator'];
	if ( $numerator && $elapsed > intdiv( PHP_INT_MAX - $clock['phase'], $numerator ) ) {
		return ps_pen_paper_universe_time_error();
	}
	$elapsed = $elapsed * $numerator + $clock['phase'];
	$advance = intdiv( $elapsed, $clock['rate']['denominator'] );
	if ( $advance > 1000000000000 - $clock['tick'] ) { return ps_pen_paper_universe_time_error(); }
	$tick = $clock['tick'] + $advance;
	if ( abs( $tick ) > 1000000000000 ) { return ps_pen_paper_universe_time_error(); }
	return array( 'tick' => $tick, 'phase' => $elapsed % $clock['rate']['denominator'] );
}

function ps_pen_paper_universe_time_position( $clock, $tick ) {
	if ( ! ps_pen_paper_valid_universe_time( $clock ) || ! is_int( $tick ) || abs( $tick ) > 1000000000000 ) {
		return ps_pen_paper_universe_time_error();
	}
	$positions = array(); $remaining = $tick; $unit_counts = array(); $scale = 1;
	foreach ( $clock['units'] as $unit ) {
		$count = intdiv( $tick, $scale );
		if ( $tick < 0 && 0 !== $tick % $scale ) { $count--; }
		$unit_counts[ $unit['name'] ] = $count;
		if ( null === $unit['length'] ) {
			$positions[] = $remaining;
		} else {
			$part = $remaining % $unit['length'];
			if ( $part < 0 ) { $part += $unit['length']; }
			$positions[] = $part;
			$remaining = intdiv( $remaining - $part, $unit['length'] );
			$scale *= $unit['length'];
		}
	}
	$cycles = array();
	foreach ( $clock['cycles'] as $cycle ) {
		$position = ( $unit_counts[ $cycle['unit'] ] + $cycle['offset'] ) % $cycle['length'];
		$cycles[ $cycle['name'] ] = $position < 0 ? $position + $cycle['length'] : $position;
	}
	return array( 'units' => $positions, 'cycles' => $cycles );
}

function ps_pen_paper_universe_time_tick( $clock, $positions ) {
	if ( ! ps_pen_paper_valid_universe_time( $clock ) || ! is_array( $positions ) ||
		array_values( $positions ) !== $positions || count( $positions ) !== count( $clock['units'] ) ) {
		return ps_pen_paper_universe_time_error();
	}
	$tick = 0; $scale = 1;
	foreach ( $clock['units'] as $index => $unit ) {
		$value = $positions[ $index ];
		if ( ! is_int( $value ) || ( null !== $unit['length'] && ( $value < 0 || $value >= $unit['length'] ) ) ||
			abs( $value ) > intdiv( 1000000000000 + $scale, $scale ) ) { return ps_pen_paper_universe_time_error(); }
		$tick += $value * $scale;
		if ( null !== $unit['length'] ) { $scale *= $unit['length']; }
	}
	return abs( $tick ) <= 1000000000000 ? $tick : ps_pen_paper_universe_time_error();
}

function ps_pen_paper_prepare_universe_time( $input, $before, $now ) {
	if ( ! is_array( $input ) || array( 'units', 'cycles', 'position', 'numerator', 'denominator' ) !== array_keys( $input ) ||
		! is_int( $now ) || $now < 0 ) { return ps_pen_paper_universe_time_error(); }
	foreach ( $input as $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 20000 ) { return ps_pen_paper_universe_time_error(); }
	}
	if ( ! preg_match( '/^(0|[1-9][0-9]{0,6})$/D', $input['numerator'] ) ||
		! preg_match( '/^[1-9][0-9]{0,6}$/D', $input['denominator'] ) ) { return ps_pen_paper_universe_time_error(); }
	$units = array();
	foreach ( preg_split( '/\r\n|\r|\n/', trim( $input['units'] ) ) as $line ) {
		$parts = array_map( 'trim', explode( '|', $line ) );
		if ( count( $parts ) > 2 || '' === $parts[0] ||
			( isset( $parts[1] ) && ! preg_match( '/^[1-9][0-9]{0,6}$/D', $parts[1] ) ) ) {
			return ps_pen_paper_universe_time_error();
		}
		$units[] = array( 'name' => $parts[0], 'length' => isset( $parts[1] ) ? (int) $parts[1] : null );
	}
	$cycles = array();
	if ( '' !== trim( $input['cycles'] ) ) {
		foreach ( preg_split( '/\r\n|\r|\n/', trim( $input['cycles'] ) ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( 4 !== count( $parts ) || ! preg_match( '/^[1-9][0-9]{0,6}$/D', $parts[2] ) ||
				! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $parts[3] ) ) { return ps_pen_paper_universe_time_error(); }
			$cycles[] = array( 'name' => $parts[0], 'unit' => $parts[1], 'length' => (int) $parts[2], 'offset' => (int) $parts[3] );
		}
	}
	$rate = array( 'numerator' => (int) $input['numerator'], 'denominator' => (int) $input['denominator'] );
	$clock = array( 'version' => 1, 'units' => $units, 'cycles' => $cycles, 'tick' => 0,
		'anchor' => $now, 'rate' => $rate, 'phase' => 0 );
	if ( ! ps_pen_paper_valid_universe_time( $clock ) ) { return ps_pen_paper_universe_time_error(); }
	if ( null !== $before && '' === trim( $input['position'] ) ) {
		$current = ps_pen_paper_universe_time_read( $before, $now );
		if ( is_wp_error( $current ) ) { return $current; }
		$clock['tick'] = $current['tick'];
		if ( $before['rate'] === $rate ) { $clock['phase'] = $current['phase']; }
	}
	if ( '' !== trim( $input['position'] ) ) {
		$positions = array();
		foreach ( explode( '|', $input['position'] ) as $part ) {
			$part = trim( $part );
			if ( ! preg_match( '/^-?(0|[1-9][0-9]{0,12})$/D', $part ) ) { return ps_pen_paper_universe_time_error(); }
			$positions[] = (int) $part;
		}
		$tick = ps_pen_paper_universe_time_tick( $clock, $positions );
		if ( is_wp_error( $tick ) ) { return $tick; }
		$clock['tick'] = $tick; $clock['phase'] = 0;
	}
	return $clock;
}

function ps_pen_paper_save_universe_time( $id, $input, $revision, $epoch ) {
	if ( ! is_int( $id ) || ! is_string( $revision ) || ! is_string( $epoch ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $id ) ) ) {
		return ps_pen_paper_universe_time_error();
	}
	return ps_pen_paper_atomic_event( $id, function () use ( $id, $input, $revision, $epoch ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $id ) ) ||
			ps_pen_paper_scope_epoch( $id ) !== $epoch ) { return ps_pen_paper_universe_time_error(); }
		$before = ps_pen_paper_universe_document( $id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$clock = ps_pen_paper_prepare_universe_time( $input, $before['time'] ?? null, time() );
		if ( is_wp_error( $clock ) ) { return $clock; }
		$after = $before; $after['revision']++; $after['time'] = $clock;
		return ps_pen_paper_write_document_event( $id, $id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}
