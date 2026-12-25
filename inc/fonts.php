<?php
/**
 * Fonts — self-hosted with a graceful CDN fallback.
 *
 * Self-hosting is preferred: no render-blocking third-party request, no privacy/
 * GDPR concern, and the above-the-fold faces are preloaded. If the woff2 files
 * are present in assets/fonts/ we emit <link rel=preload> + @font-face from there;
 * otherwise we fall back to the Google Fonts CDN so the theme still looks right
 * out of the box. Run `npm run fonts` (bin/vendor-fonts.sh) to vendor them.
 *
 * Default roster = the families referenced by the design tokens in
 * src/scss/main.scss (--font-heading / --font-body). Override per project with
 * the `wps_local_fonts` filter — and keep bin/vendor-fonts.sh's TARGETS in sync.
 */
defined('ABSPATH') || exit;

if (!function_exists('wps_local_fonts')) {
    /**
     * @return array<int,array{family:string,file:string,weight:string,style:string,stretch?:string,preload?:bool}>
     */
    function wps_local_fonts(): array {
        $fonts = [
            ['family' => 'Inter',      'file' => 'inter-variable.woff2',      'weight' => '400 700', 'style' => 'normal', 'preload' => true],
            ['family' => 'Montserrat', 'file' => 'montserrat-variable.woff2', 'weight' => '500 700', 'style' => 'normal', 'preload' => true],
        ];
        /** Override the font roster per project (must mirror bin/vendor-fonts.sh). */
        return (array) apply_filters('wps_local_fonts', $fonts);
    }
}

if (!function_exists('wps_fonts_cdn_url')) {
    /** CDN fallback stylesheet URL — used only until the woff2 are vendored. */
    function wps_fonts_cdn_url(): string {
        return (string) apply_filters(
            'wps_fonts_cdn_url',
            'https://fonts.googleapis.com/css2?family=Inter:wght@400..700&family=Montserrat:wght@500..700&display=swap'
        );
    }
}

/** True when every declared woff2 exists on disk (so we can self-host). */
function wps_fonts_are_local(): bool {
    $dir = get_template_directory();
    foreach (wps_local_fonts() as $f) {
        if (!is_readable($dir . '/assets/fonts/' . $f['file'])) {
            return false;
        }
    }
    return wps_local_fonts() !== [];
}

add_action('wp_head', function (): void {
    $uri = get_template_directory_uri();

    if (wps_fonts_are_local()) {
        $css = '';
        foreach (wps_local_fonts() as $f) {
            $url = $uri . '/assets/fonts/' . $f['file'];
            // Preload only the flagged above-the-fold faces.
            if (!empty($f['preload'])) {
                printf('<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url($url));
            }
            $stretch = !empty($f['stretch']) ? "font-stretch:{$f['stretch']};" : '';
            $css    .= sprintf(
                "@font-face{font-family:'%s';src:url('%s') format('woff2');font-weight:%s;font-style:%s;font-display:swap;%s}",
                $f['family'],
                esc_url($url),
                $f['weight'],
                $f['style'],
                $stretch
            );
        }
        printf("<style id=\"wps-fonts\">%s</style>\n", $css);
        return;
    }

    // CDN fallback — keeps the theme looking right until fonts are vendored.
    $cdn = wps_fonts_cdn_url();
    if ($cdn !== '') {
        echo '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
        echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
        printf('<link rel="stylesheet" href="%s">' . "\n", esc_url($cdn));
    }
}, 1);
