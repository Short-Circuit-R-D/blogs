<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
requireCan('tags.view');

$me = (int)currentUserId();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$tag = $id ? tagGet($id) : null;
if (!$tag) redirect('tags.php');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = (string)($_POST['action'] ?? 'save');
    if ($action === 'delete') {
        $r = tagDelete($me, $id);
        if ($r['ok']) { $_SESSION['admin_flash'] = 'Tag deleted (' . (int)$r['articles'] . ' article(s) lost it).'; redirect('tags.php'); }
        $errors[] = $r['error'];
    } else {
        $r = tagUpdate($me, $id, (string)($_POST['name'] ?? ''), (string)($_POST['keywords'] ?? ''), isset($_POST['is_active']));
        if ($r['ok']) { $_SESSION['admin_flash'] = 'Tag saved.'; redirect('tags.php'); }
        $errors[] = $r['error'];
    }
    $tag = tagGet($id) ?: $tag;
}
$uses = (int)db()->query('SELECT COUNT(*) FROM article_tags WHERE tag_id = ' . (int)$id)->fetchColumn();

$pageTitle = 'Edit tag';
$activeNav = 'tags';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub"><a href="tags.php">← Tags</a> · used by <?= (int)$uses ?> article(s). Renaming updates every article that uses it.</p>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<form method="post" class="admin-form" style="max-width:760px;">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="save">
  <label>Name <input type="text" name="name" maxlength="40" value="<?= e($tag['name']) ?>" required <?= can('tags.update') ? '' : 'disabled' ?>></label>
  <label>Synonyms <span class="hint">(comma-separated; used for automatic suggestions)</span> <input type="text" name="keywords" maxlength="500" value="<?= e($tag['keywords'] ?? '') ?>" <?= can('tags.update') ? '' : 'disabled' ?>></label>
  <label class="checkbox-label"><input type="checkbox" name="is_active" <?= $tag['is_active'] ? 'checked' : '' ?> <?= can('tags.update') ? '' : 'disabled' ?>> Active (switched-off tags cannot be newly assigned)</label>
  <div class="form-actions"><?php if (can('tags.update')): ?><button class="btn-primary" type="submit">Save</button><?php endif; ?><a class="btn-secondary" href="tags.php">Cancel</a></div>
</form>
<?php if (can('tags.delete')): ?>
<form method="post" style="margin-top:22px;" onsubmit="return confirm('Delete this tag? It will be removed from <?= (int)$uses ?> article(s).');">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$id ?>"><input type="hidden" name="action" value="delete">
  <button type="submit" class="link-danger">Delete this tag</button> <span class="hint">To keep the articles tagged, use Merge on the Tags page instead.</span>
</form>
<?php endif; ?>
<?php include __DIR__ . '/partials_footer.php'; ?>
