<?php
/**
 * Theme bootstrap — constants, body classes, theme activation hooks.
 * Loaded first by functions.php so other modules can rely on its primitives.
 */
defined('ABSPATH') || exit;

// ── Constants ────────────────────────────────────────────────────────────────
if (!defined('DISALLOW_FILE_EDIT')) {
    define('DISALLOW_FILE_EDIT', true);
}
if (!defined('WPS_HOME_ID')) {
    define('WPS_HOME_ID', (int) get_option('page_on_front'));
}
if (!defined('WPS_BLOG_ID')) {
    define('WPS_BLOG_ID', (int) get_option('page_for_posts'));
}
if (!defined('WPS_POSTS_PER_PAGE')) {
    define('WPS_POSTS_PER_PAGE', (int) get_option('posts_per_page'));
}

// ── Protocol-relative theme URL helper ───────────────────────────────────────
if (!function_exists('theme')) {
    function theme(?string $rel = null): string {
        $base = preg_replace('(https?://)', '//', get_stylesheet_directory_uri()) ?? '';
        return $rel ? rtrim($base, '/') . '/' . ltrim($rel, '/') : $base;
    }
}

// ── Theme activation ─────────────────────────────────────────────────────────
add_action('after_switch_theme', function (): void {
    update_option('image_default_link_type', 'none');
    flush_rewrite_rules(false);
});

// ── Body classes — page-template name, post type, current archive ────────────
add_filter('body_class', function (array $classes): array {
    if (is_page()) {
        $template = get_page_template();
        if ($template) {
            $slug = pathinfo($template, PATHINFO_FILENAME);
            $classes[] = sanitize_html_class($slug);
        }
    }
    if (is_singular() && !is_page()) {
        $classes[] = 'single-' . sanitize_html_class((string) get_post_type());
    }
    return array_unique($classes);
});

// ── Menu class hygiene — drop WP's verbose menu-item-N classes ───────────────
add_filter('nav_menu_css_class', function ($classes, $item) {
    $keep = ['current-menu-item', 'current-menu-parent', 'current_page_parent', 'menu-item-has-children'];
    $kept = array_values(array_filter($classes, fn($c) => in_array($c, $keep, true)));
    $custom = (array) get_post_meta($item->ID, '_menu_item_classes', true);
    return array_merge($kept, $custom);
}, 10, 2);

// ── Get image alt with title fallback ────────────────────────────────────────
if (!function_exists('get_alt')) {
    function get_alt(int $attachment_id): string {
        $alt = (string) get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        return $alt !== '' ? $alt : (string) get_the_title($attachment_id);
    }
}

// ── Locate page URL by template filename (for nav links pointing at templates) ──
if (!function_exists('get_page_url_by_template')) {
    function get_page_url_by_template(string $template_name): string {
        $pages = get_posts([
            'post_type'   => 'page',
            'post_status' => 'publish',
            'numberposts' => 1,
            'fields'      => 'ids',
            'meta_query'  => [[
                'key'     => '_wp_page_template',
                'value'   => str_ends_with($template_name, '.php') ? $template_name : "{$template_name}.php",
                'compare' => '=',
            ]],
        ]);
        return $pages ? (string) get_permalink((int) $pages[0]) : home_url('/');
    }
}
