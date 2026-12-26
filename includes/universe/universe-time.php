<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_universe_time_error() {
	if ( PHP_INT_SIZE < 8 ) {
		return new WP_Error( 'universe_time_unsupported', __( 'Die Universumszeit benötigt eine 64-Bit-PHP-Umgebung.', 'ps-pen-paper' ) );
	}
	return new WP_Error( 'invalid_universe_time', __( 'Die Universumszeit oder ihre Einheiten sind ungültig. Es wurde nichts gespeichert.', 'ps-pen-paper' ) );
}

function ps_pen_paper_valid_physics_schedules( $schedules, $programs ) {
	if ( ! is_array( $schedules ) || ! is_array( $programs ) || count( $schedules ) > 1000 ) { return false; }
	foreach ( $schedules as $id => $schedule ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! isset( $programs[ $id ] ) || ! is_array( $schedule ) ||
			array( 'start', 'interval', 'count', 'next', 'actor', 'target' ) !== array_keys( $schedule ) ||
			! is_int( $schedule['start'] ) || abs( $schedule['start'] ) > 1000000000000 ||
			! is_int( $schedule['interval'] ) || $schedule['interval'] < 0 || $schedule['interval'] > 1000000000000 ||
			! is_int( $schedule['count'] ) || $schedule['count'] < 1 || $schedule['count'] > 1000 ||
			( 1 === $schedule['count'] ? 0 !== $schedule['interval'] : 0 === $schedule['interval'] ) ||
			$schedule['start'] + ( $schedule['count'] - 1 ) * $schedule['interval'] > 1000000000000 ||
			! is_int( $schedule['next'] ) || $schedule['next'] < 0 || $schedule['next'] > $schedule['count'] ||
			! is_int( $schedule['actor'] ) || $schedule['actor'] < 0 ||
			! is_int( $schedule['target'] ) || $schedule['target'] < 0 ||
			( $schedule['actor'] && $schedule['actor'] === $schedule['target'] ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_physics_schedule_next( $schedule, $tick ) {
	if ( $tick < $schedule['start'] ) { return 0; }
	if ( 1 === $schedule['count'] ) { return 1; }
	return min( $schedule['count'], intdiv( $tick - $schedule['start'], $schedule['interval'] ) + 1 );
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
	$cycles = array(); $cycle_counts = array();
	foreach ( $clock['cycles'] as $cycle ) {
		$count = $unit_counts[ $cycle['unit'] ] + $cycle['offset'];
		$position = $count % $cycle['length'];
		$cycles[ $cycle['name'] ] = $position < 0 ? $position + $cycle['length'] : $position;
		$cycle_counts[ $cycle['name'] ] = intdiv( $count, $cycle['length'] );
		if ( $count < 0 && 0 !== $position ) { $cycle_counts[ $cycle['name'] ]--; }
	}
	return array( 'units' => $positions, 'cycles' => $cycles, 'unit_counts' => $unit_counts, 'cycle_counts' => $cycle_counts );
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

function ps_pen_paper_universe_time_sources( $clock ) {
	if ( ! ps_pen_paper_valid_universe_time( $clock ) ) { return ps_pen_paper_universe_time_error(); }
	$sources = array();
	foreach ( $clock['units'] as $unit ) {
		$sources[] = array( 'key' => 'universe:time:unit:' . hash( 'sha256', $unit['name'] ),
			'label' => sprintf( __( 'Zeiteinheit · %s', 'ps-pen-paper' ), $unit['name'] ) );
	}
	foreach ( $clock['cycles'] as $cycle ) {
		$sources[] = array( 'key' => 'universe:time:cycle:' . hash( 'sha256', $cycle['name'] ),
			'label' => sprintf( __( 'Zyklus · %s', 'ps-pen-paper' ), $cycle['name'] ) );
	}
	foreach ( $clock['units'] as $unit ) {
		$sources[] = array( 'key' => 'universe:time:unit_count:' . hash( 'sha256', $unit['name'] ),
			'label' => sprintf( __( 'Einheiten seit Zeitursprung · %s', 'ps-pen-paper' ), $unit['name'] ) );
	}
	foreach ( $clock['cycles'] as $cycle ) {
		$sources[] = array( 'key' => 'universe:time:cycle_count:' . hash( 'sha256', $cycle['name'] ),
			'label' => sprintf( __( 'Zyklusumlauf · %s', 'ps-pen-paper' ), $cycle['name'] ) );
	}
	return $sources;
}

function ps_pen_paper_universe_time_facts( $snapshot ) {
	if ( ! is_array( $snapshot ) || array( 'clock', 'at', 'keys' ) !== array_keys( $snapshot ) ||
		! is_array( $snapshot['keys'] ) || array_values( $snapshot['keys'] ) !== $snapshot['keys'] ||
		! $snapshot['keys'] || count( $snapshot['keys'] ) > 120 ) { return ps_pen_paper_universe_time_error(); }
	foreach ( $snapshot['keys'] as $key ) { if ( ! is_string( $key ) ) { return ps_pen_paper_universe_time_error(); } }
	$sorted = $snapshot['keys']; sort( $sorted, SORT_STRING );
	if ( $sorted !== $snapshot['keys'] || count( array_unique( $sorted ) ) !== count( $sorted ) ) {
		return ps_pen_paper_universe_time_error();
	}
	$clock = $snapshot['clock'];
	$current = ps_pen_paper_universe_time_read( $clock, $snapshot['at'] );
	if ( is_wp_error( $current ) ) { return $current; }
	$position = ps_pen_paper_universe_time_position( $clock, $current['tick'] );
	if ( is_wp_error( $position ) ) { return $position; }
	$available = array();
	foreach ( $clock['units'] as $index => $unit ) {
		$available[ 'universe:time:unit:' . hash( 'sha256', $unit['name'] ) ] = $position['units'][ $index ];
		$available[ 'universe:time:unit_count:' . hash( 'sha256', $unit['name'] ) ] = $position['unit_counts'][ $unit['name'] ];
	}
	foreach ( $clock['cycles'] as $cycle ) {
		$available[ 'universe:time:cycle:' . hash( 'sha256', $cycle['name'] ) ] = $position['cycles'][ $cycle['name'] ];
		$available[ 'universe:time:cycle_count:' . hash( 'sha256', $cycle['name'] ) ] = $position['cycle_counts'][ $cycle['name'] ];
	}
	$facts = array();
	foreach ( $snapshot['keys'] as $key ) {
		if ( ! is_string( $key ) || ! array_key_exists( $key, $available ) || abs( $available[ $key ] ) > 1000000 ) {
			return new WP_Error( 'physics_time_source_unavailable', __( 'Eine verwendete Zeiteinheit oder ein Zyklus ist nicht verfügbar oder überschreitet den Zahlenbereich der Physik. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
		}
		$facts[ $key ] = $available[ $key ];
	}
	return $facts;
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
	$result = ps_pen_paper_atomic_event( $id, function () use ( $id, $input, $revision, $epoch ) {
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
		if ( isset( $before['time'], $after['physics_schedules'] ) ) {
			$previous = ps_pen_paper_universe_time_read( $before['time'], $clock['anchor'] );
			if ( is_wp_error( $previous ) ) { return $previous; }
			if ( $clock['tick'] < $previous['tick'] ) {
				foreach ( $after['physics_schedules'] as &$schedule ) {
					$schedule['next'] = ps_pen_paper_physics_schedule_next( $schedule, $clock['tick'] );
				}
				unset( $schedule );
			}
		}
		return ps_pen_paper_write_document_event( $id, $id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
	if ( is_wp_error( $result ) ) { return $result; }
	$document = ps_pen_paper_universe_document( $id );
	if ( is_wp_error( $document ) ) { return $document; }
	if ( empty( $document['physics_schedules'] ) ) { return $result; }
	$scheduled = ps_pen_paper_run_physics_schedules( $id );
	if ( is_wp_error( $scheduled ) ) {
		return new WP_Error( 'physics_schedule_failed', sprintf( __( 'Die Universumszeit wurde gespeichert, aber eine zeitgesteuerte Physikregel konnte nicht ausgeführt werden: %s', 'ps-pen-paper' ), $scheduled->get_error_message() ) );
	}
	return $result;
}

function ps_pen_paper_save_physics_schedule( $id, $program_id, $at, $interval, $count, $participants, $revision, $epoch ) {
	if ( ! is_int( $id ) || ! is_string( $program_id ) || ! wp_is_uuid( $program_id ) ||
		( null !== $at && ( ! is_int( $at ) || abs( $at ) > 1000000000000 ) ) ||
		! is_int( $interval ) || $interval < 0 || $interval > 1000000000000 ||
		! is_int( $count ) || $count < 1 || $count > 1000 ||
		( 1 === $count ? 0 !== $interval : 0 === $interval ) ||
		( null !== $at && $at + ( $count - 1 ) * $interval > 1000000000000 ) ||
		! is_array( $participants ) || array( 'actor', 'target' ) !== array_keys( $participants ) ||
		! is_int( $participants['actor'] ) || $participants['actor'] < 0 ||
		! is_int( $participants['target'] ) || $participants['target'] < 0 ||
		( $participants['actor'] && $participants['actor'] === $participants['target'] ) ||
		! is_string( $revision ) || ! is_string( $epoch ) ) { return ps_pen_paper_universe_time_error(); }
	return ps_pen_paper_atomic_event( $id, function () use ( $id, $program_id, $at, $interval, $count, $participants, $revision, $epoch ) {
		$universe = ps_pen_paper_get_universe( $id );
		if ( ! ps_pen_paper_can_manage_universe( $universe ) || ps_pen_paper_scope_epoch( $id ) !== $epoch ) { return ps_pen_paper_universe_time_error(); }
		$before = ps_pen_paper_universe_document( $id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision || ! isset( $before['physics_programs'][ $program_id ], $before['time'] ) ) {
			return ps_pen_paper_physics_conflict();
		}
		$after = $before;
		if ( null === $at ) {
			unset( $after['physics_schedules'][ $program_id ] );
		} else {
			foreach ( $participants as $character_id ) {
				if ( $character_id && ! ps_pen_paper_get_character( $universe, $character_id ) ) { return ps_pen_paper_physics_conflict(); }
			}
			$current = ps_pen_paper_universe_time_read( $before['time'], time() );
			if ( is_wp_error( $current ) ) { return $current; }
			$schedule = array( 'start' => $at, 'interval' => $interval, 'count' => $count, 'next' => 0,
				'actor' => $participants['actor'], 'target' => $participants['target'] );
			$schedule['next'] = ps_pen_paper_physics_schedule_next( $schedule, $current['tick'] );
			$after['physics_schedules'][ $program_id ] = $schedule;
		}
		if ( isset( $after['physics_schedules'] ) && ! ps_pen_paper_valid_physics_schedules( $after['physics_schedules'], $after['physics_programs'] ) ) {
			return ps_pen_paper_universe_time_error();
		}
		$after['revision']++;
		return ps_pen_paper_write_document_event( $id, $id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_run_physics_schedules( $universe_id ) {
	return ps_pen_paper_scope_lock( $universe_id, function () use ( $universe_id ) {
		$seconds = (int) ini_get( 'max_execution_time' );
		$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
		while ( true ) {
			$document = ps_pen_paper_universe_document( $universe_id );
			if ( is_wp_error( $document ) ) { return $document; }
			if ( empty( $document['physics_schedules'] ) ) { return true; }
			$current = ps_pen_paper_universe_time_read( $document['time'], time() );
			if ( is_wp_error( $current ) ) { return $current; }
			$due = array();
			foreach ( $document['physics_schedules'] as $id => $schedule ) {
				if ( $schedule['next'] < $schedule['count'] ) {
					$at = $schedule['start'] + $schedule['next'] * $schedule['interval'];
					if ( $at <= $current['tick'] ) { $due[ $id ] = $at; }
				}
			}
			if ( ! $due ) { return true; }
			if ( microtime( true ) >= $deadline ) {
				return new WP_Error( 'physics_schedule_limit', __( 'Die zeitgesteuerten Regeln konnten noch nicht vollständig ausgeführt werden. Die übrigen Termine bleiben vorgemerkt.', 'ps-pen-paper' ) );
			}
			asort( $due, SORT_NUMERIC );
			$program_id = key( $due ); $scheduled = $due[ $program_id ]; $schedule = $document['physics_schedules'][ $program_id ];
			$program = $document['physics_programs'][ $program_id ];
			$participants = array( 'actor' => $schedule['actor'], 'target' => $schedule['target'] );
			$epoch = ps_pen_paper_scope_epoch( $universe_id );
			if ( is_wp_error( $epoch ) ) { return $epoch; }
			$prepared = ps_pen_paper_prepare_program_character_execution( $universe_id, (string) $document['revision'],
				$program_id, $program, $participants, $epoch, $deadline, null, $scheduled );
			if ( is_wp_error( $prepared ) ) { return $prepared; }
			$result = ps_pen_paper_execute_program_character_preview( $universe_id, $prepared['token'], $program,
				$participants, $deadline, $program_id );
			if ( is_wp_error( $result ) ) { return $result; }
		}
	} );
}

function ps_pen_paper_physics_cron_schedules( $schedules ) {
	$schedules['pspp_minute'] = array( 'interval' => 60, 'display' => __( 'Jede Minute', 'ps-pen-paper' ) );
	return $schedules;
}

function ps_pen_paper_register_physics_cron() {
	if ( ! wp_next_scheduled( 'pspp_physics_time_tick' ) ) {
		$result = wp_schedule_event( time() + 60, 'pspp_minute', 'pspp_physics_time_tick', array(), true );
		if ( is_wp_error( $result ) || false === $result ) {
			error_log( 'PS Pen & Paper: Zeitautomatik konnte nicht geplant werden. ' . ( is_wp_error( $result ) ? $result->get_error_message() : '' ) );
		}
	}
}

function ps_pen_paper_clear_physics_cron() {
	wp_clear_scheduled_hook( 'pspp_physics_time_tick' );
}

function ps_pen_paper_physics_cron_tick() {
	$previous_user = get_current_user_id();
	try {
		$universes = get_posts( array( 'post_type' => 'pspp_universe', 'post_status' => 'private',
			'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
		foreach ( $universes as $universe ) {
			wp_set_current_user( (int) $universe->post_author );
			$result = ps_pen_paper_run_physics_schedules( (int) $universe->ID );
			if ( is_wp_error( $result ) ) {
				error_log( 'PS Pen & Paper: Universumsphysik #' . (int) $universe->ID . ': ' . $result->get_error_message() );
				if ( ! set_transient( 'pspp_physics_schedule_error_' . (int) $universe->ID, $result->get_error_message(), DAY_IN_SECONDS ) ) {
					error_log( 'PS Pen & Paper: Zeitplanfehler konnte nicht im Editor hinterlegt werden #' . (int) $universe->ID );
				}
			} else {
				delete_transient( 'pspp_physics_schedule_error_' . (int) $universe->ID );
			}
		}
		wp_set_current_user( $previous_user );
		$campaigns = get_posts( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private',
			'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC',
			'meta_query' => array( array( 'key' => '_pspp_physics', 'value' => '"schedules"', 'compare' => 'LIKE' ) ) ) );
		foreach ( $campaigns as $campaign ) {
			$round = ps_pen_paper_play_round( (int) $campaign->ID );
			if ( ! is_wp_error( $round ) && $round && 'active' !== $round['status'] ) { continue; }
			$result = ps_pen_paper_run_campaign_physics_schedules( (int) $campaign->ID );
			if ( is_wp_error( $result ) ) {
				error_log( 'PS Pen & Paper: Kampagnenphysik #' . (int) $campaign->ID . ': ' . $result->get_error_message() );
				if ( ! set_transient( 'pspp_campaign_schedule_error_' . (int) $campaign->ID, $result->get_error_message(), DAY_IN_SECONDS ) ) {
					error_log( 'PS Pen & Paper: Kampagnen-Zeitplanfehler konnte nicht hinterlegt werden #' . (int) $campaign->ID );
				}
			} else {
				delete_transient( 'pspp_campaign_schedule_error_' . (int) $campaign->ID );
			}
		}
	} finally {
		wp_set_current_user( $previous_user );
	}
}
