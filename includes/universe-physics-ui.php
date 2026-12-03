<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_program_execution_permission( $request ) {
	$universe = ps_pen_paper_get_universe( (int) $request['id'] );
	return current_user_can( 'read' ) && ps_pen_paper_can_manage_universe( $universe )
		? true : new WP_Error( 'forbidden', __( 'Dieses Universum darfst du nicht verwalten.', 'ps-pen-paper' ), array( 'status' => 403 ) );
}

function ps_pen_paper_program_execution_request( $request ) {
	$allowed = ps_pen_paper_program_execution_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$id = (int) $request['id'];
	$input = $request->get_json_params();
	$result_type = is_array( $input ) && array_key_exists( 'result_type', $input ) ? $input['result_type'] : 'any';
	if ( ! is_array( $input ) || ! isset( $input['operation'], $input['program_id'], $input['program'], $input['revision'], $input['epoch'], $input['participants'] ) ||
		! in_array( $input['operation'], array( 'prepare', 'execute' ), true ) || ! is_string( $input['program_id'] ) || ! wp_is_uuid( $input['program_id'] ) ||
		! in_array( $result_type, array( 'any', 'number', 'text', 'boolean' ), true ) ||
		! ps_pen_paper_physics_program_valid( $input['program'] ) || ! is_string( $input['revision'] ) || ! is_string( $input['epoch'] ) ||
		! is_array( $input['participants'] ) || array( 'actor', 'target' ) !== array_keys( $input['participants'] ) ||
		! is_int( $input['participants']['actor'] ) || ! is_int( $input['participants']['target'] ) ||
		$input['participants']['actor'] < 0 || $input['participants']['target'] < 0 ||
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
	if ( (string) $document['revision'] !== $input['revision'] ||
		( $document['physics_programs'][ $input['program_id'] ] ?? null ) !== $input['program'] ) {
		return new WP_Error( 'conflict', __( 'Das Universum oder die Physikregel wurde geändert. Speichere die Physikregel und berechne die Vorschau erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	if ( (int) ini_get( 'max_execution_time' ) <= 0 && wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) ) <= 0 ) {
		return new WP_Error( 'program_limits_missing', __( 'Die Ausführung benötigt ein konfiguriertes PHP-Zeit- oder Speicherlimit.', 'ps-pen-paper' ), array( 'status' => 500 ) );
	}
	$seconds = (int) ini_get( 'max_execution_time' );
	$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
	if ( 'prepare' === $input['operation'] ) {
		$result = ps_pen_paper_prepare_program_character_execution( $id, $input['revision'], $input['program_id'], $input['program'], $input['participants'], $epoch, $deadline, $result_type );
	} else {
		$result = ps_pen_paper_execute_program_character_preview( $id, $input['token'], $input['program'], $input['participants'], $deadline, $input['program_id'], $result_type );
		if ( true === $result ) { $result = array( 'executed' => true ); }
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
	register_rest_route( 'ps-pen-paper/v1', '/universes/(?P<id>[1-9]\d*)/program-execution', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_program_execution_request', 'permission_callback' => 'ps_pen_paper_program_execution_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/universes/(?P<id>[1-9]\d*)/rule-containers', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_rule_container_request', 'permission_callback' => 'ps_pen_paper_program_execution_permission',
	) );
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/player-physics-preview', array(
		'methods' => 'POST', 'callback' => 'ps_pen_paper_player_physics_preview_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
}

function ps_pen_paper_player_physics_preview_request( $request ) {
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

function ps_pen_paper_rule_container_request( $request ) {
	$allowed = ps_pen_paper_program_execution_permission( $request );
	if ( is_wp_error( $allowed ) ) { return $allowed; }
	$id = (int) $request['id']; $input = $request->get_json_params();
	if ( ! is_array( $input ) || ! isset( $input['operation'], $input['rule_id'], $input['revision'], $input['epoch'] ) ||
		! in_array( $input['operation'], array( 'save', 'preview' ), true ) || ! is_string( $input['rule_id'] ) ||
		( '' !== $input['rule_id'] && ! wp_is_uuid( $input['rule_id'] ) ) ||
		! is_string( $input['revision'] ) || ! is_string( $input['epoch'] ) ) {
		return new WP_Error( 'invalid_rule_request', __( 'Die Regelanfrage ist unvollständig oder ungültig.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	$epoch = ps_pen_paper_scope_epoch( $id );
	if ( is_wp_error( $epoch ) ) { return $epoch; }
	if ( $epoch !== $input['epoch'] ) {
		return new WP_Error( 'scope_changed', __( 'Das Universum wurde wiederhergestellt. Bitte lade die Seite neu.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	if ( 'save' === $input['operation'] ) {
		$result = ps_pen_paper_save_physics_rule_container( $id, $input['rule_id'], $input['container'] ?? null, $input['revision'], $epoch );
		if ( ! is_wp_error( $result ) ) { $result = array( 'id' => $result, 'revision' => (int) $input['revision'] + 1 ); }
	} else {
		$result = ps_pen_paper_scope_lock( $id, function () use ( $id, $input, $epoch ) {
			if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $id ) ) || ps_pen_paper_scope_epoch( $id ) !== $epoch ) {
				return ps_pen_paper_physics_conflict();
			}
			$document = ps_pen_paper_universe_document( $id );
			if ( is_wp_error( $document ) ) { return $document; }
			if ( (string) $document['revision'] !== $input['revision'] || ! isset( $document['physics_rule_containers'][ $input['rule_id'] ] ) ) {
				return ps_pen_paper_physics_conflict();
			}
			if ( ! isset( $input['context'] ) || ! is_array( $input['context'] ) ||
				array( 'facts', 'state' ) !== array_keys( $input['context'] ) || ! is_array( $input['context']['facts'] ) || ! is_array( $input['context']['state'] ) ) {
				return ps_pen_paper_physics_program_error( __( 'Die Testwerte sind ungültig.', 'ps-pen-paper' ) );
			}
			if ( (int) ini_get( 'max_execution_time' ) <= 0 && wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) ) <= 0 ) {
				return ps_pen_paper_physics_program_error( __( 'Die Vorschau benötigt ein konfiguriertes PHP-Zeit- oder Speicherlimit.', 'ps-pen-paper' ) );
			}
			$rules = ps_pen_paper_get_rules( $id );
			if ( ! is_array( $rules ) || ! ps_pen_paper_valid_rules_document( $rules ) ) {
				return ps_pen_paper_physics_program_error( __( 'Das Würfelregelwerk ist nicht verfügbar.', 'ps-pen-paper' ) );
			}
			$seconds = (int) ini_get( 'max_execution_time' );
			$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
			return ps_pen_paper_preview_physics_rule_container( $document['physics_rule_containers'][ $input['rule_id'] ],
				$document['physics_programs'] ?? array(), $input['context']['facts'], $input['context']['state'], $rules['dice'],
				$deadline, ps_pen_paper_allowed_dice_mechanics( $rules ) );
		} );
	}
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data(); $data = is_array( $data ) ? $data : array();
		if ( ! isset( $data['status'] ) ) { $data['status'] = 'physics_conflict' === $result->get_error_code() ? 409 : 400; }
		return new WP_Error( $result->get_error_code(), $result->get_error_message(), $data );
	}
	$response = rest_ensure_response( $result ); $response->header( 'Cache-Control', 'no-store, private' );
	return $response;
}

function ps_pen_paper_ajax_physics_program() {
	$universe_id = ps_pen_paper_posted_id( 'campaign_id' );
	$universe = ps_pen_paper_get_universe( $universe_id );
	if ( ! current_user_can( 'read' ) || ! ps_pen_paper_can_manage_universe( $universe ) ||
		! wp_verify_nonce( ps_pen_paper_posted_text( '_wpnonce' ), 'pspp_campaign_' . $universe_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Die Berechtigung oder Sicherheitsprüfung ist nicht mehr gültig. Bitte lade die Seite neu.', 'ps-pen-paper' ) ), 403 );
	}
	$epoch = ps_pen_paper_scope_epoch( $universe_id );
	if ( is_wp_error( $epoch ) || $epoch !== ps_pen_paper_posted_text( 'pspp_scope_epoch' ) ) {
		wp_send_json_error( array( 'message' => __( 'Das Universum wurde wiederhergestellt. Bitte lade die Seite neu.', 'ps-pen-paper' ) ), 409 );
	}
	$raw = isset( $_POST['program'] ) && is_string( $_POST['program'] ) ? wp_unslash( $_POST['program'] ) : '';
	$program = json_decode( $raw, true );
	$id = ps_pen_paper_posted_text( 'program_id' );
	$revision = ps_pen_paper_posted_text( 'universe_revision' );
	$operation = ps_pen_paper_posted_text( 'program_operation' );
	if ( ! ps_pen_paper_physics_program_valid( $program ) ) {
		$error = ps_pen_paper_physics_program_validation_error( $program );
		$data = $error->get_error_data();
		$response = array( 'message' => $error->get_error_message() );
		if ( is_array( $data ) && isset( $data['path'] ) ) { $response['path'] = $data['path']; }
		wp_send_json_error( $response, 400 );
	}
	if ( '' !== $id && ! wp_is_uuid( $id ) ) {
		wp_send_json_error( array( 'message' => __( 'Die Kennung der Physikregel ist ungültig.', 'ps-pen-paper' ) ), 400 );
	}
	if ( 'save' === $operation ) {
		$result = ps_pen_paper_save_universe_physics_program( $universe_id, $id, $program, $revision );
	} elseif ( in_array( $operation, array( 'preview_characters', 'prepare_execution', 'execute_program' ), true ) ) {
		if ( (int) ini_get( 'max_execution_time' ) <= 0 && wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) ) <= 0 ) {
			$result = ps_pen_paper_physics_program_error( __( 'Die Vorschau benötigt ein konfiguriertes PHP-Zeit- oder Speicherlimit. Bitte informiere die Administration.', 'ps-pen-paper' ) );
		} else {
			$seconds = (int) ini_get( 'max_execution_time' );
			$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
			$participants = array( 'actor' => ps_pen_paper_posted_id( 'program_actor' ), 'target' => ps_pen_paper_posted_id( 'program_target' ) );
			if ( 'execute_program' === $operation ) {
				$result = ps_pen_paper_execute_program_character_preview( $universe_id, ps_pen_paper_posted_text( 'program_preview_token' ), $program, $participants, $deadline );
			} elseif ( 'prepare_execution' === $operation ) {
				$result = ps_pen_paper_prepare_program_character_execution( $universe_id, $revision, $id, $program, $participants, $epoch, $deadline );
			} else {
				$result = ps_pen_paper_physics_program_character_preview( $universe_id, $revision, $id, $program, $participants, $epoch, $deadline );
			}
		}
	} elseif ( 'preview' === $operation ) {
		$document = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $document ) ) { $result = $document; }
		elseif ( (string) $document['revision'] !== $revision || ( '' !== $id && ! isset( $document['physics_programs'][ $id ] ) ) ) {
			$result = new WP_Error( 'conflict', __( 'Das Universum oder die Physikregel wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		} else {
			$raw_context = isset( $_POST['context'] ) && is_string( $_POST['context'] ) ? wp_unslash( $_POST['context'] ) : '';
			$context = json_decode( $raw_context, true );
			$rules = ps_pen_paper_get_rules( $universe_id );
			if ( ! is_array( $context ) || array( 'facts', 'state' ) !== array_keys( $context ) ||
				! is_array( $context['facts'] ) || ! is_array( $context['state'] ) ||
				! is_array( $rules ) || ! isset( $rules['dice'] ) || ! is_array( $rules['dice'] ) ) {
				$result = ps_pen_paper_physics_program_error( __( 'Die Vorschauwerte oder das Würfelregelwerk sind ungültig.', 'ps-pen-paper' ) );
			} elseif ( (int) ini_get( 'max_execution_time' ) <= 0 && wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) ) <= 0 ) {
				$result = ps_pen_paper_physics_program_error( __( 'Die Vorschau benötigt ein konfiguriertes PHP-Zeit- oder Speicherlimit. Bitte informiere die Administration.', 'ps-pen-paper' ) );
			} else {
				$seconds = (int) ini_get( 'max_execution_time' );
				$deadline = $seconds > 0 ? microtime( true ) + $seconds * 0.8 : INF;
				$raw_event = isset( $_POST['event_context'] ) && is_string( $_POST['event_context'] ) ? trim( wp_unslash( $_POST['event_context'] ) ) : '';
				if ( '' !== $raw_event ) {
					$event = json_decode( $raw_event, true );
					$result = ps_pen_paper_physics_program_event_preview( $program, $document['physics_programs'] ?? array(),
						ps_pen_paper_physics_program_triggers( $document ), ps_pen_paper_physics_event_tags( $document ), $event,
						$context['facts'], $context['state'], $rules['dice'], '' === $id ? null : $id, $deadline, null, ps_pen_paper_allowed_dice_mechanics( $rules ) );
				} else {
					$result = ps_pen_paper_physics_program_preview( $program, $document['physics_programs'] ?? array(),
						$context['facts'], $context['state'], $rules['dice'], '' === $id ? null : $id, $deadline, null, null, null, null, ps_pen_paper_allowed_dice_mechanics( $rules ) );
				}
			}
		}
	} else {
		$result = ps_pen_paper_physics_program_error( __( 'Unbekannte Physikregel-Aktion.', 'ps-pen-paper' ) );
	}
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data();
		$error = array( 'message' => $result->get_error_message() );
		if ( is_array( $data ) && isset( $data['path'] ) ) { $error['path'] = $data['path']; }
		wp_send_json_error( $error, 400 );
	}
	wp_send_json_success( 'save' === $operation ? array( 'id' => $result, 'revision' => (int) $revision + 1 ) : $result );
}

function ps_pen_paper_render_physics_program_editor( $universe, $document ) {
	$index = ps_pen_paper_physics_source_index( (int) $universe->ID );
	if ( is_wp_error( $index ) ) { echo '<p role="alert">' . esc_html( $index->get_error_message() ) . '</p>'; return; }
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
			'url' => rest_url( 'ps-pen-paper/v1/campaigns/' . $round->ID . '/player-physics-preview' ) );
	}
	$data = array( 'program' => $program, 'programs' => $programs, 'ruleContainers' => $document['physics_rule_containers'] ?? array(),
		'triggers' => ps_pen_paper_physics_program_triggers( $document ), 'id' => $id,
		'index' => $index, 'characters' => $characters, 'playerRounds' => $player_rounds, 'universe' => (int) $universe->ID, 'revision' => $document['revision'],
		'epoch' => $epoch, 'nonce' => wp_create_nonce( 'pspp_campaign_' . $universe->ID ),
		'url' => admin_url( 'admin-ajax.php' ), 'restUrl' => rest_url( 'ps-pen-paper/v1/universes/' . $universe->ID . '/program-execution' ),
		'ruleUrl' => rest_url( 'ps-pen-paper/v1/universes/' . $universe->ID . '/rule-containers' ),
		'restNonce' => wp_create_nonce( 'wp_rest' ) );
	echo '<section class="pspp-card" id="pspp-program-editor" data-program-editor data-program-config="' . esc_attr( wp_json_encode( $data ) ) . '">';
	echo '<h4>' . esc_html__( 'Universumsphysik bearbeiten', 'ps-pen-paper' ) . '</h4>';
	echo '<p>' . esc_html__( 'Eine Physikregel enthält ihren Ablauf. Gespeicherte Regeln stehen über ihre Kennung als Bausteine für andere Regeln zur Verfügung. Automatische Aktionen und Kampagnenfiguren sind noch nicht angeschlossen.', 'ps-pen-paper' ) . '</p>';
	echo '<noscript><p role="alert">' . esc_html__( 'Der Physikeditor benötigt JavaScript.', 'ps-pen-paper' ) . '</p></noscript><div data-program-app></div></section>';
}

function ps_pen_paper_save_posted_physics_formula( $scope_id, $revision, $id ) {
	if ( 'complete' !== ps_pen_paper_posted_text( 'physics_formula_complete' ) ) {
		return new WP_Error( 'incomplete_physics', __( 'Der Formelentwurf wurde nicht vollständig übertragen. Bitte lade die Seite neu und versuche es erneut.', 'ps-pen-paper' ) );
	}
	$input = isset( $_POST['physics_formula'] ) ? wp_unslash( $_POST['physics_formula'] ) : null;
	if ( array_key_exists( 'physics_formula_rows', $_POST ) ) {
		$packed = wp_unslash( $_POST['physics_formula_rows'] );
		$rows = is_string( $packed ) ? json_decode( $packed, true ) : null;
		if ( ! is_array( $input ) || ! is_array( $rows ) || array( 'terms', 'effects' ) !== array_keys( $rows ) ||
			! is_array( $rows['terms'] ) || ! is_array( $rows['effects'] ) ||
			array_values( $rows['terms'] ) !== $rows['terms'] || array_values( $rows['effects'] ) !== $rows['effects'] ||
			array_key_exists( 'terms', $input ) || array_key_exists( 'effects', $input ) ) {
			return new WP_Error( 'incomplete_physics', __( 'Die Regelbausteine konnten nicht vollständig übertragen werden. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$input['terms'] = $rows['terms']; $input['effects'] = $rows['effects'];
	}
	if ( ! is_array( $input ) || ! isset( $input['description'] ) || ! is_string( $input['description'] ) ||
		'' === trim( sanitize_textarea_field( $input['description'] ) ) || strlen( $input['description'] ) > 2000 ) {
		return new WP_Error( 'physics_description_required', __( 'Bitte beschreibe, was die Physikregel bewirkt, zum Beispiel „Heilt die handelnde Figur“. Höchstens 2000 Zeichen.', 'ps-pen-paper' ), array( 'field' => 'physics_formula[description]' ) );
	}
	$definition = null;
	if ( isset( $input['trigger'] ) && is_string( $input['trigger'] ) &&
		( wp_is_uuid( $input['trigger'] ) || 'snapshot' === $input['trigger'] ) ) {
		$document = ps_pen_paper_universe_document( $scope_id );
		if ( is_wp_error( $document ) ) { return $document; }
		if ( (string) $document['revision'] !== $revision ) { return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) ); }
		if ( 'snapshot' === $input['trigger'] ) { $definition = $document['physics_formulas'][ $id ]['trigger_definition'] ?? null; }
		else {
			$selected = ps_pen_paper_physics_triggers( $document )[ $input['trigger'] ] ?? null;
			if ( $selected ) { $definition = array( 'id' => $input['trigger'], 'definition' => $selected, 'event_tags' => ps_pen_paper_physics_event_tags( $document ) ); }
		}
		if ( ! $definition ) { return new WP_Error( 'physics_trigger_missing', __( 'Der gewählte Auslöser ist nicht verfügbar.', 'ps-pen-paper' ) ); }
		$input['trigger'] = $definition['definition']['event'];
	}
	$formula = ps_pen_paper_universe_physics_prepare_formula( $input );
	if ( ! is_wp_error( $formula ) && $definition ) {
		$visibility = $formula['roll_visibility'] ?? null;
		$description = $formula['description'] ?? null;
		$comments = $formula['editor_comments'] ?? null;
		$output = $formula['output'] ?? null;
		$global = $formula['global'] ?? null;
		$category = $formula['category'] ?? null;
		unset( $formula['roll_visibility'], $formula['description'], $formula['editor_comments'], $formula['output'], $formula['global'], $formula['category'] );
		$formula['trigger_definition'] = $definition;
		if ( null !== $visibility ) { $formula['roll_visibility'] = $visibility; }
		if ( null !== $description ) { $formula['description'] = $description; }
		if ( null !== $comments ) { $formula['editor_comments'] = $comments; }
		if ( null !== $output ) { $formula['output'] = $output; }
		if ( null !== $global ) { $formula['global'] = $global; }
		if ( null !== $category ) { $formula['category'] = $category; }
	}
	return is_wp_error( $formula ) ? $formula : ps_pen_paper_save_universe_physics_formula( $scope_id, $id, $formula, $revision );
}

function ps_pen_paper_physics_posted_tags( $input, $field ) {
	if ( ! is_string( $input ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
	$tags = array_values( array_filter( array_map( 'trim', explode( ',', $input ) ), 'strlen' ) );
	$seen = array();
	foreach ( $tags as $tag ) {
		if ( in_array( $tag, $seen, true ) ) {
			return new WP_Error( 'physics_tags_duplicate', sprintf( __( 'Das Tag „%s“ steht mehrfach in dieser Liste. Entferne eine Wiederholung.', 'ps-pen-paper' ), $tag ), array( 'field' => $field ) );
		}
		$seen[] = $tag;
	}
	if ( ! ps_pen_paper_valid_gallery_tags( $tags ) ) {
		return new WP_Error( 'physics_tags_invalid', __( 'Bitte entferne doppelte Tags und verwende höchstens 30 Tags mit jeweils höchstens 80 Bytes.', 'ps-pen-paper' ), array( 'field' => $field ) );
	}
	return $tags;
}

function ps_pen_paper_save_posted_physics_configuration( $operation, $scope_id, $revision ) {
	if ( 'save_physics_formula' === $operation ) {
		return ps_pen_paper_save_posted_physics_formula( $scope_id, $revision, ps_pen_paper_posted_text( 'physics_formula_id' ) );
	}
	if ( 'save_physics_trigger' === $operation ) {
		$input = isset( $_POST['physics_trigger'] ) ? wp_unslash( $_POST['physics_trigger'] ) : null;
		if ( is_array( $input ) ) {
			foreach ( array( 'tags', 'any_tags', 'exclude_tags', 'categories' ) as $key ) {
				if ( ! isset( $input[ $key ] ) ) { continue; }
				$tags = ps_pen_paper_physics_posted_tags( $input[ $key ], 'physics_trigger[' . $key . ']' );
				if ( is_wp_error( $tags ) ) { return $tags; }
			}
		}
		if ( is_array( $input ) && isset( $input['name'] ) && is_string( $input['name'] ) && '' === trim( $input['name'] ) ) {
			return new WP_Error( 'physics_trigger_name', __( 'Bitte gib dem Auslöser einen Namen, zum Beispiel „Trank verwenden“.', 'ps-pen-paper' ), array( 'field' => 'physics_trigger[name]' ) );
		}
		if ( is_array( $input ) && isset( $input['event'], $input['operator'], $input['property'] ) &&
			'item_use' === $input['event'] && in_array( $input['operator'], array( 'eq', 'gte', 'lte' ), true ) &&
			is_string( $input['property'] ) && '' === trim( $input['property'] ) ) {
			return new WP_Error( 'physics_trigger_property', __( 'Für diesen Vergleich fehlt eine Gegenstandseigenschaft. Trage ihren Namen ein, zum Beispiel „Stärke“, oder wähle „Ohne Vergleich“.', 'ps-pen-paper' ), array( 'field' => 'physics_trigger[property]' ) );
		}
		if ( is_array( $input ) && isset( $input['event'], $input['kind'] ) && is_string( $input['kind'] ) && '' !== $input['kind'] &&
			( 'item_use' === $input['event'] ? ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $input['kind'] ) :
				! isset( ps_pen_paper_npc_kinds()[ $input['kind'] ] ) ) ) {
			return new WP_Error( 'physics_trigger_kind', __( 'Wähle für eine NPC-Reaktion eine vorhandene Bestiariums-Hauptart. Bei Gegenständen verwende die technische Gegenstandsart, zum Beispiel „tool“.', 'ps-pen-paper' ), array( 'field' => 'physics_trigger[kind]' ) );
		}
		$trigger = ps_pen_paper_prepare_physics_trigger( $input );
		if ( is_wp_error( $trigger ) ) { return $trigger; }
		if ( isset( $trigger['entry_tag'] ) ) {
			$universe = ps_pen_paper_get_universe( $scope_id );
			$records = 'item_use' === $trigger['event'] ? ps_pen_paper_item_catalogue( $universe ) : ps_pen_paper_npc_records( $universe );
			if ( is_wp_error( $records ) ) { return $records; }
			$found = false;
			foreach ( $records as $record ) {
				$entry = 'item_use' === $trigger['event'] ? $record['item'] : $record['npc'];
				if ( ( 'item_use' === $trigger['event'] || 'template' === $record['status'] ) && ( $entry['entry_tag'] ?? null ) === $trigger['entry_tag'] ) { $found = true; break; }
			}
			if ( ! $found ) {
				return new WP_Error( 'physics_entry_tag_invalid', __( 'Wähle einen verfügbaren Eintrag, der zum Ereignis passt. Ältere Vorlagen müssen zuerst erneut gespeichert werden.', 'ps-pen-paper' ), array( 'field' => 'physics_trigger[entry_tag]' ) );
			}
		}
		return ps_pen_paper_save_physics_trigger( $scope_id, ps_pen_paper_posted_text( 'physics_trigger_id' ), $trigger, $revision );
	}
	if ( 'save_physics_event_tags' === $operation ) {
		$input = isset( $_POST['physics_event_tags'] ) ? wp_unslash( $_POST['physics_event_tags'] ) : null;
		if ( ! is_array( $input ) || array_keys( ps_pen_paper_physics_event_tag_defaults() ) !== array_keys( $input ) ) { return ps_pen_paper_universe_physics_calculation_error(); }
		$tags = array();
		foreach ( $input as $event => $list ) {
			$tags[ $event ] = ps_pen_paper_physics_posted_tags( $list, 'physics_event_tags[' . $event . ']' );
			if ( is_wp_error( $tags[ $event ] ) ) { return $tags[ $event ]; }
		}
		return ps_pen_paper_save_physics_event_tags( $scope_id, $tags, $revision );
	}
	return ps_pen_paper_universe_physics_calculation_error();
}

function ps_pen_paper_ajax_save_universe_physics() {
	$scope_id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	$universe = ps_pen_paper_get_universe( $scope_id );
	if ( ! current_user_can( 'read' ) || ! ps_pen_paper_can_manage_universe( $universe ) ||
		( $page_id && ( ! ps_pen_paper_frontend_page( $page_id ) || ! in_array( ps_pen_paper_frontend_view(), array( 'lead', 'universes', 'campaigns', 'characters', 'settings' ), true ) ) ) ||
		! wp_verify_nonce( ps_pen_paper_posted_text( '_wpnonce' ), 'pspp_campaign_' . $scope_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Die Berechtigung oder Sicherheitsprüfung ist nicht mehr gültig. Bitte lade die Seite neu.', 'ps-pen-paper' ) ), 403 );
	}
	$epoch = ps_pen_paper_scope_epoch( $scope_id );
	if ( is_wp_error( $epoch ) || $epoch !== ps_pen_paper_posted_text( 'pspp_scope_epoch' ) ) {
		wp_send_json_error( array( 'message' => __( 'Das Universum wurde wiederhergestellt. Bitte lade die Seite neu.', 'ps-pen-paper' ) ), 409 );
	}
	$operation = ps_pen_paper_posted_text( 'pspp_operation' );
	$result = ps_pen_paper_save_posted_physics_configuration( $operation, $scope_id, ps_pen_paper_posted_text( 'universe_revision' ) );
	if ( is_wp_error( $result ) ) {
		$data = $result->get_error_data();
		$error = array( 'message' => $result->get_error_message() );
		if ( is_array( $data ) && isset( $data['field'] ) && is_string( $data['field'] ) ) { $error['field'] = $data['field']; }
		wp_send_json_error( $error, 400 );
	}
	$url = ps_pen_paper_universe_url( $scope_id, $page_id, 0, 'physics' );
	$trigger = 'save_physics_formula' !== $operation;
	wp_send_json_success( array( 'redirect' => add_query_arg( $trigger ? 'pspp_trigger_saved' : 'pspp_physics_saved', '1', $url ) . ( $trigger ? '#pspp-physics-triggers' : '#pspp-universe-physics' ) ) );
}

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
	if ( in_array( $operation, array( 'save_physics_event_tags', 'save_physics_trigger', 'save_physics_formula' ), true ) ) {
		$result = ps_pen_paper_save_posted_physics_configuration( $operation, $scope_id, $revision );
		if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
		$trigger = 'save_physics_formula' !== $operation;
		wp_safe_redirect( add_query_arg( $trigger ? 'pspp_trigger_saved' : 'pspp_physics_saved', '1', $url ) . ( $trigger ? '#pspp-physics-triggers' : '#pspp-universe-physics' ) ); exit;
	}
	if ( 'execute_physics_formula' === $operation ) {
		$result = ps_pen_paper_execute_universe_physics_preview( $scope_id, ps_pen_paper_posted_text( 'physics_preview_token' ) );
		if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
		wp_safe_redirect( add_query_arg( 'pspp_physics_executed', '1', $url ) . '#pspp-universe-physics' ); exit;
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
			$output_role = $formula['output']['visibility'] ?? '';
			if ( in_array( $output_role, array( 'actor', 'target' ), true ) ) {
				if ( empty( $participants[ $output_role ] ) ) {
					return new WP_Error( 'physics_output_recipient_missing', __( 'Wähle die Figur, deren Besitzer die Nachricht erhalten soll.', 'ps-pen-paper' ) );
				}
				$roles[ $output_role ] = true;
			}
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

function ps_pen_paper_render_physics_save_errors() {
	echo '<dialog data-physics-error-dialog aria-label="' . esc_attr__( 'Speichern nicht möglich', 'ps-pen-paper' ) . '"><p role="alert" data-physics-server-error></p><button type="button" data-physics-error-close>' . esc_html__( 'Schließen', 'ps-pen-paper' ) . '</button></dialog>';
	echo '<p role="alert" tabindex="-1" data-physics-error hidden></p>';
}

function ps_pen_paper_render_physics_trigger_form( $universe, $page_id, $document, $id, $trigger ) {
	ps_pen_paper_form_start( 'save_physics_trigger', 'pspp_campaign_' . $universe->ID, $universe->ID, $page_id );
	echo '<input type="hidden" name="universe_revision" value="' . esc_attr( $document['revision'] ) . '"><input type="hidden" name="physics_trigger_id" value="' . esc_attr( $id ) . '">';
	echo '<div data-physics-ajax-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-physics-network-error="' . esc_attr__( 'Die Antwort konnte nicht empfangen werden. Prüfe vor einem erneuten Versuch, ob der Auslöser gespeichert wurde.', 'ps-pen-paper' ) . '">';
	ps_pen_paper_render_physics_save_errors();
	echo '<div class="pspp-trigger-workspace"><div class="pspp-trigger-fields"><p>' . esc_html__( 'Ein Auslöser legt fest, bei welchem Ereignis und unter welchen Voraussetzungen eine zugeordnete aktive Regel geprüft wird. Er verändert allein noch keinen Spielstand.', 'ps-pen-paper' ) . '</p>';
	echo '<label>' . esc_html__( 'Name', 'ps-pen-paper' ) . ' <input required maxlength="200" placeholder="' . esc_attr__( 'Zum Beispiel: Heiltrank verwenden', 'ps-pen-paper' ) . '" name="physics_trigger[name]" value="' . esc_attr( $trigger['name'] ) . '"></label>';
	echo '<label>' . esc_html__( 'Ereignis', 'ps-pen-paper' ) . ' <select name="physics_trigger[event]">';
	foreach ( ps_pen_paper_physics_trigger_events() as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '"' . selected( $trigger['event'], $key, false ) . '>' . esc_html( $label ) . '</option>'; }
	echo '</select></label><label>' . esc_html__( 'Alle Tags (kommagetrennt)', 'ps-pen-paper' ) . ' <input name="physics_trigger[tags]" placeholder="' . esc_attr__( 'Zum Beispiel: Trank, Heilung', 'ps-pen-paper' ) . '" value="' . esc_attr( implode( ', ', $trigger['tags'] ) ) . '"></label>';
	echo '<p>' . esc_html__( 'Alle angegebenen Tags müssen beim Ereignis oder am Gegenstand beziehungsweise NPC vorhanden sein. Leer lassen, wenn keine Tags verlangt werden.', 'ps-pen-paper' ) . '</p>';
	echo '<label>' . esc_html__( 'Gegenstandseigenschaft für Vergleich', 'ps-pen-paper' ) . ' <input maxlength="200" placeholder="' . esc_attr__( 'Zum Beispiel: Stärke', 'ps-pen-paper' ) . '" name="physics_trigger[property]" value="' . esc_attr( $trigger['property'] ) . '"></label>';
	echo '<p>' . esc_html__( 'Nur beim Gegenstandsereignis mit Wertvergleich: Name einer ganzzahligen Eigenschaft des verwendeten Gegenstands. Bei NPC-Reaktionen wird stattdessen das Reaktionsergebnis verglichen.', 'ps-pen-paper' ) . '</p>';
	echo '<label>' . esc_html__( 'Wertvergleich', 'ps-pen-paper' ) . ' <select name="physics_trigger[operator]">';
	foreach ( array( 'any' => __( 'Ohne Vergleich', 'ps-pen-paper' ), 'eq' => __( 'Gleich', 'ps-pen-paper' ), 'gte' => __( 'Mindestens', 'ps-pen-paper' ), 'lte' => __( 'Höchstens', 'ps-pen-paper' ) ) as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '"' . selected( $trigger['operator'], $key, false ) . '>' . esc_html( $label ) . '</option>'; }
	echo '</select></label><label>' . esc_html__( 'Vergleichswert', 'ps-pen-paper' ) . ' <input type="number" min="-1000000" max="1000000" step="1" name="physics_trigger[value]" value="' . esc_attr( $trigger['value'] ) . '"></label>';
	echo '<label>' . esc_html__( 'Mindestens eines dieser Tags (kommagetrennt)', 'ps-pen-paper' ) . ' <input name="physics_trigger[any_tags]" placeholder="' . esc_attr__( 'Zum Beispiel: Trank, Schriftrolle', 'ps-pen-paper' ) . '" value="' . esc_attr( implode( ', ', $trigger['any_tags'] ?? array() ) ) . '"></label>';
	echo '<label>' . esc_html__( 'Keines dieser Tags (kommagetrennt)', 'ps-pen-paper' ) . ' <input name="physics_trigger[exclude_tags]" placeholder="' . esc_attr__( 'Zum Beispiel: Gesperrt', 'ps-pen-paper' ) . '" value="' . esc_attr( implode( ', ', $trigger['exclude_tags'] ?? array() ) ) . '"></label>';
	echo '<p>' . esc_html__( 'Alle drei Tag-Bedingungen werden zusammen geprüft. Leere Listen schränken den Auslöser nicht ein.', 'ps-pen-paper' ) . '</p>';
	$kind_list = wp_unique_id( 'pspp-physics-kind-' );
	echo '<label>' . esc_html__( 'Hauptart des Gegenstands oder Bestiariumseintrags', 'ps-pen-paper' ) . ' <input name="physics_trigger[kind]" list="' . esc_attr( $kind_list ) . '" maxlength="40" value="' . esc_attr( $trigger['kind'] ?? '' ) . '"></label>';
	echo '<datalist id="' . esc_attr( $kind_list ) . '">';
	foreach ( ps_pen_paper_npc_kinds() as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; }
	$kind_schema = ps_pen_paper_equipment_schema( $universe );
	if ( ! is_wp_error( $kind_schema ) ) {
		$item_kinds = array_unique( array_column( $kind_schema['slots'], 'kind' ) );
		foreach ( $item_kinds as $kind ) { echo '<option value="' . esc_attr( $kind ) . '">' . esc_html( $kind ) . '</option>'; }
	}
	echo '</datalist><p>' . esc_html__( 'Optional: Für NPC-Reaktionen die feste Bestiariumsart wählen; für Gegenstandsgebrauch die technische Gegenstandsart eintragen. Diese Systemkennung ist unabhängig von frei bearbeitbaren Tags. Leer bedeutet: jede Hauptart.', 'ps-pen-paper' ) . '</p>';
	if ( is_wp_error( $kind_schema ) ) { echo '<p role="alert">' . esc_html( $kind_schema->get_error_message() ) . '</p>'; }
	echo '<label>' . esc_html__( 'Erforderliche Katalogkategorien (kommagetrennt)', 'ps-pen-paper' ) . ' <input name="physics_trigger[categories]" placeholder="' . esc_attr__( 'Zum Beispiel: Pflanzen, Bosse', 'ps-pen-paper' ) . '" value="' . esc_attr( implode( ', ', $trigger['categories'] ?? array() ) ) . '"></label>';
	echo '<p>' . esc_html__( 'Alle angegebenen Kategorien müssen am verwendeten Gegenstand oder Bestiariumseintrag zugewiesen sein. Kategorien sind gemeinsam nutzbar und gelten zusätzlich zu den Tag-Bedingungen.', 'ps-pen-paper' ) . '</p>';
	$entries = array( __( 'Gegenstände', 'ps-pen-paper' ) => array(), __( 'Bestiarium', 'ps-pen-paper' ) => array() );
	static $catalogues = array();
	if ( ! isset( $catalogues[ $universe->ID ] ) ) {
		$catalogues[ $universe->ID ] = array( ps_pen_paper_item_catalogue( $universe ), ps_pen_paper_npc_records( $universe ) );
	}
	list( $items, $npcs ) = $catalogues[ $universe->ID ];
	if ( is_wp_error( $items ) ) { echo '<p role="alert">' . esc_html( $items->get_error_message() ) . '</p>'; }
	else { foreach ( $items as $item ) { if ( isset( $item['item']['entry_tag'] ) ) { $entries[ __( 'Gegenstände', 'ps-pen-paper' ) ][ $item['item']['entry_tag'] ] = $item['item']['name']; } } }
	if ( is_wp_error( $npcs ) ) { echo '<p role="alert">' . esc_html( $npcs->get_error_message() ) . '</p>'; }
	else { foreach ( $npcs as $npc ) { if ( 'template' === $npc['status'] && isset( $npc['npc']['entry_tag'] ) ) { $entries[ __( 'Bestiarium', 'ps-pen-paper' ) ][ $npc['npc']['entry_tag'] ] = $npc['npc']['name']; } } }
	$selected_tag = $trigger['entry_tag'] ?? '';
	echo '<label>' . esc_html__( 'Bestimmter Katalogeintrag', 'ps-pen-paper' ) . ' <select name="physics_trigger[entry_tag]"><option value="">' . esc_html__( 'Alle Einträge', 'ps-pen-paper' ) . '</option>';
	$found = false;
	foreach ( $entries as $label => $options ) {
		if ( ! $options ) { continue; }
		echo '<optgroup label="' . esc_attr( $label ) . '">';
		foreach ( $options as $tag => $name ) {
			if ( $tag === $selected_tag ) { $found = true; }
			echo '<option value="' . esc_attr( $tag ) . '"' . selected( $selected_tag, $tag, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</optgroup>';
	}
	if ( $selected_tag && ! $found ) { echo '<option selected value="' . esc_attr( $selected_tag ) . '">' . esc_html__( 'Gespeicherter Eintrag nicht verfügbar', 'ps-pen-paper' ) . '</option>'; }
	echo '</select></label><p>' . esc_html__( 'Optional: genau diesen Eintrag anhand seines unveränderlichen Tags auswählen. Ältere Vorlagen erhalten ihr Tag beim erneuten Speichern; bereits ausgegebene alte Exemplare behalten ihren alten Stand.', 'ps-pen-paper' ) . '</p>';
	echo '</div>';
	$policy = ps_pen_paper_character_policy( $universe->ID );
	echo '<aside class="pspp-trigger-palette"><strong>' . esc_html__( 'Tags einfügen', 'ps-pen-paper' ) . '</strong>';
	echo '<label>' . esc_html__( 'Einfügen in', 'ps-pen-paper' ) . ' <select data-physics-tag-target><option value="tags">' . esc_html__( 'Alle Tags', 'ps-pen-paper' ) . '</option><option value="any_tags">' . esc_html__( 'Mindestens ein Tag', 'ps-pen-paper' ) . '</option><option value="exclude_tags">' . esc_html__( 'Ausgeschlossene Tags', 'ps-pen-paper' ) . '</option><option value="categories">' . esc_html__( 'Erforderliche Katalogkategorien', 'ps-pen-paper' ) . '</option></select></label>';
	$event_tags = array();
	foreach ( ps_pen_paper_physics_event_tags( $document ) as $list ) { $event_tags = array_merge( $event_tags, $list ); }
	$groups = array( __( 'Ereignisse', 'ps-pen-paper' ) => array_values( array_unique( $event_tags ) ) );
	if ( is_wp_error( $policy ) ) { echo '<p role="alert">' . esc_html( $policy->get_error_message() ) . '</p>'; }
	else {
		$groups[ __( 'Universumsschlagwörter', 'ps-pen-paper' ) ] = ps_pen_paper_gallery_settings( $policy )['tags'];
		$groups[ __( 'Bestiariumskategorien', 'ps-pen-paper' ) ] = ps_pen_paper_catalogue_categories( $policy, 'npc' );
		$groups[ __( 'Gegenstandskategorien', 'ps-pen-paper' ) ] = ps_pen_paper_catalogue_categories( $policy, 'item' );
	}
	foreach ( $groups as $label => $tags ) {
		echo '<p><strong>' . esc_html( $label ) . '</strong></p>';
		foreach ( $tags as $tag ) { echo '<button type="button" class="button" data-physics-tag="' . esc_attr( $tag ) . '" hidden>' . esc_html( $tag ) . '</button> '; }
	}
	echo '<noscript>' . esc_html__( 'Tags können im Feld links eingetragen werden.', 'ps-pen-paper' ) . '</noscript></aside></div>';
	echo '<button type="submit" data-physics-save>' . esc_html__( 'Auslöser speichern', 'ps-pen-paper' ) . '</button></div></form>';
}

function ps_pen_paper_physics_starter_templates() {
	return array(
		'heal' => array(
			'name' => __( 'Heilen', 'ps-pen-paper' ),
			'description' => __( 'Addiert einen anpassbaren Wert zu einem gewählten Figurenfeld, beispielsweise Lebenspunkten.', 'ps-pen-paper' ),
			'operator' => 'add',
		),
		'attack' => array(
			'name' => __( 'Angriff', 'ps-pen-paper' ),
			'description' => __( 'Zieht einen anpassbaren Wert von einem gewählten Figurenfeld ab, beispielsweise Lebenspunkten.', 'ps-pen-paper' ),
			'operator' => 'subtract',
		),
	);
}

function ps_pen_paper_physics_rule_categories( $document ) {
	$categories = array();
	foreach ( $document['physics_formulas'] ?? array() as $formula ) {
		if ( isset( $formula['category'] ) && ! in_array( $formula['category'], $categories, true ) ) { $categories[] = $formula['category']; }
	}
	natcasesort( $categories );
	return array_values( $categories );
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
	echo '<div class="pspp-physics-workspace"><div data-physics-wizard data-physics-ajax-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-physics-network-error="' . esc_attr__( 'Die Antwort konnte nicht empfangen werden. Prüfe vor einem erneuten Versuch, ob die Regel gespeichert wurde.', 'ps-pen-paper' ) . '" data-step-error="' . esc_attr__( 'Bitte vervollständige zuerst diesen Schritt.', 'ps-pen-paper' ) . '" data-terms-error="' . esc_attr__( 'Bitte ergänze mindestens einen Rechenschritt, zum Beispiel die Zahl 1 oder einen W6.', 'ps-pen-paper' ) . '" data-field-error="' . esc_attr__( 'Wähle das Charakterfeld, dessen Wert verwendet werden soll.', 'ps-pen-paper' ) . '" data-slot-error="' . esc_attr__( 'Wähle den Ausrüstungsslot, zum Beispiel „Haupthand“.', 'ps-pen-paper' ) . '" data-property-error="' . esc_attr__( 'Trage den Namen der benötigten Eigenschaft ein, zum Beispiel „Stärke“.', 'ps-pen-paper' ) . '" data-number-error="' . esc_attr__( 'Gib eine ganze Zahl zwischen −1000000 und 1000000 ein.', 'ps-pen-paper' ) . '" data-division-error="' . esc_attr__( 'Division durch null ist nicht möglich. Trage einen anderen Divisor ein.', 'ps-pen-paper' ) . '" data-dice-error="' . esc_attr__( 'Ungültiger Würfelausdruck oder mehr als 100 Würfel. Beispiel: W20 + 2W6 - 1.', 'ps-pen-paper' ) . '" data-bounds-error="' . esc_attr__( 'Trage für die begrenzte Figurenwirkung mindestens eine Unter- oder Obergrenze ein.', 'ps-pen-paper' ) . '" data-effects-error="' . esc_attr__( 'Für diesen Auslöser, diese Bedingung oder eine aktive Regel ist mindestens eine Wirkung erforderlich. Füge eine Figurenwirkung hinzu und wähle ihr Charakterfeld.', 'ps-pen-paper' ) . '">';
	ps_pen_paper_render_physics_save_errors();
	$code_id = wp_unique_id( 'pspp-physics-code-' );
	echo '<details class="pspp-physics-code" data-physics-code data-invalid-json="' . esc_attr__( 'Ungültige JSON-Syntax. Bitte prüfe Anführungszeichen, Kommas und Klammern.', 'ps-pen-paper' ) . '" data-line="' . esc_attr__( 'Zeile', 'ps-pen-paper' ) . '" data-duplicate-key="' . esc_attr__( 'Doppelter Schlüssel:', 'ps-pen-paper' ) . '" data-invalid-shape="' . esc_attr__( 'Unbekannter, fehlender oder falsch aufgebauter Baustein:', 'ps-pen-paper' ) . '" data-invalid-value="' . esc_attr__( 'Unbekannter, ungültiger oder nicht verwendbarer Wert:', 'ps-pen-paper' ) . '" data-too-large="' . esc_attr__( 'Der Regeltext ist zu groß.', 'ps-pen-paper' ) . '" data-valid="' . esc_attr__( 'Text geprüft. Zum Übernehmen auf „Text in Bausteine übernehmen“ klicken.', 'ps-pen-paper' ) . '" data-applied="' . esc_attr__( 'Text und Bausteine sind synchron.', 'ps-pen-paper' ) . '" data-confirm-reset="' . esc_attr__( 'Die nicht übernommenen Textänderungen verwerfen?', 'ps-pen-paper' ) . '" hidden><summary>' . esc_html__( 'Texteditor öffnen', 'ps-pen-paper' ) . '</summary>';
	echo '<p>' . esc_html__( 'Der Text beschreibt dieselben Bausteine wie das Formular. Werte stehen in JSON-Zeichenketten; Kommentare gehören in „kommentar“. Übernimm Änderungen vor dem Wechsel zurück.', 'ps-pen-paper' ) . '</p>';
	echo '<label for="' . esc_attr( $code_id ) . '">' . esc_html__( 'Regeltext', 'ps-pen-paper' ) . '</label><textarea id="' . esc_attr( $code_id ) . '" data-physics-code-input spellcheck="false" rows="20"></textarea>';
	echo '<p data-physics-code-feedback role="status" aria-live="polite"></p><div data-physics-code-suggestions aria-label="' . esc_attr__( 'Vorschläge für den aktuellen Wert', 'ps-pen-paper' ) . '"></div>';
	echo '<button type="button" data-physics-code-apply>' . esc_html__( 'Text in Bausteine übernehmen', 'ps-pen-paper' ) . '</button> ';
	echo '<button type="button" data-physics-code-reset>' . esc_html__( 'Text aus Bausteinen neu laden', 'ps-pen-paper' ) . '</button></details>';
	echo '<section data-physics-step>';
	$name_hint = wp_unique_id( 'pspp-physics-name-error-' );
	$description_hint = wp_unique_id( 'pspp-physics-description-error-' );
	echo '<p><label>' . esc_html__( 'Name der Regel', 'ps-pen-paper' ) . ' <input name="physics_formula[name]" maxlength="200" required aria-describedby="' . esc_attr( $name_hint ) . '" data-physics-required="' . esc_attr__( 'Bitte gib einen Namen ein.', 'ps-pen-paper' ) . '" value="' . esc_attr( $formula['name'] ) . '"></label><small class="pspp-physics-required-error" id="' . esc_attr( $name_hint ) . '" hidden>' . esc_html__( 'Bitte gib einen Namen ein.', 'ps-pen-paper' ) . '</small></p>';
	echo '<p><label>' . esc_html__( 'Beschreibung der Regel', 'ps-pen-paper' ) . ' <textarea name="physics_formula[description]" maxlength="2000" required aria-describedby="' . esc_attr( $description_hint ) . '" data-physics-required="' . esc_attr__( 'Bitte beschreibe, was diese Regel bewirkt.', 'ps-pen-paper' ) . '">' . esc_textarea( $formula['description'] ?? '' ) . '</textarea></label><small class="pspp-physics-required-error" id="' . esc_attr( $description_hint ) . '" hidden>' . esc_html__( 'Bitte beschreibe, was diese Regel bewirkt.', 'ps-pen-paper' ) . '</small></p>';
	$category_list = wp_unique_id( 'pspp-physics-categories-' );
	echo '<p><label>' . esc_html__( 'Regelkategorie: vorhandene wählen oder neue eingeben', 'ps-pen-paper' ) . ' <input name="physics_formula[category]" list="' . esc_attr( $category_list ) . '" maxlength="80" value="' . esc_attr( $formula['category'] ?? '' ) . '"></label><datalist id="' . esc_attr( $category_list ) . '">';
	foreach ( ps_pen_paper_physics_rule_categories( $document ) as $category ) { echo '<option value="' . esc_attr( $category ) . '"></option>'; }
	echo '</datalist></p>';
	$global_value = array_key_exists( 'global', $formula ) ? ( $formula['global'] ? 'yes' : 'no' ) : '';
	echo '<div class="pspp-physics-output-block" data-physics-global-block><label>' . esc_html__( 'Global im Universum', 'ps-pen-paper' ) . ' <select name="physics_formula[global]"><option value=""' . selected( $global_value, '', false ) . '>' . esc_html__( 'Nicht festgelegt', 'ps-pen-paper' ) . '</option><option value="yes"' . selected( $global_value, 'yes', false ) . '>' . esc_html__( 'Ja', 'ps-pen-paper' ) . '</option><option value="no"' . selected( $global_value, 'no', false ) . '>' . esc_html__( 'Nein', 'ps-pen-paper' ) . '</option></select></label>';
	echo '<p>' . esc_html__( 'Globale Ausführung und Priorität sind noch nicht angeschlossen. „Ja“ kann deshalb nur als Entwurf gespeichert werden.', 'ps-pen-paper' ) . '</p><button type="button" data-physics-global-remove hidden>' . esc_html__( 'Global-Baustein entfernen', 'ps-pen-paper' ) . '</button></div>';
	echo '<h5>' . esc_html__( 'WENN · Auslöser', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Wähle, wann die zugeordnete aktive Regel geprüft wird. Ohne Auslöser ist sie nur manuell nach Vorschau ausführbar.', 'ps-pen-paper' ) . '</p>';
	echo '<p><label>' . esc_html__( 'Auslöser im Universum', 'ps-pen-paper' ) . ' <select name="physics_formula[trigger]">';
	$selected_trigger = isset( $formula['trigger_definition'] ) ? ( $id ? 'snapshot' : $formula['trigger_definition']['id'] ) : ( $formula['trigger'] ?? '' );
	if ( isset( $formula['trigger_definition'] ) && $id ) {
		echo '<option data-physics-event="' . esc_attr( $formula['trigger_definition']['definition']['event'] ) . '" value="snapshot" selected>' . esc_html( sprintf( __( 'Gespeicherte Auslöserfassung: %s', 'ps-pen-paper' ), $formula['trigger_definition']['definition']['name'] ) ) . '</option>';
	}
	foreach ( ps_pen_paper_physics_triggers( $document ) as $trigger_id => $trigger ) {
		echo '<option data-physics-event="' . esc_attr( $trigger['event'] ) . '" value="' . esc_attr( $trigger_id ) . '"' . selected( $selected_trigger, $trigger_id, false ) . '>' . esc_html( $trigger['name'] ) . '</option>';
	}
	foreach ( array( '' => __( 'Keine neue Auslöservorgabe', 'ps-pen-paper' ), 'item_use' => __( 'Bei Gegenstandsverbrauch', 'ps-pen-paper' ),
		'npc_decision' => __( 'Bei jeder ausgelösten NPC-Reaktion', 'ps-pen-paper' ), 'npc_success' => __( 'Bei erfolgreicher NPC-Reaktion', 'ps-pen-paper' ),
		'npc_failure' => __( 'Bei gescheiterter NPC-Reaktion', 'ps-pen-paper' ) ) as $key => $label ) {
		if ( '' !== $key && $key !== $selected_trigger ) { continue; }
		echo '<option data-physics-event="' . esc_attr( $key ) . '" value="' . esc_attr( $key ) . '"' . selected( $selected_trigger, $key, false ) . '>' . esc_html( $label . ( '' !== $key ? ' · ' . __( 'bisherige Fassung', 'ps-pen-paper' ) : '' ) ) . '</option>';
	}
	echo '</select></label></p>';
	echo '<p><label>' . esc_html__( 'Sichtbarkeit von Physikwürfen', 'ps-pen-paper' ) . ' <select name="physics_formula[roll_visibility]">';
	$allowed_visibilities = ps_pen_paper_allowed_roll_visibilities( $rules );
	$default_visibility = in_array( 'gm', $allowed_visibilities, true ) ? 'gm' : ( in_array( 'private', $allowed_visibilities, true ) ? 'private' : 'group' );
	if ( ! isset( $formula['roll_visibility'] ) && '' !== $id ) {
		echo '<option value="legacy" selected>' . esc_html__( 'Bisherige Darstellung beibehalten', 'ps-pen-paper' ) . '</option>';
	}
	foreach ( ps_pen_paper_roll_visibility_labels() as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $formula['roll_visibility'] ?? ( '' !== $id ? 'legacy' : $default_visibility ), $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label></p><p>' . esc_html__( 'Die Einstellung gilt für Würfelergebnisse und Rechenweg. Charakteränderungen bleiben auf den jeweiligen Bögen sichtbar. Die Sichtbarkeit muss im jeweiligen Regelwerk erlaubt sein.', 'ps-pen-paper' ) . '</p>';
	echo '</section><section data-physics-step>';
	echo '<h5>' . esc_html__( 'DANN · Berechnung', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Rechenschritte werden von oben nach unten ausgeführt. Beispiel: Erst den Figurenwert „Geschick“ wählen, danach einen W6 addieren. Das Ergebnis kann in einer Wirkung verwendet werden.', 'ps-pen-paper' ) . '</p>';
	$terms = $formula['terms'];
	$fields = $rules['fields'];
	$schema = ps_pen_paper_equipment_schema( $universe );
	$slots = is_wp_error( $schema ) ? array() : $schema['slots'];
	if ( is_wp_error( $schema ) ) { echo '<p role="alert">' . esc_html( $schema->get_error_message() ) . '</p>'; }
	$term_types = array( 'constant' => __( 'Zahl', 'ps-pen-paper' ), 'variable' => __( 'Variable', 'ps-pen-paper' ), 'dice' => __( 'Würfel', 'ps-pen-paper' ), 'actor_field' => __( 'Wert der handelnden Figur', 'ps-pen-paper' ), 'target_field' => __( 'Wert der betroffenen Figur', 'ps-pen-paper' ), 'actor_item' => __( 'Ausrüstung der handelnden Figur', 'ps-pen-paper' ), 'target_item' => __( 'Ausrüstung der betroffenen Figur', 'ps-pen-paper' ), 'used_item' => __( 'Eigenschaft des verwendeten Gegenstands', 'ps-pen-paper' ), 'npc_value' => __( 'Zahlenwert aus dem Bestiarium', 'ps-pen-paper' ) );
	$blank_count = $terms ? 1 : 4;
	while ( $blank_count-- > 0 ) { $terms[] = array( 'operator' => 'add', 'type' => 'constant', 'value' => '' ); }
	foreach ( $terms as $index => $term ) {
		$prefix = 'physics_formula[terms][' . $index . ']';
		echo '<fieldset data-physics-term><legend>' . esc_html( sprintf( __( 'Rechenschritt %d', 'ps-pen-paper' ), $index + 1 ) ) . '</legend>';
		echo '<label>' . esc_html__( 'Rechenzeichen', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[operator]' ) . '">';
		foreach ( array( 'add' => __( 'Plus', 'ps-pen-paper' ), 'subtract' => __( 'Minus', 'ps-pen-paper' ), 'multiply' => __( 'Mal', 'ps-pen-paper' ), 'divide' => __( 'Geteilt durch', 'ps-pen-paper' ) ) as $key => $label ) {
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
		if ( $is_field && ! $found ) { echo '<option data-physics-unavailable value="' . esc_attr( $term['value'] ) . '" selected>' . esc_html__( 'Nicht mehr verfügbares Feld', 'ps-pen-paper' ) . '</option>'; }
		echo '</select></label> <label data-physics-slot>' . esc_html__( 'Ausrüstungsslot', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[slot]' ) . '"><option value="">' . esc_html__( 'Bitte wählen', 'ps-pen-paper' ) . '</option>';
		$chosen_slot = $term['slot'] ?? '';
		foreach ( $slots as $slot_id => $slot ) {
			echo '<option value="' . esc_attr( $slot_id ) . '"' . selected( $chosen_slot, $slot_id, false ) . '>' . esc_html( $slot['label'] ) . '</option>';
		}
		if ( '' !== $chosen_slot && ! isset( $slots[ $chosen_slot ] ) ) { echo '<option data-physics-unavailable value="' . esc_attr( $chosen_slot ) . '" selected>' . esc_html__( 'Nicht mehr verfügbarer Slot', 'ps-pen-paper' ) . '</option>'; }
		echo '</select></label> <label data-physics-division>' . esc_html__( 'Divisionsergebnis runden', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[rounding]' ) . '">';
		foreach ( array( 'nearest' => __( 'Zur nächsten ganzen Zahl', 'ps-pen-paper' ), 'down' => __( 'Abrunden', 'ps-pen-paper' ), 'up' => __( 'Aufrunden', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $term['rounding'] ?? 'nearest', $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Kommentar zum Rechenschritt', 'ps-pen-paper' ) . ' <textarea name="' . esc_attr( $prefix . '[comment]' ) . '" maxlength="2000">' . esc_textarea( $formula['editor_comments']['terms'][ $index ] ?? '' ) . '</textarea></label> ';
		echo '<div data-physics-order-controls hidden><button type="button" data-physics-drag draggable="true">' . esc_html__( 'Ziehen', 'ps-pen-paper' ) . '</button> <button type="button" data-physics-move="up">' . esc_html__( 'Nach oben', 'ps-pen-paper' ) . '</button> <button type="button" data-physics-move="down">' . esc_html__( 'Nach unten', 'ps-pen-paper' ) . '</button></div>';
		echo '<button type="button" data-physics-remove hidden>' . esc_html__( 'Rechenschritt entfernen', 'ps-pen-paper' ) . '</button></fieldset>';
	}
	echo '<label data-physics-add-choice hidden>' . esc_html__( 'Baustein auswählen', 'ps-pen-paper' ) . ' <select data-physics-add-type>';
	foreach ( $term_types as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; }
	echo '</select></label> <button type="button" data-physics-add="term" hidden>' . esc_html__( '+ Rechenschritt hinzufügen', 'ps-pen-paper' ) . '</button>';
	echo '<p>' . esc_html__( 'Leere Rechenschritte werden nicht gespeichert.', 'ps-pen-paper' ) . '</p>';
	echo '</section><section data-physics-step>';
	$condition = $formula['condition'] ?? array( 'operator' => 'always', 'value' => 0 );
	echo '<h5>' . esc_html__( 'WENN · Ergebnisbedingung', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Nur wenn das berechnete Ergebnis diese Bedingung erfüllt, werden die Wirkungen angewendet. Beispiel: „Mindestens 10“ lässt die Wirkung ab Ergebnis 10 zu. „Immer“ verzichtet auf einen Vergleich.', 'ps-pen-paper' ) . '</p>';
	echo '<p><label>' . esc_html__( 'Ergebnisbedingung', 'ps-pen-paper' ) . ' <select name="physics_formula[condition][operator]">';
	foreach ( array( 'always' => __( 'Immer', 'ps-pen-paper' ), 'gte' => __( 'Mindestens', 'ps-pen-paper' ), 'lte' => __( 'Höchstens', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $condition['operator'], $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label> <label>' . esc_html__( 'Grenzwert', 'ps-pen-paper' ) . ' <input type="number" step="1" min="-1000000" max="1000000" name="physics_formula[condition][value]" value="' . esc_attr( $condition['value'] ) . '"></label></p>';
	echo '</section><section data-physics-step>';
	echo '<h5>' . esc_html__( 'DANN · Wirkungen', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Bestimme für jede Wirkung die Figur, das zu ändernde Feld und ob das Ergebnis oder ein fester Wert addiert oder abgezogen wird. Prozentwirkungen beziehen sich wahlweise auf den aktuellen oder maximalen Wert; gerundet wird die Änderung. Feldgrenzen werden geprüft.', 'ps-pen-paper' ) . '</p>';
	$effects = $formula['effects'] ?? array();
	$blank_count = $effects ? 1 : 3;
	while ( $blank_count-- > 0 ) { $effects[] = array( 'role' => 'target', 'field' => '', 'operator' => 'subtract' ); }
	foreach ( $effects as $index => $effect ) {
		$prefix = 'physics_formula[effects][' . $index . ']';
		$preset_effect = empty( $id ) && ! empty( $formula['starter_template'] ) && 0 === $index;
		echo '<fieldset data-physics-effect' . ( $preset_effect ? ' data-physics-preset-effect' : '' ) . '><legend>' . esc_html( sprintf( __( 'Wirkung %d', 'ps-pen-paper' ), $index + 1 ) ) . '</legend>';
		echo '<label>' . esc_html__( 'Figur', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[role]' ) . '">';
		foreach ( array( 'actor' => __( 'Handelnde Figur', 'ps-pen-paper' ), 'target' => __( 'Betroffene Figur', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $effect['role'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Charakterfeld', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[field]' ) . '"' . ( $preset_effect ? ' required' : '' ) . '><option value="">' . esc_html( $preset_effect ? __( 'Bitte Feld wählen', 'ps-pen-paper' ) : __( 'Keine Wirkung', 'ps-pen-paper' ) ) . '</option>';
		$found = false;
		foreach ( $fields as $field ) {
			if ( ! in_array( $field['type'], array( 'number', 'attribute', 'resource' ), true ) ) { continue; }
			if ( $field['id'] === $effect['field'] ) { $found = true; }
			echo '<option value="' . esc_attr( $field['id'] ) . '"' . selected( $effect['field'], $field['id'], false ) . '>' . esc_html( $field['label'] ) . '</option>';
		}
		if ( '' !== $effect['field'] && ! $found ) { echo '<option data-physics-unavailable value="' . esc_attr( $effect['field'] ) . '" selected>' . esc_html__( 'Nicht mehr verfügbares Feld', 'ps-pen-paper' ) . '</option>'; }
		echo '</select></label> <label>' . esc_html__( 'Rechenzeichen', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[operator]' ) . '">';
		foreach ( array( 'add' => __( 'Addieren', 'ps-pen-paper' ), 'subtract' => __( 'Abziehen', 'ps-pen-paper' ),
			'percent_add' => __( 'Prozent addieren', 'ps-pen-paper' ), 'percent_subtract' => __( 'Prozent abziehen', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $effect['operator'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Wert', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[source]' ) . '">';
		echo '<option value="result"' . selected( $effect['source'] ?? 'result', 'result', false ) . '>' . esc_html__( 'Formelergebnis', 'ps-pen-paper' ) . '</option>';
		echo '<option value="constant"' . selected( $effect['source'] ?? 'result', 'constant', false ) . '>' . esc_html__( 'Fester Wert', 'ps-pen-paper' ) . '</option></select></label> ';
		echo '<label>' . esc_html__( 'Fester Wert', 'ps-pen-paper' ) . ' <input type="number" step="1" min="-1000000" max="1000000" name="' . esc_attr( $prefix . '[amount]' ) . '" value="' . esc_attr( $effect['amount'] ?? 0 ) . '"></label> ';
		echo '<label data-physics-percent>' . esc_html__( 'Prozent beziehen auf', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[basis]' ) . '">';
		foreach ( array( 'current' => __( 'Aktueller Wert', 'ps-pen-paper' ), 'maximum' => __( 'Maximalwert', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $effect['basis'] ?? 'current', $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label data-physics-percent>' . esc_html__( 'Änderung runden', 'ps-pen-paper' ) . ' <select name="' . esc_attr( $prefix . '[rounding]' ) . '">';
		foreach ( array( 'nearest' => __( 'Zur nächsten ganzen Zahl', 'ps-pen-paper' ), 'down' => __( 'Abrunden', 'ps-pen-paper' ), 'up' => __( 'Aufrunden', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $effect['rounding'] ?? 'nearest', $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Kommentar zur Wirkung', 'ps-pen-paper' ) . ' <textarea name="' . esc_attr( $prefix . '[comment]' ) . '" maxlength="2000">' . esc_textarea( $formula['editor_comments']['effects'][ $index ] ?? '' ) . '</textarea></label> ';
		echo '<details data-physics-effect-bounds' . ( isset( $effect['bounds'] ) ? ' open' : '' ) . '><summary>' . esc_html__( 'Optionale feste Grenzen', 'ps-pen-paper' ) . '</summary><p>' . esc_html__( 'Das Ergebnis dieser Wirkung wird auf die eingetragenen Grenzen begrenzt. Leere Felder lassen die jeweilige Seite offen. Die Grenzen des Charakterfelds gelten weiterhin.', 'ps-pen-paper' ) . '</p>';
		echo '<label>' . esc_html__( 'Untergrenze', 'ps-pen-paper' ) . ' <input type="number" step="1" min="-1000000" max="1000000" name="' . esc_attr( $prefix . '[minimum]' ) . '" value="' . esc_attr( $effect['bounds']['min'] ?? '' ) . '"></label> ';
		echo '<label>' . esc_html__( 'Obergrenze', 'ps-pen-paper' ) . ' <input type="number" step="1" min="-1000000" max="1000000" name="' . esc_attr( $prefix . '[maximum]' ) . '" value="' . esc_attr( $effect['bounds']['max'] ?? '' ) . '"></label></details>';
		echo '<div data-physics-order-controls hidden><button type="button" data-physics-drag draggable="true">' . esc_html__( 'Ziehen', 'ps-pen-paper' ) . '</button> <button type="button" data-physics-move="up">' . esc_html__( 'Nach oben', 'ps-pen-paper' ) . '</button> <button type="button" data-physics-move="down">' . esc_html__( 'Nach unten', 'ps-pen-paper' ) . '</button></div>';
		echo '<button type="button" data-physics-remove hidden>' . esc_html__( 'Figurenwirkung entfernen', 'ps-pen-paper' ) . '</button></fieldset>';
	}
	echo '<button type="button" data-physics-add="effect" hidden>' . esc_html__( '+ Figurenwirkung hinzufügen', 'ps-pen-paper' ) . '</button>';
	echo '<p>' . esc_html__( 'Eine leere Wirkung wird nicht gespeichert. Automatische Auslöser gelten nur, wenn die aktive Regelfassung ausdrücklich einem Gegenstand oder einer NPC-Reaktion zugeordnet wurde.', 'ps-pen-paper' ) . '</p>';
	echo '</section><section data-physics-step>';
	echo '<div class="pspp-physics-output-block" data-physics-output-block>';
	echo '<h5>' . esc_html__( 'AUSGABE · Frontendnachricht', 'ps-pen-paper' ) . '</h5>';
	echo '<p><label>' . esc_html__( 'Frontend-Ausgabetext (optional)', 'ps-pen-paper' ) . ' <textarea name="physics_formula[output_text]" data-physics-output data-placeholder-error="' . esc_attr__( 'Unbekannter oder nicht mehr vorhandener Platzhalter.', 'ps-pen-paper' ) . '" maxlength="2000">' . esc_textarea( $formula['output']['text'] ?? '' ) . '</textarea></label></p>';
	echo '<p><label>' . esc_html__( 'Nachricht sichtbar für', 'ps-pen-paper' ) . ' <select name="physics_formula[output_visibility]">';
	foreach ( array( 'gm' => __( 'Spielleitung', 'ps-pen-paper' ), 'group' => __( 'Gruppe', 'ps-pen-paper' ), 'actor' => __( 'Besitzer der handelnden Figur und Spielleitung', 'ps-pen-paper' ), 'target' => __( 'Besitzer der betroffenen Figur und Spielleitung', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<option value="' . esc_attr( $key ) . '"' . selected( $formula['output']['visibility'] ?? 'gm', $key, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label></p>';
	echo '<p>' . esc_html__( 'Platzhalter einsetzen: Werte ohne Berechtigung erscheinen als „verborgen“. Änderungen an der Regel verändern frühere Nachrichten nicht.', 'ps-pen-paper' ) . '</p>';
	echo '<div data-physics-placeholders aria-label="' . esc_attr__( 'Verfügbare Platzhalter', 'ps-pen-paper' ) . '"></div>';
	echo '<noscript>' . esc_html__( 'Platzhalter: {regel}, {ergebnis}, {schritt_1} und je Wirkung {wirkung_1_vorher}, {wirkung_1_nachher}, {wirkung_1_aenderung}; die Nummer entspricht dem jeweiligen Baustein.', 'ps-pen-paper' ) . '</noscript>';
	echo '<button type="button" data-physics-output-remove data-confirm="' . esc_attr__( 'Den Ausgabetext aus diesem Entwurf entfernen?', 'ps-pen-paper' ) . '" hidden>' . esc_html__( 'Ausgabe-Baustein entfernen', 'ps-pen-paper' ) . '</button></div>';
	echo '<h5>' . esc_html__( 'Status und Freigabe', 'ps-pen-paper' ) . '</h5>';
	echo '<p>' . esc_html__( 'Ein Entwurf lässt sich prüfen, verändert aber keinen Spielstand. Erst eine aktive, ausdrücklich zugeordnete Regel kann automatisch wirken; die manuelle Ausführung benötigt eine bestätigte Vorschau.', 'ps-pen-paper' ) . '</p>';
	echo '<p><label>' . esc_html__( 'Status', 'ps-pen-paper' ) . ' <select name="physics_formula[status]">';
	echo '<option value="draft"' . selected( ! empty( $formula['active'] ), false, false ) . '>' . esc_html__( 'Entwurf', 'ps-pen-paper' ) . '</option>';
	echo '<option value="active"' . selected( ! empty( $formula['active'] ), true, false ) . '>' . esc_html__( 'Aktive Regel', 'ps-pen-paper' ) . '</option></select></label></p>';
	echo '</section>';
	echo '<input type="hidden" name="physics_formula_complete" value="complete">';
	echo '<button type="submit" data-physics-save>' . esc_html__( 'Regel speichern', 'ps-pen-paper' ) . '</button></div>';
	echo '<aside class="pspp-trigger-palette" data-physics-palette><strong>' . esc_html__( 'Bausteine', 'ps-pen-paper' ) . '</strong>';
	echo '<p>' . esc_html__( 'Per Klick oder Ziehen in den Regelaufbau einfügen. Eigene Regeln sind noch nicht als Bausteine angeschlossen.', 'ps-pen-paper' ) . '</p>';
	echo '<label data-physics-palette-search-wrap hidden>' . esc_html__( 'Bausteine suchen', 'ps-pen-paper' ) . ' <input type="search" data-physics-palette-search></label>';
	echo '<p data-physics-palette-no-results role="status" hidden>' . esc_html__( 'Keine passenden Bausteine gefunden.', 'ps-pen-paper' ) . '</p>';
	$rule_groups = array();
	foreach ( $document['physics_formulas'] ?? array() as $rule_id => $saved_rule ) {
		if ( $rule_id === $id ) { continue; }
		$group = $saved_rule['category'] ?? __( 'Nicht kategorisiert', 'ps-pen-paper' );
		$rule_groups[ $group ][] = $saved_rule;
		$global_group = __( 'Globale Physikregeln', 'ps-pen-paper' );
		if ( ! empty( $saved_rule['global'] ) && $global_group !== $group ) { $rule_groups[ $global_group ][] = $saved_rule; }
	}
	uksort( $rule_groups, 'strnatcasecmp' );
	foreach ( $rule_groups as $group => $saved_rules ) {
		echo '<details data-physics-palette-group><summary>' . esc_html( sprintf( __( 'Regeln · %s', 'ps-pen-paper' ), $group ) ) . '</summary>';
		echo '<p>' . esc_html__( 'Gespeicherte Regeln sind hier aufgeführt, aber noch nicht als Live-Bausteine einfügbar.', 'ps-pen-paper' ) . '</p>';
		foreach ( $saved_rules as $saved_rule ) {
			$label = $saved_rule['name'] . ' · ' . ( ! empty( $saved_rule['active'] ) ? __( 'Aktiv', 'ps-pen-paper' ) : __( 'Entwurf', 'ps-pen-paper' ) );
			echo '<button type="button" class="button" disabled title="' . esc_attr( $saved_rule['description'] ?? '' ) . '">' . esc_html( $label ) . '</button> ';
		}
		echo '</details>';
	}
	echo '<details data-physics-palette-group open><summary>' . esc_html__( 'System · Rechenzeichen', 'ps-pen-paper' ) . '</summary>';
	foreach ( array( 'add' => __( 'Plus', 'ps-pen-paper' ), 'subtract' => __( 'Minus', 'ps-pen-paper' ), 'multiply' => __( 'Mal', 'ps-pen-paper' ), 'divide' => __( 'Geteilt durch', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<button type="button" class="button" data-physics-palette-operator="' . esc_attr( $key ) . '" hidden>' . esc_html( $label ) . '</button> ';
	}
	echo '</details><details data-physics-palette-group><summary>' . esc_html__( 'Universum · Figurenwerte', 'ps-pen-paper' ) . '</summary>';
	echo '<label>' . esc_html__( 'Figurenwerte beziehen auf', 'ps-pen-paper' ) . ' <select data-physics-palette-role><option value="actor_field">' . esc_html__( 'Handelnde Figur', 'ps-pen-paper' ) . '</option><option value="target_field">' . esc_html__( 'Betroffene Figur', 'ps-pen-paper' ) . '</option></select></label>';
	foreach ( array( 'attribute' => __( 'Attribute', 'ps-pen-paper' ), 'resource' => __( 'Ressourcen', 'ps-pen-paper' ), 'number' => __( 'Zahlenfelder', 'ps-pen-paper' ) ) as $type => $label ) {
		$matches = array_filter( $fields, static function ( $field ) use ( $type ) { return $type === $field['type']; } );
		if ( ! $matches ) { continue; }
		echo '<p><strong>' . esc_html( $label ) . '</strong></p>';
		foreach ( $matches as $field ) { echo '<button type="button" class="button" data-physics-palette-field="' . esc_attr( $field['id'] ) . '" hidden>' . esc_html( $field['label'] ) . '</button> '; }
	}
	echo '</details><details data-physics-palette-group><summary>' . esc_html__( 'Universum · Würfel', 'ps-pen-paper' ) . '</summary>';
	if ( ! empty( $rules['dice'] ) && is_array( $rules['dice'] ) ) {
		echo '<p><strong>' . esc_html__( 'Erlaubte Würfel', 'ps-pen-paper' ) . '</strong></p>';
		foreach ( $rules['dice'] as $die ) { echo '<button type="button" class="button" data-physics-palette-die="' . esc_attr( 'W' . $die ) . '" hidden>' . esc_html( 'W' . $die ) . '</button> '; }
	}
	echo '</details><details data-physics-palette-group><summary>' . esc_html__( 'Gegenstände · Zahlenquellen', 'ps-pen-paper' ) . '</summary>';
	foreach ( array( 'actor_item' => __( 'Ausrüstung der handelnden Figur', 'ps-pen-paper' ), 'target_item' => __( 'Ausrüstung der betroffenen Figur', 'ps-pen-paper' ), 'used_item' => __( 'Verwendeter Gegenstand', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<button type="button" class="button" data-physics-palette-source="' . esc_attr( $key ) . '" hidden>' . esc_html( $label ) . '</button> ';
	}
	echo '<p>' . esc_html__( 'Eigenschaftsname und gegebenenfalls Ausrüstungsslot im eingefügten Schritt eintragen. Der Wert muss bei der Ausführung ganzzahlig vorhanden sein. Der verwendete Gegenstand ist nur beim automatischen Gegenstandsgebrauch verfügbar.', 'ps-pen-paper' ) . '</p>';
	echo '</details><details data-physics-palette-group><summary>' . esc_html__( 'Bestiarium · Zahlenquelle', 'ps-pen-paper' ) . '</summary>';
	echo '<button type="button" class="button" data-physics-palette-source="npc_value" hidden>' . esc_html__( 'Zahlenwert eines Bestiariumseintrags', 'ps-pen-paper' ) . '</button>';
	echo '<p>' . esc_html__( 'Den Namen des Zahlenwerts im eingefügten Schritt eintragen; der passende Eintrag muss bei der Ausführung verfügbar sein.', 'ps-pen-paper' ) . '</p>';
	echo '</details><details data-physics-palette-group><summary>' . esc_html__( 'System · Auslöservorgaben', 'ps-pen-paper' ) . '</summary>';
	echo '<p>' . esc_html__( 'Ein Klick wählt die Auslöservorgabe für diese Regel. Die Regel wirkt automatisch erst nach ausdrücklicher Zuordnung.', 'ps-pen-paper' ) . '</p>';
	$triggers = ps_pen_paper_physics_triggers( $document );
	foreach ( ps_pen_paper_physics_trigger_defaults() as $trigger_id => $default ) {
		$trigger = $triggers[ $trigger_id ];
		echo '<button type="button" class="button" data-physics-palette-trigger="' . esc_attr( $trigger_id ) . '" hidden>' . esc_html( $trigger['name'] ) . '</button> ';
	}
	echo '</details><details data-physics-palette-group><summary>' . esc_html__( 'System · Regelparameter', 'ps-pen-paper' ) . '</summary>';
	echo '<button type="button" class="button" data-physics-palette-global hidden>' . esc_html__( 'Global: Ja oder Nein', 'ps-pen-paper' ) . '</button>';
	echo '</details><details data-physics-palette-group><summary>' . esc_html__( 'System · Figurenwirkungen', 'ps-pen-paper' ) . '</summary>';
	echo '<p>' . esc_html__( 'Fügt der aktuellen Regel eine Zahlenwirkung hinzu. Figur und Figurenfeld können anschließend angepasst werden.', 'ps-pen-paper' ) . '</p>';
	foreach ( ps_pen_paper_physics_starter_templates() as $starter ) {
		echo '<button type="button" class="button" data-physics-palette-effect="' . esc_attr( $starter['operator'] ) . '" title="' . esc_attr( $starter['description'] ) . '" hidden>' . esc_html( $starter['name'] ) . '</button> ';
	}
	echo '<button type="button" class="button" data-physics-palette-effect="add" data-physics-palette-bounds hidden title="' . esc_attr__( 'Fügt eine Figurenwirkung mit festen Unter- und Obergrenzen hinzu.', 'ps-pen-paper' ) . '">' . esc_html__( 'Figurenwirkung mit festen Grenzen', 'ps-pen-paper' ) . '</button>';
	echo '</details><details data-physics-palette-group><summary>' . esc_html__( 'System · Ausgabe', 'ps-pen-paper' ) . '</summary>';
	echo '<button type="button" class="button" data-physics-palette-output hidden>' . esc_html__( 'Frontend-Ausgabe', 'ps-pen-paper' ) . '</button>';
	echo '<p>' . esc_html__( 'Ein optionaler Ausgabetext mit Sichtbarkeit und Platzhaltern pro Regel.', 'ps-pen-paper' ) . '</p></details>';
	echo '<p role="status" data-physics-palette-feedback data-limit="' . esc_attr__( 'Der Rechenschritt konnte nicht eingefügt werden. Bitte lade die Seite neu.', 'ps-pen-paper' ) . '" data-effect-limit="' . esc_attr__( 'Die Wirkung konnte nicht eingefügt werden. Bitte lade die Seite neu.', 'ps-pen-paper' ) . '" data-drop-error="' . esc_attr__( 'Dieser Baustein kann derzeit nur in seinem eigenen Bereich einsortiert werden.', 'ps-pen-paper' ) . '"></p>';
	echo '<noscript>' . esc_html__( 'Wähle die Bausteine im Formular aus.', 'ps-pen-paper' ) . '</noscript></aside></div></form>';
}

function ps_pen_paper_render_universe_physics( $universe, $page_id, $document, $campaign = null ) {
	$scope = $campaign ?: $universe;
	$campaign_id = $campaign ? (int) $campaign->ID : 0;
	echo '<h3>' . esc_html__( 'Universumsphysik', 'ps-pen-paper' ) . '</h3>';
	if ( ! $campaign ) { ps_pen_paper_render_physics_program_editor( $universe, $document ); }
	if ( ! $campaign ) { echo '<h4>' . esc_html__( 'Bisherige Einzelregeln', 'ps-pen-paper' ) . '</h4>'; }
	echo '<p>' . esc_html( $campaign
		? __( 'Aktive Regeln können nach ausdrücklicher Prüfung auf Kampagnenbögen angewendet werden. Bei gemeinsamen Bögen verändern Zahlenwirkungen die Kampagnenauflage; gemeinsame Ressourcen ändern den Basisbogen und können andere Kampagnen betreffen. Für diesen Bereich benötigst du die Leitung von Kampagne und Universum.', 'ps-pen-paper' )
		: __( 'Diese bisherigen Einzelregeln sind weiterhin mit Gegenständen und NPC-Reaktionen verbunden. Sie verwenden nicht den neuen Physikeditor.', 'ps-pen-paper' ) ) . '</p>';
	if ( isset( $_GET['pspp_physics_saved'] ) && '1' === $_GET['pspp_physics_saved'] ) { echo '<p role="status">' . esc_html__( 'Formelentwurf gespeichert.', 'ps-pen-paper' ) . '</p>'; }
	if ( isset( $_GET['pspp_trigger_saved'] ) && '1' === $_GET['pspp_trigger_saved'] ) { echo '<p role="status">' . esc_html__( 'Auslöser oder Basis-Tags gespeichert. Bereits zugeordnete Regelfassungen bleiben unverändert.', 'ps-pen-paper' ) . '</p>'; }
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
				$operator = array( 'add' => '+', 'subtract' => '−', 'multiply' => '×', 'divide' => '÷' );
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
					foreach ( $preview['effects']['steps'] as $index => $step ) {
						echo '<li>' . esc_html( sprintf( __( '%1$s – %2$s: %3$d → %4$d', 'ps-pen-paper' ), $step['name'], $step['field'], $step['before'], $step['after'] ) );
						$bounds = $preview['formula']['effects'][ $index ]['bounds'] ?? null;
						if ( $bounds ) {
							if ( null !== $bounds['min'] ) { echo ' · ' . esc_html( sprintf( __( 'Untergrenze: %d', 'ps-pen-paper' ), $bounds['min'] ) ); }
							if ( null !== $bounds['max'] ) { echo ' · ' . esc_html( sprintf( __( 'Obergrenze: %d', 'ps-pen-paper' ), $bounds['max'] ) ); }
						}
						echo '</li>';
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
	echo '<div class="pspp-physics-overview">';
	if ( ! $campaign ) { echo '<p><a class="button button-primary" href="#pspp-physics-new" data-physics-new>' . esc_html__( 'Neue Physikregel hinzufügen', 'ps-pen-paper' ) . '</a></p>'; }
	if ( ! $campaign ) {
		echo '<details class="pspp-fold" id="pspp-physics-triggers"><summary>' . esc_html__( 'Auslöser und Basis-Tags verwalten', 'ps-pen-paper' ) . '</summary>';
		echo '<p>' . esc_html__( 'Ereignisse liefern die unten festgelegten Basis-Tags. Weitere Tags kommen vom verwendeten Gegenstand oder der NPC-Vorlage. Auslöser können erforderliche, alternative und ausgeschlossene Tags kombinieren. Bei NPC-Reaktionen bezieht sich der Wertvergleich auf das Reaktionsergebnis.', 'ps-pen-paper' ) . '</p>';
		echo '<details><summary>' . esc_html__( 'Basis-Tags der Ereignisse bearbeiten', 'ps-pen-paper' ) . '</summary>';
		echo '<p>' . esc_html__( 'Die Tags gehören zum jeweiligen Ereignis; bei NPC-Reaktionen kommen die Tags für Erfolg oder Misserfolg hinzu. Änderungen gelten für neu ausgewählte Auslöserfassungen, nicht für bestehende Snapshots.', 'ps-pen-paper' ) . '</p>';
		ps_pen_paper_form_start( 'save_physics_event_tags', 'pspp_campaign_' . $universe->ID, $universe->ID, $page_id );
		echo '<input type="hidden" name="universe_revision" value="' . esc_attr( $document['revision'] ) . '">';
		echo '<div data-physics-ajax-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-physics-network-error="' . esc_attr__( 'Die Antwort konnte nicht empfangen werden. Prüfe vor einem erneuten Versuch, ob die Basis-Tags gespeichert wurden.', 'ps-pen-paper' ) . '">';
		ps_pen_paper_render_physics_save_errors();
		foreach ( ps_pen_paper_physics_event_tags( $document ) as $event => $tags ) {
			echo '<label>' . esc_html( ps_pen_paper_physics_trigger_events()[ $event ] ) . ' <input name="physics_event_tags[' . esc_attr( $event ) . ']" value="' . esc_attr( implode( ', ', $tags ) ) . '"></label>';
		}
		echo '<button type="submit" data-physics-save>' . esc_html__( 'Basis-Tags speichern', 'ps-pen-paper' ) . '</button></div></form></details>';
		foreach ( ps_pen_paper_physics_triggers( $document ) as $trigger_id => $trigger ) {
			echo '<details><summary>' . esc_html( $trigger['name'] . ' · ' . ps_pen_paper_physics_trigger_events()[ $trigger['event'] ] ) . '</summary>';
			ps_pen_paper_render_physics_trigger_form( $universe, $page_id, $document, $trigger_id, $trigger );
			echo '</details>';
		}
		echo '<details><summary>' . esc_html__( '+ Eigener Auslöser', 'ps-pen-paper' ) . '</summary>';
		ps_pen_paper_render_physics_trigger_form( $universe, $page_id, $document, '', array( 'name' => '', 'event' => 'item_use', 'tags' => array(), 'property' => '', 'operator' => 'any', 'value' => 0 ) );
		echo '</details></details>';
	}
	echo '<h4>' . esc_html__( 'Vorhandene Physikregeln', 'ps-pen-paper' ) . '</h4>';
	$formulas = array_filter( $document['physics_formulas'] ?? array(), static function ( $formula ) use ( $campaign ) {
		return ! $campaign || ! empty( $formula['active'] );
	} );
	$selected_id = isset( $_GET['pspp_physics_rule'] ) && is_string( $_GET['pspp_physics_rule'] ) ? wp_unslash( $_GET['pspp_physics_rule'] ) : '';
	if ( '' !== $selected_id && ( ! wp_is_uuid( $selected_id ) || ! isset( $formulas[ $selected_id ] ) ) ) {
		echo '<p role="alert">' . esc_html__( 'Diese Physikregel ist hier nicht verfügbar.', 'ps-pen-paper' ) . '</p>';
		$selected_id = '';
	}
	if ( ! $formulas ) { echo '<p>' . esc_html__( 'Hier sind noch keine Physikregeln verfügbar.', 'ps-pen-paper' ) . '</p>'; }
	echo '<div class="pspp-physics-toolbar" data-physics-controls hidden>';
	echo '<label>' . esc_html__( 'Regeln suchen', 'ps-pen-paper' ) . ' <input type="search" data-physics-search></label>';
	echo '<label>' . esc_html__( 'Auslöser / Geltung', 'ps-pen-paper' ) . ' <select data-physics-category><option value="all">' . esc_html__( 'Alle', 'ps-pen-paper' ) . '</option><option value="global">' . esc_html__( 'Globale Physikregeln', 'ps-pen-paper' ) . '</option><option value="manual">' . esc_html__( 'Manuell', 'ps-pen-paper' ) . '</option><option value="item">' . esc_html__( 'Gegenstandsgebrauch', 'ps-pen-paper' ) . '</option><option value="npc">' . esc_html__( 'NPC-Reaktion', 'ps-pen-paper' ) . '</option></select></label>';
	echo '<label>' . esc_html__( 'Regelkategorie', 'ps-pen-paper' ) . ' <select data-physics-rule-group><option value="">' . esc_html__( 'Alle Regelkategorien', 'ps-pen-paper' ) . '</option>';
	foreach ( ps_pen_paper_physics_rule_categories( array( 'physics_formulas' => $formulas ) ) as $category ) { echo '<option value="' . esc_attr( $category ) . '">' . esc_html( $category ) . '</option>'; }
	echo '</select></label>';
	echo '<label>' . esc_html__( 'Status', 'ps-pen-paper' ) . ' <select data-physics-filter><option value="all">' . esc_html__( 'Alle Regeln', 'ps-pen-paper' ) . '</option><option value="active">' . esc_html__( 'Aktive Regeln', 'ps-pen-paper' ) . '</option><option value="draft">' . esc_html__( 'Entwürfe', 'ps-pen-paper' ) . '</option></select></label>';
	echo '<label>' . esc_html__( 'Sortieren', 'ps-pen-paper' ) . ' <select data-physics-sort><option value="name">' . esc_html__( 'Name A–Z', 'ps-pen-paper' ) . '</option><option value="name-desc">' . esc_html__( 'Name Z–A', 'ps-pen-paper' ) . '</option><option value="category">' . esc_html__( 'Kategorie, dann Name', 'ps-pen-paper' ) . '</option><option value="status">' . esc_html__( 'Status, dann Name', 'ps-pen-paper' ) . '</option></select></label></div>';
	echo '<p data-physics-count role="status" aria-live="polite" data-template="' . esc_attr__( '%1$d Regeln · Seite %2$d von %3$d', 'ps-pen-paper' ) . '" data-empty="' . esc_attr__( 'Keine passenden Physikregeln gefunden.', 'ps-pen-paper' ) . '" hidden></p>';
	echo '<div class="pspp-physics-grid" data-physics-grid>';
	foreach ( $formulas as $id => $formula ) {
		$trigger_name = $formula['trigger_definition']['definition']['name'] ?? ( ps_pen_paper_physics_trigger_events()[ $formula['trigger'] ?? '' ] ?? __( 'Manuell', 'ps-pen-paper' ) );
		$event = $formula['trigger_definition']['definition']['event'] ?? ( $formula['trigger'] ?? '' );
		$category = ! empty( $formula['global'] ) ? 'global' : ( 'item_use' === $event ? 'item' : ( in_array( $event, array( 'npc_decision', 'npc_success', 'npc_failure' ), true ) ? 'npc' : 'manual' ) );
		$category_label = 'global' === $category ? __( 'Global', 'ps-pen-paper' ) : ( 'item' === $category ? __( 'Gegenstandsgebrauch', 'ps-pen-paper' ) : ( 'npc' === $category ? __( 'NPC-Reaktion', 'ps-pen-paper' ) : __( 'Manuell', 'ps-pen-paper' ) ) );
		$link = add_query_arg( 'pspp_physics_rule', $id, remove_query_arg( array( 'pspp_physics_saved', 'pspp_trigger_saved', 'pspp_physics_executed', 'pspp_physics_preview', 'pspp_physics_template' ) ) ) . '#pspp-physics-selected';
		$description = ! empty( $formula['description'] ) ? $formula['description'] : __( 'Für diese ältere Regel ist noch keine Beschreibung hinterlegt.', 'ps-pen-paper' );
		$rule_category = $formula['category'] ?? '';
		echo '<article class="pspp-physics-rule-card" data-physics-rule data-physics-name="' . esc_attr( $formula['name'] ) . '" data-physics-category="' . esc_attr( $category ) . '" data-physics-rule-group="' . esc_attr( $rule_category ) . '" data-physics-category-label="' . esc_attr( '' !== $rule_category ? $rule_category : $category_label ) . '" data-physics-status="' . esc_attr( ! empty( $formula['active'] ) ? 'active' : 'draft' ) . '" data-physics-search-text="' . esc_attr( $formula['name'] . ' ' . $trigger_name . ' ' . $category_label . ' ' . $rule_category . ' ' . $description ) . '">';
		echo '<h5>' . esc_html( $formula['name'] ) . '</h5><p class="pspp-physics-rule-meta">' . esc_html( $category_label ) . ( '' !== $rule_category ? ' · ' . esc_html( $rule_category ) : '' ) . ' · ' . esc_html( ! empty( $formula['active'] ) ? __( 'Aktiv', 'ps-pen-paper' ) : __( 'Entwurf', 'ps-pen-paper' ) ) . '</p>';
		echo '<p class="pspp-physics-rule-description">' . esc_html( $description ) . '</p>';
		echo '<a class="button" href="' . esc_url( $link ) . '">' . esc_html__( 'Details und Simulation', 'ps-pen-paper' ) . '</a></article>';
	}
	echo '</div><nav class="pspp-physics-pagination" data-physics-pagination aria-label="' . esc_attr__( 'Seiten der Physikregeln', 'ps-pen-paper' ) . '" hidden><button type="button" data-physics-prev>' . esc_html__( 'Zurück', 'ps-pen-paper' ) . '</button><button type="button" data-physics-next>' . esc_html__( 'Weiter', 'ps-pen-paper' ) . '</button></nav>';
	$characters = null; $npcs = null;
	foreach ( '' !== $selected_id ? array( $selected_id => $formulas[ $selected_id ] ) : array() as $id => $formula ) {
		$trigger_name = $formula['trigger_definition']['definition']['name'] ?? ( ps_pen_paper_physics_trigger_events()[ $formula['trigger'] ?? '' ] ?? __( 'Manuell', 'ps-pen-paper' ) );
		echo '<section class="pspp-card pspp-physics-selected" id="pspp-physics-selected"><h4>' . esc_html( $formula['name'] ) . '</h4><p>' . esc_html( ! empty( $formula['active'] ) ? __( 'Aktive Regel', 'ps-pen-paper' ) : __( 'Entwurf', 'ps-pen-paper' ) ) . ' · ' . esc_html( $trigger_name ) . '</p>';
		if ( ! empty( $formula['description'] ) ) { echo '<p>' . nl2br( esc_html( $formula['description'] ) ) . '</p>'; }
		else { echo '<p>' . esc_html__( 'Für diese ältere Regel ist noch keine Beschreibung hinterlegt.', 'ps-pen-paper' ) . '</p>'; }
		echo '<details><summary>' . esc_html__( 'Ablauf bearbeiten', 'ps-pen-paper' ) . '</summary>';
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
		$output_role = $formula['output']['visibility'] ?? '';
		if ( in_array( $output_role, array( 'actor', 'target' ), true ) ) {
			$roles[ $output_role ] = 'actor' === $output_role ? __( 'Handelnde Figur', 'ps-pen-paper' ) : __( 'Betroffene Figur', 'ps-pen-paper' );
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
		echo '<button type="submit">' . esc_html__( 'Simulation mit Beispielwerten öffnen', 'ps-pen-paper' ) . '</button></form></section>';
	}
	echo '</div>';
	if ( ! $campaign ) {
		$template = isset( $_GET['pspp_physics_template'] ) && is_string( $_GET['pspp_physics_template'] ) ? wp_unslash( $_GET['pspp_physics_template'] ) : '';
		$defaults = ps_pen_paper_physics_trigger_defaults();
		$starters = ps_pen_paper_physics_starter_templates();
		$draft = array( 'name' => '', 'terms' => array() );
		if ( isset( $defaults[ $template ] ) ) {
			$trigger = ps_pen_paper_physics_triggers( $document )[ $template ];
			$draft['name'] = $trigger['name'];
			$draft['terms'] = 'item_use' === $trigger['event'] ? array(
				array( 'operator' => 'add', 'type' => 'used_item', 'value' => 'Stufe' ),
				array( 'operator' => 'multiply', 'type' => 'constant', 'value' => 1 ),
			) : array( array( 'operator' => 'add', 'type' => 'constant', 'value' => 1 ) );
			$draft['trigger_definition'] = array( 'id' => $template, 'definition' => $trigger );
		} elseif ( isset( $starters[ $template ] ) ) {
			$starter = $starters[ $template ];
			$draft = array( 'name' => $starter['name'], 'description' => $starter['description'],
				'terms' => array( array( 'operator' => 'add', 'type' => 'constant', 'value' => 1 ) ),
				'effects' => array( array( 'role' => 'target', 'field' => '', 'operator' => $starter['operator'] ) ),
				'starter_template' => true );
		}
		echo '<details class="pspp-fold" id="pspp-physics-new"' . ( isset( $defaults[ $template ] ) || isset( $starters[ $template ] ) ? ' open' : '' ) . '><summary>' . esc_html__( 'Neue Physikregel hinzufügen', 'ps-pen-paper' ) . '</summary>';
		ps_pen_paper_render_universe_physics_formula_form( $universe, $page_id, $document, '', $draft );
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
