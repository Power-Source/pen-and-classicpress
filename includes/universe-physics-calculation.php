<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_universe_physics_calculation_error() {
	return new WP_Error( 'invalid_universe_physics_calculation', __( 'Die Berechnung ist ungültig oder ein benötigter Wert fehlt. Es wurde nichts verändert.', 'ps-pen-paper' ) );
}

function ps_pen_paper_physics_trigger_events() {
	return array(
		'item_use' => __( 'Gegenstand benutzen', 'ps-pen-paper' ),
		'npc_decision' => __( 'NPC-Reaktion', 'ps-pen-paper' ),
		'npc_success' => __( 'NPC-Reaktion erfolgreich', 'ps-pen-paper' ),
		'npc_failure' => __( 'NPC-Reaktion fehlgeschlagen', 'ps-pen-paper' ),
	);
}

function ps_pen_paper_physics_event_tag_defaults() {
	return array(
		'item_use' => array( 'Aktion', 'Benutzen', 'Gegenstand' ),
		'npc_decision' => array( 'Aktion', 'NPC' ),
		'npc_success' => array( 'Aktion', 'NPC', 'Erfolg' ),
		'npc_failure' => array( 'Aktion', 'NPC', 'Misserfolg' ),
	);
}

function ps_pen_paper_valid_physics_event_tags( $tags ) {
	if ( ! is_array( $tags ) || array_keys( ps_pen_paper_physics_event_tag_defaults() ) !== array_keys( $tags ) ) { return false; }
	foreach ( $tags as $list ) {
		if ( ! ps_pen_paper_valid_gallery_tags( $list ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_physics_event_tags( $document ) {
	return $document['physics_event_tags'] ?? ps_pen_paper_physics_event_tag_defaults();
}

function ps_pen_paper_save_physics_event_tags( $universe_id, $tags, $revision ) {
	if ( ! is_int( $universe_id ) || ! is_string( $revision ) || ! ps_pen_paper_valid_physics_event_tags( $tags ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	return ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $tags, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) { return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) ); }
		$after = $before; $after['revision']++; $after['physics_event_tags'] = $tags;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_physics_trigger_defaults() {
	$defaults = array();
	$ids = array( 'item_use' => 'a10a0001-0000-4000-8000-000000000001', 'npc_decision' => 'a10a0001-0000-4000-8000-000000000002',
		'npc_success' => 'a10a0001-0000-4000-8000-000000000003', 'npc_failure' => 'a10a0001-0000-4000-8000-000000000004' );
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
			( 'item_use' === $trigger['event'] ? preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $trigger['kind'] ) :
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
	), true ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	foreach ( $input as $value ) { if ( ! is_string( $value ) ) { return ps_pen_paper_universe_physics_calculation_error(); } }
	if ( ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $input['value'] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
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
	return ps_pen_paper_valid_physics_trigger( $trigger ) ? $trigger : ps_pen_paper_universe_physics_calculation_error();
}

function ps_pen_paper_save_physics_trigger( $universe_id, $id, $trigger, $revision ) {
	if ( ! is_int( $universe_id ) || ! is_string( $id ) || ( '' !== $id && ! wp_is_uuid( $id ) ) ||
		! is_string( $revision ) || ! ps_pen_paper_valid_physics_trigger( $trigger ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	return ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $id, $trigger, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) { return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) ); }
		if ( '' !== $id && ! isset( ps_pen_paper_physics_triggers( $before )[ $id ] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$triggers = $before['physics_triggers'] ?? array();
		$triggers[ '' === $id ? wp_generate_uuid4() : $id ] = $trigger;
		if ( ! ps_pen_paper_valid_physics_triggers( $triggers ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$after = $before; $after['revision']++; $after['physics_triggers'] = $triggers;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_physics_trigger_matches( $formula, $tags, $properties, $reaction_total = null, $success = null ) {
	if ( ! isset( $formula['trigger_definition'] ) ) { return true; }
	$trigger = $formula['trigger_definition']['definition'];
	$event_tags = $formula['trigger_definition']['event_tags'] ?? ps_pen_paper_physics_event_tag_defaults();
	$context_tags = $event_tags[ $trigger['event'] ];
	if ( null !== $success ) { $context_tags = array_merge( $context_tags, $event_tags[ $success ? 'npc_success' : 'npc_failure' ] ); }
	$available_tags = array_merge( $context_tags, $tags );
	if ( array_diff( $trigger['tags'], $available_tags ) ||
		( ! empty( $trigger['any_tags'] ) && ! array_intersect( $trigger['any_tags'], $available_tags ) ) ||
		( ! empty( $trigger['exclude_tags'] ) && array_intersect( $trigger['exclude_tags'], $available_tags ) ) ) { return false; }
	if ( 'any' === $trigger['operator'] ) { return true; }
	if ( 'item_use' === $trigger['event'] ) {
		$value = $properties[ $trigger['property'] ] ?? null;
		if ( ! is_string( $value ) || ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) || abs( (int) $value ) > 1000000 ) {
			return new WP_Error( 'physics_trigger_value', __( 'Für den Auslöser fehlt die benötigte ganzzahlige Gegenstandseigenschaft. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
		}
		$value = (int) $value;
	} else { $value = $reaction_total; }
	if ( ! is_int( $value ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	if ( 'eq' === $trigger['operator'] ) { return $value === $trigger['value']; }
	return 'gte' === $trigger['operator'] ? $value >= $trigger['value'] : $value <= $trigger['value'];
}

function ps_pen_paper_physics_matches_game_event( $event, $formula, $tags, $properties, $reaction_total = null, $success = null, $kind = null, $categories = null, $entry_tag = null ) {
	if ( 'item_use' === $event && null === $reaction_total && null === $success ) {
		$allowed = array( 'item_use' );
	} elseif ( 'npc_decision' === $event && is_int( $reaction_total ) && is_bool( $success ) ) {
		$allowed = array( 'npc_decision', $success ? 'npc_success' : 'npc_failure' );
	} else {
		return ps_pen_paper_universe_physics_calculation_error();
	}
	if ( ! isset( $formula['trigger'] ) ) {
		return 'item_use' === $event && ! isset( $formula['trigger_definition'] );
	}
	if ( ! in_array( $formula['trigger'], $allowed, true ) ) { return false; }
	if ( isset( $formula['trigger_definition'] ) && ( $formula['trigger_definition']['definition']['event'] ?? null ) !== $formula['trigger'] ) {
		return ps_pen_paper_universe_physics_calculation_error();
	}
	if ( isset( $formula['trigger_definition']['definition']['entry_tag'] ) ) {
		if ( ! is_string( $entry_tag ) || ! wp_is_uuid( $entry_tag ) ) {
			return new WP_Error( 'physics_entry_tag_missing', __( 'Dieser ältere Eintrag oder eingefrorene Spielstand hat noch kein Eintrags-Tag. Bitte die Vorlage erneut speichern und den Inhalt neu zuordnen; es wurde nichts verändert.', 'ps-pen-paper' ) );
		}
		if ( $entry_tag !== $formula['trigger_definition']['definition']['entry_tag'] ) { return false; }
	}
	if ( isset( $formula['trigger_definition']['definition']['kind'] ) ) {
		if ( ! is_string( $kind ) || '' === $kind ) { return ps_pen_paper_universe_physics_calculation_error(); }
		if ( $kind !== $formula['trigger_definition']['definition']['kind'] ) { return false; }
	}
	if ( isset( $formula['trigger_definition']['definition']['categories'] ) ) {
		if ( ! ps_pen_paper_valid_gallery_tags( $categories ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		if ( array_diff( $formula['trigger_definition']['definition']['categories'], $categories ) ) { return false; }
	}
	return ps_pen_paper_physics_trigger_matches( $formula, $tags, $properties, $reaction_total, $success );
}

function ps_pen_paper_physics_valid_term_shape( $term ) {
	if ( ! is_array( $term ) || ! isset( $term['operator'], $term['type'], $term['value'] ) ||
		! in_array( $term['operator'], array( 'add', 'subtract', 'multiply', 'divide' ), true ) ||
		! in_array( $term['type'], array( 'constant', 'variable', 'dice', 'actor_field', 'target_field', 'actor_item', 'target_item', 'npc_value', 'used_item' ), true ) ) { return false; }
	$keys = array( 'operator', 'type', 'value' );
	if ( in_array( $term['type'], array( 'actor_item', 'target_item' ), true ) ) { $keys[] = 'slot'; }
	if ( 'divide' === $term['operator'] ) { $keys[] = 'rounding'; }
	return array_keys( $term ) === $keys && ( 'divide' !== $term['operator'] || in_array( $term['rounding'], array( 'down', 'nearest', 'up' ), true ) );
}

function ps_pen_paper_physics_apply_term( $total, $term, $value ) {
	if ( 'divide' === $term['operator'] ) {
		if ( 0 === $value ) { return new WP_Error( 'physics_division_by_zero', __( 'Division durch null ist nicht möglich. Prüfe den Divisor; es wurde nichts verändert.', 'ps-pen-paper' ) ); }
		$result = intdiv( $total, $value );
		$remainder = $total % $value;
		$sign = ( $total < 0 ) !== ( $value < 0 ) ? -1 : 1;
		if ( 0 !== $remainder && ( ( 'down' === $term['rounding'] && $sign < 0 ) ||
			( 'up' === $term['rounding'] && $sign > 0 ) ||
			( 'nearest' === $term['rounding'] && abs( $remainder ) * 2 >= abs( $value ) ) ) ) { $result += $sign; }
		return $result;
	}
	if ( 'multiply' === $term['operator'] ) { return $total * $value; }
	return $total + ( 'add' === $term['operator'] ? $value : -$value );
}

function ps_pen_paper_universe_physics_valid_formula( $formula ) {
	if ( ! is_array( $formula ) ) { return false; }
	$keys = array_keys( $formula );
	if ( array_key_exists( 'category', $formula ) ) { array_pop( $keys ); }
	if ( array_key_exists( 'global', $formula ) ) { array_pop( $keys ); }
	if ( array_key_exists( 'output', $formula ) ) { array_pop( $keys ); }
	if ( array_key_exists( 'editor_comments', $formula ) ) { array_pop( $keys ); }
	if ( array_key_exists( 'description', $formula ) ) { array_pop( $keys ); }
	if ( array_key_exists( 'roll_visibility', $formula ) ) { array_pop( $keys ); }
	if ( array_key_exists( 'trigger_definition', $formula ) ) { array_pop( $keys ); }
	$canonical = $keys;
	foreach ( array( 'trigger_definition', 'roll_visibility', 'description', 'editor_comments', 'output', 'global', 'category' ) as $optional ) {
		if ( array_key_exists( $optional, $formula ) ) { $canonical[] = $optional; }
	}
	if ( ! in_array( $keys, array( array( 'name', 'terms' ), array( 'name', 'terms', 'condition', 'effects' ), array( 'name', 'terms', 'condition', 'effects', 'active' ), array( 'name', 'terms', 'condition', 'effects', 'active', 'trigger' ) ), true ) ||
		array_keys( $formula ) !== $canonical ||
		( array_key_exists( 'category', $formula ) && ( ! is_string( $formula['category'] ) ||
			'' === trim( $formula['category'] ) || strlen( $formula['category'] ) > 80 ||
			sanitize_text_field( $formula['category'] ) !== $formula['category'] ) ) ||
		( array_key_exists( 'global', $formula ) && ( ! is_bool( $formula['global'] ) || ( $formula['global'] && ! empty( $formula['active'] ) ) ) ) ||
		( array_key_exists( 'description', $formula ) && ( ! is_string( $formula['description'] ) ||
			'' === trim( $formula['description'] ) || strlen( $formula['description'] ) > 2000 ||
			sanitize_textarea_field( $formula['description'] ) !== $formula['description'] ) ) ||
		( array_key_exists( 'roll_visibility', $formula ) && ! in_array( $formula['roll_visibility'], array( 'group', 'private', 'gm' ), true ) ) ||
		( array_key_exists( 'trigger_definition', $formula ) && ( ! is_array( $formula['trigger_definition'] ) ||
			! in_array( array_keys( $formula['trigger_definition'] ), array( array( 'id', 'definition' ), array( 'id', 'definition', 'event_tags' ) ), true ) ||
			( array_key_exists( 'event_tags', $formula['trigger_definition'] ) && ! ps_pen_paper_valid_physics_event_tags( $formula['trigger_definition']['event_tags'] ) ) ||
			! is_string( $formula['trigger_definition']['id'] ) ||
			! wp_is_uuid( $formula['trigger_definition']['id'] ) || ! ps_pen_paper_valid_physics_trigger( $formula['trigger_definition']['definition'] ) ||
			( $formula['trigger'] ?? null ) !== $formula['trigger_definition']['definition']['event'] ) ) ||
		! is_string( $formula['name'] ) || '' === trim( $formula['name'] ) || strlen( $formula['name'] ) > 200 ||
		sanitize_text_field( $formula['name'] ) !== $formula['name'] ||
		! is_array( $formula['terms'] ) || ! $formula['terms'] ||
		array_values( $formula['terms'] ) !== $formula['terms'] ) { return false; }
	if ( array_key_exists( 'output', $formula ) ) {
		$output = $formula['output'];
		if ( ! is_array( $output ) || array( 'visibility', 'text' ) !== array_keys( $output ) ||
			( isset( $formula['effects'] ) && ! is_array( $formula['effects'] ) ) ||
			! in_array( $output['visibility'], array( 'group', 'actor', 'target', 'gm' ), true ) ||
			! is_string( $output['text'] ) || '' === trim( $output['text'] ) || strlen( $output['text'] ) > 2000 ||
			wp_check_invalid_utf8( $output['text'] ) !== $output['text'] || false !== strpos( $output['text'], "\0" ) ||
			false !== strpos( $output['text'], "\r" ) ) { return false; }
		$available = ps_pen_paper_physics_output_placeholders( $formula );
		$remaining = preg_replace_callback( '/\{([a-z0-9_]+)\}/', static function ( $match ) use ( $available ) {
			return in_array( $match[1], $available, true ) ? '' : $match[0];
		}, $output['text'] );
		if ( false !== strpbrk( $remaining, '{}' ) ) { return false; }
	}
	if ( array_key_exists( 'editor_comments', $formula ) ) {
		$comments = $formula['editor_comments'];
		if ( ! is_array( $comments ) || array( 'terms', 'effects' ) !== array_keys( $comments ) ||
			! is_array( $comments['terms'] ) || ! is_array( $comments['effects'] ) ||
			array_values( $comments['terms'] ) !== $comments['terms'] || array_values( $comments['effects'] ) !== $comments['effects'] ||
			count( $comments['terms'] ) !== count( $formula['terms'] ) ||
			( isset( $formula['effects'] ) && ! is_array( $formula['effects'] ) ) ||
			count( $comments['effects'] ) !== count( $formula['effects'] ?? array() ) ) { return false; }
		foreach ( array_merge( $comments['terms'], $comments['effects'] ) as $comment ) {
			if ( ! is_string( $comment ) || strlen( $comment ) > 2000 ||
				wp_check_invalid_utf8( $comment ) !== $comment || false !== strpos( $comment, "\0" ) ) { return false; }
		}
	}
	$dice_count = 0;
	foreach ( $formula['terms'] as $term ) {
		if ( ! ps_pen_paper_physics_valid_term_shape( $term ) ) { return false; }
		if ( 'constant' === $term['type'] ) {
			if ( ! is_int( $term['value'] ) || abs( $term['value'] ) > 1000000 ) { return false; }
		} elseif ( in_array( $term['type'], array( 'variable', 'actor_item', 'target_item', 'npc_value', 'used_item' ), true ) ) {
			if ( ! is_string( $term['value'] ) || '' === trim( $term['value'] ) || strlen( $term['value'] ) > 200 ||
				sanitize_text_field( $term['value'] ) !== $term['value'] ) { return false; }
			if ( in_array( $term['type'], array( 'actor_item', 'target_item' ), true ) && ( ! is_string( $term['slot'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $term['slot'] ) ) ) { return false; }
		} elseif ( in_array( $term['type'], array( 'actor_field', 'target_field' ), true ) ) {
			if ( ! is_string( $term['value'] ) || ! wp_is_uuid( $term['value'] ) ) { return false; }
		} else {
			$dice = ps_pen_paper_parse_dice( $term['value'], array( '4', '6', '8', '10', '12', '20', '100' ) );
			if ( is_wp_error( $dice ) ) { return false; }
			foreach ( $dice['groups'] as $group ) { $dice_count += $group['count']; }
			if ( $dice_count > 100 ) { return false; }
		}
	}
	if ( array_key_exists( 'effects', $formula ) ) {
		if ( ! is_array( $formula['condition'] ) || array( 'operator', 'value' ) !== array_keys( $formula['condition'] ) ||
			! in_array( $formula['condition']['operator'], array( 'always', 'gte', 'lte' ), true ) ||
			! is_int( $formula['condition']['value'] ) || abs( $formula['condition']['value'] ) > 1000000 ||
			( 'always' === $formula['condition']['operator'] && 0 !== $formula['condition']['value'] ) ||
			! is_array( $formula['effects'] ) || ! $formula['effects'] ||
			array_values( $formula['effects'] ) !== $formula['effects'] ) { return false; }
		foreach ( $formula['effects'] as $effect ) {
			if ( ! is_array( $effect ) ) { return false; }
			$effect_keys = array_keys( $effect );
			if ( array_key_exists( 'bounds', $effect ) ) {
				if ( 'bounds' !== array_pop( $effect_keys ) ) { return false; }
			}
			if ( ! in_array( $effect_keys, array(
				array( 'role', 'field', 'operator' ), array( 'role', 'field', 'operator', 'source', 'amount' ),
				array( 'role', 'field', 'operator', 'basis', 'rounding' ), array( 'role', 'field', 'operator', 'source', 'amount', 'basis', 'rounding' ),
			), true ) ||
				( array_key_exists( 'bounds', $effect ) && ( ! is_array( $effect['bounds'] ) || array( 'min', 'max' ) !== array_keys( $effect['bounds'] ) ||
					( null === $effect['bounds']['min'] && null === $effect['bounds']['max'] ) ||
					( null !== $effect['bounds']['min'] && ( ! is_int( $effect['bounds']['min'] ) || abs( $effect['bounds']['min'] ) > 1000000 ) ) ||
					( null !== $effect['bounds']['max'] && ( ! is_int( $effect['bounds']['max'] ) || abs( $effect['bounds']['max'] ) > 1000000 ) ) ||
					( null !== $effect['bounds']['min'] && null !== $effect['bounds']['max'] && $effect['bounds']['min'] > $effect['bounds']['max'] ) ) ) ||
				! in_array( $effect['role'], array( 'actor', 'target' ), true ) ||
				! is_string( $effect['field'] ) || ! wp_is_uuid( $effect['field'] ) ||
				! in_array( $effect['operator'], array( 'add', 'subtract', 'percent_add', 'percent_subtract' ), true ) ||
				( in_array( $effect['operator'], array( 'percent_add', 'percent_subtract' ), true ) !== array_key_exists( 'basis', $effect ) ) ||
				( array_key_exists( 'basis', $effect ) && ( ! in_array( $effect['basis'], array( 'current', 'maximum' ), true ) ||
					! in_array( $effect['rounding'], array( 'down', 'nearest', 'up' ), true ) ) ) ||
				( array_key_exists( 'source', $effect ) && ( 'constant' !== $effect['source'] || ! is_int( $effect['amount'] ) || abs( $effect['amount'] ) > 1000000 ) ) ) { return false; }
		}
	}
	if ( array_key_exists( 'active', $formula ) && ! is_bool( $formula['active'] ) ) { return false; }
	if ( array_key_exists( 'trigger', $formula ) && ! in_array( $formula['trigger'], array( 'item_use', 'npc_decision', 'npc_success', 'npc_failure' ), true ) ) { return false; }
	return true;
}

function ps_pen_paper_universe_physics_valid_formulas( $formulas ) {
	if ( ! is_array( $formulas ) ) { return false; }
	foreach ( $formulas as $id => $formula ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! ps_pen_paper_universe_physics_valid_formula( $formula ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_physics_output_placeholders( $formula ) {
	$names = array( 'regel', 'ergebnis' );
	foreach ( $formula['terms'] as $index => $term ) { $names[] = 'schritt_' . ( $index + 1 ); }
	foreach ( $formula['effects'] ?? array() as $index => $effect ) {
		foreach ( array( 'vorher', 'nachher', 'aenderung' ) as $part ) { $names[] = 'wirkung_' . ( $index + 1 ) . '_' . $part; }
	}
	return $names;
}

function ps_pen_paper_universe_physics_prepare_formula( $input ) {
	if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'name', 'description', 'terms', 'condition', 'effects', 'status', 'trigger', 'roll_visibility', 'output_text', 'output_visibility', 'global', 'category' ) ) ||
		! isset( $input['name'], $input['terms'] ) || ! is_string( $input['name'] ) || ! is_array( $input['terms'] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	$formula = array( 'name' => sanitize_text_field( $input['name'] ), 'terms' => array() );
	$comments = array( 'terms' => array(), 'effects' => array() );
	foreach ( $input['terms'] as $index => $row ) {
		if ( ! is_array( $row ) || array_diff( array_keys( $row ), array( 'operator', 'type', 'value', 'reference', 'slot', 'rounding', 'comment' ) ) ||
			! isset( $row['operator'], $row['type'], $row['value'] ) || ! is_string( $row['value'] ) ) {
			return ps_pen_paper_universe_physics_calculation_error();
		}
		$comment = $row['comment'] ?? '';
		if ( ! is_string( $comment ) || strlen( $comment ) > 2000 ||
			wp_check_invalid_utf8( $comment ) !== $comment || false !== strpos( $comment, "\0" ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$value = in_array( $row['type'], array( 'actor_field', 'target_field' ), true ) ? ( $row['reference'] ?? '' ) : trim( $row['value'] );
		if ( ! is_string( $value ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		if ( '' === $value ) {
			if ( '' !== $comment ) { return new WP_Error( 'physics_comment_without_term', __( 'Ein Kommentar benötigt einen ausgefüllten Rechenschritt.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[terms][' . $index . '][comment]' ) ); }
			if ( in_array( $row['type'], array( 'actor_field', 'target_field', 'actor_item', 'target_item', 'npc_value', 'used_item' ), true ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
			continue;
		}
		if ( 'constant' === $row['type'] ) {
			if ( ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
			$value = (int) $value;
			if ( 'divide' === $row['operator'] && 0 === $value ) {
				return new WP_Error( 'physics_division_by_zero', __( 'Division durch null ist nicht möglich. Trage einen anderen Divisor ein.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[terms][' . $index . '][value]' ) );
			}
		}
		$term = array( 'operator' => $row['operator'], 'type' => $row['type'], 'value' => $value );
		if ( in_array( $row['type'], array( 'actor_item', 'target_item' ), true ) ) { $term['slot'] = $row['slot'] ?? ''; }
		if ( 'divide' === $row['operator'] ) { $term['rounding'] = $row['rounding'] ?? null; }
		$formula['terms'][] = $term;
		$comments['terms'][] = $comment;
	}
	if ( array_key_exists( 'effects', $input ) || array_key_exists( 'condition', $input ) ) {
		if ( ! isset( $input['effects'], $input['condition'] ) || ! is_array( $input['effects'] ) ||
			! is_array( $input['condition'] ) || array( 'operator', 'value' ) !== array_keys( $input['condition'] ) ||
			! is_string( $input['condition']['value'] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$effects = array();
		foreach ( $input['effects'] as $index => $effect ) {
			if ( ! is_array( $effect ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
			$comment = $effect['comment'] ?? '';
			if ( ! is_string( $comment ) || strlen( $comment ) > 2000 ||
				wp_check_invalid_utf8( $comment ) !== $comment || false !== strpos( $comment, "\0" ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
			unset( $effect['comment'] );
			$minimum = array_key_exists( 'minimum', $effect ) ? $effect['minimum'] : '';
			$maximum = array_key_exists( 'maximum', $effect ) ? $effect['maximum'] : '';
			if ( ! is_string( $minimum ) || ! is_string( $maximum ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
			unset( $effect['minimum'], $effect['maximum'] );
			foreach ( array( $minimum, $maximum ) as $bound ) {
				if ( '' !== $bound && ( ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $bound ) || abs( (int) $bound ) > 1000000 ) ) {
					return new WP_Error( 'physics_bound_invalid', __( 'Grenzen müssen ganze Zahlen zwischen −1000000 und 1000000 sein.', 'ps-pen-paper' ) );
				}
			}
			if ( '' !== $minimum && '' !== $maximum && (int) $minimum > (int) $maximum ) {
				return new WP_Error( 'physics_bounds_reversed', __( 'Die Untergrenze darf nicht größer als die Obergrenze sein.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[effects][' . $index . '][minimum]' ) );
			}
			if ( ! in_array( array_keys( $effect ), array(
				array( 'role', 'field', 'operator' ), array( 'role', 'field', 'operator', 'source', 'amount' ),
				array( 'role', 'field', 'operator', 'source', 'amount', 'basis', 'rounding' ),
			), true ) ||
				! is_string( $effect['field'] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
			if ( '' === $effect['field'] ) {
				if ( '' !== $comment ) { return new WP_Error( 'physics_comment_without_effect', __( 'Ein Kommentar benötigt eine ausgefüllte Wirkung.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[effects][' . $index . '][comment]' ) ); }
				if ( '' !== $minimum || '' !== $maximum ) { return new WP_Error( 'physics_bound_without_effect', __( 'Eine Grenze benötigt ein ausgewähltes Wirkungsfeld.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[effects][' . $index . '][field]' ) ); }
				continue;
			}
			if ( isset( $effect['basis'], $effect['rounding'] ) && ! in_array( $effect['operator'], array( 'percent_add', 'percent_subtract' ), true ) ) {
				unset( $effect['basis'], $effect['rounding'] );
			}
			if ( isset( $effect['source'] ) ) {
				if ( ! in_array( $effect['source'], array( 'result', 'constant' ), true ) || ! is_string( $effect['amount'] ) ||
					! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $effect['amount'] ) || abs( (int) $effect['amount'] ) > 1000000 ) {
					return ps_pen_paper_universe_physics_calculation_error();
				}
				if ( 'result' === $effect['source'] ) { unset( $effect['source'], $effect['amount'] ); }
				else { $effect['amount'] = (int) $effect['amount']; }
			}
			if ( '' !== $minimum || '' !== $maximum ) {
				$effect['bounds'] = array( 'min' => '' === $minimum ? null : (int) $minimum, 'max' => '' === $maximum ? null : (int) $maximum );
			}
			$effects[] = $effect;
			$comments['effects'][] = $comment;
		}
		$condition = $input['condition'];
		if ( 'always' === $condition['operator'] ) { $condition['value'] = 0; }
		elseif ( preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $condition['value'] ) ) { $condition['value'] = (int) $condition['value']; }
		else { return ps_pen_paper_universe_physics_calculation_error(); }
		if ( $effects ) { $formula['condition'] = $condition; $formula['effects'] = $effects; }
		elseif ( 'always' !== $condition['operator'] ) { return ps_pen_paper_universe_physics_calculation_error(); }
	}
	if ( isset( $input['status'] ) ) {
		if ( ! in_array( $input['status'], array( 'draft', 'active' ), true ) || ( 'active' === $input['status'] && ! isset( $formula['effects'] ) ) ) {
			return ps_pen_paper_universe_physics_calculation_error();
		}
		if ( isset( $formula['effects'] ) ) { $formula['active'] = 'active' === $input['status']; }
	}
	if ( isset( $input['trigger'] ) && '' !== $input['trigger'] ) {
		if ( ! is_string( $input['trigger'] ) || ! isset( $formula['active'] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$formula['trigger'] = $input['trigger'];
	}
	if ( isset( $input['roll_visibility'] ) && 'legacy' !== $input['roll_visibility'] ) { $formula['roll_visibility'] = $input['roll_visibility']; }
	if ( array_key_exists( 'description', $input ) ) {
		if ( ! is_string( $input['description'] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$formula['description'] = trim( sanitize_textarea_field( $input['description'] ) );
	}
	if ( array_filter( array_merge( $comments['terms'], $comments['effects'] ), 'strlen' ) ) { $formula['editor_comments'] = $comments; }
	if ( isset( $input['output_text'] ) ) {
		if ( ! is_string( $input['output_text'] ) || ! isset( $input['output_visibility'] ) || ! is_string( $input['output_visibility'] ) ) {
			return ps_pen_paper_universe_physics_calculation_error();
		}
		if ( '' !== trim( $input['output_text'] ) ) {
			$formula['output'] = array( 'visibility' => $input['output_visibility'], 'text' => $input['output_text'] );
			if ( ! ps_pen_paper_universe_physics_valid_formula( $formula ) ) {
				return new WP_Error( 'physics_output_invalid', __( 'Der Ausgabetext enthält einen unbekannten Platzhalter oder eine ungültige Sichtbarkeit. Bitte prüfe die verfügbaren Platzhalter.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[output_text]' ) );
			}
		}
	}
	if ( array_key_exists( 'global', $input ) ) {
		if ( ! is_string( $input['global'] ) || ! in_array( $input['global'], array( '', 'yes', 'no' ), true ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		if ( '' !== $input['global'] ) {
			$formula['global'] = 'yes' === $input['global'];
			if ( $formula['global'] && ! empty( $formula['active'] ) ) {
				return new WP_Error( 'physics_global_unavailable', __( 'Globale Ausführung und Priorität sind noch nicht angeschlossen. Speichere diese Regel zunächst als Entwurf.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[status]' ) );
			}
		}
	}
	if ( array_key_exists( 'category', $input ) ) {
		if ( ! is_string( $input['category'] ) || strlen( $input['category'] ) > 80 ) {
			return new WP_Error( 'physics_category_invalid', __( 'Die Regelkategorie darf höchstens 80 Bytes enthalten.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[category]' ) );
		}
		$category = trim( sanitize_text_field( $input['category'] ) );
		if ( '' !== $category ) { $formula['category'] = $category; }
	}
	return ps_pen_paper_universe_physics_valid_formula( $formula ) ? $formula : ps_pen_paper_universe_physics_calculation_error();
}

function ps_pen_paper_universe_physics_field_key( $term ) {
	return $term['type'] . ':' . ( isset( $term['slot'] ) ? $term['slot'] . ':' : '' ) . $term['value'];
}

function ps_pen_paper_physics_scope( $universe, $campaign = null ) {
	if ( ! ps_pen_paper_can_manage_universe( $universe ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	if ( null === $campaign ) { return $universe; }
	if ( ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	$universe_rules = ps_pen_paper_get_rules( $universe->ID );
	if ( is_wp_error( $link ) || $link['universe_id'] !== (int) $universe->ID || ! is_array( $rules ) || ! is_array( $universe_rules ) ||
		! isset( $rules['fields'], $universe_rules['fields'] ) || ! is_array( $rules['fields'] ) || ! is_array( $universe_rules['fields'] ) ||
		ps_pen_paper_character_schema( $rules ) !== ps_pen_paper_character_schema( $universe_rules ) ) {
		return new WP_Error( 'physics_campaign_rules', __( 'Die Kampagne muss mit diesem Universum verbunden sein und dieselben Charakterfelder verwenden. Es wurde nichts verändert.', 'ps-pen-paper' ) );
	}
	return $campaign;
}

function ps_pen_paper_universe_physics_resolve_fields( $universe, $terms, $participants, $campaign = null ) {
	$scope = ps_pen_paper_physics_scope( $universe, $campaign );
	if ( is_wp_error( $scope ) ) { return $scope; }
	return ps_pen_paper_physics_resolve_fields_in_scope( $universe, $scope, $terms, $participants );
}

// Internal only: the caller must authorize the scope and participants.
function ps_pen_paper_physics_resolve_fields_in_scope( $universe, $scope, $terms, $participants ) {
	if ( ! is_array( $participants ) ||
		! ps_pen_paper_universe_physics_valid_formula( array( 'name' => 'preview', 'terms' => $terms ) ) ) {
		return ps_pen_paper_universe_physics_calculation_error();
	}
	$rules = ps_pen_paper_get_rules( $scope->ID );
	if ( ! is_array( $rules ) || ! isset( $rules['fields'] ) || ! is_array( $rules['fields'] ) ) {
		return ps_pen_paper_universe_physics_calculation_error();
	}
	$fields = array_column( $rules['fields'], null, 'id' ); $states = array(); $values = array(); $npc_values = null;
	foreach ( $terms as $term ) {
		if ( ! is_array( $term ) || ! isset( $term['type'], $term['value'] ) ||
			! in_array( $term['type'], array( 'actor_field', 'target_field', 'actor_item', 'target_item', 'npc_value' ), true ) ) { continue; }
		if ( 'npc_value' === $term['type'] ) {
			$npc_id = $participants['npc'] ?? 0;
			if ( ! is_int( $npc_id ) || $npc_id < 1 ) { return ps_pen_paper_universe_physics_calculation_error(); }
			if ( null === $npc_values ) {
				$npc = ps_pen_paper_get_npc( $universe, $npc_id );
				if ( is_wp_error( $npc ) ) { return $npc; }
				if ( 'template' !== $npc['status'] ) { return ps_pen_paper_universe_physics_calculation_error(); }
				$npc_values = ps_pen_paper_npc_effective_values( $npc['npc'] );
				if ( is_wp_error( $npc_values ) ) { return $npc_values; }
			}
			$by_label = array_column( $npc_values, 'value', 'label' );
			if ( ! array_key_exists( $term['value'], $by_label ) || ! is_int( $by_label[ $term['value'] ] ) ) {
				return new WP_Error( 'physics_npc_source_missing', __( 'Der gewählte Bestiariumseintrag enthält diesen Zahlenwert nicht. Es wurde kein Ersatzwert verwendet.', 'ps-pen-paper' ) );
			}
			$values[ ps_pen_paper_universe_physics_field_key( $term ) ] = $by_label[ $term['value'] ];
			continue;
		}
		$is_item = in_array( $term['type'], array( 'actor_item', 'target_item' ), true );
		$field = $is_item ? null : ( $fields[ $term['value'] ] ?? null );
		$role = in_array( $term['type'], array( 'actor_field', 'actor_item' ), true ) ? 'actor' : 'target';
		$character_id = $participants[ $role ] ?? 0;
		if ( ( ! $is_item && ( ! $field || ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ) ) ||
			! is_int( $character_id ) || $character_id < 1 ) {
			return new WP_Error( 'physics_source_missing', __( 'Ein Charakterfeld oder eine gewählte Figur ist nicht mehr verfügbar. Bitte prüfe die Formel und Auswahl.', 'ps-pen-paper' ) );
		}
		if ( ! isset( $states[ $character_id ] ) ) {
			$character = ps_pen_paper_get_character( $scope, $character_id );
			if ( ! $character ) { return new WP_Error( 'physics_source_missing', __( 'Eine gewählte Figur gehört nicht zum gewählten Spielbereich oder ist nicht verfügbar.', 'ps-pen-paper' ) ); }
			$states[ $character_id ] = ps_pen_paper_character_state( $scope, $character );
			if ( is_wp_error( $states[ $character_id ] ) ) { return $states[ $character_id ]; }
			if ( ! $states[ $character_id ]['active'] ) { return ps_pen_paper_universe_physics_calculation_error(); }
		}
		if ( $is_item ) {
			$available = ps_pen_paper_require_community();
			if ( is_wp_error( $available ) ) { return $available; }
			$gear = ps_pen_paper_gear_state( $character_id );
			if ( is_wp_error( $gear ) ) { return $gear; }
			$instance = $gear['active']['slots'][ $term['slot'] ] ?? null;
			$value = $instance ? ( $gear['active']['items'][ $instance ]['item']['properties'][ $term['value'] ] ?? null ) : null;
			if ( ! is_string( $value ) || ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) ) {
				return new WP_Error( 'physics_item_source_missing', __( 'Der gewählte Ausrüstungsslot enthält keinen Gegenstand mit der angegebenen ganzzahligen Eigenschaft. Es wurde kein Ersatzwert verwendet.', 'ps-pen-paper' ) );
			}
			$value = (int) $value;
		} else {
			$value = $states[ $character_id ]['active']['values'][ $term['value'] ] ?? null;
			if ( 'resource' === $field['type'] ) { $value = is_array( $value ) ? ( $value['current'] ?? null ) : null; }
		}
		if ( ! is_int( $value ) || abs( $value ) > 1000000 ) {
			return new WP_Error( 'physics_source_missing', __( 'Der freigegebene Charakterwert ist nicht verfügbar. Es wurde kein Ersatzwert verwendet.', 'ps-pen-paper' ) );
		}
		$values[ ps_pen_paper_universe_physics_field_key( $term ) ] = $value;
	}
	return $values;
}

function ps_pen_paper_save_universe_physics_formula( $universe_id, $formula_id, $formula, $revision ) {
	if ( ! is_int( $universe_id ) || ! is_string( $formula_id ) || ( '' !== $formula_id && ! wp_is_uuid( $formula_id ) ) ||
		! is_string( $revision ) || ! ps_pen_paper_universe_physics_valid_formula( $formula ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return ps_pen_paper_universe_physics_calculation_error();
	}
	return ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $formula_id, $formula, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		if ( isset( $formula['trigger_definition'] ) ) {
			$selected = $formula['trigger_definition'];
			$previous = $before['physics_formulas'][ $formula_id ]['trigger_definition'] ?? null;
			$available = ps_pen_paper_physics_triggers( $before )[ $selected['id'] ] ?? null;
			$available_tags = ps_pen_paper_physics_event_tags( $before );
			if ( $selected !== $previous && ( $selected['definition'] !== $available ||
				( $selected['event_tags'] ?? ps_pen_paper_physics_event_tag_defaults() ) !== $available_tags ) ) {
				return new WP_Error( 'conflict', __( 'Der Auslöser wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
			}
		}
		$rules = ps_pen_paper_get_rules( $universe_id );
		if ( ! is_array( $rules ) || ! isset( $rules['fields'] ) || ! is_array( $rules['fields'] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$fields = array_column( $rules['fields'], null, 'id' );
		$schema = ps_pen_paper_equipment_schema( ps_pen_paper_get_universe( $universe_id ) );
		foreach ( $formula['terms'] as $term ) {
			if ( in_array( $term['type'], array( 'actor_field', 'target_field' ), true ) &&
				( ! isset( $fields[ $term['value'] ] ) || ! in_array( $fields[ $term['value'] ]['type'], array( 'number', 'attribute', 'resource' ), true ) ) ) {
				return new WP_Error( 'physics_field_missing', __( 'Ein gewähltes Charakterfeld ist nicht mehr verfügbar. Bitte prüfe die Formel.', 'ps-pen-paper' ) );
			}
			if ( in_array( $term['type'], array( 'actor_item', 'target_item' ), true ) &&
				( is_wp_error( $schema ) || ! isset( $schema['slots'][ $term['slot'] ] ) ) ) {
				return new WP_Error( 'physics_slot_missing', __( 'Ein gewählter Ausrüstungsslot ist nicht mehr verfügbar. Bitte prüfe die Formel.', 'ps-pen-paper' ) );
			}
		}
		foreach ( $formula['effects'] ?? array() as $effect ) {
			if ( ! isset( $fields[ $effect['field'] ] ) || ! in_array( $fields[ $effect['field'] ]['type'], array( 'number', 'attribute', 'resource' ), true ) ) {
				return new WP_Error( 'physics_field_missing', __( 'Ein gewähltes Wirkungsfeld ist nicht mehr verfügbar. Bitte prüfe die Formel.', 'ps-pen-paper' ) );
			}
			$field = $fields[ $effect['field'] ];
			$min = $effect['bounds']['min'] ?? null;
			$max = $effect['bounds']['max'] ?? null;
			if ( null !== $min && $min > $field['max'] ) {
				return new WP_Error( 'physics_bounds_conflict', sprintf(
					__( 'Kritischer Konflikt: Die Untergrenze der Wirkung auf „%1$s“ liegt über der Feldobergrenze %2$d. Setze die Untergrenze höchstens auf %2$d oder ändere die Feldgrenze.', 'ps-pen-paper' ),
					$field['label'], $field['max']
				) );
			}
			if ( null !== $max && $max < $field['min'] ) {
				return new WP_Error( 'physics_bounds_conflict', sprintf(
					__( 'Kritischer Konflikt: Die Obergrenze der Wirkung auf „%1$s“ liegt unter der Felduntergrenze %2$d. Setze die Obergrenze mindestens auf %2$d oder ändere die Feldgrenze.', 'ps-pen-paper' ),
					$field['label'], $field['min']
				) );
			}
		}
		if ( ! empty( $formula['active'] ) && isset( $formula['trigger'] ) ) {
			if ( 'target' === ( $formula['output']['visibility'] ?? null ) ) {
				return new WP_Error( 'physics_output_target_unavailable', __( 'Automatische Auslöser stellen derzeit keine betroffene Figur für die Nachricht bereit. Wähle eine andere Sichtbarkeit oder speichere die Regel als Entwurf.', 'ps-pen-paper' ) );
			}
			$binding = array( 'formula_id' => '' === $formula_id ? wp_generate_uuid4() : $formula_id, 'formula' => $formula );
			if ( 'item_use' === $formula['trigger'] ) { $valid = ps_pen_paper_valid_item_physics( $binding ); }
			else {
				$npc_terms = array_values( array_filter( $formula['terms'], static function ( $term ) { return 'npc_value' === $term['type']; } ) );
				$binding['npc_revision'] = 1; $binding['when'] = substr( $formula['trigger'], 4 );
				$valid = ps_pen_paper_valid_reaction_physics( $binding, array( 'value' => $npc_terms ? array( 'label' => $npc_terms[0]['value'] ) : null ) );
			}
			if ( ! $valid ) {
				return new WP_Error( 'physics_trigger_incompatible', __( 'Der gewählte Auslöser unterstützt nur die ausführende Figur und ihre Ausrüstung; bei NPC-Reaktionen zusätzlich genau einen benannten NPC-Wert. Prüfe Quellen und Wirkungsziele oder speichere die Regel als Entwurf.', 'ps-pen-paper' ) );
			}
		}
		$formulas = $before['physics_formulas'] ?? array();
		if ( '' !== $formula_id && ! isset( $formulas[ $formula_id ] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$formulas[ '' === $formula_id ? wp_generate_uuid4() : $formula_id ] = $formula;
		if ( ! ps_pen_paper_universe_physics_valid_formulas( $formulas ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$after = $before; $after['revision']++; $after['physics_formulas'] = $formulas;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_universe_physics_preview_effects( $universe, $formula, $participants, $total, $campaign = null ) {
	$scope = ps_pen_paper_physics_scope( $universe, $campaign );
	if ( is_wp_error( $scope ) ) { return $scope; }
	return ps_pen_paper_physics_simulate_effects( $scope, $formula, $participants, $total );
}

function ps_pen_paper_physics_effect_after( $effect, $before, $total, $basis = null ) {
	$amount = $effect['amount'] ?? $total;
	if ( in_array( $effect['operator'], array( 'percent_add', 'percent_subtract' ), true ) ) {
		if ( ! is_int( $basis ) || ( 0 !== $amount && abs( $basis ) > intdiv( PHP_INT_MAX, abs( $amount ) ) ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$numerator = $basis * $amount * ( 'percent_add' === $effect['operator'] ? 1 : -1 );
		$delta = intdiv( $numerator, 100 );
		$remainder = $numerator % 100;
		if ( 'down' === $effect['rounding'] && $remainder < 0 ) { $delta--; }
		elseif ( 'up' === $effect['rounding'] && $remainder > 0 ) { $delta++; }
		elseif ( 'nearest' === $effect['rounding'] && abs( $remainder ) >= 50 ) { $delta += $numerator < 0 ? -1 : 1; }
		$after = $before + $delta;
	} else {
		$after = $before + ( 'add' === $effect['operator'] ? $amount : -$amount );
	}
	if ( isset( $effect['bounds']['min'] ) ) { $after = max( $after, $effect['bounds']['min'] ); }
	if ( isset( $effect['bounds']['max'] ) ) { $after = min( $after, $effect['bounds']['max'] ); }
	return $after;
}

// Internal only: the caller must authorize the scope and participants.
function ps_pen_paper_physics_simulate_effects( $scope, $formula, $participants, $total ) {
	if ( ! ps_pen_paper_universe_physics_valid_formula( $formula ) ||
		! is_array( $participants ) || ! is_int( $total ) || abs( $total ) > 1000000 ) { return ps_pen_paper_universe_physics_calculation_error(); }
	if ( ! isset( $formula['effects'] ) ) { return null; }
	$condition = $formula['condition'];
	$met = 'always' === $condition['operator'] || ( 'gte' === $condition['operator'] && $total >= $condition['value'] ) ||
		( 'lte' === $condition['operator'] && $total <= $condition['value'] );
	$rules = ps_pen_paper_get_rules( $scope->ID );
	if ( ! is_array( $rules ) || ! isset( $rules['fields'] ) || ! is_array( $rules['fields'] ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	$fields = array_column( $rules['fields'], null, 'id' ); $states = array(); $steps = array();
	foreach ( $formula['effects'] as $effect ) {
		$field = $fields[ $effect['field'] ] ?? null;
		$id = $participants[ $effect['role'] ] ?? 0;
		if ( ! $field || ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ||
			! is_int( $id ) || $id < 1 ) { return ps_pen_paper_universe_physics_calculation_error(); }
		if ( ! isset( $states[ $id ] ) ) {
			$character = ps_pen_paper_get_character( $scope, $id );
			if ( ! $character ) { return ps_pen_paper_universe_physics_calculation_error(); }
			$state = ps_pen_paper_character_state( $scope, $character, false );
			if ( is_wp_error( $state ) ) { return $state; }
			if ( ! $state['active'] ) { return ps_pen_paper_universe_physics_calculation_error(); }
			$states[ $id ] = $state['active'];
		}
		if ( ! $met ) { continue; }
		$value = $states[ $id ]['values'][ $effect['field'] ] ?? null;
		$before = 'resource' === $field['type'] && is_array( $value ) ? ( $value['current'] ?? null ) : $value;
		if ( ! is_int( $before ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$maximum = 'resource' === $field['type'] ? ( $value['maximum'] ?? null ) : $field['max'];
		if ( ! is_int( $maximum ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$basis = isset( $effect['basis'] ) ? ( 'current' === $effect['basis'] ? $before : $maximum ) : null;
		$after = ps_pen_paper_physics_effect_after( $effect, $before, $total, $basis );
		if ( is_wp_error( $after ) ) { return $after; }
		if ( ! is_int( $maximum ) || $after < $field['min'] || $after > $maximum ) {
			return new WP_Error( 'physics_effect_out_of_bounds', __( 'Eine vorgeschlagene Wirkung überschreitet die Grenzen des Charakterfelds. Es wurde nichts verändert.', 'ps-pen-paper' ) );
		}
		if ( 'resource' === $field['type'] ) { $states[ $id ]['values'][ $effect['field'] ]['current'] = $after; }
		else { $states[ $id ]['values'][ $effect['field'] ] = $after; }
		$step = array( 'role' => $effect['role'], 'field_id' => $effect['field'], 'name' => $states[ $id ]['name'], 'field' => $field['label'], 'before' => $before, 'after' => $after );
		if ( null !== $basis ) { $step['basis_value'] = $basis; }
		$steps[] = $step;
	}
	foreach ( $states as $id => $state ) {
		$validated = ps_pen_paper_context_snapshot( $state, $rules );
		if ( is_wp_error( $validated ) ) { return $validated; }
		if ( $validated !== $state ) {
			return new WP_Error( 'physics_derived_change', __( 'Die Wirkungen würden weitere Werte verändern, etwa die Stufe. Diese Vorschau unterstützt solche Folgewirkungen noch nicht.', 'ps-pen-paper' ) );
		}
		if ( $met ) {
			$gear = ps_pen_paper_check_character_gear( $scope, ps_pen_paper_get_character( $scope, $id ), $state, 'pspp_campaign' === $scope->post_type );
			if ( is_wp_error( $gear ) ) { return $gear; }
		}
	}
	return array( 'met' => $met, 'steps' => $steps, 'states' => $states );
}

/**
 * Evaluate a sequence of typed terms without changing game state.
 *
 * Variables must already have been resolved by the caller from an authorized,
 * consistent snapshot. The returned dice rolls and steps are the actual result,
 * not instructions to roll again.
 */
function ps_pen_paper_universe_physics_calculate( $terms, $variables, $allowed_dice, $field_values = array() ) {
	if ( ! is_array( $terms ) || ! $terms || array_values( $terms ) !== $terms ||
		! is_array( $variables ) || ! is_array( $allowed_dice ) || ! is_array( $field_values ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	$prepared = array(); $dice_count = 0;
	foreach ( $terms as $term ) {
		if ( ! ps_pen_paper_physics_valid_term_shape( $term ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		if ( 'constant' === $term['type'] ) {
			if ( ! is_int( $term['value'] ) || abs( $term['value'] ) > 1000000 ) { return ps_pen_paper_universe_physics_calculation_error(); }
			$operand = $term['value'];
		} elseif ( in_array( $term['type'], array( 'variable', 'actor_field', 'target_field', 'actor_item', 'target_item', 'npc_value', 'used_item' ), true ) ) {
			if ( ! is_string( $term['value'] ) || '' === $term['value'] || strlen( $term['value'] ) > 200 ||
				( in_array( $term['type'], array( 'actor_field', 'target_field' ), true ) && ! wp_is_uuid( $term['value'] ) ) ||
				( isset( $term['slot'] ) && ( ! is_string( $term['slot'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $term['slot'] ) ) ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
			$key = 'variable' === $term['type'] ? $term['value'] : ps_pen_paper_universe_physics_field_key( $term );
			$source = 'variable' === $term['type'] ? $variables : $field_values;
			if ( ! array_key_exists( $key, $source ) || ! is_int( $source[ $key ] ) ||
				abs( $source[ $key ] ) > 1000000 ) { return ps_pen_paper_universe_physics_calculation_error(); }
			$operand = $source[ $key ];
		} else {
			$operand = ps_pen_paper_parse_dice( $term['value'], $allowed_dice );
			if ( is_wp_error( $operand ) ) { return $operand; }
			foreach ( $operand['groups'] as $group ) { $dice_count += $group['count']; }
			if ( $dice_count > 100 ) { return ps_pen_paper_universe_physics_calculation_error(); }
		}
		$prepared[] = array( 'term' => $term, 'operand' => $operand );
	}
	$total = 0; $steps = array();
	foreach ( $prepared as $entry ) {
		$term = $entry['term']; $roll = null;
		if ( 'dice' === $term['type'] ) {
			$roll = ps_pen_paper_evaluate_dice( $entry['operand'] );
			$value = $roll['total'];
		} else { $value = $entry['operand']; }
		$total = ps_pen_paper_physics_apply_term( $total, $term, $value );
		if ( is_wp_error( $total ) ) { return $total; }
		if ( abs( $total ) > 1000000 ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$steps[] = array( 'term' => $term, 'value' => $value, 'roll' => $roll, 'total' => $total );
	}
	return array( 'total' => $total, 'steps' => $steps );
}
