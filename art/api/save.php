<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sc_json(['error' => 'POST only'], 405);
}

$raw = file_get_contents('php://input');
$body = json_decode($raw, true);

if (!is_array($body) || !isset($body['filename']) || !isset($body['content'])) {
    sc_json(['error' => 'Missing filename or content'], 400);
}

$filename = sc_safe_filename((string) $body['filename']);
$content  = (string) $body['content'];
$articleId = isset($body['article_id']) ? (int)$body['article_id'] : 0;

if ($articleId) {
    $article = sc_cms_article($articleId);
    if (!$article) sc_json(['error' => 'CMS article not found'], 404);
    // A CMS article always owns one predictable Markdown file; this avoids a
    // filename change accidentally disconnecting it from its public page.
    $filename = $article['slug'] . '-' . $article['id'];
}

$path = sc_article_path($filename);
$isNew = !file_exists($path);

if (file_put_contents($path, $content) === false) {
    sc_json(['error' => 'Could not write file'], 500);
}

if ($articleId) {
    $markdownTitle = '';
    if (preg_match('/^#\s+(.+)$/mu', $content, $matches)) {
        $markdownTitle = trim($matches[1]);
    }
    if ($markdownTitle !== '') {
        db()->prepare('UPDATE articles SET markdown_path = ?, title = ? WHERE id = ?')->execute([sc_article_relative_path(basename($path)), mb_substr($markdownTitle, 0, 160), $articleId]);
    } else {
        db()->prepare('UPDATE articles SET markdown_path = ? WHERE id = ?')->execute([sc_article_relative_path(basename($path)), $articleId]);
    }
}

sc_json([
    'ok'       => true,
    'filename' => basename($path),
    'isNew'    => $isNew,
    'savedAt'  => date(DATE_ATOM),
]);
