<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();

$filename = $_GET['file'] ?? '';
if ($filename === '') {
    sc_json(['error' => 'Missing file param'], 400);
}

$path = sc_article_path($filename);
if (!file_exists($path)) {
    sc_json(['error' => 'File not found'], 404);
}
if (!sc_can_read_file($filename)) {
    sc_json(['error' => 'You are not allowed to open this article.'], 403);
}

$linkedArticle = sc_cms_article_by_file($filename);
sc_json([
    'ok'       => true,
    'article_id' => $linkedArticle ? (int)$linkedArticle['id'] : null,
    'article_uuid' => $linkedArticle ? (string)($linkedArticle['uuid'] ?? '') : '',
    'filename' => basename($path),
    'content'  => file_get_contents($path),
    'modified' => date(DATE_ATOM, filemtime($path)),
]);
