#!/bin/bash
# GitHub update lifecycle on a clean WordPress 7.2 site (wp72, served at 127.0.0.1:8072).
cd /home/claude; P=${PHP:-php}; S=sites/wp72
PHP=$P tests/m3/reset.sh wp72 8072 >/dev/null
mkdir -p $S/wp-content/mu-plugins; rm -f $S/wp-content/mu-plugins/*.php; cp tests/v11/github-mock-mu.php $S/wp-content/mu-plugins/aicxa-github-mock.php
rm -rf $S/wp-content/plugins/ai-customer-experience
: > /tmp/wp-debug-wp72.log
$P tests/m3/zip-overwrite.php $S rc11/ai-customer-experience.zip 2>&1 | grep -E "PASS|FAIL"
$P -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8072"; require "/home/claude/sites/wp72/wp-load.php"; require_once ABSPATH."wp-admin/includes/plugin.php"; var_dump(activate_plugin("ai-customer-experience/ai-customer-experience.php"));' 2>&1 | grep -v sendmail | grep -q NULL && echo "  PASS activated"
for step in seed detect manual "verify 1.1.1" downgrade "auto off" "verify 1.1.0" "auto on" "verify 1.1.1"; do echo "--- $step"; $P tests/v11/updates.php $S $step 2>&1 | grep -v sendmail; done
echo "plugin entries in debug log: $(grep -c 'ai-customer-experience' /tmp/wp-debug-wp72.log)"; grep -E "ai-customer-experience|Fatal" /tmp/wp-debug-wp72.log | head -5
