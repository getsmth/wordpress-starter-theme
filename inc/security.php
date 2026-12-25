<?php
/**
 * Generic security hardening.
 *
 * Includes:
 *  - XML-RPC fully disabled
 *  - WP version hidden from <head>
 *  - Login rate-limit (opt-in via WPS_LOGIN_RATE_LIMIT constant)
 *
 * Does NOT include:
 *  - Username privacy (inc/user-privacy.php)
 *  - Custom login slug (project-specific — uncomment block below to enable)
 *  - Brand-specific login styling (move to inc/admin.php per project)
 */
defined('ABSPATH') || exit;

// ── XML-RPC: fully disabled ──────────────────────────────────────────────────
add_filter('xmlrpc_enabled',  '__return_false');
add_filter('xmlrpc_methods',  '__return_empty_array');
add_filter('pings_open',      '__return_false', 20);
add_filter('wp_headers', function (array $headers): array {
    unset($headers['X-Pingback']);
    return $headers;
});
remove_action('wp_head', 'rsd_link');
remove_action('wp_head', 'wlwmanifest_link');
remove_action('wp_head', 'wp_generator');

// ── Login rate-limit ─────────────────────────────────────────────────────────
// Opt-in: define WPS_LOGIN_RATE_LIMIT=true in wp-config.php to enable. Behind a proxy
// or CDN also set WPS_TRUSTED_PROXIES, or one visitor's failures lock out everyone.
if (defined('WPS_LOGIN_RATE_LIMIT') && WPS_LOGIN_RATE_LIMIT) {
    // `const` is parse-time and can't live inside an `if`; use define() instead.
    defined('WPS_LOGIN_MAX_ATTEMPTS') || define('WPS_LOGIN_MAX_ATTEMPTS', 5);
    defined('WPS_LOGIN_WINDOW_SEC')   || define('WPS_LOGIN_WINDOW_SEC',   15 * 60);
    defined('WPS_LOGIN_LOCKOUT_SEC')  || define('WPS_LOGIN_LOCKOUT_SEC',  30 * 60);

    if (!function_exists('wps_login_ip')) {
        function wps_login_ip(): string {
            return wps_client_ip(); // inc/client-ip.php — trusted-proxy aware
        }
    }
    if (!function_exists('wps_login_key')) {
        function wps_login_key(string $prefix): string {
            return $prefix . md5(wps_login_ip());
        }
    }

    add_action('login_init', function (): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') return;
        if (wp_doing_ajax()) return;
        if (!get_transient(wps_login_key('wps_lock_'))) return;

        status_header(429);
        nocache_headers();
        header('Retry-After: ' . WPS_LOGIN_LOCKOUT_SEC);
        wp_die(
            esc_html__('Too many login attempts. Try again later.', 'wp-starter'),
            esc_html__('Temporarily locked', 'wp-starter'),
            ['response' => 429]
        );
    }, 0);

    add_action('wp_login_failed', function (): void {
        $key   = wps_login_key('wps_fail_');
        $count = (int) get_transient($key) + 1;
        set_transient($key, $count, WPS_LOGIN_WINDOW_SEC);
        if ($count >= WPS_LOGIN_MAX_ATTEMPTS) {
            set_transient(wps_login_key('wps_lock_'), 1, WPS_LOGIN_LOCKOUT_SEC);
            delete_transient($key);
        }
    });

    add_action('wp_login', function (): void {
        delete_transient(wps_login_key('wps_fail_'));
        delete_transient(wps_login_key('wps_lock_'));
    });
}

/*
 * ── OPTIONAL: Custom login slug ──────────────────────────────────────────────
 * Uncomment to serve wp-login.php at /admin (or any custom path) and 301
 * direct GETs of /wp-login.php to home. Useful when bots flood wp-login.
 *
 * const WPS_LOGIN_SLUG = 'admin';
 *
 * add_action('init', function () {
 *     add_rewrite_rule('^' . WPS_LOGIN_SLUG . '/?$', 'index.php?_wps_login=1', 'top');
 * });
 * add_filter('query_vars', function (array $vars): array {
 *     $vars[] = '_wps_login';
 *     return $vars;
 * });
 * add_action('template_redirect', function () {
 *     if (!get_query_var('_wps_login')) return;
 *     require ABSPATH . 'wp-login.php';
 *     exit;
 * }, 1);
 * add_action('login_init', function () {
 *     if (get_query_var('_wps_login')) return;
 *     if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') return;
 *     if (wp_doing_ajax()) return;
 *     $allowed = ['logout', 'lostpassword', 'retrievepassword', 'resetpass', 'rp', 'postpass'];
 *     if (in_array($_GET['action'] ?? '', $allowed, true)) return;
 *     wp_safe_redirect(home_url('/'), 301);
 *     exit;
 * });
 * add_filter('login_url',         fn($u) => str_replace(site_url('wp-login.php', 'login'), home_url(WPS_LOGIN_SLUG), $u));
 * add_filter('logout_url',        fn($u) => str_replace('wp-login.php', WPS_LOGIN_SLUG, $u));
 * add_filter('lostpassword_url',  fn($u) => str_replace('wp-login.php', WPS_LOGIN_SLUG, $u));
 * add_filter('login_headerurl',   fn() => home_url('/'));
 * add_filter('login_headertext',  fn() => get_bloginfo('name'));
 */
