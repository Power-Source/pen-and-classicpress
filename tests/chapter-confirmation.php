<?php

define( 'ABSPATH', __DIR__ );
function __( $text, $domain = '' ) { return $text; }
function ps_pen_paper_posted_id( $key ) { return (int) ( $_POST[ $key ] ?? 0 ); }
function ps_pen_paper_posted_text( $key ) { return $_POST[ $key ] ?? ''; }
function check_admin_referer( $action ) {}
function wp_verify_nonce( $nonce, $action ) { return 'preview-token' === $nonce && $action === $GLOBALS['preview_action']; }
function ps_pen_paper_fail( $message ) { throw new RuntimeException( $message ); }
function ps_pen_paper_set_campaign_chapter( ...$args ) { $GLOBALS['saved'] = $args; return true; }
function is_wp_error( $value ) { return false; }
function ps_pen_paper_universe_url( ...$args ) { return '/universe'; }
function add_query_arg( ...$args ) { return '/universe'; }
function wp_safe_redirect( $url ) { throw new RuntimeException( 'redirect' ); }
require dirname( __DIR__ ) . '/includes/universe/universes-ui.php';

$_POST = array(
	'campaign_id' => '20', 'universe_id' => '10', 'chapter_id' => 'chapter-b',
	'universe_revision' => '4', 'link_revision' => '2', 'universe_epoch' => 'epoch',
	'chapter_complete' => 'complete', 'chapter_confirmation' => 'confirmed',
	'chapter_preview_nonce' => 'preview-token',
);
$original = $_POST;
$GLOBALS['preview_action'] = ps_pen_paper_chapter_preview_action( 10, 20, 'chapter-b', '4', '2', 'epoch' );
foreach ( array( 'chapter_preview_nonce', 'universe_id', 'campaign_id', 'chapter_id', 'universe_revision', 'link_revision', 'universe_epoch' ) as $key ) {
	$_POST = $original;
	$_POST[ $key ] = '99';
	$GLOBALS['saved'] = null;
	try {
		ps_pen_paper_handle_universe_chapter_action( 'set_campaign_chapter' );
		throw new RuntimeException( 'Invalid confirmation accepted: ' . $key );
	} catch ( RuntimeException $error ) {
		if ( false === strpos( $error->getMessage(), 'Vorschau ist nicht mehr gültig' ) || null !== $GLOBALS['saved'] ) { throw $error; }
	}
}
$_POST = $original;
try {
	ps_pen_paper_handle_universe_chapter_action( 'set_campaign_chapter' );
	throw new RuntimeException( 'Valid confirmation did not redirect.' );
} catch ( RuntimeException $error ) {
	if ( 'redirect' !== $error->getMessage() || array( 10, 20, 'chapter-b', '4', '2', 'epoch' ) !== $GLOBALS['saved'] ) { throw $error; }
}
echo "Chapter confirmation passed.\n";
