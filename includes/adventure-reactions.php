<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_adventure_reaction_error() {
	return new WP_Error( 'invalid_adventure_reaction', __( 'Prüfe NPC-Auswahl, aktuellen Zahlenwert, Würfelregeln, Zustandsfolgen und ausdrückliche Freigabe der Reaktion. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
}

function ps_pen_paper_valid_reaction_physics( $physics, $npc ) {
	if ( ! is_array( $physics ) || array( 'formula_id', 'formula', 'npc_revision', 'when' ) !== array_keys( $physics ) ||
		! is_string( $physics['formula_id'] ) || ! wp_is_uuid( $physics['formula_id'] ) ||
		! is_int( $physics['npc_revision'] ) || $physics['npc_revision'] < 1 ||
		! in_array( $physics['when'], array( 'decision', 'success', 'failure' ), true ) ||
		! ps_pen_paper_universe_physics_valid_formula( $physics['formula'] ) ||
		true !== ( $physics['formula']['active'] ?? null ) || ! isset( $physics['formula']['effects'] ) ||
		( $physics['formula']['trigger'] ?? null ) !== 'npc_' . $physics['when'] ) { return false; }
	foreach ( $physics['formula']['terms'] as $term ) {
		if ( ! in_array( $term['type'], array( 'constant', 'dice', 'actor_field', 'actor_item', 'npc_value' ), true ) ||
			( 'npc_value' === $term['type'] && ( ! is_array( $npc['value'] ?? null ) || $term['value'] !== $npc['value']['label'] ) ) ) { return false; }
	}
	foreach ( $physics['formula']['effects'] as $effect ) { if ( 'actor' !== $effect['role'] ) { return false; } }
	return true;
}

function ps_pen_paper_valid_adventure_reaction( $reaction ) {
	if ( null === $reaction ) { return true; }
	$keys = array( 'npc', 'expression', 'threshold', 'when', 'success_text', 'failure_text', 'effects' );
	if ( is_array( $reaction ) && array_key_exists( 'physics', $reaction ) ) { $keys[] = 'physics'; }
	$npc_keys = array( 'name', 'kind', 'value' );
	if ( is_array( $reaction['npc'] ?? null ) ) {
		foreach ( array( 'tags', 'categories', 'entry_tag' ) as $key ) { if ( array_key_exists( $key, $reaction['npc'] ) ) { $npc_keys[] = $key; } }
	}
	if ( ! is_array( $reaction ) || $keys !== array_keys( $reaction ) ||
		! is_array( $reaction['npc'] ) || $npc_keys !== array_keys( $reaction['npc'] ) ||
		( isset( $reaction['npc']['tags'] ) && ! ps_pen_paper_valid_gallery_tags( $reaction['npc']['tags'] ) ) ||
		( array_key_exists( 'categories', $reaction['npc'] ) && ( ! array_key_exists( 'tags', $reaction['npc'] ) || ! ps_pen_paper_valid_gallery_tags( $reaction['npc']['categories'] ) ) ) ||
		( array_key_exists( 'entry_tag', $reaction['npc'] ) && ( ! is_string( $reaction['npc']['entry_tag'] ) || ! wp_is_uuid( $reaction['npc']['entry_tag'] ) ) ) ||
		! is_string( $reaction['npc']['name'] ) || '' === trim( $reaction['npc']['name'] ) || strlen( $reaction['npc']['name'] ) > 200 ||
		! is_string( $reaction['npc']['kind'] ) || ! isset( ps_pen_paper_npc_kinds()[ $reaction['npc']['kind'] ] ) ||
		! is_string( $reaction['expression'] ) || strlen( $reaction['expression'] ) > 200 ||
		! is_int( $reaction['threshold'] ) || abs( $reaction['threshold'] ) > 1000000 ||
		! in_array( $reaction['when'], array( 'decision', 'success', 'failure' ), true ) ||
		! is_string( $reaction['success_text'] ) || strlen( $reaction['success_text'] ) > 2000 ||
		! is_string( $reaction['failure_text'] ) || strlen( $reaction['failure_text'] ) > 2000 ||
		! ps_pen_paper_valid_adventure_effects( $reaction['effects'] ) ) { return false; }
	$value = $reaction['npc']['value'];
	if ( null !== $value && ( ! is_array( $value ) || array( 'label', 'value' ) !== array_keys( $value ) ||
		! is_string( $value['label'] ) || '' === trim( $value['label'] ) || strlen( $value['label'] ) > 200 ||
		! is_int( $value['value'] ) || abs( $value['value'] ) > 1000000 ) ) { return false; }
	if ( '' !== $reaction['expression'] ) {
		$parsed = ps_pen_paper_parse_dice( $reaction['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
		if ( is_wp_error( $parsed ) || $parsed['expression'] !== $reaction['expression'] ) { return false; }
	}
	if ( isset( $reaction['physics'] ) && ! ps_pen_paper_valid_reaction_physics( $reaction['physics'], $reaction['npc'] ) ) { return false; }
	if ( isset( $reaction['physics']['formula']['trigger_definition'] ) && ! array_key_exists( 'tags', $reaction['npc'] ) ) { return false; }
	if ( isset( $reaction['physics']['formula']['trigger_definition']['definition']['categories'] ) && ! array_key_exists( 'categories', $reaction['npc'] ) ) { return false; }
	if ( isset( $reaction['physics']['formula']['trigger_definition']['definition']['entry_tag'] ) && ! array_key_exists( 'entry_tag', $reaction['npc'] ) ) { return false; }
	if ( array_key_exists( 'physics', $reaction ) && null === $reaction['physics'] ) { return false; }
	return true;
}

function ps_pen_paper_prepare_adventure_reaction( $campaign, $input, $states, $rules ) {
	if ( ! is_array( $input ) ) { return ps_pen_paper_adventure_reaction_error(); }
	foreach ( array( 'npc', 'expression', 'threshold', 'when', 'success_text', 'failure_text' ) as $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) { return ps_pen_paper_adventure_reaction_error(); }
	}
	$effects = ps_pen_paper_prepare_adventure_effects( $input['effects'] ?? array(), $states );
	if ( is_wp_error( $effects ) ) { return $effects; }
	$physics_id = $input['physics_formula'] ?? '';
	if ( ! is_string( $physics_id ) || array_key_exists( 'physics_when', $input ) ) { return ps_pen_paper_adventure_reaction_error(); }
	if ( '' === $input['npc'] ) {
		return '' === $input['expression'] && '0' === $input['threshold'] && 'decision' === $input['when'] &&
			'' === $input['success_text'] && '' === $input['failure_text'] && null === $effects && '' === $physics_id
			? null : ps_pen_paper_adventure_reaction_error();
	}
	if ( 'confirmed' !== ( $input['confirmation'] ?? '' ) ||
		! preg_match( '/^([1-9]\d{0,18}):([1-9]\d{0,18}):(none|[0-9]{1,2})$/D', $input['npc'], $match ) ||
		(string) (int) $match[1] !== $match[1] || ! preg_match( '/^-?\d{1,7}$/D', $input['threshold'] ) ||
		(string) (int) $input['threshold'] !== $input['threshold'] ) { return ps_pen_paper_adventure_reaction_error(); }
	$npc = ps_pen_paper_get_npc( $campaign, (int) $match[1] );
	if ( is_wp_error( $npc ) || (string) $npc['revision'] !== $match[2] ) { return ps_pen_paper_adventure_reaction_error(); }
	$value = null;
	if ( 'none' !== $match[3] ) {
		$values = ps_pen_paper_npc_effective_values( $npc['npc'] );
		if ( is_wp_error( $values ) ) { return $values; }
		if ( ! isset( $values[ (int) $match[3] ] ) ) { return ps_pen_paper_adventure_reaction_error(); }
		$value = $values[ (int) $match[3] ];
	}
	$expression = '';
	if ( '' !== trim( $input['expression'] ) ) {
		$parsed = ps_pen_paper_parse_dice( $input['expression'], $rules['dice'] );
		if ( is_wp_error( $parsed ) ) { return $parsed; }
		$expression = $parsed['expression'];
	}
	$reaction = array( 'npc' => array( 'name' => $npc['npc']['name'], 'kind' => $npc['npc']['kind'], 'value' => $value ),
		'expression' => $expression, 'threshold' => (int) $input['threshold'], 'when' => $input['when'],
		'success_text' => sanitize_textarea_field( $input['success_text'] ), 'failure_text' => sanitize_textarea_field( $input['failure_text'] ), 'effects' => $effects );
	if ( '' !== $physics_id ) {
		$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
		$universe = ! is_wp_error( $link ) ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
		if ( ! $universe || ! ps_pen_paper_can_manage_campaign( $campaign ) || ! wp_is_uuid( $physics_id ) ||
			ps_pen_paper_character_schema( ps_pen_paper_get_rules( $campaign->ID ) ) !== ps_pen_paper_character_schema( ps_pen_paper_get_rules( $universe->ID ) ) ) { return ps_pen_paper_adventure_reaction_error(); }
		$document = ps_pen_paper_universe_document( (int) $universe->ID );
		if ( is_wp_error( $document ) ) { return $document; }
		$formula = $document['physics_formulas'][ $physics_id ] ?? null;
		if ( isset( $formula['trigger_definition'] ) ) {
			$reaction['npc']['tags'] = $npc['npc']['tags'] ?? array();
			if ( isset( $formula['trigger_definition']['definition']['categories'] ) ) { $reaction['npc']['categories'] = $npc['npc']['categories'] ?? array(); }
		}
		$trigger = is_array( $formula ) ? ( $formula['trigger'] ?? '' ) : '';
		$reaction['physics'] = array( 'formula_id' => $physics_id, 'formula' => $formula,
			'npc_revision' => (int) $npc['revision'], 'when' => 0 === strpos( $trigger, 'npc_' ) ? substr( $trigger, 4 ) : '' );
	}
	if ( isset( $npc['npc']['entry_tag'] ) ) { $reaction['npc']['entry_tag'] = $npc['npc']['entry_tag']; }
	elseif ( isset( $reaction['physics']['formula']['trigger_definition']['definition']['entry_tag'] ) ) {
		return new WP_Error( 'physics_entry_tag_missing', __( 'Dieser ältere Bestiariumseintrag hat noch kein Eintrags-Tag. Bitte speichere ihn erneut und wähle ihn danach wieder aus.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_valid_adventure_reaction( $reaction ) ? $reaction : ps_pen_paper_adventure_reaction_error();
}

function ps_pen_paper_adventure_reaction_triggered( $reaction, $roll ) {
	$success = null === $roll || $roll['success'];
	return 'decision' === $reaction['when'] || ( 'success' === $reaction['when'] ? $success : ! $success );
}

function ps_pen_paper_adventure_reaction_result( $reaction, $snapshot, $history, $entry ) {
	if ( ! ps_pen_paper_adventure_reaction_triggered( $reaction, $entry['roll'] ) ) { return null; }
	$roll = null;
	if ( '' !== $reaction['expression'] ) {
		$parsed = ps_pen_paper_parse_dice( $reaction['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
		if ( is_wp_error( $parsed ) ) { return $parsed; }
		$roll = ps_pen_paper_evaluate_dice( $parsed );
	}
	return ps_pen_paper_adventure_reaction_receipt( $reaction, $snapshot, $history, $entry, $roll );
}

function ps_pen_paper_adventure_reaction_receipt( $reaction, $snapshot, $history, $entry, $roll ) {
	$total = ( $roll ? $roll['total'] : 0 ) + ( $reaction['npc']['value']['value'] ?? 0 );
	$success = $total >= $reaction['threshold'];
	$history[] = array( 'effects' => $entry['effects'] ?? array() );
	$effects = ps_pen_paper_adventure_effects_result( $reaction, $snapshot, $history, array( 'success' => $success ) );
	if ( is_wp_error( $effects ) ) { return $effects; }
	return array( 'name' => $reaction['npc']['name'], 'roll' => $roll, 'total' => $total, 'success' => $success,
		'text' => $reaction[ $success ? 'success_text' : 'failure_text' ], 'effects' => $effects );
}

function ps_pen_paper_valid_adventure_reaction_result( $reaction, $result, $snapshot, $history, $entry ) {
	if ( ! ps_pen_paper_adventure_reaction_triggered( $reaction, $entry['roll'] ) ) { return null === $result; }
	$keys = array( 'name', 'roll', 'total', 'success', 'text', 'effects' );
	if ( isset( $reaction['physics'] ) ) { $keys[] = 'physics'; }
	if ( ! is_array( $result ) || $keys !== array_keys( $result ) ) { return false; }
	$roll = $result['roll'];
	if ( '' === $reaction['expression'] ) {
		if ( null !== $roll ) { return false; }
	} else {
		$parsed = ps_pen_paper_parse_dice( $reaction['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
		if ( ! is_array( $roll ) || array( 'expression', 'modifier', 'total', 'groups' ) !== array_keys( $roll ) ||
			! is_array( $roll['groups'] ) || array_values( $roll['groups'] ) !== $roll['groups'] ) { return false; }
		foreach ( $roll['groups'] as $group ) {
			if ( ! is_array( $group ) || array( 'sides', 'rolls' ) !== array_keys( $group ) ||
				! is_array( $group['rolls'] ) || array_values( $group['rolls'] ) !== $group['rolls'] ) { return false; }
		}
		if ( ! ps_pen_paper_valid_loot_roll( $roll, $parsed ) ) { return false; }
	}
	$expected = ps_pen_paper_adventure_reaction_receipt( $reaction, $snapshot, $history, $entry, $roll );
	if ( is_wp_error( $expected ) ) { return false; }
	if ( isset( $reaction['physics'] ) ) {
		$binding = $reaction['physics'];
		$triggered = ps_pen_paper_physics_matches_game_event( 'npc_decision', $binding['formula'], $reaction['npc']['tags'] ?? array(), array(), $expected['total'], $expected['success'], $reaction['npc']['kind'], $reaction['npc']['categories'] ?? null, $reaction['npc']['entry_tag'] ?? null );
		if ( is_wp_error( $triggered ) ) { return false; }
		$physics = $result['physics'];
		if ( ! $triggered ) { if ( null !== $physics ) { return false; } }
		else {
			if ( ! is_array( $physics ) || ( $physics['formula_id'] ?? null ) !== $binding['formula_id'] ||
				( $physics['formula'] ?? null ) !== $binding['formula'] ||
				! ps_pen_paper_valid_physics_execution_event( array( 'visibility' => 'gm', 'recipient_id' => 0,
					'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(), 'physics' => $physics ) ) ) { return false; }
			foreach ( $physics['result']['steps'] as $step ) {
				if ( 'npc_value' === $step['term']['type'] && $step['value'] !== $reaction['npc']['value']['value'] ) { return false; }
			}
			foreach ( $physics['npc_sources'] ?? array() as $source ) {
				if ( $source['name'] !== $reaction['npc']['name'] || $source['revision'] !== $binding['npc_revision'] || null !== $source['level'] ) { return false; }
			}
		}
		$expected['physics'] = $physics;
	}
	return ! is_wp_error( $expected ) && $expected === $result;
}

function ps_pen_paper_adventure_reaction_label( $result, $scope = null, $owner_id = 0 ) {
	/* translators: 1: NPC name, 2: reaction total, 3: outcome. */
	$label = sprintf( __( '%1$s reagiert: %2$d · %3$s', 'ps-pen-paper' ), $result['name'], $result['total'],
		$result['success'] ? __( 'Erfolg', 'ps-pen-paper' ) : __( 'Misserfolg', 'ps-pen-paper' ) );
	if ( isset( $result['physics'] ) ) {
		if ( ps_pen_paper_physics_details_visible( $scope, $result['physics']['formula'], $owner_id ) ) {
			$label .= ' · ' . sprintf( __( 'Universumsphysik: %1$s = %2$d', 'ps-pen-paper' ), $result['physics']['formula']['name'], $result['physics']['result']['total'] );
		} else { $label .= ' · ' . __( 'Universumsphysik: Wurf und Rechenweg verborgen', 'ps-pen-paper' ); }
		foreach ( $result['physics']['effects'] as $effect ) { $label .= ' · ' . sprintf( __( '%1$s: %2$d → %3$d', 'ps-pen-paper' ), $effect['field'], $effect['before'], $effect['after'] ); }
	}
	return '' === $result['text'] ? $label : $label . ' · ' . $result['text'];
}
