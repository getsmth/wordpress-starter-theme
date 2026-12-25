# Workflow & Local Development

A guide to working with the theme: how to run it locally, build
assets, pass the CI gates, operate a stage, deploy, and cut a release. It is a
**template** — replace every `REPLACE-ME` / `<placeholder>` with your project's
real values and delete the sections you don't use.

| | |
|---|---|
| Theme folder | your choice; the examples use `wp-starter` |
| Text domain | `wp-starter` |
| Identifier prefix | `wps_` |
| Node | `^20.19` or `>=22.12` (CI runs 22) |
| PHP | `>=8.1` (CI lints on 8.2) |
| Branch model | `main` → staging; release tag/branch → production |

---

## 1. Local setup

Use whichever local stack fits the machine. The theme is environment-neutral; it
only needs WordPress + ACF Pro and a built `assets/dist/`.

### Option A — Local

1. Create a site in the **Local** app (any PHP 8.1+ / MySQL preset).
2. Clone `https://github.com/getsmth/wordpress-starter-theme.git` into
   `app/public/wp-content/themes/wp-starter/`.
3. Install deps and start the asset watcher from the theme directory:

   ```bash
   npm install
   composer install
   npm run dev      # watch + rebuild on change
   ```

4. Activate the theme and install ACF Pro (paid plugin — install manually via
   wp-admin or your licence channel). Other plugins are project-dependent.

Local URL is whatever the Local app assigns, e.g. `https://<project>.local`.

### Option B — wp-env (clean / second machine / CI parity)

`@wordpress/env` gives a disposable Docker-backed WordPress. The repo ships a
`.wp-env.json` that mounts this theme. From the theme directory:

```bash
npm run env:start          # boots WP at http://localhost:8888 (wp-admin: admin / password)
npx wp-env run cli wp ...  # arbitrary WP-CLI
npm run env:stop
```

ACF Pro is not included, so the `acf/*` blocks don't render there until you add
your own licensed copy. See [`e2e-wp-env.md`](e2e-wp-env.md).

### Seeding & DB sync

To pull real content from a stage into local, use the ops DB-sync CLI —
see [`tools/ops/`](../tools/ops/README.md) (`./db.sh pull`). It backs up your
local DB first and rewrites `STAGE_URL → LOCAL_URL` serialization-aware.

---

## 2. Build pipeline (Vite)

```bash
npm run dev      # watch build (rebuilds on change)
npm run build    # production build → assets/dist/ (hashed) + manifest
```

- Built, content-hashed bundles land in **`assets/dist/`**, with a manifest at
  `assets/dist/.vite/manifest.json` that maps source entries to hashed files.
- `inc/enqueue.php` resolves the URLs through `wps_vite_entry()`; never hardcode
  a path under `assets/dist/`.
- Sources live in `src/` and in `blocks/<slug>/style.scss` / `view.js`.
- `assets/dist/` is gitignored. Build before serving the theme locally; the
  deploy examples build it in CI, so the server never needs Node.

---

## 3. Linting & static-analysis gates

These are the **PR gates** (`.github/workflows/pr-checks.yml`, on every PR to
`main`). All of them must pass; none are softened with `|| true`.

| Gate | Command | What it checks |
|---|---|---|
| Stylelint | `npm run lint:css` | SCSS in `src/` and `blocks/` (`stylelint-config-standard-scss`) |
| ESLint | `npm run lint:js` | JS sources (flat config, `eslint.config.js`) |
| ACF-first guardrail | `npm run lint:acf-first` | Fails on hardcoded image/bg URLs that should go through theme helpers |
| Deploy-manifest | `php -l inc/deploy-manifest.php` + run + `jq` schema assert | Manifest generator parses, runs, and emits the expected JSON shape |
| PHPStan | `composer phpstan` | PHP static analysis (`phpstan/phpstan` + `phpstan-wordpress`, ACF Pro stubs) |
| Build | `npm run build` | Production build succeeds (exits non-zero on error) |
| PHP syntax | `php -l` on every file | Parses on PHP 8.1, 8.2, 8.3 and 8.4 |
| Client IP tests | `npm run test:php` | Trusted-proxy handling and the per-IP rate limit, on PHP 8.1 to 8.4 |
| E2E smoke | `npm run test:e2e` | Homepage loads in a real WordPress (wp-env) without console errors; usernames stay private, login and password reset don't confirm accounts, the editor still works and the rate limit holds |

Run the whole local pre-flight before pushing:

```bash
npm run check:all   # acf-first → eslint → stylelint → phpstan → client IP tests → build
```

PHPStan baseline lives in `phpstan-baseline.neon`; regenerate it deliberately
with `composer phpstan:baseline` (don't paper over new findings).

---

## 4. Ops toolkit (`tools/ops/`)

Token-gated WordPress mu-plugins (DB export/import, autoload audit, thumbnail +
WebP regen, orphan cleanup, QA seeder skeleton) plus a maintenance splash and a
local ↔ stage DB-sync CLI. Not auto-loaded — copied/symlinked into
`wp-content/mu-plugins/` when you want them.

Full reference: **[`tools/ops/README.md`](../tools/ops/README.md)**.

Security model in one line: every ops endpoint is gated by a single
`STARTER_OPS_TOKEN` constant defined **on stage only** (undefined on prod/local ⇒
the endpoints are invisible and fail closed), authenticated via the
`X-WPS-Ops-Token` header with a constant-time compare.

---

## 5. Deploy flow (SSH / rsync)

The recommended deploy is **GitHub Actions over SSH + rsync**. Only the theme directory is rsynced; build runs in CI so the
server needs no Node. Workflow templates live in `.github/workflows/` as
`*.example` files, which GitHub ignores — rename to `*.yml` and fill in the
placeholders to activate.

### Two-environment standard

The canonical pipeline is the reusable workflow
`deploy-reusable.yml.example` (`workflow_call`), driven by per-env caller
workflows:

- **`main` → staging** — `deploy-staging.yml.example` calls the reusable pipeline
  on every push to `main`. Gated by the repo variable `STAGING_DEPLOY_ENABLED`
  (lint-only until set to `true`).
- **release tag/branch → production** — a `deploy-prod.yml` caller (same
  reusable pipeline, `environment: production`), gated by `PROD_DEPLOY_ENABLED`.

`lint` always runs; `build → deploy → smoke` run only when the caller passes
`enabled: 'true'`.

### Pipeline stages (per deploy)

1. **Lint** — CSS · JS · ACF-first · PHPStan (same gates as §3).
2. **Build** — `npm run build` (Vite) → `assets/dist/` + `manifest.json`.
3. **Marker + manifest** — writes `deploy-version.json` (SHA / branch / env /
   run id) and a hashed `deploy-manifest.json` via `php inc/deploy-manifest.php`.
4. **SSH setup** — `.github/actions/deploy-ssh` composite action (rename
   `action.yml.example` to `action.yml`): installs the
   deploy key, **pins the host key** (no run-time `ssh-keyscan`), and probes the
   connection with backoff. Downstream steps target the `deploy` ssh alias.
5. **Rsync** — `rsync -azc --delete` of the theme to
   `<REMOTE_WP_PATH>/wp-content/themes/<theme-slug>/`, excluding source/dev files
   (`node_modules/`, `vendor/`, `src/`, `build/`, `tests/`, `docs/`, `tools/`,
   configs, `*.map`, audit/handoff docs).
6. **Cache purge (best-effort)** — over SSH: `wp cache flush`,
   `wp litespeed-purge all` (skipped silently if WP-CLI is absent).
7. **Smoke** — fetches `deploy-version.json` and asserts its `sha` equals the
   pushed SHA; greps the homepage for the built `assets/dist` bundle; optionally
   hits `?wps-deploy-status=1` (drift endpoint) when the status token is set.

### One-time repo setup

**Secrets** (Settings → Secrets and variables → Actions → Secrets):

| Secret | Purpose |
|---|---|
| `SSH_PRIVATE_KEY` | Deploy key (private half); public half in the server user's `~/.ssh/authorized_keys` |
| `SSH_HOST` | Server hostname or **raw IP** (use the IP if the domain is proxied, e.g. Cloudflare) |
| `SSH_USER` | SSH user that owns the WordPress files |
| `SSH_PORT` | Optional, defaults to `22` |
| `SSH_HOST_KEY` | Pinned `known_hosts` line, captured once with `ssh-keyscan -p <port> <host>` (e.g. `ssh-ed25519 AAAAC3Nz...`) |
| `WPS_DEPLOY_STATUS_TOKEN` | Optional; matches the `WPS_DEPLOY_STATUS_TOKEN` constant in `wp-config.php` to enable the smoke drift check |

**Variables** (… → Variables), per-env gates (default off):

```text
STAGING_DEPLOY_ENABLED = true
PROD_DEPLOY_ENABLED    = true
```

**Per-caller edits:** `remote_wp_path` (WordPress root on the server — the dir
holding `wp-content/`), `stage_url` (public URL of the target), and `theme_slug`
if you renamed the theme.

> **Single-host shortcut:** `deploy-ssh.yml.example` is a standalone (non-reusable)
> SSH/rsync workflow for a one-environment project. Use the reusable pipeline for
> anything with both a staging and a production target. Keep only one active.
>
> **Daily prod smoke:** `smoke-test.yml.example` runs Playwright against prod on a
> cron schedule and opens a GitHub issue on failure. Set `TEST_URL`.

### Optional: drift-check endpoint

If `inc/deploy-info.php` is loaded and `WPS_DEPLOY_STATUS_TOKEN` is defined on the
server, `GET /?wps-deploy-status=1&token=<token>` returns JSON comparing live
files to the just-built manifest. The smoke job uses it; omit the token and the
drift check is skipped (the marker check still runs).

### Behind a proxy or CDN

The contact form and the optional login limit count attempts per IP address. By default
that is the address of the connection itself (`REMOTE_ADDR`). Headers such as
`X-Forwarded-For` are ignored, because any visitor can send them.

**If the site is behind Cloudflare, another CDN, a load balancer or a reverse proxy, list
its addresses in `wp-config.php`.** Otherwise all visitors appear to come from the proxy
and share one limit: a few messages, or one person's failed logins, block everyone.

```php
define('WPS_TRUSTED_PROXIES', [
    '203.0.113.10',    // one address
    '198.51.100.0/24', // or a range, IPv4 or IPv6
    '2001:db8::/32',
]);
```

- **Cloudflare:** add every range from <https://www.cloudflare.com/ips/>, IPv4 and IPv6,
  and check that page now and then for changes.
- **Several proxies in a row** (for example Cloudflare, then nginx on the same server):
  list all of them, including the local one (`127.0.0.1`, or your Docker network).
- **Other proxies** must append the visitor's address to `X-Forwarded-For`. Most do. In
  nginx: `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;`. Other headers,
  such as `CF-Connecting-IP`, are not read.
- **The web server already restores the visitor's address** (Apache `mod_remoteip`, nginx
  `real_ip`, many managed hosts): leave the constant out, `REMOTE_ADDR` is already right.
  Make sure that setup trusts only your proxy.
- List only proxies you use. Anyone who can connect from a listed address can choose the
  IP the limits see. Invalid entries and `/0` ranges are ignored.

To check it, submit the form from two networks, such as Wi-Fi and mobile data. Reaching the
limit on one must not block the other. The code is in `inc/client-ip.php`; use
`wps_client_ip()` in your own handlers instead of reading headers.

### Username privacy

`inc/user-privacy.php` stops WordPress from showing login names to visitors, or confirming a guess:

| Place | What visitors get |
|---|---|
| `/author/<name>/`, `?author=N` | A redirect to the homepage, the same for real and made-up authors, logged in or not |
| `/wp-sitemap-users-1.xml` | 404; the users sitemap is removed |
| REST `/wp/v2/users`, and authors through `?_embed` | "Authentication required", the same for every ID. Accounts that can edit posts or list users keep access, so the block editor works |
| Feeds, bylines, core author blocks, comments | The display name, or the site name when the display name is the login name |
| Author links, comment classes, oEmbed | No author slug |
| Login form | The same message for an unknown username, an unknown email address and a wrong password |
| Password reset form | "If an account matches, we sent an email…", whether or not the account exists. Real accounts get the email |
| REST with application passwords | The same error for unknown accounts and wrong passwords |

Plugins still get WordPress's original error codes from `wp_signon()`, `wp_login_failed` and
`retrieve_password()`.

**If reset emails don't arrive:** the form no longer says that sending failed, because that would
confirm the account. The theme writes "Password reset email could not be sent" to the PHP error log
instead.

**What it does not cover:**

- **Response times.** A failed login takes longer for an existing account, because WordPress checks
  the password (about 65 ms against 15 ms on a test site), and a reset takes longer while the email
  is sent. Someone who measures this can still tell. The login limit (`WPS_LOGIN_RATE_LIMIT`) slows
  that down; it does not limit password resets.
- **Registration**, when it is turned on. The form has to say that a username or email address is
  taken. It is off by default in WordPress.
- **Accounts that can edit posts** can see other users, because the editor needs them.
- **Plugins** that print user data on their own, such as an SEO plugin's author schema, or that bring
  their own login or account messages, such as a shop or membership plugin. Check the finished site
  after adding one.
- **Names people type themselves**, such as a login name in a post or a display name that is only
  similar to the login. Give each account a display name that differs from its login.
- **Public user IDs.** REST still shows the numeric author ID of a post, but no name for it.

---

## 6. Release & versioning

- **SemVer**, single source of truth in two files that must agree:
  - `package.json` → `"version"`
  - `style.css` → `Version:` header
- **`main` is always deployable to staging.** Cut work on feature branches, open
  a PR into `main`; the PR gates (§3) must be green to merge.
- **Production** ships from a **release tag/branch** (e.g. tag `vX.Y.Z`), not from
  every push to `main`. This keeps staging fast-moving and prod intentional.
- Tag the release after bumping both version fields:

  ```bash
  git tag -a vX.Y.Z -m "vX.Y.Z"
  git push origin vX.Y.Z
  ```

- Record notable changes in `CHANGELOG.md`.

---

## Quick reference

```bash
npm run dev        # watch build
npm run build      # production build → assets/dist/ + manifest
npm run lint:css   # Stylelint
npm run lint:js    # ESLint
composer phpstan   # PHP static analysis
npm test           # Playwright

# pre-push pre-flight
npm run check:all   # acf-first → eslint → stylelint → phpstan → client IP tests → build

# stage → local DB pull (see tools/ops/README.md)
cd tools/ops && ./db.sh pull
```
