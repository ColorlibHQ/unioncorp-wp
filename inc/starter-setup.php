<?php
/** Starter setup adapter. All changes happen on explicit import. */
defined( 'ABSPATH' ) || exit;

const UNIONCORP_SETUP_OPTION          = UNIONCORP_SETUP_FLAG;
const UNIONCORP_OFFER_OPTION          = 'unioncorp_starter_offer';
const UNIONCORP_STARTER_EXTRA_OPTIONS = array();
const UNIONCORP_STARTER_DELETE_CHECKS = array( 'page', 'property', 'south_agent' );

function unioncorp_starter_missing_requirement( $site ) {
	return false;
}

function unioncorp_starter_variation( $site ) {
	return unioncorp_compose_variation( $site['colors'], $site['type'] );
}

function unioncorp_starter_preview_notice() {
	return __( 'Preview only. Links and forms are disabled. Nothing has been saved.', 'unioncorp' );
}

function unioncorp_can_build() {
	return current_user_can( 'edit_theme_options' ) && current_user_can( 'manage_options' ) && current_user_can( 'publish_pages' );
}

function unioncorp_starter_assets() {
	wp_enqueue_style( 'unioncorp-starter', get_parent_theme_file_uri( 'assets/starter.css' ), array(), UNIONCORP_VERSION );
}

function unioncorp_starter_stylesheet() {
	if ( get_option( UNIONCORP_STARTER_OPTION ) ) {
		unioncorp_starter_assets();
	}
}
add_action( 'wp_enqueue_scripts', 'unioncorp_starter_stylesheet', 30 );
add_action( 'enqueue_block_assets', 'unioncorp_starter_stylesheet', 30 );

/** Read a single plain-text value even if a malformed form submitted arrays. */
function unioncorp_starter_field( $values, $name, $fallback = '' ) {
	return isset( $values[ $name ] ) && is_string( $values[ $name ] ) && '' !== trim( $values[ $name ] )
		? sanitize_text_field( $values[ $name ] ) : $fallback;
}

function unioncorp_prepare_starter_choices( $site, $brand ) {
	// No pattern expansion, disk reads or registration on ordinary front-end requests.
	unioncorp_register_starter_sections();
	$pages = unioncorp_prepare_starter( $site );
	if ( is_wp_error( $pages ) ) {
		return $pages;
	}
	$site['one_page'] = 'one' === ( $brand['layout'] ?? '' );
	if ( $site['one_page'] && ! $site['pages'] ) {
		return new WP_Error( 'unioncorp_pages', __( 'This starter has no supporting sections.', 'unioncorp' ) );
	}
	// An off-site action is optional. The local enquiry page stays in navigation.
	$site['cta']      = unioncorp_starter_field( $brand, 'cta', $site['cta'] );
	$site['headline'] = unioncorp_starter_field( $brand, 'headline', $site['headline'] );
	$site['summary']  = unioncorp_starter_field( $brand, 'summary', $site['summary'] );
	$site['url']      = esc_url_raw( unioncorp_starter_field( $brand, 'url' ), array( 'https', 'http' ) );
	if ( ! empty( $brand['url'] ) && ( ! $site['url'] || ! wp_parse_url( $site['url'], PHP_URL_HOST ) ) ) {
		return new WP_Error( 'unioncorp_destination', __( 'Enter a complete web address or leave the action URL empty.', 'unioncorp' ) );
	}
	foreach ( array( 'colors', 'type' ) as $part ) {
		$name = unioncorp_starter_field( $brand, $part );
		if ( $name && isset( unioncorp_starter_styles( $part )[ $name ] ) ) {
			$site[ $part ] = $name;
		}
	}
	foreach ( $site['items'] as $i => $item ) {
		$site['items'][ $i ][0] = unioncorp_starter_field( $brand, 'item' . $i, $item[0] );
		$site['items'][ $i ][1] = unioncorp_starter_field( $brand, 'detail' . $i, $item[1] );
	}
	$site['anchors'] = array_map( static function ( $page ) {
		return $page['title'];
	}, $site['pages'] );
	foreach ( $pages as $key => $unused ) {
		$content = unioncorp_starter_section( $site, $key );
		$pages[ $key ] = unioncorp_lock_starter_sections( $content );
	}
	if ( $site['one_page'] ) {
		$pages = array( 'home' => implode( "\n\n", $pages ) );
	}
	return array( 'site' => $site, 'pages' => $pages );
}

function unioncorp_starter_styles( $part ) {
	$folder = 'colors' === $part ? 'colors' : 'typography';
	$styles = array();
	foreach ( (array) glob( get_parent_theme_file_path( 'styles/' . $folder . '/*.json' ) ) as $file ) {
		$data = wp_json_file_decode( $file, array( 'associative' => true ) );
		if ( isset( $data['title'] ) ) {
			$styles[ basename( $file, '.json' ) ] = $data['title'];
		}
	}
	return $styles;
}

function unioncorp_starter_save_brand( $brand, $draft ) {
	$title = unioncorp_starter_field( $brand, 'title' );
	if ( $title ) {
		update_option( 'blogname', $title );
	}
	if ( ! empty( $brand['logo'] ) ) {
		$logo = absint( $brand['logo'] );
		if ( ! wp_attachment_is_image( $logo ) || ! current_user_can( 'edit_post', $logo ) ) {
			return new WP_Error( 'unioncorp_logo', __( 'Choose an image you can edit in the Media Library.', 'unioncorp' ) );
		}
		set_theme_mod( 'custom_logo', $logo );
	}
	return true;
}

function unioncorp_starter_destination( $role, $created ) {
	if ( isset( $created[ $role ] ) ) {
		return get_permalink( $created[ $role ] );
	}
	return home_url( '/#cl-' . $role );
}

function unioncorp_starter_resolve( $markup, $site, $created ) {
	foreach ( array( 'action' => 'contact', 'catalog' => 'catalog', 'story' => 'story' ) as $token => $role ) {
		$url = 'action' === $token && $site['url'] ? $site['url'] : unioncorp_starter_destination( $role, $created );
		$markup = str_replace( 'href="#cl-' . $token . '"', 'href="' . esc_url( $url ) . '"', $markup );
	}
	return $markup;
}

function unioncorp_starter_menu_items( $site, $created ) {
	$items = '';
	foreach ( $site['anchors'] as $role => $label ) {
		$link = array( 'label' => $label, 'url' => unioncorp_starter_destination( $role, $created ) );
		if ( isset( $created[ $role ] ) ) {
			$link += array( 'id' => $created[ $role ], 'kind' => 'post-type', 'type' => 'page' );
		}
		$items .= '<!-- wp:navigation-link ' . serialize_block_attributes( $link ) . ' /-->';
	}
	return $items;
}

function unioncorp_build_starter_site( $slug, $site, $pages ) {
	$ids = array();
	foreach ( $pages as $role => $content ) {
		$title = 'home' === $role ? $site['title'] : $site['pages'][ $role ]['title'];
		$id = wp_insert_post( wp_slash( array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_title'     => $title,
			'post_content'   => $content,
			'page_template'  => 'page-no-title',
			'comment_status' => 'closed',
		) ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$ids[ $role ] = $id;
	}
	foreach ( $ids as $role => $id ) {
		$markup = unioncorp_starter_resolve( $pages[ $role ], $site, $ids );
		if ( $markup !== $pages[ $role ] ) {
			$result = wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $markup ) ), true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
	}
	$nav = wp_insert_post( array(
		'post_type'    => 'wp_navigation',
		'post_status'  => 'publish',
		'post_title'   => $site['title'],
		'post_content' => wp_slash( unioncorp_starter_menu_items( $site, $ids ) ),
	), true );
	if ( is_wp_error( $nav ) ) {
		return $nav;
	}
	update_option( UNIONCORP_STARTER_NAV_OPTION, $nav );
	$result = unioncorp_apply_starter_styles( $site );
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	foreach ( array( 'header' => __( 'Header', 'unioncorp' ), 'footer' => __( 'Footer', 'unioncorp' ) ) as $role => $title ) {
		$content = unioncorp_starter_resolve( unioncorp_starter_section( $site, $role ), $site, $ids );
		$content = str_replace( '{"overlayMenu":"mobile"}', serialize_block_attributes( array( 'overlayMenu' => 'mobile', 'ref' => $nav ) ), $content );
		$result = unioncorp_save_part( $role, $title, $content );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
	}
	$state = array( 'slug' => $slug, 'pages' => $ids, 'items' => $site['items'] );
	update_option( UNIONCORP_STARTER_OPTION, $state );
	update_option( UNIONCORP_SETUP_OPTION, 'starter' );
	update_option( 'page_on_front', $ids['home'] );
	update_option( 'show_on_front', 'page' );
	if ( get_option( UNIONCORP_STARTER_OPTION ) !== $state || (int) get_option( 'page_on_front' ) !== $ids['home'] ||
		'page' !== get_option( 'show_on_front' ) || (int) get_option( UNIONCORP_STARTER_NAV_OPTION ) !== $nav ) {
		return new WP_Error( 'unioncorp_settings', __( 'Could not save your starter settings.', 'unioncorp' ) );
	}
	return $ids;
}

/** Keep form choices in sync with native heading edits on the catalog page. */
function unioncorp_starter_item_names() {
	$active = get_option( UNIONCORP_STARTER_OPTION, array() );
	if ( ! empty( $active['preview'] ) ) {
		return array_column( $active['items'], 0 );
	}
	if ( empty( $active['pages'] ) ) {
		return array();
	}
	$id = $active['pages']['catalog'] ?? $active['pages']['home'];
	$page = get_post( $id );
	if ( ! $page || 'publish' !== $page->post_status || $page->post_password ) {
		return array();
	}
	$names = array();
	$walk = static function ( $blocks ) use ( &$walk, &$names ) {
		foreach ( $blocks as $block ) {
			if ( 'core/heading' === $block['blockName'] && in_array( 'cl-item', explode( ' ', $block['attrs']['className'] ?? '' ), true ) ) {
				$name = sanitize_text_field( html_entity_decode( wp_strip_all_tags( $block['innerHTML'] ), ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== $name ) {
					$names[] = $name;
				}
			}
			if ( $block['innerBlocks'] ) {
				$walk( $block['innerBlocks'] );
			}
		}
	};
	$walk( parse_blocks( $page->post_content ) );
	return $names;
}

/** Leave ordinary enquiry forms unchanged until a starter has been applied. */
add_filter( 'unioncorp_enquiry_fields', static function ( $fields ) {
	$services = unioncorp_starter_item_names();
	if ( $services ) {
		$fields = array(
			'service' => array(
				'label'    => __( 'Service of interest', 'unioncorp' ),
				'type'     => 'select',
				'options'  => $services,
				'required' => false,
			),
		) + $fields;
	}
	return $fields;
}, 5 );

function unioncorp_starter_samples_for_import( $slug, $site ) {
	return array();
}

function unioncorp_add_samples( $rows, &$new ) {
	return true;
}
