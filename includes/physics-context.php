<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_physics_slot_item_sources( $role, $slot, $item ) {
	$prefix = $role . ':slot:' . $slot . ':item:';
	$sources = array( $prefix . 'name' => __( 'Name des angelegten Gegenstands', 'ps-pen-paper' ) );
	if ( isset( $item['entry_tag'] ) ) { $sources[ $prefix . 'entry_tag' ] = __( 'Kennung des angelegten Gegenstands', 'ps-pen-paper' ); }
	foreach ( $item['properties'] as $label => $value ) { $sources[ $prefix . 'property:' . $label ] = $label; }
	foreach ( array( 'tags' => 'tag', 'categories' => 'category' ) as $field => $kind ) {
		foreach ( ps_pen_paper_entity_tags( $item, $field ) as $label ) { $sources[ $prefix . $kind . ':' . $label ] = $label; }
	}
	return $sources;
}

function ps_pen_paper_physics_context_keys( $program, $programs, $symbols ) {
	$keys = ps_pen_paper_physics_program_source_keys( $program, $programs, $symbols,
		'/^(?:(?:actor|target):(?:name$|avatar:present$|npc:|inventory:|slot:|map:)|table:map:)/D' );
	$keys = array_values( array_unique( array_merge( $keys, ps_pen_paper_physics_context_effect_targets( $program, $programs, $symbols ) ) ) );
	sort( $keys, SORT_STRING );
	return $keys;
}

function ps_pen_paper_physics_inventory_effect_target( $key ) {
	if ( ! preg_match( '/^(actor|target):inventory:instance:([^:]+):property:(.+)$/D', $key, $match ) || ! wp_is_uuid( $match[2] ) ) { return null; }
	return array( 'role' => $match[1], 'instance' => $match[2], 'property' => $match[3] );
}

function ps_pen_paper_physics_npc_effect_target( $key ) {
	if ( ! preg_match( '/^(actor|target):npc:(value|property):(.+)$/D', $key, $match ) ) { return null; }
	return array( 'role' => $match[1], 'field' => $match[2], 'label' => $match[3] );
}

function ps_pen_paper_physics_context_effect_targets( $program, $programs, $symbols ) {
	return array_values( array_filter( ps_pen_paper_physics_program_effect_sources( $program, $programs, $symbols ),
		static function ( $key ) { return ps_pen_paper_physics_inventory_effect_target( $key ) || ps_pen_paper_physics_npc_effect_target( $key ); } ) );
}

function ps_pen_paper_physics_npc_gear( $state ) {
	return array( 'revision' => $state['revision'],
		'active' => $state['npc']['inventory'] ?? array( 'items' => array(), 'slots' => array() ), 'pending' => null );
}

function ps_pen_paper_physics_npc_snapshot( $state ) {
	$state['npc']['description'] = ''; $state['npc']['secret'] = '';
	return $state;
}

function ps_pen_paper_physics_npc_sources( $npc ) {
	$inventory = $npc['inventory'] ?? array( 'items' => array(), 'slots' => array() );
	$sources = ps_pen_paper_physics_inventory_sources( $inventory );
	foreach ( array( 'actor' => __( 'Handelnde Figur', 'ps-pen-paper' ), 'target' => __( 'Betroffene Figur', 'ps-pen-paper' ) ) as $role => $caption ) {
		$prefix = $role . ':npc:'; $caption .= ' · NPC · ';
		$sources[ $prefix . 'kind' ] = $caption . __( 'Art', 'ps-pen-paper' );
		if ( isset( $npc['level'] ) ) { $sources[ $prefix . 'level' ] = $caption . __( 'Stufe', 'ps-pen-paper' ); }
		if ( isset( $npc['entry_tag'] ) ) { $sources[ $prefix . 'entry_tag' ] = $caption . __( 'Eintrags-Tag', 'ps-pen-paper' ); }
		foreach ( array( 'values' => 'value', 'properties' => 'property' ) as $group => $field ) {
			foreach ( $npc[ $group ] as $entry ) {
				$sources[ $prefix . $field . ':' . $entry['label'] ] = $caption .
					( 'value' === $field ? __( 'Wert: ', 'ps-pen-paper' ) : __( 'Eigenschaft: ', 'ps-pen-paper' ) ) . $entry['label'];
			}
		}
		foreach ( array( 'tags' => 'tag', 'categories' => 'category' ) as $group => $field ) {
			foreach ( ps_pen_paper_entity_tags( $npc, $group ) as $label ) { $sources[ $prefix . $field . ':' . $label ] = $caption . $label; }
		}
		foreach ( $npc['slots'] ?? array() as $slot => $definition ) {
			$sources[ $role . ':slot:' . $slot . ':occupied' ] = $caption . $definition['label'];
			$id = $inventory['slots'][ $slot ] ?? null;
			if ( null !== $id ) { $sources += ps_pen_paper_physics_slot_item_sources( $role, $slot, $inventory['items'][ $id ]['item'] ); }
		}
		foreach ( $inventory['items'] as $instance ) {
			$item = $instance['item'];
			if ( isset( $item['entry_tag'] ) ) { $sources[ $role . ':inventory:entry:' . $item['entry_tag'] ] = $item['name']; }
			foreach ( array( 'tags' => 'tag', 'categories' => 'category' ) as $group => $field ) {
				foreach ( ps_pen_paper_entity_tags( $item, $group ) as $label ) { $sources[ $role . ':inventory:' . $field . ':' . $label ] = $label; }
			}
		}
	}
	foreach ( $sources as $key => $label ) {
		if ( ! ps_pen_paper_physics_program_key( $key ) ) { unset( $sources[ $key ] ); continue; }
		$sources[ $key ] = wp_html_excerpt( $label, 45, '' );
	}
	return $sources;
}

function ps_pen_paper_physics_npc_numeric_sources( $npc ) {
	$keys = array();
	foreach ( ps_pen_paper_physics_npc_sources( $npc ) as $key => $label ) {
		$target = ps_pen_paper_physics_npc_effect_target( $key );
		if ( null === $target ) { continue; }
		foreach ( $npc[ 'value' === $target['field'] ? 'values' : 'properties' ] as $entry ) {
			if ( $entry['label'] !== $target['label'] ) { continue; }
			if ( is_int( $entry['value'] ) || ( preg_match( '/^-?(0|[1-9]\d{0,6})$/D', $entry['value'] ) && abs( (int) $entry['value'] ) <= 1000000 ) ) { $keys[] = $key; }
		}
	}
	return $keys;
}

function ps_pen_paper_physics_plan_npc_effects( $scope, $participants, $snapshot, $operations ) {
	$plans = array();
	foreach ( $operations as $operation ) {
		$target = ps_pen_paper_physics_npc_effect_target( $operation['target'] );
		$inventory = ps_pen_paper_physics_inventory_effect_target( $operation['target'] );
		if ( null === $target && null === $inventory ) { continue; }
		$role = ( $target ?? $inventory )['role']; $id = $participants[ $role ] ?? 0;
		$post = ps_pen_paper_record_post( $id );
		if ( ! $post || 'pspp_npc' !== $post->post_type ) { continue; }
		if ( ! isset( $plans[ $id ] ) ) {
			$before = ps_pen_paper_get_npc( $scope, $id );
			if ( is_wp_error( $before ) ) { return $before; }
			if ( 'figure' !== $before['status'] || ps_pen_paper_physics_npc_snapshot( $before ) !== ( $snapshot['actors'][ $role ]['npc'] ?? null ) ) { return ps_pen_paper_physics_conflict(); }
			$plans[ $id ] = array( 'type' => 'npc', 'before' => $before, 'after' => $before );
		}
		if ( null !== $target ) {
			$after = ps_pen_paper_physics_catalogue_set_numeric_value( 'npc', $plans[ $id ]['after'],
				$target['field'], $target['label'], $operation['before'], $operation['after'] );
			if ( is_wp_error( $after ) ) { return $after; }
			$plans[ $id ]['after'] = $after;
		} else {
			$item = $plans[ $id ]['after']['npc']['inventory']['items'][ $inventory['instance'] ]['item'] ?? null;
			if ( null === $item ) { return ps_pen_paper_physics_conflict(); }
			$after = ps_pen_paper_physics_catalogue_set_numeric_value( 'item', array( 'revision' => 1, 'item' => $item ),
				'property', $inventory['property'], $operation['before'], $operation['after'] );
			if ( is_wp_error( $after ) ) { return $after; }
			$plans[ $id ]['after']['npc']['inventory']['items'][ $inventory['instance'] ]['item'] = $after['item'];
		}
	}
	foreach ( $plans as &$plan ) {
		$plan['after']['revision']++;
		if ( ! ps_pen_paper_valid_npc_state( $plan['after'] ) ) { return ps_pen_paper_npc_error(); }
	}
	unset( $plan );
	ksort( $plans, SORT_NUMERIC );
	return $plans;
}

function ps_pen_paper_physics_inventory_numeric_sources( $snapshot ) {
	$keys = array();
	foreach ( $snapshot['items'] as $id => $instance ) {
		foreach ( $instance['item']['properties'] as $label => $value ) {
			if ( ! preg_match( '/^-?(0|[1-9]\d{0,6})$/D', $value ) || abs( (int) $value ) > 1000000 ) { continue; }
			foreach ( array( 'actor', 'target' ) as $role ) {
				$key = $role . ':inventory:instance:' . $id . ':property:' . $label;
				if ( ps_pen_paper_physics_program_key( $key ) ) { $keys[] = $key; }
			}
		}
	}
	return $keys;
}

function ps_pen_paper_physics_context_effect_state( $targets, &$facts, &$state, &$bounds ) {
	foreach ( $targets as $key ) {
		if ( isset( $facts[ $key ] ) && is_int( $facts[ $key ] ) ) {
			$state[ $key ] = $facts[ $key ];
			unset( $facts[ $key ] );
			$bounds[ $key ] = array( 'min' => -1000000, 'max' => 1000000 );
		}
	}
}

function ps_pen_paper_physics_plan_inventory_effects( $scope, $participants, $snapshot, $operations, $resolving_item_use = null ) {
	$plans = array();
	foreach ( $operations as $operation ) {
		$target = ps_pen_paper_physics_inventory_effect_target( $operation['target'] );
		if ( null === $target ) { continue; }
		$id = $participants[ $target['role'] ] ?? 0; $instance = $target['instance'];
		if ( ! $id ) { return ps_pen_paper_physics_conflict(); }
		$post = ps_pen_paper_record_post( $id );
		if ( $post && 'pspp_npc' === $post->post_type ) { continue; }
		if ( ! isset( $plans[ $id ] ) ) {
			$before = ps_pen_paper_gear_state( $id );
			if ( is_wp_error( $before ) ) { return $before; }
			if ( ( $snapshot['actors'][ $target['role'] ]['gear']['revision'] ?? null ) !== $before['revision'] ||
				( $snapshot['actors'][ $target['role'] ]['gear']['active'] ?? null ) !== $before['active'] ) { return ps_pen_paper_physics_conflict(); }
			if ( null !== $before['pending'] ) {
				return new WP_Error( 'physics_inventory_pending', __( 'Für eine Inventarwirkung muss zuerst der offene Ausrüstungsantrag bestätigt oder verworfen werden. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			$reserved = ps_pen_paper_equipment_reserved_items( $scope, $id );
			if ( is_wp_error( $reserved ) ) { return $reserved; }
			$plans[ $id ] = array( 'before' => $before, 'after' => $before, 'reserved' => $reserved );
		}
		if ( in_array( $instance, $plans[ $id ]['reserved'], true ) ||
			( isset( $plans[ $id ]['before']['uses']['pending'][ $instance ] ) && $instance !== $resolving_item_use ) ) {
			return new WP_Error( 'item_reserved', __( 'Ein Wirkungsziel ist für einen Handel oder eine Gegenstandsnutzung reserviert. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
		}
		$item = $plans[ $id ]['after']['active']['items'][ $instance ]['item'] ?? null;
		if ( null === $item ) { return ps_pen_paper_physics_conflict(); }
		$value = ps_pen_paper_physics_catalogue_numeric_value( 'item', array( 'item' => $item ), 'property', $target['property'] );
		if ( is_wp_error( $value ) ) { return $value; }
		if ( $value !== $operation['before'] ) { return ps_pen_paper_physics_conflict(); }
		$plans[ $id ]['after']['active']['items'][ $instance ]['item']['properties'][ $target['property'] ] = (string) $operation['after'];
	}
	foreach ( $plans as &$plan ) {
		unset( $plan['reserved'] );
		$plan['after']['revision']++;
		$valid = ps_pen_paper_validate_gear_state( $plan['after'] );
		if ( is_wp_error( $valid ) ) { return $valid; }
	}
	unset( $plan );
	ksort( $plans, SORT_NUMERIC );
	return $plans;
}

function ps_pen_paper_write_physics_inventory_locked( $scope, $plans, $token, &$event_ids ) {
	$rules = ps_pen_paper_get_rules( (int) $scope->ID );
	foreach ( $plans as $id => $plan ) {
		$character = ps_pen_paper_get_character( $scope, $id );
		if ( ! $character ) { return ps_pen_paper_physics_conflict(); }
		$written = ps_pen_paper_write_document_event( (int) $scope->ID, $id, '_pspp_gear', $plan['before'], $plan['after'], array(
			'kind' => 'gear_saved', 'visibility' => 'owner', 'recipient_id' => (int) $character->post_author,
			'fields' => array(), 'rules_revision' => $rules['revision'], 'physics_execution_id' => $token,
		), false );
		if ( is_wp_error( $written ) ) { return $written; }
		$event_ids[] = $written;
	}
	return true;
}

function ps_pen_paper_physics_inventory_sources( $snapshot ) {
	$sources = array();
	foreach ( $snapshot['items'] as $id => $instance ) {
		foreach ( array( 'actor', 'target' ) as $role ) {
			$prefix = $role . ':inventory:instance:' . $id . ':';
			$label = $instance['item']['name'] . ' · ' . substr( $id, 0, 8 );
			foreach ( array( 'present' => __( 'Vorhanden', 'ps-pen-paper' ), 'name' => __( 'Name', 'ps-pen-paper' ), 'location' => __( 'Lagerplatz', 'ps-pen-paper' ) ) as $field => $caption ) {
				$sources[ $prefix . $field ] = $label . ' · ' . $caption;
			}
			foreach ( $instance['item']['properties'] as $field => $value ) { $sources[ $prefix . 'property:' . $field ] = $label . ' · ' . $field; }
			foreach ( $instance['item']['slots'] ?? array() as $slot => $definition ) {
				$sources[ $prefix . 'slot:' . $slot . ':occupied' ] = $label . ' / ' . $definition['label'];
			}
		}
	}
	foreach ( $sources as $key => $label ) {
		if ( ! ps_pen_paper_physics_program_key( $key ) ) { unset( $sources[ $key ] ); continue; }
		$sources[ $key ] = wp_html_excerpt( $label, 45, '' );
	}
	return $sources;
}

function ps_pen_paper_physics_context_snapshot( $scope, $participants, $keys, $map_tokens = null ) {
	if ( null !== $map_tokens ) {
		if ( ! is_array( $map_tokens ) || array( 'actor', 'target' ) !== array_keys( $map_tokens ) ) { return ps_pen_paper_physics_conflict(); }
		foreach ( $map_tokens as $id ) {
			if ( ! is_string( $id ) || ( '' !== $id && ! wp_is_uuid( $id ) ) ) { return ps_pen_paper_physics_conflict(); }
		}
	}
	if ( ! $keys ) { return null; }
	$snapshot = array( 'keys' => $keys, 'actors' => array(), 'map' => null, 'tokens' => array( 'actor' => '', 'target' => '' ) );
	foreach ( $participants as $role => $id ) {
		if ( ! $id ) { continue; }
		$post = ps_pen_paper_record_post( $id );
		if ( $post && 'pspp_npc' === $post->post_type ) {
			$npc = ps_pen_paper_get_npc( $scope, $id );
			if ( is_wp_error( $npc ) ) { return $npc; }
			if ( 'figure' !== $npc['status'] ) { return ps_pen_paper_physics_conflict(); }
			$snapshot['actors'][ $role ] = array( 'name' => $npc['npc']['name'], 'avatar' => $npc['npc']['asset_id'] > 0,
				'gear' => ps_pen_paper_physics_npc_gear( $npc ), 'npc' => ps_pen_paper_physics_npc_snapshot( $npc ) );
			continue;
		}
		$character = ps_pen_paper_get_character( $scope, $id );
		if ( ! $character ) { return ps_pen_paper_physics_conflict(); }
		$state = ps_pen_paper_resolve_character_state( $scope, $character, false );
		$gear = ps_pen_paper_gear_state( $id );
		if ( is_wp_error( $state ) || is_wp_error( $gear ) ) { return is_wp_error( $state ) ? $state : $gear; }
		if ( ! $state['active'] ) { return ps_pen_paper_physics_conflict(); }
		$portrait_id = 'shared' === ( $state['context']['mode'] ?? '' ) ? $state['context']['source_id'] : $id;
		$portrait = ps_pen_paper_portrait_state( $portrait_id );
		if ( is_wp_error( $portrait ) ) { return $portrait; }
		$snapshot['actors'][ $role ] = array( 'name' => $state['active']['name'], 'avatar' => $portrait['active']['asset_id'] > 0,
			'gear' => array( 'revision' => $gear['revision'], 'active' => $gear['active'], 'pending' => null ) );
	}
	$uses_map = (bool) array_filter( $keys, static function ( $key ) { return false !== strpos( $key, ':map:' ); } );
	if ( $uses_map ) {
		$selection = ps_pen_paper_map_selection( $scope );
		if ( is_wp_error( $selection ) ) { return $selection; }
		$scene = $selection['scene_id'] ? ps_pen_paper_get_scene( $scope, $selection['scene_id'] ) : null;
		if ( is_wp_error( $scene ) ) { return $scene; }
		if ( $scene && $scene['published'] ) {
			$snapshot['map'] = array_intersect_key( $scene['published'], array_flip( array( 'title', 'text', 'asset_id', 'width', 'height', 'grid', 'tokens' ) ) );
		}
		if ( null !== $map_tokens ) {
			$snapshot['tokens'] = $map_tokens;
		} else {
			foreach ( $participants as $role => $id ) {
				$character = $id ? ps_pen_paper_get_character( $scope, $id ) : null;
				if ( ! $character ) { continue; }
				$matches = array_filter( $snapshot['map']['tokens'] ?? array(), static function ( $token ) use ( $character ) {
					return $token['owner_id'] === (int) $character->post_author;
				} );
				if ( 1 === count( $matches ) ) { $snapshot['tokens'][ $role ] = reset( $matches )['id']; }
			}
		}
	}
	$facts = ps_pen_paper_physics_context_facts( $snapshot );
	return is_wp_error( $facts ) ? $facts : $snapshot;
}

function ps_pen_paper_physics_context_facts( $snapshot ) {
	$error = new WP_Error( 'physics_context_invalid', __( 'Eine verwendete Inventar- oder Rasterquelle ist nicht verfügbar. Wähle die passenden Figuren und bei Rasterquellen eindeutige Marker.', 'ps-pen-paper' ) );
	if ( ! is_array( $snapshot ) || array( 'keys', 'actors', 'map', 'tokens' ) !== array_keys( $snapshot ) ||
		! is_array( $snapshot['keys'] ) || array_values( $snapshot['keys'] ) !== $snapshot['keys'] || count( $snapshot['keys'] ) > 10000 ||
		! is_array( $snapshot['actors'] ) || ! is_array( $snapshot['tokens'] ) ||
		array( 'actor', 'target' ) !== array_keys( $snapshot['tokens'] ) ) { return $error; }
	foreach ( $snapshot['actors'] as $role => $actor ) {
		if ( ! in_array( $role, array( 'actor', 'target' ), true ) || ! is_array( $actor ) ||
			! in_array( array_keys( $actor ), array( array( 'name', 'avatar', 'gear' ), array( 'name', 'avatar', 'gear', 'npc' ) ), true ) ||
			! is_string( $actor['name'] ) || '' === trim( $actor['name'] ) || strlen( $actor['name'] ) > 200 ||
			! is_bool( $actor['avatar'] ) || ! is_array( $actor['gear'] ) ||
			array( 'revision', 'active', 'pending' ) !== array_keys( $actor['gear'] ) || null !== $actor['gear']['pending'] ||
			! is_array( $actor['gear']['active'] ) || ! in_array( array_keys( $actor['gear']['active'] ),
				array( array( 'items', 'slots' ), array( 'items', 'slots', 'placements' ) ), true ) ) { return $error; }
		$default = array( 'revision' => 0, 'active' => array( 'items' => array(), 'slots' => array() ), 'pending' => null );
		if ( $default !== $actor['gear'] && is_wp_error( ps_pen_paper_validate_gear_state( $actor['gear'] ) ) ) { return $error; }
		if ( isset( $actor['npc'] ) && ( ! ps_pen_paper_valid_npc_state( $actor['npc'] ) || 'figure' !== $actor['npc']['status'] ||
			'' !== $actor['npc']['npc']['description'] || '' !== $actor['npc']['npc']['secret'] ||
			$actor['name'] !== $actor['npc']['npc']['name'] || $actor['avatar'] !== ( $actor['npc']['npc']['asset_id'] > 0 ) ||
			$actor['gear'] !== ps_pen_paper_physics_npc_gear( $actor['npc'] ) ) ) { return $error; }
	}
	if ( null !== $snapshot['map'] && ( ! is_array( $snapshot['map'] ) ||
		array( 'title', 'text', 'asset_id', 'width', 'height', 'grid', 'tokens' ) !== array_keys( $snapshot['map'] ) ||
		is_wp_error( ps_pen_paper_validate_scene_snapshot( $snapshot['map'] ) ) ) ) { return $error; }
	$tokens = array_column( $snapshot['map']['tokens'] ?? array(), null, 'id' ); $selected = array();
	foreach ( $snapshot['tokens'] as $role => $id ) {
		if ( ! is_string( $id ) || ( '' !== $id && ! isset( $tokens[ $id ] ) ) ) { return $error; }
		if ( '' !== $id ) { $selected[ $role ] = $tokens[ $id ]; }
	}
	$facts = array(); $previous = null;
	foreach ( $snapshot['keys'] as $key ) {
		if ( ! is_string( $key ) || ( null !== $previous && strcmp( $previous, $key ) >= 0 ) ) { return $error; }
		$previous = $key;
		if ( preg_match( '/^(actor|target):(.+)$/D', $key, $match ) && 0 !== strpos( $match[2], 'map:' ) ) {
			$actor = $snapshot['actors'][ $match[1] ] ?? null;
			if ( ! $actor ) { return $error; }
			$source = $match[2];
			if ( 'name' === $source ) { $facts[ $key ] = $actor['name']; }
			elseif ( 'avatar:present' === $source ) { $facts[ $key ] = $actor['avatar']; }
			elseif ( 0 === strpos( $source, 'npc:' ) ) {
				if ( ! isset( $actor['npc'] ) ) { return $error; }
				$npc = $actor['npc']['npc']; $field = substr( $source, 4 );
				if ( preg_match( '/^(tag|category):(.+)$/D', $field, $predicate ) ) {
					if ( ! ps_pen_paper_valid_gallery_tags( array( $predicate[2] ) ) ) { return $error; }
					$facts[ $key ] = in_array( $predicate[2], ps_pen_paper_entity_tags( $npc, 'tag' === $predicate[1] ? 'tags' : 'categories' ), true );
				} elseif ( preg_match( '/^(value|property):(.+)$/D', $field, $property ) ) {
					$rows = 'value' === $property[1] ? ps_pen_paper_npc_effective_values( $npc ) : $npc['properties'];
					if ( is_wp_error( $rows ) ) { return $rows; }
					$value = null;
					foreach ( $rows as $row ) { if ( $row['label'] === $property[2] ) { $value = $row['value']; break; } }
					if ( ! ps_pen_paper_physics_program_scalar( $value ) ) { return $error; }
					if ( is_string( $value ) && preg_match( '/^-?(0|[1-9]\d{0,6})$/D', $value ) && abs( (int) $value ) <= 1000000 ) { $value = (int) $value; }
					$facts[ $key ] = $value;
				} else {
					if ( ! in_array( $field, array( 'kind', 'entry_tag', 'level' ), true ) || ! isset( $npc[ $field ] ) ) { return $error; }
					$facts[ $key ] = $npc[ $field ];
				}
			}
			elseif ( preg_match( '/^slot:([a-z][a-z0-9_-]{0,39}):occupied$/D', $source, $slot ) ) {
				$facts[ $key ] = isset( $actor['gear']['active']['slots'][ $slot[1] ] );
			} elseif ( preg_match( '/^slot:([a-z][a-z0-9_-]{0,39}):item:(name|entry_tag|property:.+|tag:.+|category:.+)$/D', $source, $slot ) ) {
				$instance = $actor['gear']['active']['slots'][ $slot[1] ] ?? null;
				$item = null !== $instance ? $actor['gear']['active']['items'][ $instance ]['item'] : null;
				if ( preg_match( '/^(tag|category):(.+)$/D', $slot[2], $predicate ) ) {
					if ( ! ps_pen_paper_valid_gallery_tags( array( $predicate[2] ) ) ) { return $error; }
					$facts[ $key ] = null !== $item && in_array( $predicate[2], ps_pen_paper_entity_tags( $item, 'tag' === $predicate[1] ? 'tags' : 'categories' ), true );
				} else {
					if ( null === $item ) { return $error; }
					$value = 0 === strpos( $slot[2], 'property:' ) ? ( $item['properties'][ substr( $slot[2], 9 ) ] ?? null ) : ( $item[ $slot[2] ] ?? null );
					if ( null === $value || ! ps_pen_paper_physics_program_scalar( $value ) ) { return $error; }
					if ( 0 === strpos( $slot[2], 'property:' ) && is_string( $value ) && preg_match( '/^-?(0|[1-9]\d{0,6})$/D', $value ) && abs( (int) $value ) <= 1000000 ) { $value = (int) $value; }
					$facts[ $key ] = $value;
				}
			} elseif ( preg_match( '/^inventory:instance:([^:]+):(present|name|location|property:.+|slot:[a-z][a-z0-9_-]{0,39}:occupied)$/D', $source, $inventory ) ) {
				if ( ! wp_is_uuid( $inventory[1] ) ) { return $error; }
				$gear = $actor['gear']['active']; $id = $inventory[1]; $field = $inventory[2];
				$item = $gear['items'][ $id ]['item'] ?? null;
				if ( 'present' === $field ) { $facts[ $key ] = null !== $item; continue; }
				if ( null === $item ) { return $error; }
				if ( 'location' === $field ) {
					$location = $gear['placements'][ $id ] ?? null; $root = array_search( $id, $gear['slots'], true );
					$facts[ $key ] = $location ? $location['container'] . ':' . $location['slot'] : ( false !== $root ? 'root:' . $root : '' );
				} elseif ( preg_match( '/^slot:([^:]+):occupied$/D', $field, $slot ) ) {
					if ( ! isset( $item['slots'][ $slot[1] ] ) ) { return $error; }
					$facts[ $key ] = false;
					foreach ( $gear['placements'] ?? array() as $location ) {
						if ( $location['container'] === $id && $location['slot'] === $slot[1] ) { $facts[ $key ] = true; break; }
					}
				} else {
					$value = 'name' === $field ? $item['name'] : ( $item['properties'][ substr( $field, 9 ) ] ?? null );
					if ( null === $value || ! ps_pen_paper_physics_program_scalar( $value ) ) { return $error; }
					if ( 'name' !== $field && is_string( $value ) && preg_match( '/^-?(0|[1-9]\d{0,6})$/D', $value ) && abs( (int) $value ) <= 1000000 ) { $value = (int) $value; }
					$facts[ $key ] = $value;
				}
			} elseif ( preg_match( '/^inventory:(entry|tag|category):(.+)$/D', $source, $inventory ) ) {
				if ( 'entry' === $inventory[1] ? ! wp_is_uuid( $inventory[2] ) : ! ps_pen_paper_valid_gallery_tags( array( $inventory[2] ) ) ) { return $error; }
				$facts[ $key ] = false;
				foreach ( $actor['gear']['active']['items'] as $instance ) {
					$item = $instance['item'];
					$matches = 'entry' === $inventory[1] ? ( $item['entry_tag'] ?? '' ) === $inventory[2] :
						in_array( $inventory[2], ps_pen_paper_entity_tags( $item, 'tag' === $inventory[1] ? 'tags' : 'categories' ), true );
					if ( $matches ) { $facts[ $key ] = true; break; }
				}
			} else { return $error; }
		} elseif ( 'table:map:present' === $key ) { $facts[ $key ] = null !== $snapshot['map']; }
		elseif ( 'table:map:grid' === $key ) {
			if ( null === $snapshot['map'] ) { return $error; }
			$facts[ $key ] = $snapshot['map']['grid'];
		} elseif ( preg_match( '/^(actor|target):map:(x|y)$/D', $key, $position ) ) {
			if ( ! isset( $selected[ $position[1] ] ) ) { return $error; }
			$facts[ $key ] = $selected[ $position[1] ][ $position[2] ];
		} elseif ( 'table:map:distance100' === $key ) {
			if ( ! isset( $selected['actor'], $selected['target'] ) || ! $snapshot['map']['grid'] ) { return $error; }
			$dx = ( $selected['actor']['x'] - $selected['target']['x'] ) * $snapshot['map']['width'];
			$dy = ( $selected['actor']['y'] - $selected['target']['y'] ) * $snapshot['map']['height'];
			$squared = $dx * $dx + $dy * $dy; $unit = 100 * $snapshot['map']['grid'];
			$low = 0; $high = intdiv( abs( $dx ) + abs( $dy ) + $unit - 1, $unit );
			while ( $low < $high ) {
				$middle = intdiv( $low + $high, 2 ); $distance = $middle * $unit;
				if ( $distance * $distance >= $squared ) { $high = $middle; } else { $low = $middle + 1; }
			}
			$facts[ $key ] = $low;
		} else { return $error; }
	}
	return $facts;
}

function ps_pen_paper_physics_context_receipt( $physics, $snapshot ) {
	if ( null === $snapshot ) { return $physics; }
	$physics['base_version'] = $physics['version']; $physics['version'] = 12; $physics['runtime_context'] = $snapshot;
	return $physics;
}
