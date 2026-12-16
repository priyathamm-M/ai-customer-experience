#!/bin/bash
# 0.3.0 -> 1.1.0 on a populated database, the way it will run on Hostinger:
# files replaced by WordPress's installer in a PHP process where proc_open/proc_close
# (and other process functions) are disabled; schema upgrade on the first page loads,
# two of them at the same time. Usage: upgrade-03-full.sh <visitors> [zip]
cd /home/claude; N=${1:-50}; Z=${2:-rc14/ai-customer-experience.zip}
DIS="-d disable_functions=proc_open,proc_close,exec,shell_exec,system,passthru,popen,pcntl_exec"
web(){ pkill -f "php .*-S 127.0.0.1:8082"; sleep 1; (cd sites/wpm2 && PHP_CLI_SERVER_WORKERS=4 setsid nohup php $1 -S 127.0.0.1:8082 </dev/null >/tmp/web-8082.log 2>&1 &); sleep 2; }
tests/m3/m2-reset.sh baseline/ai-customer-experience-0.3.0.zip >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log
web "$DIS"
php $DIS tests/v14/regression/upgrade-03-full.php sites/wpm2 seed $N 2>&1 | grep -v sendmail
php $DIS -r 'echo function_exists("proc_open") && is_callable("proc_open") && !in_array("proc_open", explode(",", ini_get("disable_functions"))) ? "  FAIL proc_open available\n" : "  PASS install runs with proc_open/proc_close disabled\n";'
php $DIS tests/m3/zip-overwrite.php sites/wpm2 $Z 2>&1 | grep -E "PASS|FAIL"
echo "  db version right after the install command (before any page load): $(mysql -uroot wpm2 -N -e "SELECT option_value FROM wp_options WHERE option_name='aicxa_db_version'")"
php $DIS tests/v14/regression/upgrade-03-full.php sites/wpm2 installed 2>&1 | grep -v sendmail | grep -v RESULT
# Two simultaneous first page loads (the server has the same disabled functions).
sleep 3 # WordPress cron loopbacks started by the install command finish first.
for i in 1 2; do curl -s -o /tmp/first$i.html -w "  first page load $i: HTTP %{http_code} in %{time_total}s\n" http://127.0.0.1:8082/ & done; wait
grep -l "aicxa-chat-root\|widget.js" /tmp/first1.html >/dev/null && echo "  PASS the page loaded normally with the new widget" || echo "  FAIL page content"
php $DIS tests/v14/regression/upgrade-03-full.php sites/wpm2 verify 2>&1 | grep -v sendmail
echo "  plugin entries in debug log: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"; grep -E "ai-customer-experience|Fatal" /tmp/wp-debug-wpm2.log | head -3
echo "--- upgrade interrupted half-way (request killed)"
php $DIS tests/v14/regression/upgrade-03-full.php sites/wpm2 interrupt 30 2>&1 | grep -E "PASS|FAIL"
curl -s -o /dev/null -w "  page load while the lock is fresh: HTTP %{http_code}\n" http://127.0.0.1:8082/
php $DIS tests/v14/regression/upgrade-03-full.php sites/wpm2 state 2>&1 | grep schema
php $DIS tests/v14/regression/upgrade-03-full.php sites/wpm2 interrupt 700 2>&1 | grep -E "PASS|FAIL"
curl -s -o /dev/null -w "  page load after the lock expired (10 min): HTTP %{http_code}\n" http://127.0.0.1:8082/
php $DIS tests/v14/regression/upgrade-03-full.php sites/wpm2 verify 2>&1 | grep -v sendmail | grep -E "FAIL|RESULT|schema 1.3.0|messages:"
web ""
