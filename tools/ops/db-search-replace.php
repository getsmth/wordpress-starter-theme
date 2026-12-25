<?php
declare(strict_types=1);

/**
 * db-search-replace.php — serialization-aware URL replace for a freshly
 * imported local WP database. Counterpart to the inline logic in the
 * wps-db-export / wps-db-import mu-plugin family (which runs on the stage side
 * during push imports). Keep the replace_recursive() function below in sync
 * with that server-side copy.
 *
 * Called by db.sh `pull` after the snapshot has been imported into the local
 * Local-by-Flywheel MySQL instance (and by db.sh `search-replace` on its own).
 * Replaces the stage URL with the local URL across the standard WP tables
 * (options, postmeta, usermeta, termmeta, posts, comments).
 *
 * Usage:
 *   php db-search-replace.php --from=https://stage.example --to=https://local.test \
 *       [--host=HOST] [--socket=PATH] [--user=USER] [--pass=PASS] [--db=NAME]
 *
 * Credentials default to root/root/local (matches Local by Flywheel) and pick
 * up the socket path from wp-config.php (DB_HOST="localhost:<sock>") when
 * present. CLI args override. Nothing project-specific is hardcoded.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "must be run from CLI\n");
    exit(1);
}

$opts = getopt('', ['from:', 'to:', 'host::', 'socket::', 'user::', 'pass::', 'db::']);
$from = $opts['from'] ?? '';
$to   = $opts['to']   ?? '';

if ($from === '' || $to === '') {
    fwrite(STDERR, "usage: php db-search-replace.php --from=URL --to=URL [--host=H --socket=S --user=U --pass=P --db=N]\n");
    exit(2);
}

// Defaults match db.sh + Local by Flywheel.
$host   = $opts['host']   ?? 'localhost';
$user   = $opts['user']   ?? 'root';
$pass   = $opts['pass']   ?? 'root';
$db     = $opts['db']     ?? 'local';
$socket = $opts['socket'] ?? '';

// If no socket arg, try to discover from wp-config.php (Local stores
// "localhost:/path/to/mysqld.sock" in DB_HOST). Walk up from this file until a
// wp-config.php is found, so the lookup works regardless of how deep this
// script sits inside the theme.
if ($socket === '') {
    $dir = __DIR__;
    for ($i = 0; $i < 12; $i++) {
        $wp_config = $dir . '/wp-config.php';
        if (is_file($wp_config)) {
            $cfg = (string) @file_get_contents($wp_config);
            if (preg_match("/DB_HOST['\"]\\s*,\\s*['\"]localhost:([^'\"]+)/", $cfg, $m)) {
                $socket = $m[1];
            }
            break;
        }
        $parent = dirname($dir);
        if ($parent === $dir) {
            break; // reached filesystem root
        }
        $dir = $parent;
    }
}

$mysqli = $socket !== ''
    ? @new mysqli(null, $user, $pass, $db, 0, $socket)
    : @new mysqli($host, $user, $pass, $db);
if ($mysqli->connect_error) {
    fwrite(STDERR, "connect: " . $mysqli->connect_error . "\n");
    exit(3);
}
$mysqli->set_charset('utf8mb4');

// Detect table prefix from "%options" (any WP install has it).
$prefix = 'wp_';
if ($r = $mysqli->query("SHOW TABLES LIKE '%options'")) {
    if ($row = $r->fetch_array()) {
        $prefix = preg_replace('/options$/', '', $row[0]);
    }
    $r->free();
}

echo "search-replace " . $from . " -> " . $to . "\n";
echo "  prefix: '$prefix'\n";
echo "  db:     $db" . ($socket ? " (socket)" : " ($host)") . "\n\n";

$tables = [
    [$prefix . 'options',  'option_id',  ['option_value']],
    [$prefix . 'postmeta', 'meta_id',    ['meta_value']],
    [$prefix . 'usermeta', 'umeta_id',   ['meta_value']],
    [$prefix . 'termmeta', 'meta_id',    ['meta_value']],
    [$prefix . 'posts',    'ID',         ['post_content', 'guid', 'post_excerpt', 'post_title']],
    [$prefix . 'comments', 'comment_ID', ['comment_content', 'comment_author_url']],
];

$total_updated = 0;
foreach ($tables as [$table, $pk, $cols]) {
    $check = $mysqli->query("SHOW TABLES LIKE '" . $mysqli->real_escape_string($table) . "'");
    if (!$check || $check->num_rows === 0) {
        if ($check) $check->free();
        echo "  $table: not present, skipped\n";
        continue;
    }
    $check->free();

    $col_list = '`' . implode('`,`', $cols) . '`';
    // Match the encoded form too — Gutenberg block attrs URL-encode some hrefs.
    $needle      = $mysqli->real_escape_string($from);
    $needle_enc  = $mysqli->real_escape_string(rawurlencode($from));
    $where = implode(' OR ', array_map(
        static fn($c) => "`$c` LIKE '%$needle%' OR `$c` LIKE '%$needle_enc%'",
        $cols
    ));

    $rows = $mysqli->query("SELECT `$pk`, $col_list FROM `$table` WHERE $where");
    if (!$rows) {
        echo "  $table: select failed: " . $mysqli->error . "\n";
        continue;
    }

    $updated = 0;
    while ($row = $rows->fetch_assoc()) {
        $sets = [];
        foreach ($cols as $col) {
            $old = (string) $row[$col];
            $new = replace_recursive($from, $to, $old);
            $new = replace_recursive(rawurlencode($from), rawurlencode($to), $new);
            if ($new !== $old) {
                $sets[] = "`$col` = '" . $mysqli->real_escape_string((string) $new) . "'";
            }
        }
        if ($sets) {
            $id = $mysqli->real_escape_string((string) $row[$pk]);
            $mysqli->query("UPDATE `$table` SET " . implode(',', $sets) . " WHERE `$pk` = '$id'");
            $updated++;
        }
    }
    $rows->free();
    $total_updated += $updated;
    echo "  $table: $updated row(s) updated\n";
}

echo "\ntotal: $total_updated row(s) updated\n";
$mysqli->close();
exit(0);

/**
 * Recursive search-replace that re-serializes properly. Mirrors the function
 * in the wps-db-import mu-plugin — keep these two in sync.
 *
 * Handles plain strings, serialized PHP (a:, s:, i:, etc.), and JSON
 * (Gutenberg block attrs are sometimes JSON-encoded inside HTML comments).
 * Skips PHP objects for safety.
 *
 * @param mixed $data
 * @return mixed
 */
function replace_recursive(string $from, string $to, $data) {
    if (is_string($data)) {
        if (preg_match('/^[abdiOs]:[0-9]+[:;]/', $data) || $data === 'b:0;' || $data === 'b:1;' || $data === 'N;') {
            $unserialized = @unserialize($data, ['allowed_classes' => false]);
            if ($unserialized !== false || $data === 'b:0;') {
                return serialize(replace_recursive($from, $to, $unserialized));
            }
        }
        $trimmed = trim($data);
        if ($trimmed !== '' && ($trimmed[0] === '{' || $trimmed[0] === '[')) {
            $decoded = json_decode($data, true);
            if (is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
                $replaced = replace_recursive($from, $to, $decoded);
                return json_encode($replaced, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }
        return str_replace($from, $to, $data);
    }
    if (is_array($data)) {
        $out = [];
        foreach ($data as $k => $v) {
            $out[$k] = replace_recursive($from, $to, $v);
        }
        return $out;
    }
    return $data;
}
