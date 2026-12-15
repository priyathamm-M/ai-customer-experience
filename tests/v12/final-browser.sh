#!/bin/bash
# HTTP and browser suites against rc12/ai-customer-experience.zip. Suites written for 1.1 run with
# "Ask for visitor details before chatting" off; the 1.2 suites run with it on (the default).
cd /home/claude; Z=rc12/ai-customer-experience.zip; O=/tmp/final-v12; mkdir -p $O
cnt(){ echo "$(grep -c '  PASS' $1) passed, $(grep -c '  FAIL' $1) failed"; }
limits(){ php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \"\\_transient\\_%aicxa\\_rl\\_%\"");' 2>/dev/null; }
scan(){ php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; AICXA_Content_Scanner::start("full"); for($i=0;$i<60;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r["more"])) break; }' 2>/dev/null; }
off(){ tests/v12/require-details.sh sites/wpm2 127.0.0.1:8082 off; }
pkill -f "php -S 127.0.0.1:8082"; sleep 1; (cd sites/wpm2 && PHP_CLI_SERVER_WORKERS=4 setsid nohup php -S 127.0.0.1:8082 </dev/null >/tmp/web-8082.log 2>&1 &); sleep 2
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; off; : > /tmp/wp-debug-wpm2.log
php tests/v1/admin.php sites/wpm2 > $O/admin.log 2>&1; echo "== admin over HTTP: $(cnt $O/admin.log)"; grep "  FAIL" $O/admin.log | head -3
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; off; scan
for e in chromium firefox webkit; do limits; python3 tests/v1/widget-browser.py $e > $O/widget-$e.log 2>&1; echo "== widget $e (details off): $(cnt $O/widget-$e.log)"; grep "  FAIL" $O/widget-$e.log | head -3; done
limits; python3 tests/v12/admin-browser.py > $O/admin-browser.log 2>&1; echo "== admin screens (Chrome): $(cnt $O/admin-browser.log)"; grep "  FAIL" $O/admin-browser.log | head -3
off; limits; python3 tests/v1/themes-browser.py > $O/themes.log 2>&1; echo "== themes (details off): $(cnt $O/themes.log)"; grep "  FAIL" $O/themes.log | head -3
php tests/v11/fixtures-hosting.php sites/wpm2 >/dev/null 2>&1; off
for e in chromium firefox webkit; do limits; python3 tests/v11/answers-browser.py $e > $O/answers-$e.log 2>&1; echo "== structured answers $e (details off): $(cnt $O/answers-$e.log)"; grep "  FAIL" $O/answers-$e.log | head -3; done
limits; python3 tests/v11/admin-answers-browser.py > $O/admin-answers.log 2>&1; echo "== admin transcript + Related words: $(cnt $O/admin-answers.log)"; grep "  FAIL" $O/admin-answers.log | head -3
echo "plugin entries in debug log (1.1 suites): $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; scan; : > /tmp/wp-debug-wpm2.log
for e in chromium firefox webkit; do limits; python3 tests/v12/details-browser.py $e > $O/details-$e.log 2>&1; echo "== 1.2 visitor details journey $e: $(cnt $O/details-$e.log)"; grep "  FAIL" $O/details-$e.log | head -3; done
limits; python3 tests/v12/details-admin-browser.py > $O/details-admin.log 2>&1; echo "== 1.2 details in WordPress Admin: $(cnt $O/details-admin.log)"; grep "  FAIL" $O/details-admin.log | head -3
echo "plugin entries in debug log (1.2 suites): $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
