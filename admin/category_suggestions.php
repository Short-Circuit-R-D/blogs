<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
requireCan('categories.review_suggestions');

$me = (int)currentUserId();
$notice = null; $error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $r = suggestionDecide($me, (int)($_POST['id'] ?? 0), (string)($_POST['decision'] ?? ''), (string)($_POST['note'] ?? ''));
    if ($r['ok']) $notice = 'Done.'; else $error = $r['error'];
}
$base = 'SELECT s.*, a.title AS article_title, a.slug AS article_slug, u.name AS by_name, c.name AS cat_name
         FROM category_suggestions s JOIN articles a ON a.id = s.article_id
         LEFT JOIN users u ON u.id = s.suggested_by LEFT JOIN categories c ON c.id = s.category_id ';
$pending = db()->query($base . "WHERE s.status = 'pending' ORDER BY s.created_at")->fetchAll();
$recent  = db()->query($base . "WHERE s.status <> 'pending' ORDER BY s.decided_at DESC LIMIT 15")->fetchAll();

$pageTitle = 'Category suggestions';
$activeNav = 'category_suggestions';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Authors can suggest a category for their article<?= settingBool('categories.suggestions_enabled', true) ? '' : ' (currently switched off in Settings)' ?>. Accepting adds it to the article; a brand-new name creates the category (if permitted).</p>
<?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<?php if (!$pending): ?>
  <div class="empty-state" style="margin-bottom:24px;">
    <?= adminIcon('suggestions', 28) ?>
    <strong>No pending suggestions</strong>
    <span>You are all caught up.</span>
  </div>
<?php else: ?>
<div class="table-card" style="margin-bottom:24px;">
  <table class="admin-table">
    <thead><tr><th>Article</th><th>Suggested by</th><th>Suggestion</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($pending as $s): ?>
      <tr>
        <td><strong><?= e($s['article_title']) ?></strong></td>
        <td><?= e($s['by_name'] ?: '—') ?></td>
        <td>
          <?php if ($s['cat_name']): ?>
            <span class="pill"><?= e($s['cat_name']) ?></span>
          <?php else: ?>
            <span class="status-pill status-pill-info">New: <?= e((string)$s['new_name']) ?></span>
          <?php endif; ?>
        </td>
        <td class="row-actions">
          <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <input type="hidden" name="decision" value="accept">
            <button class="action-btn action-btn-ok" type="submit"><?= adminIcon('check', 14) ?> Accept</button>
          </form>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <input type="hidden" name="decision" value="reject">
            <button class="action-btn action-btn-danger" type="submit"><?= adminIcon('x', 14) ?> Ignore</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php if ($recent): ?>
<div class="dash-section-head">
  <h2 class="dash-section-title"><?= adminIcon('clock', 15) ?> Recently handled</h2>
</div>
<div class="table-card">
  <table class="admin-table">
    <thead><tr><th>Article</th><th>Suggestion</th><th>Result</th><th>When</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $s): ?>
      <tr>
        <td><strong><?= e($s['article_title']) ?></strong></td>
        <td><?= $s['cat_name'] ? e($s['cat_name']) : e((string)$s['new_name']) ?></td>
        <td><?= $s['status'] === 'accepted' ? '<span class="status-pill status-pill-ok">Accepted</span>' : '<span class="status-pill status-pill-off">Ignored</span>' ?></td>
        <td class="cell-muted"><?= e((string)$s['decided_at']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<?php include __DIR__ . '/partials_footer.php'; ?>
