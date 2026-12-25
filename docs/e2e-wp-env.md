# E2E smoke test (wp-env + Playwright)

The `e2e` job in `.github/workflows/pr-checks.yml` boots a real, throwaway
WordPress with [`@wordpress/env`](https://www.npmjs.com/package/@wordpress/env)
(Docker), mounts this theme, and runs the Playwright smoke in `tests/`. It catches
the class of regression that lint + PHPStan + `vite build` cannot: a change that
compiles and type-checks but **breaks the rendered page** (a fatal → HTTP 500, a
missing `<title>`, or a JavaScript console error from `src/main.js`).

`tests/security.spec.js` also checks that author URLs, the sitemap, REST and feeds don't
reveal a username, that login and password reset answer the same for real and made-up
accounts, that an administrator can still use the editor, and that a faked
`X-Forwarded-For` header doesn't get around the contact form limit. It runs only
against wp-env (`http://localhost:8888`) and is skipped for any other `TEST_URL`.

wp-env also loads `tests/mu-plugins/test-helpers.php`. It catches outgoing email, so the
tests can check the reset email; open `/?test-mail` to see the last one. Never install it
on a real site.

## Why no ACF in the environment

The theme is **ACF-resilient** — `wps_field()` guards `function_exists('get_field')`
and returns the field default, `inc/acf-options.php` / `inc/acf.php` guard their
ACF-Pro-only calls, and `header.php` guards `get_field`. So the homepage renders
without any ACF plugin installed, and the smoke test is a valid render-regression
guard with **no ACF Pro license or secret required**.

ACF Pro is a paid, non-redistributable dependency, so it is intentionally absent
from CI. The custom `acf/*` blocks therefore do not render in this environment
(they need ACF Pro's block runtime), but a fresh install's homepage doesn't use
them — the smoke still exercises `header.php`, `footer.php`, the main template,
asset enqueueing, and `main.js`.

To add **block-level** E2E coverage later, provide ACF Pro via a CI secret and a
`plugins` entry in `.wp-env.json` (e.g. a pre-downloaded zip restored from a
secret), then seed a page using the blocks before running Playwright.

## Run it locally

Requires Docker running.

```bash
npm run env:start                       # boots WordPress at http://localhost:8888 (admin / password)
npx wp-env run cli wp theme activate "$(basename "$PWD")"  # the theme is mounted under its folder name
TEST_URL=http://localhost:8888 npm test # or: npm run test:e2e
npm run env:stop                        # tear down
```

`playwright.config.js` reads `TEST_URL` (default `http://localhost:10003`, the
Local-by-Flywheel port), so the same specs run against Local, wp-env, or a
deployed URL just by changing `TEST_URL`.

## Config

`.wp-env.json` pins PHP 8.2 (matching the static/PHPStan job), enables `WP_DEBUG`
with display **off** (so PHP notices land in the log, not the rendered HTML — a
fatal still surfaces as a 500 the smoke catches), and mounts the theme via
`"themes": ["."]`.

The daily prod smoke (`smoke-test.yml.example`) remains a separate, complementary
check that runs the same specs against the live site.
