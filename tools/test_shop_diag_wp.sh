#!/usr/bin/env bash
# WEB-63 end-to-end check of the shop account (role nostek_shop,
# includes/shop-rights.php) and the read-only diagnostics account (role
# nostek_diag, includes/diagnostics.php), request CL-NOSTEK-NID-20261227-01,
# on a throwaway WordPress (SQLite) with WooCommerce and the nostek theme.
# Not part of CI (downloads WordPress and WooCommerce); run by hand after
# changing shop-rights.php, diagnostics.php or the roles:
#   bash tools/test_shop_diag_wp.sh   -> "RESULT shop-diag-wp PASS n/n"
# Optional: DL_CACHE=<dir> reuses downloaded zips between runs.
# Needs php (pdo_sqlite, gd), curl, unzip. Nothing outside a temp dir is touched.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
cleanup() { rm -rf "$WORK"; }
if [ -n "${KEEP_WORK:-}" ]; then echo "work dir: $WORK"; else trap cleanup EXIT; fi

cd "$WORK"
for u in https://wordpress.org/latest.tar.gz \
	https://downloads.wordpress.org/plugin/sqlite-database-integration.zip \
	https://downloads.wordpress.org/plugin/woocommerce.zip \
	https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar; do
	f="$(basename "$u")"
	if [ -n "${DL_CACHE:-}" ] && [ -s "$DL_CACHE/$f" ]; then cp "$DL_CACHE/$f" .; else curl -fsSL -o "$f" "$u"; fi
done
tar xzf latest.tar.gz
cd wordpress
unzip -q ../sqlite-database-integration.zip -d wp-content/plugins
unzip -q ../woocommerce.zip -d wp-content/plugins
sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$PWD/wp-content/plugins/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	wp-content/plugins/sqlite-database-integration/db.copy > wp-content/db.php
cp wp-config-sample.php wp-config.php
ln -s "$REPO/plugins/nostek-core" wp-content/plugins/nostek-core
ln -s "$REPO/themes/nostek" wp-content/themes/nostek
mkdir -p wp-content/mu-plugins
# Test-only error source: a warning with values that must be masked, on demand.
cat > wp-content/mu-plugins/nk-warn.php <<'PHP'
<?php
add_action( 'init', static function () {
	if ( getenv( 'NK_WARN' ) ) {
		trigger_error( 'key abcdefABCDEF1234567890xyzxyz at /home/someuser/public_html/x.php mail a.b@example.com ip 10.1.2.3', E_USER_WARNING );
	}
	if ( getenv( 'NK_FATAL' ) || isset( $_GET['nk_fatal'] ) ) {
		nk_no_such_function();
	}
}, 99 );
PHP
wp() { php "$WORK/wp-cli.phar" --allow-root --path="$WORK/wordpress" "$@"; }
pw() { head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n'; }   # test-only, never stored
wp core install --url=http://127.0.0.1 --title=T --admin_user=a --admin_password="$(pw)" --admin_email=a@example.com --skip-email >/dev/null
wp rewrite structure '/%postname%/' >/dev/null
wp theme activate nostek >/dev/null
# Nostek Core first, then WooCommerce (wp-cli activates in one request otherwise).
wp plugin activate nostek-core >/dev/null
wp plugin activate woocommerce >/dev/null 2>&1
wp user create shop shop@example.com --role=nostek_shop --user_pass="$(pw)" >/dev/null
wp user create diag diag@example.com --role=nostek_diag --user_pass="$(pw)" >/dev/null
wp user create agt agt@example.com --role=nostek_agent --user_pass="$(pw)" >/dev/null
wp user create ed ed@example.com --role=author --user_pass="$(pw)" >/dev/null
echo "WordPress $(wp core version), WooCommerce $(wp plugin get woocommerce --field=version), Nostek Core $(wp plugin get nostek-core --field=version)"

# REST call as a user (0 = visitor): rest USER METHOD ROUTE [JSON] [FIELD]
# prints the HTTP status, or "status|field" when FIELD (dot path) is given.
cat > "$WORK/rest.php" <<'PHP'
<?php
if ( ! defined( 'REST_REQUEST' ) ) { define( 'REST_REQUEST', true ); }
$route = $args[1];
$query = array();
if ( str_contains( $route, '?' ) ) { list( $route, $qs ) = explode( '?', $route, 2 ); parse_str( $qs, $query ); }
$r = new WP_REST_Request( $args[0], $route );
$r->set_query_params( $query );
if ( isset( $args[2] ) && '' !== $args[2] ) {
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( $args[2] );
	foreach ( json_decode( $args[2], true ) as $k => $v ) { $r->set_param( $k, $v ); }
}
$res = rest_get_server()->dispatch( $r );
$out = (string) $res->get_status();
if ( isset( $args[3] ) ) {
	$d = json_decode( wp_json_encode( $res->get_data() ), true );
	foreach ( explode( '.', $args[3] ) as $k ) { $d = is_array( $d ) && array_key_exists( $k, $d ) ? $d[ $k ] : null; }
	$out .= '|' . ( is_scalar( $d ) || null === $d ? var_export( $d, true ) : wp_json_encode( $d ) );
}
echo $out;
PHP
rest() { local u="$1"; shift; if [ "$u" = 0 ]; then wp eval-file "$WORK/rest.php" "$@"; else wp eval-file "$WORK/rest.php" "$@" --user="$u"; fi; }
val() { rest "$@" | cut -d'|' -f2- | tr -d "'"; }
ok=0; n=0
check() { n=$((n + 1)); if [ "$2" = "$3" ]; then ok=$((ok + 1)); echo "ok   $1"; else echo "FAIL $1: got '$2' want '$3'"; fi; }
audit_last() { wp eval 'echo implode(" ", array_map(fn($r)=>$r["kind"].":".$r["action"].":".$r["user"], array_slice(get_option("nostek_agent_audit", []), -1)));'; }
audit_last_id() { wp eval '$l=get_option("nostek_agent_audit", []); echo end($l)["id"];'; }

php -r '$i=imagecreatetruecolor(40,30);imagepng($i,"'"$WORK"'/produk.png");'
IMG=$(wp media import "$WORK/produk.png" --porcelain)
P0=$(wp wc product create --name="Kabel LAN" --regular_price=50000 --user=a --porcelain)

echo "--- 1. shop account: routes"
check 'shop reads products (200)' "$(rest shop GET /wc/v3/products)" "200"
check 'writer agent still cannot read products (403)' "$(rest agt GET /wc/v3/products)" "403"
for r in /wc/v3/orders /wc/v3/customers /wc/v3/settings /wc/v3/system_status /wc/v3/products/reviews /wc/v3/payment_gateways /wc/v3/webhooks /wc/v3/reports /wc/v3/shipping/zones /wc/v3/taxes /wp/v2/users /wp/v2/plugins /wc/store/v1/cart; do
	check "shop refused $r (403 nostek_shop_route)" "$(rest shop GET "$r" '' code)" "403|'nostek_shop_route'"
done
check 'shop cannot write posts (403)' "$(rest shop POST /wp/v2/posts '{"title":"x"}')" "403"
check 'shop cannot create an order (403)' "$(rest shop POST /wc/v3/orders '{"status":"pending"}')" "403"
check 'shop cannot refund (403)' "$(rest shop POST /wc/v3/orders/1/refunds '{"amount":"1"}')" "403"
check 'shop reads the media library (200)' "$(rest shop GET /wp/v2/media)" "200"
check 'shop reads users/me (200)' "$(rest shop GET /wp/v2/users/me '' slug)" "200|'shop'"

echo "--- 2. products: audit, history, undo"
P=$(val shop POST /wc/v3/products '{"name":"Router Retro","regular_price":"250000","status":"publish"}' id)
check 'shop creates a product' "$(wp post get "$P" --field=post_type)" "product"
check '  audited' "$(audit_last)" "product:create:shop"
check 'update price (200)' "$(rest shop PUT "/wc/v3/products/$P" '{"regular_price":"275000","sale_price":"260000"}' regular_price)" "200|'275000'"
check '  audit has before and after' "$(rest shop GET /nostek/v1/agent-audit '' 0.before.regular_price)|$(val shop GET /nostek/v1/agent-audit '' 0.after.regular_price)" "200|'250000'|275000"
check '  history on the product, full values' "$(rest shop GET "/nostek/v1/shop/history/$P" '' 0.after.sale_price)" "200|'260000'"
U1=$(audit_last_id)
check 'undo the price change (200)' "$(rest shop POST /nostek/v1/shop/undo "{\"audit\":\"$U1\"}" undone)" "200|'$U1'"
check '  price back' "$(wp eval "echo wc_get_product($P)->get_regular_price().'/'.wc_get_product($P)->get_sale_price();")" "250000/"
check '  undo audited' "$(audit_last)" "product:undo:shop"
U2=$(audit_last_id)
check 'undo of the undo (200)' "$(rest shop POST /nostek/v1/shop/undo "{\"audit\":\"$U2\"}")" "200"
check '  price again 275000' "$(wp eval "echo wc_get_product($P)->get_regular_price();")" "275000"
rest shop PUT "/wc/v3/products/$P" '{"stock_status":"outofstock"}' >/dev/null
UA=$(audit_last_id)
rest shop PUT "/wc/v3/products/$P" '{"stock_status":"onbackorder"}' >/dev/null
check 'undo of an older change whose field changed again (409)' "$(rest shop POST /nostek/v1/shop/undo "{\"audit\":\"$UA\"}" code)" "409|'nostek_undo_conflict'"
check 'image by media id (200)' "$(rest shop PUT "/wc/v3/products/$P" "{\"images\":[{\"id\":$IMG}]}" images.0.id)" "200|$IMG"
check 'image by src address refused (400)' "$(rest shop PUT "/wc/v3/products/$P" '{"images":[{"src":"https://example.com/a.jpg"}]}' code)" "400|'nostek_shop_field'"
check 'meta_data refused (400)' "$(rest shop PUT "/wc/v3/products/$P" '{"meta_data":[{"key":"x","value":"y"}]}')" "400"
check 'downloadable files refused (400)' "$(rest shop PUT "/wc/v3/products/$P" '{"downloads":[{"name":"a","file":"https://example.com/a.zip"}]}')" "400"
check 'batch update (200)' "$(rest shop POST /wc/v3/products/batch "{\"update\":[{\"id\":$P,\"name\":\"Router Retro 2\"},{\"id\":$P0,\"regular_price\":\"55000\"}]}")" "200"
check '  both changes audited' "$(wp eval '$l=array_slice(get_option("nostek_agent_audit",[]),-2); echo $l[0]["kind"].":".$l[0]["action"]."+".$l[1]["kind"].":".$l[1]["action"];')" "product:update+product:update"
check 'batch delete refused (403)' "$(rest shop POST /wc/v3/products/batch "{\"delete\":[$P0]}")" "403"
check 'batch with image src refused (400)' "$(rest shop POST /wc/v3/products/batch "{\"update\":[{\"id\":$P0,\"images\":[{\"src\":\"https://example.com/b.jpg\"}]}]}")" "400"
check 'trash a product (200)' "$(rest shop DELETE "/wc/v3/products/$P0")" "200"
check '  in the Trash' "$(wp post get "$P0" --field=post_status)" "trash"
check '  audited' "$(audit_last)" "product:trash:shop"
UT=$(audit_last_id)
check 'permanent delete refused (403)' "$(rest shop DELETE "/wc/v3/products/$P0?force=true")" "403"
check 'undo the trash (200)' "$(rest shop POST /nostek/v1/shop/undo "{\"audit\":\"$UT\"}")" "200"
check '  back to publish' "$(wp post get "$P0" --field=post_status)" "publish"
UC=$(wp eval '$l=get_option("nostek_agent_audit",[]); foreach($l as $r){ if($r["action"]==="create" && $r["kind"]==="product"){ echo $r["id"]; break; } }')
check 'undo of a create = Trash (200)' "$(rest shop POST /nostek/v1/shop/undo "{\"audit\":\"$UC\"}")" "200"
check '  created product in the Trash' "$(wp post get "$P" --field=post_status)" "trash"
check 'wp_delete_post as shop refused' "$(wp eval --user=shop "var_export( (bool) wp_delete_post($P0, true) );")" "false"
check '  product still there' "$(wp post get "$P0" --field=post_type)" "product"

echo "--- 3. variations"
V=$(val shop POST /wc/v3/products '{"name":"Kaos Retro","type":"variable","attributes":[{"name":"Ukuran","options":["M","L"],"variation":true,"visible":true}]}' id)
VI=$(val shop POST "/wc/v3/products/$V/variations" '{"regular_price":"120000","attributes":[{"name":"Ukuran","option":"M"}]}' id)
check 'shop creates a variation' "$(wp post get "$VI" --field=post_type)" "product_variation"
check 'update variation stock (200)' "$(rest shop PUT "/wc/v3/products/$V/variations/$VI" '{"manage_stock":true,"stock_quantity":7}' stock_quantity)" "200|7"
check '  audited under its product' "$(rest shop GET /nostek/v1/agent-audit '' 0.target)" "200|'product:$V/variation:$VI'"
UV=$(audit_last_id)
check 'undo the variation change (200)' "$(rest shop POST /nostek/v1/shop/undo "{\"audit\":\"$UV\"}")" "200"
check '  stock management off again' "$(wp eval "var_export(wc_get_product($VI)->get_manage_stock());")" "false"

echo "--- 4. product terms and attributes"
C=$(val shop POST /wc/v3/products/categories '{"name":"Jaringan"}' id)
check 'shop creates a product category' "$(audit_last)" "product_term:create:shop"
check 'rename it (200)' "$(rest shop PUT "/wc/v3/products/categories/$C" '{"name":"Jaringan Rumah"}' name)" "200|'Jaringan Rumah'"
check '  audited with before' "$(rest shop GET /nostek/v1/agent-audit '' 0.before.name)" "200|'Jaringan'"
UR=$(audit_last_id)
check 'undo the rename (200)' "$(rest shop POST /nostek/v1/shop/undo "{\"audit\":\"$UR\"}")" "200"
check '  name back' "$(wp term get product_cat "$C" --field=name)" "Jaringan"
check 'delete a category refused (403)' "$(rest shop DELETE "/wc/v3/products/categories/$C?force=true")" "403"
check 'shop creates a product tag (201)' "$(rest shop POST /wc/v3/products/tags '{"name":"Retro"}')" "201"
A=$(val shop POST /wc/v3/products/attributes '{"name":"Warna"}' id)
check 'shop creates an attribute' "$(audit_last)" "attribute:create:shop"
check 'attribute term (201)' "$(rest shop POST "/wc/v3/products/attributes/$A/terms" '{"name":"Merah"}')" "201"
check 'delete an attribute refused (403)' "$(rest shop DELETE "/wc/v3/products/attributes/$A?force=true")" "403"
check '  attribute still there' "$(wp eval "echo wc_get_attribute($A) ? 'yes' : 'no';")" "yes"

echo "--- 5. coupons"
EXP=$(date -u -d '+30 days' +%Y-%m-%dT00:00:00)
check 'percent above 100 refused (400)' "$(rest shop POST /wc/v3/coupons "{\"code\":\"big\",\"discount_type\":\"percent\",\"amount\":\"150\",\"date_expires\":\"$EXP\"}")" "400"
check 'coupon without expiry refused (400)' "$(rest shop POST /wc/v3/coupons '{"code":"noexp","discount_type":"percent","amount":"10"}' code)" "400|'nostek_coupon_expiry'"
check 'negative amount refused (400)' "$(rest shop POST /wc/v3/coupons "{\"code\":\"neg\",\"discount_type\":\"fixed_cart\",\"amount\":\"-5\",\"date_expires\":\"$EXP\"}")" "400"
check 'email restrictions refused (400)' "$(rest shop POST /wc/v3/coupons "{\"code\":\"mail\",\"amount\":\"5\",\"date_expires\":\"$EXP\",\"email_restrictions\":[\"x@example.com\"]}")" "400"
K=$(val shop POST /wc/v3/coupons "{\"code\":\"retro10\",\"discount_type\":\"percent\",\"amount\":\"10\",\"date_expires\":\"$EXP\"}" id)
check 'small coupon with expiry created' "$(wp post get "$K" --field=post_type)" "shop_coupon"
check '  audited' "$(audit_last)" "coupon:create:shop"
check 'removing the expiry refused (400)' "$(rest shop PUT "/wc/v3/coupons/$K" '{"date_expires":""}' code)" "400|'nostek_coupon_expiry'"
check 'coupon 100 percent allowed (200)' "$(rest shop PUT "/wc/v3/coupons/$K" '{"amount":"100"}')" "200"
check 'trash a coupon (200)' "$(rest shop DELETE "/wc/v3/coupons/$K")" "200"
check 'permanent coupon delete refused (403)' "$(rest shop DELETE "/wc/v3/coupons/$K?force=true")" "403"

echo "--- 6. daily cap"
wp eval '$l=get_option("nostek_agent_audit",[]); $t=wp_date("Y-m-d H:i:s",null,new DateTimeZone("Asia/Jakarta"))." WIB"; for($i=0;$i<100;$i++){ $l[]=["id"=>"seed$i","kind"=>"product","action"=>"update","target"=>"product:".(900000+$i),"before"=>null,"after"=>null,"user"=>"shop","time"=>$t]; } update_option("nostek_agent_audit",$l,false);'
check 'cap reached: a product changed earlier today stays editable (200)' "$(rest shop PUT "/wc/v3/products/$V" '{"name":"Kaos Retro 2"}' name)" "200|'Kaos Retro 2'"
P2=$(wp wc product create --name="Baru" --regular_price=1000 --user=a --porcelain)
check '  a product not yet changed today: 429' "$(rest shop PUT "/wc/v3/products/$P2" '{"name":"Baru 2"}' code)" "429|'nostek_shop_limit'"
check '  a new product: 429' "$(rest shop POST /wc/v3/products '{"name":"Lagi"}')" "429"
check '  other accounts are not capped (admin 200)' "$(rest a PUT "/wc/v3/products/$P2" '{"name":"Baru 3"}')" "200"

echo "--- 7. diagnostics account"
check 'status (200)' "$(rest diag GET /nostek/v1/diag/status '' woocommerce)" "200|'$(wp plugin get woocommerce --field=version)'"
check '  theme version' "$(val diag GET /nostek/v1/diag/status '' theme.version)" "$(wp theme get nostek --field=version)"
check '  WooCommerce system status: active plugins listed' "$(rest diag GET /nostek/v1/diag/status '' system_status.active_plugins.0.plugin | grep -c 'woocommerce\|nostek-core' | tr -d ' ')" "1"
check '  template overrides field present' "$(rest diag GET /nostek/v1/diag/status '' system_status.theme | grep -c '"overrides"' | tr -d ' ')" "1"
check '  no server path in the answer' "$(rest diag GET /nostek/v1/diag/status '' system_status | grep -c "$WORK" | tr -d ' ')" "0"
check 'plugins (200, WooCommerce active with its version)' "$(wp eval --user=diag '$r=rest_get_server()->dispatch(new WP_REST_Request("GET","/nostek/v1/diag/plugins")); foreach($r->get_data()["plugins"] as $p){ if("woocommerce/woocommerce.php"===$p["plugin"]){ echo $r->get_status()."|".$p["version"]."|".var_export($p["active"],true); } }')" "200|$(wp plugin get woocommerce --field=version)|true"
SH=$(val diag GET /nostek/v1/diag/site-health '' tests)
check 'site health (tests listed)' "$(echo "$SH" | grep -o '"status":"\(good\|recommended\|critical\)"' | wc -l | awk '{print ($1>=5)?"many":"few"}')" "many"
check '  php version test in it' "$(echo "$SH" | grep -c '"test":"php_version"' | tr -d ' ')" "1"
NK_WARN=1 wp eval 'echo 1;' >/dev/null 2>&1 || true
check 'PHP warning captured' "$(rest diag GET '/nostek/v1/errors?source=php&level=warning' '' 0.file)" "200|'wp-content/mu-plugins/nk-warn.php'"
MSG=$(val diag GET '/nostek/v1/errors?source=php&level=warning' '' 0.message)
check '  message masked (token, path, email, ip)' "$(echo "$MSG" | grep -c '<token>.*<path>.*<email>.*<ip>' | tr -d ' ')" "1"
check '  no secret value left' "$(echo "$MSG" | grep -c 'abcdefABCDEF\|someuser\|example.com\|10.1.2.3' | tr -d ' ')" "0"
check '  time in WIB' "$(val diag GET '/nostek/v1/errors?source=php&level=warning' '' 0.time | grep -c ' WIB$' | tr -d ' ')" "1"
check 'since in the future = none' "$(rest diag GET "/nostek/v1/errors?since=$(( $(date +%s) + 3600 ))" '' 0)" "200|NULL"
# Fatal errors through a real web request (wp-cli has its own fatal handler).
PORT=$((20000 + RANDOM % 20000))
wp option update home "http://127.0.0.1:$PORT" >/dev/null
wp option update siteurl "http://127.0.0.1:$PORT" >/dev/null
php -S "127.0.0.1:$PORT" >/dev/null 2>&1 &
SRV=$!
sleep 1
curl -s -o /dev/null "http://127.0.0.1:$PORT/?nk_fatal=1" || true
check 'fatal error captured' "$(rest diag GET '/nostek/v1/errors?level=fatal' '' 0.message | grep -c 'nk_no_such_function' | tr -d ' ')" "1"
check 'JS error from a theme file kept (visitor, 202)' "$(rest 0 POST /nostek/v1/errors/js '{"message":"TypeError: x is null","source":"http://127.0.0.1/wp-content/themes/nostek/assets/js/menu.js?ver=1","line":12}' kept)" "202|true"
check '  listed' "$(rest diag GET '/nostek/v1/errors?source=js' '' 0.file)" "200|'wp-content/themes/nostek/assets/js/menu.js'"
check 'JS error from another site dropped' "$(rest 0 POST /nostek/v1/errors/js '{"message":"x","source":"https://evil.example/wp-content/a.js","line":1}' kept)" "202|false"
wp transient set nostek_js_errors_hour 30 3600 >/dev/null
check 'JS reports capped per hour' "$(rest 0 POST /nostek/v1/errors/js '{"message":"y","source":"http://127.0.0.1/wp-content/themes/nostek/a.js","line":2}' kept)" "202|false"
check 'visitor cannot read errors (401)' "$(rest 0 GET /nostek/v1/errors)" "401"
check 'writer agent cannot read diagnostics (403)' "$(rest agt GET /nostek/v1/diag/status)" "403"
check 'shop cannot read diagnostics (403)' "$(rest shop GET /nostek/v1/diag/status)" "403"
for r in /wc/v3/products /wp/v2/posts /wc/v3/system_status /wp/v2/plugins; do
	check "diag refused $r (403 nostek_diag_route)" "$(rest diag GET "$r" '' code)" "403|'nostek_diag_route'"
done
check 'diag cannot write (POST 403)' "$(rest diag POST /wp/v2/posts '{"title":"x"}')" "403"
check 'diag reads the audit (200)' "$(rest diag GET /nostek/v1/agent-audit)" "200"
check 'author cannot read the audit (403)' "$(rest ed GET /nostek/v1/agent-audit)" "403"
check 'front page carries the error reporter' "$(curl -s "http://127.0.0.1:$PORT/" | grep -c 'nostek/v1/errors/js' | tr -d ' ')" "1"
kill "$SRV" 2>/dev/null || true

echo "--- 8. Application Passwords: REST only"
cat > "$WORK/ap.php" <<'PHP'
<?php
$u = get_user_by( 'login', $args[0] );
add_filter( 'wp_is_application_passwords_available', '__return_true' );
add_filter( 'wp_mail', static fn( $a ) => array_merge( $a, array( 'to' => '' ) ) );
list( $pass ) = WP_Application_Passwords::create_new_application_password( $u->ID, array( 'name' => 't' ) );
add_filter( 'application_password_is_api_request', '__return_true' );
add_filter( 'wp_is_application_passwords_available', '__return_true' );
if ( 'xmlrpc' === $args[1] ) { define( 'XMLRPC_REQUEST', true ); }
$r = wp_authenticate_application_password( null, $args[0], $pass );
echo $r instanceof WP_User ? 'user' : ( is_wp_error( $r ) ? $r->get_error_code() : 'none' );
PHP
check 'shop App Password works on REST' "$(wp eval-file "$WORK/ap.php" shop rest)" "user"
check 'shop App Password refused on XML-RPC' "$(wp eval-file "$WORK/ap.php" shop xmlrpc)" "nostek_rest_only"
check 'diag App Password refused on XML-RPC' "$(wp eval-file "$WORK/ap.php" diag xmlrpc)" "nostek_rest_only"
check 'writer App Password unchanged on XML-RPC' "$(wp eval-file "$WORK/ap.php" agt xmlrpc)" "user"

if [ "$ok" = "$n" ]; then echo "RESULT shop-diag-wp PASS $ok/$n"; else echo "RESULT shop-diag-wp FAIL $ok/$n"; exit 1; fi
