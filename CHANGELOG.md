# Changelog

Notable changes to this theme. Versions follow [Semantic Versioning](https://semver.org/).

## 0.5.2 — Initial public release

First public version. It includes:

- **Blocks:** 16 ACF blocks, one folder each, with field groups stored as ACF Local JSON and a
  generator for new blocks.
- **Build:** Vite, SCSS and ES modules, with content-hashed assets and per-block styles and scripts.
- **Front end:** self-hosted fonts, WebP versions of uploaded images, a skip link, reduced-motion
  support and demo pages (Style Guide and Media).
- **SEO and analytics:** meta, Open Graph and JSON-LD output that steps aside for an SEO plugin;
  optional GTM/GA4 with Consent Mode v2 defaults.
- **Security and admin:** XML-RPC disabled, user enumeration blocked, optional login rate limit, a
  limited "Site Manager" role and comments turned off.
- **Forms:** AJAX contact form handler with nonce, honeypot and rate limit; optional reCAPTCHA v3
  and a spam filter for Contact Form 7.
- **Languages:** Polylang support, an optional path-prefix language router and an optional machine
  translation helper.
- **Operations:** token-gated maintenance tools, a database sync script and example deploy
  workflows.
- **Checks:** ESLint, Stylelint, PHPStan level 8, a PHP 8.1–8.4 syntax matrix and a Playwright
  smoke test on every pull request.
