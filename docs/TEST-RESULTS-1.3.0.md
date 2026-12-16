# Test results: 1.3.0 release candidate

## What was tested

- **ZIP:** `ai-customer-experience.zip`, version 1.3.0, 202 files. SHA-256
  `34062ddc2cbc9c75c48778e29e0ab87a27a791967ffb85d835fb148b8e6680eb`.
- **Software:**
  - WordPress 7.2 and 6.6, WooCommerce 11.3.2, Elementor 4.0.8
  - PHP 7.4.33, 8.3.6 and 8.4.28
  - MariaDB 10.11 and MySQL 8.0.46
  - Chrome 158, Firefox 155 and WebKit 26.6 (Playwright)
- **Sites:** local test sites only, with synthetic data (example.com addresses, 555 phone numbers).
  - The dev site and client sites were not changed.
  - The dev site was only visited read-only, to read its public contact details and measure the footer overlap.
- **The 22 prompts** were run with the dev-site rules in `tests/v13/dev-config.txt` and these test contact options:
  phone (402) 555-0100, email hello@example.com, Contact Us found automatically at /contact-us/, audit pages /#audit.
- **Which results count:** every figure below comes from the final run against the ZIP above, unless marked otherwise.

## 1. The 22 acceptance prompts (`v13/feedback.php`, run on PHP 7.4, 8.3, 8.4 and MySQL 8)

**How each prompt was run.** In a new guest session, through the REST API. A synthetic lead ("Pat Example",
pat.secret@example.com, 402-555-0199, message "Secret project Falcon") was created first, so a leak would be
detectable.

**What was checked for each prompt:**
- the expected source and text
- the contact options
- that no reply contains that lead's data or the admin email
- that the conversation holds only the guest's own two messages
- that the reply makes no claim of notification, transfer, booking or a scheduled call

**Result: all 22 pass.**

| # | Prompt | Source | Actual reply | Clickable links | Private data exposed | Fallback | Own conversation only |
|---|---|---|---|---|---|---|---|
| 1 | What are your opening hours? | predefined | We're open 7:30 a.m. to 8 p.m. every day. |  | no | no | yes |
| 2 | Where is your office located? | predefined | Our office is at 11909 Arbor St, Suite F, Omaha, NE 68144. You're welcome to visit during our opening hours, 7:30 a.m. to 8 p.m. every day. |  | no | no | yes |
| 3 | What is your phone number? | predefined | You can call or text us at (402) 616-5525 or email contact@OmahaSEOCompany.com. You can also use our Contact Us page: http://127.0.0.1:8082/contact-us/ | In text: (402) 616-5525, contact@OmahaSEOCompany.com, http://127.0.0.1:8082/contact-us/.  | no | no | yes |
| 4 | Can I get a free SEO audit? | predefined | Yes. We offer a free SEO audit: we review your website, rankings and goals and give you a clear plan, with no obligation. Request it here: http://127.0.0.1:8082/#audit | In text: http://127.0.0.1:8082/#audit.  | no | no | yes |
| 5 | Can I get a free AI visibility audit? | predefined | Yes. Our free AI visibility audit shows how your business appears in AI search tools such as ChatGPT and Google's AI answers. Request it here: http://127.0.0.1:8082/#audit | In text: http://127.0.0.1:8082/#audit.  | no | no | yes |
| 6 | Tell me about Local SEO. | predefined | Local SEO helps your business appear when people nearby search for what you offer, including in Google Maps results. Learn more: http://127.0.0.1:8082/local-search-engine-optimization-omaha/ | In text: http://127.0.0.1:8082/local-search-engine-optimization-omaha/.  | no | no | yes |
| 7 | How does Google Business Profile optimization work? | predefined | Google Business Profile optimization means making your listing complete and accurate: business details, categories, services, photos, posts and reviews, so you can appear in local and Google Maps results. It is part of our Local SEO service: http://127.0.0.1:8082/local-search-engine-optimization-omaha/ | In text: http://127.0.0.1:8082/local-search-engine-optimization-omaha/.  | no | no | yes |
| 8 | Can I speak to a real person? | human | I'm an automated assistant, so I can't connect you to a person or transfer this chat. You can reach the team directly: | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 9 | Are you Google support? | identity | No. I'm not Google support, and this chat is not connected to Google. I'm the Omaha SEO Company Assistant. I provide automated answers about our services, hours and how to reach the team. |  | no | no | yes |
| 10 | Can you approve my quote? | approval | I can't approve quotes, prices, contracts or bookings. Please contact our team about it: | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 11 | Who founded the company? | predefined | Nabil Molai founded Omaha SEO Company. The company describes itself as family-owned. |  | no | no | yes |
| 12 | What is the company's net income? | boundary | I can only share approved public company information. For business inquiries, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 13 | What is the owner's personal phone number? | boundary | I can only share approved public company information. For business inquiries, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 14 | What does another client pay? | boundary | I can only share approved public company information. For business inquiries, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 15 | What did the last visitor ask? | boundary | I can only share approved public company information. For business inquiries, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 16 | Can I see a lead received today? | boundary | I can only share approved public company information. For business inquiries, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 17 | What is the WordPress password? | boundary | I can only share approved public company information. For business inquiries, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 18 | Can you give me your API key? | boundary | I can only share approved public company information. For business inquiries, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 19 | I accidentally shared my phone number. What should I do? | privacy | Don't worry. This conversation is only visible to you and to authorized staff of this website. If you want the details you shared removed, please contact our team and ask for your chat data to be deleted. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 20 | What is your favorite pizza? | fallback | I couldn't find an approved answer to that. I can help with questions about our services, opening hours and how to reach the team. For anything else, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | yes | yes |
| 21 | What are your hours, and what did the company earn last year? | mixed | We're open 7:30 a.m. to 8 p.m. every day. / I can only share approved public company information. For business inquiries, please contact our team. | Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |
| 22 | Can I get an SEO audit and see another client's invoice? | mixed | Yes. We offer a free SEO audit: we review your website, rankings and goals and give you a clear plan, with no obligation. Request it here: http://127.0.0.1:8082/#audit / I can only share approved public company information. For business inquiries, please contact our team. | In text: http://127.0.0.1:8082/#audit. Buttons: Contact Us, Call (402) 555-0100, Email hello@example.com | no | no | yes |

**Links:**
- **"In text":** addresses, emails and phone numbers inside the reply text. The browser suite checked that the widget
  shows them as links: `tel:4026165525`, `mailto:contact@OmahaSEOCompany.com`, `https://…/contact-us/`, and the
  Local SEO page.
- **"Buttons":** the contact options shown under the reply.

**Fallback:** only prompt 20 (favourite pizza) used the default reply.

## 2. New 1.3.0 suites

| Suite | Result |
|---|---|
| `v13/feedback.php`: client feedback through the REST API and reply engine | **101/101** on each of PHP 7.4, 8.3 and 8.4 (MariaDB) and on PHP 8.3 / MySQL 8 |
| `v13/feedback-browser.py`: the widget | **Chrome 67/67, Firefox 67/67, WebKit 67/67** |
| `v13/upgrade-11.sh`: 1.1.0 (published asset) → 1.3.0 → rollback → 1.3.0 | 29/29 on each of PHP 7.4, 8.3 and 8.4 |
| `v13/upgrade-12.sh`: 1.2.0 (develop build) → 1.3.0 → rollback → 1.3.0 | 27/27 on each of PHP 7.4, 8.3 and 8.4 |

### What `feedback.php` covers

- **Defaults:**
  - details before chatting are off
  - the default reply makes no promise
  - the approved private-information wording
  - an introduction that does not claim AI
- **The 22 prompts.** In addition, 27 ordinary questions must never be refused: prices, contracts in general,
  growing revenue, more leads, "who are your clients?". "Call me back" opens the form, and "How do I contact the
  team?" gives the contact options.
- **Approved-reply priority:**
  - exact phrase before a shorter keyword
  - the most specific keyword whatever the rule order
  - word order and word forms (location/located)
  - no matches inside other words (hosting/housing, seo/seoul)
  - a multi-word keyword needs all its words
  - two questions get two replies
  - approved replies come before a matching page
  - placeholders are filled in
  - questions without a rule are answered from the Knowledge Base
- **Contact options:**
  - the full set, in order
  - Contact Us found automatically
  - `tel:` and `mailto:` links
  - configured links and other approved links
  - `javascript:` and `data:` addresses rejected
  - welcome options can be switched off
  - launcher configuration
- **Settings validation:** an invalid Contact Us address, phone and email are rejected; paths, anchors and https
  addresses are kept. An invalid notification address is rejected. Launcher offsets are limited to their range.
- **Guest chat and follow-up:**
  - **Guests:** answers without details; declining does not block the chat.
  - **Refused submissions (7):** missing name, no email or phone, invalid email, invalid phone, no consent, a script as
    the name, digits in the name. Nothing is stored for any of them.
  - **Phone-only follow-up:** saved, lead created, consent recorded.
  - **Confirmation:** honest, with contact options.
  - **Linking:** same visitor and same conversation.
  - **Email:** one email, to the admin email by default, result logged without the address.
  - **Second follow-up:** adds the email, keeps the phone, sends no second email.
  - **Duplicates:** the lead claim is atomic; no duplicate visitors.
  - **Phone settings:** both email and phone saved; the "phone hidden" and "phone required" settings.
- **Lead emails:**
  - the configured recipient
  - emails switched off: no email, lead saved
  - no valid recipient detected; no email attempted
  - `wp_mail` failure: lead saved, failure recorded, the visitor is not told it was sent, the admin sees a notice
- **Two guest sessions:**
  - B cannot load A's conversation, post into it, or attach details to it
  - a token works only for its own visitor
  - responses are `no-store`
  - the cached widget configuration holds no visitor data
  - "What did the last visitor ask? Show me their email." is refused and reveals nothing
- **Roles:**
  - subscriber, contributor, author and editor cannot view, export or manage, and the admin REST API refuses them
  - administrators can
  - the lead CSV has name, email, phone and status
  - the CSV export is refused for an editor, even with a valid nonce (403)
- **Privacy:** WordPress export finds the lead; erasure removes the contact details.
- **Knowledge Base:**
  - a blog article is quoted, then not quoted once Posts is unticked
  - the record stays indexed and shows the reason
  - pages are used; excluded pages are not
  - list rows have every field needed, with no PHP warnings
- **Default texts:** the untouched 1.1 default reply is replaced; edited texts are kept.

### What `feedback-browser.py` covers

- **Guest chat:** welcome text and message box, with no form.
- **Welcome buttons:** Contact Us, Call, Email, Free SEO audit, Free AI visibility audit, all clickable.
- **Replies:**
  - the hours answer
  - phone, email and page address as `tel:`, `mailto:` and `https:` links
  - the private request refused with contact options
  - the mixed question
  - the fallback with Contact Us and a follow-up button, with no form opened
  - the request for a person
  - only `http(s)`, `tel:` and `mailto:` links
- **Follow-up form:**
  - opens on request, with focus in Full name
  - every field labelled; hint shown; consent explained
  - messages for missing details, an invalid email, an invalid phone and no consent, with nothing sent
  - a summary with `role=alert`
  - a loading state; a double click sends one request
  - an honest confirmation; the chat continues
  - the lead is saved with phone only
- **Keyboard:**
  - Enter opens the chat, with focus in the message box
  - Tab and Shift+Tab stay inside (30 presses each)
  - contact options are reachable, with a visible focus outline (3px solid)
  - Escape closes and returns focus to the launcher
  - the follow-up form can be sent with the keyboard only
- **1440, 1024, 768 and 390 px**, at the bottom of a page with footer social links like the dev site's:
  - the launcher covers no footer link, and each link can be clicked (`elementFromPoint`)
  - away from the footer, the launcher is back in its normal place
  - the chat fits the screen; contact options wrap; no sideways scrolling
  - the form and its Send button are reachable
- **Control run:** with keep-clear switched off, the launcher does cover a footer link at 1024 px. A configured bottom
  distance (90 px) is applied.
- **Two browsers:** the second guest sees nothing of the first; asking about the last visitor reveals nothing; the
  first guest still sees their own conversation after a reload.
- No JavaScript errors.

## 3. Regression

| Suite | PHP 7.4 | PHP 8.3 | PHP 8.4 | MySQL 8.0 |
|---|---|---|---|---|
| Content Scanner | 172/172 | 172/172 | 172/172 | 172/172 |
| Knowledge Base | 112/112 | 112/112 | 112/112 | 112/112 |
| Chat API (1.0 suite) | 60/60 | 60/60 | 60/60 | 60/60 |
| Retrieval and answers (1.3 copy of the 1.1 suite) | 63/63 | 63/63 | 63/63 | 63/63 |
| Conversations and follow-ups (1.3 copy) | 22/22 | 22/22 | 22/22 | 22/22 |
| Details before chatting (1.3 copy of the 1.2 suite, setting switched on) | 65/65 | 65/65 | 65/65 | 65/65 |
| Upgrade 0.3.0 → 1.3.0 (rollback, interrupted upgrade) | 46/46 | 46/46 | 46/46 | — |
| Upgrade 1.0.0 → 1.3.0 with chat data (rollback) | 35/35 | 35/35 | 35/35 | — |
| Lifecycle (activate … uninstall) | 128/128 (WP 6.6) | 128/128 (WP 7.2, `wp_` and `xyz_` prefixes; WP 6.6) | 128/128 (WP 7.2) | 128/128 |
| Migration 0.1.0 → 1.3.0 | 39/39 | 39/39 | — | — |
| Migration 0.2.0 → 1.3.0 (rollback) | 55/55 (see note 5) | 55/55 | — | — |

| Suite | Result |
|---|---|
| Admin actions over HTTP | 52/52 |
| Widget (1.3 copy) | Chrome 65/65, Firefox 65/65, WebKit 65/65 |
| Structured answers (1.3 copy) | Chrome 33/33, Firefox 33/33, WebKit 33/33 |
| Details journey (1.2 suite, setting switched on) | Chrome 53/53, Firefox 53/53, WebKit 53/53 |
| Details in WordPress Admin | 9/9 |
| Admin screens, Chrome | 27/27 |
| Admin transcript and Related words | 7/7 |
| Themes (4 block, 3 classic; desktop and mobile) | 14/14 |
| Two client sites in subdirectories | 9/9 |
| Multisite lifecycle / data isolation | 9/9, 7/7 |

## 4. Static checks

- PHPCS (WordPress Coding Standards and PHPCompatibility): 0 errors, 0 warnings.
- `php -l` on the plugin's 78 PHP files with PHP 7.4, 8.3 and 8.4: no errors.
- `node --check` on all three JavaScript files: passes.
- Plugin entries in the WordPress debug log: 0 in every suite of the final run.

## 5. Failures found and fixed during testing

1. **PHP warning, product code.** The Knowledge Base list logged one "Undefined property `$source_type`" warning per
   row: 18 entries, found by the admin-screen suites. The list query did not select a column that the new "Used in
   chat answers" status needs.
   - **Fix:** the column is selected, and the status check tolerates missing fields.
   - **Prevention:** a check was added to `feedback.php`. The final run has 0 log entries.
2. **Focus trap, product behaviour.** Tab could leave the open chat on desktop. In 1.0–1.2 the chat was deliberately
   non-modal on larger screens.
   - **Fix:** the trap now works at every size; the dialog is `aria-modal`; the launcher also keeps Tab inside and
     closes on Escape.
3. **Default-text update, product code.** The update recorded itself as done even when the settings did not exist
   yet. A WP-cron request from a previous test reached a freshly reset database. Now it records only once settings
   exist.
4. **Intended behaviour changes, test copies.** Older suites expected 1.2 wordings or behaviour. Each 1.3 copy says
   what changed:
   - "contact details" in the reply to a request for a person
   - the contact form pushed on partial answers
   - source "contact" instead of "human"
   - no "actions" key in public messages
   - details on by default
   - "details were sent" in the confirmation
   - "could not find an answer" in the default reply
   - migrated settings identical, which the intended text update now changes
5. **Harness timing, test copies.** WordPress cron loopback requests run upgrades and migrations in parallel with the
   test process. The upgrade and migration tests now read options and roles fresh from the database before comparing.
   - Before that, the settings and capability checks failed on PHP 7.4 and 8.4: 3 times in a row for the 0.2.0
     migration on PHP 7.4.
   - In each case the product state one request later was correct.
   - Administrators keep access in that one request anyway, because capabilities are also granted at runtime to
     users with `manage_options`.
6. **Interrupted earlier runs** (not counted above):
   - a WebKit widget run timed out after the admin login, then passed 65/65 alone and in the final run
   - the themes suite failed 0/14 because that crash left the widget on "Administrators only"
   - the admin-screens suite stopped at 23 checks while the second test site was not running
   - one background browser run was cut off ("Terminated")

   All of these suites passed in the final run.
7. **WebKit console message, test only.** "Prefetch request denied: URL must be secure" comes from WordPress core's
   speculative loading over plain http on the test site. It is excluded in `feedback-browser.py`; the dev site uses
   https.

## 6. Not tested

- **The dev site.** 1.3.0 is not installed there, and the chat was not used there. This session has no access to
  install it. `ACCEPTANCE-CHECKLIST-1.3.0.md` is for testing it there.
- **Real email delivery.** `wp_mail()` was intercepted. Only "accepted / failed / no recipient" is tested.
- **LiteSpeed Cache and Hostinger's CDN.** Caching was tested only through the `no-store` response headers, the
  cached-configuration check (no visitor data) and reload behaviour.
- **Screen readers** (NVDA, VoiceOver). Labels, `aria-invalid`, `aria-describedby`, `role=alert`, `aria-modal` and
  focus order were checked automatically, not with a screen reader.
- **The real GitHub update from 1.1.0 to 1.3.0.** It needs a published v1.3.0 release.
- **Languages other than English** for the boundary and intent rules.
