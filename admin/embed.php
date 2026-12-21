<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/embed.php';
requireLogin();
requireCan('settings.view');

$canEdit = can('settings.update');
$errors = [];
$newSecret = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    requireCan('settings.update');
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($action === 'add') {
            $domain = embedCleanDomain((string)($_POST['domain'] ?? ''));
            if (!$domain) {
                $errors[] = 'Enter a domain like example.com or *.example.com';
            } else {
                $newSecret = 'sk_' . bin2hex(random_bytes(32));
                db()->prepare('INSERT INTO embed_clients (domain, client_key, secret_hash) VALUES (?,?,?)')
                    ->execute([$domain, 'pk_' . bin2hex(random_bytes(12)), hash('sha256', $newSecret)]);
            }
        } elseif ($action === 'secret') {
            $newSecret = 'sk_' . bin2hex(random_bytes(32));
            db()->prepare('UPDATE embed_clients SET secret_hash = ? WHERE id = ?')->execute([hash('sha256', $newSecret), $id]);
        } elseif ($action === 'toggle') {
            db()->prepare('UPDATE embed_clients SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        } elseif ($action === 'delete') {
            db()->prepare('DELETE FROM embed_clients WHERE id = ?')->execute([$id]);
        }
        if (!$errors) rbacAudit((int)currentUserId(), null, null, 'settings_changed', null, 'embed client: ' . $action);
    } catch (Throwable $e) {
        error_log('[embed] ' . $e->getMessage());
        $newSecret = null;
        $errors[] = 'Could not save. Did you run php db/add_embed.php --apply?';
    }
}

$clients = [];
try { $clients = db()->query('SELECT * FROM embed_clients ORDER BY id DESC')->fetchAll(); }
catch (Throwable $e) { $errors[] = 'Table missing: run php db/add_embed.php --apply'; }

$embedOn = settingBool('api.embed_enabled');
$feedOn  = settingBool('api.feed_enabled');
$embedUrl = publicSiteUrl('embed');
$feedUrl  = publicSiteUrl('feed');
$origin = preg_replace('#^(https?://[^/]+).*$#', '$1', publicSiteUrl());

function embedSnippet(string $src, string $origin): string
{
    return '<iframe id="sc-blog" src="' . $src . '" style="width:100%;height:600px;border:0" title="Short Circuit articles"></iframe>' . "\n"
         . "<script>\nwindow.addEventListener('message', function (e) {\n"
         . "  var f = document.getElementById('sc-blog');\n"
         . "  if (e.origin !== '" . $origin . "' || e.source !== f.contentWindow) return;\n"
         . "  if (e.data && e.data.type === 'sc-embed-height') f.style.height = e.data.height + 'px';\n"
         . "});\n</script>";
}

$pageTitle = 'Embed & Feed';
$activeNav = 'settings';
include __DIR__ . '/partials_header.php';
$box = 'width:100%;font-family:monospace;font-size:12px;';
?>
<p class="page-sub">Let other sites show your published articles. <a href="settings.php">← Settings</a></p>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<?php if ($newSecret): ?>
<div class="alert-ok">New secret. Copy it now, it is not shown again:
  <input readonly value="<?= e($newSecret) ?>" style="<?= $box ?>" onclick="this.select()"></div>
<?php endif; ?>

<section class="settings-card">
  <p><strong>iframe</strong>: <code><?= e($embedUrl) ?>?key=…</code> (<?= $embedOn ? 'on' : 'off' ?>)</p>
  <p><strong>JSON</strong>: <code><?= e($feedUrl) ?></code> (<?= $feedOn ? 'on' : 'off' ?>)</p>
  <p class="hint">Switch them on in <a href="settings.php">Settings → API</a>.</p>
</section>

<?php if ($canEdit): ?>
<form method="post" class="settings-card">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
  <input type="hidden" name="action" value="add">
  <label class="setting-item-label">Allow a domain <input name="domain" placeholder="example.com" required></label>
  <button class="btn-primary" type="submit">Add</button>
</form>
<?php endif; ?>

<?php foreach ($clients as $c): $src = $embedUrl . '?key=' . $c['client_key']; ?>
<section class="settings-card">
  <h3><?= e($c['domain']) ?> <span class="hint"><?= $c['is_active'] ? 'active' : 'disabled' ?></span></h3>
  <label class="setting-item-label">iframe code
    <textarea readonly rows="9" style="<?= $box ?>" onclick="this.select()"><?= e(embedSnippet($src, $origin)) ?></textarea></label>
  <label class="setting-item-label">JSON (from their server, with this domain's secret)
    <textarea readonly rows="3" style="<?= $box ?>" onclick="this.select()"><?= e("curl -H \"Authorization: Bearer YOUR_SECRET\" {$feedUrl}\ncurl -H \"Authorization: Bearer YOUR_SECRET\" \"{$feedUrl}?slug=ARTICLE_SLUG\"") ?></textarea></label>
  <?php if ($canEdit): ?>
  <form method="post" style="display:flex;gap:8px;">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
    <button name="action" value="secret" onclick="return confirm('The old secret stops working. Continue?')">New secret</button>
    <button name="action" value="toggle"><?= $c['is_active'] ? 'Disable' : 'Enable' ?></button>
    <button name="action" value="delete" onclick="return confirm('Delete this domain?')">Delete</button>
  </form>
  <?php endif; ?>
</section>
<?php endforeach; ?>
<?php include __DIR__ . '/partials_footer.php'; ?>
