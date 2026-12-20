<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('events.view');

$events = db()->query('
  SELECT e.*, COUNT(i.id) AS image_count
  FROM events e
  LEFT JOIN event_images i ON i.event_id = e.id
  GROUP BY e.id
  ORDER BY e.sort_order ASC, e.id ASC
')->fetchAll();

$liveCount = 0;
foreach ($events as $row) if (!empty($row['is_published'])) $liveCount++;

$pageTitle = 'Events';
$activeNav = 'events';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Booth galleries shown in the events carousel on the public page (LedEXPO and any future exhibitions).</p>

<div class="toolbar">
  <div class="filter-tabs" aria-label="Events summary">
    <span class="filter-tab is-active">All <span class="filter-count"><?= count($events) ?></span></span>
    <span class="filter-tab">Live <span class="filter-count"><?= $liveCount ?></span></span>
    <span class="filter-tab">Hidden <span class="filter-count"><?= max(0, count($events) - $liveCount) ?></span></span>
  </div>
  <div class="toolbar-actions">
    <a href="event/new" class="btn-primary"><?= adminIcon('plus', 15) ?> New Event</a>
  </div>
</div>

<div class="table-card">
  <table class="admin-table">
    <thead><tr><th>Order</th><th>Event</th><th>Year</th><th>Gallery</th><th>Views</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
      <?php foreach ($events as $ev): ?>
      <tr>
        <td data-order="<?= (int)$ev['sort_order'] ?>"><span class="order-chip"><?= (int)$ev['sort_order'] ?></span></td>
        <td><strong><?= e($ev['name']) ?></strong></td>
        <td><?= !empty($ev['year']) ? '<span class="pill">' . e((string)$ev['year']) . '</span>' : '<span class="cell-muted">—</span>' ?></td>
        <td data-order="<?= (int)$ev['image_count'] ?>">
          <span class="views-cell" title="Gallery images"><?= adminIcon('image', 14) ?> <?= (int)$ev['image_count'] ?></span>
        </td>
        <td data-order="<?= (int)($ev['view_count'] ?? 0) ?>">
          <span class="views-cell" title="Views"><?= adminIcon('eye', 14) ?> <?= number_format((int)($ev['view_count'] ?? 0)) ?></span>
        </td>
        <td><?= $ev['is_published'] ? '<span class="status-pill status-pill-ok">Live</span>' : '<span class="status-pill status-pill-off">Hidden</span>' ?></td>
        <td class="row-actions">
          <a href="event/<?= (int)$ev['id'] ?>" class="action-btn"><?= adminIcon('edit', 14) ?> Edit</a>
          <?php if (!empty($ev['is_published'])): ?>
            <a href="../event/<?= (int)$ev['id'] ?>" target="_blank" rel="noopener" class="action-btn action-btn-icon" title="Open on live site" aria-label="View <?= e($ev['name']) ?>"><?= adminIcon('external', 14) ?></a>
          <?php endif; ?>
          <form method="post" action="event_delete.php" onsubmit="return confirm('Delete this event and all its images?');">
            <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
            <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
            <button type="submit" class="action-btn action-btn-icon action-btn-danger" title="Delete event" aria-label="Delete <?= e($ev['name']) ?>"><?= adminIcon('trash', 14) ?></button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
