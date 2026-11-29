#!/usr/bin/env bash
# WEB-53 check of the page layout choice (side panels vs landing) with the nostek
# theme + Nostek Core on a throwaway WordPress (SQLite, PHP built-in server).
# Not part of CI (downloads ~30 MB); run by hand after changing
# nostek_page_layout_hierarchy(), page*.html templates or customTemplates:
#   bash tools/test_page_layout_wp.sh   -> "RESULT page-layout-wp PASS n/n"
# THEME_DIR=<dir> tests another copy of the theme.
# Needs php (pdo_sqlite, curl, zip), curl, unzip.
set -euo pipefail

REPO="$(cd "$(dirname "$0")/.." && pwd)"
THEME_DIR="${THEME_DIR:-$REPO/themes/nostek}"
WORK="$(mktemp -d)"
PORT="${PORT:-8097}"
H="http://127.0.0.1:${PORT}"
SRV=""
cleanup() { [ -n "$SRV" ] && kill "$SRV" 2>/dev/null; rm -rf "$WORK"; }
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
ln -s "$THEME_DIR" wp-content/themes/nostek
ln -s "$REPO/plugins/nostek-core" wp-content/plugins/nostek-core
wp() { php "$WORK/wp-cli.phar" --allow-root --path="$WORK/wordpress" "$@"; }
# Test-only admin password, generated here and never stored.
wp core install --url="$H" --title=T --admin_user=a --admin_password="$(head -c 12 /dev/urandom | od -An -tx1 | tr -d ' \n')" --admin_email=a@example.com --skip-email >/dev/null
wp option update home "$H" >/dev/null
wp option update siteurl "$H" >/dev/null
wp rewrite structure '/%postname%/' >/dev/null
wp theme activate nostek >/dev/null
wp plugin activate nostek-core >/dev/null
echo "WordPress $(wp core version), theme $(wp theme get nostek --field=version)"

TORN='<!-- wp:group {"align":"full","className":"is-style-torn","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-torn"><!-- wp:heading {"className":"is-style-divider"} -->
<h2 class="wp-block-heading is-style-divider">Portofolio</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->'
PARA='<!-- wp:heading -->
<h2 class="wp-block-heading">Yang kami kerjakan</h2>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Isi halaman layanan.</p>
<!-- /wp:paragraph -->'
GAL='<!-- wp:gallery {"linkTo":"none","className":"is-style-polaroid"} -->
<figure class="wp-block-gallery has-nested-images columns-default is-cropped is-style-polaroid"></figure>
<!-- /wp:gallery -->
<!-- wp:group {"className":"is-style-card-frame","layout":{"type":"constrained"}} -->
<div class="wp-block-group is-style-card-frame"><!-- wp:paragraph --><p>Kartu</p><!-- /wp:paragraph --></div>
<!-- /wp:group -->'
mk() { wp post create --post_type=page --post_status=publish --post_title="$1" --post_name="$1" --post_content="$2" --porcelain; }
P_PLAIN=$(mk plain "$PARA")
P_GAL=$(mk gallery-card "$PARA $GAL")
P_TORN=$(mk torn "$PARA $TORN")
P_FORCED=$(mk torn-rails "$PARA $TORN")
# Same call an agent makes: POST /wp/v2/pages/<id> {"template":"page-rails"}.
REST=$(wp eval "wp_set_current_user(1); \$r=new WP_REST_Request('POST','/wp/v2/pages/$P_FORCED'); \$r->set_body_params(['template'=>'page-rails']); \$s=rest_do_request(\$r); echo \$s->get_status().' '.(\$s->get_data()['template']??'');")
SLIDER='<!-- wp:nostek/slider {"align":"full"} -->
<div class="wp-block-nostek-slider alignfull"></div>
<!-- /wp:nostek/slider -->'
COVER='<!-- wp:cover {"align":"full","dimRatio":100,"overlayColor":"ink"} -->
<div class="wp-block-cover alignfull"><span aria-hidden="true" class="wp-block-cover__background has-ink-background-color has-background-dim-100 has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Banner</p><!-- /wp:paragraph --></div></div>
<!-- /wp:cover -->'
MARK='<!-- wp:heading {"className":"nk-page-rails"} -->
<h2 class="wp-block-heading nk-page-rails">Yang kami kerjakan</h2>
<!-- /wp:heading -->'
P_SLIDE=$(mk slider-torn "$SLIDER $PARA $TORN")
P_COVER=$(mk full-cover "$PARA $COVER")
P_MARK=$(mk marker-cover "$MARK $COVER")
P_LAND=$(mk forced-landing "$PARA")
wp post meta update "$P_LAND" _wp_page_template page-landing >/dev/null
php -S "127.0.0.1:${PORT}" >/dev/null 2>&1 &
SRV=$!
sleep 1

ok=0; n=0
check() { n=$((n + 1)); if [ "$2" = "$3" ]; then ok=$((ok + 1)); echo "ok   $1"; else echo "FAIL $1: got '$2' want '$3'"; fi; }
layout() {
	local h; h=$(curl -s "$H/$1/")
	if grep -q 'nk-rail--left' <<<"$h"; then echo rails; elif grep -q 'nk-landing' <<<"$h"; then echo landing; else echo unknown; fi
}
check 'page with headings and text: side panels' "$(layout plain)" rails
check 'page with polaroid gallery + card frame: side panels' "$(layout gallery-card)" rails
check 'page with a full-width torn band: side panels (torn band never makes landing)' "$(layout torn)" rails
check 'page with slider + torn band: landing (automatic)' "$(layout slider-torn)" landing
check 'page with a full-width cover: landing (automatic)' "$(layout full-cover)" landing
check 'full-width cover + class nk-page-rails: side panels' "$(layout marker-cover)" rails
check 'REST template page-rails accepted' "$REST" "200 page-rails"
check 'torn band + template page-rails: side panels' "$(layout torn-rails)" rails
check 'template page-landing without full-width block: landing' "$(layout forced-landing)" landing
echo "RESULT page-layout-wp $([ "$ok" = "$n" ] && echo PASS || echo FAIL) $ok/$n"
[ "$ok" = "$n" ]
