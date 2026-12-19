<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
requireCan('categories.view');

$me = (int)currentUserId();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$cat = $id ? categoryGet($id) : null;
if (!$cat) redirect('categories.php');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = (string)($_POST['action'] ?? 'save');
    if ($action === 'delete') {
        $mode = (string)($_POST['mode'] ?? '');
        $r = categoryDelete($me, $id, $mode, (int)($_POST['target'] ?? 0) ?: null);
        if ($r['ok']) { $_SESSION['admin_flash'] = 'Category deleted' . ($mode === 'move' ? ' and its items were moved.' : ($mode === 'remove' ? ' and removed from its items.' : '.')); redirect('categories.php'); }
        $errors[] = $r['error'];
    } else {
        $r = categoryUpdate($me, $id, (string)($_POST['name'] ?? ''), (string)($_POST['description'] ?? ''), (int)($_POST['sort_order'] ?? 0), isset($_POST['is_active']));
        if ($r['ok']) { $_SESSION['admin_flash'] = 'Category saved.'; redirect('categories.php'); }
        $errors[] = $r['error'];
    }
    $cat = categoryGet($id) ?: $cat;
}
$articles = (int)db()->query('SELECT COUNT(*) FROM article_categories WHERE category_id = ' . (int)$id)->fetchColumn();
$topics   = (int)db()->query('SELECT COUNT(*) FROM topic_categories WHERE category_id = ' . (int)$id)->fetchColumn();
$inUse = $articles + $topics > 0;
$others = array_values(array_filter(categoriesList(), fn($c) => (int)$c['id'] !== $id));

$pageTitle = 'Edit category';
$activeNav = 'categories';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub"><a href="categories.php">← Categories</a> · used by <?= (int)$articles ?> article(s) and <?= (int)$topics ?> topic(s).</p>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>

<form method="post" class="admin-form" style="max-width:760px;">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="save">
  <div class="form-grid-2">
    <label>Name <input type="text" name="name" maxlength="60" value="<?= e($cat['name']) ?>" required <?= can('categories.update') ? '' : 'disabled' ?>></label>
    <label>Order <input type="number" name="sort_order" value="<?= (int)$cat['sort_order'] ?>" <?= can('categories.update') ? '' : 'disabled' ?>></label>
  </div>
  <label>Description <input type="text" name="description" maxlength="300" value="<?= e($cat['description'] ?? '') ?>" <?= can('categories.update') ? '' : 'disabled' ?>></label>
  <label class="checkbox-label"><input type="checkbox" name="is_active" <?= $cat['is_active'] ? 'checked' : '' ?> <?= can('categories.update') ? '' : 'disabled' ?>> Active (switched-off categories cannot be newly assigned)</label>
  <div class="form-actions"><?php if (can('categories.update')): ?><button class="btn-primary" type="submit">Save</button><?php endif; ?><a class="btn-secondary" href="categories.php">Cancel</a></div>
</form>

<?php if (can('categories.delete')): ?>
<h3 style="margin:28px 0 8px;">Delete this category</h3>
<form method="post" class="admin-form" style="max-width:760px;" onsubmit="return confirm('Delete this category? This cannot be undone.');">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="delete">
  <?php if ($inUse): ?>
    <p>It is used by <strong><?= (int)$articles ?> article(s)</strong> and <strong><?= (int)$topics ?> topic(s)</strong>. What should happen to them?</p>
    <label class="checkbox-label"><input type="radio" name="mode" value="move" required> Move them to
      <select name="target"><?php foreach ($others as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e($o['name']) ?></option><?php endforeach; ?></select></label>
    <label class="checkbox-label"><input type="radio" name="mode" value="remove" required> Remove this category from them (they become uncategorized and show up in the “needs a category” list)</label>
    <p class="hint">Or just rename it above, which keeps everything as it is.</p>
  <?php else: ?>
    <p>Nothing uses this category, so it can be deleted directly.</p>
  <?php endif; ?>
  <div class="form-actions"><button type="submit" class="link-danger">Delete category</button></div>
</form>
<?php endif; ?>
<?php include __DIR__ . '/partials_footer.php'; ?>
