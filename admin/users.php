<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('users.view');

$flash = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);
$users = db()->query(
    "SELECT u.*,
            (SELECT GROUP_CONCAT(r.name ORDER BY r.level DESC SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS role_names,
            EXISTS(SELECT 1 FROM user_overrides o JOIN permissions p ON p.id = o.permission_id
                   WHERE o.user_id = u.id AND o.effect = 'allow' AND p.slug IN ('topics.publish','articles.publish')) AS preapproved_now
     FROM users u ORDER BY u.created_at DESC"
)->fetchAll();

$activeCount = 0;
foreach ($users as $row) if (!empty($row['is_active'])) $activeCount++;

$pageTitle = 'Site Users';
$activeNav = 'users';
include __DIR__ . '/partials_header.php';
?>
<?php if ($flash): ?><div class="alert-ok"><?= e($flash) ?></div><?php endif; ?>
<p class="page-sub">Public accounts on the website. Assign roles, manage individual permission overrides, or activate/deactivate accounts.</p>

<div class="toolbar">
  <div class="filter-tabs" aria-label="Users summary">
    <span class="filter-tab is-active">All <span class="filter-count"><?= count($users) ?></span></span>
    <span class="filter-tab">Active <span class="filter-count"><?= $activeCount ?></span></span>
    <span class="filter-tab">Disabled <span class="filter-count"><?= max(0, count($users) - $activeCount) ?></span></span>
  </div>
  <div class="toolbar-actions">
    <?php if (can('users.create')): ?><a href="user/new" class="btn-primary"><?= adminIcon('plus', 15) ?> New User</a><?php endif; ?>
  </div>
</div>

<div class="table-card">
  <table class="admin-table">
    <thead>
      <tr><th>User</th><th>Roles</th><th>Pre-approved</th><th>Status</th><th>Joined</th><th>Actions</th></tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u):
          $initial = mb_substr(trim((string)($u['name'] ?: $u['email'])), 0, 1);
      ?>
      <tr>
        <td data-search="<?= e($u['name'] . ' ' . $u['email']) ?>">
          <div class="row-user">
            <span class="avatar-initials"><?= e($initial) ?></span>
            <div class="row-user-meta">
              <span class="row-user-name"><?= e($u['name']) ?></span>
              <span class="row-user-sub"><?= e($u['email']) ?></span>
            </div>
          </div>
        </td>
        <td><span class="pill"><?= e($u['role_names'] ?: roleLabel($u['role'])) ?></span></td>
        <td><?= $u['preapproved_now'] ? '<span class="status-pill status-pill-ok">Yes</span>' : '<span class="status-pill status-pill-off">No</span>' ?></td>
        <td><?= $u['is_active'] ? '<span class="status-pill status-pill-ok">Active</span>' : '<span class="status-pill status-pill-red">Disabled</span>' ?></td>
        <td data-order="<?= e($u['created_at']) ?>" class="cell-muted"><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
        <td class="row-actions">
          <?php if (can('users.update')): ?>
            <a href="user/<?= (int)$u['id'] ?>" class="action-btn"><?= adminIcon('edit', 14) ?> Edit</a>
          <?php endif; ?>
          <?php if (can('users.assign_permissions')): ?>
            <a href="user_permissions.php?id=<?= (int)$u['id'] ?>" class="action-btn" title="Manage user permissions &amp; overrides"><?= adminIcon('roles', 14) ?> Permissions</a>
          <?php endif; ?>
          <?php if (can('users.delete')): ?>
            <form method="post" action="user_delete.php" onsubmit="return confirm('Delete this user account? This cannot be undone.');">
              <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
              <button type="submit" class="action-btn action-btn-icon action-btn-danger" title="Delete user" aria-label="Delete <?= e($u['name']) ?>"><?= adminIcon('trash', 14) ?></button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
