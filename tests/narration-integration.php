<?php
/**
 * Run with WP-CLI against a development site. Removes its own fixtures.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }

$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$original_user = get_current_user_id(); $users = array(); $campaign_id = 0;
try {
	foreach ( array( 'gm', 'one', 'two', 'outsider' ) as $role ) {
		$users[ $role ] = wp_insert_user( array( 'user_login' => 'pspp-narr-' . $role . '-' . wp_generate_password( 10, false ), 'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) );
		$check( ! is_wp_error( $users[ $role ] ), 'Create account' );
	}
	$campaign_id = wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Narration campaign' ), true );
	$check( ! is_wp_error( $campaign_id ), 'Create campaign' );
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['one'] );
	add_post_meta( $campaign_id, '_pspp_player', (string) $users['two'] );
	$call = static function ( $user, $body = null ) use ( $campaign_id ) {
		wp_set_current_user( $user );
		$request = new WP_REST_Request( null === $body ? 'GET' : 'POST', '/ps-pen-paper/v1/campaigns/' . $campaign_id . '/narration' );
		$request->set_param( 'id', $campaign_id );
		if ( null !== $body ) { $request->set_header( 'content-type', 'application/json' ); $request->set_body( wp_json_encode( $body ) ); }
		$response = ps_pen_paper_narration_request( $request );
		return is_wp_error( $response ) ? $response : $response->get_data();
	};
	$state = $call( $users['gm'] );
	$check( ! is_wp_error( $state ) && null === $state['narration'] && $state['can_publish'], 'Empty state for the game master.' );
	$check( is_wp_error( $call( $users['one'], array( 'operation' => 'publish', 'text' => 'Nein' ) ) ), 'A player published a narration.' );
	$check( is_wp_error( $call( $users['gm'], array( 'operation' => 'publish', 'text' => '  ' ) ) ), 'An empty narration was accepted.' );
	$state = $call( $users['gm'], array( 'operation' => 'publish', 'text' => 'Die Tür knarrt.', 'choices' => array( 'Eintreten', 'Lauschen', '' ), 'reply' => true ) );
	$check( ! is_wp_error( $state ) && $state['narration']['open'] && 2 === count( $state['narration']['choices'] ), 'Publishing failed.' );
	$narration = $state['narration'];
	$enter = $narration['choices'][0]['id'];
	$check( is_wp_error( $call( $users['outsider'], array( 'operation' => 'respond', 'narration_id' => $narration['id'], 'reply' => 'Hi' ) ) ), 'An outsider responded.' );
	$check( is_wp_error( $call( $users['gm'], array( 'operation' => 'respond', 'narration_id' => $narration['id'], 'reply' => 'Hi' ) ) ), 'The game master responded as a player.' );
	$check( is_wp_error( $call( $users['one'], array( 'operation' => 'respond', 'narration_id' => $narration['id'], 'choice_id' => wp_generate_uuid4() ) ) ), 'An unknown choice was accepted.' );
	$check( is_wp_error( $call( $users['one'], array( 'operation' => 'respond', 'narration_id' => $narration['id'], 'choice_id' => '', 'reply' => '' ) ) ), 'An empty response was accepted.' );
	$check( ! is_wp_error( $call( $users['one'], array( 'operation' => 'respond', 'narration_id' => $narration['id'], 'choice_id' => $enter, 'reply' => '' ) ) ), 'Choice failed.' );
	$mine = $call( $users['one'], array( 'operation' => 'respond', 'narration_id' => $narration['id'], 'choice_id' => $enter, 'reply' => 'Vorsichtig.' ) );
	$check( 'Vorsichtig.' === $mine['narration']['mine']['reply'] && array() === $mine['narration']['responses'], 'Changing the answer or hiding other answers failed.' );
	$call( $users['two'], array( 'operation' => 'respond', 'narration_id' => $narration['id'], 'choice_id' => '', 'reply' => 'Ich bleibe draußen.' ) );
	$two = $call( $users['two'] );
	$check( null === ( $two['narration']['mine']['choice_id'] ?? null ) || '' === $two['narration']['mine']['choice_id'], 'The second player saw the first answer.' );
	$gm = $call( $users['gm'] );
	$check( 2 === count( $gm['narration']['responses'] ), 'The game master did not receive both latest answers.' );
	$next = $call( $users['gm'], array( 'operation' => 'publish', 'text' => 'Neuer Raum.', 'choices' => array(), 'reply' => false ) );
	$check( $next['narration']['id'] !== $narration['id'] && is_wp_error( $call( $users['one'], array( 'operation' => 'respond', 'narration_id' => $narration['id'], 'reply' => 'Zu spät' ) ) ), 'A superseded narration stayed open.' );
	$check( ! is_wp_error( $call( $users['gm'], array( 'operation' => 'close', 'narration_id' => $next['narration']['id'] ) ) ), 'Close failed.' );
	$check( is_wp_error( $call( $users['one'], array( 'operation' => 'respond', 'narration_id' => $next['narration']['id'], 'reply' => 'X' ) ) ), 'A closed narration accepted a response.' );
	$kept = $call( $users['gm'], array( 'operation' => 'save_draft', 'text' => 'Wiederverwendbar.', 'choices' => array( 'Lauschen | Wahrnehmung, Lärm' ), 'reply' => true ) );
	$check( ! is_wp_error( $kept ) && 1 === count( $kept['library'] ) && 'Wiederverwendbar.' === $kept['library'][0]['text'], 'Saving to the catalog failed.' );
	$check( is_wp_error( $call( $users['one'], array( 'operation' => 'save_draft', 'text' => 'Nein' ) ) ), 'A player changed the catalog.' );
	$check( array() === $call( $users['one'] )['library'], 'The catalog leaked to a player.' );
	$again = $call( $users['gm'], array( 'operation' => 'publish', 'text' => $kept['library'][0]['text'], 'choices' => explode( "\n", $kept['library'][0]['choices'] ), 'reply' => true ) );
	$check( ! is_wp_error( $again ) && array( 'Wahrnehmung', 'Lärm' ) === $again['narration']['choices'][0]['tags'], 'Catalog reuse lost the tags.' );
	$universe_id = wp_insert_post( array( 'post_type' => 'pspp_universe', 'post_status' => 'private', 'post_author' => $users['gm'], 'post_title' => 'Narration universe' ), true );
	$check( ! is_wp_error( $universe_id ), 'Create universe' );
	add_post_meta( $universe_id, '_pspp_universe', array( 'revision' => 1, 'name' => 'Erzähluniversum', 'description' => '' ) );
	add_post_meta( $campaign_id, '_pspp_universe_link', array( 'revision' => 1, 'universe_id' => (int) $universe_id, 'name' => 'Erzähluniversum' ) );
	$character_ids = array();
	foreach ( array( 'Erste Figur', 'Zweite Figur' ) as $name ) {
		$id = wp_insert_post( array( 'post_type' => 'pspp_character', 'post_status' => 'private',
			'post_parent' => $campaign_id, 'post_author' => $users['one'], 'post_title' => $name ), true );
		$check( ! is_wp_error( $id ), 'Create ambiguous character fixture.' );
		$character_ids[] = $id;
	}
	$ambiguous = $call( $users['one'], array( 'operation' => 'respond', 'narration_id' => $again['narration']['id'],
		'choice_id' => $again['narration']['choices'][0]['id'] ) );
	$check( is_wp_error( $ambiguous ) && 'table_event_actor_ambiguous' === $ambiguous->get_error_code() &&
		null === $call( $users['one'] )['narration']['mine'],
		'An ambiguous narration choice was recorded or assigned to an arbitrary character.' );
	foreach ( $character_ids as $id ) { wp_delete_post( $id, true ); }
	$shared = $call( $users['gm'], array( 'operation' => 'save_universe_draft', 'text' => 'Für alle Runden.', 'choices' => array( 'Fliehen | Flucht' ), 'reply' => false ) );
	$check( ! is_wp_error( $shared ), 'Saving to the universe catalog failed.' );
	$entries = array_values( array_filter( $call( $users['gm'] )['library'], static function ( $entry ) { return 'universe' === $entry['scope']; } ) );
	$check( 1 === count( $entries ) && 'Für alle Runden.' === $entries[0]['text'] && $call( $users['gm'] )['can_universe'], 'The universe catalog entry is missing.' );
	$check( is_wp_error( $call( $users['one'], array( 'operation' => 'save_universe_draft', 'text' => 'Nein' ) ) ), 'A player changed the universe catalog.' );
	$check( ! is_wp_error( $call( $users['gm'], array( 'operation' => 'remove_universe_draft', 'catalog_id' => $entries[0]['id'] ) ) ) &&
		array() === array_filter( $call( $users['gm'] )['library'], static function ( $entry ) { return 'universe' === $entry['scope']; } ), 'Removing the universe catalog entry failed.' );
	wp_set_current_user( $users['gm'] );
	$designed = ps_pen_paper_save_universe( (int) $universe_id, array( 'name' => 'Erzähluniversum', 'description' => '', 'table_theme' => 'nacht', 'table_accent' => '#aabbcc' ), (string) ps_pen_paper_universe_document( (int) $universe_id )['revision'] );
	$style = ps_pen_paper_table_design_style( $campaign_id );
	$check( ! is_wp_error( $designed ) && false !== strpos( $style, '--pspp-background:#0f172a' ) && false !== strpos( $style, '--pspp-accent:#aabbcc' ), 'The universe table design was not applied.' );
	$check( is_wp_error( ps_pen_paper_save_universe( (int) $universe_id, array( 'name' => 'Erzähluniversum', 'description' => '', 'table_theme' => 'gibtsnicht' ), (string) ps_pen_paper_universe_document( (int) $universe_id )['revision'] ) ), 'An unknown table theme was accepted.' );
	$check( ! empty( ps_pen_paper_universe_document( (int) $universe_id )['table_design'] ), 'The table design was lost.' );
	wp_set_current_user( $users['gm'] );
	$journal = ps_pen_paper_get_events( ps_pen_paper_get_campaign( $campaign_id ), 1, false );
	$kinds = is_wp_error( $journal ) ? array() : array_count_values( array_column( $journal['events'], 'kind' ) );
	$check( 3 === ( $kinds['narration'] ?? 0 ) && ( $kinds['narration_response'] ?? 0 ) >= 3 && 2 === ( $kinds['narration_closed'] ?? 0 ), 'The journal lacks narration records.' );
	echo "Narration publishing, answers, privacy and closing passed.\n";
} finally {
	if ( $campaign_id && ! is_wp_error( $campaign_id ) ) {
		foreach ( get_posts( array( 'post_type' => array_values( get_post_types() ), 'post_status' => 'any', 'post_parent' => $campaign_id, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) { wp_delete_post( $child, true ); }
		wp_delete_post( $campaign_id, true );
	}
	if ( ! empty( $universe_id ) && ! is_wp_error( $universe_id ) ) { wp_delete_post( $universe_id, true ); }
	foreach ( $users as $id ) { if ( is_wp_error( $id ) ) { continue; } if ( is_multisite() ) { wpmu_delete_user( $id ); } else { wp_delete_user( $id ); } }
	wp_set_current_user( $original_user );
}
