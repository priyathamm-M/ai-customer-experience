#!/bin/bash
# Full Milestone 2 scanner suite on a fresh fixture site. Usage: PHP=/path/php m2-suite.sh <plugin_dir_or_zip> <label>
cd /home/claude
tests/m3/m2-reset.sh "$1" > /tmp/m2-reset-$2.log 2>&1
: > /tmp/wp-debug-wpm2.log
TOTAL=0; FAILED=0
for step in scan change controls background; do
  ${PHP:-php} tests/m3/m2-test-scanner.php sites/wpm2 $step > /tmp/m2-$2-$step.log 2>&1
  P=$(grep -c '  PASS' /tmp/m2-$2-$step.log); F=$(grep -c '  FAIL' /tmp/m2-$2-$step.log)
  TOTAL=$((TOTAL+P+F)); FAILED=$((FAILED+F))
  grep -E "FAIL|Fatal" /tmp/m2-$2-$step.log | head -5
done
PLUGIN_LOG=$(grep -E "ai-customer-experience" /tmp/wp-debug-wpm2.log | grep -v sendmail | head -5)
echo "== $2 ($(${PHP:-php} -r 'echo PHP_VERSION;')): $((TOTAL-FAILED))/$TOTAL scanner checks passed; plugin debug-log entries: $( [ -z "$PLUGIN_LOG" ] && echo none || echo "$PLUGIN_LOG" )"
cp /tmp/wp-debug-wpm2.log /tmp/wp-debug-wpm2-$2.log
