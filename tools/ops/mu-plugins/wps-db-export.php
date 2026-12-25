<?php
declare(strict_types=1);
/*
 * Plugin Name: WPS Ops — DB Export (token-gated)
 * Description: Streams the current MySQL database as SQL on demand.
 *              Stage → local DB pull endpoint. Counterpart to the DB import
 *              endpoint (which handles local → stage push). Auth via the shared
 *              ops gate: X-WPS-Ops-Token header compared against STARTER_OPS_TOKEN
 *              (see _ops-auth.php). If the token is unconfigured, the endpoint is
 *              silently disabled.
 *
 *              The DB pull lives outside CI because the local DB is on the
 *              dev's machine, not in a GitHub runner.
 *
 * Trigger: GET https://<stage>/?wps-db-export=1
 *          Header: X-WPS-Ops-Token: <STARTER_OPS_TOKEN>
 *          Response: application/sql
 */

if (!defined('ABSPATH')) {
    // Defensive: mu-plugin loaded outside WP — bail.
    return;
}

if (!class_exists('WPS_DB_Export')):

final class WPS_DB_Export {

    /** Public entrypoint hooked into init. */
    public static function maybe_run(): void {
        if (!isset($_GET['wps-db-export'])) {
            return;
        }

        // Shared ops gate: unconfigured token → invisible (return); bad token → 403+exit.
        if (!wps_ops_gate()) return;

        // Serialize concurrent exports. A second caller while a dump is in
        // flight returns 429 instead of starting a parallel mysqldump.
        $lock = self::lock_path();
        if (file_exists($lock) && (time() - filemtime($lock)) < 900) {
            http_response_code(429);
            header('Content-Type: text/plain; charset=utf-8');
            echo "another export is in progress (lock: " . basename($lock) . ")\n";
            exit;
        }
        @file_put_contents($lock, (string) time());

        try {
            self::stream_dump();
        } finally {
            @unlink($lock);
        }
        exit;
    }

    private static function lock_path(): string {
        // Lock lives in the system temp dir (not uploads) — portable and never
        // web-served. Keeps the export serialized without polluting wp-content.
        return rtrim(sys_get_temp_dir(), '/\\') . '/wps-db-export.lock';
    }

    /**
     * Derive the download filename from the site host + UTC timestamp, e.g.
     * "example.com-20260608-141501.sql". Avoids leaking a hardcoded brand and
     * gives each pull a unique, sortable name.
     */
    private static function download_filename(): string {
        $host = (string) (parse_url(home_url(), PHP_URL_HOST) ?: 'wp-starter');
        // Sanitize to a safe filename token.
        $host = preg_replace('/[^A-Za-z0-9._-]/', '-', $host);
        return $host . '-' . gmdate('Ymd-His') . '.sql';
    }

    /**
     * Stream the dump as SQL. Tries proc_open(mysqldump) first (fast,
     * battle-tested). Falls back to PHP-based dump when shell exec is
     * disabled or mysqldump is missing.
     */
    private static function stream_dump(): void {
        // Long-running export — drop PHP limits, keep going if client drops.
        @set_time_limit(0);
        @ignore_user_abort(true);
        @ini_set('memory_limit', '512M');
        while (ob_get_level() > 0) { ob_end_clean(); }

        // Plain SQL. An earlier version set Content-Encoding: gzip + streamed
        // via deflate_init/deflate_add, but some shared-hosting stacks
        // (LiteSpeed + PHP buffering) stripped the encoding header and either
        // decompressed the body or returned plain text. Result: client saw text
        // but treated it as gzip = corruption. HTTPS handles transport
        // compression anyway; dropping the gzip layer makes the contract honest.
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . self::download_filename() . '"');
        header('Cache-Control: no-store, private, must-revalidate');
        header('X-Accel-Buffering: no');

        $emit = static function (string $chunk): void {
            if ($chunk === '') return;
            echo $chunk;
            flush();
        };

        $emit("-- wps-db-export\n");
        $emit("-- generated: " . gmdate('Y-m-d H:i:s') . " UTC\n");
        $emit("-- host: " . ($_SERVER['HTTP_HOST'] ?? '?') . "\n");
        $emit("SET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\nSET NAMES utf8mb4;\n\n");

        if (!self::try_mysqldump($emit)) {
            self::php_dump($emit);
        }

        $emit("\nSET FOREIGN_KEY_CHECKS=1;\nSET UNIQUE_CHECKS=1;\n");
    }

    /**
     * Tables that belong to THIS install (its $wpdb prefix). A staging copy may
     * share the same database under a different prefix — a full-DB dump would
     * leak those tables into snapshots and pull them to local.
     */
    private static function own_tables(): array {
        global $wpdb;
        $like = $wpdb->esc_like($wpdb->prefix) . '%';
        return (array) $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like));
    }

    /**
     * Fast path: shell out to mysqldump if proc_open is available and the
     * binary exists. Returns true if the dump was successfully emitted.
     */
    private static function try_mysqldump(callable $emit): bool {
        if (!function_exists('shell_exec') || !function_exists('proc_open')) {
            return false;
        }
        $mysqldump = trim((string) @shell_exec('command -v mysqldump 2>/dev/null'));
        if ($mysqldump === '' || !is_executable($mysqldump)) {
            return false;
        }

        // DB_HOST can be "host", "host:port", or "host:/path/to/socket".
        $host = DB_HOST;
        $port = null;
        $socket = null;
        if (strpos($host, ':') !== false) {
            [$h, $rest] = explode(':', $host, 2);
            $host = $h;
            if ($rest !== '' && $rest[0] === '/') {
                $socket = $rest;
            } else {
                $port = $rest;
            }
        }

        // NOTE: the DB password is NOT passed on argv (it would leak via the
        // process table / `ps`). It goes through the environment as MYSQL_PWD,
        // which mysqldump honours. See the $env array on proc_open below.
        $args = ['--single-transaction', '--quick', '--routines', '--triggers',
                 '--skip-add-locks', '--skip-lock-tables', '--no-tablespaces',
                 '--default-character-set=utf8mb4',
                 '--user=' . DB_USER];
        if ($socket !== null) {
            $args[] = '--socket=' . $socket;
        } else {
            $args[] = '--host=' . $host;
            if ($port !== null) $args[] = '--port=' . $port;
        }
        $args[] = DB_NAME;
        // Own-prefix tables only — never a shared staging twin (see own_tables).
        foreach (self::own_tables() as $t) {
            $args[] = $t;
        }

        $cmd = escapeshellcmd($mysqldump);
        foreach ($args as $a) $cmd .= ' ' . escapeshellarg($a);
        $cmd .= ' 2>/dev/null';

        // Pass the password via the environment (MYSQL_PWD) instead of argv.
        // Inherit the rest of the current environment so PATH etc. survive.
        $env = $_ENV;
        foreach ($_SERVER as $k => $v) {
            if (is_string($v) && !isset($env[$k]) && preg_match('/^[A-Z_][A-Z0-9_]*$/', $k)) {
                $env[$k] = $v;
            }
        }
        $env['MYSQL_PWD'] = (string) DB_PASSWORD;

        $proc = @proc_open($cmd, [1 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($proc)) return false;

        while (!feof($pipes[1])) {
            $chunk = fread($pipes[1], 65536);
            if ($chunk === false || $chunk === '') break;
            $emit($chunk);
        }
        fclose($pipes[1]);
        $status = proc_close($proc);

        return $status === 0;
    }

    /**
     * Fallback: PHP-side dump using mysqli. Slower than mysqldump but works
     * everywhere. Streams CREATE + INSERT statements table by table.
     */
    private static function php_dump(callable $emit): void {
        // Password via the environment (MYSQL_PWD) — mysqli honours it, so we
        // never place the secret on argv or anywhere it could be logged.
        putenv('MYSQL_PWD=' . (string) DB_PASSWORD);
        $_ENV['MYSQL_PWD'] = (string) DB_PASSWORD;

        $mysqli = new \mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
        if ($mysqli->connect_error) {
            $emit("-- ERROR: " . $mysqli->connect_error . "\n");
            return;
        }
        @$mysqli->set_charset('utf8mb4');

        // Own-prefix tables only — never a shared staging twin (see own_tables).
        $tables = self::own_tables();
        if (!$tables) {
            $emit("-- ERROR: no tables found for this install's prefix\n");
            return;
        }

        foreach ($tables as $table) {
            $emit("\n--\n-- Table: `$table`\n--\nDROP TABLE IF EXISTS `$table`;\n");

            $ct = $mysqli->query("SHOW CREATE TABLE `$table`");
            if (!$ct) { $emit("-- ERROR: " . $mysqli->error . "\n"); continue; }
            $row = $ct->fetch_assoc();
            $ct->free();
            $create = $row['Create Table'] ?? $row['Create View'] ?? '';
            $emit($create . ";\n\n");

            // Stream rows with mysqlnd's unbuffered queries (MYSQLI_USE_RESULT)
            // so we don't load the whole table into PHP memory at once.
            $rows = $mysqli->query("SELECT * FROM `$table`", MYSQLI_USE_RESULT);
            if (!$rows) { $emit("-- ERROR: " . $mysqli->error . "\n"); continue; }

            $field_count = $rows->field_count;
            $fields_info = $rows->fetch_fields();

            $batch = [];
            $batch_bytes = 0;
            while ($r = $rows->fetch_row()) {
                $vals = [];
                for ($i = 0; $i < $field_count; $i++) {
                    $v = $r[$i];
                    if ($v === null) {
                        $vals[] = 'NULL';
                    } elseif (self::is_numeric_field($fields_info[$i]->type)) {
                        $vals[] = (string) $v;
                    } else {
                        $vals[] = "'" . $mysqli->real_escape_string((string) $v) . "'";
                    }
                }
                $tuple = '(' . implode(',', $vals) . ')';
                $batch[] = $tuple;
                $batch_bytes += strlen($tuple);

                // Cap batch size so emitted INSERTs stay below mysql's
                // max_allowed_packet (typically 16MB or 64MB). 4MB is safe.
                if ($batch_bytes >= 4 * 1024 * 1024 || count($batch) >= 1000) {
                    $emit("INSERT INTO `$table` VALUES " . implode(',', $batch) . ";\n");
                    $batch = [];
                    $batch_bytes = 0;
                }
            }
            if (!empty($batch)) {
                $emit("INSERT INTO `$table` VALUES " . implode(',', $batch) . ";\n");
            }
            $rows->free();
        }

        $mysqli->close();
    }

    /** True for INT/FLOAT/DECIMAL/etc. types where we should not quote values. */
    private static function is_numeric_field(int $type): bool {
        // mysqli field type constants for numerics.
        static $num = [
            MYSQLI_TYPE_TINY, MYSQLI_TYPE_SHORT, MYSQLI_TYPE_LONG,
            MYSQLI_TYPE_LONGLONG, MYSQLI_TYPE_INT24, MYSQLI_TYPE_FLOAT,
            MYSQLI_TYPE_DOUBLE, MYSQLI_TYPE_DECIMAL, MYSQLI_TYPE_NEWDECIMAL,
        ];
        return in_array($type, $num, true);
    }
}

add_action('init', [WPS_DB_Export::class, 'maybe_run'], 99);

endif;
