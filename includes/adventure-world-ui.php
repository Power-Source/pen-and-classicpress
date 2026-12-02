<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_render_adventure_world_editor( $campaign, $id, $state, $page_id ) {
	$draft = $state['draft'];
	ps_pen_paper_render_condition_policy( $campaign, $page_id );
	$npcs = ps_pen_paper_npc_records( $campaign );
	if ( is_wp_error( $npcs ) ) { echo '<p role="alert">' . esc_html( $npcs->get_error_message() ) . '</p>'; return; }
	?>
	<details class="pspp-fold"><summary><?php esc_html_e( 'Abenteuerzustände und Begegnungsabläufe', 'ps-pen-paper' ); ?></summary>
	<p><?php esc_html_e( 'Eigene Zustände können beispielsweise einen Zugang, ein Ereignis oder eine NPC-Reaktion beschreiben. Namen und Werte bestimmst du. Jede Ausführung speichert die tatsächlichen Zustandsänderungen im eigenen beziehungsweise gemeinsamen Durchlauf; andere Durchläufe bleiben unverändert.', 'ps-pen-paper' ); ?></p>
	<?php ps_pen_paper_form_start( 'save_adventure_world', 'pspp_campaign_' . $campaign->ID, $campaign->ID, $page_id ); ?>
		<input type="hidden" name="adventure_complete" value="complete"><input type="hidden" name="adventure_id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="adventure_revision" value="<?php echo esc_attr( $state['revision'] ); ?>">
		<fieldset data-condition-editor data-max-rows="30" data-next-index="<?php echo esc_attr( min( 30, count( $draft['states'] ?? array() ) + 2 ) ); ?>">
			<legend><?php esc_html_e( 'Frei benannte Abenteuerzustände', 'ps-pen-paper' ); ?></legend>
			<div data-condition-rows>
			<?php foreach ( $draft['states'] ?? array() as $index => $value ) { ps_pen_paper_render_adventure_state_row( $index, $value ); } ?>
			<?php for ( $index = count( $draft['states'] ?? array() ); $index < min( 30, count( $draft['states'] ?? array() ) + 2 ); $index++ ) { ps_pen_paper_render_adventure_state_row( $index ); } ?>
			</div>
			<template data-condition-template><?php ps_pen_paper_render_adventure_state_row( '__INDEX__' ); ?></template>
			<button type="button" data-add-condition hidden><?php esc_html_e( 'Weiterer Zustand', 'ps-pen-paper' ); ?></button>
			<p><?php esc_html_e( 'Startwerte gelten für neue Veröffentlichungen. Laufende Durchläufe behalten ihre Version. Zustände lassen sich in Entscheidungen vergleichen und bei Ausführung, Erfolg oder Misserfolg setzen. Verwendete Zustände können nicht stillschweigend gelöscht werden.', 'ps-pen-paper' ); ?></p>
		</fieldset>
		<?php foreach ( $draft['encounters'] ?? array() as $encounter ) : ?>
			<p><strong><?php echo esc_html( $encounter['title'] ); ?></strong>
			<label><input type="checkbox" name="adventure_world[remove_encounters][]" value="<?php echo esc_attr( $encounter['id'] ); ?>"><?php esc_html_e( 'Diesen Begegnungsablauf aus dem Entwurf entfernen', 'ps-pen-paper' ); ?></label></p>
		<?php endforeach; ?>
		<fieldset><legend><?php esc_html_e( 'Begegnungsablauf ergänzen', 'ps-pen-paper' ); ?></legend>
			<label><?php esc_html_e( 'Begegnungstitel (leer: keine neue Begegnung)', 'ps-pen-paper' ); ?><input name="adventure_world[encounter][title]" maxlength="200"></label>
			<p><?php esc_html_e( 'Wähle die vorbereiteten Szenen in Phasenreihenfolge. Entscheidungen und Würfelproben bestimmen den Übergang; es gibt keine fest vorgeschriebene Kampfregel. Alle Phasen müssen vor der Abenteuerfreigabe über den Entscheidungspfad erreichbar sein.', 'ps-pen-paper' ); ?></p>
			<fieldset data-condition-editor data-max-rows="30" data-next-index="2"><legend><?php esc_html_e( 'Geordnete Szenenphasen', 'ps-pen-paper' ); ?></legend>
				<div data-condition-rows><?php ps_pen_paper_render_adventure_phase_row( $campaign, 0 ); ps_pen_paper_render_adventure_phase_row( $campaign, 1 ); ?></div>
				<template data-condition-template><?php ps_pen_paper_render_adventure_phase_row( $campaign, '__INDEX__' ); ?></template>
				<button type="button" data-add-condition hidden><?php esc_html_e( 'Weitere Begegnungsphase', 'ps-pen-paper' ); ?></button>
			</fieldset>
			<label><?php esc_html_e( 'Beteiligte NPCs (optional)', 'ps-pen-paper' ); ?><select multiple name="adventure_world[encounter][npcs][]">
				<?php foreach ( $npcs as $npc_id => $npc ) : ?><option value="<?php echo esc_attr( $npc_id ); ?>"><?php echo esc_html( $npc['npc']['name'] ); ?></option><?php endforeach; ?>
			</select></label>
			<label class="pspp-check"><input type="checkbox" name="adventure_world[encounter][confirmation]" value="confirmed"><?php esc_html_e( 'Die gewählten Phasen und NPC-Namen/Beschreibungen dürfen im freigegebenen Abenteuer erscheinen. NPC-Geheimnisse, persönliche Werte und interne Herkunftsangaben werden nicht übernommen.', 'ps-pen-paper' ); ?></label>
		</fieldset>
		<button type="submit"><?php esc_html_e( 'Zustände und Begegnungsabläufe speichern', 'ps-pen-paper' ); ?></button>
	</form>
	</details>
	<?php
}

function ps_pen_paper_render_adventure_phase_row( $campaign, $index ) {
	echo '<div data-condition-row><label>' . esc_html__( 'Begegnungsphase', 'ps-pen-paper' ) . '<select name="adventure_world[encounter][phases][' . esc_attr( $index ) . ']"><option value="0">' . esc_html__( 'Keine Phase', 'ps-pen-paper' ) . '</option>';
	ps_pen_paper_adventure_scene_options( $campaign );
	echo '</select></label><button type="button" data-remove-condition hidden>' . esc_html__( 'Phase entfernen', 'ps-pen-paper' ) . '</button></div>';
}

function ps_pen_paper_render_adventure_state_row( $index, $state = null ) {
	?>
	<div data-condition-row>
		<input type="hidden" name="adventure_world[states][<?php echo esc_attr( $index ); ?>][id]" value="<?php echo esc_attr( $state['id'] ?? '' ); ?>">
		<label><?php esc_html_e( 'Zustandsname', 'ps-pen-paper' ); ?><input name="adventure_world[states][<?php echo esc_attr( $index ); ?>][label]" maxlength="200" value="<?php echo esc_attr( $state['label'] ?? '' ); ?>"></label>
		<label><?php esc_html_e( 'Startwert', 'ps-pen-paper' ); ?><input name="adventure_world[states][<?php echo esc_attr( $index ); ?>][initial]" maxlength="2000" value="<?php echo esc_attr( $state['initial'] ?? '' ); ?>"></label>
		<?php if ( $state ) : ?><label><input type="checkbox" name="adventure_world[states][<?php echo esc_attr( $index ); ?>][remove]" value="1"><?php esc_html_e( 'Zustand entfernen', 'ps-pen-paper' ); ?></label><?php else : ?>
			<button type="button" data-remove-condition hidden><?php esc_html_e( 'Leere Zeile entfernen', 'ps-pen-paper' ); ?></button>
		<?php endif; ?>
	</div>
	<?php
}

function ps_pen_paper_render_adventure_world_fields( $campaign, $draft ) {
	$items = ps_pen_paper_community_available() ? ps_pen_paper_item_catalogue( $campaign ) : array();
	if ( is_wp_error( $items ) ) { echo '<p role="alert">' . esc_html( $items->get_error_message() ) . '</p>'; return; }
	if ( ps_pen_paper_community_available() ) : ?>
		<fieldset data-condition-editor data-next-index="2"><legend><?php esc_html_e( 'Gegenstandsvoraussetzungen', 'ps-pen-paper' ); ?></legend>
			<label><?php esc_html_e( 'Verknüpfung', 'ps-pen-paper' ); ?><select name="adventure_edge[items][mode]"><option value="all"><?php esc_html_e( 'Alle Gegenstände', 'ps-pen-paper' ); ?></option><option value="any"><?php esc_html_e( 'Mindestens einer', 'ps-pen-paper' ); ?></option></select></label>
			<div data-condition-rows><?php ps_pen_paper_render_adventure_item_row( $items, 0 ); ps_pen_paper_render_adventure_item_row( $items, 1 ); ?></div>
			<template data-condition-template><?php ps_pen_paper_render_adventure_item_row( $items, '__INDEX__' ); ?></template>
			<button type="button" data-add-condition hidden><?php esc_html_e( 'Weiterer benötigter Gegenstand', 'ps-pen-paper' ); ?></button>
			<p><?php esc_html_e( 'Geprüft werden freigegebene Exemplare im persönlichen Inventar der ausführenden Figur, auch angelegte Gegenstände. Offene Inventaranträge zählen nicht. Die Prüfung verbraucht keine Gegenstände und gibt keine fremden Inventare preis.', 'ps-pen-paper' ); ?></p>
		</fieldset>
	<?php endif; ?>
	<fieldset data-condition-editor data-next-index="2"><legend><?php esc_html_e( 'Zustandsänderungen als Entscheidungsfolgen', 'ps-pen-paper' ); ?></legend>
		<div data-condition-rows><?php ps_pen_paper_render_adventure_effect_row( $draft['states'] ?? array(), 0 ); ps_pen_paper_render_adventure_effect_row( $draft['states'] ?? array(), 1 ); ?></div>
		<template data-condition-template><?php ps_pen_paper_render_adventure_effect_row( $draft['states'] ?? array(), '__INDEX__' ); ?></template>
		<button type="button" data-add-condition hidden><?php esc_html_e( 'Weitere Zustandsfolge', 'ps-pen-paper' ); ?></button>
	</fieldset>
	<?php
}

function ps_pen_paper_render_adventure_item_row( $items, $index ) {
	?>
	<div data-condition-row>
		<label><?php esc_html_e( 'Benötigter Gegenstand', 'ps-pen-paper' ); ?><select name="adventure_edge[items][rows][<?php echo esc_attr( $index ); ?>][item_id]"><option value="0"><?php esc_html_e( 'Keine Voraussetzung', 'ps-pen-paper' ); ?></option>
			<?php foreach ( $items as $id => $item ) : ?><option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $item['item']['name'] ); ?></option><?php endforeach; ?>
		</select></label>
		<label><?php esc_html_e( 'Mindestens vorhandene Exemplare', 'ps-pen-paper' ); ?><input type="number" name="adventure_edge[items][rows][<?php echo esc_attr( $index ); ?>][minimum]" min="1" max="100" value="1" required></label>
		<button type="button" data-remove-condition hidden><?php esc_html_e( 'Voraussetzung entfernen', 'ps-pen-paper' ); ?></button>
	</div>
	<?php
}

function ps_pen_paper_render_adventure_effect_row( $states, $index, $prefix = 'adventure_edge[effects]' ) {
	?>
	<div data-condition-row>
		<label><?php esc_html_e( 'Zustand setzen', 'ps-pen-paper' ); ?><select name="<?php echo esc_attr( $prefix ); ?>[<?php echo esc_attr( $index ); ?>][state]"><option value=""><?php esc_html_e( 'Keine Zustandsfolge', 'ps-pen-paper' ); ?></option>
			<?php foreach ( $states as $state ) : ?><option value="<?php echo esc_attr( $state['id'] ); ?>"><?php echo esc_html( $state['label'] ); ?></option><?php endforeach; ?>
		</select></label>
		<label><?php esc_html_e( 'Neuer Wert', 'ps-pen-paper' ); ?><input name="<?php echo esc_attr( $prefix ); ?>[<?php echo esc_attr( $index ); ?>][value]" maxlength="2000"></label>
		<label><?php esc_html_e( 'Wann?', 'ps-pen-paper' ); ?><select name="<?php echo esc_attr( $prefix ); ?>[<?php echo esc_attr( $index ); ?>][when]"><option value="decision"><?php esc_html_e( 'Bei Ausführung', 'ps-pen-paper' ); ?></option><option value="success"><?php esc_html_e( 'Bei Erfolg', 'ps-pen-paper' ); ?></option><option value="failure"><?php esc_html_e( 'Bei Misserfolg', 'ps-pen-paper' ); ?></option></select></label>
		<button type="button" data-remove-condition hidden><?php esc_html_e( 'Zustandsfolge entfernen', 'ps-pen-paper' ); ?></button>
	</div>
	<?php
}

function ps_pen_paper_render_adventure_reaction_fields( $campaign, $draft ) {
	$npcs = ps_pen_paper_npc_records( $campaign );
	if ( is_wp_error( $npcs ) ) { echo '<p role="alert">' . esc_html( $npcs->get_error_message() ) . '</p>'; return; }
	$prefix = 'adventure_edge[reaction]';
	?>
	<details class="pspp-fold"><summary><?php esc_html_e( 'Vorbereitete NPC-/Gegnerreaktion (optional)', 'ps-pen-paper' ); ?></summary>
		<p><?php esc_html_e( 'Die Reaktion folgt auf diese Spielerentscheidung. NPC-Wert plus optionaler Serverwurf werden mit deinem Zielwert verglichen. Ohne Würfel wird nur der ausgewählte Wert verglichen; ohne Zahlenwert zählt 0. Es gibt keine vorgeschriebene Kampfregel.', 'ps-pen-paper' ); ?></p>
		<label><?php esc_html_e( 'NPC und freizugebender Zahlenwert', 'ps-pen-paper' ); ?><select name="adventure_edge[reaction][npc]">
			<option value=""><?php esc_html_e( 'Keine automatische Reaktion', 'ps-pen-paper' ); ?></option>
			<?php foreach ( $npcs as $id => $state ) :
				$base = $id . ':' . $state['revision'] . ':';
				$values = ps_pen_paper_npc_effective_values( $state['npc'] );
				if ( is_wp_error( $values ) ) { echo '<option disabled>' . esc_html( $values->get_error_message() ) . '</option>'; continue; } ?>
				<option value="<?php echo esc_attr( $base . 'none' ); ?>"><?php echo esc_html( $state['npc']['name'] . ' · ' . __( 'Ohne Zahlenwert', 'ps-pen-paper' ) ); ?></option>
				<?php foreach ( $values as $index => $value ) : ?>
					<option value="<?php echo esc_attr( $base . $index ); ?>"><?php echo esc_html( $state['npc']['name'] . ' · ' . $value['label'] . ': ' . $value['value'] ); ?></option>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</select></label>
		<label><?php esc_html_e( 'Reaktion auslösen', 'ps-pen-paper' ); ?><select name="adventure_edge[reaction][when]">
			<option value="decision"><?php esc_html_e( 'Nach jeder Ausführung', 'ps-pen-paper' ); ?></option>
			<option value="success"><?php esc_html_e( 'Nur nach erfolgreicher Spielerprobe (auch ohne Probe)', 'ps-pen-paper' ); ?></option>
			<option value="failure"><?php esc_html_e( 'Nur nach gescheiterter Spielerprobe', 'ps-pen-paper' ); ?></option>
		</select></label>
		<label><?php esc_html_e( 'Optionaler NPC-Würfelausdruck', 'ps-pen-paper' ); ?><input name="adventure_edge[reaction][expression]" placeholder="1W6"></label>
		<label><?php esc_html_e( 'NPC-Reaktion erfolgreich ab', 'ps-pen-paper' ); ?><input type="number" name="adventure_edge[reaction][threshold]" min="-1000000" max="1000000" value="0" required></label>
		<label><?php esc_html_e( 'Öffentliche Reaktion bei NPC-Erfolg', 'ps-pen-paper' ); ?><textarea name="adventure_edge[reaction][success_text]" maxlength="2000"></textarea></label>
		<label><?php esc_html_e( 'Öffentliche Reaktion bei NPC-Misserfolg', 'ps-pen-paper' ); ?><textarea name="adventure_edge[reaction][failure_text]" maxlength="2000"></textarea></label>
		<?php
		$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
		$universe = ! is_wp_error( $link ) ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
		if ( $universe ) :
			$document = ps_pen_paper_universe_document( (int) $universe->ID );
			if ( is_wp_error( $document ) ) : ?>
				<p role="alert"><?php echo esc_html( $document->get_error_message() ); ?></p>
			<?php else : ?>
				<label><?php esc_html_e( 'Universumsphysik für diese NPC-Reaktion', 'ps-pen-paper' ); ?><select name="adventure_edge[reaction][physics_formula]">
					<option value=""><?php esc_html_e( 'Keine automatische Physik', 'ps-pen-paper' ); ?></option>
					<?php foreach ( $document['physics_formulas'] ?? array() as $id => $formula ) :
						$npc_terms = array_values( array_filter( $formula['terms'], static function ( $term ) { return 'npc_value' === $term['type']; } ) );
						$test_npc = array( 'value' => $npc_terms ? array( 'label' => $npc_terms[0]['value'] ) : null );
						$trigger = $formula['trigger'] ?? '';
						$binding = array( 'formula_id' => $id, 'formula' => $formula, 'npc_revision' => 1,
							'when' => 0 === strpos( $trigger, 'npc_' ) ? substr( $trigger, 4 ) : '' );
						if ( ps_pen_paper_valid_reaction_physics( $binding, $test_npc ) ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $formula['name'] . ' · ' . array(
								'npc_decision' => __( 'Jede Reaktion', 'ps-pen-paper' ), 'npc_success' => __( 'NPC-Erfolg', 'ps-pen-paper' ),
								'npc_failure' => __( 'NPC-Misserfolg', 'ps-pen-paper' ),
							)[ $trigger ] ); ?></option>
						<?php endif;
					endforeach; ?>
				</select></label>
				<p><?php esc_html_e( 'Zeitpunkt und Wirkung legt die Universumsleitung in der Universumsphysik fest. Die Kampagne wählt eine aktive NPC-Regel und den freizugebenden NPC-Wert. Ein benötigter NPC-Wert muss genau zum ausgewählten Wert passen. Die Regelfassung wird fest gespeichert; Kosten, Physik und Abenteuerfortschritt werden gemeinsam übernommen oder zurückgerollt.', 'ps-pen-paper' ); ?></p>
			<?php endif;
		endif; ?>
		<fieldset data-condition-editor data-next-index="2"><legend><?php esc_html_e( 'Zustandsfolgen der NPC-Reaktion', 'ps-pen-paper' ); ?></legend>
			<p><?php esc_html_e( 'Erfolg und Misserfolg beziehen sich hier auf die NPC-Probe. Diese Folgen gelten nach den normalen Entscheidungsfolgen. Weitere Spieleraktionen können die Zustände als Voraussetzungen nutzen.', 'ps-pen-paper' ); ?></p>
			<div data-condition-rows><?php ps_pen_paper_render_adventure_effect_row( $draft['states'] ?? array(), 0, $prefix . '[effects]' ); ps_pen_paper_render_adventure_effect_row( $draft['states'] ?? array(), 1, $prefix . '[effects]' ); ?></div>
			<template data-condition-template><?php ps_pen_paper_render_adventure_effect_row( $draft['states'] ?? array(), '__INDEX__', $prefix . '[effects]' ); ?></template>
			<button type="button" data-add-condition hidden><?php esc_html_e( 'Weitere Reaktionsfolge', 'ps-pen-paper' ); ?></button>
		</fieldset>
		<label><input type="checkbox" name="adventure_edge[reaction][confirmation]" value="confirmed"><?php esc_html_e( 'NPC-Name, ausgewählter Zahlenwert und Reaktion dürfen im Abenteuer erscheinen. Geheimnisse und andere NPC-Werte werden nicht übernommen. Die Auswahl wird als feste Kopie gespeichert; spätere NPC-Änderungen verändern sie nicht.', 'ps-pen-paper' ); ?></label>
	</details>
	<?php
}

function ps_pen_paper_adventure_items_label( $result ) {
	$labels = array();
	foreach ( $result['rows'] as $row ) {
		/* translators: 1: item name, 2: owned quantity, 3: minimum quantity. */
		$labels[] = sprintf( __( '%1$s: vorhanden %2$d, benötigt %3$d', 'ps-pen-paper' ), $row['name'], $row['count'], $row['minimum'] );
	}
	return implode( '; ', $labels );
}

function ps_pen_paper_render_adventure_world_progress( $snapshot, $scene_id, $history ) {
	foreach ( $snapshot['encounters'] ?? array() as $encounter ) {
		$phase = array_search( $scene_id, $encounter['phases'], true );
		if ( false === $phase ) { continue; }
		/* translators: 1: encounter title, 2: current phase, 3: phase count. */
		echo '<h5>' . esc_html( sprintf( __( '%1$s – Phase %2$d von %3$d', 'ps-pen-paper' ), $encounter['title'], $phase + 1, count( $encounter['phases'] ) ) ) . '</h5>';
		foreach ( $encounter['npcs'] as $npc ) { echo '<p><strong>' . esc_html( $npc['name'] ) . '</strong></p><p class="pspp-multiline">' . esc_html( $npc['description'] ) . '</p>'; }
	}
	$values = ps_pen_paper_adventure_state_values( $snapshot, $history );
	if ( is_wp_error( $values ) ) { echo '<p role="alert">' . esc_html( $values->get_error_message() ) . '</p>'; return; }
	if ( $values ) {
		echo '<details class="pspp-fold"><summary>' . esc_html__( 'Abenteuerzustände', 'ps-pen-paper' ) . '</summary><dl>';
		foreach ( $snapshot['states'] as $state ) { echo '<dt>' . esc_html( $state['label'] ) . '</dt><dd>' . esc_html( $values[ $state['id'] ] ) . '</dd>'; }
		echo '</dl></details>';
	}
}
