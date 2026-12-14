#!/bin/bash
# Remaining final-regression suites from dist/ai-customer-experience.zip.
cd /home/claude; L=/tmp/final3; Z=dist/ai-customer-experience.zip
M="mysql80/root/usr/bin/mysql --no-defaults -uroot -S /home/claude/mysql80/run/mysqld.sock"
lc(){ echo "$1: $(tail -1 $2 | grep -o 'PASS\|FAIL' | tail -1) ($(grep -c '  PASS' $2) passed, $(grep -c '  FAIL' $2) failed)"; grep "  FAIL" $2 | head -3; }
# MySQL 8.0
sed -i 's|^WP_PREFIX=wp_ tests/m3/run.sh my80.*||; s|^echo "lifecycle.*||' tests/m3/final-mysql8.sh
tests/m3/final-mysql8.sh > $L/my80-run.log 2>&1
T=0; F=0; for f in $L/my80-scan-*.log; do T=$((T+$(grep -c '  PASS' $f))); F=$((F+$(grep -c '  FAIL' $f))); done
echo "MySQL $($M -N -e 'SELECT VERSION()') scanner: $T passed, $F failed"; grep "knowledge base" $L/my80-run.log
$M -e "DROP DATABASE IF EXISTS my80; CREATE DATABASE my80;"; php tests/m3/install-wp.php sites/my80 http://127.0.0.1:8090 2>&1 | grep -v sendmail >/dev/null
tests/m3/run.sh my80 > $L/lc-my80.log 2>&1; lc "Lifecycle MySQL 8.0 / WP 7.2 / PHP 8.3" $L/lc-my80.log
# Lifecycle matrix
tests/m3/reset.sh wp72 8072 >/dev/null; tests/m3/run.sh wp72 wp_ > $L/lc-wp72.log 2>&1; lc "Lifecycle WP 7.2 / PHP 8.3 / wp_" $L/lc-wp72.log
tests/m3/run.sh wp72 xyz_ > $L/lc-wp72-xyz.log 2>&1; lc "Lifecycle WP 7.2 / PHP 8.3 / xyz_" $L/lc-wp72-xyz.log
tests/m3/reset.sh wp66 8066 >/dev/null; tests/m3/run.sh wp66 > $L/lc-wp66.log 2>&1; lc "Lifecycle WP 6.6 / PHP 8.3" $L/lc-wp66.log
PHP=/opt/php84/bin/php tests/m3/reset.sh wp72 8072 >/dev/null; PHP=/opt/php84/bin/php tests/m3/run.sh wp72 > $L/lc-84.log 2>&1; lc "Lifecycle WP 7.2 / PHP 8.4" $L/lc-84.log
PHP=/opt/php74/bin/php tests/m3/reset.sh wp66 8066 >/dev/null; PHP=/opt/php74/bin/php tests/m3/run.sh wp66 > $L/lc-74.log 2>&1; lc "Lifecycle WP 6.6 / PHP 7.4" $L/lc-74.log
# Multisite
S=sites/wpms; cp $S/wp-config.php /tmp/wpms-config.bak; sed -i '16s|^|//|' $S/wp-config.php
mysql -uroot -e "DROP DATABASE IF EXISTS wpms; CREATE DATABASE wpms;"; rm -rf $S/wp-content/plugins/ai-customer-experience; unzip -q -o $Z -d $S/wp-content/plugins/
php tests/m3/ms-setup.php 2>&1 | grep -v sendmail >/dev/null; cp /tmp/wpms-config.bak $S/wp-config.php
{ for st in "create-site /" "network-activate /" "check-not-network /" "site-activate /site2/" "main-site-unaffected /" "uninstall /"; do set -- $st; php tests/m3/ms-test.php $1 $2 2>&1 | grep -v sendmail; done; } > $L/multisite.log
echo "Multisite: $(grep -c '  PASS' $L/multisite.log) passed, $(grep -c '  FAIL' $L/multisite.log) failed; refusal message shown: $(grep -c 'Network-wide activation is not supported' $L/multisite.log)"
# 0.1.x upgrade
for P in php /opt/php74/bin/php; do V=$($P -r 'echo PHP_MAJOR_VERSION.PHP_MINOR_VERSION;'); PHP=$P tests/m3/m3-migration.sh $Z m1 m1 > $L/migration-m1-php$V.log 2>&1; f=$L/migration-m1-php$V.log; echo "Migration 0.1.0→0.3.0 PHP $V: $(grep -c '  PASS' $f) passed, $(grep -c '  FAIL' $f) failed; $(grep 'log entries' $f)"; done
# Security
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log; php tests/m3/m3-security.php sites/wpm2 > $L/security.log 2>&1
echo "Security: $(grep -c '  PASS' $L/security.log) passed, $(grep -c '  FAIL' $L/security.log) failed; plugin log $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
