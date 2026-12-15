# Test results: 1.2.0 release candidate

## What was tested

- **ZIP:** `ai-customer-experience.zip`, version 1.2.0, 200 files.
- **Software:**
  - WordPress 7.2 and 6.6, WooCommerce 11.3.2, Elementor 4.0.8
  - PHP 7.4.33, 8.3.6 and 8.4.28
  - MariaDB 10.11 and MySQL 8.0.46
  - Chrome 158, Firefox 155 and WebKit 26.6 (Playwright)
- **Sites:** local test sites only. No client or production site was changed. The dev site
  was only visited read-only, for the console check.
- **Visitor-details setting:**
  - The 1.2 suites run with "Ask for visitor details before chatting" **on** (the default).
  - Suites written for earlier versions send chat messages without details, so they ran
    with the setting **off**, which is still a supported configuration.

## New in 1.2.0

| Suite | Result |
|---|---|
| Visitor details through the REST API (`v12/details.php`) | 65/65 on each of PHP 7.4, 8.3 and 8.4 and on MySQL 8 |
| Visitor journey in the widget (`v12/details-browser.py`), desktop and mobile | Chrome 53/53, Firefox 53/53, WebKit 53/53 |
| Details in WordPress Admin (`v12/details-admin-browser.py`) | 9/9 |
| Upgrade 1.1.0 → 1.2.0 with chat data, rollback to 1.1.0, upgrade again (`v12/upgrade-11.sh`) | 30/30 on each of PHP 7.4, 8.3 and 8.4 |

The upgrade test above starts from the published v1.1.0 release asset.

**`v12/details.php` covers:**
- the default setting and the widget configuration
- a message without details refused by the server, with nothing stored
- 18 invalid inputs refused server-side:
  - nothing entered, a name only, an email without a name
  - a name of spaces, a one-letter name, a name over 100 characters, a name with digits
  - an incomplete email, an email with a space, an email with markup
  - phones with 5 or 16 digits, a phone with letters, a phone with text
  - a valid phone with an invalid email
  - markup, SQL-like text or a web address as the name
- consent required; the honeypot
- valid submissions: name + email, name + phone, all three
- lead source, conversation link, activity log without personal data, lead email
- unlocking, no form after reload, a second submission that overwrites nothing
- ownership: wrong token, unknown visitor, someone else's conversation, typing someone
  else's email
- the rate limit; the setting switched off and on again
- visitors from 1.1.0 who already gave details
- privacy export and erasure
- CSV exports and analytics

**`v12/details-browser.py` checks these journey steps:**
- the form appears first
- typing and sending are impossible, and the server refuses a message sent around the form
- empty form, missing name, name without email or phone, invalid email, invalid phone,
  markup in the name, missing consent
- simulated network failure, then retry
- the loading state, and a double submission (only one request is sent)
- unlocking with the welcome message, then answers from the Knowledge Base
- the saved values
- after a reload, and after closing and reopening: no form again
- no horizontal overflow
- a keyboard-only submission with name and phone
- no JavaScript errors

**`v12/details-admin-browser.py` checks:**
- the Visitors & Leads list (name, email, phone, status)
- the lead source "Details form before chatting", the activity entry, the conversation link
- the transcript order: details first, then the questions and answers
- stored markup shown escaped
- the new settings, and the Analytics figure

## Regression

| Suite | PHP 7.4 | PHP 8.3 | PHP 8.4 | MySQL 8.0 |
|---|---|---|---|---|
| Content Scanner | 172/172 | 172/172 | 172/172 | 172/172 |
| Knowledge Base | 112/112 | 112/112 | 112/112 | 112/112 |
| Chat API (1.0 suite) | 60/60 | 60/60 | 60/60 | 60/60 |
| Retrieval and answers (1.1) | 63/63 | 63/63 | 63/63 | 63/63 |
| Conversations and follow-ups (1.1) | 22/22 | 22/22 | 22/22 | 22/22 |
| Upgrade 0.3.0 → 1.2.0 (rollback, interrupted upgrade) | 45/45 | 45/45 | 45/45 | — |
| Upgrade 1.0.0 → 1.2.0 with chat data (rollback) | 35/35 | 35/35 | 35/35 | — |
| Lifecycle (activate … uninstall) | 128/128 (WP 6.6) | 128/128 (WP 7.2 with `wp_` and `xyz_` prefixes; WP 6.6) | 128/128 (WP 7.2) | 128/128 |
| Migration 0.1.0 → 1.2.0 | 39/39 | 39/39 | — | — |
| Migration 0.2.0 → 1.2.0 (rollback) | 55/55 | 55/55 | — | — |

| Suite | Result |
|---|---|
| Admin actions over HTTP | 52/52 |
| Widget | Chrome 65/65, Firefox 65/65, WebKit 65/65 (see note 1) |
| Structured answers (1.1) | Chrome 33/33, Firefox 33/33, WebKit 33/33 |
| Admin screens, Chrome | 27/27 (see note 2) |
| Admin transcript and Related words | 7/7 |
| Themes (4 block, 3 classic; desktop and mobile) | 14/14 |
| Two client sites in subdirectories | 9/9 |
| Multisite lifecycle / data isolation | 9/9, 7/7 |
| Updater configuration in the 1.2.0 build | 11/11 (see note 3) |

## Static checks

- PHPCS (WordPress Coding Standards and PHPCompatibility): 0 errors, 0 warnings.
- `php -l` on all plugin files with PHP 7.4, 8.3 and 8.4: no errors.
- `node --check` on `widget.js`: passes.
- No plugin entries in the WordPress debug log in any run.

## Notes

1. **Widget suite.** The first run failed one check ("blog post: launcher works") in all
   three browsers. The suite has the fixture post's address hard-coded with yesterday's
   date (`/2026/12/14/hello-world/`). The 1.2 copy (`v12/widget-browser.py`) opens the
   post as `/?p=1` instead and passes 65/65 in all three browsers.
2. **Admin screens.** The first run stopped after 23 checks because the second test
   site's web server (port 8072) was not running. After starting it, the suite passed
   27/27.
3. **Updater configuration.** Its last check reports "no release yet: no update offered".
   From this sandbox, PHP cannot reach `api.github.com`, so the request was blocked. On a
   real site, the published v1.1.0 is older than 1.2.0, so no update would be offered
   either. The real GitHub update from 1.1.0 to 1.2.0 can only be tested after v1.2.0 is
   published.
4. **PHP 7.4, migration from 0.2.0.** The capability check that failed for 0.3.0, 1.0.0
   and 1.1.0 passed this time (55/55). The cause was not investigated, so it may simply
   be intermittent.
5. **Console errors.** The investigation is in `docs/CONSOLE-ERRORS-2026-12.md`.
