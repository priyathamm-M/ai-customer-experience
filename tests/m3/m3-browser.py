"""Milestone 3 browser tests: Knowledge Base screens on the fixture site (WooCommerce + Elementor)."""
import os, sys, re, subprocess, time
from playwright.sync_api import sync_playwright

BASE = "http://127.0.0.1:8082"
KB = BASE + "/wp-admin/admin.php?page=aicxa-knowledge"
OUT = "/home/claude/shots/m3"
os.makedirs(OUT, exist_ok=True)
fails = passes = 0
errors = []

def check(cond, label):
    global fails, passes
    print(("  PASS " if cond else "  FAIL ") + label)
    if cond: passes += 1
    else: fails += 1

def php(code):
    full = '$_SERVER["HTTP_HOST"]="127.0.0.1:8082";$_SERVER["REQUEST_URI"]="/";require "/home/claude/sites/wpm2/wp-load.php";' + code
    return subprocess.run(["php", "-r", full], capture_output=True, text=True).stdout.strip()

def stat(page, key):
    return page.locator(f'[data-aicxa-stat="{key}"]').inner_text().strip()

def rows(page):
    return page.locator("[data-aicxa-kb-row]").count()

def notice(page):
    return " ".join(page.locator(".aicxa-notice").all_inner_texts())

php('delete_transient("_wc_activation_redirect"); update_option("woocommerce_onboarding_profile", array("skipped"=>true));')  # WooCommerce's one-time redirect to its setup wizard
ids = dict(x.split("=") for x in php('foreach(get_option("aicxa_fixture_ids") as $k=>$v) echo "$k=$v\n";').splitlines())
rec = lambda key: php(f'echo AICXA_Knowledge_Base::find_by_post({ids[key]})->id;')

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    ctx = browser.new_context(viewport={"width": 1440, "height": 1000})
    page = ctx.new_page()
    page.on("console", lambda m: errors.append(f"{page.url} :: {m.text}") if m.type == "error" else None)
    page.on("pageerror", lambda e: errors.append(f"{page.url} :: {e}"))
    page.goto(BASE + "/wp-login.php")
    page.fill("#user_login", "admin"); page.fill("#user_pass", "admin-pass-123"); page.click("#wp-submit")
    page.wait_for_load_state("networkidle")

    # Dashboard.
    page.goto(KB)
    expected = {"total-records": "19", "published-pages": "12", "published-posts": "3", "woocommerce-products": "3",
                "custom-post-types": "1", "elementor-content": "5", "faq-content": "4", "excluded": "0",
                "needs-review-or-reindex": "1", "manually-edited": "0"}
    got = {k: stat(page, k) for k in expected}
    check(got == expected, f"dashboard cards show database counts {got}")
    check(stat(page, "last-indexed") not in ("", "Never"), "last indexing date shown: " + stat(page, "last-indexed"))
    check(page.locator(".aicxa-nav__link.is-active", has_text="Knowledge Base").count() == 1 and page.locator(".aicxa-nav__link", has_text="Knowledge Base").locator(".aicxa-nav__soon").count() == 0, "Knowledge Base no longer marked 'Soon'")
    page.screenshot(path=f"{OUT}/kb-dashboard.png", full_page=True)
    page.click("a.aicxa-stat--link:has-text('WooCommerce products')")
    page.wait_for_load_state("networkidle")
    check("content_type=product" in page.url and rows(page) == 3, "products card opens the list filtered to 3 products")

    # Search.
    page.goto(KB)
    page.fill("#aicxa-kb-s", "Chocolate"); page.select_option("#aicxa-kb-in", "title"); page.click(".aicxa-filters--kb button.button-primary")
    page.wait_for_load_state("networkidle")
    check(rows(page) == 1 and "Chocolate Truffle Cake" in page.locator("[data-aicxa-kb-row]").inner_text(), "title search via the form")
    page.fill("#aicxa-kb-s", "CAKE-001"); page.select_option("#aicxa-kb-in", "sku"); page.click(".aicxa-filters--kb button.button-primary")
    page.wait_for_load_state("networkidle")
    check(rows(page) == 1, "SKU search via the form")
    page.fill("#aicxa-kb-s", "Licensed plumbers"); page.select_option("#aicxa-kb-in", "content"); page.click(".aicxa-filters--kb button.button-primary")
    page.wait_for_load_state("networkidle")
    check(rows(page) == 1 and "Elementor Services Page" in page.locator("[data-aicxa-kb-row]").inner_text(), "content search via the form")

    # Filters, sorting, pagination.
    page.goto(KB); page.select_option("select[name=role]", "faq"); page.click("text=Apply filters"); page.wait_for_load_state("networkidle")
    check(rows(page) == 4, "role filter FAQ: 4")
    page.goto(KB); page.select_option("select[name=extractor]", "elementor"); page.select_option("select[name=kb_status]", "indexed"); page.click("text=Apply filters"); page.wait_for_load_state("networkidle")
    check(rows(page) == 5, "Elementor + Indexed filters combined: 5")
    page.goto(KB); page.select_option("select[name=kb_status]", "failed"); page.click("text=Apply filters"); page.wait_for_load_state("networkidle")
    check(rows(page) == 1, "status filter Failed: 1")
    page.goto(KB + "&per_page=10")
    page.click("th a.aicxa-sort:has-text('Title')"); page.wait_for_load_state("networkidle")
    first_titles = [t.strip() for t in page.locator(".aicxa-kb-title").all_inner_texts()]
    check(first_titles == sorted(first_titles, key=str.lower) and rows(page) == 10, f"sort by title ascending, 10 per page (first: {first_titles[0]})")
    page.click("th a.aicxa-sort:has-text('Title')"); page.wait_for_load_state("networkidle")
    desc_first = page.locator(".aicxa-kb-title").first.inner_text().strip()
    check(desc_first.lower() >= first_titles[-1].lower(), f"clicking again sorts descending (first: {desc_first})")
    page.click(".aicxa-pagination a.next"); page.wait_for_load_state("networkidle")
    check(rows(page) == 9 and "paged=2" in page.url, "pagination: page 2 shows the remaining 9")
    page.goto(KB); page.click("th a.aicxa-sort:has-text('Last modified')"); page.wait_for_load_state("networkidle")
    check("orderby=source_modified" in page.url, "sort by last modified")

    # Product record (simple) and variable product.
    page.goto(KB + "&record=" + rec("product_simple"))
    prod = page.locator("[data-aicxa-product]").inner_text()
    check("CAKE-001" in prod and "Chocolate Truffle Cake" in page.locator("[data-aicxa-record-title]").inner_text(), "product record: name and SKU")
    check(all(page.locator(f'[data-aicxa-field="{f}"]').count() == 1 for f in ["permalink", "images", "sku", "price", "regular_price", "sale_price", "price_text", "stock_status", "categories", "tags", "attributes", "short_description", "description"]), "product record lists every product field")
    check("No product image is set" in page.locator('[data-aicxa-field="images"]').inner_text(), "missing image explained instead of omitted")
    check("1200" in page.locator('[data-aicxa-field="regular_price"]').inner_text() and "999" in page.locator('[data-aicxa-field="sale_price"]').inner_text(), "regular and sale price shown")
    check("Not applicable" in prod, "variations: not applicable for a simple product")
    page.screenshot(path=f"{OUT}/kb-product.png", full_page=True)
    page.goto(KB + "&record=" + rec("product_variable"))
    check(page.locator("[data-aicxa-variations] tbody tr").count() == 2, "variable product: 2 variations listed")
    page.screenshot(path=f"{OUT}/kb-variable-product.png", full_page=True)

    # Edit, preserve, restore (normal page).
    about = KB + "&record=" + rec("gutenberg")
    page.goto(about)
    page.fill("#aicxa-kb-title", "About Us — edited")
    page.fill("#aicxa-kb-content", "## Our Story\n\nWe are a family-run bakery.\n\n- Custom cakes")
    page.click("[data-aicxa-kb-save]"); page.wait_for_load_state("networkidle")
    check("Changes saved" in notice(page) and page.locator('[data-aicxa-badge="edited"]').count() == 1, "save edits: success notice and 'Manually edited' badge")
    check("family-run bakery" in page.locator("[data-aicxa-effective]").inner_text() and "small bakery" in page.locator("[data-aicxa-original]").inner_text(), "content in use shows edits; original scanner text unchanged")
    check(page.locator('[data-aicxa-chunk-source="manual"]').count() >= 1, "chunks rebuilt from edited content")
    page.screenshot(path=f"{OUT}/kb-record-edited.png", full_page=True)
    page.click("a[data-aicxa-record-action='reindex']"); page.wait_for_load_state("networkidle")
    check("About Us — edited" in page.locator("[data-aicxa-record-title]").inner_text(), "reindex from the record screen keeps edits")
    page.click("button[name=restore][value=title]"); page.wait_for_load_state("networkidle")
    check("About Our Company" in page.locator("[data-aicxa-record-title]").inner_text() and "family-run" in page.locator("[data-aicxa-effective]").inner_text(), "restore original title; text edit kept")
    page.once("dialog", lambda d: d.dismiss())
    page.click("button[name=restore][value=all]")
    time.sleep(0.5)
    check(page.locator('[data-aicxa-badge="edited"]').count() == 1, "'Restore all' cancelled in the confirmation dialog: nothing changed")
    page.once("dialog", lambda d: d.accept())
    page.click("button[name=restore][value=all]"); page.wait_for_load_state("networkidle")
    check(page.locator('[data-aicxa-badge="edited"]').count() == 0 and "small bakery" in page.locator("[data-aicxa-effective]").inner_text(), "'Restore all' confirmed: scanner content in use again")

    # Product field override and variation exclusion.
    page.goto(KB + "&record=" + rec("product_simple"))
    page.fill("#aicxa-kb-p-price-text", "$899 this week")
    page.click("[data-aicxa-kb-save]"); page.wait_for_load_state("networkidle")
    check("$899 this week" in page.locator('[data-aicxa-field="price_text"]').inner_text() and "Edited" in page.locator('[data-aicxa-field="price_text"]').inner_text() and "Price: $899 this week" in page.locator("[data-aicxa-effective]").inner_text(), "product price override shown as edited and used in content")
    page.goto(KB + "&record=" + rec("product_variable"))
    page.locator("input[name='kb_variations_included[]']").first.uncheck()
    page.click("[data-aicxa-kb-save]"); page.wait_for_load_state("networkidle")
    check(page.locator("[data-aicxa-variations] .aicxa-pill--excluded").count() == 1, "variation excluded via checkbox")

    # Exclude / restore from the record screen.
    page.goto(about)
    page.once("dialog", lambda d: d.accept())
    page.click("a[data-aicxa-record-action='exclude']"); page.wait_for_load_state("networkidle")
    check(page.locator('[data-aicxa-badge="excluded"]').count() == 1 and page.locator('[data-aicxa-retrievable="0"]').count() == 1 and "small bakery" in page.locator("[data-aicxa-original]").inner_text(), "exclude: badge Excluded, not retrievable, data kept")
    page.click("a[data-aicxa-record-action='include']"); page.wait_for_load_state("networkidle")
    check(page.locator('[data-aicxa-badge="included"]').count() == 1 and page.locator('[data-aicxa-retrievable="1"]').count() == 1, "restore: included and retrievable again")

    # Bulk actions.
    page.goto(KB + "&content_type=post")
    page.locator("[data-aicxa-kb-check]").nth(0).check(); page.locator("[data-aicxa-kb-check]").nth(1).check()
    page.select_option("select[name=bulk_action]", "exclude")
    page.once("dialog", lambda d: d.accept())
    page.click("[data-aicxa-kb-apply]"); page.wait_for_load_state("networkidle")
    check("2 records excluded" in notice(page), "bulk exclude 2 selected posts")
    page.goto(KB + "&inclusion=excluded")
    check(rows(page) == 2, "excluded filter shows them")
    page.check("[data-aicxa-select-all-matching]")
    page.select_option("select[name=bulk_action]", "include")
    msgs = []
    page.once("dialog", lambda d: (msgs.append(d.message), d.accept()))
    page.click("[data-aicxa-kb-apply]"); page.wait_for_load_state("networkidle")
    check("2 records included" in notice(page) and msgs and "every record matching" in msgs[0], "bulk include 'all matching' with explicit confirmation")

    # Delete (cancel, then confirm).
    page.goto(KB + "&s=Website+Design&search_in=title")
    page.once("dialog", lambda d: d.dismiss())
    page.click("[data-aicxa-kb-row] a.aicxa-link-danger"); time.sleep(0.5)
    check(rows(page) == 1, "delete cancelled in dialog: record still there")
    page.once("dialog", lambda d: d.accept())
    page.click("[data-aicxa-kb-row] a.aicxa-link-danger"); page.wait_for_load_state("networkidle")
    check("record deleted" in notice(page) and php(f'echo get_post_status({ids["service"]});') == "publish", "delete confirmed: KB record removed, WordPress post still published")

    # Tampered nonce.
    page.goto(about)
    page.evaluate("document.querySelector('[data-aicxa-kb-edit] input[name=_wpnonce]').value='bad'")
    page.fill("#aicxa-kb-title", "Should not save")
    page.click("[data-aicxa-kb-save]"); page.wait_for_load_state("networkidle")
    check("link you followed has expired" in page.content(), "save with tampered nonce rejected")
    check(php(f'echo AICXA_Knowledge_Base::find_by_post({ids["gutenberg"]})->manual_title;') == "", "nothing saved")

    # Mobile.
    m = browser.new_context(viewport={"width": 390, "height": 844}, storage_state=ctx.storage_state())
    mp = m.new_page()
    mp.goto(KB)
    mp.screenshot(path=f"{OUT}/kb-mobile.png", full_page=False)
    check(not mp.evaluate("document.querySelector('.aicxa-kb-stats').scrollWidth > document.querySelector('.aicxa-kb-stats').clientWidth + 1"), "dashboard cards fit a 390px screen")
    m.close()

    # Editor cannot reach the Knowledge Base.
    php('if(!get_user_by("login","kbeditor")) wp_insert_user(array("user_login"=>"kbeditor","user_pass"=>"ed-pass-123","role"=>"editor","user_email"=>"kbed@example.test"));')
    e = browser.new_context(); ep = e.new_page()
    ep.goto(BASE + "/wp-login.php"); ep.fill("#user_login", "kbeditor"); ep.fill("#user_pass", "ed-pass-123"); ep.click("#wp-submit"); ep.wait_for_load_state("networkidle")
    resp = ep.goto(KB)
    check(resp.status == 403 or "not allowed" in ep.content(), f"editor opening the Knowledge Base is refused (HTTP {resp.status})")
    ep.goto(BASE + "/wp-admin/")
    check(ep.locator("#adminmenu a[href*='aicxa-']").count() == 0, "editor sees no plugin menu")
    e.close()
    browser.close()

plugin_errors = [x for x in errors if "page=aicxa-" in x.split(" :: ")[0]]
for x in plugin_errors: print("    ", x)
check(not plugin_errors, f"no JS console errors on plugin screens ({len(plugin_errors)})")
print(f"BROWSER {'PASS' if not fails else 'FAILED'} ({passes} passed, {fails} failed)")
sys.exit(1 if fails else 0)
