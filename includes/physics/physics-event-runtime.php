<?php
/**
 * Selects physics rules for events and replays their interaction chains.
 *
 * Replaying uses recorded dice and event data to check historical results.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_physics_program_operand( $operand, $facts, $state, $variables, $symbols = array() ) {
	if ( 'literal' === $operand['type'] ) { return $operand['value']; }
	$key = $operand['value'];
	if ( 'condition' === $operand['type'] ) {
		list( $role, $condition_id ) = explode( ':', $key, 2 );
		$key = $role . ':condition:' . $condition_id;
	}
	if ( 'symbol' === $operand['type'] ) {
		$symbol = $symbols[ $key ] ?? null;
		if ( ! $symbol ) { return ps_pen_paper_physics_program_error( __( 'Die Symbolkennung ist nicht verfügbar.', 'ps-pen-paper' ) ); }
		if ( 'source' !== $symbol['kind'] ) { return $symbol['value']; }
		$key = $symbol['value'];
	}
	if ( 'variable' === $operand['type'] ) {
		if ( array_key_exists( $key, $variables ) ) { return $variables[ $key ]; }
		return ps_pen_paper_physics_program_error( sprintf( __( 'Die Variable „%s“ wurde in diesem Ablauf noch nicht gespeichert.', 'ps-pen-paper' ), $key ) );
	}
	if ( 0 === ( $state['actor:inventory:action_item:amount'] ?? null ) ) {
		$marker = ps_pen_paper_physics_consumed_source_key( $key );
		if ( array_key_exists( $marker, $facts ) ) {
			if ( ! $facts[ $marker ] ) {
				return ps_pen_paper_physics_program_error( __( 'Diese Quelle gehört zu einem bereits verbrauchten Gegenstand.', 'ps-pen-paper' ) );
			}
			return $facts[ $marker . ':value' ];
		}
	}
	if ( array_key_exists( $key, $state ) ) { return $state[ $key ]; }
	if ( array_key_exists( $key, $facts ) ) { return $facts[ $key ]; }
	return ps_pen_paper_physics_program_error( sprintf( __( 'Die benötigte Quelle „%s“ ist nicht verfügbar.', 'ps-pen-paper' ), $key ) );
}

function ps_pen_paper_physics_program_apply_math( $total, $operator, $value, $rounding ) {
	if ( 'percent' === $operator ) {
		if ( 0 !== $total && abs( $value ) > intdiv( PHP_INT_MAX, abs( $total ) ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die Prozentrechnung überschreitet den erlaubten Zahlenbereich.', 'ps-pen-paper' ) );
		}
		return ps_pen_paper_physics_program_apply_math( $total * $value, 'divide', 100, $rounding );
	}
	if ( 'divide' === $operator ) {
		if ( 0 === $value ) {
			return new WP_Error( 'physics_division_by_zero', __( 'Division durch null ist nicht möglich. Prüfe den Divisor; es wurde nichts verändert.', 'ps-pen-paper' ) );
		}
		$result = intdiv( $total, $value );
		$remainder = $total % $value;
		$sign = ( $total < 0 ) !== ( $value < 0 ) ? -1 : 1;
		if ( 0 !== $remainder && ( ( 'down' === $rounding && $sign < 0 ) ||
			( 'up' === $rounding && $sign > 0 ) ||
			( 'nearest' === $rounding && abs( $remainder ) * 2 >= abs( $value ) ) ) ) { $result += $sign; }
		return $result;
	}
	if ( 'multiply' === $operator ) { return $total * $value; }
	return $total + ( 'add' === $operator ? $value : -$value );
}

function ps_pen_paper_physics_program_event_valid( $event, $event_tags ) {
	if ( ! ps_pen_paper_valid_physics_event_tags( $event_tags ) || ! is_array( $event ) ||
		! in_array( array_keys( $event ), array(
			array( 'event', 'tags', 'properties', 'reaction_total', 'success', 'kind', 'categories', 'entry_tag' ),
			array( 'event', 'tags', 'properties', 'reaction_total', 'success', 'kind', 'categories', 'entry_tag', 'item_id' ),
		), true ) ||
		( isset( $event['item_id'] ) && ( 'game_action' !== $event['event'] || ! is_string( $event['item_id'] ) || ! wp_is_uuid( $event['item_id'] ) ) ) ||
		( array_key_exists( 'item_id', $event ) && ! isset( $event['item_id'] ) ) ||
		! ps_pen_paper_valid_gallery_tags( $event['tags'] ) || ! is_array( $event['properties'] ) || count( $event['properties'] ) > 30 ||
		( null !== $event['kind'] && ( ! is_string( $event['kind'] ) || '' === $event['kind'] || strlen( $event['kind'] ) > 40 ) ) ||
		( null !== $event['categories'] && ! ps_pen_paper_valid_gallery_tags( $event['categories'] ) ) ||
		( null !== $event['entry_tag'] && ( ! is_string( $event['entry_tag'] ) || ! wp_is_uuid( $event['entry_tag'] ) ) ) ||
		! ( ( in_array( $event['event'], array( 'item_use', 'game_action', 'narration_choice', 'map_ping', 'map_marker', 'program_execution', 'value_changed', 'time_reached' ), true ) && null === $event['reaction_total'] && null === $event['success'] ) ||
			( 'npc_decision' === $event['event'] && is_int( $event['reaction_total'] ) && abs( $event['reaction_total'] ) <= 1000000 && is_bool( $event['success'] ) ) ) ) { return false; }
	if ( 'game_action' === $event['event'] &&
		( ! is_string( $event['kind'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $event['kind'] ) ||
			null === $event['categories'] ) ) { return false; }
	if ( 'value_changed' === $event['event'] &&
		( array( 'target', 'before', 'after' ) !== array_keys( $event['properties'] ) ||
			! ps_pen_paper_physics_program_key( $event['properties']['target'] ) ||
			! is_string( $event['properties']['before'] ) || ! is_string( $event['properties']['after'] ) ||
			! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $event['properties']['before'] ) ||
			! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $event['properties']['after'] ) ||
			abs( (int) $event['properties']['before'] ) > 1000000 || abs( (int) $event['properties']['after'] ) > 1000000 ||
			$event['properties']['before'] === $event['properties']['after'] ) ) { return false; }
	if ( 'time_reached' === $event['event'] &&
		( array( 'at' ) !== array_keys( $event['properties'] ) || ! is_string( $event['properties']['at'] ) ||
			! preg_match( '/^-?(0|[1-9][0-9]{0,12})$/D', $event['properties']['at'] ) ||
			abs( (int) $event['properties']['at'] ) > 1000000000000 ) ) { return false; }
	foreach ( $event['properties'] as $name => $value ) {
		if ( ! is_string( $name ) || '' === trim( $name ) || strlen( $name ) > 200 || ! is_string( $value ) || strlen( $value ) > 1000 ) { return false; }
	}
	return true;
}

function ps_pen_paper_physics_program_action_context_valid( $action ) {
	return is_array( $action ) && in_array( array_keys( $action ), array( array( 'kind', 'tags' ), array( 'kind', 'tags', 'item' ) ), true ) &&
		is_string( $action['kind'] ) && preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $action['kind'] ) &&
		ps_pen_paper_valid_gallery_tags( $action['tags'] ) &&
		( ! array_key_exists( 'item', $action ) || ( is_array( $action['item'] ) && array( 'id', 'instance' ) === array_keys( $action['item'] ) &&
			is_string( $action['item']['id'] ) && wp_is_uuid( $action['item']['id'] ) &&
			ps_pen_paper_valid_item_instance( $action['item']['instance'] ) ) );
}

function ps_pen_paper_physics_program_action_event( $action ) {
	if ( ! ps_pen_paper_physics_program_action_context_valid( $action ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Aktionskennung oder ihre Tags sind ungültig.', 'ps-pen-paper' ) );
	}
	$item = $action['item']['instance']['item'] ?? null;
	$tags = $item ? array_values( array_unique( array_merge( $action['tags'], ps_pen_paper_entity_tags( $item ) ) ) ) : $action['tags'];
	$event = array( 'event' => 'game_action', 'tags' => $tags, 'properties' => $item ? $item['properties'] : array(), 'reaction_total' => null,
		'success' => null, 'kind' => $action['kind'], 'categories' => $item ? ps_pen_paper_entity_tags( $item, 'categories' ) : array(),
		'entry_tag' => $item['entry_tag'] ?? null );
	if ( $item ) { $event['item_id'] = $action['item']['id']; }
	if ( ! ps_pen_paper_valid_gallery_tags( $tags ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Aktion und der Gegenstand enthalten zusammen zu viele Tags.', 'ps-pen-paper' ) );
	}
	return $event;
}

function ps_pen_paper_physics_program_effect_value( $step, $before, $value ) {
	if ( 'set' === $step['operator'] ) { return $value; }
	if ( in_array( $step['operator'], array( 'percent_add', 'percent_subtract' ), true ) ) {
		$value = ps_pen_paper_physics_program_apply_math( $before, 'percent', $value, $step['rounding'] );
	}
	return $before + ( in_array( $step['operator'], array( 'add', 'percent_add' ), true ) ? $value : -$value );
}

function ps_pen_paper_physics_program_event_value( $step, $event, $event_tags, $symbols = array() ) {
	if ( null === $event ) {
		return ps_pen_paper_physics_program_error( __( 'Für diesen Baustein fehlt ein Ereigniskontext. Wähle in der Vorschau ein Ereignis.', 'ps-pen-paper' ) );
	}
	if ( in_array( $step['source'], array( 'tag', 'category' ), true ) && wp_is_uuid( $step['key'] ) ) {
		$symbol = $symbols[ $step['key'] ] ?? null;
		if ( ! $symbol || $step['source'] !== $symbol['kind'] ) {
			return ps_pen_paper_physics_program_error( __( 'Die Symbolkennung ist für diesen Ereigniswert nicht verfügbar.', 'ps-pen-paper' ) );
		}
		$step['key'] = $symbol['value'];
	}
	switch ( $step['source'] ) {
		case 'event': return $event['event'];
		case 'kind':
		case 'entry_tag':
			$value = $event[ $step['source'] ];
			if ( null !== $value ) { return $value; }
			break;
		case 'tag':
			$tags = $event['tags'];
			if ( isset( $event_tags[ $event['event'] ] ) ) { $tags = array_merge( $tags, $event_tags[ $event['event'] ] ); }
			if ( 'npc_decision' === $event['event'] ) {
				$tags = array_merge( $tags, $event_tags[ $event['success'] ? 'npc_success' : 'npc_failure' ] );
			}
			return in_array( $step['key'], $tags, true );
		case 'category':
			if ( null !== $event['categories'] ) { return in_array( $step['key'], $event['categories'], true ); }
			break;
		case 'property':
			if ( ! in_array( $event['event'], array( 'item_use', 'game_action', 'program_execution' ), true ) || ! array_key_exists( $step['key'], $event['properties'] ) ) { break; }
			$value = $event['properties'][ $step['key'] ];
			if ( preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) ) {
				$value = (int) $value;
			}
			if ( ps_pen_paper_physics_program_scalar( $value ) ) { return $value; }
			break;
		case 'npc_total':
			if ( 'npc_decision' === $event['event'] ) { return $event['reaction_total']; }
			break;
		case 'npc_success':
			if ( 'npc_decision' === $event['event'] ) { return $event['success']; }
			break;
		case 'changed_before':
		case 'changed_after':
		case 'changed_target':
			if ( 'value_changed' === $event['event'] ) {
				$value = $event['properties'][ substr( $step['source'], 8 ) ];
				return 'changed_target' === $step['source'] ? $value : (int) $value;
			}
			break;
	}
	return ps_pen_paper_physics_program_error( __( 'Dieser Ereigniswert ist im aktuellen Kontext nicht verfügbar oder ungültig.', 'ps-pen-paper' ) );
}

function ps_pen_paper_physics_program_event_selection( $program, $programs, $triggers, $event_tags, $event, $program_id = null ) {
	if ( ! ps_pen_paper_physics_program_valid( $program ) || ! ps_pen_paper_physics_programs_valid( $programs ) ||
		( null !== $program_id && ( ! is_string( $program_id ) || ! wp_is_uuid( $program_id ) ) ) ||
		! is_array( $triggers ) || ! ps_pen_paper_physics_program_event_valid( $event, $event_tags ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Ereigniskontext für die Vorschau ist ungültig.', 'ps-pen-paper' ) );
	}
	if ( null !== $program_id ) {
		$programs[ $program_id ] = $program;
		if ( ! ps_pen_paper_physics_programs_valid( $programs ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die Physikregel-Verweise sind ungültig oder zyklisch.', 'ps-pen-paper' ) );
		}
	}
	foreach ( $triggers as $id => $trigger ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! ps_pen_paper_valid_physics_program_trigger( $trigger ) ) {
			return ps_pen_paper_physics_program_error( __( 'Ein Auslöser für die Vorschau ist ungültig.', 'ps-pen-paper' ) );
		}
	}
	$selected = array();
	ksort( $programs, SORT_STRING );
	foreach ( $programs as $id => $candidate ) {
		$global = ps_pen_paper_physics_program_global( $candidate );
		if ( ! $global || ! $global['enabled'] || $id === $program_id ) { continue; }
		if ( ! isset( $triggers[ $global['trigger'] ] ) ) {
			return ps_pen_paper_physics_program_error( sprintf( __( 'Der Auslöser der globalen Regel „%s“ fehlt. Wähle einen vorhandenen Auslöser.', 'ps-pen-paper' ), $candidate['name'] ) );
		}
		$trigger = $triggers[ $global['trigger'] ];
		if ( ( 'value_changed' === $trigger['event'] ) !== isset( $global['watch'] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die globale Regel benötigt einen zum Auslöser passenden überwachten Wert.', 'ps-pen-paper' ) );
		}
		if ( in_array( $event['event'], array( 'value_changed', 'time_reached' ), true ) || 'value_changed' === $trigger['event'] ) {
			$matches = false;
		} elseif ( 'program_execution' === $event['event'] || 'program_execution' === $trigger['event'] ) {
			$matches = 'program_execution' === $event['event'] && 'program_execution' === $trigger['event'] &&
				! array_diff( $trigger['tags'], $event['tags'] );
		} else {
			$matches = ps_pen_paper_physics_trigger_matches_event( $trigger, $event_tags, $event );
		}
		if ( is_wp_error( $matches ) ) { return $matches; }
		if ( $matches ) { $selected[ $id ] = array( 'program' => $candidate, 'global' => $global, 'trigger' => $trigger ); }
	}
	return $selected;
}

function ps_pen_paper_physics_program_event_relevant( $program, $programs, $selected, $program_id = null ) {
	if ( null !== $program_id ) { $programs[ $program_id ] = $program; }
	$relevant = array();
	if ( null !== $program_id ) { $relevant[ $program_id ] = $program; }
	$roots = array( $program );
	foreach ( $selected as $id => $selection ) {
		$relevant[ $id ] = $selection['program'];
		$roots[] = $selection['program'];
	}
	foreach ( $roots as $root ) {
		$dependencies = ps_pen_paper_physics_program_snapshots( $root, $programs );
		if ( is_wp_error( $dependencies ) ) { return $dependencies; }
		foreach ( $dependencies as $id => $dependency ) { $relevant[ $id ] = $dependency; }
	}
	return $relevant;
}

function ps_pen_paper_physics_program_chain_relevant( $program, $programs, $selected, $symbols, $program_id = null, $strict = false ) {
	if ( null !== $program_id ) { $programs[ $program_id ] = $program; }
	$by_id = array_column( $symbols, null, 'id' );
	$watchers = array();
	foreach ( $programs as $id => $candidate ) {
		$global = ps_pen_paper_physics_program_global( $candidate );
		if ( ! $global || ! $global['enabled'] || ! isset( $global['watch'] ) ) { continue; }
		$watch = $by_id[ $global['watch'] ] ?? null;
		if ( $strict && ( ! $watch || ! in_array( $watch['kind'], array( 'source', 'tag', 'category', 'item', 'bestiary_entry' ), true ) ||
			empty( $watch['active'] ) || ( 'category' === $watch['kind'] && ! in_array( $watch['scope'] ?? null, array( 'item', 'npc' ), true ) ) ) ) {
			return ps_pen_paper_physics_program_error( __( 'Ein überwachter Wert einer globalen Regel ist nicht verfügbar. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
		}
		if ( $watch && in_array( $watch['kind'], array( 'source', 'tag', 'category', 'item', 'bestiary_entry' ), true ) && ! empty( $watch['active'] ) ) {
			$watchers[ $id ] = $watch;
		}
	}
	do {
		$count = count( $selected );
		$relevant = ps_pen_paper_physics_program_event_relevant( $program, $programs, $selected, $program_id );
		if ( is_wp_error( $relevant ) ) { return $relevant; }
		$snapshot = ps_pen_paper_physics_program_symbol_snapshot( $program, $relevant, $symbols );
		if ( is_wp_error( $snapshot ) ) { return $snapshot; }
		$targets = ps_pen_paper_physics_program_effect_sources( $program, $relevant, $snapshot );
		foreach ( $watchers as $id => $watch ) {
			$reachable = 'source' === $watch['kind'] && in_array( $watch['value'], $targets, true );
			if ( 'source' !== $watch['kind'] ) {
				foreach ( $targets as $target ) {
					$parts = explode( ':', $target, 4 );
					if ( 4 !== count( $parts ) || ! in_array( $parts[0], array( 'item', 'npc' ), true ) ||
						! in_array( $parts[2], array( 'property', 'value' ), true ) || ! wp_is_uuid( $parts[1] ) ) { continue; }
					if ( 'tag' === $watch['kind'] ||
						( 'category' === $watch['kind'] && ( $watch['scope'] ?? null ) === $parts[0] ) ||
						( 'item' === $watch['kind'] && 'item' === $parts[0] && $watch['value'] === $parts[1] ) ||
						( 'bestiary_entry' === $watch['kind'] && 'npc' === $parts[0] && $watch['value'] === $parts[1] ) ) {
						$reachable = true; break;
					}
				}
			}
			if ( isset( $selected[ $id ] ) || ! $reachable ) { continue; }
			$selected[ $id ] = array( 'program' => $programs[ $id ] );
		}
	} while ( $count !== count( $selected ) );
	return array( 'selected' => $selected, 'relevant' => $relevant, 'symbols' => $snapshot );
}

function ps_pen_paper_physics_program_has_group_watchers( $selected, $symbols, $relevant ) {
	$by_id = array_column( $symbols, null, 'id' );
	foreach ( $selected as $selection ) {
		$global = ps_pen_paper_physics_program_global( $selection['program'] );
		if ( isset( $global['watch'] ) && in_array( $by_id[ $global['watch'] ]['kind'] ?? null, array( 'tag', 'category', 'item', 'bestiary_entry' ), true ) ) { return true; }
	}
	foreach ( $relevant as $program ) {
		if ( in_array( 'event:changed_target', ps_pen_paper_physics_program_effect_sources( $program, array(), $symbols ), true ) ) { return true; }
	}
	return false;
}

function ps_pen_paper_physics_program_change_event( $step ) {
	return array( 'event' => 'value_changed', 'tags' => array(),
		'properties' => array( 'target' => $step['target'], 'before' => (string) $step['before'], 'after' => (string) $step['after'] ),
		'reaction_total' => null, 'success' => null, 'kind' => null, 'categories' => null, 'entry_tag' => null );
}

// Runs queued changes after the initial rules, in trace order, with listeners ordered by UUID.
function ps_pen_paper_physics_program_chain_preview( $sequence, $programs, $triggers, $facts, $allowed_dice, $deadline, $symbols, $allowed_mechanics, $replay = null, $catalogue_sources = array() ) {
	$by_id = array_column( $symbols, null, 'id' );
	$listeners = array();
	foreach ( $programs as $id => $candidate ) {
		$global = ps_pen_paper_physics_program_global( $candidate );
		if ( ! $global || ! $global['enabled'] || ! isset( $global['watch'] ) ||
			'value_changed' !== ( $triggers[ $global['trigger'] ]['event'] ?? null ) ) { continue; }
		$watch = $by_id[ $global['watch'] ] ?? null;
		if ( $watch && in_array( $watch['kind'], array( 'source', 'tag', 'category', 'item', 'bestiary_entry' ), true ) && ! empty( $watch['active'] ) ) {
			$listeners[ $id ] = array( 'program' => $candidate, 'global' => $global, 'watch' => $watch );
		}
	}
	ksort( $listeners, SORT_STRING );
	$queue = array(); $protected = array(); $dice_count = 0; $steps_count = 0;
	$initial_runs = $sequence['global_runs'];
	$initial_runs[] = array( 'priority' => 'before', 'result' => $sequence['result'] );
	foreach ( $initial_runs as $initial ) {
		$touched = array();
		foreach ( $initial['result']['trace'] as $step ) {
			if ( ++$steps_count > 10000 ) {
				return ps_pen_paper_physics_program_error( __( 'Die Wechselwirkungskette überschreitet 10.000 Bausteine. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			if ( 'roll' === $step['type'] ) {
				foreach ( $step['roll']['groups'] as $group ) { $dice_count += count( $group['rolls'] ); }
			}
			if ( 'effect' === $step['type'] ) {
				$touched[ $step['target'] ] = $step['after'];
				if ( $step['before'] !== $step['after'] ) { $queue[] = ps_pen_paper_physics_program_change_event( $step ); }
			}
			if ( 'condition_effect' === $step['type'] ) {
				$key = 'condition:' . $step['role'] . ':' . $step['scope'] . ':' . $step['condition'];
				$touched[ $key ] = 'set' === $step['operation'];
			}
		}
		if ( 'protect' === $initial['priority'] ) {
			foreach ( $touched as $target => $value ) {
				$protected[ $target ] = array( 'value' => $value, 'name' => $initial['result']['program']['name'] );
			}
		}
	}
	$state = $sequence['result']['state']; $runs = array(); $position = 0;
	while ( isset( $queue[ $position ] ) ) {
		$changed_event = $queue[ $position++ ];
		foreach ( $listeners as $id => $listener ) {
			$event = $changed_event;
			$watch = $listener['watch'];
			if ( 'source' === $watch['kind'] ) {
				if ( $watch['value'] !== $event['properties']['target'] ) { continue; }
			} else {
				$parts = explode( ':', $event['properties']['target'], 4 );
				if ( 4 !== count( $parts ) || ! in_array( $parts[0], array( 'item', 'npc' ), true ) ) { continue; }
				$group = 'item' === $parts[0] ? 'items' : 'npcs';
				$entry = $catalogue_sources[ $group ][ $parts[1] ] ?? null;
				if ( ! is_array( $entry ) || ! is_array( $entry['tags'] ?? null ) ) {
					return ps_pen_paper_physics_program_error( __( 'Der Katalogeintrag für die Gruppenwechselwirkung ist nicht verfügbar. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
				}
				if ( 'tag' === $watch['kind'] && ! in_array( $watch['value'], $entry['tags'], true ) ) { continue; }
				if ( 'category' === $watch['kind'] &&
					( ( $watch['scope'] ?? null ) !== $parts[0] || ! in_array( $watch['value'], $entry['categories'], true ) ) ) { continue; }
				if ( 'item' === $watch['kind'] && ( 'item' !== $parts[0] || $watch['value'] !== $parts[1] ) ) { continue; }
				if ( 'bestiary_entry' === $watch['kind'] && ( 'npc' !== $parts[0] || $watch['value'] !== $parts[1] ) ) { continue; }
				$event['tags'] = $entry['tags'];
				$event['kind'] = $entry['kind'];
				$event['categories'] = $entry['categories'];
				$event['entry_tag'] = $entry['entry_tag'];
			}
			if ( count( $runs ) >= 100 ) {
				return ps_pen_paper_physics_program_error( __( 'Die Wechselwirkungskette überschreitet 100 Regelausführungen. Möglicherweise lösen Regeln einander endlos aus; es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			$rolls = null; $expected = null;
			if ( null !== $replay ) {
				$saved = $replay[ count( $runs ) ] ?? null;
				if ( ! is_array( $saved ) || ! is_array( $saved['result']['trace'] ?? null ) ) {
					return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Wechselwirkungsablauf ist unvollständig.', 'ps-pen-paper' ) );
				}
				$rolls = array();
				foreach ( $saved['result']['trace'] as $entry ) {
					if ( ( $entry['type'] ?? null ) === 'roll' ) { $rolls[] = $entry['roll'] ?? null; }
				}
				$expected = count( $saved['result']['trace'] );
			}
			$run = ps_pen_paper_physics_program_preview( $listener['program'], $programs, $facts, $state, $allowed_dice,
				$id, $deadline, $rolls, $expected, $event, $sequence['event_tags'], $allowed_mechanics, false, $symbols );
			if ( is_wp_error( $run ) ) { return $run; }
			$touched = array();
			foreach ( $run['trace'] as $step ) {
				if ( ++$steps_count > 10000 ) {
					return ps_pen_paper_physics_program_error( __( 'Die Wechselwirkungskette überschreitet 10.000 Bausteine. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
				}
				if ( 'roll' === $step['type'] ) {
					foreach ( $step['roll']['groups'] as $group ) { $dice_count += count( $group['rolls'] ); }
					if ( $dice_count > 100 ) { return ps_pen_paper_physics_program_error( __( 'Die Wechselwirkungskette überschreitet die Grenze von insgesamt 100 Würfeln.', 'ps-pen-paper' ) ); }
				}
				if ( 'condition_effect' === $step['type'] ) {
					$target = 'condition:' . $step['role'] . ':' . $step['scope'] . ':' . $step['condition'];
					$after = 'set' === $step['operation'];
				} elseif ( 'effect' === $step['type'] ) {
					$target = $step['target']; $after = $step['after'];
				} else { continue; }
				if ( isset( $protected[ $target ] ) && $after !== $protected[ $target ]['value'] ) {
					return ps_pen_paper_physics_program_step_error( $step['path'], sprintf(
						__( 'Kritischer Konflikt: „%1$s“ würde den durch „%2$s“ geschützten Wert „%3$s“ ändern.', 'ps-pen-paper' ),
						$listener['program']['name'], $protected[ $target ]['name'], $target ) );
				}
				$touched[ $target ] = $after;
				if ( 'effect' === $step['type'] && $step['before'] !== $step['after'] ) { $queue[] = ps_pen_paper_physics_program_change_event( $step ); }
			}
			$state = $run['state'];
			if ( 'protect' === $listener['global']['priority'] ) {
				foreach ( $touched as $target => $value ) { $protected[ $target ] = array( 'value' => $value, 'name' => $listener['program']['name'] ); }
			}
			$runs[] = array( 'id' => $id, 'trigger_id' => $listener['global']['trigger'],
				'trigger' => $triggers[ $listener['global']['trigger'] ], 'priority' => $listener['global']['priority'],
				'event' => $event, 'result' => $run );
		}
	}
	if ( null !== $replay && $runs !== $replay ) {
		return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Wechselwirkungsablauf stimmt nicht mit den Regeln überein.', 'ps-pen-paper' ) );
	}
	$sequence['chain_runs'] = $runs;
	$sequence['final_state'] = $state;
	return $sequence;
}

// This simulation does not authorize sources, write state, or create execution receipts.
function ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event, $facts, $state, $allowed_dice, $program_id = null, $deadline = null, $replay = null, $allowed_mechanics = array( 'sum' ), $legacy_implicit_sum = false, $symbols = array() ) {
	$selected = ps_pen_paper_physics_program_event_selection( $program, $programs, $triggers, $event_tags, $event, $program_id );
	if ( is_wp_error( $selected ) ) { return $selected; }
	if ( null !== $program_id ) { $programs[ $program_id ] = $program; }
	$runs = array(); $protected = array(); $dice_count = 0;
	$selected['local'] = array( 'program' => $program, 'global' => null, 'trigger' => null );
	if ( null !== $replay && ( ! is_array( $replay ) || array_keys( $replay ) !== array_keys( $selected ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die gespeicherte Regelfolge stimmt nicht mit dem Ereignis überein.', 'ps-pen-paper' ) );
	}
	foreach ( $selected as $id => $selection ) {
		$rolls = null; $steps = null;
		if ( null !== $replay ) {
			$record = $replay[ $id ];
			if ( ! is_array( $record ) || array( 'steps', 'rolls' ) !== array_keys( $record ) ||
				! is_int( $record['steps'] ) || $record['steps'] < 0 ||
				! is_array( $record['rolls'] ) || array_values( $record['rolls'] ) !== $record['rolls'] ) {
				return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ablauf oder seine Würfel sind ungültig.', 'ps-pen-paper' ) );
			}
			$rolls = $record['rolls']; $steps = $record['steps'];
		}
		$run = ps_pen_paper_physics_program_preview( $selection['program'], $programs, $facts, $state, $allowed_dice,
			'local' === $id ? $program_id : $id, $deadline, $rolls, $steps, $event, $event_tags, $allowed_mechanics, $legacy_implicit_sum, $symbols );
		if ( is_wp_error( $run ) ) { return $run; }
		$touched = array();
		foreach ( $run['trace'] as $step ) {
			if ( 'roll' === $step['type'] ) {
				foreach ( $step['roll']['groups'] as $group ) { $dice_count += count( $group['rolls'] ); }
				if ( $dice_count > 100 ) {
					return ps_pen_paper_physics_program_error( __( 'Der gemeinsame Ablauf überschreitet die Grenze von insgesamt 100 Würfeln.', 'ps-pen-paper' ) );
				}
			}
			if ( 'condition_effect' === $step['type'] ) {
				$key = 'condition:' . $step['role'] . ':' . $step['scope'] . ':' . $step['condition'];
				$after = 'set' === $step['operation'];
			} elseif ( 'effect' === $step['type'] ) {
				$key = $step['target']; $after = $step['after'];
			} else { continue; }
			if ( isset( $protected[ $key ] ) && $after !== $protected[ $key ]['value'] ) {
				return ps_pen_paper_physics_program_step_error( $step['path'], sprintf(
					__( 'Kritischer Konflikt: „%1$s“ würde den durch „%2$s“ geschützten Wert „%3$s“ ändern. Passe Wirkung oder Auslöser an oder erlaube in der globalen Regel spätere Änderungen.', 'ps-pen-paper' ),
					$selection['program']['name'], $protected[ $key ]['name'], $key
				) );
			}
			$touched[ $key ] = $after;
		}
		$state = $run['state'];
		if ( 'local' === $id ) { $result = $run; continue; }
		if ( 'protect' === $selection['global']['priority'] ) {
			foreach ( $touched as $key => $value ) {
				$protected[ $key ] = array( 'value' => $value, 'name' => $selection['program']['name'] );
			}
		}
		$runs[] = array( 'id' => $id, 'trigger_id' => $selection['global']['trigger'], 'trigger' => $selection['trigger'],
			'priority' => $selection['global']['priority'], 'result' => $run );
	}
	return array( 'event' => $event, 'event_tags' => $event_tags, 'global_runs' => $runs, 'result' => $result );
}

// The caller must persist the complete catalog and validate permissions and field bounds separately.
function ps_pen_paper_physics_program_event_replay( $program, $programs, $triggers, $event_tags, $event, $facts, $state, $allowed_dice, $program_id, $saved, $deadline, $allowed_mechanics = array( 'sum' ), $legacy_implicit_sum = false, $symbols = array(), $catalogue_sources = array() ) {
	if ( ! is_array( $saved ) || ! in_array( array_keys( $saved ), array(
		array( 'event', 'event_tags', 'global_runs', 'result' ),
		array( 'event', 'event_tags', 'global_runs', 'result', 'chain_runs', 'final_state' ),
	), true ) ||
		! is_array( $saved['global_runs'] ) || array_values( $saved['global_runs'] ) !== $saved['global_runs'] ||
		! is_array( $saved['result'] ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ereignisablauf ist ungültig.', 'ps-pen-paper' ) );
	}
	$results = array();
	foreach ( $saved['global_runs'] as $run ) {
		if ( ! is_array( $run ) || array( 'id', 'trigger_id', 'trigger', 'priority', 'result' ) !== array_keys( $run ) ||
			! is_string( $run['id'] ) || ! wp_is_uuid( $run['id'] ) || isset( $results[ $run['id'] ] ) || ! is_array( $run['result'] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die gespeicherte globale Regelfolge ist ungültig.', 'ps-pen-paper' ) );
		}
		$results[ $run['id'] ] = $run['result'];
	}
	$results['local'] = $saved['result']; $replay = array();
	foreach ( $results as $id => $result ) {
		if ( ! isset( $result['trace'] ) || ! is_array( $result['trace'] ) || array_values( $result['trace'] ) !== $result['trace'] ) {
			return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ablauf ist ungültig.', 'ps-pen-paper' ) );
		}
		$rolls = array();
		foreach ( $result['trace'] as $step ) {
			if ( ! is_array( $step ) || ! is_string( $step['type'] ?? null ) ) {
				return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ablauf ist ungültig.', 'ps-pen-paper' ) );
			}
			if ( 'roll' === $step['type'] ) {
				if ( ! isset( $step['roll'] ) ) { return ps_pen_paper_physics_program_error( __( 'Ein gespeicherter Würfelwert fehlt.', 'ps-pen-paper' ) ); }
				$rolls[] = $step['roll'];
			}
		}
		$replay[ $id ] = array( 'steps' => count( $result['trace'] ), 'rolls' => $rolls );
	}
	$result = ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event,
		$facts, $state, $allowed_dice, $program_id, $deadline, $replay, $allowed_mechanics, $legacy_implicit_sum, $symbols );
	if ( is_wp_error( $result ) ) { return $result; }
	if ( isset( $saved['chain_runs'] ) ) {
		if ( ! is_array( $saved['chain_runs'] ) || array_values( $saved['chain_runs'] ) !== $saved['chain_runs'] ) {
			return ps_pen_paper_physics_program_error( __( 'Die gespeicherte Wechselwirkungskette ist ungültig.', 'ps-pen-paper' ) );
		}
		$result = ps_pen_paper_physics_program_chain_preview( $result, $programs, $triggers, $facts, $allowed_dice,
			$deadline, $symbols, $allowed_mechanics, $saved['chain_runs'], $catalogue_sources );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	return $result === $saved ? $result : ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ereignisablauf stimmt nicht mit den eingefrorenen Regeln und Würfeln überein.', 'ps-pen-paper' ) );
}

