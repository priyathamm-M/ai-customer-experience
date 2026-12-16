# AI Customer Experience Assistant 1.3.0: release notes

**Status:** release candidate on `develop`. Not merged into `main`, not published as a GitHub release, not
deployed anywhere.

**Base.** 1.2.0 (on `develop`, never released). The last published release is v1.1.0. Upgrades from 1.1.0, 1.2.0,
1.0.0 and 0.3.0 are tested.

**What stays the same.** Replies are still produced locally on the site from approved replies, built-in rules and
a search of the site's own content. No AI model, external service or API key is used.

## What changed for visitors

1. **Guest-first chat.** Visitors open the chat, see the welcome message and the contact options, and can ask
   questions straight away. They do not need to give a name, email or phone. "Ask for visitor details before
   chatting" (1.2.0) is now **off by default**.
2. **Approved answers first.** The site owner's "keywords | reply" rules are checked before anything else.
   - Matching order:
     1. the exact phrase
     2. the keyword phrase within the question
     3. all words of a multi-word keyword, in any order and in simple word forms ("Where is your office located?"
        matches "office location")
   - The most specific rule wins, whatever the rule order ("local seo" beats "seo").
   - Two questions in one message get two approved replies.
   - Website content is searched only when no approved reply matches.
3. **Information boundary.** These requests are refused with the approved wording, and the website is not searched
   for them:
   - company finances
   - personal contact details of owners and staff
   - other clients' prices, records, contracts and invoices
   - passwords and API keys
   - internal settings
   - other visitors' conversations and leads

   If the same message also asks something public, the public part is answered first and the private part refused.
   Ordinary service questions are not affected: pricing, "do you need a contract?", "can SEO increase my revenue?",
   "how do you get more leads?". 27 such questions are tested.
4. **Who the assistant is.** "Who are you?", "Are you a bot?" and "Are you Google support?" get the assistant
   introduction. With the dev site's assistant name, it is the client's approved text.
5. **Human contact.**
   - Contact Us, the public phone number, the public email, the free SEO audit page, the free AI visibility audit page
     and other approved links are shown as clickable buttons. They appear under the welcome message, the default
     reply, refused requests and requests for a person.
   - Phone numbers, email addresses and web addresses inside replies are links (`tel:`, `mailto:`, `https:`).
6. **Honest replies.** No reply says that someone was notified, a chat was transferred, or a call or booking was
   arranged.
   - "Can I speak to a real person?" explains that the chat cannot transfer, and shows the contact options.
   - "Can you approve my quote?" is declined, with the contact options.
7. **Follow-up form, only on request.**
   - When to show it:
     - It opens when the visitor asks for a follow-up ("call me back", "I'd like a quote").
     - It can also be opened from the "Ask the team to follow up" button under the default reply or a request for
       a person.
   - Fields: full name; an email address or a phone number (at least one, both saved if given); an optional message;
     consent with its explanation.
   - The server checks everything, with the same rules as the 1.2.0 details form.
   - The form shows inline messages and a loading state, and a double click sends one request.
   - The confirmation says the request was saved. It no longer says the details "were sent to the team".
8. **Privacy help.** "I accidentally shared my phone number" gets an explanation of who can see the conversation
   and how to ask for it to be deleted.
9. **Keyboard and layout.**
   - While the chat is open, Tab and Shift+Tab stay inside it at every screen size.
   - Escape closes it, and focus returns to the launcher.
   - New controls have visible focus outlines.
   - Layouts are tested at 1440, 1024, 768 and 390 px.
10. **Launcher position.**
    - The launcher no longer covers website controls. When footer links or a back-to-top button are under it, it
      moves up just far enough. On the dev site at 1024 and 768 px it covered the footer's Pinterest and Google Maps
      icons.
    - Its distance from the side and the bottom can be set.

## What changed for administrators

### New settings

| Tab | Setting | Default |
|---|---|---|
| General | Assistant introduction | "I'm the {name}. I provide automated answers about our services, hours and how to reach the team." |
| Chat | Reply to requests for private information | The client's approved wording |
| Chat | Launcher distance from the side / bottom | 20 px / 20 px (16 px on phones, as before) |
| Chat | Keep the launcher clear of (CSS selectors) | Footer links and buttons, common back-to-top buttons |
| Contact options (new tab) | Contact Us page | Empty: uses the published page at /contact-us/ or /contact/ |
| Contact options | Public business phone number, public business email address | Empty |
| Contact options | Free SEO audit page, free AI visibility audit page | Empty |
| Contact options | Other approved links (up to 5, "Label \| address") | Empty |
| Contact options | Show contact options under the welcome message | On |
| Content Scanner | Content types used in chat answers | All indexed types (no change in behaviour) |

### Changed defaults

| Setting | 1.2.0 | 1.3.0 |
|---|---|---|
| Ask for visitor details before chatting | On | **Off** |
| Default reply | "…Leave your contact details and the team will get back to you." | "I couldn't find an approved answer to that. I can help with questions about our services, opening hours and how to reach the team. For anything else, please contact our team." |
| Contact form prompt | "Want us to follow up? Leave your details (optional)." | "Want the team to follow up with you? Leave your name and an email address or phone number." |

- The old default reply and prompt are replaced on upgrade **only if they were never edited**; edited texts are
  kept. Other saved settings are kept as they are.
- A site that ran 1.2.0 keeps its saved "Ask for visitor details before chatting" value. 1.2.0 was never released, so
  this affects test sites only.

### Approved replies

- New placeholders: `{contact_url}`, `{phone}`, `{email}`, `{seo_audit_url}`, `{ai_audit_url}`, `{site}`.
- The rule format is unchanged (`keyword, other phrase | reply`).

### New-lead emails

- Sent **once per lead**, also for simultaneous submissions (atomic lead creation).
- Sent only when a visitor becomes a lead through the follow-up form, or through the details form if it is switched on.
- The result is recorded in the visitor's timeline, without the address:
  - "New-lead email handed to WordPress for sending"
  - "… could not be sent (WordPress email failed)"
  - "… not sent: no valid recipient address"
- **Recipient:** the notification address, otherwise the WordPress administration email. An invalid notification
  address is rejected on the settings screen with a message.
- **Admin notices** (Dashboard, Settings and Visitors & Leads) appear when emails are on but no valid recipient
  exists, or when the last email failed.
- "Handed to WordPress" means `wp_mail()` accepted the email. Delivery depends on the site's email setup.

### Knowledge Base

- Each record shows whether it is used in chat answers, and why not: excluded, not public, not indexed yet, or the
  content type is turned off.
- The line above the list shows how many records are used in answers, and which content types.
- With Posts unticked under "Content types used in chat answers", blog articles stay indexed but are not quoted to
  visitors.

## Database, compatibility, data

- **Database:** no changes. No new tables or columns, no migration; the schema stays 1.3.0. New options:
  `aicxa_settings_texts` and `aicxa_last_lead_email`, both removed on uninstall.
- **Data:** visitors, leads, conversations, messages, activity, notes, the Knowledge Base and settings are
  preserved. Upgrade tests compare every row before and after.
- **Compatibility:** PHP 7.4, 8.3 and 8.4; WordPress 6.6 and 7.2; MariaDB 10.11 and MySQL 8.0; single site and
  multisite; Chrome, Firefox and WebKit.
- **Updater:** the GitHub release updater is unchanged.

## After updating

1. Clear the page cache (LiteSpeed Cache → Purge All), so pages load `widget.js?ver=1.3.0` and
   `widget.css?ver=1.3.0`.
2. Enter the values in `DEV-SITE-CONFIGURATION-1.3.0.md`.
3. Work through `ACCEPTANCE-CHECKLIST-1.3.0.md`.
