#!/bin/bash
# HTTP and browser suites against rc11/ai-customer-experience.zip. The php -S servers are
# restarted first so no OPcache from an earlier build is used.
cd /home/claude; Z=rc11/ai-customer-experience.zip; O=/tmp/final-v11; mkdir -p $O
cnt(){ echo "$(grep -c '  PASS' $1) passed, $(grep -c '  FAIL' $1) failed"; }
limits(){ php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; global $wpdb; $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \"\\_transient\\_%aicxa\\_rl\\_%\"");' 2>/dev/null; }
scan(){ php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; AICXA_Content_Scanner::start("full"); for($i=0;$i<60;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r["more"])) break; }' 2>/dev/null; }
tools/restart-web.sh
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log
php tests/v1/admin.php sites/wpm2 > $O/admin.log 2>&1; echo "== admin over HTTP: $(cnt $O/admin.log)"; grep "  FAIL" $O/admin.log | head -3
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; scan
for e in chromium firefox webkit; do limits; python3 tests/v1/widget-browser.py $e > $O/widget-$e.log 2>&1; echo "== widget $e: $(cnt $O/widget-$e.log)"; grep "  FAIL" $O/widget-$e.log | head -3; done
limits; python3 tests/v11/admin-browser.py > $O/admin-browser.log 2>&1; echo "== admin screens (Chrome): $(cnt $O/admin-browser.log)"; grep "  FAIL" $O/admin-browser.log | head -3
limits; python3 tests/v1/themes-browser.py > $O/themes.log 2>&1; echo "== themes: $(cnt $O/themes.log)"; grep "  FAIL" $O/themes.log | head -3
php tests/v11/fixtures-hosting.php sites/wpm2 >/dev/null 2>&1
for e in chromium firefox webkit; do limits; python3 tests/v11/answers-browser.py $e > $O/answers-$e.log 2>&1; echo "== structured answers $e: $(cnt $O/answers-$e.log)"; grep "  FAIL" $O/answers-$e.log | head -3; done
limits; python3 tests/v11/admin-answers-browser.py > $O/admin-answers.log 2>&1; echo "== admin transcript + Related words: $(cnt $O/admin-answers.log)"; grep "  FAIL" $O/admin-answers.log | head -3
echo "plugin entries in debug log: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"; grep "ai-customer-experience" /tmp/wp-debug-wpm2.log | head -3
