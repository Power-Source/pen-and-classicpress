<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_render_table_physics( $campaign ) {
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	if ( is_wp_error( $round ) || is_wp_error( $link ) ) {
		echo '<p role="alert">' . esc_html( is_wp_error( $round ) ? $round->get_error_message() : $link->get_error_message() ) . '</p>'; return;
	}
	if ( ! $link['universe_id'] ) { return; }
	$source = $round ? ps_pen_paper_get_campaign( $round['source_id'] ) : $campaign;
	$scopes = $round ? array( 'round' => __( 'Nur diese Runde', 'ps-pen-paper' ) ) : array();
	if ( ps_pen_paper_can_manage_campaign( $source ) ) { $scopes['campaign'] = __( 'Ganze Kampagne, einschließlich ihrer Runden', 'ps-pen-paper' ); }
	if ( ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $link['universe_id'] ) ) ) {
		$scopes['universe'] = __( 'Ganzes Universum, einschließlich anderer Kampagnen', 'ps-pen-paper' );
	}
	?>
	<details class="pspp-table-physics" name="<?php echo esc_attr( 'pspp-table-tools-' . $campaign->ID ); ?>" data-table-physics
		data-physics-url="<?php echo esc_url( rest_url( 'ps-pen-paper/v1/campaigns/' . $campaign->ID . '/physics-editor' ) ); ?>"
		data-physics-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>">
		<summary aria-label="<?php esc_attr_e( 'Universumsphysik', 'ps-pen-paper' ); ?>" title="<?php esc_attr_e( 'Universumsphysik', 'ps-pen-paper' ); ?>"><?php echo ps_pen_paper_universe_section_icon( 'physics' ); ?></summary>
		<section class="pspp-table-physics-panel" aria-label="<?php esc_attr_e( 'Physikgenerator am Spieltisch', 'ps-pen-paper' ); ?>">
		<button type="button" class="pspp-table-physics-close" data-physics-close><?php esc_html_e( 'Schließen', 'ps-pen-paper' ); ?></button>
		<h3><?php esc_html_e( 'Universumsphysik am Spieltisch', 'ps-pen-paper' ); ?></h3>
		<p><?php esc_html_e( 'Ergänze eine Regel für einen unerwarteten Versuch. Vorschauen verändern nichts; erst die ausdrückliche Übernahme wendet die berechneten Wirkungen auf die ausgewählten Figuren an.', 'ps-pen-paper' ); ?></p>
		<label><?php esc_html_e( 'Geltungsbereich', 'ps-pen-paper' ); ?>
			<select data-physics-scope><?php foreach ( $scopes as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select>
		</label>
		<button type="button" data-physics-load><?php esc_html_e( 'Generator neu laden', 'ps-pen-paper' ); ?></button>
		<p role="status" aria-live="polite" data-physics-editor-status></p>
		<div data-physics-editor-host></div>
		<noscript><p role="alert"><?php esc_html_e( 'Der Physikeditor benötigt JavaScript.', 'ps-pen-paper' ); ?></p></noscript>
		</section>
	</details>
	<?php
}

function ps_pen_paper_physics_editor_program_allowed( $program, $index, $local ) {
	if ( ! ps_pen_paper_physics_program_symbol_refs_valid( $program, $index['symbols'] ) ) { return false; }
	$source_keys = array_column( array_filter( $index['symbols'], static function ( $symbol ) { return 'source' === $symbol['kind']; } ), 'value' );
	$lists = array( $program['steps'] );
	while ( $lists ) {
		foreach ( array_pop( $lists ) as $step ) {
			if ( isset( $step['operand'] ) && 'source' === $step['operand']['type'] &&
				! in_array( $step['operand']['value'], $source_keys, true ) ) { return false; }
			if ( $local && 'group_effect' === $step['type'] ) { return false; }
			foreach ( ps_pen_paper_physics_program_child_lists( $step ) as $child_steps ) { $lists[] = $child_steps; }
		}
	}
	return true;
}

function ps_pen_paper_valid_scoped_physics( $value ) {
	if ( ! is_array( $value ) || ! isset( $value['revision'], $value['programs'] ) || array_diff( array_keys( $value ), array( 'revision', 'programs', 'symbols', 'selection', 'schedules' ) ) ||
		! is_int( $value['revision'] ) || $value['revision'] < 0 || ! is_array( $value['programs'] ) ) { return false; }
	if ( array_key_exists( 'schedules', $value ) && ! ps_pen_paper_valid_campaign_physics_schedules( $value['schedules'] ) ) { return false; }
	if ( isset( $value['selection'] ) && ( ! is_array( $value['selection'] ) || ! $value['selection'] || array_values( $value['selection'] ) !== $value['selection'] ||
		$value['selection'] !== array_values( array_unique( $value['selection'] ) ) || array_filter( $value['selection'], static function ( $id ) { return ! is_string( $id ) || ! wp_is_uuid( $id ); } ) ) ) { return false; }
	if ( isset( $value['symbols'] ) && ! ps_pen_paper_valid_physics_symbols( $value['symbols'] ) ) { return false; }
	foreach ( $value['programs'] as $id => $program ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! ps_pen_paper_physics_program_valid( $program ) ) { return false; }
	}
	// Ancestor references are checked against the complete composed document.
	return ps_pen_paper_physics_programs_valid( $value['programs'], true );
}

function ps_pen_paper_scoped_physics( $id ) {
	$value = get_post_meta( $id, '_pspp_physics', true );
	if ( '' === $value ) { return array( 'revision' => 0, 'programs' => array() ); }
	return ps_pen_paper_valid_scoped_physics( $value ) ? $value :
		ps_pen_paper_physics_program_error( __( 'Die lokalen Physikregeln sind beschädigt.', 'ps-pen-paper' ) );
}

function ps_pen_paper_physics_sync_action_item_source( $context ) {
	$key = 'actor:inventory:action_item:amount';
	foreach ( $context['authoring']['physics_symbols'] ?? array() as $symbol ) {
		if ( 'source' === $symbol['kind'] && in_array( $key, $symbol['keys'], true ) ) { return 0; }
	}
	$target = $context['target'];
	if ( 'pspp_universe' === $target->post_type ) {
		return ps_pen_paper_physics_sync_written_source( (int) $target->ID );
	}
	$before = ps_pen_paper_scoped_physics( (int) $target->ID );
	if ( is_wp_error( $before ) ) { return $before; }
	$id = wp_generate_uuid4();
	if ( isset( $before['symbols'][ $id ] ) ) { return ps_pen_paper_physics_conflict(); }
	$after = $before; $after['revision']++;
	$after['symbols'][ $id ] = array( 'kind' => 'source', 'scope' => 'scope-' . $target->ID,
		'label' => __( 'Aktionsgegenstand · Anzahl (0 oder 1)', 'ps-pen-paper' ), 'keys' => array( $key ) );
	if ( ! ps_pen_paper_valid_scoped_physics( $after ) ) { return ps_pen_paper_physics_conflict(); }
	return ps_pen_paper_write_document_event( (int) $target->ID, (int) $target->ID, '_pspp_physics', $before, $after,
		array( 'kind' => 'physics_rules_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ), false, false );
}

function ps_pen_paper_physics_sync_local_source( $scope, $key, $data, $source_before ) {
	if ( 'pspp_campaign' !== $scope->post_type || ! in_array( $key, array( '_pspp_item', '_pspp_npc', '_pspp_equipment_schema', '_pspp_gear' ), true ) ) { return 0; }
	$before = ps_pen_paper_scoped_physics( (int) $scope->ID );
	if ( is_wp_error( $before ) ) { return $before; }
	$symbols = ps_pen_paper_physics_entity_wiki_aliases( $before['symbols'] ?? array(), 'scope-' . $scope->ID, $key, $source_before, $data );
	if ( is_wp_error( $symbols ) ) { return $symbols; }
	$lookup = ps_pen_paper_physics_symbol_registry_lookup( $symbols );
	$add = static function ( $kind, $value, $label ) use ( &$symbols, &$lookup, $scope ) {
		if ( ! ps_pen_paper_physics_program_key( $value ) ) {
			return ps_pen_paper_physics_program_error( __( 'Eine lokale Quelle überschreitet die zulässige Länge.', 'ps-pen-paper' ) );
		}
		$namespace = 'scope-' . $scope->ID;
		$identity = ps_pen_paper_physics_symbol_key( $kind, $namespace, $value );
		if ( isset( $lookup[ $identity ] ) ) {
			if ( 'source' === $kind && preg_match( '/:inventory:entry:|:occupied$/D', $value ) ) { $symbols[ $lookup[ $identity ] ]['label'] = $label; }
			return true;
		}
		$id = wp_generate_uuid4();
		if ( isset( $symbols[ $id ] ) ) { return ps_pen_paper_physics_conflict(); }
		$symbols[ $id ] = array( 'kind' => $kind, 'scope' => $namespace, 'label' => $label, 'keys' => array( $value ) );
		$lookup[ $identity ] = $id;
		return true;
	};
	$candidates = array();
	if ( '_pspp_gear' === $key ) {
		foreach ( ps_pen_paper_physics_inventory_sources( $data['active'] ) as $value => $label ) { $candidates[] = array( 'source', $value, $label ); }
	} elseif ( '_pspp_equipment_schema' === $key ) {
		$catalogue = ps_pen_paper_item_catalogue( $scope );
		if ( is_wp_error( $catalogue ) ) { return $catalogue; }
		foreach ( $data['slots'] as $id => $slot ) {
			foreach ( array( 'actor', 'target' ) as $role ) {
				$candidates[] = array( 'source', $role . ':slot:' . $id . ':occupied', $slot['label'] );
				foreach ( $catalogue as $entry ) {
					if ( ! ps_pen_paper_item_fits_slot( $entry['item'], $id, $slot ) ) { continue; }
					foreach ( ps_pen_paper_physics_slot_item_sources( $role, $id, $entry['item'] ) as $value => $label ) { $candidates[] = array( 'source', $value, $label ); }
				}
			}
		}
	} else {
		$entity = $data[ '_pspp_item' === $key ? 'item' : 'npc' ];
		if ( '_pspp_npc' === $key ) {
			foreach ( ps_pen_paper_physics_npc_sources( $entity ) as $value => $label ) { $candidates[] = array( 'source', $value, $label ); }
		}
		foreach ( array( 'tags' => 'tag', 'categories' => 'category' ) as $field => $kind ) {
			foreach ( ps_pen_paper_entity_tags( $entity, $field ) as $value ) {
				$candidates[] = array( $kind, $value, $value );
				if ( '_pspp_item' === $key ) {
					foreach ( array( 'actor', 'target' ) as $role ) {
						$candidates[] = array( 'source', $role . ':inventory:' . $kind . ':' . $value, $value );
					}
				}
			}
		}
		if ( '_pspp_item' === $key ) {
			$schema = ps_pen_paper_equipment_schema( $scope );
			if ( is_wp_error( $schema ) ) { return $schema; }
			foreach ( array( 'actor', 'target' ) as $role ) {
				$candidates[] = array( 'source', $role . ':inventory:entry:' . $entity['entry_tag'], $entity['name'] );
				foreach ( $schema['slots'] as $id => $slot ) {
					if ( ! ps_pen_paper_item_fits_slot( $entity, $id, $slot ) ) { continue; }
					foreach ( ps_pen_paper_physics_slot_item_sources( $role, $id, $entity ) as $value => $label ) { $candidates[] = array( 'source', $value, $label ); }
				}
			}
		}
	}
	foreach ( $candidates as $candidate ) {
		$result = $add( ...$candidate );
		if ( is_wp_error( $result ) ) { return $result; }
	}
	if ( $symbols === ( $before['symbols'] ?? array() ) ) { return 0; }
	$after = $before; $after['revision']++; $after['symbols'] = $symbols;
	if ( ! ps_pen_paper_valid_scoped_physics( $after ) ) { return ps_pen_paper_physics_conflict(); }
	return ps_pen_paper_write_document_event( $scope->ID, $scope->ID, '_pspp_physics', $before, $after,
		array( 'kind' => 'physics_rules_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ), false, false );
}

function ps_pen_paper_physics_campaign_document( $campaign, $document ) {
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	$ids = $round ? array( $round['source_id'], (int) $campaign->ID ) : array( (int) $campaign->ID );
	$versions = array( array( $document['revision'] ) );
	foreach ( $ids as $id ) {
		$local = ps_pen_paper_scoped_physics( $id );
		$epoch = ps_pen_paper_scope_epoch( $id );
		if ( is_wp_error( $local ) || is_wp_error( $epoch ) ) { return is_wp_error( $local ) ? $local : $epoch; }
		$versions[] = array( $id, $local['revision'], $epoch );
		foreach ( $local['symbols'] ?? array() as $key => $symbol ) {
			if ( isset( $document['physics_symbols'][ $key ] ) ) { return ps_pen_paper_physics_conflict(); }
			$document['physics_symbols'][ $key ] = $symbol;
		}
		foreach ( $local['programs'] as $key => $program ) {
			if ( isset( $document['physics_programs'][ $key ] ) ) {
				return ps_pen_paper_physics_program_error( __( 'Eine Physikregel-Kennung ist in mehreren Bereichen vergeben.', 'ps-pen-paper' ) );
			}
			$document['physics_programs'][ $key ] = $program;
		}
	}
	if ( ! ps_pen_paper_physics_programs_valid( $document['physics_programs'] ?? array() ) ||
		! ps_pen_paper_physics_program_triggers_valid( $document['physics_programs'] ?? array(), $document ) ) {
		return ps_pen_paper_physics_program_error( __( 'Eine lokale Physikregel verweist auf eine fehlende oder zyklische Regel oder einen ungültigen Auslöser.', 'ps-pen-paper' ) );
	}
	$source_id = $round ? $round['source_id'] : (int) $campaign->ID;
	$document = ps_pen_paper_physics_apply_applicability( $document, $source_id );
	$link = ps_pen_paper_get_universe_link( $source_id );
	if ( is_wp_error( $document ) || is_wp_error( $link ) ) { return is_wp_error( $document ) ? $document : $link; }
	$versions[] = array( 'link', $link['revision'] ?? 0, $link['chapter'] ?? '' );
	$document['revision'] = hash( 'sha256', wp_json_encode( $versions ) );
	return $document;
}

/**
 * Resolve editor permissions and lock scopes without composing physics documents.
 */
function ps_pen_paper_physics_editor_authority( $campaign_id, $scope ) {
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die zuständige Spielleitung darf den Physikgenerator öffnen.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	$round = ps_pen_paper_play_round( $campaign_id );
	$link = ps_pen_paper_get_universe_link( $campaign_id );
	if ( is_wp_error( $round ) || is_wp_error( $link ) ) { return is_wp_error( $round ) ? $round : $link; }
	$universe = ps_pen_paper_get_universe( $link['universe_id'] );
	if ( ! $universe || ! in_array( $scope, array( 'round', 'campaign', 'universe' ), true ) || ( 'round' === $scope && ! $round ) ) {
		return ps_pen_paper_physics_program_error( __( 'Dieser Geltungsbereich ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	$source = $round ? ps_pen_paper_get_campaign( $round['source_id'] ) : $campaign;
	$target = 'universe' === $scope ? $universe : ( 'campaign' === $scope ? $source : $campaign );
	if ( 'universe' === $scope ? ! ps_pen_paper_can_manage_universe( $target ) : ! ps_pen_paper_can_manage_campaign( $target ) ) {
		return new WP_Error( 'forbidden', __( 'Du darfst in diesem Geltungsbereich keine Physikregeln ändern.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	return array( 'campaign' => $campaign, 'universe' => $universe, 'target' => $target, 'round' => $round );
}

function ps_pen_paper_physics_editor_context( $campaign_id, $scope ) {
	$authority = ps_pen_paper_physics_editor_authority( $campaign_id, $scope );
	if ( is_wp_error( $authority ) ) { return $authority; }
	$campaign = $authority['campaign'];
	$universe = $authority['universe'];
	$target = $authority['target'];
	$document = ps_pen_paper_universe_document( (int) $universe->ID );
	$universe_epoch = ps_pen_paper_scope_epoch( (int) $universe->ID );
	$epoch = ps_pen_paper_scope_epoch( $campaign_id );
	if ( is_wp_error( $document ) || is_wp_error( $epoch ) || is_wp_error( $universe_epoch ) ) {
		return is_wp_error( $document ) ? $document : ( is_wp_error( $epoch ) ? $epoch : $universe_epoch );
	}
	$local = 'universe' === $scope ? null : ps_pen_paper_scoped_physics( (int) $target->ID );
	if ( is_wp_error( $local ) ) { return $local; }
	$effective = ps_pen_paper_physics_campaign_document( $campaign, $document );
	if ( is_wp_error( $effective ) ) { return $effective; }
	$revision = hash( 'sha256', $effective['revision'] . ':' . $universe_epoch );
	$library = $document['physics_programs'] ?? array();
	if ( 'round' === $scope ) { $library = $effective['physics_programs'] ?? array(); }
	elseif ( 'campaign' === $scope ) { $library = array_merge( $library, $local['programs'] ); }
	$authoring = 'universe' === $scope ? $document : (
		(int) $target->ID === (int) $campaign->ID ? $effective : ps_pen_paper_physics_campaign_document( $target, $document )
	);
	if ( is_wp_error( $authoring ) ) { return $authoring; }
	return array( 'campaign' => $campaign, 'universe' => $universe, 'target' => $target, 'authoring' => $authoring,
		'document' => $document, 'effective' => $effective, 'local' => $local,
		'programs' => 'universe' === $scope ? ( $document['physics_programs'] ?? array() ) : $local['programs'],
		'library_programs' => $library, 'revision' => $revision, 'epoch' => $epoch );
}

function ps_pen_paper_physics_editor_index( $context, $npcs = null ) {
	$index = ps_pen_paper_physics_source_index( (int) $context['universe']->ID, true, true, $context['authoring'], true, $context['target'] );
	if ( is_wp_error( $index ) ) { return $index; }
	$inventory = array( 'actor:inventory:action_item:amount' => true );
	$slot_sources = array(); $numeric_sources = array( 'actor:inventory:action_item:amount' ); $npc_sources = array(); $npc_numeric_sources = array(); $map_object_effect_sources = array(); $inventories = array();
	foreach ( ps_pen_paper_get_characters( $context['campaign'] ) as $character ) {
		$gear = ps_pen_paper_gear_state( (int) $character->ID );
		if ( is_wp_error( $gear ) ) { return $gear; }
		$inventories[] = $gear['active'];
	}
	if ( null === $npcs ) {
		$npcs = ps_pen_paper_npc_records( $context['campaign'] );
	}
	if ( is_wp_error( $npcs ) ) { return $npcs; }
	foreach ( $npcs as $state ) {
		$npc_sources += ps_pen_paper_physics_npc_sources( $state['npc'] );
		$npc_numeric_sources = array_merge( $npc_numeric_sources, ps_pen_paper_physics_npc_numeric_sources( $state['npc'] ) );
		$inventories[] = ps_pen_paper_physics_npc_gear( $state )['active'];
	}
	foreach ( $inventories as $active ) {
		$gear = array( 'active' => $active );
		$numeric_sources = array_merge( $numeric_sources, ps_pen_paper_physics_inventory_numeric_sources( $gear['active'] ) );
		$inventory += array_fill_keys( array_keys( ps_pen_paper_physics_inventory_sources( $gear['active'] ) ), true );
		foreach ( $gear['active']['items'] as $instance ) {
			$item = $instance['item'];
			foreach ( array( 'actor', 'target' ) as $role ) {
				if ( ! empty( $item['entry_tag'] ) ) { $inventory[ $role . ':inventory:entry:' . $item['entry_tag'] ] = true; }
				foreach ( array( 'tags' => 'tag', 'categories' => 'category' ) as $field => $kind ) {
					foreach ( ps_pen_paper_entity_tags( $item, $field ) as $value ) { $inventory[ $role . ':inventory:' . $kind . ':' . $value ] = true; }
				}
			}
		}
		foreach ( $gear['active']['slots'] as $slot => $instance ) {
			foreach ( array( 'actor', 'target' ) as $role ) {
				$slot_sources += ps_pen_paper_physics_slot_item_sources( $role, $slot, $gear['active']['items'][ $instance ]['item'] );
			}
		}
	}
	foreach ( $index['items'] as $entry ) {
		foreach ( $entry['properties'] as $property => $value ) {
			if ( preg_match( '/^-?(0|[1-9]\d{0,6})$/D', (string) $value ) && abs( (int) $value ) <= 1000000 ) {
				$map_object_effect_sources[] = 'target:map:object:property:' . $property;
			}
		}
	}
	$index['items'] = array(); $index['npcs'] = array();
	$index['gallery_tags'] = array(); $index['chapter_tags'] = array();
	$index['categories'] = array( 'item' => array(), 'npc' => array() );
	$index['symbols'] = array_values( array_filter( $index['symbols'], static function ( $symbol ) use ( $inventory, $slot_sources, $npc_sources ) {
		if ( 'condition' === $symbol['kind'] ) { return true; }
		if ( 'source' !== $symbol['kind'] ) { return false; }
		$key = $symbol['value'];
		if ( preg_match( '/^(actor|target):inventory:/', $key ) ) { return isset( $inventory[ $key ] ); }
		if ( preg_match( '/^(actor|target):slot:[^:]+:item:/', $key ) ) { return isset( $slot_sources[ $key ] ); }
		if ( preg_match( '/^(actor|target):npc:/', $key ) ) { return isset( $npc_sources[ $key ] ); }
		return (bool) preg_match( '/^(actor:|target:|table:map:|universe:time:)/', $key );
	} ) );
	$selection = ps_pen_paper_map_selection( $context['campaign'] );
	if ( is_wp_error( $selection ) ) { return $selection; }
	$scene = $selection['scene_id'] ? ps_pen_paper_get_scene( $context['campaign'], $selection['scene_id'] ) : null;
	if ( is_wp_error( $scene ) ) { return $scene; }
	if ( $scene && $scene['published'] ) {
		$map_sources = ps_pen_paper_physics_map_object_source_symbols( $scene['published']['tokens'], $index['symbols'] );
		if ( is_wp_error( $map_sources ) ) { return $map_sources; }
		$index['symbols'] = $map_sources['symbols'];
		$map_object_effect_sources = array_merge( $map_object_effect_sources, $map_sources['effect_sources'] );
	}
	if ( ! ps_pen_paper_can_manage_universe( $context['universe'] ) ) {
		$index['currency'] = null;
		$index['time_sources'] = array();
		$index['symbols'] = array_values( array_filter( $index['symbols'], static function ( $symbol ) {
			return 0 !== strpos( $symbol['value'], 'universe:time:' );
		} ) );
	}
	$index['table_sources'] = array_values( array_filter( $index['symbols'], static function ( $symbol ) {
		return (bool) preg_match( '/^(?:(?:actor|target):(?:npc:|inventory:|slot:|map:|name$|avatar:present$)|table:map:)/D', $symbol['value'] );
	} ) );
	$index['instance_effect_sources'] = array_values( array_unique( $numeric_sources ) );
	$index['participant_effect_sources'] = array_values( array_unique( $npc_numeric_sources ) );
	$index['map_object_effect_sources'] = array_values( array_unique( $map_object_effect_sources ) );
	$index['libraries'] = ps_pen_paper_physics_program_libraries( $index );
	return $index;
}

function ps_pen_paper_physics_editor_config( $context, $scope, $id, $npcs = null ) {
	$programs = $context['library_programs'];
	if ( '' !== $id && ( ! is_string( $id ) || ! isset( $programs[ $id ] ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Diese Physikregel gehört nicht zum gewählten Geltungsbereich.', 'ps-pen-paper' ) );
	}
	if ( null === $npcs ) {
		$npcs = ps_pen_paper_npc_records( $context['campaign'] );
	}
	if ( is_wp_error( $npcs ) ) { return $npcs; }
	$index = ps_pen_paper_physics_editor_index( $context, $npcs );
	if ( is_wp_error( $index ) ) { return $index; }
	$characters = array();
	foreach ( ps_pen_paper_get_characters( $context['campaign'] ) as $character ) {
		$state = ps_pen_paper_raw_character_state( (int) $character->ID );
		if ( is_wp_error( $state ) ) { return $state; }
		if ( $state['active'] && null === $state['pending'] ) { $characters[ $character->ID ] = $state['active']['name']; }
	}
	foreach ( $npcs as $npc_id => $state ) { $characters[ $npc_id ] = __( 'NPC', 'ps-pen-paper' ) . ' · ' . $state['npc']['name']; }
	$selection = ps_pen_paper_map_selection( $context['campaign'] );
	if ( is_wp_error( $selection ) ) { return $selection; }
	$scene = $selection['scene_id'] ? ps_pen_paper_get_scene( $context['campaign'], $selection['scene_id'] ) : null;
	if ( is_wp_error( $scene ) ) { return $scene; }
	$map_tokens = array();
	foreach ( $scene['published']['tokens'] ?? array() as $token ) { $map_tokens[ $token['id'] ] = $token['name'] . ' · ' . $token['type']; }
	$actions = ps_pen_paper_table_action_list( $context['campaign'] );
	if ( is_wp_error( $actions ) ) { return $actions; }
	$actions = array_values( array_map( static function ( $entry ) { return $entry['request']; },
		array_filter( $actions, static function ( $entry ) { return null === $entry['decision']; } ) ) );
	$round = ps_pen_paper_play_round( (int) $context['campaign']->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	$campaign_schedule = $scope === ( $round ? 'round' : 'campaign' );
	$local = $campaign_schedule ? ps_pen_paper_scoped_physics( (int) $context['campaign']->ID ) : null;
	if ( is_wp_error( $local ) ) { return $local; }
	$clock = $campaign_schedule ? ( $context['document']['time'] ?? null ) : null;
	$current_time = $clock ? ps_pen_paper_universe_time_read( $clock, time() ) : null;
	if ( is_wp_error( $current_time ) ) { return $current_time; }
	return array( 'program' => '' === $id ? array( 'version' => 2, 'name' => '', 'description' => '', 'steps' => array() ) : $programs[ $id ],
		'programs' => $context['library_programs'], 'editablePrograms' => array_keys( $context['programs'] ),
		'inherited' => '' !== $id && ! isset( $context['programs'][ $id ] ),
		'triggers' => ps_pen_paper_physics_program_triggers( $context['document'] ),
		'id' => $id, 'index' => $index, 'characters' => $characters, 'mapTokens' => $map_tokens, 'playerRounds' => array(), 'actionRequests' => $actions,
		'universe' => (int) $context['universe']->ID, 'revision' => $context['revision'], 'epoch' => $context['epoch'],
		'restUrl' => add_query_arg( 'scope', $scope, rest_url( 'ps-pen-paper/v1/campaigns/' . $context['campaign']->ID . '/physics-editor' ) ),
		'restNonce' => wp_create_nonce( 'wp_rest' ), 'inline' => true, 'scope' => $scope,
		'canCreateSymbols' => false, 'campaignSchedule' => $campaign_schedule,
		'timeConfigured' => null !== $clock,
		'clock' => $clock ? array( 'units' => $clock['units'], 'cycles' => $clock['cycles'] ) : null,
		'currentTick' => $current_time['tick'] ?? null,
		'schedule' => $local['schedules'][ $id ]['timing'] ?? null,
		'scheduleSelector' => $local['schedules'][ $id ]['selector_id'] ?? '',
		'scheduleCandidates' => $local['schedules'][ $id ]['candidate_ids'] ?? array(),
		'schedulePaused' => isset( $local['schedules'][ $id ] ) && ! $local['schedules'][ $id ]['enabled'],
		'scheduleError' => $campaign_schedule ? get_transient( 'pspp_campaign_schedule_error_' . (int) $context['campaign']->ID ) : false );
}

function ps_pen_paper_physics_editor_permission( $request ) {
	$authority = ps_pen_paper_physics_editor_authority( (int) $request['id'], $request->get_param( 'scope' ) );
	return is_wp_error( $authority ) ? $authority : true;
}

function ps_pen_paper_physics_editor_locks( $ids, $callback ) {
	$ids = array_values( array_unique( $ids ) ); sort( $ids, SORT_NUMERIC );
	$lock = static function ( $offset ) use ( &$lock, $ids, $callback ) {
		if ( ! isset( $ids[ $offset ] ) ) { return $callback(); }
		return ps_pen_paper_scope_lock( $ids[ $offset ], static function () use ( &$lock, $offset, $ids ) {
			if ( ! ps_pen_paper_scope_observe( $ids[ $offset ] ) ) { return ps_pen_paper_physics_conflict(); }
			return $lock( $offset + 1 );
		} );
	};
	return $lock( 0 );
}

function ps_pen_paper_physics_editor_request( $request ) {
	$id = (int) $request['id']; $scope = $request->get_param( 'scope' );
	$authority = ps_pen_paper_physics_editor_authority( $id, $scope );
	if ( is_wp_error( $authority ) ) { return $authority; }
	$locks = array( $id, (int) $authority['universe']->ID, (int) $authority['target']->ID );
	$round = $authority['round'];
	if ( $round ) { $locks[] = $round['source_id']; }
	$result = ps_pen_paper_physics_editor_locks( $locks, function () use ( $request, $id, $scope ) {
		$context = ps_pen_paper_physics_editor_context( $id, $scope );
		if ( is_wp_error( $context ) ) { return $context; }
		if ( 'GET' === $request->get_method() ) {
			$npcs = ps_pen_paper_npc_records( $context['campaign'] );
			if ( is_wp_error( $npcs ) ) { return $npcs; }
			$synced = ps_pen_paper_atomic_event( $id, static function () use ( $context, $npcs ) {
				$written = ps_pen_paper_physics_sync_action_item_source( $context );
				if ( is_wp_error( $written ) ) { return $written; }
				foreach ( $npcs as $state ) {
					$written = ps_pen_paper_physics_sync_local_source( $context['campaign'], '_pspp_npc', $state, $state );
					if ( is_wp_error( $written ) ) { return $written; }
				}
				return $written;
			} );
			if ( is_wp_error( $synced ) ) { return $synced; }
			$context = ps_pen_paper_physics_editor_context( $id, $scope );
			if ( is_wp_error( $context ) ) { return $context; }
			// Synchronization updates symbols, not the NPC records already read under these locks.
			return ps_pen_paper_physics_editor_config( $context, $scope, $request->get_param( 'program_id' ) ?? '', $npcs );
		}
		$input = $request->get_json_params();
		if ( is_array( $input ) && 'schedule' === ( $input['operation'] ?? null ) ) {
			return ps_pen_paper_save_campaign_physics_schedule( $context, $scope, $input );
		}
		if ( ! is_array( $input ) || ! in_array( $input['operation'] ?? null, array( 'save', 'preview', 'prepare', 'execute' ), true ) ||
			! is_string( $input['program_id'] ?? null ) || ( '' !== $input['program_id'] && ! wp_is_uuid( $input['program_id'] ) ) ||
			! ps_pen_paper_physics_program_valid( $input['program'] ?? null ) ||
			! is_string( $input['revision'] ?? null ) || ! is_string( $input['epoch'] ?? null ) ) {
			return new WP_Error( 'invalid_program_request', __( 'Die Physikregel-Anfrage ist unvollständig oder ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		if ( $input['revision'] !== $context['revision'] || $input['epoch'] !== $context['epoch'] ) { return ps_pen_paper_physics_conflict(); }
		$program_id = $input['program_id']; $program = $input['program'];
		if ( '' !== $program_id && ! isset( $context['library_programs'][ $program_id ] ) ) { return ps_pen_paper_physics_conflict(); }
		if ( 'save' === $input['operation'] ) {
			if ( '' !== $program_id && ! isset( $context['programs'][ $program_id ] ) ) { return ps_pen_paper_physics_conflict(); }
			$index = ps_pen_paper_physics_editor_index( $context );
			if ( is_wp_error( $index ) ) { return $index; }
			if ( ! ps_pen_paper_physics_editor_program_allowed( $program, $index, 'universe' !== $scope ) ) {
				return ps_pen_paper_physics_program_error( __( 'Eine Symbolquelle ist an diesem Tisch nicht verfügbar oder nicht freigegeben.', 'ps-pen-paper' ) );
			}
			if ( 'universe' === $scope ) {
				$saved = ps_pen_paper_save_universe_physics_program( (int) $context['universe']->ID, $program_id, $program,
					(string) $context['document']['revision'] );
				if ( is_wp_error( $saved ) ) { return $saved; }
				$program_id = $saved;
			} else {
				if ( '' === $program_id ) { $program_id = wp_generate_uuid4(); }
				$programs = $context['library_programs']; $programs[ $program_id ] = $program;
				if ( ! ps_pen_paper_physics_programs_valid( $programs ) ||
					! ps_pen_paper_physics_program_triggers_valid( $programs, $context['document'] ) ) {
					return ps_pen_paper_physics_program_error( __( 'Regeln dürfen nur vorhandene Regeln desselben oder eines übergeordneten Geltungsbereichs aufrufen und gültige Auslöser verwenden.', 'ps-pen-paper' ) );
				}
				$targets = ps_pen_paper_physics_program_effect_sources( $program, $programs, $index['symbols'] );
				if ( is_wp_error( $targets ) ) { return $targets; }
				foreach ( $targets as $target ) {
					if ( ! preg_match( '/^(actor|target):/', $target ) ) {
						return ps_pen_paper_physics_program_error( __( 'Lokale Regeln dürfen keine universumsweiten Vorlagen verändern.', 'ps-pen-paper' ) );
					}
				}
				$local_programs = $context['programs']; $local_programs[ $program_id ] = $program;
				$after = $context['local']; $after['revision']++; $after['programs'] = $local_programs;
				$saved = ps_pen_paper_save_document_event( (int) $context['target']->ID, (int) $context['target']->ID,
					'_pspp_physics', $context['local'], $after, array( 'kind' => 'physics_rules_saved', 'visibility' => 'gm',
						'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ) );
				if ( is_wp_error( $saved ) ) { return $saved; }
			}
			$current = ps_pen_paper_physics_editor_context( $id, $scope );
			return is_wp_error( $current ) ? $current : array( 'id' => $program_id, 'revision' => $current['revision'] );
		}
		$participants = $input['participants'] ?? null;
		$action = $input['action'] ?? null;
		$intent_id = $input['action_request_id'] ?? null;
		if ( null !== $intent_id ) {
			if ( ! is_string( $intent_id ) || ! wp_is_uuid( $intent_id ) ) { return ps_pen_paper_physics_conflict(); }
			$intent = ps_pen_paper_table_action_prepare( $context['campaign'], $intent_id, $participants );
			if ( is_wp_error( $intent ) ) { return $intent; }
			$action = $intent['action'];
			$input['action'] = $action;
			if ( isset( $intent['request']['target_token'] ) ) {
				$map_tokens = $input['map_tokens'] ?? array( 'actor' => '', 'target' => $intent['request']['target_token'] );
				if ( ! is_array( $map_tokens ) || array( 'actor', 'target' ) !== array_keys( $map_tokens ) ) { return ps_pen_paper_physics_conflict(); }
				$map_tokens['target'] = $intent['request']['target_token'];
				$input['map_tokens'] = $map_tokens;
			}
		}
		$inherited = '' !== $program_id && ! isset( $context['programs'][ $program_id ] );
		if ( $inherited && ( null === $intent_id || ( $intent['request']['rule_id'] ?? null ) !== $program_id ||
			( $context['library_programs'][ $program_id ] ?? null ) !== $program ) ) { return ps_pen_paper_physics_conflict(); }
		if ( array_key_exists( 'action', $input ) && ! ps_pen_paper_physics_program_action_context_valid( $action ) ) {
			return new WP_Error( 'invalid_game_action', __( 'Der Aktionskontext ist ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		$result_type = $input['result_type'] ?? 'any';
		$index = ps_pen_paper_physics_editor_index( $context );
		if ( is_wp_error( $index ) ) { return $index; }
		if ( ( $inherited || '' === $program_id || ( $context['programs'][ $program_id ] ?? null ) !== $program ) &&
			! ps_pen_paper_physics_editor_program_allowed( $program, $index, 'universe' !== $scope ) ) {
			return new WP_Error( 'forbidden', __( 'Eine Quelle oder Wirkung ist in diesem Bereich nicht freigegeben.', 'ps-pen-paper' ), array( 'status' => 403 ) );
		}
		if ( ! in_array( $result_type, array( 'any', 'number', 'text', 'boolean' ), true ) ) { return ps_pen_paper_physics_conflict(); }
		if ( 'preview' !== $input['operation'] && ( '' === $program_id || ( $context['library_programs'][ $program_id ] ?? null ) !== $program ) ) {
			return ps_pen_paper_physics_program_error( __( 'Speichere die Physikregel vor der verbindlichen Vorschau.', 'ps-pen-paper' ) );
		}
		$seconds = (int) ini_get( 'max_execution_time' );
		if ( $seconds <= 0 && wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) ) <= 0 ) {
			return ps_pen_paper_physics_program_error( __( 'Die Ausführung benötigt ein PHP-Zeit- oder Speicherlimit.', 'ps-pen-paper' ) );
		}
		$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
		if ( 'preview' === $input['operation'] ) {
			return ps_pen_paper_physics_program_character_preview( (int) $context['universe']->ID, $input['revision'],
				$program_id, $program, $participants, $input['epoch'], $deadline, false, null, null, null, null, $id, $scope, $input['map_tokens'] ?? null, $action );
		}
		if ( 'prepare' === $input['operation'] ) {
			return ps_pen_paper_prepare_program_character_execution( (int) $context['universe']->ID, $input['revision'],
				$program_id, $program, $participants, $input['epoch'], $deadline, $result_type, null, $id, $scope, $input['map_tokens'] ?? null, $action, $intent_id );
		}
		// Execution acquires its own complete set of figure and alias locks.
		return array( 'execute' => true, 'input' => $input, 'deadline' => $deadline, 'universe_id' => (int) $context['universe']->ID );
	} );
	if ( is_array( $result ) && true === ( $result['execute'] ?? null ) ) {
		$input = $result['input'];
		$result = ps_pen_paper_execute_program_character_preview( $result['universe_id'], $input['token'] ?? null,
			$input['program'], $input['participants'] ?? null, $result['deadline'], $input['program_id'], $input['result_type'] ?? 'any', $id, $scope, $input['map_tokens'] ?? null, $input['action'] ?? null, $input['action_request_id'] ?? null );
		if ( ! is_wp_error( $result ) ) { $result = array( 'executed' => true ); }
	}
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data();
		$data = is_array( $data ) ? $data : array();
		if ( ! isset( $data['status'] ) ) { $data['status'] = 'physics_conflict' === $result->get_error_code() ? 409 : 400; }
		return new WP_Error( $result->get_error_code(), $result->get_error_message(), $data );
	}
	$response = rest_ensure_response( $result ); $response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}
