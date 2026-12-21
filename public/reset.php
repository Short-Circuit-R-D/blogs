<?php
require_once __DIR__ . '/../includes/auth_user.php';
if (!localAccountsEnabled()) redirect('login.php');

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$user = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $st = db()->prepare('SELECT id, reset_expires_at FROM users WHERE reset_token_hash = ? AND is_active = 1');
    $st->execute([hash('sha256', $token)]);
    $row = $st->fetch();
    if ($row && strtotime((string)$row['reset_expires_at']) > time()) $user = $row;
}

$error = null;
$done = false;
if ($user && $_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();
    $password = (string)($_POST['password'] ?? '');
    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== (string)($_POST['password2'] ?? '')) {
        $error = 'The two passwords do not match.';
    } else {
        db()->prepare('UPDATE users SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), (int)$user['id']]);
        $done = true;
    }
}

$pageTitle = 'Choose a new password';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/partials_header.php';
?>
<div class="wrap section" style="border-top:none;max-width:480px;">
  <h1>Choose a new password</h1>
  <?php if ($done): ?>
    <div class="alert alert-success">Password changed. <a href="login">Log in</a></div>
  <?php elseif (!$user): ?>
    <div class="alert">This link is invalid or expired. <a href="forgot">Ask for a new one</a>.</div>
  <?php else: ?>
    <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <p><label>New password<br><input type="password" name="password" minlength="8" autocomplete="new-password" required></label></p>
      <p><label>Repeat it<br><input type="password" name="password2" minlength="8" autocomplete="new-password" required></label></p>
      <button type="submit" class="btn-primary">Save password</button>
    </form>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
