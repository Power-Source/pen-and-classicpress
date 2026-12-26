<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ps_pen_paper_render_table_sheet( $campaign, $page_id, $character_id = 0 ) {
	$management = ps_pen_paper_management_view( $page_id );
	$round = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $round ) ) { echo '<p role="alert">' . esc_html( $round->get_error_message() ) . '</p>'; return; }
	$participant = $round ? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
	if ( $participant && ! ( $management && ps_pen_paper_can_manage_campaign( $campaign ) ) ) { $character_id = $participant['character_id']; }
	if ( $character_id ) {
		if ( $management && ps_pen_paper_can_manage_campaign( $campaign ) ) {
			echo '<p><a href="' . esc_url( ps_pen_paper_game_url( $page_id, $campaign->ID ) . '#pspp-sheet' ) . '">' .
				esc_html__( 'Andere Charakterbögen öffnen', 'ps-pen-paper' ) . '</a></p>';
		}
		ps_pen_paper_render_characters( $campaign, $character_id, $page_id, '', 'game', (bool) $round );
		return;
	}
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	$characters = ps_pen_paper_get_characters( $campaign );
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	$universe = ! is_wp_error( $link ) && $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	$profile_creation = $universe && ps_pen_paper_community_available();
	$choices = array();
	$picker_args = array( 'pspp_campaign' => $campaign->ID );
	$view = ps_pen_paper_frontend_view();
	if ( $management && ! is_wp_error( $view ) && 'overview' !== $view ) { $picker_args['pspp_view'] = $view; }
	$has_own_character = false;
	foreach ( $characters as $character ) {
		if ( ! $management && (int) $character->post_author !== get_current_user_id() ) { continue; }
		if ( (int) $character->post_author === get_current_user_id() ) { $has_own_character = true; }
		$choices[] = array( 'scope' => $campaign, 'character' => $character, 'state' => ps_pen_paper_character_state( $campaign, $character ) );
	}
	?>
	<h2><?php echo esc_html( $management && ps_pen_paper_can_manage_campaign( $campaign ) ? __( 'Bögen & Freigaben', 'ps-pen-paper' ) : __( 'Mein Charakterbogen', 'ps-pen-paper' ) ); ?></h2>
	<p class="description"><?php esc_html_e( 'Nur du und die Spielleitung sehen deine Werte.', 'ps-pen-paper' ); ?></p>
	<?php ps_pen_paper_render_character_picker( $choices, get_permalink( $page_id ), 0, $picker_args ); ?>
	<?php if ( ! $has_own_character ) { ps_pen_paper_render_campaign_base_requests( $campaign, $page_id ); } ?>
	<?php if ( ! $characters && $rules['revision'] && ! $profile_creation ) : ?><p><?php echo esc_html( ps_pen_paper_can_edit_character( $campaign ) ? __( 'Dein erster Bogen wartet noch auf dich. Öffne unten „Neuen Charakter erstellen“.', 'ps-pen-paper' ) : __( 'In dieser Runde erstellt die Spielleitung deinen Charakter. Bitte wende dich an sie.', 'ps-pen-paper' ) ); ?></p><?php endif; ?>
	<?php if ( $rules['revision'] && ps_pen_paper_can_edit_character( $campaign ) && ! $profile_creation ) : ?>
		<details class="pspp-fold"><summary><?php esc_html_e( 'Neuen Charakter erstellen', 'ps-pen-paper' ); ?></summary>
			<?php ps_pen_paper_render_character_form( $campaign, $rules, null, $page_id, null, false, ! $management ); ?>
		</details>
	<?php elseif ( ! $rules['revision'] ) : ?>
		<p><?php esc_html_e( 'Die Spielleitung muss zuerst das Regelwerk einrichten.', 'ps-pen-paper' ); ?></p>
		<?php
		$source_rules = $universe ? ps_pen_paper_get_rules( $universe->ID ) : null;
		if ( $management && $source_rules && $source_rules['revision'] && ps_pen_paper_can_manage_campaign( $campaign ) && ps_pen_paper_can_manage_universe( $universe ) ) {
			ps_pen_paper_form_start( 'adopt_universe_rules', 'pspp_campaign_' . $campaign->ID, $campaign->ID, $page_id );
			echo '<input type="hidden" name="source_rules_revision" value="' . esc_attr( $source_rules['revision'] ) . '"><input type="hidden" name="pspp_table_adoption" value="1"><button name="context_confirmation" value="confirmed">' . esc_html__( 'Regeln dieses Universums übernehmen', 'ps-pen-paper' ) . '</button></form>';
		}
		?>
	<?php endif; ?>
	<?php
}

function ps_pen_paper_render_table_character_status( $campaign, $participant ) {
	if ( ! $participant ) { return; }
	$character = ps_pen_paper_get_character( $campaign, $participant['character_id'] );
	if ( ! $character || (int) $character->post_author !== get_current_user_id() ) { return; }
	$state = ps_pen_paper_character_state( $campaign, $character );
	if ( is_wp_error( $state ) ) { echo '<p role="alert">' . esc_html( $state->get_error_message() ) . '</p>'; return; }
	if ( ! $state['active'] ) { return; }
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	echo '<section class="pspp-table-character-status"><h3>' . esc_html( $state['active']['name'] ) . '</h3><dl>';
	foreach ( $rules['fields'] as $field ) {
		if ( ! in_array( $field['type'], array( 'resource', 'attribute', 'number' ), true ) || ! isset( $state['active']['values'][ $field['id'] ] ) ) { continue; }
		$value = $state['active']['values'][ $field['id'] ];
		echo '<div><dt>' . esc_html( $field['label'] ) . '</dt><dd>';
		if ( 'resource' === $field['type'] ) {
			echo esc_html( $value['current'] . ' / ' . $value['maximum'] );
			if ( $value['maximum'] > $field['min'] ) {
				echo '<meter min="' . esc_attr( $field['min'] ) . '" max="' . esc_attr( $value['maximum'] ) . '" value="' . esc_attr( $value['current'] ) . '" aria-label="' . esc_attr( $field['label'] ) . '"></meter>';
			}
		} else { echo esc_html( $value ); }
		echo '</dd></div>';
	}
	echo '</dl>';
	echo '<div data-table-conditions aria-live="polite">';
	ps_pen_paper_render_character_conditions( $campaign, $character, 0, true );
	echo '</div>';
	echo '<a href="#pspp-sheet">' . esc_html__( 'Charakterbogen öffnen', 'ps-pen-paper' ) . '</a></section>';
}

function ps_pen_paper_render_table( $campaign, $page_id, $character_id ) {
	$round = ps_pen_paper_play_round( $campaign->ID );
	if ( is_wp_error( $round ) ) { echo '<p role="alert">' . esc_html( $round->get_error_message() ) . '</p>'; return; }
	$participant = $round ? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
	$automatic = $round && 'guided' !== $round['mode'];
	$player_view = ! ps_pen_paper_management_view( $page_id );
	$journal_page_one = null;
	$state = ps_pen_paper_table_state( $campaign, $player_view, $journal_page_one, false );
	$epoch = ps_pen_paper_scope_epoch( $campaign->ID );
	if ( is_wp_error( $state ) || is_wp_error( $epoch ) ) { echo '<p role="alert">' . esc_html( is_wp_error( $state ) ? $state->get_error_message() : $epoch->get_error_message() ) . '</p>'; return; }
	$is_gm = ps_pen_paper_can_manage_campaign( $campaign ) && ps_pen_paper_management_view( $page_id );
	$backdrop = ps_pen_paper_backdrop_image( $campaign );
	$effective_backdrop = is_wp_error( $backdrop ) ? null : ps_pen_paper_effective_backdrop( $campaign );
	$labels = array(
		'online' => __( 'Am Tisch', 'ps-pen-paper' ), 'offline' => __( 'Offline', 'ps-pen-paper' ),
		'afk' => __( 'Kurze Pause', 'ps-pen-paper' ), 'unreported' => __( 'Nicht gemeldet', 'ps-pen-paper' ),
		'free' => __( 'Freies Spiel', 'ps-pen-paper' ), 'turn' => __( 'Am Zug:', 'ps-pen-paper' ),
		'unavailable' => __( 'Zugzuordnung nicht mehr verfügbar', 'ps-pen-paper' ),
		'error' => __( 'Die Runde konnte nicht aktualisiert werden. Bitte erneut versuchen.', 'ps-pen-paper' ),
		'read_timeout' => __( 'Das Laden des Spieltischs dauert zu lange. Bitte versuche die Aktualisierung erneut.', 'ps-pen-paper' ),
		'sharing' => __( 'Anwesenheit wird geteilt', 'ps-pen-paper' ),
		'stopped' => __( 'Anwesenheitsanzeige beendet', 'ps-pen-paper' ),
		'new' => __( 'Neue Nachrichten', 'ps-pen-paper' ),
		'gm' => __( 'Spielleitung', 'ps-pen-paper' ), 'player' => __( 'Spieler', 'ps-pen-paper' ),
		'conditions' => __( 'Charakterfolgen', 'ps-pen-paper' ),
		'condition_local' => __( 'Nur dieser Kampagnen-/Rundenbogen', 'ps-pen-paper' ),
		'condition_universe' => __( 'Dauerhaft am Universumscharakter', 'ps-pen-paper' ),
		'condition_threshold' => __( 'Solange die Ressourcengrenze erreicht ist', 'ps-pen-paper' ),
		'condition_also_local' => __( 'Zusätzlich lokal gespeichert; getrennt aufheben', 'ps-pen-paper' ),
		'condition_block_actions' => __( 'Nur vorbereitete Rettungsaktionen', 'ps-pen-paper' ),
		'condition_block_join' => __( 'Keine neue Runde', 'ps-pen-paper' ),
		'action_pending' => __( 'Offen', 'ps-pen-paper' ),
		'action_executed' => __( 'Übernommen', 'ps-pen-paper' ),
		'action_rejected' => __( 'Abgelehnt', 'ps-pen-paper' ),
		'action_withdrawn' => __( 'Zurückgezogen', 'ps-pen-paper' ),
		'action_reject' => __( 'Ablehnen', 'ps-pen-paper' ),
		'action_withdraw' => __( 'Zurückziehen', 'ps-pen-paper' ),
		'action_sent' => __( 'Deine Spielaktion wurde eingereicht.', 'ps-pen-paper' ),
		'action_unknown' => __( 'Die Antwort konnte nicht bestätigt werden. Prüfe den Aktionsstand, bevor du erneut sendest.', 'ps-pen-paper' ),
		'action_item_missing' => __( 'Der gewählte Gegenstand ist nicht mehr in deinem Inventar. Bitte wähle erneut.', 'ps-pen-paper' ),
		'action_target_missing' => __( 'Das gewählte Ziel ist nicht mehr sichtbar. Bitte wähle erneut.', 'ps-pen-paper' ),
		'action_item_choose' => __( 'Bitte erneut auswählen', 'ps-pen-paper' ),
		'action_free' => __( 'Freier Versuch', 'ps-pen-paper' ),
		'action_rule_missing' => __( 'Diese Aktion ist nicht mehr verfügbar. Bitte wähle erneut.', 'ps-pen-paper' ),
		'action_variant_choose' => __( 'Variante auswählen', 'ps-pen-paper' ),
		'action_rule_empty' => __( 'Keine passenden Aktionen gefunden.', 'ps-pen-paper' ),
	);
	?>
	<div class="pspp-table"<?php $design_style = ps_pen_paper_table_design_style( (int) $campaign->ID ); if ( '' !== $design_style ) : ?> style="<?php echo esc_attr( $design_style ); ?>"<?php endif; ?> data-table-initial-view="<?php echo $character_id ? 'sheet' : 'play'; ?>" data-table-player-view="<?php echo $player_view ? '1' : '0'; ?>" data-table-endpoint="<?php echo esc_url( rest_url( 'ps-pen-paper/v1/campaigns/' . $campaign->ID . '/table' ) ); ?>" data-character-endpoint="<?php echo esc_url( rest_url( 'ps-pen-paper/v1/campaigns/' . $campaign->ID . '/character-save' ) ); ?>" data-character-context-endpoint="<?php echo esc_url( rest_url( 'ps-pen-paper/v1/campaigns/' . $campaign->ID . '/character-context' ) ); ?>" data-character-review-endpoint="<?php echo esc_url( rest_url( 'ps-pen-paper/v1/campaigns/' . $campaign->ID . '/character-review' ) ); ?>" data-inventory-endpoint="<?php echo esc_url( rest_url( 'ps-pen-paper/v1/campaigns/' . $campaign->ID . '/inventory' ) ); ?>" data-table-epoch="<?php echo esc_attr( $epoch ); ?>" data-table-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-table-user="<?php echo esc_attr( get_current_user_id() ); ?>" data-table-labels="<?php echo esc_attr( wp_json_encode( $labels ) ); ?>" data-inline-labels="<?php echo esc_attr( wp_json_encode( array( 'saved' => __( 'Gespeichert.', 'ps-pen-paper' ), 'failed' => __( 'Die Aktion konnte nicht gesendet werden. Deine Eingaben bleiben erhalten.', 'ps-pen-paper' ), 'unknown' => __( 'Die Antwort war unklar. Bitte lade den Tisch neu und prüfe den Stand, bevor du erneut sendest.', 'ps-pen-paper' ), 'reload' => __( 'Gespeichert oder abgelehnt, aber dieser Bereich ist nicht mehr sichtbar. Bitte lade den Tisch neu.', 'ps-pen-paper' ), 'refresh' => __( 'Der Bereich wurde aktualisiert.', 'ps-pen-paper' ), 'editorDirty' => __( 'Im Physikeditor gibt es ungespeicherte Änderungen. Speichere oder verwirf sie zuerst.', 'ps-pen-paper' ) ) ) ); ?>">
		<header class="pspp-table-header">
			<div><span class="pspp-eyebrow"><?php echo esc_html( $is_gm ? __( 'PS Pen & Desktop / Spielleitung', 'ps-pen-paper' ) : __( 'PS Pen & Desktop / Spieltisch', 'ps-pen-paper' ) ); ?></span>
				<h2><?php echo esc_html( $round ? get_post_field( 'post_title', $round['source_id'] ) . ' · ' . $campaign->post_title : $campaign->post_title ); ?></h2>
				<?php if ( $round ) : ?><p><?php echo esc_html( ps_pen_paper_play_modes()[ $round['mode'] ] . ' · ' . ps_pen_paper_play_statuses()[ $round['status'] ] ); ?></p><?php endif; ?>
			</div>
			<div class="pspp-table-header-actions">
				<div class="pspp-turn-banner"<?php if ( ! $automatic ) { echo ' data-table-turn'; } ?>><?php echo esc_html( $automatic ? __( 'Automatische Spielleitung', 'ps-pen-paper' ) :
					( $state['turn']['available'] ? ( $state['turn']['user_id'] ? $labels['turn'] . ' ' : '' ) . $state['turn']['name'] : $labels['unavailable'] ) ); ?></div>
				<button type="button" class="pspp-column-toggle" data-table-column-toggle="group" aria-controls="pspp-group" aria-expanded="true"><?php esc_html_e( 'Gruppe', 'ps-pen-paper' ); ?></button>
				<button type="button" class="pspp-column-toggle" data-table-column-toggle="session" aria-controls="pspp-session" aria-expanded="true"><?php esc_html_e( 'Sitzung', 'ps-pen-paper' ); ?></button>
				<?php if ( $page_id ) { ps_pen_paper_render_workspace_navigation( $page_id, $campaign ); } ?>
				<?php if ( $is_gm && ! $automatic && ( ! $round || 'completed' !== $round['status'] ) ) { ps_pen_paper_render_table_physics( $campaign ); } ?>
				<?php if ( $is_gm && ! $automatic && ( ! $round || 'completed' !== $round['status'] ) ) { ps_pen_paper_render_table_workshop( $campaign, $page_id ); } ?>
			</div>
		</header>
		<nav class="pspp-table-tools" aria-label="<?php esc_attr_e( 'Spieltisch', 'ps-pen-paper' ); ?>">
			<?php ps_pen_paper_render_context_help( $campaign, 'table' ); ?>
			<a href="<?php echo esc_url( ps_pen_paper_game_url( $page_id ) ); ?>"><?php esc_html_e( 'Spiele wechseln', 'ps-pen-paper' ); ?></a>
			<?php if ( $is_gm ) : ?><a href="#pspp-log"><?php esc_html_e( 'Verlauf', 'ps-pen-paper' ); ?></a><?php endif; ?>
			<?php if ( $character_id ) : ?><a href="#pspp-play" data-table-view="play"><?php esc_html_e( 'Zurück zum Spieltisch', 'ps-pen-paper' ); ?></a><?php endif; ?>
			<?php if ( $round ) : ?>
				<details class="pspp-table-round-controls"><summary><?php esc_html_e( 'Runde & Teilnahme', 'ps-pen-paper' ); ?></summary>
					<?php ps_pen_paper_render_play_round_controls( ps_pen_paper_get_campaign( $round['source_id'] ), $campaign, $page_id, $round ); ?>
				</details>
			<?php endif; ?>
			<details data-table-management>
			<summary><?php echo esc_html( $is_gm ? __( 'Vorbereiten & verwalten', 'ps-pen-paper' ) : __( 'Weitere Informationen', 'ps-pen-paper' ) ); ?></summary>
			<div class="pspp-table-tools">
			<?php if ( ! $is_gm ) : ?><a href="<?php echo esc_url( ps_pen_paper_game_url( $page_id, $campaign->ID ) . '#pspp-log' ); ?>"><?php esc_html_e( 'Spielprotokoll', 'ps-pen-paper' ); ?></a><?php endif; ?>
			<a href="<?php echo esc_url( ps_pen_paper_game_url( $page_id, $campaign->ID ) . '#pspp-rulebook' ); ?>"><?php esc_html_e( 'Regelwerk', 'ps-pen-paper' ); ?></a>
			<a href="<?php echo esc_url( ps_pen_paper_game_url( $page_id, $campaign->ID ) . '#pspp-handouts' ); ?>"><?php esc_html_e( 'Handouts', 'ps-pen-paper' ); ?></a>
			<?php if ( $is_gm ) : ?><a data-table-view="folio" href="<?php echo esc_url( ps_pen_paper_game_url( $page_id, $campaign->ID ) . '#pspp-folio' ); ?>"><?php esc_html_e( 'Spielleitermappe', 'ps-pen-paper' ); ?></a><?php endif; ?>
			<?php if ( $is_gm ) : ?><a data-table-view="settings" href="<?php echo esc_url( ps_pen_paper_game_url( $page_id, $campaign->ID ) . '#pspp-settings' ); ?>"><?php esc_html_e( 'Rundeneinstellungen', 'ps-pen-paper' ); ?></a><?php endif; ?>
			<?php if ( $is_gm ) : ?><a data-table-view="story" href="<?php echo esc_url( ps_pen_paper_game_url( $page_id, $campaign->ID ) . '#pspp-story' ); ?>"><?php esc_html_e( 'Szenen, Karten & Abenteuer vorbereiten', 'ps-pen-paper' ); ?></a><?php endif; ?>
			<?php if ( $is_gm && ps_pen_paper_community_available() ) : ?><a data-table-view="equipment" href="<?php echo esc_url( ps_pen_paper_game_url( $page_id, $campaign->ID ) . '#pspp-equipment' ); ?>"><?php esc_html_e( 'Gegenstände', 'ps-pen-paper' ); ?></a><?php endif; ?>
			<?php if ( ps_pen_paper_community_url() ) : ?><a href="<?php echo esc_url( ps_pen_paper_community_url() ); ?>"><?php esc_html_e( 'Mein Charakterprofil', 'ps-pen-paper' ); ?></a><?php endif; ?>
			</div>
			<?php if ( ! $automatic ) : ?><details class="pspp-fold">
				<summary><?php esc_html_e( 'Mitspieler zu dieser Runde einladen', 'ps-pen-paper' ); ?></summary>
				<?php ps_pen_paper_render_member_invitation_form( $campaign, $page_id ); ?>
			</details><?php endif; ?>
			<?php if ( $is_gm ) : ?><details class="pspp-fold"><summary><?php esc_html_e( 'Spielsitzung und Runden steuern', 'ps-pen-paper' ); ?></summary><?php ps_pen_paper_render_game_round_controls( $campaign, $page_id ); ?></details><?php endif; ?>
			</details>
		</nav>
		<?php ps_pen_paper_render_notice(); ?>
		<?php if ( is_wp_error( $backdrop ) ) : ?><p role="alert"><?php echo esc_html( $backdrop->get_error_message() ); ?></p><?php endif; ?>
		<p role="status" class="pspp-table-feedback" data-table-feedback></p>
		<div class="pspp-table-desktop">
			<div class="pspp-table-layout">
				<aside id="pspp-group" class="pspp-table-panel pspp-table-group<?php echo $participant ? ' pspp-table-has-character' : ''; ?>" data-table-panel="group">
					<?php ps_pen_paper_render_table_character_status( $campaign, $participant ); ?>
					<div class="pspp-party-heading"><h2><?php esc_html_e( 'Am Spieltisch', 'ps-pen-paper' ); ?></h2>
						<?php ps_pen_paper_render_context_help( $campaign, 'group' ); ?>
						<a href="#pspp-group" data-group-toggle data-table-view="group"><?php esc_html_e( 'Anwesenheit & Pause', 'ps-pen-paper' ); ?></a>
					</div>
					<ul class="pspp-party" data-table-members>
						<?php foreach ( $state['members'] as $member ) : ?>
							<li data-member-id="<?php echo esc_attr( $member['id'] ); ?>" data-member-status="<?php echo esc_attr( $member['status'] ); ?>" <?php echo $state['turn']['user_id'] === $member['id'] ? 'class="is-turn"' : ''; ?>>
								<span class="pspp-portrait" aria-hidden="true"><?php echo esc_html( wp_html_excerpt( $member['name'], 1, '' ) ); ?></span>
								<div><strong><?php echo esc_html( $member['name'] ); ?></strong><small><?php echo esc_html( $labels[ $member['role'] ] ); ?></small>
									<span data-member-label><?php echo esc_html( $labels[ $member['status'] ] . ( $member['note'] ? ' · ' . $member['note'] : '' ) ); ?></span>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
					<details class="pspp-fold pspp-group-controls" data-group-controls>
					<summary><?php echo esc_html( $is_gm ? __( 'Anwesenheit, Pausen & Zugsteuerung', 'ps-pen-paper' ) : __( 'Anwesenheit & kurze Pause', 'ps-pen-paper' ) ); ?></summary>
					<div class="pspp-presence-controls" data-presence-controls hidden>
						<button type="button" data-presence="join"><?php esc_html_e( 'Anwesenheit teilen', 'ps-pen-paper' ); ?></button>
						<div data-presence-active hidden>
							<label for="pspp-away-note"><?php esc_html_e( 'Pausennotiz (optional)', 'ps-pen-paper' ); ?></label>
							<input type="text" id="pspp-away-note" maxlength="80" placeholder="<?php esc_attr_e( 'Kurz in der Küche …', 'ps-pen-paper' ); ?>">
							<button type="button" data-presence="afk"><?php esc_html_e( 'Kurze Pause / AFK', 'ps-pen-paper' ); ?></button>
							<button type="button" data-presence="back"><?php esc_html_e( 'Wieder da', 'ps-pen-paper' ); ?></button>
							<button type="button" data-presence="leave"><?php esc_html_e( 'Status nicht mehr teilen', 'ps-pen-paper' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'Freiwillig. Nach zwei Minuten ohne Meldung erscheint dein Status als offline. Keine Anwesenheitshistorie.', 'ps-pen-paper' ); ?></p>
					</div>
					<?php if ( $is_gm ) : ?>
						<form data-turn-form hidden>
							<label for="pspp-turn-user"><?php esc_html_e( 'Wer ist am Zug?', 'ps-pen-paper' ); ?></label>
							<select id="pspp-turn-user"><option value="0"><?php esc_html_e( 'Freies Spiel', 'ps-pen-paper' ); ?></option>
								<?php foreach ( $state['members'] as $member ) : ?><option value="<?php echo esc_attr( $member['id'] ); ?>" <?php selected( $state['turn']['user_id'], $member['id'] ); ?>><?php echo esc_html( $member['name'] ); ?></option><?php endforeach; ?>
							</select>
							<button type="submit"><?php esc_html_e( 'Zug festlegen', 'ps-pen-paper' ); ?></button>
						</form>
					<?php endif; ?>
					</details>
				</aside>
				<div class="pspp-table-separator pspp-group-separator" data-table-resize="group" role="separator" aria-label="<?php esc_attr_e( 'Breite der Gruppe ändern', 'ps-pen-paper' ); ?>" aria-orientation="vertical" aria-valuemin="180" aria-valuemax="500" aria-valuenow="240" tabindex="0"></div>
				<section id="pspp-play" class="pspp-table-panel pspp-table-stage pspp-scene" data-table-panel="play"<?php if ( ! is_wp_error( $backdrop ) && $backdrop ) :
					$backdrop_state = $effective_backdrop['state'];
					$view_style = ps_pen_paper_image_view_style( $backdrop_state['view'] ?? null, true );
					?> style="<?php echo esc_attr( '--pspp-table-image:url("' . $backdrop . '");' . $view_style ); ?>"<?php endif; ?>>
					<?php if ( ! $automatic ) { ps_pen_paper_render_map( $campaign, ps_pen_paper_map_state( $campaign, ! $is_gm ), false, $page_id ); } ?>
					<?php if ( ! $automatic ) : ?>
					<div class="pspp-scene-caption" data-map-fallback>
						<details class="pspp-stage-story"><summary><?php echo esc_html( $campaign->post_title ); ?></summary>
							<div class="pspp-table-intro pspp-multiline"><?php echo esc_html( $campaign->post_content ); ?></div>
							<div class="pspp-table-prompts">
								<a href="#pspp-sheet"><?php echo esc_html( $is_gm ? __( 'Bögen & Freigaben', 'ps-pen-paper' ) : __( 'Meinen Charakterbogen öffnen', 'ps-pen-paper' ) ); ?></a>
								<a href="#pspp-dice"><?php esc_html_e( 'Probe würfeln', 'ps-pen-paper' ); ?></a>
								<a href="#pspp-log"><?php esc_html_e( 'Was bisher geschah', 'ps-pen-paper' ); ?></a>
							</div>
						</details>
						<?php if ( '1' === get_post_meta( $campaign->ID, '_pspp_archived', true ) ) : ?><p><?php esc_html_e( 'Diese Kampagne ist als archiviert gekennzeichnet.', 'ps-pen-paper' ); ?></p><?php endif; ?>
					</div>
					<?php endif; ?>
					<div class="pspp-table-feed">
					<?php if ( $automatic ) : ?>
						<div class="pspp-table-adventure" aria-label="<?php esc_attr_e( 'Laufendes Abenteuer', 'ps-pen-paper' ); ?>">
						<?php ps_pen_paper_render_context_help( $campaign, 'adventure' ); ?>
						<?php if ( 'lobby' === $round['status'] ) { echo '<p class="pspp-table-story-card" role="status">' . esc_html__( 'Diese Runde wartet noch auf den Spielstart. Öffne „Runde & Teilnahme“, um zum Wartebereich zu gelangen.', 'ps-pen-paper' ) . '</p>'; }
						elseif ( 'group' === $round['mode'] ) { ps_pen_paper_render_adventure_groups( $campaign, $page_id, true ); }
						elseif ( $participant || $is_gm ) {
							$adventure_character_id = $participant['character_id'] ?? 0;
							if ( ! $adventure_character_id && $is_gm ) {
								foreach ( $round['participants'] as $entry ) {
									if ( $entry['user_id'] === $round['host_id'] ) { $adventure_character_id = $entry['character_id']; break; }
								}
							}
							$character = ps_pen_paper_get_character( $campaign, $adventure_character_id );
							if ( $character ) { ps_pen_paper_render_character_adventures( $campaign, $character, $page_id, true ); }
							else { echo '<p role="alert">' . esc_html__( 'Der Charakter dieser Runde ist nicht mehr verfügbar.', 'ps-pen-paper' ) . '</p>'; }
						} else { echo '<p>' . esc_html__( 'Der Solodurchlauf ist nur für seinen Teilnehmer sichtbar.', 'ps-pen-paper' ) . '</p>'; } ?>
						</div>
					<?php endif; ?>
					<section class="pspp-table-outputs" aria-label="<?php esc_attr_e( 'Physiknachrichten', 'ps-pen-paper' ); ?>">
						<ul data-physics-messages aria-live="polite"><?php foreach ( $state['physics_messages'] as $message ) : ?><li data-physics-message-id="<?php echo esc_attr( $message['id'] ); ?>"><?php echo nl2br( esc_html( $message['text'] ) ); ?></li><?php endforeach; ?></ul>
					</section>
					<section class="pspp-narration" data-narration data-narration-endpoint="<?php echo esc_url( rest_url( 'ps-pen-paper/v1/campaigns/' . $campaign->ID . '/narration' ) ); ?>" data-narration-labels="<?php echo esc_attr( wp_json_encode( array(
						'title' => __( 'Erzählung', 'ps-pen-paper' ), 'reply' => __( 'Deine Antwort (optional)', 'ps-pen-paper' ), 'send' => __( 'Antwort senden', 'ps-pen-paper' ),
						'sent' => __( 'Deine Antwort wurde gesendet. Du kannst sie ändern, solange die Erzählung offen ist.', 'ps-pen-paper' ), 'closed' => __( 'Beendet', 'ps-pen-paper' ),
						'close' => __( 'Erzählung beenden', 'ps-pen-paper' ), 'answers' => __( 'Antworten', 'ps-pen-paper' ), 'none' => __( 'Noch keine Antworten.', 'ps-pen-paper' ),
						'newTitle' => __( 'Neue Erzählung veröffentlichen', 'ps-pen-paper' ), 'text' => __( 'Was möchtest du der Gruppe erzählen?', 'ps-pen-paper' ), 'textHint' => __( 'Beschreibe, was geschieht oder was die Gruppe sieht.', 'ps-pen-paper' ),
						'choices' => __( 'Antwortmöglichkeiten', 'ps-pen-paper' ), 'choicesHint' => __( 'Optional: Biete der Gruppe bis zu sechs Antworten zur Auswahl an.', 'ps-pen-paper' ), 'choice' => __( 'Antwortmöglichkeit', 'ps-pen-paper' ),
						'choiceHint' => __( 'Zum Beispiel: Die Tür öffnen', 'ps-pen-paper' ), 'addChoice' => __( 'Antwortmöglichkeit hinzufügen', 'ps-pen-paper' ), 'removeChoice' => __( 'Antwortmöglichkeit entfernen', 'ps-pen-paper' ),
						'choiceSettings' => __( 'Physik-Markierungen', 'ps-pen-paper' ), 'choiceTags' => __( 'Markierungen für Physikregeln', 'ps-pen-paper' ),
						'choiceTagsHint' => __( 'Nur nötig, wenn eine Physikregel auf diese Wahl reagieren soll. Mehrere Markierungen durch Kommas trennen.', 'ps-pen-paper' ),
						'choiceInvalid' => __( 'Bitte gib eine Antwort ohne das Zeichen | ein.', 'ps-pen-paper' ),
						'allowReply' => __( 'Kurze Freitextantworten erlauben', 'ps-pen-paper' ), 'publish' => __( 'Veröffentlichen', 'ps-pen-paper' ), 'error' => __( 'Die Aktion konnte nicht gesendet werden. Deine Eingaben bleiben erhalten.', 'ps-pen-paper' ),
						'chosen' => __( 'Gewählt', 'ps-pen-paper' ), 'catalog' => __( 'Aus dem Katalog laden …', 'ps-pen-paper' ), 'saveCatalog' => __( 'In den Katalog sichern', 'ps-pen-paper' ), 'catalogSaved' => __( 'Im Katalog gesichert. Du findest die Erzählung in der Spielleitermappe.', 'ps-pen-paper' ), 'noChoice' => __( 'keine Auswahl', 'ps-pen-paper' ), 'saveUniverse' => __( 'Im Universumskatalog sichern', 'ps-pen-paper' ), 'removeUniverse' => __( 'Aus dem Universumskatalog entfernen', 'ps-pen-paper' ), 'universeSaved' => __( 'Im Universumskatalog gesichert. Alle Spielleitungen dieses Universums können die Erzählung nutzen.', 'ps-pen-paper' ), 'universeRemoved' => __( 'Aus dem Universumskatalog entfernt.', 'ps-pen-paper' ), 'universePrefix' => __( '[Universum]', 'ps-pen-paper' ),
					) ) ); ?>" aria-label="<?php esc_attr_e( 'Erzählung der Spielleitung', 'ps-pen-paper' ); ?>"></section>
					<?php if ( $round && 'completed' === $round['status'] ) { ps_pen_paper_render_play_result( $campaign, $round, $page_id ); } ?>
					<?php if ( ! $automatic ) : ?>
					<div class="pspp-table-prompts">
						<?php if ( ! $round ) : ?><a href="#pspp-group-adventures"><?php esc_html_e( 'Abenteuer starten / fortsetzen', 'ps-pen-paper' ); ?></a><?php endif; ?>
						<a href="#pspp-dice"><?php esc_html_e( 'Würfeln', 'ps-pen-paper' ); ?></a>
					</div>
					<?php if ( $round && 'guided' === $round['mode'] && 'active' === $round['status'] && ( $participant || $is_gm ) ) : ?>
						<details class="pspp-fold" data-table-actions data-action-gm="<?php echo $is_gm ? '1' : '0'; ?>">
							<summary><?php esc_html_e( 'Spielaktionen', 'ps-pen-paper' ); ?></summary>
							<?php ps_pen_paper_render_context_help( $campaign, 'actions' ); ?>
							<?php if ( $participant ) :
								$action_gear = ps_pen_paper_gear_state( $participant['character_id'] );
								if ( is_wp_error( $action_gear ) ) : ?><p role="alert"><?php echo esc_html( $action_gear->get_error_message() ); ?></p>
								<?php else : ?>
								<form data-action-form hidden>
									<label><?php esc_html_e( 'Was versuchst du?', 'ps-pen-paper' ); ?><textarea name="description" maxlength="1000" required></textarea></label>
									<fieldset class="pspp-action-picker">
										<legend><?php esc_html_e( 'Aktion auswählen', 'ps-pen-paper' ); ?></legend>
										<p><?php esc_html_e( 'Wähle eine Aktion oder ziehe sie in dein Vorhaben. Für alles andere nutze „Freier Versuch“.', 'ps-pen-paper' ); ?></p>
										<label><?php esc_html_e( 'Aktion suchen', 'ps-pen-paper' ); ?><input type="search" data-action-search></label>
										<div class="pspp-action-choices" data-action-choices></div>
										<div class="pspp-action-drop" data-action-drop tabindex="0">
											<span><?php esc_html_e( 'Dein Vorhaben', 'ps-pen-paper' ); ?></span>
											<strong data-action-selected><?php esc_html_e( 'Freier Versuch', 'ps-pen-paper' ); ?></strong>
										</div>
										<p data-action-issue role="status" hidden></p>
										<label data-action-variant-label hidden><?php esc_html_e( 'Variante', 'ps-pen-paper' ); ?><select name="variant"></select></label>
									</fieldset>
									<label><?php esc_html_e( 'Ziel', 'ps-pen-paper' ); ?><select name="target"><option value="0"><?php esc_html_e( 'Kein Ziel / Spielleitung entscheidet', 'ps-pen-paper' ); ?></option>
										<?php foreach ( $round['participants'] as $entry ) :
											if ( ! $entry['active'] ) { continue; }
											$member = null;
											foreach ( $state['members'] as $candidate ) { if ( $candidate['id'] === $entry['user_id'] ) { $member = $candidate; break; } }
											if ( ! $member ) { continue; } ?>
											<option value="<?php echo esc_attr( $entry['character_id'] ); ?>"><?php echo esc_html( $member['name'] ); ?></option>
										<?php endforeach; ?>
										<optgroup data-action-map-targets label="<?php esc_attr_e( 'Figuren & Gegenstände auf der Karte', 'ps-pen-paper' ); ?>"></optgroup>
									</select></label>
									<input type="hidden" name="target_token" value="">
									<label><?php esc_html_e( 'Gegenstand (optional)', 'ps-pen-paper' ); ?><select name="item"><option value=""><?php esc_html_e( 'Keiner', 'ps-pen-paper' ); ?></option>
										<?php foreach ( $action_gear['active']['items'] as $item_id => $instance ) : ?><option value="<?php echo esc_attr( $item_id ); ?>"><?php echo esc_html( $instance['item']['name'] ); ?></option><?php endforeach; ?>
									</select></label>
									<button type="submit"><?php esc_html_e( 'Aktion einreichen', 'ps-pen-paper' ); ?></button>
								</form>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( $is_gm ) : ?><p><?php esc_html_e( 'Öffne den Physikgenerator und wähle dort eine offene Spielaktion für die verbindliche Vorschau.', 'ps-pen-paper' ); ?></p><?php endif; ?>
							<ul data-action-list aria-live="polite"></ul>
							<p data-action-feedback role="status"></p>
						</details>
					<?php endif; ?>
					<?php if ( ! $round ) : ?><div id="pspp-group-adventures" class="pspp-table-adventure">
						<?php ps_pen_paper_render_scenario_character_links( $campaign, $page_id ); ps_pen_paper_render_adventure_groups( $campaign, $page_id, true ); ?>
					</div><?php endif; ?>
					<?php endif; ?>
					<?php $journal_page = ps_pen_paper_frontend_id( 'pspp_log_page' ); ?>
					<?php ps_pen_paper_render_context_help( $campaign, 'history' ); ?>
					<section class="pspp-table-journal" data-journal-page="<?php echo is_wp_error( $journal_page ) ? '0' : esc_attr( $journal_page ? $journal_page : 1 ); ?>" data-journal-page-id="<?php echo esc_attr( $page_id ); ?>" data-journal-head="<?php echo esc_attr( $state['journal_head'] ); ?>" aria-label="<?php esc_attr_e( 'Spielverlauf', 'ps-pen-paper' ); ?>">
						<?php
						$journal_url = $round && $page_id ? ps_pen_paper_play_url( $page_id, $round['source_id'], 'choose', $campaign->ID ) : null;
						$first_page = ! is_wp_error( $journal_page ) && ( ! $journal_page || 1 === $journal_page );
						ps_pen_paper_render_journal( $campaign, $page_id, $journal_url, $player_view, $first_page ? $journal_page_one : null );
						?>
					</section>
					</div>
				</section>
				<?php if ( $is_gm ) : ?>
					<section id="pspp-folio" class="pspp-table-panel pspp-table-stage" data-table-panel="folio"><?php ps_pen_paper_render_folio( $campaign, $page_id ); ?></section>
					<?php if ( ps_pen_paper_community_available() ) : ?><section id="pspp-equipment" class="pspp-table-panel pspp-table-stage" data-table-panel="equipment"><?php ps_pen_paper_render_equipment_catalogue( $campaign, $page_id ); ?></section><?php endif; ?>
					<section id="pspp-story" class="pspp-table-panel pspp-table-stage" data-table-panel="story"><?php ps_pen_paper_render_story( $campaign, $page_id ); ?></section>
					<section id="pspp-settings" class="pspp-table-panel pspp-table-stage pspp-table-settings" data-table-panel="settings"><?php ps_pen_paper_render_access_settings( $campaign, $page_id ); ?></section>
				<?php endif; ?>
			</div>
			<div class="pspp-table-separator pspp-session-separator" data-table-resize="session" role="separator" aria-label="<?php esc_attr_e( 'Breite der Sitzung ändern', 'ps-pen-paper' ); ?>" aria-orientation="vertical" aria-valuemin="260" aria-valuemax="600" aria-valuenow="360" tabindex="0"></div>
			<aside id="pspp-session" class="pspp-session" aria-label="<?php esc_attr_e( 'Sitzung', 'ps-pen-paper' ); ?>">
				<nav class="pspp-table-tabs" aria-label="<?php esc_attr_e( 'Spieltisch-Bereiche', 'ps-pen-paper' ); ?>">
					<a href="#pspp-play" data-table-view="play"><?php echo ps_pen_paper_universe_section_icon( 'overview' ); ?><span><?php esc_html_e( 'Tisch', 'ps-pen-paper' ); ?></span></a>
					<a href="#pspp-chat" data-table-view="chat"><?php echo ps_pen_paper_universe_section_icon( 'group' ); ?><span><?php esc_html_e( 'Chat', 'ps-pen-paper' ); ?></span><span data-session-unread hidden></span></a>
					<a href="#pspp-sheet" data-table-view="sheet"><?php echo ps_pen_paper_universe_section_icon( 'rules' ); ?><span><?php echo esc_html( $is_gm ? __( 'Bögen', 'ps-pen-paper' ) : __( 'Bogen', 'ps-pen-paper' ) ); ?></span></a>
					<a href="#pspp-dice" data-table-view="dice"><?php echo ps_pen_paper_universe_section_icon( 'dice' ); ?><span><?php esc_html_e( 'Würfel', 'ps-pen-paper' ); ?></span></a>
					<a href="#pspp-rulebook" data-table-view="rules"><?php echo ps_pen_paper_universe_section_icon( 'chapters' ); ?><span><?php esc_html_e( 'Handbuch', 'ps-pen-paper' ); ?></span></a>
					<a href="#pspp-handouts" data-table-view="handouts"><?php echo ps_pen_paper_universe_section_icon( 'handouts' ); ?><span><?php esc_html_e( 'Handouts', 'ps-pen-paper' ); ?></span></a>
					<a href="#pspp-log"><?php echo ps_pen_paper_universe_section_icon( 'history' ); ?><span><?php esc_html_e( 'Verlauf', 'ps-pen-paper' ); ?></span></a>
					<a href="#pspp-group" data-table-view="group"><?php echo ps_pen_paper_universe_section_icon( 'group' ); ?><span><?php esc_html_e( 'Gruppe', 'ps-pen-paper' ); ?></span></a>
				</nav>
				<button type="button" class="pspp-chat-placement" data-chat-placement aria-pressed="false" data-floating-label="<?php esc_attr_e( 'Chat auf die Spielfläche', 'ps-pen-paper' ); ?>" data-inline-label="<?php esc_attr_e( 'Chat in die Sitzung einfügen', 'ps-pen-paper' ); ?>"><?php esc_html_e( 'Chat auf die Spielfläche', 'ps-pen-paper' ); ?></button>
				<div class="pspp-session-content">
				<p class="pspp-chat-floating-hint"><?php esc_html_e( 'Der Rundenchat liegt auf der Spielfläche.', 'ps-pen-paper' ); ?></p>
				<?php ps_pen_paper_render_chat( $campaign, $page_id ); ?>
				<section class="pspp-table-panel pspp-table-stage pspp-table-drawer" data-table-panel="dice" aria-label="<?php esc_attr_e( 'Würfel', 'ps-pen-paper' ); ?>"><div class="pspp-table-sheet-tools"><a href="#pspp-play" data-table-view="play" data-table-drawer-close><?php esc_html_e( 'Schließen', 'ps-pen-paper' ); ?></a></div><?php ps_pen_paper_render_context_help( $campaign, 'dice' ); ps_pen_paper_render_dice( $campaign, $page_id, false ); ?></section>
				<section id="pspp-rulebook" class="pspp-table-panel pspp-table-stage pspp-table-drawer" data-table-panel="rules" aria-label="<?php esc_attr_e( 'Spielregel-Handbuch', 'ps-pen-paper' ); ?>">
					<div class="pspp-table-sheet-tools"><a href="#pspp-play" data-table-view="play" data-table-drawer-close><?php esc_html_e( 'Handbuch schließen', 'ps-pen-paper' ); ?></a></div>
					<?php ps_pen_paper_render_context_help( $campaign, 'handbook' ); ?>
					<?php ps_pen_paper_render_game_rulebook( $campaign, $page_id ); ?>
					<?php if ( $is_gm ) : ?>
						<?php $rules = ps_pen_paper_get_rules( $campaign->ID ); ?>
						<h2><?php echo esc_html( $rules['name'] ); ?></h2>
						<p class="pspp-multiline"><?php echo esc_html( $rules['description'] ); ?></p>
						<?php ps_pen_paper_render_physics_rulebook( $campaign, $page_id ); ?>
						<details class="pspp-fold"><summary><?php esc_html_e( 'Regelwerk und Charakterfelder bearbeiten', 'ps-pen-paper' ); ?></summary>
							<?php ps_pen_paper_render_rules( $campaign, true, $page_id ); ?>
						</details>
					<?php else : ps_pen_paper_render_rules( $campaign, false, $page_id ); endif; ?>
				</section>
				<section id="pspp-handouts" class="pspp-table-panel pspp-table-stage pspp-table-drawer" data-table-panel="handouts" aria-label="<?php esc_attr_e( 'Handouts', 'ps-pen-paper' ); ?>"><div class="pspp-table-sheet-tools"><a href="#pspp-play" data-table-view="play" data-table-drawer-close><?php esc_html_e( 'Schließen', 'ps-pen-paper' ); ?></a></div><?php ps_pen_paper_render_context_help( $campaign, 'handouts' ); ps_pen_paper_render_handouts( $campaign, $page_id ); ?></section>
				</div>
			</aside>
		</div>
		<section id="pspp-sheet" class="pspp-table-panel pspp-table-character pspp-table-drawer" data-table-panel="sheet" aria-label="<?php esc_attr_e( 'Charakterbögen', 'ps-pen-paper' ); ?>">
			<div class="pspp-table-sheet-tools"><a class="button" href="#pspp-play" data-table-view="play" data-table-drawer-close><?php esc_html_e( 'Bogen schließen', 'ps-pen-paper' ); ?></a></div>
			<?php ps_pen_paper_render_context_help( $campaign, 'character' ); ?>
			<?php ps_pen_paper_render_table_sheet( $campaign, $page_id, $character_id ); ?>
		</section>
			<noscript><p><?php esc_html_e( 'Ohne JavaScript stehen die Bereiche untereinander zur Verfügung. Anwesenheit und Zugsteuerung benötigen JavaScript.', 'ps-pen-paper' ); ?></p></noscript>
	</div>
	<?php
}
