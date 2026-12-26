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
$call = static function ( $id, $scope, $input = null ) {
	$request = new WP_REST_Request( null === $input ? 'GET' : 'POST', '/ps-pen-paper/v1/campaigns/' . $id . '/physics-editor' );
	$request->set_query_params( array( 'scope' => $scope ) );
	if ( null !== $input ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $input ) );
	}
	$response = rest_do_request( $request );
	return $response->is_error() ? $response->as_error() : $response->get_data();
};
$original_user = get_current_user_id(); $users = array(); $parents = array(); $tokens = array();
// Simulated requests retain their previews and journals in this one CLI process.
$memory_limit = ini_set( 'memory_limit', '1536M' );
set_error_handler( static function ( $severity, $message, $file, $line ) {
	if ( 0 === strpos( $file, dirname( __DIR__ ) . '/includes/' ) ) { throw new ErrorException( $message, 0, $severity, $file, $line ); }
	return false;
} );
try {
	foreach ( array( 'world', 'gm', 'player' ) as $role ) {
		$users[ $role ] = $ok( wp_insert_user( array( 'user_login' => 'pspp-scopes-' . $role . '-' . wp_generate_password( 10, false ),
			'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) ), 'Create test account' );
	}
	wp_set_current_user( $users['world'] ); wp_get_current_user()->add_cap( 'ps_pen_paper_create_campaigns' );
	$world_id = $ok( ps_pen_paper_save_universe( 0, array( 'name' => 'Physics scopes fixture', 'description' => '' ), '0' ), 'Create universe' );
	$parents[] = $world_id;
	$rules = $ok( ps_pen_paper_save_rules( $world_id, array( 'name' => 'Scoped physics', 'description' => '', 'dice' => array( '6' ),
		'fields' => array( array( 'id' => '', 'label' => 'Ausdauer', 'type' => 'resource', 'description' => '', 'min' => '0', 'max' => '30', 'start' => '10' ) ) ), '0' ), 'Create rules' );
	$field = $rules['fields'][0]['id'];
	$condition = array( 'id' => wp_generate_uuid4(), 'label' => 'Verletzt', 'description' => '',
		'block_actions' => false, 'block_join' => false, 'modifiers' => array(), 'threshold' => null );
	$condition_policy = ps_pen_paper_condition_policy_default(); $condition_policy['revision'] = 1;
	$condition_policy['definitions'][ $condition['id'] ] = $condition;
	$ok( ps_pen_paper_save_condition_policy( ps_pen_paper_get_universe( $world_id ), $condition_policy, '0' ), 'Create condition policy' );
	$base_id = $ok( ps_pen_paper_save_character( $world_id, 0, $users['player'],
		array( 'name' => 'Testfigur', 'values' => array( $field => array( 'current' => '10', 'maximum' => '20' ) ) ), '0', '1' ), 'Create base character' );
	$source_id = $ok( wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private',
		'post_author' => $users['world'], 'post_title' => 'Scoped physics campaign' ), true ), 'Create campaign' );
	$parents[] = $source_id;
	add_post_meta( $source_id, '_pspp_gm', (string) $users['gm'] );
	add_post_meta( $source_id, '_pspp_player', (string) $users['player'] );
	$ok( ps_pen_paper_save_universe_link( $source_id, $world_id, '0', (string) ps_pen_paper_universe_document( $world_id )['revision'], 'confirmed' ), 'Link universe' );
	$ok( ps_pen_paper_adopt_universe_rules( $source_id, '1', 'confirmed' ), 'Adopt rules' );
	$source = ps_pen_paper_get_campaign( $source_id );
	wp_set_current_user( $users['gm'] );
	$round_id = $ok( ps_pen_paper_create_play_round( $source, 'guided', 0, wp_generate_uuid4(), '0' ), 'Create guided round' );
	$parents[] = $round_id;
	$round = ps_pen_paper_get_campaign( $round_id );
	wp_set_current_user( $users['player'] );
	$ok( ps_pen_paper_change_play_round( $round, 'join', '1', $base_id, '1' ), 'Join guided round' );
	$play = ps_pen_paper_play_round( $round_id ); $character_id = $play['participants'][0]['character_id'];
	$check( is_wp_error( $call( $round_id, 'round' ) ), 'A player opened the GM editor endpoint.' );
	wp_set_current_user( $users['gm'] );
	$ok( ps_pen_paper_change_play_round( $round, 'start', (string) $play['revision'] ), 'Start guided round' );
	$config = $ok( $call( $round_id, 'round' ), 'Load scoped editor' );
	$check( isset( $config['characters'][ $character_id ] ) && ! isset( $config['characters'][ $base_id ] ), 'Editor did not use runtime figures.' );
	$check( is_wp_error( $call( $round_id, 'universe' ) ), 'Campaign GM obtained universe editor rights.' );
	$check( empty( $config['index']['items'] ) && empty( $config['index']['npcs'] ), 'Editor exposed private universe catalogue data.' );
	$symbol = null;
	foreach ( $config['index']['symbols'] as $candidate ) {
		if ( 'source' === $candidate['kind'] && 'actor:' . $field === $candidate['value'] ) { $symbol = $candidate['id']; }
	}
	$check( is_string( $symbol ), 'Runtime resource symbol is missing.' );
	$program = array( 'version' => 2, 'name' => 'Sprung über den Graben', 'description' => 'Der Versuch kostet zwei Ausdauer.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
		array( 'type' => 'effect', 'target' => $symbol, 'operator' => 'subtract' ),
		array( 'type' => 'message', 'text' => 'Der Sprung kostet {Ergebnis} Ausdauer.', 'visibility' => 'group' ),
	), 'player_action' => true );
	wp_set_current_user( $users['player'] );
	$player_request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $round_id . '/physics-engine' );
	$player_request->set_header( 'Content-Type', 'application/json' );
	$player_request->set_body( wp_json_encode( array( 'epoch' => $config['epoch'], 'program' => $program ) ) );
	$player_response = rest_do_request( $player_request );
	$player_preview = $ok( $player_response->is_error() ? $player_response->as_error() : $player_response->get_data(), 'Preview own resource effect through REST' );
	$check( 8 === $player_preview['state'][ 'actor:' . $field ] &&
		10 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'],
		'The player preview did not simulate the effect read-only.' );
	$too_large = $program; $too_large['steps'][0]['operand']['value'] = 11;
	$check( is_wp_error( ps_pen_paper_physics_player_preview( $round_id, $config['epoch'], $too_large, null ) ) &&
		10 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'],
		'The player preview accepted an out-of-bounds effect or changed the character.' );
	$over_maximum = $program; $over_maximum['steps'][0]['operand']['value'] = 11;
	$over_maximum['steps'][1]['operator'] = 'add';
	$check( is_wp_error( ps_pen_paper_physics_player_preview( $round_id, $config['epoch'], $over_maximum, null ) ),
		'The player preview exceeded the character’s resource maximum.' );
	wp_set_current_user( $users['gm'] );
	$input = array( 'operation' => 'save', 'program_id' => '', 'program' => $program,
		'revision' => $config['revision'], 'epoch' => $config['epoch'], 'result_type' => 'number',
		'participants' => array( 'actor' => $character_id, 'target' => 0 ) );
	$saved = $ok( $call( $round_id, 'round', $input ), 'Save round rule' );
	$check( is_wp_error( $call( $round_id, 'round', $input ) ), 'A stale rule save was accepted.' );
	$check( empty( ps_pen_paper_scoped_physics( $source_id )['programs'] ), 'A round rule leaked into its source campaign.' );
	$check( empty( ps_pen_paper_universe_document( $world_id )['physics_programs'] ), 'A round rule leaked into its universe.' );
	$input['program_id'] = $saved['id']; $input['revision'] = $saved['revision']; $input['operation'] = 'prepare';
	wp_set_current_user( $users['player'] );
	$choices = $ok( ps_pen_paper_table_state( $round, true ), 'Load player action choices' )['own_action_choices'];
	$check( 1 === count( $choices ) && $saved['id'] === $choices[0]['id'] && 'Sprung über den Graben' === $choices[0]['name'] &&
		array( 'id', 'name', 'variants', 'issue' ) === array_keys( $choices[0] ), 'Published action choices are missing or expose physics internals.' );
	$action_id = wp_generate_uuid4();
	$action_input = array( 'operation' => 'action_submit', 'action_id' => $action_id, 'target' => 0, 'item' => '',
		'rule_id' => $saved['id'], 'variant' => '', 'description' => 'Ich springe über den Graben.' );
	$table_request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $round_id . '/table' );
	$table_request->set_param( 'id', $round_id ); $table_request->set_param( 'scope_epoch', $config['epoch'] );
	$table_request->set_header( 'Content-Type', 'application/json' ); $table_request->set_body( wp_json_encode( $action_input ) );
	$table_response = $ok( ps_pen_paper_table_request( $table_request ), 'Submit a player action' )->get_data();
	$check( 1 === count( $table_response['action_requests'] ) && null === $table_response['action_requests'][0]['decision'],
		'The player action was not persisted as pending.' );
	$check( $saved['id'] === $table_response['action_requests'][0]['request']['rule_id'] &&
		'Sprung über den Graben' === $table_response['action_requests'][0]['request']['rule_name'],
		'The selected physics rule was not recorded with the action.' );
	$check( is_wp_error( ps_pen_paper_table_request( $table_request ) ), 'The same player action ID was accepted twice.' );
	unset( $action_input['rule_id'], $action_input['variant'] );
	$action_input['action'] = array( 'kind' => 'jump', 'tags' => array( 'Bewegung' ) );
	wp_set_current_user( $users['gm'] );
	$action_config = $ok( $call( $round_id, 'round' ), 'Load player action in GM editor' );
	$check( $action_id === $action_config['actionRequests'][0]['id'], 'The GM editor did not receive the player action.' );
	$input['action_request_id'] = $action_id;
	$prepared = $ok( $call( $round_id, 'round', $input ), 'Prepare round rule' );
	$tokens[] = $prepared['token'];
	$second_preview = $ok( $call( $round_id, 'round', $input ), 'Prepare a competing action preview' );
	$tokens[] = $second_preview['token'];
	$check( 10 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'], 'Preview changed a shared resource.' );
	$input['operation'] = 'execute'; $input['token'] = $prepared['token'];
	$ok( $call( $round_id, 'round', $input ), 'Execute round rule' );
	$check( 8 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'], 'Confirmed execution did not update the shared resource exactly.' );
	$check( is_wp_error( $call( $round_id, 'round', $input ) ), 'A confirmed execution token was reused.' );
	$input['token'] = $second_preview['token'];
	$check( is_wp_error( $call( $round_id, 'round', $input ) ) &&
		8 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'],
		'A competing preview executed the same action twice.' );
	$decided = $ok( ps_pen_paper_table_action_lookup( $round, $action_id ), 'Read action decision' );
	$check( 'executed' === $decided['decision']['status'] && $prepared['token'] === $decided['decision']['execution_id'],
		'The action decision was not linked to its physics receipt.' );
	ob_start(); ps_pen_paper_render_journal( $round ); $action_journal = ob_get_clean();
	$check( false !== strpos( $action_journal, 'Ich springe über den Graben.' ) && false !== strpos( $action_journal, 'Übernommen' ),
		'The action request and its decision were not shown in the journal.' );
	wp_set_current_user( $users['player'] );
	$rejected_id = wp_generate_uuid4(); $action_input['action_id'] = $rejected_id;
	$ok( ps_pen_paper_table_action_submit( $round, $action_input ), 'Submit action for rejection' );
	$check( is_wp_error( ps_pen_paper_table_action_decide( $round, $rejected_id, 'rejected' ) ), 'A player rejected an action as GM.' );
	wp_set_current_user( $users['gm'] );
	$check( is_wp_error( ps_pen_paper_table_action_decide( $round, $rejected_id, 'withdrawn' ) ), 'The GM withdrew another player’s action.' );
	$input['operation'] = 'prepare'; $input['action_request_id'] = $rejected_id; unset( $input['token'] );
	$rejected_preview = $ok( $call( $round_id, 'round', $input ), 'Prepare action before rejection' ); $tokens[] = $rejected_preview['token'];
	$ok( ps_pen_paper_table_action_decide( $round, $rejected_id, 'rejected' ), 'Reject action' );
	$input['operation'] = 'execute'; $input['token'] = $rejected_preview['token'];
	$check( is_wp_error( $call( $round_id, 'round', $input ) ) &&
		8 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'],
		'A rejected action was executed or changed a resource.' );
	wp_set_current_user( $users['player'] );
	$withdrawn_id = wp_generate_uuid4(); $action_input['action_id'] = $withdrawn_id;
	$ok( ps_pen_paper_table_action_submit( $round, $action_input ), 'Submit action for withdrawal' );
	$ok( ps_pen_paper_table_action_decide( $round, $withdrawn_id, 'withdrawn' ), 'Withdraw action' );
	$check( is_wp_error( ps_pen_paper_table_action_decide( $round, $withdrawn_id, 'withdrawn' ) ), 'An action was withdrawn twice.' );
	$withdrawn = $ok( ps_pen_paper_table_action_lookup( $round, $withdrawn_id ), 'Read withdrawn action' );
	$check( 'withdrawn' === $withdrawn['decision']['status'], 'Withdrawal was not persisted.' );
	$revoked_id = wp_generate_uuid4(); $action_input['action_id'] = $revoked_id;
	$ok( ps_pen_paper_table_action_submit( $round, $action_input ), 'Submit action before membership revocation' );
	wp_set_current_user( $users['gm'] );
	$input['operation'] = 'prepare'; $input['action_request_id'] = $revoked_id; unset( $input['token'] );
	$revoked_preview = $ok( $call( $round_id, 'round', $input ), 'Prepare action before membership revocation' ); $tokens[] = $revoked_preview['token'];
	delete_post_meta( $source_id, '_pspp_player', (string) $users['player'] );
	try {
		$input['operation'] = 'execute'; $input['token'] = $revoked_preview['token'];
		$check( is_wp_error( $call( $round_id, 'round', $input ) ) &&
			8 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'],
			'An action executed after the submitter lost campaign membership.' );
	} finally {
		add_post_meta( $source_id, '_pspp_player', (string) $users['player'] );
	}
	$ok( ps_pen_paper_table_action_decide( $round, $revoked_id, 'rejected' ), 'Close revocation test action' );
	$events = $ok( ps_pen_paper_get_events( $round, 1 ), 'Load execution journal' );
	$receipts = array_filter( $events['events'], static function ( $event ) { return 'physics_executed' === $event['kind']; } );
	$check( 1 === count( $receipts ) && ps_pen_paper_valid_physics_execution_event( reset( $receipts ) ), 'Execution receipt did not replay.' );
	unset( $input['action_request_id'], $input['token'] );
	$input['operation'] = 'prepare';
	$prepared = $ok( $call( $round_id, 'round', $input ), 'Prepare second execution' ); $tokens[] = $prepared['token'];
	$campaign_config = $ok( $call( $round_id, 'campaign' ), 'Load campaign scope' );
	$campaign_program = $program; $campaign_program['name'] = 'Kampagnenregel';
	$campaign_program['steps'] = array( array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ) );
	$campaign_input = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $campaign_program,
		'revision' => $campaign_config['revision'] ) );
	$campaign_saved = $ok( $call( $round_id, 'campaign', $campaign_input ), 'Save campaign rule' );
	$input['operation'] = 'execute'; $input['token'] = $prepared['token'];
	$check( is_wp_error( $call( $round_id, 'round', $input ) ), 'Changed inherited rules did not invalidate a prepared execution.' );
	$document = ps_pen_paper_physics_campaign_document( $round, ps_pen_paper_universe_document( $world_id ) );
	$check( isset( $document['physics_programs'][ $saved['id'] ], $document['physics_programs'][ $campaign_saved['id'] ] ), 'Runtime did not compose campaign and round rules.' );
	$other_round = $ok( ps_pen_paper_create_play_round( $source, 'guided', 0, wp_generate_uuid4(), '0' ), 'Create sibling round' ); $parents[] = $other_round;
	$document = ps_pen_paper_physics_campaign_document( ps_pen_paper_get_campaign( $other_round ), ps_pen_paper_universe_document( $world_id ) );
	$check( isset( $document['physics_programs'][ $campaign_saved['id'] ] ) && ! isset( $document['physics_programs'][ $saved['id'] ] ), 'Round rules crossed sibling boundaries.' );
	$config = $ok( $call( $round_id, 'round' ), 'Reload round editor' );
	$check( isset( $config['programs'][ $campaign_saved['id'] ] ) &&
		! in_array( $campaign_saved['id'], $config['editablePrograms'], true ), 'Inherited rules were missing or editable in the child scope.' );
	$epoch_queries = 0;
	$count_composition_queries = static function ( $sql ) use ( &$epoch_queries ) {
		if ( false !== strpos( $sql, '_pspp_import_epoch' ) ) {
			$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS );
			foreach ( $trace as $index => $frame ) {
				if ( 'ps_pen_paper_scope_epoch' === ( $frame['function'] ?? null ) &&
					'ps_pen_paper_physics_campaign_document' === ( $trace[ $index + 1 ]['function'] ?? null ) ) {
					$epoch_queries++;
				}
			}
		}
		return $sql;
	};
	add_filter( 'query', $count_composition_queries );
	try {
		$round_context = $ok( ps_pen_paper_physics_editor_context( $round_id, 'round' ), 'Load optimized round context' );
		$round_queries = $epoch_queries;
		$epoch_queries = 0;
		$campaign_context = $ok( ps_pen_paper_physics_editor_context( $round_id, 'campaign' ), 'Load parent context' );
		$campaign_queries = $epoch_queries;
	} finally {
		remove_filter( 'query', $count_composition_queries );
	}
	$check( 2 === $round_queries && 3 === $campaign_queries,
		'The editor recomposed an unchanged physics document or skipped a required parent scope.' );
	$check( isset( $round_context['authoring']['physics_programs'][ $saved['id'] ], $round_context['authoring']['physics_programs'][ $campaign_saved['id'] ] ) &&
		isset( $campaign_context['authoring']['physics_programs'][ $campaign_saved['id'] ], $campaign_context['effective']['physics_programs'][ $saved['id'] ] ) &&
		! isset( $campaign_context['authoring']['physics_programs'][ $saved['id'] ] ),
		'Editor authoring and effective contexts crossed scope boundaries.' );
	$macro = $campaign_program; $macro['name'] = 'Rundenregel mit Basisbaustein';
	$macro['steps'] = array( array( 'type' => 'macro', 'id' => $campaign_saved['id'] ) );
	$macro_input = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $macro, 'revision' => $config['revision'] ) );
	$macro_saved = $ok( $call( $round_id, 'round', $macro_input ), 'Reuse an inherited campaign rule' );
	$macro_input['operation'] = 'preview'; $macro_input['program_id'] = $macro_saved['id']; $macro_input['revision'] = $macro_saved['revision'];
	$macro_result = $ok( $call( $round_id, 'round', $macro_input ), 'Preview inherited macro' );
	$check( 1 === $macro_result['value'], 'The inherited macro did not execute its shared calculation.' );
	$campaign_config = $ok( $call( $round_id, 'campaign' ), 'Reload campaign editor' );
	$macro['steps'][0]['id'] = $saved['id'];
	$check( is_wp_error( $call( $round_id, 'campaign', array_merge( $macro_input, array( 'operation' => 'save', 'program_id' => '',
		'program' => $macro, 'revision' => $campaign_config['revision'] ) ) ) ), 'A parent rule referenced a child-only rule.' );
	$config = $ok( $call( $round_id, 'round' ), 'Load editor for action visibility' );
	$private_program = $campaign_program; $private_program['name'] = 'Nur für die Spielleitung'; unset( $private_program['player_action'] );
	$private_saved = $ok( $call( $round_id, 'round', array_merge( $input, array( 'operation' => 'save', 'program_id' => '',
		'program' => $private_program, 'revision' => $config['revision'] ) ) ), 'Save private physics rule' );
	wp_set_current_user( $users['player'] );
	$visible = $ok( ps_pen_paper_table_state( $round, true ), 'Load published action choices' )['own_action_choices'];
	$check( in_array( $campaign_saved['id'], array_column( $visible, 'id' ), true ) &&
		! in_array( $private_saved['id'], array_column( $visible, 'id' ), true ), 'Private physics was exposed as a player action.' );
	$selected_action = array( 'operation' => 'action_submit', 'action_id' => wp_generate_uuid4(), 'target' => 0, 'item' => '',
		'rule_id' => $private_saved['id'], 'variant' => '', 'description' => 'Ein Versuch.' );
	$check( is_wp_error( ps_pen_paper_table_action_submit( $round, $selected_action ) ), 'An unpublished rule was accepted as an action.' );
	$selected_action['rule_id'] = $campaign_saved['id'];
	$ok( ps_pen_paper_table_action_submit( $round, $selected_action ), 'Submit inherited campaign action' );
	wp_set_current_user( $users['gm'] );
	$inherited_context = $ok( ps_pen_paper_physics_editor_context( $round_id, 'round' ), 'Load inherited action editor context' );
	$inherited_config = $ok( ps_pen_paper_physics_editor_config( $inherited_context, 'round', $campaign_saved['id'] ), 'Open inherited action' );
	$check( $inherited_config['inherited'] && ! in_array( $campaign_saved['id'], $inherited_config['editablePrograms'], true ),
		'An inherited action appeared editable in the round.' );
	$inherited_input = array( 'operation' => 'prepare', 'program_id' => $campaign_saved['id'], 'program' => $campaign_program,
		'revision' => $inherited_config['revision'], 'epoch' => $inherited_config['epoch'], 'result_type' => 'number',
		'participants' => array( 'actor' => $character_id, 'target' => 0 ) );
	$check( is_wp_error( $call( $round_id, 'round', $inherited_input ) ), 'An inherited rule was executable without its submitted action.' );
	$check( is_wp_error( $call( $round_id, 'round', array_merge( $inherited_input, array( 'operation' => 'save' ) ) ) ),
		'An inherited rule was editable in the round.' );
	$inherited_input['action_request_id'] = $selected_action['action_id'];
	$inherited_preview = $ok( $call( $round_id, 'round', $inherited_input ), 'Preview selected inherited action' );
	$tokens[] = $inherited_preview['token'];
	$inherited_input['operation'] = 'execute'; $inherited_input['token'] = $inherited_preview['token'];
	$ok( $call( $round_id, 'round', $inherited_input ), 'Confirm selected inherited action' );
	$check( 'executed' === ps_pen_paper_table_action_lookup( $round, $selected_action['action_id'] )['decision']['status'],
		'The inherited action was not recorded as executed.' );
	$reference = $ok( ps_pen_paper_campaign_physics_reference( $round ), 'Read GM rule reference' );
	$check( 'campaign' === $reference['scopes'][ $campaign_saved['id'] ] && 'round' === $reference['scopes'][ $saved['id'] ],
		'Rule reference lost rule provenance.' );
	$manual_trigger = 'b2000001-0000-4000-8000-000000000001';
	ob_start();
	ps_pen_paper_render_physics_reference_steps( array( array( 'type' => 'global', 'trigger' => $manual_trigger,
		'enabled' => true, 'priority' => 'before' ) ), $reference, array() );
	$manual_reference = ob_get_clean();
	$check( false !== strpos( $manual_reference, 'Physikregel manuell ausführen' ) &&
		false === strpos( $manual_reference, 'Makro manuell ausführen' ),
		'The rule reference exposed the legacy internal trigger label.' );
	ob_start(); ps_pen_paper_render_physics_rulebook( $round ); $handbook = ob_get_clean();
	$check( false !== strpos( $handbook, 'Sprung über den Graben' ) && false !== strpos( $handbook, 'Handelnde Figur' ) &&
		false !== strpos( $handbook, 'pspp-physics-rule-' . $campaign_saved['id'] ), 'Rule reference omitted effects or navigable macro references.' );
	ob_start(); ps_pen_paper_render_journal( $round ); $journal = ob_get_clean();
	$check( false !== strpos( $journal, 'Sprung über den Graben' ), 'Saved rules could not be displayed in the GM journal.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( ps_pen_paper_campaign_physics_reference( $round ) ), 'A player read the private GM rule reference.' );
	wp_set_current_user( $users['gm'] );
	$config = $ok( $call( $round_id, 'round' ), 'Reload rule revision after macro save' );
	$bad = $program; $bad['steps'][0]['operand'] = array( 'type' => 'source', 'value' => 'item:private:property:value' );
	$check( is_wp_error( $call( $round_id, 'round', array_merge( $input, array( 'operation' => 'preview', 'program' => $bad, 'revision' => $config['revision'] ) ) ) ), 'A free source bypassed the editor source permissions.' );
	$triggers = ps_pen_paper_physics_program_triggers( ps_pen_paper_universe_document( $world_id ) );
	$item_trigger = null;
	foreach ( $triggers as $key => $trigger ) { if ( 'item_use' === $trigger['event'] ) { $item_trigger = $key; break; } }
	$automatic = $program; $automatic['name'] = 'Automatische Rundenwirkung';
	array_unshift( $automatic['steps'], array( 'type' => 'global', 'enabled' => true, 'trigger' => $item_trigger, 'priority' => 'before' ) );
	$ok( $call( $round_id, 'round', array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $automatic, 'revision' => $config['revision'] ) ) ), 'Save automatic round rule' );
	wp_set_current_user( $users['player'] );
	$context = $ok( ps_pen_paper_adventure_physics_context( $round, $character_id ), 'Resolve event context' );
	$receipt = null;
	$ok( ps_pen_paper_adventure_action_transaction( $round, array_merge( array( $round_id, $character_id ), $context['locks'] ), $round_id,
		static function ( &$cache_ids ) use ( $round, $context, $character_id, &$receipt ) {
			$receipt = ps_pen_paper_execute_physics_game_event_locked( $round, $context['universe'], ps_pen_paper_record_post( $character_id ),
				$context['raw'], array( 'event' => 'item_use', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
					'success' => null, 'kind' => 'supply', 'categories' => array(), 'entry_tag' => null ), $context, $cache_ids );
			return is_wp_error( $receipt ) ? $receipt : 0;
		} ), 'Dispatch automatic player event' );
	$check( 6 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'] && is_array( $receipt ),
		'The normal player event did not execute its local rule exactly once.' );
	$narration_call = static function ( $user, $body ) use ( $round_id ) {
		wp_set_current_user( $user );
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $round_id . '/narration' );
		$request->set_param( 'id', $round_id ); $request->set_header( 'content-type', 'application/json' ); $request->set_body( wp_json_encode( $body ) );
		$response = ps_pen_paper_narration_request( $request );
		return is_wp_error( $response ) ? $response : $response->get_data();
	};
	$narration_trigger = null;
	foreach ( ps_pen_paper_physics_program_triggers( ps_pen_paper_universe_document( $world_id ) ) as $key => $trigger ) { if ( 'narration_choice' === $trigger['event'] ) { $narration_trigger = $key; break; } }
	$check( null !== $narration_trigger, 'The narration trigger is missing.' );
	wp_set_current_user( $users['gm'] );
	$config = $ok( $call( $round_id, 'round' ), 'Reload revision for narration rule' );
	$by_story = $program; $by_story['name'] = 'Erzählwirkung';
	array_unshift( $by_story['steps'], array( 'type' => 'global', 'enabled' => true, 'trigger' => $narration_trigger, 'priority' => 'before' ) );
	$ok( $call( $round_id, 'round', array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $by_story, 'revision' => $config['revision'] ) ) ), 'Save narration rule' );
	$before_value = ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'];
	$story = $ok( $narration_call( $users['gm'], array( 'operation' => 'publish', 'text' => 'Ein Graben.', 'choices' => array( 'Springen | Mut' ), 'reply' => false ) ), 'Publish narration' );
	$pick = $story['narration']['choices'][0]['id'];
	wp_set_current_user( $users['gm'] );
	$written = 0;
	$wrong_actor = ps_pen_paper_apply_table_event( $round, 'narration_choice', array(),
		static function () use ( &$written ) { $written++; return 0; }, 0, $users['player'] );
	$check( is_wp_error( $wrong_actor ) && 'table_event_actor_unavailable' === $wrong_actor->get_error_code() &&
		0 === $written && $before_value === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'],
		'A narration choice used another user’s actor or wrote an event.' );
	$ok( $narration_call( $users['player'], array( 'operation' => 'respond', 'narration_id' => $story['narration']['id'], 'choice_id' => $pick ) ), 'Choose narration option' );
	$after_value = ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'];
	$check( $after_value !== $before_value, 'A narration choice did not trigger its physics rule.' );
	$check( is_wp_error( $narration_call( $users['player'], array( 'operation' => 'respond', 'narration_id' => $story['narration']['id'], 'choice_id' => wp_generate_uuid4() ) ) ), 'A different choice was accepted after the first.' );
	$ok( $narration_call( $users['player'], array( 'operation' => 'respond', 'narration_id' => $story['narration']['id'], 'choice_id' => $pick ) ), 'Repeated choice failed.' );
	$check( ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'] === $after_value, 'A repeated choice triggered physics twice.' );
	$world_document = ps_pen_paper_universe_document( $world_id );
	foreach ( array( 'map_ping', 'map_marker' ) as $table_event ) {
		$table_trigger = null;
		foreach ( ps_pen_paper_physics_program_triggers( $world_document ) as $key => $trigger ) { if ( $table_event === $trigger['event'] ) { $table_trigger = $trigger; break; } }
		$check( null !== $table_trigger, 'The ' . $table_event . ' trigger is missing.' );
		$table_context = array( 'event' => $table_event, 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
			'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null );
		$check( true === ps_pen_paper_physics_trigger_matches_event( $table_trigger, ps_pen_paper_physics_event_tags( $world_document ), $table_context ),
			$table_event . ' trigger did not match its game event.' );
		wp_set_current_user( $users['gm'] );
		$written = 0;
		$ok( ps_pen_paper_apply_table_event( $round, $table_event, array(), static function () use ( &$written ) { $written++; return 0; } ), 'Dispatch ' . $table_event );
		$check( 1 === $written, $table_event . ' was not recorded exactly once.' );
	}
	$round_rules = get_post_meta( $round_id, '_pspp_rules', true );
	$incompatible_rules = $round_rules;
	$incompatible_rules['fields'] = array();
	update_post_meta( $round_id, '_pspp_rules', $incompatible_rules );
	try {
		$written = 0;
		$conflict = ps_pen_paper_apply_table_event( $round, 'map_ping', array(), static function () use ( &$written ) { $written++; return 0; } );
		$check( is_wp_error( $conflict ) && 'physics_conflict' === $conflict->get_error_code() && 0 === $written,
			'An incompatible physics context silently recorded the map event.' );
	} finally {
		update_post_meta( $round_id, '_pspp_rules', $round_rules );
	}
	foreach ( array( '_pspp_universe_link', '_pspp_play_round' ) as $meta_key ) {
		$before_meta = get_post_meta( $round_id, $meta_key, true );
		update_post_meta( $round_id, $meta_key, array( 'revision' => -1 ) );
		try {
			$written = 0;
			$result = ps_pen_paper_apply_table_event( $round, 'map_ping', array(), static function () use ( &$written ) { $written++; return 0; } );
			$check( is_wp_error( $result ) && 0 === $written, 'A damaged ' . $meta_key . ' silently recorded the map event.' );
		} finally {
			update_post_meta( $round_id, $meta_key, $before_meta );
		}
	}
	wp_set_current_user( $users['world'] );
	$universe_config = $ok( $call( $round_id, 'universe' ), 'Open universe scope as universe owner' );
	$ok( $call( $round_id, 'universe', array_merge( $campaign_input, array( 'program_id' => '', 'revision' => $universe_config['revision'] ) ) ), 'Save universe rule from the table' );
	$check( 1 === count( ps_pen_paper_universe_document( $world_id )['physics_programs'] ), 'Universe scope did not persist at the universe.' );
	$meta_record = array( 'type' => 'pspp_campaign', 'parent_id' => 0 );
	$check( ps_pen_paper_prepare_import_validate_known( '_pspp_physics', ps_pen_paper_scoped_physics( $round_id ), $meta_record, array() ),
		'Scoped rules did not pass backup validation.' );
	$cyclic = ps_pen_paper_scoped_physics( $round_id );
	$cyclic['programs'][ $macro_saved['id'] ]['steps'][0]['id'] = $macro_saved['id'];
	$check( ! ps_pen_paper_prepare_import_validate_known( '_pspp_physics', $cyclic, $meta_record, array() ),
		'Backup validation accepted a recursive local rule.' );
	wp_set_current_user( $users['gm'] );
	$export = $ok( ps_pen_paper_export_campaign( $round_id, 'local' ), 'Export inherited rule dependencies' );
	$records = array_column( $export['payload']['records'], null, 'id' );
	$exported = ps_pen_paper_export_meta( $records[ $round_id ], '_pspp_physics' );
	$check( ! isset( $records[ $source->ID ] ) && isset( $exported['programs'][ $campaign_saved['id'] ], $exported['programs'][ $macro_saved['id'] ] ) &&
		ps_pen_paper_physics_programs_valid( array_merge( ps_pen_paper_universe_document( $world_id )['physics_programs'], $exported['programs'] ) ),
		'Round export lost an inherited macro or included unrelated source campaign data.' );
	$plain_id = $ok( wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private',
		'post_author' => $users['gm'], 'post_title' => 'Written rules without physics' ), true ), 'Create independent handbook' );
	$parents[] = $plain_id; $plain = ps_pen_paper_get_campaign( $plain_id );
	$text_rule = array( 'name' => 'Freie Entscheidung', 'text' => 'Die Spielleitung entscheidet über Sonderfälle.',
		'category' => '', 'visibility' => 'group', 'physics' => array() );
	$ok( ps_pen_paper_save_rulebook_entry( $plain, 'entries', '', $text_rule, '0' ), 'Save a text-only rule without a universe' );
	$check( ! ps_pen_paper_get_universe_link( $plain_id )['universe_id'] && ! ps_pen_paper_scoped_physics( $plain_id )['programs'],
		'A written rule required or created physics.' );
	$ok( ps_pen_paper_save_rulebook_entry( $source, 'categories', '', array( 'name' => 'Bewegung', 'parent' => '' ), '0' ), 'Create rule category' );
	$book = ps_pen_paper_rulebook_document( $source_id ); $category = array_key_first( $book['categories'] );
	$ok( ps_pen_paper_save_rulebook_entry( $source, 'categories', '', array( 'name' => 'Sprünge', 'parent' => $category ), '1' ), 'Create nested category' );
	$book = ps_pen_paper_rulebook_document( $source_id ); $subcategory = array_key_last( $book['categories'] );
	$check( is_wp_error( ps_pen_paper_save_rulebook_entry( $source, 'categories', $category,
		array( 'name' => 'Zyklus', 'parent' => $subcategory ), '2' ) ), 'Category cycle was accepted.' );
	$ok( ps_pen_paper_save_rulebook_entry( $source, 'categories', $category, array( 'name' => 'Fortbewegung', 'parent' => '' ), '2' ), 'Rename category' );
	$text_rule['category'] = $subcategory; $text_rule['physics'] = array( $saved['id'] );
	$check( is_wp_error( ps_pen_paper_save_rulebook_entry( $source, 'entries', '', $text_rule, '3' ) ), 'Parent handbook linked child physics.' );
	$text_rule['physics'] = array( $campaign_saved['id'] );
	$ok( ps_pen_paper_save_rulebook_entry( $source, 'entries', '', $text_rule, '3' ), 'Link optional physics' );
	$book = ps_pen_paper_rulebook_document( $source_id ); $written_id = array_key_first( $book['entries'] );
	$check( 'Fortbewegung / Sprünge' === ps_pen_paper_rulebook_category_path( $book['categories'], $subcategory ) &&
		isset( $book['categories'][ $category ] ), 'A category rename changed its identity or hierarchy.' );
	$ok( ps_pen_paper_save_rulebook_entry( $round, 'categories', '', array( 'name' => 'Geheime Kategorie', 'parent' => '' ), '0' ), 'Create private rule category' );
	$private_category = array_key_first( ps_pen_paper_rulebook_document( $round_id )['categories'] );
	$text_rule['name'] = 'Geheime SL-Ausnahme'; $text_rule['category'] = $private_category; $text_rule['visibility'] = 'gm';
	$ok( ps_pen_paper_save_rulebook_entry( $round, 'entries', '', $text_rule, '1' ), 'Save GM-only rule' );
	$check( is_wp_error( ps_pen_paper_save_rulebook_entry( $round, 'entries', '', $text_rule, '0' ) ), 'Stale handbook edit succeeded.' );
	ob_start(); ps_pen_paper_render_game_rulebook( $round ); $handbook = ob_get_clean();
	$check( false !== strpos( $handbook, 'Geheime SL-Ausnahme' ) && false !== strpos( $handbook, 'Kampagnenregel' ) &&
		false !== strpos( $handbook, $round_id . ':' . $private_category ),
		'GM handbook lost inherited physics names or private rules.' );
	ob_start(); ps_pen_paper_render_journal( $round ); $journal = ob_get_clean();
	$check( false !== strpos( $journal, 'Geheime SL-Ausnahme' ), 'Written rule journal did not render.' );
	wp_set_current_user( $users['player'] );
	ob_start(); ps_pen_paper_render_game_rulebook( $round ); $handbook = ob_get_clean();
	$check( false !== strpos( $handbook, 'Freie Entscheidung' ) && false === strpos( $handbook, 'Geheime SL-Ausnahme' ) &&
		false === strpos( $handbook, 'Geheime Kategorie' ) && false === strpos( $handbook, $round_id . ':' . $private_category ) &&
		false !== strpos( $handbook, 'data-written-rule-categories="' . $source_id . ':' . $category . ' ' . $source_id . ':' . $subcategory . '"' ) &&
		false !== strpos( $handbook, 'value="' . $source_id . ':' . $category . '"' ) &&
		false !== strpos( $handbook, 'value="' . $source_id . ':' . $subcategory . '"' ) &&
		false === strpos( $handbook, 'rulebook_text' ), 'Player handbook hid shared text or exposed GM data/forms.' );
	$check( is_wp_error( ps_pen_paper_save_rulebook_entry( $round, 'entries', '', $text_rule, '1' ) ), 'Player changed a written rule.' );
	wp_set_current_user( $users['gm'] );
	$export = $ok( ps_pen_paper_export_campaign( $round_id, 'local' ), 'Export written rules' );
	$records = array_column( $export['payload']['records'], null, 'id' );
	$exported_book = ps_pen_paper_export_meta( $records[ $round_id ], '_pspp_rulebook' );
	$check( isset( $exported_book['entries'][ $written_id ], $exported_book['categories'][ $subcategory ] ) &&
		ps_pen_paper_prepare_import_validate_known( '_pspp_rulebook', $exported_book, $meta_record, array() ),
		'Round backup lost inherited written rules/categories or rejected their document.' );
	$event = ps_pen_paper_get_events( $round, 1 )['events'][0];
	$check( 'rulebook_saved' === $event['kind'] && ps_pen_paper_prepare_import_event_snapshot_valid(
		$event['kind'], $event['after'], $event, $meta_record, array() ), 'Written rule event failed backup validation.' );

	wp_set_current_user( $users['world'] ); $world = ps_pen_paper_get_universe( $world_id );
	$universe_text = array( 'name' => 'Universumsgrundsatz', 'text' => 'Auch ohne Automatik entscheidet die Spielleitung.',
		'category' => '', 'visibility' => 'group', 'physics' => array() );
	$ok( ps_pen_paper_save_rulebook_entry( $world, 'entries', '', $universe_text, '0' ), 'Save independent universe handbook' );
	$ok( ps_pen_paper_save_equipment_schema( $world, array( 'slots' => '', 'rarities' => 'normal | Normal | #abcdef' ), '0' ), 'Configure inventory rarity' );
	$item_id = $ok( ps_pen_paper_save_item( $world, 0, array( 'name' => 'Stock', 'description' => '', 'kind' => 'supply',
		'rarity' => 'normal', 'binding' => 'tradeable', 'properties' => '', 'bonuses' => array() ), '0' ), 'Create stock template' );
	$item_tag = ps_pen_paper_get_item( $world, $item_id )['item']['entry_tag'];
	$unavailable_item = $ok( ps_pen_paper_save_item( $world, 0, array( 'name' => 'Nicht am Tisch', 'description' => '', 'kind' => 'supply',
		'rarity' => 'normal', 'binding' => 'tradeable', 'properties' => '', 'bonuses' => array() ), '0' ), 'Create unavailable catalogue template' );
	$unavailable_tag = ps_pen_paper_get_item( $world, $unavailable_item )['item']['entry_tag'];
	$ok( ps_pen_paper_save_gear( $world, $base_id, 'grant_item', array( 'item_id' => (string) $item_id, 'item_revision' => '1' ), '0', 'profile' ), 'Grant actual stock instance' );
	$owner_config = $ok( $call( $round_id, 'universe' ), 'Apply table restrictions to universe owner' );
	$check( ! $owner_config['index']['items'] && ! in_array( 'actor:inventory:entry:' . $unavailable_tag,
		array_column( $owner_config['index']['symbols'], 'value' ), true ), 'Universe owner bypassed table availability restrictions.' );
	wp_set_current_user( $users['gm'] ); $config = $ok( $call( $round_id, 'round' ), 'Load table inventory sources' );
	$inventory_symbol = null;
	foreach ( $config['index']['symbols'] as $candidate ) {
		if ( 'actor:inventory:entry:' . $item_tag === $candidate['value'] ) { $inventory_symbol = $candidate['id']; }
	}
	$check( is_string( $inventory_symbol ) && ! $config['index']['items'], 'Actual inventory source missing or templates exposed at table.' );
	$jump = $campaign_program; $jump['name'] = 'Sprung mit optionaler Ausrüstung';
	$jump['steps'] = array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 3 ) ),
		array( 'type' => 'variable', 'name' => 'basis' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $inventory_symbol ) ),
		array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => true ),
			'then' => array(
				array( 'type' => 'value', 'operand' => array( 'type' => 'variable', 'value' => 'basis' ) ),
				array( 'type' => 'math', 'operator' => 'multiply', 'operand' => array( 'type' => 'literal', 'value' => 2 ), 'rounding' => 'down' ),
			), 'else' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'variable', 'value' => 'basis' ) ) ) ),
	);
	$jump_input = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $jump, 'revision' => $config['revision'] ) );
	$jump_saved = $ok( $call( $round_id, 'round', $jump_input ), 'Save inventory condition' );
	$jump_input['program_id'] = $jump_saved['id']; $jump_input['revision'] = $jump_saved['revision']; $jump_input['operation'] = 'prepare';
	$jump_preview = $ok( $call( $round_id, 'round', $jump_input ), 'Prepare inventory-dependent result' ); $tokens[] = $jump_preview['token'];
	$check( 6 === $jump_preview['result']['result']['value'], 'Possession did not double jump distance.' );
	$gear = ps_pen_paper_gear_state( $base_id ); $empty_gear = $gear; $empty_gear['revision']++; $empty_gear['active']['items'] = array();
	update_post_meta( $base_id, '_pspp_gear', $empty_gear );
	$jump_input['operation'] = 'execute'; $jump_input['token'] = $jump_preview['token'];
	$check( is_wp_error( $call( $round_id, 'round', $jump_input ) ), 'Inventory changes did not invalidate confirmation.' );
	$jump_input['operation'] = 'preview';
	$without_stock = $ok( $call( $round_id, 'round', $jump_input ), 'Evaluate saved condition after removing the item' );
	$check( 3 === $without_stock['value'], 'A saved possession condition did not become false after removal.' );
	update_post_meta( $base_id, '_pspp_gear', $gear );
	$jump_input['operation'] = 'prepare';
	$jump_preview = $ok( $call( $round_id, 'round', $jump_input ), 'Reprepare actual inventory' ); $tokens[] = $jump_preview['token'];
	$jump_input['operation'] = 'execute'; $jump_input['token'] = $jump_preview['token'];
	$ok( $call( $round_id, 'round', $jump_input ), 'Confirm inventory-dependent result' );
	$receipt_event = ps_pen_paper_get_events( $round, 1 )['events'][0];
	$check( 12 === $receipt_event['physics']['version'] && ps_pen_paper_valid_physics_execution_event( $receipt_event ),
		'Frozen inventory receipt did not replay.' );
	$tampered = $receipt_event; $tampered['physics']['runtime_context']['actors']['actor']['gear']['active']['items'] = array();
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'Replay accepted forged inventory facts.' );
	wp_update_post( array( 'ID' => $item_id, 'post_status' => 'trash' ) );
	$jump_input['operation'] = 'preview';
	$check( 6 === $ok( $call( $round_id, 'round', $jump_input ), 'Read actual instance after template retirement' )['value'],
		'A retired catalogue entry hid an existing inventory instance.' );
	wp_update_post( array( 'ID' => $item_id, 'post_status' => 'private' ) );

	$map_input = array( 'title' => 'Rasterkontext', 'text' => '', 'secret' => 'Nicht im Beleg', 'grid' => '50', 'tokens' => array(
		array( 'id' => '', 'name' => 'Ausgangspunkt', 'type' => 'object', 'color' => '#123456', 'owner_id' => '0', 'x' => '0', 'y' => '0' ),
		array( 'id' => '', 'name' => 'Ziel', 'type' => 'npc', 'color' => '#654321', 'owner_id' => '0', 'x' => '21', 'y' => '40' ),
	) );
	$scene_id = $ok( ps_pen_paper_save_scene( $round, 0, $map_input, '0' ), 'Create generic object/NPC markers' );
	$ok( ps_pen_paper_publish_scene( $round, $scene_id, '1', 'confirmed' ), 'Publish marker scene' );
	$ok( ps_pen_paper_select_scene( $round, $scene_id, '0' ), 'Select marker scene' );
	$scene = ps_pen_paper_get_scene( $round, $scene_id );
	$config = $ok( $call( $round_id, 'round' ), 'Load generic map sources' ); $distance_symbol = null;
	foreach ( $config['index']['symbols'] as $candidate ) { if ( 'table:map:distance100' === $candidate['value'] ) { $distance_symbol = $candidate['id']; } }
	$distance_program = $campaign_program; $distance_program['name'] = 'Abstand zwischen zwei Markern';
	$distance_program['steps'] = array( array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $distance_symbol ) ) );
	$map_request = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $distance_program,
		'revision' => $config['revision'], 'participants' => array( 'actor' => 0, 'target' => 0 ),
		'map_tokens' => array( 'actor' => $scene['published']['tokens'][0]['id'], 'target' => $scene['published']['tokens'][1]['id'] ) ) );
	$map_saved = $ok( $call( $round_id, 'round', $map_request ), 'Save generic distance rule' );
	$map_request['program_id'] = $map_saved['id']; $map_request['revision'] = $map_saved['revision']; $map_request['operation'] = 'prepare';
	$missing_marker = $map_request; $missing_marker['map_tokens']['target'] = '';
	$check( is_wp_error( $call( $round_id, 'round', $missing_marker ) ), 'Distance silently chose an unspecified target marker.' );
	$missing_marker['map_tokens']['target'] = wp_generate_uuid4();
	$check( is_wp_error( $call( $round_id, 'round', $missing_marker ) ), 'Distance accepted a marker outside the published scene.' );
	$map_preview = $ok( $call( $round_id, 'round', $map_request ), 'Prepare explicit generic markers' ); $tokens[] = $map_preview['token'];
	$check( 700 === $map_preview['result']['result']['value'], 'Raster distance or percentage/pixel conversion is incorrect.' );
	$map_request['operation'] = 'execute'; $map_request['token'] = $map_preview['token'];
	$ok( $call( $round_id, 'round', $map_request ), 'Confirm map calculation without player-owned markers' );
	$map_receipt = ps_pen_paper_get_events( $round, 1 )['events'][0];
	$check( ps_pen_paper_valid_physics_execution_event( $map_receipt ) && false === strpos( wp_json_encode( $map_receipt ), 'Nicht im Beleg' ),
		'Map receipt did not replay or exposed unpublished text.' );
	$map_request['operation'] = 'prepare'; $map_preview = $ok( $call( $round_id, 'round', $map_request ), 'Prepare marker mutation check' ); $tokens[] = $map_preview['token'];
	foreach ( $map_input['tokens'] as $i => &$token ) { $token['id'] = $scene['published']['tokens'][ $i ]['id']; } unset( $token );
	$map_input['tokens'][1]['x'] = '21.01';
	$ok( ps_pen_paper_save_scene( $round, $scene_id, $map_input, '2' ), 'Move draft marker' );
	$ok( ps_pen_paper_publish_scene( $round, $scene_id, '3', 'confirmed' ), 'Publish moved marker' );
	$map_request['operation'] = 'execute'; $map_request['token'] = $map_preview['token'];
	$check( is_wp_error( $call( $round_id, 'round', $map_request ) ), 'Published marker movement did not invalidate confirmation.' );
	$map_request['operation'] = 'preview';
	$check( 701 === $ok( $call( $round_id, 'round', $map_request ), 'Check exact upward rounding' )['value'], 'Fractional grid distance was rounded down.' );
	$config = $ok( $call( $round_id, 'round' ), 'Reload for automatic inventory rule' );
	$automatic_inventory = $jump; $automatic_inventory['name'] = 'Inventarbedingung im Spielereignis';
	array_unshift( $automatic_inventory['steps'], array( 'type' => 'global', 'enabled' => true, 'trigger' => $item_trigger, 'priority' => 'before' ) );
	$auto_saved = $ok( $call( $round_id, 'round', array_merge( $jump_input, array( 'operation' => 'save', 'program_id' => '',
		'program' => $automatic_inventory, 'revision' => $config['revision'] ) ) ), 'Save automatic inventory condition' );
	wp_set_current_user( $users['player'] );
	$context = $ok( ps_pen_paper_adventure_physics_context( $round, $character_id ), 'Resolve automatic inventory context' );
	$auto_physics = null;
	$ok( ps_pen_paper_adventure_action_transaction( $round, array_merge( array( $round_id, $character_id ), $context['locks'] ), $round_id,
		static function ( &$cache_ids ) use ( $round, $context, $character_id, &$auto_physics ) {
			$auto_physics = ps_pen_paper_execute_physics_game_event_locked( $round, $context['universe'], ps_pen_paper_record_post( $character_id ),
				$context['raw'], array( 'event' => 'item_use', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
					'success' => null, 'kind' => 'supply', 'categories' => array(), 'entry_tag' => null ), $context, $cache_ids );
			return is_wp_error( $auto_physics ) ? $auto_physics : 0;
		} ), 'Dispatch automatic event with real inventory' );
	$auto_runs = array_column( $auto_physics['sequence']['global_runs'], 'result', 'id' );
	$check( 12 === $auto_physics['version'] && 6 === $auto_runs[ $auto_saved['id'] ]['value'],
		'Automatic events did not use the same frozen inventory context as manual execution.' );
	wp_set_current_user( $users['gm'] );
	$archive = $ok( ps_pen_paper_export_campaign( $round_id, 'local' ), 'Export context-aware receipts and written rules' );
	$parsed = $ok( ps_pen_paper_parse_import( wp_json_encode( $archive, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ), 'Parse connected engine backup' );
	$report = ps_pen_paper_import_documents( $parsed );
	$check( ! $report['conflicts'], 'Connected engine documents failed import validation: ' . implode( ' | ', $report['conflicts'] ) );
	wp_set_current_user( $users['world'] );
	$complete = $ok( ps_pen_paper_export_campaign( $source_id, 'complete' ), 'Export complete written-rule universe' );
	$complete_records = array_column( $complete['payload']['records'], null, 'id' );
	$universe_book = ps_pen_paper_export_meta( $complete_records[ $world_id ], '_pspp_rulebook' );
	$check( $universe_book === ps_pen_paper_rulebook_document( $world_id ), 'Complete backup lost universe written rules.' );
	$parsed = $ok( ps_pen_paper_parse_import( wp_json_encode( $complete, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ), 'Parse complete rulebook backup' );
	$report = ps_pen_paper_import_documents( $parsed );
	$check( ! $report['conflicts'], 'Universe rulebook documents failed import validation: ' . implode( ' | ', $report['conflicts'] ) );
	wp_set_current_user( $users['gm'] );
	$schema_input = array( 'slots' => 'grip | Griff | supply', 'rarities' => 'normal | Normal | #abcdef' );
	$ok( ps_pen_paper_save_equipment_schema( $source, $schema_input, '0' ), 'Configure campaign workshop' );
	$ok( ps_pen_paper_save_equipment_schema( $round, $schema_input, '0' ), 'Configure round workshop' );
	$local_item_input = array( 'name' => 'Improvisierter Hebel', 'description' => '', 'kind' => 'supply',
		'rarity' => 'normal', 'binding' => 'tradeable', 'properties' => 'Reichweite | 7', 'tags' => 'improvisiert', 'bonuses' => array() );
	$campaign_item = $ok( ps_pen_paper_save_item( $source, 0, $local_item_input, '0' ), 'Create campaign-local item' );
	$local_item_input['name'] = 'Nur dieser Tisch';
	$round_item = $ok( ps_pen_paper_save_item( $round, 0, $local_item_input, '0' ), 'Create round-local item' );
	$round_catalogue = $ok( ps_pen_paper_item_catalogue( $round ), 'Read inherited workshop catalogue' );
	$sibling_catalogue = $ok( ps_pen_paper_item_catalogue( ps_pen_paper_get_campaign( $other_round ) ), 'Read sibling catalogue' );
	$check( isset( $round_catalogue[ $campaign_item ], $round_catalogue[ $round_item ], $sibling_catalogue[ $campaign_item ] ) &&
		! isset( $sibling_catalogue[ $round_item ] ), 'Workshop templates did not respect chosen scopes.' );
	$check( ! isset( $ok( ps_pen_paper_item_catalogue( $world, true ), 'Read universe catalogue' )[ $campaign_item ] ), 'Local template leaked into the universe catalogue.' );
	$npc_input = array( 'kind' => 'enemy', 'name' => 'Spontanes Wesen', 'description' => '', 'secret' => '',
		'properties' => '', 'values' => 'Kraft | 9', 'scene_id' => '0', 'tags' => 'improvisiert' );
	$npc_id = $ok( ps_pen_paper_save_npc( $round, 0, $npc_input, '0' ), 'Create spontaneous tagged bestiary figure' );
	$check( 'figure' === ps_pen_paper_get_npc( $round, $npc_id )['status'], 'Spontaneous figure was promoted to a universe template.' );
	$map_call = static function ( $body ) use ( $round_id ) {
		$request = new WP_REST_Request( 'POST', '/ps-pen-paper/v1/campaigns/' . $round_id . '/map' );
		$request->set_param( 'id', $round_id ); $request->set_header( 'X-PSPP-View', 'lead' );
		$request->set_header( 'Content-Type', 'application/json' ); $request->set_body( wp_json_encode( $body ) );
		return ps_pen_paper_map_request( $request );
	};
	$map_state = $ok( ps_pen_paper_map_state( $round ), 'Load active map for NPC target' )['scene'];
	$map_body = array( 'operation' => 'figure_add', 'scene_id' => $map_state['id'], 'revision' => $map_state['revision'],
		'publication' => $map_state['publication'], 'x' => 5000, 'y' => 5000, 'entity_id' => $npc_id, 'visible' => false );
	$placed_npc = $ok( $map_call( $map_body ), 'Place hidden NPC' )->get_data()['scene'];
	$npc_token = end( $placed_npc['tokens'] );
	$npc_action = array( 'operation' => 'action_submit', 'action_id' => wp_generate_uuid4(), 'target' => $npc_id, 'item' => '',
		'rule_id' => '', 'variant' => '', 'description' => 'Ich spreche die Wache an.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( ps_pen_paper_table_action_submit( $round, $npc_action ) ), 'A hidden NPC was accepted as an action target.' );
	wp_set_current_user( $users['gm'] );
	$map_body = array( 'operation' => 'figure_visibility', 'scene_id' => $placed_npc['id'], 'revision' => $placed_npc['revision'],
		'publication' => $placed_npc['publication'], 'x' => 0, 'y' => 0, 'token_id' => $npc_token['id'], 'visible' => true );
	$revealed_npc = $ok( $map_call( $map_body ), 'Reveal NPC' )->get_data()['scene'];
	wp_set_current_user( $users['player'] );
	$ok( ps_pen_paper_table_action_submit( $round, $npc_action ), 'Submit action targeting visible NPC' );
	wp_set_current_user( $users['gm'] );
	$npc_action_config = $ok( $call( $round_id, 'round' ), 'Load targeted action in GM editor' );
	$npc_action_request = array( 'operation' => 'prepare', 'program_id' => $macro_saved['id'],
		'program' => $npc_action_config['programs'][ $macro_saved['id'] ], 'revision' => $npc_action_config['revision'],
		'epoch' => $npc_action_config['epoch'], 'result_type' => 'number', 'action_request_id' => $npc_action['action_id'],
		'participants' => array( 'actor' => $character_id, 'target' => $npc_id ) );
	$npc_action_preview = $ok( $call( $round_id, 'round', $npc_action_request ), 'Prepare action against the actual NPC' );
	$tokens[] = $npc_action_preview['token'];
	$npc_action_request['operation'] = 'execute'; $npc_action_request['token'] = $npc_action_preview['token'];
	$ok( $call( $round_id, 'round', $npc_action_request ), 'Confirm action against the actual NPC' );
	$npc_action_result = $ok( ps_pen_paper_table_action_lookup( $round, $npc_action['action_id'] ), 'Read targeted action decision' );
	$check( 'executed' === $npc_action_result['decision']['status'], 'NPC-targeted action was not decided through physics.' );
	$current_map = $ok( ps_pen_paper_map_state( $round ), 'Reload map before placing an interactive object' )['scene'];
	$object_placed = $ok( $map_call( array( 'operation' => 'figure_add', 'scene_id' => $current_map['id'],
		'revision' => $current_map['revision'], 'publication' => $current_map['publication'],
		'x' => 6500, 'y' => 5000, 'entity_id' => $round_item, 'visible' => true ) ), 'Place a visible physics target object' )->get_data()['scene'];
	$object_token = end( $object_placed['tokens'] );
	$object_program_config = $ok( $call( $round_id, 'round' ), 'Load object physics symbols' );
	$object_property_symbol = null;
	foreach ( $object_program_config['index']['symbols'] as $candidate ) {
		if ( 'source' === $candidate['kind'] && 'target:map:object:property:Reichweite' === $candidate['value'] ) {
			$object_property_symbol = $candidate['id']; break;
		}
	}
	$check( is_string( $object_property_symbol ), 'A numeric map-object property was missing from the physics editor.' );
	$object_program = array( 'version' => 2, 'name' => 'Objektwirkung', 'description' => 'Verändert den Zustand des gewählten Kartenobjekts.',
		'steps' => array(
			array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
			array( 'type' => 'effect', 'target' => $object_property_symbol, 'operator' => 'add' ),
		), 'player_action' => true );
	$object_program_saved = $ok( $call( $round_id, 'round', array( 'operation' => 'save', 'program_id' => '',
		'program' => $object_program, 'revision' => $object_program_config['revision'], 'epoch' => $object_program_config['epoch'] ) ),
		'Save player action that changes an object through physics' );
	$object_action = array( 'operation' => 'action_submit', 'action_id' => wp_generate_uuid4(), 'target' => 0,
		'target_token' => $object_token['id'], 'item' => '', 'rule_id' => $object_program_saved['id'],
		'variant' => '', 'description' => 'Ich untersuche den Gegenstand.' );
	wp_set_current_user( $users['player'] );
	$ok( ps_pen_paper_table_action_submit( $round, $object_action ), 'Submit a visible map object as the player-action target' );
	wp_set_current_user( $users['gm'] );
	$object_action_config = $ok( $call( $round_id, 'round' ), 'Load submitted object action' );
	$object_action_request = array( 'operation' => 'prepare', 'program_id' => $object_program_saved['id'],
		'program' => $object_action_config['programs'][ $object_program_saved['id'] ],
		'revision' => $object_action_config['revision'], 'epoch' => $object_action_config['epoch'],
		'result_type' => 'number', 'action_request_id' => $object_action['action_id'],
		'participants' => array( 'actor' => $character_id, 'target' => 0 ),
		'map_tokens' => array( 'actor' => '', 'target' => $object_token['id'] ) );
	$object_action_preview = $ok( $call( $round_id, 'round', $object_action_request ), 'Prepare real object effect through physics' );
	$tokens[] = $object_action_preview['token'];
	$object_action_request['operation'] = 'execute'; $object_action_request['token'] = $object_action_preview['token'];
	$ok( $call( $round_id, 'round', $object_action_request ), 'Execute real object effect through physics' );
	$object_after = ps_pen_paper_get_scene( $round, $object_placed['id'] );
	$object_after_tokens = array_column( $object_after['published']['tokens'], null, 'id' );
	$check( '8' === $object_after_tokens[ $object_token['id'] ]['object']['items'][ $object_token['id'] ]['item']['properties']['Reichweite'],
		'The shared physics engine did not persist its effect to the actual map object.' );
	$map_body = array( 'operation' => 'figure_remove', 'scene_id' => $revealed_npc['id'], 'revision' => $revealed_npc['revision'],
		'publication' => $revealed_npc['publication'], 'x' => 0, 'y' => 0, 'token_id' => $npc_token['id'] );
	$map_body['revision'] = $object_after['revision'];
	$ok( $map_call( $map_body ), 'Remove test NPC from map' );
	$workshop = $ok( ps_pen_paper_workshop_scopes( $round ), 'Load GM workshop scopes' );
	$check( isset( $workshop[ $round_id ], $workshop[ $source_id ] ) && ! isset( $workshop[ $world_id ] ), 'Workshop granted universe rights to the campaign GM.' );
	$gear = ps_pen_paper_gear_state( $character_id );
	$ok( ps_pen_paper_save_gear( $round, $character_id, 'grant_item', array( 'item_id' => (string) $campaign_item, 'item_revision' => '1' ), (string) $gear['revision'] ), 'Issue a campaign-local item at the table' );
	$gear = ps_pen_paper_gear_state( $character_id );
	$instance_id = array_key_last( $gear['active']['items'] );
	$check( null === $ok( ps_pen_paper_table_state( $round ), 'Read GM table items' )['own_action_items'],
		'The GM table exposed another participant’s action inventory.' );
	wp_set_current_user( $users['player'] );
	$action_items = $ok( ps_pen_paper_table_state( $round, true ), 'Read player table items' )['own_action_items'];
	$check( in_array( array( 'id' => $instance_id, 'name' => 'Improvisierter Hebel' ), $action_items, true ),
		'The player table did not refresh its own action inventory.' );
	wp_set_current_user( $users['gm'] );
	$ok( ps_pen_paper_save_gear( $round, $character_id, 'equip_items', array( 'slots' => array( 'grip' => $instance_id ) ), (string) $gear['revision'] ), 'Assign actual local item to its slot' );
	$config = $ok( $call( $round_id, 'round' ), 'Load local item and slot sources' );
	$by_key = array_column( $config['index']['symbols'], 'id', 'value' );
	$check( isset( $by_key['actor:slot:grip:item:property:Reichweite'], $by_key['actor:inventory:tag:improvisiert'] ), 'Actual local item properties/tags were not available as stable sources.' );
	$slot_program = $campaign_program;
	$slot_program['name'] = 'Wert aus dem tatsächlich belegten Slot';
	$slot_program['steps'] = array( array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key['actor:slot:grip:item:property:Reichweite'] ) ) );
	$slot_request = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $slot_program, 'revision' => $config['revision'] ) );
	$slot_saved = $ok( $call( $round_id, 'round', $slot_request ), 'Save slot property rule' );
	$slot_request['operation'] = 'prepare'; $slot_request['program_id'] = $slot_saved['id']; $slot_request['revision'] = $slot_saved['revision'];
	$slot_preview = $ok( $call( $round_id, 'round', $slot_request ), 'Read numeric property from an actual equipped instance' ); $tokens[] = $slot_preview['token'];
	$check( 7 === $slot_preview['result']['result']['value'], 'Equipped item property was not resolved numerically.' );
	$slot_request['operation'] = 'execute'; $slot_request['token'] = $slot_preview['token'];
	$ok( $call( $round_id, 'round', $slot_request ), 'Confirm slot property calculation' );
	$check( ps_pen_paper_valid_physics_execution_event( ps_pen_paper_get_events( $round, 1 )['events'][0] ), 'Slot property receipt did not replay.' );
	wp_set_current_user( $users['player'] );
	$item_action_id = wp_generate_uuid4();
	$action_input['action_id'] = $item_action_id; $action_input['item'] = $instance_id;
	$ok( ps_pen_paper_table_action_submit( $round, $action_input ), 'Submit action with inventory item' );
	wp_set_current_user( $users['gm'] );
	$item_intent = $ok( ps_pen_paper_table_action_prepare( $round, $item_action_id, array( 'actor' => $character_id, 'target' => 0 ) ), 'Resolve action item' );
	$item_event = $ok( ps_pen_paper_physics_program_action_event( $item_intent['action'] ), 'Create action event with inventory item' );
	$check( '7' === $item_event['properties']['Reichweite'] && in_array( 'improvisiert', $item_event['tags'], true ),
		'The action event omitted the actual inventory item properties or tags.' );
	$slot_request['operation'] = 'prepare'; $slot_request['action_request_id'] = $item_action_id; unset( $slot_request['token'] );
	$item_preview = $ok( $call( $round_id, 'round', $slot_request ), 'Prepare action with inventory item' ); $tokens[] = $item_preview['token'];
	wp_set_current_user( $users['player'] );
	$ok( ps_pen_paper_table_action_decide( $round, $item_action_id, 'withdrawn' ), 'Withdraw item action' );
	wp_set_current_user( $users['gm'] );
	$slot_request['operation'] = 'execute'; $slot_request['token'] = $item_preview['token'];
	$check( is_wp_error( $call( $round_id, 'round', $slot_request ) ), 'A withdrawn item action was executed.' );
	unset( $slot_request['action_request_id'] );
	$config = $ok( $call( $round_id, 'round' ), 'Refresh item action editor' );
	$item_effect_program = array( 'version' => 2, 'name' => 'Gegenstandswert anwenden', 'description' => 'Nutzt die Eigenschaft des gewählten Exemplars.', 'steps' => array(
		array( 'type' => 'event', 'source' => 'property', 'key' => 'Reichweite' ),
		array( 'type' => 'effect', 'target' => $symbol, 'operator' => 'set' ),
	) );
	$item_effect_request = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $item_effect_program,
		'revision' => $config['revision'] ) );
	$item_effect_saved = $ok( $call( $round_id, 'round', $item_effect_request ), 'Save item action physics rule' );
	wp_set_current_user( $users['player'] );
	$confirmed_item_action = wp_generate_uuid4();
	$action_input['action_id'] = $confirmed_item_action;
	$ok( ps_pen_paper_table_action_submit( $round, $action_input ), 'Submit item action for execution' );
	wp_set_current_user( $users['gm'] );
	$item_effect_request['program_id'] = $item_effect_saved['id']; $item_effect_request['revision'] = $item_effect_saved['revision'];
	$item_effect_request['operation'] = 'prepare'; $item_effect_request['action_request_id'] = $confirmed_item_action;
	$before_item_action = ps_pen_paper_raw_character_state( $base_id );
	$item_effect_preview = $ok( $call( $round_id, 'round', $item_effect_request ), 'Prepare item action effect' );
	$tokens[] = $item_effect_preview['token'];
	$check( 7 === $item_effect_preview['result']['result']['state'][ 'actor:' . $field ] &&
		$before_item_action === ps_pen_paper_raw_character_state( $base_id ), 'The item action preview did not use the selected item without writing.' );
	$item_effect_request['operation'] = 'execute'; $item_effect_request['token'] = $item_effect_preview['token'];
	$ok( $call( $round_id, 'round', $item_effect_request ), 'Execute selected item action' );
	$check( 7 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'],
		'The confirmed item action did not apply the selected item property.' );
	$check( isset( ps_pen_paper_gear_state( $character_id )['active']['items'][ $instance_id ] ),
		'An item action without a consumption effect removed its item.' );
	$check( 'executed' === ps_pen_paper_table_action_lookup( $round, $confirmed_item_action )['decision']['status'],
		'The item action decision was not recorded.' );
	$item_events = ps_pen_paper_get_events( $round, 1 )['events'];
	$item_receipts = array_values( array_filter( $item_events, static function ( $event ) use ( $item_effect_preview ) {
		return 'physics_executed' === $event['kind'] && $item_effect_preview['token'] === ( $event['physics']['id'] ?? null );
	} ) );
	$check( 1 === count( $item_receipts ) && ps_pen_paper_valid_physics_execution_event( $item_receipts[0] ),
		'The item action physics receipt did not replay.' );
	$item_receipt = $item_receipts[0];
	$check( 13 === $item_receipt['physics']['version'] &&
		$instance_id === $item_receipt['physics']['runtime_context']['action']['item']['id'] &&
		$gear['active']['items'][ $instance_id ] === $item_receipt['physics']['runtime_context']['action']['item']['instance'],
		'The receipt did not bind the selected inventory instance.' );
	$tampered = $item_receipt;
	$tampered['physics']['runtime_context']['action']['item']['id'] = wp_generate_uuid4();
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A receipt with a substituted item instance was accepted.' );
	$tampered = $item_receipt;
	$tampered['physics']['runtime_context']['action']['item']['instance']['item']['properties']['Reichweite'] = '8';
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A receipt with altered item properties was accepted.' );
	$tampered = $item_receipt;
	$tampered['physics']['sequence']['event']['properties']['Reichweite'] = '8';
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A receipt with an inconsistent action event was accepted.' );
	$check( is_wp_error( $call( $round_id, 'round', $item_effect_request ) ), 'A confirmed item action was applied twice.' );
	$consume_item_input = $local_item_input;
	$consume_item_input['name'] = 'Aktionsfläschchen'; $consume_item_input['tags'] = 'einzigartig';
	$consume_item = $ok( ps_pen_paper_save_item( $round, 0, $consume_item_input, '0' ), 'Create a consumable item' );
	$gear = ps_pen_paper_gear_state( $character_id );
	$ok( ps_pen_paper_save_gear( $round, $character_id, 'grant_item', array( 'item_id' => (string) $consume_item,
		'item_revision' => '1' ), (string) $gear['revision'] ), 'Issue a loose action item' );
	$consume_id = array_key_last( ps_pen_paper_gear_state( $character_id )['active']['items'] );
	$config = $ok( $call( $round_id, 'round' ), 'Load reusable action item effect' );
	$by_key = array_column( $config['index']['symbols'], 'id', 'value' );
	$amount_key = 'actor:inventory:action_item:amount';
	$present_key = 'actor:inventory:instance:' . $consume_id . ':present';
	$check( isset( $by_key[ $amount_key ], $by_key[ $present_key ], $by_key['actor:inventory:tag:improvisiert'], $by_key['actor:inventory:tag:einzigartig'] ) &&
		in_array( $amount_key, $config['index']['instance_effect_sources'], true ), 'The reusable consumption target is unavailable to the GM.' );
	$consume_program = array( 'version' => 2, 'name' => 'Aktionsgegenstand verbrauchen', 'description' => 'Verbraucht das gewählte Exemplar.', 'steps' => array(
		array( 'type' => 'event', 'source' => 'property', 'key' => 'Reichweite' ),
		array( 'type' => 'math', 'operator' => 'subtract', 'operand' => array( 'type' => 'literal', 'value' => 2 ), 'rounding' => 'down' ),
		array( 'type' => 'effect', 'target' => $symbol, 'operator' => 'set' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
		array( 'type' => 'effect', 'target' => $by_key[ $amount_key ], 'operator' => 'subtract' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key[ $present_key ] ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key['actor:inventory:tag:improvisiert'] ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key['actor:inventory:tag:einzigartig'] ) ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 0 ) ),
	) );
	$consume_request = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $consume_program,
		'revision' => $config['revision'] ) );
	$consume_saved = $ok( $call( $round_id, 'round', $consume_request ), 'Save reusable consumption rule' );
	$consume_request['program_id'] = $consume_saved['id']; $consume_request['revision'] = $consume_saved['revision'];
	wp_set_current_user( $users['player'] );
	$equipped_action = wp_generate_uuid4(); $action_input['action_id'] = $equipped_action; $action_input['item'] = $instance_id;
	$ok( ps_pen_paper_table_action_submit( $round, $action_input ), 'Submit equipped item for consumption' );
	wp_set_current_user( $users['gm'] );
	$consume_request['operation'] = 'prepare'; $consume_request['action_request_id'] = $equipped_action;
	$check( is_wp_error( $call( $round_id, 'round', $consume_request ) ), 'An equipped item was allowed to be consumed.' );
	$ok( ps_pen_paper_table_action_decide( $round, $equipped_action, 'rejected' ), 'Close equipped item action' );
	wp_set_current_user( $users['player'] );
	$consumed_action = wp_generate_uuid4(); $action_input['action_id'] = $consumed_action; $action_input['item'] = $consume_id;
	$ok( ps_pen_paper_table_action_submit( $round, $action_input ), 'Submit loose item action' );
	wp_set_current_user( $users['gm'] );
	$consume_request['action_request_id'] = $consumed_action;
	$before_consume_gear = ps_pen_paper_gear_state( $character_id );
	$before_consume_character = ps_pen_paper_raw_character_state( $base_id );
	$consume_preview = $ok( $call( $round_id, 'round', $consume_request ), 'Prepare physics consumption' ); $tokens[] = $consume_preview['token'];
	$competing_consume = $ok( $call( $round_id, 'round', $consume_request ), 'Prepare competing consumption' ); $tokens[] = $competing_consume['token'];
	$consume_result = $consume_preview['result']['result'];
	$check( 0 === $consume_result['state'][ $amount_key ] && false === $consume_result['trace'][5]['value'] &&
		true === $consume_result['trace'][6]['value'] && false === $consume_result['trace'][7]['value'] &&
		$before_consume_gear === ps_pen_paper_gear_state( $character_id ) &&
		$before_consume_character === ps_pen_paper_raw_character_state( $base_id ),
		'Consumption preview changed state or returned stale inventory facts.' );
	$after_consume_read = $consume_program;
	$property_key = 'actor:inventory:instance:' . $consume_id . ':property:Reichweite';
	$after_consume_read['steps'][] = array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key[ $property_key ] ) );
	$bad_preview = array_merge( $consume_request, array( 'operation' => 'preview', 'program_id' => '', 'program' => $after_consume_read ) );
	$bad_result = $call( $round_id, 'round', $bad_preview );
	$check( is_wp_error( $bad_result ) && false !== strpos( $bad_result->get_error_message(), 'verbrauchten Gegenstand' ),
		'A consumed item property remained readable later in the rule.' );
	$after_consume_restore = $consume_program;
	$after_consume_restore['steps'][] = array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) );
	$after_consume_restore['steps'][] = array( 'type' => 'effect', 'target' => $by_key[ $amount_key ], 'operator' => 'add' );
	$bad_preview['program'] = $after_consume_restore;
	$bad_result = $call( $round_id, 'round', $bad_preview );
	$check( is_wp_error( $bad_result ) && false !== strpos( $bad_result->get_error_message(), 'nicht erzeugt' ),
		'A consumed item was recreated by changing its amount.' );
	$consume_request['operation'] = 'execute'; $consume_request['token'] = $consume_preview['token'];
	$fail_gear_write = static function ( $check, $object_id, $meta_key ) {
		return '_pspp_gear' === $meta_key ? false : $check;
	};
	add_filter( 'update_post_metadata', $fail_gear_write, 10, 3 );
	try {
		$check( is_wp_error( $call( $round_id, 'round', $consume_request ) ), 'A failed inventory write was reported as successful.' );
	} finally {
		remove_filter( 'update_post_metadata', $fail_gear_write, 10 );
	}
	$check( $before_consume_gear === ps_pen_paper_gear_state( $character_id ) &&
		$before_consume_character === ps_pen_paper_raw_character_state( $base_id ) &&
		null === ps_pen_paper_table_action_lookup( $round, $consumed_action )['decision'],
		'A failed inventory write did not roll back the action and character effects.' );
	$ok( $call( $round_id, 'round', $consume_request ), 'Confirm physics consumption' );
	$check( ! isset( ps_pen_paper_gear_state( $character_id )['active']['items'][ $consume_id ] ) &&
		isset( ps_pen_paper_gear_state( $character_id )['active']['items'][ $instance_id ] ) &&
		5 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'] &&
		'executed' === ps_pen_paper_table_action_lookup( $round, $consumed_action )['decision']['status'],
		'Confirmed consumption did not atomically apply the selected item and character effects.' );
	$consume_request['token'] = $competing_consume['token'];
	$check( is_wp_error( $call( $round_id, 'round', $consume_request ) ), 'A competing consumption executed twice.' );
	$consumption_receipts = array_values( array_filter( ps_pen_paper_get_events( $round, 1 )['events'],
		static function ( $event ) use ( $consume_preview ) { return 'physics_executed' === $event['kind'] &&
			$consume_preview['token'] === ( $event['physics']['id'] ?? null ); } ) );
	$check( 1 === count( $consumption_receipts ) && ps_pen_paper_valid_physics_execution_event( $consumption_receipts[0] ) &&
		$consume_id === $consumption_receipts[0]['physics']['sequence']['event']['item_id'], 'The consumption receipt did not replay with the exact item.' );
	$tampered = $consumption_receipts[0];
	$tampered['physics']['runtime_context']['action']['item']['id'] = $instance_id;
	$tampered['physics']['runtime_context']['actors']['actor']['gear']['active']['items'][ $instance_id ] =
		$tampered['physics']['runtime_context']['action']['item']['instance'];
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A different identical item was accepted in the consumption receipt.' );
	$tampered = $consumption_receipts[0];
	unset( $tampered['physics']['sequence']['event']['item_id'] );
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A consumption receipt without its event item ID was accepted.' );
	$archive = $ok( ps_pen_paper_export_campaign( $round_id, 'local' ), 'Export inherited local source identities' );
	$parsed = $ok( ps_pen_paper_parse_import( wp_json_encode( $archive ) ), 'Parse local source identities' );
	$report = ps_pen_paper_import_documents( $parsed );
	$check( ! $report['conflicts'], 'Scoped symbol registry failed backup validation: ' . implode( ' | ', $report['conflicts'] ) );
	$container_input = $local_item_input;
	$container_input['name'] = 'Verschachtelter Behälter'; $container_input['slots'] = "inside | Innenfach | *\ngem | Edelstein | gem";
	$container_id = $ok( ps_pen_paper_save_item( $round, 0, $container_input, '0' ), 'Create item with its own slots' );
	$containers = array();
	for ( $i = 0; $i < 2; $i++ ) {
		$gear = ps_pen_paper_gear_state( $character_id );
		$ok( ps_pen_paper_save_gear( $round, $character_id, 'grant_item', array( 'item_id' => (string) $container_id, 'item_revision' => '1' ), (string) $gear['revision'] ), 'Issue a concrete container' );
		$containers[] = array_key_last( ps_pen_paper_gear_state( $character_id )['active']['items'] );
	}
	$move = static function ( $instance, $destination ) use ( $round, $character_id, $ok ) {
		$gear = $ok( ps_pen_paper_gear_state( $character_id ), 'Load gear before inventory move' );
		return ps_pen_paper_save_gear( $round, $character_id, 'equip_items', array( 'slots' => $gear['active']['slots'],
			'inventory_move' => array( 'instance' => $instance, 'destination' => $destination ) ), (string) $gear['revision'] );
	};
	$ok( $move( $instance_id, $containers[0] . ':inside' ), 'Put an equipped item inside a container' );
	$ok( $move( $containers[0], $containers[1] . ':inside' ), 'Nest one concrete container inside another' );
	$ok( $move( $containers[1], 'root:grip' ), 'Equip the outer container' );
	$nested_gear = ps_pen_paper_gear_state( $character_id );
	$check( $containers[0] === $nested_gear['active']['placements'][ $instance_id ]['container'] &&
		$containers[1] === $nested_gear['active']['placements'][ $containers[0] ]['container'], 'Nested locations did not persist.' );
	$config = $ok( $call( $round_id, 'round' ), 'Refresh the consumption rule after inventory moves' );
	$consume_request['revision'] = $config['revision']; $consume_request['operation'] = 'prepare'; unset( $consume_request['token'] );
	wp_set_current_user( $users['player'] );
	$nested_action = wp_generate_uuid4(); $action_input['action_id'] = $nested_action; $action_input['item'] = $instance_id;
	$ok( ps_pen_paper_table_action_submit( $round, $action_input ), 'Submit nested item for consumption' );
	wp_set_current_user( $users['gm'] );
	$consume_request['action_request_id'] = $nested_action;
	$nested_consumption = $call( $round_id, 'round', $consume_request );
	$check( is_wp_error( $nested_consumption ) && 'inventory_attached' === $nested_consumption->get_error_code() &&
		$nested_gear === ps_pen_paper_gear_state( $character_id ), 'An attached item could be consumed.' );
	$ok( ps_pen_paper_table_action_decide( $round, $nested_action, 'rejected' ), 'Close nested item action' );
	$check( is_wp_error( $move( $containers[1], $containers[0] . ':inside' ) ) &&
		is_wp_error( $move( $containers[0], $containers[0] . ':gem' ) ) &&
		is_wp_error( $move( $instance_id, $containers[1] . ':inside' ) ) &&
		is_wp_error( $move( $instance_id, $containers[1] . ':gem' ) ) &&
		$nested_gear === ps_pen_paper_gear_state( $character_id ), 'Cycle, duplicate occupancy or incompatible kinds were accepted or partially saved.' );
	$check( is_wp_error( ps_pen_paper_trade_item( $round, $character_id, $containers[0] ) ) &&
		is_wp_error( ps_pen_paper_trade_item( $round, $character_id, $instance_id ) ) &&
		is_wp_error( ps_pen_paper_save_gear( $round, $character_id, 'remove_items',
			array( 'ids' => array( $containers[1] ), 'confirmation' => 'confirmed' ), (string) $nested_gear['revision'] ) ), 'Attached inventory could be lost through trade or removal.' );
	$config = $ok( $call( $round_id, 'round' ), 'Load concrete nested inventory sources' );
	$by_key = array_column( $config['index']['symbols'], 'id', 'value' );
	$nested_key = 'actor:inventory:instance:' . $instance_id . ':property:Reichweite';
	$check( isset( $by_key[ $nested_key ] ), 'Nested actual-instance property was not selectable in physics.' );
	$slot_program['name'] = 'Wert aus verschachteltem Exemplar';
	$slot_program['steps'][0]['operand']['value'] = $by_key[ $nested_key ];
	$nested_request = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $slot_program, 'revision' => $config['revision'] ) );
	$nested_saved = $ok( $call( $round_id, 'round', $nested_request ), 'Save nested inventory calculation' );
	$nested_request['program_id'] = $nested_saved['id']; $nested_request['revision'] = $nested_saved['revision']; $nested_request['operation'] = 'prepare';
	$nested_preview = $ok( $call( $round_id, 'round', $nested_request ), 'Prepare nested instance property' ); $tokens[] = $nested_preview['token'];
	$check( 7 === $nested_preview['result']['result']['value'], 'Nested property was not calculated from the actual instance.' );
	$nested_request['operation'] = 'execute'; $nested_request['token'] = $nested_preview['token'];
	$ok( $call( $round_id, 'round', $nested_request ), 'Confirm nested inventory calculation' );
	$check( ps_pen_paper_valid_physics_execution_event( ps_pen_paper_get_events( $round, 1 )['events'][0] ), 'Nested inventory receipt did not replay.' );
	$gear = ps_pen_paper_gear_state( $character_id );
	$ok( ps_pen_paper_save_gear( $round, $character_id, 'grant_item', array( 'item_id' => (string) $campaign_item,
		'item_revision' => '1' ), (string) $gear['revision'] ), 'Issue an independent instance of the same item' );
	$other_instance = array_key_last( ps_pen_paper_gear_state( $character_id )['active']['items'] );
	$config = $ok( $call( $round_id, 'round' ), 'Load concrete numeric effect targets' );
	$check( in_array( $nested_key, $config['index']['instance_effect_sources'], true ), 'Numeric concrete property was not offered as an effect target.' );
	$instance_program = $slot_program;
	$instance_program['name'] = 'Nur dieses konkrete Exemplar verändern';
	$instance_program['steps'] = array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
		array( 'type' => 'effect', 'target' => $by_key[ $nested_key ], 'operator' => 'subtract' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key[ $nested_key ] ) ),
	);
	$instance_request = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $instance_program, 'revision' => $config['revision'] ) );
	$instance_saved = $ok( $call( $round_id, 'round', $instance_request ), 'Save concrete instance effect' );
	$instance_request['program_id'] = $instance_saved['id']; $instance_request['revision'] = $instance_saved['revision']; $instance_request['operation'] = 'prepare';
	$gear_before = ps_pen_paper_gear_state( $character_id ); $template_before = ps_pen_paper_get_item( $source, $campaign_item );
	$instance_preview = $ok( $call( $round_id, 'round', $instance_request ), 'Prepare nested instance effect' ); $tokens[] = $instance_preview['token'];
	$check( 5 === $instance_preview['result']['result']['value'] && $gear_before === ps_pen_paper_gear_state( $character_id ),
		'Instance preview failed to read its own effect or changed persisted inventory.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( $call( $round_id, 'round', array_merge( $instance_request, array( 'operation' => 'execute', 'token' => $instance_preview['token'] ) ) ) ) &&
		$gear_before === ps_pen_paper_gear_state( $character_id ), 'A player applied the GM instance confirmation.' );
	wp_set_current_user( $users['gm'] );
	$ok( $move( $instance_id, '' ), 'Change the inventory after preparing an instance effect' );
	$instance_request['operation'] = 'execute'; $instance_request['token'] = $instance_preview['token'];
	$check( is_wp_error( $call( $round_id, 'round', $instance_request ) ) &&
		'7' === ps_pen_paper_gear_state( $character_id )['active']['items'][ $instance_id ]['item']['properties']['Reichweite'],
		'Stale inventory confirmation applied an instance effect.' );
	$ok( $move( $instance_id, $containers[0] . ':inside' ), 'Restore the nested location' );
	$config = $ok( $call( $round_id, 'round' ), 'Refresh instance confirmation' );
	$instance_request['revision'] = $config['revision']; $instance_request['operation'] = 'prepare';
	$instance_preview = $ok( $call( $round_id, 'round', $instance_request ), 'Prepare current nested instance effect' ); $tokens[] = $instance_preview['token'];
	$instance_request['operation'] = 'execute'; $instance_request['token'] = $instance_preview['token'];
	$ok( $call( $round_id, 'round', $instance_request ), 'Commit nested instance effect' );
	$changed_gear = ps_pen_paper_gear_state( $character_id );
	$check( '5' === $changed_gear['active']['items'][ $instance_id ]['item']['properties']['Reichweite'], 'Instance effect did not persist its calculated property.' );
	$check( '7' === $changed_gear['active']['items'][ $other_instance ]['item']['properties']['Reichweite'] &&
		$gear_before['active']['placements'] == $changed_gear['active']['placements'] &&
		$template_before === ps_pen_paper_get_item( $source, $campaign_item ), 'Instance effect changed the template, another instance or locations.' );
	$check( $changed_gear === ps_pen_paper_gear_state( $base_id ), 'Instance effect wrote the wrong shared inventory.' );
	$instance_receipt = ps_pen_paper_get_events( $round, 1 )['events'][0];
	$check( ps_pen_paper_valid_physics_execution_event( $instance_receipt ), 'Instance effect receipt did not replay from frozen inventory.' );
	$tampered = $instance_receipt;
	$tampered['physics']['runtime_context']['actors']['actor']['gear']['active']['items'][ $instance_id ]['item']['properties']['Reichweite'] = '8';
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ) &&
		is_wp_error( $call( $round_id, 'round', $instance_request ) ), 'A forged instance starting value or reused confirmation was accepted.' );
	$config = $ok( $call( $round_id, 'round' ), 'Refresh after instance effect' );
	$bad_effect = $instance_program; $bad_effect['steps'][0]['operand']['value'] = 1000000; $bad_effect['steps'][1]['operator'] = 'add';
	$check( is_wp_error( $call( $round_id, 'round', array_merge( $instance_request, array( 'operation' => 'preview',
		'program' => $bad_effect, 'revision' => $config['revision'] ) ) ) ) &&
		$changed_gear === ps_pen_paper_gear_state( $character_id ), 'Out-of-range instance effect changed inventory.' );
	$bad_effect['steps'][1]['operator'] = 'set';
	$check( 1000000 === $ok( $call( $round_id, 'round', array_merge( $instance_request, array( 'operation' => 'preview',
		'program' => $bad_effect, 'revision' => $config['revision'] ) ) ), 'Allow exact instance numeric boundary' )['value'] &&
		$changed_gear === ps_pen_paper_gear_state( $character_id ), 'The exact numeric limit was rejected or a preview changed inventory.' );
	$mixed_program = $instance_program; $mixed_program['name'] = 'Atomare Figuren- und Exemplarwirkung';
	array_unshift( $mixed_program['steps'],
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
		array( 'type' => 'effect', 'target' => $symbol, 'operator' => 'subtract' ) );
	$mixed_request = array_merge( $instance_request, array( 'operation' => 'save', 'program_id' => '', 'program' => $mixed_program, 'revision' => $config['revision'] ) );
	$mixed_saved = $ok( $call( $round_id, 'round', $mixed_request ), 'Save combined character and instance effect' );
	$mixed_request['program_id'] = $mixed_saved['id']; $mixed_request['revision'] = $mixed_saved['revision']; $mixed_request['operation'] = 'prepare';
	$mixed_preview = $ok( $call( $round_id, 'round', $mixed_request ), 'Prepare atomic combined effect' ); $tokens[] = $mixed_preview['token'];
	$character_before_failure = ps_pen_paper_raw_character_state( $base_id );
	$fail_inventory = static function ( $check, $id, $key ) use ( $base_id ) { return $id === $base_id && '_pspp_gear' === $key ? false : $check; };
	add_filter( 'update_post_metadata', $fail_inventory, 10, 3 );
	try {
		$failed_write = $call( $round_id, 'round', array_merge( $mixed_request, array( 'operation' => 'execute', 'token' => $mixed_preview['token'] ) ) );
	} finally { remove_filter( 'update_post_metadata', $fail_inventory, 10 ); }
	$check( is_wp_error( $failed_write ) && $changed_gear === ps_pen_paper_gear_state( $character_id ) &&
		$character_before_failure === ps_pen_paper_raw_character_state( $base_id ), 'A failed inventory write left a character or inventory effect partially committed.' );
	$oil_input = $local_item_input; $oil_input['name'] = 'Pflegeöl';
	$oil_input['use'] = array( 'condition' => 'immediate', 'expression' => '', 'attribute' => '', 'threshold' => '0',
		'failure' => 'keep', 'effects' => array(), 'temporary' => 'permanent', 'rounds' => '0', 'effect_mode' => 'physics' );
	$oil_id = $ok( ps_pen_paper_save_item( $round, 0, $oil_input, '0' ), 'Create a physics-driven consumable' );
	$gear = ps_pen_paper_gear_state( $character_id );
	$ok( ps_pen_paper_save_gear( $round, $character_id, 'grant_item', array( 'item_id' => (string) $oil_id,
		'item_revision' => '1' ), (string) $gear['revision'] ), 'Issue a physics-driven consumable' );
	$oil_instance = array_key_last( ps_pen_paper_gear_state( $character_id )['active']['items'] );
	$automatic_instance = $instance_program; $automatic_instance['name'] = 'Automatische Exemplarwirkung';
	$automatic_instance['steps'][0]['operand']['value'] = 1;
	array_unshift( $automatic_instance['steps'], array( 'type' => 'global', 'enabled' => true, 'trigger' => $item_trigger, 'priority' => 'before' ) );
	$config = $ok( $call( $round_id, 'round' ), 'Load revision for automatic instance effect' );
	$ok( $call( $round_id, 'round', array_merge( $instance_request, array( 'operation' => 'save', 'program_id' => '',
		'program' => $automatic_instance, 'revision' => $config['revision'] ) ) ), 'Save automatic instance effect' );
	$gear = ps_pen_paper_gear_state( $character_id ); $character_state = ps_pen_paper_character_state( $round, ps_pen_paper_record_post( $character_id ) );
	$ok( ps_pen_paper_use_item( $round, $character_id, 'use_item', array( 'instance_id' => $oil_instance,
		'character_revision' => ps_pen_paper_item_use_character_revision( $character_state ), 'rules_revision' => (string) ps_pen_paper_get_rules( $round_id )['revision'],
		'round_revision' => (string) ps_pen_paper_game_round( $round_id )['revision'],
		'policy_revision' => (string) ps_pen_paper_item_action_policy( $round )['revision'] ), (string) $gear['revision'] ), 'Use an item with an automatic nested instance effect' );
	$gear = $ok( ps_pen_paper_gear_state( $character_id ), 'Validate merged usage and inventory effects' );
	$check( '4' === $gear['active']['items'][ $instance_id ]['item']['properties']['Reichweite'] &&
		! isset( $gear['active']['items'][ $oil_instance ] ) && isset( $gear['uses']['receipts'][ $oil_instance ]['physics'] ),
		'Item use overwrote its physics inventory effect, resurrected a consumed item or lost its receipt.' );
	$normal_limit = ini_get( 'memory_limit' );
	$pressure_limit = (int) ceil( memory_get_usage( true ) * 1.2 / MB_IN_BYTES ) . 'M';
	$check( false !== ini_set( 'memory_limit', $pressure_limit ), 'Could not simulate limited memory for receipt validation.' );
	try {
		$limited_gear = ps_pen_paper_gear_state( $character_id );
		$limited_shared = ps_pen_paper_physics_shared_sources( $world_id, array( $base_id ) );
	} finally {
		ini_set( 'memory_limit', $normal_limit );
	}
	$check( is_wp_error( $limited_gear ) && 'physics_receipt_unavailable' === $limited_gear->get_error_code() &&
		'memory_limit' === $limited_gear->get_error_data()['reason'] && is_wp_error( $limited_shared ) &&
		'physics_receipt_unavailable' === $limited_shared->get_error_code() && $gear === ps_pen_paper_gear_state( $character_id ),
		'A resource-limited receipt replay was reported as damaged equipment or changed the inventory.' );
	$npc_input['slots'] = 'hand | Hand | *'; $npc_input['grant_inventory_item'] = $container_id . ':1';
	$ok( ps_pen_paper_save_npc( $round, $npc_id, $npc_input, '1' ), 'Give a concrete container to a bestiary figure' );
	$npc_state = ps_pen_paper_get_npc( $round, $npc_id );
	$npc_container = array_key_first( $npc_state['npc']['inventory']['items'] );
	$npc_input['grant_inventory_item'] = $round_item . ':1';
	$npc_input['inventory_move'] = array( 'instance' => $npc_container, 'destination' => 'root:hand' );
	$ok( ps_pen_paper_save_npc( $round, $npc_id, $npc_input, '2' ), 'Equip bestiary container and issue an item' );
	$npc_state = ps_pen_paper_get_npc( $round, $npc_id ); $npc_item = array_key_last( $npc_state['npc']['inventory']['items'] );
	$npc_input['grant_inventory_item'] = '';
	$npc_input['inventory_move'] = array( 'instance' => $npc_item, 'destination' => $npc_container . ':inside' );
	$ok( ps_pen_paper_save_npc( $round, $npc_id, $npc_input, '3' ), 'Place a concrete item inside the bestiary container' );
	$npc_state = ps_pen_paper_get_npc( $round, $npc_id );
	$check( $npc_container === $npc_state['npc']['inventory']['placements'][ $npc_item ]['container'] &&
		is_wp_error( ps_pen_paper_save_npc( $round, $npc_id, $npc_input, '3' ) ), 'Bestiary nesting was lost or accepted a stale revision.' );
	$npc_input['slots'] = '';
	$check( is_wp_error( ps_pen_paper_save_npc( $round, $npc_id, $npc_input, '4' ) ), 'An occupied bestiary slot could be removed.' );
	$archive = $ok( ps_pen_paper_export_campaign( $round_id, 'local' ), 'Export nested inventories' );
	$parsed = $ok( ps_pen_paper_parse_import( wp_json_encode( $archive ) ), 'Parse nested inventories' );
	$report = ps_pen_paper_import_documents( $parsed );
	$check( ! $report['conflicts'], 'Nested inventory documents failed backup validation: ' . implode( ' | ', $report['conflicts'] ) );
	$id_map = array();
	foreach ( array_keys( $parsed['records'] ) as $id ) { $id_map[ $id ] = $id + 1000000; }
	$remapped_npc = $npc_state; $remap_archive = array();
	$ok( ps_pen_paper_prepare_import_remap_value( '_pspp_npc', $remapped_npc, $parsed['records'][ $npc_id ], $parsed, array(), $id_map, $remap_archive ),
		'Remap nested NPC inventory for import' );
	$check( $id_map[ $round_id ] === $remapped_npc['npc']['inventory']['items'][ $npc_item ]['scope_id'] &&
		$npc_container === $remapped_npc['npc']['inventory']['placements'][ $npc_item ]['container'], 'Import lost provenance mapping or nested instance identities.' );
	wp_set_current_user( $users['world'] );
	$offered_npc = $ok( ps_pen_paper_transfer_npc( $round, $npc_id, '4', 'confirmed', true ), 'Adopt equipped NPC into the universe' );
	$sibling = ps_pen_paper_get_campaign( $other_round );
	$copied_npc = $ok( ps_pen_paper_transfer_npc( $sibling, $offered_npc, '1', 'confirmed' ), 'Copy equipped NPC into another round' );
	$cloned_inventory = ps_pen_paper_get_npc( $sibling, $copied_npc )['npc']['inventory'];
	$check( ! array_intersect( array_keys( $cloned_inventory['items'] ), array_keys( $npc_state['npc']['inventory']['items'] ) ) &&
		ps_pen_paper_valid_npc_inventory( $cloned_inventory, $npc_state['npc']['slots'] ), 'Cloned NPC reused concrete item IDs or lost its nested assignments.' );
	wp_set_current_user( $users['gm'] );
	$npc_input['slots'] = 'hand | Hand | *'; unset( $npc_input['inventory_move'] );
	$npc_input['properties'] = "Rüstung | 4\nFarbe | Rot";
	$npc_input['level'] = '2'; $npc_input['level_growth'] = 'Kraft | 2';
	$npc_input['secret'] = 'NPC-Geheimnis nicht im Physikbeleg';
	$ok( ps_pen_paper_save_npc( $round, $npc_id, $npc_input, (string) ps_pen_paper_get_npc( $round, $npc_id )['revision'] ), 'Prepare levelled NPC physics participant' );
	$npc_before = ps_pen_paper_get_npc( $round, $npc_id );
	$legacy_id = $ok( wp_insert_post( array( 'post_type' => 'pspp_npc', 'post_status' => 'private',
		'post_parent' => $round_id, 'post_author' => $users['gm'], 'post_title' => 'Legacy NPC participant' ), true ), 'Create existing NPC without new index entries' );
	$legacy_state = $npc_before;
	$legacy_state['npc']['name'] = 'Bestehende Figur'; $legacy_state['npc']['values'] = array( array( 'label' => 'Altwert', 'value' => 4 ) );
	unset( $legacy_state['npc']['level'], $legacy_state['npc']['level_growth'], $legacy_state['npc']['level_steps'], $legacy_state['npc']['inventory'] );
	update_post_meta( $legacy_id, '_pspp_npc', $legacy_state );
	$config = $ok( $call( $round_id, 'round' ), 'Load concrete NPC participants including existing records' );
	$by_key = array_column( $config['index']['symbols'], 'id', 'value' );
	$npc_value = 'target:npc:value:Kraft'; $npc_property = 'target:npc:property:Rüstung';
	$npc_inventory_key = 'target:inventory:instance:' . $npc_item . ':property:Reichweite';
	$check( isset( $config['characters'][ $npc_id ], $config['characters'][ $legacy_id ], $by_key['actor:npc:value:Altwert'], $by_key[ $npc_value ], $by_key[ $npc_inventory_key ] ) &&
		! isset( $config['characters'][ $offered_npc ], $config['characters'][ $copied_npc ] ), 'NPC participant index omitted existing figures or crossed scope/template boundaries.' );
	$check( $config['revision'] === $ok( $call( $round_id, 'round' ), 'Reload NPC index without new writes' )['revision'] &&
		in_array( $npc_value, $config['index']['participant_effect_sources'], true ) &&
		! in_array( 'target:npc:property:Farbe', $config['index']['participant_effect_sources'], true ), 'NPC index synchronization was not idempotent or offered a text property as numeric.' );
	$npc_program = array( 'version' => 2, 'name' => 'Figur und NPC samt Inventar', 'description' => 'Verändert beide Figuren und ein konkretes NPC-Exemplar.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 5 ) ),
		array( 'type' => 'effect', 'target' => $symbol, 'operator' => 'set' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
		array( 'type' => 'effect', 'target' => $by_key[ $npc_value ], 'operator' => 'subtract' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
		array( 'type' => 'effect', 'target' => $by_key[ $npc_property ], 'operator' => 'subtract' ),
		array( 'type' => 'effect', 'target' => $by_key[ $npc_inventory_key ], 'operator' => 'subtract' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key[ $npc_value ] ) ),
		array( 'type' => 'message', 'text' => 'Private NPC-Nachricht', 'visibility' => 'target' ),
	) );
	$npc_request = array_merge( $input, array( 'operation' => 'save', 'program_id' => '', 'program' => $npc_program,
		'revision' => $config['revision'], 'participants' => array( 'actor' => $character_id, 'target' => $npc_id ) ) );
	$npc_saved = $ok( $call( $round_id, 'round', $npc_request ), 'Save mixed NPC participant rule' );
	$npc_request['program_id'] = $npc_saved['id']; $npc_request['revision'] = $npc_saved['revision']; $npc_request['operation'] = 'prepare';
	$npc_preview = $ok( $call( $round_id, 'round', $npc_request ), 'Prepare effective NPC values and nested inventory effects' ); $tokens[] = $npc_preview['token'];
	$check( 11 === $npc_preview['result']['result']['value'] && $npc_before === ps_pen_paper_get_npc( $round, $npc_id ),
		'NPC preview ignored level growth, did not read its changed value or persisted effects.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( $call( $round_id, 'round', array_merge( $npc_request, array( 'operation' => 'execute', 'token' => $npc_preview['token'] ) ) ) ),
		'A player confirmed a GM NPC effect.' );
	wp_set_current_user( $users['gm'] );
	$npc_input['description'] = 'Zwischen Vorschau und Bestätigung geändert';
	$ok( ps_pen_paper_save_npc( $round, $npc_id, $npc_input, (string) $npc_before['revision'] ), 'Change NPC after preview' );
	$check( is_wp_error( $call( $round_id, 'round', array_merge( $npc_request, array( 'operation' => 'execute', 'token' => $npc_preview['token'] ) ) ) ),
		'A stale NPC confirmation was accepted.' );
	$config = $ok( $call( $round_id, 'round' ), 'Refresh changed NPC context' ); $npc_request['revision'] = $config['revision'];
	$npc_preview = $ok( $call( $round_id, 'round', $npc_request ), 'Prepare fresh NPC effects' ); $tokens[] = $npc_preview['token'];
	$npc_before = ps_pen_paper_get_npc( $round, $npc_id ); $character_before = ps_pen_paper_raw_character_state( $base_id );
	$fail_npc = static function ( $check, $id, $key ) use ( $npc_id ) { return $id === $npc_id && '_pspp_npc' === $key ? false : $check; };
	add_filter( 'update_post_metadata', $fail_npc, 10, 3 );
	try {
		$failed_npc = $call( $round_id, 'round', array_merge( $npc_request, array( 'operation' => 'execute', 'token' => $npc_preview['token'] ) ) );
	} finally { remove_filter( 'update_post_metadata', $fail_npc, 10 ); }
	$check( is_wp_error( $failed_npc ) && $npc_before === ps_pen_paper_get_npc( $round, $npc_id ) &&
		$character_before === ps_pen_paper_raw_character_state( $base_id ), 'NPC write failure left partial character, NPC or inventory effects.' );
	$ok( $call( $round_id, 'round', array_merge( $npc_request, array( 'operation' => 'execute', 'token' => $npc_preview['token'] ) ) ), 'Commit mixed character/NPC effects atomically' );
	$npc_after = ps_pen_paper_get_npc( $round, $npc_id );
	$check( $npc_before['revision'] + 1 === $npc_after['revision'] && 11 === ps_pen_paper_npc_effective_values( $npc_after['npc'] )[0]['value'] &&
		'3' === $npc_after['npc']['properties'][0]['value'] && '6' === $npc_after['npc']['inventory']['items'][ $npc_item ]['item']['properties']['Reichweite'] &&
		$npc_before['npc']['inventory']['placements'] === $npc_after['npc']['inventory']['placements'] &&
		5 === ps_pen_paper_raw_character_state( $base_id )['active']['values'][ $field ]['current'], 'Mixed NPC effects overwrote each other, their level anchor or nested assignments.' );
	$npc_events = $ok( ps_pen_paper_get_events( $round, 1 ), 'Read mixed NPC execution journal' )['events'];
	$npc_receipts = array_values( array_filter( $npc_events, static function ( $event ) use ( $npc_saved ) {
		return 'physics_executed' === $event['kind'] && $npc_saved['id'] === $event['physics']['program_id'];
	} ) );
	$check( 1 === count( $npc_receipts ) && ps_pen_paper_valid_physics_execution_event( $npc_receipts[0] ) &&
		false === strpos( wp_json_encode( $npc_receipts[0] ), 'NPC-Geheimnis' ), 'NPC receipt failed frozen replay or included a private note.' );
	$tampered = $npc_receipts[0]; $tampered['physics']['runtime_context']['actors']['target']['npc']['npc']['values'][0]['value']++;
	$check( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'NPC receipt accepted a forged starting value.' );
	$private_outputs = array_values( array_filter( $npc_events, static function ( $event ) {
		return 'physics_output' === $event['kind'] && 'Private NPC-Nachricht' === $event['physics_output']['text'];
	} ) );
	$check( 1 === count( $private_outputs ) && 'gm' === $private_outputs[0]['visibility'] && 0 === $private_outputs[0]['recipient_id'],
		'A private NPC message was delivered to a player or the NPC record author.' );
	$config = $ok( $call( $round_id, 'round' ), 'Reload NPC roles' );
	$npc_pair = $npc_program; $npc_pair['steps'] = array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key['actor:npc:value:Altwert'] ) ),
		array( 'type' => 'effect', 'target' => $by_key[ $npc_value ], 'operator' => 'subtract' ),
	);
	$pair_result = $ok( $call( $round_id, 'round', array_merge( $npc_request, array( 'operation' => 'preview', 'program_id' => '',
		'program' => $npc_pair, 'revision' => $config['revision'], 'participants' => array( 'actor' => $legacy_id, 'target' => $npc_id ) ) ) ), 'Use two independent NPC roles' );
	$check( 7 === $pair_result['state'][ $npc_value ] && $npc_after === ps_pen_paper_get_npc( $round, $npc_id ), 'NPC actor/target roles were confused or preview changed them.' );
	$npc_read = $npc_pair;
	$npc_read['steps'] = array( array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $by_key['actor:slot:hand:item:name'] ) ) );
	$read_request = array_merge( $npc_request, array( 'operation' => 'preview', 'program_id' => '', 'program' => $npc_read,
		'revision' => $config['revision'], 'participants' => array( 'actor' => $npc_id, 'target' => 0 ) ) );
	$check( 'Verschachtelter Behälter' === $ok( $call( $round_id, 'round', $read_request ), 'Read actual NPC equipment slot' )['value'],
		'NPC slot reads substituted a character or catalogue item.' );
	$npc_read['steps'][0]['operand']['value'] = $by_key['actor:npc:tag:improvisiert']; $read_request['program'] = $npc_read;
	$check( true === $ok( $call( $round_id, 'round', $read_request ), 'Read NPC entity tag' )['value'], 'NPC entity tags were not available to the interpreter.' );
	$foreign_npc = array_merge( $npc_request, array( 'operation' => 'preview', 'revision' => $config['revision'],
		'participants' => array( 'actor' => $character_id, 'target' => $copied_npc ) ) );
	$check( is_wp_error( $call( $round_id, 'round', $foreign_npc ) ), 'A sibling-round NPC was accepted as a participant.' );
	$archive = $ok( ps_pen_paper_export_campaign( $round_id, 'local' ), 'Export NPC participant receipts' );
	$ok( ps_pen_paper_gear_state( $character_id ), 'Validate gear after export' );
	$parsed = $ok( ps_pen_paper_parse_import( wp_json_encode( $archive ) ), 'Parse NPC participant receipts' );
	$report = ps_pen_paper_import_documents( $parsed );
	$check( ! $report['conflicts'], 'NPC participant receipts failed backup validation: ' . implode( ' | ', $report['conflicts'] ) );
	$check( 'approval' === ps_pen_paper_character_mode( ps_pen_paper_get_rules( $round_id ) ), 'Approval fixture mode changed.' );
	wp_set_current_user( $users['player'] );
	$ok( $move( $instance_id, '' ), 'Request taking an item out of its nested container' );
	$pending_gear = ps_pen_paper_gear_state( $character_id );
	$check( isset( $pending_gear['active']['placements'][ $instance_id ] ) && ! isset( $pending_gear['pending']['placements'][ $instance_id ] ),
		'Nested player request bypassed equipment approval.' );
	$ok( ps_pen_paper_save_gear( $round, $character_id, 'equip_items', array( 'slots' => $pending_gear['pending']['slots'] ),
		(string) $pending_gear['revision'] ), 'Edit pending equipment without losing the requested container change' );
	$pending_gear = ps_pen_paper_gear_state( $character_id );
	$check( ! isset( $pending_gear['pending']['placements'][ $instance_id ] ), 'A subsequent equipment edit silently discarded pending nested changes.' );
	wp_set_current_user( $users['gm'] );
	$config = $ok( $call( $round_id, 'round' ), 'Load current revision with pending inventory' );
	$pending_effect = $call( $round_id, 'round', array_merge( $instance_request, array( 'operation' => 'prepare', 'revision' => $config['revision'] ) ) );
	$check( is_wp_error( $pending_effect ) && 'physics_inventory_pending' === $pending_effect->get_error_code() &&
		$pending_gear === ps_pen_paper_gear_state( $character_id ), 'Instance effect overwrote an open equipment request.' );
	$ok( ps_pen_paper_save_gear( $round, $character_id, 'review_gear', array( 'decision' => 'approve' ), (string) $pending_gear['revision'] ),
		'Approve nested inventory change' );
	$check( ! isset( ps_pen_paper_gear_state( $character_id )['active']['placements'][ $instance_id ] ), 'Nested approval did not become active.' );
	wp_set_current_user( $users['player'] );
	$check( is_wp_error( ps_pen_paper_workshop_scopes( $round ) ) &&
		is_wp_error( ps_pen_paper_save_item( $round, 0, $local_item_input, '0' ) ), 'A player obtained workshop or local creation rights.' );
	wp_set_current_user( $users['gm'] );
	$config = $ok( $call( $round_id, 'round' ), 'Load scoped condition editor' );
	$condition_symbols = array_filter( $config['index']['symbols'], static function ( $symbol ) use ( $condition ) {
		return 'condition' === $symbol['kind'] && $symbol['id'] === $condition['id'];
	} );
	$check( 1 === count( $condition_symbols ), 'The round editor omitted its condition symbol.' );
	$condition_program = array( 'version' => 2, 'name' => 'Verletzung', 'description' => 'Setzt eine lokale Folge.',
		'steps' => array( array( 'type' => 'condition_effect', 'condition' => $condition['id'], 'role' => 'actor', 'scope' => 'local', 'operation' => 'set' ) ) );
	$condition_request = array( 'operation' => 'save', 'program_id' => '', 'program' => $condition_program,
		'revision' => $config['revision'], 'epoch' => $config['epoch'], 'result_type' => 'any',
		'participants' => array( 'actor' => $character_id, 'target' => 0 ) );
	$saved_condition = $ok( $call( $round_id, 'round', $condition_request ), 'Save round condition effect' );
	$condition_request['program_id'] = $saved_condition['id']; $condition_request['revision'] = $saved_condition['revision'];
	$condition_request['operation'] = 'prepare';
	$before_condition = ps_pen_paper_raw_character_state( $character_id );
	$before_base = ps_pen_paper_raw_character_state( $base_id );
	$condition_preview = $ok( $call( $round_id, 'round', $condition_request ), 'Prepare round condition effect' );
	$tokens[] = $condition_preview['token'];
	$check( $before_condition === ps_pen_paper_raw_character_state( $character_id ) &&
		$before_base === ps_pen_paper_raw_character_state( $base_id ), 'Condition preview modified a figure.' );
	$condition_request['operation'] = 'execute'; $condition_request['token'] = $condition_preview['token'];
	$ok( $call( $round_id, 'round', $condition_request ), 'Execute round condition effect' );
	$check( ( ps_pen_paper_raw_character_state( $character_id )['conditions'][ $condition['id'] ] ?? null ) === $condition &&
		$before_base === ps_pen_paper_raw_character_state( $base_id ), 'Round condition did not remain local to the selected figure.' );
	$reference = $ok( ps_pen_paper_campaign_physics_reference( $round ), 'Load condition rule reference' );
	ob_start(); ps_pen_paper_render_physics_reference_steps( $condition_program['steps'], $reference, array() ); $condition_reference = ob_get_clean();
	$check( false !== strpos( $condition_reference, 'Verletzt' ) && false !== strpos( $condition_reference, 'Handelnde Figur' ),
		'Rule reference omitted condition or role.' );
	$condition_archive = $ok( ps_pen_paper_export_campaign( $round_id, 'local' ), 'Export condition effects' );
	$condition_import = $ok( ps_pen_paper_parse_import( wp_json_encode( $condition_archive ) ), 'Parse condition effects' );
	$condition_report = ps_pen_paper_import_documents( $condition_import );
	$check( ! $condition_report['conflicts'], 'Condition effect backup failed validation: ' . implode( ' | ', $condition_report['conflicts'] ) );
	wp_set_current_user( $users['player'] );
	$read_condition = array( 'version' => 2, 'name' => 'Eigenen Zustand prüfen', 'description' => 'Liest die lokale Folge.',
		'steps' => array( array( 'type' => 'value', 'operand' => array( 'type' => 'condition', 'value' => 'actor:' . $condition['id'] ) ) ) );
	$player_condition = $ok( ps_pen_paper_physics_player_preview( $round_id, $config['epoch'], $read_condition, null ),
		'Preview own active condition' );
	$check( true === $player_condition['value'], 'Player preview did not read the active local condition.' );
	$read_condition['steps'][0]['operand']['value'] = 'target:' . $condition['id'];
	$check( is_wp_error( ps_pen_paper_physics_player_preview( $round_id, $config['epoch'], $read_condition, null ) ),
		'Player preview accepted another character condition.' );
	$check( is_wp_error( ps_pen_paper_physics_player_preview( $round_id, $config['epoch'], $condition_program, null ) ),
		'A player could simulate protected condition effects.' );

	wp_set_current_user( $users['gm'] );
	$config = $ok( $call( $round_id, 'round' ), 'Load NPC action context' );
	$symbols = array_column( $config['index']['symbols'], 'id', 'value' );
	$npc_action = array(
		'version' => 2,
		'name' => 'Wächter entscheidet',
		'description' => 'Handelt abhängig von seinem aktuellen Wert.',
		'steps' => array(
			array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $symbols['actor:npc:value:Kraft'] ) ),
			array( 'type' => 'condition', 'operator' => 'gte', 'operand' => array( 'type' => 'literal', 'value' => 10 ),
				'then' => array(
					array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
					array( 'type' => 'effect', 'target' => $symbols[ 'target:' . $field ], 'operator' => 'subtract' ),
					array( 'type' => 'effect', 'target' => $symbols['actor:npc:value:Kraft'], 'operator' => 'subtract' ),
				),
				'else' => array( array( 'type' => 'message', 'text' => 'Der Wächter zieht sich zurück.', 'visibility' => 'group' ) ),
			),
		),
	);
	$action_request = array( 'operation' => 'save', 'program_id' => '', 'program' => $npc_action,
		'revision' => $config['revision'], 'epoch' => $config['epoch'], 'result_type' => 'any',
		'participants' => array( 'actor' => $npc_id, 'target' => $character_id ) );
	$saved_action = $ok( $call( $round_id, 'round', $action_request ), 'Save state-dependent NPC action' );
	$action_request['program_id'] = $saved_action['id']; $action_request['revision'] = $saved_action['revision'];
	$before_action_npc = ps_pen_paper_get_npc( $round, $npc_id );
	$before_action_character = ps_pen_paper_raw_character_state( $base_id );
	for ( $turn = 0; $turn < 3; $turn++ ) {
		$action_request['operation'] = 'prepare';
		$action_preview = $ok( $call( $round_id, 'round', $action_request ), 'Prepare NPC action' );
		$decisions = array_values( array_filter( $action_preview['result']['result']['trace'],
			static function ( $step ) { return 'condition' === $step['type']; } ) );
		$check( 1 === count( $decisions ) && $decisions[0]['matched'] === ( $turn < 2 ),
			'NPC action did not decide from its current value.' );
		$tokens[] = $action_preview['token'];
		$action_request['operation'] = 'execute'; $action_request['token'] = $action_preview['token'];
		$ok( $call( $round_id, 'round', $action_request ), 'Execute NPC action' );
	}
	$after_action_npc = ps_pen_paper_get_npc( $round, $npc_id );
	$after_action_character = ps_pen_paper_raw_character_state( $base_id );
	$check( ps_pen_paper_npc_effective_values( $before_action_npc['npc'] )[0]['value'] - 2 ===
		ps_pen_paper_npc_effective_values( $after_action_npc['npc'] )[0]['value'] &&
		$before_action_character['active']['values'][ $field ]['current'] - 2 ===
		$after_action_character['active']['values'][ $field ]['current'],
		'Repeated NPC actions did not update both the NPC and its target.' );
	echo "Scoped physics, concrete NPC participants, atomic character/NPC inventories, actual slot properties, independent rules, raster context and frozen receipts passed.\n";
} finally {
	foreach ( $tokens as $token ) { delete_transient( 'pspp_program_preview_' . $token ); }
	foreach ( array_reverse( $parents ) as $id ) {
		foreach ( get_posts( array( 'post_type' => array_values( get_post_types() ), 'post_status' => 'any', 'post_parent' => $id,
			'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) { wp_delete_post( $child, true ); }
		wp_delete_post( $id, true );
	}
	foreach ( $users as $id ) { if ( is_multisite() ) { wpmu_delete_user( $id ); } else { wp_delete_user( $id ); } }
	wp_set_current_user( $original_user );
	ini_set( 'memory_limit', $memory_limit );
	restore_error_handler();
}
