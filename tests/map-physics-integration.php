<?php
/**
 * Run with WP-CLI against a development site. Removes its own fixtures.
 * Prüft, dass gespeicherte Physikregeln auf echte Karten-Pings und Gruppenmarkierungen reagieren.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
ps_pen_paper_register_campaign_type();
ps_pen_paper_register_universe_type();
ps_pen_paper_register_character_type();
ps_pen_paper_register_npc_type();
ps_pen_paper_register_item_type();
ps_pen_paper_register_adventure_types();
ps_pen_paper_register_scene_type();
ps_pen_paper_register_asset_type();
ps_pen_paper_register_event_type();

$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$ok = static function ( $result, $message ) use ( $check ) {
	$check( ! is_wp_error( $result ), $message . ( is_wp_error( $result ) ? ': ' . $result->get_error_message() : '' ) );
	return $result;
};
$call = static function ( $campaign_id, $input ) {
	$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $campaign_id . '/map' );
	$request->set_header( 'X-PSPP-View', 'lead' );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $input ) );
	return rest_do_request( $request );
};
$image_call = static function ( $campaign_id, $token, $key, $view = 'overview' ) {
	$request = new WP_REST_Request( 'GET', '/ps-pen-paper/v1/campaigns/' . $campaign_id . '/map/tokens/' . $token . '/image' );
	$request->set_header( 'X-PSPP-View', $view );
	$request->set_param( 'key', $key );
	return rest_do_request( $request );
};
$adventure_image_call = static function ( $campaign_id, $kind, $record, $scene, $token, $route = 'tokens', $key = null ) {
	$request = new WP_REST_Request( 'GET', '/ps-pen-paper/v1/campaigns/' . $campaign_id . '/adventure/' .
		$kind . '/' . $record . '/scenes/' . $scene . '/' . $route . '/' . $token . '/image' );
	$request->set_header( 'X-PSPP-View', 'overview' );
	if ( null !== $key ) { $request->set_param( 'key', $key ); }
	return rest_do_request( $request );
};
$original_user = get_current_user_id(); $users = array(); $parents = array(); $path = '';
try {
	foreach ( array( 'gm', 'player' ) as $role ) {
		$users[ $role ] = $ok( wp_insert_user( array( 'user_login' => 'pspp-mapphys-' . $role . '-' . wp_generate_password( 10, false ),
			'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) ), 'Create test account' );
	}
	wp_set_current_user( $users['gm'] ); wp_get_current_user()->add_cap( 'ps_pen_paper_create_campaigns' );
	$world_id = $ok( ps_pen_paper_save_universe( 0, array( 'name' => 'Map physics fixture', 'description' => '' ), '0' ), 'Create universe' );
	$parents[] = $world_id;
	$revision = static function () use ( $world_id ) { return (string) ps_pen_paper_universe_document( $world_id )['revision']; };
	$rules = $ok( ps_pen_paper_save_rules( $world_id, array( 'name' => 'Map rules', 'description' => '', 'dice' => array( '6' ), 'roll_visibilities' => array( 'group' ),
		'fields' => array( array( 'id' => '', 'label' => 'Mut', 'type' => 'attribute', 'description' => '', 'min' => '0', 'max' => '20', 'start' => '2' ) ) ), '0' ), 'Save rules' );
	$field = $rules['fields'][0]['id'];
	$campaign_id = $ok( wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Map physics campaign' ), true ), 'Create campaign' );
	$parents[] = $campaign_id;
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['player'] );
	$campaign = ps_pen_paper_get_campaign( $campaign_id );
	$ok( ps_pen_paper_save_universe_link( $campaign_id, $world_id, '0', $revision(), 'confirmed' ), 'Link universe' );
	$ok( ps_pen_paper_adopt_universe_rules( $campaign_id, (string) ps_pen_paper_get_universe_link( $campaign_id )['revision'], 'confirmed' ), 'Adopt rules' );
	$character_id = $ok( ps_pen_paper_save_character( $campaign_id, 0, $users['player'], array( 'name' => 'Karten-Figur', 'values' => array( $field => '2' ) ), '0', '1' ), 'Create character' );
	if ( ps_pen_paper_character_state( $campaign, get_post( $character_id ) )['pending'] ?? null ) {
		$ok( ps_pen_paper_review_character( $campaign_id, $character_id, 'approve', '1' ), 'Approve character' );
	}
	$value = static function () use ( $character_id, $field ) { return ps_pen_paper_raw_character_state( $character_id )['active']['values'][ $field ]; };
	$check( 2 === $value(), 'Character did not start with the rule default.' );

	// Je Ereignis eine eigene Regel mit eigenem Wert, damit Verwechslungen auffallen.
	foreach ( array( 'map_ping' => 1, 'map_marker' => 5 ) as $event => $amount ) {
		$document = ps_pen_paper_universe_document( $world_id );
		$ok( ps_pen_paper_save_physics_trigger( $world_id, '', array( 'name' => 'Ereignis ' . $event, 'event' => $event, 'tags' => array(), 'property' => '', 'operator' => 'any', 'value' => 0 ), (string) $document['revision'] ), 'Save trigger ' . $event );
		$document = ps_pen_paper_universe_document( $world_id );
		$trigger_id = null;
		foreach ( $document['physics_triggers'] as $id => $trigger ) { if ( $event === $trigger['event'] && 'Ereignis ' . $event === $trigger['name'] ) { $trigger_id = $id; } }
		$check( is_string( $trigger_id ), 'Trigger id missing.' );
		$ok( ps_pen_paper_save_universe_physics_program( $world_id, '', array( 'version' => 2, 'name' => 'Wirkung ' . $event, 'description' => 'Reagiert auf ' . $event . '.', 'steps' => array(
			array( 'type' => 'global', 'enabled' => true, 'trigger' => $trigger_id, 'priority' => 'before' ),
			array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => $amount ) ),
			array( 'type' => 'effect', 'target' => 'actor:' . $field, 'operator' => 'add' ),
		) ), (string) $document['revision'] ), 'Save rule ' . $event );
	}

	$path = wp_tempnam( 'pspp-map-physics.png' );
	file_put_contents( $path, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=' ) );
	$input = array( 'title' => 'Physikszene', 'text' => '', 'secret' => '', 'grid' => '50', 'mode' => 'interactive', 'ping' => 'all', 'tokens' => array() );
	$scene_id = $ok( ps_pen_paper_save_scene( $campaign, 0, $input, '0', $path ), 'Create scene' );
	$state = ps_pen_paper_get_scene( $campaign, $scene_id );
	$ok( ps_pen_paper_publish_scene( $campaign, $scene_id, (string) $state['revision'], 'confirmed' ), 'Publish scene' );
	$ok( ps_pen_paper_select_scene( $campaign, $scene_id, (string) ps_pen_paper_map_selection( $campaign )['revision'] ), 'Select scene' );
	$view = ps_pen_paper_map_state( $campaign )['scene'];
	$base = array( 'scene_id' => $scene_id, 'publication' => $view['publication'], 'revision' => $view['revision'], 'x' => 2500, 'y' => 2500 );

	$narration_trigger = null;
	foreach ( ps_pen_paper_physics_trigger_defaults() as $id => $trigger ) {
		if ( 'narration_choice' === $trigger['event'] ) { $narration_trigger = $id; break; }
	}
	$check( is_string( $narration_trigger ), 'The narration trigger is unavailable.' );
	$message_program = array( 'version' => 2, 'name' => 'Figurenlose Nachricht', 'description' => 'Meldet ein Kartenereignis.',
		'steps' => array(
			array( 'type' => 'global', 'enabled' => true, 'trigger' => $narration_trigger, 'priority' => 'before' ),
			array( 'type' => 'message', 'text' => 'Die Szene antwortet.', 'visibility' => 'group' ),
		) );
	$ok( ps_pen_paper_save_universe_physics_program( $world_id, '', $message_program, $revision() ), 'Save actorless message rule' );
	$record_ids = static function () use ( $campaign_id ) {
		return get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $campaign_id,
			'posts_per_page' => -1, 'fields' => 'ids' ) );
	};
	global $wpdb;
	$actor_appeared = false;
	$add_actor_during_lock = static function ( $query ) use ( &$actor_appeared, $campaign_id, $character_id, $users, $wpdb ) {
		if ( ! $actor_appeared && $query === $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID = %d FOR UPDATE", $campaign_id ) ) {
			$actor_appeared = true;
			$wpdb->update( $wpdb->posts, array( 'post_author' => $users['gm'] ), array( 'ID' => $character_id ), array( '%d' ), array( '%d' ) );
		}
		return $query;
	};
	$written_stale_actorless = false;
	add_filter( 'query', $add_actor_during_lock );
	try {
		$stale_actorless = ps_pen_paper_apply_table_event( $campaign, 'narration_choice', array(),
			static function () use ( &$written_stale_actorless ) { $written_stale_actorless = true; return 0; } );
	} finally { remove_filter( 'query', $add_actor_during_lock ); }
	$check( $actor_appeared && is_wp_error( $stale_actorless ) && ! $written_stale_actorless &&
		$users['player'] === (int) ps_pen_paper_record_post( $character_id )->post_author,
		'An actorless event ignored a newly available character or failed to roll back.' );
	$before_actorless = $record_ids();
	$written_actorless = false;
	$actorless_result = ps_pen_paper_apply_table_event( $campaign, 'narration_choice', array(),
		static function () use ( &$written_actorless ) { $written_actorless = true; return 0; } );
	$check( true === $actorless_result && $written_actorless, 'A message-only rule could not run without a character: ' .
		( is_wp_error( $actorless_result ) ? $actorless_result->get_error_code() . ': ' . $actorless_result->get_error_message() : wp_json_encode( $actorless_result ) ) );
	$new_actorless_records = array_diff( $record_ids(), $before_actorless );
	$actorless_receipts = array(); $actorless_outputs = array();
	foreach ( $new_actorless_records as $id ) {
		$event = get_post_meta( $id, '_pspp_event', true );
		if ( 'physics_executed' === ( $event['kind'] ?? '' ) ) { $actorless_receipts[] = $event; }
		if ( 'physics_output' === ( $event['kind'] ?? '' ) ) { $actorless_outputs[] = $event; }
	}
	$check( 1 === count( $actorless_receipts ) && array() === $actorless_receipts[0]['physics']['bounds'] &&
		1 === count( $actorless_outputs ) && ps_pen_paper_valid_physics_execution_event( $actorless_receipts[0] ),
		'An actorless rule borrowed a character or failed to save its valid receipt and message.' );
	$private_program = $message_program; $private_program['name'] = 'Figurenlose Privatnachricht';
	$private_program['steps'][1]['visibility'] = 'actor';
	$private_program_id = $ok( ps_pen_paper_save_universe_physics_program( $world_id, '', $private_program, $revision() ), 'Save actor-only message rule' );
	$before_missing_recipient = $record_ids(); $written_missing_recipient = false;
	$missing_recipient = ps_pen_paper_apply_table_event( $campaign, 'narration_choice', array(),
		static function () use ( &$written_missing_recipient ) { $written_missing_recipient = true; return 0; } );
	$check( is_wp_error( $missing_recipient ) && 'physics_output_recipient_missing' === $missing_recipient->get_error_code() &&
		false !== strpos( $missing_recipient->get_error_message(), 'keine eindeutige eigene Figur' ) &&
		! $written_missing_recipient && $before_missing_recipient === $record_ids(),
		'An actor-only message without a character was sent or left a partial receipt.' );
	$private_program['steps'][0]['enabled'] = false;
	$ok( ps_pen_paper_save_universe_physics_program( $world_id, $private_program_id, $private_program, $revision() ),
		'Disable actor-only message rule' );

	$without_actor = $call( $campaign_id, array_merge( $base, array( 'operation' => 'ping' ) ) );
	$check( 200 !== $without_actor->get_status() && 2 === $value() &&
		false !== strpos( $without_actor->get_data()['message'] ?? '', 'keine eindeutige eigene Figur' ),
		'A GM without a character applied a map rule to another participant.' );
	wp_set_current_user( $users['player'] );
	$actor_changed = false;
	$change_actor_owner = static function ( $query ) use ( &$actor_changed, $character_id, $users, $wpdb ) {
		if ( ! $actor_changed && $query === $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID = %d FOR UPDATE", $character_id ) ) {
			$actor_changed = true;
			wp_update_post( array( 'ID' => $character_id, 'post_author' => $users['gm'] ) );
		}
		return $query;
	};
	add_filter( 'query', $change_actor_owner );
	try { $stale_actor = $call( $campaign_id, array_merge( $base, array( 'operation' => 'ping' ) ) ); }
	finally { remove_filter( 'query', $change_actor_owner ); }
	$check( $actor_changed && 200 !== $stale_actor->get_status() && 2 === $value() &&
		$users['player'] === (int) ps_pen_paper_record_post( $character_id )->post_author,
		'A changed actor was used or the failed action did not roll back.' );
	$with_stale_selection = static function ( $input ) use ( $campaign, $campaign_id, $call, $check, $wpdb ) {
		$selection = ps_pen_paper_map_selection( $campaign );
		$changed = false;
		$change_selection = static function ( $query ) use ( &$changed, $campaign_id, $selection, $wpdb ) {
			if ( ! $changed && $query === $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', ps_pen_paper_scope_lock_name( $campaign_id ), 0 ) ) {
				$changed = true;
				update_post_meta( $campaign_id, '_pspp_scene_selection', array(
					'revision' => $selection['revision'] + 1, 'scene_id' => 0, 'name' => 'Rundeneinleitung',
				) );
			}
			return $query;
		};
		add_filter( 'query', $change_selection );
		try { $response = $call( $campaign_id, $input ); }
		finally {
			remove_filter( 'query', $change_selection );
			if ( $changed ) { update_post_meta( $campaign_id, '_pspp_scene_selection', $selection ); }
		}
		$check( $changed, 'The map selection race was not exercised.' );
		return $response;
	};
	$before_stale_ping = $record_ids();
	$stale_ping = $with_stale_selection( array_merge( $base, array( 'operation' => 'ping' ) ) );
	$check( 409 === $stale_ping->get_status() && 2 === $value() && $before_stale_ping === $record_ids() &&
		null === ps_pen_paper_get_map_ping( $campaign_id ),
		'A ping on an inactive scene changed physics or left a visible ping.' );
	$membership_removed = false;
	$remove_membership = static function ( $query ) use ( &$membership_removed, $campaign_id, $users, $wpdb ) {
		if ( ! $membership_removed && $query === $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', ps_pen_paper_scope_lock_name( $campaign_id ), 0 ) ) {
			$membership_removed = true;
			delete_post_meta( $campaign_id, '_pspp_player', (string) $users['player'] );
		}
		return $query;
	};
	add_filter( 'query', $remove_membership );
	try { $revoked_ping = $call( $campaign_id, array_merge( $base, array( 'operation' => 'ping' ) ) ); }
	finally {
		remove_filter( 'query', $remove_membership );
		if ( $membership_removed ) { add_post_meta( $campaign_id, '_pspp_player', (string) $users['player'] ); }
	}
	$check( $membership_removed && 403 === $revoked_ping->get_status() && 2 === $value() &&
		$before_stale_ping === $record_ids() && null === ps_pen_paper_get_map_ping( $campaign_id ),
		'A ping after membership revocation changed physics or left a visible ping.' );
	$ping = $call( $campaign_id, array_merge( $base, array( 'operation' => 'ping' ) ) );
	$check( 200 === $ping->get_status(), 'Ping failed: ' . wp_json_encode( $ping->get_data() ) );
	$check( 3 === $value(), 'A saved rule did not react to a real map ping (value ' . $value() . ').' );
	$saved_ping = $ok( ps_pen_paper_get_map_ping( $campaign_id ), 'Read committed map ping' );
	$check( is_array( $saved_ping ), 'The committed map ping is missing.' );
	$before_failed_ping = $record_ids();
	$ping_meta_id = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT meta_id FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s", $campaign_id, '_pspp_map_ping'
	) );
	$save_failed = false;
	$fail_ping_save = static function ( $query ) use ( &$save_failed, $ping_meta_id, $wpdb ) {
		if ( ! $save_failed && 0 === strpos( $query, "UPDATE `$wpdb->postmeta` SET `meta_value`" ) &&
			( false !== strpos( $query, "`meta_id` = '$ping_meta_id'" ) || false !== strpos( $query, "`meta_id` = $ping_meta_id" ) ) ) {
			$save_failed = true;
			return "UPDATE `$wpdb->postmeta` SET `pspp_missing_fixture_column`=1 WHERE `meta_id`=$ping_meta_id";
		}
		return $query;
	};
	$suppressed = $wpdb->suppress_errors( true );
	add_filter( 'query', $fail_ping_save );
	try { $save_failure = $call( $campaign_id, array_merge( $base, array( 'operation' => 'ping' ) ) ); }
	finally {
		remove_filter( 'query', $fail_ping_save );
		$wpdb->suppress_errors( $suppressed );
	}
	$check( $save_failed && 200 !== $save_failure->get_status() && 3 === $value() &&
		$before_failed_ping === $record_ids() && $saved_ping === ps_pen_paper_get_map_ping( $campaign_id ),
		'A failed ping write kept physics effects, receipts or a changed ping.' );
	$replacement_ping = $saved_ping; $replacement_ping['id'] = wp_generate_uuid4();
	$host = DB_HOST; $port = null; $socket = null; $ipv6 = false;
	$host_parts = $wpdb->parse_db_host( DB_HOST );
	if ( $host_parts ) { list( $host, $port, $socket, $ipv6 ) = $host_parts; }
	if ( $ipv6 && extension_loaded( 'mysqlnd' ) ) { $host = '[' . $host . ']'; }
	$reader = mysqli_init();
	$check( mysqli_real_connect( $reader, $host, DB_USER, DB_PASSWORD, DB_NAME, $port, $socket ) &&
		mysqli_query( $reader, 'SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED' ), 'Could not open the independent ping reader.' );
	$previous_external_cache = wp_using_ext_object_cache();
	wp_using_ext_object_cache( true );
	try {
		wp_cache_set( $campaign_id, array( '_pspp_map_ping' => array( 'outdated cache' ) ), 'post_meta' );
		$check( $saved_ping === ps_pen_paper_get_map_ping( $campaign_id ), 'The map ping used stale persistent metadata cache.' );
		wp_cache_delete( $campaign_id, 'post_meta' );
		$failed_ping = ps_pen_paper_apply_table_event( $campaign, 'map_ping', array(),
			static function () use ( $campaign_id, $replacement_ping, $saved_ping, $reader, $wpdb, $check ) {
				$written = ps_pen_paper_write_map_ping_locked( $campaign_id, $replacement_ping );
				if ( is_wp_error( $written ) ) { return $written; }
				$query = mysqli_prepare( $reader, "SELECT meta_value FROM $wpdb->postmeta WHERE post_id=? AND meta_key=?" );
				$key = '_pspp_map_ping';
				$check( $query && mysqli_stmt_bind_param( $query, 'is', $campaign_id, $key ) && mysqli_stmt_execute( $query ) &&
					mysqli_stmt_bind_result( $query, $value ) && mysqli_stmt_fetch( $query ) &&
					$saved_ping === maybe_unserialize( $value ), 'Another connection observed an uncommitted ping.' );
				mysqli_stmt_close( $query );
				return new WP_Error( 'fixture_failure', 'Force rollback after writing the ping.' );
			}, 0, 0, true );
	} finally {
		wp_using_ext_object_cache( $previous_external_cache );
		wp_cache_delete( $campaign_id, 'post_meta' );
		mysqli_close( $reader );
	}
	$check( is_wp_error( $failed_ping ) && 'fixture_failure' === $failed_ping->get_error_code() &&
		3 === $value() && $before_failed_ping === $record_ids() && $saved_ping === ps_pen_paper_get_map_ping( $campaign_id ),
		'A rolled-back physics event exposed its new ping or kept a partial effect.' );
	$expired_ping = $saved_ping; $expired_ping['created'] = time() - 16;
	$ok( ps_pen_paper_atomic_event( $campaign_id, static function () use ( $campaign_id, $expired_ping ) {
		return ps_pen_paper_write_map_ping_locked( $campaign_id, $expired_ping );
	} ), 'Write expired ping fixture' );
	$check( null === ps_pen_paper_get_map_ping( $campaign_id ) &&
		array() === $wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM $wpdb->postmeta WHERE post_id=%d AND meta_key=%s", $campaign_id, '_pspp_map_ping' ) ),
		'An expired ping remained visible or was not cleaned up.' );

	wp_set_current_user( $users['gm'] );
	$without_actor_marker = $call( $campaign_id, array_merge( $base, array( 'operation' => 'marker_add', 'label' => 'Gruppe Nord', 'color' => '#5aa9e6', 'size' => 10 ) ) );
	$check( 200 !== $without_actor_marker->get_status() && 3 === $value(),
		'A GM marker changed another participant without selecting their character.' );
	$gm_character_id = $ok( ps_pen_paper_save_character( $campaign_id, 0, $users['gm'], array( 'name' => 'Leitungsfigur', 'values' => array( $field => '2' ) ), '0', '1' ), 'Create GM character' );
	if ( ps_pen_paper_character_state( $campaign, get_post( $gm_character_id ) )['pending'] ?? null ) {
		$ok( ps_pen_paper_review_character( $campaign_id, $gm_character_id, 'approve', '1' ), 'Approve GM character' );
	}
	$before_stale_marker = $record_ids();
	$stale_marker = $with_stale_selection( array_merge( $base, array( 'operation' => 'marker_add', 'label' => 'Gruppe Nord', 'color' => '#5aa9e6', 'size' => 10 ) ) );
	$check( 409 === $stale_marker->get_status() && 2 === ps_pen_paper_raw_character_state( $gm_character_id )['active']['values'][ $field ] &&
		$before_stale_marker === $record_ids() && array() === ps_pen_paper_get_scene( $campaign, $scene_id )['published']['markers'],
		'A marker on an inactive scene changed physics or the scene.' );
	$marker = $call( $campaign_id, array_merge( $base, array( 'operation' => 'marker_add', 'label' => 'Gruppe Nord', 'color' => '#5aa9e6', 'size' => 10 ) ) );
	$check( 200 === $marker->get_status(), 'Marker failed: ' . wp_json_encode( $marker->get_data() ) );
	$check( 3 === $value() && 7 === ps_pen_paper_raw_character_state( $gm_character_id )['active']['values'][ $field ],
		'A group marker changed the wrong character or ignored its actor.' );

	$npc_id = $ok( ps_pen_paper_save_npc( $campaign, 0, array( 'kind' => 'enemy', 'name' => 'Verborgene Wache',
		'description' => '', 'secret' => 'GEHEIME WACHE', 'properties' => '', 'values' => 'Kraft | 9',
		'scene_id' => '0', 'tags' => '' ), '0', $path ), 'Create NPC figure' );
	$base['revision'] = $marker->get_data()['scene']['revision'];
	$character_add = array_merge( $base, array( 'operation' => 'figure_add', 'entity_id' => $character_id, 'visible' => true, 'x' => 2000, 'y' => 3000 ) );
	$placed = $call( $campaign_id, $character_add );
	$check( 200 === $placed->get_status(), 'Placing character failed: ' . wp_json_encode( $placed->get_data() ) );
	$character_token = $placed->get_data()['scene']['tokens'][0];
	$base['revision'] = $placed->get_data()['scene']['revision'];
	$duplicate = $call( $campaign_id, array_merge( $character_add, array( 'revision' => $base['revision'] ) ) );
	$check( 409 === $duplicate->get_status(), 'The same character was placed twice.' );
	$npc_add = array_merge( $base, array( 'operation' => 'figure_add', 'entity_id' => $npc_id, 'visible' => false, 'x' => 7000, 'y' => 8000 ) );
	$placed_npc = $call( $campaign_id, $npc_add );
	$check( 200 === $placed_npc->get_status(), 'Placing hidden NPC failed: ' . wp_json_encode( $placed_npc->get_data() ) );
	$npc_token = $placed_npc->get_data()['scene']['tokens'][1];
	$catalogue_queries = 0;
	$observe_catalogue_queries = static function ( $query ) use ( &$catalogue_queries ) {
		if ( in_array( $query->get( 'post_type' ), array( 'pspp_npc', 'pspp_item', 'pspp_character' ), true ) ) { $catalogue_queries++; }
	};
	add_action( 'pre_get_posts', $observe_catalogue_queries );
	try {
		$gm_image = $image_call( $campaign_id, $npc_token['id'], $npc_token['image_key'], 'lead' );
	} finally { remove_action( 'pre_get_posts', $observe_catalogue_queries ); }
	$check( 0 === $catalogue_queries, 'Loading one NPC image queried a placement catalogue or an unrelated character.' );
	$check( ! empty( $npc_token['image_key'] ) &&
		200 === $gm_image->get_status(),
		'The hidden NPC image was unavailable to the game master.' );
	$background_request = new WP_REST_Request( 'GET', '/ps-pen-paper/v1/campaigns/' . $campaign_id .
		'/maps/' . $scene_id . '/images/' . ps_pen_paper_get_scene( $campaign, $scene_id )['published']['asset_id'] );
	$background_request->set_header( 'X-PSPP-View', 'lead' );
	$catalogue_queries = 0;
	add_action( 'pre_get_posts', $observe_catalogue_queries );
	try { $background_image = rest_do_request( $background_request ); }
	finally { remove_action( 'pre_get_posts', $observe_catalogue_queries ); }
	$check( 200 === $background_image->get_status() && 0 === $catalogue_queries,
		'Loading a map background failed or queried the placement catalogue or an unrelated character.' );
	$base['revision'] = $placed_npc->get_data()['scene']['revision'];
	$context = $ok( ps_pen_paper_physics_context_snapshot( $campaign, array( 'actor' => $character_id, 'target' => $npc_id ),
		array( 'actor:map:x', 'target:map:x' ), array( 'actor' => '', 'target' => '' ) ), 'Bind actual figures to map physics' );
	$facts = $ok( ps_pen_paper_physics_context_facts( $context ), 'Read figure positions' );
	$check( 2000 === $facts['actor:map:x'] && 7000 === $facts['target:map:x'] &&
		$character_token['id'] === $context['tokens']['actor'] && $npc_token['id'] === $context['tokens']['target'] &&
		! isset( $context['map']['tokens'][1]['entity_id'] ), 'Physics did not resolve actual figure positions or froze a live entity reference.' );
	$npc_rule = array( 'version' => 2, 'name' => 'NPC map context', 'description' => 'Reads the acting figure position.',
		'steps' => array(
			array( 'type' => 'global', 'enabled' => true, 'trigger' => 'a10a0001-0000-4000-8000-000000000003', 'priority' => 'before' ),
			array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:map:x' ) ),
		) );
	$ok( ps_pen_paper_save_universe_physics_program( $world_id, '', $npc_rule, $revision() ), 'Save map-aware NPC rule' );
	$reaction_input = array(
		'npc' => $npc_id . ':1:0', 'expression' => '', 'threshold' => '0', 'when' => 'decision',
		'success_text' => 'Reagiert', 'failure_text' => '', 'confirmation' => 'confirmed',
	);
	$adventure_id = $ok( ps_pen_paper_save_adventure( $campaign, 0, 'Map-aware NPC adventure', (string) $scene_id, '0' ), 'Create NPC adventure' );
	$edge_input = array( 'from_scene' => (string) $scene_id, 'choice' => 'Meet the guard', 'expression' => '', 'attribute' => '',
		'threshold' => '0', 'success_scene' => '0', 'failure_scene' => '0', 'reaction' => $reaction_input );
	$ok( ps_pen_paper_save_adventure_edge( $campaign, $adventure_id, $edge_input, '1' ), 'Save NPC adventure decision' );
	$ok( ps_pen_paper_publish_adventure( $campaign, $adventure_id, '2', 'confirmed' ), 'Publish NPC adventure' );
	$adventure_publication = ps_pen_paper_get_adventure( $campaign, $adventure_id )['published'];
	$edge_id = $adventure_publication['edges'][0]['id'];
	$npc_asset = get_post_meta( $npc_id, '_pspp_npc', true )['npc']['asset_id'];
	$check( $npc_asset > 0 && $npc_asset === $adventure_publication['scenes'][ $scene_id ]['tokens'][1]['adventure_image']['asset_id'] &&
		in_array( $npc_asset, ps_pen_paper_export_asset_ids( $adventure_publication ), true ),
		'The adventure did not freeze and export the NPC image reference.' );
	$legacy_publication = $adventure_publication;
	unset( $legacy_publication['scenes'][ $scene_id ]['tokens'][1]['adventure_image'] );
	$check( ps_pen_paper_valid_adventure_publication( $legacy_publication ), 'An older adventure without NPC images was rejected.' );
	$group_id = $ok( ps_pen_paper_write_adventure_group( $campaign, 0, '0', 'create',
		array( 'title' => 'Map-aware NPC group', 'rule' => 'any', 'adventure_id' => $adventure_id, 'adventure_revision' => '3' ) ), 'Create NPC group' );
	wp_set_current_user( $users['player'] );
	$run_id = $ok( ps_pen_paper_start_adventure_run( $campaign, $adventure_id, $character_id, '3',
		(string) ps_pen_paper_raw_character_state( $character_id )['revision'] ), 'Start NPC adventure' );
	$run_before_image = get_post_meta( $run_id, '_pspp_adventure_run', true );
	$check( 403 === $adventure_image_call( $campaign_id, 'run', $run_id, $scene_id, $npc_token['id'] )->get_status(),
		'A hidden NPC image was released in a solo adventure.' );
	$visible_run = $run_before_image; $visible_run['snapshot']['scenes'][ $scene_id ]['tokens'][1]['visible'] = true;
	$npc_before_image = get_post_meta( $npc_id, '_pspp_npc', true );
	$npc_changed = $npc_before_image; $npc_changed['npc']['asset_id'] = 0;
	$check( update_post_meta( $run_id, '_pspp_adventure_run', $visible_run ) &&
		update_post_meta( $npc_id, '_pspp_npc', $npc_changed ), 'Could not prepare image snapshot test.' );
	try {
		$run_image = $adventure_image_call( $campaign_id, 'run', $run_id, $scene_id, $npc_token['id'] );
		$check( 200 === $run_image->get_status() && 0 === strpos( $run_image->get_data()['image'], 'data:image/png;base64,' ),
			'A solo adventure used the changed live NPC instead of its frozen image.' );
		$check( 403 === $adventure_image_call( $campaign_id, 'run', $run_id, $scene_id, $npc_token['id'], 'objects' )->get_status(),
			'The legacy object image route accepted an NPC.' );
		ob_start(); ps_pen_paper_render_adventure_scene_image( $campaign, $visible_run['snapshot']['scenes'][ $scene_id ], null,
			array( 'kind' => 'run', 'record' => $run_id, 'scene' => $scene_id, 'view' => 'overview' ) ); $npc_map_html = ob_get_clean();
		$check( 1 === substr_count( $npc_map_html, '<img class="pspp-adventure-token-image" alt="" hidden data-adventure-image="' ),
			'The NPC image was missing or embedded in the adventure page.' );
	} finally {
		update_post_meta( $npc_id, '_pspp_npc', $npc_before_image );
		update_post_meta( $run_id, '_pspp_adventure_run', $run_before_image );
	}
	$ok( ps_pen_paper_advance_adventure_run( $campaign, $run_id, $edge_id, '1' ), 'Advance map-aware NPC adventure' );
	$run = get_post_meta( $run_id, '_pspp_adventure_run', true );
	$reaction_physics = $run['history'][0]['reaction']['physics'];
	$check( ps_pen_paper_valid_adventure_run( $run ) && 14 === $reaction_physics['version'] &&
		2000 === $reaction_physics['sequence']['global_runs'][0]['result']['value'],
		'A valid map-aware NPC physics receipt did not replay in the solo adventure.' );
	$tampered_run = $run; $tampered_run['history'][0]['reaction']['physics']['sequence']['event']['reaction_total']++;
	$check( ! ps_pen_paper_valid_adventure_run( $tampered_run ), 'A map-aware NPC receipt accepted a changed reaction total.' );
	$tampered_run = $run; unset( $tampered_run['history'][0]['reaction']['physics']['runtime_context']['map_ref'] );
	$check( ! ps_pen_paper_valid_adventure_run( $tampered_run ), 'A map-aware NPC receipt accepted a missing map reference.' );
	$tampered_run = $run; $tampered_run['history'][0]['reaction']['physics']['runtime_context']['map']['tokens'][0]['x']++;
	$check( ! ps_pen_paper_valid_adventure_run( $tampered_run ), 'A map-aware NPC receipt accepted a changed position.' );
	$group_action = static function ( $operation, $input = array() ) use ( $campaign, $group_id ) {
		$group = get_post_meta( $group_id, '_pspp_adventure_group', true );
		return ps_pen_paper_write_adventure_group( $campaign, $group_id, (string) $group['revision'], $operation, $input );
	};
	$ok( $group_action( 'join', array( 'character_id' => $character_id ) ), 'Join NPC group' );
	$group_before_image = get_post_meta( $group_id, '_pspp_adventure_group', true );
	$check( 403 === $adventure_image_call( $campaign_id, 'group', $group_id, $scene_id, $npc_token['id'] )->get_status(),
		'A hidden NPC image was released in a group adventure.' );
	$visible_group = $group_before_image; $visible_group['snapshot']['scenes'][ $scene_id ]['tokens'][1]['visible'] = true;
	$check( update_post_meta( $group_id, '_pspp_adventure_group', $visible_group ), 'Could not prepare group image test.' );
	try {
		$check( 200 === $adventure_image_call( $campaign_id, 'group', $group_id, $scene_id, $npc_token['id'] )->get_status(),
			'A group member could not load the frozen visible NPC image.' );
	} finally { update_post_meta( $group_id, '_pspp_adventure_group', $group_before_image ); }
	$ok( $group_action( 'propose', array( 'character_id' => $character_id, 'edge_id' => $edge_id ) ), 'Propose NPC group decision' );
	$ok( $group_action( 'execute' ), 'Execute map-aware NPC group decision' );
	$group = get_post_meta( $group_id, '_pspp_adventure_group', true );
	$group_physics = $group['history'][0]['decision']['reaction']['physics'];
	$check( ps_pen_paper_valid_adventure_group( $group ) && 14 === $group_physics['version'] &&
		2000 === $group_physics['sequence']['global_runs'][0]['result']['value'],
		'A valid map-aware NPC physics receipt did not replay in the group adventure.' );
	$player_scene = $ok( ps_pen_paper_map_state( $campaign ), 'Read player map' )['scene'];
	$check( 1 === count( $player_scene['tokens'] ) && false === strpos( wp_json_encode( $player_scene ), 'Verborgene Wache' ) &&
		! isset( $player_scene['placement_options'] ), 'A hidden NPC or private figure catalog leaked to players.' );
	$check( 403 === $image_call( $campaign_id, $npc_token['id'], $npc_token['image_key'] )->get_status(),
		'A hidden NPC image was exposed to a player.' );
	$check( ! isset( $player_scene['tokens'][0]['image_key'] ), 'An unreleased portrait was exposed.' );
	wp_set_current_user( $users['gm'] );
	$ok( ps_pen_paper_save_portrait( $campaign, $character_id, '0', 'upload', $path ), 'Upload portrait' );
	wp_set_current_user( $users['player'] );
	$portrait_view = array( 'x' => 50, 'y' => 50, 'fit' => 'cover' );
	$portrait_revision = (string) ps_pen_paper_portrait_state( $character_id )['revision'];
	$ok( ps_pen_paper_save_portrait( $campaign, $character_id, $portrait_revision, 'presentation', array( 'view' => $portrait_view, 'share' => true ) ), 'Share portrait' );
	$shared_scene = $ok( ps_pen_paper_map_state( $campaign ), 'Read shared portrait' )['scene'];
	$portrait_key = $shared_scene['tokens'][0]['image_key'] ?? '';
	$check( '' !== $portrait_key && 200 === $image_call( $campaign_id, $character_token['id'], $portrait_key )->get_status(),
		'The shared portrait was unavailable on the map.' );
	$finished_run = get_post_meta( $run_id, '_pspp_adventure_run', true );
	$finished_group = get_post_meta( $group_id, '_pspp_adventure_group', true );
	$check( update_post_meta( $run_id, '_pspp_adventure_run', $run_before_image ) &&
		update_post_meta( $group_id, '_pspp_adventure_group', $group_before_image ), 'Restore active adventure fixtures for portrait test.' );
	try {
		$round_template = array( 'scene' => array( 'tokens' => array(
			array( 'type' => 'player', 'owner_id' => $users['player'] ),
			array( 'type' => 'player', 'owner_id' => $users['player'], 'entity_id' => $character_id ),
			array( 'type' => 'player', 'owner_id' => 0 ),
			array( 'type' => 'npc', 'owner_id' => 0 ),
		) ) );
		ps_pen_paper_round_clear_player_tokens( $round_template );
		$check( 2 === count( $round_template['scene']['tokens'] ) &&
			'player' === $round_template['scene']['tokens'][0]['type'] && 'npc' === $round_template['scene']['tokens'][1]['type'],
			'Round copying lost an owner-bound placeholder or retained a specific player figure.' );
		$import_scene = array( 'tokens' => array( array( 'type' => 'player', 'owner_id' => $users['player'] ) ) );
		$import_archive = array( 'references' => array(), 'warnings' => array() );
		$check( true === ps_pen_paper_prepare_import_remap_scene_snapshot( $import_scene, $campaign_id, array(), array(),
			array( 'users' => array( $users['player'] => $users['gm'] ) ), $import_archive ) &&
			$users['gm'] === $import_scene['tokens'][0]['owner_id'], 'An adventure marker owner was not mapped during import.' );
		foreach ( array( 'run' => $run_id, 'group' => $group_id ) as $kind => $record ) {
			$portrait_image = $adventure_image_call( $campaign_id, $kind, $record, $scene_id, $character_token['id'], 'tokens', $portrait_key );
			$check( 200 === $portrait_image->get_status() && 0 === strpos( $portrait_image->get_data()['image'], 'data:image/png;base64,' ),
				'A shared participant portrait was unavailable in the adventure.' );
			$check( 403 === $adventure_image_call( $campaign_id, $kind, $record, $scene_id, $character_token['id'], 'tokens', 'wrong-key' )->get_status() &&
				403 === $adventure_image_call( $campaign_id, $kind, $record, $scene_id, $character_token['id'], 'objects', $portrait_key )->get_status(),
				'An adventure portrait accepted a stale key or the object route.' );
		}
		foreach ( array( 'run' => $run_id, 'group' => $group_id ) as $kind => $record ) {
			$key = 'run' === $kind ? '_pspp_adventure_run' : '_pspp_adventure_group';
			$original = 'run' === $kind ? $run_before_image : $group_before_image;
			$unbound = $original;
			unset( $unbound['snapshot']['scenes'][ $scene_id ]['tokens'][0]['entity_id'] );
			$check( update_post_meta( $record, $key, $unbound ) &&
				200 === $adventure_image_call( $campaign_id, $kind, $record, $scene_id, $character_token['id'], 'tokens', $portrait_key )->get_status(),
				'An unambiguous owner-bound adventure marker did not resolve its participant portrait.' );
			ob_start();
			ps_pen_paper_render_adventure_scene_image( $campaign, $unbound['snapshot']['scenes'][ $scene_id ], null,
				array( 'kind' => $kind, 'record' => $record, 'scene' => $scene_id, 'state' => $unbound, 'view' => 'overview' ) );
			$unbound_html = ob_get_clean();
			$check( false !== strpos( $unbound_html, 'data-adventure-portrait-key="' . $portrait_key . '"' ) &&
				$unbound === get_post_meta( $record, $key, true ), 'Automatic portrait resolution changed the snapshot or did not render.' );
			$ambiguous = $unbound;
			$duplicate = $ambiguous['snapshot']['scenes'][ $scene_id ]['tokens'][0];
			$duplicate['id'] = wp_generate_uuid4();
			$ambiguous['snapshot']['scenes'][ $scene_id ]['tokens'][] = $duplicate;
			$check( update_post_meta( $record, $key, $ambiguous ) &&
				403 === $adventure_image_call( $campaign_id, $kind, $record, $scene_id, $character_token['id'], 'tokens', $portrait_key )->get_status(),
				'An ambiguous owner-bound marker received a portrait.' );
			$check( update_post_meta( $record, $key, $original ), 'Restore portrait adventure fixture.' );
		}
		$inactive_group = $group_before_image;
		$inactive_group['participants'][0]['active'] = false;
		$check( update_post_meta( $group_id, '_pspp_adventure_group', $inactive_group ) &&
			403 === $adventure_image_call( $campaign_id, 'group', $group_id, $scene_id, $character_token['id'], 'tokens', $portrait_key )->get_status(),
			'An inactive participant retained an adventure portrait.' );
		$check( update_post_meta( $group_id, '_pspp_adventure_group', $group_before_image ), 'Restore active group participant.' );
		$hidden_run = $run_before_image;
		$hidden_run['snapshot']['scenes'][ $scene_id ]['tokens'][0]['visible'] = false;
		$check( update_post_meta( $run_id, '_pspp_adventure_run', $hidden_run ) &&
			403 === $adventure_image_call( $campaign_id, 'run', $run_id, $scene_id, $character_token['id'], 'tokens', $portrait_key )->get_status(),
			'A hidden character portrait was exposed in an adventure.' );
		$check( update_post_meta( $run_id, '_pspp_adventure_run', $run_before_image ), 'Restore visible adventure character.' );
		$wrong_run = $run_before_image; $wrong_run['character_id']++;
		$check( update_post_meta( $run_id, '_pspp_adventure_run', $wrong_run ) &&
			403 === $adventure_image_call( $campaign_id, 'run', $run_id, $scene_id, $character_token['id'], 'tokens', $portrait_key )->get_status(),
			'An unrelated character was matched to a solo portrait.' );
		$check( update_post_meta( $run_id, '_pspp_adventure_run', $run_before_image ), 'Restore adventure character association.' );
		ob_start();
		ps_pen_paper_render_adventure_scene_image( $campaign, $run_before_image['snapshot']['scenes'][ $scene_id ], null,
			array( 'kind' => 'run', 'record' => $run_id, 'scene' => $scene_id, 'state' => $run_before_image, 'view' => 'overview' ) );
		$portrait_html = ob_get_clean();
		$check( false !== strpos( $portrait_html, 'data-adventure-image=' ) &&
			false !== strpos( $portrait_html, 'data-adventure-portrait-owner="' . $users['player'] . '"' ) &&
			false !== strpos( $portrait_html, 'data-adventure-portrait-key="' . $portrait_key . '"' ),
			'The adventure map did not render a protected portrait URL.' );
		$portrait_revision = (string) ps_pen_paper_portrait_state( $character_id )['revision'];
		$ok( ps_pen_paper_save_portrait( $campaign, $character_id, $portrait_revision, 'presentation', array( 'view' => $portrait_view, 'share' => false ) ), 'Revoke portrait' );
		foreach ( array( 'run' => $run_id, 'group' => $group_id ) as $kind => $record ) {
			$check( 403 === $adventure_image_call( $campaign_id, $kind, $record, $scene_id, $character_token['id'], 'tokens', $portrait_key )->get_status(),
				'A revoked adventure portrait remained accessible.' );
		}
		ob_start();
		ps_pen_paper_render_adventure_scene_image( $campaign, $run_before_image['snapshot']['scenes'][ $scene_id ], null,
			array( 'kind' => 'run', 'record' => $run_id, 'scene' => $scene_id, 'state' => $run_before_image, 'view' => 'overview' ) );
		$revoked_html = ob_get_clean();
		$check( false === strpos( $revoked_html, $portrait_key ), 'A revoked portrait URL remained in the adventure map.' );
	} finally {
		update_post_meta( $run_id, '_pspp_adventure_run', $finished_run );
		update_post_meta( $group_id, '_pspp_adventure_group', $finished_group );
	}
	$revoked_scene = $ok( ps_pen_paper_map_state( $campaign ), 'Read revoked portrait' )['scene'];
	$check( ! isset( $revoked_scene['tokens'][0]['image_key'] ) &&
		403 === $image_call( $campaign_id, $character_token['id'], $portrait_key )->get_status(),
		'The revoked portrait remained available on the map.' );
	$forbidden = $call( $campaign_id, array_merge( $base, array( 'operation' => 'figure_visibility', 'token_id' => $npc_token['id'], 'visible' => true ) ) );
	$check( 403 === $forbidden->get_status(), 'A player revealed a hidden figure.' );
	$moved_character = $call( $campaign_id, array_merge( $base, array( 'operation' => 'move', 'token_id' => $character_token['id'], 'x' => 4000, 'y' => 5000 ) ) );
	$check( 200 === $moved_character->get_status(), 'A player could not move their actual character.' );
	$base['revision'] = $moved_character->get_data()['scene']['revision'];
	$check( 4000 === ps_pen_paper_get_scene( $campaign, $scene_id )['draft']['tokens'][0]['x'],
		'The character position would be lost on the next publication.' );
	wp_set_current_user( $users['gm'] );
	$revealed = $call( $campaign_id, array_merge( $base, array( 'operation' => 'figure_visibility', 'token_id' => $npc_token['id'], 'visible' => true ) ) );
	$check( 200 === $revealed->get_status(), 'Revealing the NPC failed.' );
	wp_set_current_user( $users['player'] );
	$npc_image = $image_call( $campaign_id, $npc_token['id'], $npc_token['image_key'] );
	$check( 200 === $npc_image->get_status() && 0 === strpos( $npc_image->get_data()['image'], 'data:image/png;base64,' ) &&
		403 === $image_call( $campaign_id, $npc_token['id'], 'wrong-key' )->get_status(),
		'A revealed NPC image could not be loaded or accepted a stale key.' );
	wp_set_current_user( $users['gm'] );
	$base['revision'] = $revealed->get_data()['scene']['revision'];
	$scene_after = ps_pen_paper_get_scene( $campaign, $scene_id );
	$check( true === $scene_after['draft']['tokens'][1]['visible'] && true === $scene_after['published']['tokens'][1]['visible'],
		'The reveal would be lost on the next publication.' );
	$edit = $input;
	foreach ( $scene_after['draft']['tokens'] as $token ) {
		$edit['tokens'][] = array( 'id' => $token['id'], 'name' => $token['name'], 'type' => $token['type'],
			'owner_id' => (string) $token['owner_id'], 'color' => $token['color'],
			'x' => (string) ( $token['x'] / 100 ), 'y' => (string) ( $token['y'] / 100 ) );
	}
	$ok( ps_pen_paper_save_scene( $campaign, $scene_id, $edit, (string) $scene_after['revision'] ), 'Edit scene without losing figure bindings' );
	$scene_after = ps_pen_paper_get_scene( $campaign, $scene_id );
	$base['revision'] = $scene_after['revision'];
	$check( $character_id === $scene_after['draft']['tokens'][0]['entity_id'] &&
		$npc_id === $scene_after['draft']['tokens'][1]['entity_id'], 'Saving the scene disconnected the placed figures.' );
	$scene_snapshot = array( 'asset_id' => 0, 'tokens' => $scene_after['published']['tokens'] );
	$records = array(
		$character_id => array( 'id' => $character_id, 'type' => 'pspp_character', 'parent_id' => $campaign_id, 'status' => 'private' ),
		$npc_id => array( 'id' => $npc_id, 'type' => 'pspp_npc', 'parent_id' => $campaign_id, 'status' => 'private' ),
		$npc_asset => array( 'id' => $npc_asset, 'type' => 'pspp_asset', 'parent_id' => $campaign_id, 'status' => 'private' ),
	);
	$adventure_scene_copy = $adventure_publication['scenes'][ $scene_id ]; $adventure_scene_copy['asset_id'] = 0;
	$ok( ps_pen_paper_prepare_import_remap_scene_snapshot( $adventure_scene_copy, $campaign_id, $records,
		array( $character_id => 90001, $npc_id => 90002, $npc_asset => 90003 ) ), 'Remap frozen NPC image' );
	$check( 90002 === $adventure_scene_copy['tokens'][1]['entity_id'] &&
		90003 === $adventure_scene_copy['tokens'][1]['adventure_image']['asset_id'], 'Imported adventure image still points to the source campaign.' );
	$ok( ps_pen_paper_prepare_import_remap_scene_snapshot( $scene_snapshot, $campaign_id, $records,
		array( $character_id => 90001, $npc_id => 90002 ) ), 'Remap scene figure identities' );
	$check( 90001 === $scene_snapshot['tokens'][0]['entity_id'] && 90002 === $scene_snapshot['tokens'][1]['entity_id'],
		'Imported figure identities still point to the source campaign.' );
	$scene_copy = $scene_after;
	$scene_copy['draft']['asset_id'] = 0; $scene_copy['published']['asset_id'] = 0;
	$records[ $campaign_id ] = array( 'id' => $campaign_id, 'type' => 'pspp_campaign', 'parent_id' => 0, 'status' => 'private' );
	$parsed = array( 'records' => $records );
	$scene_record = array( 'id' => $scene_id, 'type' => 'pspp_scene', 'parent_id' => $campaign_id );
	$archive = array( 'references' => array(), 'warnings' => array() );
	$ok( ps_pen_paper_prepare_import_remap_value( '_pspp_scene', $scene_copy, $scene_record, $parsed,
		array( 'universe_mode' => 'copy', 'users' => array( $users['player'] => 12345 ) ),
		array( $character_id => 90001, $npc_id => 90002 ), $archive ), 'Remap imported scene and owners' );
	$check( 90001 === $scene_copy['draft']['tokens'][0]['entity_id'] && 90002 === $scene_copy['published']['tokens'][1]['entity_id'] &&
		12345 === $scene_copy['published']['tokens'][0]['owner_id'], 'Scene import failed to remap the figure or its owner.' );
	$removed = $call( $campaign_id, array_merge( $base, array( 'operation' => 'figure_remove', 'token_id' => $npc_token['id'] ) ) );
	$check( 200 === $removed->get_status() && 1 === count( ps_pen_paper_get_scene( $campaign, $scene_id )['draft']['tokens'] ),
		'Removing a figure did not persist in the scene and draft.' );

	$ok( ps_pen_paper_save_equipment_schema( $campaign, array( 'slots' => '', 'rarities' => 'normal | Normal | #abcdef' ), '0' ), 'Create object catalogue' );
	$item_input = array( 'name' => 'Kiste', 'description' => '', 'kind' => 'supply', 'rarity' => 'normal',
		'binding' => 'tradeable', 'properties' => 'Zustand | 7', 'slots' => 'inside | Innen | *', 'bonuses' => array() );
	$container_id = $ok( ps_pen_paper_save_item( $campaign, 0, $item_input, '0', $path ), 'Create container template' );
	$item_input['name'] = 'Geheimer Inhalt'; $item_input['slots'] = '';
	$content_id = $ok( ps_pen_paper_save_item( $campaign, 0, $item_input, '0' ), 'Create content template' );
	$base['revision'] = $removed->get_data()['scene']['revision'];
	$object_response = $call( $campaign_id, array_merge( $base, array( 'operation' => 'figure_add', 'entity_id' => $container_id, 'visible' => true ) ) );
	$check( 200 === $object_response->get_status(), 'Place actual object: ' . wp_json_encode( $object_response->get_data() ) );
	$object_tokens = $object_response->get_data()['scene']['tokens']; $object = end( $object_tokens ); $object_id = $object['id'];
	$check( isset( $object['object']['items'][ $object_id ] ) && $container_id === $object['object']['items'][ $object_id ]['source_id'],
		'The map object was not a concrete item instance.' );
	wp_set_current_user( $users['player'] );
	$object_view = ps_pen_paper_map_state( $campaign )['scene']['tokens'];
	$object_public = end( $object_view );
	$check( ! empty( $object_public['image_key'] ) && ! isset( $object_public['object'] ) &&
		200 === $image_call( $campaign_id, $object_id, $object_public['image_key'] )->get_status(),
		'Visible object image failed or exposed its private inventory.' );
	wp_set_current_user( $users['gm'] );
	$base['revision'] = $object_response->get_data()['scene']['revision'];
	$contents = $call( $campaign_id, array_merge( $base, array( 'operation' => 'object_content_add', 'token_id' => $object_id,
		'instance_id' => $object_id, 'item_id' => $content_id, 'slot' => 'inside' ) ) );
	$check( 200 === $contents->get_status(), 'Insert actual content: ' . wp_json_encode( $contents->get_data() ) );
	$object_tokens = $contents->get_data()['scene']['tokens']; $object = end( $object_tokens );
	$content_instance = array_key_first( $object['object']['placements'] );
	$check( $object_id === $object['object']['placements'][ $content_instance ]['container'] &&
		$content_id === $object['object']['items'][ $content_instance ]['source_id'], 'Container did not preserve its actual content.' );
	$map_snapshot = ps_pen_paper_get_scene( $campaign, $scene_id )['published'];
	$hidden = $object; $hidden['id'] = wp_generate_uuid4(); $hidden['name'] = 'VERBORGENE_TESTFIGUR'; $hidden['visible'] = false;
	$map_snapshot['tokens'][] = $hidden;
	$actions = array( 'page_id' => 0, 'group_id' => 0, 'group_revision' => 0, 'run_id' => 42, 'run_revision' => 7, 'character_id' => $character_id );
	ob_start(); ps_pen_paper_render_adventure_scene_image( $campaign, $map_snapshot, $actions ); $solo_map = ob_get_clean();
	$check( false !== strpos( $solo_map, 'class="pspp-adventure-map"' ) &&
		false !== strpos( $solo_map, '<summary>Kiste</summary>' ) &&
		false !== strpos( $solo_map, 'class="pspp-adventure-map-marker"' ) &&
		false !== strpos( $solo_map, 'name="run_id" value="42"' ) &&
		false !== strpos( $solo_map, 'name="run_revision" value="7"' ) &&
		false !== strpos( $solo_map, 'name="token_id" value="' . $object_id . '"' ) &&
		false !== strpos( $solo_map, 'Geheimer Inhalt' ) &&
		false === strpos( $solo_map, 'VERBORGENE_TESTFIGUR' ), 'Solo map did not show visible object actions or leaked a hidden figure.' );
	$render_run = $run; $render_run['status'] = 'active'; $render_run['scene_id'] = $scene_id;
	$render_run['snapshot']['scenes'][ $scene_id ] = $map_snapshot; $render_run['history'] = array();
	wp_set_current_user( $users['player'] );
	$character = get_post( $character_id );
	ob_start(); ps_pen_paper_render_adventure_run( $campaign, $character, 0, $run_id, $render_run,
		ps_pen_paper_character_state( $campaign, $character ), true ); $run_html = ob_get_clean();
	$check( 1 === substr_count( $run_html, 'data-adventure-image="' ) &&
		1 === substr_count( $run_html, '>Kiste</summary>' ) &&
		2 === substr_count( $run_html, 'name="token_id" value="' . $object_id . '"' ) &&
		false === strpos( $run_html, 'VERBORGENE_TESTFIGUR' ), 'Solo table did not place the object action exactly once on the map.' );
	wp_set_current_user( $users['gm'] );
	$actions['group_id'] = 51; $actions['group_revision'] = 8; $actions['run_id'] = 0;
	ob_start(); ps_pen_paper_render_adventure_scene_image( $campaign, $map_snapshot, $actions ); $group_map = ob_get_clean();
	$check( false !== strpos( $group_map, 'name="group_id" value="51"' ) &&
		false !== strpos( $group_map, 'name="group_revision" value="8"' ) &&
		false === strpos( $group_map, 'VERBORGENE_TESTFIGUR' ), 'Group map did not bind object actions to the group revision or leaked a hidden figure.' );
	ob_start(); ps_pen_paper_render_adventure_scene_image( $campaign, $map_snapshot ); $readonly_map = ob_get_clean();
	$check( false === strpos( $readonly_map, '<form' ) && false === strpos( $readonly_map, 'Geheimer Inhalt' ),
		'Read-only adventure map exposed object actions or contents.' );
	$missing_image = $map_snapshot; $missing_image['asset_id'] = PHP_INT_MAX;
	ob_start(); ps_pen_paper_render_adventure_scene_image( $campaign, $missing_image, $actions ); $missing_map = ob_get_clean();
	$check( false !== strpos( $missing_map, 'role="alert"' ) && false !== strpos( $missing_map, '<summary>Kiste</summary>' ),
		'A missing background hid the adventure map or its object actions.' );
	$map_snapshot['mode'] = 'text';
	ob_start(); ps_pen_paper_render_adventure_scene_image( $campaign, $map_snapshot, $actions ); $text_scene = ob_get_clean();
	$check( '' === $text_scene, 'A text-only scene unexpectedly rendered its retained background image or map.' );
	$map_snapshot['asset_id'] = PHP_INT_MAX;
	ob_start(); ps_pen_paper_render_adventure_scene_image( $campaign, $map_snapshot, $actions ); $text_scene = ob_get_clean();
	$check( '' === $text_scene, 'A text-only scene attempted to load an unused background image.' );
	$base['revision'] = $contents->get_data()['scene']['revision'];
	$property = $call( $campaign_id, array_merge( $base, array( 'operation' => 'object_property_set', 'token_id' => $object_id,
		'instance_id' => $object_id, 'property' => 'Zustand', 'value' => '3' ) ) );
	$check( 200 === $property->get_status(), 'Change object state: ' . wp_json_encode( $property->get_data() ) );
	$object_scene = ps_pen_paper_get_scene( $campaign, $scene_id );
	$object_draft = end( $object_scene['draft']['tokens'] ); $object_published = end( $object_scene['published']['tokens'] );
	$check( $object_draft['object'] === $object_published['object'] && '3' === $object_published['object']['items'][ $object_id ]['item']['properties']['Zustand'],
		'Object state or contents were not persisted in both scene versions.' );
	$discard = $input;
	foreach ( $object_scene['draft']['tokens'] as $token ) {
		if ( $token['id'] === $object_id ) { continue; }
		$discard['tokens'][] = array( 'id' => $token['id'], 'name' => $token['name'], 'type' => $token['type'],
			'owner_id' => (string) $token['owner_id'], 'color' => $token['color'],
			'x' => (string) ( $token['x'] / 100 ), 'y' => (string) ( $token['y'] / 100 ) );
	}
	$check( is_wp_error( ps_pen_paper_save_scene( $campaign, $scene_id, $discard, (string) $object_scene['revision'] ) ) &&
		$object_scene === ps_pen_paper_get_scene( $campaign, $scene_id ), 'Scene editing silently deleted an object and its contents.' );
	$object_context = $ok( ps_pen_paper_physics_context_snapshot( $campaign, array( 'actor' => $character_id, 'target' => 0 ),
		array( 'actor:map:x' ), array( 'actor' => '', 'target' => '' ) ), 'Create physics map snapshot' );
	$check( false === strpos( wp_json_encode( $object_context ), 'Geheimer Inhalt' ), 'A physics map snapshot leaked unrelated object contents.' );
	$target_context = $ok( ps_pen_paper_physics_context_snapshot( $campaign, array( 'actor' => $character_id, 'target' => 0 ),
		array( 'target:map:object:present', 'target:map:object:property:Zustand' ),
		array( 'actor' => '', 'target' => $object_id ) ), 'Select a map object as a physics target' );
	$target_facts = $ok( ps_pen_paper_physics_context_facts( $target_context ), 'Read selected object physics facts' );
	$check( true === $target_facts['target:map:object:present'] && 3 === $target_facts['target:map:object:property:Zustand'] &&
		false === strpos( wp_json_encode( $object_context ), 'Geheimer Inhalt' ),
		'Object target facts were unavailable or unselected contents leaked.' );
	$adventure_context = $ok( ps_pen_paper_physics_context_snapshot( $campaign, array( 'actor' => $character_id, 'target' => 0 ),
		array( 'target:map:object:property:Zustand' ), array( 'actor' => '', 'target' => $object_id ), null,
		$object_scene['published'], array( 'run_id' => 1, 'revision' => 1, 'scene_id' => $scene_id, 'token_id' => $object_id ) ),
		'Create physics context for a private adventure map' );
	$adventure_facts = $ok( ps_pen_paper_physics_context_facts( $adventure_context ), 'Read adventure object physics facts' );
	$adventure_plan = $ok( ps_pen_paper_physics_plan_map_object_effects( $campaign, $adventure_context, array(
		array( 'target' => 'target:map:object:property:Zustand', 'before' => 3, 'after' => 6 ),
	) ), 'Plan an adventure-copy object effect' );
	$check( 3 === $adventure_facts['target:map:object:property:Zustand'] &&
		'6' === $adventure_plan['object']['items'][ $object_id ]['item']['properties']['Zustand'] &&
		'3' === end( $object_scene['published']['tokens'] )['object']['items'][ $object_id ]['item']['properties']['Zustand'],
		'An adventure physics effect did not update only its private scene-object copy.' );
	$map_plan = $ok( ps_pen_paper_physics_plan_map_object_effects( $campaign, $target_context, array(
		array( 'target' => 'target:map:object:property:Zustand', 'before' => 3, 'after' => 6 ),
	) ), 'Plan an object property effect' );
	$check( '3' === end( $map_plan['before']['published']['tokens'] )['object']['items'][ $object_id ]['item']['properties']['Zustand'] &&
		'6' === end( $map_plan['after']['published']['tokens'] )['object']['items'][ $object_id ]['item']['properties']['Zustand'],
		'Object physics effect planned the wrong property state.' );
	$map_effect_events = array();
	$ok( ps_pen_paper_write_physics_map_object_locked( $campaign, $map_plan, $map_effect_events ), 'Persist a map object physics effect' );
	$object_scene = ps_pen_paper_get_scene( $campaign, $scene_id );
	$object_draft = end( $object_scene['draft']['tokens'] ); $object_published = end( $object_scene['published']['tokens'] );
	$check( '6' === $object_draft['object']['items'][ $object_id ]['item']['properties']['Zustand'] &&
		$object_draft['object'] === $object_published['object'] && 1 === count( $map_effect_events ),
		'Object physics effect was not persisted in both scene versions.' );
	$base['revision'] = $object_scene['revision'];
	wp_set_current_user( $users['player'] );
	$player_scene = $ok( ps_pen_paper_map_state( $campaign ), 'Read visible object as player' )['scene'];
	$player_object = end( $player_scene['tokens'] );
	$check( false === strpos( wp_json_encode( $player_scene ), 'Geheimer Inhalt' ) &&
		! isset( $player_object['object'] ), 'Private object contents leaked through the player map.' );
	$denied = $call( $campaign_id, array_merge( $base, array( 'operation' => 'object_property_set', 'token_id' => $object_id,
		'instance_id' => $object_id, 'property' => 'Zustand', 'value' => '0' ) ) );
	$check( 403 === $denied->get_status(), 'A player changed object state without authority.' );
	wp_set_current_user( $users['gm'] );
	$bad_inventory = $object_published['object']; unset( $bad_inventory['placements'][ $content_instance ] );
	$check( ! ps_pen_paper_valid_scene_object_inventory( $bad_inventory, $object_id ), 'An unattached item was accepted as container content.' );
	$copy_one = array( 'scenes' => array( $scene_id => $object_scene['published'] ) );
	$copy_two = $copy_one; $copy_ids = array(); $other_ids = array();
	$ok( ps_pen_paper_copy_scene_object_ids( $copy_one, $copy_ids ), 'Create independent object instances for an adventure' );
	$ok( ps_pen_paper_copy_scene_object_ids( $copy_two, $other_ids ), 'Create another independent adventure copy' );
	$one = end( $copy_one['scenes'][ $scene_id ]['tokens'] ); $two = end( $copy_two['scenes'][ $scene_id ]['tokens'] );
	$check( $one['id'] !== $object_id && $one['id'] !== $two['id'] &&
		ps_pen_paper_valid_scene_object_inventory( $one['object'], $one['id'] ) &&
		$one['id'] === reset( $one['object']['placements'] )['container'], 'Adventure copies reused object identities or lost their content.' );
	$group_snapshot = array( 'start_scene' => $scene_id, 'scenes' => array( $scene_id => $object_scene['published'] ) );
	$group_one = $ok( ps_pen_paper_adventure_group_initial( 1, $group_snapshot, 'Gruppe 1', 'any' ), 'Start first group snapshot' );
	$group_two = $ok( ps_pen_paper_adventure_group_initial( 1, $group_snapshot, 'Gruppe 2', 'any' ), 'Start second group snapshot' );
	$group_object_one = end( $group_one['snapshot']['scenes'][ $scene_id ]['tokens'] );
	$group_object_two = end( $group_two['snapshot']['scenes'][ $scene_id ]['tokens'] );
	$check( $group_object_one['id'] !== $object_id && $group_object_one['id'] !== $group_object_two['id'] &&
		ps_pen_paper_valid_scene_object_inventory( $group_object_one['object'], $group_object_one['id'] ),
		'Group runs shared object identities or lost their contents.' );
	$gear_before_transfer = array( 'revision' => 0, 'active' => array( 'items' => array(), 'slots' => array() ), 'pending' => null );
	$check( ps_pen_paper_valid_scene_object_inventory( $object_published['object'], $object_id ) &&
		isset( $object_published['object']['items'][ $content_instance ], $object_published['object']['placements'][ $content_instance ] ),
		'The transfer fixture must be a valid contained item.' );
	$transfer = $ok( ps_pen_paper_transfer_scene_object_item( $object_published['object'], $object_id, $content_instance, $gear_before_transfer ),
		'Transfer a concrete object item into character inventory' );
	$transferred_id = $transfer['id_map'][ $content_instance ];
	$check( ! isset( $transfer['object']['items'][ $content_instance ] ) &&
		$transfer['gear']['revision'] === 1 && isset( $transfer['gear']['active']['items'][ $transferred_id ] ) &&
		$transfer['gear']['active']['items'][ $transferred_id ]['item']['properties'] === $object_published['object']['items'][ $content_instance ]['item']['properties'] &&
		'tradeable' === $transfer['gear']['active']['items'][ $transferred_id ]['item']['binding'] &&
		ps_pen_paper_valid_scene_object_inventory( $transfer['object'], $object_id ),
		'Object transfer did not atomically preserve item state and remove its source copy.' );
	$adventure_snapshot = array( 'scenes' => array( $scene_id => array( 'tokens' => array( $object_published ) ) ) );
	$adventure_plan = $ok( ps_pen_paper_adventure_map_item_transfer_plan( $adventure_snapshot, $scene_id, $object_id,
		$content_instance, $character_id, $gear_before_transfer ), 'Plan an adventure map-object pickup' );
	$check( ps_pen_paper_valid_adventure_map_interactions( array( $adventure_plan['interaction'] ),
		$adventure_plan['snapshot'], array( $character_id ) ) &&
		! ps_pen_paper_valid_adventure_map_interactions( array( $adventure_plan['interaction'] ),
			$adventure_plan['snapshot'], array( $character_id ), array( 999999 ) ) &&
		! ps_pen_paper_valid_adventure_map_interactions( array( $adventure_plan['interaction'] ),
			$adventure_snapshot, array( $character_id ) ),
		'Adventure pickup receipt did not bind the transferred instance to the updated map object.' );
	$object_import = $object_scene['published']; $object_import['asset_id'] = 0;
	$records[ $campaign_id ]['type'] = 'pspp_campaign';
	$object_asset = $object_published['object']['items'][ $object_id ]['item']['asset_id'];
	$records[ $object_asset ] = array( 'id' => $object_asset, 'type' => 'pspp_asset', 'parent_id' => $campaign_id, 'status' => 'private' );
	$object_archive = array( 'references' => array(), 'warnings' => array() );
	$ok( ps_pen_paper_prepare_import_remap_scene_snapshot( $object_import, $campaign_id, $records,
		array( $campaign_id => 90000, $character_id => 90001, $object_asset => 90002 ),
		array( 'universe_mode' => 'copy', 'users' => array( $users['gm'] => $users['gm'], $users['player'] => $users['player'] ) ),
		$object_archive, 'scene' ), 'Remap object instances' );
	$imported_object = end( $object_import['tokens'] );
	$check( 90000 === $imported_object['object']['items'][ $object_id ]['scope_id'] &&
		90000 === $imported_object['object']['items'][ $content_instance ]['scope_id'] &&
		90002 === $imported_object['object']['items'][ $object_id ]['item']['asset_id'], 'Object import retained the source scope or image.' );
	$content_delete = array_merge( $base, array( 'operation' => 'object_content_delete', 'token_id' => $object_id, 'instance_id' => $content_instance ) );
	$unconfirmed_content = $call( $campaign_id, $content_delete );
	$check( 409 === $unconfirmed_content->get_status() && $object_scene === ps_pen_paper_get_scene( $campaign, $scene_id ),
		'Container content was deleted without confirmation.' );
	$confirmed_content = $call( $campaign_id, array_merge( $content_delete, array( 'confirm_delete' => true ) ) );
	$check( 200 === $confirmed_content->get_status(), 'Confirmed content deletion failed.' );
	$base['revision'] = $confirmed_content->get_data()['scene']['revision'];
	$after_content_delete = ps_pen_paper_get_scene( $campaign, $scene_id );
	$remaining_object = end( $after_content_delete['published']['tokens'] );
	$check( 1 === count( $remaining_object['object']['items'] ) && ! isset( $remaining_object['object']['placements'] ),
		'Deleting content left an invalid inventory or removed the container.' );
	$delete = array_merge( $base, array( 'operation' => 'figure_remove', 'token_id' => $object_id ) );
	$unconfirmed = $call( $campaign_id, $delete );
	$check( 409 === $unconfirmed->get_status() && $after_content_delete === ps_pen_paper_get_scene( $campaign, $scene_id ),
		'An object and its contents were deleted without confirmation.' );
	$confirmed = $call( $campaign_id, array_merge( $delete, array( 'confirm_delete' => true ) ) );
	$check( 200 === $confirmed->get_status() && 1 === count( ps_pen_paper_get_scene( $campaign, $scene_id )['published']['tokens'] ),
		'Confirmed object deletion failed.' );

	$ok( wp_update_post( array( 'ID' => $character_id, 'post_author' => $users['gm'] ), true ), 'Prepare ambiguous character ownership' );
	try {
		$ambiguous_write = false;
		$ambiguous_message = ps_pen_paper_apply_table_event( $campaign, 'narration_choice', array(),
			static function () use ( &$ambiguous_write ) { $ambiguous_write = true; return 0; } );
		$check( true === $ambiguous_message && $ambiguous_write &&
			7 === ps_pen_paper_raw_character_state( $gm_character_id )['active']['values'][ $field ] && 3 === $value(),
			'An actor-independent rule did not run safely with multiple possible characters.' );
		$base['revision'] = $confirmed->get_data()['scene']['revision'];
		$ambiguous_ping = $call( $campaign_id, array_merge( $base, array( 'operation' => 'ping' ) ) );
		$check( 200 !== $ambiguous_ping->get_status() &&
			7 === ps_pen_paper_raw_character_state( $gm_character_id )['active']['values'][ $field ] && 3 === $value(),
			'An actor-dependent rule selected one of several characters arbitrarily.' );
	} finally {
		wp_update_post( array( 'ID' => $character_id, 'post_author' => $users['player'] ) );
	}

	$events = ps_pen_paper_get_events( $campaign );
	$check( ! is_wp_error( $events ), 'Campaign journal failed validation.' );
	$receipt_events = array();
	for ( $page = 1; $page <= $events['pages']; $page++ ) {
		$journal = $ok( ps_pen_paper_get_events( $campaign, $page ), 'Read journal page' );
		foreach ( $journal['events'] as $event ) {
			if ( 'physics_executed' === $event['kind'] ) {
				$check( ps_pen_paper_valid_physics_execution_event( $event ), 'Invalid physics receipt.' );
				$receipt_events[] = $event['physics']['sequence']['event']['event'];
			}
		}
	}
	$receipt_counts = array_count_values( $receipt_events );
	$check( 1 === ( $receipt_counts['map_ping'] ?? 0 ) && 1 === ( $receipt_counts['map_marker'] ?? 0 ), 'The map physics receipts were missing or duplicated.' );
	WP_CLI::success( 'Saved physics rules react to real map pings and group markers through the shared engine.' );
} finally {
	wp_set_current_user( $original_user );
	$errors = array();
	foreach ( $parents as $parent ) {
		delete_transient( 'pspp_ping_' . $parent );
		foreach ( get_posts( array( 'post_type' => array( 'pspp_scene', 'pspp_event', 'pspp_asset', 'pspp_character', 'pspp_npc', 'pspp_item', 'pspp_adventure', 'pspp_adventure_run', 'pspp_adventure_group' ), 'post_parent' => $parent, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			if ( ! wp_delete_post( $id, true ) ) { $errors[] = 'Cannot remove child ' . $id; }
		}
		if ( ! wp_delete_post( $parent, true ) ) { $errors[] = 'Cannot remove parent ' . $parent; }
	}
	foreach ( $users as $id ) { if ( ! ( is_multisite() ? wpmu_delete_user( $id ) : wp_delete_user( $id ) ) ) { $errors[] = 'Cannot remove user ' . $id; } }
	if ( $path && is_file( $path ) ) { unlink( $path ); }
	if ( $errors ) { WP_CLI::warning( implode( '; ', $errors ) ); }
}
