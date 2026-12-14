=== AI Customer Experience Assistant ===
Contributors: yourcompany
Tags: chat, leads, knowledge base, customer experience, visitors
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Customer experience foundation for WordPress: content indexing, local knowledge base, visitors and leads, conversations, chat widget and voice interface.

== Description ==

Phase 1 is the WordPress-side foundation. It runs entirely on your own site and makes **no external AI or API requests**. All visitor, conversation, message and knowledge-base data is stored in your WordPress database.

This build includes **Milestone 1 (Foundation)**, **Milestone 2 (Content Scanner)** and **Milestone 3 (Knowledge Base)**:

* Database tables for visitors, conversations, messages, knowledge base, knowledge chunks, activity and notes, verified on the System Status screen.
* Admin dashboard with sidebar navigation and statistics calculated from the plugin's own tables.
* Centralized settings (General, Chat, Voice, Content Scanner, Data & Privacy) and custom capabilities.
* Content scanner for pages, posts, custom post types, Gutenberg and Classic Editor content, Elementor and Elementor Pro (including Elementor 4 atomic elements), and WooCommerce products with variations and images. Background batch indexing, live progress, stop, retry, automatic change detection.
* Knowledge Base: statistics, search (title, content, product name, SKU), filters (content type, post status, included/excluded, indexing status, editor, role, date), sorting, pagination, record view with full product and variation data, manual edits that survive reindexing, restore original content, include/exclude/reindex/delete for single records and in bulk.
* Data prepared for Phase 2 retrieval (chunks built from the content in use, retrievability rules), without any AI processing.

Sections marked "Soon" in the admin menu are delivered in later milestones.

== Installation ==

New installation:

1. In WordPress, go to Plugins → Add New → Upload Plugin and upload `ai-customer-experience.zip`.
2. Click Activate. On multisite, activate it on each site individually; network activation is not supported.
3. Open Customer Experience → Settings → Content Scanner, choose the content types to index, then open Content Scanner and click "Scan website".

Upgrading from 0.1.x or 0.2.x:

1. Plugins → Add New → Upload Plugin → choose the ZIP → "Replace current with uploaded".
2. The first page load copies your data from the old "aca_" tables to the new "aicxa_" tables and verifies every row. Check the result under Settings → System Status.
3. The old data is kept unchanged as a rollback copy. To roll back, upload version 0.2.0 again with "Replace current with uploaded". When you are satisfied, remove the old data with "Remove legacy data" on the System Status screen.

== Frequently Asked Questions ==

= Does this plugin send data to OpenAI, Claude, Gemini or any other service? =

No. Phase 1 contains no AI provider integration and makes no external API requests.

= What happens to my data when I deactivate the plugin? =

Nothing. Deactivation only stops background tasks. Data is deleted only if you enable "Delete all plugin data when the plugin is uninstalled" (Settings → Data & Privacy) and then delete the plugin.

== Changelog ==

= 0.3.0 =
* Milestone 3: Knowledge Base screens, manual overrides with restore, include/exclude/delete, bulk actions, full WooCommerce product and variation data, Phase 2 retrieval rules.
* Internal prefix changed from "aca_" to "aicxa_" (tables, options, hooks, capabilities, REST namespace aicxa/v1). Existing data is migrated and verified automatically; the old data is kept until you remove it.
* Exclusion now keeps the scanner data; records with manual edits are kept as "Unavailable" when their content is unpublished.
* Database schema 1.2.0 (additive).

= 0.2.0 =
* Milestone 2: content scanner, extractors (Gutenberg, Classic, Elementor, Elementor Pro, WooCommerce), background indexing, change detection, Content Scanner screen.
* Database schema 1.1.0 (additive): knowledge.queue_source, knowledge.extractor, index status_queue. Upgrades from 0.1.0 automatically; existing data is unchanged.

= 0.1.0 =
* Milestone 1: foundation, database, admin interface, settings.
