# Migration report: 1.3.0 → 1.4.0

## What the migration does

The migration runs once, on the first page load after the files are replaced (`AICXA_Database::maybe_upgrade()`),
under the existing upgrade lock.

1. **New tables.** `dbDelta` creates `{prefix}aicxa_search_index` and `{prefix}aicxa_search_terms`.
2. **FULLTEXT index.** It adds the `ft_tokens` FULLTEXT index on `aicxa_search_index.tokens`.
   - The result is stored in the option `aicxa_search_fulltext` (yes/no).
   - If the database cannot add it, the index uses LIKE queries. The 1.3.0 search's own FULLTEXT setting is not
     affected.
3. **Schema check.** It verifies every table and column, existing and new.
4. **When the check passes:**
   - The schema version is set to `1.4.0`.
   - The index build is queued with status `pending`.
5. **When the check fails:**
   - The schema version stays `1.3.0` and the error is recorded (`aicxa_db_last_error`).
   - The retry waits an hour, as in earlier versions.
   - The chat keeps answering with the 1.3.0 search.
6. **The build.** It runs in batches of records under a time and memory budget, through WP-cron and admin page
   loads. Settings → Search index → "Continue building now" runs a batch on demand.
   - The 1.3.0 search answers until the build is complete.
   - The index is derived data: a build starts from empty search tables and reads `aicxa_knowledge` and
     `aicxa_knowledge_chunks` only.

## What is not changed

- **Existing tables:** no existing table, column, index or row is altered or deleted. That covers `visitors`,
  `conversations`, `messages`, `activity`, `notes`, `knowledge` and `knowledge_chunks`. The tests compare a checksum
  of every row before and after.
- **Settings:** all 1.3.0 settings keep their values. Two settings are added with defaults:
  - `search_engine` = auto
  - `pii_allowlist` = empty
- **Capabilities:** unchanged.

## New options

| Option | Content |
|---|---|
| `aicxa_search_build` | build status, format version, progress |
| `aicxa_search_stats` | passage count and total weighted length |
| `aicxa_search_fallbacks` | count and last time per fallback reason (no visitor data) |
| `aicxa_search_recount` | cursor of the daily df recount |
| `aicxa_search_storage` | last storage measurement |
| `aicxa_search_benchmark` | last benchmark results |
| `aicxa_search_fulltext` | whether the FULLTEXT index exists |
| `aicxa_search_build_lock` | short-lived build lock |
| `aicxa_pii_approvals` | approved passage hashes, with user ID and time |
| `aicxa_pii_recheck` | cursor of the allow-list re-check |
| `aicxa_bench_stats`, `aicxa_bench_state` | synthetic benchmark data (only when created) |

## Rollback to 1.3.0

- **To roll back:** upload the 1.3.0 ZIP with "Replace current with uploaded".
- **What 1.3.0 does:** it re-runs its own schema check, sets the schema version back to 1.3.0 and works normally.
  - The two search tables stay in place and are ignored.
  - Data written by 1.4.0 is kept.
- **Upgrading again:**
  - The index is rebuilt automatically, because the previous schema was below 1.4.0.
  - Content changed while 1.3.0 ran is therefore included. The test adds a page during the rollback and finds it
    after the re-upgrade.

## Uninstall

- **"Delete data on uninstall" on:** all plugin tables are removed, including the search tables and any synthetic
  `aicxa_bench_*` tables. All plugin options are removed, including the new ones.
- **The setting off (the default):** all tables and settings are kept. The scheduled `aicxa_search_build` event is
  removed on deactivation.

## Tested migrations

| Path | Result |
|---|---|
| 1.3.0 → 1.4.0 with chat data, an excluded record and custom settings; answers during the build; rollback; content added on 1.3.0; re-upgrade | 32 checks pass on each of PHP 7.4, 8.3 and 8.4 |
| Failed table creation (a database VIEW occupies the new table name) → schema stays 1.3.0, error recorded, chat answers with 1.3.0 search, existing tables intact → cause removed → retry completes, index built | passes on PHP 7.4, 8.3, 8.4 |
| 0.1.0, 0.2.0, 0.3.0, 1.0.0, 1.1.0, 1.2.0 → 1.4.0 (with rollback where applicable) | pass on PHP 7.4, 8.3, 8.4 (0.1/0.2: PHP 7.4, 8.3) |
| Uninstall keeping data / deleting data | pass on PHP 7.4, 8.3, 8.4 |
| Multisite: network activation, per-site activation, per-site tables, uninstall | pass |

Details and counts are in TEST-RESULTS-1.4.0.md.
