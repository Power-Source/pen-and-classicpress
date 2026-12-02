<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_handle_universe_physics_action( $operation, $page_id, $scope_id ) {
	$universe = ps_pen_paper_get_universe( $scope_id );
	if ( ! ps_pen_paper_can_manage_universe( $universe ) ||
		( $page_id && ( ! ps_pen_paper_frontend_page( $page_id ) || ! ps_pen_paper_management_view( $page_id ) ) ) ) {
		ps_pen_paper_fail( __( 'Nur die Universumsleitung darf die Universumsphysik bearbeiten.', 'ps-pen-paper' ) );
	}
	check_admin_referer( 'pspp_campaign_' . $scope_id );
	$revision = ps_pen_paper_posted_text( 'universe_revision' );
	$id = ps_pen_paper_posted_text( 'physics_formula_id' );
	$url = ps_pen_paper_universe_url( $scope_id, $page_id, 0, 'physics' );
	if ( 'execute_physics_formula' === $operation ) {
		$result = ps_pen_paper_execute_universe_physics_preview( $scope_id, ps_pen_paper_posted_text( 'physics_preview_token' ) );
		if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
		wp_safe_redirect( add_query_arg( 'pspp_physics_executed', '1', $url ) . '#pspp-universe-physics' ); exit;
	}
	if ( 'save_physics_formula' === $operation ) {
		if ( 'complete' !== ps_pen_paper_posted_text( 'physics_formula_complete' ) ) {
			ps_pen_paper_fail( __( 'Der Formelentwurf wurde nicht vollständig übertragen. Bitte lade die Seite neu und versuche es erneut.', 'ps-pen-paper' ) );
		}
		$input = isset( $_POST['physics_formula'] ) ? wp_unslash( $_POST['physics_formula'] ) : null;
		$formula = ps_pen_paper_universe_physics_prepare_formula( $input );
		$result = is_wp_error( $formula ) ? $formula : ps_pen_paper_save_universe_physics_formula( $scope_id, $id, $formula, $revision );
		if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
		wp_safe_redirect( add_query_arg( 'pspp_physics_saved', '1', $url ) . '#pspp-universe-physics' ); exit;
	}
	$input = isset( $_POST['physics_values'] ) ? wp_unslash( $_POST['physics_values'] ) : array();
	if ( ! is_array( $input ) ) { ps_pen_paper_fail( ps_pen_paper_universe_physics_calculation_error()->get_error_message() ); }
	$participants = array( 'actor' => ps_pen_paper_posted_id( 'physics_actor' ), 'target' => ps_pen_paper_posted_id( 'physics_target' ), 'npc' => ps_pen_paper_posted_id( 'physics_npc' ) );
	$epoch = ps_pen_paper_posted_text( 'pspp_scope_epoch' );
	$preview = ps_pen_paper_create_universe_physics_preview( $scope_id, $revision, $id, $input, $participants, $epoch );
	if ( is_wp_error( $preview ) ) { ps_pen_paper_fail( $preview->get_error_message() ); }
	$token = wp_generate_uuid4();
	if ( ! set_transient( 'pspp_physics_preview_' . $token, $preview, 5 * MINUTE_IN_SECONDS ) ) {
		ps_pen_paper_fail( __( 'Die Vorschau konnte nicht zwischengespeichert werden. Bitte versuche es erneut.', 'ps-pen-paper' ) );
	}
	wp_safe_redirect( add_query_arg( 'pspp_physics_preview', $token, $url ) . '#pspp-universe-physics' ); exit;
}

function ps_pen_paper_handle_campaign_physics_action( $operation, $page_id, $campaign_id ) {
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$link = $campaign ? ps_pen_paper_get_universe_link( $campaign_id ) : null;
	$universe = is_array( $link ) && $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	$scope = ps_pen_paper_physics_scope( $universe, $campaign );
	if ( ! $campaign || is_wp_error( $scope ) || ( $page_id && ( ! ps_pen_paper_frontend_page( $page_id ) || ! ps_pen_paper_management_view( $page_id ) ) ) ) {
		ps_pen_paper_fail( __( 'Für diese Aktion benötigst du die Leitung der Kampagne und des zugeordneten Universums.', 'ps-pen-paper' ) );
	}
	check_admin_referer( 'pspp_campaign_' . $campaign_id );
	$url = $page_id ? ps_pen_paper_game_url( $page_id, $campaign_id ) : add_query_arg( array( 'page' => 'ps-pen-paper', 'campaign_id' => $campaign_id ), admin_url( 'admin.php' ) );
	if ( 'execute_campaign_physics' === $operation ) {
		$token = ps_pen_paper_posted_text( 'physics_preview_token' );
		$preview = wp_is_uuid( $token ) ? get_transient( 'pspp_physics_preview_' . $token ) : false;
		if ( ! is_array( $preview ) || ( $preview['campaign_id'] ?? null ) !== $campaign_id ) { ps_pen_paper_fail( ps_pen_paper_physics_conflict()->get_error_message() ); }
		$result = ps_pen_paper_execute_universe_physics_preview( (int) $universe->ID, $token );
		if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
		wp_safe_redirect( add_query_arg( 'pspp_physics_executed', '1', $url ) . '#pspp-campaign-physics' ); exit;
	}
	$input = isset( $_POST['physics_values'] ) ? wp_unslash( $_POST['physics_values'] ) : array();
	$participants = array( 'actor' => ps_pen_paper_posted_id( 'physics_actor' ), 'target' => ps_pen_paper_posted_id( 'physics_target' ), 'npc' => ps_pen_paper_posted_id( 'physics_npc' ) );
	$preview = ps_pen_paper_create_universe_physics_preview( (int) $universe->ID, ps_pen_paper_posted_text( 'universe_revision' ),
		ps_pen_paper_posted_text( 'physics_formula_id' ), $input, $participants, ps_pen_paper_posted_text( 'physics_universe_epoch' ),
		$campaign_id, ps_pen_paper_posted_text( 'pspp_scope_epoch' ) );
	if ( is_wp_error( $preview ) ) { ps_pen_paper_fail( $preview->get_error_message() ); }
	$token = wp_generate_uuid4();
	if ( ! set_transient( 'pspp_physics_preview_' . $token, $preview, 5 * MINUTE_IN_SECONDS ) ) {
		ps_pen_paper_fail( __( 'Die Vorschau konnte nicht zwischengespeichert werden. Bitte versuche es erneut.', 'ps-pen-paper' ) );
	}
	wp_safe_redirect( add_query_arg( 'pspp_physics_preview', $token, $url ) . '#pspp-campaign-physics' ); exit;
}

function ps_pen_paper_create_universe_physics_preview( $scope_id, $revision, $id, $input, $participants, $epoch, $campaign_id = 0, $campaign_epoch = '' ) {
	if ( ! is_int( $scope_id ) || ! is_string( $revision ) || ! is_string( $id ) || ! is_array( $input ) || ! is_array( $participants ) ||
		! is_string( $epoch ) || ! is_int( $campaign_id ) || $campaign_id < 0 || ! is_string( $campaign_epoch ) ) {
		return ps_pen_paper_universe_physics_calculation_error();
	}
	$scope_ids = array( $scope_id );
	if ( $campaign_id ) { $scope_ids[] = $campaign_id; }
	$scope_ids = array_values( array_unique( $scope_ids ) ); sort( $scope_ids, SORT_NUMERIC );
	$lock_scope = function ( $index ) use ( &$lock_scope, $scope_ids, $scope_id, $revision, $id, $input, $participants, $epoch, $campaign_id, $campaign_epoch ) {
		if ( isset( $scope_ids[ $index ] ) ) {
			return ps_pen_paper_scope_lock( $scope_ids[ $index ], function () use ( &$lock_scope, $index ) { return $lock_scope( $index + 1 ); } );
		}
		$universe = ps_pen_paper_get_universe( $scope_id );
		$campaign = $campaign_id ? ps_pen_paper_get_campaign( $campaign_id ) : null;
		$scope = ps_pen_paper_physics_scope( $universe, $campaign_id ? $campaign : null );
		if ( ( $campaign_id && ! $campaign ) || is_wp_error( $scope ) || ps_pen_paper_scope_epoch( $scope_id ) !== $epoch ||
			( $campaign_id && ps_pen_paper_scope_epoch( $campaign_id ) !== $campaign_epoch ) ) {
			return new WP_Error( 'physics_scope_changed', __( 'Das Universum oder deine Berechtigung wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$document = ps_pen_paper_universe_document( $scope_id );
		if ( is_wp_error( $document ) ) { return $document; }
		if ( (string) $document['revision'] !== $revision || ! isset( $document['physics_formulas'][ $id ] ) ) {
			return new WP_Error( 'physics_conflict', __( 'Der Formelentwurf wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$formula = $document['physics_formulas'][ $id ]; $variables = array();
		foreach ( $formula['terms'] as $index => $term ) {
			if ( 'variable' !== $term['type'] || isset( $variables[ $term['value'] ] ) ) { continue; }
			$value = $input[ $index ] ?? null;
			if ( ! is_string( $value ) || ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) || abs( (int) $value ) > 1000000 ) {
				return new WP_Error( 'physics_invalid_value', __( 'Bitte gib für jede Variable eine ganze Zahl zwischen −1000000 und 1000000 ein.', 'ps-pen-paper' ) );
			}
			$variables[ $term['value'] ] = (int) $value;
		}
		$rules = ps_pen_paper_get_rules( $scope->ID );
		if ( ! is_array( $rules ) || ! isset( $rules['dice'], $rules['fields'] ) || ! is_array( $rules['dice'] ) || ! is_array( $rules['fields'] ) ) {
			return new WP_Error( 'physics_invalid_rules', __( 'Die Würfelvorgaben oder Charakterfelder des Universums sind nicht verfügbar.', 'ps-pen-paper' ) );
		}
		$source_terms = array_values( array_filter( $formula['terms'], static function ( $term ) { return 'used_item' !== $term['type']; } ) );
		$field_values = $source_terms ? ps_pen_paper_universe_physics_resolve_fields( $universe, $source_terms, $participants, $campaign ) : array();
		if ( is_wp_error( $field_values ) ) { return $field_values; }
		foreach ( $formula['terms'] as $index => $term ) {
			if ( 'used_item' !== $term['type'] ) { continue; }
			$key = ps_pen_paper_universe_physics_field_key( $term );
			if ( isset( $field_values[ $key ] ) ) { continue; }
			$value = $input[ $index ] ?? null;
			if ( ! is_string( $value ) || ! preg_match( '/^-?(0|[1-9][0-9]{0,6})$/D', $value ) || abs( (int) $value ) > 1000000 ) {
				return new WP_Error( 'physics_invalid_value', __( 'Bitte gib einen ganzzahligen Beispielwert für die Gegenstandseigenschaft ein.', 'ps-pen-paper' ) );
			}
			$field_values[ $key ] = (int) $value;
		}
		$result = ps_pen_paper_universe_physics_calculate( $formula['terms'], $variables, $rules['dice'], $field_values );
		if ( is_wp_error( $result ) ) { return $result; }
		$effects = ps_pen_paper_universe_physics_preview_effects( $universe, $formula, $participants, $result['total'], $campaign );
		if ( is_wp_error( $effects ) ) { return $effects; }
		$fields = array_column( $rules['fields'], null, 'id' ); $labels = array();
		foreach ( $formula['terms'] as $index => $term ) {
			if ( in_array( $term['type'], array( 'actor_field', 'target_field' ), true ) ) {
				$labels[ $index ] = sprintf( 'actor_field' === $term['type'] ? __( 'Handelnde Figur: %s', 'ps-pen-paper' ) : __( 'Betroffene Figur: %s', 'ps-pen-paper' ), $fields[ $term['value'] ]['label'] );
			} elseif ( in_array( $term['type'], array( 'actor_item', 'target_item' ), true ) ) {
				$labels[ $index ] = sprintf( __( '%1$s · Slot %2$s: %3$s', 'ps-pen-paper' ),
					'actor_item' === $term['type'] ? __( 'Handelnde Figur', 'ps-pen-paper' ) : __( 'Betroffene Figur', 'ps-pen-paper' ), $term['slot'], $term['value'] );
			} elseif ( 'npc_value' === $term['type'] ) {
				$labels[ $index ] = sprintf( __( 'Bestiarium: %s', 'ps-pen-paper' ), $term['value'] );
			} elseif ( 'used_item' === $term['type'] ) {
				$labels[ $index ] = sprintf( __( 'Verwendeter Gegenstand (Beispiel): %s', 'ps-pen-paper' ), $term['value'] );
			}
		}
		$states = array(); $gear_snapshots = array(); $item_sources = array(); $npc_snapshots = array(); $npc_sources = array(); $shared_aliases = array(); $shared_bases = array();
		if ( ! empty( $formula['active'] ) && $effects && $effects['met'] ) {
			$roles = array();
			foreach ( $formula['terms'] as $index => $term ) {
				if ( in_array( $term['type'], array( 'actor_field', 'actor_item' ), true ) ) { $roles['actor'] = true; }
				if ( in_array( $term['type'], array( 'target_field', 'target_item' ), true ) ) { $roles['target'] = true; }
				if ( in_array( $term['type'], array( 'actor_item', 'target_item' ), true ) ) {
					$role = 'actor_item' === $term['type'] ? 'actor' : 'target';
					$gear = ps_pen_paper_gear_state( $participants[ $role ] );
					if ( is_wp_error( $gear ) ) { return $gear; }
					$gear_snapshots[ $participants[ $role ] ] = $gear;
					$instance = $gear['active']['slots'][ $term['slot'] ];
					$item_sources[] = array( 'term_index' => $index, 'instance_id' => $instance, 'name' => $gear['active']['items'][ $instance ]['item']['name'] );
				}
				if ( 'npc_value' === $term['type'] ) {
					$npc_id = $participants['npc'];
					$npc = ps_pen_paper_get_npc( $universe, $npc_id );
					if ( is_wp_error( $npc ) ) { return $npc; }
					$npc_snapshots[ $npc_id ] = $npc;
					$npc_sources[] = array( 'term_index' => $index, 'name' => $npc['npc']['name'], 'revision' => $npc['revision'], 'level' => $npc['npc']['level'] ?? null );
				}
			}
			foreach ( $formula['effects'] as $effect ) { $roles[ $effect['role'] ] = true; }
			foreach ( array_keys( $roles ) as $role ) {
				$character_id = $participants[ $role ] ?? 0;
				if ( ! is_int( $character_id ) || ! ps_pen_paper_get_character( $scope, $character_id ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
				$state = ps_pen_paper_raw_character_state( $character_id );
				if ( is_wp_error( $state ) ) { return $state; }
				if ( ! $state['active'] || null !== $state['pending'] ||
					( array_key_exists( 'context', $state ) && ( ! $campaign_id || ! in_array( $state['context']['mode'] ?? null, array( 'copy', 'shared' ), true ) ) ) ) {
					return new WP_Error( 'physics_character_pending', __( 'Eine beteiligte Figur hat einen offenen Antrag oder einen ungültigen Kampagnenkontext. Es wurde nichts verändert.', 'ps-pen-paper' ) );
				}
				if ( 'shared' === ( $state['context']['mode'] ?? null ) ) {
					$base_id = $state['context']['source_id'];
					if ( isset( $shared_bases[ $base_id ] ) && $shared_bases[ $base_id ]['character_id'] !== $character_id ) {
						return new WP_Error( 'physics_shared_duplicate', __( 'Zwei ausgewählte Kampagnenbögen verwenden denselben Basisbogen. Bitte wähle nur einen davon aus.', 'ps-pen-paper' ) );
					}
					$base = ps_pen_paper_get_character( $universe, $base_id );
					$base_state = $base ? ps_pen_paper_raw_character_state( $base_id ) : null;
					if ( ! $base || is_wp_error( $base_state ) || ! $base_state['active'] || null !== $base_state['pending'] || isset( $base_state['context'] ) ) {
						return new WP_Error( 'physics_character_pending', __( 'Ein gemeinsamer Basisbogen ist nicht verfügbar oder hat einen offenen Antrag. Es wurde nichts verändert.', 'ps-pen-paper' ) );
					}
					$shared_bases[ $base_id ] = array( 'character_id' => $character_id, 'state' => $base_state );
				}
				$states[ $character_id ] = $state;
			}
			if ( ! $campaign_id || $shared_bases ) {
				$shared_aliases = ps_pen_paper_physics_shared_sources( $scope_id, $campaign_id ? array_keys( $shared_bases ) : array_keys( $effects['states'] ) );
				if ( is_wp_error( $shared_aliases ) ) { return $shared_aliases; }
			}
		}
		return array( 'user_id' => get_current_user_id(), 'universe_id' => $scope_id, 'name' => $formula['name'], 'result' => $result,
			'labels' => $labels, 'effects' => $effects, 'formula_id' => $id, 'formula' => $formula, 'revision' => $revision,
			'epoch' => $epoch, 'campaign_id' => $campaign_id, 'campaign_epoch' => $campaign_epoch, 'rules' => $rules, 'participants' => $participants, 'field_values' => $field_values, 'states' => $states, 'gear_snapshots' => $gear_snapshots, 'item_sources' => $item_sources, 'npc_snapshots' => $npc_snapshots, 'npc_sources' => $npc_sources, 'shared_aliases' => $shared_aliases, 'shared_bases' => $shared_bases,
			'expires' => time() + 5 * MINUTE_IN_SECONDS );
	};
	return $lock_scope( 0 );
}

function ps_pen_paper_render_universe_physics_formula_form( $universe, $page_id, $document, $id, $formula ) {
	$rules = ps_pen_paper_get_rules( $universe->ID );
	if ( ! is_array( $rules ) || ! isset( $rules['fields'] ) || ! is_array( $rules['fields'] ) ) {
		echo '<p role="alert">' . esc_html__( 'Die Charakterfelder des Universums sind nicht verfügbar.', 'ps-pen-paper' ) . '</p>';
		return;
	}
	ps_pen_paper_form_start( 'save_physics_formula', 'pspp_campaign_' . $universe->ID, $universe->ID, $page_id );
	echo '<input type="hidden" name="universe_revision" value="' . esc_attr( $document['revision'] ) . '">';
	echo '<input type="hidden" name="physics_formula_id" value="' . esc_attr( $id ) . '">';
	echo '<div data-physics-wizard data-step-error="' . esc_attr__( 'Bitte vervollständige zuerst diesen Schritt.', 'ps-pen-paper' ) . '" data-terms-error="' . esc_attr__( 'Bitte ergänze mindestens einen vollständigen Rechenschritt. Figurenwerte benötigen ein Feld; Ausrüstungswerte benötigen Slot und Eigenschaft.', 'ps-pen-paper' ) . '" data-number-error="' . esc_attr__( 'Gib eine ganze Zahl zwischen −1000000 und 1000000 ein.', 'ps-pen-paper' ) . '" data-dice-error="' . esc_attr__( 'Ungültiger Würfelausdruck oder mehr als 100 Würfel. Beispiel: W20 + 2W6 - 1.', 'ps-pen-paper' ) . '" data-effects-error="' . esc_attr__( 'Für diesen Auslöser, diese Bedingung oder eine aktive Regel ist mindestens eine Wirkung erforderlich.', 'ps-pen-paper' ) . '">';
	echo '<nav class="pspp-physics-steps" aria-label="' . esc_attr__( 'Schritte des Physikeditors', 'ps-pen-paper' ) . '" data-physics-nav hidden>';
	foreach ( array( __( 'Auslöser', 'ps-pen-paper' ), __( 'Berechnung', 'ps-pen-paper' ), __( 'Bedingung', 'ps-pen-paper' ),
		__( 'Wirkungen', 'ps-pen-paper' ), __( 'Freigabe', 'ps-pen-paper' ) ) as $index => $label ) {
		echo '<button type="button" data-physics-step-link="' . esc_attr( $index ) . '">' . esc_html( ( $index + 1 ) . '. ' . $label ) . '</button>';
	}
	echo '</nav><p role="alert" data-physics-error hidden></p><section data-physics-step>';
	echo '<p><label>' . esc_html__( 'Name der Regel', 'ps-pen-paper' ) . ' <input name="physics_formula[name]" maxlength="200" required value="' . esc_attr( $formula['name'] ) . '"></label></p>';
	echo '<h5>' . esc_html__( '1. Wann wird die Regel ausgelöst?', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Hier legt das Universum den Anlass fest. Eine Kampagne oder ein Gegenstand verwendet die Regel erst nach ausdrücklicher Zuordnung; bestehende Spielstände bleiben unverändert.', 'ps-pen-paper' ) . '</p>';
	echo '<p><label>' . esc_html__( 'Auslöser im Universum', 'ps-pen-paper' ) . ' <select name="physics_formula[trigger]">';
	foreach ( array( '' => __( 'Keine neue Auslöservorgabe', 'ps-pen-paper' ), 'item_use' => __( 'Bei Gegenstandsverbrauch', 'ps-pen-paper' ),
		'npc_decision' => __( 'Bei jeder ausgelösten NPC-Reaktion', 'ps-pen-paper' ), 'npc_success' => __( 'Bei erfolgreicher NPC-Reaktion', 'ps-pen-paper' ),
		'npc_failure' => __( 'Bei gescheiterter NPC-Reaktion', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $formula['trigger'] ?? '', $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label></p>';
	echo '<p><label>' . esc_html__( 'Sichtbarkeit von Physikwürfen', 'ps-pen-paper' ) . ' <select name="physics_formula[roll_visibility]">';
	$allowed_visibilities = ps_pen_paper_allowed_roll_visibilities( $rules );
	$default_visibility = in_array( 'gm', $allowed_visibilities, true ) ? 'gm' : ( in_array( 'private', $allowed_visibilities, true ) ? 'private' : 'group' );
	if ( ! isset( $formula['roll_visibility'] ) && ! empty( $formula['name'] ) ) {
		echo '<option value="legacy" selected>' . esc_html__( 'Bisherige Darstellung beibehalten', 'ps-pen-paper' ) . '</option>';
	}
	foreach ( ps_pen_paper_roll_visibility_labels() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $formula['roll_visibility'] ?? ( ! empty( $formula['name'] ) ? 'legacy' : $default_visibility ), $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label></p><p>' . esc_html__( 'Die Einstellung gilt für Würfelergebnisse und Rechenweg. Charakteränderungen bleiben auf den jeweiligen Bögen sichtbar. Die Sichtbarkeit muss im jeweiligen Regelwerk erlaubt sein.', 'ps-pen-paper' ) . '</p>';
	echo '<p>' . esc_html__( 'Ohne Auslöservorgabe bleiben bisherige Gegenstandszuordnungen möglich. NPC-Reaktionen benötigen ausdrücklich einen der NPC-Auslöser. Manuelle Vorschau und Ausführung sind unabhängig davon möglich.', 'ps-pen-paper' ) . '</p>';
	echo '</section><section data-physics-step>';
	echo '<h5>' . esc_html__( '2. Wie wird das Ergebnis berechnet?', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Kombiniere Zahlen, Würfel und freigegebene Werte. Die Schritte werden von oben nach unten addiert, abgezogen oder multipliziert; es gilt keine Punkt-vor-Strich-Regel. „Art“ bestimmt die Quelle; bei einem Figurenwert wählst du ein Charakterfeld, bei Ausrüstung einen Slot und Eigenschaftsnamen, beim Bestiarium den Namen des Zahlenwerts.', 'ps-pen-paper' ) . '</p>';
	echo '<p>' . esc_html__( 'Beispiel: W6 plus Waffenwert minus Schutzwert. Eine Variable ist ein frei einzugebender Testwert; automatische Auslöser unterstützen derzeit keine Variablen oder Werte einer anderen Zielfigur.', 'ps-pen-paper' ) . '</p>';
	echo '<p>' . esc_html__( 'Für einen Gegenstandsauslöser kann eine Eigenschaft des verwendeten Exemplars, etwa „Stufe“, mit einer Zahl multipliziert werden. In der Vorschau ist diese Eigenschaft nur ein Beispielwert.', 'ps-pen-paper' ) . '</p>';
	$terms = $formula['terms'];
	$fields = $rules['fields'];
	$schema = ps_pen_paper_equipment_schema( $universe );
	$slots = is_wp_error( $schema ) ? array() : $schema['slots'];
	if ( is_wp_error( $schema ) ) { echo '<p role="alert">' . esc_html( $schema->get_error_message() ) . '</p>'; }
	$term_types = array( 'constant' => __( 'Zahl', 'ps-pen-paper' ), 'variable' => __( 'Variable', 'ps-pen-paper' ), 'dice' => __( 'Würfel', 'ps-pen-paper' ), 'actor_field' => __( 'Wert der handelnden Figur', 'ps-pen-paper' ), 'target_field' => __( 'Wert der betroffenen Figur', 'ps-pen-paper' ), 'actor_item' => __( 'Ausrüstung der handelnden Figur', 'ps-pen-paper' ), 'target_item' => __( 'Ausrüstung der betroffenen Figur', 'ps-pen-paper' ), 'used_item' => __( 'Eigenschaft des verwendeten Gegenstands', 'ps-pen-paper' ), 'npc_value' => __( 'Zahlenwert aus dem Bestiarium', 'ps-pen-paper' ) );
	$blank_count = $terms ? 1 : 4;
	while ( $blank_count-- > 0 && count( $terms ) < 20 ) { $terms[] = array( 'operator' => 'add', 'type' => 'constant', 'value' => '' ); }
	foreach ( $terms as $index => $term ) {
		$prefix = 'physics_formula[terms][' . $index . ']';
		echo '<fieldset data-physics-term><legend>' . esc_html( sprintf( __( 'Rechenschritt %d', 'ps-pen-paper' ), $index + 1 ) ) . '</legend>';
		echo '<label>' . esc_html__( 'Rechenzeichen', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[operator]' ) . '">';
		foreach ( array( 'add' => __( 'Plus', 'ps-pen-paper' ), 'subtract' => __( 'Minus', 'ps-pen-paper' ), 'multiply' => __( 'Mal', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $term['operator'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Art', 'ps-pen-paper' ) . ' <select data-physics-type name="' . esc_attr( $prefix . '[type]' ) . '">';
		foreach ( $term_types as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $term['type'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$is_field = in_array( $term['type'], array( 'actor_field', 'target_field' ), true );
		echo '</select></label> <label data-physics-value>' . esc_html__( 'Zahl, Variable, Würfel oder Eigenschaftsname', 'ps-pen-paper' ) . ' <input name="' . esc_attr( $prefix . '[value]' ) . '" value="' . esc_attr( $is_field ? '' : $term['value'] ) . '" maxlength="200"></label> ';
		echo '<label data-physics-field>' . esc_html__( 'Charakterfeld', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[reference]' ) . '"><option value="">' . esc_html__( 'Bitte wählen', 'ps-pen-paper' ) . '</option>';
		$found = false;
		foreach ( $fields as $field ) {
			if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ) { continue; }
			if ( $is_field && $field['id'] === $term['value'] ) { $found = true; }
			echo '<option value="' . esc_attr( $field['id'] ) . '"' . selected( $is_field ? $term['value'] : '', $field['id'], false ) . '>' . esc_html( $field['label'] ) . '</option>';
		}
		if ( $is_field && ! $found ) { echo '<option value="' . esc_attr( $term['value'] ) . '" selected>' . esc_html__( 'Nicht mehr verfügbares Feld', 'ps-pen-paper' ) . '</option>'; }
		echo '</select></label> <label data-physics-slot>' . esc_html__( 'Ausrüstungsslot', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[slot]' ) . '"><option value="">' . esc_html__( 'Bitte wählen', 'ps-pen-paper' ) . '</option>';
		$chosen_slot = $term['slot'] ?? '';
		foreach ( $slots as $slot_id => $slot ) {
			echo '<option value="' . esc_attr( $slot_id ) . '"' . selected( $chosen_slot, $slot_id, false ) . '>' . esc_html( $slot['label'] ) . '</option>';
		}
		if ( '' !== $chosen_slot && ! isset( $slots[ $chosen_slot ] ) ) { echo '<option value="' . esc_attr( $chosen_slot ) . '" selected>' . esc_html__( 'Nicht mehr verfügbarer Slot', 'ps-pen-paper' ) . '</option>'; }
		echo '</select></label> <button type="button" data-physics-remove hidden>' . esc_html__( 'Rechenschritt entfernen', 'ps-pen-paper' ) . '</button></fieldset>';
	}
	echo '<label data-physics-add-choice hidden>' . esc_html__( 'Baustein auswählen', 'ps-pen-paper' ) . ' <select data-physics-add-type>';
	foreach ( $term_types as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; }
	echo '</select></label> <button type="button" data-physics-add="term" hidden>' . esc_html__( '+ Rechenschritt hinzufügen', 'ps-pen-paper' ) . '</button>';
	echo '<p>' . esc_html__( 'Leere Rechenschritte werden nicht gespeichert. Es sind höchstens 20 Schritte möglich.', 'ps-pen-paper' ) . '</p>';
	echo '</section><section data-physics-step>';
	$condition = $formula['condition'] ?? array( 'operator' => 'always', 'value' => 0 );
	echo '<h5>' . esc_html__( '3. Wann gelten die Wirkungen?', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( '„Immer“ führt die Wirkungen unabhängig vom Ergebnis aus. „Mindestens“ und „Höchstens“ vergleichen das Ergebnis mit dem Grenzwert. Ist die Bedingung nicht erfüllt, wird keine Wirkung angewendet.', 'ps-pen-paper' ) . '</p>';
	echo '<p><label>' . esc_html__( 'Ergebnisbedingung', 'ps-pen-paper' ) . ' <select name="physics_formula[condition][operator]">';
	foreach ( array( 'always' => __( 'Immer', 'ps-pen-paper' ), 'gte' => __( 'Mindestens', 'ps-pen-paper' ), 'lte' => __( 'Höchstens', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $condition['operator'], $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label> <label>' . esc_html__( 'Grenzwert', 'ps-pen-paper' ) . ' <input type="number" step="1" min="-1000000" max="1000000" name="physics_formula[condition][value]" value="' . esc_attr( $condition['value'] ) . '"></label></p>';
	echo '</section><section data-physics-step>';
	echo '<h5>' . esc_html__( '4. Was verändert sich?', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Wähle die handelnde oder betroffene Figur und das zu ändernde Charakterfeld. Das Rechenzeichen addiert oder subtrahiert das Formelergebnis oder den fest eingetragenen Wert. Ressourcen ändern ihren aktuellen Wert. Die Wirkungen werden in der gezeigten Reihenfolge angewendet und gemeinsam geprüft.', 'ps-pen-paper' ) . '</p>';
	$effects = $formula['effects'] ?? array();
	$blank_count = $effects ? 1 : 3;
	while ( $blank_count-- > 0 && count( $effects ) < 10 ) { $effects[] = array( 'role' => 'target', 'field' => '', 'operator' => 'subtract' ); }
	foreach ( $effects as $index => $effect ) {
		$prefix = 'physics_formula[effects][' . $index . ']';
		echo '<fieldset data-physics-effect><legend>' . esc_html( sprintf( __( 'Wirkung %d', 'ps-pen-paper' ), $index + 1 ) ) . '</legend>';
		echo '<label>' . esc_html__( 'Figur', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[role]' ) . '">';
		foreach ( array( 'actor' => __( 'Handelnde Figur', 'ps-pen-paper' ), 'target' => __( 'Betroffene Figur', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $effect['role'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Charakterfeld', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[field]' ) . '"><option value="">' . esc_html__( 'Keine Wirkung', 'ps-pen-paper' ) . '</option>';
		$found = false;
		foreach ( $fields as $field ) {
			if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ) { continue; }
			if ( $field['id'] === $effect['field'] ) { $found = true; }
			echo '<option value="' . esc_attr( $field['id'] ) . '"' . selected( $effect['field'], $field['id'], false ) . '>' . esc_html( $field['label'] ) . '</option>';
		}
		if ( '' !== $effect['field'] && ! $found ) { echo '<option value="' . esc_attr( $effect['field'] ) . '" selected>' . esc_html__( 'Nicht mehr verfügbares Feld', 'ps-pen-paper' ) . '</option>'; }
		echo '</select></label> <label>' . esc_html__( 'Rechenzeichen', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[operator]' ) . '">';
		foreach ( array( 'add' => __( 'Addieren', 'ps-pen-paper' ), 'subtract' => __( 'Abziehen', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $effect['operator'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Wert', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[source]' ) . '">';
		echo '<option value="result"' . selected( $effect['source'] ?? 'result', 'result', false ) . '>' . esc_html__( 'Formelergebnis', 'ps-pen-paper' ) . '</option>';
		echo '<option value="constant"' . selected( $effect['source'] ?? 'result', 'constant', false ) . '>' . esc_html__( 'Fester Wert', 'ps-pen-paper' ) . '</option></select></label> ';
		echo '<label>' . esc_html__( 'Fester Wert', 'ps-pen-paper' ) . ' <input type="number" step="1" min="-1000000" max="1000000" name="' . esc_attr( $prefix . '[amount]' ) . '" value="' . esc_attr( $effect['amount'] ?? 0 ) . '"></label> <button type="button" data-physics-remove hidden>' . esc_html__( 'Figurenwirkung entfernen', 'ps-pen-paper' ) . '</button></fieldset>';
	}
	echo '<button type="button" data-physics-add="effect" hidden>' . esc_html__( '+ Figurenwirkung hinzufügen', 'ps-pen-paper' ) . '</button>';
	echo '<p>' . esc_html__( 'Eine leere Wirkung wird nicht gespeichert. Automatische Auslöser gelten nur, wenn die aktive Regelfassung ausdrücklich einem Gegenstand oder einer NPC-Reaktion zugeordnet wurde.', 'ps-pen-paper' ) . '</p>';
	echo '</section><section data-physics-step>';
	echo '<h5>' . esc_html__( '5. Regel freigeben', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Ein Entwurf lässt sich testen, aber nicht ausführen oder automatisch zuordnen. Eine aktive Regel kann nach Vorschau bestätigt oder einem passenden Auslöser zugeordnet werden. Speichere zuerst; danach kannst du die gespeicherte Fassung mit Beispielwerten testen.', 'ps-pen-paper' ) . '</p>';
	echo '<p><label>' . esc_html__( 'Status', 'ps-pen-paper' ) . ' <select name="physics_formula[status]">';
	echo '<option value="draft"' . selected( ! empty( $formula['active'] ), false, false ) . '>' . esc_html__( 'Entwurf', 'ps-pen-paper' ) . '</option>';
	echo '<option value="active"' . selected( ! empty( $formula['active'] ), true, false ) . '>' . esc_html__( 'Aktive Regel', 'ps-pen-paper' ) . '</option></select></label></p>';
	echo '</section><div class="pspp-physics-controls" data-physics-controls hidden><button type="button" data-physics-previous>' . esc_html__( 'Zurück', 'ps-pen-paper' ) . '</button><button type="button" data-physics-next>' . esc_html__( 'Weiter', 'ps-pen-paper' ) . '</button></div>';
	echo '<input type="hidden" name="physics_formula_complete" value="complete">';
	echo '<button type="submit" data-physics-save>' . esc_html__( 'Regel speichern', 'ps-pen-paper' ) . '</button></div></form>';
}

function ps_pen_paper_render_universe_physics( $universe, $page_id, $document, $campaign = null ) {
	$scope = $campaign ?: $universe;
	$campaign_id = $campaign ? (int) $campaign->ID : 0;
	echo '<h3>' . esc_html__( 'Universumsphysik', 'ps-pen-paper' ) . '</h3>';
	echo '<p>' . esc_html( $campaign
		? __( 'Aktive Regeln können nach ausdrücklicher Prüfung auf Kampagnenbögen angewendet werden. Bei gemeinsamen Bögen verändern Zahlenwirkungen die Kampagnenauflage; gemeinsame Ressourcen ändern den Basisbogen und können andere Kampagnen betreffen. Für diesen Bereich benötigst du die Leitung von Kampagne und Universum.', 'ps-pen-paper' )
		: __( 'Definiere Auslöser, Berechnung, Ergebnisbedingung und Wirkungen für dein Universum. Aktive Regeln können nach Prüfung manuell ausgeführt oder ausdrücklich Gegenständen und vorbereiteten NPC-Reaktionen zugeordnet werden.', 'ps-pen-paper' ) ) . '</p>';
	if ( isset( $_GET['pspp_physics_saved'] ) && '1' === $_GET['pspp_physics_saved'] ) { echo '<p role="status">' . esc_html__( 'Formelentwurf gespeichert.', 'ps-pen-paper' ) . '</p>'; }
	if ( isset( $_GET['pspp_physics_executed'] ) && '1' === $_GET['pspp_physics_executed'] ) { echo '<p role="status">' . esc_html__( 'Die Regel wurde ausgeführt und protokolliert.', 'ps-pen-paper' ) . '</p>'; }
	if ( isset( $_GET['pspp_physics_preview'] ) ) {
		$token = is_string( $_GET['pspp_physics_preview'] ) ? wp_unslash( $_GET['pspp_physics_preview'] ) : '';
		$preview = wp_is_uuid( $token ) ? get_transient( 'pspp_physics_preview_' . $token ) : false;
		if ( ! is_array( $preview ) || $preview['user_id'] !== get_current_user_id() || $preview['universe_id'] !== (int) $universe->ID ||
			( $preview['campaign_id'] ?? 0 ) !== $campaign_id ) {
			echo '<p role="alert">' . esc_html__( 'Die Vorschau ist nicht verfügbar oder abgelaufen. Bitte berechne sie erneut.', 'ps-pen-paper' ) . '</p>';
		} else {
			echo '<details class="pspp-card" data-pspp-popup data-pspp-popup-auto data-close-label="' . esc_attr__( 'Schließen', 'ps-pen-paper' ) . '" open><summary>' . esc_html( sprintf( __( 'Simulation: %s', 'ps-pen-paper' ), $preview['name'] ) ) . '</summary><div data-pspp-popup-content>';
			echo '<h4>' . esc_html( sprintf( __( 'Simulation: %s', 'ps-pen-paper' ), $preview['name'] ) ) . '</h4>';
			echo '<p>' . esc_html__( 'Dies ist eine Vorschau der gespeicherten Regelfassung. Die Simulation selbst verändert keinen Spielstand. Die einzelnen Schritte und Würfel zeigen, wie das Ergebnis entsteht.', 'ps-pen-paper' ) . '</p><ol>';
			foreach ( $preview['result']['steps'] as $index => $step ) {
				$operator = array( 'add' => '+', 'subtract' => '−', 'multiply' => '×' );
				$label = $operator[ $step['term']['operator'] ] . ' ' . ( $preview['labels'][ $index ] ?? $step['term']['value'] ) . ' = ' . $step['value'];
				if ( $step['roll'] ) {
					$groups = array();
					foreach ( $step['roll']['groups'] as $group ) { $groups[] = 'W' . $group['sides'] . ': ' . implode( ', ', $group['rolls'] ); }
					$label .= ' (' . implode( '; ', $groups ) . ')';
				}
				echo '<li>' . esc_html( $label . ' → ' . $step['total'] ) . '</li>';
			}
			echo '</ol><p><strong>' . esc_html( sprintf( __( 'Ergebnis: %d', 'ps-pen-paper' ), $preview['result']['total'] ) ) . '</strong></p>';
			if ( isset( $preview['effects'] ) ) {
				$effect_message = $campaign ? __( 'Bedingung erfüllt. Vorgeschlagene Änderungen am Kampagnenbogen:', 'ps-pen-paper' ) : __( 'Bedingung erfüllt. Vorgeschlagene Änderungen am Basisstand:', 'ps-pen-paper' );
				echo '<p>' . esc_html( $preview['effects']['met'] ? $effect_message : __( 'Bedingung nicht erfüllt; keine Wirkungen.', 'ps-pen-paper' ) ) . '</p>';
				if ( $preview['effects']['met'] ) {
					echo '<ol>';
					foreach ( $preview['effects']['steps'] as $step ) {
						echo '<li>' . esc_html( sprintf( __( '%1$s – %2$s: %3$d → %4$d', 'ps-pen-paper' ), $step['name'], $step['field'], $step['before'], $step['after'] ) ) . '</li>';
					}
					echo '</ol>';
				}
			}
			$uses_example_item = in_array( 'used_item', array_column( $preview['formula']['terms'], 'type' ), true );
			if ( $uses_example_item ) { echo '<p>' . esc_html__( 'Die Gegenstandseigenschaft ist ein Beispielwert. Eine verbindliche Ausführung erfolgt nur bei Verwendung eines zugeordneten Gegenstands.', 'ps-pen-paper' ) . '</p>'; }
			if ( ! $uses_example_item && ! empty( $preview['formula']['active'] ) && ! empty( $preview['effects']['met'] ) && ! empty( $preview['states'] ) ) {
				echo '<p>' . esc_html( $campaign ? __( 'Die Bestätigung verändert die angezeigten Kampagnenbögen dauerhaft. Gemeinsame Ressourcen wirken auch auf den Basisbogen und verbundene Kampagnen.', 'ps-pen-paper' ) : __( 'Die Bestätigung verändert die angezeigten Basisbögen dauerhaft. Änderungen gelten auch für verbundene gemeinsame Kampagnenbögen, soweit dort keine eigenen Auflagen gelten.', 'ps-pen-paper' ) ) . '</p>';
				if ( ! empty( $preview['shared_aliases'] ) ) {
					echo '<p>' . esc_html( sprintf( _n( '%d gemeinsamer Kampagnenbogen ist verbunden und wird geprüft.', '%d gemeinsame Kampagnenbögen sind verbunden und werden geprüft.', count( $preview['shared_aliases'] ), 'ps-pen-paper' ), count( $preview['shared_aliases'] ) ) ) . '</p>';
				}
				ps_pen_paper_form_start( $campaign ? 'execute_campaign_physics' : 'execute_physics_formula', 'pspp_campaign_' . $scope->ID, $scope->ID, $page_id );
				echo '<input type="hidden" name="physics_preview_token" value="' . esc_attr( $token ) . '">';
				echo '<button type="submit">' . esc_html__( 'Wirkungen verbindlich ausführen', 'ps-pen-paper' ) . '</button></form>';
			}
			echo '</div></details>';
		}
	}
	$characters = null; $npcs = null;
	foreach ( $document['physics_formulas'] ?? array() as $id => $formula ) {
		if ( $campaign && empty( $formula['active'] ) ) { continue; }
		echo '<section class="pspp-card"><details><summary><strong>' . esc_html( $formula['name'] ) . '</strong> · ' . esc_html( ! empty( $formula['active'] ) ? __( 'Aktive Regel', 'ps-pen-paper' ) : __( 'Entwurf', 'ps-pen-paper' ) ) . '</summary><details><summary>' . esc_html__( 'Formel bearbeiten', 'ps-pen-paper' ) . '</summary>';
		if ( ! $campaign ) { ps_pen_paper_render_universe_physics_formula_form( $universe, $page_id, $document, $id, $formula ); }
		else { echo '<p>' . esc_html__( 'Regeln werden im Universum bearbeitet.', 'ps-pen-paper' ) . '</p>'; }
		echo '</details>';
		ps_pen_paper_form_start( $campaign ? 'preview_campaign_physics' : 'preview_physics_formula', 'pspp_campaign_' . $scope->ID, $scope->ID, $page_id );
		echo '<input type="hidden" name="universe_revision" value="' . esc_attr( $document['revision'] ) . '"><input type="hidden" name="physics_formula_id" value="' . esc_attr( $id ) . '">';
		if ( $campaign ) {
			$universe_epoch = ps_pen_paper_scope_epoch( (int) $universe->ID );
			if ( is_wp_error( $universe_epoch ) ) { ps_pen_paper_fail( $universe_epoch->get_error_message() ); }
			echo '<input type="hidden" name="physics_universe_epoch" value="' . esc_attr( $universe_epoch ) . '">';
		}
		$roles = array();
		foreach ( $formula['terms'] as $term ) {
			if ( in_array( $term['type'], array( 'actor_field', 'actor_item' ), true ) ) { $roles['actor'] = __( 'Handelnde Figur', 'ps-pen-paper' ); }
			if ( in_array( $term['type'], array( 'target_field', 'target_item' ), true ) ) { $roles['target'] = __( 'Betroffene Figur', 'ps-pen-paper' ); }
			if ( 'npc_value' === $term['type'] ) { $roles['npc'] = __( 'Bestiariumseintrag', 'ps-pen-paper' ); }
		}
		foreach ( $formula['effects'] ?? array() as $effect ) {
			$roles[ $effect['role'] ] = 'actor' === $effect['role'] ? __( 'Handelnde Figur', 'ps-pen-paper' ) : __( 'Betroffene Figur', 'ps-pen-paper' );
		}
		if ( ( isset( $roles['actor'] ) || isset( $roles['target'] ) ) && null === $characters ) {
			$characters = array();
			foreach ( ps_pen_paper_get_characters( $scope ) as $character ) {
				$state = ps_pen_paper_character_state( $scope, $character, false );
				if ( is_wp_error( $state ) ) { echo '<p role="alert">' . esc_html( $state->get_error_message() ) . '</p>'; continue; }
				if ( null !== $state['active'] && ( ! $campaign || null === $state['pending'] ) ) { $characters[ $character->ID ] = $state['active']['name']; }
			}
		}
		if ( ( isset( $roles['actor'] ) || isset( $roles['target'] ) ) && ! $characters ) { echo '<p role="alert">' . esc_html( $campaign ? __( 'Für diesen Test ist mindestens ein freigegebener Kampagnencharakter ohne offenen Antrag nötig.', 'ps-pen-paper' ) : __( 'Für diesen Test ist mindestens ein freigegebener Universumscharakter nötig.', 'ps-pen-paper' ) ) . '</p>'; }
		if ( isset( $roles['npc'] ) && null === $npcs ) {
			$npcs = ps_pen_paper_npc_records( $universe );
			if ( is_wp_error( $npcs ) ) { echo '<p role="alert">' . esc_html( $npcs->get_error_message() ) . '</p>'; $npcs = array(); }
			else { $npcs = array_filter( $npcs, static function ( $npc ) { return 'template' === $npc['status']; } ); }
		}
		foreach ( $roles as $role => $label ) {
			echo '<label>' . esc_html( $label ) . ' <select required name="physics_' . esc_attr( $role ) . '"><option value="">' . esc_html__( 'Bitte wählen', 'ps-pen-paper' ) . '</option>';
			$options = 'npc' === $role ? array_map( static function ( $npc ) { return $npc['npc']['name']; }, $npcs ) : $characters;
			foreach ( $options as $character_id => $name ) { echo '<option value="' . esc_attr( $character_id ) . '">' . esc_html( $name . ' (#' . $character_id . ')' ) . '</option>'; }
			echo '</select></label> ';
		}
		$seen = array();
		foreach ( $formula['terms'] as $index => $term ) {
			if ( ! in_array( $term['type'], array( 'variable', 'used_item' ), true ) || isset( $seen[ $term['type'] . ':' . $term['value'] ] ) ) { continue; }
			$seen[ $term['type'] . ':' . $term['value'] ] = true;
			$label = 'used_item' === $term['type'] ? sprintf( __( 'Beispielwert Gegenstand: %s', 'ps-pen-paper' ), $term['value'] ) : $term['value'];
			echo '<label>' . esc_html( $label ) . ' <input type="number" step="1" min="-1000000" max="1000000" required name="physics_values[' . esc_attr( $index ) . ']"></label> ';
		}
		echo '<button type="submit">' . esc_html__( 'Simulation mit Beispielwerten öffnen', 'ps-pen-paper' ) . '</button></form></details></section>';
	}
	if ( ! $campaign ) {
		echo '<details class="pspp-fold"><summary>' . esc_html__( 'Neuer Formelentwurf', 'ps-pen-paper' ) . '</summary>';
		ps_pen_paper_render_universe_physics_formula_form( $universe, $page_id, $document, '', array( 'name' => '', 'terms' => array() ) );
		echo '</details>';
	}
}

function ps_pen_paper_render_campaign_physics( $campaign, $page_id = 0 ) {
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	if ( is_wp_error( $link ) ) { echo '<p role="alert">' . esc_html( $link->get_error_message() ) . '</p>'; return; }
	$universe = $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) { return; }
	$scope = ps_pen_paper_physics_scope( $universe, $campaign );
	if ( is_wp_error( $scope ) ) { echo '<p role="alert">' . esc_html( $scope->get_error_message() ) . '</p>'; return; }
	$document = ps_pen_paper_universe_document( (int) $universe->ID );
	if ( is_wp_error( $document ) ) { echo '<p role="alert">' . esc_html( $document->get_error_message() ) . '</p>'; return; }
	ps_pen_paper_render_universe_physics( $universe, $page_id, $document, $campaign );
}

function ps_pen_paper_can_open_campaign_physics( $campaign ) {
	if ( ! ps_pen_paper_can_manage_campaign( $campaign ) ) { return false; }
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	if ( is_wp_error( $link ) || ! $link['universe_id'] ) { return false; }
	return ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $link['universe_id'] ) );
}
