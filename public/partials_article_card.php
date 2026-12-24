<?php
/**
 * @var array $a  the article row (must have slug, tag, icon, image_url, title, excerpt)
 * Renders one card. Include this inside a foreach — it uses $a directly
 * so callers don't need to build a string and echo it.
 */
$hasCover = !empty($a['image_url']);
$cardTitle   = localizedField($a, 'title');
$cardExcerpt = localizedField($a, 'excerpt');
$cardTag     = localizedField($a, 'tag');
?>
<div class="article-card<?= $hasCover ? '' : ' no-cover' ?>">
  <?php if ($hasCover): ?>
    <div class="card-banner"><span class="card-tag"><?= e($cardTag) ?></span><?= mediaTag($a['image_url'], $a['icon'], $cardTitle, 'card-banner-img') ?></div>
  <?php else: ?>
    <div class="card-banner card-banner-typographic"><span class="card-tag"><?= e($cardTag) ?></span><span class="card-banner-glyph"><?= iconSvg($a['icon']) ?></span></div>
  <?php endif; ?>
  <div class="card-body">
    <?php if (!empty($a['categories'])): ?>
      <div class="cat-pills"><?php foreach ($a['categories'] as $c): ?><a class="cat-pill" href="<?= e('articles?' . http_build_query(['category' => $c['slug']])) ?>"><?= e($c['name']) ?></a><?php endforeach; ?></div>
    <?php endif; ?>
    <h3><?= e($cardTitle) ?></h3>
    <p><?= e($cardExcerpt) ?></p>
    <div class="card-meta"><?php renderViewCount((int)($a['view_count'] ?? 0), true); ?></div>
    <a class="read-more" href="<?= e(articleUrl($a['slug'])) ?>"><?= e(t('articles.read_more')) ?></a>
    <?php renderShareBar(articlePermalink($a['slug']), $cardTitle, (string)(localizedField($a, 'intro') ?: $cardExcerpt), true, 'article', (string)$a['slug']); ?>
  </div>
</div>
