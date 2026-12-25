<?php
declare(strict_types=1);
/*
 * Plugin Name: WPS Ops — DB import (persistent, token-gated)
 * Description: Imports a snapshot.sql into the live DB with serialization-aware
 *              URL replace (local → stage). Persistent counterpart to the DB
 *              export endpoint (which goes the other way).
 *
 * Trigger: GET https://<stage>/?wps-db-import=1
 *          Header: X-WPS-Ops-Token: <STARTER_OPS_TOKEN>
 *
 * Concurrency: file lock at uploads/wps-import/running.lock prevents two
 * simultaneous imports from corrupting the DB. Stale locks (>10 min)
 * are reclaimed automatically.
 *
 * Why persistent (vs a workflow-generated one-shot):
 *  - No drift between repo and what's running on prod
 *  - Auditable in source control
 *  - Token gate (wps_ops_gate) replaces the previous "URL is the password" pattern
 *  - One push lands snapshot.sql in the configured dir; user triggers when ready
 */

if (!defined('ABSPATH')) return;

if (!class_exists('WPS_DB_Import')):

final class WPS_DB_Import {

    // Local DB stores https:// (Local by Flywheel serves over TLS), so the
    // replace must search for the full https variant. Both ends are filterable
    // so the same code ports across sites without editing constants.
    private const DEFAULT_FROM_URL = 'https://wp-starter.test';
    private const DEFAULT_TO_URL   = 'https://wp-starter.org';

    private static function from_url(): string {
        return (string) apply_filters('wps_ops_db_import_from_url', self::DEFAULT_FROM_URL);
    }

    private static function to_url(): string {
        return (string) apply_filters('wps_ops_db_import_to_url', self::DEFAULT_TO_URL);
    }

    public static function paths(): array {
        $upload = WP_CONTENT_DIR . '/uploads/wps-import';
        // Snapshot intake path is configurable but always anchored to
        // WP_CONTENT_DIR so it stays inside the install and portable across
        // hosts. Default keeps it next to the active theme's database/ dir.
        $sql = (string) apply_filters(
            'wps_ops_db_import_snapshot_path',
            WP_CONTENT_DIR . '/uploads/wps-import/snapshot.sql'
        );
        return [
            'sql'    => $sql,
            'dir'    => $upload,
            'log'    => $upload . '/log.txt',
            'lock'   => $upload . '/running.lock',
            'done'   => $upload . '/done.marker',
            // Status marker — written alongside done.marker, exposes the
            // sha1 of the last-applied snapshot.sql for CI verification.
            // See ?wps-db-status=1 endpoint below.
            'status' => $upload . '/status.json',
        ];
    }

    public static function maybe_run(): void {
        if (!isset($_GET['wps-db-import'])) return;

        // Unconfigured token → invisible; bad token → 403+exit. Shared gate.
        if (!wps_ops_gate()) return;

        $p = self::paths();
        @unlink($p['done']);

        if (!file_exists($p['sql'])) {
            self::respond("ERROR: snapshot.sql not found at {$p['sql']}\nWait for the deploy to finish, then retry.");
        }

        @mkdir($p['dir'], 0755, true);

        if (file_exists($p['lock']) && (time() - filemtime($p['lock'])) < 600) {
            self::respond("Already running (lock at {$p['lock']}). Wait or delete the lock file.");
        }
        @file_put_contents($p['lock'], (string) time());

        @set_time_limit(900);
        @ignore_user_abort(true);
        @ini_set('memory_limit', '512M');

        @file_put_contents($p['log'], "=== Run " . gmdate('Y-m-d H:i:s') . " UTC ===\n");

        $sha1_pre  = '';
        $bytes_pre = 0;
        try {
            [$sha1_pre, $bytes_pre] = self::do_import($p);
        } catch (\Throwable $e) {
            self::log($p['log'], "FATAL: " . $e->getMessage());
            @unlink($p['lock']);
            self::respond("FATAL: " . $e->getMessage() . "\n\n" . @file_get_contents($p['log']));
        }

        @unlink($p['lock']);
        @file_put_contents($p['done'], gmdate('Y-m-d H:i:s'));

        // Write the post-import status marker — counts the canonical content
        // tables so CI can sanity-check the import landed real data and not just
        // an empty snapshot. Best-effort: do_import() has already committed the
        // data by here, so a marker failure must never turn a good import into a
        // 500 — that would also swallow the SUCCESS response CI greps for.
        try {
            self::write_status_marker($p, $sha1_pre, $bytes_pre);
        } catch (\Throwable $e) {
            self::log($p['log'], "status marker skipped: " . $e->getMessage());
        }

        // Remove snapshot so a stale file can't accidentally re-import next time
        // someone hits the URL — caller must push a fresh snapshot via deploy.
        @unlink($p['sql']);

        if (function_exists('wp_cache_flush')) wp_cache_flush();
        // LiteSpeed-specific purge — only fire where it actually exists so this
        // is a harmless no-op on non-LiteSpeed hosts. Gated behind a filter too
        // so sites can opt out of cache purging entirely.
        if (apply_filters('wps_ops_purge_cache', true) && has_action('litespeed_purge_all')) {
            do_action('litespeed_purge_all');
        }

        self::log($p['log'], "=== DONE ===");
        self::respond("SUCCESS\n\n" . (@file_get_contents($p['log']) ?: ''));
    }

    /** @return array{0:string,1:int} [sha1, bytes] of the snapshot, for the status marker. */
    private static function do_import(array $p): array {
        $log = $p['log'];
        // Capture sha1 BEFORE the file is deleted at end of run — we need
        // it for the post-import status marker. filesize too.
        $sha1_pre  = sha1_file($p['sql']) ?: '';
        $bytes_pre = (int) filesize($p['sql']);
        self::log($log, "SQL: {$bytes_pre} bytes, sha1={$sha1_pre}");

        $mysqli = @new \mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
        if ($mysqli->connect_error) {
            throw new \RuntimeException('MySQL connect: ' . $mysqli->connect_error);
        }
        @$mysqli->set_charset('utf8mb4');
        @$mysqli->query("SET FOREIGN_KEY_CHECKS=0");
        @$mysqli->query("SET UNIQUE_CHECKS=0");

        $sql = (string) file_get_contents($p['sql']);

        // Compatibility shim: MySQL 8 collations → widely-supported alternative
        $sql = preg_replace('/utf8mb4_0900_(?:ai|as)_(?:ci|cs)/', 'utf8mb4_unicode_ci', $sql);

        self::log($log, 'Executing multi_query (' . strlen($sql) . ' bytes)...');
        if (!$mysqli->multi_query($sql)) {
            throw new \RuntimeException('multi_query: ' . $mysqli->error);
        }

        $stmts = 0; $errors = 0;
        do {
            $stmts++;
            if ($mysqli->errno) {
                $errors++;
                if ($errors <= 10) {
                    self::log($log, "  err #{$stmts}: " . $mysqli->error);
                }
            }
            if ($r = $mysqli->store_result()) $r->free();
        } while (@$mysqli->more_results() && @$mysqli->next_result());

        @$mysqli->query("SET FOREIGN_KEY_CHECKS=1");
        @$mysqli->query("SET UNIQUE_CHECKS=1");

        self::log($log, "SQL executed: ~{$stmts} result sets, {$errors} errors");

        // Determine table prefix from imported wp_options
        $prefix_row = $mysqli->query("SHOW TABLES LIKE '%options'");
        $prefix = 'wp_';
        if ($prefix_row && $r = $prefix_row->fetch_array()) {
            $prefix = preg_replace('/options$/', '', $r[0]);
        }
        if ($prefix_row) $prefix_row->free();
        self::log($log, "Detected table prefix: '$prefix'");

        $from = self::from_url();
        $to   = self::to_url();

        self::log($log, "Search-replace " . $from . " → " . $to);
        $tables = [
            [$prefix . 'options',  'option_id',  ['option_value']],
            [$prefix . 'postmeta', 'meta_id',    ['meta_value']],
            [$prefix . 'usermeta', 'umeta_id',   ['meta_value']],
            [$prefix . 'termmeta', 'meta_id',    ['meta_value']],
            [$prefix . 'posts',    'ID',         ['post_content', 'guid', 'post_excerpt', 'post_title']],
            [$prefix . 'comments', 'comment_ID', ['comment_content', 'comment_author_url']],
        ];

        // Host portion of the FROM url drives the SQL LIKE pre-filter so we only
        // pull rows that actually contain the source domain (in plain or
        // percent-encoded ".local" form). Kept as a parsed host to stay generic.
        $from_host = (string) (parse_url($from, PHP_URL_HOST) ?: $from);

        foreach ($tables as [$table, $pk, $cols]) {
            $check = $mysqli->query("SHOW TABLES LIKE '" . $mysqli->real_escape_string($table) . "'");
            if (!$check || $check->num_rows === 0) {
                if ($check) $check->free();
                continue;
            }
            $check->free();

            $col_list = '`' . implode('`,`', $cols) . '`';
            $like_a   = '%' . $mysqli->real_escape_string($from_host) . '%';
            // Percent-encoded ".local"/dot variant some serialized blobs carry.
            $like_b   = '%' . $mysqli->real_escape_string(str_replace('.', '%2E', $from_host)) . '%';
            $where    = implode(' OR ', array_map(
                fn($c) => "`$c` LIKE '$like_a' OR `$c` LIKE '$like_b'",
                $cols
            ));

            $rows = $mysqli->query("SELECT `$pk`, $col_list FROM `$table` WHERE $where");
            if (!$rows) continue;

            $updated = 0;
            while ($row = $rows->fetch_assoc()) {
                $sets = [];
                foreach ($cols as $col) {
                    $old = (string) $row[$col];
                    $new = self::replace_recursive($from, $to, $old);
                    $new = self::replace_recursive(
                        rawurlencode($from),
                        rawurlencode($to),
                        $new
                    );
                    if ($new !== $old) {
                        $sets[] = "`$col` = '" . $mysqli->real_escape_string($new) . "'";
                    }
                }
                if ($sets) {
                    $id = $mysqli->real_escape_string((string) $row[$pk]);
                    $mysqli->query("UPDATE `$table` SET " . implode(',', $sets) . " WHERE `$pk` = '$id'");
                    $updated++;
                }
            }
            $rows->free();
            self::log($log, "  $table: $updated rows updated");
        }

        $mysqli->close();

        // Hand the pre-delete snapshot fingerprint back to maybe_run() for the
        // status marker — the file is unlinked there, after this returns.
        return [$sha1_pre, $bytes_pre];
    }

    /**
     * Recursive search-replace that re-serializes properly. This is the heart of
     * the tool: it walks serialized PHP strings, fixes the s:LEN: byte-length
     * prefixes when replacing URLs (by re-serializing), and handles nested JSON.
     * Keep this in sync with the reverse-direction counterpart in the exporter.
     */
    private static function replace_recursive(string $from, string $to, $data) {
        if (is_string($data)) {
            if (preg_match('/^[abdiOs]:[0-9]+[:;]/', $data) || $data === 'b:0;' || $data === 'b:1;' || $data === 'N;') {
                $unserialized = @unserialize($data, ['allowed_classes' => false]);
                if ($unserialized !== false || $data === 'b:0;') {
                    return serialize(self::replace_recursive($from, $to, $unserialized));
                }
            }
            $trimmed = trim($data);
            if (($trimmed !== '') && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
                $decoded = json_decode($data, true);
                if (is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
                    $replaced = self::replace_recursive($from, $to, $decoded);
                    return wp_json_encode($replaced, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }
            return str_replace($from, $to, $data);
        }
        if (is_array($data)) {
            $out = [];
            foreach ($data as $k => $v) {
                $out[$k] = self::replace_recursive($from, $to, $v);
            }
            return $out;
        }
        return $data;
    }

    private static function log(string $file, string $msg): void {
        @file_put_contents($file, '[' . gmdate('H:i:s') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
    }

    private static function respond(string $body): void {
        if (!headers_sent()) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo "=== WPS DB Import ===\n\n" . $body . "\n";
        exit;
    }

    /*
     * ────────────────────────────────────────────────────────────────────
     *  Status endpoint — post-deploy DB-import verification
     *
     *  GET /?wps-db-status=1   (no auth, read-only)
     *
     *  Returns JSON describing the last-applied snapshot so CI can compare
     *  prod's view of the world against what the deploy commit shipped.
     *  Auth-free because the payload exposes only public counts + a SHA1
     *  (sha1(snapshot.sql) — the snapshot itself is already in the public
     *  git repo, so its sha1 is non-secret).
     * ────────────────────────────────────────────────────────────────────
     */

    private static function write_status_marker(array $p, string $sha1, int $bytes): void {
        // Canonical content post-types to count. Filterable so each site can
        // declare its own (the generic defaults cover a vanilla install).
        $count_types = (array) apply_filters('wps_ops_db_import_count_types', ['page', 'post', 'attachment']);

        // Counts via direct mysqli — wpdb may not be safe to use mid-init.
        $counts = array_fill_keys($count_types, 0);
        $mysqli = @new \mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
        if (!$mysqli->connect_error) {
            @$mysqli->set_charset('utf8mb4');
            // Detect prefix the same way do_import() does
            $prefix = 'wp_';
            if ($r = @$mysqli->query("SHOW TABLES LIKE '%options'")) {
                if ($row = $r->fetch_array()) {
                    $prefix = preg_replace('/options$/', '', $row[0]);
                }
                $r->free();
            }
            foreach (array_keys($counts) as $pt) {
                $pt_escaped = $mysqli->real_escape_string($pt);
                $r = @$mysqli->query(
                    "SELECT COUNT(*) c FROM {$prefix}posts " .
                    "WHERE post_type='{$pt_escaped}' AND post_status IN ('publish','inherit')"
                );
                if ($r) {
                    $counts[$pt] = (int) ($r->fetch_assoc()['c'] ?? 0);
                    $r->free();
                }
            }
            $mysqli->close();
        }

        $status = [
            'schema'         => 1,
            'applied_at'     => gmdate('c'),
            'snapshot_sha1'  => $sha1,
            'snapshot_bytes' => $bytes,
            'counts'         => $counts,
            'ok'             => true,
        ];
        @file_put_contents($p['status'], json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    public static function maybe_serve_status(): void {
        if (!isset($_GET['wps-db-status'])) return;

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, max-age=0');
            // No CORS header: CI/monitoring read this server-side (CORS is a
            // browser-only policy), so a wildcard would only expose this payload
            // to arbitrary cross-origin browser scripts for no benefit.
        }

        $p = self::paths();
        if (file_exists($p['status'])) {
            $raw = @file_get_contents($p['status']);
            // Trust the file — write_status_marker() wrote canonical JSON.
            echo $raw ?: '{"schema":1,"ok":false,"error":"unreadable status file"}';
        } else {
            echo json_encode([
                'schema'        => 1,
                'applied_at'    => null,
                'snapshot_sha1' => null,
                'counts'        => null,
                'ok'            => false,
                'error'         => 'no import has been recorded yet (mu-plugin never fired, or status marker was deleted)',
            ], JSON_PRETTY_PRINT);
        }
        exit;
    }
}

add_action('plugins_loaded', [WPS_DB_Import::class, 'maybe_run'], 99);
add_action('plugins_loaded', [WPS_DB_Import::class, 'maybe_serve_status'], 99);

endif;
