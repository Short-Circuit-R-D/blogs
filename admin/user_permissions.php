<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
requireCan('users.assign_permissions');

$me = (int)currentUserId();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$user = $id ? rbacUser($id) : null;
if (!$user) redirect('users.php');
if ($e = rbacGuardTarget($me, $id, true)) { http_response_code(403); die(e($e)); }

$isSelf  = $id === $me;
$errors  = [];
$notice  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'set') {
        $r = rbacSetOverride($me, $id, (string)($_POST['permission'] ?? ''), (string)($_POST['effect'] ?? ''),
                             (string)($_POST['expires_at'] ?? '') ?: null, (string)($_POST['reason'] ?? ''));
        if ($r['ok']) $notice = 'Custom permission saved. It applies on their next click.'; else $errors[] = $r['error'];
    } elseif ($action === 'clear') {
        $r = rbacClearOverride($me, $id, (string)($_POST['permission'] ?? ''));
        if ($r['ok']) $notice = 'Custom permission removed.'; else $errors[] = $r['error'];
    } elseif ($action === 'scope') {
        if ($isSelf) { $errors[] = 'You cannot change your own reviewer scope.'; }
        else {
            $ids = array_values(array_unique(array_map('intval', (array)($_POST['scope'] ?? []))));
            $valid = array_map('intval', db()->query('SELECT id FROM categories')->fetchAll(PDO::FETCH_COLUMN));
            $ids = array_values(array_intersect($ids, $valid));
            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM reviewer_category_scopes WHERE user_id = ?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO reviewer_category_scopes (user_id, category_id) VALUES (?,?)');
            foreach ($ids as $cid) $ins->execute([$id, $cid]);
            $pdo->commit();
            rbacAudit($me, $id, null, 'reviewer_scope_set', null, $ids ? implode(',', $ids) : 'all categories');
            $notice = $ids ? 'Reviewer scope saved: only the selected categories.' : 'Reviewer scope cleared: all categories.';
        }
    }
    permResetCache();
}

$eff = permEffective($id);
$perms = rbacAllPermissions();

// which roles grant what
$via = [];
foreach (db()->query('SELECT ur.user_id, g.permission_id, r.name FROM user_roles ur JOIN role_grants g ON g.role_id = ur.role_id JOIN roles r ON r.id = ur.role_id') as $row) {
    if ((int)$row['user_id'] === $id) $via[(int)$row['permission_id']][] = $row['name'];
}
$ov = [];
$st = db()->prepare('SELECT o.*, p.slug FROM user_overrides o JOIN permissions p ON p.id = o.permission_id WHERE o.user_id = ?');
$st->execute([$id]);
foreach ($st->fetchAll() as $o) $ov[$o['slug']] = $o;

$groups = [];
foreach ($perms as $p) $groups[$p['group_name']][] = $p;
$roleNames = array_map(fn($r) => $r['name'], $eff['roles']);
$scope = reviewerScopeIds($id);
$cats = categoriesList();

$pageTitle = 'Permissions: ' . ($user['name'] ?: $user['email']);
$activeNav = 'users';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub"><a href="users.php">← Users</a> · Roles: <strong><?= e(implode(', ', $roleNames) ?: 'none') ?></strong><?= $eff['super'] ? ' · Super Admin: always allowed everything' : '' ?><?= !(int)$user['is_active'] ? ' · <span class="badge-off">deactivated: no access at all</span>' : '' ?></p>
<?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>

<?php if (!$isSelf && !$eff['super']): ?>
<h3 style="margin:8px 0;">Add a custom permission</h3>
<form method="post" class="admin-form" style="max-width:860px;">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <input type="hidden" name="action" value="set">
  <div class="form-grid-2">
    <label>Permission
      <select name="permission" required>
        <?php foreach ($groups as $g => $list): ?><optgroup label="<?= e($g) ?>">
          <?php foreach ($list as $p): ?><option value="<?= e($p['slug']) ?>"><?= e($p['label']) ?> (<?= e($p['slug']) ?>)</option><?php endforeach; ?>
        </optgroup><?php endforeach; ?>
      </select></label>
    <label>Effect
      <select name="effect"><option value="allow">Allow (add this permission)</option><option value="deny">Deny (take it away, beats any role)</option></select></label>
  </div>
  <div class="form-grid-2">
    <label>Expires <span class="hint">(optional)</span> <input type="datetime-local" name="expires_at"></label>
    <label>Reason <span class="hint">(optional)</span> <input type="text" name="reason" maxlength="255"></label>
  </div>
  <div class="form-actions"><button type="submit" class="btn-primary">Save custom permission</button></div>
</form>
<?php elseif ($isSelf): ?><p class="hint">You cannot change your own permissions.</p><?php endif; ?>

<?php if ($ov): ?>
<h3 style="margin:22px 0 8px;">Custom permissions on this account</h3>
<table class="admin-table"><thead><tr><th>Permission</th><th>Effect</th><th>Expires</th><th>Reason</th><th></th></tr></thead><tbody>
<?php foreach ($ov as $o): ?>
  <tr><td><code><?= e($o['slug']) ?></code></td>
    <td><?= $o['effect'] === 'allow' ? '<span class="badge-ok">Allow</span>' : '<span class="badge-off">Deny</span>' ?></td>
    <td><?= $o['expires_at'] ? e($o['expires_at']) . (strtotime($o['expires_at']) < time() ? ' <span class="badge-off">(expired)</span>' : '') : '—' ?></td>
    <td><?= e($o['reason'] ?: '—') ?></td>
    <td><?php if (!$isSelf): ?><form method="post" style="display:inline;"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="clear"><input type="hidden" name="permission" value="<?= e($o['slug']) ?>"><button class="link-danger" type="submit">Remove</button></form><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>

<h3 style="margin:26px 0 8px;">Reviewer scope</h3>
<p class="hint">Leave everything unticked = this person may use <strong>all</strong> categories when reviewing. Tick some = only those.</p>
<form method="post" class="admin-form">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="scope">
  <?php foreach ($cats as $c): ?>
    <label class="checkbox-label"><input type="checkbox" name="scope[]" value="<?= (int)$c['id'] ?>" <?= in_array((int)$c['id'], $scope, true) ? 'checked' : '' ?> <?= $isSelf ? 'disabled' : '' ?>> <?= e($c['name']) ?></label>
  <?php endforeach; ?>
  <?php if (!$isSelf): ?><div class="form-actions"><button type="submit" class="btn-secondary">Save scope</button></div><?php endif; ?>
</form>

<h3 style="margin:26px 0 8px;">What this person can do right now</h3>
<?php foreach ($groups as $g => $list): ?>
<h4 style="margin:14px 0 4px;"><?= e($g) ?></h4>
<table class="admin-table"><thead><tr><th style="min-width:300px;">Permission</th><th>From roles</th><th>Custom</th><th>Result</th></tr></thead><tbody>
<?php foreach ($list as $p):
    $allowed = $eff['super'] || isset($eff['perms'][$p['slug']]);
    $o = $ov[$p['slug']] ?? null;
    $active = $o && (!$o['expires_at'] || strtotime($o['expires_at']) > time());
?>
  <tr><td><?= e($p['label']) ?> <code style="opacity:.55;"><?= e($p['slug']) ?></code></td>
    <td><?= e(implode(', ', $via[(int)$p['id']] ?? []) ?: '—') ?></td>
    <td><?= $o ? ($o['effect'] === 'allow' ? 'Allow' : 'Deny') . ($active ? '' : ' (expired)') : '—' ?></td>
    <td><?= $allowed ? '<span class="badge-ok">Allowed</span>' : '<span class="badge-off">No</span>' ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php endforeach; ?>

<?php include __DIR__ . '/partials_footer.php'; ?>
