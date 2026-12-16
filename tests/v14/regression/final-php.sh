#!/bin/bash
# 1.4.0 regression for one PHP version (MariaDB). Suites written for 1.1 and earlier run with
# "Ask for visitor details before chatting" switched off (their chat steps send messages without
# details); the 1.2 suites run with it on.
cd /home/claude; Z=rc14/ai-customer-experience.zip; L=$1; P=${PHP:-php}; O=/tmp/final-v14; mkdir -p $O
cnt(){ echo "$(cat "$@" | grep -c '  PASS') passed, $(cat "$@" | grep -c '  FAIL') failed"; }
off(){ tests/v14/regression/require-details.sh sites/wpm2 127.0.0.1:8082 off; }
PHP=$P tests/m3/m2-suite.sh $Z f-$L > $O/scanner-$L.log 2>&1; echo "== $L $(tail -1 $O/scanner-$L.log)"
PHP=$P tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log
for s in setup stats search filters sort override exclusion unavailable woo retrieval; do $P tests/m3/m3-kb.php sites/wpm2 $s > $O/kb-$L-$s.log 2>&1; done
echo "== $L Knowledge Base: $(cnt $O/kb-$L-*.log); plugin log entries: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"
PHP=$P tests/m3/m2-reset.sh $Z >/dev/null 2>&1; off; : > /tmp/wp-debug-wpm2.log
$P tests/v14/regression/chat.php sites/wpm2 > $O/chat-$L.log 2>&1
echo "== $L chat API (1.0 suite, details off): $(cnt $O/chat-$L.log); plugin log entries: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"; grep "  FAIL" $O/chat-$L.log | head -3
PHP=$P tests/v14/regression/upgrade-03.sh > $O/upgrade03-$L.log 2>&1
echo "== $L upgrade 0.3.0 -> 1.4.0 (+rollback, interrupted upgrade): $(cnt $O/upgrade03-$L.log); $(grep 'debug log' $O/upgrade03-$L.log)"; grep "  FAIL" $O/upgrade03-$L.log | head -3
PHP=$P tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log
$P tests/v11/fixtures-hosting.php sites/wpm2 >/dev/null 2>&1; off
$P tests/v14/regression/retrieval.php sites/wpm2 > $O/retrieval-$L.log 2>&1
$P tests/v14/regression/conversation.php sites/wpm2 > $O/conversation-$L.log 2>&1
echo "== $L 1.1 retrieval: $(cnt $O/retrieval-$L.log); conversations (details off): $(cnt $O/conversation-$L.log); plugin log entries: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"; grep "  FAIL" $O/retrieval-$L.log $O/conversation-$L.log | head -5
PHP=$P tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log
$P -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8082"; require "/home/claude/sites/wpm2/wp-load.php"; AICXA_Content_Scanner::start("full"); for($i=0;$i<60;$i++){ $r=AICXA_Content_Scanner::run_batch(20); if(empty($r["more"])) break; }' 2>/dev/null
$P tests/v14/regression/details.php sites/wpm2 > $O/details-$L.log 2>&1
echo "== $L 1.2 visitor details (setting switched on): $(cnt $O/details-$L.log); plugin log entries: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"; grep "  FAIL" $O/details-$L.log | head -5
PHP=$P tests/v14/regression/upgrade-10.sh > $O/upgrade10-$L.log 2>&1
echo "== $L upgrade 1.0.0 -> 1.4.0 with chat data (+rollback): $(cnt $O/upgrade10-$L.log); $(grep 'debug log' $O/upgrade10-$L.log)"; grep "  FAIL" $O/upgrade10-$L.log | head -3
PHP=$P tests/v14/regression/upgrade-11.sh > $O/upgrade11-$L.log 2>&1
echo "== $L upgrade 1.1.0 -> 1.4.0 with chat data (+rollback): $(cnt $O/upgrade11-$L.log); $(grep 'debug log' $O/upgrade11-$L.log)"; grep "  FAIL" $O/upgrade11-$L.log | head -3
PHP=$P tests/v14/regression/upgrade-12.sh > $O/upgrade12-$L.log 2>&1
echo "== $L upgrade 1.2.0 -> 1.4.0 with chat data (+rollback): $(cnt $O/upgrade12-$L.log); $(grep 'debug log' $O/upgrade12-$L.log)"; grep "  FAIL" $O/upgrade12-$L.log | head -3
PHP=$P tests/m3/m2-reset.sh $Z >/dev/null 2>&1; : > /tmp/wp-debug-wpm2.log
$P tests/v14/regression/feedback.php sites/wpm2 > $O/feedback-$L.log 2>&1
echo "== $L 1.3 client feedback (approved replies, boundary, contact options, follow-up, emails, isolation, roles, privacy): $(cnt $O/feedback-$L.log); plugin log entries: $(grep -c ai-customer-experience /tmp/wp-debug-wpm2.log)"; grep "  FAIL" $O/feedback-$L.log | head -5
