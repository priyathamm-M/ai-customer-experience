# AI Customer Experience Assistant 1.2.0 — release notes

Release candidate · Database schema 1.3.0 (unchanged) · Requires WordPress 6.6+ and PHP 7.4+

## Summary

Visitors now enter their details before they can chat. When a visitor opens the chat, it
shows a welcome text and a short form:

- Full name (required)
- Email address and phone number: at least one is required, and both are saved if given

Until the form is completed, the message box, suggestions, the contact link and the "new
conversation" button stay hidden. The server enforces the same rule, so a message sent
around the form is refused.

After a successful submission:

- The visitor is listed as a **new lead** in Visitors & Leads, with the source "Details form
  before chatting".
- The details are linked to the visitor's conversation and shown at the start of its
  transcript.
- The lead notification email is sent, if it is enabled.
- The normal welcome message appears, and the visitor can ask questions immediately.

The details are asked once per visitor (browser). Reopening the chat or reloading the page
does not ask again.

## Settings

Under **Chat Widget**:

- **Ask for visitor details before chatting**: on by default, including on sites upgraded
  from 1.1.0. Switch it off to keep the 1.1 behaviour.
- **Message above the details form**: the default text is "Hi! Welcome. Before we get
  started, please share a few details so we can assist you better."
- If "Require consent" is on for the contact form, the details form shows the same consent
  checkbox and privacy policy link.

## Validation and security

Every rule below is checked on the server; the browser checks are for convenience only.

- **Name:** 2–100 characters. Letters are allowed, including accented letters, plus spaces,
  apostrophes, hyphens, full stops and commas. Digits, markup and web addresses are refused.
- **Email address:** must be a valid address, at most 100 characters. It is stored exactly
  as entered, never silently changed.
- **Phone number:** 7–15 digits. Spaces, dashes, brackets, dots and a leading + are allowed.
- **Identity:** a visitor is identified only by the visitor ID and secret token stored in
  their browser. The email address or phone number typed in the form is never used to find
  or merge visitor records. Another visitor cannot reach someone else's record or
  conversation.
- **No overwriting:** details already on the visitor record are never replaced; only empty
  fields are filled in. A second submission changes nothing, and creates no duplicate lead,
  activity record or email.
- **Abuse limits:** a hidden honeypot field catches bots. Each visitor can submit the form
  10 times per hour, and each IP address 30 times.
- **Output:** all output is escaped, in the widget (text only) and in WordPress Admin. The
  response to a submission contains no personal data. The activity log records which fields
  were given, not their values.
- **Requests:** these use the plugin's existing visitor ID and secret token (stored in the
  browser, not in a cookie) rather than WordPress nonces. Requests from other websites
  cannot read the token, and cached pages keep working; WordPress nonces in cached pages
  expire after 12–24 hours.

## Widget experience

- Clearly labelled fields, a hint ("Enter an email address, a phone number, or both") and a
  prominent **Continue to Chat** button that stays in view.
- Errors appear next to each field, with a summary. The first invalid field receives focus.
- While sending, the form shows a loading state ("Please wait…"), and double submissions
  are prevented.
- After a network error, a message appears and the visitor can try again.
- Keyboard and screen readers: fields are linked to their labels, hints and errors, invalid
  fields are announced, and focus is managed.
- Works on desktop, tablet and mobile (full screen), using the existing colours.

## Admin, analytics, export

- **Visitors & Leads** shows the name, email, phone, lead status, the source "Details form
  before chatting", the conversation and an "Entered details before chatting" activity.
  Lead management is unchanged.
- **Analytics** has a new figure, "Details entered before chatting".
- **CSV export**: the conversations export now includes the visitor's phone number. The
  visitors and leads exports already included all fields.
- **Lead notification emails** for phone-only leads no longer contain an empty "Email:" line.

## Upgrade notes

- **No database changes** (schema stays 1.3.0). All settings, visitors, leads,
  conversations, messages, activity and Knowledge Base data are kept.
- **Visitors who already gave a name and email** (for example through the 1.1 contact form)
  are not asked again.
- **Anonymous visitors from before the upgrade** see the form the next time they open the
  chat. Their earlier conversation continues after they submit.
- **Rollback to 1.1.0** ("Replace current with uploaded" with the 1.1.0 ZIP) was tested.
- **Page caches:** purge the page cache and the CDN cache (LiteSpeed and Hostinger CDN)
  once after updating. A page or script cached before the update may still load the 1.1.0
  widget script, which has no form. The server refuses messages without details anyway, so
  such a visitor would see "Please enter your details before chatting." instead of the form
  until the cache is cleared.

## Console errors on dev.omahaseocompany.com

None of the reported console messages came from this plugin, and nothing in the plugin
needed fixing for them. See `docs/CONSOLE-ERRORS-2026-12.md`.
