#!/usr/bin/env bash
# =============================================================================
# db.sh — Local <-> stage database sync CLI (project-neutral)
# -----------------------------------------------------------------------------
# Subcommands:
#   ./db.sh import          Load $SNAPSHOT into the local DB (raw, no URL rewrite).
#   ./db.sh export          Dump local DB -> $SNAPSHOT for committing/pushing to
#                           stage. NO URL replace here (serialization-safe rewrite
#                           happens on the stage side during import). Optionally
#                           excludes one post_type (see EXCLUDE_POST_TYPE).
#   ./db.sh pull            Sync the STAGE DB down to local: calls the paired
#                           wps-db-export.php mu-plugin on $STAGE_URL, imports the
#                           streamed SQL into local, then runs the serialization-
#                           aware search-replace (STAGE_URL -> LOCAL_URL).
#   ./db.sh search-replace  Run only the serialization-aware URL rewrite on the
#                           current local DB (STAGE_URL -> LOCAL_URL). No network,
#                           no import — handy after a manual import.
#
# -----------------------------------------------------------------------------
# Configuration (nothing project-specific is baked in). Resolved, in order:
#   1. $DB_OPS_CONFIG            — explicit path to a sourced config file, OR
#   2. <script dir>/db.config.sh — auto-sourced if present, OR
#   3. plain environment variables already exported in your shell.
#   See db.config.example.sh for the documented template.
#
# Required for `pull` / `search-replace`:
#   STAGE_URL          Remote site to pull from, e.g. https://stage.example.com
#   LOCAL_URL          Local dev URL, e.g. https://wp-starter.local
#
# Required for `pull` (the secret):
#   STARTER_OPS_TOKEN  Shared ops-toolkit token. Must equal the STARTER_OPS_TOKEN
#                      constant defined in wp-config.php ON STAGE (read by the
#                      wps-db-export.php mu-plugin via wps_ops_gate()). Sent as
#                      the `X-WPS-Ops-Token` request header. If unset in the env
#                      and config, db.sh sources it from $HOME/.wps-secrets
#                      (a shell file: `export STARTER_OPS_TOKEN=...`).
#
# Optional:
#   STAGE_EXPORT_QUERY Endpoint query var (default: wps-db-export).
#   DB_NAME/DB_USER/DB_PASS/DB_HOST/DB_SOCKET
#                      Local DB credentials. Auto-discovered from wp-config.php
#                      when unset (incl. the "localhost:/path/to/sock" socket
#                      form Local-by-Flywheel uses). Env/config overrides win.
#   TABLE_PREFIX       Local table prefix (auto-discovered, default wp_).
#   SNAPSHOT           Path to the import/export snapshot (default: ./snapshot.sql).
#   EXCLUDE_POST_TYPE  A post_type to drop from `export` snapshots (default: none).
#
# Works on macOS and Windows (Git Bash / WSL): mysql/mysqldump are located from
# Local-by-Flywheel's bundled lightning-services, falling back to $PATH.
# =============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# --- Load config -------------------------------------------------------------
# Explicit path wins; otherwise auto-source the sibling db.config.sh if present.
if [ -n "${DB_OPS_CONFIG:-}" ] && [ -f "$DB_OPS_CONFIG" ]; then
  # shellcheck disable=SC1090
  . "$DB_OPS_CONFIG"
elif [ -f "$SCRIPT_DIR/db.config.sh" ]; then
  # shellcheck disable=SC1091
  . "$SCRIPT_DIR/db.config.sh"
fi

# --- Locate the WordPress root (where wp-config.php lives) -------------------
# Walk up from the script dir so this works regardless of how deep tools/ops/
# sits inside the theme. Falls back to a fixed climb if nothing is found.
find_wp_root() {
  local dir="$SCRIPT_DIR"
  local i=0
  while [ "$i" -lt 12 ]; do
    if [ -f "$dir/wp-config.php" ]; then echo "$dir"; return 0; fi
    dir="$(cd "$dir/.." && pwd)"
    i=$((i + 1))
  done
  return 1
}
WP_ROOT="$(find_wp_root || true)"
WP_CONFIG=""
[ -n "$WP_ROOT" ] && WP_CONFIG="$WP_ROOT/wp-config.php"

# --- Read a define('NAME', '...') value out of wp-config.php -----------------
# Uses POSIX [[:space:]] (NOT \s) so the regex works under macOS BSD sed too.
wp_config_const() {
  local name="$1"
  [ -n "$WP_CONFIG" ] && [ -f "$WP_CONFIG" ] || return 0
  # `|| true` keeps a no-match grep (rc 1, with pipefail) from tripping set -e
  # when this runs inside a $(...) assignment to an unset var.
  grep -E "define\([[:space:]]*['\"]${name}['\"]" "$WP_CONFIG" 2>/dev/null \
    | sed -E "s/.*define\([[:space:]]*['\"]${name}['\"][[:space:]]*,[[:space:]]*['\"]([^'\"]*)['\"].*/\1/" \
    | head -1 || true
}

# --- Resolve DB credentials (env/config override, else wp-config.php) --------
DB_NAME="${DB_NAME:-$(wp_config_const DB_NAME)}"
DB_USER="${DB_USER:-$(wp_config_const DB_USER)}"
# DB_PASS may legitimately be empty; only auto-discover when truly unset.
if [ -z "${DB_PASS+x}" ]; then
  DB_PASS="$(wp_config_const DB_PASSWORD)"
fi
DB_HOST_RAW="${DB_HOST:-$(wp_config_const DB_HOST)}"

# Sensible Local-by-Flywheel fallbacks.
DB_NAME="${DB_NAME:-local}"
DB_USER="${DB_USER:-root}"
: "${DB_PASS:=root}"
DB_HOST_RAW="${DB_HOST_RAW:-localhost}"

# DB_HOST may be "host", "host:port", or "host:/path/to/mysqld.sock".
# Split out an explicit socket (Local stores it after the colon). An explicit
# DB_SOCKET env/config value always wins.
DB_HOST_ONLY="$DB_HOST_RAW"
if [ -z "${DB_SOCKET:-}" ]; then
  DB_SOCKET=""
  case "$DB_HOST_RAW" in
    *:/*)
      DB_HOST_ONLY="${DB_HOST_RAW%%:*}"
      DB_SOCKET="${DB_HOST_RAW#*:}"
      ;;
  esac
fi

SNAPSHOT="${SNAPSHOT:-$SCRIPT_DIR/snapshot.sql}"
PFX="${TABLE_PREFIX:-$(wp_config_const table_prefix)}"
# table_prefix is `$table_prefix = 'wp_';`, not a define() — try that form too.
if [ -z "$PFX" ] && [ -n "$WP_CONFIG" ] && [ -f "$WP_CONFIG" ]; then
  PFX="$(grep -E '\$table_prefix' "$WP_CONFIG" 2>/dev/null \
    | sed -E "s/.*=[[:space:]]*['\"]([^'\"]*)['\"].*/\1/" | head -1 || true)"
fi
PFX="${PFX:-wp_}"

# --- Locate mysql/mysqldump from Local's bundled services --------------------
# Uses `find` because globbing fails on paths with spaces ("Application Support").
find_local_bin() {
  local bin="$1"
  local mac_root="$HOME/Library/Application Support/Local/lightning-services"
  local win_root="$HOME/AppData/Roaming/Local/lightning-services"

  if [ -d "$mac_root" ]; then
    local result
    result=$(find "$mac_root" -type f -name "$bin" -path "*/bin/*" 2>/dev/null | head -1)
    if [ -n "$result" ] && [ -x "$result" ]; then echo "$result"; return 0; fi
  fi
  if [ -d "$win_root" ]; then
    local result
    result=$(find "$win_root" -type f -name "${bin}.exe" -path "*/bin/*" 2>/dev/null | head -1)
    if [ -n "$result" ] && [ -x "$result" ]; then echo "$result"; return 0; fi
  fi
  command -v "$bin" 2>/dev/null && return 0
  return 1
}

# --- Connection arg builders -------------------------------------------------
mysql_conn_args() {
  printf '%s\0' -u "$DB_USER" --password="$DB_PASS"
  if [ -n "$DB_SOCKET" ]; then
    printf '%s\0' -S "$DB_SOCKET"
  else
    printf '%s\0' -h "$DB_HOST_ONLY"
  fi
}

# Run the serialization-aware search-replace helper against the local DB.
run_search_replace() {
  if [ -z "${STAGE_URL:-}" ] || [ -z "${LOCAL_URL:-}" ]; then
    echo "ERROR: STAGE_URL and LOCAL_URL must be set for search-replace."
    echo "  Set them in env or $SCRIPT_DIR/db.config.sh (see db.config.example.sh)."
    exit 1
  fi
  echo "-> Search-replace ${STAGE_URL} -> ${LOCAL_URL}"
  local sr_args=( --from="$STAGE_URL" --to="$LOCAL_URL"
                  --user="$DB_USER" --pass="$DB_PASS" --db="$DB_NAME" )
  if [ -n "$DB_SOCKET" ]; then
    sr_args+=( --socket="$DB_SOCKET" )
  else
    sr_args+=( --host="$DB_HOST_ONLY" )
  fi
  php "$SCRIPT_DIR/db-search-replace.php" "${sr_args[@]}"
}

case "${1:-}" in
  import)
    [ -f "$SNAPSHOT" ] || { echo "snapshot not found: $SNAPSHOT"; exit 1; }
    MYSQL=$(find_local_bin mysql) || { echo "mysql not found"; exit 1; }
    echo "Importing $SNAPSHOT -> $DB_NAME ..."
    if [ -n "$DB_SOCKET" ]; then
      "$MYSQL" -S "$DB_SOCKET" -u "$DB_USER" --password="$DB_PASS" "$DB_NAME" < "$SNAPSHOT"
    else
      "$MYSQL" -h "$DB_HOST_ONLY" -u "$DB_USER" --password="$DB_PASS" "$DB_NAME" < "$SNAPSHOT"
    fi
    echo "Done."
    ;;

  export)
    DUMP=$(find_local_bin mysqldump) || { echo "mysqldump not found"; exit 1; }
    echo "Exporting $DB_NAME -> $SNAPSHOT (raw, no URL replace) ..."
    # IMPORTANT: do NOT sed-replace URLs here. WordPress stores serialized arrays
    # as s:LENGTH:"VALUE"; — naive string replace corrupts the LENGTH prefix.
    # URL replacement happens server-side (on stage during import) or via the
    # `search-replace` subcommand, both using serialization-aware logic.
    #
    # EXCLUDE_POST_TYPE (optional): a post_type whose rows + postmeta are dropped
    # from the snapshot. Use it for form-submission-style CPTs whose generated
    # files live under uploads/ and would 404 on stage. Empty = export everything.
    CONN=( -u "$DB_USER" --password="$DB_PASS" )
    if [ -n "$DB_SOCKET" ]; then
      CONN+=( -S "$DB_SOCKET" )
    else
      CONN+=( -h "$DB_HOST_ONLY" )
    fi
    BASE=( --single-transaction --skip-add-locks --skip-lock-tables \
           --default-character-set=utf8mb4 --no-tablespaces )

    if [ -n "${EXCLUDE_POST_TYPE:-}" ]; then
      echo "  excluding post_type='${EXCLUDE_POST_TYPE}' (+ its postmeta)"
      {
        # Pass 1 — every table except posts/postmeta (structure + data + routines).
        "$DUMP" "${CONN[@]}" "${BASE[@]}" --routines --triggers \
          --ignore-table="${DB_NAME}.${PFX}posts" \
          --ignore-table="${DB_NAME}.${PFX}postmeta" \
          "$DB_NAME"
        # Pass 2 — posts, minus the excluded post_type.
        "$DUMP" "${CONN[@]}" "${BASE[@]}" \
          --where="post_type <> '${EXCLUDE_POST_TYPE}'" \
          "$DB_NAME" "${PFX}posts"
        # Pass 3 — postmeta, minus rows owned by the excluded post_type.
        "$DUMP" "${CONN[@]}" "${BASE[@]}" \
          --where="post_id NOT IN (SELECT ID FROM ${PFX}posts WHERE post_type='${EXCLUDE_POST_TYPE}')" \
          "$DB_NAME" "${PFX}postmeta"
      } 2>/dev/null > "$SNAPSHOT"
    else
      "$DUMP" "${CONN[@]}" "${BASE[@]}" --routines --triggers "$DB_NAME" \
        2>/dev/null > "$SNAPSHOT"
    fi
    echo "Done. $(wc -l < "$SNAPSHOT") lines, $(du -h "$SNAPSHOT" | cut -f1)"
    echo "Next: commit the snapshot and push it to stage per your deploy flow."
    ;;

  pull)
    # Stage -> local DB sync. Calls the wps-db-export mu-plugin on STAGE_URL,
    # streams the SQL dump down, imports it into the local DB, then runs the
    # serialization-aware URL search-replace (STAGE_URL -> LOCAL_URL).
    #
    # Secret: STARTER_OPS_TOKEN — from env/config, or from $HOME/.wps-secrets
    # (a shell file: `export STARTER_OPS_TOKEN=...`). Must match the constant of
    # the same name defined in wp-config.php on stage. Sent as X-WPS-Ops-Token.
    if [ -z "${STAGE_URL:-}" ] || [ -z "${LOCAL_URL:-}" ]; then
      echo "ERROR: STAGE_URL and LOCAL_URL must be set."
      echo "  Set them in env or $SCRIPT_DIR/db.config.sh (see db.config.example.sh)."
      exit 1
    fi
    if [ -z "${STARTER_OPS_TOKEN:-}" ] && [ -f "$HOME/.wps-secrets" ]; then
      # shellcheck disable=SC1090
      . "$HOME/.wps-secrets"
    fi
    if [ -z "${STARTER_OPS_TOKEN:-}" ]; then
      echo "ERROR: STARTER_OPS_TOKEN not set."
      echo "  Either:  export STARTER_OPS_TOKEN=<token>"
      echo "  Or add to $HOME/.wps-secrets:  export STARTER_OPS_TOKEN=<token>"
      exit 1
    fi

    EXPORT_QUERY="${STAGE_EXPORT_QUERY:-wps-db-export}"

    # Lock so two terminals / two devs can't race-import simultaneously. A
    # half-applied import would leave the local DB in an inconsistent state.
    # Stale locks (>10 min, PID gone) get cleaned up automatically.
    LOCK="$SCRIPT_DIR/.pull.lock"
    if [ -f "$LOCK" ]; then
      OLD_PID=$(/usr/bin/awk 'NR==1{print $1}' "$LOCK" 2>/dev/null || echo "")
      OLD_TS=$(/usr/bin/awk 'NR==1{print $2}' "$LOCK" 2>/dev/null || echo "0")
      NOW=$(/bin/date +%s)
      AGE=$(( NOW - ${OLD_TS:-0} ))
      if [ -n "$OLD_PID" ] && /bin/kill -0 "$OLD_PID" 2>/dev/null && [ "$AGE" -lt 600 ]; then
        echo "ERROR: another pull is in progress (pid=$OLD_PID, age=${AGE}s)."
        echo "  If you're sure it's stuck:  rm $LOCK"
        exit 1
      fi
      echo "-> stale lock (pid=${OLD_PID:-?}, age=${AGE}s); reclaiming"
      /bin/rm -f "$LOCK"
    fi
    echo "$$ $(/bin/date +%s)" > "$LOCK"
    trap '/bin/rm -f "$LOCK"' EXIT INT TERM HUP

    MYSQL=$(find_local_bin mysql) || { echo "mysql not found"; exit 1; }
    DUMP=$(find_local_bin mysqldump) || { echo "mysqldump not found"; exit 1; }

    SQL_FILE="$SCRIPT_DIR/snapshot-pull.sql"
    BACKUP="$SCRIPT_DIR/.local-backup-$(date +%Y%m%d-%H%M%S).sql"

    echo "-> Backing up current local DB to ${BACKUP##*/} (kept on rollback need)"
    if [ -n "$DB_SOCKET" ]; then
      "$DUMP" -S "$DB_SOCKET" -u "$DB_USER" --password="$DB_PASS" \
        --single-transaction --skip-add-locks --skip-lock-tables \
        --no-tablespaces --default-character-set=utf8mb4 \
        "$DB_NAME" 2>/dev/null > "$BACKUP"
    else
      "$DUMP" -h "$DB_HOST_ONLY" -u "$DB_USER" --password="$DB_PASS" \
        --single-transaction --skip-add-locks --skip-lock-tables \
        --no-tablespaces --default-character-set=utf8mb4 \
        "$DB_NAME" 2>/dev/null > "$BACKUP"
    fi

    echo "-> Pulling stage DB from ${STAGE_URL}"
    # Endpoint streams plain SQL (HTTPS handles transport compression).
    HTTP_STATUS=$(curl --fail-with-body -sS \
      -H "X-WPS-Ops-Token: ${STARTER_OPS_TOKEN}" \
      --compressed \
      -w "%{http_code}" \
      -o "$SQL_FILE" \
      "${STAGE_URL}/?${EXPORT_QUERY}=1" || true)

    if [ ! -s "$SQL_FILE" ] || [ "${HTTP_STATUS:-000}" != "200" ]; then
      echo "ERROR: export request failed (HTTP ${HTTP_STATUS:-—}). Response body:"
      head -c 2000 "$SQL_FILE" || true
      echo ""
      rm -f "$SQL_FILE"
      echo "(local DB untouched; backup kept at ${BACKUP##*/})"
      exit 2
    fi

    # Sanity check: response should look like a SQL dump, not an HTML error.
    if ! head -1 "$SQL_FILE" | grep -q '^--'; then
      echo "ERROR: response doesn't look like SQL. First line:"
      head -1 "$SQL_FILE"
      rm -f "$SQL_FILE"
      echo "(local DB untouched; backup kept at ${BACKUP##*/})"
      exit 2
    fi

    echo "-> Importing into local '${DB_NAME}'"
    if [ -n "$DB_SOCKET" ]; then
      "$MYSQL" -S "$DB_SOCKET" -u "$DB_USER" --password="$DB_PASS" "$DB_NAME" < "$SQL_FILE"
    else
      "$MYSQL" -h "$DB_HOST_ONLY" -u "$DB_USER" --password="$DB_PASS" "$DB_NAME" < "$SQL_FILE"
    fi

    run_search_replace

    rm -f "$SQL_FILE"
    echo ""
    echo "Done. Stage DB -> local. Backup at ${BACKUP##*/}."
    echo "Log in to local wp-admin with STAGE credentials (user table was replaced)."
    ;;

  search-replace)
    # Serialization-aware URL rewrite only — no network, no import. Run this
    # after a manual import, or to re-apply STAGE_URL -> LOCAL_URL.
    run_search_replace
    ;;

  *)
    echo "Usage: $0 import | $0 export | $0 pull | $0 search-replace"
    echo "  import         — load snapshot into local"
    echo "  export         — dump local -> snapshot (for push to stage)"
    echo "  pull           — sync stage DB to local (imports + search-replaces URLs)"
    echo "  search-replace — serialization-aware STAGE_URL -> LOCAL_URL on local DB"
    exit 1
    ;;
esac
