<?php

define( 'ABSPATH', __DIR__ );

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = null ) {
		$this->code = $code; $this->message = $message; $this->data = $data;
	}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = null ) { return $text; }
function sanitize_text_field( $text ) { return $text; }
function sanitize_textarea_field( $text ) { return $text; }
function wp_check_invalid_utf8( $text ) { return $text; }
function wp_convert_hr_to_bytes( $value ) { return ! empty( $GLOBALS['receipt_memory_pressure'] ) ? memory_get_usage( true ) : 0; }
function wp_is_uuid( $value ) { return is_string( $value ) && (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value ); }
function ps_pen_paper_valid_gallery_tags( $tags ) { return is_array( $tags ); }
function ps_pen_paper_management_view( $page_id ) { return false; }
function ps_pen_paper_valid_rules_document( $rules ) { return is_array( $rules ) && isset( $rules['revision'], $rules['fields'], $rules['dice'] ); }
function ps_pen_paper_npc_kinds() { return array( 'npc' => 'NPC' ); }
function ps_pen_paper_adventure_effects_result( $reaction, $snapshot, $history, $outcome ) { return array(); }
function esc_html( $text ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $text, $domain = null ) { return esc_html( $text ); }
function ps_pen_paper_can_manage_character_scope( $scope ) { return false; }
function ps_pen_paper_get_rules( $id ) { return array(); }
function ps_pen_paper_item_effect_fields( $rules ) { return array( 'life' => array( 'label' => 'Leben' ) ); }

require dirname( __DIR__ ) . '/includes/catalogue/entity-workshop.php';
require dirname( __DIR__ ) . '/includes/game/dice.php';
require dirname( __DIR__ ) . '/includes/physics/universe-physics-triggers.php';
require dirname( __DIR__ ) . '/includes/physics/universe-physics-program.php';
require dirname( __DIR__ ) . '/includes/physics/universe-physics-execution.php';
require dirname( __DIR__ ) . '/includes/adventure/adventure-reactions.php';
require dirname( __DIR__ ) . '/includes/events/events-ui.php';
require dirname( __DIR__ ) . '/includes/inventory/item-use-ui.php';

function check_receipt( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( $message ); }
}

$root_id = '00000000-0000-4000-8000-000000000001';
$macro_id = '00000000-0000-4000-8000-000000000002';
$global_id = '00000000-0000-4000-8000-000000000003';
$effect_id = '00000000-0000-4000-8000-000000000010';
$tag_id = '00000000-0000-4000-8000-000000000011';
$property_id = '00000000-0000-4000-8000-000000000012';
$item_id = '00000000-0000-4000-8000-000000000013';
$trigger_id = 'a10a0001-0000-4000-8000-000000000001';
$source_key = 'item:' . $item_id . ':property:Schaden';
$symbols = array(
	array( 'id' => $property_id, 'kind' => 'source', 'value' => $source_key, 'active' => true, 'label' => 'Schaden' ),
	array( 'id' => $effect_id, 'kind' => 'source', 'value' => 'actor:life', 'active' => true, 'label' => 'Leben' ),
	array( 'id' => $tag_id, 'kind' => 'tag', 'value' => 'Gift', 'active' => true, 'label' => 'Gift' ),
);
$macro = array( 'version' => 2, 'name' => 'Schaden', 'description' => 'Liest die Vorlage.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $property_id ) ),
) );
$program = array( 'version' => 2, 'name' => 'Treffer', 'description' => 'Wendet Schaden an.', 'steps' => array(
	array( 'type' => 'macro', 'id' => $macro_id ),
	array( 'type' => 'math', 'operator' => 'add', 'operand' => array( 'type' => 'literal', 'value' => 1 ), 'rounding' => 'nearest' ),
	array( 'type' => 'effect', 'target' => $effect_id, 'operator' => 'add' ),
) );
$global = array( 'version' => 2, 'name' => 'Gift', 'description' => 'Reagiert auf Gift.', 'steps' => array(
	array( 'type' => 'global', 'enabled' => true, 'trigger' => $trigger_id, 'priority' => 'before' ),
	array( 'type' => 'event', 'source' => 'tag', 'key' => $tag_id ),
	array( 'type' => 'condition', 'operator' => 'eq', 'operand' => array( 'type' => 'literal', 'value' => true ), 'then' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
		array( 'type' => 'effect', 'target' => $effect_id, 'operator' => 'add' ),
	), 'else' => array() ),
) );
$programs = array( $root_id => $program, $macro_id => $macro, $global_id => $global );
$snapshot = ps_pen_paper_physics_program_symbol_snapshot( $program, $programs, $symbols );
check_receipt( is_array( $snapshot ) && 3 === count( $snapshot ) && array( 'id', 'kind', 'value', 'active' ) === array_keys( $snapshot[0] ),
	'Symbol snapshot was not minimal and complete.' );
$triggers = ps_pen_paper_physics_trigger_defaults();
$event_tags = ps_pen_paper_physics_event_tag_defaults();
$event = array( 'event' => 'item_use', 'tags' => array( 'Gift' ), 'properties' => array(), 'reaction_total' => null,
	'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => $item_id );
$sources = array( 'items' => array( $item_id => array(
	'entry_tag' => $item_id, 'revision' => 1, 'name' => 'Schwert', 'kind' => 'weapon',
	'tags' => array( 'Gift' ), 'categories' => array(), 'properties' => array( 'Schaden' => '3' ),
) ), 'npcs' => array() );
$keys = ps_pen_paper_physics_program_catalogue_keys( $program, $programs, $triggers, $root_id, true, $snapshot );
check_receipt( array( $source_key ) === $keys, 'A catalogue source in a called rule was not discovered through its UUID.' );
$facts = ps_pen_paper_physics_program_catalogue_facts( $keys, $sources );
$rules = array( 'revision' => 1, 'fields' => array( array( 'id' => 'life', 'type' => 'number', 'min' => 0, 'max' => 20 ) ), 'dice' => array() );
$bounds = array( 'actor:life' => array( 'min' => 0, 'max' => 20 ) );
$sequence = ps_pen_paper_physics_program_event_preview( $program, $programs, $triggers, $event_tags, $event, $facts,
	array( 'actor:life' => 4 ), array(), $root_id, null, null, array( 'sum' ), false, $snapshot );
check_receipt( is_array( $sequence ) && 10 === $sequence['result']['state']['actor:life'] &&
	$sequence['result']['program'] === $program && $sequence['global_runs'][0]['result']['program'] === $global,
	'Native global and called rules did not execute with shared state.' );
$receipt = array( 'version' => 5, 'id' => '00000000-0000-4000-8000-000000000020', 'program_id' => $root_id,
	'rules' => $rules, 'bounds' => $bounds, 'result' => $sequence['result'], 'programs' => $programs,
	'triggers' => $triggers, 'sequence' => $sequence, 'catalogue_sources' => $sources, 'symbols' => $snapshot );
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $receipt ), 'The native-symbol receipt could not be verified.' );
$resource_error = null;
$GLOBALS['receipt_memory_pressure'] = true;
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $receipt, null, $resource_error ) &&
	is_wp_error( $resource_error ) && 'memory_limit' === $resource_error->get_error_data()['reason'],
	'Receipt validation did not distinguish resource exhaustion from invalid data.' );
$GLOBALS['receipt_memory_pressure'] = false;
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $receipt ), 'Resource exhaustion changed the frozen receipt.' );
$symbols[0]['value'] = 'item:' . $item_id . ':property:Anders';
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $receipt ), 'A later live-index change invalidated a frozen receipt.' );
$bad = $receipt; $bad['symbols'][0]['value'] = 'actor:other';
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A changed symbol snapshot was accepted.' );
$bad = $receipt; array_pop( $bad['symbols'] );
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A missing symbol was accepted.' );
$bad = $receipt; $bad['symbols'][] = $bad['symbols'][0];
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A duplicate symbol was accepted.' );
$bad = $receipt; $bad['symbols'][0]['kind'] = 'tag';
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A symbol of the wrong kind was accepted.' );
$bad = $receipt; $bad['symbols'][] = array( 'id' => '00000000-0000-4000-8000-000000000099', 'kind' => 'tag', 'value' => 'Extra', 'active' => true );
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'An unused symbol was accepted.' );
$bad = $receipt; $bad['symbols'] = array_reverse( $bad['symbols'] );
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'An unsorted symbol snapshot was accepted.' );
$bad = $receipt; $bad['catalogue_sources']['items'][ $item_id ]['properties']['Schaden'] = '9';
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'Changed catalogue values were accepted.' );
$bad = $receipt; $bad['catalogue_sources']['items'][ $item_id ]['entry_tag'] = $root_id;
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'An invalid catalogue identity was accepted.' );
$bad = $receipt; $bad['sequence']['global_runs'][0]['result']['state']['actor:life'] = 7;
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A changed global result was accepted.' );

$unused_id = '00000000-0000-4000-8000-000000000030';
$disabled_id = '00000000-0000-4000-8000-000000000031';
$unmatched_id = '00000000-0000-4000-8000-000000000032';
$stale_id = '00000000-0000-4000-8000-000000000033';
$stale = array( 'id' => $stale_id, 'kind' => 'source', 'value' => 'actor:removed', 'active' => false );
$unused = array( 'version' => 2, 'name' => 'Andere Regel', 'description' => 'Nicht beteiligt.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $stale_id ) ),
) );
$disabled = $unused; array_unshift( $disabled['steps'], array(
	'type' => 'global', 'enabled' => false, 'trigger' => $trigger_id, 'priority' => 'before',
) );
$unmatched = $disabled; $unmatched['steps'][0]['enabled'] = true;
$unmatched['steps'][0]['trigger'] = 'a10a0001-0000-4000-8000-000000000002';
$all_programs = $programs + array( $unused_id => $unused, $disabled_id => $disabled, $unmatched_id => $unmatched );
$selected = ps_pen_paper_physics_program_event_selection( $program, $all_programs, $triggers, $event_tags, $event, $root_id );
$relevant = ps_pen_paper_physics_program_event_relevant( $program, $all_programs, $selected, $root_id );
$selected_snapshot = ps_pen_paper_physics_program_symbol_snapshot( $program, $relevant, array_merge( $receipt['symbols'], array( $stale ) ) );
check_receipt( $receipt['symbols'] === $selected_snapshot && ! isset( $relevant[ $unused_id ] ) &&
	! isset( $relevant[ $disabled_id ] ) && ! isset( $relevant[ $unmatched_id ] ),
	'An unrelated, disabled, or nonmatching rule blocked the symbol snapshot.' );
$selected_keys = ps_pen_paper_physics_program_catalogue_keys( $program, $all_programs, $triggers, $root_id, true, $selected_snapshot, $selected );
check_receipt( $keys === $selected_keys, 'An unselected global rule changed the catalogue sources.' );
$v6_sequence = ps_pen_paper_physics_program_event_preview( $program, $all_programs, $triggers, $event_tags, $event, $facts,
	array( 'actor:life' => 4 ), array(), $root_id, null, null, array( 'sum' ), false, $selected_snapshot );
$v6 = $receipt; $v6['version'] = 6; $v6['programs'] = $all_programs; $v6['sequence'] = $v6_sequence; $v6['result'] = $v6_sequence['result'];
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $v6 ), 'A V6 receipt with unrelated stale rules failed to replay.' );
$configured_programs = $programs;
$configured_programs[ $root_id ]['instance_propagation'] = 'copy';
$configured_programs[ $macro_id ]['instance_propagation'] = 'operation';
$configured_programs[ $global_id ]['instance_propagation'] = 'none';
$configured_sequence = ps_pen_paper_physics_program_event_preview( $configured_programs[ $root_id ], $configured_programs,
	$triggers, $event_tags, $event, $facts, array( 'actor:life' => 4 ), array(), $root_id, null, null, array( 'sum' ), false, $receipt['symbols'] );
$configured = $receipt; $configured['version'] = 6; $configured['programs'] = $configured_programs;
$configured['sequence'] = $configured_sequence; $configured['result'] = $configured_sequence['result'];
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $configured ) &&
	'operation' === $configured['result']['macros'][ $macro_id ]['instance_propagation'] &&
	'none' === $configured['sequence']['global_runs'][0]['result']['program']['instance_propagation'],
	'Rule-specific propagation settings were not retained and replayed.' );
$bad = $configured; $bad['programs'][ $root_id ]['instance_propagation'] = 'operation';
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A changed propagation setting was accepted in the receipt.' );
$effect_programs = $configured_programs;
$effect_programs[ $global_id ]['instance_propagation'] = 'operation';
$effect_programs[ $macro_id ]['steps'][] = array( 'type' => 'effect', 'target' => $effect_id, 'operator' => 'subtract' );
$effect_sequence = ps_pen_paper_physics_program_event_preview( $effect_programs[ $root_id ], $effect_programs,
	$triggers, $event_tags, $event, $facts, array( 'actor:life' => 4 ), array(), $root_id, null, null, array( 'sum' ), false, $receipt['symbols'] );
$operations = ps_pen_paper_physics_program_effect_operations( $effect_sequence, $root_id );
check_receipt( is_array( $operations ) && 3 === count( $operations ) &&
	$global_id === $operations[0]['program_id'] && 'operation' === $operations[0]['instance_propagation'] &&
	$macro_id === $operations[1]['program_id'] && 'subtract' === $operations[1]['operator'] && 3 === $operations[1]['value'] &&
	'operation' === $operations[1]['instance_propagation'] && $root_id === $operations[2]['program_id'] &&
	'copy' === $operations[2]['instance_propagation'], 'Effects lost their actual global, called, or local rule.' );
$bad_sequence = $effect_sequence;
$bad_sequence['result']['trace'][2]['after'] = 999;
check_receipt( is_wp_error( ps_pen_paper_physics_program_effect_operations( $bad_sequence, $root_id ) ),
	'An inconsistent effect operation was accepted.' );
$object_program = array( 'version' => 2, 'name' => 'Vorlage', 'description' => 'Verändert einen Katalogwert.', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'effect', 'target' => $property_id, 'operator' => 'add' ),
	array( 'type' => 'value', 'operand' => array( 'type' => 'symbol', 'value' => $property_id ) ),
	array( 'type' => 'effect', 'target' => $effect_id, 'operator' => 'add' ),
), 'instance_propagation' => 'operation' );
$object_programs = array( $root_id => $object_program, $global_id => $global );
$object_symbols = ps_pen_paper_physics_program_symbol_snapshot( $object_program, $object_programs, $receipt['symbols'] );
$object_bounds = $bounds + array( $source_key => array( 'min' => -1000000, 'max' => 1000000 ) );
$object_sequence = ps_pen_paper_physics_program_event_preview( $object_program, $object_programs, $triggers, $event_tags, $event,
	array(), array( 'actor:life' => 4, $source_key => 3 ), array(), $root_id, null, null, array( 'sum' ), false, $object_symbols );
$v7 = $receipt; $v7['version'] = 7; $v7['programs'] = $object_programs; $v7['symbols'] = $object_symbols;
$v7['sequence'] = $object_sequence; $v7['result'] = $object_sequence['result']; $v7['bounds'] = $object_bounds;
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $v7 ) && 5 === $object_sequence['result']['state'][ $source_key ],
	'A V7 catalogue effect receipt could not be replayed.' );
$bad = $v7; $bad['catalogue_sources']['items'][ $item_id ]['properties']['Schaden'] = '4';
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A V7 receipt accepted a changed initial catalogue value.' );
$bad = $v7; $bad['bounds'][ $source_key ]['max'] = 1000001;
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A V7 receipt accepted altered catalogue bounds.' );
$bad = $v7; $bad['sequence']['global_runs'][0]['result']['before'][ $source_key ] = 4;
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'A V7 receipt accepted a changed initial state.' );
$bad = $v7; $bad['version'] = 6;
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'An older receipt accepted catalogue effects.' );
$bad = $v6; $bad['symbols'] = array_slice( $bad['symbols'], 1 );
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'V6 accepted a missing required symbol.' );
$bad = $v6; $bad['symbols'][] = $stale;
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $bad ), 'V6 accepted an unrelated symbol.' );
$matching_programs = $all_programs; $matching_programs[ $unmatched_id ]['steps'][0]['trigger'] = $trigger_id;
$selected = ps_pen_paper_physics_program_event_selection( $program, $matching_programs, $triggers, $event_tags, $event, $root_id );
$relevant = ps_pen_paper_physics_program_event_relevant( $program, $matching_programs, $selected, $root_id );
check_receipt( is_wp_error( ps_pen_paper_physics_program_symbol_snapshot( $program, $relevant, array_merge( $receipt['symbols'], array( $stale ) ) ) ),
	'A matching rule with an inactive source was accepted.' );
$called_programs = $all_programs; $called_programs[ $macro_id ]['steps'][] = array( 'type' => 'macro', 'id' => $unused_id );
$selected = ps_pen_paper_physics_program_event_selection( $program, $called_programs, $triggers, $event_tags, $event, $root_id );
$relevant = ps_pen_paper_physics_program_event_relevant( $program, $called_programs, $selected, $root_id );
check_receipt( is_wp_error( ps_pen_paper_physics_program_symbol_snapshot( $program, $relevant, array_merge( $receipt['symbols'], array( $stale ) ) ) ),
	'An indirectly called rule with an inactive source was accepted.' );
$legacy_stale = $stale; $legacy_stale['active'] = true;
$old_v5 = $receipt; $old_v5['programs'] = $programs + array( $unused_id => $unused );
$old_v5['symbols'] = ps_pen_paper_physics_program_symbol_snapshot( $program, $old_v5['programs'], array_merge( $receipt['symbols'], array( $legacy_stale ) ) );
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $old_v5 ), 'A V5 receipt with an unused frozen symbol no longer verifies.' );

ob_start();
ps_pen_paper_render_event_details( array( 'kind' => 'physics_executed', 'physics' => $v6 ) );
$gm_output = ob_get_clean();
check_receipt( false !== strpos( $gm_output, 'Gift' ) && false !== strpos( $gm_output, 'Treffer' ),
	'The event view omitted a V5 global run.' );
ob_start();
ps_pen_paper_render_item_effects( (object) array( 'ID' => 1 ), null,
	array( 'uses' => array( 'receipts' => array( 'one' => array( 'physics' => $v6 ) ) ) ), 0 );
$player_output = ob_get_clean();
check_receipt( false !== strpos( $player_output, 'Leben: 4 → 6' ) && false !== strpos( $player_output, 'Leben: 6 → 10' ) &&
	false === strpos( $player_output, 'Gift' ) && false === strpos( $player_output, 'Treffer' ),
	'The player view omitted global effects or exposed the rules.' );

$legacy = array( 'version' => 2, 'name' => 'Alt', 'description' => 'Vorheriger Beleg', 'steps' => array(
	array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 2 ) ),
	array( 'type' => 'effect', 'target' => 'actor:life', 'operator' => 'add' ),
) );
$legacy_programs = array( $root_id => $legacy );
$manual_event = array( 'event' => 'program_execution', 'tags' => array(), 'properties' => array(), 'reaction_total' => null,
	'success' => null, 'kind' => null, 'categories' => array(), 'entry_tag' => null );
$legacy_sequence = ps_pen_paper_physics_program_event_preview( $legacy, $legacy_programs, $triggers, $event_tags, $manual_event,
	array(), array( 'actor:life' => 4 ), array(), $root_id );
$legacy_receipt = array( 'version' => 2, 'id' => $receipt['id'], 'program_id' => $root_id, 'rules' => $rules,
	'bounds' => $bounds, 'result' => $legacy_sequence['result'] );
check_receipt( ps_pen_paper_valid_program_execution_receipt( $legacy_receipt ), 'A legacy V2 receipt no longer verifies.' );
$legacy_receipt['version'] = 3; $legacy_receipt['programs'] = $legacy_programs;
$legacy_receipt['triggers'] = $triggers; $legacy_receipt['sequence'] = $legacy_sequence;
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $legacy_receipt ), 'A legacy V3 receipt no longer verifies.' );
$npc_event = array( 'event' => 'npc_decision', 'tags' => array(), 'properties' => array(), 'reaction_total' => 2,
	'success' => true, 'kind' => 'npc', 'categories' => array(), 'entry_tag' => $item_id );
$npc_sequence = ps_pen_paper_physics_program_event_preview( $legacy, $legacy_programs, $triggers, $event_tags, $npc_event,
	array(), array( 'actor:life' => 4 ), array(), $root_id );
$empty_receipt = $legacy_receipt;
$empty_receipt['version'] = 5; $empty_receipt['result'] = $npc_sequence['result']; $empty_receipt['sequence'] = $npc_sequence;
$empty_receipt['catalogue_sources'] = array( 'items' => array(), 'npcs' => array() ); $empty_receipt['symbols'] = array();
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $empty_receipt ), 'A V5 receipt with empty snapshots failed.' );
$reaction = array( 'npc' => array( 'name' => 'Wächter', 'kind' => 'npc', 'value' => array( 'label' => 'Mut', 'value' => 2 ),
	'tags' => array(), 'categories' => array(), 'entry_tag' => $item_id ), 'expression' => '', 'threshold' => 2,
	'when' => 'decision', 'success_text' => 'Erfolg', 'failure_text' => '', 'effects' => null );
$entry = array( 'roll' => null );
$reaction_result = ps_pen_paper_adventure_reaction_receipt( $reaction, array(), array(), $entry, null );
$reaction_result['physics'] = $empty_receipt; $reaction_result['physics']['version'] = 6;
check_receipt( ps_pen_paper_valid_adventure_reaction_result( $reaction, $reaction_result, array(), array(), $entry ),
	'An NPC reaction rejected a valid V5 receipt.' );
$reaction_result['physics']['sequence']['event']['reaction_total'] = 3;
check_receipt( ! ps_pen_paper_valid_adventure_reaction_result( $reaction, $reaction_result, array(), array(), $entry ),
	'An NPC reaction accepted a changed V5 event.' );

$npc_id = '00000000-0000-4000-8000-000000000014';
$npc_symbol = array( 'id' => '00000000-0000-4000-8000-000000000015', 'kind' => 'source',
	'value' => 'npc:' . $npc_id . ':value:Mut', 'active' => true );
$npc_program = $legacy;
$npc_program['steps'][0]['operand'] = array( 'type' => 'symbol', 'value' => $npc_symbol['id'] );
$npc_programs = array( $root_id => $npc_program );
$npc_keys = ps_pen_paper_physics_program_catalogue_keys( $npc_program, $npc_programs, $triggers, $root_id, true, array( $npc_symbol ) );
$npc_sources = array( 'items' => array(), 'npcs' => array( $npc_id => array(
	'entry_tag' => $npc_id, 'revision' => 1, 'name' => 'Wächter', 'kind' => 'npc', 'tags' => array(),
	'categories' => array(), 'level' => 1, 'properties' => array(), 'values' => array( array( 'label' => 'Mut', 'value' => 3 ) ),
) ) );
$npc_facts = ps_pen_paper_physics_program_catalogue_facts( $npc_keys, $npc_sources );
check_receipt( array( $npc_symbol['value'] ) === $npc_keys && 3 === ( $npc_facts[ $npc_symbol['value'] ] ?? null ),
	'A UUID-based bestiary value was not resolved.' );
$npc_sequence = ps_pen_paper_physics_program_event_preview( $npc_program, $npc_programs, $triggers, $event_tags, $npc_event,
	$npc_facts, array( 'actor:life' => 4 ), array(), $root_id, null, null, array( 'sum' ), false, array( $npc_symbol ) );
$npc_receipt = $empty_receipt; $npc_receipt['result'] = $npc_sequence['result']; $npc_receipt['programs'] = $npc_programs;
$npc_receipt['sequence'] = $npc_sequence; $npc_receipt['catalogue_sources'] = $npc_sources; $npc_receipt['symbols'] = array( $npc_symbol );
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $npc_receipt ), 'A V5 bestiary receipt failed.' );
$npc_receipt['catalogue_sources']['npcs'][ $npc_id ]['values'][0]['value'] = 4;
check_receipt( ! ps_pen_paper_valid_program_sequence_receipt( $npc_receipt ), 'A changed bestiary value was accepted.' );

$legacy['steps'][0]['operand'] = array( 'type' => 'source', 'value' => $source_key );
$legacy_programs[ $root_id ] = $legacy;
$legacy_sequence = ps_pen_paper_physics_program_event_preview( $legacy, $legacy_programs, $triggers, $event_tags, $manual_event,
	$facts, array( 'actor:life' => 4 ), array(), $root_id );
$legacy_receipt['version'] = 4; $legacy_receipt['result'] = $legacy_sequence['result']; $legacy_receipt['programs'] = $legacy_programs;
$legacy_receipt['sequence'] = $legacy_sequence; $legacy_receipt['catalogue_sources'] = $sources;
check_receipt( ps_pen_paper_valid_program_sequence_receipt( $legacy_receipt ), 'A legacy V4 catalogue receipt no longer verifies.' );

echo "Physics symbol receipts passed.\n";
