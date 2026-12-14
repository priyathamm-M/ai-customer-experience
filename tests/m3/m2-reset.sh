#!/bin/bash
# Rebuilds the Milestone 2 fixture site from scratch. Usage: m2-reset.sh <plugin_source_dir_or_zip>
cd /home/claude
cp /home/claude/tests/m3/fixture-mu-plugin.php /home/claude/sites/wpm2/wp-content/mu-plugins/aca-test-fixtures.php
mysql -uroot -e "DROP DATABASE IF EXISTS wpm2; CREATE DATABASE wpm2;"
${PHP:-php} tests/m3/install-wp.php sites/wpm2 http://127.0.0.1:8082 2>&1 | grep -v sendmail
rm -rf sites/wpm2/wp-content/plugins/ai-customer-experience
if [[ "$1" == *.zip ]]; then unzip -q -o "$1" -d sites/wpm2/wp-content/plugins/; else cp -r "$1" sites/wpm2/wp-content/plugins/; fi
${PHP:-php} tests/m3/m2-activate.php sites/wpm2 woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail
${PHP:-php} tests/m3/m2-fixtures.php sites/wpm2 2>&1 | grep -v sendmail
