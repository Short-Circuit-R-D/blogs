<?php
/** @var string $pageTitle */
/** @var string $activeNav */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/partials_icons.php';
requireLogin();

$__navActive = $activeNav ?? '';
$__safeCount = function (string $sql): int {
    try { return (int)db()->query($sql)->fetchColumn(); }
    catch (Throwable $e) { return 0; }
};

$__canEditor = can('articles.create') || can('articles.update_own') || can('articles.update_any');

$__badges = [
    'topics'               => can('topics.moderate') ? $__safeCount("SELECT COUNT(*) FROM discussion_topics WHERE status = 'pending'") : 0,
    'article_submissions'  => can('articles.review') ? $__safeCount("SELECT COUNT(*) FROM article_revisions WHERE status = 'pending'") : 0,
    'category_suggestions' => can('categories.review_suggestions') ? $__safeCount("SELECT COUNT(*) FROM category_suggestions WHERE status = 'pending'") : 0,
    'comments'             => (function_exists('isSuperAdminUser') && isSuperAdminUser(currentUserId())) ? $__safeCount('SELECT COUNT(*) FROM article_comments WHERE is_active = 0') : 0,
    'contacts'             => can('contacts.view') ? $__safeCount('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0') : 0,
    'article_taxonomy'     => can('articles.categorize') ? $__safeCount('SELECT COUNT(*) FROM articles a WHERE NOT EXISTS (SELECT 1 FROM article_categories x WHERE x.article_id = a.id)') : 0,
];

$__navGroups = [
    [
        'label' => '',
        'items' => [
            ['show' => true, 'key' => 'dashboard', 'href' => 'dashboard', 'icon' => 'dashboard', 'label' => 'Overview', 'badge' => 0, 'title' => 'Dashboard summary and pending tasks'],
        ],
    ],
    [
        'label' => 'Content',
        'items' => [
            ['show' => can('articles.view_any'), 'key' => 'articles', 'href' => 'articles', 'icon' => 'articles', 'label' => 'Articles', 'badge' => 0, 'title' => 'Manage articles, publish status, covers and order'],
            ['show' => $__canEditor, 'key' => 'article_creator', 'href' => 'art/', 'icon' => 'editor', 'label' => 'Article Creator', 'badge' => 0, 'title' => 'Block-based Markdown editor for writing article bodies'],
            ['show' => can('standards.view'), 'key' => 'standards', 'href' => 'standards', 'icon' => 'standards', 'label' => 'Standards', 'badge' => 0, 'title' => 'Lighting standards library'],
            ['show' => can('terms.view'), 'key' => 'standard_terms', 'href' => 'standard_terms', 'icon' => 'terms', 'label' => 'Terminology Matrix', 'badge' => 0, 'title' => 'Cross-standard terminology comparison'],
            ['show' => can('tools.view'), 'key' => 'tools', 'href' => 'tools', 'icon' => 'tools', 'label' => 'Tools', 'badge' => 0, 'title' => 'Interactive lighting tools'],
            ['show' => can('events.view'), 'key' => 'events', 'href' => 'events', 'icon' => 'events', 'label' => 'Events', 'badge' => 0, 'title' => 'Upcoming and past events'],
        ],
    ],
    [
        'label' => 'Review & Inbox',
        'items' => [
            ['show' => can('articles.review'), 'key' => 'article_submissions', 'href' => 'article_submissions', 'icon' => 'submissions', 'label' => 'Submissions', 'badge' => $__badges['article_submissions'], 'title' => 'New articles and edits waiting for review'],
            ['show' => can('topics.moderate') || can('comments.manage'), 'key' => 'topics', 'href' => 'topics', 'icon' => 'topics', 'label' => 'Community', 'badge' => $__badges['topics'], 'title' => 'Moderate user-submitted discussion topics and replies'],
            ['show' => can('comments.manage') || (function_exists('isSuperAdminUser') && isSuperAdminUser(currentUserId())), 'key' => 'comments', 'href' => 'comments', 'icon' => 'topics', 'label' => 'Article Comments', 'badge' => $__badges['comments'], 'title' => 'Moderate article comments (hidden comments visible to Super Admin only)'],
            ['show' => can('categories.review_suggestions'), 'key' => 'category_suggestions', 'href' => 'category_suggestions', 'icon' => 'suggestions', 'label' => 'Cat. Suggestions', 'badge' => $__badges['category_suggestions'], 'title' => 'Review author category suggestions'],
            ['show' => can('contacts.view'), 'key' => 'contacts', 'href' => 'contacts', 'icon' => 'contacts', 'label' => 'Messages', 'badge' => $__badges['contacts'], 'title' => 'Unread contact form messages'],
        ],
    ],
    [
        'label' => 'Taxonomy',
        'items' => [
            ['show' => can('articles.categorize'), 'key' => 'article_taxonomy', 'href' => 'article_taxonomy', 'icon' => 'taxonomy', 'label' => 'Tag & Categorize', 'badge' => $__badges['article_taxonomy'], 'title' => 'Bulk-assign tags and categories to articles'],
            ['show' => can('categories.view'), 'key' => 'categories', 'href' => 'categories', 'icon' => 'categories', 'label' => 'Categories', 'badge' => 0, 'title' => 'Manage article categories'],
            ['show' => can('tags.view'), 'key' => 'tags', 'href' => 'tags', 'icon' => 'tags', 'label' => 'Tags', 'badge' => 0, 'title' => 'Manage article tags'],
        ],
    ],
    [
        'label' => 'People & Access',
        'items' => [
            ['show' => can('users.view'), 'key' => 'users', 'href' => 'users', 'icon' => 'users', 'label' => 'Site Users', 'badge' => 0, 'title' => 'Public community accounts and subscribers'],
            ['show' => can('roles.view'), 'key' => 'roles', 'href' => 'roles', 'icon' => 'roles', 'label' => 'Roles & Permissions', 'badge' => 0, 'title' => 'Configure role bundles and permissions'],
        ],
    ],
    [
        'label' => 'System',
        'items' => [
            ['show' => can('settings.view'), 'key' => 'settings', 'href' => 'settings', 'icon' => 'settings', 'label' => 'Settings', 'badge' => 0, 'title' => 'Site switches, taxonomy rules and review settings'],
            ['show' => can('settings.view'), 'key' => 'embed', 'href' => 'embed', 'icon' => 'globe', 'label' => 'Embed & Feed', 'badge' => 0, 'title' => 'iframe and JSON links, allowed domains'],
        ],
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle ?? 'Dashboard') ?> — Lighting CMS</title>
<meta name="robots" content="noindex, nofollow">
<meta name="csrf-token" content="<?= e(csrfToken()) ?>">
<base href="<?= e(appUrl()) ?>">
<link rel="stylesheet" href="assets/datatables.min.css">
<link rel="stylesheet" href="assets/admin.css?v=<?= (int)@filemtime(__DIR__ . '/assets/admin.css') ?>">
<link rel="stylesheet" href="<?= e(appRootBase() . '/public/assets/css/sc-text-style.css') ?>">
</head>
<body>
<div class="admin-shell">
  <div class="admin-backdrop" id="adminBackdrop" hidden></div>
  <aside class="admin-nav" id="adminNav">
    <div class="admin-nav-brand">
      <p class="eyebrow">Short Circuit Company</p>
      <h2>Lighting CMS</h2>
    </div>
    <nav aria-label="Dashboard navigation">
      <?php foreach ($__navGroups as $group):
          $visibleItems = array_filter($group['items'], fn($it) => !empty($it['show']));
          if (!$visibleItems) continue;
      ?>
        <?php if ($group['label'] !== ''): ?>
          <div class="nav-group-label"><?= e($group['label']) ?></div>
        <?php endif; ?>
        <?php foreach ($visibleItems as $it): ?>
          <a href="<?= e($it['href']) ?>"
             class="nav-link<?= $__navActive === $it['key'] ? ' active' : '' ?>"
             title="<?= e($it['title']) ?>">
            <?= adminIcon($it['icon'], 16) ?>
            <span class="nav-link-text"><?= e($it['label']) ?></span>
            <?php if (!empty($it['badge'])): ?>
              <span class="nav-badge" aria-label="<?= (int)$it['badge'] ?> pending"><?= (int)$it['badge'] ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="admin-nav-foot">
      <div class="nav-user">
        <span class="nav-user-label">Signed in as</span>
        <strong><?php
          $navAdmin = currentAdmin();
          echo e(($navAdmin['name'] ?? '') !== '' ? $navAdmin['name'] : ($navAdmin['username'] ?? ''));
        ?></strong>
      </div>
      <div class="nav-foot-links">
        <a href="../" class="nav-foot-link" target="_blank" rel="noopener"><?= adminIcon('globe', 14) ?> Live site</a>
        <a href="logout" class="nav-foot-link logout-link"><?= adminIcon('logout', 14) ?> Log out</a>
      </div>
    </div>
  </aside>
  <main class="admin-main">
    <div class="admin-topbar">
      <button type="button" class="admin-menu-btn" id="adminMenuBtn" aria-label="Open menu" aria-expanded="false" aria-controls="adminNav">
        <?= adminIcon('menu', 16) ?> Menu
      </button>
    </div>
    <div class="page-header">
      <h1><?= e($pageTitle ?? '') ?></h1>
    </div>
