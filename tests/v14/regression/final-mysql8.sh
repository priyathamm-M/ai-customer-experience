#!/bin/bash
# Scanner + knowledge-base suites on MySQL 8.0 (site my80m2) and lifecycle on my80.
cd /home/claude; M="mysql80/root/usr/bin/mysql --no-defaults -uroot -S /home/claude/mysql80/run/mysqld.sock"
S=sites/my80m2
cp tests/m3/fixture-mu-plugin.php $S/wp-content/mu-plugins/aca-test-fixtures.php
$M -e "DROP DATABASE IF EXISTS my80m2; CREATE DATABASE my80m2;"
php tests/m3/install-wp.php $S http://127.0.0.1:8082 2>&1 | grep -v sendmail
rm -rf $S/wp-content/plugins/ai-customer-experience; unzip -q -o rc14/ai-customer-experience.zip -d $S/wp-content/plugins/
php tests/m3/m2-activate.php $S woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail
php tests/m3/m2-fixtures.php $S 2>&1 | grep -v sendmail
: > /tmp/wp-debug-my80m2.log; T=0; F=0
for s in scan change controls background; do php tests/m3/m2-test-scanner.php $S $s > /tmp/final-v14/my80-scan-$s.log 2>&1; T=$((T+$(grep -c '  PASS' /tmp/final-v14/my80-scan-$s.log))); F=$((F+$(grep -c '  FAIL' /tmp/final-v14/my80-scan-$s.log))); grep -E "  FAIL|Fatal" /tmp/final-v14/my80-scan-$s.log|head -3; done
echo "== MySQL $($M -N -e 'SELECT VERSION()') scanner: $T passed, $F failed"
# Knowledge-base suite on a fresh fixture DB.
$M -e "DROP DATABASE IF EXISTS my80m2; CREATE DATABASE my80m2;"
php tests/m3/install-wp.php $S http://127.0.0.1:8082 2>&1 | grep -v sendmail
php tests/m3/m2-activate.php $S woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail
php tests/m3/m2-fixtures.php $S 2>&1 | grep -v sendmail
T=0; F=0
for s in setup stats search filters sort override exclusion unavailable woo retrieval; do php tests/m3/m3-kb.php $S $s > /tmp/final-v14/my80-kb-$s.log 2>&1; T=$((T+$(grep -c '  PASS' /tmp/final-v14/my80-kb-$s.log))); F=$((F+$(grep -c '  FAIL' /tmp/final-v14/my80-kb-$s.log))); grep -E "  FAIL|Fatal" /tmp/final-v14/my80-kb-$s.log|head -3; done
echo "== MySQL 8 knowledge base: $T passed, $F failed; plugin log: $(grep -c ai-customer-experience /tmp/wp-debug-my80m2.log)"

# Chat API on MySQL 8 (fresh fixture DB).
$M -e "DROP DATABASE IF EXISTS my80m2; CREATE DATABASE my80m2;"
php tests/m3/install-wp.php $S http://127.0.0.1:8082 2>&1 | grep -v sendmail >/dev/null
php tests/m3/m2-activate.php $S woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail >/dev/null
php tests/m3/m2-fixtures.php $S 2>&1 | grep -v sendmail >/dev/null
: > /tmp/wp-debug-my80m2.log
tests/v14/regression/require-details.sh $S 127.0.0.1:8082 off; php tests/v14/regression/chat.php $S > /tmp/final-v14/my80-chat.log 2>&1
echo "== MySQL 8 chat API: $(grep -c '  PASS' /tmp/final-v14/my80-chat.log) passed, $(grep -c '  FAIL' /tmp/final-v14/my80-chat.log) failed; plugin log: $(grep -c ai-customer-experience /tmp/wp-debug-my80m2.log)"; grep "  FAIL" /tmp/final-v14/my80-chat.log | head -3
$M -e "DROP DATABASE IF EXISTS my80; CREATE DATABASE my80;"; php tests/m3/install-wp.php sites/my80 http://127.0.0.1:8090 2>&1 | grep -v sendmail >/dev/null
PLUGIN_ZIP=/home/claude/rc14/ai-customer-experience.zip tests/m3/run.sh my80 > /tmp/final-v14/lc-my80.log 2>&1
echo "== MySQL 8 lifecycle: $(tail -1 /tmp/final-v14/lc-my80.log | grep -o 'PASS\|FAIL' | tail -1) ($(grep -c '  PASS' /tmp/final-v14/lc-my80.log) passed, $(grep -c '  FAIL' /tmp/final-v14/lc-my80.log) failed)"
php tests/v11/fixtures-hosting.php $S > /dev/null 2>&1; tests/v14/regression/require-details.sh $S 127.0.0.1:8082 off
: > /tmp/wp-debug-my80m2.log
php tests/v14/regression/retrieval.php $S > /tmp/final-v14/my80-retrieval.log 2>&1
php tests/v14/regression/conversation.php $S > /tmp/final-v14/my80-conversation.log 2>&1
echo "== MySQL 8 1.1 retrieval: $(grep -c '  PASS' /tmp/final-v14/my80-retrieval.log) passed, $(grep -c '  FAIL' /tmp/final-v14/my80-retrieval.log) failed; conversations: $(grep -c '  PASS' /tmp/final-v14/my80-conversation.log) passed, $(grep -c '  FAIL' /tmp/final-v14/my80-conversation.log) failed; plugin log: $(grep -c ai-customer-experience /tmp/wp-debug-my80m2.log)"; grep "  FAIL" /tmp/final-v14/my80-retrieval.log /tmp/final-v14/my80-conversation.log | head -5
tests/v14/regression/require-details.sh $S 127.0.0.1:8082 on; : > /tmp/wp-debug-my80m2.log
php tests/v14/regression/details.php $S > /tmp/final-v14/my80-details.log 2>&1
echo "== MySQL 8 1.2 visitor details: $(grep -c '  PASS' /tmp/final-v14/my80-details.log) passed, $(grep -c '  FAIL' /tmp/final-v14/my80-details.log) failed; plugin log: $(grep -c ai-customer-experience /tmp/wp-debug-my80m2.log)"; grep "  FAIL" /tmp/final-v14/my80-details.log | head -5

# 1.3 client feedback on MySQL 8 (fresh fixture DB).
$M -e "DROP DATABASE IF EXISTS my80m2; CREATE DATABASE my80m2;"
php tests/m3/install-wp.php $S http://127.0.0.1:8082 2>&1 | grep -v sendmail >/dev/null
php tests/m3/m2-activate.php $S woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail >/dev/null
php tests/m3/m2-fixtures.php $S 2>&1 | grep -v sendmail >/dev/null
: > /tmp/wp-debug-my80m2.log
php tests/v14/regression/feedback.php $S > /tmp/final-v14/my80-feedback.log 2>&1
echo "== MySQL 8 1.3 client feedback: $(grep -c '  PASS' /tmp/final-v14/my80-feedback.log) passed, $(grep -c '  FAIL' /tmp/final-v14/my80-feedback.log) failed; plugin log: $(grep -c ai-customer-experience /tmp/wp-debug-my80m2.log)"; grep "  FAIL" /tmp/final-v14/my80-feedback.log | head -3

# 1.4.0 search index suite and quality evaluation on MySQL 8 (fresh fixture DB).
for suite in search eval; do
$M -e "DROP DATABASE IF EXISTS my80m2; CREATE DATABASE my80m2;"
php tests/m3/install-wp.php $S http://127.0.0.1:8082 2>&1 | grep -v sendmail >/dev/null
php tests/m3/m2-activate.php $S woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail >/dev/null
php tests/m3/m2-fixtures.php $S 2>&1 | grep -v sendmail >/dev/null
[ $suite = search ] && php tests/v11/fixtures-hosting.php $S >/dev/null 2>&1
php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/my80m2/wp-load.php"; AICXA_Content_Scanner::start("full"); for($i=0;$i<60;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r["more"])) break; }' 2>/dev/null
: > /tmp/wp-debug-my80m2.log
if [ $suite = search ]; then php ai-customer-experience/tests/v14/search.php $S > /tmp/final-v14/my80-search.log 2>&1;
else php ai-customer-experience/tests/v14/eval-corpus.php $S >/dev/null 2>&1; php ai-customer-experience/tests/v14/eval.php $S > /tmp/final-v14/my80-search.log 2>&1; fi
echo "== MySQL 8 1.4.0 $suite: $(grep -c '  PASS' /tmp/final-v14/my80-search.log) passed, $(grep -c '  FAIL' /tmp/final-v14/my80-search.log) failed; FULLTEXT: $(php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/my80m2/wp-load.php"; echo get_option("aicxa_search_fulltext");' 2>/dev/null); plugin log: $(grep -c ai-customer-experience /tmp/wp-debug-my80m2.log)"; grep "  FAIL" /tmp/final-v14/my80-search.log | head -5
cp /tmp/final-v14/my80-search.log /tmp/final-v14/my80-$suite.log
done
