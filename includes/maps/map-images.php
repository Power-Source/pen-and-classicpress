<?php
/**
 * Serves authorized scene, map-token and adventure images.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_map_image_request( $request ) {
	$player_view = ps_pen_paper_request_player_view( $request );
	if ( is_wp_error( $player_view ) ) { return $player_view; }
	$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
	$asset_id = (int) $request['asset'];
	$public = ps_pen_paper_map_state( $campaign, $player_view, '' );
	if ( is_wp_error( $public ) ) { return $public; }
	if ( ! $player_view && ps_pen_paper_can_manage_campaign( $campaign ) ) {
		$scene = ps_pen_paper_get_scene( $campaign, (int) $request['scene'] );
		if ( is_wp_error( $scene ) ) { return $scene; }
		$allowed = $asset_id === $scene['draft']['asset_id'] || ( $scene['published'] && $asset_id === $scene['published']['asset_id'] );
	} else {
		$allowed = $public['scene'] && $public['scene']['id'] === (int) $request['scene'] && $public['scene']['asset_id'] === $asset_id;
	}
	if ( ! $allowed ) { return new WP_Error( 'image_not_released', __( 'Dieses Kartenbild ist nicht freigegeben.', 'ps-pen-paper' ), array( 'status' => 403 ) ); }
	$image = ps_pen_paper_private_image( $campaign, $asset_id );
	if ( is_wp_error( $image ) ) { return $image; }
	$response = rest_ensure_response( array( 'image' => $image ) );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function ps_pen_paper_map_token_image_request( $request ) {
	return ps_pen_paper_scope_write( (int) $request['id'], function () use ( $request ) {
		return ps_pen_paper_map_token_image_request_locked( $request );
	}, 1 );
}

function ps_pen_paper_map_token_image_request_locked( $request ) {
	$player_view = ps_pen_paper_request_player_view( $request );
	if ( is_wp_error( $player_view ) ) { return $player_view; }
	$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
	$token_id = $request['token'];
	$visible = ps_pen_paper_map_state( $campaign, $player_view, $token_id );
	if ( is_wp_error( $visible ) ) { return $visible; }
	$scene = $visible['scene'];
	$key = $request->get_param( 'key' );
	$allowed = false;
	foreach ( $scene['tokens'] ?? array() as $token ) {
		if ( $token['id'] === $token_id && isset( $token['image_key'] ) && $token['image_key'] === $key ) { $allowed = true; break; }
	}
	if ( ! $allowed ) { return new WP_Error( 'image_not_released', __( 'Dieses Figurenbild ist nicht mehr freigegeben.', 'ps-pen-paper' ), array( 'status' => 403 ) ); }
	$record = ps_pen_paper_get_scene( $campaign, $scene['id'] );
	if ( is_wp_error( $record ) ) { return $record; }
	foreach ( $record['published']['tokens'] as $token ) {
		if ( $token['id'] !== $token_id ) { continue; }
		$graphic = ps_pen_paper_map_token_image( $campaign, $token, true );
		if ( is_wp_error( $graphic ) ) { return $graphic; }
		if ( empty( $graphic['image'] ) || $graphic['key'] !== $key ) { break; }
		$response = rest_ensure_response( array( 'image' => $graphic['image'] ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
	return new WP_Error( 'image_not_released', __( 'Dieses Figurenbild ist nicht mehr freigegeben.', 'ps-pen-paper' ), array( 'status' => 403 ) );
}

function ps_pen_paper_adventure_object_image_request( $request ) {
	return ps_pen_paper_adventure_image_request( $request, true );
}

function ps_pen_paper_adventure_token_image_request( $request ) {
	return ps_pen_paper_adventure_image_request( $request, false );
}

function ps_pen_paper_adventure_player_token_matches( $token, $state, $group ) {
	if ( 'player' !== ( $token['type'] ?? null ) || empty( $token['entity_id'] ) || empty( $token['owner_id'] ) ) { return false; }
	if ( ! $group ) {
		return $token['entity_id'] === $state['character_id'] && $token['owner_id'] === $state['owner_id'];
	}
	foreach ( $state['participants'] as $participant ) {
		if ( $participant['active'] && $participant['character_id'] === $token['entity_id'] &&
			$participant['owner_id'] === $token['owner_id'] ) { return true; }
	}
	return false;
}

function ps_pen_paper_adventure_player_token_identity( $token, $scene, $state, $group ) {
	if ( 'player' !== ( $token['type'] ?? null ) || isset( $token['entity_id'] ) || empty( $token['owner_id'] ) ) { return $token; }
	$participants = $group ? $state['participants'] : array( array(
		'owner_id' => $state['owner_id'], 'character_id' => $state['character_id'], 'active' => true,
	) );
	$matches = array_values( array_filter( $participants, static function ( $participant ) use ( $token ) {
		return ! empty( $participant['active'] ) && $participant['owner_id'] === $token['owner_id'];
	} ) );
	if ( 1 !== count( $matches ) ) { return $token; }
	$character_id = $matches[0]['character_id'];
	$owned = 0;
	foreach ( $scene['tokens'] as $candidate ) {
		if ( 'player' !== $candidate['type'] ) { continue; }
		if ( $candidate['owner_id'] === $token['owner_id'] ) { $owned++; }
		if ( ( $candidate['entity_id'] ?? null ) === $character_id ) { return $token; }
	}
	if ( 1 === $owned ) { $token['entity_id'] = $character_id; }
	return $token;
}

function ps_pen_paper_adventure_image_request( $request, $object_only ) {
	$allowed = ps_pen_paper_table_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	return ps_pen_paper_scope_write( (int) $request['id'], function () use ( $request, $object_only ) {
		$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
		$player_view = ps_pen_paper_request_player_view( $request );
		if ( is_wp_error( $player_view ) ) { return $player_view; }
		$is_group = 'group' === $request['kind'];
		$post = ps_pen_paper_record_post( (int) $request['record'] );
		$type = $is_group ? 'pspp_adventure_group' : 'pspp_adventure_run';
		$error = new WP_Error( 'image_not_released', __( 'Dieses Kartenbild ist nicht mehr freigegeben.', 'ps-pen-paper' ), array( 'status' => 403 ) );
		if ( ! $post || $post->post_type !== $type || 'private' !== $post->post_status ||
			(int) $post->post_parent !== (int) $campaign->ID ) { return $error; }
		$state = get_post_meta( $post->ID, $is_group ? '_pspp_adventure_group' : '_pspp_adventure_run', true );
		if ( $is_group ) {
			if ( ! ps_pen_paper_valid_adventure_group( $state ) || ! $state['revision'] ) { return ps_pen_paper_adventure_group_error(); }
			$joined = in_array( get_current_user_id(), array_column( $state['participants'], 'owner_id' ), true );
			if ( ! $joined && ( $player_view || ! ps_pen_paper_can_manage_campaign( $campaign ) ) ) { return $error; }
		} else {
			if ( ! ps_pen_paper_valid_adventure_run( $state ) || ! $state['revision'] ) { return ps_pen_paper_adventure_error(); }
			if ( $state['owner_id'] !== get_current_user_id() && ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return $error; }
		}
		if ( $state['scene_id'] !== (int) $request['scene'] ) { return $error; }
		$scene = $state['snapshot']['scenes'][ $state['scene_id'] ] ?? null;
		if ( ! $scene || 'interactive' !== ps_pen_paper_scene_mode( $scene ) ) { return $error; }
		foreach ( $scene['tokens'] as $token ) {
			if ( $token['id'] !== $request['token'] || ! ( $token['visible'] ?? true ) || ( $object_only && 'object' !== $token['type'] ) ) { continue; }
			$token = ps_pen_paper_adventure_player_token_identity( $token, $scene, $state, $is_group );
			if ( 'object' === $token['type'] ) {
				$graphic = ps_pen_paper_map_token_image( $campaign, $token, true );
				if ( is_wp_error( $graphic ) ) { return $graphic; }
				$image = $graphic['image'] ?? '';
			} elseif ( 'npc' === $token['type'] && ! empty( $token['adventure_image']['asset_id'] ) ) {
				$image = ps_pen_paper_private_image_data( $campaign, $token['adventure_image']['asset_id'] );
				if ( is_wp_error( $image ) ) { return $image; }
			} elseif ( ps_pen_paper_adventure_player_token_matches( $token, $state, $is_group ) ) {
				$graphic = ps_pen_paper_map_token_image( $campaign, $token, true );
				if ( is_wp_error( $graphic ) ) { return $graphic; }
				if ( empty( $graphic['key'] ) || ! is_string( $request->get_param( 'key' ) ) ||
					! hash_equals( $graphic['key'], $request->get_param( 'key' ) ) ) { return $error; }
				$image = $graphic['image'] ?? '';
			} else { break; }
			if ( ! $image ) { break; }
			$response = rest_ensure_response( array( 'image' => $image ) );
			$response->header( 'Cache-Control', 'no-store, private' );
			return $response;
		}
		return $error;
	}, 1 );
}

