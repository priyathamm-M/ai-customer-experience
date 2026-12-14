"""Two client sites in subdirectories of one host (plain permalinks, classic + block theme, different table prefixes)."""
import json, subprocess, sys
from playwright.sync_api import sync_playwright
ENGINE = sys.argv[1] if len(sys.argv) > 1 else "chromium"
passed = failed = 0
def check(c, l):
    global passed, failed
    print(("  PASS " if c else "  FAIL ") + l); passed += c; failed += (not c)
def php(site, code):
    full = "$_SERVER['HTTP_HOST']='localhost:8095'; $_SERVER['REQUEST_URI']='/'; require '/home/claude/sites/subroot/" + site + "/wp-load.php'; " + code
    return subprocess.run(["php", "-r", full], capture_output=True, text=True).stdout.strip()
S = "#aicxa-chat-root"
errors = []
with sync_playwright() as p:
    kw = {"args": ["--no-sandbox"], "executable_path": "/usr/bin/google-chrome"} if ENGINE == "chromium" else {}
    b = getattr(p, ENGINE).launch(**kw)
    ctx = b.new_context(viewport={"width": 1280, "height": 800})
    page = ctx.new_page()
    page.on("pageerror", lambda e: errors.append(str(e)))
    page.on("response", lambda r: errors.append(f"{r.status} {r.url}") if r.status >= 400 and "favicon" not in r.url else None)
    reqs = []
    page.on("request", lambda r: reqs.append(r.url) if "rest_route" in r.url else None)
    seen = {}
    for site, question, expect in (("client", "When does the office open?", "8am on weekdays"), ("client2", "Do you repair flat tyres?", "repairs flat tyres")):
        page.goto(f"http://localhost:8095/{site}/", wait_until="networkidle")
        page.wait_for_selector(S + " .launcher", state="visible")
        theme = page.evaluate("document.body.className")
        page.locator(S + " .launcher").click()
        page.wait_for_selector(S + " .message--bot")
        page.fill(S + " textarea.input", question)
        page.keyboard.press("Enter")
        page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot').length >= 2")
        reply = page.locator(S + " .message--bot").last.inner_text()
        check(expect in reply, f"/{site}/ ({'classic theme' if 'twentytwentyone' in theme else 'block theme'}): widget answers from this site's own content")
        check(any(f"/{site}/index.php?rest_route=" in r for r in reqs), f"/{site}/: plain-permalink REST URLs inside the subdirectory are used")
        keys = page.evaluate("Object.keys(localStorage).filter(k => k.startsWith('aicxa_'))")
        seen[site] = {k: json.loads(page.evaluate(f"localStorage.getItem('{k}')")) for k in keys}
        page.screenshot(path=f"/home/claude/shots/v1/multiclient-{site}-{ENGINE}.png")
        page.locator(S + " .launcher").click()
    k1, k2 = set(seen["client"]), set(seen["client2"])
    check(len(k1 | k2) == 2, f"each site keeps its own browser storage key on the same host ({sorted(k1 | k2)})")
    key1 = list(k1)[0]
    key2 = [k for k in k2 if k != key1][0]
    other, v_client = seen["client"][key1], seen["client2"][key2]
    check(other["visitor"] != v_client["visitor"] and seen["client2"][key1] == other, "the two sites issued different visitors; visiting client2 did not touch client's identity")
    # Using client's credentials against client2 must fail.
    r = page.request.post("http://localhost:8095/client2/index.php?rest_route=/aicxa/v1/chat/message", data={"visitor": other["visitor"], "token": other["token"], "message": "cross-site"})
    check(r.status == 401, f"a visitor token from one site is rejected by another site ({r.status})")
    c1 = php("client", "global $wpdb; echo $wpdb->get_var(\"SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_messages WHERE message_content LIKE '%tyres%'\");")
    c2 = php("client2", "global $wpdb; echo $wpdb->get_var(\"SELECT COUNT(*) FROM {$wpdb->prefix}aicxa_messages WHERE message_content LIKE '%office%'\");")
    check(c1 == "0" and c2 == "0", "messages are stored only in the site where they were written (cx_ and wp_ tables)")
    check(errors == [], f"no JavaScript errors and no failed requests apart from the host favicon ({errors[:2]})")
    b.close()
print(f"MULTICLIENT {ENGINE.upper()} {'PASS' if not failed else 'FAILED'} ({passed} passed, {failed} failed)")
