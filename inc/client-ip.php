<?php
/**
 * Client IP resolution, shared by every per-IP rate limit in the theme.
 *
 * X-Forwarded-For and similar headers are plain request data: any visitor can send
 * their own. So the address of the TCP connection (REMOTE_ADDR) is used by default, and
 * X-Forwarded-For is read only when that connection comes from a proxy you listed.
 *
 * A SITE BEHIND A CDN, LOAD BALANCER OR REVERSE PROXY MUST LIST IT. Otherwise every
 * visitor appears to come from the proxy and they all share one rate limit. In
 * wp-config.php, using single addresses or CIDR ranges, IPv4 or IPv6:
 *
 *     define('WPS_TRUSTED_PROXIES', ['203.0.113.10', '198.51.100.0/24', '2001:db8::/32']);
 *
 * A comma-separated string works too, as does the `wps_trusted_proxies` filter.
 * Cloudflare and multi-proxy setups: see docs/WORKFLOW.md → "Behind a proxy or CDN".
 */
defined('ABSPATH') || exit;

/**
 * Validate an IP and return its canonical form, or '' when it isn't one. IPv4-mapped
 * IPv6 (::ffff:192.0.2.1) becomes plain IPv4, so one address always gives one string.
 */
function wps_normalize_ip(string $ip): string {
    $ip = trim($ip);
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return '';
    }
    $packed = (string) inet_pton($ip);
    if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
        $packed = substr($packed, 12);
    }
    return (string) inet_ntop($packed);
}

/**
 * Whether $ip is inside $range (a single address or CIDR). Malformed ranges never match,
 * and neither does a /0, which would trust everyone.
 */
function wps_ip_in_range(string $ip, string $range): bool {
    [$subnet, $bits] = array_pad(explode('/', trim($range), 2), 2, null);
    $ip     = wps_normalize_ip($ip);
    $subnet = wps_normalize_ip((string) $subnet);
    if ($ip === '' || $subnet === '') {
        return false;
    }

    $ip_bytes     = (string) inet_pton($ip);
    $subnet_bytes = (string) inet_pton($subnet);
    $max_bits     = strlen($subnet_bytes) * 8;
    if (strlen($ip_bytes) * 8 !== $max_bits) {
        return false; // IPv4 against IPv6
    }

    $bits ??= (string) $max_bits;
    if (!ctype_digit($bits) || (int) $bits < 1 || (int) $bits > $max_bits) {
        return false;
    }

    $full_bytes = intdiv((int) $bits, 8);
    if (substr($ip_bytes, 0, $full_bytes) !== substr($subnet_bytes, 0, $full_bytes)) {
        return false;
    }
    $rest = (int) $bits % 8;
    if ($rest === 0) {
        return true;
    }
    $mask = 0xff << (8 - $rest) & 0xff;
    return (ord($ip_bytes[$full_bytes]) & $mask) === (ord($subnet_bytes[$full_bytes]) & $mask);
}

/**
 * Trusted proxies from WPS_TRUSTED_PROXIES and the `wps_trusted_proxies` filter.
 * Empty by default: no forwarded header is read.
 *
 * @return string[]
 */
function wps_trusted_proxies(): array {
    $proxies = defined('WPS_TRUSTED_PROXIES') ? constant('WPS_TRUSTED_PROXIES') : [];
    if (is_string($proxies)) {
        $proxies = explode(',', $proxies);
    }
    $proxies = (array) apply_filters('wps_trusted_proxies', (array) $proxies);
    return array_values(array_filter(array_map('trim', array_filter($proxies, 'is_string'))));
}

function wps_is_trusted_proxy(string $ip): bool {
    foreach (wps_trusted_proxies() as $range) {
        if (wps_ip_in_range($ip, $range)) {
            return true;
        }
    }
    return false;
}

/**
 * The visitor's IP, or '0.0.0.0' when the server provides no valid address.
 *
 * Each proxy appends the address it received the request from, so X-Forwarded-For is
 * read from the right: the first address that isn't a trusted proxy is the visitor.
 * Everything further left was supplied by the visitor and is ignored.
 */
function wps_client_ip(): string {
    $client = wps_normalize_ip((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    if ($client === '') {
        return '0.0.0.0';
    }

    $hops = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    while ($hops && wps_is_trusted_proxy($client)) {
        $hop = trim((string) array_pop($hops));
        // Some proxies append a port: 192.0.2.1:1234 or [2001:db8::1]:1234.
        if (preg_match('/^(?:\[([^\]]+)\]|([\d.]+))(?::\d+)?$/', $hop, $m)) {
            $hop = $m[1] !== '' ? $m[1] : $m[2];
        }
        $hop = wps_normalize_ip($hop);
        if ($hop === '') {
            break; // unreadable entry: stay on the last address a proxy vouched for
        }
        $client = $hop;
    }
    return $client;
}
