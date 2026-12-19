<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('contacts.view');

$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM contact_messages WHERE id = ?');
$stmt->execute([$id]);
$msg = $stmt->fetch();
if (!$msg) {
    redirect('contacts.php');
}

if (empty($msg['is_read'])) {
    db()->prepare('UPDATE contact_messages SET is_read = 1 WHERE id = ?')->execute([$id]);
    $msg['is_read'] = 1;
}

$pageTitle = 'Contact Message #' . $id;
$activeNav = 'contacts';
include __DIR__ . '/partials_header.php';
?>
<a href="contacts" class="back-link"><?= adminIcon('arrow-left', 15) ?> Back to Contact Messages</a>

<div class="contact-card">
  <dl class="contact-dl">
    <dt>Received</dt>
    <dd><?= e(date('j M Y, H:i', strtotime($msg['created_at']))) ?></dd>
    <dt>Name</dt>
    <dd><strong><?= e($msg['name']) ?></strong></dd>
    <dt>Email</dt>
    <dd><a href="mailto:<?= e($msg['email']) ?>" style="color:var(--sc-red);text-decoration:underline;"><?= e($msg['email']) ?></a></dd>
    <dt>Company</dt>
    <dd><?= e($msg['company'] ?: '—') ?></dd>
    <dt>Admin email</dt>
    <dd>
      <?= !empty($msg['emailed_at'])
          ? '<span class="status-pill status-pill-ok">Sent ' . e(date('j M Y, H:i', strtotime($msg['emailed_at']))) . '</span>'
          : '<span class="status-pill status-pill-off">Not sent</span>' ?>
    </dd>
  </dl>

  <div class="contact-body"><?= nl2br(e($msg['message'])) ?></div>

  <div class="contact-card-actions">
    <a class="btn-primary" href="mailto:<?= e($msg['email']) ?>?subject=<?= rawurlencode('Re: your message to Short Circuit Company') ?>">
      <?= adminIcon('send', 14) ?> Reply by email
    </a>
    <form method="post" action="contact_delete.php" onsubmit="return confirm('Delete this contact message?');">
      <input type="hidden" name="id" value="<?= (int)$msg['id'] ?>">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
      <button type="submit" class="action-btn action-btn-danger" style="height:36px;padding:0 14px;">
        <?= adminIcon('trash', 14) ?> Delete message
      </button>
    </form>
  </div>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
