<?php
/**
 * Asset enqueueing — front-end + editor, via the Vite manifest.
 *
 * The theme's SCSS + JS are bundled by Vite (npm run build / npm run dev) into
 * assets/dist/ with content-hashed filenames + a manifest. inc/enqueue.php reads
 * the manifest so cache-busting is automatic across deploys (the hash is in the
 * filename → the registered version is the stable theme version). The JS bundle
 * is an ES module so a block can code-split a heavy lib with a dynamic import().
 *
 * assets/dist/ is build output (gitignored) — run the build before deploying;
 * CI builds it in the deploy workflow.
 *
 * wps_asset() (content-hash of a single file) is kept for STANDALONE assets that
 * are not part of the Vite bundle — e.g. the login stylesheet (inc/admin.php)
 * and self-hosted fonts.
 */
defined('ABSPATH') || exit;

if (!function_exists('wps_asset')) {
    /**
     * Version a standalone (non-bundled) theme file by content hash.
     *
     * @return array{string, string} [asset URL, version hash]
     */
    function wps_asset(string $rel): array {
        static $hash_cache = [];
        $dir = get_template_directory();
        $uri = get_template_directory_uri();
        $abs = "{$dir}/{$rel}";
        if (!isset($hash_cache[$abs])) {
            $hash_cache[$abs] = file_exists($abs)
                ? substr((string) md5_file($abs), 0, 8)
                : (string) wp_get_theme()->get('Version');
        }
        return ["{$uri}/{$rel}", $hash_cache[$abs]];
    }
}

if (!function_exists('wps_manifest')) {
    /**
     * The parsed Vite build manifest (entry → chunk metadata), or [] before the
     * first build. Vite 6 writes it to assets/dist/.vite/manifest.json; older
     * layouts used assets/dist/manifest.json — both are checked.
     *
     * @return array<string, array<string, mixed>>
     */
    function wps_manifest(): array {
        static $manifest = null;
        if ($manifest !== null) {
            return $manifest;
        }
        $dir = get_template_directory();
        foreach (['/assets/dist/.vite/manifest.json', '/assets/dist/manifest.json'] as $rel) {
            $abs = $dir . $rel;
            if (is_readable($abs)) {
                $decoded  = json_decode((string) file_get_contents($abs), true);
                $manifest = is_array($decoded) ? $decoded : [];
                return $manifest;
            }
        }
        return $manifest = [];
    }
}

if (!function_exists('wps_vite_entry')) {
    /**
     * Resolve a Vite entry to its built JS URL + the URLs of every CSS file the
     * entry (and its imported chunks) produce.
     *
     * @return array{js:string, css:array<int,string>}
     */
    function wps_vite_entry(string $entry = 'src/main.js'): array {
        $manifest = wps_manifest();
        $base     = get_template_directory_uri() . '/assets/dist/';
        $out      = ['js' => '', 'css' => []];
        if (!isset($manifest[$entry])) {
            return $out;
        }
        $chunk = $manifest[$entry];
        if (!empty($chunk['file'])) {
            $out['js'] = $base . ltrim((string) $chunk['file'], '/');
        }
        foreach ((array) ($chunk['css'] ?? []) as $css) {
            $out['css'][] = $base . ltrim((string) $css, '/');
        }
        return $out;
    }
}

add_action('wp_enqueue_scripts', function (): void {
    // Drop WP's bundled jQuery Migrate — perf drag with no benefit on a modern
    // theme. Re-enable per-project if a plugin requires it.
    if (!is_admin()) {
        wp_deregister_script('jquery-ui-datepicker');
    }

    $ver   = (string) wp_get_theme()->get('Version'); // filenames are hashed; ver is stable
    $entry = wps_vite_entry('src/main.js');

    foreach ($entry['css'] as $i => $href) {
        wp_enqueue_style('wp-starter' . ($i ? "-{$i}" : ''), $href, [], $ver);
    }

    if ($entry['js'] !== '') {
        wp_enqueue_script('wp-starter', $entry['js'], [], $ver, [
            'in_footer' => true,
            'strategy'  => 'defer',
        ]);
        wp_localize_script('wp-starter', 'wpStarter', [
            'ajaxUrl'  => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('wp_starter_nonce'),
            'themeUrl' => get_template_directory_uri(),
            'locale'   => get_locale(),
        ]);
    }
});

/** Load the Vite bundle as an ES module so import.meta + dynamic import() work. */
add_filter('script_loader_tag', function (string $tag, string $handle): string {
    if ($handle === 'wp-starter' || $handle === 'wp-starter-editor') {
        $tag = str_replace('<script ', '<script type="module" ', $tag);
    }
    return $tag;
}, 10, 2);

// Editor iframe — mirror the front-end bundle CSS into the block-editor canvas
// so block previews match the rendered page (the canvas is an <iframe>, so
// enqueue_block_assets is the hook that reaches it).
add_action('enqueue_block_assets', function (): void {
    if (!is_admin()) {
        return;
    }
    $ver = (string) wp_get_theme()->get('Version');
    foreach (wps_vite_entry('src/main.js')['css'] as $i => $href) {
        wp_enqueue_style('wp-starter-editor' . ($i ? "-{$i}" : ''), $href, [], $ver);
    }
});

// Editor JS — load the same Vite bundle in the block editor so JS-driven block
// previews (slider, before/after, marquee, stat counters, accordion) behave like
// the front end. main.js wires ACF's `render_block_preview` action to (re)init a
// block on every preview render + field edit. enqueue_block_editor_assets loads
// the script in the editor frame, where the ACF JS API (window.acf) lives; the
// passed preview element bridges into the canvas iframe. The bundle's front-end
// chrome (nav/modal/form) finds no matching DOM here and no-ops.
add_action('enqueue_block_editor_assets', function (): void {
    $entry = wps_vite_entry('src/main.js');
    if ($entry['js'] === '') {
        return;
    }
    $ver = (string) wp_get_theme()->get('Version');
    wp_enqueue_script('wp-starter-editor', $entry['js'], [], $ver, ['in_footer' => true]);
});

// jQuery Migrate removal at registration time.
add_action('wp_default_scripts', function ($scripts): void {
    if (!is_admin() && !empty($scripts->registered['jquery'])) {
        $deps = $scripts->registered['jquery']->deps;
        $scripts->registered['jquery']->deps = array_diff($deps, ['jquery-migrate']);
    }
});
