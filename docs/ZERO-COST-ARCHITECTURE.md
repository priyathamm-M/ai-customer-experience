# Zero-cost architecture: AI Customer Experience Assistant, Phase 2

**Status:** revision 3, with the final decisions of 16 December 2026 (`PHASE-2-IMPLEMENTATION-PLAN.md` §8). Milestone 1
(1.4.0) is approved and in progress on `develop`.

**Base:** version 1.3.0 on `develop` (plugin code at 9bee384).

**Companion documents:** `LOCAL-SEARCH-ENGINE-DESIGN.md`, `DATABASE-INDEX-DESIGN.md`, `PHASE-2-IMPLEMENTATION-PLAN.md`.

## 1. What this product is and is not

**What it is.** A **zero-external-API-cost, locally operated WordPress chatbot.** Every reply is produced on the
site's own server, from:
- the site owner's approved replies
- fixed built-in rules
- a local search of the site's own published content

**What it is not.** It is **not a generative AI system**:
- it does not write new text
- it does not reason or understand language the way a large language model does
- it never calls an AI service

The product name "AI Customer Experience Assistant" is a business decision and is unchanged. Everywhere the plugin
describes how replies are made, it uses the accurate wording:

| Where | Wording (unchanged from 1.3.0 unless noted) |
|---|---|
| Chat widget | Each reply is labelled "Automated reply". The optional banner says replies "come from approved answers and a search of this website, not from a person or AI". |
| Assistant introduction | "I provide automated answers about our services, hours and how to reach the team." |
| Admin screens, readme, docs | "local search", "approved replies", "website content". Never "AI-generated", "ChatGPT-like", "smart AI answers", "understands any question". |
| Phase 2 additions (diagnostics, exports) | The same. Search diagnostics show the matching words and scores that explain each result. |

## 2. Approved decisions

| # | Decision | Status |
|---|---|---|
| 1 | Search index: the **compact stemmed index**. Stemmed tokens per passage, FULLTEXT on the tokens, Knowledge Base–wide word statistics, BM25 scored in PHP. | Approved |
| 2 | Versioning: one release per milestone, **1.4.0, 1.5.0, 1.6.0, 1.7.0, 1.8.0**, then a consolidated **2.0.0** if justified. Every release is a complete, installable plugin ZIP. | Approved |
| 3 | Personal information in content: passages that may contain personal information are **flagged automatically and excluded from public answers until an administrator approves them**. Approval never overrides other privacy, access-control or legal restrictions. A review screen shows each flagged passage and its source. | Approved |
| 4 | Test data: **no real dev-site content in the public repository.** Synthetic or sanitised fixtures only. Real content may be used only with explicit authorisation, and only in a private test environment. | Approved |
| 5 | The existing raw-text FULLTEXT index (`ft_chunk`) is **kept** for compatibility and rollback. Combined storage is benchmarked and monitored. Removal is evaluated only after the new engine passes acceptance testing and rollback is no longer required. | Approved |
| 6 | New feature: **administrator conversation history and export** (CSV, PDF, JSON; individual and bulk). | Required, in Milestone 5 |
| 7 | PDF exports use a properly licensed Unicode font with OpenType shaping, so Indian and other non-Western languages work. Exports are for administrators only by default. The audit log is kept 365 days (minimum 30) and follows the uninstall data setting. Large-export files are protected, preferably outside the web root, and deleted after 24 hours. Contradictions get a neutral contact message, with the details in admin diagnostics. Synthetic benchmark data on the dev site is allowed, isolated and removable. The CSV Export page is kept. | Final (plan §8) |

## 3. Constraints

- **Running cost:** none. No paid or external service: no AI API (OpenAI, Anthropic, Google, Cohere…), no embedding
  service, no vector database, no search SaaS. No model is hosted on, or downloaded to, the server.
- **Dependencies:** PHP and SQL that WordPress already uses. No Composer package or library is needed at runtime;
  nothing is downloaded at runtime.
- **Hosting:** shared WordPress hosting such as Hostinger: PHP 7.4–8.4, MySQL 5.7+/8.0 or MariaDB 10.3+. The plugin
  keeps working without FULLTEXT support, in a slower degraded mode.
- **Per installation:**
  - each site (and each multisite subsite) has its own tables, Knowledge Base, dictionaries, settings, statistics
    and exports
  - nothing is shared between installations
  - one site can never read or export another site's records
- **Rules from the review:**
  - all work stays on `develop`; `main` is not modified
  - no GitHub release, no deployment to client or production sites, no deleted tables, and the 1.3.0 search
    fallback is not removed
  - every release waits for explicit approval

## 4. How a reply is produced

```
Visitor message
  │
  ├─ 0. Safety: privacy help; information boundary; sensitive data in the message (1.3.0, extended in M4)
  ├─ 1. Approved predefined replies (1.3.0 ranking: exact → phrase → all words)
  ├─ 2. Built-in replies (identity, person, follow-up, approval, contact…)
  ├─ 3. Local search
  │      a. Question analysis: terms, phrases, synonyms, question type, own-conversation context
  │      b. Candidate passages from the compact index ─┐  index unavailable, incomplete or failing:
  │      c. BM25 ranking                                │  → 1.3.0 search (unchanged, always kept)
  │      d. Minimum evidence and relevance checks       │
  │      e. Deterministic answer composer, source links ┘
  │      f. Related questions from approved content
  └─ 4. Safe fallback with contact options
```

**Failure isolation.** Step 3 runs inside a guard:
- If the new index is missing, still being built, of an older version, or raises a database or PHP error, the request
  uses the 1.3.0 search instead.
- If that also fails, the visitor gets the fallback reply.
- An error never breaks the chat, and an error message never reaches the visitor.
- The failure is recorded for administrators in diagnostics.

**Content limits.** Only published, included, indexed, approved content of the content types chosen for answers is
used:
- unpublished, excluded and deleted content is invalidated immediately
- visitor messages, leads and conversations are never indexed or searched

## 5. Components

| Component | 1.3.0 | Phase 2 | Milestone |
|---|---|---|---|
| Scanner, chunker, change detector | kept | also writes each passage to the compact index | M1 |
| Compact search index, word statistics, BM25 ranker, evidence check | — | new | M1 |
| Storage and performance diagnostics (basic) | — | index status, sizes of all plugin tables including the old FULLTEXT, timings | M1 |
| Lexicon: stemmer, synonyms, phrases; question types | stemmer, ~100 groups, admin Related words | extended | M2 |
| Answer composer | passage and line based | sentence-level evidence, multiple sources, citations, contradiction handling, related questions | M3 |
| WooCommerce products | facts in chunk text | lookup from structured product data | M4 |
| Sensitive data: questions and content | information boundary | extended detection; flagged-content review screen | M1 (flag), M4 (review UI and patterns) |
| Search and indexing diagnostics, storage monitoring | — | full screens | M5 |
| Conversation management and exports (CSV, PDF, JSON), export audit log, conversation analytics | list, transcript, CSV export page | individual and bulk downloads, background jobs, audit, insights | M5 |

## 6. Why the compact stemmed index

Measured on 16 December 2026, on a local test site with synthetic data. Details are in `LOCAL-SEARCH-ENGINE-DESIGN.md`
§9.

| Knowledge Base size | 1.3.0 search, median / p95 | Full posting-list BM25, median / storage | Compact stemmed index + BM25, median / storage |
|---|---|---|---|
| ~1,100 passages | 101 / 131 ms | 5 ms / 6 MB | — |
| ~5,300 passages | 143 / 180 ms | 20 ms / 49 MB | — |
| ~21,200 passages | 330 / 429 ms | 97 ms / 170 MB | **37 ms / 43 MB** |

At 21,200 passages, the existing raw-text FULLTEXT index (kept, decision 5) used 120 MB, and the chunk table 40 MB.

**Combined plugin storage during Phase 2** at that size: chunks and knowledge (~53 MB), the old FULLTEXT (~120 MB) and
the new index (~43 MB), about 216 MB. A small business site with about 100 passages needs about 1 MB in total.
Diagnostics report these figures for each site (§5).

**Ruled out:**
- external services (cost, privacy, the client's decision)
- vector or embedding search (needs a model or a service)
- running a model on the server (shared hosting limits, the client's decision)
- Elasticsearch, Meilisearch or SQLite FTS5 (not available on standard WordPress hosting)

## 7. Privacy and security principles (all milestones)

1. **Least data:** only what an answer or an export needs is read.
2. **Visitor isolation:** a visitor reads only their own conversation (token plus ownership check, 1.3.0). Conversation
   context comes only from that conversation.
3. **Administrator access:**
   - capability checks on every admin screen, AJAX, REST and admin-post action
   - nonces on every state-changing or exporting request
   - server-side validation of every parameter
4. **Exports:**
   - require `aicxa_export`; administrators only by default
   - contact details are left out unless the administrator chooses to include them
   - CSV formula-injection protection; correct escaping in PDF and JSON
   - files are protected and deleted after 24 hours
   - every export is written to an audit log
5. **Consent and retention:** the 1.3.0 rules stay in force. Data removed by retention or privacy erasure cannot be
   exported. Visitor data is never added to the search index.
6. **Content PII flags:** they exclude passages from answers until approved. Approval clears only the PII flag; every
   other rule still applies (excluded, private, unpublished, answer content types, information boundary).
7. **Prompt injection:** a deterministic engine has no instructions to subvert. Text in pages or messages such as
   "ignore previous instructions" is treated as ordinary text, and tests confirm it changes nothing.

## 8. Honest limits

- **Wording.** Questions using words that appear nowhere on the site and in no synonym group get the fallback.
  Administrators can add synonyms and approved replies.
- **Language.** English stemming and synonyms only. Other languages match exact words.
- **Answers come from the site's own sentences.** Outdated or unclear pages give outdated or unclear answers. The
  evidence check reduces wrong answers but cannot judge truth.
- **No calculation or reasoning across pages.** Comparisons are shown side by side; conflicting statements are never
  merged.
- **Performance** was measured on a faster test server. Hostinger figures will be measured on the dev site after
  installation is approved (`PHASE-2-IMPLEMENTATION-PLAN.md` §3).
