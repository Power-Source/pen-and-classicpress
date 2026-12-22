<?php
/**
 * Run with WP-CLI against a development site. Removes its own fixtures.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) { exit( "Run this test with WP-CLI.\n" ); }
require_once dirname( __DIR__ ) . '/ps-pen-paper.php';
require_once ABSPATH . 'wp-admin/includes/user.php';
if ( is_multisite() ) { require_once ABSPATH . 'wp-admin/includes/ms.php'; }

$check = static function ( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } };
$ok = static function ( $result, $message ) use ( $check ) {
	$check( ! is_wp_error( $result ), $message . ( is_wp_error( $result ) ? ': ' . $result->get_error_message() : '' ) );
	return $result;
};
$original_user = get_current_user_id(); $users = array(); $parents = array();
try {
	foreach ( array( 'world', 'gm' ) as $role ) {
		$users[ $role ] = $ok( wp_insert_user( array( 'user_login' => 'pspp-applic-' . $role . '-' . wp_generate_password( 10, false ),
			'user_pass' => wp_generate_password( 40 ), 'role' => 'subscriber' ) ), 'Create test account' );
	}
	wp_set_current_user( $users['world'] ); wp_get_current_user()->add_cap( 'ps_pen_paper_create_campaigns' );
	$world_id = $ok( ps_pen_paper_save_universe( 0, array( 'name' => 'Applicability fixture', 'description' => '' ), '0' ), 'Create universe' );
	$parents[] = $world_id;
	$revision = static function () use ( $world_id ) { return (string) ps_pen_paper_universe_document( $world_id )['revision']; };
	$ok( ps_pen_paper_save_universe_chapter( $world_id, '', 'Kapitel A', '', $revision() ), 'Create chapter A' );
	$ok( ps_pen_paper_save_universe_chapter( $world_id, '', 'Kapitel B', '', $revision() ), 'Create chapter B' );
	$chapters = array_keys( ps_pen_paper_universe_document( $world_id )['chapters'] );
	$program = array( 'version' => 2, 'name' => 'Gift', 'description' => 'Wirkt automatisch.', 'steps' => array(
		array( 'type' => 'global', 'enabled' => true, 'trigger' => 'b2000001-0000-4000-8000-000000000001', 'priority' => 'before' ),
	) );
	$program_id = $ok( ps_pen_paper_save_universe_physics_program( $world_id, '', $program, $revision() ), 'Save global rule' );
	$campaign_id = $ok( wp_insert_post( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private',
		'post_author' => $users['world'], 'post_title' => 'Applicability campaign' ), true ), 'Create campaign' );
	$parents[] = $campaign_id;
	add_post_meta( $campaign_id, '_pspp_gm', (string) $users['gm'] );
	$ok( ps_pen_paper_save_universe_link( $campaign_id, $world_id, '0', $revision(), 'confirmed' ), 'Link universe' );
	$link = ps_pen_paper_get_universe_link( $campaign_id );
	$ok( ps_pen_paper_set_campaign_chapter( $world_id, $campaign_id, $chapters[0], $revision(), (string) $link['revision'],
		ps_pen_paper_scope_epoch( $world_id ) ), 'Assign chapter A' );
	$enabled = static function () use ( $campaign_id, $world_id, $program_id ) {
		$document = ps_pen_paper_physics_campaign_document( ps_pen_paper_get_campaign( $campaign_id ), ps_pen_paper_universe_document( $world_id ) );
		return is_wp_error( $document ) ? $document : ps_pen_paper_physics_program_global( $document['physics_programs'][ $program_id ] )['enabled'];
	};
	$save = static function ( $input ) use ( $world_id, $revision ) { return ps_pen_paper_save_physics_applicability( $world_id, $input, $revision() ); };

	$check( true === $ok( $enabled(), 'Compose default' ), 'A rule without applicability is not active everywhere.' );
	$ok( $save( array( $program_id => array( 'mode' => 'chapters', 'chapters' => array( $chapters[1] ) ) ) ), 'Restrict to chapter B' );
	$check( false === $enabled(), 'A rule for another chapter fired in this campaign.' );
	$ok( $save( array( $program_id => array( 'mode' => 'chapters', 'chapters' => array( $chapters[0] ) ) ) ), 'Restrict to chapter A' );
	$check( true === $enabled(), 'A rule for the campaign chapter was not active.' );
	$check( is_wp_error( $save( array( $program_id => array( 'mode' => 'chapters', 'chapters' => array() ) ) ) ), 'Chapter mode without chapters was accepted.' );
	$check( is_wp_error( $save( array( $program_id => array( 'mode' => 'chapters', 'chapters' => array( wp_generate_uuid4() ) ) ) ) ), 'An unknown chapter was accepted.' );
	$check( is_wp_error( ps_pen_paper_save_physics_applicability( $world_id, array(), '0' ) ), 'A stale applicability save was accepted.' );

	$ok( $save( array( $program_id => array( 'mode' => 'campaigns', 'chapters' => array() ) ) ), 'Offer rule for campaign selection' );
	$check( false === $enabled(), 'An unselected campaign rule was active.' );
	wp_set_current_user( $users['gm'] );
	$check( is_wp_error( $save( array() ) ), 'A campaign GM changed universe applicability.' );
	$local = ps_pen_paper_scoped_physics( $campaign_id );
	$check( is_wp_error( ps_pen_paper_save_campaign_rule_selection( $campaign_id, array( wp_generate_uuid4() ), (string) $local['revision'] ) ), 'A non-offered rule was selected.' );
	$ok( ps_pen_paper_save_campaign_rule_selection( $campaign_id, array( $program_id ), (string) $local['revision'] ), 'Select rule in campaign' );
	$check( true === $enabled(), 'A selected campaign rule was not active.' );
	$check( is_wp_error( ps_pen_paper_save_campaign_rule_selection( $campaign_id, array(), (string) $local['revision'] ) ), 'A stale selection was accepted.' );
	$local = ps_pen_paper_scoped_physics( $campaign_id );
	$ok( ps_pen_paper_save_campaign_rule_selection( $campaign_id, array(), (string) $local['revision'] ), 'Clear selection' );
	$check( false === $enabled(), 'A deselected campaign rule stayed active.' );
	wp_set_current_user( $users['world'] );
	$ok( $save( array() ), 'Restore universe-wide rule' );
	$check( true === $enabled() && ! isset( ps_pen_paper_universe_document( $world_id )['physics_applicability'] ), 'Universe-wide restore failed.' );
	$local_program = array( 'version' => 2, 'name' => 'Spontane Regel', 'description' => 'Am Tisch erfunden.', 'steps' => array(
		array( 'type' => 'value', 'operand' => array( 'type' => 'literal', 'value' => 3 ) ),
		array( 'type' => 'message', 'text' => 'Ergebnis {Ergebnis}', 'visibility' => 'group' ),
	) );
	$local_id = wp_generate_uuid4();
	$before = ps_pen_paper_scoped_physics( $campaign_id );
	$after = $before; $after['revision']++; $after['programs'][ $local_id ] = $local_program;
	$ok( ps_pen_paper_save_document_event( $campaign_id, $campaign_id, '_pspp_physics', $before, $after,
		array( 'kind' => 'physics_rules_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ) ), 'Store campaign rule' );
	$revision_now = (string) $after['revision'];
	wp_set_current_user( $users['gm'] );
	$check( is_wp_error( ps_pen_paper_promote_physics_rule( $campaign_id, $local_id, 'universe', $revision_now ) ), 'A campaign GM promoted a rule into the universe.' );
	wp_set_current_user( $users['world'] );
	$check( is_wp_error( ps_pen_paper_promote_physics_rule( $campaign_id, $local_id, 'universe', '0' ) ), 'A stale promotion was accepted.' );
	$ok( ps_pen_paper_promote_physics_rule( $campaign_id, $local_id, 'universe', $revision_now ), 'Promote rule into the universe' );
	$check( isset( ps_pen_paper_universe_document( $world_id )['physics_programs'][ $local_id ] ) &&
		! isset( ps_pen_paper_scoped_physics( $campaign_id )['programs'][ $local_id ] ), 'Promotion left the rule in two scopes or lost it.' );
	$check( ! is_wp_error( ps_pen_paper_physics_campaign_document( ps_pen_paper_get_campaign( $campaign_id ), ps_pen_paper_universe_document( $world_id ) ) ), 'Composition failed after promotion.' );
	$ok( $save( array( $program_id => array( 'mode' => 'chapters', 'chapters' => array( $chapters[1] ) ) ) ), 'Restrict rule to chapter B' );
	$ok( ps_pen_paper_change_universe_chapter_lifecycle( $world_id, $chapters[1], 'trash', $revision(), 'keep' ), 'Trash chapter B' );
	$blocked = ps_pen_paper_change_universe_chapter_lifecycle( $world_id, $chapters[1], 'delete', $revision(), '', 'confirmed' );
	$check( is_wp_error( $blocked ) && 'chapter_rules_attached' === $blocked->get_error_code(), 'Referenced chapter was permanently deleted.' );
	$ok( $save( array() ), 'Remove chapter applicability' );
	$ok( ps_pen_paper_change_universe_chapter_lifecycle( $world_id, $chapters[1], 'delete', $revision(), '', 'confirmed' ), 'Delete unreferenced chapter B' );
	$check( ! is_wp_error( ps_pen_paper_universe_document( $world_id ) ) && $enabled(), 'Chapter deletion damaged remaining physics.' );
	echo "Rule applicability across universe, chapters and campaign selection passed.\n";
} finally {
	foreach ( array_reverse( $parents ) as $id ) {
		foreach ( get_posts( array( 'post_type' => array_values( get_post_types() ), 'post_status' => 'any', 'post_parent' => $id,
			'posts_per_page' => -1, 'fields' => 'ids' ) ) as $child ) { wp_delete_post( $child, true ); }
		wp_delete_post( $id, true );
	}
	foreach ( $users as $id ) { if ( is_multisite() ) { wpmu_delete_user( $id ); } else { wp_delete_user( $id ); } }
	wp_set_current_user( $original_user );
}
