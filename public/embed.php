<?php
/** The iframe view: /embed?key=pk_x (list) or &slug=x (one article). No session, no cookies, no menus. */
require_once __DIR__ . '/../includes/embed.php';

header('X-Robots-Tag: noindex');
$client = settingBool('api.embed_enabled') ? embedClientByKey((string)($_GET['key'] ?? '')) : null;
if (!$client) {
    http_response_code(404);
    header("Content-Security-Policy: frame-ancestors 'none'");
    exit('Not available.');
}
header_remove('X-Frame-Options');
header("Content-Security-Policy: frame-ancestors 'self' " . embedFrameAncestors($client['domain']));

$key  = $client['client_key'];
$slug = trim((string)($_GET['slug'] ?? ''));
$article = null;
$list = null;
if ($slug !== '') {
    $st = db()->prepare('SELECT * FROM articles WHERE slug = ? AND is_published = 1');
    $st->execute([$slug]);
    $article = $st->fetch() ?: null;
    if (!$article) http_response_code(404);
} else {
    $list = paginateArticles('', max(1, (int)($_GET['page'] ?? 1)), 12);
}
$link = fn(array $q) => 'embed?' . http_build_query(['key' => $key] + $q);
$css  = appRootBase() . '/public/assets/css/';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($article['title'] ?? 'Articles') ?></title>
<link rel="stylesheet" href="<?= e($css) ?>site.css">
<link rel="stylesheet" href="<?= e($css) ?>sc-text-style.css">
<style>
  html, body { min-height:0; height:auto; }
  body { margin:0; }
  .embed { padding:16px; }
  .embed img { max-width:100%; height:auto; }
  .embed-grid { display:grid; gap:16px; grid-template-columns:repeat(auto-fill,minmax(240px,1fr)); }
  .embed-card { display:block; border:1px solid #ddd; border-radius:10px; overflow:hidden; color:inherit; text-decoration:none; }
  .embed-card img { width:100%; aspect-ratio:16/9; object-fit:cover; display:block; }
  .embed-card div { padding:12px; }
  .embed-card { border-radius:12px; transition:border-color .15s; }
  .embed-card:hover, .embed-card:focus-visible { border-color:#eb1b26; }
  .embed-card strong { display:block; line-height:1.35; }
  .embed-card p { margin:6px 0 0; font-size:14px; opacity:.75; display:-webkit-box; -webkit-line-clamp:3; -webkit-box-orient:vertical; overflow:hidden; }
  .embed-nav a { display:inline-block; padding:8px 14px; border:1px solid #ddd; border-radius:8px; color:inherit; text-decoration:none; }
  .embed-nav { display:flex; justify-content:space-between; gap:12px; margin:16px 0 0; }
</style>
</head>
<body>
<div class="embed" id="embed">
<?php if ($article): ?>
  <p><a href="<?= e($link([])) ?>">← All articles</a></p>
  <h1><?= e($article['title']) ?></h1>
  <?php
    $md = articleMarkdownContent($article);
    if ($md === '') $md = trim(implode("\n\n", array_unique(array_filter([$article['intro'] ?? '', $article['why_text'] ?? '']))));
    renderArticleMarkdown(articleMarkdownStripTitle($md));
  ?>
  <p><a href="<?= e(articlePermalink($article['slug'])) ?>" target="_blank" rel="noopener">Read on Short Circuit ↗</a></p>
<?php elseif ($list): ?>
  <div class="embed-grid">
  <?php foreach ($list['rows'] as $a): ?>
    <a class="embed-card" href="<?= e($link(['slug' => $a['slug']])) ?>">
      <?php if (!empty($a['image_url'])): ?><img src="<?= e(mediaSrc($a['image_url'])) ?>" alt="" loading="lazy"><?php endif; ?>
      <div><strong><?= e($a['title']) ?></strong><p><?= e($a['excerpt']) ?></p></div>
    </a>
  <?php endforeach; ?>
  </div>
  <div class="embed-nav">
    <span><?php if ($list['page'] > 1): ?><a href="<?= e($link(['page' => $list['page'] - 1])) ?>">← Previous</a><?php endif; ?></span>
    <span><?php if ($list['page'] < $list['totalPages']): ?><a href="<?= e($link(['page' => $list['page'] + 1])) ?>">Next →</a><?php endif; ?></span>
  </div>
<?php else: ?>
  <p>Article not found. <a href="<?= e($link([])) ?>">All articles</a></p>
<?php endif; ?>
</div>
<script>
// Tell the parent page how tall we are, so the iframe has no inner scrollbar.
(function () {
  var box = document.getElementById('embed');
  function send() { parent.postMessage({ type: 'sc-embed-height', height: Math.ceil(box.getBoundingClientRect().height) }, '*'); }
  if (window.ResizeObserver) new ResizeObserver(send).observe(box);
  window.addEventListener('load', send);
})();
</script>
<script src="<?= e(appRootBase()) ?>/public/assets/js/sc-rich.js"></script>
</body>
</html>
