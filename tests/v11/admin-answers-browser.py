"""1.1 admin: structured automated replies in the conversation transcript; Related words setting.
Site: http://127.0.0.1:8082 with the hosting fixtures indexed."""
import json, subprocess, sys
from playwright.sync_api import sync_playwright
BASE = "http://127.0.0.1:8082"; passed = failed = 0
def check(c, l):
    global passed, failed
    print(("  PASS " if c else "  FAIL ") + l); passed += bool(c); failed += (not c)
def php(code):
    return subprocess.run(["php", "-r", "$_SERVER['HTTP_HOST']='127.0.0.1:8082'; $_SERVER['REMOTE_ADDR']='198.51.100.77'; require '/home/claude/sites/wpm2/wp-load.php'; " + code], capture_output=True, text=True).stdout.strip()
# A conversation with a structured reply, created through the public API.
conv = php("""global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_%aicxa\\\\_rl\\\\_%'");
$s=get_option('aicxa_settings'); $s['kb_answers']=true; $s['related_words']=''; update_option('aicxa_settings',$s);
$call=function($route,$body){ $r=new WP_REST_Request('POST','/aicxa/v1/chat/'.$route); foreach($body as $k=>$v){$r->set_param($k,$v);} return rest_do_request($r)->get_data(); };
$a=$call('session',array('page_url'=>home_url('/'))); $m=$call('message',array('visitor'=>$a['visitor'],'token'=>$a['token'],'message'=>'Can you explain the servers more in detail instead of showing the pages?'));
echo AICXA_Conversations::for_visitor($m['conversation'], (int) AICXA_Visitors::find_by_uuid($a['visitor'])->id)->id;""")
print("conversation:", repr(conv))
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"])
    page = b.new_page(viewport={"width": 1366, "height": 900}); errs = []
    page.on("pageerror", lambda e: errs.append(str(e)))
    page.goto(BASE + "/wp-login.php"); page.fill("#user_login", "admin"); page.fill("#user_pass", "admin-pass-123"); page.click("#wp-submit"); page.wait_for_load_state("networkidle")
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-conversations&conversation={conv}", wait_until="networkidle")
    body = page.locator(".aicxa-msg--bot .aicxa-msg__body").last
    check(body.locator(".aicxa-rt-h2").count() >= 1 and body.locator("li").count() >= 4, "transcript shows the automated reply with headings and lists")
    check("## " not in body.inner_text(), "no formatting markers in the transcript")
    check("Website content (local search)" in page.locator(".aicxa-msg--bot").last.inner_text(), "reply source labelled 'Website content (local search)'")
    page.screenshot(path="/home/claude/shots/v11/admin-transcript.png", full_page=True)
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-chat-widget", wait_until="networkidle")
    field = page.locator("textarea[name$='[related_words]']")
    check(field.count() == 1 and "Related words" in page.content(), "Chat Widget settings show the Related words field")
    field.fill("lawn, grass, turf\n<b>bad</b>, mower")
    page.locator("#submit, form.aicxa-settings button[type=submit]").first.click()
    page.wait_for_load_state("networkidle")
    saved = php("echo AICXA_Settings::get('related_words');")
    check(saved.startswith("lawn, grass, turf") and "<b>" not in saved, f"Related words saved and sanitised: {saved!r}")
    other = php("echo AICXA_Settings::get('kb_answers') ? 'on' : 'off';")
    check(other == "on", "saving the Chat tab keeps the other chat settings")
    php("$s=get_option('aicxa_settings'); $s['related_words']=''; update_option('aicxa_settings',$s);")
    check(not errs, "no JavaScript errors")
    b.close()
print(f"\nRESULT: {passed} passed, {failed} failed")
sys.exit(1 if failed else 0)
