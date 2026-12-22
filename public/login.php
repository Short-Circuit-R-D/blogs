<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/oidc.php';

if (currentUser()) redirect('account.php');

$error = null;
if (!empty($_SESSION['oidc_error'])) {          // message from a failed Short Circuit account sign-in (shown once)
    $error = (string)$_SESSION['oidc_error'];
    unset($_SESSION['oidc_error']);
}
$staffHint = false;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && localAccountsEnabled()) {
    userCsrfCheck();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $lockKey = strtolower(substr($email, 0, 190));
    $locked = adminThrottleBlocked('login-user', $lockKey, 8, 900) || adminThrottleBlocked('login-ip', $ip, 40, 900);

    $stmt = db()->prepare('SELECT id, name, email, password_hash, is_active, role FROM users WHERE email = ? OR username = ? ORDER BY (email = ?) DESC LIMIT 1');
    $stmt->execute([$email, $email, $email]);
    $user = $stmt->fetch();

    if ($locked) {
        $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } elseif ($user && ($user['role'] ?? '') === 'employee') {
        $error = 'SC employees sign in with the Short Circuit account button.';
        $staffHint = true;
    } elseif ($user && empty($user['password_hash'])) {
        $error = 'This account has no local password. Use the Short Circuit account button.';
    } elseif ($user && password_verify($password, $user['password_hash']) && !$user['is_active']) {
        $error = 'This account has been deactivated. Contact a Short Circuit admin.';
    } elseif ($user && password_verify($password, $user['password_hash'])) {
        adminThrottleClear('login-user', $lockKey);
        startUserSession($user);
        $redirectTo = $_SESSION['post_login_redirect'] ?? 'index.php';
        unset($_SESSION['post_login_redirect']);
        redirect($redirectTo);
    } else {
        adminThrottleHit('login-user', $lockKey, 8, 900);
        adminThrottleHit('login-ip', $ip, 40, 900);
        $error = 'Incorrect username or password.';
    }
}

$pageTitle = 'Log In';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/partials_header.php';
?>
<div class="wrap section" style="border-top:none;">
  <div class="auth-split-shell">
    <section class="auth-brand-panel">
      <div>
        <p class="eyebrow">Short Circuit Company</p>
        <h1>Welcome <span>Back</span></h1>
        <p class="auth-brand-desc">Sign in to follow lighting standards topics, manage email updates, and join technical discussions.</p>
        <ul class="auth-perks">
          <li>
            <span class="auth-perk-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
            </span>
            <span>Follow the topics you care about and get notified only when matching guides go live.</span>
          </li>
          <li>
            <span class="auth-perk-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            </span>
            <span>Comment on technical guides, post community topics, and submit articles if enabled for your role.</span>
          </li>
          <li>
            <span class="auth-perk-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            </span>
            <span>Manage your profile, contact info, and newsletter preferences in one place.</span>
          </li>
        </ul>
      </div>
      <div class="auth-brand-foot">New here? <a href="<?= e(accountsUrl()) ?>">Create a Short Circuit account →</a></div>
    </section>

    <div class="auth-form-panel">

      <div class="auth-card">
        <p class="eyebrow">Reader &amp; Community</p>
        <h2 class="section-title">Log In</h2>
        <?php if ($error): ?>
          <div class="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <?php if (localAccountsEnabled()): ?>
        <form method="post" novalidate>
          <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
          <label>Username or email
            <span class="input-icon-wrap">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
              <input type="text" name="email" value="<?= e($email) ?>" placeholder="Username or email" autocomplete="username" required autofocus>
            </span>
          </label>
          <label>Password
            <span class="input-icon-wrap">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              <input type="password" id="publicLoginPw" name="password" placeholder="••••••••" autocomplete="current-password" required>
              <button type="button" class="pw-eye-btn" data-pw-toggle="publicLoginPw" aria-label="Show password" title="Show or hide password">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </span>
          </label>
          <button type="submit" class="auth-submit auth-submit-lg">Log In →</button>
          <p style="margin:8px 0 0;"><a href="forgot">Forgot password?</a></p>
        </form>
        <?php endif; ?>

        <?php if (oidcEnabled()): ?>
          <?php if (localAccountsEnabled()): ?><div class="auth-divider">or</div><?php endif; ?>
          <a class="auth-submit auth-submit-lg auth-sso-btn" href="oidc_login<?= !empty($_GET['next']) && oidcSafeNext($_GET['next']) !== '' ? '?next=' . rawurlencode(oidcSafeNext($_GET['next'])) : '' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <?= e(oidcConfig()['label']) ?>
          </a>
        <?php endif; ?>

        <?php if (googleEnabled()): ?>
          <a class="auth-submit auth-submit-lg auth-sso-btn" style="margin-top:10px" href="google_login<?= !empty($_GET['next']) && oidcSafeNext($_GET['next']) !== '' ? '?next=' . rawurlencode(oidcSafeNext($_GET['next'])) : '' ?>">Sign in with Google</a>
        <?php endif; ?>

        <?php if (!oidcEnabled() && !googleEnabled() && !localAccountsEnabled()): ?>
          <div class="alert">Sign-in is not configured. Contact a Short Circuit admin.</div>
        <?php endif; ?>

        <div class="auth-links-footer">
          <span>No account yet? <a href="<?= e(accountsUrl()) ?>">Create account</a> · <a href="subscribe">Subscribe to the blog</a></span>
        </div>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
