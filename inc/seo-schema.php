<?php
/**
 * SEO — JSON-LD structured data (schema.org).
 *
 * Emits a generic schema.org @graph on wp_head:
 *  • Organization — name / url / logo derived from site settings (custom logo →
 *    site icon → filter). No hardcoded branding.
 *  • WebSite      — site name + url, plus a SearchAction potentialAction so
 *    Google can surface a sitelinks search box.
 *  • BreadcrumbList — on singular views, built from the post's ancestor chain.
 *
 * Complements (does NOT duplicate) inc/seo.php, which owns <meta>/OG/Twitter/
 * canonical/hreflang and emits no JSON-LD.
 *
 * YIELDS to Yoast: Yoast SEO emits its own Organization + WebSite + Breadcrumb
 * schema graph by default. When Yoast is active we stand down entirely so the
 * page never carries two competing graphs. Override with the
 * `wps_schema_yield_to_yoast` filter (return false to emit anyway).
 *
 * Every node is filterable so projects can extend or replace it without forking
 * this file:
 *  • wps_schema_organization   — the Organization node array
 *  • wps_schema_website        — the WebSite node array
 *  • wps_schema_breadcrumb     — the BreadcrumbList node array
 *  • wps_schema_graph          — the final @graph (all nodes) before output
 *  • wps_schema_search_url     — the SearchAction target URL template
 *  • wps_schema_organization_logo — the logo image URL
 *
 * @package WP_Starter
 */

defined('ABSPATH') || exit;

if (!function_exists('wps_schema_yield_to_yoast')) {
    /**
     * Whether a full SEO plugin already owns the schema graph.
     *
     * Yoast (and Rank Math) emit Organization + WebSite + BreadcrumbList by
     * default, so we yield to avoid a duplicate graph. Filterable for the rare
     * project that disables the plugin's schema output but keeps the plugin.
     */
    function wps_schema_yield_to_yoast(): bool {
        $yoast    = defined('WPSEO_VERSION') || class_exists('WPSEO_Frontend');
        $rankmath = class_exists('RankMath');
        $yield    = $yoast || $rankmath;

        return (bool) apply_filters('wps_schema_yield_to_yoast', $yield);
    }
}

if (!function_exists('wps_schema_organization_logo')) {
    /**
     * Best available logo URL, with no hardcoded fallback.
     *
     * Resolution order: theme custom logo → WordPress site icon → filter.
     * Returns '' when nothing is configured so the caller can omit the field.
     */
    function wps_schema_organization_logo(): string {
        $url = '';

        // 1. Theme custom logo (Appearance → Customize → Logo).
        $logo_id = (int) get_theme_mod('custom_logo');
        if ($logo_id > 0) {
            $src = wp_get_attachment_image_src($logo_id, 'full');
            if (is_array($src) && !empty($src[0])) {
                $url = (string) $src[0];
            }
        }

        // 2. Site icon (Settings → General → Site Icon).
        if ($url === '' && function_exists('get_site_icon_url')) {
            $icon = get_site_icon_url(512);
            if ($icon !== '') {
                $url = $icon;
            }
        }

        return (string) apply_filters('wps_schema_organization_logo', $url);
    }
}

if (!function_exists('wps_schema_organization_node')) {
    /**
     * The Organization node, derived from site settings + filters.
     *
     * @return array<string,mixed>
     */
    function wps_schema_organization_node(): array {
        $home = home_url('/');
        $node = [
            '@type' => 'Organization',
            '@id'   => $home . '#organization',
            'name'  => (string) get_bloginfo('name'),
            'url'   => $home,
        ];

        $description = trim((string) get_bloginfo('description'));
        if ($description !== '') {
            $node['description'] = $description;
        }

        $logo = wps_schema_organization_logo();
        if ($logo !== '') {
            $node['logo'] = [
                '@type' => 'ImageObject',
                '@id'   => $home . '#logo',
                'url'   => $logo,
            ];
            // Schema.org allows an Organization image; reuse the logo.
            $node['image'] = ['@id' => $home . '#logo'];
        }

        // Social / external profile URLs → sameAs. Empty by default; projects
        // supply them via the filter (or by extending this node).
        $same_as = array_values(array_filter(
            (array) apply_filters('wps_schema_organization_same_as', []),
            static fn ($v): bool => is_string($v) && $v !== ''
        ));
        if ($same_as !== []) {
            $node['sameAs'] = $same_as;
        }

        return (array) apply_filters('wps_schema_organization', $node);
    }
}

if (!function_exists('wps_schema_website_node')) {
    /**
     * The WebSite node with a SearchAction potentialAction.
     *
     * @return array<string,mixed>
     */
    function wps_schema_website_node(): array {
        $home = home_url('/');
        $node = [
            '@type'     => 'WebSite',
            '@id'       => $home . '#website',
            'name'      => (string) get_bloginfo('name'),
            'url'       => $home,
            'publisher' => ['@id' => $home . '#organization'],
        ];

        $description = trim((string) get_bloginfo('description'));
        if ($description !== '') {
            $node['description'] = $description;
        }

        // SearchAction → sitelinks search box. {search_term_string} is the
        // schema.org placeholder Google substitutes the query into.
        $search_url = (string) apply_filters(
            'wps_schema_search_url',
            home_url('/?s={search_term_string}')
        );
        if ($search_url !== '') {
            $node['potentialAction'] = [
                '@type'       => 'SearchAction',
                'target'      => [
                    '@type'       => 'EntryPoint',
                    'urlTemplate' => $search_url,
                ],
                'query-input' => 'required name=search_term_string',
            ];
        }

        return (array) apply_filters('wps_schema_website', $node);
    }
}

if (!function_exists('wps_schema_breadcrumb_node')) {
    /**
     * BreadcrumbList for the current singular view, or [] when not applicable.
     *
     * Built from the post's ancestor chain (Home → … ancestors … → current).
     *
     * @return array<string,mixed>
     */
    function wps_schema_breadcrumb_node(): array {
        if (!is_singular()) {
            return [];
        }

        $post_id = get_queried_object_id();
        if ($post_id <= 0) {
            return [];
        }

        // Home is always the first crumb.
        $crumbs = [[
            'name' => (string) get_bloginfo('name'),
            'url'  => home_url('/'),
        ]];

        // Hierarchical ancestors (pages, hierarchical CPTs), root → parent.
        $ancestors = array_reverse((array) get_post_ancestors($post_id));
        foreach ($ancestors as $ancestor_id) {
            $ancestor_id = (int) $ancestor_id;
            $title       = get_the_title($ancestor_id);
            $link        = get_permalink($ancestor_id);
            if ($title !== '' && is_string($link) && $link !== '') {
                $crumbs[] = ['name' => wp_strip_all_tags($title), 'url' => $link];
            }
        }

        // The current page itself.
        $current_title = get_the_title($post_id);
        $current_link  = get_permalink($post_id);
        if ($current_title !== '' && is_string($current_link) && $current_link !== '') {
            $crumbs[] = ['name' => wp_strip_all_tags($current_title), 'url' => $current_link];
        }

        // A single Home crumb isn't a meaningful breadcrumb trail.
        if (count($crumbs) < 2) {
            return [];
        }

        $items = [];
        foreach ($crumbs as $i => $crumb) {
            $items[] = [
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => (string) $crumb['name'],
                'item'     => (string) $crumb['url'],
            ];
        }

        $node = [
            '@type'           => 'BreadcrumbList',
            '@id'             => (string) $current_link . '#breadcrumb',
            'itemListElement' => $items,
        ];

        return (array) apply_filters('wps_schema_breadcrumb', $node);
    }
}

add_action('wp_head', static function (): void {
    // Stand down when a full SEO plugin owns the schema graph.
    if (wps_schema_yield_to_yoast()) {
        return;
    }

    $nodes = [
        wps_schema_organization_node(),
        wps_schema_website_node(),
    ];

    $breadcrumb = wps_schema_breadcrumb_node();
    if ($breadcrumb !== []) {
        $nodes[] = $breadcrumb;
    }

    // Drop any node a filter emptied out, then assemble the @graph.
    $nodes = array_values(array_filter($nodes, static fn (array $n): bool => $n !== []));

    $graph = (array) apply_filters('wps_schema_graph', [
        '@context' => 'https://schema.org',
        '@graph'   => $nodes,
    ]);

    if (empty($graph['@graph'])) {
        return;
    }

    $json = wp_json_encode($graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return;
    }

    // Keep the JSON inert inside an inline <script>: wp_json_encode already
    // leaves "/" unescaped, so neutralise the HTML-significant characters.
    $json = str_replace(['<', '>', '&'], ['<', '>', '&'], $json);

    printf("<script type=\"application/ld+json\">%s</script>\n", $json);
}, 5);
