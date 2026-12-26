<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ps_pen_paper_table_members( $campaign ) {
	$ids = array_unique( array_map( 'intval', array_merge( array( $campaign->post_author ), get_post_meta( $campaign->ID, '_pspp_gm', false ), get_post_meta( $campaign->ID, '_pspp_player', false ) ) ) );
	$round = ps_pen_paper_play_round( $campaign->ID );
	if ( $round && ! is_wp_error( $round ) ) {
		$ids = array_column( array_filter( $round['participants'], static function ( $participant ) { return $participant['active']; } ), 'user_id' );
		if ( 'guided' === $round['mode'] ) { $ids[] = $round['host_id']; }
	}
	$members = array();
	foreach ( $ids as $id ) {
		$user = ps_pen_paper_site_user( $id );
		if ( $user && user_can( $user, 'read' ) ) {
			$members[ $id ] = array( 'id' => $id, 'name' => $user->display_name, 'role' => ps_pen_paper_campaign_role( $campaign, $id ) );
		}
	}
	return $members;
}

function ps_pen_paper_table_key( $campaign_id, $user_id, $kind, $epoch = null ) {
	if ( null === $epoch ) { $epoch = ps_pen_paper_scope_epoch( $campaign_id ); }
	if ( is_wp_error( $epoch ) ) { return $epoch; }
	return 'pspp_' . $kind . '_' . get_current_blog_id() . '_' . $campaign_id . '_' . $user_id . ( $epoch ? '_' . md5( $epoch ) : '' );
}

function ps_pen_paper_table_identity( $campaign, $user_id, $with_image = false ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) { return new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ) ); }
	$round = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	return ps_pen_paper_table_identity_authorized( $campaign, $user_id, $round, $with_image );
}

/**
 * Resolves a table identity after the caller has authorized access to the campaign.
 */
function ps_pen_paper_table_identity_authorized( $campaign, $user_id, $round, $with_image = false ) {
	$participant = $round ? ps_pen_paper_play_participant( $round, $user_id ) : null;
	$characters = $round ? ( $participant ? array( ps_pen_paper_record_post( $participant['character_id'] ) ) : array() ) :
		get_posts( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $campaign->ID, 'author' => $user_id, 'posts_per_page' => 2 ) );
	if ( count( $characters ) !== 1 ) { return array(); }
	$character = $characters[0]; $scope = $campaign;
	if ( ! $character || 'pspp_character' !== $character->post_type || 'private' !== $character->post_status ||
		(int) $character->post_parent !== (int) $campaign->ID || (int) $character->post_author !== $user_id ) { return array(); }
	$raw = ps_pen_paper_raw_character_state( $character->ID );
	if ( is_wp_error( $raw ) ) { return $raw; }
	if ( ! $raw['active'] ) { return array(); }
	if ( 'shared' === ( $raw['context']['mode'] ?? '' ) ) {
		$link = ps_pen_paper_get_universe_link( $campaign->ID );
		if ( is_wp_error( $link ) ) { return $link; }
		$source = ps_pen_paper_record_post( $raw['context']['source_id'] );
		$scope = ps_pen_paper_get_universe( $link['universe_id'] );
		if ( ! $scope || ! $source || $raw['context']['universe_id'] !== $scope->ID ||
			'pspp_character' !== $source->post_type || 'private' !== $source->post_status ||
			(int) $source->post_parent !== (int) $scope->ID || (int) $source->post_author !== $user_id ) { return array(); }
		$character = $source; $raw = ps_pen_paper_raw_character_state( $character->ID );
		if ( is_wp_error( $raw ) ) { return $raw; }
	}
	$portrait = ps_pen_paper_portrait_state( $character->ID );
	if ( is_wp_error( $portrait ) ) { return $portrait; }
	if ( empty( $portrait['active']['share'] ) || ! $raw['active'] ) { return array(); }
	$style = ps_pen_paper_image_view_style( $portrait['active']['view'] ?? null );
	if ( is_wp_error( $style ) ) { return $style; }
	$identity = array( 'name' => $raw['active']['name'], 'portrait_style' => $style,
		'portrait_key' => $portrait['active']['asset_id'] ? hash( 'sha256', wp_json_encode( array( $character->ID, $portrait ) ) ) : '' );
	if ( $with_image && $portrait['active']['asset_id'] ) {
		$image = ps_pen_paper_private_image_data( $scope, $portrait['active']['asset_id'] );
		if ( is_wp_error( $image ) ) { return $image; }
		$identity['image'] = $image;
	}
	return $identity;
}

function ps_pen_paper_table_portrait_request( $request ) {
	return ps_pen_paper_scope_write( (int) $request['id'], function () use ( $request ) {
		$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
		if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) {
			return new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
		}
		$epoch = ps_pen_paper_scope_epoch( $campaign->ID );
		if ( is_wp_error( $epoch ) ) { return $epoch; }
		if ( $epoch !== ( $request->get_param( 'scope_epoch' ) ?? '' ) ) { return new WP_Error( 'scope_changed', __( 'Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) ); }
		$members = ps_pen_paper_table_members( $campaign );
		if ( ! isset( $members[ (int) $request['user'] ] ) ) { return new WP_Error( 'forbidden', __( 'Diese Person nimmt nicht an der Runde teil.', 'ps-pen-paper' ), array( 'status' => 403 ) ); }
		$identity = ps_pen_paper_table_identity( $campaign, (int) $request['user'], true );
		if ( is_wp_error( $identity ) ) { return $identity; }
		if ( empty( $identity['image'] ) || $identity['portrait_key'] !== $request->get_param( 'key' ) ) {
			return new WP_Error( 'portrait_not_shared', __( 'Dieses Porträt ist nicht mehr freigegeben. Bitte aktualisiere die Runde.', 'ps-pen-paper' ), array( 'status' => 403 ) );
		}
		$response = rest_ensure_response( array( 'image' => $identity['image'] ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	} );
}

function ps_pen_paper_table_turn( $campaign_id ) {
	$turn = get_post_meta( $campaign_id, '_pspp_turn', true );
	return $turn ? $turn : array( 'revision' => 0, 'user_id' => 0, 'name' => __( 'Freies Spiel', 'ps-pen-paper' ) );
}

function ps_pen_paper_table_own_conditions( $campaign ) {
	$round = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	$participant = $round ? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
	if ( ! $participant ) { return null; }
	$character = ps_pen_paper_get_character( $campaign, $participant['character_id'] );
	if ( ! $character || (int) $character->post_author !== get_current_user_id() ) {
		return new WP_Error( 'table_character_unavailable', __( 'Dein Charakterstand ist nicht mehr verfügbar. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	$state = ps_pen_paper_resolve_character_state( $campaign, $character, false );
	if ( is_wp_error( $state ) ) { return $state; }
	if ( ! $state['active'] ) { return null; }
	$conditions = ps_pen_paper_character_conditions( $campaign, $character, $state );
	if ( is_wp_error( $conditions ) ) { return $conditions; }
	$result = array();
	foreach ( $conditions as $condition ) {
		$definition = $condition['definition'];
		$result[] = array( 'label' => $definition['label'], 'scope' => $condition['scope'],
			'also_local' => ! empty( $condition['also_local'] ), 'block_actions' => $definition['block_actions'],
			'block_join' => $definition['block_join'] );
	}
	return $result;
}

function ps_pen_paper_table_action_items( $campaign ) {
	$round = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	$participant = $round && 'guided' === $round['mode'] && 'active' === $round['status']
		? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
	if ( ! $participant ) { return null; }
	$character = ps_pen_paper_get_character( $campaign, $participant['character_id'] );
	if ( ! $character || (int) $character->post_author !== get_current_user_id() ) {
		return new WP_Error( 'table_character_unavailable', __( 'Dein Charakterstand ist nicht mehr verfügbar. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	$gear = ps_pen_paper_gear_state( $character->ID );
	if ( is_wp_error( $gear ) ) { return $gear; }
	$items = array();
	foreach ( $gear['active']['items'] as $id => $instance ) {
		$items[] = array( 'id' => $id, 'name' => $instance['item']['name'] );
	}
	return $items;
}

// Initial HTML renders chat separately; null means that its roll feed was not loaded here.
function ps_pen_paper_table_state( $campaign, $player_view = false, &$journal_page_one = null, $include_chat_rolls = true ) {
	if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ) );
	}
	$epoch = ps_pen_paper_scope_epoch( $campaign->ID );
	if ( is_wp_error( $epoch ) ) { return $epoch; }
	if ( ! ps_pen_paper_scope_observe( $campaign->ID ) ) { return new WP_Error( 'scope_changed', __( 'Die Runde wurde wiederhergestellt. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) ); }
	$play_round = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $play_round ) ) { return $play_round; }
	$members = ps_pen_paper_table_members( $campaign );
	foreach ( $members as &$member ) {
		$identity = ps_pen_paper_table_identity_authorized( $campaign, (int) $member['id'], $play_round );
		if ( is_wp_error( $identity ) ) { return $identity; }
		$member = array_merge( $member, $identity );
		$seen = get_transient( ps_pen_paper_table_key( $campaign->ID, $member['id'], 'seen', $epoch ) );
		$away = get_transient( ps_pen_paper_table_key( $campaign->ID, $member['id'], 'away', $epoch ) );
		$member['status'] = ! $seen ? 'unreported' : ( time() - (int) $seen > 120 ? 'offline' : ( false !== $away ? 'afk' : 'online' ) );
		$member['note'] = 'afk' === $member['status'] && is_string( $away ) ? $away : '';
	}
	unset( $member );
	$turn = ps_pen_paper_table_turn( $campaign->ID );
	if ( isset( $members[ $turn['user_id'] ] ) ) { $turn['name'] = $members[ $turn['user_id'] ]['name']; }
	$turn['available'] = ! $turn['user_id'] || isset( $members[ $turn['user_id'] ] );
	$round = ps_pen_paper_game_round( $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	$rolls = null;
	if ( $include_chat_rolls ) {
		$rolls = ps_pen_paper_chat_rolls( $campaign );
		if ( is_wp_error( $rolls ) ) { return $rolls; }
	} elseif ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Gruppenwürfe sind für dich nicht verfügbar.', 'ps-pen-paper' ) );
	}
	$journal = ps_pen_paper_get_events( $campaign, 1, $player_view || ! ps_pen_paper_can_manage_campaign( $campaign ) );
	if ( is_wp_error( $journal ) ) { return $journal; }
	$own_conditions = ps_pen_paper_table_own_conditions( $campaign );
	if ( is_wp_error( $own_conditions ) ) { return $own_conditions; }
	$action_requests = ps_pen_paper_table_action_list( $campaign, $player_view );
	if ( is_wp_error( $action_requests ) ) { return $action_requests; }
	$action_items = ps_pen_paper_table_action_items( $campaign );
	if ( is_wp_error( $action_items ) ) { return $action_items; }
	$action_choices = null;
	if ( null !== $action_items ) {
		$catalog = ps_pen_paper_table_action_catalog( $campaign );
		if ( is_wp_error( $catalog ) ) { return $catalog; }
		$action_choices = array();
		foreach ( $catalog as $id => $entry ) {
			$action_choices[] = array( 'id' => $id, 'name' => $entry['name'], 'variants' => $entry['variants'], 'issue' => $entry['issue'] );
		}
	}
	$messages = array();
	foreach ( $journal['events'] as $event ) {
		if ( 'physics_output' === $event['kind'] ) {
			$messages[] = array( 'id' => $event['id'], 'text' => $event['physics_output']['text'] );
			if ( count( $messages ) >= 5 ) { break; }
		}
	}
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ) );
	}
	$journal_page_one = $journal;
	return array( 'members' => array_values( $members ), 'turn' => $turn, 'game_round' => $round, 'chat_rolls' => $rolls, 'physics_messages' => $messages,
		'journal_head' => $journal['events'][0]['id'] ?? 0,
		'own_conditions' => $own_conditions, 'action_requests' => $action_requests, 'own_action_items' => $action_items,
		'own_action_choices' => $action_choices );
}

function ps_pen_paper_table_permission( $request ) {
	$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
	return $campaign && ps_pen_paper_can_access_site() && ps_pen_paper_can_view_campaign( $campaign )
		? true : new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
}

function ps_pen_paper_table_roll_request( $request ) {
	$allowed = ps_pen_paper_table_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$input = $request->get_json_params();
	if ( ! is_array( $input ) || count( $input ) !== 4 ||
		array_diff( array_keys( $input ), array( 'scope_epoch', 'rules_revision', 'player_view', 'roll' ) ) ||
		! isset( $input['scope_epoch'], $input['rules_revision'], $input['player_view'], $input['roll'] ) ||
		! is_string( $input['scope_epoch'] ) || ! is_string( $input['rules_revision'] ) ||
		! is_bool( $input['player_view'] ) || ! is_array( $input['roll'] ) ) {
		return new WP_Error( 'invalid_roll_request', __( 'Die Wurfdaten sind unvollständig. Es wurde nicht gewürfelt.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
	if ( ! $input['player_view'] && ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Leitungsansicht ist nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	$id = ps_pen_paper_roll_dice( (int) $campaign->ID, $input['roll'], $input['rules_revision'], $input['scope_epoch'], $input['player_view'] );
	if ( is_wp_error( $id ) ) { return $id; }
	$hidden = 'gm' === $input['roll']['visibility'] && ( $input['player_view'] || ! ps_pen_paper_can_manage_campaign( $campaign ) );
	$html = '';
	if ( ! $hidden ) {
		$event = ps_pen_paper_get_roll( $campaign, $id, $input['player_view'] );
		if ( is_wp_error( $event ) ) {
			return new WP_Error( 'roll_saved_unreadable', __( 'Der Wurf wurde gespeichert, sein Ergebnis konnte aber nicht geladen werden. Prüfe den Verlauf, bevor du erneut würfelst.', 'ps-pen-paper' ), array( 'status' => 500 ) );
		}
		ob_start();
		ps_pen_paper_render_roll_result( $event );
		$html = ob_get_clean();
	}
	$response = rest_ensure_response( array(
		'html' => $html,
		'message' => $hidden ? __( 'Der verdeckte Wurf wurde gespeichert.', 'ps-pen-paper' ) : __( 'Der Wurf wurde gespeichert.', 'ps-pen-paper' ),
	) );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function ps_pen_paper_table_character_response( $campaign, $character, $page_id, $player_view ) {
	$raw = ps_pen_paper_raw_character_state( $character->ID );
	$state = ps_pen_paper_character_state( $campaign, $character );
	if ( is_wp_error( $raw ) || is_wp_error( $state ) ) {
		return new WP_Error( 'character_saved_unreadable', __( 'Der Bogen wurde gespeichert, konnte aber nicht aktualisiert werden. Bitte lade ihn neu, bevor du erneut speicherst.', 'ps-pen-paper' ), array( 'status' => 500 ) );
	}
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	$level = null;
	if ( $state['active'] && ! empty( $rules['progression'] ) ) {
		$level_id = $rules['progression']['level_field'];
		$fields = array_column( $rules['fields'], null, 'id' );
		$level = $fields[ $level_id ]['label'] . ': ' . $state['active']['values'][ $level_id ];
	}
	ob_start();
	ps_pen_paper_render_character_stats( $campaign, $character, $state, $rules, $page_id, ! $player_view, true );
	$html = ob_get_clean();
	$status_html = null;
	$round = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $round ) ) {
		return new WP_Error( 'character_saved_unreadable', __( 'Der Bogen wurde gespeichert, die Runde konnte aber nicht aktualisiert werden. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 500 ) );
	}
	if ( $round ) {
		$participant = ps_pen_paper_play_participant( $round, get_current_user_id() );
		if ( $participant && (int) $participant['character_id'] === (int) $character->ID ) {
			ob_start();
			ps_pen_paper_render_table_character_status( $campaign, $participant );
			$status_html = ob_get_clean();
		}
	}
	$response = rest_ensure_response( array(
		'revision' => (string) $raw['revision'], 'snapshot' => $raw['pending'] ?: $raw['active'],
		'context' => $raw['context'] ?? null,
		'active_name' => $state['active'] ? $state['active']['name'] : __( 'Noch nicht freigegeben', 'ps-pen-paper' ),
		'pending' => null !== $state['pending'], 'level' => $level, 'html' => $html, 'status_html' => $status_html,
		'message' => __( 'Der Charakterbogen wurde gespeichert.', 'ps-pen-paper' ),
	) );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function ps_pen_paper_table_character_save_request( $request ) {
	$input = $request->get_json_params();
	$keys = array( 'scope_epoch', 'player_view', 'page_id', 'character_id', 'revision', 'rules_revision', 'complete', 'character' );
	if ( ! is_array( $input ) || count( $input ) !== count( $keys ) || array_diff( array_keys( $input ), $keys ) ||
		! isset( $input['scope_epoch'], $input['player_view'], $input['page_id'], $input['character_id'], $input['revision'], $input['rules_revision'], $input['complete'], $input['character'] ) ||
		! is_string( $input['scope_epoch'] ) || ! is_bool( $input['player_view'] ) || ! is_int( $input['page_id'] ) ||
		! is_int( $input['character_id'] ) || $input['character_id'] < 1 || ! is_string( $input['revision'] ) ||
		! is_string( $input['rules_revision'] ) || 'complete' !== $input['complete'] || ! is_array( $input['character'] ) ||
		! ps_pen_paper_frontend_page( $input['page_id'] ) ) {
		return new WP_Error( 'invalid_character_request', __( 'Der Charakterbogen wurde nicht vollständig übertragen. Es wurde nichts gespeichert.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$campaign_id = (int) $request['id'];
	return ps_pen_paper_with_character_lock( $input['character_id'], function () use ( $request, $input, $campaign_id ) {
		return ps_pen_paper_scope_write( $campaign_id, function () use ( $request, $input, $campaign_id ) {
			$allowed = ps_pen_paper_table_permission( $request );
			if ( is_wp_error( $allowed ) ) { return $allowed; }
			$campaign = ps_pen_paper_get_campaign( $campaign_id );
			$epoch = ps_pen_paper_scope_epoch( $campaign_id );
			if ( is_wp_error( $epoch ) ) { return $epoch; }
			if ( $epoch !== $input['scope_epoch'] ) {
				return new WP_Error( 'scope_changed', __( 'Die Runde wurde wiederhergestellt. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			if ( ! $input['player_view'] && ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
				return new WP_Error( 'forbidden', __( 'Diese Leitungsansicht ist nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
			}
			$character = ps_pen_paper_get_character( $campaign, $input['character_id'] );
			if ( ! $character || ( $input['player_view'] && (int) $character->post_author !== get_current_user_id() ) ) {
				return new WP_Error( 'forbidden', __( 'Du darfst diesen Charakter nicht bearbeiten.', 'ps-pen-paper' ), array( 'status' => 403 ) );
			}
			$saved = ps_pen_paper_save_character_locked( $campaign_id, $character->ID, (int) $character->post_author,
				$input['character'], $input['revision'], $input['rules_revision'], $input['player_view'] );
			if ( is_wp_error( $saved ) ) { return $saved; }
			return ps_pen_paper_table_character_response( $campaign, $character, $input['page_id'], $input['player_view'] );
		} );
	} );
}

function ps_pen_paper_table_character_context_request( $request ) {
	$input = $request->get_json_params();
	$keys = array( 'scope_epoch', 'player_view', 'page_id', 'character_id', 'revision', 'base_revision', 'rules_revision', 'complete', 'overrides', 'note', 'resources' );
	if ( ! is_array( $input ) || count( $input ) !== count( $keys ) || array_diff( array_keys( $input ), $keys ) ||
		! isset( $input['scope_epoch'], $input['player_view'], $input['page_id'], $input['character_id'], $input['revision'], $input['base_revision'], $input['rules_revision'], $input['complete'], $input['overrides'], $input['note'], $input['resources'] ) ||
		! is_string( $input['scope_epoch'] ) || ! is_bool( $input['player_view'] ) || ! is_int( $input['page_id'] ) || ! ps_pen_paper_frontend_page( $input['page_id'] ) ||
		! is_int( $input['character_id'] ) || $input['character_id'] < 1 || ! is_string( $input['revision'] ) ||
		! is_string( $input['base_revision'] ) || ! is_string( $input['rules_revision'] ) || 'complete' !== $input['complete'] ||
		! is_array( $input['overrides'] ) || ! is_string( $input['note'] ) || ! is_array( $input['resources'] ) ) {
		return new WP_Error( 'invalid_context_request', __( 'Die Kampagnenauflagen wurden nicht vollständig übertragen. Es wurde nichts gespeichert.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$allowed = ps_pen_paper_table_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$campaign_id = (int) $request['id'];
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$character = ps_pen_paper_get_character( $campaign, $input['character_id'] );
	if ( $input['player_view'] || ! $character || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Kampagnenauflagen freigeben.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	$before = ps_pen_paper_raw_character_state( $character->ID );
	if ( is_wp_error( $before ) ) { return $before; }
	$mode = $before['context']['mode'] ?? '';
	$source_id = $before['context']['source_id'] ?? 0;
	$write = function () use ( $request, $input, $campaign_id, $mode, $source_id ) {
		return ps_pen_paper_scope_write( $campaign_id, function () use ( $request, $input, $campaign_id, $mode, $source_id ) {
			$allowed = ps_pen_paper_table_permission( $request );
			if ( is_wp_error( $allowed ) ) { return $allowed; }
			$campaign = ps_pen_paper_get_campaign( $campaign_id );
			$character = ps_pen_paper_get_character( $campaign, $input['character_id'] );
			if ( ! $character || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
				return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Kampagnenauflagen freigeben.', 'ps-pen-paper' ), array( 'status' => 403 ) );
			}
			$epoch = ps_pen_paper_scope_epoch( $campaign_id );
			if ( is_wp_error( $epoch ) ) { return $epoch; }
			if ( $epoch !== $input['scope_epoch'] ) {
				return new WP_Error( 'scope_changed', __( 'Die Runde wurde wiederhergestellt. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			$current = ps_pen_paper_raw_character_state( $character->ID );
			if ( is_wp_error( $current ) ) { return $current; }
			if ( $mode !== ( $current['context']['mode'] ?? '' ) || $source_id !== ( $current['context']['source_id'] ?? 0 ) ) {
				return new WP_Error( 'conflict', __( 'Der Kampagnenkontext wurde geändert. Bitte lade den Bogen neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			$saved = ps_pen_paper_save_character_context_locked( $campaign_id, $character->ID, $input['revision'], $input['base_revision'],
				$input['rules_revision'], $input['overrides'], $input['note'], $input['resources'] );
			if ( is_wp_error( $saved ) ) { return $saved; }
			return ps_pen_paper_table_character_response( $campaign, $character, $input['page_id'], false );
		} );
	};
	return 'shared' === $mode
		? ps_pen_paper_with_character_context_locks( $campaign_id, $character->ID, $source_id, $write )
		: ps_pen_paper_with_character_lock( $character->ID, $write );
}

function ps_pen_paper_table_character_review_request( $request ) {
	$input = $request->get_json_params();
	$keys = array( 'scope_epoch', 'player_view', 'page_id', 'character_id', 'revision', 'decision' );
	if ( ! is_array( $input ) || count( $input ) !== count( $keys ) || array_diff( array_keys( $input ), $keys ) ||
		! isset( $input['scope_epoch'], $input['player_view'], $input['page_id'], $input['character_id'], $input['revision'], $input['decision'] ) ||
		! is_string( $input['scope_epoch'] ) || ! is_bool( $input['player_view'] ) || ! is_int( $input['page_id'] ) ||
		! ps_pen_paper_frontend_page( $input['page_id'] ) || ! is_int( $input['character_id'] ) || $input['character_id'] < 1 ||
		! is_string( $input['revision'] ) || ! in_array( $input['decision'], array( 'approve', 'reject' ), true ) ) {
		return new WP_Error( 'invalid_review_request', __( 'Die Freigabe wurde nicht vollständig übertragen. Es wurde nichts gespeichert.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$allowed = ps_pen_paper_table_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$campaign_id = (int) $request['id'];
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$character = ps_pen_paper_get_character( $campaign, $input['character_id'] );
	if ( $input['player_view'] || ! $character || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Charakteränderungen freigeben.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	$before = ps_pen_paper_raw_character_state( $character->ID );
	if ( is_wp_error( $before ) ) { return $before; }
	$is_base_request = null === $before['active'] && null !== $before['pending'] && 'shared' === ( $before['context']['mode'] ?? '' );
	$source_id = $is_base_request ? $before['context']['source_id'] : 0;
	$write = function () use ( $request, $input, $campaign_id, $is_base_request, $source_id ) {
		return ps_pen_paper_scope_write( $campaign_id, function () use ( $request, $input, $campaign_id, $is_base_request, $source_id ) {
			$allowed = ps_pen_paper_table_permission( $request );
			if ( is_wp_error( $allowed ) ) { return $allowed; }
			$campaign = ps_pen_paper_get_campaign( $campaign_id );
			$character = ps_pen_paper_get_character( $campaign, $input['character_id'] );
			if ( ! $character || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
				return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Charakteränderungen freigeben.', 'ps-pen-paper' ), array( 'status' => 403 ) );
			}
			$epoch = ps_pen_paper_scope_epoch( $campaign_id );
			if ( is_wp_error( $epoch ) ) { return $epoch; }
			if ( $epoch !== $input['scope_epoch'] ) {
				return new WP_Error( 'scope_changed', __( 'Die Runde wurde wiederhergestellt. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			$current = ps_pen_paper_raw_character_state( $character->ID );
			if ( is_wp_error( $current ) ) { return $current; }
			$current_base = null === $current['active'] && null !== $current['pending'] && 'shared' === ( $current['context']['mode'] ?? '' );
			if ( $current_base !== $is_base_request || ( $current_base && $source_id !== $current['context']['source_id'] ) ) {
				return new WP_Error( 'conflict', __( 'Der Charakterantrag wurde geändert. Bitte lade den Bogen neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			$result = ps_pen_paper_review_character_locked( $campaign_id, $character->ID, $input['decision'], $input['revision'] );
			if ( is_wp_error( $result ) ) { return $result; }
			return ps_pen_paper_table_character_response( $campaign, $character, $input['page_id'], false );
		} );
	};
	if ( $is_base_request && ! ( 'reject' === $input['decision'] && ! ps_pen_paper_record_post( $source_id ) ) ) {
		return ps_pen_paper_with_character_context_locks( $campaign_id, $character->ID, $source_id, $write );
	}
	return ps_pen_paper_with_character_lock( $character->ID, $write );
}

function ps_pen_paper_table_inventory_request( $request ) {
	$input = $request->get_body_params();
	$operations = array( 'equip_items', 'review_gear', 'grant_item', 'remove_items', 'set_item_outside', 'use_item', 'review_item_use', 'end_item_effect' );
	if ( ! is_array( $input ) || ! isset( $input['pspp_operation'], $input['pspp_scope_epoch'], $input['pspp_player_view'],
		$input['pspp_frontend_page'], $input['character_id'], $input['equipment_revision'], $input['equipment_complete'] ) ||
		! is_string( $input['pspp_operation'] ) || ! in_array( $input['pspp_operation'], $operations, true ) ||
		! is_string( $input['pspp_scope_epoch'] ) || ! in_array( $input['pspp_player_view'], array( '0', '1' ), true ) ||
		! is_string( $input['pspp_frontend_page'] ) || ! ctype_digit( $input['pspp_frontend_page'] ) ||
		! ps_pen_paper_frontend_page( (int) $input['pspp_frontend_page'] ) ||
		! is_string( $input['character_id'] ) || ! ctype_digit( $input['character_id'] ) || (int) $input['character_id'] < 1 ||
		! is_string( $input['equipment_revision'] ) || 'complete' !== $input['equipment_complete'] ||
		( isset( $input['equipment'] ) && ! is_array( $input['equipment'] ) ) ) {
		return new WP_Error( 'invalid_inventory_request', __( 'Die Inventaraktion wurde nicht vollständig übertragen. Es wurde nichts gespeichert.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$allowed = ps_pen_paper_table_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
	$character = ps_pen_paper_get_character( $campaign, (int) $input['character_id'] );
	$player_view = '1' === $input['pspp_player_view'];
	if ( ! $character || ( $player_view && (int) $character->post_author !== get_current_user_id() ) ||
		( ! $player_view && ! ps_pen_paper_can_manage_campaign( $campaign ) ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Inventaraktion ist nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	$operation = $input['pspp_operation'];
	$values = $input['equipment'] ?? array();
	$result = in_array( $operation, array( 'use_item', 'review_item_use', 'end_item_effect' ), true )
		? ps_pen_paper_use_item( $campaign, $character->ID, $operation, $values, $input['equipment_revision'], 'game', $input['pspp_scope_epoch'], $player_view )
		: ps_pen_paper_save_gear( $campaign, $character->ID, $operation, $values, $input['equipment_revision'], 'game', $input['pspp_scope_epoch'], $player_view );
	if ( is_wp_error( $result ) ) { return $result; }
	$refresh = ps_pen_paper_with_item_character_locks( $campaign, array( $character ), function () use ( $campaign, $character, $input, $player_view ) {
		$guard = ps_pen_paper_equipment_table_guard( $campaign, $character, $input['pspp_scope_epoch'], $player_view );
		if ( is_wp_error( $guard ) ) { return $guard; }
		$gear = ps_pen_paper_gear_state( $character->ID );
		$schema = ps_pen_paper_equipment_schema( $campaign );
		$state = ps_pen_paper_character_state( $campaign, $character );
		if ( is_wp_error( $gear ) || is_wp_error( $schema ) || is_wp_error( $state ) ) { return ps_pen_paper_equipment_error(); }
		$view_context = static function () { echo '<input type="hidden" name="pspp_view" value="lead">'; };
		if ( ! $player_view ) { add_action( 'pspp_form_context', $view_context ); }
		try {
			ob_start();
			ps_pen_paper_render_character_equipment( $campaign, $character, (int) $input['pspp_frontend_page'], false, 'game', ! $player_view, true );
			$html = ob_get_clean();
			ob_start();
			ps_pen_paper_render_character_loadout( $campaign, $character, $state['active'] ? $state['active']['name'] : __( 'Neu', 'ps-pen-paper' ), (int) $input['pspp_frontend_page'], 'game', ! $player_view );
			$loadout_html = ob_get_clean();
		} finally {
			if ( ! $player_view ) { remove_action( 'pspp_form_context', $view_context ); }
		}
		$response = ps_pen_paper_table_character_response( $campaign, $character, (int) $input['pspp_frontend_page'], $player_view );
		if ( is_wp_error( $response ) ) { return $response; }
		$data = $response->get_data();
		$data['inventory_html'] = $html;
		$data['loadout_html'] = $loadout_html;
		$data['message'] = __( 'Die Inventaraktion wurde gespeichert.', 'ps-pen-paper' );
		$response->set_data( $data );
		return $response;
	} );
	if ( is_wp_error( $refresh ) ) {
		return new WP_Error( 'inventory_saved_unreadable', __( 'Die Inventaraktion wurde gespeichert, der aktuelle Stand konnte aber nicht geladen werden. Prüfe den Bogen, bevor du die Aktion wiederholst.', 'ps-pen-paper' ), array( 'status' => 500 ) );
	}
	return $refresh;
}

function ps_pen_paper_table_request( $request ) {
	return ps_pen_paper_scope_write( (int) $request['id'], function () use ( $request ) { return ps_pen_paper_table_request_locked( $request ); }, 1 );
}

function ps_pen_paper_table_request_locked( $request ) {
	$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
	if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) { return new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) ); }
	$epoch = ps_pen_paper_scope_epoch( $campaign->ID );
	if ( is_wp_error( $epoch ) ) { return $epoch; }
	$expected = $request->get_param( 'scope_epoch' );
	if ( $epoch !== ( null === $expected ? '' : $expected ) ) { return new WP_Error( 'scope_changed', __( 'Die Runde wurde wiederhergestellt. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) ); }
	$journal_head = $request->get_param( 'journal_head' );
	$journal_page_id = $request->get_param( 'journal_page_id' );
	if ( null !== $journal_head && ( ! is_string( $journal_head ) || ! preg_match( '/^(0|[1-9][0-9]{0,17})$/D', $journal_head ) ||
		! is_string( $journal_page_id ) || ! preg_match( '/^(0|[1-9][0-9]{0,17})$/D', $journal_page_id ) ||
		( '0' !== $journal_page_id && ! ps_pen_paper_frontend_page( (int) $journal_page_id ) ) ) ) {
		return new WP_Error( 'invalid_journal', __( 'Das Spielprotokoll konnte nicht aktualisiert werden. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	if ( 'POST' === $request->get_method() ) {
		$input = $request->get_json_params();
		$operation = is_array( $input ) && isset( $input['operation'] ) && is_string( $input['operation'] ) ? $input['operation'] : '';
		if ( 'action_submit' === $operation ) {
			$result = ps_pen_paper_table_action_submit( $campaign, $input );
			if ( is_wp_error( $result ) ) { return $result; }
		} elseif ( in_array( $operation, array( 'action_reject', 'action_withdraw' ), true ) ) {
			$result = ps_pen_paper_table_action_decide( $campaign, $input['action_id'] ?? null,
				'action_reject' === $operation ? 'rejected' : 'withdrawn' );
			if ( is_wp_error( $result ) ) { return $result; }
		} elseif ( 'turn' === $operation ) {
			if ( ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
				return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf den Zug wechseln.', 'ps-pen-paper' ), array( 'status' => 403 ) );
			}
			$members = ps_pen_paper_table_members( $campaign );
			$before = ps_pen_paper_table_turn( $campaign->ID );
			if ( ! isset( $input['user_id'], $input['revision'] ) || ! is_int( $input['user_id'] ) || ! is_int( $input['revision'] ) || $input['revision'] !== $before['revision'] ) {
				return new WP_Error( 'conflict', __( 'Der Zugstand ist ungültig oder wurde inzwischen geändert. Bitte aktualisiere die Runde.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			$id = $input['user_id'];
			if ( 0 !== $id && ! isset( $members[ $id ] ) ) {
				return new WP_Error( 'invalid_member', __( 'Diese Person gehört nicht zur Runde.', 'ps-pen-paper' ), array( 'status' => 400 ) );
			}
			if ( $id !== $before['user_id'] ) {
				$after = array( 'revision' => $before['revision'] + 1, 'user_id' => $id, 'name' => $id ? $members[ $id ]['name'] : __( 'Freies Spiel', 'ps-pen-paper' ) );
				$saved = ps_pen_paper_save_document_event( $campaign->ID, $campaign->ID, '_pspp_turn', $before, $after, array(
					'kind' => 'turn_changed', 'visibility' => 'group', 'recipient_id' => 0,
					'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'],
				) );
				if ( is_wp_error( $saved ) ) {
					return $saved;
				}
			}
		} elseif ( in_array( $operation, array( 'join', 'heartbeat', 'afk', 'back', 'leave' ), true ) ) {
			$members = ps_pen_paper_table_members( $campaign );
			if ( ! isset( $members[ get_current_user_id() ] ) ) {
				return new WP_Error( 'not_member', __( 'Nur eingetragene Rundenteilnehmer können ihre Anwesenheit teilen.', 'ps-pen-paper' ), array( 'status' => 403 ) );
			}
			$seen_key = ps_pen_paper_table_key( $campaign->ID, get_current_user_id(), 'seen', $epoch );
			$away_key = ps_pen_paper_table_key( $campaign->ID, get_current_user_id(), 'away', $epoch );
			if ( ! in_array( $operation, array( 'join', 'leave' ), true ) && ! get_transient( $seen_key ) ) {
				return new WP_Error( 'presence_inactive', __( 'Die Anwesenheitsanzeige ist beendet. Bitte teile deinen Status bei Bedarf erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			if ( 'afk' === $operation ) {
				if ( ! isset( $input['note'] ) || ! is_string( $input['note'] ) || strlen( $input['note'] ) > 160 ) {
					return new WP_Error( 'invalid_note', __( 'Bitte verwende eine kurze Pausennotiz.', 'ps-pen-paper' ), array( 'status' => 400 ) );
				}
				if ( ! set_transient( $away_key, sanitize_text_field( $input['note'] ), DAY_IN_SECONDS ) ) {
					// Repeating an unchanged status need not change its stored value.
					if ( get_transient( $away_key ) !== sanitize_text_field( $input['note'] ) ) {
						return new WP_Error( 'save_failed', __( 'Der Pausenstatus konnte nicht gespeichert werden.', 'ps-pen-paper' ) );
					}
				}
			} elseif ( 'back' === $operation || 'leave' === $operation ) {
				delete_transient( $away_key );
				if ( false !== get_transient( $away_key ) ) {
					return new WP_Error( 'save_failed', __( 'Der Pausenstatus konnte nicht aufgehoben werden.', 'ps-pen-paper' ) );
				}
			}
			if ( 'leave' === $operation ) {
				delete_transient( $seen_key );
				if ( false !== get_transient( $seen_key ) ) {
					return new WP_Error( 'save_failed', __( 'Die Anwesenheitsanzeige konnte nicht beendet werden.', 'ps-pen-paper' ) );
				}
			} else {
				$seen_at = time();
				set_transient( $seen_key, $seen_at, DAY_IN_SECONDS );
				if ( (int) get_transient( $seen_key ) !== $seen_at ) {
					return new WP_Error( 'save_failed', __( 'Die Anwesenheit konnte nicht gespeichert werden.', 'ps-pen-paper' ) );
				}
			}
		} else {
			return new WP_Error( 'invalid_operation', __( 'Ungültige Spieltisch-Aktion.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
	}
	$player_view = '1' === $request->get_param( 'player_view' );
	$log = null;
	$state = ps_pen_paper_table_state( $campaign, $player_view, $log );
	if ( is_wp_error( $state ) ) { return $state; }
	if ( null !== $journal_head && (int) $journal_head !== $state['journal_head'] ) {
		$round = ps_pen_paper_play_round( (int) $campaign->ID );
		if ( is_wp_error( $round ) ) { return $round; }
		$page_id = (int) $journal_page_id;
		$base_url = $page_id ? ( $round ? ps_pen_paper_play_url( $page_id, $round['source_id'], 'choose', (int) $campaign->ID ) :
			ps_pen_paper_game_url( $page_id, (int) $campaign->ID ) ) : null;
		if ( $base_url && ! $player_view && ps_pen_paper_can_manage_campaign( $campaign ) ) { $base_url = add_query_arg( 'pspp_view', 'lead', $base_url ); }
		ob_start();
		ps_pen_paper_render_journal( $campaign, $page_id, $base_url, $player_view, $log, 1 );
		$state['journal_html'] = ob_get_clean();
	}
	$response = rest_ensure_response( $state );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function ps_pen_paper_register_table_routes() {
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/rolls', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_table_roll_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/character-save', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_table_character_save_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/character-context', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_table_character_context_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/character-review', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_table_character_review_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/inventory', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_table_inventory_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/participants/(?P<user>[1-9]\d*)/portrait', array(
		'methods' => 'GET', 'callback' => 'ps_pen_paper_table_portrait_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/table', array(
		'methods' => array( 'GET', 'POST' ),
		'callback' => 'ps_pen_paper_table_request',
		'permission_callback' => 'ps_pen_paper_table_permission',
	) );
}

function ps_pen_paper_table_map_request( $request ) {
	$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
	if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$characters = get_posts( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'post_parent' => $campaign->ID,
		'author' => get_current_user_id(), 'posts_per_page' => -1 ) );
	return ps_pen_paper_with_item_character_locks( $campaign, $characters, function () use ( $request, $campaign, $characters ) {
		if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
		// Native markers belong to users, not characters: suspend that user's movement.
		foreach ( $characters as $character ) {
			$allowed = ps_pen_paper_require_character_game_action( $campaign, (int) $character->ID );
			if ( is_wp_error( $allowed ) ) { return $allowed; }
		}
		return ps_pen_paper_map_request( $request );
	} );
}

function ps_pen_paper_table_guard_map_callback( $response, $request, $route, $handler ) {
	if ( null !== $response || 'ps_pen_paper_map_request' !== ( $handler['callback'] ?? null ) || 'POST' !== $request->get_method() ) { return $response; }
	$input = $request->get_json_params();
	return is_array( $input ) && 'move' === ( $input['operation'] ?? null ) ? ps_pen_paper_table_map_request( $request ) : $response;
}

add_filter( 'rest_dispatch_request', 'ps_pen_paper_table_guard_map_callback', 10, 4 );

function ps_pen_paper_validate_game_round( $value ) {
	return is_array( $value ) && array_keys( $value ) === array( 'revision', 'round', 'active' ) &&
		is_int( $value['revision'] ) && $value['revision'] >= 0 &&
		is_int( $value['round'] ) && $value['round'] >= 0 && $value['round'] <= 1000000000 && is_bool( $value['active'] );
}

function ps_pen_paper_game_round( $campaign_id ) {
	$value = get_post_meta( $campaign_id, '_pspp_game_round', true );
	if ( '' === $value ) { return array( 'revision' => 0, 'round' => 0, 'active' => false ); }
	return ps_pen_paper_validate_game_round( $value ) ? $value : ps_pen_paper_equipment_error( 'invalid_game_round' );
}

function ps_pen_paper_control_game_round( $campaign, $operation, $revision ) {
	if ( 'start_game_session' === $operation ) {
		return ps_pen_paper_with_inheritance_lock( (int) $campaign->ID, function () use ( $campaign, $operation, $revision ) {
			return ps_pen_paper_control_game_round_locked( $campaign, $operation, $revision );
		} );
	}
	return ps_pen_paper_control_game_round_locked( $campaign, $operation, $revision );
}

function ps_pen_paper_control_game_round_locked( $campaign, $operation, $revision ) {
	if ( 'pspp_campaign' !== $campaign->post_type || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$play = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $play ) ) { return $play; }
	if ( $play && ( 'guided' !== $play['mode'] || 'active' !== $play['status'] || 'advance_game_round' !== $operation ) ) {
		return ps_pen_paper_play_error( __( 'Nutze den Start, die Pause oder den Abschluss dieser Runde. Automatische Abenteuer zählen ihre Spielzüge selbst.', 'ps-pen-paper' ) );
	}
	$characters = ps_pen_paper_get_characters( $campaign );
	if ( $play ) {
		$ids = array_column( array_filter( $play['participants'], static function ( $participant ) { return $participant['active']; } ), 'character_id' );
		$characters = array_filter( $characters, static function ( $character ) use ( $ids ) { return in_array( (int) $character->ID, $ids, true ); } );
	}
	return ps_pen_paper_with_item_character_locks( $campaign, $characters, function () use ( $campaign, $operation, $revision, $characters ) {
		try {
			return ps_pen_paper_atomic_event( $campaign->ID, function () use ( $campaign, $operation, $revision, $characters ) {
			if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
			$play = ps_pen_paper_play_round( $campaign->ID );
			if ( is_wp_error( $play ) ) { return $play; }
			if ( $play && ( 'guided' !== $play['mode'] || 'active' !== $play['status'] || 'advance_game_round' !== $operation ) ) { return ps_pen_paper_play_error(); }
			$before = ps_pen_paper_game_round( $campaign->ID );
			if ( is_wp_error( $before ) ) { return $before; }
			if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision ) { return ps_pen_paper_equipment_error( 'conflict' ); }
			$after = $before;
			if ( 'advance_game_round' === $operation ) {
				if ( ! $before['active'] || $before['round'] >= 1000000000 ) { return ps_pen_paper_equipment_error( 'game_session_inactive' ); }
				$after['round']++;
			} elseif ( 'start_game_session' === $operation ) {
				if ( $before['active'] ) { return 0; }
				$inherited = ps_pen_paper_require_inherited_rules( $campaign->ID );
				if ( is_wp_error( $inherited ) ) { return $inherited; }
				$after['active'] = true;
			} elseif ( 'end_game_session' === $operation ) {
				if ( ! $before['active'] ) { return 0; }
				$after['active'] = false;
			} else { return ps_pen_paper_equipment_error(); }
			$after['revision']++;
			$expired = ps_pen_paper_write_expired_item_effects( $campaign, $characters, $after['round'] );
			if ( is_wp_error( $expired ) ) { return $expired; }
			return ps_pen_paper_write_document_event( $campaign->ID, $campaign->ID, '_pspp_game_round', $before, $after,
				array( 'kind' => 'game_round', 'visibility' => 'group', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'] ), false );
			} );
		} finally {
			foreach ( $characters as $character ) {
				$raw = ps_pen_paper_raw_character_state( $character->ID );
				clean_post_cache( $character->ID );
				if ( ! is_wp_error( $raw ) && isset( $raw['context']['source_id'] ) ) { clean_post_cache( $raw['context']['source_id'] ); }
			}
		}
	} );
}

// Internal writer; callers hold all affected character/context locks and the event transaction.
function ps_pen_paper_write_expired_item_effects( $campaign, $characters, $round, $all = false ) {
	foreach ( $characters as $character ) {
		$gear = ps_pen_paper_gear_state( $character->ID );
		if ( is_wp_error( $gear ) ) { return $gear; }
		$canonical = ps_pen_paper_shared_gear_target( $character->ID );
		if ( is_wp_error( $canonical ) ) { return $canonical; }
		if ( $all && $canonical ) {
			$closed = ps_pen_paper_write_play_trade_closures( $campaign, (int) $character->ID );
			if ( is_wp_error( $closed ) ) { return $closed; }
		}
		if ( ! isset( $gear['uses'] ) ) { continue; }
		$next = $gear;
		if ( $all && $canonical ) {
			foreach ( $next['uses']['pending'] ?? array() as $uuid => $request ) {
				if ( 'game' === $request['context'] ) { unset( $next['uses']['pending'][ $uuid ] ); }
			}
			if ( 'game' === ( $next['pending_context'] ?? '' ) ) { $next['pending'] = null; unset( $next['pending_context'] ); }
		}
		foreach ( $next['uses']['effects'] as $uuid => &$effect ) {
			if ( $canonical && 'profile' === $next['uses']['receipts'][ $uuid ]['context'] ) { continue; }
			if ( $effect['temporary'] && ! $effect['ended'] && ( $all || ( $effect['expires'] && $effect['expires'] <= $round ) ) ) {
				$ended = ps_pen_paper_write_item_effect_ending( $campaign, $character, $effect );
				if ( is_wp_error( $ended ) ) { return $ended; }
				$effect['ended'] = true;
			}
		}
		unset( $effect );
		if ( $next === $gear ) { continue; }
		$next['revision']++;
		$state = ps_pen_paper_resolve_character_state( $campaign, $character, false );
		if ( is_wp_error( $state ) ) { return $state; }
		$bonus = ps_pen_paper_gear_bonus( $campaign, $next['active'], $state['active'] );
		if ( is_wp_error( $bonus ) ) { return $bonus; }
		foreach ( $bonus as $id => $delta ) { $state['active']['values'][ $id ] += $delta; }
		$valid = ps_pen_paper_apply_item_effects( $campaign, $character, $state, $next );
		if ( is_wp_error( $valid ) ) { return $valid; }
		$result = ps_pen_paper_write_item_use_event( $campaign, $character, $gear, $next );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	return 0;
}
