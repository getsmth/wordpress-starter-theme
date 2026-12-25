# Changelog

Notable changes to this theme. Versions follow [Semantic Versioning](https://semver.org/).

## Unreleased

### Security

- The contact form and login limits no longer trust an `X-Forwarded-For` header sent by the visitor.
  It is read only when the request comes from a proxy listed in `WPS_TRUSTED_PROXIES`. **Sites behind
  Cloudflare or another proxy must set this constant**, otherwise all visitors share one limit. See
  [Behind a proxy or CDN](docs/WORKFLOW.md#behind-a-proxy-or-cdn).
- Usernames no longer show in the sitemap, REST embeds, feeds, author links or comment classes, and
  author URLs answer the same for real and made-up names. See
  [Username privacy](docs/WORKFLOW.md#username-privacy).
- The login form, the password reset form and REST application passwords no longer show whether an
  account exists. If a reset email can't be sent, that is now written to the PHP error log instead of
  shown on the page.

### Changed

- The Contact Form 7 spam filter ships with a shorter, neutral keyword list. Sites can add their own
  terms with `WPS_ANTISPAM_KEYWORDS` in `wp-config.php`.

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
