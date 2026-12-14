"""Browser test of Milestone 1 admin screens. Writes screenshots to /home/claude/shots."""
import os, sys, re
from playwright.sync_api import sync_playwright

BASE = "http://127.0.0.1:8072"
OUT = "/home/claude/shots"
os.makedirs(OUT, exist_ok=True)
fails = 0
console_errors = []

def check(cond, label):
    global fails
    print(("  PASS " if cond else "  FAIL ") + label)
    if not cond:
        fails += 1

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    ctx = browser.new_context(viewport={"width": 1440, "height": 1000})
    page = ctx.new_page()
    page.on("console", lambda m: console_errors.append(f"{page.url} :: {m.text}") if m.type == "error" else None)
    page.on("pageerror", lambda e: console_errors.append(f"{page.url} :: {e}"))

    page.goto(BASE + "/wp-login.php")
    page.fill("#user_login", "admin")
    page.fill("#user_pass", "admin-pass-123")
    page.click("#wp-submit")
    page.wait_for_load_state("networkidle")
    check("wp-admin" in page.url, "logged in")

    pages = {
        "dashboard": "aicxa-dashboard", "visitors": "aicxa-visitors", "conversations": "aicxa-conversations",
        "knowledge": "aicxa-knowledge", "scanner": "aicxa-scanner", "chat": "aicxa-chat-widget", "voice": "aicxa-voice",
        "analytics": "aicxa-analytics", "export": "aicxa-export", "settings": "aicxa-settings",
    }
    for name, slug in pages.items():
        resp = page.goto(f"{BASE}/wp-admin/admin.php?page={slug}")
        body = page.content()
        ok = resp.status == 200 and "aicxa-app" in body and "Fatal error" not in body and "Warning:" not in body and "Notice:" not in body
        check(ok, f"{name}: HTTP {resp.status}, layout rendered, no PHP errors")
        active = page.locator(".aicxa-nav__link.is-active").inner_text().strip()
        check(len(active) > 0, f"{name}: sidebar highlights '{active.splitlines()[0]}'")
        if name in ("dashboard", "visitors", "chat", "voice", "settings"):
            page.screenshot(path=f"{OUT}/{name}.png", full_page=True)

    # Dashboard: real-data cards (fresh install -> zeros + empty states).
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-dashboard")
    values = page.locator(".aicxa-stat__value").all_inner_texts()
    check(len(values) == 9, f"dashboard shows 9 stat cards ({len(values)})")
    check(page.locator(".aicxa-empty__title", has_text="No content indexed yet").count() == 1, "empty state shown for indexing")

    # Settings tabs.
    for tab in ["general", "chat", "voice", "scanner", "data", "status"]:
        resp = page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab={tab}")
        check(resp.status == 200 and page.locator(".aicxa-tabs__tab.is-active").count() == 1, f"settings tab '{tab}' renders")
        if tab in ("scanner", "status", "data"):
            page.screenshot(path=f"{OUT}/settings-{tab}.png", full_page=True)

    # System status: all tables OK.
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=status")
    oks = page.locator(".aicxa-table tbody .aicxa-pill--indexed").count()
    check(oks == 7, f"system status shows 7 tables OK ({oks})")
    page.click("text=Check and repair tables")
    page.wait_for_load_state("networkidle")
    check("Database tables were checked and are up to date." in page.content(), "repair action runs with nonce and shows success notice")

    # Save General settings through the real form.
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=general")
    page.fill("#aicxa-assistant-name", "Helpdesk <b>Bot</b>")
    page.fill("#aicxa-welcome-message", "Welcome to our store!")
    page.select_option("#aicxa-widget-visibility", "logged_out")
    page.click("#submit")
    page.wait_for_load_state("networkidle")
    check("Settings saved." in page.content(), "general settings saved (success notice)")
    check(page.input_value("#aicxa-assistant-name") == "Helpdesk Bot", "assistant name sanitized and persisted ('%s')" % page.input_value("#aicxa-assistant-name"))
    check(page.input_value("#aicxa-widget-visibility") == "logged_out", "select persisted")

    # Save from the Chat Widget page; uncheck a switch; general values must survive.
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-chat-widget")
    page.locator("#aicxa-show-on-mobile").uncheck(force=True)
    page.fill("#aicxa-primary-color", "#ff5500")
    page.click("#submit")
    page.wait_for_load_state("networkidle")
    check("page=aicxa-chat-widget" in page.url and "Settings saved." in page.content(), "chat widget page saves and returns to itself")
    check(not page.locator("#aicxa-show-on-mobile").is_checked(), "unchecked switch persisted as off")
    check(page.input_value("#aicxa-primary-color") == "#ff5500", "color persisted")
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=general")
    check(page.input_value("#aicxa-assistant-name") == "Helpdesk Bot", "general tab values untouched by chat save")

    # Tampered nonce must be rejected.
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=general")
    page.evaluate("document.querySelector('input[name=_wpnonce]').value='bad'")
    page.click("#submit")
    page.wait_for_load_state("networkidle")
    check("link you followed has expired" in page.content() or "Are you sure" in page.content(), "settings save with bad nonce rejected")

    # Mobile / narrow admin layout.
    m = browser.new_context(viewport={"width": 390, "height": 844}, storage_state=ctx.storage_state())
    mp = m.new_page()
    mp.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-dashboard")
    overflow = mp.evaluate("document.documentElement.scrollWidth > window.innerWidth + 1")
    check(not overflow, "no horizontal overflow at 390px")
    mp.screenshot(path=f"{OUT}/dashboard-mobile.png", full_page=True)
    mp.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=chat")
    mp.screenshot(path=f"{OUT}/settings-chat-mobile.png", full_page=True)

    # Editor must not reach plugin pages.
    browser.close()

print("console errors:", len(console_errors))
for e in console_errors:
    print("   ", e)
plugin_errors=[e for e in console_errors if "page=aicxa-" in e.split(" :: ")[0]]
check(len(plugin_errors) == 0, f"no JS console errors on plugin screens ({len(plugin_errors)}); other WP screens: {len(console_errors)-len(plugin_errors)} (expected: login favicon 404, deliberate bad-nonce 403)")
print("BROWSER TESTS", "PASS" if fails == 0 else f"FAILED ({fails})")
sys.exit(1 if fails else 0)
