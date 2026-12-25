<?php
/**
 * Template helpers — small utilities used across blocks and page templates.
 */
defined('ABSPATH') || exit;

/**
 * Get an ACF field with a typed fallback. Survives ACF being deactivated.
 *
 * @param mixed $default
 * @return mixed
 */
if (!function_exists('wps_field')) {
    function wps_field(string $key, int|string|false $post_id = false, mixed $default = ''): mixed {
        if (!function_exists('get_field')) {
            return $default;
        }
        $value = get_field($key, $post_id);
        return ($value !== null && $value !== '' && $value !== false) ? $value : $default;
    }
}

/**
 * ACF sub-field accessor for use inside have_rows() loops, with a typed
 * fallback. Survives ACF being deactivated.
 *
 * @param mixed $default
 * @return mixed
 */
if (!function_exists('wps_sub')) {
    function wps_sub(string $key, mixed $default = ''): mixed {
        if (!function_exists('get_sub_field')) {
            return $default;
        }
        $value = get_sub_field($key);
        return ($value !== null && $value !== '' && $value !== false) ? $value : $default;
    }
}

/**
 * Render a SVG icon from /assets/icons/{name}.svg, sanitized through a wp_kses
 * SVG allowlist (wps_svg). Styleable with `currentColor`. Falls back to empty
 * string when the icon is missing (no fatal, no warning in templates). Exotic
 * SVG features outside the allowlist (mask/clipPath/filter/text) are filtered.
 *
 * @param array<string,string> $attrs extra attributes merged onto the root <svg>
 */
if (!function_exists('wps_icon')) {
    /** @param array<string,string> $attrs extra attributes merged onto the root <svg> */
    function wps_icon(string $name, array $attrs = []): string {
        $path = get_template_directory() . '/assets/icons/' . basename($name) . '.svg';
        if (!file_exists($path)) {
            return '';
        }
        $svg = (string) file_get_contents($path);
        if ($svg === '') {
            return '';
        }
        // Inject extra attributes onto the root <svg> tag.
        if ($attrs) {
            $extra = '';
            foreach ($attrs as $k => $v) {
                $extra .= ' ' . esc_attr($k) . '="' . esc_attr($v) . '"';
            }
            // Callback form: a '$' or '\' in an attr value must not be read as a
            // preg backreference in the replacement string.
            $svg = (string) preg_replace_callback('/<svg\b/', static fn (): string => '<svg' . $extra, $svg, 1);
        }
        return wps_svg($svg);
    }
}

/**
 * wp_kses allowlist permitting inline SVG markup — lets templates/editors output
 * vendor logos or icons without granting unfiltered_html. Cached.
 *
 * @return array<string,array<string,bool>>
 */
if (!function_exists('wps_svg_allowed')) {
    /** @return array<string,array<string,bool>> */
    function wps_svg_allowed(): array {
        static $allowed = null;
        if ($allowed !== null) {
            return $allowed;
        }
        $svg_attrs = [
            'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true,
            'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true,
            'stroke-linejoin' => true, 'stroke-miterlimit' => true, 'class' => true, 'role' => true,
            'aria-hidden' => true, 'aria-label' => true, 'focusable' => true, 'style' => true,
            'transform' => true, 'opacity' => true, 'preserveaspectratio' => true,
        ];
        $shape = $svg_attrs + [
            'd' => true, 'points' => true, 'x' => true, 'y' => true, 'x1' => true, 'x2' => true,
            'y1' => true, 'y2' => true, 'cx' => true, 'cy' => true, 'r' => true, 'rx' => true,
            'ry' => true, 'offset' => true, 'stop-color' => true, 'stop-opacity' => true,
            'gradientunits' => true, 'gradienttransform' => true, 'id' => true, 'fill-rule' => true,
            'clip-rule' => true, 'href' => true, 'xlink:href' => true,
        ];
        $allowed = [
            'svg' => $svg_attrs, 'g' => $shape, 'path' => $shape, 'circle' => $shape,
            'ellipse' => $shape, 'rect' => $shape, 'line' => $shape, 'polyline' => $shape,
            'polygon' => $shape, 'defs' => $shape, 'lineargradient' => $shape,
            'radialgradient' => $shape, 'stop' => $shape, 'use' => $shape, 'title' => [],
        ];
        return $allowed;
    }
}

/**
 * Sanitize untrusted inline SVG markup through the allowlist above.
 */
if (!function_exists('wps_svg')) {
    function wps_svg(string $markup): string {
        // wp_kses only protocol-filters attributes listed in wp_kses_uri_attributes()
        // — which includes 'href' but NOT 'xlink:href'. Register xlink:href for this
        // pass so a data:/javascript: value can't ride through <use xlink:href>.
        /**
         * @param string[] $attrs
         * @return string[]
         */
        $add = static function (array $attrs): array {
            $attrs[] = 'xlink:href';
            return $attrs;
        };
        add_filter('wp_kses_uri_attributes', $add);
        $clean = wp_kses($markup, wps_svg_allowed());
        remove_filter('wp_kses_uri_attributes', $add);
        return $clean;
    }
}

/**
 * Get all terms of a taxonomy attached to a post as comma-separated <span>s.
 */
if (!function_exists('wps_terms')) {
    function wps_terms(int $post_id, string $taxonomy, bool $linked = false): string {
        $terms = get_the_terms($post_id, $taxonomy);
        if (empty($terms) || is_wp_error($terms)) {
            return '';
        }
        $out = [];
        foreach ($terms as $term) {
            if ($linked) {
                $url = get_term_link($term);
                $out[] = is_wp_error($url)
                    ? '<span class="term">' . esc_html($term->name) . '</span>'
                    : '<a class="term" href="' . esc_url($url) . '">' . esc_html($term->name) . '</a>';
            } else {
                $out[] = '<span class="term">' . esc_html($term->name) . '</span>';
            }
        }
        return '<div class="terms">' . implode(', ', $out) . '</div>';
    }
}

/**
 * Print a contact email as a clickable link with anti-scrape encoding.
 * Use [contact-email] shortcode where possible; this helper is the PHP side.
 */
if (!function_exists('wps_email')) {
    function wps_email(string $email, string $label = ''): string {
        if (!is_email($email)) {
            return '';
        }
        $label = $label !== '' ? $label : antispambot($email);
        return '<a class="email" href="' . esc_url('mailto:' . antispambot($email, 1)) . '">' . esc_html($label) . '</a>';
    }
}

/**
 * Print a contact phone as a tel: link. Accepts free-form input, strips it
 * to digits + leading + for the href.
 */
if (!function_exists('wps_phone')) {
    function wps_phone(string $number, string $label = ''): string {
        $digits = preg_replace('/[^\d+]/', '', $number);
        if (!$digits) {
            return '';
        }
        $label = $label !== '' ? $label : $number;
        return '<a class="tel" href="' . esc_attr('tel:' . $digits) . '">' . esc_html($label) . '</a>';
    }
}

/**
 * Read a JSON file from /assets/data/{file}.json and return the decoded array.
 * Empty array on any error.
 *
 * @return array<mixed>
 */
if (!function_exists('wps_data')) {
    /** @return array<mixed> */
    function wps_data(string $name): array {
        $path = get_template_directory() . '/assets/data/' . basename($name) . '.json';
        if (!file_exists($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}

/* ── Block render context ────────────────────────────────────────────────── */

/**
 * Build the wrapper id + class attribute string for an ACF block render
 * template, from the block's anchor / className / align plus extra classes.
 * Lets every block's render template stay a one-liner wrapper:
 *
 *   <section<?= wps_block_attrs($block, 'hero', wps_scheme_classes()) ?>>
 *
 * @param array<string,mixed> $block The $block array ACF passes to the render template.
 * @param array<int,string>   $extra Extra classes, e.g. ['section--light'].
 * @return string ' id="…" class="…"' ready to print inside the wrapper tag.
 */
if (!function_exists('wps_block_attrs')) {
    /**
     * @param array<string,mixed> $block
     * @param array<int,string>   $extra
     */
    function wps_block_attrs(array $block, string $base, array $extra = []): string {
        $classes = array_filter(array_merge([$base], $extra));
        if (!empty($block['className'])) {
            $classes[] = (string) $block['className'];
        }
        if (!empty($block['align'])) {
            $classes[] = 'align' . (string) $block['align'];
        }
        $out = ' class="' . esc_attr(implode(' ', array_unique($classes))) . '"';
        if (!empty($block['anchor'])) {
            $out = ' id="' . esc_attr((string) $block['anchor']) . '"' . $out;
        }
        return $out;
    }
}

/**
 * Resolve a dark|light colour-scheme ACF select into modifier classes. Expects
 * a `color_scheme` field (override the name) returning 'dark'|'light'; emits the
 * `section--light` BEM modifier for light. Returns [] when the field is absent.
 *
 * @return array<int,string>
 */
if (!function_exists('wps_scheme_classes')) {
    /** @return array<int,string> */
    function wps_scheme_classes(string $field = 'color_scheme', string $default = 'dark'): array {
        return wps_field($field, false, $default) === 'light' ? ['section--light'] : [];
    }
}
