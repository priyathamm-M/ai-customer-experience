#!/bin/bash
# Final regression for one PHP version on MariaDB. Usage: PHP=... final-php.sh <label>
cd /home/claude; Z=dist/ai-customer-experience.zip; L=$1; P=${PHP:-php}; mkdir -p /tmp/final3
PHP=$P tests/m3/m2-suite.sh $Z f-$L > /tmp/final3/scanner-$L.log 2>&1; tail -1 /tmp/final3/scanner-$L.log
tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log; T=0; F=0
for s in setup stats search filters sort override exclusion unavailable woo retrieval; do $P tests/m3/m3-kb.php sites/wpm2 $s > /tmp/final3/kb-$L-$s.log 2>&1; T=$((T+$(grep -c '  PASS' /tmp/final3/kb-$L-$s.log))); F=$((F+$(grep -c '  FAIL' /tmp/final3/kb-$L-$s.log))); grep -E "  FAIL|Fatal" /tmp/final3/kb-$L-$s.log | head -3; done
echo "== $L knowledge-base suite: $T passed, $F failed; plugin log: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
PHP=$P tests/m3/m3-migration.sh $Z m2 rollback > /tmp/final3/migration-$L.log 2>&1
echo "== $L migration 0.2.0→0.3.0 + rollback: $(grep -c '  PASS' /tmp/final3/migration-$L.log) passed, $(grep -c '  FAIL' /tmp/final3/migration-$L.log) failed; $(grep 'log entries' /tmp/final3/migration-$L.log)"; grep "  FAIL" /tmp/final3/migration-$L.log | head -3
