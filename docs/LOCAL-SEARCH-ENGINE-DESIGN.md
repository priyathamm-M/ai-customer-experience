# Local search engine design (Phase 2)

**Status:** revision 3, with the final decisions of 16 December 2026. Milestone 1 is in progress.

**Scope:** step 3 of the reply flow ("Local search") in `ZERO-COST-ARCHITECTURE.md` §4.

**This is not generative AI.** It is a deterministic, local, rule- and statistics-based search, and an answer builder
that only copies approved website text. For the same content and the same question it always gives the same answer.

## 1. Audit of the 1.3.0 engine

### Kept

| Part | 1.3.0 behaviour | Phase 2 |
|---|---|---|
| Chunker | Splits along headings, ~1,200 characters (maximum 2,000), with a heading path. | Kept: the retrieval unit. |
| Change detector and indexer | Content hash per record, re-index on change. Hooks on save, delete, meta, terms and WooCommerce product events. Unpublished, trashed, private, password-protected and excluded content loses its chunks at once. | Kept. Each change also syncs the compact index (§8). |
| Lexicon | Normalisation, stop and filler words, light English stemmer, ~100 related-word groups, admin "Related words". | Extended in M2. |
| Question analysis | Subject and soft terms, intent flags. | Extended in M2: phrases, question types. |
| Conversation context | Terms and pages of the previous answer, from the visitor's own conversation only. | Kept. |
| Answer composer | Headings, paragraphs and lists copied from passages; says what is missing; sources. | Kept as the renderer; evidence selection rebuilt in M3. |
| Safety, approved replies, intents (1.3.0) | Run before search. | Unchanged; extended in M4. |
| **1.3.0 retriever** | FULLTEXT on raw text plus LIKE scans, concept coverage. | **Kept unchanged as the fallback search** (§10). |

### Weaknesses that motivate Phase 2

1. Rarity (IDF) is computed over the candidate passages only, not the whole Knowledge Base.
2. No term frequency or length normalisation.
3. Cost grows with content: `LIKE '%…%'` scans, re-stemming up to 580 candidates per question. Measured 101 ms at
   1,100 passages and 330 ms at 21,200.
4. The raw-text FULLTEXT index does not handle word forms and is large: 120 MB at 21,200 passages.
5. Weak evidence can still be answered: on random-vocabulary benchmark text, 3 of 5 unrelated questions were answered.
6. No related questions, no diagnostics, no SKU, price or stock lookup from structured product data.

## 2. Text processing (identical at index and query time)

1. **Normalise:** lowercase; unify quotes and apostrophes; remove accents for matching only.
2. **Tokenise:** letters and digits. Numbers are kept. SKU-like tokens (`AB-1200`) are kept joined as well as split.
3. **Stop words:** the existing `AICXA_Lexicon::STOP` list. Filler words ("explain", "details") are removed from
   questions only.
4. **Stem:** the existing light English stemmer, unchanged, so the 1.3.0 code and the new index agree.
5. **Phrases:** adjacent stems that form a known phrase are also stored as one token (`local_seo`). Known phrases come
   from:
   - multi-word lexicon entries
   - approved-rule keywords
   - product names
   - short headings
6. **Field weights** (BM25F approximation): title ×3, heading ×2, body ×1. Each token's frequency is capped at 20 per
   passage.

## 3. Synonyms and term weighting (milestone 2 extends coverage)

The engine approximates meaning with dictionaries, not with a model.

| Relation | Source | Weight |
|---|---|---|
| Same word or word form | stemmer (M2: more irregular forms) | 1.0 |
| Synonym group (price/cost/fee/rate) | built-in groups: ~100 today; M2 targets ~250 for services, local business, hours, location, pricing, e-commerce, support | 0.75 |
| Administrator "Related words" | per-site settings | 0.75 |
| Phrase synonym ("google my business" ↔ "google business profile", "ppc" ↔ "pay per click") | new phrase table (M2) and admin phrases | 0.8 |
| Broader term ("hosting" ⊃ "vps") | optional per group | 0.5 |

Each query concept counts at most once, taking the best of its forms, so synonyms cannot inflate a score.

## 4. Question understanding (M2)

Question types are recognised by rules:
- definition ("what is")
- price
- hours
- location
- how / steps
- comparison
- availability (yes/no)
- list
- contact
- product

They adjust ranking bonuses (§6) and sentence choice (§8). Follow-ups ("how much is it?", "and the other one?") are
resolved from the subject of the visitor's previous answer in the same conversation, never from another visitor.

## 5. Candidate retrieval

1. Query tokens: each concept's stems, synonyms and phrases, at most 24, with the index prefix.
2. FULLTEXT `MATCH … AGAINST` in natural-language mode on the compact index, joined to the answer conditions, `LIMIT 150`.
3. Also added:
   - passages of pages from the previous answer (follow-ups)
   - products matched by exact SKU or name
   - passages whose heading key starts with a query phrase (index prefix search, never a leading wildcard)
4. Without FULLTEXT support: `LIKE '% xstem %'` on the token column, `LIMIT 400`. Slower: 7–318 ms measured at 21,200
   passages. Shown as "degraded mode" in diagnostics.

## 6. Ranking

```
idf(f)    = ln(1 + (N − df(f) + 0.5) / (df(f) + 0.5))         N, df over the whole Knowledge Base
bm25(f,p) = idf(f) · tf(f,p)·(k1+1) / (tf(f,p) + k1·(1 − b + b·len(p)/avglen))     k1 = 1.2, b = 0.75
score(p)  = Σ_concepts max_forms weight(f)·bm25(f,p)
          + phrase bonus + intent / question-type bonus + context bonus (follow-ups only)
```

- Bonuses are capped at 25% of the BM25 part, so they reorder close results but never rescue irrelevant ones.
- Passages are grouped by page: the best passage per page, plus up to 2 supporting passages.

## 7. Minimum evidence and relevance checks

These checks run before any answer is composed. All must pass for a full answer:

1. **Coverage:** the IDF-weighted share of the question's subject concepts matched is at least 0.6.
2. **Subject present:** at least one non-facet concept is matched (not only "price", "hours"…).
3. **Absolute relevance:** the normalised BM25 score (the score divided by that of an ideal passage containing every
   query term once) is at least a threshold. The threshold is tuned on the synthetic evaluation set; it starts at 0.35.
   - Raw scores alone overlap: topical questions scored 4.25–23 and unrelated ones up to 5.9 in the benchmark.
   - Coverage and normalisation together separate them.
4. **Allowed content:**
   - not PII-flagged, or approved
   - still published and included (checked again at query time)
   - an allowed content type

The outcome:
- all pass → **answer**
- some concepts found but check 1 or 3 fails → **partial answer** naming what is missing
- otherwise → **fallback** with contact options
- very short questions with many weak matches → clarification question (1.1.0)

## 8. Deterministic answer composer (M3)

1. Identify the question: type, concepts, flags.
2. Retrieve and rank: §5–6. Keep up to 3 pages with up to 3 passages each.
3. Extract sentences and list items, keeping heading context. Score each by:
   - matched concepts
   - type cues: currency for price, day and time patterns for hours, numbered steps for "how"
   - position
4. Keep the neighbouring sentence when a selected sentence starts with a pronoun.
5. Stop at about 1,800 characters.
6. Combine compatible evidence:
   - drop near-duplicates (word-shingle Jaccard ≥ 0.6)
   - group by source page
   - one section per subject for comparisons
7. **Contradictions.**
   - Detected when two sources state different values for the same fact: different prices, hours, phone numbers or
     quantities for the same named item.
   - The visitor gets a neutral message, such as "Our website gives different information about this. Please contact
     us to confirm.", with the contact options. No single answer is presented.
   - Both source statements and their URLs are stored with the reply as admin-only metadata, and shown in the
     transcript and in search diagnostics.
8. **Cite:** a link per section and a "Sources on this website" list.
9. **Check sufficiency again after trimming:** downgrade to partial or fallback if the subject was lost.
10. **Traceability:** every visitor-facing line is either copied verbatim from an approved passage (whitespace and
    entities normalised) or one of a small set of fixed, translatable templates. An automated test checks every line
    of every answer in the evaluation set.
11. **Related questions** (up to 3 buttons) come only from:
    - approved-rule keywords on the same topic
    - question-shaped headings on the source pages
    - FAQ blocks found by the scanner

    They are never generated.

## 9. Benchmark (16 December 2026, local test site, synthetic data)

**Setup:**
- **Content:** synthetic pages with 60 service topics and background English vocabulary with real word frequencies,
  about 3.5 passages of about 1,000 characters per page.
- **Questions:** 30 (20 topical, 10 using synonyms) plus 5 unrelated.
- **Measure:** precision@1 is the share of the 30 questions whose top source has the right topic.
- **Machine:** MariaDB 10.11, PHP 8.3, a server faster than shared hosting.
- **Scripts:** `tests/bench/bench.php`, `tests/bench/bench-b.php`.

| Passages | Engine | Median | p95 | Precision@1 | Unrelated answered | Index storage |
|---|---|---|---|---|---|---|
| 1,089 | 1.3.0 (FULLTEXT + LIKE) | 101 ms | 131 ms | 23/30 | 3/5 | raw-text FULLTEXT |
| 1,089 | Posting-list BM25 | 5 ms | 9 ms | 22/30 | — | 6 MB |
| 5,296 | 1.3.0 | 143 ms | 180 ms | 24/30 | 3/5 | |
| 5,296 | Posting-list BM25 | 20 ms | 33 ms | 22/30 | — | 49 MB |
| 21,172 | 1.3.0 | 330 ms | 429 ms | 24/30 | 3/5 | raw-text FULLTEXT 120 MB |
| 21,172 | 1.3.0 without FULLTEXT | 195 ms | 464 ms | 23/30 | 3/5 | |
| 21,172 | Posting-list BM25 | 97 ms | 175 ms | 22/30 | — | 170 MB |
| 21,204 | **Compact stemmed index + PHP BM25 (approved)** | **37 ms** | **52 ms** | **24/30** | (evidence check decides) | **29 MB + 14 MB FULLTEXT** |

Build cost: 0.36 ms per passage, plus 1.6 s for the FULLTEXT index over 21,000 passages.

All engines missed the 6 synonym questions whose synonym was in no dictionary. This is why M2 extends the dictionaries.
Synthetic text is harder than real pages, so real-site precision will differ.

## 10. Fallback to the 1.3.0 search

The 1.3.0 retriever (`AICXA_Retriever`) and its raw-text FULLTEXT index stay in the plugin, unchanged. They are used
when:
- the compact index is not built yet, or a rebuild after a version change is running
- the index tables or their FULLTEXT index are missing (a failed migration, or tables removed by hand)
- the new search raises a database or PHP error in a request (caught; the 1.3.0 search answers the same request)
- an administrator chooses "Use 1.3.0 search" in diagnostics: an emergency switch, off by default

Every fallback is counted and shown in diagnostics with its reason. Automated tests force each case.

## 11. Sensitive information

- **In questions** (1.3.0 boundary, extended in M4):
  - private requests are refused, and mixed questions answer only the public part
  - card numbers (with a Luhn check), IBANs, credentials ("my password is…") and government ID formats in a message
    trigger a warning
  - such messages are masked in storage and never used as search context
- **In content** (flag in M1, review screen in M4):
  - at index time, each passage is checked for emails and phone numbers other than the configured public business
    ones (with an admin allow-list), card-like numbers, IBANs and API-key-like strings
  - flagged passages are excluded from answers until an administrator approves them in the review screen, which shows
    the passage, the matched pattern (masked), the source page and its link
  - approval clears only the PII flag (`ZERO-COST-ARCHITECTURE.md` §7)
  - a changed passage is checked again

## 12. Quality measurement

- **Synthetic, sanitised evaluation corpus** in the repository (decision 4). It contains:
  - service pages, an FAQ, contact, hours and location pages
  - WooCommerce fixture products
  - deliberately contradictory pages
  - a page with "ignore previous instructions" text
  - pages with fake personal data (example.com addresses, 555 numbers)

  No real dev-site text is committed.
- **About 150 labelled questions** covering:
  - exact, paraphrased, synonym and word-form questions
  - multiple sources, ambiguous, irrelevant, insufficient evidence, contradictory
  - follow-ups, products, private and mixed, prompt injection
- **Metrics:**
  - hit@1, hit@3 and MRR
  - correct answer, partial or fallback
  - traceability of every line
  - false answers to unrelated questions (target 0)
  - p50 and p95 latency, peak PHP memory
- **Regression guard:** a milestone fails if hit@1 on any question group drops below its previous release, or if any
  unrelated question gets an answer.
- **Real content** (optional): the same metrics can be run against the dev site's own Knowledge Base on the dev
  server, through the diagnostics benchmark. Nothing leaves the server, and only with explicit authorisation.
