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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare('SELECT id, name, email, password_hash, is_active, role FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && ($user['role'] ?? '') === 'employee') {
        $error = 'SC employees sign in with company credentials.';
        $staffHint = true;
    } elseif ($user && empty($user['password_hash'])) {
        $error = 'This email is on the mailing list but has no account yet. Create an account to log in.';
    } elseif ($user && password_verify($password, $user['password_hash']) && !$user['is_active']) {
        $error = 'This account has been deactivated. Contact a Short Circuit admin.';
    } elseif ($user && password_verify($password, $user['password_hash'])) {
        startUserSession($user);
        $redirectTo = $_SESSION['post_login_redirect'] ?? 'index.php';
        unset($_SESSION['post_login_redirect']);
        redirect($redirectTo);
    } else {
        $error = 'Incorrect email or password.';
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
      <div class="auth-brand-foot">New here? <a href="subscribe?mode=signup">Create a free account →</a></div>
    </section>

    <div class="auth-form-panel">
      <div class="auth-mode-switch" role="tablist" aria-label="Sign in type">
        <a href="login" class="is-active" role="tab" aria-selected="true">Public Account</a>
        <a href="sc-login" role="tab" aria-selected="false">SC Company</a>
      </div>

      <div class="auth-card">
        <p class="eyebrow">Reader &amp; Community</p>
        <h2 class="section-title">Log In</h2>
        <?php if ($error): ?>
          <div class="alert"><?= e($error) ?><?php if (!empty($staffHint)): ?> <a href="sc-login" style="color:inherit;text-decoration:underline;font-weight:600;">Open staff login →</a><?php endif; ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
          <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
          <label>Email address
            <span class="input-icon-wrap">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
              <input type="email" name="email" value="<?= e($email) ?>" placeholder="you@company.com" autocomplete="email" required autofocus>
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
        </form>

        <?php if (oidcEnabled()): ?>
          <div class="auth-divider">or</div>
          <a class="auth-submit auth-submit-lg auth-sso-btn" href="oidc_login<?= !empty($_GET['next']) && oidcSafeNext($_GET['next']) !== '' ? '?next=' . rawurlencode(oidcSafeNext($_GET['next'])) : '' ?>">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <?= e(oidcConfig()['label']) ?>
          </a>
        <?php endif; ?>

        <div class="auth-links-footer">
          <span>No account yet? <a href="subscribe?mode=signup">Create one</a> · <a href="subscribe">Subscribe to the blog</a></span>
          <span>Short Circuit team? <a href="sc-login">Sign in with company credentials →</a></span>
        </div>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
