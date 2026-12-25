# db.config.example.sh — copy to db.config.sh and fill in per project.
# -----------------------------------------------------------------------------
# This file is *sourced* by db.sh (POSIX `.`), so it must be valid shell.
# db.sh looks for, in order:
#   1. $DB_OPS_CONFIG            (explicit path, if exported)
#   2. <this dir>/db.config.sh   (next to db.sh — the usual place)
#   3. plain environment variables already exported in your shell
#
# db.config.sh is git-ignored on purpose: it holds the stage URL and may hold
# the ops token. NEVER commit a real token. Prefer keeping the token OUT of this
# file and in $HOME/.wps-secrets (see STARTER_OPS_TOKEN below) or your shell env.
#
# Everything here is optional except STAGE_URL + LOCAL_URL (needed for `pull`).
# DB credentials are auto-discovered from wp-config.php when left unset.
# =============================================================================

# --- Remote (stage) -----------------------------------------------------------
# The site `pull` syncs *from*. No trailing slash. Used both as the curl target
# and as the search-replace "from" URL (stage URL → local URL).
# export STAGE_URL="https://stage.example.com"

# Shared ops-toolkit secret. Must equal the STARTER_OPS_TOKEN constant defined
# in wp-config.php ON STAGE (consumed by the wps-db-export.php mu-plugin, gated
# through wps_ops_gate()). db.sh sends it as the `X-WPS-Ops-Token` header.
#
# RECOMMENDED: do NOT set it here. Instead export it from your shell, or drop a
# git-ignored $HOME/.wps-secrets with:  export STARTER_OPS_TOKEN=...
# db.sh sources that file automatically when the var is otherwise unset.
# export STARTER_OPS_TOKEN="paste-the-long-random-stage-token-here"

# Query var the wps-db-export.php mu-plugin listens on. Override only if you
# renamed the endpoint. Default: wps-db-export
# export STAGE_EXPORT_QUERY="wps-db-export"

# --- Local --------------------------------------------------------------------
# The local dev URL. Used as the search-replace "to" URL after import.
# No trailing slash. Match your Local-by-Flywheel site domain.
# export LOCAL_URL="https://wp-starter.local"

# --- Local DB credentials -----------------------------------------------------
# Leave these UNSET to auto-discover from wp-config.php (DB_NAME / DB_USER /
# DB_PASSWORD / DB_HOST, including the "localhost:/path/to/mysqld.sock" socket
# form Local-by-Flywheel uses). Set them only to override.
# export DB_NAME="local"
# export DB_USER="root"
# export DB_PASS="root"
# export DB_HOST="localhost"
# export DB_SOCKET="$HOME/Library/Application Support/Local/run/<id>/mysql/mysqld.sock"

# --- Snapshot / export tuning -------------------------------------------------
# Path to the committed snapshot the `export`/`import` subcommands read & write.
# Default: <this dir>/snapshot.sql
# export SNAPSHOT="/abs/path/to/snapshot.sql"

# Optional: a post_type to EXCLUDE from `export` snapshots (its posts + their
# postmeta are dropped). Useful for form-submission CPTs whose generated files
# live under uploads/ and would 404 on stage. Leave empty to export everything.
# Example: "form_request".
# export EXCLUDE_POST_TYPE=""

# Table prefix for the local DB. Auto-discovered from wp-config.php
# ($table_prefix) when unset. Default fallback: wp_
# export TABLE_PREFIX="wp_"
