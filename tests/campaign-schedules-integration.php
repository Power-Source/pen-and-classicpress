<?php
/**
 * Run with WP-CLI against a development site. Removes its own fixtures.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }
foreach ( array( 'campaign', 'universe', 'character', 'scene', 'event', 'roll', 'item', 'npc', 'asset', 'trade', 'folio', 'wiki' ) as $type ) {
	call_user_func( 'ps_pen_paper_register_' . $type . '_type' );
}
ps_pen_paper_register_adventure_types();

$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$ok = static function ( $result, $message ) use ( $check ) {
	$check( ! is_wp_error( $result ), $message . ( is_wp_error( $result ) ? ': ' . $result->get_error_message() : '' ) );
	return $result;
};
$call = static function ( $id, $input = null ) {
	$request = new WP_REST_Request( null === $input ? 'GET' : 'POST', '/ps-pen-paper/v1/campaigns/' . $id . '/physics-editor' );
	$request->set_query_params( array( 'scope' => 'round' ) );
	if ( null !== $input ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $input ) );
	}
	$response = rest_do_request( $request );
	return $response->is_error() ? $response->as_error() : $response->get_data();
};
$previous_user = get_current_user_id();
$users = array(); $parents = array(); $import_token = null;
try {
	foreach ( array( 'world', 'gm', 'player' ) as $role ) {
		$users[ $role ] = $ok( wp_insert_user( array( 'user_login' => 'pspp-schedule-' . $role . '-' . wp_generate_password( 10, false ),
			'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) ), 'Create test account' );
	}
	wp_set_current_user( $users['world'] );
	wp_get_current_user()->add_cap( 'ps_pen_paper_create_campaigns' );
	$world_id = $ok( ps_pen_paper_save_universe( 0, array( 'name' => 'Schedule fixture', 'description' => '' ), '0' ), 'Create universe' );
	$parents[] = $world_id;
	$rules = $ok( ps_pen_paper_save_rules( $world_id, array( 'name' => 'Schedule rules', 'description' => '', 'dice' => array( '6' ),
		'fields' => array( array( 'id' => '', 'label' => 'Ausdauer', 'type' => 'resource', 'description' => '',
			'min' => '0', 'max' => '30', 'start' => '10' ) ) ), '0' ), 'Create rules' );
	$field = $rules['fields'][0]['id'];
	$condition = array( 'id' => wp_generate_uuid4(), 'label' => 'Verletzt', 'description' => '',
		'block_actions' => false, 'block_join' => false, 'modifiers' => array(), 'threshold' => null );
	$policy = ps_pen_paper_condition_policy_default(); $policy['revision'] = 1; $policy['automatic'] = true;
	$policy['definitions'][ $condition['id'] ] = $condition;
	$ok( ps_pen_paper_save_condition_policy( ps_pen_paper_get_universe( $world_id ), $policy, '0' ), 'Create condition policy' );
	$character = $ok( ps_pen_paper_save_character( $world_id, 0, $users['player'],
		array( 'name' => 'Testfigur', 'values' => array( $field => array( 'current' => '10', 'maximum' => '20' ) ) ), '0', '1' ), 'Create character' );
	$clock = array( 'units' => 'Zug', 'cycles' => '', 'position' => '0', 'numerator' => '0', 'denominator' => '1' );
	$document = ps_pen_paper_universe_document( $world_id );
	$ok( ps_pen_paper_save_universe_time( $world_id, $clock, (string) $document['revision'], ps_pen_paper_scope_epoch( $world_id ) ), 'Configure clock' );
	$source_id = $ok( wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private',
		'post_author' => $users['world'], 'post_title' => 'Schedule campaign' ), true ), 'Create campaign' );
	$parents[] = $source_id;
	add_post_meta( $source_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $source_id, '_pspp_player', (string) $users['player'] );
	$document = ps_pen_paper_universe_document( $world_id );
	$ok( ps_pen_paper_save_universe_link( $source_id, $world_id, '0', (string) $document['revision'], 'confirmed' ), 'Link universe' );
	$ok( ps_pen_paper_adopt_universe_rules( $source_id, '1', 'confirmed' ), 'Adopt rules' );
	wp_set_current_user( $users['gm'] );
	$round_id = $ok( ps_pen_paper_create_play_round( ps_pen_paper_get_campaign( $source_id ), 'guided', 0, wp_generate_uuid4(), '0' ), 'Create round' );
	$parents[] = $round_id;
	$round = ps_pen_paper_get_campaign( $round_id );
	wp_set_current_user( $users['player'] );
	$ok( ps_pen_paper_change_play_round( $round, 'join', '1', $character, '1' ), 'Join round' );
	$play = ps_pen_paper_play_round( $round_id );
	$character_id = $play['participants'][0]['character_id'];
	wp_set_current_user( $users['gm'] );
	$ok( ps_pen_paper_change_play_round( $round, 'start', (string) $play['revision'] ), 'Start round' );
	$npc_id = $ok( ps_pen_paper_save_npc( $round, 0, array( 'kind' => 'enemy', 'name' => 'Wächter',
		'description' => '', 'secret' => '', 'properties' => '', 'values' => 'Kraft | 9', 'scene_id' => '0', 'tags' => '' ), '0' ), 'Create NPC' );
	$config = $ok( $call( $round_id ), 'Load editor' );
	$symbols = array_column( $config['index']['symbols'], 'id', 'value' );
	$program = array( 'version' => 2, 'name' => 'Wächterzug', 'description' => 'Automatischer NPC-Zug.',
		'steps' => array(
			array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $symbols['actor:npc:value:Kraft'] ) ),
			array( 'type' => 'condition', 'operator' => 'gte', 'operand' => array( 'type' => 'literal', 'value' => 8 ),
				'then' => array(
					array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
					array( 'type' => 'effect', 'target' => $symbols['actor:npc:value:Kraft'], 'operator' => 'subtract' ),
					array( 'type' => 'effect', 'target' => $symbols[ 'target:' . $field ], 'operator' => 'subtract' ),
				),
				'else' => array( array( 'type' => 'message', 'text' => 'Der Wächter zieht sich zurück.', 'visibility' => 'group' ) ) ),
		) );
	$saved = $ok( $call( $round_id, array( 'operation' => 'save', 'program_id' => '', 'program' => $program,
		'revision' => $config['revision'], 'epoch' => $config['epoch'] ) ), 'Save NPC rule' );
	$schedule = array( 'operation' => 'schedule', 'program_id' => $saved['id'], 'at' => 1, 'interval' => 1, 'count' => 3,
		'participants' => array( 'actor' => $npc_id, 'target' => $character_id ),
		'revision' => $saved['revision'], 'epoch' => $config['epoch'] );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( $call( $round_id, $schedule ) ), 'Player configured a GM schedule.' );
	wp_set_current_user( $users['gm'] );
	$foreign = $schedule; $foreign['participants']['actor'] = $character;
	$check( is_wp_error( $call( $round_id, $foreign ) ), 'Schedule accepted a figure outside its game scope.' );
	$scheduled = $ok( $call( $round_id, $schedule ), 'Schedule NPC rule' );
	$check( 0 === $scheduled['schedule']['next'] && is_wp_error( $call( $round_id, $schedule ) ), 'Stale schedule accepted.' );
	$local = ps_pen_paper_scoped_physics( $round_id );
	$check( is_wp_error( ps_pen_paper_promote_physics_rule( $round_id, $saved['id'], 'campaign', (string) $local['revision'] ) ),
		'Rule with a schedule was moved out of its scope.' );
	$found = get_posts( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'post__in' => array( $round_id ),
		'fields' => 'ids', 'meta_query' => array( array( 'key' => '_pspp_physics', 'value' => '"schedules"', 'compare' => 'LIKE' ) ) ) );
	$check( in_array( $round_id, $found, true ), 'Cron query cannot find the schedule.' );
	$before = ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'];
	$before_target = ps_pen_paper_resolve_character_state( $round, ps_pen_paper_get_character( $round, $character_id ) )['active']['values'][ $field ]['current'];
	$play = ps_pen_paper_play_round( $round_id );
	$ok( ps_pen_paper_change_play_round( $round, 'pause', (string) $play['revision'] ), 'Pause round' );
	wp_set_current_user( $users['world'] );
	$clock['position'] = '3';
	$document = ps_pen_paper_universe_document( $world_id );
	$ok( ps_pen_paper_save_universe_time( $world_id, $clock, (string) $document['revision'], ps_pen_paper_scope_epoch( $world_id ) ), 'Advance clock' );
	$ok( ps_pen_paper_run_campaign_physics_schedules( $round_id ), 'Check paused round' );
	$check( $before === ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'],
		'Paused round executed an NPC action.' );
	wp_set_current_user( $users['gm'] );
	$play = ps_pen_paper_play_round( $round_id );
	$ok( ps_pen_paper_change_play_round( $round, 'start', (string) $play['revision'] ), 'Resume round' );
	wp_set_current_user( $users['world'] );
	$gm = get_userdata( $users['gm'] );
	$gm->add_cap( 'read', false );
	try {
		$unauthorized = ps_pen_paper_run_campaign_physics_schedules( $round_id );
	} finally {
		$gm->remove_cap( 'read' );
	}
	$check( is_wp_error( $unauthorized ) && 0 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $saved['id'] ]['timing']['next'] &&
		$before === ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'],
		'Schedule ignored revoked owner access.' );
	$fail_schedule = static function ( $result, $id, $key ) use ( $round_id ) {
		return $id === $round_id && '_pspp_physics' === $key ? false : $result;
	};
	add_filter( 'update_post_metadata', $fail_schedule, 10, 3 );
	try {
		$failed = ps_pen_paper_run_campaign_physics_schedules( $round_id );
	} finally {
		remove_filter( 'update_post_metadata', $fail_schedule, 10 );
	}
	$check( is_wp_error( $failed ) && $users['world'] === get_current_user_id() &&
		$before === ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'] &&
		$before_target === ps_pen_paper_resolve_character_state( $round, ps_pen_paper_get_character( $round, $character_id ) )['active']['values'][ $field ]['current'] &&
		0 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $saved['id'] ]['timing']['next'],
		'Failed schedule progress did not roll back the NPC action.' );
	$campaign_query_user = null;
	$limit_cron = static function ( $query ) use ( $world_id, $source_id, $round_id, &$campaign_query_user ) {
		$type = $query->get( 'post_type' );
		$allowed = 'pspp_universe' === $type ? array( $world_id ) :
			( 'pspp_campaign' === $type ? array( $source_id, $round_id ) : null );
		if ( null === $allowed ) { return; }
		$requested = $query->get( 'post__in' );
		if ( is_array( $requested ) && $requested ) { $allowed = array_values( array_intersect( $allowed, $requested ) ); }
		$query->set( 'post__in', $allowed ?: array( 0 ) );
		$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS );
		foreach ( $trace as $index => $frame ) {
			if ( 'get_posts' !== ( $frame['function'] ?? null ) ||
				'ps_pen_paper_physics_cron_tick' !== ( $trace[ $index + 1 ]['function'] ?? null ) ) {
				continue;
			}
			if ( 'pspp_campaign' === $type ) { $campaign_query_user = get_current_user_id(); }
			break;
		}
	};
	wp_set_current_user( 0 );
	add_action( 'pre_get_posts', $limit_cron );
	try {
		ps_pen_paper_physics_cron_tick();
	} finally {
		remove_action( 'pre_get_posts', $limit_cron );
	}
	$check( 0 === $campaign_query_user && 0 === get_current_user_id(),
		'The universe author leaked into campaign cron processing or the previous user was not restored.' );
	wp_set_current_user( $users['gm'] );
	$after = ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'];
	$check( $before - 2 === $after &&
		$before_target - 2 === ps_pen_paper_resolve_character_state( $round, ps_pen_paper_get_character( $round, $character_id ) )['active']['values'][ $field ]['current'] &&
		3 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $saved['id'] ]['timing']['next'],
		'NPC schedule did not execute exactly three state-dependent decisions.' );
	$receipts = array(); $schedule_event = null; $schedule_event_id = 0;
	foreach ( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $round_id,
		'posts_per_page' => -1, 'fields' => 'ids' ) ) as $event_id ) {
		$event = get_post_meta( $event_id, '_pspp_event', true );
		if ( 'physics_executed' === ( $event['kind'] ?? null ) && $saved['id'] === ( $event['physics']['program_id'] ?? null ) ) {
			$receipts[] = $event;
		}
		if ( 'physics_rules_saved' === ( $event['kind'] ?? null ) && isset( $event['after']['schedules'][ $saved['id'] ] ) ) {
			$schedule_event = $event; $schedule_event_id = $event_id;
		}
	}
	$decisions = array();
	foreach ( $receipts as $receipt ) {
		$check( ps_pen_paper_valid_physics_execution_event( $receipt ), 'Automatic NPC receipt was invalid.' );
		foreach ( $receipt['physics']['result']['trace'] as $step ) {
			if ( 'condition' === $step['type'] ) { $decisions[] = $step['matched']; }
		}
	}
	sort( $decisions );
	$check( array( false, true, true ) === $decisions, 'Automatic NPC receipts did not record the changed decision.' );
	wp_set_current_user( $users['world'] );
	$clock['position'] = '0';
	$document = ps_pen_paper_universe_document( $world_id );
	$ok( ps_pen_paper_save_universe_time( $world_id, $clock, (string) $document['revision'], ps_pen_paper_scope_epoch( $world_id ) ), 'Rewind clock' );
	$clock['position'] = '3';
	$document = ps_pen_paper_universe_document( $world_id );
	$ok( ps_pen_paper_save_universe_time( $world_id, $clock, (string) $document['revision'], ps_pen_paper_scope_epoch( $world_id ) ), 'Advance clock again' );
	$ok( ps_pen_paper_run_campaign_physics_schedules( $round_id ), 'Retry completed schedule' );
	wp_set_current_user( $users['gm'] );
	$check( $after === ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'],
		'Retry or rewind duplicated an NPC action.' );
	$config = $ok( $call( $round_id ), 'Load condition schedule context' );
	$condition_program = array( 'version' => 2, 'name' => 'Zustand', 'description' => 'Setzt einen Zustand.',
		'steps' => array( array( 'type' => 'condition_effect', 'condition' => $condition['id'], 'role' => 'actor',
			'scope' => 'local', 'operation' => 'set' ) ) );
	$condition_saved = $ok( $call( $round_id, array( 'operation' => 'save', 'program_id' => '', 'program' => $condition_program,
		'revision' => $config['revision'], 'epoch' => $config['epoch'] ) ), 'Save scheduled condition rule' );
	$condition_schedule = array( 'operation' => 'schedule', 'program_id' => $condition_saved['id'], 'at' => 4, 'interval' => 0, 'count' => 1,
		'participants' => array( 'actor' => $character_id, 'target' => 0 ),
		'revision' => $condition_saved['revision'], 'epoch' => $config['epoch'] );
	$ok( $call( $round_id, $condition_schedule ), 'Schedule condition rule' );
	wp_set_current_user( $users['world'] );
	$policy['revision']++; $policy['automatic'] = false;
	$ok( ps_pen_paper_save_condition_policy( ps_pen_paper_get_universe( $world_id ), $policy, '1' ), 'Revoke automatic conditions' );
	$clock['position'] = '4'; $document = ps_pen_paper_universe_document( $world_id );
	$ok( ps_pen_paper_save_universe_time( $world_id, $clock, (string) $document['revision'], ps_pen_paper_scope_epoch( $world_id ) ), 'Advance to condition rule' );
	$denied = ps_pen_paper_run_campaign_physics_schedules( $round_id );
	$check( is_wp_error( $denied ) && 0 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $condition_saved['id'] ]['timing']['next'] &&
		empty( ps_pen_paper_raw_character_state( $character_id )['conditions'][ $condition['id'] ] ),
		'Automatic condition ignored the universe permission or advanced on failure.' );
	$policy['revision']++; $policy['automatic'] = true;
	$ok( ps_pen_paper_save_condition_policy( ps_pen_paper_get_universe( $world_id ), $policy, '2' ), 'Allow automatic conditions' );
	$ok( ps_pen_paper_run_campaign_physics_schedules( $round_id ), 'Retry authorized condition rule' );
	$check( 1 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $condition_saved['id'] ]['timing']['next'] &&
		( ps_pen_paper_raw_character_state( $character_id )['conditions'][ $condition['id'] ] ?? null ) === $condition,
		'Authorized condition did not execute exactly once.' );
	wp_set_current_user( $users['gm'] );
	$npc2_id = $ok( ps_pen_paper_save_npc( $round, 0, array( 'kind' => 'enemy', 'name' => 'Späher',
		'description' => '', 'secret' => '', 'properties' => '', 'values' => 'Kraft | 6', 'scene_id' => '0', 'tags' => '' ), '0' ), 'Create second NPC' );
	$config = $ok( $call( $round_id ), 'Load dynamic selection context' );
	$symbols = array_column( $config['index']['symbols'], 'id', 'value' );
	$selector = array( 'version' => 2, 'name' => 'Stärkstes Ziel', 'description' => 'Bewertet die Kraft.',
		'steps' => array(
			array( 'type' => 'roll', 'expression' => 'W6', 'mechanic' => 'sum', 'threshold' => null ),
			array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $symbols['target:npc:value:Kraft'] ) ),
		) );
	$selector_saved = $ok( $call( $round_id, array( 'operation' => 'save', 'program_id' => '', 'program' => $selector,
		'revision' => $config['revision'], 'epoch' => $config['epoch'] ) ), 'Save target rule' );
	$action_program = array( 'version' => 2, 'name' => 'Schwächung', 'description' => 'Schwächt das Ziel.',
		'steps' => array(
			array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
			array( 'type' => 'effect', 'target' => $symbols['target:npc:value:Kraft'], 'operator' => 'subtract' ),
		) );
	$action_saved = $ok( $call( $round_id, array( 'operation' => 'save', 'program_id' => '', 'program' => $action_program,
		'revision' => $selector_saved['revision'], 'epoch' => $config['epoch'] ) ), 'Save dynamically targeted action' );
	$dynamic_schedule = array( 'operation' => 'schedule', 'program_id' => $action_saved['id'], 'at' => 5, 'interval' => 1, 'count' => 2,
		'participants' => array( 'actor' => $character_id, 'target' => 0 ), 'selector_id' => $selector_saved['id'],
		'candidate_ids' => array( $npc_id, $npc2_id ),
		'revision' => $action_saved['revision'], 'epoch' => $config['epoch'] );
	$invalid_pool = $dynamic_schedule; $invalid_pool['candidate_ids'][] = $character_id;
	$check( is_wp_error( $call( $round_id, $invalid_pool ) ), 'Target pool accepted the actor.' );
	$dynamic_saved = $ok( $call( $round_id, $dynamic_schedule ), 'Save dynamic target schedule' );
	$check( $selector_saved['id'] === $dynamic_saved['selector_id'] &&
		array( $npc_id, $npc2_id ) === $dynamic_saved['candidate_ids'], 'Dynamic target rule or candidate pool was not saved.' );
	$first_strength = ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'];
	foreach ( array( 5, 6 ) as $tick ) {
		wp_set_current_user( $users['world'] );
		$clock['position'] = (string) $tick; $document = ps_pen_paper_universe_document( $world_id );
		$ok( ps_pen_paper_save_universe_time( $world_id, $clock, (string) $document['revision'], ps_pen_paper_scope_epoch( $world_id ) ), 'Advance dynamic schedule' );
		if ( 5 === $tick ) {
			$changed_candidate = false;
			$change_candidate = static function ( $key ) use ( $round, $npc2_id, &$changed_candidate, $ok ) {
				if ( 0 !== strpos( $key, 'pspp_program_preview_' ) ) { return; }
				$state = ps_pen_paper_get_npc( $round, $npc2_id );
				$ok( ps_pen_paper_save_npc( $round, $npc2_id, array( 'kind' => 'enemy', 'name' => 'Späher',
					'description' => '', 'secret' => '', 'properties' => '', 'values' => 'Kraft | 9',
					'scene_id' => '0', 'tags' => '' ), (string) $state['revision'] ), 'Change candidate after preview' );
				$changed_candidate = true;
			};
			add_action( 'setted_transient', $change_candidate, 10, 1 );
			try { $stale_dynamic = ps_pen_paper_run_campaign_physics_schedules( $round_id ); }
			finally { remove_action( 'setted_transient', $change_candidate, 10 ); }
			$check( $changed_candidate && is_wp_error( $stale_dynamic ) &&
				0 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $action_saved['id'] ]['timing']['next'] &&
				$first_strength === ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'],
				'A stale target choice was executed after a candidate changed.' );
			wp_set_current_user( $users['gm'] );
			$state = ps_pen_paper_get_npc( $round, $npc2_id );
			$ok( ps_pen_paper_save_npc( $round, $npc2_id, array( 'kind' => 'enemy', 'name' => 'Späher',
				'description' => '', 'secret' => '', 'properties' => '', 'values' => 'Kraft | 6',
				'scene_id' => '0', 'tags' => '' ), (string) $state['revision'] ), 'Restore candidate fixture' );
			wp_set_current_user( $users['world'] );
			add_filter( 'update_post_metadata', $fail_schedule, 10, 3 );
			try { $failed_dynamic = ps_pen_paper_run_campaign_physics_schedules( $round_id ); }
			finally { remove_filter( 'update_post_metadata', $fail_schedule, 10 ); }
			$check( is_wp_error( $failed_dynamic ) &&
				0 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $action_saved['id'] ]['timing']['next'] &&
				$first_strength === ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'],
				'Failed dynamic schedule did not roll back its chosen target.' );
		}
		$ok( ps_pen_paper_run_campaign_physics_schedules( $round_id ), 'Execute dynamic target schedule' );
	}
	wp_set_current_user( $users['gm'] );
	$check( $first_strength - 2 === ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc_id )['npc'] )[0]['value'] &&
		4 === ps_pen_paper_npc_effective_values( ps_pen_paper_get_npc( $round, $npc2_id )['npc'] )[0]['value'],
		'The rule did not switch targets when their priorities changed.' );
	$selected_targets = array();
	$selection_event = null;
	$selection_event_id = 0;
	foreach ( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $round_id,
		'posts_per_page' => -1, 'fields' => 'ids' ) ) as $event_id ) {
		$event = get_post_meta( $event_id, '_pspp_event', true );
		if ( 'physics_executed' !== ( $event['kind'] ?? null ) || $action_saved['id'] !== ( $event['physics']['program_id'] ?? null ) ) { continue; }
		$check( 16 === $event['physics']['version'] && ps_pen_paper_valid_physics_execution_event( $event ), 'Dynamic selection receipt is invalid.' );
		ob_start(); ps_pen_paper_render_event_details( $event, $round ); $details = ob_get_clean();
		$check( false !== strpos( $details, 'Zielauswahl:' ) && false !== strpos( $details, 'Wächter' ) &&
			false !== strpos( $details, 'Späher' ), 'Dynamic selection is missing from the game log.' );
		$selected_targets[] = $event['physics']['target_selection']['target'];
		$selection_event = $event;
		$selection_event_id = $event_id;
		$tampered = $event; $tampered['physics']['target_selection']['target'] = $character_id;
		$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'Tampered target selection receipt was accepted.' );
	}
	sort( $selected_targets );
	$expected_targets = array( $npc_id, $npc2_id ); sort( $expected_targets );
	$check( $expected_targets === $selected_targets, 'Target selection receipts did not record both choices.' );
	$config = $ok( $call( $round_id ), 'Load NPC actor selection context' );
	$unsafe_selector = array( 'version' => 2, 'name' => 'Zielregel prüfen', 'description' => 'Darf nicht selbst wirken.',
		'steps' => array(
			array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
			array( 'type' => 'effect', 'target' => $symbols[ 'target:' . $field ], 'operator' => 'subtract' ),
		) );
	$unsafe_saved = $ok( $call( $round_id, array( 'operation' => 'save', 'program_id' => '', 'program' => $unsafe_selector,
		'revision' => $config['revision'], 'epoch' => $config['epoch'] ) ), 'Save unsafe target rule' );
	$npc_action = array( 'version' => 2, 'name' => 'Wächter wirkt', 'description' => 'Ändert die betroffene Figur.',
		'steps' => $unsafe_selector['steps'] );
	$npc_action_saved = $ok( $call( $round_id, array( 'operation' => 'save', 'program_id' => '', 'program' => $npc_action,
		'revision' => $unsafe_saved['revision'], 'epoch' => $config['epoch'] ) ), 'Save NPC action' );
	$npc_schedule = array( 'operation' => 'schedule', 'program_id' => $npc_action_saved['id'], 'at' => 7, 'interval' => 0, 'count' => 1,
		'participants' => array( 'actor' => $npc_id, 'target' => 0 ), 'selector_id' => $unsafe_saved['id'],
		'candidate_ids' => array( $character_id ), 'revision' => $npc_action_saved['revision'], 'epoch' => $config['epoch'] );
	$ok( $call( $round_id, $npc_schedule ), 'Save NPC dynamic target schedule' );
	$before_dynamic_character = ps_pen_paper_resolve_character_state( $round, ps_pen_paper_get_character( $round, $character_id ) )['active']['values'][ $field ]['current'];
	wp_set_current_user( $users['world'] );
	$clock['position'] = '7'; $document = ps_pen_paper_universe_document( $world_id );
	$ok( ps_pen_paper_save_universe_time( $world_id, $clock, (string) $document['revision'], ps_pen_paper_scope_epoch( $world_id ) ), 'Advance NPC target schedule' );
	$unsafe_result = ps_pen_paper_run_campaign_physics_schedules( $round_id );
	$check( is_wp_error( $unsafe_result ) &&
		0 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $npc_action_saved['id'] ]['timing']['next'] &&
		$before_dynamic_character === ps_pen_paper_resolve_character_state( $round, ps_pen_paper_get_character( $round, $character_id ) )['active']['values'][ $field ]['current'],
		'An effect in the target rule changed the character or advanced the schedule.' );
	wp_set_current_user( $users['gm'] );
	$config = $ok( $call( $round_id ), 'Reload failed target rule' );
	$safe_selector = array( 'version' => 2, 'name' => 'Zielregel prüfen', 'description' => 'Lässt das Ziel zu.',
		'steps' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => true ) ) ) );
	$ok( $call( $round_id, array( 'operation' => 'save', 'program_id' => $unsafe_saved['id'], 'program' => $safe_selector,
		'revision' => $config['revision'], 'epoch' => $config['epoch'] ) ), 'Repair target rule' );
	$ok( ps_pen_paper_run_campaign_physics_schedules( $round_id ), 'Retry NPC dynamic target schedule' );
	$check( 1 === ps_pen_paper_scoped_physics( $round_id )['schedules'][ $npc_action_saved['id'] ]['timing']['next'] &&
		$before_dynamic_character - 1 === ps_pen_paper_resolve_character_state( $round, ps_pen_paper_get_character( $round, $character_id ) )['active']['values'][ $field ]['current'],
		'NPC did not select and affect the permitted character.' );
	$export = $ok( ps_pen_paper_export_campaign( $round_id, 'local' ), 'Export NPC schedules' );
	$import = $ok( ps_pen_paper_parse_import( wp_json_encode( $export ) ), 'Parse NPC schedules' );
	$report = ps_pen_paper_import_documents( $import );
	$check( ! $report['conflicts'], 'NPC schedule backup invalid: ' . implode( ' | ', $report['conflicts'] ) );
	$remapped = ps_pen_paper_scoped_physics( $round_id );
	$archive = array( 'warnings' => array(), 'references' => array() );
	$map = array( $round_id => $round_id + 1000000, $npc_id => $npc_id + 1000000, $npc2_id => $npc2_id + 1000000, $character_id => $character_id + 1000000 );
	$ok( ps_pen_paper_prepare_import_remap_value( '_pspp_physics', $remapped, $import['records'][ $round_id ], $import,
		array( 'users' => array( $users['gm'] => $users['gm'] + 1000000 ), 'universe_mode' => 'bind' ), $map, $archive ), 'Remap schedule' );
	$entry = $remapped['schedules'][ $saved['id'] ];
	$check( false === $entry['enabled'] && $users['gm'] + 1000000 === $entry['owner_id'] &&
		$npc_id + 1000000 === $entry['timing']['actor'] && $character_id + 1000000 === $entry['timing']['target'],
		'Imported schedule was not paused or its references were not mapped.' );
	$dynamic_entry = $remapped['schedules'][ $action_saved['id'] ];
	$check( false === $dynamic_entry['enabled'] && $selector_saved['id'] === $dynamic_entry['selector_id'] &&
		array( $npc_id + 1000000, $npc2_id + 1000000 ) === $dynamic_entry['candidate_ids'],
		'Imported dynamic selection was not paused or its candidates were not mapped.' );
	$check( is_array( $schedule_event ) && isset( $import['records'][ $schedule_event_id ] ), 'Schedule history was not exported.' );
	$ok( ps_pen_paper_prepare_import_remap_value( '_pspp_event', $schedule_event, $import['records'][ $schedule_event_id ], $import,
		array( 'users' => array( $users['gm'] => $users['gm'] + 1000000 ), 'universe_mode' => 'bind' ), $map, $archive ), 'Remap schedule history' );
	$history = $schedule_event['after']['schedules'][ $saved['id'] ];
	$check( true === $history['enabled'] && $users['gm'] + 1000000 === $history['owner_id'] &&
		$npc_id + 1000000 === $history['timing']['actor'] && $character_id + 1000000 === $history['timing']['target'],
		'Historical schedule references were not mapped.' );
	$check( is_array( $selection_event ) && isset( $import['records'][ $selection_event_id ] ),
		'Dynamic selection history was not exported.' );
	$original_selection = $selection_event['physics']['target_selection'];
	$warnings_before = count( $archive['warnings'] );
	$ok( ps_pen_paper_prepare_import_remap_value( '_pspp_event', $selection_event, $import['records'][ $selection_event_id ], $import,
		array( 'users' => array( $users['gm'] => $users['gm'] + 1000000 ), 'universe_mode' => 'bind' ), $map, $archive ), 'Remap selection history' );
	$check( $original_selection === $selection_event['physics']['target_selection'] &&
		ps_pen_paper_valid_physics_execution_event( $selection_event ) && count( $archive['warnings'] ) > $warnings_before,
		'Imported selection receipt lost its historical identifiers, validity or warning.' );
	wp_set_current_user( $users['world'] );
	$json = wp_json_encode( $export );
	$import_token = $ok( ps_pen_paper_create_import_preview( $json ), 'Create restore preview' );
	$options = array( 'operation' => 'copy', 'target_id' => 0, 'universe_mode' => 'bind',
		'universe_id' => $world_id, 'users' => array(), 'bases' => array() );
	foreach ( $import['users'] as $id => $required ) { $options['users'][ $id ] = (int) $id; }
	foreach ( $import['bases'] as $id => $base ) { $options['bases'][ $id ] = (int) $id; }
	$preview = $ok( ps_pen_paper_get_import_preview( $import_token ), 'Load restore preview' );
	$preview['options'] = $options;
	$check( set_transient( ps_pen_paper_import_preview_key( $import_token ), $preview, $preview['expires'] - time() ),
		'Could not configure restore preview.' );
	$plan = $ok( ps_pen_paper_import_configuration( $import, $options ), 'Configure restore' );
	$check( ! $plan['conflicts'], 'Restore configuration has conflicts: ' . implode( ' | ', $plan['conflicts'] ) );
	$restored = $ok( ps_pen_paper_restore_campaign( $import_token, ps_pen_paper_restore_fingerprint( $import, $options, $plan ),
		false, 'private' ), 'Restore dynamic schedules' );
	$restored_id = $restored['campaign_id'];
	$parents[] = $restored_id;
	$restored_schedules = $ok( ps_pen_paper_scoped_physics( $restored_id ), 'Load restored schedules' );
	$restored_dynamic = $restored_schedules['schedules'][ $action_saved['id'] ];
	$restored_npcs = array_map( 'intval', get_posts( array( 'post_type' => 'pspp_npc', 'post_status' => 'private',
		'post_parent' => $restored_id, 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) ) );
	$check( false === $restored_dynamic['enabled'] && $selector_saved['id'] === $restored_dynamic['selector_id'] &&
		2 === count( $restored_npcs ) && $restored_npcs === $restored_dynamic['candidate_ids'] &&
		! array_intersect( array( $npc_id, $npc2_id ), $restored_dynamic['candidate_ids'] ),
		'Restored target schedule was not paused or still points at original figures.' );
	$restored_selection = false;
	foreach ( get_posts( array( 'post_type' => 'pspp_event', 'post_status' => 'private', 'post_parent' => $restored_id,
		'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
		$event = get_post_meta( $id, '_pspp_event', true );
		if ( $original_selection === ( $event['physics']['target_selection'] ?? null ) ) {
			$restored_selection = ps_pen_paper_valid_physics_execution_event( $event );
			break;
		}
	}
	$check( $restored_selection, 'Restored selection receipt was missing or invalid.' );
	echo "Campaign NPC schedules: authorization, pause, rollback, retry, rewind and import passed.\n";
} finally {
	if ( null !== $import_token ) { delete_transient( ps_pen_paper_import_preview_key( $import_token ) ); }
	foreach ( array_reverse( $parents ) as $id ) {
		foreach ( get_posts( array( 'post_type' => array_values( get_post_types() ), 'post_status' => 'any', 'post_parent' => $id,
			'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) { wp_delete_post( $child, true ); }
		wp_delete_post( $id, true );
	}
	foreach ( $users as $id ) { if ( is_multisite() ) { wpmu_delete_user( $id ); } else { wp_delete_user( $id ); } }
	wp_set_current_user( $previous_user );
}
