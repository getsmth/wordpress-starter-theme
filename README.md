# WordPress Starter Theme

The base I use to build custom WordPress websites. It covers the groundwork most business sites
need, such as fast pages, sensible security defaults and simple editing, so project time goes into
the design and content that make each site different.

![Style Guide page of the theme: title, section links and brand colours](docs/screenshots/style-guide.png)

## What you get as a client

**Pages that load light.** Images you upload also get a smaller WebP version, fonts are served from
your own site instead of Google, and the slider code loads only on pages that have a slider.

**Editing without code.** Pages are built from ready-made blocks: hero, services, testimonials,
gallery and more. You fill in fields such as "Title" and "Button text", and the design stays
consistent. Contacts, menus and social links live on one Theme Settings screen.

**An account made for editing.** Your team gets a "Site Manager" role. It can manage content and
media, but not plugins, themes, users or site settings, which makes accidental breakage
much less likely.

**Security basics from day one.** Common ways to attack or probe a WordPress site are switched off by
default, and administrators can be required to use two-factor login.

**Accessibility considered early.** There is a "skip to content" link for keyboard users, sliders work
from the keyboard, and animations respect the visitor's reduced-motion setting. This is a good
starting point, not a compliance certificate: each finished site still needs its own check.

**No lock-in to me.** The code is open source, documented and checked automatically, so another
WordPress developer can take it over.

## Screenshots

These are the theme's two built-in demo pages with default styling and placeholder images. A real
project replaces the colours, fonts and content.

| Media layouts | On a phone |
|---|---|
| ![Media demo page with an image gallery](docs/screenshots/media.jpg) | ![Style Guide page on a phone screen](docs/screenshots/mobile.png) |

---

## For developers

### Stack

- Classic PHP theme (not a block theme), PHP 8.1+
- ACF Pro blocks, with field groups stored as Local JSON in the repo
- Vite, SCSS and plain ES modules; the theme's own scripts don't use jQuery
- PHPStan level 8, ESLint, Stylelint and a Playwright smoke test, run on every pull request

### Requirements

- WordPress 6.7+
- PHP 8.1+
- Node 22 (see `.nvmrc`) and Composer, for development only
- **[Advanced Custom Fields Pro](https://www.advancedcustomfields.com/pro/). This is a paid plugin and
  is not included.** Without it the theme still loads and shows an admin notice, but its blocks and
  the Theme Settings screen don't work.

### Quick start

```bash
cd wp-content/themes
git clone https://github.com/getsmth/wordpress-starter-theme.git
cd wordpress-starter-theme

npm install
npm run build     # assets/dist/ is not committed, so build before activating
```

Activate ACF Pro and then the theme in wp-admin. The next time an administrator opens wp-admin, the
theme creates its two demo pages, `/style-guide` and `/media`. To turn that off, add
`add_filter('wps_demo_pages', '__return_false');`.

> **Use a fresh site.** On activation the theme replaces the Editor role with "Site Manager", moves
> Authors and Contributors to Subscriber, and turns comments off. See `inc/roles.php` and
> `inc/comments.php` to change this.

To try it without a local WordPress, with Docker running:

```bash
npm run env:start
npx wp-env run cli wp theme activate "$(basename "$PWD")"
```

Then open <http://localhost:8888> (`admin` / `password`).

### Features

| Area | What is in the code |
|---|---|
| Blocks | 16 ACF blocks, one folder each. A generic `section` container holds small blocks such as `feature-card` and `stat-tile`; others (`hero`, `gallery`, `accordion`…) work on their own. `npm run scaffold -- <slug>` generates a new one. |
| Performance | Content-hashed assets with long-cache rules for Apache and LiteSpeed, preloaded self-hosted fonts, WebP companions served through `<picture>`, code-split slider. |
| Security | XML-RPC off, usernames hidden from author URLs, sitemap, REST and feeds, and not confirmed by the login and password reset forms ([limits](docs/WORKFLOW.md#username-privacy)), file editor off, no unfiltered HTML for non-admins. Optional: login rate limit, and forced 2FA when the Two-Factor plugin is active. |
| SEO | Description, Open Graph, canonical and JSON-LD output. It steps aside when an SEO plugin such as Yoast is active. |
| Analytics | Optional GTM or GA4 with Consent Mode v2 set to "denied" by default. The consent banner itself is not included. |
| Forms | AJAX contact handler with nonce, honeypot, rate limit and optional reCAPTCHA v3, plus a spam filter for Contact Form 7. The form markup is up to each project. |
| Languages | Polylang support, an optional `/en/`-style URL router and an optional translation helper (Claude or DeepL, with your own API key). |
| Operations | Token-gated maintenance endpoints and a stage-to-local database sync script in [`tools/ops`](tools/ops/README.md). Nothing there is active until you install it. |

### Commands

| Command | Purpose |
|---|---|
| `npm run dev` | Rebuild on change |
| `npm run build` | Production build |
| `npm run check:all` | Template guardrail, linters, PHPStan, PHP tests and build (run `composer install` first) |
| `npm run test:e2e` | Playwright smoke test against wp-env |
| `npm run fonts` | Download the self-hosted font files again |

The smoke test runs without ACF Pro, so it covers the page shell and assets but not the ACF blocks.

### Behind Cloudflare or another proxy

Set `WPS_TRUSTED_PROXIES` in `wp-config.php`. Without it, all visitors share one rate limit on the
contact form and login. See [Behind a proxy or CDN](docs/WORKFLOW.md#behind-a-proxy-or-cdn).

### Structure

```
blocks/<slug>/     block.json, template.php, style.scss, optional view.js
inc/               PHP modules, loaded one by one from functions.php
inc/acf-json/      ACF field groups (source of truth)
src/               main.js and shared SCSS; design tokens are in src/scss/main.scss
bin/               block generator, font download, template guardrail
tools/ops/         optional maintenance endpoints and database sync
.github/workflows/ pr-checks.yml is active; *.example files are inactive deploy templates
```

### Starting a project from it

1. Edit the header in `style.css` and the design tokens in `src/scss/main.scss`.
2. Optionally replace the `wp-starter` text domain and the `wps_` / `WPS_` prefix.
3. Set the languages in `inc/i18n.php` and the fonts in `inc/fonts.php` and `bin/vendor-fonts.sh`.
4. Delete the blocks, modules and demo templates you don't need.
5. If you use Contact Form 7, add your own spam terms privately with `WPS_ANTISPAM_KEYWORDS` in
   `wp-config.php`; the built-in list is short. See `inc/cf7-antispam.php`.

More detail: [building blocks](docs/BLOCKS.md), [workflow and deployment](docs/WORKFLOW.md),
[end-to-end tests](docs/e2e-wp-env.md), [changelog](CHANGELOG.md).

## License

[GPL-2.0-or-later](LICENSE). The bundled fonts, Inter and Montserrat, use the SIL Open Font License,
and Swiper is MIT licensed. See [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).
