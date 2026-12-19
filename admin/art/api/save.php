<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();
sc_require_csrf();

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
$hint = (isset($body['meta']) && is_array($body['meta'])) ? $body['meta'] : [];   // title / summary / topic from an imported zip's front matter

$article = null;
if ($articleId) {
    $article = sc_cms_article($articleId);
    if (!$article) sc_json(['error' => 'CMS article not found'], 404);
    if (!sc_can_edit_article($article)) sc_json(['error' => sc_edit_denied_message($article)], 403);
    // A CMS article keeps ONE Markdown file for its whole life: the file it is already linked to, so a slug or
    // title change can never disconnect it from its public page. Only a row with no file yet gets slug-id.
    $filename = !empty($article['markdown_path'])
        ? basename((string)$article['markdown_path'])
        : $article['slug'] . '-' . $article['id'];
} else {
    // Saving by file name: if that file already belongs to a CMS article the same rule applies as above.
    $linked = sc_cms_article_by_file($filename);
    if ($linked) {
        if (!sc_can_edit_article($linked)) sc_json(['error' => sc_edit_denied_message($linked)], 403);
        $article = $linked;
        $articleId = (int)$linked['id'];
    } elseif (!can('articles.create') && !can('articles.update_any')) {
        sc_json(['error' => 'You are not allowed to create articles.'], 403);
    }
}

$path = sc_article_path($filename);
$isNew = !file_exists($path);
$created = false;

if (!$article) {
    // A free-standing draft used to be saved as a bare .md file that no page could ever show. Saving now ALWAYS
    // gives it an article row (unpublished draft, owned by the person saving) so it can be named, tagged and
    // published from the Details panel without leaving the editor.
    $title = trim((string)($hint['title'] ?? ''));
    if ($title === '') $title = sc_md_title($content);
    if ($title === '') $title = trim(str_replace(['-', '_'], ' ', $filename));
    $title = mb_substr($title, 0, 160);
    $excerpt = trim((string)($hint['summary'] ?? ''));
    if ($excerpt === '') $excerpt = sc_md_excerpt($content);
    if ($excerpt === '') $excerpt = $title;
    $excerpt = mb_substr($excerpt, 0, 300);
    $tag = trim((string)($hint['topic'] ?? ''));
    $tag = $tag !== '' ? mb_substr($tag, 0, 40) : 'Topic';

    $pdo = db();
    $oldPath = $isNew ? null : $path;   // an existing orphan file is adopted: it moves to slug-id.md
    try {
        $pdo->beginTransaction();
        $slug = sc_unique_slug($title, $filename);
        $withUuid = articleUuidColumnExists();
        $cols = ($withUuid ? 'uuid, ' : '') . 'slug, tag, icon, title, excerpt, intro, why_text, is_published, sort_order, author_user_id';
        $vals = array_merge($withUuid ? [newUuidV4()] : [], [$slug, $tag, 'standard', $title, $excerpt, $excerpt, '', 0, 0, currentUserId()]);
        $pdo->prepare('INSERT INTO articles (' . $cols . ') VALUES (' . implode(',', array_fill(0, count($vals), '?')) . ')')->execute($vals);
        $articleId = (int)$pdo->lastInsertId();

        $filename = $slug . '-' . $articleId;
        $path = sc_article_path($filename);
        if (file_put_contents($path, $content) === false) throw new RuntimeException('Could not write file');
        $pdo->prepare('UPDATE articles SET markdown_path = ? WHERE id = ?')->execute([sc_article_relative_path(basename($path)), $articleId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        sc_json(['error' => 'Could not create the article: ' . $ex->getMessage()], 500);
    }
    if ($oldPath && realpath($oldPath) !== realpath($path) && is_file($oldPath)) @unlink($oldPath);
    if (function_exists('taxApplyPrimaryTag') === false) {
        $tax = __DIR__ . '/../../../includes/taxonomy.php';
        if (is_file($tax)) require_once $tax;
    }
    if (function_exists('taxApplyPrimaryTag')) { try { taxApplyPrimaryTag($articleId, $tag); } catch (Throwable $e) { error_log('[art] tag: ' . $e->getMessage()); } }
    $created = true;
    $isNew = true;
} else {
    if (file_put_contents($path, $content) === false) {
        sc_json(['error' => 'Could not write file'], 500);
    }
    // The dashboard owns articles.title. Saving the body here only links the Markdown file; a "# Title" line inside
    // the file is a working heading and is never copied into the database (it is also hidden on the public page).
    db()->prepare('UPDATE articles SET markdown_path = ? WHERE id = ?')->execute([sc_article_relative_path(basename($path)), $articleId]);
}

$fresh = sc_cms_article($articleId);
sc_json([
    'ok'       => true,
    'filename' => basename($path),
    'isNew'    => $isNew,
    'created'  => $created,
    'savedAt'  => date(DATE_ATOM),
    'article'  => $fresh ? sc_article_meta($fresh) : null,
]);
