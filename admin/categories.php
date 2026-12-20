<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
requireCan('categories.view');

$me = (int)currentUserId();
$error = null;
$notice = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create') {
    csrfCheck();
    $r = categoryCreate($me, (string)($_POST['name'] ?? ''), (string)($_POST['description'] ?? ''), (int)($_POST['sort_order'] ?? 0));
    if ($r['ok']) $notice = 'Category created.'; else $error = $r['error'];
}

$cats = categoriesList();
$missing = 0;
try { $missing = (int)db()->query('SELECT COUNT(*) FROM v_articles_missing_categories')->fetchColumn(); } catch (Throwable $e) {}
$maxC = settingInt('categories.max_per_article', 1);

$pageTitle = 'Categories';
$activeNav = 'categories';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Reviewers assign each article to <?= $maxC === 1 ? 'one category' : 'up to ' . $maxC . ' categories' ?> before publishing<?= settingBool('categories.required_for_publish', true) ? ' (required)' : '' ?>.
  <?php if ($missing && can('articles.categorize')): ?><a href="article_taxonomy.php?show=needs_categories" style="color:var(--sc-red);font-weight:500;"><?= (int)$missing ?> article(s) have no category yet →</a><?php endif; ?></p>

<?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

<?php if (can('categories.create')): ?>
<div class="panel-card">
  <div class="panel-card-head">
    <h2 class="panel-card-title"><?= adminIcon('plus', 15) ?> Add Category</h2>
  </div>
  <form method="post" class="inline-form-grid">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="action" value="create">
    <label>Category name <input type="text" name="name" maxlength="60" required placeholder="e.g. Indoor Lighting"></label>
    <label>Description <span class="hint" style="font-weight:400;">(optional)</span> <input type="text" name="description" maxlength="300" placeholder="Short summary shown on the homepage"></label>
    <div style="display:flex;gap:8px;align-items:end;">
      <label style="width:82px;">Order <input type="number" name="sort_order" value="<?= count($cats) + 1 ?>"></label>
      <button class="btn-primary" type="submit" style="height:39px;"><?= adminIcon('plus', 14) ?> Add</button>
    </div>
  </form>
</div>
<?php endif; ?>

<div class="table-card">
  <table class="admin-table">
    <thead><tr><th>Order</th><th>Category</th><th>Description</th><th>Articles</th><th>Topics</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($cats as $c): ?>
      <tr>
        <td data-order="<?= (int)$c['sort_order'] ?>"><span class="order-chip"><?= (int)$c['sort_order'] ?></span></td>
        <td>
          <strong><?= e($c['name']) ?></strong>
          <div><code class="cell-code"><?= e($c['slug']) ?></code></div>
        </td>
        <td class="cell-muted" style="max-width:300px;"><?= e($c['description'] ?: '—') ?></td>
        <td><span class="views-cell"><?= adminIcon('articles', 13) ?> <?= (int)$c['article_count'] ?></span></td>
        <td><span class="views-cell"><?= adminIcon('topics', 13) ?> <?= (int)$c['topic_count'] ?></span></td>
        <td><?= $c['is_active'] ? '<span class="status-pill status-pill-ok">Active</span>' : '<span class="status-pill status-pill-off">Off</span>' ?></td>
        <td class="row-actions">
          <?php if (can('categories.update') || can('categories.delete')): ?>
            <a href="category_edit.php?id=<?= (int)$c['id'] ?>" class="action-btn"><?= adminIcon('edit', 14) ?> Edit</a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
