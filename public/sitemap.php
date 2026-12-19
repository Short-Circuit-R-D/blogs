<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sitemap_build.php';

require_once __DIR__ . '/../includes/settings.php';

header('Content-Type: application/xml; charset=UTF-8');
header('X-Robots-Tag: noindex');

$type = strtolower(trim((string)($_GET['type'] ?? 'all')));
if (!in_array($type, ['all', 'pages', 'articles', 'topics'], true)) {
    $type = 'all';
}

if ($type === 'topics' && !settingBool('community.topics_enabled', true)) {
    http_response_code(404);
    exit;
}

echo sitemapXmlFor($type);
sitemapWriteFiles();
