<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_adventure_reaction_error() {
	return new WP_Error( 'invalid_adventure_reaction', __( 'Prüfe NPC-Auswahl, aktuellen Zahlenwert, Würfelregeln, Zustandsfolgen und ausdrückliche Freigabe der Reaktion. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
}

function ps_pen_paper_adventure_decision_programs( $campaign ) {
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $link ) || is_wp_error( $round ) ) {
		return is_wp_error( $link ) ? $link : $round;
	}
	if ( empty( $link['universe_id'] ) ) {
		return array();
	}
	$document = ps_pen_paper_universe_document( (int) $link['universe_id'] );
	if ( is_wp_error( $document ) ) {
		return $document;
	}
	$document = ps_pen_paper_physics_campaign_document( $campaign, $document );
	$source_id = $round ? $round['source_id'] : (int) $campaign->ID;
	$source_link = ps_pen_paper_get_universe_link( $source_id );
	$selection = ps_pen_paper_physics_selection( $source_id );
	if ( is_wp_error( $document ) || is_wp_error( $source_link ) || is_wp_error( $selection ) ) {
		return is_wp_error( $document ) ? $document : ( is_wp_error( $source_link ) ? $source_link : $selection );
	}
	$programs = array();
	foreach ( $document['physics_programs'] ?? array() as $id => $program ) {
		if ( ps_pen_paper_physics_rule_active( $id, $document['physics_applicability'] ?? array(), $source_link['chapter'] ?? '', $selection ) ) {
			$programs[ $id ] = $program;
		}
	}
	return $programs;
}

function ps_pen_paper_adventure_decision_event( $reaction ) {
	$npc = $reaction['npc'];
	$properties = array();
	if ( null !== $npc['value'] ) {
		$properties['npc_value'] = (string) $npc['value']['value'];
		$properties[ $npc['value']['label'] ] = (string) $npc['value']['value'];
		foreach ( array_keys( $properties ) as $key ) { if ( ! is_string( $key ) ) { unset( $properties[ $key ] ); } }
	}
	return array(
		'event'          => 'program_execution',
		'tags'           => $npc['tags'] ?? array(),
		'properties'     => $properties,
		'reaction_total' => null,
		'success'        => null,
		'kind'           => $npc['kind'],
		'categories'     => $npc['categories'] ?? null,
		'entry_tag'      => $npc['entry_tag'] ?? null,
	);
}

function ps_pen_paper_valid_adventure_reaction( $reaction ) {
	if ( null === $reaction ) { return true; }
	$keys = array( 'npc', 'expression', 'threshold', 'when', 'success_text', 'failure_text', 'effects' );
	if ( is_array( $reaction ) && array_key_exists( 'program_id', $reaction ) ) { $keys[] = 'program_id'; $keys[] = 'program'; }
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
		! ps_pen_paper_valid_adventure_effects( $reaction['effects'] ) ||
		( array_key_exists( 'program_id', $reaction ) && ( ! is_string( $reaction['program_id'] ) ||
			! wp_is_uuid( $reaction['program_id'] ) || '' !== $reaction['expression'] ||
			! ps_pen_paper_physics_program_valid( $reaction['program'] ) ) ) ) { return false; }
	$value = $reaction['npc']['value'];
	if ( null !== $value && ( ! is_array( $value ) || array( 'label', 'value' ) !== array_keys( $value ) ||
		! is_string( $value['label'] ) || '' === trim( $value['label'] ) || strlen( $value['label'] ) > 200 ||
		! is_int( $value['value'] ) || abs( $value['value'] ) > 1000000 ) ) { return false; }
	if ( '' !== $reaction['expression'] ) {
		$parsed = ps_pen_paper_parse_dice( $reaction['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
		if ( is_wp_error( $parsed ) || $parsed['expression'] !== $reaction['expression'] ) { return false; }
	}
	return true;
}

function ps_pen_paper_prepare_adventure_reaction( $campaign, $input, $states, $rules ) {
	if ( ! is_array( $input ) || array_diff( array_keys( $input ),
		array( 'npc', 'expression', 'threshold', 'when', 'success_text', 'failure_text', 'confirmation', 'effects', 'program_id' ) ) ) {
		return ps_pen_paper_adventure_reaction_error();
	}
	foreach ( array( 'npc', 'expression', 'threshold', 'when', 'success_text', 'failure_text' ) as $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) { return ps_pen_paper_adventure_reaction_error(); }
	}
	if ( isset( $input['program_id'] ) && ! is_string( $input['program_id'] ) ) { return ps_pen_paper_adventure_reaction_error(); }
	$program_id = $input['program_id'] ?? '';
	$effects = ps_pen_paper_prepare_adventure_effects( $input['effects'] ?? array(), $states );
	if ( is_wp_error( $effects ) ) { return $effects; }
	if ( '' === $input['npc'] ) {
		return '' === $input['expression'] && '0' === $input['threshold'] && 'decision' === $input['when'] &&
			'' === $input['success_text'] && '' === $input['failure_text'] && null === $effects && '' === $program_id
			? null : ps_pen_paper_adventure_reaction_error();
	}
	if ( 'confirmed' !== ( $input['confirmation'] ?? '' ) ||
		! preg_match( '/^([1-9]\d{0,18}):([1-9]\d{0,18}):(none|[0-9]{1,2})$/D', $input['npc'], $match ) ||
		(string) (int) $match[1] !== $match[1] || ! preg_match( '/^-?\d{1,7}$/D', $input['threshold'] ) ||
		(string) (int) $input['threshold'] !== $input['threshold'] ) { return ps_pen_paper_adventure_reaction_error(); }
	if ( '' !== $program_id ) {
		$programs = ps_pen_paper_adventure_decision_programs( $campaign );
		if ( is_wp_error( $programs ) ) { return $programs; }
		if ( ! wp_is_uuid( $program_id ) || ! isset( $programs[ $program_id ] ) || '' !== trim( $input['expression'] ) ) {
			return ps_pen_paper_adventure_reaction_error();
		}
	}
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
	$reaction_npc = array( 'name' => $npc['npc']['name'], 'kind' => $npc['npc']['kind'], 'value' => $value,
		'tags' => ps_pen_paper_entity_tags( $npc['npc'] ) );
	if ( isset( $npc['npc']['categories'] ) || isset( $npc['npc']['wiki'] ) ) { $reaction_npc['categories'] = ps_pen_paper_entity_tags( $npc['npc'], 'categories' ); }
	if ( isset( $npc['npc']['entry_tag'] ) ) { $reaction_npc['entry_tag'] = $npc['npc']['entry_tag']; }
	$reaction = array( 'npc' => $reaction_npc,
		'expression' => $expression, 'threshold' => (int) $input['threshold'], 'when' => $input['when'],
		'success_text' => sanitize_textarea_field( $input['success_text'] ), 'failure_text' => sanitize_textarea_field( $input['failure_text'] ), 'effects' => $effects );
	if ( '' !== $program_id ) { $reaction['program_id'] = $program_id; $reaction['program'] = $programs[ $program_id ]; }
	return ps_pen_paper_valid_adventure_reaction( $reaction ) ? $reaction : ps_pen_paper_adventure_reaction_error();
}

function ps_pen_paper_adventure_reaction_triggered( $reaction, $roll ) {
	$success = null === $roll || $roll['success'];
	return 'decision' === $reaction['when'] || ( 'success' === $reaction['when'] ? $success : ! $success );
}

function ps_pen_paper_adventure_reaction_result( $reaction, $snapshot, $history, $entry, $decision_physics = null ) {
	if ( ! ps_pen_paper_adventure_reaction_triggered( $reaction, $entry['roll'] ) ) { return null; }
	if ( isset( $reaction['program_id'] ) && null === $decision_physics ) { return ps_pen_paper_adventure_reaction_error(); }
	$roll = null;
	if ( '' !== $reaction['expression'] ) {
		$parsed = ps_pen_paper_parse_dice( $reaction['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
		if ( is_wp_error( $parsed ) ) { return $parsed; }
		$roll = ps_pen_paper_evaluate_dice( $parsed );
	}
	return ps_pen_paper_adventure_reaction_receipt( $reaction, $snapshot, $history, $entry, $roll, $decision_physics );
}

/**
 * Leitet das Ergebnis einer vorbereiteten NPC-Reaktion aus der Physik oder
 * dem herkömmlichen Würfelvergleich ab und plant ihre Abenteuerfolgen.
 *
 * @return array|WP_Error Ergebnis für den Beleg oder ein Fehler.
 */
function ps_pen_paper_adventure_reaction_receipt( $reaction, $snapshot, $history, $entry, $roll, $decision_physics = null ) {
	if ( isset( $reaction['program_id'] ) ) {
		$value = $decision_physics['result']['value'] ?? null;
		if ( ! is_int( $value ) && ! is_bool( $value ) ) {
			return new WP_Error( 'invalid_npc_decision', __( 'Die ausgewählte Physikregel muss eine Zahl oder einen Wahrheitswert als NPC-Entscheidung liefern. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
		}
		$total = (int) $value;
		$success = is_bool( $value ) ? $value : $value >= $reaction['threshold'];
	} else {
		$total = ( $roll ? $roll['total'] : 0 ) + ( $reaction['npc']['value']['value'] ?? 0 );
		$success = $total >= $reaction['threshold'];
	}
	$history[] = array( 'effects' => $entry['effects'] ?? array() );
	$effects = ps_pen_paper_adventure_effects_result( $reaction, $snapshot, $history, array( 'success' => $success ) );
	if ( is_wp_error( $effects ) ) { return $effects; }
	$result = array(
		'name'    => $reaction['npc']['name'],
		'roll'    => $roll,
		'total'   => $total,
		'success' => $success,
		'text'    => $reaction[ $success ? 'success_text' : 'failure_text' ],
		'effects' => $effects,
	);
	if ( isset( $reaction['program_id'] ) ) {
		$result['decision_physics'] = $decision_physics;
	}
	return $result;
}

function ps_pen_paper_valid_adventure_reaction_result( $reaction, $result, $snapshot, $history, $entry ) {
	if ( ! ps_pen_paper_adventure_reaction_triggered( $reaction, $entry['roll'] ) ) { return null === $result; }
	$keys = array( 'name', 'roll', 'total', 'success', 'text', 'effects' );
	if ( isset( $reaction['program_id'] ) ) { $keys[] = 'decision_physics'; }
	if ( is_array( $result ) && array_key_exists( 'physics', $result ) ) { $keys[] = 'physics'; }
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
	$decision_physics = $result['decision_physics'] ?? null;
	if ( isset( $reaction['program_id'] ) ) {
		if ( ! is_array( $decision_physics ) || ( $decision_physics['program_id'] ?? null ) !== $reaction['program_id'] ||
			( $decision_physics['result']['program'] ?? null ) !== $reaction['program'] ||
			( $decision_physics['sequence']['event'] ?? null ) !== ps_pen_paper_adventure_decision_event( $reaction ) ) { return false; }
		$event = array( 'visibility' => 'gm', 'recipient_id' => 0, 'before' => array( 'revision' => 0 ),
			'after' => array( 'revision' => 0 ), 'fields' => array(),
			'rules_revision' => $decision_physics['rules']['revision'] ?? null, 'physics' => $decision_physics );
		if ( ! ps_pen_paper_valid_physics_execution_event( $event ) ) { return false; }
	}
	$expected = ps_pen_paper_adventure_reaction_receipt( $reaction, $snapshot, $history, $entry, $roll, $decision_physics );
	if ( is_wp_error( $expected ) ) { return false; }
	if ( array_key_exists( 'physics', $result ) ) {
		$physics = $result['physics'];
		if ( ! is_array( $physics ) || ! in_array( $physics['version'] ?? null, array( 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 14 ), true ) ||
			! is_array( $physics['rules'] ?? null ) ||
			( 14 === $physics['version'] && ! isset( $physics['runtime_context']['map_ref'] ) ) ) { return false; }
		$event = array( 'visibility' => 'gm', 'recipient_id' => 0, 'before' => array( 'revision' => 0 ),
			'after' => array( 'revision' => 0 ), 'fields' => array(),
			'rules_revision' => $physics['rules']['revision'] ?? null, 'physics' => $physics );
		$expected_event = array( 'event' => 'npc_decision', 'tags' => $reaction['npc']['tags'] ?? array(), 'properties' => array(),
			'reaction_total' => $expected['total'], 'success' => $expected['success'], 'kind' => $reaction['npc']['kind'],
			'categories' => $reaction['npc']['categories'] ?? null, 'entry_tag' => $reaction['npc']['entry_tag'] ?? null );
		if ( ! ps_pen_paper_valid_physics_execution_event( $event ) ||
			( $physics['sequence']['event'] ?? null ) !== $expected_event ) { return false; }
		$expected['physics'] = $physics;
	}
	return ! is_wp_error( $expected ) && $expected === $result;
}

function ps_pen_paper_adventure_reaction_label( $result, $scope = null, $owner_id = 0 ) {
	$outcome = $result['success'] ? __( 'Erfolg', 'ps-pen-paper' ) : __( 'Misserfolg', 'ps-pen-paper' );
	if ( is_bool( $result['decision_physics']['result']['value'] ?? null ) ) {
		/* translators: 1: NPC name, 2: outcome. */
		$label = sprintf( __( '%1$s reagiert: %2$s', 'ps-pen-paper' ), $result['name'], $outcome );
	} else {
		/* translators: 1: NPC name, 2: reaction total, 3: outcome. */
		$label = sprintf( __( '%1$s reagiert: %2$d · %3$s', 'ps-pen-paper' ), $result['name'], $result['total'], $outcome );
	}
	if ( isset( $result['physics'] ) ) { $label .= ' · ' . __( 'Universumsphysik angewendet', 'ps-pen-paper' ); }
	return '' === $result['text'] ? $label : $label . ' · ' . $result['text'];
}
