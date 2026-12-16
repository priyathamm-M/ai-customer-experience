"""
1.2 mandatory visitor details in the real widget.
Usage: python3 details-browser.py <chromium|firefox|webkit>   (site http://127.0.0.1:8082, fixtures indexed)
"""
import json, re, subprocess, sys
from playwright.sync_api import sync_playwright
ENGINE = sys.argv[1] if len(sys.argv) > 1 else "chromium"
BASE = "http://127.0.0.1:8082"; S = "#aicxa-chat-root"
passed = failed = 0; errors = []
def check(c, l):
    global passed, failed
    print(("  PASS " if c else "  FAIL ") + l); passed += bool(c); failed += (not c)
def php(code):
    return subprocess.run(["php", "-r", "$_SERVER['HTTP_HOST']='127.0.0.1:8082'; $_SERVER['REMOTE_ADDR']='198.51.100.130'; require '/home/claude/sites/wpm2/wp-load.php'; " + code], capture_output=True, text=True).stdout.strip()
def reset_limits():
    php("global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_%aicxa\\\\_rl\\\\_%'\");")
php("$s=get_option('aicxa_settings'); foreach(array('enabled'=>true,'widget_visibility'=>'everyone','show_on_desktop'=>true,'show_on_mobile'=>true,'require_details'=>true,'contact_form_enabled'=>true,'contact_require_consent'=>true,'kb_answers'=>true,'demo_notice'=>true) as $k=>$v){$s[$k]=$v;} update_option('aicxa_settings',$s);")
def sh(page, js): return page.evaluate("(() => { const s = document.querySelector('#aicxa-chat-root').shadowRoot; " + js + " })()")
def launch(p):
    kw = {"args": ["--no-sandbox"], "executable_path": "/usr/bin/google-chrome"} if ENGINE == "chromium" else {}
    return getattr(p, ENGINE).launch(**kw)
def open_chat(page):
    page.wait_for_selector(S + " .launcher", state="attached", timeout=20000); page.wait_for_timeout(500)
    if not page.locator(S + " .panel").is_visible():
        page.locator(S + " .launcher").click()
    page.wait_for_selector(S + " .panel", state="visible")
def submit(page): page.locator(S + " form.details button[type=submit]").click()
def errs(page): return [e for e in page.locator(S + " form.details .field__error:not([hidden])").all_inner_texts()]
def fill(page, name="", email="", phone=""):
    for k, v in (("name", name), ("email", email), ("phone", phone)): page.fill(S + " #aicxa-d-" + k, v)

for mobile in (False, True):
    label = "mobile" if mobile else "desktop"
    reset_limits()
    with sync_playwright() as p:
        b = launch(p); print(f"--- {ENGINE} {b.version}: {label}")
        ctx = b.new_context(**({"viewport": {"width": 390, "height": 844}, "is_mobile": ENGINE != "firefox", "has_touch": True} if mobile else {"viewport": {"width": 1366, "height": 850}}))
        page = ctx.new_page(); details_calls = []
        page.on("pageerror", lambda e: errors.append(f"{label}: {e}"))
        page.on("console", lambda m: errors.append(f"{label}: {m.text}") if m.type == "error" and "favicon" not in (m.text + str(m.location.get("url", ""))).lower() and "status of 500" not in m.text and "status of 400" not in m.text and "status of 403" not in m.text and "net::ERR_FAILED" not in m.text else None)  # ERR_FAILED: the simulated network failure
        page.on("request", lambda r: details_calls.append(r.url) if re.search(r"chat(/|%2F)details", r.url) else None)
        page.goto(BASE + "/"); open_chat(page)
        page.wait_for_selector(S + " form.details", state="visible", timeout=15000)
        # 1-2: the form comes first
        check(page.locator(S + " .message--bot").count() == 1 and "Before we get started" in page.locator(S + " .message--bot").first.inner_text(), "1-2. new visitor: the welcome text and the details form appear first")
        check(not page.locator(S + " .composer").is_visible() and sh(page, "return s.querySelector('textarea.input').disabled;"), "3. no message box: typing and sending are not possible")
        check(sh(page, "return [...s.querySelectorAll('.footer, .chip, .suggestions, .icon-button[aria-label=\"Start a new conversation\"]')].every(n => n.offsetParent === null);"), "no suggestions, contact link or new-conversation button before the form")
        check(sh(page, "return s.activeElement && s.activeElement.id;") == "aicxa-d-name", "keyboard focus starts in Full name")
        # 3: server also blocks (simulates a modified page sending a message)
        state = page.evaluate("JSON.parse(localStorage.getItem(Object.keys(localStorage).find(k => k.startsWith('aicxa_'))))")
        st = page.evaluate("async (s) => { const r = await fetch('/wp-json/aicxa/v1/chat/message', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({visitor:s.visitor, token:s.token, message:'hi'})}); return r.status; }", state)
        check(st == 403, f"3. a message sent around the form is refused by the server ({st})")
        # 4-5 validation
        submit(page); page.wait_for_timeout(200)
        e = errs(page)
        check(len(e) >= 3 and "full name" in e[0].lower() and sh(page, "return s.querySelector('#aicxa-d-name').getAttribute('aria-invalid');") == "true", "4. empty form: blocked with messages; fields marked invalid")
        check(sh(page, "return s.activeElement && s.activeElement.id;") == "aicxa-d-name" and page.locator(S + " form.details .form-error").is_visible(), "focus moves to the first invalid field; summary message shown")
        fill(page, "", "jane@example.com"); submit(page); page.wait_for_timeout(150)
        check(any("full name" in x.lower() for x in errs(page)), "4. email without a name: blocked")
        fill(page, "Jane Browser"); submit(page); page.wait_for_timeout(150)
        check(any("email address or a phone number" in x for x in errs(page)), "5. name without email or phone: blocked")
        fill(page, "Jane Browser", "jane@"); submit(page); page.wait_for_timeout(150)
        check(any("valid email" in x for x in errs(page)), "invalid email: blocked")
        fill(page, "Jane Browser", "", "12ab"); submit(page); page.wait_for_timeout(150)
        check(any("valid phone" in x for x in errs(page)), "invalid phone: blocked")
        fill(page, "<img src=x onerror=window.__x=1>", "", "4025550100"); submit(page); page.wait_for_timeout(150)
        check(any("letters only" in x for x in errs(page)) and page.evaluate("window.__x || 0") == 0, "16. markup in the name: blocked, nothing runs")
        check(len(details_calls) == 0, "invalid input never reaches the server")
        fill(page, "Jane Browser", "jane.browser@example.com", "+1 402 555 0100")
        page.locator(S + " #aicxa-d-consent").uncheck(); submit(page); page.wait_for_timeout(150)
        check(any("consent" in x.lower() for x in errs(page)), "consent required by the settings: blocked")
        page.locator(S + " #aicxa-d-consent").check()
        # 17. failed network request, then retry
        route = re.compile(r".*chat(/|%2F)details.*")
        page.route(route, lambda r: r.abort())
        submit(page); page.wait_for_timeout(800)
        check(page.locator(S + " form.details .form-error").is_visible() and not page.locator(S + " form.details button[type=submit]").is_disabled(), "17. network failure: error shown, the button works again")
        check(not page.locator(S + " .composer").is_visible(), "17. still locked after the failure")
        page.unroute(route)
        # loading state and duplicate submissions
        page.route(route, lambda r: (page.wait_for_timeout(1200), r.continue_()))
        before = len(details_calls)
        btn = page.locator(S + " form.details button[type=submit]")
        btn.click(); page.wait_for_timeout(150)
        busy = btn.is_disabled() and "wait" in btn.inner_text().lower() and sh(page, "return s.querySelector('form.details').getAttribute('aria-busy');") == "true"
        page.evaluate("(() => { const f = document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('form.details'); f.requestSubmit ? f.requestSubmit() : f.dispatchEvent(new Event('submit', {cancelable:true})); f.dispatchEvent(new Event('submit', {cancelable:true})); })()")
        check(busy, "loading state while sending (button disabled, 'Please wait…', aria-busy)")
        page.wait_for_selector(S + " textarea.input", state="visible", timeout=15000); page.unroute(route)
        check(len(details_calls) - before == 1, f"17. duplicate submissions: one request sent ({len(details_calls) - before})")
        # 8-9 unlocked
        check(page.locator(S + " form.details").count() == 0 and sh(page, "return s.activeElement === s.querySelector('textarea.input');"), "9. unlocked after success; focus in the message box")
        check("How can we help" in page.locator(S + " .message--bot").last.inner_text(), "6. the normal welcome message is shown")
        # 10 KB answers
        page.fill(S + " textarea.input", "Do you work weekends?"); page.keyboard.press("Enter")
        page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot').length >= 2", timeout=15000); page.wait_for_timeout(300)
        check("Saturday and Sunday" in page.locator(S + " .message--bot").last.inner_text(), "10. questions are answered from the Knowledge Base")
        saved = php("$v=AICXA_Visitors::find_by_uuid('%s'); echo json_encode(array($v->name,$v->email,$v->phone,$v->lead_status,$v->lead_source,(bool)$v->consent_at));" % state["visitor"])
        check(json.loads(saved) == ["Jane Browser", "jane.browser@example.com", "+1 402 555 0100", "new", "pre_chat", True], "8. name, email and phone saved; lead 'new' from the details form; consent time recorded: " + saved)
        # 11 reload, 12 close/reopen
        page.reload(); open_chat(page); page.wait_for_timeout(1200)
        check(page.locator(S + " form.details").count() == 0 and page.locator(S + " .composer").is_visible() and "Saturday and Sunday" in page.locator(S + " .messages").inner_text(), "11. after reload: no form, conversation history shown")
        page.locator(S + " .header button[aria-label='Close chat']").click(); page.wait_for_timeout(300)
        page.locator(S + " .launcher").click(); page.wait_for_timeout(500)
        check(page.locator(S + " form.details").count() == 0 and page.locator(S + " .composer").is_visible(), "12. close and reopen: details not asked again")
        # 15 layout
        over = sh(page, "return s.querySelector('.panel').scrollWidth > s.querySelector('.panel').clientWidth + 1;")
        check(not over, "15. no horizontal overflow")
        ctx.close()
        # a second visitor: name + phone only, keyboard only
        ctx = b.new_context(**({"viewport": {"width": 390, "height": 844}, "is_mobile": ENGINE != "firefox", "has_touch": True} if mobile else {"viewport": {"width": 1366, "height": 850}}))
        page = ctx.new_page(); page.goto(BASE + "/"); open_chat(page); page.wait_for_selector(S + " form.details", state="visible")
        page.keyboard.type("Ravi Kumar"); page.keyboard.press("Tab"); page.keyboard.press("Tab"); page.keyboard.type("+91 98765 43210")
        page.keyboard.press("Tab"); page.keyboard.press("Space"); page.keyboard.press("Enter")
        page.wait_for_selector(S + " textarea.input", state="visible", timeout=15000)
        st2 = page.evaluate("JSON.parse(localStorage.getItem(Object.keys(localStorage).find(k => k.startsWith('aicxa_'))))")
        saved = json.loads(php("$v=AICXA_Visitors::find_by_uuid('%s'); echo json_encode(array($v->name,(string)$v->email,$v->phone));" % st2["visitor"]))
        check(saved == ["Ravi Kumar", "", "+91 98765 43210"], "7. keyboard only, name and phone without email: accepted and saved")
        page.screenshot(path=f"/home/claude/shots/v11/details-{ENGINE}-{label}.png")
        ctx.close(); b.close()

check(not errors, "no JavaScript errors" + ("" if not errors else ": " + "; ".join(errors[:3])))
print(f"\nRESULT: {passed} passed, {failed} failed")
sys.exit(1 if failed else 0)
