<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_delete_error( $message = '' ) {
	return new WP_Error( 'permanent_delete_blocked', $message ?: __( 'Die Abhängigkeiten konnten nicht sicher geprüft werden. Es wurde nichts gelöscht.', 'ps-pen-paper' ) );
}

/**
 * Collect scopes before locking and again inside the transaction.
 */
function ps_pen_paper_delete_scopes( $id, $type, $delete_campaigns ) {
	$scopes = array( $id );
	if ( 'pspp_universe' === $type ) {
		$linked = ps_pen_paper_universe_lifecycle_campaigns( $id, false );
		if ( is_wp_error( $linked ) ) { return $linked; }
		if ( $linked && ! $delete_campaigns ) {
			return ps_pen_paper_delete_error( __( 'Dieses Universum wird noch von Kampagnen oder Spielrunden benötigt. Erhalte das Universum oder bestätige das endgültige Löschen der zugeordneten Inhalte.', 'ps-pen-paper' ) );
		}
		$scopes = array_merge( $scopes, $linked );
	}
	global $wpdb;
	$round_ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT p.ID FROM $wpdb->posts p INNER JOIN $wpdb->postmeta m ON m.post_id=p.ID
		WHERE p.post_type=%s AND m.meta_key=%s ORDER BY p.ID",
		'pspp_campaign', '_pspp_play_round'
	) );
	if ( $wpdb->last_error || ! is_array( $round_ids ) ) { return ps_pen_paper_delete_error(); }
	foreach ( $round_ids as $round_id ) {
		$round_id = (int) $round_id;
		$backup = ps_pen_paper_universe_is_backup( $round_id );
		if ( is_wp_error( $backup ) ) { return $backup; }
		if ( $backup ) { continue; }
		$round = ps_pen_paper_play_round( $round_id );
		if ( is_wp_error( $round ) || ! $round ) { return ps_pen_paper_delete_error(); }
		if ( in_array( $round['source_id'], $scopes, true ) ) { $scopes[] = $round_id; }
	}
	$scopes = array_values( array_unique( $scopes ) );
	sort( $scopes, SORT_NUMERIC );
	return $scopes;
}

function ps_pen_paper_delete_locks( $scopes ) {
	$locks = $scopes;
	foreach ( $scopes as $id ) {
		$post = ps_pen_paper_record_post( $id );
		if ( ! $post ) { return ps_pen_paper_delete_error(); }
		if ( 'pspp_campaign' !== $post->post_type ) { continue; }
		$link = ps_pen_paper_get_universe_link( $id );
		$round = ps_pen_paper_play_round( $id );
		if ( is_wp_error( $link ) || is_wp_error( $round ) ) { return ps_pen_paper_delete_error(); }
		if ( $link['universe_id'] ) { $locks[] = $link['universe_id']; }
		if ( $round ) { $locks[] = $round['source_id']; }
	}
	$locks = array_values( array_unique( $locks ) );
	sort( $locks, SORT_NUMERIC );
	return $locks;
}

function ps_pen_paper_delete_backups( $scopes, $confirmed ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT p.ID,m.meta_value FROM $wpdb->posts p INNER JOIN $wpdb->postmeta m ON m.post_id=p.ID WHERE p.post_type=%s AND m.meta_key=%s ORDER BY p.ID",
		'pspp_campaign', '_pspp_import_backup'
	), ARRAY_A );
	if ( $wpdb->last_error || ! is_array( $rows ) ) { return ps_pen_paper_delete_error(); }
	$ids = array();
	foreach ( $rows as $row ) {
		$value = is_serialized( $row['meta_value'] ) ? @unserialize( $row['meta_value'], array( 'allowed_classes' => false ) ) : null;
		if ( ! is_array( $value ) || ! isset( $value['campaign_id'] ) || ! is_int( $value['campaign_id'] ) || $value['campaign_id'] < 1 ) {
			return ps_pen_paper_delete_error( __( 'Eine Wiederherstellungssicherung ist beschädigt. Bitte informiere die Administration.', 'ps-pen-paper' ) );
		}
		if ( ! in_array( $value['campaign_id'], $scopes, true ) ) { continue; }
		$id = (int) $row['ID'];
		if ( in_array( $id, $ids, true ) ) { return ps_pen_paper_delete_error(); }
		if ( ! $confirmed ) {
			return ps_pen_paper_delete_error( __( 'Für diese Inhalte bestehen geschützte Wiederherstellungssicherungen. Bestätige deren endgültiges Löschen ausdrücklich oder behalte die Inhalte.', 'ps-pen-paper' ) );
		}
		$backup = ps_pen_paper_get_import_backup( $id );
		if ( is_wp_error( $backup ) ) { return $backup; }
		$ids[] = $id;
	}
	return $ids;
}

function ps_pen_paper_delete_records( $scopes ) {
	global $wpdb;
	$placeholders = implode( ',', array_fill( 0, count( $scopes ), '%d' ) );
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT ID,post_type,post_parent FROM $wpdb->posts WHERE ID IN ($placeholders) OR post_parent IN ($placeholders) ORDER BY ID FOR UPDATE",
		array_merge( $scopes, $scopes )
	), ARRAY_A );
	if ( $wpdb->last_error || ! is_array( $rows ) ) { return ps_pen_paper_delete_error(); }
	$records = array();
	foreach ( $rows as $row ) {
		$id = (int) $row['ID'];
		if ( ! in_array( $id, $scopes, true ) && ! in_array( $row['post_type'], ps_pen_paper_campaign_record_types(), true ) ) {
			return ps_pen_paper_delete_error( __( 'Ein fremder Datensatz ist diesem Inhalt untergeordnet. Bitte prüfe ihn vor dem Löschen.', 'ps-pen-paper' ) );
		}
		$records[ $id ] = $row['post_type'];
	}
	if ( count( array_intersect( array_keys( $records ), $scopes ) ) !== count( $scopes ) ) { return ps_pen_paper_delete_error(); }
	$ids = array_keys( $records );
	$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$children = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_parent IN ($marks) AND ID NOT IN ($marks) LIMIT 1", array_merge( $ids, $ids ) ) );
	if ( $wpdb->last_error || ! is_array( $children ) ) { return ps_pen_paper_delete_error(); }
	if ( $children ) { return ps_pen_paper_delete_error( __( 'Ein untergeordneter Datensatz wird noch von anderen Inhalten verwendet.', 'ps-pen-paper' ) ); }
	$comments = $wpdb->get_var( $wpdb->prepare( "SELECT comment_ID FROM $wpdb->comments WHERE comment_post_ID IN ($marks) LIMIT 1", $ids ) );
	if ( $wpdb->last_error ) { return ps_pen_paper_delete_error(); }
	$terms = $wpdb->get_var( $wpdb->prepare( "SELECT object_id FROM $wpdb->term_relationships WHERE object_id IN ($marks) LIMIT 1", $ids ) );
	if ( $wpdb->last_error ) { return ps_pen_paper_delete_error(); }
	if ( null !== $comments || null !== $terms ) {
		return ps_pen_paper_delete_error( __( 'Für diese Inhalte bestehen externe Kommentare oder Taxonomiezuordnungen. Bitte entferne sie zuerst.', 'ps-pen-paper' ) );
	}
	return $records;
}

function ps_pen_paper_delete_external_dependencies( $scopes, $records, $detach_wiki ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare(
		"SELECT m.post_id,m.meta_key,m.meta_value FROM $wpdb->postmeta m INNER JOIN $wpdb->posts p ON p.ID=m.post_id
		WHERE (p.post_type=%s AND m.meta_key IN (%s,%s)) OR (p.post_type=%s AND m.meta_key=%s)
		OR (p.post_type=%s AND m.meta_key=%s) FOR UPDATE",
		'psource_wiki', '_pspp_wiki_managed', '_pspp_wiki_owner', 'pspp_character', '_pspp_character',
		'pspp_campaign', '_pspp_import_backup'
	), ARRAY_A );
	if ( $wpdb->last_error || ! is_array( $rows ) ) { return ps_pen_paper_delete_error(); }
	$wiki = array();
	foreach ( $rows as $row ) {
		if ( isset( $records[ (int) $row['post_id'] ] ) ) { continue; }
		$value = is_serialized( $row['meta_value'] ) ? @unserialize( $row['meta_value'], array( 'allowed_classes' => false ) ) : $row['meta_value'];
		if ( ! is_array( $value ) ) { return ps_pen_paper_delete_error(); }
		if ( '_pspp_wiki_managed' === $row['meta_key'] ) {
			if ( ! ps_pen_paper_valid_wiki_managed_state( $value ) ) { return ps_pen_paper_delete_error(); }
			$affected = in_array( $value['owner'][0], $scopes, true ) || in_array( $value['owner'][1], $scopes, true );
		} elseif ( '_pspp_wiki_owner' === $row['meta_key'] ) {
			if ( count( $value ) !== 2 || ! isset( $value[0], $value[1] ) || ! is_int( $value[0] ) || ! is_int( $value[1] ) ) { return ps_pen_paper_delete_error(); }
			$affected = in_array( $value[0], $scopes, true ) || isset( $records[ $value[1] ] );
		} elseif ( '_pspp_import_backup' === $row['meta_key'] ) {
			if ( isset( $value['campaign_id'] ) && in_array( $value['campaign_id'], $scopes, true ) ) {
				return ps_pen_paper_delete_error( __( 'Für diese Kampagne besteht noch eine geschützte Wiederherstellungssicherung. Deren Entfernung ist derzeit nicht in der Oberfläche verfügbar. Bitte informiere die Administration.', 'ps-pen-paper' ) );
			}
		} elseif ( isset( $value['context'] ) ) {
			$context = $value['context'];
			if ( ! is_array( $context ) || ! isset( $context['mode'], $context['universe_id'], $context['source_id'] ) ) { return ps_pen_paper_delete_error(); }
			if ( 'shared' === $context['mode'] && ( in_array( $context['universe_id'], $scopes, true ) || isset( $records[ $context['source_id'] ] ) ) ) {
				return ps_pen_paper_delete_error( __( 'Ein erhaltener Charakter verwendet noch einen gemeinsamen Basisbogen. Löse diese Verbindung vor dem Löschen.', 'ps-pen-paper' ) );
			}
		}
		if ( in_array( $row['meta_key'], array( '_pspp_wiki_managed', '_pspp_wiki_owner' ), true ) && $affected ) {
			$wiki_id = (int) $row['post_id'];
			if ( ! $detach_wiki ) {
				return ps_pen_paper_delete_error( __( 'Ein PS-Wiki-Artikel ist noch verbunden. Bestätige das Lösen der Verknüpfungen; die Artikel bleiben erhalten.', 'ps-pen-paper' ) );
			}
			if ( ! current_user_can( 'edit_post', $wiki_id ) ) {
				return ps_pen_paper_delete_error( __( 'Zum Lösen der Wiki-Verknüpfungen benötigst du Bearbeitungsrechte für alle betroffenen Artikel.', 'ps-pen-paper' ) );
			}
			if ( isset( $wiki[ $wiki_id ][ $row['meta_key'] ] ) ) { return ps_pen_paper_delete_error(); }
			$wiki[ $wiki_id ][ $row['meta_key'] ] = true;
			if ( '_pspp_wiki_managed' === $row['meta_key'] ) {
				$sync = $wpdb->get_col( $wpdb->prepare(
					"SELECT meta_value FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s FOR UPDATE",
					$wiki_id, '_pspp_wiki_sync_universe'
				) );
				if ( $wpdb->last_error || ! is_array( $sync ) ) { return ps_pen_paper_delete_error(); }
				if ( count( $sync ) > 1 || ( $sync && (string) $value['owner'][0] !== $sync[0] ) ) { return ps_pen_paper_delete_error(); }
				if ( $sync ) { $wiki[ $wiki_id ]['_pspp_wiki_sync_universe'] = true; }
			}
		}
	}
	return $wiki;
}

function ps_pen_paper_delete_chat_dependencies( $scopes ) {
	global $wpdb;
	$blog_id = get_current_blog_id();
	$tables = array(
		array( $wpdb->base_prefix . 'psource_chat_message', 'chat_id', true ),
		array( $wpdb->base_prefix . 'psource_chat_log', 'chat_id', true ),
		array( $wpdb->base_prefix . 'psource_chat_users', 'chat_id', true ),
		array( $wpdb->base_prefix . 'psource_chat_messages', 'session_id', true ),
		array( $wpdb->base_prefix . 'psource_chat_sessions', 'session_id', true ),
		array( $wpdb->base_prefix . 'psource_chat_user_sessions', 'session_id', true ),
		array( $wpdb->base_prefix . 'psource_chat_files', 'session_id', false ),
		array( $wpdb->prefix . 'psource_chat_files', 'session_id', false ),
	);
	$chat_ids = array();
	$seen_tables = array();
	foreach ( $tables as $table ) {
		if ( isset( $seen_tables[ $table[0] ] ) ) { continue; }
		$seen_tables[ $table[0] ] = true;
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table[0] ) ) );
		if ( $wpdb->last_error ) { return ps_pen_paper_delete_error(); }
		if ( $exists !== $table[0] ) { continue; }
		$column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table[0]}` LIKE %s", $table[1] ) );
		$blog_column = $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table[0]}` LIKE %s", 'blog_id' ) );
		if ( $wpdb->last_error || $column !== $table[1] || ( $table[2] && 'blog_id' !== $blog_column ) ) {
			return ps_pen_paper_delete_error();
		}
		foreach ( $scopes as $scope_id ) {
			$prefix = 'pspp-' . $blog_id . '-' . $scope_id;
			$query = "SELECT DISTINCT `{$table[1]}` FROM `{$table[0]}` WHERE `{$table[1]}` LIKE %s";
			$args = array( $wpdb->esc_like( $prefix ) . '%' );
			if ( 'blog_id' === $blog_column ) { $query .= ' AND blog_id=%d'; $args[] = $blog_id; }
			$ids = $wpdb->get_col( $wpdb->prepare( $query, $args ) );
			if ( $wpdb->last_error || ! is_array( $ids ) ) { return ps_pen_paper_delete_error(); }
			foreach ( $ids as $chat_id ) {
				if ( preg_match( '/^' . preg_quote( $prefix, '/' ) . '(?:-[a-fA-F0-9]{32})?$/D', $chat_id ) ) {
					$chat_ids[] = $chat_id;
				}
			}
		}
	}
	$upload = wp_get_upload_dir();
	if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) { return ps_pen_paper_delete_error(); }
	$directory = trailingslashit( $upload['basedir'] ) . 'psource-chat-files';
	if ( is_link( $directory ) || ( file_exists( $directory ) && ! is_dir( $directory ) ) ) { return ps_pen_paper_delete_error(); }
	if ( is_dir( $directory ) ) {
		$entries = @scandir( $directory );
		if ( false === $entries ) { return ps_pen_paper_delete_error(); }
		foreach ( $scopes as $scope_id ) {
			$prefix = 'pspp-' . $blog_id . '-' . $scope_id;
			foreach ( $entries as $entry ) {
				if ( preg_match( '/^' . preg_quote( $prefix, '/' ) . '(?:-[a-fA-F0-9]{32})?$/D', $entry ) ) {
					if ( is_link( $directory . '/' . $entry ) ) { return ps_pen_paper_delete_error(); }
					$chat_ids[] = $entry;
				}
			}
		}
	}
	$chat_ids = array_values( array_unique( $chat_ids ) );
	if ( $chat_ids && ( ! class_exists( 'PSOURCE_Chat' ) || ! method_exists( 'PSOURCE_Chat', 'delete_session_data' ) ||
		! class_exists( 'PSource_Chat_Upload' ) ) ) {
		return ps_pen_paper_delete_error( __( 'PS Chat ist nicht verfügbar, daher konnten zugehörige Chatverläufe und Dateien nicht sicher gelöscht werden.', 'ps-pen-paper' ) );
	}
	foreach ( $chat_ids as $chat_id ) {
		$deleted = PSOURCE_Chat::delete_session_data( $blog_id, $chat_id );
		if ( is_wp_error( $deleted ) || true !== $deleted ) {
			return ps_pen_paper_delete_error( __( 'PS Chat konnte die zugehörigen Chatverläufe nicht vollständig löschen. Es wurde nichts endgültig entfernt.', 'ps-pen-paper' ) );
		}
	}
	return $chat_ids;
}

function ps_pen_paper_permanently_delete( $id, $type, $revision, $confirmation, $delete_campaigns = false, $delete_backups = false, $detach_wiki = false ) {
	if ( ! is_int( $id ) || $id < 1 || ! in_array( $type, array( 'pspp_campaign', 'pspp_universe' ), true ) ||
		! is_string( $revision ) || 'confirmed' !== $confirmation || ! is_bool( $delete_campaigns ) || ! is_bool( $delete_backups ) || ! is_bool( $detach_wiki ) || ! ps_pen_paper_can_access_site() ) {
		return ps_pen_paper_delete_error( __( 'Bitte bestätige das endgültige Löschen ausdrücklich.', 'ps-pen-paper' ) );
	}
	$root = 'pspp_universe' === $type ? ps_pen_paper_get_universe( $id ) : ps_pen_paper_get_campaign( $id );
	if ( ! $root || ( 'pspp_universe' === $type ? ! ps_pen_paper_can_manage_universe( $root ) : ! ps_pen_paper_can_manage_campaign( $root ) ) ) {
		return ps_pen_paper_delete_error( __( 'Du darfst diesen Inhalt nicht endgültig löschen.', 'ps-pen-paper' ) );
	}
	$scopes = ps_pen_paper_delete_scopes( $id, $type, $delete_campaigns );
	if ( is_wp_error( $scopes ) ) { return $scopes; }
	$locks = ps_pen_paper_delete_locks( $scopes );
	if ( is_wp_error( $locks ) ) { return $locks; }
	$touched = array();
	$chat_sessions = array();
	try {
		$result = ps_pen_paper_physics_editor_locks( $locks, function () use ( $id, $type, $revision, $delete_campaigns, $delete_backups, $detach_wiki, $scopes, $locks, &$touched, &$chat_sessions ) {
			return ps_pen_paper_atomic_event( $id, function () use ( $id, $type, $revision, $delete_campaigns, $delete_backups, $detach_wiki, $scopes, $locks, &$touched, &$chat_sessions ) {
				global $wpdb;
				$current = ps_pen_paper_delete_scopes( $id, $type, $delete_campaigns );
				if ( is_wp_error( $current ) ) { return $current; }
				$current_locks = ps_pen_paper_delete_locks( $current );
				if ( is_wp_error( $current_locks ) ) { return $current_locks; }
				if ( $current !== $scopes || $current_locks !== $locks ) {
					return new WP_Error( 'conflict', __( 'Die Abhängigkeiten wurden geändert. Bitte prüfe das Löschen erneut.', 'ps-pen-paper' ) );
				}
				$root = ps_pen_paper_record_post( $id );
				if ( ! $root || $root->post_type !== $type || 'private' !== $root->post_status ) { return ps_pen_paper_delete_error(); }
				if ( 'pspp_universe' === $type ) {
					$document = ps_pen_paper_universe_document( $id );
					if ( ! ps_pen_paper_can_manage_universe( $root ) || is_wp_error( $document ) || (string) $document['revision'] !== $revision ||
						'trash' !== ( $document['lifecycle']['status'] ?? 'active' ) ) { return ps_pen_paper_delete_error( __( 'Das Universum muss im Papierkorb liegen und unverändert sein. Nur die Universumsleitung darf es endgültig löschen.', 'ps-pen-paper' ) ); }
				} else {
					$state = ps_pen_paper_campaign_lifecycle( $id );
					if ( ! ps_pen_paper_can_manage_campaign( ps_pen_paper_get_campaign( $id ) ) || is_wp_error( $state ) ||
						(string) $state['revision'] !== $revision || 'trash' !== $state['status'] ) { return ps_pen_paper_delete_error( __( 'Die Kampagne muss im Papierkorb liegen und unverändert sein. Nur ihre Leitung darf sie endgültig löschen.', 'ps-pen-paper' ) ); }
				}
				$linked = 'pspp_universe' === $type ? ps_pen_paper_universe_lifecycle_campaigns( $id, false ) : array();
				if ( is_wp_error( $linked ) ) { return $linked; }
				foreach ( $scopes as $scope_id ) {
					if ( $scope_id === $id ) { continue; }
					$campaign = ps_pen_paper_get_campaign( $scope_id );
					$state = ps_pen_paper_campaign_lifecycle( $scope_id );
					$round = ps_pen_paper_play_round( $scope_id );
					if ( ! $campaign || ! ps_pen_paper_can_manage_campaign( $campaign ) || is_wp_error( $state ) || is_wp_error( $round ) ) {
						return ps_pen_paper_delete_error( __( 'Für alle betroffenen Kampagnen und Spielrunden sind Verwaltungsrechte erforderlich.', 'ps-pen-paper' ) );
					}
					if ( in_array( $scope_id, $linked, true ) && 'trash' !== $state['status'] ) {
						return ps_pen_paper_delete_error( __( 'Erhaltene Kampagnen und Spielrunden benötigen ihr Universum weiterhin. Verschiebe sie zuerst ausdrücklich in den Papierkorb oder behalte das Universum.', 'ps-pen-paper' ) );
					}
				}
				$backups = ps_pen_paper_delete_backups( $scopes, $delete_backups );
				if ( is_wp_error( $backups ) ) { return $backups; }
				$records = ps_pen_paper_delete_records( array_merge( $scopes, $backups ) );
				if ( is_wp_error( $records ) ) { return $records; }
				$external = ps_pen_paper_delete_external_dependencies( $scopes, $records, $detach_wiki );
				if ( is_wp_error( $external ) ) { return $external; }
				$chat = ps_pen_paper_delete_chat_dependencies( $scopes );
				if ( is_wp_error( $chat ) ) { return $chat; }
				$chat_sessions = $chat;
				$touched = array_merge( array_keys( $records ), array_keys( $external ) );
				foreach ( $external as $wiki_id => $keys ) {
					foreach ( array_keys( $keys ) as $key ) {
						if ( 1 !== $wpdb->delete( $wpdb->postmeta, array( 'post_id' => $wiki_id, 'meta_key' => $key ) ) ) { return ps_pen_paper_delete_error(); }
					}
				}
				$roots = array_merge( $scopes, $backups );
				$ordered = array_merge( array_diff( array_keys( $records ), $roots ), array_diff( $roots, array( $id ) ), array( $id ) );
				foreach ( $ordered as $record_id ) {
					$deleted = wp_delete_post( $record_id, true );
					if ( ! ( $deleted instanceof WP_Post ) ||
						'0' !== $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->posts WHERE ID=%d", $record_id ) ) ||
						'0' !== $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE post_id=%d", $record_id ) ) ) {
						return new WP_Error( 'permanent_delete_failed', __( 'Das Löschen ist fehlgeschlagen. Die Plugin-Datenbankänderungen werden zurückgerollt; mögliche externe Änderungen anderer Erweiterungen müssen geprüft werden.', 'ps-pen-paper' ) );
					}
				}
				return 0;
			} );
		} );
		if ( true === $result ) {
			foreach ( $chat_sessions as $chat_id ) {
				$upload_dir = PSource_Chat_Upload::get_upload_dir();
				$session_dir = trailingslashit( $upload_dir ) . $chat_id;
				if ( has_action( 'psource_chat_delete_session', array( 'PSource_Chat_Upload', 'cleanup_session_files' ) ) ) {
					do_action( 'psource_chat_delete_session', $chat_id );
					$cleaned = ! file_exists( $session_dir ) && ! is_link( $session_dir );
				} else {
					$cleaned = PSource_Chat_Upload::cleanup_session_files( $chat_id );
				}
				if ( ! $cleaned ) {
					error_log( 'PS Pen & Desktop: PS Chat upload cleanup failed for session ' . $chat_id );
					return new WP_Error( 'chat_cleanup_failed', __( 'Die Spieltischinhalte wurden gelöscht, aber PS Chat konnte zugehörige Upload-Dateien nicht vollständig entfernen. Bitte informiere die Administration.', 'ps-pen-paper' ) );
				}
			}
		}
		return $result;
	} finally {
		foreach ( $touched as $record_id ) {
			clean_post_cache( $record_id );
			wp_cache_delete( $record_id, 'posts' );
			wp_cache_delete( $record_id, 'post_meta' );
		}
		if ( $touched ) { wp_cache_set( 'last_changed', microtime(), 'posts' ); }
	}
}
