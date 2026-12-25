<?php
/**
 * Admin-area cleanups, login branding, role tweaks, dashboard cleanup.
 *
 * Per-project: replace `wps_login_styles()` with brand-specific CSS, or
 * delete the hook to keep the WP default look.
 */
defined('ABSPATH') || exit;

// ── Login page — set link to site root, header text to blogname ──────────────
add_filter('login_headerurl',   fn() => home_url('/'));
add_filter('login_headertext',  fn() => get_bloginfo('name'));

// ── Login page — minimal brand styling (override per project) ────────────────
add_action('login_enqueue_scripts', function (): void {
    $path = get_template_directory() . '/assets/css/login.css';
    if (!file_exists($path)) {
        return;
    }
    [$url, $ver] = function_exists('wps_asset')
        ? wps_asset('assets/css/login.css')
        : [get_template_directory_uri() . '/assets/css/login.css', (string) filemtime($path)];
    wp_enqueue_style('wp-starter-login', $url, [], $ver);
});

// ── Admin bar — trim to a clean, on-brand toolbar (all roles) ────────────────
// Some nodes are already capability-hidden from the client (Customize needs the
// `customize` cap, "+ New → User" needs `create_users`); removing them here trims
// the admin's bar too, so the toolbar is consistent for everyone. The Comments
// bubble is handled in inc/comments.php.
add_action('wp_before_admin_bar_render', function (): void {
    global $wp_admin_bar;
    if (!$wp_admin_bar) {
        return;
    }
    // WP logo + About menu, Customize, front-end search, and the "+ New" items
    // for Users/Media (Post + Page stay).
    foreach (['wp-logo', 'customize', 'search', 'new-user', 'new-media'] as $node) {
        $wp_admin_bar->remove_node($node);
    }
    // Site-name dropdown: keep only Dashboard (front end) / Visit Site (admin) and
    // drop the Themes/Widgets/Menus/Plugins shortcuts, so the branded menu stays tidy.
    foreach ($wp_admin_bar->get_nodes() ?: [] as $id => $node) {
        if (!is_object($node) || !isset($node->parent)) {
            continue;
        }
        if (($node->parent === 'site-name' || $node->parent === 'appearance')
            && $id !== 'dashboard' && $id !== 'view-site') {
            $wp_admin_bar->remove_node((string) $id);
        }
    }
    // Drop the "Howdy," greeting (en_US), keep the display name + avatar.
    $account = $wp_admin_bar->get_node('my-account');
    if (is_object($account) && isset($account->title) && is_string($account->title)) {
        $wp_admin_bar->add_node([
            'id'    => 'my-account',
            'title' => str_replace('Howdy, ', '', $account->title),
        ]);
    }
});

// ── Dashboard — clean up noisy widgets ───────────────────────────────────────
add_action('wp_dashboard_setup', function (): void {
    remove_meta_box('dashboard_quick_press', 'dashboard', 'side');
    remove_meta_box('dashboard_primary',     'dashboard', 'side');
});

// ── Hide core update notifications from non-admin users ──────────────────────
if (!current_user_can('update_plugins')) {
    add_action('init', function (): void {
        remove_action('init', 'wp_version_check');
    }, 2);
    add_filter('pre_option_update_core', fn() => null);
}

// ── Non-admins: hide admin-only top-level menus (Appearance + Tools) ──────────
// Appearance is already gone by capability — wps_manager no longer holds
// edit_theme_options (see inc/roles.php) — so removing themes.php here is
// belt-and-suspenders in case a plugin re-grants it. Tools stays visible via
// edit_posts (a content cap the client needs), so it must be hidden in the UI.
// Users needs no entry — the role denies list_users, so its menu never renders.
add_action('admin_menu', function (): void {
    if (current_user_can('activate_plugins')) {
        return;
    }
    remove_menu_page('themes.php'); // Appearance (Menus, Widgets)
    remove_menu_page('tools.php');  // Tools (Available Tools, Site Health)
}, 999);

// (Comments are disabled site-wide — front end + admin — in inc/comments.php.)

// ── Media — expose custom image sizes in the editor's "Image size" dropdown ──
add_filter('image_size_names_choose', function (array $sizes): array {
    global $_wp_additional_image_sizes;
    $custom = [];
    if (isset($_wp_additional_image_sizes)) {
        foreach ($_wp_additional_image_sizes as $key => $_value) {
            $custom[$key] = ucwords(str_replace(['-', '_'], ' ', (string) $key));
        }
    }
    return array_merge($sizes, $custom);
});

// ── ACF — restrict admin menu to admins only (don't expose to editors) ───────
add_filter('acf/settings/show_admin', function ($show) {
    return current_user_can('manage_options');
});
