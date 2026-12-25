# wp-starter ops toolkit

A set of **token-gated WordPress mu-plugins** plus a **local ↔ stage DB-sync CLI**. The mu-plugins expose narrow, single-purpose operational endpoints (DB export/import, autoload audit, thumbnail regeneration, orphan cleanup, QA seeding) that you trigger over HTTP on **stage**, plus a theme-neutral maintenance splash.

---

## 1. What this is & the security model

Every ops endpoint is **token-gated and fails closed**:

- The secret lives in a single constant, `STARTER_OPS_TOKEN`, defined in `wp-config.php` **ON STAGE ONLY**.
- **Undefined on prod and local → the endpoints are invisible.** With no token configured, `wps_ops_gate()` returns `false` and each endpoint simply `return`s as if it doesn't exist. There is no "allow" fall-through.
- Callers authenticate by sending the secret in the **`X-WPS-Ops-Token`** request header.
- A present-but-wrong token is rejected with a constant-time `hash_equals()` compare and a `403 forbidden` (the request `exit`s).

The contract is defined once in `mu-plugins/_ops-auth.php`:

```php
if (!wps_ops_gate()) return;   // unconfigured → invisible; bad/missing token → 403 + exit
```

The leading underscore in `_ops-auth.php` sorts it ahead of every other mu-plugin, so `wps_ops_gate()` is defined before any endpoint's hook fires.

**The maintenance splash is the one exception — it is NOT token-gated.** It's a front-end gate toggled via the `wps_maintenance` option / `wps_maintenance_active` filter (see §3).

---

## 2. Install

These files are **NOT auto-loaded from the theme.** Living under `tools/ops/` keeps them in source control without activating them. To turn the toolkit on:

1. **Copy or symlink the mu-plugins into `wp-content/mu-plugins/`:**

   ```bash
   # from the WordPress root
   cp wp-content/themes/wp-starter/tools/ops/mu-plugins/*.php wp-content/mu-plugins/
   # …or symlink so repo edits track live:
   ln -s ../themes/wp-starter/tools/ops/mu-plugins/*.php wp-content/mu-plugins/
   ```

   `_ops-auth.php` **must be present** — it loads first (leading underscore) and defines the shared gate every other endpoint depends on.

2. **Define the token in `wp-config.php` ON STAGE:**

   ```php
   define('STARTER_OPS_TOKEN', '<long-random-string>');  // e.g. `openssl rand -hex 32`
   ```

   Leave it **undefined on production and local.** No token = no ops surface.

> The maintenance splash (`wps-maintenance.php`) works with no token at all — copy it in if you want a coming-soon page, skip it otherwise.

---

## 3. Endpoints

All token-gated endpoints expect the header `X-WPS-Ops-Token: <STARTER_OPS_TOKEN>`. Replace `<stage>` with your staging host.

### autoload-audit — `?wps-autoload-audit=1`
Lists the largest `wp_options` rows with `autoload='yes'` (and the total autoload payload WP reads on every request); optional apply mode flips named options to `autoload='no'`.

```bash
# dry-run report (top 20 by size, no DB writes)
curl -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" \
  "https://<stage>/?wps-autoload-audit=1&limit=20"

# apply: flip specific options to autoload=no (comma-separated, no wildcards)
curl -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" \
  "https://<stage>/?wps-autoload-audit=1&apply=1&names=opt1,opt2,opt3"
```

### db-export — `?wps-db-export=1`
Streams this install's tables (own `$wpdb` prefix only) as SQL — the stage → local **pull** source. Tries `mysqldump` first, falls back to a PHP/mysqli dump. Serialized concurrently (a second caller mid-dump gets `429`).

```bash
curl -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" \
  -o snapshot.sql "https://<stage>/?wps-db-export=1"
```

### db-import — `?wps-db-import=1`
Imports `wp-content/uploads/wps-import/snapshot.sql` into the live DB, then runs a **serialization-aware URL search-replace** (local → stage). File-locked against concurrent imports; deletes the snapshot afterward. **Destructive — overwrites live data.**

```bash
# snapshot.sql must already be on stage at uploads/wps-import/snapshot.sql
curl -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" \
  "https://<stage>/?wps-db-import=1"
```

A companion **status** endpoint, `?wps-db-status=1`, is **auth-free and read-only** — it returns JSON with the last-applied snapshot's sha1, byte count and post-type counts for post-deploy CI verification (the sha1 is non-secret since the snapshot is already in the repo).

### regenerate-thumbs — `?wps-regenerate-thumbs=1`
Re-runs WP image-subsize generation for every JPEG/PNG attachment and triggers the theme's `wps_webp_convert_set()` to produce `.webp` companions. Browser-triggered equivalent of `wp media regenerate` for FTP-only hosts. Batched, lock-protected, safe to re-run.

```bash
curl -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" \
  "https://<stage>/?wps-regenerate-thumbs=1&batch=200&offset=0"
# follow the "Next batch" URL it prints until done
```

### cleanup-orphans — `?wps-cleanup-orphans=1`
Finds image attachments whose `_wp_attached_file` points at a file missing on disk. **Dry-run by default**; `apply=1` deletes orphan rows + meta via direct `$wpdb` (skips attachments with a parent or still referenced as a featured image). **Destructive in apply mode.**

```bash
# dry-run — lists candidates, deletes nothing
curl -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" \
  "https://<stage>/?wps-cleanup-orphans=1&batch=200"

# apply — deletes orphans; re-run the same URL until "Orphans found" reports 0
curl -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" \
  "https://<stage>/?wps-cleanup-orphans=1&apply=1&batch=200"
```

### seed — `?wps-seed=<action>`
On-demand QA seeder dispatch, actions `run` | `clean` | `reseed` | `verify`, responding as JSON. **Ships as a SKELETON** — the dispatch/auth/JSON contract is wired up, but each handler is a stub for a project to fill in with its own seeder calls (typically delegating into the theme's `inc/`).

```bash
curl -fsS -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" "https://<stage>/?wps-seed=reseed"
curl -fsS -H "X-WPS-Ops-Token: $STARTER_OPS_TOKEN" "https://<stage>/?wps-seed=verify"
```

### maintenance splash (NOT token-gated)
Theme-neutral coming-soon page that intercepts `template_redirect` at priority 9 and serves a self-contained `503`. It is **not** an ops endpoint — it does **not** use `wps_ops_gate()`. It's off by default (fails closed) and toggled via an option/filter:

```php
update_option('wps_maintenance', true);                 // turn the splash on
update_option('wps_maintenance_bypass_code', 'secret'); // optional hand-out code
```

- Activation gate: `apply_filters('wps_maintenance_active', (bool) get_option('wps_maintenance', false))`
- Bypass: logged-in managers (`manage_options` / `edit_theme_options` / `update_plugins`) pass automatically; others can use `?bypass=<code>` (sets a 30-day cookie) or the `wps_maintenance_bypass` cookie.
- Local design preview regardless of the toggle (non-production only): `?wps-maintenance-preview=1`
- REST and WP-Cron are never gated; splash text is read from ACF options with hardcoded fallbacks.

---

## 4. DB-sync CLI — `db.sh`

A project-neutral bash CLI for local ↔ stage DB sync. Run it from `tools/ops/`. It auto-discovers local DB credentials and `mysql`/`mysqldump` from Local-by-Flywheel (macOS + Git Bash/WSL), and reads serialization-aware logic from `db-search-replace.php`.

### Subcommands

```bash
./db.sh import          # load $SNAPSHOT into the local DB (raw, no URL rewrite)
./db.sh export          # dump local DB → $SNAPSHOT (raw, no URL replace) to push to stage
./db.sh pull            # stage → local: call wps-db-export on $STAGE_URL, import, then
                        #   serialization-aware search-replace STAGE_URL → LOCAL_URL
./db.sh search-replace  # run only the STAGE_URL → LOCAL_URL rewrite on the local DB
```

**`pull`** backs up the current local DB first (`.local-backup-<ts>.sql`, kept for rollback), is lock-protected (`.pull.lock`), verifies the response is a `200` SQL dump before importing, and replaces your local user table — log into local wp-admin with **stage** credentials afterward.

### Configuration & secrets

Config is resolved in order: `$DB_OPS_CONFIG` (explicit path) → `db.config.sh` next to `db.sh` → plain exported env vars. Copy the template:

```bash
cp db.config.example.sh db.config.sh   # db.config.sh is git-ignored
```

| Var | Required for | Notes |
| --- | --- | --- |
| `STAGE_URL` | `pull`, `search-replace` | Remote site, no trailing slash |
| `LOCAL_URL` | `pull`, `search-replace` | Local dev URL, no trailing slash |
| `STARTER_OPS_TOKEN` | `pull` | Must equal the stage `wp-config.php` constant; sent as `X-WPS-Ops-Token` |
| `STAGE_EXPORT_QUERY` | optional | Endpoint query var (default `wps-db-export`) |
| `DB_NAME`/`DB_USER`/`DB_PASS`/`DB_HOST`/`DB_SOCKET` | optional | Auto-discovered from `wp-config.php` |
| `TABLE_PREFIX` | optional | Auto-discovered (default `wp_`) |
| `SNAPSHOT` | optional | Import/export path (default `./snapshot.sql`) |
| `EXCLUDE_POST_TYPE` | optional | A post_type dropped from `export` snapshots (+ its postmeta) |

**Keep the token out of `db.config.sh`.** The recommended place is a git-ignored `$HOME/.wps-secrets` (`export STARTER_OPS_TOKEN=...`), which `db.sh` sources automatically when the var is otherwise unset.

`db-search-replace.php` can also be run standalone:

```bash
php db-search-replace.php --from=https://stage.example --to=https://local.test \
  [--host=HOST] [--socket=PATH] [--user=USER] [--pass=PASS] [--db=NAME]
```

---

## 5. SAFETY

- **NEVER define `STARTER_OPS_TOKEN` on production.** A token on prod exposes the entire destructive ops surface. The intended posture is: token on stage only; undefined everywhere else.
- **`db-import`, `cleanup-orphans` (apply mode) and `db.sh pull`/`import` are destructive** — they overwrite or delete live data. `pull` backs up local first; the HTTP `db-import` overwrites the target DB with no automatic backup.
- Treat the token like a password: long and random, rotated if leaked, never committed (keep it out of `db.config.sh`; use `$HOME/.wps-secrets`).
- **`.htaccess` should deny direct web access to `.sql` snapshots** (e.g. `uploads/wps-import/snapshot.sql`, `tools/ops/snapshot*.sql`, `.local-backup-*.sql`) so a stray snapshot can't be downloaded. The mu-plugins keep export locks in the system temp dir and delete snapshots after import, but committed/leftover `.sql` files must not be web-servable.
