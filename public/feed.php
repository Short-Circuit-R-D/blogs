<?php
/** JSON feed for server-to-server use: GET /feed (list) or /feed?slug=x (one article). */
require_once __DIR__ . '/../includes/embed.php';

function feedOut(int $status, array $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!settingBool('api.feed_enabled')) feedOut(404, ['error' => 'The feed is switched off.']);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') feedOut(405, ['error' => 'Use GET.']);
// A browser sends Origin: the secret must stay on the other site's server.
if (!empty($_SERVER['HTTP_ORIGIN'])) feedOut(403, ['error' => 'Call this from your server, not from the browser.']);

$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
$secret = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? $m[1] : (string)($_SERVER['HTTP_X_FEED_SECRET'] ?? '');
if (!embedClientBySecret($secret)) feedOut(401, ['error' => 'Missing or wrong secret.']);

function feedArticle(array $a): array
{
    return [
        'title'      => $a['title'],
        'slug'       => $a['slug'],
        'tag'        => $a['tag'],
        'excerpt'    => $a['excerpt'],
        'image'      => mediaAbsUrl($a['image_url'] ?? '') ?: null,
        'url'        => articlePermalink($a['slug']),
        'categories' => array_column($a['categories'] ?? [], 'name'),
        'updated_at' => $a['updated_at'] ?? $a['created_at'] ?? null,
    ];
}

$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug !== '') {
    $st = db()->prepare('SELECT * FROM articles WHERE slug = ? AND is_published = 1');
    $st->execute([$slug]);
    $row = $st->fetch();
    if (!$row) feedOut(404, ['error' => 'Article not found.']);
    $row = attachArticleCategories([$row])[0];
    $md = articleMarkdownContent($row);
    if ($md === '') $md = trim(implode("\n\n", array_unique(array_filter([$row['intro'] ?? '', $row['why_text'] ?? '']))));
    ob_start();
    renderArticleMarkdown(articleMarkdownStripTitle($md));
    $html = str_replace('src="' . appRootBase() . '/uploads/', 'src="' . publicSiteUrl('uploads') . '/', ob_get_clean());
    feedOut(200, ['article' => feedArticle($row) + ['markdown' => $md, 'html' => $html]]);
}

$page = max(1, (int)($_GET['page'] ?? 1));
$per  = max(1, min(50, (int)($_GET['per_page'] ?? 12)));
$r = paginateArticles('', $page, $per);
feedOut(200, ['page' => $page, 'per_page' => $per, 'total' => $r['total'], 'total_pages' => $r['totalPages'],
              'articles' => array_map('feedArticle', $r['rows'])]);
