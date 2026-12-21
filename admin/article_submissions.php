<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/community_content.php';
require_once __DIR__ . '/../includes/article_workflow.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
requireCan('articles.review');

// Review queue on the revision tables (article_revisions / article_reviews). The old article_submissions table is no longer read.
$ready = awReady();
$notice = null;
$error = null;

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id     = (int)($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $reason = trim($_POST['reject_reason'] ?? '');
    $meId   = (int)currentUserId();

    $selfBlocked = false;
    $rev = $id ? awGet($id) : null;
    if ($rev && $rev['author_user_id'] !== null && (int)$rev['author_user_id'] === $meId && !settingBool('review.self_review_allowed', false)) {
        $selfBlocked = true;
        $error = 'You cannot review your own submission. Ask another reviewer.';
    }

    if ($rev && ($action === 'repend' || $action === 'delete')) {
        requireCan('articles.publish');
        $selfBlocked = false; $error = null;
        $res = awWithdraw($id, $action === 'delete');
        if ($res['ok']) $notice = $action === 'delete' ? 'Submission deleted.' : 'Moved back to pending.';
        else $error = $res['error'];
    } elseif ($selfBlocked) {
        // error already set
    } elseif (!$rev) {
        $error = 'Version not found.';
    } elseif ($action === 'approve') {
        $tagInput = (string)($_POST['tags'] ?? '');
        $catIds   = array_map('intval', (array)($_POST['cats'] ?? []));
        $catReq   = settingBool('categories.required_for_publish', true);
        $problem  = taxPrecheck($meId, $tagInput, $catIds, true);
        if ($problem) {
            $error = $problem;
        } else {
            $aid = (int)$rev['article_id'];
            $c = articleSetCategories($meId, $aid, $catIds, true);
            $t = $c['ok'] ? articleSetTags($meId, $aid, $tagInput, true) : ['ok' => false, 'error' => ''];
            if (!$c['ok'] || !$t['ok']) {
                $error = trim(($c['error'] ?? '') . ' ' . ($t['error'] ?? ''));
            } else {
                $res = awApprove($id, $meId, $reason !== '' ? $reason : null);
                if ($res['ok']) {
                    awNotify($id, 'approved');
                    $notice = 'Article approved and published.';
                } else {
                    $error = $res['error'];
                }
            }
        }
    } elseif ($action === 'changes' || $action === 'reject') {
        $decision = $action === 'changes' ? 'changes_requested' : 'rejected';
        $res = awDecide($id, $meId, $decision, $reason !== '' ? $reason : null);
        if ($res['ok']) {
            awNotify($id, $decision, $reason !== '' ? $reason : null);
            $notice = $decision === 'changes_requested' ? 'Changes requested. The author was notified.' : 'Article rejected. The author was notified.';
        } else {
            $error = $res['error'];
        }
    }
}

$catsActive = categoriesList(true);
$maxCats    = settingInt('categories.max_per_article', 1);
$catRequired = settingBool('categories.required_for_publish', true);
$meCat      = (int)currentUserId();
$status = $_GET['status'] ?? 'pending';
if (!in_array($status, ['pending', 'changes_requested', 'approved', 'rejected', 'all'], true)) $status = 'pending';
$rows = [];
$counts = ['pending' => 0, 'changes_requested' => 0, 'approved' => 0, 'rejected' => 0, 'all' => 0];
if ($ready) {
    foreach (db()->query('SELECT status, COUNT(*) AS c FROM article_revisions GROUP BY status')->fetchAll() as $cr) {
        if (isset($counts[$cr['status']])) $counts[$cr['status']] = (int)$cr['c'];
        $counts['all'] += (int)$cr['c'];
    }
    $where = $status === 'all' ? '' : 'WHERE r.status = ?';
    $stmt = db()->prepare("SELECT r.*, a.slug AS article_slug, u.name AS author_name, u.email AS author_email,
            (SELECT v.note FROM article_reviews v WHERE v.revision_id = r.id ORDER BY v.id DESC LIMIT 1) AS last_note
        FROM article_revisions r
        JOIN articles a ON a.id = r.article_id
        LEFT JOIN users u ON u.id = r.author_user_id
        $where ORDER BY r.submitted_at DESC LIMIT 100");
    $stmt->execute($status === 'all' ? [] : [$status]);
    $rows = $stmt->fetchAll();
}

$pageTitle = 'Article Submissions';
$activeNav = 'article_submissions';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">New articles and edits waiting for review. Approving publishes that version as the live article while keeping the previous live version as history.</p>

<?php if (!$ready): ?>
  <div class="alert">The review tables are missing. Run <code>db/migration_029_community_permissions.sql</code> and check that the article review migration has been applied.</div>
<?php else: ?>
  <?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>

  <div class="toolbar">
    <div class="filter-tabs" role="tablist" aria-label="Filter submissions by status">
      <?php foreach ([
          'pending'           => 'Pending',
          'changes_requested' => 'Changes requested',
          'approved'          => 'Approved',
          'rejected'          => 'Rejected',
          'all'               => 'All',
      ] as $key => $label): ?>
        <a href="article_submissions?status=<?= e($key) ?>" class="filter-tab<?= $status === $key ? ' is-active' : '' ?>" role="tab" aria-selected="<?= $status === $key ? 'true' : 'false' ?>">
          <?= e($label) ?> <span class="filter-count"><?= (int)$counts[$key] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state">
      <?= adminIcon('submissions', 30) ?>
      <strong>No submissions in this queue</strong>
      <span>When authors submit new articles or edits, they will appear here for review.</span>
    </div>
  <?php endif; ?>

  <?php foreach ($rows as $s):
      $isPending = $s['status'] === 'pending';
      $statusLabel = ucfirst(str_replace('_', ' ', (string)$s['status']));
      $pillClass = match ($s['status']) {
          'approved'          => 'status-pill-ok',
          'changes_requested' => 'status-pill-warn',
          'rejected'          => 'status-pill-red',
          default             => 'status-pill-info',
      };
  ?>
  <article class="sub-card">
    <div class="sub-card-head">
      <div style="min-width:0;flex:1;">
        <p class="sub-meta">
          <span class="status-pill status-pill-plain"><?= (int)$s['is_initial'] ? 'New article' : 'Edit · v' . (int)$s['revision_no'] ?></span>
          <span class="status-pill <?= $pillClass ?>"><?= e($statusLabel) ?></span>
          <span><?= adminIcon('users', 13) ?> <strong><?= e((string)($s['author_name'] ?? 'Deleted user')) ?></strong><?php if (!empty($s['author_email'])): ?> <span class="cell-muted">(<?= e((string)$s['author_email']) ?>)</span><?php endif; ?></span>
          <span><?= adminIcon('clock', 13) ?> <?= e(date('M j, Y g:ia', strtotime($s['submitted_at']))) ?></span>
        </p>
        <h3><?= e($s['title']) ?></h3>
        <?php if (trim((string)$s['excerpt']) !== ''): ?><p class="sub-excerpt"><?= e($s['excerpt']) ?></p><?php endif; ?>
      </div>
      <?php if ($s['status'] === 'approved' && $s['article_slug']): ?>
        <a href="<?= e(articleUrl($s['article_slug'])) ?>" target="_blank" rel="noopener" class="action-btn"><?= adminIcon('external', 14) ?> View live</a>
      <?php endif; ?>
    </div>

    <details class="sub-details" <?= $isPending ? 'open' : '' ?>>
      <summary><?= adminIcon('eye', 14) ?> Preview article content</summary>
      <div class="sub-preview"><?= renderUserMarkdown((string)$s['markdown']) ?></div>
    </details>

    <?php if ($s['status'] === 'approved' && $s['article_slug']): ?>
      <p class="hint" style="margin:8px 0 0;">
        Tags: <strong><?= e(implode(', ', array_column(taxArticleTags((int)$s['article_id']), 'name')) ?: '—') ?></strong>
        · Category: <strong><?= e(implode(', ', array_column(taxArticleCategories((int)$s['article_id']), 'name')) ?: '—') ?></strong>
      </p>
    <?php elseif (in_array($s['status'], ['changes_requested', 'rejected'], true) && $s['last_note']): ?>
      <div class="alert" style="margin:10px 0 0;background:#fff8eb;border-color:#f3dfb6;color:#7a4f01;">
        <strong>Reviewer note:</strong> <?= e($s['last_note']) ?>
      </div>
    <?php endif; ?>

    <?php if (can('articles.publish')): ?>
    <form method="post" style="display:flex;gap:8px;margin-top:10px;" onsubmit="return confirm('If this version is live, the previous one is restored, or the article is hidden. Continue?');">
      <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
      <?php if (!$isPending): ?><button name="action" value="repend" class="btn-secondary">Back to pending</button><?php endif; ?>
      <button name="action" value="delete" class="action-btn action-btn-danger">Delete submission</button>
    </form>
    <?php endif; ?>

    <?php if ($isPending): ?>
    <div class="sub-review-grid">
      <form method="post" class="sub-review-box">
        <h4><?= adminIcon('check', 13) ?> Approve &amp; Publish</h4>
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
        <input type="hidden" name="action" value="approve">
        <label style="font-size:12px;font-weight:600;color:#333;">Tags <span class="hint" style="font-weight:400;">(comma-separated, <?= settingInt('tags.min_per_article', 1) ?>–<?= settingInt('tags.max_per_article', 8) ?>)</span>
          <input type="text" name="tags" value="<?= e((int)$s['is_initial'] ? (string)($s['tag_names'] ?? '') : implode(', ', array_column(taxArticleTags((int)$s['article_id']), 'name'))) ?>" placeholder="e.g. CRI, Lighting Quality">
        </label>
        <div>
          <strong style="font-size:12px;color:#333;">Category</strong> <span class="hint"><?= $catRequired ? 'required' : 'optional' ?><?= $maxCats > 1 ? ', up to ' . $maxCats : '' ?></span>
          <div class="sub-cat-pills">
            <?php $pre = awCategoryIds((int)$s['article_id']); foreach ($catsActive as $c):
                $isPre = in_array((int)$c['id'], $pre, true);
                $okCat = $isPre || categoryAllowedForUser($meCat, (int)$c['id']);
            ?>
              <label class="sub-cat-pill<?= $okCat ? '' : ' is-disabled' ?>">
                <input type="<?= $maxCats > 1 ? 'checkbox' : 'radio' ?>" name="cats[]" value="<?= (int)$c['id'] ?>" <?= $okCat ? '' : 'disabled' ?> <?= $isPre ? 'checked' : '' ?>>
                <?= e($c['name']) ?>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="sub-btn-row">
          <button type="submit" class="btn-primary"><?= adminIcon('check', 14) ?> Approve &amp; Publish</button>
        </div>
      </form>

      <form method="post" class="sub-review-box">
        <h4><?= adminIcon('alert', 13) ?> Request Changes or Reject</h4>
        <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
        <label style="font-size:12px;font-weight:600;color:#333;">Note to author
          <input type="text" name="reject_reason" placeholder="Explain what needs updating before publishing…">
        </label>
        <div class="sub-btn-row" style="margin-top:auto;">
          <button type="submit" name="action" value="changes" class="btn-secondary"><?= adminIcon('edit', 14) ?> Request changes</button>
          <button type="submit" name="action" value="reject" class="action-btn action-btn-danger" style="height:36px;padding:0 14px;" onclick="return confirm('Reject this submission?');"><?= adminIcon('x', 14) ?> Reject</button>
        </div>
      </form>
    </div>
    <?php endif; ?>
  </article>
  <?php endforeach; ?>
<?php endif; ?>
<?php include __DIR__ . '/partials_footer.php'; ?>
