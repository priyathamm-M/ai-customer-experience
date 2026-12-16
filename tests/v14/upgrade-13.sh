#!/bin/bash
# 1.3.0 with data -> 1.4.0 -> rollback to 1.3.0 -> 1.4.0. Usage: upgrade-13.sh <1.3.0 zip> <1.4.0 zip>
cd /home/claude; P=${PHP:-php}; OLD=${1:-rc13/ai-customer-experience.zip}; NEW=${2:-rc14/ai-customer-experience.zip}; T=ai-customer-experience/tests/v14
PHP=$P tests/m3/m2-reset.sh $OLD >/dev/null 2>&1
$P tests/v11/fixtures-hosting.php sites/wpm2 >/dev/null 2>&1
$P -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; AICXA_Content_Scanner::start("full"); for($i=0;$i<60;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r["more"])) break; }' 2>/dev/null
: > /tmp/wp-debug-wpm2.log
$P $T/upgrade-13.php sites/wpm2 before 2>&1 | grep -v sendmail
$P -d disable_functions=fsockopen tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P $T/upgrade-13.php sites/wpm2 after 2>&1 | grep -v sendmail
echo "--- rollback to 1.3.0 and upgrade again"
$P tests/m3/zip-overwrite.php sites/wpm2 $OLD 2>&1 | grep -E "PASS|FAIL"
$P $T/upgrade-13.php sites/wpm2 rolledback 2>&1 | grep -v sendmail
$P tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P $T/upgrade-13.php sites/wpm2 reupgraded 2>&1 | grep -v sendmail
echo "plugin entries in debug log: $(grep -c 'ai-customer-experience' /tmp/wp-debug-wpm2.log)"
