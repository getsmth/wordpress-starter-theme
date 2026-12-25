<?php
/**
 * WebP pipeline — generates .webp companions for every attachment + size
 * variant (originals AND WP-generated thumbnails) and serves them via a
 * <picture> wrapper on wp_get_attachment_image() output so browsers pick the
 * smaller asset automatically.
 *
 * Why GD-only: shared hosting (Hostinger etc.) ships GD with WebP support;
 * Imagick isn't guaranteed. WP's wp_get_image_editor() picks whichever is
 * available, so we go through that abstraction.
 *
 * Lifecycle:
 *   - new upload  → wp_generate_attachment_metadata → wps_webp_convert_set()
 *   - backfill    → `wp wps:convert-webp` CLI command
 *   - render      → wp_get_attachment_image + the_content filters wrap <img>
 *
 * Tune via constants below or filter wps_webp_quality.
 */

defined('ABSPATH') || exit;

if (!defined('WPS_WEBP_QUALITY')) {
    // q88 default — favours image fidelity over aggressive compression.
    define('WPS_WEBP_QUALITY', 88);
}

if (!defined('WPS_WEBP_SOURCE_MIMES')) {
    define('WPS_WEBP_SOURCE_MIMES', 'image/jpeg,image/png');
}

/**
 * @return list<string>
 */
function wps_webp_source_mimes(): array {
    return array_values(array_filter(array_map('trim', explode(',', WPS_WEBP_SOURCE_MIMES))));
}

function wps_webp_quality(): int {
    return (int) apply_filters('wps_webp_quality', WPS_WEBP_QUALITY);
}

function wps_webp_companion_path(string $path): string {
    return preg_replace('/\.(jpe?g|png)$/i', '.webp', $path) ?? $path;
}

function wps_webp_companion_url(string $url): string {
    return preg_replace('/\.(jpe?g|png)(\?.*)?$/i', '.webp$2', $url) ?? $url;
}

/**
 * Convert one image. No-op if companion exists or MIME isn't supported.
 */
function wps_webp_convert_one(string $src_path): bool {
    if (!file_exists($src_path)) {
        return false;
    }
    $mime = (string) wp_check_filetype($src_path)['type'];
    if (!in_array($mime, wps_webp_source_mimes(), true)) {
        return false;
    }

    $dest = wps_webp_companion_path($src_path);
    if (file_exists($dest)) {
        return true;
    }

    $editor = wp_get_image_editor($src_path);
    if (is_wp_error($editor)) {
        error_log("wps_webp: editor load failed for {$src_path}: " . $editor->get_error_message());
        return false;
    }
    $editor->set_quality(wps_webp_quality());
    $saved = $editor->save($dest, 'image/webp');
    if (is_wp_error($saved)) {
        error_log("wps_webp: save failed for {$dest}: " . $saved->get_error_message());
        return false;
    }
    return true;
}

/**
 * Convert an attachment's original + every registered size to .webp.
 *
 * @return array{ok:int,skip:int,paths:string[]}
 */
function wps_webp_convert_set(int $attachment_id): array {
    $stats = ['ok' => 0, 'skip' => 0, 'paths' => []];

    $original = get_attached_file($attachment_id);
    if (!$original) {
        return $stats;
    }

    $candidates = [$original];

    $metadata = wp_get_attachment_metadata($attachment_id);
    if (is_array($metadata) && !empty($metadata['file'])) {
        $upload_dir = wp_upload_dir();
        $base_dir   = trailingslashit($upload_dir['basedir']) . dirname($metadata['file']);
        if (!empty($metadata['sizes'])) {
            foreach ($metadata['sizes'] as $size_info) {
                if (!empty($size_info['file'])) {
                    $candidates[] = trailingslashit($base_dir) . $size_info['file'];
                }
            }
        }
    }

    foreach (array_unique($candidates) as $path) {
        if (wps_webp_convert_one($path)) {
            $stats['ok']++;
            $stats['paths'][] = $path;
        } else {
            $stats['skip']++;
        }
    }

    return $stats;
}

/**
 * Build a CSS `background-image:` declaration with WebP-preferred image-set()
 * + a plain JPG/PNG fallback. Use this everywhere a template emits inline
 * `style="background-image:url(...)"`.
 *
 * Output is a triple progressive declaration — last understood wins:
 *   background-image: url('original.jpg');
 *   background-image: -webkit-image-set(url('original.webp') 1x, url('original.jpg') 1x);
 *   background-image: image-set(url('original.webp') type('image/webp'), url('original.jpg') type('image/jpeg'));
 */
function wps_bg_image_style(string $url): string {
    if ($url === '') return '';

    if (!preg_match('/\.(jpe?g|png)(\?.*)?$/i', $url)) {
        return 'background-image: url(' . esc_url($url) . ');';
    }

    // Only emit image-set() if the .webp companion is on disk — otherwise the
    // browser 404s the .webp and re-fetches the fallback (wasted round trip).
    $upload_dir = wp_upload_dir();
    $has_webp = false;
    if (strpos($url, $upload_dir['baseurl']) === 0) {
        $abs = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $url);
        $has_webp = file_exists(wps_webp_companion_path($abs));
    }

    if (!$has_webp) {
        return 'background-image: url(' . esc_url($url) . ');';
    }

    $jpg_url  = esc_url($url);
    $webp_url = esc_url(wps_webp_companion_url($url));

    return
        "background-image: url({$jpg_url});" .
        "background-image: -webkit-image-set(url({$webp_url}) 1x, url({$jpg_url}) 1x);" .
        "background-image: image-set(url({$webp_url}) type('image/webp'), url({$jpg_url}) type('image/jpeg'));";
}

/**
 * the_content filter — wrap editorial <img src=jpg/png> in a <picture> with
 * the .webp companion when present.
 */
function wps_webp_filter_content(string $html): string {
    if (stripos($html, '<img') === false) return $html;

    $upload_dir = wp_upload_dir();
    $base_url   = $upload_dir['baseurl'];
    $base_dir   = $upload_dir['basedir'];

    // Only inspect for an enclosing <picture> when the content actually has one;
    // the common case (no manual <picture> in the editor) skips the look-behind.
    // When we do look behind, a monotonic cursor replaces the old per-image
    // strpos($html, ...) full-buffer rescan (was O(images x length), and it
    // mis-resolved duplicate identical <img> tags to the first offset).
    $has_picture = stripos($html, '<picture') !== false;
    $cursor      = 0;

    return (string) preg_replace_callback(
        '/<img\b[^>]*\bsrc=["\']([^"\']+\.(?:jpe?g|png))(?:\?[^"\']*)?["\'][^>]*>/i',
        static function ($m) use ($html, $base_url, $base_dir, $has_picture, &$cursor) {
            $img_html = $m[0];
            $src      = $m[1];
            if (strpos($src, $base_url) !== 0) return $img_html;

            if ($has_picture) {
                $pos = strpos($html, $img_html, $cursor);
                if ($pos !== false) {
                    $cursor = $pos + strlen($img_html);
                    if ($pos >= 100) {
                        $window = substr($html, max(0, $pos - 200), 200);
                        if (stripos($window, '<picture') !== false && stripos($window, '</picture') === false) {
                            return $img_html;
                        }
                    }
                }
            }

            $abs  = str_replace($base_url, $base_dir, $src);
            $webp = wps_webp_companion_path($abs);
            if (!file_exists($webp)) return $img_html;
            $webp_url = wps_webp_companion_url($src);
            return '<picture><source srcset="' . esc_attr($webp_url) . '" type="image/webp">' . $img_html . '</picture>';
        },
        $html
    );
}
add_filter('the_content', 'wps_webp_filter_content', 20);

add_filter('wp_generate_attachment_metadata', function ($metadata, $attachment_id) {
    wps_webp_convert_set((int) $attachment_id);
    return $metadata;
}, 99, 2);

/**
 * Wrap wp_get_attachment_image output in <picture> with parallel WebP srcset.
 */
add_filter('wp_get_attachment_image', function ($html, $attachment_id, $size) {
    if (stripos($html, '<picture') !== false) {
        return $html;
    }
    if (!preg_match('/\bsrc=["\']([^"\']+\.(?:jpe?g|png))(?:\?[^"\']*)?["\']/i', $html, $m)) {
        return $html;
    }
    $src_url = $m[1];

    $upload_dir = wp_upload_dir();
    if (strpos($src_url, $upload_dir['baseurl']) !== 0) {
        return $html;
    }
    $abs_path   = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $src_url);
    $webp_path  = wps_webp_companion_path($abs_path);
    if (!file_exists($webp_path)) {
        return $html;
    }
    $webp_url = wps_webp_companion_url($src_url);

    $webp_srcset = '';
    if (preg_match('/\bsrcset=["\']([^"\']+)["\']/i', $html, $sm)) {
        $parts = array_map('trim', explode(',', $sm[1]));
        $webp_parts = [];
        foreach ($parts as $part) {
            $bits = preg_split('/\s+/', $part, 2);
            if ($bits === false || count($bits) < 2) continue;
            [$u, $w] = $bits;
            $u_path = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $u);
            if (file_exists(wps_webp_companion_path($u_path))) {
                $webp_parts[] = wps_webp_companion_url($u) . ' ' . $w;
            }
        }
        if ($webp_parts) {
            $webp_srcset = ' srcset="' . esc_attr(implode(', ', $webp_parts)) . '"';
        }
    }
    $sizes_attr = '';
    if (preg_match('/\bsizes=["\']([^"\']+)["\']/i', $html, $zm)) {
        $sizes_attr = ' sizes="' . esc_attr($zm[1]) . '"';
    }

    $source = $webp_srcset
        ? '<source' . $sizes_attr . $webp_srcset . ' type="image/webp">'
        : '<source srcset="' . esc_attr($webp_url) . '" type="image/webp">';

    return '<picture>' . $source . $html . '</picture>';
}, 10, 3);

/**
 * WP-CLI: `wp wps:convert-webp [--id=N] [--dry-run]`
 * Backfill .webp companions for existing attachments.
 */
if (defined('WP_CLI') && WP_CLI && class_exists('\WP_CLI')) {
    $cli = '\WP_CLI';
    $cli::add_command('wps:convert-webp', function ($args, $assoc_args) use ($cli): void {
        $ids = [];
        if (!empty($assoc_args['id'])) {
            $ids[] = (int) $assoc_args['id'];
        } else {
            $q = new WP_Query([
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'posts_per_page' => -1,
                'post_mime_type' => wps_webp_source_mimes(),
                'fields'         => 'ids',
                'no_found_rows'  => true,
            ]);
            $ids = $q->posts;
        }

        $dry = !empty($assoc_args['dry-run']);
        $tot = ['ok' => 0, 'skip' => 0, 'attachments' => 0];

        foreach ($ids as $post) {
            $pid = $post instanceof WP_Post ? $post->ID : (int) $post;
            $tot['attachments']++;
            if ($dry) {
                $cli::line("[dry] would convert attachment #{$pid}");
                continue;
            }
            $stats = wps_webp_convert_set($pid);
            $tot['ok']   += $stats['ok'];
            $tot['skip'] += $stats['skip'];
            $cli::line(sprintf('#%-4d ok=%-3d skip=%-3d', $pid, $stats['ok'], $stats['skip']));
        }

        $cli::success(sprintf(
            '%s — %d attachment(s), %d file(s) written, %d skipped',
            $dry ? 'dry-run complete' : 'backfill complete',
            $tot['attachments'], $tot['ok'], $tot['skip']
        ));
    });
}
