<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$safeCount = function (string $sql): int {
    try { return (int)db()->query($sql)->fetchColumn(); }
    catch (Throwable $e) { return 0; }
};

$canEditor = can('articles.create') || can('articles.update_own') || can('articles.update_any');

// Pending / actionable items shown in a highlighted "Needs Attention" row.
$attention = [];
$addAttention = function (string $perm, string $href, string $icon, string $label, string $sql) use (&$attention, $safeCount) {
    if (!can($perm)) return;
    $n = $safeCount($sql);
    if ($n > 0) $attention[] = ['href' => $href, 'icon' => $icon, 'label' => $label, 'count' => $n];
};
$addAttention('articles.review', 'article_submissions?status=pending', 'submissions', 'Article submissions to review', "SELECT COUNT(*) FROM article_revisions WHERE status = 'pending'");
$addAttention('topics.moderate', 'topics?status=pending', 'topics', 'Topics awaiting moderation', "SELECT COUNT(*) FROM discussion_topics WHERE status = 'pending'");
$addAttention('categories.review_suggestions', 'category_suggestions', 'suggestions', 'Category suggestions', "SELECT COUNT(*) FROM category_suggestions WHERE status = 'pending'");
$addAttention('contacts.view', 'contacts', 'contacts', 'Unread contact messages', 'SELECT COUNT(*) FROM contact_messages WHERE is_read = 0');
$addAttention('articles.categorize', 'article_taxonomy?show=needs_categories', 'taxonomy', 'Articles missing a category', 'SELECT COUNT(*) FROM v_articles_missing_categories');

// Core stats.
$stats = [];
if (can('articles.view_any')) {
    $totalArticles = $safeCount('SELECT COUNT(*) FROM articles');
    $liveArticles  = $safeCount('SELECT COUNT(*) FROM articles WHERE is_published = 1');
    $stats[] = ['href' => 'articles', 'icon' => 'articles', 'label' => 'Articles', 'num' => $totalArticles, 'hint' => $liveArticles . ' live · ' . max(0, $totalArticles - $liveArticles) . ' hidden'];
    $stats[] = ['href' => 'articles', 'icon' => 'eye', 'label' => 'Article Views', 'num' => $safeCount('SELECT COALESCE(SUM(view_count),0) FROM articles'), 'hint' => 'Cumulative unique views'];
}
if (can('standards.view')) {
    $stats[] = ['href' => 'standards', 'icon' => 'standards', 'label' => 'Standards', 'num' => $safeCount('SELECT COUNT(*) FROM standards'), 'hint' => 'Reference standards'];
}
if (can('tools.view')) {
    $stats[] = ['href' => 'tools', 'icon' => 'tools', 'label' => 'Tools', 'num' => $safeCount('SELECT COUNT(*) FROM tools'), 'hint' => 'Interactive calculators & tools'];
}
if (can('events.view')) {
    $stats[] = ['href' => 'events', 'icon' => 'events', 'label' => 'Events', 'num' => $safeCount('SELECT COUNT(*) FROM events'), 'hint' => 'Calendar entries'];
}
if (can('users.view')) {
    $stats[] = ['href' => 'users', 'icon' => 'users', 'label' => 'Site Users', 'num' => $safeCount('SELECT COUNT(*) FROM users'), 'hint' => 'Public accounts & subscribers'];
}

// Grouped action cards so the dashboard capabilities are immediately clear.
$actionGroups = [
    [
        'title' => 'Create & Publish',
        'desc'  => 'Start a new article or manage site content.',
        'items' => [
            ['show' => $canEditor, 'href' => 'art/', 'icon' => 'editor', 'label' => 'Open Article Creator', 'sub' => 'Write formatted article body (Markdown blocks)', 'primary' => true],
            ['show' => can('articles.create'), 'href' => 'article/new', 'icon' => 'plus', 'label' => 'New Article Details', 'sub' => 'Set title, slug, cover, science fields & ranges', 'primary' => false],
            ['show' => can('articles.view_any'), 'href' => 'articles', 'icon' => 'articles', 'label' => 'Manage Articles', 'sub' => 'Toggle Live / Hidden, upload covers & reorder', 'primary' => false],
            ['show' => can('standards.create'), 'href' => 'standard/new', 'icon' => 'standards', 'label' => 'New Standard', 'sub' => 'Add a lighting standard entry', 'primary' => false],
            ['show' => can('tools.create'), 'href' => 'tool/new', 'icon' => 'tools', 'label' => 'New Tool', 'sub' => 'Add a calculator or utility card', 'primary' => false],
            ['show' => can('events.create'), 'href' => 'event/new', 'icon' => 'events', 'label' => 'New Event', 'sub' => 'Publish an upcoming event', 'primary' => false],
        ],
    ],
    [
        'title' => 'Review & Taxonomy',
        'desc'  => 'Moderate submissions and organize content.',
        'items' => [
            ['show' => can('articles.review'), 'href' => 'article_submissions', 'icon' => 'submissions', 'label' => 'Review Submissions', 'sub' => 'Approve or request changes on drafts', 'primary' => false],
            ['show' => can('topics.moderate'), 'href' => 'topics', 'icon' => 'topics', 'label' => 'Moderate Topics', 'sub' => 'Accept or reject community topics', 'primary' => false],
            ['show' => can('articles.categorize'), 'href' => 'article_taxonomy', 'icon' => 'taxonomy', 'label' => 'Tag & Categorize', 'sub' => 'Bulk-assign tags & categories to articles', 'primary' => false],
            ['show' => can('categories.view'), 'href' => 'categories', 'icon' => 'categories', 'label' => 'Categories', 'sub' => 'Add, rename or order categories', 'primary' => false],
            ['show' => can('tags.view'), 'href' => 'tags', 'icon' => 'tags', 'label' => 'Tags', 'sub' => 'Manage article tags', 'primary' => false],
        ],
    ],
    [
        'title' => 'People & System',
        'desc'  => 'Control access, accounts and site switches.',
        'items' => [
            ['show' => can('users.view'), 'href' => 'users', 'icon' => 'users', 'label' => 'Site Users', 'sub' => 'Public members, roles & email subscribers', 'primary' => false],
            ['show' => can('users.view'), 'href' => 'admins', 'icon' => 'staff', 'label' => 'CMS Staff', 'sub' => 'Staff accounts with dashboard login', 'primary' => false],
            ['show' => can('roles.view'), 'href' => 'roles', 'icon' => 'roles', 'label' => 'Roles & Permissions', 'sub' => 'Define who can edit, publish or manage', 'primary' => false],
            ['show' => can('settings.view'), 'href' => 'settings', 'icon' => 'settings', 'label' => 'Settings', 'sub' => 'Feature switches, review & taxonomy rules', 'primary' => false],
        ],
    ],
];

$pageTitle = 'Overview';
$activeNav = 'dashboard';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Welcome back. Everything is grouped by task — use <strong>Needs Attention</strong> for pending work, or jump straight into creating and organizing content below.</p>

<?php if ($attention): ?>
<section class="dash-section" aria-label="Needs attention">
  <div class="dash-section-head">
    <h2 class="dash-section-title"><?= adminIcon('alert', 16) ?> Needs Attention</h2>
    <p class="dash-section-sub"><?= count($attention) ?> queue<?= count($attention) === 1 ? '' : 's' ?> waiting for review</p>
  </div>
  <div class="attention-grid">
    <?php foreach ($attention as $it): ?>
    <a href="<?= e($it['href']) ?>" class="attention-card">
      <span class="attention-icon"><?= adminIcon($it['icon'], 18) ?></span>
      <span class="attention-body">
        <span class="attention-num"><?= number_format($it['count']) ?></span>
        <span class="attention-label" style="display:block;"><?= e($it['label']) ?></span>
      </span>
      <?= adminIcon('arrow-right', 16, 'attention-arrow') ?>
    </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($stats): ?>
<section class="dash-section" aria-label="Site statistics">
  <div class="dash-section-head">
    <h2 class="dash-section-title"><?= adminIcon('dashboard', 16) ?> At a Glance</h2>
  </div>
  <div class="stat-grid">
    <?php foreach ($stats as $s): ?>
    <a href="<?= e($s['href']) ?>" class="stat-card">
      <span class="stat-icon"><?= adminIcon($s['icon'], 19) ?></span>
      <span class="stat-body">
        <span class="stat-num"><?= number_format($s['num']) ?></span>
        <span class="stat-label"><?= e($s['label']) ?></span>
        <?php if (!empty($s['hint'])): ?>
          <span class="stat-hint"><?= e($s['hint']) ?></span>
        <?php endif; ?>
      </span>
    </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php
$renderedGroups = [];
foreach ($actionGroups as $g) {
    $visible = array_filter($g['items'], fn($it) => !empty($it['show']));
    if ($visible) $renderedGroups[] = ['title' => $g['title'], 'desc' => $g['desc'], 'items' => $visible];
}
?>
<?php if ($renderedGroups): ?>
<section class="dash-section" aria-label="Quick actions">
  <div class="dash-section-head">
    <h2 class="dash-section-title"><?= adminIcon('arrow-right', 16) ?> What would you like to do?</h2>
  </div>
  <div class="action-groups">
    <?php foreach ($renderedGroups as $g): ?>
    <div class="action-group-card">
      <h3><?= e($g['title']) ?></h3>
      <p class="action-group-desc"><?= e($g['desc']) ?></p>
      <div class="action-list">
        <?php foreach ($g['items'] as $it): ?>
        <a href="<?= e($it['href']) ?>" class="action-row<?= !empty($it['primary']) ? ' action-row-primary' : '' ?>">
          <?= adminIcon($it['icon'], 16) ?>
          <span class="action-row-label">
            <?= e($it['label']) ?>
            <span class="action-row-sub"><?= e($it['sub']) ?></span>
          </span>
          <?= adminIcon('arrow-right', 14) ?>
        </a>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php include __DIR__ . '/partials_footer.php'; ?>
