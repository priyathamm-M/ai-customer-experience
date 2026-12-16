# Phase 2 implementation plan: zero-external-API-cost local chatbot

**Status:** revision 2, after the architecture review of 16 December 2026. **Milestone 1 starts only after explicit
approval of this revision.**

**Product.** A locally operated WordPress chatbot with no external API cost: approved replies, rules and local
search, answered with copied website text. **It is not a generative AI system** (`ZERO-COST-ARCHITECTURE.md` §1).

## 1. Rules for every milestone

1. **Branch and approvals:**
   - work on `develop` only, in small commits; `main` is not modified
   - no GitHub release is published, and nothing is deployed to client or production sites
   - each milestone waits for explicit approval before any merge, release or deployment
2. **Preserve 1.3.0:**
   - all 1.3.0 functionality and stored data are preserved
   - existing tables are never deleted
   - the 1.3.0 search fallback is never removed
   - nothing is replaced without the full regression suite passing
3. **Releases:** each milestone is a complete, installable plugin release: 1.4.0, 1.5.0, 1.6.0, 1.7.0, 1.8.0, then
   2.0.0 if justified.
4. **The plugin must keep working if the new search fails:** fallback to 1.3.0 search, then to the default reply
   (`LOCAL-SEARCH-ENGINE-DESIGN.md` §10).
5. **Test data:** synthetic or sanitised fixtures only. No real dev-site content is committed. Real content is used
   only with explicit authorisation, in a private environment.
6. **Test reporting:** a test is reported as passed only if it was executed. Every failure, fix and harness issue is
   documented, as in the 1.2.0 and 1.3.0 test results.
7. **What every milestone delivers:**
   1. implementation summary
   2. files changed
   3. database changes
   4. security review
   5. automated test results
   6. manual test instructions
   7. known limitations
   8. a complete installable ZIP
   9. its SHA-256 checksum

   Plus: CI green on `develop`, and the CI-built ZIP identical to the tested one.

## 2. Safeguards required before Milestone 1, and where each is covered

| Safeguard | Design | Tests (milestone) |
|---|---|---|
| 1. Safe, additive database migrations | `DATABASE-INDEX-DESIGN.md` §5: new tables only; the schema version is raised only after verification; lock and retry | Fresh install, upgrade from 1.3.0, 1.2.0, 1.1.0, 1.0.0 and 0.3.0 with data; every existing row compared before and after; interrupted upgrade; failed `CREATE TABLE` (M1) |
| 2. Immediate invalidation of unpublished, excluded or deleted content | §6 of the same document: invalidation in the existing scanner hooks, plus query-time checks | Publish → unpublish, trash, private, password, delete, exclude, exclusion in settings, answer type off: never returned, even with the index hook disabled (M1) |
| 3. Fallback to 1.3.0 search | `LOCAL-SEARCH-ENGINE-DESIGN.md` §10 | Build pending or partial; tables missing; FULLTEXT missing; forced DB error; forced PHP exception; emergency switch: all answered by 1.3.0 search with the same results as 1.3.0 (M1) |
| 4. Minimum evidence and relevance checks | `LOCAL-SEARCH-ENGINE-DESIGN.md` §7 | Unrelated questions → fallback (target 0 false answers); insufficient evidence → partial or fallback (M1, refined in M3) |
| 5. Storage monitoring | `DATABASE-INDEX-DESIGN.md` §7 | Sizes reported for all plugin tables; threshold notice (basic in M1, full in M5) |
| 6. Migration, upgrade and rollback tests | §5 and §9 of the same document | Every milestone: upgrade, rollback to the previous release and to 1.3.0, re-upgrade, uninstall |
| 7. Performance on the Hostinger dev site | §3 below | After installation is approved (M1 onwards) |
| 8. Preserve 1.3.0 functionality and conversation data | the rules in §1 | The full 1.3.0 regression suite on every milestone |

## 3. Performance testing on the Hostinger dev site

Our test server is faster than shared hosting, so Hostinger figures are required. This session cannot install
plugins on the dev site. The procedure:

1. Milestone 1 includes a **built-in benchmark** in diagnostics (capability `aicxa_manage`, nonce).
   - It runs a fixed set of about 40 synthetic questions against the site's own index, with the new engine and the
     1.3.0 search.
   - It reports p50 and p95 latency, peak PHP memory, the number of candidates and the storage footprint.
   - Nothing is sent anywhere. Benchmark questions are not stored as conversations.
2. After you approve installing a milestone build on the dev site (installed by you, or by me if access is provided),
   the benchmark runs there before and after the index build.
3. **Optional, with explicit authorisation:** a temporary synthetic Knowledge Base (5,000 and 20,000 passages) on the
   dev site. It is removed afterwards, and real content is never mixed in.
4. Results go into each milestone's test results. Acceptance targets on Hostinger:
   - p95 at or below the 1.3.0 search on the same site
   - p95 under 300 ms at the dev site's size
   - peak memory under 64 MB per chat request

## 4. Milestones

### Milestone 1 (1.4.0, schema 1.4.0): compact search index and BM25 ranking

1. **Tables:** `aicxa_search_index` and `aicxa_search_terms`, created by the safe migration (§2, safeguard 1).
2. **`AICXA_Tokenizer`:** shared normalisation, stemming (existing stemmer), field weights, phrase tokens, the `x`
   prefix and the cap.
3. **`AICXA_Search_Index`:**
   - per-record sync in the existing scanner hooks, including immediate invalidation
   - relative `df` updates
   - a batched background build with a time and memory budget
   - version rebuilds and a daily rolling recount
4. **`AICXA_Ranker`:**
   - FULLTEXT candidates, with a LIKE degraded mode
   - BM25 with field and synonym weights
   - capped bonuses and grouping by page
5. **Evidence and relevance checks:** coverage, subject present, normalised strength, allowed content.
6. **Fallback guard** around step 3 of the reply flow, and the emergency switch.
7. **PII flag at index time** (basic patterns; flagged passages excluded). The full review screen is in M4. Until then,
   the Knowledge Base record screen shows the flag and lets an administrator approve, with an audit entry.
8. **Diagnostics (basic):**
   - index status, build progress and degraded mode
   - fallback counts with reasons
   - storage of all plugin tables, with the threshold notice
   - the built-in benchmark
9. **Synthetic evaluation corpus and question set**, with the metrics script.

**New tests:**
- Tokenizer.
- Index sync for each event, including invalidation with hooks disabled, and `df` correctness after concurrent syncs.
- Ranking order: synonyms, phrases, fields, length.
- Evidence checks.
- Retrieval quality: hit@1, hit@3 and MRR per question group, compared with 1.3.0.
- Fallback for every failure case.
- Privacy: private, draft and password content; excluded and deleted; PII-flagged; answer types; visitor tables never
  read by search.
- Session isolation (two guests).
- Admin permissions for the diagnostics actions.
- Storage footprint and latency at about 100, 1,000, 5,000 and 20,000 passages; peak PHP memory.
- Migration, upgrade, rollback and uninstall.
- The full 1.3.0 regression on PHP 7.4, 8.3 and 8.4, MariaDB and MySQL 8, multisite.

### Milestone 2 (1.5.0): synonyms, phrases and question understanding

1. **Synonym groups:** from about 100 to about 250 (services, local business, hours, location, pricing, e-commerce,
   support), with weights per relation.
2. **Phrase synonyms:** built-in and admin (`google my business = google business profile`), validated.
3. **Better word forms:** irregular forms and more endings.
4. **Question classification by rules:** definition, price, hours, location, how or steps, comparison, availability,
   list, contact, product.
5. **Paraphrase retrieval:** question templates ("do you do X", "can you help with X", "I need X") are normalised to
   the subject.
6. **Follow-ups:** resolved from the visitor's own previous answer.

**Tests:**
- the business and service-language set (paraphrases, synonyms, word forms)
- classification unit tests
- follow-ups within one conversation and never across guests
- no drop in any M1 metric
- the full regression

### Milestone 3 (1.6.0): improved answer composition

1. **Sentence-level extraction from approved website text:**
   - type cues and position
   - pronoun neighbours
   - a length budget
2. **Compatible evidence from multiple sources:**
   - near-duplicate removal
   - grouping per source
   - one section per subject for comparisons
3. **Contradictions:**
   - detected for the same fact (prices, hours, phone numbers, quantities for the same named item)
   - never merged
   - handled per the decision in §8, item 5
4. **Source links per section, and a sources list.**
5. **Related-question suggestions** (up to 3) from approved rules, question headings and FAQ blocks; accessible buttons.
6. **Traceability:** every factual line copied from an approved passage, or a fixed template. Verified automatically
   on every evaluation answer.

**Tests:**
- traceability across the whole evaluation set
- multiple-source answers
- contradictory fixtures
- insufficient evidence after trimming
- unrelated questions
- suggestions only from approved content
- widget rendering and accessibility (Chrome, Firefox, WebKit at 1440, 1024, 768 and 390 px)
- the full regression

### Milestone 4 (1.7.0): WooCommerce, sensitive content and privacy

1. **WooCommerce questions from local data:**
   - SKU and name lookup
   - price and sale price within the sale window
   - stock status, attributes, categories
   - the product link
   - a stock quantity only if the store shows it publicly; hidden, private and draft products never appear
2. **Sensitive information in messages:** card numbers (Luhn), IBANs, credentials, government ID formats → a warning,
   masking in storage, and no use as context.
3. **Content PII review screen:**
   - flagged passages, pattern names, masked matches, source page and link
   - approve or revoke, with an audit entry
   - an allow-list of public business details
   - re-check after changes
   - approval clears only the PII flag
4. **Private and mixed questions:** more boundary patterns. The public part is answered, the private part refused
   (1.3.0 behaviour extended).
5. **Consent and visitor isolation:** unchanged and re-tested.

**Tests:**
- product fixtures: simple, variable, sale, out of stock, hidden, private, deleted
- masking
- flag, approve, revoke, re-flag on change; approval never exposes excluded or private content
- mixed questions
- prompt-injection fixtures
- two guests
- the full regression

### Milestone 5 (1.8.0, schema 1.8.0): admin management, diagnostics and exports

1. **Search and indexing diagnostics (full):**
   - a "test a question" view showing each step, candidates, BM25 parts, the evidence decision and timings; nothing
     stored as a conversation
   - index health, flagged passages, fallback history
   - rebuild and recount with progress
2. **Storage monitoring (full):** history per build, a threshold notice, and the evaluation of the old FULLTEXT index
   (decision 5).
3. **Conversation management** (AI Customer Experience → Conversations; extends the existing 1.3.0 screen):

   | Requirement | 1.3.0 | 1.8.0 |
   |---|---|---|
   | View all conversations, paginated | yes | kept |
   | Search by conversation ID | exact ID | kept, also partial ID |
   | Search by visitor name or email | yes | kept |
   | Search by phone | no | added (digits only, so "402-555-0100" finds "(402) 555 0100") |
   | Date-range filter | yes | kept |
   | Status filter | tabs | kept |
   | Transcript and visitor details | yes; contact details only for users who may view leads | kept; details only when collected and permitted |
   | Bulk selection | close, reopen, archive, delete | plus export of the selected conversations |
   | Individual download | no | CSV, PDF and JSON buttons on the transcript |
   | Export controls | separate CSV Export page | export panel on the Conversations screen: selected, date range or current filters; format; contact details on or off |
   | Feedback | notices | success and error notices; progress bar for background exports |

4. **Formats:**
   - **CSV:**
     - one row per message with conversation columns (ID, status, start, end, source page, visitor fields if
       permitted), message columns (time, role, type, text) and answer metadata (source type, cited pages)
     - UTF-8 with BOM for Excel; works in Google Sheets
     - formula-injection protection (the existing `cell()` rule, applied to every column)
   - **PDF:**
     - a printable transcript: conversation ID, visitor details when permitted, start date, each message with its
       timestamp and role
     - generated by a small built-in PHP PDF writer (no library, no service)
     - Unicode fonts and OpenType shaping for multilingual text, including Indian languages (§8, item 1)
     - text escaped by the PDF library; control characters removed
   - **JSON:**
     - `{ "conversation": {…metadata}, "visitor": {…if permitted}, "messages": [ {id, role, type, text, time (ISO 8601 UTC), source, links} ] }`
     - built with `wp_json_encode`, with no HTML
     - a schema version field
5. **Individual and bulk exports:**
   - individual: streamed
   - bulk, small (up to 200 conversations or 5,000 messages): streamed in batches
   - bulk, large: a background job (cron) writes in batches to a protected file, with a progress endpoint and a
     protected download endpoint; files deleted 24 hours after download or on cancel; at most one running job per
     administrator
   - the limits are shown in the interface
6. **Export security:**
   - the capability `aicxa_export` (administrators by default; other roles only if explicitly granted) on every
     screen, endpoint and download
   - nonces
   - server-side validation of every ID and filter
   - jobs and files bound to the requesting user
   - conversation IDs validated against the site's own tables, so no cross-site access on multisite
   - consent and retention respected: erased or purged data cannot be exported
   - contact details excluded unless chosen and permitted
   - every export written to `aicxa_audit_log`: started, downloaded, failed and denied attempts
7. **Conversation insights**, from local data only:
   - total conversations
   - most frequent questions (normalised text, grouped)
   - unanswered questions (fallback and partial)
   - common search terms
   - frequently triggered fallback replies
   - trends over time
   - a button to turn an unanswered question into an approved reply

   The existing CSV Export page is kept unchanged (§8, item 7).

   Visitor identities are never shown in these aggregates.
8. **Phase 2 acceptance suite and checklist.**

**Tests:**
- individual CSV, PDF and JSON exports (content and escaping checked by parsing each file)
- bulk selected, date-range and filtered exports
- empty conversations
- large datasets (5,000 conversations / 100,000 messages: memory stays bounded, background job completes)
- CSV formula injection
- PDF and JSON escaping with hostile text
- unauthorized downloads: other roles, a missing or wrong nonce, another user's job, a guessed file name, direct file
  access
- cross-site isolation on multisite
- privacy erasure and retention before export
- audit entries for every case
- diagnostics permissions
- insights correctness
- the full regression

### Final: 2.0.0 (if justified)

- a consolidated release after all milestones pass acceptance
- the full benchmark and evaluation report comparing 1.3.0 with 2.0.0, including Hostinger results
- the decision on the old FULLTEXT index
- updated readme, deployment guide and acceptance checklist

## 5. Test matrix (every milestone, as applicable)

- **Search quality:**
  - exact, paraphrased, synonym and word-form questions
  - multiple sources, ambiguous, irrelevant, insufficient evidence, contradictory content
- **Privacy and security:**
  - suspected personal information, unapproved passages
  - private WordPress content, deleted and excluded content
  - mixed public and private questions, prompt injection
  - visitor session isolation, administrator permissions, unauthorized export attempts
- **Database and performance:**
  - small, medium and large Knowledge Bases
  - incremental indexing
  - migration from 1.3.0, rollback to the existing search
  - storage footprint, query latency, PHP memory
- **Exports (M5):**
  - individual CSV, PDF and JSON; bulk; date filtering
  - empty conversations, large datasets
  - CSV formula injection, unauthorized downloads, privacy and retention enforcement
- **Environments:**
  - PHP 7.4, 8.3 and 8.4; MariaDB 10.11 and MySQL 8.0; WordPress 6.6 and 7.2; multisite
  - Chrome, Firefox and WebKit for widget and admin screens
  - Hostinger dev site for performance, after approval

## 6. Estimated effort

Working sessions like those for 1.1.0–1.3.0:

| Milestone | Effort |
|---|---|
| M1 | 2–3 sessions |
| M2 | 1–2 sessions |
| M3 | 2 sessions |
| M4 | 2 sessions |
| M5 | 3 sessions (exports and diagnostics) |
| 2.0.0 | 1 session |

## 7. Approved decisions (16 December 2026 review)

1. Compact stemmed index.
2. Separate releases 1.4.0–1.8.0, then 2.0.0 if justified; every release a complete ZIP.
3. PII-flagged passages excluded from answers until approved; approval never overrides other restrictions; a review
   interface.
4. No real dev-site content in the repository; synthetic or sanitised fixtures only.
5. Keep the old FULLTEXT index for now; benchmark combined storage; evaluate removal after acceptance and once
   rollback is no longer needed.
6. Admin conversation history and export (CSV, PDF, JSON) in M5.

## 8. Final decisions on the remaining questions (16 December 2026)

1. **PDF character support.** A properly licensed Unicode font is bundled, so multilingual exports work, including
   Indian languages.
   - **Shaping.** Indian scripts (Devanagari, Bengali, Gurmukhi, Gujarati, Odia, Tamil, Telugu, Kannada, Malayalam)
     need OpenType shaping (conjuncts, vowel-sign reordering) as well as a font. Embedding a font alone renders them
     incorrectly.
   - **Plan for 1.8.0.**
     - Use the free mPDF library (GPL-2.0, pure PHP, no service) with its OpenType layout support, bundled in the
       plugin.
     - Use Noto Sans fonts (SIL Open Font License 1.1) for Latin, Cyrillic, Greek and the Indian scripts above, with
       a fallback font for symbols.
     - Both are free and have no runtime dependency. The ZIP size increase (expected 6–10 MB) is reported in M5.
   - **Confirmation needed in M5.** If you prefer not to bundle a third-party library, the alternative is a
     print-optimised transcript that the browser saves as PDF (the browser does the shaping), with no PDF writer in the
     plugin.
   - **Tests:** English, accented Latin, Hindi (Devanagari), Tamil, Bengali, Telugu, Arabic, Chinese and emoji. Text
     is extracted from each PDF and compared with the stored messages; visual snapshots for the Indian scripts.
2. **Export permissions.** Administrators only by default (the existing `aicxa_export` capability). Other roles get it
   only through an explicit permission change, for example with a role-editor plugin. No new settings screen.
3. **Audit log.**
   - Entries are kept 365 days by default; the retention period is configurable, minimum 30 days.
   - On uninstall, the audit log follows the existing "Delete all plugin data when the plugin is uninstalled"
     setting: kept when it is off, removed with all other plugin data when it is on.
4. **Large exports.**
   - **Where files go.** Protected temporary files, preferably outside the public web root: the parent folder of the
     WordPress directory, or a folder set with the `AICXA_EXPORT_DIR` constant, when writable.
   - **If the uploads folder must be used:**
     - `wp-content/uploads/aicxa-exports/`, with `index.php` and an `.htaccess` deny rule
     - random 32-character file names
     - before the first use, the plugin verifies with an HTTP request that direct access is blocked (403 or 404).
       If not, large background exports are disabled and only streamed exports are offered.
   - **Deletion.** Files are deleted 24 hours after download, or after creation if never downloaded, and on cancel.
     The content is overwritten before deletion (best effort; on SSD or copy-on-write storage the host's disk handling
     applies).
   - **Tests:** direct-access verification, deletion by cron, and that no file outlives its job.
5. **Contradictory content.**
   - Conflicting information is never presented as a single answer.
   - The visitor gets a neutral message, such as "Our website gives different information about this. Please contact
     us to confirm.", with the contact options.
   - The conflicting source statements and their URLs are stored with the reply (admin-only metadata) and shown in the
     conversation transcript and in search diagnostics.
6. **Hostinger performance tests.**
   - You install each milestone build on the dev site.
   - A temporary synthetic Knowledge Base may be created there for the large-size measurements, provided it is:
     - **isolated:** separate tables (`{prefix}aicxa_bench_*`), never read by visitor search, the Knowledge Base
       screens, exports or analytics
     - **labelled:** every row and the diagnostics screen say "synthetic benchmark data"
     - **backed up:** the tool asks you to confirm a Hostinger backup before creating it
     - **safely removable:** one action drops only the `aicxa_bench_*` tables and confirms they are gone
   - No real website content is used for it, or committed.
7. **Existing CSV Export page.** Kept unchanged, with its behaviour covered by the regression tests. The new
   Conversations export panel is added next to it.

## 9. Milestone 1 scope notes

- The audit log table arrives in M5. Until then, M1 records who approved a PII-flagged passage, and when, in the
  option `aicxa_pii_approvals` (keyed by the passage hash); the Knowledge Base record screen shows it. A revocation
  removes the approval entry (there is no history of revocations until the M5 audit log).
- M1 diagnostics live in Settings → Search index. They are extended in M5.
- As built (1.4.0): changes made without the plugin's hooks (direct database edits, a plugin removing hooks) are
  caught at query time (an index row is used only if its stored passage hash matches the passage) and by a daily
  repair pass. Concurrent saves of the same record are serialised with a database named lock (`GET_LOCK`); the daily
  df recount remains as a safety net.
