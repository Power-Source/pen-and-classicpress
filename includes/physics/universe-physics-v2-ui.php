<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/physics-scopes.php';
require_once __DIR__ . '/physics-rulebook.php';
require_once __DIR__ . '/physics-applicability.php';
require_once dirname( __DIR__ ) . '/rules/game-rulebook.php';
require_once __DIR__ . '/physics-context.php';

function ps_pen_paper_physics_engine_permission( $request ) {
	$universe = ps_pen_paper_get_universe( (int) $request['id'] );
	return current_user_can( 'read' ) && ps_pen_paper_can_manage_universe( $universe )
		? true : new WP_Error( 'forbidden', __( 'Dieses Universum darfst du nicht verwalten.', 'ps-pen-paper' ), array( 'status' => 403 ) );
}

function ps_pen_paper_physics_engine_request( $request ) {
	$allowed = ps_pen_paper_physics_engine_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$id = (int) $request['id'];
	if ( 'GET' === $request->get_method() ) {
		$index = ps_pen_paper_physics_source_index( $id );
		if ( is_wp_error( $index ) ) { return $index; }
		$response = rest_ensure_response( $index );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
	$input = $request->get_json_params();
	if ( is_array( $input ) && 'schedule' === ( $input['operation'] ?? null ) ) {
		if ( array( 'operation', 'program_id', 'at', 'interval', 'count', 'participants', 'revision', 'epoch' ) !== array_keys( $input ) ||
			! is_string( $input['program_id'] ) || ! wp_is_uuid( $input['program_id'] ) ||
			( null !== $input['at'] && ! is_int( $input['at'] ) ) || ! is_int( $input['interval'] ) ||
			! is_int( $input['count'] ) || ! is_array( $input['participants'] ) ||
			! is_string( $input['revision'] ) || ! is_string( $input['epoch'] ) ) {
			return new WP_Error( 'invalid_schedule', __( 'Der Zeitplan ist unvollständig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		$result = ps_pen_paper_save_physics_schedule( $id, $input['program_id'], $input['at'], $input['interval'], $input['count'], $input['participants'], $input['revision'], $input['epoch'] );
		if ( is_wp_error( $result ) ) { return $result; }
		$document = ps_pen_paper_universe_document( $id );
		if ( is_wp_error( $document ) ) { return $document; }
		$response = rest_ensure_response( array( 'revision' => $document['revision'], 'schedule' => $document['physics_schedules'][ $input['program_id'] ] ?? null ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
	if ( is_array( $input ) && 'create_symbol' === ( $input['operation'] ?? null ) ) {
		if ( array( 'operation', 'kind', 'scope', 'key', 'label', 'revision', 'epoch' ) !== array_keys( $input ) ||
			! is_string( $input['kind'] ) || ! is_string( $input['scope'] ) || ! is_string( $input['key'] ) ||
			! is_string( $input['label'] ) || ! is_string( $input['revision'] ) || ! is_string( $input['epoch'] ) ) {
			return new WP_Error( 'invalid_symbol_create', __( 'Die Symbol-Erstellung ist unvollständig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		$epoch = ps_pen_paper_scope_epoch( $id );
		if ( is_wp_error( $epoch ) ) { return $epoch; }
		if ( $epoch !== $input['epoch'] ) {
			return new WP_Error( 'scope_changed', __( 'Das Universum wurde wiederhergestellt. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$index = ps_pen_paper_create_physics_symbol( $id, $input['kind'], $input['scope'], $input['key'],
			$input['label'], $input['revision'], $epoch );
		if ( is_wp_error( $index ) ) { return $index; }
		$response = rest_ensure_response( $index );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
	if ( is_array( $input ) && 'sync_index' === ( $input['operation'] ?? null ) ) {
		if ( array( 'operation', 'revision', 'epoch' ) !== array_keys( $input ) ||
			! is_string( $input['revision'] ) || ! is_string( $input['epoch'] ) ) {
			return new WP_Error( 'invalid_symbol_sync', __( 'Die Symbolindex-Anfrage ist unvollständig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		$epoch = ps_pen_paper_scope_epoch( $id );
		if ( is_wp_error( $epoch ) ) { return $epoch; }
		if ( $epoch !== $input['epoch'] ) {
			return new WP_Error( 'scope_changed', __( 'Das Universum wurde wiederhergestellt. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$index = ps_pen_paper_sync_physics_symbol_index( $id, $input['revision'], $epoch );
		if ( is_wp_error( $index ) ) { return $index; }
		$response = rest_ensure_response( $index );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
	if ( is_array( $input ) && 'rename_symbol' === ( $input['operation'] ?? null ) ) {
		if ( array( 'operation', 'symbol_id', 'label', 'revision', 'epoch' ) !== array_keys( $input ) ||
			! is_string( $input['symbol_id'] ) || ! is_string( $input['label'] ) ||
			! is_string( $input['revision'] ) || ! is_string( $input['epoch'] ) ) {
			return new WP_Error( 'invalid_symbol_rename', __( 'Die Symbolumbenennung ist unvollständig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		$epoch = ps_pen_paper_scope_epoch( $id );
		if ( is_wp_error( $epoch ) ) { return $epoch; }
		if ( $epoch !== $input['epoch'] ) {
			return new WP_Error( 'scope_changed', __( 'Das Universum wurde wiederhergestellt. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$index = ps_pen_paper_rename_physics_symbol( $id, $input['symbol_id'], $input['label'], $input['revision'], $epoch );
		if ( is_wp_error( $index ) ) { return $index; }
		$response = rest_ensure_response( $index );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}
	$result_type = is_array( $input ) && array_key_exists( 'result_type', $input ) ? $input['result_type'] : 'any';
	if ( ! is_array( $input ) || ! isset( $input['operation'], $input['program_id'], $input['program'], $input['revision'], $input['epoch'] ) ||
		! in_array( $input['operation'], array( 'save', 'preview', 'prepare', 'execute' ), true ) ||
		! is_string( $input['program_id'] ) || ( '' !== $input['program_id'] && ! wp_is_uuid( $input['program_id'] ) ) ||
		! in_array( $result_type, array( 'any', 'number', 'text', 'boolean' ), true ) ||
		! ps_pen_paper_physics_program_valid( $input['program'] ) || ! is_string( $input['revision'] ) || ! is_string( $input['epoch'] ) ||
		( in_array( $input['operation'], array( 'preview', 'prepare', 'execute' ), true ) &&
			( ( '' === $input['program_id'] ? 'preview' !== $input['operation'] : ! wp_is_uuid( $input['program_id'] ) ) ||
				! isset( $input['participants'] ) || ! is_array( $input['participants'] ) ||
				array( 'actor', 'target' ) !== array_keys( $input['participants'] ) ||
				! is_int( $input['participants']['actor'] ) || ! is_int( $input['participants']['target'] ) ||
				$input['participants']['actor'] < 0 || $input['participants']['target'] < 0 ) ) ||
		( 'execute' === $input['operation'] && ( ! is_string( $input['token'] ?? null ) || ! wp_is_uuid( $input['token'] ) ) ) ) {
		return new WP_Error( 'invalid_program_request', __( 'Die Physikregel-Anfrage ist unvollständig oder ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$epoch = ps_pen_paper_scope_epoch( $id );
	if ( is_wp_error( $epoch ) ) { return $epoch; }
	if ( $epoch !== $input['epoch'] ) {
		return new WP_Error( 'scope_changed', __( 'Das Universum wurde wiederhergestellt. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	$document = ps_pen_paper_universe_document( $id );
	if ( is_wp_error( $document ) ) { return $document; }
	if ( (string) $document['revision'] !== $input['revision'] ) {
		return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Lade die Physikregel neu und wiederhole den Vorgang.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	if ( 'save' === $input['operation'] ) {
		$result = ps_pen_paper_save_universe_physics_program( $id, $input['program_id'], $input['program'], $input['revision'], $epoch );
		if ( ! is_wp_error( $result ) ) { $result = array( 'id' => $result, 'revision' => (int) $input['revision'] + 1 ); }
	} elseif ( 'preview' === $input['operation']
		? ( '' !== $input['program_id'] && ! isset( $document['physics_programs'][ $input['program_id'] ] ) )
		: ( $document['physics_programs'][ $input['program_id'] ] ?? null ) !== $input['program'] ) {
		return new WP_Error( 'conflict', __( 'Die Physikregel wurde geändert. Speichere sie und berechne die Vorschau erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	} elseif ( (int) ini_get( 'max_execution_time' ) <= 0 && wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) ) <= 0 ) {
		return new WP_Error( 'program_limits_missing', __( 'Die Ausführung benötigt ein konfiguriertes PHP-Zeit- oder Speicherlimit.', 'ps-pen-paper' ), array( 'status' => 500 ) );
	} else {
		$seconds = (int) ini_get( 'max_execution_time' );
		$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
		if ( 'preview' === $input['operation'] ) {
			$result = ps_pen_paper_physics_program_character_preview( $id, $input['revision'], $input['program_id'],
				$input['program'], $input['participants'], $epoch, $deadline );
		} elseif ( 'prepare' === $input['operation'] ) {
			$result = ps_pen_paper_prepare_program_character_execution( $id, $input['revision'], $input['program_id'], $input['program'], $input['participants'], $epoch, $deadline, $result_type );
		} else {
			$result = ps_pen_paper_execute_program_character_preview( $id, $input['token'], $input['program'], $input['participants'], $deadline, $input['program_id'], $result_type );
			if ( true === $result ) { $result = array( 'executed' => true ); }
		}
	}
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data();
		$data = is_array( $data ) ? $data : array();
		if ( ! isset( $data['status'] ) ) { $data['status'] = 'physics_conflict' === $result->get_error_code() ? 409 : 400; }
		return new WP_Error( $result->get_error_code(), $result->get_error_message(), $data );
	}
	$response = rest_ensure_response( $result );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function ps_pen_paper_register_program_routes() {
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/physics-editor', array(
		'methods' => array( 'GET', 'POST' ), 'callback' => 'ps_pen_paper_physics_editor_request',
		'permission_callback' => 'ps_pen_paper_physics_editor_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/universes/(?P<id>[1-9]\d*)/physics-engine', array(
		'methods' => array( 'GET', 'POST' ), 'callback' => 'ps_pen_paper_physics_engine_request', 'permission_callback' => 'ps_pen_paper_physics_engine_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/physics-engine', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_player_physics_engine_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
}

function ps_pen_paper_dispatch_physics_game_event( $programs, $triggers, $event_tags, $program_id, $event, $facts, $state, $allowed_dice, $deadline, $mechanics ) {
	if ( ! is_array( $programs ) || ! ps_pen_paper_physics_programs_valid( $programs ) ||
		! is_array( $triggers ) || ! is_array( $event_tags ) || ! is_array( $facts ) || ! is_array( $state ) ||
		! is_array( $allowed_dice ) || ! is_array( $mechanics ) ||
		( null !== $program_id && ( ! is_string( $program_id ) || ! wp_is_uuid( $program_id ) || ! isset( $programs[ $program_id ] ) ) ) ) {
		return ps_pen_paper_physics_program_error( __( 'Der Spielereignis-Aufruf oder seine Physikregel ist ungültig.', 'ps-pen-paper' ) );
	}
	$program = null === $program_id ? array(
		'version' => 2, 'name' => __( 'Spielereignis', 'ps-pen-paper' ),
		'description' => __( 'Führt alle passenden globalen Physikregeln aus.', 'ps-pen-paper' ), 'steps' => array(),
	) : $programs[ $program_id ];
	return ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event,
		$facts, $state, $allowed_dice, $program_id, $deadline, null, $mechanics );
}

function ps_pen_paper_player_physics_engine_request( $request ) {
	$allowed = ps_pen_paper_table_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$input = $request->get_json_params();
	if ( ! is_array( $input ) || count( $input ) !== 2 || array_diff( array_keys( $input ), array( 'epoch', 'program' ) ) ||
		! is_string( $input['epoch'] ) || ! ps_pen_paper_physics_program_valid( $input['program'] ) ) {
		return new WP_Error( 'invalid_player_physics_request', __( 'Die Spielervorschau ist unvollständig oder ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$seconds = (int) ini_get( 'max_execution_time' );
	if ( $seconds <= 0 && wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) ) <= 0 ) {
		return new WP_Error( 'program_limits_missing', __( 'Die Vorschau benötigt ein konfiguriertes PHP-Zeit- oder Speicherlimit.', 'ps-pen-paper' ), array( 'status' => 500 ) );
	}
	$result = ps_pen_paper_physics_player_preview( (int) $request['id'], $input['epoch'], $input['program'],
		$seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF );
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data(); $data = is_array( $data ) ? $data : array();
		if ( ! isset( $data['status'] ) ) { $data['status'] = 400; }
		return new WP_Error( $result->get_error_code(), $result->get_error_message(), $data );
	}
	$response = rest_ensure_response( $result );
	$response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function ps_pen_paper_render_physics_program_editor( $universe, $document ) {
	$index = ps_pen_paper_sync_physics_symbol_index( (int) $universe->ID, (string) $document['revision'] );
	if ( is_wp_error( $index ) ) { echo '<p role="alert">' . esc_html( $index->get_error_message() ) . '</p>'; return; }
	$document = ps_pen_paper_universe_document( (int) $universe->ID );
	if ( is_wp_error( $document ) ) { echo '<p role="alert">' . esc_html( $document->get_error_message() ) . '</p>'; return; }
	$programs = $document['physics_programs'] ?? array();
	$id = isset( $_GET['pspp_program'] ) && is_string( $_GET['pspp_program'] ) ? wp_unslash( $_GET['pspp_program'] ) : '';
	if ( '' !== $id && ( ! wp_is_uuid( $id ) || ! isset( $programs[ $id ] ) ) ) {
		echo '<p role="alert">' . esc_html__( 'Diese Physikregel ist nicht verfügbar.', 'ps-pen-paper' ) . '</p>'; return;
	}
	$program = '' === $id ? array( 'version' => 2, 'name' => '', 'description' => '', 'steps' => array() ) : $programs[ $id ];
	$epoch = ps_pen_paper_scope_epoch( (int) $universe->ID );
	if ( is_wp_error( $epoch ) ) { echo '<p role="alert">' . esc_html( $epoch->get_error_message() ) . '</p>'; return; }
	$characters = array();
	foreach ( ps_pen_paper_get_characters( $universe ) as $character ) {
		$state = ps_pen_paper_raw_character_state( (int) $character->ID );
		if ( is_wp_error( $state ) ) { echo '<p role="alert">' . esc_html( $state->get_error_message() ) . '</p>'; return; }
		if ( $state['active'] && null === $state['pending'] && ! isset( $state['context'] ) ) {
			$characters[ $character->ID ] = $state['active']['name'];
		}
	}
	$player_rounds = array();
	foreach ( get_posts( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'meta_key' => '_pspp_play_round', 'posts_per_page' => -1 ) ) as $round ) {
		if ( ! ps_pen_paper_can_view_campaign( $round ) ) { continue; }
		$play = ps_pen_paper_play_round( (int) $round->ID );
		if ( is_wp_error( $play ) ) { echo '<p role="alert">' . esc_html( $play->get_error_message() ) . '</p>'; return; }
		if ( ! $play || 'completed' === $play['status'] || ! ps_pen_paper_play_participant( $play, get_current_user_id() ) ) { continue; }
		$link = ps_pen_paper_get_universe_link( $play['source_id'] );
		if ( is_wp_error( $link ) ) { echo '<p role="alert">' . esc_html( $link->get_error_message() ) . '</p>'; return; }
		if ( (int) $universe->ID !== $link['universe_id'] ) { continue; }
		$round_epoch = ps_pen_paper_scope_epoch( (int) $round->ID );
		if ( is_wp_error( $round_epoch ) ) { echo '<p role="alert">' . esc_html( $round_epoch->get_error_message() ) . '</p>'; return; }
		$player_rounds[ $round->ID ] = array( 'name' => $round->post_title, 'epoch' => $round_epoch,
			'url' => rest_url( 'ps-pen-paper/v1/campaigns/' . $round->ID . '/physics-engine' ) );
	}
	$data = array( 'program' => $program, 'programs' => $programs,
		'triggers' => ps_pen_paper_physics_program_triggers( $document ), 'id' => $id,
		'index' => $index, 'characters' => $characters, 'playerRounds' => $player_rounds, 'universe' => (int) $universe->ID, 'revision' => $document['revision'],
		'schedule' => $document['physics_schedules'][ $id ] ?? null, 'clock' => $document['time'] ?? null, 'timeConfigured' => isset( $document['time'] ),
		'scheduleError' => get_transient( 'pspp_physics_schedule_error_' . (int) $universe->ID ),
		'epoch' => $epoch, 'restUrl' => rest_url( 'ps-pen-paper/v1/universes/' . $universe->ID . '/physics-engine' ),
		'restNonce' => wp_create_nonce( 'wp_rest' ) );
	echo '<section class="pspp-card" id="pspp-program-editor" data-program-editor data-program-config="' . esc_attr( wp_json_encode( $data ) ) . '">';
	echo '<h4>' . esc_html__( 'Universumsphysik bearbeiten', 'ps-pen-paper' ) . '</h4>';
	echo '<p>' . esc_html__( 'Physikregeln werden bei passenden Spielereignissen im verknüpften Universum ausgeführt. Gespeicherte Regeln können andere Regeln aufrufen.', 'ps-pen-paper' ) . '</p>';
	echo '<noscript><p role="alert">' . esc_html__( 'Der Physikeditor benötigt JavaScript.', 'ps-pen-paper' ) . '</p></noscript><div data-program-app></div></section>';
}

function ps_pen_paper_render_universe_physics( $universe, $page_id, $document, $campaign = null ) {
	if ( ! $campaign ) { ps_pen_paper_render_game_rulebook( $universe, $page_id ); }
	echo '<h3>' . esc_html__( 'Universumsphysik', 'ps-pen-paper' ) . '</h3>';
	if ( $campaign ) {
		echo '<p>' . esc_html__( 'Die V2-Physikregeln des Universums bestimmen Ereignisse und Wirkungen. Bearbeite sie im Physikeditor des Universums.', 'ps-pen-paper' ) . '</p>';
		return;
	}
	ps_pen_paper_render_physics_program_editor( $universe, $document );
}

function ps_pen_paper_render_campaign_physics( $campaign, $page_id = 0 ) {
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	if ( is_wp_error( $link ) ) { echo '<p role="alert">' . esc_html( $link->get_error_message() ) . '</p>'; return; }
	$universe = $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) { return; }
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
