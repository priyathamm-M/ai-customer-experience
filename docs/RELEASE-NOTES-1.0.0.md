# AI Customer Experience Assistant 1.0.0

First production release. Upgrading from 0.3.0 keeps all data and settings.

## New
- **Chat widget** on the website: floating launcher (bottom right or left), chat window with
  history across pages and visits, welcome message, loading and error states, mobile
  full-screen layout, keyboard and screen-reader support. Fixes the missing chat launcher in
  0.3.0, which had the settings but no widget.
- **Automated local replies**, clearly labelled: predefined replies, answers quoted from the
  website's own content (with a link), related pages, default reply. No AI service is used.
- **Contact form** in the chat with consent checkbox, validation, spam protection and a
  new-lead email notification.
- **Visitors & Leads**: profiles, lead statuses (New, Qualified, Contacted, Converted,
  Closed), contact details, consent record, activity, notes, blocking, search, filters and
  bulk actions.
- **Conversations**: transcripts, open/closed/archived, notes, search in message text, bulk
  actions, automatic closing of inactive conversations.
- **Analytics** with date ranges and **CSV export** (visitors, leads, conversations,
  messages, Knowledge Base) with an option to leave out contact details.
- **Voice button** that tells visitors voice is not available yet (no microphone access).
- **WordPress privacy tools**: personal data export and erasure, suggested policy text.
- **Updates from GitHub releases** of `priyathamm-M/ai-customer-experience` (Plugin Update
  Checker 6.0), with an automatic release packaging workflow. Only published stable releases
  that carry `ai-customer-experience.zip` are offered; tags, branches and GitHub's source ZIP
  are never installed. Automatic installation happens only where a site administrator
  enabled auto-updates for the plugin.

## Improved
- Database upgrades are locked, logged on System Status and retried if they fail.
- Development labels removed from the admin interface.

## Database
Schema 1.3.0 (adds columns to the visitors table only). No data is removed.

## Upgrade notes
- Back up before upgrading. Upload with "Replace current with uploaded"; the plugin stays active.
- This is the last manual upload: later versions arrive through WordPress updates
  (the repository must be public; see docs/DEPLOYMENT-GUIDE.md).
