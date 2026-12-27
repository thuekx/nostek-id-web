<?php
/**
 * Rights of the virtual-team roles to keep the site in order without a
 * person (WEB-57, request CL-NOSTEK-20261206-01, Nostek Core 0.12.0).
 *
 * All under /wp-json/nostek/v1/, for users whose roles include Nostek Agent
 * or Nostek Publisher (an administrator may call them too). Every change is
 * audited (who, what, before, after, time WIB: GET /nostek/v1/agent-audit and
 * one PHP error-log line) and can be undone. Nothing is deleted permanently.
 *
 * 1. Terms   POST   /terms              create a tag, category or Topic
 *            DELETE /terms/<id>         remove one the same user created, only while no post uses it
 * 2. Menus   GET    /menu/<slug>        items of a header / footer menu
 *            PUT    /menu/<slug>        replace its items (snapshot first)
 *            GET    /menu/<slug>/snapshots, POST /menu/<slug>/restore
 * 3. Redirects GET / POST /redirects, DELETE /redirects/<id>: 301 old path -> new path on this site
 * 4. Media   POST   /media/<id>/hide | /media/<id>/unhide; GET /media/hidden
 *
 * Plus the video rules of CL-NOSTEK-20261129-01: a core/video block saved by
 * these roles plays from this site or its media server and has a poster.
 *
 * @package NostekCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NOSTEK_CORE_TERM_TAXONOMIES  = array( 'post_tag', 'category', 'topic' );
const NOSTEK_CORE_TERMS_PER_DAY    = 5;
const NOSTEK_CORE_AUDIT_KEEP       = 1000;
const NOSTEK_CORE_SNAPSHOTS_KEEP   = 20;
const NOSTEK_CORE_REDIRECTS_MAX    = 500;
const NOSTEK_CORE_MENU_ITEMS_MAX   = 200;

/* ---------------------------------------------------------------- common */

/**
 * May call the agent routes: a virtual-team role or an administrator.
 */
function nostek_core_agent_route_allowed() {
	$user = wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	return (bool) array_intersect( (array) $user->roles, NOSTEK_CORE_GUARDED_ROLES ) || current_user_can( 'manage_options' );
}

/**
 * True when the current user holds one of these roles.
 *
 * @param string[] $roles Role slugs.
 */
function nostek_core_user_has_role( $roles ) {
	$user = wp_get_current_user();
	return $user && $user->exists() && (bool) array_intersect( (array) $user->roles, $roles );
}

/**
 * Current time for people: WIB.
 */
function nostek_core_wib_now() {
	return wp_date( 'Y-m-d H:i:s', null, new DateTimeZone( 'Asia/Jakarta' ) ) . ' WIB';
}

/**
 * Audit record in option nostek_agent_audit (newest last, last 1000) and one
 * log line. Values are short descriptions, never secrets.
 *
 * @param string $kind   term | menu | redirect | media.
 * @param string $action create, delete, update, restore, hide, unhide …
 * @param string $target What (slug, path, id).
 * @param mixed  $before State before (scalar or array).
 * @param mixed  $after  State after.
 * @return array The record.
 */
function nostek_core_agent_audit( $kind, $action, $target, $before, $after ) {
	$user = wp_get_current_user();
	$rec  = array(
		'id'     => substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 12 ),
		'kind'   => $kind,
		'action' => $action,
		'target' => (string) $target,
		'before' => $before,
		'after'  => $after,
		'user'   => $user && $user->exists() ? $user->user_login : '',
		'time'   => nostek_core_wib_now(),
	);
	$log   = get_option( 'nostek_agent_audit', array() );
	$log   = is_array( $log ) ? $log : array();
	$log[] = $rec;
	if ( count( $log ) > NOSTEK_CORE_AUDIT_KEEP ) {
		$log = array_slice( $log, -NOSTEK_CORE_AUDIT_KEEP );
	}
	update_option( 'nostek_agent_audit', $log, false );
	error_log( sprintf( 'nostek-core: %s %s target=%s user=%s time=%s', $kind, $action, $rec['target'], $rec['user'], $rec['time'] ) );
	return $rec;
}

/**
 * @param string $code    Error code.
 * @param string $message Message.
 * @param int    $status  HTTP status.
 * @param array  $extra   More data for the agent.
 */
function nostek_core_agent_error( $code, $message, $status, $extra = array() ) {
	return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $extra ) );
}

add_action( 'rest_api_init', 'nostek_core_register_agent_routes' );
function nostek_core_register_agent_routes() {
	$perm = 'nostek_core_agent_route_allowed';
	$id   = array( 'validate_callback' => static fn( $v ) => is_numeric( $v ) && (int) $v > 0 );
	register_rest_route(
		'nostek/v1',
		'/agent-audit',
		array(
			'methods'             => 'GET',
			'callback'            => 'nostek_core_rest_agent_audit',
			// Shop and diagnostics accounts read the same audit (WEB-63).
			'permission_callback' => static fn() => nostek_core_agent_route_allowed() || nostek_core_user_has_role( array( 'nostek_shop', 'nostek_diag' ) ),
		)
	);
	register_rest_route(
		'nostek/v1',
		'/terms',
		array(
			'methods'             => 'POST',
			'callback'            => 'nostek_core_rest_term_create',
			'permission_callback' => $perm,
			'args'                => array(
				'taxonomy'    => array(
					'required' => true,
					'enum'     => NOSTEK_CORE_TERM_TAXONOMIES,
				),
				'name'        => array(
					'required' => true,
					'type'     => 'string',
				),
				'slug'        => array( 'type' => 'string' ),
				'description' => array( 'type' => 'string' ),
				'parent'      => array( 'type' => 'integer' ),
			),
		)
	);
	register_rest_route(
		'nostek/v1',
		'/terms/(?P<id>\d+)',
		array(
			'methods'             => 'DELETE',
			'callback'            => 'nostek_core_rest_term_delete',
			'permission_callback' => $perm,
			'args'                => array( 'id' => $id ),
		)
	);
	register_rest_route(
		'nostek/v1',
		'/menu/(?P<slug>[a-z0-9-]+)',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'nostek_core_rest_menu_get',
				'permission_callback' => $perm,
			),
			array(
				'methods'             => 'PUT',
				'callback'            => 'nostek_core_rest_menu_put',
				'permission_callback' => $perm,
				'args'                => array(
					'items' => array(
						'required' => true,
						'type'     => 'array',
					),
				),
			),
		)
	);
	register_rest_route(
		'nostek/v1',
		'/menu/(?P<slug>[a-z0-9-]+)/snapshots',
		array(
			'methods'             => 'GET',
			'callback'            => 'nostek_core_rest_menu_snapshots',
			'permission_callback' => $perm,
		)
	);
	register_rest_route(
		'nostek/v1',
		'/menu/(?P<slug>[a-z0-9-]+)/restore',
		array(
			'methods'             => 'POST',
			'callback'            => 'nostek_core_rest_menu_restore',
			'permission_callback' => $perm,
			'args'                => array(
				'snapshot' => array(
					'required' => true,
					'type'     => 'string',
				),
			),
		)
	);
	register_rest_route(
		'nostek/v1',
		'/redirects',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'nostek_core_rest_redirects_list',
				'permission_callback' => $perm,
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'nostek_core_rest_redirect_add',
				'permission_callback' => $perm,
				'args'                => array(
					'from' => array(
						'required' => true,
						'type'     => 'string',
					),
					'to'   => array(
						'required' => true,
						'type'     => 'string',
					),
				),
			),
		)
	);
	register_rest_route(
		'nostek/v1',
		'/redirects/(?P<id>[a-z0-9]+)',
		array(
			'methods'             => 'DELETE',
			'callback'            => 'nostek_core_rest_redirect_delete',
			'permission_callback' => $perm,
		)
	);
	register_rest_route(
		'nostek/v1',
		'/media/hidden',
		array(
			'methods'             => 'GET',
			'callback'            => 'nostek_core_rest_media_hidden',
			'permission_callback' => $perm,
		)
	);
	register_rest_route(
		'nostek/v1',
		'/media/(?P<id>\d+)/(?P<action>hide|unhide)',
		array(
			'methods'             => 'POST',
			'callback'            => 'nostek_core_rest_media_toggle',
			'permission_callback' => $perm,
			'args'                => array( 'id' => $id ),
		)
	);
}

/**
 * GET /nostek/v1/agent-audit?kind=&limit=
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_agent_audit( $req ) {
	$log  = get_option( 'nostek_agent_audit', array() );
	$log  = is_array( $log ) ? $log : array();
	$kind = (string) $req->get_param( 'kind' );
	if ( '' !== $kind ) {
		$log = array_values( array_filter( $log, static fn( $r ) => ( $r['kind'] ?? '' ) === $kind ) );
	}
	$limit = max( 1, min( NOSTEK_CORE_AUDIT_KEEP, (int) ( $req->get_param( 'limit' ) ?: 50 ) ) );
	return rest_ensure_response( array_reverse( array_slice( $log, -$limit ) ) );
}

/* ----------------------------------------------------------------- terms */

/**
 * Name key for "same term": lower case, accents and punctuation removed.
 *
 * @param string $name Name or slug.
 */
function nostek_core_term_key( $name ) {
	return preg_replace( '/[^a-z0-9]+/', '', strtolower( remove_accents( wp_specialchars_decode( (string) $name ) ) ) );
}

/**
 * Terms this user created today (WIB), from the audit.
 *
 * @param string $login User login.
 */
function nostek_core_terms_today( $login ) {
	$today = wp_date( 'Y-m-d', null, new DateTimeZone( 'Asia/Jakarta' ) );
	$n     = 0;
	foreach ( (array) get_option( 'nostek_agent_audit', array() ) as $r ) {
		if ( 'term' === ( $r['kind'] ?? '' ) && 'create' === ( $r['action'] ?? '' ) && $login === ( $r['user'] ?? '' ) && str_starts_with( (string) ( $r['time'] ?? '' ), $today ) ) {
			++$n;
		}
	}
	return $n;
}

/**
 * Lets the agent route create a term past the "no new tags" filter.
 *
 * @param bool|null $set True to open, false to close, null to read.
 */
function nostek_core_term_gate( $set = null ) {
	static $open = false;
	if ( null !== $set ) {
		$open = (bool) $set;
	}
	return $open;
}

/**
 * POST /nostek/v1/terms {taxonomy, name, slug?, description?, parent?}
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_term_create( $req ) {
	$tax  = (string) $req['taxonomy'];
	$name = trim( sanitize_text_field( (string) $req['name'] ) );
	if ( '' === $name || mb_strlen( $name ) > 60 ) {
		return nostek_core_agent_error( 'nostek_term_name', 'Name must be 1 to 60 characters.', 400 );
	}
	if ( ! taxonomy_exists( $tax ) ) {
		return nostek_core_agent_error( 'nostek_term_taxonomy', 'Unknown taxonomy.', 400 );
	}
	$slug = sanitize_title( (string) ( $req['slug'] ?: $name ) );
	$key  = nostek_core_term_key( $name );
	$skey = nostek_core_term_key( $slug );
	foreach ( get_terms(
		array(
			'taxonomy'   => $tax,
			'hide_empty' => false,
		)
	) as $t ) {
		if ( nostek_core_term_key( $t->name ) === $key || nostek_core_term_key( $t->slug ) === $skey ) {
			return nostek_core_agent_error(
				'nostek_term_exists',
				'A term with this name already exists; use it.',
				409,
				array(
					'term' => array(
						'id'   => $t->term_id,
						'name' => $t->name,
						'slug' => $t->slug,
					),
				)
			);
		}
	}
	$user = wp_get_current_user();
	if ( ! current_user_can( 'manage_options' ) && nostek_core_terms_today( $user->user_login ) >= NOSTEK_CORE_TERMS_PER_DAY ) {
		return nostek_core_agent_error( 'nostek_term_limit', sprintf( 'At most %d new terms per day per account; ask a person for more.', NOSTEK_CORE_TERMS_PER_DAY ), 429 );
	}
	$args = array(
		'slug'        => $slug,
		'description' => sanitize_textarea_field( (string) $req['description'] ),
	);
	$parent = (int) $req['parent'];
	if ( $parent ) {
		if ( ! is_taxonomy_hierarchical( $tax ) || ! term_exists( $parent, $tax ) ) {
			return nostek_core_agent_error( 'nostek_term_parent', 'Parent does not exist in this taxonomy.', 400 );
		}
		$args['parent'] = $parent;
	}
	nostek_core_term_gate( true );
	$res = wp_insert_term( $name, $tax, $args );
	nostek_core_term_gate( false );
	if ( is_wp_error( $res ) ) {
		return nostek_core_agent_error( 'nostek_term_failed', $res->get_error_message(), 400 );
	}
	$id = (int) $res['term_id'];
	update_term_meta( $id, '_nostek_created_by', wp_slash( wp_json_encode( array( 'user' => $user->user_login, 'time' => nostek_core_wib_now() ) ) ) );
	$term = get_term( $id, $tax );
	nostek_core_agent_audit( 'term', 'create', $tax . ':' . $term->slug, null, array( 'id' => $id, 'name' => $term->name, 'slug' => $term->slug ) );
	return new WP_REST_Response(
		array(
			'id'       => $id,
			'taxonomy' => $tax,
			'name'     => $term->name,
			'slug'     => $term->slug,
			'link'     => get_term_link( $term ),
		),
		201
	);
}

/**
 * DELETE /nostek/v1/terms/<id>: only a term this user created, only while no
 * post uses it.
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_term_delete( $req ) {
	$term = get_term( (int) $req['id'] );
	if ( ! $term instanceof WP_Term || ! in_array( $term->taxonomy, NOSTEK_CORE_TERM_TAXONOMIES, true ) ) {
		return nostek_core_agent_error( 'nostek_term_missing', 'No such term.', 404 );
	}
	$by = json_decode( (string) get_term_meta( $term->term_id, '_nostek_created_by', true ), true );
	if ( ! current_user_can( 'manage_options' ) && ( $by['user'] ?? null ) !== wp_get_current_user()->user_login ) {
		return nostek_core_agent_error( 'nostek_term_not_yours', 'Only a term this account created can be removed here.', 403 );
	}
	if ( $term->count > 0 ) {
		return nostek_core_agent_error( 'nostek_term_in_use', 'The term is used by posts; remove it from them first.', 409, array( 'count' => $term->count ) );
	}
	$before = array( 'id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
	$res    = wp_delete_term( $term->term_id, $term->taxonomy );
	if ( true !== $res ) {
		return nostek_core_agent_error( 'nostek_term_failed', 'The term could not be removed.', 400 );
	}
	nostek_core_agent_audit( 'term', 'delete', $term->taxonomy . ':' . $term->slug, $before, null );
	return rest_ensure_response( array( 'deleted' => true, 'previous' => $before ) );
}

/* ----------------------------------------------------------------- menus */

/**
 * Menus the agents may edit: every Navigation block with a class
 * nk-menu-<slug> in the header or footer template part. Map slug => [part,
 * theme blocks (fallback items)].
 *
 * @return array<string, array{part: string, blocks: array}>
 */
function nostek_core_editable_menus() {
	$out = array();
	foreach ( array( 'header', 'footer' ) as $part ) {
		$template = get_block_template( get_stylesheet() . '//' . $part, 'wp_template_part' );
		if ( ! $template || '' === $template->content ) {
			continue;
		}
		foreach ( nostek_core_find_navigation( parse_blocks( $template->content ), 0 ) as $nav ) {
			if ( preg_match( '/(?:^|\s)nk-menu-([a-z0-9-]+)(?:\s|$)/', (string) ( $nav['attrs']['className'] ?? '' ), $m ) ) {
				$out[ $m[1] ] = array(
					'part'   => $part,
					'blocks' => $nav['innerBlocks'],
				);
			}
		}
	}
	return $out;
}

/**
 * Published wp_navigation post with this slug, or null.
 *
 * @param string $slug Menu slug.
 */
function nostek_core_menu_post( $slug ) {
	$ids = get_posts(
		array(
			'post_type'        => 'wp_navigation',
			'name'             => $slug,
			'post_status'      => 'publish',
			'numberposts'      => 1,
			'fields'           => 'ids',
			'suppress_filters' => false,
		)
	);
	return $ids ? get_post( (int) $ids[0] ) : null;
}

/**
 * Block list => items tree.
 *
 * @param array[] $blocks Parsed navigation inner blocks.
 */
function nostek_core_blocks_to_items( $blocks ) {
	$items = array();
	foreach ( $blocks as $b ) {
		if ( ! in_array( $b['blockName'], array( 'core/navigation-link', 'core/navigation-submenu' ), true ) ) {
			continue;
		}
		$a    = $b['attrs'];
		$item = array(
			'label' => wp_strip_all_tags( (string) ( $a['label'] ?? '' ) ),
			'url'   => (string) ( $a['url'] ?? '' ),
		);
		if ( ! empty( $a['description'] ) ) {
			$item['description'] = (string) $a['description'];
		}
		if ( ! empty( $a['className'] ) ) {
			$item['class'] = (string) $a['className'];
		}
		if ( 'core/navigation-submenu' === $b['blockName'] ) {
			$item['children'] = nostek_core_blocks_to_items( $b['innerBlocks'] );
		}
		$items[] = $item;
	}
	return $items;
}

/**
 * Checks an items tree from an agent. Returns the clean tree or WP_Error.
 *
 * @param mixed $items Items.
 * @param int   $depth Depth (1 = top).
 * @param int   $count Running item count.
 */
function nostek_core_clean_items( $items, $depth, &$count ) {
	if ( ! is_array( $items ) ) {
		return nostek_core_agent_error( 'nostek_menu_items', 'items must be a list.', 400 );
	}
	$out = array();
	foreach ( $items as $i => $it ) {
		if ( ++$count > NOSTEK_CORE_MENU_ITEMS_MAX ) {
			return nostek_core_agent_error( 'nostek_menu_items', 'Too many menu items.', 400 );
		}
		$label = trim( wp_strip_all_tags( (string) ( $it['label'] ?? '' ) ) );
		$url   = trim( (string) ( $it['url'] ?? '' ) );
		if ( '' === $label || mb_strlen( $label ) > 80 ) {
			return nostek_core_agent_error( 'nostek_menu_label', "Item $i: label must be 1 to 80 characters.", 400 );
		}
		if ( ! preg_match( '#^(/[^\s]*|https://[^\s/]+(/[^\s]*)?|\#[a-z0-9-]*)$#i', $url ) || str_starts_with( $url, '//' ) ) {
			return nostek_core_agent_error( 'nostek_menu_url', "Item $i: url must be a path on this site (/…) or an https:// address.", 400 );
		}
		$clean = array(
			'label' => $label,
			'url'   => esc_url_raw( $url, array( 'https', 'http' ) ) ?: $url,
		);
		if ( str_starts_with( $url, '/' ) || str_starts_with( $url, '#' ) ) {
			$clean['url'] = $url;
		}
		if ( isset( $it['description'] ) && '' !== trim( (string) $it['description'] ) ) {
			$clean['description'] = mb_substr( sanitize_text_field( (string) $it['description'] ), 0, 300 );
		}
		if ( isset( $it['class'] ) && '' !== trim( (string) $it['class'] ) ) {
			if ( ! preg_match( '/^[a-z0-9 _-]{1,60}$/', (string) $it['class'] ) ) {
				return nostek_core_agent_error( 'nostek_menu_class', "Item $i: class may only hold a-z, 0-9, space, - and _.", 400 );
			}
			$clean['class'] = (string) $it['class'];
		}
		if ( isset( $it['children'] ) ) {
			if ( $depth >= 3 ) {
				return nostek_core_agent_error( 'nostek_menu_depth', 'Menus go at most three levels deep.', 400 );
			}
			$kids = nostek_core_clean_items( $it['children'], $depth + 1, $count );
			if ( is_wp_error( $kids ) ) {
				return $kids;
			}
			$clean['children'] = $kids;
		}
		$out[] = $clean;
	}
	return $out;
}

/**
 * Items tree => block markup for a wp_navigation post.
 *
 * @param array[] $items Clean items.
 * @param bool    $top   Top level.
 */
function nostek_core_items_to_blocks( $items, $top = true ) {
	$out = array();
	foreach ( $items as $it ) {
		$a = array(
			'label' => $it['label'],
			'url'   => $it['url'],
			'kind'  => 'custom',
		);
		if ( isset( $it['description'] ) ) {
			$a['description'] = $it['description'];
		}
		if ( isset( $it['class'] ) ) {
			$a['className'] = $it['class'];
		}
		if ( isset( $it['children'] ) ) {
			$out[] = '<!-- wp:navigation-submenu ' . wp_json_encode( $a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . " -->\n" . nostek_core_items_to_blocks( $it['children'], false ) . "\n<!-- /wp:navigation-submenu -->";
			continue;
		}
		if ( $top ) {
			$a['isTopLevelLink'] = true;
		}
		$out[] = '<!-- wp:navigation-link ' . wp_json_encode( $a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ' /-->';
	}
	return implode( "\n", $out );
}

/**
 * The menu as the site shows it: [source, items, post or null].
 *
 * @param string $slug Menu slug.
 * @return array|WP_Error
 */
function nostek_core_menu_state( $slug ) {
	$menus = nostek_core_editable_menus();
	if ( ! isset( $menus[ $slug ] ) ) {
		return nostek_core_agent_error( 'nostek_menu_unknown', 'Not an editable menu. Editable: ' . implode( ', ', array_keys( $menus ) ), 404 );
	}
	$post = nostek_core_menu_post( $slug );
	if ( $post ) {
		return array( 'menu', nostek_core_blocks_to_items( parse_blocks( $post->post_content ) ), $post, $menus[ $slug ]['part'] );
	}
	return array( 'theme', nostek_core_blocks_to_items( $menus[ $slug ]['blocks'] ), null, $menus[ $slug ]['part'] );
}

/**
 * GET /nostek/v1/menu/<slug>
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_menu_get( $req ) {
	$state = nostek_core_menu_state( (string) $req['slug'] );
	if ( is_wp_error( $state ) ) {
		return $state;
	}
	return rest_ensure_response(
		array(
			'slug'   => (string) $req['slug'],
			'part'   => $state[3],
			'source' => $state[0], // "menu" = Navigation menu in the database, "theme" = links in the theme file (first PUT creates the menu).
			'items'  => $state[1],
		)
	);
}

/**
 * Stores a snapshot of the current items; returns its id.
 *
 * @param string  $slug  Menu slug.
 * @param array[] $items Items before the change.
 * @param string  $why   update | restore.
 */
function nostek_core_menu_snapshot( $slug, $items, $why ) {
	$all  = get_option( 'nostek_menu_snapshots', array() );
	$all  = is_array( $all ) ? $all : array();
	$list = $all[ $slug ] ?? array();
	$id   = gmdate( 'YmdHis' ) . substr( md5( wp_json_encode( $items ) . microtime() ), 0, 6 );
	$list[] = array(
		'id'    => $id,
		'time'  => nostek_core_wib_now(),
		'user'  => wp_get_current_user()->user_login,
		'why'   => $why,
		'items' => $items,
	);
	$all[ $slug ] = array_slice( $list, -NOSTEK_CORE_SNAPSHOTS_KEEP );
	update_option( 'nostek_menu_snapshots', $all, false );
	return $id;
}

/**
 * Writes items to the menu (creates the Navigation menu on the first write).
 *
 * @param string       $slug  Menu slug.
 * @param array[]      $items Clean items.
 * @param WP_Post|null $post  Existing menu post.
 * @return int|WP_Error Menu post id.
 */
function nostek_core_menu_write( $slug, $items, $post ) {
	$content = nostek_core_items_to_blocks( $items );
	if ( $post ) {
		$res = wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $content,
				)
			),
			true
		);
	} else {
		$res = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_navigation',
					'post_status'  => 'publish',
					'post_name'    => $slug,
					'post_title'   => ucwords( str_replace( '-', ' ', $slug ) ),
					'post_content' => $content,
				)
			),
			true
		);
		if ( ! is_wp_error( $res ) && get_post_field( 'post_name', $res ) !== $slug ) {
			return nostek_core_agent_error( 'nostek_menu_slug', 'Menu slug is taken (e.g. by a menu in the Trash); ask a person.', 409 );
		}
	}
	return $res;
}

/**
 * PUT /nostek/v1/menu/<slug> {items: [{label, url, description?, class?, children?}]}
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_menu_put( $req ) {
	$slug  = (string) $req['slug'];
	$state = nostek_core_menu_state( $slug );
	if ( is_wp_error( $state ) ) {
		return $state;
	}
	$count = 0;
	$items = nostek_core_clean_items( $req['items'], 1, $count );
	if ( is_wp_error( $items ) ) {
		return $items;
	}
	if ( ! $items ) {
		return nostek_core_agent_error( 'nostek_menu_empty', 'A menu keeps at least one item.', 400 );
	}
	$snap = nostek_core_menu_snapshot( $slug, $state[1], 'update' );
	$res  = nostek_core_menu_write( $slug, $items, $state[2] );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	nostek_core_agent_audit( 'menu', 'update', $slug, array( 'snapshot' => $snap, 'items' => count( $state[1] ) ), array( 'items' => $count ) );
	return rest_ensure_response(
		array(
			'slug'     => $slug,
			'source'   => 'menu',
			'snapshot' => $snap,
			'items'    => nostek_core_blocks_to_items( parse_blocks( get_post_field( 'post_content', $res ) ) ),
		)
	);
}

/**
 * GET /nostek/v1/menu/<slug>/snapshots (newest first).
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_menu_snapshots( $req ) {
	$all = get_option( 'nostek_menu_snapshots', array() );
	return rest_ensure_response( array_reverse( (array) ( $all[ (string) $req['slug'] ] ?? array() ) ) );
}

/**
 * POST /nostek/v1/menu/<slug>/restore {snapshot}: puts a snapshot back (and
 * snapshots the current items first, so a restore can be undone too).
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_menu_restore( $req ) {
	$slug  = (string) $req['slug'];
	$state = nostek_core_menu_state( $slug );
	if ( is_wp_error( $state ) ) {
		return $state;
	}
	$all   = get_option( 'nostek_menu_snapshots', array() );
	$found = null;
	foreach ( (array) ( $all[ $slug ] ?? array() ) as $s ) {
		if ( $s['id'] === (string) $req['snapshot'] ) {
			$found = $s;
		}
	}
	if ( ! $found ) {
		return nostek_core_agent_error( 'nostek_menu_snapshot', 'No such snapshot for this menu.', 404 );
	}
	$snap = nostek_core_menu_snapshot( $slug, $state[1], 'restore' );
	$res  = nostek_core_menu_write( $slug, $found['items'], $state[2] );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	nostek_core_agent_audit( 'menu', 'restore', $slug, array( 'snapshot' => $snap ), array( 'restored' => $found['id'] ) );
	return rest_ensure_response(
		array(
			'slug'     => $slug,
			'restored' => $found['id'],
			'snapshot' => $snap,
			'items'    => $found['items'],
		)
	);
}

/* ------------------------------------------------------------- redirects */

/**
 * Path on this site, normalised ("/a/b/"), or null. Full URLs are accepted
 * only for this site's own host.
 *
 * @param string $value Path or URL.
 */
function nostek_core_redirect_path( $value ) {
	$value = trim( (string) $value );
	if ( preg_match( '#^https?://#i', $value ) ) {
		$host = wp_parse_url( $value, PHP_URL_HOST );
		if ( strtolower( (string) $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			return null;
		}
		$value = (string) wp_parse_url( $value, PHP_URL_PATH );
	}
	if ( ! str_starts_with( $value, '/' ) || str_starts_with( $value, '//' ) || preg_match( '#[\s?\#\\\\]|\.\.#', $value ) ) {
		return null;
	}
	$path = '/' . trim( strtolower( $value ), '/' );
	$path = '/' === $path ? '/' : $path . '/';
	if ( preg_match( '#^/(wp-admin|wp-login\.php|wp-json|wp-content|wp-includes|xmlrpc\.php)(/|$)#', $path ) ) {
		return null;
	}
	return $path;
}

/**
 * @return array<string, array{from: string, to: string, user: string, time: string}>
 */
function nostek_core_redirects() {
	$r = get_option( 'nostek_agent_redirects', array() );
	return is_array( $r ) ? $r : array();
}

/**
 * GET /nostek/v1/redirects
 */
function nostek_core_rest_redirects_list() {
	$out = array();
	foreach ( nostek_core_redirects() as $id => $r ) {
		$out[] = array_merge( array( 'id' => $id ), $r );
	}
	return rest_ensure_response( $out );
}

/**
 * POST /nostek/v1/redirects {from, to}
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_redirect_add( $req ) {
	$from = nostek_core_redirect_path( (string) $req['from'] );
	$to   = nostek_core_redirect_path( (string) $req['to'] );
	if ( null === $from || null === $to ) {
		return nostek_core_agent_error( 'nostek_redirect_path', 'from and to must be paths on this site (/old/ and /new/); other hosts and wp-admin / wp-json are refused.', 400 );
	}
	if ( '/' === $from ) {
		return nostek_core_agent_error( 'nostek_redirect_home', 'The home page cannot be redirected.', 400 );
	}
	if ( $from === $to ) {
		return nostek_core_agent_error( 'nostek_redirect_loop', 'from and to are the same.', 400 );
	}
	$all = nostek_core_redirects();
	foreach ( $all as $id => $r ) {
		if ( $r['from'] === $from ) {
			return nostek_core_agent_error( 'nostek_redirect_exists', 'This path is already redirected; remove that redirect first.', 409, array( 'redirect' => array_merge( array( 'id' => $id ), $r ) ) );
		}
		if ( $r['from'] === $to ) {
			return nostek_core_agent_error( 'nostek_redirect_chain', 'The target is itself redirected; point to its final address ' . $r['to'], 409 );
		}
		if ( $r['to'] === $from ) {
			return nostek_core_agent_error( 'nostek_redirect_chain', 'Another redirect points to this path; that would make a chain. Change that one first.', 409, array( 'redirect' => array_merge( array( 'id' => $id ), $r ) ) );
		}
	}
	if ( count( $all ) >= NOSTEK_CORE_REDIRECTS_MAX ) {
		return nostek_core_agent_error( 'nostek_redirect_full', 'Too many redirects; ask a person.', 409 );
	}
	$id         = substr( md5( $from ), 0, 10 );
	$all[ $id ] = array(
		'from' => $from,
		'to'   => $to,
		'user' => wp_get_current_user()->user_login,
		'time' => nostek_core_wib_now(),
	);
	update_option( 'nostek_agent_redirects', $all, true );
	nostek_core_agent_audit( 'redirect', 'create', $from, null, array( 'id' => $id, 'to' => $to ) );
	return new WP_REST_Response( array_merge( array( 'id' => $id ), $all[ $id ] ), 201 );
}

/**
 * DELETE /nostek/v1/redirects/<id>
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_redirect_delete( $req ) {
	$all = nostek_core_redirects();
	$id  = (string) $req['id'];
	if ( ! isset( $all[ $id ] ) ) {
		return nostek_core_agent_error( 'nostek_redirect_missing', 'No such redirect.', 404 );
	}
	$before = $all[ $id ];
	unset( $all[ $id ] );
	update_option( 'nostek_agent_redirects', $all, true );
	nostek_core_agent_audit( 'redirect', 'delete', $before['from'], array( 'id' => $id, 'to' => $before['to'] ), null );
	return rest_ensure_response( array( 'deleted' => true, 'previous' => array_merge( array( 'id' => $id ), $before ) ) );
}

add_action( 'template_redirect', 'nostek_core_agent_redirect', 5 );
/**
 * Serves the agents' redirects, only where the site has nothing else (404):
 * a redirect never hides a live page.
 */
function nostek_core_agent_redirect() {
	if ( ! is_404() ) {
		return;
	}
	$all = nostek_core_redirects();
	if ( ! $all ) {
		return;
	}
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
	$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	if ( '' !== $home && str_starts_with( $path, $home . '/' ) ) {
		$path = substr( $path, strlen( $home ) );
	}
	$path = nostek_core_redirect_path( rawurldecode( $path ) );
	if ( null === $path ) {
		return;
	}
	foreach ( $all as $r ) {
		if ( $r['from'] === $path ) {
			wp_safe_redirect( home_url( $r['to'] ), 301, 'Nostek Core' );
			exit;
		}
	}
}

/* ----------------------------------------------------------------- media */

/**
 * Live posts and pages that use an attachment (by id in block markup or by
 * file URL).
 *
 * @param int $id Attachment id.
 * @return array[] [{id, title, status, link}]
 */
function nostek_core_media_used_in( $id ) {
	global $wpdb;
	$file  = wp_basename( (string) get_attached_file( $id ) );
	$name  = preg_replace( '/\.[a-z0-9]+$/i', '', $file );
	$likes = array(
		'%' . $wpdb->esc_like( '"id":' . $id . ',' ) . '%',
		'%' . $wpdb->esc_like( '"id":' . $id . '}' ) . '%',
		'%' . $wpdb->esc_like( 'wp-image-' . $id . '"' ) . '%',
	);
	$sql  = "SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE post_type IN ('post','page') AND post_status IN ('publish','future','private') AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s";
	$args = $likes;
	if ( '' !== $name ) {
		$sql   .= ' OR post_content LIKE %s';
		$args[] = '%' . $wpdb->esc_like( '/' . $name ) . '%';
	}
	$sql .= ') LIMIT 50';
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$ids  = array_map( static fn( $r ) => (int) $r->ID, (array) $rows );
	foreach ( get_posts(
		array(
			'post_type'   => array( 'post', 'page' ),
			'post_status' => array( 'publish', 'future', 'private' ),
			'meta_key'    => '_thumbnail_id',
			'meta_value'  => $id,
			'fields'      => 'ids',
			'numberposts' => 50,
		)
	) as $pid ) {
		$ids[] = (int) $pid;
	}
	$out = array();
	foreach ( array_unique( $ids ) as $pid ) {
		$out[] = array(
			'id'     => $pid,
			'title'  => get_the_title( $pid ),
			'status' => get_post_status( $pid ),
			'link'   => get_permalink( $pid ),
		);
	}
	return $out;
}

/**
 * POST /nostek/v1/media/<id>/hide | unhide. Hidden = out of the media
 * library lists and the REST media collection for the agent roles; the file
 * and its URL stay (nothing on the media server is removed). Only media
 * uploaded by a virtual-team account.
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_media_toggle( $req ) {
	$id   = (int) $req['id'];
	$post = get_post( $id );
	if ( ! $post || 'attachment' !== $post->post_type ) {
		return nostek_core_agent_error( 'nostek_media_missing', 'No such media item.', 404 );
	}
	if ( ! current_user_can( 'manage_options' ) && ! nostek_core_is_guarded_user( (int) $post->post_author ) ) {
		return nostek_core_agent_error( 'nostek_media_not_agent', 'Only media uploaded by a virtual-team account can be hidden here.', 403 );
	}
	$hidden = (bool) get_post_meta( $id, '_nostek_hidden', true );
	if ( 'hide' === $req['action'] ) {
		if ( $hidden ) {
			return rest_ensure_response( array( 'id' => $id, 'hidden' => true, 'changed' => false ) );
		}
		$used = nostek_core_media_used_in( $id );
		if ( $used ) {
			return nostek_core_agent_error( 'nostek_media_in_use', 'The file is still used in live content; fix those posts first.', 409, array( 'used_in' => $used ) );
		}
		update_post_meta( $id, '_nostek_hidden', wp_slash( wp_json_encode( array( 'user' => wp_get_current_user()->user_login, 'time' => nostek_core_wib_now() ) ) ) );
		nostek_core_agent_audit( 'media', 'hide', (string) $id, array( 'hidden' => false ), array( 'hidden' => true, 'file' => wp_basename( (string) get_attached_file( $id ) ) ) );
		return rest_ensure_response( array( 'id' => $id, 'hidden' => true, 'changed' => true ) );
	}
	if ( ! $hidden ) {
		return rest_ensure_response( array( 'id' => $id, 'hidden' => false, 'changed' => false ) );
	}
	delete_post_meta( $id, '_nostek_hidden' );
	nostek_core_agent_audit( 'media', 'unhide', (string) $id, array( 'hidden' => true ), array( 'hidden' => false ) );
	return rest_ensure_response( array( 'id' => $id, 'hidden' => false, 'changed' => true ) );
}

/**
 * GET /nostek/v1/media/hidden
 */
function nostek_core_rest_media_hidden() {
	$out = array();
	foreach ( get_posts(
		array(
			'post_type'   => 'attachment',
			'post_status' => 'inherit',
			'meta_key'    => '_nostek_hidden',
			'numberposts' => 200,
		)
	) as $p ) {
		$by    = json_decode( (string) get_post_meta( $p->ID, '_nostek_hidden', true ), true );
		$out[] = array(
			'id'        => $p->ID,
			'title'     => $p->post_title,
			'mime_type' => $p->post_mime_type,
			'url'       => wp_get_attachment_url( $p->ID ),
			'hidden_by' => $by['user'] ?? '',
			'time'      => $by['time'] ?? '',
		);
	}
	return rest_ensure_response( $out );
}

/**
 * Hidden media leaves the lists the agents pick from.
 *
 * @param array $args Query args.
 */
function nostek_core_media_exclude_hidden( $args ) {
	if ( ! is_user_logged_in() || ! nostek_core_is_guarded_user( get_current_user_id() ) ) {
		return $args;
	}
	$mq   = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
	$mq[] = array(
		'key'     => '_nostek_hidden',
		'compare' => 'NOT EXISTS',
	);
	$args['meta_query'] = $mq;
	return $args;
}
add_filter( 'rest_attachment_query', 'nostek_core_media_exclude_hidden' );
add_filter( 'ajax_query_attachments_args', 'nostek_core_media_exclude_hidden' );

/* ------------------------------------------------- video rules (WEB-57) */

/**
 * Hosts a video may play from: this site and its media server.
 *
 * @return string[]
 */
function nostek_core_video_hosts() {
	$hosts = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	if ( defined( 'ADVMO_MINIO_DOMAIN' ) ) {
		$d       = (string) ADVMO_MINIO_DOMAIN;
		$hosts[] = strtolower( (string) wp_parse_url( preg_match( '#^https?://#i', $d ) ? $d : 'https://' . $d, PHP_URL_HOST ) );
	}
	$hosts[] = 'media.nostek.id';
	return array_values( array_unique( array_filter( $hosts ) ) );
}

/**
 * All core/video blocks, nested too.
 *
 * @param array[] $blocks Parsed blocks.
 * @return array[]
 */
function nostek_core_find_videos( $blocks ) {
	$out = array();
	foreach ( $blocks as $b ) {
		if ( 'core/video' === $b['blockName'] ) {
			$out[] = $b;
		}
		if ( ! empty( $b['innerBlocks'] ) ) {
			$out = array_merge( $out, nostek_core_find_videos( $b['innerBlocks'] ) );
		}
	}
	return $out;
}

/**
 * Problems of the videos in a post body (empty = fine).
 *
 * @param string $content Post content.
 * @return string[]
 */
function nostek_core_video_problems( $content ) {
	if ( ! str_contains( (string) $content, 'wp:video' ) ) {
		return array();
	}
	$hosts = nostek_core_video_hosts();
	$ok    = static function ( $url ) use ( $hosts ) {
		$url = html_entity_decode( (string) $url );
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			return true;
		}
		return 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), $hosts, true );
	};
	$out = array();
	foreach ( nostek_core_find_videos( parse_blocks( $content ) ) as $n => $v ) {
		$html = (string) $v['innerHTML'];
		$src  = preg_match( '/<video[^>]*\ssrc="([^"]*)"/i', $html, $m ) ? $m[1] : '';
		$post = preg_match( '/<video[^>]*\sposter="([^"]*)"/i', $html, $m ) ? $m[1] : '';
		$k    = $n + 1;
		if ( '' === $src || ! $ok( $src ) ) {
			$out[] = "video $k: src must be on this site or its media server (" . implode( ', ', $hosts ) . ')';
		}
		if ( '' === $post ) {
			$out[] = "video $k: poster image is required";
		} elseif ( ! $ok( $post ) ) {
			$out[] = "video $k: poster must be on this site or its media server";
		}
	}
	return $out;
}

add_filter( 'rest_pre_insert_post', 'nostek_core_video_rules', 10, 2 );
add_filter( 'rest_pre_insert_page', 'nostek_core_video_rules', 10, 2 );
/**
 * Agent posts and pages: every core/video plays from this site or the media
 * server and has a poster (no other video hosts, no black box).
 *
 * @param stdClass|WP_Error $prepared Prepared post.
 * @param WP_REST_Request   $request  Request.
 * @return stdClass|WP_Error
 */
function nostek_core_video_rules( $prepared, $request ) {
	if ( is_wp_error( $prepared ) || ! isset( $prepared->post_content ) || ! nostek_core_is_guarded_user( get_current_user_id() ) ) {
		return $prepared;
	}
	$problems = nostek_core_video_problems( $prepared->post_content );
	if ( $problems ) {
		return nostek_core_agent_error( 'nostek_video_rules', 'Video blocks: ' . implode( '; ', $problems ), 400, array( 'problems' => $problems ) );
	}
	return $prepared;
}
