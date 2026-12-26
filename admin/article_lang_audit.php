<?php
/** Read-only check of every article's English and Arabic files. Changes nothing. Brand: shortcircuit.company/SCbrand (via admin.css). */
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('articles.update_any');

$root = dirname(__DIR__);
$rows = db()->query('SELECT id, uuid, title, title_ar, markdown_path, markdown_path_ar FROM articles ORDER BY id')->fetchAll();

$info = static function (?string $rel) use ($root): array {
    $f = ['name' => '', 'h1' => '', 'share' => null, 'hash' => '', 'when' => '', 'missing' => false];
    if (!$rel) return $f;
    $f['name'] = basename($rel);
    $path = $root . '/art/articles/' . $f['name'];
    if (!is_file($path)) { $f['missing'] = true; return $f; }
    $text = str_replace("\r\n", "\n", (string)file_get_contents($path));
    $f['when'] = date('Y-m-d H:i', filemtime($path));
    if (preg_match('/^#{1,3}\s+(.+)$/mu', $text, $m)) $f['h1'] = trim($m[1]);
    $body = trim(preg_replace('/```.*?```|<!--.*?-->|\]\([^)]*\)|https?:\/\/\S+/su', ' ', $text));
    $ar = preg_match_all('/\p{Arabic}/u', $body);
    $en = preg_match_all('/[A-Za-z]/', $body);
    if ($ar + $en >= 40) $f['share'] = $ar / ($ar + $en);
    if (mb_strlen($body) >= 40) $f['hash'] = md5($body);
    return $f;
};

$files = []; $owners = []; $hashes = [];
foreach ($rows as $r) {
    $id = (int)$r['id'];
    $files[$id] = ['en' => $info($r['markdown_path']), 'ar' => $info($r['markdown_path_ar'])];
    foreach ($files[$id] as $f) {
        if ($f['name'] !== '') $owners[$f['name']][$id] = true;
        if ($f['hash'] !== '') $hashes[$f['hash']][$id] = true;
    }
}

$problems = [];
foreach ($files as $id => $pair) {
    $p = [];
    $en = $pair['en']; $ar = $pair['ar'];
    if ($en['name'] !== '' && $en['name'] === $ar['name']) $p[] = 'EN and AR use the same file';
    if ($en['share'] !== null && $en['share'] >= 0.5) $p[] = 'EN version is mostly Arabic';
    if ($ar['share'] !== null && $ar['share'] <= 0.2) $p[] = 'AR version is mostly English';
    foreach (['EN' => $en, 'AR' => $ar] as $label => $f) {
        if ($f['missing']) $p[] = "$label file is missing on the server";
        if ($f['name'] !== '' && count($owners[$f['name']]) > 1) $p[] = "$label file is shared with another article";
        if ($f['hash'] !== '' && count($hashes[$f['hash']]) > 1) {
            $others = array_diff(array_keys($hashes[$f['hash']]), [$id]);
            if ($others) $p[] = "$label text is identical to article #" . implode(', #', $others);
        }
    }
    $problems[$id] = array_unique($p);
}

$pageTitle = 'EN / AR Check';
$activeNav = 'articles';
require __DIR__ . '/partials_header.php';
?>
<p class="hint">Read-only. Compare the article title with the first heading of each file: a heading that belongs to another subject means the wrong text was saved there.</p>
<div style="overflow-x:auto;">
<table class="admin-table" style="width:100%;">
  <thead><tr><th>#</th><th>Article</th><th>EN file</th><th>AR file</th><th>Problems</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $id = (int)$r['id']; $ref = !empty($r['uuid']) ? 'article=' . rawurlencode($r['uuid']) : 'article_id=' . $id; ?>
    <tr>
      <td><?= $id ?></td>
      <td><?= e((string)$r['title']) ?><br><span dir="rtl"><?= e((string)($r['title_ar'] ?? '')) ?></span></td>
      <?php foreach (['en', 'ar'] as $l): $f = $files[$id][$l]; ?>
      <td>
        <a href="art/?<?= e($ref) ?>&amp;lang=<?= $l ?>">Open <?= strtoupper($l) ?></a>
        <?php if ($f['name'] !== ''): ?><br><span dir="auto"><?= e($f['h1']) ?></span><br><small><?= e($f['name']) ?> · <?= e($f['when']) ?></small><?php endif; ?>
      </td>
      <?php endforeach; ?>
      <td><?php if (!$problems[$id]): ?><span class="status-pill status-pill-ok">OK</span><?php else: foreach ($problems[$id] as $msg): ?><span class="status-pill status-pill-red"><?= e($msg) ?></span><br><?php endforeach; endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php require __DIR__ . '/partials_footer.php'; ?>
