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
		'/^(?:choice:(?:actor|target):|(?:actor|target):(?:name$|avatar:present$|condition:|npc:|inventory:|slot:|map:)|table:map:)/D' );
	$keys = array_values( array_unique( array_merge( $keys, ps_pen_paper_physics_context_effect_targets( $program, $programs, $symbols ) ) ) );
	sort( $keys, SORT_STRING );
	return $keys;
}

function ps_pen_paper_physics_choice_field( $field ) {
	return is_array( $field ) && ( 'choice' === ( $field['type'] ?? null ) ||
		( 'text' === ( $field['type'] ?? null ) && ! empty( $field['choices'] ) ) );
}

function ps_pen_paper_physics_choice_value_valid( $field, $value ) {
	return ps_pen_paper_physics_choice_field( $field ) && is_array( $field['choices'] ?? null ) &&
		is_string( $value ) && ps_pen_paper_physics_program_scalar( $value ) &&
		( '' === $value ? empty( $field['required'] ) : in_array( $value, $field['choices'], true ) );
}

function ps_pen_paper_physics_inventory_effect_target( $key ) {
	if ( ! preg_match( '/^(actor|target):inventory:instance:([^:]+):property:(.+)$/D', $key, $match ) || ! wp_is_uuid( $match[2] ) ) { return null; }
	return array( 'role' => $match[1], 'instance' => $match[2], 'property' => $match[3] );
}

function ps_pen_paper_physics_map_object_effect_target( $key ) {
	if ( ! preg_match( '/^target:map:object:property:(.+)$/D', $key, $match ) ) { return null; }
	return array( 'role' => 'target', 'property' => $match[1] );
}

function ps_pen_paper_physics_map_object_source_symbols( $tokens, $symbols ) {
	$group_id = null;
	$by_value = array();
	foreach ( $symbols as $symbol ) {
		if ( 'group' === $symbol['kind'] && 'source' === $symbol['value'] ) { $group_id = $symbol['id']; }
		if ( null === $group_id && 'source' === $symbol['kind'] && ! empty( $symbol['groups'][0] ) ) { $group_id = $symbol['groups'][0]; }
		if ( 'source' === $symbol['kind'] ) { $by_value[ $symbol['value'] ] = true; }
	}
	$add = static function ( $key, $label ) use ( &$symbols, &$by_value, $group_id ) {
		if ( isset( $by_value[ $key ] ) ) { return true; }
		$namespace = hex2bin( '73c10b08c5b64a3c9c6a9c8171ba8bf4' );
		$hash = sha1( $namespace . $key, true );
		$hash[6] = chr( ( ord( $hash[6] ) & 0x0f ) | 0x50 );
		$hash[8] = chr( ( ord( $hash[8] ) & 0x3f ) | 0x80 );
		$hex = bin2hex( substr( $hash, 0, 16 ) );
		$id = substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' .
			substr( $hex, 16, 4 ) . '-' . substr( $hex, 20, 12 );
		foreach ( $symbols as $symbol ) {
			if ( $symbol['id'] === $id && ( 'source' !== $symbol['kind'] || $symbol['value'] !== $key ) ) {
				return new WP_Error( 'physics_symbol_collision', __( 'Zwei Engine-Symbole verwenden dieselbe Kennung.', 'ps-pen-paper' ) );
			}
		}
		$symbols[] = array( 'id' => $id, 'kind' => 'source', 'scope' => 'runtime',
			'label' => wp_html_excerpt( $label, 200, '' ), 'value' => $key, 'aliases' => array(),
			'active' => true, 'groups' => $group_id ? array( $group_id ) : array(), 'relations' => array() );
		$by_value[ $key ] = true;
		return true;
	};
	$effects = array();
	foreach ( $tokens as $token ) {
		if ( 'object' !== ( $token['type'] ?? null ) || ! isset( $token['id'], $token['object'] ) ||
			! ps_pen_paper_valid_scene_object_inventory( $token['object'], $token['id'] ) ) { continue; }
		$item = $token['object']['items'][ $token['id'] ]['item'];
		$entries = array( 'target:map:object:present' => __( 'Kartenobjekt · vorhanden', 'ps-pen-paper' ) );
		foreach ( $item['properties'] as $label => $value ) {
			$key = 'target:map:object:property:' . $label;
			$entries[ $key ] = __( 'Kartenobjekt · Eigenschaft · ', 'ps-pen-paper' ) . $label;
			if ( preg_match( '/^-?(0|[1-9]\d{0,6})$/D', (string) $value ) && abs( (int) $value ) <= 1000000 ) { $effects[] = $key; }
		}
		foreach ( array( 'tags' => 'tag', 'categories' => 'category' ) as $field => $kind ) {
			foreach ( ps_pen_paper_entity_tags( $item, $field ) as $value ) {
				$entries[ 'target:map:object:' . $kind . ':' . $value ] =
					__( 'Kartenobjekt · ', 'ps-pen-paper' ) . ( 'tag' === $kind ? __( 'Tag · ', 'ps-pen-paper' ) : __( 'Kategorie · ', 'ps-pen-paper' ) ) . $value;
			}
		}
		foreach ( $entries as $key => $label ) {
			$result = $add( $key, $label );
			if ( is_wp_error( $result ) ) { return $result; }
		}
	}
	return array( 'symbols' => $symbols, 'effect_sources' => array_values( array_unique( $effects ) ) );
}

function ps_pen_paper_physics_npc_effect_target( $key ) {
	if ( ! preg_match( '/^(actor|target):npc:(value|property):(.+)$/D', $key, $match ) ) { return null; }
	return array( 'role' => $match[1], 'field' => $match[2], 'label' => $match[3] );
}

function ps_pen_paper_physics_context_effect_targets( $program, $programs, $symbols ) {
	return array_values( array_filter( ps_pen_paper_physics_program_effect_sources( $program, $programs, $symbols ),
		static function ( $key ) { return 'actor:inventory:action_item:amount' === $key ||
			ps_pen_paper_physics_inventory_effect_target( $key ) || ps_pen_paper_physics_npc_effect_target( $key ) ||
			ps_pen_paper_physics_map_object_effect_target( $key ); } ) );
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
			$bounds[ $key ] = 'actor:inventory:action_item:amount' === $key
				? array( 'min' => 0, 'max' => 1 ) : array( 'min' => -1000000, 'max' => 1000000 );
		}
	}
}

function ps_pen_paper_physics_plan_map_object_effects( $scope, $snapshot, $operations ) {
	$plan = null;
	if ( isset( $snapshot['adventure_ref'] ) ) {
		$token_id = $snapshot['adventure_ref']['token_id'];
		$tokens = array_column( $snapshot['map']['tokens'] ?? array(), null, 'id' );
		$token = $tokens[ $token_id ] ?? null;
		if ( ! $token || 'object' !== ( $token['type'] ?? null ) || ! isset( $token['object'] ) ||
			! ps_pen_paper_valid_scene_object_inventory( $token['object'], $token_id ) ) { return ps_pen_paper_physics_conflict(); }
		$changed = false;
		foreach ( $operations as $operation ) {
			$target = ps_pen_paper_physics_map_object_effect_target( $operation['target'] );
			if ( null === $target ) { continue; }
			$value = $token['object']['items'][ $token_id ]['item']['properties'][ $target['property'] ] ?? null;
			if ( null === $value || ! preg_match( '/^-?(0|[1-9]\d{0,6})$/D', (string) $value ) ||
				abs( (int) $value ) > 1000000 || (int) $value !== $operation['before'] ) { return ps_pen_paper_physics_conflict(); }
			$token['object']['items'][ $token_id ]['item']['properties'][ $target['property'] ] = (string) $operation['after'];
			$changed = true;
		}
		if ( ! $changed ) { return null; }
		if ( ! ps_pen_paper_valid_scene_object_inventory( $token['object'], $token_id ) ) { return ps_pen_paper_physics_conflict(); }
		$updated = $snapshot['map'];
		$updated_tokens = array();
		foreach ( $snapshot['map']['tokens'] as $candidate ) {
			if ( $candidate['id'] === $token_id ) { $candidate['object'] = $token['object']; }
			$updated_tokens[] = $candidate;
		}
		$updated['tokens'] = $updated_tokens;
		return array( 'adventure_ref' => $snapshot['adventure_ref'], 'object' => $token['object'], 'map' => $updated );
	}
	foreach ( $operations as $operation ) {
		$target = ps_pen_paper_physics_map_object_effect_target( $operation['target'] );
		if ( null === $target ) { continue; }
		if ( ! isset( $snapshot['map_ref'], $snapshot['tokens']['target'], $snapshot['map'] ) ) { return ps_pen_paper_physics_conflict(); }
		$selection = ps_pen_paper_map_selection( $scope );
		if ( is_wp_error( $selection ) || $selection['scene_id'] !== $snapshot['map_ref']['scene_id'] ) { return ps_pen_paper_physics_conflict(); }
		$before = ps_pen_paper_get_scene( $scope, $selection['scene_id'] );
		if ( is_wp_error( $before ) || $before['revision'] !== $snapshot['map_ref']['revision'] ||
			$before['publication'] !== $snapshot['map_ref']['publication'] || ! $before['published'] ) { return ps_pen_paper_physics_conflict(); }
		$token_id = $snapshot['tokens']['target']; $published = array_column( $before['published']['tokens'], null, 'id' );
		$draft = array_column( $before['draft']['tokens'], null, 'id' );
		if ( ! isset( $published[ $token_id ]['object'], $draft[ $token_id ]['object'] ) ||
			$published[ $token_id ]['object'] !== $draft[ $token_id ]['object'] ||
			( $snapshot['map']['tokens'] ? ( array_column( $snapshot['map']['tokens'], null, 'id' )[ $token_id ]['object'] ?? null ) : null ) !== $published[ $token_id ]['object'] ) {
			return ps_pen_paper_physics_conflict();
		}
		if ( null === $plan ) { $plan = array( 'scene_id' => $selection['scene_id'], 'before' => $before, 'after' => $before ); }
		$item = $plan['after']['published']['tokens'][ array_search( $token_id, array_column( $plan['after']['published']['tokens'], 'id' ), true ) ]['object']['items'][ $token_id ]['item'] ?? null;
		$value = $item['properties'][ $target['property'] ] ?? null;
		if ( null === $value || ! preg_match( '/^-?(0|[1-9]\d{0,6})$/D', (string) $value ) ||
			abs( (int) $value ) > 1000000 || (int) $value !== $operation['before'] ) { return ps_pen_paper_physics_conflict(); }
		$updated = (string) $operation['after'];
		foreach ( array( 'published', 'draft' ) as $part ) {
			foreach ( $plan['after'][ $part ]['tokens'] as &$token ) {
				if ( $token['id'] === $token_id ) { $token['object']['items'][ $token_id ]['item']['properties'][ $target['property'] ] = $updated; }
			}
			unset( $token );
		}
	}
	if ( null !== $plan ) {
		$plan['after']['revision']++;
		if ( is_wp_error( ps_pen_paper_validate_scene_state( $plan['after'] ) ) ) { return ps_pen_paper_scene_error(); }
	}
	return $plan;
}

function ps_pen_paper_write_physics_map_object_locked( $scope, $plan, &$event_ids ) {
	if ( null === $plan ) { return true; }
	$before = ps_pen_paper_get_scene( $scope, $plan['scene_id'] );
	if ( is_wp_error( $before ) || $before !== $plan['before'] ) { return ps_pen_paper_physics_conflict(); }
	$written = ps_pen_paper_scene_event_locked( $scope, $plan['scene_id'], $before, $plan['after'], 'map_moved' );
	if ( is_wp_error( $written ) ) { return $written; }
	$event_ids[] = $written;
	return true;
}

function ps_pen_paper_physics_plan_inventory_effects( $scope, $participants, $snapshot, $operations, $resolving_item_use = null ) {
	$plans = array();
	foreach ( $operations as $operation ) {
		$target = ps_pen_paper_physics_inventory_effect_target( $operation['target'] );
		$consume = 'actor:inventory:action_item:amount' === $operation['target'];
		if ( $consume ) {
			if ( $operation['before'] === $operation['after'] ) { continue; }
			if ( 1 !== $operation['before'] || 0 !== $operation['after'] ||
				! wp_is_uuid( $snapshot['action']['item']['id'] ?? '' ) ) {
				return ps_pen_paper_physics_program_error( __( 'Der Aktionsgegenstand kann nur einmal verbraucht werden.', 'ps-pen-paper' ) );
			}
			$target = array( 'role' => 'actor', 'instance' => $snapshot['action']['item']['id'], 'property' => '' );
		}
		if ( null === $target ) { continue; }
		$id = $participants[ $target['role'] ] ?? 0; $instance = $target['instance'];
		if ( ! $id ) { return ps_pen_paper_physics_conflict(); }
		$post = ps_pen_paper_record_post( $id );
		if ( $post && 'pspp_npc' === $post->post_type ) {
			if ( $consume ) { return ps_pen_paper_physics_conflict(); }
			continue;
		}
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
		if ( $consume ) {
			$active = $plans[ $id ]['after']['active'];
			if ( ! isset( $active['items'][ $instance ] ) ) { return ps_pen_paper_physics_conflict(); }
			$loose = ps_pen_paper_require_loose_inventory_item( $active, $instance );
			if ( is_wp_error( $loose ) ) { return $loose; }
			if ( in_array( $instance, $active['slots'], true ) ) { return ps_pen_paper_equipment_error( 'item_unavailable' ); }
			unset( $plans[ $id ]['after']['active']['items'][ $instance ] );
			continue;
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

function ps_pen_paper_physics_consumed_source_key( $key ) {
	return 'physics:consumed:' . hash( 'sha256', $key );
}

function ps_pen_paper_physics_consumed_source_facts( $snapshot ) {
	$id = $snapshot['action']['item']['id'] ?? null;
	if ( null === $id || ! in_array( 'actor:inventory:action_item:amount', $snapshot['keys'], true ) ) { return array(); }
	$gear = $snapshot['actors']['actor']['gear']['active'];
	$remaining = $gear['items']; unset( $remaining[ $id ] );
	$changed = array();
	foreach ( $snapshot['keys'] as $key ) {
		$available = true; $value = null; $affected = false;
		$prefix = 'actor:inventory:instance:' . $id . ':';
		if ( 0 === strpos( $key, $prefix ) ) {
			$affected = true;
			if ( $key === $prefix . 'present' ) { $value = false; } else { $available = false; }
		} elseif ( preg_match( '/^actor:inventory:(entry|tag|category):(.+)$/D', $key, $match ) ) {
			$affected = true; $value = false;
			foreach ( $remaining as $instance ) {
				$item = $instance['item'];
				if ( 'entry' === $match[1] ? ( $item['entry_tag'] ?? '' ) === $match[2] :
					in_array( $match[2], ps_pen_paper_entity_tags( $item, 'tag' === $match[1] ? 'tags' : 'categories' ), true ) ) {
					$value = true; break;
				}
			}
		} elseif ( preg_match( '/^actor:slot:([^:]+):(occupied|item:.+)$/D', $key, $match ) &&
			( $gear['slots'][ $match[1] ] ?? null ) === $id ) {
			$affected = true;
			if ( 'occupied' === $match[2] || preg_match( '/^item:(tag|category):/', $match[2] ) ) { $value = false; }
			else { $available = false; }
		}
		if ( ! $affected ) { continue; }
		$marker = ps_pen_paper_physics_consumed_source_key( $key );
		$changed[ $marker ] = $available;
		if ( $available ) { $changed[ $marker . ':value' ] = $value; }
	}
	return $changed;
}

function ps_pen_paper_physics_context_snapshot( $scope, $participants, $keys, $map_tokens = null, $action = null, $map_override = null, $adventure_ref = null ) {
	if ( null !== $map_tokens ) {
		if ( ! is_array( $map_tokens ) || array( 'actor', 'target' ) !== array_keys( $map_tokens ) ) { return ps_pen_paper_physics_conflict(); }
		foreach ( $map_tokens as $id ) {
			if ( ! is_string( $id ) || ( '' !== $id && ! wp_is_uuid( $id ) ) ) { return ps_pen_paper_physics_conflict(); }
		}
	}
	if ( ( null === $map_override ) !== ( null === $adventure_ref ) ||
		( null !== $map_override && ( ! is_array( $map_override ) || is_wp_error( ps_pen_paper_validate_scene_snapshot( $map_override ) ) ||
			! is_array( $adventure_ref ) || array( 'run_id', 'revision', 'scene_id', 'token_id' ) !== array_keys( $adventure_ref ) ||
			! is_int( $adventure_ref['run_id'] ) || $adventure_ref['run_id'] < 1 ||
			! is_int( $adventure_ref['revision'] ) || $adventure_ref['revision'] < 1 ||
			! is_int( $adventure_ref['scene_id'] ) || $adventure_ref['scene_id'] < 1 ||
			! is_string( $adventure_ref['token_id'] ) || ! wp_is_uuid( $adventure_ref['token_id'] ) ||
			! is_array( $map_tokens ) || $map_tokens['target'] !== $adventure_ref['token_id'] ) ) ) {
		return ps_pen_paper_physics_conflict();
	}
	if ( ! $keys && ! isset( $action['item'] ) && null === $map_override ) { return null; }
	$snapshot = array( 'keys' => $keys, 'actors' => array(), 'map' => null, 'tokens' => array( 'actor' => '', 'target' => '' ) );
	$rules = ps_pen_paper_get_rules( $scope->ID );
	$fields = array_column( $rules['fields'] ?? array(), null, 'id' );
	if ( isset( $action['item'] ) ) { $snapshot['action'] = $action; }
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
		foreach ( $keys as $key ) {
			$prefix = 'choice:' . $role . ':';
			if ( 0 !== strpos( $key, $prefix ) ) { continue; }
			$field_id = substr( $key, strlen( $prefix ) );
			$value = $state['active']['values'][ $field_id ] ?? null;
			if ( ! isset( $fields[ $field_id ] ) || ! ps_pen_paper_physics_choice_value_valid( $fields[ $field_id ], $value ) ) {
				return ps_pen_paper_physics_conflict();
			}
			$snapshot['actors'][ $role ]['choices'][ $field_id ] = $value;
		}
		$condition_keys = array_filter( $keys, static function ( $key ) use ( $role ) {
			return 0 === strpos( $key, $role . ':condition:' );
		} );
		if ( $condition_keys ) {
			$policy = ps_pen_paper_condition_policy( $scope );
			$active = ps_pen_paper_character_conditions( $scope, $character, $state );
			if ( is_wp_error( $policy ) || is_wp_error( $active ) ) {
				return is_wp_error( $policy ) ? $policy : $active;
			}
			foreach ( $condition_keys as $key ) {
				$condition_id = substr( $key, strlen( $role . ':condition:' ) );
				if ( ! wp_is_uuid( $condition_id ) || ! isset( $policy['definitions'][ $condition_id ] ) ) {
					return ps_pen_paper_condition_error();
				}
				$snapshot['actors'][ $role ]['conditions'][ $condition_id ] = isset( $active[ $condition_id ] );
			}
		}
	}
	$uses_map = null !== $map_override || (bool) array_filter( $keys, static function ( $key ) { return false !== strpos( $key, ':map:' ); } );
	if ( $uses_map ) {
		if ( null !== $map_override ) {
			$snapshot['map'] = array_intersect_key( $map_override, array_flip( array( 'title', 'text', 'asset_id', 'width', 'height', 'grid', 'tokens' ) ) );
			$snapshot['adventure_ref'] = $adventure_ref;
		} else {
			$selection = ps_pen_paper_map_selection( $scope );
			if ( is_wp_error( $selection ) ) { return $selection; }
			$scene = $selection['scene_id'] ? ps_pen_paper_get_scene( $scope, $selection['scene_id'] ) : null;
			if ( is_wp_error( $scene ) ) { return $scene; }
			if ( $scene && $scene['published'] ) {
				$snapshot['map'] = array_intersect_key( $scene['published'], array_flip( array( 'title', 'text', 'asset_id', 'width', 'height', 'grid', 'tokens' ) ) );
				$snapshot['map_ref'] = array( 'scene_id' => (int) $selection['scene_id'], 'revision' => $scene['revision'],
					'publication' => $scene['publication'] );
			}
		}
		if ( null !== $map_tokens ) { $snapshot['tokens'] = $map_tokens; }
		foreach ( $participants as $role => $id ) {
			if ( ! $id || '' !== $snapshot['tokens'][ $role ] ) { continue; }
			$matches = array_filter( $snapshot['map']['tokens'] ?? array(), static function ( $token ) use ( $id ) {
				return ( $token['entity_id'] ?? 0 ) === $id;
			} );
			if ( ! $matches ) {
				$character = ps_pen_paper_get_character( $scope, $id );
				if ( $character ) {
					$matches = array_filter( $snapshot['map']['tokens'] ?? array(), static function ( $token ) use ( $character ) {
						return ! isset( $token['entity_id'] ) && $token['owner_id'] === (int) $character->post_author;
					} );
				}
			}
			if ( 1 === count( $matches ) ) { $snapshot['tokens'][ $role ] = reset( $matches )['id']; }
		}
		if ( $snapshot['map'] ) {
			$selected_ids = array_filter( $snapshot['tokens'] );
			foreach ( $snapshot['map']['tokens'] as &$token ) {
				if ( ! in_array( $token['id'], $selected_ids, true ) || 'object' !== $token['type'] ) { unset( $token['object'] ); }
				unset( $token['entity_id'], $token['visible'], $token['adventure_image'] );
			}
			unset( $token );
		}
	}
	$facts = ps_pen_paper_physics_context_facts( $snapshot, $rules );
	return is_wp_error( $facts ) ? $facts : $snapshot;
}

function ps_pen_paper_physics_context_facts( $snapshot, $rules = null ) {
	$error = new WP_Error( 'physics_context_invalid', __( 'Eine verwendete Figuren-, Inventar- oder Rasterquelle ist nicht verfügbar. Wähle die passenden Figuren und bei Rasterquellen eindeutige Marker.', 'ps-pen-paper' ) );
	if ( ! is_array( $snapshot ) || ! in_array( array_keys( $snapshot ),
		array( array( 'keys', 'actors', 'map', 'tokens' ), array( 'keys', 'actors', 'map', 'tokens', 'action' ),
			array( 'keys', 'actors', 'map', 'tokens', 'map_ref' ), array( 'keys', 'actors', 'map', 'tokens', 'action', 'map_ref' ),
			array( 'keys', 'actors', 'map', 'tokens', 'adventure_ref' ), array( 'keys', 'actors', 'map', 'tokens', 'action', 'adventure_ref' ) ), true ) ||
		! is_array( $snapshot['keys'] ) || array_values( $snapshot['keys'] ) !== $snapshot['keys'] || count( $snapshot['keys'] ) > 10000 ||
		! is_array( $snapshot['actors'] ) || ! is_array( $snapshot['tokens'] ) ||
		array( 'actor', 'target' ) !== array_keys( $snapshot['tokens'] ) ) { return $error; }
	foreach ( $snapshot['actors'] as $role => $actor ) {
		if ( ! in_array( $role, array( 'actor', 'target' ), true ) || ! is_array( $actor ) ||
			! in_array( array_keys( $actor ), array( array( 'name', 'avatar', 'gear' ), array( 'name', 'avatar', 'gear', 'npc' ),
				array( 'name', 'avatar', 'gear', 'choices' ), array( 'name', 'avatar', 'gear', 'conditions' ),
				array( 'name', 'avatar', 'gear', 'choices', 'conditions' ) ), true ) ||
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
		if ( isset( $actor['choices'] ) ) {
			if ( ! is_array( $rules ) || ! is_array( $rules['fields'] ?? null ) || ! is_array( $actor['choices'] ) || ! $actor['choices'] ) { return $error; }
			$fields = array_column( $rules['fields'], null, 'id' );
			foreach ( $actor['choices'] as $id => $value ) {
				if ( ! in_array( 'choice:' . $role . ':' . $id, $snapshot['keys'], true ) ||
					! isset( $fields[ $id ] ) || ! ps_pen_paper_physics_choice_value_valid( $fields[ $id ], $value ) ) { return $error; }
			}
		}
		if ( array_key_exists( 'conditions', $actor ) ) {
			if ( ! is_array( $actor['conditions'] ) || ! $actor['conditions'] ) { return $error; }
			foreach ( $actor['conditions'] as $id => $active ) {
				if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_bool( $active ) ||
					! in_array( $role . ':condition:' . $id, $snapshot['keys'], true ) ) { return $error; }
			}
		}
	}
	if ( isset( $snapshot['action'] ) ) {
		$action = $snapshot['action'];
		if ( ! ps_pen_paper_physics_program_action_context_valid( $action ) || ! isset( $action['item'] ) ||
			isset( $snapshot['actors']['actor']['npc'] ) ||
			( $snapshot['actors']['actor']['gear']['active']['items'][ $action['item']['id'] ] ?? null ) !== $action['item']['instance'] ) { return $error; }
	}
	if ( null !== $snapshot['map'] && ( ! is_array( $snapshot['map'] ) ||
		array( 'title', 'text', 'asset_id', 'width', 'height', 'grid', 'tokens' ) !== array_keys( $snapshot['map'] ) ||
		is_wp_error( ps_pen_paper_validate_scene_snapshot( $snapshot['map'] ) ) ) ) { return $error; }
	if ( array_key_exists( 'map_ref', $snapshot ) && ( ! is_array( $snapshot['map_ref'] ) ||
		array( 'scene_id', 'revision', 'publication' ) !== array_keys( $snapshot['map_ref'] ) ||
		! is_int( $snapshot['map_ref']['scene_id'] ) || $snapshot['map_ref']['scene_id'] < 1 ||
		! is_int( $snapshot['map_ref']['revision'] ) || $snapshot['map_ref']['revision'] < 1 ||
		! is_int( $snapshot['map_ref']['publication'] ) || $snapshot['map_ref']['publication'] < 1 ) ) { return $error; }
	if ( array_key_exists( 'adventure_ref', $snapshot ) && ( ! is_array( $snapshot['adventure_ref'] ) ||
		array( 'run_id', 'revision', 'scene_id', 'token_id' ) !== array_keys( $snapshot['adventure_ref'] ) ||
		! is_int( $snapshot['adventure_ref']['run_id'] ) || $snapshot['adventure_ref']['run_id'] < 1 ||
		! is_int( $snapshot['adventure_ref']['revision'] ) || $snapshot['adventure_ref']['revision'] < 1 ||
		! is_int( $snapshot['adventure_ref']['scene_id'] ) || $snapshot['adventure_ref']['scene_id'] < 1 ||
		! is_string( $snapshot['adventure_ref']['token_id'] ) || ! wp_is_uuid( $snapshot['adventure_ref']['token_id'] ) ||
		isset( $snapshot['map_ref'] ) || $snapshot['adventure_ref']['token_id'] !== ( $snapshot['tokens']['target'] ?? '' ) ||
		null === $snapshot['map'] ) ) { return $error; }
	$tokens = array_column( $snapshot['map']['tokens'] ?? array(), null, 'id' ); $selected = array();
	foreach ( $snapshot['tokens'] as $role => $id ) {
		if ( ! is_string( $id ) || ( '' !== $id && ! isset( $tokens[ $id ] ) ) ) { return $error; }
		if ( '' !== $id ) { $selected[ $role ] = $tokens[ $id ]; }
	}
	$facts = array(); $previous = null;
	foreach ( $snapshot['keys'] as $key ) {
		if ( ! is_string( $key ) || ( null !== $previous && strcmp( $previous, $key ) >= 0 ) ) { return $error; }
		$previous = $key;
		if ( 'actor:inventory:action_item:amount' === $key ) {
			if ( ! isset( $snapshot['actors']['actor'] ) ) { return $error; }
			$facts[ $key ] = isset( $snapshot['action']['item'] ) ? 1 : 0;
			continue;
		}
		if ( preg_match( '/^choice:(actor|target):(.+)$/D', $key, $choice ) ) {
			$actor = $snapshot['actors'][ $choice[1] ] ?? null;
			if ( ! $actor || ! array_key_exists( $choice[2], $actor['choices'] ?? array() ) ) { return $error; }
			$facts[ $key ] = $actor['choices'][ $choice[2] ];
		} elseif ( preg_match( '/^(actor|target):(.+)$/D', $key, $match ) && 0 !== strpos( $match[2], 'map:' ) ) {
			$actor = $snapshot['actors'][ $match[1] ] ?? null;
			if ( ! $actor ) { return $error; }
			$source = $match[2];
			if ( 0 === strpos( $source, 'condition:' ) ) {
				$id = substr( $source, strlen( 'condition:' ) );
				if ( ! array_key_exists( $id, $actor['conditions'] ?? array() ) ) { return $error; }
				$facts[ $key ] = $actor['conditions'][ $id ];
			}
			elseif ( 'name' === $source ) { $facts[ $key ] = $actor['name']; }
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
		} elseif ( preg_match( '/^target:map:object:(present|property:.+|tag:.+|category:.+)$/D', $key, $object_source ) ) {
			$object_token = $selected['target'] ?? null;
			$object = $object_token['object'] ?? null;
			if ( ! $object_token || 'object' !== $object_token['type'] || ! is_array( $object ) ||
				! ps_pen_paper_valid_scene_object_inventory( $object, $object_token['id'] ) ) { return $error; }
			if ( 'present' === $object_source[1] ) { $facts[ $key ] = true; }
			elseif ( 0 === strpos( $object_source[1], 'property:' ) ) {
				$property = substr( $object_source[1], 9 );
				$value = $object['items'][ $object_token['id'] ]['item']['properties'][ $property ] ?? null;
				if ( null === $value || ! ps_pen_paper_physics_program_scalar( $value ) ) { return $error; }
				if ( is_string( $value ) && preg_match( '/^-?(0|[1-9]\d{0,6})$/D', $value ) && abs( (int) $value ) <= 1000000 ) { $value = (int) $value; }
				$facts[ $key ] = $value;
			} else {
				$parts = explode( ':', $object_source[1], 2 );
				if ( ! ps_pen_paper_valid_gallery_tags( array( $parts[1] ) ) ) { return $error; }
				$field = 'tag' === $parts[0] ? 'tags' : 'categories';
				$item = $object['items'][ $object_token['id'] ]['item'];
				$facts[ $key ] = in_array( $parts[1], ps_pen_paper_entity_tags( $item, $field ), true );
			}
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
	return array_merge( $facts, ps_pen_paper_physics_consumed_source_facts( $snapshot ) );
}

function ps_pen_paper_physics_context_receipt( $physics, $snapshot ) {
	if ( null === $snapshot ) { return $physics; }
	$physics['base_version'] = $physics['version'];
	$physics['version'] = isset( $snapshot['adventure_ref'] ) ? 15 : ( isset( $snapshot['map_ref'] ) ? 14 : ( isset( $snapshot['action'] ) ? 13 : 12 ) );
	$physics['runtime_context'] = $snapshot;
	return $physics;
}
