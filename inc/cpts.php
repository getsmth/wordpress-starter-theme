<?php
/**
 * Custom post types & taxonomies.
 *
 * Register CPTs per project, in PHP (not via the ACF UI) so they survive ACF
 * being deactivated — an ACF/JSON-registered CPT 404s every URL and drops its
 * admin menu if ACF Pro is off. Use wps_cpt_labels() for the boilerplate label
 * array. The commented example below is a hierarchical-taxonomy + CPT starting
 * point.
 *
 * Dashicons: https://developer.wordpress.org/resource/dashicons/
 */
defined('ABSPATH') || exit;

/**
 * Generate a conventional labels array for a post type or taxonomy from its
 * singular + plural names — saves repeating the same ten label keys per CPT.
 *
 * @return array<string,string>
 */
if (!function_exists('wps_cpt_labels')) {
    /** @return array<string,string> */
    function wps_cpt_labels(string $singular, string $plural): array {
        return [
            'name'          => $plural,
            'singular_name' => $singular,
            'menu_name'     => $plural,
            'add_new'       => __('Add New', 'wp-starter'),
            /* translators: %s: singular post type name */
            'add_new_item'  => sprintf(__('Add New %s', 'wp-starter'), $singular),
            /* translators: %s: singular post type name */
            'edit_item'     => sprintf(__('Edit %s', 'wp-starter'), $singular),
            /* translators: %s: singular post type name */
            'new_item'      => sprintf(__('New %s', 'wp-starter'), $singular),
            /* translators: %s: singular post type name */
            'view_item'     => sprintf(__('View %s', 'wp-starter'), $singular),
            /* translators: %s: plural post type name */
            'search_items'  => sprintf(__('Search %s', 'wp-starter'), $plural),
            /* translators: %s: plural post type name (lowercased) */
            'not_found'     => sprintf(__('No %s found', 'wp-starter'), strtolower($plural)),
            'all_items'     => $plural,
        ];
    }
}

/*
add_action('init', function (): void {

    // ── Taxonomy ─────────────────────────────────────────────────────────────
    register_taxonomy('project_type', 'project', [
        'labels'            => wps_cpt_labels(__('Project Type', 'wp-starter'), __('Project Types', 'wp-starter')),
        'public'            => true,
        'show_in_rest'      => true,
        'hierarchical'      => true,
        'show_admin_column' => true,
        'show_in_nav_menus' => true,
        'rewrite'           => ['slug' => 'project-types', 'hierarchical' => true],
    ]);

    // ── Custom post type ─────────────────────────────────────────────────────
    register_post_type('project', [
        'labels'            => wps_cpt_labels(__('Project', 'wp-starter'), __('Projects', 'wp-starter')),
        'public'            => true,
        'show_in_rest'      => true,
        'show_in_nav_menus' => true,
        'menu_icon'         => 'dashicons-portfolio',
        'rewrite'           => ['slug' => 'projects'],
        'supports'          => ['title', 'editor', 'thumbnail', 'excerpt'],
        'has_archive'       => true,
    ]);
});
*/
