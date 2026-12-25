<?php
/**
 * Multilingual scaffolding.
 *
 * Designed for Polylang Pro (~$99/yr — ACF Pro field translation, slug translation,
 * automatic translation). Works with Polylang Free for nav/UI strings; the Pro-only
 * features degrade gracefully (you'll just maintain ACF fields manually per language).
 *
 * Source of truth for current language (no plugin required):
 *   1. ?lang=xx query param  (also sets a cookie)
 *   2. wps-lang cookie
 *   3. WPS_LANG_DEFAULT
 *
 * When Polylang IS active, we defer to Polylang's own current_language()
 * resolution to avoid double-switching.
 */
defined('ABSPATH') || exit;

const WPS_LANG_COOKIE  = 'wps-lang';
const WPS_LANG_DEFAULT = 'en';
const WPS_LANGS        = ['en', 'uk']; // extend per project

if (!function_exists('wps_polylang_active')) {
    function wps_polylang_active(): bool {
        return function_exists('pll_current_language');
    }
}

/**
 * Resolve the active language. Cached per-request.
 */
if (!function_exists('wps_current_lang')) {
    function wps_current_lang(): string {
        static $resolved = null;
        if ($resolved !== null) {
            return $resolved;
        }
        $polylang = function_exists('pll_current_language');
        if ($polylang) {
            $pll = (string) pll_current_language('slug');
            if ($pll && in_array($pll, WPS_LANGS, true)) {
                return $resolved = $pll; // cache only Polylang's authoritative answer
            }
        }
        $candidate = '';
        if (isset($_GET['lang']) && is_string($_GET['lang'])) {
            $candidate = strtolower(trim($_GET['lang']));
        } elseif (isset($_COOKIE[WPS_LANG_COOKIE]) && is_string($_COOKIE[WPS_LANG_COOKIE])) {
            $candidate = strtolower(trim($_COOKIE[WPS_LANG_COOKIE]));
        }
        $fallback = in_array($candidate, WPS_LANGS, true) ? $candidate : WPS_LANG_DEFAULT;
        // When Polylang is active but hasn't resolved the language yet (content-
        // detection mode runs late, after a JIT-textdomain call may already have
        // invoked this), DON'T memoise the fallback — a later call must still pick
        // up Polylang's real slug. Only cache when Polylang isn't driving language.
        return $polylang ? $fallback : ($resolved = $fallback);
    }
}

/**
 * Persist ?lang= to a cookie. Skip when Polylang owns language resolution.
 */
add_action('init', function (): void {
    if (wps_polylang_active()) {
        return;
    }
    if (!isset($_GET['lang']) || !is_string($_GET['lang'])) {
        return;
    }
    $candidate = strtolower(trim($_GET['lang']));
    if (!in_array($candidate, WPS_LANGS, true)) {
        return;
    }
    setcookie(WPS_LANG_COOKIE, $candidate, [
        'expires'  => time() + YEAR_IN_SECONDS,
        'path'     => '/',
        'samesite' => 'Lax',
        'secure'   => is_ssl(),
        'httponly' => false,
    ]);
    $_COOKIE[WPS_LANG_COOKIE] = $candidate;
}, 1);

/**
 * Set <html lang="…"> from the resolved language.
 */
add_filter('language_attributes', function (string $output): string {
    $lang = wps_current_lang();
    return (string) preg_replace('/lang="[^"]*"/', 'lang="' . esc_attr($lang) . '"', $output);
});

/**
 * Frontend determine_locale — load the gettext catalog for the resolved
 * non-default language so theme strings translate even without Polylang
 * driving the locale. Admin keeps the user-profile locale (a lang cookie must
 * never flip the wp-admin UI). Polylang, when active, sets this itself; this
 * agrees with it and is the fallback when Polylang is off.
 */
add_filter('determine_locale', function (string $locale): string {
    if (is_admin()) {
        return $locale;
    }
    $lang = wps_current_lang();
    if ($lang === WPS_LANG_DEFAULT) {
        return $locale; // default language uses the site locale as-is
    }
    // Map a language slug → its WP locale. Override per project (e.g. uk-primary).
    $map = (array) apply_filters('wps_locale_map', ['uk' => 'uk', 'en' => 'en_US']);
    return isset($map[$lang]) && is_string($map[$lang]) ? $map[$lang] : $locale;
});

/**
 * Build a URL that flips the current page to a target language.
 * Polylang Pro provides its own pll_the_languages(); use this only without Polylang.
 */
if (!function_exists('wps_switch_lang_url')) {
    function wps_switch_lang_url(string $target_lang): string {
        if (!in_array($target_lang, WPS_LANGS, true)) {
            return home_url('/');
        }
        if (wps_polylang_active()) {
            // Prefer the current page's translation; fall back to the language home
            // so an untranslated page links somewhere valid instead of 404ing.
            // PLL()->links->get_translation_url() is core Polylang (Free) — the same
            // resolver its own switcher uses (posts, terms, archives, search, home).
            if (function_exists('PLL')) {
                $pll = PLL();
                if (is_object($pll) && isset($pll->links, $pll->model)) {
                    $links = $pll->links;
                    $model = $pll->model;
                    if (is_object($links) && is_object($model)
                        && method_exists($links, 'get_translation_url')
                        && method_exists($model, 'get_language')) {
                        $lang_obj = $model->get_language($target_lang);
                        if ($lang_obj) {
                            $url = $links->get_translation_url($lang_obj);
                            if (!empty($url)) {
                                return (string) $url;
                            }
                        }
                    }
                }
            }
            if (function_exists('pll_home_url')) {
                return (string) pll_home_url($target_lang);
            }
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $uri  = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $url  = (is_ssl() ? 'https://' : 'http://') . $host . $uri;
        return (string) add_query_arg('lang', $target_lang, $url);
    }
}

/**
 * Resolve a default-language page path (e.g. '/about/') to the CURRENT language's
 * permalink. Lets hardcoded nav/footer fallback links point a visitor at the
 * translation of a page instead of the canonical default-language URL. Falls back
 * to the given path when no translation exists, so a link never 404s.
 */
if (!function_exists('wps_localized_url')) {
    function wps_localized_url(string $path): string {
        $slug = trim((string) parse_url($path, PHP_URL_PATH), '/');
        if ($slug === '') {
            return function_exists('pll_home_url') ? (string) pll_home_url() : home_url('/');
        }
        $page = get_page_by_path($slug);
        if (!$page) {
            return home_url('/' . $slug . '/');
        }
        $id = (int) $page->ID;
        if (function_exists('pll_current_language') && function_exists('pll_get_post')) {
            $cur = (string) pll_current_language('slug');
            if ($cur !== '') {
                $tid = pll_get_post($id, $cur);
                if ($tid) {
                    $id = (int) $tid;
                }
            }
        }
        return get_permalink($id) ?: home_url('/' . $slug . '/');
    }
}

/**
 * Render an inline language switcher. Use in header/footer:
 *   <?php echo wps_lang_switcher(); ?>
 */
if (!function_exists('wps_lang_switcher')) {
    function wps_lang_switcher(): string {
        $langs = array_values(array_filter(
            (array) apply_filters('wps_languages', WPS_LANGS),
            'is_string'
        ));
        if (count($langs) < 2) {
            return '';
        }
        $current = wps_current_lang();
        $out = '<ul class="lang-switcher" role="list">';
        foreach ($langs as $lang) {
            $is_active = $lang === $current;
            $out .= sprintf(
                '<li class="lang-switcher__item%s"><a href="%s" hreflang="%s" %s>%s</a></li>',
                $is_active ? ' is-active' : '',
                esc_url(wps_switch_lang_url($lang)),
                esc_attr($lang),
                $is_active ? 'aria-current="page"' : '',
                esc_html(strtoupper($lang))
            );
        }
        $out .= '</ul>';
        return $out;
    }
}
