# AI Customer Experience Assistant

WordPress plugin by Omaha SEO Company: website chat widget with local automated replies,
visitor and lead management, conversation history, a Knowledge Base built from the site's
content (Gutenberg, Classic, Elementor, WooCommerce), analytics and CSV export.
No external AI services are used; all data stays in each site's own database.

* Requires WordPress 6.6+ and PHP 7.4+.
* Updates are delivered from this repository's GitHub releases (asset `ai-customer-experience.zip`).

## Repository layout

| Path | |
|---|---|
| `ai-customer-experience.php` | Main plugin file (version, schema version, update repository) |
| `includes/`, `admin/`, `public/`, `languages/`, `uninstall.php` | Plugin code |
| `vendor/plugin-update-checker/` | Plugin Update Checker 6.0 (MIT), unmodified |
| `bin/build-zip.sh` | Builds `dist/ai-customer-experience.zip` (checks versions, syntax, package layout) |
| `bin/make-pot.php` | Regenerates `languages/ai-customer-experience.pot` |
| `.github/workflows/` | `ci.yml` (syntax + test build), `build-release.yml` (attaches the ZIP to published releases) |
| `docs/` | Deployment, update and operations guide; release notes |
| `tests/` | Development test suites (not shipped) |

Files under `.github/`, `bin/`, `docs/`, `tests/` are excluded from the plugin ZIP
(`.gitattributes` export-ignore).

## Releasing

See [docs/DEPLOYMENT-GUIDE.md](docs/DEPLOYMENT-GUIDE.md), sections 3–5. In short: update the
version in the plugin header, `AICXA_VERSION` and `readme.txt` (Stable tag + changelog),
push, then publish a GitHub release tagged `vX.Y.Z`. The workflow attaches the ZIP; sites see
the update at their next check.

Update source: `https://github.com/priyathamm-M/ai-customer-experience` (must be public).
Only published stable releases with the `ai-customer-experience.zip` asset are offered to sites.
