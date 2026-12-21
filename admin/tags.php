<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
requireCan('tags.view');

$me = (int)currentUserId();
$error = null;
$notice = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        $r = tagCreate($me, (string)($_POST['name'] ?? ''), (string)($_POST['keywords'] ?? ''));
        if ($r['ok']) $notice = 'Tag created.'; else $error = $r['error'];
    } elseif ($action === 'merge') {
        $r = tagMerge($me, array_map('intval', (array)($_POST['from'] ?? [])), (int)($_POST['into'] ?? 0));
        if ($r['ok']) $notice = 'Merged. ' . (int)$r['moved_articles'] . ' article(s) now use the target tag.'; else $error = $r['error'];
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$tags = tagsList($search);
$mode = setting('tags.mode', 'free');
$pageTitle = 'Tags';
$activeNav = 'tags';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Tags describe an article in finer detail than its category. Mode: <strong><?= $mode === 'free' ? 'free (authors can type new tags)' : 'controlled (pick from list)' ?></strong>,
  <?= settingInt('tags.min_per_article') ?>–<?= settingInt('tags.max_per_article') ?> per article<?= can('settings.view') ? ' — change in <a href="settings.php" style="color:var(--sc-red);">Settings</a>' : '' ?>.</p>

<?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<?php if (can('tags.create')): ?>
<div class="panel-card">
  <div class="panel-card-head">
    <h2 class="panel-card-title"><?= adminIcon('plus', 15) ?> Add Tag</h2>
  </div>
  <form method="post" class="inline-form-grid">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="create">
    <label>Tag name <input type="text" name="name" maxlength="40" required placeholder="e.g. CRI"></label>
    <label>Synonyms <span class="hint" style="font-weight:400;">(comma-separated, used for suggestions)</span> <input type="text" name="keywords" maxlength="500" placeholder="e.g. cri, ra, colour rendering index"></label>
    <button type="submit" class="btn-primary" style="height:39px;"><?= adminIcon('plus', 14) ?> Add</button>
  </form>
</div>
<?php endif; ?>

<div class="toolbar">
  <form method="get" class="search-bar-form">
    <div class="search-bar-wrap">
      <?= adminIcon('search', 15) ?>
      <input type="text" name="q" value="<?= e($search) ?>" placeholder="Search tags…">
    </div>
    <button class="btn-secondary" type="submit">Search</button>
    <?php if ($search !== ''): ?><a href="tags" class="btn-secondary"><?= adminIcon('x', 14) ?> Clear</a><?php endif; ?>
  </form>
</div>

<form method="post">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="merge">
  <div class="table-card">
    <table class="admin-table">
      <thead><tr><?php if (can('tags.merge')): ?><th style="width:36px;"></th><?php endif; ?><th>Tag</th><th>Synonyms</th><th>Articles</th><th>Followers</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($tags as $t): ?>
        <tr>
          <?php if (can('tags.merge')): ?><td><input type="checkbox" name="from[]" value="<?= (int)$t['id'] ?>" aria-label="Select <?= e($t['name']) ?> to merge"></td><?php endif; ?>
          <td>
            <strong><?= e($t['name']) ?></strong>
            <div><code class="cell-code"><?= e($t['slug']) ?></code></div>
          </td>
          <td class="cell-muted" style="max-width:280px;"><?= e($t['keywords'] ?: '—') ?></td>
          <td><span class="views-cell"><?= adminIcon('articles', 13) ?> <?= (int)$t['article_count'] ?></span></td>
          <td><span class="views-cell"><?= adminIcon('users', 13) ?> <?= (int)$t['follower_count'] ?></span></td>
          <td><?= adminStatusToggle('tags', (int)$t['id'], (bool)$t['is_active'], 'Active', 'Off') ?></td>
          <td class="row-actions">
            <?php if (can('tags.update') || can('tags.delete')): ?>
              <a href="tag_edit.php?id=<?= (int)$t['id'] ?>" class="action-btn"><?= adminIcon('edit', 14) ?> Edit</a>
            <?php endif; ?>
            <?php if (can('tags.delete')): ?>
              <button type="submit" form="sc-toggle-form" name="key" value="tags:<?= (int)$t['id'] ?>:delete" class="action-btn action-btn-icon action-btn-danger" title="Delete tag"
                onclick="return confirm('Delete this tag? It is removed from <?= (int)$t['article_count'] ?> article(s).')"><?= adminIcon('trash', 14) ?></button>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$tags): ?><tr><td colspan="7" class="empty-row">No tags found.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if (can('tags.merge') && $tags): ?>
  <div class="merge-bar">
    <?= adminIcon('merge', 16) ?>
    <span>Merge selected tags into</span>
    <select name="into"><?php foreach ($tags as $t): ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?></select>
    <button type="submit" class="btn-secondary" onclick="return confirm('Merge the selected tags into the chosen tag? The selected tags will disappear.');">Merge tags</button>
  </div>
  <?php endif; ?>
</form>
<?php include __DIR__ . '/partials_footer.php'; ?>
