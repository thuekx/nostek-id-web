<?php
/**
 * Read-only diagnostics for the "Nostek Diagnostics" role (WEB-63, request
 * CL-NOSTEK-NID-20261227-01 "Asked 2", Nostek Core 0.13.0).
 *
 * GET /wp-json/nostek/v1/diag/status       versions (WordPress, PHP, theme,
 *     WooCommerce, Nostek Core) + the WooCommerce system status sections
 *     environment, database version, active / inactive / must-use plugins,
 *     theme with template overrides, security.
 * GET /wp-json/nostek/v1/diag/plugins      every plugin: version, active,
 *     update available (new version), auto-update.
 * GET /wp-json/nostek/v1/diag/site-health  Site Health test results
 *     (cached 15 minutes; ?fresh=1 runs them again, at most every 5 minutes).
 * GET /wp-json/nostek/v1/errors?since=&level=&source=&limit=
 *     last PHP and browser (JS) errors, newest first: time WIB, level,
 *     file:line relative to the WordPress folder, message with paths and
 *     values masked, count.
 *
 * Paths, e-mail addresses, IP addresses, URLs and long tokens are masked in
 * every answer. Nothing here writes, except the error log itself (option
 * nostek_error_log, last NOSTEK_CORE_ERRORS_KEEP different errors).
 * The role may call only these routes (plus users/me and the audit); its
 * Application Password works on the REST API only, never XML-RPC.
 *
 * @package NostekCore
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NOSTEK_CORE_ERRORS_KEEP        = 200;
const NOSTEK_CORE_ERRORS_PER_REQUEST = 20;
const NOSTEK_CORE_JS_ERRORS_PER_HOUR = 30;

/**
 * May read diagnostics: the diagnostics role or an administrator.
 */
function nostek_core_diag_allowed() {
	return current_user_can( 'nostek_diagnostics' ) || current_user_can( 'manage_options' );
}

/**
 * True when the user holds the diagnostics role and nothing more.
 */
function nostek_core_is_diag_user() {
	$user = wp_get_current_user();
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	$roles = (array) $user->roles;
	return in_array( 'nostek_diag', $roles, true ) && ! array_intersect( $roles, array( 'administrator', 'editor', 'shop_manager' ) );
}

/* -------------------------------------------------------- masking */

/**
 * Masks a text for the agents: WordPress folder => relative, other absolute
 * paths, e-mail, IP, URLs, long tokens and long numbers => markers.
 *
 * @param string $s   Text.
 * @param int    $max Maximum length.
 */
function nostek_core_diag_mask( $s, $max = 300 ) {
	$s     = (string) $s;
	$roots = array_unique( array_filter( array( ABSPATH, realpath( ABSPATH ) ? trailingslashit( realpath( ABSPATH ) ) : '' ) ) );
	foreach ( $roots as $root ) {
		$s = str_replace( $root, '', $s );
	}
	$s = preg_replace( '#[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}#', '<email>', $s );
	$s = preg_replace( '#\bhttps?://[^\s"\'<>)]+#i', '<url>', $s );
	$s = preg_replace( '#(?<![\w.])/(?:[\w.@-]+/)+[\w.@-]*#', '<path>', $s );
	$s = preg_replace( '#\b[A-Za-z]:\\\\[^\s"\']+#', '<path>', $s );
	$s = preg_replace( '#\b\d{1,3}(?:\.\d{1,3}){3}\b#', '<ip>', $s );
	$s = preg_replace( '#\b(?=[A-Za-z0-9+/_=-]*\d)(?=[A-Za-z0-9+/_=-]*[A-Za-z])[A-Za-z0-9+/_=-]{24,}#', '<token>', $s );
	$s = preg_replace( '#\b\d{6,}\b#', '<n>', $s );
	return mb_substr( $s, 0, $max );
}

/**
 * Masks every string in a nested value.
 *
 * @param mixed $v Value.
 * @return mixed
 */
function nostek_core_diag_mask_all( $v ) {
	if ( is_array( $v ) ) {
		return array_map( 'nostek_core_diag_mask_all', $v );
	}
	return is_string( $v ) ? nostek_core_diag_mask( $v, 500 ) : $v;
}

/**
 * Epoch => "Y-m-d H:i:s WIB".
 *
 * @param int $t Epoch.
 */
function nostek_core_diag_wib( $t ) {
	return $t ? wp_date( 'Y-m-d H:i:s', (int) $t, new DateTimeZone( 'Asia/Jakarta' ) ) . ' WIB' : '';
}

/* ---------------------------------------------------- error capture */

/**
 * Errors seen in this request, by key.
 *
 * @param array|null $add Record to add.
 * @return array<string, array>
 */
function nostek_core_errors_buffer( $add = null ) {
	static $buf = array();
	if ( null !== $add ) {
		$k = $add['key'];
		if ( isset( $buf[ $k ] ) ) {
			++$buf[ $k ]['count'];
		} elseif ( count( $buf ) < NOSTEK_CORE_ERRORS_PER_REQUEST ) {
			$buf[ $k ] = $add;
		}
	}
	return $buf;
}

/**
 * Level name of a PHP error number.
 *
 * @param int $no Error number.
 */
function nostek_core_error_level( $no ) {
	if ( $no & ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ) ) {
		return 'fatal';
	}
	if ( $no & ( E_USER_ERROR | E_RECOVERABLE_ERROR ) ) {
		return 'error';
	}
	if ( $no & ( E_WARNING | E_CORE_WARNING | E_COMPILE_WARNING | E_USER_WARNING ) ) {
		return 'warning';
	}
	if ( $no & ( E_DEPRECATED | E_USER_DEPRECATED ) ) {
		return 'deprecated';
	}
	return 'notice';
}

/**
 * One error into this request's buffer.
 *
 * @param string $source php | js.
 * @param string $level  Level.
 * @param string $file   File (absolute or URL path).
 * @param int    $line   Line.
 * @param string $msg    Message.
 */
function nostek_core_error_note( $source, $level, $file, $line, $msg ) {
	$file = nostek_core_diag_mask( (string) $file, 200 );
	$msg  = nostek_core_diag_mask( (string) $msg, 300 );
	nostek_core_errors_buffer(
		array(
			'key'     => substr( md5( $source . '|' . $level . '|' . $file . '|' . $line . '|' . $msg ), 0, 12 ),
			'source'  => $source,
			'level'   => $level,
			'file'    => $file,
			'line'    => (int) $line,
			'message' => $msg,
			'count'   => 1,
		)
	);
}

/**
 * PHP error handler: notes the error, then lets the previous handler (or
 * PHP itself) handle it as before.
 *
 * @param int    $no   Error number.
 * @param string $str  Message.
 * @param string $file File.
 * @param int    $line Line.
 */
function nostek_core_php_error_handler( $no, $str, $file = '', $line = 0 ) {
	if ( error_reporting() & $no ) {
		nostek_core_error_note( 'php', nostek_core_error_level( $no ), $file, $line, $str );
	}
	$prev = $GLOBALS['nostek_core_prev_error_handler'] ?? null;
	return is_callable( $prev ) ? (bool) call_user_func( $prev, $no, $str, $file, $line ) : false;
}

/**
 * Writes this request's errors to the stored log (merged by key). A known
 * error is written again at most once a minute, so its count is a lower
 * bound on a busy site.
 */
function nostek_core_errors_flush() {
	static $done = false;
	$buf = nostek_core_errors_buffer();
	if ( $done || ! $buf || ! function_exists( 'get_option' ) ) {
		return;
	}
	$done = true;
	$log  = get_option( 'nostek_error_log', array() );
	$log  = is_array( $log ) ? $log : array();
	$now  = time();
	$dirty = false;
	foreach ( $buf as $k => $e ) {
		if ( isset( $log[ $k ] ) ) {
			if ( 'fatal' !== $e['level'] && $now - (int) $log[ $k ]['last'] < 60 ) {
				continue;
			}
			$log[ $k ]['count'] += $e['count'];
			$log[ $k ]['last']   = $now;
		} else {
			unset( $e['key'] );
			$log[ $k ] = array_merge( $e, array( 'first' => $now, 'last' => $now ) );
		}
		$dirty = true;
	}
	if ( ! $dirty ) {
		return;
	}
	uasort( $log, static fn( $a, $b ) => $b['last'] <=> $a['last'] );
	update_option( 'nostek_error_log', array_slice( $log, 0, NOSTEK_CORE_ERRORS_KEEP, true ), false );
}

/**
 * Fatal errors: from WordPress's own fatal handler (it ends the request
 * before other shutdown functions) and from our shutdown function when that
 * handler is off.
 *
 * @param array|null $error error_get_last() value.
 */
function nostek_core_note_fatal( $error ) {
	static $seen = false;
	if ( $seen || ! is_array( $error ) || ! ( $error['type'] & ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR ) ) ) {
		return;
	}
	$seen = true;
	$msg  = strtok( (string) $error['message'], "\n" ); // First line only: no stack trace with values.
	nostek_core_error_note( 'php', 'fatal', $error['file'], $error['line'], $msg );
	nostek_core_errors_flush();
}

if ( ! defined( 'NOSTEK_CORE_NO_ERROR_CAPTURE' ) ) {
	$GLOBALS['nostek_core_prev_error_handler'] = set_error_handler( 'nostek_core_php_error_handler' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
	add_filter(
		'wp_should_handle_php_error',
		static function ( $handle, $error ) {
			nostek_core_note_fatal( $error );
			return $handle;
		},
		10,
		2
	);
	register_shutdown_function(
		static function () {
			nostek_core_note_fatal( error_get_last() );
			nostek_core_errors_flush();
		}
	);
}

/* --------------------------------------------------- browser errors */

add_action( 'wp_enqueue_scripts', 'nostek_core_js_error_script', 1 );
/**
 * A tiny reporter for script errors from this site's own files (theme and
 * plugins); at most three a page view, nothing about the visitor.
 */
function nostek_core_js_error_script() {
	if ( defined( 'NOSTEK_CORE_NO_ERROR_CAPTURE' ) ) {
		return;
	}
	$cfg = wp_json_encode(
		array(
			'u' => esc_url_raw( rest_url( 'nostek/v1/errors/js' ) ),
			'o' => untrailingslashit( home_url() ),
		),
		JSON_UNESCAPED_SLASHES
	);
	wp_register_script( 'nostek-core-errors', false, array(), NOSTEK_CORE_VERSION, false );
	wp_enqueue_script( 'nostek-core-errors' );
	wp_add_inline_script(
		'nostek-core-errors',
		'(function(c){var n=0;function s(m,f,l){if(n>2||!f||f.indexOf(c.o+"/wp-")!==0)return;n++;try{fetch(c.u,{method:"POST",keepalive:true,credentials:"omit",headers:{"Content-Type":"application/json"},body:JSON.stringify({message:String(m).slice(0,300),source:String(f).slice(0,300),line:l|0})})}catch(e){}}'
		. 'addEventListener("error",function(e){if(e.message)s(e.message,e.filename,e.lineno)});'
		. 'addEventListener("unhandledrejection",function(e){var r=e.reason,st=r&&r.stack?String(r.stack):"",m=st.match(/(https?:\/\/[^\s)]+):(\d+):\d+/);if(m)s("Unhandled rejection: "+(r.message||r),m[1],m[2])})})(' . $cfg . ');'
	);
}

/**
 * POST /nostek/v1/errors/js {message, source, line}: open to visitors, kept
 * only for this site's own /wp-content/ or /wp-includes/ files, at most
 * NOSTEK_CORE_JS_ERRORS_PER_HOUR new reports an hour (site-wide). No IP,
 * cookie or user agent is stored.
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_js_error( $req ) {
	$src  = (string) $req['source'];
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$path = (string) wp_parse_url( $src, PHP_URL_PATH );
	if ( strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) ) !== $host || ! preg_match( '#/wp-(content|includes)/#', $path ) ) {
		return new WP_REST_Response( array( 'kept' => false ), 202 );
	}
	$n = (int) get_transient( 'nostek_js_errors_hour' );
	if ( $n >= NOSTEK_CORE_JS_ERRORS_PER_HOUR ) {
		return new WP_REST_Response( array( 'kept' => false ), 202 );
	}
	set_transient( 'nostek_js_errors_hour', $n + 1, HOUR_IN_SECONDS );
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$rel  = ltrim( '/' !== $home && str_starts_with( $path, $home ) ? substr( $path, strlen( $home ) ) : $path, '/' );
	nostek_core_error_note( 'js', 'error', $rel, (int) $req['line'], (string) $req['message'] );
	nostek_core_errors_flush();
	return new WP_REST_Response( array( 'kept' => true ), 202 );
}

/* ---------------------------------------------------------- routes */

add_action( 'rest_api_init', 'nostek_core_register_diag_routes' );
function nostek_core_register_diag_routes() {
	$perm = 'nostek_core_diag_allowed';
	foreach ( array(
		'/diag/status'      => 'nostek_core_rest_diag_status',
		'/diag/plugins'     => 'nostek_core_rest_diag_plugins',
		'/diag/site-health' => 'nostek_core_rest_diag_site_health',
		'/errors'           => 'nostek_core_rest_errors',
	) as $route => $cb ) {
		register_rest_route(
			'nostek/v1',
			$route,
			array(
				'methods'             => 'GET',
				'callback'            => $cb,
				'permission_callback' => $perm,
			)
		);
	}
	register_rest_route(
		'nostek/v1',
		'/errors/js',
		array(
			'methods'             => 'POST',
			'callback'            => 'nostek_core_rest_js_error',
			'permission_callback' => '__return_true',
			'args'                => array(
				'message' => array(
					'required' => true,
					'type'     => 'string',
				),
				'source'  => array(
					'required' => true,
					'type'     => 'string',
				),
				'line'    => array( 'type' => 'integer' ),
			),
		)
	);
}

/**
 * GET /nostek/v1/errors?since=&level=&source=&limit=
 * since = epoch, ISO 8601 or "Y-m-d H:i" (WIB).
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_errors( $req ) {
	$since = (string) $req->get_param( 'since' );
	$t     = 0;
	if ( '' !== $since ) {
		if ( ctype_digit( $since ) ) {
			$t = (int) $since;
		} else {
			try {
				$t = ( new DateTimeImmutable( $since, new DateTimeZone( 'Asia/Jakarta' ) ) )->getTimestamp();
			} catch ( Exception $e ) {
				return nostek_core_agent_error( 'nostek_errors_since', 'since = epoch seconds, ISO 8601 or "YYYY-MM-DD HH:MM" (WIB).', 400 );
			}
		}
	}
	$level  = (string) $req->get_param( 'level' );
	$source = (string) $req->get_param( 'source' );
	$limit  = max( 1, min( NOSTEK_CORE_ERRORS_KEEP, (int) ( $req->get_param( 'limit' ) ?: 50 ) ) );
	$out    = array();
	foreach ( (array) get_option( 'nostek_error_log', array() ) as $e ) {
		if ( (int) $e['last'] < $t || ( '' !== $level && $e['level'] !== $level ) || ( '' !== $source && $e['source'] !== $source ) ) {
			continue;
		}
		$out[] = array(
			'time'    => nostek_core_diag_wib( $e['last'] ),
			'first'   => nostek_core_diag_wib( $e['first'] ),
			'epoch'   => (int) $e['last'],
			'source'  => $e['source'],
			'level'   => $e['level'],
			'file'    => $e['file'],
			'line'    => (int) $e['line'],
			'message' => $e['message'],
			'count'   => (int) $e['count'],
		);
	}
	usort( $out, static fn( $a, $b ) => $b['epoch'] <=> $a['epoch'] );
	return rest_ensure_response( array_slice( $out, 0, $limit ) );
}

/**
 * GET /nostek/v1/diag/status
 */
function nostek_core_rest_diag_status() {
	$theme = wp_get_theme();
	$out   = array(
		'time'        => nostek_core_diag_wib( time() ),
		'wordpress'   => get_bloginfo( 'version' ),
		'php'         => PHP_VERSION,
		'nostek_core' => NOSTEK_CORE_VERSION,
		'theme'       => array(
			'name'    => $theme->get( 'Name' ),
			'slug'    => $theme->get_stylesheet(),
			'version' => $theme->get( 'Version' ),
		),
		'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : null,
	);
	if ( class_exists( 'WC_REST_System_Status_V2_Controller' ) ) {
		$c   = class_exists( 'WC_REST_System_Status_Controller' ) ? new WC_REST_System_Status_Controller() : new WC_REST_System_Status_V2_Controller();
		$env = $c->get_environment_info_per_fields( array( 'environment' ) );
		foreach ( array( 'log_directory', 'server_info' ) as $k ) {
			unset( $env[ $k ] );
		}
		$db  = $c->get_database_info();
		$out['system_status'] = nostek_core_diag_mask_all(
			array(
				'environment'        => $env,
				'database'           => array( 'wc_database_version' => $db['wc_database_version'] ?? null ),
				'active_plugins'     => $c->get_active_plugins(),
				'inactive_plugins'   => $c->get_inactive_plugins(),
				'dropins_mu_plugins' => $c->get_dropins_mu_plugins(),
				'theme'              => $c->get_theme_info(),
				'security'           => $c->get_security_info(),
			)
		);
	}
	return rest_ensure_response( $out );
}

/**
 * GET /nostek/v1/diag/plugins
 */
function nostek_core_rest_diag_plugins() {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$updates = get_site_transient( 'update_plugins' );
	$auto    = (array) get_site_option( 'auto_update_plugins', array() );
	$out     = array();
	foreach ( get_plugins() as $file => $p ) {
		$u     = $updates && isset( $updates->response[ $file ] ) ? $updates->response[ $file ] : null;
		$out[] = array(
			'plugin'      => $file,
			'name'        => $p['Name'],
			'version'     => $p['Version'],
			'active'      => is_plugin_active( $file ),
			'update'      => (bool) $u,
			'new_version' => $u ? (string) ( $u->new_version ?? '' ) : null,
			'auto_update' => in_array( $file, $auto, true ),
		);
	}
	return rest_ensure_response(
		array(
			'checked' => $updates && ! empty( $updates->last_checked ) ? nostek_core_diag_wib( $updates->last_checked ) : null,
			'plugins' => $out,
		)
	);
}

/**
 * GET /nostek/v1/diag/site-health?fresh=1
 *
 * @param WP_REST_Request $req Request.
 */
function nostek_core_rest_diag_site_health( $req ) {
	$cached = get_transient( 'nostek_diag_site_health' );
	$fresh  = rest_sanitize_boolean( $req->get_param( 'fresh' ) ) && ! get_transient( 'nostek_diag_site_health_lock' );
	if ( is_array( $cached ) && ! $fresh ) {
		return rest_ensure_response( $cached );
	}
	set_transient( 'nostek_diag_site_health_lock', 1, 5 * MINUTE_IN_SECONDS );
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	$health = WP_Site_Health::get_instance();
	$tests  = WP_Site_Health::get_tests();
	$out    = array();
	$run    = static function ( $name, $test ) use ( $health ) {
		$cb = $test['async_direct_test'] ?? $test['test'] ?? null;
		if ( is_string( $cb ) && is_callable( array( $health, 'get_test_' . $cb ) ) ) {
			$cb = array( $health, 'get_test_' . $cb );
		}
		if ( ! is_callable( $cb ) ) {
			return null;
		}
		try {
			$r = call_user_func( $cb );
		} catch ( Throwable $e ) {
			return array(
				'test'   => $name,
				'status' => 'unknown',
				'label'  => 'Test failed: ' . nostek_core_diag_mask( $e->getMessage() ),
			);
		}
		if ( ! is_array( $r ) || empty( $r['status'] ) ) {
			return null;
		}
		return array(
			'test'        => $name,
			'status'      => $r['status'],
			'label'       => wp_strip_all_tags( (string) ( $r['label'] ?? '' ) ),
			'badge'       => wp_strip_all_tags( (string) ( $r['badge']['label'] ?? '' ) ),
			'description' => nostek_core_diag_mask( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $r['description'] ?? '' ) ) ) ), 600 ),
		);
	};
	foreach ( array( 'direct', 'async' ) as $kind ) {
		foreach ( (array) ( $tests[ $kind ] ?? array() ) as $name => $test ) {
			if ( 'async' === $kind && empty( $test['async_direct_test'] ) ) {
				continue;
			}
			$r = $run( $name, $test );
			if ( $r ) {
				$out[] = $r;
			}
		}
	}
	$counts = array_count_values( array_column( $out, 'status' ) );
	$res    = array(
		'time'   => nostek_core_diag_wib( time() ),
		'counts' => array(
			'good'        => $counts['good'] ?? 0,
			'recommended' => $counts['recommended'] ?? 0,
			'critical'    => $counts['critical'] ?? 0,
		),
		'tests'  => $out,
	);
	set_transient( 'nostek_diag_site_health', $res, 15 * MINUTE_IN_SECONDS );
	return rest_ensure_response( $res );
}

/* --------------------------------------------- route fence + XML-RPC */

add_filter( 'rest_pre_dispatch', 'nostek_core_diag_rest_gate', 9, 3 );
/**
 * The diagnostics role reads its own routes only.
 *
 * @param mixed           $result  Short-circuit value.
 * @param WP_REST_Server  $server  Server.
 * @param WP_REST_Request $request Request.
 * @return mixed
 */
function nostek_core_diag_rest_gate( $result, $server, $request ) {
	if ( null !== $result || ! nostek_core_is_diag_user() ) {
		return $result;
	}
	$route = untrailingslashit( $request->get_route() );
	if ( 'GET' === $request->get_method() && preg_match( '#^/(nostek/v1/(diag/[a-z-]+|errors|agent-audit)|wp/v2/users/me)$#', $route ) ) {
		return $result;
	}
	return new WP_Error( 'nostek_diag_route', 'This account reads diagnostics only (GET /nostek/v1/diag/status, /diag/plugins, /diag/site-health, /errors).', array( 'status' => 403 ) );
}

/**
 * Roles whose Application Passwords work on the REST API only.
 *
 * @return string[]
 */
function nostek_core_api_only_roles() {
	return array( 'nostek_shop', 'nostek_diag' );
}

add_action( 'wp_authenticate_application_password_errors', 'nostek_core_no_xmlrpc_app_password', 10, 2 );
/**
 * XML-RPC would skip the REST fences above: refuse it for these roles.
 *
 * @param WP_Error $error Errors so far.
 * @param WP_User  $user  User.
 */
function nostek_core_no_xmlrpc_app_password( $error, $user ) {
	if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST && $user instanceof WP_User && array_intersect( (array) $user->roles, nostek_core_api_only_roles() ) ) {
		$error->add( 'nostek_rest_only', 'This account works on the REST API only.' );
	}
}
