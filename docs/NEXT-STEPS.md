# Next steps: GitHub, v1.0.0 release, development site

These steps need your GitHub account and WordPress administrator access. Each step
lists what to check before moving on.

Repository: https://github.com/priyathamm-M/ai-customer-experience
Plugin ZIP to install: `ai-customer-experience.zip` (version 1.0.0,
SHA-256 `d7922a59d1b81f6020501fb7ebb2114d7d40c978b7dc26c19ec154ef7aeea42e`)

---

## A. Make the repository public

GitHub → repository → Settings → General → Danger Zone → Change visibility → **Public**.

Why: WordPress sites check for updates without logging in to GitHub. While the repository is
private, every site gets "Not Found" and never sees an update. The code contains no
passwords, tokens or client data. (For a private setup, see DEPLOYMENT-GUIDE.md section 6.)

Check: open https://github.com/priyathamm-M/ai-customer-experience in a private browser
window. You should see the repository without logging in.

## B. Push the source code (keeps the full history and both branches)

On your computer, unzip `ai-customer-experience-source.zip`, then:

```bash
cd ai-customer-experience-source
git remote add origin https://github.com/priyathamm-M/ai-customer-experience.git
git push -u origin develop
git push origin main
```

* `develop`: the complete 1.0.0 source with its full history (based on the 0.3.0 baseline).
* `main`: the 0.3.0 baseline. It becomes 1.0.0 when you merge the pull request in step C.

If `git push origin main` is rejected because GitHub created the repository with a README,
run `git push --force-with-lease origin main` only if that README is the only commit on
GitHub. Otherwise ask me first.

Check: the Actions tab shows a **CI** run for `develop` with green checks: three
"PHP … syntax" jobs and "Test build of the ZIP". Open the run → Artifacts → download
`ai-customer-experience-…`: it is the same plugin ZIP, built by GitHub.

## C. Approve 1.0.0: merge develop into main

Pull requests → New → base `main` ← compare `develop` → Create → wait for CI → **Merge**.

## D. Publish the v1.0.0 release (only when you approve it)

Releases → Draft a new release:

* Choose a tag → type `v1.0.0` → **Create new tag: v1.0.0 on publish**, target `main`
* Title: `1.0.0`
* Description: paste `docs/RELEASE-NOTES-1.0.0.md`
* Leave "Set as a pre-release" unticked → **Publish release**

Check (about a minute later): Actions tab → "Build release ZIP" is green, and the release
page lists the asset **ai-customer-experience.zip**. Its SHA-256 (shown in the workflow
summary) should be `d7922a59…42e`, identical to the ZIP delivered, because the build is
reproducible from the same commit.

If the workflow fails with "Resource not accessible by integration" (HTTP 403): Settings →
Actions → General → Workflow permissions → "Read and write permissions" → Save, then
Actions → Build release ZIP → Run workflow → tag `v1.0.0`.

Until the release is published, sites with 1.0.0 show "Last error: Could not retrieve version
information…" on System Status. This is expected: GitHub has no release to report yet.

## E. Install 1.0.0 on the development site (dev.omahaseocompany.com)

1. **Back up**: your host's backup, or a plugin such as UpdraftPlus (database + plugins).
2. WordPress Admin → Plugins → Add New Plugin → Upload Plugin → choose
   `ai-customer-experience.zip` → Install Now.
3. WordPress says the plugin is already installed → **Replace current with uploaded**.
   The existing plugin and its data are not deleted. The plugin stays active.
4. Customer Experience → Settings → **System Status**: every table "OK", database schema
   **1.3.0**, plugin version **1.0.0**, Plugin updates: repository
   `priyathamm-M/ai-customer-experience`.
5. Purge any page cache (caching plugin, host cache, Cloudflare).

Verify (about 10 minutes):

| Check | Where | Expected |
|---|---|---|
| Activation | Plugins | "AI Customer Experience Assistant 1.0.0 by Omaha SEO Company", active |
| Dashboard | Customer Experience → Overview | Totals and a setup checklist; no "Soon" labels |
| Content Scanner | Content Scanner → Scan website | Scan completes; indexed pages count |
| Knowledge Base | Knowledge Base | Your pages/products; earlier manual edits still there |
| Launcher | Website in a private window | Round chat button at the bottom right on the homepage and inner pages |
| Chat | Click it, ask about something on one of your pages | Reply labelled "Automated reply" quoting the page, with a link |
| Contact form | "Leave your contact details", tick consent, send | Confirmation; email to the admin address (if mail works on the site) |
| Visitors & Leads | Admin | Your test visitor, Lead status "New" |
| Conversations | Admin | The test conversation with all messages |
| Analytics | Admin | 1 new visitor, 1 conversation, 1 lead today |
| Settings | Chat Widget → change the colour → Save | Launcher colour changes after a cache purge |
| Console | Browser DevTools → Console, on the website | No errors from `widget.js` |
| PHP errors | Host error log, or `wp-content/debug.log` if WP_DEBUG_LOG is on | No entries mentioning `ai-customer-experience` |

Then delete the test visitor (Visitors & Leads → Delete), or keep it.

If the launcher does not appear: check Settings → General (Enable plugin features on;
Widget visibility "All visitors"; Show on desktop/mobile), purge the cache, and check that an
optimisation plugin is not delaying `ai-customer-experience/public/js/widget.js`.

## F. Turn on automatic updates (per site, optional)

Plugins → AI Customer Experience Assistant row → **Enable auto-updates**.
Sites where this is off still show new versions; an administrator clicks "Update now".

## G. Client websites

Install the same ZIP once on each client site (steps E1–E5 and F). After that, every published
release reaches them through WordPress. Each site keeps its own visitors, leads,
conversations, Knowledge Base and settings.

## H. Future releases

1. Develop on `develop`; bump the version in `ai-customer-experience.php` (header and
   `AICXA_VERSION`) and `readme.txt` (Stable tag and changelog). Push; CI checks it.
2. Test on staging (download the CI artifact ZIP and upload it).
3. Approve: merge `develop` → `main`.
4. Publish release `vX.Y.Z` from `main` (step D). Sites detect it within about 12 hours;
   "Check for updates" on the Plugins screen shows it at once.

Details: DEPLOYMENT-GUIDE.md sections 3–5.
