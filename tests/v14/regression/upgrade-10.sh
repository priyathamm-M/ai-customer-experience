#!/bin/bash
# 1.0.0 fixture site with chat data, then "Replace current with uploaded" with the 1.1.0 ZIP.
cd /home/claude; P=${PHP:-php}; OLD=rc/ai-customer-experience.zip; NEW=${1:-rc14/ai-customer-experience.zip}
PHP=$P tests/m3/m2-reset.sh $OLD >/dev/null 2>&1
for i in $(seq 1 10); do $P -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; $r=AICXA_Content_Scanner::run_batch(20); echo $r["more"]?1:0;' 2>/dev/null | grep -q 1 || break; done
: > /tmp/wp-debug-wpm2.log
$P tests/v14/regression/upgrade-10.php sites/wpm2 before 2>&1 | grep -v sendmail
$P tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-10.php sites/wpm2 after 2>&1 | grep -v sendmail
echo "--- rollback to 1.0.0 and upgrade again"
$P tests/m3/zip-overwrite.php sites/wpm2 $OLD 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-10.php sites/wpm2 rolledback 2>&1 | grep -v sendmail
$P tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-10.php sites/wpm2 reupgraded 2>&1 | grep -v sendmail
echo "plugin entries in debug log: $(grep -c 'ai-customer-experience' /tmp/wp-debug-wpm2.log)"; grep 'ai-customer-experience' /tmp/wp-debug-wpm2.log | head -5
