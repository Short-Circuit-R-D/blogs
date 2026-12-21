<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('topics.moderate');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $reason = trim($_POST['reject_reason'] ?? '');
    $admin  = currentAdmin();

    if ($id && in_array($action, ['approve', 'reject'], true)) {
        $stmt = db()->prepare('UPDATE discussion_topics SET status=?, reject_reason=?, decided_by=?, decided_at=NOW() WHERE id=?');
        $decidedStatus = $action === 'approve' ? 'approved' : 'rejected';
        $stmt->execute([
            $decidedStatus,
            $action === 'reject' ? $reason : null,
            $admin['username'] . ' (High Board)',
            $id,
        ]);
        if ($decidedStatus === 'approved') { require_once __DIR__ . '/../includes/community_qa.php'; cqTouchTopic($id); }
        notifyTopicDecision($id, $decidedStatus, $reason ?: null);
    }
    redirect('topics.php');
}

$status = $_GET['status'] ?? '';
$where = '';
$params = [];
if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
    $where = 'WHERE t.status = ?';
    $params[] = $status;
}
$stmt = db()->prepare("SELECT t.*, u.name AS author_name FROM discussion_topics t JOIN users u ON u.id = t.user_id $where ORDER BY t.created_at DESC");
$stmt->execute($params);
$topics = $stmt->fetchAll();

$counts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0];
foreach (db()->query('SELECT status, COUNT(*) AS c FROM discussion_topics GROUP BY status')->fetchAll() as $cr) {
    if (isset($counts[$cr['status']])) $counts[$cr['status']] = (int)$cr['c'];
    $counts['all'] += (int)$cr['c'];
}

$pageTitle = 'Community Topics';
$activeNav = 'topics';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">User-submitted community topics. Approve, reject, edit, or remove submissions with full moderation control.</p>

<div class="toolbar">
  <div class="filter-tabs" role="tablist" aria-label="Filter topics by status">
    <a href="topics" class="filter-tab<?= $status === '' ? ' is-active' : '' ?>" role="tab">All <span class="filter-count"><?= $counts['all'] ?></span></a>
    <a href="topics?status=pending" class="filter-tab<?= $status === 'pending' ? ' is-active' : '' ?>" role="tab">Pending <span class="filter-count"><?= $counts['pending'] ?></span></a>
    <a href="topics?status=approved" class="filter-tab<?= $status === 'approved' ? ' is-active' : '' ?>" role="tab">Approved <span class="filter-count"><?= $counts['approved'] ?></span></a>
    <a href="topics?status=rejected" class="filter-tab<?= $status === 'rejected' ? ' is-active' : '' ?>" role="tab">Rejected <span class="filter-count"><?= $counts['rejected'] ?></span></a>
  </div>
  <div class="toolbar-actions">
    <a href="topic/new" class="btn-primary"><?= adminIcon('plus', 15) ?> New Topic</a>
  </div>
</div>

<div class="table-card">
  <table class="admin-table">
    <thead>
      <tr><th>Title</th><th>Author</th><th>Category</th><th>Status</th><th>Submitted</th><th>Actions</th></tr>
    </thead>
    <tbody>
      <?php foreach ($topics as $t): ?>
      <tr>
        <td><strong><?= e($t['title']) ?></strong></td>
        <td><?= e($t['author_name']) ?></td>
        <td><span class="pill"><?= e($t['category']) ?></span></td>
        <td>
          <?php if ($t['status'] === 'approved'): ?><span class="status-pill status-pill-ok">Approved</span>
          <?php elseif ($t['status'] === 'rejected'): ?><span class="status-pill status-pill-red">Rejected</span>
          <?php else: ?><span class="status-pill status-pill-warn">Pending</span>
          <?php endif; ?>
        </td>
        <td data-order="<?= e($t['created_at']) ?>" class="cell-muted"><?= e(date('M j, Y', strtotime($t['created_at']))) ?></td>
        <td class="row-actions">
          <a href="discussion.php?id=<?= (int)$t['id'] ?>" class="action-btn" title="Replies, lock, delete">Manage</a>
          <a href="topic/<?= (int)$t['id'] ?>" class="action-btn" title="Edit topic"><?= adminIcon('edit', 14) ?> Edit</a>
          <?php if ($t['status'] !== 'approved'): ?>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <input type="hidden" name="action" value="approve">
            <button type="submit" class="action-btn action-btn-ok" title="Approve topic"><?= adminIcon('check', 14) ?> Accept</button>
          </form>
          <?php endif; ?>
          <?php if ($t['status'] !== 'rejected'): ?>
          <form method="post" onsubmit="return confirm('Reject this topic?');">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <input type="hidden" name="action" value="reject">
            <button type="submit" class="action-btn action-btn-danger" title="Reject topic"><?= adminIcon('x', 14) ?> Reject</button>
          </form>
          <?php endif; ?>
          <form method="post" action="topic_delete.php" onsubmit="return confirm('Delete this topic? This cannot be undone.');">
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="action-btn action-btn-icon action-btn-danger" title="Delete topic" aria-label="Delete <?= e($t['title']) ?>"><?= adminIcon('trash', 14) ?></button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
