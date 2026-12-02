<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_render_outside_choice( $name, $value ) {
	echo '<label>' . esc_html__( 'Außerhalb des Spiels / Community-Profil', 'ps-pen-paper' ) . '<select name="' . esc_attr( $name ) . '">';
	foreach ( array( 'inherit' => __( 'Übergeordnete Regel', 'ps-pen-paper' ), 'allow' => __( 'Erlauben', 'ps-pen-paper' ), 'deny' => __( 'Verbieten (hat Vorrang)', 'ps-pen-paper' ), 'approval' => __( 'Nur mit SL-Freigabe', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '" ' . selected( $value, $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label>';
}

function ps_pen_paper_render_item_action_policy( $scope, $page_id ) {
	if ( ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return; }
	$policy = ps_pen_paper_item_action_policy( $scope );
	if ( is_wp_error( $policy ) ) { echo '<p role="alert">' . esc_html( $policy->get_error_message() ) . '</p>'; return; }
	echo '<details class="pspp-fold"><summary>' . esc_html__( 'Ausrüstung und Verbrauch außerhalb des Spiels', 'ps-pen-paper' ) . '</summary>';
	ps_pen_paper_equipment_form_start( $scope, 'save_item_action_policy', $policy['revision'], $page_id );
	foreach ( array( 'enabled' => __( 'Profilaktionen ausdrücklich erlauben', 'ps-pen-paper' ), 'during_active' => __( 'Profilaktionen auch während einer gestarteten Spielsitzung erlauben', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<label class="pspp-check"><input type="checkbox" name="equipment[' . esc_attr( $key ) . ']" value="yes" ' . checked( $policy[ $key ], true, false ) . '>' . esc_html( $label ) . '</label>';
	}
	foreach ( array( 'equip' => __( 'Ausrüstung wechseln', 'ps-pen-paper' ), 'use' => __( 'Gegenstände verbrauchen (auch Heilung / Ressourcen)', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<label>' . esc_html( $label ) . '<select name="equipment[' . esc_attr( $key ) . ']">';
		foreach ( array( 'allow' => __( 'Sofort erlauben', 'ps-pen-paper' ), 'deny' => __( 'Verbieten', 'ps-pen-paper' ), 'approval' => __( 'SL-Freigabe', 'ps-pen-paper' ) ) as $value => $title ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $policy[ $key ], $value, false ) . '>' . esc_html( $title ) . '</option>';
		}
		echo '</select></label>';
	}
	echo '<p>' . esc_html__( 'Verbote der Kampagne, eines Slots oder Gegenstands haben Vorrang. Im Profil werden nur Proben mit Ergebnisbereichen gewürfelt; einfache Proben und Aussetzen einer Spielrunde entfallen. Ohne ausdrückliche Erlaubnis sind Profilaktionen gesperrt.', 'ps-pen-paper' ) . '</p><button>' . esc_html__( 'Profilregeln speichern', 'ps-pen-paper' ) . '</button></form></details>';
}

function ps_pen_paper_render_item_outcome_row( $index, $outcome, $fields ) {
	$prefix = 'equipment[use][outcomes][' . $index . ']';
	echo '<fieldset data-item-outcome><legend>' . esc_html__( 'Ergebnisbereich', 'ps-pen-paper' ) . '</legend>';
	foreach ( array( 'min' => __( 'Von (einschließlich)', 'ps-pen-paper' ), 'max' => __( 'Bis (einschließlich)', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<label>' . esc_html( $label ) . '<input type="number" min="-3000000" max="3000000" name="' . esc_attr( $prefix . '[' . $key . ']' ) . '" value="' . esc_attr( $outcome[ $key ] ?? '' ) . '"></label>';
	}
	echo '<label>' . esc_html__( 'Ergebnisname', 'ps-pen-paper' ) . '<input maxlength="200" name="' . esc_attr( $prefix . '[label]' ) . '" value="' . esc_attr( $outcome['label'] ?? '' ) . '"></label>';
	echo '<label>' . esc_html__( 'Gegenstand bei diesem Ergebnis', 'ps-pen-paper' ) . '<select name="' . esc_attr( $prefix . '[consume]' ) . '"><option value="yes" ' . selected( $outcome['consume'] ?? true, true, false ) . '>' . esc_html__( 'Verbrauchen', 'ps-pen-paper' ) . '</option><option value="no" ' . selected( $outcome['consume'] ?? true, false, false ) . '>' . esc_html__( 'Erhalten und erneut verwendbar', 'ps-pen-paper' ) . '</option></select></label>';
	echo '<label>' . esc_html__( 'Wirkungsdauer', 'ps-pen-paper' ) . '<select name="' . esc_attr( $prefix . '[temporary]' ) . '"><option value="permanent" ' . selected( $outcome['temporary'] ?? false, false, false ) . '>' . esc_html__( 'Dauerhaft', 'ps-pen-paper' ) . '</option><option value="temporary" ' . selected( $outcome['temporary'] ?? false, true, false ) . '>' . esc_html__( 'Temporär', 'ps-pen-paper' ) . '</option></select></label>';
	echo '<label>' . esc_html__( 'Spielrunden (0 = SL beendet)', 'ps-pen-paper' ) . '<input type="number" min="0" max="1000" name="' . esc_attr( $prefix . '[rounds]' ) . '" value="' . esc_attr( $outcome['rounds'] ?? 0 ) . '"></label>';
	foreach ( $fields as $id => $field ) {
		echo '<label>' . esc_html( $field['label'] . ( 'resource' === $field['type'] ? ' (aktueller Ressourcenwert)' : '' ) ) . '<input type="number" min="-1000000" max="1000000" name="' . esc_attr( $prefix . '[effects][' . $id . ']' ) . '" value="' . esc_attr( $outcome['effects'][ $id ] ?? 0 ) . '"></label>';
	}
	echo '<label>' . esc_html__( 'Erzähltexte: eine Variante pro Zeile', 'ps-pen-paper' ) . '<textarea rows="3" name="' . esc_attr( $prefix . '[texts]' ) . '">' . esc_textarea( implode( "\n", $outcome['texts'] ?? array() ) ) . '</textarea></label>';
	echo '<button type="button" data-item-outcome-remove hidden>' . esc_html__( 'Ergebnisbereich entfernen', 'ps-pen-paper' ) . '</button></fieldset>';
}

function ps_pen_paper_render_item_use_rule_form( $scope, $item ) {
	$rule = $item['use_rule'] ?? array( 'condition' => 'equipment', 'expression' => '', 'attribute' => '', 'threshold' => 0, 'failure' => 'keep', 'effects' => array(), 'temporary' => false, 'rounds' => 0 );
	$rules = ps_pen_paper_get_rules( $scope->ID );
	$fields = ps_pen_paper_item_use_effect_fields( $rules );
	$test_fields = ps_pen_paper_item_effect_fields( $rules );
	echo '<fieldset><legend>' . esc_html__( 'Ausrüstung oder konfigurierbarer Verbrauch', 'ps-pen-paper' ) . '</legend>';
	if ( isset( $rule['experience_field'] ) && $rule['experience_field'] !== ( $rules['progression']['experience_field'] ?? null ) ) {
		echo '<input type="hidden" name="equipment[use][original_experience_field]" value="' . esc_attr( $rule['experience_field'] ) . '">';
		echo '<p role="alert">' . esc_html__( 'Die gespeicherte Erfahrungswirkung passt nicht mehr zum Fortschrittssystem. Stelle das ursprüngliche Erfahrungsfeld wieder her oder wähle ausdrücklich Ausrüstung ohne Verbrauch.', 'ps-pen-paper' ) . '</p>';
	}
	echo '<label>' . esc_html__( 'Voraussetzung im Spiel', 'ps-pen-paper' ) . '<select name="equipment[use][condition]">';
	foreach ( array( 'equipment' => __( 'Slotgebundene Ausrüstung (kein Verbrauch)', 'ps-pen-paper' ), 'immediate' => __( 'Sofort verbrauchen', 'ps-pen-paper' ), 'approval' => __( 'Erst nach SL-Freigabe', 'ps-pen-paper' ), 'test' => __( 'Probe: Summe ≥ ausdrücklicher Zielwert', 'ps-pen-paper' ), 'round' => __( 'Eine echte Spielrunde aussetzen', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '" ' . selected( $rule['condition'], $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label><label>' . esc_html__( 'Würfelausdruck für Probe (optional, z. B. W6)', 'ps-pen-paper' ) . '<input name="equipment[use][expression]" maxlength="200" value="' . esc_attr( $rule['expression'] ) . '"></label><label>' . esc_html__( 'Additiver Attributwert für Probe (optional)', 'ps-pen-paper' ) . '<select name="equipment[use][attribute]"><option value="">' . esc_html__( 'Ohne Attribut', 'ps-pen-paper' ) . '</option>';
	foreach ( $test_fields as $id => $field ) {
		if ( 'resource' !== $field['type'] ) { echo '<option value="' . esc_attr( $id ) . '" ' . selected( $rule['attribute'], $id, false ) . '>' . esc_html( $field['label'] ) . '</option>'; }
	}
	echo '</select></label><label>' . esc_html__( 'Zielwert (Probe besteht ab diesem Wert)', 'ps-pen-paper' ) . '<input type="number" name="equipment[use][threshold]" min="-1000000" max="1000000" value="' . esc_attr( $rule['threshold'] ) . '"></label><label>' . esc_html__( 'Fehlgeschlagene Probe', 'ps-pen-paper' ) . '<select name="equipment[use][failure]">';
	foreach ( array( 'keep' => __( 'Kein Verbrauch, keine Wirkung', 'ps-pen-paper' ), 'consume' => __( 'Verbrauchen, aber keine Wirkung', 'ps-pen-paper' ) ) as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '" ' . selected( $rule['failure'], $key, false ) . '>' . esc_html( $label ) . '</option>'; }
	echo '</select></label><label>' . esc_html__( 'Wirkungsdauer', 'ps-pen-paper' ) . '<select name="equipment[use][temporary]"><option value="permanent" ' . selected( $rule['temporary'], false, false ) . '>' . esc_html__( 'Dauerhafte native Werteänderung', 'ps-pen-paper' ) . '</option><option value="temporary" ' . selected( $rule['temporary'], true, false ) . '>' . esc_html__( 'Temporärer additiver Effekt (SL beendet)', 'ps-pen-paper' ) . '</option></select></label><label>' . esc_html__( 'Zusätzliche automatische Dauer in Spielrunden (0 = nur SL-Ende)', 'ps-pen-paper' ) . '<input type="number" name="equipment[use][rounds]" min="0" max="1000" value="' . esc_attr( $rule['rounds'] ) . '"></label>';
	if ( ps_pen_paper_can_manage_universe( $scope ) ) {
		$document = ps_pen_paper_universe_document( (int) $scope->ID );
		if ( is_wp_error( $document ) ) { echo '<p role="alert">' . esc_html( $document->get_error_message() ) . '</p>'; }
		else {
			echo '<label>' . esc_html__( 'Universumsphysik bei Verbrauch', 'ps-pen-paper' ) . '<select name="equipment[use][physics_formula]"><option value="">' . esc_html__( 'Keine Physikregel', 'ps-pen-paper' ) . '</option>';
			if ( isset( $rule['physics'] ) ) {
				echo '<option value="keep" selected>' . esc_html( sprintf( __( 'Gespeicherte Fassung beibehalten: %s', 'ps-pen-paper' ), $rule['physics']['formula']['name'] ) ) . '</option>';
			}
			foreach ( $document['physics_formulas'] ?? array() as $id => $formula ) {
				if ( ps_pen_paper_valid_item_physics( array( 'formula_id' => $id, 'formula' => $formula ) ) ) {
					echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $formula['name'] ) . '</option>';
				}
			}
			echo '</select></label><p>' . esc_html__( 'Nur aktive Regeln für die handelnde Figur und ihre Ausrüstung. Eine Fassung wird im Gegenstand gespeichert; bereits ausgegebene Exemplare bleiben unverändert. Einfache Wirkungen und Ergebnisbereiche müssen leer und die Dauer dauerhaft sein.', 'ps-pen-paper' ) . '</p>';
		}
	}
	foreach ( $fields as $id => $field ) {
		echo '<label>' . esc_html( $field['label'] . ( 'resource' === $field['type'] ? ' (aktueller Ressourcenwert)' : '' ) ) . '<input type="number" name="equipment[use][effects][' . esc_attr( $id ) . ']" min="-1000000" max="1000000" step="1" value="' . esc_attr( $rule['effects'][ $id ] ?? 0 ) . '"></label>';
	}
	if ( ! empty( $rules['progression'] ) ) {
		echo '<p>' . esc_html__( 'Erfahrung kann bei einer dauerhaften Wirkung hinzugefügt oder abgezogen werden. Die Stufe wird daraus berechnet. Für gemeinsame Universumsbögen ist diese Gegenstandswirkung derzeit nicht verfügbar.', 'ps-pen-paper' ) . '</p>';
	}
	echo '<details class="pspp-fold" data-item-outcomes><summary>' . esc_html__( 'Ergebnisbereiche und Erzähltexte', 'ps-pen-paper' ) . '</summary>';
	echo '<label>' . esc_html__( 'Probenauswertung', 'ps-pen-paper' ) . '<select name="equipment[use][outcome_mode]"><option value="simple">' . esc_html__( 'Einfacher Zielwert', 'ps-pen-paper' ) . '</option><option value="ranges" ' . selected( isset( $rule['outcomes'] ), true, false ) . '>' . esc_html__( 'Eigene Ergebnisbereiche', 'ps-pen-paper' ) . '</option></select></label>';
	echo '<p>' . esc_html__( 'Für eine Probe bis zu 20 lückenlose, nicht überlappende Bereiche für alle möglichen Summen anlegen. Wirkung und Verbrauch gelten je Ergebnis; Zielwert und einfache Wirkung oben gelten dann nicht. Eine Textvariante wird zufällig gewählt und gespeichert.', 'ps-pen-paper' ) . '</p><div data-item-outcome-rows>';
	$outcomes = $rule['outcomes'] ?? array();
	while ( count( $outcomes ) < 3 ) { $outcomes[] = array(); }
	foreach ( $outcomes as $index => $outcome ) { ps_pen_paper_render_item_outcome_row( $index, $outcome, $fields ); }
	echo '</div><template data-item-outcome-template>';
	ps_pen_paper_render_item_outcome_row( '__INDEX__', array(), $fields );
	echo '</template><button type="button" data-item-outcome-add hidden>' . esc_html__( 'Ergebnisbereich hinzufügen', 'ps-pen-paper' ) . '</button></details>';
	echo '<p>' . esc_html__( 'Nur native Zahlen, Attribute und aktuelle Ressourcenwerte; keine Skripte. Feldgrenzen, Maximum und Fortschrittsregeln gelten unverändert. Bei der einfachen Probe ist nur ein Versuch pro Exemplar erlaubt. Bei Ergebnisbereichen bleiben nicht verbrauchte Gegenstände erneut verwendbar.', 'ps-pen-paper' ) . '</p></fieldset>';
}

function ps_pen_paper_render_item_use_summary( $campaign, $rule, $context = 'game', $permission = 'allow', $owner_id = 0 ) {
	$labels = array( 'immediate' => __( 'Sofort', 'ps-pen-paper' ), 'approval' => __( 'SL-Freigabe', 'ps-pen-paper' ), 'test' => __( 'Probe', 'ps-pen-paper' ), 'round' => __( 'Eine Spielrunde aussetzen', 'ps-pen-paper' ) );
	$fields = ps_pen_paper_item_use_effect_fields( ps_pen_paper_get_rules( $campaign->ID ) );
	$condition = 'profile' === $context ? ( 'approval' === $permission ? 'approval' : 'immediate' ) : $rule['condition'];
	echo '<p>' . esc_html( __( 'Voraussetzung:', 'ps-pen-paper' ) . ' ' . $labels[ $condition ] ) . '</p>';
	if ( isset( $rule['physics'] ) ) {
		echo '<p>' . esc_html( sprintf( __( 'Universumsphysik: %s. Bei erfolgreicher Verwendung wird die gespeicherte Regel ausgeführt; Würfel und Wirkungen werden protokolliert.', 'ps-pen-paper' ), $rule['physics']['formula']['name'] ) ) . '</p>';
		$formula = $rule['physics']['formula'];
		$details_visible = ps_pen_paper_physics_details_visible( $campaign, $formula, $owner_id );
		if ( $details_visible ) {
			echo '<ul>';
			foreach ( $formula['terms'] as $term ) {
				$value = 'actor_field' === $term['type'] ? ( $fields[ $term['value'] ]['label'] ?? $term['value'] ) : $term['value'];
				if ( isset( $term['slot'] ) ) { $value = $term['slot'] . ' · ' . $value; }
				$operators = array( 'add' => '+ ', 'subtract' => '− ', 'multiply' => '× ', 'divide' => '÷ ' );
				echo '<li>' . esc_html( $operators[ $term['operator'] ] . $value ) . '</li>';
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'Der Rechenweg ist verborgen.', 'ps-pen-paper' ) . '</p>';
		}
		echo '<ul>';
		foreach ( $formula['effects'] as $effect ) {
			$amount = isset( $effect['amount'] ) ? (string) $effect['amount'] : __( 'Formelergebnis', 'ps-pen-paper' );
			$plus = in_array( $effect['operator'], array( 'add', 'percent_add' ), true );
			$percent = isset( $effect['basis'] ) ? ( ' · % ' . ( 'current' === $effect['basis'] ? __( 'des aktuellen Werts', 'ps-pen-paper' ) : __( 'des Maximalwerts', 'ps-pen-paper' ) ) ) : '';
			echo '<li>' . esc_html( ( $fields[ $effect['field'] ]['label'] ?? $effect['field'] ) . ': ' . ( $plus ? '+ ' : '− ' ) . $amount . $percent ) . '</li>';
		}
		echo '</ul>';
		if ( $details_visible && 'always' !== $formula['condition']['operator'] ) {
			echo '<p>' . esc_html( __( 'Wirkung nur bei Ergebnis', 'ps-pen-paper' ) . ' ' . ( 'gte' === $formula['condition']['operator'] ? '≥' : '≤' ) . ' ' . $formula['condition']['value'] ) . '</p>';
		}
	}
	if ( isset( $rule['outcomes'] ) ) {
		echo '<p>' . esc_html( __( 'Probe:', 'ps-pen-paper' ) . ' ' . ( $rule['expression'] ?: '0' ) . ' + ' . ( $rule['attribute'] ? ( $fields[ $rule['attribute'] ]['label'] ?? $rule['attribute'] ) : '0' ) ) . '</p><ul>';
		foreach ( $rule['outcomes'] as $outcome ) {
			echo '<li>' . esc_html( $outcome['min'] . '–' . $outcome['max'] . ' · ' . $outcome['label'] . ' · ' . ( $outcome['consume'] ? __( 'Verbrauch', 'ps-pen-paper' ) : __( 'Bleibt erhalten', 'ps-pen-paper' ) ) );
			echo '<ul>';
			foreach ( $outcome['effects'] as $id => $delta ) { echo '<li>' . esc_html( ( $fields[ $id ]['label'] ?? $id ) . ': ' . ( $delta > 0 ? '+' : '' ) . $delta ) . '</li>'; }
			echo '</ul>' . esc_html( $outcome['temporary'] ? __( 'Temporär', 'ps-pen-paper' ) . ( $outcome['rounds'] ? ' · ' . $outcome['rounds'] . ' ' . __( 'Spielrunden', 'ps-pen-paper' ) : '' ) : __( 'Dauerhaft', 'ps-pen-paper' ) ) . '</li>';
		}
		echo '</ul><p>' . esc_html__( 'Die Probe wird auch bei erlaubter Profilverwendung ausgeführt. Werte außerhalb erlaubter Grenzen verhindern den gesamten Vorgang.', 'ps-pen-paper' ) . '</p>';
		return;
	}
	if ( 'test' === $condition ) { echo '<p>' . esc_html( ( $rule['expression'] ?: '0' ) . ' + ' . ( $rule['attribute'] ? ( $fields[ $rule['attribute'] ]['label'] ?? $rule['attribute'] ) : '0' ) . ' ≥ ' . $rule['threshold'] . ' · ' . ( 'keep' === $rule['failure'] ? __( 'Bei Fehlschlag: kein Verbrauch / keine Wirkung.', 'ps-pen-paper' ) : __( 'Bei Fehlschlag: Verbrauch / keine Wirkung.', 'ps-pen-paper' ) ) ) . '</p>'; }
	echo '<ul>';
	foreach ( $rule['effects'] as $id => $delta ) { echo '<li>' . esc_html( ( $fields[ $id ]['label'] ?? $id ) . ': ' . ( $delta > 0 ? '+' : '' ) . $delta ) . '</li>'; }
	echo '</ul><p>' . esc_html( $rule['temporary'] ? __( 'Temporär; SL beendet ausdrücklich.', 'ps-pen-paper' ) . ( 'pspp_campaign' === $campaign->post_type && $rule['rounds'] ? ' ' . $rule['rounds'] . ' ' . __( 'Spielrunden.', 'ps-pen-paper' ) : '' ) : __( 'Dauerhafte Werteänderung.', 'ps-pen-paper' ) ) . '</p><p>' . esc_html__( 'Bei Erfolg wird genau dieses Exemplar verbraucht. Werte außerhalb erlaubter Grenzen verhindern den gesamten Vorgang. Effekte enden additiv, ohne spätere Änderungen zurückzusetzen; ein unzulässiges Ende blockiert die Aktion bis zur SL-Korrektur.', 'ps-pen-paper' ) . '</p>';
	if ( 'pspp_universe' === $campaign->post_type ) { echo '<p>' . esc_html__( 'Basisinventar ist unabhängig von Kampagnenausrüstung. Temporäre Basiseffekte enden ausdrücklich durch die Universumsleitung; Spielrundendauer gilt nur für Kampagnenexemplare.', 'ps-pen-paper' ) . '</p>'; }
}

function ps_pen_paper_item_use_form_start( $campaign, $character, $operation, $gear, $page_id, $uuid ) {
	$state = ps_pen_paper_character_state( $campaign, $character, false );
	$round = ps_pen_paper_game_round( $campaign->ID );
	$policy = ps_pen_paper_item_action_policy( $campaign );
	if ( is_wp_error( $state ) || is_wp_error( $round ) || is_wp_error( $policy ) ) { echo '<p role="alert">' . esc_html__( 'Der aktuelle Charakter- oder Regelstand ist nicht verfügbar.', 'ps-pen-paper' ) . '</p>'; return false; }
	ps_pen_paper_equipment_form_start( $campaign, $operation, $gear['revision'], $page_id, $character->ID );
	echo '<input type="hidden" name="equipment[instance_id]" value="' . esc_attr( $uuid ) . '"><input type="hidden" name="equipment[character_revision]" value="' . esc_attr( ps_pen_paper_item_use_character_revision( $state ) ) . '"><input type="hidden" name="equipment[rules_revision]" value="' . esc_attr( ps_pen_paper_get_rules( $campaign->ID )['revision'] ) . '">';
	echo '<input type="hidden" name="equipment[round_revision]" value="' . esc_attr( $round['revision'] ) . '"><input type="hidden" name="equipment[policy_revision]" value="' . esc_attr( $policy['revision'] ) . '">';
	return true;
}

function ps_pen_paper_render_item_use_actions( $campaign, $character, $uuid, $gear, $page_id, $context = 'game' ) {
	$item = $gear['active']['items'][ $uuid ]['item'];
	if ( ! isset( $item['use_rule'] ) ) { return; }
	$uses = $gear['uses'] ?? ps_pen_paper_empty_item_uses();
	$request = $uses['pending'][ $uuid ] ?? null;
	$action_context = $request ? $request['context'] : $context;
	$permission = ps_pen_paper_item_action_permission( $campaign, $action_context, 'use', array( $item ), (int) $character->ID );
	ps_pen_paper_render_item_use_summary( $campaign, $item['use_rule'], $action_context, is_wp_error( $permission ) ? 'approval' : $permission, (int) $character->post_author );
	if ( is_wp_error( $permission ) ) {
		echo '<p>' . esc_html( $permission->get_error_message() ) . '</p>';
		if ( 'profile' === $context || ! ps_pen_paper_management_view( $page_id ) || ! $request || 'approval' !== $request['condition'] || ! ps_pen_paper_can_manage_character_scope( $campaign ) ) { return; }
		if ( ps_pen_paper_item_use_form_start( $campaign, $character, 'review_item_use', $gear, $page_id, $uuid ) ) { echo '<button name="equipment[decision]" value="reject">' . esc_html__( 'Gesperrten Verbrauchsantrag ablehnen', 'ps-pen-paper' ) . '</button></form>'; }
		return;
	}
	if ( isset( $uses['receipts'][ $uuid ] ) ) { echo '<p>' . esc_html__( 'Dieser Versuch ist abgeschlossen und kann nicht wiederholt werden.', 'ps-pen-paper' ) . '</p>'; return; }
	if ( $request ) {
		echo '<p>' . esc_html__( 'Verbrauch beantragt; bisher keine Wirkung und kein Verbrauch.', 'ps-pen-paper' ) . '</p>';
		if ( 'approval' === $request['condition'] ) {
			if ( 'profile' !== $context && ps_pen_paper_management_view( $page_id ) && ps_pen_paper_can_manage_character_scope( $campaign ) && ps_pen_paper_item_use_form_start( $campaign, $character, 'review_item_use', $gear, $page_id, $uuid ) ) {
				echo '<button name="equipment[decision]" value="approve">' . esc_html__( 'Verbrauch und Wirkung freigeben', 'ps-pen-paper' ) . '</button><button name="equipment[decision]" value="reject">' . esc_html__( 'Ablehnen (Versuch beenden)', 'ps-pen-paper' ) . '</button></form>';
			}
			return;
		}
		if ( $request['context'] !== $context ) { return; }
		$round = ps_pen_paper_game_round( $campaign->ID );
		if ( is_wp_error( $round ) || ! $round['active'] || $round['round'] <= $request['round'] ) { return; }
	}
	if ( ps_pen_paper_item_use_form_start( $campaign, $character, 'use_item', $gear, $page_id, $uuid ) ) {
		echo '<button>' . esc_html__( 'Gezeigte Folgen bestätigen / Gegenstand verwenden', 'ps-pen-paper' ) . '</button></form>';
	}
}

function ps_pen_paper_render_item_effects( $campaign, $character, $gear, $page_id, $context = 'game' ) {
	$results = array_filter( $gear['uses']['receipts'] ?? array(), static function ( $receipt ) { return isset( $receipt['result'] ) || isset( $receipt['physics'] ) || isset( $receipt['physics_skipped'] ); } );
	if ( $results ) {
		echo '<details class="pspp-fold" open><summary>' . esc_html__( 'Ergebnisse von Gegenstandsaktionen', 'ps-pen-paper' ) . '</summary><ul>';
		$fields = ps_pen_paper_item_effect_fields( ps_pen_paper_get_rules( $campaign->ID ) );
		foreach ( array_reverse( $results, true ) as $id => $receipt ) {
			if ( ! empty( $receipt['physics_skipped'] ) ) {
				echo '<li>' . esc_html__( 'Universumsphysik: Auslöserbedingungen nicht erfüllt; keine Physikwirkung.', 'ps-pen-paper' ) . '</li>';
				continue;
			}
			if ( isset( $receipt['physics'] ) ) {
				echo '<li><strong>' . esc_html__( 'Universumsphysik', 'ps-pen-paper' ) . '</strong>';
				if ( ps_pen_paper_physics_details_visible( $campaign, $receipt['physics']['formula'], $character->post_author ) ) {
					ps_pen_paper_render_event_details( array( 'kind' => 'physics_executed', 'physics' => $receipt['physics'] ) );
				} else {
					echo '<p>' . esc_html__( 'Wurf und Rechenweg sind verborgen.', 'ps-pen-paper' ) . '</p><ul>';
					foreach ( $receipt['physics']['effects'] as $effect ) {
						echo '<li>' . esc_html( sprintf( __( '%1$s – %2$s: %3$d → %4$d', 'ps-pen-paper' ), $effect['name'], $effect['field'], $effect['before'], $effect['after'] ) ) . '</li>';
					}
					echo '</ul>';
				}
				echo '</li>';
				continue;
			}
			$result = $receipt['result'];
			echo '<li><strong>' . esc_html( $result['name'] . ' · ' . $result['label'] . ( null !== $receipt['total'] ? ' · ' . $receipt['total'] : '' ) ) . '</strong>';
			echo ' · ' . esc_html( $result['consume'] ? __( 'Verbraucht', 'ps-pen-paper' ) : __( 'Erhalten', 'ps-pen-paper' ) );
			foreach ( $gear['uses']['effects'][ $id ]['deltas'] ?? array() as $field => $delta ) {
				echo '<p>' . esc_html( ( $fields[ $field ]['label'] ?? $field ) . ': ' . ( $delta > 0 ? '+' : '' ) . $delta ) . '</p>';
			}
			if ( '' !== $result['text'] ) { echo '<p class="pspp-multiline">' . esc_html( $result['text'] ) . '</p>'; }
			echo '</li>';
		}
		echo '</ul></details>';
	}
	foreach ( $gear['uses']['effects'] ?? array() as $uuid => $effect ) {
		if ( ! $effect['temporary'] || $effect['ended'] ) { continue; }
		echo '<p>' . esc_html( __( 'Aktiver temporärer Effekt:', 'ps-pen-paper' ) . ' ' . $effect['name'] . ( $effect['expires'] ? ' · ' . __( 'Endrunde:', 'ps-pen-paper' ) . ' ' . $effect['expires'] : '' ) ) . '</p>';
		if ( 'profile' !== $context && ps_pen_paper_management_view( $page_id ) && ps_pen_paper_can_manage_character_scope( $campaign ) && ps_pen_paper_item_use_form_start( $campaign, $character, 'end_item_effect', $gear, $page_id, $uuid ) ) { echo '<button>' . esc_html__( 'Effekt ausdrücklich beenden', 'ps-pen-paper' ) . '</button></form>'; }
	}
}

function ps_pen_paper_render_game_round_controls( $campaign, $page_id ) {
	$round = ps_pen_paper_game_round( $campaign->ID );
	if ( is_wp_error( $round ) ) { echo '<p role="alert">' . esc_html( $round->get_error_message() ) . '</p>'; return; }
	$play = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $play ) ) { echo '<p role="alert">' . esc_html( $play->get_error_message() ) . '</p>'; return; }
	if ( $play ) {
		if ( 'guided' !== $play['mode'] ) { return; }
		echo '<section class="pspp-game-round"><h3>' . esc_html__( 'Spielzüge', 'ps-pen-paper' ) . '</h3><p>' . esc_html( sprintf( __( 'Aktueller Zug: %d', 'ps-pen-paper' ), $round['round'] ) ) . '</p>';
		if ( 'active' === $play['status'] && ps_pen_paper_can_manage_campaign( $campaign ) ) {
			ps_pen_paper_equipment_form_start( $campaign, 'advance_game_round', $round['revision'], $page_id );
			echo '<button>' . esc_html__( 'Nächster Spielzug', 'ps-pen-paper' ) . '</button></form>';
		}
		echo '</section>';
		return;
	}
	echo '<section class="pspp-game-round"><h3>' . esc_html__( 'Echte Spielrunden', 'ps-pen-paper' ) . '</h3><p>' . esc_html( __( 'Spielrunde:', 'ps-pen-paper' ) . ' ' . $round['round'] . ' · ' . ( $round['active'] ? __( 'Sitzung aktiv', 'ps-pen-paper' ) : __( 'Sitzung beendet', 'ps-pen-paper' ) ) ) . '</p><p>' . esc_html__( 'Nur die Spielleitung zählt Runden weiter. Anwesenheit, AFK, Uhrzeit und Seitenaufrufe zählen niemals als Spielrunde. Ende der Sitzung hält die Rundenzählung an; Effekte mit Dauer laufen nur beim ausdrücklichen Weiterzählen ab.', 'ps-pen-paper' ) . '</p>';
	if ( ps_pen_paper_can_manage_campaign( $campaign ) ) {
		foreach ( $round['active'] ? array( 'advance_game_round' => __( 'Nächste Spielrunde / fällige Effekte beenden', 'ps-pen-paper' ), 'end_game_session' => __( 'Spielsitzung beenden', 'ps-pen-paper' ) ) : array( 'start_game_session' => __( 'Spielsitzung ausdrücklich starten', 'ps-pen-paper' ) ) as $operation => $label ) {
			ps_pen_paper_equipment_form_start( $campaign, $operation, $round['revision'], $page_id );
			echo '<button>' . esc_html( $label ) . '</button></form>';
		}
	}
	echo '</section>';
}
