=== Nebulas Editorial MCP ===
Tags: mcp, editorial workflow, ai assistant, post scheduling, seo
Requires at least: 6.5
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Review AI writing suggestions in WordPress. Approve drafts, schedule posts and check SEO fields with a native MCP server by Nebulas Software.

== Description ==

Connect an MCP assistant to WordPress. Authors can review a private proposal, select an existing image by ID, check categories and tags, and approve a draft or schedule. Updating a published article requires an explicit confirmation in WordPress. Only use replacement for plain text.

== Installation ==

1. Upload the plugin ZIP to an isolated WordPress site and activate it.
2. Enable Nebulas Editorial MCP under Settings, then opt in under Profile.
3. Open Posts > Nebulas Editorial MCP to create a token. Configure your client with the displayed HTTPS endpoint.
4. Request a private draft and follow the review link.

== Frequently Asked Questions ==

= Can an assistant publish directly? =
No. Only a signed-in author with the required permissions can approve a change in wp-admin.

= Does it send data to Nebulas Software? =
No. Your chosen client receives the tool results you request. Optional OAuth sends access tokens to the introspection service configured by your administrator. Review that provider's privacy terms before enabling it.

= What happens when traffic is low? =
Configure a monitored system scheduler for WordPress cron. Page-triggered cron alone can run late.

== Changelog ==

= 0.4.0 =
* Editorial dashboard, page and custom content support, featured images, search metadata, optional OAuth protected resource and Italian admin translations.
