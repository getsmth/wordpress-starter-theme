<?php
/**
 * i18n-router — OPTIONAL path-prefix language router (e.g. /ua/…, /en/…).
 *
 * Plugin-free, no-op by default. Public URLs carry a language prefix
 * (/ua/… → internal code `uk`, /en/… → `en`). WordPress core knows nothing
 * about the prefix: the early bootstrap strips it from REQUEST_URI before WP
 * parses the request, and the original URI is restored right after parsing
 * (`parse_request`) so redirect_canonical/pagination compare against the real
 * browser URL (no redirect loops).
 *
 * INERT UNLESS CONFIGURED. Every hook below returns early (a true no-op) until
 * at least TWO languages are registered via the `wps_i18n_langs` filter, so a
 * default starter pays nothing for including this file. It has no dependency on
 * Polylang or any other translation plugin.
 *
 * ── ENABLING (wp-config.php or a small mu-plugin / inc module) ───────────────
 *   add_filter('wps_i18n_langs', function (array $langs): array {
 *       return [
 *           'uk' => ['prefix' => 'ua', 'locale' => 'uk',    'html' => 'uk'],
 *           'en' => ['prefix' => 'en', 'locale' => 'en_US', 'html' => 'en'],
 *       ];
 *   });
 *   // The FIRST entry is the default language.
 *
 * Each entry maps an internal language CODE to:
 *   - 'prefix' : the public URL path segment (e.g. 'ua')   [required]
 *   - 'locale' : the WordPress locale for the `locale` filter / .mo lookup
 *                (defaults to the code itself)             [optional]
 *   - 'html'   : the <html lang> attribute value
 *                (defaults to the code itself)             [optional]
 *
 * Other filters:
 *   - `wps_i18n_default_lang`   : override the default language code.
 *   - `wps_i18n_cookie_name`    : the persistence cookie name (default 'wps-lang').
 *   - `wps_i18n_system_paths`   : path-prefix slugs that NEVER carry a language
 *                                 prefix (system namespaces, sitemaps, a custom
 *                                 login slug, etc.). Filterable string array.
 *
 * NOTE: This router only handles URL/locale switching. Per-post content
 * translation is intentionally out of scope — wire a translation plugin or a
 * project-specific bridge if you need translated titles/content/excerpts.
 */
defined('ABSPATH') || exit;

if (!function_exists('wps_i18n_langs')) {
    /**
     * The configured language map: internal code => ['prefix','locale','html'].
     * Empty / single-entry by default, which keeps the whole router inert.
     *
     * @return array<string,array{prefix:string,locale:string,html:string}>
     */
    function wps_i18n_langs(): array {
        static $langs = null;
        if ($langs !== null) {
            return $langs;
        }

        $raw = apply_filters('wps_i18n_langs', []);
        $out = [];
        if (is_array($raw)) {
            foreach ($raw as $code => $cfg) {
                if (!is_string($code) || $code === '' || !is_array($cfg)) {
                    continue;
                }
                $prefix = isset($cfg['prefix']) && is_string($cfg['prefix']) ? trim($cfg['prefix'], '/') : '';
                if ($prefix === '') {
                    continue; // a prefix is mandatory — without it there is no route.
                }
                $out[$code] = [
                    'prefix' => $prefix,
                    'locale' => isset($cfg['locale']) && is_string($cfg['locale']) && $cfg['locale'] !== '' ? $cfg['locale'] : $code,
                    'html'   => isset($cfg['html']) && is_string($cfg['html']) && $cfg['html'] !== '' ? $cfg['html'] : $code,
                ];
            }
        }

        return $langs = $out;
    }
}

if (!function_exists('wps_i18n_active')) {
    /**
     * Whether the router is configured (>= 2 languages). When false, every
     * hook short-circuits and the theme behaves as if this file were absent.
     */
    function wps_i18n_active(): bool {
        return count(wps_i18n_langs()) >= 2;
    }
}

if (!function_exists('wps_i18n_default_lang')) {
    /**
     * The default internal language code — the first registered entry, unless
     * overridden via `wps_i18n_default_lang`.
     */
    function wps_i18n_default_lang(): string {
        $langs = wps_i18n_langs();
        if ($langs === []) {
            return '';
        }
        $first    = (string) array_key_first($langs);
        $filtered = apply_filters('wps_i18n_default_lang', $first);
        return is_string($filtered) && isset($langs[$filtered]) ? $filtered : $first;
    }
}

if (!function_exists('wps_i18n_cookie_name')) {
    /** Name of the language-persistence cookie. */
    function wps_i18n_cookie_name(): string {
        $name = apply_filters('wps_i18n_cookie_name', 'wps-lang');
        return is_string($name) && $name !== '' ? $name : 'wps-lang';
    }
}

if (!function_exists('wps_i18n_prefix_regex')) {
    /**
     * A `prefix1|prefix2|…` alternation of every configured public prefix,
     * escaped for use inside a `#…#` pattern. Empty string when inert.
     */
    function wps_i18n_prefix_regex(): string {
        static $regex = null;
        if ($regex !== null) {
            return $regex;
        }
        $prefixes = [];
        foreach (wps_i18n_langs() as $cfg) {
            $prefixes[] = preg_quote($cfg['prefix'], '#');
        }
        return $regex = implode('|', $prefixes);
    }
}

if (!function_exists('wps_i18n_prefix_to_code')) {
    /** Resolve a public path prefix (e.g. 'ua') back to its internal code. */
    function wps_i18n_prefix_to_code(string $prefix): ?string {
        foreach (wps_i18n_langs() as $code => $cfg) {
            if ($cfg['prefix'] === $prefix) {
                return $code;
            }
        }
        return null;
    }
}

if (!function_exists('wps_i18n_system_paths_regex')) {
    /**
     * The path-prefix alternation for system namespaces that must NEVER be
     * language-prefixed (admin, REST, assets, cron, sitemaps, a custom login
     * slug, …). Filterable via `wps_i18n_system_paths` as a slug array; each
     * entry is treated as a literal path segment (regex-escaped). Supports a
     * trailing `*` wildcard for grouped namespaces (e.g. `wp-*`).
     */
    function wps_i18n_system_paths_regex(): string {
        static $regex = null;
        if ($regex !== null) {
            return $regex;
        }

        $defaults = [
            'wp-*',        // wp-admin, wp-json, wp-login.php, wp-content, wp-includes, wp-cron.php, wp-sitemap…
            'xmlrpc.php',
            'sitemap',     // *.xml sitemaps served off /sitemap*
            'robots.txt',
            'favicon.ico',
        ];
        $slugs = apply_filters('wps_i18n_system_paths', $defaults);
        if (!is_array($slugs)) {
            $slugs = $defaults;
        }

        $parts = [];
        foreach ($slugs as $slug) {
            if (!is_string($slug) || $slug === '') {
                continue;
            }
            $slug = ltrim($slug, '/');
            if (str_ends_with($slug, '*')) {
                // Prefix-match group: `wp-*` → `wp-[^/]*`.
                $parts[] = preg_quote(substr($slug, 0, -1), '#') . '[^/]*';
            } else {
                $parts[] = preg_quote($slug, '#');
            }
        }

        return $regex = implode('|', $parts);
    }
}

if (!function_exists('wps_i18n_is_system_path')) {
    /** Whether a request path falls inside a system namespace (no prefixing). */
    function wps_i18n_is_system_path(string $path): bool {
        $regex = wps_i18n_system_paths_regex();
        if ($regex === '') {
            return false;
        }
        return (bool) preg_match('#^/(' . $regex . ')(/|$|\.)#', $path);
    }
}

if (!function_exists('wps_i18n_request_state')) {
    /**
     * Router state shared between the early bootstrap and later hooks:
     * which prefix the browser URL carried (null = bare URL) + the original
     * REQUEST_URI to restore after WP has parsed the stripped one.
     *
     * @param array{prefix_lang:?string,orig_uri:?string}|null $set
     * @return array{prefix_lang:?string,orig_uri:?string}
     */
    function wps_i18n_request_state(?array $set = null): array {
        static $state = ['prefix_lang' => null, 'orig_uri' => null];
        if ($set !== null) {
            $state = $set;
        }
        return $state;
    }
}

if (!function_exists('wps_i18n_bootstrap_path')) {
    /**
     * Strip the /<prefix> segment from REQUEST_URI before WP routing sees it.
     * Runs at theme load (before init / parse_request). System namespaces never
     * carry a prefix and are left alone.
     */
    function wps_i18n_bootstrap_path(): void {
        if (!wps_i18n_active()) {
            return;
        }
        if (PHP_SAPI === 'cli' || defined('WP_CLI')) {
            return;
        }
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if ($uri === '') {
            return;
        }
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?? '');
        if (wps_i18n_is_system_path($path)) {
            return;
        }

        $regex = wps_i18n_prefix_regex();
        if ($regex === '' || !preg_match('#^/(' . $regex . ')(/|$)#', $path, $m)) {
            return;
        }
        $code = wps_i18n_prefix_to_code($m[1]);
        if ($code === null) {
            return;
        }

        $stripped = substr($path, strlen('/' . $m[1]));
        $stripped = $stripped === '' ? '/' : $stripped;
        $query    = (string) (parse_url($uri, PHP_URL_QUERY) ?? '');

        wps_i18n_request_state([
            'prefix_lang' => $code,
            'orig_uri'    => $uri,
        ]);
        $_SERVER['REQUEST_URI'] = $stripped . ($query !== '' ? '?' . $query : '');
    }
}
wps_i18n_bootstrap_path();

/**
 * Restore the original (prefixed) REQUEST_URI once WP has parsed the stripped
 * one — redirect_canonical, paginate_links and current-URL helpers must see
 * what the browser actually requested.
 */
add_action('parse_request', function (): void {
    if (!wps_i18n_active()) {
        return;
    }
    $state = wps_i18n_request_state();
    if ($state['orig_uri'] !== null) {
        $_SERVER['REQUEST_URI'] = $state['orig_uri'];
    }
}, 1);

if (!function_exists('wps_i18n_current_lang')) {
    /**
     * Resolve the active internal language code for the current request.
     * Pure read — no side effects. Cookie/query processing happens in `init`.
     *
     * Priority: path prefix → ?lang= query param → cookie → default.
     */
    function wps_i18n_current_lang(): string {
        static $resolved = null;
        if ($resolved !== null) {
            return $resolved;
        }
        if (!wps_i18n_active()) {
            return $resolved = wps_i18n_default_lang();
        }

        $langs     = wps_i18n_langs();
        $candidate = '';
        $state     = wps_i18n_request_state();
        if ($state['prefix_lang'] !== null) {
            $candidate = $state['prefix_lang'];
        } elseif (isset($_GET['lang']) && is_string($_GET['lang'])) {
            $candidate = strtolower(trim($_GET['lang']));
        } else {
            $cookie = wps_i18n_cookie_name();
            if (isset($_COOKIE[$cookie]) && is_string($_COOKIE[$cookie])) {
                $candidate = strtolower(trim($_COOKIE[$cookie]));
            }
        }

        return $resolved = isset($langs[$candidate]) ? $candidate : wps_i18n_default_lang();
    }
}

/**
 * Persist the active language to a long-lived cookie when the URL names one
 * (path prefix wins over legacy ?lang=). Runs early so subsequent filters see
 * the right locale.
 */
add_action('init', function (): void {
    if (!wps_i18n_active()) {
        return;
    }
    $langs     = wps_i18n_langs();
    $candidate = '';
    if (isset($_GET['lang']) && is_string($_GET['lang'])) {
        $candidate = strtolower(trim($_GET['lang']));
    }
    $prefix = wps_i18n_request_state()['prefix_lang'];
    if ($prefix !== null) {
        $candidate = $prefix;
    }
    if (!isset($langs[$candidate])) {
        return;
    }

    $cookie = wps_i18n_cookie_name();
    if (isset($_COOKIE[$cookie]) && $_COOKIE[$cookie] === $candidate) {
        return;
    }

    setcookie($cookie, $candidate, [
        'expires'  => time() + YEAR_IN_SECONDS,
        'path'     => '/',
        'samesite' => 'Lax',
        'secure'   => is_ssl(),
        'httponly' => false, // readable by JS so client-side code can react
    ]);
    $_COOKIE[$cookie] = $candidate;
}, 1);

/**
 * Canonical redirects for the prefix router:
 *   /?lang=en        -> /en/            (301 — legacy query param retired)
 *   /about/?lang=uk  -> /ua/about/      (301)
 *   /about/          -> /ua/about/      (302 — cookie/default decides, so temporary)
 *   /                -> /ua/ or /en/    (302)
 * Feeds, robots, sitemaps and system paths stay unprefixed.
 * Only GET/HEAD are redirected — POST targets must never lose their body.
 */
add_action('template_redirect', function (): void {
    if (!wps_i18n_active()) {
        return;
    }
    if (is_admin() || wp_doing_ajax()) {
        return;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return;
    }
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') {
        return;
    }
    if (is_robots() || is_favicon() || is_feed()) {
        return;
    }

    $langs  = wps_i18n_langs();
    $scheme = is_ssl() ? 'https' : 'http';
    $host   = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST'])
        ? (string) $_SERVER['HTTP_HOST']
        : (string) (parse_url((string) get_option('home'), PHP_URL_HOST) ?: 'localhost');
    $uri    = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $path   = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');
    $query  = [];
    parse_str((string) (parse_url($uri, PHP_URL_QUERY) ?? ''), $query);

    $state         = wps_i18n_request_state();
    $prefix_regex  = wps_i18n_prefix_regex();

    // Legacy ?lang=x → permanent redirect to the prefixed equivalent.
    if (isset($query['lang'])) {
        $target_lang = is_string($query['lang']) && isset($langs[$query['lang']])
            ? $query['lang']
            : wps_i18n_default_lang();
        unset($query['lang']);
        $bare = $prefix_regex !== '' ? (string) preg_replace('#^/(' . $prefix_regex . ')(?=/|$)#', '', $path) : $path;
        $bare = $bare === '' ? '/' : $bare;
        $target = $scheme . '://' . $host . '/' . $langs[$target_lang]['prefix'] . ($bare === '/' ? '/' : $bare);
        if ($query) {
            $target = add_query_arg(urlencode_deep($query), $target);
        }
        wp_safe_redirect($target, 301);
        exit;
    }

    // Bare front URLs route to the visitor's language (cookie or default).
    if ($state['prefix_lang'] === null) {
        if (wps_i18n_is_system_path($path) || preg_match('#\.xml$#', $path)) {
            return;
        }
        $target = $scheme . '://' . $host . '/' . $langs[wps_i18n_current_lang()]['prefix'] . ($path === '/' ? '/' : $path);
        if ($query) {
            $target = add_query_arg(urlencode_deep($query), $target);
        }
        wp_safe_redirect($target, 302);
        exit;
    }
}, 0);

/**
 * Prefix every front-end home_url()-derived link (permalinks, nav, search,
 * pagination bases) with the active language. System namespaces and
 * already-prefixed URLs pass through untouched. site_url() is NOT filtered, so
 * assets/admin/login internals are unaffected.
 *
 * @param mixed  $url
 * @param string $path
 * @return mixed
 */
add_filter('home_url', function ($url, $path = '') {
    if (!wps_i18n_active()) {
        return $url;
    }
    if (!is_string($url) || $url === '') {
        return $url;
    }
    // NOT before routing is done: WP::parse_request() derives $home_path from
    // home_url() and strips it off the request path with a boundary-less regex
    // — a /en prefix there eats the leading «en» of any slug (e.g.
    // enhanced → hanced → 404 on /en/…). Visitor-facing link prefixing all
    // happens during templating, after parse_request fires.
    if (!did_action('parse_request')) {
        return $url;
    }
    if (PHP_SAPI === 'cli' || defined('WP_CLI')) {
        return $url;
    }
    if (is_admin() && !wp_doing_ajax()) {
        return $url;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return $url;
    }

    $parts = wp_parse_url($url);
    if (empty($parts['host'])) {
        return $url;
    }
    $url_path     = isset($parts['path']) ? (string) $parts['path'] : '';
    $prefix_regex = wps_i18n_prefix_regex();
    if ($prefix_regex !== '' && preg_match('#^/(' . $prefix_regex . ')(/|$)#', $url_path)) {
        return $url;
    }
    if (wps_i18n_is_system_path($url_path)) {
        return $url;
    }

    $langs = wps_i18n_langs();
    $slug  = $langs[wps_i18n_current_lang()]['prefix'];
    $pos   = strpos($url, $parts['host']);
    if ($pos === false) {
        return $url;
    }
    $pos += strlen($parts['host']);
    if (!empty($parts['port'])) {
        $pos += strlen(':' . $parts['port']);
    }

    $rest = substr($url, $pos);
    // home_url() with no path returns the bare origin — append the prefix so
    // the common `home_url() . '/…'` concatenation pattern stays correct.
    if ($rest === '') {
        return $url . '/' . $slug;
    }
    if ($rest[0] !== '/') {
        return $url;
    }
    return substr($url, 0, $pos) . '/' . $slug . $rest;
}, 99, 2);

/**
 * Hook into WordPress locale resolution. Maps internal language codes to WP
 * locale codes. Filters `locale`, `theme_locale` and `determine_locale` so
 * __() in theme files resolves against the right .mo file. Admin is untouched.
 *
 * @param mixed $locale
 * @return mixed
 */
$wps_i18n_locale_filter = function ($locale) {
    if (!wps_i18n_active() || is_admin()) {
        return $locale;
    }
    $langs = wps_i18n_langs();
    $code  = wps_i18n_current_lang();
    return $langs[$code]['locale'] ?? $locale;
};
// Priority 999 so we win against other locale filters (e.g. multilingual plugins, which run at 10).
add_filter('locale',           $wps_i18n_locale_filter, 999);
add_filter('theme_locale',     $wps_i18n_locale_filter, 999);
add_filter('determine_locale', $wps_i18n_locale_filter, 999);

if (!function_exists('wps_i18n_reload_textdomain')) {
    /**
     * Force the theme textdomain to match wps_i18n_current_lang() after locale
     * switches mid-request (e.g. when ?lang= triggers an init-time cookie set
     * but the theme textdomain was already bound to the default language).
     * Without this, __() returns the original strings.
     *
     * Parses the MO file directly and pushes it into the global $l10n
     * container (what load_textdomain() does under the hood) so it survives a
     * multilingual plugin's `override_load_textdomain` short-circuit.
     */
    function wps_i18n_reload_textdomain(): void {
        if (!wps_i18n_active() || is_admin()) {
            return;
        }
        $langs  = wps_i18n_langs();
        $code   = wps_i18n_current_lang();
        $locale = $langs[$code]['locale'] ?? $code;
        $domain = 'wp-starter';

        global $l10n;
        $mofile = get_template_directory() . '/languages/' . $domain . '-' . $locale . '.mo';
        if (!file_exists($mofile)) {
            return;
        }
        if (!class_exists('MO')) {
            // ABSPATH + 'wp-includes' are WordPress runtime paths; spell out the
            // path so static analysers that don't know WPINC stay happy.
            require_once ABSPATH . 'wp-includes/pomo/mo.php';
        }
        $mo = new MO();
        if (!$mo->import_from_file($mofile)) {
            return;
        }
        if (isset($l10n[$domain]) && $l10n[$domain] instanceof \MO) {
            $mo->merge_with($l10n[$domain]);
        }
        $l10n[$domain] = $mo;
    }
}
add_action('init', 'wps_i18n_reload_textdomain', 99);
add_action('wp',   'wps_i18n_reload_textdomain', 1);

/**
 * Set the <html lang> attribute to match the active language.
 */
add_filter('language_attributes', function (string $output): string {
    if (!wps_i18n_active()) {
        return $output;
    }
    $langs = wps_i18n_langs();
    $code  = wps_i18n_current_lang();
    $html  = $langs[$code]['html'] ?? $code;
    return (string) preg_replace('/lang="[^"]*"/', 'lang="' . esc_attr($html) . '"', $output);
});

if (!function_exists('wps_i18n_switch_lang_url')) {
    /**
     * Build the URL that flips the current page to a target language: same path
     * and query, language prefix swapped. Built from $_SERVER (the original,
     * prefixed URI preserved in the router state) — deliberately NOT through
     * home_url(), which would re-add the *current* language.
     *
     * Useful for language-switcher templates:
     *   <a href="<?php echo esc_url(wps_i18n_switch_lang_url('en')); ?>">EN</a>
     */
    function wps_i18n_switch_lang_url(string $target_lang): string {
        $langs = wps_i18n_langs();
        if (!isset($langs[$target_lang])) {
            return home_url('/');
        }

        $state = wps_i18n_request_state();
        $uri   = (string) ($state['orig_uri'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $path  = (string) (parse_url($uri, PHP_URL_PATH) ?? '/');
        $query = [];
        parse_str((string) (parse_url($uri, PHP_URL_QUERY) ?? ''), $query);
        unset($query['lang']); // legacy param never survives a switch

        $prefix_regex = wps_i18n_prefix_regex();
        $bare = $prefix_regex !== '' ? (string) preg_replace('#^/(' . $prefix_regex . ')(?=/|$)#', '', $path) : $path;
        $bare = $bare === '' ? '/' : $bare;

        $scheme = is_ssl() ? 'https://' : 'http://';
        $host   = isset($_SERVER['HTTP_HOST']) && is_string($_SERVER['HTTP_HOST'])
            ? (string) $_SERVER['HTTP_HOST']
            : 'localhost';
        $url = $scheme . $host . '/' . $langs[$target_lang]['prefix'] . ($bare === '/' ? '/' : $bare);

        return $query ? add_query_arg(urlencode_deep($query), $url) : $url;
    }
}
