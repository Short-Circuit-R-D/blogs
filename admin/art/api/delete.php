<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();
sc_require_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sc_json(['error' => 'POST only'], 405);
}

$body = json_decode(file_get_contents('php://input'), true);
$filename = $body['filename'] ?? '';
if ($filename === '') {
    sc_json(['error' => 'Missing filename'], 400);
}

$path = sc_article_path($filename);
if (!file_exists($path)) {
    sc_json(['error' => 'File not found'], 404);
}

// Only free-standing drafts reach this point (linked files are refused below), so there is no owner: deleting needs
// articles.delete_any or articles.update_any.
if (!can('articles.delete_any') && !can('articles.update_any')) {
    sc_json(['error' => 'You are not allowed to delete files.'], 403);
}

$relativePath = sc_article_relative_path(basename($path));
$linked = db()->prepare('SELECT COUNT(*) FROM articles WHERE markdown_path = ?');
$linked->execute([$relativePath]);
if ((int)$linked->fetchColumn() > 0) {
    sc_json(['error' => 'This file is linked to a CMS article. Delete the article from the dashboard instead.'], 409);
}

unlink($path);
sc_json(['ok' => true]);
