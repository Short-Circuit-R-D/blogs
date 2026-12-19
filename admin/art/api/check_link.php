<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();
header('Content-Type: application/json');

/**
 * Link checker (admin only), hardened against SSRF:
 *  - only http(s), only ports 80/443, no user:pass@ in the URL
 *  - the host is resolved by us and EVERY address must be public
 *    (private, loopback, link-local, CGNAT, reserved, IPv4-mapped IPv6 are refused)
 *  - curl is pinned to the address we validated (CURLOPT_RESOLVE), so DNS
 *    rebinding between "check" and "connect" is not possible
 *  - redirects are followed manually (max 5) and each hop is re-validated
 */

const SC_LINK_MAX_REDIRECTS = 5;
const SC_LINK_ALLOWED_PORTS = [80, 443];

function sc_link_out(array $data): void
{
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function sc_link_ip_is_public(string $ip): bool
{
    // IPv4-mapped IPv6 (::ffff:a.b.c.d) -> judge the embedded IPv4.
    if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m)) {
        $ip = $m[1];
    }
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }
    // Rejects 10/8, 172.16/12, 192.168/16, fc00::/7, 0/8, 127/8, 169.254/16,
    // 240/4, ::1, fe80::/10 and other reserved ranges.
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return false;
    }
    if (strpos($ip, ':') === false) {
        $long = ip2long($ip);
        if ($long === false) return false;
        // 100.64.0.0/10 (carrier-grade NAT) and 192.0.0.0/24, 198.18.0.0/15 (benchmarking)
        $ranges = [['100.64.0.0', 10], ['192.0.0.0', 24], ['198.18.0.0', 15]];
        foreach ($ranges as [$base, $bits]) {
            $mask = -1 << (32 - $bits);
            if ((($long & $mask) === (ip2long($base) & $mask))) return false;
        }
    } else {
        $lower = strtolower($ip);
        // IPv6 unique-local / link-local / site-local / unspecified are caught above on
        // most PHP builds, but be explicit.
        if ($lower === '::' || $lower === '::1' || preg_match('/^(fc|fd|fe8|fe9|fea|feb|fec|fed|fee|fef)/', $lower)) {
            return false;
        }
    }
    return true;
}

/**
 * Validate one URL hop. Returns [host, port, ip] or a string error code.
 */
function sc_link_validate_hop(string $url)
{
    $p = parse_url($url);
    if ($p === false || empty($p['scheme']) || empty($p['host'])) return 'format';
    $scheme = strtolower($p['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') return 'scheme';
    if (isset($p['user']) || isset($p['pass'])) return 'credentials';

    $port = isset($p['port']) ? (int)$p['port'] : ($scheme === 'https' ? 443 : 80);
    if (!in_array($port, SC_LINK_ALLOWED_PORTS, true)) return 'port';

    $host = trim($p['host'], '[]');
    if (strcasecmp($host, 'localhost') === 0 || substr($host, -6) === '.local' || substr($host, -9) === '.internal') {
        return 'blocked';
    }

    // Collect every address the name resolves to (A + AAAA).
    $ips = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips[] = $host;
    } else {
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $r) {
                if (!empty($r['ip'])) $ips[] = $r['ip'];
                elseif (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
            }
        }
        if (!$ips) {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) $ips = $v4;
        }
    }
    if (!$ips) return 'dns';

    foreach ($ips as $ip) {
        if (!sc_link_ip_is_public($ip)) return 'blocked';
    }
    return [$host, $port, $ips[0], $scheme];
}

/**
 * One request to a validated hop. Returns [statusCode, locationHeader|null, curlError].
 */
function sc_link_request(string $url, string $method, string $host, int $port, string $ip): array
{
    $location = null;
    $ch = curl_init($url);
    $resolveIp = strpos($ip, ':') !== false ? "[{$ip}]" : $ip;
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => $method === 'HEAD',
        CURLOPT_RANGE => $method === 'GET' ? '0-256' : null,
        CURLOPT_FOLLOWLOCATION => false,                 // we follow manually
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_RESOLVE => ["{$host}:{$port}:{$resolveIp}"], // pin to the validated address
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_MAXFILESIZE => 1048576,
        CURLOPT_USERAGENT => 'SC-ArticleCreator-LinkChecker/1.1',
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$location) {
            if (stripos($line, 'location:') === 0) $location = trim(substr($line, 9));
            return strlen($line);
        },
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $location, $err];
}

/** Resolve a Location header against the URL it came from. */
function sc_link_resolve_location(string $base, string $loc): string
{
    if (preg_match('#^https?://#i', $loc)) return $loc;
    $b = parse_url($base);
    $origin = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
    if (strpos($loc, '//') === 0) return $b['scheme'] . ':' . $loc;
    if ($loc !== '' && $loc[0] === '/') return $origin . $loc;
    $dir = isset($b['path']) ? preg_replace('#/[^/]*$#', '/', $b['path']) : '/';
    return $origin . $dir . $loc;
}

$url = trim($_GET['url'] ?? ($_POST['url'] ?? ''));

if ($url === '') {
    sc_link_out(['ok' => false, 'reason' => 'empty', 'message' => 'No URL supplied']);
}
if (strlen($url) > 2048 || !preg_match('#^https?://[^\s]+\.[^\s]+#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
    sc_link_out(['ok' => false, 'reason' => 'format', 'message' => 'Not a valid http(s) URL']);
}
if (!function_exists('curl_init')) {
    // get_headers() follows redirects blindly, so we refuse to fall back to it.
    sc_link_out(['ok' => false, 'reason' => 'unavailable', 'message' => 'Link checking needs the PHP curl extension']);
}

$blockedMessages = [
    'format'      => 'Not a valid http(s) URL',
    'scheme'      => 'Only http and https links can be checked',
    'credentials' => 'Links with a username or password are not allowed',
    'port'        => 'Only standard web ports (80 and 443) can be checked',
    'blocked'     => 'This address is not allowed (private or internal network)',
    'dns'         => 'Could not find this host',
];

$current = $url;
$statusCode = 0;
$reason = null;

for ($hop = 0; $hop <= SC_LINK_MAX_REDIRECTS; $hop++) {
    $v = sc_link_validate_hop($current);
    if (is_string($v)) {
        $isRedirect = $hop > 0;
        sc_link_out([
            'ok' => false,
            'reason' => $v === 'dns' ? 'unreachable' : 'blocked',
            'message' => ($isRedirect ? 'Redirects to a link that is not allowed: ' : '') . ($blockedMessages[$v] ?? 'Not allowed'),
        ]);
    }
    [$host, $port, $ip] = $v;

    // HEAD first, then a ranged GET (some servers reject HEAD).
    $code = 0; $loc = null; $err = '';
    foreach (['HEAD', 'GET'] as $method) {
        [$code, $loc, $err] = sc_link_request($current, $method, $host, $port, $ip);
        if ($code > 0 && !($method === 'HEAD' && in_array($code, [405, 501], true))) break;
    }

    if ($code >= 300 && $code < 400 && $loc) {
        if ($hop === SC_LINK_MAX_REDIRECTS) {
            sc_link_out(['ok' => false, 'status' => $code, 'reason' => 'redirects', 'message' => 'Too many redirects']);
        }
        $current = sc_link_resolve_location($current, $loc);
        continue;
    }

    $statusCode = $code;
    $reason = $err;
    break;
}

if (!$statusCode) {
    sc_link_out(['ok' => false, 'reason' => 'unreachable', 'message' => 'Could not reach this URL' . ($reason ? " ({$reason})" : '')]);
}

$ok = $statusCode >= 200 && $statusCode < 400;
sc_link_out([
    'ok' => $ok,
    'status' => $statusCode,
    'reason' => $ok ? 'reachable' : 'http_error',
    'message' => $ok ? 'Link looks good' : "Server responded with HTTP {$statusCode}",
]);
