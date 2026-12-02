<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_universe_toolbar_icon( $name ) {
	$icons = array(
		'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/>',
		'item' => '<path d="M4 8h13l2 12H2L4 8zm4 0V6a3 3 0 0 1 6 0v2m5-5v6m-3-3h6"/>',
		'bestiary' => '<circle cx="6" cy="6" r="1.5"/><circle cx="10" cy="4" r="1.5"/><circle cx="14" cy="6" r="1.5"/><path d="M5 15c0-2 2-4 5-4s5 2 5 4c0 3-2 4-5 3-3 1-5 0-5-3zm14-11v6m-3-3h6"/>',
		'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 0 1 5 0c0 2-2.5 2-2.5 4m0 3h.01"/>',
		'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
	);
	if ( ! isset( $icons[ $name ] ) ) { return ''; }
	return '<svg class="pspp-universe-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $icons[ $name ] . '</svg>';
}

function ps_pen_paper_universe_search_types() {
	return array(
		'chapters' => __( 'Kapitel', 'ps-pen-paper' ),
		'campaigns' => __( 'Kampagnen', 'ps-pen-paper' ),
		'items' => __( 'Gegenstände', 'ps-pen-paper' ),
		'bestiary' => __( 'Bestiarium', 'ps-pen-paper' ),
		'physics' => __( 'Universumsphysik', 'ps-pen-paper' ),
		'rules' => __( 'Regelwerk', 'ps-pen-paper' ),
		'settings' => __( 'Einstellungen', 'ps-pen-paper' ),
		'wiki' => __( 'Weltlexikon', 'ps-pen-paper' ),
		'loot' => __( 'Beutetabellen', 'ps-pen-paper' ),
	);
}

function ps_pen_paper_universe_search( $universe, $page_id, $query, $type ) {
	$types = ps_pen_paper_universe_search_types();
	if ( ! ps_pen_paper_can_manage_universe( $universe ) || ! is_string( $query ) || '' === trim( $query ) ||
		strlen( $query ) > 800 || ! is_string( $type ) || ( '' !== $type && ! isset( $types[ $type ] ) ) ) {
		return new WP_Error( 'invalid_universe_search', __( 'Bitte prüfe Suchbegriff, Filter und Universumszugriff.', 'ps-pen-paper' ) );
	}
	$needle = strtolower( remove_accents( trim( $query ), 'en_US' ) );
	$results = array(); $errors = array();
	$add = static function ( $kind, $title, $value, $url ) use ( $needle, $type, &$results, &$errors ) {
		if ( '' !== $type && $kind !== $type ) { return; }
		if ( is_wp_error( $value ) ) { $errors[] = $value->get_error_message(); return; }
		$text = wp_json_encode( array( $title, $value ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( false === $text ) { $errors[] = __( 'Ein Suchbereich konnte nicht gelesen werden.', 'ps-pen-paper' ); return; }
		if ( false !== strpos( strtolower( remove_accents( $text, 'en_US' ) ), $needle ) ) {
			$results[] = array( 'type' => $kind, 'title' => $title, 'url' => $url );
		}
	};
	$url = static function ( $section, $anchor ) use ( $universe, $page_id ) {
		return ps_pen_paper_universe_url( $universe->ID, $page_id, 0, $section ) . '#' . $anchor;
	};
	$document = ps_pen_paper_universe_document( $universe->ID );
	if ( is_wp_error( $document ) ) { return $document; }
	foreach ( $document['chapters'] ?? array() as $id => $chapter ) {
		$add( 'chapters', $chapter['name'], $chapter, $url( 'chapters', 'pspp-universe-chapter-' . $id ) );
	}
	if ( '' === $type || 'campaigns' === $type ) {
		foreach ( ps_pen_paper_get_campaigns() as $campaign ) {
			if ( ! ps_pen_paper_can_view_campaign( $campaign ) ) { continue; }
			$link = ps_pen_paper_get_universe_link( $campaign->ID );
			if ( is_wp_error( $link ) ) { $errors[] = $link->get_error_message(); continue; }
			if ( (int) $universe->ID !== $link['universe_id'] ) { continue; }
			$add( 'campaigns', $campaign->post_title, $campaign->post_title, ps_pen_paper_universe_campaign_url( $campaign, $page_id ) );
		}
	}
	if ( '' === $type || 'items' === $type ) {
		$gate = ps_pen_paper_require_community();
		if ( is_wp_error( $gate ) ) { $errors[] = $gate->get_error_message(); }
		else {
			foreach ( get_posts( array( 'post_type' => 'pspp_item', 'post_status' => 'private', 'post_parent' => $universe->ID, 'posts_per_page' => -1 ) ) as $post ) {
				$item = ps_pen_paper_get_item( $universe, $post->ID );
				if ( is_wp_error( $item ) ) { $errors[] = $item->get_error_message(); continue; }
				$add( 'items', $item['item']['name'], $item['item'], $url( 'items', 'pspp-item-' . $post->ID ) );
			}
		}
	}
	if ( '' === $type || 'bestiary' === $type ) {
		$records = ps_pen_paper_npc_records( $universe );
		if ( is_wp_error( $records ) ) { $errors[] = $records->get_error_message(); }
		else { foreach ( $records as $id => $record ) { $add( 'bestiary', $record['npc']['name'], $record['npc'], ps_pen_paper_npc_url( $universe, $page_id, $id ) ); } }
	}
	if ( '' === $type || 'rules' === $type ) {
		$add( 'rules', __( 'Universumsregelwerk', 'ps-pen-paper' ), ps_pen_paper_get_rules( $universe->ID ), $url( 'rules', 'pspp-universe-rules' ) );
	}
	if ( '' === $type || 'physics' === $type ) {
		foreach ( $document['physics_formulas'] ?? array() as $formula ) {
			$add( 'physics', $formula['name'], $formula, $url( 'physics', 'pspp-universe-physics' ) );
		}
	}
	if ( '' === $type || 'settings' === $type ) {
		$character_policy = ps_pen_paper_character_policy( $universe->ID );
		$policy_group = static function ( $keys ) use ( $character_policy ) {
			return is_wp_error( $character_policy ) ? $character_policy : array_intersect_key( $character_policy, array_flip( $keys ) );
		};
		$settings = array(
			array( __( 'Universum bearbeiten', 'ps-pen-paper' ), $document, 'settings', 'pspp-settings-world' ),
			array( __( 'UI-Farben', 'ps-pen-paper' ), ps_pen_paper_get_style( $universe->ID ), 'settings', 'pspp-settings-style' ),
			array( __( 'Charaktervorgaben und Porträts', 'ps-pen-paper' ), $policy_group( array( 'max_characters', 'creation_access', 'custom_portraits' ) ), 'settings', 'pspp-settings-characters' ),
			array( __( 'Einladungen und Freigaben', 'ps-pen-paper' ), $policy_group( array( 'member_invites', 'item_creation', 'npc_creation' ) ), 'settings', 'pspp-settings-access' ),
			array( __( 'Galerie und Schlagwörter', 'ps-pen-paper' ), $policy_group( array( 'gallery', 'presets' ) ), 'settings', 'pspp-settings-gallery' ),
			array( __( 'Charakterzustände', 'ps-pen-paper' ), ps_pen_paper_condition_policy( $universe ), 'settings', 'pspp-settings-conditions' ),
			array( __( 'Würfel und Würfelmechaniken', 'ps-pen-paper' ), ps_pen_paper_get_rules( $universe->ID ), 'settings', 'pspp-settings-dice' ),
			array( __( 'Währung und Guthaben', 'ps-pen-paper' ), ps_pen_paper_currency_document( $universe->ID ), 'settings', 'pspp-settings-economy' ),
			array( __( 'Handelsregeln', 'ps-pen-paper' ), ps_pen_paper_trade_policy( $universe ), 'settings', 'pspp-settings-economy' ),
			array( __( 'Ausrüstungsslots und Seltenheiten', 'ps-pen-paper' ), ps_pen_paper_equipment_schema( $universe ), 'items', 'pspp-equipment' ),
			array( __( 'Ausrüstung und Verbrauch außerhalb des Spiels', 'ps-pen-paper' ), ps_pen_paper_item_action_policy( $universe ), 'items', 'pspp-equipment' ),
			array( __( 'Weltlexikon einrichten', 'ps-pen-paper' ), ps_pen_paper_wiki_config( $universe ), 'tools', 'pspp-wiki' ),
		);
		foreach ( $settings as $setting ) { $add( 'settings', $setting[0], $setting[1], $url( $setting[2], $setting[3] ) ); }
	}
	if ( '' === $type || 'wiki' === $type ) {
		$entries = ps_pen_paper_wiki_entries( $universe );
		if ( is_wp_error( $entries ) ) { $errors[] = $entries->get_error_message(); }
		else { foreach ( $entries as $id => $entry ) { $add( 'wiki', $entry['title'], $entry, ps_pen_paper_wiki_url( $universe, $page_id, $id ) ); } }
	}
	if ( '' === $type || 'loot' === $type ) {
		$tables = ps_pen_paper_loot_tables( $universe );
		if ( is_wp_error( $tables ) ) { $errors[] = $tables->get_error_message(); }
		else { foreach ( $tables as $id => $table ) { $add( 'loot', $table['table']['name'], $table['table'], ps_pen_paper_loot_url( $universe, $page_id, $id ) ); } }
	}
	return array( 'results' => $results, 'errors' => array_values( array_unique( $errors ) ) );
}

function ps_pen_paper_render_universe_toolbar( $universe, $page_id, $section, $admin_workspace, $sections ) {
	if ( ! ps_pen_paper_can_manage_universe( $universe ) ) { return; }
	$query = isset( $_GET['pspp_universe_search'] ) && is_string( $_GET['pspp_universe_search'] ) ? sanitize_text_field( wp_unslash( $_GET['pspp_universe_search'] ) ) : '';
	$type = isset( $_GET['pspp_universe_filter'] ) && is_string( $_GET['pspp_universe_filter'] ) ? wp_unslash( $_GET['pspp_universe_filter'] ) : '';
	$types = ps_pen_paper_universe_search_types();
	$filter_label = isset( $types[ $type ] ) ? $types[ $type ] : __( 'Alle Bereiche', 'ps-pen-paper' );
	?>
	<div class="pspp-universe-toolbar" aria-label="<?php esc_attr_e( 'Universumswerkzeuge', 'ps-pen-paper' ); ?>">
		<button type="button" class="pspp-universe-menu-button" data-universe-menu-toggle aria-controls="pspp-universe-navigation" aria-expanded="true" title="<?php esc_attr_e( 'Universumsbereiche', 'ps-pen-paper' ); ?>" hidden><?php echo ps_pen_paper_universe_toolbar_icon( 'menu' ); ?><span class="pspp-visually-hidden"><?php esc_html_e( 'Universumsbereiche', 'ps-pen-paper' ); ?></span></button>
		<details class="pspp-universe-search-wrap" data-universe-search open>
		<summary title="<?php esc_attr_e( 'Universum durchsuchen', 'ps-pen-paper' ); ?>"><?php echo ps_pen_paper_universe_toolbar_icon( 'search' ); ?><span class="pspp-visually-hidden"><?php esc_html_e( 'Universum durchsuchen', 'ps-pen-paper' ); ?></span></summary>
		<form class="pspp-universe-search" method="get" action="<?php echo esc_url( $page_id ? get_permalink( $page_id ) : admin_url( 'admin.php' ) ); ?>">
			<?php if ( $page_id ) : ?>
				<?php
				$permalink_query = wp_parse_url( get_permalink( $page_id ), PHP_URL_QUERY );
				$permalink_args = array();
				if ( is_string( $permalink_query ) ) { parse_str( $permalink_query, $permalink_args ); }
				foreach ( $permalink_args as $key => $value ) {
					if ( is_string( $value ) && ! in_array( $key, array( 'pspp_view', 'pspp_universe', 'pspp_universe_search', 'pspp_universe_filter' ), true ) ) {
						echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
					}
				}
				?>
				<input type="hidden" name="pspp_view" value="universes"><input type="hidden" name="pspp_universe" value="<?php echo esc_attr( $universe->ID ); ?>">
			<?php else : ?>
				<input type="hidden" name="page" value="<?php echo esc_attr( 'ps-pen-paper-universe-' . $universe->ID ); ?>">
			<?php endif; ?>
			<label class="pspp-universe-search-field"><span class="pspp-visually-hidden"><?php esc_html_e( 'Universum durchsuchen', 'ps-pen-paper' ); ?></span><input type="search" name="pspp_universe_search" placeholder="<?php esc_attr_e( 'Universum durchsuchen', 'ps-pen-paper' ); ?>" value="<?php echo esc_attr( $query ); ?>" maxlength="200" required></label>
			<details class="pspp-universe-search-filter" data-universe-filter>
				<summary title="<?php esc_attr_e( 'Suchbereich wählen', 'ps-pen-paper' ); ?>"><span data-universe-filter-label><?php echo esc_html( $filter_label ); ?></span><span aria-hidden="true">▾</span></summary>
				<fieldset><legend><?php esc_html_e( 'Suchbereich', 'ps-pen-paper' ); ?></legend>
					<?php foreach ( array( '' => __( 'Alle Bereiche', 'ps-pen-paper' ) ) + $types as $key => $label ) : ?>
						<label><input type="radio" name="pspp_universe_filter" value="<?php echo esc_attr( $key ); ?>" <?php checked( $type, $key ); ?>><span><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?>
				</fieldset>
			</details>
			<button type="submit" title="<?php esc_attr_e( 'Suchen', 'ps-pen-paper' ); ?>"><?php echo ps_pen_paper_universe_toolbar_icon( 'search' ); ?><span class="pspp-visually-hidden"><?php esc_html_e( 'Suchen', 'ps-pen-paper' ); ?></span></button>
		</form>
		</details>
		<div class="pspp-universe-quick">
			<?php
			echo '<div class="pspp-universe-action">';
			ps_pen_paper_catalogue_popup_start( __( 'Gegenstand hinzufügen', 'ps-pen-paper' ), ps_pen_paper_universe_toolbar_icon( 'item' ) );
			$gate = ps_pen_paper_require_community();
			$schema = is_wp_error( $gate ) ? $gate : ps_pen_paper_equipment_schema( $universe );
			if ( is_wp_error( $schema ) ) {
				echo '<p role="alert">' . esc_html( $schema->get_error_message() ) . '</p>';
			} else {
				if ( ! $schema['rarities'] ) {
					echo '<p role="alert">' . esc_html__( 'Bitte lege zuerst mindestens eine Seltenheitsstufe im Itemkatalog unter „Slots und Seltenheitsstufen konfigurieren“ an.', 'ps-pen-paper' ) . ' <a href="' . esc_url( ps_pen_paper_universe_url( $universe->ID, $page_id, 0, 'items' ) . '#pspp-equipment' ) . '">' . esc_html__( 'Zum Itemkatalog', 'ps-pen-paper' ) . '</a></p>';
				}
				ps_pen_paper_render_item_form( $universe, $schema, $page_id, 0, null, null, true );
			}
			echo '</div></details></div><div class="pspp-universe-action">';
			ps_pen_paper_catalogue_popup_start( __( 'Bestiariumseintrag hinzufügen', 'ps-pen-paper' ), ps_pen_paper_universe_toolbar_icon( 'bestiary' ) );
			ps_pen_paper_render_npc_editor( $universe, $page_id, 0, ps_pen_paper_npc_default( $universe ) );
			echo '</div></details></div>';
			?>
			<?php ps_pen_paper_render_universe_help( $section, $admin_workspace ); ?>
		</div>
		<nav id="pspp-universe-navigation" class="pspp-character-tab-nav pspp-universe-navigation" aria-label="<?php esc_attr_e( 'Universumsbereiche', 'ps-pen-paper' ); ?>">
			<?php foreach ( $sections as $key => $entry ) : ?>
				<a id="<?php echo esc_attr( 'pspp-universe-' . $key . '-tab' ); ?>" title="<?php echo esc_attr( $entry['label'] ); ?>"
					href="<?php echo esc_url( $admin_workspace ? ps_pen_paper_universe_url( $universe->ID, 0, 0, $key ) : '#' . $entry['anchor'] ); ?>"
					<?php if ( $admin_workspace && $section === $key ) : ?>aria-current="page"<?php elseif ( ! $admin_workspace ) : ?>data-universe-tab="<?php echo esc_attr( $key ); ?>"<?php endif; ?>><?php echo ps_pen_paper_universe_section_icon( $key ); ?><span class="pspp-universe-nav-label"><?php echo esc_html( $entry['label'] ); ?></span></a>
			<?php endforeach; ?>
		</nav>
	</div>
	<?php if ( isset( $_GET['pspp_universe_search'] ) ) :
		$search = ps_pen_paper_universe_search( $universe, $page_id, $query, $type ); ?>
		<section class="pspp-universe-results" aria-live="polite">
			<h3><?php esc_html_e( 'Suchergebnisse', 'ps-pen-paper' ); ?></h3>
			<?php if ( is_wp_error( $search ) ) : ?><p role="alert"><?php echo esc_html( $search->get_error_message() ); ?></p>
			<?php else : foreach ( $search['errors'] as $error ) : ?><p role="alert"><?php echo esc_html( $error ); ?></p><?php endforeach; ?>
				<?php if ( ! $search['results'] ) : ?><p><?php esc_html_e( 'Keine passenden Einträge gefunden.', 'ps-pen-paper' ); ?></p>
				<?php else : ?><ul><?php foreach ( $search['results'] as $result ) : ?><li><span><?php echo esc_html( $types[ $result['type'] ] ); ?> · </span><a href="<?php echo esc_url( $result['url'] ); ?>"><?php echo esc_html( $result['title'] ); ?></a></li><?php endforeach; ?></ul><?php endif; ?>
			<?php endif; ?>
		</section>
	<?php endif; ?>
	<?php
}
