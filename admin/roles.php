<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rbac_admin.php';
requireLogin();
requireCan('roles.view');

$me = (int)currentUserId();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    csrfCheck();
    $r = rbacCreateRole($me, (string)($_POST['slug'] ?? ''), (string)($_POST['name'] ?? ''), (string)($_POST['description'] ?? ''), (int)($_POST['level'] ?? 0), []);
    if ($r['ok']) {
        $_SESSION['admin_flash'] = 'Role created. Now choose its permissions.';
        redirect('role_edit.php?id=' . (int)$r['role_id']);
    }
    $error = $r['error'];
}
$flash = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);

$roles   = rbacAllRoles();
$perms   = rbacAllPermissions();
$matrix  = rbacRolePermissionMatrix();
$groups  = [];
foreach ($perms as $p) $groups[$p['group_name']][] = $p;
$maxLevel = rbacIsSuper($me) ? 99 : max(0, rbacLevel($me) - 1);

$pageTitle = 'Roles & Permissions';
$activeNav = 'roles';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Access is controlled by <strong>permissions</strong>. A role bundles permissions together; individual overrides can also be set under <strong>Site Users → Permissions</strong>.</p>

<?php if ($flash): ?><div class="alert-ok"><?= e($flash) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<div class="table-card" style="margin-bottom:24px;">
  <table class="admin-table">
    <thead><tr><th>Role</th><th>Level</th><th>People</th><th>Permissions</th><th>Description</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($roles as $r): ?>
      <tr>
        <td>
          <strong><?= e($r['name']) ?></strong>
          <?php if ($r['is_system']): ?><span class="status-pill status-pill-plain" style="margin-left:6px;">built-in</span><?php endif; ?>
          <div><code class="cell-code"><?= e($r['slug']) ?></code></div>
        </td>
        <td data-order="<?= (int)$r['level'] ?>"><span class="order-chip"><?= (int)$r['level'] ?></span></td>
        <td><span class="views-cell"><?= adminIcon('users', 13) ?> <?= (int)$r['user_count'] ?></span></td>
        <td><?= $r['is_superuser'] ? '<span class="status-pill status-pill-red">All (super)</span>' : '<span class="pill">' . (int)$r['grant_count'] . ' grants</span>' ?></td>
        <td class="cell-muted"><?= e($r['description'] ?: '—') ?></td>
        <td class="row-actions">
          <a href="role_edit.php?id=<?= (int)$r['id'] ?>" class="action-btn">
            <?= adminIcon(can('roles.update') || can('roles.manage_permissions') ? 'edit' : 'eye', 14) ?>
            <?= can('roles.update') || can('roles.manage_permissions') ? 'Edit' : 'View' ?>
          </a>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if (can('roles.create')): ?>
<div class="panel-card" style="max-width:860px;margin-bottom:28px;">
  <div class="panel-card-head">
    <h2 class="panel-card-title"><?= adminIcon('plus', 15) ?> Create Custom Role</h2>
  </div>
  <form method="post" style="display:flex;flex-direction:column;gap:14px;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="action" value="create">
    <div class="form-grid-2">
      <label style="display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:600;">Name
        <input type="text" name="name" maxlength="80" required placeholder="e.g. Photographer" style="font-family:var(--font-body);font-size:13px;padding:9px 11px;border:1px solid var(--border);border-radius:7px;">
      </label>
      <label style="display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:600;">Short name <span class="hint" style="font-weight:400;">(a–z, 0–9, _)</span>
        <input type="text" name="slug" maxlength="40" required placeholder="photographer" style="font-family:var(--font-body);font-size:13px;padding:9px 11px;border:1px solid var(--border);border-radius:7px;">
      </label>
    </div>
    <div class="form-grid-2">
      <label style="display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:600;">Level <span class="hint" style="font-weight:400;">(1–<?= (int)$maxLevel ?>)</span>
        <input type="number" name="level" min="1" max="<?= (int)$maxLevel ?>" value="<?= min(25, max(1, $maxLevel)) ?>" required style="font-family:var(--font-body);font-size:13px;padding:9px 11px;border:1px solid var(--border);border-radius:7px;">
      </label>
      <label style="display:flex;flex-direction:column;gap:5px;font-size:12px;font-weight:600;">Description
        <input type="text" name="description" maxlength="300" placeholder="What this role is responsible for" style="font-family:var(--font-body);font-size:13px;padding:9px 11px;border:1px solid var(--border);border-radius:7px;">
      </label>
    </div>
    <div class="form-actions"><button type="submit" class="btn-primary"><?= adminIcon('plus', 14) ?> Create role</button></div>
  </form>
</div>
<?php endif; ?>

<div class="dash-section-head">
  <h2 class="dash-section-title"><?= adminIcon('layers', 16) ?> Permission Matrix</h2>
</div>
<?php foreach ($groups as $group => $list): ?>
  <div class="table-card" style="margin-bottom:16px;">
    <h3 style="font-family:var(--font-headline);text-transform:uppercase;font-size:14px;margin:0 0 10px;letter-spacing:.04em;color:#333;"><?= e($group) ?></h3>
    <table class="admin-table" data-no-dt>
      <thead><tr><th style="min-width:260px;">Permission</th>
        <?php foreach ($roles as $r): ?><th style="text-align:center;white-space:nowrap;"><?= e($r['name']) ?></th><?php endforeach; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($list as $p): ?>
        <tr>
          <td>
            <strong><?= e($p['label']) ?></strong>
            <?php if ($p['is_sensitive']): ?><span class="status-pill status-pill-warn" style="margin-left:6px;">sensitive</span><?php endif; ?>
            <div><code class="cell-code"><?= e($p['slug']) ?></code></div>
          </td>
          <?php foreach ($roles as $r): ?>
            <td style="text-align:center;"><?= ($r['is_superuser'] || !empty($matrix[(int)$r['id']][$p['slug']])) ? '<span class="status-pill status-pill-ok" style="padding:2px 7px;">✓</span>' : '<span style="opacity:.25;">—</span>' ?></td>
          <?php endforeach; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endforeach; ?>

<?php include __DIR__ . '/partials_footer.php'; ?>
