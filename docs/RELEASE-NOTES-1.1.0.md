# AI Customer Experience Assistant 1.1.0 — release notes

Release candidate · Database schema 1.3.0 (unchanged) · Requires WordPress 6.6+ and PHP 7.4+

## Summary

Version 1.1.0 improves how the chat answers from your website content. Visitors can ask
long, conversational questions and follow-up questions. Answers are structured (headings,
paragraphs, lists) and list the pages they come from as sources. Everything still runs on
your own site. There is no AI, no external service and no API key.

## The problem this release fixes

A question such as *"Can you explain the servers more in detail instead of showing the
pages?"* got the default reply ("I could not find an answer…"). This happened even though
the site had pages about servers. Version 1.0.0 had four causes for this:

1. Every word of 3+ letters counted as a search word, so conversational words ("explain",
   "detail", "instead", "showing", "pages") were required to appear in a passage.
2. Word forms and related words were not matched.
3. Only the single best passage was used.
4. An edited page disappeared from the chat until it was indexed again.

## Changes

**Local search**
- Conversational words are ignored. The kind of answer wanted is recognised:
  explanation/more detail, summary, comparison, example, advantages, drawbacks,
  technical details, or a link.
- Matching covers page titles, headings and text, English word forms, and groups of related
  words (price/cost/"how much", security/DDoS/firewall/attack, backups/snapshots,
  shipping/delivery, hours/opening hours, and more).
- Rarer words count more. Long questions need a smaller share of their words, but at least
  two of their subjects in one passage. Passages from several pages are ranked.
- New setting **Chat Widget → Related words** lets you add words specific to your business,
  one group per line. Developers can use the `aicxa_synonyms` filter.

**Answers**
- An answer combines the relevant passages under headings, keeps lists as lists, and leaves
  out duplicate lines.
- The pages are listed under "Sources on this website".
- Every line is either text from your indexed pages or a fixed connecting sentence.
  Specifications, prices and claims are never written by the plugin.
- A "link" request gets the page links only.
- Partial answers say what is missing and offer the contact form. Examples:
  - "I could not find anything about "gpu" on this website. Here is what it says about "servers"."
  - "I could not find "opening hours" mentioned for "data centers"…"
- The default reply is used only when nothing relevant is found.

**Follow-up questions**
- These questions use the subject of the same conversation:
  - "Explain that in more detail" and "What else should I know?" give new passages, not repeats.
  - "Can you give me an example?"
  - "What are the advantages?"
  - "What about the technical side?"
  - "How much does it cost?"
  - "Can you compare them?" compares the last two subjects.
  - "Does it include backups?"
- Only the visitor's own conversation is read. The existing ownership checks (visitor ID,
  token, conversation) are unchanged. The stored context holds subject words and
  page/passage IDs only, and is never sent to the browser.

**Chat widget and admin**
- Replies are rendered with headings, paragraphs and lists. Rendering still uses text only,
  so no HTML from a reply or a page is ever interpreted.
- Long replies are shown from their start.
- Headings are announced to screen readers, and source links can be reached with the keyboard.
- The admin conversation transcript shows the same structure, with everything escaped.

**Fixes**
- An edited page now stays searchable with its previous text until it is re-indexed.
  Unpublished, private, password-protected and excluded content is still removed from the
  chat immediately.
- Indexing a page no longer leaves WordPress post globals (such as `$id`) changed.
- Build: ZIP file times are the commit time. The ZIP is still reproducible for a commit, and
  PHP OPcache picks up new files even when a ZIP is extracted with its stored file times.

## Compatibility and data

- No database changes; schema stays 1.3.0. All settings, visitors, leads, conversations,
  notes and Knowledge Base data are kept.
- One new setting, "Related words", starts empty.
- Conversations from 1.0.0 continue. Follow-ups work from the visitor's earlier questions.
- Rollback to 1.0.0 with "Replace current with uploaded" was tested.
- The Phase 2 hook `aicxa_chat_reply` is unchanged. The reply array has two new keys:
  `sources` and `context`.

## Known limitations

- This is a keyword-based search with word forms and related words, not an understanding of
  meaning. Words that never appear on the site and are in no related-word group are not
  matched.
- The built-in word forms and related words are English.
- Answer quality depends on how the pages are written. Clear paragraphs, headings and lists
  work best.
