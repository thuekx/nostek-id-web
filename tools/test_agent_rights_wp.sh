#!/usr/bin/env bash
# WEB-57 end-to-end check of the agent rights (Nostek Core
# includes/agent-rights.php, request CL-NOSTEK-20261206-01) and the video
# rules (CL-NOSTEK-20261129-01) on a throwaway WordPress (SQLite) with the
# nostek theme. Not part of CI (downloads WordPress); run by hand after
# changing agent-rights.php, trash-guard.php or the header / footer menus:
#   bash tools/test_agent_rights_wp.sh   -> "RESULT agent-rights-wp PASS n/n"
# Needs php (pdo_sqlite, gd), curl, unzip. Nothing outside a temp dir is touched.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
cleanup() { rm -rf "$WORK"; }
trap cleanup EXIT

cd "$WORK"
for u in https://wordpress.org/latest.tar.gz \
	https://downloads.wordpress.org/plugin/sqlite-database-integration.zip \
	https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar; do
	curl -fsSL -o "$(basename "$u")" "$u"
done
tar xzf latest.tar.gz
cd wordpress
unzip -q ../sqlite-database-integration.zip -d wp-content/plugins
sed "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$PWD/wp-content/plugins/sqlite-database-integration#; s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	wp-content/plugins/sqlite-database-integration/db.copy > wp-content/db.php
cp wp-config-sample.php wp-config.php
ln -s "$REPO/plugins/nostek-core" wp-content/plugins/nostek-core
ln -s "$REPO/themes/nostek" wp-content/themes/nostek
wp() { php "$WORK/wp-cli.phar" --allow-root --path="$WORK/wordpress" "$@"; }
pw() { head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n'; }   # test-only, never stored
wp core install --url=http://127.0.0.1 --title=T --admin_user=a --admin_password="$(pw)" --admin_email=a@example.com --skip-email >/dev/null
wp rewrite structure '/%postname%/' >/dev/null
wp theme activate nostek >/dev/null
wp plugin activate nostek-core >/dev/null
wp user create pub pub@example.com --role=nostek_publisher --user_pass="$(pw)" >/dev/null
wp user create agt agt@example.com --role=nostek_agent --user_pass="$(pw)" >/dev/null
wp user create agt2 agt2@example.com --role=nostek_agent --user_pass="$(pw)" >/dev/null
wp user create ed ed@example.com --role=author --user_pass="$(pw)" >/dev/null
echo "WordPress $(wp core version), Nostek Core $(wp plugin get nostek-core --field=version)"

# REST call as a user, internally: rest USER METHOD ROUTE [JSON] [FIELD]
# prints the HTTP status, or "status|field" when FIELD (dot path) is given.
cat > "$WORK/rest.php" <<'PHP'
<?php
if ( ! defined( 'REST_REQUEST' ) ) { define( 'REST_REQUEST', true ); }
$r = new WP_REST_Request( $args[0], $args[1] );
if ( isset( $args[2] ) && '' !== $args[2] ) {
	$r->set_header( 'content-type', 'application/json' );
	$r->set_body( $args[2] );
	foreach ( json_decode( $args[2], true ) as $k => $v ) { $r->set_param( $k, $v ); }
}
$res  = rest_get_server()->dispatch( $r );
$out  = (string) $res->get_status();
if ( isset( $args[3] ) ) {
	$d = json_decode( wp_json_encode( $res->get_data() ), true );
	if ( is_array( $d ) && isset( $d['data'] ) && ! isset( $d['data']['status'] ) ) {}
	foreach ( explode( '.', $args[3] ) as $k ) { $d = is_array( $d ) && array_key_exists( $k, $d ) ? $d[ $k ] : null; }
	$out .= '|' . ( is_scalar( $d ) || null === $d ? var_export( $d, true ) : wp_json_encode( $d ) );
}
echo $out;
PHP
rest() { local u="$1"; shift; wp eval-file "$WORK/rest.php" "$@" --user="$u"; }
ok=0; n=0
check() { n=$((n + 1)); if [ "$2" = "$3" ]; then ok=$((ok + 1)); echo "ok   $1"; else echo "FAIL $1: got '$2' want '$3'"; fi; }
audit_last() { wp eval 'echo implode(" ", array_map(fn($r)=>$r["kind"].":".$r["action"].":".$r["user"], array_slice(get_option("nostek_agent_audit", []), -1)));'; }

wp term create post_tag "Jaringan Rumah" --slug=jaringan-rumah >/dev/null

echo "--- 1. terms"
check 'core /wp/v2/tags stays closed for agents (403)' "$(rest agt POST /wp/v2/tags '{"name":"Baru"}')" "403"
check 'agent creates a tag (201)' "$(rest agt POST /nostek/v1/terms '{"taxonomy":"post_tag","name":"Wi-Fi 7"}' slug)" "201|'wi-fi-7'"
check '  audited' "$(audit_last)" "term:create:agt"
check 'same name in other case/punctuation refused (409, existing slug)' "$(rest agt POST /nostek/v1/terms '{"taxonomy":"post_tag","name":"wifi 7"}' data.term.slug)" "409|'wi-fi-7'"
check 'existing tag made by a person refused (409)' "$(rest agt POST /nostek/v1/terms '{"taxonomy":"post_tag","name":"Jaringan rumah"}')" "409"
check 'agent creates a Topic (201)' "$(rest agt POST /nostek/v1/terms '{"taxonomy":"topic","name":"Homelab"}')" "201"
check 'unknown taxonomy refused (400)' "$(rest agt POST /nostek/v1/terms '{"taxonomy":"product_cat","name":"X"}')" "400"
for t in A B C; do rest agt POST /nostek/v1/terms "{\"taxonomy\":\"post_tag\",\"name\":\"Tag $t\"}" >/dev/null; done
check 'sixth new term in one day refused (429)' "$(rest agt POST /nostek/v1/terms '{"taxonomy":"post_tag","name":"Tag D"}')" "429"
check '  another account still may (201)' "$(rest agt2 POST /nostek/v1/terms '{"taxonomy":"category","name":"Opini"}')" "201"
TID=$(wp term get post_tag wi-fi-7 --by=slug --field=term_id)
check 'other agent cannot remove it (403)' "$(rest agt2 DELETE "/nostek/v1/terms/$TID")" "403"
P=$(wp post create --post_title=x --post_status=publish --porcelain); wp post term add "$P" post_tag wi-fi-7 >/dev/null
check 'creator cannot remove it while a post uses it (409)' "$(rest agt DELETE "/nostek/v1/terms/$TID")" "409"
wp post term remove "$P" post_tag wi-fi-7 >/dev/null
check 'creator removes it when unused (200)' "$(rest agt DELETE "/nostek/v1/terms/$TID")" "200"
PTID=$(wp term get post_tag jaringan-rumah --by=slug --field=term_id)
check 'nobody removes a person-made tag here (403)' "$(rest agt DELETE "/nostek/v1/terms/$PTID")" "403"
check 'author role has no access (403)' "$(rest ed POST /nostek/v1/terms '{"taxonomy":"post_tag","name":"Zz"}')" "403"

echo "--- 2. menus"
check 'header menu is editable, from the theme' "$(rest agt GET /nostek/v1/menu/header '' source)" "200|'theme'"
check 'footer menus are editable' "$(rest agt GET /nostek/v1/menu/footer-support '' slug)" "200|'footer-support'"
check 'unknown menu (404)' "$(rest agt GET /nostek/v1/menu/nope)" "404"
render() { wp eval 'echo do_blocks(get_block_template(get_stylesheet()."//'"$1"'", "wp_template_part")->content);' | grep -o '<a [^>]*href="[^"]*"[^>]*>[^<]*<span class="wp-block-navigation-item__label">[^<]*' | sed 's/ class="[^"]*"//g; s/ aria-[a-z]*="[^"]*"//g' | sort; }
BEFORE="$(render header)"
TABS_BEFORE="$(wp eval 'echo do_blocks(get_block_template(get_stylesheet()."//header", "wp_template_part")->content);' | { grep -o 'nk-tabs' || true; } | wc -l | tr -d ' ')"
# Round trip: PUT the items GET returns; the header must render the same links.
cat > "$WORK/hdr.php" <<'PHP'
<?php wp_set_current_user( get_user_by( 'login', 'agt' )->ID );
$r = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/nostek/v1/menu/header' ) );
echo wp_json_encode( array( 'items' => $r->get_data()['items'] ) );
PHP
wp eval-file "$WORK/hdr.php" > "$WORK/hdr.json"
check 'PUT header with the same items (200, snapshot made)' "$(rest agt PUT /nostek/v1/menu/header "$(cat "$WORK/hdr.json")" source)" "200|'menu'"
AFTER="$(render header)"
check '  header renders the same links from the Navigation menu' "$([ -n "$BEFORE" ] && [ "$BEFORE" = "$AFTER" ] && echo same || echo "differs ($(echo "$BEFORE" | wc -l) vs $(echo "$AFTER" | wc -l))")" "same"
check "  mega menu classes kept (nk-tabs: $TABS_BEFORE before)" "$(wp eval 'echo do_blocks(get_block_template(get_stylesheet()."//header", "wp_template_part")->content);' | { grep -o 'nk-tabs' || true; } | wc -l | tr -d ' ')" "$TABS_BEFORE"
check "  header JSON keeps the submenu class" "$(grep -o '"class":"nk-tabs"' "$WORK/hdr.json" | head -1)" '"class":"nk-tabs"' 
check 'rename + reorder footer-support (200)' "$(rest agt PUT /nostek/v1/menu/footer-support '{"items":[{"label":"Bantuan","url":"/support/request/"},{"label":"Help Center","url":"/support/"}]}' items.0.label)" "200|'Bantuan'"
check '  footer shows the new first item' "$(render footer | grep -c 'Bantuan' | tr -d ' ')" "1"
check '  audited' "$(audit_last)" "menu:update:agt"
check 'javascript: url refused (400)' "$(rest agt PUT /nostek/v1/menu/footer-support '{"items":[{"label":"x","url":"javascript:alert(1)"}]}')" "400"
check 'empty menu refused (400)' "$(rest agt PUT /nostek/v1/menu/footer-support '{"items":[]}')" "400"
SNAP=$(rest agt GET /nostek/v1/menu/footer-support/snapshots '' 0.id | cut -d'|' -f2 | tr -d "'")
check 'restore the snapshot before the rename (200)' "$(rest pub POST /nostek/v1/menu/footer-support/restore "{\"snapshot\":\"$SNAP\"}" items.0.label)" "200|'Help Center'"
check '  footer back to Help Center first' "$(render footer | grep -c 'Bantuan' | tr -d ' ')" "0"
check '  the restore itself left a snapshot (undo of undo)' "$(rest agt GET /nostek/v1/menu/footer-support/snapshots '' 0.why)" "200|'restore'"

echo "--- 3. redirects"
check 'add /lama/ -> /baru/ (201)' "$(rest agt POST /nostek/v1/redirects '{"from":"/lama","to":"/baru/"}' from)" "201|'/lama/'"
RID=$(rest agt GET /nostek/v1/redirects '' 0.id | cut -d'|' -f2 | tr -d "'")
check 'other host refused (400)' "$(rest agt POST /nostek/v1/redirects '{"from":"/x/","to":"https://evil.example/"}')" "400"
check 'protocol-relative target refused (400)' "$(rest agt POST /nostek/v1/redirects '{"from":"/x/","to":"//evil.example/"}')" "400"
check 'same site full URL accepted (201)' "$(rest agt POST /nostek/v1/redirects '{"from":"http://127.0.0.1/y/","to":"/baru-y/"}' from)" "201|'/y/'"
check 'loop refused (400)' "$(rest agt POST /nostek/v1/redirects '{"from":"/z/","to":"/z"}')" "400"
check 'chain: target is redirected (409)' "$(rest agt POST /nostek/v1/redirects '{"from":"/z/","to":"/lama/"}')" "409"
check 'chain: source is a target (409)' "$(rest agt POST /nostek/v1/redirects '{"from":"/baru/","to":"/z/"}')" "409"
check 'wp-admin refused (400)' "$(rest agt POST /nostek/v1/redirects '{"from":"/wp-admin/","to":"/z/"}')" "400"
check 'duplicate source (409)' "$(rest agt POST /nostek/v1/redirects '{"from":"/lama/","to":"/lain/"}')" "409"
wp post create --post_type=page --post_name=hidup --post_title=Hidup --post_status=publish >/dev/null
rest agt POST /nostek/v1/redirects '{"from":"/hidup/","to":"/baru/"}' >/dev/null
php -S 127.0.0.1:8099 >/dev/null 2>&1 & SRV=$!; trap 'kill $SRV 2>/dev/null; cleanup' EXIT; sleep 1
wp option update home http://127.0.0.1:8099 >/dev/null; wp option update siteurl http://127.0.0.1:8099 >/dev/null
hdr() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "http://127.0.0.1:8099$1"; }
check 'GET /lama/ = 301 to /baru/' "$(hdr /lama/)" "301 http://127.0.0.1:8099/baru/"
check 'GET /lama (no slash) = 301 to /baru/' "$(hdr /lama)" "301 http://127.0.0.1:8099/baru/"
check 'a redirect never hides a live page (/hidup/ = 200)' "$(hdr /hidup/)" "200 "
check 'delete redirect (200)' "$(rest agt DELETE "/nostek/v1/redirects/$RID")" "200"
check '  /lama/ = 404 again' "$(hdr /lama/ | cut -d' ' -f1)" "404"
check '  audited' "$(audit_last)" "redirect:delete:agt"
check 'author role has no access (403)' "$(rest ed GET /nostek/v1/redirects)" "403"

echo "--- 4. media"
php -r '$i=imagecreatetruecolor(40,30);imagepng($i,"'"$WORK"'/salah.png");imagepng($i,"'"$WORK"'/dipakai.png");'
M1=$(wp media import "$WORK/salah.png" --user=agt --porcelain)
M2=$(wp media import "$WORK/dipakai.png" --user=agt --porcelain)
M3=$(wp media import "$WORK/salah.png" --title=admin-file --porcelain)
wp post create --post_status=publish --post_title=pakai --post_content="<!-- wp:image {\"id\":$M2} --><figure class=\"wp-block-image\"><img src=\"$(wp eval "echo wp_get_attachment_url($M2);")\" class=\"wp-image-$M2\"/></figure><!-- /wp:image -->" >/dev/null
check 'agent cannot delete media (403, no Trash for media)' "$(rest agt DELETE "/wp/v2/media/$M1" '{"force":true}')" "403"
check '  file still there' "$(wp post get "$M1" --field=post_type)" "attachment"
check 'hide unused media (200)' "$(rest agt POST "/nostek/v1/media/$M1/hide" '' hidden)" "200|true"
cat > "$WORK/list.php" <<PHP
<?php wp_set_current_user( get_user_by( 'login', 'agt' )->ID ); \$r = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/media' ) ); echo in_array( $M1, wp_list_pluck( \$r->get_data(), 'id' ) ) ? 'listed' : 'not-listed';
PHP
check '  gone from the agent media list' "$(wp eval-file "$WORK/list.php")" "not-listed"
check '  file URL still answers (media server untouched)' "$(curl -s -o /dev/null -w '%{http_code}' "$(wp eval "echo wp_get_attachment_url($M1);")")" "200"
check '  in /media/hidden' "$(rest agt GET /nostek/v1/media/hidden '' 0.id)" "200|$M1"
check 'hide media used in a live post refused (409 with the post)' "$(rest agt POST "/nostek/v1/media/$M2/hide" '' data.used_in.0.title)" "409|'pakai'"
check 'hide media a person uploaded refused (403)' "$(rest agt POST "/nostek/v1/media/$M3/hide")" "403"
check 'unhide (200)' "$(rest pub POST "/nostek/v1/media/$M1/unhide" '' hidden)" "200|false"
check '  audited' "$(audit_last)" "media:unhide:pub"

echo "--- 5. video rules"
MEDIA='https://media.nostek.id/nostek/2026/12/klip.mp4'
POSTER='https://media.nostek.id/nostek/2026/12/klip.webp'
vid() { printf '<!-- wp:video --><figure class="wp-block-video"><video controls %s src="%s"></video></figure><!-- /wp:video -->' "$1" "$2"; }
body() { php -r 'echo json_encode(["title"=>"v","status"=>"pending","content"=>$argv[1]]);' "$1"; }
check 'video on the media server with a poster (201)' "$(rest agt POST /wp/v2/posts "$(body "$(vid "poster=\"$POSTER\"" "$MEDIA")")")" "201"
check 'video without poster refused (400)' "$(rest agt POST /wp/v2/posts "$(body "$(vid '' "$MEDIA")")")" "400"
check 'video from another host refused (400)' "$(rest agt POST /wp/v2/pages "$(body "$(vid "poster=\"$POSTER\"" 'https://cdn.example.com/a.mp4')")")" "400"
check 'poster from another host refused (400)' "$(rest agt POST /wp/v2/posts "$(body "$(vid 'poster="https://i.example.com/p.jpg"' "$MEDIA")")")" "400"
check 'admin is not limited (201)' "$(rest a POST /wp/v2/posts "$(body "$(vid '' 'https://cdn.example.com/a.mp4')")")" "201"
check 'mp4 and webm are allowed upload types' "$(wp eval --user=agt '$m=get_allowed_mime_types(); echo (in_array("video/mp4",$m)&&in_array("video/webm",$m))?"yes":"no";')" "yes"

echo "--- audit route"
check 'agent-audit lists the latest first' "$(rest agt GET /nostek/v1/agent-audit '' 0.action)" "200|'unhide'"
check 'author role has no access (403)' "$(rest ed GET /nostek/v1/agent-audit)" "403"

if [ "$ok" = "$n" ]; then echo "RESULT agent-rights-wp PASS $ok/$n"; else echo "RESULT agent-rights-wp FAIL $ok/$n"; exit 1; fi
