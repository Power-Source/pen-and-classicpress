<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_valid_item_requirement( $requirement ) {
	return is_array( $requirement ) && array( 'field', 'minimum' ) === array_keys( $requirement ) &&
		is_string( $requirement['field'] ) && wp_is_uuid( $requirement['field'] ) &&
		is_int( $requirement['minimum'] ) && abs( $requirement['minimum'] ) <= 1000000;
}

function ps_pen_paper_parse_item_requirement( $input, $rules ) {
	if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'field', 'minimum' ) ) ||
		! isset( $input['field'], $input['minimum'] ) || ! is_string( $input['field'] ) || ! is_string( $input['minimum'] ) ) {
		return ps_pen_paper_equipment_error();
	}
	if ( '' === $input['field'] ) { return null; }
	if ( ! preg_match( '/^-?\d{1,7}$/D', $input['minimum'] ) ) { return ps_pen_paper_equipment_error(); }
	$requirement = array( 'field' => $input['field'], 'minimum' => (int) $input['minimum'] );
	return ps_pen_paper_item_requirement_matches_rules( $requirement, $rules ) ? $requirement : ps_pen_paper_equipment_error();
}

function ps_pen_paper_item_requirement_matches_rules( $requirement, $rules ) {
	if ( ! ps_pen_paper_valid_item_requirement( $requirement ) ) { return false; }
	$fields = array_column( $rules['fields'], null, 'id' );
	return isset( $fields[ $requirement['field'] ] ) && in_array( $fields[ $requirement['field'] ]['type'], array( 'number', 'attribute' ), true );
}

function ps_pen_paper_check_item_requirement( $scope, $character, $item, $state = null ) {
	if ( ! isset( $item['requirement'] ) ) { return true; }
	$rules = ps_pen_paper_get_rules( $scope->ID );
	if ( ! ps_pen_paper_item_requirement_matches_rules( $item['requirement'], $rules ) ) {
		return new WP_Error( 'item_requirement_invalid', __( 'Die Gegenstandsvoraussetzung passt nicht mehr zum Regelwerk. Bitte informiere die Spielleitung.', 'ps-pen-paper' ) );
	}
	if ( null === $state ) { $state = ps_pen_paper_character_state( $scope, $character ); }
	if ( is_wp_error( $state ) ) { return $state; }
	$value = $state['active']['values'][ $item['requirement']['field'] ] ?? null;
	if ( ! is_int( $value ) || $value < $item['requirement']['minimum'] ) {
		return new WP_Error( 'item_requirement_not_met', __( 'Der Charakter erfüllt die Wertvoraussetzung dieses Gegenstands nicht. Es wurde nichts angelegt oder verbraucht.', 'ps-pen-paper' ) );
	}
	return true;
}

function ps_pen_paper_check_new_equipment_requirements( $scope, $character, $before, $after ) {
	$already = array_values( $before['slots'] );
	$new = array_diff( array_values( $after['slots'] ), $already );
	$needs_check = false;
	foreach ( $new as $id ) { if ( isset( $after['items'][ $id ]['item']['requirement'] ) ) { $needs_check = true; break; } }
	if ( ! $needs_check ) { return true; }
	$state = ps_pen_paper_character_state( $scope, $character );
	if ( is_wp_error( $state ) ) { return $state; }
	foreach ( array_diff( $already, array_values( $after['slots'] ) ) as $id ) {
		foreach ( $before['items'][ $id ]['item']['bonuses'] as $field => $bonus ) {
			if ( ! isset( $state['active']['values'][ $field ] ) || ! is_int( $state['active']['values'][ $field ] ) ) { return ps_pen_paper_equipment_error(); }
			$state['active']['values'][ $field ] -= $bonus;
		}
	}
	foreach ( $after['slots'] as $id ) {
		if ( in_array( $id, $already, true ) ) { continue; }
		$valid = ps_pen_paper_check_item_requirement( $scope, $character, $after['items'][ $id ]['item'], $state );
		if ( is_wp_error( $valid ) ) { return $valid; }
	}
	return true;
}

function ps_pen_paper_valid_item_physics( $physics ) {
	if ( ! is_array( $physics ) || array( 'formula_id', 'formula' ) !== array_keys( $physics ) ||
		! is_string( $physics['formula_id'] ) || ! wp_is_uuid( $physics['formula_id'] ) ||
		! ps_pen_paper_universe_physics_valid_formula( $physics['formula'] ) ||
		true !== ( $physics['formula']['active'] ?? null ) || ! isset( $physics['formula']['effects'] ) ||
		( isset( $physics['formula']['trigger'] ) && 'item_use' !== $physics['formula']['trigger'] ) ) { return false; }
	foreach ( $physics['formula']['terms'] as $term ) {
		if ( ! in_array( $term['type'], array( 'constant', 'dice', 'actor_field', 'actor_item', 'used_item' ), true ) ) { return false; }
	}
	foreach ( $physics['formula']['effects'] as $effect ) { if ( 'actor' !== $effect['role'] ) { return false; } }
	return true;
}

function ps_pen_paper_valid_skipped_item_physics( $filter ) {
	if ( ! is_array( $filter ) || array( 'binding', 'tags', 'properties', 'kind', 'categories', 'entry_tag' ) !== array_keys( $filter ) ||
		! ps_pen_paper_valid_item_physics( $filter['binding'] ) || ! ps_pen_paper_valid_gallery_tags( $filter['tags'] ) ||
		! ps_pen_paper_valid_gallery_tags( $filter['categories'] ) || ! is_array( $filter['properties'] ) || count( $filter['properties'] ) > 30 ||
		! is_string( $filter['kind'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $filter['kind'] ) ||
		( null !== $filter['entry_tag'] && ( ! is_string( $filter['entry_tag'] ) || ! wp_is_uuid( $filter['entry_tag'] ) ) ) ) { return false; }
	foreach ( $filter['properties'] as $label => $value ) {
		if ( ! is_string( $label ) || '' === trim( $label ) || strlen( $label ) > 200 || ! is_string( $value ) || strlen( $value ) > 1000 ) { return false; }
	}
	return false === ps_pen_paper_physics_matches_game_event( 'item_use', $filter['binding']['formula'], $filter['tags'],
		$filter['properties'], null, null, $filter['kind'], $filter['categories'], $filter['entry_tag'] );
}

// Older inventory snapshots retain source IDs; imported templates retain their historical aliases.
function ps_pen_paper_legacy_item_entry_tag( $scope, $universe, $instance ) {
	if ( ! ps_pen_paper_valid_item_instance( $instance ) ||
		! in_array( $instance['scope_id'], array( (int) $scope->ID, (int) $universe->ID ), true ) ) {
		return ps_pen_paper_universe_physics_calculation_error();
	}
	global $wpdb;
	$posts = get_posts( array( 'post_type' => 'pspp_item', 'post_status' => 'private', 'post_parent' => $instance['scope_id'], 'posts_per_page' => -1, 'cache_results' => false ) );
	if ( $wpdb->last_error ) {
		return new WP_Error( 'physics_item_origin_unavailable', __( 'Die Herkunft des Gegenstands konnte nicht sicher geprüft werden. Es wurde nichts verändert.', 'ps-pen-paper' ) );
	}
	$matches = array();
	foreach ( $posts as $post ) {
		wp_cache_delete( $post->ID, 'post_meta' );
		$origin = get_post_meta( $post->ID, '_pspp_item_origin', true );
		if ( '' !== $origin && ! ps_pen_paper_valid_item_origin( $origin ) ) {
			return new WP_Error( 'physics_item_origin_unavailable', __( 'Eine Gegenstandsherkunft ist beschädigt. Es wurde nichts verändert.', 'ps-pen-paper' ) );
		}
		if ( (int) $post->ID !== $instance['source_id'] && ( '' === $origin || ! in_array( $instance['source_id'], $origin['aliases'], true ) ) ) { continue; }
		$state = get_post_meta( $post->ID, '_pspp_item', true );
		if ( ! ps_pen_paper_valid_item_state( $state ) || $state['revision'] < $instance['revision'] ) {
			return new WP_Error( 'physics_item_origin_unavailable', __( 'Die Gegenstandsherkunft ist nicht mehr zuverlässig verfügbar. Es wurde nichts verändert.', 'ps-pen-paper' ) );
		}
		$matches[] = $state['item']['entry_tag'] ?? null;
	}
	if ( 1 !== count( $matches ) || ! is_string( $matches[0] ) || ! wp_is_uuid( $matches[0] ) ) {
		return new WP_Error( 'physics_item_origin_unavailable', __( 'Das ältere Gegenstandsexemplar hat keine eindeutig zuordenbare Vorlage mit Eintrags-Tag. Bitte prüfe seine Herkunft; es wurde nichts verändert.', 'ps-pen-paper' ) );
	}
	return $matches[0];
}

function ps_pen_paper_validate_item_use_rule( $rule ) {
	$keys = array( 'condition', 'expression', 'attribute', 'threshold', 'failure', 'effects', 'temporary', 'rounds' );
	if ( is_array( $rule ) && array_key_exists( 'outcomes', $rule ) ) { $keys[] = 'outcomes'; }
	if ( is_array( $rule ) && array_key_exists( 'experience_field', $rule ) ) { $keys[] = 'experience_field'; }
	if ( is_array( $rule ) && array_key_exists( 'physics', $rule ) ) { $keys[] = 'physics'; }
	if ( ! is_array( $rule ) || array_keys( $rule ) !== $keys ||
		! in_array( $rule['condition'], array( 'immediate', 'approval', 'test', 'round' ), true ) ||
		! is_string( $rule['expression'] ) || strlen( $rule['expression'] ) > 200 ||
		! is_string( $rule['attribute'] ) || ( '' !== $rule['attribute'] && ! wp_is_uuid( $rule['attribute'] ) ) ||
		! is_int( $rule['threshold'] ) || abs( $rule['threshold'] ) > 1000000 ||
		! in_array( $rule['failure'], array( 'keep', 'consume' ), true ) ||
		! is_array( $rule['effects'] ) || ( ! $rule['effects'] && ! isset( $rule['outcomes'] ) && ! isset( $rule['physics'] ) ) || count( $rule['effects'] ) > 30 ||
		! is_bool( $rule['temporary'] ) || ! is_int( $rule['rounds'] ) || $rule['rounds'] < 0 || $rule['rounds'] > 1000 ||
		( ! $rule['temporary'] && 0 !== $rule['rounds'] ) ||
		( 'test' === $rule['condition'] ? ( '' === $rule['expression'] && '' === $rule['attribute'] ) : ( '' !== $rule['expression'] || '' !== $rule['attribute'] || 0 !== $rule['threshold'] || 'keep' !== $rule['failure'] ) ) ) { return false; }
	if ( array_key_exists( 'experience_field', $rule ) && ( ! is_string( $rule['experience_field'] ) || ! wp_is_uuid( $rule['experience_field'] ) ) ) { return false; }
	if ( array_key_exists( 'physics', $rule ) && ( ! ps_pen_paper_valid_item_physics( $rule['physics'] ) ||
		$rule['effects'] || isset( $rule['outcomes'] ) || $rule['temporary'] || isset( $rule['experience_field'] ) ) ) { return false; }
	foreach ( $rule['effects'] as $id => $delta ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_int( $delta ) || 0 === $delta || abs( $delta ) > 1000000 ) { return false; }
	}
	if ( array_key_exists( 'outcomes', $rule ) ) {
		if ( 'test' !== $rule['condition'] || ! is_array( $rule['outcomes'] ) || ! $rule['outcomes'] ||
			count( $rule['outcomes'] ) > 20 || array_values( $rule['outcomes'] ) !== $rule['outcomes'] ) { return false; }
		$previous = null;
		foreach ( $rule['outcomes'] as $outcome ) {
			if ( ! is_array( $outcome ) || array_keys( $outcome ) !== array( 'min', 'max', 'label', 'consume', 'effects', 'temporary', 'rounds', 'texts' ) ||
				! is_int( $outcome['min'] ) || ! is_int( $outcome['max'] ) || $outcome['min'] > $outcome['max'] ||
				abs( $outcome['min'] ) > 3000000 || abs( $outcome['max'] ) > 3000000 ||
				( null !== $previous && $outcome['min'] !== $previous + 1 ) ||
				! is_string( $outcome['label'] ) || '' === trim( $outcome['label'] ) || strlen( $outcome['label'] ) > 200 ||
				! is_bool( $outcome['consume'] ) || ! is_array( $outcome['effects'] ) || count( $outcome['effects'] ) > 30 ||
				! is_bool( $outcome['temporary'] ) || ! is_int( $outcome['rounds'] ) || $outcome['rounds'] < 0 || $outcome['rounds'] > 1000 ||
				( ! $outcome['temporary'] && 0 !== $outcome['rounds'] ) || ! is_array( $outcome['texts'] ) ||
				array_values( $outcome['texts'] ) !== $outcome['texts'] || count( $outcome['texts'] ) > 20 ) { return false; }
			foreach ( $outcome['effects'] as $id => $delta ) {
				if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_int( $delta ) || 0 === $delta || abs( $delta ) > 1000000 ) { return false; }
			}
			foreach ( $outcome['texts'] as $text ) {
				if ( ! is_string( $text ) || '' === trim( $text ) || strlen( $text ) > 2000 ) { return false; }
			}
			$previous = $outcome['max'];
		}
	}
	if ( '' !== $rule['expression'] && is_wp_error( ps_pen_paper_parse_dice( $rule['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) ) ) ) { return false; }
	return true;
}

function ps_pen_paper_item_effect_fields( $rules ) {
	$fields = array();
	foreach ( $rules['fields'] as $field ) {
		if ( in_array( $field['type'], array( 'attribute', 'number', 'resource' ), true ) &&
			( empty( $rules['progression'] ) || ! in_array( $field['id'], array( $rules['progression']['experience_field'], $rules['progression']['level_field'] ), true ) ) ) { $fields[ $field['id'] ] = $field; }
	}
	return $fields;
}

function ps_pen_paper_item_use_effect_fields( $rules ) {
	$fields = ps_pen_paper_item_effect_fields( $rules );
	if ( ! empty( $rules['progression'] ) ) {
		$id = $rules['progression']['experience_field'];
		$all = array_column( $rules['fields'], null, 'id' );
		if ( isset( $all[ $id ] ) ) { $fields[ $id ] = $all[ $id ]; }
	}
	return $fields;
}

function ps_pen_paper_check_item_experience_change( $scope, $raw, $resolved, $effects ) {
	$rules = ps_pen_paper_get_rules( $scope->ID );
	$id = $rules['progression']['experience_field'] ?? null;
	if ( ! $id || ! isset( $effects[ $id ] ) ) { return true; }
	if ( 'shared' === ( $raw['context']['mode'] ?? null ) ) {
		return new WP_Error( 'item_experience_shared', __( 'Erfahrungsänderungen durch Gegenstände sind für gemeinsame Universumsbögen noch nicht verfügbar. Es wurde nichts verändert.', 'ps-pen-paper' ) );
	}
	$snapshot = $resolved['active'];
	$fields = ps_pen_paper_item_use_effect_fields( $rules );
	foreach ( $effects as $field_id => $delta ) {
		if ( isset( $fields[ $field_id ], $snapshot['values'][ $field_id ] ) && 'resource' !== $fields[ $field_id ]['type'] ) {
			$snapshot['values'][ $field_id ] += $delta;
		}
	}
	$valid = ps_pen_paper_context_snapshot( $snapshot, $rules );
	return is_wp_error( $valid )
		? new WP_Error( 'item_experience_conflict', __( 'Die Erfahrungsänderung passt nicht zu den Wertgrenzen oder den bereits verteilten Punkten. Es wurde nichts verändert.', 'ps-pen-paper' ) )
		: true;
}

function ps_pen_paper_validate_item_use_for_rules( $rule, $rules ) {
	if ( ! ps_pen_paper_validate_item_use_rule( $rule ) ) { return false; }
	$fields = ps_pen_paper_item_use_effect_fields( $rules );
	if ( isset( $rule['physics'] ) ) {
		$physics_fields = ps_pen_paper_item_effect_fields( $rules );
		$source_fields = array_column( $rules['fields'], null, 'id' );
		foreach ( $rule['physics']['formula']['terms'] as $term ) {
			if ( 'actor_field' === $term['type'] && ( ! isset( $source_fields[ $term['value'] ] ) ||
				! in_array( $source_fields[ $term['value'] ]['type'], array( 'number', 'attribute', 'resource' ), true ) ) ) { return false; }
			if ( 'dice' === $term['type'] && is_wp_error( ps_pen_paper_parse_dice( $term['value'], $rules['dice'] ) ) ) { return false; }
		}
		foreach ( $rule['physics']['formula']['effects'] as $effect ) {
			if ( ! isset( $physics_fields[ $effect['field'] ] ) ) { return false; }
		}
	}
	$experience = $rules['progression']['experience_field'] ?? null;
	if ( isset( $rule['experience_field'] ) && $rule['experience_field'] !== $experience ) { return false; }
	foreach ( $rule['effects'] as $id => $delta ) { if ( ! isset( $fields[ $id ] ) ) { return false; } }
	if ( $experience && $rule['temporary'] && isset( $rule['effects'][ $experience ] ) ) { return false; }
	$uses_experience = $experience && isset( $rule['effects'][ $experience ] );
	foreach ( $rule['outcomes'] ?? array() as $outcome ) {
		foreach ( $outcome['effects'] as $id => $delta ) { if ( ! isset( $fields[ $id ] ) ) { return false; } }
		if ( $experience && $outcome['temporary'] && isset( $outcome['effects'][ $experience ] ) ) { return false; }
		if ( $experience && isset( $outcome['effects'][ $experience ] ) ) { $uses_experience = true; }
	}
	if ( (bool) $uses_experience !== isset( $rule['experience_field'] ) ) { return false; }
	$test_fields = ps_pen_paper_item_effect_fields( $rules );
	if ( '' !== $rule['attribute'] && ( ! isset( $test_fields[ $rule['attribute'] ] ) || 'resource' === $test_fields[ $rule['attribute'] ]['type'] ) ) { return false; }
	$minimum = 0; $maximum = 0;
	if ( '' !== $rule['expression'] ) {
		$parsed = ps_pen_paper_parse_dice( $rule['expression'], $rules['dice'] );
		if ( is_wp_error( $parsed ) ) { return false; }
		$minimum = $maximum = $parsed['modifier'];
		foreach ( $parsed['groups'] as $group ) { $minimum += $group['count']; $maximum += $group['count'] * $group['sides']; }
	}
	if ( '' !== $rule['attribute'] ) { $minimum += $fields[ $rule['attribute'] ]['min']; $maximum += $fields[ $rule['attribute'] ]['max']; }
	return ! isset( $rule['outcomes'] ) || ( $rule['outcomes'][0]['min'] <= $minimum && end( $rule['outcomes'] )['max'] >= $maximum );
}

function ps_pen_paper_parse_item_use_rule( $scope, $input, $previous = null ) {
	if ( ! is_array( $input ) || ! isset( $input['condition'] ) || ! is_string( $input['condition'] ) ) { return ps_pen_paper_equipment_error(); }
	if ( 'equipment' === $input['condition'] ) {
		if ( isset( $input['physics_formula'] ) && '' !== $input['physics_formula'] ) {
			return new WP_Error( 'invalid_item_physics', __( 'Eine Physikregel braucht eine Verbrauchsvoraussetzung. Wähle eine Verbrauchsaktion oder entferne die Regel.', 'ps-pen-paper' ) );
		}
		return null;
	}
	if ( isset( $input['original_experience_field'] ) && ( ! is_string( $input['original_experience_field'] ) ||
		$input['original_experience_field'] !== ( ps_pen_paper_get_rules( $scope->ID )['progression']['experience_field'] ?? null ) ) ) {
		return new WP_Error( 'item_experience_rules_changed', __( 'Dieser Gegenstand enthält eine Erfahrungswirkung, deren Fortschrittsregel nicht mehr aktiv ist. Stelle das ursprüngliche Erfahrungsfeld wieder her oder wähle ausdrücklich Ausrüstung ohne Verbrauch.', 'ps-pen-paper' ) );
	}
	foreach ( array( 'expression', 'attribute', 'threshold', 'failure', 'temporary', 'rounds' ) as $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) { return ps_pen_paper_equipment_error(); }
	}
	if ( ! preg_match( '/^-?\d{1,7}$/D', $input['threshold'] ) || ! preg_match( '/^\d{1,4}$/D', $input['rounds'] ) ||
		! in_array( $input['temporary'], array( 'permanent', 'temporary' ), true ) || ( isset( $input['effects'] ) && ! is_array( $input['effects'] ) ) ||
		( isset( $input['outcome_mode'] ) && ! in_array( $input['outcome_mode'], array( 'simple', 'ranges' ), true ) ) ) { return ps_pen_paper_equipment_error(); }
	$rule = array( 'condition' => $input['condition'], 'expression' => $input['expression'], 'attribute' => $input['attribute'], 'threshold' => (int) $input['threshold'],
		'failure' => $input['failure'], 'effects' => array(), 'temporary' => 'temporary' === $input['temporary'], 'rounds' => (int) $input['rounds'] );
	$rules = ps_pen_paper_get_rules( $scope->ID );
	$fields = ps_pen_paper_item_use_effect_fields( $rules );
	foreach ( $input['effects'] ?? array() as $id => $delta ) {
		if ( ! isset( $fields[ $id ] ) || ! is_string( $delta ) || ! preg_match( '/^-?\d{1,7}$/D', $delta ) ) { return ps_pen_paper_equipment_error(); }
		if ( 0 !== (int) $delta ) { $rule['effects'][ $id ] = (int) $delta; }
	}
	if ( isset( $input['outcome_mode'] ) && 'ranges' === $input['outcome_mode'] ) {
		if ( 'test' !== $rule['condition'] || ! isset( $input['outcomes'] ) || ! is_array( $input['outcomes'] ) ) { return ps_pen_paper_equipment_error(); }
		$rule['outcomes'] = array();
		foreach ( $input['outcomes'] as $row ) {
			if ( is_array( $row ) && isset( $row['min'], $row['max'], $row['label'], $row['texts'] ) &&
				'' === $row['min'] && '' === $row['max'] && '' === $row['label'] && is_string( $row['texts'] ) && '' === trim( $row['texts'] ) &&
				is_array( $row['effects'] ?? array() ) &&
				( $row['consume'] ?? 'yes' ) === 'yes' && ( $row['temporary'] ?? 'permanent' ) === 'permanent' && ( $row['rounds'] ?? '0' ) === '0' &&
				empty( array_filter( $row['effects'] ?? array(), static function ( $value ) { return '0' !== $value; } ) ) ) { continue; }
			if ( ! is_array( $row ) || ! isset( $row['min'], $row['max'], $row['label'], $row['consume'], $row['temporary'], $row['rounds'], $row['texts'] ) ||
				! is_string( $row['min'] ) || ! is_string( $row['max'] ) || ! preg_match( '/^-?\d{1,7}$/D', $row['min'] ) ||
				! preg_match( '/^-?\d{1,7}$/D', $row['max'] ) || ! is_string( $row['label'] ) ||
				! in_array( $row['consume'], array( 'yes', 'no' ), true ) || ( isset( $row['effects'] ) && ! is_array( $row['effects'] ) ) ||
				! in_array( $row['temporary'], array( 'permanent', 'temporary' ), true ) || ! is_string( $row['rounds'] ) ||
				! preg_match( '/^\d{1,4}$/D', $row['rounds'] ) || ! is_string( $row['texts'] ) ) { return ps_pen_paper_equipment_error(); }
			$outcome = array( 'min' => (int) $row['min'], 'max' => (int) $row['max'], 'label' => sanitize_text_field( $row['label'] ),
				'consume' => 'yes' === $row['consume'], 'effects' => array(), 'temporary' => 'temporary' === $row['temporary'],
				'rounds' => 'temporary' === $row['temporary'] ? (int) $row['rounds'] : 0,
				'texts' => array_values( array_filter( array_map( 'trim', explode( "\n", str_replace( "\r", '', sanitize_textarea_field( $row['texts'] ) ) ) ), 'strlen' ) ) );
			foreach ( $row['effects'] ?? array() as $id => $delta ) {
				if ( ! isset( $fields[ $id ] ) || ! is_string( $delta ) || ! preg_match( '/^-?\d{1,7}$/D', $delta ) ) { return ps_pen_paper_equipment_error(); }
				if ( 0 !== (int) $delta ) { $outcome['effects'][ $id ] = (int) $delta; }
			}
			$rule['outcomes'][] = $outcome;
		}
		usort( $rule['outcomes'], static function ( $a, $b ) { return $a['min'] <=> $b['min']; } );
		$rule['threshold'] = 0; $rule['failure'] = 'keep'; $rule['effects'] = array();
		$rule['temporary'] = false; $rule['rounds'] = 0;
	}
	if ( 'test' !== $rule['condition'] ) { $rule['expression'] = ''; $rule['attribute'] = ''; $rule['threshold'] = 0; $rule['failure'] = 'keep'; }
	if ( ! $rule['temporary'] ) { $rule['rounds'] = 0; }
	$experience = $rules['progression']['experience_field'] ?? null;
	if ( $experience ) {
		$has_experience = isset( $rule['effects'][ $experience ] );
		$temporary_experience = $has_experience && $rule['temporary'];
		foreach ( $rule['outcomes'] ?? array() as $outcome ) {
			if ( isset( $outcome['effects'][ $experience ] ) ) {
				$has_experience = true;
				$temporary_experience = $temporary_experience || $outcome['temporary'];
			}
		}
		if ( $temporary_experience ) { return new WP_Error( 'temporary_experience', __( 'Erfahrung kann nur dauerhaft geändert werden. Bitte wähle für diese Wirkung eine dauerhafte Änderung.', 'ps-pen-paper' ) ); }
		if ( $has_experience ) { $rule['experience_field'] = $experience; }
	}
	if ( '' !== $rule['expression'] ) {
		$parsed = ps_pen_paper_parse_dice( $rule['expression'], $rules['dice'] );
		if ( is_wp_error( $parsed ) ) { return $parsed; }
		$rule['expression'] = $parsed['expression'];
	}
	if ( isset( $input['physics_formula'] ) ) {
		if ( ! is_string( $input['physics_formula'] ) ) { return ps_pen_paper_equipment_error(); }
		if ( 'keep' === $input['physics_formula'] ) {
			if ( ! isset( $previous['physics'] ) ) { return ps_pen_paper_equipment_error(); }
			$rule['physics'] = $previous['physics'];
		} elseif ( '' !== $input['physics_formula'] ) {
			if ( ! ps_pen_paper_can_manage_universe( $scope ) || ! wp_is_uuid( $input['physics_formula'] ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
			$document = ps_pen_paper_universe_document( (int) $scope->ID );
			if ( is_wp_error( $document ) ) { return $document; }
			$rule['physics'] = array( 'formula_id' => $input['physics_formula'], 'formula' => $document['physics_formulas'][ $input['physics_formula'] ] ?? null );
		}
	} elseif ( isset( $previous['physics'] ) ) { $rule['physics'] = $previous['physics']; }
	if ( isset( $rule['physics'] ) && ! ps_pen_paper_valid_item_physics( $rule['physics'] ) ) {
		return new WP_Error( 'invalid_item_physics', __( 'Wähle eine aktive Regel, die nur die handelnde Figur und ihre Ausrüstung verwendet. Es wurde nichts gespeichert.', 'ps-pen-paper' ) );
	}
	if ( isset( $rule['physics'] ) && ( $rule['effects'] || isset( $rule['outcomes'] ) || $rule['temporary'] ) ) {
		return new WP_Error( 'invalid_item_physics', __( 'Für eine Physikregel müssen einfache Wirkungen und Ergebnisbereiche leer sowie die Wirkungsdauer dauerhaft sein.', 'ps-pen-paper' ) );
	}
	if ( ! ps_pen_paper_validate_item_use_for_rules( $rule, $rules ) ) {
		return isset( $rule['outcomes'] )
			? new WP_Error( 'invalid_item_outcomes', __( 'Die Wirkungen oder Ergebnisbereiche sind ungültig. Bereiche müssen lückenlos und ohne Überschneidung alle möglichen Ergebnisse abdecken.', 'ps-pen-paper' ) )
			: ps_pen_paper_equipment_error();
	}
	return $rule;
}

function ps_pen_paper_empty_item_uses() {
	return array( 'pending' => array(), 'effects' => array(), 'receipts' => array() );
}

function ps_pen_paper_validate_item_use_roll( $roll ) {
	if ( ! is_array( $roll ) || array_keys( $roll ) !== array( 'expression', 'modifier', 'total', 'groups' ) ||
		! is_int( $roll['modifier'] ) || ! is_int( $roll['total'] ) || ! is_array( $roll['groups'] ) || array_values( $roll['groups'] ) !== $roll['groups'] ) { return false; }
	$parsed = ps_pen_paper_parse_dice( $roll['expression'], array( '4', '6', '8', '10', '12', '20', '100' ) );
	if ( is_wp_error( $parsed ) || $parsed['modifier'] !== $roll['modifier'] || count( $parsed['groups'] ) !== count( $roll['groups'] ) ) { return false; }
	foreach ( $roll['groups'] as $i => $group ) {
		if ( ! is_array( $group ) || array_keys( $group ) !== array( 'sides', 'rolls' ) || ! is_array( $group['rolls'] ) ||
			array_values( $group['rolls'] ) !== $group['rolls'] || $parsed['groups'][ $i ]['sides'] !== $group['sides'] ||
			$parsed['groups'][ $i ]['count'] !== count( $group['rolls'] ) ) { return false; }
		foreach ( $group['rolls'] as $value ) { if ( ! is_int( $value ) || $value < 1 || $value > $group['sides'] ) { return false; } }
	}
	$total = ps_pen_paper_dice_total( $roll['groups'], $roll['modifier'] );
	return ! is_wp_error( $total ) && $total === $roll['total'];
}

// Shared contexts read raw basis values, not its independent inventory modifiers.
function ps_pen_paper_item_shared_aliases( $universe_id, $basis_id ) {
	$aliases = array();
	foreach ( get_posts( array( 'post_type' => 'pspp_character', 'post_status' => 'private', 'posts_per_page' => -1 ) ) as $post ) {
		$raw = get_post_meta( $post->ID, '_pspp_character', true );
		if ( is_array( $raw ) && isset( $raw['context'] ) && 'shared' === ( $raw['context']['mode'] ?? null ) &&
			$universe_id === ( $raw['context']['universe_id'] ?? null ) && $basis_id === ( $raw['context']['source_id'] ?? null ) ) { $aliases[] = $post; }
	}
	return $aliases;
}

function ps_pen_paper_with_item_character_locks( $scope, $characters, $callback ) {
	$ids = array();
	$scopes = array( (int) $scope->ID );
	$contexts = array();
	if ( 'pspp_universe' === $scope->post_type ) {
		$aliases = array();
		foreach ( $characters as $character ) { $aliases = array_merge( $aliases, ps_pen_paper_item_shared_aliases( (int) $scope->ID, (int) $character->ID ) ); }
		$characters = array_merge( $characters, $aliases );
	}
	foreach ( $characters as $character ) {
		$ids[] = (int) $character->ID;
		$parent = ps_pen_paper_record_post( $character->post_parent );
		if ( ! $parent || ! in_array( $parent->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) ) { return ps_pen_paper_equipment_error( 'invalid_context' ); }
		$scopes[] = (int) $parent->ID;
		$raw = ps_pen_paper_raw_character_state( $character->ID );
		if ( is_wp_error( $raw ) ) { return $raw; }
		if ( array_key_exists( 'context', $raw ) ) {
			$valid = ps_pen_paper_validate_context( $raw['context'], ps_pen_paper_get_rules( $parent->ID ) );
			if ( is_wp_error( $valid ) ) { return $valid; }
		}
		$contexts[ $character->ID ] = $raw['context'] ?? null;
		if ( isset( $raw['context'] ) && 'shared' === ( $raw['context']['mode'] ?? null ) ) {
			$ids[] = (int) $raw['context']['source_id'];
			$scopes[] = (int) $raw['context']['universe_id'];
		}
	}
	$scopes = array_values( array_unique( $scopes ) );
	sort( $scopes, SORT_NUMERIC );
	$ids = array_values( array_unique( $ids ) );
	sort( $ids, SORT_NUMERIC );
	$lock_scopes = function ( $index ) use ( &$lock_scopes, $scopes, $callback, $contexts ) {
		if ( ! isset( $scopes[ $index ] ) ) {
			foreach ( $scopes as $scope_id ) { clean_post_cache( $scope_id ); }
			foreach ( $contexts as $id => $context ) {
				$current = ps_pen_paper_raw_character_state( $id );
				if ( is_wp_error( $current ) ) { return $current; }
				if ( ( $current['context'] ?? null ) !== $context ) { return ps_pen_paper_equipment_error( 'conflict' ); }
			}
			return $callback();
		}
		return ps_pen_paper_scope_lock( $scopes[ $index ], function () use ( &$lock_scopes, $index ) { return $lock_scopes( $index + 1 ); } );
	};
	return ps_pen_paper_with_character_locks( $ids, function () use ( $lock_scopes ) { return $lock_scopes( 0 ); } );
}

function ps_pen_paper_validate_item_uses( $uses ) {
	if ( ! is_array( $uses ) || array_keys( $uses ) !== array( 'pending', 'effects', 'receipts' ) ) { return false; }
	foreach ( $uses as $rows ) { if ( ! is_array( $rows ) || count( $rows ) > 1000 ) { return false; } }
	foreach ( $uses['pending'] as $uuid => $request ) {
		if ( ! is_string( $uuid ) || ! wp_is_uuid( $uuid ) || ! is_array( $request ) ||
			array_keys( $request ) !== array( 'context', 'condition', 'round', 'actor_id' ) ||
			! in_array( $request['context'], array( 'game', 'profile' ), true ) ||
			! in_array( $request['condition'], array( 'approval', 'round' ), true ) ||
			! is_int( $request['round'] ) || $request['round'] < 0 ||
			! is_int( $request['actor_id'] ) || $request['actor_id'] < 1 ) { return false; }
	}
	foreach ( $uses['effects'] as $uuid => $effect ) {
		if ( ! is_string( $uuid ) || ! wp_is_uuid( $uuid ) || ! is_array( $effect ) ||
			array_keys( $effect ) !== array( 'name', 'deltas', 'types', 'temporary', 'expires', 'ended' ) ||
			! is_string( $effect['name'] ) || strlen( $effect['name'] ) > 200 ||
			! is_bool( $effect['temporary'] ) || ! is_bool( $effect['ended'] ) ||
			! is_int( $effect['expires'] ) || $effect['expires'] < 0 ||
			( ! $effect['temporary'] && ( $effect['ended'] || $effect['expires'] ) ) ||
			! is_array( $effect['deltas'] ) || ! $effect['deltas'] || count( $effect['deltas'] ) > 30 ||
			! is_array( $effect['types'] ) || array_keys( $effect['types'] ) !== array_keys( $effect['deltas'] ) ) { return false; }
		foreach ( $effect['deltas'] as $id => $delta ) {
			if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_int( $delta ) || 0 === $delta || abs( $delta ) > 1000000 ||
				! in_array( $effect['types'][ $id ], array( 'attribute', 'number', 'resource' ), true ) ) { return false; }
		}
	}
	foreach ( $uses['receipts'] as $uuid => $receipt ) {
		$keys = array( 'context', 'outcome', 'total', 'threshold', 'round', 'actor_id' );
		if ( is_array( $receipt ) && array_key_exists( 'roll', $receipt ) ) { $keys[] = 'roll'; }
		if ( is_array( $receipt ) && array_key_exists( 'result', $receipt ) ) { $keys[] = 'result'; }
		if ( is_array( $receipt ) && array_key_exists( 'physics', $receipt ) ) { $keys[] = 'physics'; }
		if ( is_array( $receipt ) && array_key_exists( 'physics_skipped', $receipt ) ) { $keys[] = 'physics_skipped'; }
		if ( is_array( $receipt ) && array_key_exists( 'entry_tag', $receipt ) ) { $keys[] = 'entry_tag'; }
		if ( is_array( $receipt ) && array_key_exists( 'physics_filter', $receipt ) ) { $keys[] = 'physics_filter'; }
		if ( ! is_string( $uuid ) || ! wp_is_uuid( $uuid ) || ! is_array( $receipt ) ||
			array_keys( $receipt ) !== $keys ||
			! in_array( $receipt['context'], array( 'game', 'profile' ), true ) ||
			! in_array( $receipt['outcome'], array( 'applied', 'failed', 'consumed_failed', 'rejected' ), true ) ||
			( null !== $receipt['total'] && ! is_int( $receipt['total'] ) ) ||
			! is_int( $receipt['threshold'] ) || abs( $receipt['threshold'] ) > 1000000 ||
			! is_int( $receipt['round'] ) || $receipt['round'] < 0 ||
			! is_int( $receipt['actor_id'] ) || $receipt['actor_id'] < 1 ||
			( isset( $receipt['roll'] ) && ! ps_pen_paper_validate_item_use_roll( $receipt['roll'] ) ) ) { return false; }
		if ( array_key_exists( 'entry_tag', $receipt ) && ( ! is_string( $receipt['entry_tag'] ) || ! wp_is_uuid( $receipt['entry_tag'] ) ||
			( ! isset( $receipt['physics'] ) && ! isset( $receipt['physics_skipped'] ) ) ) ) { return false; }
		if ( isset( $receipt['physics_skipped'] ) && ( true !== $receipt['physics_skipped'] || 'applied' !== $receipt['outcome'] || isset( $receipt['physics'] ) ) ) { return false; }
		if ( array_key_exists( 'physics_filter', $receipt ) && ( ! isset( $receipt['physics_skipped'] ) ||
			! ps_pen_paper_valid_skipped_item_physics( $receipt['physics_filter'] ) ||
			( isset( $receipt['entry_tag'] ) && $receipt['entry_tag'] !== $receipt['physics_filter']['entry_tag'] ) ||
			( isset( $receipt['physics_filter']['binding']['formula']['trigger_definition']['definition']['entry_tag'] ) && ! isset( $receipt['entry_tag'] ) ) ) ) { return false; }
		if ( array_key_exists( 'physics', $receipt ) && ( 'applied' !== $receipt['outcome'] || ! is_array( $receipt['physics'] ) ||
			! ps_pen_paper_valid_item_physics( array( 'formula_id' => $receipt['physics']['formula_id'] ?? null, 'formula' => $receipt['physics']['formula'] ?? null ) ) ||
			! ps_pen_paper_valid_physics_execution_event( array( 'visibility' => 'gm', 'recipient_id' => 0,
				'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(), 'physics' => $receipt['physics'] ) ) ) ) { return false; }
		if ( isset( $receipt['physics']['formula']['trigger_definition']['definition']['entry_tag'] ) &&
			( $receipt['entry_tag'] ?? null ) !== $receipt['physics']['formula']['trigger_definition']['definition']['entry_tag'] ) { return false; }
		if ( isset( $receipt['physics']['item_sources'] ) ) {
			foreach ( $receipt['physics']['item_sources'] as $source ) {
				if ( 'used_item' === $receipt['physics']['formula']['terms'][ $source['term_index'] ]['type'] && $source['instance_id'] !== $uuid ) { return false; }
			}
		}
		if ( array_key_exists( 'result', $receipt ) ) {
			$result = $receipt['result'];
			if ( ! is_array( $result ) || array_keys( $result ) !== array( 'instance_id', 'name', 'label', 'min', 'max', 'consume', 'text' ) ||
				! is_string( $result['instance_id'] ) || ! wp_is_uuid( $result['instance_id'] ) ||
				! is_string( $result['name'] ) || strlen( $result['name'] ) > 200 ||
				! is_string( $result['label'] ) || '' === $result['label'] || strlen( $result['label'] ) > 200 ||
				! is_int( $result['min'] ) || ! is_int( $result['max'] ) ||
				( 'rejected' !== $receipt['outcome'] && ( ! is_int( $receipt['total'] ) || $receipt['total'] < $result['min'] || $receipt['total'] > $result['max'] ) ) ||
				( 'rejected' === $receipt['outcome'] && null !== $receipt['total'] ) ||
				! is_bool( $result['consume'] ) || ! is_string( $result['text'] ) || strlen( $result['text'] ) > 2000 ) { return false; }
		}
	}
	return true;
}

function ps_pen_paper_apply_item_effects( $scope, $character, $state, $gear ) {
	$uses = isset( $gear['uses'] ) ? $gear['uses'] : ps_pen_paper_empty_item_uses();
	if ( ! ps_pen_paper_validate_item_uses( $uses ) ) { return ps_pen_paper_equipment_error(); }
	$fields = ps_pen_paper_item_effect_fields( ps_pen_paper_get_rules( $scope->ID ) );
	$totals = array();
	foreach ( $uses['effects'] as $effect ) {
		if ( $effect['ended'] || ! $effect['temporary'] ) { continue; }
		foreach ( $effect['deltas'] as $id => $delta ) {
			if ( ! isset( $fields[ $id ] ) || $effect['types'][ $id ] !== $fields[ $id ]['type'] ) { return ps_pen_paper_equipment_error( 'effect_field_changed' ); }
			// Resource changes are native so ordinary costs can spend restored values.
			if ( 'resource' === $fields[ $id ]['type'] ) { continue; }
			$totals[ $id ] = ( isset( $totals[ $id ] ) ? $totals[ $id ] : 0 ) + $delta;
		}
	}
	foreach ( $totals as $id => $delta ) {
		if ( ! $state['active'] || ! isset( $state['active']['values'][ $id ] ) ) { return ps_pen_paper_equipment_error(); }
		$resource = 'resource' === $fields[ $id ]['type'];
		$current = $resource ? ( $state['active']['values'][ $id ]['current'] ?? null ) : $state['active']['values'][ $id ];
		if ( ! is_int( $current ) ) { return ps_pen_paper_equipment_error(); }
		$value = $current + $delta;
		$maximum = $resource ? min( $fields[ $id ]['max'], $state['active']['values'][ $id ]['maximum'] ) : $fields[ $id ]['max'];
		if ( $value < $fields[ $id ]['min'] || $value > $maximum ) { return ps_pen_paper_equipment_error( 'effect_range' ); }
		if ( $resource ) { $state['active']['values'][ $id ]['current'] = $value; }
		else { $state['active']['values'][ $id ] = $value; }
	}
	$state['item_effects'] = array( 'revision' => $gear['revision'], 'modifiers' => $totals );
	return $state;
}

function ps_pen_paper_validate_item_action_policy( $policy ) {
	return is_array( $policy ) && array_keys( $policy ) === array( 'revision', 'enabled', 'during_active', 'equip', 'use' ) &&
		is_int( $policy['revision'] ) && $policy['revision'] >= 0 && is_bool( $policy['enabled'] ) && is_bool( $policy['during_active'] ) &&
		in_array( $policy['equip'], array( 'allow', 'deny', 'approval' ), true ) && in_array( $policy['use'], array( 'allow', 'deny', 'approval' ), true );
}

function ps_pen_paper_item_action_policy( $scope ) {
	$value = get_post_meta( $scope->ID, '_pspp_item_action_policy', true );
	if ( '' === $value ) { return array( 'revision' => 0, 'enabled' => false, 'during_active' => false, 'equip' => 'deny', 'use' => 'deny' ); }
	return ps_pen_paper_validate_item_action_policy( $value ) ? $value : ps_pen_paper_equipment_error( 'invalid_action_policy' );
}

function ps_pen_paper_character_sitting_out( $campaign, $character_id ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_get_character( $campaign, $character_id ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$gear = ps_pen_paper_gear_state( $character_id );
	$round = ps_pen_paper_game_round( $campaign->ID );
	if ( is_wp_error( $gear ) || is_wp_error( $round ) ) { return is_wp_error( $gear ) ? $gear : $round; }
	foreach ( $gear['uses']['pending'] ?? array() as $request ) {
		if ( 'game' === $request['context'] && 'round' === $request['condition'] && $round['round'] <= $request['round'] ) { return true; }
	}
	return false;
}

function ps_pen_paper_require_character_game_action( $campaign, $character_id, $condition_access = array() ) {
	$round = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	if ( $round && 'active' !== $round['status'] ) {
		return ps_pen_paper_play_error( __( 'Spielaktionen sind erst nach dem Spielstart und nicht während einer Pause möglich.', 'ps-pen-paper' ) );
	}
	if ( $round && ! in_array( (int) $character_id, array_column( array_filter( $round['participants'], static function ( $participant ) { return $participant['active']; } ), 'character_id' ), true ) ) {
		return ps_pen_paper_play_error( __( 'Dieser Charakter nimmt nicht an der laufenden Runde teil.', 'ps-pen-paper' ) );
	}
	$allowed = ps_pen_paper_require_character_conditions( $campaign, $character_id, 'actions', $condition_access['allows'] ?? array(), $condition_access['requires'] ?? array() );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$blocked = ps_pen_paper_character_sitting_out( $campaign, $character_id );
	return is_wp_error( $blocked ) ? $blocked : ( $blocked ? new WP_Error( 'character_sitting_out', __( 'Dieser Charakter setzt für einen Gegenstandsverbrauch die aktuelle Spielrunde aus. Erst die ausdrücklich weitergezählte Spielrunde gibt Spielaktionen wieder frei.', 'ps-pen-paper' ), array( 'status' => 409 ) ) : true );
}

// Context is supplied by the server dispatcher after verifying its signed profile action.
// Never derive it from a URL, shortcode, hidden field, or submitted context value.
function ps_pen_paper_item_action_permission( $scope, $context, $kind, $entries = array(), $character_id = 0 ) {
	if ( ! in_array( $context, array( 'game', 'profile' ), true ) || ! in_array( $kind, array( 'equip', 'use' ), true ) ) { return ps_pen_paper_equipment_error( 'invalid_action_context' ); }
	if ( 'game' === $context ) { return 'allow'; }
	$policy = ps_pen_paper_item_action_policy( $scope );
	$round = ps_pen_paper_game_round( $scope->ID );
	if ( is_wp_error( $policy ) || is_wp_error( $round ) ) { return is_wp_error( $policy ) ? $policy : $round; }
	if ( ! $policy['enabled'] || ( $round['active'] && ! $policy['during_active'] ) ) { return ps_pen_paper_equipment_error( 'outside_game_denied' ); }
	if ( 'pspp_universe' === $scope->post_type && ! $policy['during_active'] && $character_id ) {
		foreach ( ps_pen_paper_item_shared_aliases( (int) $scope->ID, (int) $character_id ) as $alias ) {
			$round_state = ps_pen_paper_play_round( (int) $alias->post_parent );
			if ( is_wp_error( $round_state ) ) { return $round_state; }
			if ( $round_state && ! ps_pen_paper_play_participant( $round_state, (int) $alias->post_author ) ) { continue; }
			$play = ps_pen_paper_game_round( (int) $alias->post_parent );
			if ( is_wp_error( $play ) ) { return $play; }
			if ( $play['active'] ) { return ps_pen_paper_equipment_error( 'outside_game_denied' ); }
		}
	}
	$choices = array( $policy[ $kind ] );
	foreach ( $entries as $entry ) {
		if ( isset( $entry['outside'] ) && 'inherit' !== $entry['outside'] ) { $choices[] = $entry['outside']; }
	}

	if ( in_array( 'deny', $choices, true ) ) { return ps_pen_paper_equipment_error( 'outside_game_denied' ); }
	return in_array( 'approval', $choices, true ) ? 'approval' : 'allow';
}

function ps_pen_paper_equipment_action_permission( $campaign, $context, $before, $after, $character_id = 0 ) {
	$schema = ps_pen_paper_equipment_schema( $campaign );
	if ( is_wp_error( $schema ) ) { return $schema; }
	$entries = array();
	foreach ( array_unique( array_merge( array_keys( $before['slots'] ), array_keys( $after['slots'] ) ) ) as $slot ) {
		$old = $before['slots'][ $slot ] ?? null;
		$new = $after['slots'][ $slot ] ?? null;
		if ( $old === $new ) { continue; }
		if ( ! isset( $schema['slots'][ $slot ] ) ) { return ps_pen_paper_equipment_error(); }
		$entries[] = $schema['slots'][ $slot ];
		if ( $old ) { $entries[] = $before['items'][ $old ]['item']; }
		if ( $new ) { $entries[] = $after['items'][ $new ]['item']; }
	}
	return ps_pen_paper_item_action_permission( $campaign, $context, 'equip', $entries, $character_id );
}

function ps_pen_paper_save_item_action_policy( $scope, $input, $revision ) {
	return ps_pen_paper_atomic_event( $scope->ID, function () use ( $scope, $input, $revision ) {
		if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
		$before = ps_pen_paper_item_action_policy( $scope );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( ! is_string( $revision ) || $revision !== (string) $before['revision'] || ! is_array( $input ) ) { return ps_pen_paper_equipment_error( 'conflict' ); }
		foreach ( array( 'enabled', 'during_active' ) as $key ) {
			if ( array_key_exists( $key, $input ) && 'yes' !== $input[ $key ] ) { return ps_pen_paper_equipment_error(); }
		}
		$after = array( 'revision' => $before['revision'] + 1, 'enabled' => isset( $input['enabled'] ) && 'yes' === $input['enabled'],
			'during_active' => isset( $input['during_active'] ) && 'yes' === $input['during_active'], 'equip' => $input['equip'] ?? null, 'use' => $input['use'] ?? null );
		if ( ! ps_pen_paper_validate_item_action_policy( $after ) ) { return ps_pen_paper_equipment_error(); }
		return ps_pen_paper_write_document_event( $scope->ID, $scope->ID, '_pspp_item_action_policy', $before, $after,
			array( 'kind' => 'item_action_policy', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $scope->ID )['revision'] ), false );
	} );
}

function ps_pen_paper_use_item_with_physics_locks( $scope, $character, $operation, $input, $revision, $context, $raw ) {
	$link = 'pspp_universe' === $scope->post_type ? null : ps_pen_paper_get_universe_link( (int) $scope->ID );
	if ( is_wp_error( $link ) ) { return $link; }
	$universe_id = 'pspp_universe' === $scope->post_type ? (int) $scope->ID : ( $link['universe_id'] ?? 0 );
	$universe = $universe_id ? ps_pen_paper_get_universe( $universe_id ) : null;
	if ( ! $universe || ps_pen_paper_character_schema( ps_pen_paper_get_rules( $scope->ID ) ) !== ps_pen_paper_character_schema( ps_pen_paper_get_rules( $universe_id ) ) ) {
		return new WP_Error( 'physics_campaign_rules', __( 'Der Gegenstand benötigt ein zugeordnetes Universum mit passenden Charakterfeldern. Es wurde nichts verändert.', 'ps-pen-paper' ) );
	}
	$base_id = 'pspp_universe' === $scope->post_type ? (int) $character->ID : ( 'shared' === ( $raw['context']['mode'] ?? null ) ? $raw['context']['source_id'] : 0 );
	$aliases = $base_id ? ps_pen_paper_physics_shared_sources( $universe_id, array( $base_id ) ) : array();
	if ( is_wp_error( $aliases ) ) { return $aliases; }
	$locks = array_merge( array( (int) $scope->ID, (int) $character->ID, $universe_id ), array_keys( $aliases ) );
	if ( $base_id ) { $locks[] = (int) $base_id; }
	try {
		return ps_pen_paper_adventure_action_transaction( $scope, $locks, (int) $character->ID, function () use ( $scope, $character, $operation, $input, $revision, $context, $raw, $universe, $base_id, $aliases ) {
			$link = 'pspp_universe' === $scope->post_type ? null : ps_pen_paper_get_universe_link( (int) $scope->ID );
			if ( ! ps_pen_paper_get_universe( (int) $universe->ID ) || is_wp_error( $link ) || ( null !== $link && $link['universe_id'] !== (int) $universe->ID ) ||
				ps_pen_paper_character_schema( ps_pen_paper_get_rules( $scope->ID ) ) !== ps_pen_paper_character_schema( ps_pen_paper_get_rules( $universe->ID ) ) ) { return ps_pen_paper_physics_conflict(); }
			$current = ps_pen_paper_raw_character_state( (int) $character->ID );
			if ( is_wp_error( $current ) ) { return $current; }
			if ( ( $current['context'] ?? null ) !== ( $raw['context'] ?? null ) ) { return ps_pen_paper_physics_conflict(); }
			$current_aliases = $base_id ? ps_pen_paper_physics_shared_sources( (int) $universe->ID, array( $base_id ) ) : array();
			if ( is_wp_error( $current_aliases ) ) { return $current_aliases; }
			if ( $current_aliases !== $aliases ) { return ps_pen_paper_physics_conflict(); }
			return ps_pen_paper_use_item_locked( $scope, (int) $character->ID, $operation, $input, $revision, $context, array( 'universe' => $universe, 'aliases' => $aliases ) );
		} );
	} finally {
		foreach ( $locks as $id ) { clean_post_cache( $id ); }
	}
}

// The item action already holds the required locks and transaction.
function ps_pen_paper_execute_automatic_physics_locked( $scope, $character, $raw, $gear, $binding, $context, $npc = null, $used_item_id = null ) {
	if ( ( null === $npc ? ! ps_pen_paper_valid_item_physics( $binding ) : ! ps_pen_paper_valid_reaction_physics( $binding, $npc ) ) ||
		! is_array( $context ) || ! isset( $context['universe'], $context['aliases'] ) ) { return ps_pen_paper_physics_conflict(); }
	$universe = $context['universe'];
	$participants = array( 'actor' => (int) $character->ID );
	$formula = $binding['formula'];
	$rules = ps_pen_paper_get_rules( $scope->ID );
	$terms = array_values( array_filter( $formula['terms'], static function ( $term ) { return ! in_array( $term['type'], array( 'npc_value', 'used_item' ), true ); } ) );
	$fields = $terms ? ps_pen_paper_physics_resolve_fields_in_scope( $universe, $scope, $terms, $participants ) : array();
	if ( is_wp_error( $fields ) ) { return $fields; }
	foreach ( $formula['terms'] as $term ) {
		if ( 'npc_value' === $term['type'] ) { $fields[ ps_pen_paper_universe_physics_field_key( $term ) ] = $npc['value']['value']; }
		if ( 'used_item' === $term['type'] ) {
			$value = $gear['active']['items'][ $used_item_id ]['item']['properties'][ $term['value'] ] ?? null;
			if ( ! is_string( $value ) || ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) || abs( (int) $value ) > 1000000 ) {
				return new WP_Error( 'physics_used_item_source_missing', __( 'Der verwendete Gegenstand enthält die benötigte ganzzahlige Eigenschaft nicht. Es wurde nichts verändert.', 'ps-pen-paper' ) );
			}
			$fields[ ps_pen_paper_universe_physics_field_key( $term ) ] = (int) $value;
		}
	}
	$result = ps_pen_paper_universe_physics_calculate( $formula['terms'], array(), $rules['dice'], $fields );
	if ( is_wp_error( $result ) ) { return $result; }
	$effects = ps_pen_paper_physics_simulate_effects( $scope, $formula, $participants, $result['total'] );
	if ( is_wp_error( $effects ) ) { return $effects; }
	$token = wp_generate_uuid4();
	$physics = array( 'id' => $token, 'formula_id' => $binding['formula_id'], 'formula' => $formula,
		'result' => $result, 'effects' => $effects['steps'] );
	$item_sources = array();
	foreach ( $formula['terms'] as $index => $term ) {
		if ( ! in_array( $term['type'], array( 'actor_item', 'used_item' ), true ) ) { continue; }
		$instance = 'used_item' === $term['type'] ? $used_item_id : ( $gear['active']['slots'][ $term['slot'] ] ?? null );
		if ( ! $instance || ! isset( $gear['active']['items'][ $instance ]['item']['name'] ) ) { return ps_pen_paper_physics_conflict(); }
		$item_sources[] = array( 'term_index' => $index, 'instance_id' => $instance, 'name' => $gear['active']['items'][ $instance ]['item']['name'] );
	}
	if ( $item_sources ) { $physics['item_sources'] = $item_sources; }
	$npc_sources = array();
	foreach ( $formula['terms'] as $index => $term ) {
		if ( 'npc_value' === $term['type'] ) {
			$npc_sources[] = array( 'term_index' => $index, 'name' => $npc['name'], 'revision' => $binding['npc_revision'], 'level' => null );
		}
	}
	if ( $npc_sources ) { $physics['npc_sources'] = $npc_sources; }
	$event = array( 'version' => 1, 'kind' => 'physics_executed', 'visibility' => 'gm', 'recipient_id' => 0,
		'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $scope->ID,
		'before' => array( 'revision' => 0 ), 'after' => array( 'revision' => 0 ), 'fields' => array(), 'rules_revision' => $rules['revision'], 'physics' => $physics );
	if ( ! ps_pen_paper_valid_physics_execution_event( $event ) ) { return ps_pen_paper_physics_conflict(); }
	$shared_bases = array();
	if ( 'shared' === ( $raw['context']['mode'] ?? null ) ) {
		$base_id = $raw['context']['source_id'];
		$base = ps_pen_paper_get_character( $universe, $base_id );
		$base_state = $base ? ps_pen_paper_raw_character_state( $base_id ) : null;
		if ( ! $base || is_wp_error( $base_state ) || ! $base_state['active'] || null !== $base_state['pending'] || isset( $base_state['context'] ) ) {
			return ps_pen_paper_physics_conflict();
		}
		$shared_bases[ $base_id ] = array( 'character_id' => (int) $character->ID, 'state' => $base_state );
	}
	$event_ids = array();
	try {
		if ( $effects['met'] ) {
			$written = ps_pen_paper_write_physics_states_locked( $scope, $universe, array( (int) $character->ID => $raw ), $effects, $participants, $shared_bases, $token, $event_ids );
			if ( is_wp_error( $written ) ) { return $written; }
			foreach ( $context['aliases'] as $id => $alias ) {
				$alias_scope = ps_pen_paper_record_post( $alias['scope_id'] );
				$alias_character = ps_pen_paper_record_post( $id );
				$state = ps_pen_paper_resolve_character_state( $alias_scope, $alias_character, false );
				if ( is_wp_error( $state ) ) { return $state; }
				$valid = ps_pen_paper_context_snapshot( $state['active'], $alias['rules'] );
				if ( is_wp_error( $valid ) ) { return $valid; }
				if ( $valid !== $state['active'] ) { return ps_pen_paper_physics_conflict(); }
				$valid = ps_pen_paper_check_character_gear( $alias_scope, $alias_character, $state['active'], true );
				if ( is_wp_error( $valid ) ) { return $valid; }
				$valid = ps_pen_paper_resolve_character_state( $alias_scope, $alias_character );
				if ( is_wp_error( $valid ) ) { return $valid; }
			}
			if ( $shared_bases ) {
				$base_state = ps_pen_paper_resolve_character_state( $universe, $base, false );
				if ( is_wp_error( $base_state ) ) { return $base_state; }
				$valid = ps_pen_paper_check_character_gear( $universe, $base, $base_state['active'], false );
				if ( is_wp_error( $valid ) ) { return $valid; }
			}
		}
		$record = ps_pen_paper_insert_record( 'pspp_event', (int) $scope->ID, array(
			'_pspp_event' => $event, '_pspp_visibility' => 'gm', '_pspp_recipient' => '0', '_pspp_actor' => (string) get_current_user_id(),
		) );
		if ( is_wp_error( $record ) ) { return $record; }
		$event_ids[] = $record;
		$roll_event = ps_pen_paper_write_physics_roll_event_locked( $scope, $formula, $result, (int) $character->post_author, $event_ids );
		if ( is_wp_error( $roll_event ) ) { return $roll_event; }
		$output = ps_pen_paper_write_physics_output_event_locked( $scope, $physics, $participants, (int) $character->post_author, $event_ids );
		if ( is_wp_error( $output ) ) { return $output; }
		return $physics;
	} finally {
		foreach ( $event_ids as $id ) { clean_post_cache( $id ); }
	}
}

function ps_pen_paper_use_item( $campaign, $character_id, $operation, $input, $revision, $context = 'game' ) {
	$character = ps_pen_paper_get_character( $campaign, $character_id );
	$allowed = ps_pen_paper_require_equipment_character_scope( $campaign, $character, $context );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	if ( 'pspp_universe' === $campaign->post_type && 'game' === $context && ps_pen_paper_can_manage_character_scope( $campaign ) &&
		in_array( $operation, array( 'review_item_use', 'end_item_effect' ), true ) ) { $context = 'profile'; }
	if ( 'pspp_universe' === $campaign->post_type && 'profile' !== $context ) { return ps_pen_paper_equipment_error( 'invalid_action_context' ); }
	$write = function () use ( $campaign, $character_id, $operation, $input, $revision, $context ) {
		$raw = ps_pen_paper_raw_character_state( $character_id );
		$source_id = ! is_wp_error( $raw ) ? ( $raw['context']['source_id'] ?? 0 ) : 0;
		clean_post_cache( $campaign->ID );
		if ( ! is_wp_error( $raw ) && isset( $raw['context']['universe_id'] ) ) { clean_post_cache( $raw['context']['universe_id'] ); }
		try {
			return ps_pen_paper_atomic_event( $character_id, function () use ( $campaign, $character_id, $operation, $input, $revision, $context ) {
				return ps_pen_paper_use_item_locked( $campaign, $character_id, $operation, $input, $revision, $context );
			} );
		} finally {
			clean_post_cache( $character_id );
			if ( $source_id ) { clean_post_cache( $source_id ); }
		}
	};
	$raw = ps_pen_paper_raw_character_state( $character_id );
	if ( is_wp_error( $raw ) ) { return $raw; }
	if ( array_key_exists( 'context', $raw ) ) {
		$valid = ps_pen_paper_validate_context( $raw['context'], ps_pen_paper_get_rules( $campaign->ID ) );
		if ( is_wp_error( $valid ) ) { return $valid; }
	}
	if ( in_array( $operation, array( 'use_item', 'review_item_use' ), true ) && is_array( $input ) && isset( $input['instance_id'] ) && is_string( $input['instance_id'] ) ) {
		$gear = ps_pen_paper_gear_state( $character_id );
		if ( is_wp_error( $gear ) ) { return $gear; }
		if ( isset( $gear['active']['items'][ $input['instance_id'] ]['item']['use_rule']['physics'] ) ) {
			return ps_pen_paper_use_item_with_physics_locks( $campaign, $character, $operation, $input, $revision, $context, $raw );
		}
	}
	if ( 'pspp_universe' === $campaign->post_type ) { return ps_pen_paper_with_item_character_locks( $campaign, array( $character ), $write ); }
	return isset( $raw['context'] ) && 'shared' === ( $raw['context']['mode'] ?? null )
		? ps_pen_paper_with_character_context_locks( $campaign->ID, $character_id, $raw['context']['source_id'], $write )
		: ps_pen_paper_with_character_resource_locks( $campaign, $character, null, $write );
}

function ps_pen_paper_use_item_locked( $campaign, $character_id, $operation, $input, $revision, $context, $physics_context = null ) {
	if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { return $gate; }
	$character = ps_pen_paper_get_character( $campaign, $character_id );
	$allowed = ps_pen_paper_require_equipment_character_scope( $campaign, $character, $context );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	if ( ( 'pspp_universe' === $campaign->post_type && 'profile' !== $context ) ||
		! in_array( $context, array( 'game', 'profile' ), true ) || ! is_array( $input ) ||
		! isset( $input['instance_id'] ) || ! is_string( $input['instance_id'] ) || ! wp_is_uuid( $input['instance_id'] ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$is_gm = ps_pen_paper_can_manage_character_scope( $campaign );
	if ( ! $is_gm && (int) $character->post_author !== get_current_user_id() ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	if ( ! $is_gm && 'gm_only' === ps_pen_paper_character_mode( ps_pen_paper_get_rules( $campaign->ID ) ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
	$before = ps_pen_paper_gear_state( $character_id );
	$round = ps_pen_paper_game_round( $campaign->ID );
	if ( is_wp_error( $before ) || is_wp_error( $round ) ) { return is_wp_error( $before ) ? $before : $round; }
	if ( ! is_string( $revision ) || $revision !== (string) $before['revision'] ) { return ps_pen_paper_equipment_error( 'conflict' ); }
	$uuid = $input['instance_id'];
	if ( 'game' === $context && 'use_item' === $operation ) {
		foreach ( $before['uses']['pending'] ?? array() as $pending_uuid => $request ) {
			if ( $pending_uuid !== $uuid && 'round' === $request['condition'] && 'game' === $request['context'] && $round['round'] <= $request['round'] ) { return ps_pen_paper_equipment_error( 'character_sitting_out' ); }
		}
	}
	$raw = ps_pen_paper_raw_character_state( $character_id );
	$resolved = ps_pen_paper_character_state( $campaign, $character, false );
	if ( is_wp_error( $raw ) || is_wp_error( $resolved ) ) { return is_wp_error( $raw ) ? $raw : $resolved; }
	if ( ! $resolved['active'] || null !== $raw['pending'] ) { return ps_pen_paper_equipment_error( 'character_pending' ); }
	if ( ! isset( $input['character_revision'], $input['rules_revision'] ) || ! is_string( $input['character_revision'] ) ||
		! is_string( $input['rules_revision'] ) || $input['character_revision'] !== ps_pen_paper_item_use_character_revision( $resolved ) ||
		$input['rules_revision'] !== (string) ps_pen_paper_get_rules( $campaign->ID )['revision'] ) { return ps_pen_paper_equipment_error( 'conflict' ); }
	$policy = ps_pen_paper_item_action_policy( $campaign );
	if ( is_wp_error( $policy ) ) { return $policy; }
	if ( ! isset( $input['round_revision'], $input['policy_revision'] ) || ! is_string( $input['round_revision'] ) || ! is_string( $input['policy_revision'] ) ||
		$input['round_revision'] !== (string) $round['revision'] || $input['policy_revision'] !== (string) $policy['revision'] ) { return ps_pen_paper_equipment_error( 'conflict' ); }
	$after = $before;
	$after['uses'] = isset( $before['uses'] ) ? $before['uses'] : ps_pen_paper_empty_item_uses();
	$uses = &$after['uses'];
	if ( 'end_item_effect' === $operation ) {
		if ( ! $is_gm || ! isset( $uses['effects'][ $uuid ] ) || ! $uses['effects'][ $uuid ]['temporary'] ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
		if ( $uses['effects'][ $uuid ]['ended'] ) { return 0; }
		$ended = ps_pen_paper_write_item_effect_ending( $campaign, $character, $uses['effects'][ $uuid ] );
		if ( is_wp_error( $ended ) ) { return $ended; }
		$uses['effects'][ $uuid ]['ended'] = true;
	} else {
		if ( ! in_array( $operation, array( 'use_item', 'review_item_use' ), true ) || ! isset( $before['active']['items'][ $uuid ] ) ) { return ps_pen_paper_equipment_error( 'item_unavailable' ); }
		if ( isset( $uses['receipts'][ $uuid ] ) ) { return ps_pen_paper_equipment_error( 'item_use_already_resolved' ); }
		$item = $before['active']['items'][ $uuid ]['item'];
		if ( ! isset( $item['use_rule'] ) || ! ps_pen_paper_validate_item_use_rule( $item['use_rule'] ) ) { return ps_pen_paper_equipment_error( 'not_consumable' ); }
		$rule = $item['use_rule'];
		if ( isset( $rule['physics'] ) && null === $physics_context ) { return ps_pen_paper_physics_conflict(); }
		if ( ! ps_pen_paper_validate_item_use_for_rules( $rule, ps_pen_paper_get_rules( $campaign->ID ) ) ) { return ps_pen_paper_equipment_error( 'item_rule_changed' ); }
		$pending = $uses['pending'][ $uuid ] ?? null;
		if ( 'review_item_use' === $operation && $is_gm && $pending ) { $context = $pending['context']; }
		$reject_request = 'review_item_use' === $operation && $is_gm && 'reject' === ( $input['decision'] ?? null );
		if ( ! $reject_request ) {
			$requirement = ps_pen_paper_check_item_requirement( $campaign, $character, $item );
			if ( is_wp_error( $requirement ) ) { return $requirement; }
		}
		$permission = ps_pen_paper_item_action_permission( $campaign, $context, 'use', array( $item ), $character_id );
		if ( is_wp_error( $permission ) ) {
			if ( ! $reject_request ) { return $permission; }
			$permission = 'allow';
		}
		$condition = 'profile' === $context ? ( 'approval' === $permission ? 'approval' : 'immediate' ) : $rule['condition'];
		$reserved = ps_pen_paper_equipment_reserved_items( $campaign, $character_id );
		if ( is_wp_error( $reserved ) ) { return $reserved; }
		if ( ! $reject_request && ( in_array( $uuid, $reserved, true ) || in_array( $uuid, $before['active']['slots'], true ) ||
			( $before['pending'] && in_array( $uuid, $before['pending']['slots'], true ) ) ) ) { return ps_pen_paper_equipment_error( 'item_unavailable' ); }
		$rejected = false;
		if ( 'review_item_use' === $operation ) {
			if ( ! $is_gm || ! $pending || 'approval' !== $pending['condition'] || $pending['context'] !== $context ||
				! isset( $input['decision'] ) || ! in_array( $input['decision'], array( 'approve', 'reject' ), true ) ) { return ps_pen_paper_equipment_error( 'forbidden' ); }
			$rejected = 'reject' === $input['decision'];
		} elseif ( $pending ) {
			if ( $pending['context'] !== $context || $pending['condition'] !== $condition ) { return ps_pen_paper_equipment_error( 'prerequisite_changed' ); }
			if ( 'approval' === $condition || ! $round['active'] || $round['round'] <= $pending['round'] ) { return ps_pen_paper_equipment_error( 'prerequisite_pending' ); }
		} elseif ( in_array( $condition, array( 'approval', 'round' ), true ) ) {
			if ( 'round' === $condition && ! $round['active'] ) { return ps_pen_paper_equipment_error( 'game_session_inactive' ); }
			$uses['pending'][ $uuid ] = array( 'context' => $context, 'condition' => $condition, 'round' => $round['round'], 'actor_id' => get_current_user_id() );
			$after['revision']++;
			return ps_pen_paper_write_item_use_event( $campaign, $character, $before, $after );
		}
		if ( count( $uses['receipts'] ) >= 1000 || count( $uses['effects'] ) >= 1000 ) { return ps_pen_paper_equipment_error( 'item_use_history_full' ); }
		if ( isset( $rule['outcomes'] ) && ! $rejected ) {
			$effective = ps_pen_paper_character_state( $campaign, $character );
			if ( is_wp_error( $effective ) ) { return $effective; }
			$fields = ps_pen_paper_item_use_effect_fields( ps_pen_paper_get_rules( $campaign->ID ) );
			foreach ( $rule['outcomes'] as $outcome ) {
				$progression_check = ps_pen_paper_check_item_experience_change( $campaign, $raw, $resolved, $outcome['effects'] );
				if ( is_wp_error( $progression_check ) ) { return $progression_check; }
				foreach ( $outcome['effects'] as $id => $delta ) {
					$field = $fields[ $id ];
					$resource = 'resource' === $field['type'];
					$values = array( $effective['active']['values'][ $id ] );
					if ( ! $outcome['temporary'] || $resource ) { $values[] = $resolved['active']['values'][ $id ]; }
					foreach ( $values as $value ) {
						$current = $resource ? $value['current'] : $value;
						$max = $resource ? min( $field['max'], $value['maximum'] ) : $field['max'];
						if ( ! is_int( $current ) || $current + $delta < $field['min'] || $current + $delta > $max ) {
							return new WP_Error( 'item_outcome_range', __( 'Mindestens eine mögliche Gegenstandswirkung überschreitet die erlaubten Wertgrenzen. Es wurde nicht gewürfelt und nichts verändert.', 'ps-pen-paper' ) );
						}
					}
				}
			}
		}
		$total = null;
		$rolled = null;
		$passed = ! $rejected;
		if ( ( 'test' === $condition || ( 'profile' === $context && isset( $rule['outcomes'] ) ) ) && ! $rejected ) {
			$total = 0;
			if ( '' !== $rule['expression'] ) {
				$parsed = ps_pen_paper_parse_dice( $rule['expression'], ps_pen_paper_get_rules( $campaign->ID )['dice'] );
				if ( is_wp_error( $parsed ) ) { return $parsed; }
				$rolled = ps_pen_paper_evaluate_dice( $parsed );
				$total = $rolled['total'];
			}
			if ( '' !== $rule['attribute'] ) {
				$state = ps_pen_paper_character_state( $campaign, $character );
				if ( is_wp_error( $state ) ) { return $state; }
				$fields = ps_pen_paper_item_effect_fields( ps_pen_paper_get_rules( $campaign->ID ) );
				if ( ! isset( $fields[ $rule['attribute'] ], $state['active']['values'][ $rule['attribute'] ] ) || 'resource' === $fields[ $rule['attribute'] ]['type'] || ! is_int( $state['active']['values'][ $rule['attribute'] ] ) ) { return ps_pen_paper_equipment_error(); }
				$total += $state['active']['values'][ $rule['attribute'] ];
			}
			$passed = $total >= $rule['threshold'];
		}
		$attempt_id = $uuid;
		$result = null;
		if ( isset( $rule['outcomes'] ) && $rejected ) {
			$attempt_id = wp_generate_uuid4();
			$consume = false;
			$result = array( 'instance_id' => $uuid, 'name' => $item['name'], 'label' => __( 'Abgelehnt', 'ps-pen-paper' ),
				'min' => 0, 'max' => 0, 'consume' => false, 'text' => '' );
		} elseif ( isset( $rule['outcomes'] ) ) {
			$matched = null;
			foreach ( $rule['outcomes'] as $outcome ) { if ( $total >= $outcome['min'] && $total <= $outcome['max'] ) { $matched = $outcome; break; } }
			if ( null === $matched ) { return ps_pen_paper_equipment_error( 'item_rule_changed' ); }
			$attempt_id = wp_generate_uuid4();
			$passed = true;
			$consume = $matched['consume'];
			$rule['effects'] = $matched['effects']; $rule['temporary'] = $matched['temporary']; $rule['rounds'] = $matched['rounds'];
			$text = $matched['texts'] ? $matched['texts'][ wp_rand( 0, count( $matched['texts'] ) - 1 ) ] : '';
			$result = array( 'instance_id' => $uuid, 'name' => $item['name'], 'label' => $matched['label'],
				'min' => $matched['min'], 'max' => $matched['max'], 'consume' => $consume, 'text' => $text );
		} else {
			$consume = $passed || ( ! $rejected && 'consume' === $rule['failure'] );
		}
		$uses['receipts'][ $attempt_id ] = array( 'context' => $context, 'outcome' => $rejected ? 'rejected' : ( $passed ? 'applied' : ( $consume ? 'consumed_failed' : 'failed' ) ),
			'total' => $total, 'threshold' => $rule['threshold'], 'round' => $round['round'], 'actor_id' => get_current_user_id(), 'roll' => $rolled );
		if ( null !== $result ) { $uses['receipts'][ $attempt_id ]['result'] = $result; }
		if ( $passed && isset( $rule['physics'] ) ) {
			$entry_tag = $item['entry_tag'] ?? null;
			if ( null === $entry_tag && isset( $rule['physics']['formula']['trigger_definition']['definition']['entry_tag'] ) ) {
				$entry_tag = ps_pen_paper_legacy_item_entry_tag( $campaign, $physics_context['universe'], $before['active']['items'][ $uuid ] );
				if ( is_wp_error( $entry_tag ) ) { return $entry_tag; }
			}
			$matches = ps_pen_paper_physics_matches_game_event( 'item_use', $rule['physics']['formula'], $item['tags'] ?? array(), $item['properties'], null, null, $item['kind'], $item['categories'] ?? array(), $entry_tag );
			if ( is_wp_error( $matches ) ) { return $matches; }
			if ( $matches ) {
				$physics = ps_pen_paper_execute_automatic_physics_locked( $campaign, $character, $raw, $before, $rule['physics'], $physics_context, null, $uuid );
				if ( is_wp_error( $physics ) ) { return $physics; }
				$uses['receipts'][ $attempt_id ]['physics'] = $physics;
			} else { $uses['receipts'][ $attempt_id ]['physics_skipped'] = true; }
			if ( isset( $rule['physics']['formula']['trigger_definition']['definition']['entry_tag'] ) ) {
				$uses['receipts'][ $attempt_id ]['entry_tag'] = $entry_tag;
			}
			if ( ! $matches ) {
				$uses['receipts'][ $attempt_id ]['physics_filter'] = array(
					'binding' => $rule['physics'], 'tags' => $item['tags'] ?? array(), 'properties' => $item['properties'],
					'kind' => $item['kind'], 'categories' => $item['categories'] ?? array(), 'entry_tag' => $entry_tag,
				);
			}
		}
		unset( $uses['pending'][ $uuid ] );
		if ( $consume ) {
			foreach ( array( 'active', 'pending' ) as $key ) { if ( null !== $after[ $key ] ) { unset( $after[ $key ]['items'][ $uuid ] ); } }
		}
		if ( $passed && $rule['effects'] ) {
			$progression_check = ps_pen_paper_check_item_experience_change( $campaign, $raw, $resolved, $rule['effects'] );
			if ( is_wp_error( $progression_check ) ) { return $progression_check; }
			$native = $rule['temporary'] ? ps_pen_paper_item_resource_deltas( $campaign, $rule['effects'] ) : $rule['effects'];
			if ( $native ) {
				$saved = ps_pen_paper_write_permanent_item_effect( $campaign, $character, $native );
				if ( is_wp_error( $saved ) ) { return $saved; }
			}
			$fields = ps_pen_paper_item_use_effect_fields( ps_pen_paper_get_rules( $campaign->ID ) );
			$types = array();
			foreach ( $rule['effects'] as $id => $delta ) { $types[ $id ] = $fields[ $id ]['type']; }
			$uses['effects'][ $attempt_id ] = array( 'name' => $item['name'], 'deltas' => $rule['effects'], 'types' => $types, 'temporary' => $rule['temporary'],
				'expires' => 'pspp_campaign' === $campaign->post_type && $rule['temporary'] && $rule['rounds'] ? $round['round'] + $rule['rounds'] : 0, 'ended' => false );
		}
	}
	$after['revision']++;
	$state = ps_pen_paper_character_state( $campaign, $character, false );
	if ( is_wp_error( $state ) ) { return $state; }
	$bonus = ps_pen_paper_gear_bonus( $campaign, $after['active'], $state['active'] );
	if ( is_wp_error( $bonus ) ) { return $bonus; }
	foreach ( $bonus as $id => $delta ) { $state['active']['values'][ $id ] += $delta; }
	$valid = ps_pen_paper_apply_item_effects( $campaign, $character, $state, $after );
	if ( is_wp_error( $valid ) ) { return $valid; }
	return ps_pen_paper_write_item_use_event( $campaign, $character, $before, $after );
}

function ps_pen_paper_item_use_character_revision( $state ) {
	return (string) $state['revision'] . ':' . ( isset( $state['base_revision'] ) ? $state['base_revision'] : 0 );
}

function ps_pen_paper_item_resource_deltas( $campaign, $deltas ) {
	$fields = ps_pen_paper_item_effect_fields( ps_pen_paper_get_rules( $campaign->ID ) );
	$result = array();
	foreach ( $deltas as $id => $delta ) { if ( isset( $fields[ $id ] ) && 'resource' === $fields[ $id ]['type'] ) { $result[ $id ] = $delta; } }
	return $result;
}

function ps_pen_paper_write_item_effect_ending( $campaign, $character, $effect ) {
	$fields = ps_pen_paper_item_effect_fields( ps_pen_paper_get_rules( $campaign->ID ) );
	foreach ( $effect['deltas'] as $id => $delta ) {
		if ( ! isset( $fields[ $id ] ) || $effect['types'][ $id ] !== $fields[ $id ]['type'] ) { return ps_pen_paper_equipment_error( 'effect_field_changed' ); }
	}
	$deltas = ps_pen_paper_item_resource_deltas( $campaign, $effect['deltas'] );
	foreach ( $deltas as &$delta ) { $delta = -$delta; }
	unset( $delta );
	return $deltas ? ps_pen_paper_write_permanent_item_effect( $campaign, $character, $deltas ) : 0;
}

// Internal writer: the caller holds character/context locks and the event transaction.
function ps_pen_paper_write_permanent_item_effect( $campaign, $character, $deltas ) {
	$before = ps_pen_paper_raw_character_state( $character->ID );
	$state = ps_pen_paper_resolve_character_state( $campaign, $character, false );
	if ( is_wp_error( $before ) || is_wp_error( $state ) ) { return is_wp_error( $before ) ? $before : $state; }
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	$fields = ps_pen_paper_item_use_effect_fields( $rules );
	$experience = $rules['progression']['experience_field'] ?? null;
	$after = $before;
	$source = null;
	$source_before = null;
	$source_after = null;
	foreach ( $deltas as $id => $delta ) {
		if ( ! isset( $fields[ $id ], $state['active']['values'][ $id ] ) ) { return ps_pen_paper_equipment_error( 'effect_field_changed' ); }
		$resource = 'resource' === $fields[ $id ]['type'];
		$current = $resource ? $state['active']['values'][ $id ]['current'] : $state['active']['values'][ $id ];
		$value = $current + $delta;
		$maximum = $resource ? min( $fields[ $id ]['max'], $state['active']['values'][ $id ]['maximum'] ) : $fields[ $id ]['max'];
		if ( ! is_int( $current ) || $value < $fields[ $id ]['min'] || $value > $maximum ) { return ps_pen_paper_equipment_error( 'effect_range' ); }
		if ( $resource && 'local' === ( $before['context']['resources'][ $id ]['mode'] ?? '' ) ) {
			$after['context']['resources'][ $id ]['current'] = $value;
		} elseif ( $id === $experience ) {
			$after['active']['values'][ $id ] = $value;
		} elseif ( isset( $before['context'] ) && ! $resource ) {
			$after['context']['overrides'][ $id ] = $value;
		} elseif ( isset( $before['context'] ) && 'shared' === $before['context']['mode'] && $resource ) {
			if ( ! $source ) {
				$source = ps_pen_paper_record_post( $before['context']['source_id'] );
				$source_before = ps_pen_paper_raw_character_state( $source->ID );
				if ( is_wp_error( $source_before ) ) { return $source_before; }
				if ( null !== $source_before['pending'] ) { return ps_pen_paper_equipment_error( 'character_pending' ); }
				$source_after = $source_before;
			}
			$source_after['active']['values'][ $id ]['current'] = $value;
		} elseif ( $resource ) {
			$after['active']['values'][ $id ]['current'] = $value;
		} else {
			$after['active']['values'][ $id ] = $value;
		}
	}
	$result = 0;
	if ( $source ) {
		$valid = ps_pen_paper_context_snapshot( $source_after['active'], ps_pen_paper_get_rules( $source->post_parent ) );
		if ( is_wp_error( $valid ) ) { return $valid; }
		$source_after['revision']++;
		$result = ps_pen_paper_write_document_event( (int) $source->post_parent, $source->ID, '_pspp_character', $source_before, $source_after,
			array( 'kind' => 'character_saved', 'visibility' => 'owner', 'recipient_id' => (int) $source->post_author, 'fields' => ps_pen_paper_get_rules( $source->post_parent )['fields'], 'rules_revision' => ps_pen_paper_get_rules( $source->post_parent )['revision'] ), false );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	if ( $after !== $before ) {
		$valid = ps_pen_paper_context_snapshot( $after['active'], ps_pen_paper_get_rules( $campaign->ID ) );
		if ( is_wp_error( $valid ) ) { return $valid; }
		if ( $experience && isset( $deltas[ $experience ] ) ) { $after['active'] = $valid; }
		if ( isset( $after['context'] ) ) {
			$valid = ps_pen_paper_validate_context( $after['context'], ps_pen_paper_get_rules( $campaign->ID ) );
			if ( is_wp_error( $valid ) ) { return $valid; }
		}
		$after['revision']++;
		$result = ps_pen_paper_write_document_event( $campaign->ID, $character->ID, '_pspp_character', $before, $after,
			array( 'kind' => 'character_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author, 'fields' => ps_pen_paper_get_rules( $campaign->ID )['fields'], 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'] ), false );
	}
	if ( ! is_wp_error( $result ) && 'pspp_universe' === $campaign->post_type ) {
		foreach ( ps_pen_paper_item_shared_aliases( (int) $campaign->ID, (int) $character->ID ) as $alias ) {
			$scope = ps_pen_paper_record_post( $alias->post_parent );
			if ( ! $scope || 'pspp_campaign' !== $scope->post_type ) { return ps_pen_paper_equipment_error( 'invalid_context' ); }
			$valid = ps_pen_paper_resolve_character_state( $scope, $alias );
			if ( is_wp_error( $valid ) ) { return $valid; }
		}
	}
	return $result;
}

function ps_pen_paper_write_item_use_event( $campaign, $character, $before, $after ) {
	return ps_pen_paper_write_document_event( $campaign->ID, $character->ID, '_pspp_gear', $before, $after,
		array( 'kind' => 'gear_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author, 'fields' => array(), 'rules_revision' => ps_pen_paper_get_rules( $campaign->ID )['revision'] ), false );
}
