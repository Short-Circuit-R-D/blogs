<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rbac_admin.php';
requireLogin();

$id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
requireCan($id ? 'users.update' : 'users.create');

$me   = (int)currentUserId();
$user = ['id' => 0, 'name' => '', 'email' => '', 'role' => 'client', 'is_preapproved' => 0, 'is_active' => 1, 'is_subscribed' => 1];

if ($id) {
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) redirect('users.php');
    if ($e = rbacGuardTarget($me, $id, true)) { http_response_code(403); die(e($e)); }
    $user = $found;
}

$errors    = [];
$isNew     = !$id;
$isSelf    = $id && $id === $me;
$canRoles  = can('users.assign_roles') && !$isSelf;
$canPerms  = can('users.assign_permissions') && !$isSelf;
$myRoleIds = $id ? rbacUserRoleIds($id) : [(int)(rbacRoleBySlug('client')['id'] ?? 0)];

$hasPreapproval = false;
if ($id) {
    $q = db()->prepare("SELECT COUNT(*) FROM user_overrides o JOIN permissions p ON p.id = o.permission_id
                        WHERE o.user_id = ? AND o.effect = 'allow' AND p.slug IN ('topics.publish','articles.publish')");
    $q->execute([$id]);
    $hasPreapproval = (int)$q->fetchColumn() > 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();

    $user['name']      = trim($_POST['name'] ?? '');
    $user['email']     = trim($_POST['email'] ?? '');
    $user['is_active'] = $isSelf ? 1 : (isset($_POST['is_active']) ? 1 : 0);
    $password          = localAccountsEnabled() ? (string)($_POST['password'] ?? '') : '';
    $wantedRoles       = array_map('intval', (array)($_POST['roles'] ?? []));
    $wantPreapproved   = isset($_POST['is_preapproved']);

    if ($user['name'] === '')  $errors[] = 'Name is required.';
    if ($user['email'] === '' || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
    if (localAccountsEnabled() && $isNew && strlen($password) < 8) $errors[] = 'Password must be at least 8 characters for a new account.';
    if ($password !== '' && strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($id && !$user['is_active'] && ($g = rbacGuardUserRemoval($me, $id))) $errors[] = $g;

    if (!$errors) {
        $dupStmt = db()->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
        $dupStmt->execute([$user['email'], $id]);
        if ($dupStmt->fetch()) $errors[] = 'Another account already uses that email.';
    }

    if (!$errors) {
        $pdo = db();
        if ($id) {
            if ($password !== '') {
                $pdo->prepare('UPDATE users SET name=?, email=?, is_active=?, password_hash=? WHERE id=?')
                    ->execute([$user['name'], $user['email'], $user['is_active'], password_hash($password, PASSWORD_DEFAULT), $id]);
            } else {
                $pdo->prepare('UPDATE users SET name=?, email=?, is_active=? WHERE id=?')
                    ->execute([$user['name'], $user['email'], $user['is_active'], $id]);
            }
            $targetId = $id;
        } else {
            $pdo->prepare("INSERT INTO users (name, email, role, is_preapproved, is_active, password_hash, is_subscribed, unsubscribe_token) VALUES (?,?,'client',0,?,?,0,?)")
                ->execute([$user['name'], $user['email'], $user['is_active'], $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null, bin2hex(random_bytes(24))]);
            $targetId = (int)$pdo->lastInsertId();
        }

        if ($canRoles && isset($_POST['roles_submitted'])) {
            $r = rbacSetUserRoles($me, $targetId, $wantedRoles);
            if (!$r['ok']) $errors[] = $r['error'];
        }
        if ($canPerms && isset($_POST['perms_submitted']) && $wantPreapproved !== $hasPreapproval) {
            foreach (['topics.publish', 'articles.publish'] as $slug) {
                $r = $wantPreapproved
                    ? rbacSetOverride($me, $targetId, $slug, 'allow', null, 'Pre-approved')
                    : rbacClearOverride($me, $targetId, $slug);
                if (!$r['ok']) { $errors[] = $r['error']; break; }
            }
            if (!$errors) $pdo->prepare('UPDATE users SET is_preapproved = ? WHERE id = ?')->execute([$wantPreapproved ? 1 : 0, $targetId]);
        }
        if (!$errors) redirect('users.php');
        $id = $targetId; $isNew = false;
    }
}

$allRoles = rbacAllRoles();
$overrides = [];
if ($id) {
    $q = db()->prepare('SELECT p.slug, p.label, o.effect, o.expires_at, o.reason FROM user_overrides o JOIN permissions p ON p.id = o.permission_id
                        WHERE o.user_id = ? ORDER BY p.slug');
    $q->execute([$id]);
    $overrides = $q->fetchAll();
}

$pageTitle = $id ? 'Edit User' : 'New User';
$activeNav = 'users';
include __DIR__ . '/partials_header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>

<form method="post" class="admin-form">
  <input type="hidden" name="id" value="<?= (int)$user['id'] ?>">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">

  <div class="form-grid-2">
    <label>Name
      <input type="text" name="name" value="<?= e($user['name']) ?>" required>
    </label>
    <label>Email
      <input type="text" name="email" value="<?= e($user['email']) ?>" required>
    </label>
  </div>

  <?php if (localAccountsEnabled()): ?>
  <label><?= $isNew ? 'Password' : 'New password' ?> <span class="hint"><?= $isNew ? '(8+ characters)' : '(leave blank to keep current password)' ?></span>
    <input type="password" name="password" autocomplete="new-password">
  </label>
  <?php endif; ?>

  <?php if ($canRoles): ?>
  <fieldset style="border:1px solid #d9dfe7;border-radius:8px;padding:12px 16px;margin:12px 0;">
    <legend><strong>Roles</strong> <span class="hint">(a person can hold several)</span></legend>
    <input type="hidden" name="roles_submitted" value="1">
    <?php foreach ($allRoles as $r):
        $touchable = rbacGuardRole($me, $r) === null;
        $checked   = in_array((int)$r['id'], $myRoleIds, true);
    ?>
      <label class="checkbox-label" style="<?= $touchable ? '' : 'opacity:.55;' ?>">
        <input type="checkbox" name="roles[]" value="<?= (int)$r['id'] ?>" <?= $checked ? 'checked' : '' ?> <?= $touchable ? '' : 'disabled' ?>>
        <strong><?= e($r['name']) ?></strong> <span class="hint">— <?= e($r['description'] ?: '') ?></span>
      </label>
    <?php endforeach; ?>
  </fieldset>
  <?php elseif ($id): ?>
    <p class="hint"><?= $isSelf ? 'You cannot change your own roles.' : 'You can see this account but you do not have permission to change its roles.' ?></p>
  <?php endif; ?>

  <?php if ($canPerms): ?>
    <input type="hidden" name="perms_submitted" value="1">
    <label class="checkbox-label">
      <input type="checkbox" name="is_preapproved" <?= $hasPreapproval ? 'checked' : '' ?>>
      Pre-approved — this account's topics and articles publish without review (grants the <code>topics.publish</code> and <code>articles.publish</code> permissions)
    </label>
  <?php elseif ($hasPreapproval): ?>
    <p class="hint">This account is pre-approved (publishes without review).</p>
  <?php endif; ?>

  <?php if ($isSelf): ?>
    <input type="hidden" name="is_active" value="1">
  <?php else: ?>
  <label class="checkbox-label">
    <input type="checkbox" name="is_active" <?= $user['is_active'] ? 'checked' : '' ?>>
    Active (uncheck to block this account from logging in)
  </label>
  <?php endif; ?>

  <?php if ($overrides): ?>
  <h3 style="margin-top:18px;">Custom permissions on this account</h3>
  <table class="admin-table"><thead><tr><th>Permission</th><th>Effect</th><th>Expires</th><th>Reason</th></tr></thead><tbody>
    <?php foreach ($overrides as $o): ?>
      <tr><td><code><?= e($o['slug']) ?></code></td>
          <td><?= $o['effect'] === 'allow' ? '<span class="badge-ok">Allow</span>' : '<span class="badge-off">Deny</span>' ?></td>
          <td><?= $o['expires_at'] ? e($o['expires_at']) : '—' ?></td><td><?= e($o['reason'] ?: '—') ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>

  <?php if ($id && can('users.assign_permissions') && !$isSelf): ?>
    <p><a href="user_permissions.php?id=<?= (int)$id ?>">Fine-tune this person's permissions (custom allow / deny, expiry, reviewer scope) →</a></p>
  <?php endif; ?>

  <div class="form-actions">
    <button type="submit" class="btn-primary">Save User</button>
    <a href="users" class="btn-secondary">Cancel</a>
  </div>
</form>

<?php include __DIR__ . '/partials_footer.php'; ?>
