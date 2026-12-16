# Dev site configuration for 1.3.0 (Omaha SEO Company)

**What this is.** Values to enter on https://dev.omahaseocompany.com/ after installing 1.3.0. The plugin ships with
generic defaults; everything specific to Omaha SEO Company is configuration.

**Where the values come from.** The address, hours, phone, email and page addresses below come from the dev
site's own public pages (Contact Us page, footer, home page), as checked on 16 December 2026.
- The client should confirm them before the pilot.
- The ownership and financial wording is the client's approved text.
- The service descriptions are drafts based on the site's own pages; the client should approve them too.

Fields that are not mentioned keep their defaults.

## Settings → General

| Field | Value |
|---|---|
| Assistant display name | `Omaha SEO Company Assistant` |
| Assistant introduction | Keep the default: `I'm the {name}. I provide automated answers about our services, hours and how to reach the team.` With the name above, this produces the client's approved introduction word for word. |
| Default welcome message | Draft: `Hi! I'm the Omaha SEO Company Assistant. Ask about our services, opening hours or how to reach the team.` |

## Settings → Chat

| Field | Value |
|---|---|
| Ask for visitor details before chatting | **Off** (the default in 1.3.0) |
| Default reply (no answer found) | Keep the default. |
| Reply to requests for private information | Keep the default; it is the approved wording: `I can only share approved public company information. For business inquiries, please contact our team.` |
| Launcher distance / Keep the launcher clear of | Keep the defaults. The dev site's footer social links are inside `<footer>`, so the default selector covers them. At 1024 and 768 px the launcher moves up when the page is scrolled to the footer. |
| Offer optional contact form / Phone number field / Require consent | On / Optional / On |
| Email me when a visitor leaves contact details | On. Notification email address: the address that should receive leads. Leave it empty to use the WordPress administration email. |

### Predefined replies (paste into "Predefined replies")

```
opening hours, what are your hours, your hours, business hours, when are you open, are you open, open today, open on weekends, what time do you open, what time do you close | We're open 7:30 a.m. to 8 p.m. every day.
office location, where is your office, office address, your address, where are you located, where are you, directions to your office, visit your office | Our office is at 11909 Arbor St, Suite F, Omaha, NE 68144. You're welcome to visit during our opening hours, 7:30 a.m. to 8 p.m. every day.
phone number, your number, call you, text you, contact details, contact information, contact info, how do i contact you, how can i contact you, how can i reach you, email address, your email | You can call or text us at (402) 616-5525 or email contact@OmahaSEOCompany.com. You can also use our Contact Us page: {contact_url}
free seo audit, seo audit, website audit, site audit, free audit, seo analysis | Yes. We offer a free SEO audit: we review your website, rankings and goals and give you a clear plan, with no obligation. Request it here: {seo_audit_url}
free ai visibility audit, ai visibility audit, ai visibility, ai audit, ai search visibility | Yes. Our free AI visibility audit shows how your business appears in AI search tools such as ChatGPT and Google's AI answers. Request it here: {ai_audit_url}
local seo, local search engine optimization, local search, google maps ranking, map pack, near me searches | Local SEO helps your business appear when people nearby search for what you offer, including in Google Maps results. Learn more: {site}/local-search-engine-optimization-omaha/
google business profile, google my business, gbp, gmb, business profile optimization, google business listing | Google Business Profile optimization means making your listing complete and accurate: business details, categories, services, photos, posts and reviews, so you can appear in local and Google Maps results. It is part of our Local SEO service: {site}/local-search-engine-optimization-omaha/
who founded, founder, who owns, owner of the company, who is the owner, ownership, who started the company, family owned | Nabil Molai founded Omaha SEO Company. The company describes itself as family-owned.
```

- `{contact_url}`, `{seo_audit_url}`, `{ai_audit_url}` and `{site}` are filled in from the Contact Options settings and
  the site address.
- Phone numbers, email addresses and web addresses in replies become links in the chat.

## Settings → Contact options

| Field | Value |
|---|---|
| Contact Us page | `/contact-us/` |
| Public business phone number | `(402) 616-5525` |
| Public business email address | `contact@OmahaSEOCompany.com` |
| Free SEO audit page | `/#audit` |
| Free AI visibility audit page | `/#audit` |
| Other approved links | Optional, for example `All services \| /services/` |
| Show contact options under the welcome message | On |

## Settings → Content Scanner

| Field | Value |
|---|---|
| Content types used in chat answers | **Pages** only. Untick Posts, so blog articles stay indexed but are not quoted to guests. |
| Excluded pages or posts | Add the IDs of any page that should never be indexed. Examples: credits, thank-you pages, landing pages for campaigns. |

After saving, open **Knowledge Base**. The line above the list shows how many records are used in chat answers. Each
record says whether it is used, and why not.

## Check after configuring

The 22 prompts in `ACCEPTANCE-CHECKLIST-1.3.0.md` should give the answers listed there.
