# Nebulas Editorial MCP

**A WordPress MCP server for author-reviewed AI publishing** by [Nebulas Software](https://nebulas-software.com/).

Ask an assistant for a draft. Review the exact text, featured image, terms and search metadata in WordPress. Decide whether to save it, schedule it or discard it. No external publishing service or Python runtime is required on the site.

Version 0.5.2 · Beta · GPL-2.0-or-later · English and Italian admin interface

[Download the WordPress plugin ZIP](https://github.com/nebulas-software/nebulas-editorial-mcp/releases/download/v0.5.2-beta/nebulas-editorial-mcp-0.5.2.zip) · [Release notes](https://github.com/nebulas-software/nebulas-editorial-mcp/releases/tag/v0.5.2-beta) · [Build and test](CONTRIBUTING.md)

## Manual connection instructions

Open **Posts > Nebulas Editorial MCP > Manual connection instructions** for your site address and steps for each assistant. The guide is also available on the plugin settings page.

## Install on a test site

1. Upload the installable ZIP to WordPress over HTTPS. Activate it and open **Posts → Nebulas Editorial MCP**. You can also use **Set up access** in the Plugins list.
2. On this single screen an administrator enables the site and WordPress sign-in. Check **Enable my account**, choose permissions and **Save and continue**. Each author controls their own account. Drafts and scheduling are selected for new accounts. Replacement of existing content is off by default for new accounts.
3. Copy the **server address** into a custom connector in ChatGPT, Claude or Grok. Choose OAuth with automatic client registration (DCR). Follow the prompt to sign into WordPress, verify the site and callback displayed and authorize. No manual token is needed in this mode. The buttons open the provider's settings. They do not create the connector automatically.
4. Return here for the connection status, last activity and disconnect controls. Ask for a private test proposal. To add custom content types use the advanced site settings.

### Connect ChatGPT

[Open ChatGPT settings](https://chatgpt.com/settings/plugins-settings). Under Plugins choose **+ - Add custom MCP server**. Name it Nebulas Editorial MCP, enter the HTTPS address shown above the buttons in WordPress and choose OAuth with automatic registration (DCR). Review the requested access and choose Create as a plugin. Your workspace must allow custom MCP servers. The button opens settings and does not install a connector automatically.

### Connect Grok

Open [Grok Connectors](https://grok.com/connectors), choose **New Connector - Custom** and paste the server address from WordPress. Select OAuth with automatic registration. If Grok asks for a public client ID, use **grok** with PKCE (none), no client secret and the discovered endpoints. Leave scopes empty or use editorial.review. WordPress accepts the exact redirect https://grok.com/connectors-oauth-exchange-code/ including the final slash. Review the WordPress consent prompt, then enable the desired tools in Grok. Try listing categories first.

Grok has its own connection and revocation control. If a client version cannot send S256 PKCE and the MCP resource identifier, use the advanced bearer option where available. Provider requests are simulated in the test suite. Live Grok account verification is pending.

### How local connections work

The built-in OAuth service requires HTTPS, pretty permalinks, forwarded Authorization headers and a reachable WordPress login for the author. The discovery check makes a short HTTPS request to the site's own metadata. A blocked loopback can cause an inconclusive result. Do not enable native discovery if another service owns the same OAuth discovery path.

Only public clients with the exact ChatGPT stable callback, Claude web callback or Grok web callback are accepted. Use automatic registration with token endpoint authentication method none. No arbitrary redirect URLs or remote client metadata are fetched. Code exchange requires S256 PKCE, a state value and the exact MCP resource. The code expires after two minutes. Access lasts up to an hour and rotating refresh credentials expire after 30 days. One current connection per author, site and assistant is stored as digests. Reauthorizing replaces it. Disconnecting invalidates that connection and pending codes. Pausing site access does not erase author preferences.

Grok and other clients with custom bearer headers can use **Advanced token settings**. Save the private token directly in your client. Never paste it into chat. Legacy tokens remain valid until expiry or revocation and obey the author's permission settings. The optional external OAuth provider below takes precedence over local OAuth. Disable external grants with that provider.

This beta tests provider requests with simulated clients. Test a real account and your reverse proxy in staging. Provider plans, client registration modes and administrator policy can affect availability.

## Try a private proposal

> List my WordPress categories. Ask me to choose one. Propose a short article about a local library using the selected ID. Return the review link. Leave the date empty.

| MCP tool | Purpose |
| --- | --- |
| `list_categories` | First 100 categories. Use editorial_options for pagination. |
| `editorial_options` | Available types, taxonomies and terms. Set images to true for your uploaded images. Page numbers start at 1, with 30 items per page. |
| `propose_post` | Private plain-text proposal. Returns preview_id and review_url. |
| `review_status` | Read a proposal's state by preview_id. |

Example arguments for a new post, using IDs obtained from the site:

```json
{
  "title": "Inside the library",
  "text": "The reading room opens at nine.",
  "category_id": 3,
  "terms": {"post_tag": [5, 9]},
  "image_id": 42,
  "seo_title": "Library opening hours and reading rooms",
  "description": "Plan a visit to the library and find out when the reading room opens."
}
```

Omit optional fields you do not need. Use **Add media** in WordPress for uploads. The tool selects existing images belonging to the current author. It never fetches a remote file. Tags and custom terms must exist. Supplied taxonomy lists replace the selected terms. Use post_type for pages and enabled public REST types supporting the editor. New posts require a category. Title and body limits are 180 and 24,000 UTF-8 bytes.

## Editing and scheduling

For a replacement, provide post_id, post_type, full title and full plain text. The author sees the current source and the proposal. Approval replaces the entire body with escaped text in a preformatted block. **Do not use this for layouts, HTML or Gutenberg blocks you want to preserve.** Approving a live update changes the public article immediately. Existing updates cannot be scheduled. Native revisions depend on site configuration. Metadata and term changes may require separate recovery.

For a new scheduled post add publish_at in UTC YYYY-MM-DDTHH:MM:SSZ from five minutes to 366 days ahead. Check the displayed site time and UTC before approval. WordPress runs delivery through WP-Cron. Use a monitored external scheduler on low-traffic sites. Return to the review link to cancel more than a minute before publication, subject to edit and publish permissions. If a write is uncertain or the state is check, inspect WordPress before retrying.

## Search visibility and privacy

Optional SEO title and description apply on public singular views. The built-in output defers to Yoast SEO, Rank Math and All in One SEO when detected. Check the rendered head for duplicate tags with other plugins. No tracking, backlinks on visitor pages or automatic submissions.

Proposals expire after 48 hours. Pending text is stored in site options until consumed or purged by cron. A transient activity log keeps IDs, timestamps and states until 30 days after the decision or scheduled time. Cache eviction can remove it earlier. The dashboard retains up to 50 references per author. Revoke tokens and discard proposals before removal. Deactivation stops cleanup. Uninstall preserves settings, posts and metadata.

## Optional OAuth resource server

A site operator can supply a trusted HTTPS OAuth provider supporting token introspection and a site-specific subject mapping. No client secrets belong in source control. The provider handles client registration, login and authorization. The plugin checks active status, issuer, subject, resource audience, expiry and the editorial.review scope. The token must target the exact HTTPS MCP endpoint.

```php
add_filter( 'nem_oauth_config', static function ( $config, $site ) {
    if ( 1 !== $site ) return array();
    return array(
        'issuer' => 'https://identity.example',
        'introspection' => 'https://identity.example/introspect',
        'client_id' => getenv( 'EDITORIAL_CLIENT_ID' ),
        'client_secret' => getenv( 'EDITORIAL_CLIENT_SECRET' ),
    );
}, 10, 2 );
add_filter( 'nem_oauth_user_id', static function ( $id, $issuer, $subject, $site ) {
    // Replace both identifiers with a verified mapping. Deny everyone else.
    return 1 === $site && 'https://identity.example' === $issuer
        && 'verified-subject' === $subject ? 123 : 0;
}, 10, 4 );
```

OAuth sends opaque tokens to that provider only when configured. Disable access at the provider or by opting out. Test real clients and the proxy before deployment. The external provider replaces local discovery and token issuance while configured.

## License

Copyright 2026 Nebulas Software. Distributed under the GNU General Public License version 2 or later. See [LICENSE](LICENSE).
