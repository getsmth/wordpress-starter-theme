<?php
/**
 * Disable comments site-wide.
 *
 * The starter is content-first and comment-free: no comment forms on the front
 * end, and no Comments surfaces in wp-admin (menu, list-table column + its
 * Screen Options toggle, editor Discussion panel, "Recent comments" dashboard
 * widget, admin-bar bubble). Existing comments in the DB are left intact — this
 * only hides the feature. Remove `'comments'` from the module loader in
 * functions.php to restore native commenting.
 */
defined('ABSPATH') || exit;

// ── Front end — close comments + pings, and hide any existing comments ───────
add_filter('comments_open',  '__return_false',       20);
add_filter('pings_open',     '__return_false',       20);
add_filter('comments_array', '__return_empty_array', 20);

// ── Strip comment/trackback support from every post type. Removes the editor
//    Discussion panel and the source of the list-table "Comments" column. ─────
add_action('init', function (): void {
    foreach (get_post_types() as $type) {
        remove_post_type_support($type, 'comments');
        remove_post_type_support($type, 'trackbacks');
    }
}, 100);

// ── Admin — drop the "Comments" column from post/page list tables ────────────
/**
 * @param array<string, string> $columns
 * @return array<string, string>
 */
function wps_remove_comments_column(array $columns): array {
    unset($columns['comments']);
    return $columns;
}
add_filter('manage_edit-post_columns', 'wps_remove_comments_column');
add_filter('manage_edit-page_columns', 'wps_remove_comments_column');

// ── Admin — remove the Comments menu + "Recent comments" dashboard widget ────
add_action('admin_menu', function (): void {
    remove_menu_page('edit-comments.php');
});
add_action('wp_dashboard_setup', function (): void {
    remove_meta_box('dashboard_recent_comments', 'dashboard', 'normal');
});

// ── Admin — block direct access to the comments screen ───────────────────────
add_action('admin_init', function (): void {
    global $pagenow;
    if ($pagenow === 'edit-comments.php') {
        wp_safe_redirect(admin_url());
        exit;
    }
});

// ── Admin bar — remove the comments bubble (front end + back end) ─────────────
add_action('wp_before_admin_bar_render', function (): void {
    global $wp_admin_bar;
    if ($wp_admin_bar) {
        $wp_admin_bar->remove_node('comments');
    }
});

// ── Drop the comments feed link from <head> ──────────────────────────────────
add_filter('feed_links_show_comments_feed', '__return_false');
