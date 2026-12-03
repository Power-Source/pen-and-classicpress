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
		'effect' => __( 'Wert verändern', 'ps-pen-paper' ),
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
			( in_array( $operand['type'], array( 'source', 'variable' ), true ) && ps_pen_paper_physics_program_key( $operand['value'] ) ) );
}

function ps_pen_paper_physics_program_valid( $program ) {
	if ( ! is_array( $program ) || array( 'version', 'name', 'description', 'steps' ) !== array_keys( $program ) ||
		2 !== $program['version'] || ! is_string( $program['name'] ) || '' === trim( $program['name'] ) ||
		strlen( $program['name'] ) > 200 || sanitize_text_field( $program['name'] ) !== $program['name'] ||
		! is_string( $program['description'] ) || '' === trim( $program['description'] ) ||
		strlen( $program['description'] ) > 2000 || sanitize_textarea_field( $program['description'] ) !== $program['description'] ||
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
						! in_array( $step['operator'], array( 'add', 'subtract', 'multiply', 'divide' ), true ) ||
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
				case 'effect':
					if ( array( 'type', 'target', 'operator' ) !== array_keys( $step ) ||
						! ps_pen_paper_physics_program_key( $step['target'] ) ||
						! in_array( $step['operator'], array( 'set', 'add', 'subtract' ), true ) ) { return false; }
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
				case 'global':
					if ( ! $root || $global_seen || array( 'type', 'enabled', 'trigger', 'priority' ) !== array_keys( $step ) ||
						! is_bool( $step['enabled'] ) || ! is_string( $step['trigger'] ) ||
						( '' !== $step['trigger'] && ! wp_is_uuid( $step['trigger'] ) ) ||
						( $step['enabled'] && '' === $step['trigger'] ) ||
						! in_array( $step['priority'], array( 'protect', 'before' ), true ) ) { return false; }
					$global_seen = true;
					break;
				case 'event':
					if ( array( 'type', 'source', 'key' ) !== array_keys( $step ) ||
						! in_array( $step['source'], array( 'event', 'kind', 'entry_tag', 'tag', 'category', 'property', 'npc_total', 'npc_success' ), true ) ||
						! is_string( $step['key'] ) ||
						( in_array( $step['source'], array( 'tag', 'category', 'property' ), true )
							? ! ps_pen_paper_physics_program_key( $step['key'] ) : '' !== $step['key'] ) ) { return false; }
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
	return $triggers;
}

function ps_pen_paper_valid_physics_program_trigger( $trigger ) {
	if ( ( $trigger['event'] ?? null ) !== 'program_execution' ) { return ps_pen_paper_valid_physics_trigger( $trigger ); }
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
			if ( is_array( $step ) && ( $step['type'] ?? null ) === 'condition' ) {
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
			if ( 'condition' === $step['type'] ) { $lists[] = $step['then']; $lists[] = $step['else']; }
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

function ps_pen_paper_physics_programs_valid( $programs ) {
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
				$stack[] = array( $dependency, false );
			}
		}
	}
	return true;
}

function ps_pen_paper_physics_rule_containers_valid( $containers, $programs ) {
	if ( ! is_array( $containers ) || ! is_array( $programs ) ) { return false; }
	foreach ( $containers as $id => $container ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_array( $container ) ||
			array( 'version', 'name', 'description', 'macros', 'result_type' ) !== array_keys( $container ) ||
			1 !== $container['version'] || ! is_string( $container['name'] ) || '' === trim( $container['name'] ) ||
			strlen( $container['name'] ) > 200 || sanitize_text_field( $container['name'] ) !== $container['name'] ||
			! is_string( $container['description'] ) || '' === trim( $container['description'] ) ||
			strlen( $container['description'] ) > 2000 || sanitize_textarea_field( $container['description'] ) !== $container['description'] ||
			! is_array( $container['macros'] ) || ! $container['macros'] ||
			array_values( $container['macros'] ) !== $container['macros'] ||
			! in_array( $container['result_type'], array( 'any', 'number', 'text', 'boolean' ), true ) ) { return false; }
		foreach ( $container['macros'] as $macro_id ) {
			if ( ! is_string( $macro_id ) || ! wp_is_uuid( $macro_id ) || ! isset( $programs[ $macro_id ] ) ) { return false; }
		}
	}
	return true;
}

function ps_pen_paper_save_physics_rule_container( $universe_id, $id, $container, $revision, $epoch ) {
	if ( ! is_int( $universe_id ) || ! is_string( $id ) || ( '' !== $id && ! wp_is_uuid( $id ) ) ||
		! is_string( $revision ) || ! is_string( $epoch ) || ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Regel oder deine Berechtigung ist ungültig.', 'ps-pen-paper' ) );
	}
	$new = '' === $id;
	if ( $new ) { $id = wp_generate_uuid4(); }
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $id, $new, $container, $revision, $epoch ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Nur die Universumsleitung darf Regeln speichern.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( ps_pen_paper_scope_epoch( $universe_id ) !== $epoch || (string) $before['revision'] !== $revision ) { return ps_pen_paper_physics_conflict(); }
		$containers = $before['physics_rule_containers'] ?? array();
		if ( $new ? isset( $containers[ $id ] ) : ! isset( $containers[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die Regelkennung ist nicht verfügbar.', 'ps-pen-paper' ) );
		}
		$containers[ $id ] = $container;
		if ( ! ps_pen_paper_physics_rule_containers_valid( $containers, $before['physics_programs'] ?? array() ) ) {
			return ps_pen_paper_physics_program_error( __( 'Der Container ist unvollständig oder eine ausgewählte Physikregel fehlt.', 'ps-pen-paper' ) );
		}
		$after = $before; $after['revision']++; $after['physics_rule_containers'] = $containers;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
	return is_wp_error( $result ) ? $result : $id;
}

function ps_pen_paper_preview_physics_rule_container( $container, $programs, $facts, $state, $dice, $deadline, $mechanics ) {
	$id = 'b3000001-0000-4000-8000-000000000001';
	if ( ! ps_pen_paper_physics_rule_containers_valid( array( $id => $container ), $programs ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Container oder seine Physikregeln sind ungültig.', 'ps-pen-paper' ) );
	}
	$steps = array();
	foreach ( $container['macros'] as $macro_id ) { $steps[] = array( 'type' => 'macro', 'id' => $macro_id ); }
	$program = array( 'version' => 2, 'name' => $container['name'], 'description' => $container['description'], 'steps' => $steps );
	$result = ps_pen_paper_physics_program_preview( $program, $programs, $facts, $state, $dice, null, $deadline, null, null, null, null, $mechanics );
	if ( is_wp_error( $result ) ) { return $result; }
	if ( null === $result['value'] && ! array_filter( $result['trace'], static function ( $step ) { return 'effect' === $step['type']; } ) ) {
		return ps_pen_paper_physics_program_step_error( 'root', __( 'Die Regel hat weder ein Ergebnis noch eine Wirkung. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
	}
	$valid = ps_pen_paper_validate_program_result_type( $result, $container['result_type'] );
	return is_wp_error( $valid ) ? $valid : $result;
}

function ps_pen_paper_save_universe_physics_program( $universe_id, $id, $program, $revision ) {
	if ( ! is_int( $universe_id ) || ! is_string( $id ) || ( '' !== $id && ! wp_is_uuid( $id ) ) ||
		! is_string( $revision ) || ! ps_pen_paper_physics_program_valid( $program ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Physikregel kann nicht gespeichert werden. Prüfe Name, Beschreibung und Bausteine sowie deine Berechtigung.', 'ps-pen-paper' ) );
	}
	$new = '' === $id;
	if ( $new ) { $id = wp_generate_uuid4(); }
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $id, $new, $program, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Nur die Universumsleitung darf Physikregeln speichern.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$programs = $before['physics_programs'] ?? array();
		if ( ! $new && ! isset( $programs[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die zu bearbeitende Physikregel ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
		}
		if ( $new && isset( $programs[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die Kennung der Physikregel ist bereits vergeben. Bitte versuche es erneut.', 'ps-pen-paper' ) );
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

function ps_pen_paper_physics_program_operand( $operand, $facts, $state, $variables ) {
	if ( 'literal' === $operand['type'] ) { return $operand['value']; }
	$key = $operand['value'];
	if ( 'variable' === $operand['type'] ) {
		if ( array_key_exists( $key, $variables ) ) { return $variables[ $key ]; }
		return ps_pen_paper_physics_program_error( sprintf( __( 'Die Variable „%s“ wurde in diesem Ablauf noch nicht gespeichert.', 'ps-pen-paper' ), $key ) );
	}
	if ( array_key_exists( $key, $state ) ) { return $state[ $key ]; }
	if ( array_key_exists( $key, $facts ) ) { return $facts[ $key ]; }
	return ps_pen_paper_physics_program_error( sprintf( __( 'Die benötigte Quelle „%s“ ist nicht verfügbar.', 'ps-pen-paper' ), $key ) );
}

function ps_pen_paper_physics_program_event_valid( $event, $event_tags ) {
	if ( ! ps_pen_paper_valid_physics_event_tags( $event_tags ) || ! is_array( $event ) ||
		array( 'event', 'tags', 'properties', 'reaction_total', 'success', 'kind', 'categories', 'entry_tag' ) !== array_keys( $event ) ||
		! ps_pen_paper_valid_gallery_tags( $event['tags'] ) || ! is_array( $event['properties'] ) || count( $event['properties'] ) > 30 ||
		( null !== $event['kind'] && ( ! is_string( $event['kind'] ) || '' === $event['kind'] || strlen( $event['kind'] ) > 40 ) ) ||
		( null !== $event['categories'] && ! ps_pen_paper_valid_gallery_tags( $event['categories'] ) ) ||
		( null !== $event['entry_tag'] && ( ! is_string( $event['entry_tag'] ) || ! wp_is_uuid( $event['entry_tag'] ) ) ) ||
		! ( ( in_array( $event['event'], array( 'item_use', 'program_execution' ), true ) && null === $event['reaction_total'] && null === $event['success'] ) ||
			( 'npc_decision' === $event['event'] && is_int( $event['reaction_total'] ) && abs( $event['reaction_total'] ) <= 1000000 && is_bool( $event['success'] ) ) ) ) { return false; }
	foreach ( $event['properties'] as $name => $value ) {
		if ( ! is_string( $name ) || '' === trim( $name ) || strlen( $name ) > 200 || ! is_string( $value ) || strlen( $value ) > 1000 ) { return false; }
	}
	return true;
}

function ps_pen_paper_physics_program_event_value( $step, $event, $event_tags ) {
	if ( null === $event ) {
		return ps_pen_paper_physics_program_error( __( 'Für diesen Baustein fehlt ein Ereigniskontext. Wähle in der Vorschau ein Ereignis.', 'ps-pen-paper' ) );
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
			if ( 'item_use' !== $event['event'] || ! array_key_exists( $step['key'], $event['properties'] ) ) { break; }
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
	}
	return ps_pen_paper_physics_program_error( __( 'Dieser Ereigniswert ist im aktuellen Kontext nicht verfügbar oder ungültig.', 'ps-pen-paper' ) );
}

// This simulation does not authorize sources, write state, or create execution receipts.
function ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event, $facts, $state, $allowed_dice, $program_id = null, $deadline = null, $replay = null, $allowed_mechanics = array( 'sum' ), $legacy_implicit_sum = false ) {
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
		if ( 'program_execution' === $event['event'] || 'program_execution' === $trigger['event'] ) {
			$matches = 'program_execution' === $event['event'] && 'program_execution' === $trigger['event'] &&
				! array_diff( $trigger['tags'], $event['tags'] );
		} else {
			$formula = array( 'trigger' => $trigger['event'], 'trigger_definition' => array( 'definition' => $trigger, 'event_tags' => $event_tags ) );
			$matches = ps_pen_paper_physics_matches_game_event( $event['event'], $formula, $event['tags'], $event['properties'],
				$event['reaction_total'], $event['success'], $event['kind'], $event['categories'], $event['entry_tag'] );
		}
		if ( is_wp_error( $matches ) ) { return $matches; }
		if ( $matches ) { $selected[ $id ] = array( 'program' => $candidate, 'global' => $global, 'trigger' => $trigger ); }
	}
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
			'local' === $id ? $program_id : $id, $deadline, $rolls, $steps, $event, $event_tags, $allowed_mechanics, $legacy_implicit_sum );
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
function ps_pen_paper_physics_program_event_replay( $program, $programs, $triggers, $event_tags, $event, $facts, $state, $allowed_dice, $program_id, $saved, $deadline, $allowed_mechanics = array( 'sum' ), $legacy_implicit_sum = false ) {
	if ( ! is_array( $saved ) || array( 'event', 'event_tags', 'global_runs', 'result' ) !== array_keys( $saved ) ||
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
		$facts, $state, $allowed_dice, $program_id, $deadline, $replay, $allowed_mechanics, $legacy_implicit_sum );
	if ( is_wp_error( $result ) ) { return $result; }
	return $result === $saved ? $result : ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ereignisablauf stimmt nicht mit den eingefrorenen Regeln und Würfeln überein.', 'ps-pen-paper' ) );
}

function ps_pen_paper_physics_source_index( $universe_id ) {
	$universe = is_int( $universe_id ) ? ps_pen_paper_get_universe( $universe_id ) : null;
	if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) {
		return new WP_Error( 'physics_index_forbidden', __( 'Der Quellenindex ist nur für die Universumsleitung verfügbar.', 'ps-pen-paper' ) );
	}
	$document = ps_pen_paper_universe_document( $universe_id );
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
	$items = ps_pen_paper_item_catalogue( $universe );
	if ( is_wp_error( $items ) ) { return $items; }
	$npcs = ps_pen_paper_npc_records( $universe );
	if ( is_wp_error( $npcs ) ) { return $npcs; }
	$catalogue_items = array();
	foreach ( $items as $id => $state ) {
		$item = $state['item'];
		$catalogue_items[ $id ] = array(
			'entry_tag' => $item['entry_tag'] ?? null, 'revision' => $state['revision'], 'name' => $item['name'],
			'kind' => $item['kind'], 'tags' => $item['tags'] ?? array(), 'categories' => $item['categories'] ?? array(),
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
			'kind' => $npc['kind'], 'tags' => $npc['tags'] ?? array(), 'categories' => $npc['categories'] ?? array(),
			'level' => $npc['level'] ?? null, 'properties' => $npc['properties'], 'values' => $values,
		);
	}
	$chapter_tags = array();
	foreach ( $document['chapters'] ?? array() as $chapter ) {
		$chapter_tags = array_merge( $chapter_tags, $chapter['tags'] );
	}
	return array(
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
		'items' => $catalogue_items, 'npcs' => $catalogue_npcs,
	);
}

function ps_pen_paper_physics_player_preview( $campaign_id, $epoch, $program, $deadline ) {
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	if ( ! is_string( $epoch ) || ! ps_pen_paper_physics_program_valid( $program ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Spielervorschau ist ungültig.', 'ps-pen-paper' ) );
	}
	$keys = array(); $lists = array( $program['steps'] );
	while ( $lists ) {
		foreach ( array_pop( $lists ) as $step ) {
			if ( in_array( $step['type'], array( 'effect', 'macro', 'global', 'event' ), true ) ) {
				return ps_pen_paper_physics_program_error( __( 'Die Spielervorschau unterstützt noch keine Wirkungen, Regelaufrufe oder Ereignisse.', 'ps-pen-paper' ) );
			}
			if ( isset( $step['operand'] ) && 'source' === $step['operand']['type'] ) { $keys[ $step['operand']['value'] ] = true; }
			if ( 'condition' === $step['type'] ) { $lists[] = $step['then']; $lists[] = $step['else']; }
		}
	}
	$round = ps_pen_paper_play_round( $campaign_id );
	if ( is_wp_error( $round ) ) { return $round; }
	$participant = $round && 'completed' !== $round['status'] ? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
	$character = $participant ? ps_pen_paper_get_character( $campaign, $participant['character_id'] ) : null;
	if ( ! $character || (int) $character->post_author !== get_current_user_id() ) {
		return new WP_Error( 'player_character_unavailable', __( 'Dein aktiver Spielcharakter ist nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	return ps_pen_paper_with_item_character_locks( $campaign, array( $character ), function () use ( $campaign_id, $epoch, $program, $deadline, $keys, $character ) {
		$campaign = ps_pen_paper_get_campaign( $campaign_id );
		if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ||
			ps_pen_paper_scope_epoch( $campaign_id ) !== $epoch ) {
			return new WP_Error( 'scope_changed', __( 'Die Runde oder deine Berechtigung wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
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
		$values = array(); $resource_maxima = array();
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
			$values[ 'actor:' . $field['id'] ] = $value;
		}
		$facts = array(); $slots = ps_pen_paper_equipment_display_slots( $schema );
		foreach ( $keys as $key => $_ ) {
			if ( 'actor:name' === $key ) { $facts[ $key ] = $state['active']['name']; }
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
					if ( in_array( $tag, $instance['item']['tags'] ?? array(), true ) ) { $facts[ $key ] = true; break; }
				}
			}
		}
		return ps_pen_paper_physics_program_preview( $program, array(), $facts, $values, $rules['dice'], null, $deadline,
			null, null, null, null, ps_pen_paper_allowed_dice_mechanics( $rules ) );
	} );
}

function ps_pen_paper_physics_program_catalogue_keys( $program, $programs, $triggers, $program_id ) {
	$selected = array( $program );
	foreach ( $programs as $id => $candidate ) {
		$global = ps_pen_paper_physics_program_global( $candidate );
		if ( $id !== $program_id && $global && $global['enabled'] &&
			'program_execution' === ( $triggers[ $global['trigger'] ]['event'] ?? null ) &&
			empty( $triggers[ $global['trigger'] ]['tags'] ) ) { $selected[] = $candidate; }
	}
	$keys = array(); $visited = array();
	while ( $selected ) {
		$current = array_pop( $selected );
		$lists = array( $current['steps'] );
		while ( $lists ) {
			foreach ( array_pop( $lists ) as $step ) {
				if ( isset( $step['operand'] ) && 'source' === $step['operand']['type'] &&
					preg_match( '/^(item|npc):([0-9a-f-]{36}):(entry_tag|level|property:.+|value:.+|tag:.+)$/iD', $step['operand']['value'], $match ) &&
					wp_is_uuid( $match[2] ) ) {
					$keys[ $step['operand']['value'] ] = true;
				}
				if ( 'condition' === $step['type'] ) { $lists[] = $step['then']; $lists[] = $step['else']; }
				if ( 'macro' === $step['type'] && ! isset( $visited[ $step['id'] ] ) && isset( $programs[ $step['id'] ] ) ) {
					$visited[ $step['id'] ] = true; $selected[] = $programs[ $step['id'] ];
				}
			}
		}
	}
	$keys = array_keys( $keys ); sort( $keys, SORT_STRING );
	return $keys;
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

function ps_pen_paper_physics_program_catalogue_sources( $universe_id, $keys ) {
	$sources = array( 'items' => array(), 'npcs' => array() );
	if ( ! $keys ) { return $sources; }
	$index = ps_pen_paper_physics_source_index( $universe_id );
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

function ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $details = false, $replay_rolls = null, $replay_sequence = null ) {
	if ( ! is_int( $universe_id ) || ! is_string( $revision ) || ! is_string( $program_id ) ||
		( '' !== $program_id && ! wp_is_uuid( $program_id ) ) || ! ps_pen_paper_physics_program_valid( $program ) ||
		! is_array( $participants ) || array( 'actor', 'target' ) !== array_keys( $participants ) ||
		! is_int( $participants['actor'] ) || ! is_int( $participants['target'] ) ||
		$participants['actor'] < 0 || $participants['target'] < 0 || ! is_string( $epoch ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Vorschau oder die ausgewählten Figuren sind ungültig.', 'ps-pen-paper' ) );
	}
	if ( $participants['actor'] && $participants['actor'] === $participants['target'] ) {
		return ps_pen_paper_physics_program_error( __( 'Dieselbe Figur kann in dieser Vorschau noch nicht beide Rollen einnehmen. Wähle unterschiedliche Figuren.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_scope_lock( $universe_id, function () use ( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $details, $replay_rolls, $replay_sequence ) {
		$universe = ps_pen_paper_get_universe( $universe_id );
		if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) || ps_pen_paper_scope_epoch( $universe_id ) !== $epoch ) {
			return new WP_Error( 'forbidden', __( 'Das Universum oder deine Berechtigung wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$document = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $document ) ) { return $document; }
		if ( (string) $document['revision'] !== $revision || ( '' !== $program_id && ! isset( $document['physics_programs'][ $program_id ] ) ) ) {
			return ps_pen_paper_physics_conflict();
		}
		if ( $details && ( '' === $program_id || $document['physics_programs'][ $program_id ] !== $program ) ) {
			return ps_pen_paper_physics_program_error( __( 'Speichere die Physikregel vor der verbindlichen Vorschau.', 'ps-pen-paper' ) );
		}
		$rules = ps_pen_paper_get_rules( $universe_id );
		if ( ! is_array( $rules ) || ! ps_pen_paper_valid_rules_document( $rules ) ) {
			return ps_pen_paper_physics_program_error( __( 'Das Regelwerk für die Figurenvorschau ist nicht verfügbar.', 'ps-pen-paper' ) );
		}
		$state = array(); $bounds = array(); $snapshots = array(); $raw_states = array();
		foreach ( $participants as $role => $id ) {
			if ( ! $id ) { continue; }
			$character = ps_pen_paper_get_character( $universe, $id );
			if ( ! $character ) {
				return ps_pen_paper_physics_program_error( __( 'Eine ausgewählte Universumsfigur ist nicht verfügbar.', 'ps-pen-paper' ) );
			}
			$raw = ps_pen_paper_raw_character_state( $id );
			if ( is_wp_error( $raw ) ) { return $raw; }
			if ( ! $raw['active'] || null !== $raw['pending'] || isset( $raw['context'] ) ) {
				return ps_pen_paper_physics_program_error( __( 'Eine ausgewählte Figur ist nicht freigegeben oder hat einen offenen Antrag.', 'ps-pen-paper' ) );
			}
			$validated = ps_pen_paper_context_snapshot( $raw['active'], $rules );
			if ( is_wp_error( $validated ) ) { return $validated; }
			if ( $validated !== $raw['active'] ) { return ps_pen_paper_physics_conflict(); }
			$snapshots[ $role ] = $raw['active'];
			$raw_states[ $id ] = $raw;
			foreach ( $rules['fields'] as $field ) {
				if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ) { continue; }
				if ( ! array_key_exists( $field['id'], $raw['active']['values'] ) ) { continue; }
				$value = $raw['active']['values'][ $field['id'] ] ?? null;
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
		$triggers = ps_pen_paper_physics_program_triggers( $document );
		$event_tags = ps_pen_paper_physics_event_tags( $document );
		$event = array( 'event' => 'program_execution', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
			'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null );
		$root_id = '' === $program_id ? null : $program_id;
		$source_keys = ps_pen_paper_physics_program_catalogue_keys( $program, $programs, $triggers, $root_id );
		$sources = ps_pen_paper_physics_program_catalogue_sources( $universe_id, $source_keys );
		if ( is_wp_error( $sources ) ) { return $sources; }
		$facts = ps_pen_paper_physics_program_catalogue_facts( $source_keys, $sources );
		if ( is_wp_error( $facts ) ) { return $facts; }
		if ( null !== $replay_sequence ) {
			$sequence = ps_pen_paper_physics_program_event_replay( $program, $programs, $triggers, $event_tags, $event,
				$facts, $state, $rules['dice'], $root_id, $replay_sequence, $deadline, ps_pen_paper_allowed_dice_mechanics( $rules ) );
		} else {
			$replay = null === $replay_rolls ? null : array( 'local' => array( 'steps' => PHP_INT_MAX, 'rolls' => $replay_rolls ) );
			$sequence = ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event,
				$facts, $state, $rules['dice'], $root_id, $deadline, $replay, ps_pen_paper_allowed_dice_mechanics( $rules ) );
		}
		if ( is_wp_error( $sequence ) ) { return $sequence; }
		$result = $sequence['result'];
		$effect_steps = array(); $changed_roles = array();
		$all_results = array_column( $sequence['global_runs'], 'result' ); $all_results[] = $result;
		foreach ( $all_results as $run ) {
			foreach ( $run['trace'] as $step ) {
				if ( 'effect' !== $step['type'] ) { continue; }
				$range = $bounds[ $step['target'] ] ?? null;
				if ( ! $range || $step['after'] < $range['min'] || $step['after'] > $range['max'] ) {
					return ps_pen_paper_physics_program_step_error( $step['path'], __( 'Die Wirkung überschreitet die Grenzen des Figurenfelds oder sein individuelles Ressourcenmaximum.', 'ps-pen-paper' ) );
				}
				list( $role, $field_id ) = explode( ':', $step['target'], 2 );
				$effect_steps[] = array( 'role' => $role, 'field_id' => $field_id, 'before' => $step['before'], 'after' => $step['after'] );
				$changed_roles[ $role ] = true;
			}
		}
		$effect_states = array();
		foreach ( $snapshots as $role => $snapshot ) {
			foreach ( $rules['fields'] as $field ) {
				$key = $role . ':' . $field['id'];
				if ( ! array_key_exists( $key, $result['state'] ) ) { continue; }
				if ( 'resource' === $field['type'] ) { $snapshot['values'][ $field['id'] ]['current'] = $result['state'][ $key ]; }
				else { $snapshot['values'][ $field['id'] ] = $result['state'][ $key ]; }
			}
			$validated = ps_pen_paper_context_snapshot( $snapshot, $rules );
			if ( is_wp_error( $validated ) ) { return $validated; }
			if ( $validated !== $snapshot ) {
				return ps_pen_paper_physics_program_error( __( 'Die Wirkungen würden weitere Figurenwerte verändern. Diese Folgewirkungen unterstützt die Figurenvorschau noch nicht.', 'ps-pen-paper' ) );
			}
			if ( isset( $changed_roles[ $role ] ) ) { $effect_states[ $participants[ $role ] ] = $snapshot; }
		}
		if ( $details && ! $effect_states ) {
			return ps_pen_paper_physics_program_error( __( 'Die Physikregel hat in dieser Vorschau keine Figurenwirkung.', 'ps-pen-paper' ) );
		}
		$aliases = ps_pen_paper_physics_shared_sources( $universe_id, array_keys( $effect_states ) );
		if ( is_wp_error( $aliases ) ) { return $aliases; }
		foreach ( $effect_states as $id => $snapshot ) {
			$character = ps_pen_paper_get_character( $universe, $id );
			$valid = ps_pen_paper_check_character_gear( $universe, $character, $snapshot, true );
			if ( is_wp_error( $valid ) ) { return $valid; }
		}
		foreach ( $aliases as $id => $alias ) {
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
		if ( ! $details ) { return $sequence['global_runs'] ? $sequence : $result; }
		$output = array( 'result' => $result, 'rules' => $rules, 'bounds' => $bounds, 'states' => $raw_states,
			'effects' => array( 'states' => $effect_states, 'steps' => $effect_steps ), 'aliases' => $aliases );
		$has_event_step = false;
		foreach ( $result['trace'] as $entry ) { if ( 'event' === $entry['type'] ) { $has_event_step = true; break; } }
		if ( $sequence['global_runs'] || $has_event_step || $source_keys ) {
			$output['sequence'] = $sequence; $output['programs'] = $programs; $output['triggers'] = $triggers;
		}
		if ( $source_keys ) { $output['catalogue_sources'] = $sources; }
		return $output;
	} );
}

// Callers authorize and resolve all sources before passing them to the interpreter.
function ps_pen_paper_physics_program_preview( $program, $programs, $facts, $state, $allowed_dice, $program_id = null, $deadline = null, $replay_rolls = null, $expected_steps = null, $event = null, $event_tags = null, $allowed_mechanics = array( 'sum' ), $legacy_implicit_sum = false ) {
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
	$initial_state = $state; $value = null; $variables = array(); $trace = array(); $dice_count = 0; $roll_index = 0;
	$memory_limit = null === $deadline ? 0 : wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	$stack = array( array( 'steps' => $program['steps'], 'next' => 0, 'path' => 'root' ) );
	while ( $stack ) {
		if ( null !== $deadline && microtime( true ) > $deadline ) {
			return ps_pen_paper_physics_program_error( __( 'Die Vorschau benötigt zu viel Rechenzeit. Vereinfache die verschachtelten Regelaufrufe und versuche es erneut.', 'ps-pen-paper' ) );
		}
		if ( $memory_limit > 0 && memory_get_usage( true ) > $memory_limit * 0.8 ) {
			return ps_pen_paper_physics_program_error( __( 'Für die Vorschau steht nicht genügend Arbeitsspeicher zur Verfügung. Vereinfache die verschachtelten Regelaufrufe oder erhöhe den verfügbaren PHP-Arbeitsspeicher.', 'ps-pen-paper' ) );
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
			$operand = ps_pen_paper_physics_program_operand( $step['operand'], $facts, $state, $variables );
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
				$term = array( 'operator' => $step['operator'], 'rounding' => $step['rounding'] );
				$value = ps_pen_paper_physics_apply_term( $value, $term, $operand );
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
			case 'effect':
				if ( ! array_key_exists( $step['target'], $state ) || ! is_int( $state[ $step['target'] ] ) || ! is_int( $value ) ) {
					return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Baustein %s benötigt ein verfügbares Zahlenziel und einen Zahlenwert.', 'ps-pen-paper' ), $path ) );
				}
				$before = $state[ $step['target'] ];
				$after = 'set' === $step['operator'] ? $value : $before + ( 'add' === $step['operator'] ? $value : -$value );
				if ( abs( $after ) > 1000000 ) { return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Die Wirkung von Baustein %s liegt außerhalb des erlaubten Zahlenbereichs.', 'ps-pen-paper' ), $path ) ); }
				$state[ $step['target'] ] = $after;
				$entry['target'] = $step['target']; $entry['before'] = $before; $entry['after'] = $after;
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
				$value = ps_pen_paper_physics_program_event_value( $step, $event, $event_tags );
				if ( is_wp_error( $value ) ) { return ps_pen_paper_physics_program_step_error( $path, $value->get_error_message() ); }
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
