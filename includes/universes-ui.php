<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/character-policy-ui.php';

function ps_pen_paper_handle_universe_lifecycle_action() {
	$id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	if ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) {
		ps_pen_paper_fail( __( 'Die Spielbereich-Seite ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
	}
	check_admin_referer( 'pspp_campaign_' . $id );
	if ( 'delete' === ps_pen_paper_posted_text( 'lifecycle_action' ) ) {
		$result = ps_pen_paper_permanently_delete( $id, 'pspp_universe', ps_pen_paper_posted_text( 'universe_revision' ),
			ps_pen_paper_posted_text( 'lifecycle_confirmation' ), 'confirmed' === ps_pen_paper_posted_text( 'delete_campaigns' ),
			'confirmed' === ps_pen_paper_posted_text( 'delete_backups' ), 'confirmed' === ps_pen_paper_posted_text( 'detach_wiki' ),
			'confirmed' === ps_pen_paper_posted_text( 'preserve_chat' ) );
		if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
		wp_safe_redirect( $page_id ? ps_pen_paper_dashboard_url( 'universes', $page_id ) : admin_url( 'admin.php?page=ps-pen-paper-universes' ) );
		exit;
	}
	$result = ps_pen_paper_change_universe_lifecycle( $id, ps_pen_paper_posted_text( 'lifecycle_action' ),
		ps_pen_paper_posted_text( 'universe_revision' ), ps_pen_paper_posted_text( 'lifecycle_children' ), ps_pen_paper_posted_text( 'lifecycle_confirmation' ) );
	if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
	wp_safe_redirect( add_query_arg( 'pspp_notice', 'universe_saved', ps_pen_paper_universe_url( $id, $page_id ) ) );
	exit;
}

function ps_pen_paper_render_universe_lifecycle( $universe, $document, $page_id ) {
	$status = $document['lifecycle']['status'] ?? 'active';
	$labels = array( 'active' => __( 'Aktiv', 'ps-pen-paper' ), 'draft' => __( 'Entwurf', 'ps-pen-paper' ), 'trash' => __( 'Papierkorb', 'ps-pen-paper' ) );
	$actions = 'trash' === $status ? array( 'restore' => __( 'Universum wiederherstellen', 'ps-pen-paper' ), 'delete' => __( 'Universum endgültig löschen', 'ps-pen-paper' ) ) :
		array( 'active' === $status ? 'draft' : 'publish' => 'active' === $status ? __( 'Als Entwurf zurückziehen', 'ps-pen-paper' ) : __( 'Universum freigeben', 'ps-pen-paper' ),
			'trash' => __( 'Universum in den Papierkorb', 'ps-pen-paper' ) );
	?><section class="pspp-card"><h3><?php esc_html_e( 'Universumsstatus', 'ps-pen-paper' ); ?></h3>
	<p><?php echo esc_html( $labels[ $status ] ); ?></p>
	<?php foreach ( $actions as $action => $label ) :
		ps_pen_paper_form_start( 'change_universe_lifecycle', 'pspp_campaign_' . $universe->ID, $universe->ID, $page_id ); ?>
		<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
		<input type="hidden" name="lifecycle_action" value="<?php echo esc_attr( $action ); ?>">
		<?php if ( 'trash' === $action ) : ?>
			<p><label><input type="radio" name="lifecycle_children" value="keep" required> <?php esc_html_e( 'Kampagnen behalten und Universumsabhängigkeiten weiterhin nutzen', 'ps-pen-paper' ); ?></label><br>
			<label><input type="radio" name="lifecycle_children" value="trash" required> <?php esc_html_e( 'Kampagnen und Spielrunden mit in den Papierkorb verschieben', 'ps-pen-paper' ); ?></label></p>
			<p><label><input type="checkbox" name="lifecycle_confirmation" value="confirmed" required> <?php esc_html_e( 'Ich bestätige das Verschieben in den Papierkorb.', 'ps-pen-paper' ); ?></label></p>
		<?php elseif ( 'draft' === $action ) : ?>
			<p><?php esc_html_e( 'Kampagnen und Universumsinhalte sind dann nur für berechtigte Leitungen und die Administration sichtbar.', 'ps-pen-paper' ); ?></p>
		<?php elseif ( 'restore' === $action ) : ?>
			<p><?php esc_html_e( 'Mitverschobene Kampagnen und Spielrunden erhalten ihren vorherigen Status zurück.', 'ps-pen-paper' ); ?></p>
		<?php elseif ( 'delete' === $action ) : ?>
			<p role="alert"><?php esc_html_e( 'Die endgültige Löschung ist noch nicht für produktive Daten freigegeben: Die Abstimmung mit PS Chat und anderen Erweiterungen ist nicht abgeschlossen.', 'ps-pen-paper' ); ?></p>
			<p><?php esc_html_e( 'Universumsdaten einschließlich Kapiteln, Basisbögen und Bildern werden unwiderruflich gelöscht. Erhaltene Kampagnen benötigen das Universum weiterhin. PS-Wiki-Artikel, PS-Events-Termine und Benutzerkonten bleiben erhalten.', 'ps-pen-paper' ); ?></p>
			<p><label><input type="checkbox" name="delete_campaigns" value="confirmed"> <?php esc_html_e( 'Auch zugeordnete Kampagnen und Spielrunden im Papierkorb einschließlich aller zugehörigen Spielrunden und Spielstände endgültig löschen.', 'ps-pen-paper' ); ?></label></p>
			<p><label><input type="checkbox" name="delete_backups" value="confirmed"> <?php esc_html_e( 'Auch geschützte Wiederherstellungssicherungen dieser Inhalte endgültig löschen.', 'ps-pen-paper' ); ?></label></p>
			<p><label><input type="checkbox" name="detach_wiki" value="confirmed"> <?php esc_html_e( 'Verknüpfungen zu PS-Wiki-Artikeln lösen; die Artikel und ihre Inhalte bleiben im Wiki erhalten und werden nicht weiter synchronisiert.', 'ps-pen-paper' ); ?></label></p>
			<p><label><input type="checkbox" name="preserve_chat" value="confirmed"> <?php esc_html_e( 'Zugehörige Chatverläufe und Dateien in PS Chat behalten. Sie werden nicht gelöscht und sind danach nicht mehr über diese Spieltische erreichbar.', 'ps-pen-paper' ); ?></label></p>
			<p><label><input type="checkbox" name="lifecycle_confirmation" value="confirmed" required> <?php esc_html_e( 'Ich bestätige das endgültige Löschen dieses Universums.', 'ps-pen-paper' ); ?></label></p>
		<?php endif; ?>
		<button type="submit"><?php echo esc_html( $label ); ?></button></form>
	<?php endforeach; ?></section><?php
}

function ps_pen_paper_handle_universe_time_action() {
	$id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	if ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) {
		ps_pen_paper_fail( __( 'Die Spielbereich-Seite ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
	}
	check_admin_referer( 'pspp_campaign_' . $id );
	$result = ps_pen_paper_save_universe_time( $id, isset( $_POST['universe_time'] ) ? wp_unslash( $_POST['universe_time'] ) : null,
		ps_pen_paper_posted_text( 'universe_revision' ), ps_pen_paper_posted_text( 'pspp_scope_epoch' ) );
	if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
	$url = ps_pen_paper_settings_return_url( $id, $page_id, 'world' );
	wp_safe_redirect( add_query_arg( 'pspp_notice', 'universe_saved', $url ?: ps_pen_paper_universe_url( $id, $page_id, 0, 'settings' ) ) );
	exit;
}

function ps_pen_paper_render_universe_time( $universe, $document, $page_id ) {
	$clock = $document['time'] ?? null;
	$units = array(); $cycles = array(); $position = null;
	if ( null !== $clock ) {
		$current = ps_pen_paper_universe_time_read( $clock, time() );
		if ( is_wp_error( $current ) ) {
			echo '<p role="alert">' . esc_html( $current->get_error_message() ) . ' ' .
				esc_html__( 'Bitte gib eine neue Zeit ein.', 'ps-pen-paper' ) . '</p>';
		} else {
			$position = ps_pen_paper_universe_time_position( $clock, $current['tick'] );
			if ( is_wp_error( $position ) ) { echo '<p role="alert">' . esc_html( $position->get_error_message() ) . '</p>'; return; }
		}
		foreach ( $clock['units'] as $unit ) {
			$units[] = $unit['name'] . ( null === $unit['length'] ? '' : ' | ' . $unit['length'] );
		}
		foreach ( $clock['cycles'] as $cycle ) {
			$cycles[] = implode( ' | ', array( $cycle['name'], $cycle['unit'], $cycle['length'], $cycle['offset'] ) );
		}
	}
	ps_pen_paper_form_start( 'save_universe_time', 'pspp_campaign_' . $universe->ID, $universe->ID, $page_id );
	?>
	<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
	<?php if ( null !== $position ) : ?>
		<p><?php esc_html_e( 'Aktuelle Universumszeit:', 'ps-pen-paper' ); ?>
		<?php foreach ( $clock['units'] as $index => $unit ) : ?>
			<?php echo esc_html( $unit['name'] . ': ' . $position['units'][ $index ] . ' ' ); ?>
		<?php endforeach; ?></p>
		<?php if ( $position['cycles'] ) : ?><p><?php foreach ( $position['cycles'] as $name => $value ) { echo esc_html( $name . ': ' . $value . ' ' ); } ?></p><?php endif; ?>
	<?php endif; ?>
	<p><?php esc_html_e( 'Eine Einheit je Zeile, von klein nach groß: Name | Anzahl bis zur nächsten Einheit. Die größte Einheit hat keine Anzahl. Beispiel: Stunde | 24, dann Tag | 30, dann Monat | 12, zuletzt Jahr; jede Angabe steht in einer eigenen Zeile.', 'ps-pen-paper' ); ?></p>
	<p><label><?php esc_html_e( 'Zeiteinheiten', 'ps-pen-paper' ); ?><br>
		<textarea name="universe_time[units]" rows="5" class="large-text" required><?php echo esc_textarea( implode( "\n", $units ) ); ?></textarea></label></p>
	<p><label><?php esc_html_e( 'Zusätzliche Zyklen (optional): Name | Einheit | Länge | Verschiebung, je ein Zyklus pro Zeile', 'ps-pen-paper' ); ?><br>
		<textarea name="universe_time[cycles]" rows="3" class="large-text"><?php echo esc_textarea( implode( "\n", $cycles ) ); ?></textarea></label></p>
	<p><label><?php esc_html_e( 'Neue Zeit (optional): Werte von klein nach groß, durch | getrennt. Leer lassen, um die aktuelle Zeit beizubehalten.', 'ps-pen-paper' ); ?><br>
		<input name="universe_time[position]" type="text" class="regular-text"></label></p>
	<p><?php esc_html_e( 'Die Werte beginnen bei 0; die größte Einheit darf negativ sein. Beim Ändern der Einheiten bleibt die Zahl der kleinsten Einheiten unverändert, sofern keine neue Zeit eingegeben wird.', 'ps-pen-paper' ); ?></p>
	<p><label><?php esc_html_e( 'Echtzeitsynchronisierung: kleinste Einheiten', 'ps-pen-paper' ); ?>
		<input name="universe_time[numerator]" type="number" min="0" max="1000000" value="<?php echo esc_attr( $clock['rate']['numerator'] ?? 0 ); ?>" required></label>
		<label><?php esc_html_e( 'pro Echtzeitsekunden', 'ps-pen-paper' ); ?>
		<input name="universe_time[denominator]" type="number" min="1" max="1000000" value="<?php echo esc_attr( $clock['rate']['denominator'] ?? 1 ); ?>" required></label></p>
	<p><?php esc_html_e( 'Bei 0 läuft die Zeit nur durch manuelles Stellen. Physikregeln können Zeitwerte bei unterstützten Ereignissen lesen; Zeitfortschritt löst noch keine Regeln automatisch aus.', 'ps-pen-paper' ); ?></p>
	<button type="submit"><?php esc_html_e( 'Universumszeit speichern', 'ps-pen-paper' ); ?></button></form>
	<?php
}

function ps_pen_paper_chapter_preview_action( $universe_id, $campaign_id, $chapter, $universe_revision, $link_revision, $universe_epoch ) {
	return 'pspp_chapter_preview:' . implode( ':', array( $universe_id, $campaign_id, $chapter, $universe_revision, $link_revision, $universe_epoch ) );
}

function ps_pen_paper_handle_universe_chapter_action( $operation ) {
	$scope_id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	if ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) {
		ps_pen_paper_fail( __( 'Die Spielbereich-Seite ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
	}
	check_admin_referer( 'pspp_campaign_' . $scope_id );
	if ( 'complete' !== ps_pen_paper_posted_text( 'chapter_complete' ) ) { ps_pen_paper_fail( __( 'Das Kapitelformular wurde nicht vollständig übertragen.', 'ps-pen-paper' ) ); }
	if ( 'change_universe_chapter_lifecycle' === $operation ) {
		$universe_id = $scope_id;
		$action = ps_pen_paper_posted_text( 'chapter_action' );
		if ( 'trash' === $action && 'confirmed' !== ps_pen_paper_posted_text( 'chapter_confirmation' ) ) {
			ps_pen_paper_fail( __( 'Bitte bestätige das Verschieben des Kapitels in den Papierkorb.', 'ps-pen-paper' ) );
		}
		if ( 'delete' === $action && 'confirmed' !== ps_pen_paper_posted_text( 'chapter_confirmation' ) ) {
			ps_pen_paper_fail( __( 'Bitte bestätige das endgültige Löschen des Kapitels.', 'ps-pen-paper' ) );
		}
		$result = ps_pen_paper_change_universe_chapter_lifecycle( $universe_id, ps_pen_paper_posted_text( 'chapter_id' ),
			$action, ps_pen_paper_posted_text( 'universe_revision' ), ps_pen_paper_posted_text( 'chapter_children' ), ps_pen_paper_posted_text( 'chapter_confirmation' ) );
	} elseif ( 'save_universe_chapter' === $operation ) {
		$universe_id = $scope_id;
		$result = ps_pen_paper_save_universe_chapter( $universe_id, ps_pen_paper_posted_text( 'chapter_id' ),
			ps_pen_paper_posted_text( 'chapter_name' ), ps_pen_paper_posted_text( 'chapter_tags' ), ps_pen_paper_posted_text( 'universe_revision' ) );
	} else {
		$universe_id = ps_pen_paper_posted_id( 'universe_id' );
		if ( 'confirmed' !== ps_pen_paper_posted_text( 'chapter_confirmation' ) ) {
			ps_pen_paper_show_chapter_assignment_preview( $universe_id, $scope_id, $page_id );
		}
		$preview_action = ps_pen_paper_chapter_preview_action( $universe_id, $scope_id, ps_pen_paper_posted_text( 'chapter_id' ),
			ps_pen_paper_posted_text( 'universe_revision' ), ps_pen_paper_posted_text( 'link_revision' ), ps_pen_paper_posted_text( 'universe_epoch' ) );
		if ( ! wp_verify_nonce( ps_pen_paper_posted_text( 'chapter_preview_nonce' ), $preview_action ) ) {
			ps_pen_paper_fail( __( 'Die Vorschau ist nicht mehr gültig. Bitte prüfe die Kapitelzuordnung erneut.', 'ps-pen-paper' ) );
		}
		$result = ps_pen_paper_set_campaign_chapter( $universe_id, $scope_id, ps_pen_paper_posted_text( 'chapter_id' ),
			ps_pen_paper_posted_text( 'universe_revision' ), ps_pen_paper_posted_text( 'link_revision' ), ps_pen_paper_posted_text( 'universe_epoch' ) );
	}
	if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
	wp_safe_redirect( add_query_arg( 'pspp_notice', 'universe_chapter_saved', ps_pen_paper_universe_url( $universe_id, $page_id, 0, 'chapters' ) ) . '#pspp-universe-chapters' );
	exit;
}

function ps_pen_paper_show_chapter_assignment_preview( $universe_id, $campaign_id, $page_id ) {
	$universe = ps_pen_paper_get_universe( $universe_id );
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	if ( ! ps_pen_paper_can_manage_universe( $universe ) || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		ps_pen_paper_fail( __( 'Du musst das Universum und die Kampagne verwalten dürfen.', 'ps-pen-paper' ) );
	}
	$document = ps_pen_paper_universe_document( $universe_id );
	$link = ps_pen_paper_get_universe_link( $campaign_id );
	$epoch = ps_pen_paper_scope_epoch( $universe_id );
	foreach ( array( $document, $link, $epoch ) as $value ) {
		if ( is_wp_error( $value ) ) { ps_pen_paper_fail( $value->get_error_message() ); }
	}
	$chapter = ps_pen_paper_posted_text( 'chapter_id' );
	$previous = $link['chapter'] ?? '';
	if ( (int) $link['universe_id'] !== $universe_id || $previous === $chapter ||
		( '' !== $chapter && ( ! isset( $document['chapters'][ $chapter ] ) ||
			'active' !== ps_pen_paper_chapter_status( $document['chapters'][ $chapter ] ) ) ) ||
		(string) $document['revision'] !== ps_pen_paper_posted_text( 'universe_revision' ) ||
		(string) $link['revision'] !== ps_pen_paper_posted_text( 'link_revision' ) ||
		$epoch !== ps_pen_paper_posted_text( 'universe_epoch' ) ) {
		ps_pen_paper_fail( __( 'Kapitel oder Zuordnung wurden geändert oder nicht geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
	}
	$changes = ps_pen_paper_chapter_rule_changes( $document, $previous, $chapter );
	$none = __( 'Ohne Kapitel', 'ps-pen-paper' );
	$previous_name = '' === $previous ? $none : ( $document['chapters'][ $previous ]['name'] ?? __( 'Nicht verfügbares Kapitel', 'ps-pen-paper' ) );
	ob_start();
	?>
	<h1><?php esc_html_e( 'Kapitelzuordnung prüfen', 'ps-pen-paper' ); ?></h1>
	<p><?php echo esc_html( $campaign->post_title . ': ' . $previous_name . ' → ' . ( '' === $chapter ? $none : $document['chapters'][ $chapter ]['name'] ) ); ?></p>
	<p><?php esc_html_e( 'Die Übersicht betrifft die automatische Geltung der Universumsphysik. Ausdrückliche Regelaufrufe und gespeicherte Spielstände bleiben unverändert.', 'ps-pen-paper' ); ?></p>
	<?php if ( $changes ) : ?>
		<ul><?php foreach ( $changes as $change ) : ?>
			<li><?php echo esc_html( $change['name'] . ': ' . ( $change['active'] ? __( 'wird für die automatische Auslösung freigegeben', 'ps-pen-paper' ) : __( 'gilt nicht mehr für die automatische Auslösung', 'ps-pen-paper' ) ) ); ?></li>
		<?php endforeach; ?></ul>
	<?php else : ?>
		<p><?php esc_html_e( 'Keine kapitelabhängige Regel ändert ihre automatische Geltung.', 'ps-pen-paper' ); ?></p>
	<?php endif; ?>
	<?php ps_pen_paper_form_start( 'set_campaign_chapter', 'pspp_campaign_' . $campaign_id, $campaign_id, $page_id ); ?>
		<input type="hidden" name="universe_id" value="<?php echo esc_attr( $universe_id ); ?>">
		<input type="hidden" name="chapter_preview_nonce" value="<?php echo esc_attr( wp_create_nonce( ps_pen_paper_chapter_preview_action( $universe_id, $campaign_id, $chapter, (string) $document['revision'], (string) $link['revision'], $epoch ) ) ); ?>">
		<input type="hidden" name="universe_epoch" value="<?php echo esc_attr( $epoch ); ?>">
		<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
		<input type="hidden" name="link_revision" value="<?php echo esc_attr( $link['revision'] ); ?>">
		<input type="hidden" name="chapter_complete" value="complete">
		<input type="hidden" name="chapter_id" value="<?php echo esc_attr( $chapter ); ?>">
		<p><label><input type="checkbox" name="chapter_confirmation" value="confirmed" required> <?php esc_html_e( 'Ich habe die Auswirkungen geprüft und bestätige die Zuordnung.', 'ps-pen-paper' ); ?></label></p>
		<button type="submit"><?php esc_html_e( 'Zuordnung bestätigen', 'ps-pen-paper' ); ?></button>
	</form>
	<p><a href="<?php echo esc_url( ps_pen_paper_universe_url( $universe_id, $page_id, 0, 'chapters' ) . '#pspp-universe-chapters' ); ?>"><?php esc_html_e( 'Abbrechen', 'ps-pen-paper' ); ?></a></p>
	<?php
	$html = ob_get_clean();
	wp_die( $html, __( 'Kapitelzuordnung prüfen', 'ps-pen-paper' ), array( 'response' => 200 ) );
	exit;
}

function ps_pen_paper_render_universe_chapters( $universe, $document, $campaigns, $page_id ) {
	$chapters = $document['chapters'] ?? array();
	$epoch = ps_pen_paper_scope_epoch( $universe->ID );
	if ( is_wp_error( $epoch ) ) { echo '<p role="alert">' . esc_html( $epoch->get_error_message() ) . '</p>'; return; }
	$trashed = array(); $statuses = array();
	$campaigns = array_values( array_filter( $campaigns, static function ( $campaign ) use ( &$trashed, &$statuses ) {
		$state = ps_pen_paper_campaign_lifecycle( (int) $campaign->ID );
		if ( is_wp_error( $state ) ) { echo '<p role="alert">' . esc_html( $state->get_error_message() ) . '</p>'; return false; }
		$statuses[ $campaign->ID ] = $state['status'];
		if ( 'trash' === $state['status'] ) { $trashed[] = $campaign; return false; }
		return true;
	} ) );
	?>
	<h3><?php esc_html_e( 'Universumskapitel & Kampagnen', 'ps-pen-paper' ); ?></h3>
	<p><?php esc_html_e( 'Diese Kapitel ordnen Kampagnen im Universum. Kapitel und Szenen innerhalb einer Kampagne bleiben unverändert.', 'ps-pen-paper' ); ?></p>
	<?php foreach ( $chapters as $id => $chapter ) : ?>
		<section class="pspp-card" id="<?php echo esc_attr( 'pspp-universe-chapter-' . $id ); ?>">
			<h4><?php echo esc_html( $chapter['name'] ); ?></h4>
			<?php $chapter_status = ps_pen_paper_chapter_status( $chapter ); ?>
			<?php if ( 'active' !== $chapter_status ) : ?><p><strong><?php echo esc_html( 'draft' === $chapter_status ? __( 'Entwurf', 'ps-pen-paper' ) : __( 'Im Papierkorb', 'ps-pen-paper' ) ); ?></strong></p><?php endif; ?>
			<p><?php echo esc_html( implode( ', ', $chapter['tags'] ) ); ?></p>
			<details><summary><?php esc_html_e( 'Kapitel bearbeiten', 'ps-pen-paper' ); ?></summary>
			<?php ps_pen_paper_render_universe_chapter_form( $universe, $document, $page_id, $id, $chapter ); ?>
			</details>
			<ul>
				<?php foreach ( $campaigns as $campaign ) :
					$link = ps_pen_paper_get_universe_link( $campaign->ID );
					if ( is_wp_error( $link ) ) { echo '<li role="alert">' . esc_html( $link->get_error_message() ) . '</li>'; continue; }
					if ( ( $link['chapter'] ?? '' ) !== $id ) { continue; }
					?><li><a href="<?php echo esc_url( ps_pen_paper_universe_campaign_url( $campaign, $page_id ) ); ?>"><?php echo esc_html( $campaign->post_title ); ?></a>
					<?php if ( 'draft' === $statuses[ $campaign->ID ] ) { echo ' — ' . esc_html__( 'Entwurf', 'ps-pen-paper' ); } ?></li>
				<?php endforeach; ?>
			</ul>
			<?php ps_pen_paper_render_chapter_lifecycle( $universe, $document, $page_id, $id, $chapter ); ?>
		</section>
	<?php endforeach; ?>
	<section class="pspp-card">
		<h4><?php esc_html_e( 'Ohne Kapitel', 'ps-pen-paper' ); ?></h4>
		<ul>
			<?php foreach ( $campaigns as $campaign ) :
				$link = ps_pen_paper_get_universe_link( $campaign->ID );
				if ( is_wp_error( $link ) ) { echo '<li role="alert">' . esc_html( $link->get_error_message() ) . '</li>'; continue; }
				if ( isset( $link['chapter'] ) && isset( $chapters[ $link['chapter'] ] ) ) { continue; }
				?><li><a href="<?php echo esc_url( ps_pen_paper_universe_campaign_url( $campaign, $page_id ) ); ?>"><?php echo esc_html( $campaign->post_title ); ?></a>
					<?php if ( 'draft' === $statuses[ $campaign->ID ] ) { echo ' — ' . esc_html__( 'Entwurf', 'ps-pen-paper' ); } ?>
					<?php if ( isset( $link['chapter'] ) ) { echo ' — ' . esc_html__( 'Gespeichertes Kapitel nicht verfügbar; bitte Zuordnung prüfen.', 'ps-pen-paper' ); } ?></li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php if ( $trashed ) : ?>
		<section class="pspp-card">
			<h4><?php esc_html_e( 'Papierkorb für Kampagnen', 'ps-pen-paper' ); ?></h4>
			<p><?php esc_html_e( 'Öffne eine Kampagne, um sie wiederherzustellen.', 'ps-pen-paper' ); ?></p>
			<ul><?php foreach ( $trashed as $campaign ) : ?>
				<li><a href="<?php echo esc_url( ps_pen_paper_universe_campaign_url( $campaign, $page_id ) ); ?>"><?php echo esc_html( $campaign->post_title ); ?></a></li>
			<?php endforeach; ?></ul>
		</section>
	<?php endif; ?>
	<details class="pspp-fold"><summary><?php esc_html_e( 'Neues Universumskapitel', 'ps-pen-paper' ); ?></summary>
		<?php ps_pen_paper_render_universe_chapter_form( $universe, $document, $page_id, '', array( 'name' => '', 'tags' => array() ) ); ?>
	</details>
	<?php if ( ps_pen_paper_can_create_campaign() ) : ?>
		<details class="pspp-fold"><summary><?php esc_html_e( 'Neue Kampagne in diesem Universum', 'ps-pen-paper' ); ?></summary>
			<p><?php esc_html_e( 'Nach dem Erstellen kannst du die Kampagne hier einem Kapitel zuordnen.', 'ps-pen-paper' ); ?></p>
			<?php ps_pen_paper_render_campaign_create_form( $page_id, $universe->ID ); ?>
		</details>
	<?php endif; ?>
	<?php ps_pen_paper_render_physics_applicability( $universe, $document, $page_id ); ?>
	<h4><?php esc_html_e( 'Kampagnen und Spielrunden einem Kapitel zuordnen', 'ps-pen-paper' ); ?></h4>
	<p><?php esc_html_e( 'Eine Zuordnung ändert weder Kampagneninhalte noch Mitgliedschaften. Nur Kampagnen und Spielrunden, die du auch verwalten darfst, können hier umsortiert werden.', 'ps-pen-paper' ); ?></p>
	<?php
	$assignable = $campaigns;
	foreach ( $campaigns as $source ) {
		if ( ! ps_pen_paper_can_manage_campaign( $source ) ) { continue; }
		$rounds = ps_pen_paper_play_rounds( $source );
		if ( is_wp_error( $rounds ) ) { echo '<p role="alert">' . esc_html( $rounds->get_error_message() ) . '</p>'; continue; }
		foreach ( $rounds as $round ) {
			$visible = ps_pen_paper_get_campaign( (int) $round['post']->ID );
			if ( $visible ) { $assignable[] = $visible; }
		}
	}
	foreach ( $assignable as $campaign ) :
		if ( ! ps_pen_paper_can_manage_campaign( $campaign ) ) { continue; }
		$link = ps_pen_paper_get_universe_link( $campaign->ID );
		if ( is_wp_error( $link ) ) { echo '<p role="alert">' . esc_html( $link->get_error_message() ) . '</p>'; continue; }
		ps_pen_paper_form_start( 'set_campaign_chapter', 'pspp_campaign_' . $campaign->ID, $campaign->ID, $page_id );
		?>
		<input type="hidden" name="universe_id" value="<?php echo esc_attr( $universe->ID ); ?>">
		<input type="hidden" name="universe_epoch" value="<?php echo esc_attr( $epoch ); ?>">
		<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
		<input type="hidden" name="link_revision" value="<?php echo esc_attr( $link['revision'] ); ?>">
		<input type="hidden" name="chapter_complete" value="complete">
		<label><?php echo esc_html( $campaign->post_title ); ?>
			<select name="chapter_id">
				<option value=""><?php esc_html_e( 'Ohne Kapitel', 'ps-pen-paper' ); ?></option>
				<?php foreach ( $chapters as $id => $chapter ) : if ( 'active' !== ps_pen_paper_chapter_status( $chapter ) && ( $link['chapter'] ?? '' ) !== $id ) { continue; } ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( $link['chapter'] ?? '', $id ); ?>><?php echo esc_html( $chapter['name'] ); ?></option><?php endforeach; ?>
			</select>
		</label>
		<button type="submit"><?php esc_html_e( 'Zuordnung prüfen', 'ps-pen-paper' ); ?></button></form>
	<?php endforeach; ?>
	<?php
}

function ps_pen_paper_render_chapter_lifecycle( $universe, $document, $page_id, $id, $chapter ) {
	$status = ps_pen_paper_chapter_status( $chapter );
	$actions = 'trash' === $status ? array( 'restore' => __( 'Kapitel wiederherstellen', 'ps-pen-paper' ), 'delete' => __( 'Kapitel endgültig löschen', 'ps-pen-paper' ) ) :
		array( 'active' === $status ? 'draft' : 'publish' => 'active' === $status ? __( 'Als Entwurf zurückziehen', 'ps-pen-paper' ) : __( 'Kapitel freigeben', 'ps-pen-paper' ),
			'trash' => __( 'Kapitel in den Papierkorb', 'ps-pen-paper' ) );
	foreach ( $actions as $action => $label ) {
		ps_pen_paper_form_start( 'change_universe_chapter_lifecycle', 'pspp_campaign_' . $universe->ID, $universe->ID, $page_id );
		?>
		<input type="hidden" name="chapter_complete" value="complete">
		<input type="hidden" name="chapter_id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
		<input type="hidden" name="chapter_action" value="<?php echo esc_attr( $action ); ?>">
		<?php if ( 'trash' === $action ) : ?>
			<p><?php esc_html_e( 'Beim Mitlöschen werden zugeordnete Kampagnen und Spielrunden in ihren Papierkorb verschoben. Du benötigst dafür Verwaltungsrechte für alle betroffenen Einträge.', 'ps-pen-paper' ); ?></p>
			<p><label><input type="radio" name="chapter_children" value="trash" required> <?php esc_html_e( 'Zugeordnete Kampagnen und Spielrunden mit in den Papierkorb verschieben', 'ps-pen-paper' ); ?></label><br>
			<label><input type="radio" name="chapter_children" value="keep" required> <?php esc_html_e( 'Kampagnen behalten: zuerst alle Zuordnungen einzeln ändern und die Regeländerungen prüfen', 'ps-pen-paper' ); ?></label></p>
			<p><label><input type="checkbox" name="chapter_confirmation" value="confirmed" required> <?php esc_html_e( 'Ich bestätige das Verschieben in den Papierkorb.', 'ps-pen-paper' ); ?></label></p>
		<?php elseif ( 'draft' === $action ) : ?>
			<p><?php esc_html_e( 'Zugeordnete Kampagnen sind dann nur noch für ihre Leitungen und Administratoren sichtbar.', 'ps-pen-paper' ); ?></p>
		<?php elseif ( 'delete' === $action ) : ?>
			<p><?php esc_html_e( 'Das Kapitel wird unwiderruflich gelöscht. Zugeordnete Kampagnen und Spielrunden müssen zuerst neu zugeordnet und die Geltung betroffener Physikregeln geändert werden.', 'ps-pen-paper' ); ?></p>
			<p><label><input type="checkbox" name="chapter_confirmation" value="confirmed" required> <?php esc_html_e( 'Ich bestätige das endgültige Löschen dieses Kapitels.', 'ps-pen-paper' ); ?></label></p>
		<?php elseif ( 'restore' === $action ) : ?>
			<p><?php esc_html_e( 'Kampagnen und Spielrunden, die mit diesem Kapitel in den Papierkorb verschoben wurden, werden ebenfalls in ihren vorherigen Status zurückgesetzt.', 'ps-pen-paper' ); ?></p>
		<?php endif; ?>
		<button type="submit"><?php echo esc_html( $label ); ?></button></form>
		<?php
	}
}

function ps_pen_paper_render_universe_chapter_form( $universe, $document, $page_id, $id, $chapter ) {
	ps_pen_paper_form_start( 'save_universe_chapter', 'pspp_campaign_' . $universe->ID, $universe->ID, $page_id );
	?>
	<input type="hidden" name="chapter_id" value="<?php echo esc_attr( $id ); ?>">
	<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
	<input type="hidden" name="chapter_complete" value="complete">
	<p><label><?php esc_html_e( 'Kapitelname', 'ps-pen-paper' ); ?> <input name="chapter_name" value="<?php echo esc_attr( $chapter['name'] ); ?>" maxlength="200" required></label></p>
	<p><label><?php esc_html_e( 'Schlagwörter (durch Komma getrennt)', 'ps-pen-paper' ); ?> <input name="chapter_tags" value="<?php echo esc_attr( implode( ', ', $chapter['tags'] ) ); ?>"></label></p>
	<button type="submit"><?php esc_html_e( 'Kapitel speichern', 'ps-pen-paper' ); ?></button></form>
	<?php
}

function ps_pen_paper_handle_universe_action( $operation ) {
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	if ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) {
		ps_pen_paper_fail( __( 'Die Spielbereich-Seite ist nicht mehr verfügbar.', 'ps-pen-paper' ) );
	}
	$id = ps_pen_paper_posted_id( 'universe_id' );
	$revision = isset( $_POST['universe_revision'] ) ? $_POST['universe_revision'] : null;
	if ( 'save_universe' === $operation ) {
		check_admin_referer( 'pspp_universe_' . $id );
		if ( 'complete' !== ps_pen_paper_posted_text( 'universe_complete' ) ) {
			ps_pen_paper_fail( __( 'Das Universum wurde nicht vollständig übertragen. Es wurde nichts gespeichert.', 'ps-pen-paper' ) );
		}
		$result = ps_pen_paper_save_universe( $id, isset( $_POST['universe'] ) ? wp_unslash( $_POST['universe'] ) : null, $revision );
		$notice = 'universe_saved';
	} else {
		$campaign_id = ps_pen_paper_posted_id( 'campaign_id' );
		check_admin_referer( 'pspp_universe_link_' . $campaign_id );
		$result = ps_pen_paper_save_universe_link(
			$campaign_id, $id, isset( $_POST['link_revision'] ) ? $_POST['link_revision'] : null,
			$revision, ps_pen_paper_posted_text( 'link_confirmation' ),
			isset( $_POST['economy_mode'] ) ? ps_pen_paper_posted_text( 'economy_mode' ) : 'universe'
		);
		$notice = 'universe_linked';
	}
	if ( is_wp_error( $result ) ) {
		ps_pen_paper_fail( $result->get_error_message() );
	}
	$return_url = 'save_universe' === $operation ? ps_pen_paper_settings_return_url( $id, $page_id, 'world' ) : '';
	if ( 'link_universe' === $operation && 'campaign' === ps_pen_paper_posted_text( 'economy_return' ) ) {
		$return_url = ( $page_id ? ps_pen_paper_game_url( $page_id, $campaign_id ) : ps_pen_paper_admin_url( $campaign_id ) ) . '#pspp-settings';
		$notice = 'economy_linked';
	}
	wp_safe_redirect( add_query_arg( 'pspp_notice', $notice, $return_url ?: ps_pen_paper_dashboard_url( 'universes', $page_id ) ) );
	exit;
}

function ps_pen_paper_render_universe_form( $id, $document, $page_id ) {
	ps_pen_paper_form_start( 'save_universe', 'pspp_universe_' . $id, 0, $page_id );
	?>
		<input type="hidden" name="universe_id" value="<?php echo esc_attr( $id ); ?>">
		<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
		<p><label><?php esc_html_e( 'Name des Universums', 'ps-pen-paper' ); ?><br>
			<input name="universe[name]" type="text" class="regular-text" value="<?php echo esc_attr( $document['name'] ); ?>" required></label></p>
		<p><label><?php esc_html_e( 'Interne Weltbeschreibung', 'ps-pen-paper' ); ?><br>
			<textarea name="universe[description]" rows="4" class="large-text"><?php echo esc_textarea( $document['description'] ); ?></textarea></label></p>
		<p><label><?php esc_html_e( 'Welteinleitung für die Game-Lounge (optional)', 'ps-pen-paper' ); ?><br>
			<textarea name="universe[introduction]" rows="4" maxlength="20000" class="large-text"><?php echo esc_textarea( $document['introduction'] ?? '' ); ?></textarea></label></p>
		<p><?php esc_html_e( 'Diese Einleitung sehen alle angemeldeten Personen, denen dieses Universum angeboten wird. Keine Geheimnisse eintragen. Die interne Weltbeschreibung bleibt ausschließlich bei der Leitung.', 'ps-pen-paper' ); ?></p>
		<?php $design = $document['table_design'] ?? array( 'theme' => 'neutral', 'accent' => '' ); ?>
		<p><label><?php esc_html_e( 'Tischgestaltung', 'ps-pen-paper' ); ?><br>
			<select name="universe[table_theme]"><?php foreach ( ps_pen_paper_table_themes() as $slug => $theme ) : ?><option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $design['theme'], $slug ); ?>><?php echo esc_html( $theme['label'] ); ?></option><?php endforeach; ?></select></label>
			<label><?php esc_html_e( 'Akzentfarbe (optional, #rrggbb)', 'ps-pen-paper' ); ?> <input name="universe[table_accent]" type="text" pattern="#[0-9a-fA-F]{6}" maxlength="7" value="<?php echo esc_attr( $design['accent'] ); ?>" placeholder="#9a5b1c"></label></p>
		<input type="hidden" name="universe_complete" value="complete">
		<?php submit_button( $id ? __( 'Universum speichern', 'ps-pen-paper' ) : __( 'Universum erstellen', 'ps-pen-paper' ) ); ?>
	</form>
	<?php
}

function ps_pen_paper_render_universes( $page_id = 0 ) {
	if ( ! ps_pen_paper_can_access_site() ) {
		echo '<p role="alert">' . esc_html__( 'Du hast keinen Zugriff auf die Universumsverwaltung.', 'ps-pen-paper' ) . '</p>';
		return;
	}
	if ( isset( $_GET['pspp_universe'] ) ) {
		$id = ps_pen_paper_frontend_id( 'pspp_universe' );
		$universe = ! is_wp_error( $id ) && $id ? ps_pen_paper_get_universe( $id ) : null;
		if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) {
			echo '<p role="alert">' . esc_html__( 'Dieses Universum ist für dich nicht verfügbar.', 'ps-pen-paper' ) . '</p>';
			return;
		}
		ps_pen_paper_render_universe_characters( $universe, $page_id );
		return;
	}
	?>
	<h2><?php esc_html_e( 'Universen', 'ps-pen-paper' ); ?></h2>
	<p><?php esc_html_e( 'Fasse deine Kampagnen zu einer eigenen Welt zusammen. Beschreibung und Verwaltung bleiben der Universumsleitung und Administration vorbehalten. Eine Zuordnung gewährt keine zusätzlichen Kampagnen- oder Chat-Rechte.', 'ps-pen-paper' ); ?></p>
	<p><?php esc_html_e( 'Verwalte Regelvorlage und Basisbögen im Universum. Die Übernahme als gemeinsamer Stand oder unabhängige Kampagnenkopie erfolgt ausdrücklich; bestehende Kampagnen werden nicht automatisch umgestellt.', 'ps-pen-paper' ); ?></p>
	<?php ps_pen_paper_render_universe_link_preview( $page_id ); ?>
	<?php
	$universes = ps_pen_paper_get_universes();
	$campaigns = ps_pen_paper_get_campaigns();
	foreach ( $campaigns as $campaign ) {
		if ( ! ps_pen_paper_can_manage_campaign( $campaign ) ) { continue; }
		$link = ps_pen_paper_get_universe_link( $campaign->ID );
		if ( is_wp_error( $link ) ) {
			echo '<p role="alert">' . esc_html( $link->get_error_message() ) . '</p>';
		}
	}
	?>
	<?php if ( ! $universes ) : ?><p><?php esc_html_e( 'Du verwaltest noch kein Universum.', 'ps-pen-paper' ); ?></p><?php endif; ?>
	<?php foreach ( $universes as $universe ) :
		$document = ps_pen_paper_universe_document( $universe->ID );
		if ( is_wp_error( $document ) ) {
			echo '<p role="alert">' . esc_html( $document->get_error_message() ) . '</p>';
			continue;
		}
		?>
		<section class="pspp-card">
			<h3><?php echo esc_html( $document['name'] ); ?></h3>
			<p><a class="button" href="<?php echo esc_url( ps_pen_paper_universe_url( $universe->ID, $page_id ) ); ?>"><?php esc_html_e( 'Universum öffnen', 'ps-pen-paper' ); ?></a></p>
			<p class="pspp-multiline"><?php echo esc_html( $document['description'] ); ?></p>
			<h4><?php esc_html_e( 'Zugeordnete Kampagnen', 'ps-pen-paper' ); ?></h4>
			<ul>
				<?php $found = false; ?>
				<?php foreach ( $campaigns as $campaign ) :
					$link = ps_pen_paper_get_universe_link( $campaign->ID );
					if ( is_wp_error( $link ) || $link['universe_id'] !== $universe->ID || ! ps_pen_paper_can_view_campaign( $campaign ) ) { continue; }
					$found = true;
					?>
					<li><a href="<?php echo esc_url( $page_id ? ps_pen_paper_game_url( $page_id, $campaign->ID ) : ps_pen_paper_admin_url( $campaign->ID ) ); ?>"><?php echo esc_html( $campaign->post_title ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! $found ) : ?><p><?php esc_html_e( 'Keine für dich sichtbaren Kampagnen zugeordnet.', 'ps-pen-paper' ); ?></p><?php endif; ?>
			<details class="pspp-fold">
				<summary><?php esc_html_e( 'Universum bearbeiten', 'ps-pen-paper' ); ?></summary>
				<?php ps_pen_paper_render_universe_form( $universe->ID, $document, $page_id ); ?>
			</details>
			<details class="pspp-fold">
				<summary><?php esc_html_e( 'UI-Farben des Universums (optional)', 'ps-pen-paper' ); ?></summary>
				<?php ps_pen_paper_render_style_settings( $universe, $page_id ); ?>
			</details>
			<details class="pspp-fold">
				<summary><?php esc_html_e( 'Charaktervorgaben, Einladungen und Porträts', 'ps-pen-paper' ); ?></summary>
				<?php ps_pen_paper_render_character_policy( $universe, $page_id ); ?>
			</details>
			<details class="pspp-fold">
				<summary><?php esc_html_e( 'Änderungsverlauf des Universums', 'ps-pen-paper' ); ?></summary>
				<?php $log = ps_pen_paper_get_events( $universe ); ?>
				<?php if ( is_wp_error( $log ) ) : ?>
					<p role="alert"><?php echo esc_html( $log->get_error_message() ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Die letzten 20 Änderungen; Kampagnenzuordnungen stehen im jeweiligen Kampagnenprotokoll.', 'ps-pen-paper' ); ?></p>
					<?php foreach ( $log['events'] as $event ) : ?>
						<p><?php echo esc_html( $event['date'] . ' · ' . $event['actor_name'] ); ?></p>
						<?php ps_pen_paper_render_event_details( $event, $universe ); ?>
					<?php endforeach; ?>
				<?php endif; ?>
			</details>
		</section>
	<?php endforeach; ?>
	<?php if ( ps_pen_paper_can_create_campaign() ) : ?>
		<h3><?php esc_html_e( 'Neues Universum', 'ps-pen-paper' ); ?></h3>
		<?php ps_pen_paper_render_universe_form( 0, array( 'revision' => 0, 'name' => '', 'description' => '' ), $page_id ); ?>
	<?php endif; ?>
	<h3><?php esc_html_e( 'Historische Kampagnen ausdrücklich zuordnen oder Zuordnung ändern', 'ps-pen-paper' ); ?></h3>
	<p><?php esc_html_e( 'Nicht zugeordnete ältere Kampagnen bleiben vollständig erhalten. Wähle ihr Universum ausdrücklich; es wird niemals eines erfunden oder automatisch zugewiesen.', 'ps-pen-paper' ); ?></p>
	<p><?php esc_html_e( 'Du benötigst Verwaltungsrechte für die Kampagne und die beteiligten Universen. Zuerst wird eine Vorschau angezeigt; erst deine Bestätigung speichert die Zuordnung.', 'ps-pen-paper' ); ?></p>
	<form method="get" action="<?php echo esc_url( $page_id ? get_permalink( $page_id ) : admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="<?php echo $page_id ? 'pspp_view' : 'page'; ?>" value="<?php echo $page_id ? 'universes' : 'ps-pen-paper-universes'; ?>">
		<p><label><?php esc_html_e( 'Kampagne', 'ps-pen-paper' ); ?>
			<select name="pspp_link_campaign" required>
				<option value=""><?php esc_html_e( 'Kampagne auswählen', 'ps-pen-paper' ); ?></option>
				<?php foreach ( $campaigns as $campaign ) : ?>
					<?php if ( ps_pen_paper_can_manage_campaign( $campaign ) ) : ?><option value="<?php echo esc_attr( $campaign->ID ); ?>"><?php echo esc_html( $campaign->post_title ); ?></option><?php endif; ?>
				<?php endforeach; ?>
			</select></label></p>
		<p><label><?php esc_html_e( 'Zieluniversum', 'ps-pen-paper' ); ?>
			<select name="pspp_link_universe" required>
				<option value=""><?php esc_html_e( 'Universum auswählen', 'ps-pen-paper' ); ?></option>
				<?php foreach ( $universes as $universe ) :
					$document = ps_pen_paper_universe_document( $universe->ID );
					if ( is_wp_error( $document ) ) { continue; }
					?>
					<option value="<?php echo esc_attr( $universe->ID ); ?>"><?php echo esc_html( $document['name'] ); ?></option>
				<?php endforeach; ?>
			</select></label></p>
		<p><label><?php esc_html_e( 'Währung und Handelsregeln', 'ps-pen-paper' ); ?>
			<select name="pspp_link_economy">
				<option value="universe"><?php esc_html_e( 'Einstellungen des Zieluniversums verwenden', 'ps-pen-paper' ); ?></option>
				<option value="local"><?php esc_html_e( 'Lokale Währung und Handelsregeln behalten', 'ps-pen-paper' ); ?></option>
			</select></label></p>
		<p class="description"><?php esc_html_e( 'Mit lokalen Einstellungen bleiben bestehende Kampagnenkonten und Guthaben unverändert. Es werden keine Konten zusammengeführt oder Beträge umgerechnet. Gemeinsame Basisbögen müssen zuerst ausdrücklich unabhängig weitergeführt werden; gemeinsame Universumskonten benötigen weiterhin eine gesonderte Kontenmigration.', 'ps-pen-paper' ); ?></p>
		<?php submit_button( __( 'Zuordnung prüfen', 'ps-pen-paper' ), 'secondary' ); ?>
	</form>
	<?php
}

function ps_pen_paper_render_universe_link_preview( $page_id ) {
	if ( ! isset( $_GET['pspp_link_campaign'] ) ) {
		return;
	}
	$campaign_id = ps_pen_paper_frontend_id( 'pspp_link_campaign' );
	$universe_id = isset( $_GET['pspp_link_universe'] ) && '0' === $_GET['pspp_link_universe'] ? 0 : ps_pen_paper_frontend_id( 'pspp_link_universe' );
	$economy_mode = isset( $_GET['pspp_link_economy'] ) ? $_GET['pspp_link_economy'] : 'universe';
	$preview = is_wp_error( $campaign_id ) || is_wp_error( $universe_id ) || ! $campaign_id || ! isset( $_GET['pspp_link_universe'] )
		? new WP_Error( 'invalid_id', __( 'Die gewählte Zuordnung ist ungültig.', 'ps-pen-paper' ) )
		: ps_pen_paper_preview_universe_link( $campaign_id, $universe_id, $economy_mode );
	if ( is_wp_error( $preview ) ) {
		echo '<p role="alert">' . esc_html( $preview->get_error_message() ) . '</p>';
		return;
	}
	$none = __( 'Ohne Universum', 'ps-pen-paper' );
	?>
	<section class="pspp-card">
		<h3><?php esc_html_e( 'Vorschau der Zuordnung', 'ps-pen-paper' ); ?></h3>
		<p><strong><?php echo esc_html( $preview['campaign']->post_title ); ?></strong></p>
		<p><?php echo esc_html( ( $preview['source_universe']['name'] ? $preview['source_universe']['name'] : $none ) . ' → ' . ( $preview['universe']['name'] ? $preview['universe']['name'] : $none ) ); ?></p>
		<p><?php esc_html_e( 'Geändert wird ausschließlich die organisatorische Zuordnung. Regeln, Charakterkennungen, Werte, offene Freigaben, Würfe, Mitgliedschaften und Chat bleiben unverändert. Es werden keine Charaktere kopiert oder zusammengeführt.', 'ps-pen-paper' ); ?></p>
		<p><?php echo esc_html( 'local' === $economy_mode || ! $universe_id
			? __( 'Währung und Handelsregeln bleiben lokal bei der Kampagne. Vorhandene Konten und Guthaben werden nicht verändert.', 'ps-pen-paper' )
			: __( 'Die Kampagne verwendet die Währung und Handelsregeln des Zieluniversums. Lokale Einstellungen werden nicht gelöscht; bestehende Konten werden nicht automatisch übertragen.', 'ps-pen-paper' ) ); ?></p>
		<?php ps_pen_paper_form_start( 'link_universe', 'pspp_universe_link_' . $campaign_id, $campaign_id, $page_id ); ?>
			<input type="hidden" name="universe_id" value="<?php echo esc_attr( $universe_id ); ?>">
			<input type="hidden" name="universe_revision" value="<?php echo esc_attr( $preview['universe']['revision'] ); ?>">
			<input type="hidden" name="link_revision" value="<?php echo esc_attr( $preview['before']['revision'] ); ?>">
			<input type="hidden" name="economy_mode" value="<?php echo esc_attr( $economy_mode ); ?>">
			<p><label class="pspp-check"><input type="checkbox" name="link_confirmation" value="confirmed" required>
				<?php esc_html_e( 'Ich bestätige diese Zuordnung ohne Datenübernahme oder Rechteänderung.', 'ps-pen-paper' ); ?></label></p>
			<?php submit_button( __( 'Zuordnung bestätigen', 'ps-pen-paper' ) ); ?>
		</form>
	</section>
	<?php
}
