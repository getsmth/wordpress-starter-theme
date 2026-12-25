<?php
/**
 * Analytics + consent module (self-hooking): Google Tag Manager / GA4.
 *
 * Generic, project-agnostic tag injector. The container / measurement ID is
 * read — in priority order — from the WPS_ANALYTICS_ID constant, the
 * `wps_analytics_id` option, or the `wps_analytics_id` filter. Nothing is ever
 * emitted when the ID is unset or malformed, so an empty field can never print
 * a broken tag and no hardcoded ID ships in the base theme.
 *
 * The ID's prefix selects the integration:
 *   GTM-XXXXXXX → Google Tag Manager (loader in <head> + <noscript> iframe).
 *   G-XXXXXXX   → GA4 gtag.js (loader + config in <head>).
 *
 * A Google Consent Mode v2 default-denied bootstrap is printed immediately
 * before the tag so analytics/ads storage is denied until a consent layer
 * grants it. The defaults are filterable via `wps_analytics_consent_defaults`
 * so a consent plugin (or a hand-rolled banner) can flip individual grants.
 *
 * Output is suppressed in wp-admin and for logged-in administrators by default
 * (so internal traffic isn't measured); both gates are filterable.
 *
 * Per-project override: drop this module if the project ships a tag plugin
 * (Site Kit, GTM4WP) — never run two loaders for one container.
 */

defined('ABSPATH') || exit;

if (!function_exists('wps_analytics_id')) {
    /**
     * The validated analytics ID, or '' when unset / malformed.
     *
     * Resolution order: WPS_ANALYTICS_ID constant → `wps_analytics_id` option →
     * `wps_analytics_id` filter (the filter always wins, so a consent plugin or
     * environment-specific override can short-circuit the tag entirely by
     * returning '').
     */
    function wps_analytics_id(): string
    {
        $id = '';
        if (defined('WPS_ANALYTICS_ID')) {
            $id = (string) constant('WPS_ANALYTICS_ID');
        }
        if ($id === '') {
            $id = (string) get_option('wps_analytics_id', '');
        }

        $id = strtoupper(trim((string) apply_filters('wps_analytics_id', $id)));

        // Accept only the two shapes we know how to emit.
        if (preg_match('/^GTM-[A-Z0-9]{4,12}$/', $id) === 1) {
            return $id;
        }
        if (preg_match('/^G-[A-Z0-9]{4,12}$/', $id) === 1) {
            return $id;
        }
        return '';
    }
}

if (!function_exists('wps_analytics_type')) {
    /**
     * 'gtm' | 'ga4' | '' — the integration implied by the ID's prefix.
     */
    function wps_analytics_type(): string
    {
        $id = wps_analytics_id();
        if ($id === '') {
            return '';
        }
        return str_starts_with($id, 'GTM-') ? 'gtm' : 'ga4';
    }
}

if (!function_exists('wps_analytics_enabled')) {
    /**
     * Whether the tag should print for the current request.
     *
     * Off in wp-admin and for logged-in administrators by default — internal
     * traffic shouldn't pollute the data. Filter `wps_analytics_enabled` to
     * change the policy (e.g. measure logged-in users, or force-disable in a
     * staging environment).
     */
    function wps_analytics_enabled(): bool
    {
        $enabled = !is_admin() && !(is_user_logged_in() && current_user_can('manage_options'));

        return (bool) apply_filters('wps_analytics_enabled', $enabled);
    }
}

if (!function_exists('wps_analytics_consent_defaults')) {
    /**
     * Google Consent Mode v2 default state — denied across the board until a
     * consent layer grants it. Filter `wps_analytics_consent_defaults` to flip
     * individual grants (a consent plugin would set these to 'granted', or add
     * region-specific arrays). Values must be the strings 'granted'|'denied'.
     *
     * @return array<string,mixed>
     */
    function wps_analytics_consent_defaults(): array
    {
        $defaults = [
            'ad_storage'             => 'denied',
            'ad_user_data'           => 'denied',
            'ad_personalization'     => 'denied',
            'analytics_storage'      => 'denied',
            'functionality_storage'  => 'denied',
            'personalization_storage' => 'denied',
            'security_storage'       => 'granted',
        ];

        $consent = (array) apply_filters('wps_analytics_consent_defaults', $defaults);

        // Keep only string values so the JSON we print can't be malformed.
        return array_filter($consent, 'is_string');
    }
}

if (!function_exists('wps_analytics_consent_bootstrap')) {
    /**
     * Print the dataLayer + Consent Mode v2 default-denied bootstrap.
     *
     * Must run before any tag loader so gtag('consent','default',…) is the
     * first command on the queue. Shared by both the GTM and GA4 paths.
     */
    function wps_analytics_consent_bootstrap(): void
    {
        $consent = wps_analytics_consent_defaults();
        $json    = wp_json_encode($consent);
        if (!is_string($json)) {
            return;
        }
        ?>
<!-- Consent Mode v2 defaults -->
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent', 'default', <?php echo $json; // JSON-encoded grant map, safe in a <script> context ?>);
</script>
        <?php
    }
}

/* ── <head> output — consent bootstrap, then the tag loader ───────────────────
 * Priority 1: as early in <head> as the theme can get it, so the consent
 * default lands before any third-party tag the loader pulls in.
 */
add_action('wp_head', static function (): void {
    if (!wps_analytics_enabled()) {
        return;
    }
    $id   = wps_analytics_id();
    $type = wps_analytics_type();
    if ($id === '' || $type === '') {
        return;
    }

    wps_analytics_consent_bootstrap();

    if ($type === 'gtm') {
        ?>
<!-- Google Tag Manager -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
})(window,document,'script','dataLayer','<?php echo esc_js($id); ?>');</script>
<!-- End Google Tag Manager -->
        <?php
        return;
    }

    // GA4 (gtag.js).
    ?>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo esc_attr($id); ?>"></script>
<script>
gtag('js', new Date());
gtag('config', '<?php echo esc_js($id); ?>');
</script>
<!-- End Google tag -->
    <?php
}, 1);

/* ── <noscript> iframe — immediately after the opening <body> tag ─────────────
 * GTM only; GA4 has no <noscript> fallback. header.php is expected to call
 * wp_body_open().
 */
add_action('wp_body_open', static function (): void {
    if (!wps_analytics_enabled()) {
        return;
    }
    if (wps_analytics_type() !== 'gtm') {
        return;
    }
    printf(
        '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=%s" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>' . "\n",
        esc_attr(wps_analytics_id())
    );
});
