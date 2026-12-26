<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_record_post( $id ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT p.*, m.meta_id AS __pspp_epoch_id, m.meta_value AS __pspp_epoch_value
		FROM $wpdb->posts p LEFT JOIN $wpdb->postmeta m
		ON BINARY LEFT(p.post_type, 5) = 'pspp_' AND m.post_id = CASE
			WHEN BINARY p.post_type IN ('pspp_campaign','pspp_universe') THEN p.ID ELSE p.post_parent END
		AND m.meta_key = %s WHERE p.ID=%d",
		'_pspp_import_epoch', (int) $id
	) );
	if ( $wpdb->last_error ) { error_log( 'PS Pen & Paper: record lookup failed.' ); return null; }
	if ( ! $rows ) { return null; }
	$row = $rows[0];
	if ( 0 === strpos( $row->post_type, 'pspp_' ) ) {
		$scope_id = in_array( $row->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) ? (int) $row->ID : (int) $row->post_parent;
		if ( $scope_id ) {
			$values = array();
			foreach ( $rows as $item ) {
				if ( null !== $item->__pspp_epoch_id ) { $values[] = $item->__pspp_epoch_value; }
			}
			$epoch = ps_pen_paper_scope_epoch_values( $values );
			if ( is_wp_error( $epoch ) ) { error_log( 'PS Pen & Paper: invalid scope epoch #' . $scope_id ); return null; }
			if ( ! ps_pen_paper_scope_observe_value( $scope_id, $epoch ) ) { return null; }
		}
	}
	unset( $row->__pspp_epoch_id, $row->__pspp_epoch_value );
	wp_cache_delete( (int) $id, 'post_meta' );
	return new WP_Post( sanitize_post( $row, 'raw' ) );
}

function ps_pen_paper_scope_epoch_values( $values ) {
	if ( count( $values ) > 1 || ( $values && ! wp_is_uuid( $values[0] ) ) ) {
		return new WP_Error( 'scope_state_failed', __( 'Der Wiederherstellungsstand der Runde konnte nicht sicher geprüft werden. Bitte informiere die Administration.', 'ps-pen-paper' ) );
	}
	return $values ? $values[0] : '';
}

function ps_pen_paper_scope_epoch( $id ) {
	global $wpdb;
	$values = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s", $id, '_pspp_import_epoch' ) );
	if ( $wpdb->last_error ) {
		return new WP_Error( 'scope_state_failed', __( 'Der Wiederherstellungsstand der Runde konnte nicht sicher geprüft werden. Bitte informiere die Administration.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_scope_epoch_values( $values );
}

function ps_pen_paper_scope_observe_value( $id, $epoch, $reset = false ) {
	static $epochs = array();
	if ( $reset || ! array_key_exists( $id, $epochs ) ) { $epochs[ $id ] = $epoch; }
	return $epochs[ $id ] === $epoch;
}

function ps_pen_paper_scope_observe( $id, $reset = false ) {
	$epoch = ps_pen_paper_scope_epoch( $id );
	if ( is_wp_error( $epoch ) ) { error_log( 'PS Pen & Paper: invalid scope epoch #' . (int) $id ); return false; }
	return ps_pen_paper_scope_observe_value( $id, $epoch, $reset );
}

function ps_pen_paper_scope_lock_name( $id ) {
	global $wpdb;
	return 'pspp_scope_' . md5( DB_NAME . ':' . $wpdb->posts . ':' . (int) $id );
}

function ps_pen_paper_scope_lock( $id, $callback, $wait = 0 ) {
	global $wpdb;
	if ( ! isset( $GLOBALS['pspp_active_scope_locks'] ) ) { $GLOBALS['pspp_active_scope_locks'] = array(); }
	$active = &$GLOBALS['pspp_active_scope_locks'];
	$name = ps_pen_paper_scope_lock_name( $id );
	if ( isset( $active[ $name ] ) ) { return $callback(); }
	// Never wait for a second scope while holding another scope lock.
	$timeout = $active || ! empty( $GLOBALS['pspp_chat_scope_locks'] ) ? 0 : $wait;
	$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', $name, $timeout ) );
	if ( '0' === $locked ) {
		return new WP_Error( 'scope_busy', __( 'Diese Runde wird gerade geändert oder wiederhergestellt. Bitte lade sie danach neu; es wurde nichts übernommen.', 'ps-pen-paper' ), array( 'status' => 409 ) );
	}
	if ( '1' !== $locked ) {
		error_log( 'PS Pen & Paper: scope lock acquisition failed #' . (int) $id );
		return new WP_Error( 'scope_lock_failed', __( 'Die Rundensperre konnte nicht geprüft werden. Bitte informiere die Administration; es wurde nichts übernommen.', 'ps-pen-paper' ), array( 'status' => 503 ) );
	}
	$active[ $name ] = true;
	try { $result = $callback(); }
	finally {
		$released = $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		unset( $active[ $name ] );
	}
	if ( '1' !== $released ) {
		error_log( 'PS Pen & Paper: scope lock release failed #' . (int) $id );
		return new WP_Error( 'scope_recovery_required', __( 'Die Rundensperre konnte nicht bestätigt freigegeben werden. Änderungen können bereits gespeichert sein. Bitte informiere die Administration und wiederhole den Vorgang nicht.', 'ps-pen-paper' ) );
	}
	return $result;
}

function ps_pen_paper_scope_queries( $query ) {
	foreach ( (array) $query->get( 'post_type' ) as $type ) {
		if ( is_string( $type ) && 0 === strpos( $type, 'pspp_' ) ) { $query->set( 'cache_results', false ); break; }
	}

}

function ps_pen_paper_scope_write( $scope, $callback, $wait = 0 ) {
	$id = $scope instanceof WP_Post ? $scope->ID : $scope;
	return is_int( $id ) && $id > 0 ? ps_pen_paper_scope_lock( $id, $callback, $wait ) : $callback();
}
