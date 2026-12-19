<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/sc_auth.php';
require_once __DIR__ . '/../includes/oidc.php';

if (currentUser()) redirect('account.php');

$error = null;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $auth = scEmployeeAuthenticate($email, $password);
    if (!$auth['ok']) {
        $error = $auth['error'] ?? 'Those Short Circuit credentials were not accepted.';
    } else {
        $user = upsertScEmployeeUser($auth['email'], $auth['name']);
        startUserSession($user);
        $redirectTo = $_SESSION['post_login_redirect'] ?? 'account.php';
        unset($_SESSION['post_login_redirect']);
        redirect($redirectTo);
    }
}

$pageTitle = 'SC Staff Login';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/partials_header.php';
?>
<div class="wrap section" style="border-top:none;">
  <div class="auth-split-shell">
    <section class="auth-brand-panel">
      <div>
        <p class="eyebrow">Short Circuit Staff</p>
        <h1>Company <span>Login</span></h1>
        <p class="auth-brand-desc">Dedicated sign-in for Short Circuit Company employees using your official work credentials.</p>
        <ul class="auth-perks">
          <li>
            <span class="auth-perk-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            </span>
            <span>Uses your Short Circuit employee identity and automatically applies your staff permissions.</span>
          </li>
          <li>
            <span class="auth-perk-icon">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            </span>
            <span>Unlocks internal publishing, topic moderation, and article workflows assigned to your role.</span>
          </li>
        </ul>
      </div>
      <div class="auth-brand-foot">Not on the SC team? <a href="login">Use public log in →</a></div>
    </section>

    <div class="auth-form-panel">
      <div class="auth-mode-switch" role="tablist" aria-label="Sign in type">
        <a href="login" role="tab" aria-selected="false">Public Account</a>
        <a href="sc-login" class="is-active" role="tab" aria-selected="true">SC Company</a>
      </div>

      <div class="auth-card">
        <p class="eyebrow">Employees Only</p>
        <h2 class="section-title">Company Sign In</h2>
        <p class="section-sub" style="margin-bottom:14px;">Sign in with your Short Circuit work email and password.</p>
        <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!scLoginApiConfigured()): ?>
          <div class="alert">Staff login is not connected yet. Set <code>SC_LOGIN_API_URL</code> in config.php when the company API is ready.</div>
        <?php endif; ?>

        <form method="post" novalidate>
          <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
          <label>Work email
            <span class="input-icon-wrap">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
              <input type="email" name="email" value="<?= e($email) ?>" placeholder="name@shortcircuit.company" required autofocus autocomplete="username">
            </span>
          </label>
          <label>Password
            <span class="input-icon-wrap">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              <input type="password" id="scLoginPw" name="password" placeholder="••••••••" required autocomplete="current-password">
              <button type="button" class="pw-eye-btn" data-pw-toggle="scLoginPw" aria-label="Show password" title="Show or hide password">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </span>
          </label>
          <button type="submit" class="auth-submit auth-submit-lg"<?= scLoginApiConfigured() ? '' : ' disabled' ?>>Sign in as SC Employee →</button>
        </form>

        <?php if (oidcEnabled()): ?>
          <div class="auth-divider">or</div>
          <a class="auth-submit auth-submit-lg auth-sso-btn" href="oidc_login">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <?= e(oidcConfig()['label']) ?>
          </a>
        <?php endif; ?>

        <div class="auth-links-footer">
          <span>Not on the SC team? <a href="login">Public log in</a> · <a href="subscribe?mode=signup">Create an account</a></span>
        </div>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
