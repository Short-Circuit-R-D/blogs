<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_qa.php';
require_once __DIR__ . '/partials_qa.php';

requireCommunityTopics();   // 404 while the Community switch is off
$ready = cqReady();

$category = trim((string)($_GET['category'] ?? ''));
$q        = trim((string)($_GET['q'] ?? ''));
$sort     = (string)($_GET['sort'] ?? 'active');
if (!in_array($sort, ['active', 'newest', 'votes', 'unanswered', 'solved'], true)) $sort = 'active';
$page     = max(1, (int)($_GET['page'] ?? 1));

$res = $ready
    ? cqListTopics(['category' => $category, 'sort' => $sort, 'q' => $q, 'page' => $page, 'per_page' => 15])
    : ['rows' => [], 'total' => 0, 'pages' => 1, 'page' => 1];
$topics = $res['rows'];
$stats = $ready ? cqStats() : ['questions' => 0, 'answers' => 0, 'solved' => 0, 'unanswered' => 0];
$cats = $ready ? cqCategoryCounts() : [];

$meId = publicUserId();
$canAsk = $meId !== null && userCan($meId, 'topics.create');

// URL builder that keeps the current filters
$qs = function (array $over = []) use ($category, $q, $sort): string {
    $p = array_merge(['category' => $category, 'q' => $q, 'sort' => $sort], $over);
    $p = array_filter($p, fn($v, $k) => $v !== '' && !($k === 'sort' && $v === 'active'), ARRAY_FILTER_USE_BOTH);
    return 'topics.php' . ($p ? '?' . http_build_query($p) : '');
};
$tabs = ['active' => 'Active', 'newest' => 'Newest', 'votes' => 'Top voted', 'unanswered' => 'Unanswered', 'solved' => 'Solved'];

$pageTitle = ($category !== '' ? $category . ' · ' : '') . 'Community Questions';
$pageDescription = 'Ask lighting questions and get answers from engineers, consultants and the Short Circuit team. Vote, reply and mark the answer that solved it.';
$pageCanonical = publicSiteUrl('topics' . ($category !== '' ? '?category=' . rawurlencode($category) : ''));
$pageRobots = ($page > 1 || $q !== '' || $sort !== 'active') ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
$pageJsonLd = [[
    '@type' => 'CollectionPage',
    'name' => $pageTitle,
    'url' => $pageCanonical,
    'description' => $pageDescription,
    'isPartOf' => ['@id' => publicSiteUrl() . '#website'],
    'inLanguage' => 'en',
]];
$pageStyles = ['assets/css/community.css'];
include __DIR__ . '/partials_header.php';
?>
<div class="wrap qa-wrap">
  <?= qaFlash() ?>

  <section class="qa-hero">
    <div>
      <p class="eyebrow">Community</p>
      <h1>Questions &amp; Answers</h1>
      <p>Ask a lighting question, share what you know, and mark the answer that solved it. Questions are reviewed before they go live; answers and replies appear at once.</p>
    </div>
    <div class="qa-hero-actions">
      <?php if ($canAsk): ?>
        <a class="qa-btn" href="topic_new.php"><?= qaIcon('plus') ?> Ask a question</a>
      <?php elseif ($meId === null): ?>
        <a class="qa-btn" href="login.php"><?= qaIcon('plus') ?> Log in to ask</a>
      <?php endif; ?>
    </div>
  </section>

  <?php if (!$ready): ?>
    <div class="qa-banner"><?= qaIcon('info') ?><span><strong>Community is being upgraded.</strong> Questions will be back in a minute.</span></div>
  <?php endif; ?>

  <div class="qa-shell">
    <div class="qa-main">
      <div class="qa-toolbar">
        <form class="qa-search" method="get" action="topics.php" role="search">
          <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
          <?php if ($sort !== 'active'): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php endif; ?>
          <div class="search-input-pill">
            <svg class="search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search questions…" aria-label="Search questions">
            <?php if ($q !== ''): ?><a class="search-clear-x" href="<?= e($qs(['q' => ''])) ?>" aria-label="Clear search">✕</a><?php endif; ?>
          </div>
          <button type="submit" class="search-submit-btn">Search</button>
        </form>
        <nav class="qa-tabs" aria-label="Sort questions">
          <?php foreach ($tabs as $k => $label): ?>
            <a class="qa-tab<?= $sort === $k ? ' active' : '' ?>" href="<?= e($qs(['sort' => $k])) ?>"<?= $sort === $k ? ' aria-current="true"' : '' ?>><?= e($label) ?><?php if ($k === 'unanswered' && $stats['unanswered']): ?><span class="n"><?= (int)$stats['unanswered'] ?></span><?php endif; ?></a>
          <?php endforeach; ?>
        </nav>
      </div>

      <?php if ($category !== '' || $q !== ''): ?>
        <p class="qa-result-line"><strong><?= number_format($res['total']) ?></strong> question<?= $res['total'] === 1 ? '' : 's' ?>
          <?= $category !== '' ? ' in <strong>' . e($category) . '</strong>' : '' ?><?= $q !== '' ? ' matching “<strong>' . e($q) . '</strong>”' : '' ?>
          <a class="clear-search" href="topics.php">Clear filters</a></p>
      <?php endif; ?>

      <?php if (!$topics): ?>
        <div class="qa-empty">
          <h3><?= $q !== '' ? 'No matches' : 'Nothing here yet' ?></h3>
          <p><?= $q !== '' ? 'Try fewer or different words, or ask it yourself.' : 'Be the first to ask a question in this section.' ?></p>
          <p style="margin-top:var(--space-md);">
            <?php if ($canAsk): ?><a class="qa-btn" href="topic_new.php">Ask a question</a>
            <?php elseif ($meId === null): ?><a class="qa-btn" href="login.php">Log in to ask</a><?php endif; ?>
          </p>
        </div>
      <?php else: ?>
        <div class="qa-list">
          <?php foreach ($topics as $t):
              $n = (int)$t['answer_count']; $solved = !empty($t['accepted_post_id']); ?>
          <article class="qa-item">
            <div class="qa-stats" aria-label="Votes, answers and views">
              <span class="qa-stat"><b><?= (int)$t['score'] ?></b> <?= (int)$t['score'] === 1 ? 'vote' : 'votes' ?></span>
              <span class="qa-stat<?= $solved ? ' is-solved' : ($n > 0 ? ' has-answers' : '') ?>"><?php if ($solved): ?><?= qaIcon('check') ?><?php endif; ?><b><?= $n ?></b> <?= $n === 1 ? 'answer' : 'answers' ?></span>
              <span class="qa-stat"><b><?= number_format((int)$t['view_count']) ?></b> views</span>
            </div>
            <div class="qa-item-body">
              <a class="qa-item-title" href="<?= e(cqTopicUrl($t['slug'])) ?>"><?= e($t['title']) ?></a>
              <p class="qa-item-excerpt"><?= e(markdownPlainText((string)$t['body'], 200)) ?></p>
              <div class="qa-meta">
                <a class="qa-cat" href="<?= e($qs(['category' => $t['category'], 'q' => ''])) ?>"><?= e($t['category']) ?></a>
                <span><strong><?= e($t['author_name']) ?></strong><?= qaTeamPill($t['author_role']) ?></span>
                <span class="sep">·</span>
                <span><?= $n > 0 && $t['active_at'] !== $t['created_at'] ? 'active ' . e(cqTimeAgo($t['active_at'])) : 'asked ' . e(cqTimeAgo($t['created_at'])) ?></span>
                <?php if (!empty($t['is_locked'])): ?><span class="qa-badge"><?= qaIcon('lock') ?> Locked</span><?php endif; ?>
              </div>
            </div>
          </article>
          <?php endforeach; ?>
        </div>
        <?= renderPagination('topics.php', array_filter(['category' => $category, 'q' => $q, 'sort' => $sort === 'active' ? '' : $sort], fn($v) => $v !== ''), $res['page'], $res['pages']) ?>
      <?php endif; ?>
    </div>

    <aside class="qa-side" aria-label="Community sidebar">
      <div class="qa-card tex-dark">
        <h3>The board</h3>
        <div class="qa-kpis">
          <div class="qa-kpi"><b><?= number_format($stats['questions']) ?></b><span>Questions</span></div>
          <div class="qa-kpi"><b><?= number_format($stats['answers']) ?></b><span>Answers</span></div>
          <div class="qa-kpi"><b><?= number_format($stats['solved']) ?></b><span>Solved</span></div>
          <div class="qa-kpi"><b><?= number_format($stats['unanswered']) ?></b><span>Waiting</span></div>
        </div>
      </div>

      <div class="qa-card red-edge">
        <h3>How it works</h3>
        <ol class="qa-steps">
          <li><span><strong>Ask</strong> one clear question. Staff review it first.</span></li>
          <li><span><strong>Answer</strong> and reply to answers, as deep as the conversation goes.</span></li>
          <li><span><strong>Vote</strong> up what helps; the asker marks the answer that solved it.</span></li>
        </ol>
      </div>

      <?php if ($cats): ?>
      <div class="qa-card">
        <h3>Categories</h3>
        <ul class="qa-catlist">
          <li><a href="<?= e($qs(['category' => '', 'q' => ''])) ?>" class="<?= $category === '' ? 'active' : '' ?>"><span>All questions</span><span class="n"><?= number_format($stats['questions']) ?></span></a></li>
          <?php foreach ($cats as $c): ?>
            <li><a href="<?= e($qs(['category' => $c['category'], 'q' => ''])) ?>" class="<?= $category === $c['category'] ? 'active' : '' ?>"><span><?= e($c['category']) ?></span><span class="n"><?= (int)$c['n'] ?></span></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endif; ?>
    </aside>
  </div>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
