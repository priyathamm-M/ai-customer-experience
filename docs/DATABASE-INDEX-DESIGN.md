# Database and index design (Phase 2)

**Status:** revision 3, with the final decisions of 16 December 2026. Milestone 1 (schema 1.4.0) is in progress.

**Principles:**
1. **Additive only.** Phase 2 creates new tables and options. It never drops, renames, rewrites or truncates an
   existing table, column or row.
2. **Derived data.** The search index can always be rebuilt from `aicxa_knowledge` and `aicxa_knowledge_chunks`.
   Losing it never loses customer data.
3. **One site, one set of tables.** Everything uses the site's WordPress table prefix (each multisite subsite has its
   own).

## 1. Existing tables (schema 1.3.0): unchanged

| Table | Phase 2 use |
|---|---|
| `aicxa_knowledge` | Read only. Approvals of PII-flagged passages are stored in the option `aicxa_pii_approvals` (keyed by the passage's SHA-256 `chunk_hash`, with the approving user ID and time), not in this table: an approval applies to the exact approved text, and editing the passage flags it again. No new column. |
| `aicxa_knowledge_chunks`, FULLTEXT `ft_chunk(content)` | Read; the source for the compact index. **The FULLTEXT index is kept** for the 1.3.0 fallback and rollback (decision 5). |
| `aicxa_knowledge` FULLTEXT `ft_content` | Kept, unchanged. |
| `aicxa_visitors`, `aicxa_conversations`, `aicxa_messages`, `aicxa_activity`, `aicxa_notes` | Read by conversation management and exports (M5). Never written by search; never indexed. |

## 2. New table (M1, schema 1.4.0): `{prefix}aicxa_search_index`

```sql
CREATE TABLE {prefix}aicxa_search_index (
  chunk_id      bigint(20) unsigned NOT NULL,      -- aicxa_knowledge_chunks.id
  knowledge_id  bigint(20) unsigned NOT NULL,      -- aicxa_knowledge.id
  post_type     varchar(40)  NOT NULL DEFAULT '',
  heading_key   varchar(191) NOT NULL DEFAULT '',  -- normalised heading path (prefix searches)
  tokens        mediumtext   NOT NULL,             -- weighted stem tokens (format below)
  token_count   smallint(5) unsigned NOT NULL DEFAULT 0,
  pii_flag      tinyint(1)  unsigned NOT NULL DEFAULT 0,   -- 0 none, 1 flagged, 2 flagged and approved
  pii_reason    varchar(40)  NOT NULL DEFAULT '',  -- pattern names only, never the matched value
  index_version smallint(5) unsigned NOT NULL DEFAULT 1,
  chunk_hash    char(64)     NOT NULL DEFAULT '',
  updated_at    datetime     NOT NULL,
  PRIMARY KEY  (chunk_id),
  KEY knowledge (knowledge_id),
  KEY post_type (post_type),
  KEY heading_key (heading_key),
  KEY pii_flag (pii_flag),
  KEY index_version (index_version)
) {charset_collate};
-- Added after creation, only where the server supports InnoDB FULLTEXT:
ALTER TABLE {prefix}aicxa_search_index ADD FULLTEXT KEY ft_tokens (tokens);
```

**`tokens` format:** space-separated stems, each prefixed with `x`, repeated by field-weighted frequency (capped at
20). Phrase stems are joined with `_`. For example: `xlocal xlocal xlocal xseo xseo xseo xlocal_seo xgoogl xmap …`.

- The prefix keeps 2-letter stems above InnoDB's minimum token length.
- It also stops InnoDB's own stop-word list from dropping meaningful stems.

## 3. New table (M1, schema 1.4.0): `{prefix}aicxa_search_terms`

```sql
CREATE TABLE {prefix}aicxa_search_terms (
  term varchar(64) NOT NULL,
  df   int(10) unsigned NOT NULL DEFAULT 0,   -- passages containing the term
  PRIMARY KEY  (term)
) {charset_collate};
```

**Option `aicxa_search_stats`:** `N` (indexed passages), `avg_len`, `built_at`, `version`.

## 4. New table (M5, schema 1.8.0): `{prefix}aicxa_audit_log`

This is a separate table because `aicxa_activity` is visitor-scoped and purged by visitor retention, while an export
audit trail must outlive the data it describes.

```sql
CREATE TABLE {prefix}aicxa_audit_log (
  id          bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id     bigint(20) unsigned NOT NULL DEFAULT 0,   -- WordPress user who acted
  action      varchar(40)  NOT NULL DEFAULT '',         -- export_started, export_downloaded, export_failed,
                                                        -- export_denied, pii_approved, pii_revoked, index_rebuilt …
  object_type varchar(20)  NOT NULL DEFAULT '',         -- conversation, export, passage, index
  object_ref  varchar(64)  NOT NULL DEFAULT '',         -- conversation ID, export job ID, chunk ID
  details     text DEFAULT NULL,                        -- JSON: format, counts, filters, contact details on/off
  ip_hash     char(64)     NOT NULL DEFAULT '',         -- salted hash, never the IP itself
  created_at  datetime     NOT NULL,
  PRIMARY KEY  (id),
  KEY user_created (user_id, created_at),
  KEY action_created (action, created_at)
) {charset_collate};
```

- **What is never stored:** visitor contact details and message text. Filters are stored as entered by the
  administrator; a search for an email address is stored masked.
- **Retention:** default 365 days, configurable, minimum 30 days.
- **Uninstall:** follows the existing "Delete all plugin data when the plugin is uninstalled" setting.

**Export jobs** need no table. Job state lives in a non-autoloaded option per job, `aicxa_export_job_{id}`, holding
the status, progress, filters, format, file name, owner user ID and expiry. Files are covered in §8.

## 5. Safe, additive migration

`AICXA_Database::install()` (dbDelta, the upgrade lock and retry logic from 1.0) is extended. It does not create a new
mechanism.

| Step | What happens | If it fails |
|---|---|---|
| 1 | Run `CREATE TABLE` (dbDelta) for the new tables only. dbDelta adds; it never drops. | The schema version is **not** raised. The error is recorded (`aicxa_db_last_error`), retried after an hour as in 1.0, and shown in System Status. 1.3.0 search keeps answering. |
| 2 | Verify the tables and columns exist. | Same as step 1. |
| 3 | Add FULLTEXT `ft_tokens` where supported; record `aicxa_search_fulltext = yes/no`. | `no` means degraded mode (LIKE). This is not an error. |
| 4 | Raise `aicxa_db_version` to 1.4.0 (later 1.8.0). | — |
| 5 | Set `aicxa_search_build = {status: pending, last_chunk: 0, version}`. The background build starts (§6). | — |

- **Nothing else changes** during migration: no existing row is updated or deleted, and no existing index is altered.
- **Interrupted upgrade:** the lock is released after a timeout; the next request resumes. This is the 1.0 mechanism,
  covered by existing tests.

## 6. Building and keeping the index current

**Initial and version builds:**
- Batches of 200 passages, in cron and in admin page loads.
- Each batch has a 2-second time budget and a memory guard: it stops early if more than 70% of `memory_limit` is used.
- Progress is stored in `aicxa_search_build`.
- The new search is used only when the status is `complete` and the version matches.

**Incremental updates, in the same request as the existing scanner action:**

| Event | Index action |
|---|---|
| Page or product indexed or re-indexed; manual override saved | Rows for the record are replaced; `df` adjusted (+1 or −1 per term per passage). About 0.4 ms per passage. |
| **Unpublished, trashed, made private or password-protected, deleted, excluded, or excluded by settings** | **Immediate invalidation**, in the hook that already removes the chunks (`source_unavailable`, `delete_for_post`, `set_excluded`): `DELETE FROM aicxa_search_index WHERE knowledge_id = %d` and `df` decremented. |
| Query-time protection | Every search joins `aicxa_knowledge` and applies `answer_where()` (included, published, indexed, allowed type), `pii_flag <> 1`, and the current `index_version`. A row that survived a failed hook is still never returned. |
| Content types for answers changed | No rebuild; filtered at query time. |
| Tokeniser or lexicon version change | Background rebuild; old rows are usable until replaced. |
| Drift protection | Daily rolling recount of `df` (2,000 terms per run), plus `N` and `avg_len`. A full recount is available in diagnostics. |

**Concurrency:**
- Per-record syncs run under the existing record lock.
- `df` changes are relative.
- The recount repairs rare inconsistencies.

## 7. Storage monitoring

Diagnostics show size per table (data and index, from `information_schema.TABLES`) for every plugin table, including:
- the old FULLTEXT on chunks
- the new index and its FULLTEXT (InnoDB auxiliary tables, where the server reports them)
- the terms table
- the audit log

Each is shown with its share of the database, and the figures are recorded at each full build.

A notice appears when the plugin's tables exceed a threshold: 250 MB by default, or 25% of the database, configurable.

**Measured at 21,200 synthetic passages:**

| Item | Size |
|---|---|
| Chunks | 40 MB |
| Knowledge | 13 MB |
| Old raw-text FULLTEXT | 120 MB |
| New index | 29 MB |
| New FULLTEXT | 14 MB |
| Terms | 0.3 MB |
| **Total** | **≈ 216 MB** |

**Expected for a site like the dev site** (~100 passages): about 1 MB in total.

The future evaluation of removing the old FULLTEXT (decision 5) will use these figures.

## 8. Export files (M5)

- **Small exports** (individual conversations, or up to 200 conversations or 5,000 messages) are streamed directly to
  the browser in batches, as the 1.3.0 CSV export does.
- **Large exports** run as background jobs that append batches of 200 conversations to a protected temporary file.
- **Location, in order of preference:**
  1. the folder set by the `AICXA_EXPORT_DIR` constant
  2. a folder outside the public web root (the parent of the WordPress directory), when writable
  3. `wp-content/uploads/aicxa-exports/`, with `index.php`, an `.htaccess` deny rule and random 32-character names
- **Direct-access check.** For option 3, the plugin first verifies with an HTTP request that a test file there cannot
  be downloaded directly. If it can, background exports are disabled and only streamed exports are offered.
- **Downloads** go only through an admin endpoint that checks the capability, the nonce and the job owner.
- **Deletion.** Files are deleted 24 hours after download (or after creation if never downloaded) and on cancel, by
  cron. The content is overwritten before unlinking (best effort).

## 8a. Synthetic benchmark data (M1)

**Tables.** For performance tests on the dev site, the diagnostics tool can create a temporary synthetic Knowledge
Base in its own tables:
- `{prefix}aicxa_bench_knowledge`
- `{prefix}aicxa_bench_chunks`
- `{prefix}aicxa_bench_search_index`
- `{prefix}aicxa_bench_search_terms`

They have the same structure as the real ones.

**Isolation.** Visitor search, the Knowledge Base screens, exports and analytics never read them; only the benchmark
does.

**Labelling.**
- Every synthetic title starts with "[Synthetic benchmark]".
- The diagnostics screen shows that the data exists and how large it is.

**Backup.** Before creating the data, the administrator must confirm that a backup was made.

**Removal.** "Remove synthetic data" drops only these four tables, then confirms that they no longer exist. Uninstall
also removes them.

**Content.** Generated text only; no real website content is used.

## 9. Rollback and uninstall

| Case | What happens |
|---|---|
| **Rollback** to 1.3.0 (upload the older ZIP) | 1.3.0 never reads the new tables. Its database check sees schema 1.4.0 or later, which is not lower than 1.3.0, and does nothing. Conversations, visitors, leads, the Knowledge Base and settings are untouched, and search works as in 1.3.0. |
| **Re-upgrade** | The tables are kept. Rows with an older version or `chunk_hash` are re-synced. |
| **Uninstall** (existing uninstaller, respecting the "Delete all plugin data when the plugin is uninstalled" setting) | When that setting is on: the new tables (including the audit log and any benchmark tables), options, export jobs and export folder are removed with all other plugin data. When it is off, the data is kept, as for all other plugin data. Deactivation removes nothing. |

## 10. Storage estimate

| Passages | Compact index | FULLTEXT on tokens | Terms | Old raw-text FULLTEXT (kept) |
|---|---|---|---|---|
| 100 (dev site) | < 0.5 MB | < 0.5 MB | < 0.1 MB | < 1 MB |
| 1,000 | ~2 MB | ~1 MB | < 0.1 MB | ~6 MB |
| 5,000 | ~7 MB | ~4 MB | ~0.2 MB | ~28 MB |
| 20,000 | ~29 MB | ~14 MB | ~0.3–2 MB | ~120 MB |

The sizes at 1,000 and 5,000 passages, and for the old FULLTEXT at 100 passages, are extrapolated from the
21,200-passage measurement; they will be measured in M1.
