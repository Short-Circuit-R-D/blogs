<?php
require_once __DIR__ . '/../includes/auth_user.php';

$showHero        = settingBool('home.show_hero', true);
$showLatest      = settingBool('home.show_latest', true);
$showCategories  = settingBool('home.show_categories', true);
$showStandards   = settingBool('home.show_standards', true);
$showTerminology = settingBool('home.show_terminology', true);
$showTools       = settingBool('home.show_tools', true);
$showEvents      = settingBool('home.show_events', true);

$articles  = db()->query('SELECT * FROM articles WHERE is_published = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$standards = $showStandards ? db()->query('SELECT * FROM standards WHERE is_published = 1 ORDER BY sort_order ASC, id ASC')->fetchAll() : [];
$terms     = ($showStandards && $showTerminology) ? db()->query('SELECT * FROM standard_terms WHERE is_published = 1 ORDER BY sort_order ASC, id ASC')->fetchAll() : [];
$categoryCards = $showCategories ? categoryOverview(2) : [];
$tools     = $showTools ? db()->query('SELECT * FROM tools WHERE is_published = 1 ORDER BY sort_order ASC, id ASC')->fetchAll() : [];
$topics    = $showHero ? getArticleTopics() : [];

// Enriched articles (with categories attached) for the Hero Spotlight and Latest Articles grid.
$enriched = paginateArticles('', 1, 7)['rows'];
$spotlight = null;
foreach ($enriched as $row) {
    if (!empty($row['image_url'])) { $spotlight = $row; break; }
}
if (!$spotlight && $enriched) {
    $spotlight = $enriched[0];
}
$featuredArticles = [];
foreach ($enriched as $row) {
    if ($spotlight && (int)$row['id'] === (int)$spotlight['id'] && count($enriched) > 6) continue;
    $featuredArticles[] = $row;
    if (count($featuredArticles) >= 6) break;
}

$events = $showEvents ? db()->query('SELECT * FROM events WHERE is_published = 1 ORDER BY sort_order ASC, id ASC')->fetchAll() : [];
$eventImages = [];
if ($events) {
    $ids = array_column($events, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT * FROM event_images WHERE event_id IN ($in) ORDER BY sort_order ASC, id ASC");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $img) {
        $eventImages[$img['event_id']][] = $img;
    }
}

$pageTitle = 'Lighting Technical Data & Standards';
$pageDescription = 'Lighting technical data, CRI, CCT, lux, UGR, EN 12464-1, and design guides from Short Circuit Company.';
$pageCanonical = publicSiteUrl();
$pageJsonLd = [[
    '@type' => 'WebPage',
    '@id' => publicSiteUrl() . '#webpage',
    'url' => publicSiteUrl(),
    'name' => 'Lighting Technical Data & Standards Blog',
    'description' => $pageDescription,
    'isPartOf' => ['@id' => publicSiteUrl() . '#website'],
    'about' => ['@id' => publicSiteUrl() . '#organization'],
    'inLanguage' => currentLang(),
]];
include __DIR__ . '/partials_header.php';
?>

<?php if ($showHero): ?>
<!-- Split Hero + Featured Guide Spotlight -->
<section class="wrap home-hero">
  <div class="home-hero-grid">
    <div>
      <p class="home-eyebrow-pill"><?= e(t('home.eyebrow')) ?></p>
      <h1 class="headline"><?= e(t('home.headline_1')) ?> <span style="color:var(--sc-red);"><?= e(t('home.headline_2')) ?></span></h1>
      <p class="sub"><?= e(t('home.sub')) ?></p>

      <form method="get" action="articles" class="hero-search-form" role="search">
        <div class="search-input-pill hero-search-pill">
          <svg class="search-icon" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.8"/><path d="M21 21l-4.3-4.3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
          <input type="search" name="q" placeholder="<?= e(t('home.search_ph')) ?>" aria-label="<?= e(t('home.search_btn')) ?>">
        </div>
        <button type="submit" class="search-submit-btn"><?= e(t('home.search_btn')) ?></button>
      </form>

      <?php if ($topics): ?>
      <div class="home-topic-pills">
        <span class="home-topic-pills-label"><?= e(t('home.popular')) ?></span>
        <?php foreach (array_slice($topics, 0, 5) as $tp): ?>
          <a class="home-topic-chip" href="<?= e('articles?topic=' . rawurlencode($tp)) ?>"><?= e($tp) ?></a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="hero-actions" style="margin-bottom:0;">
        <a class="hero-cta" href="articles"><?= e(t('home.explore_all')) ?></a>
        <?php if (currentUser()): ?>
          <a class="hero-cta hero-cta-outline" href="account"><?= e(t('nav.my_account')) ?></a>
        <?php else: ?>
          <a class="hero-cta hero-cta-outline" href="subscribe"><?= e(t('nav.subscribe_free')) ?></a>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($spotlight):
        $spotTitle   = localizedField($spotlight, 'title');
        $spotExcerpt = localizedField($spotlight, 'excerpt');
        $spotTag     = localizedField($spotlight, 'tag');
    ?>
    <a class="hero-spotlight" href="<?= e(articleUrl($spotlight['slug'])) ?>">
      <div class="hero-spotlight-media">
        <span class="hero-spotlight-badge"><?= e(t('home.featured_guide')) ?></span>
        <span class="hero-spotlight-tag"><?= e($spotTag) ?></span>
        <?php if (!empty($spotlight['image_url'])): ?>
          <?= mediaTag($spotlight['image_url'], $spotlight['icon'], $spotTitle, '') ?>
        <?php else: ?>
          <span class="card-banner-glyph"><?= iconSvg($spotlight['icon']) ?></span>
        <?php endif; ?>
      </div>
      <div class="hero-spotlight-body">
        <h2><?= e($spotTitle) ?></h2>
        <p><?= e($spotExcerpt) ?></p>
        <div class="hero-spotlight-foot">
          <span><?= e(t('home.read_guide')) ?></span>
          <span><?= isRtl() ? '←' : '→' ?></span>
        </div>
      </div>
    </a>
    <?php endif; ?>
  </div>

  <!-- Quick KPI Navigation Ribbon -->
  <div class="hero-kpi-strip" aria-label="Reference overview">
    <?php if ($showLatest): ?>
    <a class="hero-kpi" href="#latest">
      <span class="hero-kpi-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
      </span>
      <span>
        <span class="hero-kpi-num" style="display:block;"><?= count($articles) ?></span>
        <span class="hero-kpi-label" style="display:block;"><?= e(t('home.kpi_articles')) ?></span>
      </span>
    </a>
    <?php endif; ?>
    <?php if ($showStandards): ?>
    <a class="hero-kpi" href="#standards">
      <span class="hero-kpi-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
      </span>
      <span>
        <span class="hero-kpi-num" style="display:block;"><?= count($standards) ?></span>
        <span class="hero-kpi-label" style="display:block;"><?= e(t('home.kpi_standards')) ?></span>
      </span>
    </a>
    <?php endif; ?>
    <?php if ($showTools): ?>
    <a class="hero-kpi" href="#tools">
      <span class="hero-kpi-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
      </span>
      <span>
        <span class="hero-kpi-num" style="display:block;"><?= count($tools) ?></span>
        <span class="hero-kpi-label" style="display:block;"><?= e(t('home.kpi_tools')) ?></span>
      </span>
    </a>
    <?php endif; ?>
    <?php if ($showEvents): ?>
    <a class="hero-kpi" href="#events">
      <span class="hero-kpi-icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
      </span>
      <span>
        <span class="hero-kpi-num" style="display:block;"><?= count($events) ?></span>
        <span class="hero-kpi-label" style="display:block;"><?= e(t('home.kpi_events')) ?></span>
      </span>
    </a>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<!-- Latest & Featured Technical Guides -->
<?php if ($showLatest && $featuredArticles): ?>
<section class="wrap section" id="latest">
  <p class="section-label"><?= e(t('home.latest_label')) ?></p>
  <div class="section-title-row">
    <h2 class="section-title"><?= e(t('home.latest_title')) ?></h2>
    <a class="view-all-link" href="articles"><?= e(sprintf(t('home.browse_all'), count($articles))) ?></a>
  </div>
  <p class="section-sub"><?= e(t('home.latest_sub')) ?></p>
  <div class="article-grid">
    <?php foreach ($featuredArticles as $a) { include __DIR__ . '/partials_article_card.php'; } ?>
  </div>
</section>
<?php endif; ?>

<!-- Browse by Category -->
<?php if ($showCategories): ?>
<section class="wrap section" id="categories">
  <p class="section-label"><?= e(t('home.cat_label')) ?></p>
  <div class="section-title-row">
    <h2 class="section-title"><?= e(t('home.cat_title')) ?></h2>
    <a class="view-all-link" href="articles"><?= e(t('home.cat_view_full')) ?></a>
  </div>
  <p class="section-sub"><?= e(t('home.cat_sub')) ?></p>
  <div class="category-grid">
    <?php foreach ($categoryCards as $c): ?>
    <a class="category-card" href="<?= e('articles?category=' . rawurlencode($c['slug'])) ?>">
      <span class="category-count"><?= e(sprintf((int)$c['article_count'] === 1 ? t('articles.count_one') : t('articles.count_many'), (int)$c['article_count'])) ?></span>
      <h3><?= e($c['name']) ?></h3>
      <?php if (trim((string)$c['description']) !== ''): ?><p class="category-desc"><?= e($c['description']) ?></p><?php endif; ?>
      <?php if (!empty($c['latest'])): ?>
      <ul class="category-latest">
        <?php foreach ($c['latest'] as $l): ?><li><?= e(localizedField($l, 'title')) ?></li><?php endforeach; ?>
      </ul>
      <?php endif; ?>
      <span class="category-go"><?= e(t('home.cat_view_arts')) ?></span>
    </a>
    <?php endforeach; ?>
    <a class="category-card category-card-all" href="articles">
      <span class="category-count"><?= e(sprintf(count($articles) === 1 ? t('articles.count_one') : t('articles.count_many'), count($articles))) ?></span>
      <h3><?= e(t('home.cat_all_title')) ?></h3>
      <p class="category-desc"><?= e(t('home.cat_all_desc')) ?></p>
      <span class="category-go"><?= e(t('home.cat_browse_all')) ?></span>
    </a>
  </div>
  <?php if (!$articles): ?><p class="empty-note"><?= e(t('home.no_articles')) ?></p><?php endif; ?>
</section>
<?php endif; ?>

<!-- Full-width High-Contrast Dark Standards & Terminology Band -->
<?php if ($showStandards): ?>
<section class="home-dark-band" id="standards">
  <div class="wrap">
    <p class="section-label"><?= e(t('home.std_label')) ?></p>
    <h2 class="section-title"><?= e(t('home.std_title')) ?></h2>
    <p class="section-sub"><?= e(t('home.std_sub')) ?></p>
    <div class="standards-grid">
      <?php foreach ($standards as $s): ?>
      <div class="standard-card">
        <p class="code"><?= e($s['code']) ?></p>
        <?php if ($s['region']): ?><p class="region"><?= e($s['region']) ?></p><?php endif; ?>
        <p><?= e($s['name']) ?> — <?= e($s['description']) ?></p>
        <?php if ($s['official_url']): ?><a class="standard-link" href="<?= e($s['official_url']) ?>" target="_blank" rel="noopener"><?= e(t('home.std_view')) ?></a><?php endif; ?>
      </div>
      <?php endforeach; ?>
      <?php if (!$standards): ?><p class="empty-note" style="color:#aaa;"><?= e(t('home.no_standards')) ?></p><?php endif; ?>
    </div>

    <?php if ($showTerminology && $terms): ?>
    <p class="section-label" style="margin-top:var(--space-2xl);"><?= e(t('home.term_label')) ?></p>
    <h2 class="section-title" style="font-size:26px;"><?= e(t('home.term_title')) ?></h2>
    <p class="section-sub"><?= e(t('home.term_sub')) ?></p>
    <div class="terms-table-wrap">
      <table class="terms-table">
        <thead><tr><th><?= e(t('home.term_param')) ?></th><th>EN 12464-1</th><th>ISO 8995-1 / CIE S 008</th><th>ANSI / IES</th><th>WELL v2</th></tr></thead>
        <tbody>
          <?php foreach ($terms as $t): ?>
          <tr>
            <td><?= e($t['parameter']) ?></td>
            <td><?= e($t['en_12464'] ?? '') ?></td>
            <td><?= e($t['iso_8995'] ?? '') ?></td>
            <td><?= e($t['ansi_ies'] ?? '') ?></td>
            <td><?= e($t['well_v2'] ?? '') ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<!-- Lighting Design Tools Bento Grid -->
<?php if ($showTools): ?>
<section class="wrap section" id="tools" style="border-top:none;">
  <p class="section-label"><?= e(t('home.tools_label')) ?></p>
  <h2 class="section-title"><?= e(t('home.tools_title')) ?></h2>
  <p class="section-sub"><?= e(t('home.tools_sub')) ?></p>
  <?php if ($tools): ?>
  <div class="tools-grid">
    <?php foreach ($tools as $t): ?>
    <article class="tool-card">
      <div class="tool-card-top">
        <div class="tool-card-icon"><?= mediaTag($t['image_url'] ?? null, $t['icon'], $t['name'], 'tool-icon-img') ?></div>
        <span class="tool-kind-pill <?= $t['is_external'] ? 'tool-kind-ext' : 'tool-kind-sc' ?>">
          <?= e($t['is_external'] ? t('home.tool_ext') : t('home.tool_sc')) ?>
        </span>
      </div>
      <h3><?= e($t['name']) ?></h3>
      <p><?= e($t['description']) ?></p>
      <?php if (!empty($t['url'])): ?>
      <div class="tool-card-foot">
        <a class="tool-link" href="<?= e($t['url']) ?>" target="_blank" rel="noopener"><?= e(t('home.tool_open')) ?></a>
      </div>
      <?php endif; ?>
    </article>
    <?php endforeach; ?>
  </div>
  <?php else: ?><p class="empty-note"><?= e(t('home.no_tools')) ?></p><?php endif; ?>
</section>
<?php endif; ?>

<!-- Events & Exhibitions -->
<?php if ($showEvents): ?>
<section class="wrap section" id="events">
  <p class="section-label"><?= e(t('home.events_label')) ?></p>
  <h2 class="section-title"><?= e(t('home.events_title')) ?></h2>
  <p class="section-sub"><?= e(t('home.events_sub')) ?></p>
  <?php if ($events): ?>
  <div id="eventsCarousel">
    <div class="carousel">
      <div class="carousel-track">
        <?php foreach ($events as $ev): ?>
        <div class="event-slide">
          <h3><?= e($ev['name']) ?></h3>
          <?php if ($ev['year']): ?><p class="event-year"><?= e((string)$ev['year']) ?></p><?php endif; ?>
          <?php if ($ev['description']): ?><p><?= e($ev['description']) ?></p><?php endif; ?>
          <div class="card-meta"><?php renderViewCount((int)($ev['view_count'] ?? 0), true); ?></div>
          <?php renderShareBar(eventPermalink((int)$ev['id']), $ev['name'], (string)($ev['description'] ?? ''), true, 'event', (string)$ev['id']); ?>
          <a class="read-more" href="<?= e(eventUrl((int)$ev['id'])) ?>" style="margin:0 0 14px;"><?= e(t('home.event_view')) ?></a>
          <div class="event-gallery">
            <?php if (!empty($eventImages[$ev['id']])): foreach ($eventImages[$ev['id']] as $img): ?>
              <img src="<?= e(uploadUrl($img['image_path'])) ?>" alt="<?= e($img['caption'] ?? $ev['name']) ?>" loading="lazy">
            <?php endforeach; else: ?>
              <div class="no-photos"><?= e(t('home.no_photos')) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="carousel-nav">
      <div class="dots"></div>
      <div class="carousel-arrows">
        <button class="arrow-btn prev-slide" aria-label="Previous event">‹</button>
        <button class="arrow-btn next-slide" aria-label="Next event">›</button>
      </div>
    </div>
  </div>
  <?php else: ?><p class="empty-note"><?= e(t('home.no_events')) ?></p><?php endif; ?>
</section>
<?php endif; ?>

<!-- Closing CTA Band -->
<section class="wrap" style="padding:10px 0 36px;">
  <div class="home-cta-band">
    <div class="home-cta-copy">
      <p class="eyebrow"><?= e(t('home.cta_eyebrow')) ?></p>
      <h2><?= e(t('home.cta_title_1')) ?> <span><?= e(t('home.cta_title_2')) ?></span></h2>
      <p><?= e(t('home.cta_sub')) ?></p>
    </div>
    <div class="home-cta-actions">
      <?php if (currentUser()): ?>
        <a class="hero-cta" href="account"><?= e(t('home.cta_manage')) ?></a>
      <?php else: ?>
        <a class="hero-cta" href="subscribe"><?= e(t('home.cta_subscribe')) ?></a>
      <?php endif; ?>
      <a class="home-cta-ghost" href="contact"><?= e(t('home.cta_contact')) ?></a>
    </div>
  </div>
</section>

<?php include __DIR__ . '/partials_footer.php'; ?>
