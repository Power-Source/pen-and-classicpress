<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_adventure_action_locks( $campaign, $character_id, $edge, $snapshot = array(), $attempt = 0 ) {
	$locks = array( (int) $campaign->ID, (int) $character_id );
	$condition_locks = ps_pen_paper_condition_lock_ids( $campaign, ps_pen_paper_record_post( $character_id ) );
	if ( is_wp_error( $condition_locks ) ) { return $condition_locks; }
	$locks = array_merge( $locks, $condition_locks );
	if ( isset( $edge['reaction']['npc'] ) ) {
		$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
		if ( is_wp_error( $link ) ) { return $link; }
		if ( is_array( $link ) && ! empty( $link['universe_id'] ) ) {
			$physics = ps_pen_paper_adventure_physics_context( $campaign, $character_id );
			if ( is_wp_error( $physics ) ) { return $physics; }
			$locks = array_merge( $locks, $physics['locks'] );
		}
	}
	if ( isset( $edge['resource_cost'] ) ) {
		$character = ps_pen_paper_get_character( $campaign, $character_id );
		if ( ! $character ) { return ps_pen_paper_adventure_error(); }
		$cost = ps_pen_paper_character_resource_cost( $campaign, $character, $edge['resource_cost']['resource'], $edge['resource_cost']['amount'] );
		if ( is_wp_error( $cost ) ) { return $cost; }
		$resource_locks = ps_pen_paper_character_resource_lock_ids( $campaign, $character, $cost );
		$locks = array_merge( $locks, $resource_locks['character_ids'], $resource_locks['scope_ids'] );
	}
	$reward = ps_pen_paper_scenario_reward( $snapshot, $edge, $attempt );
	if ( $reward && ps_pen_paper_adventure_reward_currency( $reward ) ) {
		$wallet = ps_pen_paper_wallet_context( $campaign, $character_id );
		if ( is_wp_error( $wallet ) ) { return $wallet; }
		$locks[] = (int) $wallet['character']->ID; $locks[] = (int) $wallet['currency_scope']->ID;
	}
	$locks = array_values( array_unique( $locks ) );
	sort( $locks, SORT_NUMERIC );
	return $locks;
}

function ps_pen_paper_adventure_physics_context( $campaign, $character_id ) {
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	$universe = ! is_wp_error( $link ) ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	$raw = $character_id ? ps_pen_paper_raw_character_state( $character_id ) : array();
	if ( is_wp_error( $raw ) ) { return $raw; }
	if ( ! $universe || ps_pen_paper_character_schema( ps_pen_paper_get_rules( $campaign->ID ) ) !== ps_pen_paper_character_schema( ps_pen_paper_get_rules( $universe->ID ) ) ) {
		return ps_pen_paper_physics_conflict();
	}
	$base_id = 'shared' === ( $raw['context']['mode'] ?? null ) ? $raw['context']['source_id'] : 0;
	if ( $base_id && ( $raw['context']['universe_id'] ?? null ) !== (int) $universe->ID ) { return ps_pen_paper_physics_conflict(); }
	$aliases = $base_id ? ps_pen_paper_physics_shared_sources( (int) $universe->ID, array( $base_id ) ) : array();
	if ( is_wp_error( $aliases ) ) { return $aliases; }
	$locks = array_merge( array( (int) $universe->ID ), array_keys( $aliases ) );
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	if ( $round ) { $locks[] = $round['source_id']; }
	if ( $base_id ) { $locks[] = $base_id; }
	return array( 'universe' => $universe, 'aliases' => $aliases, 'locks' => $locks, 'raw' => $raw );
}

function ps_pen_paper_adventure_map_item_transfer_plan( $snapshot, $scene_id, $token_id, $item_id, $character_id, $gear ) {
	if ( ! is_array( $snapshot ) || ! is_int( $scene_id ) || ! is_string( $token_id ) || ! wp_is_uuid( $token_id ) ||
		! is_string( $item_id ) || ! wp_is_uuid( $item_id ) || ! is_int( $character_id ) || $character_id < 1 ) {
		return ps_pen_paper_adventure_error();
	}
	if ( ! isset( $snapshot['scenes'][ $scene_id ]['tokens'] ) ) { return ps_pen_paper_adventure_error(); }
	$tokens = $snapshot['scenes'][ $scene_id ]['tokens'];
	foreach ( $tokens as &$token ) {
		if ( $token['id'] !== $token_id ) { continue; }
		if ( 'object' !== $token['type'] || empty( $token['visible'] ) || ! isset( $token['object'] ) ) {
			return new WP_Error( 'adventure_object_unavailable', __( 'Dieses Objekt ist in der aktuellen Abenteuerszene nicht verfügbar.', 'ps-pen-paper' ) );
		}
		$transfer = ps_pen_paper_transfer_scene_object_item( $token['object'], $token_id, $item_id, $gear );
		if ( is_wp_error( $transfer ) ) { return $transfer; }
		$token['object'] = $transfer['object'];
		unset( $token );
		$snapshot['scenes'][ $scene_id ]['tokens'] = $tokens;
		return array( 'snapshot' => $snapshot, 'gear' => $transfer['gear'],
			'interaction' => array( 'scene_id' => $scene_id, 'token_id' => $token_id, 'item_id' => $item_id,
				'item_map' => $transfer['id_map'], 'character_id' => $character_id ) );
	}
	unset( $token );
	return new WP_Error( 'adventure_object_unavailable', __( 'Dieses Objekt ist in der aktuellen Abenteuerszene nicht verfügbar.', 'ps-pen-paper' ) );
}

function ps_pen_paper_adventure_object_use_plan( $campaign, $object_id, $revision, $scene_id, $snapshot, $character, $physics_context, $token_id, &$cache_ids ) {
	if ( ! $campaign || ! is_int( $object_id ) || $object_id < 1 || ! is_int( $revision ) || $revision < 1 ||
		! is_int( $scene_id ) || $scene_id < 1 || ! is_array( $snapshot ) || ! isset( $snapshot['scenes'][ $scene_id ]['tokens'] ) ||
		! is_array( $character ) || ! isset( $character['post'] ) || ! is_array( $physics_context ) ||
		! is_string( $token_id ) || ! wp_is_uuid( $token_id ) || ! is_array( $cache_ids ) ) {
		return ps_pen_paper_adventure_error();
	}
	$tokens = $snapshot['scenes'][ $scene_id ]['tokens'];
	foreach ( $tokens as $token ) {
		if ( $token['id'] !== $token_id ) { continue; }
		if ( 'object' !== $token['type'] || empty( $token['visible'] ) || ! isset( $token['object']['items'][ $token_id ]['item'] ) ||
			! ps_pen_paper_valid_scene_object_inventory( $token['object'], $token_id ) ) {
			return new WP_Error( 'adventure_object_unavailable', __( 'Dieses sichtbare Objekt kann nicht verwendet werden.', 'ps-pen-paper' ) );
		}
		$item = $token['object']['items'][ $token_id ]['item'];
		$event = array( 'event' => 'item_use', 'tags' => ps_pen_paper_entity_tags( $item ), 'properties' => $item['properties'],
			'reaction_total' => null, 'success' => null, 'kind' => $item['kind'],
			'categories' => ps_pen_paper_entity_tags( $item, 'categories' ), 'entry_tag' => $item['entry_tag'] ?? null );
		$physics_context['require_global'] = true;
		$physics_context['adventure_map'] = array(
			'scene' => $snapshot['scenes'][ $scene_id ],
			'ref' => array( 'run_id' => $object_id, 'revision' => $revision, 'scene_id' => $scene_id, 'token_id' => $token_id ),
		);
		$map_result = null;
		$physics = ps_pen_paper_execute_physics_game_event_locked( $campaign, $physics_context['universe'], $character['post'],
			$physics_context['raw'], $event, $physics_context, $cache_ids, $map_result );
		if ( is_wp_error( $physics ) ) { return $physics; }
		if ( $map_result ) {
			foreach ( $tokens as &$candidate ) {
				if ( $candidate['id'] === $map_result['token_id'] ) { $candidate['object'] = $map_result['object']; break; }
			}
			unset( $candidate );
			if ( is_wp_error( ps_pen_paper_validate_scene_snapshot( $snapshot['scenes'][ $scene_id ] ) ) ) {
				return ps_pen_paper_physics_conflict();
			}
		}
		$snapshot['scenes'][ $scene_id ]['tokens'] = $tokens;
		return array( 'snapshot' => $snapshot, 'interaction' => array(
			'scene_id' => $scene_id, 'token_id' => $token_id, 'item_id' => $token_id,
			'character_id' => (int) $character['post']->ID, 'physics' => $physics,
		) );
	}
	unset( $tokens );
	return new WP_Error( 'adventure_object_unavailable', __( 'Dieses Objekt ist in der aktuellen Abenteuerszene nicht verfügbar.', 'ps-pen-paper' ) );
}

function ps_pen_paper_write_adventure_gear_transfer( $campaign, $character, $before, $after ) {
	$target = ps_pen_paper_shared_gear_target( (int) $character->ID );
	if ( is_wp_error( $target ) ) { return $target; }
	$scope_id = $target ? $target['scope_id'] : (int) $campaign->ID;
	$character_id = $target ? $target['character_id'] : (int) $character->ID;
	return ps_pen_paper_write_document_event( $scope_id, $character_id, '_pspp_gear', $before, $after,
		array( 'kind' => 'gear_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author,
			'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $scope_id )['revision'] ), false );
}

// Hold both scopes through commit, not just through the resource document write.
function ps_pen_paper_adventure_action_transaction( $campaign, $locks, $object_id, $write ) {
	if ( ! $campaign || ! is_array( $locks ) || ! is_int( $object_id ) || $object_id < 1 || ! is_callable( $write ) ) {
		return ps_pen_paper_adventure_error();
	}
	$locks = array_values( array_unique( $locks ) );
	sort( $locks, SORT_NUMERIC );
	$scope_ids = array( (int) $campaign->ID );
	foreach ( $locks as $id ) {
		if ( ! is_int( $id ) || $id < 1 ) { return ps_pen_paper_adventure_error(); }
		$post = ps_pen_paper_record_post( $id );
		if ( ! $post ) { return ps_pen_paper_adventure_error(); }
		if ( in_array( $post->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) ) { $scope_ids[] = (int) $post->ID; }
		elseif ( 0 === strpos( $post->post_type, 'pspp_' ) ) { $scope_ids[] = (int) $post->post_parent; }
	}
	$scope_ids = array_values( array_unique( $scope_ids ) );
	sort( $scope_ids, SORT_NUMERIC );
	$cache_ids = array();
	return ps_pen_paper_adventure_locks( $locks, function () use ( $scope_ids, $object_id, $write, &$cache_ids ) {
		$lock_scope = function ( $index ) use ( &$lock_scope, $scope_ids, $object_id, $write, &$cache_ids ) {
			if ( ! isset( $scope_ids[ $index ] ) ) {
				try {
					return ps_pen_paper_atomic_event( $object_id, function () use ( $write, &$cache_ids ) { return $write( $cache_ids ); } );
				} finally {
					foreach ( array_unique( $cache_ids ) as $id ) { clean_post_cache( $id ); }
				}
			}
			return ps_pen_paper_scope_lock( $scope_ids[ $index ], function () use ( &$lock_scope, $index, $scope_ids ) {
				if ( ! ps_pen_paper_scope_observe( $scope_ids[ $index ] ) ) {
					return new WP_Error( 'scope_changed', __( 'Die Runde oder das Universum wurde inzwischen wiederhergestellt. Bitte lade den aktuellen Stand neu.', 'ps-pen-paper' ) );
				}
				return $lock_scope( $index + 1 );
			} );
		};
		return $lock_scope( 0 );
	} );
}

function ps_pen_paper_execute_adventure_edge( $campaign, $character, $snapshot, $edge, $history, $locks, $event_id, $review, $attempt, &$cache_ids ) {
	if ( (int) $character['post']->post_author !== get_current_user_id() || ! ps_pen_paper_can_access_site() ||
		! ps_pen_paper_can_view_campaign( $campaign ) ) { return ps_pen_paper_adventure_error(); }
	$allowed = ps_pen_paper_require_character_game_action( $campaign, (int) $character['post']->ID, $edge['character_conditions'] ?? array() );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	if ( ! empty( $edge['gm_review'] ) && ( ! ps_pen_paper_valid_adventure_review( $review, get_current_user_id() ) ||
		$review['edge_id'] !== $edge['id'] || 'approved' !== $review['status'] ||
		! ps_pen_paper_adventure_reviewer_authority( $campaign, $review['reviewer_id'] ) ) ) {
		return new WP_Error( 'adventure_review_required', __( 'Diese Entscheidung benötigt eine aktuelle Freigabe der Spielleitung. Es wurden weder Kosten noch Fortschritt gespeichert.', 'ps-pen-paper' ) );
	}
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	$requirement = ps_pen_paper_adventure_requirement_value( $edge, $rules, $character['state'] );
	if ( is_wp_error( $requirement ) ) { return $requirement; }
	if ( $requirement && $requirement['value'] < $requirement['minimum'] ) {
		return new WP_Error( 'adventure_requirement_unmet', __( 'Die Voraussetzung für diese Entscheidung ist nicht erfüllt. Lade den Charakterbogen neu. Es wurde kein Fortschritt gespeichert.', 'ps-pen-paper' ) );
	}
	$conditions = ps_pen_paper_evaluate_adventure_conditions( $edge, $rules, $character['state'], $history, $snapshot['edges'], $snapshot['states'] ?? array() );
	if ( is_wp_error( $conditions ) ) { return $conditions; }
	if ( $conditions && ! $conditions['met'] ) {
		return new WP_Error( 'adventure_conditions_unmet', __( 'Die Wertebedingungen für diese Entscheidung sind nicht erfüllt. Es wurden weder Kosten, Belohnung noch Fortschritt gespeichert.', 'ps-pen-paper' ) );
	}
	$items = isset( $edge['items'] ) ? ps_pen_paper_adventure_items_result( $edge['items'], (int) $character['post']->ID ) : null;
	if ( is_wp_error( $items ) ) { return $items; }
	if ( $items && ! $items['met'] ) {
		return new WP_Error( 'adventure_items_unmet', __( 'Die benötigten Gegenstände fehlen im freigegebenen Inventar dieser Figur. Es wurden weder Kosten noch Fortschritt gespeichert.', 'ps-pen-paper' ) );
	}
	$cost = isset( $edge['resource_cost'] ) ? ps_pen_paper_character_resource_cost( $campaign, $character['post'], $edge['resource_cost']['resource'], $edge['resource_cost']['amount'] ) : null;
	if ( is_wp_error( $cost ) ) { return $cost; }
	if ( $cost && $cost['after'] < $cost['minimum'] ) {
		return new WP_Error( 'adventure_resource_insufficient', __( 'Für diesen Versuch reicht die freigegebene Ressource nicht aus. Es wurden weder Kosten noch Fortschritt gespeichert.', 'ps-pen-paper' ) );
	}
	if ( $cost ) {
		$resource_locks = ps_pen_paper_character_resource_lock_ids( $campaign, $character['post'], $cost );
		if ( array_diff( array_merge( $resource_locks['character_ids'], $resource_locks['scope_ids'] ), $locks ) ) {
			return new WP_Error( 'resource_cost_shared_conflict', __( 'Die Verbindung zum Basisbogen wurde inzwischen geändert. Bitte lade den Charakterbogen neu; es wurde nichts übernommen.', 'ps-pen-paper' ) );
		}
	}
	$effective_reward = ps_pen_paper_scenario_reward( $snapshot, $edge, $attempt );
	$reward_context = $effective_reward ? ps_pen_paper_adventure_reward_context( $campaign, $character['post'], $effective_reward ) : null;
	if ( is_wp_error( $reward_context ) ) { return $reward_context; }
	if ( $reward_context && $reward_context['wallet'] &&
		( ! in_array( (int) $reward_context['wallet']['character']->ID, $locks, true ) ||
			! in_array( (int) $reward_context['wallet']['currency_scope']->ID, $locks, true ) ) ) { return ps_pen_paper_adventure_reward_error(); }
	$roll = null; $target = $edge['success_scene'];
	if ( '' !== $edge['expression'] ) {
		$parsed = ps_pen_paper_parse_dice( $edge['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
		if ( is_wp_error( $parsed ) ) { return $parsed; }
		$attribute = null;
		if ( $edge['attribute'] ) {
			foreach ( $rules['fields'] as $field ) {
				if ( $field['id'] === $edge['attribute'] && in_array( $field['type'], array( 'attribute', 'number' ), true ) ) {
					$attribute = array( 'id' => $field['id'], 'label' => $field['label'], 'value' => $character['state']['active']['values'][ $field['id'] ] ); break;
				}
			}
			if ( ! $attribute || ! is_int( $attribute['value'] ) ) { return ps_pen_paper_adventure_error(); }
		}
		$result = ps_pen_paper_evaluate_dice( $parsed );
		$total = $result['total'] + ( $attribute ? $attribute['value'] : 0 );
		$success = $total >= $edge['threshold']; $target = $success ? $edge['success_scene'] : $edge['failure_scene'];
		$roll = array( 'expression' => $parsed['expression'], 'groups' => $result['groups'], 'modifier' => $result['modifier'],
			'attribute' => $attribute, 'total' => $total, 'threshold' => $edge['threshold'], 'success' => $success,
			'rules_revision' => $snapshot['rules_revision'] );
	}
	$entry = array( 'edge_id' => $edge['id'], 'source_scene' => $edge['from_scene'], 'choice' => $edge['choice'],
		'roll' => $roll, 'target_scene' => $target, 'date' => current_time( 'mysql', true ) );
	if ( $requirement ) { $entry['requirement'] = $requirement; }
	$charge = $cost && ( 'attempt' === $edge['resource_cost']['timing'] || null === $roll || $roll['success'] );
	if ( $cost ) { $entry['resource_cost'] = $charge ? $cost : null; }
	if ( $charge ) {
		$spent = ps_pen_paper_write_character_resource_cost( $campaign, $character['post'], $cost );
		if ( is_wp_error( $spent ) ) { return $spent; }
	}
	if ( $reward_context ) {
		$grant = 'decision' === $effective_reward['timing'] || null === $roll || $roll['success'];
		$reward = $grant ? ps_pen_paper_write_adventure_reward( $campaign, $character['post'], $effective_reward, $reward_context, (int) $event_id ) : null;
		if ( is_wp_error( $reward ) ) { return $reward; }
		$entry['reward'] = $reward;
	}
	elseif ( isset( $edge['reward'] ) || isset( $edge['repeat_reward'] ) ) { $entry['reward'] = null; }
	if ( $conditions ) { $entry['conditions'] = $conditions; }
	if ( ! empty( $edge['gm_review'] ) ) { $entry['review'] = $review; }
	if ( $items ) { $entry['items'] = $items; }
	if ( isset( $edge['effects'] ) ) {
		$entry['effects'] = ps_pen_paper_adventure_effects_result( $edge, $snapshot, $history, $roll );
		if ( is_wp_error( $entry['effects'] ) ) { return $entry['effects']; }
	}
	if ( isset( $snapshot['scenario'] ) ) { $entry['scenario_attempt'] = $attempt; }
	if ( isset( $edge['reaction'] ) ) {
		$decision_physics = null;
		if ( isset( $edge['reaction']['program_id'] ) && ps_pen_paper_adventure_reaction_triggered( $edge['reaction'], $roll ) ) {
			$programs = ps_pen_paper_adventure_decision_programs( $campaign );
			if ( is_wp_error( $programs ) ) { return $programs; }
			if ( ! isset( $programs[ $edge['reaction']['program_id'] ] ) ) {
				return new WP_Error( 'npc_decision_rule_unavailable', __( 'Die ausgewählte Physikregel für die NPC-Entscheidung ist in diesem Kapitel nicht verfügbar. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			$context = ps_pen_paper_adventure_physics_context( $campaign, (int) $character['post']->ID );
			if ( is_wp_error( $context ) ) { return $context; }
			if ( array_diff( $context['locks'], $locks ) ) { return ps_pen_paper_physics_conflict(); }
			$context['decision_program_id'] = $edge['reaction']['program_id'];
			$context['decision_program'] = $edge['reaction']['program'];
			$decision_physics = ps_pen_paper_execute_physics_game_event_locked( $campaign, $context['universe'], $character['post'],
				$context['raw'], ps_pen_paper_adventure_decision_event( $edge['reaction'] ), $context, $cache_ids );
			if ( is_wp_error( $decision_physics ) ) { return $decision_physics; }
		}
		$entry['reaction'] = ps_pen_paper_adventure_reaction_result( $edge['reaction'], $snapshot, $history, $entry, $decision_physics );
		if ( is_wp_error( $entry['reaction'] ) ) { return $entry['reaction']; }
		if ( null !== $entry['reaction'] && isset( $edge['reaction']['npc'] ) ) {
			$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
			if ( is_wp_error( $link ) ) { return $link; }
			if ( is_array( $link ) && ! empty( $link['universe_id'] ) ) {
				$context = ps_pen_paper_adventure_physics_context( $campaign, (int) $character['post']->ID );
				if ( is_wp_error( $context ) ) { return $context; }
				if ( array_diff( $context['locks'], $locks ) ) { return ps_pen_paper_physics_conflict(); }
				$npc = $edge['reaction']['npc'];
				$event = array( 'event' => 'npc_decision', 'tags' => $npc['tags'] ?? array(), 'properties' => array(),
					'reaction_total' => $entry['reaction']['total'], 'success' => $entry['reaction']['success'],
					'kind' => $npc['kind'], 'categories' => $npc['categories'] ?? null, 'entry_tag' => $npc['entry_tag'] ?? null );
				$physics = ps_pen_paper_execute_physics_game_event_locked( $campaign, $context['universe'], $character['post'],
					$context['raw'], $event, $context, $cache_ids );
				if ( is_wp_error( $physics ) ) { return $physics; }
				$entry['reaction']['physics'] = $physics;
			}
		}
	}
	$consequences = ps_pen_paper_write_adventure_character_conditions( $campaign, $character['post'], $edge, $roll, $locks, $entry['reaction'] ?? null );
	return is_wp_error( $consequences ) ? $consequences : $entry;
}
