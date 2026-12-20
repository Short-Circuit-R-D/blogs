<?php
require_once __DIR__ . '/../includes/auth.php';

ensureAdminUsersSchema();

$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$error = null;
$admin = null;

if ($token === '') {
    $error = 'This reset link is missing its token.';
} else {
    $st = db()->prepare('SELECT * FROM admin_users WHERE reset_token_hash = ?');
    $st->execute([hash('sha256', $token)]);
    $admin = $st->fetch() ?: null;
    if (!$admin) {
        $error = 'This reset link is not valid or has already been used.';
    } elseif (empty($admin['reset_expires_at']) || strtotime((string)$admin['reset_expires_at']) < time()) {
        $error = 'This reset link has expired. Request a new one.';
        $admin = null;
    } elseif (empty($admin['is_active'])) {
        $error = 'This admin account has been deactivated.';
        $admin = null;
    }
}

if ($admin && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['password_confirm'] ?? '');
    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        // Opening the emailed link proves the mailbox, so this also confirms the email.
        db()->prepare(
            'UPDATE admin_users
                SET password_hash = ?, reset_token_hash = NULL, reset_expires_at = NULL,
                    invite_token_hash = NULL, invite_expires_at = NULL,
                    email_verified_at = COALESCE(email_verified_at, NOW())
              WHERE id = ?'
        )->execute([password_hash($password, PASSWORD_DEFAULT), (int)$admin['id']]);
        adminAuditLog('password_reset_done', (string)$admin['username'], 'Admin password reset through the emailed link');
        session_regenerate_id(true);
        $_SESSION['flash_login_ok'] = 'Password changed. You can log in now.';
        redirect('login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Choose a new password — Lighting CMS</title>
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<base href="<?= e(appUrl()) ?>">
<link rel="stylesheet" href="assets/admin.css">
</head>
<body class="login-body">
  <div class="login-card">
    <p class="eyebrow">Short Circuit Company</p>
    <h1>New password</h1>
    <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($admin): ?>
      <form method="post" novalidate style="display:flex;flex-direction:column;gap:14px;">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <label>New password
          <input type="password" name="password" minlength="8" autocomplete="new-password" required autofocus>
        </label>
        <label>Confirm new password
          <input type="password" name="password_confirm" minlength="8" autocomplete="new-password" required>
        </label>
        <button type="submit">Save password</button>
      </form>
    <?php else: ?>
      <p><a class="logout-link" href="forgot">Request a new link</a></p>
      <p><a class="logout-link" href="login">Back to login</a></p>
    <?php endif; ?>
  </div>
</body>
</html>
