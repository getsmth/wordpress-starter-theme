<?php
declare(strict_types=1);
/**
 * Plugin Name: WPS Ops — maintenance / coming-soon splash
 * Description: Theme-neutral coming-soon page that intercepts template_redirect at
 *              priority 9 (one step before a host's own maintenance view at 10).
 *              Lives in mu-plugins so it survives theme switches and never accidentally
 *              goes public on its own — activation is opt-in via the
 *              `wps_maintenance` option / `wps_maintenance_active` filter.
 * Author: WP Starter
 *
 * Activation (theme-neutral, no host coupling):
 *   - Gate:        apply_filters('wps_maintenance_active', (bool) get_option('wps_maintenance', false))
 *   - Bypass code: apply_filters('wps_maintenance_bypass_code', (string) get_option('wps_maintenance_bypass_code', ''))
 *   Flip on with:  update_option('wps_maintenance', true);  (and optionally set a bypass code)
 *
 *   Hostinger adapter (sites that prefer the host's own toggle) — drop in a tiny mu-plugin:
 *       add_filter('wps_maintenance_active', function () {
 *           $t = get_option('hostinger_tools');
 *           return is_array($t) && !empty($t['maintenance_mode']);
 *       });
 *       add_filter('wps_maintenance_bypass_code', function () {
 *           $t = get_option('hostinger_tools');
 *           return is_array($t) ? (string) ($t['bypass_code'] ?? '') : '';
 *       });
 *
 * Notes:
 * - This is a FRONT-END gate, not a token-gated ops endpoint — it does NOT use
 *   wps_ops_gate(). It fails CLOSED on activation (off by default) and bypasses on
 *   capability or a shared code, never the reverse.
 * - Any logged-in user who can manage the site (manage_options / edit_theme_options /
 *   update_plugins) bypasses automatically — no code to share. A bare subscriber is not
 *   a manager and still sees the splash.
 * - Also honoured: cookie `wps_maintenance_bypass`, or ?bypass=… (sets the cookie for
 *   30 days, then redirects to a clean URL) — the hand-out link for previewing before
 *   login / on a device where nobody will log in.
 * - REST stays reachable and WP-Cron is untouched — template_redirect does not fire for
 *   either, and we bail early on both as a belt-and-braces guard. wp-login/wp-admin are
 *   untouched too.
 * - No wp_head/wp_footer on the splash → no theme assets, no consent scripts → zero
 *   consent cookies. The page is fully self-contained (inline CSS, no external assets).
 */

defined('ABSPATH') || exit;

add_action('template_redirect', 'wps_maintenance_splash', 9);

function wps_maintenance_splash(): void
{
    // Local design preview regardless of the toggle: https://site.test/?wps-maintenance-preview=1
    $preview = wp_get_environment_type() !== 'production' && isset($_GET['wps-maintenance-preview']);

    if (!$preview) {
        // Theme-neutral activation gate (off by default → fails closed).
        $active = (bool) apply_filters('wps_maintenance_active', (bool) get_option('wps_maintenance', false));
        if (!$active) {
            return; // maintenance off — serve the site normally
        }
        if (is_robots() || is_favicon()) {
            return;
        }
        if ((defined('REST_REQUEST') && REST_REQUEST) || (defined('DOING_CRON') && DOING_CRON)) {
            return; // never gate REST or cron — parity with template_redirect's own scope
        }
        $code = (string) apply_filters('wps_maintenance_bypass_code', (string) get_option('wps_maintenance_bypass_code', ''));
        if (wps_maintenance_can_bypass($code)) {
            return;
        }
    }

    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true); // page caches: never cache the splash
    }

    status_header(503);
    header('Retry-After: 86400');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('X-LiteSpeed-Cache-Control: no-cache');
    header('Content-Type: text/html; charset=utf-8');

    wps_maintenance_render();
    die;
}

/**
 * Logged-in managers bypass the splash automatically — no shared code in a URL.
 * Capability-based (not role-name) so it survives without any theme role constants:
 * administrators and anyone who can manage the theme/plugins gets through. A bare
 * subscriber (read-only) is NOT a manager and still sees the splash.
 */
function wps_maintenance_can_manage(): bool
{
    if (!is_user_logged_in()) {
        return false;
    }
    foreach (['manage_options', 'edit_theme_options', 'update_plugins'] as $cap) {
        if (current_user_can($cap)) {
            return true;
        }
    }
    return false;
}

function wps_maintenance_can_bypass(string $code): bool
{
    if (wps_maintenance_can_manage()) {
        return true;
    }
    if ($code === '') {
        return false;
    }

    if (isset($_GET['bypass']) && hash_equals($code, (string) wp_unslash($_GET['bypass']))) {
        setcookie('wps_maintenance_bypass', $code, time() + 30 * DAY_IN_SECONDS, '/', '', is_ssl(), true);
        // Clean the code out of the URL once the cookie is set.
        wp_safe_redirect(remove_query_arg('bypass'));
        exit;
    }

    $cookie = isset($_COOKIE['wps_maintenance_bypass'])
        ? sanitize_text_field(wp_unslash($_COOKIE['wps_maintenance_bypass']))
        : '';

    return $cookie !== '' && hash_equals($code, $cookie);
}

/**
 * Read a splash text from ACF options with a hardcoded fallback. Guarded with
 * function_exists so a deactivated ACF degrades to the defaults instead of fataling
 * (mu-plugins must never take the splash down with them).
 */
function wps_maintenance_opt(string $name, string $fallback): string
{
    $v = function_exists('get_field') ? get_field($name, 'option') : '';
    return (is_string($v) && trim($v) !== '') ? trim($v) : $fallback;
}

function wps_maintenance_render(): void
{
    $site  = get_bloginfo('name');
    $title = wps_maintenance_opt('wps_maintenance_title', 'We’ll be back soon');
    $lede  = wps_maintenance_opt(
        'wps_maintenance_lede',
        'The site is currently undergoing scheduled maintenance. Please check back shortly.'
    );
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr(str_replace('_', '-', get_locale())); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0f172a">
<meta property="og:title" content="<?php echo esc_attr($site . ' — ' . $title); ?>">
<meta property="og:description" content="<?php echo esc_attr($lede); ?>">
<title><?php echo esc_html($site . ' — ' . $title); ?></title>
<style>
* { margin: 0; padding: 0; box-sizing: border-box; }
html, body { height: 100%; }
body {
  min-height: 100vh;
  min-height: 100svh;
  display: flex;
  flex-direction: column;
  background: radial-gradient(ellipse 80% 70% at 50% 30%, #1e293b 0%, #0f172a 70%);
  color: #e2e8f0;
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
  text-align: center;
  -webkit-font-smoothing: antialiased;
}
main {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 3rem 1.5rem;
}
.brand {
  font-size: .8125rem;
  font-weight: 600;
  letter-spacing: .12em;
  text-transform: uppercase;
  color: #94a3b8;
  margin-bottom: 1.75rem;
}
h1 {
  font-size: clamp(1.875rem, 4.2vw, 3rem);
  font-weight: 700;
  line-height: 1.15;
  color: #f8fafc;
  text-wrap: balance;
  margin-bottom: 1.25rem;
}
.divider {
  width: 64px; height: 3px; border: 0; border-radius: 2px;
  background: #38bdf8; margin: 0 auto 1.5rem;
}
.lede {
  font-size: 1.125rem;
  line-height: 1.6;
  color: #cbd5e1;
  max-width: 34rem;
  text-wrap: balance;
}
@media (max-width: 30rem) {
  main { padding: 2rem 1.25rem; }
}
</style>
</head>
<body>
<main>
  <?php if ($site !== '') : ?>
    <p class="brand"><?php echo esc_html($site); ?></p>
  <?php endif; ?>
  <h1><?php echo esc_html($title); ?></h1>
  <hr class="divider">
  <p class="lede"><?php echo esc_html($lede); ?></p>
</main>
</body>
</html>
<?php
}
