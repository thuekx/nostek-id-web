<?php
/**
 * Plugin Name: Nostek Core
 * Description: Site structure for nostek.id that must survive a theme change: Topics taxonomy, breadcrumb, Topics list, table of contents, related and share blocks, page section menu, agent roles (writer, publisher, shop, diagnostics), SEO head tags, consent-gated analytics.
 * Version: 0.13.0
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Author: Nostek ID
 * License: GPL-2.0-or-later
 * Text Domain: nostek-core
 *
 * @package NostekCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NOSTEK_CORE_VERSION', '0.13.0' );
define( 'NOSTEK_CORE_FILE', __FILE__ );

require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/analytics.php';
require_once __DIR__ . '/includes/media.php';
require_once __DIR__ . '/includes/menus.php';
require_once __DIR__ . '/includes/footer-menus.php';
require_once __DIR__ . '/includes/slugs.php';
require_once __DIR__ . '/includes/redirects.php';
require_once __DIR__ . '/includes/icons.php';
require_once __DIR__ . '/includes/article.php';
require_once __DIR__ . '/includes/pages.php';
require_once __DIR__ . '/includes/author.php';
require_once __DIR__ . '/includes/elements.php';
require_once __DIR__ . '/includes/comments.php';
require_once __DIR__ . '/includes/shop-mode.php';
require_once __DIR__ . '/includes/product-urls.php';
require_once __DIR__ . '/includes/trash-guard.php';
require_once __DIR__ . '/includes/agent-rights.php';
require_once __DIR__ . '/includes/shop-rights.php';
require_once __DIR__ . '/includes/diagnostics.php';

add_action( 'init', 'nostek_core_register_topics' );
/**
 * Topics = subject hubs (AI, Cybersecurity, ...). Journal sections stay as
 * native categories (News, Insights, Guides & Tutorials, Reviews, Founder's Note).
 */
function nostek_core_register_topics() {
	register_taxonomy(
		'topic',
		array( 'post' ),
		array(
			'labels'            => array(
				'name'              => __( 'Topics', 'nostek-core' ),
				'singular_name'     => __( 'Topic', 'nostek-core' ),
				'all_items'         => __( 'All Topics', 'nostek-core' ),
				'edit_item'         => __( 'Edit Topic', 'nostek-core' ),
				'add_new_item'      => __( 'Add New Topic', 'nostek-core' ),
				'search_items'      => __( 'Search Topics', 'nostek-core' ),
				'menu_name'         => __( 'Topics', 'nostek-core' ),
				// Hierarchical taxonomies fall back to category wording otherwise.
				'view_item'         => __( 'View Topic', 'nostek-core' ),
				'update_item'       => __( 'Update Topic', 'nostek-core' ),
				'new_item_name'     => __( 'New Topic Name', 'nostek-core' ),
				'parent_item'       => __( 'Parent Topic', 'nostek-core' ),
				'parent_item_colon' => __( 'Parent Topic:', 'nostek-core' ),
				'not_found'         => __( 'No topics found.', 'nostek-core' ),
				'no_terms'          => __( 'No topics', 'nostek-core' ),
				'back_to_items'     => __( '&larr; Go to Topics', 'nostek-core' ),
				'item_link'         => __( 'Topic Link', 'nostek-core' ),
			),
			'hierarchical'      => true,
			'public'            => true,
			'show_in_rest'      => true,
			'show_admin_column' => true,
			'rewrite'           => array(
				'slug'       => 'topics',
				'with_front' => false,
			),
			// Contributors may pick Topics but only editors create or rename them.
			'capabilities'      => array(
				'manage_terms' => 'manage_categories',
				'edit_terms'   => 'manage_categories',
				'delete_terms' => 'manage_categories',
				'assign_terms' => 'edit_posts',
			),
		)
	);
}

add_filter( 'register_taxonomy_args', 'nostek_core_tag_caps', 10, 2 );
/**
 * Core lets anyone who can edit posts create tags. Here tags follow the same
 * rule as categories and Topics: editors create them, writers (and the
 * virtual-team agents) only pick existing ones.
 *
 * @param array  $args     Taxonomy arguments.
 * @param string $taxonomy Taxonomy name.
 * @return array
 */
function nostek_core_tag_caps( $args, $taxonomy ) {
	if ( 'post_tag' === $taxonomy ) {
		$args['capabilities'] = array(
			'manage_terms' => 'manage_categories',
			'edit_terms'   => 'manage_categories',
			'delete_terms' => 'manage_categories',
			'assign_terms' => 'edit_posts',
		);
	}
	return $args;
}

add_filter( 'pre_insert_term', 'nostek_core_block_tag_create', 10, 2 );
/**
 * The REST API lets anyone who may assign tags also create new ones, so the
 * capability above is not enough for /wp/v2/tags.
 *
 * @param string|WP_Error $term     Term name.
 * @param string          $taxonomy Taxonomy name.
 * @return string|WP_Error
 */
function nostek_core_block_tag_create( $term, $taxonomy ) {
	if ( 'post_tag' === $taxonomy && defined( 'REST_REQUEST' ) && REST_REQUEST && ! current_user_can( 'manage_categories' ) && ! ( function_exists( 'nostek_core_term_gate' ) && nostek_core_term_gate() ) ) {
		return new WP_Error( 'nostek_no_new_terms', __( 'Pick an existing tag, or create one with POST /nostek/v1/terms (agents) or as an editor.', 'nostek-core' ), array( 'status' => 403 ) );
	}
	return $term;
}

add_action( 'init', 'nostek_core_register_roles' );
/**
 * Capabilities of the virtual-team roles. Bump NOSTEK_CORE_ROLES_VERSION
 * whenever a list changes: existing sites then get the new caps once.
 *
 * "Nostek Agent": writes articles and pages, uploads images, picks Topics;
 * cannot publish, so everything lands as Pending Review.
 *
 * "Nostek Publisher": one account whose Application Password only the
 * owner-approval tool holds. It publishes a Pending Review article or page
 * after the owner approved it, and can fix or unpublish one on the owner's
 * word. It may move any author's draft or pending item to the Trash
 * (roles v3), never a live one and never permanently (includes/trash-guard.php).
 * No users, plugins, themes, settings or terms.
 *
 * @return array<string, array{0: string, 1: string[]}>
 */
function nostek_core_role_caps() {
	return array(
		'nostek_agent'     => array(
			__( 'Nostek Agent', 'nostek-core' ),
			array( 'read', 'edit_posts', 'delete_posts', 'edit_pages', 'delete_pages', 'upload_files' ),
		),
		'nostek_publisher' => array(
			__( 'Nostek Publisher', 'nostek-core' ),
			array(
				'read',
				'upload_files',
				'edit_posts',
				'edit_others_posts',
				'edit_published_posts',
				'publish_posts',
				'read_private_posts',
				'edit_pages',
				'edit_others_pages',
				'edit_published_pages',
				'publish_pages',
				'read_private_pages',
				'delete_posts',
				'delete_others_posts',
				'delete_pages',
				'delete_others_pages',
			),
		),
		// WEB-63 (CL-NOSTEK-NID-20261227-01): the writer agent's second
		// account for the shop catalogue. Products, variations, product
		// terms and coupons only; no orders, customers, settings or users,
		// no permanent delete, no term delete. Routes, field rules, audit,
		// undo and the daily cap: includes/shop-rights.php.
		'nostek_shop'      => array(
			__( 'Nostek Shop', 'nostek-core' ),
			array(
				'read',
				// Primitive caps too: product variations do not map meta caps.
				'read_product',
				'edit_product',
				'delete_product',
				'read_private_products',
				'edit_products',
				'edit_others_products',
				'edit_published_products',
				'edit_private_products',
				'publish_products',
				'delete_products',
				'delete_others_products',
				'delete_published_products',
				'delete_private_products',
				'manage_product_terms',
				'edit_product_terms',
				'assign_product_terms',
				'read_shop_coupon',
				'edit_shop_coupon',
				'delete_shop_coupon',
				'read_private_shop_coupons',
				'edit_shop_coupons',
				'edit_others_shop_coupons',
				'edit_published_shop_coupons',
				'edit_private_shop_coupons',
				'publish_shop_coupons',
				'delete_shop_coupons',
				'delete_others_shop_coupons',
				'delete_published_shop_coupons',
				'delete_private_shop_coupons',
			),
		),
		// WEB-63: read-only diagnostics for the developer agent
		// (includes/diagnostics.php). Nothing writable.
		'nostek_diag'      => array(
			__( 'Nostek Diagnostics', 'nostek-core' ),
			array( 'read', 'nostek_diagnostics' ),
		),
	);
}

const NOSTEK_CORE_ROLES_VERSION = 4;

function nostek_core_register_roles() {
	$stored = (int) get_option( 'nostek_core_roles_version', 0 );
	foreach ( nostek_core_role_caps() as $slug => $def ) {
		$role = get_role( $slug );
		if ( ! $role ) {
			add_role( $slug, $def[0], array_fill_keys( $def[1], true ) );
		} elseif ( $stored < NOSTEK_CORE_ROLES_VERSION ) {
			// Only adds: a cap the owner removed by hand on purpose comes back
			// with a version bump, never silently on every request.
			foreach ( $def[1] as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}
	if ( $stored < NOSTEK_CORE_ROLES_VERSION ) {
		update_option( 'nostek_core_roles_version', NOSTEK_CORE_ROLES_VERSION );
	}
}

add_action( 'init', 'nostek_core_register_source_id' );
/**
 * Stable id an agent gives each article, so re-sending the same article
 * updates it instead of creating a duplicate. WordPress drops the slug for
 * users who cannot publish, so the slug cannot serve as that id.
 */
function nostek_core_register_source_id() {
	foreach ( array( 'post', 'page' ) as $type ) {
		register_post_meta(
			$type,
			'nostek_source_id',
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}
}

add_action( 'init', 'nostek_core_register_mirror_state' );
/**
 * Staging only: what tools/mirror_content.py last copied from production
 * ("<production modified time>|<production media id>"), so an unchanged
 * article is skipped and its image is not uploaded twice.
 */
function nostek_core_register_mirror_state() {
	register_post_meta(
		'post',
		'nostek_mirror_state',
		array(
			'type'          => 'string',
			'single'        => true,
			'show_in_rest'  => true,
			'auth_callback' => static function () {
				return current_user_can( 'edit_others_posts' );
			},
		)
	);
}

add_filter( 'rest_post_query', 'nostek_core_rest_filter_source_id', 10, 2 );
add_filter( 'rest_page_query', 'nostek_core_rest_filter_source_id', 10, 2 );
/**
 * Allows GET /wp/v2/posts?nostek_source_id=<id> (and /pages) for users who can edit posts.
 *
 * @param array           $args    WP_Query arguments.
 * @param WP_REST_Request $request REST request.
 * @return array
 */
function nostek_core_rest_filter_source_id( $args, $request ) {
	$source_id = $request->get_param( 'nostek_source_id' );
	if ( is_string( $source_id ) && '' !== $source_id && current_user_can( 'edit_posts' ) ) {
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'key'   => 'nostek_source_id',
				'value' => sanitize_text_field( $source_id ),
			),
		);
	}
	return $args;
}

register_activation_hook( __FILE__, 'nostek_core_activate' );
function nostek_core_activate() {
	nostek_core_register_topics();
	flush_rewrite_rules();
	// WooCommerce registered its taxonomies before this plugin loaded: rebuild the shop rules on the next request.
	delete_option( 'nostek_core_product_urls_version' );
}

register_deactivation_hook( __FILE__, 'nostek_core_deactivate' );
/**
 * Our filters are still loaded while deactivating, so a flush here would keep
 * our rules: drop the stored rules instead and let WordPress rebuild them
 * (WooCommerce defaults again) on the next request.
 */
function nostek_core_deactivate() {
	delete_option( 'rewrite_rules' );
	delete_option( 'nostek_core_product_urls_version' );
}

add_action( 'init', 'nostek_core_register_blocks' );
function nostek_core_register_blocks() {
	wp_register_script(
		'nostek-core-blocks',
		plugins_url( 'assets/blocks.js', __FILE__ ),
		array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor' ),
		NOSTEK_CORE_VERSION,
		true
	);

	register_block_type(
		'nostek/breadcrumb',
		array(
			'api_version'     => 3,
			'title'           => __( 'Nostek Breadcrumb', 'nostek-core' ),
			'category'        => 'theme',
			'editor_script'   => 'nostek-core-blocks',
			'render_callback' => 'nostek_core_render_breadcrumb',
			'supports'        => array( 'html' => false ),
		)
	);

	register_block_type(
		'nostek/topics-list',
		array(
			'api_version'     => 3,
			'title'           => __( 'Nostek Topics List', 'nostek-core' ),
			'category'        => 'theme',
			'editor_script'   => 'nostek-core-blocks',
			'render_callback' => 'nostek_core_render_topics_list',
			'supports'        => array(
				'html'  => false,
				'align' => array( 'wide', 'full' ),
			),
		)
	);
}

/**
 * Breadcrumb trail as an array of [label, url|null], last item = current page.
 *
 * @return array<int, array{0: string, 1: string|null}>
 */
function nostek_core_breadcrumb_trail() {
	$trail = array( array( __( 'Home', 'nostek-core' ), home_url( '/' ) ) );

	$posts_page = (int) get_option( 'page_for_posts' );
	$journal    = $posts_page ? array( get_the_title( $posts_page ), get_permalink( $posts_page ) ) : null;

	if ( is_home() ) {
		$trail[] = array( $journal ? $journal[0] : __( 'Journal', 'nostek-core' ), null );
	} elseif ( is_singular( 'post' ) ) {
		if ( $journal ) {
			$trail[] = $journal;
		}
		$cats = get_the_category();
		if ( $cats ) {
			$trail[] = array( $cats[0]->name, get_category_link( $cats[0] ) );
		}
		// The post title is already the page heading; the ribbon stops at the section.
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$term = get_queried_object();
		if ( $term instanceof WP_Term && 'topic' === $term->taxonomy ) {
			$trail[] = array( __( 'Topics', 'nostek-core' ), null );
		} elseif ( $journal ) {
			$trail[] = $journal;
		}
		$trail[] = array( single_term_title( '', false ), null );
	} elseif ( is_page() ) {
		foreach ( array_reverse( get_post_ancestors( get_the_ID() ) ) as $ancestor ) {
			$trail[] = array( get_the_title( $ancestor ), get_permalink( $ancestor ) );
		}
		$trail[] = array( get_the_title(), null );
	} elseif ( is_search() ) {
		$trail[] = array( __( 'Search', 'nostek-core' ), null );
	} elseif ( is_author() ) {
		$trail[] = array( get_the_author_meta( 'display_name', (int) get_query_var( 'author' ) ), null );
	} elseif ( is_archive() ) {
		$trail[] = array( wp_strip_all_tags( get_the_archive_title() ), null );
	}

	return $trail;
}

function nostek_core_render_breadcrumb() {
	$trail = nostek_core_breadcrumb_trail();
	$parts = array();
	foreach ( $trail as $item ) {
		$parts[] = $item[1]
			? sprintf( '<a href="%s">%s</a>', esc_url( $item[1] ), esc_html( $item[0] ) )
			: sprintf( '<span aria-current="page">%s</span>', esc_html( $item[0] ) );
	}

	$wrapper = get_block_wrapper_attributes( array( 'class' => 'is-style-ribbon nostek-breadcrumb' ) );
	return sprintf(
		'<nav %s aria-label="%s">%s</nav>',
		$wrapper,
		esc_attr__( 'Breadcrumb', 'nostek-core' ),
		implode( '<span class="nostek-breadcrumb__sep" aria-hidden="true"> &#9656; </span>', $parts )
	);
}

function nostek_core_render_topics_list() {
	$terms = get_terms(
		array(
			'taxonomy'   => 'topic',
			'hide_empty' => false,
			'parent'     => 0,
		)
	);
	if ( is_wp_error( $terms ) || ! $terms ) {
		return '';
	}

	$items = '';
	foreach ( $terms as $term ) {
		$items .= sprintf(
			'<li class="nostek-topics__item"><a href="%s"><span class="nostek-topics__name">%s</span></a>%s</li>',
			esc_url( get_term_link( $term ) ),
			esc_html( $term->name ),
			$term->description ? '<p class="nostek-topics__desc">' . esc_html( $term->description ) . '</p>' : ''
		);
	}

	$wrapper = get_block_wrapper_attributes( array( 'class' => 'nostek-topics' ) );
	return sprintf( '<ul %s>%s</ul>', $wrapper, $items );
}

add_action( 'wp_enqueue_scripts', 'nostek_core_styles' );
add_action( 'enqueue_block_editor_assets', 'nostek_core_styles' );
function nostek_core_styles() {
	wp_enqueue_style( 'nostek-core', plugins_url( 'assets/nostek-core.css', __FILE__ ), array(), NOSTEK_CORE_VERSION );
}
