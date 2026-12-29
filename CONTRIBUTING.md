# Contributing to Nebulas Editorial MCP

Use synthetic content and a disposable WordPress site. Never include a real
post, token, site backup or personal configuration in an issue or test.

## Local checks

Use Python 3.10+ and Node.js 22 with npm. From the project root run

```sh
python package_plugin.py
python tests/playground.py
python tests/playground.py --delivery
```

The first command produces the installable ZIP in dist. The test runner
downloads the pinned Playground CLI and a disposable WordPress site. It
installs the ZIP, dispatches requests through WordPress, checks the review
forms and verifies author isolation, taxonomy and image permissions, SEO
fields, conflict handling and OAuth rejection cases. Local OAuth tests exercise registration, consent data, code exchange,
refresh rotation, scope checks and revocation. External introspection is simulated. A real HTTPS client and proxy require staging.

The delivery test waits over five minutes. Two articles share a deadline.
A separate invocation of wp-cron.php must publish the approved article
and leave the cancelled one in draft. A JSON report records the timing.

## Review checklist

- Keep all public writes behind author confirmation. Recheck permissions
  and immutable proposal data immediately before writing.
- Test rejection and recovery paths. Avoid logging private payloads.
- Update the English template and Italian gettext catalog for new UI
  strings. Compile the .po file to .mo with GNU msgfmt.
- Keep PHP dependencies and submitted code GPL-2.0-or-later compatible.
- Report security concerns privately to Nebulas Software. Do not post
  working credentials or private reproduction data publicly.
