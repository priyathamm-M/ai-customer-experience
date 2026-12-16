# Local search engine design (Phase 2)

**Status:** proposal for review.

**Scope:** step 3 of the reply flow ("Local search") described in `ZERO-COST-ARCHITECTURE.md`. Steps 0–2 (safety, approved replies, built-in replies) and step 4 (fallback) are unchanged from 1.3.0, apart from the extensions noted in §7.

## 1. Audit of the 1.3.0 engine

### What exists and is kept

| Part | 1.3.0 behaviour | Assessment |
|---|---|---|
| Chunker (`class-chunker.php`) | Splits each document along headings, about 1,200 characters (maximum 2,000), and records a heading path ("Pricing › Enterprise"). | Good unit for retrieval. Kept. |
| Change detection and indexer | Content hash per record. Only changed records are re-extracted and re-chunked (`content_hash`, `mark_stale`, cron and on save). | Already incremental. Phase 2 hooks into it. |
| Lexicon (`class-lexicon.php`) | Normalisation, stop words, filler words ("explain", "details"…), a light English stemmer, about 100 built-in related-word groups, administrator "Related words". | Solid base. Extended, not replaced. |
| Question analysis (`class-query-analyzer.php`) | Subject terms, "soft" terms, intent flags (explain, example, compare, advantages, technical, link, price…). | Kept. Gains phrases and question type. |
| Conversation context (`class-responder.php`) | Terms and pages of the previous answer, stored in the visitor's own conversation, reused for follow-up questions. | Kept. |
| Answer composer (`class-answer-composer.php`) | Headings, paragraphs and lists copied from passages. Says what is missing. Sources listed. | Kept as the renderer; evidence selection becomes sentence-level. |
| Approved replies, boundary, intents (1.3.0) | Ranked predefined rules; private-information refusal; mixed questions. | Unchanged, still before search. |

### Weaknesses found

1. **Rarity is computed over the candidates only.** IDF uses `count(rows)` and the document frequency inside the candidate set (`class-retriever.php`, about line 133), not the whole Knowledge Base. A word that is common on the site but rare among candidates is over-weighted, and the reverse.
2. **No length normalisation and no term frequency.** A concept counts once, whether a passage mentions it once or is about it. Long passages are not penalised.
3. **Cost grows with content.**
   - Candidates come from FULLTEXT on raw text, plus `LIKE '%stem%'` on titles and headings (always), plus `LIKE` on passage text whenever FULLTEXT finds fewer than 15 rows: full table scans.
   - Every candidate (up to 580) is re-tokenised and re-stemmed on every question.
   - Measured: 101 ms at 1,100 passages, 330 ms at 21,200 (§8).
4. **The FULLTEXT index on raw text is large and does not stem.** 120 MB for 21,200 passages. "hosting" does not find "hosted" in MySQL, so 1.3.0 compensates with `LIKE`.
5. **Weak evidence still gets answered.** On random-vocabulary benchmark text, 1.3.0 answered 3 of 5 unrelated questions (the coverage threshold is relative to the question's own words only). Real sites have less noise, but the evidence check needs an absolute component.
6. **No related-question suggestions, no admin diagnostics, no SKU or stock lookup from structured product data.**

## 2. Text processing (index time and query time)

The same pipeline runs on content and on questions, so they always match.

1. **Normalise:** lowercase; unify quotes and apostrophes; strip HTML (already plain text in chunks); remove accents for matching only (café → cafe).
2. **Tokenise:** letters and digits; keep internal apostrophes and hyphens as separators. Numbers are kept as tokens ("24", "2026"). SKU-like tokens (letters plus digits, for example `AB-1200`) are also kept joined.
3. **Stop words:** the existing `AICXA_Lexicon::STOP` list. Filler words are removed only from questions, never from content.
4. **Stem:** the existing light English stemmer (`AICXA_Lexicon::stem`), unchanged, so the index and the 1.3.0 code agree.
5. **Phrases:** stems of adjacent words are also stored as bigram tokens for known phrases. Known phrases are multi-word lexicon entries, approved-rule keywords, product names, and headings of up to 4 words. Example: `local_seo`. This lets "local SEO" outrank pages that merely contain "local" and "SEO" far apart.
6. **Field weights** (BM25F approximation): title ×3, heading path ×2, body ×1. Implemented by counting a token's frequency with the weight, capped at 20 per passage.

## 3. Synonyms and term weighting ("semantic approximation")

The plugin approximates meaning with dictionaries; it does not use a model.

| Relation | Source | Weight in the query |
|---|---|---|
| Same word or word form | stemmer | 1.0 |
| Built-in synonym group (price/cost/fee/rate) | `AICXA_Lexicon::groups()`, extended to about 250 groups for services, local business, e-commerce, support, hours, location | 0.75 |
| Administrator "Related words" (per site) | settings | 0.75, or as set |
| Phrase synonym ("google my business" ↔ "google business profile", "ppc" ↔ "pay per click") | new phrase table in the lexicon | 0.8 |
| Broader term ("hosting" ⊃ "vps") | optional, per group | 0.5 |

Expanded terms count toward a query concept at most once (max(weight × BM25 part) per concept), so synonyms cannot inflate a score.

## 4. Candidate retrieval

1. **Query stems:** each concept's stems plus synonyms and phrases, at most 24 tokens, prefixed as in the index (see `DATABASE-INDEX-DESIGN.md` §2).
2. **FULLTEXT** `MATCH(tokens) AGAINST(… IN NATURAL LANGUAGE MODE)` on the new search table, joined to `answer_where()` conditions, `LIMIT 150`. MySQL returns rows in relevance order, which is a cheap first pass.
3. **Added to the candidates:**
   - passages of pages from the previous answer (follow-ups)
   - product records matched by exact SKU or product name
   - passages whose heading contains a query phrase (indexed `LIKE 'prefix%'` on a short heading column, never a leading wildcard)
4. **Without FULLTEXT** (rare servers): `LIKE '% xstem %'` on the token column, `LIMIT 400`. Measured 7–318 ms at 21,200 passages, depending on how rare the words are. Results stay correct, just slower; this degraded mode is reported in diagnostics.

## 5. Ranking

For each candidate passage *p* and each query concept *c*, the best form match *f* is taken: its exact word, a synonym or a phrase.

```
idf(f)    = ln(1 + (N − df(f) + 0.5) / (df(f) + 0.5))            N, df: whole Knowledge Base
bm25(f,p) = idf(f) · tf(f,p)·(k1+1) / (tf(f,p) + k1·(1 − b + b·len(p)/avglen))
score(p)  = Σ_c  weight(f)·bm25(f,p)          k1 = 1.2, b = 0.75 (tunable constants)
          + phrase bonus      (query bigram present as a phrase token)
          + intent bonus      (1.1.0 flags: price, example, steps, advantages, technical…)
          + context bonus     (page used in the previous answer; follow-up questions only)
          + freshness or type (optional: product pages for product questions)
```

Bonuses are capped at 25% of the BM25 part, so they reorder close results but never rescue irrelevant ones.

Passages are then grouped by page. The best passage per page is ranked, and up to 2 more passages of the same page are kept as supporting evidence.

## 6. Evidence check

An answer is given only if all of these hold for the best page:

1. **Coverage:** the IDF-weighted share of the question's subject concepts found in the passage is at least 0.6. This is the 1.3.0 rule, kept.
2. **Subject present:** at least one non-facet concept (not only "price", "hours"…) is matched in the title, heading or body.
3. **Absolute strength:** the best passage's normalised BM25 score (score divided by the score the question would get from a passage that contains every query term once) is at least a threshold.
   - The threshold is set from the labelled evaluation set (§9). The starting point is 0.35.
   - It separates "the site really talks about this" from incidental word overlap. Benchmark: topical questions scored 4.25–23 raw BM25, unrelated ones up to 5.9, so a raw cut-off alone is not enough; the normalised score and coverage together are.
4. **Not private:** the passage does not trip the PII check (§7). Only content the administrator published is used anyway.

The outcome:
- all four pass → **answer**
- 1 or 3 fail but some concepts are found → **partial answer** that states what is missing (1.1.0 behaviour)
- otherwise → **fallback** with contact options

Clarification questions (1.1.0, "which service do you mean?") stay for very short questions with many weak matches.

## 7. Answer composition (deterministic)

1. **Identify the question:** its type (definition, price, hours, location, steps or how, comparison, yes/no availability, list, contact), concepts and flags.
2. **Retrieve:** §4 and §5.
3. **Rank:** §5. Keep up to 3 pages with up to 3 passages each.
4. **Extract:** split the passages into sentences and list items, keeping the heading context. Score each sentence by matched concepts (BM25 contribution of its tokens), type cues ("$", "per month", "Monday–Friday", numbered steps for "how"), and position (first sentence of a section +). Select the best sentences until about 1,800 characters, keeping neighbouring sentences when a pronoun opens the selected sentence ("It includes…").
5. **Combine compatible evidence:**
   - Near-duplicate sentences are dropped (Jaccard ≥ 0.6 on word shingles).
   - Sentences from different pages are grouped under each page's title.
   - For comparison questions, one section per compared subject.
   - Conflicting numbers (two different prices for the same named item) are shown with their sources and never merged.
6. **Cite:** every section carries its page link. A "Sources on this website" list is added, as in 1.1.0.
7. **Check sufficiency:** §6. If the selected sentences no longer contain the subject (after trimming), downgrade to partial or fallback.
8. **Fallback:** the configured default reply with contact options (1.3.0).

Every visitor-facing sentence is either copied verbatim from a passage (whitespace and HTML entities normalised) or one of a small set of fixed, translatable connecting sentences. Examples: "Here is what our website says about local SEO:", "I could not find the price of X on this website." No sentence is rewritten or invented. Automated tests assert this by checking that every non-template line of an answer occurs in an indexed passage.

**Related questions:** up to 3 suggestion buttons under an answer. They are drawn from:
- approved predefined-rule keywords whose rule matches the same topic
- headings phrased as questions ("How long does SEO take?") on the source pages
- FAQ blocks already detected by the scanner (`content_role = faq`)

They are never generated. Clicking one sends it as the visitor's next message.

**Sensitive information:**
- **Questions:** the 1.3.0 boundary rules are extended with patterns for IBAN, card numbers, government ID formats and credentials ("my password is…"). The visitor is told not to share them; such messages are masked in storage (digits replaced) and never used as search context.
- **Content:** at index time, passages are scanned for personal emails and phone numbers other than the configured public business ones, card-like numbers and API-key-like strings. Matches are flagged in diagnostics and those passages are excluded from answers until an administrator reviews them. Nothing is changed in the page itself.

## 8. Benchmark (16 December 2026, local test site, synthetic data)

**Setup:**
- **Content:** synthetic pages, each with one of 60 service topics plus background English vocabulary using real word frequencies (WooCommerce translation strings), about 3.5 passages of about 1,000 characters per page.
- **Questions:** 30. There are 20 topical questions ("How much does managed hosting cost and what is the warranty?"), 10 that use a synonym the site never uses ("Do you offer newsletters?"; the lexicon knows some of these), and 5 unrelated ones ("What is your favorite pizza?").
- **Measure:** precision@1 is the share of the 30 non-unrelated questions whose top source belongs to the right topic.
- **Machine:** MariaDB 10.11, PHP 8.3, a test server that is faster than shared hosting.

| Passages | Engine | Median | p95 | Precision@1 | Unrelated questions answered | Index storage |
|---|---|---|---|---|---|---|
| 1,089 | 1.3.0 (FULLTEXT + LIKE) | 101 ms | 131 ms | 23/30 | 3/5 | raw-text FULLTEXT |
| 1,089 | Posting-list BM25 in MySQL | 5 ms | 9 ms | 22/30 | — | 6 MB |
| 5,296 | 1.3.0 | 143 ms | 180 ms | 24/30 | 3/5 | |
| 5,296 | Posting-list BM25 | 20 ms | 33 ms | 22/30 | — | 49 MB |
| 21,172 | 1.3.0 | 330 ms | 429 ms | 24/30 | 3/5 | raw-text FULLTEXT 120 MB |
| 21,172 | 1.3.0 without FULLTEXT | 195 ms | 464 ms | 23/30 | 3/5 | |
| 21,172 | Posting-list BM25 | 97 ms | 175 ms | 22/30 | — | 170 MB |
| 21,204 | **Proposed: stemmed tokens + FULLTEXT + PHP BM25** | **37 ms** | **52 ms** | **24/30** | (decided by the evidence check) | **29 MB + 14 MB FULLTEXT** |

Index build time for the proposed design: 0.36 ms per passage for tokens and document frequencies, plus 1.6 s for the FULLTEXT index over 21,000 passages.

**What the numbers mean:**
- The 6 topical questions missed by every engine are synonym questions whose synonym is in no dictionary ("newsletters" for email marketing). Synonym coverage, not ranking, is the limiting factor. That is why Milestone 2 extends the dictionaries and the admin tools.
- Synthetic text is harder than real pages (random background words), so absolute precision on real sites will differ. It will be measured on the labelled real-content set (§9).

**Scripts:** `tests/bench/bench.php` and `tests/bench/bench-b.php` (copied into the repository with these documents).

## 9. Quality measurement

- **Evaluation corpus:** the dev site's public pages, read-only HTML saved as fixtures (26 pages), plus WooCommerce fixture products.
- **Labels:** about 120 questions labelled with the correct page(s):
  - the client's 22 prompts
  - paraphrases and synonyms
  - follow-ups
  - product questions
  - unrelated and private questions
- **Metrics:**
  - hit@1, hit@3 and MRR for retrieval
  - answer, partial and fallback correctness
  - "no unsupported sentence" (every line traceable to a passage or a template)
  - false-answer rate on unrelated questions (target 0)
  - p50 and p95 latency at 1k / 5k / 20k passages
- **Regression guard:** CI fails if hit@1 drops more than 2 points or any unrelated question gets an answer.
