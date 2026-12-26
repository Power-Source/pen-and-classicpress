<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

// Speicherort und Geltung sind getrennt: Universumsregeln liegen im Universum, gelten aber entweder
// überall (Standard), nur in Kampagnen ausgewählter Kapitel oder nur in Kampagnen, die sie auswählen.

function ps_pen_paper_valid_physics_applicability( $value, $document ) {
	if ( ! is_array( $value ) ) { return false; }
	foreach ( $value as $id => $entry ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! isset( $document['physics_programs'][ $id ] ) || ! is_array( $entry ) ||
			array( 'mode', 'chapters' ) !== array_keys( $entry ) || ! in_array( $entry['mode'], array( 'chapters', 'campaigns' ), true ) ||
			! is_array( $entry['chapters'] ) || array_values( $entry['chapters'] ) !== $entry['chapters'] ||
			count( $entry['chapters'] ) !== count( array_unique( $entry['chapters'] ) ) ||
			( 'campaigns' === $entry['mode'] && $entry['chapters'] ) || ( 'chapters' === $entry['mode'] && ! $entry['chapters'] ) ) { return false; }
		foreach ( $entry['chapters'] as $chapter ) {
			if ( ! is_string( $chapter ) || ! isset( $document['chapters'][ $chapter ] ) ) { return false; }
		}
	}
	return true;
}

function ps_pen_paper_physics_rule_active( $id, $applicability, $chapter, $selection ) {
	$entry = $applicability[ $id ] ?? null;
	if ( ! $entry ) { return true; }
	return 'chapters' === $entry['mode'] ? '' !== $chapter && in_array( $chapter, $entry['chapters'], true ) : in_array( $id, $selection, true );
}

function ps_pen_paper_chapter_rule_changes( $document, $from, $to ) {
	$changes = array();
	foreach ( $document['physics_applicability'] ?? array() as $id => $entry ) {
		if ( 'chapters' !== $entry['mode'] ) { continue; }
		$before = ps_pen_paper_physics_rule_active( $id, $document['physics_applicability'], $from, array() );
		$after = ps_pen_paper_physics_rule_active( $id, $document['physics_applicability'], $to, array() );
		if ( $before !== $after ) {
			$changes[] = array( 'name' => $document['physics_programs'][ $id ]['name'], 'active' => $after );
		}
	}
	return $changes;
}

function ps_pen_paper_physics_selection( $campaign_id ) {
	$local = ps_pen_paper_scoped_physics( $campaign_id );
	return is_wp_error( $local ) ? $local : ( $local['selection'] ?? array() );
}

// Deaktiviert nur die automatische Auslösung; ausdrückliche Aufrufe durch die Spielleitung bleiben möglich.
function ps_pen_paper_physics_apply_applicability( $document, $source_id ) {
	$applicability = $document['physics_applicability'] ?? array();
	if ( ! $applicability ) { return $document; }
	$link = ps_pen_paper_get_universe_link( $source_id );
	$selection = ps_pen_paper_physics_selection( $source_id );
	if ( is_wp_error( $link ) || is_wp_error( $selection ) ) { return is_wp_error( $link ) ? $link : $selection; }
	foreach ( $applicability as $id => $entry ) {
		if ( ps_pen_paper_physics_rule_active( $id, $applicability, $link['chapter'] ?? '', $selection ) ) { continue; }
		foreach ( $document['physics_programs'][ $id ]['steps'] as $index => $step ) {
			if ( 'global' === $step['type'] ) { $document['physics_programs'][ $id ]['steps'][ $index ]['enabled'] = false; }
		}
	}
	return $document;
}

function ps_pen_paper_physics_applicability_label( $id, $document, $link, $selection ) {
	$entry = $document['physics_applicability'][ $id ] ?? null;
	if ( ! $entry ) { return __( 'Gilt im ganzen Universum', 'ps-pen-paper' ); }
	if ( 'campaigns' === $entry['mode'] ) {
		return in_array( $id, $selection, true ) ? __( 'Für diese Kampagne ausgewählt', 'ps-pen-paper' ) : __( 'Nur für Kampagnen, die sie auswählen – hier nicht ausgewählt', 'ps-pen-paper' );
	}
	$names = array_map( static function ( $chapter ) use ( $document ) { return $document['chapters'][ $chapter ]['name']; }, $entry['chapters'] );
	return sprintf( __( 'Nur in den Kapiteln: %s', 'ps-pen-paper' ), implode( ', ', $names ) ) .
		( ps_pen_paper_physics_rule_active( $id, $document['physics_applicability'], $link['chapter'] ?? '', $selection ) ? '' : ' ' . __( '(hier nicht aktiv)', 'ps-pen-paper' ) );
}

function ps_pen_paper_save_physics_applicability( $universe_id, $input, $revision ) {
	if ( ! is_int( $universe_id ) || ! is_array( $input ) || ! is_string( $revision ) ) {
		return ps_pen_paper_physics_program_error( __( 'Die Regelgeltung ist unvollständig.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $input, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Nur die Universumsleitung darf die Geltung von Physikregeln festlegen.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$after = $before; $after['revision']++;
		$applicability = array();
		foreach ( $before['physics_programs'] ?? array() as $id => $program ) {
			$entry = $input[ $id ] ?? array( 'mode' => 'universe', 'chapters' => array() );
			if ( ! is_array( $entry ) || ! in_array( $entry['mode'] ?? null, array( 'universe', 'chapters', 'campaigns' ), true ) ) {
				return ps_pen_paper_physics_program_error( __( 'Die Regelgeltung ist unvollständig.', 'ps-pen-paper' ) );
			}
			$chapters = 'chapters' === $entry['mode'] && is_array( $entry['chapters'] ?? null ) ? array_values( array_unique( array_map( 'strval', $entry['chapters'] ) ) ) : array();
			if ( 'universe' !== $entry['mode'] ) { $applicability[ $id ] = array( 'mode' => $entry['mode'], 'chapters' => $chapters ); }
		}
		if ( ! ps_pen_paper_valid_physics_applicability( $applicability, $before ) ) {
			return ps_pen_paper_physics_program_error( __( 'Wähle für „Nur in Kapiteln“ mindestens ein vorhandenes Kapitel.', 'ps-pen-paper' ) );
		}
		if ( $applicability ) { $after['physics_applicability'] = $applicability; } else { unset( $after['physics_applicability'] ); }
		if ( ( $before['physics_applicability'] ?? array() ) === $applicability ) {
			return new WP_Error( 'conflict', __( 'Die Regelgeltung wurde nicht geändert.', 'ps-pen-paper' ) );
		}
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_save_campaign_rule_selection( $campaign_id, $selection, $revision ) {
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$link = $campaign ? ps_pen_paper_get_universe_link( $campaign_id ) : null;
	if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) || is_wp_error( $link ) || ! $link['universe_id'] ||
		! is_array( $selection ) || ! is_string( $revision ) || '' !== get_post_meta( $campaign_id, '_pspp_play_round', true ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Kampagnenleitung einer mit einem Universum verbundenen Kampagne darf Regeln auswählen.', 'ps-pen-paper' ) );
	}
	$universe_id = (int) $link['universe_id'];
	return ps_pen_paper_physics_editor_locks( array( $campaign_id, $universe_id ), function () use ( $campaign_id, $universe_id, $selection, $revision ) {
		$document = ps_pen_paper_universe_document( $universe_id );
		$before = ps_pen_paper_scoped_physics( $campaign_id );
		if ( is_wp_error( $document ) || is_wp_error( $before ) ) { return is_wp_error( $document ) ? $document : $before; }
		$selection = array_values( array_unique( array_map( 'strval', $selection ) ) ); sort( $selection, SORT_STRING );
		foreach ( $selection as $id ) {
			if ( 'campaigns' !== ( $document['physics_applicability'][ $id ]['mode'] ?? null ) ) {
				return ps_pen_paper_physics_program_error( __( 'Eine gewählte Regel steht für die Kampagnenauswahl nicht mehr zur Verfügung.', 'ps-pen-paper' ) );
			}
		}
		if ( (string) $before['revision'] !== $revision || ( $before['selection'] ?? array() ) === $selection ) {
			return new WP_Error( 'conflict', __( 'Die Auswahl wurde geändert oder nicht geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$after = $before; $after['revision']++;
		if ( $selection ) { $after['selection'] = $selection; } else { unset( $after['selection'] ); }
		return ps_pen_paper_save_document_event( $campaign_id, $campaign_id, '_pspp_physics', $before, $after,
			array( 'kind' => 'physics_rules_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ) );
	} );
}

function ps_pen_paper_handle_physics_applicability_action( $operation ) {
	$scope_id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	if ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) {
		ps_pen_paper_fail( __( 'Die Spielbereich-Seite ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
	}
	check_admin_referer( 'pspp_campaign_' . $scope_id );
	if ( 'complete' !== ps_pen_paper_posted_text( 'rules_complete' ) ) { ps_pen_paper_fail( __( 'Das Formular wurde nicht vollständig übertragen.', 'ps-pen-paper' ) ); }
	if ( 'promote_physics_rule' === $operation ) {
		$result = ps_pen_paper_promote_physics_rule( $scope_id, ps_pen_paper_posted_text( 'program_id' ), ps_pen_paper_posted_text( 'target' ), ps_pen_paper_posted_text( 'local_revision' ) );
		$url = ps_pen_paper_game_url( $page_id, $scope_id ) . '#pspp-rules';
	} elseif ( 'save_physics_applicability' === $operation ) {
		$raw = isset( $_POST['applicability'] ) && is_array( $_POST['applicability'] ) ? wp_unslash( $_POST['applicability'] ) : array();
		$input = array();
		foreach ( $raw as $id => $entry ) {
			if ( is_string( $id ) && is_array( $entry ) && is_string( $entry['mode'] ?? null ) ) {
				$input[ $id ] = array( 'mode' => $entry['mode'], 'chapters' => array_values( array_filter( (array) ( $entry['chapters'] ?? array() ), 'is_string' ) ) );
			}
		}
		$result = ps_pen_paper_save_physics_applicability( $scope_id, $input, ps_pen_paper_posted_text( 'universe_revision' ) );
		$url = ps_pen_paper_universe_url( $scope_id, $page_id, 0, 'chapters' ) . '#pspp-universe-chapters';
	} else {
		$raw = isset( $_POST['selection'] ) && is_array( $_POST['selection'] ) ? wp_unslash( $_POST['selection'] ) : array();
		$result = ps_pen_paper_save_campaign_rule_selection( $scope_id, array_values( array_filter( $raw, 'is_string' ) ), ps_pen_paper_posted_text( 'selection_revision' ) );
		$url = ps_pen_paper_game_url( $page_id, $scope_id ) . '#pspp-rules';
	}
	if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
	wp_safe_redirect( add_query_arg( 'pspp_notice', 'promote_physics_rule' === $operation ? 'physics_rule_promoted' : 'physics_applicability_saved', $url ) );
	exit;
}

function ps_pen_paper_render_physics_applicability( $universe, $document, $page_id ) {
	$programs = $document['physics_programs'] ?? array();
	if ( ! $programs ) { return; }
	uasort( $programs, static function ( $a, $b ) { return strnatcasecmp( $a['name'], $b['name'] ); } );
	ps_pen_paper_form_start( 'save_physics_applicability', 'pspp_campaign_' . $universe->ID, $universe->ID, $page_id );
	?>
	<h3><?php esc_html_e( 'Geltung der Universumsphysik', 'ps-pen-paper' ); ?></h3>
	<p><?php esc_html_e( 'Eine Regel gilt standardmäßig im ganzen Universum. Du kannst sie auf Kampagnen ausgewählter Kapitel beschränken oder nur zur Auswahl durch Kampagnenleitungen freigeben. Das ändert nur die automatische Auslösung; die Regel bleibt gespeichert und kann von der Spielleitung weiterhin ausdrücklich ausgeführt werden.', 'ps-pen-paper' ); ?></p>
	<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
	<input type="hidden" name="rules_complete" value="complete">
	<?php foreach ( $programs as $id => $program ) :
		$entry = $document['physics_applicability'][ $id ] ?? array( 'mode' => 'universe', 'chapters' => array() );
		$name = 'applicability[' . $id . ']';
		?>
		<fieldset class="pspp-card"><legend><?php echo esc_html( $program['name'] ); ?></legend>
			<label><input type="radio" name="<?php echo esc_attr( $name . '[mode]' ); ?>" value="universe" <?php checked( $entry['mode'], 'universe' ); ?>> <?php esc_html_e( 'Im ganzen Universum', 'ps-pen-paper' ); ?></label>
			<label><input type="radio" name="<?php echo esc_attr( $name . '[mode]' ); ?>" value="campaigns" <?php checked( $entry['mode'], 'campaigns' ); ?>> <?php esc_html_e( 'Zur Auswahl durch Kampagnen freigeben', 'ps-pen-paper' ); ?></label>
			<label><input type="radio" name="<?php echo esc_attr( $name . '[mode]' ); ?>" value="chapters" <?php checked( $entry['mode'], 'chapters' ); ?>> <?php esc_html_e( 'Nur in ausgewählten Kapiteln', 'ps-pen-paper' ); ?></label>
			<?php foreach ( $document['chapters'] ?? array() as $chapter_id => $chapter ) : ?>
				<label><input type="checkbox" name="<?php echo esc_attr( $name . '[chapters][]' ); ?>" value="<?php echo esc_attr( $chapter_id ); ?>" <?php checked( in_array( $chapter_id, $entry['chapters'], true ) ); ?>> <?php echo esc_html( $chapter['name'] ); ?></label>
			<?php endforeach; ?>
		</fieldset>
	<?php endforeach; ?>
	<button type="submit"><?php esc_html_e( 'Regelgeltung speichern', 'ps-pen-paper' ); ?></button></form>
	<?php
}

function ps_pen_paper_render_campaign_rule_selection( $campaign, $page_id ) {
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	if ( is_wp_error( $link ) || ! $link['universe_id'] || '' !== get_post_meta( $campaign->ID, '_pspp_play_round', true ) ) { return; }
	$document = ps_pen_paper_universe_document( $link['universe_id'] );
	$local = ps_pen_paper_scoped_physics( (int) $campaign->ID );
	if ( is_wp_error( $document ) || is_wp_error( $local ) ) { return; }
	$offered = array_keys( array_filter( $document['physics_applicability'] ?? array(), static function ( $entry ) { return 'campaigns' === $entry['mode']; } ) );
	if ( ! $offered ) { return; }
	ps_pen_paper_form_start( 'save_campaign_rule_selection', 'pspp_campaign_' . $campaign->ID, $campaign->ID, $page_id );
	?>
	<h3><?php esc_html_e( 'Regeln dieser Kampagne auswählen', 'ps-pen-paper' ); ?></h3>
	<p><?php esc_html_e( 'Diese Universumsregeln sind für die Kampagnenauswahl freigegeben. Nur die hier angehakten Regeln lösen in dieser Kampagne automatisch aus.', 'ps-pen-paper' ); ?></p>
	<input type="hidden" name="selection_revision" value="<?php echo esc_attr( $local['revision'] ); ?>">
	<input type="hidden" name="rules_complete" value="complete">
	<?php foreach ( $offered as $id ) : ?>
		<label><input type="checkbox" name="selection[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, $local['selection'] ?? array(), true ) ); ?>>
			<?php echo esc_html( $document['physics_programs'][ $id ]['name'] ); ?></label>
	<?php endforeach; ?>
	<button type="submit"><?php esc_html_e( 'Auswahl speichern', 'ps-pen-paper' ); ?></button></form>
	<?php
}

// Übernimmt eine lokale Regel mit unveränderter Kennung in den übergeordneten Bereich. Beide Dokumente
// werden in einer Transaktion geschrieben, damit die Kennung nie in zwei Bereichen gleichzeitig existiert.
function ps_pen_paper_promote_physics_rule( $campaign_id, $program_id, $target, $revision ) {
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$link = $campaign ? ps_pen_paper_get_universe_link( $campaign_id ) : null;
	$round = $campaign ? ps_pen_paper_play_round( $campaign_id ) : null;
	if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) || is_wp_error( $link ) || is_wp_error( $round ) ||
		! $link['universe_id'] || ! in_array( $target, array( 'campaign', 'universe' ), true ) || ( 'campaign' === $target && ! $round ) ||
		! is_string( $program_id ) || ! wp_is_uuid( $program_id ) || ! is_string( $revision ) ) {
		return new WP_Error( 'forbidden', __( 'Diese Regel kann hier nicht übernommen werden.', 'ps-pen-paper' ) );
	}
	$universe_id = (int) $link['universe_id'];
	$source_id = $round ? (int) $round['source_id'] : (int) $campaign_id;
	if ( 'universe' === $target && ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Universumsleitung darf Regeln ins Universum übernehmen.', 'ps-pen-paper' ) );
	}
	if ( 'campaign' === $target && ! ps_pen_paper_can_manage_campaign( ps_pen_paper_get_campaign( $source_id ) ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Kampagnenleitung darf Regeln in die Kampagne übernehmen.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_physics_editor_locks( array( $campaign_id, $source_id, $universe_id ), function () use ( $campaign_id, $source_id, $universe_id, $program_id, $target, $revision ) {
		return ps_pen_paper_atomic_event( $campaign_id, function () use ( $campaign_id, $source_id, $universe_id, $program_id, $target, $revision ) {
			$event = array( 'kind' => 'physics_rules_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 );
			$document = ps_pen_paper_universe_document( $universe_id );
			$origin = ps_pen_paper_scoped_physics( $campaign_id );
			if ( is_wp_error( $document ) || is_wp_error( $origin ) ) { return is_wp_error( $document ) ? $document : $origin; }
			if ( (string) $origin['revision'] !== $revision || ! isset( $origin['programs'][ $program_id ] ) ) {
				return new WP_Error( 'conflict', __( 'Die Regel wurde inzwischen geändert oder ist nicht mehr vorhanden. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
			}
			if ( isset( $origin['schedules'][ $program_id ] ) ) {
				return ps_pen_paper_physics_program_error( __( 'Entferne zuerst den Zeitplan dieser Regel, bevor du sie in einen anderen Bereich übernimmst.', 'ps-pen-paper' ) );
			}
			$program = $origin['programs'][ $program_id ];
			$parent = 'universe' === $target ? ( $document['physics_programs'] ?? array() ) : null;
			$source_local = null;
			if ( 'campaign' === $target ) {
				if ( $source_id === $campaign_id ) { return new WP_Error( 'conflict', __( 'Diese Regel liegt bereits in der Kampagne.', 'ps-pen-paper' ) ); }
				$source_local = ps_pen_paper_scoped_physics( $source_id );
				if ( is_wp_error( $source_local ) ) { return $source_local; }
				$parent = $source_local['programs'];
			}
			if ( isset( $parent[ $program_id ] ) || isset( $document['physics_programs'][ $program_id ] ) ) { return ps_pen_paper_physics_conflict(); }
			$authoring = ps_pen_paper_physics_campaign_document( ps_pen_paper_get_campaign( $source_id ), $document );
			if ( is_wp_error( $authoring ) ) { return $authoring; }
			$index = ps_pen_paper_physics_source_index( $universe_id, true, true, 'universe' === $target ? $document : $authoring, true,
				'universe' === $target ? null : ps_pen_paper_get_campaign( $source_id ) );
			if ( is_wp_error( $index ) ) { return $index; }
			$parent[ $program_id ] = $program;
			$library = 'universe' === $target ? $parent : array_merge( $document['physics_programs'] ?? array(), $parent );
			if ( ! ps_pen_paper_physics_program_symbol_refs_valid( $program, $index['symbols'] ) || ! ps_pen_paper_physics_programs_valid( $library ) ||
				! ps_pen_paper_physics_program_triggers_valid( $library, $document ) ) {
				return ps_pen_paper_physics_program_error( __( 'Die Regel verwendet Quellen oder Regeln, die im Zielbereich nicht verfügbar sind. Übernimm zuerst diese Voraussetzungen oder passe die Regel an.', 'ps-pen-paper' ) );
			}
			if ( 'universe' === $target ) {
				$snapshots = ps_pen_paper_physics_program_snapshots( $program, $parent, $program_id );
				if ( is_wp_error( $snapshots ) ) { return $snapshots; }
				$after = $document; $after['revision']++; $after['physics_programs'] = $parent;
				$written = ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $document, $after,
					array_merge( $event, array( 'kind' => 'universe_saved' ) ), false );
			} else {
				$after = $source_local; $after['revision']++; $after['programs'] = $parent;
				$written = ps_pen_paper_write_document_event( $source_id, $source_id, '_pspp_physics', $source_local, $after, $event, false );
			}
			if ( is_wp_error( $written ) ) { return $written; }
			$left = $origin; $left['revision']++; unset( $left['programs'][ $program_id ] );
			$removed = ps_pen_paper_write_document_event( $campaign_id, $campaign_id, '_pspp_physics', $origin, $left, $event, false );
			return $removed;
		} );
	} );
}

function ps_pen_paper_render_physics_promotion( $campaign, $page_id, $id, $scope ) {
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	$local = ps_pen_paper_scoped_physics( (int) $campaign->ID );
	if ( is_wp_error( $link ) || is_wp_error( $local ) || ! $link['universe_id'] || ! in_array( $scope, array( 'round', 'campaign' ), true ) ) { return; }
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $round ) || ! isset( $local['programs'][ $id ] ) ) { return; }
	$source = $round ? ps_pen_paper_get_campaign( $round['source_id'] ) : $campaign;
	$targets = array();
	if ( $round && $source && ps_pen_paper_can_manage_campaign( $source ) ) { $targets['campaign'] = __( 'In die Kampagne übernehmen', 'ps-pen-paper' ); }
	if ( ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $link['universe_id'] ) ) ) { $targets['universe'] = __( 'Ins Universum übernehmen', 'ps-pen-paper' ); }
	foreach ( $targets as $target => $caption ) {
		ps_pen_paper_form_start( 'promote_physics_rule', 'pspp_campaign_' . $campaign->ID, $campaign->ID, $page_id );
		?>
		<input type="hidden" name="program_id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="target" value="<?php echo esc_attr( $target ); ?>">
		<input type="hidden" name="local_revision" value="<?php echo esc_attr( $local['revision'] ); ?>">
		<input type="hidden" name="rules_complete" value="complete">
		<button type="submit"><?php echo esc_html( $caption ); ?></button>
		<p><?php esc_html_e( 'Die Regel wird verschoben, behält ihre Kennung und gilt danach im größeren Bereich. Quellen und aufgerufene Regeln müssen dort verfügbar sein.', 'ps-pen-paper' ); ?></p>
		</form>
		<?php
	}
}
