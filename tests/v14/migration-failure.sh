#!/bin/bash
# Failed CREATE TABLE during 1.3.0 -> 1.4.0, retry; uninstall keeping / deleting data.
cd /home/claude; P=${PHP:-php}; OLD=${1:-rc13/ai-customer-experience.zip}; NEW=${2:-rc14/ai-customer-experience.zip}; T=ai-customer-experience/tests/v14
PHP=$P tests/m3/m2-reset.sh $OLD >/dev/null 2>&1; $P tests/v11/fixtures-hosting.php sites/wpm2 >/dev/null 2>&1
$P -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; AICXA_Content_Scanner::start("full"); for($i=0;$i<60;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r["more"])) break; }' 2>/dev/null
: > /tmp/wp-debug-wpm2.log
$P $T/migration-failure.php sites/wpm2 block 2>&1 | grep -E "PASS|FAIL|RESULT"
$P tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P $T/migration-failure.php sites/wpm2 blocked 2>&1 | grep -E "PASS|FAIL|RESULT"
$P $T/migration-failure.php sites/wpm2 unblock 2>&1 | grep -E "PASS|FAIL|RESULT"
echo "--- uninstall, keep data"
$P $T/migration-failure.php sites/wpm2 uninstall-keep 2>&1 | grep -E "PASS|FAIL|RESULT"
echo "--- reinstall 1.4.0 over kept data, then uninstall deleting data"
PHP=$P tests/m3/m2-reset.sh $NEW >/dev/null 2>&1
$P $T/migration-failure.php sites/wpm2 uninstall-delete 2>&1 | grep -E "PASS|FAIL|RESULT"
echo "plugin entries in debug log: $(grep -c 'ai-customer-experience' /tmp/wp-debug-wpm2.log)"; grep 'ai-customer' /tmp/wp-debug-wpm2.log | head -3
