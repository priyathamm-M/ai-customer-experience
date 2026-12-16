#!/bin/bash
# 1.1.0 (published release asset) with chat data -> 1.3.0 -> rollback to 1.1.0 -> 1.3.0.
cd /home/claude; P=${PHP:-php}; OLD=rc11/ai-customer-experience-release.zip; NEW=${1:-rc14/ai-customer-experience.zip}
PHP=$P tests/m3/m2-reset.sh $OLD >/dev/null 2>&1
$P -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; AICXA_Content_Scanner::start("full"); for($i=0;$i<60;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r["more"])) break; }' 2>/dev/null
: > /tmp/wp-debug-wpm2.log
$P tests/v14/regression/upgrade-11.php sites/wpm2 before 2>&1 | grep -v sendmail
$P tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-11.php sites/wpm2 after 2>&1 | grep -v sendmail
echo "--- rollback to 1.1.0 and upgrade again"
$P tests/m3/zip-overwrite.php sites/wpm2 $OLD 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-11.php sites/wpm2 rolledback 2>&1 | grep -v sendmail
$P tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-11.php sites/wpm2 reupgraded 2>&1 | grep -v sendmail
echo "plugin entries in debug log: $(grep -c 'ai-customer-experience' /tmp/wp-debug-wpm2.log)"
