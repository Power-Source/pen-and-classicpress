<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_npc_url( $scope, $page_id, $id = 0 ) {
	$url = 'pspp_universe' === $scope->post_type ? ps_pen_paper_universe_url( $scope->ID, $page_id, 0, 'bestiary' )
		: ( $page_id ? ps_pen_paper_game_url( $page_id, $scope->ID ) : ps_pen_paper_admin_url( $scope->ID ) );
	return add_query_arg( $id ? array( 'pspp_npc' => $id ) : array( 'pspp_npcs' => 1 ), $url ) . ( 'pspp_universe' === $scope->post_type ? '#pspp-npcs' : '#pspp-folio' );
}

function ps_pen_paper_handle_npc_action( $operation ) {
	$scope_id = ps_pen_paper_posted_id( 'campaign_id' );
	$page_id = ps_pen_paper_posted_id( 'pspp_frontend_page' );
	check_admin_referer( 'pspp_campaign_' . $scope_id );
	$scope = ps_pen_paper_get_character_scope( $scope_id );
	if ( ! ps_pen_paper_can_read_npcs( $scope ) || ! ps_pen_paper_can_manage_character_scope( $scope ) ||
		( isset( $_POST['pspp_frontend_page'] ) && ! ps_pen_paper_frontend_page( $page_id ) ) ) {
		ps_pen_paper_fail( __( 'Diese Figurenverwaltung ist für dich nicht verfügbar.', 'ps-pen-paper' ) );
	}
	$id = ps_pen_paper_posted_id( 'npc_id' );
	$table = ps_pen_paper_workshop_post_context( $scope );
	if ( is_wp_error( $table ) ) { ps_pen_paper_catalogue_ajax_error( $table ); }
	$revision = ps_pen_paper_posted_text( 'npc_revision' );
	if ( in_array( $operation, array( 'save_npc', 'submit_universe_npc' ), true ) ) {
		if ( 'complete' !== ps_pen_paper_posted_text( 'npc_complete' ) ) { ps_pen_paper_fail( __( 'Das Figurenformular wurde nicht vollständig übertragen.', 'ps-pen-paper' ) ); }
		$path = null;
		if ( isset( $_FILES['npc_image'] ) ) {
			$file = $_FILES['npc_image'];
			if ( ! is_array( $file ) || ! isset( $file['error'] ) ||
				( UPLOAD_ERR_NO_FILE !== $file['error'] && ( UPLOAD_ERR_OK !== $file['error'] || ! isset( $file['tmp_name'] ) || ! is_string( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) ) ) {
				ps_pen_paper_fail( __( 'Das Figurenbild wurde nicht vollständig hochgeladen.', 'ps-pen-paper' ) );
			}
			if ( UPLOAD_ERR_OK === $file['error'] ) { $path = $file['tmp_name']; }
		}
		$input = isset( $_POST['npc'] ) ? wp_unslash( $_POST['npc'] ) : null;
		$result = 'submit_universe_npc' === $operation
			? ps_pen_paper_submit_universe_npc( $scope, $input, ps_pen_paper_posted_id( 'universe_id' ),
				ps_pen_paper_posted_text( 'universe_epoch' ), ps_pen_paper_posted_text( 'npc_policy_revision' ), $path )
			: ps_pen_paper_save_npc( $scope, $id, $input, $revision, $path );
		if ( ! is_wp_error( $result ) && 'save_npc' === $operation ) { $id = $result; }
	} elseif ( 'approve_npc' === $operation ) {
		$result = ps_pen_paper_review_npc( $scope, $id, $revision, ps_pen_paper_posted_text( 'npc_confirmation' ) );
	} else {
		$result = ps_pen_paper_transfer_npc( $scope, $id, $revision, ps_pen_paper_posted_text( 'npc_confirmation' ), 'offer_npc' === $operation );
		if ( ! is_wp_error( $result ) && 'copy_npc' === $operation ) { $id = $result; }
	}
	if ( is_wp_error( $result ) ) { ps_pen_paper_catalogue_ajax_error( $result ); }
	$notices = array( 'save_npc' => 'npc_saved', 'submit_universe_npc' => 'npc_submitted', 'offer_npc' => 'npc_offered', 'copy_npc' => 'npc_copied', 'approve_npc' => 'npc_approved' );
	$url = add_query_arg( 'pspp_notice', $notices[ $operation ], ps_pen_paper_npc_url( $scope, $page_id, $id ) );
	if ( $table && 'save_npc' === $operation ) { $url = ps_pen_paper_workshop_return_url( $table, $scope, 'npc', $id, $page_id ); }
	if ( wp_doing_ajax() && 'pspp_save_catalogue' === ps_pen_paper_posted_text( 'action' ) ) { wp_send_json_success( array( 'redirect' => $url ) ); }
	wp_safe_redirect( $url );
	exit;
}

function ps_pen_paper_render_npc_card( $scope, $state, $campaign = null, $historical = false ) {
	if ( ! ps_pen_paper_can_read_npcs( $scope, $campaign ) || ( 'proposed' === $state['status'] && ! ps_pen_paper_can_manage_universe( $scope ) ) ) { return; }
	$npc = $state['npc'];
	?>
	<article class="pspp-npc-card">
		<h4><?php echo esc_html( $npc['name'] . ' · ' . ps_pen_paper_npc_kinds()[ $npc['kind'] ] ); ?></h4>
		<?php ps_pen_paper_render_entity_wiki_link( $npc ); ?>
		<p><?php echo esc_html( ps_pen_paper_npc_statuses()[ $state['status'] ] ); ?></p>
		<?php if ( isset( $npc['level'] ) ) : ?><p><?php echo esc_html( __( 'Stufe:', 'ps-pen-paper' ) . ' ' . $npc['level'] ); ?></p><?php endif; ?>
		<p class="pspp-multiline"><?php echo esc_html( $npc['description'] ); ?></p>
		<?php if ( ! empty( $npc['loot_table_id'] ) ) : ?>
			<?php if ( $historical ) : ?><p><?php esc_html_e( 'Eine Beutetabelle war zugeordnet.', 'ps-pen-paper' ); ?></p>
			<?php else : ?><p><a href="<?php echo esc_url( ps_pen_paper_loot_url( $campaign ?: $scope, ps_pen_paper_is_frontend_page() ? get_queried_object_id() : 0, $npc['loot_table_id'] ) ); ?>"><?php esc_html_e( 'Zugeordnete Beutetabelle öffnen', 'ps-pen-paper' ); ?></a></p><?php endif; ?>
		<?php endif; ?>
		<?php if ( $npc['asset_id'] ) :
			$image = ps_pen_paper_private_image_data( $scope, $npc['asset_id'] );
			if ( is_wp_error( $image ) ) : ?><p role="alert"><?php echo esc_html( $image->get_error_message() ); ?></p>
			<?php else : ?><img src="<?php echo esc_attr( $image ); ?>" alt="<?php echo esc_attr( $npc['name'] ); ?>" loading="lazy"><?php endif;
		endif; ?>
		<?php $current_values = ps_pen_paper_npc_effective_values( $npc );
		if ( is_wp_error( $current_values ) ) { echo '<p role="alert">' . esc_html( $current_values->get_error_message() ) . '</p>'; $current_values = array(); }
		foreach ( array( 'properties' => __( 'Eigenschaften', 'ps-pen-paper' ), 'values' => __( 'Werte', 'ps-pen-paper' ) ) as $key => $label ) :
			$fields = 'values' === $key ? $current_values : $npc[ $key ]; if ( ! $fields ) { continue; } ?>
			<h5><?php echo esc_html( $label ); ?></h5><dl><?php foreach ( $fields as $field ) : ?><dt><?php echo esc_html( $field['label'] ); ?></dt><dd><?php echo esc_html( $field['value'] ); ?></dd><?php endforeach; ?></dl>
		<?php endforeach; ?>
		<?php if ( '' !== $npc['secret'] ) : ?><p class="pspp-multiline"><strong><?php esc_html_e( 'Geheimnisse – nur Spielleitung', 'ps-pen-paper' ); ?></strong><br><?php echo esc_html( $npc['secret'] ); ?></p><?php endif; ?>
		<?php if ( $state['source'] ) : ?><p><?php echo esc_html( __( 'Übernommener Vorlagenstand:', 'ps-pen-paper' ) . ' #' . $state['source']['record_id'] . ' · ' . __( 'Revision', 'ps-pen-paper' ) . ' ' . $state['source']['revision'] ); ?></p><?php endif; ?>
	</article>
	<?php
}

function ps_pen_paper_render_npc_confirmation( $scope, $page_id, $id, $state, $operation, $label, $notice ) {
	ps_pen_paper_form_start( $operation, 'pspp_campaign_' . $scope->ID, $scope->ID, $page_id );
	?>
		<input type="hidden" name="npc_id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="npc_revision" value="<?php echo esc_attr( $state['revision'] ); ?>">
		<label class="pspp-check"><input type="checkbox" name="npc_confirmation" value="confirmed" required><?php echo esc_html( $notice ); ?></label>
		<button type="submit"><?php echo esc_html( $label ); ?></button>
	</form>
	<?php
}

function ps_pen_paper_render_npc_editor( $scope, $page_id, $id, $state, $submission_campaign = null, $table_id = 0 ) {
	$universe_scope = 'pspp_universe' === $scope->post_type;
	$npc = $state['npc'] ?: array( 'kind' => 'npc', 'name' => '', 'description' => '', 'secret' => '', 'properties' => array(), 'values' => array(), 'scene_id' => 0, 'asset_id' => 0 );
	$policy_scope = ps_pen_paper_portrait_policy_scope( $scope );
	$policy = is_wp_error( $policy_scope ) ? $policy_scope : ( $policy_scope ? ps_pen_paper_character_policy( $policy_scope->ID ) : null );
	?>
	<h3><?php echo esc_html( $id ? __( 'Figur bearbeiten', 'ps-pen-paper' ) : __( 'Figur anlegen', 'ps-pen-paper' ) ); ?></h3>
	<?php if ( $id ) { ps_pen_paper_render_source_wiki_link( $scope, 'npc:' . $id ); } ?>
	<?php 	$form_scope = $submission_campaign ?: $scope;
	ps_pen_paper_form_start( $submission_campaign ? 'submit_universe_npc' : 'save_npc', 'pspp_campaign_' . $form_scope->ID, $form_scope->ID, $page_id, true ); ?>
		<?php if ( $table_id ) { echo '<input type="hidden" name="pspp_table_id" value="' . esc_attr( $table_id ) . '">'; } ?>
		<input type="hidden" name="npc_id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="npc_revision" value="<?php echo esc_attr( $state['revision'] ); ?>">
		<?php if ( $submission_campaign ) :
			$epoch = ps_pen_paper_scope_epoch( $scope->ID );
			if ( is_wp_error( $epoch ) || is_wp_error( $policy ) || ! $policy ) {
				echo '<p role="alert">' . esc_html( is_wp_error( $epoch ) ? $epoch->get_error_message() : ( is_wp_error( $policy ) ? $policy->get_error_message() : __( 'Die Universumsvorgaben sind nicht verfügbar.', 'ps-pen-paper' ) ) ) . '</p></form>';
				return;
			}
			?>
			<input type="hidden" name="universe_id" value="<?php echo esc_attr( $scope->ID ); ?>">
			<input type="hidden" name="universe_epoch" value="<?php echo esc_attr( $epoch ); ?>">
			<input type="hidden" name="npc_policy_revision" value="<?php echo esc_attr( $policy['revision'] ); ?>">
			<p><?php echo esc_html( 'direct' === ( $policy['npc_creation'] ?? 'approval' )
				? __( 'Die Vorlage wird direkt im Universumsbestiarium angelegt. Auch Geheimnisse werden mit der Universumsleitung geteilt.', 'ps-pen-paper' )
				: __( 'Die Vorlage wird der Universumsleitung zur Freigabe vorgeschlagen. Auch Geheimnisse werden dabei geteilt.', 'ps-pen-paper' ) ); ?></p>
		<?php endif; ?>
		<div data-physics-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-physics-ajax-action="pspp_save_catalogue" data-physics-network-error="<?php esc_attr_e( 'Die Antwort konnte nicht empfangen werden. Prüfe vor einem erneuten Versuch, ob der Eintrag gespeichert wurde.', 'ps-pen-paper' ); ?>">
		<?php ps_pen_paper_render_physics_save_errors(); ?>
		<?php ps_pen_paper_render_entity_wiki( $scope, $npc, 'npc' ); ?>
		<?php ps_pen_paper_render_entity_slots( $npc, 'npc' ); ?>
		<label><?php esc_html_e( 'Figurenart', 'ps-pen-paper' ); ?><select name="npc[kind]"><?php foreach ( ps_pen_paper_npc_kinds() as $key => $label ) : ?><option value="<?php echo esc_attr( $key ); ?>" <?php selected( $npc['kind'], $key ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></label>
		<label><?php esc_html_e( 'Name der Figur', 'ps-pen-paper' ); ?><input type="text" name="npc[name]" maxlength="200" value="<?php echo esc_attr( $npc['name'] ); ?>" required></label>
		<?php if ( isset( $npc['entry_tag'] ) ) : ?><p><?php echo esc_html( __( 'Eintrags-Tag:', 'ps-pen-paper' ) . ' ' . $npc['entry_tag'] ); ?></p><?php endif; ?>
		<?php if ( $universe_scope ) : ?><p><?php esc_html_e( 'Der Name muss im Universumskatalog eindeutig sein, auch gegenüber Gegenständen. Ähnliche Schreibweisen können dieselbe Kennung ergeben.', 'ps-pen-paper' ); ?></p><?php endif; ?>
		<?php if ( $id && ( $name_warning = ps_pen_paper_catalogue_existing_name_warning( $scope, $npc['name'] ) ) ) : ?><p role="alert"><?php echo esc_html( $name_warning ); ?></p><?php endif; ?>
		<label><?php esc_html_e( 'Stufe der Figur (optional)', 'ps-pen-paper' ); ?><input type="number" name="npc[level]" min="0" max="1000000" step="1" value="<?php echo esc_attr( $npc['level'] ?? '' ); ?>"></label>
		<p><?php esc_html_e( 'Die Figurenstufe ist unabhängig vom Charakterfortschritt. Sie verändert nur Werte mit einer unten konfigurierten Stufenentwicklung; Bild und Beute ändern sich nicht automatisch.', 'ps-pen-paper' ); ?></p>
		<label><?php esc_html_e( 'Beschreibung / Vita', 'ps-pen-paper' ); ?><textarea name="npc[description]" rows="4" maxlength="20000"><?php echo esc_textarea( $npc['description'] ); ?></textarea></label>
		<label><?php esc_html_e( 'Geheimnisse der Figur – nur Spielleitung', 'ps-pen-paper' ); ?><textarea name="npc[secret]" rows="3" maxlength="20000"><?php echo esc_textarea( $npc['secret'] ); ?></textarea></label>
		<?php if ( is_wp_error( $policy ) ) : ?><p role="alert"><?php echo esc_html( $policy->get_error_message() ); ?></p>
		<?php else : ?>
			<label><?php esc_html_e( 'Schlagwörter (durch Komma getrennt)', 'ps-pen-paper' ); ?><input name="npc[tags]" value="<?php echo esc_attr( implode( ', ', $npc['tags'] ?? array() ) ); ?>"></label>
			<?php if ( $policy ) : ?><p><?php echo esc_html( __( 'Im Universum verfügbare Schlagwörter:', 'ps-pen-paper' ) . ' ' . implode( ', ', ps_pen_paper_gallery_settings( $policy )['tags'] ) ); ?></p><?php endif; ?>
		<?php endif; ?>
		<?php if ( ! is_wp_error( $policy ) ) { ps_pen_paper_render_catalogue_categories( $policy, 'npc', $npc['categories'] ?? array(), 'npc' ); } ?>
		<?php foreach ( array( 'properties' => __( 'Eigenschaften: je Zeile Bezeichnung | Text', 'ps-pen-paper' ), 'values' => __( 'Werte: je Zeile Bezeichnung | ganze Zahl', 'ps-pen-paper' ) ) as $key => $label ) :
			$lines = array(); foreach ( $npc[ $key ] as $field ) { $lines[] = $field['label'] . ' | ' . $field['value']; } ?>
			<label><?php echo esc_html( $label ); ?><textarea name="npc[<?php echo esc_attr( $key ); ?>]" rows="4" maxlength="20000"><?php echo esc_textarea( implode( "\n", $lines ) ); ?></textarea></label>
		<?php endforeach; ?>
		<details class="pspp-fold"<?php if ( ! empty( $npc['level_growth'] ) || ! empty( $npc['level_steps'] ) ) { echo ' open'; } ?>>
		<summary><?php esc_html_e( 'Stufenentwicklung & Charaktervorlagen (optional)', 'ps-pen-paper' ); ?></summary>
		<fieldset><legend><?php esc_html_e( 'Stufenentwicklung der Werte (optional)', 'ps-pen-paper' ); ?></legend>
			<p><?php esc_html_e( 'Die oben eingetragenen Werte gelten auf Stufe 0. Zuwächse gelten pro Stufe; ein Stufenwert ersetzt ab dieser Stufe den bisherigen Wert, danach gelten weitere Zuwächse ab dort. Die Bezeichnung muss einem Wert oben entsprechen. Zum Entfernen der Figurenstufe zuerst beide Listen leeren.', 'ps-pen-paper' ); ?></p>
			<?php $growth_lines = array(); foreach ( $npc['level_growth'] ?? array() as $row ) { $growth_lines[] = $row['label'] . ' | ' . $row['amount']; } ?>
			<label><?php esc_html_e( 'Zuwachs: je Zeile Wert | Änderung pro Stufe', 'ps-pen-paper' ); ?><textarea name="npc[level_growth]" rows="3" maxlength="20000"><?php echo esc_textarea( implode( "\n", $growth_lines ) ); ?></textarea></label>
			<?php $step_lines = array(); foreach ( $npc['level_steps'] ?? array() as $row ) { $step_lines[] = $row['level'] . ' | ' . $row['label'] . ' | ' . $row['value']; } ?>
			<label><?php esc_html_e( 'Stufenwerte: je Zeile Stufe | Wert | fester Wert', 'ps-pen-paper' ); ?><textarea name="npc[level_steps]" rows="3" maxlength="20000"><?php echo esc_textarea( implode( "\n", $step_lines ) ); ?></textarea></label>
		</fieldset>
		<?php if ( $universe_scope ) : $rules = ps_pen_paper_get_rules( $scope->ID ); ?>
			<fieldset><legend><?php esc_html_e( 'Startwerte für spielbare Vorlagen', 'ps-pen-paper' ); ?></legend>
				<p><?php esc_html_e( 'Nur bei Figurenart „Spielbare Vorlage“: ausgefüllte Werte werden bei der Charaktererstellung übernommen. Verteilungspunkte und Fortschrittsfelder bleiben unverändert.', 'ps-pen-paper' ); ?></p>
				<?php foreach ( $rules['fields'] as $field ) :
					if ( ! in_array( $field['type'], array( 'number', 'attribute' ), true ) || in_array( $field['id'], $rules['allocation']['fields'] ?? array(), true ) ||
						( ! empty( $rules['progression'] ) && in_array( $field['id'], array( $rules['progression']['experience_field'], $rules['progression']['level_field'] ), true ) ) ) { continue; } ?>
					<label><?php echo esc_html( $field['label'] ); ?><input type="number" name="npc[character_values][<?php echo esc_attr( $field['id'] ); ?>]" min="<?php echo esc_attr( $field['min'] ); ?>" max="<?php echo esc_attr( $field['max'] ); ?>" value="<?php echo esc_attr( $npc['character_values'][ $field['id'] ] ?? '' ); ?>"></label>
				<?php endforeach; ?>
				<?php
				$fields = array_column( $rules['fields'], null, 'id' );
				foreach ( $npc['character_values'] ?? array() as $field_id => $value ) :
					$field = $fields[ $field_id ] ?? null;
					if ( $field && in_array( $field['type'], array( 'number', 'attribute' ), true ) &&
						! in_array( $field_id, $rules['allocation']['fields'] ?? array(), true ) &&
						( empty( $rules['progression'] ) || ! in_array( $field_id, array( $rules['progression']['experience_field'], $rules['progression']['level_field'] ), true ) ) ) { continue; }
					?>
					<label class="pspp-check"><input type="checkbox" name="npc[remove_character_values][]" value="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( __( 'Nicht mehr passender Startwert ausdrücklich entfernen:', 'ps-pen-paper' ) . ' ' . ( $field['label'] ?? $field_id ) . ' (' . $value . ')' ); ?></label>
				<?php endforeach; ?>
				<input type="hidden" name="npc[character_values_complete]" value="complete">
			</fieldset>
		<?php endif; ?>
		</details>
		<?php if ( ! $universe_scope ) : ?>
			<label><?php esc_html_e( 'Szenenverknüpfung', 'ps-pen-paper' ); ?><select name="npc[scene_id]"><option value="0"><?php esc_html_e( 'Keine', 'ps-pen-paper' ); ?></option>
			<?php foreach ( get_posts( array( 'post_type' => 'pspp_scene', 'post_status' => 'private', 'post_parent' => $scope->ID, 'posts_per_page' => -1 ) ) as $scene_post ) :
				$scene = ps_pen_paper_get_scene( $scope, $scene_post->ID );
				if ( is_wp_error( $scene ) ) { echo '<option disabled>' . esc_html( $scene->get_error_message() ) . '</option>'; continue; }
				?><option value="<?php echo esc_attr( $scene_post->ID ); ?>" <?php selected( $npc['scene_id'], $scene_post->ID ); ?>><?php echo esc_html( $scene['draft']['title'] ); ?></option>
			<?php endforeach; ?></select></label>
		<?php else : ?><input type="hidden" name="npc[scene_id]" value="0"><?php endif; ?>
		<?php $loot_tables = ps_pen_paper_loot_tables( $submission_campaign ?: $scope ); ?>
		<label><?php esc_html_e( 'Beutetabelle (optional, nur Vorschlag)', 'ps-pen-paper' ); ?><select name="npc[loot_table_id]"><option value="0"><?php esc_html_e( 'Keine', 'ps-pen-paper' ); ?></option>
		<?php if ( is_wp_error( $loot_tables ) ) : ?><option disabled><?php echo esc_html( $loot_tables->get_error_message() ); ?></option>
		<?php else : foreach ( $loot_tables as $loot_id => $loot_table ) :
			$loot_post = $submission_campaign ? ps_pen_paper_record_post( $loot_id ) : null;
			if ( $submission_campaign && ( ! $loot_post || (int) $loot_post->post_parent !== (int) $scope->ID ) ) { continue; }
			?><option value="<?php echo esc_attr( $loot_id ); ?>" <?php selected( $npc['loot_table_id'] ?? 0, $loot_id ); ?>><?php echo esc_html( $loot_table['table']['name'] ); ?></option><?php endforeach; endif; ?>
		</select></label>
		<p><?php esc_html_e( 'Universumstabellen bleiben bei der Übernahme verknüpft; eine kampagneneigene Tabelle wird beim Vorschlag ans Universum nicht übernommen.', 'ps-pen-paper' ); ?></p>
		<label><?php esc_html_e( 'Geschütztes Figurenbild (optional)', 'ps-pen-paper' ); ?><input type="file" name="npc_image" accept="image/png,image/jpeg,image/webp"></label>
		<p><?php esc_html_e( 'PNG, JPEG oder WebP bis 2 MiB und 3000 × 3000 Pixel. Keine öffentliche Mediathek-URL.', 'ps-pen-paper' ); ?></p>
		<?php if ( $npc['asset_id'] ) : ?><label class="pspp-check"><input type="checkbox" name="npc[remove_image]" value="1"><?php esc_html_e( 'Figurenbild entfernen (nicht gleichzeitig ein neues hochladen)', 'ps-pen-paper' ); ?></label><?php endif; ?>
		<?php if ( $id && ! $submission_campaign && ps_pen_paper_community_available() ) :
			$inventory = $npc['inventory'] ?? array( 'items' => array(), 'slots' => array() ); ?>
			<details class="pspp-fold"><summary><?php esc_html_e( 'Inventar & Slotbelegung', 'ps-pen-paper' ); ?></summary>
			<?php ps_pen_paper_render_inventory_move( $inventory, $npc['slots'] ?? array(), 'npc' ); ?>
			<?php foreach ( $inventory['items'] as $uuid => $instance ) : ?>
				<p><?php echo esc_html( $instance['item']['name'] . ' · ' . substr( $uuid, 0, 8 ) . ' · ' .
					ps_pen_paper_inventory_location_label( $inventory, $npc['slots'] ?? array(), $uuid ) ); ?>
					<button type="submit" name="npc[remove_inventory_item]" value="<?php echo esc_attr( $uuid ); ?>"><?php esc_html_e( 'Exemplar entfernen', 'ps-pen-paper' ); ?></button></p>
			<?php endforeach; ?>
			<?php $catalogue = ps_pen_paper_item_catalogue( $scope );
			if ( is_wp_error( $catalogue ) ) : echo '<p role="alert">' . esc_html( $catalogue->get_error_message() ) . '</p>';
			else : ?>
				<label><?php esc_html_e( 'Ein Exemplar ausgeben (beim Speichern)', 'ps-pen-paper' ); ?><select name="npc[grant_inventory_item]"><option value=""><?php esc_html_e( 'Keine Ausgabe', 'ps-pen-paper' ); ?></option>
				<?php foreach ( $catalogue as $item_id => $entry ) : ?><option value="<?php echo esc_attr( $item_id . ':' . $entry['revision'] ); ?>"><?php echo esc_html( $entry['item']['name'] ); ?></option><?php endforeach; ?>
				</select></label>
			<?php endif; ?>
			</details>
		<?php endif; ?>
		<input type="hidden" name="npc_complete" value="complete">
		<button type="submit" data-physics-save><?php esc_html_e( 'Figur speichern', 'ps-pen-paper' ); ?></button></div>
	</form>
	<?php
}

function ps_pen_paper_render_npcs( $scope, $page_id ) {
	if ( ! ps_pen_paper_can_read_npcs( $scope ) || ! ps_pen_paper_can_manage_character_scope( $scope ) ) { return; }
	$records = ps_pen_paper_npc_records( $scope );
	$id = ps_pen_paper_frontend_id( 'pspp_npc' );
	$open = ps_pen_paper_frontend_id( 'pspp_npcs' );
	$state = is_wp_error( $id ) ? $id : ( $id ? ps_pen_paper_get_npc( $scope, $id ) : ps_pen_paper_npc_default( $scope ) );
	if ( is_wp_error( $records ) || is_wp_error( $state ) || is_wp_error( $open ) ) { echo '<p role="alert">' . esc_html__( 'Die Figurenverwaltung konnte nicht geladen werden. Bitte prüfe die Auswahl.', 'ps-pen-paper' ) . '</p>'; return; }
	$universe_scope = 'pspp_universe' === $scope->post_type;
	$reload_url = ps_pen_paper_npc_url( $scope, $page_id, $id );
	$reload_args = array();
	wp_parse_str( wp_parse_url( $reload_url, PHP_URL_QUERY ), $reload_args );
	?>
	<section id="pspp-npcs" class="pspp-npcs">
	<h2><?php echo esc_html( $universe_scope ? __( 'Bestiarium', 'ps-pen-paper' ) : __( 'Gegner & NPCs', 'ps-pen-paper' ) ); ?></h2>
	<p><?php esc_html_e( 'Private Figuren mit freien Eigenschaften und Werten. Personenkarten bleiben erzählerische Notizen. Kein festes Kampfsystem, keine automatische Beutevergabe und keine automatische Veröffentlichung im Wiki.', 'ps-pen-paper' ); ?></p>
	<details class="pspp-fold"<?php if ( $id || $open ) { echo ' open'; } ?>>
		<summary><?php esc_html_e( 'Figuren und Vorlagen verwalten', 'ps-pen-paper' ); ?></summary>
		<form method="get" action="<?php echo esc_url( $reload_url ); ?>">
			<?php foreach ( $reload_args as $key => $value ) : ?><input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>"><?php endforeach; ?>
			<?php // A new query prevents fragment-only navigation without a document request. ?>
			<input type="hidden" name="pspp_npc_reload" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>">
			<button type="submit"><?php esc_html_e( 'Figuren und Vorlagen neu laden', 'ps-pen-paper' ); ?></button>
		</form>
		<?php
		$gallery_scope = ps_pen_paper_portrait_policy_scope( $scope );
		$gallery_policy = is_wp_error( $gallery_scope ) ? $gallery_scope : ( $gallery_scope ? ps_pen_paper_character_policy( $gallery_scope->ID ) : null );
		if ( is_wp_error( $gallery_policy ) ) { echo '<p role="alert">' . esc_html( $gallery_policy->get_error_message() ) . '</p>'; }
		else {
			echo '<section data-catalogue-gallery>';
			$filter_tags = $gallery_policy ? ps_pen_paper_gallery_settings( $gallery_policy )['tags'] : array();
			$filter_categories = $gallery_policy ? ps_pen_paper_catalogue_categories( $gallery_policy, 'npc' ) : array();
			foreach ( $records as $record ) { $filter_tags = array_merge( $filter_tags, ps_pen_paper_entity_tags( $record['npc'] ) ); $filter_categories = array_merge( $filter_categories, ps_pen_paper_entity_tags( $record['npc'], 'categories' ) ); }
			ps_pen_paper_catalogue_filters( array_values( array_unique( $filter_tags ) ), ps_pen_paper_npc_kinds(), array_values( array_unique( $filter_categories ) ) );
			echo '<div class="pspp-catalogue-grid">';
			foreach ( $records as $record_id => $record ) {
				$entry = $record['npc'];
				ps_pen_paper_catalogue_entry_start( $entry['name'], $entry['description'], $entry['kind'], ps_pen_paper_entity_tags( $entry ), $scope, $entry['asset_id'], '', ps_pen_paper_entity_tags( $entry, 'categories' ) );
				ps_pen_paper_catalogue_popup_start( __( 'Details und Bearbeitung', 'ps-pen-paper' ) );
				ps_pen_paper_render_npc_card( $scope, $record );
				ps_pen_paper_render_npc_editor( $scope, $page_id, $record_id, $record );
				if ( 'proposed' === $record['status'] ) {
					ps_pen_paper_render_npc_confirmation( $scope, $page_id, $record_id, $record, 'approve_npc', __( 'Aufnahme ins Universum bestätigen', 'ps-pen-paper' ), __( 'Diesen gespeicherten Stand als Universumsvorlage freigeben.', 'ps-pen-paper' ) );
				}
				echo '</div></details></article>';
			}
			echo '</div></section>';
			ps_pen_paper_catalogue_popup_start( $universe_scope ? __( 'Neue Universumsvorlage', 'ps-pen-paper' ) : __( 'Neue Kampagnenfigur', 'ps-pen-paper' ) );
			ps_pen_paper_render_npc_editor( $scope, $page_id, 0, ps_pen_paper_npc_default( $scope ) );
			echo '</div></details>';
		}
		if ( $id ) { ps_pen_paper_render_npc_card( $scope, $state ); ps_pen_paper_render_npc_editor( $scope, $page_id, $id, $state ); }
		?>
		<?php if ( $id && 'proposed' === $state['status'] ) {
			ps_pen_paper_render_npc_confirmation( $scope, $page_id, $id, $state, 'approve_npc', __( 'Aufnahme ins Universum bestätigen', 'ps-pen-paper' ), __( 'Diesen gespeicherten Stand einschließlich Geheimnissen als Vorlage für die Spielleitungen der zugeordneten Kampagnen bereitstellen.', 'ps-pen-paper' ) );
		} ?>
		<?php if ( ! $universe_scope ) :
			$link = ps_pen_paper_get_universe_link( $scope->ID );
			if ( is_wp_error( $link ) ) : ?><p role="alert"><?php echo esc_html( $link->get_error_message() ); ?></p>
			<?php elseif ( $link['universe_id'] ) :
				$universe = ps_pen_paper_get_universe( $link['universe_id'] );
				$catalogue = ps_pen_paper_npc_records( $universe, $scope );
				if ( $universe ) {
					ps_pen_paper_catalogue_popup_start( __( 'Neue Bestiariumsvorlage anlegen oder vorschlagen', 'ps-pen-paper' ) );
					ps_pen_paper_render_npc_editor( $universe, $page_id, 0, ps_pen_paper_npc_default( $universe ), $scope );
					echo '</div></details>';
				}
				if ( $id ) { ps_pen_paper_render_npc_confirmation( $scope, $page_id, $id, $state, 'offer_npc',
					ps_pen_paper_can_manage_universe( $universe ) ? __( 'Ins Universum aufnehmen', 'ps-pen-paper' ) : __( 'Aufnahme ins Universum vorschlagen', 'ps-pen-paper' ),
					__( 'Beschreibung, Bild, Werte und Geheimnisse ausdrücklich mit der Universumsleitung teilen. Erst nach ihrer Zustimmung steht die Vorlage anderen Kampagnenleitungen zur Verfügung. Spätere Änderungen werden nicht automatisch synchronisiert.', 'ps-pen-paper' ) ); } ?>
				<h3><?php esc_html_e( 'Vorlagen aus dem Universum', 'ps-pen-paper' ); ?></h3>
				<?php if ( is_wp_error( $catalogue ) ) : ?><p role="alert"><?php echo esc_html( $catalogue->get_error_message() ); ?></p>
				<?php else : foreach ( $catalogue as $template_id => $template ) : if ( 'template' !== $template['status'] ) { continue; } ?>
					<div data-npc-template="<?php echo esc_attr( $template_id ); ?>">
					<?php ps_pen_paper_render_npc_card( $universe, $template, $scope );
					ps_pen_paper_render_npc_confirmation( $scope, $page_id, $template_id, $template, 'copy_npc', __( 'Als Kampagnenfigur übernehmen', 'ps-pen-paper' ), __( 'Diesen Vorlagenstand als unabhängige Figur übernehmen. Lokale Änderungen wirken nicht auf die Vorlage; die Szenenzuordnung bleibt zunächst leer.', 'ps-pen-paper' ) ); ?>
					</div>
				<?php endforeach; endif; ?>
			<?php else : ?><p><?php esc_html_e( 'Diese Kampagne ist keinem Universum zugeordnet. Ihre Figuren bleiben lokal.', 'ps-pen-paper' ); ?></p><?php endif;
		endif; ?>
	</details>
	</section>
	<?php
}

function ps_pen_paper_render_scene_npcs( $campaign, $scene_id, $page_id ) {
	if ( ! ps_pen_paper_can_read_npcs( $campaign ) ) { return; }
	$records = ps_pen_paper_npc_records( $campaign );
	if ( is_wp_error( $records ) ) { echo '<p role="alert">' . esc_html( $records->get_error_message() ) . '</p>'; return; }
	foreach ( $records as $id => $state ) {
		if ( $state['npc']['scene_id'] !== $scene_id ) { continue; }
		?><details class="pspp-fold"><summary><?php echo esc_html( ps_pen_paper_npc_kinds()[ $state['npc']['kind'] ] . ': ' . $state['npc']['name'] ); ?></summary>
			<?php ps_pen_paper_render_npc_card( $campaign, $state ); ?>
			<a href="<?php echo esc_url( ps_pen_paper_npc_url( $campaign, $page_id, $id ) ); ?>"><?php esc_html_e( 'Figur öffnen', 'ps-pen-paper' ); ?></a>
		</details><?php
	}
}
