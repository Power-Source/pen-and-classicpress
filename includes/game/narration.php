<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

// Erzähltexte der Spielleitung: Veröffentlichung, Auswahl- und Kurzantworten der Spielenden und Abschluss.
// Alles liegt als Protokollereignis vor, damit der Verlauf nachvollziehbar und später katalogisierbar bleibt.

function ps_pen_paper_narration_kinds() {
	return array( 'narration' => 'narration', 'narration_response' => 'narration_response', 'narration_closed' => 'narration_closed' );
}

function ps_pen_paper_valid_narration_text( $text, $max, $required = true ) {
	return is_string( $text ) && strlen( $text ) <= $max && ( ! $required || '' !== trim( $text ) ) &&
		wp_check_invalid_utf8( $text ) === $text && false === strpos( $text, "\0" );
}

function ps_pen_paper_valid_narration_payload( $kind, $payload ) {
	if ( ! is_array( $payload ) ) { return false; }
	if ( 'narration' === $kind ) {
		if ( array( 'id', 'text', 'choices', 'reply' ) !== array_keys( $payload ) || ! is_string( $payload['id'] ) || ! wp_is_uuid( $payload['id'] ) ||
			! ps_pen_paper_valid_narration_text( $payload['text'], 4000 ) || ! is_bool( $payload['reply'] ) ||
			! is_array( $payload['choices'] ) || array_keys( $payload['choices'] ) !== range( 0, count( $payload['choices'] ) - 1 ) && array() !== $payload['choices'] ||
			count( $payload['choices'] ) > 6 ) { return false; }
		$ids = array();
		foreach ( $payload['choices'] as $choice ) {
			if ( ! is_array( $choice ) || array( 'id', 'label', 'tags' ) !== array_keys( $choice ) || ! ps_pen_paper_valid_gallery_tags( $choice['tags'] ) || ! is_string( $choice['id'] ) || ! wp_is_uuid( $choice['id'] ) ||
				! ps_pen_paper_valid_narration_text( $choice['label'], 120 ) || isset( $ids[ $choice['id'] ] ) ) { return false; }
			$ids[ $choice['id'] ] = true;
		}
		return true;
	}
	if ( 'narration_response' === $kind ) {
		return array( 'narration_id', 'user_id', 'choice_id', 'reply' ) === array_keys( $payload ) && is_string( $payload['narration_id'] ) && wp_is_uuid( $payload['narration_id'] ) &&
			is_int( $payload['user_id'] ) && $payload['user_id'] > 0 && is_string( $payload['choice_id'] ) && ( '' === $payload['choice_id'] || wp_is_uuid( $payload['choice_id'] ) ) &&
			ps_pen_paper_valid_narration_text( $payload['reply'], 400, false ) && ( '' !== $payload['choice_id'] || '' !== trim( $payload['reply'] ) );
	}
	return 'narration_closed' === $kind && array( 'narration_id' ) === array_keys( $payload ) && is_string( $payload['narration_id'] ) && wp_is_uuid( $payload['narration_id'] );
}

function ps_pen_paper_valid_narration_event( $event ) {
	$kind = $event['kind'] ?? null;
	if ( ! is_string( $kind ) || ! isset( ps_pen_paper_narration_kinds()[ $kind ] ) ) { return false; }
	$keys = array( 'version', 'kind', 'visibility', 'recipient_id', 'actor_name', 'object_id', 'before', 'after', 'fields', 'rules_revision', $kind );
	if ( isset( $event['id'] ) ) { $keys[] = 'id'; }
	$response = 'narration_response' === $kind;
	return array_keys( $event ) === $keys && ( $response ? 'owner' : 'group' ) === ( $event['visibility'] ?? null ) && is_int( $event['recipient_id'] ?? null ) &&
		( $response ? ( $event['recipient_id'] ?? 0 ) === ( $event[ $kind ]['user_id'] ?? -1 ) : 0 === $event['recipient_id'] ) &&
		array( 'revision' => 0 ) === ( $event['before'] ?? null ) && array( 'revision' => 0 ) === ( $event['after'] ?? null ) && array() === ( $event['fields'] ?? null ) &&
		ps_pen_paper_valid_narration_payload( $kind, $event[ $kind ] );
}

function ps_pen_paper_write_narration_event( $campaign, $kind, $payload, $user_id = 0 ) {
	$rules = ps_pen_paper_get_rules( $campaign->ID );
	if ( is_wp_error( $rules ) ) { return $rules; }
	$visibility = 'narration_response' === $kind ? 'owner' : 'group';
	$event = array( 'version' => 1, 'kind' => $kind, 'visibility' => $visibility, 'recipient_id' => 'narration_response' === $kind ? $user_id : 0,
		'actor_name' => wp_get_current_user()->display_name, 'object_id' => (int) $campaign->ID, 'before' => array( 'revision' => 0 ),
		'after' => array( 'revision' => 0 ), 'fields' => array(), 'rules_revision' => (int) $rules['revision'], $kind => $payload );
	if ( ! ps_pen_paper_valid_narration_event( $event ) ) {
		return new WP_Error( 'invalid_narration', __( 'Die Erzählung ist unvollständig oder zu lang.', 'ps-pen-paper' ), array( 'status' => 400 ) );
	}
	return ps_pen_paper_insert_record( 'pspp_event', (int) $campaign->ID, array(
		'_pspp_event' => $event, '_pspp_visibility' => $visibility, '_pspp_recipient' => (string) $event['recipient_id'], '_pspp_actor' => (string) get_current_user_id(),
	) );
}

// Neuester Erzähltext mit Antworten. Spielende sehen nur ihre eigene Antwort, die Spielleitung alle.
function ps_pen_paper_parse_narration_choices( $lines ) {
	$choices = array();
	foreach ( $lines as $line ) {
		if ( ! is_string( $line ) || '' === trim( $line ) ) { continue; }
		$parts = explode( '|', $line, 2 );
		$tags = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $parts[1] ?? '' ) ), 'strlen' ) ) );
		$choices[] = array( 'id' => wp_generate_uuid4(), 'label' => trim( $parts[0] ), 'tags' => $tags );
	}
	return $choices;
}

// Katalog der Spielleitung: Erzählungen liegen als Mappeneintrag der Art „Erzählung“ vor.
function ps_pen_paper_narration_library( $campaign ) {
	$records = ps_pen_paper_folio_records( $campaign );
	$library = array();
	foreach ( is_wp_error( $records ) ? array() : $records as $id => $record ) {
		if ( 'narration' !== $record['draft']['type'] ) { continue; }
		$library[] = array( 'id' => $id, 'title' => $record['draft']['title'], 'text' => $record['draft']['text'],
			'choices' => $record['draft']['narration']['choices'] ?? '', 'reply' => $record['draft']['narration']['reply'] ?? true, 'scope' => 'campaign' );
	}
	return array_merge( $library, ps_pen_paper_universe_narration_library( $campaign ) );
}

// Universumsweiter Erzählkatalog: Vorlagen stehen allen Spielleitungen dieses Universums zur Verfügung.
function ps_pen_paper_valid_narration_catalog( $catalog ) {
	if ( ! is_array( $catalog ) || count( $catalog ) > 100 ) { return false; }
	foreach ( $catalog as $id => $entry ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_array( $entry ) || array( 'title', 'text', 'choices', 'reply' ) !== array_keys( $entry ) ||
			! ps_pen_paper_valid_narration_text( $entry['title'], 200 ) || ! ps_pen_paper_valid_narration_text( $entry['text'], 4000 ) ||
			! ps_pen_paper_valid_narration_text( $entry['choices'], 2000, false ) || ! is_bool( $entry['reply'] ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_campaign_narration_universe( $campaign ) {
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	if ( is_wp_error( $link ) || ! is_array( $link ) || empty( $link['universe_id'] ) ) { return null; }
	$universe = ps_pen_paper_get_universe( (int) $link['universe_id'] );
	return $universe ?: null;
}

function ps_pen_paper_save_universe_narration( $campaign, $entry, $remove_id = '' ) {
	$universe = ps_pen_paper_campaign_narration_universe( $campaign );
	if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Universumsleitung darf den Universumskatalog ändern.', 'ps-pen-paper' ), array( 'status' => 403 ) );
	}
	$universe_id = (int) $universe->ID;
	return ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $entry, $remove_id ) {
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		$catalog = $before['narration_catalog'] ?? array();
		if ( '' !== $remove_id ) { unset( $catalog[ $remove_id ] ); } else { $catalog[ wp_generate_uuid4() ] = $entry; }
		if ( ! ps_pen_paper_valid_narration_catalog( $catalog ) ) {
			return new WP_Error( 'invalid_narration', __( 'Der Eintrag ist ungültig oder der Universumskatalog ist voll.', 'ps-pen-paper' ), array( 'status' => 400 ) );
		}
		$after = $before; $after['revision']++; $after['narration_catalog'] = $catalog;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_universe_narration_library( $campaign ) {
	$universe = ps_pen_paper_campaign_narration_universe( $campaign );
	$document = $universe ? ps_pen_paper_universe_document( (int) $universe->ID ) : null;
	$library = array();
	foreach ( is_array( $document ) ? ( $document['narration_catalog'] ?? array() ) : array() as $id => $entry ) {
		$library[] = array( 'id' => $id, 'title' => $entry['title'], 'text' => $entry['text'], 'choices' => $entry['choices'], 'reply' => $entry['reply'], 'scope' => 'universe' );
	}
	return $library;
}

function ps_pen_paper_narration_state( $campaign ) {
	$is_gm = ps_pen_paper_can_manage_campaign( $campaign );
	$library = $is_gm ? ps_pen_paper_narration_library( $campaign ) : array();
	$members = ps_pen_paper_table_members( $campaign );
	$current = null;
	$closed = array();
	$responses = array();
	$pages = 1;
	for ( $page = 1; $page <= $pages && $page <= 25 && ! $current; $page++ ) {
	$journal = ps_pen_paper_get_events( $campaign, $page, false );
	if ( is_wp_error( $journal ) ) { return $journal; }
	$pages = $journal['pages'];
	foreach ( $journal['events'] as $event ) {
		if ( 'narration_closed' === $event['kind'] ) { $closed[ $event['narration_closed']['narration_id'] ] = true; }
		elseif ( 'narration_response' === $event['kind'] ) {
			$answer = $event['narration_response'];
			if ( ! isset( $responses[ $answer['narration_id'] ][ $answer['user_id'] ] ) ) { $responses[ $answer['narration_id'] ][ $answer['user_id'] ] = $answer; }
		} elseif ( 'narration' === $event['kind'] ) { $current = $event; break; }
	}
	}
	if ( ! $current ) { return array( 'narration' => null, 'revision' => 0, 'can_publish' => $is_gm, 'library' => $library ); }
	$narration = $current['narration'];
	$mine = $responses[ $narration['id'] ][ get_current_user_id() ] ?? null;
	$list = array();
	if ( $is_gm ) {
		foreach ( $responses[ $narration['id'] ] ?? array() as $user_id => $answer ) {
			$list[] = array( 'user_id' => $user_id, 'name' => $members[ $user_id ]['name'] ?? __( 'Unbekannt', 'ps-pen-paper' ), 'choice_id' => $answer['choice_id'], 'reply' => $answer['reply'] );
		}
	}
	$universe = $is_gm ? ps_pen_paper_campaign_narration_universe( $campaign ) : null;
	return array( 'revision' => (int) $current['id'], 'can_publish' => $is_gm, 'library' => $library, 'can_universe' => $universe && ps_pen_paper_can_manage_universe( $universe ), 'narration' => array(
		'id' => $narration['id'], 'text' => $narration['text'], 'choices' => $narration['choices'], 'reply' => $narration['reply'],
		'open' => ! isset( $closed[ $narration['id'] ] ), 'date' => $current['date'] ?? '',
		'mine' => $mine ? array( 'choice_id' => $mine['choice_id'], 'reply' => $mine['reply'] ) : null,
		'responses' => $list, 'is_gm' => $is_gm, 'member' => isset( $members[ get_current_user_id() ] ),
	) );
}

// Gemeinsamer Weg für Tisch-Ereignisse (Erzählwahl, Kartenhinweis, Markierung): Passende globale Regeln der
// einen Physik-Engine laufen in derselben Transaktion wie der Beleg; schlägt eine Regel fehl, wird nichts übernommen.
function ps_pen_paper_apply_table_event( $campaign, $event_name, $tags, $write, $atomic_id = 0, $actor_user_id = 0, $atomic_without_physics = false ) {
	// Ohne Physik läuft der Beleg in einer eigenen Transaktion, falls der Aufrufer eine verlangt.
	$plain_id = $atomic_id ?: ( $atomic_without_physics ? (int) $campaign->ID : 0 );
	$plain = static function () use ( $write, $plain_id ) { return $plain_id ? ps_pen_paper_atomic_event( $plain_id, $write ) : $write(); };
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	if ( is_wp_error( $link ) ) { return $link; }
	if ( ! is_array( $link ) || empty( $link['universe_id'] ) ) { return $plain(); }
	$characters = ps_pen_paper_get_characters( $campaign );
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	if ( is_wp_error( $round ) ) { return $round; }
	$character = null;
	if ( $actor_user_id ) {
		if ( $actor_user_id !== get_current_user_id() ) {
			return new WP_Error( 'table_event_actor_unavailable', __( 'Die handelnde Figur konnte nicht zugeordnet werden. Deine Wahl wurde nicht gespeichert.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$participant = $round ? ps_pen_paper_play_participant( $round, $actor_user_id ) : null;
		if ( $round && ! $participant ) {
			return new WP_Error( 'table_event_actor_unavailable', __( 'Du nimmst nicht mit einer aktiven Figur an dieser Runde teil. Deine Wahl wurde nicht gespeichert.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		foreach ( $characters as $candidate ) {
			if ( (int) $candidate->post_author !== $actor_user_id ||
				( $participant && (int) $candidate->ID !== $participant['character_id'] ) ) { continue; }
			if ( $character ) {
				return new WP_Error( 'table_event_actor_ambiguous', __( 'Du hast mehrere Figuren in dieser Kampagne. Wähle zunächst eine Runde mit deiner Figur; deine Wahl wurde nicht gespeichert.', 'ps-pen-paper' ), array( 'status' => 409 ) );
			}
			$character = $candidate;
		}
		if ( $participant && ! $character ) {
			return new WP_Error( 'table_event_actor_unavailable', __( 'Deine Figur ist nicht mehr verfügbar. Deine Wahl wurde nicht gespeichert.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
	} else {
		$participant = $round ? ps_pen_paper_play_participant( $round, get_current_user_id() ) : null;
		foreach ( $characters as $candidate ) {
			if ( (int) $candidate->post_author !== get_current_user_id() ) { continue; }
			if ( $round && ( ! $participant || (int) $candidate->ID !== $participant['character_id'] ) ) { continue; }
			if ( $character ) {
				$character = null;
				break;
			}
			$character = $candidate;
		}
	}
	$character_id = $character ? (int) $character->ID : 0;
	$context = ps_pen_paper_adventure_physics_context( $campaign, $character_id );
	if ( is_wp_error( $context ) ) { return $context; }
	$locks = array_values( array_unique( array_merge( array( (int) $campaign->ID ), $character ? array( $character_id ) : array(), $context['locks'] ) ) );
	$user_id = get_current_user_id();
	return ps_pen_paper_adventure_action_transaction( $campaign, $locks, $atomic_id ? $atomic_id : ( $character_id ? $character_id : (int) $campaign->ID ), function ( &$cache_ids ) use ( $campaign, $event_name, $tags, $character_id, $context, $write, $locks, $user_id ) {
		$campaign = ps_pen_paper_get_campaign( (int) $campaign->ID );
		if ( ! $campaign || $user_id !== get_current_user_id() || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) {
			return new WP_Error( 'table_event_actor_unavailable', __( 'Deine Berechtigung für diese Aktion hat sich geändert. Es wurde nichts gespeichert.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$character = $character_id ? ps_pen_paper_get_character( $campaign, $character_id ) : null;
		$round = ps_pen_paper_play_round( (int) $campaign->ID );
		if ( is_wp_error( $round ) ) { return $round; }
		$participant = $round ? ps_pen_paper_play_participant( $round, $user_id ) : null;
		$current_characters = array();
		foreach ( ps_pen_paper_get_characters( $campaign ) as $candidate ) {
			if ( (int) $candidate->post_author === $user_id &&
				( ! $round || ( $participant && (int) $candidate->ID === (int) $participant['character_id'] ) ) ) {
				$current_characters[] = (int) $candidate->ID;
			}
		}
		$current_character_id = 1 === count( $current_characters ) ? $current_characters[0] : 0;
		if ( $character_id !== $current_character_id ) {
			return new WP_Error( 'table_event_actor_unavailable', __( 'Die Zuordnung deiner handelnden Figur hat sich geändert. Bitte versuche die Aktion erneut.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		if ( $character_id && ( ! $character || (int) $character->post_author !== $user_id ||
			( $round && ( ! $participant || $character_id !== (int) $participant['character_id'] ) ) ) ) {
			return new WP_Error( 'table_event_actor_unavailable', __( 'Deine handelnde Figur ist nicht mehr verfügbar. Es wurde nichts gespeichert.', 'ps-pen-paper' ), array( 'status' => 409 ) );
		}
		$current_context = ps_pen_paper_adventure_physics_context( $campaign, $character_id );
		if ( is_wp_error( $current_context ) ) { return $current_context; }
		if ( $current_context['universe']->ID !== $context['universe']->ID || array_diff( $current_context['locks'], $locks ) ) {
			return ps_pen_paper_physics_conflict();
		}
		$event = array( 'event' => $event_name, 'tags' => $tags, 'properties' => array(), 'reaction_total' => null,
			'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null );
		$physics = ps_pen_paper_execute_physics_game_event_locked( $campaign, $current_context['universe'], $character, $current_context['raw'], $event, $current_context, $cache_ids );
		if ( is_wp_error( $physics ) ) {
			if ( $character ) { return $physics; }
			return new WP_Error( $physics->get_error_code(),
				$physics->get_error_message() . ' ' . __( 'Für dieses Ereignis ist keine eindeutige eigene Figur zugeordnet.', 'ps-pen-paper' ),
				$physics->get_error_data() );
		}
		return $write();
	} );
}

function ps_pen_paper_apply_narration_choice( $campaign, $choice, $payload ) {
	return ps_pen_paper_apply_table_event( $campaign, 'narration_choice', $choice['tags'], static function () use ( $campaign, $payload ) {
		return ps_pen_paper_write_narration_event( $campaign, 'narration_response', $payload, get_current_user_id() );
	}, 0, $payload['user_id'] );
}

function ps_pen_paper_narration_request( $request ) {
	return ps_pen_paper_scope_write( (int) $request['id'], function () use ( $request ) {
		$campaign = ps_pen_paper_get_campaign( (int) $request['id'] );
		if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_campaign( $campaign ) ) {
			return new WP_Error( 'forbidden', __( 'Diese Runde ist für dich nicht verfügbar.', 'ps-pen-paper' ), array( 'status' => 403 ) );
		}
		if ( 'POST' === $request->get_method() ) {
			$input = $request->get_json_params();
			$operation = is_array( $input ) && is_string( $input['operation'] ?? null ) ? $input['operation'] : '';
			$state = ps_pen_paper_narration_state( $campaign );
			if ( is_wp_error( $state ) ) { return $state; }
			$current = $state['narration'];
			$gm = ps_pen_paper_can_manage_campaign( $campaign );
			$fail = static function ( $code, $message, $status ) { return new WP_Error( $code, $message, array( 'status' => $status ) ); };
			if ( 'publish' === $operation ) {
				if ( ! $gm ) { return $fail( 'forbidden', __( 'Nur die Spielleitung darf Erzählungen veröffentlichen.', 'ps-pen-paper' ), 403 ); }
				$choices = ps_pen_paper_parse_narration_choices( is_array( $input['choices'] ?? null ) ? $input['choices'] : array() );
				$payload = array( 'id' => wp_generate_uuid4(), 'text' => trim( (string) ( $input['text'] ?? '' ) ), 'choices' => $choices, 'reply' => true === ( $input['reply'] ?? false ) );
				if ( $current && $current['open'] ) {
					$closing = ps_pen_paper_write_narration_event( $campaign, 'narration_closed', array( 'narration_id' => $current['id'] ) );
					if ( is_wp_error( $closing ) ) { return $closing; }
				}
				$written = ps_pen_paper_write_narration_event( $campaign, 'narration', $payload );
			} elseif ( 'save_draft' === $operation ) {
				if ( ! $gm ) { return $fail( 'forbidden', __( 'Nur die Spielleitung darf den Katalog ändern.', 'ps-pen-paper' ), 403 ); }
				$text = trim( (string) ( $input['text'] ?? '' ) );
				$lines = is_array( $input['choices'] ?? null ) ? array_filter( $input['choices'], 'is_string' ) : array();
				$title = trim( (string) ( $input['title'] ?? '' ) );
				$saved = ps_pen_paper_save_folio_locked( $campaign, 0, array( 'type' => 'narration', 'title' => '' !== $title ? $title : mb_substr( $text, 0, 60 ),
					'text' => $text, 'secret' => '', 'order' => '0', 'chapter_id' => '0', 'scene_id' => '0',
					'narration_choices' => implode( "\n", $lines ), 'narration_reply' => true === ( $input['reply'] ?? false ) ? '1' : '0' ), '0' );
				if ( is_wp_error( $saved ) ) { return $saved; }
				$written = $saved;
			} elseif ( 'save_universe_draft' === $operation || 'remove_universe_draft' === $operation ) {
				if ( ! $gm ) { return $fail( 'forbidden', __( 'Nur die Spielleitung darf den Katalog ändern.', 'ps-pen-paper' ), 403 ); }
				$lines = is_array( $input['choices'] ?? null ) ? array_values( array_filter( $input['choices'], 'is_string' ) ) : array();
				$text = trim( (string) ( $input['text'] ?? '' ) );
				$title = trim( (string) ( $input['title'] ?? '' ) );
				$entry = array( 'title' => '' !== $title ? $title : mb_substr( $text, 0, 60 ), 'text' => $text, 'choices' => implode( "\n", $lines ), 'reply' => true === ( $input['reply'] ?? false ) );
				$remove = 'remove_universe_draft' === $operation ? ( is_string( $input['catalog_id'] ?? null ) && wp_is_uuid( $input['catalog_id'] ) ? $input['catalog_id'] : 'invalid' ) : '';
				if ( 'invalid' === $remove ) { return $fail( 'invalid_narration', __( 'Dieser Katalogeintrag ist ungültig.', 'ps-pen-paper' ), 400 ); }
				$saved = ps_pen_paper_save_universe_narration( $campaign, $entry, $remove );
				if ( is_wp_error( $saved ) ) { return $saved; }
				$written = $saved;
			} elseif ( 'close' === $operation ) {
				if ( ! $gm ) { return $fail( 'forbidden', __( 'Nur die Spielleitung darf Erzählungen beenden.', 'ps-pen-paper' ), 403 ); }
				if ( ! $current || ! $current['open'] || ( $input['narration_id'] ?? '' ) !== $current['id'] ) { return $fail( 'conflict', __( 'Diese Erzählung ist nicht mehr offen.', 'ps-pen-paper' ), 409 ); }
				$written = ps_pen_paper_write_narration_event( $campaign, 'narration_closed', array( 'narration_id' => $current['id'] ) );
			} elseif ( 'respond' === $operation ) {
				if ( ! $current || ! $current['open'] || ( $input['narration_id'] ?? '' ) !== $current['id'] ) { return $fail( 'conflict', __( 'Diese Erzählung ist nicht mehr offen. Dein Beitrag wurde nicht gesendet.', 'ps-pen-paper' ), 409 ); }
				if ( ! $current['member'] || $gm ) { return $fail( 'forbidden', __( 'Nur Mitspielende können auf Erzählungen antworten.', 'ps-pen-paper' ), 403 ); }
				$choice_id = is_string( $input['choice_id'] ?? null ) ? $input['choice_id'] : '';
				$reply = $current['reply'] && is_string( $input['reply'] ?? null ) ? trim( $input['reply'] ) : '';
				if ( '' !== $choice_id && ! in_array( $choice_id, array_column( $current['choices'], 'id' ), true ) ) { return $fail( 'invalid_choice', __( 'Diese Auswahl gibt es nicht.', 'ps-pen-paper' ), 400 ); }
				$previous = $current['mine']['choice_id'] ?? '';
				if ( '' !== $previous && $previous !== $choice_id ) { return $fail( 'choice_final', __( 'Deine Wahl wurde bereits gewertet und kann nicht mehr geändert werden. Du kannst nur noch deine Antwort ergänzen.', 'ps-pen-paper' ), 409 ); }
				$payload = array( 'narration_id' => $current['id'], 'user_id' => get_current_user_id(), 'choice_id' => $choice_id, 'reply' => $reply );
				$selected = null;
				foreach ( $current['choices'] as $choice ) { if ( $choice['id'] === $choice_id ) { $selected = $choice; } }
				$written = $selected && '' === $previous ? ps_pen_paper_apply_narration_choice( $campaign, $selected, $payload ) : ps_pen_paper_write_narration_event( $campaign, 'narration_response', $payload, get_current_user_id() );
			} else {
				return $fail( 'invalid_operation', __( 'Ungültige Erzähl-Aktion.', 'ps-pen-paper' ), 400 );
			}
			if ( is_wp_error( $written ) ) { return $written; }
		}
		$state = ps_pen_paper_narration_state( $campaign );
		if ( is_wp_error( $state ) ) { return $state; }
		$response = rest_ensure_response( $state );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}, 1 );
}

function ps_pen_paper_register_narration_routes() {
	register_rest_route( 'ps-pen-paper/v1', '/campaigns/(?P<id>[1-9]\d*)/narration', array(
		'methods' => array( 'GET', 'POST' ), 'callback' => 'ps_pen_paper_narration_request', 'permission_callback' => 'ps_pen_paper_table_permission',
	) );
}
add_action( 'rest_api_init', 'ps_pen_paper_register_narration_routes' );
