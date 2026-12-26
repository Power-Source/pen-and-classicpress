<?php
/**
 * Evaluates physics program steps against the supplied facts and state.
 *
 * Execution produces a trace and planned effects; callers decide whether
 * those effects are valid and commit them within their transaction.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_physics_program_preview( $program, $programs, $facts, $state, $allowed_dice, $program_id = null, $deadline = null, $replay_rolls = null, $expected_steps = null, $event = null, $event_tags = null, $allowed_mechanics = array( 'sum' ), $legacy_implicit_sum = false, $symbols = array() ) {
	if ( ! is_array( $facts ) || ! is_array( $state ) || ! is_array( $allowed_dice ) || ! is_array( $allowed_mechanics ) ||
		array_values( $allowed_mechanics ) !== $allowed_mechanics || array_intersect_key( $facts, $state ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Ausführungskontext ist ungültig oder enthält doppelte Quellen.', 'ps-pen-paper' ) );
	}
	foreach ( $allowed_mechanics as $mechanic ) {
		if ( ! is_string( $mechanic ) || ! isset( ps_pen_paper_dice_mechanic_labels()[ $mechanic ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die freigegebenen Würfelmechaniken sind ungültig.', 'ps-pen-paper' ) );
		}
	}
	if ( null !== $replay_rolls && ( ! is_array( $replay_rolls ) || array_values( $replay_rolls ) !== $replay_rolls ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die gespeicherten Würfelwerte sind ungültig.', 'ps-pen-paper' ) );
	}
	if ( null !== $expected_steps && ( ! is_int( $expected_steps ) || $expected_steps < 0 ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ablauf ist ungültig.', 'ps-pen-paper' ) );
	}
	if ( null === $event ? null !== $event_tags : ! ps_pen_paper_physics_program_event_valid( $event, $event_tags ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Ereigniskontext ist ungültig.', 'ps-pen-paper' ) );
	}
	foreach ( array( $facts, $state ) as $values ) {
		foreach ( $values as $key => $value ) {
			if ( ! ps_pen_paper_physics_program_key( $key ) || ! ps_pen_paper_physics_program_scalar( $value ) ) {
				return ps_pen_paper_physics_program_error( __( 'Der Ausführungskontext enthält einen ungültigen Wert.', 'ps-pen-paper' ) );
			}
		}
	}
	$snapshots = ps_pen_paper_physics_program_snapshots( $program, $programs, $program_id );
	if ( is_wp_error( $snapshots ) ) { return $snapshots; }
	if ( ! ps_pen_paper_physics_program_symbols_valid( $symbols ) ||
		! ps_pen_paper_physics_program_symbol_refs_valid( $program, $symbols ) ) {
		return ps_pen_paper_physics_program_error( __( 'Eine verwendete Symbolkennung fehlt oder passt nicht zum Baustein.', 'ps-pen-paper' ) );
	}
	foreach ( $snapshots as $snapshot ) {
		if ( ! ps_pen_paper_physics_program_symbol_refs_valid( $snapshot, $symbols ) ) {
			return ps_pen_paper_physics_program_error( __( 'Eine verwendete Symbolkennung fehlt oder passt nicht zum Baustein.', 'ps-pen-paper' ) );
		}
	}
	$symbols_by_id = array_column( $symbols, null, 'id' );
	$initial_state = $state; $value = null; $variables = array(); $trace = array(); $dice_count = 0; $roll_index = 0;
	$memory_limit = null === $deadline ? 0 : wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	$stack = array( array( 'steps' => $program['steps'], 'next' => 0, 'path' => 'root' ) );
	while ( $stack ) {
		if ( null !== $deadline && microtime( true ) > $deadline ) {
			return new WP_Error( 'physics_program_invalid', __( 'Die Vorschau benötigt zu viel Rechenzeit. Vereinfache die verschachtelten Regelaufrufe und versuche es erneut.', 'ps-pen-paper' ), array( 'reason' => 'time_limit' ) );
		}
		if ( $memory_limit > 0 && memory_get_usage( true ) > $memory_limit * 0.8 ) {
			return new WP_Error( 'physics_program_invalid', __( 'Für die Vorschau steht nicht genügend Arbeitsspeicher zur Verfügung. Vereinfache die verschachtelten Regelaufrufe oder erhöhe den verfügbaren PHP-Arbeitsspeicher.', 'ps-pen-paper' ), array( 'reason' => 'memory_limit' ) );
		}
		$frame = count( $stack ) - 1;
		if ( ! isset( $stack[ $frame ]['steps'][ $stack[ $frame ]['next'] ] ) ) { array_pop( $stack ); continue; }
		if ( null !== $expected_steps && count( $trace ) >= $expected_steps ) {
			return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ablauf stimmt nicht mit der Physikregel überein.', 'ps-pen-paper' ) );
		}
		$index = $stack[ $frame ]['next']++;
		$step = $stack[ $frame ]['steps'][ $index ];
		$path = $stack[ $frame ]['path'] . '/' . ( $index + 1 );
		$operand = null;
		if ( isset( $step['operand'] ) ) {
			$operand = ps_pen_paper_physics_program_operand( $step['operand'], $facts, $state, $variables, $symbols_by_id );
			if ( is_wp_error( $operand ) ) { return new WP_Error( $operand->get_error_code(), $operand->get_error_message(), array( 'path' => $path ) ); }
		}
		$entry = array( 'path' => $path, 'type' => $step['type'] );
		switch ( $step['type'] ) {
			case 'value':
				$value = $operand;
				break;
			case 'variable':
				if ( null === $value ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Vor dem Speichern einer Variable muss ein Wert ermittelt werden.', 'ps-pen-paper' ) );
				}
				$variables[ $step['name'] ] = $value;
				$entry['name'] = $step['name'];
				break;
			case 'math':
				if ( ! is_int( $value ) || ! is_int( $operand ) ) {
					return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Baustein %s benötigt zwei Zahlen.', 'ps-pen-paper' ), $path ) );
				}
				$value = ps_pen_paper_physics_program_apply_math( $value, $step['operator'], $operand, $step['rounding'] );
				if ( is_wp_error( $value ) ) { return new WP_Error( $value->get_error_code(), $value->get_error_message(), array( 'path' => $path ) ); }
				if ( abs( $value ) > 1000000 ) { return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Das Ergebnis von Baustein %s liegt außerhalb des erlaubten Zahlenbereichs.', 'ps-pen-paper' ), $path ) ); }
				break;
			case 'condition':
				if ( null === $value || ( ! in_array( $step['operator'], array( 'eq', 'neq' ), true ) && ( ! is_int( $value ) || ! is_int( $operand ) ) ) ) {
					return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Baustein %s kann diese Werte nicht vergleichen.', 'ps-pen-paper' ), $path ) );
				}
				switch ( $step['operator'] ) {
					case 'eq': $matches = $value === $operand; break;
					case 'neq': $matches = $value !== $operand; break;
					case 'gt': $matches = $value > $operand; break;
					case 'gte': $matches = $value >= $operand; break;
					case 'lt': $matches = $value < $operand; break;
					default: $matches = $value <= $operand;
				}
				$branch = $matches ? 'then' : 'else';
				$entry['matched'] = $matches;
				$stack[] = array( 'steps' => $step[ $branch ], 'next' => 0, 'path' => $path . '/' . $branch );
				break;
			case 'outcome':
				if ( ! is_int( $value ) ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Ein Ergebnisbereich benötigt zuvor einen ganzzahligen Würfel- oder Rechenwert.', 'ps-pen-paper' ) );
				}
				$matches = $value >= $step['min'] && $value <= $step['max'];
				$entry['matched'] = $matches;
				$entry['label'] = $step['label'];
				$entry['min'] = $step['min'];
				$entry['max'] = $step['max'];
				$branch = $matches ? 'then' : 'else';
				$stack[] = array( 'steps' => $step[ $branch ], 'next' => 0, 'path' => $path . '/' . $branch );
				break;
			case 'effect':
				$target = 'event:changed_target' === $step['target'] && 'value_changed' === ( $event['event'] ?? null )
					? $event['properties']['target']
					: ( wp_is_uuid( $step['target'] ) ? $symbols_by_id[ $step['target'] ]['value'] : $step['target'] );
				if ( 0 === ( $state['actor:inventory:action_item:amount'] ?? null ) &&
					false === ( $facts[ ps_pen_paper_physics_consumed_source_key( $target ) ] ?? null ) ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Ein verbrauchter Gegenstand kann nicht mehr verändert werden.', 'ps-pen-paper' ) );
				}
				if ( ! array_key_exists( $target, $state ) || ! is_int( $state[ $target ] ) || ! is_int( $value ) ) {
					return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Baustein %s benötigt ein verfügbares Zahlenziel und einen Zahlenwert.', 'ps-pen-paper' ), $path ) );
				}
				$before = $state[ $target ];
				$after = ps_pen_paper_physics_program_effect_value( $step, $before, $value );
				if ( 'actor:inventory:action_item:amount' === $target &&
					! in_array( array( $before, $after ), array( array( 1, 1 ), array( 1, 0 ), array( 0, 0 ) ), true ) ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Ein Aktionsgegenstand kann nur einmal verbraucht und nicht erzeugt werden.', 'ps-pen-paper' ) );
				}
				if ( abs( $after ) > 1000000 ) { return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Die Wirkung von Baustein %s liegt außerhalb des erlaubten Zahlenbereichs.', 'ps-pen-paper' ), $path ) ); }
				$state[ $target ] = $after;
				$entry['target'] = $target; $entry['before'] = $before; $entry['after'] = $after;
				break;
			case 'condition_effect':
				$entry['condition'] = $step['condition'];
				$entry['definition'] = $symbols_by_id[ $step['condition'] ]['definition'];
				$entry['role'] = $step['role'];
				$entry['scope'] = $step['scope'];
				$entry['operation'] = $step['operation'];
				break;
			case 'group_effect':
				if ( ! is_int( $value ) ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Die Gruppenwirkung benötigt einen Zahlenwert.', 'ps-pen-paper' ) );
				}
				if ( ps_pen_paper_physics_program_group_missing_members( $step, $symbols_by_id ) ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Ein passender Gruppeneintrag hat kein Eintrags-Tag. Speichere ihn erneut; es wurde nichts übernommen.', 'ps-pen-paper' ) );
				}
				$targets = ps_pen_paper_physics_program_group_targets( $step, $symbols_by_id );
				if ( count( $targets ) + count( $trace ) > 10000 ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Die Gruppenwirkung überschreitet die Grenze von 10.000 Ablaufschritten.', 'ps-pen-paper' ) );
				}
				foreach ( $targets as $target ) {
					if ( ! array_key_exists( $target, $state ) || ! is_int( $state[ $target ] ) ) {
						return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Das Gruppenziel „%s“ hat keinen verfügbaren Zahlenwert.', 'ps-pen-paper' ), $target ) );
					}
					$before = $state[ $target ];
					$after = ps_pen_paper_physics_program_effect_value( $step, $before, $value );
					if ( abs( $after ) > 1000000 ) {
						return ps_pen_paper_physics_program_step_error( $path, __( 'Eine Gruppenwirkung liegt außerhalb des erlaubten Zahlenbereichs.', 'ps-pen-paper' ) );
					}
					$state[ $target ] = $after;
					$trace[] = array( 'path' => $path, 'type' => 'effect', 'target' => $target,
						'before' => $before, 'after' => $after, 'value' => $value );
				}
				if ( $targets ) { continue 2; }
				break;
			case 'limit':
				if ( ! is_int( $value ) ) { return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Baustein %s benötigt einen Zahlenwert.', 'ps-pen-paper' ), $path ) ); }
				if ( null !== $step['min'] ) { $value = max( $value, $step['min'] ); }
				if ( null !== $step['max'] ) { $value = min( $value, $step['max'] ); }
				break;
			case 'roll':
				$mechanic = $step['mechanic'] ?? 'sum';
				// Old receipts may contain implicit sums that ran before the permission check existed.
				if ( ! in_array( $mechanic, $allowed_mechanics, true ) &&
					! ( true === $legacy_implicit_sum && null !== $replay_rolls && ! isset( $step['mechanic'] ) ) ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Diese Würfelmechanik ist im Regelwerk nicht freigegeben.', 'ps-pen-paper' ) );
				}
				$parsed = ps_pen_paper_parse_dice( $step['expression'], $allowed_dice );
				if ( is_wp_error( $parsed ) ) { return new WP_Error( $parsed->get_error_code(), $parsed->get_error_message(), array( 'path' => $path ) ); }
				foreach ( $parsed['groups'] as $group ) { $dice_count += $group['count']; }
				if ( $dice_count > 100 ) { return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Baustein %s überschreitet die Grenze von insgesamt 100 Würfeln.', 'ps-pen-paper' ), $path ) ); }
				if ( null !== $replay_rolls ) {
					$roll = $replay_rolls[ $roll_index++ ] ?? null;
					if ( ! is_array( $roll ) || array( 'expression', 'modifier', 'total', 'groups' ) !== array_keys( $roll ) ||
						! is_array( $roll['groups'] ) || array_values( $roll['groups'] ) !== $roll['groups'] ) {
						return ps_pen_paper_physics_program_step_error( $path, __( 'Der gespeicherte Würfelwert ist ungültig.', 'ps-pen-paper' ) );
					}
					foreach ( $roll['groups'] as $group ) {
						if ( ! is_array( $group ) || array( 'sides', 'rolls' ) !== array_keys( $group ) ||
							! is_array( $group['rolls'] ) || array_values( $group['rolls'] ) !== $group['rolls'] ) {
							return ps_pen_paper_physics_program_step_error( $path, __( 'Der gespeicherte Würfelwert ist ungültig.', 'ps-pen-paper' ) );
						}
					}
					if ( ! ps_pen_paper_valid_loot_roll( $roll, $parsed ) ) {
						return ps_pen_paper_physics_program_step_error( $path, __( 'Der gespeicherte Würfelwert ist ungültig.', 'ps-pen-paper' ) );
					}
					$entry['roll'] = $roll;
				} else { $entry['roll'] = ps_pen_paper_evaluate_dice( $parsed ); }
				$value = isset( $step['mechanic'] )
					? ps_pen_paper_dice_total( $entry['roll']['groups'], $parsed['modifier'], $step['mechanic'], $step['threshold'] )
					: $entry['roll']['total'];
				if ( is_wp_error( $value ) ) { return ps_pen_paper_physics_program_step_error( $path, $value->get_error_message() ); }
				if ( abs( $value ) > 1000000 ) { return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Der Würfelwert von Baustein %s liegt außerhalb des erlaubten Zahlenbereichs.', 'ps-pen-paper' ), $path ) ); }
				break;
			case 'macro':
				$entry['macro_id'] = $step['id'];
				$stack[] = array( 'steps' => $snapshots[ $step['id'] ]['steps'], 'next' => 0, 'path' => $path . '/macro' );
				break;
			case 'global':
				break;
			case 'event':
				$value = ps_pen_paper_physics_program_event_value( $step, $event, $event_tags, $symbols_by_id );
				if ( is_wp_error( $value ) ) { return ps_pen_paper_physics_program_step_error( $path, $value->get_error_message() ); }
				break;
			case 'message':
				if ( false !== strpos( $step['text'], '{Ergebnis}' ) && null === $value ) {
					return ps_pen_paper_physics_program_step_error( $path, __( 'Für den Platzhalter „{Ergebnis}“ muss zuvor ein Wert berechnet werden.', 'ps-pen-paper' ) );
				}
				$shown_value = is_bool( $value ) ? ( $value ? 'true' : 'false' ) : ( null === $value ? '' : (string) $value );
				$entry['message'] = str_replace( '{Ergebnis}', $shown_value, $step['text'] );
				$entry['visibility'] = $step['visibility'];
				break;
		}
		$entry['value'] = $value;
		$trace[] = $entry;
	}
	if ( null !== $replay_rolls && $roll_index !== count( $replay_rolls ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die gespeicherten Würfelwerte stimmen nicht mit dem Ablauf überein.', 'ps-pen-paper' ) );
	}
	return array( 'program' => $program, 'macros' => $snapshots, 'facts' => $facts, 'before' => $initial_state, 'value' => $value, 'state' => $state, 'trace' => $trace );
}
