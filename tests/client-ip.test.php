<?php
/**
 * Tests for inc/client-ip.php and the per-IP form rate limit. Needs no WordPress:
 *
 *     php tests/client-ip.test.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

define('ABSPATH', __DIR__);
define('MINUTE_IN_SECONDS', 60);

// ── Minimal WordPress stand-ins ──────────────────────────────────────────────
$proxies    = [];
$transients = [];
function add_action(): void {}
function apply_filters(string $hook, mixed $value): mixed {
    return $hook === 'wps_trusted_proxies' ? $GLOBALS['proxies'] : $value;
}
function get_transient(string $key): mixed {
    return $GLOBALS['transients'][$key] ?? false;
}
function set_transient(string $key, mixed $value): void {
    $GLOBALS['transients'][$key] = $value;
}

require __DIR__ . '/../inc/client-ip.php';
require __DIR__ . '/../inc/form-handler.php';

$failed = 0;
$count  = 0;
function check(string $label, mixed $expected, mixed $actual): void {
    $GLOBALS['count']++;
    if ($expected !== $actual) {
        $GLOBALS['failed']++;
        echo "FAIL  {$label}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . "\n";
    }
}
/** @param array<mixed> $trusted */
function client(string $remote, ?string $forwarded, array $trusted = []): string {
    $GLOBALS['proxies'] = $trusted;
    $_SERVER = ['REMOTE_ADDR' => $remote, 'HTTP_X_REAL_IP' => '6.6.6.6', 'HTTP_CF_CONNECTING_IP' => '6.6.6.6', 'HTTP_CLIENT_IP' => '6.6.6.6'];
    if ($forwarded !== null) {
        $_SERVER['HTTP_X_FORWARDED_FOR'] = $forwarded;
    }
    return wps_client_ip();
}

// ── No proxy configured: client-sent headers are ignored ─────────────────────
check('no header', '203.0.113.7', client('203.0.113.7', null));
check('spoofed header', '203.0.113.7', client('203.0.113.7', '1.2.3.4'));
check('private REMOTE_ADDR is not trusted implicitly', '10.0.0.1', client('10.0.0.1', '1.2.3.4'));
check('invalid REMOTE_ADDR', '0.0.0.0', client('nonsense', '1.2.3.4'));
check('empty REMOTE_ADDR', '0.0.0.0', client('', '1.2.3.4'));

// ── Proxy configured ─────────────────────────────────────────────────────────
$cdn = ['198.51.100.0/24', '10.0.0.1', '2001:db8:cd::/48'];
check('direct visitor bypassing the proxy', '203.0.113.7', client('203.0.113.7', '1.2.3.4', $cdn));
check('visitor through the proxy', '203.0.113.7', client('198.51.100.9', '203.0.113.7', $cdn));
check('spoofed entry left of the visitor', '203.0.113.7', client('198.51.100.9', '1.2.3.4, 203.0.113.7', $cdn));
check('spoofed trusted address on the left', '203.0.113.7', client('198.51.100.9', '198.51.100.1, 203.0.113.7', $cdn));
check('two trusted hops', '203.0.113.7', client('10.0.0.1', '1.2.3.4, 203.0.113.7, 198.51.100.9', $cdn));
check('IPv6 proxy and visitor', '2001:db8:1::5', client('2001:db8:cd::9', '1.2.3.4, 2001:DB8:1:0::5', $cdn));
check('IPv4-mapped REMOTE_ADDR', '203.0.113.7', client('::ffff:198.51.100.9', '203.0.113.7', $cdn));
check('IPv4 with port', '203.0.113.7', client('198.51.100.9', '203.0.113.7:5123', $cdn));
check('IPv6 with port', '2001:db8:1::5', client('198.51.100.9', '[2001:db8:1::5]:5123', $cdn));
check('proxy sent no header', '198.51.100.9', client('198.51.100.9', null, $cdn));
check('unreadable entry stops the walk', '198.51.100.9', client('198.51.100.9', '1.2.3.4, unknown', $cdn));
check('only trusted addresses', '198.51.100.8', client('10.0.0.1', '198.51.100.8', $cdn));

// ── Ranges ───────────────────────────────────────────────────────────────────
foreach ([
    ['192.0.2.1', '192.0.2.1', true],
    ['192.0.2.2', '192.0.2.1', false],
    ['172.31.255.255', '172.16.0.0/12', true],
    ['172.32.0.0', '172.16.0.0/12', false],
    ['192.0.2.129', '192.0.2.128/25', true],
    ['192.0.2.127', '192.0.2.128/25', false],
    ['192.0.2.1', '192.0.2.1/32', true],
    ['2606:4700:ffff::1', '2606:4700::/32', true],
    ['2606:4701::1', '2606:4700::/32', false],
    ['2a06:98c7::1', '2a06:98c0::/29', true],
    ['2a06:98c8::1', '2a06:98c0::/29', false],
    ['192.0.2.1', '::/1', false],
    ['192.0.2.1', '0.0.0.0/0', false],
    ['192.0.2.1', '192.0.2.0/33', false],
    ['192.0.2.1', '192.0.2.0/', false],
    ['192.0.2.1', '192.0.2.0/-1', false],
    ['192.0.2.1', '192.0.2.0/24x', false],
    ['192.0.2.1', 'example.com', false],
    ['192.0.2.1', '', false],
] as [$ip, $range, $expected]) {
    check("{$ip} in '{$range}'", $expected, wps_ip_in_range($ip, $range));
}
$proxies = [' 192.0.2.1 ', '', null, 5];
check('list is trimmed and non-strings dropped', ['192.0.2.1'], wps_trusted_proxies());

// ── Rate limit ───────────────────────────────────────────────────────────────
/** @param array<mixed> $trusted */
function attempt(string $remote, string $forwarded, array $trusted = []): bool {
    client($remote, $forwarded, $trusted);
    return wps_form_rate_limit_ok('test', 3, 600);
}
for ($i = 1; $i <= 3; $i++) {
    check("spoofing visitor, attempt {$i}", true, attempt('203.0.113.7', "1.2.3.{$i}"));
}
check('spoofing visitor is limited', false, attempt('203.0.113.7', '1.2.3.4'));

$transients = [];
for ($i = 1; $i <= 3; $i++) {
    check("visitor A via proxy, attempt {$i}", true, attempt('198.51.100.9', "1.2.3.{$i}, 203.0.113.7", $cdn));
}
check('visitor A via proxy is limited', false, attempt('198.51.100.9', '1.2.3.4, 203.0.113.7', $cdn));
check('visitor B via the same proxy is not', true, attempt('198.51.100.9', '203.0.113.8', $cdn));

echo $failed === 0 ? "OK ({$count} checks)\n" : "{$failed} of {$count} checks failed\n";
exit($failed === 0 ? 0 : 1);
