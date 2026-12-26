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
$lang = (($body['lang'] ?? 'en') === 'ar') ? 'ar' : 'en';
$hint = (isset($body['meta']) && is_array($body['meta'])) ? $body['meta'] : [];   // title / summary / topic from an imported zip's front matter

$article = null;
if ($articleId) {
    $article = sc_cms_article($articleId);
    if (!$article) sc_json(['error' => 'CMS article not found'], 404);
    if (!sc_can_edit_article($article)) sc_json(['error' => sc_edit_denied_message($article)], 403);
    // Keep ONE Markdown file per language for the article's whole life.
    if ($lang === 'ar') {
        $filename = !empty($article['markdown_path_ar'])
            ? basename((string)$article['markdown_path_ar'])
            : $article['slug'] . '-' . $article['id'] . '-ar';
    } else {
        $filename = !empty($article['markdown_path'])
            ? basename((string)$article['markdown_path'])
            : $article['slug'] . '-' . $article['id'];
    }
} else {
    // Saving by file name: if that file already belongs to a CMS article the same rule applies as above.
    $linked = sc_cms_article_by_file($filename);
    if ($linked) {
        if (!sc_can_edit_article($linked)) sc_json(['error' => sc_edit_denied_message($linked)], 403);
        $article = $linked;
        $articleId = (int)$linked['id'];
        // Never overwrite an article that is not the one open in the editor just because the typed name matches it.
        if (basename((string)($body['current_file'] ?? '')) !== basename(sc_article_path($filename))) {
            sc_json(['error' => 'Another article already uses this file name. Open that article to edit it, or choose a different name.'], 409);
        }
        // The file itself says which language it is, whatever the browser sent.
        $rel = sc_article_relative_path($filename);
        $lang = ($rel !== ($linked['markdown_path'] ?? null) && $rel === ($linked['markdown_path_ar'] ?? null)) ? 'ar' : 'en';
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
    // EN and AR must never share a file, and no two articles may share one. Fall back to the article's own name.
    $rel = sc_article_relative_path(basename($path));
    $other = $lang === 'ar' ? 'markdown_path' : 'markdown_path_ar';
    $taken = db()->prepare('SELECT COUNT(*) FROM articles WHERE id <> ? AND (markdown_path = ? OR markdown_path_ar = ?)');
    $taken->execute([$articleId, $rel, $rel]);
    if ($rel === (string)($article[$other] ?? '') || (int)$taken->fetchColumn() > 0) {
        $path = sc_article_path($article['slug'] . '-' . $article['id'] . ($lang === 'ar' ? '-ar' : ''));
        $isNew = !file_exists($path);
    }

    // Keep a copy of what is about to be overwritten.
    if (is_file($path)) {
        $backupDir = SC_ARTICLES_DIR . '/.backup';
        if (!is_dir($backupDir) && @mkdir($backupDir, 0775, true)) {
            @file_put_contents($backupDir . '/.htaccess', "Require all denied\n");
        }
        @copy($path, $backupDir . '/' . date('Ymd-His') . '-' . basename($path));
    }

    $saveContent = $content;
    if ($lang === 'ar') {
        $saveContent = ltrim(str_replace("\r\n", "\n", $saveContent));
        if (!preg_match('/^<!--\s*dir:\s*rtl\s*-->/i', $saveContent)) {
            $saveContent = "<!-- dir: rtl -->\n\n" . $saveContent;
        }
    }
    if (file_put_contents($path, $saveContent) === false) {
        sc_json(['error' => 'Could not write file'], 500);
    }
    $col = $lang === 'ar' ? 'markdown_path_ar' : 'markdown_path';
    db()->prepare("UPDATE articles SET $col = ? WHERE id = ?")->execute([sc_article_relative_path(basename($path)), $articleId]);
}

$fresh = sc_cms_article($articleId);
sc_json([
    'ok'       => true,
    'filename' => basename($path),
    'lang'     => $lang,
    'isNew'    => $isNew,
    'created'  => $created,
    'savedAt'  => date(DATE_ATOM),
    'article'  => $fresh ? sc_article_meta($fresh) : null,
]);
