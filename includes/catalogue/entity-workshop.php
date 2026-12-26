<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_workshop_scopes( $campaign ) {
	if ( ! ps_pen_paper_can_access_site() || ! ps_pen_paper_can_manage_campaign( $campaign ) ) {
		return new WP_Error( 'forbidden', __( 'Die Werkstatt ist nur für die zuständige Spielleitung verfügbar.', 'ps-pen-paper' ) );
	}
	$round = ps_pen_paper_play_round( (int) $campaign->ID );
	$link = ps_pen_paper_get_universe_link( (int) $campaign->ID );
	if ( is_wp_error( $round ) || is_wp_error( $link ) ) { return is_wp_error( $round ) ? $round : $link; }
	if ( $round && ( 'guided' !== $round['mode'] || 'completed' === $round['status'] ) ) {
		return new WP_Error( 'workshop_closed', __( 'Die Tischwerkstatt benötigt eine offene, geführte Runde.', 'ps-pen-paper' ) );
	}
	$source = $round ? ps_pen_paper_get_campaign( $round['source_id'] ) : $campaign;
	$scopes = array();
	if ( $round ) { $scopes[ $campaign->ID ] = array( $campaign, __( 'Nur diese Runde', 'ps-pen-paper' ) ); }
	if ( ps_pen_paper_can_manage_campaign( $source ) ) {
		$scopes[ $source->ID ] = array( $source, __( 'Kampagne einschließlich ihrer Runden', 'ps-pen-paper' ) );
	}
	$universe = $link['universe_id'] ? ps_pen_paper_get_universe( $link['universe_id'] ) : null;
	if ( $universe && ps_pen_paper_can_manage_universe( $universe ) ) {
		$scopes[ $universe->ID ] = array( $universe, __( 'Ganzes Universum', 'ps-pen-paper' ) );
	}
	return $scopes;
}

function ps_pen_paper_workshop_post_context( $scope ) {
	if ( ! isset( $_POST['pspp_table_id'] ) ) { return null; }
	$table = ps_pen_paper_get_campaign( ps_pen_paper_posted_id( 'pspp_table_id' ) );
	$scopes = ps_pen_paper_workshop_scopes( $table );
	if ( is_wp_error( $scopes ) ) { return $scopes; }
	return isset( $scopes[ $scope->ID ] ) ? $table :
		new WP_Error( 'forbidden', __( 'Der gewählte Geltungsbereich gehört nicht zu diesem Tisch oder ist nicht freigegeben.', 'ps-pen-paper' ) );
}

function ps_pen_paper_workshop_return_url( $table, $scope, $kind, $id, $page_id ) {
	$url = $page_id ? ps_pen_paper_game_url( $page_id, $table->ID ) : ps_pen_paper_admin_url( $table->ID );
	return add_query_arg( array( 'pspp_workshop_scope' => $scope->ID, 'pspp_workshop_kind' => $kind, 'pspp_workshop_entry' => $id ), $url ) . '#pspp-workshop';
}

function ps_pen_paper_wiki_entity_config( $scope ) {
	if ( ! ps_pen_paper_wiki_available() ) { return null; }
	$link = 'pspp_universe' === $scope->post_type ? array( 'universe_id' => (int) $scope->ID ) : ps_pen_paper_get_universe_link( $scope->ID );
	if ( is_wp_error( $link ) ) { return $link; }
	if ( ! $link['universe_id'] ) { return null; }
	$config = get_post_meta( $link['universe_id'], '_pspp_wiki', true );
	if ( '' === $config ) { return null; }
	if ( ! ps_pen_paper_valid_wiki_config( $config ) ) { return ps_pen_paper_wiki_error(); }
	if ( ! $config['enabled'] ) { return null; }
	if ( ! ps_pen_paper_wiki_config_terms_valid( $config ) ) { return ps_pen_paper_wiki_error(); }
	return array( 'universe_id' => $link['universe_id'], 'config' => $config );
}

function ps_pen_paper_valid_entity_wiki( $source ) {
	if ( ! is_array( $source ) || array( 'url', 'title', 'fingerprint', 'tags', 'categories', 'terms', 'aliases' ) !== array_keys( $source ) ||
		! ps_pen_paper_valid_gallery_tags( $source['tags'] ) || ! ps_pen_paper_valid_gallery_tags( $source['categories'] ) ||
		! is_array( $source['terms'] ) || array( 'tags', 'categories' ) !== array_keys( $source['terms'] ) ||
		! is_array( $source['aliases'] ) || array( 'tags', 'categories' ) !== array_keys( $source['aliases'] ) ) { return false; }
	foreach ( array( 'tags', 'categories' ) as $field ) {
		if ( ! is_array( $source['terms'][ $field ] ) || count( $source['terms'][ $field ] ) > 30 ||
			! is_array( $source['aliases'][ $field ] ) || count( $source['aliases'][ $field ] ) > 30 ) { return false; }
		foreach ( $source['terms'][ $field ] as $id => $label ) {
			if ( ! is_int( $id ) || $id < 1 || ! in_array( $label, $source[ $field ], true ) ) { return false; }
		}
		foreach ( $source['aliases'][ $field ] as $id => $aliases ) {
			if ( ! isset( $source['terms'][ $field ][ $id ] ) || ! ps_pen_paper_valid_gallery_tags( $aliases ) ) { return false; }
		}
	}
	return is_string( $source['url'] ) && strlen( $source['url'] ) <= 2000 &&
		(bool) preg_match( '#^https?://#D', $source['url'] ) && esc_url_raw( $source['url'] ) === $source['url'] &&
		(bool) parse_url( $source['url'], PHP_URL_HOST ) &&
		is_string( $source['title'] ) && '' !== trim( $source['title'] ) && strlen( $source['title'] ) <= 200 &&
		is_string( $source['fingerprint'] ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $source['fingerprint'] ) &&
		ps_pen_paper_valid_gallery_tags( $source['tags'] ) && ps_pen_paper_valid_gallery_tags( $source['categories'] );
}

function ps_pen_paper_wiki_entity_source( $binding, $id ) {
	$post = get_post( $id );
	if ( ! $post || 'psource_wiki' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) { return ps_pen_paper_wiki_error(); }
	$owner = get_post_meta( $id, '_pspp_wiki_sync_universe', true );
	if ( '' !== $owner && (string) $binding['universe_id'] !== $owner ) { return ps_pen_paper_wiki_error(); }
	$terms = wp_get_object_terms( $id, 'psource_wiki_category', array( 'orderby' => 'term_id' ) );
	if ( is_wp_error( $terms ) ) { return $terms; }
	$categories = array(); $inside = false;
	foreach ( $terms as $term ) {
		$ancestors = get_ancestors( (int) $term->term_id, 'psource_wiki_category', 'taxonomy' );
		if ( $binding['config']['root_id'] !== (int) $term->term_id && ! in_array( $binding['config']['root_id'], $ancestors, true ) ) { continue; }
		$inside = true;
		if ( ! in_array( (int) $term->term_id, array_merge( array( $binding['config']['root_id'] ), array_column( $binding['config']['categories'], 'id' ) ), true ) ) {
			$categories[ (int) $term->term_id ] = $term->name;
		}
	}
	if ( ! $inside ) { return ps_pen_paper_wiki_error(); }
	$tags = taxonomy_exists( 'psource_wiki_tag' ) ? wp_get_object_terms( $id, 'psource_wiki_tag', array( 'orderby' => 'term_id' ) ) : array();
	if ( is_wp_error( $tags ) ) { return $tags; }
	$tags = array_column( $tags, 'name', 'term_id' );
	$source = array( 'url' => get_permalink( $id ), 'title' => sanitize_text_field( $post->post_title ),
		'fingerprint' => hash( 'sha256', serialize( array( $post->post_title, $post->post_content, $tags, $categories ) ) ),
		'tags' => array_values( array_unique( $tags ) ), 'categories' => array_values( array_unique( $categories ) ),
		'terms' => array( 'tags' => $tags, 'categories' => $categories ), 'aliases' => array( 'tags' => array(), 'categories' => array() ) );
	return ps_pen_paper_valid_entity_wiki( $source ) ? $source :
		new WP_Error( 'wiki_entity_invalid', __( 'Dieser Wiki-Eintrag besitzt Namen, Tags oder Kategorien außerhalb der Engine-Grenzen (höchstens 30 Tags/Kategorien mit je 80 Zeichen, ohne Komma). Bitte passe ihn zuerst an.', 'ps-pen-paper' ) );
}

function ps_pen_paper_prepare_entity_wiki( $scope, $input, $before, $domain ) {
	unset( $input['wiki'] );
	if ( isset( $before['wiki'] ) ) { $input['wiki'] = $before['wiki']; }
	if ( ! array_key_exists( 'wiki_article', $input ) || '' === $input['wiki_article'] ) { return $input; }
	if ( 'detach' === $input['wiki_article'] ) { unset( $input['wiki'] ); return $input; }
	if ( ! is_string( $input['wiki_article'] ) || ! preg_match( '/^([1-9]\d*):([a-f0-9]{64})$/D', $input['wiki_article'], $match ) ) { return ps_pen_paper_wiki_error(); }
	$binding = ps_pen_paper_wiki_entity_config( $scope );
	if ( is_wp_error( $binding ) || ! $binding ) { return is_wp_error( $binding ) ? $binding : ps_pen_paper_wiki_error(); }
	$source = ps_pen_paper_wiki_entity_source( $binding, (int) $match[1] );
	if ( is_wp_error( $source ) ) { return $source; }
	if ( $match[2] !== $source['fingerprint'] ) { return ps_pen_paper_wiki_error(); }
	$document = ps_pen_paper_universe_document( $binding['universe_id'] );
	if ( is_wp_error( $document ) ) { return $document; }
	if ( 'pspp_campaign' === $scope->post_type ) {
		$document = ps_pen_paper_physics_campaign_document( $scope, $document );
		if ( is_wp_error( $document ) ) { return $document; }
	}
	foreach ( array( 'tags' => 'tag', 'categories' => 'category' ) as $field => $kind ) {
		foreach ( $source['terms'][ $field ] as $id => $label ) {
			$aliases = array();
			if ( isset( $before['wiki'] ) && $before['wiki']['url'] === $source['url'] ) {
				$aliases = $before['wiki']['aliases'][ $field ][ $id ] ?? array();
				$previous = $before['wiki']['terms'][ $field ][ $id ] ?? null;
				if ( null !== $previous && $previous !== $label ) { $aliases[] = $previous; }
			}
			foreach ( $document['physics_symbols'] ?? array() as $record ) {
				if ( $kind === $record['kind'] && ( 'tag' === $kind || $domain === $record['scope'] || 0 === strpos( $record['scope'], 'scope-' ) ) &&
					in_array( $label, $record['keys'], true ) ) {
					$aliases = array_merge( $aliases, array_diff( $record['keys'], array( $label ) ) );
				}
			}
			$source['aliases'][ $field ][ $id ] = array_values( array_unique( $aliases ) );
		}
	}
	if ( ! ps_pen_paper_valid_entity_wiki( $source ) ) { return ps_pen_paper_wiki_error(); }
	$input['wiki'] = $source;
	$input['name'] = $source['title'];
	return $input;
}

function ps_pen_paper_render_entity_wiki_link( $entity ) {
	if ( isset( $entity['wiki'] ) ) {
		echo '<p><a href="' . esc_url( $entity['wiki']['url'] ) . '">' . esc_html( $entity['wiki']['title'] ) . ' · ' . esc_html__( 'Universumsenzyklopädie', 'ps-pen-paper' ) . '</a></p>';
	}
}

function ps_pen_paper_render_entity_wiki( $scope, $entity, $prefix ) {
	ps_pen_paper_render_entity_wiki_link( $entity );
	$binding = ps_pen_paper_wiki_entity_config( $scope );
	if ( is_wp_error( $binding ) ) { echo '<p role="alert">' . esc_html( $binding->get_error_message() ) . '</p>'; return; }
	if ( ! $binding ) { return; }
	$articles = get_posts( array( 'post_type' => 'psource_wiki', 'post_status' => 'publish', 'has_password' => false,
		'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC',
		'tax_query' => array( array( 'taxonomy' => 'psource_wiki_category', 'field' => 'term_id', 'terms' => array( $binding['config']['root_id'] ), 'include_children' => true ) ) ) );
	echo '<details class="pspp-fold"><summary>' . esc_html__( 'Mit der Universumsenzyklopädie verknüpfen', 'ps-pen-paper' ) . '</summary><label>' .
		esc_html__( 'Wiki-Namen, Tags und Kategorien beim Speichern übernehmen', 'ps-pen-paper' ) .
		'<select name="' . esc_attr( $prefix ) . '[wiki_article]" data-entity-wiki><option value="">' . esc_html__( 'Keine Übernahme / bestehende Verknüpfung behalten', 'ps-pen-paper' ) . '</option>';
	if ( isset( $entity['wiki'] ) ) { echo '<option value="detach">' . esc_html__( 'Verknüpfung und Wiki-Tags lösen', 'ps-pen-paper' ) . '</option>'; }
	foreach ( $articles as $article ) {
		$source = ps_pen_paper_wiki_entity_source( $binding, (int) $article->ID );
		if ( is_wp_error( $source ) ) {
			echo '<option disabled>' . esc_html( $article->post_title . ' · ' . $source->get_error_message() ) . '</option>'; continue;
		}
		echo '<option value="' . esc_attr( $article->ID . ':' . $source['fingerprint'] ) . '" data-wiki-title="' . esc_attr( $source['title'] ) . '">' .
			esc_html( $source['title'] . ' · ' . implode( ', ', array_merge( $source['categories'], $source['tags'] ) ) ) . '</option>';
	}
	echo '</select></label><p>' . esc_html__( 'Die Auswahl übernimmt den Wiki-Namen. Wiki-Tags und Kategorien ergänzen die eigenen Tags als Engine-Daten. Fließtext wird weder kopiert noch ausgeführt. Spätere Wiki-Änderungen werden erst durch erneute Auswahl übernommen; diese Aktion veröffentlicht nichts.', 'ps-pen-paper' ) . '</p></details>';
}

function ps_pen_paper_entity_tags( $entity, $field = 'tags' ) {
	$tags = array_merge( $entity[ $field ] ?? array(), $entity['wiki'][ $field ] ?? array() );
	foreach ( $entity['wiki']['aliases'][ $field ] ?? array() as $aliases ) { $tags = array_merge( $tags, $aliases ); }
	return array_values( array_unique( $tags ) );
}

function ps_pen_paper_physics_entity_wiki_aliases( $registry, $namespace, $key, $before, $after ) {
	if ( ! in_array( $key, array( '_pspp_item', '_pspp_npc' ), true ) ) { return $registry; }
	$domain = '_pspp_item' === $key ? 'item' : 'npc';
	$old = $before[ $domain ]['wiki'] ?? null; $new = $after[ $domain ]['wiki'] ?? null;
	if ( ! $old || ! $new || $old['url'] !== $new['url'] ) { return $registry; }
	foreach ( array( 'tags' => 'tag', 'categories' => 'category' ) as $field => $kind ) {
		foreach ( $new['terms'][ $field ] as $term_id => $label ) {
			$previous = $old['terms'][ $field ][ $term_id ] ?? null;
			if ( null === $previous || $previous === $label ) { continue; }
			$lookup = ps_pen_paper_physics_symbol_registry_lookup( $registry );
			foreach ( $registry as $id => &$record ) {
				$aliases = array();
				if ( $kind === $record['kind'] && $record['scope'] === ( 'universe' === $namespace && 'category' === $kind ? $domain : $namespace ) &&
					in_array( $previous, $record['keys'], true ) ) { $aliases[] = $label; }
				if ( 'source' === $record['kind'] && $record['scope'] === ( 'universe' === $namespace ? 'runtime' : $namespace ) ) {
					$suffix = ':' . $kind . ':' . $previous;
					foreach ( $record['keys'] as $value ) {
						if ( preg_match( '/^(actor|target):(?:inventory|slot:[^:]+:item):/', $value ) && substr( $value, -strlen( $suffix ) ) === $suffix ) {
							$aliases[] = substr( $value, 0, -strlen( $previous ) ) . $label;
						}
					}
				}
				foreach ( $aliases as $alias ) {
					$identity = ps_pen_paper_physics_symbol_key( $record['kind'], $record['scope'], $alias );
					if ( isset( $lookup[ $identity ] ) && $id !== $lookup[ $identity ] ) {
						return new WP_Error( 'wiki_symbol_collision', __( 'Ein umbenanntes Wiki-Tag oder eine Kategorie verwendet bereits eine andere Engine-Kennung. Bitte löse den Namenskonflikt vor der Übernahme.', 'ps-pen-paper' ) );
					}
					if ( ! in_array( $alias, $record['keys'], true ) ) { $record['keys'][] = $alias; }
					$record['label'] = $label;
					$lookup[ $identity ] = $id;
				}
			}
			unset( $record );
		}
	}
	return $registry;
}

function ps_pen_paper_render_table_workshop( $campaign, $page_id ) {
	$scopes = ps_pen_paper_workshop_scopes( $campaign );
	if ( is_wp_error( $scopes ) ) { echo '<p role="alert">' . esc_html( $scopes->get_error_message() ) . '</p>'; return; }
	$selected = isset( $_GET['pspp_workshop_scope'] ) && is_string( $_GET['pspp_workshop_scope'] ) ? absint( $_GET['pspp_workshop_scope'] ) : 0;
	$kind = isset( $_GET['pspp_workshop_kind'] ) && is_string( $_GET['pspp_workshop_kind'] ) ? $_GET['pspp_workshop_kind'] : '';
	$id = isset( $_GET['pspp_workshop_entry'] ) && is_string( $_GET['pspp_workshop_entry'] ) ? absint( $_GET['pspp_workshop_entry'] ) : 0;
	?>
	<details id="pspp-workshop" class="pspp-table-physics pspp-table-workshop" name="<?php echo esc_attr( 'pspp-table-tools-' . $campaign->ID ); ?>" data-table-workshop<?php if ( isset( $scopes[ $selected ] ) ) { echo ' open'; } ?>>
		<summary title="<?php esc_attr_e( 'Werkstatt am Tisch', 'ps-pen-paper' ); ?>"><?php esc_html_e( 'Neu …', 'ps-pen-paper' ); ?></summary>
		<section class="pspp-table-physics-panel" aria-label="<?php esc_attr_e( 'Werkstatt am Spieltisch', 'ps-pen-paper' ); ?>">
			<button type="button" class="pspp-table-physics-close" data-workshop-close><?php esc_html_e( 'Schließen', 'ps-pen-paper' ); ?></button>
			<h3><?php esc_html_e( 'Gemeinsam erfinden', 'ps-pen-paper' ); ?></h3>
			<p><?php esc_html_e( 'Wähle ausdrücklich, wo eure neue Idee gelten soll. Die Vorlage liegt zunächst nur im Katalog; auf dem Tisch verwendbar wird ein Item erst durch seine Ausgabe ins Inventar. Bei geteilten Charakterbögen bleibt ausgegebenes Inventar am Universumscharakter.', 'ps-pen-paper' ); ?></p>
			<p><a href="#pspp-rulebook" data-table-view="rules"><?php esc_html_e( 'Schriftliche Regeln entwickeln', 'ps-pen-paper' ); ?></a> · <?php esc_html_e( 'Automatisierung bleibt optional und wird im Physikgenerator ergänzt.', 'ps-pen-paper' ); ?></p>
			<?php foreach ( $scopes as $scope_id => list( $scope, $label ) ) : ?>
				<details class="pspp-fold"<?php if ( $scope_id === $selected ) { echo ' open'; } ?>>
					<summary><?php echo esc_html( $label ); ?></summary>
					<p><?php echo esc_html( $scope->post_title ); ?></p>
					<?php
					if ( $selected === $scope_id && $id && in_array( $kind, array( 'item', 'npc' ), true ) ) {
						$state = 'item' === $kind ? ps_pen_paper_get_item( $scope, $id ) : ps_pen_paper_get_npc( $scope, $id );
						if ( is_wp_error( $state ) ) { echo '<p role="alert">' . esc_html( $state->get_error_message() ) . '</p>'; }
						elseif ( 'item' === $kind ) {
							$schema = ps_pen_paper_equipment_schema( $scope );
							if ( is_wp_error( $schema ) ) { echo '<p role="alert">' . esc_html( $schema->get_error_message() ) . '</p>'; }
							else { ps_pen_paper_render_item_form( $scope, $schema, $page_id, $id, $state, null, true, $campaign->ID ); }
						} else { ps_pen_paper_render_npc_editor( $scope, $page_id, $id, $state, null, $campaign->ID ); }
					}
					if ( ps_pen_paper_community_available() ) {
						$schema = ps_pen_paper_equipment_schema( $scope );
						if ( is_wp_error( $schema ) ) { echo '<p role="alert">' . esc_html( $schema->get_error_message() ) . '</p>'; }
						elseif ( ! $schema['rarities'] ) {
							$url = ( 'pspp_universe' === $scope->post_type ? ps_pen_paper_universe_url( $scope->ID, $page_id, 0, 'items' ) :
								( $page_id ? ps_pen_paper_game_url( $page_id, $scope->ID ) : ps_pen_paper_admin_url( $scope->ID ) ) ) . '#pspp-equipment';
							echo '<p role="alert">' . esc_html__( 'Für Items müssen zuerst die Seltenheitsstufen dieses Geltungsbereichs eingerichtet werden.', 'ps-pen-paper' ) . '</p><p><a href="' .
								esc_url( $url ) . '">' . esc_html__( 'Slots und Seltenheitsstufen konfigurieren', 'ps-pen-paper' ) . '</a></p>';
						}
						else { ps_pen_paper_render_item_form( $scope, $schema, $page_id, 0, null, null, false, $campaign->ID ); }
					}
					echo '<details class="pspp-fold"><summary>' . esc_html__( 'Neuer Bestiariumseintrag', 'ps-pen-paper' ) . '</summary>';
					ps_pen_paper_render_npc_editor( $scope, $page_id, 0, ps_pen_paper_npc_default( $scope ), null, $campaign->ID );
					echo '</details>';
					?>
				</details>
			<?php endforeach; ?>
		</section>
	</details>
	<?php
}
