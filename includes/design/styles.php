<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ps_pen_paper_style_defaults() {
	return array(
		'background' => '#f1f5f9',
		'surface'    => '#ffffff',
		'text'       => '#172033',
		'primary'    => '#334155',
		'accent'     => '#1d4ed8',
		'border'     => '#64748b',
	);
}

function ps_pen_paper_valid_style_font_size( $size ) {
	return is_int( $size ) && $size >= 14 && $size <= 22;
}

function ps_pen_paper_style_appearance_defaults() {
	return array( 'chrome' => '', 'chrome_text' => '', 'stage' => '', 'feed' => '', 'feed_text' => '', 'sheet' => '', 'sheet_text' => '', 'group' => '', 'group_text' => '', 'session' => '', 'session_text' => '', 'control' => '', 'control_text' => '', 'field' => '', 'field_text' => '',
		'radius' => 'default', 'density' => 'default', 'font' => 'default', 'markers' => 'default',
		'feed_border' => '', 'sheet_border' => '', 'group_border' => '', 'session_border' => '', 'control_border' => '', 'field_border' => '' );
}

function ps_pen_paper_style_appearance_colors() {
	return array( 'chrome', 'chrome_text', 'stage', 'feed', 'feed_text', 'sheet', 'sheet_text', 'group', 'group_text', 'session', 'session_text',
		'control', 'control_text', 'field', 'field_text', 'feed_border', 'sheet_border', 'group_border', 'session_border', 'control_border', 'field_border' );
}

function ps_pen_paper_style_appearance_options() {
	return array(
		'radius' => array( 'default' => '', 'sharp' => '0px', 'rounded' => '16px' ),
		'density' => array( 'default' => '', 'compact' => '10px', 'roomy' => '24px' ),
		'font' => array( 'default' => '', 'sans' => 'system-ui, sans-serif', 'serif' => 'Georgia, serif' ),
		'markers' => array( 'default' => '', 'dots' => 'inline-flex' ),
	);
}

function ps_pen_paper_valid_style_appearance( $appearance ) {
	$defaults = ps_pen_paper_style_appearance_defaults();
	if ( ! is_array( $appearance ) || array_diff_key( $appearance, $defaults ) ) { return false; }
	$legacy_defaults = $defaults;
	unset( $legacy_defaults['group'], $legacy_defaults['group_text'], $legacy_defaults['session'], $legacy_defaults['session_text'], $legacy_defaults['control'], $legacy_defaults['control_text'], $legacy_defaults['field'], $legacy_defaults['field_text'] );
	unset( $legacy_defaults['feed_border'], $legacy_defaults['sheet_border'], $legacy_defaults['group_border'], $legacy_defaults['session_border'], $legacy_defaults['control_border'], $legacy_defaults['field_border'] );
	unset( $legacy_defaults['markers'] );
	if ( array_diff_key( $legacy_defaults, $appearance ) ) { return false; }
	$appearance = array_merge( $defaults, $appearance );
	foreach ( ps_pen_paper_style_appearance_colors() as $key ) {
		if ( ! is_string( $appearance[ $key ] ) || ( '' !== $appearance[ $key ] && ! preg_match( '/^#[0-9a-f]{6}$/iD', $appearance[ $key ] ) ) ) { return false; }
	}
	foreach ( ps_pen_paper_style_appearance_options() as $key => $options ) {
		if ( ! is_string( $appearance[ $key ] ) || ! array_key_exists( $appearance[ $key ], $options ) ) { return false; }
	}
	return true;
}

function ps_pen_paper_register_game_style() {
	wp_register_style( 'ps-pen-paper-game', plugin_dir_url( dirname( __DIR__, 2 ) . '/ps-pen-paper.php' ) . 'assets/frontend.css', array(), '0.30.29' );
}
add_action( 'wp_enqueue_scripts', 'ps_pen_paper_register_game_style', 9 );
add_action( 'admin_enqueue_scripts', 'ps_pen_paper_register_game_style', 9 );

function ps_pen_paper_validate_colors( $colors ) {
	$defaults = ps_pen_paper_style_defaults();
	if ( ! is_array( $colors ) || count( $colors ) !== count( $defaults ) || array_diff_key( $defaults, $colors ) ) {
		return new WP_Error( 'invalid_colors', __( 'Bitte gib für jede Farbe einen vollständigen Hex-Farbwert wie #334155 an.', 'ps-pen-paper' ) );
	}
	foreach ( $colors as $key => $color ) {
		if ( ! is_string( $color ) || ! preg_match( '/^#[0-9a-f]{6}$/iD', $color ) ) {
			return new WP_Error( 'invalid_colors', __( 'Erlaubt sind nur Hex-Farbwerte mit sechs Stellen, zum Beispiel #334155.', 'ps-pen-paper' ) );
		}
		$colors[ $key ] = strtolower( $color );
	}
	return $colors;
}

function ps_pen_paper_split_css_parts( $value, $separator ) {
	$parts = array();
	$start = 0;
	$round = 0;
	$square = 0;
	$quote = '';
	for ( $i = 0, $length = strlen( $value ); $i < $length; $i++ ) {
		$char = $value[ $i ];
		if ( '' !== $quote ) {
			if ( $char === $quote ) { $quote = ''; }
			continue;
		}
		if ( '"' === $char || "'" === $char ) { $quote = $char; continue; }
		if ( '(' === $char ) { $round++; continue; }
		if ( ')' === $char ) { if ( ! $round ) { return false; } $round--; continue; }
		if ( '[' === $char ) { $square++; continue; }
		if ( ']' === $char ) { if ( ! $square ) { return false; } $square--; continue; }
		if ( $separator === $char && ! $round && ! $square ) {
			$parts[] = trim( substr( $value, $start, $i - $start ) );
			$start = $i + 1;
		}
	}
	if ( '' !== $quote || $round || $square ) { return false; }
	$parts[] = trim( substr( $value, $start ) );
	return $parts;
}

function ps_pen_paper_parse_custom_css( $css ) {
	if ( ! is_string( $css ) || strlen( $css ) > 12000 ||
		preg_match( '~[<\\\\@]|/\*|\*/|\burl\s*\(|expression\s*\(|javascript\s*:|vbscript\s*:|behavior\s*:|-moz-binding~i', $css ) ) {
		return new WP_Error( 'invalid_style_css', __( 'Das CSS ist zu lang oder enthält nicht erlaubte Zeichen, externe URLs oder @-Regeln.', 'ps-pen-paper' ) );
	}
	$css = trim( $css );
	if ( '' === $css ) { return array(); }
	if ( ! preg_match_all( '/([^{}]+)\{([^{}]*)\}/', $css, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) || count( $matches ) > 100 ) {
		return new WP_Error( 'invalid_style_css', __( 'Bitte verwende höchstens 100 vollständige CSS-Regeln ohne verschachtelte Blöcke.', 'ps-pen-paper' ) );
	}
	$rules = array();
	$cursor = 0;
	foreach ( $matches as $match ) {
		$whole = $match[0][0];
		$offset = $match[0][1];
		if ( '' !== trim( substr( $css, $cursor, $offset - $cursor ) ) ) {
			return new WP_Error( 'invalid_style_css', __( 'Zwischen CSS-Regeln ist nur Leerraum erlaubt.', 'ps-pen-paper' ) );
		}
		$selectors = ps_pen_paper_split_css_parts( trim( $match[1][0] ), ',' );
		$declarations = ps_pen_paper_split_css_parts( trim( $match[2][0] ), ';' );
		if ( false === $selectors || false === $declarations || ! $selectors || ! $declarations ) {
			return new WP_Error( 'invalid_style_css', __( 'Eine CSS-Regel enthält ungültige Selektoren oder Eigenschaften.', 'ps-pen-paper' ) );
		}
		foreach ( $selectors as $selector ) {
			if ( '' === $selector || strlen( $selector ) > 240 ||
				! preg_match( '/^[a-zA-Z0-9_\-\s.#*:>\[\]="\'^$~+|()]+$/D', $selector ) ) {
				return new WP_Error( 'invalid_style_css', __( 'CSS-Selektoren dürfen nur Elemente innerhalb des Spielbereichs gestalten.', 'ps-pen-paper' ) );
			}
		}
		$valid_declarations = array();
		foreach ( $declarations as $declaration ) {
			if ( '' === $declaration ) { continue; }
			$colon = strpos( $declaration, ':' );
			if ( false === $colon ) { return new WP_Error( 'invalid_style_css', __( 'Jede CSS-Eigenschaft benötigt einen Wert.', 'ps-pen-paper' ) ); }
			$property = trim( substr( $declaration, 0, $colon ) );
			$value = trim( substr( $declaration, $colon + 1 ) );
			if ( ! preg_match( '/^(?:--[a-zA-Z0-9_-]+|[a-zA-Z][a-zA-Z0-9-]*)$/D', $property ) ||
				'' === $value || strlen( $value ) > 500 ||
				preg_match( '~[<>{}\\\\@]|/\*|\*/|\burl\s*\(|expression\s*\(|javascript\s*:|vbscript\s*:|behavior\s*:|-moz-binding~i', $value ) ) {
				return new WP_Error( 'invalid_style_css', __( 'Eine CSS-Eigenschaft enthält einen ungültigen oder nicht erlaubten Wert.', 'ps-pen-paper' ) );
			}
			$valid_declarations[] = strtolower( $property ) . ': ' . $value;
		}
		if ( ! $valid_declarations ) { return new WP_Error( 'invalid_style_css', __( 'Jede CSS-Regel benötigt mindestens eine Eigenschaft.', 'ps-pen-paper' ) ); }
		$rules[] = array( 'selectors' => $selectors, 'declarations' => $valid_declarations );
		$cursor = $offset + strlen( $whole );
	}
	if ( '' !== trim( substr( $css, $cursor ) ) ) {
		return new WP_Error( 'invalid_style_css', __( 'Das CSS enthält Text außerhalb vollständiger Regeln.', 'ps-pen-paper' ) );
	}
	return $rules;
}

function ps_pen_paper_validate_custom_css( $css ) {
	$rules = ps_pen_paper_parse_custom_css( $css );
	if ( is_wp_error( $rules ) ) { return $rules; }
	$normalized = array();
	foreach ( $rules as $rule ) {
		$normalized[] = implode( ', ', $rule['selectors'] ) . ' { ' . implode( '; ', $rule['declarations'] ) . '; }';
	}
	return implode( "\n", $normalized );
}

function ps_pen_paper_scoped_custom_css( $css, $scope_id ) {
	$rules = ps_pen_paper_parse_custom_css( $css );
	if ( is_wp_error( $rules ) ) { return $rules; }
	$root = '[data-pspp-style-scope="' . (int) $scope_id . '"]';
	$scoped = array();
	foreach ( $rules as $rule ) {
		$selectors = array();
		foreach ( $rule['selectors'] as $selector ) {
			$selectors[] = preg_match( '/^:root(?:$|[\s.#:\[>+~])/', $selector )
				? $root . substr( $selector, 5 )
				: $root . ' ' . $selector;
		}
		$scoped[] = implode( ', ', $selectors ) . ' { ' . implode( '; ', $rule['declarations'] ) . '; }';
	}
	return implode( "\n", $scoped );
}

function ps_pen_paper_style_markup( $style, $scope_id ) {
	if ( empty( $style['custom_css'] ) ) { return ''; }
	static $rendered = array();
	$scope_id = (int) $scope_id;
	if ( isset( $rendered[ $scope_id ] ) ) { return ''; }
	$css = ps_pen_paper_scoped_custom_css( $style['custom_css'], $scope_id );
	if ( is_wp_error( $css ) ) { return '<p role="alert">' . esc_html( $css->get_error_message() ) . '</p>'; }
	$rendered[ $scope_id ] = true;
	return '<style data-pspp-universe-css="' . esc_attr( $scope_id ) . '">' . $css . '</style>';
}

function ps_pen_paper_get_style( $campaign_id ) {
	$style = get_post_meta( $campaign_id, '_pspp_style', true );
	if ( '' === $style ) {
		return array( 'revision' => 0, 'colors' => ps_pen_paper_style_defaults(), 'custom_css' => '', 'font_size' => 16, 'appearance' => ps_pen_paper_style_appearance_defaults() );
	}
	if ( ! is_array( $style ) || ! isset( $style['revision'], $style['colors'] ) || ! is_int( $style['revision'] ) || $style['revision'] < 1 ) {
		return new WP_Error( 'invalid_style', __( 'Die gespeicherte Gestaltung ist beschädigt. Bitte informiere den Administrator.', 'ps-pen-paper' ) );
	}
	$colors = ps_pen_paper_validate_colors( $style['colors'] );
	$custom_css = ps_pen_paper_validate_custom_css( $style['custom_css'] ?? '' );
	if ( is_wp_error( $colors ) ) { return $colors; }
	if ( is_wp_error( $custom_css ) ) { return $custom_css; }
	if ( array_key_exists( 'font_size', $style ) && ! ps_pen_paper_valid_style_font_size( $style['font_size'] ) ) {
		return new WP_Error( 'invalid_style', __( 'Die gespeicherte Schriftgröße ist ungültig.', 'ps-pen-paper' ) );
	}
	if ( array_key_exists( 'appearance', $style ) && ! ps_pen_paper_valid_style_appearance( $style['appearance'] ) ) {
		return new WP_Error( 'invalid_style', __( 'Die gespeicherte Detailgestaltung ist ungültig.', 'ps-pen-paper' ) );
	}
	$style['colors'] = $colors;
	$style['custom_css'] = $custom_css;
	$style['font_size'] = $style['font_size'] ?? 16;
	$style['appearance'] = array_merge( ps_pen_paper_style_appearance_defaults(), $style['appearance'] ?? array() );
	return $style;
}

function ps_pen_paper_effective_style( $scope_id ) {
	$scope = ps_pen_paper_get_character_scope( $scope_id );
	if ( ! $scope ) { return new WP_Error( 'invalid_style', __( 'Die Welt für diese Gestaltung ist nicht verfügbar.', 'ps-pen-paper' ) ); }
	if ( 'pspp_campaign' === $scope->post_type ) {
		$link = ps_pen_paper_get_universe_link( $scope_id );
		if ( is_wp_error( $link ) ) { return $link; }
		if ( $link['universe_id'] ) {
			if ( ! ps_pen_paper_get_universe( $link['universe_id'] ) ) { return new WP_Error( 'invalid_style', __( 'Das zugeordnete Universum ist nicht verfügbar.', 'ps-pen-paper' ) ); }
			$scope_id = $link['universe_id'];
		}
	}
	return ps_pen_paper_get_style( $scope_id );
}

function ps_pen_paper_save_style( $campaign_id, $colors, $revision, $custom_css = null, $font_size = null, $appearance = null ) {
	$campaign = ps_pen_paper_get_character_scope( $campaign_id );
	if ( ! ps_pen_paper_can_access_site() || ! $campaign || ! ps_pen_paper_can_manage_character_scope( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die zuständige Spielleitung darf die Farben ändern.', 'ps-pen-paper' ) );
	}
	if ( 'pspp_campaign' === $campaign->post_type ) {
		$link = ps_pen_paper_get_universe_link( $campaign_id );
		if ( is_wp_error( $link ) ) { return $link; }
		if ( $link['universe_id'] ) { return new WP_Error( 'universe_style', __( 'Die Farben dieser Kampagne werden im zugeordneten Universum eingestellt.', 'ps-pen-paper' ) ); }
	}
	$stored = get_post_meta( $campaign_id, '_pspp_style', true );
	$previous = ps_pen_paper_get_style( $campaign_id );
	if ( is_wp_error( $previous ) ) {
		return $previous;
	}
	if ( ! is_string( $revision ) || (string) $previous['revision'] !== $revision ) {
		return new WP_Error( 'conflict', __( 'Die Gestaltung wurde inzwischen geändert. Lade die Seite neu.', 'ps-pen-paper' ) );
	}
	$colors = ps_pen_paper_validate_colors( $colors );
	if ( is_wp_error( $colors ) ) {
		return $colors;
	}
	$custom_css = ps_pen_paper_validate_custom_css( null === $custom_css ? $previous['custom_css'] : $custom_css );
	if ( is_wp_error( $custom_css ) ) { return $custom_css; }
	if ( null === $font_size ) {
		$font_size = $previous['font_size'];
	} elseif ( is_string( $font_size ) && preg_match( '/^(?:1[4-9]|2[0-2])$/D', $font_size ) ) {
		$font_size = (int) $font_size;
	}
	if ( ! ps_pen_paper_valid_style_font_size( $font_size ) ) {
		return new WP_Error( 'invalid_style', __( 'Bitte wähle eine Schriftgröße zwischen 14 und 22 Pixeln.', 'ps-pen-paper' ) );
	}
	$appearance = null === $appearance ? $previous['appearance'] : $appearance;
	if ( ! ps_pen_paper_valid_style_appearance( $appearance ) ) {
		return new WP_Error( 'invalid_style', __( 'Bitte prüfe die Detailgestaltung und ihre Farbwerte.', 'ps-pen-paper' ) );
	}
	$appearance = array_merge( $previous['appearance'], $appearance );
	$style = array( 'revision' => $previous['revision'] + 1, 'colors' => $colors, 'custom_css' => $custom_css, 'font_size' => $font_size, 'appearance' => $appearance );
	$saved = 0 === $previous['revision']
		? add_post_meta( $campaign_id, '_pspp_style', $style, true )
		: update_post_meta( $campaign_id, '_pspp_style', $style, $stored );
	if ( ! $saved ) {
		return new WP_Error( 'save_failed', __( 'Die Gestaltung konnte nicht gespeichert werden. Prüfe zwischenzeitliche Änderungen durch erneutes Laden.', 'ps-pen-paper' ) );
	}
	return $style;
}

function ps_pen_paper_luminance( $color ) {
	$channels = array();
	foreach ( array( 1, 3, 5 ) as $offset ) {
		$value = hexdec( substr( $color, $offset, 2 ) ) / 255;
		$channels[] = $value <= 0.04045 ? $value / 12.92 : pow( ( $value + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function ps_pen_paper_contrast( $first, $second ) {
	$a = ps_pen_paper_luminance( $first );
	$b = ps_pen_paper_luminance( $second );
	return ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
}

function ps_pen_paper_style_variables( $colors, $font_size = null, $appearance = null ) {
	$variables = array();
	foreach ( ps_pen_paper_style_defaults() as $key => $default ) {
		$variables[] = '--pspp-' . $key . ':' . $colors[ $key ];
	}
	$button_text = ps_pen_paper_contrast( $colors['primary'], '#ffffff' ) >= ps_pen_paper_contrast( $colors['primary'], '#000000' ) ? '#ffffff' : '#000000';
	$variables[] = '--pspp-primary-text:' . $button_text;
	if ( ps_pen_paper_valid_style_font_size( $font_size ) ) {
		$variables[] = '--pspp-fullscreen-font-size:' . $font_size . 'px';
	}
	if ( ps_pen_paper_valid_style_appearance( $appearance ) ) {
		$appearance = array_merge( ps_pen_paper_style_appearance_defaults(), $appearance );
		foreach ( ps_pen_paper_style_appearance_colors() as $key ) {
			if ( '' !== $appearance[ $key ] ) { $variables[] = '--pspp-design-' . str_replace( '_', '-', $key ) . ':' . $appearance[ $key ]; }
		}
		foreach ( ps_pen_paper_style_appearance_options() as $key => $options ) {
			$value = $options[ $appearance[ $key ] ];
			if ( '' !== $value ) { $variables[] = '--pspp-design-' . $key . ':' . $value; }
		}
	}
	return implode( ';', $variables );
}

function ps_pen_paper_render_style_settings( $campaign, $page_id = 0 ) {
	if ( 'pspp_campaign' === $campaign->post_type ) {
		$link = ps_pen_paper_get_universe_link( $campaign->ID );
		if ( is_wp_error( $link ) ) { echo '<p role="alert">' . esc_html( $link->get_error_message() ) . '</p>'; return; }
		if ( $link['universe_id'] ) {
			echo '<p>' . esc_html__( 'Diese Kampagne übernimmt die Gestaltung ihres Universums. Änderungen nimmt die Universumsleitung dort vor.', 'ps-pen-paper' ) . '</p>';
			$universe = ps_pen_paper_get_universe( $link['universe_id'] );
			if ( $universe && ps_pen_paper_can_manage_universe( $universe ) ) {
				echo '<p><a href="' . esc_url( ps_pen_paper_dashboard_url( 'universes', $page_id ) ) . '">' . esc_html__( 'Universumsfarben einstellen', 'ps-pen-paper' ) . '</a></p>';
			}
			return;
		}
	}
	$style = ps_pen_paper_get_style( $campaign->ID );
	if ( is_wp_error( $style ) ) {
		ps_pen_paper_fail( $style->get_error_message() );
	}
	$preview_title = $campaign->post_title;
	if ( 'pspp_universe' === $campaign->post_type ) {
		$document = ps_pen_paper_universe_document( $campaign->ID );
		if ( is_wp_error( $document ) ) { echo '<p role="alert">' . esc_html( $document->get_error_message() ) . '</p>'; return; }
		$preview_title = $document['name'];
	}
	$labels = array(
		'background' => __( 'Hintergrund', 'ps-pen-paper' ),
		'surface'    => __( 'Flächen und Karten', 'ps-pen-paper' ),
		'text'       => __( 'Text', 'ps-pen-paper' ),
		'primary'    => __( 'Schaltflächen', 'ps-pen-paper' ),
		'accent'     => __( 'Links und Akzente', 'ps-pen-paper' ),
		'border'     => __( 'Rahmen', 'ps-pen-paper' ),
	);
	$detail_labels = array(
		'chrome' => __( 'Werkzeugleisten: Hintergrund', 'ps-pen-paper' ),
		'chrome_text' => __( 'Werkzeugleisten: Text und Symbole', 'ps-pen-paper' ),
		'stage' => __( 'Spielfläche: Hintergrund', 'ps-pen-paper' ),
		'feed' => __( 'Spielverlauf: Hintergrund', 'ps-pen-paper' ),
		'feed_text' => __( 'Spielverlauf: Text', 'ps-pen-paper' ),
		'feed_border' => __( 'Spielverlauf: Trennlinie', 'ps-pen-paper' ),
		'sheet' => __( 'Charakterbogen: Hintergrund', 'ps-pen-paper' ),
		'sheet_text' => __( 'Charakterbogen: Text', 'ps-pen-paper' ),
		'sheet_border' => __( 'Charakterbogen: Rahmen', 'ps-pen-paper' ),
		'group' => __( 'Gruppenbereich: Hintergrund', 'ps-pen-paper' ),
		'group_text' => __( 'Gruppenbereich: Text', 'ps-pen-paper' ),
		'group_border' => __( 'Gruppenbereich: Trennlinie', 'ps-pen-paper' ),
		'session' => __( 'Sitzungsbereich: Hintergrund', 'ps-pen-paper' ),
		'session_text' => __( 'Sitzungsbereich: Text', 'ps-pen-paper' ),
		'session_border' => __( 'Sitzungsbereich: Trennlinie am Desktop', 'ps-pen-paper' ),
		'control' => __( 'Schaltflächen: Hintergrund', 'ps-pen-paper' ),
		'control_text' => __( 'Schaltflächen: Text', 'ps-pen-paper' ),
		'control_border' => __( 'Schaltflächen: Rahmen', 'ps-pen-paper' ),
		'field' => __( 'Eingabefelder: Hintergrund', 'ps-pen-paper' ),
		'field_text' => __( 'Eingabefelder: Text', 'ps-pen-paper' ),
		'field_border' => __( 'Eingabefelder: Rahmen', 'ps-pen-paper' ),
	);
	$detail_options = array(
		'radius' => array( 'label' => __( 'Form der Elemente', 'ps-pen-paper' ), 'choices' => array(
			'default' => __( 'Standard', 'ps-pen-paper' ), 'sharp' => __( 'Eckig', 'ps-pen-paper' ), 'rounded' => __( 'Abgerundet', 'ps-pen-paper' ) ) ),
		'density' => array( 'label' => __( 'Abstände', 'ps-pen-paper' ), 'choices' => array(
			'default' => __( 'Standard', 'ps-pen-paper' ), 'compact' => __( 'Kompakt', 'ps-pen-paper' ), 'roomy' => __( 'Großzügig', 'ps-pen-paper' ) ) ),
		'font' => array( 'label' => __( 'Schriftfamilie', 'ps-pen-paper' ), 'choices' => array(
			'default' => __( 'Standard', 'ps-pen-paper' ), 'sans' => __( 'Serifenlos', 'ps-pen-paper' ), 'serif' => __( 'Serifenschrift', 'ps-pen-paper' ) ) ),
		'markers' => array( 'label' => __( 'Attributanzeige', 'ps-pen-paper' ), 'choices' => array(
			'default' => __( 'Nur Zahlen', 'ps-pen-paper' ), 'dots' => __( 'Zahlen und Punkte', 'ps-pen-paper' ) ) ),
	);
	$prefix = 'pspp-style-' . $campaign->ID;
	?>
	<section id="<?php echo esc_attr( $prefix ); ?>" class="pspp-rules" aria-labelledby="<?php echo esc_attr( $prefix . '-heading' ); ?>">
		<h2 id="<?php echo esc_attr( $prefix . '-heading' ); ?>"><?php echo esc_html( 'pspp_universe' === $campaign->post_type ? __( 'Universumsdesign', 'ps-pen-paper' ) : __( 'UI-Farben', 'ps-pen-paper' ) ); ?></h2>
		<p><?php echo esc_html( 'pspp_universe' === $campaign->post_type ? __( 'Optional: Diese Farben gelten für die Kampagnen und Charakteransichten dieses Universums, auch im Profil. Ohne eigene Auswahl gelten die Standardfarben.', 'ps-pen-paper' ) : __( 'Diese Farben gelten für diese noch nicht zugeordnete Kampagne. Nach der Universumszuordnung werden die Universumsfarben verwendet.', 'ps-pen-paper' ) ); ?></p>
		<?php ps_pen_paper_form_start( 'pspp_universe' === $campaign->post_type ? 'save_universe_style' : 'save_style', 'pspp_campaign_' . $campaign->ID, $campaign->ID, $page_id ); ?>
			<div data-style-editor>
				<input type="hidden" name="style_revision" value="<?php echo esc_attr( $style['revision'] ); ?>">
				<p><label for="<?php echo esc_attr( $prefix . '-font-size' ); ?>"><?php esc_html_e( 'Schriftgröße im Plugin-Vollbild (Pixel)', 'ps-pen-paper' ); ?></label>
					<input id="<?php echo esc_attr( $prefix . '-font-size' ); ?>" type="number" name="style_font_size" min="14" max="22" step="1" value="<?php echo esc_attr( $style['font_size'] ); ?>" required></p>
				<p class="description"><?php esc_html_e( '14–22 Pixel; im Theme-Layout bestimmt das Theme die Schriftgröße.', 'ps-pen-paper' ); ?></p>
				<div class="pspp-grid">
					<?php foreach ( $labels as $key => $label ) : ?>
						<div data-style-color="<?php echo esc_attr( $key ); ?>" data-default="<?php echo esc_attr( ps_pen_paper_style_defaults()[ $key ] ); ?>">
							<label for="<?php echo esc_attr( $prefix . '-' . $key ); ?>"><?php echo esc_html( $label ); ?></label>
							<div class="pspp-color-inputs">
								<input type="color" value="<?php echo esc_attr( $style['colors'][ $key ] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%s: Farbwähler', 'ps-pen-paper' ), $label ) ); ?>" data-color-picker hidden>
								<input id="<?php echo esc_attr( $prefix . '-' . $key ); ?>" type="text" name="style_colors[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $style['colors'][ $key ] ); ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7" placeholder="#334155" spellcheck="false" aria-describedby="<?php echo esc_attr( $prefix . '-help' ); ?>" required data-color-value>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
				<fieldset class="pspp-design-controls">
					<legend><?php esc_html_e( 'Spieltisch und Charakterbogen', 'ps-pen-paper' ); ?></legend>
					<p><?php esc_html_e( 'Farbfelder leer lassen, um die jeweilige Universumsfarbe zu übernehmen.', 'ps-pen-paper' ); ?></p>
					<div class="pspp-grid">
						<?php foreach ( $detail_labels as $key => $label ) : ?>
							<div data-design-color="<?php echo esc_attr( str_replace( '_', '-', $key ) ); ?>">
								<label for="<?php echo esc_attr( $prefix . '-detail-' . $key ); ?>"><?php echo esc_html( $label ); ?></label>
								<div class="pspp-color-inputs">
									<input type="color" value="<?php echo esc_attr( $style['appearance'][ $key ] ?: '#000000' ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '%s: Farbwähler', 'ps-pen-paper' ), $label ) ); ?>" data-design-picker hidden>
									<input id="<?php echo esc_attr( $prefix . '-detail-' . $key ); ?>" type="text" name="style_appearance[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $style['appearance'][ $key ] ); ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7" placeholder="<?php esc_attr_e( 'Universumsfarbe', 'ps-pen-paper' ); ?>" spellcheck="false" data-design-color-value>
								</div>
							</div>
						<?php endforeach; ?>
						<?php foreach ( $detail_options as $key => $option ) : ?>
							<label for="<?php echo esc_attr( $prefix . '-detail-' . $key ); ?>"><?php echo esc_html( $option['label'] ); ?>
								<select id="<?php echo esc_attr( $prefix . '-detail-' . $key ); ?>" name="style_appearance[<?php echo esc_attr( $key ); ?>]" data-design-option="<?php echo esc_attr( $key ); ?>">
									<?php foreach ( $option['choices'] as $value => $label ) : ?><option value="<?php echo esc_attr( $value ); ?>" data-css="<?php echo esc_attr( ps_pen_paper_style_appearance_options()[ $key ][ $value ] ); ?>" <?php selected( $style['appearance'][ $key ], $value ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?>
								</select>
							</label>
						<?php endforeach; ?>
					</div>
					<button type="button" class="button" data-design-defaults hidden><?php esc_html_e( 'Detailgestaltung zurücksetzen', 'ps-pen-paper' ); ?></button>
				</fieldset>
				<p><label for="<?php echo esc_attr( $prefix . '-css' ); ?>"><?php esc_html_e( 'Eigenes CSS', 'ps-pen-paper' ); ?></label>
					<textarea id="<?php echo esc_attr( $prefix . '-css' ); ?>" name="style_custom_css" rows="10" maxlength="12000" class="large-text code"><?php echo esc_textarea( $style['custom_css'] ); ?></textarea></p>
				<p class="description"><?php esc_html_e( 'CSS-Regeln gelten nur in diesem Spielbereich, den zugehörigen Kampagnenkarten und Charakteransichten – nicht im Theme oder in anderen Universen. Externe URLs, @-Regeln und verschachtelte Blöcke sind nicht erlaubt. Bilder bitte über den geschützten Hintergrund-Upload hinzufügen.', 'ps-pen-paper' ); ?></p>
				<p id="<?php echo esc_attr( $prefix . '-help' ); ?>"><?php esc_html_e( 'Sechsstellige Hex-Farben verwenden. Die Schriftfarbe auf Schaltflächen wird automatisch schwarz oder weiß gewählt.', 'ps-pen-paper' ); ?></p>
				<button type="button" class="button" data-style-defaults hidden><?php esc_html_e( 'Standardfarben laden', 'ps-pen-paper' ); ?></button>
				<p role="alert" data-style-error hidden><?php esc_html_e( 'Bitte korrigiere die Farbwerte. Die Vorschau zeigt noch die letzte gültige Kombination.', 'ps-pen-paper' ); ?></p>
				<h3><?php esc_html_e( 'Live-Vorschau', 'ps-pen-paper' ); ?></h3>
				<p data-design-preview-help hidden><?php esc_html_e( 'Wähle einen Bereich in der Vorschau, um seine Farben zu bearbeiten.', 'ps-pen-paper' ); ?></p>
				<style><?php echo ps_pen_paper_scoped_custom_css( $style['custom_css'], $campaign->ID ); ?></style>
				<div class="pspp-game pspp-style-preview" style="<?php echo esc_attr( ps_pen_paper_style_variables( $style['colors'], $style['font_size'], $style['appearance'] ) ); ?>" data-style-preview data-pspp-style-scope="<?php echo esc_attr( $campaign->ID ); ?>">
					<h3><?php echo esc_html( $preview_title ); ?></h3>
					<p><?php esc_html_e( 'So wirken Hintergrund und Text deines Spielbereichs.', 'ps-pen-paper' ); ?></p>
					<div class="pspp-card">
						<h4><?php esc_html_e( 'Charakterbogen', 'ps-pen-paper' ); ?></h4>
						<p><?php esc_html_e( 'Beispieltext auf einer Inhaltsfläche.', 'ps-pen-paper' ); ?></p>
						<a href="#<?php echo esc_attr( $prefix . '-heading' ); ?>"><?php esc_html_e( 'Beispiellink', 'ps-pen-paper' ); ?></a>
						<button type="button" class="button button-primary"><?php esc_html_e( 'Beispielaktion', 'ps-pen-paper' ); ?></button>
						<button type="button"><?php esc_html_e( 'Weitere Aktion', 'ps-pen-paper' ); ?></button>
						<label><?php esc_html_e( 'Beispielfeld', 'ps-pen-paper' ); ?><input type="text" value="<?php esc_attr_e( 'Eintrag', 'ps-pen-paper' ); ?>" readonly></label>
					</div>
					<div class="pspp-design-demo" aria-label="<?php esc_attr_e( 'Vorschau von Spieltisch und Charakterbogen', 'ps-pen-paper' ); ?>">
						<div class="pspp-design-demo-toolbar"><strong><?php esc_html_e( 'Spieltisch', 'ps-pen-paper' ); ?></strong><span><?php esc_html_e( 'Karte · Würfel · Gruppe', 'ps-pen-paper' ); ?></span><button type="button" data-design-edit="chrome" aria-controls="<?php echo esc_attr( $prefix . '-detail-chrome' ); ?>" aria-label="<?php esc_attr_e( 'Werkzeugleisten gestalten', 'ps-pen-paper' ); ?>" hidden></button></div>
						<div class="pspp-design-demo-table">
							<div class="pspp-design-demo-group"><?php esc_html_e( 'Gruppe', 'ps-pen-paper' ); ?><button type="button" data-design-edit="group" aria-controls="<?php echo esc_attr( $prefix . '-detail-group' ); ?>" aria-label="<?php esc_attr_e( 'Gruppenbereich gestalten', 'ps-pen-paper' ); ?>" hidden></button></div>
							<div class="pspp-design-demo-stage"><span aria-hidden="true">✦</span><button type="button" data-design-edit="stage" aria-controls="<?php echo esc_attr( $prefix . '-detail-stage' ); ?>" aria-label="<?php esc_attr_e( 'Spielfläche gestalten', 'ps-pen-paper' ); ?>" hidden></button></div>
							<div class="pspp-design-demo-session"><?php esc_html_e( 'Sitzung', 'ps-pen-paper' ); ?><button type="button" data-design-edit="session" aria-controls="<?php echo esc_attr( $prefix . '-detail-session' ); ?>" aria-label="<?php esc_attr_e( 'Sitzungsbereich gestalten', 'ps-pen-paper' ); ?>" hidden></button></div>
						</div>
						<div class="pspp-design-demo-feed"><?php esc_html_e( 'Der Spielverlauf erscheint unter der Spielfläche.', 'ps-pen-paper' ); ?><button type="button" data-design-edit="feed" aria-controls="<?php echo esc_attr( $prefix . '-detail-feed' ); ?>" aria-label="<?php esc_attr_e( 'Spielverlauf gestalten', 'ps-pen-paper' ); ?>" hidden></button></div>
						<div class="pspp-sheet"><h3><?php esc_html_e( 'Charakterbogen', 'ps-pen-paper' ); ?></h3>
							<dl class="pspp-character-values"><div class="pspp-character-value"><dt><?php esc_html_e( 'Attribut', 'ps-pen-paper' ); ?></dt><dd>3 <span class="pspp-character-markers" aria-hidden="true"><span class="is-filled"></span><span class="is-filled"></span><span class="is-filled"></span><span></span><span></span></span></dd></div></dl>
							<button type="button" data-design-edit="sheet" aria-controls="<?php echo esc_attr( $prefix . '-detail-sheet' ); ?>" aria-label="<?php esc_attr_e( 'Charakterbogen gestalten', 'ps-pen-paper' ); ?>" hidden></button>
						</div>
					</div>
				</div>
				<div role="status" aria-live="polite" data-contrast-status data-good="<?php esc_attr_e( 'ausreichend', 'ps-pen-paper' ); ?>" data-warning="<?php esc_attr_e( 'geringer Kontrast', 'ps-pen-paper' ); ?>">
					<?php
					$primary_text = ps_pen_paper_contrast( $style['colors']['primary'], '#ffffff' ) >= ps_pen_paper_contrast( $style['colors']['primary'], '#000000' ) ? '#ffffff' : '#000000';
					$contrast_colors = array_merge( $style['colors'], array(
						'chrome-effective' => $style['appearance']['chrome'] ?: $style['colors']['primary'],
						'chrome-text-effective' => $style['appearance']['chrome_text'] ?: $primary_text,
						'feed-effective' => $style['appearance']['feed'] ?: $style['colors']['surface'],
						'feed-text-effective' => $style['appearance']['feed_text'] ?: $style['colors']['text'],
						'sheet-effective' => $style['appearance']['sheet'] ?: $style['colors']['surface'],
						'sheet-text-effective' => $style['appearance']['sheet_text'] ?: $style['colors']['text'],
						'group-desktop-effective' => $style['appearance']['group'] ?: $style['colors']['primary'],
						'group-desktop-text-effective' => $style['appearance']['group_text'] ?: $primary_text,
						'group-mobile-effective' => $style['appearance']['group'] ?: $style['colors']['surface'],
						'group-mobile-text-effective' => $style['appearance']['group_text'] ?: $style['colors']['text'],
						'session-effective' => $style['appearance']['session'] ?: $style['colors']['surface'],
						'session-text-effective' => $style['appearance']['session_text'] ?: $style['colors']['text'],
						'control-effective' => $style['appearance']['control'] ?: $style['colors']['surface'],
						'control-text-effective' => $style['appearance']['control_text'] ?: $style['colors']['text'],
						'field-effective' => $style['appearance']['field'] ?: $style['colors']['surface'],
						'field-text-effective' => $style['appearance']['field_text'] ?: $style['colors']['text'],
					) );
					?>
					<?php foreach ( array(
						'text background' => __( 'Text auf Hintergrund', 'ps-pen-paper' ),
						'text surface'    => __( 'Text auf Inhaltsflächen', 'ps-pen-paper' ),
						'accent background' => __( 'Links auf Hintergrund', 'ps-pen-paper' ),
						'accent surface'  => __( 'Links auf Inhaltsflächen', 'ps-pen-paper' ),
						'chrome-text-effective chrome-effective' => __( 'Text auf Werkzeugleisten', 'ps-pen-paper' ),
						'feed-text-effective feed-effective' => __( 'Text im Spielverlauf', 'ps-pen-paper' ),
						'sheet-text-effective sheet-effective' => __( 'Text im Charakterbogen', 'ps-pen-paper' ),
						'group-desktop-text-effective group-desktop-effective' => __( 'Gruppenbereich am Desktop', 'ps-pen-paper' ),
						'group-mobile-text-effective group-mobile-effective' => __( 'Gruppenbereich mobil', 'ps-pen-paper' ),
						'session-text-effective session-effective' => __( 'Text im Sitzungsbereich', 'ps-pen-paper' ),
						'control-text-effective control-effective' => __( 'Text auf Schaltflächen', 'ps-pen-paper' ),
						'field-text-effective field-effective' => __( 'Text in Eingabefeldern', 'ps-pen-paper' ),
					) as $pair => $label ) :
						$keys = explode( ' ', $pair );
						$ratio = ps_pen_paper_contrast( $contrast_colors[ $keys[0] ], $contrast_colors[ $keys[1] ] );
						?>
						<p data-contrast-pair="<?php echo esc_attr( $pair ); ?>" data-label="<?php echo esc_attr( $label ); ?>"><?php echo esc_html( $label . ': ' . number_format_i18n( $ratio, 2 ) . ':1' . ( $ratio < 4.5 ? ' – ' . __( 'geringer Kontrast', 'ps-pen-paper' ) : '' ) ); ?></p>
					<?php endforeach; ?>
				</div>
				<p class="description"><?php esc_html_e( 'Richtwert für normalen Text: mindestens 4,5:1. Hinweise verhindern das Speichern nicht und ersetzen keine vollständige Barrierefreiheitsprüfung.', 'ps-pen-paper' ); ?></p>
				<input type="hidden" name="style_complete" value="complete">
				<?php submit_button( __( 'Gestaltung speichern', 'ps-pen-paper' ) ); ?>
			</div>
		</form>
	</section>
	<?php if ( 'pspp_universe' === $campaign->post_type ) { ps_pen_paper_render_universe_backdrop_settings( $campaign, $page_id ); } ?>
	<?php
}

function ps_pen_paper_handle_universe_style_action() {
	$id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	check_admin_referer( 'pspp_campaign_' . $id );
	if ( ! ps_pen_paper_get_universe( $id ) || ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) ) {
		ps_pen_paper_fail( __( 'Diese Universumsverwaltung ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	if ( 'complete' !== ps_pen_paper_posted_text( 'style_complete' ) ) { ps_pen_paper_fail( __( 'Das Formular wurde nicht vollständig übertragen.', 'ps-pen-paper' ) ); }
	$result = ps_pen_paper_save_style( $id, isset( $_POST['style_colors'] ) ? wp_unslash( $_POST['style_colors'] ) : null,
		ps_pen_paper_posted_text( 'style_revision' ), isset( $_POST['style_custom_css'] ) ? wp_unslash( $_POST['style_custom_css'] ) : null,
		isset( $_POST['style_font_size'] ) ? wp_unslash( $_POST['style_font_size'] ) : null,
		isset( $_POST['style_appearance'] ) ? wp_unslash( $_POST['style_appearance'] ) : null );
	if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
	$return_url = ps_pen_paper_settings_return_url( $id, $page_id, 'style' );
	wp_safe_redirect( add_query_arg( 'pspp_notice', 'style_saved', $return_url ?: ps_pen_paper_dashboard_url( 'universes', $page_id ) ) );
	exit;
}
