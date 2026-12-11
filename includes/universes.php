<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/character-policy.php';
require_once __DIR__ . '/universe-time.php';

function ps_pen_paper_register_universe_type() {
	register_post_type( 'pspp_universe', array(
		'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
		'show_ui' => false, 'show_in_rest' => false,
		'capability_type' => array( 'pspp_universe', 'pspp_universes' ),
		'map_meta_cap' => true, 'supports' => false,
	) );
}

function ps_pen_paper_get_universe( $id ) {
	$post = ps_pen_paper_record_post( $id );
	if ( $post && ! ps_pen_paper_scope_observe( $post->ID ) ) { return null; }
	return $post && 'pspp_universe' === $post->post_type && 'private' === $post->post_status ? $post : null;
}

function ps_pen_paper_can_manage_universe( $universe ) {
	return ps_pen_paper_can_access_site() && $universe && 'pspp_universe' === $universe->post_type && 'private' === $universe->post_status &&
		( current_user_can( 'manage_options' ) || (int) $universe->post_author === get_current_user_id() );
}

function ps_pen_paper_get_universes() {
	if ( ! ps_pen_paper_can_access_site() ) {
		return array();
	}
	$args = array( 'post_type' => 'pspp_universe', 'post_status' => 'private', 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'DESC' );
	if ( ! current_user_can( 'manage_options' ) ) {
		$args['author'] = get_current_user_id();
	}
	return get_posts( $args );
}

function ps_pen_paper_valid_universe_chapters( $chapters ) {
	if ( ! is_array( $chapters ) || count( $chapters ) > 100 ) { return false; }
	foreach ( $chapters as $id => $chapter ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_array( $chapter ) ||
			array( 'name', 'tags' ) !== array_keys( $chapter ) || ! is_string( $chapter['name'] ) ||
			'' === trim( $chapter['name'] ) || strlen( $chapter['name'] ) > 200 ||
			sanitize_text_field( $chapter['name'] ) !== $chapter['name'] ||
			! ps_pen_paper_valid_gallery_tags( $chapter['tags'] ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_valid_physics_symbols( $symbols ) {
	if ( ! is_array( $symbols ) || count( $symbols ) > 10000 ) { return false; }
	$keys = array();
	foreach ( $symbols as $id => $symbol ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_array( $symbol ) ||
			array( 'kind', 'scope', 'label', 'keys' ) !== array_keys( $symbol ) ||
			! in_array( $symbol['kind'], array( 'tag', 'category', 'group', 'source' ), true ) ||
			! is_string( $symbol['scope'] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $symbol['scope'] ) ||
			! is_string( $symbol['label'] ) || '' === trim( $symbol['label'] ) || strlen( $symbol['label'] ) > 200 ||
			sanitize_text_field( $symbol['label'] ) !== $symbol['label'] ||
			! is_array( $symbol['keys'] ) || ! $symbol['keys'] || count( $symbol['keys'] ) > 1000 ||
			array_values( $symbol['keys'] ) !== $symbol['keys'] ) { return false; }
		foreach ( $symbol['keys'] as $key ) {
			if ( ! is_string( $key ) || '' === trim( $key ) || strlen( $key ) > 200 ||
				( in_array( $symbol['kind'], array( 'tag', 'category' ), true ) && ! ps_pen_paper_valid_gallery_tags( array( $key ) ) ) ||
				( 'source' === $symbol['kind'] && ( '' === trim( $key ) || strlen( $key ) > 200 ||
					wp_check_invalid_utf8( $key ) !== $key || false !== strpos( $key, "\0" ) ) ) ||
				( 'group' === $symbol['kind'] && ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $key ) ) ) { return false; }
			$identity = $symbol['kind'] . ':' . $symbol['scope'] . ':' . $key;
			if ( isset( $keys[ $identity ] ) ) { return false; }
			$keys[ $identity ] = true;
		}
	}
	return true;
}

// Universumsspezifische Tischgestaltung: Vorlage und optionale Akzentfarbe färben den Spieltisch dieses Universums.
function ps_pen_paper_table_themes() {
	return array(
		'neutral' => array( 'label' => __( 'Neutral (Standard)', 'ps-pen-paper' ), 'vars' => array() ),
		'pergament' => array( 'label' => __( 'Pergament', 'ps-pen-paper' ), 'vars' => array( 'background' => '#efe4c8', 'surface' => '#fbf5e4', 'text' => '#33261a', 'primary' => '#6b4a2b', 'primary-text' => '#ffffff', 'accent' => '#9a5b1c', 'border' => '#8a7351' ) ),
		'nacht' => array( 'label' => __( 'Nacht', 'ps-pen-paper' ), 'vars' => array( 'background' => '#0f172a', 'surface' => '#1e293b', 'text' => '#e2e8f0', 'primary' => '#334155', 'primary-text' => '#ffffff', 'accent' => '#7dd3fc', 'border' => '#64748b' ) ),
		'wald' => array( 'label' => __( 'Wald', 'ps-pen-paper' ), 'vars' => array( 'background' => '#e3ecdc', 'surface' => '#f5faf0', 'text' => '#1c2b1c', 'primary' => '#2f5233', 'primary-text' => '#ffffff', 'accent' => '#3f8f4a', 'border' => '#6b8a6b' ) ),
		'glut' => array( 'label' => __( 'Glut', 'ps-pen-paper' ), 'vars' => array( 'background' => '#2a1512', 'surface' => '#3b1f1a', 'text' => '#fde8de', 'primary' => '#7c2d12', 'primary-text' => '#ffffff', 'accent' => '#fb923c', 'border' => '#a8553b' ) ),
	);
}

function ps_pen_paper_valid_table_design( $design ) {
	return is_array( $design ) && array( 'theme', 'accent' ) === array_keys( $design ) && is_string( $design['theme'] ) && isset( ps_pen_paper_table_themes()[ $design['theme'] ] ) &&
		is_string( $design['accent'] ) && ( '' === $design['accent'] || preg_match( '/^#[0-9a-f]{6}$/iD', $design['accent'] ) );
}

function ps_pen_paper_table_design_style( $campaign_id ) {
	$link = ps_pen_paper_get_universe_link( (int) $campaign_id );
	$document = is_array( $link ) && ! empty( $link['universe_id'] ) ? ps_pen_paper_universe_document( (int) $link['universe_id'] ) : null;
	$design = is_array( $document ) ? ( $document['table_design'] ?? null ) : null;
	if ( ! ps_pen_paper_valid_table_design( $design ) ) { return ''; }
	$vars = ps_pen_paper_table_themes()[ $design['theme'] ]['vars'];
	if ( '' !== $design['accent'] ) { $vars['accent'] = $design['accent']; }
	$style = '';
	foreach ( $vars as $name => $value ) { $style .= '--pspp-' . $name . ':' . $value . ';'; }
	return $style . ( $vars ? 'background:var(--pspp-background);color:var(--pspp-text);' : '' );
}

function ps_pen_paper_universe_document( $id ) {
	$document = get_post_meta( $id, '_pspp_universe', true );
	if ( ! is_array( $document ) || ! isset( $document['revision'], $document['name'], $document['description'] ) ||
		! is_int( $document['revision'] ) || $document['revision'] < 1 ||
		! is_string( $document['name'] ) || '' === $document['name'] || ! is_string( $document['description'] ) ||
		( array_key_exists( 'introduction', $document ) && ( ! is_string( $document['introduction'] ) || strlen( $document['introduction'] ) > 20000 ) ) ||
		( array_key_exists( 'chapters', $document ) && ! ps_pen_paper_valid_universe_chapters( $document['chapters'] ) ) ||
		( array_key_exists( 'physics_programs', $document ) && ! ps_pen_paper_physics_programs_valid( $document['physics_programs'] ) ) ||
		( array_key_exists( 'physics_applicability', $document ) && ! ps_pen_paper_valid_physics_applicability( $document['physics_applicability'], $document ) ) ||
		( array_key_exists( 'physics_triggers', $document ) && ! ps_pen_paper_valid_physics_triggers( $document['physics_triggers'] ) ) ||
		( isset( $document['physics_programs'] ) && ! ps_pen_paper_physics_program_triggers_valid( $document['physics_programs'], $document ) ) ||
		( array_key_exists( 'physics_event_tags', $document ) && ! ps_pen_paper_valid_physics_event_tags( $document['physics_event_tags'] ) ) ||
		( array_key_exists( 'table_design', $document ) && ! ps_pen_paper_valid_table_design( $document['table_design'] ) ) ||
		( array_key_exists( 'narration_catalog', $document ) && ! ps_pen_paper_valid_narration_catalog( $document['narration_catalog'] ) ) ||
		( array_key_exists( 'physics_symbols', $document ) && ! ps_pen_paper_valid_physics_symbols( $document['physics_symbols'] ) ) ||
		( array_key_exists( 'physics_schedules', $document ) && ( ! isset( $document['time'] ) ||
			! ps_pen_paper_valid_physics_schedules( $document['physics_schedules'], $document['physics_programs'] ?? array() ) ) ) ||
		( array_key_exists( 'time', $document ) && ! ps_pen_paper_valid_universe_time( $document['time'] ) ) ) {
		return new WP_Error( 'invalid_universe', __( 'Das Universum ist unvollständig. Bitte informiere den Administrator.', 'ps-pen-paper' ) );
	}
	unset( $document['physics_formulas'] );
	unset( $document['physics_rule_containers'] );
	return $document;
}

function ps_pen_paper_save_universe( $id, $input, $revision ) {
	$universe = $id ? ps_pen_paper_get_universe( $id ) : null;
	if ( ! ps_pen_paper_can_access_site() || ( $id ? ! ps_pen_paper_can_manage_universe( $universe ) : ! ps_pen_paper_can_create_campaign() ) ) {
		return new WP_Error( 'forbidden', __( 'Du darfst dieses Universum nicht verwalten oder anlegen.', 'ps-pen-paper' ) );
	}
	$before = $id ? ps_pen_paper_universe_document( $id ) : array( 'revision' => 0, 'name' => '', 'description' => '' );
	if ( is_wp_error( $before ) ) {
		return $before;
	}
	if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision ) {
		return new WP_Error( 'conflict', __( 'Das Universum wurde inzwischen geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
	}
	if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'name', 'description', 'introduction', 'table_theme', 'table_accent' ) ) || ! isset( $input['name'], $input['description'] ) ||
		! is_string( $input['name'] ) || ! is_string( $input['description'] ) ||
		'' === sanitize_text_field( $input['name'] ) || strlen( $input['name'] ) > 200 || strlen( $input['description'] ) > 20000 ||
		( array_key_exists( 'introduction', $input ) && ( ! is_string( $input['introduction'] ) || strlen( $input['introduction'] ) > 20000 ) ) ) {
		return new WP_Error( 'invalid_universe', __( 'Bitte gib einen Universumsnamen mit höchstens 200 Bytes und eine Beschreibung mit höchstens 20000 Bytes ein.', 'ps-pen-paper' ) );
	}
	$after = array( 'revision' => $before['revision'] + 1, 'name' => sanitize_text_field( $input['name'] ), 'description' => sanitize_textarea_field( $input['description'] ) );
	if ( array_key_exists( 'introduction', $input ) || array_key_exists( 'introduction', $before ) ) {
		$after['introduction'] = sanitize_textarea_field( $input['introduction'] ?? $before['introduction'] );
	}
	if ( isset( $before['chapters'] ) ) { $after['chapters'] = $before['chapters']; }
	if ( isset( $before['physics_programs'] ) ) { $after['physics_programs'] = $before['physics_programs']; }
	if ( isset( $before['physics_applicability'] ) ) { $after['physics_applicability'] = $before['physics_applicability']; }
	if ( isset( $before['physics_triggers'] ) ) { $after['physics_triggers'] = $before['physics_triggers']; }
	if ( isset( $before['physics_event_tags'] ) ) { $after['physics_event_tags'] = $before['physics_event_tags']; }
	if ( isset( $before['physics_symbols'] ) ) { $after['physics_symbols'] = $before['physics_symbols']; }
	if ( isset( $before['table_design'] ) ) { $after['table_design'] = $before['table_design']; }
	if ( array_key_exists( 'table_theme', $input ) ) {
		$design = array( 'theme' => is_string( $input['table_theme'] ) ? $input['table_theme'] : '', 'accent' => is_string( $input['table_accent'] ?? '' ) ? (string) ( $input['table_accent'] ?? '' ) : 'x' );
		if ( ! ps_pen_paper_valid_table_design( $design ) ) { return new WP_Error( 'invalid_universe', __( 'Bitte wähle eine vorhandene Tischvorlage und eine Akzentfarbe im Format #rrggbb.', 'ps-pen-paper' ) ); }
		if ( 'neutral' === $design['theme'] && '' === $design['accent'] ) { unset( $after['table_design'] ); } else { $after['table_design'] = $design; }
	}
	if ( isset( $before['narration_catalog'] ) ) { $after['narration_catalog'] = $before['narration_catalog']; }
	if ( isset( $before['physics_schedules'] ) ) { $after['physics_schedules'] = $before['physics_schedules']; }
	if ( isset( $before['time'] ) ) { $after['time'] = $before['time']; }
	$creating = ! $id;
	if ( $creating ) {
		$id = wp_insert_post( array( 'post_type' => 'pspp_universe', 'post_status' => 'draft', 'post_author' => get_current_user_id(), 'post_title' => 'PS Pen & Paper Universe' ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( ! $id ) {
			return new WP_Error( 'save_failed', __( 'Das Universum konnte nicht angelegt werden.', 'ps-pen-paper' ) );
		}
	}
	$result = ps_pen_paper_save_document_event( $id, $id, '_pspp_universe', $before, $after, array(
		'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
	), $creating );
	if ( is_wp_error( $result ) ) {
		return $creating && 'event_recovery_required' !== $result->get_error_code() ? ps_pen_paper_discard_record( $id, $result ) : $result;
	}
	return $id;
}

function ps_pen_paper_save_universe_chapter( $universe_id, $chapter_id, $name, $tags, $revision ) {
	$universe = ps_pen_paper_get_universe( $universe_id );
	if ( ! ps_pen_paper_can_manage_universe( $universe ) || ! is_string( $chapter_id ) ||
		( '' !== $chapter_id && ! wp_is_uuid( $chapter_id ) ) || ! is_string( $name ) || ! is_string( $tags ) ||
		! is_string( $revision ) ) { return new WP_Error( 'invalid_chapter', __( 'Das Universumskapitel ist ungültig oder nicht verfügbar.', 'ps-pen-paper' ) ); }
	$entry = array( 'name' => sanitize_text_field( $name ), 'tags' => array_values( array_filter( array_map( 'trim', explode( ',', $tags ) ), 'strlen' ) ) );
	return ps_pen_paper_atomic_event( $universe_id, function () use ( $universe_id, $chapter_id, $entry, $revision ) {
		if ( ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $universe_id ) ) ) { return new WP_Error( 'forbidden', __( 'Du darfst dieses Universum nicht verwalten.', 'ps-pen-paper' ) ); }
		$before = ps_pen_paper_universe_document( $universe_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) { return new WP_Error( 'conflict', __( 'Das Universum wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) ); }
		$chapters = $before['chapters'] ?? array();
		if ( '' !== $chapter_id && ! isset( $chapters[ $chapter_id ] ) ) { return new WP_Error( 'invalid_chapter', __( 'Dieses Kapitel ist nicht mehr verfügbar.', 'ps-pen-paper' ) ); }
		$id = '' === $chapter_id ? wp_generate_uuid4() : $chapter_id;
		$chapters[ $id ] = $entry;
		if ( ! ps_pen_paper_valid_universe_chapters( $chapters ) ) { return new WP_Error( 'invalid_chapter', __( 'Bitte prüfe Kapitelname und Schlagwörter.', 'ps-pen-paper' ) ); }
		$after = $before; $after['revision']++; $after['chapters'] = $chapters;
		return ps_pen_paper_write_document_event( $universe_id, $universe_id, '_pspp_universe', $before, $after, array(
			'kind' => 'universe_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
	} );
}

function ps_pen_paper_valid_universe_link( $link ) {
	return is_array( $link ) && isset( $link['revision'], $link['universe_id'], $link['name'] ) &&
		is_int( $link['revision'] ) && $link['revision'] >= 1 && is_int( $link['universe_id'] ) &&
		$link['universe_id'] >= 0 && is_string( $link['name'] ) &&
		( ! array_key_exists( 'economy_mode', $link ) || in_array( $link['economy_mode'], array( 'universe', 'local' ), true ) ) &&
		( ! array_key_exists( 'chapter', $link ) || ( $link['universe_id'] > 0 && is_string( $link['chapter'] ) && wp_is_uuid( $link['chapter'] ) ) ) &&
		( ! array_key_exists( 'rules_base', $link ) || ( $link['universe_id'] > 0 && ps_pen_paper_valid_inheritance_base( $link['rules_base'] ) ) );
}

function ps_pen_paper_get_universe_link( $campaign_id ) {
	$link = get_post_meta( $campaign_id, '_pspp_universe_link', true );
	if ( '' === $link ) {
		return array( 'revision' => 0, 'universe_id' => 0, 'name' => '' );
	}
	if ( ! ps_pen_paper_valid_universe_link( $link ) ) {
		return new WP_Error( 'invalid_universe_link', __( 'Die Universumszuordnung ist beschädigt. Bitte informiere den Administrator.', 'ps-pen-paper' ) );
	}
	return $link;
}

function ps_pen_paper_set_campaign_chapter( $universe_id, $campaign_id, $chapter, $universe_revision, $link_revision, $universe_epoch ) {
	if ( ! is_int( $universe_id ) || ! is_int( $campaign_id ) || $universe_id < 1 || $campaign_id < 1 ||
		! is_string( $chapter ) || ( '' !== $chapter && ! wp_is_uuid( $chapter ) ) ||
		! is_string( $universe_revision ) || ! is_string( $link_revision ) || ! is_string( $universe_epoch ) ) {
		return new WP_Error( 'invalid_chapter', __( 'Die Kapitelzuordnung ist ungültig.', 'ps-pen-paper' ) );
	}
	$ids = array( $universe_id, $campaign_id ); sort( $ids, SORT_NUMERIC );
	return ps_pen_paper_scope_lock( $ids[0], function () use ( $ids, $universe_id, $campaign_id, $chapter, $universe_revision, $link_revision, $universe_epoch ) {
		return ps_pen_paper_scope_lock( $ids[1], function () use ( $universe_id, $campaign_id, $chapter, $universe_revision, $link_revision, $universe_epoch ) {
			return ps_pen_paper_atomic_event( $campaign_id, function () use ( $universe_id, $campaign_id, $chapter, $universe_revision, $link_revision, $universe_epoch ) {
				$universe = ps_pen_paper_get_universe( $universe_id );
				$campaign = ps_pen_paper_get_campaign( $campaign_id );
				if ( ! ps_pen_paper_can_manage_universe( $universe ) || ! ps_pen_paper_can_manage_campaign( $campaign ) ||
					'' !== get_post_meta( $campaign_id, '_pspp_play_round', true ) ) {
					return new WP_Error( 'forbidden', __( 'Du musst das Universum und die Kampagne verwalten dürfen.', 'ps-pen-paper' ) );
				}
				$epoch = ps_pen_paper_scope_epoch( $universe_id );
				$document = ps_pen_paper_universe_document( $universe_id );
				$before = ps_pen_paper_get_universe_link( $campaign_id );
				if ( is_wp_error( $epoch ) ) { return $epoch; }
				if ( is_wp_error( $document ) ) { return $document; }
				if ( is_wp_error( $before ) ) { return $before; }
				if ( $epoch !== $universe_epoch || (string) $document['revision'] !== $universe_revision ||
					(string) $before['revision'] !== $link_revision || $before['universe_id'] !== $universe_id ||
					( '' !== $chapter && ! isset( $document['chapters'][ $chapter ] ) ) ||
					( $before['chapter'] ?? '' ) === $chapter ) {
					return new WP_Error( 'conflict', __( 'Kapitel oder Zuordnung wurden geändert oder nicht geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
				}
				$after = $before; $after['revision']++;
				if ( '' === $chapter ) { unset( $after['chapter'] ); } else { $after['chapter'] = $chapter; }
				return ps_pen_paper_write_document_event( $campaign_id, $campaign_id, '_pspp_universe_link', $before, $after, array(
					'kind' => 'universe_linked', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
				), false );
			} );
		} );
	} );
}

function ps_pen_paper_preview_universe_link( $campaign_id, $universe_id, $economy_mode = 'universe' ) {
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	if ( ! ps_pen_paper_can_access_site() || ! $campaign || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Kampagnenleitung darf eine Universumszuordnung prüfen.', 'ps-pen-paper' ) );
	}
	if ( ! is_int( $universe_id ) || $universe_id < 1 || ! in_array( $economy_mode, array( 'universe', 'local' ), true ) ) {
		return new WP_Error( 'invalid_universe', __( 'Bitte wähle ein gültiges Universum.', 'ps-pen-paper' ) );
	}
	$before = ps_pen_paper_get_universe_link( $campaign_id );
	if ( is_wp_error( $before ) ) {
		return $before;
	}
	$current_mode = isset( $before['economy_mode'] ) ? $before['economy_mode'] : 'universe';
	$economy_change = isset( $before['rules_base'] ) && $before['universe_id'] === $universe_id && $current_mode !== $economy_mode;
	if ( isset( $before['rules_base'] ) && $before['universe_id'] !== $universe_id ) {
		return new WP_Error( 'rules_conflict', __( 'Eine Kampagne mit aktiver Regelvererbung kann nicht ohne Weiteres einem anderen Universum zugeordnet werden. Erstelle dafür eine neue Kampagne.', 'ps-pen-paper' ) );
	}
	if ( $economy_change && 'local' === $economy_mode ) {
		$source = ps_pen_paper_get_rules( $universe_id );
		if ( ! ps_pen_paper_inheritance_allows( $source, 'economy' ) ) {
			return new WP_Error( 'fixed_universe_rule', __( 'Die Universumsleitung hat keine eigene Kampagnenwirtschaft freigegeben.', 'ps-pen-paper' ) );
		}
		$ready = ps_pen_paper_require_inherited_rules( $campaign_id );
		if ( is_wp_error( $ready ) ) { return $ready; }
	}
	if ( ( $before['universe_id'] !== $universe_id || $current_mode !== $economy_mode ) && ps_pen_paper_has_shared_characters( $campaign_id ) ) {
		return new WP_Error( 'context_in_use', __( 'Diese Kampagne nutzt gemeinsame Basisbögen. Führe sie im Kampagnenkontext zunächst ausdrücklich unabhängig weiter, bevor du die Universumszuordnung wechselst oder löst.', 'ps-pen-paper' ) );
	}
	if ( ( $before['universe_id'] !== $universe_id || $current_mode !== $economy_mode ) && ps_pen_paper_campaign_has_wallets( $campaign_id ) ) {
		$currency_scope = ps_pen_paper_currency_scope( $campaign );
		if ( is_wp_error( $currency_scope ) ) { return $currency_scope; }
		if ( $currency_scope->ID !== $campaign->ID || ( $universe_id && 'local' !== $economy_mode ) ) {
			return new WP_Error( 'wallets_in_use', __( 'Diese Kampagne hat bereits Guthabenkonten. Wähle „Lokale Währung und Handelsregeln behalten“, wenn die Konten zur Kampagne gehören. Bestehende Konten werden nicht übertragen oder in eine andere Währung umgerechnet.', 'ps-pen-paper' ) );
		}
	}
	if ( $before['universe_id'] !== $universe_id || $current_mode !== $economy_mode ) {
		$trades = ps_pen_paper_trade_records_internal( $campaign );
		if ( is_wp_error( $trades ) ) { return $trades; }
		foreach ( $trades as $trade ) {
			if ( ps_pen_paper_trade_open( $trade ) ) {
				return new WP_Error( 'trades_in_use', __( 'Offene Handelsangebote müssen vor dem Wechsel der Wirtschaftszuordnung abgeschlossen oder zurückgezogen werden.', 'ps-pen-paper' ) );
			}
		}
	}
	$documents = array( 0 => array( 'revision' => 0, 'name' => '' ) );
	foreach ( array_unique( array( $before['universe_id'], $universe_id ) ) as $id ) {
		if ( $id && ! $economy_change && ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $id ) ) ) {
			return new WP_Error( 'forbidden', __( 'Du musst das bisherige und das gewählte Universum verwalten dürfen. Bei einer fehlenden Zuordnung wende dich an den Administrator.', 'ps-pen-paper' ) );
		}
		if ( $id ) {
			$documents[ $id ] = ps_pen_paper_universe_document( $id );
			if ( is_wp_error( $documents[ $id ] ) ) {
				return $documents[ $id ];
			}
			if ( $economy_change && ! ps_pen_paper_can_manage_universe( ps_pen_paper_get_universe( $id ) ) ) {
				$documents[ $id ] = array_intersect_key( $documents[ $id ], array_flip( array( 'revision', 'name' ) ) );
			}
		}
	}
	return array( 'before' => $before, 'universe' => $documents[ $universe_id ], 'source_universe' => $documents[ $before['universe_id'] ], 'campaign' => $campaign, 'economy_mode' => $economy_mode );
}

function ps_pen_paper_save_universe_link( $campaign_id, $universe_id, $revision, $universe_revision, $confirmed, $economy_mode = 'universe', $copy_new_rules = false ) {
	if ( $universe_id ) {
		return ps_pen_paper_scope_lock( $universe_id, function () use ( $campaign_id, $universe_id, $revision, $universe_revision, $confirmed, $economy_mode, $copy_new_rules ) {
			return ps_pen_paper_save_universe_link_locked( $campaign_id, $universe_id, $revision, $universe_revision, $confirmed, $economy_mode, $copy_new_rules );
		} );
	}
	return ps_pen_paper_save_universe_link_locked( $campaign_id, $universe_id, $revision, $universe_revision, $confirmed, $economy_mode, false );
}

function ps_pen_paper_save_universe_link_locked( $campaign_id, $universe_id, $revision, $universe_revision, $confirmed, $economy_mode, $copy_new_rules ) {
	$preview = ps_pen_paper_preview_universe_link( $campaign_id, $universe_id, $economy_mode );
	if ( is_wp_error( $preview ) ) {
		return $preview;
	}
	if ( ! is_string( $revision ) || (string) $preview['before']['revision'] !== $revision ||
		! is_string( $universe_revision ) || (string) $preview['universe']['revision'] !== $universe_revision ) {
		return new WP_Error( 'conflict', __( 'Die Zuordnung oder das Universum wurde inzwischen geändert. Bitte prüfe eine neue Vorschau.', 'ps-pen-paper' ) );
	}
	$current_mode = isset( $preview['before']['economy_mode'] ) ? $preview['before']['economy_mode'] : 'universe';
	if ( 'confirmed' !== $confirmed || ( $preview['before']['universe_id'] === $universe_id && ( ! $universe_id || $current_mode === $economy_mode ) ) ) {
		return new WP_Error( 'confirmation_required', __( 'Bitte prüfe und bestätige eine geänderte Universumszuordnung.', 'ps-pen-paper' ) );
	}
	if ( ps_pen_paper_has_shared_characters( $campaign_id ) ) {
		return new WP_Error( 'context_in_use', __( 'Diese Kampagne nutzt gemeinsame Basisbögen. Führe sie im Kampagnenkontext zunächst ausdrücklich unabhängig weiter, bevor du die Universumszuordnung wechselst oder löst.', 'ps-pen-paper' ) );
	}
	$after = array( 'revision' => $preview['before']['revision'] + 1, 'universe_id' => $universe_id, 'name' => $preview['universe']['name'] );
	if ( isset( $preview['before']['rules_base'] ) && $preview['before']['universe_id'] === $universe_id ) { $after['rules_base'] = $preview['before']['rules_base']; }
	if ( isset( $preview['before']['chapter'] ) && $preview['before']['universe_id'] === $universe_id ) { $after['chapter'] = $preview['before']['chapter']; }
	if ( $universe_id && 'local' === $economy_mode ) { $after['economy_mode'] = 'local'; }
	$result = ps_pen_paper_atomic_event( $campaign_id, function () use ( $campaign_id, $universe_id, $preview, $after, $economy_mode, $copy_new_rules ) {
		$current = ps_pen_paper_preview_universe_link( $campaign_id, $universe_id, $economy_mode );
		if ( is_wp_error( $current ) ) { return $current; }
		if ( $current['before'] !== $preview['before'] || $current['universe'] !== $preview['universe'] ) {
			return new WP_Error( 'conflict', __( 'Die Zuordnung wurde geändert. Bitte prüfe eine neue Vorschau.', 'ps-pen-paper' ) );
		}
		$source = null;
		if ( $copy_new_rules ) {
			$source = ps_pen_paper_get_rules( $universe_id );
			if ( 0 !== $preview['before']['revision'] || metadata_exists( 'post', $campaign_id, '_pspp_rules' ) ||
				metadata_exists( 'post', $campaign_id, '_pspp_play_round' ) || ps_pen_paper_has_characters( $campaign_id ) ||
				! is_array( $source ) || ! isset( $source['revision'] ) || ! is_int( $source['revision'] ) ||
				( 0 === $source['revision'] && metadata_exists( 'post', $universe_id, '_pspp_rules' ) ) ||
				( 0 !== $source['revision'] && ! ps_pen_paper_valid_rules_document( $source ) ) ) {
				return new WP_Error( 'rules_conflict', __( 'Das Universumsregelwerk oder die neue Kampagne ist nicht für eine automatische Übernahme geeignet. Es wurde nichts übernommen.', 'ps-pen-paper' ) );
			}
			$after['rules_base'] = $source;
		}
		$link_event = ps_pen_paper_write_document_event( $campaign_id, $campaign_id, '_pspp_universe_link', $preview['before'], $after, array(
			'kind' => 'universe_linked', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0,
		), false );
		if ( is_wp_error( $link_event ) ) { return $link_event; }
		if ( $universe_id ) {
			$policy = ps_pen_paper_character_policy( $universe_id );
			if ( is_wp_error( $policy ) ) { return $policy; }
			if ( ps_pen_paper_gallery_settings( $policy )['exclusive_portraits'] ) {
				clean_post_cache( $campaign_id );
				$portraits = ps_pen_paper_validate_portrait_reservations( $universe_id );
				if ( is_wp_error( $portraits ) ) { return $portraits; }
			}
		}
		if ( isset( $preview['before']['rules_base'] ) && 'local' === $economy_mode &&
			'local' !== ( $preview['before']['economy_mode'] ?? 'universe' ) ) {
			$economy = ps_pen_paper_initialize_campaign_economy( $campaign_id, $universe_id );
			if ( is_wp_error( $economy ) ) { return $economy; }
		}
		if ( ! $copy_new_rules || 0 === $source['revision'] ) { return $link_event; }
		$before_rules = ps_pen_paper_get_rules( $campaign_id );
		$source['revision'] = 1;
		return ps_pen_paper_write_document_event( $campaign_id, $campaign_id, '_pspp_rules', $before_rules, $source, array(
			'kind' => 'rules_saved', 'visibility' => 'group', 'recipient_id' => 0, 'rules_revision' => 1, 'fields' => array(),
		), false );
	} );
	return is_wp_error( $result ) ? $result : ( $copy_new_rules ? ps_pen_paper_get_universe_link( $campaign_id ) : $after );
}

function ps_pen_paper_initialize_campaign_economy( $campaign_id, $universe_id ) {
	if ( ! metadata_exists( 'post', $campaign_id, '_pspp_currency' ) ) {
		$before = ps_pen_paper_currency_document( $campaign_id );
		$currency = ps_pen_paper_currency_document( $universe_id );
		if ( is_wp_error( $before ) || is_wp_error( $currency ) ) { return is_wp_error( $before ) ? $before : $currency; }
		if ( $currency['revision'] ) {
			$currency['revision'] = 1; $currency['currency_id'] = wp_generate_uuid4();
			$currency['wallet_mode'] = 'campaign'; $currency['in_use'] = false;
			$saved = ps_pen_paper_write_document_event( $campaign_id, $campaign_id, '_pspp_currency', $before, $currency,
				array( 'kind' => 'currency_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ), false );
			if ( is_wp_error( $saved ) ) { return $saved; }
		}
	}
	if ( ! metadata_exists( 'post', $campaign_id, '_pspp_trade_policy' ) ) {
		$universe = ps_pen_paper_get_universe( $universe_id );
		$trade = $universe ? ps_pen_paper_trade_policy( $universe ) : ps_pen_paper_trade_error();
		if ( is_wp_error( $trade ) ) { return $trade; }
		$before = ps_pen_paper_trade_policy_default(); $after = $trade['policy'];
		$after['revision'] = 1; unset( $after['transfers'] );
		return ps_pen_paper_write_document_event( $campaign_id, $campaign_id, '_pspp_trade_policy', $before, $after,
			array( 'kind' => 'trade_policy', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ), false );
	}
	return 0;
}
