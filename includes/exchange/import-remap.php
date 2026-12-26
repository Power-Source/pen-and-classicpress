<?php
/**
 * Remaps imported document references while retaining historical provenance.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_prepare_import_remap_value( $key, &$value, $record, $parsed, $options, $id_map, &$archive ) {
	$records = $parsed['records']; $scope_id = ps_pen_paper_prepare_import_scope( $record, $records );
	// Local backups contain the universe link but not the linked universe record.
	if ( 'bind' === ( $options['universe_mode'] ?? null ) && isset( $options['universe_id'], $parsed['universe_id'], $parsed['archive']['payload']['source']['campaign_id'] ) && ! $parsed['universe_id'] ) {
		$link = ps_pen_paper_import_meta( $parsed, $parsed['archive']['payload']['source']['campaign_id'], '_pspp_universe_link' );
		$source_universe = is_array( $link ) ? ( $link['universe_id'] ?? 0 ) : 0;
		if ( is_int( $source_universe ) && $source_universe > 0 && ! isset( $records[ $source_universe ] ) &&
			( $id_map[ $source_universe ] ?? 0 ) === $options['universe_id'] ) {
			$records[ $source_universe ] = array( 'id' => $source_universe, 'type' => 'pspp_universe', 'parent_id' => 0, 'status' => 'private' );
		}
	}
	if ( '_pspp_gm' === $key || '_pspp_player' === $key ) {
		$user = ps_pen_paper_prepare_import_mapped_user( (int) $value, $options );
		if ( is_wp_error( $user ) ) { return $user; }
		$value = (string) $user;
		return true;
	}
	if ( '_pspp_actor' === $key || '_pspp_recipient' === $key ) {
		$user = ps_pen_paper_prepare_import_historical_header_user( (int) $value, $options, $archive, $key );
		if ( is_wp_error( $user ) ) { return $user; }
		$value = (string) $user;
		return true;
	}
	if ( preg_match( '/^_pspp_join_([1-9]\d*)$/D', $key, $match ) ) {
		$user = ps_pen_paper_prepare_import_mapped_user( (int) $match[1], $options );
		if ( is_wp_error( $user ) ) { return $user; }
		$value = $value;
		return array( 'key' => '_pspp_join_' . $user, 'value' => $value );
	}
	switch ( $key ) {
		case '_pspp_campaign_lifecycle':
			if ( 'bind' === $options['universe_mode'] ) { unset( $value['trash_chapter'], $value['trash_universe'] ); }
			return true;
		case '_pspp_physics':
			foreach ( $value['schedules'] ?? array() as $id => $entry ) {
				$historical = 'pspp_event' === $record['type'];
				$user = $historical
					? ps_pen_paper_prepare_import_historical_snapshot_user( $entry['owner_id'], $options, $archive, $key . '.schedules.' . $id . '.owner_id' )
					: ps_pen_paper_prepare_import_mapped_user( $entry['owner_id'], $options );
				if ( is_wp_error( $user ) ) { return $user; }
				$value['schedules'][ $id ]['owner_id'] = $user;
				foreach ( array( 'actor', 'target' ) as $role ) {
					$source = $entry['timing'][ $role ];
					if ( ! $source ) { continue; }
					if ( $historical && ( ! isset( $id_map[ $source ] ) || ! isset( $records[ $source ] ) ) ) {
						$archive['references'][] = array( 'kind' => 'historical_base',
							'path' => $key . '.schedules.' . $id . '.timing.' . $role, 'source_id' => $source );
						continue;
					}
					$type = $records[ $source ]['type'] ?? null;
					if ( ! in_array( $type, array( 'pspp_character', 'pspp_npc' ), true ) ) { return ps_pen_paper_prepare_import_error(); }
					$mapped = ps_pen_paper_prepare_import_id( $source, $type, $records, $id_map, $scope_id );
					if ( is_wp_error( $mapped ) ) { return $mapped; }
					$value['schedules'][ $id ]['timing'][ $role ] = $mapped;
				}
				foreach ( $entry['candidate_ids'] ?? array() as $index => $source ) {
					if ( $historical && ( ! isset( $id_map[ $source ] ) || ! isset( $records[ $source ] ) ) ) {
						$archive['references'][] = array( 'kind' => 'historical_base',
							'path' => $key . '.schedules.' . $id . '.candidate_ids.' . $index, 'source_id' => $source );
						continue;
					}
					$type = $records[ $source ]['type'] ?? null;
					if ( ! in_array( $type, array( 'pspp_character', 'pspp_npc' ), true ) ) { return ps_pen_paper_prepare_import_error(); }
					$mapped = ps_pen_paper_prepare_import_id( $source, $type, $records, $id_map, $scope_id );
					if ( is_wp_error( $mapped ) ) { return $mapped; }
					$value['schedules'][ $id ]['candidate_ids'][ $index ] = $mapped;
				}
				if ( isset( $value['schedules'][ $id ]['candidate_ids'] ) ) {
					sort( $value['schedules'][ $id ]['candidate_ids'], SORT_NUMERIC );
				}
				if ( ! $historical ) { $value['schedules'][ $id ]['enabled'] = false; }
			}
			if ( 'pspp_event' !== $record['type'] && ! empty( $value['schedules'] ) ) {
				$archive['warnings'][] = __( 'Importierte Zeitpläne sind pausiert und müssen nach Prüfung erneut gespeichert werden.', 'ps-pen-paper' );
			}
			return true;
		case '_pspp_universe':
			$import_time = null;
			if ( 'pspp_universe' === $record['type'] && ! empty( $value['physics_schedules'] ) ) {
				$import_time = ps_pen_paper_universe_time_read( $value['time'], time() );
				if ( is_wp_error( $import_time ) ) { return $import_time; }
			}
			foreach ( $value['physics_schedules'] ?? array() as $id => $schedule ) {
				foreach ( array( 'actor', 'target' ) as $role ) {
					$source = $schedule[ $role ];
					if ( ! $source ) { continue; }
					if ( 'pspp_event' === $record['type'] && ! isset( $id_map[ $source ] ) ) {
						$archive['references'][] = array( 'kind' => 'historical_base', 'path' => $key . '.physics_schedules.' . $id . '.' . $role, 'source_id' => $source );
						continue;
					}
					$mapped = ps_pen_paper_prepare_import_id( $source, 'pspp_character', $records, $id_map, $scope_id );
					if ( is_wp_error( $mapped ) ) { return $mapped; }
					$value['physics_schedules'][ $id ][ $role ] = $mapped;
				}
				if ( null !== $import_time ) {
					$value['physics_schedules'][ $id ]['next'] = max( $schedule['next'],
						ps_pen_paper_physics_schedule_next( $schedule, $import_time['tick'] ) );
				}
			}
			return true;
		case '_pspp_universe_link':
			$source_universe = $value['universe_id'];
			if ( 0 === $source_universe ) { return true; }
			$mapped = ps_pen_paper_prepare_import_id( $source_universe, 'pspp_universe', $records, $id_map );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			if ( 'bind' === $options['universe_mode'] && 'pspp_campaign' === $record['type'] && isset( $value['rules_base'] ) &&
				ps_pen_paper_get_rules( $mapped ) !== $value['rules_base'] ) {
				return new WP_Error( 'inheritance_import_conflict', __( 'Die gesicherte Regelbasis stimmt nicht mit dem gewählten Universum überein. Eine automatische Umstellung auf dessen Regeln ist nicht sicher möglich.', 'ps-pen-paper' ) );
			}
			$value['universe_id'] = $mapped;
			if ( 'bind' === $options['universe_mode'] ) { unset( $value['chapter'] ); }
			if ( 'bind' === $options['universe_mode'] && function_exists( 'ps_pen_paper_universe_document' ) ) {
				$document = ps_pen_paper_universe_document( $mapped );
				if ( ! is_wp_error( $document ) ) { $value['name'] = $document['name']; }
			}
			return true;
		case '_pspp_turn':
			$user = ps_pen_paper_prepare_import_mapped_user( $value['user_id'], $options );
			if ( is_wp_error( $user ) ) { return $user; }
			$value['user_id'] = $user;
			return true;
		case '_pspp_scene_selection':
			$scene = ps_pen_paper_prepare_import_scene( $value['scene_id'], $record['id'], $records, $id_map );
			if ( is_wp_error( $scene ) ) { return $scene; }
			$value['scene_id'] = $scene;
			return true;
		case '_pspp_backdrop':
		case '_pspp_sheet_style':
			$asset = ps_pen_paper_prepare_import_asset( $value['asset_id'], $record['id'], $records, $id_map );
			if ( is_wp_error( $asset ) ) { return $asset; }
			$value['asset_id'] = $asset;
			return true;
		case '_pspp_portrait':
			foreach ( array( 'active', 'pending' ) as $slot ) {
				if ( null === $value[ $slot ] ) { continue; }
				$asset = ps_pen_paper_prepare_import_asset_value( $value[ $slot ]['asset_id'], $scope_id, $records,
					$id_map, $options, $archive, $key . '.' . $slot . '.asset_id' );
				if ( is_wp_error( $asset ) ) { return $asset; }
			}
			return true;
		case '_pspp_character':
			if ( isset( $value['context'] ) ) {
				$context =& $value['context'];
				if ( 'shared' === $context['mode'] ) {
					$universe = ps_pen_paper_prepare_import_id( $context['universe_id'], 'pspp_universe', $records, $id_map );
					if ( is_wp_error( $universe ) ) { return $universe; }
					$context['universe_id'] = $universe;
					if ( 'bind' === $options['universe_mode'] &&
						( ! isset( $options['bases'][ $context['source_id'] ] ) ||
							$options['bases'][ $context['source_id'] ] !== $id_map[ $context['source_id'] ] ) ) {
						return ps_pen_paper_prepare_import_error();
					}
					$base = ps_pen_paper_prepare_import_id( $context['source_id'], 'pspp_character', $records, $id_map,
						$parsed['universe_id'] );
					if ( is_wp_error( $base ) ) { return $base; }
					$context['source_id'] = $base;
				}
				// Copies retain immutable provenance, not a live universe or base lookup.
				unset( $context );
			}
			return true;
		case '_pspp_wallet':
			$source_currency_scope = $value['currency_scope_id'];
			$owner_scope = $records[ $record['parent_id'] ] ?? null;
			if ( ! $owner_scope ) { return ps_pen_paper_prepare_import_error(); }
			if ( 'pspp_campaign' === $owner_scope['type'] ) {
				$link = ps_pen_paper_import_meta( $parsed, $owner_scope['id'], '_pspp_universe_link' );
				if ( null !== $link && ( ! function_exists( 'ps_pen_paper_valid_universe_link' ) ||
					! ps_pen_paper_valid_universe_link( $link ) ) ) { return ps_pen_paper_prepare_import_error(); }
				$linked_universe = is_array( $link ) ? $link['universe_id'] : 0;
				$economy_mode = is_array( $link ) && isset( $link['economy_mode'] ) ? $link['economy_mode'] : 'universe';
				$expected_scope = $linked_universe && 'local' !== $economy_mode ? $linked_universe : $owner_scope['id'];
			} elseif ( 'pspp_universe' === $owner_scope['type'] ) {
				$expected_scope = $owner_scope['id'];
			} else { return ps_pen_paper_prepare_import_error(); }
			$scope = ps_pen_paper_prepare_import_id( $source_currency_scope, null, $records, $id_map );
			if ( $source_currency_scope !== $expected_scope || is_wp_error( $scope ) || ! isset( $records[ $source_currency_scope ] ) ||
				! in_array( $records[ $source_currency_scope ]['type'], array( 'pspp_campaign', 'pspp_universe' ), true ) ) {
				return ps_pen_paper_prepare_import_error();
			}
			$currency = ps_pen_paper_prepare_import_source_currency( $source_currency_scope, $parsed, $id_map, $options );
			if ( is_wp_error( $currency ) || $value['currency_id'] !== $currency['currency_id'] ) {
				return ps_pen_paper_prepare_import_error();
			}
			$value['currency_scope_id'] = $scope;
			return true;
		case '_pspp_currency':
			if ( 'pspp_campaign' === $record['type'] && 'bind' === $options['universe_mode'] ) { return true; }
			return true;
		case '_pspp_scene':
			foreach ( array( 'draft', 'published' ) as $slot ) {
				if ( null === $value[ $slot ] ) { continue; }
				$result = ps_pen_paper_prepare_import_asset_value( $value[ $slot ]['asset_id'], $record['parent_id'],
					$records, $id_map, $options, $archive, $key . '.' . $slot . '.asset_id' );
				if ( is_wp_error( $result ) ) { return $result; }
				$result = ps_pen_paper_prepare_import_scene_objects( $value[ $slot ], $records, $id_map, $options, $archive, $key . '.' . $slot );
				if ( is_wp_error( $result ) ) { return $result; }
				if ( isset( $value[ $slot ]['tokens'] ) ) {
					foreach ( $value[ $slot ]['tokens'] as &$token ) {
						if ( isset( $token['adventure_image'] ) ) {
							$result = ps_pen_paper_prepare_import_asset_value( $token['adventure_image']['asset_id'], $record['parent_id'],
								$records, $id_map, $options, $archive, $key . '.' . $slot . '.tokens.adventure_image.asset_id' );
							if ( is_wp_error( $result ) ) { return $result; }
						}
						if ( $token['owner_id'] ) {
							$user = ps_pen_paper_prepare_import_mapped_user( $token['owner_id'], $options );
							if ( is_wp_error( $user ) ) { return $user; }
							$token['owner_id'] = $user;
						}
						if ( isset( $token['entity_id'] ) ) {
							$type = 'player' === $token['type'] ? 'pspp_character' : 'pspp_npc';
							$source = $token['entity_id'];
							if ( ! isset( $records[ $source ] ) || 'private' !== $records[ $source ]['status'] ) { return ps_pen_paper_prepare_import_error(); }
							$mapped = ps_pen_paper_prepare_import_id( $source, $type, $records, $id_map, $record['parent_id'] );
							if ( is_wp_error( $mapped ) ) { return $mapped; }
							$token['entity_id'] = $mapped;
						}
					}
					unset( $token );
				}
			}
			return true;
		case '_pspp_folio':
			foreach ( array( 'draft', 'published' ) as $slot ) {
				if ( null === $value[ $slot ] ) { continue; }
				$snapshot =& $value[ $slot ];
				foreach ( $snapshot['audience']['users'] ?? array() as $index => $id ) {
					$user = ps_pen_paper_prepare_import_mapped_user( $id, $options );
					if ( is_wp_error( $user ) ) { return $user; }
					$snapshot['audience']['users'][ $index ] = $user;
				}
				if ( isset( $snapshot['audience'] ) && ! ps_pen_paper_valid_handout_audience( $snapshot['audience'] ) ) {
					return ps_pen_paper_prepare_import_error();
				}
				$asset = ps_pen_paper_prepare_import_asset_value( $snapshot['asset_id'], $record['parent_id'],
					$records, $id_map, $options, $archive, $key . '.' . $slot . '.asset_id' );
				if ( is_wp_error( $asset ) ) { return $asset; }
				if ( isset( $snapshot['chapter_id'] ) && $snapshot['chapter_id'] ) {
					$chapter = ps_pen_paper_prepare_import_id( $snapshot['chapter_id'], 'pspp_folio', $records, $id_map, $record['parent_id'] );
					if ( is_wp_error( $chapter ) ) { return $chapter; }
					$snapshot['chapter_id'] = $chapter;
				}
				if ( isset( $snapshot['scene_id'] ) ) {
					$scene = ps_pen_paper_prepare_import_scene( $snapshot['scene_id'], $record['parent_id'], $records, $id_map );
					if ( is_wp_error( $scene ) ) { return $scene; }
					$snapshot['scene_id'] = $scene;
				}
				if ( isset( $snapshot['scene_ids'] ) ) {
					foreach ( $snapshot['scene_ids'] as &$scene_id ) {
						$scene = ps_pen_paper_prepare_import_scene( $scene_id, $record['parent_id'], $records, $id_map );
						if ( is_wp_error( $scene ) ) { return $scene; }
						$scene_id = $scene;
					}
					unset( $scene_id );
				}
				unset( $snapshot );
			}
			return true;
		case '_pspp_character_policy':
			$scope_id = 'pspp_event' === $record['type'] ? $record['parent_id'] : $record['id'];
			foreach ( $value['presets'] as $index => &$preset ) {
				$asset = ps_pen_paper_prepare_import_asset_value( $preset['asset_id'], $scope_id,
					$records, $id_map, $options, $archive, $key . '.presets.' . $index . '.asset_id' );
				if ( is_wp_error( $asset ) ) { return $asset; }
			}
			unset( $preset );
			return ps_pen_paper_valid_character_policy( $value ) ? true : ps_pen_paper_prepare_import_error();
		case '_pspp_member_invitations':
			foreach ( $value['entries'] as $index => &$entry ) {
				foreach ( array( 'user_id', 'inviter_id' ) as $field ) {
					$user = 'pspp_event' === $record['type']
						? ps_pen_paper_prepare_import_historical_snapshot_user( $entry[ $field ], $options, $archive, $key . '.entries.' . $index . '.' . $field )
						: ps_pen_paper_prepare_import_mapped_user( $entry[ $field ], $options );
					if ( is_wp_error( $user ) ) { return $user; }
					$entry[ $field ] = $user;
				}
			}
			unset( $entry );
			return ps_pen_paper_valid_member_invitations( $value ) ? true : ps_pen_paper_prepare_import_error();
		case '_pspp_universe_members':
		case '_pspp_invitations':
			foreach ( $value['users'] as $index => $id ) {
				$user = 'pspp_event' === $record['type']
					? ps_pen_paper_prepare_import_historical_snapshot_user( $id, $options, $archive, $key . '.users.' . $index )
					: ps_pen_paper_prepare_import_mapped_user( $id, $options );
				if ( is_wp_error( $user ) ) { return $user; }
				$value['users'][ $index ] = $user;
			}
			return ps_pen_paper_valid_invitations( $value ) ? true : ps_pen_paper_prepare_import_error();
		case '_pspp_play_options':
			foreach ( $value['prerequisites'] ?? array() as $index => $row ) {
				$campaign_id = $row['campaign_id']; $adventure_id = $row['adventure_id'];
				if ( isset( $records[ $campaign_id ], $records[ $adventure_id ], $id_map[ $campaign_id ], $id_map[ $adventure_id ] ) &&
					'pspp_campaign' === $records[ $campaign_id ]['type'] && 'pspp_adventure' === $records[ $adventure_id ]['type'] &&
					(int) $records[ $adventure_id ]['parent_id'] === $campaign_id ) {
					$value['prerequisites'][ $index ]['campaign_id'] = (int) $id_map[ $campaign_id ];
					$value['prerequisites'][ $index ]['adventure_id'] = (int) $id_map[ $adventure_id ];
				} else {
					$archive['references'][] = array( 'kind' => 'campaign_prerequisite', 'campaign_id' => $campaign_id, 'adventure_id' => $adventure_id );
					$archive['warnings'][] = __( 'Eine Kampagnenvoraussetzung muss nach dem Import erneut zugeordnet werden. Bis dahin bleibt der automatische Zugang gesperrt.', 'ps-pen-paper' );
					$value['prerequisites'][ $index ]['campaign_id'] = 0;
					$value['prerequisites'][ $index ]['adventure_id'] = 0;
				}
			}
			return ps_pen_paper_valid_play_options( $value ) ? true : ps_pen_paper_prepare_import_error();
		case '_pspp_item_origin': return true;
		case '_pspp_handout_asset': return true;
		case '_pspp_npc':
			foreach ( $value['npc']['inventory']['items'] ?? array() as $uuid => $instance ) {
				$result = ps_pen_paper_prepare_import_remap_item_snapshot( $value['npc']['inventory']['items'][ $uuid ], $records, $id_map, $options, $archive,
					$key . '.npc.inventory.items.' . $uuid );
				if ( is_wp_error( $result ) ) { return $result; }
			}
			if ( null !== $value['source'] ) {
				// Template provenance is a frozen origin pointer, not an active link.
				$value['source']['scope_id'] = isset( $id_map[ $value['source']['scope_id'] ] ) ? $id_map[ $value['source']['scope_id'] ] : $value['source']['scope_id'];
			}
			if ( 'figure' === $value['status'] ) {
				$npc =& $value['npc'];
				$asset = ps_pen_paper_prepare_import_asset_value( $npc['asset_id'], $record['parent_id'],
					$records, $id_map, $options, $archive, $key . '.npc.asset_id' );
				if ( is_wp_error( $asset ) ) { return $asset; }
				$scene = ps_pen_paper_prepare_import_scene( $npc['scene_id'], $record['parent_id'], $records, $id_map );
				if ( is_wp_error( $scene ) ) { return $scene; }
				$npc['scene_id'] = $scene;
				unset( $npc );
			}
			if ( ! empty( $value['npc']['loot_table_id'] ) ) {
				if ( ! isset( $records[ $value['npc']['loot_table_id'] ] ) ) {
					return new WP_Error( 'unresolved_npc_loot', __( 'Eine Figur verweist auf eine nicht im Archiv enthaltene Beutetabelle. Für die Wiederherstellung wird ein vollständiger Export mit dem zugehörigen Universum benötigt.', 'ps-pen-paper' ) );
				}
				$table = ps_pen_paper_prepare_import_loot_id( $value['npc']['loot_table_id'], $record['parent_id'], $records, $id_map );
				if ( is_wp_error( $table ) ) { return $table; }
				$value['npc']['loot_table_id'] = $table;
			}
			return true;
		case '_pspp_item':
			if ( null === $value['item'] ) { return true; }
			$asset = ps_pen_paper_prepare_import_asset_value( $value['item']['asset_id'], $record['parent_id'],
				$records, $id_map, $options, $archive, $key . '.item.asset_id' );
			if ( is_wp_error( $asset ) ) { return $asset; }
			return true;
		case '_pspp_equipment_schema':
			$scope_id = 'pspp_event' === $record['type'] ? $record['parent_id'] : $record['id'];
			foreach ( $value['slots'] as $slot_id => &$slot ) {
				if ( empty( $slot['asset_id'] ) ) { continue; }
				$asset = ps_pen_paper_prepare_import_asset_value( $slot['asset_id'], $scope_id, $records, $id_map, $options, $archive, $key . '.slots.' . $slot_id . '.asset_id' );
				if ( is_wp_error( $asset ) ) { return $asset; }
			}
			unset( $slot );
			return true;
		case '_pspp_gear':
			foreach ( array( 'active', 'pending' ) as $slot ) {
				if ( null === $value[ $slot ] ) { continue; }
				foreach ( $value[ $slot ]['items'] as $uuid => &$instance ) {
					$result = ps_pen_paper_prepare_import_remap_item_snapshot( $instance, $records, $id_map, $options, $archive,
						$key . '.' . $slot . '.items.' . $uuid );
					if ( is_wp_error( $result ) ) { return $result; }
				}
				unset( $instance );
			}
			foreach ( array( 'pending', 'receipts' ) as $section ) {
				foreach ( $value['uses'][ $section ] ?? array() as $uuid => $entry ) {
					$user = 'pspp_event' === $record['type']
						? ps_pen_paper_prepare_import_historical_snapshot_user( $entry['actor_id'], $options, $archive, $key . '.uses.' . $section . '.' . $uuid . '.actor_id' )
						: ps_pen_paper_prepare_import_mapped_user( $entry['actor_id'], $options );
					if ( is_wp_error( $user ) ) { return $user; }
					$value['uses'][ $section ][ $uuid ]['actor_id'] = $user;
				}
			}
			return true;
		case '_pspp_loot_table':
			$mapped = ps_pen_paper_prepare_import_loot_snapshot( $value, $record['parent_id'], $records, $id_map, $options, $archive, $key );
			if ( is_wp_error( $mapped ) ) { return $mapped; }
			$value = $mapped;
			return true;
		case '_pspp_loot_run':
			$proposal =& $value['proposal'];
			$result = ps_pen_paper_prepare_import_loot_node( $proposal, $record['parent_id'], $records, $id_map, $options, $archive, $key . '.proposal' );
			if ( is_wp_error( $result ) ) { return $result; }
			$actor = ps_pen_paper_prepare_import_historical_snapshot_user( $proposal['actor_id'], $options, $archive,
				$key . '.proposal.actor_id' );
			if ( is_wp_error( $actor ) ) { return $actor; }
			$proposal['actor_id'] = $actor;
			if ( null !== $value['award'] ) {
				$award_actor = ps_pen_paper_prepare_import_historical_snapshot_user( $value['award']['actor_id'], $options, $archive,
					$key . '.award.actor_id' );
				if ( is_wp_error( $award_actor ) ) { return $award_actor; }
				$value['award']['actor_id'] = $award_actor;
			}
			if ( isset( $value['award']['allocations'] ) ) {
				foreach ( $value['award']['allocations'] as &$allocation ) {
					$character = ps_pen_paper_prepare_import_id( $allocation['character_id'], 'pspp_character', $records, $id_map, $record['parent_id'] );
					if ( is_wp_error( $character ) ) { return $character; }
					$allocation['character_id'] = $character;
				}
				unset( $allocation );
			} elseif ( null !== $value['award'] && $value['award']['character_id'] ) {
				$character = ps_pen_paper_prepare_import_id( $value['award']['character_id'], 'pspp_character', $records, $id_map, $record['parent_id'] );
				if ( is_wp_error( $character ) ) { return $character; }
				$value['award']['character_id'] = $character;
			}
			return true;
		case '_pspp_trade':
			$offer =& $value['offer'];
			foreach ( array( 'from', 'to' ) as $field ) {
				$character = ps_pen_paper_prepare_import_id( $offer[ $field ], 'pspp_character', $records, $id_map, $record['parent_id'] );
				if ( is_wp_error( $character ) ) { return $character; }
				$offer[ $field ] = $character;
			}
			foreach ( array( 'from_owner', 'to_owner' ) as $field ) {
				$user = ps_pen_paper_prepare_import_mapped_user( $offer[ $field ], $options );
				if ( is_wp_error( $user ) ) { return $user; }
				$offer[ $field ] = $user;
			}
			if ( isset( $offer['policy_scope'] ) ) {
				$policy_scope = $offer['policy_scope'];
				if ( ! isset( $records[ $policy_scope ] ) ||
					! in_array( $records[ $policy_scope ]['type'], array( 'pspp_campaign', 'pspp_universe' ), true ) ||
					! isset( $id_map[ $policy_scope ] ) ) { return ps_pen_paper_prepare_import_error(); }
				$offer['policy_scope'] = $id_map[ $policy_scope ];
			}
			foreach ( array( 'give', 'take' ) as $side ) {
				if ( null !== $offer[ $side ] ) {
					$result = ps_pen_paper_prepare_import_remap_item_snapshot( $offer[ $side ], $records, $id_map, $options, $archive, $key . '.offer.' . $side );
					if ( is_wp_error( $result ) ) { return $result; }
				}
				foreach ( $offer[ $side . '_more' ] ?? array() as $uuid => $instance ) {
					$result = ps_pen_paper_prepare_import_remap_item_snapshot( $instance, $records, $id_map, $options, $archive, $key . '.offer.' . $side . '_more.' . $uuid );
					if ( is_wp_error( $result ) ) { return $result; }
					$offer[ $side . '_more' ][ $uuid ] = $instance;
				}
			}
			if ( is_array( $offer['currency'] ) ) {
				$currency = array( 'scope_id' => $policy_scope, 'document' => $offer['currency'] );
				$result = ps_pen_paper_prepare_import_remap_item_provenance_currency( $currency, $records, $id_map );
				if ( is_wp_error( $result ) ) { return $result; }
				$offer['currency'] = $currency['document'];
			}
			foreach ( $value['history'] as $history_index => &$entry ) {
				$user = ps_pen_paper_prepare_import_historical_snapshot_user( $entry['actor_id'], $options, $archive,
					$key . '.history.' . $history_index . '.actor_id' );
				if ( is_wp_error( $user ) ) { return $user; }
				$entry['actor_id'] = $user;
			}
			unset( $entry, $offer );
			return true;
		case '_pspp_adventure':
			$state =& $value;
			$result = ps_pen_paper_prepare_import_adventure_snapshot( $state['draft'], $record['parent_id'], $records, $id_map, $options, $archive, $key . '.draft' );
			if ( is_wp_error( $result ) ) { return $result; }
			if ( null !== $state['published'] ) {
				$result = ps_pen_paper_prepare_import_adventure_snapshot( $state['published'], $record['parent_id'], $records, $id_map, $options, $archive, $key . '.published' );
				if ( is_wp_error( $result ) ) { return $result; }
			}
			unset( $state );
			return true;
		case '_pspp_adventure_run':
			$adventure = ps_pen_paper_prepare_import_id( $value['adventure_id'], 'pspp_adventure', $records, $id_map, $record['parent_id'] );
			$character = ps_pen_paper_prepare_import_id( $value['character_id'], 'pspp_character', $records, $id_map, $record['parent_id'] );
			$owner = ps_pen_paper_prepare_import_mapped_user( $value['owner_id'], $options );
			if ( is_wp_error( $adventure ) || is_wp_error( $character ) || is_wp_error( $owner ) ) { return ps_pen_paper_prepare_import_error(); }
			$value['adventure_id'] = $adventure; $value['character_id'] = $character; $value['owner_id'] = $owner;
			if ( isset( $value['approval'] ) ) {
				$value['approval']['requester_id'] = $owner;
				if ( $value['approval']['reviewer_id'] ) {
					$reviewer = ps_pen_paper_prepare_import_mapped_user( $value['approval']['reviewer_id'], $options );
					if ( is_wp_error( $reviewer ) ) { return $reviewer; }
					$value['approval']['reviewer_id'] = $reviewer;
				}
			}
			$scene = ps_pen_paper_prepare_import_adventure_snapshot( $value['snapshot'], $record['parent_id'], $records, $id_map, $options, $archive, $key . '.snapshot' );
			if ( is_wp_error( $scene ) ) { return $scene; }
			if ( $value['scene_id'] ) {
				$scene_id = ps_pen_paper_prepare_import_scene( $value['scene_id'], $record['parent_id'], $records, $id_map );
				if ( is_wp_error( $scene_id ) ) { return $scene_id; }
				$value['scene_id'] = $scene_id;
			}
			$result = ps_pen_paper_prepare_import_adventure_history( $value['history'], $owner, $record['parent_id'], $parsed, $options, $id_map );
			if ( is_wp_error( $result ) ) { return $result; }
			return ps_pen_paper_valid_adventure_run( $value ) ? true : ps_pen_paper_prepare_import_error();
		case '_pspp_adventure_group':
			if ( 0 === $value['revision'] ) { return $value === ps_pen_paper_adventure_group_default() ? true : ps_pen_paper_prepare_import_error(); }
			$adventure = ps_pen_paper_prepare_import_id( $value['adventure_id'], 'pspp_adventure', $records, $id_map, $record['parent_id'] );
			if ( is_wp_error( $adventure ) ) { return $adventure; }
			$value['adventure_id'] = $adventure;
			$result = ps_pen_paper_prepare_import_adventure_snapshot( $value['snapshot'], $record['parent_id'], $records, $id_map, $options, $archive, $key . '.snapshot' );
			if ( is_wp_error( $result ) ) { return $result; }
			if ( $value['scene_id'] ) {
				$scene = ps_pen_paper_prepare_import_scene( $value['scene_id'], $record['parent_id'], $records, $id_map );
				if ( is_wp_error( $scene ) ) { return $scene; }
				$value['scene_id'] = $scene;
			}
			$entries =& $value['participants'];
			foreach ( $entries as &$entry ) {
				$character = ps_pen_paper_prepare_import_id( $entry['character_id'], 'pspp_character', $records, $id_map, $record['parent_id'] );
				$owner = ps_pen_paper_prepare_import_mapped_user( $entry['owner_id'], $options );
				if ( is_wp_error( $character ) || is_wp_error( $owner ) ) { return ps_pen_paper_prepare_import_error(); }
				$entry['character_id'] = $character; $entry['owner_id'] = $owner;
			}
			unset( $entry, $entries );
			foreach ( array( 'proposal', 'history' ) as $slot ) {
				if ( null === $value[ $slot ] ) { continue; }
				$entries = 'proposal' === $slot ? array( $value[ $slot ] ) : $value[ $slot ];
				foreach ( $entries as &$entry ) {
					$character = ps_pen_paper_prepare_import_id( $entry['character_id'], 'pspp_character', $records, $id_map, $record['parent_id'] );
					$owner = ps_pen_paper_prepare_import_mapped_user( $entry['owner_id'], $options );
					if ( is_wp_error( $character ) || is_wp_error( $owner ) ) { return ps_pen_paper_prepare_import_error(); }
					$entry['character_id'] = $character; $entry['owner_id'] = $owner;
					if ( $entry['reviewer_id'] ) {
						$reviewer = ps_pen_paper_prepare_import_mapped_user( $entry['reviewer_id'], $options );
						if ( is_wp_error( $reviewer ) ) { return $reviewer; }
						$entry['reviewer_id'] = $reviewer;
					}
					foreach ( array( 'votes', 'electorate' ) as $list ) {
						if ( ! isset( $entry[ $list ] ) ) { continue; }
						foreach ( $entry[ $list ] as &$user ) {
							$mapped = ps_pen_paper_prepare_import_mapped_user( $user, $options );
							if ( is_wp_error( $mapped ) ) { return $mapped; }
							$user = $mapped;
						}
						unset( $user );
					}
					if ( isset( $entry['decision'] ) ) {
						$history = array( $entry['decision'] );
						$result = ps_pen_paper_prepare_import_adventure_history( $history, $owner, $record['parent_id'], $parsed, $options, $id_map );
						if ( is_wp_error( $result ) ) { return $result; }
						$entry['decision'] = $history[0];
					}
				}
				unset( $entry );
				$value[ $slot ] = 'proposal' === $slot ? $entries[0] : $entries;
			}
			return ps_pen_paper_valid_adventure_group( $value ) ? true : ps_pen_paper_prepare_import_error();
		case '_pspp_event':
			if ( 'physics_executed' === $value['kind'] && 16 === ( $value['physics']['version'] ?? null ) ) {
				$archive['warnings'][] = __( 'Die Figurenkennungen im Zielauswahlbeleg bleiben historische Herkunftsangaben.', 'ps-pen-paper' );
			}
			if ( 'play_round' === $value['kind'] ) {
				$archive['references'][] = array( 'kind' => 'historical_play_round', 'snapshots' => array( $value['before'], $value['after'] ) );
				$archive['warnings'][] = __( 'Historische Rundenverknüpfungen bleiben Herkunftsangaben und werden nicht als aktuelle Kampagnen oder Teilnehmer aufgelöst.', 'ps-pen-paper' );
			}
			$policy_documents = array( 'character_policy_saved' => '_pspp_character_policy',
				'member_invitation_saved' => '_pspp_member_invitations', 'universe_members_saved' => '_pspp_universe_members',
				'gear_saved' => '_pspp_gear', 'item_saved' => '_pspp_item', 'equipment_schema' => '_pspp_equipment_schema',
				'play_options' => '_pspp_play_options', 'physics_rules_saved' => '_pspp_physics' );
			if ( isset( $policy_documents[ $value['kind'] ] ) ) {
				foreach ( array( 'before', 'after' ) as $side ) {
					$remapped = ps_pen_paper_prepare_import_remap_value( $policy_documents[ $value['kind'] ], $value[ $side ], $record, $parsed, $options, $id_map, $archive );
					if ( is_wp_error( $remapped ) ) { return $remapped; }
				}
			}
			$recipient = ps_pen_paper_prepare_import_historical_header_user( $value['recipient_id'], $options, $archive,
				$key . '.recipient_id' );
			if ( is_wp_error( $recipient ) ) { return $recipient; }
			$value['recipient_id'] = $recipient;
			if ( in_array( $value['kind'], array( 'table_action_requested', 'table_action_decided' ), true ) ) {
				if ( ! $recipient ) { return ps_pen_paper_prepare_import_error(); }
				if ( 'table_action_requested' === $value['kind'] ) {
					$value['table_action']['user_id'] = $recipient;
					$value['table_action']['epoch'] = 'archived';
					$archive['warnings'][] = __( 'Gesicherte Spielaktionen bleiben als historische Belege erhalten und müssen nach der Wiederherstellung neu eingereicht werden.', 'ps-pen-paper' );
				}
			}
			if ( 'membership_saved' === $value['kind'] ) {
				$member = ps_pen_paper_prepare_import_historical_snapshot_user( $value['member_id'], $options, $archive,
					$key . '.member_id' );
				if ( is_wp_error( $member ) ) { return $member; }
				$value['member_id'] = $member;
			}
			if ( 'character_resource_spent' === $value['kind'] && isset( $value['resource_cost']['shared_base'] ) ) {
				$shared =& $value['resource_cost']['shared_base'];
				$universe = ps_pen_paper_prepare_import_id( $shared['universe_id'], 'pspp_universe', $records, $id_map );
				$base = ps_pen_paper_prepare_import_id( $shared['character_id'], 'pspp_character', $records, $id_map,
					$shared['universe_id'] );
				if ( is_wp_error( $universe ) || is_wp_error( $base ) ) { return ps_pen_paper_prepare_import_error(); }
				$shared['universe_id'] = $universe;
				$shared['character_id'] = $base;
				unset( $shared );
			}
			$object = ps_pen_paper_prepare_import_id( $value['object_id'], null, $records, $id_map );
			if ( is_wp_error( $object ) ) { return $object; }
			$object_source = $records[ $value['object_id'] ] ?? null;
			if ( ! $object_source || ( $record['parent_id'] !== $object_source['id'] && $record['parent_id'] !== $object_source['parent_id'] ) ) {
				return ps_pen_paper_prepare_import_error();
			}
			$value['object_id'] = $object;
			return true;
		case '_pspp_roll':
			$value['recipient_id'] = ps_pen_paper_prepare_import_historical_header_user( $value['recipient_id'], $options, $archive,
				$key . '.recipient_id' );
			if ( is_wp_error( $value['recipient_id'] ) ) { return $value['recipient_id']; }
			if ( is_array( $value['character'] ) ) {
				$source_character = $value['character']['id'];
				if ( ! isset( $records[ $source_character ] ) || 'pspp_character' !== $records[ $source_character ]['type'] ||
					$record['parent_id'] !== $records[ $source_character ]['parent_id'] || ! isset( $id_map[ $source_character ] ) ) {
					return ps_pen_paper_prepare_import_error();
				}
				$value['character']['id'] = $id_map[ $source_character ];
				$owner = ps_pen_paper_prepare_import_historical_snapshot_user( $value['character']['owner_id'], $options, $archive,
					$key . '.character.owner_id' );
				if ( is_wp_error( $owner ) ) { return $owner; }
				$value['character']['owner_id'] = $owner;
				if ( isset( $value['character']['context'] ) && 'shared' === $value['character']['context']['mode'] ) {
					$source_base = $value['character']['context']['source_id'];
					if ( isset( $records[ $source_base ] ) ) {
						if ( 'pspp_character' !== $records[ $source_base ]['type'] ||
							$records[ $source_base ]['parent_id'] !== $parsed['universe_id'] || ! isset( $id_map[ $source_base ] ) ) {
							return ps_pen_paper_prepare_import_error();
						}
						$value['character']['context']['source_id'] = $id_map[ $source_base ];
					} elseif ( 'bind' === $options['universe_mode'] && isset( $options['bases'][ $source_base ], $id_map[ $source_base ] ) &&
						$options['bases'][ $source_base ] === $id_map[ $source_base ] ) {
						$value['character']['context']['source_id'] = $id_map[ $source_base ];
					} else {
						$archive['references'][] = array( 'kind' => 'historical_base', 'path' => $key . '.character.context.source_id', 'source_id' => $source_base );
						$archive['warnings'][] = __( 'Eine historische Basisbogen-ID bleibt ausschließlich als Herkunftsnachweis erhalten; sie wird nicht als aktive Basisverbindung verwendet.', 'ps-pen-paper' );
					}
				}
			}
			return true;
		case '_pspp_wiki':
		case '_pspp_wiki_entry':
		case '_pspp_wiki_owner':
			return true;
	}
	return true;
}

