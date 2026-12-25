<?php
/**
 * Details panel of the Article Creator: title, slug, tag, excerpt and published state of the CMS article
 * that the open Markdown file belongs to.
 *   GET  api/meta.php?article_id=N   -> current values
 *   POST api/meta.php  {article_id, title, slug, tag, excerpt, is_published}
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();

$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$body = [];
if ($isPost) {
    sc_require_csrf();
    $body = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($body)) sc_json(['error' => 'Bad request'], 400);
}
$id = (int)($isPost ? ($body['article_id'] ?? 0) : ($_GET['article_id'] ?? 0));
$article = $id ? sc_cms_article($id) : null;
if (!$article) sc_json(['error' => 'Save the article first, then set its details.'], 404);
if (!sc_can_edit_article($article)) sc_json(['error' => sc_edit_denied_message($article)], 403);

if (!$isPost) sc_json(['ok' => true, 'article' => sc_article_meta($article)]);

$title     = mb_substr(trim((string)($body['title'] ?? '')), 0, 160);
$titleAr   = mb_substr(trim((string)($body['title_ar'] ?? '')), 0, 160);
$tag       = mb_substr(trim((string)($body['tag'] ?? '')), 0, 40);
$tagAr     = mb_substr(trim((string)($body['tag_ar'] ?? '')), 0, 40);
$excerpt   = mb_substr(trim((string)($body['excerpt'] ?? '')), 0, 300);
$excerptAr = mb_substr(trim((string)($body['excerpt_ar'] ?? '')), 0, 300);
$slugIn    = trim((string)($body['slug'] ?? ''));
if ($title === '')   sc_json(['error' => 'Title (English) is required.'], 422);
if ($excerpt === '') sc_json(['error' => 'Excerpt (English) is required (it is the summary shown on the article cards).'], 422);

$slug = $slugIn !== '' ? slugify($slugIn) : slugify($title);
if ($slug === '') $slug = (string)$article['slug'];
if (isUuidV4($slug)) sc_json(['error' => 'The slug cannot look like a UUID. Use a readable slug.'], 422);
$dup = db()->prepare('SELECT id FROM articles WHERE slug = ? AND id <> ?');
$dup->execute([$slug, $id]);
if ($dup->fetch()) sc_json(['error' => 'Another article already uses that slug.'], 422);

if (isset($body['category_ids']) && is_array($body['category_ids']) && can('articles.categorize')) {
    require_once __DIR__ . '/../../../includes/taxonomy.php';
    $r = articleSetCategories((int)currentUserId(), $id, $body['category_ids']);
    if (!$r['ok']) sc_json(['error' => $r['error']], 422);
}

$published = (int)$article['is_published'];
if (can('articles.publish')) $published = !empty($body['is_published']) ? 1 : 0;   // without articles.publish the state never changes here

db()->prepare('UPDATE articles SET title = ?, title_ar = ?, slug = ?, excerpt = ?, excerpt_ar = ?, intro = ?, intro_ar = ?, tag_ar = ?, is_published = ? WHERE id = ?')
    ->execute([$title, $titleAr ?: null, $slug, $excerpt, $excerptAr ?: null, $excerpt, $excerptAr ?: null, $tagAr ?: null, $published, $id]);

if ($tag !== '' && strcasecmp($tag, 'topic') !== 0) {
    db()->prepare('UPDATE articles SET tag = ? WHERE id = ?')->execute([$tag, $id]);
    $tax = __DIR__ . '/../../../includes/taxonomy.php';
    if (is_file($tax)) {
        require_once $tax;
        if (function_exists('taxApplyPrimaryTag')) { try { taxApplyPrimaryTag($id, $tag); } catch (Throwable $e) { error_log('[art] tag: ' . $e->getMessage()); } }
    }
}

sc_json(['ok' => true, 'article' => sc_article_meta(sc_cms_article($id))]);
