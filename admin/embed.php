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
$activeNav = 'embed';
include __DIR__ . '/partials_header.php';
$box = 'width:100%;font-family:monospace;font-size:12px;';
?>
<p class="page-sub">Let other sites show your published articles. <a href="settings.php">← Settings</a></p>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<?php if ($newSecret): ?>
<div class="alert-ok">New secret. Copy it now, it is not shown again:
  <input readonly value="<?= e($newSecret) ?>" style="<?= $box ?>" onclick="this.select()"></div>
<?php endif; ?>

<style>
.em{display:grid;gap:14px;max-width:860px}.em .settings-card{margin:0}
.em-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.em-row h3{margin:0;margin-right:auto}
.em-row input{flex:1;min-width:200px;height:36px;padding:0 10px;border:1px solid var(--border);border-radius:6px}
.em pre{margin:8px 0;padding:12px;background:#141414;color:#eee;border-radius:8px;overflow:auto;max-height:190px;font-size:12px;direction:ltr}
.em summary{cursor:pointer;margin:10px 0;font-weight:600}
</style>
<div class="em">
<section class="settings-card">
  <?php foreach ([['Embedded page', $embedUrl . '?key=…', $embedOn], ['JSON feed', $feedUrl, $feedOn]] as [$label, $url, $on]): ?>
  <p class="em-row"><strong><?= $label ?></strong> <code><?= e($url) ?></code> <span class="status-pill <?= $on ? 'status-pill-ok' : 'status-pill-off' ?>"><?= $on ? 'On' : 'Off' ?></span></p>
  <?php endforeach; ?>
</section>

<?php if ($canEdit): ?>
<form method="post" class="settings-card em-row">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="add">
  <input name="domain" placeholder="example.com or *.example.com" aria-label="Domain to allow" required>
  <button class="btn-primary" type="submit">Allow domain</button>
</form>
<?php endif; ?>

<?php if (!$clients): ?><div class="empty-state"><strong>No domains yet</strong><span>Allow a domain to get its embed code.</span></div><?php endif; ?>

<?php foreach ($clients as $c):
  $code = embedSnippet($embedUrl . '?key=' . $c['client_key'], $origin);
  $curl = "curl -H \"Authorization: Bearer YOUR_SECRET\" {$feedUrl}\ncurl -H \"Authorization: Bearer YOUR_SECRET\" \"{$feedUrl}?slug=ARTICLE_SLUG\""; ?>
<section class="settings-card">
  <div class="em-row">
    <h3><?= e($c['domain']) ?></h3>
    <span class="status-pill <?= $c['is_active'] ? 'status-pill-ok' : 'status-pill-off' ?>"><?= $c['is_active'] ? 'Active' : 'Disabled' ?></span>
    <?php if ($canEdit): ?>
    <form method="post" class="em-row">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
      <button class="action-btn" name="action" value="secret" onclick="return confirm('The old secret stops working. Continue?')">New secret</button>
      <button class="action-btn" name="action" value="toggle"><?= $c['is_active'] ? 'Disable' : 'Enable' ?></button>
      <button class="action-btn action-btn-danger" name="action" value="delete" onclick="return confirm('Delete this domain?')">Delete</button>
    </form>
    <?php endif; ?>
  </div>
  <?php foreach (['iframe code' => $code, 'JSON request (server side)' => $curl] as $label => $text): ?>
  <details<?= $label === 'iframe code' ? ' open' : '' ?>><summary><?= $label ?></summary>
    <pre><?= e($text) ?></pre>
    <button type="button" class="action-btn" data-copy="<?= e($text) ?>">Copy</button>
  </details>
  <?php endforeach; ?>
</section>
<?php endforeach; ?>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
