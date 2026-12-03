<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	public $code;
	public $message;
	public function __construct( $code, $message = '', $data = null ) { $this->code = $code; $this->message = $message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function sanitize_text_field( $text ) { return $text; }
function wp_check_invalid_utf8( $text ) { return $text; }
function wp_is_uuid( $value ) { return is_string( $value ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value ); }
function wp_generate_uuid4() {
	static $next = 1;
	return sprintf( '00000000-0000-4000-8000-%012x', $next++ );
}
function ps_pen_paper_get_universe( $id ) { return (object) array( 'ID' => $id ); }
function ps_pen_paper_can_manage_universe( $universe ) { return empty( $GLOBALS['not_universe_manager'] ); }
function ps_pen_paper_universe_document( $id ) { return $GLOBALS['document']; }
function ps_pen_paper_scope_epoch( $id ) { return 'epoch'; }
function ps_pen_paper_get_rules( $id ) { return $GLOBALS['rules']; }
function ps_pen_paper_valid_rules_document( $rules ) { return true; }
function ps_pen_paper_character_policy( $id ) { return array(); }
function ps_pen_paper_equipment_schema( $universe ) { return array(); }
function ps_pen_paper_currency_document( $id ) { return array( 'revision' => 0 ); }
function ps_pen_paper_item_catalogue( $universe, $internal = false ) {
	return ! empty( $GLOBALS['catalogue_restricted'] ) && ! $internal ? new WP_Error( 'forbidden' ) : $GLOBALS['items'];
}
function ps_pen_paper_npc_records( $universe, $campaign = null, $internal = false ) {
	return ! empty( $GLOBALS['catalogue_restricted'] ) && ! $internal ? new WP_Error( 'forbidden' ) : array();
}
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
function ps_pen_paper_get_character( $campaign, $id ) { return (object) array( 'ID' => $id, 'post_author' => empty( $GLOBALS['not_owner'] ) ? 1 : 2 ); }
function get_current_user_id() { return 1; }
function ps_pen_paper_with_item_character_locks( $campaign, $characters, $callback ) {
	if ( ! empty( $GLOBALS['revoke_on_lock'] ) ) { $GLOBALS['not_universe_manager'] = true; }
	return $callback();
}
function ps_pen_paper_scope_lock( $id, $callback ) { return $callback(); }
function ps_pen_paper_raw_character_state( $id ) {
	return array( 'active' => array( 'values' => array( 'strength' => 4 ) ), 'pending' => null );
}
function ps_pen_paper_context_snapshot( $snapshot, $rules ) { return $snapshot; }
function ps_pen_paper_physics_shared_sources( $universe_id, $ids ) { return array(); }
function ps_pen_paper_check_character_gear( $scope, $character, $snapshot, $internal ) { return true; }
function ps_pen_paper_resolve_character_state( $campaign, $character ) { return array( 'active' => array( 'values' => array( 'strength' => 4 ) ) ); }
function ps_pen_paper_gear_state( $id ) { return array( 'active' => array( 'items' => $GLOBALS['gear_items'] ?? array(), 'slots' => array() ) ); }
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
	if ( $before !== $GLOBALS['document'] ) { return new WP_Error( 'conflict' ); }
	$GLOBALS['document'] = $after;
	return 1;
}

require dirname( __DIR__ ) . '/includes/universe-physics-triggers.php';
require dirname( __DIR__ ) . '/includes/universe-physics-program.php';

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
$GLOBALS['document']['physics_programs'] = array();
$GLOBALS['catalogue_restricted'] = true;
check_sync( is_wp_error( ps_pen_paper_physics_source_index( 1, true ) ),
	'Ordinary internal index access unexpectedly bypassed catalogue permissions.' );
$internal_index = ps_pen_paper_physics_source_index( 1, true, true, null, true );
check_sync( is_array( $internal_index ) && find_source( $internal_index, 'actor:strength' ),
	'The game-event index could not read restricted universe catalogues internally.' );
$item_tag = '00000000-0000-4000-8000-000000000098';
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

echo "Physics symbol synchronization passed.\n";
