# Next steps: approve and release 1.1.0

These steps need your GitHub account and WordPress administrator access. Nothing here has
been done for you: no pull request was merged, no tag or release was created, and no
website was changed.

Repository: https://github.com/priyathamm-M/ai-customer-experience (public)

| Branch | Contents |
|---|---|
| `main` | 0.3.0 baseline (commit 22727f6). Unchanged. |
| `develop` | 1.0.0 and the 1.1.0 release candidate, with full history on top of `main`. |

There are no tags or releases on GitHub yet. Version 1.0.0 was never released, and 1.1.0
contains everything in 1.0.0. The first release can therefore be **v1.1.0**.

Plugin ZIP (release candidate): `ai-customer-experience.zip`, version 1.1.0,
SHA-256 `c5abb4f040f8ffbaedf545dbab6edf7f614b0067a2861f1517dcf058be59f3cb`.

---

## A. Test the release candidate on a staging or development site

1. Back up the site (files and database).
2. Plugins → Add New Plugin → Upload Plugin → `ai-customer-experience.zip` →
   **Replace current with uploaded**. Data and settings are kept. There is no database
   change from 1.0.0. From 0.3.0, the schema is upgraded to 1.3.0 automatically.
3. Purge any page cache or CDN.
4. Ask the chat questions about your own pages, for example:
   * a long question ("Can you explain … in more detail instead of showing the pages?")
   * a follow-up ("Explain that in more detail", "Can you give me an example?", "How much
     does it cost?", "Can you compare them?")
   * something the site does not cover (expect the default reply)
   * a request for a link ("Send me the link to the … page")
5. Optional: add business-specific words under Customer Experience → Chat Widget →
   **Related words**, for example `lawn, grass, turf`.
6. Check Customer Experience → Conversations: the replies show with headings and lists.

## B. Approve: merge develop into main

Pull requests → New → base `main` ← compare `develop` → Create → wait for CI (three PHP
syntax jobs and the test build) → **Merge**.

The ZIP is reproducible. A merge commit gives the same ZIP, because file times come from the
last commit that changed plugin files.

## C. Optional: tag the 0.3.0 baseline

The `v0.3.0` tag exists only in the delivered source history. Pushing it from this session
was refused by GitHub (HTTP 403). To create it:

```bash
git push origin v0.3.0
```

Or on GitHub: Releases → Draft a new release → tag `v0.3.0`, target commit `22727f6` →
save as a **draft** or **pre-release**. Client sites never install drafts or pre-releases.

## D. Publish the v1.1.0 release (only when you approve it)

Releases → Draft a new release:

* Choose a tag → type `v1.1.0` → **Create new tag: v1.1.0 on publish**, target `main`
* Title: `1.1.0`
* Description: paste `docs/RELEASE-NOTES-1.1.0.md`
* Leave "Set as a pre-release" unticked → **Publish release**

Check, about a minute later:

* Actions tab → "Build release ZIP" is green.
* The release lists the asset **ai-customer-experience.zip**.
* Its SHA-256 in the workflow summary is `c5abb4f0…59f3cb`, the same as the delivered ZIP.

If the workflow fails with "Resource not accessible by integration" (HTTP 403):

1. Settings → Actions → General → Workflow permissions → "Read and write permissions" → Save.
2. Actions → Build release ZIP → Run workflow → tag `v1.1.0`.

## E. Sites

* **Sites with 1.0.0** (installed manually) find 1.1.0 at their next update check. Plugins →
  "Check for updates" shows it at once. Click "Update now", or let automatic updates install
  it if you enabled them.
* **Sites with 0.3.0 or no plugin**: one manual upload of the ZIP (step A2). After that,
  updates come from GitHub releases.
* Plugins → **Enable auto-updates** per site, if wanted.

## F. Future releases

1. Develop on `develop`. Bump the version in `ai-customer-experience.php` (the header and
   `AICXA_VERSION`) and in `readme.txt` (the Stable tag and the changelog). Push, and CI
   checks it.
2. Test on staging: download the ZIP from the CI run's artifacts and upload it.
3. Approve: merge `develop` → `main`.
4. Publish the release `vX.Y.Z` from `main` (step D).

Details: DEPLOYMENT-GUIDE.md sections 3–5.
