<?php
require_once __DIR__ . '/../includes/auth.php';

if (currentAdmin()) {
    redirect('dashboard.php');
}

ensureAdminUsersSchema();

$done = false;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $who = trim((string)($_POST['identity'] ?? ''));
    $ip  = function_exists('adminAuditClientIp') ? adminAuditClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');

    if ($who === '') {
        $error = 'Enter your username or email.';
    } elseif (!adminThrottleHit('admin-reset-ip', $ip, 8) || !adminThrottleHit('admin-reset-who', $who, 3)) {
        $error = 'Too many reset requests. Please wait an hour and try again.';
        adminAuditLog('password_reset_throttled', $who, 'Too many reset requests');
    } else {
        $st = db()->prepare('SELECT * FROM admin_users WHERE username = ? OR email = ? LIMIT 1');
        $st->execute([$who, $who]);
        $admin = $st->fetch();
        if ($admin && !empty($admin['is_active']) && filter_var((string)$admin['email'], FILTER_VALIDATE_EMAIL)) {
            $token = issueAdminResetToken((int)$admin['id']);
            $sent = sendAdminResetEmail($admin, $token);
            adminAuditLog($sent ? 'password_reset_sent' : 'password_reset_mail_failed', (string)$admin['username'], 'Admin password reset email requested');
        } else {
            adminAuditLog('password_reset_unknown', $who, 'Reset requested for an unknown, inactive or email-less account');
        }
        // Same answer whether or not the account exists, so this page cannot be used to find usernames.
        $done = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot password — Lighting CMS</title>
<meta name="robots" content="noindex, nofollow">
<base href="<?= e(appUrl()) ?>">
<link rel="stylesheet" href="assets/admin.css">
</head>
<body class="login-body">
  <div class="login-card">
    <p class="eyebrow">Short Circuit Company</p>
    <h1>Forgot password</h1>
    <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($done): ?>
      <div class="alert-ok">If that account exists and has an email address, a reset link is on its way. It expires in 60 minutes.</div>
      <p><a class="logout-link" href="login">Back to login</a></p>
    <?php else: ?>
      <p style="font-size:13px;color:#666;margin:0;">Enter your username or email and we will email you a one-time link to choose a new password.</p>
      <form method="post" novalidate style="display:flex;flex-direction:column;gap:14px;">
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <label>Username or email
          <input type="text" name="identity" autocomplete="username" required autofocus>
        </label>
        <button type="submit">Email me a reset link</button>
      </form>
      <p><a class="logout-link" href="login">Back to login</a></p>
    <?php endif; ?>
  </div>
</body>
</html>
