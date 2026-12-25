<?php
/**
 * Gutenberg control — block blacklist, custom block category, layout cleanup.
 *
 * Philosophy: this theme ships its own ACF blocks. Native core blocks remain
 * available for content authors (paragraph, heading, list, image, table)
 * because they're useful inside post content. Everything else can be blocked
 * (opt in via `wps_restrict_inserter`) to keep the editor focused on the
 * theme's design system.
 *
 * To allow a core block, add its name to ALLOW_CORE.
 */
defined('ABSPATH') || exit;

const WPS_BLOCK_CATEGORY = 'wp-starter';
const WPS_BLOCK_CATEGORY_LABEL = 'Theme Blocks';

// ── Custom block category — your acf/* blocks land here ──────────────────────
add_filter('block_categories_all', function (array $categories): array {
    $title = (string) apply_filters('wps_block_category_title', WPS_BLOCK_CATEGORY_LABEL);
    return array_merge(
        [['slug' => WPS_BLOCK_CATEGORY, 'title' => $title]],
        $categories
    );
}, 10, 1);

// ── Block blacklist — restrict the inserter to the blocks we actually want ───
// Off by default — projects opt in. Lock editors to the theme's design system
// with `add_filter('wps_restrict_inserter', '__return_true')`; administrators
// always keep the full inserter.
add_filter('allowed_block_types_all', function ($allowed, $editor_context) {
    if (!apply_filters('wps_restrict_inserter', false, $editor_context)) {
        return $allowed;
    }

    // Developers building the design system keep every block.
    if (current_user_can('manage_options')) {
        return $allowed;
    }

    // Don't restrict on CPTs that need full editorial flexibility.
    $unrestricted_post_types = apply_filters('wps_unrestricted_block_post_types', []);
    $post_type = $editor_context && property_exists($editor_context, 'post')
        ? (string) ($editor_context->post->post_type ?? '')
        : '';
    if ($post_type && in_array($post_type, $unrestricted_post_types, true)) {
        return $allowed;
    }

    $allow_core = [
        'core/paragraph',
        'core/heading',
        'core/list',
        'core/list-item',
        'core/image',
        'core/quote',
        'core/code',
        'core/embed',
        'core/table',
        'core/separator',
        'core/spacer',
        'core/html',
        'core/shortcode',
        'core/columns',
        'core/column',
        'core/group',
    ];

    // Allow every block registered under acf/* (these are our theme blocks).
    $allowed = $allow_core;
    $registry = WP_Block_Type_Registry::get_instance();
    foreach ($registry->get_all_registered() as $name => $_block) {
        if (str_starts_with($name, 'acf/')) {
            $allowed[] = $name;
        }
    }
    return $allowed;
}, 10, 2);

// ── Drop WP 6.0+ inline `.wp-container-N` layout styles for layout blocks ───
// They bloat the DOM with throwaway class names that are hard to style against.
// We re-enable for columns/column/group because those rely on the layout flag.
remove_filter('render_block', 'wp_render_layout_support_flag', 10);
add_filter('render_block', function ($block_content, $block) {
    $layout_blocks = ['core/columns', 'core/column', 'core/group'];
    if (in_array($block['blockName'] ?? '', $layout_blocks, true)) {
        return wp_render_layout_support_flag($block_content, $block);
    }
    return $block_content;
}, 10, 2);

// ── Optional helper for child themes: re-enable a specific blocked block ─────
if (!function_exists('wps_allow_block')) {
    function wps_allow_block(string $block_name): void {
        add_filter('allowed_block_types_all', function ($allowed) use ($block_name) {
            if (is_array($allowed) && !in_array($block_name, $allowed, true)) {
                $allowed[] = $block_name;
            }
            return $allowed;
        }, 11);
    }
}
