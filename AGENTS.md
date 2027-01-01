# Repository instructions

Read [CONTRIBUTING.md](CONTRIBUTING.md) for local checks and the review checklist.

## Generic and configurable features

- Build every feature so that any WordPress site can use it. Never hardcode a site, author, post type, taxonomy, label, message or publishing rule in code.
- Make every site-specific value configurable from the WordPress admin interface, with a generic default. A value that can only be changed in the database or in code does not meet this rule.
- When you generalize an existing behavior, keep the current settings of installed sites through an upgrade step in the plugin.
- Keep site names and customer vocabulary out of code, translations and default texts.
- Never expose tokens or other secrets in the interface or in logs.
- If a requirement cannot be made generic or configurable, stop and ask the maintainers before implementing it.
