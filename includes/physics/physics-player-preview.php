<?php
/**
 * Provides the player-authorized physics preview.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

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
	$source_index = ps_pen_paper_physics_source_index( $link['universe_id'], true, true, null, true, $campaign );
	if ( is_wp_error( $source_index ) ) { return $source_index; }
	$symbols = $source_index['symbols'];
	if ( ! ps_pen_paper_physics_program_symbols_valid( $symbols ) || ! ps_pen_paper_physics_program_symbol_refs_valid( $program, $symbols ) ) {
		return ps_pen_paper_physics_program_error( __( 'Eine verwendete Symbolkennung fehlt oder passt nicht zum Baustein.', 'ps-pen-paper' ) );
	}
	$symbols_by_id = array_column( $symbols, null, 'id' );
	$keys = array(); $symbol_uses = array(); $known_values = array(); $effect_targets = array(); $lists = array( $program['steps'] );
	while ( $lists ) {
		foreach ( array_pop( $lists ) as $step ) {
			if ( in_array( $step['type'], array( 'group_effect', 'condition_effect', 'macro', 'global', 'event' ), true ) ) {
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
			if ( isset( $step['operand'] ) && 'condition' === $step['operand']['type'] ) {
				list( $role, $id ) = explode( ':', $step['operand']['value'], 2 );
				if ( 'actor' !== $role ) {
					return new WP_Error( 'player_physics_source_forbidden', __( 'In der Spielervorschau sind nur Zustände des eigenen Charakters verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
				}
				$keys[ 'actor:condition:' . $id ] = true;
				$symbol_uses[ $id ] = $symbols_by_id[ $id ];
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
		$condition_policy = null;
		$active_conditions = null;
		foreach ( $keys as $key => $_ ) {
			if ( 0 === strpos( $key, 'actor:condition:' ) ) {
				$id = substr( $key, strlen( 'actor:condition:' ) );
				if ( null === $condition_policy ) {
					$condition_policy = ps_pen_paper_condition_policy( $campaign );
					if ( is_wp_error( $condition_policy ) ) { return $condition_policy; }
					$active_conditions = ps_pen_paper_character_conditions( $campaign, $current, $state );
					if ( is_wp_error( $active_conditions ) ) { return $active_conditions; }
				}
				if ( ! wp_is_uuid( $id ) || ! isset( $condition_policy['definitions'][ $id ] ) ) { return ps_pen_paper_condition_error(); }
				$facts[ $key ] = isset( $active_conditions[ $id ] );
			}
			elseif ( 0 === strpos( $key, 'choice:actor:' ) ) {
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

