<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_campaign_lifecycle_default() {
	return array( 'revision' => 0, 'status' => 'active', 'previous' => '' );
}

function ps_pen_paper_valid_campaign_lifecycle( $value ) {
	return is_array( $value ) && in_array( array_keys( $value ), array( array( 'revision', 'status', 'previous' ), array( 'revision', 'status', 'previous', 'trash_chapter' ), array( 'revision', 'status', 'previous', 'trash_universe' ) ), true ) &&
		is_int( $value['revision'] ) && $value['revision'] >= 0 &&
		in_array( $value['status'], array( 'active', 'draft', 'trash' ), true ) &&
		( 'trash' === $value['status'] ? in_array( $value['previous'], array( 'active', 'draft' ), true ) : '' === $value['previous'] ) &&
		( ! array_key_exists( 'trash_chapter', $value ) || ( 'trash' === $value['status'] && is_string( $value['trash_chapter'] ) && wp_is_uuid( $value['trash_chapter'] ) ) ) &&
		( ! array_key_exists( 'trash_universe', $value ) || ( 'trash' === $value['status'] && true === $value['trash_universe'] ) ) &&
		( 0 !== $value['revision'] || $value === ps_pen_paper_campaign_lifecycle_default() );
}

function ps_pen_paper_campaign_lifecycle( $id ) {
	$values = get_post_meta( $id, '_pspp_campaign_lifecycle', false );
	if ( ! $values ) { return ps_pen_paper_campaign_lifecycle_default(); }
	if ( 1 === count( $values ) && ps_pen_paper_valid_campaign_lifecycle( $values[0] ) && $values[0]['revision'] > 0 ) { return $values[0]; }
	return new WP_Error( 'invalid_campaign_lifecycle', __( 'Der Kampagnenstatus ist beschädigt. Bitte informiere die Administration.', 'ps-pen-paper' ) );
}

function ps_pen_paper_campaign_lifecycle_visible( $campaign, $user_id, $authority = null ) {
	$state = ps_pen_paper_campaign_lifecycle( (int) $campaign->ID );
	if ( is_wp_error( $state ) ) {
		error_log( 'PS Pen & Paper: invalid campaign lifecycle #' . (int) $campaign->ID );
		return false;
	}
	if ( 'active' === $state['status'] ) { return true; }
	if ( $user_id < 1 ) { return false; }
	$authority = $authority ?: $campaign;
	return user_can( $user_id, 'manage_options' ) || (int) $authority->post_author === $user_id ||
		in_array( (string) $user_id, get_post_meta( $authority->ID, '_pspp_gm', false ), true );
}

function ps_pen_paper_campaigns_wiki_withdrawn( $campaign_ids ) {
	if ( ! $campaign_ids ) { return true; }
	global $wpdb;
	$articles = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT p.ID FROM $wpdb->posts p INNER JOIN $wpdb->postmeta m ON m.post_id = p.ID
		WHERE p.post_type = %s AND p.post_status IN ('publish', 'private', 'future') AND m.meta_key = %s",
		'psource_wiki', '_pspp_wiki_managed'
	) );
	if ( $wpdb->last_error || ! is_array( $articles ) ) { return ps_pen_paper_wiki_sync_error(); }
	foreach ( $articles as $article_id ) {
		$managed = get_post_meta( (int) $article_id, '_pspp_wiki_managed', false );
		if ( 1 !== count( $managed ) || ! ps_pen_paper_valid_wiki_managed_state( $managed[0] ) ) { return ps_pen_paper_wiki_sync_error(); }
		if ( in_array( $managed[0]['owner'][1], $campaign_ids, true ) ) {
			return new WP_Error( 'wiki_published', __( 'Veröffentlichte oder zur Veröffentlichung vorgemerkte Wiki-Artikel der betroffenen Kampagnen müssen zuerst zurückgezogen werden.', 'ps-pen-paper' ) );
		}
	}
	return true;
}

function ps_pen_paper_change_campaign_lifecycle( $campaign_id, $operation, $revision ) {
	if ( ! is_int( $campaign_id ) || $campaign_id < 1 || ! is_string( $revision ) ||
		! in_array( $operation, array( 'publish', 'draft', 'trash', 'restore' ), true ) ) {
		return new WP_Error( 'invalid_campaign_lifecycle', __( 'Die Statusänderung ist ungültig.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_atomic_event( $campaign_id, function () use ( $campaign_id, $operation, $revision ) {
		$campaign = ps_pen_paper_get_campaign( $campaign_id );
		$round = ps_pen_paper_play_round( $campaign_id );
		if ( is_wp_error( $round ) ) { return $round; }
		if ( ! $campaign || ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ||
			( $round && 'restore' !== $operation ) ) {
			return new WP_Error( 'forbidden', __( 'Nur die Kampagnenleitung darf diesen Status ändern.', 'ps-pen-paper' ) );
		}
		$before = ps_pen_paper_campaign_lifecycle( $campaign_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( (string) $before['revision'] !== $revision ) {
			return new WP_Error( 'conflict', __( 'Der Kampagnenstatus wurde geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$from = $before['status'];
		if ( ( 'publish' === $operation && 'draft' !== $from ) || ( 'draft' === $operation && 'active' !== $from ) ||
			( 'trash' === $operation && 'trash' === $from ) || ( 'restore' === $operation && 'trash' !== $from ) ) {
			return new WP_Error( 'conflict', __( 'Diese Statusänderung ist nicht mehr möglich. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
		}
		$to = 'publish' === $operation ? 'active' : ( 'restore' === $operation ? $before['previous'] : $operation );
		if ( 'active' !== $to ) {
			$rounds = ps_pen_paper_play_rounds( $campaign );
			if ( is_wp_error( $rounds ) ) { return $rounds; }
			$wiki_campaigns = array( $campaign_id );
			foreach ( $rounds as $round ) { $wiki_campaigns[] = (int) $round['post']->ID; }
			$wiki = ps_pen_paper_campaigns_wiki_withdrawn( $wiki_campaigns );
			if ( is_wp_error( $wiki ) ) { return $wiki; }
		}
		$after = array( 'revision' => $before['revision'] + 1, 'status' => $to, 'previous' => 'trash' === $to ? $from : '' );
		$event = ps_pen_paper_write_document_event( $campaign_id, $campaign_id, '_pspp_campaign_lifecycle', $before, $after,
			array( 'kind' => 'campaign_lifecycle_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ), false );
		if ( is_wp_error( $event ) ) { return $event; }
		$queued = ps_pen_paper_wiki_sync_queue( $campaign_id, '_pspp_rulebook', array(), array() );
		return is_wp_error( $queued ) ? $queued : $event;
	} );
}
