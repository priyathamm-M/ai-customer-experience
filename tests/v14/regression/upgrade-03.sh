#!/bin/bash
# Fresh 0.3.0 fixture site with data, then "Replace current with uploaded" with the 1.1.0 ZIP.
cd /home/claude; P=${PHP:-php}; NEW=${1:-rc14/ai-customer-experience.zip}
PHP=$P tests/m3/m2-reset.sh baseline/ai-customer-experience-0.3.0.zip >/dev/null 2>&1
: > /tmp/wp-debug-wpm2.log
$P tests/v14/regression/upgrade-03.php sites/wpm2 before 2>&1 | grep -v sendmail
$P tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-03.php sites/wpm2 after 2>&1 | grep -v sendmail
echo "--- rollback to 0.3.0 and upgrade again"
$P tests/m3/zip-overwrite.php sites/wpm2 baseline/ai-customer-experience-0.3.0.zip 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-03.php sites/wpm2 rolledback 2>&1 | grep -v sendmail
$P tests/m3/zip-overwrite.php sites/wpm2 $NEW 2>&1 | grep -E "PASS|FAIL"
$P tests/v14/regression/upgrade-03.php sites/wpm2 reupgraded 2>&1 | grep -v sendmail
echo "--- interrupted upgrade"
$P tests/v14/regression/upgrade-03.php sites/wpm2 interrupt 2>&1 | grep -v sendmail
echo "plugin entries in debug log: $(grep -c 'ai-customer-experience' /tmp/wp-debug-wpm2.log)"; grep 'ai-customer-experience' /tmp/wp-debug-wpm2.log | head -5
