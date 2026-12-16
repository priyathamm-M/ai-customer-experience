# Test suites

These scripts are the development test harness used to verify releases. They are
not part of the installable plugin (excluded from the ZIP by `.gitattributes`).

They expect local WordPress test sites under `/home/claude/sites/` (WordPress 7.2
and 6.6, WooCommerce, Elementor) and MariaDB/MySQL; paths are hard-coded for that
environment.

| Suite | What it covers |
|---|---|
| `m3/m2-suite.sh`, `m3/m2-test-scanner.php` | Content Scanner (Gutenberg, Classic, Elementor, WooCommerce, background indexing, change detection) |
| `m3/m3-kb.php` | Knowledge Base (statistics, search, filters, overrides, exclusion, WooCommerce data, retrieval rules) |
| `m3/run.sh`, `m3/test-lifecycle.php` | Activation, deactivation, upgrade, settings, capabilities, uninstall |
| `m3/m3-migration.sh` | Upgrades from 0.1.0 and 0.2.0 (`aca_` → `aicxa_`) including rollback |
| `m3/m3-security.php` | Admin capability/nonce checks (Knowledge Base, scanner) |
| `v1/upgrade-03.sh` | Upgrade 0.3.0 → 1.0.0 with data; interrupted/failed schema upgrade (`v11/upgrade-03.sh`: same for 1.1.0) |
| `v1/chat.php` | Public chat API: identity, ownership, replies, contact form, consent, leads, visibility, rate limits |
| `v1/admin.php` | Visitors/leads/conversations admin actions over HTTP, CSV export, analytics, privacy tools, maintenance |
| `v1/updates.sh` | GitHub update lifecycle with a simulated GitHub API (`v1/github-mock-mu.php`) |
| `v1/multisite.php` | Per-site data isolation on multisite |
| `v1/scale.php` | 20k visitors, 40k conversations, 200k messages, 5k-page knowledge base |
| `v1/widget-browser.py` | Chat widget in Chrome, Firefox and WebKit (Playwright) |
| `v1/multiclient-browser.py` | Two sites in subdirectories of one host, plain permalinks, classic and block themes |
| `v1/admin-browser.py` | Admin screens in Chrome |
| `v11/fixtures-hosting.php` | Adds six hosting-company pages (servers, VPS, data centers, security, case study, email) used by the 1.1 chat tests |
| `v11/retrieval.php` | 1.1 local search and answers: the reported question, word forms, related words, long questions, intents (detail, summary, comparison, example, advantages, technical, link), partial answers, fallback, only indexed/published/included content, Knowledge Base edits, Related words setting, formatting safety, speed |
| `v11/conversation.php` | Follow-up questions through the public chat API, context per conversation and visitor, ownership, conversations from 1.0.0, admin transcript escaping |
| `v11/answers-browser.py` | Structured answers in the widget (Chrome, Firefox, WebKit; desktop and mobile): headings, lists, sources, long replies, follow-ups, fallback, malicious reply text, history, keyboard |
| `v11/admin-answers-browser.py` | Admin transcript with structured replies; Related words setting saved and sanitised |
| `v11/upgrade-10.sh` | Upgrade 1.0.0 → 1.1.0 with chat data, rollback to 1.0.0, upgrade again |
| `v11/updates.sh`, `v11/real-config.php` | Update lifecycle 1.1.0 → simulated 1.1.1 release; built-in repository configuration |
| `v11/final-php.sh`, `v11/final-mysql8.sh`, `v11/final-browser.sh`, `v11/final-rest.sh` | Full regression runners for the 1.1.0 ZIP |
| `v12/details.php` | 1.2 visitor details before chatting through the REST API: server-side validation (18 invalid inputs), storage, lead, conversation link, no overwriting, ownership, rate limit, setting on/off, 1.1 visitors, privacy export/erasure, CSV, analytics |
| `v12/details-browser.py` | The visitor journey in the widget (Chrome, Firefox, WebKit; desktop and mobile): form first, blocking, inline errors, network failure and retry, loading state, double submission, unlocking, Knowledge Base answers, reload and reopen, keyboard |
| `v12/details-admin-browser.py` | Collected details in Visitors & Leads, transcript, settings and analytics; escaping |
| `v12/upgrade-11.sh` | Upgrade 1.1.0 (published asset) → 1.2.0 with chat data, rollback, upgrade again |
| `v12/require-details.sh` | Switches "Ask for visitor details before chatting" on or off on a test site |
| `v12/final-php.sh`, `v12/final-mysql8.sh`, `v12/final-browser.sh`, `v12/final-rest.sh` | Full regression runners for the 1.2.0 ZIP (older suites with the details setting off) |
| `v13/feedback.php` | 1.3 client feedback through the REST API and the reply engine: the 22 acceptance prompts (expected source and text, contact options, no private data, own conversation only, no false claims), 27 ordinary questions that must not be refused, approved-reply priority and matching, placeholders, contact options and settings validation, guest chat, follow-up form validation and lead creation, lead emails (recipient, once only, failure), two guest sessions, WordPress roles, CSV export authorization, privacy export and erasure, content types used in answers, default texts of earlier versions |
| `v13/feedback-browser.py` | The 1.3 widget in Chrome, Firefox and WebKit: guest chat, clickable links and contact options, follow-up form (messages, loading state, double click), keyboard (focus trap, Escape, focus return, visible focus), layouts at 1440/1024/768/390 px, launcher keeping clear of footer links (with a control run), two browsers |
| `v13/upgrade-11.sh`, `v13/upgrade-12.sh` | Upgrade 1.1.0 (published asset) and 1.2.0 (develop build) → 1.3.0 with chat data, rollback, upgrade again |
| `v13/chat.php`, `v13/retrieval.php`, `v13/conversation.php`, `v13/details.php` | 1.3 copies of earlier suites; each file says which expectation changed and why |
| `v13/dev-config.txt`, `v13/prompts.txt`, `v13/benign.txt` | Approved replies drafted for the dev site, the 22 client prompts, and 27 ordinary questions |
| `v13/footer-mu-plugin.php` | Test-only footer like the dev site's (social links bottom right) |
| `v13/final-*.sh` | Full regression runners for the 1.3.0 ZIP |

