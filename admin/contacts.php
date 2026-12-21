<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('contacts.view');

$allMessages = db()->query('SELECT * FROM contact_messages ORDER BY created_at DESC')->fetchAll();
$totalCount = count($allMessages);
$unreadCount = 0;
foreach ($allMessages as $row) if (empty($row['is_read'])) $unreadCount++;
$readCount = $totalCount - $unreadCount;

$status = $_GET['status'] ?? 'all';
if (!in_array($status, ['all', 'unread', 'read'], true)) $status = 'all';
$messages = array_filter($allMessages, function (array $row) use ($status): bool {
    if ($status === 'unread') return empty($row['is_read']);
    if ($status === 'read') return !empty($row['is_read']);
    return true;
});

$pageTitle = 'Contact Messages';
$activeNav = 'contacts';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Messages sent from the public Contact Us page. Each submission is stored here and emailed to users who can read contact messages.</p>

<div class="toolbar">
  <div class="filter-tabs" role="tablist" aria-label="Filter messages by read status">
    <a href="contacts" class="filter-tab<?= $status === 'all' ? ' is-active' : '' ?>" role="tab">All <span class="filter-count"><?= $totalCount ?></span></a>
    <a href="contacts?status=unread" class="filter-tab<?= $status === 'unread' ? ' is-active' : '' ?>" role="tab">New <span class="filter-count"><?= $unreadCount ?></span></a>
    <a href="contacts?status=read" class="filter-tab<?= $status === 'read' ? ' is-active' : '' ?>" role="tab">Read <span class="filter-count"><?= $readCount ?></span></a>
  </div>
</div>

<div class="table-card">
  <table class="admin-table">
    <thead>
      <tr>
        <th>Received</th>
        <th>Sender</th>
        <th>Company</th>
        <th>Message</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($messages as $m):
          $isUnread = empty($m['is_read']);
          $plain = trim(preg_replace('/\s+/', ' ', (string)$m['message']));
          $snippet = function_exists('mb_strimwidth') ? mb_strimwidth($plain, 0, 80, '…') : (strlen($plain) > 80 ? substr($plain, 0, 77) . '…' : $plain);
      ?>
      <tr class="<?= $isUnread ? 'is-unread-row' : '' ?>">
        <td data-order="<?= e($m['created_at']) ?>" class="cell-muted" style="white-space:nowrap;">
          <?php if ($isUnread): ?><span class="unread-dot" title="Unread"></span><?php endif; ?>
          <?= e(date('M j, Y H:i', strtotime($m['created_at']))) ?>
        </td>
        <td>
          <div class="row-user-meta">
            <a href="contact_view.php?id=<?= (int)$m['id'] ?>" class="row-user-name"><?= e($m['name']) ?></a>
            <span class="row-user-sub"><?= e($m['email']) ?></span>
          </div>
        </td>
        <td><?= e($m['company'] ?: '—') ?></td>
        <td style="max-width:300px;"><?= e($snippet) ?></td>
        <td>
          <div style="display:flex;gap:6px;flex-wrap:wrap;">
            <?= $isUnread ? '<span class="status-pill status-pill-red">New</span>' : '<span class="status-pill status-pill-ok">Read</span>' ?>
            <?= !empty($m['emailed_at']) ? '<span class="status-pill status-pill-info">Emailed</span>' : '<span class="status-pill status-pill-off">Not emailed</span>' ?>
          </div>
        </td>
        <td class="row-actions">
          <a href="contact_view.php?id=<?= (int)$m['id'] ?>" class="action-btn"><?= adminIcon('mail-open', 14) ?> Open</a>
          <form method="post" action="contact_delete.php" onsubmit="return confirm('Delete this contact message?');">
            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="action-btn action-btn-icon action-btn-danger" title="Delete message" aria-label="Delete message from <?= e($m['name']) ?>"><?= adminIcon('trash', 14) ?></button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
