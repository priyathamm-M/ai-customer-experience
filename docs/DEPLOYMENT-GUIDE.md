# AI Customer Experience Assistant — Deployment, Updates and Operations Guide

Version 1.0.0 · Database schema 1.3.0 · Author: Omaha SEO Company

This guide covers installation, upgrading, the GitHub repository and release process,
automatic updates, database migrations, compatibility, known limitations, and
recovery and rollback.

---

## 1. Update source

The plugin checks for updates in **https://github.com/priyathamm-M/ai-customer-experience**
(`AICXA_UPDATE_REPOSITORY` in `ai-customer-experience.php`).

* Only **published, stable releases** that have the asset **`ai-customer-experience.zip`**
  are offered to sites. Drafts, pre-releases, plain git tags and the `main`/`develop`
  branches are never offered, and GitHub's automatically generated source ZIP is never
  installed. Pushing code to GitHub therefore changes nothing on client sites until you
  publish a release.
* **The repository must be public** for client sites to see releases. Sites check
  anonymously; a private repository returns "Not Found" to them, and no updates appear.
  For a private setup, see section 6.
* For one site, the repository can be overridden in `wp-config.php` (for example for a
  staging copy of the repository):

```php
define( 'AICXA_UPDATE_REPOSITORY', 'https://github.com/OWNER/REPOSITORY/' );
```

---

## 2. Installation and upgrade

### New site

1. Plugins → Add New Plugin → Upload Plugin → choose `ai-customer-experience.zip` → Install Now → Activate.
2. Customer Experience → Content Scanner → **Scan website**.
3. Customer Experience → Settings → General: to test privately first, set **Widget visibility**
   to "Administrators only (preview before going live)". Check the chat on the website while
   logged in, then switch it to "All visitors".
4. Customer Experience → Chat Widget: colours, position, contact form, predefined replies,
   lead notification email.
5. Optional: Plugins screen → **Enable auto-updates** for this plugin (section 5).

On multisite, activate the plugin on each site that needs it. Network activation is
refused, because every site keeps its own data.

### Upgrade from 0.3.0 (for example the development site)

The installed 0.3.0 has no updater, so this upgrade is a one-time manual upload. After it,
the site updates from GitHub releases:

1. **Back up** files and database (hosting backup or a backup plugin).
2. Plugins → Add New Plugin → Upload Plugin → choose the new ZIP → **Replace current with uploaded**.
3. Open any admin page. The database upgrade (schema 1.2.0 → 1.3.0) runs automatically.
4. Customer Experience → Settings → System Status: every table shows OK, and the schema
   version is 1.3.0.
5. Open the website while logged out: the chat launcher appears at the bottom right (or
   bottom left, depending on settings). If you use a page cache, purge it once.

What is kept: all tables and records, Knowledge Base records, manual edits, exclusions,
settings, capabilities and scanner state. The plugin stays active. Two default texts that
0.3.0 used are updated, but only if you never changed them: the default reply ("This chat
is in demo mode…") and the voice text ("…coming soon"). Edited texts are kept.

### Upgrade from 0.1.x or 0.2.x

Same upload. On the first load, the plugin also copies the old `aca_` tables to `aicxa_`
and verifies every row (the migration from 0.3.0). The old tables are kept until you remove
them on System Status.

---

## 3. GitHub repository setup

Repository: `https://github.com/priyathamm-M/ai-customer-experience`

The repository root is the plugin itself (`ai-customer-experience.php` at the top level).
Development files (`.github/`, `bin/`, `tests/`, `docs/`) are excluded from the installable
ZIP by `.gitattributes`.

Branches:

| Branch | Purpose |
|---|---|
| `develop` | Ongoing work. All 1.0.0 history (from the 0.3.0 baseline) is here. |
| `main` | Approved, releasable code. Releases are tagged from `main`. |

First push (from the delivered source folder, which already contains the git history):

```bash
cd ai-customer-experience-source
git remote add origin https://github.com/priyathamm-M/ai-customer-experience.git
git push -u origin main develop
```

If GitHub created the repository with a README or licence (so it is not empty), the push of
`main` is rejected. Then run `git pull --rebase origin main` on `main` first, or recreate
the repository empty.

After the push, open a pull request **develop → main**. CI runs on it. Merge it when you
approve 1.0.0, then create the release from `main` (section 4).

Repository settings:

* **Visibility: public** (required for updates without credentials; section 1).
* **Actions:** Settings → Actions → General → "Allow all actions" (or allow `actions/checkout`).
  "Workflow permissions" can stay "Read repository contents": the release job asks for
  `contents: write` for itself. If your account or organisation forbids that, set
  "Read and write permissions", or the upload step fails with HTTP 403.
* **Branch protection (recommended):** protect `main` and require the CI checks.

Workflows:

| File | When | What |
|---|---|---|
| `.github/workflows/ci.yml` | push to main/develop, pull requests | PHP syntax on 7.4 / 8.3 / 8.4; builds the ZIP and keeps it as a downloadable workflow artifact for inspection |
| `.github/workflows/build-release.yml` | a release is **published** (not pre-release or draft); or run manually for an existing tag | checks out the exact tag, verifies version consistency, builds `ai-customer-experience.zip`, attaches it to the release |

No deployment credentials are used, and no website is changed by these workflows.

---

## 4. Release process

1. **Change the version in three places** (they must match, or the build fails):
   * `ai-customer-experience.php`: the `Version:` header and `define( 'AICXA_VERSION', 'x.y.z' )`
   * `readme.txt`: `Stable tag: x.y.z`, plus a changelog entry `= x.y.z =`

   Use semantic versioning: patch (1.0.1) for fixes, minor (1.1.0) for backward-compatible
   features, major (2.0.0) for breaking changes. `AICXA_DB_VERSION` (schema) is separate:
   change it only when the database structure changes.
2. Build locally to check: `bin/build-zip.sh x.y.z` creates `dist/ai-customer-experience.zip`.
3. Commit and push to `develop`.
4. Merge `develop` into `main` (pull request).
5. On GitHub: Releases → Draft a new release → "Choose a tag" → type `vx.y.z` → "Create new
   tag on publish", target `main` → release notes → **Publish release**. Do not tick
   "Set as a pre-release".
6. The "Build release ZIP" workflow attaches `ai-customer-experience.zip` to the release,
   usually within a minute. Check that the asset is there (Actions tab → run summary shows
   the SHA-256).
7. Sites find the update at their next check (section 5). To see it at once on a site:
   Plugins → "Check for updates" in the plugin's row.

Rules:

* **Pre-releases and drafts are never offered** to client sites. Use a pre-release to test
  a build on a staging site by uploading its ZIP manually.
* **A release without the `ai-customer-experience.zip` asset is ignored by client sites.**
  The plugin never installs GitHub's automatic source ZIP. If the workflow failed, fix it and
  re-run "Build release ZIP" manually (Actions → Build release ZIP → Run workflow → tag).
* Do not reuse or move a tag after publishing. Publish a new version instead.
* A site only updates to a **higher** version. To roll back all sites, publish a new higher
  version that contains the previous code (for example 1.0.2 with the 1.0.0 code).

---

## 5. Update detection and automatic updates

**Detection** and **installation** are separate steps:

* **Detection:** each site asks the GitHub API for the latest stable release about every
  12 hours (WordPress' own update schedule), and when an administrator clicks "Check for
  updates" (Plugins screen row, or System Status → Check for updates now). A newer version
  appears on Dashboard → Updates and the Plugins screen like any other plugin update.
* **Installation:**
  * **Manual:** an administrator clicks "Update now". The plugin stays active; data and
    settings are kept.
  * **Automatic:** only on sites where an administrator clicked **"Enable auto-updates"** in
    the plugin's row on the Plugins screen. WordPress then installs the update during its
    next background update run (part of WP-Cron, normally within 12 hours of detection).
    Click "Disable auto-updates" to stop. The plugin never enables or forces this itself.

Timing is not instant and differs per site:

* WP-Cron runs when the site receives visits, or from a server cron job if `DISABLE_WP_CRON`
  is set. Low-traffic sites may update later.
* Hosts can block automatic updates (`AUTOMATIC_UPDATER_DISABLED`, `DISALLOW_FILE_MODS`,
  managed WordPress hosting rules). Updates are then still shown, but must be installed
  manually or through the host.
* The server must be able to reach `api.github.com`, `github.com` and GitHub's download
  servers (`*.githubusercontent.com`, where release downloads are redirected) over HTTPS.
* Unauthenticated GitHub API requests are limited to 60 per hour per server IP address.
  A shared server hosting many client sites can reach this limit; checks then fail
  temporarily (System Status shows the error) and succeed later.

Privacy: update requests send no visitor, chat or settings data. The plugin replaces
WordPress' default user agent (which contains the site address) with a generic one for
requests to the repository. GitHub, like any web server, sees the server's IP address.

---

## 6. Private repositories

Do not put a GitHub token in the plugin source or in a release. Options:

1. **Public repository (recommended to start).** Plugin code is GPL and contains no secrets.
2. **Private source + public releases repository.** Keep development private and publish
   only the built ZIP to a separate public repository (for example
   `OWNER/ai-customer-experience-releases`). Client sites point to the public one. The
   release workflow would need a fine-grained token, stored as an Actions secret, with
   "Contents: write" on the releases repository only. This is not included in the
   delivered workflow.
3. **Update server / proxy.** A small authenticated endpoint (for example per-client
   licence keys) that serves update metadata and the ZIP. Plugin Update Checker supports
   a JSON metadata URL (`PucFactory::buildUpdateChecker( 'https://updates.example.com/info.json', … )`).
   This keeps GitHub credentials on your server only.
4. **Token per site (supported, not recommended).** `define( 'AICXA_GITHUB_TOKEN', '…' );`
   in `wp-config.php`. The token is readable by anyone with file access to every client
   server. If you use it, use a fine-grained token with read-only "Contents" access to that
   one repository and an expiry date.

---

## 7. Database and migrations

| Schema | Plugin | Change |
|---|---|---|
| 1.0.0 | 0.1.0 | 7 tables: visitors, conversations, messages, knowledge, knowledge_chunks, activity, notes |
| 1.1.0 | 0.2.0 | knowledge.queue_source, extractor; index status_queue |
| 1.2.0 | 0.3.0 | prefix `aca_` → `aicxa_` (verified copy, old tables kept); knowledge override columns; chunk_source |
| **1.3.0** | **1.0.0** | visitors: lead_source, lead_at, lead_status_at, visitor_status, page_views, message_count; indexes lead_at, visitor_status |

How upgrades run:

* The stored schema version (`aicxa_db_version`) is compared on every load (one cached
  option read). If it differs, `dbDelta` updates the tables. It only **adds** columns and
  indexes; nothing is dropped or renamed during normal upgrades.
* Data steps for the new version run once and are idempotent. 1.3.0 fills `lead_at` for
  existing leads and recounts messages per visitor.
* A lock (`aicxa_db_upgrade_lock`) prevents two requests from upgrading at the same time.
  A lock left by an interrupted request expires after 10 minutes.
* The new schema version is saved **only after all tables verify**. If an upgrade fails,
  the error is saved (`aicxa_db_last_error`) and shown on System Status, the old version is
  kept, and the upgrade is retried automatically after an hour. "Repair database tables" on
  System Status retries immediately. Existing data is never removed by a failed upgrade.
* Deactivating the plugin never deletes data. Data is deleted only when "Delete all plugin
  data when the plugin is uninstalled" is enabled **and** the plugin is deleted.

The `aca_` → `aicxa_` migration (from 0.1/0.2) is not repeated on sites already at schema
1.2.0.

---

## 8. Compatibility

| | Tested | Notes |
|---|---|---|
| WordPress | 6.6, 7.2 | Minimum 6.6 (unchanged) |
| PHP | 7.4.33, 8.3.6, 8.4.28 | Minimum 7.4 (unchanged). Plugin Update Checker 6.0 also requires 7.4. PHP 8.0–8.2: static compatibility check only |
| Database | MariaDB 10.11, MySQL 8.0 | Full-text search used when available, otherwise LIKE search |
| Browsers (widget) | Chrome 158, Firefox 155, WebKit 26.6 (Safari's engine, on Linux) | Real Safari on macOS/iOS not tested |
| Themes | Block: Ipsum (WordPress 7.2 default), Twenty Twenty-Five, Twenty Twenty-Four, Twenty Twenty-Three. Classic: Twenty Twenty-One, Twenty Twenty, Twenty Seventeen | Desktop and mobile. The widget uses a Shadow DOM, so theme CSS does not affect it |
| Builders | Gutenberg, Classic Editor, Elementor 4.0.8 (free) | Elementor Pro widgets tested with fixture data only |
| WooCommerce | 11.3.2 | Product pages, shop, product questions answered from indexed product data |
| Multisite | Per-site activation | Each site has its own tables, settings, visitors and storage key |
| Installs | Root, subdirectory, plain and pretty permalinks, custom table prefixes | |

Caching and optimisation:

* Pages contain no visitor-specific data, so full-page caching (plugin, server or CDN) is
  safe. Chat API responses send `Cache-Control: no-store`.
* If the widget is set to "Logged-in users only" or "Administrators only", pages contain a
  WordPress REST nonce. Those visitors are logged in, and their pages are normally not cached.
* JavaScript combining/minifying works. "Delay JavaScript until user interaction" features
  show the launcher only after the first scroll or click; exclude
  `ai-customer-experience/public/js/widget.js` from delaying to show it immediately.
* Behind a CDN or reverse proxy, all visitors may appear to come from the proxy's IP
  address. Rate limits per IP are generous, but if the proxy passes the real address,
  provide it with the `aicxa_client_ip` filter (only from trusted headers).

Developer hooks: `aicxa_show_widget` (hide on specific pages), `aicxa_widget_config`,
`aicxa_chat_reply` (replace or extend automated replies, for a future AI integration),
`aicxa_rate_limits`, `aicxa_client_ip`, `aicxa_chat_available`, `aicxa_update_repository`.

---

## 9. Known limitations

* **Replies are automated, not AI.** Answers come from predefined replies, keyword search of
  the Knowledge Base, and the default reply. Questions worded very differently from the page
  text may get the default reply. Use predefined replies for common questions.
  Analytics → "How visitor messages were answered" shows how often this happens.
* **No live agent replies.** Staff can read conversations and follow up by email or phone;
  they cannot reply inside the widget.
* **Voice:** a notice only; no microphone access, recording or speech processing.
* **Page views** are recorded only for visitors who have opened the chat, after they opened it.
* **Daily maintenance** (auto-close, retention) runs once a day, so "close after 24 hours"
  happens within 24–48 hours.
* **Analytics daily buckets** use the site's current UTC offset (a daylight-saving change
  inside the period shifts at most one hour between days).
* **Lead notification email** uses WordPress `wp_mail()`. Delivery depends on the site's mail
  setup (an SMTP plugin is recommended).
* **Privacy erase/export** finds people by the email they entered in the chat. Anonymous
  visitors can be deleted from Visitors & Leads.
* **Updates** need outbound HTTPS to GitHub; see the rate-limit note in section 5.
* From the previous milestones: Elementor dynamic tags and template edits, scheduled
  WooCommerce sale prices (picked up daily), other page builders (rendered output only).

---

## 10. Recovery and rollback

**Back up first.** Before any upgrade, back up the database (all `*_aicxa_*` tables and
`wp_options`) and the plugin folder.

Roll back one site to 0.3.0 (tested):

1. Plugins → Add New Plugin → Upload Plugin → the 0.3.0 ZIP → **Replace current with uploaded**.
2. 0.3.0 runs with the same data: Knowledge Base, manual edits and settings are intact. The
   extra 1.3.0 columns are ignored. Visitors and conversations recorded by 1.0.0 stay in the
   database but are not shown, because 0.3.0 has no screens for them.
3. Upgrading to 1.0.0 again later re-applies schema 1.3.0 (idempotent) and shows that data again.

Roll back all sites that update from GitHub: publish a new, higher version containing the
previous code (WordPress does not install lower versions automatically).

If a site shows a critical error after an update:

1. WordPress' recovery mode email (sent to the admin address) lets you log in and deactivate
   the plugin. Alternatively, rename `wp-content/plugins/ai-customer-experience` over
   FTP/SSH to deactivate it.
2. Data is not affected by deactivation. Install the previous ZIP with "Replace current with
   uploaded", then activate.
3. If the database upgrade failed, System Status shows the error. Fix the cause (usually
   missing ALTER permission for the database user) and click "Repair database tables".

Restore from backup only if data itself was damaged. The plugin's tables are
`{prefix}aicxa_visitors`, `aicxa_conversations`, `aicxa_messages`, `aicxa_knowledge`,
`aicxa_knowledge_chunks`, `aicxa_activity`, `aicxa_notes`, plus the `aicxa_settings` and
`aicxa_*` options.
