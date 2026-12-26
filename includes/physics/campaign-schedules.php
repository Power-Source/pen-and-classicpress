<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate campaign-local schedules independently of the currently available rules.
 * A removed rule leaves a visible, recoverable error instead of corrupting the document.
 */
function ps_pen_paper_valid_campaign_physics_schedules( $schedules ) {
	if ( ! is_array( $schedules ) || count( $schedules ) > 1000 ) {
		return false;
	}
	foreach ( $schedules as $id => $entry ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_array( $entry ) ||
			! in_array( array_keys( $entry ), array(
				array( 'timing', 'scope', 'owner_id', 'enabled' ),
				array( 'timing', 'scope', 'owner_id', 'enabled', 'selector_id' ),
				array( 'timing', 'scope', 'owner_id', 'enabled', 'selector_id', 'candidate_ids' ),
			), true ) ||
			! in_array( $entry['scope'], array( 'campaign', 'round' ), true ) ||
			! is_int( $entry['owner_id'] ) || $entry['owner_id'] < 1 ||
			! is_bool( $entry['enabled'] ) ||
			( array_key_exists( 'selector_id', $entry ) && ( ! is_string( $entry['selector_id'] ) ||
				! wp_is_uuid( $entry['selector_id'] ) || 0 !== ( $entry['timing']['target'] ?? null ) ||
				empty( $entry['timing']['actor'] ) ) ) ||
			( array_key_exists( 'candidate_ids', $entry ) && ! ps_pen_paper_physics_target_ids_valid(
				$entry['candidate_ids'], $entry['timing']['actor'] ?? 0
			) ) ||
			! ps_pen_paper_valid_physics_schedules( array( $id => $entry['timing'] ), array( $id => true ) ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Save a schedule in the actual game scope, never in the universe template.
 * The existing scope lock and document event serialize edits with execution.
 */
function ps_pen_paper_save_campaign_physics_schedule( $context, $scope, $input ) {
	$campaign = $context['campaign'];
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $round ) ) {
		return $round;
	}
	if ( $scope !== ( $round ? 'round' : 'campaign' ) ||
		! is_string( $input['program_id'] ?? null ) || ! wp_is_uuid( $input['program_id'] ) ||
		! isset( $context['programs'][ $input['program_id'] ], $context['document']['time'] ) ||
		! is_string( $input['revision'] ?? null ) || $input['revision'] !== $context['revision'] ||
		! is_string( $input['epoch'] ?? null ) || $input['epoch'] !== $context['epoch'] ) {
		return ps_pen_paper_physics_conflict();
	}
	$participants = $input['participants'] ?? null;
	$at = $input['at'] ?? null;
	if ( ! array_key_exists( 'at', $input ) || ! is_array( $participants ) ||
		array( 'actor', 'target' ) !== array_keys( $participants ) ||
		! is_int( $participants['actor'] ) || ! is_int( $participants['target'] ) ||
		! is_int( $input['interval'] ?? null ) || ! is_int( $input['count'] ?? null ) ) {
		return ps_pen_paper_universe_time_error();
	}
	$before = ps_pen_paper_scoped_physics( (int) $campaign->ID );
	if ( is_wp_error( $before ) ) {
		return $before;
	}
	$after = $before;
	$id = $input['program_id'];
	if ( null === $at ) {
		unset( $after['schedules'][ $id ] );
	} else {
		$selector_id = $input['selector_id'] ?? '';
		if ( ! is_string( $selector_id ) || ( '' !== $selector_id &&
			( ! wp_is_uuid( $selector_id ) || ! isset( $context['library_programs'][ $selector_id ] ) ||
				! $participants['actor'] || 0 !== $participants['target'] ) ) ) {
			return ps_pen_paper_universe_time_error();
		}
		$candidate_ids = $input['candidate_ids'] ?? array();
		if ( ! is_array( $candidate_ids ) || ( $candidate_ids &&
			( '' === $selector_id || ! ps_pen_paper_physics_target_ids_valid( $candidate_ids, $participants['actor'] ) ) ) ) {
			return ps_pen_paper_universe_time_error();
		}
		if ( $candidate_ids ) {
			$available = ps_pen_paper_physics_target_figures( $campaign, $participants['actor'] );
			if ( is_wp_error( $available ) ) { return $available; }
			if ( array_diff( $candidate_ids, $available ) ) { return ps_pen_paper_physics_conflict(); }
		}
		$timing = array(
			'start'    => $at,
			'interval' => $input['interval'],
			'count'    => $input['count'],
			'next'     => 0,
			'actor'    => $participants['actor'],
			'target'   => $participants['target'],
		);
		$entry = array(
			'timing'   => $timing,
			'scope'    => $scope,
			'owner_id' => get_current_user_id(),
			'enabled'  => true,
		);
		if ( '' !== $selector_id ) {
			$entry['selector_id'] = $selector_id;
			if ( $candidate_ids ) { $entry['candidate_ids'] = $candidate_ids; }
		}
		if ( ! ps_pen_paper_valid_campaign_physics_schedules( array( $id => $entry ) ) ) {
			return ps_pen_paper_universe_time_error();
		}
		foreach ( $participants as $participant ) {
			if ( ! $participant ) {
				continue;
			}
			$post = ps_pen_paper_record_post( $participant );
			if ( $post && 'pspp_npc' === $post->post_type ) {
				$npc = ps_pen_paper_get_npc( $campaign, $participant );
				if ( is_wp_error( $npc ) || 'figure' !== ( $npc['status'] ?? null ) ) {
					return ps_pen_paper_physics_conflict();
				}
			} elseif ( ! ps_pen_paper_get_character( $campaign, $participant ) ) {
				return ps_pen_paper_physics_conflict();
			}
		}
		$current = ps_pen_paper_universe_time_read( $context['document']['time'], time() );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		$entry['timing']['next'] = ps_pen_paper_physics_schedule_next( $timing, $current['tick'] );
		$after['schedules'][ $id ] = $entry;
	}
	if ( empty( $after['schedules'] ) ) {
		unset( $after['schedules'] );
	}
	$after['revision']++;
	$written = ps_pen_paper_save_document_event( (int) $campaign->ID, (int) $campaign->ID,
		'_pspp_physics', $before, $after, array( 'kind' => 'physics_rules_saved', 'visibility' => 'gm',
			'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ) );
	if ( is_wp_error( $written ) ) {
		return $written;
	}
	$current = ps_pen_paper_physics_editor_context( (int) $campaign->ID, $scope );
	if ( is_wp_error( $current ) ) {
		return $current;
	}
	return array( 'revision' => $current['revision'], 'schedule' => $after['schedules'][ $id ]['timing'] ?? null,
		'selector_id' => $after['schedules'][ $id ]['selector_id'] ?? '',
		'candidate_ids' => $after['schedules'][ $id ]['candidate_ids'] ?? array() );
}

function ps_pen_paper_campaign_schedule_error( $id, $error ) {
	return new WP_Error( $error->get_error_code(),
		/* translators: 1: physics rule ID, 2: error message. */
		sprintf( __( 'Zeitplan %1$s: %2$s', 'ps-pen-paper' ), $id, $error->get_error_message() ),
		$error->get_error_data() );
}

/**
 * Execute due entries through the normal physics engine. Each occurrence advances
 * inside the same transaction as its effects and receipt.
 */
function ps_pen_paper_run_campaign_physics_schedules( $campaign_id ) {
	$seconds = (int) ini_get( 'max_execution_time' );
	$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
	$previous_user = get_current_user_id();
	try {
		while ( true ) {
			$campaign = ps_pen_paper_get_campaign( $campaign_id );
			if ( ! $campaign ) {
				return ps_pen_paper_physics_conflict();
			}
			$round = ps_pen_paper_play_round( $campaign_id );
			if ( is_wp_error( $round ) ) {
				return $round;
			}
			if ( $round && 'active' !== $round['status'] ) {
				return true;
			}
			$local = ps_pen_paper_scoped_physics( $campaign_id );
			if ( is_wp_error( $local ) ) {
				return $local;
			}
			if ( empty( $local['schedules'] ) ) {
				return true;
			}
			$link = ps_pen_paper_get_universe_link( $campaign_id );
			if ( is_wp_error( $link ) ) {
				return $link;
			}
			$universe_id = $link['universe_id'];
			$document = ps_pen_paper_universe_document( $universe_id );
			if ( is_wp_error( $document ) || ! isset( $document['time'] ) ) {
				return is_wp_error( $document ) ? $document : ps_pen_paper_universe_time_error();
			}
			$current = ps_pen_paper_universe_time_read( $document['time'], time() );
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			$due = array();
			foreach ( $local['schedules'] as $id => $entry ) {
				if ( ! $entry['enabled'] ) {
					continue;
				}
				$timing = $entry['timing'];
				if ( $timing['next'] < $timing['count'] ) {
					$at = $timing['start'] + $timing['next'] * $timing['interval'];
					if ( $at <= $current['tick'] ) {
						$due[ $id ] = $at;
					}
				}
			}
			if ( ! $due ) {
				return true;
			}
			if ( microtime( true ) >= $deadline ) {
				return new WP_Error( 'physics_schedule_limit', __( 'Nicht alle NPC-Termine konnten ausgeführt werden. Die übrigen Termine bleiben vorgemerkt.', 'ps-pen-paper' ) );
			}
			asort( $due, SORT_NUMERIC );
			$id = key( $due );
			$entry = $local['schedules'][ $id ];
			wp_set_current_user( $entry['owner_id'] );
			$context = ps_pen_paper_physics_editor_context( $campaign_id, $entry['scope'] );
			if ( is_wp_error( $context ) ) {
				return ps_pen_paper_campaign_schedule_error( $id, $context );
			}
			$program = $context['programs'][ $id ] ?? null;
			if ( ! $program ) {
				return ps_pen_paper_campaign_schedule_error( $id, ps_pen_paper_physics_conflict() );
			}
			$participants = array( 'actor' => $entry['timing']['actor'], 'target' => $entry['timing']['target'] );
			$selection = null;
			if ( isset( $entry['selector_id'] ) ) {
				$selection = ps_pen_paper_physics_target_preview( $context, $entry['scope'], $entry['selector_id'],
					$participants['actor'], $due[ $id ], $deadline, null, $entry['candidate_ids'] ?? array() );
				if ( is_wp_error( $selection ) ) {
					return ps_pen_paper_campaign_schedule_error( $id, $selection );
				}
				$participants['target'] = $selection['target'];
				$selection['actor'] = $participants['actor'];
				$selection['rule_id'] = $entry['selector_id'];
			}
			$prepared = ps_pen_paper_prepare_program_character_execution( $universe_id, $context['revision'], $id, $program,
				$participants, $context['epoch'], $deadline, null, $due[ $id ], $campaign_id, $entry['scope'],
				null, null, null, $selection );
			if ( is_wp_error( $prepared ) ) {
				return ps_pen_paper_campaign_schedule_error( $id, $prepared );
			}
			$result = ps_pen_paper_execute_program_character_preview( $universe_id, $prepared['token'], $program,
				$participants, $deadline, $id, null, $campaign_id, $entry['scope'] );
			delete_transient( 'pspp_program_preview_' . $prepared['token'] );
			if ( is_wp_error( $result ) ) {
				return ps_pen_paper_campaign_schedule_error( $id, $result );
			}
		}
	} finally {
		wp_set_current_user( $previous_user );
	}
}
