<?php
/**
 * Nostek theme setup.
 *
 * Design tokens live in theme.json. This file loads the retro layer
 * (textures, 3D title, ribbon, frames), the motion layer (sticky header,
 * mega menu, sliders, ticker, reveal) and registers the block styles that
 * editors pick from the Styles panel.
 *
 * @package Nostek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NOSTEK_THEME_VERSION', wp_get_theme()->get( 'Version' ) );

add_action( 'after_setup_theme', 'nostek_setup' );
function nostek_setup() {
	add_theme_support( 'editor-styles' );
	add_editor_style( array( 'assets/css/retro.css', 'assets/css/editorial.css', 'assets/css/elements.css' ) );
	load_theme_textdomain( 'nostek', get_template_directory() . '/languages' );
	add_theme_support( 'woocommerce' );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );
}

add_action( 'wp_enqueue_scripts', 'nostek_enqueue_styles' );
function nostek_enqueue_styles() {
	wp_enqueue_style(
		'nostek-retro',
		get_template_directory_uri() . '/assets/css/retro.css',
		array(),
		NOSTEK_THEME_VERSION
	);
	wp_enqueue_style(
		'nostek-motion',
		get_template_directory_uri() . '/assets/css/motion.css',
		array( 'nostek-retro' ),
		NOSTEK_THEME_VERSION
	);
	wp_enqueue_style(
		'nostek-editorial',
		get_template_directory_uri() . '/assets/css/editorial.css',
		array( 'nostek-motion' ),
		NOSTEK_THEME_VERSION
	);
	wp_enqueue_style(
		'nostek-elements',
		get_template_directory_uri() . '/assets/css/elements.css',
		array( 'nostek-editorial' ),
		NOSTEK_THEME_VERSION
	);
	if ( is_singular() && ( comments_open() || get_comments_number() ) ) {
		wp_enqueue_style(
			'nostek-comments',
			get_template_directory_uri() . '/assets/css/comments.css',
			array( 'nostek-editorial' ),
			NOSTEK_THEME_VERSION
		);
	}
	if ( class_exists( 'WooCommerce' ) ) {
		wp_enqueue_style(
			'nostek-shop',
			get_template_directory_uri() . '/assets/css/shop.css',
			array( 'nostek-editorial' ),
			NOSTEK_THEME_VERSION
		);
	}
	wp_enqueue_script(
		'nostek-portal',
		get_template_directory_uri() . '/assets/js/portal.js',
		array(),
		NOSTEK_THEME_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	wp_enqueue_script(
		'nostek-motion',
		get_template_directory_uri() . '/assets/js/motion.js',
		array(),
		NOSTEK_THEME_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}

add_action( 'init', 'nostek_register_block_styles' );
function nostek_register_block_styles() {
	$styles = array(
		'core/heading'   => array(
			'title-3d' => __( 'Retro 3D', 'nostek' ),
			'divider'  => __( 'Section divider', 'nostek' ),
		),
		'core/paragraph' => array(
			'ribbon' => __( 'Ribbon', 'nostek' ),
			'kicker' => __( 'Kicker', 'nostek' ),
		),
		'core/group'     => array(
			'frame'        => __( 'Double frame', 'nostek' ),
			'band'         => __( 'Spray band', 'nostek' ),
			'info'         => __( 'Info box', 'nostek' ),
			'info-success' => __( 'Success box', 'nostek' ),
			'info-error'   => __( 'Error box', 'nostek' ),
			'info-warning' => __( 'Warning box', 'nostek' ),
			'sunburst'     => __( 'Sunburst', 'nostek' ),
			'slider'       => __( 'Slider', 'nostek' ),
			'carousel'     => __( 'Carousel', 'nostek' ),
			'torn'         => __( 'Pita tepi sobek', 'nostek' ),
			'card-frame'   => __( 'Kartu bingkai ganda', 'nostek' ),
			'card-teal'    => __( 'Kartu teal', 'nostek' ),
			'card-stamp'   => __( 'Kartu stempel merah', 'nostek' ),
		),
		'core/button'    => array(
			'ruled'  => __( 'Ruled', 'nostek' ),
			'offset' => __( 'Offset', 'nostek' ),
		),
		'core/details'   => array(
			'accordion' => __( 'Accordion', 'nostek' ),
			'toggle'    => __( 'Toggle', 'nostek' ),
		),
		'core/image'     => array(
			'sepia'    => __( 'Sepia', 'nostek' ),
			'polaroid' => __( 'Polaroid', 'nostek' ),
			'icon'     => __( 'Ikon bulat', 'nostek' ),
		),
		'core/gallery'   => array(
			'polaroid' => __( 'Polaroid', 'nostek' ),
		),
		'core/list'      => array(
			'check' => __( 'Centang', 'nostek' ),
			'arrow' => __( 'Panah', 'nostek' ),
			'steps' => __( 'Langkah bernomor', 'nostek' ),
		),
		'core/embed'     => array(
			'tv' => __( 'TV jadul', 'nostek' ),
		),
		'core/video'     => array(
			'tv' => __( 'TV jadul', 'nostek' ),
		),
	);

	foreach ( $styles as $block => $variations ) {
		foreach ( $variations as $name => $label ) {
			register_block_style(
				$block,
				array(
					'name'  => $name,
					'label' => $label,
				)
			);
		}
	}
}

add_action( 'init', 'nostek_register_pattern_categories' );
function nostek_register_pattern_categories() {
	register_block_pattern_category( 'nostek', array( 'label' => __( 'Nostek', 'nostek' ) ) );
	register_block_pattern_category(
		'nostek-elements',
		array(
			'label'       => __( 'Nostek – Elemen', 'nostek' ),
			'description' => __( 'Info box, accordion, toggle, tabs, progress bar, list, gambar, video, chart, slider dan pita tepi sobek.', 'nostek' ),
		)
	);
}

/*
 * Article grids (home.html, archive.html, author.html, search.html,
 * index.html) inherit the main query, so WordPress takes the page size from
 * Settings > Reading (10 by default) and ignores the block's perPage. 10 cards
 * in a 4-column grid leave the last row half empty. 12 fills every row at 4,
 * 3, 2 and 1 columns. Shop pages keep WooCommerce's own page size.
 */
const NOSTEK_CARDS_PER_PAGE = 12;

add_action( 'pre_get_posts', 'nostek_cards_per_page' );
function nostek_cards_per_page( $query ) {
	if ( is_admin() || ! $query->is_main_query() || $query->is_feed() ) {
		return;
	}
	if ( ! ( $query->is_home() || $query->is_archive() || $query->is_search() ) ) {
		return;
	}
	$shop_tax = get_object_taxonomies( 'product' );
	if ( $query->is_post_type_archive( 'product' ) || ( $shop_tax && $query->is_tax( $shop_tax ) ) ) {
		return;
	}
	$query->set( 'posts_per_page', (int) apply_filters( 'nostek_cards_per_page', NOSTEK_CARDS_PER_PAGE ) );
}

/*
 * "Baca Juga" carousel (pattern nostek/post-carousel, queryId 32): leave out
 * the article the visitor is reading.
 */
add_filter( 'query_loop_block_query_vars', 'nostek_carousel_exclude_current', 10, 2 );
function nostek_carousel_exclude_current( $query, $block ) {
	if ( 32 === (int) ( $block->context['queryId'] ?? 0 ) && is_singular() ) {
		$query['post__not_in'] = array_merge( (array) ( $query['post__not_in'] ?? array() ), array( get_queried_object_id() ) );
	}
	return $query;
}

/*
 * Dark mode: set <html data-mode> before first paint so the page never
 * flashes light. The header toggle stores the visitor's pick; without a
 * pick the system setting decides.
 */
add_action( 'wp_head', 'nostek_mode_script', 0 );
function nostek_mode_script() {
	echo "<script>(function(d){var m;try{m=localStorage.getItem('nostek-mode')}catch(e){}if(m!=='dark'&&m!=='light'){m=window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'}d.documentElement.setAttribute('data-mode',m)})(document);</script>\n";
}

/*
 * Brand icons from the theme until a Site Icon is set in Settings > General.
 */
add_action( 'wp_head', 'nostek_brand_icons', 2 );
function nostek_brand_icons() {
	if ( has_site_icon() ) {
		return;
	}
	$dir = get_template_directory_uri() . '/assets/img/brand/';
	printf( '<link rel="icon" href="%s" sizes="any">' . "\n", esc_url( $dir . 'favicon.ico' ) );
	printf( '<link rel="icon" href="%s" type="image/svg+xml">' . "\n", esc_url( $dir . 'nostek-mark.svg' ) );
	printf( '<link rel="apple-touch-icon" href="%s">' . "\n", esc_url( $dir . 'apple-touch-icon.png' ) );
	echo '<meta name="theme-color" content="#2c4a42">' . "\n";
}

/*
 * Active nav item. Core only marks links to a post or page by id; the
 * header uses custom URLs, so compare the link path with the request path.
 * A submenu parent is active when one of its links is.
 */
add_filter( 'render_block_core/navigation-link', 'nostek_mark_current_link', 10, 2 );
function nostek_mark_current_link( $content, $block ) {
	$url = $block['attrs']['url'] ?? '';
	if ( '' === $url || false !== strpos( $content, 'current-menu-item' ) ) {
		return $content;
	}
	if ( nostek_url_path( $url ) !== nostek_url_path( $_SERVER['REQUEST_URI'] ?? '/' ) ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( $tags->next_tag( 'li' ) ) {
		$tags->add_class( 'current-menu-item' );
		if ( $tags->next_tag( 'a' ) ) {
			$tags->set_attribute( 'aria-current', 'page' );
		}
	}
	return $tags->get_updated_html();
}

add_filter( 'render_block_core/navigation-submenu', 'nostek_mark_current_parent', 10, 2 );
function nostek_mark_current_parent( $content, $block ) {
	if ( false === strpos( $content, 'current-menu-item' ) ) {
		return $content;
	}
	$tags = new WP_HTML_Tag_Processor( $content );
	if ( $tags->next_tag( 'li' ) ) {
		$tags->add_class( 'current-menu-ancestor' );
	}
	return $tags->get_updated_html();
}

function nostek_url_path( $url ) {
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );
	return '/' . trim( $path, '/' );
}

/*
 * Page layouts (WEB-40). The default page template is the reading layout:
 * narrow text column, section menu + table of contents on the left, help
 * box + Services on the right. A page built from full-width sections
 * (a slider or a full-width block other than the torn paper band) gets the
 * landing layout instead, so banners and bands stay edge to edge. A top-level
 * block with class nk-page-rails keeps the side panels (WEB-54). A template picked in the editor
 * (or `template` over the REST API) always wins: "page-rails" keeps the side
 * panels whatever the content, "page-landing" forces full width (WEB-53).
 */
add_filter( 'page_template_hierarchy', 'nostek_page_layout_hierarchy' );
function nostek_page_layout_hierarchy( $templates ) {
	$page = get_queried_object();
	if ( ! $page instanceof WP_Post || 'page' !== $page->post_type || get_page_template_slug( $page ) ) {
		return $templates;
	}
	if ( nostek_page_wants_rails( $page->post_content ) ) {
		array_unshift( $templates, 'page-rails.php' );
		return $templates;
	}
	if ( nostek_page_is_landing( $page->post_content ) ) {
		array_unshift( $templates, 'page-landing.php' );
	}
	return $templates;
}

/**
 * True when a top-level block carries the class nk-page-rails (WEB-54): the
 * same result as the template page-rails, for writers whose tools can only send
 * content (no template field).
 *
 * @param string $content Raw block markup.
 * @return bool
 */
function nostek_page_wants_rails( $content ) {
	foreach ( parse_blocks( (string) $content ) as $block ) {
		$classes = ' ' . ( $block['attrs']['className'] ?? '' ) . ' ';
		if ( str_contains( $classes, ' nk-page-rails ' ) ) {
			return true;
		}
	}
	return false;
}

/**
 * True when the page content has a top-level slider or a top-level
 * full-width block other than the torn paper band.
 *
 * @param string $content Raw block markup.
 * @return bool
 */
function nostek_page_is_landing( $content ) {
	foreach ( parse_blocks( (string) $content ) as $block ) {
		if ( empty( $block['blockName'] ) ) {
			continue;
		}
		if ( 'nostek/slider' === $block['blockName'] ) {
			return true;
		}
		// A torn paper band is a section divider: it sits in the content
		// column on a side-panel page and never makes a page landing (WEB-54).
		$classes = ' ' . ( $block['attrs']['className'] ?? '' ) . ' ';
		if ( 'full' === ( $block['attrs']['align'] ?? '' ) && ! str_contains( $classes, ' is-style-torn ' ) ) {
			return true;
		}
	}
	return false;
}

/*
 * Enlarge on click (WEB-51): theme.json turns the core lightbox on for every
 * image that has no link. Icons and the brand hero art are decoration, so they
 * stay still unless the editor switched "Expand on click" on for that image.
 */
add_filter( 'render_block_data', 'nostek_lightbox_skip_decoration' );
/**
 * Switch the lightbox off for decorative images.
 *
 * @param array $block Parsed block.
 * @return array
 */
function nostek_lightbox_skip_decoration( $block ) {
	if ( 'core/image' !== ( $block['blockName'] ?? '' ) || isset( $block['attrs']['lightbox'] ) ) {
		return $block;
	}
	$classes = ' ' . ( $block['attrs']['className'] ?? '' ) . ' ';
	if ( str_contains( $classes, ' is-style-icon ' ) || str_contains( $classes, ' nk-brand-hero__art ' ) ) {
		$block['attrs']['lightbox'] = array( 'enabled' => false );
	}
	return $block;
}

/*
 * Broken post markup guard (WEB-55): a post whose saved HTML misses a closing
 * tag (an agent or a hand edit dropped one `</div>`) used to swallow the right
 * side panel, the "Baca Juga" carousel and the comments into the article
 * column. The rendered post content is closed off on its own, so the page
 * layout around it always stays intact. Balanced content is left untouched.
 */
add_filter( 'render_block_core/post-content', 'nostek_balance_post_content' );
/**
 * Close any container tag left open by the post content.
 *
 * @param string $html Rendered post content block.
 * @return string
 */
function nostek_balance_post_content( $html ) {
	if ( ! nostek_html_is_unbalanced( $html ) ) {
		return $html;
	}
	return force_balance_tags( $html );
}

/**
 * Whether container tags (div, section, figure, details, lists, ...) open and
 * close the same number of times.
 *
 * @param string $html HTML.
 * @return bool
 */
function nostek_html_is_unbalanced( $html ) {
	foreach ( array( 'div', 'section', 'article', 'aside', 'figure', 'details', 'ul', 'ol', 'blockquote', 'table' ) as $tag ) {
		$open  = preg_match_all( '#<' . $tag . '[\s>]#i', $html );
		$close = preg_match_all( '#</' . $tag . '\s*>#i', $html );
		if ( $open !== $close ) {
			return true;
		}
	}
	return false;
}
