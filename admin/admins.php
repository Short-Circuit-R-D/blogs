<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('users.view');

$flash = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);

$admins = db()->query('SELECT * FROM admin_users ORDER BY created_at DESC')->fetchAll();
$confirmedCount = 0;
foreach ($admins as $row) if (!empty($row['is_active']) && !empty($row['email_verified_at'])) $confirmedCount++;

$pageTitle = 'CMS Staff';
$activeNav = 'admins';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Staff accounts that can sign in to this dashboard (<code>admin_users</code>). New staff must confirm their one-time email link before signing in.</p>

<?php if ($flash): ?><div class="alert-ok"><?= e($flash) ?></div><?php endif; ?>

<div class="toolbar">
  <div class="filter-tabs" aria-label="CMS staff summary">
    <span class="filter-tab is-active">All <span class="filter-count"><?= count($admins) ?></span></span>
    <span class="filter-tab">Confirmed <span class="filter-count"><?= $confirmedCount ?></span></span>
    <span class="filter-tab">Pending / Off <span class="filter-count"><?= max(0, count($admins) - $confirmedCount) ?></span></span>
  </div>
  <div class="toolbar-actions">
    <a href="admin-user/new" class="btn-primary"><?= adminIcon('plus', 15) ?> Invite Staff</a>
  </div>
</div>

<div class="table-card">
  <table class="admin-table">
    <thead>
      <tr>
        <th>Staff member</th>
        <th>Username</th>
        <th>Phone</th>
        <th>Role / Company</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($admins as $a):
          $initial = mb_substr(trim((string)($a['name'] ?: $a['username'])), 0, 1);
      ?>
      <tr>
        <td data-search="<?= e(($a['name'] ?? '') . ' ' . ($a['email'] ?? '') . ' ' . $a['username']) ?>">
          <div class="row-user">
            <span class="avatar-initials avatar-initials-red"><?= e($initial) ?></span>
            <div class="row-user-meta">
              <span class="row-user-name"><?= e($a['name'] ?: $a['username']) ?></span>
              <span class="row-user-sub"><?= e($a['email'] ?: '—') ?></span>
            </div>
          </div>
        </td>
        <td><code class="cell-code"><?= e($a['username']) ?></code></td>
        <td class="cell-muted"><?= e($a['phone'] ?: '—') ?></td>
        <td>
          <div class="row-user-meta">
            <span><?= e($a['title'] ?: '—') ?></span>
            <?php if (!empty($a['company'])): ?><span class="row-user-sub"><?= e($a['company']) ?></span><?php endif; ?>
          </div>
        </td>
        <td>
          <?php if (empty($a['is_active'])): ?>
            <span class="status-pill status-pill-off">Off</span>
          <?php elseif (empty($a['email_verified_at'])): ?>
            <span class="status-pill status-pill-warn">Awaiting confirm</span>
          <?php else: ?>
            <span class="status-pill status-pill-ok">Confirmed</span>
          <?php endif; ?>
        </td>
        <td class="row-actions">
          <a href="admin-user/<?= (int)$a['id'] ?>" class="action-btn"><?= adminIcon('edit', 14) ?> Edit</a>
          <?php if ((int)$a['id'] !== (int)currentAdmin()['id'] && empty($a['email_verified_at'])): ?>
          <form method="post" action="admin_resend.php">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="action-btn" title="Resend invitation email"><?= adminIcon('send', 14) ?> Resend</button>
          </form>
          <?php endif; ?>
          <?php if ((int)$a['id'] !== (int)currentAdmin()['id']): ?>
          <form method="post" action="admin_delete.php" onsubmit="return confirm('Delete this CMS admin? They will no longer receive contact emails or be able to log in.');">
            <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="action-btn action-btn-icon action-btn-danger" title="Delete staff member" aria-label="Delete <?= e($a['username']) ?>"><?= adminIcon('trash', 14) ?></button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
