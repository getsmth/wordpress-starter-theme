# ACF Local JSON

This directory is the **single source of truth** for every ACF field group in
the theme — block fields (`group_block_<slug>.json`) and site-wide groups
(`group_wps_*.json`, bound to the Theme Settings options page).

The sync points are wired in `inc/acf.php`:

- `acf/settings/load_json` → ACF loads these files on `acf/include_fields`
  (early, before the block-registration `init` loop), so block fields are
  always available regardless of init ordering.
- `acf/settings/save_json` → editing a group in **ACF → Field Groups** writes
  the change back here. Commit the changed `group_*.json`.

## Workflow

1. **Edit** a field group in the admin UI (or hand-edit the JSON).
2. ACF writes `group_<key>.json` here on save — **commit it**.
3. On a fresh environment, ACF shows the groups under **Field Groups →
   "Sync available"**; click **Sync** to import them into the DB so they're
   editable. (They already function from JSON without syncing.)

## Rules

- **JSON is canonical.** Do not re-introduce `acf_add_local_field_group()` in
  PHP for these keys — defining a group in both PHP and JSON makes ACF silently
  prefer the JSON on sync, which hides the PHP definition and causes drift.
- One file per group, named by its key (`group_*.json`).
- These files are generated/maintained by ACF itself — keep the format intact
  (ACF re-normalizes on every save).
