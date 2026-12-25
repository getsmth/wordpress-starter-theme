<?php
declare(strict_types=1);
/*
 * Plugin Name: WPS Ops — Regenerate Thumbs (persistent, token-gated)
 * Description: Re-runs WP's image-subsize generation for every image attachment
 *              + triggers wps_webp_convert_set() so each size has a .webp
 *              companion. Fixes the case where attachments imported pre-webp-
 *              pipeline (or via a path that skipped subsize generation) have
 *              missing /uploads/YYYY/MM/post-NNN-1024xNNN.{jpg,webp} variants
 *              that browser srcset pickers then 404 on.
 *
 *              On hosts with FTP-only / no-SSH access we can't run
 *              `wp media regenerate` directly. This mu-plugin gives us a
 *              browser-triggered equivalent that's safe to re-run.
 *
 * Trigger: GET https://<stage>/?wps-regenerate-thumbs=1
 *          Header: X-WPS-Ops-Token: <STARTER_OPS_TOKEN>
 *
 *          Optional: &batch=200 (default 200) — number of attachments per run.
 *          Optional: &offset=N (default 0) — skip the first N attachments.
 *          Returns plain text with progress summary + next-offset hint.
 *
 * Concurrency: file lock at uploads/wps-regen/running.lock blocks parallel runs.
 * Stale locks (>15 min) reclaimed automatically.
 */

if (!defined('ABSPATH')) return;

if (!class_exists('WPS_Regenerate_Thumbs')):

final class WPS_Regenerate_Thumbs {

    public static function paths(): array {
        $dir = WP_CONTENT_DIR . '/uploads/wps-regen';
        return [
            'dir'    => $dir,
            'log'    => $dir . '/log.txt',
            'lock'   => $dir . '/running.lock',
            'status' => $dir . '/status.json',
        ];
    }

    public static function maybe_run(): void {
        if (!isset($_GET['wps-regenerate-thumbs'])) return;

        // Shared ops auth: unconfigured token → invisible (return); bad token → 403+exit.
        if (!wps_ops_gate()) return;

        $p = self::paths();
        @mkdir($p['dir'], 0755, true);

        if (file_exists($p['lock']) && (time() - filemtime($p['lock'])) < 900) {
            self::respond("Already running (lock at {$p['lock']}). Wait or delete the lock file.");
        }
        @file_put_contents($p['lock'], (string) time());

        @set_time_limit(600);
        @ignore_user_abort(true);
        @ini_set('memory_limit', '512M');

        $batch  = max(1, min(500, (int) ($_GET['batch']  ?? 200)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));

        @file_put_contents(
            $p['log'],
            "=== Run " . gmdate('Y-m-d H:i:s') . " UTC — offset={$offset} batch={$batch} ===\n"
        );

        $stats = ['attachments' => 0, 'sizes_ok' => 0, 'sizes_skip' => 0, 'webp_ok' => 0, 'webp_skip' => 0, 'errors' => []];

        try {
            self::do_regenerate($p, $offset, $batch, $stats);
        } catch (\Throwable $e) {
            self::log($p['log'], "FATAL: " . $e->getMessage());
            @unlink($p['lock']);
            self::respond("FATAL: " . $e->getMessage() . "\n\n" . @file_get_contents($p['log']));
        }

        @unlink($p['lock']);
        @file_put_contents(
            $p['status'],
            (string) wp_json_encode([
                'last_run' => gmdate('c'),
                'offset'   => $offset,
                'batch'    => $batch,
                'stats'    => $stats,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        if (function_exists('wp_cache_flush')) wp_cache_flush();
        // Generic cache-purge hook — wire up your host/plugin's purge here.
        do_action('wps_ops_purge_cache');

        $log_tail = @file_get_contents($p['log']) ?: '';
        $next_off = $offset + $stats['attachments'];
        $next_url = add_query_arg([
            'wps-regenerate-thumbs' => 1,
            'batch'                 => $batch,
            'offset'                => $next_off,
        ], home_url('/'));

        self::respond(
            "SUCCESS\n" .
            "Processed: {$stats['attachments']} attachments (offset {$offset}, batch {$batch})\n" .
            "  Subsizes: ok={$stats['sizes_ok']}, skip={$stats['sizes_skip']}\n" .
            "  WebP:     ok={$stats['webp_ok']}, skip={$stats['webp_skip']}\n" .
            "  Errors:   " . count($stats['errors']) . "\n\n" .
            "Next batch: {$next_url}\n\n" .
            "=== Log ===\n" . $log_tail
        );
    }

    private static function do_regenerate(array $p, int $offset, int $batch, array &$stats): void {
        // wp_create_image_subsizes() + wp_generate_attachment_metadata() live
        // in wp-admin/includes/image.php which isn't auto-loaded on the
        // frontend. Pull it in once before the loop.
        if (!function_exists('wp_create_image_subsizes')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }

        $ids = get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => ['image/jpeg', 'image/png'],
            'fields'         => 'ids',
            'posts_per_page' => $batch,
            'offset'         => $offset,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]);

        foreach ($ids as $id) {
            $id = (int) $id;
            $stats['attachments']++;

            $file = get_attached_file($id);
            if (!$file || !file_exists($file)) {
                $stats['errors'][] = "#{$id}: original file missing";
                self::log($p['log'], "#{$id}: SKIP (original missing)");
                continue;
            }

            // wp_create_image_subsizes() walks every registered intermediate
            // size for the attachment, generates missing files, and updates
            // _wp_attachment_metadata. Safe to re-run — it skips sizes that
            // already exist on disk.
            $meta = wp_create_image_subsizes($file, $id);
            if (is_wp_error($meta)) {
                $stats['errors'][] = "#{$id}: " . $meta->get_error_message();
                self::log($p['log'], "#{$id}: FAIL " . $meta->get_error_message());
                continue;
            }

            $size_count = is_array($meta) && !empty($meta['sizes']) ? count($meta['sizes']) : 0;
            $stats['sizes_ok'] += $size_count;

            // Trigger the theme's WebP companion generator if available.
            // wp-starter ships inc/webp-pipeline.php with wps_webp_convert_set()
            // (an array {ok, skip, paths} per attachment). Guarded so the webp
            // step is skipped gracefully when the theme's webp pipeline isn't
            // loaded. NOTE TO INTEGRATOR: confirm this is the real function name
            // in your inc/webp-pipeline.php — rename here if it differs.
            $webp_ok = 0;
            if (function_exists('wps_webp_convert_set')) {
                $webp = wps_webp_convert_set($id);
                $webp_ok = (int) ($webp['ok'] ?? 0);
                $stats['webp_ok']   += $webp_ok;
                $stats['webp_skip'] += (int) ($webp['skip'] ?? 0);
            }

            self::log($p['log'], "#{$id}: OK sizes={$size_count} webp_ok={$webp_ok}");
        }
    }

    private static function log(string $file, string $line): void {
        @file_put_contents($file, $line . "\n", FILE_APPEND);
    }

    private static function respond(string $body): void {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo $body;
        exit;
    }
}

// `init` (not plugins_loaded) so the active theme is loaded — we depend on
// wps_webp_convert_set() from inc/webp-pipeline.php to produce .webp
// companions alongside the regenerated jpeg sizes. Without this the webp
// step is skipped because the function isn't defined yet at plugins_loaded.
add_action('init', [WPS_Regenerate_Thumbs::class, 'maybe_run'], 99);

endif;
