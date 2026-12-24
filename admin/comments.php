<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$meId = (int)currentUserId();
$isSuper = isSuperAdminUser($meId);
if (!$isSuper && !can('comments.manage')) {
    permDeny('comments.manage');
}

$notice = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = (string)($_POST['action'] ?? '');
    $commentId = (int)($_POST['comment_id'] ?? 0);

    if ($action === 'hide') {
        $r = softDeleteArticleComment($commentId, $meId);
        if ($r['ok']) $notice = 'Comment deactivated and hidden from all roles except Super Admin.';
        else $error = $r['error'];
    } elseif ($action === 'restore') {
        $r = restoreArticleComment($commentId, $meId);
        if ($r['ok']) $notice = 'Comment restored.';
        else $error = $r['error'];
    } elseif ($action === 'hard_delete') {
        $r = hardDeleteArticleComment($commentId, $meId);
        if ($r['ok']) $notice = 'Comment permanently deleted.';
        else $error = $r['error'];
    }
}

$filter = (string)($_GET['status'] ?? 'active');
if (!$isSuper) $filter = 'active';
if (!in_array($filter, ['all', 'active', 'hidden'], true)) $filter = 'active';

$where = '1=1';
if ($filter === 'active') $where = 'c.is_active = 1';
elseif ($filter === 'hidden') $where = 'c.is_active = 0';

$stmt = db()->query(
    "SELECT c.*, u.name AS user_name, u.email AS user_email,
            a.title AS article_title, a.slug AS article_slug,
            du.name AS deleted_by_name
       FROM article_comments c
       LEFT JOIN users u ON u.id = c.user_id
       LEFT JOIN users du ON du.id = c.deleted_by
       LEFT JOIN articles a ON a.id = c.article_id
      WHERE $where
      ORDER BY c.created_at DESC, c.id DESC"
);
$comments = $stmt->fetchAll();

$activeCount = (int)db()->query('SELECT COUNT(*) FROM article_comments WHERE is_active = 1')->fetchColumn();
$hiddenCount = $isSuper ? (int)db()->query('SELECT COUNT(*) FROM article_comments WHERE is_active = 0')->fetchColumn() : 0;

$pageTitle = 'Article Comments';
$activeNav = 'comments';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">
  Manage comments on articles. When a user deletes a comment (or a moderator hides it), it becomes <strong>inactive and hidden from all roles</strong> — only <strong>Super Admin</strong> can see, restore, or permanently delete it.
</p>
<?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<div class="toolbar">
  <div class="filter-tabs" role="tablist">
    <a href="comments?status=active" class="filter-tab<?= $filter === 'active' ? ' is-active' : '' ?>">Active <span class="filter-count"><?= $activeCount ?></span></a>
    <?php if ($isSuper): ?>
      <a href="comments?status=hidden" class="filter-tab<?= $filter === 'hidden' ? ' is-active' : '' ?>">Hidden / Deleted <span class="filter-count"><?= $hiddenCount ?></span></a>
      <a href="comments?status=all" class="filter-tab<?= $filter === 'all' ? ' is-active' : '' ?>">All <span class="filter-count"><?= $activeCount + $hiddenCount ?></span></a>
    <?php endif; ?>
  </div>
</div>

<div class="table-card">
  <table class="admin-table">
    <thead>
      <tr>
        <th>Article</th>
        <th>Author</th>
        <th>Comment</th>
        <th>Status</th>
        <th>Date</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($comments as $c):
          $cid = (int)$c['id'];
          $active = (int)($c['is_active'] ?? 1) === 1;
      ?>
      <tr<?= $active ? '' : ' style="opacity:.68;"' ?>>
        <td>
          <?php if (!empty($c['article_slug'])): ?>
            <a href="<?= e('../article/' . rawurlencode($c['article_slug']) . '#discussion') ?>" target="_blank" rel="noopener"><?= e($c['article_title'] ?: $c['article_slug']) ?></a>
          <?php else: ?>
            <span>#<?= (int)$c['article_id'] ?></span>
          <?php endif; ?>
        </td>
        <td>
          <strong><?= e($c['user_name'] ?: 'Deleted user') ?></strong>
          <?php if (!empty($c['user_email'])): ?><div class="hint"><?= e($c['user_email']) ?></div><?php endif; ?>
        </td>
        <td style="max-width:420px;white-space:pre-wrap;"><?= e($c['body']) ?></td>
        <td>
          <?php if ($active): ?>
            <span class="status-pill status-pill-ok">Active</span>
          <?php else: ?>
            <span class="status-pill status-pill-red">Hidden (Super Admin)</span>
            <?php if (!empty($c['deleted_reason'])): ?>
              <div class="hint" style="margin-top:4px;">by <?= e($c['deleted_reason']) ?><?= !empty($c['deleted_by_name']) ? ' (' . e($c['deleted_by_name']) . ')' : '' ?></div>
            <?php endif; ?>
          <?php endif; ?>
        </td>
        <td style="white-space:nowrap;"><?= e(date('M j, Y g:ia', strtotime($c['created_at']))) ?></td>
        <td class="row-actions">
          <?php if ($active): ?>
            <form method="post" onsubmit="return confirm('Hide this comment? Only Super Admin will be able to see it.');">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
              <input type="hidden" name="comment_id" value="<?= $cid ?>">
              <input type="hidden" name="action" value="hide">
              <button type="submit" class="action-btn">Hide</button>
            </form>
          <?php elseif ($isSuper): ?>
            <form method="post">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
              <input type="hidden" name="comment_id" value="<?= $cid ?>">
              <input type="hidden" name="action" value="restore">
              <button type="submit" class="action-btn">Restore</button>
            </form>
          <?php endif; ?>
          <?php if ($isSuper): ?>
            <form method="post" onsubmit="return confirm('Permanently delete this comment? This cannot be undone.');">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
              <input type="hidden" name="comment_id" value="<?= $cid ?>">
              <input type="hidden" name="action" value="hard_delete">
              <button type="submit" class="action-btn action-btn-danger">Delete permanently</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$comments): ?>
      <tr><td colspan="6" style="text-align:center;padding:24px;">No comments found.</td></tr>
      <?php endif; ?>
    </tbody>
  </table>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
