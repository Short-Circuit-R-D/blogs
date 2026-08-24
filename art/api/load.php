<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_admin();

$filename = $_GET['file'] ?? '';
if ($filename === '') {
    sc_json(['error' => 'Missing file param'], 400);
}

$path = sc_article_path($filename);
if (!file_exists($path)) {
    sc_json(['error' => 'File not found'], 404);
}

sc_json([
    'ok'       => true,
    'filename' => basename($path),
    'content'  => file_get_contents($path),
    'modified' => date(DATE_ATOM, filemtime($path)),
]);
