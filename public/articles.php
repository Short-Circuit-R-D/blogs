<?php
require_once __DIR__ . '/../includes/auth_user.php';

$q     = trim($_GET['q'] ?? '');
$topic = trim($_GET['topic'] ?? '');
$category = trim($_GET['category'] ?? '');
$page  = max(1, (int)($_GET['page'] ?? 1));
$result = paginateArticles($q, $page, 12, $topic, $category);

if (isset($_GET['partial'])) {
    header('Content-Type: application/json; charset=utf-8');
    ob_start();
    foreach ($result['rows'] as $a) {
        include __DIR__ . '/partials_article_card.php';
    }
    $html = ob_get_clean();
    echo json_encode([
        'html'    => $html,
        'page'    => $result['page'],
        'hasMore' => $result['page'] < $result['totalPages'],
        'total'   => $result['total'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$topics         = getArticleTopics();
$categories     = publicCategories();
$categoryName   = '';
foreach ($categories as $c) { if ($c['slug'] === $category) $categoryName = $c['name']; }
$followedTopics = currentUser() ? getUserSubscribedTopics((int)currentUser()['id']) : [];
$hasMore        = $result['page'] < $result['totalPages'];

$pageTitle = $categoryName !== '' ? $categoryName . ' Lighting Articles' : ($topic !== ''
    ? $topic . ' Lighting Guides'
    : 'Lighting Articles, Parameters & Standards Guides');
$pageDescription = $topic !== ''
    ? 'Lighting articles and technical guides about ' . $topic . ' from Short Circuit Company.'
    : 'Browse lighting parameter explainers, EN 12464-1 guides, CRI, CCT, lux, UGR, and design articles from Short Circuit Company.';
$pageCanonical = $category !== '' && $categoryName !== ''
    ? publicSiteUrl('articles?category=' . rawurlencode($category))
    : ($topic !== ''
    ? publicSiteUrl('articles?topic=' . rawurlencode($topic))
    : publicSiteUrl('articles'));
$pageRobots = $q !== '' ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
$pageJsonLd = [[
    '@type' => 'CollectionPage',
    'name' => $pageTitle,
    'url' => $pageCanonical,
    'description' => $pageDescription,
    'isPartOf' => ['@id' => publicSiteUrl() . '#website'],
    'inLanguage' => currentLang(),
]];
include __DIR__ . '/partials_header.php';
?>

<div class="wrap hero" style="padding-bottom:0;">
  <p class="eyebrow"><?= e(t('articles.eyebrow')) ?></p>
  <h1 class="headline"><?= e(t('articles.headline_1')) ?> <span style="color:var(--sc-red);"><?= e(t('articles.headline_2')) ?></span></h1>
  <p class="sub"><?= e(t('articles.sub')) ?></p>
  <div class="divider"></div>
</div>

<div class="wrap section" style="border-top:none;">

  <div class="search-panel">
    <form method="get" action="articles" class="search-panel-form">
      <?php if ($topic !== ''): ?><input type="hidden" name="topic" value="<?= e($topic) ?>"><?php endif; ?>
      <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
      <div class="search-input-pill">
        <svg class="search-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.8"/><path d="M21 21l-4.3-4.3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= e(t('articles.search_ph')) ?>" autofocus>
        <?php if ($q !== ''): ?><a class="search-clear-x" href="<?= e('articles' . ($topic !== '' || $category !== '' ? '?' . http_build_query(array_filter(['topic' => $topic, 'category' => $category])) : '')) ?>" title="Clear search">✕</a><?php endif; ?>
      </div>
      <button type="submit" class="search-submit-btn"><?= e(t('home.search_btn')) ?></button>
    </form>

    <?php
    $basePath = 'articles';
    include __DIR__ . '/partials_category_chips.php';
    include __DIR__ . '/partials_topic_chips.php';
    ?>
  </div>

  <?php if ($q !== '' || $topic !== '' || $category !== ''): ?>
    <p class="search-meta">
      <?= (int)$result['total'] ?> result<?= $result['total'] === 1 ? '' : 's' ?>
      <?= $q !== '' ? ' for "' . e($q) . '"' : '' ?>
      <?= $category !== '' && $categoryName !== '' ? ' in category <strong>' . e($categoryName) . '</strong>' : '' ?>
      <?= $topic !== '' ? ' in topic <strong>' . e($topic) . '</strong>' : '' ?>
      <a class="clear-search" href="articles"><?= e(t('articles.clear_all')) ?></a>
    </p>
  <?php endif; ?>

  <div class="article-grid" id="articlesGrid">
    <?php foreach ($result['rows'] as $a): include __DIR__ . '/partials_article_card.php'; endforeach; ?>
    <?php if (!$result['rows']): ?><p class="empty-note"><?= e(t('articles.no_match')) ?> <a href="articles"><?= e(t('articles.clear_search')) ?></a> <?= e(t('articles.to_see_all')) ?></p><?php endif; ?>
  </div>

  <?php if ($result['rows'] && $hasMore): ?>
  <div class="infinite-status" id="articlesSentinel"
       data-page="<?= (int)$result['page'] ?>"
       data-has-more="1"
       data-q="<?= e($q) ?>"
       data-topic="<?= e($topic) ?>"
       data-category="<?= e($category) ?>">
    <div class="infinite-spinner" aria-hidden="true"></div>
    <p><?= e(t('articles.loading')) ?></p>
  </div>
  <?php elseif ($result['rows']): ?>
  <p class="infinite-status infinite-end"><?= e(t('articles.end')) ?></p>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
