<?php
/**
 * SEO baseline — works with or without Yoast.
 *
 * Without Yoast: emits <meta description>, OG, and Twitter tags built from a
 * fallback chain (ACF lede fields → excerpt → first paragraph of content →
 * site tagline). With Yoast active: stays out of the way (Yoast's wp_head
 * output wins).
 *
 * Customize the fallback chain via the `wps_seo_lede_field_keys` filter.
 * Customize the per-slug overrides via `wps_seo_page_description_overrides`.
 */
defined('ABSPATH') || exit;

if (!function_exists('wps_seo_page_description')) {
    function wps_seo_page_description(): string {
        if (is_front_page() || is_home()) {
            return (string) get_bloginfo('description');
        }
        if (is_singular()) {
            $post_id = get_queried_object_id();

            $lede_keys = (array) apply_filters('wps_seo_lede_field_keys', ['lede', 'hero_lede', 'about_lede']);
            foreach ($lede_keys as $key) {
                if (function_exists('get_field')) {
                    $val = (string) get_field($key, $post_id);
                    if ($val !== '') return wp_strip_all_tags($val);
                }
            }

            $excerpt_raw = get_post_field('post_excerpt', $post_id);
            $excerpt     = wp_strip_all_tags(is_string($excerpt_raw) ? $excerpt_raw : '');
            if ($excerpt !== '') return $excerpt;

            $content_raw = get_post_field('post_content', $post_id);
            $content     = is_string($content_raw) ? $content_raw : '';
            if ($content !== '') {
                $rendered = function_exists('do_blocks') ? do_blocks($content) : $content;
                $plain    = wp_strip_all_tags(strip_shortcodes($rendered));
                $plain    = trim((string) preg_replace('/\s+/u', ' ', $plain));
                if ($plain !== '') return mb_substr($plain, 0, 160);
            }

            $slug = get_post_field('post_name', $post_id);
            $slug = is_string($slug) ? $slug : '';
            $overrides = (array) apply_filters('wps_seo_page_description_overrides', []);
            if ($slug !== '' && isset($overrides[$slug])) {
                return (string) $overrides[$slug];
            }
        }
        return (string) get_bloginfo('description');
    }
}

if (!function_exists('wps_seo_page_image')) {
    function wps_seo_page_image(): string {
        if (is_singular()) {
            $post_id = get_queried_object_id();
            if (function_exists('get_field')) {
                $hero = get_field('hero_image', $post_id);
                if (is_array($hero) && !empty($hero['url'])) return (string) $hero['url'];
            }
            if (has_post_thumbnail($post_id)) {
                $url = get_the_post_thumbnail_url($post_id, 'large');
                if ($url) return (string) $url;
            }
        }
        $logo = function_exists('get_field') ? get_field('site_og_image', 'option') : '';
        if (is_array($logo) && !empty($logo['url'])) return (string) $logo['url'];
        if (is_string($logo) && $logo !== '')        return $logo;
        return '';
    }
}

if (!function_exists('wps_seo_canonical_url')) {
    /** Context-correct canonical URL, or '' where none applies (404 / search). */
    function wps_seo_canonical_url(): string {
        if (is_404() || is_search()) {
            return '';
        }
        if (is_singular()) {
            $url = wp_get_canonical_url(); // handles <!--nextpage--> pagination
            return is_string($url) ? $url : (string) get_permalink();
        }
        $url = '';
        if (is_front_page()) {
            $url = home_url('/');
        } elseif (is_home()) {
            $pfp = (int) get_option('page_for_posts');
            $url = $pfp ? (string) get_permalink($pfp) : home_url('/');
        } elseif (is_post_type_archive()) {
            $pt   = get_post_type();
            $link = is_string($pt) ? get_post_type_archive_link($pt) : false;
            $url  = is_string($link) ? $link : '';
        } elseif (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term) {
                $link = get_term_link($term);
                $url  = is_string($link) ? $link : '';
            }
        } elseif (is_author()) {
            $url = (string) get_author_posts_url((int) get_query_var('author'));
        }
        // Paged listing → point the canonical at the specific page.
        if ($url !== '' && is_paged()) {
            $url = (string) get_pagenum_link(max(1, (int) get_query_var('paged')));
        }
        return $url;
    }
}

add_action('wp_head', static function (): void {
    // Yoast / Rank Math win where they fire (Yoast hooks wp_head at priority 1; we run at 5).
    // Detect via durable signals — WPSEO_Frontend was removed in Yoast 14.0, so also check
    // WPSEO_VERSION (matches inc/seo-schema.php) and yield to Rank Math.
    if (defined('WPSEO_VERSION') || class_exists('WPSEO_Frontend') || class_exists('RankMath')) {
        return;
    }

    // We own the canonical below — drop core's rel_canonical so a singular page
    // doesn't get a second (and, when paged, conflicting) tag.
    remove_action('wp_head', 'rel_canonical');

    $description = wps_seo_page_description();
    $image       = wps_seo_page_image();
    $canonical   = wps_seo_canonical_url();
    $url         = $canonical !== '' ? $canonical : home_url('/'); // og:url fallback for 404 / search
    $title       = wp_get_document_title();
    ?>
    <meta name="description" content="<?php echo esc_attr($description); ?>">
    <meta property="og:title" content="<?php echo esc_attr($title); ?>">
    <meta property="og:description" content="<?php echo esc_attr($description); ?>">
    <meta property="og:type" content="<?php echo is_singular() ? 'article' : 'website'; ?>">
    <meta property="og:url" content="<?php echo esc_url((string) $url); ?>">
    <?php if ($image) : ?>
    <meta property="og:image" content="<?php echo esc_url($image); ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo esc_attr($title); ?>">
    <meta name="twitter:description" content="<?php echo esc_attr($description); ?>">
    <?php if ($image) : ?>
    <meta name="twitter:image" content="<?php echo esc_url($image); ?>">
    <?php endif; ?>
    <?php if ($canonical !== '') : ?>
    <link rel="canonical" href="<?php echo esc_url($canonical); ?>">
    <?php endif; ?>
    <?php
    // hreflang alternates — Polylang Free emits none, so without them Google
    // sees each language as duplicate content. Built from the object's
    // translations (singular) or the language switcher (front/archives). No-op
    // unless Polylang is active and more than one language is configured.
    $wps_default = defined('WPS_LANG_DEFAULT') ? (string) constant('WPS_LANG_DEFAULT') : '';
    if (function_exists('pll_current_language') && defined('WPS_LANGS')) {
        $wps_langs = array_values(array_filter((array) apply_filters('wps_languages', (array) constant('WPS_LANGS')), 'is_string'));
        if (count($wps_langs) > 1) {
            $wps_alts = [];
            if (is_singular() && function_exists('pll_get_post_translations')) {
                foreach (pll_get_post_translations(get_queried_object_id()) as $wps_lang => $wps_pid) {
                    $wps_link = get_permalink((int) $wps_pid);
                    if ($wps_link) {
                        $wps_alts[(string) $wps_lang] = (string) $wps_link;
                    }
                }
            } elseif (function_exists('wps_switch_lang_url')) {
                foreach ($wps_langs as $wps_lang) {
                    $wps_alts[$wps_lang] = wps_switch_lang_url($wps_lang);
                }
            }
            foreach ($wps_alts as $wps_lang => $wps_link) {
                printf(
                    '<link rel="alternate" hreflang="%s" href="%s">' . "\n",
                    esc_attr((string) $wps_lang),
                    esc_url($wps_link)
                );
            }
            // x-default → the primary language URL.
            if ($wps_default !== '' && !empty($wps_alts[$wps_default])) {
                printf('<link rel="alternate" hreflang="x-default" href="%s">' . "\n", esc_url($wps_alts[$wps_default]));
            }
        }
    }
}, 5);

// Hide Yoast admin bar badge — saves clutter on every page (filter is a no-op when Yoast is off).
add_filter('wpseo_enable_admin_bar_menu', '__return_false');
