<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_physics_program_error( $message ) {
	return new WP_Error( 'physics_program_invalid', $message );
}

function ps_pen_paper_physics_program_step_error( $path, $message ) {
	return new WP_Error( 'physics_program_invalid', $message, array( 'path' => $path ) );
}

function ps_pen_paper_physics_program_functions() {
	return array(
		'value' => __( 'Wert oder Quelle übernehmen', 'ps-pen-paper' ),
		'variable' => __( 'Variable speichern', 'ps-pen-paper' ),
		'math' => __( 'Rechnen', 'ps-pen-paper' ),
		'condition' => __( 'Wenn / sonst', 'ps-pen-paper' ),
		'outcome' => __( 'Ergebnisbereich', 'ps-pen-paper' ),
		'effect' => __( 'Wert verändern', 'ps-pen-paper' ),
		'group_effect' => __( 'Gruppenwerte verändern', 'ps-pen-paper' ),
		'limit' => __( 'Zahlenwert begrenzen', 'ps-pen-paper' ),
		'roll' => __( 'Würfeln', 'ps-pen-paper' ),
		'macro' => __( 'Physikregel aufrufen', 'ps-pen-paper' ),
		'global' => __( 'Globale Regel', 'ps-pen-paper' ),
		'event' => __( 'Ereigniswert abfragen', 'ps-pen-paper' ),
	);
}

function ps_pen_paper_physics_program_scalar( $value ) {
	return is_bool( $value ) || ( is_int( $value ) && abs( $value ) <= 1000000 ) ||
		( is_string( $value ) && strlen( $value ) <= 200 && wp_check_invalid_utf8( $value ) === $value && false === strpos( $value, "\0" ) );
}

function ps_pen_paper_physics_program_key( $key ) {
	return is_string( $key ) && '' !== trim( $key ) && strlen( $key ) <= 200 &&
		wp_check_invalid_utf8( $key ) === $key && false === strpos( $key, "\0" );
}

function ps_pen_paper_physics_program_operand_valid( $operand ) {
	return is_array( $operand ) && array( 'type', 'value' ) === array_keys( $operand ) &&
		( ( 'literal' === $operand['type'] && ps_pen_paper_physics_program_scalar( $operand['value'] ) ) ||
			( in_array( $operand['type'], array( 'source', 'variable' ), true ) && ps_pen_paper_physics_program_key( $operand['value'] ) ) ||
			( 'symbol' === $operand['type'] && is_string( $operand['value'] ) && wp_is_uuid( $operand['value'] ) ) );
}

function ps_pen_paper_physics_program_child_lists( $step ) {
	if ( in_array( $step['type'] ?? null, array( 'condition', 'outcome' ), true ) ) {
		return array( 'then' => $step['then'], 'else' => $step['else'] );
	}
	return array();
}

function ps_pen_paper_physics_program_valid( $program ) {
	if ( ! is_array( $program ) ||
		array_slice( array_keys( $program ), 0, 4 ) !== array( 'version', 'name', 'description', 'steps' ) ||
		array_diff( array_keys( $program ), array( 'version', 'name', 'description', 'steps', 'instance_propagation', 'player_action' ) ) ||
		2 !== $program['version'] || ! is_string( $program['name'] ) || '' === trim( $program['name'] ) ||
		strlen( $program['name'] ) > 200 || sanitize_text_field( $program['name'] ) !== $program['name'] ||
		! is_string( $program['description'] ) || '' === trim( $program['description'] ) ||
		strlen( $program['description'] ) > 2000 || sanitize_textarea_field( $program['description'] ) !== $program['description'] ||
		( array_key_exists( 'instance_propagation', $program ) &&
			! in_array( $program['instance_propagation'], array( 'none', 'operation', 'copy' ), true ) ) ||
		( array_key_exists( 'player_action', $program ) && true !== $program['player_action'] ) ||
		! is_array( $program['steps'] ) || array_values( $program['steps'] ) !== $program['steps'] ) { return false; }
	$lists = array( array( $program['steps'], true ) ); $global_seen = false;
	while ( $lists ) {
		list( $steps, $root ) = array_pop( $lists );
		foreach ( $steps as $step ) {
			if ( ! is_array( $step ) || ! isset( $step['type'] ) || ! is_string( $step['type'] ) ) { return false; }
			switch ( $step['type'] ) {
				case 'value':
					if ( array( 'type', 'operand' ) !== array_keys( $step ) || ! ps_pen_paper_physics_program_operand_valid( $step['operand'] ) ) { return false; }
					break;
				case 'variable':
					if ( array( 'type', 'name' ) !== array_keys( $step ) || ! ps_pen_paper_physics_program_key( $step['name'] ) ) { return false; }
					break;
				case 'math':
					if ( array( 'type', 'operator', 'operand', 'rounding' ) !== array_keys( $step ) ||
						! in_array( $step['operator'], array( 'add', 'subtract', 'multiply', 'divide', 'percent' ), true ) ||
						! ps_pen_paper_physics_program_operand_valid( $step['operand'] ) ||
						! in_array( $step['rounding'], array( 'down', 'nearest', 'up' ), true ) ) { return false; }
					break;
				case 'condition':
					if ( array( 'type', 'operator', 'operand', 'then', 'else' ) !== array_keys( $step ) ||
						! in_array( $step['operator'], array( 'eq', 'neq', 'gt', 'gte', 'lt', 'lte' ), true ) ||
						! ps_pen_paper_physics_program_operand_valid( $step['operand'] ) ||
						! is_array( $step['then'] ) || array_values( $step['then'] ) !== $step['then'] ||
						! is_array( $step['else'] ) || array_values( $step['else'] ) !== $step['else'] ) { return false; }
					$lists[] = array( $step['then'], false ); $lists[] = array( $step['else'], false );
					break;
				case 'outcome':
					if ( array( 'type', 'min', 'max', 'label', 'then', 'else' ) !== array_keys( $step ) ||
						! is_int( $step['min'] ) || abs( $step['min'] ) > 1000000 ||
						! is_int( $step['max'] ) || abs( $step['max'] ) > 1000000 ||
						$step['min'] > $step['max'] ||
						! is_string( $step['label'] ) || '' === trim( $step['label'] ) ||
						strlen( $step['label'] ) > 200 || sanitize_text_field( $step['label'] ) !== $step['label'] ||
						! is_array( $step['then'] ) || array_values( $step['then'] ) !== $step['then'] ||
						! is_array( $step['else'] ) || array_values( $step['else'] ) !== $step['else'] ) { return false; }
					$lists[] = array( $step['then'], false ); $lists[] = array( $step['else'], false );
					break;
				case 'effect':
					$percentage = in_array( $step['operator'] ?? null, array( 'percent_add', 'percent_subtract' ), true );
					if ( ( $percentage ? array( 'type', 'target', 'operator', 'rounding' ) : array( 'type', 'target', 'operator' ) ) !== array_keys( $step ) ||
						( ! ps_pen_paper_physics_program_key( $step['target'] ) &&
							( ! is_string( $step['target'] ) || ! wp_is_uuid( $step['target'] ) ) ) ||
						! in_array( $step['operator'], array( 'set', 'add', 'subtract', 'percent_add', 'percent_subtract' ), true ) ||
						( $percentage && ! in_array( $step['rounding'], array( 'down', 'nearest', 'up' ), true ) ) ) { return false; }
					break;
				case 'group_effect':
					$percentage = in_array( $step['operator'] ?? null, array( 'percent_add', 'percent_subtract' ), true );
					if ( ( $percentage ? array( 'type', 'selectors', 'domain', 'field_type', 'field', 'operator', 'rounding' ) : array( 'type', 'selectors', 'domain', 'field_type', 'field', 'operator' ) ) !== array_keys( $step ) ||
						! is_array( $step['selectors'] ) || array_values( $step['selectors'] ) !== $step['selectors'] ||
						! $step['selectors'] || count( $step['selectors'] ) > 8 ||
						count( array_unique( $step['selectors'], SORT_REGULAR ) ) !== count( $step['selectors'] ) ||
						! in_array( $step['domain'], array( 'item', 'npc' ), true ) ||
						! in_array( $step['field_type'], 'item' === $step['domain'] ? array( 'property' ) : array( 'property', 'value' ), true ) ||
						! ps_pen_paper_physics_program_key( $step['field'] ) ||
						strlen( $step['domain'] . ':' . str_repeat( '0', 36 ) . ':' . $step['field_type'] . ':' . $step['field'] ) > 200 ||
						! in_array( $step['operator'], array( 'set', 'add', 'subtract', 'percent_add', 'percent_subtract' ), true ) ||
						( $percentage && ! in_array( $step['rounding'], array( 'down', 'nearest', 'up' ), true ) ) ) { return false; }
					foreach ( $step['selectors'] as $selector ) {
						if ( ! is_string( $selector ) || ! wp_is_uuid( $selector ) ) { return false; }
					}
					break;
				case 'limit':
					if ( array( 'type', 'min', 'max' ) !== array_keys( $step ) ||
						( null === $step['min'] && null === $step['max'] ) ||
						( null !== $step['min'] && ( ! is_int( $step['min'] ) || abs( $step['min'] ) > 1000000 ) ) ||
						( null !== $step['max'] && ( ! is_int( $step['max'] ) || abs( $step['max'] ) > 1000000 ) ) ||
						( null !== $step['min'] && null !== $step['max'] && $step['min'] > $step['max'] ) ) { return false; }
					break;
				case 'roll':
					$keys = array_keys( $step );
					if ( ! in_array( $keys, array( array( 'type', 'expression' ), array( 'type', 'expression', 'mechanic', 'threshold' ) ), true ) ||
						! is_string( $step['expression'] ) ) { return false; }
					$parsed = ps_pen_paper_parse_dice( $step['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
					if ( is_wp_error( $parsed ) ) { return false; }
					if ( array_key_exists( 'mechanic', $step ) ) {
						if ( ! is_string( $step['mechanic'] ) || ! isset( ps_pen_paper_dice_mechanic_labels()[ $step['mechanic'] ] ) ) { return false; }
						$groups = array();
						foreach ( $parsed['groups'] as $group ) { $groups[] = array( 'sides' => $group['sides'], 'rolls' => array( 1 ) ); }
						if ( is_wp_error( ps_pen_paper_dice_total( $groups, $parsed['modifier'], $step['mechanic'], $step['threshold'] ) ) ) { return false; }
					}
					break;
				case 'macro':
					if ( array( 'type', 'id' ) !== array_keys( $step ) || ! is_string( $step['id'] ) || ! wp_is_uuid( $step['id'] ) ) { return false; }
					break;
				case 'message':
					if ( array( 'type', 'text', 'visibility' ) !== array_keys( $step ) || ! is_string( $step['text'] ) ||
						'' === trim( $step['text'] ) || strlen( $step['text'] ) > 2000 ||
						! in_array( $step['visibility'], array( 'group', 'actor', 'target', 'gm' ), true ) ||
						wp_check_invalid_utf8( $step['text'] ) !== $step['text'] || false !== strpos( $step['text'], "\0" ) ||
						false !== strpos( str_replace( '{Ergebnis}', '', $step['text'] ), '{' ) ||
						false !== strpos( str_replace( '{Ergebnis}', '', $step['text'] ), '}' ) ) { return false; }
					break;
				case 'global':
					if ( ! $root || $global_seen || ! in_array( array_keys( $step ), array(
						array( 'type', 'enabled', 'trigger', 'priority' ),
						array( 'type', 'enabled', 'trigger', 'priority', 'watch' ),
					), true ) ||
						! is_bool( $step['enabled'] ) || ! is_string( $step['trigger'] ) ||
						( '' !== $step['trigger'] && ! wp_is_uuid( $step['trigger'] ) ) ||
						( $step['enabled'] && '' === $step['trigger'] ) ||
						( array_key_exists( 'watch', $step ) && ( ! is_string( $step['watch'] ) || ! wp_is_uuid( $step['watch'] ) ) ) ||
						! in_array( $step['priority'], array( 'protect', 'before' ), true ) ) { return false; }
					$global_seen = true;
					break;
				case 'event':
					if ( array( 'type', 'source', 'key' ) !== array_keys( $step ) ||
						! in_array( $step['source'], array( 'event', 'kind', 'entry_tag', 'tag', 'category', 'property', 'npc_total', 'npc_success', 'changed_before', 'changed_after', 'changed_target' ), true ) ||
						! is_string( $step['key'] ) ||
						( in_array( $step['source'], array( 'tag', 'category', 'property' ), true )
							? ( ! ps_pen_paper_physics_program_key( $step['key'] ) && ! wp_is_uuid( $step['key'] ) )
							: '' !== $step['key'] ) ) { return false; }
					break;
				default:
					return false;
			}
		}
	}
	return true;
}

function ps_pen_paper_physics_program_global( $program ) {
	foreach ( $program['steps'] as $step ) {
		if ( 'global' === $step['type'] ) { return $step; }
	}
	return null;
}

function ps_pen_paper_physics_program_triggers( $document ) {
	$triggers = ps_pen_paper_physics_triggers( $document );
	$id = 'b2000001-0000-4000-8000-000000000001';
	if ( ! isset( $triggers[ $id ] ) ) {
		$triggers[ $id ] = array( 'name' => __( 'Makro manuell ausführen', 'ps-pen-paper' ), 'event' => 'program_execution',
			'tags' => array(), 'property' => '', 'operator' => 'any', 'value' => 0 );
	}
	$id = 'b2000001-0000-4000-8000-000000000002';
	if ( ! isset( $triggers[ $id ] ) ) {
		$triggers[ $id ] = array( 'name' => __( 'Wertänderung', 'ps-pen-paper' ), 'event' => 'value_changed',
			'tags' => array(), 'property' => '', 'operator' => 'any', 'value' => 0 );
	}
	return $triggers;
}

function ps_pen_paper_valid_physics_program_trigger( $trigger ) {
	if ( ! in_array( $trigger['event'] ?? null, array( 'program_execution', 'value_changed' ), true ) ) { return ps_pen_paper_valid_physics_trigger( $trigger ); }
	return is_array( $trigger ) && array( 'name', 'event', 'tags', 'property', 'operator', 'value' ) === array_keys( $trigger ) &&
		is_string( $trigger['name'] ) && '' !== trim( $trigger['name'] ) && strlen( $trigger['name'] ) <= 200 &&
		sanitize_text_field( $trigger['name'] ) === $trigger['name'] && ps_pen_paper_valid_gallery_tags( $trigger['tags'] ) &&
		'' === $trigger['property'] && 'any' === $trigger['operator'] && 0 === $trigger['value'];
}

function ps_pen_paper_physics_program_triggers_valid( $programs, $document ) {
	$triggers = ps_pen_paper_physics_program_triggers( $document );
	foreach ( $programs as $program ) {
		$global = ps_pen_paper_physics_program_global( $program );
		if ( $global && '' !== $global['trigger'] && ! isset( $triggers[ $global['trigger'] ] ) ) { return false; }
		if ( $global && '' !== $global['trigger'] &&
			( ( 'value_changed' === $triggers[ $global['trigger'] ]['event'] ) !== isset( $global['watch'] ) ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_physics_program_validation_error( $program ) {
	if ( ! is_array( $program ) || ! isset( $program['steps'] ) || ! is_array( $program['steps'] ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Physikregel hat ein ungültiges Format.', 'ps-pen-paper' ) );
	}
	$probe = array( 'version' => 2, 'name' => 'Prüfung', 'description' => 'Prüfung', 'steps' => array() );
	$lists = array( array( $program['steps'], 'root' ) );
	while ( $lists ) {
		list( $steps, $path ) = array_pop( $lists );
		$number = 0;
		foreach ( $steps as $step ) {
			$number++;
			$probe['steps'] = array( $step );
			if ( ps_pen_paper_physics_program_valid( $probe ) ) { continue; }
			$step_path = $path . '/' . $number;
			if ( is_array( $step ) && in_array( $step['type'] ?? null, array( 'condition', 'outcome' ), true ) ) {
				foreach ( array( 'else', 'then' ) as $branch ) {
					if ( isset( $step[ $branch ] ) && is_array( $step[ $branch ] ) ) {
						foreach ( $step[ $branch ] as $child ) {
							$probe['steps'] = array( $child );
							if ( ! ps_pen_paper_physics_program_valid( $probe ) ) {
								$lists[] = array( $step[ $branch ], $step_path . '/' . $branch );
								continue 3;
							}
						}
					}
				}
			}
			return ps_pen_paper_physics_program_step_error( $step_path, __( 'Dieser Baustein ist unvollständig oder enthält einen ungültigen Wert.', 'ps-pen-paper' ) );
		}
	}
	return ps_pen_paper_physics_program_error( __( 'Bitte prüfe Name, Beschreibung und das Format der Physikregel.', 'ps-pen-paper' ) );
}

function ps_pen_paper_physics_program_dependencies( $program ) {
	$ids = array(); $lists = array( $program['steps'] );
	while ( $lists ) {
		foreach ( array_pop( $lists ) as $step ) {
			if ( 'macro' === $step['type'] ) { $ids[ $step['id'] ] = true; }
			foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
		}
	}
	return array_keys( $ids );
}

function ps_pen_paper_physics_program_snapshots( $program, $programs, $program_id = null ) {
	if ( ! ps_pen_paper_physics_program_valid( $program ) || ! is_array( $programs ) ||
		( null !== $program_id && ( ! is_string( $program_id ) || ! wp_is_uuid( $program_id ) ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Physikregel enthält ungültige Bausteine.', 'ps-pen-paper' ) );
	}
	if ( null !== $program_id ) { $programs[ $program_id ] = $program; }
	$snapshots = array(); $status = array(); $stack = array();
	foreach ( ps_pen_paper_physics_program_dependencies( $program ) as $id ) { $stack[] = array( $id, false ); }
	while ( $stack ) {
		list( $id, $done ) = array_pop( $stack );
		if ( $done ) { $status[ $id ] = 2; continue; }
		if ( 1 === ( $status[ $id ] ?? 0 ) ) {
			return ps_pen_paper_physics_program_error( __( 'Physikregeln dürfen sich nicht unmittelbar oder mittelbar selbst aufrufen.', 'ps-pen-paper' ) );
		}
		if ( 2 === ( $status[ $id ] ?? 0 ) ) { continue; }
		if ( ! isset( $programs[ $id ] ) || ! ps_pen_paper_physics_program_valid( $programs[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Eine referenzierte Physikregel fehlt oder ist ungültig.', 'ps-pen-paper' ) );
		}
		$snapshots[ $id ] = $programs[ $id ];
		$status[ $id ] = 1; $stack[] = array( $id, true );
		foreach ( ps_pen_paper_physics_program_dependencies( $programs[ $id ] ) as $child ) { $stack[] = array( $child, false ); }
	}
	return $snapshots;
}

function ps_pen_paper_physics_programs_valid( $programs, $allow_external = false ) {
	if ( ! is_array( $programs ) ) { return false; }
	foreach ( $programs as $id => $program ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! ps_pen_paper_physics_program_valid( $program ) ) { return false; }
	}
	$status = array();
	foreach ( $programs as $root => $program ) {
		if ( 2 === ( $status[ $root ] ?? 0 ) ) { continue; }
		$stack = array( array( $root, false ) );
		while ( $stack ) {
			list( $id, $done ) = array_pop( $stack );
			if ( $done ) { $status[ $id ] = 2; continue; }
			if ( 1 === ( $status[ $id ] ?? 0 ) || ! isset( $programs[ $id ] ) ) { return false; }
			if ( 2 === ( $status[ $id ] ?? 0 ) ) { continue; }
			$status[ $id ] = 1;
			$stack[] = array( $id, true );
			foreach ( ps_pen_paper_physics_program_dependencies( $programs[ $id ] ) as $dependency ) {
				if ( $allow_external && ! isset( $programs[ $dependency ] ) ) { continue; }
				$stack[] = array( $dependency, false );
			}
		}
	}
	return true;
}

function ps_pen_paper_save_universe_physics_program( $universe_id, $id, $program, $revision, $epoch = null ) {
	if ( ! is_int( $universe_id ) || ! is_string( $id ) || ( '' !== $id && ! wp_is_uuid( $id ) ) ||
		! is_string( $revision ) || ! ps_pen_paper_physics_program_valid( $program ) ||
		( null !== $epoch && ! is_string( $epoch ) ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Physikregel kann nicht gespeichert werden. Prüfe Name, Beschreibung und Bausteine sowie deine Berechtigung.', 'ps-pen-paper' ) );
	}
	$new = '' === $id;
	if ( $new ) { $id = wp_generate_uuid4(); }
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $id, $new, $program, $revision, $epoch ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Nur die Universumsleitung darf Physikregeln speichern.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( ( null !== $epoch && ps_pen_paper_scope_epoch( $universe_id ) !== $epoch ) || (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$programs = $before['physics_programs'] ?? array();
		if ( ! $new && ! isset( $programs[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die zu bearbeitende Physikregel ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
		}
		if ( $new && isset( $programs[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die Kennung der Physikregel ist bereits vergeben. Bitte versuche es erneut.', 'ps-pen-paper' ) );
		}
		$source_index = ps_pen_paper_physics_source_index( $universe_id );
		if ( is_wp_error( $source_index ) ) { return $source_index; }
		if ( ! ps_pen_paper_physics_program_symbol_refs_valid( $program, $source_index['symbols'] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Eine verwendete Symbolkennung ist nicht mehr verfügbar oder passt nicht zum Baustein.', 'ps-pen-paper' ) );
		}
		$programs[ $id ] = $program;
		if ( ! ps_pen_paper_physics_program_triggers_valid( $programs, $before ) ) {
			return ps_pen_paper_physics_program_error( __( 'Ein Auslöser der globalen Regel ist nicht mehr verfügbar. Wähle einen vorhandenen Auslöser.', 'ps-pen-paper' ) );
		}
		$snapshots = ps_pen_paper_physics_program_snapshots( $program, $programs, $id );
		if ( is_wp_error( $snapshots ) ) { return $snapshots; }
		$after = $before; $after['revision']++; $after['physics_programs'] = $programs;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
	return is_wp_error( $result ) ? $result : $id;
}

function ps_pen_paper_physics_program_operand( $operand, $facts, $state, $variables, $symbols = array() ) {
	if ( 'literal' === $operand['type'] ) { return $operand['value']; }
	$key = $operand['value'];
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
			if ( ! in_array( $event['event'], array( 'item_use', 'game_action' ), true ) || ! array_key_exists( $step['key'], $event['properties'] ) ) { break; }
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
				$touched[ $step['target'] ] = true;
				if ( $step['before'] !== $step['after'] ) { $queue[] = ps_pen_paper_physics_program_change_event( $step ); }
			}
		}
		if ( 'protect' === $initial['priority'] ) {
			foreach ( $touched as $target => $_ ) {
				$protected[ $target ] = array( 'value' => $initial['result']['state'][ $target ], 'name' => $initial['result']['program']['name'] );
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
				if ( 'effect' !== $step['type'] ) { continue; }
				$target = $step['target'];
				if ( isset( $protected[ $target ] ) && $step['after'] !== $protected[ $target ]['value'] ) {
					return ps_pen_paper_physics_program_step_error( $step['path'], sprintf(
						__( 'Kritischer Konflikt: „%1$s“ würde den durch „%2$s“ geschützten Wert „%3$s“ ändern.', 'ps-pen-paper' ),
						$listener['program']['name'], $protected[ $target ]['name'], $target ) );
				}
				$touched[ $target ] = true;
				if ( $step['before'] !== $step['after'] ) { $queue[] = ps_pen_paper_physics_program_change_event( $step ); }
			}
			$state = $run['state'];
			if ( 'protect' === $listener['global']['priority'] ) {
				foreach ( $touched as $target => $_ ) { $protected[ $target ] = array( 'value' => $state[ $target ], 'name' => $listener['program']['name'] ); }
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
			if ( 'effect' !== $step['type'] ) { continue; }
			$key = $step['target'];
			if ( isset( $protected[ $key ] ) && $step['after'] !== $protected[ $key ]['value'] ) {
				return ps_pen_paper_physics_program_step_error( $step['path'], sprintf(
					__( 'Kritischer Konflikt: „%1$s“ würde den durch „%2$s“ geschützten Wert „%3$s“ ändern. Passe Wirkung oder Auslöser an oder erlaube in der globalen Regel spätere Änderungen.', 'ps-pen-paper' ),
					$selection['program']['name'], $protected[ $key ]['name'], $key
				) );
			}
			$touched[ $key ] = true;
		}
		$state = $run['state'];
		if ( 'local' === $id ) { $result = $run; continue; }
		if ( 'protect' === $selection['global']['priority'] ) {
			foreach ( $touched as $key => $_ ) {
				$protected[ $key ] = array( 'value' => $state[ $key ], 'name' => $selection['program']['name'] );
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

function ps_pen_paper_physics_program_libraries( $index ) {
	$fields = array_filter( $index['fields'], static function ( $field ) {
		return in_array( $field['type'], array( 'number', 'attribute', 'resource', 'choice' ), true ) ||
			( 'text' === $field['type'] && ! empty( $field['choices'] ) );
	} );
	$items = array_filter( $index['items'], static function ( $item ) { return ! empty( $item['entry_tag'] ); } );
	$npcs = array_filter( $index['npcs'], static function ( $npc ) { return ! empty( $npc['entry_tag'] ); } );
	$resources = array_filter( $fields, static function ( $field ) { return 'resource' === $field['type']; } );
	$inventory_tags = array();
	foreach ( $index['items'] as $item ) {
		foreach ( $item['tags'] as $tag ) { $inventory_tags[] = $tag; }
	}
	$player_count = 2 + count( $fields ) + count( $resources ) + count( $index['player_slots'] ) +
		count( $items ) + count( array_unique( $inventory_tags ) );
	$tag_sources = array();
	foreach ( array_merge( $index['gallery_tags'], $index['chapter_tags'] ) as $tag ) {
		$tag_sources[] = 'tag:' . $tag;
	}
	foreach ( $index['event_tags'] as $tags ) {
		foreach ( $tags as $tag ) { $tag_sources[] = 'tag:' . $tag; }
	}
	foreach ( array( $index['items'], $index['npcs'] ) as $catalogue ) {
		foreach ( $catalogue as $entry ) {
			foreach ( $entry['tags'] as $tag ) { $tag_sources[] = 'tag:' . $tag; }
			foreach ( $entry['categories'] as $category ) { $tag_sources[] = 'category:' . $category; }
			if ( ! empty( $entry['entry_tag'] ) ) { $tag_sources[] = 'entry_tag:' . $entry['entry_tag']; }
		}
	}
	if ( null !== $index['currency'] ) { $tag_sources[] = 'currency:' . $index['currency']['id']; }
	return array(
		'basic' => array(
			'label' => __( 'Grundbausteine', 'ps-pen-paper' ),
			'description' => __( 'Werte, Variablen, Bedingungen, Würfelergebnisse, Wirkungen und Ausgaben.', 'ps-pen-paper' ),
			'available' => true, 'blocks' => array( 'value', 'variable', 'condition', 'outcome', 'effect', 'message', 'global', 'event' ),
			'source_count' => 0,
		),
		'player' => array(
			'label' => __( 'Figuren', 'ps-pen-paper' ),
			'description' => __( 'Figurenwerte, Ressourcen, Inventar, Ausrüstungsslots und aktive Fortschrittssysteme.', 'ps-pen-paper' ),
			'available' => $player_count > 0, 'blocks' => array( 'value', 'effect' ), 'source_count' => $player_count,
		),
		'math' => array(
			'label' => __( 'Berechnungen', 'ps-pen-paper' ),
			'description' => __( 'Rechenoperationen, Grenzen und konfigurierte Würfel.', 'ps-pen-paper' ),
			'available' => true, 'blocks' => array_merge( array( 'math', 'limit' ), $index['dice'] ? array( 'roll' ) : array() ),
			'source_count' => count( $index['dice'] ),
		),
		'npcs' => array(
			'label' => __( 'Bestiarium', 'ps-pen-paper' ),
			'description' => __( 'Bestiariumseinträge, Eintrags-Tags, Kategorien und Eigenschaften.', 'ps-pen-paper' ),
			'available' => count( $npcs ) > 0, 'blocks' => array( 'value', 'event' ), 'source_count' => count( $npcs ),
		),
		'items' => array(
			'label' => __( 'Gegenstände', 'ps-pen-paper' ),
			'description' => __( 'Gegenstandsvorlagen, Eintrags-Tags, Kategorien und Eigenschaften.', 'ps-pen-paper' ),
			'available' => count( $items ) > 0, 'blocks' => array( 'value', 'event' ), 'source_count' => count( $items ),
		),
		'tags' => array(
			'label' => __( 'Tags', 'ps-pen-paper' ),
			'description' => __( 'Universums-, Kapitel-, Katalog- und Ereignis-Tags.', 'ps-pen-paper' ),
			'available' => true, 'blocks' => array( 'value', 'event' ), 'source_count' => count( array_unique( $tag_sources ) ),
		),
		'currency' => array(
			'label' => __( 'Währung', 'ps-pen-paper' ),
			'description' => __( 'Währungsdefinition dieses Universums.', 'ps-pen-paper' ),
			'available' => null !== $index['currency'], 'blocks' => array( 'value' ), 'source_count' =>
				null !== $index['currency'] ? 1 : 0,
		),
		'time' => array(
			'label' => __( 'Universumszeit', 'ps-pen-paper' ),
			'description' => __( 'Aktuelle Werte der Zeiteinheiten und Zyklen.', 'ps-pen-paper' ),
			'available' => ! empty( $index['time_sources'] ), 'blocks' => array( 'value' ),
			'source_count' => count( $index['time_sources'] ?? array() ),
		),
	);
}

function ps_pen_paper_physics_symbol_key( $kind, $scope, $key ) {
	return $kind . '|' . $scope . '|' . rtrim( strtr( base64_encode( $key ), '+/', '-_' ), '=' );
}

function ps_pen_paper_physics_symbol_candidates( $index, $document ) {
	$candidates = array();
	$add = static function ( $kind, $scope, $key, $label, $relation = null ) use ( &$candidates ) {
		$label = sanitize_text_field( $label );
		if ( strlen( $label ) > 200 ) {
			$label = substr( $label, 0, 200 );
			while ( '' !== $label && wp_check_invalid_utf8( $label ) !== $label ) { $label = substr( $label, 0, -1 ); }
		}
		if ( '' === trim( $label ) ) { $label = __( 'Symbol', 'ps-pen-paper' ); }
		$identity = ps_pen_paper_physics_symbol_key( $kind, $scope, $key );
		if ( ! isset( $candidates[ $identity ] ) ) {
			$candidates[ $identity ] = array(
				'kind' => $kind, 'scope' => $scope, 'label' => $label, 'key' => $key, 'relations' => array(),
			);
		}
		if ( null !== $relation && ! in_array( $relation, $candidates[ $identity ]['relations'], true ) ) {
			$candidates[ $identity ]['relations'][] = $relation;
		}
	};
	foreach ( array(
		'item' => __( 'Gegenstände', 'ps-pen-paper' ),
		'npc' => __( 'Bestiarium', 'ps-pen-paper' ),
		'event' => __( 'Spielereignisse', 'ps-pen-paper' ),
		'physics_rule' => __( 'Physikregeln', 'ps-pen-paper' ),
		'trigger' => __( 'Auslöser', 'ps-pen-paper' ),
		'source' => __( 'Quellen', 'ps-pen-paper' ),
		'category' => __( 'Kategorien', 'ps-pen-paper' ),
		'tag' => __( 'Tags', 'ps-pen-paper' ),
	) as $key => $label ) {
		$add( 'group', 'universe', $key, $label );
	}
	$source = static function ( $key, $label, $relation = null ) use ( $add ) {
		if ( ps_pen_paper_physics_program_key( $key ) ) { $add( 'source', 'runtime', $key, $label, $relation ); }
	};
	$source( 'actor:inventory:action_item:amount', __( 'Aktionsgegenstand · Anzahl (0 oder 1)', 'ps-pen-paper' ) );
	// Possession predicates remain meaningful after their catalogue entry is retired.
	foreach ( $document['physics_symbols'] ?? array() as $record ) {
		if ( 0 === strpos( $record['scope'], 'scope-' ) ) {
			foreach ( $record['keys'] as $key ) { $add( $record['kind'], $record['scope'], $key, $record['label'] ); }
			continue;
		}
		if ( 'source' !== $record['kind'] || 'runtime' !== $record['scope'] ) { continue; }
		foreach ( $record['keys'] as $key ) {
			if ( preg_match( '/^(actor|target):inventory:instance:[a-f0-9-]{36}:/D', $key ) ) { $source( $key, $record['label'] ); continue; }
			if ( preg_match( '/^(actor|target):inventory:(entry|tag|category):(.+)$/D', $key, $match ) &&
				( 'entry' === $match[2] ? wp_is_uuid( $match[3] ) : ps_pen_paper_valid_gallery_tags( array( $match[3] ) ) ) ) {
				$source( $key, $record['label'] );
			}
		}
	}
	foreach ( $index['time_sources'] ?? array() as $time_source ) {
		$source( $time_source['key'], $time_source['label'] );
	}
	foreach ( array( 'actor' => __( 'Handelnde Figur', 'ps-pen-paper' ), 'target' => __( 'Betroffene Figur', 'ps-pen-paper' ) ) as $role => $caption ) {
		$source( $role . ':name', $caption . ' · ' . __( 'Name', 'ps-pen-paper' ) );
		$source( $role . ':avatar:present', $caption . ' · ' . __( 'Avatar vorhanden', 'ps-pen-paper' ) );
		$source( $role . ':map:x', $caption . ' · ' . __( 'Marker X (Prozent × 100)', 'ps-pen-paper' ) );
		$source( $role . ':map:y', $caption . ' · ' . __( 'Marker Y (Prozent × 100)', 'ps-pen-paper' ) );
	}
	$source( 'table:map:present', __( 'Rastertisch · veröffentlichte Karte vorhanden', 'ps-pen-paper' ) );
	$source( 'table:map:grid', __( 'Rastertisch · Zellgröße in Pixeln', 'ps-pen-paper' ) );
	$source( 'table:map:distance100', __( 'Rastertisch · Luftlinie in Hundertstel Rasterzellen (aufgerundet)', 'ps-pen-paper' ) );
	$object_properties = array(); $object_tags = array(); $object_categories = array();
	foreach ( $index['items'] as $entry ) {
		foreach ( $entry['properties'] as $property => $value ) { $object_properties[ $property ] = true; }
		foreach ( $entry['tags'] as $tag ) { $object_tags[ $tag ] = true; }
		foreach ( $entry['categories'] ?? array() as $category ) { $object_categories[ $category ] = true; }
	}
	$source( 'target:map:object:present', __( 'Kartenobjekt · vorhanden', 'ps-pen-paper' ) );
	foreach ( array_keys( $object_properties ) as $property ) {
		$source( 'target:map:object:property:' . $property, __( 'Kartenobjekt · Eigenschaft: ', 'ps-pen-paper' ) . $property );
	}
	foreach ( array_keys( $object_tags ) as $tag ) { $source( 'target:map:object:tag:' . $tag, __( 'Kartenobjekt · Tag: ', 'ps-pen-paper' ) . $tag ); }
	foreach ( array_keys( $object_categories ) as $category ) { $source( 'target:map:object:category:' . $category, __( 'Kartenobjekt · Kategorie: ', 'ps-pen-paper' ) . $category ); }
	foreach ( $index['fields'] as $field ) {
		if ( ps_pen_paper_physics_choice_field( $field ) ) {
			$source( 'choice:actor:' . $field['id'], __( 'Handelnde Figur · Auswahl · ', 'ps-pen-paper' ) . $field['label'] );
			$source( 'choice:target:' . $field['id'], __( 'Betroffene Figur · Auswahl · ', 'ps-pen-paper' ) . $field['label'] );
			continue;
		}
		if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ) { continue; }
		$source( 'actor:' . $field['id'], __( 'Handelnde Figur · ', 'ps-pen-paper' ) . $field['label'] );
		$source( 'target:' . $field['id'], __( 'Betroffene Figur · ', 'ps-pen-paper' ) . $field['label'] );
		if ( 'resource' === $field['type'] ) {
			$source( 'actor:resource:' . $field['id'] . ':maximum', $field['label'] . ' · ' . __( 'Maximum', 'ps-pen-paper' ) );
		}
	}
	foreach ( $index['player_slots'] as $id => $slot ) {
		$source( 'actor:slot:' . $id . ':occupied', sprintf( __( 'Ausrüstungsslot · %s · belegt', 'ps-pen-paper' ), $slot['label'] ) );
		$source( 'target:slot:' . $id . ':occupied', sprintf( __( 'Betroffene Figur · Ausrüstungsslot · %s · belegt', 'ps-pen-paper' ), $slot['label'] ) );
	}
	foreach ( $index['items'] as $entry ) {
		if ( empty( $entry['entry_tag'] ) ) { continue; }
		foreach ( $index['player_slots'] as $slot_id => $slot ) {
			if ( $slot['kind'] !== $entry['kind'] ) { continue; }
			foreach ( array( 'actor', 'target' ) as $role ) {
				foreach ( ps_pen_paper_physics_slot_item_sources( $role, $slot_id, $entry ) as $key => $label ) { $source( $key, $label ); }
			}
		}
		$source( 'item:' . $entry['entry_tag'] . ':entry_tag', $entry['name'] . ' · ' . __( 'Eintrags-Tag', 'ps-pen-paper' ),
			array( 'entry_id' => $entry['entry_tag'] ) );
		foreach ( $entry['properties'] as $name => $value ) {
			$source( 'item:' . $entry['entry_tag'] . ':property:' . $name,
				$entry['name'] . ' · ' . __( 'Eigenschaft: ', 'ps-pen-paper' ) . $name, array( 'entry_id' => $entry['entry_tag'] ) );
		}
		foreach ( $entry['tags'] as $tag ) {
			$source( 'item:' . $entry['entry_tag'] . ':tag:' . $tag,
				$entry['name'] . ' · ' . __( 'Tag: ', 'ps-pen-paper' ) . $tag, array( 'entry_id' => $entry['entry_tag'] ) );
			$source( 'actor:inventory:tag:' . $tag, __( 'Inventar · Tag ', 'ps-pen-paper' ) . $tag );
			$source( 'target:inventory:tag:' . $tag, __( 'Betroffene Figur · Inventar · Tag ', 'ps-pen-paper' ) . $tag );
		}
		foreach ( $entry['categories'] ?? array() as $category ) {
			$source( 'actor:inventory:category:' . $category, __( 'Inventar · Kategorie ', 'ps-pen-paper' ) . $category );
			$source( 'target:inventory:category:' . $category, __( 'Betroffene Figur · Inventar · Kategorie ', 'ps-pen-paper' ) . $category );
		}
		$source( 'actor:inventory:entry:' . $entry['entry_tag'],
			__( 'Inventar · ', 'ps-pen-paper' ) . $entry['name'], array( 'entry_id' => $entry['entry_tag'] ) );
		$source( 'target:inventory:entry:' . $entry['entry_tag'],
			__( 'Betroffene Figur · Inventar · ', 'ps-pen-paper' ) . $entry['name'], array( 'entry_id' => $entry['entry_tag'] ) );
	}
	foreach ( $index['npcs'] as $entry ) {
		if ( empty( $entry['entry_tag'] ) ) { continue; }
		$source( 'npc:' . $entry['entry_tag'] . ':entry_tag', $entry['name'] . ' · ' . __( 'Eintrags-Tag', 'ps-pen-paper' ),
			array( 'entry_id' => $entry['entry_tag'] ) );
		if ( null !== $entry['level'] ) {
			$source( 'npc:' . $entry['entry_tag'] . ':level', $entry['name'] . ' · ' . __( 'Stufe', 'ps-pen-paper' ),
				array( 'entry_id' => $entry['entry_tag'] ) );
		}
		foreach ( array( 'properties' => __( 'Eigenschaft: ', 'ps-pen-paper' ), 'values' => __( 'Wert: ', 'ps-pen-paper' ) ) as $field_group => $caption ) {
			foreach ( $entry[ $field_group ] as $field ) {
				$source( 'npc:' . $entry['entry_tag'] . ':' . ( 'values' === $field_group ? 'value' : 'property' ) . ':' . $field['label'],
					$entry['name'] . ' · ' . $caption . $field['label'], array( 'entry_id' => $entry['entry_tag'] ) );
			}
		}
		foreach ( $entry['tags'] as $tag ) {
			$source( 'npc:' . $entry['entry_tag'] . ':tag:' . $tag,
				$entry['name'] . ' · ' . __( 'Tag: ', 'ps-pen-paper' ) . $tag, array( 'entry_id' => $entry['entry_tag'] ) );
		}
	}
	foreach ( array_merge( $index['gallery_tags'], $index['chapter_tags'] ) as $tag ) {
		$add( 'tag', 'universe', $tag, $tag );
	}
	foreach ( $index['event_tags'] as $event => $tags ) {
		foreach ( $tags as $tag ) { $add( 'tag', 'universe', $tag, $tag, array( 'event_type' => $event ) ); }
	}
	foreach ( array( 'item' => $index['items'], 'npc' => $index['npcs'] ) as $domain => $entries ) {
		foreach ( $entries as $entry ) {
			foreach ( $entry['tags'] as $tag ) {
				$add( 'tag', 'universe', $tag, $tag, ! empty( $entry['entry_tag'] ) ? array( 'entry_id' => $entry['entry_tag'] ) : null );
			}
			foreach ( $entry['categories'] as $category ) {
				$add( 'category', $domain, $category, $category,
					! empty( $entry['entry_tag'] ) ? array( 'entry_id' => $entry['entry_tag'] ) : null );
			}
		}
		foreach ( $index['categories'][ $domain ] as $category ) {
			$add( 'category', $domain, $category, $category );
		}
	}
	foreach ( ps_pen_paper_physics_triggers( $document ) as $trigger_id => $trigger ) {
		foreach ( array_merge( $trigger['tags'], $trigger['any_tags'] ?? array(), $trigger['exclude_tags'] ?? array() ) as $tag ) {
			$add( 'tag', 'universe', $tag, $tag, array( 'trigger_id' => $trigger_id ) );
		}
		foreach ( $trigger['categories'] ?? array() as $category ) {
			$scope = 'item_use' === $trigger['event'] ? 'item' : 'npc';
			$add( 'category', $scope, $category, $category, array( 'trigger_id' => $trigger_id ) );
		}
	}
	$registered = $document['physics_symbols'] ?? array();
	$walk = static function ( $steps ) use ( &$walk, $add, $registered ) {
		foreach ( $steps as $step ) {
			$symbol_ids = array();
			if ( isset( $step['operand'] ) && 'symbol' === $step['operand']['type'] ) {
				$symbol_ids[] = $step['operand']['value'];
			}
			if ( 'group_effect' === $step['type'] ) { $symbol_ids = array_merge( $symbol_ids, $step['selectors'] ); }
			if ( 'event' === $step['type'] && wp_is_uuid( $step['key'] ) ) { $symbol_ids[] = $step['key']; }
			foreach ( $symbol_ids as $symbol_id ) {
				$record = $registered[ $symbol_id ] ?? null;
				if ( ! $record || ! in_array( $record['kind'], array( 'tag', 'category' ), true ) ) { continue; }
				foreach ( $record['keys'] as $key ) { $add( $record['kind'], $record['scope'], $key, $record['label'] ); }
			}
			if ( 'event' === $step['type'] && in_array( $step['source'], array( 'tag', 'category' ), true ) ) {
				if ( wp_is_uuid( $step['key'] ) ) {
					continue;
				} elseif ( 'category' === $step['source'] ) {
					$add( 'category', 'item', $step['key'], $step['key'] );
					$add( 'category', 'npc', $step['key'], $step['key'] );
				} else {
					$add( 'tag', 'universe', $step['key'], $step['key'] );
				}
			}
			foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $walk( $child_steps ); }
		}
	};
	foreach ( $document['physics_programs'] ?? array() as $program ) { $walk( $program['steps'] ); }
	return $candidates;
}

function ps_pen_paper_physics_symbol_registry_lookup( $registry ) {
	$lookup = array();
	foreach ( $registry as $id => $symbol ) {
		foreach ( $symbol['keys'] as $key ) {
			$lookup[ ps_pen_paper_physics_symbol_key( $symbol['kind'], $symbol['scope'], $key ) ] = $id;
		}
	}
	return $lookup;
}

function ps_pen_paper_physics_symbol_index( $index, $document ) {
	$registry = $document['physics_symbols'] ?? array();
	$lookup = ps_pen_paper_physics_symbol_registry_lookup( $registry );
	$candidates = ps_pen_paper_physics_symbol_candidates( $index, $document );
	$sync_required = (bool) array_diff_key( $candidates, $lookup );
	$symbols = array();
	$add = static function ( $symbol ) use ( &$symbols ) {
		if ( isset( $symbols[ $symbol['id'] ] ) && $symbols[ $symbol['id'] ] !== $symbol ) {
			return new WP_Error( 'physics_symbol_collision', __( 'Zwei Engine-Symbole verwenden dieselbe Kennung.', 'ps-pen-paper' ) );
		}
		$symbols[ $symbol['id'] ] = $symbol;
		return true;
	};
	foreach ( $registry as $id => $record ) {
		$candidate = null;
		foreach ( $record['keys'] as $key ) {
			$identity = ps_pen_paper_physics_symbol_key( $record['kind'], $record['scope'], $key );
			if ( isset( $candidates[ $identity ] ) ) { $candidate = $candidates[ $identity ]; break; }
		}
		$group_key = 'source' === $record['kind'] ? 'source' : ( 'category' === $record['kind'] ? 'category' : 'tag' );
		$group_id = 'group' === $record['kind'] ? null :
			( $lookup[ ps_pen_paper_physics_symbol_key( 'group', 'universe', $group_key ) ] ?? null );
		$result = $add( array(
			'id' => $id, 'kind' => $record['kind'], 'scope' => $record['scope'],
			'label' => $record['label'], 'value' => in_array( $record['kind'], array( 'source', 'tag', 'category', 'group' ), true )
				? $record['keys'][0] : $record['label'],
			'aliases' => array_values( array_diff( $record['keys'], array( $record['keys'][0] ) ) ),
			'active' => null !== $candidate, 'groups' => $group_id ? array( $group_id ) : array(),
			'relations' => $candidate['relations'] ?? array(),
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	$group_ids = array();
	foreach ( $registry as $id => $record ) {
		if ( 'group' === $record['kind'] ) { $group_ids[ $record['keys'][0] ] = $id; }
	}
	foreach ( $index['items'] as $entry ) {
		if ( empty( $entry['entry_tag'] ) ) { continue; }
		$relations = array();
		foreach ( $entry['tags'] as $tag ) {
			$tag_id = $lookup[ ps_pen_paper_physics_symbol_key( 'tag', 'universe', $tag ) ] ?? null;
			if ( $tag_id ) { $relations['tags'][] = $tag_id; }
		}
		foreach ( $entry['categories'] as $category ) {
			$category_id = $lookup[ ps_pen_paper_physics_symbol_key( 'category', 'item', $category ) ] ?? null;
			if ( $category_id ) { $relations['categories'][] = $category_id; }
		}
		$result = $add( array(
			'id' => $entry['entry_tag'], 'kind' => 'item', 'scope' => 'catalogue', 'label' => $entry['name'],
			'value' => $entry['entry_tag'], 'aliases' => array(), 'active' => true,
			'groups' => isset( $group_ids['item'] ) ? array( $group_ids['item'] ) : array(), 'relations' => $relations,
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( $index['npcs'] as $entry ) {
		if ( empty( $entry['entry_tag'] ) ) { continue; }
		$relations = array();
		foreach ( $entry['tags'] as $tag ) {
			$tag_id = $lookup[ ps_pen_paper_physics_symbol_key( 'tag', 'universe', $tag ) ] ?? null;
			if ( $tag_id ) { $relations['tags'][] = $tag_id; }
		}
		foreach ( $entry['categories'] as $category ) {
			$category_id = $lookup[ ps_pen_paper_physics_symbol_key( 'category', 'npc', $category ) ] ?? null;
			if ( $category_id ) { $relations['categories'][] = $category_id; }
		}
		$result = $add( array(
			'id' => $entry['entry_tag'], 'kind' => 'bestiary_entry', 'scope' => 'catalogue', 'label' => $entry['name'],
			'value' => $entry['entry_tag'], 'aliases' => array(), 'active' => true,
			'groups' => isset( $group_ids['npc'] ) ? array( $group_ids['npc'] ) : array(), 'relations' => $relations,
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( $document['physics_programs'] ?? array() as $id => $program ) {
		$relations = array();
		$dependencies = ps_pen_paper_physics_program_dependencies( $program );
		if ( $dependencies ) { $relations['calls'] = $dependencies; }
		$global = ps_pen_paper_physics_program_global( $program );
		if ( $global && $global['enabled'] ) { $relations['triggers'] = array( $global['trigger'] ); }
		$result = $add( array(
			'id' => $id, 'kind' => 'physics_rule', 'scope' => 'universe', 'label' => $program['name'],
			'value' => $id, 'aliases' => array(), 'active' => true,
			'groups' => isset( $group_ids['physics_rule'] ) ? array( $group_ids['physics_rule'] ) : array(), 'relations' => $relations,
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( ps_pen_paper_physics_triggers( $document ) as $id => $trigger ) {
		$result = $add( array(
			'id' => $id, 'kind' => 'event_trigger', 'scope' => 'universe', 'label' => $trigger['name'],
			'value' => $id, 'aliases' => array(), 'active' => true,
			'groups' => isset( $group_ids['trigger'] ) ? array( $group_ids['trigger'] ) : array(),
			'relations' => array( 'event' => $trigger['event'] ),
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( $symbols as $id => $symbol ) {
		if ( in_array( $symbol['kind'], array( 'tag', 'category' ), true ) ) {
			$symbols[ $id ]['members'] = array(); $symbols[ $id ]['missing_members'] = array();
		}
	}
	foreach ( $symbols as $symbol ) {
		if ( ! in_array( $symbol['kind'], array( 'item', 'bestiary_entry' ), true ) ) { continue; }
		$member = ( 'item' === $symbol['kind'] ? 'item:' : 'npc:' ) . $symbol['value'];
		foreach ( array_merge( $symbol['relations']['tags'] ?? array(), $symbol['relations']['categories'] ?? array() ) as $selector ) {
			if ( isset( $symbols[ $selector ]['members'] ) ) { $symbols[ $selector ]['members'][] = $member; }
		}
	}
	foreach ( $symbols as &$symbol ) {
		if ( isset( $symbol['members'] ) ) {
			$symbol['members'] = array_values( array_unique( $symbol['members'] ) );
			sort( $symbol['members'], SORT_STRING );
		}
	}
	unset( $symbol );
	foreach ( array( 'item' => $index['items'], 'npc' => $index['npcs'] ) as $domain => $entries ) {
		foreach ( $entries as $record_id => $entry ) {
			if ( ! empty( $entry['entry_tag'] ) ) { continue; }
			foreach ( array( 'tag' => $entry['tags'], 'category' => $entry['categories'] ) as $kind => $values ) {
				foreach ( $values as $value ) {
					$id = $lookup[ ps_pen_paper_physics_symbol_key( $kind, 'tag' === $kind ? 'universe' : $domain, $value ) ] ?? null;
					if ( $id && isset( $symbols[ $id ]['missing_members'] ) ) {
						$symbols[ $id ]['missing_members'][] = $domain . ':' . $record_id;
					}
				}
			}
		}
	}
	foreach ( $symbols as &$symbol ) {
		if ( isset( $symbol['missing_members'] ) ) {
			$symbol['missing_members'] = array_values( array_unique( $symbol['missing_members'] ) );
			sort( $symbol['missing_members'], SORT_STRING );
		}
	}
	unset( $symbol );
	usort( $symbols, static function ( $left, $right ) {
		return array( $left['kind'], $left['label'], $left['id'] ) <=> array( $right['kind'], $right['label'], $right['id'] );
	} );
	return array( 'symbols' => $symbols, 'sync_required' => $sync_required );
}

function ps_pen_paper_physics_program_symbol_refs_valid( $program, $symbols ) {
	if ( ! is_array( $program ) || ! is_array( $symbols ) ) { return false; }
	$by_id = array_column( $symbols, null, 'id' );
	$lists = array( $program['steps'] ?? array() );
	while ( $lists ) {
		foreach ( array_pop( $lists ) as $step ) {
			if ( isset( $step['operand'] ) && 'symbol' === $step['operand']['type'] ) {
				$symbol = $by_id[ $step['operand']['value'] ] ?? null;
				if ( ! $symbol || ! in_array( $symbol['kind'], array( 'source', 'tag', 'category', 'group', 'item', 'bestiary_entry', 'physics_rule', 'event_trigger' ), true ) ||
					( ! in_array( $symbol['kind'], array( 'tag', 'category' ), true ) && empty( $symbol['active'] ) ) ) {
					return false;
				}
			}
			if ( 'effect' === $step['type'] && wp_is_uuid( $step['target'] ) ) {
				$symbol = $by_id[ $step['target'] ] ?? null;
				if ( ! $symbol || 'source' !== $symbol['kind'] || empty( $symbol['active'] ) ) { return false; }
			}
			if ( 'group_effect' === $step['type'] ) {
				foreach ( $step['selectors'] as $id ) {
					$symbol = $by_id[ $id ] ?? null;
					if ( ! $symbol || ! in_array( $symbol['kind'], array( 'tag', 'category' ), true ) ||
						empty( $symbol['active'] ) || ! isset( $symbol['members'], $symbol['missing_members'] ) ||
						( 'category' === $symbol['kind'] && ( $symbol['scope'] ?? null ) !== $step['domain'] ) ) { return false; }
				}
			}
			if ( 'global' === $step['type'] && isset( $step['watch'] ) ) {
				$symbol = $by_id[ $step['watch'] ] ?? null;
				if ( ! $symbol || ! in_array( $symbol['kind'], array( 'source', 'tag', 'category', 'item', 'bestiary_entry' ), true ) ||
					empty( $symbol['active'] ) || ( 'category' === $symbol['kind'] && ! in_array( $symbol['scope'] ?? null, array( 'item', 'npc' ), true ) ) ) { return false; }
			}
			if ( 'event' === $step['type'] && in_array( $step['source'], array( 'tag', 'category' ), true ) &&
				wp_is_uuid( $step['key'] ) ) {
				$symbol = $by_id[ $step['key'] ] ?? null;
				if ( ! $symbol || $step['source'] !== $symbol['kind'] ) { return false; }
			}
			foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
		}
	}
	return true;
}

function ps_pen_paper_physics_program_symbols_valid( $symbols ) {
	if ( ! is_array( $symbols ) || array_values( $symbols ) !== $symbols ) { return false; }
	$ids = array();
	foreach ( $symbols as $symbol ) {
		if ( ! is_array( $symbol ) || ! is_string( $symbol['id'] ?? null ) || ! wp_is_uuid( $symbol['id'] ) ||
			isset( $ids[ $symbol['id'] ] ) || ! in_array( $symbol['kind'] ?? null,
				array( 'source', 'tag', 'category', 'group', 'item', 'bestiary_entry', 'physics_rule', 'event_trigger' ), true ) ||
			! ps_pen_paper_physics_program_key( $symbol['value'] ?? null ) || ! is_bool( $symbol['active'] ?? null ) ) { return false; }
		if ( isset( $symbol['members'] ) ) {
			if ( ! in_array( $symbol['kind'], array( 'tag', 'category' ), true ) || ! is_array( $symbol['members'] ) ||
				array_values( $symbol['members'] ) !== $symbol['members'] || ! is_array( $symbol['aliases'] ?? null ) ||
				array_values( $symbol['aliases'] ) !== $symbol['aliases'] || count( $symbol['aliases'] ) > 999 ) { return false; }
			foreach ( $symbol['aliases'] as $alias ) {
				if ( ! ps_pen_paper_valid_gallery_tags( array( $alias ) ) ) { return false; }
			}
			$sorted = $symbol['members']; sort( $sorted, SORT_STRING );
			if ( $sorted !== $symbol['members'] || count( array_unique( $sorted ) ) !== count( $sorted ) ) { return false; }
			foreach ( $sorted as $member ) {
				if ( ! is_string( $member ) || ! preg_match( '/^(item|npc):([0-9a-f-]{36})$/iD', $member, $match ) || ! wp_is_uuid( $match[2] ) ) { return false; }
			}
			if ( ! is_array( $symbol['missing_members'] ?? null ) ||
				array_values( $symbol['missing_members'] ) !== $symbol['missing_members'] ) { return false; }
			$missing = $symbol['missing_members']; sort( $missing, SORT_STRING );
			if ( $missing !== $symbol['missing_members'] || count( array_unique( $missing ) ) !== count( $missing ) ) { return false; }
			foreach ( $missing as $member ) {
				if ( ! is_string( $member ) || ! preg_match( '/^(item|npc):[1-9][0-9]*$/D', $member ) ) { return false; }
			}
		}
		$ids[ $symbol['id'] ] = true;
	}
	return true;
}

function ps_pen_paper_physics_program_symbol_snapshot( $program, $programs, $symbols ) {
	if ( ! ps_pen_paper_physics_program_valid( $program ) || ! ps_pen_paper_physics_programs_valid( $programs ) ||
		! ps_pen_paper_physics_program_symbols_valid( $symbols ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Regeln oder der Symbolindex sind ungültig.', 'ps-pen-paper' ) );
	}
	$by_id = array_column( $symbols, null, 'id' );
	$referenced = array(); $category_watches = array(); $group_selectors = array();
	foreach ( array_merge( array( $program ), array_values( $programs ) ) as $candidate ) {
		if ( ! ps_pen_paper_physics_program_symbol_refs_valid( $candidate, $symbols ) ) {
			return ps_pen_paper_physics_program_error( __( 'Eine verwendete Symbolkennung fehlt oder passt nicht zum Baustein.', 'ps-pen-paper' ) );
		}
		$lists = array( $candidate['steps'] );
		while ( $lists ) {
			foreach ( array_pop( $lists ) as $step ) {
				if ( isset( $step['operand'] ) && 'symbol' === $step['operand']['type'] ) {
					$referenced[ $step['operand']['value'] ] = true;
				}
				if ( 'effect' === $step['type'] && wp_is_uuid( $step['target'] ) ) { $referenced[ $step['target'] ] = true; }
				if ( 'group_effect' === $step['type'] ) {
					if ( ps_pen_paper_physics_program_group_missing_members( $step, $by_id ) ) {
						return ps_pen_paper_physics_program_error( __( 'Ein passender Gruppeneintrag hat kein Eintrags-Tag. Speichere ihn erneut; es wurde nichts übernommen.', 'ps-pen-paper' ) );
					}
					foreach ( $step['selectors'] as $id ) { $referenced[ $id ] = true; $group_selectors[ $id ] = true; }
				}
				if ( 'global' === $step['type'] && isset( $step['watch'] ) ) {
					$referenced[ $step['watch'] ] = true;
					if ( 'category' === $by_id[ $step['watch'] ]['kind'] ) { $category_watches[ $step['watch'] ] = true; }
				}
				if ( 'event' === $step['type'] && in_array( $step['source'], array( 'tag', 'category' ), true ) && wp_is_uuid( $step['key'] ) ) {
					$referenced[ $step['key'] ] = true;
				}
				foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
			}
		}
	}
	ksort( $referenced, SORT_STRING );
	$snapshot = array();
	foreach ( $referenced as $id => $_ ) {
		$symbol = $by_id[ $id ];
		$entry = array( 'id' => $id, 'kind' => $symbol['kind'], 'value' => $symbol['value'], 'active' => $symbol['active'] );
		if ( isset( $category_watches[ $id ] ) || ( isset( $group_selectors[ $id ] ) && 'category' === $symbol['kind'] ) ) { $entry['scope'] = $symbol['scope']; }
		if ( isset( $group_selectors[ $id ] ) ) {
			$entry['aliases'] = $symbol['aliases']; $entry['members'] = $symbol['members'];
			$entry['missing_members'] = $symbol['missing_members'];
		}
		$snapshot[] = $entry;
	}
	return $snapshot;
}

function ps_pen_paper_physics_reconcile_symbols( $index, $document ) {
	$registry = $document['physics_symbols'] ?? array();
	$lookup = ps_pen_paper_physics_symbol_registry_lookup( $registry );
	$reserved_ids = array_fill_keys( array_merge(
		array_keys( $registry ),
		array_keys( $document['physics_programs'] ?? array() ),
		array_keys( ps_pen_paper_physics_triggers( $document ) )
	), true );
	foreach ( array( $index['items'], $index['npcs'] ) as $entries ) {
		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['entry_tag'] ) ) { $reserved_ids[ $entry['entry_tag'] ] = true; }
		}
	}
	foreach ( ps_pen_paper_physics_symbol_candidates( $index, $document ) as $identity => $candidate ) {
		if ( isset( $lookup[ $identity ] ) ) { continue; }
		$id = '';
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$generated_id = wp_generate_uuid4();
			if ( ! isset( $reserved_ids[ $generated_id ] ) ) { $id = $generated_id; break; }
		}
		if ( '' === $id ) {
			return new WP_Error( 'physics_symbol_collision', __( 'Die Symbolkennung konnte nicht eindeutig angelegt werden.', 'ps-pen-paper' ) );
		}
		$reserved_ids[ $id ] = true;
		$registry[ $id ] = array(
			'kind' => $candidate['kind'], 'scope' => $candidate['scope'],
			'label' => sanitize_text_field( $candidate['label'] ), 'keys' => array( $candidate['key'] ),
		);
		$lookup[ $identity ] = $id;
	}
	if ( ! ps_pen_paper_valid_physics_symbols( $registry ) ) {
		return new WP_Error( 'invalid_physics_symbols', __( 'Der Symbolindex enthält ungültige Einträge.', 'ps-pen-paper' ) );
	}
	$document['physics_symbols'] = $registry;
	$symbols = ps_pen_paper_physics_symbol_index( $index, $document );
	return is_wp_error( $symbols ) ? $symbols : $registry;
}

function ps_pen_paper_physics_reconcile_universe_document( $universe_id, $document ) {
	$index = ps_pen_paper_physics_source_index( $universe_id, true, false, $document, true );
	if ( is_wp_error( $index ) ) { return $index; }
	$registry = ps_pen_paper_physics_reconcile_symbols( $index, $document );
	if ( is_wp_error( $registry ) ) { return $registry; }
	if ( $registry !== ( $document['physics_symbols'] ?? array() ) ) { $document['physics_symbols'] = $registry; }
	return $document;
}

function ps_pen_paper_physics_sync_written_source( $universe_id, $key = null, $source_before = null, $source_after = null ) {
	$before = ps_pen_paper_universe_document( $universe_id );
	if ( is_wp_error( $before ) ) { return $before; }
	$document = $before;
	$registry = ps_pen_paper_physics_entity_wiki_aliases( $before['physics_symbols'] ?? array(), 'universe', $key, $source_before, $source_after );
	if ( is_wp_error( $registry ) ) { return $registry; }
	if ( '_pspp_gear' === $key ) {
		$lookup = ps_pen_paper_physics_symbol_registry_lookup( $registry );
		foreach ( ps_pen_paper_physics_inventory_sources( $source_after['active'] ) as $value => $label ) {
			if ( ! ps_pen_paper_physics_program_key( $value ) ) { continue; }
			$identity = ps_pen_paper_physics_symbol_key( 'source', 'runtime', $value );
			if ( isset( $lookup[ $identity ] ) ) { continue; }
			$id = wp_generate_uuid4();
			if ( isset( $registry[ $id ] ) ) { return ps_pen_paper_physics_conflict(); }
			$registry[ $id ] = array( 'kind' => 'source', 'scope' => 'runtime', 'label' => $label,
				'keys' => array( $value ) );
			$lookup[ $identity ] = $id;
		}
	}
	if ( $registry ) { $document['physics_symbols'] = $registry; }
	$after = ps_pen_paper_physics_reconcile_universe_document( $universe_id, $document );
	if ( is_wp_error( $after ) ) { return $after; }
	if ( $before === $after ) { return 0; }
	$after['revision']++;
	return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
		'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
	), false, false );
}

function ps_pen_paper_sync_physics_symbol_index( $universe_id, $revision, $epoch = null ) {
	if ( ! is_int( $universe_id ) || ! is_string( $revision ) || ( null !== $epoch && ! is_string( $epoch ) ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'forbidden', __( 'Du darfst diesen Symbolindex nicht verwalten.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	$result_index = null;
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $revision, $epoch, &$result_index ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst diesen Symbolindex nicht verwalten.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		if ( null !== $epoch ) {
			$current_epoch = ps_pen_paper_scope_epoch( $universe_id );
			if ( is_wp_error( $current_epoch ) ) { return $current_epoch; }
			if ( $current_epoch !== $epoch ) {
				return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
		}
		$after = ps_pen_paper_physics_reconcile_universe_document( $universe_id, $before );
		if ( is_wp_error( $after ) ) { return $after; }
		$event_id = 0;
		if ( $after !== $before ) {
			$after['revision']++;
			$event_id = ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
				'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
			), false, false );
			if ( is_wp_error( $event_id ) ) { return $event_id; }
		}
		$result_index = ps_pen_paper_physics_source_index( $universe_id );
		return is_wp_error( $result_index ) ? $result_index : $event_id;
	} );
	return is_wp_error( $result ) ? $result : $result_index;
}

function ps_pen_paper_create_physics_symbol( $universe_id, $kind, $scope, $key, $label, $revision, $epoch = null ) {
	if ( ! is_int( $universe_id ) || ! in_array( $kind, array( 'tag', 'category' ), true ) ||
		( 'tag' === $kind ? 'universe' !== $scope : ! in_array( $scope, array( 'item', 'npc' ), true ) ) ||
		! is_string( $key ) || ! ps_pen_paper_valid_gallery_tags( array( $key ) ) ||
		! is_string( $label ) || ! ps_pen_paper_valid_gallery_tags( array( $label ) ) ||
		! is_string( $revision ) || ( null !== $epoch && ! is_string( $epoch ) ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'invalid_physics_symbol', __( 'Das neue Engine-Symbol ist ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$result_index = null;
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $kind, $scope, $key, $label, $revision, $epoch, &$result_index ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst diesen Symbolindex nicht verwalten.', 'ps-pen-paper' ), array( 'status' => 403 ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		if ( null !== $epoch ) {
			$current_epoch = ps_pen_paper_scope_epoch( $universe_id );
			if ( is_wp_error( $current_epoch ) ) { return $current_epoch; }
			if ( $current_epoch !== $epoch ) {
				return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
		}
		$registry = $before['physics_symbols'] ?? array();
		$identity = ps_pen_paper_physics_symbol_key( $kind, $scope, $key );
		$existing = ps_pen_paper_physics_symbol_registry_lookup( $registry )[ $identity ] ?? null;
		if ( $existing ) {
			$result_index = ps_pen_paper_physics_source_index( $universe_id );
			return is_wp_error( $result_index ) ? $result_index : 0;
		}
		$reserved = array_fill_keys( array_merge(
			array_keys( $registry ),
			array_keys( $before['physics_programs'] ?? array() ),
			array_keys( ps_pen_paper_physics_triggers( $before ) )
		), true );
		$source_index = ps_pen_paper_physics_source_index( $universe_id );
		if ( is_wp_error( $source_index ) ) { return $source_index; }
		foreach ( $source_index['items'] as $entry ) {
			if ( ! empty( $entry['entry_tag'] ) ) { $reserved[ $entry['entry_tag'] ] = true; }
		}
		foreach ( $source_index['npcs'] as $entry ) {
			if ( ! empty( $entry['entry_tag'] ) ) { $reserved[ $entry['entry_tag'] ] = true; }
		}
		$id = '';
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$generated_id = wp_generate_uuid4();
			if ( ! isset( $reserved[ $generated_id ] ) ) { $id = $generated_id; break; }
		}
		if ( '' === $id ) {
			return new WP_Error( 'physics_symbol_collision', __( 'Die Symbolkennung konnte nicht eindeutig angelegt werden.', 'ps-pen-paper' ) );
		}
		$registry[ $id ] = array( 'kind' => $kind, 'scope' => $scope, 'label' => $label, 'keys' => array( $key ) );
		if ( ! ps_pen_paper_valid_physics_symbols( $registry ) ) {
			return new WP_Error( 'invalid_physics_symbol', __( 'Das neue Engine-Symbol kann nicht gespeichert werden.', 'ps-pen-paper' ) );
		}
		$after = $before;
		$after['revision']++;
		$after['physics_symbols'] = $registry;
		$event_id = ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
		if ( is_wp_error( $event_id ) ) { return $event_id; }
		$result_index = ps_pen_paper_physics_source_index( $universe_id );
		return is_wp_error( $result_index ) ? $result_index : $event_id;
	} );
	return is_wp_error( $result ) ? $result : $result_index;
}

function ps_pen_paper_rename_physics_symbol( $universe_id, $symbol_id, $label, $revision, $epoch = null ) {
	if ( ! is_int( $universe_id ) || ! is_string( $symbol_id ) || ! wp_is_uuid( $symbol_id ) ||
		! is_string( $label ) || ! is_string( $revision ) || ( null !== $epoch && ! is_string( $epoch ) ) ||
		! ps_pen_paper_valid_gallery_tags( array( $label ) ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'invalid_physics_symbol', __( 'Das Engine-Symbol oder seine neue Bezeichnung ist ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$label = sanitize_text_field( $label );
	$result_index = null;
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $symbol_id, $label, $revision, $epoch, &$result_index ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst diesen Symbolindex nicht verwalten.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		if ( null !== $epoch ) {
			$current_epoch = ps_pen_paper_scope_epoch( $universe_id );
			if ( is_wp_error( $current_epoch ) ) { return $current_epoch; }
			if ( $current_epoch !== $epoch ) {
				return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
		}
		$registry = $before['physics_symbols'] ?? array();
		if ( ! isset( $registry[ $symbol_id ] ) ) {
			return new WP_Error( 'invalid_physics_symbol', __( 'Das Engine-Symbol ist nicht mehr verfügbar.', 'ps-pen-paper' ), array( 'status' => 404 ) );
		}
		if ( $registry[ $symbol_id ]['label'] === $label ) {
			$result_index = ps_pen_paper_physics_source_index( $universe_id );
			return is_wp_error( $result_index ) ? $result_index : 0;
		}
		$record = $registry[ $symbol_id ];
		if ( in_array( $record['kind'], array( 'tag', 'category' ), true ) ) {
			$new_key = ps_pen_paper_physics_symbol_key( $record['kind'], $record['scope'], $label );
			$existing = ps_pen_paper_physics_symbol_registry_lookup( $registry )[ $new_key ] ?? null;
			if ( null !== $existing && $existing !== $symbol_id ) {
				return new WP_Error( 'duplicate_physics_symbol', __( 'Diese Bezeichnung ist in der Gruppe bereits einem anderen Symbol zugeordnet.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			if ( ! in_array( $label, $record['keys'], true ) ) { $record['keys'][] = $label; }
		}
		$record['label'] = $label;
		$registry[ $symbol_id ] = $record;
		if ( ! ps_pen_paper_valid_physics_symbols( $registry ) ) {
			return new WP_Error( 'invalid_physics_symbol', __( 'Die neue Symbolbezeichnung ist ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		$after = $before;
		$after['revision']++;
		$after['physics_symbols'] = $registry;
		$event_id = ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
		if ( is_wp_error( $event_id ) ) { return $event_id; }
		$result_index = ps_pen_paper_physics_source_index( $universe_id );
		return is_wp_error( $result_index ) ? $result_index : $event_id;
	} );
	return is_wp_error( $result ) ? $result : $result_index;
}

function ps_pen_paper_physics_source_index( $universe_id, $internal = false, $include_symbols = true, $document_override = null, $sync_catalogue = false ) {
	$universe = is_int( $universe_id ) ? ps_pen_paper_get_universe( $universe_id ) : null;
	if ( ! $universe && $internal && $sync_catalogue && null !== $document_override && is_int( $universe_id ) ) {
		$pending = ps_pen_paper_record_post( $universe_id );
		if ( $pending && 'pspp_universe' === $pending->post_type && 'draft' === $pending->post_status ) { $universe = $pending; }
	}
	if ( ! $universe || ( ! $internal && ! ps_pen_paper_can_manage_universe( $universe ) ) ) {
		return new WP_Error( 'physics_index_forbidden', __( 'Der Quellenindex ist nur für die Universumsleitung verfügbar.', 'ps-pen-paper' ) );
	}
	$document = null === $document_override ? ps_pen_paper_universe_document( $universe_id ) : $document_override;
	if ( is_wp_error( $document ) ) { return $document; }
	$rules = ps_pen_paper_get_rules( $universe_id );
	if ( ! is_array( $rules ) || ! isset( $rules['revision'], $rules['fields'], $rules['dice'] ) ||
		! is_int( $rules['revision'] ) || ! is_array( $rules['fields'] ) || ! is_array( $rules['dice'] ) ||
		( 0 !== $rules['revision'] && ! ps_pen_paper_valid_rules_document( $rules ) ) ||
		( 0 === $rules['revision'] && ( $rules['fields'] || $rules['dice'] ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Das Regelwerk für den Quellenindex ist ungültig.', 'ps-pen-paper' ) );
	}
	$policy = ps_pen_paper_character_policy( $universe_id );
	if ( is_wp_error( $policy ) ) { return $policy; }
	$equipment = ps_pen_paper_equipment_schema( $universe );
	if ( is_wp_error( $equipment ) ) { return $equipment; }
	$currency = ps_pen_paper_currency_document( $universe_id );
	if ( is_wp_error( $currency ) ) { return $currency; }
	$items = ps_pen_paper_item_catalogue( $universe, $sync_catalogue );
	if ( is_wp_error( $items ) ) { return $items; }
	$npcs = ps_pen_paper_npc_records( $universe, null, $sync_catalogue );
	if ( is_wp_error( $npcs ) ) { return $npcs; }
	$catalogue_items = array();
	foreach ( $items as $id => $state ) {
		$item = $state['item'];
		$catalogue_items[ $id ] = array(
			'entry_tag' => $item['entry_tag'] ?? null, 'revision' => $state['revision'], 'name' => $item['name'],
			'kind' => $item['kind'], 'tags' => ps_pen_paper_entity_tags( $item ), 'categories' => ps_pen_paper_entity_tags( $item, 'categories' ),
			'properties' => $item['properties'],
		);
	}
	$catalogue_npcs = array();
	foreach ( $npcs as $id => $state ) {
		if ( 'template' !== $state['status'] ) { continue; }
		$npc = $state['npc'];
		$values = ps_pen_paper_npc_effective_values( $npc );
		if ( is_wp_error( $values ) ) { return $values; }
		$catalogue_npcs[ $id ] = array(
			'entry_tag' => $npc['entry_tag'] ?? null, 'revision' => $state['revision'], 'name' => $npc['name'],
			'kind' => $npc['kind'], 'tags' => ps_pen_paper_entity_tags( $npc ), 'categories' => ps_pen_paper_entity_tags( $npc, 'categories' ),
			'level' => $npc['level'] ?? null, 'properties' => $npc['properties'], 'values' => $values,
		);
	}
	$chapter_tags = array();
	foreach ( $document['chapters'] ?? array() as $chapter ) {
		$chapter_tags = array_merge( $chapter_tags, $chapter['tags'] );
	}
	$time_sources = isset( $document['time'] ) ? ps_pen_paper_universe_time_sources( $document['time'] ) : array();
	if ( is_wp_error( $time_sources ) ) { return $time_sources; }
	$index = array(
		'universe_id' => $universe_id, 'universe_revision' => $document['revision'],
		'functions' => ps_pen_paper_physics_program_functions(),
		'rules_revision' => $rules['revision'], 'dice' => $rules['dice'],
		'dice_mechanics' => ps_pen_paper_allowed_dice_mechanics( $rules ),
		'fields' => array_column( $rules['fields'], null, 'id' ),
		'player_slots' => ps_pen_paper_equipment_display_slots( $equipment ),
		'progression' => $rules['progression'] ?? null, 'event_tags' => ps_pen_paper_physics_event_tags( $document ),
		'gallery_tags' => ps_pen_paper_gallery_settings( $policy )['tags'],
		'chapter_tags' => array_values( array_unique( $chapter_tags ) ),
		'currency' => $currency['revision'] ? array( 'id' => $currency['currency_id'], 'name' => $currency['name'], 'symbol' => $currency['symbol'] ) : null,
		'categories' => array( 'item' => ps_pen_paper_catalogue_categories( $policy, 'item' ), 'npc' => ps_pen_paper_catalogue_categories( $policy, 'npc' ) ),
		'items' => $catalogue_items, 'npcs' => $catalogue_npcs, 'time_sources' => $time_sources,
	);
	$index['api_version'] = 1;
	$index['libraries'] = ps_pen_paper_physics_program_libraries( $index );
	if ( $include_symbols ) {
		$symbol_index = ps_pen_paper_physics_symbol_index( $index, $document );
		if ( is_wp_error( $symbol_index ) ) { return $symbol_index; }
		$index['symbol_index_version'] = 2;
		$index['symbols'] = $symbol_index['symbols'];
		$index['symbol_index_sync_required'] = $symbol_index['sync_required'];
		if ( ! $internal ) {
			$inventory_sources = array( 'actor:inventory:action_item:amount' => true );
			$numeric_sources = array( 'actor:inventory:action_item:amount' );
			foreach ( ps_pen_paper_get_characters( $universe ) as $character ) {
				$gear = ps_pen_paper_gear_state( (int) $character->ID );
				if ( is_wp_error( $gear ) ) { return $gear; }
				$inventory_sources += ps_pen_paper_physics_inventory_sources( $gear['active'] );
				$numeric_sources = array_merge( $numeric_sources, ps_pen_paper_physics_inventory_numeric_sources( $gear['active'] ) );
			}
			$index['table_sources'] = array_values( array_filter( $index['symbols'], static function ( $symbol ) use ( $inventory_sources ) {
				return 'source' === $symbol['kind'] && isset( $inventory_sources[ $symbol['value'] ] );
			} ) );
			$index['instance_effect_sources'] = array_values( array_unique( $numeric_sources ) );
		}
	}
	return $index;
}

function ps_pen_paper_physics_player_preview( $campaign_id, $epoch, $program, $deadline ) {
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	if ( ! is_string( $epoch ) || ! ps_pen_paper_physics_program_valid( $program ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Spielervorschau ist ungültig.', 'ps-pen-paper' ) );
	}
	$link = ps_pen_paper_get_universe_link( $campaign_id );
	if ( is_wp_error( $link ) ) { return $link; }
	if ( ! $link['universe_id'] ) { return ps_pen_paper_physics_program_error( __( 'Für diese Runde ist kein Universum verknüpft.', 'ps-pen-paper' ) ); }
	$source_index = ps_pen_paper_physics_source_index( $link['universe_id'], true, true, null, true );
	if ( is_wp_error( $source_index ) ) { return $source_index; }
	$symbols = $source_index['symbols'];
	if ( ! ps_pen_paper_physics_program_symbols_valid( $symbols ) || ! ps_pen_paper_physics_program_symbol_refs_valid( $program, $symbols ) ) {
		return ps_pen_paper_physics_program_error( __( 'Eine verwendete Symbolkennung fehlt oder passt nicht zum Baustein.', 'ps-pen-paper' ) );
	}
	$symbols_by_id = array_column( $symbols, null, 'id' );
	$keys = array(); $symbol_uses = array(); $known_values = array(); $effect_targets = array(); $lists = array( $program['steps'] );
	while ( $lists ) {
		foreach ( array_pop( $lists ) as $step ) {
			if ( in_array( $step['type'], array( 'group_effect', 'macro', 'global', 'event' ), true ) ) {
				return ps_pen_paper_physics_program_error( __( 'Die Spielervorschau unterstützt noch keine Gruppenwirkungen, Regelaufrufe oder Ereignisse.', 'ps-pen-paper' ) );
			}
			if ( 'effect' === $step['type'] ) {
				$target = $step['target'];
				if ( wp_is_uuid( $target ) ) {
					$symbol = $symbols_by_id[ $target ];
					$symbol_uses[ $symbol['id'] ] = $symbol;
					$target = $symbol['value'];
				}
				$effect_targets[ $target ] = true;
			}
			if ( isset( $step['operand'] ) && 'literal' === $step['operand']['type'] && is_string( $step['operand']['value'] ) ) {
				$known_values[ $step['operand']['value'] ] = true;
			}
			if ( isset( $step['operand'] ) && 'source' === $step['operand']['type'] ) {
				$keys[ $step['operand']['value'] ] = true; $known_values[ $step['operand']['value'] ] = true;
			}
			if ( isset( $step['operand'] ) && 'symbol' === $step['operand']['type'] ) {
				$symbol = $symbols_by_id[ $step['operand']['value'] ];
				$symbol_uses[ $symbol['id'] ] = $symbol;
				if ( 'source' === $symbol['kind'] ) { $keys[ $symbol['value'] ] = true; }
			}
			foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
		}
	}
	$round = ps_pen_paper_play_round( $campaign_id );
	if ( is_wp_error( $round ) ) { return $round; }
	$participant = $round && 'completed' !== $round['status'] ? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
	$character = $participant ? ps_pen_paper_get_character( $campaign, $participant['character_id'] ) : null;
	if ( ! $character || (int) $character->post_author !== get_current_user_id() ) {
		return new WP_Error( 'player_character_unavailable', __( 'Dein aktiver Spielcharakter ist nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	return ps_pen_paper_with_item_character_locks( $campaign, array( $character ), function () use ( $campaign_id, $epoch, $program, $deadline, $keys, $character, $symbols, $symbol_uses, $known_values, $effect_targets, $link ) {
		$campaign = ps_pen_paper_get_campaign( $campaign_id );
		if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ||
			ps_pen_paper_scope_epoch( $campaign_id ) !== $epoch ) {
			return new WP_Error( 'scope_changed', __( 'Die Runde oder deine Berechtigung wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$current_link = ps_pen_paper_get_universe_link( $campaign_id );
		if ( is_wp_error( $current_link ) ) { return $current_link; }
		if ( $current_link['universe_id'] !== $link['universe_id'] ) {
			return new WP_Error( 'scope_changed', __( 'Die Runde oder dein Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$universe = ps_pen_paper_get_universe( $current_link['universe_id'] );
		if ( ! $universe ) {
			return new WP_Error( 'scope_changed', __( 'Das Universum ist nicht mehr verfügbar. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$manage_universe = ps_pen_paper_can_manage_universe( $universe );
		$round = ps_pen_paper_play_round( $campaign_id );
		if ( is_wp_error( $round ) ) { return $round; }
		$participant = $round && 'completed' !== $round['status'] ? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
		$current = $participant ? ps_pen_paper_get_character( $campaign, $participant['character_id'] ) : null;
		if ( ! $current || $current->ID !== $character->ID || (int) $current->post_author !== get_current_user_id() ) {
			return new WP_Error( 'player_character_unavailable', __( 'Dein aktiver Spielcharakter ist nicht mehr verfügbar.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$rules = ps_pen_paper_get_rules( $campaign_id );
		if ( ! ps_pen_paper_valid_rules_document( $rules ) ) { return ps_pen_paper_physics_program_error( __( 'Das Regelwerk der Runde ist ungültig.', 'ps-pen-paper' ) ); }
		$state = ps_pen_paper_resolve_character_state( $campaign, $current );
		$gear = ps_pen_paper_gear_state( $current->ID );
		$schema = ps_pen_paper_equipment_schema( $campaign );
		foreach ( array( $state, $gear, $schema ) as $value ) { if ( is_wp_error( $value ) ) { return $value; } }
		if ( ! $state['active'] ) { return ps_pen_paper_physics_program_error( __( 'Der Charakter ist nicht freigegeben.', 'ps-pen-paper' ) ); }
		$values = array(); $resource_maxima = array(); $bounds = array();
		foreach ( $rules['fields'] as $field ) {
			if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ||
				! array_key_exists( $field['id'], $state['active']['values'] ) ) { continue; }
			$value = $state['active']['values'][ $field['id'] ];
			if ( 'resource' === $field['type'] ) {
				$resource_maxima[ 'actor:resource:' . $field['id'] . ':maximum' ] = $value['maximum'] ?? null;
				$value = $value['current'] ?? null;
			}
			if ( ! is_int( $value ) || ! ps_pen_paper_physics_program_scalar( $value ) ) {
				return ps_pen_paper_physics_program_error( __( 'Ein Charakterwert ist für die Physik nicht verfügbar.', 'ps-pen-paper' ) );
			}
			$key = 'actor:' . $field['id'];
			$values[ $key ] = $value;
			$bounds[ $key ] = array( 'min' => $field['min'], 'max' => 'resource' === $field['type'] ? $resource_maxima[ 'actor:resource:' . $field['id'] . ':maximum' ] : $field['max'] );
			if ( ! is_int( $bounds[ $key ]['max'] ) || $bounds[ $key ]['max'] < $bounds[ $key ]['min'] ) {
				return ps_pen_paper_physics_program_error( __( 'Das Maximum eines Charakterwerts ist für die Physik nicht verfügbar.', 'ps-pen-paper' ) );
			}
		}
		foreach ( $effect_targets as $target => $_ ) {
			if ( ! array_key_exists( $target, $values ) ) {
				return new WP_Error( 'player_physics_target_forbidden', __( 'In der Spielervorschau können nur eigene verfügbare Zahlenwerte verändert werden.', 'ps-pen-paper' ), array( 'status' => 403 ) );
			}
		}
		$facts = array(); $slots = ps_pen_paper_equipment_display_slots( $schema );
		$choice_fields = array_column( array_filter( $rules['fields'], 'ps_pen_paper_physics_choice_field' ), null, 'id' );
		$inventory_sources = array();
		foreach ( $gear['active']['items'] as $instance ) {
			$item = $instance['item'];
			foreach ( array_merge( ps_pen_paper_entity_tags( $item ), ps_pen_paper_entity_tags( $item, 'categories' ) ) as $known ) { $known_values[ $known ] = true; }
			foreach ( ps_pen_paper_entity_tags( $item ) as $tag ) { $inventory_sources[ 'actor:inventory:tag:' . $tag ] = true; }
			if ( ! empty( $item['entry_tag'] ) ) { $inventory_sources[ 'actor:inventory:entry:' . $item['entry_tag'] ] = true; }
		}
		foreach ( $keys as $key => $_ ) {
			if ( 0 === strpos( $key, 'choice:actor:' ) ) {
				$id = substr( $key, strlen( 'choice:actor:' ) );
				$value = $state['active']['values'][ $id ] ?? null;
				if ( ! isset( $choice_fields[ $id ] ) || ! ps_pen_paper_physics_choice_value_valid( $choice_fields[ $id ], $value ) ) {
					return ps_pen_paper_physics_program_error( __( 'Ein Auswahlwert ist für die Physik nicht verfügbar.', 'ps-pen-paper' ) );
				}
				$facts[ $key ] = $value;
			}
			elseif ( 'actor:name' === $key ) { $facts[ $key ] = $state['active']['name']; }
			elseif ( array_key_exists( $key, $resource_maxima ) ) { $facts[ $key ] = $resource_maxima[ $key ]; }
			elseif ( 'actor:avatar:present' === $key ) {
				$portrait_id = 'shared' === ( $state['context']['mode'] ?? '' ) ? $state['context']['source_id'] : $current->ID;
				$portrait = ps_pen_paper_portrait_state( $portrait_id );
				if ( is_wp_error( $portrait ) ) { return $portrait; }
				$facts[ $key ] = $portrait['active']['asset_id'] > 0;
			}
			elseif ( preg_match( '/^actor:slot:([a-z][a-z0-9_-]{0,39}):occupied$/D', $key, $match ) && isset( $slots[ $match[1] ] ) ) {
				$facts[ $key ] = isset( $gear['active']['slots'][ $match[1] ] );
			} elseif ( preg_match( '/^actor:inventory:entry:([0-9a-f-]{36})$/iD', $key, $match ) && wp_is_uuid( $match[1] ) ) {
				$facts[ $key ] = false;
				foreach ( $gear['active']['items'] as $instance ) {
					if ( ( $instance['item']['entry_tag'] ?? null ) === $match[1] ) { $facts[ $key ] = true; break; }
				}
			} elseif ( 0 === strpos( $key, 'actor:inventory:tag:' ) ) {
				$tag = substr( $key, strlen( 'actor:inventory:tag:' ) );
				if ( ! ps_pen_paper_valid_gallery_tags( array( $tag ) ) ) { return ps_pen_paper_physics_program_error( __( 'Das Gegenstands-Tag ist ungültig.', 'ps-pen-paper' ) ); }
				$facts[ $key ] = false;
				foreach ( $gear['active']['items'] as $instance ) {
					if ( in_array( $tag, ps_pen_paper_entity_tags( $instance['item'] ), true ) ) { $facts[ $key ] = true; break; }
				}
			}
		}
		if ( ! $manage_universe ) {
			foreach ( $symbol_uses as $symbol ) {
				$key = $symbol['value'];
				if ( 'source' === $symbol['kind'] ) {
					$allowed = ( array_key_exists( $key, $values ) || array_key_exists( $key, $facts ) ) &&
						( 0 !== strpos( $key, 'actor:inventory:' ) || isset( $inventory_sources[ $key ] ) || isset( $known_values[ $key ] ) );
				} else {
					$allowed = $key === $symbol['id'] || isset( $known_values[ $key ] ) ||
						( 'group' === $symbol['kind'] && in_array( $key, array( 'item', 'npc', 'event', 'physics_rule', 'trigger', 'source', 'category', 'tag' ), true ) );
				}
				if ( ! $allowed ) {
					return new WP_Error( 'player_physics_source_forbidden', __( 'Dieses Symbol ist in deiner Spielervorschau nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
				}
			}
		}
		$result = ps_pen_paper_physics_program_preview( $program, array(), $facts, $values, $rules['dice'], null, $deadline,
			null, null, null, null, ps_pen_paper_allowed_dice_mechanics( $rules ), false, $symbols );
		if ( is_wp_error( $result ) ) { return $result; }
		foreach ( $result['trace'] as $step ) {
			if ( 'effect' !== $step['type'] ) { continue; }
			$range = $bounds[ $step['target'] ];
			if ( $step['after'] < $range['min'] || $step['after'] > $range['max'] ) {
				return ps_pen_paper_physics_program_step_error( $step['path'], __( 'Die Wirkung überschreitet die Grenzen des eigenen Werts oder sein individuelles Ressourcenmaximum.', 'ps-pen-paper' ) );
			}
			$progression = $rules['progression'] ?? null;
			if ( $progression && in_array( $step['target'], array( 'actor:' . $progression['experience_field'], 'actor:' . $progression['level_field'] ), true ) ) {
				$experience_key = 'actor:' . $progression['experience_field'];
				$level_key = 'actor:' . $progression['level_field'];
				if ( ! isset( $values[ $experience_key ], $values[ $level_key ] ) ) {
					return ps_pen_paper_physics_program_error( __( 'Die Fortschrittswerte sind für die Spielervorschau nicht verfügbar.', 'ps-pen-paper' ) );
				}
				if ( $step['target'] === $level_key && $step['before'] !== $step['after'] ) {
					return ps_pen_paper_physics_program_step_error( $step['path'], __( 'Berechnete Stufen können nicht direkt verändert werden.', 'ps-pen-paper' ) );
				}
				if ( $step['target'] === $experience_key ) {
					$before = ps_pen_paper_apply_progression( array( 'values' => array(
						$progression['experience_field'] => $step['before'], $progression['level_field'] => $values[ $level_key ],
					) ), $rules );
					$after = ps_pen_paper_apply_progression( array( 'values' => array(
						$progression['experience_field'] => $step['after'], $progression['level_field'] => $values[ $level_key ],
					) ), $rules );
					if ( $before['values'][ $progression['level_field'] ] !== $after['values'][ $progression['level_field'] ] ) {
						return ps_pen_paper_physics_program_step_error( $step['path'], __( 'Die daraus folgende Stufenänderung unterstützt die Spielervorschau noch nicht.', 'ps-pen-paper' ) );
					}
				}
			}
		}
		return $result;
	} );
}

function ps_pen_paper_physics_program_catalogue_keys( $program, $programs, $triggers, $program_id, $include_all_globals = false, $symbols = array(), $selected_globals = null ) {
	if ( ! ps_pen_paper_physics_program_symbols_valid( $symbols ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Symbolindex für die Katalogquellen ist ungültig.', 'ps-pen-paper' ) );
	}
	$by_id = array_column( $symbols, null, 'id' );
	$selected = array( $program );
	foreach ( $programs as $id => $candidate ) {
		$global = ps_pen_paper_physics_program_global( $candidate );
		if ( $id !== $program_id && $global && $global['enabled'] &&
			( null !== $selected_globals ? isset( $selected_globals[ $id ] ) :
			( $include_all_globals || ( 'program_execution' === ( $triggers[ $global['trigger'] ]['event'] ?? null ) &&
				empty( $triggers[ $global['trigger'] ]['tags'] ) ) ) ) ) { $selected[] = $candidate; }
	}
	$keys = array(); $visited = array();
	while ( $selected ) {
		$current = array_pop( $selected );
		$lists = array( $current['steps'] );
		while ( $lists ) {
			foreach ( array_pop( $lists ) as $step ) {
				$source = null;
				if ( isset( $step['operand'] ) && 'source' === $step['operand']['type'] ) { $source = $step['operand']['value']; }
				if ( isset( $step['operand'] ) && 'symbol' === $step['operand']['type'] ) {
					$symbol = $by_id[ $step['operand']['value'] ] ?? null;
					if ( ! $symbol ) { return ps_pen_paper_physics_program_error( __( 'Eine verwendete Symbolkennung fehlt.', 'ps-pen-paper' ) ); }
					if ( 'source' === $symbol['kind'] ) { $source = $symbol['value']; }
				}
				if ( null !== $source &&
					preg_match( '/^(item|npc):([0-9a-f-]{36}):(entry_tag|level|property:.+|value:.+|tag:.+)$/iD', $source, $match ) &&
					wp_is_uuid( $match[2] ) ) {
					$keys[ $source ] = true;
				}
				foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
				if ( 'macro' === $step['type'] && ! isset( $visited[ $step['id'] ] ) && isset( $programs[ $step['id'] ] ) ) {
					$visited[ $step['id'] ] = true; $selected[] = $programs[ $step['id'] ];
				}
			}
		}
	}
	$keys = array_keys( $keys ); sort( $keys, SORT_STRING );
	return $keys;
}

function ps_pen_paper_physics_program_source_keys( $program, $programs, $symbols, $pattern ) {
	$by_id = array_column( $symbols, null, 'id' ); $keys = array();
	foreach ( array_merge( array( $program ), array_values( $programs ) ) as $candidate ) {
		$lists = array( $candidate['steps'] );
		while ( $lists ) {
			foreach ( array_pop( $lists ) as $step ) {
				$operand = $step['operand'] ?? null;
				if ( is_array( $operand ) && 'source' === $operand['type'] ) { $key = $operand['value']; }
				elseif ( is_array( $operand ) && 'symbol' === $operand['type'] &&
					'source' === ( $by_id[ $operand['value'] ]['kind'] ?? null ) ) {
					$key = $by_id[ $operand['value'] ]['value'];
				} else { $key = null; }
				if ( is_string( $key ) && preg_match( $pattern, $key ) ) { $keys[ $key ] = true; }
				foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
			}
		}
	}
	$keys = array_keys( $keys ); sort( $keys, SORT_STRING );
	return $keys;
}

function ps_pen_paper_physics_program_time_keys( $program, $programs, $symbols ) {
	return ps_pen_paper_physics_program_source_keys( $program, $programs, $symbols, '/^universe:time:/' );
}

function ps_pen_paper_physics_program_time_snapshot( $document, $keys, $replay = null, $scheduled = null ) {
	if ( ! $keys ) { return null === $replay ? null : ps_pen_paper_physics_conflict(); }
	if ( ! isset( $document['time'] ) ) {
		return ps_pen_paper_physics_program_error( __( 'Für diese Physikregel ist keine Universumszeit eingerichtet.', 'ps-pen-paper' ) );
	}
	$now = time();
	$clock = $document['time'];
	if ( null !== $scheduled ) {
		$current = ps_pen_paper_universe_time_read( $clock, $now );
		if ( is_wp_error( $current ) ) { return $current; }
		if ( ! is_int( $scheduled ) || $current['tick'] < $scheduled ) { return ps_pen_paper_physics_conflict(); }
		$clock['tick'] = $scheduled;
		$clock['anchor'] = null === $replay ? $now : ( $replay['at'] ?? null );
		$clock['phase'] = 0;
	}
	$snapshot = array( 'clock' => $clock, 'at' => null === $scheduled ? $now : $clock['anchor'], 'keys' => $keys );
	$facts = ps_pen_paper_universe_time_facts( $snapshot );
	if ( is_wp_error( $facts ) ) { return $facts; }
	if ( null !== $replay ) {
		if ( ! is_array( $replay ) || ( $replay['clock'] ?? null ) !== $snapshot['clock'] ||
			( $replay['keys'] ?? null ) !== $keys ) { return ps_pen_paper_physics_conflict(); }
		$old = ps_pen_paper_universe_time_read( $replay['clock'], $replay['at'] ?? null );
		$current = ps_pen_paper_universe_time_read( $snapshot['clock'], $snapshot['at'] );
		if ( is_wp_error( $old ) || is_wp_error( $current ) || $old['tick'] !== $current['tick'] ||
			is_wp_error( ps_pen_paper_universe_time_facts( $replay ) ) ) { return ps_pen_paper_physics_conflict(); }
		return $replay;
	}
	return $snapshot;
}

function ps_pen_paper_physics_program_effect_sources( $program, $programs, $symbols ) {
	$by_id = array_column( $symbols, null, 'id' );
	$targets = array();
	foreach ( array_merge( array( $program ), array_values( $programs ) ) as $candidate ) {
		$lists = array( $candidate['steps'] );
		while ( $lists ) {
			foreach ( array_pop( $lists ) as $step ) {
				if ( 'effect' === $step['type'] ) {
					$target = $step['target'];
					if ( wp_is_uuid( $target ) ) { $target = $by_id[ $target ]['value']; }
					$targets[ $target ] = true;
				}
				if ( 'group_effect' === $step['type'] ) {
					foreach ( ps_pen_paper_physics_program_group_targets( $step, $by_id ) as $target ) { $targets[ $target ] = true; }
				}
				foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
			}
		}
	}
	return array_keys( $targets );
}

function ps_pen_paper_physics_program_group_targets( $step, $symbols ) {
	$members = null;
	foreach ( $step['selectors'] as $id ) {
		$list = $symbols[ $id ]['members'] ?? array();
		$members = null === $members ? $list : array_values( array_intersect( $members, $list ) );
	}
	$targets = array();
	foreach ( $members ?? array() as $member ) {
		if ( 0 === strpos( $member, $step['domain'] . ':' ) ) {
			$targets[] = $member . ':' . $step['field_type'] . ':' . $step['field'];
		}
	}
	return $targets;
}

function ps_pen_paper_physics_program_group_missing_members( $step, $symbols ) {
	$missing = null;
	foreach ( $step['selectors'] as $id ) {
		$list = $symbols[ $id ]['missing_members'];
		$missing = null === $missing ? $list : array_intersect( $missing, $list );
	}
	foreach ( $missing ?? array() as $member ) {
		if ( 0 === strpos( $member, $step['domain'] . ':' ) ) { return true; }
	}
	return false;
}

function ps_pen_paper_physics_program_has_group_effects( $program, $programs ) {
	foreach ( array_merge( array( $program ), array_values( $programs ) ) as $candidate ) {
		$lists = array( $candidate['steps'] );
		while ( $lists ) {
			foreach ( array_pop( $lists ) as $step ) {
				if ( 'group_effect' === $step['type'] ) { return true; }
				foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
			}
		}
	}
	return false;
}

function ps_pen_paper_physics_program_group_sources_valid( $program, $programs, $symbols, $sources ) {
	$by_id = array_column( $symbols, null, 'id' );
	foreach ( array_merge( array( $program ), array_values( $programs ) ) as $candidate ) {
		$lists = array( $candidate['steps'] );
		while ( $lists ) {
			foreach ( array_pop( $lists ) as $step ) {
				foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
				if ( 'group_effect' !== $step['type'] ) { continue; }
				foreach ( ps_pen_paper_physics_program_group_targets( $step, $by_id ) as $target ) {
					$parts = explode( ':', $target, 4 );
					$entry = $sources[ 'item' === $parts[0] ? 'items' : 'npcs' ][ $parts[1] ] ?? null;
					if ( ! is_array( $entry ) ) { return false; }
					foreach ( $step['selectors'] as $id ) {
						$symbol = $by_id[ $id ];
						$field = 'tag' === $symbol['kind'] ? 'tags' : 'categories';
						if ( ! array_intersect( array_merge( array( $symbol['value'] ), $symbol['aliases'] ), $entry[ $field ] ) ) { return false; }
					}
				}
			}
		}
	}
	return true;
}

function ps_pen_paper_physics_program_catalogue_targets( $program, $programs, $symbols ) {
	$targets = array();
	foreach ( ps_pen_paper_physics_program_effect_sources( $program, $programs, $symbols ) as $key ) {
		if ( ! preg_match( '/^(item|npc):([0-9a-f-]{36}):(level|property:.+|value:.+)$/iD', $key, $match ) || ! wp_is_uuid( $match[2] ) ) { continue; }
		if ( 'npc' === strtolower( $match[1] ) && 'level' === $match[3] ) {
			return ps_pen_paper_physics_program_error( __( 'Eine Stufenänderung kann noch nicht ausgeführt werden, weil die abhängigen Bestiariumwerte neu berechnet werden müssen.', 'ps-pen-paper' ) );
		}
		$targets[] = $key;
	}
	return $targets;
}

function ps_pen_paper_physics_program_resource_facts( $rules, $bounds, $present = null ) {
	$facts = array();
	foreach ( $rules['fields'] as $field ) {
		if ( 'resource' !== $field['type'] ) { continue; }
		$range = $bounds[ 'actor:' . $field['id'] ] ?? null;
		$key = 'actor:resource:' . $field['id'] . ':maximum';
		if ( is_array( $range ) && is_int( $range['max'] ?? null ) && ( null === $present || array_key_exists( $key, $present ) ) ) {
			$facts[ $key ] = $range['max'];
		}
	}
	return $facts;
}

function ps_pen_paper_physics_program_effect_operations( $sequence, $program_id ) {
	if ( ! is_array( $sequence ) || ! is_array( $sequence['global_runs'] ?? null ) ||
		! is_array( $sequence['result'] ?? null ) || ( null !== $program_id && ! wp_is_uuid( $program_id ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Regelfolge für die Wirkungen ist ungültig.', 'ps-pen-paper' ) );
	}
	$runs = array();
	foreach ( $sequence['global_runs'] as $run ) {
		if ( ! is_array( $run ) || ! is_string( $run['id'] ?? null ) || ! wp_is_uuid( $run['id'] ) ||
			! is_array( $run['result'] ?? null ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die globale Regelfolge für die Wirkungen ist ungültig.', 'ps-pen-paper' ) );
		}
		$runs[] = array( $run['id'], $run['result'] );
	}
	$runs[] = array( $program_id, $sequence['result'] );
	foreach ( $sequence['chain_runs'] ?? array() as $run ) {
		if ( ! is_array( $run ) || ! is_string( $run['id'] ?? null ) || ! wp_is_uuid( $run['id'] ) ||
			! is_array( $run['result'] ?? null ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die Wechselwirkungsfolge für die Wirkungen ist ungültig.', 'ps-pen-paper' ) );
		}
		$runs[] = array( $run['id'], $run['result'] );
	}
	$effects = array();
	foreach ( $runs as list( $root_id, $result ) ) {
		if ( ! ps_pen_paper_physics_program_valid( $result['program'] ?? null ) ||
			! is_array( $result['macros'] ?? null ) || ! is_array( $result['trace'] ?? null ) ) {
			return ps_pen_paper_physics_program_error( __( 'Der Ablauf für die Wirkungen ist ungültig.', 'ps-pen-paper' ) );
		}
		foreach ( $result['trace'] as $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $entry['type'] ?? null ) ) {
				return ps_pen_paper_physics_program_error( __( 'Ein Ablaufbaustein für die Wirkungen ist ungültig.', 'ps-pen-paper' ) );
			}
			if ( 'effect' !== $entry['type'] ) { continue; }
			if ( ! is_string( $entry['path'] ?? null ) || ! is_string( $entry['target'] ?? null ) ||
				! is_int( $entry['value'] ?? null ) || ! is_int( $entry['before'] ?? null ) || ! is_int( $entry['after'] ?? null ) ) {
				return ps_pen_paper_physics_program_error( __( 'Ein Wirkungsbeleg ist unvollständig.', 'ps-pen-paper' ) );
			}
			$parts = explode( '/', $entry['path'] );
			if ( array_shift( $parts ) !== 'root' ) {
				return ps_pen_paper_physics_program_error( __( 'Ein Wirkungspfad ist ungültig.', 'ps-pen-paper' ) );
			}
			$rule = $result['program']; $rule_id = $root_id; $steps = $rule['steps']; $step = null;
			while ( $parts ) {
				$number = array_shift( $parts );
				if ( ! preg_match( '/^[1-9][0-9]*$/D', $number ) || ! isset( $steps[ (int) $number - 1 ] ) ) {
					return ps_pen_paper_physics_program_error( __( 'Ein Wirkungsbaustein ist nicht auffindbar.', 'ps-pen-paper' ) );
				}
				$step = $steps[ (int) $number - 1 ];
				if ( ! $parts ) { break; }
				$branch = array_shift( $parts );
				if ( in_array( $step['type'], array( 'condition', 'outcome' ), true ) && in_array( $branch, array( 'then', 'else' ), true ) ) {
					$steps = $step[ $branch ];
				} elseif ( 'macro' === $step['type'] && 'macro' === $branch &&
					ps_pen_paper_physics_program_valid( $result['macros'][ $step['id'] ] ?? null ) ) {
					$rule_id = $step['id']; $rule = $result['macros'][ $rule_id ]; $steps = $rule['steps'];
				} else {
					return ps_pen_paper_physics_program_error( __( 'Ein verschachtelter Wirkungspfad ist ungültig.', 'ps-pen-paper' ) );
				}
				if ( ! $parts ) {
					return ps_pen_paper_physics_program_error( __( 'Ein Wirkungsbaustein fehlt im Ablauf.', 'ps-pen-paper' ) );
				}
			}
			if ( ! $step || ! in_array( $step['type'], array( 'effect', 'group_effect' ), true ) ) {
				return ps_pen_paper_physics_program_error( __( 'Der Wirkungsbeleg passt nicht zum Regelbaustein.', 'ps-pen-paper' ) );
			}
			$after = ps_pen_paper_physics_program_effect_value( $step, $entry['before'], $entry['value'] );
			if ( $after !== $entry['after'] || abs( $after ) > 1000000 ) {
				return ps_pen_paper_physics_program_error( __( 'Der Wirkungsbeleg enthält ein ungültiges Ergebnis.', 'ps-pen-paper' ) );
			}
			$effects[] = array( 'program_id' => $rule_id, 'path' => $entry['path'], 'target' => $entry['target'],
				'operator' => $step['operator'], 'value' => $entry['value'], 'before' => $entry['before'], 'after' => $entry['after'],
				'instance_propagation' => $rule['instance_propagation'] ?? 'none' );
		}
	}
	return $effects;
}

function ps_pen_paper_physics_program_catalogue_facts( $keys, $sources ) {
	if ( ! is_array( $keys ) || ! is_array( $sources ) || array( 'items', 'npcs' ) !== array_keys( $sources ) ||
		! is_array( $sources['items'] ) || ! is_array( $sources['npcs'] ) ) { return ps_pen_paper_physics_conflict(); }
	$expected = array( 'items' => array(), 'npcs' => array() );
	foreach ( $keys as $key ) {
		$parts = explode( ':', $key, 4 );
		if ( count( $parts ) < 3 || ! in_array( $parts[0], array( 'item', 'npc' ), true ) || ! wp_is_uuid( $parts[1] ) ) { return ps_pen_paper_physics_conflict(); }
		$group = 'item' === $parts[0] ? 'items' : 'npcs';
		$expected[ $group ][ $parts[1] ] = true;
	}
	foreach ( $sources as $group => $entries ) {
		foreach ( $entries as $tag => $entry ) {
			$fields = 'items' === $group
				? array( 'entry_tag', 'revision', 'name', 'kind', 'tags', 'categories', 'properties' )
				: array( 'entry_tag', 'revision', 'name', 'kind', 'tags', 'categories', 'level', 'properties', 'values' );
			if ( ! is_string( $tag ) || ! isset( $expected[ $group ][ $tag ] ) || ! is_array( $entry ) ||
				$fields !== array_keys( $entry ) || $tag !== $entry['entry_tag'] || ! wp_is_uuid( $tag ) ||
				! is_int( $entry['revision'] ) || $entry['revision'] < 1 ||
				! is_string( $entry['name'] ) || '' === trim( $entry['name'] ) || strlen( $entry['name'] ) > 200 ||
				! is_string( $entry['kind'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $entry['kind'] ) ||
				( 'npcs' === $group && ! isset( ps_pen_paper_npc_kinds()[ $entry['kind'] ] ) ) ||
				! ps_pen_paper_valid_gallery_tags( $entry['tags'] ) ||
				! ps_pen_paper_valid_gallery_tags( $entry['categories'] ) || ! is_array( $entry['properties'] ) || count( $entry['properties'] ) > 30 ) {
				return ps_pen_paper_physics_conflict();
			}
			if ( 'items' === $group ) {
				foreach ( $entry['properties'] as $name => $value ) {
					if ( ! is_string( $name ) || '' === trim( $name ) || strlen( $name ) > 200 ||
						! is_string( $value ) || strlen( $value ) > 1000 ) { return ps_pen_paper_physics_conflict(); }
				}
			} else {
				if ( null !== $entry['level'] && ( ! is_int( $entry['level'] ) || $entry['level'] < 0 || $entry['level'] > 1000000 ) ) { return ps_pen_paper_physics_conflict(); }
				foreach ( array( 'properties', 'values' ) as $field_group ) {
					if ( ! is_array( $entry[ $field_group ] ) || array_values( $entry[ $field_group ] ) !== $entry[ $field_group ] ||
						count( $entry[ $field_group ] ) > 30 ) { return ps_pen_paper_physics_conflict(); }
					$labels = array();
					foreach ( $entry[ $field_group ] as $field ) {
						if ( ! is_array( $field ) || array( 'label', 'value' ) !== array_keys( $field ) ||
							! is_string( $field['label'] ) || '' === trim( $field['label'] ) || strlen( $field['label'] ) > 200 ||
							in_array( $field['label'], $labels, true ) ||
							( 'values' === $field_group ? ! is_int( $field['value'] ) || abs( $field['value'] ) > 1000000 : ! is_string( $field['value'] ) || strlen( $field['value'] ) > 1000 ) ) { return ps_pen_paper_physics_conflict(); }
						$labels[] = $field['label'];
					}
				}
			}
		}
	}
	$facts = array();
	foreach ( $keys as $key ) {
		$parts = explode( ':', $key, 4 );
		$group = 'item' === $parts[0] ? 'items' : 'npcs';
		$entry = $sources[ $group ][ $parts[1] ] ?? null;
		if ( ! $entry ) { continue; }
		$value = null;
		if ( 'entry_tag' === $parts[2] && 3 === count( $parts ) ) { $value = $entry['entry_tag']; }
		elseif ( 'tag' === $parts[2] && 4 === count( $parts ) ) { $value = in_array( $parts[3], $entry['tags'], true ); }
		elseif ( 'npc' === $parts[0] && 'level' === $parts[2] && 3 === count( $parts ) ) { $value = $entry['level']; }
		elseif ( 'item' === $parts[0] && 'property' === $parts[2] && 4 === count( $parts ) ) {
			$value = $entry['properties'][ $parts[3] ] ?? null;
		} elseif ( 'npc' === $parts[0] && 'property' === $parts[2] && 4 === count( $parts ) ) {
			foreach ( $entry['properties'] as $field ) { if ( $field['label'] === $parts[3] ) { $value = $field['value']; break; } }
		} elseif ( 'npc' === $parts[0] && 'value' === $parts[2] && 4 === count( $parts ) ) {
			foreach ( $entry['values'] as $field ) { if ( $field['label'] === $parts[3] ) { $value = $field['value']; break; } }
		}
		if ( 'property' === $parts[2] && is_string( $value ) &&
			preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) && abs( (int) $value ) <= 1000000 ) { $value = (int) $value; }
		if ( null !== $value && ps_pen_paper_physics_program_scalar( $value ) ) { $facts[ $key ] = $value; }
	}
	return $facts;
}

function ps_pen_paper_physics_program_catalogue_sources( $universe_id, $keys, $internal = false ) {
	$sources = array( 'items' => array(), 'npcs' => array() );
	if ( ! $keys ) { return $sources; }
	$index = ps_pen_paper_physics_source_index( $universe_id, $internal, true, null, $internal );
	if ( is_wp_error( $index ) ) { return $index; }
	$wanted = array( 'items' => array(), 'npcs' => array() );
	foreach ( $keys as $key ) {
		$parts = explode( ':', $key, 3 );
		if ( ! wp_is_uuid( $parts[1] ) ) { continue; }
		$wanted[ 'item' === $parts[0] ? 'items' : 'npcs' ][ $parts[1] ] = true;
	}
	foreach ( $wanted as $group => $tags ) {
		foreach ( $index[ $group ] as $entry ) {
			$tag = $entry['entry_tag'];
			if ( ! is_string( $tag ) || ! isset( $tags[ $tag ] ) ) { continue; }
			if ( isset( $sources[ $group ][ $tag ] ) ) {
				return ps_pen_paper_physics_program_error( __( 'Ein Eintrags-Tag ist mehrfach vergeben. Bitte prüfe den Katalog; es wurde nichts verändert.', 'ps-pen-paper' ) );
			}
			$sources[ $group ][ $tag ] = $entry;
		}
		ksort( $sources[ $group ], SORT_STRING );
	}
	return $sources;
}

function ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $details = false, $replay_rolls = null, $replay_sequence = null, $replay_time = null, $scheduled = null, $campaign_id = 0, $editor_scope = null, $map_tokens = null, $action = null ) {
	if ( ! is_int( $universe_id ) || ! is_string( $revision ) || ! is_string( $program_id ) ||
		( '' !== $program_id && ! wp_is_uuid( $program_id ) ) || ! ps_pen_paper_physics_program_valid( $program ) ||
		! is_array( $participants ) || array( 'actor', 'target' ) !== array_keys( $participants ) ||
		! is_int( $participants['actor'] ) || ! is_int( $participants['target'] ) ||
		$participants['actor'] < 0 || $participants['target'] < 0 || ! is_string( $epoch ) ||
		( null !== $scheduled && ( ! is_int( $scheduled ) || abs( $scheduled ) > 1000000000000 ) ) ||
		( null !== $action && ( ! ps_pen_paper_physics_program_action_context_valid( $action ) || null !== $scheduled ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Vorschau oder die ausgewählten Figuren sind ungültig.', 'ps-pen-paper' ) );
	}
	if ( $participants['actor'] && $participants['actor'] === $participants['target'] ) {
		return ps_pen_paper_physics_program_error( __( 'Dieselbe Figur kann in dieser Vorschau noch nicht beide Rollen einnehmen. Wähle unterschiedliche Figuren.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_scope_lock( $universe_id, function () use ( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $details, $replay_rolls, $replay_sequence, $replay_time, $scheduled, $campaign_id, $editor_scope, $map_tokens, $action ) {
		$universe = ps_pen_paper_get_universe( $universe_id );
		$editor = $campaign_id ? ps_pen_paper_physics_editor_context( $campaign_id, $editor_scope ) : null;
		if ( is_wp_error( $editor ) ) { return $editor; }
		if ( ! $universe || ( $editor ? (int) $editor['universe']->ID !== $universe_id || $editor['epoch'] !== $epoch :
			! ps_pen_paper_can_manage_universe( $universe ) || ps_pen_paper_scope_epoch( $universe_id ) !== $epoch ) ) {
			return new WP_Error( 'forbidden', __( 'Das Universum oder deine Berechtigung wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$scope = $editor ? $editor['campaign'] : $universe;
		if ( isset( $action['item'] ) ) {
			$actor = $participants['actor'] ? ps_pen_paper_get_character( $scope, $participants['actor'] ) : null;
			if ( ! $actor ) { return ps_pen_paper_physics_conflict(); }
			$gear = ps_pen_paper_gear_state( (int) $actor->ID );
			if ( is_wp_error( $gear ) ) { return $gear; }
			if ( ( $gear['active']['items'][ $action['item']['id'] ] ?? null ) !== $action['item']['instance'] ) {
				return ps_pen_paper_physics_conflict();
			}
		}
		$document = $editor ? $editor['effective'] : ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $document ) ) { return $document; }
		if ( ( $editor ? $editor['revision'] : (string) $document['revision'] ) !== $revision || ( '' !== $program_id && ! isset( $document['physics_programs'][ $program_id ] ) ) ) {
			return ps_pen_paper_physics_conflict();
		}
		if ( $details && ( '' === $program_id || $document['physics_programs'][ $program_id ] !== $program ) ) {
			return ps_pen_paper_physics_program_error( __( 'Speichere die Physikregel vor der verbindlichen Vorschau.', 'ps-pen-paper' ) );
		}
		$rules = ps_pen_paper_get_rules( (int) $scope->ID );
		if ( ! is_array( $rules ) || ! ps_pen_paper_valid_rules_document( $rules ) ) {
			return ps_pen_paper_physics_program_error( __( 'Das Regelwerk für die Figurenvorschau ist nicht verfügbar.', 'ps-pen-paper' ) );
		}
		$state = array(); $bounds = array(); $snapshots = array(); $raw_states = array();
		$shared_bases = array(); $campaign_aliases = array(); $lock_ids = array();
		if ( $editor ) {
			$round = ps_pen_paper_play_round( $campaign_id );
			if ( is_wp_error( $round ) ) { return $round; }
			if ( $round ) { $lock_ids[] = $round['source_id']; }
		}
		foreach ( $participants as $role => $id ) {
			if ( ! $id ) { continue; }
			$post = ps_pen_paper_record_post( $id );
			if ( $post && 'pspp_npc' === $post->post_type ) {
				if ( ! $editor ) { return ps_pen_paper_physics_conflict(); }
				$npc = ps_pen_paper_get_npc( $scope, $id );
				if ( is_wp_error( $npc ) ) { return $npc; }
				if ( 'figure' !== $npc['status'] ) { return ps_pen_paper_physics_conflict(); }
				$raw_states[ $id ] = $npc; $lock_ids[] = $id;
				continue;
			}
			$character = ps_pen_paper_get_character( $scope, $id );
			if ( ! $character ) {
				return ps_pen_paper_physics_program_error( __( 'Eine ausgewählte Universumsfigur ist nicht verfügbar.', 'ps-pen-paper' ) );
			}
			$raw = ps_pen_paper_raw_character_state( $id );
			if ( is_wp_error( $raw ) ) { return $raw; }
			if ( ! $raw['active'] || null !== $raw['pending'] || ( ! $editor && isset( $raw['context'] ) ) ) {
				return ps_pen_paper_physics_program_error( __( 'Eine ausgewählte Figur ist nicht freigegeben oder hat einen offenen Antrag.', 'ps-pen-paper' ) );
			}
			$resolved = $editor ? ps_pen_paper_resolve_character_state( $scope, $character, false ) : $raw;
			if ( is_wp_error( $resolved ) ) { return $resolved; }
			if ( ! $resolved['active'] ) { return ps_pen_paper_physics_conflict(); }
			if ( $editor ) {
				$context = ps_pen_paper_adventure_physics_context( $scope, $id );
				if ( is_wp_error( $context ) ) { return $context; }
				$lock_ids = array_merge( $lock_ids, $context['locks'] );
				$campaign_aliases += $context['aliases'];
				if ( 'shared' === ( $raw['context']['mode'] ?? null ) ) {
					$base_id = $raw['context']['source_id'];
					$base = ps_pen_paper_raw_character_state( $base_id );
					if ( is_wp_error( $base ) ) { return $base; }
					if ( isset( $shared_bases[ $base_id ] ) || ! $base['active'] || null !== $base['pending'] ) { return ps_pen_paper_physics_conflict(); }
					$shared_bases[ $base_id ] = array( 'character_id' => $id, 'state' => $base );
				}
			}
			$validated = ps_pen_paper_context_snapshot( $resolved['active'], $rules );
			if ( is_wp_error( $validated ) ) { return $validated; }
			if ( $validated !== $resolved['active'] ) { return ps_pen_paper_physics_conflict(); }
			$snapshots[ $role ] = $resolved['active'];
			$raw_states[ $id ] = $raw;
			foreach ( $rules['fields'] as $field ) {
				if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ) { continue; }
				if ( ! array_key_exists( $field['id'], $resolved['active']['values'] ) ) { continue; }
				$value = $resolved['active']['values'][ $field['id'] ] ?? null;
				$maximum = $field['max'];
				if ( 'resource' === $field['type'] ) {
					$maximum = is_array( $value ) ? ( $value['maximum'] ?? null ) : null;
					$value = is_array( $value ) ? ( $value['current'] ?? null ) : null;
				}
				if ( ! is_int( $value ) || ! is_int( $maximum ) ) {
					return ps_pen_paper_physics_program_error( __( 'Ein Figurenwert ist nicht verfügbar oder ungültig.', 'ps-pen-paper' ) );
				}
				$key = $role . ':' . $field['id'];
				$state[ $key ] = $value;
				$bounds[ $key ] = array( 'min' => $field['min'], 'max' => $maximum );
			}
		}
		$programs = $document['physics_programs'] ?? array();
		$source_index = ps_pen_paper_physics_source_index( $universe_id, (bool) $editor, true, $editor ? $document : null, (bool) $editor );
		if ( is_wp_error( $source_index ) ) { return $source_index; }
		if ( is_array( $map_tokens ) && ! empty( $map_tokens['target'] ) ) {
			$selection = ps_pen_paper_map_selection( $scope );
			if ( is_wp_error( $selection ) ) { return $selection; }
			$scene = $selection['scene_id'] ? ps_pen_paper_get_scene( $scope, $selection['scene_id'] ) : null;
			if ( is_wp_error( $scene ) ) { return $scene; }
			$target_tokens = array_values( array_filter( $scene['published']['tokens'] ?? array(), static function ( $token ) use ( $map_tokens ) {
				return $token['id'] === $map_tokens['target'];
			} ) );
			$map_sources = ps_pen_paper_physics_map_object_source_symbols( $target_tokens, $source_index['symbols'] );
			if ( is_wp_error( $map_sources ) ) { return $map_sources; }
			$source_index['symbols'] = $map_sources['symbols'];
		}
		$triggers = ps_pen_paper_physics_program_triggers( $document );
		$event_tags = ps_pen_paper_physics_event_tags( $document );
		$event = null !== $action ? ps_pen_paper_physics_program_action_event( $action ) :
			array( 'event' => null !== $scheduled ? 'time_reached' : 'program_execution', 'tags' => array(),
				'properties' => null !== $scheduled ? array( 'at' => (string) $scheduled ) : array(), 'reaction_total' => null,
				'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null );
		if ( is_wp_error( $event ) ) { return $event; }
		$root_id = '' === $program_id ? null : $program_id;
		if ( null !== $root_id ) { $programs[ $root_id ] = $program; }
		$selected = ps_pen_paper_physics_program_event_selection( $program, $programs, $triggers, $event_tags, $event, $root_id );
		if ( is_wp_error( $selected ) ) { return $selected; }
		$chain = ps_pen_paper_physics_program_chain_relevant( $program, $programs, $selected, $source_index['symbols'], $root_id, true );
		if ( is_wp_error( $chain ) ) { return $chain; }
		$relevant = $chain['relevant']; $symbols = $chain['symbols']; $selected_with_chain = $chain['selected'];
		$has_chain = count( $selected_with_chain ) > count( $selected );
		$source_keys = ps_pen_paper_physics_program_catalogue_keys( $program, $programs, $triggers, $root_id, false, $symbols, $selected_with_chain );
		if ( is_wp_error( $source_keys ) ) { return $source_keys; }
		$catalogue_targets = ps_pen_paper_physics_program_catalogue_targets( $program, $relevant, $symbols );
		if ( is_wp_error( $catalogue_targets ) ) { return $catalogue_targets; }
		$source_keys = array_values( array_unique( array_merge( $source_keys, $catalogue_targets ) ) );
		sort( $source_keys, SORT_STRING );
		$sources = ps_pen_paper_physics_program_catalogue_sources( $universe_id, $source_keys, (bool) $editor );
		if ( is_wp_error( $sources ) ) { return $sources; }
		$facts = ps_pen_paper_physics_program_catalogue_facts( $source_keys, $sources );
		if ( is_wp_error( $facts ) ) { return $facts; }
		foreach ( $catalogue_targets as $key ) {
			if ( isset( $facts[ $key ] ) && is_int( $facts[ $key ] ) ) {
				$state[ $key ] = $facts[ $key ];
				unset( $facts[ $key ] );
				$bounds[ $key ] = array( 'min' => -1000000, 'max' => 1000000 );
			}
		}
		$facts = array_merge( $facts, ps_pen_paper_physics_program_resource_facts( $rules, $bounds ) );
		$time_keys = ps_pen_paper_physics_program_time_keys( $program, $relevant, $symbols );
		$time_snapshot = ps_pen_paper_physics_program_time_snapshot( $document, $time_keys, $replay_time, $scheduled );
		if ( is_wp_error( $time_snapshot ) ) { return $time_snapshot; }
		if ( null !== $time_snapshot ) {
			$time_facts = ps_pen_paper_universe_time_facts( $time_snapshot );
			if ( is_wp_error( $time_facts ) ) { return $time_facts; }
			$facts = array_merge( $facts, $time_facts );
		}
		$runtime_context = ps_pen_paper_physics_context_snapshot( $scope, $participants,
			ps_pen_paper_physics_context_keys( $program, $relevant, $symbols ), $map_tokens, $action );
		if ( is_wp_error( $runtime_context ) ) { return $runtime_context; }
		if ( null !== $runtime_context ) {
			$runtime_facts = ps_pen_paper_physics_context_facts( $runtime_context, $rules );
			if ( is_wp_error( $runtime_facts ) ) { return $runtime_facts; }
			$facts = array_merge( $facts, $runtime_facts );
		}
		$context_targets = ps_pen_paper_physics_context_effect_targets( $program, $relevant, $symbols );
		ps_pen_paper_physics_context_effect_state( $context_targets, $facts, $state, $bounds );
		if ( null !== $replay_sequence ) {
			$sequence = ps_pen_paper_physics_program_event_replay( $program, $programs, $triggers, $event_tags, $event,
				$facts, $state, $rules['dice'], $root_id, $replay_sequence, $deadline, ps_pen_paper_allowed_dice_mechanics( $rules ), false, $symbols, $sources );
		} else {
			$replay = null === $replay_rolls ? null : array( 'local' => array( 'steps' => PHP_INT_MAX, 'rolls' => $replay_rolls ) );
			$sequence = ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event,
				$facts, $state, $rules['dice'], $root_id, $deadline, $replay, ps_pen_paper_allowed_dice_mechanics( $rules ), false, $symbols );
			if ( ! is_wp_error( $sequence ) && $has_chain ) {
				$sequence = ps_pen_paper_physics_program_chain_preview( $sequence, $programs, $triggers, $facts, $rules['dice'],
					$deadline, $symbols, ps_pen_paper_allowed_dice_mechanics( $rules ), null, $sources );
			}
		}
		if ( is_wp_error( $sequence ) ) { return $sequence; }
		$result = $sequence['result'];
		$catalogue_plan = array(); $inventory_plan = array(); $npc_plan = array(); $map_object_plan = null;
		if ( $details && ( $catalogue_targets || $context_targets ) ) {
			$operations = ps_pen_paper_physics_program_effect_operations( $sequence, $root_id );
			if ( is_wp_error( $operations ) ) { return $operations; }
			if ( $catalogue_targets && $editor && ! ps_pen_paper_can_manage_universe( $universe ) ) {
				return new WP_Error( 'forbidden', __( 'Vorlagenwirkungen benötigen Universums-Verwaltungsrechte.', 'ps-pen-paper' ) );
			}
			$catalogue_plan = ps_pen_paper_physics_plan_catalogue_effects( $universe, $source_index, $sources, $operations, (bool) $editor );
			if ( is_wp_error( $catalogue_plan ) ) { return $catalogue_plan; }
			$inventory_plan = ps_pen_paper_physics_plan_inventory_effects( $scope, $participants, $runtime_context, $operations );
			if ( is_wp_error( $inventory_plan ) ) { return $inventory_plan; }
			$npc_plan = ps_pen_paper_physics_plan_npc_effects( $scope, $participants, $runtime_context, $operations );
			if ( is_wp_error( $npc_plan ) ) { return $npc_plan; }
			$map_object_plan = ps_pen_paper_physics_plan_map_object_effects( $scope, $runtime_context, $operations );
			if ( is_wp_error( $map_object_plan ) ) { return $map_object_plan; }
			if ( $map_object_plan ) { $lock_ids[] = $map_object_plan['scene_id']; }
		}
		$effect_steps = array(); $changed_roles = array();
		$all_results = array_column( $sequence['global_runs'], 'result' ); $all_results[] = $result;
		$all_results = array_merge( $all_results, array_column( $sequence['chain_runs'] ?? array(), 'result' ) );
		foreach ( $all_results as $run ) {
			foreach ( $run['trace'] as $step ) {
				if ( 'effect' !== $step['type'] ) { continue; }
				$range = $bounds[ $step['target'] ] ?? null;
				if ( ! $range || $step['after'] < $range['min'] || $step['after'] > $range['max'] ) {
					return ps_pen_paper_physics_program_step_error( $step['path'], __( 'Die Wirkung überschreitet die Grenzen des Ziels oder sein individuelles Ressourcenmaximum.', 'ps-pen-paper' ) );
				}
				list( $role, $field_id ) = explode( ':', $step['target'], 2 );
				if ( ! in_array( $role, array( 'actor', 'target' ), true ) ) { continue; }
				if ( in_array( $step['target'], $context_targets, true ) ) { continue; }
				$effect_steps[] = array( 'role' => $role, 'field_id' => $field_id, 'before' => $step['before'], 'after' => $step['after'] );
				$changed_roles[ $role ] = true;
			}
		}
		$effect_states = array();
		$final_state = $sequence['final_state'] ?? $result['state'];
		foreach ( $snapshots as $role => $snapshot ) {
			foreach ( $rules['fields'] as $field ) {
				$key = $role . ':' . $field['id'];
				if ( ! array_key_exists( $key, $final_state ) ) { continue; }
				if ( 'resource' === $field['type'] ) { $snapshot['values'][ $field['id'] ]['current'] = $final_state[ $key ]; }
				else { $snapshot['values'][ $field['id'] ] = $final_state[ $key ]; }
			}
			$validated = ps_pen_paper_context_snapshot( $snapshot, $rules );
			if ( is_wp_error( $validated ) ) { return $validated; }
			if ( $validated !== $snapshot ) {
				return ps_pen_paper_physics_program_error( __( 'Die Wirkungen würden weitere Figurenwerte verändern. Diese Folgewirkungen unterstützt die Figurenvorschau noch nicht.', 'ps-pen-paper' ) );
			}
			if ( isset( $changed_roles[ $role ] ) ) { $effect_states[ $participants[ $role ] ] = $snapshot; }
		}
		if ( $details && ! $editor && null === $scheduled && ! $effect_states && ! $catalogue_plan && ! $inventory_plan && ! $npc_plan ) {
			return ps_pen_paper_physics_program_error( __( 'Die Physikregel hat in dieser Vorschau keine Figuren-, Inventar- oder Vorlagenwirkung.', 'ps-pen-paper' ) );
		}
		$aliases = $editor ? $campaign_aliases : ps_pen_paper_physics_shared_sources( $universe_id, array_keys( $effect_states ) );
		if ( is_wp_error( $aliases ) ) { return $aliases; }
		foreach ( $effect_states as $id => $snapshot ) {
			$character = ps_pen_paper_get_character( $scope, $id );
			$valid = ps_pen_paper_check_character_gear( $scope, $character, $snapshot, true );
			if ( is_wp_error( $valid ) ) { return $valid; }
		}
		foreach ( $aliases as $id => $alias ) {
			if ( $editor ) { continue; }
			$scope = ps_pen_paper_record_post( $alias['scope_id'] );
			$character = ps_pen_paper_record_post( $id );
			$base_id = $alias['raw']['context']['source_id'];
			$snapshot = ps_pen_paper_context_snapshot( $effect_states[ $base_id ], $alias['rules'] );
			if ( ! is_wp_error( $snapshot ) ) { $snapshot = ps_pen_paper_apply_context_values( $snapshot, $alias['raw']['context'] ); }
			if ( ! is_wp_error( $snapshot ) ) {
				$validated = ps_pen_paper_context_snapshot( $snapshot, $alias['rules'] );
				if ( is_wp_error( $validated ) ) { $snapshot = $validated; }
				elseif ( $snapshot !== $validated ) { $snapshot = ps_pen_paper_physics_conflict(); }
			}
			if ( ! is_wp_error( $snapshot ) ) {
				$valid = ps_pen_paper_check_character_gear( $scope, $character, $snapshot, true );
				if ( is_wp_error( $valid ) ) { $snapshot = $valid; }
			}
			if ( is_wp_error( $snapshot ) ) {
				return new WP_Error( $snapshot->get_error_code(),
					sprintf( __( 'Konflikt mit einem verbundenen Kampagnenbogen: %s', 'ps-pen-paper' ), $snapshot->get_error_message() ) );
			}
		}
		if ( ! $details ) { return $sequence['global_runs'] || isset( $sequence['chain_runs'] ) ? $sequence : $result; }
		$output = array( 'result' => $result, 'rules' => $rules, 'bounds' => $bounds, 'states' => $raw_states,
			'effects' => array( 'states' => $effect_states, 'steps' => $effect_steps ), 'aliases' => $aliases );
		$output['sequence'] = $sequence; $output['programs'] = $programs; $output['triggers'] = $triggers;
		$output['catalogue_sources'] = $sources; $output['symbols'] = $symbols;
		$output['catalogue_plan'] = $catalogue_plan;
		$output['inventory_plan'] = $inventory_plan;
		$output['npc_plan'] = $npc_plan;
		$output['map_object_plan'] = $map_object_plan;
		if ( null !== $runtime_context ) { $output['runtime_context'] = $runtime_context; }
		if ( $editor ) {
			$output['shared_bases'] = $shared_bases;
			$output['lock_ids'] = array_values( array_unique( $lock_ids ) );
		}
		$output['receipt_version'] = ps_pen_paper_physics_program_has_group_effects( $program, $relevant ) ? 11 :
			( $has_chain && ps_pen_paper_physics_program_has_group_watchers( $selected_with_chain, $symbols, $relevant )
				? 10 : ( $time_snapshot ? 9 : ( $has_chain ? 8 : ( $catalogue_targets ? 7 : 6 ) ) ) );
		if ( $time_snapshot ) { $output['time_snapshot'] = $time_snapshot; }
		return $output;
	} );
}

// Callers authorize and resolve all sources before passing them to the interpreter.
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
