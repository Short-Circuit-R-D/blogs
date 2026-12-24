<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
if (!can('articles.manage_images') && !can('articles.update_any')) {
    permDeny('articles.manage_images');
}

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = db()->prepare('SELECT id, title, image_url, article_cover_url FROM articles WHERE id = ?');
$stmt->execute([$id]);
$article = $stmt->fetch();
if (!$article) redirect('articles.php');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    foreach (['main_image' => 'image_url', 'article_cover' => 'article_cover_url'] as $field => $column) {
        if ((int)($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        try {
            $uploaded = saveUpload($field, 'articles');
            if ($uploaded) {
                $old = (string)($article[$column] ?? '');
                db()->prepare('UPDATE articles SET ' . $column . ' = ? WHERE id = ?')->execute([$uploaded, $id]);
                if ($old !== '' && $old !== $uploaded) mediaUnlinkLocal($old);
                $article[$column] = $uploaded;
            }
        } catch (Throwable $error) { $errors[] = $error->getMessage(); }
    }
    if (!$errors) redirect('article_images.php?id=' . $id . '&saved=1');
}

$pageTitle = 'Article Images';
$activeNav = 'articles';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub">Upload separate images for “<?= e($article['title']) ?>”. The main image is shown on article listings; the article cover is shown in the article header.</p>
<?php foreach ($errors as $error): ?><div class="alert"><?= e($error) ?></div><?php endforeach; ?>
<?php if (isset($_GET['saved'])): ?><div class="alert-ok">Images saved.</div><?php endif; ?>

<form method="post" enctype="multipart/form-data" class="admin-form">
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">
  <div class="form-grid-2">
    <section class="cover-editor">
      <label>Main image <span class="hint">(used on the main Articles page)</span>
        <input type="file" name="main_image" data-crop="1600x1000" accept=".jpg,.jpeg,.png,.webp,.svg,image/jpeg,image/png,image/webp,image/svg+xml">
      </label>
      <?php if (!empty($article['image_url'])): ?><img class="cover-preview" src="<?= e(mediaSrc($article['image_url'])) ?>" alt="Current main image" style="width:100%;max-width:420px;height:auto;aspect-ratio:16/10"><?php endif; ?>
    </section>
    <section class="cover-editor">
      <label>Article cover <span class="hint">(used at the top of the article page)</span>
        <input type="file" name="article_cover" data-crop="1920x480" accept=".jpg,.jpeg,.png,.webp,.svg,image/jpeg,image/png,image/webp,image/svg+xml">
      </label>
      <?php if (!empty($article['article_cover_url'])): ?><img class="cover-preview" src="<?= e(mediaSrc($article['article_cover_url'])) ?>" alt="Current article cover" style="width:100%;max-width:420px;height:auto;aspect-ratio:4/1"><?php endif; ?>
    </section>
  </div>
  <div class="form-actions"><a href="articles" class="btn-secondary">Back</a><button type="submit" class="btn-primary">Upload images</button></div>
</form>
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script src="assets/sc-crop.js?v=<?= (int)@filemtime(__DIR__ . '/assets/sc-crop.js') ?>"></script>
<?php include __DIR__ . '/partials_footer.php'; ?>
