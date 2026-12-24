<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/article_markdown.php';
require_once __DIR__ . '/../includes/article_links.php';

// Permanent link /a/{uuid}: 301 to the canonical /article/{slug}. Same rules as the slug
// route: published articles only; invalid, unknown or unpublished values act like an unknown slug.
if (isset($_GET['uuid'])) {
    $uuid = strtolower(trim((string)$_GET['uuid']));
    $target = null;
    if (isUuid($uuid) && articleUuidColumnExists()) {
        $stmt = db()->prepare('SELECT slug FROM articles WHERE uuid = ? AND is_published = 1');
        $stmt->execute([$uuid]);
        $target = $stmt->fetchColumn() ?: null;
    }
    if ($target === null) redirect('index.php');
    header('Location: ' . appUrl(articleUrl((string)$target)), true, 301);
    exit;
}

$slug = trim($_GET['slug'] ?? '');
if ($slug === '') redirect('index.php');

$stmt = db()->prepare('SELECT * FROM articles WHERE slug = ? AND is_published = 1');
$stmt->execute([$slug]);
$article = $stmt->fetch();
if (!$article) redirect('index.php');
$article = attachArticleCategories([$article])[0];

$stmt = db()->prepare('SELECT * FROM article_ranges WHERE article_id = ? ORDER BY sort_order ASC, id ASC');
$stmt->execute([$article['id']]);
$ranges = $stmt->fetchAll();

// Prev/next by the same ordering used on the listing pages, for quick reading flow.
$stmt = db()->prepare('SELECT slug, title FROM articles WHERE is_published = 1 AND (sort_order, id) < (?, ?) ORDER BY sort_order DESC, id DESC LIMIT 1');
$stmt->execute([$article['sort_order'], $article['id']]);
$prevArticle = $stmt->fetch();
$stmt = db()->prepare('SELECT slug, title FROM articles WHERE is_published = 1 AND (sort_order, id) > (?, ?) ORDER BY sort_order ASC, id ASC LIMIT 1');
$stmt->execute([$article['sort_order'], $article['id']]);
$nextArticle = $stmt->fetch();

$heroImage = !empty($article['article_cover_url']) ? $article['article_cover_url'] : ($article['image_url'] ?? null);
$hasCover = !empty($heroImage);
$dispTitle    = localizedField($article, 'title');
$dispTag      = localizedField($article, 'tag');
$dispExcerpt  = localizedField($article, 'excerpt');
$dispIntro    = localizedField($article, 'intro');
$dispWhy      = localizedField($article, 'why_text');
$dispPhysical = localizedField($article, 'physical_text');
$dispPhysio   = localizedField($article, 'physio_text');
$dispPsycho   = localizedField($article, 'psycho_text');
$dispFormulaNote = localizedField($article, 'formula_note');
$dispSimLabel = localizedField($article, 'simulator_label');
$arBodyMissing = currentLang() === 'ar' && empty($article['markdown_path_ar']) && trim((string)($article['title_ar'] ?? '')) === '';
$markdown = localizedArticleMarkdown($article);
$articleIsRtl = isRtl() || (bool)preg_match('/^(?:\xEF\xBB\xBF)?\s*<!--\s*dir:\s*rtl\s*-->/i', $markdown);
$relatedArticles = getRelatedArticles((int)$article['id'], true); // published targets only
$commentError = null;
$me = currentUser();
$meUid = $me ? (int)$me['id'] : 0;
$meIsSuper = $meUid > 0 && isSuperAdminUser($meUid);
$meCanManageComments = $meUid > 0 && userCan($meUid, 'comments.manage');
$meCanDeleteOwn = $meUid > 0 && userCan($meUid, 'comments.delete_own');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = (string)($_POST['action'] ?? '');
    if ($postAction === 'comment') {
        userCsrfCheck();
        if (!$me) {
            $_SESSION['post_login_redirect'] = articleUrl($article['slug']);
            redirect('login');
        }
        $body = trim($_POST['body'] ?? '');
        if ($body === '') {
            $commentError = t('comment.err_empty');
        } elseif (!addArticleComment((int)$article['id'], $meUid, $body)) {
            $commentError = t('comment.err_len');
        } else {
            redirect(articleUrl($article['slug']) . '#discussion');
        }
    } elseif ($postAction === 'delete_comment') {
        userCsrfCheck();
        if (!$me) redirect('login');
        $cid = (int)($_POST['comment_id'] ?? 0);
        $r = softDeleteArticleComment($cid, $meUid);
        if (!$r['ok']) $commentError = $r['error'];
        else redirect(articleUrl($article['slug']) . '#discussion');
    } elseif ($postAction === 'restore_comment') {
        userCsrfCheck();
        if (!$me) redirect('login');
        $cid = (int)($_POST['comment_id'] ?? 0);
        $r = restoreArticleComment($cid, $meUid);
        if (!$r['ok']) $commentError = $r['error'];
        else redirect(articleUrl($article['slug']) . '#discussion');
    } elseif ($postAction === 'hard_delete_comment') {
        userCsrfCheck();
        if (!$me) redirect('login');
        $cid = (int)($_POST['comment_id'] ?? 0);
        $r = hardDeleteArticleComment($cid, $meUid);
        if (!$r['ok']) $commentError = $r['error'];
        else redirect(articleUrl($article['slug']) . '#discussion');
    }
}

$comments = getArticleComments((int)$article['id'], $meIsSuper);
$article['view_count'] = recordContentView('article', (int)$article['id']);
require_once __DIR__ . '/../includes/seo.php';

$pageTitle = $dispTitle;
$pageDescription = shareMetaDescription($dispIntro, $dispExcerpt);
$pageOgType = 'article';
$pageCanonical = articlePermalink($article['slug']);
$pageOgImage = !empty($heroImage) ? mediaAbsUrl($heroImage) : defaultOgImageUrl();
$pageJsonLd = [
    seoBreadcrumbList([
        ['name' => 'Home', 'url' => publicSiteUrl()],
        ['name' => 'Articles', 'url' => publicSiteUrl('articles')],
        ['name' => $dispTitle, 'url' => $pageCanonical],
    ]),
    [
        '@type' => 'Article',
        'headline' => $dispTitle,
        'description' => $pageDescription,
        'image' => $pageOgImage,
        'datePublished' => date('c', strtotime($article['created_at'] ?? 'now')),
        'dateModified' => date('c', strtotime($article['updated_at'] ?? $article['created_at'] ?? 'now')),
        'mainEntityOfPage' => $pageCanonical,
        'author' => [
            '@type' => 'Organization',
            'name' => 'Short Circuit Company',
            'url' => publicSiteUrl(),
        ],
        'publisher' => [
            '@type' => 'Organization',
            'name' => 'Short Circuit Company',
            'logo' => ['@type' => 'ImageObject', 'url' => defaultLogoUrl()],
        ],
        'articleSection' => $dispTag ?: 'Lighting',
        'inLanguage' => currentLang(),
        'interactionStatistic' => [
            '@type' => 'InteractionCounter',
            'interactionType' => 'https://schema.org/ReadAction',
            'userInteractionCount' => (int)$article['view_count'],
        ],
    ],
];
include __DIR__ . '/partials_header.php';
?>

<?php if ($hasCover): ?>
<div class="article-hero-cover" style="background-image:url('<?= e(mediaSrc($heroImage)) ?>');">
  <div class="article-hero-overlay">
    <div class="wrap">
      <a class="back-btn back-btn-light" href="articles"><?= e(t('article.back')) ?></a>
      <p class="eyebrow"><?= e(t('article.eyebrow')) ?> <?= e($dispTag) ?></p>
      <h1 class="article-hero-title"><?= e($dispTitle) ?></h1>
      <?php if (!empty($article['categories'])): ?><div class="article-cats"><?php foreach ($article['categories'] as $c): ?><a class="cat-pill" href="<?= e('articles?' . http_build_query(['category' => $c['slug']])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?></div><?php endif; ?>
      <?php renderViewCount((int)$article['view_count'], false, true); ?>
    </div>
  </div>
</div>
<?php else: ?>
<div class="article-hero-typographic">
  <div class="wrap">
    <a class="back-btn back-btn-light" href="articles"><?= e(t('article.back')) ?></a>
    <p class="eyebrow"><?= e(t('article.eyebrow')) ?> <?= e($dispTag) ?></p>
    <h1 class="article-hero-title"><?= e($dispTitle) ?></h1>
    <?php if (!empty($article['categories'])): ?><div class="article-cats"><?php foreach ($article['categories'] as $c): ?><a class="cat-pill" href="<?= e('articles?' . http_build_query(['category' => $c['slug']])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?></div><?php endif; ?>
    <?php renderViewCount((int)$article['view_count'], false, true); ?>
    <span class="article-hero-glyph"><?= iconSvg($article['icon']) ?></span>
  </div>
</div>
<?php endif; ?>

<div class="wrap section" style="border-top:none;">
  <?php if ($arBodyMissing): ?>
    <div class="alert" style="margin-bottom:var(--space-md);"><?= e(t('article.ar_missing')) ?></div>
  <?php endif; ?>
  <?php renderShareBar(articlePermalink($article['slug']), $dispTitle, $dispIntro ?: $dispExcerpt, false, 'article', (string)$article['slug']); ?>

  <p class="article-intro"><?= nl2br(e($dispIntro)) ?></p>

  <?php if ($article['tag']):
    $followingThis = currentUser() && isSubscribedToTopic((int)currentUser()['id'], $article['tag']);
    $followReturn  = articleUrl($article['slug']);
  ?>
  <form method="post" action="topic_subscribe.php" class="topic-follow-banner">
    <input type="hidden" name="topic" value="<?= e($article['tag']) ?>">
    <input type="hidden" name="return" value="<?= e($followReturn) ?>">
    <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
    <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 3C9.79 3 8 4.79 8 7v3.28c0 .57-.2 1.12-.57 1.55L6 13.5c-.9 1.05-.16 2.68 1.22 2.68h9.56c1.38 0 2.12-1.63 1.22-2.68l-1.43-1.67A2.4 2.4 0 0 1 16 10.28V7c0-2.21-1.79-4-4-4Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M9.5 18a2.5 2.5 0 0 0 5 0" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
    <span><?= $followingThis ? sprintf(t('article.following_msg'), e($dispTag)) : sprintf(t('article.follow_msg'), e($dispTag)) ?></span>
    <button type="submit"><?= e($followingThis ? t('article.following') : t('article.follow')) ?></button>
  </form>
  <?php endif; ?>

  <?php if ($markdown !== ''): ?>
    <?php renderArticleMarkdown(articleMarkdownStripTitle($markdown)); ?>
  <?php else: ?>
  <?php if ($dispWhy !== ''): ?>
  <div class="article-why"><p><?= nl2br(e($dispWhy)) ?></p></div>
  <?php endif; ?>

  <?php
    $sciTabs = [];
    if ($dispPhysical !== '') $sciTabs['physical'] = ['label' => t('article.sci_physical'), 'text' => $dispPhysical];
    if ($dispPhysio !== '')   $sciTabs['physio']   = ['label' => t('article.sci_physio'),   'text' => $dispPhysio];
    if ($dispPsycho !== '')   $sciTabs['psycho']   = ['label' => t('article.sci_psycho'),   'text' => $dispPsycho];
  ?>
  <?php if ($sciTabs): ?>
  <div class="science-block">
    <p class="section-label"><?= e(t('article.science')) ?></p>
    <div class="science-tabs" role="tablist">
      <?php foreach ($sciTabs as $key => $tab): ?>
      <button type="button" class="sci-tab<?= $key === array_key_first($sciTabs) ? ' active' : '' ?>" data-sci-tab="<?= e($key) ?>"><?= e($tab['label']) ?></button>
      <?php endforeach; ?>
    </div>
    <?php if ($article['formula_text']): ?>
    <div class="formula-box">
      <code><?= e($article['formula_text']) ?></code>
      <?php if ($dispFormulaNote !== ''): ?><p><?= e($dispFormulaNote) ?></p><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php foreach ($sciTabs as $key => $tab): ?>
    <div class="sci-panel<?= $key === array_key_first($sciTabs) ? ' active' : '' ?>" data-sci-panel="<?= e($key) ?>">
      <p><?= nl2br(e($tab['text'])) ?></p>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($ranges): ?>
  <p class="section-label"><?= e(t('article.ranges')) ?></p>
  <table class="spec-table">
    <thead><tr><th><?= e(t('article.stage')) ?></th><th><?= e(t('article.environment')) ?></th><th><?= e(t('article.range')) ?></th><th><?= e(t('article.notes')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($ranges as $r): ?>
      <tr>
        <td><?= e($r['stage_label']) ?></td>
        <td><?= e($r['environment_label']) ?></td>
        <td><?= e($r['range_text']) ?></td>
        <td><?= e($r['notes'] ?? '') ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php if ($article['simulator_url']): ?>
  <div class="sim-cta">
    <h4><?= e(t('article.test_live')) ?></h4>
    <p><?= e(t('article.test_live_sub')) ?></p>
    <a href="<?= e($article['simulator_url']) ?>" target="_blank" rel="noopener"><?= e($dispSimLabel ?: 'Open the full live simulator') ?> <?= isRtl() ? '←' : '→' ?></a>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <?php include __DIR__ . '/partials_related_articles.php'; ?>

  <?php if ($prevArticle || $nextArticle): ?>
  <div class="article-nav">
    <?php if ($prevArticle): ?>
      <a class="article-nav-link prev" href="<?= e(articleUrl($prevArticle['slug'])) ?>"><span><?= e(t('article.prev')) ?></span><strong><?= e($prevArticle['title']) ?></strong></a>
    <?php else: ?><span></span><?php endif; ?>
    <?php if ($nextArticle): ?>
      <a class="article-nav-link next" href="<?= e(articleUrl($nextArticle['slug'])) ?>"><span><?= e(t('article.next')) ?></span><strong><?= e($nextArticle['title']) ?></strong></a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <section class="discussion" id="discussion">
    <p class="section-label"><?= e(t('comment.section')) ?></p>
    <h2 class="section-title" style="font-size:24px;"><?= e(t('comment.title')) ?></h2>
    <p class="section-sub"><?= e(sprintf(count($comments) === 1 ? t('comment.count_one') : t('comment.count_many'), count($comments))) ?></p>

    <?php if ($commentError && !$me): ?><div class="alert" style="max-width:760px;margin-top:var(--space-md);"><?= e($commentError) ?></div><?php endif; ?>

    <?php if ($comments): ?>
      <div class="comment-list">
        <?php foreach ($comments as $c):
            $cid = (int)$c['id'];
            $cActive = (int)($c['is_active'] ?? 1) === 1;
            $cIsOwn = $meUid > 0 && $c['user_id'] !== null && (int)$c['user_id'] === $meUid;
            $canSoftDel = $cActive && ($meIsSuper || $meCanManageComments || ($cIsOwn && $meCanDeleteOwn));
        ?>
        <article class="comment<?= $cActive ? '' : ' is-hidden' ?>"<?= $cActive ? '' : ' style="opacity:.68;"' ?>>
          <p class="comment-meta">
            <strong><?= e($c['user_name'] ?: 'Reader') ?></strong>
            · <?= e(date('M j, Y g:ia', strtotime($c['created_at']))) ?>
            <?php if (!$cActive): ?>
              · <span class="badge-off" style="font-size:11px;padding:1px 6px;border-radius:4px;background:#fee;color:#a00;"><?= e(t('comment.hidden_badge')) ?><?= !empty($c['deleted_reason']) ? ' (' . e($c['deleted_reason']) . ')' : '' ?></span>
            <?php endif; ?>
          </p>
          <p><?= nl2br(e($c['body'])) ?></p>
          <?php if ($canSoftDel || ($meIsSuper && !$cActive) || $meIsSuper): ?>
          <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:8px;">
            <?php if ($canSoftDel): ?>
              <form method="post" action="<?= e(articleUrl($article['slug'])) ?>" onsubmit="return confirm('<?= e(t('comment.delete_confirm')) ?>');" style="display:inline;">
                <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
                <input type="hidden" name="action" value="delete_comment">
                <input type="hidden" name="comment_id" value="<?= $cid ?>">
                <button type="submit" class="btn-secondary" style="padding:4px 10px;font-size:12px;"><?= e(t('comment.delete')) ?></button>
              </form>
            <?php endif; ?>
            <?php if ($meIsSuper && !$cActive): ?>
              <form method="post" action="<?= e(articleUrl($article['slug'])) ?>" style="display:inline;">
                <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
                <input type="hidden" name="action" value="restore_comment">
                <input type="hidden" name="comment_id" value="<?= $cid ?>">
                <button type="submit" class="btn-secondary" style="padding:4px 10px;font-size:12px;"><?= e(t('comment.restore')) ?></button>
              </form>
            <?php endif; ?>
            <?php if ($meIsSuper): ?>
              <form method="post" action="<?= e(articleUrl($article['slug'])) ?>" onsubmit="return confirm('<?= e(t('comment.hard_confirm')) ?>');" style="display:inline;">
                <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
                <input type="hidden" name="action" value="hard_delete_comment">
                <input type="hidden" name="comment_id" value="<?= $cid ?>">
                <button type="submit" class="btn-secondary" style="padding:4px 10px;font-size:12px;color:#b00020;border-color:#b00020;"><?= e(t('comment.hard_delete')) ?></button>
              </form>
            <?php endif; ?>
          </div>
          <?php endif; ?>
        </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="empty-note"><?= e(t('comment.empty')) ?></p>
    <?php endif; ?>

    <?php if ($me): ?>
      <?php if ($commentError): ?><div class="alert" style="max-width:760px;margin-top:var(--space-md);"><?= e($commentError) ?></div><?php endif; ?>
      <form method="post" action="<?= e(articleUrl($article['slug'])) ?>" class="comment-form">
        <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
        <input type="hidden" name="action" value="comment">
        <label for="comment-body"><?= e(t('comment.your_comment')) ?></label>
        <textarea id="comment-body" name="body" maxlength="4000" required placeholder="<?= e(t('comment.placeholder')) ?>"><?= (isset($_POST['action']) && $_POST['action'] === 'comment' && isset($_POST['body'])) ? e($_POST['body']) : '' ?></textarea>
        <button type="submit" class="auth-submit" style="width:auto;padding:10px 18px;"><?= e(t('comment.post')) ?></button>
      </form>
    <?php else: ?>
      <div class="discussion-cta">
        <p><?= e(t('comment.login_cta')) ?></p>
        <a class="hero-cta" href="subscribe?mode=signup"><?= e(t('comment.create_acct')) ?></a>
        <a class="btn-secondary" href="login"><?= e(t('nav.login')) ?></a>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
