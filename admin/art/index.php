<?php
/**
 * SC Article Creator — host page
 * Short Circuit Company · brand ref: https://shortcircuit.company/SCbrand
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/cms.php';
if (empty($_SESSION['admin'])) {
  header('Location: ../login.php');
  exit;
}
if (!sc_can_use_editor()) {
  http_response_code(403);
  die('Your account is not allowed to use the Article Creator.');
}
$editorLang = (isset($_GET['lang']) && strtolower((string)$_GET['lang']) === 'ar') ? 'ar' : 'en';
$editorArticle = null;
// ?article=<uuid> is the permanent form; ?article_id=<id> keeps working for old bookmarks.
if (!empty($_GET['article']) && is_string($_GET['article'])) {
  $editorArticle = sc_cms_article_by_uuid($_GET['article']);
} elseif (!empty($_GET['article_id']) && ctype_digit((string)$_GET['article_id'])) {
  $editorArticle = sc_cms_article((int)$_GET['article_id']);
}
if (!$editorArticle && (isset($_GET['article']) || isset($_GET['article_id']))) {
  http_response_code(404);
  die('Article not found. <a href="../articles">Back to Articles</a>');
}
if ($editorArticle && !sc_can_edit_article($editorArticle)) {
  http_response_code(403);
  die(htmlspecialchars(sc_edit_denied_message($editorArticle), ENT_QUOTES, 'UTF-8'));
}
$editorArticleFile = null;
$editorLangBase = '';
if ($editorArticle) {
  $editorLangBase = !empty($editorArticle['uuid'])
    ? '?article=' . rawurlencode((string)$editorArticle['uuid'])
    : '?article_id=' . (int)$editorArticle['id'];
  if ($editorLang === 'ar') {
    $editorArticleFile = !empty($editorArticle['markdown_path_ar'])
      ? basename((string)$editorArticle['markdown_path_ar'])
      : ($editorArticle['slug'] . '-' . $editorArticle['id'] . '-ar.md');
  } else {
    $editorArticleFile = !empty($editorArticle['markdown_path'])
      ? basename((string)$editorArticle['markdown_path'])
      : ($editorArticle['slug'] . '-' . $editorArticle['id'] . '.md');
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Article Creator — Short Circuit Company</title>
<meta name="csrf-token" content="<?= htmlspecialchars(sc_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="../../public/assets/css/sc-md-editor.css?v=<?= (int)@filemtime(__DIR__ . '/../../public/assets/css/sc-md-editor.css') ?>">
<link rel="stylesheet" href="assets/css/style.css?v=<?= (int)@filemtime(__DIR__ . '/assets/css/style.css') ?>">
</head>
<body>

<header class="sc-topbar">
  <a href="../articles" class="sc-btn sc-btn-ghost" title="Back to Articles" style="text-decoration:none;display:inline-flex;align-items:center;gap:6px;padding:6px 10px;">&#8592; Articles</a>
  <img class="sc-logo" src="https://shortcircuit.company/assets/img/logo-dark.svg" alt="Short Circuit Company">
  <span class="sc-app-name">ARTICLE CREATOR</span>

  <div class="sc-filename-field">
    <input type="text" id="sc-filename-input" placeholder="article-title (used as filename)">
  </div>

  <div class="sc-topbar-actions">
    <?php if ($editorArticle): ?>
    <span class="sc-view-switch" role="group" aria-label="Article language">
      <a href="<?= htmlspecialchars($editorLangBase . '&lang=en', ENT_QUOTES, 'UTF-8') ?>" class="sc-btn <?= $editorLang === 'en' ? 'sc-btn-primary' : 'sc-btn-ghost' ?>" style="text-decoration:none;padding:5px 10px;">EN</a>
      <a href="<?= htmlspecialchars($editorLangBase . '&lang=ar', ENT_QUOTES, 'UTF-8') ?>" class="sc-btn <?= $editorLang === 'ar' ? 'sc-btn-primary' : 'sc-btn-ghost' ?>" style="text-decoration:none;padding:5px 10px;">AR</a>
    </span>
    <?php endif; ?>
    <span class="sc-view-switch" role="group" aria-label="Editor view">
      <button type="button" data-view="blocks">Blocks</button><button type="button" data-view="writer">Writer</button>
    </span>
    <button type="button" id="sc-btn-new" class="sc-btn sc-btn-ghost">New</button>
    <button type="button" id="sc-btn-refresh" class="sc-btn sc-btn-ghost">Refresh</button>
    <button type="button" id="sc-btn-direction" class="sc-btn sc-btn-ghost" title="Toggle article text direction">LTR (English)</button>
    <button type="button" id="sc-btn-import" class="sc-btn sc-btn-ghost">Import</button>
    <input type="file" id="sc-import-file-input" accept=".md,.markdown,.txt,.html,.htm,.docx,.pdf,.zip" hidden>
    <button type="button" id="sc-btn-pdf-settings" class="sc-btn sc-btn-ghost" title="PDF font, spacing &amp; line-height settings">PDF Settings</button>
    <button type="button" id="sc-btn-export-pdf" class="sc-btn sc-btn-outline">Export PDF</button>
    <button type="button" id="sc-btn-details" class="sc-btn sc-btn-outline" title="Title, slug, tag, excerpt and publish state of this article">Details</button>
    <button type="button" id="sc-btn-save" class="sc-btn sc-btn-primary">Save</button>
  </div>
</header>

<div class="sc-app">

  <!-- Left panel: draggable block palette -->
  <aside class="sc-panel sc-panel-left">
    <h2 class="sc-small-head">Blocks</h2>
    <div class="sc-block-palette">
      <div class="sc-palette-item" data-type="h1"><span class="sc-icon">H1</span>Heading 1</div>
      <div class="sc-palette-item" data-type="h2"><span class="sc-icon">H2</span>Heading 2</div>
      <div class="sc-palette-item" data-type="h3"><span class="sc-icon">H3</span>Heading 3</div>
      <div class="sc-palette-item" data-type="paragraph"><span class="sc-icon">¶</span>Paragraph</div>
      <div class="sc-palette-item" data-type="quote"><span class="sc-icon">"</span>Quote</div>
      <div class="sc-palette-item" data-type="code"><span class="sc-icon">&lt;/&gt;</span>Code block</div>
      <div class="sc-palette-item" data-type="mermaid"><span class="sc-icon">◇</span>Diagram</div>
      <div class="sc-palette-item" data-type="list"><span class="sc-icon">•</span>List</div>
      <div class="sc-palette-item" data-type="image"><span class="sc-icon">▧</span>Image</div>
      <div class="sc-palette-item" data-type="table"><span class="sc-icon">▦</span>Table</div>
      <div class="sc-palette-item" data-type="divider"><span class="sc-icon">—</span>Divider</div>
      <div class="sc-palette-item" data-type="reference"><span class="sc-icon">🔗</span>References</div>
    </div>
    <p class="sc-palette-hint">Drag a block into the canvas, or click it to add at the end. Drag the ⠿ handle on any block to reorder.</p>
  </aside>

  <!-- Center: canvas -->
  <main class="sc-panel" style="padding:0;overflow-y:auto;">
    <div class="sc-canvas-wrap">
      <div class="sc-canvas" id="sc-canvas"></div>
    </div>
    <div id="sc-writer"></div>
  </main>

  <!-- Right panel: saved articles -->
  <aside class="sc-panel sc-panel-right">
    <h2 class="sc-small-head">Saved Articles</h2>
    <div class="sc-file-list" id="sc-file-list">
      <div class="sc-empty-files">Loading…</div>
    </div>
  </aside>

</div>

<div class="sc-toast" id="sc-toast"></div>

<script src="assets/js/jszip.min.js" defer></script>
<script src="../../public/assets/js/sc-rich.js?v=<?= (int)@filemtime(__DIR__ . '/../../public/assets/js/sc-rich.js') ?>" defer></script>
<script src="../../public/assets/js/sc-md-editor.js?v=<?= (int)@filemtime(__DIR__ . '/../../public/assets/js/sc-md-editor.js') ?>" defer></script>
<script src="assets/js/mermaid-builder.js?v=<?= (int)@filemtime(__DIR__ . '/assets/js/mermaid-builder.js') ?>" defer></script>
<script src="assets/js/editor.js?v=<?= (int)@filemtime(__DIR__ . '/assets/js/editor.js') ?>" defer></script>
<script>window.SC_UPLOADS_BASE = '../../uploads/articles/'; window.SC_ARTICLE_ID = <?= $editorArticle ? (int)$editorArticle['id'] : 'null' ?>; window.SC_ARTICLE_LANG = <?= json_encode($editorLang) ?>; window.SC_ARTICLE_FILE = <?= json_encode($editorArticleFile) ?>;</script>
</body>
</html>
