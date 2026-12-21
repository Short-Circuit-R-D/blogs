<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/partials_icons.php';
require_once __DIR__ . '/../includes/oidc_admin.php';

if (currentAdmin()) {
    redirect('dashboard.php');
}
// Sign-in happens on the public site. The username/password form stays for emergencies: admin/login.php?local=1
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !isset($_GET['local']) && empty($_SESSION['oidc_admin_error']) && empty($_SESSION['flash_login_ok'])) {
    header('Location: ' . appRootBase() . '/login');
    exit;
}

$error = null;
$okMsg = $_SESSION['flash_login_ok'] ?? null;
unset($_SESSION['flash_login_ok']);
if (!empty($_SESSION['oidc_admin_error'])) {      // failed Short Circuit account sign-in (shown once)
    $error = (string)$_SESSION['oidc_admin_error'];
    unset($_SESSION['oidc_admin_error']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    ensureAdminUsersSchema();
    $ip = function_exists('adminAuditClientIp') ? adminAuditClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $lockUser = $username !== '' ? $username : 'guest';
    $locked = adminThrottleBlocked('admin-login-user', $lockUser, 5, 900) || adminThrottleBlocked('admin-login-ip', $ip, 30, 900);
    if ($locked) {
        adminAuditLog('login_locked', $lockUser, 'Too many failed admin logins');
        $error = 'Too many failed attempts. Please wait 15 minutes and try again, or use Forgot password.';
        $user = false;
    } else {
    $stmt = db()->prepare('SELECT id, username, password_hash, name, email, is_active, email_verified_at FROM admin_users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash']) && empty($user['is_active'])) {
        adminAuditLog('login_fail', $username, 'Deactivated CMS admin login');
        $error = 'This admin account has been deactivated.';
    } elseif ($user && password_verify($password, $user['password_hash']) && empty($user['email_verified_at'])) {
        adminAuditLog('login_fail', $username, 'Unconfirmed CMS admin login');
        $error = 'This account must confirm the one-time link sent to its email before opening the dashboard.';
    } elseif ($user && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $linked = adminLinkedUser($user);
        unset($_SESSION['user'], $_SESSION['oidc_login']);
        $_SESSION['admin_local'] = true;
        $_SESSION['admin'] = [
            'user_id'  => $linked ? (int)$linked['id'] : null,
            'id'       => $user['id'],
            'username' => $user['username'],
            'name'     => $user['name'] ?? '',
            'email'    => $user['email'] ?? '',
        ];
        adminThrottleClear('admin-login-user', $lockUser);
        adminAuditLog('login_success', $user['username'], 'Admin signed in');
        redirect('dashboard.php');
    } else {
        adminThrottleHit('admin-login-user', $lockUser, 5, 900);
        adminThrottleHit('admin-login-ip', $ip, 30, 900);
        adminAuditLog('login_fail', $username !== '' ? $username : 'guest', 'Failed admin login');
        $error = 'Incorrect username or password.';
    }
    }
} else {
    adminAuditLog('login_page_open', 'guest', 'Opened the admin login page');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login — Lighting CMS</title>
<meta name="robots" content="noindex, nofollow">
<base href="<?= e(appUrl()) ?>">
<link rel="stylesheet" href="assets/admin.css?v=<?= (int)@filemtime(__DIR__ . '/assets/admin.css') ?>">
</head>
<body class="login-body">
  <div class="login-shell">
    <section class="login-brand">
      <div>
        <img class="login-brand-logo" src="https://shortcircuit.company/assets/img/logo-dark.svg" alt="Short Circuit Company">
        <p class="eyebrow">Control Panel</p>
        <h1>Lighting <span>CMS</span></h1>
        <p class="login-brand-sub">Sign in with your staff credentials to manage articles, standards, community moderation, and site settings.</p>
        <ul class="login-features">
          <li><span class="login-feature-icon"><?= adminIcon('editor', 15) ?></span> Block-based Article Creator &amp; instant publish toggles</li>
          <li><span class="login-feature-icon"><?= adminIcon('submissions', 15) ?></span> Editorial review queues &amp; community moderation</li>
          <li><span class="login-feature-icon"><?= adminIcon('roles', 15) ?></span> Role-based permissions &amp; audit protection</li>
        </ul>
      </div>
      <a href="../" class="login-back-site"><?= adminIcon('arrow-left', 14) ?> Back to live site</a>
    </section>

    <form class="login-card" method="post" novalidate>
      <div class="login-card-head">
        <p class="eyebrow">Authorized Staff Only</p>
        <h2>Sign In</h2>
        <p>Enter your CMS username and password.</p>
      </div>

      <?php if ($okMsg): ?><div class="alert-ok" style="margin:0;"><?= e($okMsg) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert" style="margin:0;"><?= e($error) ?></div><?php endif; ?>

      <label>Username
        <span class="login-input-wrap">
          <?= adminIcon('users', 16) ?>
          <input type="text" name="username" autocomplete="username" placeholder="Enter your username" required autofocus>
        </span>
      </label>

      <label>Password
        <span class="login-input-wrap">
          <?= adminIcon('lock', 16) ?>
          <input type="password" id="adminLoginPw" name="password" autocomplete="current-password" placeholder="••••••••" required>
          <button type="button" class="pw-toggle" data-toggle-pw="adminLoginPw" aria-label="Show password" title="Show or hide password">
            <?= adminIcon('eye', 16) ?>
          </button>
        </span>
      </label>

      <button type="submit" class="login-submit"><?= adminIcon('arrow-right', 15) ?> Sign In to Dashboard</button>

      <?php if (oidcAdminEnabled()): ?>
        <div class="login-divider"><span>or</span></div>
        <a class="login-submit login-sso" href="oidc_login">
          <?= adminIcon('roles', 15) ?> <?= e(oidcConfig()['label']) ?>
        </a>
      <?php endif; ?>

      <div class="login-meta-row">
        <a href="forgot">Forgot password?</a>
        <a href="../login" style="color:var(--text-muted);">Public login →</a>
      </div>

      <div class="login-secure-note">
        <?= adminIcon('roles', 13) ?>
        <span>Protected by rate limiting and session verification.</span>
      </div>
    </form>
  </div>

<script>
document.querySelectorAll('[data-toggle-pw]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var inp = document.getElementById(btn.getAttribute('data-toggle-pw'));
    if (!inp) return;
    var show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
});
</script>
</body>
</html>
