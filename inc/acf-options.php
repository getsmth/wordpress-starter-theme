<?php
defined('ABSPATH') || exit;

if (!function_exists('acf_add_options_page')) {
    return;
}

acf_add_options_page([
    'page_title' => 'Theme Settings',
    'menu_title' => 'Theme Settings',
    'menu_slug'  => 'theme-settings',
    // edit_pages (not edit_theme_options): keeps Theme Settings reachable for the
    // wps_manager client role, which no longer holds edit_theme_options now that
    // Appearance is admin-only (see inc/roles.php). Admins have edit_pages too.
    'capability' => 'edit_pages',
    'redirect'   => false,
]);
