#!/bin/bash
# Lifecycle matrix, multisite and legacy migrations against rc14/ai-customer-experience.zip.
cd /home/claude; L=/tmp/final-v14; Z=/home/claude/rc14/ai-customer-experience.zip; export PLUGIN_ZIP=$Z
M="mysql80/root/usr/bin/mysql --no-defaults -uroot -S /home/claude/mysql80/run/mysqld.sock"
lc(){ echo "$1: $(tail -1 $2 | grep -o 'PASS\|FAIL' | tail -1) ($(grep -c '  PASS' $2) passed, $(grep -c '  FAIL' $2) failed)"; grep "  FAIL" $2 | head -3; }
$M -e "DROP DATABASE IF EXISTS my80; CREATE DATABASE my80;"; php tests/m3/install-wp.php sites/my80 http://127.0.0.1:8090 2>&1 | grep -v sendmail >/dev/null
tests/m3/run.sh my80 > $L/lc-my80.log 2>&1; lc "Lifecycle MySQL 8.0 / WP 7.2 / PHP 8.3" $L/lc-my80.log
tests/m3/reset.sh wp72 8072 >/dev/null; rm -f sites/wp72/wp-content/mu-plugins/aicxa-github-mock.php; tests/m3/run.sh wp72 wp_ > $L/lc-wp72.log 2>&1; lc "Lifecycle WP 7.2 / PHP 8.3 / wp_" $L/lc-wp72.log
tests/m3/run.sh wp72 xyz_ > $L/lc-wp72-xyz.log 2>&1; lc "Lifecycle WP 7.2 / PHP 8.3 / xyz_" $L/lc-wp72-xyz.log
tests/m3/reset.sh wp66 8066 >/dev/null; tests/m3/run.sh wp66 > $L/lc-wp66.log 2>&1; lc "Lifecycle WP 6.6 / PHP 8.3" $L/lc-wp66.log
PHP=/opt/php84/bin/php tests/m3/reset.sh wp72 8072 >/dev/null; PHP=/opt/php84/bin/php tests/m3/run.sh wp72 > $L/lc-84.log 2>&1; lc "Lifecycle WP 7.2 / PHP 8.4" $L/lc-84.log
PHP=/opt/php74/bin/php tests/m3/reset.sh wp66 8066 >/dev/null; PHP=/opt/php74/bin/php tests/m3/run.sh wp66 > $L/lc-74.log 2>&1; lc "Lifecycle WP 6.6 / PHP 7.4" $L/lc-74.log
S=sites/wpms; cp $S/wp-config.php /tmp/wpms-config.bak; sed -i '16s|^|//|' $S/wp-config.php
mysql -uroot -e "DROP DATABASE IF EXISTS wpms; CREATE DATABASE wpms;"; rm -rf $S/wp-content/plugins/ai-customer-experience; unzip -q -o $Z -d $S/wp-content/plugins/
php tests/m3/ms-setup.php 2>&1 | grep -v sendmail >/dev/null; cp /tmp/wpms-config.bak $S/wp-config.php
{ for st in "create-site /" "network-activate /" "check-not-network /" "site-activate /site2/" "main-site-unaffected /" "uninstall /"; do set -- $st; php tests/m3/ms-test.php $1 $2 2>&1 | grep -v sendmail; done; } > $L/multisite.log
echo "Multisite lifecycle: $(grep -c '  PASS' $L/multisite.log) passed, $(grep -c '  FAIL' $L/multisite.log) failed"
mysql -uroot -e "DROP DATABASE IF EXISTS wpms; CREATE DATABASE wpms;"; rm -rf $S/wp-content/plugins/ai-customer-experience; unzip -q -o $Z -d $S/wp-content/plugins/
sed -i '16s|^|//|' $S/wp-config.php; php tests/m3/ms-setup.php 2>&1 | grep -v sendmail >/dev/null; cp /tmp/wpms-config.bak $S/wp-config.php
php tests/v1/multisite.php > $L/multisite-v1.log 2>&1; echo "Multisite data isolation: $(grep -c '  PASS' $L/multisite-v1.log) passed, $(grep -c '  FAIL' $L/multisite-v1.log) failed"; grep "  FAIL" $L/multisite-v1.log | head -3
for P in php /opt/php74/bin/php; do V=$($P -r 'echo PHP_MAJOR_VERSION.PHP_MINOR_VERSION;'); for leg in m1 m2; do PHP=$P tests/v14/regression/migration.sh $Z $leg $([ $leg = m1 ] && echo m1 || echo rollback) > $L/migration-$leg-php$V.log 2>&1; f=$L/migration-$leg-php$V.log; echo "Migration $([ $leg = m1 ] && echo 0.1.0 || echo 0.2.0)→1.4.0 PHP $V: $(grep -c '  PASS' $f) passed, $(grep -c '  FAIL' $f) failed; $(grep 'log entries' $f)"; grep "  FAIL" $f | head -2; done; done
echo DONE
