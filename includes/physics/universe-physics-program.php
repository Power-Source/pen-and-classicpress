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
		'condition_effect' => __( 'Charakterzustand verändern', 'ps-pen-paper' ),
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
			( 'condition' === $operand['type'] && is_string( $operand['value'] ) &&
				preg_match( '/^(actor|target):([0-9a-f-]{36})$/iD', $operand['value'], $matches ) && wp_is_uuid( $matches[2] ) ) ||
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
				case 'condition_effect':
					if ( array( 'type', 'condition', 'role', 'scope', 'operation' ) !== array_keys( $step ) ||
						! is_string( $step['condition'] ) || ! wp_is_uuid( $step['condition'] ) ||
						! in_array( $step['role'], array( 'actor', 'target' ), true ) ||
						! in_array( $step['scope'], array( 'local', 'universe' ), true ) ||
						! in_array( $step['operation'], array( 'set', 'remove' ), true ) ) { return false; }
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

require_once __DIR__ . '/physics-event-runtime.php';

require_once __DIR__ . '/physics-symbol-index.php';

require_once __DIR__ . '/physics-player-preview.php';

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
				elseif ( is_array( $operand ) && 'condition' === $operand['type'] ) {
					list( $role, $condition_id ) = explode( ':', $operand['value'], 2 );
					$key = $role . ':condition:' . $condition_id;
				}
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

require_once __DIR__ . '/physics-character-preview.php';

require_once __DIR__ . '/physics-interpreter.php';

