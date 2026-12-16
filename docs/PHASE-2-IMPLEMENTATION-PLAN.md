# Phase 2 implementation plan: zero external cost

**Status:** proposal for review. Implementation starts only after approval of these four documents.

**Branch and release rules:**
- All work on `develop`, in small commits, each milestone a reviewable pull request.
- Nothing is merged into `main`, published or deployed without explicit approval.
- Every milestone keeps all 1.3.0 behaviour and passes the full 1.3.0 regression suite, plus its own new tests.

## Milestone 1: search index and BM25 ranking (version 1.4.0, schema 1.4.0)

**Goal:** faster and better-ranked retrieval, and the evidence check. Answers look the same as in 1.3.0.

1. **Tables.** `aicxa_search_index` and `aicxa_search_terms`, with the FULLTEXT check, the build state and uninstall handling (`DATABASE-INDEX-DESIGN.md` §2–3, §7).
2. **`AICXA_Tokenizer`.** Shared tokenisation for content and questions: normalise, stem with the existing stemmer, field weights, phrase tokens, the `x` prefix and the cap.
3. **`AICXA_Search_Index`.**
   - sync per knowledge record, hooked after chunks are saved
   - delete on exclusion or removal
   - incremental `df`
   - background build in batches, plus a version rebuild
   - daily rolling recount
4. **`AICXA_Ranker`.**
   - FULLTEXT candidates, with a `LIKE` fallback on the token column
   - BM25 with field weights and synonym weights
   - phrase, intent and context bonuses with a cap
   - grouping by page
5. **Evidence check** (`LOCAL-SEARCH-ENGINE-DESIGN.md` §6):
   - coverage
   - subject present
   - normalised strength
   - the threshold tuned on the evaluation set
6. **Integration.** `AICXA_Responder::answer()` uses the ranker when the build is complete; otherwise it uses the 1.3.0 retriever. The output format is unchanged for the composer.
7. **Evaluation set** (`tests/v14/eval/`):
   - the dev site's public pages saved read-only as fixtures
   - about 120 labelled questions
   - the metrics script

**Tests:**
- tokenizer unit tests
- index sync: create, update, exclude, unpublish, delete, override, version rebuild; `df` correctness after each step and under concurrent syncs
- ranking: known-order cases, synonyms, phrases, field weights, length normalisation
- the evidence check: unrelated questions → fallback; partial cases
- retrieval quality: hit@1, hit@3 and MRR on the evaluation set, compared with 1.3.0. 1.4.0 must not be worse on any question group.
- performance: 1k, 5k and 20k passages; record p50 and p95; fail if p95 exceeds the 1.3.0 value at the same size
- privacy:
  - excluded, private, password-protected and draft content is never returned
  - answer content types are respected
  - visitor tables are never read by search
- session isolation: the context comes only from the visitor's own conversation (two guests)
- permissions: admin endpoints require `aicxa_manage`
- upgrade 1.3.0 → 1.4.0 with data, answers during the background build, rollback to 1.3.0, re-upgrade, uninstall
- the 1.3.0 regression suite on PHP 7.4, 8.3 and 8.4, MariaDB and MySQL 8, multisite

**Deliverable:** the ZIP, test results, benchmark report, release notes.

## Milestone 2: synonyms, phrases and question understanding (1.5.0)

1. **Lexicon:**
   - built-in groups extended (services, local business, hours, location, pricing, e-commerce, support)
   - phrase synonyms ("google my business" ↔ "google business profile", "ppc" ↔ "pay per click")
   - weights per relation
2. **Admin "Related words":** phrase support (`google my business = google business profile`) and validation.
3. **Question types:** definition, price, hours, location, how or steps, comparison, availability, list, contact. Recognised by rules; they feed the ranking bonuses and sentence scoring.
4. **Conversation context:** pronoun and ellipsis rules ("how much is it?", "and the second one?") resolved from the subject of the visitor's previous answer, as in 1.1.0, extended with the question type.

**Tests:**
- the synonym and phrase evaluation group
- question-type unit tests
- follow-up questions within one conversation and never across two guests
- the regression suite

## Milestone 3: evidence-based answer composer and related questions (1.6.0)

1. **Sentence extraction and scoring:** pronoun-aware neighbours, type cues, position.
2. **Combining evidence:** near-duplicate removal, grouping by source, comparisons by subject, conflicting values shown separately with sources.
3. **Citations:** a source link per section and a "Sources" list.
4. **Sufficiency check after trimming:** downgrade to partial or fallback when the subject is lost.
5. **Related-question suggestions:**
   - from approved-rule keywords, question-shaped headings and FAQ blocks of the source pages
   - up to 3 buttons, keyboard accessible, sent as the next message
6. **Template-only connecting sentences:** an automated "no unsupported sentence" test checks every answer in the evaluation set.

**Tests:**
- every answer line occurs in a source passage or is a template
- no answer on unrelated questions
- partial answers name what is missing
- suggestions come only from the site's own approved content
- widget rendering and accessibility of the suggestion buttons in Chrome, Firefox and WebKit at 1440, 1024, 768 and 390 px

## Milestone 4: WooCommerce products and sensitive-information detection (1.7.0)

1. **Product retrieval** from local WooCommerce data (structured data already stored by the scanner):
   - exact SKU and product-name lookup
   - price and sale price (with the sale window), stock status, attributes, categories
2. **Product answers:**
   - built from the structured facts, in the store's currency format, with the product link
   - "out of stock" is stated only when the data says so
   - the stock quantity is never stated unless the store shows it publicly
3. **Sensitive information in questions:**
   - extended patterns: card numbers with a Luhn check, IBAN, credentials ("my password is…"), government ID formats
   - the visitor is warned, the message is masked in storage and not used as context
4. **Sensitive information in content:** the index-time check (`DATABASE-INDEX-DESIGN.md` §5), with the allow-list of public business details, flagged passages excluded from answers until approved.

**Tests:**
- product questions on WooCommerce fixtures: simple, variable, sale, out of stock, hidden or private, deleted
- masking in storage
- flagged-passage exclusion and approval
- the regression suite

## Milestone 5: admin search and indexing diagnostics (1.8.0)

1. **Search test screen** (capability `aicxa_manage`, nonce-protected). Type a question and see:
   - the analysis: terms, synonyms, phrases, question type
   - the safety and approved-reply decision
   - the candidates with their BM25 parts per term
   - the evidence check result and the composed answer
   - timing per step

   Nothing from the test is stored as a visitor conversation.
2. **Index health:**
   - indexed passages compared with eligible passages
   - stale and missing rows, terms, average length
   - FULLTEXT on or off (degraded mode)
   - build progress, last recount
   - flagged passages
3. **Actions** (all batched with progress, as in the 1.3.0 scanner screen):
   - rebuild the index
   - recount the statistics
   - re-check sensitive content
4. **Search analytics** (local):
   - share of answered, partial and fallback replies
   - top unanswered questions (aggregated; visitor identity never shown here)
   - a button to turn an unanswered question into a new approved reply

**Tests:**
- permissions for each role and nonce
- no visitor data on the diagnostics screen other than aggregated question text
- rebuild and recount correctness
- browser tests of the screens

## Final: Phase 2 release candidate (2.0.0, or as agreed)

- the full benchmark at 1k, 5k and 20k passages, and on the dev site after approval
- an evaluation report comparing 1.3.0 with 2.0.0
- updated readme, deployment guide and acceptance checklist
- the ZIP and its checksum; CI green; `develop` only until approval

## Estimated effort

Working sessions of the kind used for 1.1.0–1.3.0:

| Milestone | Effort |
|---|---|
| 1 | 2 sessions |
| 2 | 1 session |
| 3 | 2 sessions |
| 4 | 1–2 sessions |
| 5 | 1–2 sessions |
| Final | 1 session |

## Decisions needed from review

1. **The index design:** the stemmed-token table with FULLTEXT and PHP BM25 (recommended), or the posting-list table (faster at small sizes, 4× larger).
2. **Version numbers:** 1.4.0 to 1.8.0 per milestone, then 2.0.0; or one 2.0.0 release at the end with the milestones on `develop` only.
3. **Content PII flagging (Milestone 4):** exclude flagged passages from answers until approved (recommended), or only warn.
4. **Evaluation data:** may the dev site's public pages be saved as test fixtures in the repository? They are public, but the repository is public too.
5. **Removing the 1.3.0 raw-text FULLTEXT index:** about 120 MB at 20,000 passages. It is not planned in Phase 2; keep it (recommended) or plan its removal after the new index has proven itself in production.
