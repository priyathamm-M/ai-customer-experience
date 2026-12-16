#!/bin/bash
# Full migration scenario on a WooCommerce + Elementor fixture site. Usage: PHP=... m3-migration.sh <m3_zip> <label> [m1]
cd /home/claude
P=${PHP:-php}
LEGACY_ZIP=baseline/ai-customer-experience-m2.zip; [ "$3" = "m1" ] && LEGACY_ZIP=baseline/ai-customer-experience-m1.zip
mysql -uroot -e "DROP DATABASE IF EXISTS wpm2; CREATE DATABASE wpm2;"
cp /tmp/aca-mu-backup.php sites/wpm2/wp-content/mu-plugins/aca-test-fixtures.php     # 0.2.0-era fixture helpers
$P tests/m3/install-wp.php sites/wpm2 http://127.0.0.1:8082 2>&1 | grep -v sendmail >/dev/null
rm -rf sites/wpm2/wp-content/plugins/ai-customer-experience; unzip -q -o $LEGACY_ZIP -d sites/wpm2/wp-content/plugins/
$P tests/m3/m2-activate.php sites/wpm2 woocommerce/woocommerce.php elementor/elementor.php ai-customer-experience/ai-customer-experience.php 2>&1 | grep -v sendmail >/dev/null
[ "$3" != "m1" ] && $P tests/m3/m2-fixtures.php sites/wpm2 2>&1 | grep -v sendmail >/dev/null
# The fixture script now stores its IDs as aicxa_fixture_ids; the 0.2.0 seed step reads aca_fixture_ids.
[ "$3" != "m1" ] && $P -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; update_option("aca_fixture_ids", get_option("aicxa_fixture_ids"), false);' 2>/dev/null
: > /tmp/wp-debug-wpm2.log
run(){ $P tests/v14/regression/m3-migration.php sites/wpm2 $1 2>&1 | grep -E "  PASS|  FAIL|Fatal|STEP"; }
upgrade(){ $P tests/m3/zip-overwrite.php sites/wpm2 $1 2>&1 | grep -E "PASS|FAIL"; }
echo "--- legacy ($LEGACY_ZIP)"; run legacy-seed
echo "--- upgrade to the new version"; upgrade $1
run verify; run idempotent; run partial; run mismatch; run cleanup-guard
if [ "$3" = "rollback" ]; then
  echo "--- rollback to 0.2.0"; upgrade baseline/ai-customer-experience-m2.zip; run rollback-check
  echo "--- upgrade to the new version again"; upgrade $1; run reupgrade-check
fi
run activity; run cleanup
echo "plugin debug-log entries: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
