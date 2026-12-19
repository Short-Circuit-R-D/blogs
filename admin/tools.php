<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('tools.view');

$tools = db()->query('SELECT * FROM tools ORDER BY sort_order ASC, id ASC')->fetchAll();
$liveCount = 0;
foreach ($tools as $row) if (!empty($row['is_published'])) $liveCount++;

$pageTitle = 'Tools';
$activeNav = 'tools';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">The tools carousel on the public page — your own tools (LuxSCale, SChools, XR) and industry tools (Dialux, Relux, …).</p>

<div class="toolbar">
  <div class="filter-tabs" aria-label="Tools summary">
    <span class="filter-tab is-active">All <span class="filter-count"><?= count($tools) ?></span></span>
    <span class="filter-tab">Live <span class="filter-count"><?= $liveCount ?></span></span>
    <span class="filter-tab">Hidden <span class="filter-count"><?= max(0, count($tools) - $liveCount) ?></span></span>
  </div>
  <div class="toolbar-actions">
    <a href="tool/new" class="btn-primary"><?= adminIcon('plus', 15) ?> New Tool</a>
  </div>
</div>

<div class="table-card">
  <table class="admin-table">
    <thead><tr><th>Order</th><th>Tool</th><th>Type</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
      <?php foreach ($tools as $t):
          $thumb = !empty($t['image_url']) ? mediaSrc($t['image_url']) : '';
      ?>
      <tr>
        <td data-order="<?= (int)$t['sort_order'] ?>"><span class="order-chip"><?= (int)$t['sort_order'] ?></span></td>
        <td>
          <div class="article-cell" style="min-width:180px;">
            <?php if ($thumb !== ''): ?>
              <img src="<?= e($thumb) ?>" alt="" class="article-thumb" loading="lazy">
            <?php else: ?>
              <div class="article-thumb-fallback"><?= adminIcon('tools', 16) ?></div>
            <?php endif; ?>
            <div class="article-meta">
              <a href="tool/<?= (int)$t['id'] ?>" class="article-title"><?= e($t['name']) ?></a>
              <?php if (!empty($t['description'])): ?>
                <span class="row-user-sub"><?= e(function_exists('mb_strimwidth') ? mb_strimwidth((string)$t['description'], 0, 60, '…') : (string)$t['description']) ?></span>
              <?php endif; ?>
            </div>
          </div>
        </td>
        <td>
          <?= $t['is_external']
              ? '<span class="status-pill status-pill-plain">Industry tool</span>'
              : '<span class="status-pill status-pill-red">SC tool</span>' ?>
        </td>
        <td><?= $t['is_published'] ? '<span class="status-pill status-pill-ok">Live</span>' : '<span class="status-pill status-pill-off">Hidden</span>' ?></td>
        <td class="row-actions">
          <a href="tool/<?= (int)$t['id'] ?>" class="action-btn"><?= adminIcon('edit', 14) ?> Edit</a>
          <?php if (!empty($t['url'])): ?>
            <a href="<?= e($t['url']) ?>" target="_blank" rel="noopener" class="action-btn action-btn-icon" title="Visit tool URL" aria-label="Visit <?= e($t['name']) ?>"><?= adminIcon('external', 14) ?></a>
          <?php endif; ?>
          <form method="post" action="tool_delete.php" onsubmit="return confirm('Delete this tool?');">
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="action-btn action-btn-icon action-btn-danger" title="Delete tool" aria-label="Delete <?= e($t['name']) ?>"><?= adminIcon('trash', 14) ?></button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
