<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_help_contexts() {
	return array(
		'table'     => __( 'Spieltisch', 'ps-pen-paper' ),
		'group'     => __( 'Gruppe und Anwesenheit', 'ps-pen-paper' ),
		'character' => __( 'Charakterbogen', 'ps-pen-paper' ),
		'stats'     => __( 'Charakterwerte', 'ps-pen-paper' ),
		'inventory' => __( 'Inventar und Ausrüstung', 'ps-pen-paper' ),
		'trade'     => __( 'Handel', 'ps-pen-paper' ),
		'map'       => __( 'Karte', 'ps-pen-paper' ),
		'adventure' => __( 'Abenteuer', 'ps-pen-paper' ),
		'actions'   => __( 'Spielaktionen', 'ps-pen-paper' ),
		'dice'      => __( 'Würfel', 'ps-pen-paper' ),
		'chat'      => __( 'Chat', 'ps-pen-paper' ),
		'history'   => __( 'Spielverlauf', 'ps-pen-paper' ),
		'handbook'  => __( 'Regelhandbuch', 'ps-pen-paper' ),
		'handouts'  => __( 'Handouts', 'ps-pen-paper' ),
	);
}

function ps_pen_paper_valid_context_help( $document ) {
	if ( ! is_array( $document ) || array( 'revision', 'texts' ) !== array_keys( $document ) ||
		! is_int( $document['revision'] ) || $document['revision'] < 0 || ! is_array( $document['texts'] ) ||
		( 0 === $document['revision'] && $document['texts'] ) ) { return false; }
	$contexts = ps_pen_paper_help_contexts();
	foreach ( $document['texts'] as $key => $text ) {
		if ( ! is_string( $key ) || ! isset( $contexts[ $key ] ) || ! is_string( $text ) ||
			'' === trim( $text ) || strlen( $text ) > 4000 ) { return false; }
	}
	return true;
}

function ps_pen_paper_context_help_document( $scope_id ) {
	$value = get_post_meta( $scope_id, '_pspp_context_help', true );
	if ( '' === $value ) { return array( 'revision' => 0, 'texts' => array() ); }
	return ps_pen_paper_valid_context_help( $value ) && $value['revision'] > 0 ? $value :
		new WP_Error( 'invalid_context_help', __( 'Die Hilfetexte sind beschädigt. Bitte informiere die Administration.', 'ps-pen-paper' ) );
}

function ps_pen_paper_save_context_help( $scope, $input, $revision ) {
	if ( ! $scope || ! in_array( $scope->post_type, array( 'pspp_universe', 'pspp_campaign' ), true ) ||
		! ps_pen_paper_can_manage_character_scope( $scope ) || ! is_array( $input ) || ! is_string( $revision ) ) {
		return new WP_Error( 'forbidden', __( 'Du darfst diese Hilfetexte nicht bearbeiten.', 'ps-pen-paper' ) );
	}
	if ( 'pspp_campaign' === $scope->post_type ) {
		$round = ps_pen_paper_play_round( (int) $scope->ID );
		if ( is_wp_error( $round ) ) { return $round; }
		if ( $round ) { return new WP_Error( 'invalid_context_help', __( 'Bearbeite die Hilfetexte in der Ausgangskampagne.', 'ps-pen-paper' ) ); }
	}
	$contexts = ps_pen_paper_help_contexts();
	if ( array_diff( array_keys( $input ), array_keys( $contexts ) ) || array_diff( array_keys( $contexts ), array_keys( $input ) ) ) {
		return new WP_Error( 'invalid_context_help', __( 'Bitte prüfe die Hilfebereiche und lade die Seite neu.', 'ps-pen-paper' ) );
	}
	$texts = array();
	foreach ( $input as $key => $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 4000 ) {
			return new WP_Error( 'invalid_context_help', __( 'Ein Hilfetext darf höchstens 4000 Bytes enthalten.', 'ps-pen-paper' ) );
		}
		$value = sanitize_textarea_field( $value );
		if ( '' !== trim( $value ) ) { $texts[ $key ] = $value; }
	}
	return ps_pen_paper_atomic_event( (int) $scope->ID, function () use ( $scope, $revision, $texts ) {
		$fresh = ps_pen_paper_get_character_scope( (int) $scope->ID );
		if ( ! $fresh || ! ps_pen_paper_can_manage_character_scope( $fresh ) ) {
			return new WP_Error( 'forbidden', __( 'Du darfst diese Hilfetexte nicht bearbeiten.', 'ps-pen-paper' ) );
		}
		if ( 'pspp_campaign' === $fresh->post_type ) {
			$round = ps_pen_paper_play_round( (int) $fresh->ID );
			if ( is_wp_error( $round ) ) { return $round; }
			if ( $round ) { return new WP_Error( 'invalid_context_help', __( 'Bearbeite die Hilfetexte in der Ausgangskampagne.', 'ps-pen-paper' ) ); }
		}
		$before = ps_pen_paper_context_help_document( $fresh->ID );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Die Hilfetexte wurden inzwischen geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$after = array( 'revision' => $before['revision'] + 1, 'texts' => $texts );
		return ps_pen_paper_write_document_event( $fresh->ID, $fresh->ID, '_pspp_context_help', $before, $after,
			array( 'kind' => 'context_help_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ), false, false );
	} );
}

function ps_pen_paper_context_help_additions( $scope, $context ) {
	if ( ! $scope || ! isset( ps_pen_paper_help_contexts()[ $context ] ) ) {
		return new WP_Error( 'invalid_context_help', __( 'Dieser Hilfebereich ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	if ( 'pspp_universe' === $scope->post_type ) {
		$universe = ps_pen_paper_context_help_document( $scope->ID );
		return is_wp_error( $universe ) ? $universe : array( 'universe' => $universe['texts'][ $context ] ?? '', 'campaign' => '' );
	}
	if ( 'pspp_campaign' !== $scope->post_type ) { return new WP_Error( 'invalid_context_help', __( 'Dieser Hilfebereich ist nicht verfügbar.', 'ps-pen-paper' ) ); }
	$round = ps_pen_paper_play_round( (int) $scope->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	$campaign = $round ? ps_pen_paper_get_campaign( $round['source_id'] ) : $scope;
	if ( ! $campaign ) { return new WP_Error( 'invalid_context_help', __( 'Die zugehörige Kampagne ist nicht verfügbar.', 'ps-pen-paper' ) ); }
	$link = ps_pen_paper_get_universe_link( (int) $scope->ID );
	$local = ps_pen_paper_context_help_document( $campaign->ID );
	if ( is_wp_error( $link ) || is_wp_error( $local ) ) { return is_wp_error( $link ) ? $link : $local; }
	$universe_text = '';
	if ( $link['universe_id'] ) {
		$universe = ps_pen_paper_get_universe( $link['universe_id'] );
		if ( ! $universe ) { return new WP_Error( 'invalid_context_help', __( 'Das zugehörige Universum ist nicht verfügbar.', 'ps-pen-paper' ) ); }
		$world = ps_pen_paper_context_help_document( $universe->ID );
		if ( is_wp_error( $world ) ) { return $world; }
		$universe_text = $world['texts'][ $context ] ?? '';
	}
	return array( 'universe' => $universe_text, 'campaign' => $local['texts'][ $context ] ?? '' );
}

function ps_pen_paper_render_context_help_additions( $scope, $context ) {
	$additions = ps_pen_paper_context_help_additions( $scope, $context );
	if ( is_wp_error( $additions ) ) { echo '<p role="alert">' . esc_html( $additions->get_error_message() ) . '</p>'; return; }
	foreach ( array( 'universe' => __( 'Hinweis des Universums', 'ps-pen-paper' ), 'campaign' => __( 'Hinweis der Kampagne', 'ps-pen-paper' ) ) as $key => $label ) {
		if ( '' === $additions[ $key ] ) { continue; }
		echo '<h4>' . esc_html( $label ) . '</h4><p class="pspp-multiline">' . esc_html( $additions[ $key ] ) . '</p>';
	}
}

function ps_pen_paper_render_context_help( $scope, $context ) {
	$additions = ps_pen_paper_context_help_additions( $scope, $context );
	if ( is_wp_error( $additions ) ) { echo '<p role="alert">' . esc_html( $additions->get_error_message() ) . '</p>'; return; }
	if ( '' === $additions['universe'] && '' === $additions['campaign'] ) { return; }
	$label = sprintf( __( 'Hilfe: %s', 'ps-pen-paper' ), ps_pen_paper_help_contexts()[ $context ] );
	echo '<div class="pspp-character-help">';
	ps_pen_paper_catalogue_popup_start( $label, ps_pen_paper_universe_toolbar_icon( 'help' ) );
	echo '<h3>' . esc_html( $label ) . '</h3>';
	foreach ( array( 'universe' => __( 'Hinweis des Universums', 'ps-pen-paper' ), 'campaign' => __( 'Hinweis der Kampagne', 'ps-pen-paper' ) ) as $key => $title ) {
		if ( '' === $additions[ $key ] ) { continue; }
		echo '<h4>' . esc_html( $title ) . '</h4><p class="pspp-multiline">' . esc_html( $additions[ $key ] ) . '</p>';
	}
	echo '</div></details></div>';
}

function ps_pen_paper_render_context_help_settings( $scope, $page_id = 0 ) {
	if ( ! $scope || ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return; }
	if ( 'pspp_campaign' === $scope->post_type ) {
		$round = ps_pen_paper_play_round( (int) $scope->ID );
		if ( is_wp_error( $round ) ) { echo '<p role="alert">' . esc_html( $round->get_error_message() ) . '</p>'; return; }
		if ( $round ) { return; }
	}
	$document = ps_pen_paper_context_help_document( $scope->ID );
	if ( is_wp_error( $document ) ) { echo '<p role="alert">' . esc_html( $document->get_error_message() ) . '</p>'; return; }
	echo '<details class="pspp-fold" id="pspp-context-help"><summary>' . esc_html__( 'Hilfetexte für den Spielbereich', 'ps-pen-paper' ) . '</summary>';
	echo '<p>' . esc_html( 'pspp_universe' === $scope->post_type
		? __( 'Diese Hinweise sind für Spieler sichtbar und gelten für das Universum. Kampagnen können eigene Hinweise ergänzen.', 'ps-pen-paper' )
		: __( 'Diese für Spieler sichtbaren Hinweise ergänzen die Hilfetexte des zugeordneten Universums für diese Kampagne.', 'ps-pen-paper' ) ) . '</p>';
	echo '<p>' . esc_html__( 'Je Hilfetext sind bis zu 4000 Bytes möglich; Umlaute und andere Sonderzeichen benötigen mehrere Bytes.', 'ps-pen-paper' ) . '</p>';
	ps_pen_paper_form_start( 'save_context_help', 'pspp_campaign_' . $scope->ID, $scope->ID, $page_id );
	echo '<input type="hidden" name="context_help_revision" value="' . esc_attr( $document['revision'] ) . '">';
	foreach ( ps_pen_paper_help_contexts() as $key => $label ) {
		echo '<details class="pspp-fold"><summary>' . esc_html( $label ) . '</summary><label>' . esc_html( $label ) .
			'<textarea name="context_help[' . esc_attr( $key ) . ']" rows="4" maxlength="4000">' .
			esc_textarea( $document['texts'][ $key ] ?? '' ) . '</textarea></label></details>';
	}
	echo '<button type="submit">' . esc_html__( 'Hilfetexte speichern', 'ps-pen-paper' ) . '</button></form></details>';
}

function ps_pen_paper_handle_context_help_action() {
	$id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	check_admin_referer( 'pspp_campaign_' . $id );
	$scope = ps_pen_paper_get_character_scope( $id );
	if ( ! $scope || ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) ) {
		ps_pen_paper_fail( __( 'Dieser Hilfebereich ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	$input = isset( $_POST['context_help'] ) ? wp_unslash( $_POST['context_help'] ) : null;
	$result = ps_pen_paper_save_context_help( $scope, $input, ps_pen_paper_posted_text( 'context_help_revision' ) );
	if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
	$url = 'pspp_universe' === $scope->post_type
		? ( ps_pen_paper_settings_return_url( $id, $page_id, 'general' ) ?: ps_pen_paper_universe_url( $id, $page_id, 0, 'settings' ) )
		: ( $page_id ? ps_pen_paper_game_url( $page_id, $id ) : ps_pen_paper_admin_url( $id ) );
	wp_safe_redirect( $url . '#pspp-context-help' ); exit;
}
