<?php
/**
 * ACF — JSON sync paths + Google Maps key + init wiring.
 *
 * Field groups are Local JSON in inc/acf-json/ — the source of truth, committed
 * with the repo. They load via acf/settings/load_json (below) on
 * `acf/include_fields`, and re-export to the same dir whenever a group is
 * edited in the ACF Admin UI (acf/settings/save_json). No PHP registration.
 */
defined('ABSPATH') || exit;

// ── ACF JSON sync — save into theme, load from theme ─────────────────────────
add_filter('acf/settings/save_json', function ($path) {
    $dir = get_template_directory() . '/inc/acf-json';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    return $dir;
});

add_filter('acf/settings/load_json', function ($paths) {
    // Replace ACF's default path with the theme path so contributors don't
    // accidentally edit fields against an outdated DB version.
    unset($paths[0]);
    $paths[] = get_template_directory() . '/inc/acf-json';
    return $paths;
});

// ── Google Maps API key (optional — only when defined in wp-config.php) ─────
add_action('acf/init', function (): void {
    if (defined('GOOGLE_MAPS_API_KEY') && GOOGLE_MAPS_API_KEY && function_exists('acf_update_setting')) {
        acf_update_setting('google_api_key', GOOGLE_MAPS_API_KEY);
    }
});
