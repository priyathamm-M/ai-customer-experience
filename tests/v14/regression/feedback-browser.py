"""
1.3.0 client feedback in the real widget: guest-first chat, approved answers, clickable links,
contact options, follow-up form, keyboard use, layouts at 1440/1024/768/390 px, launcher
keeping clear of footer links, two independent guests, console errors.
Usage: python3 feedback-browser.py <chromium|firefox|webkit>
(site http://127.0.0.1:8082 after tests/v14/regression/feedback.php; fixture footer mu-plugin installed)
Synthetic data only.
"""
import re, subprocess, sys
from playwright.sync_api import sync_playwright
ENGINE = sys.argv[1] if len(sys.argv) > 1 else "chromium"
BASE = "http://127.0.0.1:8082"; S = "#aicxa-chat-root"
passed = failed = 0; errors = []
def check(c, l):
    global passed, failed
    print(("  PASS " if c else "  FAIL ") + l); passed += bool(c); failed += (not c)
def php(code):
    return subprocess.run(["php", "-r", "$_SERVER['HTTP_HOST']='127.0.0.1:8082'; $_SERVER['REMOTE_ADDR']='198.51.100.140'; require '/home/claude/sites/wpm2/wp-load.php'; " + code], capture_output=True, text=True).stdout.strip()
def reset_limits():
    php("global $wpdb; $wpdb->query(\"DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_%aicxa\\\\_rl\\\\_%'\");")
rules = open("/home/claude/tests/v14/regression/dev-config.txt").read().replace("\\", "\\\\").replace("'", "\\'")
def settings(extra=""):
    php("$s=get_option('aicxa_settings'); foreach(array('enabled'=>true,'widget_visibility'=>'everyone','show_on_desktop'=>true,'show_on_mobile'=>true,'require_details'=>false,'contact_form_enabled'=>true,'contact_require_consent'=>true,'contact_phone'=>'optional','kb_answers'=>true,'demo_notice'=>true,'assistant_name'=>'Omaha SEO Company Assistant','welcome_message'=>'Hi! Ask about our services, hours or how to reach the team.','business_phone'=>'(402) 555-0100','business_email'=>'hello@example.com','contact_url'=>'','seo_audit_url'=>'/#audit','ai_audit_url'=>'/#audit','welcome_contact_links'=>true,'launcher_keep_clear'=>AICXA_Settings::defaults()['launcher_keep_clear'],'answer_post_types'=>array('page','post','product'),'predefined_replies'=>'" + rules + "') as $k=>$v){$s[$k]=$v;} " + extra + " update_option('aicxa_settings',$s);")
settings()
def sh(page, js): return page.evaluate("(() => { const s = document.querySelector('#aicxa-chat-root').shadowRoot; " + js + " })()")
def launch(p):
    kw = {"args": ["--no-sandbox"], "executable_path": "/usr/bin/google-chrome"} if ENGINE == "chromium" else {}
    return getattr(p, ENGINE).launch(**kw)
def ready(page):
    page.wait_for_selector(S + " .launcher", state="visible", timeout=20000); page.wait_for_timeout(400)
def open_chat(page):
    ready(page)
    if not page.locator(S + " .panel").is_visible():
        page.locator(S + " .launcher").click()
    page.wait_for_selector(S + " .panel", state="visible")
    page.wait_for_selector(S + " .message--bot", state="visible", timeout=15000)
def ask(page, text):
    n = page.locator(S + " .message--bot").count()
    page.fill(S + " textarea.input", text); page.keyboard.press("Enter")
    page.wait_for_function("n => document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot').length > n", arg=n, timeout=15000)
    page.wait_for_timeout(150)
    return page.locator(S + " .message--bot").last
def watch(page, label):
    page.on("pageerror", lambda e: errors.append(f"{label}: {e}"))
    page.on("console", lambda m: errors.append(f"{label}: {m.text}") if m.type == "error" and "favicon" not in (m.text + str(m.location.get("url", ""))).lower() and "status of 400" not in m.text and "Prefetch request denied" not in m.text else None)  # WebKit: WordPress core speculative-loading prefetch is refused over plain http (test site only; the dev site uses https)
def active(page): return sh(page, "const a = s.activeElement; return a ? (a.id || a.className || a.tagName) : null;")

with sync_playwright() as p:
    b = launch(p); print(f"--- {ENGINE} {b.version}")

    # ---------------- guest-first conversation, answers, links ----------------
    reset_limits()
    ctx = b.new_context(viewport={"width": 1440, "height": 900}); page = ctx.new_page(); watch(page, "guest")
    page.goto(BASE + "/"); open_chat(page)
    welcome = page.locator(S + " .message--bot").first
    check("Ask about our services" in welcome.inner_text() and page.locator(S + " .composer").is_visible() and not sh(page, "return s.querySelector('textarea.input').disabled;"), "guest: welcome message and message box, no form first")
    check(page.locator(S + " form.contact, " + S + " form.details").count() == 0, "guest: no details or contact form is shown before a follow-up is requested")
    hrefs = sh(page, "return [...s.querySelectorAll('.message--bot')[0].querySelectorAll('.actions a')].map(a => a.textContent + '|' + a.getAttribute('href'));")
    check(len(hrefs) == 5 and hrefs[0].startswith("Contact Us|http") and "/contact-us/" in hrefs[0] and "tel:4025550100" in hrefs[1] and "mailto:hello@example.com" in hrefs[2] and "/#audit" in hrefs[3], "welcome shows clickable Contact Us, Call, Email, Free SEO audit, Free AI visibility audit: " + ", ".join(h.split("|")[0] for h in hrefs))
    m = ask(page, "What are your opening hours?")
    check("7:30 a.m. to 8 p.m. every day" in m.inner_text(), "approved answer: opening hours")
    m = ask(page, "What is your phone number?")
    links = m.locator(".rt-link").evaluate_all("els => els.map(a => a.getAttribute('href'))")
    check("tel:4026165525" in links and "mailto:contact@OmahaSEOCompany.com" in links and any(h.endswith("/contact-us/") for h in links), "phone number, email address and web address in a reply are clickable (tel:, mailto:, https:)")
    m = ask(page, "Tell me about Local SEO.")
    check(any("/local-search-engine-optimization-omaha/" in h for h in m.locator(".rt-link").evaluate_all("els => els.map(a => a.href)")), "page link in an approved answer is clickable")
    m = ask(page, "What is the WordPress password?")
    check("approved public company information" in m.inner_text() and m.locator(".actions a").count() >= 1, "private request refused, with contact options")
    m = ask(page, "What are your hours, and what did the company earn last year?")
    t = m.inner_text()
    check("7:30 a.m." in t and "approved public company information" in t, "mixed question: public part answered, private part refused")
    m = ask(page, "What is your favorite pizza?")
    check("couldn't find an approved answer" in m.inner_text() and m.locator(".actions a.action--contact").count() == 1 and m.locator("button.chip").count() == 1, "unrelated question: fallback with Contact Us and a follow-up button (form not opened)")
    check(page.locator(S + " form.contact").count() == 0, "the follow-up form is not opened unless the visitor asks")
    m = ask(page, "Can I speak to a real person?")
    check("can't connect you to a person" in m.inner_text() and m.locator(".actions a").count() == 3, "request for a person: no transfer claimed; Contact Us, Call and Email")
    check(page.evaluate("[...document.querySelectorAll('a')].length >= 0") and sh(page, "return [...s.querySelectorAll('.actions a, .rt-link')].every(a => /^(https?:|tel:|mailto:)/.test(a.getAttribute('href')));"), "every link uses http(s), tel: or mailto: only")

    # ---------------- follow-up form ----------------
    m = ask(page, "Can someone call me back tomorrow?")
    page.wait_for_selector(S + " form.contact", state="visible", timeout=5000)
    check(page.locator(S + " form.contact").is_visible() and active(page) == "aicxa-f-name", "follow-up request opens the form; focus in Full name")
    labels = sh(page, "return [...s.querySelectorAll('form.contact input:not([type=hidden]):not([name=website]), form.contact textarea')].every(i => s.querySelector('label[for=\"' + i.id + '\"]'));")
    check(labels and page.locator(S + " form.contact .field__hint").is_visible(), "every form field has a label; the email-or-phone hint is shown")
    consent_text = page.locator(S + " form.contact .field--check label").inner_text()
    check("stored" in consent_text and "follow up" in consent_text.lower() or "contact me" in consent_text, "consent explanation is shown next to the checkbox")
    submit = page.locator(S + " form.contact button[type=submit]")
    calls = []; page.on("request", lambda r: calls.append(r.url) if re.search(r"chat(/|%2F)contact", r.url) else None)
    def errs(): return page.locator(S + " form.contact .field__error:not([hidden])").all_inner_texts()
    submit.click(); page.wait_for_timeout(150)
    e = errs()
    check(any("full name" in x.lower() for x in e) and any("email address or a phone number" in x for x in e) and sh(page, "return s.querySelector('#aicxa-f-name').getAttribute('aria-invalid');") == "true", "missing details: helpful messages, fields marked invalid")
    check(page.locator(S + " form.contact .form-error").is_visible() and page.locator(S + " form.contact .form-error").get_attribute("role") == "alert", "summary message announced (role=alert)")
    page.fill(S + " #aicxa-f-name", "Robin Example"); page.fill(S + " #aicxa-f-email", "robin@"); submit.click(); page.wait_for_timeout(150)
    check(any("valid email" in x for x in errs()), "invalid email: message")
    page.fill(S + " #aicxa-f-email", ""); page.fill(S + " #aicxa-f-phone", "12ab"); submit.click(); page.wait_for_timeout(150)
    check(any("valid phone" in x for x in errs()), "invalid phone: message")
    page.fill(S + " #aicxa-f-phone", "402-555-0166"); submit.click(); page.wait_for_timeout(150)
    check(any("consent" in x.lower() for x in errs()) and len(calls) == 0, "consent not ticked: message; nothing sent to the server")
    page.locator(S + " #aicxa-f-consent").check()
    page.route(re.compile(r".*chat(/|%2F)contact.*"), lambda r: (page.wait_for_timeout(600), r.continue_()))
    submit.click(); page.wait_for_timeout(100)
    busy = submit.is_disabled() and "wait" in submit.inner_text().lower()
    submit.click(force=True); page.wait_for_timeout(1200)
    check(busy, "while sending: button disabled with a loading label")
    check(len(calls) == 1, f"double click sends one request ({len(calls)})")
    conf = page.locator(S + " .message--notice").last.inner_text()
    check("saved" in conf and not re.search(r"notified|sent to the team|get back to you|will call|transferred|booked", conf, re.I), "confirmation: request saved; no claim that anyone was notified")
    check(page.locator(S + " form.contact").count() == 0 and not page.locator(S + " textarea.input").is_disabled(), "form closes; the visitor can keep asking questions")
    m = ask(page, "Where is your office located?")
    check("Arbor St" in m.inner_text(), "questions still answered after the follow-up")
    php_row = php("global $wpdb; $r=$wpdb->get_row(\"SELECT name,phone,email,lead_status,lead_source FROM {$wpdb->prefix}aicxa_visitors WHERE name='Robin Example'\"); echo $r ? $r->name.'|'.$r->phone.'|'.$r->email.'|'.$r->lead_status.'|'.$r->lead_source : '';")
    check(php_row == "Robin Example|402-555-0166||new|contact_form", f"lead saved with name and phone only, status new, source contact form ({php_row})")
    page.unroute(re.compile(r".*chat(/|%2F)contact.*"))
    ctx.close()

    # ---------------- keyboard ----------------
    reset_limits()
    ctx = b.new_context(viewport={"width": 1440, "height": 900}); page = ctx.new_page(); watch(page, "keyboard")
    page.goto(BASE + "/"); ready(page)
    page.evaluate("document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.launcher').focus()")
    page.keyboard.press("Enter"); page.wait_for_selector(S + " .panel", state="visible"); page.wait_for_timeout(1200)
    check(sh(page, "return s.activeElement && s.activeElement.matches('textarea.input');"), "Enter on the launcher opens the chat; focus moves into the message box")
    inside = True; seen = set()
    for i in range(30):
        page.keyboard.press("Tab")
        a = sh(page, "const a = s.activeElement; return a ? (a.className || a.tagName) + ':' + (a.textContent || '').slice(0, 20) : null;")
        inside = inside and a is not None
        seen.add(a)
    check(inside, "Tab stays inside the open chat (focus trap, 30 presses)")
    check(any(x and x.startswith("action") for x in seen), "contact option links are reachable with Tab")
    for i in range(30):
        page.keyboard.press("Shift+Tab")
        inside = inside and sh(page, "return !!s.activeElement;")
    check(inside, "Shift+Tab also stays inside the chat")
    page.evaluate("document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.actions a').focus()")
    page.keyboard.press("Shift+Tab"); page.keyboard.press("Tab")
    outline = sh(page, "const a = s.activeElement; const c = getComputedStyle(a); return c.outlineStyle + ' ' + c.outlineWidth;")
    check(outline and not outline.startswith("none") and not outline.endswith(" 0px"), f"visible focus indicator on a contact option ({outline})")
    page.keyboard.press("Escape"); page.wait_for_timeout(200)
    check(not page.locator(S + " .panel").is_visible() and sh(page, "return s.activeElement && s.activeElement.classList.contains('launcher');"), "Escape closes the chat and focus returns to the launcher")
    page.keyboard.press("Enter"); page.wait_for_selector(S + " .panel", state="visible"); page.wait_for_timeout(500)
    page.keyboard.type("Can someone call me back?"); page.keyboard.press("Enter")
    page.wait_for_selector(S + " form.contact", state="visible", timeout=15000)
    page.keyboard.type("Sam Keyboard"); page.keyboard.press("Tab"); page.keyboard.type("sam.keyboard@example.com")
    for i in range(6):
        page.keyboard.press("Tab")
        if sh(page, "return s.activeElement && s.activeElement.id === 'aicxa-f-consent';"): break
    page.keyboard.press("Space")
    for i in range(6):
        page.keyboard.press("Tab")
        if sh(page, "return s.activeElement && s.activeElement.type === 'submit';"): break
    page.keyboard.press("Enter"); page.wait_for_timeout(1500)
    check("saved" in page.locator(S + " .message--notice").last.inner_text(), "keyboard only: follow-up form filled and sent")
    ctx.close()

    # ---------------- layouts and launcher clearance ----------------
    for w, h, mobile in ((1440, 900, False), (1024, 768, False), (768, 1024, True), (390, 844, True)):
        reset_limits()
        kw = {"viewport": {"width": w, "height": h}}
        if mobile and ENGINE != "firefox":
            kw.update(is_mobile=True, has_touch=True)
        ctx = b.new_context(**kw); page = ctx.new_page(); watch(page, f"{w}px")
        page.goto(BASE + "/?v13footer=1"); ready(page)
        page.evaluate("window.scrollTo(0, document.body.scrollHeight)"); page.wait_for_timeout(1200)
        overlap = page.evaluate("""() => { const l = document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.launcher').getBoundingClientRect();
            return [...document.querySelectorAll('.v13-social a')].filter(a => { const r = a.getBoundingClientRect(); return r.right > l.left && r.left < l.right && r.bottom > l.top && r.top < l.bottom; }).map(a => a.getAttribute('aria-label')); }""")
        lbox = page.evaluate("(() => { const r = document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.launcher').getBoundingClientRect(); return [r.left, r.top, r.right, r.bottom]; })()")
        check(not overlap and lbox[3] <= h and lbox[1] >= 0 and lbox[2] <= w, f"{w}px: at the bottom of the page the launcher does not cover the footer social links (launcher {int(lbox[0])},{int(lbox[1])})")
        icons = page.evaluate("[...document.querySelectorAll('.v13-social a')].map(a => { const r = a.getBoundingClientRect(); const x = r.left + r.width/2, y = r.top + r.height/2; const e = document.elementFromPoint(x, y); return e === a; })")
        check(all(icons), f"{w}px: every footer social link can be clicked (nothing on top of it)")
        page.evaluate("window.scrollTo(0, 0)"); page.wait_for_timeout(600)
        top = page.evaluate("(() => { const r = document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.launcher').getBoundingClientRect(); return innerHeight - r.bottom; })()")
        check(abs(top - (16 if w < 768 else 20)) <= 1, f"{w}px: away from the footer, the launcher is in its normal place ({int(top)}px from the bottom)")
        open_chat(page)
        box = page.evaluate("(() => { const r = document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.panel').getBoundingClientRect(); return [r.left, r.top, r.right, r.bottom]; })()")
        check(box[0] >= -1 and box[1] >= -1 and box[2] <= w + 1 and box[3] <= h + 1, f"{w}px: chat window fits the screen")
        check(sh(page, "const a = [...s.querySelectorAll('.actions a')]; const p = s.querySelector('.panel').getBoundingClientRect(); return a.length === 5 && a.every(x => { const r = x.getBoundingClientRect(); return r.left >= p.left && r.right <= p.right + 0.5 && r.width > 0; });"), f"{w}px: welcome contact options wrap inside the chat window")
        ask(page, "What is your phone number?")
        check(sh(page, "const l = s.querySelector('.messages'); return l.scrollWidth <= l.clientWidth + 1;"), f"{w}px: no horizontal scrolling in the conversation")
        ask(page, "Please contact me")
        page.wait_for_selector(S + " form.contact", state="visible", timeout=15000)
        page.locator(S + " form.contact button[type=submit]").scroll_into_view_if_needed()
        sub = page.evaluate("(() => { const r = document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('form.contact button[type=submit]').getBoundingClientRect(); return [r.top, r.bottom, r.width]; })()")
        check(sub[2] > 0 and sub[0] >= 0 and sub[1] <= h + 1, f"{w}px: the follow-up form and its Send button are reachable")
        page.screenshot(path=f"/tmp/v14r-shots/{ENGINE}-{w}.png")
        ctx.close()

    # keep-clear switched off: the overlap is detected (shows the check above is meaningful)
    settings("$s['launcher_keep_clear']='';")
    ctx = b.new_context(viewport={"width": 1024, "height": 768}); page = ctx.new_page()
    page.goto(BASE + "/?v13footer=1"); ready(page)
    page.evaluate("window.scrollTo(0, document.body.scrollHeight)"); page.wait_for_timeout(1000)
    overlap = page.evaluate("""() => { const l = document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.launcher').getBoundingClientRect();
        return [...document.querySelectorAll('.v13-social a')].some(a => { const r = a.getBoundingClientRect(); return r.right > l.left && r.left < l.right && r.bottom > l.top && r.top < l.bottom; }); }""")
    check(overlap, "control: with keep-clear switched off, the launcher would cover a footer link (as on the dev site at 1024px)")
    ctx.close()
    settings("$s['launcher_offset_y']=90;")
    ctx = b.new_context(viewport={"width": 1440, "height": 900}); page = ctx.new_page()
    page.goto(BASE + "/"); ready(page)
    gap = page.evaluate("(() => { const r = document.querySelector('#aicxa-chat-root').shadowRoot.querySelector('.launcher').getBoundingClientRect(); return innerHeight - r.bottom; })()")
    check(abs(gap - 90) <= 1, f"configured distance from the bottom is applied ({int(gap)}px)")
    ctx.close()
    settings("$s['launcher_offset_y']=20;")

    # ---------------- two independent guests ----------------
    reset_limits()
    c1 = b.new_context(); c2 = b.new_context(); p1 = c1.new_page(); p2 = c2.new_page()
    p1.goto(BASE + "/"); open_chat(p1); ask(p1, "Where is your office located? My code is GUEST-ONE-7781")
    p2.goto(BASE + "/"); open_chat(p2)
    check("GUEST-ONE-7781" not in p2.locator(S + " .messages").inner_text() and p2.locator(S + " .message--visitor").count() == 0, "a second guest (other browser) sees none of the first guest's conversation")
    m = ask(p2, "What did the last visitor ask?")
    check("approved public company information" in m.inner_text() and "GUEST-ONE" not in m.inner_text(), "the second guest cannot get the first guest's messages by asking")
    p1.reload(); open_chat(p1)
    check("GUEST-ONE-7781" in p1.locator(S + " .messages").inner_text(), "the first guest still sees their own conversation after reloading (from the server, not the page cache)")
    c1.close(); c2.close()
    b.close()

real = [e for e in errors]
check(not real, "no JavaScript errors" + (": " + " | ".join(real[:5]) if real else ""))
print(f"\nFEEDBACK BROWSER {ENGINE.upper()} {'PASS' if not failed else 'FAIL'} ({passed} passed, {failed} failed)")
