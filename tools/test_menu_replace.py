#!/usr/bin/env python3
"""setup_site.py "replaces_items": an untouched menu gets the new links, a menu
replaced earlier or edited by hand only gets its "add_if_missing" links, an
up-to-date menu is skipped. Runs with a
fake WordPress REST client; no network."""
import contextlib
import io
import json
import pathlib
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "tools"))
import setup_site  # noqa: E402

spec = json.loads((ROOT / "site/pages.json").read_text(encoding="utf-8"))
menu = next(m for m in spec["menus"] if m["slug"] == "footer-nostek-dev")
one = {"menus": [menu]}
old = setup_site.menu_content([{"label": u.strip("/").split("/")[-1], "url": u} for u in menu["replaces_items"]])


class FakeWP:
    def __init__(self, content):
        self.content, self.posts = content, []

    def call(self, method, path, params=None, body=None):
        if method == "GET":
            return [] if self.content is None else [{"id": 7, "status": "publish", "content": {"raw": self.content}}]
        self.posts.append((path, body))
        return {"id": 8, "slug": body.get("slug", "")}


ok = n = 0


def run(content, apply):
    wp, out = FakeWP(content), io.StringIO()
    with contextlib.redirect_stdout(out):
        changes = setup_site.ensure_menus(wp, one, apply)
    return wp, out.getvalue(), changes


def check(label, cond, detail=""):
    global ok, n
    n += 1
    ok += bool(cond)
    print(("ok   " if cond else "FAIL ") + label + ("" if cond else f": {detail}"))


setup_site.load_spec(ROOT / "site/pages.json")  # spec validation incl. replaces_items
wp, out, c = run(old, False)
check("dry run plans the replace", "PLAN replace links of menu 'footer-nostek-dev'" in out and c == 1 and not wp.posts, out)
wp, out, c = run(old, True)
new = wp.posts[0][1]["content"] if wp.posts else ""
check("apply replaces the links", "PASS replace links" in out and wp.posts and wp.posts[0][0] == "navigation/7", out)
check("new links = spec items", [json.loads(a)["url"] for a in setup_site.LINK_RE.findall(new)] == [i["url"] for i in menu["items"]], new)
wp, out, c = run(new, True)
check("second run skips (up to date)", "links up to date" in out and c == 0 and not wp.posts, out)
four = setup_site.menu_content([i for i in menu["items"] if not i.get("add_if_missing")])
wp, out, c = run(four, True)
check("menu replaced by WEB-58 (4 links) gets Custom Development added",
      "PASS add to menu 'footer-nostek-dev' id=7: Custom Development" in out and c == 1 and wp.posts, out)
edited = old.replace("/nostek-dev/console/", "https://example.org/")
wp, out, c = run(edited, True)
kept = wp.posts[0][1]["content"] if wp.posts else ""
check("hand-edited menu: links kept, only Custom Development added",
      "https://example.org/" in kept and "/custom-development/" in kept and "replace" not in out, out)
wp, out, c = run(None, True)
check("missing menu is created", "PASS create menu 'footer-nostek-dev'" in out and wp.posts[0][0] == "navigation", out)
print(f"RESULT menu-replace {'PASS' if ok == n else 'FAIL'} {ok}/{n}")
sys.exit(0 if ok == n else 1)
