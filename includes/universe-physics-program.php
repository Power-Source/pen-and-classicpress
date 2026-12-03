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
		'math' => __( 'Rechnen', 'ps-pen-paper' ),
		'condition' => __( 'Wenn / sonst', 'ps-pen-paper' ),
		'effect' => __( 'Wert verändern', 'ps-pen-paper' ),
		'limit' => __( 'Zahlenwert begrenzen', 'ps-pen-paper' ),
		'roll' => __( 'Würfeln', 'ps-pen-paper' ),
		'macro' => __( 'Makro aufrufen', 'ps-pen-paper' ),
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
			( 'source' === $operand['type'] && ps_pen_paper_physics_program_key( $operand['value'] ) ) );
}

function ps_pen_paper_physics_program_valid( $program ) {
	if ( ! is_array( $program ) || array( 'version', 'name', 'description', 'steps' ) !== array_keys( $program ) ||
		2 !== $program['version'] || ! is_string( $program['name'] ) || '' === trim( $program['name'] ) ||
		strlen( $program['name'] ) > 200 || sanitize_text_field( $program['name'] ) !== $program['name'] ||
		! is_string( $program['description'] ) || '' === trim( $program['description'] ) ||
		strlen( $program['description'] ) > 2000 || sanitize_textarea_field( $program['description'] ) !== $program['description'] ||
		! is_array( $program['steps'] ) || array_values( $program['steps'] ) !== $program['steps'] ) { return false; }
	$lists = array( $program['steps'] );
	while ( $lists ) {
		foreach ( array_pop( $lists ) as $step ) {
			if ( ! is_array( $step ) || ! isset( $step['type'] ) || ! is_string( $step['type'] ) ) { return false; }
			switch ( $step['type'] ) {
				case 'value':
					if ( array( 'type', 'operand' ) !== array_keys( $step ) || ! ps_pen_paper_physics_program_operand_valid( $step['operand'] ) ) { return false; }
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
					$lists[] = $step['then']; $lists[] = $step['else'];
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
					if ( array( 'type', 'expression' ) !== array_keys( $step ) || ! is_string( $step['expression'] ) ||
						is_wp_error( ps_pen_paper_parse_dice( $step['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) ) ) ) { return false; }
					break;
				case 'macro':
					if ( array( 'type', 'id' ) !== array_keys( $step ) || ! is_string( $step['id'] ) || ! wp_is_uuid( $step['id'] ) ) { return false; }
					break;
				default:
					return false;
			}
		}
	}
	return true;
}

function ps_pen_paper_physics_program_validation_error( $program ) {
	if ( ! is_array( $program ) || ! isset( $program['steps'] ) || ! is_array( $program['steps'] ) ) {
		return ps_pen_paper_physics_program_error( __( 'Das Makro hat ein ungültiges Format.', 'ps-pen-paper' ) );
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
	return ps_pen_paper_physics_program_error( __( 'Bitte prüfe Titel, Beschreibung und das Format des Makros.', 'ps-pen-paper' ) );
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
		return ps_pen_paper_physics_program_error( __( 'Das Makro enthält ungültige Bausteine.', 'ps-pen-paper' ) );
	}
	if ( null !== $program_id ) { $programs[ $program_id ] = $program; }
	$snapshots = array(); $status = array(); $stack = array();
	foreach ( ps_pen_paper_physics_program_dependencies( $program ) as $id ) { $stack[] = array( $id, false ); }
	while ( $stack ) {
		list( $id, $done ) = array_pop( $stack );
		if ( $done ) { $status[ $id ] = 2; continue; }
		if ( 1 === ( $status[ $id ] ?? 0 ) ) {
			return ps_pen_paper_physics_program_error( __( 'Makros dürfen sich nicht unmittelbar oder mittelbar selbst aufrufen.', 'ps-pen-paper' ) );
		}
		if ( 2 === ( $status[ $id ] ?? 0 ) ) { continue; }
		if ( ! isset( $programs[ $id ] ) || ! ps_pen_paper_physics_program_valid( $programs[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Ein referenziertes Makro fehlt oder ist ungültig.', 'ps-pen-paper' ) );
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

function ps_pen_paper_save_universe_physics_program( $universe_id, $id, $program, $revision ) {
	if ( ! is_int( $universe_id ) || ! is_string( $id ) || ( '' !== $id && ! wp_is_uuid( $id ) ) ||
		! is_string( $revision ) || ! ps_pen_paper_physics_program_valid( $program ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Das Makro kann nicht gespeichert werden. Prüfe Titel, Beschreibung und Bausteine sowie deine Berechtigung.', 'ps-pen-paper' ) );
	}
	$new = '' === $id;
	if ( $new ) { $id = wp_generate_uuid4(); }
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $id, $new, $program, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Nur die Universumsleitung darf Makros speichern.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$programs = $before['physics_programs'] ?? array();
		if ( ! $new && ! isset( $programs[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Das zu bearbeitende Makro ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
		}
		if ( $new && isset( $programs[ $id ] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die Makrokennung ist bereits vergeben. Bitte versuche es erneut.', 'ps-pen-paper' ) );
		}
		$programs[ $id ] = $program;
		$snapshots = ps_pen_paper_physics_program_snapshots( $program, $programs, $id );
		if ( is_wp_error( $snapshots ) ) { return $snapshots; }
		$after = $before; $after['revision']++; $after['physics_programs'] = $programs;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
	return is_wp_error( $result ) ? $result : $id;
}

function ps_pen_paper_physics_program_operand( $operand, $facts, $state ) {
	if ( 'literal' === $operand['type'] ) { return $operand['value']; }
	$key = $operand['value'];
	if ( array_key_exists( $key, $state ) ) { return $state[ $key ]; }
	if ( array_key_exists( $key, $facts ) ) { return $facts[ $key ]; }
	return ps_pen_paper_physics_program_error( sprintf( __( 'Die benötigte Quelle „%s“ ist nicht verfügbar.', 'ps-pen-paper' ), $key ) );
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
	return array(
		'universe_id' => $universe_id, 'universe_revision' => $document['revision'],
		'functions' => ps_pen_paper_physics_program_functions(),
		'rules_revision' => $rules['revision'], 'dice' => $rules['dice'], 'fields' => array_column( $rules['fields'], null, 'id' ),
		'progression' => $rules['progression'] ?? null, 'event_tags' => ps_pen_paper_physics_event_tags( $document ),
		'gallery_tags' => ps_pen_paper_gallery_settings( $policy )['tags'],
		'categories' => array( 'item' => ps_pen_paper_catalogue_categories( $policy, 'item' ), 'npc' => ps_pen_paper_catalogue_categories( $policy, 'npc' ) ),
		'items' => $catalogue_items, 'npcs' => $catalogue_npcs,
	);
}

function ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $details = false, $replay_rolls = null ) {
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
	return ps_pen_paper_scope_lock( $universe_id, function () use ( $universe_id, $revision, $program_id, $program, $participants, $epoch, $deadline, $details, $replay_rolls ) {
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
			return ps_pen_paper_physics_program_error( __( 'Speichere das Makro vor der verbindlichen Vorschau.', 'ps-pen-paper' ) );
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
		$result = ps_pen_paper_physics_program_preview( $program, $document['physics_programs'] ?? array(), array(), $state,
			$rules['dice'], '' === $program_id ? null : $program_id, $deadline, $replay_rolls );
		if ( is_wp_error( $result ) ) { return $result; }
		$effect_steps = array(); $changed_roles = array();
		foreach ( $result['trace'] as $step ) {
			if ( 'effect' !== $step['type'] ) { continue; }
			$range = $bounds[ $step['target'] ] ?? null;
			if ( ! $range || $step['after'] < $range['min'] || $step['after'] > $range['max'] ) {
				return ps_pen_paper_physics_program_step_error( $step['path'], __( 'Die Wirkung überschreitet die Grenzen des Figurenfelds oder sein individuelles Ressourcenmaximum.', 'ps-pen-paper' ) );
			}
			list( $role, $field_id ) = explode( ':', $step['target'], 2 );
			$effect_steps[] = array( 'role' => $role, 'field_id' => $field_id, 'before' => $step['before'], 'after' => $step['after'] );
			$changed_roles[ $role ] = true;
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
		if ( ! $details ) { return $result; }
		if ( ! $effect_states ) {
			return ps_pen_paper_physics_program_error( __( 'Das Makro hat in dieser Vorschau keine Figurenwirkung.', 'ps-pen-paper' ) );
		}
		$aliases = ps_pen_paper_physics_shared_sources( $universe_id, array_keys( $effect_states ) );
		if ( is_wp_error( $aliases ) ) { return $aliases; }
		return array( 'result' => $result, 'rules' => $rules, 'bounds' => $bounds, 'states' => $raw_states,
			'effects' => array( 'states' => $effect_states, 'steps' => $effect_steps ), 'aliases' => $aliases );
	} );
}

// Callers authorize and resolve all sources before passing them to the interpreter.
function ps_pen_paper_physics_program_preview( $program, $programs, $facts, $state, $allowed_dice, $program_id = null, $deadline = null, $replay_rolls = null, $expected_steps = null ) {
	if ( ! is_array( $facts ) || ! is_array( $state ) || ! is_array( $allowed_dice ) || array_intersect_key( $facts, $state ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Ausführungskontext ist ungültig oder enthält doppelte Quellen.', 'ps-pen-paper' ) );
	}
	if ( null !== $replay_rolls && ( ! is_array( $replay_rolls ) || array_values( $replay_rolls ) !== $replay_rolls ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die gespeicherten Würfelwerte sind ungültig.', 'ps-pen-paper' ) );
	}
	if ( null !== $expected_steps && ( ! is_int( $expected_steps ) || $expected_steps < 0 ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ablauf ist ungültig.', 'ps-pen-paper' ) );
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
	$initial_state = $state; $value = null; $trace = array(); $dice_count = 0; $roll_index = 0;
	$memory_limit = null === $deadline ? 0 : wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	$stack = array( array( 'steps' => $program['steps'], 'next' => 0, 'path' => 'root' ) );
	while ( $stack ) {
		if ( null !== $deadline && microtime( true ) > $deadline ) {
			return ps_pen_paper_physics_program_error( __( 'Die Vorschau benötigt zu viel Rechenzeit. Vereinfache die verschachtelten Makroaufrufe und versuche es erneut.', 'ps-pen-paper' ) );
		}
		if ( $memory_limit > 0 && memory_get_usage( true ) > $memory_limit * 0.8 ) {
			return ps_pen_paper_physics_program_error( __( 'Für die Vorschau steht nicht genügend Arbeitsspeicher zur Verfügung. Vereinfache die verschachtelten Makroaufrufe oder erhöhe den verfügbaren PHP-Arbeitsspeicher.', 'ps-pen-paper' ) );
		}
		$frame = count( $stack ) - 1;
		if ( ! isset( $stack[ $frame ]['steps'][ $stack[ $frame ]['next'] ] ) ) { array_pop( $stack ); continue; }
		if ( null !== $expected_steps && count( $trace ) >= $expected_steps ) {
			return ps_pen_paper_physics_program_error( __( 'Der gespeicherte Ablauf stimmt nicht mit dem Makro überein.', 'ps-pen-paper' ) );
		}
		$index = $stack[ $frame ]['next']++;
		$step = $stack[ $frame ]['steps'][ $index ];
		$path = $stack[ $frame ]['path'] . '/' . ( $index + 1 );
		$operand = null;
		if ( isset( $step['operand'] ) ) {
			$operand = ps_pen_paper_physics_program_operand( $step['operand'], $facts, $state );
			if ( is_wp_error( $operand ) ) { return new WP_Error( $operand->get_error_code(), $operand->get_error_message(), array( 'path' => $path ) ); }
		}
		$entry = array( 'path' => $path, 'type' => $step['type'] );
		switch ( $step['type'] ) {
			case 'value':
				$value = $operand;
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
				$value = $entry['roll']['total'];
				if ( abs( $value ) > 1000000 ) { return ps_pen_paper_physics_program_step_error( $path, sprintf( __( 'Der Würfelwert von Baustein %s liegt außerhalb des erlaubten Zahlenbereichs.', 'ps-pen-paper' ), $path ) ); }
				break;
			case 'macro':
				$entry['macro_id'] = $step['id'];
				$stack[] = array( 'steps' => $snapshots[ $step['id'] ]['steps'], 'next' => 0, 'path' => $path . '/macro' );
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
