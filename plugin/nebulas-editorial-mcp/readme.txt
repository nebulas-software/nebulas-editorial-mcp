=== Nebulas Editorial MCP ===
Contributors: jackarru
Tags: mcp, editorial workflow, ai assistant, post scheduling, seo
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.5.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html

Review AI writing suggestions in WordPress. Approve drafts, schedule posts and check SEO fields with a native MCP server by Nebulas Software.

== Description ==

Connect an MCP assistant to WordPress. Authors can review a private proposal, select an existing image by ID, check categories and tags, and approve a draft or schedule. Updating a published article requires an explicit confirmation in WordPress. Only use replacement for plain text.

== Installation ==

1. Upload the plugin ZIP to an isolated WordPress site and activate it.
2. Under Posts > Nebulas Editorial MCP, enable site access and your account, choose permissions and save.
3. Copy the HTTPS address into ChatGPT, Claude or Grok, choose OAuth automatic registration and authorize in WordPress. Manual tokens are available under advanced settings.
4. Request a private draft and follow the review link.

== Manual connection instructions ==

Under Posts > Nebulas Editorial MCP, enable site reviews, WordPress sign-in and your account. Save only the permissions you need. The buttons open settings. Create the connector there using the name Nebulas Editorial MCP and this HTTPS address.

ChatGPT — Open Settings > Plugins > + > Add custom MCP server. Paste the address, select OAuth with automatic registration and choose Create as a plugin. If unavailable, check your workspace permissions.

Claude — In Settings > Connectors, choose Add custom connector. Enter the name and address, leave OAuth credentials blank for automatic registration and select Connect.

Grok — Open Connectors > New Connector > Custom. Paste the address and select OAuth with automatic registration. If required, use client ID grok, PKCE (none), no secret and scope editorial.review.

Sign in as the WordPress author, review access and approve. Test with list_categories. If it fails, check that the assistant can reach the HTTPS endpoint and OAuth discovery URLs.

Only for clients supporting custom headers, generate a token in advanced settings and set Authorization: Bearer YOUR_TOKEN in the client. Never paste a token into chat or a URL.

== Frequently Asked Questions ==

= Can an assistant publish directly? =
No. Only a signed-in author with the required permissions can approve a change in wp-admin.

= Does it send data to Nebulas Software? =
No. Your chosen client receives the tool results you request. Optional OAuth sends access tokens to the introspection service configured by your administrator. Review that provider's privacy terms before enabling it.

= What happens when traffic is low? =
Configure a monitored system scheduler for WordPress cron. Page-triggered cron alone can run late.

== Changelog ==

= 0.5.2 =
* Added manual connection instructions in English and Italian.

= 0.5.1 =
* Grok web connector with a dedicated OAuth callback, consent and revocation.

= 0.5.0 =
* One-screen setup, local OAuth with PKCE, per-author permissions, discovery check and connection management.

= 0.4.0 =
* Editorial dashboard, page and custom content support, featured images, search metadata, optional OAuth protected resource and Italian admin translations.
