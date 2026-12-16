#!/bin/bash
# HTTP and browser suites against rc14/ai-customer-experience.zip. Suites written for 1.1 run with
# "Ask for visitor details before chatting" off; the 1.2 suites run with it on (the default).
cd /home/claude; Z=rc14/ai-customer-experience.zip; O=/tmp/final-v14; mkdir -p $O
cnt(){ echo "$(grep -c '  PASS' $1) passed, $(grep -c '  FAIL' $1) failed"; }
limits(){ php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \"\\_transient\\_%aicxa\\_rl\\_%\"");' 2>/dev/null; }
scan(){ php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; AICXA_Content_Scanner::start("full"); for($i=0;$i<60;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r["more"])) break; }' 2>/dev/null; }
off(){ tests/v14/regression/require-details.sh sites/wpm2 127.0.0.1:8082 off; }
pkill -f "php -S 127.0.0.1:8082"; sleep 1; (cd sites/wpm2 && PHP_CLI_SERVER_WORKERS=4 setsid nohup php -S 127.0.0.1:8082 </dev/null >/tmp/web-8082.log 2>&1 &); sleep 2
pgrep -f 'php -S 127.0.0.1:8072' >/dev/null || (cd sites/wp72 && PHP_CLI_SERVER_WORKERS=4 setsid nohup php -S 127.0.0.1:8072 </dev/null >/tmp/web-8072.log 2>&1 &); sleep 1
# Second site (admin-browser.py: Plugins screen and updater): fresh WP 7.2 with the 1.3.0 ZIP active.
tests/m3/reset.sh wp72 8072 >/dev/null 2>&1; rm -rf sites/wp72/wp-content/plugins/ai-customer-experience; unzip -q -o $Z -d sites/wp72/wp-content/plugins/
php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8072"; $_SERVER["REQUEST_URI"]="/"; require "/home/claude/sites/wp72/wp-load.php"; require_once ABSPATH."wp-admin/includes/plugin.php"; wp_set_current_user(1); $r=activate_plugin("ai-customer-experience/ai-customer-experience.php"); echo "wp72: ", is_wp_error($r)?$r->get_error_message():"1.3.0 active", "\n";' 2>/dev/null
pgrep -f 'php -S 127.0.0.1:8072' >/dev/null || (cd sites/wp72 && PHP_CLI_SERVER_WORKERS=4 setsid nohup php -S 127.0.0.1:8072 </dev/null >/tmp/web-8072.log 2>&1 &); sleep 1
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; off; : > /tmp/wp-debug-wpm2.log
php tests/v1/admin.php sites/wpm2 > $O/admin.log 2>&1; echo "== admin over HTTP: $(cnt $O/admin.log)"; grep "  FAIL" $O/admin.log | head -3
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; off; scan
for e in chromium firefox webkit; do limits; python3 tests/v14/regression/widget-browser.py $e > $O/widget-$e.log 2>&1; echo "== widget $e (details off): $(cnt $O/widget-$e.log)"; grep "  FAIL" $O/widget-$e.log | head -3; done
limits; python3 tests/v14/regression/admin-browser.py > $O/admin-browser.log 2>&1; echo "== admin screens (Chrome): $(cnt $O/admin-browser.log)"; grep "  FAIL" $O/admin-browser.log | head -3
off; limits; python3 tests/v1/themes-browser.py > $O/themes.log 2>&1; echo "== themes (details off): $(cnt $O/themes.log)"; grep "  FAIL" $O/themes.log | head -3
php tests/v11/fixtures-hosting.php sites/wpm2 >/dev/null 2>&1; off
for e in chromium firefox webkit; do limits; python3 tests/v14/regression/answers-browser.py $e > $O/answers-$e.log 2>&1; echo "== structured answers $e (details off): $(cnt $O/answers-$e.log)"; grep "  FAIL" $O/answers-$e.log | head -3; done
limits; python3 tests/v11/admin-answers-browser.py > $O/admin-answers.log 2>&1; echo "== admin transcript + Related words: $(cnt $O/admin-answers.log)"; grep "  FAIL" $O/admin-answers.log | head -3
echo "plugin entries in debug log (1.1 suites): $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"; grep ai-customer-experience /tmp/wp-debug-wpm2.log | sort | uniq -c | head -5
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; scan; : > /tmp/wp-debug-wpm2.log
for e in chromium firefox webkit; do limits; python3 tests/v14/regression/details-browser.py $e > $O/details-$e.log 2>&1; echo "== 1.2 visitor details journey $e: $(cnt $O/details-$e.log)"; grep "  FAIL" $O/details-$e.log | head -3; done
limits; python3 tests/v14/regression/details-admin-browser.py > $O/details-admin.log 2>&1; echo "== 1.2 details in WordPress Admin: $(cnt $O/details-admin.log)"; grep "  FAIL" $O/details-admin.log | head -3
echo "plugin entries in debug log (1.2 suites): $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
cp tests/v14/regression/footer-mu-plugin.php sites/wpm2/wp-content/mu-plugins/v13-footer.php
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; scan; php tests/v14/regression/feedback.php sites/wpm2 >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log; mkdir -p /tmp/v14r-shots
for e in chromium firefox webkit; do limits; python3 tests/v14/regression/feedback-browser.py $e > $O/feedback-$e.log 2>&1; echo "== 1.3 client feedback in the widget $e: $(cnt $O/feedback-$e.log)"; grep "  FAIL" $O/feedback-$e.log | head -3; done
echo "plugin entries in debug log (1.3 suites): $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
