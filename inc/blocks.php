<?php
/**
 * Block registration — filesystem auto-discovery.
 *
 * Convention: each block lives in `blocks/<slug>/` and ships:
 *   - block.json     — metadata for `register_block_type()`
 *   - template.php   — the render template (referenced by block.json `renderTemplate`)
 *
 * ACF field groups for blocks live as Local JSON in `inc/acf-json/`
 * (`group_block_<slug>.json`), loaded early via `acf/settings/load_json`
 * (see inc/acf.php). No per-block PHP — avoids the late-`acf/init` timing
 * trap where a group registered inside this `init` loop never fires.
 *
 * Drop a folder with a block.json and it registers itself — no array to
 * maintain, no drift. To exclude a block without deleting its files, filter
 * its slug out of `wps_registered_blocks` (the filter EXCLUDES; it can no
 * longer add — register extra blocks with register_block_type() directly):
 *
 *   add_filter('wps_registered_blocks', fn($slugs) => array_diff($slugs, ['stats']));
 */
defined('ABSPATH') || exit;

/**
 * Every blocks/<slug> directory that contains a block.json, minus any slug
 * excluded via the `wps_registered_blocks` filter. Resolved once and cached.
 *
 * @return array<int,string> Absolute block directory paths, sorted.
 */
function wps_block_dirs(): array {
    static $dirs = null;
    if ($dirs !== null) {
        return $dirs;
    }
    $found = glob(get_template_directory() . '/blocks/*/block.json') ?: [];
    $all   = array_map('dirname', $found);

    // Filter receives slugs (folder names) so projects exclude blocks without
    // editing this file or deleting directories.
    $slugs    = array_map('basename', $all);
    $filtered = (array) apply_filters('wps_registered_blocks', $slugs);
    $dirs = array_values(array_filter(
        $all,
        static fn (string $dir): bool => in_array(basename($dir), $filtered, true)
    ));
    sort($dirs);
    return $dirs;
}

add_action('init', function (): void {
    foreach (wps_block_dirs() as $dir) {
        // Field groups load from inc/acf-json/ via acf/settings/load_json — no
        // require here. (ACF Local JSON registers on acf/include_fields, before
        // this loop, so block fields are available regardless of init order.)
        register_block_type($dir);
    }
});

// Block styles live in blocks/<slug>/style.scss (shared tokens in
// src/scss/blocks.scss) and are bundled into the main Vite stylesheet;
// inc/enqueue.php mirrors that bundle into the editor iframe
// for preview parity (enqueue_block_assets). Per-block style.scss/view.js under
// blocks/<slug>/ are auto-discovered by src/main.js (import.meta.glob).
