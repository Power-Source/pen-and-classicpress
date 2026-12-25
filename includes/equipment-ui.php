<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_equipment_upload( $field ) {
	if ( ! isset( $_FILES[ $field ] ) ) { return null; }
	$file = $_FILES[ $field ];
	if ( ! is_array( $file ) || ! isset( $file['error'] ) ) { ps_pen_paper_fail( __( 'Das Bild wurde nicht vollständig übertragen.', 'ps-pen-paper' ) ); }
	if ( UPLOAD_ERR_NO_FILE === $file['error'] ) { return null; }
	if ( UPLOAD_ERR_OK !== $file['error'] || ! isset( $file['tmp_name'] ) || ! is_string( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
		ps_pen_paper_fail( __( 'Das Bild wurde nicht vollständig übertragen.', 'ps-pen-paper' ) );
	}
	return $file['tmp_name'];
}

function ps_pen_paper_handle_equipment_action( $operation, $context = 'game' ) {
	$id = ps_pen_paper_posted_id( 'campaign_id' );
	check_admin_referer( 'pspp_campaign_' . $id );
	$scope = ps_pen_paper_get_character_scope( $id );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	if ( ! $scope || ! ps_pen_paper_can_access_site() || ( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) ) { ps_pen_paper_fail( __( 'Dieser Spielbereich ist nicht verfügbar.', 'ps-pen-paper' ) ); }
	if ( 'complete' !== ps_pen_paper_posted_text( 'equipment_complete' ) ) { ps_pen_paper_fail( __( 'Das Formular wurde nicht vollständig übertragen.', 'ps-pen-paper' ) ); }
	$table = ps_pen_paper_workshop_post_context( $scope );
	if ( is_wp_error( $table ) ) { ps_pen_paper_catalogue_ajax_error( $table ); }
	$character_id = ps_pen_paper_posted_id( 'character_id' );
	$profile_url = $character_id ? ps_pen_paper_profile_return( $id, $character_id ) : '';
	$revision = ps_pen_paper_posted_text( 'equipment_revision' );
	$input = isset( $_POST['equipment'] ) ? wp_unslash( $_POST['equipment'] ) : array();
	if ( 'save_item' === $operation ) {
		$result = ps_pen_paper_save_item( $scope, ps_pen_paper_posted_id( 'item_id' ), $input, $revision, ps_pen_paper_equipment_upload( 'equipment_image' ) );
	} elseif ( 'submit_catalogue_item' === $operation ) {
		$result = ps_pen_paper_submit_catalogue_item( $scope, $input, ps_pen_paper_equipment_upload( 'equipment_image' ) );
	} elseif ( 'approve_catalogue_item' === $operation ) {
		$result = ps_pen_paper_approve_catalogue_item( $scope, ps_pen_paper_posted_id( 'item_id' ), $revision );
	} elseif ( 'save_equipment_schema' === $operation ) {
		$result = ps_pen_paper_save_equipment_schema( $scope, $input, $revision );
	} elseif ( 'save_slot_icon' === $operation ) {
		$action = ps_pen_paper_posted_text( 'slot_icon_action' );
		$path = ps_pen_paper_equipment_upload( 'equipment_image' );
		$result = ! in_array( $action, array( 'upload', 'remove' ), true ) || ( 'upload' === $action && null === $path ) || ( 'remove' === $action && null !== $path )
			? ps_pen_paper_equipment_error() : ps_pen_paper_save_slot_icon( $scope, ps_pen_paper_posted_text( 'slot_id' ), $revision, $path );
	} elseif ( 'save_item_action_policy' === $operation ) {
		$result = ps_pen_paper_save_item_action_policy( $scope, $input, $revision );
	} elseif ( in_array( $operation, array( 'use_item', 'review_item_use', 'end_item_effect' ), true ) ) {
		$result = ps_pen_paper_use_item( $scope, $character_id, $operation, $input, $revision, $context );
	} elseif ( in_array( $operation, array( 'advance_game_round', 'start_game_session', 'end_game_session' ), true ) ) {
		$result = ps_pen_paper_control_game_round( $scope, $operation, $revision );
	} elseif ( 'save_portrait' === $operation ) {
		$result = ps_pen_paper_save_portrait( $scope, $character_id, $revision, ps_pen_paper_posted_text( 'portrait_action' ), ps_pen_paper_equipment_upload( 'equipment_image' ) );
	} elseif ( 'save_sheet_style' === $operation ) {
		$action = ps_pen_paper_posted_text( 'sheet_action' );
		$path = ps_pen_paper_equipment_upload( 'equipment_image' );
		if ( ! in_array( $action, array( 'upload', 'remove', 'view' ), true ) || ( 'upload' === $action && null === $path ) || ( 'upload' !== $action && null !== $path ) ) { ps_pen_paper_fail( __( 'Bitte wähle entweder ein neues Bild, den Bildausschnitt oder das Entfernen.', 'ps-pen-paper' ) ); }
		$view = 'view' === $action ? ps_pen_paper_posted_image_view() : null;
		if ( is_wp_error( $view ) ) { ps_pen_paper_fail( $view->get_error_message() ); }
		$result = ps_pen_paper_save_sheet_style( $scope, $revision, $path, $view );
	} else {
		$result = ps_pen_paper_save_gear( $scope, $character_id, $operation, $input, $revision, $context );
	}
	if ( is_wp_error( $result ) ) { ps_pen_paper_catalogue_ajax_error( $result ); }
	if ( $character_id ) {
		$url = $profile_url;
		if ( ! $url ) { $url = ps_pen_paper_character_url( $id, $character_id, $page_id ); }
	} else {
		$url = 'pspp_universe' === $scope->post_type ? ps_pen_paper_universe_url( $id, $page_id, 0, 'save_sheet_style' === $operation ? 'settings' : 'items' ) : ( $page_id ? ps_pen_paper_game_url( $page_id, $id ) : ps_pen_paper_admin_url( $id ) );
		$url .= 'save_sheet_style' === $operation ? '#pspp-settings' : '#pspp-equipment';
	}
	if ( $table && 'save_item' === $operation ) { $url = ps_pen_paper_workshop_return_url( $table, $scope, 'item', $result, $page_id ); }
	if ( wp_doing_ajax() && 'pspp_save_catalogue' === ps_pen_paper_posted_text( 'action' ) ) { wp_send_json_success( array( 'redirect' => $url ) ); }
	wp_safe_redirect( $url );
	exit;
}

function ps_pen_paper_equipment_form_start( $scope, $operation, $revision, $page_id, $character_id = 0, $multipart = false ) {
	ps_pen_paper_form_start( $operation, 'pspp_campaign_' . $scope->ID, $scope->ID, $page_id, $multipart );
	echo '<input type="hidden" name="equipment_revision" value="' . esc_attr( $revision ) . '"><input type="hidden" name="character_id" value="' . esc_attr( $character_id ) . '"><input type="hidden" name="equipment_complete" value="complete">';
}

function ps_pen_paper_render_item_card( $item, $source_scope ) {
	echo '<article class="pspp-item-card"><h4>' . esc_html( $item['name'] ) . '</h4><p><span class="pspp-rarity" style="' . esc_attr( '--pspp-rarity:' . $item['color'] ) . '">' . esc_html( $item['rarity_label'] ) . '</span> · ' . esc_html( $item['kind'] ) . '</p>';
	ps_pen_paper_render_entity_wiki_link( $item );
	echo '<p>' . esc_html( ps_pen_paper_item_bindings()[ ps_pen_paper_item_binding( $item ) ] ) . '</p>';
	if ( $item['asset_id'] ) {
		$image = ps_pen_paper_private_image_data( $source_scope, $item['asset_id'] );
		echo is_wp_error( $image ) ? '<p role="alert">' . esc_html( $image->get_error_message() ) . '</p>' : '<img class="pspp-item-image" src="' . esc_attr( $image ) . '" alt="' . esc_attr( $item['name'] ) . '" loading="lazy">';
	}
	echo '<p class="pspp-multiline">' . esc_html( $item['description'] ) . '</p><dl>';
	foreach ( $item['properties'] as $label => $value ) { echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>'; }
	foreach ( $item['bonuses'] as $field_id => $bonus ) {
		$fields = array_column( ps_pen_paper_get_rules( $source_scope->ID )['fields'], 'label', 'id' );
		echo '<dt>' . esc_html( isset( $fields[ $field_id ] ) ? $fields[ $field_id ] : $field_id ) . '</dt><dd>' . esc_html( ( $bonus > 0 ? '+' : '' ) . $bonus ) . '</dd>';
	}
	if ( isset( $item['requirement'] ) ) {
		$fields = array_column( ps_pen_paper_get_rules( $source_scope->ID )['fields'], 'label', 'id' );
		$requirement = $item['requirement'];
		echo '<dt>' . esc_html__( 'Mindestwert zum Anlegen oder Verwenden', 'ps-pen-paper' ) . '</dt><dd>' . esc_html( ( $fields[ $requirement['field'] ] ?? $requirement['field'] ) . ': ' . $requirement['minimum'] ) . '</dd>';
	}
	echo '</dl></article>';
}

function ps_pen_paper_render_equipment_catalogue( $scope, $page_id ) {
	if ( ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return; }
	if ( is_wp_error( $gate = ps_pen_paper_require_community() ) ) { echo '<p>' . esc_html( $gate->get_error_message() ) . '</p>'; return; }
	$schema = ps_pen_paper_equipment_schema( $scope );
	$catalogue = ps_pen_paper_item_catalogue( $scope );
	if ( is_wp_error( $schema ) || is_wp_error( $catalogue ) ) { echo '<p role="alert">' . esc_html( ( is_wp_error( $schema ) ? $schema : $catalogue )->get_error_message() ) . '</p>'; return; }
	?>
	<h2><?php esc_html_e( 'Gegenstände & Ausrüstung', 'ps-pen-paper' ); ?></h2>
	<p><?php esc_html_e( 'Vorlagen sind keine Inventargegenstände. Sie können für eine Runde, eine Kampagne oder das Universum angelegt werden; ausgegebene Exemplare bleiben eigenständig.', 'ps-pen-paper' ); ?></p>
	<details class="pspp-fold"><summary><?php esc_html_e( 'Slots und Seltenheitsstufen konfigurieren', 'ps-pen-paper' ); ?></summary>
	<?php ps_pen_paper_equipment_form_start( $scope, 'save_equipment_schema', $schema['revision'], $page_id ); ?>
		<fieldset class="pspp-field"><legend><?php esc_html_e( 'Ausrüstungsslots', 'ps-pen-paper' ); ?></legend>
			<p><?php esc_html_e( 'Die sechs vorgeschlagenen Slots sind nur ein Ausgangspunkt. Du kannst sie entfernen oder eigene Slots ergänzen; höchstens 30 Slots sind möglich.', 'ps-pen-paper' ); ?></p>
			<?php foreach ( ps_pen_paper_equipment_display_slots( $schema ) as $id => $entry ) : ?>
				<div class="pspp-slot-setting">
					<label><?php echo esc_html( $entry['label'] ); ?><input type="text" name="equipment[slot_rows][<?php echo esc_attr( $id ); ?>][label]" value="<?php echo esc_attr( $entry['label'] ); ?>" maxlength="200" required></label>
					<input type="hidden" name="equipment[slot_rows][<?php echo esc_attr( $id ); ?>][kind]" value="<?php echo esc_attr( $entry['kind'] ); ?>">
					<label class="pspp-check"><input type="checkbox" name="equipment[hidden_slots][<?php echo esc_attr( $id ); ?>]" value="hidden" <?php checked( ! empty( $entry['hidden'] ) ); ?>><?php esc_html_e( 'Ausblenden', 'ps-pen-paper' ); ?></label>
					<label><?php esc_html_e( 'Seite', 'ps-pen-paper' ); ?><select name="equipment[slot_rows][<?php echo esc_attr( $id ); ?>][side]"><?php foreach ( array( 'left' => __( 'Links', 'ps-pen-paper' ), 'right' => __( 'Rechts', 'ps-pen-paper' ) ) as $side => $label ) : ?><option value="<?php echo esc_attr( $side ); ?>" <?php selected( $entry['side'] ?? ps_pen_paper_equipment_slot_side( $schema, $id ), $side ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
					<?php ps_pen_paper_render_outside_choice( 'equipment[slot_rows][' . $id . '][outside]', $entry['outside'] ?? 'inherit' ); ?>
					<label class="pspp-check"><input type="checkbox" name="equipment[slot_rows][<?php echo esc_attr( $id ); ?>][remove]" value="remove"><?php esc_html_e( 'Slot entfernen', 'ps-pen-paper' ); ?></label>
					<?php if ( $schema['revision'] ) : ?>
					<label class="pspp-check"><input type="checkbox" name="equipment[remove_slots][]" value="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Entfernung dieses Slots ausdrücklich bestätigen', 'ps-pen-paper' ); ?></label>
					<?php $impact = ps_pen_paper_slot_removal_impact( $scope, array( $id ) ); if ( is_wp_error( $impact ) ) { echo '<p role="alert">' . esc_html( $impact->get_error_message() ) . '</p>'; } else { foreach ( $impact as $key => $name ) { echo '<label class="pspp-check"><input type="checkbox" name="equipment[affected_items][]" value="' . esc_attr( $key ) . '">' . esc_html( __( 'Ablegen bestätigen:', 'ps-pen-paper' ) . ' ' . $name . ' · ' . $key ) . '</label>'; } } ?>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<input type="hidden" name="equipment[slot_visibility_complete]" value="complete">
			<p><?php esc_html_e( 'Ausblenden verändert keine Boni. Entfernen legt aktive und beantragte Exemplare ab, löscht aber kein Inventar. Bestätige nur die betroffenen Exemplare der Slots, die du tatsächlich entfernst. Änderungen am Bestand erfordern eine neue Bestätigung.', 'ps-pen-paper' ); ?></p>
		</fieldset>
		<fieldset class="pspp-field"><legend><?php esc_html_e( 'Eigenen Slot hinzufügen', 'ps-pen-paper' ); ?></legend>
			<p><?php esc_html_e( 'Trage Kennung, Bezeichnung und Gegenstandstyp ein und speichere die Ausrüstungsvorlage. Danach kannst du weitere Slots hinzufügen. Die Kennung und der Typ bleiben dauerhaft mit dem Slot verbunden.', 'ps-pen-paper' ); ?></p>
			<label><?php esc_html_e( 'Neue stabile Slotkennung', 'ps-pen-paper' ); ?><input name="equipment[new_slot][id]" pattern="[a-z][a-z0-9_\-]{0,39}"></label>
			<label><?php esc_html_e( 'Bezeichnung', 'ps-pen-paper' ); ?><input name="equipment[new_slot][label]" maxlength="200"></label>
			<label><?php esc_html_e( 'Passender Gegenstandstyp', 'ps-pen-paper' ); ?><input name="equipment[new_slot][kind]" pattern="[a-z][a-z0-9_\-]{0,39}"></label>
			<label><?php esc_html_e( 'Seite', 'ps-pen-paper' ); ?><select name="equipment[new_slot][side]"><option value="left"><?php esc_html_e( 'Links', 'ps-pen-paper' ); ?></option><option value="right"><?php esc_html_e( 'Rechts', 'ps-pen-paper' ); ?></option></select></label>
		</fieldset>
		<label><?php esc_html_e( 'Seltenheiten: Kennung | Bezeichnung | #Farbe, eine Zeile pro Stufe', 'ps-pen-paper' ); ?><textarea name="equipment[rarities]" rows="4" placeholder="normal | Normal | #718096"><?php
			$lines = array(); foreach ( $schema['rarities'] as $id => $entry ) { $lines[] = $id . ' | ' . $entry['label'] . ' | ' . $entry['color']; } echo esc_textarea( implode( "\n", $lines ) );
		?></textarea></label>
		<p><?php esc_html_e( 'Kennungen und Typen: kleine lateinische Buchstaben, Ziffern, _ oder -. Bestehende Kennungen bleiben erhalten. Namen und Farben sind änderbar. Seltenheit erzeugt niemals automatisch Boni. Kampagnen konfigurieren ihre Slots selbst.', 'ps-pen-paper' ); ?></p>
		<button type="submit"><?php esc_html_e( 'Ausrüstungsvorlage speichern', 'ps-pen-paper' ); ?></button>
	</form></details>
	<?php foreach ( $schema['slots'] as $slot_id => $slot ) {
		echo '<details><summary>' . esc_html( __( 'Slotgrafik:', 'ps-pen-paper' ) . ' ' . $slot['label'] ) . '</summary>';
		ps_pen_paper_equipment_form_start( $scope, 'save_slot_icon', $schema['revision'], $page_id, 0, true );
		echo '<input type="hidden" name="slot_id" value="' . esc_attr( $slot_id ) . '"><input type="file" name="equipment_image" accept="image/png,image/jpeg,image/webp"><button name="slot_icon_action" value="upload">' . esc_html__( 'Geschütztes Symbol speichern', 'ps-pen-paper' ) . '</button><button name="slot_icon_action" value="remove">' . esc_html__( 'Symbol entfernen', 'ps-pen-paper' ) . '</button></form></details>';
	} ?>
	<?php ps_pen_paper_render_item_action_policy( $scope, $page_id ); ?>
	<?php
	$gallery_scope = $scope;
	if ( 'pspp_campaign' === $scope->post_type ) {
		$link = ps_pen_paper_get_universe_link( $scope->ID );
		$gallery_scope = ! is_wp_error( $link ) && $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	}
	$gallery_policy = $gallery_scope ? ps_pen_paper_character_policy( $gallery_scope->ID ) : null;
	if ( is_wp_error( $gallery_policy ) ) { echo '<p role="alert">' . esc_html( $gallery_policy->get_error_message() ) . '</p>'; return; }
	$kinds = array();
	$filter_tags = $gallery_policy ? ps_pen_paper_gallery_settings( $gallery_policy )['tags'] : array();
	$filter_categories = $gallery_policy ? ps_pen_paper_catalogue_categories( $gallery_policy, 'item' ) : array();
	foreach ( $catalogue as $state ) {
		$kinds[ $state['item']['kind'] ] = $state['item']['kind'];
		$filter_tags = array_merge( $filter_tags, ps_pen_paper_entity_tags( $state['item'] ) );
		$filter_categories = array_merge( $filter_categories, ps_pen_paper_entity_tags( $state['item'], 'categories' ) );
	}
	echo '<section data-catalogue-gallery><h3>' . esc_html__( 'Verfügbare Gegenstandsvorlagen', 'ps-pen-paper' ) . '</h3>';
	ps_pen_paper_catalogue_filters( array_values( array_unique( $filter_tags ) ), $kinds, array_values( array_unique( $filter_categories ) ) );
	echo '<div class="pspp-catalogue-grid">';
	foreach ( $catalogue as $item_id => $state ) :
		$parent = ps_pen_paper_get_character_scope( $state['scope_id'] );
		if ( ! $parent ) { echo '<p role="alert">' . esc_html__( 'Der Ursprung eines Gegenstands fehlt.', 'ps-pen-paper' ) . '</p>'; continue; }
		ps_pen_paper_catalogue_entry_start( $state['item']['name'], $state['item']['description'], $state['item']['kind'], ps_pen_paper_entity_tags( $state['item'] ), $parent, $state['item']['asset_id'], 'pspp-item-' . $item_id, ps_pen_paper_entity_tags( $state['item'], 'categories' ) );
		if ( 'pspp_campaign' === $parent->post_type ) { echo '<p>' . esc_html__( 'Lokale Kampagnen-/Rundenvorlage', 'ps-pen-paper' ) . '</p>'; }
		ps_pen_paper_catalogue_popup_start( __( 'Details und Bearbeitung', 'ps-pen-paper' ) );
		ps_pen_paper_render_item_card( $state['item'], $parent );
		if ( (int) $scope->ID === $state['scope_id'] ) { ps_pen_paper_render_item_form( $scope, $schema, $page_id, $item_id, $state ); }
		echo '</div></details></article>';
	endforeach;
	echo '</div></section>';
	if ( 'pspp_universe' === $scope->post_type ) {
		ps_pen_paper_render_item_form( $scope, $schema, $page_id );
		foreach ( get_posts( array( 'post_type' => 'pspp_item', 'post_status' => 'private', 'post_parent' => $scope->ID, 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $post ) {
			$proposal = ps_pen_paper_get_item( $scope, $post->ID );
			if ( is_wp_error( $proposal ) ) { echo '<p role="alert">' . esc_html( $proposal->get_error_message() ) . '</p>'; continue; }
			if ( ! isset( $proposal['status'] ) ) { continue; }
			echo '<section id="pspp-item-' . esc_attr( $post->ID ) . '"><h3>' . esc_html__( 'Gegenstandsvorschlag – noch nicht verwendbar', 'ps-pen-paper' ) . '</h3>';
			ps_pen_paper_render_item_card( $proposal['item'], $scope );
			ps_pen_paper_render_item_form( $scope, $schema, $page_id, (int) $post->ID, $proposal );
			ps_pen_paper_equipment_form_start( $scope, 'approve_catalogue_item', $proposal['revision'], $page_id );
			echo '<input type="hidden" name="item_id" value="' . esc_attr( $post->ID ) . '"><button>' . esc_html__( 'Für das Universum freigeben', 'ps-pen-paper' ) . '</button></form></section>';
		}
	} else {
		ps_pen_paper_render_item_form( $scope, $schema, $page_id );
		$link = ps_pen_paper_get_universe_link( $scope->ID );
		$universe = ! is_wp_error( $link ) && $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
		if ( is_wp_error( $link ) ) { echo '<p role="alert">' . esc_html( $link->get_error_message() ) . '</p>'; }
		elseif ( ! $universe ) { echo '<p role="alert">' . esc_html__( 'Für neue Gegenstände muss die Kampagne einem Universum zugeordnet sein.', 'ps-pen-paper' ) . '</p>'; }
		else {
			$universe_schema = ps_pen_paper_equipment_schema( $universe );
			if ( is_wp_error( $universe_schema ) ) { echo '<p role="alert">' . esc_html( $universe_schema->get_error_message() ) . '</p>'; }
			else {
				ps_pen_paper_catalogue_popup_start( __( 'Neuen Universumsgegenstand anlegen oder vorschlagen', 'ps-pen-paper' ) );
				ps_pen_paper_render_item_form( $universe, $universe_schema, $page_id, 0, null, $scope );
				echo '</div></details>';
			}
		}
	}
}

function ps_pen_paper_render_item_form( $scope, $schema, $page_id, $id = 0, $state = null, $submit_scope = null, $open = false, $table_id = 0 ) {
	$item = $state ? $state['item'] : array( 'name' => '', 'description' => '', 'kind' => '', 'rarity' => '', 'properties' => array(), 'bonuses' => array() );
	$policy = 'pspp_universe' === $scope->post_type ? ps_pen_paper_character_policy( $scope->ID ) : null;
	?>
	<details class="pspp-fold" <?php if ( $open ) { echo 'open'; } ?>><summary><?php echo esc_html( $id ? __( 'Gegenstandsvorlage bearbeiten', 'ps-pen-paper' ) : __( 'Neue Gegenstandsvorlage', 'ps-pen-paper' ) ); ?></summary>
	<?php if ( $id ) { ps_pen_paper_render_source_wiki_link( $scope, 'item:' . $id ); } ?>
	<?php ps_pen_paper_equipment_form_start( $submit_scope ?: $scope, $submit_scope ? 'submit_catalogue_item' : 'save_item', $state ? $state['revision'] : 0, $page_id, 0, true ); ?>
		<?php if ( $table_id ) { echo '<input type="hidden" name="pspp_table_id" value="' . esc_attr( $table_id ) . '">'; } ?>
		<div data-physics-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-physics-ajax-action="pspp_save_catalogue" data-physics-network-error="<?php esc_attr_e( 'Die Antwort konnte nicht empfangen werden. Prüfe vor einem erneuten Versuch, ob der Gegenstand gespeichert wurde.', 'ps-pen-paper' ); ?>">
		<?php ps_pen_paper_render_physics_save_errors(); ?>
		<input type="hidden" name="item_id" value="<?php echo esc_attr( $id ); ?>">
		<?php ps_pen_paper_render_entity_wiki( $scope, $item, 'equipment' ); ?>
		<?php ps_pen_paper_render_entity_slots( $item, 'equipment' ); ?>
		<label><?php esc_html_e( 'Gegenstandsname', 'ps-pen-paper' ); ?><input type="text" name="equipment[name]" maxlength="200" value="<?php echo esc_attr( $item['name'] ); ?>" required></label>
		<?php if ( isset( $item['entry_tag'] ) ) : ?><p><?php echo esc_html( __( 'Eintrags-Tag:', 'ps-pen-paper' ) . ' ' . $item['entry_tag'] ); ?></p><?php endif; ?>
		<?php if ( 'pspp_universe' === $scope->post_type ) : ?><p><?php esc_html_e( 'Der Name muss im Universumskatalog eindeutig sein, auch gegenüber Bestiariumseinträgen. Ähnliche Schreibweisen können dieselbe Kennung ergeben.', 'ps-pen-paper' ); ?></p><?php endif; ?>
		<?php if ( $id && ( $name_warning = ps_pen_paper_catalogue_existing_name_warning( $scope, $item['name'] ) ) ) : ?><p role="alert"><?php echo esc_html( $name_warning ); ?></p><?php endif; ?>
		<label><?php esc_html_e( 'Beschreibung', 'ps-pen-paper' ); ?><textarea name="equipment[description]" rows="4"><?php echo esc_textarea( $item['description'] ); ?></textarea></label>
		<label><?php esc_html_e( 'Gegenstandstyp / passende Slotart', 'ps-pen-paper' ); ?><input type="text" name="equipment[kind]" pattern="[a-z][a-z0-9_\-]{0,39}" value="<?php echo esc_attr( $item['kind'] ); ?>" required></label>
		<?php if ( ! is_wp_error( $policy ) ) : ?>
			<label><?php esc_html_e( 'Schlagwörter (durch Komma getrennt)', 'ps-pen-paper' ); ?><input name="equipment[tags]" value="<?php echo esc_attr( implode( ', ', $item['tags'] ?? array() ) ); ?>"></label>
			<?php if ( $policy ) : ?><p><?php echo esc_html( __( 'Im Universum verfügbare Schlagwörter:', 'ps-pen-paper' ) . ' ' . implode( ', ', ps_pen_paper_gallery_settings( $policy )['tags'] ) ); ?></p><?php endif; ?>
		<?php endif; ?>
		<?php if ( ! is_wp_error( $policy ) ) { ps_pen_paper_render_catalogue_categories( $policy, 'item', $item['categories'] ?? array(), 'equipment' ); } ?>
		<fieldset><legend><?php esc_html_e( 'Erlaubte Ausrüstungsslots', 'ps-pen-paper' ); ?></legend>
			<?php foreach ( $schema['slots'] as $slot_id => $slot ) : ?>
				<label class="pspp-check"><input type="checkbox" name="equipment[allowed_slots][]" value="<?php echo esc_attr( $slot_id ); ?>" data-gallery-slot-kind="<?php echo esc_attr( $slot['kind'] ); ?>" <?php checked( in_array( $slot_id, $item['allowed_slots'] ?? array(), true ) ); ?>><?php echo esc_html( $slot['label'] . ' · ' . $slot['kind'] ); ?></label>
			<?php endforeach; ?>
			<input type="hidden" name="equipment[allowed_slots_complete]" value="complete">
			<p><?php esc_html_e( 'Ausgewählte Slots müssen zur Gegenstandsart passen. Ohne Auswahl passt Ausrüstung in alle Slots dieser Art; Verbrauchsgegenstände sind ohne Auswahl nicht anlegbar. Ein angelegtes Verbrauchsobjekt muss vor der Verwendung abgelegt werden.', 'ps-pen-paper' ); ?></p>
		</fieldset>
		<details class="pspp-fold"<?php if ( isset( $item['use_rule'] ) ) { echo ' open'; } ?>>
			<summary><?php esc_html_e( 'Nutzung & Automatisierung (optional)', 'ps-pen-paper' ); ?></summary>
			<?php ps_pen_paper_render_outside_choice( 'equipment[outside]', $item['outside'] ?? 'inherit' ); ?>
			<?php ps_pen_paper_render_item_use_rule_form( $scope, $item ); ?>
		</details>
		<?php if ( is_wp_error( $policy ) ) : ?>
			<p role="alert"><?php echo esc_html( $policy->get_error_message() ); ?></p>
		<?php elseif ( $policy && '' !== ps_pen_paper_gallery_settings( $policy )['item_tag'] ) : ?>
			<?php $item_tag = ps_pen_paper_gallery_settings( $policy )['item_tag']; ?>
			<input type="hidden" name="equipment[gallery_revision]" value="<?php echo esc_attr( $policy['revision'] ); ?>">
			<label><?php esc_html_e( 'Gegenstandsgrafik aus der Universumsgalerie', 'ps-pen-paper' ); ?>
				<select name="equipment[gallery_image]" data-item-gallery data-gallery-tags="<?php echo esc_attr( wp_json_encode( ps_pen_paper_gallery_settings( $policy )['tags'] ) ); ?>" data-gallery-item-tag="<?php echo esc_attr( $item_tag ); ?>" data-gallery-mismatch="<?php esc_attr_e( 'Die ausgewählte Grafik passt nicht mehr zu den Schlagwörtern oder Slots. Bitte wähle eine passende Grafik oder behalte das vorhandene Bild.', 'ps-pen-paper' ); ?>">
					<option value=""><?php esc_html_e( 'Vorhandenes Bild beibehalten / kein Galeriebild', 'ps-pen-paper' ); ?></option>
					<?php foreach ( $policy['presets'] as $image ) : if ( ! in_array( $item_tag, $image['tags'] ?? array(), true ) ) { continue; } ?>
						<option value="<?php echo esc_attr( $image['asset_id'] ); ?>" data-gallery-image-tags="<?php echo esc_attr( wp_json_encode( $image['tags'] ) ); ?>"><?php echo esc_html( $image['name'] . ' · ' . implode( ', ', $image['tags'] ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<p><?php esc_html_e( 'Die Auswahl zeigt Bilder mit allen Gegenstandsschlagwörtern. Stimmen konfigurierte Schlagwörter mit Kennung oder Typ ausgewählter Slots überein, muss außerdem mindestens eines davon am Bild stehen. Keine automatische Bildauswahl: Die gewählte Grafik wird geschützt kopiert. Bitte nicht gleichzeitig ein Bild hochladen.', 'ps-pen-paper' ); ?></p>
			<p data-item-gallery-empty hidden role="status"><?php esc_html_e( 'Keine passende Galeriegrafik gefunden. Prüfe Schlagwörter und Slotzuordnung oder lade ein eigenes Bild hoch.', 'ps-pen-paper' ); ?></p>
		<?php endif; ?>
		<?php $requirement = $item['requirement'] ?? array( 'field' => '', 'minimum' => '' ); ?>
		<details class="pspp-fold"<?php if ( isset( $item['requirement'] ) ) { echo ' open'; } ?>>
		<summary><?php esc_html_e( 'Wertvoraussetzung (optional)', 'ps-pen-paper' ); ?></summary>
		<fieldset><legend><?php esc_html_e( 'Wertvoraussetzung zum Anlegen oder Verwenden', 'ps-pen-paper' ); ?></legend>
			<label><?php esc_html_e( 'Zahlen- oder Attributfeld', 'ps-pen-paper' ); ?><select name="equipment[requirement][field]"><option value=""><?php esc_html_e( 'Keine Voraussetzung', 'ps-pen-paper' ); ?></option>
				<?php $requirement_fields = array_column( ps_pen_paper_get_rules( $scope->ID )['fields'], null, 'id' ); ?>
				<?php if ( '' !== $requirement['field'] && ( ! isset( $requirement_fields[ $requirement['field'] ] ) || ! in_array( $requirement_fields[ $requirement['field'] ]['type'], array( 'number', 'attribute' ), true ) ) ) : ?>
					<option value="<?php echo esc_attr( $requirement['field'] ); ?>" selected><?php echo esc_html( __( 'Nicht mehr verfügbares Feld:', 'ps-pen-paper' ) . ' ' . $requirement['field'] ); ?></option>
				<?php endif; ?>
				<?php foreach ( $requirement_fields as $field ) : if ( ! in_array( $field['type'], array( 'number', 'attribute' ), true ) ) { continue; } ?>
					<option value="<?php echo esc_attr( $field['id'] ); ?>" <?php selected( $requirement['field'], $field['id'] ); ?>><?php echo esc_html( $field['label'] ); ?></option>
				<?php endforeach; ?>
			</select></label>
			<label><?php esc_html_e( 'Mindestwert', 'ps-pen-paper' ); ?><input type="number" name="equipment[requirement][minimum]" min="-1000000" max="1000000" value="<?php echo esc_attr( $requirement['minimum'] ); ?>"></label>
			<p><?php esc_html_e( 'Der wirksame Wert wird beim Anlegen und beim Verbrauch geprüft. Beim Wechsel zählen weder abgelegte noch neu angelegte Boni. Der Gegenstand kann auch vorher im Inventar liegen.', 'ps-pen-paper' ); ?></p>
		</fieldset>
		</details>
		<label><?php esc_html_e( 'Seltenheitsstufe', 'ps-pen-paper' ); ?><select name="equipment[rarity]" required><option value=""><?php esc_html_e( 'Bitte wählen', 'ps-pen-paper' ); ?></option>
		<?php foreach ( $schema['rarities'] as $key => $entry ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $item['rarity'], $key ); ?>><?php echo esc_html( $entry['label'] ); ?></option><?php endforeach; ?>
		</select></label>
		<label><?php esc_html_e( 'Gegenstandsbindung', 'ps-pen-paper' ); ?><select name="equipment[binding]" required><?php foreach ( ps_pen_paper_item_bindings() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( ps_pen_paper_item_binding( $item ), $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
		<p><?php esc_html_e( 'Die Bindung wird beim Ausgeben im Exemplar festgehalten. Vorlagenänderungen binden oder lösen keine bereits ausgegebenen Gegenstände. Ob und wie handelbare Exemplare übertragen werden dürfen, bestimmt die zuständige Spielleitung in den Handelsregeln.', 'ps-pen-paper' ); ?></p>
		<label><?php esc_html_e( 'Eigenschaften: Bezeichnung | Wert, eine Zeile pro Eigenschaft', 'ps-pen-paper' ); ?><textarea name="equipment[properties]" rows="3"><?php
			$lines = array(); foreach ( $item['properties'] as $key => $value ) { $lines[] = $key . ' | ' . $value; } echo esc_textarea( implode( "\n", $lines ) );
		?></textarea></label>
		<fieldset class="pspp-field"><legend><?php esc_html_e( 'Automatische additive Boni beim Anlegen', 'ps-pen-paper' ); ?></legend>
		<?php $bonus_rules = ps_pen_paper_get_rules( $scope->ID );
		foreach ( $bonus_rules['fields'] as $field ) :
			if ( ! in_array( $field['type'], array( 'number', 'attribute' ), true ) ||
				( ! empty( $bonus_rules['progression'] ) && in_array( $field['id'], array( $bonus_rules['progression']['experience_field'], $bonus_rules['progression']['level_field'] ), true ) ) ) { continue; } ?>
			<label><?php echo esc_html( $field['label'] ); ?><input type="number" min="-1000000" max="1000000" step="1" name="equipment[bonuses][<?php echo esc_attr( $field['id'] ); ?>]" value="<?php echo esc_attr( isset( $item['bonuses'][ $field['id'] ] ) ? $item['bonuses'][ $field['id'] ] : 0 ); ?>"></label>
		<?php endforeach; ?></fieldset>
		<label><?php esc_html_e( 'Gegenstandsgrafik hochladen / ersetzen', 'ps-pen-paper' ); ?><input type="file" name="equipment_image" accept="image/png,image/jpeg,image/webp"></label>
		<p><?php esc_html_e( 'Geschützte PNG-/JPEG-/WebP-Bilder bis 2 MiB und 3000 × 3000 Pixel. Kleine Grafiken bevorzugen. Änderungen gelten nur für spätere Ausgaben, nicht für vorhandene Exemplare.', 'ps-pen-paper' ); ?></p>
		<button type="submit" data-physics-save><?php esc_html_e( 'Gegenstandsvorlage speichern', 'ps-pen-paper' ); ?></button></div>
	</form></details>
	<?php
}

function ps_pen_paper_equipment_edit_access( $campaign, $character, $context, $is_gm, $scope_permission ) {
	if ( is_wp_error( $scope_permission ) ) { return $scope_permission; }
	if ( ! $is_gm && 'gm_only' === ps_pen_paper_character_mode( ps_pen_paper_get_rules( $campaign->ID ) ) ) { return false; }
	if ( 'profile' === $context ) {
		$permission = ps_pen_paper_item_action_permission( $campaign, $context, 'equip', array(), (int) $character->ID );
		if ( is_wp_error( $permission ) ) { return $permission; }
	}
	return true;
}

function ps_pen_paper_equipment_item_graphic( $instance, $source ) {
	if ( empty( $instance['item']['asset_id'] ) ) { return ''; }
	$image = $source ? ps_pen_paper_private_image_data( $source, $instance['item']['asset_id'] ) : ps_pen_paper_equipment_error();
	if ( is_wp_error( $image ) ) { return '<span role="alert">' . esc_html( $image->get_error_message() ) . '</span>'; }
	return '<img class="pspp-equipment-graphic" src="' . esc_attr( $image ) . '" alt="" loading="lazy">';
}

function ps_pen_paper_render_character_loadout( $campaign, $character, $name, $page_id = 0, $context = 'game', $management = null ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_get_character( $campaign, $character->ID ) ) {
		echo '<p role="alert">' . esc_html__( 'Du darfst diesen Charakter nicht ansehen.', 'ps-pen-paper' ) . '</p>';
		return;
	}
	if ( ! in_array( $campaign->post_type, array( 'pspp_campaign', 'pspp_universe' ), true ) || ! ps_pen_paper_community_available() ) {
		ps_pen_paper_render_portrait( $campaign, $character, $name );
		return;
	}
	$gear = ps_pen_paper_gear_state( $character->ID );
	$schema = ps_pen_paper_equipment_schema( $campaign );
	if ( is_wp_error( $gear ) || is_wp_error( $schema ) ) {
		echo '<p role="alert">' . esc_html( ( is_wp_error( $gear ) ? $gear : $schema )->get_error_message() ) . '</p>';
		return;
	}
	if ( null === $management ) { $management = ps_pen_paper_management_view( $page_id ); }
	$is_gm = 'profile' !== $context && $management && ps_pen_paper_can_manage_character_scope( $campaign );
	$scope_permission = ps_pen_paper_require_equipment_character_scope( $campaign, $character, $context );
	$can_edit = true === ps_pen_paper_equipment_edit_access( $campaign, $character, $context, $is_gm, $scope_permission );
	$snapshot = null !== $gear['pending'] ? $gear['pending'] : $gear['active'];
	$columns = array( 'left' => array(), 'right' => array() );
	foreach ( ps_pen_paper_equipment_display_slots( $schema ) as $id => $slot ) {
		if ( ! empty( $slot['hidden'] ) ) { continue; }
		$columns[ ps_pen_paper_equipment_slot_side( $schema, $id ) ][ $id ] = $slot;
	}
	echo '<div class="pspp-character-loadout" data-character-inventory>';
	foreach ( $columns as $side => $slots ) {
		if ( 'right' === $side ) {
			echo '<div class="pspp-loadout-character">';
			$image = ps_pen_paper_portrait_image( $campaign, $character );
			if ( is_wp_error( $image ) ) { echo '<p role="alert">' . esc_html( $image->get_error_message() ) . '</p>'; }
			elseif ( $image ) {
				$portrait = ps_pen_paper_portrait_state( $character->ID );
				$view = is_wp_error( $portrait ) ? $portrait : ( isset( $portrait['active']['view'] ) ? ps_pen_paper_image_view_style( $portrait['active']['view'] ) : '' );
				if ( is_wp_error( $view ) ) { echo '<p role="alert">' . esc_html( $view->get_error_message() ) . '</p>'; }
				else { echo '<img class="pspp-loadout-avatar" src="' . esc_attr( $image ) . '"' . ( $view ? ' style="' . esc_attr( $view ) . '"' : '' ) . ' alt="' . esc_attr( $name ) . '">'; }
			}
			else { echo '<div class="pspp-loadout-avatar pspp-loadout-avatar-empty" aria-hidden="true">' . esc_html( wp_html_excerpt( $name, 1, '' ) ) . '</div><p>' . esc_html__( 'Noch kein Charakterbild', 'ps-pen-paper' ) . '</p>'; }
			echo '<strong>' . esc_html( $name ) . '</strong></div>';
		}
		echo '<ul class="pspp-loadout-slots pspp-loadout-' . esc_attr( $side ) . '">';
		foreach ( $slots as $id => $slot ) {
			$instance_id = isset( $gear['active']['slots'][ $id ] ) ? $gear['active']['slots'][ $id ] : null;
			$instance = $instance_id ? $gear['active']['items'][ $instance_id ] : null;
			echo '<li class="pspp-loadout-slot" data-equipment-slot="' . esc_attr( $id ) . '">';
			if ( $can_edit ) { echo '<details><summary>'; }
			echo '<strong>' . esc_html( $slot['label'] ) . '</strong>';
			echo '<span class="pspp-loadout-icon">';
			if ( $instance && ! empty( $instance['item']['asset_id'] ) ) {
				$source = ps_pen_paper_get_character_scope( $instance['scope_id'] );
				echo ps_pen_paper_equipment_item_graphic( $instance, $source );
			}
			elseif ( ! empty( $slot['asset_id'] ) ) {
				$image = ps_pen_paper_slot_image( $campaign, $slot['asset_id'] );
				if ( is_wp_error( $image ) ) { echo '<span role="alert">' . esc_html( $image->get_error_message() ) . '</span>'; }
				elseif ( $image ) { echo '<img class="pspp-equipment-graphic" src="' . esc_attr( $image ) . '" alt="" loading="lazy">'; }
			}
			echo '</span><span class="pspp-loadout-name">' . esc_html( $instance ? $instance['item']['name'] : __( 'Leer', 'ps-pen-paper' ) ) . '</span>';
			if ( $can_edit ) {
				echo '</summary>';
				$selected = $snapshot['slots'][ $id ] ?? '';
				if ( null !== $gear['pending'] && $selected !== ( $instance_id ?: '' ) ) {
					echo '<p>' . esc_html( sprintf( __( 'Beantragt: %s', 'ps-pen-paper' ),
						$selected ? $snapshot['items'][ $selected ]['item']['name'] : __( 'Leer', 'ps-pen-paper' ) ) ) . '</p>';
				}
				ps_pen_paper_equipment_form_start( $campaign, 'equip_items', $gear['revision'], $page_id, $character->ID );
				foreach ( array_keys( $schema['slots'] ) as $other_id ) {
					if ( $other_id === $id ) { continue; }
					echo '<input type="hidden" name="equipment[slots][' . esc_attr( $other_id ) . ']" value="' . esc_attr( $snapshot['slots'][ $other_id ] ?? '' ) . '">';
				}
				$choices = 0;
				if ( $selected ) {
					echo '<button type="submit" name="equipment[slots][' . esc_attr( $id ) . ']" value="">' . esc_html__( 'Ablegen', 'ps-pen-paper' ) . '</button>';
					++$choices;
				}
				$candidates = array();
				foreach ( $snapshot['items'] as $candidate_id => $candidate ) {
					if ( $candidate_id === $selected || in_array( $candidate_id, $snapshot['slots'], true ) ||
						! ps_pen_paper_item_fits_slot( $candidate['item'], $id, $slot ) ) { continue; }
					$candidates[ $candidate_id ] = $candidate;
				}
				$names = array_count_values( array_column( array_column( $candidates, 'item' ), 'name' ) );
				foreach ( $candidates as $candidate_id => $candidate ) {
					$label = $candidate['item']['name'];
					if ( $names[ $label ] > 1 ) { $label .= ' · ' . substr( $candidate_id, 0, 8 ); }
					$source = ps_pen_paper_get_character_scope( $candidate['scope_id'] );
					echo '<button type="submit" name="equipment[slots][' . esc_attr( $id ) . ']" value="' . esc_attr( $candidate_id ) . '">' .
						'<span class="pspp-choice-icon">' . ps_pen_paper_equipment_item_graphic( $candidate, $source ) . '</span><span>' . esc_html( $label ) . '</span></button>';
					++$choices;
				}
				if ( ! $choices ) { echo '<p>' . esc_html__( 'Keine passenden Gegenstände verfügbar.', 'ps-pen-paper' ) . '</p>'; }
				echo '</form></details>';
			}
			echo '</li>';
		}
		echo '</ul>';
	}
	echo '</div>';
}

function ps_pen_paper_render_character_equipment( $campaign, $character, $page_id, $include_adventures = true, $context = 'game', $management = null, $inventory_only = false ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_get_character( $campaign, $character->ID ) ) { echo '<p role="alert">' . esc_html__( 'Dieser Charakter ist für dich nicht verfügbar.', 'ps-pen-paper' ) . '</p>'; return; }
	if ( ! $inventory_only ) { ps_pen_paper_render_wallet( $campaign, $character, $page_id, $context ); }
	$is_campaign = 'pspp_campaign' === $campaign->post_type;
	if ( ! $is_campaign && 'pspp_universe' !== $campaign->post_type ) { return; }
	if ( ! ps_pen_paper_community_available() ) {
		echo '<p>' . esc_html__( 'Inventar, Guthaben und Ausrüstung sind ohne PS Community inaktiv; gespeicherte Bestände bleiben erhalten.', 'ps-pen-paper' ) . '</p>';
		if ( $is_campaign ) {
			ps_pen_paper_render_character_trade( $campaign, $character, $page_id, $context );
			if ( 'profile' !== $context ) { ps_pen_paper_render_character_transfers( $campaign, $character, $page_id ); }
			if ( $include_adventures ) { ps_pen_paper_render_character_adventures( $campaign, $character, $page_id ); }
		}
		return;
	}
	$gear = ps_pen_paper_gear_state( $character->ID );
	$schema = ps_pen_paper_equipment_schema( $campaign );
	if ( is_wp_error( $gear ) || is_wp_error( $schema ) ) { echo '<p role="alert">' . esc_html__( 'Die Ausrüstung ist nicht verfügbar. Bitte informiere die Spielleitung.', 'ps-pen-paper' ) . '</p>'; return; }
	if ( null === $management ) { $management = ps_pen_paper_management_view( $page_id ); }
	$is_gm = 'profile' !== $context && $management && ps_pen_paper_can_manage_character_scope( $campaign );
	$scope_permission = ps_pen_paper_require_equipment_character_scope( $campaign, $character, $context );
	echo '<div data-character-inventory>';
	echo '<div class="pspp-character-section-heading"><h3>' . esc_html__( 'Inventar & Ausrüstung', 'ps-pen-paper' ) . '</h3><div class="pspp-character-help">';
	ps_pen_paper_catalogue_popup_start( __( 'Hilfe zu Inventar und Ausrüstung', 'ps-pen-paper' ), ps_pen_paper_universe_toolbar_icon( 'help' ) );
	echo '<h3>' . esc_html__( 'Inventar und Ausrüstung', 'ps-pen-paper' ) . '</h3>';
	$slots = array();
	foreach ( $schema['slots'] as $slot ) {
		if ( empty( $slot['hidden'] ) ) { $slots[] = $slot['label']; }
	}
	echo '<p>' . esc_html( $slots
		? sprintf( __( 'Verfügbare Ausrüstungsplätze: %s.', 'ps-pen-paper' ), implode( ', ', $slots ) )
		: __( 'Für diesen Charakter sind keine sichtbaren Ausrüstungsplätze eingerichtet.', 'ps-pen-paper' ) ) . '</p>';
	$mode = ps_pen_paper_character_mode( ps_pen_paper_get_rules( $campaign->ID ) );
	$modes = ps_pen_paper_character_modes();
	if ( isset( $modes[ $mode ] ) ) { echo '<p>' . esc_html( $modes[ $mode ] ) . '.</p>'; }
	else { echo '<p role="alert">' . esc_html__( 'Die Bearbeitungsregel ist nicht verfügbar.', 'ps-pen-paper' ) . '</p>'; }
	echo '<p>' . esc_html__( 'Nur passende Exemplare können angelegt werden. Leere belegte Plätze vor dem Umpacken. Inhalte von Behältern bleiben eigenständig und geben keine zusätzlichen Ausrüstungsboni.', 'ps-pen-paper' ) . '</p>';
	if ( 'profile' === $context ) {
		echo '<p>' . esc_html__( 'Im Profil können für Gegenstände und Plätze zusätzliche Einschränkungen oder Freigaben gelten.', 'ps-pen-paper' ) . '</p>';
	}
	ps_pen_paper_render_context_help_additions( $campaign, 'inventory' );
	echo '<p><a href="' . esc_url( ps_pen_paper_handbook_url( '15-gegenstaende-ausruestung.md' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Mehr im Handbuch', 'ps-pen-paper' ) . '</a></p>';
	echo '</div></details></div></div>';
	echo '<div class="pspp-inventory-grid">';
	foreach ( $gear['active']['items'] as $instance_id => $instance ) {
		$source = ps_pen_paper_get_character_scope( $instance['scope_id'] );
		if ( ! $source ) { echo '<p role="alert">' . esc_html__( 'Der Gegenstandsursprung fehlt.', 'ps-pen-paper' ) . '</p>'; continue; }
		echo '<details class="pspp-inventory-entry"><summary>';
		echo '<span class="pspp-inventory-icon">' . ps_pen_paper_equipment_item_graphic( $instance, $source ) . '</span>';
		echo '<strong>' . esc_html( $instance['item']['name'] ) . '</strong><small>' .
			esc_html( ps_pen_paper_inventory_location_label( $gear['active'], $schema['slots'], $instance_id ) ) . '</small></summary>';
		ps_pen_paper_render_item_card( $instance['item'], $source );
		if ( $is_gm ) {
			ps_pen_paper_equipment_form_start( $campaign, 'set_item_outside', $gear['revision'], $page_id, $character->ID );
			echo '<input type="hidden" name="equipment[instance_id]" value="' . esc_attr( $instance_id ) . '">';
			ps_pen_paper_render_outside_choice( 'equipment[outside]', $instance['item']['outside'] ?? 'inherit' );
			echo '<button>' . esc_html__( 'Profilregel für dieses Exemplar speichern', 'ps-pen-paper' ) . '</button></form>';
		}
		if ( ! is_wp_error( $scope_permission ) && ( $is_campaign || 'profile' === $context ) ) { ps_pen_paper_render_item_use_actions( $campaign, $character, $instance_id, $gear, $page_id, $context, $management ); }
		echo '</details>';
	}
	echo '</div>';
	ps_pen_paper_render_item_effects( $campaign, $character, $gear, $page_id, $context, $management );
	$access = ps_pen_paper_equipment_edit_access( $campaign, $character, $context, $is_gm, $scope_permission );
	if ( is_wp_error( $access ) ) { echo '<p>' . esc_html( $access->get_error_message() ) . '</p>'; }
	$can_edit = true === $access;
	if ( $can_edit ) {
		echo '<details class="pspp-fold"><summary>' . esc_html__( 'Ausrüstung verwalten und umpacken', 'ps-pen-paper' ) . '</summary>';
		ps_pen_paper_equipment_form_start( $campaign, 'equip_items', $gear['revision'], $page_id, $character->ID );
		$snapshot = null !== $gear['pending'] ? $gear['pending'] : $gear['active'];
		foreach ( $schema['slots'] as $slot_id => $slot ) {
			if ( ! empty( $slot['hidden'] ) ) {
				echo '<input type="hidden" name="equipment[slots][' . esc_attr( $slot_id ) . ']" value="' . esc_attr( isset( $snapshot['slots'][ $slot_id ] ) ? $snapshot['slots'][ $slot_id ] : '' ) . '">';
				continue;
			}
			echo '<label>' . esc_html( $slot['label'] ) . '<select name="equipment[slots][' . esc_attr( $slot_id ) . ']"><option value="">' . esc_html__( 'Leer', 'ps-pen-paper' ) . '</option>';
			foreach ( $snapshot['items'] as $instance_id => $instance ) {
				if ( ! ps_pen_paper_item_fits_slot( $instance['item'], $slot_id, $slot ) ) { continue; }
				echo '<option value="' . esc_attr( $instance_id ) . '" ' . selected( isset( $snapshot['slots'][ $slot_id ] ) ? $snapshot['slots'][ $slot_id ] : '', $instance_id, false ) . '>' . esc_html( $instance['item']['name'] . ' · ' . substr( $instance_id, 0, 8 ) ) . '</option>';
			}
			echo '</select></label>';
		}
		ps_pen_paper_render_inventory_move( $snapshot, $schema['slots'], 'equipment' );
		echo '<button type="submit">' . esc_html__( 'Ausrüstung speichern / einreichen', 'ps-pen-paper' ) . '</button></form></details>';
	}
	if ( null !== $gear['pending'] ) {
		echo '<p>' . esc_html__( 'Ausrüstungsfreigabe ausstehend. Die Auswahl oben zeigt den Antrag, nicht die wirksame Belegung.', 'ps-pen-paper' ) . '</p>';
		if ( $is_gm ) {
			ps_pen_paper_equipment_form_start( $campaign, 'review_gear', $gear['revision'], $page_id, $character->ID );
			echo '<button name="equipment[decision]" value="approve">' . esc_html__( 'Ausrüstung freigeben', 'ps-pen-paper' ) . '</button><button name="equipment[decision]" value="reject">' . esc_html__( 'Ausrüstungsantrag verwerfen', 'ps-pen-paper' ) . '</button></form>';
		}
	}
	echo '<dl class="pspp-equipped">';
	foreach ( $schema['slots'] as $id => $slot ) {
		if ( ! empty( $slot['hidden'] ) ) { continue; }
		$name = isset( $gear['active']['slots'][ $id ] ) ? $gear['active']['items'][ $gear['active']['slots'][ $id ] ]['item']['name'] : __( 'Leer', 'ps-pen-paper' );
		echo '<dt>' . esc_html( $slot['label'] ) . '</dt><dd>' . esc_html( $name ) . '</dd>';
	}
	echo '</dl>';
	if ( $is_gm ) {
		if ( $gear['active']['items'] ) {
			echo '<details class="pspp-fold"><summary>' . esc_html__( 'Gegenstände entziehen / entfernen', 'ps-pen-paper' ) . '</summary>';
			ps_pen_paper_equipment_form_start( $campaign, 'remove_items', $gear['revision'], $page_id, $character->ID );
			foreach ( $gear['active']['items'] as $uuid => $instance ) {
				echo '<label class="pspp-check"><input type="checkbox" name="equipment[ids][]" value="' . esc_attr( $uuid ) . '">' .
					esc_html( $instance['item']['name'] . ' · ' . substr( $uuid, 0, 8 ) ) . '</label>';
			}
			echo '<p>' . esc_html__( 'Entfernt ausgewählte Exemplare aus Inventar, wirksamer Ausrüstung und offenem Ausrüstungsantrag. Reservierte Handelsgegenstände bleiben gesperrt. Frühere Vergaben bleiben im Protokoll erhalten.', 'ps-pen-paper' ) . '</p>';
			echo '<label class="pspp-check"><input type="checkbox" name="equipment[confirmation]" value="confirmed" required>' .
				esc_html__( 'Diese Exemplare verbindlich entfernen.', 'ps-pen-paper' ) . '</label><button type="submit">' .
				esc_html__( 'Ausgewählte Exemplare entfernen', 'ps-pen-paper' ) . '</button></form></details>';
		}
		$catalogue = ps_pen_paper_item_catalogue( $campaign );
		if ( is_wp_error( $catalogue ) ) { echo '<p role="alert">' . esc_html( $catalogue->get_error_message() ) . '</p>'; }
		else foreach ( $catalogue as $id => $entry ) {
			ps_pen_paper_equipment_form_start( $campaign, 'grant_item', $gear['revision'], $page_id, $character->ID );
			echo '<input type="hidden" name="equipment[item_id]" value="' . esc_attr( $id ) . '"><input type="hidden" name="equipment[item_revision]" value="' . esc_attr( $entry['revision'] ) . '"><button type="submit">' . esc_html( __( 'Ein Exemplar ausgeben:', 'ps-pen-paper' ) . ' ' . $entry['item']['name'] ) . '</button></form>';
		}
	}
	echo '</div>';
	if ( ! $inventory_only && $is_campaign ) {
		if ( $include_adventures ) { ps_pen_paper_render_character_adventures( $campaign, $character, $page_id ); }
		ps_pen_paper_render_character_trade( $campaign, $character, $page_id, $context );
	}
}

function ps_pen_paper_render_portrait_form( $campaign, $character, $page_id, $profile = false ) {
	if ( 'pspp_campaign' !== $campaign->post_type ) { return; }
	$state = ps_pen_paper_portrait_state( $character->ID );
	if ( is_wp_error( $state ) ) { echo '<p role="alert">' . esc_html( $state->get_error_message() ) . '</p>'; return; }
	echo '<h3>' . esc_html__( 'Charakterporträt', 'ps-pen-paper' ) . '</h3>';
	foreach ( array( 'active' => __( 'Freigegebenes Porträt', 'ps-pen-paper' ), 'pending' => __( 'Porträtantrag', 'ps-pen-paper' ) ) as $key => $label ) {
		$snapshot = $state[ $key ];
		if ( null === $snapshot ) { continue; }
		echo '<p>' . esc_html( $label ) . '</p>';
		if ( $snapshot['asset_id'] ) {
			$image = ps_pen_paper_private_image( $campaign, $snapshot['asset_id'] );
			echo is_wp_error( $image ) ? '<p role="alert">' . esc_html( $image->get_error_message() ) . '</p>' : '<img class="pspp-character-picture" src="' . esc_attr( $image ) . '" alt="' . esc_attr( $label ) . '">';
		} else { echo '<p>' . esc_html__( 'Ohne Bild', 'ps-pen-paper' ) . '</p>'; }
	}
	if ( ! ps_pen_paper_can_edit_portrait( $campaign, $character->ID ) ) { return; }
	$management = ps_pen_paper_management_view( $page_id ) && ! $profile && ps_pen_paper_can_manage_character_scope( $campaign );
	$universe = ps_pen_paper_portrait_policy_scope( $campaign );
	$policy = is_wp_error( $universe ) ? $universe : ( $universe ? ps_pen_paper_character_policy( $universe->ID ) : null );
	if ( is_wp_error( $policy ) ) { echo '<p role="alert">' . esc_html( $policy->get_error_message() ) . '</p>'; return; }
	$upload = $management || ! $policy || $policy['custom_portraits'];
	ps_pen_paper_equipment_form_start( $campaign, 'save_portrait', $state['revision'], $page_id, $character->ID, true );
	if ( $upload ) { echo '<input type="file" name="equipment_image" accept="image/png,image/jpeg,image/webp"><p>' . esc_html__( 'PNG, JPEG oder WebP bis 2 MiB und 3000 × 3000 Pixel. Privat für Besitzer und Spielleitung, kein öffentlicher Benutzeravatar. Spieleränderungen folgen der Charakter-Freigabepolitik; Wertefreigaben bleiben getrennt.', 'ps-pen-paper' ) . '</p>'; }
	$actions = array( 'remove' => __( 'Porträt entfernen / beantragen', 'ps-pen-paper' ) );
	if ( $upload ) { $actions = array( 'upload' => __( 'Porträt einreichen / speichern', 'ps-pen-paper' ) ) + $actions; }
	foreach ( $actions as $key => $label ) { echo '<button name="portrait_action" value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button>'; }
	if ( $management && null !== $state['pending'] ) {
		echo '<button name="portrait_action" value="approve">' . esc_html__( 'Porträt freigeben', 'ps-pen-paper' ) . '</button><button name="portrait_action" value="reject">' . esc_html__( 'Porträtantrag verwerfen', 'ps-pen-paper' ) . '</button>';
	}
	echo '</form>';
}

function ps_pen_paper_render_sheet_style_form( $campaign, $page_id ) {
	$style = ps_pen_paper_sheet_style( $campaign );
	if ( is_wp_error( $style ) ) { echo '<p role="alert">' . esc_html( $style->get_error_message() ) . '</p>'; return; }
	echo '<h3>' . esc_html__( 'Bogenhintergrund der Kampagne', 'ps-pen-paper' ) . '</h3>';
	ps_pen_paper_equipment_form_start( $campaign, 'save_sheet_style', $style['revision'], $page_id, 0, true );
	echo '<input type="file" name="equipment_image" accept="image/png,image/jpeg,image/webp"><p>' . esc_html__( 'Dekoratives Bild für alle eigenen Charakterbögen dieser Kampagne. Es erscheint dezent hinter den Werten, nicht im öffentlichen Profil. PNG/JPEG/WebP bis 2 MiB und 3000 × 3000 Pixel.', 'ps-pen-paper' ) . '</p><button name="sheet_action" value="upload">' . esc_html__( 'Bogenhintergrund speichern', 'ps-pen-paper' ) . '</button><button name="sheet_action" value="remove">' . esc_html__( 'Bogenhintergrund entfernen', 'ps-pen-paper' ) . '</button></form>';
	if ( $style['asset_id'] ) {
		$image = ps_pen_paper_private_image_data( $campaign, $style['asset_id'] );
		if ( is_wp_error( $image ) ) { echo '<p role="alert">' . esc_html( $image->get_error_message() ) . '</p>'; return; }
		ps_pen_paper_equipment_form_start( $campaign, 'save_sheet_style', $style['revision'], $page_id );
		ps_pen_paper_render_image_view_fields( $style['view'] ?? null, $image );
		echo '<button name="sheet_action" value="view">' . esc_html__( 'Bildausschnitt speichern', 'ps-pen-paper' ) . '</button></form>';
	}
}

function ps_pen_paper_render_equipment_history( $kind, $state ) {
	if ( 'game_round' === $kind ) {
		echo '<p>' . esc_html( __( 'Spielrunde:', 'ps-pen-paper' ) . ' ' . $state['round'] . ' · ' . ( $state['active'] ? __( 'Sitzung aktiv', 'ps-pen-paper' ) : __( 'Sitzung beendet', 'ps-pen-paper' ) ) ) . '</p>';
	} elseif ( 'item_action_policy' === $kind ) {
		echo '<p>' . esc_html( __( 'Profilaktionen:', 'ps-pen-paper' ) . ' ' . ( $state['enabled'] ? __( 'Aktiviert', 'ps-pen-paper' ) : __( 'Gesperrt', 'ps-pen-paper' ) ) . ' · ' . __( 'Während aktiver Sitzung:', 'ps-pen-paper' ) . ' ' . ( $state['during_active'] ? __( 'Erlaubt', 'ps-pen-paper' ) : __( 'Gesperrt', 'ps-pen-paper' ) ) . ' · equip: ' . $state['equip'] . ' · use: ' . $state['use'] ) . '</p>';
	} elseif ( 'equipment_schema' === $kind ) {
		foreach ( array( 'slots', 'rarities' ) as $key ) {
			echo '<ul>';
			foreach ( $state[ $key ] as $id => $entry ) { echo '<li>' . esc_html( $id . ' · ' . $entry['label'] . ' · ' . ( 'slots' === $key ? $entry['kind'] : $entry['color'] ) ) . '</li>'; }
			echo '</ul>';
		}
	} elseif ( 'sheet_style_saved' === $kind ) {
		echo '<p>' . esc_html( __( 'Geschütztes Hintergrundbild:', 'ps-pen-paper' ) . ' ' . $state['asset_id'] ) . '</p>';
	} elseif ( 'item_saved' === $kind ) {
		if ( $state['item'] ) {
			echo '<p>' . esc_html( ps_pen_paper_item_bindings()[ ps_pen_paper_item_binding( $state['item'] ) ] ) . '</p>';
			echo '<p>' . esc_html( $state['item']['name'] . ' · ' . $state['item']['kind'] . ' · ' . $state['item']['rarity_label'] ) . '</p><p class="pspp-multiline">' . esc_html( $state['item']['description'] ) . '</p><dl>';
			foreach ( $state['item']['properties'] as $label => $value ) { echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>'; }
			foreach ( $state['item']['bonuses'] as $id => $bonus ) { echo '<dt>' . esc_html( $id ) . '</dt><dd>' . esc_html( $bonus ) . '</dd>'; }
			echo '</dl><p>' . esc_html( __( 'Geschütztes Bild:', 'ps-pen-paper' ) . ' ' . $state['item']['asset_id'] ) . '</p>';
		} else { echo '<p>' . esc_html__( 'Noch keine Vorlage.', 'ps-pen-paper' ) . '</p>'; }
	} else {
		if ( 'gear_saved' === $kind && isset( $state['uses'] ) ) {
			echo '<h5>' . esc_html__( 'Verbrauchsprotokoll', 'ps-pen-paper' ) . '</h5><ul>';
			foreach ( $state['uses']['receipts'] as $uuid => $receipt ) {
				$result = $receipt['result'] ?? null;
				echo '<li>' . esc_html( $uuid . ' · ' . $receipt['context'] . ' · ' . $receipt['outcome'] . ' · ' . __( 'Spielrunde:', 'ps-pen-paper' ) . ' ' . $receipt['round'] . ( null !== $receipt['total'] ? ' · ' . $receipt['total'] . ( $result ? ' · ' . $result['label'] . ' (' . $result['min'] . '–' . $result['max'] . ')' : ' ≥ ' . $receipt['threshold'] ) : '' ) );
				if ( $result && '' !== $result['text'] ) { echo '<p class="pspp-multiline">' . esc_html( $result['text'] ) . '</p>'; }
				echo '</li>';
			}
			foreach ( $state['uses']['effects'] as $effect ) { echo '<li>' . esc_html( $effect['name'] . ' · ' . ( $effect['temporary'] ? ( $effect['ended'] ? __( 'Beendet', 'ps-pen-paper' ) : __( 'Temporär aktiv', 'ps-pen-paper' ) ) : __( 'Dauerhaft angewendet', 'ps-pen-paper' ) ) ) . '<ul>'; foreach ( $effect['deltas'] as $id => $delta ) { echo '<li>' . esc_html( $id . ': ' . $delta ) . '</li>'; } echo '</ul></li>'; }
			echo '</ul>';
		}
		foreach ( array( 'active' => __( 'Gültiger Stand', 'ps-pen-paper' ), 'pending' => __( 'Antrag', 'ps-pen-paper' ) ) as $key => $label ) {
			echo '<h5>' . esc_html( $label ) . '</h5>';
			$snapshot = $state[ $key ];
			if ( null === $snapshot ) { echo '<p>' . esc_html__( 'Kein Antrag', 'ps-pen-paper' ) . '</p>'; continue; }
			if ( 'portrait_saved' === $kind ) { echo '<p>' . esc_html( __( 'Geschütztes Porträt:', 'ps-pen-paper' ) . ' ' . $snapshot['asset_id'] ) . '</p>'; continue; }
			echo '<ul>';
			foreach ( $snapshot['items'] as $id => $instance ) {
				echo '<li>' . esc_html( $instance['item']['name'] . ' · ' . $id . ' · ' . __( 'Vorlagenrevision:', 'ps-pen-paper' ) . ' ' . $instance['revision'] ) . '<ul>';
				echo '<li>' . esc_html( ps_pen_paper_item_bindings()[ ps_pen_paper_item_binding( $instance['item'] ) ] ) . '</li>';
				if ( isset( $instance['item']['outside'] ) ) { echo '<li>' . esc_html( __( 'Profilregel:', 'ps-pen-paper' ) . ' ' . $instance['item']['outside'] ) . '</li>'; }
				foreach ( $instance['item']['bonuses'] as $field_id => $bonus ) { echo '<li>' . esc_html( $field_id . ': ' . $bonus ) . '</li>'; }
				echo '</ul></li>';
			}
			foreach ( $snapshot['slots'] as $id => $instance_id ) { echo '<li>' . esc_html( $id . ': ' . $snapshot['items'][ $instance_id ]['item']['name'] ) . '</li>'; }
			echo '</ul>';
		}
	}
}
