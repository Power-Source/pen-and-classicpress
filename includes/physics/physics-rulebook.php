<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_campaign_physics_reference( $campaign ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Das Physikregel-Handbuch ist nur für die zuständige Spielleitung verfügbar.', 'ps-pen-paper' ) );
	}
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	if ( is_wp_error( $link ) ) { return $link; }
	if ( ! $link['universe_id'] ) { return array( 'programs' => array(), 'scopes' => array(), 'symbols' => array(), 'triggers' => array() ); }
	$document = ps_pen_paper_universe_document( $link['universe_id'] );
	if ( is_wp_error( $document ) ) { return $document; }
	$scopes = array_fill_keys( array_keys( $document['physics_programs'] ?? array() ), 'universe' );
	$effective = ps_pen_paper_physics_campaign_document( $campaign, $document );
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $effective ) || is_wp_error( $round ) ) { return is_wp_error( $effective ) ? $effective : $round; }
	$ids = $round ? array( $round['source_id'] => 'campaign', (int) $campaign->ID => 'round' ) : array( (int) $campaign->ID => 'campaign' );
	foreach ( $ids as $id => $scope ) {
		$local = ps_pen_paper_scoped_physics( $id );
		if ( is_wp_error( $local ) ) { return $local; }
		$scopes = array_merge( $scopes, array_fill_keys( array_keys( $local['programs'] ), $scope ) );
	}
	$programs = $effective['physics_programs'] ?? array();
	uasort( $programs, static function ( $a, $b ) { return strnatcasecmp( $a['name'], $b['name'] ); } );
	$selection = ps_pen_paper_physics_selection( $round ? $round['source_id'] : (int) $campaign->ID );
	$source_link = $round ? ps_pen_paper_get_universe_link( $round['source_id'] ) : $link;
	$condition_policy = ps_pen_paper_condition_policy( $campaign );
	if ( is_wp_error( $selection ) || is_wp_error( $source_link ) || is_wp_error( $condition_policy ) ) {
		return is_wp_error( $selection ) ? $selection : ( is_wp_error( $source_link ) ? $source_link : $condition_policy );
	}
	return array( 'document' => $document, 'link' => $source_link, 'selection' => $selection, 'programs' => $programs, 'scopes' => $scopes, 'symbols' => $document['physics_symbols'] ?? array(),
		'triggers' => ps_pen_paper_physics_program_triggers( $document ), 'conditions' => $condition_policy['definitions'] );
}

function ps_pen_paper_render_physics_reference_steps( $steps, $reference, $fields ) {
	$label = static function ( $key ) use ( $reference, $fields ) {
		if ( isset( $reference['symbols'][ $key ] ) ) { return $reference['symbols'][ $key ]['label']; }
		if ( isset( $reference['programs'][ $key ] ) ) { return $reference['programs'][ $key ]['name']; }
		if ( preg_match( '/^(actor|target):(.+)$/D', $key, $match ) && isset( $fields[ $match[2] ] ) ) {
			return ( 'actor' === $match[1] ? __( 'Handelnde Figur', 'ps-pen-paper' ) : __( 'Betroffene Figur', 'ps-pen-paper' ) ) . ' · ' . $fields[ $match[2] ]['label'];
		}
		return $key;
	};
	$scalar = static function ( $value ) {
		return is_bool( $value ) ? ( $value ? __( 'Ja', 'ps-pen-paper' ) : __( 'Nein', 'ps-pen-paper' ) ) : (string) $value;
	};
	$operators = array( 'set' => __( 'setzen auf', 'ps-pen-paper' ), 'add' => __( 'addieren', 'ps-pen-paper' ),
		'subtract' => __( 'abziehen', 'ps-pen-paper' ), 'multiply' => __( 'multiplizieren mit', 'ps-pen-paper' ),
		'divide' => __( 'dividieren durch', 'ps-pen-paper' ), 'percent' => __( 'Prozent des bisherigen Ergebnisses', 'ps-pen-paper' ),
		'percent_add' => __( 'Prozent des Zielwerts addieren', 'ps-pen-paper' ), 'percent_subtract' => __( 'Prozent des Zielwerts abziehen', 'ps-pen-paper' ),
		'eq' => '=', 'neq' => '≠', 'gt' => '>', 'gte' => '≥', 'lt' => '<', 'lte' => '≤' );
	$visibility = array( 'group' => __( 'Im Spiel sichtbar', 'ps-pen-paper' ), 'actor' => __( 'Nur handelnde Figur', 'ps-pen-paper' ),
		'target' => __( 'Nur betroffene Figur', 'ps-pen-paper' ), 'gm' => __( 'Nur Spielleitung', 'ps-pen-paper' ) );
	$rounding = array( 'down' => __( 'abwärts runden', 'ps-pen-paper' ), 'nearest' => __( 'zur nächsten Zahl runden', 'ps-pen-paper' ), 'up' => __( 'aufwärts runden', 'ps-pen-paper' ) );
	$functions = ps_pen_paper_physics_program_functions();
	$functions['message'] = __( 'Frontend-Ausgabe', 'ps-pen-paper' );
	echo '<ol class="pspp-physics-reference-steps">';
	foreach ( $steps as $step ) {
		$parts = array( $functions[ $step['type'] ] );
		if ( isset( $step['operator'] ) ) { $parts[] = $operators[ $step['operator'] ]; }
		if ( isset( $step['operand'] ) ) {
			$operand = $step['operand'];
			if ( 'condition' === $operand['type'] ) {
				list( $role, $id ) = explode( ':', $operand['value'], 2 );
				$parts[] = ( 'actor' === $role ? __( 'Handelnde Figur', 'ps-pen-paper' ) : __( 'Betroffene Figur', 'ps-pen-paper' ) ) .
					' · ' . ( $reference['conditions'][ $id ]['label'] ?? $id );
			} else {
				$parts[] = 'literal' === $operand['type'] ? $scalar( $operand['value'] ) :
					( 'variable' === $operand['type'] ? __( 'Variable: ', 'ps-pen-paper' ) . $operand['value'] : $label( $operand['value'] ) );
			}
		}
		if ( isset( $step['target'] ) ) { $parts[] = $label( $step['target'] ); }
		if ( isset( $step['rounding'] ) ) { $parts[] = $rounding[ $step['rounding'] ]; }
		switch ( $step['type'] ) {
			case 'variable': $parts[] = $step['name']; break;
			case 'message': $parts[] = $step['text']; $parts[] = $visibility[ $step['visibility'] ]; break;
			case 'roll':
				$parts[] = $step['expression']; $parts[] = ps_pen_paper_dice_mechanic_labels()[ $step['mechanic'] ];
				if ( null !== $step['threshold'] ) { $parts[] = __( 'Erfolgsschwelle: ', 'ps-pen-paper' ) . $step['threshold']; }
				break;
			case 'limit':
				$parts[] = $step['min'] . ' … ' . ( null === $step['max'] ? __( 'ohne Obergrenze', 'ps-pen-paper' ) : $step['max'] );
				break;
			case 'outcome':
				$parts[] = $step['label']; $parts[] = $step['min'] . '–' . $step['max'];
				break;
			case 'event': $parts[] = $step['source']; $parts[] = $label( $step['key'] ); break;
			case 'condition_effect':
				$parts[] = $reference['conditions'][ $step['condition'] ]['label'] ?? $step['condition'];
				$parts[] = 'actor' === $step['role'] ? __( 'Handelnde Figur', 'ps-pen-paper' ) : __( 'Betroffene Figur', 'ps-pen-paper' );
				$parts[] = 'local' === $step['scope'] ? __( 'Kampagne', 'ps-pen-paper' ) : __( 'Universumsweit', 'ps-pen-paper' );
				$parts[] = 'set' === $step['operation'] ? __( 'setzen', 'ps-pen-paper' ) : __( 'entfernen', 'ps-pen-paper' );
				break;
			case 'group_effect':
				$parts[] = 'item' === $step['domain'] ? __( 'Gegenstandsvorlagen', 'ps-pen-paper' ) : __( 'Bestiariumsvorlagen', 'ps-pen-paper' );
				$parts[] = $step['field']; $parts[] = implode( ' + ', array_map( $label, $step['selectors'] ) );
				break;
			case 'global':
				$trigger = $reference['triggers'][ $step['trigger'] ];
				$parts[] = 'b2000001-0000-4000-8000-000000000001' === $step['trigger'] &&
					'program_execution' === $trigger['event'] && __( 'Makro manuell ausführen', 'ps-pen-paper' ) === $trigger['name']
					? __( 'Physikregel manuell ausführen', 'ps-pen-paper' ) : $trigger['name'];
				$parts[] = $step['enabled'] ? __( 'aktiv', 'ps-pen-paper' ) : __( 'deaktiviert', 'ps-pen-paper' );
				$parts[] = array( 'before' => __( 'vor dem Hauptablauf', 'ps-pen-paper' ), 'after' => __( 'nach dem Hauptablauf', 'ps-pen-paper' ),
					'protect' => __( 'geschützte Wirkung', 'ps-pen-paper' ) )[ $step['priority'] ];
				foreach ( array( 'tags' => __( 'Alle Tags', 'ps-pen-paper' ), 'any_tags' => __( 'Mindestens ein Tag', 'ps-pen-paper' ),
					'exclude_tags' => __( 'Ausgeschlossene Tags', 'ps-pen-paper' ), 'categories' => __( 'Kategorien', 'ps-pen-paper' ) ) as $key => $caption ) {
					if ( ! empty( $trigger[ $key ] ) ) {
						$parts[] = $caption . ': ' . implode( ', ', array_map( $scalar, $trigger[ $key ] ) );
					}
				}
				foreach ( array( 'kind', 'entry_tag' ) as $key ) { if ( ! empty( $trigger[ $key ] ) ) { $parts[] = $label( $trigger[ $key ] ); } }
				if ( isset( $trigger['operator'] ) && 'any' !== $trigger['operator'] ) {
					$parts[] = $trigger['property'] . ' ' . $operators[ $trigger['operator'] ] . ' ' . $trigger['value'];
				}
				if ( isset( $step['watch'] ) ) { $parts[] = __( 'Überwachter Wert: ', 'ps-pen-paper' ) . $label( $step['watch'] ); }
				break;
		}
		echo '<li><p>' . esc_html( implode( ' · ', $parts ) );
		if ( 'macro' === $step['type'] ) {
			echo ' <a data-physics-reference-link href="#pspp-physics-rule-' . esc_attr( $step['id'] ) . '">' . esc_html( $label( $step['id'] ) ) . '</a>';
		}
		echo '</p>';
		if ( in_array( $step['type'], array( 'condition', 'outcome' ), true ) ) {
			$condition_label = 'outcome' === $step['type']
				? sprintf( __( 'Wenn der Ergebnisbereich „%1$s“ (%2$d–%3$d) getroffen wird', 'ps-pen-paper' ), $step['label'], $step['min'], $step['max'] )
				: __( 'Wenn das bisherige Ergebnis den Vergleich erfüllt', 'ps-pen-paper' );
			echo '<strong>' . esc_html( $condition_label ) . '</strong>';
			ps_pen_paper_render_physics_reference_steps( $step['then'], $reference, $fields );
			echo '<strong>' . esc_html__( 'Sonst', 'ps-pen-paper' ) . '</strong>';
			ps_pen_paper_render_physics_reference_steps( $step['else'], $reference, $fields );
		}
		echo '</li>';
	}
	echo '</ol>';
}

function ps_pen_paper_render_physics_rulebook( $campaign, $page_id = 0 ) {
	$reference = ps_pen_paper_campaign_physics_reference( $campaign );
	if ( is_wp_error( $reference ) ) { echo '<p role="alert">' . esc_html( $reference->get_error_message() ) . '</p>'; return; }
	$fields = array_column( ps_pen_paper_get_rules( $campaign->ID )['fields'], null, 'id' );
	$scopes = array( 'universe' => __( 'Universum', 'ps-pen-paper' ), 'campaign' => __( 'Kampagne', 'ps-pen-paper' ), 'round' => __( 'Diese Runde', 'ps-pen-paper' ) );
	?>
	<section data-physics-rulebook aria-label="<?php esc_attr_e( 'Physikregel-Handbuch', 'ps-pen-paper' ); ?>">
		<h2><?php esc_html_e( 'Geltende Physikregeln', 'ps-pen-paper' ); ?></h2>
		<p><?php esc_html_e( 'Dieses Nachschlagewerk liest die gespeicherten Regeln dieses Tisches. Es führt nichts aus. Eine Regel ohne automatischen Auslöser wird nur bei ausdrücklichem Aufruf ausgeführt.', 'ps-pen-paper' ); ?></p>
		<p><?php esc_html_e( 'Der Ablauf verwendet jeweils das vorherige Ergebnis. Wirkungen übernehmen dieses Ergebnis auf ihr Ziel; {Ergebnis} setzt es in Nachrichten ein. Regelaufrufe teilen ihre Laufzeitvariablen mit dem aufrufenden Ablauf.', 'ps-pen-paper' ); ?></p>
		<label><?php esc_html_e( 'Spielregel suchen', 'ps-pen-paper' ); ?> <input type="search" data-physics-reference-search></label>
		<label><?php esc_html_e( 'Geltungsbereich filtern', 'ps-pen-paper' ); ?> <select data-physics-reference-scope>
			<option value="all"><?php esc_html_e( 'Alle Bereiche', 'ps-pen-paper' ); ?></option>
			<?php foreach ( $scopes as $key => $caption ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $caption ); ?></option><?php endforeach; ?>
		</select></label>
		<p role="status" aria-live="polite" data-physics-reference-status><?php echo esc_html( sprintf( __( '%d Physikregeln', 'ps-pen-paper' ), count( $reference['programs'] ) ) ); ?></p>
		<?php ps_pen_paper_render_campaign_rule_selection( $campaign, $page_id ); ?>
		<?php foreach ( $reference['programs'] as $id => $program ) : ?>
			<details class="pspp-physics-reference-entry" id="pspp-physics-rule-<?php echo esc_attr( $id ); ?>" data-physics-reference-entry data-physics-reference-scope="<?php echo esc_attr( $reference['scopes'][ $id ] ); ?>">
				<summary><?php echo esc_html( $program['name'] . ' · ' . $scopes[ $reference['scopes'][ $id ] ] ); ?></summary>
				<p class="pspp-multiline"><?php echo esc_html( $program['description'] ); ?></p>
				<?php if ( 'universe' === $reference['scopes'][ $id ] ) : ?><p><strong><?php echo esc_html( ps_pen_paper_physics_applicability_label( $id, $reference['document'], $reference['link'], $reference['selection'] ) ); ?></strong></p><?php endif; ?>
				<?php if ( $page_id ) { ps_pen_paper_render_physics_promotion( $campaign, $page_id, $id, $reference['scopes'][ $id ] ); } ?>
				<?php ps_pen_paper_render_wiki_target_link( $campaign, 'physics:' . $id, true ); ?>
				<?php ps_pen_paper_render_physics_reference_steps( $program['steps'], $reference, $fields ); ?>
				<?php if ( 'none' !== ( $program['instance_propagation'] ?? 'none' ) ) : ?><p role="note"><?php esc_html_e( 'Die konfigurierte Weitergabe an bestehende Exemplare ist noch nicht ausführbar.', 'ps-pen-paper' ); ?></p><?php endif; ?>
			</details>
		<?php endforeach; ?>
	</section>
	<?php
}
