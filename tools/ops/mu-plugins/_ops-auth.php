<?php
declare(strict_types=1);
/*
 * Plugin Name: WPS Ops — shared token gate
 * Description: One auth contract for the whole token-gated ops toolkit (DB export/import,
 *              autoload audit, thumb regen, seeder, orphan cleanup). Loads first (the
 *              leading underscore sorts ahead of every other mu-plugin) so wps_ops_gate()
 *              is defined before any endpoint's init hook fires.
 *
 * Convention:
 *   - Define the secret in wp-config.php ON STAGE ONLY:
 *       define('STARTER_OPS_TOKEN', 'a-long-random-string');
 *     Leave it UNDEFINED on production and local — every endpoint then silently 404s
 *     (returns as if it doesn't exist), so the ops surface only exists where you opt in.
 *   - Callers send it as a header:  X-WPS-Ops-Token: <STARTER_OPS_TOKEN>
 *
 * Each endpoint guards itself in one line:
 *
 *     if (!wps_ops_gate()) return;   // unconfigured → invisible; bad token → 403+exit
 *
 * Fail-closed: an unconfigured token disables the endpoint; a present-but-wrong token is
 * rejected with hash_equals (constant-time) and a 403. There is no "allow" fall-through.
 */

if (!defined('ABSPATH')) return;

if (!function_exists('wps_ops_token')) {
    /** The configured secret, or '' when the constant is absent/empty (= ops disabled). */
    function wps_ops_token(): string {
        return defined('STARTER_OPS_TOKEN') ? (string) STARTER_OPS_TOKEN : '';
    }
}

if (!function_exists('wps_ops_request_token')) {
    /** The secret presented by the caller via the X-WPS-Ops-Token request header. */
    function wps_ops_request_token(): string {
        return (string) ($_SERVER['HTTP_X_WPS_OPS_TOKEN'] ?? '');
    }
}

if (!function_exists('wps_ops_gate')) {
    /**
     * Authorise an ops request.
     *
     * @return bool true when authorised. Returns FALSE (caller should `return`) when the
     *              token is not configured, so the endpoint stays invisible. EXITS with a
     *              403 when a token IS configured but the request token is missing/wrong.
     */
    function wps_ops_gate(): bool {
        $secret = wps_ops_token();
        if ($secret === '') {
            return false; // ops disabled on this environment — endpoint is a no-op
        }
        $provided = wps_ops_request_token();
        if ($provided === '' || !hash_equals($secret, $provided)) {
            if (!headers_sent()) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
                nocache_headers();
            }
            echo "forbidden\n";
            exit;
        }
        return true;
    }
}
