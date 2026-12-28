<?php
/**
 * Shop catalogue rights of the "Nostek Shop" role (WEB-63, request
 * CL-NOSTEK-NID-20261227-01 "Asked 1", Nostek Core 0.13.0).
 *
 * The writer agent's second account keeps the WooCommerce catalogue in order
 * through the normal WooCommerce REST API (wc/v3), with these fences:
 *
 * 1. Routes   only products, variations, product categories / tags /
 *             attributes (+ their terms) and coupons; plus reading the media
 *             library, users/me and the audit. Anything else = 403
 *             nostek_shop_route (orders, customers, refunds, reports,
 *             settings, payment gateways, shipping, tax, webhooks, reviews,
 *             users, plugins, themes, posts, the Store API).
 * 2. Delete   products and coupons go to the Trash only (no force=true, no
 *             batch delete); terms and attributes are never deleted here.
 * 3. Fields   images only by id from the media library (no "src"
 *             download from the internet), no downloadable files, no
 *             meta_data, no coupon email restrictions (personal data).
 * 4. Coupons  percent coupons at most 100 %, amount never negative, an
 *             expiry date is required.
 * 5. Audit    every change: who, what, before, after, time WIB (GET
 *             /nostek/v1/agent-audit?kind=product …) plus the full before /
 *             after of the changed fields on the item (GET
 *             /nostek/v1/shop/history/<id>).
 * 6. Undo     POST /nostek/v1/shop/undo {audit: <id>}: an update is put
 *             back (only while nobody changed those fields since), a create
 *             goes to the Trash, a trash is restored; an undo is itself
 *             audited and can be undone.
 * 7. Cap      at most NOSTEK_CORE_SHOP_PRODUCTS_PER_DAY different products
 *             (variations count for their product) and
 *             NOSTEK_CORE_SHOP_COUPONS_PER_DAY coupons per account per day
 *             (WIB) = 429 nostek_shop_limit.
 *
 * Application Passwords of this role work on the REST API only (never
 * XML-RPC, see includes/diagnostics.php nostek_core_api_only_roles()).
 *
 * @package NostekCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NOSTEK_CORE_SHOP_PRODUCTS_PER_DAY = 100;
const NOSTEK_CORE_SHOP_COUPONS_PER_DAY  = 20;
const NOSTEK_CORE_SHOP_HISTORY_KEEP     = 20;
const NOSTEK_CORE_SHOP_TYPES            = array( 'product', 'product_variation', 'shop_coupon' );

/**
 * True when the user holds the shop role and nothing that already allows
 * more (administrator, editor, shop manager keep WooCommerce behaviour).
 *
 * @param int|null $user_id User id (default: current user).
 */
function nostek_core_is_shop_user( $user_id = null ) {
	$user = null === $user_id ? wp_get_current_user() : get_userdata( (int) $user_id );
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	$roles = (array) $user->roles;
	return in_array( 'nostek_shop', $roles, true ) && ! array_intersect( $roles, array( 'administrator', 'editor', 'shop_manager' ) );
}

/* ---------------------------------------------------------- 1. routes */

/**
 * Allowed routes: [method regex, route regex].
 *
 * @return array<int, array{0: string, 1: string}>
 */
function nostek_core_shop_routes() {
	$w = 'GET|POST|PUT|PATCH';
	return array(
		array( $w, '#^/wc/v3/products$#' ),
		array( $w . '|DELETE', '#^/wc/v3/products/\d+$#' ),
		array( 'POST|PUT|PATCH', '#^/wc/v3/products/batch$#' ),
		array( $w, '#^/wc/v3/products/\d+/variations$#' ),
		array( $w . '|DELETE', '#^/wc/v3/products/\d+/variations/\d+$#' ),
		array( 'POST|PUT|PATCH', '#^/wc/v3/products/\d+/variations/batch$#' ),
		array( $w, '#^/wc/v3/products/(categories|tags|attributes)(/\d+)?$#' ),
		array( 'POST|PUT|PATCH', '#^/wc/v3/products/(categories|tags|attributes)/batch$#' ),
		array( $w, '#^/wc/v3/products/attributes/\d+/terms(/\d+)?$#' ),
		array( 'POST|PUT|PATCH', '#^/wc/v3/products/attributes/\d+/terms/batch$#' ),
		array( $w, '#^/wc/v3/coupons$#' ),
		array( $w . '|DELETE', '#^/wc/v3/coupons/\d+$#' ),
		array( 'POST|PUT|PATCH', '#^/wc/v3/coupons/batch$#' ),
		array( 'GET', '#^/wp/v2/media(/\d+)?$#' ),
		array( 'GET', '#^/wp/v2/users/me$#' ),
		array( 'GET', '#^/nostek/v1/agent-audit$#' ),
		array( 'GET', '#^/nostek/v1/shop/history/\d+$#' ),
		array( 'POST', '#^/nostek/v1/shop/undo$#' ),
	);
}

/**
 * Request fields this role may not send (any level of a product, variation
 * or coupon body), with the reason.
 *
 * @return array<string, string>
 */
function nostek_core_shop_refused_fields() {
	return array(
		'meta_data'          => 'meta_data is not open to this account; ask a person.',
		'downloads'          => 'Downloadable files are set by a person.',
		'download_limit'     => 'Downloadable files are set by a person.',
		'download_expiry'    => 'Downloadable files are set by a person.',
		'email_restrictions' => 'Coupon email restrictions hold personal data; a person sets them.',
	);
}

/**
 * Field problems in one item body (product, variation or coupon).
 *
 * @param mixed $item Body as array.
 * @return string|null Problem or null.
 */
function nostek_core_shop_item_problem( $item ) {
	if ( ! is_array( $item ) ) {
		return null;
	}
	foreach ( nostek_core_shop_refused_fields() as $field => $why ) {
		if ( array_key_exists( $field, $item ) ) {
			return "$field: $why";
		}
	}
	$images = $item['images'] ?? array();
	if ( isset( $item['image'] ) && is_array( $item['image'] ) ) {
		$images[] = $item['image']; // Variations: one image.
	}
	foreach ( (array) $images as $img ) {
		if ( is_array( $img ) && ! empty( $img['src'] ) && empty( $img['id'] ) ) {
			return 'images: give the media library id ({"id": 123}), not a src address; upload new images through the media account.';
		}
		if ( is_array( $img ) && ! empty( $img['src'] ) ) {
			return 'images: send only the id of a media library item, without src.';
		}
	}
	return null;
}

add_filter( 'rest_pre_dispatch', 'nostek_core_shop_rest_gate', 9, 3 );
/**
 * Route whitelist, no force delete, no batch delete, refused fields.
 *
 * @param mixed           $result  Short-circuit value.
 * @param WP_REST_Server  $server  Server.
 * @param WP_REST_Request $request Request.
 * @return mixed
 */
function nostek_core_shop_rest_gate( $result, $server, $request ) {
	if ( null !== $result || ! nostek_core_is_shop_user() ) {
		return $result;
	}
	$method = $request->get_method();
	$route  = untrailingslashit( $request->get_route() );
	$ok     = false;
	foreach ( nostek_core_shop_routes() as $r ) {
		if ( preg_match( '#^(' . $r[0] . ')$#', $method ) && preg_match( $r[1], $route ) ) {
			$ok = true;
			break;
		}
	}
	if ( ! $ok ) {
		return new WP_Error( 'nostek_shop_route', 'This account manages products, product terms and coupons only (wc/v3). ' . $method . ' ' . $route . ' is not open to it.', array( 'status' => 403 ) );
	}
	if ( 'DELETE' === $method ) {
		if ( preg_match( '#^/wc/v3/products/(categories|tags|attributes)#', $route ) ) {
			return new WP_Error( 'nostek_shop_no_term_delete', 'Product terms and attributes are not deleted by this account; ask a person.', array( 'status' => 403 ) );
		}
		if ( rest_sanitize_boolean( $request->get_param( 'force' ) ) ) {
			return new WP_Error( 'nostek_no_permanent_delete', 'This account moves products and coupons to the Trash only; a person deletes permanently.', array( 'status' => 403 ) );
		}
	}
	if ( str_ends_with( $route, '/batch' ) ) {
		if ( ! empty( $request->get_param( 'delete' ) ) ) {
			return new WP_Error( 'nostek_no_permanent_delete', 'Batch delete is permanent in WooCommerce; trash items one by one with DELETE (no force).', array( 'status' => 403 ) );
		}
		if ( ! str_contains( $route, '/products/categories' ) && ! str_contains( $route, '/products/tags' ) && ! str_contains( $route, '/attributes' ) ) {
			foreach ( array( 'create', 'update' ) as $k ) {
				foreach ( (array) $request->get_param( $k ) as $n => $item ) {
					$p = nostek_core_shop_item_problem( $item );
					if ( $p ) {
						return new WP_Error( 'nostek_shop_field', "$k[$n] $p", array( 'status' => 400 ) );
					}
				}
			}
		}
		return $result;
	}
	if ( in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) && preg_match( '#^/wc/v3/(products(/\d+(/variations(/\d+)?)?)?|coupons(/\d+)?)$#', $route ) ) {
		$p = nostek_core_shop_item_problem( $request->get_params() );
		if ( $p ) {
			return new WP_Error( 'nostek_shop_field', $p, array( 'status' => 400 ) );
		}
	}
	return $result;
}

/* ------------------------------------------- 2. no permanent delete */

add_filter( 'pre_delete_post', 'nostek_core_shop_block_permanent_delete', 10, 2 );
/**
 * Second fence: nothing is deleted permanently by this role, whatever the
 * route.
 *
 * @param WP_Post|false|null $delete Short-circuit value.
 * @param WP_Post            $post   Post.
 * @return WP_Post|false|null
 */
function nostek_core_shop_block_permanent_delete( $delete, $post ) {
	if ( null !== $delete || ! is_user_logged_in() || ! nostek_core_is_shop_user() ) {
		return $delete;
	}
	error_log( sprintf( 'nostek-core: REFUSE permanent delete post=%d type=%s user=%d (shop)', $post->ID, $post->post_type, get_current_user_id() ) );
	return false;
}

add_filter( 'pre_delete_term', 'nostek_core_shop_block_term_delete', 10, 2 );
/**
 * Terms are never deleted by this role (core has no short-circuit filter for
 * wp_delete_term, so stop the request here).
 *
 * @param int    $term_id  Term id.
 * @param string $taxonomy Taxonomy.
 */
function nostek_core_shop_block_term_delete( $term_id, $taxonomy ) {
	if ( is_user_logged_in() && nostek_core_is_shop_user() && ! nostek_core_shop_internal() ) {
		error_log( sprintf( 'nostek-core: REFUSE term delete term=%d taxonomy=%s user=%d (shop)', $term_id, $taxonomy, get_current_user_id() ) );
		wp_die( 'Terms are not deleted by this account.', 403 );
	}
}

/**
 * Set while this file's own undo code runs (undo of a term create deletes
 * the term).
 *
 * @param bool|null $set True / false to set, null to read.
 */
function nostek_core_shop_internal( $set = null ) {
	static $on = false;
	if ( null !== $set ) {
		$on = (bool) $set;
	}
	return $on;
}

/* ------------------------------------------------- snapshot of fields */

/**
 * Value for storage: dates as epoch, attributes as plain arrays.
 *
 * @param mixed $v Value.
 * @return mixed
 */
function nostek_core_shop_plain( $v ) {
	if ( $v instanceof WC_DateTime ) {
		return $v->getTimestamp();
	}
	if ( $v instanceof WC_Product_Attribute ) {
		return array(
			'id'        => $v->get_id(),
			'name'      => $v->get_name(),
			'options'   => array_values( array_map( 'strval', $v->get_options() ) ),
			'position'  => $v->get_position(),
			'visible'   => $v->get_visible(),
			'variation' => $v->get_variation(),
		);
	}
	if ( is_array( $v ) ) {
		return array_map( 'nostek_core_shop_plain', $v );
	}
	return $v;
}

/**
 * Fields kept in the audit, per object type.
 *
 * @param string $type product | variation | coupon.
 * @return string[]
 */
function nostek_core_shop_fields( $type ) {
	$common_product = array( 'status', 'description', 'sku', 'regular_price', 'sale_price', 'date_on_sale_from', 'date_on_sale_to', 'manage_stock', 'stock_quantity', 'stock_status', 'backorders', 'low_stock_amount', 'weight', 'length', 'width', 'height', 'tax_status', 'tax_class', 'image_id', 'attributes', 'menu_order', 'virtual', 'downloadable' );
	if ( 'product' === $type ) {
		return array_merge( array( 'name', 'slug', 'featured', 'catalog_visibility', 'short_description', 'sold_individually', 'category_ids', 'tag_ids', 'gallery_image_ids', 'default_attributes', 'purchase_note', 'reviews_allowed', 'upsell_ids', 'cross_sell_ids', 'product_url', 'button_text' ), $common_product );
	}
	if ( 'variation' === $type ) {
		return $common_product;
	}
	return array( 'code', 'description', 'status', 'discount_type', 'amount', 'date_expires', 'individual_use', 'product_ids', 'excluded_product_ids', 'usage_limit', 'usage_limit_per_user', 'limit_usage_to_x_items', 'free_shipping', 'product_categories', 'excluded_product_categories', 'exclude_sale_items', 'minimum_amount', 'maximum_amount' );
}

/**
 * Audit kind of a WooCommerce object.
 *
 * @param WC_Data $obj Object.
 */
function nostek_core_shop_kind( $obj ) {
	if ( $obj instanceof WC_Coupon ) {
		return 'coupon';
	}
	return $obj instanceof WC_Product_Variation ? 'variation' : 'product';
}

/**
 * Field values of an object.
 *
 * @param WC_Data $obj Object.
 * @return array<string, mixed>
 */
function nostek_core_shop_snapshot( $obj ) {
	$out = array();
	foreach ( nostek_core_shop_fields( nostek_core_shop_kind( $obj ) ) as $f ) {
		if ( is_callable( array( $obj, 'get_' . $f ) ) ) {
			$out[ $f ] = nostek_core_shop_plain( $obj->{'get_' . $f}( 'edit' ) );
		}
	}
	return $out;
}

/**
 * Same value for the audit (types may differ after storage).
 *
 * @param mixed $a A.
 * @param mixed $b B.
 */
function nostek_core_shop_same( $a, $b ) {
	return wp_json_encode( $a ) === wp_json_encode( $b ) || ( is_scalar( $a ) && is_scalar( $b ) && (string) $a === (string) $b );
}

/**
 * Changed fields: [before, after] restricted to what differs.
 *
 * @param array $before Before.
 * @param array $after  After.
 * @return array{0: array, 1: array}
 */
function nostek_core_shop_diff( $before, $after ) {
	$b = array();
	$a = array();
	foreach ( $after as $k => $v ) {
		if ( ! array_key_exists( $k, $before ) || ! nostek_core_shop_same( $before[ $k ], $v ) ) {
			$b[ $k ] = $before[ $k ] ?? null;
			$a[ $k ] = $v;
		}
	}
	return array( $b, $a );
}

/**
 * Short form for the global audit: scalars up to 60 characters, else a mark.
 *
 * @param array|null $fields Fields.
 * @return array|null
 */
function nostek_core_shop_short( $fields ) {
	if ( null === $fields ) {
		return null;
	}
	$out = array();
	foreach ( $fields as $k => $v ) {
		$out[ $k ] = ( is_scalar( $v ) || null === $v ) && mb_strlen( (string) $v ) <= 60 ? $v : '<changed>';
	}
	return $out;
}

/**
 * Target id for the audit and the post that holds the history.
 *
 * @param WC_Data $obj Object.
 */
function nostek_core_shop_target( $obj ) {
	$kind = nostek_core_shop_kind( $obj );
	if ( 'variation' === $kind ) {
		return 'product:' . $obj->get_parent_id() . '/variation:' . $obj->get_id();
	}
	return $kind . ':' . $obj->get_id();
}

/**
 * Writes the audit (global, short) and the item's history (full).
 *
 * @param WC_Data    $obj    Object (saved).
 * @param string     $action create | update | trash | restore | undo.
 * @param array|null $before Changed fields before.
 * @param array|null $after  Changed fields after.
 * @param string     $of     Audit id this undo reverts.
 * @return array Audit record.
 */
function nostek_core_shop_record( $obj, $action, $before, $after, $of = '' ) {
	$after_short = nostek_core_shop_short( $after );
	if ( '' !== $of ) {
		$after_short = array_merge( (array) $after_short, array( 'undo_of' => $of ) );
	}
	$rec   = nostek_core_agent_audit( nostek_core_shop_kind( $obj ), $action, nostek_core_shop_target( $obj ), nostek_core_shop_short( $before ), $after_short );
	$hist  = get_post_meta( $obj->get_id(), '_nostek_shop_history', true );
	$hist  = is_array( $hist ) ? $hist : array();
	$hist[] = array(
		'id'     => $rec['id'],
		'action' => $action,
		'before' => $before,
		'after'  => $after,
		'of'     => $of,
		'user'   => $rec['user'],
		'time'   => $rec['time'],
	);
	update_post_meta( $obj->get_id(), '_nostek_shop_history', wp_slash( array_slice( $hist, -NOSTEK_CORE_SHOP_HISTORY_KEEP ) ) );
	return $rec;
}

/* ------------------------------------- 4. coupon rules, 7. daily cap */

/**
 * Different products (or coupons) this account changed today (WIB).
 *
 * @param string $what product | coupon.
 * @return string[] Product / coupon ids.
 */
function nostek_core_shop_changed_today( $what ) {
	$today = wp_date( 'Y-m-d', null, new DateTimeZone( 'Asia/Jakarta' ) );
	$login = wp_get_current_user()->user_login;
	$ids   = array();
	foreach ( (array) get_option( 'nostek_agent_audit', array() ) as $r ) {
		if ( $login !== ( $r['user'] ?? '' ) || ! str_starts_with( (string) ( $r['time'] ?? '' ), $today ) || 'undo' === ( $r['action'] ?? '' ) ) {
			continue;
		}
		if ( preg_match( '#^' . $what . ':(\d+)#', (string) ( $r['target'] ?? '' ), $m ) ) {
			$ids[ $m[1] ] = true;
		}
	}
	return array_keys( $ids );
}

/**
 * Daily cap check for one object about to be saved.
 *
 * @param WC_Data $obj      Object.
 * @param bool    $creating New object.
 * @return WP_Error|null
 */
function nostek_core_shop_cap( $obj, $creating ) {
	$coupon = $obj instanceof WC_Coupon;
	$what   = $coupon ? 'coupon' : 'product';
	$max    = $coupon ? NOSTEK_CORE_SHOP_COUPONS_PER_DAY : NOSTEK_CORE_SHOP_PRODUCTS_PER_DAY;
	$id     = $obj instanceof WC_Product_Variation ? $obj->get_parent_id() : $obj->get_id();
	$today  = nostek_core_shop_changed_today( $what );
	if ( ! $creating && $id && in_array( (string) $id, array_map( 'strval', $today ), true ) ) {
		return null;
	}
	if ( count( $today ) >= $max ) {
		return new WP_Error( 'nostek_shop_limit', sprintf( 'At most %d different %ss per account per day (WIB); ask a person for more.', $max, $what ), array( 'status' => 429 ) );
	}
	return null;
}

/**
 * Coupon rules: percent at most 100, amount not negative, expiry required.
 *
 * @param WC_Coupon $c Coupon.
 * @return WP_Error|null
 */
function nostek_core_shop_coupon_problem( $c ) {
	$amount = (float) $c->get_amount( 'edit' );
	if ( $amount < 0 ) {
		return new WP_Error( 'nostek_coupon_amount', 'Coupon amount cannot be negative.', array( 'status' => 400 ) );
	}
	if ( 'percent' === $c->get_discount_type( 'edit' ) && $amount > 100 ) {
		return new WP_Error( 'nostek_coupon_percent', 'A percent coupon is at most 100.', array( 'status' => 400 ) );
	}
	if ( ! $c->get_date_expires( 'edit' ) ) {
		return new WP_Error( 'nostek_coupon_expiry', 'A coupon needs an expiry date (date_expires).', array( 'status' => 400 ) );
	}
	return null;
}

/* ------------------------------------------------------- 5. audit */

/**
 * Fields before the change, by object id, between the pre-insert filter
 * and the insert action (WooCommerce hands a freshly read object to the
 * action, so the object itself cannot carry it).
 *
 * @param int        $key   Object id.
 * @param array|null $value Set value; null = read.
 * @param bool       $clear Remove after reading.
 */
function nostek_core_shop_pending( $key, $value = null, $clear = false ) {
	static $store = array();
	if ( null !== $value ) {
		$store[ $key ] = $value;
		return $value;
	}
	$v = $store[ $key ] ?? null;
	if ( $clear ) {
		unset( $store[ $key ] );
	}
	return $v;
}

foreach ( NOSTEK_CORE_SHOP_TYPES as $nostek_core_type ) {
	add_filter( "woocommerce_rest_pre_insert_{$nostek_core_type}_object", 'nostek_core_shop_pre_insert', 20, 3 );
	add_action( "woocommerce_rest_insert_{$nostek_core_type}_object", 'nostek_core_shop_inserted', 20, 3 );
	add_action( "woocommerce_rest_delete_{$nostek_core_type}_object", 'nostek_core_shop_deleted', 20, 3 );
}
unset( $nostek_core_type );

/**
 * Before WooCommerce saves an object from the REST API: rules, cap, and the
 * stored state before the change.
 *
 * @param WC_Data|WP_Error $obj      Object with the request applied (unsaved).
 * @param WP_REST_Request  $request  Request.
 * @param bool             $creating New object.
 * @return WC_Data|WP_Error
 */
function nostek_core_shop_pre_insert( $obj, $request, $creating ) {
	if ( is_wp_error( $obj ) || ! nostek_core_is_shop_user() ) {
		return $obj;
	}
	if ( $obj instanceof WC_Coupon ) {
		$p = nostek_core_shop_coupon_problem( $obj );
		if ( $p ) {
			return $p;
		}
	}
	$cap = nostek_core_shop_cap( $obj, $creating );
	if ( $cap ) {
		return $cap;
	}
	$before = null;
	if ( ! $creating && $obj->get_id() ) {
		$fresh = $obj instanceof WC_Coupon ? new WC_Coupon( $obj->get_id() ) : wc_get_product( $obj->get_id() );
		if ( $fresh ) {
			$before = nostek_core_shop_snapshot( $fresh );
		}
	}
	if ( ! $creating && $obj->get_id() ) {
		nostek_core_shop_pending( $obj->get_id(), array( 'before' => $before ) );
	}
	return $obj;
}

/**
 * After WooCommerce saved it: audit the changed fields.
 *
 * @param WC_Data         $obj      Saved object.
 * @param WP_REST_Request $request  Request.
 * @param bool            $creating New object.
 */
function nostek_core_shop_inserted( $obj, $request, $creating ) {
	if ( ! nostek_core_is_shop_user() ) {
		return;
	}
	$pending = $creating ? null : nostek_core_shop_pending( $obj->get_id(), null, true );
	$after   = nostek_core_shop_snapshot( $obj );
	if ( $creating || null === ( $pending['before'] ?? null ) ) {
		nostek_core_shop_record( $obj, 'create', null, $after );
		return;
	}
	list( $b, $a ) = nostek_core_shop_diff( $pending['before'], $after );
	if ( $a ) {
		nostek_core_shop_record( $obj, 'update', $b, $a );
	}
}

/**
 * Trash through the REST API (force is refused for this role).
 *
 * @param WC_Data          $obj      Object.
 * @param WP_REST_Response $response Response.
 * @param WP_REST_Request  $request  Request.
 */
function nostek_core_shop_deleted( $obj, $response, $request ) {
	if ( ! nostek_core_is_shop_user() ) {
		return;
	}
	$id    = (int) $request['id'];
	$fresh = nostek_core_shop_object( $id );
	if ( ! $fresh ) {
		return;
	}
	$status = (string) get_post_meta( $id, '_wp_trash_meta_status', true );
	nostek_core_shop_record( $fresh, 'trash', array( 'status' => $status ), array( 'status' => 'trash' ) );
}

/* Product categories, tags and attribute terms: core term hooks. */

/**
 * Product taxonomies this role edits.
 *
 * @param string $taxonomy Taxonomy.
 */
function nostek_core_shop_taxonomy( $taxonomy ) {
	return in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true ) || str_starts_with( (string) $taxonomy, 'pa_' );
}

/**
 * Term fields kept in the audit.
 *
 * @param int    $term_id  Term id.
 * @param string $taxonomy Taxonomy.
 * @return array|null
 */
function nostek_core_shop_term_fields( $term_id, $taxonomy ) {
	$t = get_term( (int) $term_id, $taxonomy );
	if ( ! $t instanceof WP_Term ) {
		return null;
	}
	return array(
		'name'        => $t->name,
		'slug'        => $t->slug,
		'description' => $t->description,
		'parent'      => (int) $t->parent,
	);
}

/**
 * Term state before an update.
 *
 * @param string|null $key   Term key "taxonomy:id"; null with $value = null reads all.
 * @param array|null  $value Value to store.
 */
function nostek_core_shop_term_before( $key, $value = null ) {
	static $store = array();
	if ( null !== $value ) {
		$store[ $key ] = $value;
	}
	return $store[ $key ] ?? null;
}

add_action(
	'edit_terms',
	static function ( $term_id, $taxonomy ) {
		if ( nostek_core_shop_taxonomy( $taxonomy ) && nostek_core_is_shop_user() && ! nostek_core_shop_internal() ) {
			nostek_core_shop_term_before( $taxonomy . ':' . $term_id, nostek_core_shop_term_fields( $term_id, $taxonomy ) );
		}
	},
	10,
	2
);

add_action(
	'edited_term',
	static function ( $term_id, $tt_id, $taxonomy ) {
		if ( ! nostek_core_shop_taxonomy( $taxonomy ) || ! nostek_core_is_shop_user() || nostek_core_shop_internal() ) {
			return;
		}
		$before = nostek_core_shop_term_before( $taxonomy . ':' . $term_id );
		$after  = nostek_core_shop_term_fields( $term_id, $taxonomy );
		if ( is_array( $before ) && is_array( $after ) ) {
			list( $b, $a ) = nostek_core_shop_diff( $before, $after );
			if ( $a ) {
				nostek_core_agent_audit( 'product_term', 'update', 'term:' . $taxonomy . ':' . $term_id, $b, $a );
			}
		}
	},
	10,
	3
);

add_action(
	'created_term',
	static function ( $term_id, $tt_id, $taxonomy ) {
		if ( nostek_core_shop_taxonomy( $taxonomy ) && nostek_core_is_shop_user() && ! nostek_core_shop_internal() ) {
			nostek_core_agent_audit( 'product_term', 'create', 'term:' . $taxonomy . ':' . $term_id, null, nostek_core_shop_term_fields( $term_id, $taxonomy ) );
		}
	},
	10,
	3
);

add_action(
	'woocommerce_attribute_added',
	static function ( $id, $data ) {
		if ( nostek_core_is_shop_user() ) {
			nostek_core_agent_audit( 'attribute', 'create', 'attribute:' . $id, null, array_intersect_key( (array) $data, array_flip( array( 'attribute_name', 'attribute_label', 'attribute_type', 'attribute_orderby', 'attribute_public' ) ) ) );
		}
	},
	10,
	2
);

add_action(
	'woocommerce_attribute_updated',
	static function ( $id, $data, $old_slug ) {
		if ( nostek_core_is_shop_user() ) {
			nostek_core_agent_audit( 'attribute', 'update', 'attribute:' . $id, array( 'attribute_name' => $old_slug ), array_intersect_key( (array) $data, array_flip( array( 'attribute_name', 'attribute_label', 'attribute_type', 'attribute_orderby', 'attribute_public' ) ) ) );
		}
	},
	10,
	3
);

/* ------------------------------------------------ 6. history + undo */

add_action( 'rest_api_init', 'nostek_core_register_shop_routes' );
function nostek_core_register_shop_routes() {
	$perm = static fn() => nostek_core_is_shop_user() || current_user_can( 'manage_options' );
	register_rest_route(
		'nostek/v1',
		'/shop/history/(?P<id>\d+)',
		array(
			'methods'             => 'GET',
			'callback'            => 'nostek_core_rest_shop_history',
			'permission_callback' => $perm,
		)
	);
	register_rest_route(
		'nostek/v1',
		'/shop/undo',
		array(
			'methods'             => 'POST',
			'callback'            => 'nostek_core_rest_shop_undo',
			'permission_callback' => $perm,
			'args'                => array(
				'audit' => array(
					'required' => true,
					'type'     => 'string',
				),
			),
		)
	);
}

/**
 * Product, variation or coupon by post id.
 *
 * @param int $id Post id.
 * @return WC_Data|null
 */
function nostek_core_shop_object( $id ) {
	$type = get_post_type( (int) $id );
	if ( 'shop_coupon' === $type ) {
		return new WC_Coupon( (int) $id );
	}
	if ( in_array( $type, array( 'product', 'product_variation' ), true ) && function_exists( 'wc_get_product' ) ) {
		$p = wc_get_product( (int) $id );
		return $p ? $p : null;
	}
	return null;
}

/**
 * GET /nostek/v1/shop/history/<id>: full before / after of the last changes
 * of one product, variation or coupon (newest first).
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_shop_history( $req ) {
	$id = (int) $req['id'];
	if ( ! in_array( get_post_type( $id ), NOSTEK_CORE_SHOP_TYPES, true ) ) {
		return nostek_core_agent_error( 'nostek_shop_missing', 'No such product, variation or coupon.', 404 );
	}
	$hist = get_post_meta( $id, '_nostek_shop_history', true );
	return rest_ensure_response( array_reverse( is_array( $hist ) ? $hist : array() ) );
}

/**
 * Puts field values on an object.
 *
 * @param WC_Data $obj    Object.
 * @param array   $fields Field => value.
 */
function nostek_core_shop_apply( $obj, $fields ) {
	foreach ( $fields as $f => $v ) {
		if ( 'attributes' === $f && $obj instanceof WC_Product && ! $obj instanceof WC_Product_Variation ) {
			$attrs = array();
			foreach ( (array) $v as $key => $a ) {
				$attr = new WC_Product_Attribute();
				$attr->set_id( (int) $a['id'] );
				$attr->set_name( (string) $a['name'] );
				$attr->set_options( (array) $a['options'] );
				$attr->set_position( (int) $a['position'] );
				$attr->set_visible( (bool) $a['visible'] );
				$attr->set_variation( (bool) $a['variation'] );
				$attrs[ $key ] = $attr;
			}
			$v = $attrs;
		}
		if ( is_callable( array( $obj, 'set_' . $f ) ) ) {
			$obj->{'set_' . $f}( $v );
		}
	}
}

/**
 * POST /nostek/v1/shop/undo {audit}: reverts one shop change.
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_shop_undo( $req ) {
	$aid = (string) $req['audit'];
	$rec = null;
	foreach ( (array) get_option( 'nostek_agent_audit', array() ) as $r ) {
		if ( ( $r['id'] ?? '' ) === $aid ) {
			$rec = $r;
		}
	}
	if ( ! $rec || ! in_array( $rec['kind'] ?? '', array( 'product', 'variation', 'coupon', 'product_term' ), true ) ) {
		return nostek_core_agent_error( 'nostek_undo_missing', 'No shop change with this audit id (attribute changes are audited but undone by a person).', 404 );
	}
	if ( 'product_term' === $rec['kind'] ) {
		return nostek_core_shop_undo_term( $rec );
	}
	$id    = preg_match( '#(\d+)$#', (string) $rec['target'], $m ) ? (int) $m[1] : 0;
	$entry = null;
	$hist  = get_post_meta( $id, '_nostek_shop_history', true );
	foreach ( is_array( $hist ) ? $hist : array() as $h ) {
		if ( ( $h['id'] ?? '' ) === $aid ) {
			$entry = $h;
		}
	}
	$obj = nostek_core_shop_object( $id );
	if ( ! $entry || ! $obj ) {
		return nostek_core_agent_error( 'nostek_undo_missing', 'The item or its history is gone (history keeps the last ' . NOSTEK_CORE_SHOP_HISTORY_KEEP . ' changes).', 404 );
	}
	$status = get_post_status( $id );
	switch ( $entry['action'] ) {
		case 'create':
			if ( 'trash' === $status ) {
				return nostek_core_agent_error( 'nostek_undo_done', 'Already in the Trash.', 409 );
			}
			wp_trash_post( $id );
			$rec2 = nostek_core_shop_record( nostek_core_shop_object( $id ), 'undo', array( 'status' => $status ), array( 'status' => 'trash' ), $aid );
			break;
		case 'trash':
			if ( 'trash' !== $status ) {
				return nostek_core_agent_error( 'nostek_undo_done', 'The item is not in the Trash.', 409 );
			}
			$old = (string) ( $entry['before']['status'] ?? 'draft' );
			$fn  = static fn() => $old ? $old : 'draft';
			add_filter( 'wp_untrash_post_status', $fn );
			wp_untrash_post( $id );
			remove_filter( 'wp_untrash_post_status', $fn );
			$rec2 = nostek_core_shop_record( nostek_core_shop_object( $id ), 'undo', array( 'status' => 'trash' ), array( 'status' => get_post_status( $id ) ), $aid );
			break;
		default: // update, restore, undo.
			$now = nostek_core_shop_snapshot( $obj );
			$changed = array();
			foreach ( (array) $entry['after'] as $f => $v ) {
				if ( array_key_exists( $f, $now ) && ! nostek_core_shop_same( $now[ $f ], $v ) ) {
					$changed[] = $f;
				}
			}
			if ( $changed ) {
				return nostek_core_agent_error( 'nostek_undo_conflict', 'These fields changed again since; undo the newer change first: ' . implode( ', ', $changed ), 409, array( 'fields' => $changed ) );
			}
			nostek_core_shop_apply( $obj, (array) $entry['before'] );
			$obj->save();
			$obj = nostek_core_shop_object( $id );
			list( $b, $a ) = nostek_core_shop_diff( $now, nostek_core_shop_snapshot( $obj ) );
			$rec2 = nostek_core_shop_record( $obj, 'undo', $b, $a, $aid );
	}
	return rest_ensure_response(
		array(
			'undone' => $aid,
			'audit'  => $rec2['id'],
			'target' => $rec2['target'],
			'after'  => $rec2['after'],
		)
	);
}

/**
 * Undo of a product term change (update = old name / slug / description /
 * parent back; create = term removed while no product uses it).
 *
 * @param array $rec Audit record.
 */
function nostek_core_shop_undo_term( $rec ) {
	if ( ! preg_match( '#^term:([a-z0-9_-]+):(\d+)$#', (string) $rec['target'], $m ) ) {
		return nostek_core_agent_error( 'nostek_undo_missing', 'Bad term target.', 404 );
	}
	$tax = $m[1];
	$tid = (int) $m[2];
	$now = nostek_core_shop_term_fields( $tid, $tax );
	if ( ! $now ) {
		return nostek_core_agent_error( 'nostek_undo_missing', 'The term is gone.', 404 );
	}
	nostek_core_shop_internal( true );
	if ( 'create' === $rec['action'] ) {
		$term = get_term( $tid, $tax );
		if ( $term->count > 0 ) {
			nostek_core_shop_internal( false );
			return nostek_core_agent_error( 'nostek_term_in_use', 'Products use this term; remove it from them first.', 409, array( 'count' => $term->count ) );
		}
		wp_delete_term( $tid, $tax );
		nostek_core_shop_internal( false );
		$rec2 = nostek_core_agent_audit( 'product_term', 'undo', $rec['target'], $now, array( 'deleted' => true, 'undo_of' => $rec['id'] ) );
	} else {
		foreach ( (array) $rec['after'] as $f => $v ) {
			if ( array_key_exists( $f, $now ) && ! nostek_core_shop_same( $now[ $f ], $v ) ) {
				nostek_core_shop_internal( false );
				return nostek_core_agent_error( 'nostek_undo_conflict', 'The term changed again since; undo the newer change first.', 409 );
			}
		}
		wp_update_term( $tid, $tax, (array) $rec['before'] );
		nostek_core_shop_internal( false );
		$after = nostek_core_shop_term_fields( $tid, $tax );
		list( $b, $a ) = nostek_core_shop_diff( $now, $after );
		$rec2 = nostek_core_agent_audit( 'product_term', 'undo', $rec['target'], $b, array_merge( $a, array( 'undo_of' => $rec['id'] ) ) );
	}
	return rest_ensure_response(
		array(
			'undone' => $rec['id'],
			'audit'  => $rec2['id'],
			'target' => $rec2['target'],
			'after'  => $rec2['after'],
		)
	);
}
