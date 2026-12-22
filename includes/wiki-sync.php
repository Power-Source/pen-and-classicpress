<?php

if ( ! defined( 'ABSPATH' ) ) { exit; }

function ps_pen_paper_wiki_sync_domains() {
	return array( 'rules' => __( 'Schriftliche Spielgruppenregeln', 'ps-pen-paper' ),
		'bestiary' => __( 'Bestätigte Bestiariumsvorlagen', 'ps-pen-paper' ),
		'characters' => __( 'Bestätigte Basischaraktere (nur Namen)', 'ps-pen-paper' ),
		'items' => __( 'Bestätigte Gegenstandsvorlagen', 'ps-pen-paper' ) );
}

function ps_pen_paper_wiki_sync_default() {
	return array_fill_keys( array_keys( ps_pen_paper_wiki_sync_domains() ), 'off' );
}

function ps_pen_paper_valid_wiki_sync_policy( $policy ) {
	if ( ! is_array( $policy ) || array_keys( $policy ) !== array_keys( ps_pen_paper_wiki_sync_domains() ) ) { return false; }
	foreach ( $policy as $mode ) { if ( ! in_array( $mode, array( 'off', 'prepare', 'publish' ), true ) ) { return false; } }
	return true;
}

function ps_pen_paper_wiki_sync_error() {
	return new WP_Error( 'wiki_sync_conflict', __( 'Der Wiki-Abgleich wurde nicht übernommen. Quelle, Zuordnung oder Stammdatenabschnitt wurden geändert. Bitte prüfe die Quelle und genau ein unverändertes Stammdaten-Markierungspaar im Wiki und versuche den Abgleich erneut. Redaktioneller Text außerhalb dieses Abschnitts bleibt erhalten.', 'ps-pen-paper' ) );
}

function ps_pen_paper_configure_wiki_sync( $universe, $policy, $revision, $confirmation ) {
	if ( ! ps_pen_paper_can_manage_wiki( $universe ) || ! ps_pen_paper_wiki_available() ||
		'confirmed' !== $confirmation || ! ps_pen_paper_valid_wiki_sync_policy( $policy ) ) { return ps_pen_paper_wiki_error(); }
	return ps_pen_paper_atomic_event( $universe->ID, function () use ( $universe, $policy, $revision ) {
		$before = ps_pen_paper_wiki_config( $universe );
		if ( ! ps_pen_paper_can_manage_wiki( $universe ) || is_wp_error( $before ) || ! $before['enabled'] ||
			! is_string( $revision ) || (string) $before['revision'] !== $revision ||
			! ps_pen_paper_wiki_config_terms_valid( $before ) ) { return ps_pen_paper_wiki_error(); }
		$after = $before; $after['revision']++; $after['sync'] = $policy;
		return ps_pen_paper_write_document_event( $universe->ID, $universe->ID, '_pspp_wiki', $before, $after,
			array( 'kind' => 'wiki_configured', 'visibility' => 'gm', 'recipient_id' => 0, 'fields' => array(), 'rules_revision' => 0 ), false );
	} );
}

function ps_pen_paper_wiki_sync_queue( $scope_id, $key, $before, $after ) {
	if ( ! in_array( $key, array( '_pspp_wiki', '_pspp_rulebook', '_pspp_item', '_pspp_npc', '_pspp_character', '_pspp_universe_link', '_pspp_rules', '_pspp_universe' ), true ) ) { return true; }
	if ( '_pspp_universe' === $key && ( $before['physics_symbols'] ?? array() ) === ( $after['physics_symbols'] ?? array() ) &&
		( $before['chapters'] ?? array() ) === ( $after['chapters'] ?? array() ) &&
		( $before['lifecycle'] ?? array() ) === ( $after['lifecycle'] ?? array() ) ) { return true; }
	$scope = ps_pen_paper_record_post( $scope_id );
	if ( ! $scope ) { return ps_pen_paper_wiki_sync_error(); }
	$link = 'pspp_universe' === $scope->post_type ? array( 'universe_id' => (int) $scope_id ) : ps_pen_paper_get_universe_link( $scope_id );
	if ( is_wp_error( $link ) ) { return $link; }
	$universes = array( $link['universe_id'] );
	if ( '_pspp_universe_link' === $key ) { $universes[] = $before['universe_id']; }
	$eligible = array();
	foreach ( array_unique( $universes ) as $id ) {
		if ( ! $id ) { continue; }
		$config = get_post_meta( $id, '_pspp_wiki', true );
		if ( '' === $config ) { continue; }
		if ( ! ps_pen_paper_valid_wiki_config( $config ) ) { return ps_pen_paper_wiki_error(); }
		if ( $config['enabled'] && array_filter( $config['sync'] ?? array(), static function ( $mode ) { return 'off' !== $mode; } ) ) {
			$eligible[] = (int) $id;
		}
	}
	if ( ! $eligible ) { return true; }
	$queued = get_post_meta( $scope_id, '_pspp_wiki_sync_dirty', true );
	if ( '' !== $queued && ! ps_pen_paper_valid_wiki_sync_job( $queued ) ) { return ps_pen_paper_wiki_sync_error(); }
	$job = array( 'token' => wp_generate_uuid4(), 'universes' => array_values( array_unique( array_merge( $eligible, $queued['universes'] ?? array() ) ) ) );
	sort( $job['universes'], SORT_NUMERIC );
	if ( ! update_post_meta( $scope_id, '_pspp_wiki_sync_dirty', $job ) || $job !== get_post_meta( $scope_id, '_pspp_wiki_sync_dirty', true ) ) {
		return ps_pen_paper_wiki_sync_error();
	}
	foreach ( $eligible as $id ) { $GLOBALS['pspp_wiki_sync_pending'][ $id ] = true; }
	return true;
}

function ps_pen_paper_valid_wiki_sync_job( $job ) {
	if ( ! is_array( $job ) || array_keys( $job ) !== array( 'token', 'universes' ) ||
		! is_string( $job['token'] ) || ! wp_is_uuid( $job['token'] ) || ! is_array( $job['universes'] ) || ! $job['universes'] ) { return false; }
	foreach ( $job['universes'] as $id ) { if ( ! is_int( $id ) || $id < 1 ) { return false; } }
	return true;
}

function ps_pen_paper_wiki_sync_scopes( $universe_id ) {
	$ids = array( $universe_id );
	foreach ( get_posts( array( 'post_type' => 'pspp_campaign', 'post_status' => 'private', 'posts_per_page' => -1,
		'meta_query' => array( array( 'key' => '_pspp_universe_link', 'value' => 's:11:"universe_id";i:' . $universe_id . ';', 'compare' => 'LIKE' ) ),
		'orderby' => 'ID', 'order' => 'ASC' ) ) as $scope ) {
		$link = ps_pen_paper_get_universe_link( (int) $scope->ID );
		if ( is_wp_error( $link ) ) { return $link; }
		if ( $universe_id === $link['universe_id'] ) { $ids[] = (int) $scope->ID; }
	}
	sort( $ids, SORT_NUMERIC );
	return $ids;
}

function ps_pen_paper_wiki_sync_section( $name, $text, $properties ) {
	$html = '<h2>' . esc_html__( 'Stammdaten', 'ps-pen-paper' ) . '</h2><h3>' . ps_pen_paper_wiki_public_text( $name ) . '</h3>' . ps_pen_paper_wiki_public_html( $text );
	if ( $properties ) {
		$html .= '<dl>';
		foreach ( $properties as $field ) {
			$html .= '<dt>' . ps_pen_paper_wiki_public_text( $field[0] ) . '</dt><dd>' . ps_pen_paper_wiki_public_html( (string) $field[1] ) . '</dd>';
		}
		$html .= '</dl>';
	}
	return "<!-- pspp:stammdaten:start -->\n" . $html . "\n<!-- pspp:stammdaten:end -->";
}

function ps_pen_paper_wiki_sync_sources( $universe, $scopes, $policy ) {
	$sources = array();
	$document = ps_pen_paper_universe_document( (int) $universe->ID );
	if ( is_wp_error( $document ) ) { return $document; }
	$lifecycle = $document['lifecycle'] ?? array( 'status' => 'active', 'children' => '' );
	if ( 'draft' === $lifecycle['status'] || ( 'trash' === $lifecycle['status'] && 'trash' === $lifecycle['children'] ) ) { return array(); }
	$symbols = ps_pen_paper_physics_symbol_registry_lookup( $document['physics_symbols'] ?? array() );
	$add = static function ( $scope_id, $key, $domain, $name, $text, $properties, $category, $paths ) use ( &$sources ) {
		$identity = $scope_id . ':' . $key;
		$payload = array( 'scope' => $scope_id, 'key' => $key, 'domain' => $domain, 'title' => $name,
			'section' => ps_pen_paper_wiki_sync_section( $name, $text, $properties ), 'category' => $category, 'paths' => $paths );
		$payload['hash'] = hash( 'sha256', serialize( $payload ) );
		$sources[ $identity ] = $payload;
	};
	if ( 'off' !== $policy['rules'] ) {
		foreach ( $scopes as $scope_id ) {
			if ( (int) $scope_id !== (int) $universe->ID ) {
				$lifecycle = ps_pen_paper_campaign_lifecycle( (int) $scope_id );
				if ( is_wp_error( $lifecycle ) ) { return $lifecycle; }
				if ( 'active' !== $lifecycle['status'] ) { continue; }
				$campaign = ps_pen_paper_record_post( (int) $scope_id );
				if ( ! $campaign || 'pspp_campaign' !== $campaign->post_type ) { return ps_pen_paper_wiki_sync_error(); }
				$chapter_status = ps_pen_paper_campaign_chapter_status( $campaign );
				if ( is_wp_error( $chapter_status ) ) { return $chapter_status; }
				if ( 'active' !== $chapter_status ) { continue; }
				$round = ps_pen_paper_play_round( (int) $scope_id );
				if ( is_wp_error( $round ) ) { return $round; }
				if ( $round ) {
					$source = ps_pen_paper_record_post( $round['source_id'] );
					if ( ! $source || 'pspp_campaign' !== $source->post_type || 'private' !== $source->post_status ) { return ps_pen_paper_wiki_sync_error(); }
					$source_state = ps_pen_paper_campaign_lifecycle( (int) $source->ID );
					$source_chapter = ps_pen_paper_campaign_chapter_status( $source );
					if ( is_wp_error( $source_state ) || is_wp_error( $source_chapter ) ) { return is_wp_error( $source_state ) ? $source_state : $source_chapter; }
					if ( 'active' !== $source_state['status'] || 'active' !== $source_chapter ) { continue; }
				}
			}
			$book = ps_pen_paper_rulebook_document( $scope_id );
			if ( is_wp_error( $book ) ) { return $book; }
			foreach ( $book['entries'] as $id => $entry ) {
				if ( 'group' !== $entry['visibility'] ) { continue; }
				$path = array(); $category_id = $entry['category'];
				while ( '' !== $category_id ) {
					$category = $book['categories'][ $category_id ];
					array_unshift( $path, array( 'key' => $scope_id . ':rule-category:' . $category_id, 'name' => $category['name'] ) );
					$category_id = $category['parent'];
				}
				$add( $scope_id, 'rule:' . $id, 'rules', $entry['name'], $entry['text'], array(), 'rules', array( $path ) );
			}
		}
	}
	$types = array( 'pspp_item' => 'items', 'pspp_npc' => 'bestiary', 'pspp_character' => 'characters' );
	foreach ( $types as $type => $domain ) {
		if ( 'off' === $policy[ $domain ] ) { continue; }
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'private', 'post_parent' => $universe->ID,
			'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $post ) {
			$properties = array(); $paths = array();
			if ( 'pspp_character' === $type ) {
				$state = ps_pen_paper_raw_character_state( $post->ID );
				if ( is_wp_error( $state ) ) { return $state; }
				if ( null === $state['active'] ) { continue; }
				$rules = ps_pen_paper_get_rules( $universe->ID );
				if ( ! ps_pen_paper_valid_character_snapshot( $state['active'], $rules ) ) { return ps_pen_paper_wiki_sync_error(); }
				$add( (int) $universe->ID, 'character:' . $post->ID, $domain, $state['active']['name'], '', array(), 'people',
					array( array( array( 'key' => 'characters', 'name' => __( 'Charaktere', 'ps-pen-paper' ) ) ) ) );
				continue;
			}
			$state = get_post_meta( $post->ID, 'pspp_item' === $type ? '_pspp_item' : '_pspp_npc', true );
			if ( 'pspp_item' === $type ? ! ps_pen_paper_valid_item_state( $state ) : ! ps_pen_paper_valid_npc_state( $state ) ) { return ps_pen_paper_wiki_sync_error(); }
			if ( 'pspp_item' === $type ? isset( $state['status'] ) : 'template' !== $state['status'] ) { continue; }
			$data = $state[ 'pspp_item' === $type ? 'item' : 'npc' ];
			if ( 'pspp_item' === $type ) {
				foreach ( $data['properties'] as $label => $value ) { $properties[] = array( $label, $value ); }
				$properties[] = array( __( 'Seltenheit', 'ps-pen-paper' ), $data['rarity_label'] );
				$fields = array_column( ps_pen_paper_get_rules( $universe->ID )['fields'], 'label', 'id' );
				foreach ( $data['bonuses'] as $id => $bonus ) {
					if ( ! isset( $fields[ $id ] ) ) { return ps_pen_paper_wiki_sync_error(); }
					$properties[] = array( sprintf( __( 'Bonus: %s', 'ps-pen-paper' ), $fields[ $id ] ), (string) $bonus );
				}
				$category = 'items';
			} else {
				foreach ( array_merge( $data['properties'], ps_pen_paper_npc_effective_values( $data ) ) as $field ) { $properties[] = array( $field['label'], (string) $field['value'] ); }
				if ( isset( $data['level'] ) ) { $properties[] = array( __( 'Stufe', 'ps-pen-paper' ), (string) $data['level'] ); }
				$category = 'enemy' === $data['kind'] ? 'enemies' : 'people';
			}
			if ( ps_pen_paper_entity_tags( $data ) ) {
				$tags = array();
				foreach ( ps_pen_paper_entity_tags( $data ) as $label ) {
					$tag_id = $symbols[ ps_pen_paper_physics_symbol_key( 'tag', 'universe', $label ) ] ?? null;
					$tags[] = $tag_id ? $document['physics_symbols'][ $tag_id ]['label'] : $label;
				}
				$properties[] = array( __( 'Tags', 'ps-pen-paper' ), implode( ', ', array_unique( $tags ) ) );
			}
			foreach ( ps_pen_paper_entity_tags( $data, 'categories' ) as $label ) {
				$symbol_key = ps_pen_paper_physics_symbol_key( 'category', 'pspp_item' === $type ? 'item' : 'npc', $label );
				$symbol_id = $symbols[ $symbol_key ] ?? null;
				$node = array( 'key' => $domain . ':category:' . ( $symbol_id ?? $label ),
					'name' => $symbol_id ? $document['physics_symbols'][ $symbol_id ]['label'] : $label );
				if ( $symbol_id ) {
					$node['aliases'] = array();
					foreach ( $document['physics_symbols'][ $symbol_id ]['keys'] as $alias ) { $node['aliases'][] = $domain . ':category:' . $alias; }
				}
				$paths[] = array( $node );
			}
			$add( (int) $universe->ID, ( 'pspp_item' === $type ? 'item:' : 'npc:' ) . $post->ID, $domain,
				$data['name'], $data['description'], $properties, $category, $paths ? $paths : array( array() ) );
		}
	}
	return $sources;
}

function ps_pen_paper_wiki_managed_articles( $universe_id ) {
	return get_posts( array( 'post_type' => 'psource_wiki', 'post_status' => array( 'draft', 'publish', 'private', 'pending', 'trash' ),
		'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'meta_key' => '_pspp_wiki_sync_universe', 'meta_value' => (string) $universe_id ) );
}

function ps_pen_paper_wiki_sync_term( $universe_id, $node, $parent, &$touched ) {
	$owner = $universe_id . ':' . $node['key'];
	$owners = array( $owner );
	foreach ( $node['aliases'] ?? array() as $alias ) { $owners[] = $universe_id . ':' . $alias; }
	$ids = get_terms( array( 'taxonomy' => 'psource_wiki_category', 'hide_empty' => false, 'fields' => 'ids',
		'meta_query' => array( array( 'key' => '_pspp_wiki_sync_owner', 'value' => array_values( array_unique( $owners ) ), 'compare' => 'IN' ) ) ) );
	if ( is_wp_error( $ids ) ) { return $ids; }
	if ( count( $ids ) > 1 ) { return ps_pen_paper_wiki_sync_error(); }
	$id = $ids ? (int) $ids[0] : 0;
	if ( $id ) {
		$term = get_term( $id, 'psource_wiki_category' );
		if ( ! $term || is_wp_error( $term ) ) { return ps_pen_paper_wiki_sync_error(); }
		if ( $term->name === $node['name'] && (int) $term->parent === $parent ) {
			$touched[] = $id;
			update_term_meta( $id, '_pspp_wiki_sync_owner', $owner );
			return get_term_meta( $id, '_pspp_wiki_sync_owner', true ) === $owner ? $id : ps_pen_paper_wiki_sync_error();
		}
	}
	$result = $id ? wp_update_term( $id, 'psource_wiki_category', array( 'name' => $node['name'], 'parent' => $parent ) )
		: wp_insert_term( $node['name'], 'psource_wiki_category', array( 'parent' => $parent, 'slug' => 'stammdaten-' . wp_generate_uuid4() ) );
	if ( is_wp_error( $result ) ) { return $result; }
	$id = (int) $result['term_id']; $touched[] = $id;
	update_term_meta( $id, '_pspp_wiki_sync_owner', $owner );
	if ( get_term_meta( $id, '_pspp_wiki_sync_owner', true ) !== $owner ) { return ps_pen_paper_wiki_sync_error(); }
	return ps_pen_paper_wiki_term_valid( $id, $node['name'], $parent ) ? $id : ps_pen_paper_wiki_sync_error();
}

function ps_pen_paper_wiki_managed_content( $content, $old_hash, $replacement ) {
	$start = '<!-- pspp:stammdaten:start -->'; $end = '<!-- pspp:stammdaten:end -->';
	if ( '' === $old_hash && 0 === substr_count( $content, $start ) && 0 === substr_count( $content, $end ) ) {
		return $content . "\n" . $replacement;
	}
	if ( 1 !== substr_count( $content, $start ) || 1 !== substr_count( $content, $end ) ) { return ps_pen_paper_wiki_sync_error(); }
	$from = strpos( $content, $start ); $to = strpos( $content, $end );
	if ( $to < $from ) { return ps_pen_paper_wiki_sync_error(); }
	$length = $to + strlen( $end ) - $from;
	if ( hash( 'sha256', substr( $content, $from, $length ) ) !== $old_hash ) { return ps_pen_paper_wiki_sync_error(); }
	return substr_replace( $content, $replacement, $from, $length );
}

function ps_pen_paper_wiki_sync_store( $id, $state ) {
	if ( ! ps_pen_paper_valid_wiki_managed_state( $state ) ) { return ps_pen_paper_wiki_sync_error(); }
	update_post_meta( $id, '_pspp_wiki_managed', wp_slash( $state ) );
	return $state === get_post_meta( $id, '_pspp_wiki_managed', true ) ? true : ps_pen_paper_wiki_sync_error();
}

function ps_pen_paper_valid_wiki_sync_payload( $payload ) {
	if ( ! is_array( $payload ) || array_keys( $payload ) !== array( 'scope', 'key', 'domain', 'title', 'section', 'category', 'paths', 'hash' ) ||
		! is_int( $payload['scope'] ) || $payload['scope'] < 1 || ! is_string( $payload['key'] ) ||
		! preg_match( '/^(rule:[a-f0-9-]{36}|(?:item|npc|character):[1-9][0-9]*)$/D', $payload['key'] ) ||
		! is_string( $payload['domain'] ) || ! isset( ps_pen_paper_wiki_sync_domains()[ $payload['domain'] ] ) ||
		! is_string( $payload['title'] ) || '' === trim( $payload['title'] ) || strlen( $payload['title'] ) > 200 ||
		! is_string( $payload['section'] ) || strlen( $payload['section'] ) > 1000000 ||
		! is_string( $payload['category'] ) || ! isset( ps_pen_paper_wiki_categories()[ $payload['category'] ] ) ||
		! is_array( $payload['paths'] ) || ! $payload['paths'] || count( $payload['paths'] ) > 200 ||
		! is_string( $payload['hash'] ) ) { return false; }
	foreach ( $payload['paths'] as $path ) {
		if ( ! is_array( $path ) || count( $path ) > 200 ) { return false; }
		foreach ( $path as $node ) {
			if ( ! is_array( $node ) || ! in_array( array_keys( $node ), array( array( 'key', 'name' ), array( 'key', 'name', 'aliases' ) ), true ) ||
				! is_string( $node['key'] ) || '' === $node['key'] || ! is_string( $node['name'] ) ||
				'' === trim( $node['name'] ) || strlen( $node['name'] ) > 200 ) { return false; }
			if ( isset( $node['aliases'] ) ) {
				if ( ! is_array( $node['aliases'] ) ) { return false; }
				foreach ( $node['aliases'] as $alias ) { if ( ! is_string( $alias ) || '' === $alias ) { return false; } }
			}
		}
	}
	$hash = $payload['hash']; unset( $payload['hash'] );
	return hash( 'sha256', serialize( $payload ) ) === $hash;
}

function ps_pen_paper_valid_wiki_managed_state( $state ) {
	if ( ! is_array( $state ) || array_keys( $state ) !== array( 'owner', 'domain', 'title', 'section_hash', 'hash', 'terms', 'pending', 'published' ) ||
		! is_array( $state['owner'] ) || array_keys( $state['owner'] ) !== array( 0, 1, 2 ) ||
		! is_int( $state['owner'][0] ) || $state['owner'][0] < 1 || ! is_int( $state['owner'][1] ) || $state['owner'][1] < 1 ||
		! is_string( $state['owner'][2] ) || ! is_string( $state['domain'] ) || ! isset( ps_pen_paper_wiki_sync_domains()[ $state['domain'] ] ) ||
		! is_string( $state['title'] ) || '' === trim( $state['title'] ) || strlen( $state['title'] ) > 200 ||
		! is_string( $state['section_hash'] ) || ( '' !== $state['section_hash'] && ! preg_match( '/^[a-f0-9]{64}$/D', $state['section_hash'] ) ) ||
		! is_string( $state['hash'] ) || ( '' !== $state['hash'] && ! preg_match( '/^[a-f0-9]{64}$/D', $state['hash'] ) ) ||
		! is_array( $state['terms'] ) || ! is_bool( $state['published'] ) ||
		( '' === $state['section_hash'] && ( '' !== $state['hash'] || ( null === $state['pending'] && $state['published'] ) ) ) ) { return false; }
	foreach ( $state['terms'] as $id ) { if ( ! is_int( $id ) || $id < 1 ) { return false; } }
	return null === $state['pending'] || ( ps_pen_paper_valid_wiki_sync_payload( $state['pending'] ) &&
		$state['pending']['scope'] === $state['owner'][1] && $state['pending']['key'] === $state['owner'][2] && $state['pending']['domain'] === $state['domain'] );
}

function ps_pen_paper_wiki_adopt_sources( $universe, $config, $sources, &$articles, &$touched ) {
	global $wpdb;
	$seen = array();
	foreach ( get_posts( array( 'post_type' => 'pspp_wiki_entry', 'post_status' => 'private', 'post_parent' => $universe->ID, 'posts_per_page' => -1 ) ) as $mapping ) {
		$legacy = get_post_meta( $mapping->ID, '_pspp_wiki_entry', true );
		if ( ! ps_pen_paper_valid_wiki_entry( $legacy ) ) { return ps_pen_paper_wiki_sync_error(); }
		if ( ! $legacy['source_id'] ) { continue; }
		$identity = $universe->ID . ':npc:' . $legacy['source_id'];
		if ( ! isset( $sources[ $identity ] ) ) { continue; }
		if ( isset( $seen[ $identity ] ) ) { return ps_pen_paper_wiki_sync_error(); }
		$seen[ $identity ] = true;
		if ( isset( $articles[ $identity ] ) ) { continue; }
		$id = $legacy['wiki_id'];
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID=%d FOR UPDATE", $id ) ) !== $id ) { return ps_pen_paper_wiki_sync_error(); }
		clean_post_cache( $id ); $post = get_post( $id );
		if ( ! $post || 'psource_wiki' !== $post->post_type || ! in_array( $post->post_status, array( 'draft', 'publish' ), true ) || '' !== $post->post_password ||
			array( (int) $universe->ID, (int) $mapping->ID ) !== get_post_meta( $id, '_pspp_wiki_owner', true ) ||
			'' !== get_post_meta( $id, '_pspp_wiki_managed', true ) || '' !== get_post_meta( $id, '_pspp_wiki_sync_universe', true ) ) { return ps_pen_paper_wiki_sync_error(); }
		$payload = $sources[ $identity ];
		$state = array( 'owner' => array( (int) $universe->ID, $payload['scope'], $payload['key'] ), 'domain' => $payload['domain'],
			'title' => $payload['title'], 'section_hash' => '', 'hash' => '', 'terms' => array( $config['categories'][ $legacy['category'] ]['id'] ),
			'pending' => $payload, 'published' => 'publish' === $post->post_status );
		$touched[] = 'post:' . $id;
		if ( ! add_post_meta( $id, '_pspp_wiki_sync_universe', (string) $universe->ID, true ) ) { return ps_pen_paper_wiki_sync_error(); }
		$saved = ps_pen_paper_wiki_sync_store( $id, $state );
		if ( is_wp_error( $saved ) ) { return $saved; }
		$articles[ $identity ] = $post;
	}
	foreach ( array( 'pspp_item' => 'item', 'pspp_npc' => 'npc' ) as $type => $kind ) {
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'private', 'post_parent' => $universe->ID, 'posts_per_page' => -1 ) ) as $entity ) {
			$identity = $universe->ID . ':' . $kind . ':' . $entity->ID;
			if ( ! isset( $sources[ $identity ] ) || isset( $articles[ $identity ] ) ) { continue; }
			$record = get_post_meta( $entity->ID, '_pspp_' . $kind, true );
			if ( ! isset( $record[ $kind ]['wiki'] ) ) { continue; }
			$url = $record[ $kind ]['wiki']['url'];
			$id = url_to_postid( $url );
			if ( ! $id ) {
				$query = wp_parse_url( $url, PHP_URL_QUERY );
				$args = array();
				if ( is_string( $query ) ) { parse_str( $query, $args ); }
				if ( isset( $args['psource_wiki'] ) && is_string( $args['psource_wiki'] ) ) {
					$candidate = get_page_by_path( $args['psource_wiki'], OBJECT, 'psource_wiki' );
					if ( $candidate && get_permalink( $candidate ) === $url ) { $id = (int) $candidate->ID; }
				}
			}
			if ( ! $id ) { return ps_pen_paper_wiki_sync_error(); }
			if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID=%d FOR UPDATE", $id ) ) !== $id ) { return ps_pen_paper_wiki_sync_error(); }
			clean_post_cache( $id );
			$binding = array( 'universe_id' => (int) $universe->ID, 'config' => $config );
			$source = ps_pen_paper_wiki_entity_source( $binding, $id );
			if ( is_wp_error( $source ) || $url !== $source['url'] ||
				'' !== get_post_meta( $id, '_pspp_wiki_managed', true ) ||
				'' !== get_post_meta( $id, '_pspp_wiki_owner', true ) ||
				'' !== get_post_meta( $id, '_pspp_wiki_sync_universe', true ) ) { return ps_pen_paper_wiki_sync_error(); }
			$payload = $sources[ $identity ];
			$state = array( 'owner' => array( (int) $universe->ID, $payload['scope'], $payload['key'] ), 'domain' => $payload['domain'],
				'title' => $payload['title'], 'section_hash' => '', 'hash' => '', 'terms' => array(),
				'pending' => $payload, 'published' => true );
			$touched[] = 'post:' . $id;
			if ( ! add_post_meta( $id, '_pspp_wiki_sync_universe', (string) $universe->ID, true ) ) { return ps_pen_paper_wiki_sync_error(); }
			$saved = ps_pen_paper_wiki_sync_store( $id, $state );
			if ( is_wp_error( $saved ) ) { return $saved; }
			$articles[ $identity ] = get_post( $id );
		}
	}
	return true;
}

function ps_pen_paper_wiki_sync_article( $universe, $config, $payload, $post, $publish, &$touched, &$notify ) {
	$id = $post ? (int) $post->ID : 0;
	$owner = array( (int) $universe->ID, $payload['scope'], $payload['key'] );
	$state = $id ? get_post_meta( $id, '_pspp_wiki_managed', true ) : array( 'owner' => $owner, 'domain' => $payload['domain'],
		'title' => $payload['title'], 'section_hash' => '', 'hash' => '', 'terms' => array(), 'pending' => null, 'published' => false );
	if ( ! ps_pen_paper_valid_wiki_sync_payload( $payload ) || ( $post && ! ps_pen_paper_valid_wiki_managed_state( $state ) ) ||
		$state['owner'] !== $owner || $state['domain'] !== $payload['domain'] ) { return ps_pen_paper_wiki_sync_error(); }
	if ( $post && ( ! in_array( $post->post_status, array( 'draft', 'publish' ), true ) || '' !== $post->post_password ||
		( $state['published'] && 'publish' !== $post->post_status ) ) ) { return ps_pen_paper_wiki_sync_error(); }
	$content = $post ? ps_pen_paper_wiki_managed_content( $post->post_content, $state['section_hash'], $payload['section'] ) : $payload['section'];
	if ( is_wp_error( $content ) ) { return $content; }
	if ( $post && $state['hash'] === $payload['hash'] && ( ! $publish || ( null === $state['pending'] && $state['published'] ) ) ) { return true; }
	if ( ! $publish && $post && 'publish' === $post->post_status ) {
		$state['pending'] = $payload;
		return ps_pen_paper_wiki_sync_store( $id, $state );
	}
	$terms = array();
	foreach ( $payload['paths'] as $path ) {
		$parent = $config['categories'][ $payload['category'] ]['id'];
		foreach ( $path as $node ) {
			$parent = ps_pen_paper_wiki_sync_term( (int) $universe->ID, $node, $parent, $touched );
			if ( is_wp_error( $parent ) ) { return $parent; }
		}
		$terms[] = $parent;
	}
	$terms = array_values( array_unique( $terms ) ); sort( $terms, SORT_NUMERIC );
	$existing_terms = $id ? wp_get_object_terms( $id, 'psource_wiki_category', array( 'fields' => 'ids' ) ) : array();
	if ( is_wp_error( $existing_terms ) ) { return $existing_terms; }
	$assigned = array_values( array_unique( array_merge( array_diff( $existing_terms, $state['terms'] ), $terms ) ) ); sort( $assigned, SORT_NUMERIC );
	$title = $post && $post->post_title !== $state['title'] ? $post->post_title : $payload['title'];
	$data = array( 'post_title' => $title, 'post_content' => $content, 'post_status' => $publish ? 'publish' : 'draft' );
	if ( $id ) { $data['ID'] = $id; }
	else {
		$data += array( 'post_type' => 'psource_wiki', 'post_author' => (int) $universe->post_author, 'post_name' => 'stammdaten-' . wp_generate_uuid4(),
			'comment_status' => 'closed', 'meta_input' => array( '_pspp_wiki_sync_universe' => (string) $universe->ID ) );
	}
	$saved = $id ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
	if ( is_wp_error( $saved ) || ! $saved ) { return is_wp_error( $saved ) ? $saved : ps_pen_paper_wiki_sync_error(); }
	$id = (int) $saved; $touched[] = 'post:' . $id;
	$result = wp_set_object_terms( $id, $assigned, 'psource_wiki_category' );
	if ( is_wp_error( $result ) ) { return $result; }
	clean_post_cache( $id ); $actual = get_post( $id );
	$actual_terms = wp_get_object_terms( $id, 'psource_wiki_category', array( 'fields' => 'ids', 'orderby' => 'term_id' ) );
	if ( ! $actual || 'psource_wiki' !== $actual->post_type || $actual->post_content !== $content || $actual->post_title !== $title ||
		$actual->post_status !== $data['post_status'] || $actual_terms !== $assigned ) { return ps_pen_paper_wiki_sync_error(); }
	$state['title'] = $payload['title']; $state['section_hash'] = hash( 'sha256', $payload['section'] ); $state['hash'] = $payload['hash'];
	$state['terms'] = $terms; $state['pending'] = $publish ? null : $payload; $state['published'] = $publish;
	if ( $publish ) { $notify[] = array( $id, $post ); }
	return ps_pen_paper_wiki_sync_store( $id, $state );
}

function ps_pen_paper_run_wiki_sync( $universe_id, $publish_id = 0, $expected = '' ) {
	if ( ! ps_pen_paper_wiki_available() ) { return ps_pen_paper_wiki_error(); }
	$universe = ps_pen_paper_get_universe( $universe_id );
	if ( ! $universe || ( $publish_id && ! ps_pen_paper_can_manage_wiki( $universe ) ) ) { return ps_pen_paper_wiki_error(); }
	$scopes = ps_pen_paper_wiki_sync_scopes( $universe_id );
	if ( is_wp_error( $scopes ) ) { return $scopes; }
	$touched = array(); $notify = array();
	$notifications = ps_pen_paper_wiki_suspend_notifications();
	try {
		$result = ps_pen_paper_physics_editor_locks( $scopes, function () use ( $universe, $scopes, $publish_id, $expected, &$touched, &$notify ) {
			return ps_pen_paper_wiki_transaction( $universe, function () use ( $universe, $scopes, $publish_id, $expected, &$touched, &$notify ) {
				global $wpdb;
				$universe = ps_pen_paper_get_universe( (int) $universe->ID );
				if ( ! $universe ) { return ps_pen_paper_wiki_error(); }
				$config = get_post_meta( $universe->ID, '_pspp_wiki', true );
				if ( ! ps_pen_paper_valid_wiki_config( $config ) || ! $config['enabled'] ) { return ps_pen_paper_wiki_error(); }
				if ( ! ps_pen_paper_wiki_config_terms_valid( $config ) || $scopes !== ps_pen_paper_wiki_sync_scopes( (int) $universe->ID ) ) { return ps_pen_paper_wiki_sync_error(); }
				$policy = $config['sync'] ?? ps_pen_paper_wiki_sync_default();
				$sources = ps_pen_paper_wiki_sync_sources( $universe, $scopes, $policy );
				if ( is_wp_error( $sources ) ) { return $sources; }
				$articles = array(); $approved = ! $publish_id;
				foreach ( ps_pen_paper_wiki_managed_articles( (int) $universe->ID ) as $post ) {
					$id = (int) $post->ID;
					if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE ID = %d FOR UPDATE", $id ) ) !== $id ) { return ps_pen_paper_wiki_sync_error(); }
					clean_post_cache( $id ); $post = get_post( $id ); $touched[] = 'post:' . $id;
					$state = get_post_meta( $id, '_pspp_wiki_managed', true );
					if ( ! ps_pen_paper_valid_wiki_managed_state( $state ) ||
						(int) $universe->ID !== $state['owner'][0] || ! isset( $policy[ $state['domain'] ] ) ) { return ps_pen_paper_wiki_sync_error(); }
					$identity = $state['owner'][1] . ':' . $state['owner'][2];
					if ( isset( $articles[ $identity ] ) ) { return ps_pen_paper_wiki_sync_error(); }
					$articles[ $identity ] = $post;
					if ( $publish_id === $id ) {
						if ( ! ps_pen_paper_can_manage_wiki( $universe ) || ! isset( $sources[ $identity ] ) ||
							! is_string( $expected ) || hash( 'sha256', serialize( $state ) ) !== $expected ||
							! isset( $state['pending']['hash'] ) || $state['pending']['hash'] !== $sources[ $identity ]['hash'] ) { return ps_pen_paper_wiki_sync_error(); }
						$approved = true;
					}
					if ( 'off' !== $policy[ $state['domain'] ] && ! isset( $sources[ $identity ] ) && in_array( $post->post_status, array( 'publish', 'draft' ), true ) ) {
						$saved = wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ), true );
						if ( is_wp_error( $saved ) || 'draft' !== get_post_status( $id ) ) { return ps_pen_paper_wiki_sync_error(); }
						$state['published'] = false; $state['pending'] = null; $state['hash'] = '';
						$saved = ps_pen_paper_wiki_sync_store( $id, $state );
						if ( is_wp_error( $saved ) ) { return $saved; }
					}
				}
				if ( ! $approved ) { return ps_pen_paper_wiki_sync_error(); }
				if ( ! $publish_id ) {
					$adopted = ps_pen_paper_wiki_adopt_sources( $universe, $config, $sources, $articles, $touched );
					if ( is_wp_error( $adopted ) ) { return $adopted; }
				}
				foreach ( $sources as $identity => $payload ) {
					$post = $articles[ $identity ] ?? null;
					if ( $publish_id && ( ! $post || $publish_id !== (int) $post->ID ) ) { continue; }
					$saved = ps_pen_paper_wiki_sync_article( $universe, $config, $payload, $post,
						$publish_id > 0 || 'publish' === $policy[ $payload['domain'] ], $touched, $notify );
					if ( is_wp_error( $saved ) ) { return $saved; }
				}
				return 0;
			} );
		} );
	} finally {
		ps_pen_paper_wiki_restore_notifications( $notifications );
		unset( $GLOBALS['pspp_wiki_sync_links'][ $universe_id ] );
		foreach ( $touched as $id ) {
			if ( is_string( $id ) ) { clean_post_cache( (int) substr( $id, 5 ) ); }
			else { clean_term_cache( $id, 'psource_wiki_category' ); }
		}
	}
	if ( true === $result ) { foreach ( $notify as $change ) { ps_pen_paper_wiki_notify_committed( $notifications, $change[0], $change[1] ); } }
	return $result;
}

function ps_pen_paper_wiki_sync_tick( $only_universe = 0 ) {
	$processed = array();
	$jobs = get_posts( array( 'post_type' => array( 'pspp_universe', 'pspp_campaign' ), 'post_status' => 'private',
		'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'meta_key' => '_pspp_wiki_sync_dirty' ) );
	foreach ( $jobs as $scope ) {
		$job = get_post_meta( $scope->ID, '_pspp_wiki_sync_dirty', true );
		if ( ! ps_pen_paper_valid_wiki_sync_job( $job ) ) {
			error_log( 'PS Pen & Paper: invalid Wiki sync job #' . (int) $scope->ID );
			continue;
		}
		$complete = true;
		foreach ( $job['universes'] as $id ) {
			if ( $only_universe && $id !== $only_universe ) { $complete = false; continue; }
			if ( ! isset( $processed[ $id ] ) ) {
				$config = get_post_meta( $id, '_pspp_wiki', true );
				$paused = ps_pen_paper_valid_wiki_config( $config ) && ( ! $config['enabled'] ||
					! array_filter( $config['sync'] ?? array(), static function ( $mode ) { return 'off' !== $mode; } ) );
				$processed[ $id ] = $paused ? true : ps_pen_paper_run_wiki_sync( $id );
			}
			if ( is_wp_error( $processed[ $id ] ) ) {
				$complete = false; $message = $processed[ $id ]->get_error_message();
				error_log( 'PS Pen & Paper: Wiki sync #' . $id . ': ' . $message );
				update_post_meta( $id, '_pspp_wiki_sync_error', wp_slash( $message ) );
			} else { delete_post_meta( $id, '_pspp_wiki_sync_error' ); }
		}
		if ( $complete && ! delete_post_meta( $scope->ID, '_pspp_wiki_sync_dirty', $job ) &&
			$job === get_post_meta( $scope->ID, '_pspp_wiki_sync_dirty', true ) ) {
			error_log( 'PS Pen & Paper: Wiki sync job could not be acknowledged #' . (int) $scope->ID );
		}
	}
}

function ps_pen_paper_wiki_sync_shutdown() {
	foreach ( array_keys( $GLOBALS['pspp_wiki_sync_pending'] ?? array() ) as $id ) { ps_pen_paper_wiki_sync_tick( (int) $id ); }
}

function ps_pen_paper_wiki_source_context( $post ) {
	$keys = array( 'pspp_item' => '_pspp_item', 'pspp_npc' => '_pspp_npc', 'pspp_character' => '_pspp_character' );
	if ( isset( $keys[ $post->post_type ] ) ) { return array( 'scope' => (int) $post->post_parent, 'key' => $keys[ $post->post_type ] ); }
	if ( 'pspp_campaign' === $post->post_type ) {
		$link = ps_pen_paper_get_universe_link( (int) $post->ID );
		return is_wp_error( $link ) ? $link : array( 'scope' => $link['universe_id'], 'key' => '_pspp_rulebook' );
	}
	return null;
}

function ps_pen_paper_wiki_queue_source_context( $context ) {
	if ( null === $context || ( ! is_wp_error( $context ) && ( ! $context['scope'] || ! get_post( $context['scope'] ) ) ) ) { return; }
	$result = is_wp_error( $context ) ? $context : ps_pen_paper_wiki_sync_queue( $context['scope'], $context['key'], array(), array() );
	if ( is_wp_error( $result ) ) { error_log( 'PS Pen & Paper: Wiki source withdrawal: ' . $result->get_error_message() ); }
}

function ps_pen_paper_wiki_source_status( $new_status, $old_status, $post ) {
	if ( $new_status !== $old_status && ( 'private' === $old_status || 'private' === $new_status ) ) { ps_pen_paper_wiki_queue_source_context( ps_pen_paper_wiki_source_context( $post ) ); }
}

function ps_pen_paper_wiki_source_deleting( $id, $post ) {
	$context = ps_pen_paper_wiki_source_context( $post );
	if ( null !== $context ) { $GLOBALS['pspp_wiki_deleted_sources'][ $id ] = $context; }
}

function ps_pen_paper_wiki_source_deleted( $id ) {
	if ( isset( $GLOBALS['pspp_wiki_deleted_sources'][ $id ] ) ) {
		$context = $GLOBALS['pspp_wiki_deleted_sources'][ $id ]; unset( $GLOBALS['pspp_wiki_deleted_sources'][ $id ] );
		ps_pen_paper_wiki_queue_source_context( $context );
	}
}

function ps_pen_paper_render_source_wiki_link( $scope, $key ) {
	if ( ! ps_pen_paper_wiki_available() ) { return; }
	$link = 'pspp_universe' === $scope->post_type ? array( 'universe_id' => (int) $scope->ID ) : ps_pen_paper_get_universe_link( (int) $scope->ID );
	if ( is_wp_error( $link ) ) { echo '<p role="alert">' . esc_html( $link->get_error_message() ) . '</p>'; return; }
	if ( ! $link['universe_id'] ) { return; }
	$universe_id = $link['universe_id'];
	if ( ! isset( $GLOBALS['pspp_wiki_sync_links'][ $universe_id ] ) ) {
		$links = array();
		foreach ( ps_pen_paper_wiki_managed_articles( $universe_id ) as $post ) {
			$state = get_post_meta( $post->ID, '_pspp_wiki_managed', true );
			if ( ps_pen_paper_valid_wiki_managed_state( $state ) && $universe_id === $state['owner'][0] &&
				'publish' === $post->post_status && '' === $post->post_password ) {
				$links[ $state['owner'][1] . ':' . $state['owner'][2] ] = (int) $post->ID;
			}
		}
		$GLOBALS['pspp_wiki_sync_links'][ $universe_id ] = $links;
	}
	$id = $GLOBALS['pspp_wiki_sync_links'][ $universe_id ][ $scope->ID . ':' . $key ] ?? 0;
	if ( $id ) { echo '<p><a href="' . esc_url( get_permalink( $id ) ) . '">' . esc_html__( 'Details im Weltlexikon', 'ps-pen-paper' ) . '</a></p>'; }
}
