<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_equipment_error( $code = 'invalid_equipment' ) {
	return new WP_Error( $code, __( 'Ausrüstungsdaten fehlen, sind ungültig oder wurden geändert. Bitte lade den aktuellen Stand neu.', 'ps-pen-paper' ) );
}

function ps_pen_paper_require_community() {
	return ps_pen_paper_community_available() ? true : new WP_Error( 'community_required', __( 'Gegenstandskatalog, Inventar und Ausrüstung benötigen aktives PS Community mit Profil-Schnittstellen.', 'ps-pen-paper' ) );
}

function ps_pen_paper_require_equipment_character_scope( $scope, $character, $context ) {
	if ( ! in_array( $scope->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) || ! in_array( $context, array( 'game', 'profile' ), true ) ||
		! ps_pen_paper_can_access_site() || ! $character || ! ps_pen_paper_get_character( $scope, $character->ID ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	if ( 'pspp_campaign' === $scope->post_type ) {
		$round = ps_pen_paper_play_round( $scope->ID );
		if ( is_wp_error( $round ) ) { return $round; }
		if ( $round ) {
			if ( 'game' !== $context ) { return ps_pen_paper_play_error( __( 'Verwalte diesen Charakter über seinen Universumsbogen im Profil.', 'ps-pen-paper' ) ); }
			$allowed = ps_pen_paper_require_character_game_action( $scope, (int) $character->ID );
			if ( is_wp_error( $allowed ) ) { return $allowed; }
		}
	}
	if ( 'pspp_universe' === $scope->post_type ) {
		$raw = ps_pen_paper_raw_character_state( $character->ID );
		if ( is_wp_error( $raw ) ) { return $raw; }
		if ( array_key_exists( 'context', $raw ) ) { return ps_pen_paper_equipment_error( 'invalid_basis' ); }
		if ( ! ps_pen_paper_can_manage_character_scope( $scope ) &&
			( 'profile' !== $context || ! ps_pen_paper_is_universe_member( $scope ) || (int) $character->post_author !== get_current_user_id() ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	}
	return true;
}

function ps_pen_paper_equipment_reserved_items( $scope, $character_id ) {
	return 'pspp_universe' === $scope->post_type
		? ps_pen_paper_play_reserved_items( array( 'scope_id' => (int) $scope->ID, 'character_id' => $character_id ) )
		: ps_pen_paper_reserved_trade_items( $scope, $character_id );
}

function ps_pen_paper_register_item_type() {
	register_post_type( 'pspp_item', array(
		'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
		'show_ui' => false, 'show_in_rest' => false, 'supports' => false,
		'capability_type' => array( 'pspp_item', 'pspp_items' ), 'map_meta_cap' => true,
	) );
}

function ps_pen_paper_default_equipment_slots() {
	$slots = array();
	foreach ( array(
		'kopf' => __( 'Kopf', 'ps-pen-paper' ), 'beine' => __( 'Beine', 'ps-pen-paper' ),
		'fuesse' => __( 'Füße', 'ps-pen-paper' ), 'brust' => __( 'Brust', 'ps-pen-paper' ),
		'arme' => __( 'Arme', 'ps-pen-paper' ), 'haende' => __( 'Hände', 'ps-pen-paper' ),
	) as $id => $label ) { $slots[ $id ] = array( 'label' => $label, 'kind' => $id, 'side' => count( $slots ) < 3 ? 'left' : 'right', 'asset_id' => 0 ); }
	return $slots;
}

function ps_pen_paper_equipment_display_slots( $schema ) {
	return 0 === $schema['revision'] ? ps_pen_paper_default_equipment_slots() : $schema['slots'];
}

function ps_pen_paper_equipment_slot_side( $schema, $id ) {
	$slots = ps_pen_paper_equipment_display_slots( $schema );
	if ( isset( $slots[ $id ]['side'] ) ) { return $slots[ $id ]['side']; }
	$index = array_search( $id, array_keys( $slots ), true );
	return false !== $index && $index < (int) ceil( count( $slots ) / 2 ) ? 'left' : 'right';
}

function ps_pen_paper_slot_image( $scope, $asset_id ) {
	$image = ps_pen_paper_private_image_data( $scope, $asset_id );
	if ( is_wp_error( $image ) ) { return $image; }
	$asset = ps_pen_paper_record_post( $asset_id );
	return ps_pen_paper_valid_private_asset_content( $asset->post_mime_type, $asset->post_content ) ? $image : ps_pen_paper_equipment_error( 'invalid_slot_image' );
}

function ps_pen_paper_equipment_schema( $scope ) {
	$value = get_post_meta( $scope->ID, '_pspp_equipment_schema', true );
	if ( '' === $value ) { return array( 'revision' => 0, 'slots' => array(), 'rarities' => array() ); }
	return ps_pen_paper_validate_equipment_schema( $value );
}

function ps_pen_paper_validate_equipment_schema( $value ) {
	if ( ! is_array( $value ) || ! isset( $value['revision'], $value['slots'], $value['rarities'] ) ||
		! is_int( $value['revision'] ) || $value['revision'] < 1 ||
		! is_array( $value['slots'] ) || count( $value['slots'] ) > 30 ||
		! is_array( $value['rarities'] ) || count( $value['rarities'] ) > 30 ) { return ps_pen_paper_equipment_error(); }
	if ( array_key_exists( 'retired_slots', $value ) ) {
		if ( ! is_array( $value['retired_slots'] ) || count( $value['retired_slots'] ) > 1000 ) { return ps_pen_paper_equipment_error(); }
		foreach ( $value['retired_slots'] as $id => $kind ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $id ) || ! is_string( $kind ) ||
				! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $kind ) || isset( $value['slots'][ $id ] ) ) { return ps_pen_paper_equipment_error(); }
		}
	}
	foreach ( array( 'slots', 'rarities' ) as $key ) {
		foreach ( $value[ $key ] as $id => $entry ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $id ) || ! is_array( $entry ) ||
				! isset( $entry['label'] ) || ! is_string( $entry['label'] ) || '' === trim( $entry['label'] ) || strlen( $entry['label'] ) > 200 ||
				( 'slots' === $key && ( ! isset( $entry['kind'] ) || ! is_string( $entry['kind'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $entry['kind'] ) ||
					( array_key_exists( 'hidden', $entry ) && ! is_bool( $entry['hidden'] ) ) ||
					( array_key_exists( 'side', $entry ) && ! in_array( $entry['side'], array( 'left', 'right' ), true ) ) ||
					( array_key_exists( 'asset_id', $entry ) && ( ! is_int( $entry['asset_id'] ) || $entry['asset_id'] < 0 ) ) ||
					( array_key_exists( 'outside', $entry ) && ! in_array( $entry['outside'], array( 'inherit', 'allow', 'deny', 'approval' ), true ) ) ) ) ||
				( 'rarities' === $key && ( ! isset( $entry['color'] ) || ! is_string( $entry['color'] ) || ! preg_match( '/^#[a-f0-9]{6}$/iD', $entry['color'] ) ) ) ) { return ps_pen_paper_equipment_error(); }
		}
	}
	return $value;
}

function ps_pen_paper_save_slot_icon( $scope, $slot, $revision, $path ) {
	return ps_pen_paper_atomic_event( $scope->ID, function () use ( $scope, $slot, $revision, $path ) {
		if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
		if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
		$before = ps_pen_paper_equipment_schema( $scope );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( ! is_string( $slot ) || ! isset( $before['slots'][ $slot ] ) || ! is_string( $revision ) || (string) $before['revision'] !== $revision ) { return ps_pen_paper_equipment_error( 'conflict' ); }
		$id = null === $path ? 0 : ps_pen_paper_store_private_image( $scope->ID, $path );
		if ( is_wp_error( $id ) ) { return $id; }
		if ( $id && is_wp_error( $valid = ps_pen_paper_slot_image( $scope, $id ) ) ) { return $valid; }
		$after = $before; $after['revision']++;
		$after['slots'][ $slot ]['asset_id'] = $id;
		return ps_pen_paper_write_document_event( $scope->ID, $scope->ID, '_pspp_equipment_schema', $before, $after,
			array( 'kind' => 'equipment_schema', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $scope->ID )['revision'] ), false );
	} );
}

function ps_pen_paper_save_equipment_schema( $scope, $input, $revision ) {
	if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$characters = get_posts( array( 'post_type' => 'pspp_character', 'post_status' => array( 'private', 'draft' ), 'post_parent' => $scope->ID, 'posts_per_page' => -1 ) );
	return ps_pen_paper_with_item_character_locks( $scope, $characters, function () use ( $scope, $input, $revision ) {
		$touched = array();
		try {
			return ps_pen_paper_atomic_event( $scope->ID, function () use ( $scope, $input, $revision, &$touched ) {
				return ps_pen_paper_save_equipment_schema_locked( $scope, $input, $revision, $touched );
			} );
		} finally {
			foreach ( $touched as $id ) { clean_post_cache( $id ); }
		}
	} );
}

function ps_pen_paper_save_equipment_schema_locked( $scope, $input, $revision, &$touched ) {
	if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$before = ps_pen_paper_equipment_schema( $scope );
	if ( is_wp_error( $before ) ) { return $before; }
	if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision || ! is_array( $input ) ) { return ps_pen_paper_equipment_error(); }
	if ( ! isset( $input['slot_rows'] ) && isset( $input['slot_visibility_complete'] ) ) { $input['slot_rows'] = array(); }
	if ( isset( $input['new_slot'] ) ) {
		$row = $input['new_slot'];
		if ( ! is_array( $row ) || ! isset( $row['id'], $row['label'], $row['kind'], $row['side'] ) ) { return ps_pen_paper_equipment_error(); }
		foreach ( $row as $value ) { if ( ! is_string( $value ) ) { return ps_pen_paper_equipment_error(); } }
		if ( '' !== trim( $row['id'] ) ) {
			if ( isset( $before['slots'][ $row['id'] ] ) || isset( $input['slot_rows'][ $row['id'] ] ) ) { return ps_pen_paper_equipment_error(); }
			$input['slot_rows'][ $row['id'] ] = array( 'label' => $row['label'], 'kind' => $row['kind'], 'side' => $row['side'] );
		} elseif ( '' !== trim( $row['label'] ) || '' !== trim( $row['kind'] ) ) {
			return new WP_Error( 'incomplete_slot', __( 'Bitte gib für den neuen Slot Kennung, Bezeichnung und Gegenstandstyp vollständig an.', 'ps-pen-paper' ) );
		}
	}
	if ( isset( $input['slot_rows'] ) ) {
		if ( ! is_array( $input['slot_rows'] ) || count( $input['slot_rows'] ) > 30 ) { return ps_pen_paper_equipment_error(); }
		$lines = array();
		foreach ( $input['slot_rows'] as $id => $entry ) {
			if ( ! is_string( $id ) || ! is_array( $entry ) || ! isset( $entry['label'], $entry['kind'] ) ||
				! is_string( $entry['label'] ) || ! is_string( $entry['kind'] ) ||
				! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $entry['kind'] ) ||
				false !== strpos( $entry['label'], '|' ) || false !== strpos( $entry['label'], "\n" ) ||
				false !== strpos( $entry['label'], "\r" ) ) { return ps_pen_paper_equipment_error(); }
			if ( isset( $entry['remove'] ) ) {
				if ( 'remove' !== $entry['remove'] ) { return ps_pen_paper_equipment_error(); }
				continue;
			}
			$lines[] = $id . ' | ' . $entry['label'] . ' | ' . $entry['kind'];
		}
		if ( isset( $input['new_slots'] ) && ( ! is_string( $input['new_slots'] ) || strlen( $input['new_slots'] ) > 10000 ) ) { return ps_pen_paper_equipment_error(); }
		$input['slots'] = implode( "\n", $lines ) . ( isset( $input['new_slots'] ) ? "\n" . $input['new_slots'] : '' );
	}
	$after = array( 'revision' => $before['revision'] + 1, 'slots' => array(), 'rarities' => array() );
	if ( isset( $before['retired_slots'] ) ) { $after['retired_slots'] = $before['retired_slots']; }
	foreach ( array( 'slots', 'rarities' ) as $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) || strlen( $input[ $key ] ) > 10000 ) { return ps_pen_paper_equipment_error(); }
		foreach ( preg_split( '/\r\n|\r|\n/', trim( $input[ $key ] ) ) as $line ) {
			if ( '' === trim( $line ) ) { continue; }
			$parts = array_map( 'trim', explode( '|', $line ) );
			if ( 3 !== count( $parts ) || isset( $after[ $key ][ $parts[0] ] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $parts[0] ) ) { return ps_pen_paper_equipment_error(); }
			$after[ $key ][ $parts[0] ] = array( 'label' => sanitize_text_field( $parts[1] ), 'slots' === $key ? 'kind' : 'color' => $parts[2] );
		}
	}
	foreach ( $after['slots'] as $entry ) {
		if ( '' === $entry['label'] || strlen( $entry['label'] ) > 200 || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $entry['kind'] ) ) { return ps_pen_paper_equipment_error(); }
	}
	foreach ( $after['slots'] as $id => $entry ) {
		if ( isset( $after['retired_slots'][ $id ] ) ) {
			if ( $entry['kind'] !== $after['retired_slots'][ $id ] ) { return ps_pen_paper_equipment_error( 'stable_slot_kind' ); }
			unset( $after['retired_slots'][ $id ] );
		}
	}
	if ( isset( $input['hidden_slots'] ) && ! is_array( $input['hidden_slots'] ) ) { return ps_pen_paper_equipment_error(); }
	if ( isset( $input['slot_visibility_complete'] ) && 'complete' !== $input['slot_visibility_complete'] ) { return ps_pen_paper_equipment_error(); }
	foreach ( isset( $input['hidden_slots'] ) ? $input['hidden_slots'] : array() as $id => $hidden ) {
		if ( ( ! isset( $after['slots'][ $id ] ) && 'remove' !== ( $input['slot_rows'][ $id ]['remove'] ?? null ) ) || 'hidden' !== $hidden ) { return ps_pen_paper_equipment_error(); }
	}
	foreach ( $after['slots'] as $id => &$entry ) {
		$row = isset( $input['slot_rows'][ $id ] ) ? $input['slot_rows'][ $id ] : array();
		foreach ( array( 'side', 'outside' ) as $key ) {
			if ( isset( $row[ $key ] ) ) { $entry[ $key ] = $row[ $key ]; }
			elseif ( isset( $before['slots'][ $id ][ $key ] ) ) { $entry[ $key ] = $before['slots'][ $id ][ $key ]; }
		}
		if ( isset( $entry['side'] ) && ! in_array( $entry['side'], array( 'left', 'right' ), true ) ) { return ps_pen_paper_equipment_error(); }
		if ( isset( $entry['outside'] ) && ! in_array( $entry['outside'], array( 'inherit', 'allow', 'deny', 'approval' ), true ) ) { return ps_pen_paper_equipment_error(); }
		$entry['asset_id'] = isset( $before['slots'][ $id ]['asset_id'] ) ? $before['slots'][ $id ]['asset_id'] : 0;
		if ( isset( $row['asset_id'] ) ) {
			if ( ! is_string( $row['asset_id'] ) || ! preg_match( '/^(0|[1-9]\d{0,9})$/D', $row['asset_id'] ) ) { return ps_pen_paper_equipment_error(); }
			$entry['asset_id'] = (int) $row['asset_id'];
		}
		if ( $entry['asset_id'] && is_wp_error( ps_pen_paper_slot_image( $scope, $entry['asset_id'] ) ) ) { return ps_pen_paper_equipment_error( 'invalid_slot_image' ); }
		$hidden = isset( $input['slot_visibility_complete'] )
			? isset( $input['hidden_slots'][ $id ] )
			: ! empty( $before['slots'][ $id ]['hidden'] );
		if ( $hidden ) { $entry['hidden'] = true; }
	}
	unset( $entry );
	foreach ( $after['rarities'] as $entry ) {
		if ( '' === $entry['label'] || strlen( $entry['label'] ) > 200 || ! preg_match( '/^#[a-f0-9]{6}$/iD', $entry['color'] ) ) { return ps_pen_paper_equipment_error(); }
	}
	if ( count( $after['slots'] ) > 30 || count( $after['rarities'] ) > 30 ) { return ps_pen_paper_equipment_error(); }
	// Kinds remain stable; explicit slot removal only removes assignments, never items.
	foreach ( array( 'slots', 'rarities' ) as $key ) {
		foreach ( $before[ $key ] as $id => $entry ) {
			if ( ( 'rarities' === $key && ! isset( $after[ $key ][ $id ] ) ) || ( 'slots' === $key && isset( $after[ $key ][ $id ] ) && $entry['kind'] !== $after[ $key ][ $id ]['kind'] ) ) {
				return new WP_Error( 'schema_in_use', __( 'Vorhandene Slot- und Seltenheitskennungen müssen erhalten bleiben; Slottypen dürfen nicht umgedeutet werden.', 'ps-pen-paper' ) );
			}
		}
	}
	$removed = array_diff( array_keys( $before['slots'] ), array_keys( $after['slots'] ) );
	if ( $removed ) {
		foreach ( $removed as $id ) { $after['retired_slots'][ $id ] = $before['slots'][ $id ]['kind']; }
		if ( count( $after['retired_slots'] ) > 1000 ) { return ps_pen_paper_equipment_error( 'slot_history_full' ); }
		if ( ! isset( $input['remove_slots'] ) || ! is_array( $input['remove_slots'] ) ) { return ps_pen_paper_equipment_error( 'slot_confirmation_required' ); }
		foreach ( $input['remove_slots'] as $id ) { if ( ! is_string( $id ) ) { return ps_pen_paper_equipment_error(); } }
		$confirmed = $input['remove_slots']; sort( $confirmed, SORT_STRING );
		$expected = array_values( $removed ); sort( $expected, SORT_STRING );
		if ( $confirmed !== $expected ) { return ps_pen_paper_equipment_error( 'slot_confirmation_required' ); }
		$impact = ps_pen_paper_slot_removal_impact( $scope, $removed );
		if ( is_wp_error( $impact ) ) { return $impact; }
		$confirmed = isset( $input['affected_items'] ) ? $input['affected_items'] : array();
		if ( ! is_array( $confirmed ) ) { return ps_pen_paper_equipment_error(); }
		foreach ( $confirmed as $id ) { if ( ! is_string( $id ) ) { return ps_pen_paper_equipment_error(); } }
		sort( $confirmed, SORT_STRING ); $expected = array_keys( $impact ); sort( $expected, SORT_STRING );
		if ( $confirmed !== $expected ) { return ps_pen_paper_equipment_error( 'affected_items_changed' ); }
		foreach ( get_posts( array( 'post_type' => 'pspp_character', 'post_status' => array( 'private', 'draft' ), 'post_parent' => $scope->ID, 'posts_per_page' => -1 ) ) as $character ) {
			$gear = ps_pen_paper_gear_state( $character->ID );
			if ( is_wp_error( $gear ) ) { return $gear; }
			$next = $gear;
			foreach ( array( 'active', 'pending' ) as $key ) {
				if ( null === $next[ $key ] ) { continue; }
				$next[ $key ]['slots'] = array_diff_key( $next[ $key ]['slots'], array_flip( $removed ) );
			}
			if ( $next === $gear ) { continue; }
			$next['revision']++;
			$touched[] = (int) $character->ID;
			$saved = ps_pen_paper_write_document_event( $scope->ID, $character->ID, '_pspp_gear', $gear, $next, array( 'kind' => 'gear_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $scope->ID )['revision'] ), false );
			if ( is_wp_error( $saved ) ) { return $saved; }
		}
	}
	$saved = ps_pen_paper_write_document_event( $scope->ID, $scope->ID, '_pspp_equipment_schema', $before, $after, array(
		'kind' => 'equipment_schema', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $scope->ID )['revision'],
	), false );
	if ( is_wp_error( $saved ) ) { return $saved; }
	if ( in_array( $scope->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) ) {
		foreach ( $touched as $id ) {
			$character = ps_pen_paper_get_character( $scope, $id );
			if ( ! $character ) { return ps_pen_paper_equipment_error(); }
			$state = ps_pen_paper_character_state( $scope, $character, false );
			$gear = ps_pen_paper_gear_state( $id );
			if ( is_wp_error( $state ) || is_wp_error( $gear ) ) { return is_wp_error( $state ) ? $state : $gear; }
			foreach ( array( 'active', 'pending' ) as $key ) {
				if ( null === $gear[ $key ] ) { continue; }
				$bonus = ps_pen_paper_gear_bonus( $scope, $gear[ $key ], $state['active'] );
				if ( is_wp_error( $bonus ) ) { return $bonus; }
				$effective = $state;
				foreach ( $bonus as $field => $delta ) { $effective['active']['values'][ $field ] += $delta; }
				$valid = ps_pen_paper_apply_item_effects( $scope, $character, $effective, $gear );
				if ( is_wp_error( $valid ) ) { return $valid; }
			}
		}
	}
	return $saved;
}

function ps_pen_paper_slot_removal_impact( $scope, $slots ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_character_scope( $scope ) || ! is_array( $slots ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$result = array();
	foreach ( get_posts( array( 'post_type' => 'pspp_character', 'post_status' => array( 'private', 'draft' ), 'post_parent' => $scope->ID, 'posts_per_page' => -1 ) ) as $character ) {
		$gear = ps_pen_paper_gear_state( $character->ID );
		if ( is_wp_error( $gear ) ) { return $gear; }
		foreach ( array( 'active', 'pending' ) as $key ) {
			if ( null === $gear[ $key ] ) { continue; }
			foreach ( $gear[ $key ]['slots'] as $slot => $uuid ) {
				if ( in_array( $slot, $slots, true ) ) { $result[ $character->ID . ':' . $gear['revision'] . ':' . $key . ':' . $slot . ':' . $uuid ] = $gear[ $key ]['items'][ $uuid ]['item']['name']; }
			}
		}
	}
	return $result;
}

function ps_pen_paper_item_bindings() {
	return array( 'bound' => __( 'Charaktergebunden', 'ps-pen-paper' ), 'tradeable' => __( 'Handelbar', 'ps-pen-paper' ) );
}

function ps_pen_paper_item_binding( $item ) {
	return isset( $item['binding'] ) ? $item['binding'] : 'bound';
}

function ps_pen_paper_validate_item( $item ) {
	if ( ! is_array( $item ) || ! isset( $item['name'], $item['description'], $item['kind'], $item['rarity'], $item['rarity_label'], $item['color'], $item['asset_id'], $item['properties'], $item['bonuses'] ) ||
		! is_string( $item['name'] ) || '' === trim( $item['name'] ) || strlen( $item['name'] ) > 200 ||
		! is_string( $item['description'] ) || strlen( $item['description'] ) > 20000 ||
		! is_string( $item['kind'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $item['kind'] ) ||
		! is_string( $item['rarity'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $item['rarity'] ) ||
		! is_string( $item['rarity_label'] ) || strlen( $item['rarity_label'] ) > 200 ||
		! is_string( $item['color'] ) || ! preg_match( '/^#[a-f0-9]{6}$/iD', $item['color'] ) ||
		! is_int( $item['asset_id'] ) || $item['asset_id'] < 0 ||
		! is_array( $item['properties'] ) || count( $item['properties'] ) > 30 ||
		! is_array( $item['bonuses'] ) || count( $item['bonuses'] ) > 30 ) { return false; }
	if ( array_key_exists( 'binding', $item ) && ( ! is_string( $item['binding'] ) || ! isset( ps_pen_paper_item_bindings()[ $item['binding'] ] ) ) ) { return false; }
	if ( array_key_exists( 'slots', $item ) && ! ps_pen_paper_valid_entity_slots( $item['slots'] ) ) { return false; }
	if ( array_key_exists( 'use_rule', $item ) && ! ps_pen_paper_validate_item_use_rule( $item['use_rule'] ) ) { return false; }
	if ( array_key_exists( 'requirement', $item ) && ! ps_pen_paper_valid_item_requirement( $item['requirement'] ) ) { return false; }
	if ( array_key_exists( 'tags', $item ) && ! ps_pen_paper_valid_gallery_tags( $item['tags'] ) ) { return false; }
	if ( array_key_exists( 'categories', $item ) && ! ps_pen_paper_valid_gallery_tags( $item['categories'] ) ) { return false; }
	if ( array_key_exists( 'wiki', $item ) && ( ! ps_pen_paper_valid_entity_wiki( $item['wiki'] ) ||
		! ps_pen_paper_valid_gallery_tags( ps_pen_paper_entity_tags( $item ) ) ||
		! ps_pen_paper_valid_gallery_tags( ps_pen_paper_entity_tags( $item, 'categories' ) ) ) ) { return false; }
	if ( array_key_exists( 'entry_tag', $item ) && ( ! is_string( $item['entry_tag'] ) || ! wp_is_uuid( $item['entry_tag'] ) ) ) { return false; }
	if ( array_key_exists( 'allowed_slots', $item ) ) {
		if ( ! is_array( $item['allowed_slots'] ) || array_values( $item['allowed_slots'] ) !== $item['allowed_slots'] ||
			count( $item['allowed_slots'] ) > 30 || count( array_unique( $item['allowed_slots'], SORT_REGULAR ) ) !== count( $item['allowed_slots'] ) ) { return false; }
		foreach ( $item['allowed_slots'] as $slot ) {
			if ( ! is_string( $slot ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $slot ) ) { return false; }
		}
	}
	if ( array_key_exists( 'outside', $item ) && ! in_array( $item['outside'], array( 'inherit', 'allow', 'deny', 'approval' ), true ) ) { return false; }
	foreach ( $item['properties'] as $label => $value ) {
		if ( ! is_string( $label ) || '' === trim( $label ) || strlen( $label ) > 200 || ! is_string( $value ) || strlen( $value ) > 1000 ) { return false; }
	}
	foreach ( $item['bonuses'] as $id => $bonus ) {
		if ( ! is_string( $id ) || ! is_int( $bonus ) || abs( $bonus ) > 1000000 ) { return false; }
	}
	return true;
}

function ps_pen_paper_valid_item_state( $state ) {
	return is_array( $state ) && isset( $state['revision'], $state['item'] ) &&
		is_int( $state['revision'] ) && $state['revision'] > 0 && ps_pen_paper_validate_item( $state['item'] ) &&
		( ! array_key_exists( 'status', $state ) || 'proposed' === $state['status'] );
}

function ps_pen_paper_item_fits_slot( $item, $slot_id, $slot ) {
	if ( ! is_array( $slot ) || $slot['kind'] !== $item['kind'] ) { return false; }
	$allowed = $item['allowed_slots'] ?? array();
	if ( isset( $item['use_rule'] ) && ! $allowed ) { return false; }
	return ! $allowed || in_array( $slot_id, $allowed, true );
}

function ps_pen_paper_get_item( $scope, $id ) {
	$post = ps_pen_paper_record_post( $id );
	$state = get_post_meta( $id, '_pspp_item', true );
	if ( ! $post || 'pspp_item' !== $post->post_type || 'private' !== $post->post_status || (int) $post->post_parent !== (int) $scope->ID ||
		! ps_pen_paper_valid_item_state( $state ) ) { return ps_pen_paper_equipment_error(); }
	return $state;
}

function ps_pen_paper_item_catalogue( $scope, $internal = false ) {
	if ( $internal && ( ! $scope || 'pspp_universe' !== $scope->post_type ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	if ( ! $internal && is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
	if ( ! $internal && ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_character_scope( $scope ) ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$scopes = array( $scope->ID => $scope );
	if ( 'pspp_campaign' === $scope->post_type ) {
		$round = ps_pen_paper_play_round( (int) $scope->ID );
		if ( is_wp_error( $round ) ) { return $round; }
		if ( $round ) {
			$source = ps_pen_paper_get_campaign( $round['source_id'] );
			if ( ! $source ) { return ps_pen_paper_equipment_error(); }
			$scopes[ $source->ID ] = $source;
		}
		$link = ps_pen_paper_get_universe_link( $scope->ID );
		if ( is_wp_error( $link ) ) { return $link; }
		if ( $link['universe_id'] ) {
			$universe = ps_pen_paper_get_universe( $link['universe_id'] );
			if ( ! $universe ) { return ps_pen_paper_equipment_error(); }
			$scopes[ $universe->ID ] = $universe;
		}
	}
	$items = array();
	foreach ( $scopes as $parent ) {
		foreach ( get_posts( array( 'post_type' => 'pspp_item', 'post_status' => 'private', 'post_parent' => $parent->ID, 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $post ) {
			$item = ps_pen_paper_get_item( $parent, $post->ID );
			if ( is_wp_error( $item ) ) { return $item; }
			if ( isset( $item['status'] ) ) { continue; }
			$item['scope_id'] = (int) $parent->ID;
			$items[ $post->ID ] = $item;
		}
	}
	return $items;
}

function ps_pen_paper_save_item( $scope, $id, $input, $revision, $image_path = null ) {
	return ps_pen_paper_scope_write( $scope, function () use ( $scope, $id, $input, $revision, $image_path ) {
		return ps_pen_paper_save_item_locked( $scope, $id, $input, $revision, $image_path );
	} );
}

function ps_pen_paper_submit_catalogue_item( $campaign, $input, $image_path = null ) {
	if ( ! $campaign || 'pspp_campaign' !== $campaign->post_type || ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	if ( is_wp_error( $link ) ) { return $link; }
	$universe = $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	if ( ! $universe ) { return new WP_Error( 'invalid_universe', __( 'Für einen Gegenstand benötigt die Kampagne ein zugeordnetes Universum.', 'ps-pen-paper' ) ); }
	$ids = array( (int) $campaign->ID, (int) $universe->ID ); sort( $ids, SORT_NUMERIC );
	return ps_pen_paper_scope_lock( $ids[0], function () use ( $ids, $campaign, $universe, $input, $image_path ) {
		return ps_pen_paper_scope_lock( $ids[1], function () use ( $campaign, $universe, $input, $image_path ) {
			wp_cache_delete( $campaign->ID, 'post_meta' );
			wp_cache_delete( $universe->ID, 'post_meta' );
			$link = ps_pen_paper_get_universe_link( $campaign->ID );
			if ( is_wp_error( $link ) ) { return $link; }
			if ( $link['universe_id'] !== (int) $universe->ID || ! ps_pen_paper_can_manage_campaign( ps_pen_paper_get_campaign( $campaign->ID ) ) ) {
				return ps_pen_paper_equipment_error( 'conflict' );
			}
			return ps_pen_paper_save_item_locked( $universe, 0, $input, '0', $image_path, $campaign );
		} );
	} );
}

function ps_pen_paper_approve_catalogue_item( $universe, $id, $revision ) {
	if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	return ps_pen_paper_atomic_event( (int) $universe->ID, function () use ( $universe, $id, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe->ID ) ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
		$before = ps_pen_paper_get_item( $universe, $id );
		if ( is_wp_error( $before ) || ( $before['status'] ?? '' ) !== 'proposed' || ! is_string( $revision ) || (string) $before['revision'] !== $revision ) {
			return ps_pen_paper_equipment_error( 'conflict' );
		}
		$after = $before; unset( $after['status'] ); $after['revision']++;
		return ps_pen_paper_write_document_event( $universe->ID, $id, '_pspp_item', $before, $after, array(
			'kind' => 'item_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $universe->ID )['revision'],
		), false );
	} );
}

function ps_pen_paper_save_item_locked( $scope, $id, $input, $revision, $image_path = null, $campaign = null ) {
	if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
	if ( ! ps_pen_paper_can_access_site() || ( ! $campaign && ! ps_pen_paper_can_manage_character_scope( $scope ) ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	if ( $campaign ) {
		$link = ps_pen_paper_get_universe_link( $campaign->ID );
		if ( $id || 'pspp_universe' !== $scope->post_type || ! ps_pen_paper_can_manage_campaign( $campaign ) ||
			is_wp_error( $link ) || $link['universe_id'] !== (int) $scope->ID ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	}
	$policy = $campaign ? ps_pen_paper_character_policy( $scope->ID ) : null;
	if ( is_wp_error( $policy ) ) { return $policy; }
	$before = $id ? ps_pen_paper_get_item( $scope, $id ) : array( 'revision' => 0, 'item' => null );
	$schema = ps_pen_paper_equipment_schema( $scope );
	if ( is_wp_error( $before ) || is_wp_error( $schema ) ) { return is_wp_error( $before ) ? $before : $schema; }
	if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision || ! is_array( $input ) ) { return ps_pen_paper_equipment_error(); }
	$input = ps_pen_paper_prepare_entity_wiki( $scope, $input, $before['item'] ?? array(), 'item' );
	if ( is_wp_error( $input ) ) { return $input; }
	foreach ( array( 'name', 'description', 'kind', 'rarity', 'properties', 'binding' ) as $key ) { if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) { return ps_pen_paper_equipment_error(); } }
	if ( ! isset( $schema['rarities'][ $input['rarity'] ] ) || strlen( $input['properties'] ) > 20000 ||
		( isset( $input['bonuses'] ) && ! is_array( $input['bonuses'] ) ) ) { return ps_pen_paper_equipment_error(); }
	$rarity = $schema['rarities'][ $input['rarity'] ];
	$item = array(
		'name' => sanitize_text_field( $input['name'] ), 'description' => sanitize_textarea_field( $input['description'] ),
		'kind' => $input['kind'], 'rarity' => $input['rarity'], 'rarity_label' => $rarity['label'], 'color' => $rarity['color'], 'binding' => $input['binding'],
		'asset_id' => $before['item'] ? $before['item']['asset_id'] : 0, 'properties' => array(), 'bonuses' => array(),
	);
	$item['entry_tag'] = $before['item']['entry_tag'] ?? wp_generate_uuid4();
	if ( isset( $input['wiki'] ) ) { $item['wiki'] = $input['wiki']; }
	if ( 'pspp_universe' === $scope->post_type && ! isset( $before['item']['entry_tag'] ) ) {
		$tag_check = ps_pen_paper_catalogue_entry_tag_available( $scope, $item['entry_tag'] );
		if ( is_wp_error( $tag_check ) ) { return $tag_check; }
	}
	$name_check = ps_pen_paper_catalogue_name_available( $scope, $item['name'], 'equipment', $id, $before['item']['name'] ?? null );
	if ( is_wp_error( $name_check ) ) { return $name_check; }
	if ( $before['item'] && $item['kind'] !== $before['item']['kind'] ) { return ps_pen_paper_equipment_error( 'stable_item_kind' ); }
	if ( isset( $input['tags'] ) ) {
		if ( ! is_string( $input['tags'] ) ) { return ps_pen_paper_equipment_error(); }
		$item['tags'] = array_values( array_filter( array_map( 'trim', explode( ',', $input['tags'] ) ), 'strlen' ) );
		$gallery_policy = 'pspp_universe' === $scope->post_type ? ps_pen_paper_character_policy( $scope->ID ) : null;
		if ( is_wp_error( $gallery_policy ) ) { return $gallery_policy; }
		$permitted_tags = $gallery_policy ? ps_pen_paper_gallery_settings( $gallery_policy )['tags'] : array();
		if ( $before['item'] ) { $permitted_tags = array_merge( $permitted_tags, $before['item']['tags'] ?? array() ); }
		if ( $gallery_policy && array_diff( $item['tags'], $permitted_tags ) ) {
			return new WP_Error( 'invalid_item_tags', __( 'Bitte verwende nur die im Universum konfigurierten Schlagwörter.', 'ps-pen-paper' ) );
		}
	} elseif ( $before['item'] && isset( $before['item']['tags'] ) ) { $item['tags'] = $before['item']['tags']; }
	if ( isset( $input['categories_complete'] ) ) {
		$category_scope = ps_pen_paper_portrait_policy_scope( $scope );
		if ( is_wp_error( $category_scope ) ) { return $category_scope; }
		$category_policy = $category_scope ? ps_pen_paper_character_policy( $category_scope->ID ) : null;
		if ( is_wp_error( $category_policy ) ) { return $category_policy; }
		$categories = ps_pen_paper_prepare_catalogue_categories( $input, $category_policy, 'item', $before['item']['categories'] ?? array() );
		if ( is_wp_error( $categories ) ) { return $categories; }
		if ( $categories ) { $item['categories'] = $categories; }
	} elseif ( isset( $before['item']['categories'] ) ) { $item['categories'] = $before['item']['categories']; }
	if ( isset( $input['allowed_slots_complete'] ) ) {
		if ( 'complete' !== $input['allowed_slots_complete'] || ( isset( $input['allowed_slots'] ) && ! is_array( $input['allowed_slots'] ) ) ) { return ps_pen_paper_equipment_error(); }
		$item['allowed_slots'] = array_values( $input['allowed_slots'] ?? array() );
		foreach ( $item['allowed_slots'] as $slot ) {
			if ( ! is_string( $slot ) || ! isset( $schema['slots'][ $slot ] ) || $schema['slots'][ $slot ]['kind'] !== $item['kind'] ) {
				return new WP_Error( 'invalid_item_slots', __( 'Die ausgewählten Slots müssen zur Gegenstandsart passen.', 'ps-pen-paper' ) );
			}
		}
	} elseif ( $before['item'] && isset( $before['item']['allowed_slots'] ) ) { $item['allowed_slots'] = $before['item']['allowed_slots']; }
	if ( array_key_exists( 'slots', $input ) ) {
		$slots = ps_pen_paper_parse_entity_slots( $input['slots'] );
		if ( is_wp_error( $slots ) ) { return $slots; }
		if ( $slots ) { $item['slots'] = $slots; }
	} elseif ( isset( $before['item']['slots'] ) ) { $item['slots'] = $before['item']['slots']; }
	if ( isset( $input['outside'] ) ) { $item['outside'] = $input['outside']; }
	elseif ( $before['item'] && isset( $before['item']['outside'] ) ) { $item['outside'] = $before['item']['outside']; }
	if ( isset( $input['use'] ) ) {
		$use = ps_pen_paper_parse_item_use_rule( $scope, $input['use'] );
		if ( is_wp_error( $use ) ) { return $use; }
		if ( null !== $use ) { $item['use_rule'] = $use; }
	} elseif ( $before['item'] && isset( $before['item']['use_rule'] ) ) { $item['use_rule'] = $before['item']['use_rule']; }
	foreach ( preg_split( '/\r\n|\r|\n/', trim( $input['properties'] ) ) as $line ) {
		if ( '' === trim( $line ) ) { continue; }
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		if ( 2 !== count( $parts ) || '' === $parts[0] || isset( $item['properties'][ $parts[0] ] ) ) { return ps_pen_paper_equipment_error(); }
		$label = sanitize_text_field( $parts[0] );
		if ( isset( $item['properties'][ $label ] ) ) { return ps_pen_paper_equipment_error(); }
		$item['properties'][ $label ] = sanitize_text_field( $parts[1] );
	}
	$rules = ps_pen_paper_get_rules( $scope->ID );
	$fields = array_column( $rules['fields'], null, 'id' );
	if ( isset( $input['requirement'] ) ) {
		$requirement = ps_pen_paper_parse_item_requirement( $input['requirement'], $rules );
		if ( is_wp_error( $requirement ) ) { return $requirement; }
		if ( null !== $requirement ) { $item['requirement'] = $requirement; }
	} elseif ( $before['item'] && isset( $before['item']['requirement'] ) ) { $item['requirement'] = $before['item']['requirement']; }
	foreach ( isset( $input['bonuses'] ) ? $input['bonuses'] : array() as $field_id => $bonus ) {
		if ( ! isset( $fields[ $field_id ] ) || ! in_array( $fields[ $field_id ]['type'], array( 'attribute', 'number' ), true ) ||
			! is_string( $bonus ) || ! preg_match( '/^-?\d{1,7}$/D', $bonus ) || abs( (int) $bonus ) > 1000000 ) { return ps_pen_paper_equipment_error(); }
		if ( 0 !== (int) $bonus && ! empty( $rules['progression'] ) && in_array( $field_id, array( $rules['progression']['experience_field'], $rules['progression']['level_field'] ), true ) ) {
			return new WP_Error( 'progression_bonus', __( 'Erfahrung und berechnete Stufen dürfen keine Ausrüstungsboni erhalten.', 'ps-pen-paper' ) );
		}
		if ( 0 !== (int) $bonus ) { $item['bonuses'][ $field_id ] = (int) $bonus; }
	}
	if ( ! ps_pen_paper_validate_item( $item ) ) { return ps_pen_paper_equipment_error(); }
	$asset_id = 0;
	if ( array_key_exists( 'gallery_image', $input ) && ! is_string( $input['gallery_image'] ) ) { return ps_pen_paper_equipment_error(); }
	if ( isset( $input['gallery_image'] ) && '' !== $input['gallery_image'] ) {
		if ( null !== $image_path || 'pspp_universe' !== $scope->post_type || ! is_string( $input['gallery_image'] ) ||
			! preg_match( '/^[1-9]\d*$/D', $input['gallery_image'] ) || ! isset( $input['gallery_revision'] ) || ! is_string( $input['gallery_revision'] ) ) { return ps_pen_paper_equipment_error(); }
		$policy = ps_pen_paper_character_policy( $scope->ID );
		if ( is_wp_error( $policy ) ) { return $policy; }
		if ( (string) $policy['revision'] !== $input['gallery_revision'] ) { return ps_pen_paper_equipment_error( 'conflict' ); }
		$tag = ps_pen_paper_gallery_settings( $policy )['item_tag'];
		$matches = array_filter( $policy['presets'], static function ( $entry ) use ( $input, $tag ) {
			return '' !== $tag && (string) $entry['asset_id'] === $input['gallery_image'] && in_array( $tag, $entry['tags'] ?? array(), true );
		} );
		if ( ! $matches ) { return new WP_Error( 'invalid_gallery_image', __( 'Diese Grafik ist nicht als Gegenstandsgrafik freigegeben. Bitte lade die Galerie neu.', 'ps-pen-paper' ) ); }
		$asset_id = ps_pen_paper_freeze_portrait_asset( $scope, $scope, (int) $input['gallery_image'] );
		if ( is_wp_error( $asset_id ) ) { return $asset_id; }
		$item['asset_id'] = $asset_id;
	}
	if ( null !== $image_path ) {
		$asset_id = ps_pen_paper_store_private_image( $campaign ? $campaign->ID : $scope->ID, $image_path );
		if ( is_wp_error( $asset_id ) ) { return $asset_id; }
		if ( $campaign ) {
			$temporary = $asset_id;
			$asset_id = ps_pen_paper_freeze_portrait_asset( $campaign, $scope, $temporary );
			if ( ! wp_delete_post( $temporary, true ) ) {
				if ( ! is_wp_error( $asset_id ) && $asset_id && ! wp_delete_post( $asset_id, true ) ) { error_log( 'PS Pen & Paper: unused catalogue image cleanup failed.' ); }
				return ps_pen_paper_equipment_error( 'cleanup_failed' );
			}
			if ( is_wp_error( $asset_id ) ) { return $asset_id; }
		}
		$item['asset_id'] = $asset_id;
	}
	$new = ! $id;
	if ( $new ) { $id = wp_insert_post( array( 'post_type' => 'pspp_item', 'post_status' => 'draft', 'post_parent' => $scope->ID, 'post_title' => 'PS Pen & Paper Item' ), true ); }
	$after = array( 'revision' => $before['revision'] + 1, 'item' => $item );
	if ( ( $campaign && 'approval' === ( $policy['item_creation'] ?? 'approval' ) ) || isset( $before['status'] ) ) { $after['status'] = 'proposed'; }
	$result = is_wp_error( $id ) || ! $id ? ps_pen_paper_equipment_error( 'save_failed' ) : ps_pen_paper_save_document_event( $scope->ID, $id, '_pspp_item', $before, $after, array(
		'kind' => 'item_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => $rules['revision'],
	), $new );
	if ( is_wp_error( $result ) ) {
		if ( 'event_recovery_required' === $result->get_error_code() ) { return $result; }
		if ( $asset_id && ! wp_delete_post( $asset_id, true ) ) { return ps_pen_paper_equipment_error( 'cleanup_failed' ); }
		return $new && is_int( $id ) && $id ? ps_pen_paper_discard_record( $id, $result ) : $result;
	}
	return $id;
}

function ps_pen_paper_valid_item_instance( $item ) {
	if ( ! is_array( $item ) || ! isset( $item['source_id'], $item['scope_id'], $item['revision'], $item['item'] ) ) { return false; }
	foreach ( array( 'source_id', 'scope_id', 'revision' ) as $key ) { if ( ! is_int( $item[ $key ] ) || $item[ $key ] < 1 ) { return false; } }
	return ps_pen_paper_validate_item( $item['item'] );
}

function ps_pen_paper_gear_state( $character_id ) {
	$target = ps_pen_paper_shared_gear_target( $character_id );
	if ( is_wp_error( $target ) ) { return $target; }
	if ( $target ) { $character_id = $target['character_id']; }
	$state = get_post_meta( $character_id, '_pspp_gear', true );
	if ( '' === $state ) { return array( 'revision' => 0, 'active' => array( 'items' => array(), 'slots' => array() ), 'pending' => null ); }
	return ps_pen_paper_validate_gear_state( $state );
}

function ps_pen_paper_validate_gear_state( $state ) {
	if ( ! is_array( $state ) || ! isset( $state['revision'], $state['active'] ) || ! array_key_exists( 'pending', $state ) ||
		! is_int( $state['revision'] ) || $state['revision'] < 1 ) { return ps_pen_paper_equipment_error(); }
	if ( array_key_exists( 'pending_context', $state ) && ( null === $state['pending'] || ! in_array( $state['pending_context'], array( 'game', 'profile' ), true ) ) ) { return ps_pen_paper_equipment_error(); }
	foreach ( array( $state['active'], $state['pending'] ) as $snapshot ) {
		if ( null === $snapshot ) { continue; }
		if ( ! is_array( $snapshot ) || ! isset( $snapshot['items'], $snapshot['slots'] ) ||
			! is_array( $snapshot['items'] ) || count( $snapshot['items'] ) > 100 ||
			! is_array( $snapshot['slots'] ) || count( $snapshot['slots'] ) > 30 ||
			count( array_unique( $snapshot['slots'], SORT_REGULAR ) ) !== count( $snapshot['slots'] ) ) { return ps_pen_paper_equipment_error(); }
		foreach ( $snapshot['items'] as $id => $instance ) {
			if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_array( $instance ) ||
				! isset( $instance['source_id'], $instance['scope_id'], $instance['revision'], $instance['item'] ) ||
				! is_int( $instance['source_id'] ) || $instance['source_id'] < 1 ||
				! is_int( $instance['scope_id'] ) || $instance['scope_id'] < 1 ||
				! is_int( $instance['revision'] ) || $instance['revision'] < 1 ||
				! ps_pen_paper_validate_item( $instance['item'] ) ) { return ps_pen_paper_equipment_error(); }
		}
		foreach ( $snapshot['slots'] as $slot => $instance_id ) {
			if ( ! is_string( $slot ) || ! is_string( $instance_id ) || ! isset( $snapshot['items'][ $instance_id ] ) ) { return ps_pen_paper_equipment_error(); }
		}
		if ( array_key_exists( 'placements', $snapshot ) && ! ps_pen_paper_valid_inventory_placements( $snapshot ) ) { return ps_pen_paper_inventory_error(); }
	}
	if ( array_key_exists( 'uses', $state ) ) {
		$resource_error = null;
		if ( ! ps_pen_paper_validate_item_uses( $state['uses'], $resource_error ) ) {
			if ( is_wp_error( $resource_error ) ) {
				return new WP_Error( 'physics_receipt_unavailable', __( 'Ein gespeicherter Physikbeleg konnte wegen fehlender Zeit oder fehlendem Arbeitsspeicher nicht geprüft werden. Bitte versuche es erneut oder informiere die Administration.', 'ps-pen-paper' ),
					array( 'status' => 503, 'reason' => $resource_error->get_error_data()['reason'] ) );
			}
			return ps_pen_paper_equipment_error( 'invalid_item_uses' );
		}
	}
	foreach ( $state['uses']['pending'] ?? array() as $uuid => $request ) {
		if ( ! isset( $state['active']['items'][ $uuid ]['item']['use_rule'] ) || isset( $state['uses']['receipts'][ $uuid ] ) ) { return ps_pen_paper_equipment_error( 'invalid_item_uses' ); }
		if ( 'game' === $request['context'] ? $request['condition'] !== $state['active']['items'][ $uuid ]['item']['use_rule']['condition'] : 'approval' !== $request['condition'] ) { return ps_pen_paper_equipment_error( 'invalid_item_uses' ); }
	}
	foreach ( $state['uses']['effects'] ?? array() as $uuid => $effect ) {
		$receipt = $state['uses']['receipts'][ $uuid ] ?? null;
		if ( 'applied' !== ( $receipt['outcome'] ?? null ) ||
			( ! isset( $receipt['result'] ) && ( isset( $state['active']['items'][ $uuid ] ) || isset( $state['pending']['items'][ $uuid ] ) ) ) ) { return ps_pen_paper_equipment_error( 'invalid_item_uses' ); }
	}
	foreach ( $state['uses']['receipts'] ?? array() as $uuid => $receipt ) {
		if ( isset( $receipt['result'] ) ) {
			$instance = $receipt['result']['instance_id'];
			if ( $receipt['result']['consume'] && ( isset( $state['active']['items'][ $instance ] ) || isset( $state['pending']['items'][ $instance ] ) ) ) { return ps_pen_paper_equipment_error( 'invalid_item_uses' ); }
			continue;
		}
		if ( in_array( $receipt['outcome'], array( 'applied', 'consumed_failed' ), true ) && ( isset( $state['active']['items'][ $uuid ] ) || isset( $state['pending']['items'][ $uuid ] ) ) ) { return ps_pen_paper_equipment_error( 'invalid_item_uses' ); }
	}
	return $state;
}

function ps_pen_paper_gear_bonus( $campaign, $snapshot, $character_snapshot ) {
	$schema = ps_pen_paper_equipment_schema( $campaign );
	if ( is_wp_error( $schema ) ) { return $schema; }
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	$fields = array_column( $rules['fields'], null, 'id' );
	$totals = array();
	foreach ( $snapshot['slots'] as $slot_id => $instance_id ) {
		$item = $snapshot['items'][ $instance_id ]['item'];
		if ( ! ps_pen_paper_item_fits_slot( $item, $slot_id, $schema['slots'][ $slot_id ] ?? null ) ) { return ps_pen_paper_equipment_error(); }
		foreach ( $item['bonuses'] as $field_id => $bonus ) {
			if ( ! isset( $fields[ $field_id ] ) || ! in_array( $fields[ $field_id ]['type'], array( 'attribute', 'number' ), true ) ) { return ps_pen_paper_equipment_error(); }
			if ( ! empty( $rules['progression'] ) && in_array( $field_id, array( $rules['progression']['experience_field'], $rules['progression']['level_field'] ), true ) ) {
				return new WP_Error( 'progression_bonus', __( 'Erfahrung und berechnete Stufen dürfen keine Ausrüstungsboni erhalten. Bitte lege diese Ausrüstung ab.', 'ps-pen-paper' ) );
			}
			$totals[ $field_id ] = ( isset( $totals[ $field_id ] ) ? $totals[ $field_id ] : 0 ) + $bonus;
		}
	}
	foreach ( $totals as $field_id => $bonus ) {
		if ( ! $character_snapshot || ! isset( $character_snapshot['values'][ $field_id ] ) || ! is_int( $character_snapshot['values'][ $field_id ] ) ) { return ps_pen_paper_equipment_error(); }
		$value = $character_snapshot['values'][ $field_id ] + $bonus;
		if ( $value < $fields[ $field_id ]['min'] || $value > $fields[ $field_id ]['max'] ) {
			return new WP_Error( 'equipment_range', __( 'Die angelegten Boni würden einen erlaubten Charakterwertebereich überschreiten. Bitte Ausrüstung oder Grundwerte zuerst anpassen.', 'ps-pen-paper' ) );
		}
	}
	return $totals;
}

function ps_pen_paper_apply_gear( $scope, $character, $state ) {
	if ( ! in_array( $scope->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) || ! ps_pen_paper_community_available() ) { return $state; }
	$gear = ps_pen_paper_gear_state( $character->ID );
	if ( is_wp_error( $gear ) ) { return $gear; }
	$bonus = ps_pen_paper_gear_bonus( $scope, $gear['active'], $state['active'] );
	if ( is_wp_error( $bonus ) ) { return $bonus; }
	$state['equipment'] = array( 'revision' => $gear['revision'], 'schema_revision' => ps_pen_paper_equipment_schema( $scope )['revision'], 'bonuses' => $bonus );
	foreach ( $bonus as $id => $value ) { $state['active']['values'][ $id ] += $value; }
	return ps_pen_paper_apply_item_effects( $scope, $character, $state, $gear );
}

function ps_pen_paper_equipment_table_guard( $campaign, $character, $expected_epoch, $player_view ) {
	if ( null === $expected_epoch ) { return true; }
	$epoch = ps_pen_paper_scope_epoch( (int) $campaign->ID );
	if ( is_wp_error( $epoch ) ) { return $epoch; }
	if ( ! is_string( $expected_epoch ) || $epoch !== $expected_epoch ) {
		return new WP_Error( 'scope_changed', __( 'Die Runde wurde wiederhergestellt. Bitte lade den Spieltisch neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ||
		( $player_view && (int) $character->post_author !== get_current_user_id() ) ||
		( ! $player_view && ! ps_pen_paper_can_manage_campaign( $campaign ) ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Aktion ist in der aktuellen Ansicht nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	return true;
}

function ps_pen_paper_save_gear( $campaign, $character_id, $operation, $input, $revision, $context = 'game', $expected_epoch = null, $player_view = false ) {
	$character = ps_pen_paper_get_character( $campaign, $character_id );
	$allowed = ps_pen_paper_require_equipment_character_scope( $campaign, $character, $context );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	return ps_pen_paper_with_item_character_locks( $campaign, array( $character ), function () use ( $campaign, $character_id, $operation, $input, $revision, $context, $expected_epoch, $player_view ) {
		return ps_pen_paper_save_gear_locked( $campaign, $character_id, $operation, $input, $revision, $context, $expected_epoch, $player_view );
	} );
}

function ps_pen_paper_save_gear_locked( $campaign, $character_id, $operation, $input, $revision, $context = 'game', $expected_epoch = null, $player_view = false ) {
	if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
	clean_post_cache( $campaign->ID );
	$character = ps_pen_paper_get_character( $campaign, $character_id );
	$allowed = ps_pen_paper_require_equipment_character_scope( $campaign, $character, $context );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$guard = ps_pen_paper_equipment_table_guard( $campaign, $character, $expected_epoch, $player_view );
	if ( is_wp_error( $guard ) ) { return $guard; }
	$is_gm = ! $player_view && ps_pen_paper_can_manage_character_scope( $campaign );
	if ( ! $is_gm && 'gm_only' === ps_pen_paper_character_mode( ps_pen_paper_get_rules( $campaign->ID ) ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$before = ps_pen_paper_gear_state( $character_id );
	if ( is_wp_error( $before ) ) { return $before; }
	if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision || ! is_array( $input ) ) { return ps_pen_paper_equipment_error( 'conflict' ); }
	$after = $before;
	$after['revision']++;
	$validate = array();
	if ( 'grant_item' === $operation ) {
		if ( ! $is_gm || count( $before['active']['items'] ) >= 100 || ! isset( $input['item_id'], $input['item_revision'] ) ||
			! is_string( $input['item_id'] ) || ! ctype_digit( $input['item_id'] ) || ! is_string( $input['item_revision'] ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
		$catalogue = ps_pen_paper_item_catalogue( $campaign );
		if ( is_wp_error( $catalogue ) ) { return $catalogue; }
		$id = (int) $input['item_id'];
		if ( ! isset( $catalogue[ $id ] ) || (string) $catalogue[ $id ]['revision'] !== $input['item_revision'] ) { return ps_pen_paper_equipment_error(); }
		$source = $catalogue[ $id ];
		$instance = array( 'source_id' => $id, 'scope_id' => $source['scope_id'], 'revision' => $source['revision'], 'item' => $source['item'] );
		$instance['item']['binding'] = ps_pen_paper_item_binding( $source['item'] );
		$after = ps_pen_paper_append_item_instances( $before, $instance, 1 );
		if ( is_wp_error( $after ) ) { return $after; }
	} elseif ( 'set_item_outside' === $operation ) {
		if ( ! $is_gm || ! isset( $input['instance_id'], $input['outside'] ) || ! is_string( $input['instance_id'] ) ||
			! isset( $before['active']['items'][ $input['instance_id'] ] ) || ! in_array( $input['outside'], array( 'inherit', 'allow', 'deny', 'approval' ), true ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
		foreach ( array( 'active', 'pending' ) as $key ) {
			if ( null !== $after[ $key ] && isset( $after[ $key ]['items'][ $input['instance_id'] ] ) ) { $after[ $key ]['items'][ $input['instance_id'] ]['item']['outside'] = $input['outside']; }
		}
	} elseif ( 'remove_items' === $operation ) {
		if ( ! $is_gm || ! isset( $input['ids'], $input['confirmation'] ) || 'confirmed' !== $input['confirmation'] ||
			! is_array( $input['ids'] ) || ! $input['ids'] || array_values( $input['ids'] ) !== $input['ids'] ||
			count( $input['ids'] ) > 100 ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
		$reserved = ps_pen_paper_equipment_reserved_items( $campaign, $character_id );
		if ( is_wp_error( $reserved ) ) { return $reserved; }
		$seen = array();
		foreach ( $input['ids'] as $uuid ) {
			if ( ! is_string( $uuid ) || ! wp_is_uuid( $uuid ) || isset( $seen[ $uuid ] ) ||
				! isset( $before['active']['items'][ $uuid ] ) || in_array( $uuid, $reserved, true ) ) {
				return new WP_Error( 'item_unavailable', __( 'Ein ausgewähltes Exemplar fehlt oder ist für einen Handel reserviert. Ziehe das Angebot zuerst zurück und lade neu.', 'ps-pen-paper' ) );
			}
			$seen[ $uuid ] = true;
			foreach ( array( $before['active'], $before['pending'] ) as $snapshot ) {
				if ( null === $snapshot ) { continue; }
				$loose = ps_pen_paper_require_loose_inventory_item( $snapshot, $uuid );
				if ( is_wp_error( $loose ) ) { return $loose; }
			}
			if ( isset( $after['uses']['pending'][ $uuid ] ) ) { unset( $after['uses']['pending'][ $uuid ] ); }
			foreach ( array( 'active', 'pending' ) as $key ) {
				if ( null === $after[ $key ] ) { continue; }
				unset( $after[ $key ]['items'][ $uuid ] );
				$after[ $key ]['slots'] = array_diff( $after[ $key ]['slots'], array( $uuid ) );
			}
		}
		$validate[] = $after['active'];
		if ( null !== $after['pending'] ) { $validate[] = $after['pending']; }
	} elseif ( 'review_gear' === $operation ) {
		if ( ! $is_gm || null === $before['pending'] || ! isset( $input['decision'] ) || ! in_array( $input['decision'], array( 'approve', 'reject' ), true ) ) { return ps_pen_paper_equipment_error(); }
		if ( 'approve' === $input['decision'] ) {
			$requirements = ps_pen_paper_check_new_equipment_requirements( $campaign, $character, $before['active'], $before['pending'] );
			if ( is_wp_error( $requirements ) ) { return $requirements; }
			$permission = ps_pen_paper_equipment_action_permission( $campaign, $before['pending_context'] ?? 'game', $before['active'], $before['pending'], $character_id );
			if ( is_wp_error( $permission ) ) { return $permission; }
			$after['active'] = $before['pending']; $validate[] = $after['active'];
		}
		$after['pending'] = null;
		unset( $after['pending_context'] );
	} elseif ( 'equip_items' === $operation ) {
		if ( 'game' === $context && ! $is_gm ) {
			$allowed = ps_pen_paper_require_character_game_action( $campaign, $character_id );
			if ( is_wp_error( $allowed ) ) { return $allowed; }
		}
		$slots = isset( $input['slots'] ) ? $input['slots'] : array();
		if ( ! is_array( $slots ) || count( $slots ) > 30 ) { return ps_pen_paper_equipment_error(); }
		$snapshot = null !== $before['pending'] ? $before['pending'] : $before['active'];
		$snapshot['slots'] = array();
		foreach ( $slots as $slot => $id ) {
			if ( ! is_string( $id ) ) { return ps_pen_paper_equipment_error(); }
			if ( '' === $id ) { continue; }
			if ( ! is_string( $slot ) || ! isset( $snapshot['items'][ $id ] ) || in_array( $id, $snapshot['slots'], true ) ) { return ps_pen_paper_equipment_error(); }
			$snapshot['slots'][ $slot ] = $id;
		}
		foreach ( $snapshot['slots'] as $id ) { unset( $snapshot['placements'][ $id ] ); }
		if ( isset( $input['inventory_move'] ) ) {
			$schema = ps_pen_paper_equipment_schema( $campaign );
			if ( is_wp_error( $schema ) ) { return $schema; }
			$snapshot = ps_pen_paper_inventory_move( $snapshot, $input['inventory_move'], $schema['slots'] );
			if ( is_wp_error( $snapshot ) ) { return $snapshot; }
		}
		$valid = ps_pen_paper_validate_gear_state( array( 'revision' => 1, 'active' => $snapshot, 'pending' => null ) );
		if ( is_wp_error( $valid ) ) { return $valid; }
		$permission = ps_pen_paper_equipment_action_permission( $campaign, $context, $before['active'], $snapshot, $character_id );
		if ( is_wp_error( $permission ) ) { return $permission; }
		$requirements = ps_pen_paper_check_new_equipment_requirements( $campaign, $character, $before['active'], $snapshot );
		if ( is_wp_error( $requirements ) ) { return $requirements; }
		if ( 'approval' === $permission || ( ! $is_gm && 'approval' === ps_pen_paper_character_mode( ps_pen_paper_get_rules( $campaign->ID ) ) ) ) {
			$after['pending'] = $snapshot;
			$after['pending_context'] = $context;
		} else {
			$after['active'] = $snapshot;
			$after['pending'] = null;
			unset( $after['pending_context'] );
		}
		$validate[] = $snapshot;
	} else { return ps_pen_paper_equipment_error(); }
	if ( $validate ) {
		$state = ps_pen_paper_character_state( $campaign, $character, false );
		if ( is_wp_error( $state ) ) { return $state; }
		foreach ( $validate as $snapshot ) {
			$reserved = ps_pen_paper_equipment_reserved_items( $campaign, $character_id );
			if ( is_wp_error( $reserved ) ) { return $reserved; }
			if ( array_intersect( $reserved, array_values( $snapshot['slots'] ) ) ) { return ps_pen_paper_equipment_error( 'item_reserved' ); }
			foreach ( $reserved as $id ) {
				if ( ps_pen_paper_inventory_attached( $snapshot, $id ) ) { return ps_pen_paper_equipment_error( 'item_reserved' ); }
			}
			$valid = ps_pen_paper_gear_bonus( $campaign, $snapshot, $state['active'] );
			if ( is_wp_error( $valid ) ) { return $valid; }
			$effective = $state;
			foreach ( $valid as $id => $delta ) { $effective['active']['values'][ $id ] += $delta; }
			$effective = ps_pen_paper_apply_item_effects( $campaign, $character, $effective, $after );
			if ( is_wp_error( $effective ) ) { return $effective; }
		}
	}
	return ps_pen_paper_save_document_event( $campaign->ID, $character_id, '_pspp_gear', $before, $after, array(
		'kind' => 'gear_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author,
		'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'],
	) );
}

// Internal writer: both inventories are locked and the exchange is authorized.
function ps_pen_paper_write_item_exchange( $campaign, $characters, $uuids, $instances, $incoming = null ) {
	foreach ( array( 0, 1 ) as $i ) {
		if ( is_string( $uuids[ $i ] ) ) {
			$instances[ $i ] = $uuids[ $i ] ? array( $uuids[ $i ] => $instances[ $i ] ) : array();
			$uuids[ $i ] = array_keys( $instances[ $i ] );
		}
		$incoming = null === $incoming ? $instances : $incoming;
		$campaigns = is_array( $campaign ) ? $campaign : array( $campaign, $campaign );
	}
	$states = array();
	foreach ( $characters as $i => $character ) {
		$before = ps_pen_paper_gear_state( $character->ID );
		if ( is_wp_error( $before ) ) { return $before; }
		$out = $uuids[ $i ]; $in = $uuids[ 1 - $i ];
		foreach ( $out as $uuid ) {
			if ( isset( $before['uses']['pending'][ $uuid ] ) || isset( $before['uses']['receipts'][ $uuid ] ) ) { return ps_pen_paper_equipment_error( 'item_use_reserved' ); }
		}
		foreach ( array( $before['active'], $before['pending'] ) as $snapshot ) {
			if ( null === $snapshot ) { continue; }
			foreach ( $out as $uuid ) {
				$loose = ps_pen_paper_require_loose_inventory_item( $snapshot, $uuid );
				if ( is_wp_error( $loose ) ) { return $loose; }
				if ( ! isset( $snapshot['items'][ $uuid ], $instances[ $i ][ $uuid ] ) || $snapshot['items'][ $uuid ] !== $instances[ $i ][ $uuid ] ||
					in_array( $uuid, $snapshot['slots'], true ) || 'tradeable' !== ps_pen_paper_item_binding( $snapshot['items'][ $uuid ]['item'] ) ) { return ps_pen_paper_equipment_error(); }
			}
			foreach ( $in as $uuid ) { if ( isset( $snapshot['items'][ $uuid ] ) ) { return ps_pen_paper_equipment_error(); } }
		}
		$after = $before; $after['revision']++;
		foreach ( array( 'active', 'pending' ) as $key ) {
			if ( null === $after[ $key ] ) { continue; }
			foreach ( $out as $uuid ) { unset( $after[ $key ]['items'][ $uuid ] ); }
			foreach ( $in as $uuid ) { $after[ $key ]['items'][ $uuid ] = $incoming[ 1 - $i ][ $uuid ]; }
			if ( count( $after[ $key ]['items'] ) > 100 ) { return new WP_Error( 'inventory_full', __( 'Das Zielinventar ist voll. Der Handel wurde nicht ausgeführt.', 'ps-pen-paper' ) ); }
		}
		$states[ $i ] = array( $before, $after );
	}
	foreach ( $characters as $i => $character ) {
		$scope = $campaigns[ $i ];
		$result = ps_pen_paper_write_document_event( $scope->ID, $character->ID, '_pspp_gear', $states[ $i ][0], $states[ $i ][1], array(
			'kind' => 'gear_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author,
			'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $scope->ID )['revision'],
		), false );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	return $result;
}

function ps_pen_paper_append_item_instances( $before, $instance, $quantity ) {
	if ( ! is_int( $quantity ) || $quantity < 1 || $quantity > 100 || ! ps_pen_paper_validate_item( $instance['item'] ) ||
		count( $before['active']['items'] ) + $quantity > 100 || ( $before['pending'] && count( $before['pending']['items'] ) + $quantity > 100 ) ) {
		return new WP_Error( 'inventory_full', __( 'Diese Vergabe überschreitet die Grenze von 100 Exemplaren oder enthält ungültige Gegenstände.', 'ps-pen-paper' ) );
	}
	$after = $before; $after['revision']++;
	$instance['item']['binding'] = ps_pen_paper_item_binding( $instance['item'] );
	for ( $i = 0; $i < $quantity; $i++ ) {
		$uuid = wp_generate_uuid4();
		$after['active']['items'][ $uuid ] = $instance;
		if ( $after['pending'] ) { $after['pending']['items'][ $uuid ] = $instance; }
	}
	return $after;
}

// Internal writer: the caller holds the character lock and event transaction.
function ps_pen_paper_write_item_award( $campaign, $character, $instance, $quantity, $revision ) {
	if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_character_scope( $campaign ) || ! ps_pen_paper_get_character( $campaign, $character->ID ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	return ps_pen_paper_write_item_award_delta( $campaign, $character, $instance, $quantity, $revision );
}

// Internal writer for an authorized award; the caller holds the lock and transaction.
function ps_pen_paper_write_item_award_delta( $campaign, $character, $instance, $quantity, $revision ) {
	if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
	$before = ps_pen_paper_gear_state( $character->ID );
	if ( is_wp_error( $before ) || ! is_string( $revision ) || (string) $before['revision'] !== $revision ) { return ps_pen_paper_equipment_error( 'conflict' ); }
	$after = ps_pen_paper_append_item_instances( $before, $instance, $quantity );
	if ( is_wp_error( $after ) ) { return $after; }
	return ps_pen_paper_write_document_event( $campaign->ID, $character->ID, '_pspp_gear', $before, $after, array(
		'kind' => 'gear_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author,
		'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'],
	), false );
}

function ps_pen_paper_check_character_gear( $scope, $character, $snapshot, $resolved = false ) {
	if ( ! $character || ! in_array( $scope->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) || ! ps_pen_paper_community_available() ) { return true; }
	$gear = ps_pen_paper_gear_state( $character->ID );
	if ( is_wp_error( $gear ) ) { return $gear; }
	$context = get_post_meta( $character->ID, '_pspp_character', true );
	if ( ! $resolved && $snapshot && isset( $context['context']['overrides'] ) ) {
		$snapshot = ps_pen_paper_apply_context_values( $snapshot, $context['context'] );
		if ( is_wp_error( $snapshot ) ) { return $snapshot; }
	}
	$bonus = ps_pen_paper_gear_bonus( $scope, $gear['active'], $snapshot );
	if ( is_wp_error( $bonus ) ) { return $bonus; }
	foreach ( $bonus as $id => $delta ) { $snapshot['values'][ $id ] += $delta; }
	return ps_pen_paper_apply_item_effects( $scope, $character, array( 'active' => $snapshot ), $gear );
}
