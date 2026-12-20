<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
requireCan('articles.categorize');

$me = (int)currentUserId();
$show = (string)($_GET['show'] ?? $_POST['show'] ?? 'needs_categories');
if (!in_array($show, ['needs_tags', 'needs_categories', 'all'], true)) $show = 'needs_categories';
$page = max(1, (int)($_GET['page'] ?? $_POST['page'] ?? 1));
$per = 20;
$notice = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $saved = 0;
    $exists = db()->prepare('SELECT title FROM articles WHERE id = ?');
    foreach ((array)($_POST['tags'] ?? []) as $aid => $tagText) {
        $aid = (int)$aid;
        $exists->execute([$aid]);
        $title = $exists->fetchColumn();
        if ($title === false) continue;
        $touched = false;
        if (taxParseTagNames((string)$tagText)) {
            $r = articleSetTags($me, $aid, (string)$tagText, true);
            if ($r['ok']) $touched = true; else $errors[] = $title . ': ' . $r['error'];
        }
        $cats = (array)($_POST['cats'][$aid] ?? []);
        if ($cats) {
            $r = articleSetCategories($me, $aid, $cats);
            if ($r['ok']) $touched = true; else $errors[] = $title . ': ' . $r['error'];
        }
        if ($touched) $saved++;
    }
    $notice = $saved . ' article(s) updated.';
}

$where = '1=1';
if ($show === 'needs_tags') $where = 'NOT EXISTS (SELECT 1 FROM article_tags x WHERE x.article_id = a.id)';
if ($show === 'needs_categories') $where = 'NOT EXISTS (SELECT 1 FROM article_categories x WHERE x.article_id = a.id)';
$total = (int)db()->query("SELECT COUNT(*) FROM articles a WHERE $where")->fetchColumn();
$pages = max(1, (int)ceil($total / $per));
$page = min($page, $pages);
$rows = db()->query("SELECT a.* FROM articles a WHERE $where ORDER BY a.id DESC LIMIT $per OFFSET " . (($page - 1) * $per))->fetchAll();

$cats = categoriesList(true);
$maxC = settingInt('categories.max_per_article', 1);
$minT = settingInt('tags.min_per_article', 1);
$counts = [
    'needs_categories' => (int)db()->query('SELECT COUNT(*) FROM articles a WHERE NOT EXISTS (SELECT 1 FROM article_categories x WHERE x.article_id = a.id)')->fetchColumn(),
    'needs_tags'       => (int)db()->query('SELECT COUNT(*) FROM articles a WHERE NOT EXISTS (SELECT 1 FROM article_tags x WHERE x.article_id = a.id)')->fetchColumn(),
    'all'              => (int)db()->query('SELECT COUNT(*) FROM articles')->fetchColumn(),
];

$pageTitle = 'Tag & categorize articles';
$activeNav = 'article_taxonomy';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Assign tags and categories in bulk. Click any suggested tag chip to add it automatically. Blank rows are left untouched.</p>
<?php if ($notice): ?><div class="alert-ok"><?= e($notice) ?></div><?php endif; ?>
<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>

<div class="toolbar">
  <div class="filter-tabs" role="tablist" aria-label="Filter articles needing taxonomy">
    <a class="filter-tab<?= $show === 'needs_categories' ? ' is-active' : '' ?>" href="article_taxonomy.php?show=needs_categories" role="tab">No category <span class="filter-count"><?= $counts['needs_categories'] ?></span></a>
    <a class="filter-tab<?= $show === 'needs_tags' ? ' is-active' : '' ?>" href="article_taxonomy.php?show=needs_tags" role="tab">No tags <span class="filter-count"><?= $counts['needs_tags'] ?></span></a>
    <a class="filter-tab<?= $show === 'all' ? ' is-active' : '' ?>" href="article_taxonomy.php?show=all" role="tab">All articles <span class="filter-count"><?= $counts['all'] ?></span></a>
  </div>
</div>

<?php if (!$rows): ?>
  <div class="empty-state">
    <?= adminIcon('check', 30) ?>
    <strong>Everything is organized</strong>
    <span>No articles match this filter right now.</span>
  </div>
<?php else: ?>
<form method="post">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><input type="hidden" name="show" value="<?= e($show) ?>"><input type="hidden" name="page" value="<?= (int)$page ?>">
  <div class="table-card">
    <table class="admin-table">
      <thead><tr><th style="min-width:220px;">Article</th><th style="min-width:300px;">Tags (comma-separated)</th><th>Category<?= $maxC > 1 ? ' (up to ' . $maxC . ')' : '' ?></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $a):
          $aid = (int)$a['id'];
          $curTags = array_column(taxArticleTags($aid), 'name');
          $curCats = array_map(fn($c) => (int)$c['id'], taxArticleCategories($aid));
          $chips = [];
          if (!$curTags) {
              $legacy = trim((string)$a['tag']);
              if ($legacy !== '' && strtolower($legacy) !== 'topic') $chips[] = $legacy;
              [$t, $x, $b] = taxArticleText($a);
              foreach (suggestTags($t, $x, $b, 4) as [$tg]) if (!in_array($tg['name'], $chips, true)) $chips[] = $tg['name'];
          }
      ?>
        <tr>
          <td>
            <div class="row-user-meta">
              <a href="article/<?= $aid ?>" class="row-user-name"><?= e($a['title']) ?></a>
              <span class="row-user-sub" style="margin-top:4px;">
                <?= $a['is_published'] ? '<span class="status-pill status-pill-ok">Live</span>' : '<span class="status-pill status-pill-off">Draft</span>' ?>
              </span>
            </div>
          </td>
          <td>
            <input type="text" name="tags[<?= $aid ?>]" value="<?= e(implode(', ', $curTags)) ?>" class="tax-input" data-row="<?= $aid ?>" placeholder="e.g. CRI, Lux, EN 12464-1">
            <?php if ($chips): ?>
              <div class="tag-suggest-chips">
                <?php foreach ($chips as $chip): ?>
                  <button type="button" class="pill chip-add" data-for="<?= $aid ?>">+ <?= e($chip) ?></button>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </td>
          <td>
            <div class="tax-cat-list">
              <?php foreach ($cats as $c):
                  $allowed = categoryAllowedForUser($me, (int)$c['id']);
                  $type = $maxC > 1 ? 'checkbox' : 'radio';
              ?>
                <label class="sub-cat-pill<?= $allowed ? '' : ' is-disabled' ?>">
                  <input type="<?= $type ?>" name="cats[<?= $aid ?>][]" value="<?= (int)$c['id'] ?>" <?= in_array((int)$c['id'], $curCats, true) ? 'checked' : '' ?> <?= $allowed ? '' : 'disabled' ?>>
                  <?= e($c['name']) ?>
                </label>
              <?php endforeach; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="settings-save-bar">
    <span class="hint" style="margin-right:auto;align-self:center;">Minimum tags per article: <strong><?= (int)$minT ?></strong></span>
    <?php if ($pages > 1): ?>
      <span class="cell-muted" style="align-self:center;">
        Page <?= (int)$page ?> / <?= (int)$pages ?>
        <?php if ($page > 1): ?> · <a href="article_taxonomy.php?show=<?= e($show) ?>&page=<?= $page - 1 ?>" style="color:var(--sc-red);">← Prev</a><?php endif; ?>
        <?php if ($page < $pages): ?> · <a href="article_taxonomy.php?show=<?= e($show) ?>&page=<?= $page + 1 ?>" style="color:var(--sc-red);">Next →</a><?php endif; ?>
      </span>
    <?php endif; ?>
    <button class="btn-primary" type="submit"><?= adminIcon('save', 14) ?> Save these <?= count($rows) ?> articles</button>
  </div>
</form>
<?php endif; ?>

<script>
document.querySelectorAll('.chip-add').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var name = btn.textContent.replace(/^\+\s*/, '').trim();
    var inp = document.querySelector('input[data-row="' + btn.dataset.for + '"]');
    var cur = inp.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    if (cur.map(function (s) { return s.toLowerCase(); }).indexOf(name.toLowerCase()) < 0) cur.push(name);
    inp.value = cur.join(', ');
  });
});
</script>
<?php include __DIR__ . '/partials_footer.php'; ?>
