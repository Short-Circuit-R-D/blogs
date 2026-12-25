<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
require_once __DIR__ . '/../includes/article_links.php';
require_once __DIR__ . '/../includes/article_markdown.php';
requireLogin();
// Phase 2 permissions: new = articles.create; existing = update_any, or update_own on your own article.
$__aid = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
if ($__aid) {
    $__q = db()->prepare('SELECT author_user_id FROM articles WHERE id = ?'); $__q->execute([$__aid]);
    $__owner = $__q->fetchColumn();
    if ($__owner !== false) requireCanOwnOrAny('articles.update', $__owner !== null ? (int)$__owner : null);
} else {
    requireCan('articles.create');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
$article = ['id' => 0, 'slug' => '', 'tag' => 'Topic', 'tag_ar' => '', 'icon' => 'standard', 'image_url' => '', 'title' => '', 'title_ar' => '', 'excerpt' => '', 'excerpt_ar' => '',
    'intro' => '', 'intro_ar' => '', 'why_text' => '', 'why_text_ar' => '', 'physical_text' => '', 'physio_text' => '', 'psycho_text' => '',
    'formula_text' => '', 'formula_note' => '', 'simulator_url' => '',
    'simulator_label' => '', 'markdown_path' => '', 'markdown_path_ar' => '', 'is_published' => 0, 'sort_order' => 0];

if ($id) {
    $stmt = db()->prepare('SELECT * FROM articles WHERE id = ?');
    $stmt->execute([$id]);
    $found = $stmt->fetch();
    if (!$found) { redirect('articles.php'); }
    $article = $found;
}

// When the body lives in the Markdown file, the public page ignores the old body fields, so they are not edited here.
$isMd = !$id || trim(articleMarkdownContent($article)) !== ''; // a new article gets its body from Article Creator
$customIntro = $isMd && trim((string)$article['intro']) !== '' && trim((string)$article['intro']) !== trim((string)$article['excerpt']);
$canCat = can('articles.categorize');
$catList = $canCat ? categoriesList(false) : [];
$curCats = ($canCat && $id) ? array_map(fn($c) => (int)$c['id'], taxArticleCategories($id)) : [];
$maxCats = settingInt('categories.max_per_article', 1);

$errors = [];
$notifiedCount = null;

// Related articles (migration_018). Existing links, in the editor's order; a POST may override this below.
$linksEnabled = articleLinksTableExists();
$relatedIds = ($linksEnabled && $id) ? array_map('intval', array_column(getRelatedArticles($id, false), 'id')) : [];
$relatedSubmitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_image') {
    csrfCheck();
    if ($id && !empty($article['image_url'])) {
        mediaUnlinkLocal($article['image_url']);
        db()->prepare('UPDATE articles SET image_url = NULL WHERE id = ?')->execute([$id]);
        $article['image_url'] = null;
    }
    redirect('article_edit.php?id=' . $id . '&saved=1');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'notify_subscribers') {
    csrfCheck();
    requireCan('articles.notify_subscribers');
    if ($id && $article['is_published']) {
        $notifiedCount = notifySubscribers($article);
        $article['notified_at'] = date('Y-m-d H:i:s');
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();

    $article['title']           = trim($_POST['title'] ?? '');
    $article['title_ar']        = trim($_POST['title_ar'] ?? '');
    $article['tag']             = trim($_POST['tag'] ?? 'Topic');
    $article['tag_ar']          = trim($_POST['tag_ar'] ?? '');
    $article['icon']            = trim($_POST['icon'] ?? 'standard');
    $article['image_url']       = trim($_POST['image_url'] ?? '') ?: null;
    $article['excerpt']         = trim($_POST['excerpt'] ?? '');
    $article['excerpt_ar']      = trim($_POST['excerpt_ar'] ?? '');
    $article['intro']           = $isMd ? $article['excerpt'] : trim($_POST['intro'] ?? '');
    $article['intro_ar']        = $isMd ? $article['excerpt_ar'] : trim($_POST['intro_ar'] ?? '');
    if (!$isMd) {
        $article['why_text']    = trim($_POST['why_text'] ?? '');
        $article['why_text_ar'] = trim($_POST['why_text_ar'] ?? '');
    }
    // Same rule as the Details panel in Article Creator: publishing needs articles.publish.
    $article['is_published']      = $id ? (int)$article['is_published'] : 0;
    if (can('articles.publish') && isset($_POST['pub_submitted'])) $article['is_published'] = empty($_POST['is_published']) ? 0 : 1;
    // Order is set in the Articles table (a new article starts at the top).
    $slugInput                    = trim($_POST['slug'] ?? '');
    $article['slug']              = $slugInput !== '' ? slugify($slugInput) : slugify($article['title']);

    if ($article['title'] === '')      $errors[] = 'English Title is required.';
    if ($article['title_ar'] === '')   $errors[] = 'Arabic Title is required (both EN and AR versions are required).';
    if ($article['excerpt'] === '')    $errors[] = 'English Excerpt is required.';
    if ($article['excerpt_ar'] === '') $errors[] = 'Arabic Excerpt is required (both EN and AR versions are required).';
    if ($article['intro'] === '' && !$isMd) $errors[] = 'English Intro is required.';
    if ($article['slug'] === '')       $errors[] = 'Slug could not be generated — add a title or a manual slug.';
    if ($article['slug'] !== '' && isUuidV4($article['slug'])) $errors[] = 'The slug cannot look like a UUID (it would clash with /a/{uuid} links). Use a readable slug.';

    // Optional / required Markdown uploads for EN and AR versions.
    $mdEnUploaded = !empty($_FILES['markdown_en']['name']) && (int)($_FILES['markdown_en']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $mdArUploaded = !empty($_FILES['markdown_ar']['name']) && (int)($_FILES['markdown_ar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $mdEnTmp = null; $mdArTmp = null;
    if ($mdEnUploaded) {
        $ext = strtolower(pathinfo((string)$_FILES['markdown_en']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['md', 'markdown', 'txt'], true)) $errors[] = 'English article file must be a .md / .markdown / .txt file.';
        elseif ((int)$_FILES['markdown_en']['error'] !== UPLOAD_ERR_OK) $errors[] = 'English article file upload failed.';
        else $mdEnTmp = (string)$_FILES['markdown_en']['tmp_name'];
    }
    if ($mdArUploaded) {
        $ext = strtolower(pathinfo((string)$_FILES['markdown_ar']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['md', 'markdown', 'txt'], true)) $errors[] = 'Arabic article file must be a .md / .markdown / .txt file.';
        elseif ((int)$_FILES['markdown_ar']['error'] !== UPLOAD_ERR_OK) $errors[] = 'Arabic article file upload failed.';
        else $mdArTmp = (string)$_FILES['markdown_ar']['tmp_name'];
    }
    // Enforce uploading BOTH EN & AR markdown files when creating a new article.
    if (!$id && (!$mdEnTmp || !$mdArTmp)) {
        $errors[] = 'You must upload both the English (.md) and Arabic (.md) article files when creating a new article.';
    }
    // When editing an existing article, require uploading the missing language if one is uploaded without the other.
    if ($id && (($mdEnTmp && !$mdArTmp && empty($article['markdown_path_ar'])) || ($mdArTmp && !$mdEnTmp && empty($article['markdown_path'])))) {
        $errors[] = 'Please upload both English and Arabic article (.md) files so both language versions exist.';
    }

    $relatedSubmitted = $linksEnabled && isset($_POST['related_submitted']);
    if ($relatedSubmitted) {
        $relatedIds = relatedIdsFromInput($_POST['related_ids'] ?? []);
        try {
            validateRelatedIds(db(), $relatedIds, $id);
        } catch (InvalidArgumentException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors && !empty($_FILES['image']['name']) && (int)($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $uploaded = saveUpload('image', 'articles');
            if ($uploaded) {
                if (!empty($article['image_url']) && $article['image_url'] !== $uploaded) {
                    mediaUnlinkLocal($article['image_url']);
                }
                $article['image_url'] = $uploaded;
            }
        } catch (Throwable $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors) {
        $pdo = db();
        $isNew = !$id;
        $pdo->beginTransaction();
        try {
            if ($id) {
                $stmt = $pdo->prepare('UPDATE articles SET slug=?, tag=?, tag_ar=?, icon=?, image_url=?, title=?, title_ar=?, excerpt=?, excerpt_ar=?, intro=?, intro_ar=?, why_text=?, why_text_ar=?, physical_text=?, physio_text=?, psycho_text=?, formula_text=?, formula_note=?, simulator_url=?, simulator_label=?, is_published=?, sort_order=? WHERE id=?');
                $stmt->execute([$article['slug'], $article['tag'], $article['tag_ar'] ?: null, $article['icon'], $article['image_url'], $article['title'], $article['title_ar'], $article['excerpt'], $article['excerpt_ar'],
                    $article['intro'], $article['intro_ar'] ?: null, $article['why_text'], $article['why_text_ar'] ?: null, $article['physical_text'], $article['physio_text'], $article['psycho_text'],
                    $article['formula_text'], $article['formula_note'], $article['simulator_url'], $article['simulator_label'],
                    $article['is_published'], $article['sort_order'], $id]);
            } else {
                $withUuid = articleUuidColumnExists(); // public UUID, set once on create (never in the UPDATE)
                $stmt = $pdo->prepare('INSERT INTO articles (' . ($withUuid ? 'uuid, ' : '') . 'slug, tag, tag_ar, icon, image_url, title, title_ar, excerpt, excerpt_ar, intro, intro_ar, why_text, why_text_ar, physical_text, physio_text, psycho_text, formula_text, formula_note, simulator_url, simulator_label, is_published, sort_order) VALUES (' . ($withUuid ? '?,' : '') . '?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute(array_merge($withUuid ? [newUuidV4()] : [], [$article['slug'], $article['tag'], $article['tag_ar'] ?: null, $article['icon'], $article['image_url'], $article['title'], $article['title_ar'], $article['excerpt'], $article['excerpt_ar'],
                    $article['intro'], $article['intro_ar'] ?: null, $article['why_text'], $article['why_text_ar'] ?: null, $article['physical_text'], $article['physio_text'], $article['psycho_text'],
                    $article['formula_text'], $article['formula_note'], $article['simulator_url'], $article['simulator_label'],
                    $article['is_published'], $article['sort_order']]));
                $id = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE articles SET author_user_id = ? WHERE id = ? AND author_user_id IS NULL')->execute([currentUserId(), $id]);
            }

            // Save uploaded EN and AR markdown files under art/articles/
            $mdDir = dirname(__DIR__) . '/art/articles';
            if (($mdEnTmp || $mdArTmp) && !is_dir($mdDir)) {
                @mkdir($mdDir, 0775, true);
            }
            if ($mdEnTmp) {
                $enName = $article['slug'] . '-' . $id . '.md';
                $enContent = str_replace("\r\n", "\n", (string)file_get_contents($mdEnTmp));
                if (file_put_contents($mdDir . '/' . $enName, $enContent) === false) {
                    throw new RuntimeException('Could not save English Markdown file.');
                }
                $pdo->prepare('UPDATE articles SET markdown_path = ? WHERE id = ?')->execute(['art/articles/' . $enName, $id]);
            }
            if ($mdArTmp) {
                $arName = $article['slug'] . '-' . $id . '-ar.md';
                $arContent = ltrim(str_replace("\r\n", "\n", (string)file_get_contents($mdArTmp)));
                if (!preg_match('/^<!--\s*dir:\s*rtl\s*-->/i', $arContent)) {
                    $arContent = "<!-- dir: rtl -->\n\n" . $arContent;
                }
                if (file_put_contents($mdDir . '/' . $arName, $arContent) === false) {
                    throw new RuntimeException('Could not save Arabic Markdown file.');
                }
                $pdo->prepare('UPDATE articles SET markdown_path_ar = ? WHERE id = ?')->execute(['art/articles/' . $arName, $id]);
            }

            // Two-way related links are saved in the same transaction as the article
            // (for a brand-new article $id is the lastInsertId() from above).
            if ($relatedSubmitted) {
                setArticleRelations($pdo, $id, $relatedIds);
            }

            $pdo->commit();
            taxApplyPrimaryTag((int)$id, (string)$article['tag']);   // keep the tags table in step with this single box
            if ($canCat && isset($_POST['cats_submitted'])) {
                $r = articleSetCategories((int)currentUserId(), (int)$id, (array)($_POST['cats'] ?? []));
                if (!$r['ok']) redirect('article_edit.php?id=' . (int)$id . '&caterr=' . rawurlencode($r['error']));
            }
            redirect('articles.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($isNew) $id = 0; // the insert was rolled back: don't show the "edit existing" boxes
            $errors[] = 'Save failed: ' . $ex->getMessage();
        }
    }
}

$icons = ['cri','cct','lux','lumens','ugr','flicker','uniformity','melanopic','vertical','exposure','standard','compare','xr','lux2','school','dialux'];

$relatedChoices = [];
if ($linksEnabled) {
    $stmt = db()->prepare('SELECT id, title, slug, is_published FROM articles WHERE id <> ? ORDER BY title ASC');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll() as $row) {
        $relatedChoices[] = ['id' => (int)$row['id'], 'title' => (string)$row['title'], 'slug' => (string)$row['slug'], 'published' => (bool)$row['is_published']];
    }
}

$pageTitle = $id ? 'Edit Article' : 'New Article';
$activeNav = 'articles';
include __DIR__ . '/partials_header.php';
?>

<?php foreach ($errors as $err): ?><div class="alert"><?= e($err) ?></div><?php endforeach; ?>
<?php if (!empty($_GET['caterr']) && is_string($_GET['caterr'])): ?><div class="alert">Article saved, but not the categories: <?= e($_GET['caterr']) ?></div><?php endif; ?>
<?php if (isset($_GET['saved'])): ?><div class="alert-ok">Saved.</div><?php endif; ?>
<?php if ($notifiedCount !== null): ?><div class="alert-ok">Sent to <?= (int)$notifiedCount ?> subscriber<?= $notifiedCount === 1 ? '' : 's' ?>.</div><?php endif; ?>
<?php if ($id):
    $__artRef = !empty($article['uuid']) ? 'article=' . e($article['uuid']) : 'article_id=' . (int)$id;
?>
<div class="notify-box">
  <div>
    <strong>Article content (EN &amp; AR)</strong>
    <p class="hint" style="margin:2px 0 0;">Write or edit both the English and Arabic article bodies in Article Creator, or upload <code>.md</code> files below.</p>
  </div>
  <div style="display:flex;gap:8px;flex-wrap:wrap;">
    <a class="btn-secondary" href="art/?<?= $__artRef ?>&amp;lang=en"><?= adminIcon('editor', 14) ?> Edit EN Content</a>
    <a class="btn-primary" href="art/?<?= $__artRef ?>&amp;lang=ar"><?= adminIcon('editor', 14) ?> <?= !empty($article['markdown_path_ar']) ? 'Edit AR Content' : 'Add AR Content' ?></a>
  </div>
</div>
<?php endif; ?>
<?php if ($id): $articleUuid = (string)($article['uuid'] ?? ''); ?>
<div class="notify-box uuid-box">
  <div style="min-width:0;flex:1;">
    <strong>Permanent link (UUID)</strong>
    <?php if ($articleUuid !== ''): ?>
    <p class="hint" style="margin:2px 0 8px;">Never changes, even if the slug does. Opens the article only while it is published. Visitors are redirected to the normal article URL.</p>
    <div class="uuid-row">
      <input type="text" id="uuidLink" value="<?= e(articleUuidPermalink($articleUuid)) ?>" readonly aria-label="Permanent article link">
      <button type="button" class="btn-secondary" id="uuidCopy">Copy link</button>
    </div>
    <p class="hint uuid-raw" style="margin:6px 0 0;">UUID: <code><?= e($articleUuid) ?></code></p>
    <?php else: ?>
    <p class="hint" style="margin:2px 0 0;">No UUID yet. Run <code>db/migration_017_article_uuid.sql</code> and then <code>php db/backfill_article_uuids.php</code>.</p>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($id && $article['is_published']): ?>
<div class="notify-box">
  <div>
    <strong>Subscriber email</strong>
    <p class="hint" style="margin:2px 0 0;">
      <?= !empty($article['notified_at']) ? 'Notified subscribers on ' . e(date('M j, Y g:ia', strtotime($article['notified_at']))) . '.' : 'Subscribers haven\'t been emailed about this article yet.' ?>
    </p>
  </div>
  <form method="post" onsubmit="return confirm('Email every subscribed user about this article now?');">
    <input type="hidden" name="id" value="<?= (int)$article['id'] ?>">
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
    <input type="hidden" name="action" value="notify_subscribers">
    <button type="submit" class="btn-secondary"><?= !empty($article['notified_at']) ? 'Notify Again' : 'Notify Subscribers' ?></button>
  </form>
</div>
<?php endif; ?>

<form method="post" class="admin-form" enctype="multipart/form-data">
  <input type="hidden" name="id" value="<?= (int)$article['id'] ?>">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">

  <div class="form-grid-2">
    <label>Title (English) <span style="color:var(--sc-red);">*</span>
      <input type="text" name="title" value="<?= e($article['title']) ?>" required>
    </label>
    <label>Title (Arabic / العربية) <span style="color:var(--sc-red);">*</span>
      <input type="text" name="title_ar" dir="rtl" value="<?= e($article['title_ar'] ?? '') ?>" required placeholder="عنوان المقال بالعربية">
    </label>
  </div>

  <div class="form-grid-2">
    <label>Slug <span class="hint">(leave blank to auto-generate)</span>
      <input type="text" name="slug" value="<?= e($article['slug']) ?>" placeholder="e.g. cri">
    </label>
    <div class="form-grid-2" style="gap:10px;">
      <label>Tag / topic (EN)
        <input type="text" name="tag" value="<?= e($article['tag']) ?>">
      </label>
      <label>Tag / topic (AR)
        <input type="text" name="tag_ar" dir="rtl" value="<?= e($article['tag_ar'] ?? '') ?>" placeholder="موضوع">
      </label>
    </div>
  </div>

  <div class="form-grid-2">
    <label>Excerpt (English) <span class="hint">(short summary on card)</span> <span style="color:var(--sc-red);">*</span>
      <textarea name="excerpt" rows="3" required><?= e($article['excerpt']) ?></textarea>
    </label>
    <label>Excerpt (Arabic / الملخص بالعربية) <span style="color:var(--sc-red);">*</span>
      <textarea name="excerpt_ar" dir="rtl" rows="3" required placeholder="ملخص قصير يظهر في بطاقة المقال"><?= e($article['excerpt_ar'] ?? '') ?></textarea>
    </label>
  </div>

  <div class="cover-editor" style="margin:14px 0;">
    <strong>Bilingual Article Files (English &amp; Arabic)</strong>
    <p class="hint" style="margin:4px 0 12px;">Both versions must be uploaded for every article (<code>.md</code>, <code>.markdown</code>, or <code>.txt</code>). The Arabic file is automatically marked RTL.</p>
    <div class="form-grid-2">
      <label>English Article File (.md)<?= !$id ? ' <span style="color:var(--sc-red);">*</span>' : '' ?>
        <input type="file" name="markdown_en" accept=".md,.markdown,.txt"<?= !$id ? ' required' : '' ?>>
        <?php if (!empty($article['markdown_path'])): ?><span class="status-pill status-pill-ok" style="margin-top:6px;">Uploaded: <code><?= e(basename($article['markdown_path'])) ?></code></span><?php endif; ?>
      </label>
      <label>Arabic Article File (.md / العربية)<?= !$id ? ' <span style="color:var(--sc-red);">*</span>' : '' ?>
        <input type="file" name="markdown_ar" accept=".md,.markdown,.txt"<?= !$id ? ' required' : '' ?>>
        <?php if (!empty($article['markdown_path_ar'])): ?><span class="status-pill status-pill-ok" style="margin-top:6px;">Uploaded: <code><?= e(basename($article['markdown_path_ar'])) ?></code></span><?php else: ?><span class="status-pill status-pill-warn" style="margin-top:6px;">Not uploaded yet</span><?php endif; ?>
      </label>
    </div>
  </div>

  <?php if ($canCat && $catList): ?>
  <div>
    <strong>Categories</strong> <span class="hint">(the pills on the article card<?= $maxCats > 1 ? ', up to ' . $maxCats : '' ?>)</span>
    <input type="hidden" name="cats_submitted" value="1">
    <div class="tax-cat-list">
      <?php foreach ($catList as $c): $cid = (int)$c['id']; $on = in_array($cid, $curCats, true);
          if (!(int)$c['is_active'] && !$on) continue; ?>
      <label class="sub-cat-pill">
        <input type="<?= $maxCats > 1 || count($curCats) > 1 ? 'checkbox' : 'radio' ?>" name="cats[]" value="<?= $cid ?>" <?= $on ? 'checked' : '' ?> <?= !$on && !categoryAllowedForUser((int)currentUserId(), $cid) ? 'disabled' : '' ?>>
        <?= e($c['name']) ?>
      </label>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if (can('articles.publish')): ?>
  <input type="hidden" name="pub_submitted" value="1">
  <label class="checkbox-row"><input type="checkbox" name="is_published" value="1" <?= !empty($article['is_published']) ? 'checked' : '' ?>> Published (visible on the public site)</label>
  <?php else: ?>
  <p class="hint">Status: <?= !empty($article['is_published']) ? 'Published' : 'Hidden (draft)' ?>. Changing it needs the publish permission.</p>
  <?php endif; ?>

  <details style="margin:16px 0;">
    <summary style="cursor:pointer;"><strong>More options</strong> <span class="hint">(cover image, related articles, fallback icon)</span></summary>
  <div class="cover-editor">
    <input type="hidden" name="image_url" value="<?= e($article['image_url'] ?? '') ?>">
    <label>Cover image <span class="hint">(card + article header — JPG, PNG, WEBP, or SVG)</span>
      <input type="file" name="image" data-crop="1600x1000" accept=".jpg,.jpeg,.png,.webp,.svg,image/jpeg,image/png,image/webp,image/svg+xml">
    </label>
    <?php if (!empty($article['image_url'])): ?>
    <div class="cover-preview-wrap">
      <img class="cover-preview" src="<?= e(mediaSrc($article['image_url'])) ?>" alt="">
      <button type="submit" name="action" value="delete_image" class="btn-secondary" formnovalidate onclick="return confirm('Remove this cover image?');">Delete image</button>
    </div>
    <?php else: ?>
    <p class="hint">No cover yet — the fallback icon below is used until you upload one.</p>
    <?php endif; ?>
  </div>

    <label>Fallback icon <span class="hint">(only used while there is no cover image)</span>
      <select name="icon">
        <?php foreach ($icons as $ic): ?>
          <option value="<?= e($ic) ?>" <?= $article['icon'] === $ic ? 'selected' : '' ?>><?= e($ic) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  <?php if ($linksEnabled): ?>
  <div class="related-panel" id="relatedPanel" data-max="<?= ARTICLE_RELATED_MAX ?>">
    <div class="related-panel-head">
      <strong>Related articles</strong>
      <span class="hint" id="relatedCount"></span>
    </div>
    <p class="hint" style="margin:2px 0 10px;">Shown to readers after the article body. Up to <?= ARTICLE_RELATED_MAX ?>. Links are two-way: attaching B here also attaches this article to B. Drafts are marked and stay hidden from visitors.</p>
    <input type="hidden" name="related_submitted" value="1">
    <ul class="related-chips" id="relatedChips" aria-label="Selected related articles"></ul>
    <div id="relatedInputs"></div>
    <div class="related-search">
      <input type="search" id="relatedSearch" placeholder="Search articles by title or slug…" autocomplete="off" aria-label="Search articles to attach">
      <ul class="related-results" id="relatedResults" hidden></ul>
    </div>
    <script type="application/json" id="relatedData"><?= json_encode(['choices' => $relatedChoices, 'selected' => array_values($relatedIds)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
  </div>
  <?php else: ?>
  <p class="hint">Related articles are not enabled yet: run <code>db/migration_018_article_links.sql</code>.</p>
  <?php endif; ?>

  </details>

  <?php if (!$isMd): ?>
  <div class="form-grid-2">
    <label>Intro (English) <span class="hint">(main definition paragraph)</span>
      <textarea name="intro" rows="4" required><?= e($article['intro']) ?></textarea>
    </label>
    <label>Intro (Arabic / العربية)
      <textarea name="intro_ar" dir="rtl" rows="4"><?= e($article['intro_ar'] ?? '') ?></textarea>
    </label>
  </div>
  <div class="form-grid-2">
    <label>Why it matters (English)
      <textarea name="why_text" rows="3"><?= e($article['why_text']) ?></textarea>
    </label>
    <label>Why it matters (Arabic / العربية)
      <textarea name="why_text_ar" dir="rtl" rows="3"><?= e($article['why_text_ar'] ?? '') ?></textarea>
    </label>
  </div>
  <?php endif; ?>

  <div class="form-actions">
    <button type="submit" class="btn-primary">Save Article</button>
    <a href="articles" class="btn-secondary">Cancel</a>
  </div>
</form>

<script>
(function () {
  const btn = document.getElementById('uuidCopy'), input = document.getElementById('uuidLink');
  if (!btn || !input) return;
  btn.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(input.value); }
    catch (e) { input.select(); document.execCommand('copy'); }
    const t = btn.textContent; btn.textContent = 'Copied'; setTimeout(() => { btn.textContent = t; }, 1500);
  });
})();
</script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script src="assets/sc-crop.js?v=<?= (int)@filemtime(__DIR__ . '/assets/sc-crop.js') ?>"></script>
<?php include __DIR__ . '/partials_footer.php'; ?>
