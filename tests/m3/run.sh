#!/bin/bash
# Usage: run.sh <site> [prefix]
SITE=/home/claude/sites/$1
export WP_PREFIX=${2:-wp_}
rm -rf $SITE/wp-content/plugins/ai-customer-experience
unzip -q -o ${PLUGIN_ZIP:-/home/claude/dist/ai-customer-experience.zip} -d $SITE/wp-content/plugins/
FAIL=0
for step in activate stats deactivate reactivate upgrade settings caps uninstall-keep uninstall-delete activate; do
  ${PHP:-php} /home/claude/tests/m3/test-lifecycle.php $SITE $step 2>&1 | grep -v sendmail || true
  [ ${PIPESTATUS[0]} -ne 0 ] && FAIL=1
done
echo "=== $1 prefix=$WP_PREFIX overall: $([ $FAIL -eq 0 ] && echo PASS || echo FAIL) ==="
