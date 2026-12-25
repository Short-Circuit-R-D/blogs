<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('articles.view_any');

$allArticles = db()->query('SELECT * FROM articles ORDER BY sort_order ASC, id ASC')->fetchAll();

$totalCount  = count($allArticles);
$liveCount   = 0;
$hiddenCount = 0;
foreach ($allArticles as $row) {
    if (!empty($row['is_published'])) $liveCount++;
    else $hiddenCount++;
}

$status = $_GET['status'] ?? 'all';
if (!in_array($status, ['all', 'live', 'hidden'], true)) $status = 'all';

$articles = array_filter($allArticles, function (array $row) use ($status): bool {
    if ($status === 'live') return !empty($row['is_published']);
    if ($status === 'hidden') return empty($row['is_published']);
    return true;
});

$canOrder   = can('articles.update_any');
// Position in the whole list (1 = first on the public site), whatever filter is open.
$positions  = [];
foreach ($allArticles as $i => $row) $positions[(int)$row['id']] = $i + 1;
$canPublish = can('articles.publish');
$canCreate  = can('articles.create');
$canDelete  = can('articles.delete_any');
$canEditAny = can('articles.update_any');
$canEditOwn = can('articles.update_own');
$canImages  = can('articles.manage_images') || $canEditAny;
$canEditor  = can('articles.create') || $canEditOwn || $canEditAny;
$meUserId   = (int)currentUserId();
$csrf       = csrfToken();

$pageTitle = 'Articles';
$activeNav = 'articles';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Manage all articles shown on the public site. Toggle <strong>Live / Hidden</strong> directly in the table — open <strong>Details</strong> for metadata or <strong>Content</strong> for the block-based Markdown editor.</p>

<div class="toolbar">
  <div class="filter-tabs" role="tablist" aria-label="Filter articles by status">
    <a href="articles" class="filter-tab<?= $status === 'all' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $status === 'all' ? 'true' : 'false' ?>">
      All <span class="filter-count" data-count-for="all"><?= $totalCount ?></span>
    </a>
    <a href="articles?status=live" class="filter-tab<?= $status === 'live' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $status === 'live' ? 'true' : 'false' ?>">
      Live <span class="filter-count" data-count-for="live"><?= $liveCount ?></span>
    </a>
    <a href="articles?status=hidden" class="filter-tab<?= $status === 'hidden' ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $status === 'hidden' ? 'true' : 'false' ?>">
      Hidden <span class="filter-count" data-count-for="hidden"><?= $hiddenCount ?></span>
    </a>
  </div>
  <div class="toolbar-actions">
    <?php if ($canCreate): ?>
      <a href="article/new" class="btn-primary"><?= adminIcon('plus', 15) ?> New Article Details</a>
    <?php endif; ?>
    <?php if ($canEditor): ?>
      <a href="art/" class="btn-secondary"><?= adminIcon('editor', 15) ?> Open Article Creator</a>
    <?php endif; ?>
  </div>
</div>

<div class="table-card">
  <table class="admin-table" data-state-save>
    <thead>
      <tr>
        <th>Order</th>
        <th>Article</th>
        <th>Tag</th>
        <th>Views</th>
        <th>Status</th>
        <th>Actions</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($articles as $a):
          $id      = (int)$a['id'];
          $u       = (string)($a['uuid'] ?? '');
          $isLive  = !empty($a['is_published']);
          $canEditRow = $canEditAny || ($canEditOwn && isset($a['author_user_id']) && (int)$a['author_user_id'] === $meUserId);
          $hasArMeta = trim((string)($a['title_ar'] ?? '')) !== '' && trim((string)($a['excerpt_ar'] ?? '')) !== '';
          $hasArBody = trim((string)($a['markdown_path_ar'] ?? '')) !== '';
          $hasAr = $hasArMeta && $hasArBody;
          $hasPartialAr = !$hasAr && ($hasArMeta || $hasArBody);
          $thumb   = !empty($a['image_url']) ? mediaSrc($a['image_url']) : '';
          $editorUrl = 'art/?' . ($u !== '' ? 'article=' . rawurlencode($u) : 'article_id=' . $id);
          $editorArUrl = $editorUrl . '&lang=ar';
          $publicUrl = !empty($a['slug']) ? '../article/' . rawurlencode((string)$a['slug']) : '../';
      ?>
      <tr>
        <td data-order="<?= $positions[$id] ?>">
          <?php if ($canOrder): $pos = $positions[$id]; ?>
            <form method="post" action="article_order.php" style="display:flex;gap:4px;align-items:center;">
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <input type="hidden" name="status" value="<?= e($status) ?>">
              <button type="submit" name="move" value="up" class="action-btn action-btn-icon" title="Move up" aria-label="Move up"<?= $pos === 1 ? ' disabled' : '' ?>>&#9650;</button>
              <input type="number" name="position" value="<?= $pos ?>" min="1" max="<?= $totalCount ?>" style="width:64px;" title="Type a position and press Enter" aria-label="Position of <?= e($a['title']) ?>" onchange="this.form.requestSubmit()">
              <button type="submit" name="move" value="down" class="action-btn action-btn-icon" title="Move down" aria-label="Move down"<?= $pos === $totalCount ? ' disabled' : '' ?>>&#9660;</button>
            </form>
          <?php else: ?>
            <span class="order-chip"><?= $positions[$id] ?></span>
          <?php endif; ?>
        </td>
        <td data-search="<?= e($a['title'] . ' ' . $a['slug'] . ' ' . $u) ?>">
          <div class="article-cell">
            <?php if ($thumb !== ''): ?>
              <img src="<?= e($thumb) ?>" alt="" class="article-thumb" loading="lazy">
            <?php else: ?>
              <div class="article-thumb-fallback" title="No cover image uploaded"><?= adminIcon('image', 16) ?></div>
            <?php endif; ?>
            <div class="article-meta">
              <?php if ($canEditRow): ?>
                <a href="article/<?= $id ?>" class="article-title" title="Edit article details"><?= e($a['title']) ?></a>
              <?php else: ?>
                <span class="article-title"><?= e($a['title']) ?></span>
              <?php endif; ?>
              <div class="article-submeta">
                <code><?= e($a['slug']) ?></code>
                <?php if ($canEditRow): ?>
                  <a href="<?= e($hasArMeta ? $editorArUrl : 'article/' . $id) ?>" class="status-pill <?= $hasAr ? 'status-pill-ok' : 'status-pill-warn' ?>" style="font-size:10px;padding:2px 7px;text-decoration:none;" title="<?= $hasAr ? 'English & Arabic complete — click to edit Arabic' : ($hasPartialAr ? 'Arabic incomplete — click to finish' : 'Missing Arabic version — click to add') ?>"><?= $hasAr ? 'EN · AR' : ($hasPartialAr ? 'AR partial' : '+ Add AR') ?></a>
                <?php else: ?>
                  <span class="status-pill <?= $hasAr ? 'status-pill-ok' : 'status-pill-warn' ?>" style="font-size:10px;padding:2px 7px;" title="<?= $hasAr ? 'English & Arabic complete' : ($hasPartialAr ? 'Arabic incomplete' : 'Missing Arabic version') ?>"><?= $hasAr ? 'EN · AR' : ($hasPartialAr ? 'AR partial' : 'EN only') ?></span>
                <?php endif; ?>
                <?php if ($u !== ''): ?>
                  <button type="button" class="uuid-copy-btn" data-copy="<?= e($u) ?>" title="Copy UUID: <?= e($u) ?>">
                    <?= adminIcon('copy', 11) ?> <?= e(substr($u, 0, 8)) ?>
                  </button>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </td>
        <td><span class="pill"><?= e($a['tag']) ?></span></td>
        <td data-order="<?= (int)($a['view_count'] ?? 0) ?>">
          <span class="views-cell" title="Unique views"><?= adminIcon('eye', 14) ?> <?= number_format((int)($a['view_count'] ?? 0)) ?></span>
        </td>
        <td data-order="<?= $isLive ? '1' : '0' ?>" data-search="<?= $isLive ? 'Live Published' : 'Hidden Draft' ?>">
          <?php if ($canPublish): ?>
            <form method="post" action="article_toggle_publish.php" class="pub-toggle-form">
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <input type="hidden" name="is_published" value="<?= $isLive ? '0' : '1' ?>">
              <button type="submit"
                      class="pub-toggle-btn<?= $isLive ? ' is-live' : '' ?>"
                      aria-pressed="<?= $isLive ? 'true' : 'false' ?>"
                      title="<?= $isLive ? 'Published — click to hide' : 'Hidden draft — click to publish' ?>">
                <span class="pub-switch" aria-hidden="true"></span>
                <span class="pub-label"><?= $isLive ? 'Live' : 'Hidden' ?></span>
              </button>
            </form>
          <?php else: ?>
            <span class="pub-readonly <?= $isLive ? 'badge-ok' : 'badge-off' ?>" title="Requires articles.publish permission to change">
              <?= adminIcon('lock', 12) ?> <?= $isLive ? 'Live' : 'Hidden' ?>
            </span>
          <?php endif; ?>
        </td>
        <td class="row-actions">
          <?php if ($canEditRow): ?>
            <a href="article/<?= $id ?>" class="action-btn" title="Edit title, slug, excerpt, science fields &amp; related articles">
              <?= adminIcon('edit', 14) ?> Details
            </a>
          <?php endif; ?>
          <?php if ($canEditor && $canEditRow): ?>
            <a href="<?= e($editorUrl) ?>" class="action-btn action-btn-primary" title="Write or edit the article body in Article Creator">
              <?= adminIcon('editor', 14) ?> Content
            </a>
          <?php endif; ?>
          <?php if ($canImages): ?>
            <a href="article_images.php?id=<?= $id ?>" class="action-btn<?= !$canEditRow ? ' action-btn-primary' : ' action-btn-icon' ?>" title="Upload main image &amp; cover" aria-label="Upload images for <?= e($a['title']) ?>">
              <?= adminIcon('image', 14) ?><?= !$canEditRow ? ' Images' : '' ?>
            </a>
          <?php endif; ?>
          <a href="<?= e($publicUrl) ?>" class="action-btn action-btn-icon js-view-live-link" target="_blank" rel="noopener" title="Open on live site" aria-label="View <?= e($a['title']) ?> on live site"<?= $isLive ? '' : ' hidden' ?>>
            <?= adminIcon('external', 14) ?>
          </a>
          <?php if ($canDelete): ?>
            <form method="post" action="article_delete.php" onsubmit="return confirm('Delete this article? This cannot be undone.');">
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
              <button type="submit" class="action-btn action-btn-icon action-btn-danger" title="Delete article" aria-label="Delete <?= e($a['title']) ?>">
                <?= adminIcon('trash', 14) ?>
              </button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php include __DIR__ . '/partials_footer.php'; ?>
