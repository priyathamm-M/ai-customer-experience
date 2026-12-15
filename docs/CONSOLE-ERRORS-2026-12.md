# Console messages on dev.omahaseocompany.com (investigated 15 December 2026)

## How this was checked

- **Browser:** a clean Chrome 158 session with no extensions and an empty profile (Playwright).
- **Pages:** all 26 pages in the site map (23 pages and 3 posts), each scrolled after loading.
- **Captured:** console messages, uncaught errors with their source, failed requests and
  HTTP errors.
- **Hostinger browser check:** the CDN first answers every new browser with a "Checking
  your browser…" page (HTTP 403) and then loads the real page. That 403 is part of the
  hosting security check, not a site error; the measurements were taken on the real pages.
- **Plugin files:** the `widget.js` served by the site was compared with the published
  v1.1.0 release asset (byte-identical) and checked with a JavaScript parser (`node --check`).
- **Server PHP logs:** not available from here. Locally, the plugin wrote no PHP notices,
  warnings or errors in any test run.

## Results

| Console message | Seen in the clean session? | Source | From this plugin? | What to do |
|---|---|---|---|---|
| `Uncaught ReferenceError: gtag is not defined` | Yes, on all 26 pages | Header Footer Code Manager (HFCM by 99 Robots) **snippet #1 "Google Ads Phone Call"** calls `gtag('config', …)`. **Snippet #3 "Google Tag Manager"**, which defines `gtag`, is printed after it. | No | In HFCM, give snippet #1 a later position than snippet #3, or move its `gtag('config', …)` line into snippet #3 after `gtag('config', 'AW-968732891');`. |
| `Failed to load resource: net::ERR_BLOCKED_BY_CLIENT` | **No** | A browser extension (ad or tracking blocker) blocking tracking scripts, for example googletagmanager.com, the Pixel Manager script, the Facebook pixel or Clarity. `ERR_BLOCKED_BY_CLIENT` is produced only by the browser, never by a website. | No | Nothing on the site. It disappears in a window without extensions. |
| `Pixel Manager: the data layer is on this page, but the Pixel Manager library did not start` | No (the clean session showed the normal "Pixel Manager: free … version 1.74.4" message) | The Pixel Manager for WooCommerce plugin (woocommerce-google-adwords-conversion-tracking-tag), when its script `pmw-public.p1.min.js` is blocked, which is the ERR_BLOCKED_BY_CLIENT case above. | No | Nothing; this follows from the blocker. |
| `Invalid or unexpected token` | **No**, on none of the 26 pages | Not reproduced. This plugin's script is identical to the published release and passes a JavaScript parser. Its settings are passed as data, never run as code, and the plugin prints no inline scripts. The usual causes are a browser extension injecting code, or an inline snippet with "smart quotes" on a page outside the site map or shown only to logged-in users. | No evidence it is | If it appears again, the console line shows a file name and line number (click it). Please send that, or the page URL. |
| `Permissions policy violation: unload is not allowed in this document` | No | Chrome reports this when a script adds an `unload` listener on a page where that event is disabled. On this site, jQuery 3.7.1 (WordPress core) adds one only when the page runs inside a frame (for example a preview frame), and Pixel Manager uses `beforeunload`. This plugin uses neither event. | No | Nothing needed; it is a Chrome warning, not a failure. |
| `recaptchacompat disabled` | Yes, as an informational log message | hCaptcha's `api.js`, loaded by Forminator with `recaptchacompat=off`. It describes the settings it was loaded with. | No | Nothing; it is not an error. |

Other messages seen in the clean session, none from this plugin:

- `Cannot read properties of null (reading 'children')` on /apple-ads-management-services/
  only. It comes from an inline slider script in the page content: the element with id
  `slider-dots` is missing from the page's HTML (the script is just after the "Next" button
  of that slider). The fix is in the page content: restore the dots container, or edit the
  script so it checks that the element exists.
- `net::ERR_ABORTED` for `https://….w.hcaptcha.com/logo.png`: hCaptcha cancels its own logo
  request; harmless.
- Debug messages from the OpenAI pixel (`[oaiq] …`) and KoalaLinks: informational.

## This plugin on the site

- **Script:** `widget.js?ver=1.1.0` loaded without errors on every page. Its settings are in
  a `data-aicxa-config` attribute (JSON, never run as code). The plugin adds no inline
  scripts and does not depend on jQuery, so script order and minification or combining by
  optimisation plugins cannot break it.
- **Caching:** pages are served from the LiteSpeed cache (`x-litespeed-cache: hit`). The
  plugin puts no per-visitor data in the page. Chat requests use the REST API with
  `Cache-Control: no-store`, so cached pages work.
- **Not done:** the chat was not opened on the dev site, so that no visitor records were
  created there. Its requests were tested on local copies instead.
