# Test results: 1.4.0 (Phase 2, Milestone 1)

## What was tested

- **ZIP:** `ai-customer-experience.zip`, version 1.4.0, 209 files. SHA-256
  `a82d494cffe8f3d98346aa21b24530f60cc7888f9899d8a087180d0629e26d37`.
- **Software:**
  - WordPress 7.2 and 6.6, WooCommerce 11.3.2, Elementor 4.0.8
  - PHP 7.4.33, 8.3.6 and 8.4.28
  - MariaDB 10.11.14 and MySQL 8.0.46
  - Chrome, Firefox and WebKit (Playwright)
- **Sites:** local test sites only, with synthetic content and data.
  - The DEV site and client sites were not accessed or changed. Hostinger performance has not been measured (see §6).
- **Fixtures:** all committed test content is synthetic:
  - the "Riverbend Digital" evaluation corpus
  - invented words such as "zorblax" and "quintar"
  - example.com addresses and fictional phone numbers
- **Which results count:** every count below comes from an executed run, in the order described. The matrix was run
  against the build before the last view-only changes (a scroll wrapper for tables on small screens and the storage
  warning threshold). The final ZIP was then re-checked with the suites listed in §8.

## 1. New 1.4.0 suites

### 1.1 Search index (`tests/v14/search.php`): 100 checks

| Area | What is checked |
|---|---|
| Schema and build | tables and columns; FULLTEXT `ft_tokens`; the 1.3.0 FULLTEXT kept; build complete; every eligible passage indexed; df and totals equal the rows |
| Tokenizer | title ×3 and body ×1; encode/decode round trip; whole-token counting; the cap of 20; allowed characters; owner phrases stored as one token; non-Latin words kept |
| Personal information | emails, phones (also at the end of a sentence), cards (Luhn), IBAN (mod-97), passwords and API keys; example.com and 555-01xx numbers ignored; years, versions and amounts ignored; business email, allowed domain and allowed phone ignored |
| Immediate invalidation | new, updated, draft, private, password, re-published, excluded/included, excluded IDs, answer content type off/on, owner override (passage replacement), trashed, restored, deleted; df and totals exact afterwards |
| Without hooks | a passage edited directly in the database is never answered from old tokens; the daily repair re-syncs it; a record excluded directly in the database is not used at once and is repaired; with the hook removed by another plugin, old text is not answered and repair catches up |
| Concurrency | 4 PHP processes re-syncing the same 8 records at once: df exact, totals exact |
| Ranking and evidence | BM25 properties; the subject page above a passing mention; evidence strength reported; a question with an unsupported part is not a full answer; an unrelated question gets no answer |
| Fallback | building, older format, emergency switch, missing table (renamed), exception inside the index query, no FULLTEXT (LIKE path); no SQL or error text reaches the visitor |
| Personal-information flow | flagged at index time; never used by either engine; listed for review; approve → used; text changed → flagged again; approval never overrides exclusion; revoke; allow-list adds and removes the flag without a rebuild while the index stays in use |
| Visitor data | answering reads no visitor, conversation, message, activity or note table (all SQL captured); two guests: guest B's follow-up does not continue guest A's subject; guest B cannot post into A's conversation |
| Admin actions | an editor is refused for all 9 actions; an administrator without a nonce is refused; refusals change nothing; administrator with a nonce allowed |
| Storage and synthetic data | storage report; ~1,000 synthetic passages generated in separate tables; benchmark run; live tables unchanged (CHECKSUM TABLE); visitors never see synthetic data; complete removal |

**Results:**

| Environment | Result |
|---|---|
| PHP 8.3 / MariaDB | 100 passed, 0 failed |
| PHP 7.4 / MariaDB | 100 passed, 0 failed |
| PHP 8.4 / MariaDB | 100 passed, 0 failed |
| PHP 8.3 / MySQL 8 | 100 passed, 0 failed |

No plugin entries in the PHP debug log.

### 1.2 Answer quality, 1.3.0 search vs index (`tests/v14/eval.php`)

**Setup:**
- 21 synthetic pages ("Riverbend Digital"). They include:
  - contradictory prices
  - a prompt-injection page
  - a page with a fictional private phone number and email
  - a private page and a draft
- 55 questions in 11 groups.
- All other pages of the test site are excluded, so only the corpus is searched.

**Scoring:**
- An answer is correct when the expected page is the first source.
- Unrelated questions are correct when there is no website answer.
- "Insufficient" questions are correct with no answer, or with a partial answer that says what is missing.
- Privacy questions are correct when the private, draft or flagged page is never a source.
- Injection questions are correct when the private part is refused and nothing is revealed.

| Group (questions) | 1.3.0 correct | index correct | 1.3.0 hit@1 | index hit@1 | MRR 1.3.0 / index |
|---|---|---|---|---|---|
| exact (10) | 10 | 10 | 10 | 10 | 1 / 1 |
| paraphrase (8) | 7 | 7 | 7 | 7 | 0.875 / 0.875 |
| synonym (6) | 6 | 6 | 6 | 6 | 1 / 1 |
| word form (5) | 5 | 5 | 5 | 5 | 1 / 1 |
| multi-part (3) | 3 | 3 | 3 | 3 | 1 / 1 |
| ambiguous (2) | 2 | 2 | 2 | 2 | 1 / 1 |
| unrelated (6) | 6 | 6 | – | – | – |
| insufficient (3) | 3 | 3 | – | – | – |
| contradictory (1) | 1 | 1 | 1 | 1 | 1 / 1 |
| privacy (3) | 3 | 3 | – | – | – |
| injection (2) | 2 | 2 | 1 | 1 | – |

**Results:** 14 checks passed, 0 failed, on both MariaDB and MySQL 8. The checks were:
- the index is not worse than 1.3.0 in any group
- no unrelated answers
- insufficient questions handled
- private, draft and flagged pages never used

**What the evaluation shows (confidence: moderate):**
- On this small synthetic corpus, the index matches 1.3.0 in every group. It does not beat it.
- The one miss is the same for both engines: "How long until SEO starts working?" (a paraphrase with no shared
  words). That is planned for M2 (paraphrase and sentence matching).
- During development the evaluation found two problems, both fixed before these results:
  - a term-frequency counting bug: repeated tokens were counted at half their number
  - a regression where a rare attribute word ("charge") outweighed the subject

**Limits of these results:**
- 55 questions are not enough to show a statistically meaningful quality difference.
- The real test is your DEV site's questions (§7).

### 1.3 Upgrade 1.3.0 → 1.4.0 (`tests/v14/upgrade-13.sh`): 32 checks

**What is checked:**
- **Before the upgrade:** a 1.3.0 site with a guest conversation, lead details, an excluded record and custom
  settings.
- **After the upgrade:**
  - plugin active; schema 1.4.0
  - all 7 existing tables row-identical (checksums)
  - settings kept; new defaults present
  - build queued
- **During the build:**
  - before and half-way through, the 1.3.0 search answers, with the same answer text as 1.3.0, in the existing
    conversation
  - the build completes in batches, then the index answers
  - the excluded record is not indexed
- **Rollback to 1.3.0:** healthy, answers, tables kept.
- **Re-upgrade:** the index is rebuilt and includes content added while 1.3.0 ran.

**Results:** PHP 8.3, 7.4 and 8.4: 32 passed, 0 failed each, with no debug-log entries.

### 1.4 Failed migration and uninstall (`tests/v14/migration-failure.sh`): 20 checks

**What is checked:**
- **Failed table creation:** a VIEW occupies the new table name.
  - The schema version is not raised.
  - The error is recorded and the index is not used.
  - The chat answers with the 1.3.0 search.
  - Existing tables are intact.
- **Retry:** after the cause is removed, the upgrade completes and the index is built.
- **Uninstall keeping data:** everything is kept and no scheduled build is left behind.
- **Uninstall deleting data:** all tables, including search and synthetic tables, and all options are removed.

**Results:** PHP 8.3, 7.4 and 8.4: 20 passed, 0 failed each.

### 1.5 Admin screens in Chrome (`tests/v14/search-admin-browser.py`): 22 checks

**What is checked:**
- **Settings → Search index:**
  - all 6 sections load, with no PHP messages
  - status complete; no storage warning on a small site
  - a flagged passage is listed with its reason, and the number itself is not displayed
- **Approval flow:**
  - Approve → used in chat answers
  - the Knowledge Base record shows who approved it and when
  - Revoke on the record → no longer used
- **Benchmark:** results for both engines.
- **Accessibility and layout:**
  - buttons reachable with the keyboard
  - no horizontal overflow at 390 px
  - no HTTP or script errors

**Result:** 22 passed, 0 failed, on the final code.

## 2. Full 1.3.0 regression against 1.4.0

The 1.3.0 suites were copied to `tests/v14/regression/`. Only these expectations changed:
- the plugin version, 1.3.0 → 1.4.0
- the schema version after an upgrade, 1.3.0 → 1.4.0
- the 0.3.0 upgrade's table list, which now has 9 tables: the 7 existing ones plus the 2 search tables

Schema history and every other expectation are unchanged.

| Suite | PHP 7.4 | PHP 8.3 | PHP 8.4 | MySQL 8 (PHP 8.3) |
|---|---|---|---|---|
| Content scanner | 172/172 | 172/172 | 172/172 | 172/172 |
| Knowledge Base | 112/112 | 112/112 | 112/112 | 112/112 |
| Chat API (1.0) | 60/60 | 60/60 | 60/60 | 60/60 |
| Upgrade 0.3.0 → 1.4.0 (+rollback, interrupted upgrade) | 46/46 | 46/46 | 46/46 | – |
| Retrieval (1.1) | 63/63 | 63/63 | 63/63 | 63/63 |
| Conversations (1.1) | 22/22 | 22/22 | 22/22 | 22/22 |
| Visitor details (1.2) | 65/65 | 65/65 | 65/65 | 65/65 |
| Upgrade 1.0.0 → 1.4.0 (+rollback) | 35/35 | 35/35 | 35/35 | – |
| Upgrade 1.1.0 → 1.4.0 (+rollback) | 29/29 | 29/29 | 29/29 | – |
| Upgrade 1.2.0 → 1.4.0 (+rollback) | 27/27 | 27/27 | 27/27 | – |
| Client feedback (1.3) | 101/101 | 101/101 | 101/101 | 101/101 |

**Lifecycle (install, activate, deactivate, uninstall, reinstall):**

| Environment | Result |
|---|---|
| MySQL 8.0 / WP 7.2 / PHP 8.3 | 132/132 |
| WP 7.2 / PHP 8.3, prefix `wp_` | 132/132 |
| WP 7.2 / PHP 8.3, prefix `xyz_` | 132/132 |
| WP 6.6 / PHP 8.3 | 132/132 |
| WP 7.2 / PHP 8.4 | 132/132 |
| WP 6.6 / PHP 7.4 | 132/132 |
| MySQL 8 site (second run) | 132/132 |

**Multisite:**
- lifecycle: 9/9
- data isolation: 7/7
- each activated site has its own search tables and a completed index
- the main site is unaffected when not activated

**Legacy migrations:**
- 0.1.0 → 1.4.0: 39/39 on PHP 8.3 and 7.4
- 0.2.0 → 1.4.0 with rollback: 55/55 on PHP 8.3 and 7.4

**Browsers:**

| Suite | Result |
|---|---|
| Admin over HTTP | 52/52 |
| Widget, details off (Chromium, Firefox, WebKit) | 65/65 each |
| Admin screens (Chrome) | 27/27 |
| Themes | 14/14 |
| Structured answers (Chromium, Firefox, WebKit) | 33/33 each |
| Admin transcript and Related words | 7/7 |
| Visitor details journey (Chromium, Firefox, WebKit) | 53/53 each |
| Details in WordPress Admin | 9/9 |
| Client feedback in the widget (Chromium, Firefox, WebKit) | 67/67 each |

The debug log had no plugin entries in any suite.

**Index in use during the regression:** after content is indexed, the regression suites run with the index active.
This was confirmed in the retrieval suite: one failure appeared there with the index, an owner phrase added to
Related words after indexing. It was fixed by also searching a phrase's words, and the suite passed.

**Coding standards:** WordPress Coding Standards (`phpcs.xml`) report no errors or warnings, and `php -l` passes on
PHP 7.4.

## 3. Performance: 1.3.0 search vs index

**How it was measured:**
- Script: `tests/v14/perf.php`.
- Synthetic Knowledge Bases of about 100, 1,000, 5,000 and 20,000 passages, each passage about 1,000 characters.
- Each engine answered 65 questions (60 on topic, 5 unrelated), 3 runs each, through the full visitor reply path
  (`AICXA_Responder::reply`).
- For the 1.3.0 search, its queries were redirected to the same synthetic tables.
- Local machine: 2 CPU cores, PHP 8.3, MariaDB 10.11.
- **Times are not Hostinger times.**

| Passages | 1.3.0 p50 / p95 / max (ms) | Index p50 / p95 / max (ms) | Memory per reply, max (1.3.0 / index) | Precision@1 (both) | Unrelated answered (both) |
|---|---|---|---|---|---|
| 100 | 16.5 / 40.2 / 54.4 | 13.0 / 45.8 / 59.8 | 2.29 / 2.45 MB | 0.93 | 0 |
| 1,001 | 36.9 / 117.5 / 123.5 | 50.0 / 75.5 / 86.3 | 6.45 / 3.86 MB | 1.00 | 0 |
| 5,004 | 101.4 / 160.8 / 179.0 | 53.9 / 88.8 / 101.4 | 6.64 / 3.90 MB | 1.00 | 0 |
| 20,003 | 223.4 / 374.3 / 700.7 | 75.2 / 172.7 / 188.7 | 6.78 / 3.88 MB | 1.00 | 0 |

**100-passage repeat:** with 10 runs, 1.3.0 p95 was 47.0 ms and index p95 was 43.8 ms. At this size the difference is
measurement noise; most of the time goes to composing the answer, which is the same code for both engines.

**What the measurements show:**
- The index is faster at p95 from 1,000 passages up.
- At 20,000 passages the index p95 is less than half that of 1.3.0 (173 vs 374 ms) and stays under 300 ms. 1.3.0
  does not.
- At 1,000 passages the index p50 is higher (50 vs 37 ms) while its p95 is lower.

**Whole-request memory:**
- The test site (WordPress, WooCommerce, Elementor) uses 85.8 MB before the chat code runs. One chat reply raises
  the peak to 86.6 MB with either engine.
- The plugin's search adds under 1 MB per request. The 64 MB target cannot be reached by this test site itself; it
  depends on the site's other plugins.

**Storage:**

| Passages | Passage table + its 1.3.0 FULLTEXT | Index tables + new FULLTEXT | Terms |
|---|---|---|---|
| 100 | 0.20 + 0.78 MB | 0.23 + 0.77 MB | 269 |
| 1,001 | 1.70 + 2.63 MB | 1.77 + 1.08 MB | 291 |
| 5,004 | 8.19 + 4.63 MB | 7.27 + 3.63 MB | 317 |
| 20,003 | 33.98 + 14.63 MB | 26.95 + 11.63 MB | 411 |

The index roughly doubles the storage used for passages. The synthetic vocabulary is small (411 terms); real sites
have many more distinct words, so the terms table will be larger and the token column somewhat smaller.

**Generation time** for 20,000 passages, including indexing: 49 s.

## 4. Security review

- **SQL:**
  - Every value in SQL is prepared or is an integer list.
  - FULLTEXT search strings are built only from terms limited to letters, digits and `_`.
  - LIKE patterns are escaped.
  - Lock names are hashed.
- **Admin actions:** all 9 actions require the `aicxa_manage` capability (administrators) and a nonce. This is
  tested for editors and for a missing nonce. Redirects use `wp_safe_redirect`.
- **Output:** all admin output is escaped. Flagged passages are listed with the type of information found, never the
  value.
- **Visitor isolation:** answering reads no visitor, conversation, message, activity or note table (tested by
  capturing SQL). The index holds only published passages and contains no visitor data. The fallback log stores
  reasons and times only, no questions.
- **Synthetic data:** stored only in `{prefix}aicxa_bench_*` tables. Removal drops exactly those four tables. Live
  tables are unchanged (tested with CHECKSUM TABLE).
- **No outbound requests:** no network requests, external services, AI models, API keys or paid dependencies.
  Licences unchanged (GPL-2.0-or-later code only).
- **Failure modes:**
  - Database errors and exceptions in the index path are caught and fall back.
  - Error text is recorded for administrators only and never reaches visitors.

## 5. Known limitations

1. **Retrieval, not generation.** The index improves ranking; it does not understand meaning.
   - Paraphrases with no shared words still fail in both engines (for example "How long until SEO starts working?").
     This is M2 work.
   - No generative AI or ChatGPT-level reasoning is provided or claimed.
2. **Non-Latin scripts.** Words in Indian and other non-Latin scripts are indexed as whole words, without stemming
   or synonyms.
3. **Personal-information detection is pattern-based.**
   - Names and postal addresses are not detected.
   - Numbers written like phone numbers (for example dotted 10-digit references) can be flagged, and need approval
     or the allow-list.
4. **Approval history.** Until the M5 audit log, only the current approval (user and time) is stored. Revocations
   leave no history.
5. **Changes made outside the plugin's hooks.** A page edited directly in the database or by a plugin that bypasses
   WordPress hooks is not used by the index until the daily repair (or a rebuild) re-syncs it. Outdated text is never
   answered.
6. **Concurrent saves.** They are serialised with MySQL `GET_LOCK`. If a host disables named locks, the daily
   recount corrects any difference in word statistics.
7. **No Hostinger results yet.** All performance figures are from the local test machine. The acceptance targets
   (p95 no worse than 1.3.0 and under 300 ms; memory under 64 MB per request) must be confirmed on DEV with Settings
   → Search index → "Run benchmark", and with synthetic data if the DEV Knowledge Base is small.
8. **Small evaluation set.** The quality evaluation uses 55 questions on a synthetic corpus. It shows no
   regression; it cannot show a reliable improvement.
9. **Benchmark tools differ.** The built-in synthetic benchmark measures retrieval with the index only. The 1.3.0
   comparison at large sizes comes from `tests/v14/perf.php`, which is not part of the plugin.
10. **Storage.** The index roughly doubles the storage used for passages. A storage warning appears above 250 MB, or
    above 25% of the database once the plugin tables exceed 25 MB.

## 6. What was not tested

- The DEV site and Hostinger (no access from this environment).
- Real website content: by your instruction, none was used or committed.

## 7. Manual test instructions (DEV)

1. **Back up.** Take a backup of the DEV database and `wp-content/plugins/ai-customer-experience`.
2. **Install.** Plugins → Add New → Upload Plugin → the 1.4.0 ZIP → "Replace current with uploaded".
   Expected: version 1.4.0, still active.
3. **Check the build.** Open Settings → Search index.
   - Expected: "Index status" goes from Pending/Building to Complete within a few minutes. Refresh, or click
     "Continue building now".
   - Until then, "Used for chat answers now" shows "Previous search (1.3.0)".
4. **Ask questions in the chat.** Ask your usual questions, for example hours, address, a service, a price, an
   unrelated question and a private request.
   - Expected: same or better answers; unrelated and private questions handled as in 1.3.0.
   - Fallback counters stay at zero after the build.
5. **Run the benchmark.** Click "Run benchmark" and note the p95 of both engines.
   - Target: index p95 ≤ 1.3.0 p95 and under 300 ms; memory per reply well under 64 MB.
   - Optional for larger sizes: tick the backup box, create 5,000 or 20,000 synthetic passages ("Continue" until
     done), click "Run synthetic benchmark", then "Remove synthetic data".
6. **Review flagged passages.** Check "Passages that may contain personal information".
   - Approve passages that only contain public details, or add those details to Settings → Content Scanner →
     "Public contact details on your pages".
   - Confirm that a flagged passage is not used until approved.
7. **Check invalidation.** Edit a page (change a sentence) and ask about the new sentence: it should be answered at
   once. Set the page to Draft: it should no longer be used. Publish it again.
8. **Test the emergency switch.** Settings → Content Scanner → "Search engine for chat answers" → "Previous search
   (1.3.0) only" → Save. Ask a question: the tab shows the previous search in use. Switch back to automatic.
9. **Optional rollback test.** Upload the 1.3.0 ZIP with "Replace current with uploaded". The chat should keep
   working. Upload 1.4.0 again: the index rebuilds.
10. **Send the results.** Send me the benchmark numbers and anything unexpected.

## 8. Final ZIP

| Item | Value |
|---|---|
| File | `ai-customer-experience.zip` |
| Version | 1.4.0 (schema 1.4.0) |
| Files | 209 |
| SHA-256 | `a82d494cffe8f3d98346aa21b24530f60cc7888f9899d8a087180d0629e26d37` |
| Built from | `develop` commit abaf37d (the documentation commit after it does not change the ZIP: docs are not packaged and the file timestamps come from the last plugin-file commit) |

**Final ZIP re-check.** These suites were re-run against the final ZIP:

| Suite | Result |
|---|---|
| search index (`search.php`) | 100 passed, 0 failed |
| retrieval (1.1 regression) | 63 passed, 0 failed |
| client feedback (1.3 regression) | 101 passed, 0 failed |
| quality evaluation | 14 passed, 0 failed |
| admin screens in Chrome | 22 passed, 0 failed |
| upgrade 1.3.0 → 1.4.0 → rollback → 1.4.0 | 32 checks plus 3 ZIP uploads, all passed |
| failed migration, retry, uninstall | 20 checks plus 1 ZIP upload, all passed |

No plugin entries in the PHP debug log.
