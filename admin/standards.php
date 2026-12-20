<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('standards.view');

$standards = db()->query('SELECT * FROM standards ORDER BY sort_order ASC, id ASC')->fetchAll();
$liveCount = 0;
foreach ($standards as $row) if (!empty($row['is_published'])) $liveCount++;

$pageTitle = 'Standards';
$activeNav = 'standards';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Lighting codes and standards referenced on the public site (e.g. EN 12464-1), each linking to its official document.</p>

<div class="toolbar">
  <div class="filter-tabs" aria-label="Standards summary">
    <span class="filter-tab is-active">All <span class="filter-count"><?= count($standards) ?></span></span>
    <span class="filter-tab">Live <span class="filter-count"><?= $liveCount ?></span></span>
    <span class="filter-tab">Hidden <span class="filter-count"><?= max(0, count($standards) - $liveCount) ?></span></span>
  </div>
  <div class="toolbar-actions">
    <a href="standard/new" class="btn-primary"><?= adminIcon('plus', 15) ?> New Standard</a>
  </div>
</div>

<div class="table-card">
  <table class="admin-table">
    <thead><tr><th>Order</th><th>Code</th><th>Name</th><th>Region</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
      <?php foreach ($standards as $s): ?>
      <tr>
        <td data-order="<?= (int)$s['sort_order'] ?>"><span class="order-chip"><?= (int)$s['sort_order'] ?></span></td>
        <td><code class="cell-code"><?= e($s['code']) ?></code></td>
        <td><strong><?= e($s['name']) ?></strong></td>
        <td><?= !empty($s['region']) ? '<span class="pill">' . e($s['region']) . '</span>' : '<span class="cell-muted">—</span>' ?></td>
        <td><?= $s['is_published'] ? '<span class="status-pill status-pill-ok">Live</span>' : '<span class="status-pill status-pill-off">Hidden</span>' ?></td>
        <td class="row-actions">
          <a href="standard/<?= (int)$s['id'] ?>" class="action-btn"><?= adminIcon('edit', 14) ?> Edit</a>
          <?php if (!empty($s['official_url'])): ?>
            <a href="<?= e($s['official_url']) ?>" target="_blank" rel="noopener" class="action-btn action-btn-icon" title="Open official document" aria-label="Open official document"><?= adminIcon('external', 14) ?></a>
          <?php endif; ?>
          <form method="post" action="standard_delete.php" onsubmit="return confirm('Delete this standard?');">
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="action-btn action-btn-icon action-btn-danger" title="Delete standard" aria-label="Delete <?= e($s['code']) ?>"><?= adminIcon('trash', 14) ?></button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
