"""Admin screens in Chrome. Site: fixture site at http://127.0.0.1:8082 with chat data from the widget test."""
import os, re, json, subprocess
from playwright.sync_api import sync_playwright
BASE = "http://127.0.0.1:8082"; OUT = "/home/claude/shots/v1/admin"; os.makedirs(OUT, exist_ok=True)
passed = failed = 0; errors = []
def check(c, l):
    global passed, failed
    print(("  PASS " if c else "  FAIL ") + l); passed += c; failed += (not c)
def php(code):
    full = "$_SERVER['HTTP_HOST']='127.0.0.1:8082'; $_SERVER['REQUEST_URI']='/'; require '/home/claude/sites/wpm2/wp-load.php'; " + code
    return subprocess.run(["php", "-r", full], capture_output=True, text=True).stdout.strip()
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    ctx = b.new_context(viewport={"width": 1440, "height": 1000}, accept_downloads=True)
    page = ctx.new_page()
    page.on("response", lambda r: errors.append(f"{r.status} {r.url}") if r.status >= 400 and "favicon" not in r.url and "admin-ajax" not in r.url else None)
    page.on("pageerror", lambda e: errors.append(f"{page.url} :: {e}"))
    page.goto(BASE + "/wp-login.php"); page.fill("#user_login", "admin"); page.fill("#user_pass", "admin-pass-123"); page.click("#wp-submit"); page.wait_for_load_state("networkidle")
    php("delete_transient('_wc_activation_redirect'); update_option('woocommerce_onboarding_profile', array('skipped'=>true));")

    screens = ["aicxa-dashboard", "aicxa-visitors", "aicxa-conversations", "aicxa-knowledge", "aicxa-scanner", "aicxa-chat-widget", "aicxa-voice", "aicxa-analytics", "aicxa-export", "aicxa-settings"]
    labels = []
    for s in screens:
        r = page.goto(f"{BASE}/wp-admin/admin.php?page={s}", wait_until="networkidle")
        body = page.locator(".aicxa-app").inner_text()
        bad = [w for w in ("Soon", "Milestone", "milestone", "will be available", "For testing", "Phase 1", "Fatal error", "Warning:", "Notice:") if w in body]
        labels.append((s, r.status, bad))
    check(all(st == 200 for _, st, _ in labels), "all 10 plugin screens load (HTTP 200)")
    check(all(not bad for _, _, bad in labels), f"no development labels or PHP messages on any screen {[(s, bad) for s, _, bad in labels if bad]}")
    check(page.locator(".aicxa-nav__link").count() == 10, "navigation shows all 10 sections, none marked as coming soon")

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-dashboard", wait_until="networkidle")
    vis = php("echo AICXA_Analytics::overview()['visitors'];")
    check(page.locator(".aicxa-stat__value").first.inner_text().replace(",", "") == vis, f"dashboard visitor total equals the database ({vis})")
    check(page.locator("text=Setup checklist").count() == 1 and page.locator("text=Build progress").count() == 0, "dashboard shows the setup checklist (no build-progress card)")
    page.screenshot(path=f"{OUT}/dashboard.png", full_page=True)

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-visitors&view=leads", wait_until="networkidle")
    rows = page.locator(".aicxa-table--items tbody tr").count()
    leads = php("echo AICXA_Analytics::overview()['leads_total'];")
    check(str(rows) == leads, f"Leads view lists every lead ({rows})")
    page.screenshot(path=f"{OUT}/visitors-leads.png", full_page=True)
    page.locator(".aicxa-table--items tbody tr a").first.click(); page.wait_for_load_state("networkidle")
    vid = re.search(r"visitor=(\d+)", page.url).group(1)
    page.select_option("#aicxa-v-lead", "converted"); page.fill("#aicxa-v-company", "Browser Test Ltd")
    page.click("form.aicxa-form button[type=submit]"); page.wait_for_load_state("networkidle")
    check("Visitor details saved" in page.content() and php(f"$v=AICXA_Visitors::find({vid}); echo $v->lead_status.'|'.$v->company;") == "converted|Browser Test Ltd", "visitor profile: lead status and company saved through the form")
    page.fill("#aicxa-note-visitor", "Followed up by phone"); page.click(".aicxa-note-form button"); page.wait_for_load_state("networkidle")
    check(page.locator(".aicxa-note-list li").count() == 1 and "Followed up by phone" in page.locator(".aicxa-note-list").inner_text(), "note added on the visitor profile")
    page.on("dialog", lambda d: d.accept())
    page.locator(".aicxa-note-list .aicxa-link-danger").click(); page.wait_for_load_state("networkidle")
    check(page.locator(".aicxa-note-list li").count() == 0, "note deleted after confirmation")
    page.screenshot(path=f"{OUT}/visitor-profile.png", full_page=True)

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-conversations", wait_until="networkidle")
    page.screenshot(path=f"{OUT}/conversations.png", full_page=True)
    page.locator(".aicxa-table--items tbody tr .aicxa-col-title a").first.click(); page.wait_for_load_state("networkidle")
    cid = re.search(r"conversation=(\d+)", page.url).group(1)
    check(page.locator(".aicxa-msg").count() >= 2 and page.locator(".aicxa-msg--bot .aicxa-pill").count() >= 1, "transcript shows visitor messages and automated replies with their source")
    page.screenshot(path=f"{OUT}/conversation.png", full_page=True)
    page.locator(".aicxa-actions a", has_text="Archive").click(); page.wait_for_load_state("networkidle")
    check(php(f"echo AICXA_Conversations::find({cid})->status;") == "archived", "conversation archived from its page")
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-conversations", wait_until="networkidle")
    page.locator("[data-aicxa-check-all]").check()
    page.select_option("#aicxa-c-bulk", "close"); page.click(".aicxa-bulk button"); page.wait_for_load_state("networkidle")
    check("updated" in page.locator(".aicxa-notice").first.inner_text(), "bulk close from the list: " + page.locator(".aicxa-notice").first.inner_text())

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-analytics", wait_until="networkidle")
    check(page.locator("svg.aicxa-chart").count() == 1 and page.locator(".aicxa-chart rect").count() == 60, "analytics: activity chart for 30 days (2 bars per day)")
    page.screenshot(path=f"{OUT}/analytics.png", full_page=True)
    page.fill("input[name=from]", "2026-01-01"); page.select_option("[data-aicxa-range]", "custom") if False else None
    page.dispatch_event("input[name=from]", "change")
    check(page.locator("[data-aicxa-range]").input_value() == "custom", "editing a date switches the period to 'Custom dates'")
    page.click(".aicxa-range button[type=submit]"); page.wait_for_load_state("networkidle")
    check("range=custom" in page.url and page.locator(".aicxa-chart rect, .aicxa-empty").count() > 0, "custom period applied")

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-export", wait_until="networkidle")
    check(page.locator("[data-aicxa-export-leads]").is_hidden(), "export: lead-status filter hidden unless 'Leads' is chosen")
    page.check("input[name=type][value=leads]")
    check(page.locator("[data-aicxa-export-leads]").is_visible(), "export: lead-status filter shown for leads")
    page.check("input[name=contact]")
    with page.expect_download() as dl:
        page.click(".aicxa-export button[type=submit]")
    d = dl.value; path = d.path(); csv = open(path, encoding="utf-8-sig").read()
    check(d.suggested_filename.startswith("ai-customer-experience-leads-") and d.suggested_filename.endswith(".csv") and "Visitor ID" in csv.splitlines()[0] and "@example.com" in csv, f"CSV downloaded in the browser: {d.suggested_filename}")
    page.screenshot(path=f"{OUT}/export.png", full_page=True)

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-chat-widget", wait_until="networkidle")
    page.fill("#aicxa-predefined-replies", "returns, refund | You can return items within 30 days.")
    page.select_option("#aicxa-contact-phone", "required")
    page.fill("#aicxa-lead-notification-email", "sales@example.com")
    page.click("#submit"); page.wait_for_load_state("networkidle")
    got = php("$s=AICXA_Settings::all(); echo $s['predefined_replies'].'|'.$s['contact_phone'].'|'.$s['lead_notification_email'];")
    check(got == "returns, refund | You can return items within 30 days.|required|sales@example.com", "new chat settings saved through the settings form")
    check(page.locator("text=Used from Milestone").count() == 0, "settings show no milestone markers")
    page.screenshot(path=f"{OUT}/chat-settings.png", full_page=True)
    php("$s=get_option('aicxa_settings'); $s['predefined_replies']=''; $s['contact_phone']='optional'; $s['lead_notification_email']=''; update_option('aicxa_settings',$s);")

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=status", wait_until="networkidle")
    upd = page.locator("#aicxa-updates").inner_text()
    check("Update checks active" in upd and "https://github.com/priyathamm-M/ai-customer-experience/" in upd and "1.1.0" in upd, "System Status: update checks active for priyathamm-M/ai-customer-experience, installed 1.1.0")
    print("    (update card text: " + " | ".join(l for l in upd.splitlines() if l.strip())[:400] + ")")
    page.screenshot(path=f"{OUT}/system-status.png", full_page=True)
    page.goto(f"{BASE}/wp-admin/plugins.php", wait_until="networkidle")
    row = page.locator("tr[data-plugin='ai-customer-experience/ai-customer-experience.php']")
    check("Omaha SEO Company" in row.inner_text() and "1.1.0" in row.inner_text(), "Plugins screen: version 1.1.0 by Omaha SEO Company")
    check(row.locator(".toggle-auto-update").count() == 1 and "Enable auto-updates" in row.inner_text(), "Plugins screen: auto-updates off by default, 'Enable auto-updates' offered to the administrator")
    # Site with the updater configured (update-test site, simulated GitHub API).
    main_page = page
    ctx2 = b.new_context(viewport={"width": 1440, "height": 1000})
    page = ctx2.new_page()
    page.goto("http://127.0.0.1:8072/wp-login.php"); page.fill("#user_login", "admin"); page.fill("#user_pass", "admin-pass-123"); page.click("#wp-submit"); page.wait_for_load_state("networkidle")
    page.goto("http://127.0.0.1:8072/wp-admin/plugins.php", wait_until="networkidle")
    row = page.locator("tr[data-plugin='ai-customer-experience/ai-customer-experience.php']")
    toggle = row.locator(".toggle-auto-update")
    check(toggle.count() == 1, "repository configured: Plugins screen offers the auto-update toggle (" + (toggle.inner_text().strip() if toggle.count() else "none") + ")")
    check(row.locator("text=Check for updates").count() == 1, "'Check for updates' link available in the plugin row")
    page.screenshot(path=f"{OUT}/plugins-screen-updater.png")
    ctx2.close()
    page = main_page
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-visitors", wait_until="networkidle")
    page.set_viewport_size({"width": 390, "height": 844})
    page.reload(wait_until="networkidle")
    over = page.evaluate("document.documentElement.scrollWidth > window.innerWidth + 2")
    check(not over, "visitors screen has no horizontal page overflow on a phone-sized screen")
    plugin_errors = [e for e in errors if "favicon" not in e]
    check(plugin_errors == [], f"no JavaScript errors on any admin screen ({plugin_errors[:3]})")
    b.close()
print(f"ADMIN BROWSER {'PASS' if not failed else 'FAILED'} ({passed} passed, {failed} failed)")
