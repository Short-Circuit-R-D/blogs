<?php
/**
 * Category filter chips with article counts. Keeps the search words and topic when switching category.
 * @var array  $categories     from publicCategories()
 * @var string $category       currently selected category slug, '' = all
 * @var string $q, $topic      current search / topic
 * @var string $basePath       e.g. 'articles'
 * @var array  $extraChipParams optional extra params to keep (e.g. ['type' => 'articles'])
 */
$extraChipParams = $extraChipParams ?? [];
$catLink = fn(string $slug) => $basePath . '?' . http_build_query(array_filter($extraChipParams + ['q' => $q, 'topic' => $topic, 'category' => $slug]));
if (!empty($categories)): ?>
<div class="topic-chip-row cat-chip-row" aria-label="Filter by category">
  <a class="topic-chip cat-chip<?= $category === '' ? ' active' : '' ?>" href="<?= e($catLink('')) ?>">All Categories</a>
  <?php foreach ($categories as $c): ?>
    <a class="topic-chip cat-chip<?= $category === $c['slug'] ? ' active' : '' ?>" href="<?= e($catLink($c['slug'])) ?>"><?= e($c['name']) ?> <span class="cat-count"><?= (int)$c['article_count'] ?></span></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
