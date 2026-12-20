<?php
/**
 * Shared Markdown editor field for community pages.
 * Usage: include_once this file, then  scRenderMdEditor('body', $value, 'topic-new');
 */
require_once __DIR__ . '/../includes/auth_user.php';

function scRenderMdEditor(string $name, string $value, string $draftKey, int $maxLen = 50000, string $placeholder = 'Write here. Use the toolbar, or type Markdown…'): void
{
    static $assetsPrinted = false;
    if (!$assetsPrinted) {
        $assetsPrinted = true;
        echo '<link rel="stylesheet" href="assets/css/sc-md-editor.css?v=' . (int)@filemtime(__DIR__ . '/assets/css/sc-md-editor.css') . '">' . "\n";
        echo '<script src="assets/js/sc-md-editor.js?v=' . (int)@filemtime(__DIR__ . '/assets/js/sc-md-editor.js') . '" defer></script>' . "\n";
    }
    ?>
<div class="scmd" data-scmd
     data-upload-url="<?= e(appUrl('upload_image.php')) ?>"
     data-uploads-base="<?= e(appUrl('uploads/')) ?>"
     data-csrf="<?= e(userCsrfToken()) ?>"
     data-draft-key="<?= e($draftKey) ?>"
     data-maxlen="<?= (int)$maxLen ?>">
  <textarea name="<?= e($name) ?>" rows="18" placeholder="<?= e($placeholder) ?>" spellcheck="true"><?= e($value) ?></textarea>
</div>
<noscript><p class="hint">JavaScript is needed for the toolbar and image upload; you can still type Markdown directly.</p></noscript>
<?php
}
