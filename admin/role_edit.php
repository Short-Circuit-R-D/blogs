<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rbac_admin.php';
requireLogin();
requireCan('roles.view');

$me   = (int)currentUserId();
$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$role = $id ? rbacRole($id) : null;
if (!$role) redirect('roles.php');

$errors = [];
$notice = null;
$locked = (int)$role['is_superuser'] === 1;
$above  = !rbacIsSuper($me) && (int)$role['level'] >= rbacLevel($me);     // a role at/above your own level is view-only
$canDetails = can('roles.update') && !$locked && !$above;
$canPerms   = can('roles.manage_permissions') && !$locked && !$above;
$canDelete  = can('roles.delete') && !$role['is_system'] && !$locked && !$above;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'delete') {
        $r = rbacDeleteRole($me, $id);
        if ($r['ok']) { $_SESSION['admin_flash'] = 'Role deleted.'; redirect('roles.php'); }
        $errors[] = $r['error'];
    } else {
        if ($canDetails) {
            $r = rbacUpdateRole($me, $id, (string)($_POST['name'] ?? ''), (string)($_POST['description'] ?? ''), isset($_POST['level']) ? (int)$_POST['level'] : null);
            if (!$r['ok']) $errors[] = $r['error'];
        }
        if ($canPerms && !$errors) {
            $r = rbacSetRolePermissions($me, $id, array_map('strval', (array)($_POST['perms'] ?? [])));
            if (!$r['ok']) $errors[] = $r['error'];
            elseif ($r['added'] || $r['removed']) $notice = 'Saved. Added ' . count($r['added']) . ', removed ' . count($r['removed']) . ' permission(s). People with this role are affected immediately.';
        }
        if (!$errors && !$notice) $notice = 'Saved.';
        $role = rbacRole($id);
    }
}

$flash = $_SESSION['admin_flash'] ?? '';
unset($_SESSION['admin_flash']);

$perms  = rbacAllPermissions();
$have   = rbacRolePermissionMatrix()[$id] ?? [];
$groups = [];
foreach ($perms as $p) $groups[$p['group_name']][] = $p;
$userCount = (int)db()->query('SELECT COUNT(*) FROM user_roles WHERE role_id = ' . (int)$id)->fetchColumn();
$maxLevel = rbacIsSuper($me) ? 99 : max(0, rbacLevel($me) - 1);

$pageTitle = 'Role: ' . $role['name'];
$activeNav = 'roles';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub"><a href="roles.php">← All roles</a> · <?= (int)$userCount ?> person(s) hold this role · level <?= (int)$role['level'] ?><?= $role['is_system'] ? ' · built-in' : '' ?></p>

<?php if ($locked): ?><div class="alert-ok">The Super Admin role always has every permission and cannot be edited.</div>
<?php elseif ($above): ?><div class="alert-ok">This role is at or above your own level, so you can only look at it.</div><?php endif; ?>
<?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>

<form method="post" class="admin-form">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <input type="hidden" name="action" value="save">

  <div class="form-grid-2">
    <label>Name <input type="text" name="name" maxlength="80" value="<?= e($role['name']) ?>" <?= $canDetails ? '' : 'disabled' ?>></label>
    <label>Level <span class="hint">(1–<?= (int)$maxLevel ?>)</span>
      <input type="number" name="level" min="1" max="<?= (int)$maxLevel ?>" value="<?= (int)$role['level'] ?>" <?= ($canDetails && !$role['is_system']) ? '' : 'disabled' ?>></label>
  </div>
  <label>Description <input type="text" name="description" maxlength="300" value="<?= e($role['description'] ?? '') ?>" <?= $canDetails ? '' : 'disabled' ?>></label>

  <h3 style="margin:18px 0 6px;">Permissions</h3>
  <?php if ($canPerms): ?><p class="hint">You can only add permissions that you hold yourself (greyed-out ones are not yours to hand out). Removing is always allowed.</p><?php endif; ?>
  <?php foreach ($groups as $group => $list): ?>
    <fieldset style="border:1px solid #d9dfe7;border-radius:8px;padding:10px 16px;margin:10px 0;">
      <legend><strong><?= e($group) ?></strong>
        <?php if ($canPerms): ?><a href="#" class="hint grp-all" style="margin-left:8px;">all</a> <a href="#" class="hint grp-none">none</a><?php endif; ?></legend>
      <?php foreach ($list as $p):
          $checked = $locked || !empty($have[$p['slug']]);
          $mayToggle = $canPerms && ($checked || userCan($me, $p['slug']));
      ?>
        <label class="checkbox-label" style="<?= $mayToggle || $locked ? '' : 'opacity:.5;' ?>">
          <input type="checkbox" name="perms[]" value="<?= e($p['slug']) ?>" <?= $checked ? 'checked' : '' ?> <?= $mayToggle ? '' : 'disabled' ?>>
          <?= e($p['label']) ?> <code style="opacity:.55;"><?= e($p['slug']) ?></code><?= $p['is_sensitive'] ? ' <span class="badge-pending">sensitive</span>' : '' ?>
        </label>
      <?php endforeach; ?>
    </fieldset>
  <?php endforeach; ?>

  <div class="form-actions">
    <?php if ($canDetails || $canPerms): ?><button type="submit" class="btn-primary">Save role</button><?php endif; ?>
    <a href="roles.php" class="btn-secondary">Back</a>
  </div>
</form>

<?php if ($canDelete): ?>
<form method="post" style="margin-top:22px;" onsubmit="return confirm('Delete this role? This cannot be undone.');">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <input type="hidden" name="action" value="delete">
  <button type="submit" class="link-danger">Delete this role</button>
  <?php if ($userCount): ?><span class="hint"> — <?= (int)$userCount ?> person(s) still have it; move them to another role first.</span><?php endif; ?>
</form>
<?php endif; ?>

<script>
document.querySelectorAll('.grp-all, .grp-none').forEach(function (a) {
  a.addEventListener('click', function (ev) {
    ev.preventDefault();
    var on = a.classList.contains('grp-all');
    a.closest('fieldset').querySelectorAll('input[type=checkbox]:not(:disabled)').forEach(function (c) { c.checked = on; });
  });
});
</script>
<?php include __DIR__ . '/partials_footer.php'; ?>
