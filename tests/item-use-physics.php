<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	public $code;
	public function __construct( $code, $message = '' ) { $this->code = $code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function sanitize_text_field( $text ) { return $text; }
function sanitize_textarea_field( $text ) { return $text; }
function wp_is_uuid( $value ) { return is_string( $value ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value ); }
function ps_pen_paper_equipment_error( $code = 'invalid' ) { return new WP_Error( $code ); }
function ps_pen_paper_get_rules( $id ) { return $GLOBALS['rules']; }
function ps_pen_paper_require_community() { return true; }
function ps_pen_paper_get_character( $scope, $id ) { return (object) array( 'ID' => $id, 'post_author' => 1 ); }
function ps_pen_paper_require_equipment_character_scope( $scope, $character, $context ) { return true; }
function ps_pen_paper_can_manage_character_scope( $scope ) { return true; }
function get_current_user_id() { return 1; }
function ps_pen_paper_gear_state( $id ) { return $GLOBALS['gear']; }
function ps_pen_paper_game_round( $id ) { return array( 'revision' => 1, 'round' => 2, 'active' => true ); }
function ps_pen_paper_raw_character_state( $id ) { return $GLOBALS['character']; }
function ps_pen_paper_character_state( $scope, $character, $effective = true ) { return $GLOBALS['character']; }
function ps_pen_paper_resolve_character_state( $scope, $character, $effective = true ) { return $GLOBALS['character']; }
function get_post_meta( $id, $key, $single ) { return array( 'revision' => 1, 'enabled' => true, 'during_active' => true, 'equip' => 'allow', 'use' => 'allow' ); }
function ps_pen_paper_equipment_reserved_items( $scope, $id ) { return array(); }
function ps_pen_paper_context_snapshot( $snapshot, $rules ) { return $snapshot; }
function ps_pen_paper_gear_bonus( $scope, $snapshot, $character ) { return array(); }
function ps_pen_paper_valid_physics_execution_event( $event ) { return true; }
function ps_pen_paper_execute_physics_game_event_locked( $scope, $universe, $character, $raw, $event, $context, &$cache_ids ) {
	$GLOBALS['physics_calls'][] = array( $event, $context['require_global'] );
	if ( ! empty( $GLOBALS['fail_physics'] ) ) { return new WP_Error( 'no_matching_rule' ); }
	$GLOBALS['character']['active']['values'][ $GLOBALS['field'] ] += 2;
	return array( 'version' => 8, 'rules' => array( 'revision' => 1 ) );
}
function ps_pen_paper_write_document_event( $scope, $id, $key, $before, $after, $event, $publish ) {
	if ( '_pspp_character' === $key ) { $GLOBALS['character'] = $after; }
	if ( '_pspp_gear' === $key ) { $GLOBALS['gear'] = $after; }
	return 1;
}

require dirname( __DIR__ ) . '/includes/catalogue/entity-workshop.php';
require dirname( __DIR__ ) . '/includes/inventory/entity-inventory.php';
require dirname( __DIR__ ) . '/includes/inventory/item-use.php';

$field = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
$uuid = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
$GLOBALS['field'] = $field;
$GLOBALS['rules'] = array( 'revision' => 1, 'fields' => array(
	array( 'id' => $field, 'type' => 'number', 'min' => 0, 'max' => 20 ),
), 'dice' => array( '6' ) );
$scope = (object) array( 'ID' => 1, 'post_type' => 'pspp_campaign' );
$universe = (object) array( 'ID' => 2, 'post_type' => 'pspp_universe' );
$input = array( 'condition' => 'immediate', 'expression' => '', 'attribute' => '', 'threshold' => '0',
	'failure' => 'keep', 'effects' => array( $field => '0' ), 'temporary' => 'permanent', 'rounds' => '0', 'effect_mode' => 'physics' );
$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$rule = ps_pen_paper_parse_item_use_rule( $scope, $input );
$check( ! is_wp_error( $rule ) && ps_pen_paper_validate_item_use_for_rules( $rule, $GLOBALS['rules'] ), 'Physics-only rule was not accepted.' );
$mixed = $input; $mixed['effects'][ $field ] = '1';
$check( is_wp_error( ps_pen_paper_parse_item_use_rule( $scope, $mixed ) ), 'Physics-only rule accepted a native effect.' );
$temporary = $input; $temporary['temporary'] = 'temporary';
$check( is_wp_error( ps_pen_paper_parse_item_use_rule( $scope, $temporary ) ), 'Physics-only rule accepted a native duration.' );
$legacy = $mixed; unset( $legacy['effect_mode'] );
$legacy_rule = ps_pen_paper_parse_item_use_rule( $scope, $legacy );
$check( ! is_wp_error( $legacy_rule ) && ! isset( $legacy_rule['effect_mode'] ), 'Legacy rule changed format.' );
$ranges = $input;
$ranges['condition'] = 'test'; $ranges['attribute'] = $field; $ranges['outcome_mode'] = 'ranges';
$ranges['outcomes'] = array( array( 'min' => '0', 'max' => '20', 'label' => 'Ergebnis', 'consume' => 'no',
	'effects' => array( $field => '0' ), 'temporary' => 'permanent', 'rounds' => '0', 'texts' => '' ) );
$check( ! is_wp_error( ps_pen_paper_parse_item_use_rule( $scope, $ranges ) ), 'Physics-only result ranges were not accepted.' );
$ranges['outcomes'][0]['effects'][ $field ] = '1';
$check( is_wp_error( ps_pen_paper_parse_item_use_rule( $scope, $ranges ) ), 'Physics-only result ranges accepted a native effect.' );
$ranges['outcomes'][0]['effects'][ $field ] = '0'; $ranges['outcomes'][0]['temporary'] = 'temporary';
$check( is_wp_error( ps_pen_paper_parse_item_use_rule( $scope, $ranges ) ), 'Physics-only result ranges accepted a native duration.' );

$reset = static function ( $use_rule ) use ( $uuid, $field ) {
	$GLOBALS['character'] = array( 'revision' => 1, 'pending' => null, 'active' => array( 'values' => array( $field => 5 ) ) );
	$GLOBALS['gear'] = array( 'revision' => 1, 'active' => array( 'items' => array( $uuid => array( 'item' => array(
		'name' => 'Test', 'kind' => 'weapon', 'properties' => array(), 'use_rule' => $use_rule,
	) ) ), 'slots' => array() ), 'pending' => null );
	$GLOBALS['physics_calls'] = array();
	$GLOBALS['fail_physics'] = false;
};
$use = static function ( $physics = true, $operation = 'use_item', $extra = array() ) use ( $scope, $universe, $uuid ) {
	$cache = array();
	$context = $physics ? array( 'universe' => $universe, 'aliases' => array(), 'cache_ids' => &$cache ) : null;
	$input = array_merge( array( 'instance_id' => $uuid, 'character_revision' => '1:0', 'rules_revision' => '1',
		'round_revision' => '1', 'policy_revision' => '1' ), $extra );
	return ps_pen_paper_use_item_locked( $scope, 3, $operation, $input, '1', 'game', $context );
};

$reset( $rule );
$check( is_wp_error( $use( false ) ) && isset( $GLOBALS['gear']['active']['items'][ $uuid ] ), 'Unlinked physics use consumed the item.' );
$reset( $rule );
$GLOBALS['gear']['active']['placements'][ $uuid ] = array( 'container' => '22222222-2222-4222-8222-222222222222', 'slot' => 'pocket' );
$check( is_wp_error( $use() ) && isset( $GLOBALS['gear']['active']['items'][ $uuid ] ) &&
	5 === $GLOBALS['character']['active']['values'][ $field ], 'Consumption of a contained item left a dangling location or applied an effect.' );
$reset( $rule ); $GLOBALS['fail_physics'] = true;
$check( is_wp_error( $use() ) && isset( $GLOBALS['gear']['active']['items'][ $uuid ] ) && 5 === $GLOBALS['character']['active']['values'][ $field ], 'Failed physics use changed state.' );
$reset( $rule );
$check( 1 === $use() && ! isset( $GLOBALS['gear']['active']['items'][ $uuid ] ) &&
	7 === $GLOBALS['character']['active']['values'][ $field ] && empty( $GLOBALS['gear']['uses']['effects'] ) &&
	true === $GLOBALS['physics_calls'][0][1] && isset( $GLOBALS['gear']['uses']['receipts'][ $uuid ]['physics'] ),
	'Physics-only use did not apply exactly its physics effect.' );
$reset( $legacy_rule );
$check( 1 === $use() && 8 === $GLOBALS['character']['active']['values'][ $field ] &&
	false === $GLOBALS['physics_calls'][0][1] && isset( $GLOBALS['gear']['uses']['effects'][ $uuid ] ),
	'Legacy native and physics effects changed.' );

$failed_rule = $rule; $failed_rule['condition'] = 'test'; $failed_rule['attribute'] = $field;
$failed_rule['threshold'] = 6; $failed_rule['failure'] = 'consume';
$reset( $failed_rule );
$check( 1 === $use() && ! isset( $GLOBALS['gear']['active']['items'][ $uuid ] ) &&
	! $GLOBALS['physics_calls'] && 'consumed_failed' === $GLOBALS['gear']['uses']['receipts'][ $uuid ]['outcome'],
	'Configured consumption on failed tests changed.' );

$approval = $rule; $approval['condition'] = 'approval';
$reset( $approval );
$GLOBALS['gear']['uses'] = ps_pen_paper_empty_item_uses();
$GLOBALS['gear']['uses']['pending'][ $uuid ] = array( 'context' => 'game', 'condition' => 'approval', 'round' => 2, 'actor_id' => 1 );
$check( 1 === $use( false, 'review_item_use', array( 'decision' => 'reject' ) ) &&
	isset( $GLOBALS['gear']['active']['items'][ $uuid ] ) && 'rejected' === $GLOBALS['gear']['uses']['receipts'][ $uuid ]['outcome'],
	'Unlinked pending request could not be rejected.' );

echo "Item physics use tests passed.\n";
