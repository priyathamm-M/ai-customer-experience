#!/bin/bash
# Scanner + knowledge-base suites on MySQL 8.0 (site my80m2) and lifecycle on my80.
cd /home/claude; M="mysql80/root/usr/bin/mysql --no-defaults -uroot -S /home/claude/mysql80/run/mysqld.sock"
S=sites/my80m2
cp tests/m3/fixture-mu-plugin.php $S/wp-content/mu-plugins/aca-test-fixtures.php
$M -e "DROP DATABASE IF EXISTS my80m2; CREATE DATABASE my80m2;"
php tests/m3/install-wp.php $S http://127.0.0.1:8082 2>&1 | grep -v sendmail
rm -rf $S/wp-content/plugins/ai-customer-experience; unzip -q -o dist/ai-customer-experience.zip -d $S/wp-content/plugins/
php tests/m3/m2-activate.php $S woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail
php tests/m3/m2-fixtures.php $S 2>&1 | grep -v sendmail
: > /tmp/wp-debug-my80m2.log; T=0; F=0
for s in scan change controls background; do php tests/m3/m2-test-scanner.php $S $s > /tmp/final3/my80-scan-$s.log 2>&1; T=$((T+$(grep -c '  PASS' /tmp/final3/my80-scan-$s.log))); F=$((F+$(grep -c '  FAIL' /tmp/final3/my80-scan-$s.log))); grep -E "  FAIL|Fatal" /tmp/final3/my80-scan-$s.log|head -3; done
echo "== MySQL $($M -N -e 'SELECT VERSION()') scanner: $T passed, $F failed"
# Knowledge-base suite on a fresh fixture DB.
$M -e "DROP DATABASE IF EXISTS my80m2; CREATE DATABASE my80m2;"
php tests/m3/install-wp.php $S http://127.0.0.1:8082 2>&1 | grep -v sendmail
php tests/m3/m2-activate.php $S woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail
php tests/m3/m2-fixtures.php $S 2>&1 | grep -v sendmail
T=0; F=0
for s in setup stats search filters sort override exclusion unavailable woo retrieval; do php tests/m3/m3-kb.php $S $s > /tmp/final3/my80-kb-$s.log 2>&1; T=$((T+$(grep -c '  PASS' /tmp/final3/my80-kb-$s.log))); F=$((F+$(grep -c '  FAIL' /tmp/final3/my80-kb-$s.log))); grep -E "  FAIL|Fatal" /tmp/final3/my80-kb-$s.log|head -3; done
echo "== MySQL 8 knowledge base: $T passed, $F failed; plugin log: $(grep -c ai-customer-experience /tmp/wp-debug-my80m2.log)"

