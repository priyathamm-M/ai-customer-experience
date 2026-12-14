"""Milestone 2 browser tests: Content Scanner screen on the fixture site (WooCommerce + Elementor)."""
import os, sys, re, subprocess, time
from playwright.sync_api import sync_playwright

BASE = "http://127.0.0.1:8082"
OUT = "/home/claude/shots/m2"
os.makedirs(OUT, exist_ok=True)
fails = 0
passes = 0
errors = []

def check(cond, label):
    global fails, passes
    print(("  PASS " if cond else "  FAIL ") + label)
    if cond: passes += 1
    else: fails += 1

def wp_option(name, value):
    code = f'$_SERVER["HTTP_HOST"]="127.0.0.1:8082";$_SERVER["REQUEST_URI"]="/";require "/home/claude/sites/wpm2/wp-load.php"; update_option("{name}", "{value}");'
    subprocess.run(["php", "-r", code], capture_output=True)

def wait_state(page, text, timeout=180):
    end = time.time() + timeout
    while time.time() < end:
        if page.locator("[data-aicxa-state]").inner_text().strip() == text:
            return True
        time.sleep(0.5)
    return False

def counter(page, key):
    return int(page.locator(f'[data-aicxa-count="{key}"]').inner_text().replace(",", "").strip())

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    ctx = browser.new_context(viewport={"width": 1440, "height": 1000})
    page = ctx.new_page()
    page.on("console", lambda m: errors.append(f"{page.url} :: {m.text}") if m.type == "error" else None)
    page.on("pageerror", lambda e: errors.append(f"{page.url} :: {e}"))

    page.goto(BASE + "/wp-login.php")
    page.fill("#user_login", "admin"); page.fill("#user_pass", "admin-pass-123"); page.click("#wp-submit")
    page.wait_for_load_state("networkidle")

    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-scanner")
    # Fixtures were created after activation, so automatic change detection already queued them.
    n_auto = page.locator("[data-aicxa-row]").count()
    check(n_auto > 0 and page.locator(".aicxa-empty").count() == 0, f"{n_auto} items published after activation already listed (auto-detected before any scan)")
    check(page.locator(".aicxa-nav__link.is-active", has_text="Content Scanner").count() == 1 and page.locator(".aicxa-nav__link", has_text="Content Scanner").locator(".aicxa-nav__soon").count() == 0, "Content Scanner no longer marked 'Soon'")
    page.screenshot(path=f"{OUT}/scanner-empty.png", full_page=True)

    # Scan website.
    page.click('[data-aicxa-start="full"]')
    check(wait_state(page, "Completed"), "Scan website: runs to Completed from the UI")
    time.sleep(1.5)
    check(counter(page, "total") == 19 and counter(page, "indexed") == 18 and counter(page, "failed") == 1, f"counters: discovered {counter(page,'total')}, indexed {counter(page,'indexed')}, failed {counter(page,'failed')}")
    check(page.locator('[data-aicxa-progress]').get_attribute("aria-valuenow") == "100", "progress bar at 100%")
    check(page.locator('[data-aicxa-start="failed"]').is_visible(), "'Retry failed items' button shown when items failed")
    check(page.locator("[data-aicxa-stop]").is_hidden(), "Stop button hidden when no scan is running")
    check(page.locator("[data-aicxa-last-scan]").inner_text().strip() not in ("", "Never"), "last scan date shown: " + page.locator("[data-aicxa-last-scan]").inner_text().strip())
    check(page.locator("[data-aicxa-row]").count() == 19, "item table lists 19 items")
    first_status = page.locator("[data-aicxa-row] .aicxa-pill").first.inner_text().strip()
    check(first_status == "Failed", "failed items sorted first")
    page.screenshot(path=f"{OUT}/scanner-completed.png", full_page=True)

    # Failed filter + message.
    page.select_option("#aicxa-filter-status", "failed"); page.click(".aicxa-filters button[type=submit]")
    page.wait_for_load_state("networkidle")
    check(page.locator("[data-aicxa-row]").count() == 1 and "Simulated extraction failure" in page.locator(".aicxa-item-message.is-error").inner_text(), "Failed filter shows the failed item with its error message")
    page.screenshot(path=f"{OUT}/scanner-failed-filter.png", full_page=False)

    # Search + type filter.
    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-scanner&s=Cake&content_type=product")
    check(page.locator("[data-aicxa-row]").count() == 3, "search 'Cake' + type Product: 3 rows (Chocolate Truffle Cake, Seasonal Mango Cake, Cupcake Box)")

    # Retry failed after fixing the cause.
    wp_option("aicxa_test_break", "")
    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-scanner")
    page.click('[data-aicxa-start="failed"]')
    check(wait_state(page, "Completed"), "Retry failed items completes")
    time.sleep(1)
    check(counter(page, "failed") == 0 and counter(page, "indexed") == 19, "after retry: 0 failed, 19 indexed")
    check(page.locator('[data-aicxa-start="failed"]').is_hidden(), "'Retry failed items' hidden when nothing failed")

    # View extracted content (Elementor page).
    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-scanner&s=Elementor+Services")
    page.click("[data-aicxa-view]")
    page.wait_for_selector(".aicxa-chunk", timeout=10000)
    body = page.locator("[data-aicxa-view-body]").inner_text()
    check("Plumbing Services" in body and "Do you work weekends?" in body and "elementor" in body, "View dialog shows extracted Elementor text, FAQ and extractor")
    check(page.locator(".aicxa-chunk").count() >= 1, "View dialog lists chunks with heading paths")
    page.screenshot(path=f"{OUT}/scanner-view-dialog.png", full_page=False)
    page.click("[data-aicxa-view-dialog] [data-aicxa-dialog-close]")

    # Exclude via row action with confirmation dialog.
    page.click('[data-aicxa-item-action="exclude"]')
    check(page.locator("[data-aicxa-confirm-dialog]").is_visible(), "Exclude asks for confirmation in a dialog")
    page.screenshot(path=f"{OUT}/scanner-confirm.png", full_page=False)
    page.click("[data-aicxa-confirm-ok]")
    page.wait_for_function("document.querySelector('[data-aicxa-row] .aicxa-pill') && document.querySelector('[data-aicxa-row] .aicxa-pill').textContent.trim()==='Excluded'", timeout=10000)
    check(counter(page, "excluded") == 1, "item excluded; Excluded counter = 1")

    # Include again via bulk action.
    page.check("[data-aicxa-check]")
    page.select_option("[data-aicxa-bulk-action]", "include")
    page.click("[data-aicxa-bulk-apply]")
    page.wait_for_function("document.querySelector('[data-aicxa-row] .aicxa-pill') && document.querySelector('[data-aicxa-row] .aicxa-pill').textContent.trim()==='Indexed'", timeout=30000)
    check(counter(page, "excluded") == 0, "bulk 'Include again' reindexes the item")

    # Stop a running reindex (extraction slowed to make it interruptible).
    wp_option("aicxa_test_slow", "1")
    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-scanner")
    page.click('[data-aicxa-start="reindex"]')
    check(page.locator("[data-aicxa-confirm-dialog]").is_visible(), "Reindex website asks for confirmation")
    page.click("[data-aicxa-confirm-ok]")
    page.wait_for_selector("[data-aicxa-stop]:not([hidden])", timeout=20000)
    check(page.locator('[data-aicxa-start="full"]').is_disabled(), "scan buttons disabled while running")
    page.screenshot(path=f"{OUT}/scanner-running.png", full_page=False)
    page.click("[data-aicxa-stop]")
    page.click("[data-aicxa-confirm-ok]")
    check(wait_state(page, "Stopped", 30), "Stop scanning: state Stopped")
    wp_option("aicxa_test_slow", "")
    time.sleep(2)
    page.reload()
    check(counter(page, "queued") == 0, "after stop nothing is left waiting")
    check(page.locator("[data-aicxa-stop]").is_hidden(), "Stop button hidden after stop")

    # Scan selected content.
    page.click("[data-aicxa-open-select]")
    page.check('input[name="post_types"][value="service"]')
    page.click('[data-aicxa-select-form] button[value="scan"]')
    check(wait_state(page, "Completed"), "Scan selected content (Services) completes")

    # Dashboard reflects the knowledge base.
    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-dashboard")
    vals = dict(zip([t.strip() for t in page.locator(".aicxa-stat__label").all_inner_texts()], [t.strip() for t in page.locator(".aicxa-stat__value").all_inner_texts()]))
    check(vals.get("Indexed products") == "3" and vals.get("Indexed pages") == "16", f"dashboard: indexed pages {vals.get('Indexed pages')}, products {vals.get('Indexed products')}")
    page.screenshot(path=f"{OUT}/dashboard.png", full_page=True)

    # Mobile.
    m = browser.new_context(viewport={"width": 390, "height": 844}, storage_state=ctx.storage_state())
    mp = m.new_page()
    mp.goto(BASE + "/wp-admin/admin.php?page=aicxa-scanner")
    check(not mp.evaluate("document.querySelector('.aicxa-scanner__control').scrollWidth > document.querySelector('.aicxa-scanner__control').clientWidth + 1"), "scanner controls fit a 390px screen")
    mp.screenshot(path=f"{OUT}/scanner-mobile.png", full_page=False)
    browser.close()

plugin_errors = [e for e in errors if "page=aicxa-" in e.split(" :: ")[0]]
for e in plugin_errors: print("    ", e)
check(not plugin_errors, f"no JS console errors on plugin screens ({len(plugin_errors)})")
print(f"BROWSER {'PASS' if not fails else 'FAILED'} ({passes} passed, {fails} failed)")
sys.exit(1 if fails else 0)
