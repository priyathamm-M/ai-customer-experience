=== AI Customer Experience Assistant ===
Contributors: omahaseocompany
Tags: chat, live chat widget, leads, knowledge base, customer experience
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Website chat widget with local automated replies, visitor and lead management, conversation history, a knowledge base built from your content, analytics and CSV export.

== Description ==

AI Customer Experience Assistant adds a chat widget to your website and gives you the tools to follow up with the people who use it. Everything runs on your own WordPress site: visitors, conversations, messages and the knowledge base are stored in your WordPress database, and **no chat data is sent to external services**.

**Replies are automated, not AI.** The current version answers visitors with predefined replies you write, answers put together from passages of your own website content (a local search, with related words and follow-up questions), and a default reply. Every reply is labelled "Automated reply" in the chat, and an optional banner explains this to visitors. Visitors can ask questions as guests, without giving personal details; when they ask for a follow-up, they can leave their name and an email address or phone number.

= Chat widget =

* Floating launcher (bottom right or bottom left), your colours, avatar and launcher icon.
* Chat window with welcome message, message history that continues across pages and visits, loading and error states, mobile full-screen layout.
* Keyboard accessible: Enter to send, Escape to close, focus handling and screen-reader labels.
* Follow-up form, shown when a visitor asks for a follow-up: full name, an email address or a phone number (at least one), optional message, consent checkbox, server-side validation, spam protection (honeypot and rate limiting) and an email notification for new leads (the result is recorded).
* Contact options: Contact Us page, public phone and email, free audit pages and other approved links, shown as buttons under the welcome message, the default reply and refused requests.
* Information boundary: requests for private information (company finances, personal contact details, client records, contracts, invoices, passwords, API keys, internal settings, other visitors' conversations and leads) are refused with an approved reply; public parts of the same question are still answered.
* Visibility: all visitors, logged-out visitors, logged-in users or administrators only (to preview before going live); desktop and mobile switches.
* Works with page caching and JavaScript minification: no visitor data is printed in the page, and the widget is isolated from theme styles (Shadow DOM).

= Automated replies =

* Approved (predefined) replies: "keywords | reply" rules for common questions, checked before website content. Exact phrases first, then keyword phrases, then all words of a keyword in any order; the most specific rule wins.
* Answers from website content: a local search of published, included Knowledge Base content finds the most relevant passages (matching titles, headings and text, word forms and related words) and combines them into a structured answer with headings and lists, with the pages as sources. Recognises requests for an explanation, more detail, a summary, a comparison, an example, advantages, technical details or a link, and follow-up questions such as "Explain that in more detail" or "Can you compare them?". When nothing relevant is found, the default reply is used; when only part of a question is covered, the answer says what is missing. Nothing is invented: answers contain only text from your pages.
* Related pages ("Pages on this website") from the same search, if enabled.
* Default reply with the contact options when nothing matches or the question is unrelated to the business.

= Visitors & Leads =

* A visitor record is created only when someone opens the chat; ordinary page views are not tracked.
* Visitors become leads when they submit the contact form or when you assign a lead status. Lead statuses: New, Qualified, Contacted, Converted, Closed.
* Visitor profile: contact details, lead status and source, consent time, first and last visit, pages viewed after opening the chat, device type, activity, conversations and internal notes. Block a visitor from the chat if needed.
* Search, filters (lead status, access, dates), sorting and bulk actions.

= Conversations =

* Full transcripts with timestamps, sender, reply source and links shown to the visitor.
* Open, closed and archived states; inactive conversations close automatically.
* Search in message text, filters, bulk actions and internal notes.

= Knowledge Base and Content Scanner =

* Indexes pages, posts, custom post types, Gutenberg and Classic Editor content, Elementor and Elementor Pro, and WooCommerce products with variations.
* Background indexing, change detection, manual edits that survive reindexing, include/exclude, product data review.

= Analytics and export =

* Visitors, conversations, messages, leads and contact forms per period; daily activity chart; lead pipeline; how messages were answered; pages where conversations start; indexing status. All figures come from your own database.
* CSV export of visitors, leads, conversations, messages and Knowledge Base records, with an option to leave out contact details.
* WordPress privacy tools: personal data export and erasure by email address, and suggested privacy policy text.

= Voice interface =

* Optional voice button that tells visitors voice conversations are not available yet. It does not request microphone access and does not record or process audio.

= Updates =

* Updates are delivered from the plugin's GitHub releases and appear on the Plugins screen like any other update. Each site's administrator decides whether they install automatically.

== Installation ==

= New installation =

1. Go to Plugins → Add New Plugin → Upload Plugin and upload `ai-customer-experience.zip`.
2. Activate the plugin. On multisite, activate it on each site that needs it (network activation is not supported).
3. Open Customer Experience → Content Scanner and click "Scan website" to build the Knowledge Base.
4. Review Customer Experience → Settings → General and Chat Widget. To test privately first, set "Widget visibility" to "Administrators only", then switch it to "All visitors".

= Upgrading from 0.3.0 =

1. Back up the site (files and database).
2. Plugins → Add New Plugin → Upload Plugin → choose the new ZIP → "Replace current with uploaded".
3. The plugin stays active. The database schema is upgraded on the next page load (schema 1.3.0, adds columns only). Settings, Knowledge Base records and manual edits are kept.
4. Check Customer Experience → Settings → System Status: all tables should show "OK".

Only this one manual upload is needed. From version 1.0.0 on, later versions arrive through the WordPress update system once the GitHub repository is configured.

= Upgrading from 0.1.x or 0.2.x =

Upload as above. The first page load also copies data from the old "aca_" tables to the "aicxa_" tables and verifies every row. The old data is kept as a rollback copy until you remove it on the System Status screen.

== Frequently Asked Questions ==

= Does this plugin use OpenAI, Claude, Gemini or another AI service? =

No. Replies are generated on your site from predefined rules and a local search of your content. The only outgoing requests the plugin makes are update checks and downloads from its GitHub repository. They contain no visitor, chat or settings data, and the site address is left out of the request headers. (GitHub, like any web server, can see the server's IP address.)

= Why doesn't the chat icon appear? =

Check that "Enable plugin features" is on, "Widget visibility" matches the visitor (for example, "Administrators only" hides it from everyone else), "Show on desktop" / "Show on mobile" are on, and clear your page cache after changing settings. Some "delay JavaScript" optimisation features load the widget only after the first scroll or click; exclude `ai-customer-experience/public/js/widget.js` from delaying if you want the launcher to appear immediately.

= Is visitor data shared between websites? =

No. Each installation stores its own visitors, conversations, Knowledge Base and settings in its own database. Updates download the plugin package only.

= What happens to my data when I deactivate or update the plugin? =

Nothing. Deactivation only stops background tasks, and updates keep all data and settings. Data is deleted only if you enable "Delete all plugin data when the plugin is uninstalled" (Settings → Data & Privacy) and then delete the plugin.

= Which data is collected from visitors? =

Only from visitors who open the chat: a random identifier stored in their browser, their messages, the pages they view after opening the chat, device type (mobile or desktop), and the contact details they choose to submit with consent. IP addresses are not stored; they are only used temporarily to prevent abuse.

== Changelog ==

= 1.4.0 =
* New local search index for chat answers (Phase 2, milestone 1). Passages of your website content are indexed in two new tables, ranked with the BM25 formula, and checked for enough supporting evidence before an answer is given. Everything runs inside WordPress and your database: no external service, AI model or API key. The assistant still only quotes your own content; it does not write new text.
* The index follows content changes at once: published, updated, unpublished, private, password-protected, trashed, deleted, excluded and included pages, Knowledge Base edits and owner overrides. Changes made without the plugin's hooks are never answered from outdated index data and are repaired by the daily check.
* Safe fallback: while the index is built after the update, if its tables are missing, or on any database error, the chat answers with the 1.3.0 search, exactly as before. Settings → Content Scanner → "Search engine for chat answers" can switch back to the 1.3.0 search at any time (emergency switch).
* Possible personal information in your content (email addresses and phone numbers other than your public contact details, card numbers, bank account numbers, passwords and API keys) is detected when content is indexed. Such passages are not used in chat answers until an administrator approves them on the Knowledge Base record; approvals can be revoked. An allow-list for public addresses and numbers ("Public contact details on your pages") is under Settings → Content Scanner.
* New Settings → Search index tab: index status, fallbacks, passages waiting for review, storage, a benchmark of your real questions with both search engines, and optional synthetic test data in separate tables (removable).
* Fixed: a PHP notice when including records in the Knowledge Base.

= 1.3.0 =
* Guest-first chat: visitors can open the chat, read the welcome message, ask questions and get answers without giving any personal details. "Ask for visitor details before chatting" (new in 1.2.0) is now off by default. Contact details are asked for only when the visitor requests a follow-up.
* Approved replies come first, in this order: the exact approved phrase, then the keyword phrase inside the question, then all words of a multi-word keyword in any order and in simple word forms ("Where is your office located?" matches "office location"). The most specific rule wins, whatever the rule order. A question with two parts can get two approved replies. Website content is searched only when no approved reply matches.
* Information boundary: requests for private information are refused with the approved reply, and the website is not searched for them. This covers company finances, personal contact details of owners and staff, other clients' records, prices, contracts and invoices, passwords and API keys, internal settings, and other visitors' conversations and leads. When a question also asks something public ("What are your hours, and what did the company earn last year?"), the public part is answered and the private part refused. Ordinary service questions (prices, contracts in general, growing revenue, getting more leads) are not affected.
* New built-in replies:
  * "Who are you?" and "Are you Google support?" get the assistant introduction, which is a new setting.
  * Requests for a person get the contact options and an honest reply: the chat cannot transfer the conversation.
  * Requests to approve a quote or price are declined, with the contact options.
  * Follow-up requests ("call me back", "I'd like a quote") open the follow-up form.
  * "How do I contact you?" gets the contact options.
  * Visitors who shared their own details by mistake are told who can see the conversation and how to have it deleted.
* New Contact Options settings: Contact Us page (found automatically at /contact-us/ or /contact/ if not set), public business phone, public business email, free SEO audit page, free AI visibility audit page and up to 5 other approved links. They appear as clickable buttons under the welcome message, the default reply, refused requests and requests for a person. Approved replies can use {contact_url}, {phone}, {email}, {seo_audit_url}, {ai_audit_url} and {site}. Web addresses, email addresses and phone numbers in replies become links.
* Follow-up form: full name, then an email address or a phone number (at least one; both are saved if given), a consent checkbox with its explanation, and an optional message. Validation is the same as the 1.2.0 details form and is enforced by the server. The form shows inline errors, a loading state and protection against double submission. The confirmation says the request was saved; it no longer says the details "were sent to the team".
* No reply claims that a person was notified, a chat was transferred, or a call or booking was arranged. The default reply and contact form prompt of earlier versions, which promised a reply, are replaced if they were never edited.
* New-lead emails are sent once per lead, even for simultaneous submissions. The result of wp_mail() is recorded in the visitor's timeline ("handed to WordPress for sending", "could not be sent", "no valid recipient"). Administrators see a notice when the last email failed or no valid recipient address is set. An invalid notification address is rejected on the settings screen. Without an address set, emails go to the site administration email.
* Knowledge Base: the new "Content types used in chat answers" setting keeps blog posts out of visitor answers while they stay indexed. The Knowledge Base list shows how many records are used in chat answers, and each record says whether, and why not, it is used.
* Accessibility: while the chat is open, Tab and Shift+Tab stay inside it at every screen size (previously only on mobile). Escape closes the chat and focus returns to the launcher. Contact options and links have visible focus indicators.
* Launcher: new settings for its distance from the side and the bottom. It now moves up just far enough not to cover website controls such as footer social links and back-to-top buttons (configurable CSS selectors; the default covers footer links).
* No database changes (schema stays 1.3.0). Settings, visitors, leads, conversations and the Knowledge Base are kept.

= 1.2.0 =
* New: visitors enter their details before chatting. When the chat opens, a welcome text and a short form appear: Full name (required), and an email address or a phone number (at least one; both are saved if given). The message box, suggestions and links stay hidden until the form is completed. The server enforces the same rule, so messages cannot be sent around the form.
* The visitor is recorded as a lead in Visitors & Leads (source "Details form before chatting"), the details are linked to the conversation and shown at the start of its transcript, and the lead notification email is sent if enabled. Details are asked once per visitor (browser): reopening the chat or reloading the page does not ask again.
* Validation on the server: letters-only names (2–100 characters, accents, apostrophes and hyphens allowed), real email address format, phone numbers with 7–15 digits. Existing details are never overwritten; a visitor is never identified by the email address or phone number they type.
* Inline error messages, loading state, protection against double submission, retry after network errors, keyboard and screen-reader support, desktop and mobile layouts.
* New settings (Chat Widget): "Ask for visitor details before chatting" (on by default) and the text above the form. Turn the setting off to keep the 1.1 behaviour.
* Analytics shows "Details entered before chatting"; the conversations CSV export includes the visitor phone number.
* Lead notification emails for phone-only leads no longer contain an empty "Email:" line.
* No database changes (schema stays 1.3.0). Settings, visitors, leads, conversations and the Knowledge Base are kept.

= 1.1.0 =
* Improved: answers from website content. A new local search (no AI, no external service) understands longer, conversational questions: words such as "explain", "in detail", "instead of showing the pages" no longer stop a question from being answered. It matches page titles, headings and text, word forms (server/servers, protect/protection) and related words (price/cost, security/DDoS/firewall, backups/snapshots), and ranks passages from several pages.
* Improved: replies are structured (headings, paragraphs, lists) and combine the relevant passages of one or more pages without repeating text. The pages are listed as "Sources on this website". Every sentence comes from your indexed content or is a fixed connecting sentence; nothing is invented.
* New: requests for an explanation, more detail, a summary, a comparison, an example, advantages, technical details or a link are recognised and answered accordingly.
* New: follow-up questions such as "Explain that in more detail", "Can you give me an example?", "What about the technical side?", "How much does it cost?" or "Can you compare them?" use the subject of the same conversation (only the visitor's own conversation is read).
* New: partial answers say what is missing ("I could not find anything about GPU on this website. Here is what it says about servers") and offer the contact form. The default reply is used only when nothing relevant is found.
* New: "Related words" setting (Settings → Chat) for words specific to your business; aicxa_synonyms filter for developers.
* Fixed: a published page that was edited disappeared from the chat until it was re-indexed. Its previous text is now used until the new text is indexed.
* Fixed: indexing a page could leave WordPress post globals (such as $id) changed for code running later in the same request.
* No database changes (schema stays 1.3.0). Settings, visitors, leads, conversations and the Knowledge Base are kept.

= 1.0.0 =
* New: chat widget on the website (launcher, chat window, conversation history, contact form with consent, mobile layout, keyboard accessibility). Fixes the missing chat launcher in 0.3.0, which had settings but no widget.
* New: local automated replies (predefined replies, answers from website content, related pages, default reply), clearly labelled as automated.
* New: Visitors & Leads screen (profiles, lead statuses, blocking, notes, activity, bulk actions) and Conversations screen (transcripts, statuses, notes, search, bulk actions).
* New: Analytics with date ranges and CSV export of visitors, leads, conversations, messages and Knowledge Base records.
* New: voice button with an honest "not available yet" notice (no microphone access).
* New: email notification for new leads; automatic closing of inactive conversations; retention clean-up.
* New: WordPress privacy export and erasure; suggested privacy policy text.
* New: updates from GitHub releases of priyathamm-M/ai-customer-experience (Plugin Update Checker 6.0) and a release packaging workflow. Only published stable releases with the ai-customer-experience.zip asset are offered; tags, branches and GitHub source ZIPs are never installed. "Update URI: false" prevents updates from an unrelated WordPress.org plugin with the same slug.
* Improved: schema upgrades are locked against concurrent runs, logged, and retried if they fail.
* Changed: development labels ("Soon", "Used from Milestone…", build progress) removed; plugin author is Omaha SEO Company.
* Database schema 1.3.0 (additive): visitors.lead_source, lead_at, lead_status_at, visitor_status, page_views, message_count.

= 0.3.0 =
* Knowledge Base screens, manual overrides with restore, include/exclude/delete, bulk actions, full WooCommerce product and variation data.
* Internal prefix changed from "aca_" to "aicxa_". Existing data is migrated and verified automatically; the old data is kept until you remove it.
* Database schema 1.2.0 (additive).

= 0.2.0 =
* Content scanner, extractors (Gutenberg, Classic, Elementor, Elementor Pro, WooCommerce), background indexing, change detection.
* Database schema 1.1.0 (additive).

= 0.1.0 =
* Foundation: database, admin interface, settings.

== Upgrade Notice ==

= 1.4.0 =
Adds a local search index (two new database tables) for better-ranked chat answers, with automatic fallback to the 1.3.0 search. Existing tables, data and settings are kept. The index is built in the background after updating; the chat keeps answering in the meantime. Review any passages flagged as possible personal information under Settings → Search index.

= 1.3.0 =
Guest-first chat with approved answers, an information boundary for private requests, contact options, a follow-up form (email or phone), honest confirmations and new-lead email results. No database changes. After updating, clear your page cache so pages load the new widget files.

= 1.2.0 =
Visitors now enter their name and an email address or phone number before chatting (on by default; can be switched off under Chat Widget). No database changes; all data and settings are kept.

= 1.1.0 =
Better answers from your website content, follow-up questions and structured replies. No database changes; all data and settings are kept.

= 1.0.0 =
Adds the chat widget, visitors, leads, conversations, analytics, export and GitHub updates. Back up before upgrading; all existing data and settings are kept.
