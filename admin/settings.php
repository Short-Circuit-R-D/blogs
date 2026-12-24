<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/rbac_admin.php';
requireLogin();
requireCan('settings.view');

$me = (int)currentUserId();
$canEdit = can('settings.update');
$errors = [];
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    requireCan('settings.update');
    $saved = 0;
    $keys = array_keys(settingDefaults());
    usort($keys, function ($a, $b) {
        $order = ['tags.max_per_article' => 0, 'tags.min_per_article' => 1];
        return ($order[$a] ?? 5) <=> ($order[$b] ?? 5);
    });
    foreach ($keys as $key) {
        $type = settingDefaults()[$key][1];
        $field = str_replace('.', '__', $key);
        if ($type === 'bool') {
            $new = isset($_POST[$field]);
        } else {
            if (!isset($_POST[$field])) continue;
            $new = trim((string)$_POST[$field]);
        }
        $cur = setting($key);
        if ($cur === $new || (string)$cur === (string)$new) continue;
        $r = settingSet($key, $new, $me);
        if ($r['ok']) $saved++; else $errors[] = $key . ': ' . $r['error'];
    }
    if ($saved) { rbacAudit($me, null, null, 'settings_changed', null, $saved . ' setting(s)'); }
    $notice = $saved ? $saved . ' setting(s) saved.' : ($errors ? null : 'Nothing changed.');
}

$rows = [];
try { $rows = db()->query('SELECT * FROM site_settings ORDER BY group_name, setting_key')->fetchAll(); } catch (Throwable $e) {}
$byKey = [];
foreach ($rows as $r) $byKey[$r['setting_key']] = $r;
$groups = [];
foreach (settingDefaults() as $key => [$def, $type]) {
    $meta = $byKey[$key] ?? ['label' => $key, 'description' => '', 'group_name' => 'general'];
    $groups[$meta['group_name']][] = [$key, $type, $meta];
}
$titles = ['homepage' => 'Homepage Sections', 'tags' => 'Tags', 'categories' => 'Categories', 'community' => 'Community', 'review' => 'Review', 'api' => 'API', 'general' => 'General'];
$icons  = ['homepage' => 'globe', 'tags' => 'tags', 'categories' => 'categories', 'community' => 'topics', 'review' => 'submissions', 'api' => 'key', 'general' => 'settings'];

$pageTitle = 'Settings';
$activeNav = 'settings';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Site-wide rules and feature switches. Changes take effect immediately.<?= $canEdit ? '' : ' You have read-only access.' ?></p>
<p><a href="embed.php"><strong>Embed &amp; Feed: links and allowed domains →</strong></a></p>
<?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>

<form method="post">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
  <div class="settings-grid">
  <?php foreach ($groups as $g => $items): ?>
    <section class="settings-card">
      <div class="settings-card-head">
        <?= adminIcon($icons[$g] ?? 'settings', 17) ?>
        <h3><?= e($titles[$g] ?? ucfirst($g)) ?></h3>
      </div>
      <?php foreach ($items as [$key, $type, $meta]):
          $field = str_replace('.', '__', $key); $val = setting($key);
      ?>
        <div class="setting-item">
        <?php if ($type === 'bool'): ?>
          <label class="switch-row">
            <span class="switch-row-text">
              <strong><?= e($meta['label']) ?></strong>
              <?php if (!empty($meta['description'])): ?><span class="hint"><?= e($meta['description']) ?></span><?php endif; ?>
            </span>
            <span class="switch-control">
              <input type="checkbox" name="<?= e($field) ?>" <?= $val ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?>>
              <span class="switch-slider"></span>
            </span>
          </label>
        <?php elseif ($key === 'tags.mode'): ?>
          <label class="setting-item-label"><?= e($meta['label']) ?>
            <select name="<?= e($field) ?>" <?= $canEdit ? '' : 'disabled' ?>>
              <option value="free" <?= $val === 'free' ? 'selected' : '' ?>>Free — authors can type new tags</option>
              <option value="controlled" <?= $val === 'controlled' ? 'selected' : '' ?>>Controlled — authors pick from the Tags list</option>
            </select>
          </label>
          <?php if (!empty($meta['description'])): ?><div class="hint"><?= e($meta['description']) ?></div><?php endif; ?>
        <?php else: ?>
          <label class="setting-item-label"><?= e($meta['label']) ?>
            <input type="<?= $type === 'int' ? 'number' : 'text' ?>" name="<?= e($field) ?>" value="<?= e((string)$val) ?>" style="max-width:160px;" <?= $canEdit ? '' : 'disabled' ?>>
          </label>
          <?php if (!empty($meta['description'])): ?><div class="hint"><?= e($meta['description']) ?></div><?php endif; ?>
        <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
  </div>
  <?php if ($canEdit): ?>
  <div class="settings-save-bar">
    <button class="btn-primary" type="submit"><?= adminIcon('save', 14) ?> Save settings</button>
  </div>
  <?php endif; ?>
</form>
<?php include __DIR__ . '/partials_footer.php'; ?>
