"""
Frontend chat widget, real browser. Usage: python3 widget-browser.py <chromium|firefox|webkit>
Site: fixture site with WooCommerce + Elementor at http://127.0.0.1:8082 (scanned).
"""
import os, sys, re, json, subprocess, time, urllib.request
from playwright.sync_api import sync_playwright

ENGINE = sys.argv[1] if len(sys.argv) > 1 else "chromium"
BASE = "http://127.0.0.1:8082"
OUT = f"/home/claude/shots/v1/{ENGINE}"
os.makedirs(OUT, exist_ok=True)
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

def settings(**kw):
    php("$s=get_option('aicxa_settings'); foreach(json_decode('" + json.dumps(kw) + "',true) as $k=>$v){$s[$k]=$v;} update_option('aicxa_settings',$s);")

DEFAULTS = dict(enabled=True, widget_visibility="everyone", position="bottom-right", show_on_desktop=True, show_on_mobile=True,
                demo_notice=True, contact_form_enabled=True, contact_require_consent=True, contact_phone="optional",
                voice_enabled=False, voice_display="in_chat", kb_answers=True, related_pages_search=False, lead_notification=False)
settings(**DEFAULTS)

S = "#aicxa-chat-root"  # Playwright CSS selectors pierce the open shadow root.

def shadow(page, js):
    return page.evaluate("(() => { const r = document.querySelector('#aicxa-chat-root'); const s = r && r.shadowRoot; " + js + " })()")

def launch(p):
    kw = {"args": ["--no-sandbox"], "executable_path": "/usr/bin/google-chrome"} if ENGINE == "chromium" else {}
    return getattr(p, ENGINE).launch(**kw)

def new_page(browser, mobile=False, init=None):
    ctx = browser.new_context(**({"viewport": {"width": 390, "height": 844}, "is_mobile": ENGINE != "firefox", "has_touch": True} if mobile else {"viewport": {"width": 1366, "height": 850}}))
    if init:
        ctx.add_init_script(init)
    page = ctx.new_page()
    page.on("console", lambda m: errors.append(f"{page.url} :: {m.text}") if m.type == "error" and "favicon" not in m.text.lower() else None)
    page.on("pageerror", lambda e: errors.append(f"{page.url} :: {e}"))
    return ctx, page

def wait_ready(page):
    page.wait_for_selector(S + " .launcher", state="visible", timeout=15000)

def bot_count(page):
    return shadow(page, "return s.querySelectorAll('.message--bot').length;")

with sync_playwright() as p:
    browser = launch(p)
    print(f"--- {ENGINE} {browser.version}: desktop")
    chat_requests = []
    ctx, page = new_page(browser)
    page.on("request", lambda r: chat_requests.append(r.url) if "/aicxa/v1/chat/" in r.url or "aicxa%2Fv1%2Fchat" in r.url else None)
    page.goto(BASE + "/", wait_until="networkidle")
    wait_ready(page)
    check(page.locator("#aicxa-chat-root").count() == 1, "home page: one widget mount point")
    lb = page.locator(S + " .launcher").bounding_box()
    check(lb and abs(lb["x"] + lb["width"] - 1366) < 40 and abs(lb["y"] + lb["height"] - 850) < 40 and lb["width"] == 60, f"launcher visible at bottom right, 60px ({lb})")
    check(page.locator(S + " .launcher").get_attribute("aria-expanded") == "false" and "Open chat" in (page.locator(S + " .launcher").get_attribute("aria-label") or ""), "launcher is a labelled button (aria-expanded=false)")
    top = shadow(page, "const b=s.querySelector('.launcher').getBoundingClientRect(); const e=s.elementFromPoint(b.x+30,b.y+30); return e && e.closest('.launcher') ? 'launcher' : (e ? e.tagName : 'none');")
    check(top == "launcher", "launcher is on top of page content (z-index)")
    check(chat_requests == [], "no chat request is made before the visitor opens the chat")
    page.screenshot(path=f"{OUT}/1-home-closed.png")

    # Keyboard: focus, Enter opens, focus moves to the input, Escape closes and returns focus.
    page.locator(S + " .launcher").focus()
    page.keyboard.press("Enter")
    page.wait_for_selector(S + " .panel", state="visible")
    page.wait_for_selector(S + " .message--bot")
    page.wait_for_timeout(300)
    check(page.locator(S + " .launcher").get_attribute("aria-expanded") == "true", "Enter on the launcher opens the chat (aria-expanded=true)")
    check(shadow(page, "return s.activeElement && s.activeElement.classList.contains('input');"), "focus moves to the message field")
    check(len(chat_requests) == 1 and "session" in chat_requests[0], "opening the chat makes one session request")
    check(page.locator(S + " .notice").is_visible() and "not from a person or AI" in page.locator(S + " .notice").inner_text(), "automated-replies notice shown")
    check("How can we help" in page.locator(S + " .message--bot .bubble").first.inner_text(), "welcome message shown")
    check(page.locator(S + " .header__title").inner_text() == "Assistant", "assistant name in the header")
    page.keyboard.press("Escape")
    page.wait_for_selector(S + " .panel", state="hidden")
    check(shadow(page, "return s.activeElement && s.activeElement.classList.contains('launcher');"), "Escape closes the chat and returns focus to the launcher")
    page.keyboard.press("Space")
    page.wait_for_selector(S + " .panel", state="visible")
    check(True, "Space on the launcher opens the chat")

    # Messages.
    page.fill(S + " textarea.input", "Do you work weekends?")
    page.keyboard.press("Enter")
    page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot').length >= 2")
    last = page.locator(S + " .message--bot").last
    check("Saturday and Sunday" in last.inner_text() and "Automated reply" in last.inner_text(), "visitor message sent; reply from website content labelled 'Automated reply'")
    check(last.locator("a").count() == 1 and "elementor-services-page" in last.locator("a").first.get_attribute("href"), "reply links to the source page")
    check(page.locator(S + " .message--visitor").count() == 1 and page.locator(S + " textarea.input").input_value() == "", "visitor bubble shown; input cleared")
    # Shift+Enter adds a line, does not send.
    page.fill(S + " textarea.input", "line one")
    page.keyboard.press("Shift+Enter")
    page.keyboard.type("line two")
    check("\n" in page.locator(S + " textarea.input").input_value() and page.locator(S + " .message--visitor").count() == 1, "Shift+Enter inserts a new line instead of sending")
    page.fill(S + " textarea.input", "")

    # Loading state, error state and retry.
    held = []
    page.route(re.compile(r".*chat(/|%2F)message.*"), lambda route: held.append(route))
    page.fill(S + " textarea.input", "Is parking available?")
    page.keyboard.press("Enter")
    page.wait_for_timeout(400)
    check(len(held) == 1 and page.locator(S + " .typing").count() == 1 and page.locator(S + " .send").is_disabled(), "loading state: typing indicator shown, send disabled while waiting")
    held[0].continue_()
    page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.typing').length === 0", timeout=10000)
    page.unroute(re.compile(r".*chat(/|%2F)message.*"))
    page.route(re.compile(r".*chat(/|%2F)message.*"), lambda r: r.fulfill(status=500, content_type="application/json", body='{"code":"x","message":"Server error"}'))
    page.fill(S + " textarea.input", "This one fails")
    page.keyboard.press("Enter")
    page.wait_for_selector(S + " .error", state="visible")
    check(page.locator(S + " .message--visitor.is-failed").count() == 1 and "Not sent" in page.locator(S + " .message--visitor.is-failed").inner_text(), "error state: message marked 'Not sent'")
    check(page.locator(S + " .error button").inner_text() == "Try again", "error banner with a 'Try again' button")
    page.screenshot(path=f"{OUT}/2-error.png")
    page.unroute(re.compile(r".*chat(/|%2F)message.*"))
    page.locator(S + " .error button").click()
    page.wait_for_function("[...document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--visitor')].some(m => m.innerText.includes('This one fails') && !m.classList.contains('is-failed'))", timeout=10000)
    check(page.locator(S + " .message--visitor.is-failed").count() == 0 and page.locator(S + " .error").is_hidden(), "retry sends the message; error cleared")

    # Contact form.
    page.fill(S + " textarea.input", "Can someone call me back?")
    page.keyboard.press("Enter")
    page.wait_for_selector(S + " .chip")
    page.locator(S + " .chip").click()
    page.wait_for_selector(S + " form.contact")
    check(shadow(page, "return s.activeElement && s.activeElement.id === 'aicxa-f-name';"), "contact form opens with focus on the name field")
    check(page.locator(S + " #aicxa-f-phone").count() == 1 and page.locator(S + " #aicxa-f-consent").count() == 1, "phone (optional) and consent fields present")
    page.locator(S + " form.contact button[type=submit]").click()
    check(page.locator(S + " #aicxa-f-name").get_attribute("aria-invalid") == "true" and page.locator(S + " #aicxa-f-consent-error").is_visible(), "empty submit: errors shown and fields marked invalid")
    page.fill(S + " #aicxa-f-name", "Pat Browser")
    page.fill(S + " #aicxa-f-email", "pat@")
    page.locator(S + " form.contact button[type=submit]").click()
    check("valid email" in page.locator(S + " #aicxa-f-email-error").inner_text(), "invalid email rejected in the browser")
    page.fill(S + " #aicxa-f-email", f"pat.{ENGINE}@example.com")
    page.fill(S + " #aicxa-f-message", "Please call after 3pm")
    page.screenshot(path=f"{OUT}/3-contact-form.png")
    page.locator(S + " form.contact button[type=submit]").click()
    page.wait_for_timeout(400)
    check(page.locator(S + " form.contact").count() == 1 and page.locator(S + " #aicxa-f-consent-error").is_visible(), "consent is required before anything is sent")
    page.locator(S + " #aicxa-f-consent").check()
    page.locator(S + " form.contact button[type=submit]").click()
    page.wait_for_selector(S + " form.contact", state="detached")
    page.wait_for_timeout(300)
    check("have been saved" in page.locator(S + " .message--bot").last.inner_text() and "sent to the team" not in page.locator(S + " .message--bot").last.inner_text(), "confirmation shown after sending details (1.3 wording: saved, no claim that the team was notified)")
    check(page.locator(S + " .footer .link-button").is_hidden(), "'Leave your contact details' link hidden after becoming a lead")
    lead = json.loads(php(f"$v=AICXA_Visitors::find_by_email('pat.{ENGINE}@example.com'); $v=$v?$v[0]:null; echo json_encode($v ? array($v->lead_status,$v->name,(bool)$v->consent_at) : null);"))
    check(lead == ["new", "Pat Browser", True], f"lead created in the database with consent ({lead})")
    page.screenshot(path=f"{OUT}/4-desktop-chat.png")

    # Persistence across pages and reloads.
    visitor_before = page.evaluate("Object.keys(localStorage).filter(k=>k.startsWith('aicxa_')).map(k=>localStorage.getItem(k))[0]")
    page.goto(BASE + "/shipping-information/", wait_until="networkidle")
    wait_ready(page)
    page.wait_for_selector(S + " .panel", state="visible")
    page.wait_for_selector(S + " .message--visitor")
    check(page.locator(S + " .message--visitor").count() >= 4, "chat stays open on the next page with the conversation history")
    page.reload(wait_until="networkidle")
    wait_ready(page)
    page.wait_for_selector(S + " .message--visitor")
    check(page.locator(S + " .message--visitor").count() >= 4, "history still there after a reload")
    visitor_after = page.evaluate("Object.keys(localStorage).filter(k=>k.startsWith('aicxa_')).map(k=>localStorage.getItem(k))[0]")
    check(visitor_before == visitor_after and '"token"' in visitor_after, "same visitor identity across pages (stored in this site's localStorage key)")
    pv = php(f"$v=AICXA_Visitors::find_by_email('pat.{ENGINE}@example.com'); echo (int)$v[0]->page_views;")
    check(int(pv or 0) >= 2, f"page views of the chat visitor recorded ({pv})")
    page.locator(S + " .header .icon-button").first.click()  # New conversation
    page.wait_for_timeout(300)
    check(page.locator(S + " .message--visitor").count() == 0 and "New conversation started" in page.locator(S + " .messages").inner_text(), "'Start a new conversation' clears the window")
    page.reload(wait_until="networkidle")
    wait_ready(page)
    page.wait_for_selector(S + " .message--bot")
    check(page.locator(S + " .message--visitor").count() == 0, "after a reload the new (empty) conversation is shown")
    page.locator(S + " .header .icon-button").last.click()
    page.wait_for_selector(S + " .panel", state="hidden")
    ctx.close()

    print("--- page types")
    ctx, page = new_page(browser)
    for path, label in (("/elementor-services-page/", "Elementor page"), ("/atomic-elementor-page/", "Elementor 4 atomic page"), ("/about-our-company/", "Gutenberg page"), ("/product/chocolate-truffle-cake/", "WooCommerce product page"), ("/?p=1", "blog post"), ("/shop/", "shop archive")):
        r = page.goto(BASE + path, wait_until="networkidle")
        ok = False
        try:
            wait_ready(page)
            page.locator(S + " .launcher").click()
            page.wait_for_selector(S + " .message--bot", timeout=10000)
            ok = page.locator("#aicxa-chat-root").count() == 1
            page.locator(S + " .launcher").click()
        except Exception as e:
            print("    ", str(e)[:200])
        check(r.status == 200 and ok, f"{label}: launcher works ({path})")
    ctx.close()

    print("--- mobile")
    ctx, page = new_page(browser, mobile=True)
    page.goto(BASE + "/", wait_until="networkidle")
    wait_ready(page)
    lb = page.locator(S + " .launcher").bounding_box()
    check(lb and lb["width"] == 60 and abs(lb["x"] + 60 - 390) < 30, f"mobile: launcher visible bottom right ({lb})")
    page.screenshot(path=f"{OUT}/5-mobile-closed.png")
    page.locator(S + " .launcher").tap() if ENGINE != "firefox" else page.locator(S + " .launcher").click()
    page.wait_for_selector(S + " .message--bot")
    page.wait_for_timeout(450)  # let the 0.2 s opening animation finish before measuring
    pb = page.locator(S + " .panel").bounding_box()
    check(pb and pb["width"] == 390 and pb["height"] >= 800 and pb["x"] == 0, f"mobile: chat opens full screen ({pb})")
    check(page.evaluate("document.documentElement.style.overflow") == "hidden", "mobile: page behind the chat does not scroll")
    fs = page.evaluate("getComputedStyle(document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('textarea.input')).fontSize")
    check(fs == "16px", "mobile: 16px input (no zoom on iPhone)")
    page.fill(S + " textarea.input", "How much is the chocolate truffle cake?")
    page.keyboard.press("Enter")
    page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot').length >= 2")
    page.wait_for_timeout(300)
    page.screenshot(path=f"{OUT}/6-mobile-open.png")
    check("$999.00" in page.locator(S + " .message--bot").last.inner_text(), "mobile: product question answered with the product price")
    page.locator(S + " .header .icon-button").last.click()
    page.wait_for_selector(S + " .panel", state="hidden")
    check(page.evaluate("document.documentElement.style.overflow") == "" and page.locator(S + " .launcher").is_visible(), "mobile: close button closes the chat and restores scrolling")
    ctx.close()

    print("--- settings: position, colours, visibility")
    settings(position="bottom-left", primary_color="#16a34a")
    ctx, page = new_page(browser)
    page.goto(BASE + "/", wait_until="networkidle")
    wait_ready(page)
    lb = page.locator(S + " .launcher").bounding_box()
    bg = page.evaluate("getComputedStyle(document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.launcher')).backgroundColor")
    check(lb["x"] < 40, "position 'Bottom left' moves the launcher to the left")
    check(bg in ("rgb(22, 163, 74)",), f"primary colour applied ({bg})")
    ctx.close()
    settings(position="bottom-right", primary_color="#2563eb", show_on_desktop=False)
    ctx, page = new_page(browser)
    page.goto(BASE + "/", wait_until="networkidle")
    page.wait_for_timeout(800)
    check(page.locator(S + " .launcher").is_hidden(), "'Show on desktop' off: hidden on a desktop screen")
    ctx.close()
    ctx, page = new_page(browser, mobile=True)
    page.goto(BASE + "/", wait_until="networkidle")
    check(page.locator(S + " .launcher").is_visible(), "...and still shown on mobile")
    ctx.close()
    settings(show_on_desktop=True, show_on_mobile=False)
    ctx, page = new_page(browser, mobile=True)
    page.goto(BASE + "/", wait_until="networkidle")
    page.wait_for_timeout(800)
    check(page.locator(S + " .launcher").is_hidden(), "'Show on mobile' off: hidden on mobile")
    ctx.close()
    settings(show_on_mobile=True, enabled=False)
    ctx, page = new_page(browser)
    page.goto(BASE + "/", wait_until="networkidle")
    html = page.content()
    check(page.locator("#aicxa-chat-root").count() == 0 and "widget.js" not in html, "plugin features disabled: no widget and no widget script on the page")
    ctx.close()
    settings(enabled=True, widget_visibility="admins")
    ctx, page = new_page(browser)
    page.goto(BASE + "/", wait_until="networkidle")
    check(page.locator("#aicxa-chat-root").count() == 0, "'Administrators only': not shown to visitors")
    page.goto(BASE + "/wp-login.php")
    page.fill("#user_login", "admin"); page.fill("#user_pass", "admin-pass-123"); page.click("#wp-submit")
    page.wait_for_load_state("networkidle")
    page.goto(BASE + "/", wait_until="networkidle")
    wait_ready(page)
    page.locator(S + " .launcher").click()
    page.wait_for_selector(S + " .message--bot")
    page.fill(S + " textarea.input", "admin preview test")
    page.keyboard.press("Enter")
    page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot').length >= 2")
    check(True, "'Administrators only': shown to a logged-in administrator and the chat works (REST nonce)")
    ctx.close()
    settings(widget_visibility="logged_out")
    ctx, page = new_page(browser)
    page.goto(BASE + "/", wait_until="networkidle")
    wait_ready(page)
    check(True, "'Logged-out visitors only': shown to a logged-out visitor")
    ctx.close()
    settings(widget_visibility="everyone")

    print("--- voice interface notice")
    media_probe = "window.__media = 0; if (navigator.mediaDevices) { const o = navigator.mediaDevices.getUserMedia; navigator.mediaDevices.getUserMedia = function(){ window.__media++; return o ? o.apply(this, arguments) : Promise.reject(); }; }"
    settings(voice_enabled=True, voice_display="in_chat")
    ctx, page = new_page(browser, init=media_probe)
    page.goto(BASE + "/", wait_until="networkidle")
    wait_ready(page)
    page.locator(S + " .launcher").click()
    page.wait_for_selector(S + " .message--bot")
    page.locator(S + " .icon-button--voice").click()
    page.wait_for_selector(S + " .voice")
    txt = page.locator(S + " .voice").inner_text()
    check("not available yet" in txt.lower(), "voice button opens a notice that voice is not available yet")
    page.screenshot(path=f"{OUT}/7-voice-notice.png")
    page.locator(S + " .voice button").click()
    check(page.locator(S + " .voice").count() == 0 and shadow(page, "return s.activeElement && s.activeElement.classList.contains('input');"), "'Type a message instead' returns to the text field")
    check(page.evaluate("window.__media") == 0, "no microphone access requested (getUserMedia never called)")
    ctx.close()
    settings(voice_display="launcher")
    ctx, page = new_page(browser, init=media_probe)
    page.goto(BASE + "/", wait_until="networkidle")
    wait_ready(page)
    page.locator(S + " .voice-launcher").click()
    page.wait_for_selector(S + " .voice")
    check(page.locator(S + " .panel").is_visible() and page.evaluate("window.__media") == 0, "separate voice button opens the chat with the notice; no microphone access")
    ctx.close()
    settings(voice_enabled=False, voice_display="in_chat")

    print("--- caching, minification and theme isolation")
    html1 = urllib.request.urlopen(BASE + "/").read().decode()
    html2 = urllib.request.urlopen(BASE + "/").read().decode()
    root1 = re.search(r'<div id="aicxa-chat-root"[^>]*>', html1).group(0)
    root2 = re.search(r'<div id="aicxa-chat-root"[^>]*>', html2).group(0)
    check(root1 == root2 and "token" not in root1 and "nonce" not in root1, "page HTML has no visitor-specific data or nonce: identical for every visitor (safe to cache)")
    with open("/home/claude/sites/wpm2/cached-home.html", "w") as fh:
        fh.write(html1)
    ctx1, p1 = new_page(browser); ctx2, p2 = new_page(browser)
    ids = []
    for pg in (p1, p2):
        pg.goto(BASE + "/cached-home.html", wait_until="networkidle")
        wait_ready(pg)
        pg.locator(S + " .launcher").click()
        pg.wait_for_selector(S + " .message--bot")
        ids.append(pg.evaluate("JSON.parse(Object.keys(localStorage).filter(k=>k.startsWith('aicxa_')).map(k=>localStorage.getItem(k))[0]).visitor"))
    check(len(set(ids)) == 2, "a static cached copy of the page works and two visitors get separate identities")
    ctx1.close(); ctx2.close()

    js = urllib.request.urlopen(BASE + "/wp-content/plugins/ai-customer-experience/public/js/widget.js").read().decode()
    def combine(route):
        body = route.fetch().text()
        body = re.sub(r'<script[^>]+widget\.js[^>]*></script>', '', body)
        # Like a minification plugin: widget code concatenated with other code, loaded twice, after page load.
        bundle = "var otherPluginCode = 1;\n" + js + "\n;" + js
        body = body.replace("</body>", "<script>window.addEventListener('load', function(){ var s=document.createElement('script'); s.textContent=" + json.dumps(bundle) + "; document.body.appendChild(s); });</script></body>")
        route.fulfill(status=200, content_type="text/html", body=body)
    ctx, page = new_page(browser)
    page.route(BASE + "/", combine)
    page.goto(BASE + "/", wait_until="networkidle")
    wait_ready(page)
    page.locator(S + " .launcher").click()
    page.wait_for_selector(S + " .message--bot")
    check(page.locator(S + " .launcher").count() == 1, "combined, late-loaded and duplicated script: exactly one working widget")
    ctx.close()

    hostile = "*{color:#f0f !important;font-size:31px !important;box-sizing:content-box !important;line-height:3 !important} button{display:none !important;background:red !important} div{position:static !important;z-index:0 !important}"
    ctx, page = new_page(browser)
    page.goto(BASE + "/", wait_until="networkidle")
    page.add_style_tag(content=hostile)
    wait_ready(page)
    lb = page.locator(S + " .launcher").bounding_box()
    page.locator(S + " .launcher").click()
    page.wait_for_selector(S + " .message--bot")
    fs = page.evaluate("getComputedStyle(document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.bubble')).fontSize")
    check(lb and lb["width"] == 60 and fs == "15px", f"aggressive theme CSS does not affect the widget (launcher {lb['width'] if lb else None}px, text {fs})")
    ctx.close()

    print("--- console errors")
    plugin_errors = [e for e in errors if "aicxa" in e.lower() or "widget.js" in e or "chat/" in e]
    other = [e for e in errors if e not in plugin_errors]
    # The deliberate 500 in the error-state test is logged by browsers as a failed resource load.
    plugin_errors = [e for e in plugin_errors if "500" not in e and "Internal Server Error" not in e]
    check(plugin_errors == [], f"no JavaScript errors from the widget ({plugin_errors[:3]})")
    if other:
        print("    other console messages (not from the plugin):", other[:4])
    browser.close()

settings(**DEFAULTS)
print(f"WIDGET {ENGINE.upper()} {'PASS' if failed == 0 else 'FAILED'} ({passed} passed, {failed} failed)")
