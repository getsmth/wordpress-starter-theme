<?php
/**
 * Deploy source-of-truth helpers.
 *
 * Treats Hostinger (or any FTP target) as a deploy destination, not an
 * editing environment. CI drops two markers next to this file:
 *   - deploy-version.json   { sha, branch, run_id, deployed_at, repository }
 *   - deploy-manifest.json  { schema, sha, generated_at, files: { relpath: sha256 } }
 *
 * What this module surfaces:
 *   - DISALLOW_FILE_EDIT (defence in depth against in-WP file editing)
 *   - X-WPS-Deploy-Commit response header (curl-friendly liveness check)
 *   - <meta name="wps-deploy-commit"> in <head> (view-source friendly)
 *   - Admin dashboard notice with deployed sha / branch / time
 *   - GET /?wps-deploy-status=1 → drift status JSON used by CI smoke tests
 *
 * SECURITY: the commit SHA + per-file hash map are a build fingerprint
 * (SHA → known CVEs). The PHP-routed surfaces — the X-WPS-Deploy-Commit
 * header, the <meta> tag, and the ?wps-deploy-status=1 JSON — are gated behind
 * manage_options (the JSON also accepts a shared-secret WPS_DEPLOY_STATUS_TOKEN,
 * defined in wp-config.php, so CI can read it; non-admins without the token get
 * a 404). BUT the raw deploy-version.json and deploy-manifest.json that back
 * them are written into the theme directory and served STATICALLY by the web
 * server, so they stay world-readable regardless of these PHP gates. To close
 * that, deny them at the server or move the markers outside the webroot —
 *   Apache:  <FilesMatch "^deploy-(version|manifest)\.json$">Require all denied</FilesMatch>
 *   nginx:   location ~ /deploy-(version|manifest)\.json$ { deny all; }
 * The smoke test reads deploy-version.json directly, so deny deploy-manifest.json
 * (the higher-value full hash map) first, or switch the smoke to the token endpoint.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/deploy-manifest.php';

if (!defined('DISALLOW_FILE_EDIT')) {
    define('DISALLOW_FILE_EDIT', true);
}

/**
 * @return array<string, mixed>
 */
function wps_deploy_info(): array {
    static $info = null;
    if (is_array($info)) return $info;

    $file = get_template_directory() . '/deploy-version.json';
    if (!is_readable($file)) {
        return $info = [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    return $info = is_array($data) ? $data : [];
}

/**
 * @return array<string, mixed>
 */
function wps_deploy_manifest(): array {
    static $manifest = null;
    if (is_array($manifest)) return $manifest;

    $file = get_template_directory() . '/deploy-manifest.json';
    if (!is_readable($file)) {
        return $manifest = [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    return $manifest = is_array($data) ? $data : [];
}

function wps_deploy_drift_status_cache_key(): string {
    $manifest = wps_deploy_manifest();
    $sha = is_string($manifest['sha'] ?? null) ? $manifest['sha'] : '';

    if ($sha === '') {
        $file = get_template_directory() . '/deploy-manifest.json';
        $sha = is_readable($file) ? (string) filemtime($file) : 'missing';
    }
    return 'wps_deploy_drift_status_' . substr(md5($sha), 0, 12);
}

function wps_deploy_delete_drift_status_cache(): void {
    if (function_exists('delete_transient')) {
        delete_transient(wps_deploy_drift_status_cache_key());
    }
    global $wpdb;
    if (!is_object($wpdb) || !isset($wpdb->options)
        || !method_exists($wpdb, 'esc_like')
        || !method_exists($wpdb, 'prepare')
        || !method_exists($wpdb, 'query')) {
        return;
    }
    $tl = $wpdb->esc_like('_transient_wps_deploy_drift_status_') . '%';
    $tt = $wpdb->esc_like('_transient_timeout_wps_deploy_drift_status_') . '%';
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $tl, $tt
    ));
}

/**
 * @return array<string, mixed>
 */
function wps_deploy_drift_status(): array {
    $manifest = wps_deploy_manifest();
    $info     = wps_deploy_info();

    if ($manifest === []) {
        return [
            'ok'     => false,
            'error'  => 'missing_manifest',
            'schema' => 0,
            'sha'    => is_string($info['sha'] ?? null) ? $info['sha'] : '',
        ];
    }

    $schema = (int) ($manifest['schema'] ?? 0);
    if ($schema !== WPS_DEPLOY_MANIFEST_SCHEMA) {
        return [
            'ok'               => false,
            'error'            => 'unsupported_manifest_schema',
            'schema'           => $schema,
            'supported_schema' => WPS_DEPLOY_MANIFEST_SCHEMA,
        ];
    }

    $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
    $root  = trailingslashit(get_template_directory());

    $missing = $changed = $invalid = [];
    $checked = 0;

    $extra = $files !== []
        ? array_values(array_diff(wps_deploy_manifest_paths(get_template_directory()), array_keys($files)))
        : [];

    foreach ($files as $relative => $expectedHash) {
        if (!is_string($relative) || !is_string($expectedHash)
            || $relative === ''
            || strpos($relative, "\0") !== false
            || strpos($relative, '/') === 0
            || strpos($relative, '../') !== false
            || strpos($relative, '..\\') !== false) {
            $invalid[] = (string) $relative;
            continue;
        }
        $path = $root . $relative;
        if (!is_file($path) || !is_readable($path)) {
            $missing[] = $relative;
            continue;
        }
        if (hash_file('sha256', $path) !== $expectedHash) {
            $changed[] = $relative;
        }
        $checked++;
    }

    $sha         = is_string($info['sha'] ?? null) ? $info['sha'] : '';
    $manifestSha = is_string($manifest['sha'] ?? null) ? $manifest['sha'] : '';
    $shaMatches  = $sha !== '' && $manifestSha !== '' && hash_equals($manifestSha, $sha);

    return [
        'ok'                   => $files !== [] && $shaMatches && !$missing && !$changed && !$invalid && !$extra,
        'schema'               => $schema,
        'sha'                  => $sha,
        'manifest_sha'         => $manifestSha,
        'sha_matches_manifest' => $shaMatches,
        'checked'              => $checked,
        'expected'             => count($files),
        'missing_count'        => count($missing),
        'changed_count'        => count($changed),
        'invalid_count'        => count($invalid),
        'extra_count'          => count($extra),
        'missing'              => array_slice($missing, 0, 25),
        'changed'              => array_slice($changed, 0, 25),
        'invalid'              => array_slice($invalid, 0, 25),
        'extra'                => array_slice($extra, 0, 25),
    ];
}

/**
 * @return array<string, mixed>
 */
function wps_deploy_drift_status_cached(): array {
    if (!function_exists('get_transient') || !function_exists('set_transient')) {
        return wps_deploy_drift_status();
    }
    $key = wps_deploy_drift_status_cache_key();
    $cached = get_transient($key);
    if (is_array($cached)) {
        $cached['cached'] = true;
        return $cached;
    }
    $status = wps_deploy_drift_status();
    set_transient($key, $status, 60);
    $status['cached'] = false;
    return $status;
}

function wps_deploy_short_sha(): string {
    $info = wps_deploy_info();
    $sha  = is_string($info['sha'] ?? null) ? $info['sha'] : '';
    return $sha !== '' ? substr($sha, 0, 7) : 'unknown';
}

add_action('upgrader_process_complete', 'wps_deploy_delete_drift_status_cache', 10, 0);
add_action('after_switch_theme',        'wps_deploy_delete_drift_status_cache', 10, 0);

add_action('admin_menu', static function (): void {
    remove_submenu_page('themes.php', 'theme-editor.php');
    remove_submenu_page('plugins.php', 'plugin-editor.php');
}, 999);

add_action('send_headers', static function (): void {
    // Don't fingerprint the build for anonymous visitors (commit SHA → known CVEs).
    // Admins still get the header for at-a-glance deploy verification.
    if (!current_user_can('manage_options')) return;
    $sha = wps_deploy_short_sha();
    if ($sha !== 'unknown' && !headers_sent()) {
        header('X-WPS-Deploy-Commit: ' . $sha);
    }
});

add_action('wp_head', static function (): void {
    if (!current_user_can('manage_options')) return;
    $sha = wps_deploy_short_sha();
    if ($sha === 'unknown') return;
    echo '<meta name="wps-deploy-commit" content="' . esc_attr($sha) . '">' . "\n";
}, 1);

add_action('template_redirect', static function (): void {
    if (!isset($_GET['wps-deploy-status'])) return;

    // The drift JSON leaks the commit SHA + a changed-file map — admins only,
    // or CI via a shared-secret WPS_DEPLOY_STATUS_TOKEN. 404 (not 403) so the
    // endpoint's existence isn't confirmed to anonymous probes.
    $token = defined('WPS_DEPLOY_STATUS_TOKEN') ? (string) constant('WPS_DEPLOY_STATUS_TOKEN') : '';
    $given = isset($_GET['token']) ? (string) wp_unslash($_GET['token']) : '';
    $authorized = current_user_can('manage_options')
        || ($token !== '' && hash_equals($token, $given));

    if (!$authorized) {
        status_header(404);
        exit;
    }

    status_header(200);
    nocache_headers();
    header('Content-Type: application/json; charset=' . get_option('blog_charset'));
    echo wp_json_encode(wps_deploy_drift_status_cached(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}, 0);

add_action('admin_notices', static function (): void {
    if (!current_user_can('manage_options')) return;

    if (function_exists('get_current_screen')) {
        $screen = get_current_screen();
        if ($screen && $screen->base !== 'dashboard') return;
    }

    $info = wps_deploy_info();
    $theme_name = esc_html(wp_get_theme()->get('Name'));

    if ($info === []) {
        echo '<div class="notice notice-warning"><p><strong>' . $theme_name . ' deploy:</strong> '
           . 'deploy-version.json is missing. This environment may not have been deployed by CI. '
           . 'Treat Git as the source of truth.</p></div>';
        return;
    }

    $sha      = wps_deploy_short_sha();
    $branch   = is_string($info['branch']      ?? null) ? $info['branch']      : 'unknown';
    $deployed = is_string($info['deployed_at'] ?? null) ? $info['deployed_at'] : 'unknown time';

    echo '<div class="notice notice-info"><p><strong>' . $theme_name . ' deploy:</strong> '
       . 'live theme is from <code>' . esc_html($sha) . '</code> on <code>' . esc_html($branch) . '</code> '
       . '(' . esc_html($deployed) . '). File editing is disabled — make changes in Git.</p></div>';
});
