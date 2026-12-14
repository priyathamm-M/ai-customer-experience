# Test results: 1.1.0 release candidate

ZIP tested: `ai-customer-experience.zip` (version 1.1.0, 200 files)

SHA-256 `c5abb4f040f8ffbaedf545dbab6edf7f614b0067a2861f1517dcf058be59f3cb`

Same contents as the build used for most runs below. That build differed only in folder
and file permission bits; the final confirming runs are marked "final ZIP".

Environment:

- WordPress 7.2 and 6.6, WooCommerce 11.3.2, Elementor 4.0.8
- PHP 7.4.33, 8.3.6 and 8.4.28
- MariaDB 10.11 and MySQL 8.0.46
- Chrome 158, Firefox 155 and WebKit 26.6 (Playwright)

GitHub was simulated for the update tests (see "Updates"). Local test sites only; no client
or production site was touched.

## New in 1.1.0

| Suite | Result |
|---|---|
| Retrieval and answers (`v11/retrieval.php`) on PHP 7.4, 8.3 (final ZIP) and 8.4, and on MySQL 8 | 63/63 each |
| Conversations and follow-ups through the public API (`v11/conversation.php`), same four configurations | 22/22 each |
| Structured answers in the widget (`v11/answers-browser.py`), desktop and mobile | Chrome 33/33, Firefox 33/33, WebKit 33/33 |
| Admin transcript and Related words setting (`v11/admin-answers-browser.py`) | 7/7 |
| Upgrade 1.0.0 → 1.1.0 with chat data, rollback to 1.0.0, upgrade again (final ZIP, PHP 8.3) | 35/35 |
| Same upgrade without the rollback steps, PHP 7.4 and 8.4 | 20/20 each |
| Reply time with 5,024 indexed records (8 questions, FULLTEXT) | max 142 ms (20–142 ms) |
| Reply time without FULLTEXT (LIKE fallback) | 54 ms and 91 ms |

The retrieval suite covers:

- the reported question
- exact wording, word forms and related words
- a long conversational question and a multi-word phrase
- more detail, summary, comparison, example, advantages (listed and not listed), technical
  details and a link request
- a multi-page answer
- partial answers (subject missing, attribute missing)
- five unrelated questions that must get the default reply
- predefined replies, contact requests, and answers on/off with related pages on/off
- the Related words setting
- excluded, draft and private pages; an edited page before and after re-indexing
- Knowledge Base edits and restore; hidden products and password-protected content
- WordPress post globals after indexing
- HTML in page text, and a check that every answer line comes from indexed content

## Regression (existing features)

| Suite | PHP 7.4 | PHP 8.3 (final ZIP) | PHP 8.4 | MySQL 8.0 |
|---|---|---|---|---|
| Content Scanner | 172/172 | 172/172 | 172/172 | 172/172 |
| Knowledge Base | 112/112 | 112/112 | 112/112 | 112/112 |
| Chat API (1.0 suite) | 60/60 | 60/60 | 60/60 | 60/60 |
| Upgrade 0.3.0 → 1.1.0 (rollback, interrupted upgrade) | 45/45 | 45/45 | 45/45 | — |
| Lifecycle (activate … uninstall) | 128/128 (WP 6.6) | 128/128 (WP 7.2 `wp_` and `xyz_` prefixes; WP 6.6) | 128/128 (WP 7.2) | 128/128 |

| Suite | Result |
|---|---|
| Admin actions over HTTP (`v1/admin.php`) | 52/52 |
| Security: capabilities and nonces (`m3/m3-security.php`) | 39/39 |
| Widget (`v1/widget-browser.py`) | Chrome 65/65, Firefox 65/65, WebKit 65/65 (see note 1) |
| Admin screens in Chrome (`v11/admin-browser.py`) | 27/27 |
| Themes: 4 block, 3 classic; desktop and mobile | 14/14 (see note 1) |
| Two client sites in subdirectories (`cx_` and `wp_` prefixes, plain permalinks) | 9/9 |
| Multisite lifecycle / data isolation | 9/9, 7/7 |
| Migration 0.1.0 → 1.1.0 | PHP 8.3 39/39, PHP 7.4 39/39 |
| Migration 0.2.0 → 1.1.0 with rollback | PHP 8.3 55/55, PHP 7.4 54/55 (see note 2) |
| Scale: 20k visitors, 40k conversations, 200k messages | 13/13 |
| Content Scanner and Knowledge Base admin browser suites (`m3/m2-browser.py`, `m3/m3-browser.py`) | 25/29 and 39/42, identical results with 1.0.0 (see note 3) |

## Updates

These tests use a simulated GitHub API. The sandbox cannot reach `api.github.com` from PHP.

| Suite | Result |
|---|---|
| Update lifecycle 1.1.0 → simulated 1.1.1 release (`v11/updates.sh`, simulated) | 59/59 |
| Built-in repository configuration (`v11/real-config.php`) | 11/11 |

The update lifecycle covers:

- releases without the asset are ignored
- pre-releases, a higher tag and a higher version on `main` are ignored
- a wrongly named asset is ignored
- a lower or equal version is not offered
- the right asset is detected, with the correct package URL
- manual update, then downgrade
- automatic update off, then on
- data, settings and capabilities are kept

The configuration test checks:

- the repository is `priyathamm-M/ai-customer-experience`
- the plugin slug and installed version 1.1.0
- the asset must be exactly `ai-customer-experience.zip`
- only the latest stable release is used, with one request to
  `/repos/priyathamm-M/ai-customer-experience/releases/latest`
- the user agent does not contain the site address

The real GitHub response was not tested.

## Static checks and CI

- PHPCS (WordPress Coding Standards and PHPCompatibility, `phpcs.xml`) on all plugin code:
  0 errors, 0 warnings.
- `php -l` on all plugin files with PHP 7.4, 8.3 and 8.4: no errors.
- GitHub Actions CI on `develop`: success for commits 56d8d94, b96dd04 and 7e4f994. Each
  run has three PHP syntax jobs and the test build.
- The CI-built ZIP of b96dd04 is byte-identical to the local build:
  SHA-256 `c5abb4f0…59f3cb`.

## Notes

1. **Intermittent timeouts in long browser sequences.** In two full sequences, the WebKit
   widget suite stopped at the logged-in administrator preview step (launcher not visible
   within 15 s). That left the widget set to "administrators only", so the theme suite run
   next failed 14/14. In one sequence, the Firefox mobile part of the answers suite timed
   out the same way. Each passed in full when run again: WebKit 65/65, themes 14/14,
   Firefox 33/33. An isolated reproduction of the administrator step also passed. The
   launcher appears once its stylesheet has loaded, so slow responses from the single
   test web server delay it. A plugin cause has not been found, but cannot be fully ruled
   out.
2. **PHP 7.4, migration from 0.2.0.** The check "new capabilities granted; legacy
   capabilities kept until cleanup" fails right after the upgrade request. The new
   capabilities are present in the database from the next page load on. The same check
   fails with 0.3.0 and 1.0.0, so it predates this release. It does not occur on PHP 8.3
   and was not investigated further.
3. **Older admin browser suites.** Their expected counts no longer match the current
   fixture set; they expect one item fewer. Run the same way, 1.0.0 and 1.1.0 give
   identical results, check by check.
4. Two test-harness problems were found and fixed:
   - The test web server's OPcache served old code after switching between ZIPs, because
     both builds had identical file times. The build now uses commit times.
   - The 0.2.0 migration seed read an old fixture option name.
