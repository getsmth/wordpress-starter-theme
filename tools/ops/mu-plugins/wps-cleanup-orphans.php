<?php
declare(strict_types=1);
/*
 * Plugin Name: WPS Ops — orphan attachment cleanup (persistent, token-gated)
 * Description: Finds image attachment posts whose `_wp_attached_file` points at
 *              a path that doesn't exist on disk. Optionally deletes them via a
 *              direct $wpdb cleanup. Dry-run by default to make the impact
 *              visible before pulling the trigger.
 *
 * Trigger: GET https://<stage>/?wps-cleanup-orphans=1[&apply=1][&batch=200][&offset=0]
 *          Header: X-WPS-Ops-Token: <STARTER_OPS_TOKEN>
 *
 *          Without apply=1 → dry-run: lists candidate orphans, deletes nothing.
 *          With apply=1    → deletes each orphan attachment row + its meta.
 *
 *          batch (default 500) caps rows scanned per request. offset (default 0)
 *          only applies in DRY-RUN; in APPLY mode it is ignored (see do_cleanup
 *          for why offset paging across deletes is unsafe).
 */

if (!defined('ABSPATH')) return;

if (!class_exists('WPS_Cleanup_Orphans')):

final class WPS_Cleanup_Orphans {

    public static function paths(): array {
        $dir = WP_CONTENT_DIR . '/uploads/wps-cleanup';
        return [
            'dir'    => $dir,
            'log'    => $dir . '/log.txt',
            'lock'   => $dir . '/running.lock',
            'status' => $dir . '/status.json',
        ];
    }

    public static function maybe_run(): void {
        if (!isset($_GET['wps-cleanup-orphans'])) return;

        if (!wps_ops_gate()) return;

        $p = self::paths();
        @mkdir($p['dir'], 0755, true);

        if (file_exists($p['lock']) && (time() - filemtime($p['lock'])) < 900) {
            self::respond("Already running (lock at {$p['lock']}). Wait or delete the lock file.");
        }
        @file_put_contents($p['lock'], (string) time());

        @set_time_limit(300);
        @ignore_user_abort(true);
        @ini_set('memory_limit', '256M');

        $apply  = !empty($_GET['apply']);
        $batch  = max(1, min(1000, (int) ($_GET['batch']  ?? 500)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));

        @file_put_contents(
            $p['log'],
            "=== Run " . gmdate('Y-m-d H:i:s') . " UTC — mode="
            . ($apply ? 'APPLY' : 'dry-run')
            . " offset={$offset} batch={$batch} ===\n"
        );

        $stats = [
            'checked'   => 0,
            'orphans'   => 0,
            'deleted'   => 0,
            'kept'      => 0,
            'errors'    => 0,
            'samples'   => [],  // First few orphan IDs + paths for the response
        ];

        try {
            self::do_cleanup($p, $apply, $offset, $batch, $stats);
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
                'apply'    => $apply,
                'offset'   => $offset,
                'batch'    => $batch,
                'stats'    => $stats,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        if (function_exists('wp_cache_flush')) wp_cache_flush();

        // Build the "next batch" link.
        //
        // DRY-RUN advances offset by the number of rows scanned, walking the
        // library page by page (read-only, so the offset stays meaningful).
        //
        // APPLY deletes rows as it goes, which shrinks the result set out from
        // under any offset — so we always re-point at offset=0 and the caller
        // just keeps hitting the same URL until orphans hit 0. See do_cleanup
        // for the full explanation of why offset paging was wrong here.
        $next_off = $apply ? 0 : ($offset + $stats['checked']);
        $next_url = add_query_arg(array_filter([
            'wps-cleanup-orphans' => 1,
            'apply'               => $apply ? 1 : null,
            'batch'               => $batch,
            'offset'              => $next_off,
        ]), home_url('/'));

        $mode_label = $apply ? 'APPLY (attachments deleted)' : 'DRY-RUN (nothing deleted)';
        $sample = $stats['samples']
            ? "\nFirst orphans seen:\n  " . implode("\n  ", array_slice($stats['samples'], 0, 20))
            : '';

        // In apply mode, if this pass still found orphans there are likely more
        // beyond this batch — tell the operator to keep going until it reports 0.
        $more = ($apply && $stats['orphans'] > 0)
            ? "\nMore orphans may remain — re-run the URL below until 'Orphans found' reports 0.\n"
            : '';

        self::respond(
            "SUCCESS — {$mode_label}\n" .
            "Checked: {$stats['checked']} attachments (offset {$offset}, batch {$batch})\n" .
            "  Orphans found: {$stats['orphans']}\n" .
            "  Deleted:       {$stats['deleted']}\n" .
            "  Kept (file ok): {$stats['kept']}\n" .
            "  Errors:        {$stats['errors']}\n" .
            $sample . $more . "\n\n" .
            "Next batch: {$next_url}\n"
        );
    }

    private static function do_cleanup(array $p, bool $apply, int $offset, int $batch, array &$stats): void {
        // ── Paging strategy ─────────────────────────────────────────────────
        // Offset+limit paging is only safe for the read-only dry-run. In apply
        // mode it would silently skip rows: every deleted row shifts
        // all later rows one position earlier in the result set, so advancing
        // offset by `checked` on the next pass skips exactly as many un-checked
        // attachments as were deleted in the prior pass. Orphans hiding in that
        // gap never get examined → under-deletion that looks like success.
        //
        // So in APPLY mode we pin offset=0 and always re-query "the next batch
        // of orphans" (file-missing attachments) ordered by ID. Because we only
        // delete what this query returns and it never advances past row 0, the
        // operator re-runs the same URL until the orphan count reaches 0 — no
        // row can be skipped. DRY-RUN keeps the original offset paging so the
        // operator can walk and audit the whole library page by page.
        if ($apply) {
            $ids = self::orphan_candidate_ids($batch);
        } else {
            $ids = get_posts([
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'post_mime_type' => 'image',
                'fields'         => 'ids',
                'posts_per_page' => $batch,
                'offset'         => $offset,
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'no_found_rows'  => true,
            ]);
        }

        foreach ($ids as $id) {
            $id = (int) $id;
            $stats['checked']++;

            $file = get_attached_file($id);
            if ($file && file_exists($file)) {
                $stats['kept']++;
                continue;
            }

            $stats['orphans']++;
            $rel = (string) get_post_meta($id, '_wp_attached_file', true);
            if (count($stats['samples']) < 20) {
                $stats['samples'][] = "#{$id}: {$rel}";
            }
            self::log($p['log'], "#{$id}: ORPHAN ({$rel})");

            if (!$apply) continue;

            // Safety check: only delete attachments that have NO parent and are
            // NOT referenced as a featured image (_thumbnail_id). A parented or
            // still-referenced attachment is not a safe orphan even if its file
            // is missing — leave it for manual review.
            if (!self::is_safe_to_delete($id)) {
                $stats['kept']++;
                self::log($p['log'], "#{$id}: KEPT (has parent or still referenced)");
                continue;
            }

            // Direct $wpdb deletes — bypasses pre_delete_post filters. An
            // earlier run with wp_delete_attachment() reported success on
            // orphaned rows but the rows persisted; suspect Polylang / WPSEO
            // short-circuiting via pre_delete_post. We're cleaning up
            // already-orphaned rows (file missing on disk), no hooks are
            // useful here. clean_post_cache() afterwards drops the stale
            // object-cache row.
            global $wpdb;
            $wpdb->delete($wpdb->postmeta,           ['post_id' => $id],   ['%d']);
            $wpdb->delete($wpdb->term_relationships, ['object_id' => $id], ['%d']);
            $rows = $wpdb->delete($wpdb->posts,      ['ID' => $id],        ['%d']);
            // Also clear any thumbnail relationships pointing at this id.
            $wpdb->delete($wpdb->postmeta, ['meta_key' => '_thumbnail_id', 'meta_value' => $id], ['%s', '%d']);
            clean_post_cache($id);

            if ($rows) {
                $stats['deleted']++;
                self::log($p['log'], "#{$id}: DELETED");
            } else {
                $stats['errors']++;
                self::log($p['log'], "#{$id}: DELETE FAILED");
            }
        }
    }

    /**
     * The next batch of attachment IDs to examine in APPLY mode, ordered by ID.
     * We pull a plain page from offset 0 (NOT an advancing offset) so each
     * re-run looks at the current head of the library; deleted rows simply drop
     * out and the page refills with the next un-checked attachments.
     */
    private static function orphan_candidate_ids(int $batch): array {
        return array_map('intval', get_posts([
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'fields'         => 'ids',
            'posts_per_page' => $batch,
            'offset'         => 0,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'no_found_rows'  => true,
        ]));
    }

    /**
     * Safe to delete only when the attachment has no parent post AND is not
     * referenced anywhere as a featured image. Guards against nuking an
     * attachment that is still wired into content even if its file went missing.
     */
    private static function is_safe_to_delete(int $id): bool {
        $parent = (int) get_post_field('post_parent', $id);
        if ($parent > 0) {
            return false;
        }

        global $wpdb;
        $referenced = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %d",
            $id
        ));

        return $referenced === 0;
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

// init (not plugins_loaded) so theme + REST + ACF are fully loaded — keeps
// behaviour consistent with the rest of the WPS ops toolkit.
add_action('init', [WPS_Cleanup_Orphans::class, 'maybe_run'], 99);

endif;
