<?php
/**
 * Builds a replayable physics preview for the selected participants.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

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
		$source_index = ps_pen_paper_physics_source_index( $universe_id, (bool) $editor, true, $editor ? $document : null, (bool) $editor, $editor ? $scope : null );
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
		$condition_plan = ps_pen_paper_physics_plan_condition_effects( $scope, $participants, $sequence, $symbols, null !== $scheduled );
		if ( is_wp_error( $condition_plan ) ) { return $condition_plan; }
		foreach ( $condition_plan as $condition_effect ) {
			$condition_locks = ps_pen_paper_condition_lock_ids( $scope, ps_pen_paper_record_post( $condition_effect['character_id'] ) );
			if ( is_wp_error( $condition_locks ) ) { return $condition_locks; }
			$lock_ids = array_merge( $lock_ids, $condition_locks );
		}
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
		if ( $details && ! $editor && null === $scheduled && ! $effect_states && ! $catalogue_plan && ! $inventory_plan && ! $npc_plan && ! $condition_plan ) {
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
		if ( $condition_plan ) { $output['condition_plan'] = $condition_plan; }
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
