<?php
/**
 * WP Starter — main bootstrap.
 *
 * Thin loader: each inc/*.php module is self-contained and hooks itself
 * into WordPress on require. Order matters only when one module reads
 * constants/helpers defined by another (themer + helpers must load first).
 *
 * Drop or replace any module per-project — the file_exists() gate keeps
 * the theme functional even if a module is removed.
 */
defined('ABSPATH') || exit;

// ── ACF Pro hard dependency check ────────────────────────────────────────────
add_action('admin_notices', function (): void {
    if (function_exists('get_field')) {
        return;
    }
    echo '<div class="notice notice-error"><p><strong>' . esc_html(wp_get_theme()->get('Name')) . ':</strong> '
       . esc_html__('Advanced Custom Fields Pro is required and is not active. ', 'wp-starter')
       . '<a href="' . esc_url(admin_url('plugins.php')) . '">' . esc_html__('Manage plugins', 'wp-starter') . '</a>.'
       . '</p></div>';
});

// ── Module loader ────────────────────────────────────────────────────────────
$wps_modules = [
    'themer',         // constants, DISALLOW_FILE_EDIT, body classes
    'helpers',        // theme(), field(), get_alt(), social helpers
    'client-ip',      // wps_client_ip() — used by the security + form-handler rate limits
    'image-helpers',  // image_url, image tag, media-library resolution
    'webp-pipeline',  // auto-WebP companions + <picture> wrap + image-set bg
    'theme-setup',    // supports, image sizes, menus, text-domain, favicon
    'enqueue',        // styles + scripts via Vite manifest (content-hashed)
    'fonts',          // self-hosted woff2 (preload + @font-face), CDN fallback
    'i18n',           // Polylang-ready language switching
    'i18n-router',    // optional path-prefix router (/ua,/en) — no-op until wps_i18n_langs configured
    'security',       // XML-RPC off, WP version hidden, optional login rate limit
    'user-privacy',   // no usernames in author URLs, sitemap, REST, feeds or classes
    'mail-from',      // outbound From fix (deliverability) — home_url-derived, filterable
    'roles',          // deny unfiltered_html + customize to non-admins; client-role template
    'admin',          // admin-area cleanups, login branding, role caps
    'comments',       // disable comments site-wide (front end + admin surfaces)
    'gutenberg',      // block blacklist, category, render cleanup
    'seo',            // <meta>/OG fallback chain (yields to Yoast when present)
    'seo-schema',     // JSON-LD Organization/WebSite/Breadcrumb — yields to Yoast
    'analytics',      // GTM/GA4 + Consent Mode v2 — no-op until WPS_ANALYTICS_ID set
    'acf',            // ACF JSON sync points, admin restriction
    'acf-options',    // Theme Settings options page registration
    'blocks',         // block registration loop (register_block_type per dir)
    'section-bg',     // wps_section_bg() — shared hero/section background
    'cpts',           // custom post types + taxonomies
    'shortcodes',     // [social], [year], [contact-link] etc.
    'form-handler',   // AJAX contact form, shared form helpers, reCAPTCHA stub
    'cf7-antispam',   // server-side CF7 spam filter (wpcf7_spam) — inert without CF7
    'translate',      // AI translation provider chain (Claude→DeepL) — opt-in via keys
    'deploy-info',    // X-WPS-Deploy-Commit header + drift status endpoint
];
foreach ($wps_modules as $module) {
    $path = get_template_directory() . "/inc/{$module}.php";
    if (file_exists($path)) {
        require_once $path;
    }
}
unset($wps_modules, $module, $path);
