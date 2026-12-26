<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ps_pen_paper_register_asset_type() {
	register_post_type( 'pspp_asset', array(
		'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
		'show_ui' => false, 'show_in_rest' => false,
		'capability_type' => array( 'pspp_asset', 'pspp_assets' ), 'map_meta_cap' => true,
		'supports' => false,
	) );
}

function ps_pen_paper_get_backdrop( $campaign_id ) {
	$state = get_post_meta( $campaign_id, '_pspp_backdrop', true );
	if ( '' === $state ) {
		return array( 'revision' => 0, 'asset_id' => 0 );
	}
	if ( ! is_array( $state ) || ! isset( $state['revision'], $state['asset_id'] ) ||
		! is_int( $state['revision'] ) || $state['revision'] < 1 || ! is_int( $state['asset_id'] ) || $state['asset_id'] < 0 ||
		( isset( $state['view'] ) && ! ps_pen_paper_valid_image_view( $state['view'] ) ) ) {
		return new WP_Error( 'invalid_backdrop', __( 'Die Hintergrundkonfiguration ist beschädigt. Bitte informiere den Administrator.', 'ps-pen-paper' ) );
	}
	return $state;
}

function ps_pen_paper_valid_image_view( $view ) {
	return is_array( $view ) && count( $view ) === 3 && isset( $view['x'], $view['y'], $view['fit'] ) &&
		is_int( $view['x'] ) && $view['x'] >= 0 && $view['x'] <= 100 &&
		is_int( $view['y'] ) && $view['y'] >= 0 && $view['y'] <= 100 &&
		in_array( $view['fit'], array( 'cover', 'contain' ), true );
}

function ps_pen_paper_posted_image_view() {
	$input = isset( $_POST['image_view'] ) ? wp_unslash( $_POST['image_view'] ) : null;
	if ( ! is_array( $input ) || ! isset( $input['x'], $input['y'], $input['fit'] ) ) { return new WP_Error( 'invalid_image_view', __( 'Der Bildausschnitt wurde nicht vollständig übertragen.', 'ps-pen-paper' ) ); }
	foreach ( array( 'x', 'y' ) as $key ) {
		if ( ! is_string( $input[ $key ] ) || ! preg_match( '/^(?:100|[1-9]?\d)$/D', $input[ $key ] ) ) {
			return new WP_Error( 'invalid_image_view', __( 'Bildpositionen müssen zwischen 0 und 100 liegen.', 'ps-pen-paper' ) );
		}
		$input[ $key ] = (int) $input[ $key ];
	}
	return ps_pen_paper_valid_image_view( $input ) ? $input : new WP_Error( 'invalid_image_view', __( 'Die Bildfüllung ist ungültig.', 'ps-pen-paper' ) );
}

function ps_pen_paper_image_view_style( $view = null, $background = false ) {
	$view = $view ?? array( 'x' => 50, 'y' => 50, 'fit' => 'cover' );
	if ( ! ps_pen_paper_valid_image_view( $view ) ) { return new WP_Error( 'invalid_image_view', __( 'Der gespeicherte Bildausschnitt ist ungültig.', 'ps-pen-paper' ) ); }
	return $background ? 'background-position:' . $view['x'] . '% ' . $view['y'] . '%;background-size:' . $view['fit'] . ';background-repeat:no-repeat;'
		: 'object-position:' . $view['x'] . '% ' . $view['y'] . '%;object-fit:' . $view['fit'] . ';';
}

function ps_pen_paper_render_image_view_fields( $view = null, $image = '' ) {
	$view = $view ?? array( 'x' => 50, 'y' => 50, 'fit' => 'cover' );
	$style = ps_pen_paper_image_view_style( $view );
	if ( is_wp_error( $style ) ) { echo '<p role="alert">' . esc_html( $style->get_error_message() ) . '</p>'; return; }
	echo '<fieldset data-image-view><legend>' . esc_html__( 'Bildausschnitt und Position', 'ps-pen-paper' ) . '</legend>';
	if ( $image ) { echo '<img data-image-view-preview class="pspp-image-view-preview" src="' . esc_attr( $image ) . '" style="' . esc_attr( $style ) . '" alt="' . esc_attr__( 'Vorschau des Bildausschnitts', 'ps-pen-paper' ) . '">'; }
	foreach ( array( 'x' => __( 'Waagerechte Position (%)', 'ps-pen-paper' ), 'y' => __( 'Senkrechte Position (%)', 'ps-pen-paper' ) ) as $key => $label ) {
		echo '<label>' . esc_html( $label ) . '<input type="number" min="0" max="100" step="1" name="image_view[' . esc_attr( $key ) . ']" value="' . esc_attr( $view[ $key ] ) . '" required></label>';
	}
	echo '<label>' . esc_html__( 'Bildfüllung', 'ps-pen-paper' ) . '<select name="image_view[fit]">';
	foreach ( array( 'cover' => __( 'Fläche füllen / Ränder zuschneiden', 'ps-pen-paper' ), 'contain' => __( 'Ganzes Bild anzeigen', 'ps-pen-paper' ) ) as $fit => $label ) {
		echo '<option value="' . esc_attr( $fit ) . '" ' . selected( $view['fit'], $fit, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select></label></fieldset>';
}

function ps_pen_paper_save_backdrop_view( $campaign_id, $revision, $view ) {
	$scope = ps_pen_paper_get_character_scope( $campaign_id );
	if ( ! ps_pen_paper_can_access_site() || ! $scope || ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return new WP_Error( 'forbidden', __( 'Nur die zuständige Spielleitung darf den Hintergrund ändern.', 'ps-pen-paper' ) ); }
	return ps_pen_paper_scope_write( $scope, function () use ( $campaign_id, $revision, $view ) {
		$before = ps_pen_paper_get_backdrop( $campaign_id );
		if ( is_wp_error( $before ) ) { return $before; }
		if ( ! is_string( $revision ) || (string) $before['revision'] !== $revision || ! ps_pen_paper_valid_image_view( $view ) || ! $before['asset_id'] ) {
			return new WP_Error( 'invalid_image_view', __( 'Bild oder Ausschnitt wurde geändert. Bitte lade die Einstellungen neu.', 'ps-pen-paper' ) );
		}
		$after = $before; $after['revision']++; $after['view'] = $view;
		return update_post_meta( $campaign_id, '_pspp_backdrop', $after, $before ) ? true :
			new WP_Error( 'conflict', __( 'Der Bildausschnitt konnte nicht gespeichert werden.', 'ps-pen-paper' ) );
	} );
}

function ps_pen_paper_effective_backdrop( $campaign ) {
	if ( ! $campaign || 'pspp_campaign' !== $campaign->post_type ) { return new WP_Error( 'invalid_backdrop', __( 'Die Kampagne für diesen Hintergrund ist nicht verfügbar.', 'ps-pen-paper' ) ); }
	$local = ps_pen_paper_get_backdrop( $campaign->ID );
	if ( is_wp_error( $local ) ) { return $local; }
	if ( $local['asset_id'] ) { return array( 'scope' => $campaign, 'state' => $local, 'inherited' => false ); }
	$link = ps_pen_paper_get_universe_link( $campaign->ID );
	if ( is_wp_error( $link ) ) { return $link; }
	if ( ! $link['universe_id'] ) { return array( 'scope' => $campaign, 'state' => $local, 'inherited' => false ); }
	$universe = ps_pen_paper_get_universe( $link['universe_id'] );
	if ( ! $universe ) { return new WP_Error( 'invalid_backdrop', __( 'Das Universum für diesen Hintergrund ist nicht verfügbar.', 'ps-pen-paper' ) ); }
	$inherited = ps_pen_paper_get_backdrop( $universe->ID );
	if ( is_wp_error( $inherited ) ) { return $inherited; }
	return $inherited['asset_id']
		? array( 'scope' => $universe, 'state' => $inherited, 'inherited' => true )
		: array( 'scope' => $campaign, 'state' => $local, 'inherited' => false );
}

function ps_pen_paper_backdrop_image( $campaign ) {
	if ( ! ps_pen_paper_can_view_campaign( $campaign ) || ! current_user_can( 'read' ) ) {
		return new WP_Error( 'forbidden', __( 'Du darfst diesen Hintergrund nicht ansehen.', 'ps-pen-paper' ) );
	}
	$backdrop = ps_pen_paper_effective_backdrop( $campaign );
	if ( is_wp_error( $backdrop ) || ! $backdrop['state']['asset_id'] ) { return is_wp_error( $backdrop ) ? $backdrop : ''; }
	return ps_pen_paper_private_image_data( $backdrop['scope'], $backdrop['state']['asset_id'] );
}

function ps_pen_paper_private_image( $campaign, $asset_id ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_view_character_scope( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Dieses Bild ist für dich nicht verfügbar.', 'ps-pen-paper' ) );
	}
	return ps_pen_paper_private_image_data( $campaign, $asset_id );
}

function ps_pen_paper_private_image_data( $campaign, $asset_id ) {
	$asset = ps_pen_paper_record_post( $asset_id );
	if ( ! $asset || 'pspp_asset' !== $asset->post_type || 'private' !== $asset->post_status ||
		(int) $asset->post_parent !== (int) $campaign->ID ||
		metadata_exists( 'post', $asset_id, '_pspp_handout_asset' ) ||
		! in_array( $asset->post_mime_type, array( 'image/png', 'image/jpeg', 'image/webp' ), true ) ||
		! preg_match( '/^[A-Za-z0-9+\/]+=*$/D', $asset->post_content ) ) {
		return new WP_Error( 'invalid_backdrop', __( 'Der Hintergrund ist nicht mehr verfügbar. Bitte lade ihn in den Gestaltungseinstellungen erneut hoch.', 'ps-pen-paper' ) );
	}
	return 'data:' . $asset->post_mime_type . ';base64,' . $asset->post_content;
}

function ps_pen_paper_valid_private_asset_content( $mime, $content ) {
	if ( ! is_string( $mime ) || ! is_string( $content ) || '' === $content || strlen( $content ) > 4 * (int) ceil( 2 * MB_IN_BYTES / 3 ) ) { return false; }
	$data = base64_decode( $content, true );
	if ( false === $data || base64_encode( $data ) !== $content || strlen( $data ) > 2 * MB_IN_BYTES ) { return false; }
	if ( in_array( $mime, array( 'image/png', 'image/jpeg', 'image/webp' ), true ) ) {
		$info = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $data ) : false;
		return is_array( $info ) && isset( $info['mime'], $info[0], $info[1] ) && $info['mime'] === $mime &&
			$info[0] > 0 && $info[1] > 0 && $info[0] <= 3000 && $info[1] <= 3000;
	}
	if ( 'text/plain' === $mime ) {
		return 1 === preg_match( '//u', $data ) && ! preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $data );
	}
	if ( 'application/pdf' === $mime ) {
		if ( 1 !== preg_match( '/^%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $data ) ||
			1 !== preg_match( '/\b\d+\s+\d+\s+obj\b/', $data ) ||
			1 !== preg_match( '/startxref\s+(\d+)\s+%%EOF\s*$/D', $data, $match ) || strlen( $match[1] ) > 10 ) { return false; }
		$offset = (int) $match[1];
		if ( $offset < 1 || $offset >= strlen( $data ) ) { return false; }
		$xref = substr( $data, $offset );
		return 1 === preg_match( '/^xref(?:\r|\n|\s)/', $xref ) ||
			1 === preg_match( '/^\d+\s+\d+\s+obj\b.{0,65535}?\/Type\s*\/XRef\b/s', $xref );
	}
	return false;
}

function ps_pen_paper_store_handout_asset( $campaign, $path, $filename = null ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ||
		! is_string( $path ) || ! is_file( $path ) || ! is_readable( $path ) || filesize( $path ) > 2 * MB_IN_BYTES ) {
		return new WP_Error( 'invalid_handout_asset', __( 'Die Handoutdatei ist nicht verfügbar oder überschreitet 2 MiB.', 'ps-pen-paper' ) );
	}
	$data = file_get_contents( $path );
	if ( ! is_string( $data ) ) { return new WP_Error( 'invalid_handout_asset', __( 'Die Handoutdatei konnte nicht gelesen werden.', 'ps-pen-paper' ) ); }
	$encoded = base64_encode( $data );
	$extension = null === $filename ? '' : strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
	$types = array( 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'pdf' => 'application/pdf', 'txt' => 'text/plain' );
	if ( null === $filename ) {
		$info = function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $data ) : false;
		$mime = is_array( $info ) && isset( $info['mime'] ) ? $info['mime'] : '';
	} else { $mime = isset( $types[ $extension ] ) ? $types[ $extension ] : ''; }
	if ( ! ps_pen_paper_valid_private_asset_content( $mime, $encoded ) ) {
		return new WP_Error( 'invalid_handout_asset', __( 'Bitte verwende ein gültiges PNG-, JPEG-, WebP-, PDF- oder UTF-8-Textdokument bis 2 MiB.', 'ps-pen-paper' ) );
	}
	$id = wp_insert_post( array( 'post_type' => 'pspp_asset', 'post_status' => 'private', 'post_parent' => $campaign->ID,
		'post_title' => 'PS Pen & Paper Handout', 'post_author' => get_current_user_id(), 'post_mime_type' => $mime,
		'post_content' => $encoded, 'meta_input' => array( '_pspp_handout_asset' => '1' ) ), true );
	if ( is_wp_error( $id ) || ! $id ) { return is_wp_error( $id ) ? $id : new WP_Error( 'save_failed', __( 'Die Handoutdatei konnte nicht gespeichert werden.', 'ps-pen-paper' ) ); }
	if ( array( '1' ) !== get_post_meta( $id, '_pspp_handout_asset', false ) ) {
		wp_delete_post( $id, true );
		return new WP_Error( 'save_failed', __( 'Die Handoutdatei konnte nicht geschützt gespeichert werden.', 'ps-pen-paper' ) );
	}
	return $id;
}

function ps_pen_paper_store_private_image( $campaign_id, $path, $character_id = 0 ) {
	$campaign = ps_pen_paper_get_character_scope( $campaign_id );
	if ( ! ps_pen_paper_can_access_site() || ! $campaign || ( ! ps_pen_paper_can_manage_character_scope( $campaign ) && ! ( $character_id && ps_pen_paper_can_edit_portrait( $campaign, $character_id ) ) ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die Spielleitung darf Bilder hochladen.', 'ps-pen-paper' ) );
	}
	$info = is_string( $path ) && is_file( $path ) && is_readable( $path ) ? wp_getimagesize( $path ) : false;
	if ( ! $info || ! in_array( $info['mime'], array( 'image/png', 'image/jpeg', 'image/webp' ), true ) ||
		filesize( $path ) > 2 * MB_IN_BYTES || $info[0] > 3000 || $info[1] > 3000 ) {
		return new WP_Error( 'invalid_image', __( 'Bitte verwende ein PNG-, JPEG- oder WebP-Bild mit höchstens 2 MiB und 3000 × 3000 Pixeln. SVG und externe Bildadressen sind nicht erlaubt.', 'ps-pen-paper' ) );
	}
	$data = file_get_contents( $path );
	if ( false === $data ) {
		return new WP_Error( 'read_failed', __( 'Das hochgeladene Bild konnte nicht gelesen werden.', 'ps-pen-paper' ) );
	}
	$id = wp_insert_post( array(
		'post_type' => 'pspp_asset', 'post_status' => 'private', 'post_parent' => $campaign_id,
		'post_title' => 'PS Pen & Paper Image', 'post_author' => get_current_user_id(),
		'post_mime_type' => $info['mime'], 'post_content' => base64_encode( $data ),
	), true );
	return is_wp_error( $id ) || $id ? $id : new WP_Error( 'save_failed', __( 'Das Bild konnte nicht gespeichert werden.', 'ps-pen-paper' ) );
}

function ps_pen_paper_save_backdrop( $campaign_id, $path, $revision ) {
	$scope = ps_pen_paper_get_character_scope( $campaign_id );
	if ( ! current_user_can( 'read' ) || ! $scope || ! ps_pen_paper_can_manage_character_scope( $scope ) ) {
		return new WP_Error( 'forbidden', __( 'Nur die zuständige Spielleitung darf den Hintergrund ändern.', 'ps-pen-paper' ) );
	}
	$previous = ps_pen_paper_get_backdrop( $campaign_id );
	if ( is_wp_error( $previous ) ) {
		return $previous;
	}
	if ( ! is_string( $revision ) || (string) $previous['revision'] !== $revision ) {
		return new WP_Error( 'conflict', __( 'Der Hintergrund wurde inzwischen geändert. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
	}
	$asset_id = 0;
	if ( null !== $path ) {
		$asset_id = ps_pen_paper_store_private_image( $scope->ID, $path );
		if ( is_wp_error( $asset_id ) ) { return $asset_id; }
	}
	$after = array( 'revision' => $previous['revision'] + 1, 'asset_id' => $asset_id );
	$saved = 0 === $previous['revision']
		? add_post_meta( $campaign_id, '_pspp_backdrop', $after, true )
		: update_post_meta( $campaign_id, '_pspp_backdrop', $after, $previous );
	if ( ! $saved ) {
		if ( $asset_id && ! wp_delete_post( $asset_id, true ) ) {
			return new WP_Error( 'cleanup_failed', __( 'Ein nicht zugeordneter Hintergrund konnte nicht entfernt werden. Bitte informiere den Administrator.', 'ps-pen-paper' ) );
		}
		return new WP_Error( 'conflict', __( 'Der Hintergrund konnte nicht zugeordnet werden. Bitte lade die Seite neu.', 'ps-pen-paper' ) );
	}
	if ( $previous['asset_id'] ) {
		$old = ps_pen_paper_record_post( $previous['asset_id'] );
		if ( $old && ( 'pspp_asset' !== $old->post_type || (int) $old->post_parent !== (int) $scope->ID || ! wp_delete_post( $old->ID, true ) ) ) {
			return new WP_Error( 'cleanup_failed', __( 'Der neue Hintergrund ist gespeichert, aber der alte konnte nicht entfernt werden. Bitte informiere den Administrator.', 'ps-pen-paper' ) );
		}
	}
	return $after;
}

function ps_pen_paper_render_universe_backdrop_settings( $universe, $page_id = 0 ) {
	if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ) { return; }
	$state = ps_pen_paper_get_backdrop( $universe->ID );
	if ( is_wp_error( $state ) ) { echo '<p role="alert">' . esc_html( $state->get_error_message() ) . '</p>'; return; }
	$section_id = 'pspp-universe-backdrop-' . (int) $universe->ID;
	$file_id = $section_id . '-file';
	?>
	<section class="pspp-settings-section" id="<?php echo esc_attr( $section_id ); ?>">
		<h3><?php esc_html_e( 'Universumshintergrund', 'ps-pen-paper' ); ?></h3>
		<p><?php esc_html_e( 'Kampagnen dieses Universums übernehmen das Bild, sofern sie keinen eigenen Spieltischhintergrund haben. Kampagnenbilder haben Vorrang.', 'ps-pen-paper' ); ?></p>
		<?php ps_pen_paper_form_start( 'save_universe_backdrop', 'pspp_universe_' . $universe->ID, $universe->ID, $page_id, true ); ?>
			<input type="hidden" name="settings_revision" value="<?php echo esc_attr( $state['revision'] ); ?>">
			<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( 2 * MB_IN_BYTES ); ?>">
			<label for="<?php echo esc_attr( $file_id ); ?>"><?php esc_html_e( 'PNG, JPEG oder WebP · höchstens 2 MiB und 3000 × 3000 Pixel', 'ps-pen-paper' ); ?></label>
			<input id="<?php echo esc_attr( $file_id ); ?>" type="file" name="backdrop" accept="image/png,image/jpeg,image/webp">
			<p>
				<button type="submit" name="backdrop_action" value="upload"><?php esc_html_e( 'Universumshintergrund speichern', 'ps-pen-paper' ); ?></button>
				<?php if ( $state['asset_id'] ) : ?><button type="submit" name="backdrop_action" value="remove"><?php esc_html_e( 'Universumshintergrund entfernen', 'ps-pen-paper' ); ?></button><?php endif; ?>
			</p>
		</form>
		<?php if ( $state['asset_id'] ) :
			$preview = ps_pen_paper_private_image_data( $universe, $state['asset_id'] );
			if ( is_wp_error( $preview ) ) : ?>
				<p role="alert"><?php echo esc_html( $preview->get_error_message() ); ?></p>
			<?php else :
				ps_pen_paper_form_start( 'save_universe_backdrop', 'pspp_universe_' . $universe->ID, $universe->ID, $page_id ); ?>
				<input type="hidden" name="settings_revision" value="<?php echo esc_attr( $state['revision'] ); ?>">
				<?php ps_pen_paper_render_image_view_fields( $state['view'] ?? null, $preview ); ?>
				<button type="submit" name="backdrop_action" value="view"><?php esc_html_e( 'Bildausschnitt speichern', 'ps-pen-paper' ); ?></button>
			</form>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<?php
}

function ps_pen_paper_handle_universe_backdrop_action() {
	$id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	$universe = ps_pen_paper_get_universe( $id );
	if ( ! $universe || ! ps_pen_paper_can_manage_universe( $universe ) ||
		( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) ) {
		ps_pen_paper_fail( __( 'Diese Universumsverwaltung ist nicht verfügbar.', 'ps-pen-paper' ) );
	}
	check_admin_referer( 'pspp_universe_' . $id );
	$mode = ps_pen_paper_posted_text( 'backdrop_action' );
	$revision = ps_pen_paper_posted_text( 'settings_revision' );
	if ( 'view' === $mode ) {
		$view = ps_pen_paper_posted_image_view();
		$result = is_wp_error( $view ) ? $view : ps_pen_paper_save_backdrop_view( $id, $revision, $view );
	} elseif ( in_array( $mode, array( 'upload', 'remove' ), true ) ) {
		$file = isset( $_FILES['backdrop'] ) ? $_FILES['backdrop'] : null;
		if ( 'upload' === $mode && ( ! is_array( $file ) || ! isset( $file['error'], $file['tmp_name'] ) ||
			UPLOAD_ERR_OK !== $file['error'] || ! is_string( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) ) {
			ps_pen_paper_fail( __( 'Das Bild wurde nicht vollständig hochgeladen. Bitte prüfe die Dateigröße und wähle es erneut aus.', 'ps-pen-paper' ) );
		}
		$result = ps_pen_paper_save_backdrop( $id, 'remove' === $mode ? null : $file['tmp_name'], $revision );
	} else {
		ps_pen_paper_fail( __( 'Die Hintergrundaktion ist ungültig.', 'ps-pen-paper' ) );
	}
	if ( is_wp_error( $result ) ) { ps_pen_paper_fail( $result->get_error_message() ); }
	$return_url = $page_id ? ps_pen_paper_settings_return_url( $id, $page_id, 'style' ) : '';
	wp_safe_redirect( add_query_arg( 'pspp_notice', 'style_saved', $return_url ?: ps_pen_paper_dashboard_url( 'universes', $page_id ) ) );
	exit;
}

function ps_pen_paper_delete_campaign_assets( $post_id, $post ) {
	if ( ! in_array( $post->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) ) {
		return;
	}
	$assets = get_posts( array( 'post_type' => 'pspp_asset', 'post_status' => 'private', 'post_parent' => $post_id, 'posts_per_page' => -1, 'fields' => 'ids' ) );
	foreach ( $assets as $id ) {
		if ( ! wp_delete_post( $id, true ) ) {
			ps_pen_paper_fail( __( 'Ein privates Kampagnenbild konnte nicht gelöscht werden. Die Kampagnenlöschung wurde angehalten.', 'ps-pen-paper' ) );
		}
	}
}
