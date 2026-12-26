<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_rulebook_error() {
	return new WP_Error( 'rulebook_conflict', __( 'Das Regelhandbuch wurde geändert, enthält ungültige Verweise oder ist für dich nicht bearbeitbar. Bitte lade den aktuellen Stand neu.', 'ps-pen-paper' ) );
}

function ps_pen_paper_valid_rulebook( $value ) {
	if ( ! is_array( $value ) || array( 'revision', 'categories', 'entries' ) !== array_keys( $value ) ||
		! is_int( $value['revision'] ) || $value['revision'] < 0 ||
		! is_array( $value['categories'] ) || count( $value['categories'] ) > 200 ||
		! is_array( $value['entries'] ) || count( $value['entries'] ) > 200 ||
		( ! $value['revision'] && ( $value['categories'] || $value['entries'] ) ) ) { return false; }
	foreach ( $value['categories'] as $id => $category ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_array( $category ) ||
			array( 'name', 'parent' ) !== array_keys( $category ) ||
			! is_string( $category['name'] ) || '' === trim( $category['name'] ) || strlen( $category['name'] ) > 200 ||
			! is_string( $category['parent'] ) ) { return false; }
		$seen = array(); $parent = $id;
		while ( '' !== $parent ) {
			if ( isset( $seen[ $parent ] ) || ! isset( $value['categories'][ $parent ] ) ||
				! is_string( $value['categories'][ $parent ]['parent'] ?? null ) ) { return false; }
			$seen[ $parent ] = true; $parent = $value['categories'][ $parent ]['parent'];
		}
	}
	foreach ( $value['entries'] as $id => $entry ) {
		if ( ! is_string( $id ) || ! wp_is_uuid( $id ) || ! is_array( $entry ) ||
			array( 'name', 'text', 'category', 'visibility', 'physics' ) !== array_keys( $entry ) ||
			! is_string( $entry['name'] ) || '' === trim( $entry['name'] ) || strlen( $entry['name'] ) > 200 ||
			! is_string( $entry['text'] ) || '' === trim( $entry['text'] ) || strlen( $entry['text'] ) > 20000 ||
			! is_string( $entry['category'] ) || ( '' !== $entry['category'] && ! isset( $value['categories'][ $entry['category'] ] ) ) ||
			! in_array( $entry['visibility'], array( 'group', 'gm' ), true ) || ! is_array( $entry['physics'] ) ||
			array_values( $entry['physics'] ) !== $entry['physics'] || count( $entry['physics'] ) > 100 ) { return false; }
		$seen = array();
		foreach ( $entry['physics'] as $program_id ) {
			if ( ! is_string( $program_id ) || ! wp_is_uuid( $program_id ) || isset( $seen[ $program_id ] ) ) { return false; }
			$seen[ $program_id ] = true;
		}
	}
	return true;
}

function ps_pen_paper_rulebook_document( $scope_id ) {
	$value = get_post_meta( $scope_id, '_pspp_rulebook', true );
	if ( '' === $value ) { return array( 'revision' => 0, 'categories' => array(), 'entries' => array() ); }
	return ps_pen_paper_valid_rulebook( $value ) ? $value : ps_pen_paper_rulebook_error();
}

function ps_pen_paper_rulebook_scopes( $scope ) {
	if ( ! ps_pen_paper_can_access_site() || ! $scope ||
		( 'pspp_universe' === $scope->post_type ? ! ps_pen_paper_can_manage_universe( $scope ) : ! ps_pen_paper_can_view_campaign( $scope ) ) ) {
		return ps_pen_paper_rulebook_error();
	}
	if ( 'pspp_universe' === $scope->post_type ) { return array( (int) $scope->ID => __( 'Universum', 'ps-pen-paper' ) ); }
	$round = ps_pen_paper_play_round( (int) $scope->ID );
	$link = ps_pen_paper_get_universe_link( (int) $scope->ID );
	if ( is_wp_error( $round ) || is_wp_error( $link ) ) { return is_wp_error( $round ) ? $round : $link; }
	$scopes = $link['universe_id'] ? array( $link['universe_id'] => __( 'Universum', 'ps-pen-paper' ) ) : array();
	if ( $round ) { $scopes[ $round['source_id'] ] = __( 'Kampagne', 'ps-pen-paper' ); }
	$scopes[ $scope->ID ] = $round ? __( 'Diese Runde', 'ps-pen-paper' ) : __( 'Kampagne', 'ps-pen-paper' );
	return $scopes;
}

function ps_pen_paper_rulebook_programs( $scope ) {
	$scopes = ps_pen_paper_rulebook_scopes( $scope );
	if ( is_wp_error( $scopes ) ) { return $scopes; }
	$programs = array();
	foreach ( $scopes as $id => $unused ) {
		$post = ps_pen_paper_record_post( $id );
		if ( ! $post ) { return ps_pen_paper_rulebook_error(); }
		$document = 'pspp_universe' === $post->post_type ? ps_pen_paper_universe_document( $id ) : ps_pen_paper_scoped_physics( $id );
		if ( is_wp_error( $document ) ) { return $document; }
		$programs += 'pspp_universe' === $post->post_type ? ( $document['physics_programs'] ?? array() ) : $document['programs'];
	}
	return $programs;
}

function ps_pen_paper_save_rulebook_entry( $scope, $kind, $id, $input, $revision ) {
	if ( ! ps_pen_paper_can_access_site() || ! $scope ||
		( 'pspp_universe' === $scope->post_type ? ! ps_pen_paper_can_manage_universe( $scope ) : ! ps_pen_paper_can_manage_campaign( $scope ) ) ||
		! in_array( $kind, array( 'entries', 'categories' ), true ) || ! is_string( $id ) ||
		( '' !== $id && ! wp_is_uuid( $id ) ) || ! is_array( $input ) || ! is_string( $revision ) ) { return ps_pen_paper_rulebook_error(); }
	$scopes = ps_pen_paper_rulebook_scopes( $scope );
	if ( is_wp_error( $scopes ) ) { return $scopes; }
	return ps_pen_paper_physics_editor_locks( array_keys( $scopes ), static function () use ( $scope, $kind, $id, $input, $revision ) {
		return ps_pen_paper_atomic_event( (int) $scope->ID, static function () use ( $scope, $kind, $id, $input, $revision ) {
			$current = ps_pen_paper_get_character_scope( (int) $scope->ID );
			if ( ! $current || ( 'pspp_universe' === $current->post_type ?
				! ps_pen_paper_can_manage_universe( $current ) : ! ps_pen_paper_can_manage_campaign( $current ) ) ) { return ps_pen_paper_rulebook_error(); }
			$before = ps_pen_paper_rulebook_document( (int) $scope->ID );
			if ( is_wp_error( $before ) || (string) $before['revision'] !== $revision ||
				( '' !== $id && ! isset( $before[ $kind ][ $id ] ) ) ) { return ps_pen_paper_rulebook_error(); }
			$keys = 'categories' === $kind ? array( 'name', 'parent' ) : array( 'name', 'text', 'category', 'visibility', 'physics' );
			if ( $keys !== array_keys( $input ) ) { return ps_pen_paper_rulebook_error(); }
			foreach ( $input as $key => $value ) {
				if ( 'physics' === $key ? ! is_array( $value ) : ! is_string( $value ) ) { return ps_pen_paper_rulebook_error(); }
			}
			$input['name'] = sanitize_text_field( $input['name'] );
			if ( 'entries' === $kind ) {
				$input['text'] = sanitize_textarea_field( $input['text'] );
				if ( $input['physics'] ) {
					$programs = ps_pen_paper_rulebook_programs( $scope );
					if ( is_wp_error( $programs ) ) { return $programs; }
					foreach ( $input['physics'] as $program_id ) {
						if ( ! is_string( $program_id ) || ! isset( $programs[ $program_id ] ) ) { return ps_pen_paper_rulebook_error(); }
					}
				}
			}
			$after = $before; $after['revision']++;
			$after[ $kind ][ '' === $id ? wp_generate_uuid4() : $id ] = $input;
			if ( ! ps_pen_paper_valid_rulebook( $after ) ) { return ps_pen_paper_rulebook_error(); }
			return ps_pen_paper_write_document_event( (int) $scope->ID, (int) $scope->ID, '_pspp_rulebook', $before, $after,
				array( 'kind' => 'rulebook_saved', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ), false );
		} );
	} );
}

function ps_pen_paper_handle_rulebook_action() {
	$id = ps_pen_paper_posted_id( 'campaign_id' ); $page = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	check_admin_referer( 'pspp_campaign_' . $id );
	if ( ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page ) ) ||
		'complete' !== ps_pen_paper_posted_text( 'rulebook_complete' ) ) { ps_pen_paper_fail( ps_pen_paper_rulebook_error()->get_error_message() ); }
	$kind = ps_pen_paper_posted_text( 'rulebook_kind' );
	$input = 'categories' === $kind
		? array( 'name' => ps_pen_paper_posted_text( 'rulebook_name' ), 'parent' => ps_pen_paper_posted_text( 'rulebook_parent' ) )
		: array( 'name' => ps_pen_paper_posted_text( 'rulebook_name' ), 'text' => ps_pen_paper_posted_text( 'rulebook_text', true ),
			'category' => ps_pen_paper_posted_text( 'rulebook_parent' ), 'visibility' => ps_pen_paper_posted_text( 'rulebook_visibility' ),
			'physics' => isset( $_POST['rulebook_physics'] ) ? wp_unslash( $_POST['rulebook_physics'] ) : array() );
	$scope = ps_pen_paper_get_character_scope( $id );
	$result = ps_pen_paper_save_rulebook_entry( $scope, $kind, ps_pen_paper_posted_text( 'rulebook_id' ), $input, ps_pen_paper_posted_text( 'rulebook_revision' ) );
	if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
	$url = $scope && 'pspp_universe' === $scope->post_type ? ps_pen_paper_universe_url( $id, $page, 0, 'physics' ) :
		( $page ? ps_pen_paper_game_url( $page, $id ) : ps_pen_paper_admin_url( $id ) );
	wp_safe_redirect( $url . '#pspp-written-rules' ); exit;
}

function ps_pen_paper_rulebook_category_path( $categories, $id ) {
	$names = array();
	while ( '' !== $id ) { array_unshift( $names, $categories[ $id ]['name'] ); $id = $categories[ $id ]['parent']; }
	return implode( ' / ', $names );
}

function ps_pen_paper_rulebook_category_ids( $categories, $id ) {
	$ids = array();
	while ( '' !== $id ) { array_unshift( $ids, $id ); $id = $categories[ $id ]['parent']; }
	return $ids;
}

function ps_pen_paper_render_rulebook_form( $scope, $document, $programs, $page, $kind, $id = '', $entry = null ) {
	$category = 'categories' === $kind;
	$entry = $entry ?? ( $category ? array( 'name' => '', 'parent' => '' ) :
		array( 'name' => '', 'text' => '', 'category' => '', 'visibility' => 'group', 'physics' => array() ) );
	ps_pen_paper_form_start( 'save_rulebook_entry', 'pspp_campaign_' . $scope->ID, $scope->ID, $page );
	?>
	<input type="hidden" name="rulebook_kind" value="<?php echo esc_attr( $kind ); ?>">
	<input type="hidden" name="rulebook_id" value="<?php echo esc_attr( $id ); ?>">
	<input type="hidden" name="rulebook_revision" value="<?php echo esc_attr( $document['revision'] ); ?>">
	<label><?php esc_html_e( 'Name', 'ps-pen-paper' ); ?><input name="rulebook_name" maxlength="200" value="<?php echo esc_attr( $entry['name'] ); ?>" required></label>
	<label><?php echo esc_html( $category ? __( 'Übergeordnete Kategorie', 'ps-pen-paper' ) : __( 'Kategorie', 'ps-pen-paper' ) ); ?>
	<select name="rulebook_parent"><option value=""><?php esc_html_e( 'Keine', 'ps-pen-paper' ); ?></option>
		<?php foreach ( $document['categories'] as $key => $unused ) : if ( $category && $key === $id ) { continue; } ?>
		<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $entry[ $category ? 'parent' : 'category' ], $key ); ?>><?php echo esc_html( ps_pen_paper_rulebook_category_path( $document['categories'], $key ) ); ?></option>
		<?php endforeach; ?>
	</select></label>
	<?php if ( ! $category ) : ?>
	<label><?php esc_html_e( 'Schriftliche Spielregel', 'ps-pen-paper' ); ?><textarea name="rulebook_text" maxlength="20000" required><?php echo esc_textarea( $entry['text'] ); ?></textarea></label>
	<label><?php esc_html_e( 'Sichtbarkeit', 'ps-pen-paper' ); ?><select name="rulebook_visibility">
		<option value="group" <?php selected( $entry['visibility'], 'group' ); ?>><?php esc_html_e( 'Spielgruppe', 'ps-pen-paper' ); ?></option>
		<option value="gm" <?php selected( $entry['visibility'], 'gm' ); ?>><?php esc_html_e( 'Nur Spielleitung', 'ps-pen-paper' ); ?></option>
	</select></label>
	<label><?php esc_html_e( 'Optionale Physikbausteine', 'ps-pen-paper' ); ?><select name="rulebook_physics[]" multiple>
		<?php foreach ( $programs as $key => $program ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( in_array( $key, $entry['physics'], true ) ); ?>><?php echo esc_html( $program['name'] ); ?></option><?php endforeach; ?>
		<?php foreach ( array_diff( $entry['physics'], array_keys( $programs ) ) as $key ) : ?><option value="<?php echo esc_attr( $key ); ?>" selected><?php echo esc_html( $key . ' · ' . __( 'nicht verfügbar', 'ps-pen-paper' ) ); ?></option><?php endforeach; ?>
	</select></label>
	<p><?php esc_html_e( 'Ohne Auswahl bleibt dies eine rein schriftliche Regel. Verknüpfen führt nichts aus und aktiviert keine Automatik. Im geführten Spiel entscheidet die Spielleitung.', 'ps-pen-paper' ); ?></p>
	<?php endif; ?>
	<input type="hidden" name="rulebook_complete" value="complete">
	<button type="submit"><?php echo esc_html( $category ? __( 'Kategorie speichern', 'ps-pen-paper' ) : __( 'Spielregel speichern', 'ps-pen-paper' ) ); ?></button></form>
	<?php
}

function ps_pen_paper_render_game_rulebook( $scope, $page = 0 ) {
	$scopes = ps_pen_paper_rulebook_scopes( $scope );
	if ( is_wp_error( $scopes ) ) { echo '<p role="alert">' . esc_html( $scopes->get_error_message() ) . '</p>'; return; }
	$gm = 'pspp_universe' === $scope->post_type || ps_pen_paper_can_manage_campaign( $scope );
	$visible_programs = $gm ? ps_pen_paper_rulebook_programs( $scope ) : array();
	if ( is_wp_error( $visible_programs ) ) { echo '<p role="alert">' . esc_html( $visible_programs->get_error_message() ) . '</p>'; }
	$documents = array(); $categories = array();
	foreach ( $scopes as $scope_id => $label ) {
		$document = ps_pen_paper_rulebook_document( $scope_id );
		$documents[ $scope_id ] = $document;
		if ( is_wp_error( $document ) ) { continue; }
		foreach ( $document['entries'] as $entry ) {
			if ( ! $gm && 'gm' === $entry['visibility'] ) { continue; }
			foreach ( ps_pen_paper_rulebook_category_ids( $document['categories'], $entry['category'] ) as $id ) {
				$categories[ $scope_id . ':' . $id ] = $label . ' · ' . ps_pen_paper_rulebook_category_path( $document['categories'], $id );
			}
		}
	}
	asort( $categories, SORT_NATURAL | SORT_FLAG_CASE );
	?>
	<section id="pspp-written-rules"><h2><?php esc_html_e( 'Schriftliche Spielregeln', 'ps-pen-paper' ); ?></h2>
	<p><?php esc_html_e( 'Spielregeln gelten auch ohne Physik. Physikbausteine können sie optional berechnen oder automatisieren; im geführten Spiel bleibt die Entscheidung bei der Spielleitung.', 'ps-pen-paper' ); ?></p>
	<label><?php esc_html_e( 'Schriftliche Regel suchen', 'ps-pen-paper' ); ?> <input type="search" data-written-rule-search></label>
	<label><?php esc_html_e( 'Regelkategorie', 'ps-pen-paper' ); ?>
		<select data-written-rule-category disabled><option value=""><?php esc_html_e( 'Alle Kategorien', 'ps-pen-paper' ); ?></option>
		<?php foreach ( $categories as $key => $name ) : ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $name ); ?></option><?php endforeach; ?>
		</select>
	</label>
	<?php foreach ( $scopes as $scope_id => $label ) :
		$document = $documents[ $scope_id ]; $source = ps_pen_paper_record_post( $scope_id );
		if ( is_wp_error( $document ) || ! $source ) { echo '<p role="alert">' . esc_html( ps_pen_paper_rulebook_error()->get_error_message() ) . '</p>'; continue; }
		$manage = $gm && ( 'pspp_universe' === $source->post_type ? ps_pen_paper_can_manage_universe( $source ) : ps_pen_paper_can_manage_campaign( $source ) );
		$programs = $manage ? ps_pen_paper_rulebook_programs( $source ) : array();
		if ( is_wp_error( $programs ) ) { echo '<p role="alert">' . esc_html( $programs->get_error_message() ) . '</p>'; $manage = false; $programs = array(); }
		foreach ( $document['entries'] as $id => $entry ) :
			if ( ! $gm && 'gm' === $entry['visibility'] ) { continue; }
			?>
			<details class="pspp-physics-reference-entry" id="pspp-game-rule-<?php echo esc_attr( $id ); ?>" data-written-rule-entry data-written-rule-categories="<?php echo esc_attr( implode( ' ', array_map( static function ( $category_id ) use ( $scope_id ) { return $scope_id . ':' . $category_id; }, ps_pen_paper_rulebook_category_ids( $document['categories'], $entry['category'] ) ) ) ); ?>">
				<summary><?php echo esc_html( $entry['name'] . ' · ' . $label ); ?></summary>
				<p><?php echo esc_html( ps_pen_paper_rulebook_category_path( $document['categories'], $entry['category'] ) ); ?></p>
				<p class="pspp-multiline"><?php echo esc_html( $entry['text'] ); ?></p>
				<?php ps_pen_paper_render_source_wiki_link( $source, 'rule:' . $id ); ?>
				<?php if ( $gm && $entry['physics'] ) : ?><p><?php esc_html_e( 'Optionale Physik:', 'ps-pen-paper' ); ?>
					<?php foreach ( $entry['physics'] as $program_id ) : ?><a data-game-rule-physics-link href="#pspp-physics-rule-<?php echo esc_attr( $program_id ); ?>"><?php echo esc_html( ( ! is_wp_error( $visible_programs ) ? $visible_programs[ $program_id ]['name'] ?? null : null ) ?? $program_id ); ?></a> <?php endforeach; ?>
				</p><?php endif; ?>
				<?php if ( $manage ) : ?><details><summary><?php esc_html_e( 'Spielregel bearbeiten', 'ps-pen-paper' ); ?></summary><?php ps_pen_paper_render_rulebook_form( $source, $document, $programs, $page, 'entries', $id, $entry ); ?></details><?php endif; ?>
			</details>
		<?php endforeach;
		if ( $manage ) : ?>
			<details><summary><?php echo esc_html( __( 'Neue schriftliche Spielregel', 'ps-pen-paper' ) . ' · ' . $label ); ?></summary><?php ps_pen_paper_render_rulebook_form( $source, $document, $programs, $page, 'entries' ); ?></details>
			<details><summary><?php echo esc_html( __( 'Regelkategorien verwalten', 'ps-pen-paper' ) . ' · ' . $label ); ?></summary>
				<?php foreach ( $document['categories'] as $id => $category ) : ?>
					<details><summary><?php echo esc_html( ps_pen_paper_rulebook_category_path( $document['categories'], $id ) ); ?></summary><?php ps_pen_paper_render_rulebook_form( $source, $document, $programs, $page, 'categories', $id, $category ); ?></details>
				<?php endforeach;
				ps_pen_paper_render_rulebook_form( $source, $document, $programs, $page, 'categories' ); ?>
			</details>
		<?php endif;
	endforeach; ?></section><?php
}
