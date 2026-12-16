"""1.2: details collected before chatting, as seen in WordPress Admin (Chrome)."""
import subprocess, sys
from playwright.sync_api import sync_playwright
BASE = "http://127.0.0.1:8082"; passed = failed = 0
def check(c, l):
    global passed, failed
    print(("  PASS " if c else "  FAIL ") + l); passed += bool(c); failed += (not c)
def php(code):
    return subprocess.run(["php", "-r", "$_SERVER['HTTP_HOST']='127.0.0.1:8082'; $_SERVER['REMOTE_ADDR']='198.51.100.140'; require '/home/claude/sites/wpm2/wp-load.php'; " + code], capture_output=True, text=True).stdout.strip()
vid = php("""global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\\\_transient\\\\_%aicxa\\\\_rl\\\\_%'");
$s=get_option('aicxa_settings'); $s['require_details']=true; $s['contact_require_consent']=false; update_option('aicxa_settings',$s);
$call=function($r,$b){ $q=new WP_REST_Request('POST','/aicxa/v1/chat/'.$r); foreach($b as $k=>$v){$q->set_param($k,$v);} return rest_do_request($q)->get_data(); };
$a=$call('session',array('page_url'=>home_url('/'))); $c=array('visitor'=>$a['visitor'],'token'=>$a['token']);
$d=$call('details',$c+array('name'=>'Admin View Test','email'=>'admin.view@example.com','phone'=>'402-555-0177'));
$call('message',$c+array('conversation'=>$d['conversation'],'message'=>'Do you work weekends?'));
$v=AICXA_Visitors::find_by_uuid($a['visitor']); echo $v->id;""")
xss = php("""global $wpdb; $wpdb->insert($wpdb->prefix.'aicxa_visitors', array('visitor_uuid'=>wp_generate_uuid4(),'token_hash'=>hash('sha256','x'.mt_rand()),'name'=>'<script>window.__adminxss=1</script>Legacy','email'=>'legacy@example.com','phone'=>'<b>555</b>','lead_status'=>'new','lead_source'=>'contact_form','lead_at'=>current_time('mysql',1),'first_seen'=>current_time('mysql',1),'last_seen'=>current_time('mysql',1),'created_at'=>current_time('mysql',1),'updated_at'=>current_time('mysql',1))); echo $wpdb->insert_id;""")
with sync_playwright() as p:
    b = p.chromium.launch(executable_path="/usr/bin/google-chrome", args=["--no-sandbox"]); page = b.new_page(viewport={"width": 1366, "height": 900}); errs = []
    page.on("pageerror", lambda e: errs.append(str(e)))
    page.goto(BASE + "/wp-login.php"); page.fill("#user_login", "admin"); page.fill("#user_pass", "admin-pass-123"); page.click("#wp-submit"); page.wait_for_load_state("networkidle")
    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-visitors&s=Admin+View+Test", wait_until="networkidle")
    row = page.locator("tr", has_text="Admin View Test").first.inner_text()
    check("Admin View Test" in row and "admin.view@example.com" in row and "402-555-0177" in row and "New" in row, "Visitors & Leads list: name, email, phone and lead status")
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-visitors&visitor={vid}", wait_until="networkidle")
    body = page.locator("#wpbody-content").inner_text()
    check("Details form before chatting" in body, "visitor page: lead source 'Details form before chatting'")
    check("Entered details before chatting" in body, "visitor page: activity shows the details step")
    link = page.locator("#wpbody-content a[href*='aicxa-conversations'][href*='conversation=']").first
    check(link.count() == 1, "visitor page: the conversation is listed and linked")
    link.click(); page.wait_for_load_state("networkidle")
    t = page.locator("#wpbody-content").inner_text()
    check("Details entered before chatting." in t and "admin.view@example.com" in t and "Do you work weekends?" in t and "Saturday" in t, "conversation transcript: details first, then the questions and answers")
    page.goto(f"{BASE}/wp-admin/admin.php?page=aicxa-visitors&visitor={xss}", wait_until="networkidle")
    check(page.evaluate("window.__adminxss || 0") == 0 and "<script>" in page.locator("#wpbody-content").inner_text() and page.locator("#wpbody-content b:text('555')").count() == 0, "stored markup in visitor details is shown as text in admin (escaped)")
    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-chat-widget", wait_until="networkidle")
    check(page.locator("input[name$='[require_details]']").count() == 1 and page.locator("textarea[name$='[details_intro]']").count() == 1, "Chat Widget settings: 'Ask for visitor details before chatting' and the intro text")
    page.goto(BASE + "/wp-admin/admin.php?page=aicxa-analytics", wait_until="networkidle")
    check("Details entered before chatting" in page.locator("#wpbody-content").inner_text(), "Analytics shows 'Details entered before chatting'")
    check(not errs, "no JavaScript errors")
    b.close()
php("global $wpdb; $wpdb->delete($wpdb->prefix.'aicxa_visitors', array('id'=>%s));" % xss)
print(f"\nRESULT: {passed} passed, {failed} failed"); sys.exit(1 if failed else 0)
