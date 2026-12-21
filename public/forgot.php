<?php
require_once __DIR__ . '/../includes/auth_user.php';
if (!localAccountsEnabled()) redirect('login.php');

$sent = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($email, FILTER_VALIDATE_EMAIL)
        && !adminThrottleBlocked('reset-user', $email, 3, 3600) && !adminThrottleBlocked('reset-ip', $ip, 10, 3600)) {
        adminThrottleHit('reset-user', $email, 3, 3600);
        adminThrottleHit('reset-ip', $ip, 10, 3600);
        $st = db()->prepare('SELECT id, name, email FROM users WHERE email = ? AND is_active = 1');
        $st->execute([$email]);
        if ($user = $st->fetch()) sendPasswordReset($user);
    }
    $sent = true; // same answer whether the account exists or not
}

$pageTitle = 'Forgot password';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/partials_header.php';
?>
<div class="wrap section" style="border-top:none;max-width:480px;">
  <h1>Forgot password</h1>
  <?php if ($sent): ?>
    <div class="alert alert-success">If that email has an account, a reset link is on its way.</div>
  <?php else: ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
      <p><label>Email<br><input type="email" name="email" required autofocus></label></p>
      <button type="submit" class="btn-primary">Send reset link</button>
    </form>
  <?php endif; ?>
  <p><a href="login">Back to log in</a></p>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
