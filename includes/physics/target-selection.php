<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Select the highest numeric priority; a boolean rule can instead admit or
 * exclude candidates. Equal priorities are resolved by the stable record ID.
 *
 * @param array $scores Candidate IDs mapped to the result of a physics rule.
 * @return int|WP_Error Selected candidate ID, or an explicit selection error.
 */
function ps_pen_paper_physics_select_candidate( $scores ) {
	if ( ! is_array( $scores ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Zielauswahl ist ungültig.', 'ps-pen-paper' ) );
	}
	$selected = null;
	$priority = null;
	foreach ( $scores as $id => $score ) {
		if ( ! is_int( $id ) || $id < 1 || ( ! is_int( $score ) && ! is_bool( $score ) ) ) {
			return ps_pen_paper_physics_program_error( __( 'Die Zielregel muss für jedes Ziel eine Zahl oder Ja beziehungsweise Nein ergeben.', 'ps-pen-paper' ) );
		}
		if ( false === $score ) {
			continue;
		}
		$value = true === $score ? 0 : $score;
		if ( null === $selected || $value > $priority || ( $value === $priority && $id < $selected ) ) {
			$selected = $id;
			$priority = $value;
		}
	}
	if ( null === $selected ) {
		return new WP_Error( 'physics_target_unavailable', __( 'Die Zielregel hat kein verfügbares Ziel ausgewählt. Es wurde nichts ausgeführt.', 'ps-pen-paper' ) );
	}
	return $selected;
}

/**
 * Validate a sorted, unique candidate list that does not contain the actor.
 */
function ps_pen_paper_physics_target_ids_valid( $ids, $actor ) {
	if ( ! is_array( $ids ) || ! $ids || array_values( $ids ) !== $ids || count( $ids ) > 1000 ) {
		return false;
	}
	$previous = 0;
	foreach ( $ids as $id ) {
		if ( ! is_int( $id ) || $id <= $previous || $id === $actor ) {
			return false;
		}
		$previous = $id;
	}
	return true;
}

/**
 * Collect available characters and NPC figures in a campaign.
 *
 * @return int[]|WP_Error Sorted figure IDs or an error for an invalid state.
 */
function ps_pen_paper_physics_target_figures( $campaign, $actor ) {
	$ids = array();
	foreach ( ps_pen_paper_get_characters( $campaign ) as $character ) {
		$id = (int) $character->ID;
		$state = ps_pen_paper_raw_character_state( $id );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		if ( $id !== $actor && $state['active'] && null === $state['pending'] ) {
			$ids[] = $id;
		}
	}
	$npcs = ps_pen_paper_npc_records( $campaign );
	if ( is_wp_error( $npcs ) ) {
		return $npcs;
	}
	foreach ( $npcs as $id => $state ) {
		$id = (int) $id;
		if ( $id !== $actor && 'figure' === $state['status'] ) {
			$ids[] = $id;
		}
	}
	sort( $ids, SORT_NUMERIC );
	return $ids;
}

function ps_pen_paper_physics_target_sequence_read_only( $sequence ) {
	if ( ! is_array( $sequence ) || ! is_array( $sequence['global_runs'] ?? null ) ||
		! is_array( $sequence['result'] ?? null ) || ! is_array( $sequence['chain_runs'] ?? array() ) ) {
		return false;
	}
	$runs = array_column( $sequence['global_runs'], 'result' );
	$runs[] = $sequence['result'];
	$runs = array_merge( $runs, array_column( $sequence['chain_runs'] ?? array(), 'result' ) );
	foreach ( $runs as $run ) {
		if ( ! is_array( $run ) || ! is_array( $run['trace'] ?? null ) ) {
			return false;
		}
		foreach ( $run['trace'] as $step ) {
			if ( ! is_array( $step ) || ! is_string( $step['type'] ?? null ) ||
				in_array( $step['type'], array( 'effect', 'group_effect', 'condition_effect', 'message' ), true ) ) {
				return false;
			}
		}
	}
	return true;
}

/**
 * Evaluate a read-only physics rule against every currently available figure.
 * The complete previews can be replayed under the execution locks.
 */
function ps_pen_paper_physics_target_preview( $context, $scope, $rule_id, $actor, $scheduled, $deadline, $replay = null, $candidate_ids = array() ) {
	$program = $context['library_programs'][ $rule_id ] ?? null;
	if ( ! $program || ! is_int( $actor ) || $actor < 1 ) {
		return ps_pen_paper_physics_conflict();
	}
	$candidates = ps_pen_paper_physics_target_figures( $context['campaign'], $actor );
	if ( is_wp_error( $candidates ) ) {
		return $candidates;
	}
	if ( $candidate_ids ) {
		if ( ! ps_pen_paper_physics_target_ids_valid( $candidate_ids, $actor ) || array_diff( $candidate_ids, $candidates ) ) {
			return ps_pen_paper_physics_conflict();
		}
		$candidates = $candidate_ids;
	}
	if ( null !== $replay && ( ! is_array( $replay ) || $candidates !== array_keys( $replay ) ) ) {
		return ps_pen_paper_physics_conflict();
	}
	$scores = array();
	$previews = array();
	$memory_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	foreach ( $candidates as $candidate ) {
		if ( microtime( true ) >= $deadline ) {
			return new WP_Error( 'physics_target_limit', __( 'Die Zielauswahl hat das Zeitlimit erreicht. Es wurde nichts ausgeführt.', 'ps-pen-paper' ) );
		}
		if ( $memory_limit > 0 && memory_get_usage( true ) > $memory_limit * 0.8 ) {
			return new WP_Error( 'physics_target_memory_limit', __( 'Für die Zielauswahl steht nicht genügend Arbeitsspeicher zur Verfügung. Es wurde nichts ausgeführt.', 'ps-pen-paper' ) );
		}
		$previous = $replay[ $candidate ] ?? null;
		$preview = ps_pen_paper_physics_program_character_preview(
			(int) $context['universe']->ID, $context['revision'], $rule_id, $program,
			array( 'actor' => $actor, 'target' => $candidate ), $context['epoch'], $deadline, true,
			null, $previous['sequence'] ?? null, $previous['time_snapshot'] ?? null, $scheduled,
			(int) $context['campaign']->ID, $scope
		);
		if ( is_wp_error( $preview ) ) {
			return new WP_Error(
				$preview->get_error_code(),
				/* translators: 1: candidate record ID, 2: physics error message. */
				sprintf( __( 'Ziel #%1$d: %2$s', 'ps-pen-paper' ), $candidate, $preview->get_error_message() ),
				$preview->get_error_data()
			);
		}
		if ( null !== $replay && $preview !== $previous ) {
			return ps_pen_paper_physics_conflict();
		}
		if ( ! ps_pen_paper_physics_target_sequence_read_only( $preview['sequence'] ) ) {
			return ps_pen_paper_physics_program_error( __( 'Eine Zielregel darf keine Wirkungen oder Nachrichten ausführen.', 'ps-pen-paper' ) );
		}
		$scores[ $candidate ] = $preview['result']['value'];
		$previews[ $candidate ] = $preview;
	}
	$target = ps_pen_paper_physics_select_candidate( $scores );
	return is_wp_error( $target ) ? $target : array( 'target' => $target, 'previews' => $previews );
}

/**
 * Freeze every evaluated rule result alongside the action receipt, so the
 * choice remains verifiable even after the figures or rules have changed.
 */
function ps_pen_paper_physics_target_receipt( $physics, $selection, $execution_id ) {
	$candidates = array();
	$actor_name = null;
	foreach ( $selection['previews'] as $id => $details ) {
		$actor_state = $details['states'][ $selection['actor'] ] ?? null;
		$target_state = $details['states'][ $id ] ?? null;
		$current_actor_name = $actor_state['npc']['name'] ?? $actor_state['active']['name'] ?? null;
		$target_name = $target_state['npc']['name'] ?? $target_state['active']['name'] ?? null;
		if ( ! is_string( $current_actor_name ) || ! is_string( $target_name ) ||
			( null !== $actor_name && $actor_name !== $current_actor_name ) ) {
			return ps_pen_paper_physics_conflict();
		}
		$actor_name = $current_actor_name;
		$receipt = array(
			'version'           => $details['receipt_version'],
			'id'                => $execution_id,
			'program_id'        => $selection['rule_id'],
			'rules'             => $details['rules'],
			'bounds'            => $details['bounds'],
			'result'            => $details['result'],
			'programs'          => $details['programs'],
			'triggers'          => $details['triggers'],
			'sequence'          => $details['sequence'],
			'catalogue_sources' => $details['catalogue_sources'],
			'symbols'           => $details['symbols'],
		);
		if ( isset( $details['time_snapshot'] ) ) {
			$receipt['time_snapshot'] = $details['time_snapshot'];
		}
		$candidates[ $id ] = array(
			'name'    => $target_name,
			'receipt' => ps_pen_paper_physics_context_receipt( $receipt, $details['runtime_context'] ?? null ),
		);
	}
	$physics['selection_base_version'] = $physics['version'];
	$physics['version'] = 16;
	$physics['target_selection'] = array(
		'actor'      => $selection['actor'],
		'actor_name' => $actor_name,
		'target'     => $selection['target'],
		'rule_id'    => $selection['rule_id'],
		'candidates' => $candidates,
	);
	return $physics;
}

function ps_pen_paper_valid_physics_target_receipt( $data, &$resource_error = null ) {
	if ( array( 'selection_base_version', 'target_selection' ) !== array_slice( array_keys( $data ), -2 ) ||
		! in_array( $data['selection_base_version'] ?? null, array( 6, 7, 8, 9, 10, 11, 12, 13, 14, 15 ), true ) ) {
		return false;
	}
	$selection = $data['target_selection'];
	$data['version'] = $data['selection_base_version'];
	unset( $data['selection_base_version'], $data['target_selection'] );
	if ( ! is_array( $selection ) || array( 'actor', 'actor_name', 'target', 'rule_id', 'candidates' ) !== array_keys( $selection ) ||
		! is_int( $selection['actor'] ) || $selection['actor'] < 1 ||
		! is_string( $selection['actor_name'] ) || '' === trim( $selection['actor_name'] ) ||
		! is_int( $selection['target'] ) || $selection['target'] < 1 ||
		! is_string( $selection['rule_id'] ) || ! wp_is_uuid( $selection['rule_id'] ) ||
		! is_array( $selection['candidates'] ) || ! $selection['candidates'] ||
		! ps_pen_paper_valid_program_sequence_receipt( $data, null, $resource_error ) ) {
		return false;
	}
	$scores = array();
	foreach ( $selection['candidates'] as $id => $candidate ) {
		if ( ! is_array( $candidate ) || array( 'name', 'receipt' ) !== array_keys( $candidate ) ||
			! is_string( $candidate['name'] ) || '' === trim( $candidate['name'] ) ) {
			return false;
		}
		$receipt = $candidate['receipt'];
		if ( ! is_int( $id ) || $id < 1 || $id === $selection['actor'] ||
			! is_array( $receipt ) || ( $receipt['id'] ?? null ) !== $data['id'] ||
			( $receipt['program_id'] ?? null ) !== $selection['rule_id'] ||
			( $receipt['rules'] ?? null ) !== $data['rules'] ||
			( $receipt['programs'] ?? null ) !== $data['programs'] ||
			( $receipt['triggers'] ?? null ) !== $data['triggers'] ||
			( $receipt['sequence']['event'] ?? null ) !== ( $data['sequence']['event'] ?? null ) ||
			! ps_pen_paper_physics_target_sequence_read_only( $receipt['sequence'] ?? null ) ||
			! ps_pen_paper_valid_program_sequence_receipt( $receipt, null, $resource_error ) ) {
			return false;
		}
		$scores[ $id ] = $receipt['result']['value'] ?? null;
	}
	return ps_pen_paper_physics_select_candidate( $scores ) === $selection['target'];
}
