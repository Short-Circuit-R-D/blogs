<?php
/**
 * Related articles — compact rows shown after the article body, before Previous / Next.
 * Expects: $relatedArticles (published only, from getRelatedArticles) and $articleIsRtl.
 * Hidden when empty. Brand: Anton headline, Poppins body, IBM Plex Sans Arabic for RTL (SCbrand).
 */
if (empty($relatedArticles)) {
    return;
}
$rtl = !empty($articleIsRtl);
?>
<section class="related-articles<?= $rtl ? ' related-articles-rtl' : '' ?>" id="related-articles" aria-labelledby="related-articles-title"<?= $rtl ? ' dir="rtl" lang="ar"' : '' ?>>
  <p class="section-label"><?= $rtl ? 'اقرأ أيضاً' : 'Keep reading' ?></p>
  <h2 class="related-articles-title" id="related-articles-title"><?= $rtl ? 'مقالات ذات صلة' : 'Related articles' ?></h2>
  <ul class="related-list">
    <?php foreach ($relatedArticles as $r):
      $thumb = !empty($r['article_cover_url']) ? $r['article_cover_url'] : ($r['image_url'] ?? '');
    ?>
    <li>
      <a class="related-item" href="<?= e(articleUrl($r['slug'])) ?>">
        <?php if ($thumb): ?>
        <img class="related-thumb" src="<?= e(mediaSrc($thumb)) ?>" alt="" loading="lazy" width="96" height="64">
        <?php endif; ?>
        <span class="related-text">
          <?php if (!empty($r['tag'])): ?><span class="related-tag"><?= e(localizedField($r, 'tag')) ?></span><?php endif; ?>
          <strong class="related-title"><?= e(localizedField($r, 'title')) ?></strong>
          <?php if (!empty($r['excerpt'])): ?><span class="related-excerpt"><?= e(localizedField($r, 'excerpt')) ?></span><?php endif; ?>
        </span>
        <span class="related-arrow" aria-hidden="true"><?= $rtl ? '←' : '→' ?></span>
      </a>
    </li>
    <?php endforeach; ?>
  </ul>
</section>
