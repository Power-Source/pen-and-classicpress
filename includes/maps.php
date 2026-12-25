<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_register_scene_type() {
	register_post_type( 'pspp_scene', array(
		'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
		'show_ui' => false, 'show_in_rest' => false, 'supports' => false,
		'capability_type' => array( 'pspp_scene', 'pspp_scenes' ), 'map_meta_cap' => true,
	) );
}

function ps_pen_paper_scene_default() {
	return array( 'revision' => 0, 'publication' => 0, 'draft' => array(
		'title' => '', 'text' => '', 'secret' => '', 'asset_id' => 0, 'width' => 1000, 'height' => 700, 'grid' => 50, 'tokens' => array(),
	), 'published' => null );
}

function ps_pen_paper_scene_error() {
	return new WP_Error( 'invalid_scene', __( 'Der Szenenstand ist unvollständig oder beschädigt. Bitte prüfe die Szene als Spielleitung.', 'ps-pen-paper' ), array( 'status' => 400 ) );
}

function ps_pen_paper_validate_scene_snapshot( $value, $draft = false ) {
	if ( ! is_array( $value ) || ! isset( $value['title'], $value['text'], $value['asset_id'], $value['width'], $value['height'], $value['grid'], $value['tokens'] ) ||
		! is_string( $value['title'] ) || '' === trim( $value['title'] ) || strlen( $value['title'] ) > 800 || ! is_string( $value['text'] ) || strlen( $value['text'] ) > 20000 ||
		! is_int( $value['asset_id'] ) || $value['asset_id'] < 0 || ! is_int( $value['width'] ) || ! is_int( $value['height'] ) ||
		$value['width'] < 1 || $value['height'] < 1 || $value['width'] > 3000 || $value['height'] > 3000 ||
		! is_int( $value['grid'] ) || ( 0 !== $value['grid'] && ( $value['grid'] < 10 || $value['grid'] > 500 ) ) ||
		! is_array( $value['tokens'] ) || count( $value['tokens'] ) > 30 ||
		( $draft && ( ! isset( $value['secret'] ) || ! is_string( $value['secret'] ) || strlen( $value['secret'] ) > 20000 ) ) ||
		( ! $draft && array_key_exists( 'secret', $value ) ) ) {
		return ps_pen_paper_scene_error();
	}
	if ( ( array_key_exists( 'mode', $value ) && ! in_array( $value['mode'], array( 'text', 'image', 'interactive' ), true ) ) ||
		( array_key_exists( 'grid_visible', $value ) && ! is_bool( $value['grid_visible'] ) ) ||
		( array_key_exists( 'snap', $value ) && ! is_bool( $value['snap'] ) ) ||
		( array_key_exists( 'ping', $value ) && ! in_array( $value['ping'], array( 'all', 'gm', 'off' ), true ) ) ||
		( array_key_exists( 'markers', $value ) && ! ps_pen_paper_valid_scene_markers( $value['markers'] ) ) ) {
		return ps_pen_paper_scene_error();
	}
	$ids = array(); $entities = array();
	foreach ( $value['tokens'] as $token ) {
		if ( ! is_array( $token ) || ! isset( $token['id'], $token['name'], $token['type'], $token['owner_id'], $token['x'], $token['y'], $token['color'] ) ||
			! is_string( $token['id'] ) || ! wp_is_uuid( $token['id'] ) || isset( $ids[ $token['id'] ] ) ||
			! is_string( $token['name'] ) || '' === trim( $token['name'] ) || strlen( $token['name'] ) > 320 ||
			! in_array( $token['type'], array( 'player', 'npc', 'object' ), true ) ||
			! is_int( $token['owner_id'] ) || $token['owner_id'] < 0 || ! is_int( $token['x'] ) || ! is_int( $token['y'] ) ||
			$token['x'] < 0 || $token['x'] > 10000 || $token['y'] < 0 || $token['y'] > 10000 ||
			( array_key_exists( 'entity_id', $token ) && ( ! is_int( $token['entity_id'] ) || $token['entity_id'] < 1 ||
				! in_array( $token['type'], array( 'player', 'npc' ), true ) || isset( $entities[ $token['entity_id'] ] ) ) ) ||
			( array_key_exists( 'object', $token ) && ( 'object' !== $token['type'] || 0 !== $token['owner_id'] ||
				! ps_pen_paper_valid_scene_object_inventory( $token['object'], $token['id'] ) ) ) ||
			( array_key_exists( 'adventure_image', $token ) && ( 'npc' !== $token['type'] || ! isset( $token['entity_id'] ) ||
				! is_array( $token['adventure_image'] ) || array( 'asset_id' ) !== array_keys( $token['adventure_image'] ) ||
				! is_int( $token['adventure_image']['asset_id'] ) || $token['adventure_image']['asset_id'] < 0 ) ) ||
			( array_key_exists( 'visible', $token ) && ! is_bool( $token['visible'] ) ) ||
			! is_string( $token['color'] ) || ! preg_match( '/^#[a-f0-9]{6}$/iD', $token['color'] ) ) {
			return ps_pen_paper_scene_error();
		}
		$ids[ $token['id'] ] = true;
		if ( isset( $token['entity_id'] ) ) { $entities[ $token['entity_id'] ] = true; }
	}
	return true;
}

function ps_pen_paper_valid_scene_markers( $markers ) {
	if ( ! is_array( $markers ) || count( $markers ) > 30 ) { return false; }
	$ids = array();
	foreach ( $markers as $marker ) {
		if ( ! is_array( $marker ) || array( 'id', 'label', 'color', 'x', 'y', 'size' ) !== array_keys( $marker ) ||
			! is_string( $marker['id'] ) || ! wp_is_uuid( $marker['id'] ) || isset( $ids[ $marker['id'] ] ) ||
			! is_string( $marker['label'] ) || '' === trim( $marker['label'] ) || strlen( $marker['label'] ) > 320 ||
			! is_string( $marker['color'] ) || ! preg_match( '/^#[a-f0-9]{6}$/iD', $marker['color'] ) ||
			! is_int( $marker['x'] ) || ! is_int( $marker['y'] ) || $marker['x'] < 0 || $marker['x'] > 10000 || $marker['y'] < 0 || $marker['y'] > 10000 ||
			! is_int( $marker['size'] ) || $marker['size'] < 1 || $marker['size'] > 50 ) { return false; }
		$ids[ $marker['id'] ] = true;
	}
	return true;
}

// Ohne gespeicherten Modus bleiben bestehende Szenen so, wie sie bisher angezeigt wurden.
function ps_pen_paper_scene_mode( $snapshot ) {
	if ( isset( $snapshot['mode'] ) ) { return $snapshot['mode']; }
	return $snapshot['asset_id'] || $snapshot['grid'] || $snapshot['tokens'] ? 'interactive' : 'text';
}

function ps_pen_paper_get_scene( $campaign, $id ) {
	$post = ps_pen_paper_record_post( $id );
	if ( ! $post || 'pspp_scene' !== $post->post_type || 'private' !== $post->post_status || (int) $post->post_parent !== (int) $campaign->ID ) {
		return ps_pen_paper_scene_error();
	}
	$state = get_post_meta( $id, '_pspp_scene', true );
	return ps_pen_paper_validate_scene_state( $state );
}

function ps_pen_paper_validate_scene_state( $state ) {
	if ( ! is_array( $state ) || ! isset( $state['revision'], $state['publication'], $state['draft'] ) || ! array_key_exists( 'published', $state ) ||
		! is_int( $state['revision'] ) || $state['revision'] < 1 || ! is_int( $state['publication'] ) || $state['publication'] < 0 ||
		is_wp_error( ps_pen_paper_validate_scene_snapshot( $state['draft'], true ) ) ||
		( null !== $state['published'] && ( $state['publication'] < 1 || is_wp_error( ps_pen_paper_validate_scene_snapshot( $state['published'] ) ) ) ) ) {
		return ps_pen_paper_scene_error();
	}
	return $state;
}

function ps_pen_paper_map_selection( $campaign ) {
	$value = get_post_meta( $campaign->ID, '_pspp_scene_selection', true );
	if ( '' === $value ) { return array( 'revision' => 0, 'scene_id' => 0, 'name' => '' ); }
	if ( ! is_array( $value ) || ! isset( $value['revision'], $value['scene_id'], $value['name'] ) ||
		! is_int( $value['revision'] ) || $value['revision'] < 1 || ! is_int( $value['scene_id'] ) || $value['scene_id'] < 0 || ! is_string( $value['name'] ) ) {
		return ps_pen_paper_scene_error();
	}
	return $value;
}

function ps_pen_paper_scene_event( $campaign, $id, $before, $after, $kind, $new = false ) {
	return ps_pen_paper_save_document_event( $campaign->ID, $id, '_pspp_scene', $before, $after, array(
		'kind' => $kind, 'visibility' => 'gm', 'recipient_id' => 0,
		'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'],
	), $new );
}

function ps_pen_paper_scene_event_locked( $campaign, $id, $before, $after, $kind ) {
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	if ( is_wp_error( $rules ) || ! isset( $rules['revision'] ) ) { return is_wp_error( $rules ) ? $rules : ps_pen_paper_scene_error(); }
	return ps_pen_paper_write_document_event( (int) $campaign->ID, $id, '_pspp_scene', $before, $after, array(
		'kind' => $kind, 'visibility' => 'gm', 'recipient_id' => 0,
		'fields' => array(), 'rules_revision' => $rules['revision'],
	), false );
}

function ps_pen_paper_save_scene( $campaign, $id, $input, $revision, $image_path = null ) {
	return ps_pen_paper_scope_write( $campaign, function () use ( $campaign, $id, $input, $revision, $image_path ) {
		return ps_pen_paper_save_scene_locked( $campaign, $id, $input, $revision, $image_path );
	} );
}

function ps_pen_paper_save_scene_locked( $campaign, $id, $input, $revision, $image_path = null ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Szenen vorbereiten.', 'ps-pen-paper' ) );
	}
	$before = $id ? ps_pen_paper_get_scene( $campaign, $id ) : ps_pen_paper_scene_default();
	if ( is_wp_error( $before ) ) { return $before; }
	if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision ) {
		return new WP_Error( 'conflict', __( 'Szene oder Figurenpositionen wurden geändert. Bitte lade die Szene neu; nichts wurde überschrieben.', 'ps-pen-paper' ) );
	}
	if ( ! is_array( $input ) || ! isset( $input['title'], $input['text'], $input['secret'], $input['grid'] ) ||
		! is_string( $input['title'] ) || ! is_string( $input['text'] ) || ! is_string( $input['secret'] ) || ! is_string( $input['grid'] ) || ! preg_match( '/^\d{1,3}$/D', $input['grid'] ) ||
		( isset( $input['tokens'] ) && ( ! is_array( $input['tokens'] ) || count( $input['tokens'] ) > 30 ) ) ) { return ps_pen_paper_scene_error(); }
	$draft = $before['draft'];
	$draft['title'] = sanitize_text_field( $input['title'] );
	$draft['text'] = sanitize_textarea_field( $input['text'] );
	$draft['secret'] = sanitize_textarea_field( $input['secret'] );
	$draft['grid'] = (int) $input['grid'];
	foreach ( array( 'mode' => 'text|image|interactive', 'ping' => 'all|gm|off' ) as $key => $allowed ) {
		if ( isset( $input[ $key ] ) ) {
			if ( ! is_string( $input[ $key ] ) || ! in_array( $input[ $key ], explode( '|', $allowed ), true ) ) { return ps_pen_paper_scene_error(); }
			$draft[ $key ] = $input[ $key ];
		}
	}
	if ( isset( $input['mode'] ) ) {
		$draft['grid_visible'] = '1' === ( $input['grid_visible'] ?? '0' );
		$draft['snap'] = '1' === ( $input['snap'] ?? '0' );
		$draft['markers'] = $before['draft']['markers'] ?? array();
		if ( isset( $input['markers'] ) ) {
			if ( ! is_string( $input['markers'] ) ) { return ps_pen_paper_scene_error(); }
			$known = array();
			foreach ( $draft['markers'] as $marker ) { $known[ $marker['label'] ] = $marker; }
			$draft['markers'] = array();
			foreach ( preg_split( '/\R/u', $input['markers'] ) as $line ) {
				if ( '' === trim( $line ) ) { continue; }
				$parts = array_map( 'trim', explode( '|', $line ) );
				if ( count( $parts ) < 3 || count( $parts ) > 4 || '' === sanitize_text_field( $parts[0] ) ||
					! preg_match( '/^(?:\d{1,2}(?:[.,]\d{1,2})?|100)$/D', $parts[1] ) || ! preg_match( '/^(?:\d{1,2}(?:[.,]\d{1,2})?|100)$/D', $parts[2] ) ||
					( isset( $parts[3] ) && ! preg_match( '/^\d{1,2}$/D', $parts[3] ) ) ) {
					return new WP_Error( 'invalid_scene', __( 'Markierungen bitte als „Name | X | Y“ oder „Name | X | Y | Größe“ eintragen (Prozent von 0 bis 100).', 'ps-pen-paper' ) );
				}
				$label = sanitize_text_field( $parts[0] );
				$draft['markers'][] = array( 'id' => $known[ $label ]['id'] ?? wp_generate_uuid4(), 'label' => $label, 'color' => $known[ $label ]['color'] ?? '#5aa9e6',
					'x' => (int) round( (float) str_replace( ',', '.', $parts[1] ) * 100 ), 'y' => (int) round( (float) str_replace( ',', '.', $parts[2] ) * 100 ),
					'size' => isset( $parts[3] ) ? (int) $parts[3] : ( $known[ $label ]['size'] ?? 8 ) );
			}
		}
	}
	$known_tokens = array_column( $draft['tokens'], null, 'id' );
	$draft['tokens'] = array();
	$members = ps_pen_paper_table_members( $campaign );
	foreach ( isset( $input['tokens'] ) ? $input['tokens'] : array() as $token ) {
		if ( ! is_array( $token ) || ! isset( $token['id'], $token['name'], $token['type'], $token['color'], $token['owner_id'], $token['x'], $token['y'] ) ) { return ps_pen_paper_scene_error(); }
		foreach ( $token as $value ) { if ( ! is_string( $value ) ) { return ps_pen_paper_scene_error(); } }
		if ( ! preg_match( '/^\d{1,10}$/D', $token['owner_id'] ) ) { return ps_pen_paper_scene_error(); }
		$token['owner_id'] = (int) $token['owner_id'];
		foreach ( array( 'x', 'y' ) as $key ) {
			if ( ! preg_match( '/^(?:\d{1,2}(?:\.\d{1,2})?|100(?:\.0{1,2})?)$/D', $token[ $key ] ) ) { return ps_pen_paper_scene_error(); }
			$token[ $key ] = (int) round( (float) $token[ $key ] * 100 );
		}
		if ( $token['owner_id'] && ! isset( $members[ $token['owner_id'] ] ) ) {
			return new WP_Error( 'invalid_member', __( 'Marker dürfen nur aktuellen Rundenteilnehmern zugewiesen werden.', 'ps-pen-paper' ) );
		}
		$saved_token = array(
			'id' => '' === $token['id'] ? wp_generate_uuid4() : $token['id'], 'name' => sanitize_text_field( $token['name'] ),
			'type' => $token['type'], 'color' => $token['color'], 'owner_id' => $token['owner_id'], 'x' => $token['x'], 'y' => $token['y'],
		);
		$known = $known_tokens[ $saved_token['id'] ] ?? null;
		if ( $known && isset( $known['entity_id'] ) ) {
			if ( $known['type'] !== $saved_token['type'] || $known['owner_id'] !== $saved_token['owner_id'] ) {
				return new WP_Error( 'invalid_scene', __( 'Eine verknüpfte Figur behält ihren Typ und ihre zugewiesene Person. Entferne sie von der Karte und füge sie bei Bedarf erneut hinzu.', 'ps-pen-paper' ) );
			}
			$saved_token['entity_id'] = $known['entity_id'];
			$saved_token['visible'] = $known['visible'] ?? true;
		}
		if ( $known && isset( $known['object'] ) ) {
			if ( 'object' !== $saved_token['type'] || 0 !== $saved_token['owner_id'] ) { return ps_pen_paper_scene_error(); }
			$saved_token['object'] = $known['object'];
			$saved_token['visible'] = $known['visible'] ?? true;
		}
		$draft['tokens'][] = $saved_token;
	}
	$remaining = array_column( $draft['tokens'], null, 'id' );
	foreach ( $known_tokens as $token_id => $token ) {
		if ( isset( $token['object'] ) && ! isset( $remaining[ $token_id ] ) ) {
			return new WP_Error( 'object_not_removable', __( 'Ein Gegenstandsexemplar lässt sich nur am Tisch nach ausdrücklicher Bestätigung zusammen mit seinem Inhalt löschen.', 'ps-pen-paper' ) );
		}
	}
	$valid = ps_pen_paper_validate_scene_snapshot( $draft, true );
	if ( is_wp_error( $valid ) ) { return $valid; }
	$asset_id = 0;
	if ( null !== $image_path ) {
		$asset_id = ps_pen_paper_store_private_image( $campaign->ID, $image_path );
		if ( is_wp_error( $asset_id ) ) { return $asset_id; }
		$size = wp_getimagesize( $image_path );
		$draft['asset_id'] = $asset_id;
		$draft['width'] = $size[0];
		$draft['height'] = $size[1];
	}
	$after = $before;
	$after['revision']++;
	$after['draft'] = $draft;
	$new = ! $id;
	if ( $new ) {
		$id = wp_insert_post( array( 'post_type' => 'pspp_scene', 'post_status' => 'draft', 'post_parent' => $campaign->ID, 'post_title' => 'PS Pen & Paper Scene' ), true );
	}
	$result = is_wp_error( $id ) || ! $id ? new WP_Error( 'save_failed', __( 'Die Szene konnte nicht angelegt werden.', 'ps-pen-paper' ) )
		: ps_pen_paper_scene_event( $campaign, $id, $before, $after, 'scene_saved', $new );
	if ( is_wp_error( $result ) ) {
		if ( 'event_recovery_required' === $result->get_error_code() ) { return $result; }
		if ( $asset_id && ! wp_delete_post( $asset_id, true ) ) { return new WP_Error( 'cleanup_failed', __( 'Ein nicht zugeordnetes Kartenbild konnte nicht entfernt werden.', 'ps-pen-paper' ) ); }
		return $new && is_int( $id ) && $id ? ps_pen_paper_discard_record( $id, $result ) : $result;
	}
	return $id;
}

function ps_pen_paper_publish_scene( $campaign, $id, $revision, $confirmed, $withdraw = false ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Szenen freigeben.', 'ps-pen-paper' ) ); }
	$before = ps_pen_paper_get_scene( $campaign, $id );
	if ( is_wp_error( $before ) ) { return $before; }
	if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision || 'confirmed' !== $confirmed ) {
		return new WP_Error( 'conflict', __( 'Bitte lade den aktuellen Stand und bestätige die Szenenfreigabe beziehungsweise Rücknahme.', 'ps-pen-paper' ) );
	}
	$after = $before;
	$after['revision']++;
	$after['publication']++;
	$after['published'] = $withdraw ? null : $before['draft'];
	if ( ! $withdraw ) { unset( $after['published']['secret'] ); }
	return ps_pen_paper_scene_event( $campaign, $id, $before, $after, $withdraw ? 'scene_withdrawn' : 'scene_published' );
}

function ps_pen_paper_select_scene( $campaign, $id, $revision ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf die aktive Szene wechseln.', 'ps-pen-paper' ) ); }
	$before = ps_pen_paper_map_selection( $campaign );
	$scene = $id ? ps_pen_paper_get_scene( $campaign, $id ) : null;
	if ( is_wp_error( $before ) || is_wp_error( $scene ) ) { return is_wp_error( $before ) ? $before : $scene; }
	if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision || ( $id && ! $scene['published'] ) ) {
		return new WP_Error( 'conflict', __( 'Die Szenenauswahl wurde geändert oder die Szene ist nicht freigegeben.', 'ps-pen-paper' ) );
	}
	$after = array( 'revision' => $before['revision'] + 1, 'scene_id' => $id, 'name' => $id ? $scene['published']['title'] : __( 'Rundeneinleitung', 'ps-pen-paper' ) );
	return ps_pen_paper_save_document_event( $campaign->ID, $campaign->ID, '_pspp_scene_selection', $before, $after, array(
		'kind' => 'scene_selected', 'visibility' => 'group', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'],
	) );
}

function ps_pen_paper_map_placement_options( $campaign ) {
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	$active = null;
	if ( $round ) {
		$active = array();
		foreach ( $round['participants'] as $participant ) {
			if ( $participant['active'] ) { $active[ $participant['character_id'] ] = true; }
		}
	}
	$members = ps_pen_paper_table_members( $campaign );
	$options = array();
	foreach ( ps_pen_paper_get_characters( $campaign ) as $character ) {
		if ( null !== $active && ! isset( $active[ $character->ID ] ) ) { continue; }
		$state = ps_pen_paper_raw_character_state( (int) $character->ID );
		if ( is_wp_error( $state ) ) { return $state; }
		if ( ! $state['active'] || null !== $state['pending'] ) { continue; }
		$owner = (int) $character->post_author;
		$options[ $character->ID ] = array( 'id' => (int) $character->ID, 'name' => $state['active']['name'],
			'type' => 'player', 'owner_id' => isset( $members[ $owner ] ) ? $owner : 0 );
	}
	$npcs = ps_pen_paper_npc_records( $campaign );
	if ( is_wp_error( $npcs ) ) { return $npcs; }
	foreach ( $npcs as $id => $state ) {
		$options[ $id ] = array( 'id' => (int) $id, 'name' => $state['npc']['name'], 'type' => 'npc', 'owner_id' => 0 );
	}
	if ( ps_pen_paper_community_available() ) {
		$items = ps_pen_paper_item_catalogue( $campaign );
		if ( is_wp_error( $items ) ) { return $items; }
		foreach ( $items as $id => $item ) {
			$options[ $id ] = array( 'id' => (int) $id, 'name' => $item['item']['name'], 'type' => 'object', 'owner_id' => 0,
				'kind' => $item['item']['kind'],
				'instance' => array( 'source_id' => (int) $id, 'scope_id' => $item['scope_id'], 'revision' => $item['revision'], 'item' => $item['item'] ) );
		}
	}
	return $options;
}

function ps_pen_paper_map_token_image( $campaign, $token, $with_image = false ) {
	if ( 'player' === $token['type'] && ! empty( $token['entity_id'] ) && ! empty( $token['owner_id'] ) ) {
		$character = ps_pen_paper_record_post( $token['entity_id'] );
		if ( ! $character || 'pspp_character' !== $character->post_type || 'private' !== $character->post_status ||
			(int) $character->post_parent !== (int) $campaign->ID || (int) $character->post_author !== $token['owner_id'] ) { return array(); }
		$round = ps_pen_paper_play_round( $campaign->ID );
		if ( is_wp_error( $round ) ) { return $round; }
		$participant = $round ? ps_pen_paper_play_participant( $round, $token['owner_id'] ) : null;
		if ( $round && ( ! $participant || $participant['character_id'] !== $token['entity_id'] ) ) { return array(); }
		$identity = ps_pen_paper_table_identity( $campaign, $token['owner_id'], $with_image );
		if ( is_wp_error( $identity ) ) { return $identity; }
		if ( empty( $identity['portrait_key'] ) ) { return array(); }
		return array( 'key' => $identity['portrait_key'], 'image' => $identity['image'] ?? '' );
	}
	$scope = null;
	$asset_id = 0;
	if ( 'npc' === $token['type'] && ! empty( $token['entity_id'] ) ) {
		$post = ps_pen_paper_record_post( $token['entity_id'] );
		if ( ! $post || 'pspp_npc' !== $post->post_type || 'private' !== $post->post_status ||
			(int) $post->post_parent !== (int) $campaign->ID ) { return array(); }
		$npc = get_post_meta( $post->ID, '_pspp_npc', true );
		if ( ! ps_pen_paper_valid_npc_state( $npc ) || 'figure' !== $npc['status'] ) { return ps_pen_paper_npc_error(); }
		$scope = $campaign;
		$asset_id = $npc['npc']['asset_id'];
	} elseif ( 'object' === $token['type'] && isset( $token['object']['items'][ $token['id'] ] ) ) {
		$instance = $token['object']['items'][ $token['id'] ];
		$scope = ps_pen_paper_get_character_scope( $instance['scope_id'] );
		if ( ! $scope ) { return ps_pen_paper_equipment_error(); }
		$asset_id = $instance['item']['asset_id'];
	}
	if ( ! $scope || ! $asset_id ) { return array(); }
	$key = hash( 'sha256', wp_json_encode( array( $token['id'], $scope->ID, $asset_id ) ) );
	$image = $with_image ? ps_pen_paper_private_image_data( $scope, $asset_id ) : '';
	if ( is_wp_error( $image ) ) { return $image; }
	return array( 'key' => $key, 'image' => $image );
}

function ps_pen_paper_map_ping_error() {
	return new WP_Error( 'map_ping_storage_failed', __( 'Der Kartenhinweis konnte nicht sicher gelesen oder gespeichert werden. Bitte informiere die Administration.', 'ps-pen-paper' ) );
}

function ps_pen_paper_get_map_ping( $campaign_id ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT meta_id, meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s",
		$campaign_id, '_pspp_map_ping'
	) );
	if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) > 1 ) { return ps_pen_paper_map_ping_error(); }
	if ( ! $rows ) { return null; }
	$ping = maybe_unserialize( $rows[0]->meta_value );
	if ( ! is_array( $ping ) || ! isset( $ping['id'], $ping['scene_id'], $ping['publication'], $ping['x'], $ping['y'], $ping['name'], $ping['created'] ) ||
		! is_string( $ping['id'] ) || ! wp_is_uuid( $ping['id'] ) || ! is_int( $ping['scene_id'] ) ||
		! is_int( $ping['publication'] ) || ! is_int( $ping['x'] ) || ! is_int( $ping['y'] ) ||
		! is_string( $ping['name'] ) || ! is_int( $ping['created'] ) ) { return ps_pen_paper_map_ping_error(); }
	if ( $ping['created'] + 15 <= time() ) {
		$deleted = $wpdb->query( $wpdb->prepare(
			"DELETE FROM $wpdb->postmeta WHERE meta_id=%d AND BINARY meta_value=BINARY %s",
			$rows[0]->meta_id, $rows[0]->meta_value
		) );
		if ( false === $deleted ) { return ps_pen_paper_map_ping_error(); }
		if ( $deleted ) { wp_cache_delete( $campaign_id, 'post_meta' ); }
		return null;
	}
	return $ping;
}

function ps_pen_paper_write_map_ping_locked( $campaign_id, $ping ) {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT meta_id FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s",
		$campaign_id, '_pspp_map_ping'
	) );
	if ( $wpdb->last_error || ! is_array( $ids ) || count( $ids ) > 1 ) { return ps_pen_paper_map_ping_error(); }
	$value = maybe_serialize( $ping );
	$saved = $ids ? $wpdb->update( $wpdb->postmeta, array( 'meta_value' => $value ), array( 'meta_id' => (int) $ids[0] ) ) :
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $campaign_id, 'meta_key' => '_pspp_map_ping', 'meta_value' => $value ) );
	wp_cache_delete( $campaign_id, 'post_meta' );
	return 1 === $saved ? 0 : ps_pen_paper_map_ping_error();
}

function ps_pen_paper_map_state( $campaign, $player_view = false, $image_token_id = null ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) { return new WP_Error( 'forbidden', __( 'Diese Karte ist für dich nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) ); }
	$selection = ps_pen_paper_map_selection( $campaign );
	if ( is_wp_error( $selection ) ) { return $selection; }
	$ping = ps_pen_paper_get_map_ping( (int) $campaign->ID );
	if ( is_wp_error( $ping ) ) { return $ping; }
	if ( ! $selection['scene_id'] ) { return array( 'scene' => null, 'ping' => null ); }
	$state = ps_pen_paper_get_scene( $campaign, $selection['scene_id'] );
	if ( is_wp_error( $state ) ) { return $state; }
	if ( ! $state['published'] ) { return array( 'scene' => null, 'ping' => null ); }
	$scene = array_intersect_key( $state['published'], array_flip( array( 'title', 'text', 'asset_id', 'width', 'height', 'grid', 'tokens' ) ) );
	$scene['mode'] = ps_pen_paper_scene_mode( $state['published'] );
	$scene['grid_visible'] = $state['published']['grid_visible'] ?? true;
	$scene['snap'] = $state['published']['snap'] ?? true;
	$scene['ping_rights'] = $state['published']['ping'] ?? 'all';
	$scene['markers'] = $state['published']['markers'] ?? array();
	$scene['can_ping'] = 'interactive' === $scene['mode'] && ( 'all' === $scene['ping_rights'] || ( 'gm' === $scene['ping_rights'] && ! $player_view && ps_pen_paper_can_manage_campaign( $campaign ) ) );
	$scene['can_mark'] = 'interactive' === $scene['mode'] && ! $player_view && ps_pen_paper_can_manage_campaign( $campaign );
	if ( $scene['can_mark'] && null === $image_token_id ) {
		$scene['placement_options'] = ps_pen_paper_map_placement_options( $campaign );
		if ( is_wp_error( $scene['placement_options'] ) ) { return $scene['placement_options']; }
		$scene['placement_options'] = array_values( array_map( static function ( $entry ) {
			return array_intersect_key( $entry, array_flip( array( 'id', 'name', 'type', 'owner_id', 'kind' ) ) );
		}, $scene['placement_options'] ) );
	}
	if ( 'interactive' !== $scene['mode'] ) { $scene['tokens'] = array(); $scene['markers'] = array(); $scene['grid'] = 0; }
	if ( 'text' === $scene['mode'] ) { $scene['asset_id'] = 0; }
	$scene['id'] = $selection['scene_id'];
	$scene['revision'] = $state['revision'];
	$scene['publication'] = $state['publication'];
	$members = ps_pen_paper_table_members( $campaign );
	// An empty image token selects no figures for a background-image request.
	$scene['tokens'] = array_values( array_filter( $scene['tokens'], static function ( $token ) use ( $scene, $image_token_id ) {
		return ( null === $image_token_id || $token['id'] === $image_token_id ) &&
			( $scene['can_mark'] || ( $token['visible'] ?? true ) );
	} ) );
	foreach ( $scene['tokens'] as &$token ) {
		$graphic = ps_pen_paper_map_token_image( $campaign, $token );
		if ( is_wp_error( $graphic ) ) { return $graphic; }
		$keys = array( 'id', 'name', 'type', 'owner_id', 'x', 'y', 'color', 'entity_id', 'visible' );
		if ( $scene['can_mark'] ) { $keys[] = 'object'; }
		$token = array_intersect_key( $token, array_flip( $keys ) );
		$token['can_move'] = ( ! $player_view && ps_pen_paper_can_manage_campaign( $campaign ) ) || ( $token['owner_id'] === get_current_user_id() && isset( $members[ $token['owner_id'] ] ) );
		if ( $graphic ) { $token['image_key'] = $graphic['key']; }
	}
	unset( $token );
	if ( $ping && ( $ping['scene_id'] !== $scene['id'] || $ping['publication'] !== $scene['publication'] ) ) { $ping = null; }
	if ( $ping ) { $ping['expires_in'] = max( 0, $ping['created'] + 15 - time() ); }
	return array( 'scene' => $scene, 'ping' => $ping );
}

function ps_pen_paper_map_check_current( $campaign, $player_view, $scene, $permission ) {
	$current = ps_pen_paper_map_state( $campaign, $player_view, '' );
	if ( is_wp_error( $current ) ) { return $current; }
	if ( ! $current['scene'] || ! $current['scene'][ $permission ] || $current['scene']['id'] !== $scene['id'] ||
		$current['scene']['publication'] !== $scene['publication'] || $current['scene']['revision'] !== $scene['revision'] ) {
		return new WP_Error( 'conflict', __( 'Die Karte oder deine Berechtigung wurde geändert. Bitte versuche es erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	return true;
}

function ps_pen_paper_map_request( $request ) {
	$player_view = ps_pen_paper_request_player_view( $request );
	if ( is_wp_error( $player_view ) ) { return $player_view; }
	$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
	$state = ps_pen_paper_map_state( $campaign, $player_view );
	if ( is_wp_error( $state ) ) { return $state; }
	if ( 'POST' === $request->get_method() ) {
		$input = $request->get_json_params();
		$scene = $state['scene'];
		if ( ! $scene || ! is_array( $input ) || ! isset( $input['scene_id'], $input['revision'], $input['publication'], $input['operation'], $input['x'], $input['y'] ) ||
			$input['scene_id'] !== $scene['id'] || $input['revision'] !== $scene['revision'] || $input['publication'] !== $scene['publication'] ||
			! is_int( $input['x'] ) || ! is_int( $input['y'] ) || $input['x'] < 0 || $input['x'] > 10000 || $input['y'] < 0 || $input['y'] > 10000 ) {
			return new WP_Error( 'conflict', __( 'Die Karte wurde geändert oder die Position ist ungültig. Bitte aktualisiere den Kartenstand.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		if ( 'interactive' !== $scene['mode'] ) { return new WP_Error( 'conflict', __( 'Diese Szene hat keine interaktive Karte.', 'ps-pen-paper' ), array( 'status' => 409 ) ); }
		if ( 'ping' === $input['operation'] ) {
			if ( ! $scene['can_ping'] ) { return new WP_Error( 'forbidden', __( 'In dieser Szene darfst du keine Kartenhinweise setzen.', 'ps-pen-paper' ), array( 'status' => 403 ) ); }
			$ping = array( 'id' => wp_generate_uuid4(), 'scene_id' => $scene['id'], 'publication' => $scene['publication'], 'x' => $input['x'], 'y' => $input['y'], 'name' => wp_get_current_user()->display_name, 'created' => time() );
			$shared = ps_pen_paper_scope_write( (int) $campaign->ID, function () use ( $campaign, &$ping, $player_view, $scene ) {
				$current = ps_pen_paper_map_check_current( $campaign, $player_view, $scene, 'can_ping' );
				if ( is_wp_error( $current ) ) { return $current; }
				return ps_pen_paper_apply_table_event( $campaign, 'map_ping', array(), static function () use ( $campaign, &$ping ) {
					$ping['created'] = time();
					return ps_pen_paper_write_map_ping_locked( (int) $campaign->ID, $ping );
				}, 0, 0, true );
			} );
			if ( is_wp_error( $shared ) ) { return $shared; }
			do_action( 'ps_pen_paper_map_ping', $campaign, $ping );
		} elseif ( in_array( $input['operation'], array( 'marker_add', 'marker_move', 'marker_remove' ), true ) ) {
			if ( ! $scene['can_mark'] ) { return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Markierungen ändern.', 'ps-pen-paper' ), array( 'status' => 403 ) ); }
			$before = ps_pen_paper_get_scene( $campaign, $scene['id'] );
			if ( is_wp_error( $before ) ) { return $before; }
			$after = $before;
			$markers = $after['published']['markers'] ?? array();
			if ( 'marker_add' === $input['operation'] ) {
				$label = isset( $input['label'] ) && is_string( $input['label'] ) ? sanitize_text_field( $input['label'] ) : '';
				$color = isset( $input['color'] ) && is_string( $input['color'] ) ? $input['color'] : '#5aa9e6';
				$size = isset( $input['size'] ) && is_int( $input['size'] ) ? $input['size'] : 8;
				$markers[] = array( 'id' => wp_generate_uuid4(), 'label' => $label, 'color' => $color, 'x' => $input['x'], 'y' => $input['y'], 'size' => $size );
			} else {
				$found = false;
				foreach ( $markers as $index => &$marker ) {
					if ( ! isset( $input['marker_id'] ) || $marker['id'] !== $input['marker_id'] ) { continue; }
					$found = true;
					if ( 'marker_move' === $input['operation'] ) { $marker['x'] = $input['x']; $marker['y'] = $input['y']; }
					else { unset( $markers[ $index ] ); }
					break;
				}
				unset( $marker );
				if ( ! $found ) { return ps_pen_paper_scene_error(); }
			}
			$after['published']['markers'] = array_values( $markers );
			if ( ! ps_pen_paper_valid_scene_markers( $after['published']['markers'] ) ) { return ps_pen_paper_scene_error(); }
			$after['revision']++;
			$marker_tags = array();
			if ( 'marker_add' === $input['operation'] ) {
				$label = end( $after['published']['markers'] )['label'];
				if ( '' !== $label && ps_pen_paper_valid_gallery_tags( array( $label ) ) ) { $marker_tags[] = $label; }
			}
			$result = ps_pen_paper_scope_write( (int) $campaign->ID, function () use ( $campaign, $scene, $before, $after, $marker_tags, $input, $player_view ) {
				$current = ps_pen_paper_map_check_current( $campaign, $player_view, $scene, 'can_mark' );
				if ( is_wp_error( $current ) ) { return $current; }
				if ( 'marker_add' === $input['operation'] ) {
					// Die innere Schreibfunktion läuft in der Transaktion der Physik-Engine.
					return ps_pen_paper_apply_table_event( $campaign, 'map_marker', $marker_tags, static function () use ( $campaign, $scene, $before, $after ) {
						return ps_pen_paper_write_document_event( $campaign->ID, $scene['id'], '_pspp_scene', $before, $after, array(
							'kind' => 'map_moved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'],
						), false );
					}, (int) $scene['id'] );
				}
				return ps_pen_paper_scene_event( $campaign, $scene['id'], $before, $after, 'map_moved' );
			} );
			if ( is_wp_error( $result ) ) { return $result; }
		} elseif ( in_array( $input['operation'], array( 'figure_add', 'figure_remove', 'figure_visibility' ), true ) ) {
			if ( ! $scene['can_mark'] ) { return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Figuren auf der Karte verwalten.', 'ps-pen-paper' ), array( 'status' => 403 ) ); }
			$before = ps_pen_paper_get_scene( $campaign, $scene['id'] );
			if ( is_wp_error( $before ) ) { return $before; }
			if ( $before['revision'] !== $scene['revision'] ) { return new WP_Error( 'conflict', __( 'Die Karte wurde inzwischen geändert. Bitte versuche es erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) ); }
			$after = $before;
			if ( 'figure_add' === $input['operation'] ) {
				if ( ! is_int( $input['entity_id'] ?? null ) || ! is_bool( $input['visible'] ?? null ) ) { return ps_pen_paper_scene_error(); }
				$options = ps_pen_paper_map_placement_options( $campaign );
				if ( is_wp_error( $options ) ) { return $options; }
				$entity = $options[ $input['entity_id'] ] ?? null;
				if ( ! $entity ) { return new WP_Error( 'figure_unavailable', __( 'Diese Figur ist in der Runde nicht mehr verfügbar.', 'ps-pen-paper' ), array( 'status' => 409 ) ); }
				foreach ( array( 'draft', 'published' ) as $slot ) {
					foreach ( $after[ $slot ]['tokens'] as $token ) {
						if ( 'object' !== $entity['type'] && ( $token['entity_id'] ?? 0 ) === $entity['id'] ) {
							return new WP_Error( 'figure_already_placed', __( 'Diese Figur steht bereits auf der Karte oder im Szenenentwurf.', 'ps-pen-paper' ), array( 'status' => 409 ) );
						}
					}
				}
				$token = array( 'id' => wp_generate_uuid4(), 'name' => $entity['name'], 'type' => $entity['type'],
					'owner_id' => $entity['owner_id'], 'x' => $input['x'], 'y' => $input['y'],
					'color' => 'player' === $entity['type'] ? '#d6a858' : ( 'object' === $entity['type'] ? '#6d9c8b' : '#c76b73' ),
					'visible' => $input['visible'] );
				if ( 'object' === $entity['type'] ) {
					$token['object'] = array( 'items' => array( $token['id'] => $entity['instance'] ), 'slots' => array() );
				} else { $token['entity_id'] = $entity['id']; }
				foreach ( array( 'x' => 'width', 'y' => 'height' ) as $axis => $dimension ) {
					if ( $scene['grid'] && $scene['snap'] ) {
						$token[ $axis ] = (int) max( 0, min( 10000, round( $token[ $axis ] * $scene[ $dimension ] / 10000 / $scene['grid'] ) * $scene['grid'] / $scene[ $dimension ] * 10000 ) );
					}
				}
				$after['published']['tokens'][] = $token;
				$after['draft']['tokens'][] = $token;
			} else {
				if ( ! is_string( $input['token_id'] ?? null ) || ! wp_is_uuid( $input['token_id'] ) ||
					( 'figure_visibility' === $input['operation'] && ! is_bool( $input['visible'] ?? null ) ) ) { return ps_pen_paper_scene_error(); }
				$found = false;
				foreach ( array( 'published', 'draft' ) as $slot ) {
					foreach ( $after[ $slot ]['tokens'] as $index => &$token ) {
						if ( $token['id'] !== $input['token_id'] || ( ! isset( $token['entity_id'] ) && ! isset( $token['object'] ) ) ) { continue; }
						if ( isset( $token['object'] ) && 'figure_remove' === $input['operation'] && true !== ( $input['confirm_delete'] ?? null ) ) {
							return new WP_Error( 'confirmation_required', __( 'Bitte bestätige das Löschen des Gegenstandsexemplars und seines gesamten Inhalts.', 'ps-pen-paper' ), array( 'status' => 409 ) );
						}
						if ( 'published' === $slot ) { $found = true; }
						if ( 'figure_remove' === $input['operation'] ) { unset( $after[ $slot ]['tokens'][ $index ] ); }
						else { $token['visible'] = $input['visible']; }
					}
					unset( $token );
					$after[ $slot ]['tokens'] = array_values( $after[ $slot ]['tokens'] );
				}
				if ( ! $found ) { return ps_pen_paper_scene_error(); }
			}
			if ( is_wp_error( ps_pen_paper_validate_scene_snapshot( $after['draft'], true ) ) ||
				is_wp_error( ps_pen_paper_validate_scene_snapshot( $after['published'] ) ) ) {
				return new WP_Error( 'map_full', __( 'Auf der Karte oder im Szenenentwurf ist kein Platz mehr für weitere Figuren.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			$after['revision']++;
			$result = ps_pen_paper_scope_write( $campaign, function () use ( $campaign, $scene, $before, $after, $input, $player_view ) {
				$current = ps_pen_paper_map_check_current( $campaign, $player_view, $scene, 'can_mark' );
				if ( is_wp_error( $current ) ) { return $current; }
				if ( 'figure_add' === $input['operation'] ) {
					$options = ps_pen_paper_map_placement_options( $campaign );
					if ( is_wp_error( $options ) ) { return $options; }
					$placed = end( $after['published']['tokens'] );
					$option = $options[ $input['entity_id'] ] ?? null;
					if ( ! $option || $option['name'] !== $placed['name'] || $option['type'] !== $placed['type'] || $option['owner_id'] !== $placed['owner_id'] ||
						( 'object' === $option['type'] && $option['instance'] !== $placed['object']['items'][ $placed['id'] ] ) ) {
						return new WP_Error( 'figure_unavailable', __( 'Diese Figur wurde inzwischen geändert. Bitte wähle sie erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
					}
				}
				return ps_pen_paper_scene_event( $campaign, $scene['id'], $before, $after, 'map_moved' );
			} );
			if ( is_wp_error( $result ) ) { return $result; }
		} elseif ( in_array( $input['operation'], array( 'object_content_add', 'object_content_delete', 'object_property_set' ), true ) ) {
			$result = ps_pen_paper_map_object_change( $campaign, $scene, $input, $player_view );
			if ( is_wp_error( $result ) ) { return $result; }
		} elseif ( 'move' === $input['operation'] ) {
			$before = ps_pen_paper_get_scene( $campaign, $scene['id'] );
			if ( is_wp_error( $before ) ) { return $before; }
			if ( $before['revision'] !== $scene['revision'] ) { return new WP_Error( 'conflict', __( 'Die Figuren wurden inzwischen bewegt. Bitte aktualisiere die Karte.', 'ps-pen-paper' ), array( 'status' => 409 ) ); }
			$after = $before;
			$found = false;
			foreach ( $after['published']['tokens'] as &$token ) {
				if ( ! isset( $input['token_id'] ) || $token['id'] !== $input['token_id'] ) { continue; }
				if ( ( $player_view || ! ps_pen_paper_can_manage_campaign( $campaign ) ) && ( $token['owner_id'] !== get_current_user_id() || ! isset( ps_pen_paper_table_members( $campaign )[ get_current_user_id() ] ) ) ) {
					return new WP_Error( 'forbidden', __( 'Du darfst nur deine zugewiesenen Figuren bewegen.', 'ps-pen-paper' ), array( 'status' => 403 ) );
				}
				foreach ( array( 'x' => 'width', 'y' => 'height' ) as $axis => $dimension ) {
					$token[ $axis ] = $scene['grid'] && $scene['snap'] ? (int) max( 0, min( 10000, round( $input[ $axis ] * $scene[ $dimension ] / 10000 / $scene['grid'] ) * $scene['grid'] / $scene[ $dimension ] * 10000 ) ) : $input[ $axis ];
				}
				$token_position = array( 'x' => $token['x'], 'y' => $token['y'] );
				$found = true;
			}
			unset( $token );
			if ( ! $found ) { return ps_pen_paper_scene_error(); }
			foreach ( $after['draft']['tokens'] as &$draft_token ) {
				if ( $draft_token['id'] === $input['token_id'] ) {
					$draft_token['x'] = $token_position['x'];
					$draft_token['y'] = $token_position['y'];
				}
			}
			unset( $draft_token );
			$after['revision']++;
			$result = ps_pen_paper_scene_event( $campaign, $scene['id'], $before, $after, 'map_moved' );
			if ( is_wp_error( $result ) ) { return $result; }
		} else { return ps_pen_paper_scene_error(); }
		$state = ps_pen_paper_map_state( $campaign, $player_view );
		if ( is_wp_error( $state ) ) { return $state; }
	}
	$response = rest_ensure_response( $state );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function ps_pen_paper_map_object_change( $campaign, $scene, $input, $player_view ) {
	if ( ! $scene['can_mark'] || ! is_string( $input['token_id'] ?? null ) || ! wp_is_uuid( $input['token_id'] ) ||
		! is_string( $input['instance_id'] ?? null ) || ! wp_is_uuid( $input['instance_id'] ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Gegenstände auf dieser Karte bearbeiten.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	return ps_pen_paper_scope_write( $campaign, static function () use ( $campaign, $scene, $input, $player_view ) {
		$current = ps_pen_paper_map_state( $campaign, $player_view );
		if ( is_wp_error( $current ) ) { return $current; }
		if ( ! $current['scene'] || ! $current['scene']['can_mark'] || $current['scene']['id'] !== $scene['id'] ||
			$current['scene']['revision'] !== $scene['revision'] || $current['scene']['publication'] !== $scene['publication'] ) {
			return new WP_Error( 'conflict', __( 'Die Karte wurde inzwischen geändert. Bitte versuche es erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$before = ps_pen_paper_get_scene( $campaign, $scene['id'] );
		if ( is_wp_error( $before ) ) { return $before; }
		$published = array_column( $before['published']['tokens'], null, 'id' );
		$draft = array_column( $before['draft']['tokens'], null, 'id' );
		$id = $input['token_id']; $instance_id = $input['instance_id'];
		if ( ! isset( $published[ $id ]['object'], $draft[ $id ]['object'] ) ||
			$published[ $id ]['object'] !== $draft[ $id ]['object'] ||
			! isset( $published[ $id ]['object']['items'][ $instance_id ] ) ) {
			return new WP_Error( 'conflict', __( 'Der Gegenstand oder sein Szenenentwurf wurde geändert. Bitte prüfe die Szene erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$inventory = $published[ $id ]['object'];
		if ( 'object_content_add' === $input['operation'] ) {
			if ( ! is_int( $input['item_id'] ?? null ) || ! is_string( $input['slot'] ?? null ) ) { return ps_pen_paper_scene_error(); }
			$options = ps_pen_paper_map_placement_options( $campaign );
			if ( is_wp_error( $options ) ) { return $options; }
			$item = $options[ $input['item_id'] ] ?? null;
			if ( ! $item || 'object' !== $item['type'] || count( $inventory['items'] ) >= 100 ) { return ps_pen_paper_inventory_error(); }
			$new_id = wp_generate_uuid4();
			if ( isset( $inventory['items'][ $new_id ] ) ) { return ps_pen_paper_inventory_error(); }
			$inventory['items'][ $new_id ] = $item['instance'];
			$inventory = ps_pen_paper_inventory_move( $inventory, array( 'instance' => $new_id,
				'destination' => $instance_id . ':' . $input['slot'] ), array() );
			if ( is_wp_error( $inventory ) ) { return $inventory; }
		} elseif ( 'object_content_delete' === $input['operation'] ) {
			if ( $id === $instance_id || true !== ( $input['confirm_delete'] ?? null ) ) {
				return new WP_Error( 'confirmation_required', __( 'Bitte bestätige das Löschen dieses Gegenstands und seines gesamten Inhalts.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			$remove = array( $instance_id => true );
			do {
				$count = count( $remove );
				foreach ( $inventory['placements'] ?? array() as $child => $location ) {
					if ( isset( $remove[ $location['container'] ] ) ) { $remove[ $child ] = true; }
				}
			} while ( count( $remove ) > $count );
			foreach ( $remove as $child => $unused ) {
				unset( $inventory['items'][ $child ], $inventory['placements'][ $child ] );
			}
			if ( empty( $inventory['placements'] ) ) { unset( $inventory['placements'] ); }
		} else {
			$property = $input['property'] ?? null; $value = $input['value'] ?? null;
			if ( ! is_string( $property ) || ! is_string( $value ) ||
				! array_key_exists( $property, $inventory['items'][ $instance_id ]['item']['properties'] ) ) { return ps_pen_paper_scene_error(); }
			$inventory['items'][ $instance_id ]['item']['properties'][ $property ] = sanitize_text_field( $value );
		}
		if ( ! ps_pen_paper_valid_scene_object_inventory( $inventory, $id ) ) { return ps_pen_paper_inventory_error(); }
		$after = $before;
		foreach ( array( 'published', 'draft' ) as $slot ) {
			foreach ( $after[ $slot ]['tokens'] as &$token ) { if ( $token['id'] === $id ) { $token['object'] = $inventory; } }
			unset( $token );
		}
		$after['revision']++;
		return ps_pen_paper_scene_event( $campaign, $scene['id'], $before, $after, 'map_moved' );
	} );
}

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

function ps_pen_paper_register_map_routes() {
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/map', array( 'methods' => array( 'GET', 'POST' ), 'callback' => 'ps_pen_paper_map_request', 'permission_callback' => 'ps_pen_paper_table_permission' ) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/maps/(?P<scene>[1-9]\d*)/images/(?P<asset>[1-9]\d*)', array( 'methods' => 'GET', 'callback' => 'ps_pen_paper_map_image_request', 'permission_callback' => 'ps_pen_paper_table_permission' ) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/map/tokens/(?P<token>[a-fA-F0-9-]{36})/image', array( 'methods' => 'GET', 'callback' => 'ps_pen_paper_map_token_image_request', 'permission_callback' => 'ps_pen_paper_table_permission' ) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/adventure/(?P<kind>run|group)/(?P<record>[1-9]\d*)/scenes/(?P<scene>[1-9]\d*)/objects/(?P<token>[a-fA-F0-9-]{36})/image', array( 'methods' => 'GET', 'callback' => 'ps_pen_paper_adventure_object_image_request', 'permission_callback' => 'ps_pen_paper_table_permission' ) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/adventure/(?P<kind>run|group)/(?P<record>[1-9]\d*)/scenes/(?P<scene>[1-9]\d*)/tokens/(?P<token>[a-fA-F0-9-]{36})/image', array( 'methods' => 'GET', 'callback' => 'ps_pen_paper_adventure_token_image_request', 'permission_callback' => 'ps_pen_paper_table_permission' ) );
}
