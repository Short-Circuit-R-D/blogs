<?php
require_once __DIR__ . '/../includes/auth_user.php';

$me = currentUserFull();
$error = null;
$success = null;
$name = $me['name'] ?? '';
$email = $me['email'] ?? '';
$company = $me['company'] ?? '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();

    $honeypot = trim((string)($_POST['website'] ?? ''));
    $name = substr(trim((string)($_POST['name'] ?? '')), 0, 120);
    $email = substr(trim((string)($_POST['email'] ?? '')), 0, 190);
    $company = substr(trim((string)($_POST['company'] ?? '')), 0, 160);
    $message = trim((string)($_POST['message'] ?? ''));
    if (function_exists('mb_substr')) {
        $message = mb_substr($message, 0, 5000);
    } else {
        $message = substr($message, 0, 5000);
    }

    $lastSent = (int)($_SESSION['contact_sent_at'] ?? 0);
    if ($honeypot !== '') {
        $success = 'Thanks — your message has been sent.';
        $name = $email = $company = $message = '';
    } elseif ($name === '') {
        $error = 'Please enter your name.';
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($message === '') {
        $error = 'Please write a message.';
    } elseif ($lastSent && (time() - $lastSent) < 30) {
        $error = 'Please wait a moment before sending another message.';
    } else {
        $stmt = db()->prepare(
            'INSERT INTO contact_messages (name, email, company, message, ip, user_agent)
             VALUES (?,?,?,?,?,?)'
        );
        $stmt->execute([
            $name,
            $email,
            $company !== '' ? $company : null,
            $message,
            substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: null,
            substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
        ]);
        $id = (int)db()->lastInsertId();
        $row = [
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'company' => $company !== '' ? $company : null,
            'message' => $message,
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $sent = notifyContactAdmins($row);
        if ($sent > 0) {
            db()->prepare('UPDATE contact_messages SET emailed_at = NOW() WHERE id = ?')->execute([$id]);
        }
        $_SESSION['contact_sent_at'] = time();
        $success = 'Thanks — your message has been sent. We will get back to you by email.';
        $name = $email = $company = $message = '';
        if ($me) {
            $name = $me['name'] ?? '';
            $email = $me['email'] ?? '';
            $company = $me['company'] ?? '';
        }
    }
}

$pageTitle = 'Contact Short Circuit Company';
$pageDescription = 'Contact Short Circuit Company about lighting standards, technical data, or the lighting blog.';
$pageCanonical = publicSiteUrl('contact');
include __DIR__ . '/partials_header.php';
?>
<div class="wrap section" style="border-top:none;">
  <div class="contact-layout">
    <aside class="contact-info-panel">
      <div>
        <p class="eyebrow">Short Circuit Company</p>
        <h1>Get In <span>Touch</span></h1>
        <p class="contact-info-lead">Questions about lighting standards, technical guides, partnerships, or working with our engineering team? Send us a message and we will reply directly by email.</p>
      </div>

      <div class="contact-feature-card">
        <span class="contact-feature-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
        </span>
        <div>
          <strong>Direct email follow-up</strong>
          <span>Every submission is logged safely and sent to our active team right away.</span>
        </div>
      </div>

      <div class="contact-feature-card">
        <span class="contact-feature-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
        </span>
        <div>
          <strong>Technical &amp; standards inquiries</strong>
          <span>Ask about EN 12464-1, ISO 8995-1, WELL v2, CRI, UGR, or any calculation guide.</span>
        </div>
      </div>

      <div class="contact-feature-card">
        <span class="contact-feature-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </span>
        <div>
          <strong>Community &amp; editorial feedback</strong>
          <span>Suggest a topic, report a correction, or reach out about publishing an article.</span>
        </div>
      </div>

      <div class="contact-quick-links">
        <a href="articles">Browse Articles →</a>
        <?php if (communityTopicsEnabled()): ?><a href="topics">Community Topics →</a><?php endif; ?>
        <a href="subscribe">Subscribe →</a>
      </div>
    </aside>

    <div class="contact-form-card">
      <div class="auth-card">
        <p class="eyebrow">Send a message</p>
        <h2 class="section-title" style="margin-bottom:4px;">Contact Form</h2>
        <p class="section-sub" style="margin-bottom:16px;">Fields marked required help us route your message accurately.</p>

        <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><?= e($success) ?></div><?php endif; ?>

        <form method="post" novalidate>
          <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
          <p class="hp-field" aria-hidden="true">
            <label>Website
              <input type="text" name="website" tabindex="-1" autocomplete="off">
            </label>
          </p>

          <div class="contact-form-grid">
            <label>Name <span class="hint">(required)</span>
              <input type="text" name="name" value="<?= e($name) ?>" maxlength="120" placeholder="Your full name" required autofocus>
            </label>
            <label>Email <span class="hint">(required)</span>
              <input type="email" name="email" value="<?= e($email) ?>" maxlength="190" placeholder="you@company.com" required>
            </label>
          </div>

          <label>Company <span class="hint">(optional)</span>
            <input type="text" name="company" value="<?= e($company) ?>" maxlength="160" placeholder="Organization or studio">
          </label>

          <label>
            <span class="char-counter-row">
              <span>Message <span class="hint">(required)</span></span>
              <span class="char-counter" id="contactMsgCount">0 / 5,000</span>
            </span>
            <textarea name="message" rows="6" maxlength="5000" placeholder="Tell us how we can help…" data-char-counter="contactMsgCount" required><?= e($message) ?></textarea>
          </label>

          <button type="submit" class="auth-submit auth-submit-lg">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
            Send Message
          </button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
