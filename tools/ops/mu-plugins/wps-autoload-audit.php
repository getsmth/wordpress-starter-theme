<?php
declare(strict_types=1);
/*
 * Plugin Name: WPS Ops — Autoload Audit (persistent, token-gated)
 * Description: Lists the top wp_options rows by size where autoload='yes'.
 *              Optional apply mode flips a named list of options to
 *              autoload='no'. WP loads every autoload=yes row on every
 *              request (single query into wp_options), so a few oversized
 *              plugin caches sitting on autoload can cost real TTFB.
 *
 * Trigger: GET https://<stage>/?wps-autoload-audit=1[&limit=20]
 *          Header: X-WPS-Ops-Token: <STARTER_OPS_TOKEN>
 *          → returns the top N autoloaded options + the total autoload
 *            payload size in bytes. No DB mutations.
 *
 * Apply:   GET https://<stage>/?wps-autoload-audit=1&apply=1&names=foo,bar,baz
 *          → flips listed option_name rows to autoload='no'.
 *          Names must be comma-separated, no wildcards. The audit step
 *          above prints copy-pasteable names.
 */

if (!defined('ABSPATH')) return;

if (!class_exists('WPS_Autoload_Audit')):

final class WPS_Autoload_Audit {

    public static function maybe_run(): void {
        if (!isset($_GET['wps-autoload-audit'])) return;

        if (!wps_ops_gate()) return;

        $apply = !empty($_GET['apply']);
        $limit = max(5, min(100, (int) ($_GET['limit'] ?? 20)));

        global $wpdb;

        // Total autoload payload — the size WP reads on every request.
        // `autoload` column values vary by version: 'yes'/'no' through WP 6.5,
        // 'on'/'off'/'auto-on'/'auto-off' from 6.6+. Match anything starting
        // with 'yes' or 'on'/'auto-on'.
        $autoload_yes = "autoload IN ('yes', 'on', 'auto-on', 'auto')";

        $total_bytes = (int) $wpdb->get_var(
            "SELECT COALESCE(SUM(LENGTH(option_value)), 0)
               FROM {$wpdb->options}
              WHERE {$autoload_yes}"
        );
        $total_rows = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE {$autoload_yes}"
        );

        $top = $wpdb->get_results($wpdb->prepare(
            "SELECT option_name, LENGTH(option_value) AS bytes
               FROM {$wpdb->options}
              WHERE {$autoload_yes}
           ORDER BY bytes DESC
              LIMIT %d",
            $limit
        ));

        if ($apply) {
            $names_raw = (string) ($_GET['names'] ?? '');
            $names = array_values(array_filter(array_map('trim', explode(',', $names_raw))));
            if (!$names) {
                self::respond("APPLY requires &names=opt1,opt2,...\n");
            }

            $flipped = [];
            $skipped = [];
            foreach ($names as $name) {
                $exists = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->options}
                      WHERE option_name = %s AND {$autoload_yes}",
                    $name
                ));
                if (!$exists) { $skipped[] = "{$name} (not autoloaded)"; continue; }

                $ok = $wpdb->update(
                    $wpdb->options,
                    ['autoload' => 'no'],
                    ['option_name' => $name],
                    ['%s'],
                    ['%s']
                );
                if ($ok !== false) {
                    $flipped[] = $name;
                } else {
                    $skipped[] = "{$name} (update failed)";
                }
            }
            wp_cache_delete('alloptions', 'options');

            $out  = "APPLY complete.\n";
            $out .= "Flipped to autoload=no: " . count($flipped) . "\n";
            foreach ($flipped as $n) $out .= "  ✓ {$n}\n";
            if ($skipped) {
                $out .= "Skipped: " . count($skipped) . "\n";
                foreach ($skipped as $n) $out .= "  · {$n}\n";
            }
            self::respond($out);
        }

        // Dry-run report
        $out  = "AUTOLOAD AUDIT (dry-run)\n";
        $out .= "Total autoloaded rows: {$total_rows}\n";
        $out .= "Total autoload payload: " . self::human($total_bytes)
              . " ({$total_bytes} bytes)\n\n";
        $out .= sprintf("Top %d by size:\n", count($top));
        $out .= str_repeat('-', 70) . "\n";
        foreach ($top as $r) {
            $out .= sprintf(
                "%10s  %s\n",
                self::human((int) $r->bytes),
                $r->option_name
            );
        }
        $out .= str_repeat('-', 70) . "\n\n";
        $out .= "To flip rows to autoload=no:\n";
        $out .= "  ?wps-autoload-audit=1&apply=1&names=opt1,opt2,opt3\n";
        $out .= "Only flip rows you understand. Plugin caches / transients /\n";
        $out .= "log buffers are usually safe; settings/options shouldn't be.\n";

        self::respond($out);
    }

    private static function human(int $bytes): string {
        if ($bytes < 1024)        return $bytes . ' B';
        if ($bytes < 1024 * 1024) return number_format($bytes / 1024, 1) . ' KB';
        return number_format($bytes / 1024 / 1024, 2) . ' MB';
    }

    private static function respond(string $body): void {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo $body;
        exit;
    }
}

add_action('init', [WPS_Autoload_Audit::class, 'maybe_run'], 99);

endif;
