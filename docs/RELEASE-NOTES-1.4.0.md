# Release notes: 1.4.0 (Phase 2, Milestone 1, development build)

**Status:** development build on the `develop` branch, for review and installation on the DEV site only. It is not
a GitHub release, `main` is unchanged, and it has not been deployed to any client site.

## Summary

1.4.0 adds a local search index for chat answers. Website passages are tokenised into a compact index (two new
tables), candidates are found with a MySQL FULLTEXT index on that table, and they are ranked with BM25. An evidence
check then decides whether there is enough support for an answer. Everything runs inside WordPress and its database.
There are no external services, AI models, API keys or paid libraries.

The assistant still only quotes your own content. It does not write new text and is not generative AI.

If the index is not ready, or anything fails, the 1.3.0 search answers exactly as before.

## What is new

1. **Search index.** Two tables:
   - `aicxa_search_index`: one row per passage, with weighted stemmed tokens. Title words count ×3, headings ×2 and
     body ×1, capped at 20 per word. Owner phrases from "Related words" are also stored as one token.
   - `aicxa_search_terms`: document frequencies.

   Candidates come from a FULLTEXT index on the token column. Without FULLTEXT support there is a LIKE path.
2. **Ranking and evidence.**
   - Ranking uses BM25 (k1 = 1.2, b = 0.75), added to the existing 1.3.0 coverage score.
   - An answer or partial answer needs an evidence strength of at least 0.35 among the top three passages. Otherwise
     the reply is "no website answer".
   - An attribute word ("price", "hours") never weighs more than half the least rare subject word. This stops a rare
     attribute word from deciding the answer.
3. **Immediate invalidation.** These changes update the index at once:
   - publish, update, draft, private, password, trash, restore and delete
   - Knowledge Base exclude and include
   - passage replacement through owner overrides
   - excluded page IDs, and switching off answer content types (both applied at query time)

   Two further safeguards:
   - An index row is used only while its stored passage hash matches the passage. A change made without the plugin's
     hooks is never answered from outdated tokens, and a daily repair pass re-syncs it.
   - Saves of the same record in parallel requests are serialised with a database lock, and totals are recounted
     under a lock. A daily document-frequency recount is a safety net.
4. **Fallback and emergency switch.**
   - The 1.3.0 search answers in each of these cases:
     - while the index builds (in the background, in batches, after the update)
     - if the index format version differs
     - if a table is missing
     - on any database error or exception
   - Each fallback is counted with its reason in Settings → Search index.
   - Settings → Content Scanner → "Search engine for chat answers" → "Previous search (1.3.0) only" is the emergency
     switch.
5. **Personal information in content.**
   - **What is detected at index time:**
     - email addresses and phone numbers that are not your public contact details
     - card numbers (Luhn check)
     - IBANs (mod-97 check)
     - passwords and API keys
   - **What happens to a flagged passage:**
     - It is kept out of chat answers by both search engines until an administrator approves it.
     - Approval and revocation are available in Settings → Search index and on the Knowledge Base record. The record
       shows who approved it and when.
     - An approval covers the exact approved text: editing the passage flags it again.
     - Approval never overrides exclusion, private status or drafts.
   - **Allow-list:** Settings → Content Scanner → "Public contact details on your pages". Changing it re-checks the
     flags in batches without taking the index offline.
6. **Settings → Search index tab:**
   - status and build progress
   - fallback counters
   - passages for review (the personal information itself is not shown)
   - storage of every plugin table, including FULLTEXT data
   - a benchmark of 45 questions with both engines on this server
   - optional synthetic test data for 1,000, 5,000 or 20,000 passages in separate `aicxa_bench_*` tables. Visitors
     never see this data, a backup confirmation is required, and it can be removed in one click.
7. **Fixed:** a PHP notice ("wpdb::prepare was called incorrectly") when records were included again in the
   Knowledge Base. This was already present in 1.3.0.

## Database changes

- **Schema version:** 1.3.0 → 1.4.0 (`AICXA_DB_VERSION`, separate from the plugin version).
- **Additive only:** two new tables, a FULLTEXT index on the new table, and new options.
- **Not changed:** existing tables, columns, indexes and rows. The 1.3.0 FULLTEXT indexes are kept for the fallback.

See MIGRATION-REPORT-1.4.0.md.

## Compatibility

- WordPress 6.6+ (tested on 6.6 and 7.2)
- PHP 7.4–8.4
- MariaDB 10.11 and MySQL 8.0
- single site and multisite: each site has its own tables

## After installing on DEV

See "Manual test instructions" in TEST-RESULTS-1.4.0.md.
