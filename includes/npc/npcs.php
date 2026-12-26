<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_register_npc_type() {
	register_post_type( 'pspp_npc', array(
		'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
		'show_ui' => false, 'show_in_rest' => false, 'supports' => false,
		'capability_type' => array( 'pspp_npc', 'pspp_npcs' ), 'map_meta_cap' => true,
	) );
}

function ps_pen_paper_npc_kinds() {
	return array( 'npc' => __( 'NPC', 'ps-pen-paper' ), 'enemy' => __( 'Gegner', 'ps-pen-paper' ), 'playable' => __( 'Spielbare Vorlage', 'ps-pen-paper' ) );
}

function ps_pen_paper_npc_statuses() {
	return array( 'figure' => __( 'Kampagnenfigur', 'ps-pen-paper' ), 'proposed' => __( 'Aufnahme vorgeschlagen', 'ps-pen-paper' ), 'template' => __( 'Universumsvorlage', 'ps-pen-paper' ) );
}

function ps_pen_paper_npc_error() {
	return new WP_Error( 'invalid_npc', __( 'Diese Figur ist ungültig, wurde geändert oder ist nicht verfügbar. Bitte lade den aktuellen Stand neu.', 'ps-pen-paper' ) );
}

function ps_pen_paper_npc_default( $scope ) {
	return array( 'revision' => 0, 'status' => 'pspp_universe' === $scope->post_type ? 'template' : 'figure', 'source' => null, 'npc' => null );
}

function ps_pen_paper_valid_npc_state( $state ) {
	if ( ! is_array( $state ) || ! isset( $state['revision'], $state['status'] ) || ! array_key_exists( 'source', $state ) || ! array_key_exists( 'npc', $state ) ||
		! is_int( $state['revision'] ) || $state['revision'] < 0 || ! is_string( $state['status'] ) || ! isset( ps_pen_paper_npc_statuses()[ $state['status'] ] ) ) { return false; }
	if ( 0 === $state['revision'] ) { return null === $state['npc'] && null === $state['source']; }
	if ( null !== $state['source'] ) {
		if ( ! is_array( $state['source'] ) ) { return false; }
		foreach ( array( 'scope_id', 'record_id', 'revision' ) as $key ) {
			if ( ! isset( $state['source'][ $key ] ) || ! is_int( $state['source'][ $key ] ) || $state['source'][ $key ] < 1 ) { return false; }
		}
	}
	$npc = $state['npc'];
	if ( ! is_array( $npc ) || ! isset( $npc['kind'], $npc['name'], $npc['description'], $npc['secret'], $npc['asset_id'], $npc['scene_id'], $npc['properties'], $npc['values'] ) ||
		! is_string( $npc['kind'] ) || ! isset( ps_pen_paper_npc_kinds()[ $npc['kind'] ] ) ||
		! is_string( $npc['name'] ) || '' === trim( $npc['name'] ) || strlen( $npc['name'] ) > 200 ||
		! is_string( $npc['description'] ) || strlen( $npc['description'] ) > 20000 ||
		! is_string( $npc['secret'] ) || strlen( $npc['secret'] ) > 20000 ||
		! is_int( $npc['asset_id'] ) || $npc['asset_id'] < 0 || ! is_int( $npc['scene_id'] ) || $npc['scene_id'] < 0 ||
		( 'figure' !== $state['status'] && 0 !== $npc['scene_id'] ) ) { return false; }
	if ( isset( $npc['loot_table_id'] ) && ( ! is_int( $npc['loot_table_id'] ) || $npc['loot_table_id'] < 0 ) ) { return false; }
	if ( array_key_exists( 'level', $npc ) && ( ! is_int( $npc['level'] ) || $npc['level'] < 0 || $npc['level'] > 1000000 ) ) { return false; }
	if ( array_key_exists( 'tags', $npc ) && ! ps_pen_paper_valid_gallery_tags( $npc['tags'] ) ) { return false; }
	if ( array_key_exists( 'categories', $npc ) && ! ps_pen_paper_valid_gallery_tags( $npc['categories'] ) ) { return false; }
	if ( array_key_exists( 'slots', $npc ) && ! ps_pen_paper_valid_entity_slots( $npc['slots'] ) ) { return false; }
	if ( array_key_exists( 'inventory', $npc ) && ! ps_pen_paper_valid_npc_inventory( $npc['inventory'], $npc['slots'] ?? array() ) ) { return false; }
	if ( array_key_exists( 'wiki', $npc ) && ( ! ps_pen_paper_valid_entity_wiki( $npc['wiki'] ) ||
		! ps_pen_paper_valid_gallery_tags( ps_pen_paper_entity_tags( $npc ) ) ||
		! ps_pen_paper_valid_gallery_tags( ps_pen_paper_entity_tags( $npc, 'categories' ) ) ) ) { return false; }
	if ( array_key_exists( 'entry_tag', $npc ) && ( ! is_string( $npc['entry_tag'] ) || ! wp_is_uuid( $npc['entry_tag'] ) ) ) { return false; }
	if ( array_key_exists( 'character_values', $npc ) ) {
		if ( 'playable' !== $npc['kind'] || ! is_array( $npc['character_values'] ) || count( $npc['character_values'] ) > 30 ) { return false; }
		foreach ( $npc['character_values'] as $field_id => $value ) {
			if ( ! is_string( $field_id ) || ! wp_is_uuid( $field_id ) || ! is_int( $value ) || abs( $value ) > 1000000 ) { return false; }
		}
	}
	foreach ( array( 'properties', 'values' ) as $key ) {
		if ( ! is_array( $npc[ $key ] ) || count( $npc[ $key ] ) > 30 ) { return false; }
		$labels = array();
		foreach ( $npc[ $key ] as $field ) {
			if ( ! is_array( $field ) || ! isset( $field['label'], $field['value'] ) || ! is_string( $field['label'] ) ||
				'' === trim( $field['label'] ) || strlen( $field['label'] ) > 200 || in_array( $field['label'], $labels, true ) ||
				( 'properties' === $key ? ! is_string( $field['value'] ) || strlen( $field['value'] ) > 1000 : ! is_int( $field['value'] ) || abs( $field['value'] ) > 1000000 ) ) { return false; }
			$labels[] = $field['label'];
		}
	}
	$labels = array_column( $npc['values'], 'label' );
	foreach ( array( 'level_growth', 'level_steps' ) as $key ) {
		if ( ! isset( $npc[ $key ] ) ) { continue; }
		if ( ! isset( $npc['level'] ) || ! is_array( $npc[ $key ] ) || array_values( $npc[ $key ] ) !== $npc[ $key ] || count( $npc[ $key ] ) > 100 ) { return false; }
		$seen = array();
		foreach ( $npc[ $key ] as $row ) {
			$keys = 'level_growth' === $key ? array( 'label', 'amount' ) : array( 'level', 'label', 'value' );
			if ( ! is_array( $row ) || array_keys( $row ) !== $keys || ! is_string( $row['label'] ) || ! in_array( $row['label'], $labels, true ) ) { return false; }
			if ( 'level_growth' === $key ) {
				if ( ! is_int( $row['amount'] ) || abs( $row['amount'] ) > 1000000 ) { return false; }
				$identity = $row['label'];
			} else {
				if ( ! is_int( $row['level'] ) || $row['level'] < 0 || $row['level'] > 1000000 ||
					! is_int( $row['value'] ) || abs( $row['value'] ) > 1000000 ) { return false; }
				$identity = $row['level'] . '|' . $row['label'];
			}
			if ( in_array( $identity, $seen, true ) ) { return false; }
			$seen[] = $identity;
		}
	}
	if ( is_wp_error( ps_pen_paper_npc_effective_values( $npc ) ) ) { return false; }
	return true;
}

/**
 * Berechnet Werte ab der zuletzt erreichten Stufe und deren weiterem Wachstum.
 *
 * @return array|WP_Error Berechnete Werte oder eine Grenzwertüberschreitung.
 */
function ps_pen_paper_npc_effective_values( $npc ) {
	if ( ! isset( $npc['level'] ) ) {
		return $npc['values'];
	}

	$values = $npc['values'];
	foreach ( $values as &$field ) {
		$base_level = 0;
		foreach ( $npc['level_steps'] ?? array() as $step ) {
			if ( $step['label'] === $field['label'] &&
				$step['level'] <= $npc['level'] &&
				$step['level'] >= $base_level ) {
				$field['value'] = $step['value'];
				$base_level = $step['level'];
			}
		}
		foreach ( $npc['level_growth'] ?? array() as $growth ) {
			if ( $growth['label'] === $field['label'] ) {
				$field['value'] += ( $npc['level'] - $base_level ) * $growth['amount'];
				break;
			}
		}
		if ( abs( $field['value'] ) > 1000000 ) {
			return new WP_Error( 'npc_level_value_bounds', __( 'Ein Figurenwert überschreitet durch die Stufenentwicklung die Grenze von ±1000000. Bitte passe Stufe oder Entwicklung an.', 'ps-pen-paper' ) );
		}
	}
	unset( $field );

	return $values;
}

function ps_pen_paper_parse_npc_level_rows( $text, $steps ) {
	if ( ! is_string( $text ) || strlen( $text ) > 20000 ) { return ps_pen_paper_npc_error(); }
	$rows = array();
	foreach ( preg_split( '/\r\n|\r|\n/', trim( $text ) ) as $line ) {
		if ( '' === trim( $line ) ) { continue; }
		$parts = array_map( 'trim', explode( '|', $line ) );
		if ( count( $parts ) !== ( $steps ? 3 : 2 ) ||
			! preg_match( '/^-?\d{1,7}$/D', $parts[ $steps ? 2 : 1 ] ) ||
			( $steps && ! preg_match( '/^\d{1,7}$/D', $parts[0] ) ) ) { return ps_pen_paper_npc_error(); }
		$rows[] = $steps
			? array( 'level' => (int) $parts[0], 'label' => sanitize_text_field( $parts[1] ), 'value' => (int) $parts[2] )
			: array( 'label' => sanitize_text_field( $parts[0] ), 'amount' => (int) $parts[1] );
	}
	return $rows;
}

function ps_pen_paper_can_read_npcs( $scope, $campaign = null ) {
	if ( ! ps_pen_paper_can_access_site() || ! $scope || ! ps_pen_paper_get_character_scope( $scope->ID ) ) {
		return false;
	}
	if ( ps_pen_paper_can_manage_character_scope( $scope ) ) {
		return true;
	}
	if ( 'pspp_universe' !== $scope->post_type || ! $campaign ||
		'pspp_campaign' !== $campaign->post_type || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return false;
	}

	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	return ! is_wp_error( $link ) && $scope->ID === $link['universe_id'];
}

function ps_pen_paper_get_npc( $scope, $id, $campaign = null, $internal = false ) {
	if ( $internal ? ( ! $scope || 'pspp_universe' !== $scope->post_type ) : ! ps_pen_paper_can_read_npcs( $scope, $campaign ) ) {
		return ps_pen_paper_npc_error();
	}

	$post = ps_pen_paper_record_post( $id );
	$state = get_post_meta( $id, '_pspp_npc', true );
	if ( ! $post || 'pspp_npc' !== $post->post_type || 'private' !== $post->post_status ||
		(int) $post->post_parent !== (int) $scope->ID || ! ps_pen_paper_valid_npc_state( $state ) ||
		$state['revision'] < 1 ||
		( 'pspp_campaign' === $scope->post_type ? 'figure' !== $state['status'] : 'figure' === $state['status'] ) ||
		( 'proposed' === $state['status'] && ! $internal && ! ps_pen_paper_can_manage_universe( $scope ) ) ) {
		return ps_pen_paper_npc_error();
	}

	return $state;
}

function ps_pen_paper_npc_records( $scope, $campaign = null, $internal = false ) {
	if ( $internal ? ( ! $scope || 'pspp_universe' !== $scope->post_type ) : ! ps_pen_paper_can_read_npcs( $scope, $campaign ) ) { return ps_pen_paper_npc_error(); }
	$records = array();
	foreach ( get_posts( array( 'post_type' => 'pspp_npc', 'post_status' => 'private', 'post_parent' => $scope->ID, 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $post ) {
		$state = get_post_meta( $post->ID, '_pspp_npc', true );
		if ( ! ps_pen_paper_valid_npc_state( $state ) || $state['revision'] < 1 ) { return ps_pen_paper_npc_error(); }
		if ( ! $internal && 'pspp_universe' === $scope->post_type && ! ps_pen_paper_can_manage_universe( $scope ) && 'proposed' === $state['status'] ) { continue; }
		$state = ps_pen_paper_get_npc( $scope, $post->ID, $campaign, $internal );
		if ( is_wp_error( $state ) ) { return $state; }
		$records[ $post->ID ] = $state;
	}
	return $records;
}

function ps_pen_paper_npc_fields( $text, $numeric ) {
	if ( ! is_string( $text ) || strlen( $text ) > 20000 ) { return ps_pen_paper_npc_error(); }
	$fields = array();
	foreach ( preg_split( '/\r\n|\r|\n/', trim( $text ) ) as $line ) {
		if ( '' === trim( $line ) ) { continue; }
		$parts = array_map( 'trim', explode( '|', $line, 2 ) );
		if ( 2 !== count( $parts ) || ( $numeric && ( ! preg_match( '/^-?\d{1,7}$/D', $parts[1] ) || abs( (int) $parts[1] ) > 1000000 ) ) ) { return ps_pen_paper_npc_error(); }
		$fields[] = array( 'label' => sanitize_text_field( $parts[0] ), 'value' => $numeric ? (int) $parts[1] : sanitize_text_field( $parts[1] ) );
	}
	return $fields;
}

function ps_pen_paper_npc_transaction( $scopes, $write ) {
	global $wpdb;
	$ids = array_unique( array_map( 'intval', wp_list_pluck( $scopes, 'ID' ) ) );
	sort( $ids, SORT_NUMERIC );
	return ps_pen_paper_atomic_event( $ids[0], function () use ( $ids, $write, $wpdb ) {
		foreach ( $ids as $id ) {
			if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID = %d FOR UPDATE", $id ) ) !== $id ) { return ps_pen_paper_npc_error(); }
			clean_post_cache( $id );
		}
		return $write();
	} );
}

function ps_pen_paper_write_npc( $scope, &$id, $before, $after, $kind ) {
	$new = ! $id;
	if ( $new ) {
		$id = ps_pen_paper_insert_record( 'pspp_npc', $scope->ID, array(), false );
		if ( is_wp_error( $id ) ) { return $id; }
	}
	return ps_pen_paper_write_document_event( $scope->ID, $id, '_pspp_npc', $before, $after, array(
		'kind' => $kind, 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
	), $new );
}

function ps_pen_paper_save_npc( $scope, $id, $input, $revision, $image_path = null ) {
	return ps_pen_paper_scope_write( $scope, function () use ( $scope, $id, $input, $revision, $image_path ) {
		return ps_pen_paper_save_npc_locked( $scope, $id, $input, $revision, $image_path );
	} );
}

function ps_pen_paper_submit_universe_npc( $campaign, $input, $universe_id, $epoch, $policy_revision, $image_path = null ) {
	if ( ! $campaign || 'pspp_campaign' !== $campaign->post_type || ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return ps_pen_paper_npc_error(); }
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	if ( is_wp_error( $link ) ) { return $link; }
	$universe = $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	if ( ! $universe || (int) $universe->ID !== $universe_id || ! is_string( $epoch ) || ! is_string( $policy_revision ) ) { return ps_pen_paper_npc_error(); }
	$ids = array( (int) $campaign->ID, (int) $universe->ID );
	sort( $ids, SORT_NUMERIC );
	return ps_pen_paper_scope_lock( $ids[0], function () use ( $ids, $campaign, $universe, $input, $epoch, $policy_revision, $image_path ) {
		return ps_pen_paper_scope_lock( $ids[1], function () use ( $campaign, $universe, $input, $epoch, $policy_revision, $image_path ) {
			$current_epoch = ps_pen_paper_scope_epoch( $universe->ID );
			$policy = ps_pen_paper_character_policy( $universe->ID );
			if ( is_wp_error( $current_epoch ) ) { return $current_epoch; }
			if ( is_wp_error( $policy ) ) { return $policy; }
			if ( $current_epoch !== $epoch || (string) $policy['revision'] !== $policy_revision ) { return ps_pen_paper_npc_error(); }
			return ps_pen_paper_save_npc_locked( $universe, 0, $input, '0', $image_path, $campaign );
		} );
	} );
}

function ps_pen_paper_npc_submission_allowed( $universe, $campaign ) {
	if ( ! $universe || 'pspp_universe' !== $universe->post_type || ! $campaign ||
		'pspp_campaign' !== $campaign->post_type || ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return false; }
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	return ! is_wp_error( $link ) && (int) $universe->ID === $link['universe_id'];
}

function ps_pen_paper_save_npc_locked( $scope, $id, $input, $revision, $image_path = null, $campaign = null ) {
	if ( ! is_array( $input ) || ( $campaign
		? $id || ! ps_pen_paper_npc_submission_allowed( $scope, $campaign )
		: ! ps_pen_paper_can_read_npcs( $scope ) || ! ps_pen_paper_can_manage_character_scope( $scope ) ) ) { return ps_pen_paper_npc_error(); }
	foreach ( array( 'kind', 'name', 'description', 'secret', 'scene_id', 'properties', 'values' ) as $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_string( $input[ $key ] ) ) { return ps_pen_paper_npc_error(); }
	}
	if ( ! preg_match( '/^\d{1,10}$/D', $input['scene_id'] ) ||
		( isset( $input['remove_image'] ) && ( '1' !== $input['remove_image'] || null !== $image_path ) ) ) { return ps_pen_paper_npc_error(); }
	$properties = ps_pen_paper_npc_fields( $input['properties'], false );
	$values = ps_pen_paper_npc_fields( $input['values'], true );
	if ( is_wp_error( $properties ) || is_wp_error( $values ) ) { return ps_pen_paper_npc_error(); }
	$asset_id = null === $image_path ? 0 : ps_pen_paper_store_private_image( $campaign ? $campaign->ID : $scope->ID, $image_path );
	if ( is_wp_error( $asset_id ) ) { return $asset_id; }
	if ( $campaign && $asset_id ) {
		$temporary = $asset_id;
		$asset_id = ps_pen_paper_freeze_portrait_asset( $campaign, $scope, $temporary );
		if ( ! wp_delete_post( $temporary, true ) ) {
			if ( ! is_wp_error( $asset_id ) && $asset_id && ! wp_delete_post( $asset_id, true ) ) { error_log( 'PS Pen & Paper: unused bestiary image cleanup failed.' ); }
			return new WP_Error( 'cleanup_failed', __( 'Das vorübergehende Figurenbild konnte nicht entfernt werden.', 'ps-pen-paper' ) );
		}
		if ( is_wp_error( $asset_id ) ) { return $asset_id; }
	}
	$scopes = $campaign ? array( $scope, $campaign ) : array( $scope );
	$result = ps_pen_paper_npc_transaction( $scopes, function () use ( $scope, $campaign, &$id, $input, $revision, $asset_id, $properties, $values ) {
		$scope = ps_pen_paper_get_character_scope( $scope->ID );
		$submission = null !== $campaign;
		$campaign = $submission ? ps_pen_paper_get_campaign( $campaign->ID ) : null;
		if ( $submission ? ! ps_pen_paper_npc_submission_allowed( $scope, $campaign ) :
			! ps_pen_paper_can_read_npcs( $scope ) || ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return ps_pen_paper_npc_error(); }
		if ( $id ) { clean_post_cache( $id ); }
		$before = $id ? ps_pen_paper_get_npc( $scope, $id ) : ps_pen_paper_npc_default( $scope );
		if ( is_wp_error( $before ) || ! is_string( $revision ) || (string) $before['revision'] !== $revision ) { return ps_pen_paper_npc_error(); }
		$input = ps_pen_paper_prepare_entity_wiki( $scope, $input, $before['npc'] ?? array(), 'npc' );
		if ( is_wp_error( $input ) ) { return $input; }
		$after = $before;
		$after['revision']++;
		if ( $campaign ) {
			$policy = ps_pen_paper_character_policy( $scope->ID );
			if ( is_wp_error( $policy ) ) { return $policy; }
			$after['status'] = 'direct' === ( $policy['npc_creation'] ?? 'approval' ) ? 'template' : 'proposed';
		}
		$after['npc'] = array(
			'kind' => $input['kind'], 'name' => sanitize_text_field( $input['name'] ), 'description' => sanitize_textarea_field( $input['description'] ),
			'secret' => sanitize_textarea_field( $input['secret'] ), 'scene_id' => (int) $input['scene_id'],
			'asset_id' => $asset_id ?: ( isset( $input['remove_image'] ) ? 0 : ( $before['npc'] ? $before['npc']['asset_id'] : 0 ) ),
			'properties' => $properties, 'values' => $values,
		);
		$after['npc']['entry_tag'] = $before['npc']['entry_tag'] ?? wp_generate_uuid4();
		$slots = array_key_exists( 'slots', $input ) ? ps_pen_paper_parse_entity_slots( $input['slots'] ) : ( $before['npc']['slots'] ?? array() );
		if ( is_wp_error( $slots ) ) { return $slots; }
		if ( $slots ) { $after['npc']['slots'] = $slots; }
		$inventory = ps_pen_paper_prepare_npc_inventory( $scope, $input, $before['npc'] ?? array(), $slots );
		if ( is_wp_error( $inventory ) ) { return $inventory; }
		if ( $inventory['items'] || isset( $before['npc']['inventory'] ) ) { $after['npc']['inventory'] = $inventory; }
		if ( isset( $input['wiki'] ) ) { $after['npc']['wiki'] = $input['wiki']; }
		if ( 'pspp_universe' === $scope->post_type && ! isset( $before['npc']['entry_tag'] ) ) {
			$tag_check = ps_pen_paper_catalogue_entry_tag_available( $scope, $after['npc']['entry_tag'] );
			if ( is_wp_error( $tag_check ) ) { return $tag_check; }
		}
		$name_check = ps_pen_paper_catalogue_name_available( $scope, $after['npc']['name'], 'npc', $id, $before['npc']['name'] ?? null );
		if ( is_wp_error( $name_check ) ) { return $name_check; }
		if ( array_key_exists( 'level', $input ) ) {
			if ( ! is_string( $input['level'] ) || ( '' !== $input['level'] && ! preg_match( '/^(0|[1-9]\d{0,6})$/D', $input['level'] ) ) ||
				( '' !== $input['level'] && (int) $input['level'] > 1000000 ) ) { return ps_pen_paper_npc_error(); }
			if ( '' !== $input['level'] ) { $after['npc']['level'] = (int) $input['level']; }
		} elseif ( isset( $before['npc']['level'] ) ) { $after['npc']['level'] = $before['npc']['level']; }
		foreach ( array( 'level_growth', 'level_steps' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$rows = ps_pen_paper_parse_npc_level_rows( $input[ $key ], 'level_steps' === $key );
				if ( is_wp_error( $rows ) ) { return $rows; }
				if ( $rows ) { $after['npc'][ $key ] = $rows; }
			} elseif ( isset( $before['npc'][ $key ] ) ) { $after['npc'][ $key ] = $before['npc'][ $key ]; }
		}
		if ( isset( $input['tags'] ) ) {
			if ( ! is_string( $input['tags'] ) ) { return ps_pen_paper_npc_error(); }
			$after['npc']['tags'] = array_values( array_filter( array_map( 'trim', explode( ',', $input['tags'] ) ), 'strlen' ) );
			$policy_scope = ps_pen_paper_portrait_policy_scope( $scope );
			if ( is_wp_error( $policy_scope ) ) { return $policy_scope; }
			$policy = $policy_scope ? ps_pen_paper_character_policy( $policy_scope->ID ) : null;
			if ( is_wp_error( $policy ) ) { return $policy; }
			$permitted_tags = $policy ? ps_pen_paper_gallery_settings( $policy )['tags'] : array();
			if ( $before['npc'] ) { $permitted_tags = array_merge( $permitted_tags, $before['npc']['tags'] ?? array() ); }
			if ( $policy && 'pspp_universe' === $scope->post_type && array_diff( $after['npc']['tags'], $permitted_tags ) ) {
				return new WP_Error( 'invalid_npc_tags', __( 'Bitte verwende nur die im Universum konfigurierten Schlagwörter.', 'ps-pen-paper' ) );
			}
		} elseif ( isset( $before['npc']['tags'] ) ) { $after['npc']['tags'] = $before['npc']['tags']; }
		if ( isset( $input['categories_complete'] ) ) {
			$policy_scope = ps_pen_paper_portrait_policy_scope( $scope );
			if ( is_wp_error( $policy_scope ) ) { return $policy_scope; }
			$category_policy = $policy_scope ? ps_pen_paper_character_policy( $policy_scope->ID ) : null;
			if ( is_wp_error( $category_policy ) ) { return $category_policy; }
			$categories = ps_pen_paper_prepare_catalogue_categories( $input, $category_policy, 'npc', $before['npc']['categories'] ?? array() );
			if ( is_wp_error( $categories ) ) { return $categories; }
			if ( $categories ) { $after['npc']['categories'] = $categories; }
		} elseif ( isset( $before['npc']['categories'] ) ) { $after['npc']['categories'] = $before['npc']['categories']; }
		if ( 'playable' === $input['kind'] && isset( $input['character_values_complete'] ) ) {
			if ( 'complete' !== $input['character_values_complete'] || ( isset( $input['character_values'] ) && ! is_array( $input['character_values'] ) ) ) { return ps_pen_paper_npc_error(); }
			$after['npc']['character_values'] = array();
			$rules = ps_pen_paper_get_rules( $scope->ID );
			$fields = array_column( $rules['fields'], null, 'id' );
			$remove_values = $input['remove_character_values'] ?? array();
			if ( ! is_array( $remove_values ) ) { return ps_pen_paper_npc_error(); }
			foreach ( $before['npc']['character_values'] ?? array() as $field_id => $value ) {
				$editable = isset( $fields[ $field_id ] ) && in_array( $fields[ $field_id ]['type'], array( 'number', 'attribute' ), true ) &&
					! in_array( $field_id, $rules['allocation']['fields'] ?? array(), true ) &&
					( empty( $rules['progression'] ) || ! in_array( $field_id, array( $rules['progression']['experience_field'], $rules['progression']['level_field'] ), true ) );
				if ( ! $editable && ! in_array( $field_id, $remove_values, true ) ) { $after['npc']['character_values'][ $field_id ] = $value; }
			}
			foreach ( $remove_values as $field_id ) {
				if ( ! is_string( $field_id ) || ! isset( $before['npc']['character_values'][ $field_id ] ) ||
					isset( $input['character_values'][ $field_id ] ) ) { return ps_pen_paper_npc_error(); }
			}
			foreach ( $input['character_values'] ?? array() as $field_id => $value ) {
				if ( ! is_string( $value ) ) { return ps_pen_paper_npc_error(); }
				if ( '' === $value ) { continue; }
				if ( ! isset( $fields[ $field_id ] ) || ! in_array( $fields[ $field_id ]['type'], array( 'number', 'attribute' ), true ) ||
					in_array( $field_id, $rules['allocation']['fields'] ?? array(), true ) ||
					( ! empty( $rules['progression'] ) && in_array( $field_id, array( $rules['progression']['experience_field'], $rules['progression']['level_field'] ), true ) ) ||
					! preg_match( '/^-?\d{1,7}$/D', $value ) || (int) $value < $fields[ $field_id ]['min'] || (int) $value > $fields[ $field_id ]['max'] ) { return ps_pen_paper_npc_error(); }
				$after['npc']['character_values'][ $field_id ] = (int) $value;
			}
		} elseif ( 'playable' === $input['kind'] && isset( $before['npc']['character_values'] ) ) { $after['npc']['character_values'] = $before['npc']['character_values']; }
		$loot_id = isset( $input['loot_table_id'] ) ? $input['loot_table_id'] : (string) ( isset( $before['npc']['loot_table_id'] ) ? $before['npc']['loot_table_id'] : 0 );
		if ( ! is_string( $loot_id ) || ! preg_match( '/^(0|[1-9]\d{0,10})$/D', $loot_id ) ) { return ps_pen_paper_npc_error(); }
		$after['npc']['loot_table_id'] = (int) $loot_id;
		if ( $after['npc']['loot_table_id'] ) {
			$loot_post = ps_pen_paper_record_post( $after['npc']['loot_table_id'] );
			if ( ! $loot_post || ( $campaign && (int) $loot_post->post_parent !== (int) $scope->ID ) ||
				is_wp_error( ps_pen_paper_get_loot_table( $campaign ?: $scope, $after['npc']['loot_table_id'] ) ) ) { return ps_pen_paper_npc_error(); }
		}
		$effective_values = ps_pen_paper_npc_effective_values( $after['npc'] );
		if ( is_wp_error( $effective_values ) ) { return $effective_values; }
		if ( ! ps_pen_paper_valid_npc_state( $after ) || ( $after['npc']['scene_id'] && is_wp_error( ps_pen_paper_get_scene( $scope, $after['npc']['scene_id'] ) ) ) ) { return ps_pen_paper_npc_error(); }
		return ps_pen_paper_write_npc( $scope, $id, $before, $after, 'npc_saved' );
	} );
	if ( is_int( $id ) && $id ) { clean_post_cache( $id ); }
	if ( is_wp_error( $result ) && $asset_id && 'event_recovery_required' !== $result->get_error_code() && ! wp_delete_post( $asset_id, true ) ) {
		return new WP_Error( 'cleanup_failed', __( 'Das nicht zugeordnete Figurenbild konnte nicht entfernt werden.', 'ps-pen-paper' ) );
	}
	return is_wp_error( $result ) ? $result : $id;
}

function ps_pen_paper_playable_templates( $universe ) {
	if ( ! $universe || 'pspp_universe' !== $universe->post_type || ! ps_pen_paper_can_use_universe_characters( $universe ) ) { return ps_pen_paper_npc_error(); }
	$templates = array();
	foreach ( get_posts( array( 'post_type' => 'pspp_npc', 'post_status' => 'private', 'post_parent' => $universe->ID, 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $post ) {
		$state = get_post_meta( $post->ID, '_pspp_npc', true );
		if ( ! ps_pen_paper_valid_npc_state( $state ) || $state['revision'] < 1 ) { return ps_pen_paper_npc_error(); }
		if ( 'template' !== $state['status'] || 'playable' !== $state['npc']['kind'] ) { continue; }
		$npc = $state['npc'];
		$templates[ $post->ID ] = array( 'revision' => $state['revision'], 'name' => $npc['name'], 'description' => $npc['description'],
			'asset_id' => $npc['asset_id'], 'tags' => $npc['tags'] ?? array(), 'character_values' => $npc['character_values'] ?? array() );
	}
	return $templates;
}

function ps_pen_paper_apply_playable_template( $universe, $input, $snapshot, $rules ) {
	$choice = $input['bestiary_template'] ?? '';
	if ( ! is_string( $choice ) ) { return ps_pen_paper_npc_error(); }
	if ( '' === $choice ) { return $snapshot; }
	if ( ! preg_match( '/^([1-9]\d*):([1-9]\d*)$/D', $choice, $parts ) ) { return ps_pen_paper_npc_error(); }
	$templates = ps_pen_paper_playable_templates( $universe );
	if ( is_wp_error( $templates ) ) { return $templates; }
	$template = $templates[ (int) $parts[1] ] ?? null;
	if ( ! $template || (string) $template['revision'] !== $parts[2] ) {
		return new WP_Error( 'bestiary_conflict', __( 'Die spielbare Vorlage wurde geändert oder ist nicht mehr verfügbar. Bitte lade das Formular neu.', 'ps-pen-paper' ) );
	}
	$fields = array_column( $rules['fields'], null, 'id' );
	foreach ( $template['character_values'] as $field_id => $value ) {
		if ( ! isset( $fields[ $field_id ] ) || ! in_array( $fields[ $field_id ]['type'], array( 'number', 'attribute' ), true ) ||
			in_array( $field_id, $rules['allocation']['fields'] ?? array(), true ) ||
			( ! empty( $rules['progression'] ) && in_array( $field_id, array( $rules['progression']['experience_field'], $rules['progression']['level_field'] ), true ) ) ||
			$value < $fields[ $field_id ]['min'] || $value > $fields[ $field_id ]['max'] ) {
			return new WP_Error( 'bestiary_rules_conflict', __( 'Die spielbare Vorlage passt nicht mehr zum Universumsregelwerk. Bitte informiere die Universumsleitung.', 'ps-pen-paper' ) );
		}
		$snapshot['values'][ $field_id ] = $value;
	}
	return ps_pen_paper_valid_character_snapshot( $snapshot, $rules ) ? $snapshot : ps_pen_paper_npc_error();
}

function ps_pen_paper_transfer_npc( $campaign, $source_id, $revision, $confirmation, $offer = false ) {
	if ( ! ps_pen_paper_can_read_npcs( $campaign ) || 'pspp_campaign' !== $campaign->post_type || 'confirmed' !== $confirmation ) { return ps_pen_paper_npc_error(); }
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	$universe = ! is_wp_error( $link ) && $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	if ( ! $universe ) { return ps_pen_paper_npc_error(); }
	$id = 0;
	$asset_id = 0;
	$lock_ids = array( (int) $campaign->ID, (int) $universe->ID );
	sort( $lock_ids, SORT_NUMERIC );
	$result = ps_pen_paper_scope_lock( $lock_ids[0], function () use ( $lock_ids, $campaign, $universe, $source_id, $revision, $offer, &$id, &$asset_id ) {
		return ps_pen_paper_scope_lock( $lock_ids[1], function () use ( $campaign, $universe, $source_id, $revision, $offer, &$id, &$asset_id ) {
		return ps_pen_paper_npc_transaction( array( $campaign, $universe ), function () use ( $campaign, $universe, $source_id, $revision, $offer, &$id, &$asset_id ) {
		$campaign = ps_pen_paper_get_campaign( $campaign->ID );
		$universe = ps_pen_paper_get_universe( $universe->ID );
		$link = $campaign ? ps_pen_paper_get_universe_link( $campaign->ID ) : null;
		if ( ! ps_pen_paper_can_read_npcs( $campaign ) || ! $universe || is_wp_error( $link ) || $link['universe_id'] !== $universe->ID ) { return ps_pen_paper_npc_error(); }
		$source = $offer ? $campaign : $universe;
		$target = $offer ? $universe : $campaign;
		clean_post_cache( $source_id );
		$state = ps_pen_paper_get_npc( $source, $source_id, $campaign );
		if ( is_wp_error( $state ) || ! is_string( $revision ) || (string) $state['revision'] !== $revision || ( ! $offer && 'template' !== $state['status'] ) ) { return ps_pen_paper_npc_error(); }
		if ( $offer ) {
			foreach ( get_posts( array( 'post_type' => 'pspp_npc', 'post_status' => 'private', 'post_parent' => $universe->ID, 'posts_per_page' => -1 ) ) as $post ) {
				$existing = get_post_meta( $post->ID, '_pspp_npc', true );
				if ( ! ps_pen_paper_valid_npc_state( $existing ) ) { return ps_pen_paper_npc_error(); }
				if ( $existing['source'] && $existing['source']['record_id'] === $source_id && $existing['source']['scope_id'] === $campaign->ID ) {
					return new WP_Error( 'npc_already_offered', __( 'Diese Figur wurde bereits ins Universum aufgenommen oder vorgeschlagen. Vorlagen werden nicht automatisch durch spätere Figurenänderungen überschrieben.', 'ps-pen-paper' ) );
				}
			}
			$name_check = ps_pen_paper_catalogue_name_available( $universe, $state['npc']['name'], 'npc', 0 );
			if ( is_wp_error( $name_check ) ) { return $name_check; }
			$state['npc']['entry_tag'] = $state['npc']['entry_tag'] ?? wp_generate_uuid4();
			$tag_check = ps_pen_paper_catalogue_entry_tag_available( $universe, $state['npc']['entry_tag'] );
			if ( is_wp_error( $tag_check ) ) { return $tag_check; }
		}
		$after = $state;
		$after['revision'] = 1;
		$after['status'] = $offer ? ( ps_pen_paper_can_manage_universe( $universe ) ? 'template' : 'proposed' ) : 'figure';
		$after['source'] = array( 'scope_id' => (int) $source->ID, 'record_id' => (int) $source_id, 'revision' => $state['revision'] );
		$after['npc']['scene_id'] = 0;
		if ( isset( $after['npc']['inventory'] ) ) {
			$inventory = ps_pen_paper_copy_inventory( $after['npc']['inventory'] );
			if ( is_wp_error( $inventory ) ) { return $inventory; }
			$after['npc']['inventory'] = $inventory;
		}
		$loot_id = $state['npc']['loot_table_id'] ?? 0;
		$loot_post = $loot_id ? ps_pen_paper_record_post( $loot_id ) : null;
		$after['npc']['loot_table_id'] = $loot_post && (int) $loot_post->post_parent === (int) $universe->ID &&
			! is_wp_error( ps_pen_paper_get_loot_table( $campaign, $loot_id ) ) ? $loot_id : 0;
		if ( $state['npc']['asset_id'] ) {
			if ( is_wp_error( ps_pen_paper_private_image_data( $source, $state['npc']['asset_id'] ) ) ) { return ps_pen_paper_npc_error(); }
			$asset = ps_pen_paper_record_post( $state['npc']['asset_id'] );
			$asset_id = wp_insert_post( wp_slash( array(
				'post_type' => 'pspp_asset', 'post_status' => 'private', 'post_parent' => $target->ID,
				'post_title' => 'PS Pen & Paper NPC Image', 'post_author' => get_current_user_id(),
				'post_mime_type' => $asset->post_mime_type, 'post_content' => $asset->post_content,
			) ), true );
			if ( is_wp_error( $asset_id ) || ! $asset_id ) { return ps_pen_paper_npc_error(); }
			$after['npc']['asset_id'] = $asset_id;
		}
		return ps_pen_paper_write_npc( $target, $id, ps_pen_paper_npc_default( $target ), $after, $offer ? 'npc_offered' : 'npc_copied' );
		} );
		} );
	} );
	foreach ( array( $id, $asset_id ) as $record_id ) { if ( is_int( $record_id ) && $record_id ) { clean_post_cache( $record_id ); } }
	return is_wp_error( $result ) ? $result : $id;
}

function ps_pen_paper_review_npc( $universe, $id, $revision, $confirmation ) {
	if ( ! ps_pen_paper_can_read_npcs( $universe ) || ! ps_pen_paper_can_manage_universe( $universe ) || 'confirmed' !== $confirmation ) { return ps_pen_paper_npc_error(); }
	$result = ps_pen_paper_npc_transaction( array( $universe ), function () use ( $universe, &$id, $revision ) {
		$universe = ps_pen_paper_get_universe( $universe->ID );
		if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) { return ps_pen_paper_npc_error(); }
		clean_post_cache( $id );
		$before = ps_pen_paper_get_npc( $universe, $id );
		if ( is_wp_error( $before ) || 'proposed' !== $before['status'] || ! is_string( $revision ) || (string) $before['revision'] !== $revision ) { return ps_pen_paper_npc_error(); }
		$after = $before;
		$after['revision']++;
		$after['status'] = 'template';
		return ps_pen_paper_write_npc( $universe, $id, $before, $after, 'npc_approved' );
	} );
	clean_post_cache( $id );
	return $result;
}
