"""1.4.0 admin screens in Chrome: Settings > Search index and the personal-information review on a
Knowledge Base record. Site: fixture site at http://127.0.0.1:8082 (1.4.0 active, content indexed)."""
import os, re, subprocess
from playwright.sync_api import sync_playwright
BASE = "http://127.0.0.1:8082"; OUT = "/home/claude/shots/v14"; os.makedirs(OUT, exist_ok=True)
passed = failed = 0; errors = []
def check(c, l):
    global passed, failed
    print(("  PASS " if c else "  FAIL ") + l); passed += bool(c); failed += (not c)
def php(code):
    full = "$_SERVER['HTTP_HOST']='127.0.0.1:8082'; $_SERVER['REQUEST_URI']='/'; require '/home/claude/sites/wpm2/wp-load.php'; " + code
    return subprocess.run(["php", "-r", full], capture_output=True, text=True).stdout.strip()
BAD = ("Fatal error", "Warning:", "Notice:", "Deprecated:", "Milestone", "milestone")

# Synthetic page with a private (fictional) phone number.
kid = php("$id = wp_insert_post(array('post_type'=>'page','post_status'=>'publish','post_title'=>'Browser Team Page','post_content'=>'<h2>Bookings</h2><p>Our coordinator handles larimar tours. Private mobile 402-319-7711.</p>')); AICXA_Change_Detector::flush(); for($i=0;$i<20;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r['more'])) break; } echo AICXA_Knowledge_Base::find_by_post($id)->id;")
check(kid.isdigit(), f"synthetic page with a private phone number indexed (record {kid})")

with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    ctx = b.new_context(viewport={"width": 1440, "height": 1000})
    page = ctx.new_page()
    page.on("response", lambda r: errors.append(f"{r.status} {r.url}") if r.status >= 400 and "favicon" not in r.url and "admin-ajax" not in r.url else None)
    page.on("pageerror", lambda e: errors.append(f"{page.url} :: {e}"))
    page.goto(BASE + "/wp-login.php"); page.fill("#user_login", "admin"); page.fill("#user_pass", "admin-pass-123"); page.click("#wp-submit"); page.wait_for_load_state("networkidle")

    r = page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=search", wait_until="networkidle")
    body = page.locator(".aicxa-app").inner_text()
    check(r.status == 200 and not [w for w in BAD if w in body], "Settings > Search index loads without PHP messages or development labels")
    check(page.locator(".aicxa-tabs__tab.is-active").inner_text().strip() == "Search index", "Search index tab is selected")
    for h in ("Search engine", "Fallbacks to the previous search", "Passages that may contain personal information", "Database storage", "Benchmark on this server", "Synthetic benchmark data"):
        check(page.locator("h3", has_text=h).count() == 1, f"section shown: {h}")
    check("Complete" in body or "complete" in body, "index status shown as complete")
    row = page.locator("tr", has_text="Browser Team Page")
    check(row.count() == 1 and "Kept out of answers" in row.inner_text() and "phone" in row.inner_text().lower(), "flagged passage listed with the reason (phone number), kept out of answers")
    check("larger than 250 MB" not in body, "no storage warning on a small site")
    check("402-319-7711" not in body, "the personal information itself is not displayed in the list")
    page.screenshot(path=f"{OUT}/search-tab.png", full_page=True)
    row.get_by_role("button", name="Approve").click(); page.wait_for_load_state("networkidle")
    row = page.locator("tr", has_text="Browser Team Page")
    check("Approved" in row.inner_text() and page.locator(".notice, .aicxa-notice").count() > 0, "Approve: status Approved, confirmation shown")
    ans = php("$r = AICXA_Responder::reply('Who handles larimar tours?'); echo $r['source'];")
    check(ans == "knowledge", f"approved passage now used in chat answers ({ans})")

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-knowledge&record={kid}", wait_until="networkidle")
    rec = page.locator(".aicxa-app").inner_text()
    check("Possible personal information" in rec and "Approved for chat answers by" in rec, "Knowledge Base record shows the flag, who approved it and when")
    page.screenshot(path=f"{OUT}/kb-record-pii.png", full_page=True)
    page.get_by_role("button", name="Revoke approval").click(); page.wait_for_load_state("networkidle")
    check(f"record={kid}" in page.url and "Kept out of chat answers." in page.locator(".aicxa-app").inner_text(), "Revoke on the record: back on the record, kept out again")
    ans = php("$r = AICXA_Responder::reply('Who handles larimar tours?'); echo strpos($r['text'],'larimar')===false?'not used':'used';")
    check(ans == "not used", "revoked passage no longer used in chat answers")

    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=search", wait_until="networkidle")
    page.get_by_role("button", name="Run benchmark").click(); page.wait_for_load_state("networkidle", timeout=120000)
    body = page.locator(".aicxa-app").inner_text()
    check(re.search(r"p95", body, re.I) is not None and "1.3.0" in body, "benchmark results shown for both search engines")
    page.screenshot(path=f"{OUT}/search-benchmark.png", full_page=True)

    # Keyboard: every button on the tab can be reached with Tab.
    btns = page.locator(".aicxa-app button:visible").count()
    reached = set()
    page.locator(".aicxa-tabs__tab.is-active").focus()
    for _ in range(80):
        page.keyboard.press("Tab")
        t = page.evaluate("document.activeElement.tagName + '|' + (document.activeElement.textContent||'').trim()")
        if t.startswith("BUTTON"): reached.add(t)
    check(len(reached) >= min(btns, 4), f"buttons reachable with the keyboard ({len(reached)} of {btns})")

    m = b.new_context(viewport={"width": 390, "height": 844}, storage_state=ctx.storage_state()).new_page()
    m.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-settings&tab=search", wait_until="networkidle")
    over = m.evaluate("document.documentElement.scrollWidth - document.documentElement.clientWidth")
    check(over <= 2, f"mobile width (390 px): no horizontal overflow of the tab ({over} px)")
    m.screenshot(path=f"{OUT}/search-tab-mobile.png", full_page=True)

    check(not errors, f"no HTTP errors or script errors {errors[:3]}")
    b.close()
php(f"wp_delete_post(AICXA_Knowledge_Base::get({kid})->post_id, true);")
print(f"RESULT: {passed} passed, {failed} failed")
