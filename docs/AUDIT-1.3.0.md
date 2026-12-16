# Audit before 1.3.0: client feedback

**Audited:** `develop` at 99a6dbb (version 1.2.0) and the dev site (read-only).

**Starting point.** The spec calls 1.2.0 "current stable", but on GitHub the only release is
**v1.1.0**, and `main` is 407f58f. Version 1.2.0 exists only on `develop` and was never
published. The dev site runs **1.1.0**: it serves `widget.js?ver=1.1.0`, and its readme
says `Stable tag: 1.1.0`. 1.3.0 builds on `develop` and will be tested as an upgrade from
the published 1.1.0 and from 1.2.0.

## 1. What already exists, what is incomplete, what is missing

| Requirement | State | Notes |
|---|---|---|
| Local replies only, no AI or external services | **Exists** | Replies come from `AICXA_Responder`, have provider "local" and are labelled "Automated reply". No outbound requests. |
| Rule format `keywords, … \| reply` | **Exists** | Setting `predefined_replies`; `parse_rules()` / `match_predefined()`. |
| Priority: predefined → variations → KB → fallback | **Incomplete** | Today: predefined, then built-ins, then KB, then fallback. Predefined matching uses the **first** rule whose keyword occurs anywhere as a phrase, with no exact/variation ranking. Word order, plurals and small paraphrases ("Where is your office located?" against "office location") are missed. A short keyword in an early rule beats a longer, more specific one in a later rule. |
| Predefined replies before website search | **Exists** | Yes, but a built-in rule hijacks some questions: "phone number", "email address" and "quote" are treated as requests to be contacted. "What is your phone number?" opens the contact form instead of giving the number. |
| Approved answers (hours, location, contact, SEO audit, AI visibility audit, Local SEO, Google Business Profile) | **Missing** | Configuration, not code: rules have to be entered. The values are on the dev site (see 6). |
| No false matches or unrelated excerpts | **Incomplete** | KB answers have relevance thresholds (1.1). A message mixing a public and a private question is searched as a whole, so the private part can pull in unrelated excerpts. |
| Scanner: content types | **Exists** | `post_types`. |
| Scanner: exclude individual pages and posts | **Exists** | `excluded_ids` setting, plus Exclude/Include actions in the Knowledge Base list. |
| Scanner: keep blog posts out of guest answers | **Missing** | Posts are either indexed and used, or not indexed. There is no "indexed but not used for answers". |
| Index only approved public content | **Exists** | Published only. Drafts, private, password-protected, noindex (optional) and excluded content are never indexed (`AICXA_Eligibility`). |
| Re-index after changes | **Exists** | `auto_reindex`, change detector, manual re-index. |
| Show which content is used in answers | **Incomplete** | The KB list shows status and inclusion, but not whether a page can be used in chat answers, or why not. |
| Guest-first chat | **Conflicts** | 1.2.0 made details-before-chat the default (`require_details` = true). It must become off by default. |
| Details only on explicit follow-up request | **Incomplete** | The optional contact form exists. Its chip is offered after every fallback and partial answer, and the built-in rule above opens it for ordinary questions. |
| Follow-up form: name, email **or** phone, consent, server validation | **Incomplete** | `contact()` **requires email** (phone optional), and its phone check only counts 6+ digits. The 1.2.0 details validation (name, email-or-phone, formats) is not used there. Consent is required by default (`contact_require_consent`) and is recorded. |
| Guest-to-lead without duplicates or wrong links | **Exists** | The contact form updates the visitor's own row, is checked against the visitor token, and the conversation must belong to that visitor. It will be re-tested. |
| Contact Us, phone, free SEO audit, other links | **Missing** | No business contact settings exist. Links in replies are `http(s)` only, so `tel:` and `mailto:` are dropped. Links typed inside a reply's text are not clickable. |
| Contact Us in welcome and fallback | **Missing** | |
| No false promises | **Violated** | After the contact form: "Thank you! Your details were sent to the team, who will get back to you." Contact rule: "…the team will get back to you." Default fallback: "…the team will get back to you." Email delivery is not checked. |
| Identity and approved intro | **Partly** | `assistant_name` setting exists. There is no intro, and nothing answers "who are you" / "are you Google support". |
| Ownership wording | **Missing** | Configuration (a predefined rule). |
| Information boundary (financials, personal contacts, clients, contracts, invoices, passwords, keys, settings, other visitors, leads) | **Missing** | Such questions currently go to KB search or fallback. Nothing leaks, because the KB holds only published content, but there is no explicit refusal. |
| Public part answered, private part refused | **Missing** | |
| Unrelated questions redirected | **Partly** | Fallback reply only. |
| Focus into chat, focus trap, Escape, focus back to launcher | **Exists** | `trapFocus`, Escape handler, `close()` refocuses the launcher. The 1.2.0 browser suites test it. It will be re-tested with the new links and chips. |
| Visible focus | **Exists** | `:focus-visible` styles. Each new control will be checked. |
| Launcher clear of footer controls | **Defect** | On the dev site at 1024 and 768px, the launcher (fixed bottom-right, 20px offset) covers the footer's Pinterest and Google Maps icons. At 1440 and 390px there is no overlap at the bottom of the page. |
| Visitor data only for authorized users | **Exists** | Capabilities `aicxa_view_conversations` and `aicxa_export`. Admin requests check capability plus nonce. Exports check `aicxa_export`. It will be re-tested by role. |
| Guest sessions isolated | **Exists** | Visitor UUID plus a 64-hex token (hash stored). Every conversation lookup is scoped to the visitor; a foreign conversation returns 404. |
| No visitor data in KB results | **Exists** | The KB is built only from published posts and products. Visitor tables are never indexed. |
| Sensitive responses not cached | **Exists** | Chat REST responses send `Cache-Control: no-store` plus `nocache_headers`. The plugin never writes visitor data to the object cache or transients (only rate-limit counters and a DB retry flag). |
| Retention, deletion, consent recording | **Exists** | Retention cron, WordPress privacy exporter and eraser, consent timestamp plus consent text stored with the message. |
| Lead email recipient | **Exists** | `lead_notification_email`, default: site admin email. |
| Invalid recipient rejected | **Incomplete** | `sanitize_email()` silently empties an invalid address. No message is shown and no fallback is explained. |
| Email only for real follow-up leads, no duplicates | **Mostly** | Sent once, when the visitor first becomes a lead. 1.2.0 also sends it after the details-before-chat form; that is acceptable, because it is off by default from 1.3.0. |
| Email failure handled honestly | **Missing** | The `wp_mail()` result is ignored, nothing is logged, and the visitor is told the team got the details. |
| Admin feedback when email setup is incomplete | **Missing** | |

## 2. Files that will change

- **Reply engine:** `includes/chat/class-responder.php`
  - priority order, ranked predefined matching, clause handling, boundary, identity, human/follow-up/approval/privacy intents, contact links
  - new `includes/chat/class-intents.php`: rule-based detection of boundary and intent messages, kept separate so it can be tested on its own
- **Chat API:** `includes/chat/class-chat-api.php`
  - contact validation via the shared email-or-phone validator
  - honest confirmation, email result logged, links returned
- **Settings:** `includes/class-settings.php`
  - new: contact options, intro, boundary reply, answer content types, launcher offsets and keep-clear
  - new defaults: `require_details` off, fallback text without promises
- **Frontend:** `includes/class-frontend.php` (config for contact links, intro, launcher), `public/js/widget.js`, `public/css/widget.css`
  - contact chips in the welcome and fallback
  - clickable URLs, emails and phone numbers in replies
  - `tel:` / `mailto:` links
  - follow-up form with email-or-phone
  - launcher keep-clear
- **Lead model and activity:** `includes/models/class-visitors.php` (shared validator, already there), `includes/models/class-activity.php` (email sent/failed events)
- **Knowledge Base:** `includes/models/class-knowledge-base.php` and `includes/chat/class-retriever.php` (only content types allowed for answers), `admin/views/knowledge.php` ("Used in chat answers" column, filter and summary)
- **Admin notices and settings screen:** `admin/class-admin.php`, `admin/views/partials/settings-form.php`
- **Version and docs:** `ai-customer-experience.php`, `readme.txt`, `languages/*.pot`, `docs/`, `tests/v13/`

## 3. Database impact

**None.** No new tables, no new columns and no data migration. `AICXA_DB_VERSION` stays 1.3.0. All new behaviour is driven by settings with defaults, and existing saved settings are kept. Two defaults change for sites that never saved those fields:
- `require_details` becomes off, which is the change the client asked for.
- The default fallback text no longer promises a reply.

## 4. Security risks found

1. **False promises:** the visitor is told details "were sent to the team" whatever `wp_mail()` returns. Fix: say they were saved, and log the email result.
2. **Contact form validation gaps:**
   - Phone is validated only as "6 or more digits".
   - Email is mandatory, even though the client wants email **or** phone.
   - It uses a weaker check than the 1.2.0 details form.

   Fix: one shared validator for both forms.
3. **Mixed public/private questions:** the whole message is sent to KB search, which can surface an unrelated excerpt for the private part. No private data can leak this way, since the KB holds only published content, but the answer can be misleading. Fix: detect the private clause, refuse it, and answer only the public part.
4. **An invalid notification address is silently dropped.** Fix: settings error plus a dashboard notice.
5. No authorization, CSRF or isolation weaknesses were found in the visitor, conversation, lead, export, analytics or privacy code paths. They will be re-tested with two guest sessions and with each WordPress role.

On nonces: public chat endpoints use the visitor token instead of WordPress nonces. Nonces printed into cached pages expire after 12–24 hours and would break the chat for visitors on cached pages. The token is not a cookie, so it is not exposed to CSRF. Admin actions keep capability plus nonce.

## 5. How it will be built

1. Reply engine: ranked predefined matching, the information boundary, identity and intents, clause handling, contact links. Tests.
2. Contact options settings, widget links and chips, clickable phone/email/URL. Guest-first defaults.
3. Follow-up form: email-or-phone, consent, honest confirmation, email result plus admin notices.
4. Scanner: content types allowed in answers, "Used in chat answers" in the Knowledge Base screen.
5. Launcher keep-clear and offsets; accessibility pass at 1440, 1024, 768 and 390px.
6. Acceptance tests (22 prompts), security and privacy tests, the full regression suite on PHP 7.4, 8.3 and 8.4, upgrade and rollback, ZIP.

## 6. Client content: configuration, not code

The plugin stays generic: no Omaha SEO Company text is built into it. The approved answers, identity and links are entered as settings. `docs/DEV-SITE-CONFIGURATION-1.3.0.md` lists ready-to-paste values. The address, hours, phone, email and URLs in it come from the dev site's own public pages; the client should confirm them before the pilot.

| Item | Value found on the dev site (public pages) |
|---|---|
| Hours | 7:30 a.m. to 8 p.m. every day (Contact Us page; same as the client's example rule) |
| Address | 11909 Arbor St, Suite F, Omaha, NE 68144 |
| Phone | (402) 616-5525, call or text |
| Email | contact@OmahaSEOCompany.com |
| Contact Us | /contact-us/ |
| Free SEO audit / Free AI visibility audit | `/#audit` (form on the home page) |
| Local SEO page | /local-search-engine-optimization-omaha/ |
| Google Business Profile | No dedicated page; covered on the Local SEO page |
