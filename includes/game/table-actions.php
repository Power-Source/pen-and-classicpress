<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_table_action_error() {
	return new WP_Error( 'table_action_conflict', __( 'Die Spielaktion ist ungültig oder wurde inzwischen geändert. Bitte aktualisiere den Spieltisch.', 'ps-pen-paper' ), array( 'status' => 409 ) );
}

function ps_pen_paper_table_action_catalog( $campaign ) {
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $link ) || is_wp_error( $round ) ) { return is_wp_error( $link ) ? $link : $round; }
	if ( empty( $link['universe_id'] ) ) { return array(); }
	$document = ps_pen_paper_universe_document( (int) $link['universe_id'] );
	if ( is_wp_error( $document ) ) { return $document; }
	$effective = ps_pen_paper_physics_campaign_document( $campaign, $document );
	$source_id = $round ? $round['source_id'] : (int) $campaign->ID;
	$source_link = ps_pen_paper_get_universe_link( $source_id );
	$selection = ps_pen_paper_physics_selection( $source_id );
	if ( is_wp_error( $effective ) || is_wp_error( $source_link ) || is_wp_error( $selection ) ) {
		return is_wp_error( $effective ) ? $effective : ( is_wp_error( $source_link ) ? $source_link : $selection );
	}
	$triggers = ps_pen_paper_physics_program_triggers( $effective );
	$event_tags = ps_pen_paper_physics_event_tags( $effective );
	$catalog = array();
	foreach ( $effective['physics_programs'] ?? array() as $id => $program ) {
		if ( true !== ( $program['player_action'] ?? false ) ||
			! ps_pen_paper_physics_rule_active( $id, $effective['physics_applicability'] ?? array(), $source_link['chapter'] ?? '', $selection ) ) { continue; }
		$global = ps_pen_paper_physics_program_global( $program );
		$trigger = $global ? ( $triggers[ $global['trigger'] ] ?? null ) : null;
		if ( $trigger && 'game_action' !== $trigger['event'] ) { $trigger = null; }
		$required = $trigger['tags'] ?? array();
		$excluded = $trigger['exclude_tags'] ?? array();
		$base_tags = array_merge( $event_tags['game_action'], $required );
		$any = $trigger['any_tags'] ?? array();
		$variants = $any && ! array_intersect( $any, $base_tags ) ? array_values( array_diff( $any, $excluded ) ) : array();
		$issue = '';
		if ( $trigger && ( 'any' !== $trigger['operator'] || array_intersect( $base_tags, $excluded ) ||
			( $any && ! array_intersect( $any, $base_tags ) && ! $variants ) ) ) {
			$issue = __( 'Die Bedingungen dieser Aktion widersprechen sich oder können am Tisch nicht erfüllt werden. Bitte wende dich an die Spielleitung.', 'ps-pen-paper' );
		}
		$catalog[ $id ] = array( 'name' => $program['name'], 'kind' => $trigger['kind'] ?? 'action',
			'tags' => $required, 'variants' => $variants, 'trigger' => $trigger, 'event_tags' => $event_tags, 'issue' => $issue );
	}
	uasort( $catalog, static function ( $a, $b ) { return strnatcasecmp( $a['name'], $b['name'] ); } );
	return $catalog;
}

function ps_pen_paper_table_action_event_valid( $event ) {
	$kind = $event['kind'] ?? '';
	if ( ! in_array( $kind, array( 'table_action_requested', 'table_action_decided' ), true ) ) { return false; }
	$keys = array( 'version', 'kind', 'visibility', 'recipient_id', 'actor_name', 'object_id', 'before', 'after', 'fields', 'rules_revision', 'table_action' );
	if ( isset( $event['id'] ) ) { $keys[] = 'id'; }
	$data = $event['table_action'] ?? null;
	if ( array_keys( $event ) !== $keys || 'owner' !== $event['visibility'] ||
		! is_int( $event['recipient_id'] ) || $event['recipient_id'] < 1 ||
		array( 'revision' => 0 ) !== $event['before'] || array( 'revision' => 0 ) !== $event['after'] ||
		array() !== $event['fields'] || ! is_array( $data ) ) { return false; }
	if ( 'table_action_decided' === $kind ) {
		return array( 'id', 'status', 'execution_id' ) === array_keys( $data ) &&
			is_string( $data['id'] ) && wp_is_uuid( $data['id'] ) &&
			in_array( $data['status'], array( 'executed', 'rejected', 'withdrawn' ), true ) &&
			is_string( $data['execution_id'] ) &&
			( 'executed' === $data['status'] ? wp_is_uuid( $data['execution_id'] ) : '' === $data['execution_id'] );
	}
	$keys = array( 'id', 'epoch', 'user_id', 'actor', 'target', 'item', 'action', 'description' );
	if ( array_key_exists( 'target_token', $data ) ) { $keys[] = 'target_token'; }
	if ( array_key_exists( 'rule_id', $data ) || array_key_exists( 'rule_name', $data ) ) { $keys[] = 'rule_id'; $keys[] = 'rule_name'; }
	return $keys === array_keys( $data ) &&
		is_string( $data['id'] ) && wp_is_uuid( $data['id'] ) &&
		is_string( $data['epoch'] ) && ( '' === $data['epoch'] || 'archived' === $data['epoch'] || wp_is_uuid( $data['epoch'] ) ) &&
		is_int( $data['user_id'] ) && $data['user_id'] === $event['recipient_id'] &&
		is_int( $data['actor'] ) && $data['actor'] > 0 && is_int( $data['target'] ) && $data['target'] >= 0 &&
		is_string( $data['item'] ) && ( '' === $data['item'] || wp_is_uuid( $data['item'] ) ) &&
		( ! array_key_exists( 'target_token', $data ) || ( is_string( $data['target_token'] ) && wp_is_uuid( $data['target_token'] ) && 0 === $data['target'] ) ) &&
		is_array( $data['action'] ) && array( 'kind', 'tags' ) === array_keys( $data['action'] ) &&
		ps_pen_paper_physics_program_action_context_valid( $data['action'] ) &&
		ps_pen_paper_valid_narration_text( $data['description'], 1000 ) &&
		( ! array_key_exists( 'rule_id', $data ) || ( is_string( $data['rule_id'] ) && wp_is_uuid( $data['rule_id'] ) &&
			ps_pen_paper_valid_narration_text( $data['rule_name'], 200 ) ) );
}

function ps_pen_paper_table_action_write_locked( $campaign, $kind, $data, $recipient ) {
	$event = array( 'version' => 1, 'kind' => $kind, 'visibility' => 'owner', 'recipient_id' => $recipient,
		'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $campaign->ID,
		'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ),
		'fields' => array(), 'rules_revision' => 0, 'table_action' => $data );
	if ( ! ps_pen_paper_table_action_event_valid( $event ) ) { return ps_pen_paper_table_action_error(); }
	return ps_pen_paper_insert_record( 'pspp_event', (int) $campaign->ID, array(
		'_pspp_event' => $event, '_pspp_visibility' => 'owner', '_pspp_recipient' => (string) $recipient,
		'_pspp_actor' => (string) get_current_user_id(),
	) );
}

function ps_pen_paper_table_action_lookup( $campaign, $id ) {
	global $wpdb;
	if ( ! is_string( $id ) || ! wp_is_uuid( $id ) ) { return ps_pen_paper_table_action_error(); }
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT p.ID, m.meta_value FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID
		WHERE p.post_parent=%d AND p.post_type='pspp_event' AND p.post_status='private'
		AND m.meta_key='_pspp_event' AND m.meta_value LIKE %s ORDER BY p.ID",
		(int) $campaign->ID, '%' . $wpdb->esc_like( $id ) . '%'
	), ARRAY_A );
	if ( $wpdb->last_error || ! is_array( $rows ) ) { return ps_pen_paper_table_action_error(); }
	$request = null; $decision = null;
	foreach ( $rows as $row ) {
		$event = maybe_unserialize( $row['meta_value'] );
		if ( ! is_array( $event ) || ! in_array( $event['kind'] ?? '', array( 'table_action_requested', 'table_action_decided' ), true ) ||
			( $event['table_action']['id'] ?? null ) !== $id ) { continue; }
		if ( ! ps_pen_paper_table_action_event_valid( $event ) ) { return ps_pen_paper_table_action_error(); }
		if ( 'table_action_requested' === $event['kind'] ) {
			if ( null !== $request ) { return ps_pen_paper_table_action_error(); }
			$request = $event;
		} else {
			if ( null !== $decision ) { return ps_pen_paper_table_action_error(); }
			$decision = $event;
		}
	}
	if ( ! $request || ( $decision && $decision['recipient_id'] !== $request['recipient_id'] ) ) { return ps_pen_paper_table_action_error(); }
	return array( 'request' => $request['table_action'], 'decision' => $decision ? $decision['table_action'] : null );
}

function ps_pen_paper_table_action_check( $campaign, $request ) {
	$epoch = ps_pen_paper_scope_epoch( (int) $campaign->ID );
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $epoch ) || is_wp_error( $round ) ) { return is_wp_error( $epoch ) ? $epoch : $round; }
	if ( $request['epoch'] !== $epoch || ! $round || 'guided' !== $round['mode'] || 'active' !== $round['status'] ) {
		return ps_pen_paper_table_action_error();
	}
	$user = ps_pen_paper_site_user( $request['user_id'] );
	$source = ps_pen_paper_record_post( $round['source_id'] );
	if ( ! $user || ! user_can( $user, 'read' ) || ! $source ||
		'' === ps_pen_paper_campaign_role( $campaign, $request['user_id'] ) ||
		! ps_pen_paper_campaign_lifecycle_visible( $source, $request['user_id'] ) ||
		! ps_pen_paper_campaign_lifecycle_visible( $campaign, $request['user_id'], $source ) ||
		! ps_pen_paper_campaign_universe_visible( $source, $request['user_id'] ) ||
		! ps_pen_paper_campaign_universe_visible( $campaign, $request['user_id'], $source ) ||
		! ps_pen_paper_campaign_chapter_visible( $source, $request['user_id'] ) ||
		! ps_pen_paper_campaign_chapter_visible( $campaign, $request['user_id'], $source ) ) {
		return ps_pen_paper_table_action_error();
	}
	$participant = ps_pen_paper_play_participant( $round, $request['user_id'] );
	$character = $participant ? ps_pen_paper_get_character( $campaign, $participant['character_id'] ) : null;
	if ( ! $participant || $participant['character_id'] !== $request['actor'] ||
		! $character || (int) $character->post_author !== $request['user_id'] ) { return ps_pen_paper_table_action_error(); }
	$allowed = ps_pen_paper_require_character_game_action( $campaign, $request['actor'] );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	if ( '' !== $request['item'] ) {
		$gear = ps_pen_paper_gear_state( $request['actor'] );
		if ( is_wp_error( $gear ) ) { return $gear; }
		if ( ! isset( $gear['active']['items'][ $request['item'] ] ) ) { return ps_pen_paper_table_action_error(); }
	}
	if ( isset( $request['target_token'] ) ) {
		$map = ps_pen_paper_map_state( $campaign, true );
		if ( is_wp_error( $map ) ) { return $map; }
		$available = false;
		foreach ( $map['scene']['tokens'] ?? array() as $token ) {
			if ( $token['id'] === $request['target_token'] && 'object' === $token['type'] && ( $token['visible'] ?? true ) ) {
				$available = true; break;
			}
		}
		if ( ! $available ) { return ps_pen_paper_table_action_error(); }
	}
	return true;
}

function ps_pen_paper_table_action_prepare( $campaign, $id, $participants ) {
	$entry = ps_pen_paper_table_action_lookup( $campaign, $id );
	if ( is_wp_error( $entry ) ) { return $entry; }
	$request = $entry['request'];
	if ( null !== $entry['decision'] || ! is_array( $participants ) ||
		array( 'actor', 'target' ) !== array_keys( $participants ) || $participants['actor'] !== $request['actor'] ||
		( $request['target'] && $participants['target'] !== $request['target'] ) ||
		( isset( $request['target_token'] ) && 0 !== $participants['target'] ) ) {
		return ps_pen_paper_table_action_error();
	}
	$allowed = ps_pen_paper_table_action_check( $campaign, $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$action = $request['action'];
	if ( '' !== $request['item'] ) {
		$gear = ps_pen_paper_gear_state( $request['actor'] );
		if ( is_wp_error( $gear ) ) { return $gear; }
		if ( ! isset( $gear['active']['items'][ $request['item'] ] ) ) { return ps_pen_paper_table_action_error(); }
		$action['item'] = array( 'id' => $request['item'], 'instance' => $gear['active']['items'][ $request['item'] ] );
	}
	return array( 'request' => $request, 'action' => $action );
}

function ps_pen_paper_table_action_submit( $campaign, $input ) {
	$selected = is_array( $input ) && array_key_exists( 'rule_id', $input );
	if ( ! is_array( $input ) || ! is_string( $input['action_id'] ?? null ) || ! wp_is_uuid( $input['action_id'] ) ||
		! is_int( $input['target'] ?? null ) || ! is_string( $input['item'] ?? null ) ||
		! is_string( $input['description'] ?? null ) ||
		( isset( $input['target_token'] ) && ( ! is_string( $input['target_token'] ) ||
			( '' !== $input['target_token'] && ( ! wp_is_uuid( $input['target_token'] ) || 0 !== $input['target'] ) ) ) ) ||
		( $selected ? ( ! is_string( $input['rule_id'] ) || ( '' !== $input['rule_id'] && ! wp_is_uuid( $input['rule_id'] ) ) ||
			! is_string( $input['variant'] ?? null ) ) : ! is_array( $input['action'] ?? null ) ) ) {
		return ps_pen_paper_table_action_error();
	}
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	$epoch = ps_pen_paper_scope_epoch( (int) $campaign->ID );
	if ( is_wp_error( $round ) || is_wp_error( $epoch ) ) { return is_wp_error( $round ) ? $round : $epoch; }
	$participant = $round ? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
	if ( ! $participant ) { return ps_pen_paper_table_action_error(); }
	$data = array( 'id' => $input['action_id'], 'epoch' => $epoch, 'user_id' => get_current_user_id(),
		'actor' => $participant['character_id'], 'target' => $input['target'], 'item' => $input['item'],
		'action' => $selected ? array( 'kind' => 'action', 'tags' => array() ) : $input['action'],
		'description' => trim( sanitize_textarea_field( $input['description'] ) ) );
	if ( isset( $input['target_token'] ) && '' !== $input['target_token'] ) { $data['target_token'] = $input['target_token']; }
	return ps_pen_paper_atomic_event( (int) $campaign->ID, static function () use ( $campaign, $data, $input, $selected ) {
		global $wpdb;
		$count = $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID
			WHERE p.post_parent=%d AND p.post_type='pspp_event' AND m.meta_key='_pspp_event' AND m.meta_value LIKE %s",
			(int) $campaign->ID, '%' . $wpdb->esc_like( $data['id'] ) . '%'
		) );
		if ( $wpdb->last_error || null === $count || (int) $count ) { return ps_pen_paper_table_action_error(); }
		$allowed = ps_pen_paper_table_action_check( $campaign, $data );
		if ( is_wp_error( $allowed ) ) { return $allowed; }
		if ( $data['target'] ) {
			$round = ps_pen_paper_play_round( (int) $campaign->ID );
			if ( is_wp_error( $round ) ) { return $round; }
			$valid_target = false;
			foreach ( $round['participants'] as $participant ) {
				if ( $participant['active'] && $participant['character_id'] === $data['target'] ) { $valid_target = true; break; }
			}
			if ( isset( $data['target_token'] ) ) {
				$map = ps_pen_paper_map_state( $campaign, true );
				if ( is_wp_error( $map ) ) { return $map; }
				$object_target = null;
				foreach ( $map['scene']['tokens'] ?? array() as $token ) {
					if ( $token['id'] === $data['target_token'] && 'object' === $token['type'] && ( $token['visible'] ?? true ) ) {
						$object_target = $token; break;
					}
				}
				if ( ! $object_target ) {
					return new WP_Error( 'table_action_target_unavailable', __( 'Das gewählte Kartenobjekt ist nicht mehr sichtbar. Bitte wähle erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
				}
			}
			if ( ! $valid_target ) {
				$map = ps_pen_paper_map_state( $campaign, true );
				if ( is_wp_error( $map ) ) { return $map; }
				foreach ( $map['scene']['tokens'] ?? array() as $token ) {
					if ( 'npc' === $token['type'] && ( $token['entity_id'] ?? 0 ) === $data['target'] ) {
						$post = ps_pen_paper_record_post( $data['target'] );
						$valid_target = $post && 'pspp_npc' === $post->post_type && 'private' === $post->post_status &&
							(int) $post->post_parent === (int) $campaign->ID;
						break;
					}
				}
			}
			if ( ! $valid_target ) {
				return new WP_Error( 'table_action_target_unavailable', __( 'Das gewählte Ziel ist nicht mehr verfügbar. Bitte wähle erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
		}
		if ( $selected && '' !== $input['rule_id'] ) {
			$catalog = ps_pen_paper_table_action_catalog( $campaign );
			if ( is_wp_error( $catalog ) ) { return $catalog; }
			$rule = $catalog[ $input['rule_id'] ] ?? null;
			if ( ! $rule || ( $rule['variants'] ? ! in_array( $input['variant'], $rule['variants'], true ) : '' !== $input['variant'] ) ) {
				return new WP_Error( 'table_action_unavailable', __( 'Diese Aktion oder Variante ist nicht mehr verfügbar. Bitte wähle erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			if ( '' !== $rule['issue'] ) { return new WP_Error( 'table_action_unavailable', $rule['issue'], array( 'status' => 409 ) ); }
			$tags = $rule['tags'];
			if ( '' !== $input['variant'] ) { $tags[] = $input['variant']; }
			$data['action'] = array( 'kind' => $rule['kind'], 'tags' => array_values( array_unique( $tags ) ) );
			$action = $data['action'];
			if ( '' !== $data['item'] ) {
				$gear = ps_pen_paper_gear_state( $data['actor'] );
				if ( is_wp_error( $gear ) ) { return $gear; }
				$action['item'] = array( 'id' => $data['item'], 'instance' => $gear['active']['items'][ $data['item'] ] );
			}
			$event = ps_pen_paper_physics_program_action_event( $action );
			if ( is_wp_error( $event ) ) { return $event; }
			if ( $rule['trigger'] ) {
				$matches = ps_pen_paper_physics_trigger_matches_event( $rule['trigger'], $rule['event_tags'], $event );
				if ( is_wp_error( $matches ) || ! $matches ) {
					return new WP_Error( 'table_action_item_mismatch', __( 'Diese Aktion passt nicht zum gewählten Gegenstand. Prüfe deine Auswahl oder frage die Spielleitung.', 'ps-pen-paper' ), array( 'status' => 409 ) );
				}
			}
			$data['rule_id'] = $input['rule_id']; $data['rule_name'] = $rule['name'];
		} elseif ( $selected && '' !== $input['variant'] ) { return ps_pen_paper_table_action_error(); }
		return ps_pen_paper_table_action_write_locked( $campaign, 'table_action_requested', $data, $data['user_id'] );
	} );
}

function ps_pen_paper_table_action_list( $campaign, $player_view = false ) {
	global $wpdb;
	$epoch = ps_pen_paper_scope_epoch( (int) $campaign->ID );
	if ( is_wp_error( $epoch ) ) { return $epoch; }
	$rows = $wpdb->get_col( $wpdb->prepare(
		"SELECT m.meta_value FROM $wpdb->posts p JOIN $wpdb->postmeta m ON m.post_id=p.ID
		WHERE p.post_parent=%d AND p.post_type='pspp_event' AND p.post_status='private'
		AND m.meta_key='_pspp_event' AND (m.meta_value LIKE %s OR m.meta_value LIKE %s) ORDER BY p.ID",
		(int) $campaign->ID, '%' . $wpdb->esc_like( 'table_action_requested' ) . '%',
		'%' . $wpdb->esc_like( 'table_action_decided' ) . '%'
	) );
	if ( $wpdb->last_error || ! is_array( $rows ) ) { return ps_pen_paper_table_action_error(); }
	$requests = array(); $decisions = array();
	foreach ( $rows as $row ) {
		$event = maybe_unserialize( $row );
		if ( ! is_array( $event ) || ! in_array( $event['kind'] ?? '', array( 'table_action_requested', 'table_action_decided' ), true ) ) { continue; }
		if ( ! ps_pen_paper_table_action_event_valid( $event ) || (int) $campaign->ID !== $event['object_id'] ) { return ps_pen_paper_table_action_error(); }
		$id = $event['table_action']['id'];
		if ( 'table_action_requested' === $event['kind'] ) {
			if ( isset( $requests[ $id ] ) ) { return ps_pen_paper_table_action_error(); }
			$requests[ $id ] = $event;
		} else {
			if ( isset( $decisions[ $id ] ) ) { return ps_pen_paper_table_action_error(); }
			$decisions[ $id ] = $event;
		}
	}
	$result = array();
	foreach ( $requests as $id => $event ) {
		$request = $event['table_action']; $decision = $decisions[ $id ] ?? null;
		if ( $decision && $decision['recipient_id'] !== $request['user_id'] ) { return ps_pen_paper_table_action_error(); }
		if ( $request['epoch'] !== $epoch || ( $request['user_id'] !== get_current_user_id() &&
			( $player_view || ! ps_pen_paper_can_manage_campaign( $campaign ) ) ) ) { continue; }
		$result[] = array( 'request' => $request, 'decision' => $decision ? $decision['table_action'] : null );
	}
	foreach ( $decisions as $id => $decision ) { if ( ! isset( $requests[ $id ] ) ) { return ps_pen_paper_table_action_error(); } }
	return $result;
}

function ps_pen_paper_table_action_decide( $campaign, $id, $status ) {
	if ( ! in_array( $status, array( 'rejected', 'withdrawn' ), true ) ) { return ps_pen_paper_table_action_error(); }
	return ps_pen_paper_atomic_event( (int) $campaign->ID, static function () use ( $campaign, $id, $status ) {
		$entry = ps_pen_paper_table_action_lookup( $campaign, $id );
		if ( is_wp_error( $entry ) ) { return $entry; }
		$request = $entry['request']; $epoch = ps_pen_paper_scope_epoch( (int) $campaign->ID );
		if ( is_wp_error( $epoch ) ) { return $epoch; }
		if ( $request['epoch'] !== $epoch || null !== $entry['decision'] ||
			( 'rejected' === $status ? ! ps_pen_paper_can_manage_campaign( $campaign ) : $request['user_id'] !== get_current_user_id() ) ) {
			return ps_pen_paper_table_action_error();
		}
		return ps_pen_paper_table_action_write_locked( $campaign, 'table_action_decided',
			array( 'id' => $id, 'status' => $status, 'execution_id' => '' ), $request['user_id'] );
	} );
}
