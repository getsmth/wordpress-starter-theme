<?php
/**
 * Role & capability hardening.
 *
 * Three parts:
 *  1. map_meta_cap guard — denies `unfiltered_html` (raw <script>/<iframe> in
 *     content → stored XSS) and `customize` (Customizer Additional CSS → style
 *     injection) to anyone who can't manage plugins. Holds even if a plugin or
 *     an Editor-clone re-grants the cap; also blocks customize.php by direct URL.
 *  2. Role architecture (versioned sync) — ships ONE locked client role,
 *     `wps_manager` ("Site Manager"), to hand over at launch instead of a stock
 *     Editor or (dangerously) an Administrator. It mirrors the Editor (full
 *     content control + media + terms) minus plugins / themes / users / options
 *     / theme-options — so no Plugins, Themes, Users, Settings or Appearance
 *     menus. The existing admin hardening (inc/admin.php) keys off the denied
 *     caps, so the role inherits the locked UI for free. Stock editor/author/
 *     contributor are migrated away and removed; `subscriber` is kept only as
 *     the safe default_role anchor. Edit the cap lists and bump WPS_ROLES_VERSION
 *     to roll changes out (re-syncs on the next request, on local and prod alike).
 *     To keep stock WordPress roles instead, make wps_removed_roles() return [].
 *  3. 2FA enforcement (opt-in) — when the "Two-Factor" plugin is active, admins
 *     without a configured provider are locked to their profile page until they
 *     enable one. A no-op when the plugin is absent.
 */
defined('ABSPATH') || exit;

/**
 * Deny injection-vector meta caps to non-admins.
 *
 * @param array<int,string> $caps
 * @return array<int,string>
 */
add_filter('map_meta_cap', function (array $caps, string $cap, int $user_id): array {
    if (($cap === 'unfiltered_html' || $cap === 'customize') && !user_can($user_id, 'activate_plugins')) {
        return ['do_not_allow'];
    }
    return $caps;
}, 10, 3);

/*
 * ─────────────────────────────────────────────────────────────────────────
 * Role architecture — versioned sync. Bump the version after editing caps.
 * ─────────────────────────────────────────────────────────────────────────
 */

const WPS_CLIENT_ROLE = 'wps_manager';
const WPS_ROLES_VERSION = 2;

/**
 * Caps a client-facing role must never hold. The admin hardening in
 * inc/admin.php keys off these exact caps, so the role inherits the locked
 * UI for free (no Plugins/Themes/Users/Settings/Appearance menus, no Customize).
 *
 * @return array<int,string>
 */
function wps_client_role_denied_caps(): array {
    return [
        'activate_plugins', 'edit_plugins', 'install_plugins', 'update_plugins', 'delete_plugins',
        'switch_themes', 'edit_themes', 'install_themes', 'update_themes', 'delete_themes', 'edit_theme',
        'edit_theme_options', // Appearance menu (Menus, Widgets) — admin-only
        'manage_options', 'manage_network', 'manage_network_options',
        'edit_users', 'create_users', 'delete_users', 'list_users', 'promote_users', 'remove_users',
        'update_core', 'edit_files', 'import', 'export',
        'unfiltered_html',
    ];
}

/**
 * wps_manager = built-in Editor (full content: Pages + post-type CPTs + media +
 * terms) minus the denied list — no plugins, themes, users, settings or
 * appearance (theme-options / Menus / Widgets) access.
 *
 * The Editor caps are snapshotted on the first sync (while the editor role still
 * exists) and reused from the stored copy afterwards (editor is later removed).
 *
 * @return array<string,bool>
 */
function wps_client_role_caps(): array {
    $editor = get_role('editor');
    if ($editor) {
        update_option('wps_editor_caps_snapshot', $editor->capabilities, false);
        $caps = $editor->capabilities;
    } else {
        $caps = (array) get_option('wps_editor_caps_snapshot', ['read' => true]);
    }
    foreach (wps_client_role_denied_caps() as $deny) {
        unset($caps[$deny]);
    }
    return $caps;
}

/**
 * Roles this install must not have. Users found on them are migrated to the
 * target role before the role is removed. Return [] to keep stock WP roles.
 *
 * (wpseo_* are included because Yoast re-adds them on every activation; the
 * init re-check below removes them again. Harmless when Yoast is absent.)
 *
 * @return array<string,string> role slug → migration target
 */
function wps_removed_roles(): array {
    return [
        'editor'        => WPS_CLIENT_ROLE,
        'author'        => 'subscriber',
        'contributor'   => 'subscriber',
        'wpseo_manager' => WPS_CLIENT_ROLE,
        'wpseo_editor'  => WPS_CLIENT_ROLE,
    ];
}

function wps_sync_roles(): void {
    // (Re-)create the client role first so migration targets exist.
    remove_role(WPS_CLIENT_ROLE); // idempotent — re-add so cap edits propagate
    add_role(WPS_CLIENT_ROLE, 'Site Manager', wps_client_role_caps());

    foreach (wps_removed_roles() as $role => $target) {
        if (!get_role($role)) {
            continue;
        }
        if (get_role($target)) {
            foreach (get_users(['role' => $role, 'fields' => 'ID']) as $uid) {
                (new WP_User((int) $uid))->set_role($target);
            }
        }
        remove_role($role);
    }

    // New-user fallback: least-privileged role. Registration is normally off;
    // this is defence in depth, not a feature.
    if (get_option('default_role') !== 'subscriber') {
        update_option('default_role', 'subscriber');
    }

    update_option('wps_roles_version', WPS_ROLES_VERSION);
}

add_action('init', function (): void {
    if ((int) get_option('wps_roles_version') !== WPS_ROLES_VERSION) {
        wps_sync_roles();
        return;
    }
    // Plugins re-register their roles behind our back (Yoast re-adds
    // wpseo_manager/wpseo_editor on activation). get_role() hits the in-memory
    // store, so re-checking per request is free; sync runs only when one is back.
    foreach (array_keys(wps_removed_roles()) as $role) {
        if (get_role($role)) {
            wps_sync_roles();
            return;
        }
    }
}, 20);
add_action('after_switch_theme', 'wps_sync_roles');

/*
 * ─────────────────────────────────────────────────────────────────────────
 * 2FA enforcement (Two-Factor plugin) — admins only. No-op without the plugin.
 * ─────────────────────────────────────────────────────────────────────────
 * Admins hold the keys (plugins, users, API-key options) → require 2FA before
 * any wp-admin page other than their profile, where they enable a provider.
 */
add_action('admin_init', function (): void {
    if (wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
        return;
    }
    if (!class_exists('Two_Factor_Core') || !current_user_can('manage_options')) {
        return;
    }
    if (Two_Factor_Core::is_user_using_two_factor()) {
        return;
    }
    global $pagenow;
    if ($pagenow === 'profile.php') {
        return;
    }
    wp_safe_redirect(admin_url('profile.php#two-factor-options'));
    exit;
});

// Explain the lock on the profile page itself.
add_action('admin_notices', function (): void {
    if (!class_exists('Two_Factor_Core') || !current_user_can('manage_options')) {
        return;
    }
    if (Two_Factor_Core::is_user_using_two_factor()) {
        return;
    }
    global $pagenow;
    if ($pagenow !== 'profile.php') {
        return;
    }
    echo '<div class="notice notice-warning"><p><strong>'
        . esc_html__('Two-factor authentication is required for administrators.', 'wp-starter')
        . '</strong> '
        . esc_html__('Enable it under "Two-Factor Options" below — other admin pages are locked until you do.', 'wp-starter')
        . '</p></div>';
});
