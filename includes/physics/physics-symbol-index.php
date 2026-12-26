<?php
/**
 * Builds and synchronizes the physics source and symbol index.
 *
 * Symbol IDs remain stable across display-name changes and are used by
 * stored programs and frozen execution receipts.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_physics_program_libraries( $index ) {
	$fields = array_filter( $index['fields'], static function ( $field ) {
		return in_array( $field['type'], array( 'number', 'attribute', 'resource', 'choice' ), true ) ||
			( 'text' === $field['type'] && ! empty( $field['choices'] ) );
	} );
	$items = array_filter( $index['items'], static function ( $item ) { return ! empty( $item['entry_tag'] ); } );
	$npcs = array_filter( $index['npcs'], static function ( $npc ) { return ! empty( $npc['entry_tag'] ); } );
	$resources = array_filter( $fields, static function ( $field ) { return 'resource' === $field['type']; } );
	$inventory_tags = array();
	foreach ( $index['items'] as $item ) {
		foreach ( $item['tags'] as $tag ) { $inventory_tags[] = $tag; }
	}
	$player_count = 2 + count( $fields ) + count( $resources ) + count( $index['player_slots'] ) +
		count( $items ) + count( array_unique( $inventory_tags ) );
	$tag_sources = array();
	foreach ( array_merge( $index['gallery_tags'], $index['chapter_tags'] ) as $tag ) {
		$tag_sources[] = 'tag:' . $tag;
	}
	foreach ( $index['event_tags'] as $tags ) {
		foreach ( $tags as $tag ) { $tag_sources[] = 'tag:' . $tag; }
	}
	foreach ( array( $index['items'], $index['npcs'] ) as $catalogue ) {
		foreach ( $catalogue as $entry ) {
			foreach ( $entry['tags'] as $tag ) { $tag_sources[] = 'tag:' . $tag; }
			foreach ( $entry['categories'] as $category ) { $tag_sources[] = 'category:' . $category; }
			if ( ! empty( $entry['entry_tag'] ) ) { $tag_sources[] = 'entry_tag:' . $entry['entry_tag']; }
		}
	}
	if ( null !== $index['currency'] ) { $tag_sources[] = 'currency:' . $index['currency']['id']; }
	return array(
		'basic' => array(
			'label' => __( 'Grundbausteine', 'ps-pen-paper' ),
			'description' => __( 'Werte, Variablen, Bedingungen, Würfelergebnisse, Wirkungen und Ausgaben.', 'ps-pen-paper' ),
			'available' => true, 'blocks' => array( 'value', 'variable', 'condition', 'outcome', 'effect', 'message', 'global', 'event' ),
			'source_count' => 0,
		),
		'player' => array(
			'label' => __( 'Figuren', 'ps-pen-paper' ),
			'description' => __( 'Figurenwerte, Ressourcen, Inventar, Ausrüstungsslots und aktive Fortschrittssysteme.', 'ps-pen-paper' ),
			'available' => $player_count > 0, 'blocks' => array( 'value', 'effect' ), 'source_count' => $player_count,
		),
		'math' => array(
			'label' => __( 'Berechnungen', 'ps-pen-paper' ),
			'description' => __( 'Rechenoperationen, Grenzen und konfigurierte Würfel.', 'ps-pen-paper' ),
			'available' => true, 'blocks' => array_merge( array( 'math', 'limit' ), $index['dice'] ? array( 'roll' ) : array() ),
			'source_count' => count( $index['dice'] ),
		),
		'npcs' => array(
			'label' => __( 'Bestiarium', 'ps-pen-paper' ),
			'description' => __( 'Bestiariumseinträge, Eintrags-Tags, Kategorien und Eigenschaften.', 'ps-pen-paper' ),
			'available' => count( $npcs ) > 0, 'blocks' => array( 'value', 'event' ), 'source_count' => count( $npcs ),
		),
		'items' => array(
			'label' => __( 'Gegenstände', 'ps-pen-paper' ),
			'description' => __( 'Gegenstandsvorlagen, Eintrags-Tags, Kategorien und Eigenschaften.', 'ps-pen-paper' ),
			'available' => count( $items ) > 0, 'blocks' => array( 'value', 'event' ), 'source_count' => count( $items ),
		),
		'tags' => array(
			'label' => __( 'Tags', 'ps-pen-paper' ),
			'description' => __( 'Universums-, Kapitel-, Katalog- und Ereignis-Tags.', 'ps-pen-paper' ),
			'available' => true, 'blocks' => array( 'value', 'event' ), 'source_count' => count( array_unique( $tag_sources ) ),
		),
		'currency' => array(
			'label' => __( 'Währung', 'ps-pen-paper' ),
			'description' => __( 'Währungsdefinition dieses Universums.', 'ps-pen-paper' ),
			'available' => null !== $index['currency'], 'blocks' => array( 'value' ), 'source_count' =>
				null !== $index['currency'] ? 1 : 0,
		),
		'time' => array(
			'label' => __( 'Universumszeit', 'ps-pen-paper' ),
			'description' => __( 'Aktuelle Werte der Zeiteinheiten und Zyklen.', 'ps-pen-paper' ),
			'available' => ! empty( $index['time_sources'] ), 'blocks' => array( 'value' ),
			'source_count' => count( $index['time_sources'] ?? array() ),
		),
	);
}

function ps_pen_paper_physics_symbol_key( $kind, $scope, $key ) {
	return $kind . '|' . $scope . '|' . rtrim( strtr( base64_encode( $key ), '+/', '-_' ), '=' );
}

function ps_pen_paper_physics_symbol_candidates( $index, $document ) {
	$candidates = array();
	$add = static function ( $kind, $scope, $key, $label, $relation = null ) use ( &$candidates ) {
		$label = sanitize_text_field( $label );
		if ( strlen( $label ) > 200 ) {
			$label = substr( $label, 0, 200 );
			while ( '' !== $label && wp_check_invalid_utf8( $label ) !== $label ) { $label = substr( $label, 0, -1 ); }
		}
		if ( '' === trim( $label ) ) { $label = __( 'Symbol', 'ps-pen-paper' ); }
		$identity = ps_pen_paper_physics_symbol_key( $kind, $scope, $key );
		if ( ! isset( $candidates[ $identity ] ) ) {
			$candidates[ $identity ] = array(
				'kind' => $kind, 'scope' => $scope, 'label' => $label, 'key' => $key, 'relations' => array(),
			);
		}
		if ( null !== $relation && ! in_array( $relation, $candidates[ $identity ]['relations'], true ) ) {
			$candidates[ $identity ]['relations'][] = $relation;
		}
	};
	foreach ( array(
		'item' => __( 'Gegenstände', 'ps-pen-paper' ),
		'npc' => __( 'Bestiarium', 'ps-pen-paper' ),
		'event' => __( 'Spielereignisse', 'ps-pen-paper' ),
		'physics_rule' => __( 'Physikregeln', 'ps-pen-paper' ),
		'trigger' => __( 'Auslöser', 'ps-pen-paper' ),
		'source' => __( 'Quellen', 'ps-pen-paper' ),
		'category' => __( 'Kategorien', 'ps-pen-paper' ),
		'tag' => __( 'Tags', 'ps-pen-paper' ),
	) as $key => $label ) {
		$add( 'group', 'universe', $key, $label );
	}
	$source = static function ( $key, $label, $relation = null ) use ( $add ) {
		if ( ps_pen_paper_physics_program_key( $key ) ) { $add( 'source', 'runtime', $key, $label, $relation ); }
	};
	$source( 'actor:inventory:action_item:amount', __( 'Aktionsgegenstand · Anzahl (0 oder 1)', 'ps-pen-paper' ) );
	// Possession predicates remain meaningful after their catalogue entry is retired.
	foreach ( $document['physics_symbols'] ?? array() as $record ) {
		if ( 0 === strpos( $record['scope'], 'scope-' ) ) {
			foreach ( $record['keys'] as $key ) { $add( $record['kind'], $record['scope'], $key, $record['label'] ); }
			continue;
		}
		if ( 'source' !== $record['kind'] || 'runtime' !== $record['scope'] ) { continue; }
		foreach ( $record['keys'] as $key ) {
			if ( preg_match( '/^(actor|target):inventory:instance:[a-f0-9-]{36}:/D', $key ) ) { $source( $key, $record['label'] ); continue; }
			if ( preg_match( '/^(actor|target):inventory:(entry|tag|category):(.+)$/D', $key, $match ) &&
				( 'entry' === $match[2] ? wp_is_uuid( $match[3] ) : ps_pen_paper_valid_gallery_tags( array( $match[3] ) ) ) ) {
				$source( $key, $record['label'] );
			}
		}
	}
	foreach ( $index['time_sources'] ?? array() as $time_source ) {
		$source( $time_source['key'], $time_source['label'] );
	}
	foreach ( array( 'actor' => __( 'Handelnde Figur', 'ps-pen-paper' ), 'target' => __( 'Betroffene Figur', 'ps-pen-paper' ) ) as $role => $caption ) {
		$source( $role . ':name', $caption . ' · ' . __( 'Name', 'ps-pen-paper' ) );
		$source( $role . ':avatar:present', $caption . ' · ' . __( 'Avatar vorhanden', 'ps-pen-paper' ) );
		$source( $role . ':map:x', $caption . ' · ' . __( 'Marker X (Prozent × 100)', 'ps-pen-paper' ) );
		$source( $role . ':map:y', $caption . ' · ' . __( 'Marker Y (Prozent × 100)', 'ps-pen-paper' ) );
	}
	$source( 'table:map:present', __( 'Rastertisch · veröffentlichte Karte vorhanden', 'ps-pen-paper' ) );
	$source( 'table:map:grid', __( 'Rastertisch · Zellgröße in Pixeln', 'ps-pen-paper' ) );
	$source( 'table:map:distance100', __( 'Rastertisch · Luftlinie in Hundertstel Rasterzellen (aufgerundet)', 'ps-pen-paper' ) );
	$object_properties = array(); $object_tags = array(); $object_categories = array();
	foreach ( $index['items'] as $entry ) {
		foreach ( $entry['properties'] as $property => $value ) { $object_properties[ $property ] = true; }
		foreach ( $entry['tags'] as $tag ) { $object_tags[ $tag ] = true; }
		foreach ( $entry['categories'] ?? array() as $category ) { $object_categories[ $category ] = true; }
	}
	$source( 'target:map:object:present', __( 'Kartenobjekt · vorhanden', 'ps-pen-paper' ) );
	foreach ( array_keys( $object_properties ) as $property ) {
		$source( 'target:map:object:property:' . $property, __( 'Kartenobjekt · Eigenschaft: ', 'ps-pen-paper' ) . $property );
	}
	foreach ( array_keys( $object_tags ) as $tag ) { $source( 'target:map:object:tag:' . $tag, __( 'Kartenobjekt · Tag: ', 'ps-pen-paper' ) . $tag ); }
	foreach ( array_keys( $object_categories ) as $category ) { $source( 'target:map:object:category:' . $category, __( 'Kartenobjekt · Kategorie: ', 'ps-pen-paper' ) . $category ); }
	foreach ( $index['fields'] as $field ) {
		if ( ps_pen_paper_physics_choice_field( $field ) ) {
			$source( 'choice:actor:' . $field['id'], __( 'Handelnde Figur · Auswahl · ', 'ps-pen-paper' ) . $field['label'] );
			$source( 'choice:target:' . $field['id'], __( 'Betroffene Figur · Auswahl · ', 'ps-pen-paper' ) . $field['label'] );
			continue;
		}
		if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ) { continue; }
		$source( 'actor:' . $field['id'], __( 'Handelnde Figur · ', 'ps-pen-paper' ) . $field['label'] );
		$source( 'target:' . $field['id'], __( 'Betroffene Figur · ', 'ps-pen-paper' ) . $field['label'] );
		if ( 'resource' === $field['type'] ) {
			$source( 'actor:resource:' . $field['id'] . ':maximum', $field['label'] . ' · ' . __( 'Maximum', 'ps-pen-paper' ) );
		}
	}
	foreach ( $index['player_slots'] as $id => $slot ) {
		$source( 'actor:slot:' . $id . ':occupied', sprintf( __( 'Ausrüstungsslot · %s · belegt', 'ps-pen-paper' ), $slot['label'] ) );
		$source( 'target:slot:' . $id . ':occupied', sprintf( __( 'Betroffene Figur · Ausrüstungsslot · %s · belegt', 'ps-pen-paper' ), $slot['label'] ) );
	}
	foreach ( $index['items'] as $entry ) {
		if ( empty( $entry['entry_tag'] ) ) { continue; }
		foreach ( $index['player_slots'] as $slot_id => $slot ) {
			if ( $slot['kind'] !== $entry['kind'] ) { continue; }
			foreach ( array( 'actor', 'target' ) as $role ) {
				foreach ( ps_pen_paper_physics_slot_item_sources( $role, $slot_id, $entry ) as $key => $label ) { $source( $key, $label ); }
			}
		}
		$source( 'item:' . $entry['entry_tag'] . ':entry_tag', $entry['name'] . ' · ' . __( 'Eintrags-Tag', 'ps-pen-paper' ),
			array( 'entry_id' => $entry['entry_tag'] ) );
		foreach ( $entry['properties'] as $name => $value ) {
			$source( 'item:' . $entry['entry_tag'] . ':property:' . $name,
				$entry['name'] . ' · ' . __( 'Eigenschaft: ', 'ps-pen-paper' ) . $name, array( 'entry_id' => $entry['entry_tag'] ) );
		}
		foreach ( $entry['tags'] as $tag ) {
			$source( 'item:' . $entry['entry_tag'] . ':tag:' . $tag,
				$entry['name'] . ' · ' . __( 'Tag: ', 'ps-pen-paper' ) . $tag, array( 'entry_id' => $entry['entry_tag'] ) );
			$source( 'actor:inventory:tag:' . $tag, __( 'Inventar · Tag ', 'ps-pen-paper' ) . $tag );
			$source( 'target:inventory:tag:' . $tag, __( 'Betroffene Figur · Inventar · Tag ', 'ps-pen-paper' ) . $tag );
		}
		foreach ( $entry['categories'] ?? array() as $category ) {
			$source( 'actor:inventory:category:' . $category, __( 'Inventar · Kategorie ', 'ps-pen-paper' ) . $category );
			$source( 'target:inventory:category:' . $category, __( 'Betroffene Figur · Inventar · Kategorie ', 'ps-pen-paper' ) . $category );
		}
		$source( 'actor:inventory:entry:' . $entry['entry_tag'],
			__( 'Inventar · ', 'ps-pen-paper' ) . $entry['name'], array( 'entry_id' => $entry['entry_tag'] ) );
		$source( 'target:inventory:entry:' . $entry['entry_tag'],
			__( 'Betroffene Figur · Inventar · ', 'ps-pen-paper' ) . $entry['name'], array( 'entry_id' => $entry['entry_tag'] ) );
	}
	foreach ( $index['npcs'] as $entry ) {
		if ( empty( $entry['entry_tag'] ) ) { continue; }
		$source( 'npc:' . $entry['entry_tag'] . ':entry_tag', $entry['name'] . ' · ' . __( 'Eintrags-Tag', 'ps-pen-paper' ),
			array( 'entry_id' => $entry['entry_tag'] ) );
		if ( null !== $entry['level'] ) {
			$source( 'npc:' . $entry['entry_tag'] . ':level', $entry['name'] . ' · ' . __( 'Stufe', 'ps-pen-paper' ),
				array( 'entry_id' => $entry['entry_tag'] ) );
		}
		foreach ( array( 'properties' => __( 'Eigenschaft: ', 'ps-pen-paper' ), 'values' => __( 'Wert: ', 'ps-pen-paper' ) ) as $field_group => $caption ) {
			foreach ( $entry[ $field_group ] as $field ) {
				$source( 'npc:' . $entry['entry_tag'] . ':' . ( 'values' === $field_group ? 'value' : 'property' ) . ':' . $field['label'],
					$entry['name'] . ' · ' . $caption . $field['label'], array( 'entry_id' => $entry['entry_tag'] ) );
			}
		}
		foreach ( $entry['tags'] as $tag ) {
			$source( 'npc:' . $entry['entry_tag'] . ':tag:' . $tag,
				$entry['name'] . ' · ' . __( 'Tag: ', 'ps-pen-paper' ) . $tag, array( 'entry_id' => $entry['entry_tag'] ) );
		}
	}
	foreach ( array_merge( $index['gallery_tags'], $index['chapter_tags'] ) as $tag ) {
		$add( 'tag', 'universe', $tag, $tag );
	}
	foreach ( $index['event_tags'] as $event => $tags ) {
		foreach ( $tags as $tag ) { $add( 'tag', 'universe', $tag, $tag, array( 'event_type' => $event ) ); }
	}
	foreach ( array( 'item' => $index['items'], 'npc' => $index['npcs'] ) as $domain => $entries ) {
		foreach ( $entries as $entry ) {
			foreach ( $entry['tags'] as $tag ) {
				$add( 'tag', 'universe', $tag, $tag, ! empty( $entry['entry_tag'] ) ? array( 'entry_id' => $entry['entry_tag'] ) : null );
			}
			foreach ( $entry['categories'] as $category ) {
				$add( 'category', $domain, $category, $category,
					! empty( $entry['entry_tag'] ) ? array( 'entry_id' => $entry['entry_tag'] ) : null );
			}
		}
		foreach ( $index['categories'][ $domain ] as $category ) {
			$add( 'category', $domain, $category, $category );
		}
	}
	foreach ( ps_pen_paper_physics_triggers( $document ) as $trigger_id => $trigger ) {
		foreach ( array_merge( $trigger['tags'], $trigger['any_tags'] ?? array(), $trigger['exclude_tags'] ?? array() ) as $tag ) {
			$add( 'tag', 'universe', $tag, $tag, array( 'trigger_id' => $trigger_id ) );
		}
		foreach ( $trigger['categories'] ?? array() as $category ) {
			$scope = 'item_use' === $trigger['event'] ? 'item' : 'npc';
			$add( 'category', $scope, $category, $category, array( 'trigger_id' => $trigger_id ) );
		}
	}
	$registered = $document['physics_symbols'] ?? array();
	$walk = static function ( $steps ) use ( &$walk, $add, $registered ) {
		foreach ( $steps as $step ) {
			$symbol_ids = array();
			if ( isset( $step['operand'] ) && 'symbol' === $step['operand']['type'] ) {
				$symbol_ids[] = $step['operand']['value'];
			}
			if ( 'group_effect' === $step['type'] ) { $symbol_ids = array_merge( $symbol_ids, $step['selectors'] ); }
			if ( 'event' === $step['type'] && wp_is_uuid( $step['key'] ) ) { $symbol_ids[] = $step['key']; }
			foreach ( $symbol_ids as $symbol_id ) {
				$record = $registered[ $symbol_id ] ?? null;
				if ( ! $record || ! in_array( $record['kind'], array( 'tag', 'category' ), true ) ) { continue; }
				foreach ( $record['keys'] as $key ) { $add( $record['kind'], $record['scope'], $key, $record['label'] ); }
			}
			if ( 'event' === $step['type'] && in_array( $step['source'], array( 'tag', 'category' ), true ) ) {
				if ( wp_is_uuid( $step['key'] ) ) {
					continue;
				} elseif ( 'category' === $step['source'] ) {
					$add( 'category', 'item', $step['key'], $step['key'] );
					$add( 'category', 'npc', $step['key'], $step['key'] );
				} else {
					$add( 'tag', 'universe', $step['key'], $step['key'] );
				}
			}
			foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $walk( $child_steps ); }
		}
	};
	foreach ( $document['physics_programs'] ?? array() as $program ) { $walk( $program['steps'] ); }
	return $candidates;
}

function ps_pen_paper_physics_symbol_registry_lookup( $registry ) {
	$lookup = array();
	foreach ( $registry as $id => $symbol ) {
		foreach ( $symbol['keys'] as $key ) {
			$lookup[ ps_pen_paper_physics_symbol_key( $symbol['kind'], $symbol['scope'], $key ) ] = $id;
		}
	}
	return $lookup;
}

function ps_pen_paper_physics_symbol_index( $index, $document ) {
	$registry = $document['physics_symbols'] ?? array();
	$lookup = ps_pen_paper_physics_symbol_registry_lookup( $registry );
	$candidates = ps_pen_paper_physics_symbol_candidates( $index, $document );
	$sync_required = (bool) array_diff_key( $candidates, $lookup );
	$symbols = array();
	$add = static function ( $symbol ) use ( &$symbols ) {
		if ( isset( $symbols[ $symbol['id'] ] ) && $symbols[ $symbol['id'] ] !== $symbol ) {
			return new WP_Error( 'physics_symbol_collision', __( 'Zwei Engine-Symbole verwenden dieselbe Kennung.', 'ps-pen-paper' ) );
		}
		$symbols[ $symbol['id'] ] = $symbol;
		return true;
	};
	foreach ( $registry as $id => $record ) {
		$candidate = null;
		foreach ( $record['keys'] as $key ) {
			$identity = ps_pen_paper_physics_symbol_key( $record['kind'], $record['scope'], $key );
			if ( isset( $candidates[ $identity ] ) ) { $candidate = $candidates[ $identity ]; break; }
		}
		$group_key = 'source' === $record['kind'] ? 'source' : ( 'category' === $record['kind'] ? 'category' : 'tag' );
		$group_id = 'group' === $record['kind'] ? null :
			( $lookup[ ps_pen_paper_physics_symbol_key( 'group', 'universe', $group_key ) ] ?? null );
		$result = $add( array(
			'id' => $id, 'kind' => $record['kind'], 'scope' => $record['scope'],
			'label' => $record['label'], 'value' => in_array( $record['kind'], array( 'source', 'tag', 'category', 'group' ), true )
				? $record['keys'][0] : $record['label'],
			'aliases' => array_values( array_diff( $record['keys'], array( $record['keys'][0] ) ) ),
			'active' => null !== $candidate, 'groups' => $group_id ? array( $group_id ) : array(),
			'relations' => $candidate['relations'] ?? array(),
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( $index['conditions'] ?? array() as $id => $definition ) {
		$result = $add( array(
			'id' => $id, 'kind' => 'condition', 'scope' => 'universe', 'label' => $definition['label'],
			'value' => $id, 'aliases' => array(), 'active' => true, 'groups' => array(), 'relations' => array(),
			'definition' => $definition,
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	$group_ids = array();
	foreach ( $registry as $id => $record ) {
		if ( 'group' === $record['kind'] ) { $group_ids[ $record['keys'][0] ] = $id; }
	}
	foreach ( $index['items'] as $entry ) {
		if ( empty( $entry['entry_tag'] ) ) { continue; }
		$relations = array();
		foreach ( $entry['tags'] as $tag ) {
			$tag_id = $lookup[ ps_pen_paper_physics_symbol_key( 'tag', 'universe', $tag ) ] ?? null;
			if ( $tag_id ) { $relations['tags'][] = $tag_id; }
		}
		foreach ( $entry['categories'] as $category ) {
			$category_id = $lookup[ ps_pen_paper_physics_symbol_key( 'category', 'item', $category ) ] ?? null;
			if ( $category_id ) { $relations['categories'][] = $category_id; }
		}
		$result = $add( array(
			'id' => $entry['entry_tag'], 'kind' => 'item', 'scope' => 'catalogue', 'label' => $entry['name'],
			'value' => $entry['entry_tag'], 'aliases' => array(), 'active' => true,
			'groups' => isset( $group_ids['item'] ) ? array( $group_ids['item'] ) : array(), 'relations' => $relations,
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( $index['npcs'] as $entry ) {
		if ( empty( $entry['entry_tag'] ) ) { continue; }
		$relations = array();
		foreach ( $entry['tags'] as $tag ) {
			$tag_id = $lookup[ ps_pen_paper_physics_symbol_key( 'tag', 'universe', $tag ) ] ?? null;
			if ( $tag_id ) { $relations['tags'][] = $tag_id; }
		}
		foreach ( $entry['categories'] as $category ) {
			$category_id = $lookup[ ps_pen_paper_physics_symbol_key( 'category', 'npc', $category ) ] ?? null;
			if ( $category_id ) { $relations['categories'][] = $category_id; }
		}
		$result = $add( array(
			'id' => $entry['entry_tag'], 'kind' => 'bestiary_entry', 'scope' => 'catalogue', 'label' => $entry['name'],
			'value' => $entry['entry_tag'], 'aliases' => array(), 'active' => true,
			'groups' => isset( $group_ids['npc'] ) ? array( $group_ids['npc'] ) : array(), 'relations' => $relations,
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( $document['physics_programs'] ?? array() as $id => $program ) {
		$relations = array();
		$dependencies = ps_pen_paper_physics_program_dependencies( $program );
		if ( $dependencies ) { $relations['calls'] = $dependencies; }
		$global = ps_pen_paper_physics_program_global( $program );
		if ( $global && $global['enabled'] ) { $relations['triggers'] = array( $global['trigger'] ); }
		$result = $add( array(
			'id' => $id, 'kind' => 'physics_rule', 'scope' => 'universe', 'label' => $program['name'],
			'value' => $id, 'aliases' => array(), 'active' => true,
			'groups' => isset( $group_ids['physics_rule'] ) ? array( $group_ids['physics_rule'] ) : array(), 'relations' => $relations,
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( ps_pen_paper_physics_triggers( $document ) as $id => $trigger ) {
		$result = $add( array(
			'id' => $id, 'kind' => 'event_trigger', 'scope' => 'universe', 'label' => $trigger['name'],
			'value' => $id, 'aliases' => array(), 'active' => true,
			'groups' => isset( $group_ids['trigger'] ) ? array( $group_ids['trigger'] ) : array(),
			'relations' => array( 'event' => $trigger['event'] ),
		) );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	foreach ( $symbols as $id => $symbol ) {
		if ( in_array( $symbol['kind'], array( 'tag', 'category' ), true ) ) {
			$symbols[ $id ]['members'] = array(); $symbols[ $id ]['missing_members'] = array();
		}
	}
	foreach ( $symbols as $symbol ) {
		if ( ! in_array( $symbol['kind'], array( 'item', 'bestiary_entry' ), true ) ) { continue; }
		$member = ( 'item' === $symbol['kind'] ? 'item:' : 'npc:' ) . $symbol['value'];
		foreach ( array_merge( $symbol['relations']['tags'] ?? array(), $symbol['relations']['categories'] ?? array() ) as $selector ) {
			if ( isset( $symbols[ $selector ]['members'] ) ) { $symbols[ $selector ]['members'][] = $member; }
		}
	}
	foreach ( $symbols as &$symbol ) {
		if ( isset( $symbol['members'] ) ) {
			$symbol['members'] = array_values( array_unique( $symbol['members'] ) );
			sort( $symbol['members'], SORT_STRING );
		}
	}
	unset( $symbol );
	foreach ( array( 'item' => $index['items'], 'npc' => $index['npcs'] ) as $domain => $entries ) {
		foreach ( $entries as $record_id => $entry ) {
			if ( ! empty( $entry['entry_tag'] ) ) { continue; }
			foreach ( array( 'tag' => $entry['tags'], 'category' => $entry['categories'] ) as $kind => $values ) {
				foreach ( $values as $value ) {
					$id = $lookup[ ps_pen_paper_physics_symbol_key( $kind, 'tag' === $kind ? 'universe' : $domain, $value ) ] ?? null;
					if ( $id && isset( $symbols[ $id ]['missing_members'] ) ) {
						$symbols[ $id ]['missing_members'][] = $domain . ':' . $record_id;
					}
				}
			}
		}
	}
	foreach ( $symbols as &$symbol ) {
		if ( isset( $symbol['missing_members'] ) ) {
			$symbol['missing_members'] = array_values( array_unique( $symbol['missing_members'] ) );
			sort( $symbol['missing_members'], SORT_STRING );
		}
	}
	unset( $symbol );
	usort( $symbols, static function ( $left, $right ) {
		return array( $left['kind'], $left['label'], $left['id'] ) <=> array( $right['kind'], $right['label'], $right['id'] );
	} );
	return array( 'symbols' => $symbols, 'sync_required' => $sync_required );
}

function ps_pen_paper_physics_program_symbol_refs_valid( $program, $symbols ) {
	if ( ! is_array( $program ) || ! is_array( $symbols ) ) { return false; }
	$by_id = array_column( $symbols, null, 'id' );
	$lists = array( $program['steps'] ?? array() );
	while ( $lists ) {
		foreach ( array_pop( $lists ) as $step ) {
			if ( isset( $step['operand'] ) && 'condition' === $step['operand']['type'] ) {
				$parts = explode( ':', $step['operand']['value'], 2 );
				$symbol = $by_id[ $parts[1] ?? '' ] ?? null;
				if ( ! $symbol || 'condition' !== $symbol['kind'] || empty( $symbol['active'] ) ) { return false; }
			}
			if ( isset( $step['operand'] ) && 'symbol' === $step['operand']['type'] ) {
				$symbol = $by_id[ $step['operand']['value'] ] ?? null;
				if ( ! $symbol || ! in_array( $symbol['kind'], array( 'source', 'tag', 'category', 'group', 'item', 'bestiary_entry', 'physics_rule', 'event_trigger' ), true ) ||
					( ! in_array( $symbol['kind'], array( 'tag', 'category' ), true ) && empty( $symbol['active'] ) ) ) {
					return false;
				}
			}
			if ( 'effect' === $step['type'] && wp_is_uuid( $step['target'] ) ) {
				$symbol = $by_id[ $step['target'] ] ?? null;
				if ( ! $symbol || 'source' !== $symbol['kind'] || empty( $symbol['active'] ) ) { return false; }
			}
			if ( 'condition_effect' === $step['type'] ) {
				$symbol = $by_id[ $step['condition'] ] ?? null;
				if ( ! $symbol || 'condition' !== $symbol['kind'] || empty( $symbol['active'] ) ) { return false; }
			}
			if ( 'group_effect' === $step['type'] ) {
				foreach ( $step['selectors'] as $id ) {
					$symbol = $by_id[ $id ] ?? null;
					if ( ! $symbol || ! in_array( $symbol['kind'], array( 'tag', 'category' ), true ) ||
						empty( $symbol['active'] ) || ! isset( $symbol['members'], $symbol['missing_members'] ) ||
						( 'category' === $symbol['kind'] && ( $symbol['scope'] ?? null ) !== $step['domain'] ) ) { return false; }
				}
			}
			if ( 'global' === $step['type'] && isset( $step['watch'] ) ) {
				$symbol = $by_id[ $step['watch'] ] ?? null;
				if ( ! $symbol || ! in_array( $symbol['kind'], array( 'source', 'tag', 'category', 'item', 'bestiary_entry' ), true ) ||
					empty( $symbol['active'] ) || ( 'category' === $symbol['kind'] && ! in_array( $symbol['scope'] ?? null, array( 'item', 'npc' ), true ) ) ) { return false; }
			}
			if ( 'event' === $step['type'] && in_array( $step['source'], array( 'tag', 'category' ), true ) &&
				wp_is_uuid( $step['key'] ) ) {
				$symbol = $by_id[ $step['key'] ] ?? null;
				if ( ! $symbol || $step['source'] !== $symbol['kind'] ) { return false; }
			}
			foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
		}
	}
	return true;
}

function ps_pen_paper_physics_program_symbols_valid( $symbols ) {
	if ( ! is_array( $symbols ) || array_values( $symbols ) !== $symbols ) { return false; }
	$ids = array();
	foreach ( $symbols as $symbol ) {
		if ( ! is_array( $symbol ) || ! is_string( $symbol['id'] ?? null ) || ! wp_is_uuid( $symbol['id'] ) ||
			isset( $ids[ $symbol['id'] ] ) || ! in_array( $symbol['kind'] ?? null,
				array( 'source', 'tag', 'category', 'group', 'item', 'bestiary_entry', 'physics_rule', 'event_trigger', 'condition' ), true ) ||
			! ps_pen_paper_physics_program_key( $symbol['value'] ?? null ) || ! is_bool( $symbol['active'] ?? null ) ) { return false; }
		if ( 'condition' === $symbol['kind'] &&
			( ! ps_pen_paper_valid_condition_definition( $symbol['definition'] ?? null ) ||
				$symbol['definition']['id'] !== $symbol['id'] || $symbol['value'] !== $symbol['id'] ) ) { return false; }
		if ( isset( $symbol['members'] ) ) {
			if ( ! in_array( $symbol['kind'], array( 'tag', 'category' ), true ) || ! is_array( $symbol['members'] ) ||
				array_values( $symbol['members'] ) !== $symbol['members'] || ! is_array( $symbol['aliases'] ?? null ) ||
				array_values( $symbol['aliases'] ) !== $symbol['aliases'] || count( $symbol['aliases'] ) > 999 ) { return false; }
			foreach ( $symbol['aliases'] as $alias ) {
				if ( ! ps_pen_paper_valid_gallery_tags( array( $alias ) ) ) { return false; }
			}
			$sorted = $symbol['members']; sort( $sorted, SORT_STRING );
			if ( $sorted !== $symbol['members'] || count( array_unique( $sorted ) ) !== count( $sorted ) ) { return false; }
			foreach ( $sorted as $member ) {
				if ( ! is_string( $member ) || ! preg_match( '/^(item|npc):([0-9a-f-]{36})$/iD', $member, $match ) || ! wp_is_uuid( $match[2] ) ) { return false; }
			}
			if ( ! is_array( $symbol['missing_members'] ?? null ) ||
				array_values( $symbol['missing_members'] ) !== $symbol['missing_members'] ) { return false; }
			$missing = $symbol['missing_members']; sort( $missing, SORT_STRING );
			if ( $missing !== $symbol['missing_members'] || count( array_unique( $missing ) ) !== count( $missing ) ) { return false; }
			foreach ( $missing as $member ) {
				if ( ! is_string( $member ) || ! preg_match( '/^(item|npc):[1-9][0-9]*$/D', $member ) ) { return false; }
			}
		}
		$ids[ $symbol['id'] ] = true;
	}
	return true;
}

function ps_pen_paper_physics_program_symbol_snapshot( $program, $programs, $symbols ) {
	if ( ! ps_pen_paper_physics_program_valid( $program ) || ! ps_pen_paper_physics_programs_valid( $programs ) ||
		! ps_pen_paper_physics_program_symbols_valid( $symbols ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Regeln oder der Symbolindex sind ungültig.', 'ps-pen-paper' ) );
	}
	$by_id = array_column( $symbols, null, 'id' );
	$referenced = array(); $category_watches = array(); $group_selectors = array();
	foreach ( array_merge( array( $program ), array_values( $programs ) ) as $candidate ) {
		if ( ! ps_pen_paper_physics_program_symbol_refs_valid( $candidate, $symbols ) ) {
			return ps_pen_paper_physics_program_error( __( 'Eine verwendete Symbolkennung fehlt oder passt nicht zum Baustein.', 'ps-pen-paper' ) );
		}
		$lists = array( $candidate['steps'] );
		while ( $lists ) {
			foreach ( array_pop( $lists ) as $step ) {
				if ( isset( $step['operand'] ) && 'symbol' === $step['operand']['type'] ) {
					$referenced[ $step['operand']['value'] ] = true;
				}
				if ( isset( $step['operand'] ) && 'condition' === $step['operand']['type'] ) {
					$parts = explode( ':', $step['operand']['value'], 2 );
					$referenced[ $parts[1] ] = true;
				}
				if ( 'effect' === $step['type'] && wp_is_uuid( $step['target'] ) ) { $referenced[ $step['target'] ] = true; }
				if ( 'condition_effect' === $step['type'] ) { $referenced[ $step['condition'] ] = true; }
				if ( 'group_effect' === $step['type'] ) {
					if ( ps_pen_paper_physics_program_group_missing_members( $step, $by_id ) ) {
						return ps_pen_paper_physics_program_error( __( 'Ein passender Gruppeneintrag hat kein Eintrags-Tag. Speichere ihn erneut; es wurde nichts übernommen.', 'ps-pen-paper' ) );
					}
					foreach ( $step['selectors'] as $id ) { $referenced[ $id ] = true; $group_selectors[ $id ] = true; }
				}
				if ( 'global' === $step['type'] && isset( $step['watch'] ) ) {
					$referenced[ $step['watch'] ] = true;
					if ( 'category' === $by_id[ $step['watch'] ]['kind'] ) { $category_watches[ $step['watch'] ] = true; }
				}
				if ( 'event' === $step['type'] && in_array( $step['source'], array( 'tag', 'category' ), true ) && wp_is_uuid( $step['key'] ) ) {
					$referenced[ $step['key'] ] = true;
				}
				foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
			}
		}
	}
	ksort( $referenced, SORT_STRING );
	$snapshot = array();
	foreach ( $referenced as $id => $_ ) {
		$symbol = $by_id[ $id ];
		$entry = array( 'id' => $id, 'kind' => $symbol['kind'], 'value' => $symbol['value'], 'active' => $symbol['active'] );
		if ( 'condition' === $symbol['kind'] ) { $entry['definition'] = $symbol['definition']; }
		if ( isset( $category_watches[ $id ] ) || ( isset( $group_selectors[ $id ] ) && 'category' === $symbol['kind'] ) ) { $entry['scope'] = $symbol['scope']; }
		if ( isset( $group_selectors[ $id ] ) ) {
			$entry['aliases'] = $symbol['aliases']; $entry['members'] = $symbol['members'];
			$entry['missing_members'] = $symbol['missing_members'];
		}
		$snapshot[] = $entry;
	}
	return $snapshot;
}

function ps_pen_paper_physics_reconcile_symbols( $index, $document ) {
	$registry = $document['physics_symbols'] ?? array();
	$lookup = ps_pen_paper_physics_symbol_registry_lookup( $registry );
	$reserved_ids = array_fill_keys( array_merge(
		array_keys( $registry ),
		array_keys( $document['physics_programs'] ?? array() ),
		array_keys( ps_pen_paper_physics_triggers( $document ) ),
		array_keys( $index['conditions'] ?? array() )
	), true );
	foreach ( array( $index['items'], $index['npcs'] ) as $entries ) {
		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['entry_tag'] ) ) { $reserved_ids[ $entry['entry_tag'] ] = true; }
		}
	}
	foreach ( ps_pen_paper_physics_symbol_candidates( $index, $document ) as $identity => $candidate ) {
		if ( isset( $lookup[ $identity ] ) ) { continue; }
		$id = '';
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$generated_id = wp_generate_uuid4();
			if ( ! isset( $reserved_ids[ $generated_id ] ) ) { $id = $generated_id; break; }
		}
		if ( '' === $id ) {
			return new WP_Error( 'physics_symbol_collision', __( 'Die Symbolkennung konnte nicht eindeutig angelegt werden.', 'ps-pen-paper' ) );
		}
		$reserved_ids[ $id ] = true;
		$registry[ $id ] = array(
			'kind' => $candidate['kind'], 'scope' => $candidate['scope'],
			'label' => sanitize_text_field( $candidate['label'] ), 'keys' => array( $candidate['key'] ),
		);
		$lookup[ $identity ] = $id;
	}
	if ( ! ps_pen_paper_valid_physics_symbols( $registry ) ) {
		return new WP_Error( 'invalid_physics_symbols', __( 'Der Symbolindex enthält ungültige Einträge.', 'ps-pen-paper' ) );
	}
	$document['physics_symbols'] = $registry;
	$symbols = ps_pen_paper_physics_symbol_index( $index, $document );
	return is_wp_error( $symbols ) ? $symbols : $registry;
}

function ps_pen_paper_physics_reconcile_universe_document( $universe_id, $document ) {
	$index = ps_pen_paper_physics_source_index( $universe_id, true, false, $document, true );
	if ( is_wp_error( $index ) ) { return $index; }
	$registry = ps_pen_paper_physics_reconcile_symbols( $index, $document );
	if ( is_wp_error( $registry ) ) { return $registry; }
	if ( $registry !== ( $document['physics_symbols'] ?? array() ) ) { $document['physics_symbols'] = $registry; }
	return $document;
}

function ps_pen_paper_physics_sync_written_source( $universe_id, $key = null, $source_before = null, $source_after = null ) {
	$before = ps_pen_paper_universe_document( $universe_id );
	if ( is_wp_error( $before ) ) { return $before; }
	$document = $before;
	$registry = ps_pen_paper_physics_entity_wiki_aliases( $before['physics_symbols'] ?? array(), 'universe', $key, $source_before, $source_after );
	if ( is_wp_error( $registry ) ) { return $registry; }
	if ( '_pspp_gear' === $key ) {
		$lookup = ps_pen_paper_physics_symbol_registry_lookup( $registry );
		foreach ( ps_pen_paper_physics_inventory_sources( $source_after['active'] ) as $value => $label ) {
			if ( ! ps_pen_paper_physics_program_key( $value ) ) { continue; }
			$identity = ps_pen_paper_physics_symbol_key( 'source', 'runtime', $value );
			if ( isset( $lookup[ $identity ] ) ) { continue; }
			$id = wp_generate_uuid4();
			if ( isset( $registry[ $id ] ) ) { return ps_pen_paper_physics_conflict(); }
			$registry[ $id ] = array( 'kind' => 'source', 'scope' => 'runtime', 'label' => $label,
				'keys' => array( $value ) );
			$lookup[ $identity ] = $id;
		}
	}
	if ( $registry ) { $document['physics_symbols'] = $registry; }
	$after = ps_pen_paper_physics_reconcile_universe_document( $universe_id, $document );
	if ( is_wp_error( $after ) ) { return $after; }
	if ( $before === $after ) { return 0; }
	$after['revision']++;
	return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
		'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
	), false, false );
}

function ps_pen_paper_sync_physics_symbol_index( $universe_id, $revision, $epoch = null ) {
	if ( ! is_int( $universe_id ) || ! is_string( $revision ) || ( null !== $epoch && ! is_string( $epoch ) ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'forbidden', __( 'Du darfst diesen Symbolindex nicht verwalten.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	$result_index = null;
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $revision, $epoch, &$result_index ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst diesen Symbolindex nicht verwalten.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		if ( null !== $epoch ) {
			$current_epoch = ps_pen_paper_scope_epoch( $universe_id );
			if ( is_wp_error( $current_epoch ) ) { return $current_epoch; }
			if ( $current_epoch !== $epoch ) {
				return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
		}
		$after = ps_pen_paper_physics_reconcile_universe_document( $universe_id, $before );
		if ( is_wp_error( $after ) ) { return $after; }
		$event_id = 0;
		if ( $after !== $before ) {
			$after['revision']++;
			$event_id = ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
				'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
			), false, false );
			if ( is_wp_error( $event_id ) ) { return $event_id; }
		}
		$result_index = ps_pen_paper_physics_source_index( $universe_id );
		return is_wp_error( $result_index ) ? $result_index : $event_id;
	} );
	return is_wp_error( $result ) ? $result : $result_index;
}

function ps_pen_paper_create_physics_symbol( $universe_id, $kind, $scope, $key, $label, $revision, $epoch = null ) {
	if ( ! is_int( $universe_id ) || ! in_array( $kind, array( 'tag', 'category' ), true ) ||
		( 'tag' === $kind ? 'universe' !== $scope : ! in_array( $scope, array( 'item', 'npc' ), true ) ) ||
		! is_string( $key ) || ! ps_pen_paper_valid_gallery_tags( array( $key ) ) ||
		! is_string( $label ) || ! ps_pen_paper_valid_gallery_tags( array( $label ) ) ||
		! is_string( $revision ) || ( null !== $epoch && ! is_string( $epoch ) ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'invalid_physics_symbol', __( 'Das neue Engine-Symbol ist ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$result_index = null;
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $kind, $scope, $key, $label, $revision, $epoch, &$result_index ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst diesen Symbolindex nicht verwalten.', 'ps-pen-paper' ), array( 'status' => 403 ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		if ( null !== $epoch ) {
			$current_epoch = ps_pen_paper_scope_epoch( $universe_id );
			if ( is_wp_error( $current_epoch ) ) { return $current_epoch; }
			if ( $current_epoch !== $epoch ) {
				return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
		}
		$registry = $before['physics_symbols'] ?? array();
		$identity = ps_pen_paper_physics_symbol_key( $kind, $scope, $key );
		$existing = ps_pen_paper_physics_symbol_registry_lookup( $registry )[ $identity ] ?? null;
		if ( $existing ) {
			$result_index = ps_pen_paper_physics_source_index( $universe_id );
			return is_wp_error( $result_index ) ? $result_index : 0;
		}
		$reserved = array_fill_keys( array_merge(
			array_keys( $registry ),
			array_keys( $before['physics_programs'] ?? array() ),
			array_keys( ps_pen_paper_physics_triggers( $before ) )
		), true );
		$source_index = ps_pen_paper_physics_source_index( $universe_id );
		if ( is_wp_error( $source_index ) ) { return $source_index; }
		foreach ( $source_index['items'] as $entry ) {
			if ( ! empty( $entry['entry_tag'] ) ) { $reserved[ $entry['entry_tag'] ] = true; }
		}
		foreach ( $source_index['npcs'] as $entry ) {
			if ( ! empty( $entry['entry_tag'] ) ) { $reserved[ $entry['entry_tag'] ] = true; }
		}
		$id = '';
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$generated_id = wp_generate_uuid4();
			if ( ! isset( $reserved[ $generated_id ] ) ) { $id = $generated_id; break; }
		}
		if ( '' === $id ) {
			return new WP_Error( 'physics_symbol_collision', __( 'Die Symbolkennung konnte nicht eindeutig angelegt werden.', 'ps-pen-paper' ) );
		}
		$registry[ $id ] = array( 'kind' => $kind, 'scope' => $scope, 'label' => $label, 'keys' => array( $key ) );
		if ( ! ps_pen_paper_valid_physics_symbols( $registry ) ) {
			return new WP_Error( 'invalid_physics_symbol', __( 'Das neue Engine-Symbol kann nicht gespeichert werden.', 'ps-pen-paper' ) );
		}
		$after = $before;
		$after['revision']++;
		$after['physics_symbols'] = $registry;
		$event_id = ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
		if ( is_wp_error( $event_id ) ) { return $event_id; }
		$result_index = ps_pen_paper_physics_source_index( $universe_id );
		return is_wp_error( $result_index ) ? $result_index : $event_id;
	} );
	return is_wp_error( $result ) ? $result : $result_index;
}

function ps_pen_paper_rename_physics_symbol( $universe_id, $symbol_id, $label, $revision, $epoch = null ) {
	if ( ! is_int( $universe_id ) || ! is_string( $symbol_id ) || ! wp_is_uuid( $symbol_id ) ||
		! is_string( $label ) || ! is_string( $revision ) || ( null !== $epoch && ! is_string( $epoch ) ) ||
		! ps_pen_paper_valid_gallery_tags( array( $label ) ) ||
		! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'invalid_physics_symbol', __( 'Das Engine-Symbol oder seine neue Bezeichnung ist ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$label = sanitize_text_field( $label );
	$result_index = null;
	$result = ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $symbol_id, $label, $revision, $epoch, &$result_index ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst diesen Symbolindex nicht verwalten.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		if ( null !== $epoch ) {
			$current_epoch = ps_pen_paper_scope_epoch( $universe_id );
			if ( is_wp_error( $current_epoch ) ) { return $current_epoch; }
			if ( $current_epoch !== $epoch ) {
				return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade den Symbolindex neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
		}
		$registry = $before['physics_symbols'] ?? array();
		if ( ! isset( $registry[ $symbol_id ] ) ) {
			return new WP_Error( 'invalid_physics_symbol', __( 'Das Engine-Symbol ist nicht mehr verfügbar.', 'ps-pen-paper' ), array( 'status' => 404 ) );
		}
		if ( $registry[ $symbol_id ]['label'] === $label ) {
			$result_index = ps_pen_paper_physics_source_index( $universe_id );
			return is_wp_error( $result_index ) ? $result_index : 0;
		}
		$record = $registry[ $symbol_id ];
		if ( in_array( $record['kind'], array( 'tag', 'category' ), true ) ) {
			$new_key = ps_pen_paper_physics_symbol_key( $record['kind'], $record['scope'], $label );
			$existing = ps_pen_paper_physics_symbol_registry_lookup( $registry )[ $new_key ] ?? null;
			if ( null !== $existing && $existing !== $symbol_id ) {
				return new WP_Error( 'duplicate_physics_symbol', __( 'Diese Bezeichnung ist in der Gruppe bereits einem anderen Symbol zugeordnet.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			if ( ! in_array( $label, $record['keys'], true ) ) { $record['keys'][] = $label; }
		}
		$record['label'] = $label;
		$registry[ $symbol_id ] = $record;
		if ( ! ps_pen_paper_valid_physics_symbols( $registry ) ) {
			return new WP_Error( 'invalid_physics_symbol', __( 'Die neue Symbolbezeichnung ist ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		$after = $before;
		$after['revision']++;
		$after['physics_symbols'] = $registry;
		$event_id = ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
		if ( is_wp_error( $event_id ) ) { return $event_id; }
		$result_index = ps_pen_paper_physics_source_index( $universe_id );
		return is_wp_error( $result_index ) ? $result_index : $event_id;
	} );
	return is_wp_error( $result ) ? $result : $result_index;
}

function ps_pen_paper_physics_source_index( $universe_id, $internal = false, $include_symbols = true, $document_override = null, $sync_catalogue = false, $condition_scope = null ) {
	$universe = is_int( $universe_id ) ? ps_pen_paper_get_universe( $universe_id ) : null;
	if ( ! $universe && $internal && $sync_catalogue && null !== $document_override && is_int( $universe_id ) ) {
		$pending = ps_pen_paper_record_post( $universe_id );
		if ( $pending && 'pspp_universe' === $pending->post_type && 'draft' === $pending->post_status ) { $universe = $pending; }
	}
	if ( ! $universe || ( ! $internal && ! ps_pen_paper_can_manage_universe( $universe ) ) ) {
		return new WP_Error( 'physics_index_forbidden', __( 'Der Quellenindex ist nur für die Universumsleitung verfügbar.', 'ps-pen-paper' ) );
	}
	$document = null === $document_override ? ps_pen_paper_universe_document( $universe_id ) : $document_override;
	if ( is_wp_error( $document ) ) { return $document; }
	$rules = ps_pen_paper_get_rules( $universe_id );
	if ( ! is_array( $rules ) || ! isset( $rules['revision'], $rules['fields'], $rules['dice'] ) ||
		! is_int( $rules['revision'] ) || ! is_array( $rules['fields'] ) || ! is_array( $rules['dice'] ) ||
		( 0 !== $rules['revision'] && ! ps_pen_paper_valid_rules_document( $rules ) ) ||
		( 0 === $rules['revision'] && ( $rules['fields'] || $rules['dice'] ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Das Regelwerk für den Quellenindex ist ungültig.', 'ps-pen-paper' ) );
	}
	$policy = ps_pen_paper_character_policy( $universe_id );
	if ( is_wp_error( $policy ) ) { return $policy; }
	if ( null !== $condition_scope ) {
		$condition_owner = ps_pen_paper_condition_scope( $condition_scope );
		if ( ! $internal || is_wp_error( $condition_owner ) || (int) $condition_owner->ID !== $universe_id ) {
			return ps_pen_paper_condition_error();
		}
	}
	$condition_policy = ps_pen_paper_condition_policy( $condition_scope ?? $universe );
	if ( is_wp_error( $condition_policy ) ) { return $condition_policy; }
	$equipment = ps_pen_paper_equipment_schema( $universe );
	if ( is_wp_error( $equipment ) ) { return $equipment; }
	$currency = ps_pen_paper_currency_document( $universe_id );
	if ( is_wp_error( $currency ) ) { return $currency; }
	$items = ps_pen_paper_item_catalogue( $universe, $sync_catalogue );
	if ( is_wp_error( $items ) ) { return $items; }
	$npcs = ps_pen_paper_npc_records( $universe, null, $sync_catalogue );
	if ( is_wp_error( $npcs ) ) { return $npcs; }
	$catalogue_items = array();
	foreach ( $items as $id => $state ) {
		$item = $state['item'];
		$catalogue_items[ $id ] = array(
			'entry_tag' => $item['entry_tag'] ?? null, 'revision' => $state['revision'], 'name' => $item['name'],
			'kind' => $item['kind'], 'tags' => ps_pen_paper_entity_tags( $item ), 'categories' => ps_pen_paper_entity_tags( $item, 'categories' ),
			'properties' => $item['properties'],
		);
	}
	$catalogue_npcs = array();
	foreach ( $npcs as $id => $state ) {
		if ( 'template' !== $state['status'] ) { continue; }
		$npc = $state['npc'];
		$values = ps_pen_paper_npc_effective_values( $npc );
		if ( is_wp_error( $values ) ) { return $values; }
		$catalogue_npcs[ $id ] = array(
			'entry_tag' => $npc['entry_tag'] ?? null, 'revision' => $state['revision'], 'name' => $npc['name'],
			'kind' => $npc['kind'], 'tags' => ps_pen_paper_entity_tags( $npc ), 'categories' => ps_pen_paper_entity_tags( $npc, 'categories' ),
			'level' => $npc['level'] ?? null, 'properties' => $npc['properties'], 'values' => $values,
		);
	}
	$chapter_tags = array();
	foreach ( $document['chapters'] ?? array() as $chapter ) {
		$chapter_tags = array_merge( $chapter_tags, $chapter['tags'] );
	}
	$time_sources = isset( $document['time'] ) ? ps_pen_paper_universe_time_sources( $document['time'] ) : array();
	if ( is_wp_error( $time_sources ) ) { return $time_sources; }
	$index = array(
		'universe_id' => $universe_id, 'universe_revision' => $document['revision'],
		'functions' => ps_pen_paper_physics_program_functions(),
		'rules_revision' => $rules['revision'], 'dice' => $rules['dice'],
		'dice_mechanics' => ps_pen_paper_allowed_dice_mechanics( $rules ),
		'fields' => array_column( $rules['fields'], null, 'id' ),
		'player_slots' => ps_pen_paper_equipment_display_slots( $equipment ),
		'progression' => $rules['progression'] ?? null, 'event_tags' => ps_pen_paper_physics_event_tags( $document ),
		'gallery_tags' => ps_pen_paper_gallery_settings( $policy )['tags'],
		'chapter_tags' => array_values( array_unique( $chapter_tags ) ),
		'currency' => $currency['revision'] ? array( 'id' => $currency['currency_id'], 'name' => $currency['name'], 'symbol' => $currency['symbol'] ) : null,
		'categories' => array( 'item' => ps_pen_paper_catalogue_categories( $policy, 'item' ), 'npc' => ps_pen_paper_catalogue_categories( $policy, 'npc' ) ),
		'items' => $catalogue_items, 'npcs' => $catalogue_npcs, 'time_sources' => $time_sources,
		'conditions' => $condition_policy['definitions'],
	);
	$index['api_version'] = 1;
	$index['libraries'] = ps_pen_paper_physics_program_libraries( $index );
	if ( $include_symbols ) {
		$symbol_index = ps_pen_paper_physics_symbol_index( $index, $document );
		if ( is_wp_error( $symbol_index ) ) { return $symbol_index; }
		$index['symbol_index_version'] = 2;
		$index['symbols'] = $symbol_index['symbols'];
		$index['symbol_index_sync_required'] = $symbol_index['sync_required'];
		if ( ! $internal ) {
			$inventory_sources = array( 'actor:inventory:action_item:amount' => true );
			$numeric_sources = array( 'actor:inventory:action_item:amount' );
			foreach ( ps_pen_paper_get_characters( $universe ) as $character ) {
				$gear = ps_pen_paper_gear_state( (int) $character->ID );
				if ( is_wp_error( $gear ) ) { return $gear; }
				$inventory_sources += ps_pen_paper_physics_inventory_sources( $gear['active'] );
				$numeric_sources = array_merge( $numeric_sources, ps_pen_paper_physics_inventory_numeric_sources( $gear['active'] ) );
			}
			$index['table_sources'] = array_values( array_filter( $index['symbols'], static function ( $symbol ) use ( $inventory_sources ) {
				return 'source' === $symbol['kind'] && isset( $inventory_sources[ $symbol['value'] ] );
			} ) );
			$index['instance_effect_sources'] = array_values( array_unique( $numeric_sources ) );
		}
	}
	return $index;
}

