<?php
/**
 * Image helpers — resolve ACF/attachment values to URLs and safe <img> tags.
 */
defined('ABSPATH') || exit;

/**
 * Resolve any image field value (ACF array, attachment ID, or plain URL) to a URL.
 *
 * @param mixed $val
 */
if (!function_exists('wps_image_url')) {
    function wps_image_url(mixed $val, string $fallback = ''): string {
        if (is_array($val)) {
            return (string) ($val['url'] ?? $fallback);
        }
        if (is_numeric($val) && (int) $val > 0) {
            $url = wp_get_attachment_url((int) $val);
            return $url ?: $fallback;
        }
        return (string) ($val ?: $fallback);
    }
}

/**
 * Lazy-loaded, srcset-aware <img>. Prefer this over wps_image_url() when an
 * attachment ID is available — WP picks the right responsive variant.
 *
 * @param array<string,string|int> $attrs Extra/overriding HTML attributes.
 */
if (!function_exists('wps_image')) {
    /** @param array<string,string|int> $attrs Extra/overriding HTML attributes. */
    function wps_image(int $attachment_id, string $size = 'large', array $attrs = []): string {
        if (!$attachment_id) {
            return '';
        }
        // wp_get_attachment_image renders attribute values as strings; coerce so
        // numeric width/height (passed as ints by callers) serialize correctly.
        $attr = array_map(
            static fn ($v): string => (string) $v,
            array_merge(['loading' => 'lazy', 'decoding' => 'async'], $attrs)
        );
        return (string) wp_get_attachment_image($attachment_id, $size, false, $attr);
    }
}

/**
 * Resolve an ACF image-field value (ID or array) to an <img> tag.
 * Returns empty string when the field is empty.
 *
 * @param mixed                    $val
 * @param array<string,string|int> $attrs Extra/overriding HTML attributes.
 */
if (!function_exists('wps_acf_image')) {
    /** @param array<string,string|int> $attrs Extra/overriding HTML attributes. */
    function wps_acf_image(mixed $val, string $size = 'large', array $attrs = []): string {
        if (is_array($val) && !empty($val['ID'])) {
            return wps_image((int) $val['ID'], $size, $attrs);
        }
        if (is_numeric($val)) {
            return wps_image((int) $val, $size, $attrs);
        }
        if (is_array($val) && !empty($val['url'])) {
            // External URL fallback — wrap in a plain <img> without srcset.
            $alt = esc_attr($val['alt'] ?? '');
            $url = esc_url($val['url']);
            return '<img src="' . $url . '" alt="' . $alt . '" loading="lazy" decoding="async">';
        }
        return '';
    }
}

/**
 * Return the srcset URL for a given size, useful when constructing custom
 * <picture> sources outside wp_get_attachment_image().
 *
 * @param mixed $val
 */
if (!function_exists('wps_image_src')) {
    function wps_image_src(mixed $val, string $size = 'large'): string {
        $id = is_array($val) ? (int) ($val['ID'] ?? 0) : (int) $val;
        if (!$id) {
            return wps_image_url($val);
        }
        $src = wp_get_attachment_image_src($id, $size);
        return $src ? (string) $src[0] : '';
    }
}
