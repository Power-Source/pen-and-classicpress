<?php

define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code, $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
class WP_Post extends stdClass {}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function sanitize_text_field( $text ) { return $text; }
function wp_check_invalid_utf8( $text ) { return $text; }
function wp_is_uuid( $value ) { return is_string( $value ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value ); }
function wp_generate_uuid4() {
	static $next = 1;
	return sprintf( '00000000-0000-4000-8000-%012x', $next++ );
}
function ps_pen_paper_get_universe( $id ) { return (object) array( 'ID' => $id, 'post_type' => 'pspp_universe' ); }
function ps_pen_paper_get_characters( $scope ) { return array(); }
function ps_pen_paper_record_post( $id ) { return (object) array( 'ID' => $id, 'post_type' => 'pspp_character' ); }
function ps_pen_paper_physics_campaign_document( $scope, $document ) { return $document; }
function ps_pen_paper_can_manage_universe( $universe ) { return empty( $GLOBALS['not_universe_manager'] ); }
function ps_pen_paper_universe_document( $id ) { return $GLOBALS['document']; }
function ps_pen_paper_scope_epoch( $id ) { return 'epoch'; }
function ps_pen_paper_get_rules( $id ) { return $GLOBALS['rules']; }
function ps_pen_paper_apply_progression( $snapshot, $rules ) {
	$progression = $rules['progression'] ?? null;
	if ( $progression ) {
		foreach ( $progression['thresholds'] as $row ) {
			if ( $snapshot['values'][ $progression['experience_field'] ] < $row['experience'] ) { break; }
			$snapshot['values'][ $progression['level_field'] ] = $row['level'];
		}
	}
	return $snapshot;
}
function ps_pen_paper_valid_rules_document( $rules ) { return true; }
function ps_pen_paper_character_schema( $rules ) { return $rules['fields']; }
function ps_pen_paper_character_policy( $id ) { return array(); }
function ps_pen_paper_condition_scope( $scope ) { return ps_pen_paper_get_universe( 1 ); }
function ps_pen_paper_condition_policy( $scope ) { return array( 'definitions' => array() ); }
function ps_pen_paper_equipment_schema( $universe ) { return array(); }
function ps_pen_paper_currency_document( $id ) { return array( 'revision' => 0 ); }
function ps_pen_paper_item_catalogue( $universe, $internal = false ) {
	return ! empty( $GLOBALS['catalogue_restricted'] ) && ! $internal ? new WP_Error( 'forbidden' ) : $GLOBALS['items'];
}
function ps_pen_paper_npc_records( $universe, $campaign = null, $internal = false ) {
	return ! empty( $GLOBALS['catalogue_restricted'] ) && ! $internal ? new WP_Error( 'forbidden' ) : ( $GLOBALS['npcs'] ?? array() );
}
function ps_pen_paper_npc_effective_values( $npc ) { return $npc['values']; }
function ps_pen_paper_valid_npc_state( $state ) { return true; }
function ps_pen_paper_valid_item_state( $state ) { return true; }
function ps_pen_paper_get_item( $scope, $id ) { return $GLOBALS['items'][ $id ] ?? new WP_Error( 'missing_item' ); }
function ps_pen_paper_get_npc( $scope, $id, $campaign = null, $internal = false ) {
	return ! empty( $GLOBALS['catalogue_restricted'] ) && ! $internal ? new WP_Error( 'forbidden' ) : ( $GLOBALS['npcs'][ $id ] ?? new WP_Error( 'missing_npc' ) );
}
function ps_pen_paper_npc_kinds() { return array( 'npc' => 'NPC' ); }
function ps_pen_paper_equipment_display_slots( $equipment ) { return array(); }
function ps_pen_paper_gallery_settings( $policy ) { return array( 'tags' => array() ); }
function ps_pen_paper_catalogue_categories( $policy, $kind ) { return array(); }
function ps_pen_paper_allowed_dice_mechanics( $rules ) { return array( 'sum' ); }
function ps_pen_paper_dice_mechanic_labels() { return array( 'sum' => 'Summe' ); }
function ps_pen_paper_valid_gallery_tags( $tags ) { return true; }
function ps_pen_paper_valid_physics_symbols( $symbols ) { return true; }
function ps_pen_paper_get_campaign( $id ) { return (object) array( 'ID' => $id ); }
function ps_pen_paper_can_access_site() { return true; }
function ps_pen_paper_can_view_campaign( $campaign ) { return empty( $GLOBALS['no_campaign_access'] ); }
function ps_pen_paper_get_universe_link( $id ) { return array( 'universe_id' => 1 ); }
function ps_pen_paper_play_round( $id ) { return array( 'status' => 'active' ); }
function ps_pen_paper_play_participant( $round, $user_id ) { return array( 'character_id' => 7 ); }
function ps_pen_paper_get_character( $campaign, $id ) {
	$post = new WP_Post(); $post->ID = $id; $post->post_author = empty( $GLOBALS['not_owner'] ) ? 1 : 2;
	return $post;
}
function get_current_user_id() { return 1; }
function ps_pen_paper_with_item_character_locks( $campaign, $characters, $callback ) {
	if ( ! empty( $GLOBALS['revoke_on_lock'] ) ) { $GLOBALS['not_universe_manager'] = true; }
	return $callback();
}
function ps_pen_paper_scope_lock( $id, $callback ) { return $callback(); }
function ps_pen_paper_raw_character_state( $id ) {
	return $GLOBALS['character_state'] ?? array( 'active' => array( 'values' => array( 'strength' => 4 ) ), 'pending' => null );
}
function ps_pen_paper_context_snapshot( $snapshot, $rules ) { return $snapshot; }
class Physics_Sync_Wpdb {
	public $postmeta = 'postmeta';
	public $posts = 'posts';
	public $last_error = '';
	public function prepare( $query, ...$args ) { return $query; }
	public function esc_like( $value ) { return $value; }
	public function get_results( $query ) { return array(); }
	public function get_col( $query ) { return array_map( 'serialize', $GLOBALS['execution_events'] ?? array() ); }
}
$GLOBALS['wpdb'] = new Physics_Sync_Wpdb();
function ps_pen_paper_check_character_gear( $scope, $character, $snapshot, $internal ) { return true; }
function ps_pen_paper_resolve_character_state( $campaign, $character ) {
	return array( 'active' => $GLOBALS['character_state']['active'] ?? array( 'values' => array( 'strength' => 4 ) ) );
}
function ps_pen_paper_gear_state( $id ) { return array( 'revision' => 0, 'active' => array( 'items' => $GLOBALS['gear_items'] ?? array(), 'slots' => array() ), 'pending' => null ); }
function ps_pen_paper_portrait_state( $id ) { return array( 'active' => array( 'asset_id' => 0 ) ); }
function sanitize_textarea_field( $text ) { return $text; }
function ps_pen_paper_atomic_event( $id, $callback ) {
	$before = $GLOBALS['document'];
	$result = $callback();
	if ( is_wp_error( $result ) || ! is_int( $result ) || $result < 0 ) {
		$GLOBALS['document'] = $before;
		return is_wp_error( $result ) ? $result : new WP_Error( 'save_failed' );
	}
	if ( ! empty( $GLOBALS['fail_commit'] ) ) {
		$GLOBALS['document'] = $before;
		return new WP_Error( 'commit_failed' );
	}
	return true;
}
function ps_pen_paper_write_document_event( $scope, $id, $key, $before, $after, $event, $publish ) {
	if ( '_pspp_character' === $key ) {
		if ( $before !== $GLOBALS['character_state'] ) { return new WP_Error( 'conflict' ); }
		$GLOBALS['character_state'] = $after;
		return 100 + $id;
	}
	if ( '_pspp_item' === $key || '_pspp_npc' === $key ) {
		$group = '_pspp_item' === $key ? 'items' : 'npcs';
		if ( $before !== ( $GLOBALS[ $group ][ $id ] ?? null ) || ( '_pspp_npc' === $key && ! empty( $GLOBALS['fail_npc_write'] ) ) ) {
			return new WP_Error( 'conflict' );
		}
		$GLOBALS[ $group ][ $id ] = $after;
		$GLOBALS['catalogue_events'][] = $event;
		return 100 + $id;
	}
	if ( $before !== $GLOBALS['document'] ) { return new WP_Error( 'conflict' ); }
	$GLOBALS['document'] = $after;
	return 1;
}
function wp_convert_hr_to_bytes( $value ) { return 0; }
function wp_get_current_user() { return (object) array( 'display_name' => 'Test' ); }
function set_transient( $key, $value, $expiration ) { $GLOBALS['transients'][ $key ] = $value; return true; }
function get_transient( $key ) { return $GLOBALS['transients'][ $key ] ?? false; }
function maybe_unserialize( $value ) { return unserialize( $value ); }
function clean_post_cache( $id ) {}
function ps_pen_paper_insert_record( $type, $scope, $metadata, $publish = true ) {
	$GLOBALS['execution_events'][] = $metadata['_pspp_event'];
	return 1000 + count( $GLOBALS['execution_events'] );
}
function ps_pen_paper_adventure_action_transaction( $scope, $locks, $id, $write ) {
	$before = array( $GLOBALS['items'], $GLOBALS['npcs'], $GLOBALS['document'], $GLOBALS['execution_events'] ?? array(), $GLOBALS['catalogue_events'] ?? array(), $GLOBALS['character_state'] ?? null );
	$cache_ids = array();
	$result = $write( $cache_ids );
	if ( is_wp_error( $result ) || ! is_int( $result ) || $result < 0 ) {
		list( $GLOBALS['items'], $GLOBALS['npcs'], $GLOBALS['document'], $GLOBALS['execution_events'], $GLOBALS['catalogue_events'], $GLOBALS['character_state'] ) = $before;
		return is_wp_error( $result ) ? $result : new WP_Error( 'save_failed' );
	}
	return true;
}

require dirname( __DIR__ ) . '/includes/physics/universe-physics-triggers.php';
require dirname( __DIR__ ) . '/includes/universe/universe-time.php';
require dirname( __DIR__ ) . '/includes/physics/universe-physics-program.php';
require dirname( __DIR__ ) . '/includes/physics/universe-physics-execution.php';
require dirname( __DIR__ ) . '/includes/catalogue/entity-workshop.php';
require dirname( __DIR__ ) . '/includes/physics/physics-context.php';
require dirname( __DIR__ ) . '/includes/exchange/import-prepare.php';

function check_sync( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}
function find_source( $index, $value ) {
	foreach ( $index['symbols'] as $symbol ) {
		if ( 'source' === $symbol['kind'] && $value === $symbol['value'] ) { return $symbol; }
	}
	return null;
}

$GLOBALS['document'] = array( 'revision' => 1 );
$GLOBALS['rules'] = array( 'revision' => 1, 'fields' => array(
	array( 'id' => 'strength', 'label' => 'Kraft', 'type' => 'attribute', 'min' => 0, 'max' => 20 ),
), 'dice' => array() );
$GLOBALS['items'] = array();

$index = ps_pen_paper_sync_physics_symbol_index( 1, '1', 'epoch' );
check_sync( is_array( $index ) && ! $index['symbol_index_sync_required'] && 2 === $GLOBALS['document']['revision'], 'Initial synchronization did not commit.' );
$source = find_source( $index, 'actor:strength' );
check_sync( $source && $source['active'] && isset( $GLOBALS['document']['physics_symbols'][ $source['id'] ] ), 'Source UUID was not persisted.' );
$player_program = array( 'version' => 2, 'name' => 'Vorschau', 'description' => 'Liest eine symbolische Quelle.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $source['id'] ) ),
) );
$player_result = ps_pen_paper_physics_player_preview( 2, 'epoch', $player_program, null );
check_sync( is_array( $player_result ) && 4 === $player_result['value'] && $player_program === $player_result['program'],
	'The player preview did not resolve the source UUID directly.' );
$program_id = '00000000-0000-4000-8000-000000000099';
$character_program = array( 'version' => 2, 'name' => 'Stärkung', 'description' => 'Ändert einen Figurenwert.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'effect', 'target' => $source['id'], 'operator' => 'add' ),
) );
$player_effect = ps_pen_paper_physics_player_preview( 2, 'epoch', $character_program, null );
check_sync( is_array( $player_effect ) && 6 === $player_effect['state']['actor:strength'] &&
	4 === ps_pen_paper_raw_character_state( 7 )['active']['values']['strength'],
	'The player preview did not simulate the effect without changing the character.' );
$read_effect = $character_program;
$read_effect['steps'][] = array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $source['id'] ) );
$read_result = ps_pen_paper_physics_player_preview( 2, 'epoch', $read_effect, null );
check_sync( is_array( $read_result ) && 6 === $read_result['value'],
	'The player preview did not read the simulated value in a subsequent step.' );
$over_limit = $character_program; $over_limit['steps'][0]['operand']['value'] = 17;
check_sync( is_wp_error( ps_pen_paper_physics_player_preview( 2, 'epoch', $over_limit, null ) ),
	'The player preview accepted an effect beyond the field maximum.' );
$other_target = $character_program; $other_target['steps'][1]['target'] = 'target:strength';
$forbidden_effect = ps_pen_paper_physics_player_preview( 2, 'epoch', $other_target, null );
check_sync( is_wp_error( $forbidden_effect ) && 'player_physics_target_forbidden' === $forbidden_effect->code,
	'The player preview accepted an effect on another participant.' );
$original_rules = $GLOBALS['rules'];
$GLOBALS['rules']['fields'][] = array( 'id' => 'level', 'label' => 'Stufe', 'type' => 'number', 'min' => 1, 'max' => 10 );
$GLOBALS['rules']['progression'] = array( 'experience_field' => 'strength', 'level_field' => 'level',
	'thresholds' => array( array( 'experience' => 0, 'level' => 1 ), array( 'experience' => 5, 'level' => 2 ) ) );
$GLOBALS['character_state'] = array( 'active' => array( 'values' => array( 'strength' => 4, 'level' => 1 ) ), 'pending' => null );
$level_change = ps_pen_paper_physics_player_preview( 2, 'epoch', $character_program, null );
check_sync( is_wp_error( $level_change ) && false !== strpos( $level_change->message, 'Stufenänderung' ),
	'The player preview silently ignored a resulting level change.' );
$same_level_program = $character_program; $same_level_program['steps'][0]['operand']['value'] = -1;
$same_level = ps_pen_paper_physics_player_preview( 2, 'epoch', $same_level_program, null );
check_sync( is_array( $same_level ) && 3 === $same_level['state']['actor:strength'] && 1 === $same_level['state']['actor:level'],
	'The player preview rejected an experience change without a level change.' );
$direct_level_program = $character_program; $direct_level_program['steps'][1]['target'] = 'actor:level';
$direct_level = ps_pen_paper_physics_player_preview( 2, 'epoch', $direct_level_program, null );
check_sync( is_wp_error( $direct_level ) && false !== strpos( $direct_level->message, 'Stufen können nicht direkt' ),
	'The player preview accepted a direct change to a calculated level.' );
$GLOBALS['rules'] = $original_rules; unset( $GLOBALS['character_state'] );
$GLOBALS['document']['physics_programs'] = array( $program_id => $character_program );
$details = ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $character_program,
	array( 'actor' => 7, 'target' => 0 ), 'epoch', null, true );
check_sync( is_array( $details ) && 6 === $details['result']['state']['actor:strength'] &&
	$character_program === $details['result']['program'] && $character_program === $details['programs'][ $program_id ] &&
	$source['id'] === $details['symbols'][0]['id'] && array( 'items' => array(), 'npcs' => array() ) === $details['catalogue_sources'],
	'The character preview did not retain the native program and its snapshots.' );
$unrelated_id = '00000000-0000-4000-8000-000000000094';
$GLOBALS['document']['physics_programs'][ $unrelated_id ] = array(
	'version' => 2, 'name' => 'Andere Regel', 'description' => 'Nicht beteiligt.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => '00000000-0000-4000-8000-000000000093' ) ),
	),
);
$details = ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $character_program,
	array( 'actor' => 7, 'target' => 0 ), 'epoch', null, true );
check_sync( is_array( $details ) && 6 === $details['result']['state']['actor:strength'] && 1 === count( $details['symbols'] ),
	'An unrelated missing source blocked the actual character preview.' );
$item_tag = '00000000-0000-4000-8000-000000000098';
$npc_tag = '00000000-0000-4000-8000-000000000090';
$item_source = '00000000-0000-4000-8000-000000000091';
$npc_source = '00000000-0000-4000-8000-000000000092';
$item_key = 'item:' . $item_tag . ':property:Schaden';
$npc_key = 'npc:' . $npc_tag . ':value:Angriff';
$GLOBALS['items'] = array( 21 => array( 'revision' => 1, 'item' => array(
	'entry_tag' => $item_tag, 'name' => 'Schwert', 'kind' => 'weapon', 'properties' => array( 'Schaden' => '3' ),
) ) );
$GLOBALS['npcs'] = array( 22 => array( 'revision' => 1, 'status' => 'template', 'npc' => array(
	'entry_tag' => $npc_tag, 'name' => 'Wolf', 'kind' => 'npc', 'properties' => array(),
	'values' => array( array( 'label' => 'Angriff', 'value' => 10 ) ),
) ) );
foreach ( array( $item_source => $item_key, $npc_source => $npc_key ) as $id => $key ) {
	$GLOBALS['document']['physics_symbols'][ $id ] = array( 'kind' => 'source', 'scope' => 'runtime', 'label' => 'Testwert', 'keys' => array( $key ) );
}
$object_program = array( 'version' => 2, 'name' => 'Objekte', 'description' => 'Simuliert Wirkungen.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'effect', 'target' => $item_source, 'operator' => 'add' ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $item_source ) ),
	array( 'type' => 'effect', 'target' => $npc_source, 'operator' => 'subtract' ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $npc_source ) ),
	array( 'type' => 'effect', 'target' => $source['id'], 'operator' => 'add' ),
) );
$GLOBALS['document']['physics_programs'][ $program_id ] = $object_program;
$before_items = $GLOBALS['items']; $before_npcs = $GLOBALS['npcs'];
$preview = ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $object_program,
	array( 'actor' => 7, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $preview ) && 5 === $preview['state'][ $item_key ] && 5 === $preview['state'][ $npc_key ] &&
	9 === $preview['state']['actor:strength'] && $before_items === $GLOBALS['items'] && $before_npcs === $GLOBALS['npcs'],
	'The figure preview did not simulate shared item, bestiary, and figure state without writing: ' .
		( is_wp_error( $preview ) ? $preview->code . ' ' . $preview->message : json_encode( $preview ) ) );
$global_id = '00000000-0000-4000-8000-000000000089';
$GLOBALS['document']['physics_programs'][ $global_id ] = array(
	'version' => 2, 'name' => 'Weltregel', 'description' => 'Wirkt vor dem lokalen Ablauf.', 'steps' => array(
		array( 'type' => 'global', 'enabled' => true, 'trigger' => 'b2000001-0000-4000-8000-000000000001', 'priority' => 'before' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
		array( 'type' => 'effect', 'target' => $item_source, 'operator' => 'add' ),
	),
);
$preview = ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $object_program,
	array( 'actor' => 7, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $preview ) && 1 === count( $preview['global_runs'] ) &&
	5 === $preview['global_runs'][0]['result']['state'][ $item_key ] && 7 === $preview['result']['state'][ $item_key ] &&
	3 === $preview['result']['state'][ $npc_key ] && 7 === $preview['result']['state']['actor:strength'],
	'Global and local rules did not share the evolving object state.' );
unset( $GLOBALS['document']['physics_programs'][ $global_id ] );
$GLOBALS['items'][21]['item']['properties']['Schaden'] = 'nicht numerisch';
$invalid_preview = ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $object_program,
	array( 'actor' => 7, 'target' => 0 ), 'epoch', null );
check_sync( is_wp_error( $invalid_preview ), 'A nonnumeric catalogue effect target was accepted.' );
$GLOBALS['items'] = $before_items;
$level_id = '00000000-0000-4000-8000-000000000088';
$GLOBALS['document']['physics_symbols'][ $level_id ] = array(
	'kind' => 'source', 'scope' => 'runtime', 'label' => 'Stufe', 'keys' => array( 'npc:' . $npc_tag . ':level' ),
);
$level_program = $object_program;
$level_program['steps'] = array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'effect', 'target' => $level_id, 'operator' => 'subtract' ),
);
$GLOBALS['document']['physics_programs'][ $program_id ] = $level_program;
check_sync( is_wp_error( ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $level_program,
	array( 'actor' => 7, 'target' => 0 ), 'epoch', null ) ), 'A bestiary level change was accepted without recalculating derived values.' );
$GLOBALS['document']['physics_programs'][ $program_id ] = $object_program;
unset( $GLOBALS['document']['physics_symbols'][ $level_id ] );
$commit_preview = ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $object_program,
	array( 'actor' => 7, 'target' => 0 ), 'epoch', null, true );
check_sync( is_array( $commit_preview ) && 7 === $commit_preview['receipt_version'] &&
	'5' === $commit_preview['catalogue_plan'][21]['after']['item']['properties']['Schaden'] &&
	5 === $commit_preview['catalogue_plan'][22]['after']['npc']['values'][0]['value'] &&
	2 === $commit_preview['catalogue_plan'][21]['after']['revision'] &&
	$before_items === $GLOBALS['items'] && $before_npcs === $GLOBALS['npcs'],
	'The persistent preview did not plan the catalogue effects without writing.' );
foreach ( array( 'none', 'operation', 'copy' ) as $mode ) {
	$configured_program = $object_program; $configured_program['instance_propagation'] = $mode;
	$GLOBALS['document']['physics_programs'][ $program_id ] = $configured_program;
	$simulated = ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $configured_program,
		array( 'actor' => 7, 'target' => 0 ), 'epoch', null );
	$committed = ps_pen_paper_physics_program_character_preview( 1, '2', $program_id, $configured_program,
		array( 'actor' => 7, 'target' => 0 ), 'epoch', null, true );
	check_sync( is_array( $simulated ) && 5 === $simulated['state'][ $item_key ] &&
		( 'none' === $mode ? is_array( $committed ) : is_wp_error( $committed ) ) &&
		$before_items === $GLOBALS['items'] && $before_npcs === $GLOBALS['npcs'],
		'The propagation setting produced an incorrect catalogue preview.' );
}
$GLOBALS['items'] = array(); $GLOBALS['npcs'] = array();
unset( $GLOBALS['document']['physics_symbols'][ $item_source ], $GLOBALS['document']['physics_symbols'][ $npc_source ] );
$GLOBALS['document']['physics_programs'] = array();
$GLOBALS['catalogue_restricted'] = true;
check_sync( is_wp_error( ps_pen_paper_physics_source_index( 1, true ) ),
	'Ordinary internal index access unexpectedly bypassed catalogue permissions.' );
$internal_index = ps_pen_paper_physics_source_index( 1, true, true, null, true );
check_sync( is_array( $internal_index ) && find_source( $internal_index, 'actor:strength' ),
	'The game-event index could not read restricted universe catalogues internally.' );
$GLOBALS['items'] = array( array( 'revision' => 1, 'item' => array(
	'entry_tag' => $item_tag, 'name' => 'Schwert', 'kind' => 'weapon', 'properties' => array( 'Schaden' => '3' ),
) ) );
$internal_sources = ps_pen_paper_physics_program_catalogue_sources( 1, array( 'item:' . $item_tag . ':property:Schaden' ), true );
check_sync( is_array( $internal_sources ) && '3' === $internal_sources['items'][ $item_tag ]['properties']['Schaden'] &&
	is_wp_error( ps_pen_paper_physics_program_catalogue_sources( 1, array( 'item:' . $item_tag . ':property:Schaden' ) ) ),
	'Game-event catalogue access did not preserve the normal permission boundary.' );
$secret_id = '00000000-0000-4000-8000-000000000095';
$secret_source_id = '00000000-0000-4000-8000-000000000096';
$inventory_id = '00000000-0000-4000-8000-000000000097';
$GLOBALS['items'][0]['item']['tags'] = array( 'GeheimerTag' );
$GLOBALS['document']['physics_symbols'][ $secret_id ] = array(
	'kind' => 'tag', 'scope' => 'universe', 'label' => 'GeheimerTag', 'keys' => array( 'GeheimerTag' ),
);
$GLOBALS['document']['physics_symbols'][ $secret_source_id ] = array(
	'kind' => 'source', 'scope' => 'runtime', 'label' => 'Geheimer Schaden', 'keys' => array( 'item:' . $item_tag . ':property:Schaden' ),
);
$GLOBALS['document']['physics_symbols'][ $inventory_id ] = array(
	'kind' => 'source', 'scope' => 'runtime', 'label' => 'Inventar', 'keys' => array( 'actor:inventory:tag:GeheimerTag' ),
);
$GLOBALS['not_universe_manager'] = true;
$player_result = ps_pen_paper_physics_player_preview( 2, 'epoch', $player_program, null );
check_sync( is_array( $player_result ) && 4 === $player_result['value'],
	'A campaign member without catalogue permissions could not preview their own value.' );
foreach ( array( $secret_id, $secret_source_id, $inventory_id ) as $id ) {
	$private_program = $player_program; $private_program['steps'][0]['operand']['value'] = $id;
	$private_result = ps_pen_paper_physics_player_preview( 2, 'epoch', $private_program, null );
	check_sync( is_wp_error( $private_result ) && 'player_physics_source_forbidden' === $private_result->code &&
		false === strpos( $private_result->message, 'Geheimer' ),
		'The player preview disclosed an unauthorized catalogue symbol or source: ' . $id . ' / ' . ( is_wp_error( $private_result ) ? $private_result->code : 'success' ) );
}
$GLOBALS['not_universe_manager'] = false; $GLOBALS['revoke_on_lock'] = true;
$private_program = $player_program; $private_program['steps'][0]['operand']['value'] = $secret_id;
$private_result = ps_pen_paper_physics_player_preview( 2, 'epoch', $private_program, null );
check_sync( is_wp_error( $private_result ) && 'player_physics_source_forbidden' === $private_result->code,
	'The player preview used universe permissions revoked before the lock.' );
$GLOBALS['revoke_on_lock'] = false;
$GLOBALS['gear_items'] = array( array( 'item' => array( 'entry_tag' => $item_tag, 'tags' => array( 'GeheimerTag' ), 'categories' => array() ) ) );
$own_tag_program = $player_program; $own_tag_program['steps'][0]['operand']['value'] = $secret_id;
$own_tag = ps_pen_paper_physics_player_preview( 2, 'epoch', $own_tag_program, null );
check_sync( is_array( $own_tag ) && 'GeheimerTag' === $own_tag['value'], 'The player could not use a tag from their own inventory.' );
$own_tag_program['steps'][0]['operand']['value'] = $inventory_id;
$own_inventory = ps_pen_paper_physics_player_preview( 2, 'epoch', $own_tag_program, null );
check_sync( is_array( $own_inventory ) && true === $own_inventory['value'], 'The player could not query their own inventory by symbol.' );
$GLOBALS['not_owner'] = true;
check_sync( is_wp_error( ps_pen_paper_physics_player_preview( 2, 'epoch', $player_program, null ) ),
	'A player could preview another user’s character.' );
$GLOBALS['not_owner'] = false; $GLOBALS['no_campaign_access'] = true;
check_sync( is_wp_error( ps_pen_paper_physics_player_preview( 2, 'epoch', $player_program, null ) ),
	'A player without campaign access could preview a character.' );
$GLOBALS['no_campaign_access'] = false; $GLOBALS['not_universe_manager'] = false; $GLOBALS['gear_items'] = array();
unset( $GLOBALS['document']['physics_symbols'][ $secret_id ], $GLOBALS['document']['physics_symbols'][ $secret_source_id ],
	$GLOBALS['document']['physics_symbols'][ $inventory_id ] );
$GLOBALS['items'] = array(); $GLOBALS['catalogue_restricted'] = false;
$proposed = $GLOBALS['document'];
$proposed['chapters'] = array( array( 'tags' => array( 'Wald' ) ) );
$reconciled = ps_pen_paper_physics_reconcile_universe_document( 1, $proposed );
$forest = array_filter( $reconciled['physics_symbols'], static function ( $symbol ) {
	return 'tag' === $symbol['kind'] && in_array( 'Wald', $symbol['keys'], true );
} );
check_sync( count( $forest ) === 1 && ! isset( $GLOBALS['document']['chapters'] ),
	'Pending universe data was not reconciled without modifying the stored document.' );
$GLOBALS['fail_commit'] = true;
$failed = ps_pen_paper_create_physics_symbol( 1, 'tag', 'universe', 'Rollback', 'Rollback', '2', 'epoch' );
check_sync( is_wp_error( $failed ) && 'commit_failed' === $failed->code && 2 === $GLOBALS['document']['revision'],
	'A failed commit returned a successful index or retained its changes.' );
$GLOBALS['fail_commit'] = false;
$index = ps_pen_paper_sync_physics_symbol_index( 1, '2', 'epoch' );
check_sync( is_array( $index ) && 2 === $GLOBALS['document']['revision'], 'Unchanged synchronization was not idempotent.' );

$GLOBALS['rules']['fields'][] = array( 'id' => 'speed', 'label' => 'Tempo', 'type' => 'number' );
check_sync( ps_pen_paper_physics_source_index( 1 )['symbol_index_sync_required'], 'New source was not detected.' );
$saved = ps_pen_paper_atomic_event( 1, static function () { return ps_pen_paper_physics_sync_written_source( 1 ); } );
$index = ps_pen_paper_physics_source_index( 1 );
check_sync( true === $saved && 3 === $GLOBALS['document']['revision'], 'Automatic source synchronization did not commit.' );
check_sync( is_array( $index ) && ! $index['symbol_index_sync_required'] && find_source( $index, 'actor:speed' ), 'New source was not synchronized.' );
check_sync( $source['id'] === find_source( $index, 'actor:strength' )['id'], 'Existing source UUID changed.' );
$saved = ps_pen_paper_atomic_event( 1, static function () { return ps_pen_paper_physics_sync_written_source( 1 ); } );
check_sync( true === $saved && 3 === $GLOBALS['document']['revision'], 'Unchanged automatic synchronization changed the revision.' );

$GLOBALS['rules']['fields'] = array( $GLOBALS['rules']['fields'][1] );
$index = ps_pen_paper_physics_source_index( 1 );
check_sync( ! find_source( $index, 'actor:strength' )['active'], 'Removed source was not marked inactive.' );
$GLOBALS['rules']['fields'][] = array( 'id' => 'strength', 'label' => 'Kraft', 'type' => 'attribute' );
$index = ps_pen_paper_physics_source_index( 1 );
check_sync( find_source( $index, 'actor:strength' )['active'] && $source['id'] === find_source( $index, 'actor:strength' )['id'], 'Restored source lost its UUID.' );

$index = ps_pen_paper_create_physics_symbol( 1, 'tag', 'universe', 'Test', 'Test', '3', 'epoch' );
check_sync( is_array( $index ) && 4 === $GLOBALS['document']['revision'], 'Creating a symbol did not commit.' );
$tag = array_values( array_filter( $index['symbols'], static function ( $symbol ) { return 'tag' === $symbol['kind'] && 'Test' === $symbol['value']; } ) )[0];
$index = ps_pen_paper_create_physics_symbol( 1, 'tag', 'universe', 'Test', 'Test', '4', 'epoch' );
check_sync( is_array( $index ) && 4 === $GLOBALS['document']['revision'], 'Creating an existing symbol was not idempotent.' );
$index = ps_pen_paper_rename_physics_symbol( 1, $tag['id'], 'Neu', '4', 'epoch' );
check_sync( is_array( $index ) && 5 === $GLOBALS['document']['revision'] && 'Neu' === $GLOBALS['document']['physics_symbols'][ $tag['id'] ]['label'], 'Renaming a symbol did not commit.' );
$index = ps_pen_paper_rename_physics_symbol( 1, $tag['id'], 'Neu', '5', 'epoch' );
check_sync( is_array( $index ) && 5 === $GLOBALS['document']['revision'], 'Unchanged rename was not idempotent.' );
check_sync( is_wp_error( ps_pen_paper_sync_physics_symbol_index( 1, '4', 'epoch' ) ), 'Stale synchronization was accepted.' );

$GLOBALS['items'] = array( array( 'revision' => 1, 'item' => array(
	'entry_tag' => $source['id'], 'name' => 'Collision', 'kind' => 'item', 'properties' => array(),
) ) );
$collision = ps_pen_paper_physics_source_index( 1 );
check_sync( is_wp_error( $collision ) && 'physics_symbol_collision' === $collision->code, 'Symbol collisions were not reported.' );
$before_collision = $GLOBALS['document'];
$collision = ps_pen_paper_sync_physics_symbol_index( 1, '5', 'epoch' );
check_sync( is_wp_error( $collision ) && 'physics_symbol_collision' === $collision->code && $before_collision === $GLOBALS['document'],
	'Synchronization did not roll back after an index collision.' );

$GLOBALS['items'] = array();
$save_program = array( 'version' => 2, 'name' => 'Weitergabe', 'description' => 'Einstellung speichern.',
	'steps' => array(), 'instance_propagation' => 'operation' );
$saved_id = ps_pen_paper_save_universe_physics_program( 1, '', $save_program, '5', 'epoch' );
check_sync( is_string( $saved_id ) && $save_program === $GLOBALS['document']['physics_programs'][ $saved_id ] &&
	6 === $GLOBALS['document']['revision'], 'The operation propagation setting was not saved.' );
$save_program['instance_propagation'] = 'copy';
check_sync( $saved_id === ps_pen_paper_save_universe_physics_program( 1, $saved_id, $save_program, '6', 'epoch' ) &&
	$save_program === $GLOBALS['document']['physics_programs'][ $saved_id ], 'The copy propagation setting was not saved.' );
$before_invalid = $GLOBALS['document'];
$save_program['instance_propagation'] = 'unknown';
check_sync( is_wp_error( ps_pen_paper_save_universe_physics_program( 1, $saved_id, $save_program, '7', 'epoch' ) ) &&
	$before_invalid === $GLOBALS['document'], 'An invalid propagation setting was saved.' );
$save_program['instance_propagation'] = 'none';
check_sync( is_wp_error( ps_pen_paper_save_universe_physics_program( 1, $saved_id, $save_program, '6', 'epoch' ) ) &&
	$before_invalid === $GLOBALS['document'], 'A stale propagation setting was saved.' );
$GLOBALS['fail_commit'] = true;
check_sync( is_wp_error( ps_pen_paper_save_universe_physics_program( 1, $saved_id, $save_program, '7', 'epoch' ) ) &&
	$before_invalid === $GLOBALS['document'], 'A failed commit retained a changed propagation setting.' );
unset( $GLOBALS['fail_commit'] );
check_sync( $saved_id === ps_pen_paper_save_universe_physics_program( 1, $saved_id, $save_program, '7', 'epoch' ) &&
	$save_program === $GLOBALS['document']['physics_programs'][ $saved_id ], 'Disabling propagation was not saved.' );

$GLOBALS['items'] = $before_items; $GLOBALS['npcs'] = $before_npcs;
foreach ( array( $item_source => $item_key, $npc_source => $npc_key ) as $id => $key ) {
	$GLOBALS['document']['physics_symbols'][ $id ] = array( 'kind' => 'source', 'scope' => 'runtime', 'label' => 'Testwert', 'keys' => array( $key ) );
}
$template_program = $object_program;
array_pop( $template_program['steps'] );
$template_id = ps_pen_paper_save_universe_physics_program( 1, '', $template_program, '8', 'epoch' );
check_sync( is_string( $template_id ), 'The catalogue execution rule could not be saved.' );
$prepared = ps_pen_paper_prepare_program_character_execution( 1, '9', $template_id, $template_program,
	array( 'actor' => 0, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $prepared ) && isset( $prepared['token'] ), 'Catalogue execution preparation failed.' );
$GLOBALS['fail_npc_write'] = true;
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $template_program, array( 'actor' => 0, 'target' => 0 ), null, $template_id );
check_sync( is_wp_error( $result ) && $GLOBALS['items'] === $before_items && $GLOBALS['npcs'] === $before_npcs &&
	empty( $GLOBALS['execution_events'] ) && empty( $GLOBALS['catalogue_events'] ), 'A failed catalogue write did not roll back all changes.' );
unset( $GLOBALS['fail_npc_write'] );
$GLOBALS['items'][21]['item']['properties']['Schaden'] = '4';
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $template_program, array( 'actor' => 0, 'target' => 0 ), null, $template_id );
check_sync( is_wp_error( $result ) && '4' === $GLOBALS['items'][21]['item']['properties']['Schaden'] && $GLOBALS['npcs'] === $before_npcs,
	'A changed catalogue source did not invalidate the prepared execution.' );
$GLOBALS['items'] = $before_items;
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $template_program, array( 'actor' => 0, 'target' => 0 ), null, $template_id );
check_sync( true === $result && '5' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	5 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] &&
	7 === $GLOBALS['execution_events'][0]['physics']['version'] &&
	$prepared['token'] === $GLOBALS['catalogue_events'][0]['physics_execution_id'] &&
	$prepared['token'] === $GLOBALS['catalogue_events'][1]['physics_execution_id'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The catalogue effects and their replayable receipt were not committed.' );
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $template_program, array( 'actor' => 0, 'target' => 0 ), null, $template_id );
check_sync( is_wp_error( $result ), 'The same catalogue execution was applied twice.' );

$GLOBALS['rules']['fields'] = array( array( 'id' => 'strength', 'label' => 'Kraft', 'type' => 'attribute', 'min' => 0, 'max' => 20 ) );
$GLOBALS['items'] = $before_items; $GLOBALS['npcs'] = $before_npcs;
$GLOBALS['character_state'] = array( 'revision' => 1, 'active' => array( 'values' => array( 'strength' => 4 ) ), 'pending' => null );
$original_character = $GLOBALS['character_state'];
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$game_program = $object_program;
array_unshift( $game_program['steps'], array( 'type' => 'global', 'enabled' => true,
	'trigger' => 'a10a0001-0000-4000-8000-000000000001', 'priority' => 'before' ) );
$GLOBALS['document']['physics_programs'] = array( $global_id => $game_program );
$scope = (object) array( 'ID' => 2, 'post_type' => 'pspp_campaign' );
$universe = ps_pen_paper_get_universe( 1 );
$character = ps_pen_paper_get_character( $scope, 7 );
$event = array( 'event' => 'item_use', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
	'success' => null, 'kind' => 'weapon', 'categories' => array(), 'entry_tag' => $item_tag );
$GLOBALS['catalogue_restricted'] = true;
$run_game = static function ( $game_event, $require_global = false ) use ( $scope, $universe, $character, &$game_receipt ) {
	return ps_pen_paper_adventure_action_transaction( $scope, array( 1, 2, 7 ), 7, static function ( &$cache_ids ) use ( $scope, $universe, $character, $game_event, $require_global, &$game_receipt ) {
		$game_receipt = ps_pen_paper_execute_physics_game_event_locked( $scope, $universe, $character,
			$GLOBALS['character_state'], $game_event, array( 'aliases' => array(), 'require_global' => $require_global ), $cache_ids );
		return is_wp_error( $game_receipt ) ? $game_receipt : 1;
	} );
};
$GLOBALS['document']['physics_programs'][ $global_id ] = array(
	'version' => 2, 'name' => 'Prozentwirkung', 'description' => 'Prozentuale Gegenstandswirkung',
	'steps' => array(
		array( 'type' => 'global', 'enabled' => true, 'trigger' => 'a10a0001-0000-4000-8000-000000000001', 'priority' => 'before' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:strength' ) ),
		array( 'type' => 'math', 'operator' => 'percent', 'operand' => array( 'type' => 'literal', 'value' => 100 ), 'rounding' => 'nearest' ),
		array( 'type' => 'effect', 'target' => 'actor:strength', 'operator' => 'subtract' ),
	),
);
$result = $run_game( $event, true );
check_sync( true === $result && 0 === $GLOBALS['character_state']['active']['values']['strength'] &&
	6 === $game_receipt['version'] && ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The item-triggered percentage effect was not saved with a replayable receipt.' );
$life_id = '00000000-0000-4000-8000-000000000099';
$GLOBALS['rules']['fields'][] = array( 'id' => $life_id, 'label' => 'Leben', 'type' => 'resource', 'min' => 0, 'max' => 100 );
$GLOBALS['character_state'] = $original_character;
$GLOBALS['character_state']['active']['values'][ $life_id ] = array( 'current' => 8, 'maximum' => 20 );
$GLOBALS['execution_events'] = array();
$maximum_program = array(
	'version' => 2, 'name' => 'Lebensverlust', 'description' => 'Anteil des Maximums',
	'steps' => array(
		array( 'type' => 'global', 'enabled' => true, 'trigger' => 'a10a0001-0000-4000-8000-000000000001', 'priority' => 'before' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'source', 'value' => 'actor:resource:' . $life_id . ':maximum' ) ),
		array( 'type' => 'math', 'operator' => 'percent', 'operand' => array( 'type' => 'literal', 'value' => 25 ), 'rounding' => 'nearest' ),
		array( 'type' => 'effect', 'target' => 'actor:' . $life_id, 'operator' => 'subtract' ),
	),
);
$GLOBALS['document']['physics_programs'][ $global_id ] = $maximum_program;
$GLOBALS['catalogue_restricted'] = false;
$manual = ps_pen_paper_physics_program_character_preview( 1, (string) $GLOBALS['document']['revision'], $global_id,
	$maximum_program, array( 'actor' => 7, 'target' => 0 ), 'epoch', null, true );
check_sync( is_array( $manual ) && 3 === $manual['effects']['states'][7]['values'][ $life_id ]['current'],
	'The manual preview did not use the individual resource maximum.' );
$GLOBALS['catalogue_restricted'] = true;
$result = $run_game( $event, true );
check_sync( true === $result && 3 === $GLOBALS['character_state']['active']['values'][ $life_id ]['current'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The item-triggered resource maximum percentage was not saved with a replayable receipt.' );
$tampered = $GLOBALS['execution_events'][0];
$tampered['physics']['sequence']['global_runs'][0]['result']['facts'][ 'actor:resource:' . $life_id . ':maximum' ] = 21;
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A forged resource maximum was accepted.' );
$GLOBALS['character_state']['active']['values'][ $life_id ] = array( 'current' => 8, 'maximum' => 20 );
$GLOBALS['execution_events'] = array();
$GLOBALS['document']['physics_programs'][ $global_id ]['steps'][1]['operand'] = array( 'type' => 'literal', 'value' => 4 );
$result = $run_game( $event, true );
check_sync( true === $result, 'The legacy-compatible resource receipt could not be created.' );
$legacy = $GLOBALS['execution_events'][0];
$maximum_key = 'actor:resource:' . $life_id . ':maximum';
unset( $legacy['physics']['sequence']['global_runs'][0]['result']['facts'][ $maximum_key ] );
unset( $legacy['physics']['sequence']['result']['facts'][ $maximum_key ] );
unset( $legacy['physics']['result']['facts'][ $maximum_key ] );
check_sync( ps_pen_paper_valid_physics_execution_event( $legacy ), 'An older receipt without resource maximum facts was rejected.' );
array_pop( $GLOBALS['rules']['fields'] );
$GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$GLOBALS['document']['physics_programs'][ $global_id ] = $game_program;
$GLOBALS['document']['physics_programs'][ $global_id ]['steps'][0]['enabled'] = false;
check_sync( is_wp_error( $run_game( $event, true ) ) && $original_character === $GLOBALS['character_state'] &&
	empty( $GLOBALS['execution_events'] ) && empty( $GLOBALS['catalogue_events'] ),
	'A disabled global rule allowed a physics-only item event.' );
$GLOBALS['document']['physics_programs'][ $global_id ]['steps'][0]['enabled'] = true;
$GLOBALS['fail_npc_write'] = true;
$result = $run_game( $event, true );
check_sync( is_wp_error( $result ) && $before_items === $GLOBALS['items'] && $before_npcs === $GLOBALS['npcs'] &&
	$original_character === $GLOBALS['character_state'] && empty( $GLOBALS['catalogue_events'] ) && empty( $GLOBALS['execution_events'] ),
	'A failed game-event catalogue write did not roll back the character and all templates.' );
unset( $GLOBALS['fail_npc_write'] );
$result = $run_game( $event, true );
check_sync( true === $result && '5' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	5 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 9 === $GLOBALS['character_state']['active']['values']['strength'] &&
	7 === $game_receipt['version'] && ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ) &&
	$game_receipt['id'] === $GLOBALS['catalogue_events'][0]['physics_execution_id'] &&
	$game_receipt['id'] === $GLOBALS['catalogue_events'][1]['physics_execution_id'],
	'The game event did not atomically apply and record shared character and catalogue effects: ' .
		( is_wp_error( $result ) ? $result->code . ' ' . $result->message : '' ) );
$GLOBALS['items'] = $before_items; $GLOBALS['npcs'] = $before_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$GLOBALS['document']['physics_programs'][ $global_id ]['instance_propagation'] = 'operation';
check_sync( is_wp_error( $run_game( $event ) ) && $before_items === $GLOBALS['items'] && $before_npcs === $GLOBALS['npcs'] &&
	$original_character === $GLOBALS['character_state'] && empty( $GLOBALS['execution_events'] ),
	'An unsupported propagation mode was not rejected atomically during a game event.' );
unset( $GLOBALS['document']['physics_programs'][ $global_id ]['instance_propagation'] );
$GLOBALS['items'][21]['item']['properties']['Schaden'] = 'nicht numerisch';
check_sync( is_wp_error( $run_game( $event ) ) && $original_character === $GLOBALS['character_state'] && empty( $GLOBALS['execution_events'] ),
	'A nonnumeric game-event target was not rejected before writing.' );
$GLOBALS['items'] = $before_items;
$GLOBALS['document']['physics_programs'][ $global_id ]['steps'][0]['trigger'] = 'a10a0001-0000-4000-8000-000000000003';
$npc_event = array( 'event' => 'npc_decision', 'tags' => array(), 'properties' => array(), 'reaction_total' => 12,
	'success' => true, 'kind' => 'npc', 'categories' => array(), 'entry_tag' => $npc_tag );
check_sync( true === $run_game( $npc_event ) && 5 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] &&
	9 === $GLOBALS['character_state']['active']['values']['strength'] &&
	7 === $game_receipt['version'] && ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The NPC reaction did not apply and record catalogue effects.' );
$GLOBALS['items'] = $before_items; $GLOBALS['npcs'] = $before_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$GLOBALS['document']['physics_programs'] = array();
check_sync( is_wp_error( $run_game( $event, true ) ) && $before_items === $GLOBALS['items'] &&
	$before_npcs === $GLOBALS['npcs'] && $original_character === $GLOBALS['character_state'] &&
	empty( $GLOBALS['execution_events'] ) && empty( $GLOBALS['catalogue_events'] ),
	'A physics-only item event without a matching rule changed state.' );
check_sync( true === $run_game( $event ) && 6 === $game_receipt['version'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ) &&
	$before_items === $GLOBALS['items'] && $before_npcs === $GLOBALS['npcs'] && $original_character === $GLOBALS['character_state'],
	'A game event without catalogue targets did not retain the version 6 behavior.' );
$watch_id = '00000000-0000-4000-8000-000000000087';
$watch_program = array( 'version' => 2, 'name' => 'Folgewirkung', 'description' => 'Reagiert auf Schaden.', 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => 'b2000001-0000-4000-8000-000000000002', 'priority' => 'before', 'watch' => $item_source ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
	array( 'type' => 'effect', 'target' => $npc_source, 'operator' => 'add' ),
) );
$GLOBALS['document']['physics_programs'] = array( $global_id => $game_program, $watch_id => $watch_program );
$GLOBALS['execution_events'] = array();
$result = $run_game( $event );
check_sync( true === $result && '5' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	6 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 9 === $GLOBALS['character_state']['active']['values']['strength'] &&
	8 === $game_receipt['version'] && count( $game_receipt['sequence']['chain_runs'] ) === 1 &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The game event did not persist and replay the chained catalogue and character effects: ' .
		( is_wp_error( $result ) ? $result->code . ' ' . $result->message : '' ) );
$tampered = $GLOBALS['execution_events'][0];
$tampered['physics']['sequence']['final_state'][ $npc_key ]++;
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A modified chain final state was accepted.' );
$GLOBALS['items'] = $before_items; $GLOBALS['npcs'] = $before_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$GLOBALS['document']['physics_programs'][ $watch_id ]['instance_propagation'] = 'copy';
check_sync( is_wp_error( $run_game( $event ) ) && $before_items === $GLOBALS['items'] && $before_npcs === $GLOBALS['npcs'] &&
	$original_character === $GLOBALS['character_state'] && empty( $GLOBALS['execution_events'] ),
	'An unsupported propagation mode in a chained rule was not rejected atomically.' );
unset( $GLOBALS['document']['physics_programs'][ $watch_id ]['instance_propagation'] );
$GLOBALS['document']['physics_programs'][ $watch_id ]['steps'][2]['target'] = $item_source;
check_sync( is_wp_error( $run_game( $event ) ) && $before_items === $GLOBALS['items'] && $before_npcs === $GLOBALS['npcs'] &&
	$original_character === $GLOBALS['character_state'] && empty( $GLOBALS['execution_events'] ) && empty( $GLOBALS['catalogue_events'] ),
	'An endless chain did not abort the entire game event.' );
$GLOBALS['catalogue_restricted'] = false;
$GLOBALS['document']['physics_programs'] = array( $program_id => $template_program, $watch_id => $watch_program );
$revision = (string) $GLOBALS['document']['revision'];
$prepared = ps_pen_paper_prepare_program_character_execution( 1, $revision, $program_id, $template_program,
	array( 'actor' => 0, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $prepared ) && count( $prepared['result']['chain_runs'] ) === 1,
	'The manual preview did not include its reachable chained rule.' );
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $template_program,
	array( 'actor' => 0, 'target' => 0 ), null, $program_id );
check_sync( true === $result && '5' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	6 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 8 === $GLOBALS['execution_events'][0]['physics']['version'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The manual execution did not persist and replay the chained catalogue effects.' );
$revision = (string) $GLOBALS['document']['revision'];
$saved_watch_id = ps_pen_paper_save_universe_physics_program( 1, '', $watch_program, $revision, 'epoch' );
check_sync( is_string( $saved_watch_id ) && $watch_program === $GLOBALS['document']['physics_programs'][ $saved_watch_id ],
	'The change listener and watched source were not persisted.' );
$invalid_watch = $watch_program;
$invalid_watch['steps'][0]['watch'] = '00000000-0000-4000-8000-000000000086';
$saved_before = $GLOBALS['document'];
check_sync( is_wp_error( ps_pen_paper_save_universe_physics_program( 1, $saved_watch_id, $invalid_watch,
	(string) $saved_before['revision'], 'epoch' ) ) && $saved_before === $GLOBALS['document'],
	'A listener with an unavailable watched source was saved.' );

$GLOBALS['items'] = $before_items; $GLOBALS['npcs'] = $before_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$GLOBALS['document']['time'] = ps_pen_paper_prepare_universe_time( array(
	'units' => "Stunde | 24\nTag", 'cycles' => 'Tagesphase | Stunde | 24 | 0',
	'position' => '3 | 0', 'numerator' => '0', 'denominator' => '1',
), null, time() );
$index = ps_pen_paper_sync_physics_symbol_index( 1, (string) $GLOBALS['document']['revision'], 'epoch' );
$time_key = 'universe:time:cycle:' . hash( 'sha256', 'Tagesphase' );
$time_symbol = find_source( $index, $time_key );
$count_key = 'universe:time:cycle_count:' . hash( 'sha256', 'Tagesphase' );
$count_symbol = find_source( $index, $count_key );
check_sync( is_array( $index ) && $time_symbol && $time_symbol['active'] &&
	$count_symbol && $count_symbol['active'] && ! empty( $index['libraries']['time']['available'] ),
	'The calendar cycle and its elapsed count were not synchronized as editor sources.' );
$time_program = array( 'version' => 2, 'name' => 'Nachts', 'description' => 'Wirkt bei der dritten Tagesphase.',
	'steps' => array(
		array( 'type' => 'global', 'enabled' => true, 'trigger' => 'a10a0001-0000-4000-8000-000000000001', 'priority' => 'before' ),
		array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $time_symbol['id'] ) ),
		array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => 3 ),
			'then' => array(
				array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
				array( 'type' => 'effect', 'target' => 'actor:strength', 'operator' => 'add' ),
			), 'else' => array() ),
	) );
$GLOBALS['document']['physics_programs'] = array( $global_id => $time_program );
$result = $run_game( $event, true );
check_sync( true === $result && 6 === $GLOBALS['character_state']['active']['values']['strength'] &&
	9 === $game_receipt['version'] && ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'A time-dependent game rule did not run with a verifiable time snapshot.' );
$time_event = $GLOBALS['execution_events'][0];
$GLOBALS['document']['time']['tick'] = 4;
check_sync( ps_pen_paper_valid_physics_execution_event( $time_event ), 'A later clock change invalidated a frozen receipt.' );
$tampered = $time_event; $tampered['physics']['time_snapshot']['clock']['tick'] = 4;
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A changed time snapshot was accepted.' );
$tampered = $time_event; $tampered['physics']['time_snapshot']['keys'] = array();
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A receipt without its time source was accepted.' );
$tampered = $time_event; unset( $tampered['physics']['time_snapshot'] );
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A time-dependent receipt without a snapshot was accepted.' );
$GLOBALS['document']['time']['tick'] = 3;
$GLOBALS['character_state'] = $original_character; $GLOBALS['execution_events'] = array();
$revision = (string) $GLOBALS['document']['revision'];
$prepared = ps_pen_paper_prepare_program_character_execution( 1, $revision, $global_id, $time_program,
	array( 'actor' => 7, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $prepared ), 'The time-dependent execution could not be prepared.' );
$GLOBALS['document']['time']['tick'] = 4;
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $time_program,
	array( 'actor' => 7, 'target' => 0 ), null, $global_id );
check_sync( is_wp_error( $result ) && $original_character === $GLOBALS['character_state'] && empty( $GLOBALS['execution_events'] ),
	'A changed clock did not invalidate the prepared execution.' );
$GLOBALS['document']['time']['tick'] = 3;
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $time_program,
	array( 'actor' => 7, 'target' => 0 ), null, $global_id );
check_sync( true === $result && 6 === $GLOBALS['character_state']['active']['values']['strength'] &&
	9 === $GLOBALS['execution_events'][0]['physics']['version'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The manual time-dependent execution did not commit a replayable receipt.' );
$GLOBALS['items'] = $before_items; $GLOBALS['npcs'] = $before_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$chained_time_program = $game_program;
array_splice( $chained_time_program['steps'], 1, 0, array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $time_symbol['id'] ) ),
) );
$GLOBALS['document']['physics_programs'] = array( $global_id => $chained_time_program, $watch_id => $watch_program );
$result = $run_game( $event );
check_sync( true === $result && 9 === $game_receipt['version'] && count( $game_receipt['sequence']['chain_runs'] ) === 1 &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'A time-dependent chain did not produce a replayable receipt.' );

$realtime_document = $GLOBALS['document'];
$realtime_document['time']['anchor'] = time() - 10;
$realtime_document['time']['rate'] = array( 'numerator' => 1, 'denominator' => 1000000 );
$replay = array( 'clock' => $realtime_document['time'], 'at' => time() - 5, 'keys' => array( $time_key ) );
check_sync( $replay === ps_pen_paper_physics_program_time_snapshot( $realtime_document, $replay['keys'], $replay ),
	'Real time passing without a tick invalidated the prepared snapshot.' );
$realtime_document['time']['rate']['denominator'] = 1;
$replay['clock'] = $realtime_document['time'];
check_sync( is_wp_error( ps_pen_paper_physics_program_time_snapshot( $realtime_document, $replay['keys'], $replay ) ),
	'A realtime tick advance did not invalidate the prepared snapshot.' );
check_sync( is_wp_error( ps_pen_paper_physics_program_time_snapshot( array(), array( $time_key ) ) ),
	'A missing calendar did not produce an error.' );

$GLOBALS['document']['time']['tick'] = 27;
$count_program = $time_program;
$count_program['steps'][1]['operand']['value'] = $count_symbol['id'];
$count_program['steps'][2]['operand']['value'] = 1;
$GLOBALS['document']['physics_programs'] = array( $global_id => $count_program );
$GLOBALS['character_state'] = $original_character; $GLOBALS['execution_events'] = array();
$result = $run_game( $event, true );
check_sync( true === $result && 6 === $GLOBALS['character_state']['active']['values']['strength'] &&
	9 === $game_receipt['version'] && array( $count_key ) === $game_receipt['time_snapshot']['keys'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ) &&
	ps_pen_paper_valid_physics_execution_event( $time_event ),
	'An elapsed-cycle source did not run and replay without invalidating older time receipts.' );

$GLOBALS['document']['time']['cycles'][0]['name'] = 'Neue Tagesphase';
$index = ps_pen_paper_sync_physics_symbol_index( 1, (string) $GLOBALS['document']['revision'], 'epoch' );
$old_time_symbol = find_source( $index, $time_key );
check_sync( $old_time_symbol && ! $old_time_symbol['active'] &&
	find_source( $index, 'universe:time:cycle:' . hash( 'sha256', 'Neue Tagesphase' ) )['active'],
	'Renaming a cycle did not deactivate its old source and create the new source.' );

$GLOBALS['items'] = $before_items; $GLOBALS['npcs'] = $before_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['items'][21]['item']['tags'] = array( 'Pflanze' );
$GLOBALS['npcs'][22]['npc']['tags'] = array( 'Pflanze' );
$GLOBALS['items'][21]['item']['categories'] = array( 'Wald' );
$GLOBALS['npcs'][22]['npc']['categories'] = array( 'Wald' );
$group_items = $GLOBALS['items']; $group_npcs = $GLOBALS['npcs'];
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$index = ps_pen_paper_sync_physics_symbol_index( 1, (string) $GLOBALS['document']['revision'], 'epoch' );
$tag_symbol = null; $npc_category = null;
foreach ( $index['symbols'] as $candidate ) {
	if ( 'tag' === $candidate['kind'] && 'Pflanze' === $candidate['value'] && $candidate['active'] ) { $tag_symbol = $candidate; }
	if ( 'category' === $candidate['kind'] && 'npc' === $candidate['scope'] && 'Wald' === $candidate['value'] && $candidate['active'] ) { $npc_category = $candidate; }
}
check_sync( is_array( $tag_symbol ) && is_array( $npc_category ), 'A catalogue tag or category was not available as a group watcher.' );
$group_watch = array( 'version' => 2, 'name' => 'Pflanzenreaktion', 'description' => 'Reagiert auf geänderte Pflanzenwerte.', 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => 'b2000001-0000-4000-8000-000000000002', 'priority' => 'before', 'watch' => $tag_symbol['id'] ),
	array( 'type' => 'event', 'source' => 'changed_after', 'key' => '' ),
	array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => 5 ),
		'then' => array(
			array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
			array( 'type' => 'effect', 'target' => 'event:changed_target', 'operator' => 'subtract' ),
		), 'else' => array() ),
) );
$GLOBALS['document']['physics_programs'] = array( $global_id => $game_program, $watch_id => $group_watch );
$result = $run_game( $event );
check_sync( true === $result && '4' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	4 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 10 === $game_receipt['version'] &&
	4 === count( $game_receipt['sequence']['chain_runs'] ) &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The tag watcher did not react to both matching catalogue entries and replay their individual effects: ' .
		( is_wp_error( $result ) ? $result->code . ' ' . $result->message : '' ) );
$group_event = $GLOBALS['execution_events'][0];
$tampered = $group_event; $tampered['physics']['catalogue_sources']['items'][ $item_tag ]['tags'] = array();
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A group receipt accepted altered membership.' );
$tampered = $group_event; $tampered['physics']['version'] = 8;
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A group execution was accepted as an older receipt version.' );
$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $group_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['items'][21]['item']['tags'] = array();
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$result = $run_game( $event );
check_sync( true === $result && '5' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	4 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 2 === count( $game_receipt['sequence']['chain_runs'] ) &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The group watcher affected a nonmember or missed the remaining member.' );

$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $group_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$entry_watch = $group_watch; $entry_watch['steps'][0]['watch'] = $item_tag;
$GLOBALS['document']['physics_programs'] = array( $global_id => $game_program, $watch_id => $entry_watch );
$result = $run_game( $event );
check_sync( true === $result && '4' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	5 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 2 === count( $game_receipt['sequence']['chain_runs'] ) &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'An individual entry watcher did not restrict its reactions to the selected item.' );

$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $group_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$category_watch = $group_watch; $category_watch['steps'][0]['watch'] = $npc_category['id'];
$GLOBALS['document']['physics_programs'] = array( $global_id => $game_program, $watch_id => $category_watch );
$result = $run_game( $event );
check_sync( true === $result && '5' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	4 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 10 === $game_receipt['version'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'A category watcher reacted outside its catalogue domain or did not replay.' );
$tampered = $GLOBALS['execution_events'][0];
foreach ( $tampered['physics']['symbols'] as &$symbol ) {
	if ( $symbol['id'] === $npc_category['id'] ) { $symbol['scope'] = 'item'; }
}
unset( $symbol );
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A category watcher accepted a changed catalogue domain.' );

$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $group_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$source_watch = $group_watch; $source_watch['steps'][0]['watch'] = $item_source;
$GLOBALS['document']['physics_programs'] = array( $global_id => $game_program, $watch_id => $source_watch );
$result = $run_game( $event );
check_sync( true === $result && '4' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	5 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 10 === $game_receipt['version'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The changed-value target did not work with a concrete watched source.' );

$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $group_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$loop_watch = $group_watch;
$loop_watch['steps'] = array( $loop_watch['steps'][0],
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
	array( 'type' => 'effect', 'target' => 'event:changed_target', 'operator' => 'add' ) );
$GLOBALS['document']['physics_programs'] = array( $global_id => $game_program, $watch_id => $loop_watch );
$result = $run_game( $event );
check_sync( is_wp_error( $result ) && $group_items === $GLOBALS['items'] && $group_npcs === $GLOBALS['npcs'] &&
	$original_character === $GLOBALS['character_state'] && empty( $GLOBALS['execution_events'] ) && empty( $GLOBALS['catalogue_events'] ),
	'An endless group reaction did not abort the entire game event.' );

$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $group_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$group_with_time = $group_watch;
$time_unit = find_source( $index, 'universe:time:unit:' . hash( 'sha256', 'Stunde' ) );
array_splice( $group_with_time['steps'], 1, 0, array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $time_unit['id'] ) ),
) );
$GLOBALS['document']['physics_programs'] = array( $program_id => $template_program, $watch_id => $group_with_time );
$revision = (string) $GLOBALS['document']['revision'];
$prepared = ps_pen_paper_prepare_program_character_execution( 1, $revision, $program_id, $template_program,
	array( 'actor' => 0, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $prepared ) && 4 === count( $prepared['result']['chain_runs'] ),
	'The manual preview did not include the time-dependent group reactions.' );
$GLOBALS['fail_npc_write'] = true;
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $template_program,
	array( 'actor' => 0, 'target' => 0 ), null, $program_id );
check_sync( is_wp_error( $result ) && $group_items === $GLOBALS['items'] && $group_npcs === $GLOBALS['npcs'] &&
	empty( $GLOBALS['execution_events'] ) && empty( $GLOBALS['catalogue_events'] ),
	'A failed group write did not roll back every affected template and receipt.' );
unset( $GLOBALS['fail_npc_write'] );
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $template_program,
	array( 'actor' => 0, 'target' => 0 ), null, $program_id );
check_sync( true === $result && '4' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	4 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 10 === $GLOBALS['execution_events'][0]['physics']['version'] &&
	isset( $GLOBALS['execution_events'][0]['physics']['time_snapshot'] ) &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The manual time-dependent group execution did not commit and replay.' );
$tampered = $GLOBALS['execution_events'][0]; unset( $tampered['physics']['time_snapshot'] );
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A time-dependent group receipt was accepted without its clock.' );
$saved_id = ps_pen_paper_save_universe_physics_program( 1, '', $category_watch, (string) $GLOBALS['document']['revision'], 'epoch' );
check_sync( is_string( $saved_id ) && $category_watch === $GLOBALS['document']['physics_programs'][ $saved_id ],
	'A category watcher could not be saved.' );

$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $group_npcs; $GLOBALS['character_state'] = $original_character;
$GLOBALS['npcs'][23] = $GLOBALS['npcs'][22];
$GLOBALS['npcs'][23]['npc']['entry_tag'] = '00000000-0000-4000-8000-000000000093';
$GLOBALS['npcs'][23]['npc']['name'] = 'Zweite Pflanze';
$GLOBALS['npcs'][23]['npc']['values'][0]['value'] = 12;
$GLOBALS['npcs'][24] = $GLOBALS['npcs'][23];
$GLOBALS['npcs'][24]['npc']['entry_tag'] = '00000000-0000-4000-8000-000000000094';
$GLOBALS['npcs'][24]['npc']['categories'] = array( 'Wiese' );
$GLOBALS['document']['physics_programs'] = array();
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$index = ps_pen_paper_sync_physics_symbol_index( 1, (string) $GLOBALS['document']['revision'], 'epoch' );
$plant_id = $tag_symbol['id']; $forest_id = $npc_category['id'];
$group_rule = array( 'version' => 2, 'name' => 'Pflanzen im Wald', 'description' => 'Ändert alle passenden Pflanzen.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'group_effect', 'selectors' => array( $plant_id, $forest_id ), 'domain' => 'npc',
		'field_type' => 'value', 'field' => 'Angriff', 'operator' => 'subtract' ),
) );
$saved_id = ps_pen_paper_save_universe_physics_program( 1, '', $group_rule, (string) $GLOBALS['document']['revision'], 'epoch' );
check_sync( is_string( $saved_id ), 'A group effect could not be saved.' );
$original_group_npcs = $GLOBALS['npcs'];
$prepared = ps_pen_paper_prepare_program_character_execution( 1, (string) $GLOBALS['document']['revision'], $saved_id, $group_rule,
	array( 'actor' => 0, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $prepared ), 'The group effect could not be prepared: ' . ( is_wp_error( $prepared ) ? $prepared->message : '' ) );
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $group_rule,
	array( 'actor' => 0, 'target' => 0 ), null, $saved_id );
check_sync( true === $result && 8 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] &&
	10 === $GLOBALS['npcs'][23]['npc']['values'][0]['value'] && 12 === $GLOBALS['npcs'][24]['npc']['values'][0]['value'] &&
	11 === $GLOBALS['execution_events'][0]['physics']['version'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'Group execution failed to modify all and only matching templates or replay its receipt: ' .
		( is_wp_error( $result ) ? $result->message : '' ) );
$group_effect_event = $GLOBALS['execution_events'][0];
$tampered = $group_effect_event;
$tampered['physics']['catalogue_sources']['npcs'][ $npc_tag ]['categories'] = array( 'Wiese' );
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A group effect receipt accepted altered membership.' );
$percent_group = $group_rule;
$percent_group['steps'][0]['operand']['value'] = 50;
$percent_group['steps'][1]['operator'] = 'percent_subtract';
$percent_group['steps'][1]['rounding'] = 'nearest';
$GLOBALS['document']['physics_programs'][ $saved_id ] = $percent_group;
$GLOBALS['npcs'] = $original_group_npcs; $GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$prepared = ps_pen_paper_prepare_program_character_execution( 1, (string) $GLOBALS['document']['revision'], $saved_id, $percent_group,
	array( 'actor' => 0, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $prepared ), 'The percentage group effect could not be prepared.' );
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $percent_group,
	array( 'actor' => 0, 'target' => 0 ), null, $saved_id );
check_sync( true === $result && 5 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] &&
	6 === $GLOBALS['npcs'][23]['npc']['values'][0]['value'] && 12 === $GLOBALS['npcs'][24]['npc']['values'][0]['value'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The percentage group effect did not use each individual value or replay.' );
$GLOBALS['document']['physics_programs'][ $saved_id ] = $group_rule;
$GLOBALS['npcs'] = $original_group_npcs; $GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$before_scheduled_document = $GLOBALS['document'];
$scheduled_rule = $group_rule;
$scheduled_rule['steps'][0]['operand'] = array( 'type' => 'symbol', 'value' => $time_unit['id'] );
$GLOBALS['document']['physics_programs'][ $saved_id ] = $scheduled_rule;
$GLOBALS['document']['time']['tick'] = 4;
$GLOBALS['document']['physics_schedules'] = array( $saved_id => array(
	'start' => 3, 'interval' => 0, 'count' => 1, 'next' => 0, 'actor' => 0, 'target' => 0,
) );
$scheduled = ps_pen_paper_run_physics_schedules( 1 );
check_sync( true === $scheduled && 7 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] &&
	9 === $GLOBALS['npcs'][23]['npc']['values'][0]['value'] &&
	1 === $GLOBALS['document']['physics_schedules'][ $saved_id ]['next'] &&
	'time_reached' === $GLOBALS['execution_events'][0]['physics']['sequence']['event']['event'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'The scheduled group effect did not run with a replayable time event.' );
$tampered_schedule = $GLOBALS['execution_events'][0];
$tampered_schedule['physics']['sequence']['event']['properties']['at'] = '4';
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered_schedule ), 'A scheduled receipt accepted a different event time.' );
check_sync( true === ps_pen_paper_run_physics_schedules( 1 ) && 1 === count( $GLOBALS['execution_events'] ),
	'An already completed time schedule ran twice.' );
$GLOBALS['document'] = $before_scheduled_document;
$GLOBALS['document']['time']['tick'] = 4;
$GLOBALS['document']['physics_schedules'] = array( $saved_id => array(
	'start' => 2, 'interval' => 1, 'count' => 3, 'next' => 0, 'actor' => 0, 'target' => 0,
) );
$GLOBALS['npcs'] = $original_group_npcs; $GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$GLOBALS['fail_npc_write'] = true;
$failed = ps_pen_paper_run_physics_schedules( 1 );
check_sync( is_wp_error( $failed ) && 0 === $GLOBALS['document']['physics_schedules'][ $saved_id ]['next'] &&
	$GLOBALS['npcs'] === $original_group_npcs && empty( $GLOBALS['execution_events'] ),
	'A failed scheduled execution advanced the schedule or left effects behind.' );
unset( $GLOBALS['fail_npc_write'] );
check_sync( true === ps_pen_paper_run_physics_schedules( 1 ) &&
	3 === $GLOBALS['document']['physics_schedules'][ $saved_id ]['next'] &&
	4 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 6 === $GLOBALS['npcs'][23]['npc']['values'][0]['value'] &&
	3 === count( $GLOBALS['execution_events'] ), 'A time jump did not execute each scheduled occurrence.' );
$time_input = array( 'units' => "Stunde | 24\nTag", 'cycles' => 'Tagesphase | Stunde | 24 | 0',
	'position' => '2 | 0', 'numerator' => '0', 'denominator' => '1' );
check_sync( true === ps_pen_paper_save_universe_time( 1, $time_input, (string) $GLOBALS['document']['revision'], 'epoch' ) &&
	1 === $GLOBALS['document']['physics_schedules'][ $saved_id ]['next'], 'Rewinding did not rearm the later occurrences.' );
$time_input['position'] = '3 | 0';
check_sync( true === ps_pen_paper_save_universe_time( 1, $time_input, (string) $GLOBALS['document']['revision'], 'epoch' ) &&
	2 === $GLOBALS['document']['physics_schedules'][ $saved_id ]['next'] &&
	2 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] && 4 === count( $GLOBALS['execution_events'] ),
	'A manually advanced clock did not execute the rearmed occurrence.' );
$imported = $GLOBALS['document'];
$imported['physics_schedules'][ $saved_id ]['actor'] = 7;
$parsed = array( 'records' => array(
	1 => array( 'id' => 1, 'type' => 'pspp_universe', 'parent_id' => 0 ),
	7 => array( 'id' => 7, 'type' => 'pspp_character', 'parent_id' => 1 ),
) );
$archive = array( 'references' => array() );
check_sync( true === ps_pen_paper_prepare_import_remap_value( '_pspp_universe', $imported, $parsed['records'][1],
	$parsed, array(), array( 1 => 101, 7 => 107 ), $archive ) &&
	107 === $imported['physics_schedules'][ $saved_id ]['actor'] &&
	2 === $imported['physics_schedules'][ $saved_id ]['next'],
	'Import did not remap a scheduled character or preserve the next future occurrence.' );
$GLOBALS['document']['physics_programs'][ $saved_id ] = array( 'version' => 2, 'name' => 'Keine Wirkung',
	'description' => 'Eine Bedingung muss nicht immer eine Wirkung auslösen.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 1 ) ),
	) );
$GLOBALS['document']['physics_schedules'][ $saved_id ] = array(
	'start' => 3, 'interval' => 0, 'count' => 1, 'next' => 0, 'actor' => 0, 'target' => 0,
);
check_sync( true === ps_pen_paper_run_physics_schedules( 1 ) &&
	1 === $GLOBALS['document']['physics_schedules'][ $saved_id ]['next'],
	'A scheduled rule without an effect blocked later occurrences.' );
$GLOBALS['document'] = $before_scheduled_document;
$GLOBALS['npcs'] = $original_group_npcs; $GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$prepared = ps_pen_paper_prepare_program_character_execution( 1, (string) $GLOBALS['document']['revision'], $saved_id, $group_rule,
	array( 'actor' => 0, 'target' => 0 ), 'epoch', null );
$GLOBALS['npcs'][24]['npc']['categories'] = array( 'Wald' );
$changed_group = $GLOBALS['npcs'];
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $group_rule,
	array( 'actor' => 0, 'target' => 0 ), null, $saved_id );
check_sync( is_wp_error( $result ) && $changed_group === $GLOBALS['npcs'] && empty( $GLOBALS['execution_events'] ),
	'Changing group membership did not invalidate the prepared execution.' );
$GLOBALS['npcs'] = $original_group_npcs;
$GLOBALS['npcs'][23]['npc']['entry_tag'] = null;
check_sync( is_wp_error( ps_pen_paper_physics_program_character_preview( 1, (string) $GLOBALS['document']['revision'], $saved_id,
	$group_rule, array( 'actor' => 0, 'target' => 0 ), 'epoch', null ) ),
	'A matching entry without an identity was silently skipped.' );
$GLOBALS['npcs'] = $original_group_npcs; $GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$GLOBALS['npcs'][23]['npc']['values'][0]['value'] = 1000000;
$overflow_rule = $group_rule; $overflow_rule['steps'][1]['operator'] = 'add';
$GLOBALS['document']['physics_programs'][ $saved_id ] = $overflow_rule;
$failed_before = $GLOBALS['npcs'];
$prepared = ps_pen_paper_prepare_program_character_execution( 1, (string) $GLOBALS['document']['revision'], $saved_id, $overflow_rule,
	array( 'actor' => 0, 'target' => 0 ), 'epoch', null );
check_sync( is_wp_error( $prepared ) && $failed_before === $GLOBALS['npcs'] && empty( $GLOBALS['execution_events'] ),
	'An invalid group member did not abort without writes.' );

$GLOBALS['npcs'] = $original_group_npcs;
$game_group = $group_rule;
$game_group['steps'] = array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => 'a10a0001-0000-4000-8000-000000000001', 'priority' => 'before' ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $time_unit['id'] ) ),
	array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => 3 ),
		'then' => $group_rule['steps'], 'else' => array() ),
);
$GLOBALS['document']['physics_programs'] = array( $global_id => $game_group );
$result = $run_game( $event, true );
check_sync( true === $result && 8 === $GLOBALS['npcs'][22]['npc']['values'][0]['value'] &&
	10 === $GLOBALS['npcs'][23]['npc']['values'][0]['value'] && 12 === $GLOBALS['npcs'][24]['npc']['values'][0]['value'] &&
	11 === $game_receipt['version'] && isset( $game_receipt['time_snapshot'] ) &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'A game event did not apply and replay the selected group: ' . ( is_wp_error( $result ) ? $result->message : '' ) );
$tampered = $GLOBALS['execution_events'][0]; unset( $tampered['physics']['time_snapshot'] );
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A time-dependent group receipt was accepted without its clock.' );
$GLOBALS['npcs'] = $original_group_npcs; $GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$GLOBALS['document']['physics_programs'][ $watch_id ] = $group_watch;
$result = $run_game( $event, true );
check_sync( true === $result && count( $game_receipt['sequence']['chain_runs'] ) > 0 &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'Group effects did not trigger and replay the corresponding value-change listeners.' );

$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $original_group_npcs;
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$mixed_group = $game_group;
$mixed_group['steps'][] = array( 'type' => 'group_effect', 'selectors' => array( $plant_id ), 'domain' => 'item',
	'field_type' => 'property', 'field' => 'Schaden', 'operator' => 'add' );
$GLOBALS['document']['physics_programs'] = array( $global_id => $mixed_group );
$GLOBALS['fail_npc_write'] = true;
$result = $run_game( $event, true );
unset( $GLOBALS['fail_npc_write'] );
check_sync( is_wp_error( $result ) && $group_items === $GLOBALS['items'] && $original_group_npcs === $GLOBALS['npcs'] &&
	empty( $GLOBALS['execution_events'] ) && empty( $GLOBALS['catalogue_events'] ),
	'A failed group member write did not roll back all templates and receipts.' );

$GLOBALS['items'] = $group_items; $GLOBALS['npcs'] = $original_group_npcs;
$GLOBALS['items'][25] = $GLOBALS['items'][21];
$GLOBALS['items'][25]['item']['entry_tag'] = '00000000-0000-4000-8000-000000000095';
$GLOBALS['items'][25]['item']['properties']['Schaden'] = '9';
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$item_group = array( 'version' => 2, 'name' => 'Gegenstände', 'description' => 'Wirkt auf passende Gegenstände.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'group_effect', 'selectors' => array( $plant_id ), 'domain' => 'item',
		'field_type' => 'property', 'field' => 'Schaden', 'operator' => 'add' ),
) );
$GLOBALS['document']['physics_programs'] = array( $program_id => $item_group );
$prepared = ps_pen_paper_prepare_program_character_execution( 1, (string) $GLOBALS['document']['revision'], $program_id, $item_group,
	array( 'actor' => 0, 'target' => 0 ), 'epoch', null );
check_sync( is_array( $prepared ), 'The item group could not be prepared.' );
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $item_group,
	array( 'actor' => 0, 'target' => 0 ), null, $program_id );
check_sync( true === $result && '5' === $GLOBALS['items'][21]['item']['properties']['Schaden'] &&
	'11' === $GLOBALS['items'][25]['item']['properties']['Schaden'] && $original_group_npcs === $GLOBALS['npcs'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'Item groups did not modify and replay the selected item properties.' );

$GLOBALS['items'] = array(); $GLOBALS['npcs'] = array();
$GLOBALS['rules']['fields'] = array(
	array( 'id' => 'strength', 'label' => 'Kraft', 'type' => 'attribute', 'min' => 0, 'max' => 20 ),
	array( 'id' => 'origin', 'label' => 'Herkunft', 'type' => 'choice', 'choices' => array( '1', 'Andere' ), 'required' => false ),
	array( 'id' => 'profession', 'label' => 'Beruf', 'type' => 'text', 'choices' => array( 'Heiler', 'Forscher' ), 'required' => false ),
	array( 'id' => 'note', 'label' => 'Notiz', 'type' => 'text' ),
);
$GLOBALS['character_state'] = array( 'revision' => 1, 'active' => array( 'name' => 'Figur',
	'values' => array( 'strength' => 4, 'origin' => '1', 'profession' => 'Heiler', 'note' => 'Privat' ) ), 'pending' => null );
$index = ps_pen_paper_sync_physics_symbol_index( 1, (string) $GLOBALS['document']['revision'], 'epoch' );
$origin = find_source( $index, 'choice:actor:origin' );
$target_origin = find_source( $index, 'choice:target:origin' );
check_sync( $origin && $target_origin && find_source( $index, 'choice:actor:profession' ) &&
	! find_source( $index, 'choice:actor:note' ), 'Choice sources were not correctly indexed for both roles.' );
$choice_program = array( 'version' => 2, 'name' => 'Auswahl', 'description' => 'Prüft eine Auswahl.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $origin['id'] ) ),
	array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => '1' ), 'then' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
		array( 'type' => 'effect', 'target' => 'actor:strength', 'operator' => 'add' ),
	), 'else' => array() ),
) );
$player = ps_pen_paper_physics_player_preview( 2, 'epoch', $choice_program, null );
check_sync( is_array( $player ) && '1' === $player['facts']['choice:actor:origin'] && 6 === $player['state']['actor:strength'],
	'The player preview did not treat a numeric-looking choice as text.' );
$numeric_comparison = $choice_program; $numeric_comparison['steps'][1]['operand']['value'] = 1;
$player_numeric = ps_pen_paper_physics_player_preview( 2, 'epoch', $numeric_comparison, null );
check_sync( is_array( $player_numeric ) && 4 === $player_numeric['state']['actor:strength'],
	'A text selection was incorrectly equal to a number.' );
$text_choice = $choice_program;
$text_choice['steps'] = array( array( 'type' => 'value', 'operand' => array(
	'type' => 'symbol', 'value' => find_source( $index, 'choice:actor:profession' )['id'] ) ) );
$player_text = ps_pen_paper_physics_player_preview( 2, 'epoch', $text_choice, null );
check_sync( is_array( $player_text ) && 'Heiler' === $player_text['value'], 'A constrained text field was not available as a choice.' );
$GLOBALS['document']['physics_programs'] = array();
$program_id = ps_pen_paper_save_universe_physics_program( 1, '', $choice_program, (string) $GLOBALS['document']['revision'], 'epoch' );
check_sync( is_string( $program_id ) && $GLOBALS['document']['physics_programs'][ $program_id ] === $choice_program,
	'A rule referencing a choice source could not be saved.' );
$revision = (string) $GLOBALS['document']['revision'];
$participants = array( 'actor' => 7, 'target' => 0 );
$target_program = $choice_program;
$target_program['steps'][0]['operand']['value'] = $target_origin['id'];
check_sync( is_wp_error( ps_pen_paper_physics_program_character_preview( 1, $revision, '', $target_program,
	$participants, 'epoch', null ) ), 'A missing target supplied a choice value.' );
$target_preview = ps_pen_paper_physics_program_character_preview( 1, $revision, '', $target_program,
	array( 'actor' => 7, 'target' => 8 ), 'epoch', null );
check_sync( is_array( $target_preview ) && '1' === $target_preview['facts']['choice:target:origin'] &&
	! isset( $target_preview['facts']['choice:actor:origin'] ), 'The target choice was not isolated from the actor.' );
$bad_effect = $choice_program;
$bad_effect['steps'] = array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'effect', 'target' => $origin['id'], 'operator' => 'set' ),
);
check_sync( is_wp_error( ps_pen_paper_physics_player_preview( 2, 'epoch', $bad_effect, null ) ) &&
	is_wp_error( ps_pen_paper_physics_program_character_preview( 1, $revision, '', $bad_effect, $participants, 'epoch', null ) ),
	'A text choice was accepted as an effect target.' );
$prepared = ps_pen_paper_prepare_program_character_execution( 1, $revision, $program_id, $choice_program, $participants, 'epoch', null );
check_sync( is_array( $prepared ), 'Choice-based execution could not be prepared.' );
$GLOBALS['character_state']['active']['values']['origin'] = 'Andere';
check_sync( is_wp_error( ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $choice_program, $participants, null, $program_id ) ),
	'A changed selection did not invalidate the prepared execution.' );
$GLOBALS['character_state']['active']['values']['origin'] = '1';
$prepared = ps_pen_paper_prepare_program_character_execution( 1, $revision, $program_id, $choice_program, $participants, 'epoch', null );
check_sync( is_array( $prepared ), 'Choice-based execution could not be prepared again.' );
$GLOBALS['execution_events'] = array();
$result = ps_pen_paper_execute_program_character_preview( 1, $prepared['token'], $choice_program, $participants, null, $program_id );
check_sync( true === $result && 6 === $GLOBALS['character_state']['active']['values']['strength'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'Choice-based execution or its receipt failed.' );
$receipt = $GLOBALS['execution_events'][0];
check_sync( array( 'origin' => '1' ) === $receipt['physics']['runtime_context']['actors']['actor']['choices'],
	'The receipt included unrelated character fields.' );
$tampered = $receipt; $tampered['physics']['runtime_context']['actors']['actor']['choices']['origin'] = 'Andere';
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'A changed choice was accepted in the receipt.' );
$tampered = $receipt; $tampered['physics']['runtime_context']['actors']['actor']['choices']['note'] = 'Privat';
check_sync( ! ps_pen_paper_valid_physics_execution_event( $tampered ), 'An unrelated field was accepted in the receipt.' );
$GLOBALS['character_state']['active']['values']['origin'] = '';
$player = ps_pen_paper_physics_player_preview( 2, 'epoch', $choice_program, null );
check_sync( is_array( $player ) && '' === $player['facts']['choice:actor:origin'], 'An optional empty selection was not available as text.' );
$GLOBALS['character_state']['active']['values']['origin'] = 'Ungültig';
check_sync( is_wp_error( ps_pen_paper_physics_player_preview( 2, 'epoch', $choice_program, null ) ),
	'An invalid selection was accepted.' );
$GLOBALS['character_state']['active']['values']['origin'] = '1';
$GLOBALS['character_state']['active']['values']['strength'] = 4;
$global_choice = $choice_program;
array_unshift( $global_choice['steps'], array( 'type' => 'global', 'enabled' => true,
	'trigger' => 'a10a0001-0000-4000-8000-000000000001', 'priority' => 'before' ) );
$GLOBALS['document']['physics_programs'] = array( $global_id => $global_choice );
$GLOBALS['execution_events'] = array(); $GLOBALS['catalogue_events'] = array();
$game_result = $run_game( $event, true );
check_sync( true === $game_result && 6 === $GLOBALS['character_state']['active']['values']['strength'] &&
	ps_pen_paper_valid_physics_execution_event( $GLOBALS['execution_events'][0] ),
	'An automatic game event did not use and record the selected choice.' );

echo "Physics symbol synchronization passed.\n";
