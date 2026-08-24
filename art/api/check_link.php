<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_admin();
header('Content-Type: application/json');

$url = trim($_GET['url'] ?? ($_POST['url'] ?? ''));

if ($url === '') {
    echo json_encode(['ok' => false, 'reason' => 'empty', 'message' => 'No URL supplied']);
    exit;
}

// 1) Format check
if (!preg_match('#^https?://[^\s]+\.[^\s]+#i', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
    echo json_encode(['ok' => false, 'reason' => 'format', 'message' => 'Not a valid http(s) URL']);
    exit;
}

// 2) Reachability check (HEAD, falling back to a ranged GET — some
// servers reject HEAD). Short timeout so the UI never hangs on a dead link.
$statusCode = null;
$reason = null;

if (function_exists('curl_init')) {
    foreach (['HEAD', 'GET'] as $method) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => $method === 'HEAD',
            CURLOPT_RANGE => $method === 'GET' ? '0-256' : null,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'SC-ArticleCreator-LinkChecker/1.0',
        ]);
        curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($statusCode > 0) break; // got a real response, no need to retry with GET
        $reason = $err;
    }
} else {
    $headers = @get_headers($url, 1);
    if ($headers && isset($headers[0])) {
        if (preg_match('/(\d{3})/', $headers[0], $m)) $statusCode = (int)$m[1];
    }
}

if (!$statusCode) {
    echo json_encode(['ok' => false, 'reason' => 'unreachable', 'message' => 'Could not reach this URL' . ($reason ? " ({$reason})" : '')]);
    exit;
}

$ok = $statusCode >= 200 && $statusCode < 400;
echo json_encode([
    'ok' => $ok,
    'status' => $statusCode,
    'reason' => $ok ? 'reachable' : 'http_error',
    'message' => $ok ? 'Link looks good' : "Server responded with HTTP {$statusCode}",
]);
