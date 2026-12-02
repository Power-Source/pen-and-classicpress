<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_catalogue_filters( $tags, $types ) {
	echo '<div class="pspp-catalogue-filters"><label>' . esc_html__( 'Suchen', 'ps-pen-paper' ) . '<input type="search" data-catalogue-search></label>';
	echo '<label>' . esc_html__( 'Schlagwort', 'ps-pen-paper' ) . '<select data-catalogue-tag><option value="">' . esc_html__( 'Alle Schlagwörter', 'ps-pen-paper' ) . '</option>';
	foreach ( $tags as $tag ) { echo '<option value="' . esc_attr( $tag ) . '">' . esc_html( $tag ) . '</option>'; }
	echo '</select></label><label>' . esc_html__( 'Art', 'ps-pen-paper' ) . '<select data-catalogue-kind><option value="">' . esc_html__( 'Alle Arten', 'ps-pen-paper' ) . '</option>';
	foreach ( $types as $key => $label ) { echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>'; }
	echo '</select></label></div>';
}

function ps_pen_paper_catalogue_entry_start( $name, $description, $kind, $tags, $scope, $asset_id, $anchor = '' ) {
	echo '<article' . ( $anchor ? ' id="' . esc_attr( $anchor ) . '"' : '' ) . ' class="pspp-catalogue-entry" data-catalogue-entry data-catalogue-search-text="' . esc_attr( $name . ' ' . $description . ' ' . implode( ' ', $tags ) ) .
		'" data-catalogue-kind-value="' . esc_attr( $kind ) . '" data-catalogue-tags="' . esc_attr( wp_json_encode( $tags ) ) . '">';
	if ( $asset_id ) {
		$image = ps_pen_paper_private_image_data( $scope, $asset_id );
		echo is_wp_error( $image ) ? '<p role="alert">' . esc_html( $image->get_error_message() ) . '</p>' :
			'<img src="' . esc_attr( $image ) . '" alt="" loading="lazy">';
	}

	echo '<h3>' . esc_html( $name ) . '</h3>';
}

function ps_pen_paper_catalogue_popup_start( $label, $icon = '' ) {
	echo '<details data-pspp-popup data-close-label="' . esc_attr__( 'Schließen', 'ps-pen-paper' ) . '"><summary title="' . esc_attr( $label ) . '">' .
		$icon . '<span' . ( $icon ? ' class="pspp-visually-hidden"' : '' ) . '>' . esc_html( $label ) . '</span></summary><div data-pspp-popup-content>';
}
