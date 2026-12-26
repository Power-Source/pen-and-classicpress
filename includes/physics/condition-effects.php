<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Bereitet Zustandswirkungen in Ausführungsreihenfolge vor, ohne Daten zu schreiben.
 *
 * Mehrere Wirkungen auf dieselbe Figur werden gegen einen virtuellen Zustand
 * geplant, damit spätere Wirkungen die früheren bereits berücksichtigen.
 *
 * @param WP_Post $scope Kampagne, Runde oder Universum des Physikablaufs.
 * @param array $participants Figuren-IDs nach Rolle.
 * @param array $sequence Ergebnisse der globalen, ausgewählten und verketteten Regeln.
 * @param array $symbols Aufgelöster Symbolindex.
 * @param bool $automatic Ob die Freigaben für automatische Wirkungen gelten.
 * @return array|WP_Error Geordnete Wirkungspläne oder ein Prüfungsfehler.
 */
function ps_pen_paper_physics_plan_condition_effects( $scope, $participants, $sequence, $symbols, $automatic ) {
	$by_id = array_column( $symbols, null, 'id' );
	$runs = array_column( $sequence['global_runs'], 'result' );
	$runs[] = $sequence['result'];
	$runs = array_merge( $runs, array_column( $sequence['chain_runs'] ?? array(), 'result' ) );
	$plans = array();
	$conditions = array();
	foreach ( $runs as $run ) {
		foreach ( $run['trace'] as $entry ) {
			if ( 'condition_effect' !== $entry['type'] ) {
				continue;
			}
			$symbol = $by_id[ $entry['condition'] ] ?? null;
			$id = $participants[ $entry['role'] ] ?? 0;
			$character = $id ? ps_pen_paper_get_character( $scope, $id ) : null;
			if ( ! $character || ! $symbol || 'condition' !== $symbol['kind'] ||
				! ps_pen_paper_valid_condition_definition( $symbol['definition'] ?? null ) ) {
				return ps_pen_paper_physics_program_step_error( $entry['path'], __( 'Für diese Zustandswirkung fehlen eine passende Figur oder Zustandsvorlage. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			$prepared = ps_pen_paper_prepare_character_condition(
				$scope, $character, $symbol['definition'], $entry['scope'], $entry['operation'], $automatic
			);
			if ( is_wp_error( $prepared ) ) {
				return $prepared;
			}
			$target = (int) $prepared['target']->ID;
			if ( ! isset( $conditions[ $target ] ) ) {
				$conditions[ $target ] = $prepared['before']['conditions'] ?? array();
			}
			$before = $conditions[ $target ];
			if ( 'set' === $entry['operation'] ) {
				$conditions[ $target ][ $entry['condition'] ] = $symbol['definition'];
			} else {
				unset( $conditions[ $target ][ $entry['condition'] ] );
			}
			if ( ! ps_pen_paper_valid_character_conditions( $conditions[ $target ] ) ) {
				return ps_pen_paper_condition_error();
			}
			$plans[] = array(
				'character_id' => (int) $character->ID,
				'target_id'    => $target,
				'definition'   => $symbol['definition'],
				'scope'        => $entry['scope'],
				'operation'    => $entry['operation'],
				'before'       => $before,
				'after'        => $conditions[ $target ],
			);
		}
	}
	return $plans;
}

/**
 * Prüft und schreibt die vorbereiteten Zustandswirkungen unter den vorhandenen
 * Sperren und innerhalb der umschließenden Transaktion.
 *
 * @param WP_Post $scope Kampagne, Runde oder Universum des Physikablaufs.
 * @param array $plans Geordnete Wirkungspläne.
 * @param bool $automatic Ob die Freigaben für automatische Wirkungen gelten.
 * @param string $token Kennung der zugehörigen Physikausführung.
 * @param array $event_ids Geschriebene Ereignis-IDs für die Cache-Bereinigung.
 * @return true|WP_Error Erfolg oder ein Konflikt beziehungsweise Schreibfehler.
 */
function ps_pen_paper_write_physics_conditions_locked( $scope, $plans, $automatic, $token, &$event_ids ) {
	foreach ( $plans as $plan ) {
		$character = ps_pen_paper_get_character( $scope, $plan['character_id'] );
		$prepared = ps_pen_paper_prepare_character_condition(
			$scope, $character, $plan['definition'], $plan['scope'], $plan['operation'], $automatic
		);
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}
		if ( (int) $prepared['target']->ID !== $plan['target_id'] ||
			( $prepared['before']['conditions'] ?? array() ) !== $plan['before'] ||
			( $prepared['after']['conditions'] ?? array() ) !== $plan['after'] ) {
			return ps_pen_paper_physics_conflict();
		}
		$written = ps_pen_paper_write_character_condition(
			$scope, $character, $plan['definition'], $plan['scope'], $plan['operation'], $automatic, null, $token
		);
		if ( is_wp_error( $written ) ) {
			return $written;
		}
		if ( $written ) {
			$event_ids[] = $written;
		}
	}
	return true;
}
