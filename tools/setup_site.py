#!/usr/bin/env python3
"""Create the site's terms, base pages and reading settings over the REST API.

Reads site/pages.json. Journal categories, Topics, tags, WooCommerce product
categories that already exist (same slug) and pages that already exist are
left as they are, so editors' changes
are never overwritten. The one exception: a page whose spec lists earlier
placeholder texts under "replaces" gets the new content when its current
content is still exactly one of those placeholders (nobody has edited it),
or still holds old theme demo markup named under "replaces_markers" (e.g.
WPBakery "[vc_row" shortcodes left from the VintWood demo, or WordPress's
own draft Privacy Policy). A replaced page is also published.
A page or term with "parent" is created under that parent (listed earlier in
the file), so /sell/faq/ and /support/faq/ cannot be mixed up. Product
categories are skipped with a WARN when WooCommerce is not active. Then sets
Settings > Reading: a static front page and the Journal as the posts page, and
the WooCommerce store settings listed under "shop_settings" (Rupiah, Indonesian
number format) through wc/v3; those are skipped with a WARN without WooCommerce.
Footer menus listed under "menus" are created as Navigation menus
(Appearance > Editor > Navigation) when no menu with that slug exists. An
existing menu keeps its items, order and labels; the only change made to it is
adding a link marked "add_if_missing": true whose URL is not in the menu yet
(placed after the link listed before it in the spec, else at the end), so new
pages such as the Cookie Policy reach menus created earlier. A menu with
"replaces_items" (the link URLs it was first created with) gets its links
replaced by the spec's items only while its links are still exactly those URLs
in that order; a menu edited since then is left alone with a WARN.
Standard library only.

Credentials come from the environment, never from argv. The user must be an
Administrator (reading settings need manage_options):
  NOSTEK_WP_URL           e.g. https://staging.nostek.id
  NOSTEK_WP_USER          WordPress username
  NOSTEK_WP_APP_PASSWORD  Application Password of that user

Usage:
  setup_site.py                 # dry run: show what would change
  setup_site.py --apply         # create missing terms and pages, set reading settings
"""
import argparse
import json
import os
import pathlib
import re
import sys

sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
from publish_article import WP, Fail  # noqa: E402

SPEC = pathlib.Path(__file__).resolve().parent.parent / "site" / "pages.json"

# spec key -> (REST base, label in output)
TERMS = {
    "categories": ("categories", "category"),
    "topics": ("topic", "topic"),
    "tags": ("tags", "tag"),
    "product_categories": ("product_cat", "product category"),
}


def load_spec(path):
    try:
        spec = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as e:
        raise Fail(f"cannot read {path}: {e}")
    slugs = [p["slug"] for p in spec["pages"]]
    dupes = sorted({s for s in slugs if slugs.count(s) > 1})
    if dupes:
        # Parents are looked up by slug, so a slug may appear only once.
        raise Fail(f"page slugs must be unique in the file: {dupes}")
    for i, p in enumerate(spec["pages"]):
        if p.get("parent") and p["parent"] not in slugs[:i]:
            raise Fail(f"page '{p['slug']}': parent '{p['parent']}' must be listed before it")
    for key in ("front_page", "posts_page"):
        if spec.get(key) not in slugs:
            raise Fail(f"'{key}' must name one of the pages: {slugs}")
    for m in spec.get("menus", []):
        if not (m.get("slug") and m.get("title") and m.get("items")):
            raise Fail(f"every menu needs a slug, a title and items: {m.get('slug')}")
        if not all(i.get("label") and i.get("url") for i in m["items"]):
            raise Fail(f"menu '{m['slug']}': every item needs a label and a url")
        old = m.get("replaces_items")
        if old is not None and not (isinstance(old, list) and old and all(isinstance(u, str) and u for u in old)):
            raise Fail(f"menu '{m['slug']}': replaces_items must be a list of link URLs")
    for key in TERMS:
        for t in spec.get(key, []):
            if not all(t.get(f) for f in ("slug", "name")):
                raise Fail(f"every entry in '{key}' needs a slug and a name: {t}")
    return spec


def ensure_terms(wp, spec, apply):
    changes = 0
    for key, (rest_base, label) in TERMS.items():
        terms = spec.get(key, [])
        if not terms:
            continue
        if key == "product_categories":
            try:
                wp.call("GET", rest_base, {"per_page": 1, "_fields": "id"})
            except Fail as e:
                print(f"WARN {label}: skipped, WooCommerce taxonomy not reachable ({e})")
                continue
        ids = {}
        for t in terms:
            found = wp.call("GET", rest_base, {"slug": t["slug"], "_fields": "id,description"})
            if found:
                tid = found[0]["id"]
                ids[t["slug"]] = tid
                # Only an empty description is filled in; one edited in wp-admin is kept.
                if t.get("description") and not found[0].get("description"):
                    changes += 1
                    if not apply:
                        print(f"PLAN describe {label} '{t['slug']}' (id={tid})")
                        continue
                    wp.call("POST", f"{rest_base}/{tid}", body={"description": t["description"]})
                    print(f"PASS describe {label} '{t['slug']}' id={tid}")
                    continue
                print(f"SKIP {label} '{t['slug']}' exists (id={tid})")
                continue
            changes += 1
            if not apply:
                print(f"PLAN create {label} '{t['slug']}'" + (f" under '{t['parent']}'" if t.get("parent") else ""))
                continue
            body = {"slug": t["slug"], "name": t["name"], "description": t.get("description", "")}
            if t.get("parent"):
                if t["parent"] not in ids:
                    raise Fail(f"{label} '{t['slug']}': parent '{t['parent']}' not found")
                body["parent"] = ids[t["parent"]]
            res = wp.call("POST", rest_base, body=body)
            if res["slug"] != t["slug"]:
                raise Fail(f"{label} '{t['slug']}' was created as '{res['slug']}'")
            ids[t["slug"]] = res["id"]
            print(f"PASS create {label} '{t['slug']}' id={res['id']}")
    return changes


def menu_content(items):
    links = []
    for i in items:
        attrs = {"label": i["label"], "url": i["url"], "kind": "custom", "isTopLevelLink": True}
        links.append(f"<!-- wp:navigation-link {json.dumps(attrs, ensure_ascii=False)} /-->")
    return "\n".join(links)


LINK_RE = re.compile(r'<!-- wp:navigation-(?:link|submenu) (\{.*?\}) /?-->')


def add_missing_links(content, items):
    """Return (new content, added labels) with every "add_if_missing" item whose
    URL is not in the menu yet; nothing else in the menu is touched."""
    added = []
    for n, item in enumerate(items):
        if not item.get("add_if_missing"):
            continue
        urls = {json.loads(a).get("url") for a in LINK_RE.findall(content)}
        if item["url"] in urls:
            continue
        block = menu_content([item])
        at = None
        for prev in reversed(items[:n]):
            for mt in LINK_RE.finditer(content):
                if json.loads(mt.group(1)).get("url") == prev["url"]:
                    at = mt.end()
                    break
            if at is not None:
                break
        content = content.rstrip("\n") + "\n" + block if at is None else content[:at] + "\n" + block + content[at:]
        added.append(item["label"])
    return content, added


def ensure_menus(wp, spec, apply):
    changes = 0
    for m in spec.get("menus", []):
        found = wp.call("GET", "navigation", {
            "slug": m["slug"], "status": "publish,draft", "context": "edit", "_fields": "id,status,content"})
        if found:
            # Edited in the Site Editor: only links marked add_if_missing are added.
            mid = found[0]["id"]
            raw = found[0]["content"]["raw"]
            if m.get("replaces_items"):
                urls = [json.loads(a).get("url") for a in LINK_RE.findall(raw)]
                want = [i["url"] for i in m["items"]]
                if urls == want:
                    print(f"SKIP menu '{m['slug']}' exists (id={mid}, {found[0]['status']}), links up to date")
                    continue
                if urls != m["replaces_items"]:
                    print(f"WARN menu '{m['slug']}' id={mid} was edited by hand; links not replaced, "
                          f"edit them in Appearance > Editor > Navigation: {', '.join(want)}")
                    continue
                changes += 1
                if not apply:
                    print(f"PLAN replace links of menu '{m['slug']}' id={mid}: {', '.join(i['label'] for i in m['items'])}")
                    continue
                wp.call("POST", f"navigation/{mid}", body={"content": menu_content(m["items"])})
                print(f"PASS replace links of menu '{m['slug']}' id={mid}: {', '.join(i['label'] for i in m['items'])}")
                continue
            content, added = add_missing_links(raw, m["items"])
            if not added:
                print(f"SKIP menu '{m['slug']}' exists (id={mid}, {found[0]['status']})")
                continue
            changes += 1
            if not apply:
                print(f"PLAN add to menu '{m['slug']}' id={mid}: {', '.join(added)}")
                continue
            wp.call("POST", f"navigation/{mid}", body={"content": content})
            print(f"PASS add to menu '{m['slug']}' id={mid}: {', '.join(added)}")
            continue
        changes += 1
        if not apply:
            print(f"PLAN create menu '{m['slug']}' ({len(m['items'])} links)")
            continue
        body = {"slug": m["slug"], "title": m["title"], "status": "publish", "content": menu_content(m["items"])}
        res = wp.call("POST", "navigation", body=body)
        if res["slug"] != m["slug"]:
            raise Fail(f"menu '{m['slug']}' was created as '{res['slug']}' (slug taken, e.g. by a menu in Trash)")
        print(f"PASS create menu '{m['slug']}' id={res['id']}")
    return changes


def ensure_shop_settings(wp, spec, apply):
    want = spec.get("shop_settings", {})
    if not want:
        return 0
    site = wp.base.split("/wp-json/")[0]
    wc = WP(site, "", "")
    wc.base, wc.auth = site + "/wp-json/wc/v3/", wp.auth
    try:
        have = {s["id"]: s.get("value") for s in wc.call("GET", "settings/general")}
    except Fail as e:
        print(f"WARN shop settings: skipped, WooCommerce REST not reachable ({e})")
        return 0
    diff = {k: v for k, v in want.items() if have.get(k) != v}
    if not diff:
        print("SKIP shop settings already set")
        return 0
    if not apply:
        print(f"PLAN shop settings {json.dumps(diff)}")
        return 1
    body = {"update": [{"id": k, "value": v} for k, v in diff.items()]}
    res = wc.call("POST", "settings/general/batch", body=body)
    bad = [u for u in res.get("update", []) if "error" in u]
    if bad:
        raise Fail(f"shop settings not saved: {json.dumps(bad)}")
    print(f"PASS shop settings {json.dumps(diff)}")
    return 1


def refresh_page(wp, page, current, apply):
    """Swap an untouched placeholder page for its new content. True when it changes."""
    pid = current["id"]
    raw = (current.get("content") or {}).get("raw", "").strip()
    if raw == page["content"].strip():
        print(f"SKIP page '{page['slug']}' up to date (id={pid})")
        if current["status"] != "publish":
            print(f"WARN page '{page['slug']}' is {current['status']}, not public: publish it in wp-admin")
        return False
    demo = any(m in raw for m in page.get("replaces_markers", []))
    if not demo and raw not in [r.strip() for r in page.get("replaces", [])]:
        print(f"SKIP page '{page['slug']}' exists (id={pid}, {current['status']})")
        if current["status"] != "publish":
            print(f"WARN page '{page['slug']}' is {current['status']}, not public: publish it in wp-admin")
        return False
    if not apply:
        print(f"PLAN update page '{page['slug']}' id={pid} ({'old default' if demo else 'placeholder'} -> new content)")
        return True
    wp.call("POST", f"pages/{pid}", body={"content": page["content"], "status": "publish"})
    print(f"PASS update page '{page['slug']}' id={pid} ({'old default' if demo else 'placeholder'} -> new content)")
    return True


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--apply", action="store_true", help="write to WordPress (default: dry run)")
    ap.add_argument("--spec", default=str(SPEC), help="pages file (default: site/pages.json)")
    args = ap.parse_args()

    try:
        env = {k: os.environ.get(k, "") for k in ("NOSTEK_WP_URL", "NOSTEK_WP_USER", "NOSTEK_WP_APP_PASSWORD")}
        missing = [k for k, v in env.items() if not v]
        if missing:
            raise Fail("missing environment variables: " + ", ".join(missing))

        spec = load_spec(pathlib.Path(args.spec))
        wp = WP(env["NOSTEK_WP_URL"], env["NOSTEK_WP_USER"], env["NOSTEK_WP_APP_PASSWORD"])
        # Fails early with HTTP 401/403 when the user is not an Administrator.
        settings = wp.call("GET", "settings", {"_fields": "show_on_front,page_on_front,page_for_posts"})

        changes = ensure_terms(wp, spec, args.apply)
        ids = {}
        for page in spec["pages"]:
            parent = page.get("parent")
            if parent and parent not in ids:
                # Parent is only planned (dry run): the child is new too.
                changes += 1
                print(f"PLAN create page '{parent}/{page['slug']}'")
                continue
            query = {
                "slug": page["slug"], "status": "publish,draft,pending,private,future",
                "context": "edit", "_fields": "id,status,content",
            }
            # parent=0 for top-level pages, so /nostek-dev/ is never matched
            # by a child page with the same slug elsewhere in the tree.
            query["parent"] = ids[parent] if parent else 0
            found = wp.call("GET", "pages", query)
            if found:
                ids[page["slug"]] = found[0]["id"]
                if refresh_page(wp, page, found[0], args.apply):
                    changes += 1
                continue
            changes += 1
            if not args.apply:
                print(f"PLAN create page '{page['slug']}'")
                continue
            body = {"slug": page["slug"], "title": page["title"], "content": page["content"], "status": "publish"}
            if parent:
                body["parent"] = ids[parent]
            res = wp.call("POST", "pages", body=body)
            if res["slug"] != page["slug"]:
                raise Fail(f"page '{page['slug']}' was created as '{res['slug']}' (slug taken, e.g. by a page in Trash)")
            ids[page["slug"]] = res["id"]
            print(f"PASS create page '{page['slug']}' id={res['id']}")

        want = {"show_on_front": "page"}
        for key, slug in (("page_on_front", spec["front_page"]), ("page_for_posts", spec["posts_page"])):
            if slug in ids:
                want[key] = ids[slug]
        diff = {k: v for k, v in want.items() if settings.get(k) != v}
        if not args.apply and len(want) < 3:
            diff.update({k: "(new page)" for k in ("page_on_front", "page_for_posts") if k not in want})
        if not diff:
            print("SKIP reading settings already set")
        elif not args.apply:
            changes += 1
            print(f"PLAN reading settings {json.dumps(diff)}")
        else:
            changes += 1
            wp.call("POST", "settings", body=diff)
            print(f"PASS reading settings {json.dumps(diff)}")

        changes += ensure_menus(wp, spec, args.apply)
        changes += ensure_shop_settings(wp, spec, args.apply)

        mode = "PASS" if args.apply else "DRY RUN ok:"
        print(f"{mode} {changes} change(s) on {env['NOSTEK_WP_URL']}")
        return 0
    except Fail as e:
        print(f"FAIL {e}", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
