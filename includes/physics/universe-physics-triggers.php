<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_physics_trigger_events() {
	return array(
		'item_use' => __( 'Gegenstand benutzen', 'ps-pen-paper' ),
		'npc_decision' => __( 'NPC-Reaktion', 'ps-pen-paper' ),
		'npc_success' => __( 'NPC-Reaktion erfolgreich', 'ps-pen-paper' ),
		'npc_failure' => __( 'NPC-Reaktion fehlgeschlagen', 'ps-pen-paper' ),
		'game_action' => __( 'Spielaktion am Tisch', 'ps-pen-paper' ),
		'narration_choice' => __( 'Erzählung: Auswahl getroffen', 'ps-pen-paper' ),
		'map_ping' => __( 'Karte: Hinweis gesetzt', 'ps-pen-paper' ),
		'map_marker' => __( 'Karte: Gruppenmarkierung gesetzt', 'ps-pen-paper' ),
	);
}

function ps_pen_paper_physics_event_tag_defaults() {
	return array(
		'item_use' => array( 'Aktion', 'Benutzen', 'Gegenstand' ),
		'npc_decision' => array( 'Aktion', 'NPC' ),
		'npc_success' => array( 'Aktion', 'NPC', 'Erfolg' ),
		'npc_failure' => array( 'Aktion', 'NPC', 'Misserfolg' ),
		'game_action' => array( 'Aktion' ),
		'narration_choice' => array( 'Aktion', 'Erzählung', 'Auswahl' ),
		'map_ping' => array( 'Aktion', 'Karte', 'Hinweis' ),
		'map_marker' => array( 'Aktion', 'Karte', 'Markierung' ),
	);
}

function ps_pen_paper_valid_physics_event_tags( $tags ) {
	// Ältere Dokumente und Belege kennen den Erzählauslöser noch nicht.
	$expected = array_keys( ps_pen_paper_physics_event_tag_defaults() );
	$required = array( 'item_use', 'npc_decision', 	'npc_success', 'npc_failure' );
	if ( ! is_array( $tags ) || array_diff( $required, array_keys( $tags ) ) || array_diff( array_keys( $tags ), $expected ) ) { return false; }
	foreach ( $tags as $list ) {
		if ( ! ps_pen_paper_valid_gallery_tags( $list ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_physics_event_tags( $document ) {
	return array_replace( ps_pen_paper_physics_event_tag_defaults(), $document['physics_event_tags'] ?? array() );
}

function ps_pen_paper_save_physics_event_tags( $universe_id, $tags, $revision ) {
	if ( ! is_int( $universe_id ) || ! is_string( $revision ) || ! ps_pen_paper_valid_physics_event_tags( $tags ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'invalid_physics_event_tags', __( 'Die Ereignis-Tags sind ungültig oder das Universum ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $tags, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst dieses Universum nicht verwalten.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$after = $before; $after['revision']++; $after['physics_event_tags'] = $tags;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_physics_trigger_defaults() {
	$defaults = array();
	$ids = array( 'item_use' => 'a10a0001-0000-4000-8000-000000000001', 'npc_decision' => 'a10a0001-0000-4000-8000-000000000002',
		'npc_success' => 'a10a0001-0000-4000-8000-000000000003', 'npc_failure' => 'a10a0001-0000-4000-8000-000000000004',
		'narration_choice' => 'a10a0001-0000-4000-8000-000000000005', 'map_ping' => 'a10a0001-0000-4000-8000-000000000006',
		'map_marker' => 'a10a0001-0000-4000-8000-000000000007', 'game_action' => 'a10a0001-0000-4000-8000-000000000008' );
	foreach ( ps_pen_paper_physics_trigger_events() as $event => $name ) {
		$defaults[ $ids[ $event ] ] = array( 'name' => $name, 'event' => $event, 'tags' => array(), 'property' => '', 'operator' => 'any', 'value' => 0 );
	}
	return $defaults;
}

function ps_pen_paper_valid_physics_trigger( $trigger ) {
	if ( ! is_array( $trigger ) ) { return false; }
	$keys = array( 'name', 'event', 'tags', 'property', 'operator', 'value' );
	if ( array_key_exists( 'any_tags', $trigger ) || array_key_exists( 'exclude_tags', $trigger ) ) {
		$keys[] = 'any_tags'; $keys[] = 'exclude_tags';
	}
	foreach ( array( 'kind', 'categories', 'entry_tag' ) as $key ) { if ( array_key_exists( $key, $trigger ) ) { $keys[] = $key; } }
	return array_keys( $trigger ) === $keys &&
		is_string( $trigger['name'] ) && '' !== trim( $trigger['name'] ) && strlen( $trigger['name'] ) <= 200 &&
		sanitize_text_field( $trigger['name'] ) === $trigger['name'] &&
		is_string( $trigger['event'] ) && isset( ps_pen_paper_physics_trigger_events()[ $trigger['event'] ] ) &&
		ps_pen_paper_valid_gallery_tags( $trigger['tags'] ) &&
		( ! array_key_exists( 'any_tags', $trigger ) || ( ps_pen_paper_valid_gallery_tags( $trigger['any_tags'] ) &&
			ps_pen_paper_valid_gallery_tags( $trigger['exclude_tags'] ) ) ) && is_string( $trigger['property'] ) &&
		( ! array_key_exists( 'kind', $trigger ) || ( is_string( $trigger['kind'] ) &&
			( in_array( $trigger['event'], array( 'item_use', 'game_action' ), true ) ? preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $trigger['kind'] ) :
				isset( ps_pen_paper_npc_kinds()[ $trigger['kind'] ] ) ) ) ) &&
		( ! array_key_exists( 'categories', $trigger ) || ( ! empty( $trigger['categories'] ) && ps_pen_paper_valid_gallery_tags( $trigger['categories'] ) ) ) &&
		( ! array_key_exists( 'entry_tag', $trigger ) || ( is_string( $trigger['entry_tag'] ) && wp_is_uuid( $trigger['entry_tag'] ) ) ) &&
		strlen( $trigger['property'] ) <= 200 && trim( $trigger['property'] ) === $trigger['property'] &&
		sanitize_text_field( $trigger['property'] ) === $trigger['property'] &&
		in_array( $trigger['operator'], array( 'any', 'eq', 'gte', 'lte' ), true ) &&
		is_int( $trigger['value'] ) && abs( $trigger['value'] ) <= 1000000 &&
		( 'any' === $trigger['operator'] ? '' === $trigger['property'] && 0 === $trigger['value'] :
			( 'item_use' === $trigger['event'] ? '' !== $trigger['property'] : '' === $trigger['property'] ) );
}

function ps_pen_paper_valid_physics_triggers( $triggers ) {
	if ( ! is_array( $triggers ) || count( $triggers ) > 100 ) { return false; }
	foreach ( $triggers as $id => $trigger ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! ps_pen_paper_valid_physics_trigger( $trigger ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_physics_triggers( $document ) {
	return array_replace( ps_pen_paper_physics_trigger_defaults(), $document['physics_triggers'] ?? array() );
}

function ps_pen_paper_prepare_physics_trigger( $input ) {
	if ( ! is_array( $input ) || ! in_array( array_keys( $input ), array(
		array( 'name', 'event', 'tags', 'property', 'operator', 'value' ),
		array( 'name', 'event', 'tags', 'property', 'operator', 'value', 'any_tags', 'exclude_tags' ),
		array( 'name', 'event', 'tags', 'property', 'operator', 'value', 'any_tags', 'exclude_tags', 'kind' ),
		array( 'name', 'event', 'tags', 'property', 'operator', 'value', 'any_tags', 'exclude_tags', 'kind', 'categories' ),
		array( 'name', 'event', 'tags', 'property', 'operator', 'value', 'any_tags', 'exclude_tags', 'kind', 'categories', 'entry_tag' ),
	), true ) ) { return new WP_Error( 'invalid_physics_trigger', __( 'Der Ereignisauslöser ist ungültig.', 'ps-pen-paper' ) ); }
	foreach ( $input as $value ) { if ( ! is_string( $value ) ) { return new WP_Error( 'invalid_physics_trigger', __( 'Der Ereignisauslöser enthält ungültige Werte.', 'ps-pen-paper' ) ); } }
	if ( ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $input['value'] ) ) {
		return new WP_Error( 'invalid_physics_trigger', __( 'Der Vergleichswert des Ereignisauslösers ist ungültig.', 'ps-pen-paper' ) );
	}
	$trigger = array( 'name' => sanitize_text_field( $input['name'] ), 'event' => $input['event'],
		'tags' => array_values( array_filter( array_map( 'trim', explode( ',', $input['tags'] ) ), 'strlen' ) ),
		'property' => 'any' === $input['operator'] ? '' : trim( $input['property'] ),
		'operator' => $input['operator'], 'value' => 'any' === $input['operator'] ? 0 : (int) $input['value'] );
	if ( isset( $input['any_tags'], $input['exclude_tags'] ) ) {
		$any = array_values( array_filter( array_map( 'trim', explode( ',', $input['any_tags'] ) ), 'strlen' ) );
		$excluded = array_values( array_filter( array_map( 'trim', explode( ',', $input['exclude_tags'] ) ), 'strlen' ) );
		if ( $any || $excluded ) { $trigger['any_tags'] = $any; $trigger['exclude_tags'] = $excluded; }
	}
	if ( isset( $input['kind'] ) && '' !== $input['kind'] ) { $trigger['kind'] = $input['kind']; }
	if ( isset( $input['categories'] ) ) {
		$categories = array_values( array_filter( array_map( 'trim', explode( ',', $input['categories'] ) ), 'strlen' ) );
		if ( $categories ) { $trigger['categories'] = $categories; }
	}
	if ( isset( $input['entry_tag'] ) && '' !== $input['entry_tag'] ) { $trigger['entry_tag'] = $input['entry_tag']; }
	return ps_pen_paper_valid_physics_trigger( $trigger ) ? $trigger :
		new WP_Error( 'invalid_physics_trigger', __( 'Prüfe Ereignis, Tags und Vergleichswerte des Auslösers.', 'ps-pen-paper' ) );
}

function ps_pen_paper_save_physics_trigger( $universe_id, $id, $trigger, $revision ) {
	if ( ! is_int( $universe_id ) || ! is_string( $id ) || ( '' !== $id && ! wp_is_uuid( $id ) ) ||
		! is_string( $revision ) || ! ps_pen_paper_valid_physics_trigger( $trigger ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'invalid_physics_trigger', __( 'Der Ereignisauslöser oder das Universum ist ungültig.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $id, $trigger, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst dieses Universum nicht verwalten.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		if ( '' !== $id && ! isset( ps_pen_paper_physics_triggers( $before )[ $id ] ) ) {
			return new WP_Error( 'invalid_physics_trigger', __( 'Der gespeicherte Ereignisauslöser ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
		}
		$triggers = $before['physics_triggers'] ?? array();
		$triggers[ '' === $id ? wp_generate_uuid4() : $id ] = $trigger;
		if ( ! ps_pen_paper_valid_physics_triggers( $triggers ) ) {
			return new WP_Error( 'invalid_physics_trigger', __( 'Die Ereignisauslöser des Universums sind ungültig.', 'ps-pen-paper' ) );
		}
		$after = $before; $after['revision']++; $after['physics_triggers'] = $triggers;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_physics_trigger_matches_event( $trigger, $event_tags, $event ) {
	if ( ! is_array( $trigger ) || ! ps_pen_paper_valid_physics_trigger( $trigger ) ||
		! ps_pen_paper_valid_physics_event_tags( $event_tags ) || ! is_array( $event ) ) {
		return new WP_Error( 'invalid_physics_event', __( 'Der Ereignisauslöser oder Ereigniskontext ist ungültig.', 'ps-pen-paper' ) );
	}
	if ( 'item_use' === $event['event'] ) { $allowed = array( 'item_use' ); }
	elseif ( 'game_action' === $event['event'] ) { $allowed = array( 'game_action' ); }
	elseif ( in_array( $event['event'], array( 'narration_choice', 'map_ping', 'map_marker' ), true ) ) { $allowed = array( $event['event'] ); }
	elseif ( 'npc_decision' === $event['event'] && is_int( $event['reaction_total'] ?? null ) && is_bool( $event['success'] ?? null ) ) {
		$allowed = array( 'npc_decision', $event['success'] ? 'npc_success' : 'npc_failure' );
	} else { return new WP_Error( 'invalid_physics_event', __( 'Der Spielereignistyp ist ungültig.', 'ps-pen-paper' ) ); }
	if ( ! in_array( $trigger['event'], $allowed, true ) ) { return false; }
	$entry_tag = $event['entry_tag'] ?? null;
	if ( isset( $trigger['entry_tag'] ) && ( ! is_string( $entry_tag ) || ! wp_is_uuid( $entry_tag ) ) ) {
		return new WP_Error( 'physics_entry_tag_missing', __( 'Für diesen Ereignisauslöser fehlt das Eintrags-Tag.', 'ps-pen-paper' ) );
	}
	if ( isset( $trigger['entry_tag'] ) && $entry_tag !== $trigger['entry_tag'] ) { return false; }
	if ( isset( $trigger['kind'] ) && ( ! is_string( $event['kind'] ?? null ) || $trigger['kind'] !== $event['kind'] ) ) { return false; }
	if ( isset( $trigger['categories'] ) ) {
		if ( ! ps_pen_paper_valid_gallery_tags( $event['categories'] ?? null ) ) {
			return new WP_Error( 'invalid_physics_event', __( 'Die Ereigniskategorien sind ungültig.', 'ps-pen-paper' ) );
		}
		if ( array_diff( $trigger['categories'], $event['categories'] ) ) { return false; }
	}
	$context_tags = $event_tags[ $event['event'] ] ?? array();
	if ( 'npc_decision' === $event['event'] ) {
		$context_tags = array_merge( $context_tags, $event_tags[ $event['success'] ? 'npc_success' : 'npc_failure' ] );
	}
	$available_tags = array_merge( $context_tags, $event['tags'] ?? array() );
	if ( array_diff( $trigger['tags'], $available_tags ) ||
		( ! empty( $trigger['any_tags'] ) && ! array_intersect( $trigger['any_tags'], $available_tags ) ) ||
		( ! empty( $trigger['exclude_tags'] ) && array_intersect( $trigger['exclude_tags'], $available_tags ) ) ) { return false; }
	if ( 'any' === $trigger['operator'] ) { return true; }
	if ( 'item_use' === $event['event'] ) {
		$value = $event['properties'][ $trigger['property'] ] ?? null;
		if ( ! is_string( $value ) || ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) || abs( (int) $value ) > 1000000 ) {
			return new WP_Error( 'physics_trigger_value', __( 'Für den Auslöser fehlt die benötigte ganzzahlige Gegenstandseigenschaft.', 'ps-pen-paper' ) );
		}
		$value = (int) $value;
	} else { $value = $event['reaction_total']; }
	if ( ! is_int( $value ) ) { return new WP_Error( 'invalid_physics_event', __( 'Der Vergleichswert des Ereignisses ist ungültig.', 'ps-pen-paper' ) ); }
	if ( 'eq' === $trigger['operator'] ) { return $value === $trigger['value']; }
	return 'gte' === $trigger['operator'] ? $value >= $trigger['value'] : $value <= $trigger['value'];
}
