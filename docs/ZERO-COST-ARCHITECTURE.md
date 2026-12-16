# Zero-cost architecture: AI Customer Experience Assistant, Phase 2

**Status:** proposal for review. No code has been written for it.

**Base:** version 1.3.0 on `develop` (commit 9bee384).

**Companion documents:** `LOCAL-SEARCH-ENGINE-DESIGN.md`, `DATABASE-INDEX-DESIGN.md`, `PHASE-2-IMPLEMENTATION-PLAN.md`.

## 1. Decision

The plugin answers visitors using only:
- the site's own WordPress database
- PHP code shipped in the plugin ZIP

There is no paid or external service of any kind: no AI API (OpenAI, Anthropic, Google, Cohere…), no embedding service, no vector database, no search SaaS, no hosted model and no model downloaded to the server.

Phase 2 improves the existing local engine into a proper search and answer system, using:
- BM25 relevance ranking
- word forms and synonym dictionaries
- passage and sentence extraction
- evidence checks before answering
- related questions and source links
- WooCommerce product data
- admin diagnostics

The running cost stays zero. The plugin keeps working on any WordPress host that runs 1.3.0 today: PHP 7.4–8.4, MySQL 5.7+/8.0 or MariaDB 10.3+.

## 2. What this means in practice

| | Phase 2 (local) | What it is not |
|---|---|---|
| Understanding a question | Keywords, phrases, word forms (hosting/host/hosted) and synonym groups (price/cost/fee). Question type: price, hours, comparison, example, steps… Context from the same conversation. | Not language understanding. A wording with no shared or related words cannot be matched. |
| Finding content | BM25 ranking of indexed passages from the site's published pages, posts (if allowed) and WooCommerce products. | Not semantic or vector search. |
| Writing the answer | Sentences and sections copied from the best passages, combined in a fixed format, with source links. A short fixed connecting sentence may be added. | Not generated text. Nothing is paraphrased, summarised in new words or invented. |
| When unsure | It says it could not find an approved answer and shows the contact options. | It does not guess. |

Visitor-facing wording stays as in 1.3.0: "automated replies", "a search of this website", "not from a person or AI". Admin screens and readme call this local search. The plugin must never describe itself as "AI-generated" or "ChatGPT-like". The product name "AI Customer Experience Assistant" is unchanged; whether the name stays is a business decision outside this document.

## 3. How a reply is produced

```
Visitor message
  │
  ├─ 0. Safety: privacy help; information boundary (1.3.0, extended in Phase 2)
  ├─ 1. Approved predefined replies (1.3.0 ranking: exact → phrase → all words)
  ├─ 2. Built-in replies (identity, person, follow-up, approval, contact…)
  ├─ 3. Local search (Phase 2)
  │      a. Question analysis: terms, phrases, question type, conversation context
  │      b. Candidate passages: FULLTEXT on the stemmed search index (LIKE fallback)
  │      c. BM25 ranking with field weights, synonyms, phrase and intent signals
  │      d. Evidence check: enough of the question covered by strong-enough passages?
  │      e. Answer composer: extract, combine, cite (or a partial answer that says what is missing)
  │      f. Related questions: approved rule keywords and headings from the same pages
  └─ 4. Safe fallback with contact options
```

Steps 0–2 and 4 exist in 1.3.0 and stay first. Phase 2 replaces step 3's internals. It keeps step 3's inputs and outputs (`AICXA_Responder::answer()`), so everything around it keeps working:
- the widget and REST API
- transcripts and analytics
- the `aicxa_chat_reply` filter

## 4. Components and where they live

| Component | 1.3.0 | Phase 2 |
|---|---|---|
| Content scanner, chunker, change detector | `includes/scanner/*`, about 1,200-character chunks | Kept. Each indexed chunk is also written to the new search index. |
| Word handling | `AICXA_Lexicon`: light English stemmer, about 100 related-word groups, admin "Related words" | Kept. More groups, phrase synonyms, weights per relation. |
| Question analysis | `AICXA_Query_Analyzer`: terms, facets, flags | Kept. Adds phrases, question type, a context resolver. |
| Retrieval | `AICXA_Retriever`: candidates from FULLTEXT on raw text plus `LIKE` scans; rarity computed over the candidates only | New `AICXA_Search_Index` and `AICXA_Ranker` (BM25 with Knowledge Base–wide statistics). The old retriever stays as a fallback while the index is built. |
| Answer building | `AICXA_Answer_Composer`: passage and line based | Extended: sentence-level evidence, de-duplication, evidence check, citations, related questions. |
| Products | Product facts written into chunk text | Product lookup from structured data: SKU, price, stock, attributes, categories. |
| Admin | Knowledge Base list and record, "Used in chat answers" (1.3.0) | New Search diagnostics: test a question, see each step, index health, rebuild. |

All data is stored in the site's own database tables. On multisite, each site has its own tables, Knowledge Base, settings and statistics, as today.

## 5. Why this approach

**What was measured.** On 16 December 2026, local test site only, synthetic pages with realistic English vocabulary, MariaDB 10.11, PHP 8.3. Details and the scripts are in `LOCAL-SEARCH-ENGINE-DESIGN.md` §8.

| Knowledge Base size | 1.3.0 search, median / p95 | Full posting-list BM25 index, median / storage | Proposed stemmed index + BM25, median / storage |
|---|---|---|---|
| ~1,100 passages | 101 / 131 ms | 5 ms / 6 MB | — |
| ~5,300 passages | 143 / 180 ms | 20 ms / 49 MB | — |
| ~21,200 passages | 330 / 429 ms | 97 ms / **170 MB** | **37 ms / 43 MB** (29 MB table + 14 MB FULLTEXT) |

**What the numbers show:**
- **1.3.0 slows down as content grows.** The search uses `LIKE '%word%'` scans and re-stems every candidate passage on every question.
- **1.3.0 rarity weights are unreliable.** They are computed over the candidate set only, not the whole Knowledge Base.
- **The existing FULLTEXT index on raw passage text is large:** 120 MB for 21,200 passages.
- **A classic posting-list index is fast but too large for shared hosting.** It stores one row per (word, passage).
- **The proposed design is fast and small.** It stores each passage's weighted word stems once, puts a FULLTEXT index on them to find candidates, keeps a small Knowledge Base–wide word-frequency table for BM25, and scores the top 150 candidates in PHP. This was the fastest of the three at 21,000 passages and about a quarter of the posting-list size. Its precision@1 is the same as 1.3.0's best on the benchmark (24/30).

**Ruled out:**
- external services (cost, privacy, the client's decision)
- vector or embedding search (needs a model or a service)
- running a model on the server (Hostinger shared hosting: memory and CPU limits, and the client's decision)
- Elasticsearch, Meilisearch or SQLite FTS5 (not available on standard WordPress hosting, or adds a dependency the site must run)

## 6. Constraints the design respects

1. **No new dependency.** Pure PHP and SQL that WordPress already uses. No Composer package is needed at runtime, and nothing is downloaded at runtime.
2. **Existing tables and data are kept.** Phase 2 adds two tables and fills them from existing chunks. It deletes nothing. Rollback to 1.3.0 works, because 1.3.0 ignores the new tables. Uninstall removes them with the rest.
3. **Works while indexing.** Until the new index is complete, the 1.3.0 retriever answers, so a site is never without search. Indexing runs in small batches: background cron plus the admin "Rebuild" button.
4. **Bounded cost per request.**
   - At most 150 candidates are scored.
   - At most 24 query stems are used.
   - Answers use at most 3 sources and about 1,800 characters.
   - Target: p95 under 150 ms at 20,000 passages on typical shared hosting. Our test server is faster than Hostinger, so this will be measured on the dev site after deployment.
5. **Privacy.**
   - Only published, included and indexed content is searched (`answer_where()`, as in 1.3.0).
   - Visitor messages, leads and conversations are never indexed.
   - Conversation context is read only from the visitor's own conversation.
   - The 1.3.0 information boundary runs before search.
6. **One site, one index.** No data leaves the site and nothing is shared between installations. Each site's configuration and dictionaries are independent.

## 7. Honest limits

- **Wording.** Questions phrased with words that appear nowhere on the site and in no synonym group get the fallback. Administrators can add synonym groups and approved replies.
- **Language.** English only for stemming and synonyms. Other languages fall back to exact-word matching.
- **Answers are made of the site's own sentences.** If a page is badly written or out of date, so is the answer. The evidence check reduces wrong answers but cannot judge truth.
- **No reasoning.** The engine cannot calculate, compare numbers across pages, or follow instructions in a question. Comparisons are shown side by side from the pages, as in 1.1.0.
