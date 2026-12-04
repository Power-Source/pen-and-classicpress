<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_inventory_error() {
	return new WP_Error( 'invalid_inventory_location', __( 'Die Inventarzuordnung ist ungültig. Slots müssen passen und frei sein; ein Behälter darf weder sich selbst noch einen übergeordneten Behälter enthalten.', 'ps-pen-paper' ) );
}

function ps_pen_paper_valid_entity_slots( $slots ) {
	if ( ! is_array( $slots ) || count( $slots ) > 30 ) { return false; }
	foreach ( $slots as $id => $slot ) {
		if ( ! is_string( $id ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $id ) ||
			! is_array( $slot ) || array( 'label', 'kind' ) !== array_keys( $slot ) ||
			! is_string( $slot['label'] ) || '' === trim( $slot['label'] ) || strlen( $slot['label'] ) > 200 ||
			! is_string( $slot['kind'] ) || ( '*' !== $slot['kind'] && ! preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $slot['kind'] ) ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_parse_entity_slots( $text ) {
	if ( ! is_string( $text ) || strlen( $text ) > 10000 ) { return ps_pen_paper_inventory_error(); }
	$slots = array();
	foreach ( preg_split( '/\r\n|\r|\n/', trim( $text ) ) as $line ) {
		if ( '' === trim( $line ) ) { continue; }
		$parts = array_map( 'trim', explode( '|', $line ) );
		if ( 3 !== count( $parts ) || isset( $slots[ $parts[0] ] ) ) { return ps_pen_paper_inventory_error(); }
		$slots[ $parts[0] ] = array( 'label' => sanitize_text_field( $parts[1] ), 'kind' => $parts[2] );
	}
	return ps_pen_paper_valid_entity_slots( $slots ) ? $slots : ps_pen_paper_inventory_error();
}

function ps_pen_paper_valid_inventory_placements( $snapshot ) {
	$placements = array_key_exists( 'placements', $snapshot ) ? $snapshot['placements'] : array();
	if ( ! is_array( $placements ) || count( $placements ) > count( $snapshot['items'] ) ) { return false; }
	$occupied = array();
	foreach ( $placements as $id => $location ) {
		if ( ! is_string( $id ) || ! isset( $snapshot['items'][ $id ] ) || in_array( $id, $snapshot['slots'], true ) ||
			! is_array( $location ) || array( 'container', 'slot' ) !== array_keys( $location ) ||
			! is_string( $location['container'] ) || ! is_string( $location['slot'] ) ||
			! isset( $snapshot['items'][ $location['container'] ]['item']['slots'][ $location['slot'] ] ) ) { return false; }
		$slot = $snapshot['items'][ $location['container'] ]['item']['slots'][ $location['slot'] ];
		$key = $location['container'] . ':' . $location['slot'];
		if ( isset( $occupied[ $key ] ) || ( '*' !== $slot['kind'] && $slot['kind'] !== $snapshot['items'][ $id ]['item']['kind'] ) ) { return false; }
		$occupied[ $key ] = true;
		$seen = array( $id => true ); $parent = $location['container'];
		while ( true ) {
			if ( isset( $seen[ $parent ] ) ) { return false; }
			$seen[ $parent ] = true;
			if ( ! isset( $placements[ $parent ] ) ) { break; }
			$next = $placements[ $parent ];
			if ( ! is_array( $next ) || ! isset( $next['container'] ) || ! is_string( $next['container'] ) ) { return false; }
			$parent = $next['container'];
		}
	}
	return true;
}

function ps_pen_paper_inventory_attached( $snapshot, $id ) {
	if ( isset( $snapshot['placements'][ $id ] ) ) { return true; }
	foreach ( $snapshot['placements'] ?? array() as $location ) {
		if ( $location['container'] === $id ) { return true; }
	}
	return false;
}

function ps_pen_paper_require_loose_inventory_item( $snapshot, $id ) {
	return ps_pen_paper_inventory_attached( $snapshot, $id ) ?
		new WP_Error( 'inventory_attached', __( 'Bitte nimm dieses Exemplar zuerst aus seinem Behälter und leere seine eigenen Slots, bevor du es verbrauchst, entfernst oder weitergibst.', 'ps-pen-paper' ) ) : true;
}

function ps_pen_paper_inventory_move( $snapshot, $move, $slots ) {
	if ( ! is_array( $move ) || ! isset( $move['instance'], $move['destination'] ) ||
		! is_string( $move['instance'] ) || ! is_string( $move['destination'] ) ) { return ps_pen_paper_inventory_error(); }
	if ( '' === $move['instance'] ) {
		return '' === $move['destination'] ? $snapshot : ps_pen_paper_inventory_error();
	}
	$id = $move['instance'];
	if ( ! isset( $snapshot['items'][ $id ] ) ) { return ps_pen_paper_inventory_error(); }
	unset( $snapshot['placements'][ $id ] );
	$snapshot['slots'] = array_diff( $snapshot['slots'], array( $id ) );
	if ( '' !== $move['destination'] ) {
		$parts = explode( ':', $move['destination'] );
		if ( 2 !== count( $parts ) ) { return ps_pen_paper_inventory_error(); }
		if ( 'root' === $parts[0] ) {
			if ( ! isset( $slots[ $parts[1] ] ) || isset( $snapshot['slots'][ $parts[1] ] ) ||
				( '*' !== $slots[ $parts[1] ]['kind'] && $slots[ $parts[1] ]['kind'] !== $snapshot['items'][ $id ]['item']['kind'] ) ) { return ps_pen_paper_inventory_error(); }
			$snapshot['slots'][ $parts[1] ] = $id;
		} else {
			$snapshot['placements'][ $id ] = array( 'container' => $parts[0], 'slot' => $parts[1] );
		}
	}
	if ( isset( $snapshot['placements'] ) && ! $snapshot['placements'] ) { unset( $snapshot['placements'] ); }
	return ps_pen_paper_valid_inventory_placements( $snapshot ) ? $snapshot : ps_pen_paper_inventory_error();
}

function ps_pen_paper_valid_npc_inventory( $inventory, $slots ) {
	if ( ! is_array( $inventory ) || ! in_array( array_keys( $inventory ), array( array( 'items', 'slots' ), array( 'items', 'slots', 'placements' ) ), true ) ) { return false; }
	$state = ps_pen_paper_validate_gear_state( array( 'revision' => 1, 'active' => $inventory, 'pending' => null ) );
	if ( is_wp_error( $state ) ) { return false; }
	foreach ( $inventory['slots'] as $slot => $id ) {
		if ( ! isset( $slots[ $slot ] ) || ( '*' !== $slots[ $slot ]['kind'] && $slots[ $slot ]['kind'] !== $inventory['items'][ $id ]['item']['kind'] ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_prepare_npc_inventory( $scope, $input, $before, $slots ) {
	$inventory = $before['inventory'] ?? array( 'items' => array(), 'slots' => array() );
	if ( isset( $input['inventory_move'] ) ) {
		$inventory = ps_pen_paper_inventory_move( $inventory, $input['inventory_move'], $slots );
		if ( is_wp_error( $inventory ) ) { return $inventory; }
	}
	if ( isset( $input['remove_inventory_item'] ) ) {
		$id = $input['remove_inventory_item'];
		if ( ! is_string( $id ) || ! isset( $inventory['items'][ $id ] ) ) { return ps_pen_paper_inventory_error(); }
		$loose = ps_pen_paper_require_loose_inventory_item( $inventory, $id );
		if ( is_wp_error( $loose ) ) { return $loose; }
		unset( $inventory['items'][ $id ] );
		$inventory['slots'] = array_diff( $inventory['slots'], array( $id ) );
	}
	if ( array_key_exists( 'grant_inventory_item', $input ) ) {
		if ( ! is_string( $input['grant_inventory_item'] ) ) { return ps_pen_paper_inventory_error(); }
		if ( '' !== $input['grant_inventory_item'] ) {
			if ( ! preg_match( '/^([1-9]\d*):([1-9]\d*)$/D', $input['grant_inventory_item'], $match ) || count( $inventory['items'] ) >= 100 ) { return ps_pen_paper_inventory_error(); }
			$catalogue = ps_pen_paper_item_catalogue( $scope );
			if ( is_wp_error( $catalogue ) ) { return $catalogue; }
			$source = $catalogue[ (int) $match[1] ] ?? null;
			if ( ! $source || (string) $source['revision'] !== $match[2] ) { return ps_pen_paper_equipment_error( 'conflict' ); }
			$inventory['items'][ wp_generate_uuid4() ] = array( 'source_id' => (int) $match[1], 'scope_id' => $source['scope_id'],
				'revision' => $source['revision'], 'item' => $source['item'] );
		}
	}
	return ps_pen_paper_valid_npc_inventory( $inventory, $slots ) ? $inventory : ps_pen_paper_inventory_error();
}

function ps_pen_paper_copy_inventory( $inventory ) {
	$ids = array();
	foreach ( $inventory['items'] as $id => $instance ) {
		$replacement = wp_generate_uuid4();
		if ( isset( $inventory['items'][ $replacement ] ) || in_array( $replacement, $ids, true ) ) { return ps_pen_paper_inventory_error(); }
		$ids[ $id ] = $replacement;
	}
	$copy = array( 'items' => array(), 'slots' => array() );
	foreach ( $inventory['items'] as $id => $instance ) { $copy['items'][ $ids[ $id ] ] = $instance; }
	foreach ( $inventory['slots'] as $slot => $id ) { $copy['slots'][ $slot ] = $ids[ $id ]; }
	foreach ( $inventory['placements'] ?? array() as $id => $location ) {
		$copy['placements'][ $ids[ $id ] ] = array( 'container' => $ids[ $location['container'] ], 'slot' => $location['slot'] );
	}
	return $copy;
}

function ps_pen_paper_render_entity_slots( $entity, $prefix ) {
	$lines = array();
	foreach ( $entity['slots'] ?? array() as $id => $slot ) { $lines[] = $id . ' | ' . $slot['label'] . ' | ' . $slot['kind']; }
	echo '<details class="pspp-fold"><summary>' . esc_html__( 'Eigene Slots & Behälter', 'ps-pen-paper' ) . '</summary><label>' .
		esc_html__( 'Je Zeile: Kennung | Bezeichnung | Gegenstandstyp (* für alle)', 'ps-pen-paper' ) .
		'<textarea name="' . esc_attr( $prefix ) . '[slots]" rows="3" maxlength="10000">' . esc_textarea( implode( "\n", $lines ) ) . '</textarea></label><p>' .
		esc_html__( 'Jeder Slot fasst ein konkretes Exemplar. Ein eingesetztes Item kann weitere Slots besitzen. Vorlagenänderungen verändern bereits ausgegebene Items nicht.', 'ps-pen-paper' ) . '</p></details>';
}

function ps_pen_paper_render_inventory_move( $snapshot, $slots, $prefix ) {
	if ( ! $snapshot['items'] ) { return; }
	echo '<fieldset><legend>' . esc_html__( 'Exemplar zuordnen / umpacken', 'ps-pen-paper' ) . '</legend><label>' .
		esc_html__( 'Exemplar', 'ps-pen-paper' ) . '<select name="' . esc_attr( $prefix ) . '[inventory_move][instance]"><option value="">' .
		esc_html__( 'Keine Änderung', 'ps-pen-paper' ) . '</option>';
	foreach ( $snapshot['items'] as $id => $instance ) {
		$label = ps_pen_paper_inventory_location_label( $snapshot, $slots, $id );
		echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $instance['item']['name'] . ' · ' . substr( $id, 0, 8 ) . ' · ' . $label ) . '</option>';
	}
	echo '</select></label><label>' . esc_html__( 'Neuer Platz', 'ps-pen-paper' ) . '<select name="' . esc_attr( $prefix ) . '[inventory_move][destination]"><option value="">' .
		esc_html__( 'Loses Inventar (herausnehmen)', 'ps-pen-paper' ) . '</option>';
	foreach ( $slots as $id => $slot ) {
		if ( ! empty( $slot['hidden'] ) ) { continue; }
		echo '<option value="' . esc_attr( 'root:' . $id ) . '">' . esc_html( $slot['label'] ) . '</option>';
	}
	foreach ( $snapshot['items'] as $id => $instance ) {
		foreach ( $instance['item']['slots'] ?? array() as $key => $slot ) {
			echo '<option value="' . esc_attr( $id . ':' . $key ) . '">' . esc_html( $instance['item']['name'] . ' · ' . substr( $id, 0, 8 ) . ' / ' . $slot['label'] ) . '</option>';
		}
	}
	echo '</select></label><p>' . esc_html__( 'Belegte Slots zuerst leeren. Umpacken verleiht keine zusätzlichen Ausrüstungsboni; Inhalte bleiben eigene Exemplare.', 'ps-pen-paper' ) . '</p></fieldset>';
}

function ps_pen_paper_inventory_location_label( $snapshot, $slots, $id ) {
	$parts = array();
	while ( isset( $snapshot['placements'][ $id ] ) ) {
		$location = $snapshot['placements'][ $id ];
		$parent = $snapshot['items'][ $location['container'] ]['item'];
		$parts[] = $parent['name'] . ' / ' . $parent['slots'][ $location['slot'] ]['label'];
		$id = $location['container'];
	}
	$root = array_search( $id, $snapshot['slots'], true );
	$parts[] = false !== $root ? ( $slots[ $root ]['label'] ?? $root ) : __( 'Loses Inventar', 'ps-pen-paper' );
	return implode( ' → ', array_reverse( $parts ) );
}
