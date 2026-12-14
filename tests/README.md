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
| `v1/upgrade-03.sh` | Upgrade 0.3.0 → 1.0.0 with data; interrupted/failed schema upgrade |
| `v1/chat.php` | Public chat API: identity, ownership, replies, contact form, consent, leads, visibility, rate limits |
| `v1/admin.php` | Visitors/leads/conversations admin actions over HTTP, CSV export, analytics, privacy tools, maintenance |
| `v1/updates.sh` | GitHub update lifecycle with a simulated GitHub API (`v1/github-mock-mu.php`) |
| `v1/multisite.php` | Per-site data isolation on multisite |
| `v1/scale.php` | 20k visitors, 40k conversations, 200k messages, 5k-page knowledge base |
| `v1/widget-browser.py` | Chat widget in Chrome, Firefox and WebKit (Playwright) |
| `v1/multiclient-browser.py` | Two sites in subdirectories of one host, plain permalinks, classic and block themes |
| `v1/admin-browser.py` | Admin screens in Chrome |
