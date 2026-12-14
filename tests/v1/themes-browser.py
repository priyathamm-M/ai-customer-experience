"""Widget smoke test across bundled themes (Chrome). Fixture site at 127.0.0.1:8082."""
import subprocess
from playwright.sync_api import sync_playwright
BASE = "http://127.0.0.1:8082"; passed = failed = 0
def check(c, l):
    global passed, failed
    print(("  PASS " if c else "  FAIL ") + l); passed += c; failed += (not c)
def php(code):
    return subprocess.run(["php", "-r", "$_SERVER['HTTP_HOST']='127.0.0.1:8082'; require '/home/claude/sites/wpm2/wp-load.php'; " + code], capture_output=True, text=True).stdout.strip()
S = "#aicxa-chat-root"
themes = ["twentytwentyfive", "twentytwentyfour", "twentytwentythree", "twentytwentyone", "twentytwenty", "twentyseventeen", "ipsum"]
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    for theme in themes:
        php(f"switch_theme('{theme}');")
        kind = php("echo wp_is_block_theme() ? 'block' : 'classic';")
        for vp, label in (({"width": 1366, "height": 850}, "desktop"), ({"width": 390, "height": 844}, "mobile")):
            ctx = b.new_context(viewport=vp); page = ctx.new_page(); errs = []
            page.on("pageerror", lambda e: errs.append(str(e)))
            page.goto(BASE + "/shipping-information/", wait_until="networkidle")
            ok = False
            try:
                page.wait_for_selector(S + " .launcher", state="visible", timeout=10000)
                lb = page.locator(S + " .launcher").bounding_box()
                page.locator(S + " .launcher").click()
                page.wait_for_selector(S + " .message--bot", timeout=10000)
                page.fill(S + " textarea.input", "Do you offer free shipping?")
                page.keyboard.press("Enter")
                page.wait_for_function("document.querySelector('#aicxa-chat-root').shadowRoot.querySelectorAll('.message--bot').length >= 2", timeout=10000)
                pb = page.locator(S + " .panel").bounding_box()
                inside = pb["x"] >= 0 and pb["y"] >= 0 and pb["x"] + pb["width"] <= vp["width"] + 1 and pb["y"] + pb["height"] <= vp["height"] + 1
                ok = lb["width"] == 60 and inside and not errs
                if label == "desktop":
                    page.screenshot(path=f"/home/claude/shots/v1/theme-{theme}.png")
            except Exception as e:
                print("    ", str(e)[:150])
            check(ok, f"{theme} ({kind} theme), {label}: launcher, chat window inside the screen, reply received")
            ctx.close()
    b.close()
php("switch_theme('ipsum');")
print(f"THEMES {'PASS' if not failed else 'FAILED'} ({passed} passed, {failed} failed)")
