# Database and index design (Phase 2)

**Status:** proposal for review.

**Principles:**
- Add tables; never drop or rewrite existing tables or data.
- The new index is derived data: it can always be rebuilt from `aicxa_knowledge` and `aicxa_knowledge_chunks`.
- Each site (and each multisite subsite) has its own tables, via the WordPress table prefix.

## 1. Existing tables (1.3.0, schema 1.3.0): unchanged

- `aicxa_knowledge`: one row per page, post or product. Status, inclusion, content hash, structured product data, overrides.
- `aicxa_knowledge_chunks`: retrieval passages with heading path and content.
  - FULLTEXT `ft_chunk(content)` stays, because the 1.3.0 retriever (the fallback during indexing) uses it.
  - It costs about 120 MB at 21,000 passages. It is kept in Phase 2 and could be removed in a later version, after review, once the new index has run in production. That is not planned here.
- `aicxa_knowledge.ft_content(title, extracted_content)`: unchanged.
- Visitors, conversations, messages, activity, notes: untouched by Phase 2.

## 2. New table: `{prefix}aicxa_search_index`

One row per passage that may be used in answers.

```sql
CREATE TABLE {prefix}aicxa_search_index (
  chunk_id      bigint(20) unsigned NOT NULL,      -- = aicxa_knowledge_chunks.id
  knowledge_id  bigint(20) unsigned NOT NULL,      -- = aicxa_knowledge.id
  post_type     varchar(40)  NOT NULL DEFAULT '',  -- copied for fast answer-type filtering
  heading_key   varchar(191) NOT NULL DEFAULT '',  -- normalised heading path, prefix searches
  tokens        mediumtext   NOT NULL,             -- weighted stem tokens, see below
  token_count   smallint(5) unsigned NOT NULL DEFAULT 0,   -- field-weighted length for BM25
  pii_flag      tinyint(1)  unsigned NOT NULL DEFAULT 0,   -- content check result (§5)
  index_version smallint(5) unsigned NOT NULL DEFAULT 1,   -- tokeniser/ranking version
  chunk_hash    char(64)     NOT NULL DEFAULT '',  -- chunk content hash when indexed
  updated_at    datetime     NOT NULL,
  PRIMARY KEY  (chunk_id),
  KEY knowledge (knowledge_id),
  KEY post_type (post_type),
  KEY heading_key (heading_key),
  KEY index_version (index_version)
) {charset_collate};
ALTER TABLE {prefix}aicxa_search_index ADD FULLTEXT KEY ft_tokens (tokens);   -- when supported
```

**`tokens` format.** Space-separated stems, each prefixed with `x`, repeated by field weight:

```
xlocal xlocal xlocal xseo xseo xseo xlocal_seo xgoogl xmap xbusi …
```

- The `x` prefix keeps 2-letter stems ("it", "ux") above InnoDB's minimum token length (3).
- It also stops InnoDB's built-in stop-word list from dropping meaningful stems. Our own stop words are already removed.
- Repetition carries the field-weighted term frequency. It is capped at 20 per token, so the column stays small and BM25 saturates naturally.
- Phrase tokens join stems with `_`.

**Why a separate table** instead of new columns on `aicxa_knowledge_chunks`:
- adding FULLTEXT to a large existing table rebuilds it
- a separate table can be dropped and rebuilt without touching the chunks the 1.3.0 code relies on
- rollback to 1.3.0 simply ignores it

**Measured size:** 29 MB table plus 14 MB FULLTEXT for 21,204 passages, about 2 KB per passage. That is a third of the existing raw-text FULLTEXT.

## 3. New table: `{prefix}aicxa_search_terms`

Statistics for the whole Knowledge Base.

```sql
CREATE TABLE {prefix}aicxa_search_terms (
  term  varchar(64) NOT NULL,                 -- stem or phrase token, without the x prefix
  df    int(10) unsigned NOT NULL DEFAULT 0,  -- passages containing the term
  PRIMARY KEY  (term)
) {charset_collate};
```

- **Size:** about 5,000 rows at 21,000 synthetic passages (0.3 MB). Real sites stay well under 100,000 rows.
- **Two numbers in an option** (`aicxa_search_stats`): `N` (indexed passages) and `avg_len` (average `token_count`). They are updated with every batch.
- **Read path:** the query reads only the rows for its own terms (`WHERE term IN (…)`, at most 24 rows, primary key lookups).

## 4. Keeping the index up to date (incremental)

| Event | What happens to the search index |
|---|---|
| A page is indexed or re-indexed (existing scanner, `save_indexed`, `replace_chunks`) | After the chunks are saved, `AICXA_Search_Index::sync_knowledge( $id )` runs in the same request. Stale rows of that record are deleted, new passages are tokenised, and `df` is updated for removed and added terms (+1 or −1 per term per passage, `INSERT … ON DUPLICATE KEY UPDATE`). Measured cost: about 0.4 ms per passage. |
| Manual override saved (Knowledge Base record) | Same: chunks are rebuilt by the existing code, then synced. |
| Record excluded, unpublished, made private, deleted | Rows deleted (`DELETE … WHERE knowledge_id = %d`) and `df` decremented. Excluded content is also filtered at query time by `answer_where()`, so a missed update can never expose it. |
| "Content types used in chat answers" changed | Nothing is rebuilt; the filter applies at query time through `post_type`. |
| Tokeniser or lexicon version changes (plugin update) | `index_version` lower than current → background rebuild in batches of 200 passages per cron run. The old rows stay usable until replaced. |
| Drift protection | A daily maintenance step recounts `df` for 2,000 terms per run (rolling), plus `N` and `avg_len`. A full recount is available in diagnostics. |

**Concurrency:**
- Sync of one record runs under the existing per-record processing lock (`locked_until`).
- `df` updates are relative (+1 or −1), so two records indexed at the same time cannot overwrite each other's counts.
- The daily recount corrects rare inconsistencies after crashes.

## 5. Content check for sensitive data (index time)

During tokenisation each passage is checked for patterns: emails, phone numbers, card-like numbers (with a Luhn check), IBAN, API-key-like strings.

- **Allow-list:** the business email and phone from the Contact Options settings (1.3.0), plus admin-added exceptions.
- Any other match sets `pii_flag = 1`. Flagged passages are excluded from answers (`AND s.pii_flag = 0`) and listed in diagnostics with the reason, so an administrator can fix the page or approve the passage.
- An approval is stored on the knowledge record (`manual_data`) and survives re-indexing while the passage hash is unchanged.

## 6. Search queries

**Candidates** (FULLTEXT available):

```sql
SELECT s.chunk_id, s.knowledge_id, s.token_count, s.tokens
FROM {p}aicxa_search_index s
INNER JOIN {p}aicxa_knowledge k ON k.id = s.knowledge_id
WHERE {answer_where()} AND s.pii_flag = 0 AND s.index_version = %d
  AND MATCH(s.tokens) AGAINST (%s IN NATURAL LANGUAGE MODE)
LIMIT 150;
```

**Statistics:** `SELECT term, df FROM {p}aicxa_search_terms WHERE term IN (…)`.

**Passage text for answers:** `SELECT id, content, heading_path … FROM aicxa_knowledge_chunks WHERE id IN (top 9)`.

All values go through `$wpdb->prepare()`. The `IN` lists are built from placeholders, never interpolated.

## 7. Migration, rollback, uninstall

**Schema version:** `AICXA_DB_VERSION` 1.3.0 → 1.4.0.

**Upgrade (the existing `AICXA_Database::install()`, dbDelta and the lock):**
1. Create the two tables, then add FULLTEXT where supported. The result is recorded in a new option, `aicxa_search_fulltext`.
2. Set `aicxa_search_build = {status: pending, last_chunk: 0}`. The background job indexes all eligible chunks in batches of 200, in cron and admin requests, with a time budget of 2 s per batch.
3. Until the build reports complete, `AICXA_Responder::answer()` keeps using the 1.3.0 retriever, so there is no gap in service.

**Rollback** to 1.3.0 by uploading the older ZIP:
- 1.3.0 never reads the new tables.
- Its database check sees schema 1.4.0 ≥ 1.3.0 and does nothing.
- All existing data is untouched.

**Re-upgrade:** the tables are kept. Rows with an older `chunk_hash` are re-synced by the version and hash check.

**Uninstall:** both tables and the options `aicxa_search_stats`, `aicxa_search_build` and `aicxa_search_fulltext` are added to the uninstaller's lists, which already remove all plugin data.

**Multisite:** per-site tables are created on activation for each site, as in 1.3.0.

## 8. Storage estimate

| Passages | Search index | FULLTEXT on tokens | Terms table | Notes |
|---|---|---|---|---|
| 1,000 (small business site) | ~2 MB | ~1 MB | < 0.1 MB | |
| 5,000 | ~7 MB | ~4 MB | ~0.2 MB | |
| 20,000 (large WooCommerce catalogue) | ~29 MB | ~14 MB | ~0.3–2 MB | measured at 21,204 synthetic passages |

The dev site (26 pages, about 100 passages) will need well under 1 MB.
