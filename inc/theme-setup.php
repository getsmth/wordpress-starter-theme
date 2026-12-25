<?php
/**
 * Theme supports, image sizes, menus, text-domain, favicon.
 */
defined('ABSPATH') || exit;

add_action('after_setup_theme', function (): void {
    load_theme_textdomain('wp-starter', get_template_directory() . '/languages');

    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'comment-form', 'gallery', 'caption', 'style', 'script']);
    add_theme_support('responsive-embeds');
    add_theme_support('editor-styles');
    add_theme_support('wp-block-styles');
    add_theme_support('automatic-feed-links');
    add_theme_support('custom-logo', [
        'height'      => 60,
        'width'       => 200,
        'flex-height' => true,
        'flex-width'  => true,
    ]);
    // We ship our own block library — disable WP core patterns to keep the
    // editor focused on what the theme actually supports.
    remove_theme_support('core-block-patterns');

    register_nav_menus([
        'primary' => __('Primary Navigation', 'wp-starter'),
        'footer'  => __('Footer Navigation', 'wp-starter'),
    ]);

    // Common image sizes — projects extend with `add_image_size()` as needed.
    add_image_size('hero',         1920, 1080, true);
    add_image_size('card',         640,  480,  true);
    add_image_size('card-square',  480,  480,  true);
    add_image_size('thumb-3x2',    480,  320,  true);
});

// ── Favicon override ──────────────────────────────────────────────────────────
// Resolve a branding favicon URL, preferring an ACF options-page upload
// ('site_favicon') and falling back to a bundled assets/images/favicon.svg.
// filemtime-versioned: Cloudflare/browsers cache favicons for days, so a
// rebrand on the same URL keeps serving the stale mark without a cache-buster.
// Returns '' when nothing is available.
function wps_branding_favicon_url(): string {
    // ACF-managed upload wins, if ACF is active and the field is set.
    if (function_exists('get_field')) {
        $favicon = get_field('site_favicon', 'option');
        if (is_array($favicon) && !empty($favicon['url'])) {
            return (string) $favicon['url'];
        }
        if (is_numeric($favicon)) {
            $url = wp_get_attachment_url((int) $favicon);
            if ($url) {
                return $url;
            }
        }
        if (is_string($favicon) && $favicon !== '') {
            return $favicon;
        }
    }

    // Bundled fallback, filemtime-versioned for cache-busting.
    $path = get_template_directory() . '/assets/images/favicon.svg';
    if (file_exists($path)) {
        return get_template_directory_uri() . '/assets/images/favicon.svg?v=' . (int) @filemtime($path);
    }

    return '';
}

// Let WP's own get_site_icon_url() (and anything relying on it) fall back to
// our branding favicon when no Site Icon is configured in the Customizer.
add_filter('get_site_icon_url', function ($url, $size, $blog_id) {
    if ($url) {
        return $url;
    }
    $favicon = wps_branding_favicon_url();
    return $favicon !== '' ? $favicon : $url;
}, 10, 3);

// Emit the bundled favicon link only when WP itself has no Site Icon set
// (a configured Site Icon already prints its own <link> tags via wp_head).
add_action('wp_head', function (): void {
    if (has_site_icon()) {
        return;
    }
    $url = wps_branding_favicon_url();
    if ($url === '') {
        return;
    }
    echo '<link rel="icon" type="image/svg+xml" href="' . esc_url($url) . '">' . "\n";
}, 1);

add_action('admin_head', function (): void {
    $url = wps_branding_favicon_url();
    if ($url === '') {
        return;
    }
    echo '<link rel="icon" type="image/svg+xml" href="' . esc_url($url) . '">' . "\n";
    echo '<style>
        #wpadminbar #wp-admin-bar-site-name > .ab-item::before { display:none; }
        #wp-admin-bar-site-name .ab-item { padding-left:6px; }
        #wp-admin-bar-site-name .ab-item::after {
            content:""; display:inline-block; width:20px; height:20px;
            background:url("' . esc_url($url) . '") center/contain no-repeat;
            vertical-align:middle; margin-right:5px;
        }
    </style>' . "\n";
}, 1);

// ── Page provisioning helper ──────────────────────────────────────────────────
// Idempotently create the WP pages that bespoke page templates rely on, so a
// fresh install (or an existing one) ends up with the backing pages without
// hand-creating them in wp-admin. Ships EMPTY by default: pass concrete
// ['slug','title','template'] entries from the project to opt in.
//
//   add_action('after_switch_theme', function () {
//       wps_provision_pages([
//           ['slug' => 'about', 'title' => 'About', 'template' => 'page-about.php'],
//       ], 'wps_pages_provisioned_v1');
//   });
//
// $version_key gates the admin_init self-heal flag below; pass the same key.
/**
 * @param array<int,array{slug?:string,title?:string,template?:string}> $pages
 */
function wps_provision_pages(array $pages = [], string $version_key = 'wps_pages_provisioned_v1'): void {
    if (empty($pages)) {
        return;
    }

    $created_any = false;
    foreach ($pages as $page) {
        $slug     = isset($page['slug']) ? (string) $page['slug'] : '';
        $title    = isset($page['title']) ? (string) $page['title'] : '';
        $template = isset($page['template']) ? (string) $page['template'] : '';
        if ($slug === '') {
            continue;
        }

        // Use get_posts() rather than get_page_by_path() so we match against
        // the real post_name across any status (drafts/trash included) and
        // don't get tripped up by nested-path resolution.
        $existing = get_posts([
            'name'        => $slug,
            'post_type'   => 'page',
            'post_status' => 'any',
            'numberposts' => 1,
        ]);

        if (!empty($existing)) {
            $post    = $existing[0];
            $current = get_post_meta($post->ID, '_wp_page_template', true);
            if ($current !== $template) {
                // Empty template => drop the meta so WP uses the default template.
                if ($template === '') {
                    delete_post_meta($post->ID, '_wp_page_template');
                } else {
                    update_post_meta($post->ID, '_wp_page_template', $template);
                }
            }
            continue;
        }

        $insert = [
            'post_type'    => 'page',
            'post_status'  => 'publish',
            'post_title'   => $title,
            'post_name'    => $slug,
            'post_content' => '',
        ];
        if ($template !== '') {
            $insert['meta_input'] = ['_wp_page_template' => $template];
        }
        $post_id = wp_insert_post($insert, true);
        if (!is_wp_error($post_id)) {
            $created_any = true;
        }
    }

    if ($created_any) {
        flush_rewrite_rules(false);
    }
}

// Self-heal on admin_init: flag-gated so it runs once per $version_key, and
// guarded by manage_options so it only fires for an admin who can act on it.
// Projects opt in by hooking wps_provision_pages() with their config and the
// matching $version_key; with the default empty config this is a no-op.
add_action('admin_init', function (): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (get_option('wps_pages_provisioned_v1') === 'done') {
        return;
    }
    // Projects register pages via the `wps_provision_pages` filter (no need to
    // touch this hook). Default empty → no-op. See the Style Guide example below.
    wps_provision_pages(apply_filters('wps_provision_pages', []), 'wps_pages_provisioned_v1');
    update_option('wps_pages_provisioned_v1', 'done');
});

// ── DEMO: Style Guide + Media pages ───────────────────────────────────────────
// Idempotently ensures /style-guide + /media exist (assigned to their templates)
// on the next wp-admin load — so the design-system + media demos are there out of
// the box. Not gated by the one-time provisioned flag, so they self-heal if a page
// is deleted. REMOVE THIS for real projects (along with template-styleguide.php /
// template-media.php + src/scss/styleguide.scss / media.scss) if you don't want
// the demo pages. Toggle off without deleting via:
//   add_filter('wps_demo_pages', '__return_false').
add_action('admin_init', function (): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (!apply_filters('wps_demo_pages', true)) {
        return;
    }
    wps_provision_pages([
        ['slug' => 'style-guide', 'title' => 'Style Guide', 'template' => 'template-styleguide.php'],
        ['slug' => 'media',       'title' => 'Media',       'template' => 'template-media.php'],
    ]);
});
