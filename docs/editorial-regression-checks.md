# Consent and block editor checks

Use a disposable WordPress site with the plugin active. Run `wp eval-file tests/gutenberg-roundtrip.php` from the repository root. This check creates no posts.

For new approvals, blank lines separate editable paragraphs and single line breaks stay inside a paragraph. Existing posts are unchanged. In a private test draft, open the block editor, verify each paragraph is valid and independently editable, then save and reopen. Check accents, quotes and the separate final paragraph. Gutenberg can normalize bracket entities after manual editing. Review literal shortcode-like text before saving again.

In Chromium, test the consent form with a registered provider. The form posts locally and its 303 response returns to the selected static callback. Verify denial returns no code, an invalid nonce fails, an unregistered redirect is rejected and an incorrect PKCE verifier fails. Never log codes or tokens.
