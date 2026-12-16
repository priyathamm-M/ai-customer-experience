"""
1.3.0 copy of tests/v11/answers-browser.py: the default reply wording changed in 1.3.0.
1.1 structured answers in the real widget. Usage: python3 answers-browser.py <chromium|firefox|webkit>
Site: http://127.0.0.1:8082 with the hosting fixtures indexed.
"""
import os, re, sys, json, subprocess
from playwright.sync_api import sync_playwright

ENGINE = sys.argv[1] if len(sys.argv) > 1 else "chromium"
BASE = "http://127.0.0.1:8082"
OUT = f"/home/claude/shots/v11/{ENGINE}"
os.makedirs(OUT, exist_ok=True)
S = "#aicxa-chat-root"
passed = failed = 0
errors = []

def check(cond, label):
    global passed, failed
    print(("  PASS " if cond else "  FAIL ") + label)
    if cond: passed += 1
    else: failed += 1

def php(code):
    full = "$_SERVER['HTTP_HOST']='127.0.0.1:8082'; $_SERVER['REQUEST_URI']='/'; require '/home/claude/sites/wpm2/wp-load.php'; " + code
    return subprocess.run(["php", "-r", full], capture_output=True, text=True).stdout.strip()

php("$s=get_option('aicxa_settings'); foreach(json_decode('" + json.dumps(dict(enabled=True, widget_visibility="everyone", position="bottom-right", show_on_desktop=True, show_on_mobile=True, demo_notice=True, contact_form_enabled=True, kb_answers=True, related_pages_search=False, predefined_replies="", related_words="")) + "',true) as $k=>$v){$s[$k]=$v;} update_option('aicxa_settings',$s); global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_%aicxa\\\\_rl\\\\_%'\");")

def shadow(page, js):
    return page.evaluate("(() => { const s = document.querySelector('#aicxa-chat-root').shadowRoot; " + js + " })()")

def launch(p):
    kw = {"args": ["--no-sandbox"], "executable_path": "/usr/bin/google-chrome"} if ENGINE == "chromium" else {}
    return getattr(p, ENGINE).launch(**kw)

def open_chat(page):
    page.goto(BASE + "/")
    page.wait_for_selector(S + " .launcher", state="visible", timeout=15000)
    page.locator(S + " .launcher").click()
    page.wait_for_selector(S + " textarea.input", state="visible")
    page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('textarea.input') && !document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.send').disabled", timeout=15000)

def ask(page, text):
    n = page.locator(S + " .message--bot").count()
    page.fill(S + " textarea.input", text)
    page.keyboard.press("Enter")
    page.wait_for_function("n => document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot').length > n", arg=n, timeout=20000)
    page.wait_for_timeout(350)
    return page.locator(S + " .message--bot").last

for mobile in (False, True):
    with sync_playwright() as p:
        browser = launch(p)
        label = "mobile" if mobile else "desktop"
        print(f"--- {ENGINE} {browser.version}: {label}")
        ctx = browser.new_context(**({"viewport": {"width": 390, "height": 844}, "is_mobile": ENGINE != "firefox", "has_touch": True} if mobile else {"viewport": {"width": 1366, "height": 850}}))
        page = ctx.new_page()
        page.on("pageerror", lambda e: errors.append(f"{label}: {e}"))
        page.on("response", lambda r: errors.append(f"{label}: 404 {r.url}") if r.status == 404 and "favicon" not in r.url else None)
        page.on("console", lambda m: errors.append(f"{label}: {m.text} {m.location.get('url', '')}") if m.type == "error" and "favicon" not in (m.text + str(m.location.get("url", ""))).lower() else None)
        open_chat(page)

        last = ask(page, "Can you explain the servers more in detail instead of showing the pages?")
        h2 = last.locator(".rt-h2")
        check(h2.count() >= 1 and h2.first.inner_text() == "Dedicated Servers", "long answer: section headings rendered (not '## ' text)")
        check(last.locator(".rt-h3").count() >= 2 and last.locator(".rt-ul li").count() >= 4 and last.locator(".rt-p").count() >= 2, "sub-headings, list items and paragraphs rendered")
        check("##" not in last.inner_text() and "\n- " not in last.locator(".bubble").inner_text(), "no formatting markers visible")
        check(last.locator(".rt-h2").first.get_attribute("role") == "heading" and last.locator(".rt-h2").first.get_attribute("aria-level") == "3", "headings exposed to screen readers (role=heading, aria-level)")
        links = last.locator(".links a")
        check(links.count() >= 1 and all(links.nth(i).get_attribute("href").startswith("http://127.0.0.1:8082/") for i in range(links.count())), "source links are clickable links to pages on the site")
        check(last.locator(".links__title").inner_text() == "Sources on this website", "links labelled as sources")
        check("Automated reply" in last.inner_text(), "still labelled 'Automated reply'")
        top = shadow(page, "const log = s.querySelector('.messages'); const row = [...s.querySelectorAll('.message--bot')].pop(); return Math.round(row.getBoundingClientRect().top - log.getBoundingClientRect().top);")
        tall = shadow(page, "const log = s.querySelector('.messages'); const row = [...s.querySelectorAll('.message--bot')].pop(); return row.offsetHeight > log.clientHeight;")
        check((not tall) or (-4 <= top <= 40), f"a long reply is shown from its start (offset {top}px, taller than the log: {tall})")
        over = shadow(page, "return [...s.querySelectorAll('.message--bot .bubble')].some(b => b.scrollWidth > b.clientWidth + 1) || s.querySelector('.messages').scrollWidth > s.querySelector('.messages').clientWidth + 1;")
        check(not over, "no horizontal overflow")
        page.screenshot(path=f"{OUT}/{label}-long.png")

        last = ask(page, "What about the technical side?")
        check("technical details" in last.inner_text() and last.locator(".rt-ul li").count() >= 4, "follow-up question answered in the same conversation")
        last = ask(page, "Do you sell pizza?")
        check(last.locator(".rt-h2").count() == 0 and "couldn't find an approved answer" in last.inner_text() and page.locator(S + " .chip").count() >= 1, "fallback: plain text and the contact button (1.3 default wording)")

        # Malicious text in a reply is never interpreted (simulated server response).
        evil = {"conversation": "", "show_contact": False, "messages": [
            {"id": 1, "sender": "visitor", "type": "text", "text": "x", "time": "", "links": []},
            {"id": 2, "sender": "bot", "type": "text", "time": "", "sources": True,
             "text": "Intro <img src=x onerror=\"window.__aicxa_xss=1\">\n\n## <script>window.__aicxa_xss=2</script>Title\n- <b>item</b>\n- [link](javascript:alert(1))",
             "links": [{"title": "bad", "url": "javascript:window.__aicxa_xss=3"}, {"title": "ok", "url": "https://example.com/page"}]}]}
        state = shadow(page, "return 1;")
        route = re.compile(r".*chat(/|%2F)message.*")
        page.route(route, lambda r: r.fulfill(status=200, content_type="application/json", body=json.dumps(evil)))
        last = ask(page, "trigger")
        page.wait_for_timeout(300)
        xss = page.evaluate("window.__aicxa_xss || 0")
        els = shadow(page, "const b = [...s.querySelectorAll('.message--bot')].pop(); return b.querySelectorAll('img,script,b').length;")
        hrefs = [last.locator(".links a").nth(i).get_attribute("href") for i in range(last.locator(".links a").count())]
        check(xss == 0 and els == 0, "HTML in a reply is shown as text, never run (no img/script/b elements created)")
        check("<script>" in last.inner_text() and "<img" in last.inner_text(), "the text is still readable")
        check(hrefs == ["https://example.com/page"], "javascript: links dropped; only http(s) links kept")
        page.unroute(route)

        # History: reopening the page shows earlier structured replies again.
        page.reload()
        page.wait_for_selector(S + " .launcher", state="attached")
        page.wait_for_timeout(1200)
        if not page.locator(S + " .panel").is_visible():  # The widget may reopen itself if it was open.
            page.locator(S + " .launcher").click()
        page.wait_for_selector(S + " .panel", state="visible")
        page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot .rt-h2').length >= 1", timeout=15000)
        check(page.locator(S + " .message--bot .rt-h2").count() >= 1 and page.locator(S + " .message--bot .rt-ul li").count() >= 4, "history: earlier structured replies are rendered again after reload")

        # Keyboard: Tab reaches the source links inside the log.
        page.wait_for_timeout(800)
        page.locator(S + " .message--bot .links a").first.focus()
        focused = shadow(page, "return s.activeElement && (s.activeElement.tagName + ' ' + s.activeElement.className);")
        check(focused.startswith('A'), f"source links can take keyboard focus ({focused})")
        page.screenshot(path=f"{OUT}/{label}-history.png")
        ctx.close()
        browser.close()

check(not errors, "no JavaScript errors" + ("" if not errors else ": " + "; ".join(errors[:3])))
print(f"\nRESULT: {passed} passed, {failed} failed")
sys.exit(1 if failed else 0)
