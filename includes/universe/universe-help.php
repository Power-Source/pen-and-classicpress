<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_handbook_files() {
	return array(
		'handbuch.md' => 'docs/handbuch.md',
		'01-ueberblick.md' => 'docs/handbuch/01-ueberblick.md',
		'02-installation-spielbereich.md' => 'docs/handbuch/02-installation-spielbereich.md',
		'03-universen-kampagnen.md' => 'docs/handbuch/03-universen-kampagnen.md',
		'04-regeln-charakterfelder.md' => 'docs/handbuch/04-regeln-charakterfelder.md',
		'05-charaktere-freigaben.md' => 'docs/handbuch/05-charaktere-freigaben.md',
		'06-wuerfeln.md' => 'docs/handbuch/06-wuerfeln.md',
		'07-ressourcen.md' => 'docs/handbuch/07-ressourcen.md',
		'08-spielprotokoll.md' => 'docs/handbuch/08-spielprotokoll.md',
		'09-gestaltung.md' => 'docs/handbuch/09-gestaltung.md',
		'10-mobil.md' => 'docs/handbuch/10-mobil.md',
		'11-probleme-grenzen.md' => 'docs/handbuch/11-probleme-grenzen.md',
		'12-szenen-kartentisch.md' => 'docs/handbuch/12-szenen-kartentisch.md',
		'13-kapitel-handouts.md' => 'docs/handbuch/13-kapitel-handouts.md',
		'14-portraets.md' => 'docs/handbuch/14-portraets.md',
		'15-gegenstaende-ausruestung.md' => 'docs/handbuch/15-gegenstaende-ausruestung.md',
		'16-waehrung.md' => 'docs/handbuch/16-waehrung.md',
		'17-bestiarium.md' => 'docs/handbuch/17-bestiarium.md',
		'18-beute.md' => 'docs/handbuch/18-beute.md',
		'19-weltlexikon.md' => 'docs/handbuch/19-weltlexikon.md',
		'20-handel.md' => 'docs/handbuch/20-handel.md',
		'21-abenteuer.md' => 'docs/handbuch/21-abenteuer.md',
		'22-sicherung.md' => 'docs/handbuch/22-sicherung.md',
		'23-wiederherstellung.md' => 'docs/handbuch/23-wiederherstellung.md',
		'24-spieltermine.md' => 'docs/handbuch/24-spieltermine.md',
		'25-universumsphysik.md' => 'docs/handbuch/25-universumsphysik.md',
	);
}

function ps_pen_paper_handbook_url( $file ) {
	return add_query_arg( array( 'action' => 'pspp_handbook', 'pspp_help' => $file ), admin_url( 'admin-post.php' ) );
}

function ps_pen_paper_handbook_html( $file ) {
	$files = ps_pen_paper_handbook_files();
	if ( ! is_string( $file ) || ! isset( $files[ $file ] ) ) {
		return new WP_Error( 'invalid_handbook', __( 'Diese Handbuchseite ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	$root = dirname( __DIR__, 2 );
	$autoload = $root . '/vendor/autoload.php';
	$path = $root . '/' . $files[ $file ];
	if ( ! is_readable( $autoload ) || ! is_readable( $path ) ) {
		return new WP_Error( 'missing_handbook', __( 'Die Handbuchseite oder der Markdown-Parser fehlt. Bitte prüfe die Plugininstallation.', 'ps-pen-paper' ) );
	}
	require_once $autoload;
	if ( ! class_exists( 'Parsedown' ) ) {
		return new WP_Error( 'missing_parser', __( 'Der Markdown-Parser ist nicht verfügbar. Bitte prüfe die Plugininstallation.', 'ps-pen-paper' ) );
	}
	$markdown = file_get_contents( $path );
	if ( false === $markdown ) { return new WP_Error( 'unreadable_handbook', __( 'Die Handbuchseite konnte nicht gelesen werden.', 'ps-pen-paper' ) ); }
	$prefix = 'pspp-help-' . pathinfo( $file, PATHINFO_FILENAME ) . '-';
	$markdown = preg_replace_callback( '/(!?\[[^\]]*\]\()([^)\s]+)(\))/', static function ( $match ) use ( $file, $files, $prefix ) {
		$target = html_entity_decode( $match[2], ENT_QUOTES, 'UTF-8' );
		if ( '#' === substr( $target, 0, 1 ) ) {
			$target = '#' . $prefix . substr( $target, 1 );
		} elseif ( ! preg_match( '~^[a-z][a-z0-9+.-]*:~i', $target ) && 0 !== strpos( $target, '//' ) ) {
			$parts = explode( '#', $target, 2 );
			$name = basename( $parts[0] );
			if ( isset( $files[ $name ] ) && in_array( dirname( $parts[0] ), array( '.', '..', 'handbuch' ), true ) ) {
				$target = ps_pen_paper_handbook_url( $name );
				if ( isset( $parts[1] ) ) { $target .= '#pspp-help-' . pathinfo( $name, PATHINFO_FILENAME ) . '-' . $parts[1]; }
			} elseif ( preg_match( '~^\.\./images/[a-zA-Z0-9._-]+$~D', $parts[0] ) ) {
				$target = plugins_url( 'docs/images/' . $name, dirname( __DIR__, 2 ) . '/ps-pen-paper.php' );
			} elseif ( in_array( $parts[0], array( '../demokampagne.md', '../erweiterung-ps-events.md', '../../README.md', '../../ROADMAP.md', '../../languages/ps-pen-paper.pot' ), true ) ) {
				$relative = 0 === strpos( $parts[0], '../' ) && 0 !== strpos( $parts[0], '../../' ) ? 'docs/' . $name : ( 'ps-pen-paper.pot' === $name ? 'languages/' . $name : $name );
				$target = plugins_url( $relative, dirname( __DIR__, 2 ) . '/ps-pen-paper.php' ) . ( isset( $parts[1] ) ? '#' . $parts[1] : '' );
			}
		}
		return $match[1] . $target . $match[3];
	}, $markdown );
	$parser = new Parsedown();
	$parser->setSafeMode( true );
	$html = $parser->text( $markdown );
	$used = array();
	$html = preg_replace_callback( '~<h([1-6])>(.*?)</h\1>~s', static function ( $match ) use ( $prefix, &$used ) {
		$text = mb_strtolower( html_entity_decode( wp_strip_all_tags( $match[2] ), ENT_QUOTES, 'UTF-8' ), 'UTF-8' );
		$slug = preg_replace( '/[^\p{L}\p{N}_ -]/u', '', $text );
		$slug = str_replace( ' ', '-', $slug );
		$count = $used[ $slug ] ?? 0; $used[ $slug ] = $count + 1;
		return '<h' . $match[1] . ' id="' . esc_attr( $prefix . $slug . ( $count ? '-' . $count : '' ) ) . '">' . $match[2] . '</h' . $match[1] . '>';
	}, $html );
	return wp_kses_post( $html );
}

function ps_pen_paper_render_universe_help( $section, $admin_workspace ) {
	$help = array(
		array( 'overview chapters settings', __( 'Hilfe zum Universum', 'ps-pen-paper' ), '03-universen-kampagnen.md' ),
		array( 'items', __( 'Hilfe zu Gegenständen', 'ps-pen-paper' ), '15-gegenstaende-ausruestung.md' ),
		array( 'bestiary', __( 'Hilfe zum Bestiarium', 'ps-pen-paper' ), '17-bestiarium.md' ),
		array( 'rules', __( 'Hilfe zum Regelwerk', 'ps-pen-paper' ), '04-regeln-charakterfelder.md' ),
		array( 'physics', __( 'Hilfe zur Universumsphysik', 'ps-pen-paper' ), '25-universumsphysik.md' ),
		array( 'tools', __( 'Hilfe zu Beutetabellen', 'ps-pen-paper' ), '18-beute.md' ),
		array( 'tools', __( 'Hilfe zum Weltlexikon', 'ps-pen-paper' ), '19-weltlexikon.md' ),
	);
	foreach ( $help as $entry ) {
		if ( $admin_workspace && ! in_array( $section, explode( ' ', $entry[0] ), true ) ) { continue; }
		echo '<div data-universe-help="' . esc_attr( $entry[0] ) . '">';
		ps_pen_paper_catalogue_popup_start( $entry[1], ps_pen_paper_universe_toolbar_icon( 'help' ) );
		$html = ps_pen_paper_handbook_html( $entry[2] );
		if ( is_wp_error( $html ) ) {
			echo '<p role="alert">' . esc_html( $html->get_error_message() ) . '</p>';
		} else {
			echo '<p><a href="' . esc_url( ps_pen_paper_handbook_url( $entry[2] ) ) . '">' . esc_html__( 'Handbuchseite öffnen', 'ps-pen-paper' ) . '</a></p><div class="pspp-handbook">' . $html . '</div>';
		}
		echo '</div></details></div>';
	}
}

function ps_pen_paper_handbook_page() {
	if ( ! ps_pen_paper_can_access_site() ) { wp_die( esc_html__( 'Das Handbuch ist für dich nicht verfügbar.', 'ps-pen-paper' ), '', array( 'response' => 403 ) ); }
	$file = isset( $_GET['pspp_help'] ) && is_string( $_GET['pspp_help'] ) ? wp_unslash( $_GET['pspp_help'] ) : '';
	$html = ps_pen_paper_handbook_html( $file );
	if ( is_wp_error( $html ) ) { wp_die( esc_html( $html->get_error_message() ), '', array( 'response' => 404 ) ); }
	nocache_headers();
	echo '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html__( 'Handbuch – PS Pen & Desktop', 'ps-pen-paper' ) . '</title><style>body{font:1rem/1.6 sans-serif;max-width:70rem;margin:auto;padding:1rem}img{max-width:100%;height:auto}pre{overflow:auto}a{overflow-wrap:anywhere}</style></head><body>' . $html . '</body></html>';
	exit;
}
