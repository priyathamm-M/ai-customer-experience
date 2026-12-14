#!/bin/bash
# Final regression for one PHP version (MariaDB): scanner, Knowledge Base, chat, upgrade 0.3.0 -> 1.0.0.
cd /home/claude; Z=rc/ai-customer-experience.zip; L=$1; P=${PHP:-php}; O=/tmp/final-v1; mkdir -p $O
cnt(){ echo "$(cat "$@" | grep -c '  PASS') passed, $(cat "$@" | grep -c '  FAIL') failed"; }
PHP=$P tests/m3/m2-suite.sh $Z f-$L > $O/scanner-$L.log 2>&1; tail -1 $O/scanner-$L.log
PHP=$P tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log
for s in setup stats search filters sort override exclusion unavailable woo retrieval; do $P tests/m3/m3-kb.php sites/wpm2 $s > $O/kb-$L-$s.log 2>&1; done
echo "== $L Knowledge Base: $(cnt $O/kb-$L-*.log); plugin log entries: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
PHP=$P tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log
$P tests/v1/chat.php sites/wpm2 > $O/chat-$L.log 2>&1
echo "== $L chat API: $(cnt $O/chat-$L.log); plugin log entries: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"; grep "  FAIL" $O/chat-$L.log | head -3
PHP=$P tests/v1/upgrade-03.sh > $O/upgrade-$L.log 2>&1
echo "== $L upgrade 0.3.0 -> 1.0.0 (+rollback, interrupted upgrade): $(cnt $O/upgrade-$L.log); $(grep 'debug log' $O/upgrade-$L.log)"; grep "  FAIL" $O/upgrade-$L.log | head -3
