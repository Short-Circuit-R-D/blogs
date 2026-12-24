<?php
/** @var string $pageTitle */
/** @var string|null $pageDescription */
/** @var string|null $pageCanonical */
/** @var string|null $pageOgImage */
/** @var string|null $pageOgType */
/** @var string|null $pageRobots */
/** @var array|null $pageJsonLd */
/** @var string[]|null $pageStyles extra stylesheets, relative to public/ */
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/seo.php';
$navUser = currentUser();
$navUserFull = $navUser ? currentUserFull() : null;
$navCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '');
$navTopicsOn = communityTopicsEnabled();
$navCanModerate = $navTopicsOn && $navUserFull && userCan((int)$navUserFull['id'], 'topics.moderate');
$navCanWrite = communityArticlesEnabled() && $navUserFull && userCan((int)$navUserFull['id'], 'articles.create');
$navIsAdmin = !empty($_SESSION['admin']);
$navDashboardUrl = appRootBase() . '/admin/dashboard.php';
$navInitial = '';
if ($navUser) {
    $__ns = trim((string)($navUser['name'] ?? ''));
    $navInitial = function_exists('mb_substr') ? mb_substr($__ns, 0, 1) : substr($__ns, 0, 1);
}

$ogTitle = seoFullTitle($pageTitle ?? 'Lighting Technical Data');
$ogDescription = $pageDescription ?? seoDefaultDescription();
$ogImagePng = $pageOgImage ?? defaultOgImageUrl();
$ogImageSvg = defaultLogoUrl();
$ogUrl = $pageCanonical ?? publicSiteUrl();
$ogType = $pageOgType ?? 'website';
$robots = $pageRobots ?? 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';
$jsonLdNodes = is_array($pageJsonLd ?? null) ? $pageJsonLd : [];
$pageLang = currentLang();
$pageDir  = isRtl() ? 'rtl' : 'ltr';
$altLang  = $pageLang === 'ar' ? 'en' : 'ar';
$altLangUrl = langSwitchUrl($altLang);
$ogLocale = $pageLang === 'ar' ? 'ar_EG' : 'en_US';
?>
<!DOCTYPE html>
<html lang="<?= e($pageLang) ?>" dir="<?= e($pageDir) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($ogTitle) ?></title>
<base href="<?= e(appUrl()) ?>">
<link rel="icon" href="logo.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= e($ogImagePng) ?>">
<meta name="theme-color" content="#eb1b26">
<meta name="robots" content="<?= e($robots) ?>">
<meta name="author" content="Short Circuit Company">
<meta name="description" content="<?= e($ogDescription) ?>">
<link rel="canonical" href="<?= e($ogUrl) ?>">
<link rel="alternate" hreflang="en" href="<?= e(langSwitchUrl('en')) ?>">
<link rel="alternate" hreflang="ar" href="<?= e(langSwitchUrl('ar')) ?>">
<link rel="alternate" hreflang="x-default" href="<?= e($ogUrl) ?>">
<link rel="sitemap" type="application/xml" title="Sitemap" href="<?= e(publicSiteUrl('sitemap.xml')) ?>">

<meta property="og:type" content="<?= e($ogType) ?>">
<meta property="og:site_name" content="Short Circuit Company">
<meta property="og:locale" content="<?= e($ogLocale) ?>">
<meta property="og:title" content="<?= e($ogTitle) ?>">
<meta property="og:description" content="<?= e($ogDescription) ?>">
<meta property="og:url" content="<?= e($ogUrl) ?>">
<meta property="og:image" content="<?= e($ogImagePng) ?>">
<meta property="og:image:secure_url" content="<?= e($ogImagePng) ?>">
<meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="Short Circuit Company">

<meta name="twitter:card" content="summary_large_image">
<?php $twitterHandle = seoTwitterHandle(); if ($twitterHandle !== ''): ?>
<meta name="twitter:site" content="<?= e($twitterHandle) ?>">
<?php endif; ?>
<meta name="twitter:title" content="<?= e($ogTitle) ?>">
<meta name="twitter:description" content="<?= e($ogDescription) ?>">
<meta name="twitter:image" content="<?= e($ogImagePng) ?>">
<meta name="twitter:image:alt" content="Short Circuit Company">

<meta name="msapplication-TileColor" content="#eb1b26">
<meta name="msapplication-TileImage" content="<?= e($ogImagePng) ?>">
<meta itemprop="name" content="<?= e($ogTitle) ?>">
<meta itemprop="description" content="<?= e($ogDescription) ?>">
<meta itemprop="image" content="<?= e($ogImagePng) ?>">

<script type="application/ld+json"><?= seoJsonLd($jsonLdNodes) ?></script>
<?= seoMarketingHeadHtml() ?>
<link rel="stylesheet" href="assets/css/site.css">
<link rel="stylesheet" href="assets/css/site-fixes.css?v=<?= (int)@filemtime(__DIR__ . '/assets/css/site-fixes.css') ?>">
<?php foreach ((array)($pageStyles ?? []) as $__css): ?>
<link rel="stylesheet" href="<?= e($__css) ?>?v=<?= (int)@filemtime(__DIR__ . '/' . $__css) ?>">
<?php endforeach; ?>
<link rel="stylesheet" href="<?= e(appRootBase() . '/public/assets/css/sc-text-style.css') ?>">
<link rel="stylesheet" href="assets/css/rtl.css?v=<?= (int)@filemtime(__DIR__ . '/assets/css/rtl.css') ?>">
</head>
<body>
<header class="header">
  <div class="header-inner">
    <div class="header-left">
      <button type="button" class="nav-toggle" id="navToggle" aria-label="Open menu" aria-expanded="false" aria-controls="mainNav">
        <span></span><span></span><span></span>
      </button>
      <a class="header-logo" href="./" aria-label="Short Circuit Company — Home"><img src="https://shortcircuit.company/assets/img/logo-dark.svg" alt="Short Circuit Company"></a>
      <nav class="main-nav" id="mainNav" aria-label="Primary navigation">
        <div class="mobile-nav-head">
          <img src="https://shortcircuit.company/assets/img/logo-dark.svg" alt="Short Circuit Company">
          <button type="button" class="mobile-nav-close" id="navCloseBtn" aria-label="Close menu">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          </button>
        </div>
        <a href="articles"<?= in_array($navCurrent, ['articles.php', 'article.php'], true) ? ' class="active" aria-current="page"' : '' ?>><?= e(t('nav.articles')) ?></a>
        <?php if ($navTopicsOn): ?>
          <a href="topics"<?= in_array($navCurrent, ['topics.php', 'topic.php', 'topic_new.php'], true) ? ' class="active" aria-current="page"' : '' ?>><?= e(t('nav.community')) ?></a>
        <?php endif; ?>
        <a href="search"<?= $navCurrent === 'search.php' ? ' class="active" aria-current="page"' : '' ?>><?= e(t('nav.search')) ?></a>
        <a href="contact"<?= $navCurrent === 'contact.php' ? ' class="active" aria-current="page"' : '' ?>><?= e(t('nav.contact')) ?></a>
        <?php if ($navCanWrite): ?>
          <a href="article_new" class="nav-link-write<?= $navCurrent === 'article_new.php' ? ' active' : '' ?>"<?= $navCurrent === 'article_new.php' ? ' aria-current="page"' : '' ?>>
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
            <?= e(t('nav.write')) ?>
          </a>
        <?php endif; ?>
        <?php if ($navCanModerate): ?>
          <a href="moderate"<?= $navCurrent === 'moderate.php' ? ' class="active" aria-current="page"' : '' ?>><?= e(t('nav.moderate')) ?></a>
        <?php endif; ?>
        <div class="mobile-nav-foot">
          <a href="<?= e($altLangUrl) ?>" class="mobile-nav-btn mobile-nav-btn-ghost" title="<?= e(t('nav.switch_lang_title')) ?>"><?= e(t('nav.switch_lang')) ?></a>
          <?php if ($navIsAdmin): ?>
            <a href="<?= e($navDashboardUrl) ?>" class="mobile-nav-btn mobile-nav-btn-red"><?= e(t('nav.dashboard')) ?></a>
          <?php endif; ?>
          <?php if ($navUser): ?>
            <a href="account" class="mobile-nav-btn"><?= e($navUser['name']) ?></a>
            <a href="logout" class="mobile-nav-btn mobile-nav-btn-ghost"><?= e(t('nav.logout')) ?></a>
          <?php else: ?>
            <a href="subscribe" class="mobile-nav-btn mobile-nav-btn-red"><?= e(t('nav.subscribe_free')) ?></a>
            <a href="login" class="mobile-nav-btn mobile-nav-btn-ghost"><?= e(t('nav.login')) ?></a>
          <?php endif; ?>
        </div>
      </nav>
    </div>
    <div class="header-right">
      <a href="<?= e($altLangUrl) ?>" class="lang-switch-btn" title="<?= e(t('nav.switch_lang_title')) ?>" aria-label="<?= e(t('nav.switch_lang_title')) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
        <span><?= e(t('nav.switch_lang')) ?></span>
      </a>
      <button type="button" class="theme-btn" id="themeToggle" aria-label="Toggle color theme" title="Toggle dark / light mode">
        <svg class="theme-ico-moon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        <svg class="theme-ico-sun" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="5"/><line x1="12" y1="1" x2="12" y2="3"/><line x1="12" y1="21" x2="12" y2="23"/><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/><line x1="1" y1="12" x2="3" y2="12"/><line x1="21" y1="12" x2="23" y2="12"/><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/></svg>
        <span class="theme-label-dark"><?= e(t('nav.dark')) ?></span>
        <span class="theme-label-light"><?= e(t('nav.light')) ?></span>
      </button>
      <?php if ($navIsAdmin): ?>
        <a class="nav-cta" href="<?= e($navDashboardUrl) ?>"><?= e(t('nav.dashboard')) ?></a>
      <?php endif; ?>
      <?php if ($navUser): ?>
        <a class="nav-account nav-account-user<?= $navCurrent === 'account.php' ? ' active' : '' ?>" href="account" title="<?= e($navUser['name']) ?> — <?= e(t('nav.my_account')) ?>"<?= $navCurrent === 'account.php' ? ' aria-current="page"' : '' ?>>
          <span class="nav-avatar" aria-hidden="true"><?= e($navInitial) ?></span>
          <span class="nav-account-name"><?= e($navUser['name']) ?></span>
        </a>
      <?php else: ?>
        <a class="nav-account<?= in_array($navCurrent, ['login.php', 'sc-login.php'], true) ? ' active' : '' ?>" href="login"><?= e(t('nav.login')) ?></a>
        <a class="nav-cta<?= $navCurrent === 'subscribe.php' ? ' active' : '' ?>" href="subscribe"><?= e(t('nav.subscribe')) ?></a>
      <?php endif; ?>
    </div>
  </div>
  <div class="read-progress" id="readProgress" aria-hidden="true"></div>
</header>
<div class="nav-backdrop" id="navBackdrop" hidden></div>
