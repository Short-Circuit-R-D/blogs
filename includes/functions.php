<?php
require_once __DIR__ . '/../config.php';

function e(?string $s): string
{
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function slugify(string $s): string
{
    $s = strtolower(trim($s));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    return trim($s, '-');
}

/**
 * Public article identifier: RFC 4122 version-4 UUID (random), lowercase.
 * Generated in PHP on purpose: MySQL UUID() is version 1 (time + server based).
 * Set once when an article is created and never changed afterwards.
 */
function newUuidV4(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** True only for a well-formed version-4 UUID (any letter case). */
function isUuidV4(string $value): bool
{
    return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', strtolower($value));
}

/**
 * Whether articles.uuid exists yet (migration_017). Lets the code be deployed
 * before the migration is run without breaking article creation.
 */
function articleUuidColumnExists(): bool
{
    static $exists = null;
    if ($exists === null) {
        try {
            $exists = (bool)db()->query("SHOW COLUMNS FROM articles LIKE 'uuid'")->fetch();
        } catch (Throwable $e) {
            $exists = false;
        }
    }
    return $exists;
}

/**
 * Permanent public link for an article: https://…/a/{uuid}. It keeps working after
 * a slug change and 301-redirects to the canonical /article/{slug} URL.
 */
function articleUuidPermalink(string $uuid): string
{
    return publicSiteUrl('a/' . strtolower($uuid));
}

function redirect(string $path): void
{
    if ($path !== '' && $path[0] !== '/' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $path)) {
        $path = appUrl($path);
    }
    header('Location: ' . $path);
    exit;
}

/**
 * URL prefix of this install, no trailing slash — '' at domain root,
 * '/LightSCenter_roles_topics_update' (or '/lightSCenter') in a subfolder.
 * Derived from SCRIPT_NAME so it stays correct under the public/ rewrite.
 */
function appBase(): string
{
    static $base = null;
    if ($base !== null) return $base;
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = rtrim(dirname($script), '/');
    if (in_array(basename($dir), ['public', 'api'], true)) {
        $dir = rtrim(dirname($dir), '/');
    }
    $base = ($dir === '/' || $dir === '.') ? '' : $dir;
    return $base;
}

/** Install root URL prefix — never includes /admin, /public, or /api. */
function appRootBase(): string
{
    $base = appBase();
    if (basename($base) === 'admin') {
        $parent = rtrim(str_replace('\\', '/', dirname($base)), '/');
        return ($parent === '/' || $parent === '.' || $parent === '') ? '' : $parent;
    }
    return $base;
}

/** Site-relative URL. Pass '' for the install root (always with a trailing slash). */
function appUrl(string $path = ''): string
{
    $base = appBase();
    $path = ltrim($path, '/');
    if ($path === '') {
        return $base === '' ? '/' : $base . '/';
    }
    return ($base === '' ? '' : $base) . '/' . $path;
}

function articleUrl(string $slug): string
{
    return 'article/' . rawurlencode($slug);
}

/** Absolute public-blog URL (emails, Open Graph). Always https://blogs.shortcircuit.company/... */
function publicSiteUrl(string $path = ''): string
{
    $base = rtrim(defined('PUBLIC_SITE_URL') ? PUBLIC_SITE_URL : SITE_URL, '/');
    $path = ltrim($path, '/');
    return $path === '' ? $base : $base . '/' . $path;
}

function articlePermalink(string $slug): string
{
    return publicSiteUrl('article/' . rawurlencode($slug));
}

function eventUrl(int $id): string
{
    return 'event/' . $id;
}

function eventPermalink(int $id): string
{
    return publicSiteUrl('event/' . $id);
}

function topicPermalink(string $slug): string
{
    return publicSiteUrl('topic/' . rawurlencode($slug));
}

function shareIcon(string $name): string
{
    $icons = [
        'copy' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M4 16V6a2 2 0 0 1 2-2h10" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>',
        'share' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="6" cy="12" r="2.2" fill="currentColor"/><circle cx="18" cy="6" r="2.2" fill="currentColor"/><circle cx="18" cy="18" r="2.2" fill="currentColor"/><path d="M8 12l8-5M8 12l8 5" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>',
        'facebook' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M14 9h3V6h-3c-2.2 0-4 1.8-4 4v2H8v3h2v7h3v-7h3l1-3h-4v-2c0-.6.4-1 1-1z"/></svg>',
        'x' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17.5 4h2.3L14.6 10.4 21 20h-5.4l-4.2-6.2L6.6 20H4.2l5.6-6.8L3.5 4h5.5l3.8 5.7L17.5 4zm-.8 14.4h1.3L7.4 5.5H6L16.7 18.4z"/></svg>',
        'linkedin' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M6.5 9H4V20h2.5V9zM5.2 4A1.6 1.6 0 1 0 5.2 7.2 1.6 1.6 0 0 0 5.2 4zM20 20h-2.5v-5.6c0-1.6-.6-2.5-1.8-2.5-1 0-1.5.7-1.8 1.3-.1.2-.1.6-.1.9V20H11s.1-8.8 0-9.7h2.5v1.4c.4-.6 1.2-1.6 2.9-1.6 2.1 0 3.6 1.4 3.6 4.3V20z"/></svg>',
        'whatsapp' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 3.2A8.7 8.7 0 0 0 4.4 16.3L3.5 20.5l4.3-.9A8.7 8.7 0 1 0 12 3.2zm0 15.8c-1.3 0-2.6-.3-3.7-1l-.3-.2-2.6.5.5-2.5-.2-.3A6.9 6.9 0 1 1 12 19zm3.8-5.2c-.2-.1-1.2-.6-1.4-.7-.2-.1-.3-.1-.5.1l-.7.8c-.1.1-.3.2-.5.1-.5-.2-1.5-.7-2.2-1.6-.3-.4-.6-.8-.6-1.1 0-.2 0-.3.1-.4l.4-.5c.1-.1.1-.3.2-.4s0-.3 0-.4l-.7-1.7c-.2-.4-.4-.4-.5-.4h-.4c-.2 0-.4.1-.6.3-.2.2-.8.8-.8 1.9s.8 2.2.9 2.3c.1.2 1.6 2.5 3.9 3.4 1.4.5 1.7.4 2.3.3.4 0 1.2-.5 1.3-1 .2-.5.2-.9.1-1 0-.1-.2-.1-.4-.2z"/></svg>',
        'telegram' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20.6 4.4 3.9 10.8c-1.1.4-1.1 1.1-.2 1.4l4.3 1.3 1.6 5c.2.6.1.8.7.8.4 0 .6-.2.8-.4l2.3-2.2 4.4 3.3c.8.4 1.4.2 1.6-.8l2.9-13.6c.3-1.1-.4-1.6-1.7-1.1zM8.7 13.7l8.7-5.5c.4-.3.8 0 .5.3l-7.4 6.7-.3 2.9-1.5-4.4z"/></svg>',
        'email' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" d="M4 7h16v10H4z"/><path fill="none" stroke="currentColor" stroke-width="1.8" d="M4 7l8 6 8-6"/></svg>',
    ];
    return $icons[$name] ?? '';
}

function firstWords(string $text, int $limit = 100): string
{
    $text = trim(preg_replace('/\s+/u', ' ', strip_tags($text)));
    if ($text === '') {
        return '';
    }
    $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($words) <= $limit) {
        return implode(' ', $words);
    }
    return implode(' ', array_slice($words, 0, $limit)) . '…';
}

function shareSubscribeUrl(): string
{
    return publicSiteUrl('subscribe');
}

/**
 * Attractive share copy: first 100 words of the intro, then a read + subscribe CTA.
 * @return array{full:string,text:string,short:string,quote:string}
 */
function buildSharePost(string $title, string $intro, string $url, string $kind = 'article'): array
{
    $title = trim($title);
    $snippet = firstWords($intro, 100);
    $subscribe = shareSubscribeUrl();
    if ($kind === 'event') {
        $cta = 'See the booth photos and recap. For recommended ranges, standards, and design tools, read our lighting guides — then subscribe to the Short Circuit blog so new field notes land in your inbox.';
    } else {
        $cta = 'Want the recommended ranges, standards, and the rest of the science? Read the full article, then subscribe to the Short Circuit lighting blog — new guides, free.';
    }
    $blocks = array_values(array_filter([$title, $snippet, $cta]));
    $text = implode("\n\n", $blocks);
    $full = $text
        . "\n\nRead it here: " . $url
        . "\nSubscribe (free): " . $subscribe;
    $shortBits = array_filter([$title, firstWords($intro !== '' ? $intro : $title, 20)]);
    $short = implode(' — ', $shortBits)
        . ' Read the full guide and subscribe to our lighting blog.';
    $quote = implode("\n\n", array_filter([$snippet, $cta]));
    return [
        'full' => $full,
        'text' => $text . "\n\nSubscribe (free): " . $subscribe,
        'short' => $short,
        'quote' => $quote !== '' ? $quote : $cta,
    ];
}

function shareMetaDescription(string $intro, string $fallback = ''): string
{
    $base = firstWords($intro !== '' ? $intro : $fallback, 28);
    if ($base === '') {
        $base = 'Short Circuit Company lighting technical data';
    }
    $cta = ' Read the full guide, then subscribe to the Short Circuit lighting blog.';
    $out = $base . $cta;
    if (strlen($out) > 220) {
        $out = firstWords($intro !== '' ? $intro : $fallback, 18) . $cta;
    }
    return $out;
}

function shareEmailPageUrl(string $kind, string $ref): string
{
    $ref = trim($ref);
    if ($kind === 'event') {
        return appUrl('share-email?type=event&id=' . rawurlencode($ref));
    }
    return appUrl('share-email?type=article&slug=' . rawurlencode($ref));
}

/**
 * Copy-link + social composers (Facebook, X, LinkedIn, WhatsApp, Telegram, email).
 * Email opens the branded HTML share form so the recipient gets the designed article, not a mailto draft.
 */
function renderShareBar(string $url, string $title, string $intro = '', bool $compact = false, string $kind = 'article', string $ref = ''): void
{
    $url = trim($url);
    $title = trim($title);
    if ($url === '' || $title === '') {
        return;
    }
    $post = buildSharePost($title, $intro, $url, $kind);
    $u = rawurlencode($url);
    $t = rawurlencode($title);
    $short = rawurlencode($post['short']);
    $full = rawurlencode($post['full']);
    $quote = rawurlencode($post['quote']);
    $class = 'share-bar' . ($compact ? ' share-bar-compact' : '');
    $emailHref = $ref !== '' ? shareEmailPageUrl($kind, $ref) : ('mailto:?subject=' . rawurlencode('Worth a read: ' . $title) . '&body=' . $full);
    $links = [
        ['facebook', 'Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . $u . '&quote=' . $quote, true],
        ['x', 'X', 'https://twitter.com/intent/tweet?url=' . $u . '&text=' . $short, true],
        ['linkedin', 'LinkedIn', 'https://www.linkedin.com/shareArticle?mini=true&url=' . $u . '&title=' . $t . '&summary=' . $quote, true],
        ['whatsapp', 'WhatsApp', 'https://api.whatsapp.com/send?text=' . $full, true],
        ['telegram', 'Telegram', 'https://t.me/share/url?url=' . $u . '&text=' . rawurlencode($post['text']), true],
        ['email', 'Email', $emailHref, $ref === ''],
    ];
    echo '<div class="' . e($class) . '" data-share-url="' . e($url) . '" data-share-title="' . e($title) . '" data-share-text="' . e($post['text']) . '" data-share-full="' . e($post['full']) . '">';
    if (!$compact) {
        echo '<p class="share-label">Share</p>';
    }
    echo '<div class="share-actions">';
    echo '<button type="button" class="share-btn" data-copy-url title="Copy post">' . shareIcon('copy') . '<span>Copy post</span></button>';
    echo '<button type="button" class="share-btn share-native" hidden title="Share">' . shareIcon('share') . '<span>Share</span></button>';
    foreach ($links as [$key, $label, $href, $external]) {
        $extra = $external ? ' target="_blank" rel="noopener noreferrer"' : '';
        echo '<a class="share-btn" href="' . e($href) . '"' . $extra . ' title="Share on ' . e($label) . '">'
            . shareIcon($key) . '<span>' . e($label) . '</span></a>';
    }
    echo '</div></div>';
}

function defaultLogoUrl(): string
{
    return publicSiteUrl('logo.svg');
}

function defaultOgImageUrl(): string
{
    return publicSiteUrl('og-image.png');
}

/** Persistent first-party device id (guest or logged-in). Not the user account. */
function visitorDeviceId(): string
{
    $existing = (string)($_COOKIE['sc_did'] ?? '');
    if (preg_match('/^[a-f0-9]{64}$/', $existing)) {
        return $existing;
    }
    try {
        $token = bin2hex(random_bytes(32));
    } catch (\Throwable $e) {
        return '';
    }
    $root = appRootBase();
    $path = $root === '' ? '/' : $root;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    if (!headers_sent()) {
        setcookie('sc_did', $token, [
            'expires'  => time() + 60 * 60 * 24 * 400,
            'path'     => $path,
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE['sc_did'] = $token;
    return $token;
}

function visitorDeviceHash(): string
{
    $id = visitorDeviceId();
    if ($id === '') {
        return '';
    }
    $pepper = defined('DB_NAME') ? DB_NAME : 'sc';
    return hash('sha256', $id . '|sc_did|' . $pepper);
}

function isAutomatedViewClient(): bool
{
    $ua = strtolower(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')));
    if ($ua === '') {
        return true;
    }
    $needles = [
        'googlebot', 'bingbot', 'yandexbot', 'baiduspider', 'duckduckbot',
        'slurp', 'facebookexternalhit', 'facebot', 'ia_archiver',
        'discordbot', 'linkedinbot', 'slackbot', 'telegrambot', 'twitterbot',
        'embedly', 'quora link preview', 'pinterestbot', 'vkshare', 'applebot',
        'bingpreview', 'google-inspectiontool', 'googleother', 'bytespider',
        'semrush', 'ahrefs', 'dotbot', 'petalbot', 'screaming frog',
        'curl/', 'wget/', 'python-requests', 'httpclient', 'libwww', 'scrapy',
        'crawler', 'spider',
    ];
    foreach ($needles as $n) {
        if (str_contains($ua, $n)) {
            return true;
        }
    }
    return false;
}

function shouldRecordContentView(): bool
{
    if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
        return false;
    }
    $dest = strtolower((string)($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
    if ($dest !== '' && $dest !== 'document') {
        return false;
    }
    $purpose = strtolower((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''));
    if (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender')) {
        return false;
    }
    return !isAutomatedViewClient();
}

/**
 * Record one unique device view and return the live total.
 * Same device (cookie) never increments twice, with or without an account.
 */
function recordContentView(string $type, int $id): int
{
    $type = in_array($type, ['event', 'topic'], true) ? $type : 'article';
    $table = ['event' => 'events', 'topic' => 'discussion_topics', 'article' => 'articles'][$type];
    $pdo = db();
    $readCount = static function () use ($pdo, $table, $id): int {
        $stmt = $pdo->prepare("SELECT view_count FROM {$table} WHERE id = ?");
        $stmt->execute([$id]);
        return (int)$stmt->fetchColumn();
    };

    if ($id < 1) {
        return 0;
    }

    try {
        if (!shouldRecordContentView()) {
            return $readCount();
        }
        $hash = visitorDeviceHash();
        if ($hash === '') {
            return $readCount();
        }

        $userId = null;
        if (function_exists('currentUser')) {
            $u = currentUser();
            if (!empty($u['id'])) {
                $userId = (int)$u['id'];
            }
        }

        $ins = $pdo->prepare(
            'INSERT IGNORE INTO content_views (content_type, content_id, visitor_hash, user_id) VALUES (?,?,?,?)'
        );
        $ins->execute([$type, $id, $hash, $userId]);
        if ($ins->rowCount() === 1) {
            $pdo->prepare("UPDATE {$table} SET view_count = view_count + 1 WHERE id = ?")->execute([$id]);
        } elseif ($userId) {
            $pdo->prepare(
                'UPDATE content_views SET user_id = COALESCE(user_id, ?) WHERE content_type = ? AND content_id = ? AND visitor_hash = ?'
            )->execute([$userId, $type, $id, $hash]);
        }
        return $readCount();
    } catch (\Throwable $e) {
        return 0;
    }
}

function viewCountIcon(): string
{
    return '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="1.8" d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>';
}

function renderViewCount(?int $count, bool $compact = false, bool $light = false): void
{
    $n = max(0, (int)$count);
    $label = $n === 1 ? 'view' : 'views';
    $text = $compact ? number_format($n) : (number_format($n) . ' ' . $label);
    $class = 'view-count' . ($compact ? ' view-count-compact' : '') . ($light ? ' view-count-light' : '');
    echo '<span class="' . e($class) . '" title="' . e(number_format($n) . ' unique device ' . $label) . '">'
        . viewCountIcon()
        . '<span>' . e($text) . '</span></span>';
}

/**
 * Make sure newer front-end columns/tables exist on an already-running
 * database, so subscribe-only accounts and article comments work without
 * a manual migration step. Safe to call on every request.
 */
function ensureFrontendSchema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        $pdo = db();

        $phone = $pdo->query("SHOW COLUMNS FROM users LIKE 'phone'")->fetch();
        if (!$phone) {
            $pdo->exec('ALTER TABLE users ADD COLUMN phone VARCHAR(40) DEFAULT NULL AFTER password_hash');
        }

        $hashCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'password_hash'")->fetch();
        if ($hashCol && strtoupper((string)$hashCol['Null']) === 'NO') {
            $pdo->exec('ALTER TABLE users MODIFY password_hash VARCHAR(255) DEFAULT NULL');
        }

        $cols = [
            'profession'       => 'ALTER TABLE users ADD COLUMN profession VARCHAR(40) DEFAULT NULL AFTER phone',
            'profession_other' => 'ALTER TABLE users ADD COLUMN profession_other VARCHAR(120) DEFAULT NULL AFTER profession',
            'company'          => 'ALTER TABLE users ADD COLUMN company VARCHAR(160) DEFAULT NULL AFTER profession_other',
        ];
        foreach ($cols as $name => $ddl) {
            $exists = $pdo->query("SHOW COLUMNS FROM users LIKE " . $pdo->quote($name))->fetch();
            if (!$exists) {
                $pdo->exec($ddl);
            }
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS article_comments (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                article_id INT UNSIGNED NOT NULL,
                user_id INT UNSIGNED DEFAULT NULL,
                body TEXT NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_article_comments (article_id, created_at),
                CONSTRAINT fk_comment_article FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
                CONSTRAINT fk_comment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS contact_messages (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                email VARCHAR(190) NOT NULL,
                company VARCHAR(160) DEFAULT NULL,
                message TEXT NOT NULL,
                ip VARCHAR(45) DEFAULT NULL,
                user_agent VARCHAR(255) DEFAULT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                emailed_at DATETIME DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_contact_created (created_at),
                KEY idx_contact_read (is_read)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        $articleViews = $pdo->query("SHOW COLUMNS FROM articles LIKE 'view_count'")->fetch();
        if (!$articleViews) {
            $pdo->exec('ALTER TABLE articles ADD COLUMN view_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER notified_at');
        }
        $eventViews = $pdo->query("SHOW COLUMNS FROM events LIKE 'view_count'")->fetch();
        if (!$eventViews) {
            $pdo->exec('ALTER TABLE events ADD COLUMN view_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER is_published');
        }
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS content_views (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                content_type VARCHAR(20) NOT NULL,
                content_id INT UNSIGNED NOT NULL,
                visitor_hash CHAR(64) NOT NULL,
                user_id INT UNSIGNED DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_content_device (content_type, content_id, visitor_hash),
                KEY idx_content_views_content (content_type, content_id),
                KEY idx_content_views_user (user_id)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        ensureAdminUsersSchema($pdo);
    } catch (\Throwable $e) {
        // Don't block the public site if the account can't ALTER TABLE.
    }
}

/** Extra profile columns on CMS `admin_users` so contact mail has a real inbox per admin. */
function ensureAdminUsersSchema(?PDO $pdo = null): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $pdo = $pdo ?: db();

    try {
        $pdo->exec('ALTER TABLE admin_users MODIFY username VARCHAR(190) NOT NULL');
    } catch (\Throwable $e) {
        // Already wide enough, or no ALTER privilege.
    }

    $cols = [
        'name'       => 'ALTER TABLE admin_users ADD COLUMN name VARCHAR(120) NOT NULL DEFAULT \'\' AFTER password_hash',
        'email'      => 'ALTER TABLE admin_users ADD COLUMN email VARCHAR(190) DEFAULT NULL AFTER name',
        'phone'      => 'ALTER TABLE admin_users ADD COLUMN phone VARCHAR(40) DEFAULT NULL AFTER email',
        'company'    => 'ALTER TABLE admin_users ADD COLUMN company VARCHAR(160) DEFAULT NULL AFTER phone',
        'title'      => 'ALTER TABLE admin_users ADD COLUMN title VARCHAR(120) DEFAULT NULL AFTER company',
        'is_active'  => 'ALTER TABLE admin_users ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER title',
        'email_verified_at' => 'ALTER TABLE admin_users ADD COLUMN email_verified_at DATETIME DEFAULT NULL AFTER is_active',
        'invite_token_hash' => 'ALTER TABLE admin_users ADD COLUMN invite_token_hash VARCHAR(64) DEFAULT NULL AFTER email_verified_at',
        'invite_expires_at' => 'ALTER TABLE admin_users ADD COLUMN invite_expires_at DATETIME DEFAULT NULL AFTER invite_token_hash',
        'updated_at' => 'ALTER TABLE admin_users ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at',
        'reset_token_hash' => 'ALTER TABLE admin_users ADD COLUMN reset_token_hash VARCHAR(64) DEFAULT NULL AFTER invite_expires_at',
        'reset_expires_at' => 'ALTER TABLE admin_users ADD COLUMN reset_expires_at DATETIME DEFAULT NULL AFTER reset_token_hash',
    ];
    foreach ($cols as $name => $ddl) {
        try {
            $exists = $pdo->query('SHOW COLUMNS FROM admin_users LIKE ' . $pdo->quote($name))->fetch();
            if (!$exists) {
                $pdo->exec($ddl);
            }
        } catch (\Throwable $e) {
            // Continue; login must still work.
        }
    }

    try {
        $idx = $pdo->query("SHOW INDEX FROM admin_users WHERE Key_name = 'uniq_admin_email'")->fetch();
        if (!$idx) {
            $pdo->exec('ALTER TABLE admin_users ADD UNIQUE KEY uniq_admin_email (email)');
        }
    } catch (\Throwable $e) {
        // Duplicate emails would block the unique key; skip.
    }

    try {
        $pdo->exec(
            "UPDATE admin_users
             SET email = username
             WHERE (email IS NULL OR email = '')
               AND username LIKE '%@%'"
        );
        $pdo->exec(
            "UPDATE admin_users
             SET email_verified_at = COALESCE(email_verified_at, created_at)
             WHERE email_verified_at IS NULL
               AND (invite_token_hash IS NULL OR invite_token_hash = '')"
        );
    } catch (\Throwable $e) {
        // Ignore backfill failures.
    }
}

/** CMS admins (`admin_users`) who should receive Contact Us emails. */
function contactAdminRecipients(): array
{
    ensureAdminUsersSchema();
    $recipients = [];
    $seen = [];
    try {
        $rows = db()->query(
            "SELECT name, email FROM admin_users
             WHERE is_active = 1
               AND email_verified_at IS NOT NULL
               AND email IS NOT NULL AND email != ''"
        )->fetchAll();
        foreach ($rows as $row) {
            $email = strtolower(trim((string)$row['email']));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seen[$email])) {
                continue;
            }
            $seen[$email] = true;
            $recipients[] = [
                'name'  => trim((string)$row['name']),
                'email' => $email,
            ];
        }
    } catch (\Throwable $e) {
        // Table may still be migrating.
    }
    return $recipients;
}

/** @deprecated use contactAdminRecipients() */
function contactAdminEmails(): array
{
    return array_column(contactAdminRecipients(), 'email');
}

/** Email a stored contact-form row to every CMS admin_users inbox. Returns how many sends succeeded. */
function notifyContactAdmins(array $msg): int
{
    require_once __DIR__ . '/mailer.php';
    $recipients = contactAdminRecipients();
    if (!$recipients) {
        return 0;
    }

    $id = (int)($msg['id'] ?? 0);
    $name = (string)($msg['name'] ?? '');
    $email = (string)($msg['email'] ?? '');
    $company = trim((string)($msg['company'] ?? ''));
    $message = (string)($msg['message'] ?? '');
    $when = !empty($msg['created_at']) ? date('j M Y, H:i', strtotime($msg['created_at'])) : date('j M Y, H:i');
    $adminUrl = rtrim(PUBLIC_SITE_URL, '/') . '/admin/contact_view.php?id=' . $id;

    $row = static function (string $label, string $value) {
        return '<tr>'
            . '<td style="padding:10px 12px;border-bottom:1px solid #eee;width:140px;font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#888;vertical-align:top;">'
            . e($label) . '</td>'
            . '<td style="padding:10px 12px;border-bottom:1px solid #eee;font-size:14px;color:#111;vertical-align:top;">'
            . $value . '</td></tr>';
    };

    $details = '<table style="width:100%;border-collapse:collapse;background:#fff;border:1px solid #eee;border-radius:6px;">'
        . $row('Reference', '#' . $id)
        . $row('Submitted', e($when))
        . $row('Name', e($name))
        . $row('Email', '<a href="mailto:' . e($email) . '">' . e($email) . '</a>')
        . $row('Company', $company !== '' ? e($company) : '<span style="color:#999;">—</span>')
        . $row('Message', '<div style="white-space:pre-wrap;line-height:1.6;">' . nl2br(e($message)) . '</div>')
        . '</table>'
        . '<p style="margin-top:20px;"><a href="' . e($adminUrl) . '" style="color:#eb1b26;">Open in the CMS</a></p>';

    $subject = 'Contact Us: ' . $name . ($company !== '' ? ' (' . $company . ')' : '');
    $sent = 0;
    foreach ($recipients as $admin) {
        $hello = $admin['name'] !== '' ? 'Hi ' . e($admin['name']) . ',' : 'Hi,';
        $body = '<p>' . $hello . '</p>'
            . '<p>A new message was submitted on the lighting blog Contact Us form.</p>'
            . $details;
        $html = siteEmailLayout('Contact form — ' . $name, $body, [
            'preheader' => 'New Contact Us message from ' . $name . ' on the lighting blog.',
        ]);
        if (sendMail($admin['email'], $subject, $html, [
            'reply_to' => $email,
            'reply_name' => $name,
            'category' => 'transactional',
        ])) {
            $sent++;
        }
    }
    return $sent;
}

function adminInviteConfirmUrl(string $token): string
{
    return rtrim(PUBLIC_SITE_URL, '/') . '/admin/confirm?token=' . rawurlencode($token);
}

function issueAdminInviteToken(int $adminId): string
{
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $expires = (new DateTimeImmutable('+72 hours'))->format('Y-m-d H:i:s');
    db()->prepare(
        'UPDATE admin_users
         SET invite_token_hash = ?, invite_expires_at = ?, email_verified_at = NULL
         WHERE id = ?'
    )->execute([$hash, $expires, $adminId]);
    return $token;
}

function sendAdminInviteEmail(array $admin, string $token, string $inviterName = ''): bool
{
    require_once __DIR__ . '/mailer.php';
    $url = adminInviteConfirmUrl($token);
    $hello = trim((string)($admin['name'] ?? '')) !== '' ? 'Hi ' . e($admin['name']) . ',' : 'Hi,';
    $by = $inviterName !== '' ? ' by ' . e($inviterName) : '';
    $body = '<p>' . $hello . '</p>'
        . '<p>You were invited' . $by . ' to manage the Short Circuit Company lighting blog CMS.</p>'
        . '<p>Use this one-time link to confirm your email and set your password. You cannot open the dashboard until you confirm.</p>'
        . emailButton($url, 'Confirm CMS access')
        . '<p>The link expires in 72 hours and works only once. If you were not expecting this invite, you can ignore this email.</p>';
    return sendMail(
        (string)$admin['email'],
        'Confirm your Short Circuit CMS access',
        siteEmailLayout('Confirm your CMS access', $body, [
            'preheader' => 'One-time link to activate your Short Circuit lighting CMS login.',
        ])
    );
}

/* ---------- Admin forgot-password (emailed one-time link) ---------- */

function adminResetUrl(string $token): string
{
    return rtrim(PUBLIC_SITE_URL, '/') . '/admin/reset?token=' . rawurlencode($token);
}

/** Stores a hashed one-time reset token (valid 60 minutes) and returns the raw token for the email link. */
function issueAdminResetToken(int $adminId): string
{
    $token = bin2hex(random_bytes(32));
    $expires = (new DateTimeImmutable('+60 minutes'))->format('Y-m-d H:i:s');
    db()->prepare('UPDATE admin_users SET reset_token_hash = ?, reset_expires_at = ? WHERE id = ?')
        ->execute([hash('sha256', $token), $expires, $adminId]);
    return $token;
}

function sendAdminResetEmail(array $admin, string $token): bool
{
    require_once __DIR__ . '/mailer.php';
    $hello = trim((string)($admin['name'] ?? '')) !== '' ? 'Hi ' . e($admin['name']) . ',' : 'Hi,';
    $body = '<p>' . $hello . '</p>'
        . '<p>We received a request to reset the password for your Short Circuit Company CMS login (<strong>' . e((string)$admin['username']) . '</strong>).</p>'
        . emailButton(adminResetUrl($token), 'Choose a new password')
        . '<p>This link expires in 60 minutes and works only once. If you did not ask for this, ignore this email: your password stays the same.</p>';
    return sendMail(
        (string)$admin['email'],
        'Reset your Short Circuit CMS password',
        siteEmailLayout('Reset your CMS password', $body, [
            'preheader' => 'One-time link to choose a new CMS password. Expires in 60 minutes.',
        ])
    );
}

/**
 * Simple abuse limit on the shared `login_attempts` table. Returns false when $max tries in $windowSec are used up.
 * Each call counts as one try.
 */
/** True while $max tries inside the window are already used up (does not count a try). */
function adminThrottleBlocked(string $scope, string $subject, int $max, int $windowSec): bool
{
    try {
        $st = db()->prepare('SELECT attempts, first_at FROM login_attempts WHERE throttle_key = ?');
        $st->execute([hash('sha256', $scope . '|' . strtolower($subject))]);
        $row = $st->fetch();
        return $row && strtotime((string)$row['first_at']) >= time() - $windowSec && (int)$row['attempts'] >= $max;
    } catch (\Throwable $e) { return false; }
}

function adminThrottleClear(string $scope, string $subject): void
{
    try {
        db()->prepare('DELETE FROM login_attempts WHERE throttle_key = ?')->execute([hash('sha256', $scope . '|' . strtolower($subject))]);
    } catch (\Throwable $e) {}
}

function adminThrottleHit(string $scope, string $subject, int $max = 5, int $windowSec = 3600): bool
{
    $key = hash('sha256', $scope . '|' . strtolower($subject));
    try {
        $pdo = db();
        $st = $pdo->prepare('SELECT attempts, first_at FROM login_attempts WHERE throttle_key = ?');
        $st->execute([$key]);
        $row = $st->fetch();
        if (!$row || strtotime((string)$row['first_at']) < time() - $windowSec) {
            $pdo->prepare('DELETE FROM login_attempts WHERE throttle_key = ?')->execute([$key]);
            $pdo->prepare('INSERT INTO login_attempts (throttle_key, attempts, first_at) VALUES (?, 1, NOW())')->execute([$key]);
            return true;
        }
        if ((int)$row['attempts'] >= $max) return false;
        $pdo->prepare('UPDATE login_attempts SET attempts = attempts + 1 WHERE throttle_key = ?')->execute([$key]);
        return true;
    } catch (\Throwable $e) {
        return true; // never lock people out because the table is missing
    }
}

function adminIsVerified(array $admin): bool
{
    return !empty($admin['email_verified_at']);
}

/**
 * Countries shown on the subscribe / account phone picker.
 * `min`/`max` are the national mobile length (digits only, no leading 0,
 * no country code) used to validate optional numbers.
 */
function countryCallingCodes(): array
{
    return [
        ['iso' => 'EG', 'name' => 'Egypt',               'dial' => '20',  'min' => 10, 'max' => 10],
        ['iso' => 'DZ', 'name' => 'Algeria',              'dial' => '213', 'min' => 9,  'max' => 9],
        ['iso' => 'AU', 'name' => 'Australia',            'dial' => '61',  'min' => 9,  'max' => 9],
        ['iso' => 'AT', 'name' => 'Austria',              'dial' => '43',  'min' => 10, 'max' => 13],
        ['iso' => 'BH', 'name' => 'Bahrain',              'dial' => '973', 'min' => 8,  'max' => 8],
        ['iso' => 'BE', 'name' => 'Belgium',              'dial' => '32',  'min' => 9,  'max' => 9],
        ['iso' => 'BR', 'name' => 'Brazil',               'dial' => '55',  'min' => 10, 'max' => 11],
        ['iso' => 'CA', 'name' => 'Canada',               'dial' => '1',   'min' => 10, 'max' => 10],
        ['iso' => 'CN', 'name' => 'China',                'dial' => '86',  'min' => 11, 'max' => 11],
        ['iso' => 'DK', 'name' => 'Denmark',              'dial' => '45',  'min' => 8,  'max' => 8],
        ['iso' => 'FR', 'name' => 'France',               'dial' => '33',  'min' => 9,  'max' => 9],
        ['iso' => 'DE', 'name' => 'Germany',              'dial' => '49',  'min' => 10, 'max' => 11],
        ['iso' => 'GR', 'name' => 'Greece',               'dial' => '30',  'min' => 10, 'max' => 10],
        ['iso' => 'IN', 'name' => 'India',                'dial' => '91',  'min' => 10, 'max' => 10],
        ['iso' => 'ID', 'name' => 'Indonesia',            'dial' => '62',  'min' => 9,  'max' => 12],
        ['iso' => 'IQ', 'name' => 'Iraq',                 'dial' => '964', 'min' => 10, 'max' => 10],
        ['iso' => 'IT', 'name' => 'Italy',                'dial' => '39',  'min' => 9,  'max' => 10],
        ['iso' => 'JP', 'name' => 'Japan',                'dial' => '81',  'min' => 10, 'max' => 10],
        ['iso' => 'JO', 'name' => 'Jordan',               'dial' => '962', 'min' => 9,  'max' => 9],
        ['iso' => 'KE', 'name' => 'Kenya',                'dial' => '254', 'min' => 9,  'max' => 9],
        ['iso' => 'KW', 'name' => 'Kuwait',               'dial' => '965', 'min' => 8,  'max' => 8],
        ['iso' => 'LB', 'name' => 'Lebanon',              'dial' => '961', 'min' => 7,  'max' => 8],
        ['iso' => 'MY', 'name' => 'Malaysia',             'dial' => '60',  'min' => 9,  'max' => 10],
        ['iso' => 'MX', 'name' => 'Mexico',               'dial' => '52',  'min' => 10, 'max' => 10],
        ['iso' => 'MA', 'name' => 'Morocco',              'dial' => '212', 'min' => 9,  'max' => 9],
        ['iso' => 'NL', 'name' => 'Netherlands',          'dial' => '31',  'min' => 9,  'max' => 9],
        ['iso' => 'NG', 'name' => 'Nigeria',              'dial' => '234', 'min' => 10, 'max' => 10],
        ['iso' => 'NO', 'name' => 'Norway',               'dial' => '47',  'min' => 8,  'max' => 8],
        ['iso' => 'OM', 'name' => 'Oman',                 'dial' => '968', 'min' => 8,  'max' => 8],
        ['iso' => 'PK', 'name' => 'Pakistan',             'dial' => '92',  'min' => 10, 'max' => 10],
        ['iso' => 'PH', 'name' => 'Philippines',          'dial' => '63',  'min' => 10, 'max' => 10],
        ['iso' => 'PL', 'name' => 'Poland',               'dial' => '48',  'min' => 9,  'max' => 9],
        ['iso' => 'PT', 'name' => 'Portugal',             'dial' => '351', 'min' => 9,  'max' => 9],
        ['iso' => 'QA', 'name' => 'Qatar',                'dial' => '974', 'min' => 8,  'max' => 8],
        ['iso' => 'RU', 'name' => 'Russia',               'dial' => '7',   'min' => 10, 'max' => 10],
        ['iso' => 'SA', 'name' => 'Saudi Arabia',         'dial' => '966', 'min' => 9,  'max' => 9],
        ['iso' => 'SG', 'name' => 'Singapore',            'dial' => '65',  'min' => 8,  'max' => 8],
        ['iso' => 'ZA', 'name' => 'South Africa',         'dial' => '27',  'min' => 9,  'max' => 9],
        ['iso' => 'KR', 'name' => 'South Korea',          'dial' => '82',  'min' => 9,  'max' => 11],
        ['iso' => 'ES', 'name' => 'Spain',                'dial' => '34',  'min' => 9,  'max' => 9],
        ['iso' => 'SE', 'name' => 'Sweden',               'dial' => '46',  'min' => 9,  'max' => 10],
        ['iso' => 'CH', 'name' => 'Switzerland',          'dial' => '41',  'min' => 9,  'max' => 9],
        ['iso' => 'TN', 'name' => 'Tunisia',              'dial' => '216', 'min' => 8,  'max' => 8],
        ['iso' => 'TR', 'name' => 'Turkey',               'dial' => '90',  'min' => 10, 'max' => 10],
        ['iso' => 'AE', 'name' => 'United Arab Emirates', 'dial' => '971', 'min' => 9,  'max' => 9],
        ['iso' => 'GB', 'name' => 'United Kingdom',       'dial' => '44',  'min' => 10, 'max' => 10],
        ['iso' => 'US', 'name' => 'United States',        'dial' => '1',   'min' => 10, 'max' => 10],
    ];
}

function phoneCountryByDial(string $dial): ?array
{
    foreach (countryCallingCodes() as $c) {
        if ($c['dial'] === $dial) return $c;
    }
    return null;
}

/** Split a stored E.164 value (e.g. +2010…) into dial code + national number. */
function splitPhone(?string $e164): array
{
    $digits = preg_replace('/\D+/', '', (string)$e164);
    if ($digits === '') return ['dial' => '20', 'number' => ''];

    $codes = countryCallingCodes();
    usort($codes, fn($a, $b) => strlen($b['dial']) <=> strlen($a['dial']));
    foreach ($codes as $c) {
        if (strpos($digits, $c['dial']) === 0) {
            return ['dial' => $c['dial'], 'number' => substr($digits, strlen($c['dial']))];
        }
    }
    return ['dial' => '20', 'number' => $digits];
}

/**
 * Validate an optional mobile number.
 * Empty country+number → null (allowed).
 * Otherwise returns E.164 (+dial+national) or false on length/format error.
 */
function formatPhoneE164(string $dial, string $national): string|false|null
{
    $dial = preg_replace('/\D+/', '', $dial);
    $national = preg_replace('/\D+/', '', $national);
    $national = ltrim($national, '0');

    if ($dial === '' && $national === '') return null;
    if ($national === '') return null;

    $country = phoneCountryByDial($dial);
    if (!$country) return false;

    $len = strlen($national);
    if ($len < $country['min'] || $len > $country['max']) return false;

    $e164 = '+' . $country['dial'] . $national;
    return strlen($e164) <= 20 ? $e164 : false;
}

function phoneLengthHint(array $country): string
{
    if ($country['min'] === $country['max']) {
        return $country['name'] . ' mobile numbers are ' . $country['min'] . ' digits (without the country code or a leading 0).';
    }
    return $country['name'] . ' mobile numbers are ' . $country['min'] . '–' . $country['max'] . ' digits (without the country code or a leading 0).';
}

function normalizePhone(?string $phone): ?string
{
    $phone = trim((string)$phone);
    if ($phone === '') return null;
    $parts = splitPhone($phone);
    $formatted = formatPhoneE164($parts['dial'], $parts['number']);
    return $formatted ?: null;
}

/** Profession options on the subscribe-only form (not the account permission role). */
function subscribeProfessions(): array
{
    return [
        'consultant' => 'Consultant',
        'engineer'   => 'Engineer',
        'professor'  => 'Professor',
        'other'      => 'Other',
    ];
}

function subscribeProfessionLabel(?string $key, ?string $other = null): string
{
    $labels = subscribeProfessions();
    if ($key === 'other') {
        $other = trim((string)$other);
        return $other !== '' ? 'Other — ' . $other : 'Other';
    }
    return $labels[$key] ?? '';
}

function parseSubscribeProfession(array $post): array
{
    $key = (string)($post['profession'] ?? '');
    $allowed = array_keys(subscribeProfessions());
    if (!in_array($key, $allowed, true)) {
        return ['profession' => '', 'profession_other' => null, 'error' => 'Please choose your role.'];
    }
    $other = trim((string)($post['profession_other'] ?? ''));
    if ($key === 'other') {
        if ($other === '') {
            return ['profession' => 'other', 'profession_other' => null, 'error' => 'Please specify your role.'];
        }
        return ['profession' => 'other', 'profession_other' => substr($other, 0, 120), 'error' => null];
    }
    return ['profession' => $key, 'profession_other' => null, 'error' => null];
}

function getArticleComments(int $articleId): array
{
    try {
        $stmt = db()->prepare(
            'SELECT c.*, u.name AS user_name
             FROM article_comments c
             LEFT JOIN users u ON u.id = c.user_id
             WHERE c.article_id = ?
             ORDER BY c.created_at ASC, c.id ASC'
        );
        $stmt->execute([$articleId]);
        return $stmt->fetchAll();
    } catch (\Throwable $e) {
        return [];
    }
}

function addArticleComment(int $articleId, int $userId, string $body): bool
{
    $body = trim($body);
    if ($body === '' || strlen($body) > 4000) return false;
    $stmt = db()->prepare('INSERT INTO article_comments (article_id, user_id, body) VALUES (?,?,?)');
    $stmt->execute([$articleId, $userId, $body]);
    return true;
}

/**
 * Save an uploaded image into $subdir under UPLOAD_DIR.
 * Returns the relative path (e.g. "events/booth-2025-01.jpg") or null if no file was uploaded.
 */
function saveUpload(string $fieldName, string $subdir): ?string
{
    if (empty($_FILES[$fieldName]['name']) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed with error code ' . $_FILES[$fieldName]['error']);
    }

    $allowed = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'svg' => 'image/svg+xml',
    ];
    $ext = strtolower(pathinfo($_FILES[$fieldName]['name'], PATHINFO_EXTENSION));
    if (!isset($allowed[$ext])) {
        throw new RuntimeException('Only JPG, PNG, WEBP, or SVG images are allowed.');
    }

    $subdir = trim(str_replace('\\', '/', $subdir), '/');
    if (str_contains($subdir, '..')) {
        throw new RuntimeException('Invalid upload folder.');
    }

    $targetDir = rtrim(UPLOAD_DIR, '/\\') . ($subdir !== '' ? '/' . $subdir : '');
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0775, true);
    }

    $filename = bin2hex(random_bytes(8)) . '.' . $ext;
    $targetPath = $targetDir . '/' . $filename;

    if (!move_uploaded_file($_FILES[$fieldName]['tmp_name'], $targetPath)) {
        throw new RuntimeException('Could not move uploaded file.');
    }

    return $subdir !== '' ? $subdir . '/' . $filename : $filename;
}

function mediaIsRemote(?string $stored): bool
{
    $stored = trim((string)$stored);
    return $stored !== '' && (bool) preg_match('#^(https?:)?//#i', $stored);
}

/** Public URL for a stored image: remote URL as-is, or /uploads/{relative}. */
function mediaSrc(?string $stored): string
{
    $stored = trim((string)$stored);
    if ($stored === '') {
        return '';
    }
    if (mediaIsRemote($stored)) {
        return $stored;
    }
    $parts = array_map('rawurlencode', explode('/', str_replace('\\', '/', ltrim($stored, '/'))));
    $root = appRootBase();
    return ($root === '' ? '' : $root) . '/uploads/' . implode('/', $parts);
}

/** Absolute URL for OG tags and emails. */
function mediaAbsUrl(?string $stored): string
{
    $stored = trim((string)$stored);
    if ($stored === '') {
        return '';
    }
    if (mediaIsRemote($stored)) {
        return $stored;
    }
    $parts = array_map('rawurlencode', explode('/', str_replace('\\', '/', ltrim($stored, '/'))));
    return publicSiteUrl('uploads/' . implode('/', $parts));
}

function uploadUrl(?string $relativePath): ?string
{
    $src = mediaSrc($relativePath);
    return $src !== '' ? $src : null;
}

function mediaLocalPath(?string $stored): ?string
{
    $stored = trim((string)$stored);
    if ($stored === '' || mediaIsRemote($stored) || str_contains($stored, '..')) {
        return null;
    }
    $full = UPLOAD_DIR . '/' . ltrim(str_replace('\\', '/', $stored), '/');
    $base = realpath(UPLOAD_DIR);
    if (!$base || !is_file($full)) {
        return is_file($full) ? $full : null;
    }
    $real = realpath($full);
    if ($real && str_starts_with($real, $base)) {
        return $real;
    }
    return null;
}

function mediaUnlinkLocal(?string $stored): void
{
    $path = mediaLocalPath($stored);
    if ($path && is_file($path)) {
        @unlink($path);
    }
}

/**
 * Render the visual for an article/tool: a real <img> when image_url is
 * set, falling back to the legacy inline SVG icon set when it isn't (so
 * older rows that never got an image keep working). $class is applied to
 * whichever element renders.
 */
function mediaTag(?string $imageUrl, string $iconKey, string $alt = '', string $class = ''): string
{
    $src = mediaSrc($imageUrl);
    if ($src !== '') {
        return '<img src="' . e($src) . '" alt="' . e($alt) . '" class="' . e($class) . '" loading="lazy">';
    }
    return '<span class="' . e($class) . ' icon-fallback">' . iconSvg($iconKey) . '</span>';
}

/** Escape LIKE wildcards so a typed % or _ is searched literally. */
function likeEscape(string $s): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
}

/** Search words: whitespace-separated, at most 8, duplicates removed. */
function searchWords(string $query): array
{
    $words = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $out = [];
    foreach ($words as $w) {
        $w = mb_substr($w, 0, 60);
        $k = mb_strtolower($w);
        if (!isset($out[$k])) $out[$k] = $w;
        if (count($out) >= 8) break;
    }
    return array_values($out);
}

/** For each word: ids of published articles whose Markdown file contains it (files cannot be searched in SQL). */
function markdownIdsForWords(array $words): array
{
    require_once __DIR__ . '/article_markdown.php';
    $result = array_fill(0, count($words), []);
    try {
        $rows = db()->query("SELECT id, markdown_path FROM articles WHERE is_published = 1 AND markdown_path IS NOT NULL AND markdown_path <> ''")->fetchAll();
    } catch (Throwable $e) { return $result; }
    foreach ($rows as $r) {
        try { $text = mb_strtolower((string)articleMarkdownContent($r)); } catch (Throwable $e) { continue; }
        if ($text === '') continue;
        foreach ($words as $i => $w) {
            if (mb_strpos($text, mb_strtolower($w)) !== false) $result[$i][] = (int)$r['id'];
        }
    }
    return $result;
}

/** Attach ['categories' => [['id','name','slug'], ...]] (primary first) to each article row. */
function attachArticleCategories(array $rows): array
{
    if (!$rows) return $rows;
    $ids = array_map(fn($r) => (int)$r['id'], $rows);
    $map = [];
    try {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $st = db()->prepare(
            "SELECT ac.article_id, c.id, c.name, c.slug FROM article_categories ac
               JOIN categories c ON c.id = ac.category_id AND c.is_active = 1
              WHERE ac.article_id IN ($in) ORDER BY ac.is_primary DESC, c.sort_order, c.name"
        );
        $st->execute($ids);
        foreach ($st->fetchAll() as $c) $map[(int)$c['article_id']][] = ['id' => (int)$c['id'], 'name' => $c['name'], 'slug' => $c['slug']];
    } catch (Throwable $e) { /* categories not installed: no pills */ }
    foreach ($rows as &$r) $r['categories'] = $map[(int)$r['id']] ?? [];
    unset($r);
    return $rows;
}

/** Active categories that have at least one published article, with counts (for the filter chips). */
function publicCategories(): array
{
    try {
        return db()->query(
            "SELECT c.id, c.name, c.slug, COUNT(DISTINCT a.id) AS article_count
               FROM categories c
               JOIN article_categories ac ON ac.category_id = c.id
               JOIN articles a ON a.id = ac.article_id AND a.is_published = 1
              WHERE c.is_active = 1
              GROUP BY c.id, c.name, c.slug, c.sort_order
              ORDER BY c.sort_order, c.name"
        )->fetchAll();
    } catch (Throwable $e) { return []; }
}

/**
 * Categories for the landing page: name, description, published-article count and the newest article titles.
 * Categories with no published article are left out.
 */
function categoryOverview(int $previewCount = 2): array
{
    try {
        $cats = db()->query(
            "SELECT c.id, c.name, c.slug, c.description, COUNT(DISTINCT a.id) AS article_count
               FROM categories c
               JOIN article_categories ac ON ac.category_id = c.id
               JOIN articles a ON a.id = ac.article_id AND a.is_published = 1
              WHERE c.is_active = 1
              GROUP BY c.id, c.name, c.slug, c.description, c.sort_order
              ORDER BY c.sort_order, c.name"
        )->fetchAll();
        $st = db()->prepare(
            "SELECT a.title, a.slug FROM articles a
               JOIN article_categories ac ON ac.article_id = a.id
              WHERE ac.category_id = ? AND a.is_published = 1
              ORDER BY a.sort_order ASC, a.id DESC LIMIT " . max(0, $previewCount)
        );
        foreach ($cats as &$c) {
            $st->execute([(int)$c['id']]);
            $c['latest'] = $st->fetchAll();
        }
        unset($c);
        return $cats;
    } catch (Throwable $e) { return []; }
}

/**
 * Paginated article listing — used by "All Articles", /search and browse mode.
 * Filters: $topic (the article's tag) and $category (a category slug) combine with the search words.
 * Every search word must match somewhere: title, summary, intro, body sections, tag, tag names, category names,
 * or the article's Markdown file. Title matches rank first, then category/tag matches, then the usual order.
 */
function paginateArticles(string $query, int $page, int $perPage = 12, string $topic = '', string $category = ''): array
{
    $pdo     = db();
    $topic   = trim($topic);
    $category = trim($category);
    $page    = max(1, $page);
    $offset  = ($page - 1) * $perPage;
    $words   = searchWords($query);

    $where  = ['a.is_published = 1'];
    $wParam = [];
    $score  = [];
    $sParam = [];

    if ($topic !== '') { $where[] = 'a.tag = ?'; $wParam[] = $topic; }
    if ($category !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM article_categories fc JOIN categories fcc ON fcc.id = fc.category_id
                             WHERE fc.article_id = a.id AND fcc.slug = ? AND fcc.is_active = 1)';
        $wParam[] = $category;
    }

    $mdIds = $words ? markdownIdsForWords($words) : [];
    foreach ($words as $i => $w) {
        $like = '%' . likeEscape($w) . '%';
        $mdList = $mdIds[$i] ? implode(',', array_map('intval', $mdIds[$i])) : '0';
        $catExists = 'EXISTS (SELECT 1 FROM article_categories xc JOIN categories xcc ON xcc.id = xc.category_id
                               WHERE xc.article_id = a.id AND xcc.is_active = 1 AND xcc.name LIKE ?)';
        $tagExists = 'EXISTS (SELECT 1 FROM article_tags xt JOIN tags xtt ON xtt.id = xt.tag_id
                               WHERE xt.article_id = a.id AND xtt.name LIKE ?)';
        $where[] = '(a.title LIKE ? OR a.excerpt LIKE ? OR a.intro LIKE ? OR a.why_text LIKE ? OR a.physical_text LIKE ?
                     OR a.physio_text LIKE ? OR a.psycho_text LIKE ? OR a.tag LIKE ?
                     OR ' . $tagExists . ' OR ' . $catExists . ' OR a.id IN (' . $mdList . '))';
        for ($k = 0; $k < 8; $k++) $wParam[] = $like;
        $wParam[] = $like;   // tag names
        $wParam[] = $like;   // category names
        $score[]  = '(CASE WHEN a.title LIKE ? THEN 4 ELSE 0 END)';
        $sParam[] = $like;
        $score[]  = '(CASE WHEN ' . $catExists . ' THEN 2 ELSE 0 END)';
        $sParam[] = $like;
        $score[]  = '(CASE WHEN a.tag LIKE ? THEN 1 ELSE 0 END)';
        $sParam[] = $like;
    }

    $whereSql = implode(' AND ', $where);
    $select   = 'SELECT a.*' . ($score ? ', (' . implode(' + ', $score) . ') AS relevance' : '');
    $order    = $score ? 'relevance DESC, a.sort_order ASC, a.id ASC' : 'a.sort_order ASC, a.id ASC';

    $stmt = $pdo->prepare("$select FROM articles a WHERE $whereSql ORDER BY $order LIMIT ? OFFSET ?");
    $i = 1;
    foreach (array_merge($sParam, $wParam) as $p) { $stmt->bindValue($i++, $p); }
    $stmt->bindValue($i++, $perPage, PDO::PARAM_INT);
    $stmt->bindValue($i++, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = attachArticleCategories($stmt->fetchAll());

    $count = $pdo->prepare("SELECT COUNT(*) FROM articles a WHERE $whereSql");
    $count->execute($wParam);
    $total = (int)$count->fetchColumn();

    return [
        'rows'       => $rows,
        'total'      => $total,
        'page'       => $page,
        'perPage'    => $perPage,
        'totalPages' => max(1, (int)ceil($total / $perPage)),
    ];
}

/** Distinct tags across published articles, for topic filter chips + follow lists. */
function getArticleTopics(): array
{
    return db()->query("SELECT DISTINCT tag FROM articles WHERE is_published = 1 AND tag != '' ORDER BY tag ASC")->fetchAll(PDO::FETCH_COLUMN);
}

function isSubscribedToTopic(int $userId, string $topic): bool
{
    $stmt = db()->prepare('SELECT 1 FROM topic_subscriptions WHERE user_id = ? AND topic = ?');
    $stmt->execute([$userId, $topic]);
    return (bool)$stmt->fetchColumn();
}

/** All topics one user currently follows, as a flat array — cheaper than one query per chip. */
function getUserSubscribedTopics(int $userId): array
{
    $stmt = db()->prepare('SELECT topic FROM topic_subscriptions WHERE user_id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/** Toggle follow/unfollow for one user+topic. Returns the resulting state (true = now following). */
function toggleTopicSubscription(int $userId, string $topic): bool
{
    if (isSubscribedToTopic($userId, $topic)) {
        $stmt = db()->prepare('DELETE FROM topic_subscriptions WHERE user_id = ? AND topic = ?');
        $stmt->execute([$userId, $topic]);
        return false;
    }
    $stmt = db()->prepare('INSERT IGNORE INTO topic_subscriptions (user_id, topic) VALUES (?, ?)');
    $stmt->execute([$userId, $topic]);
    return true;
}

/**
 * Fixture search — FRONT-END STUB ONLY.
 *
 * This is wired up end-to-end (search.php UI, tab, form submission,
 * pagination-free result panel) so the "Fixtures" tab already works from
 * a user's point of view — it just has no backend yet. To go live: call
 * the Short Circuit fixtures API here instead of returning the stub
 * array, keeping the same return shape so search.php needs no changes:
 *   ['results' => [ ['name'=>.., 'sku'=>.., 'url'=>.., 'summary'=>..], ... ], 'stub' => false]
 */
function searchFixtures(string $query): array
{
    return [
        'results' => [],
        'stub'    => true,
        'message' => 'Fixture search will connect to the Short Circuit fixtures API soon. '
                   . 'This tab is ready and wired up — it just has nothing to query yet.',
    ];
}

/** Render a brand-styled prev/1..n/next pagination bar. $baseParams excludes 'page'. */
function renderPagination(string $basePath, array $baseParams, int $page, int $totalPages): string
{
    if ($totalPages <= 1) return '';
    $link = function (int $p) use ($basePath, $baseParams) {
        return e($basePath . '?' . http_build_query($baseParams + ['page' => $p]));
    };
    $html = '<nav class="pagination" aria-label="Pagination">';
    $html .= $page > 1 ? '<a class="page-btn" href="' . $link($page - 1) . '">‹ Prev</a>' : '<span class="page-btn disabled">‹ Prev</span>';
    $start = max(1, $page - 2);
    $end   = min($totalPages, $page + 2);
    if ($start > 1) { $html .= '<a class="page-num" href="' . $link(1) . '">1</a>'; if ($start > 2) $html .= '<span class="page-dots">…</span>'; }
    for ($p = $start; $p <= $end; $p++) {
        $html .= $p === $page ? '<span class="page-num active">' . $p . '</span>' : '<a class="page-num" href="' . $link($p) . '">' . $p . '</a>';
    }
    if ($end < $totalPages) { if ($end < $totalPages - 1) $html .= '<span class="page-dots">…</span>'; $html .= '<a class="page-num" href="' . $link($totalPages) . '">' . $totalPages . '</a>'; }
    $html .= $page < $totalPages ? '<a class="page-btn" href="' . $link($page + 1) . '">Next ›</a>' : '<span class="page-btn disabled">Next ›</span>';
    $html .= '</nav>';
    return $html;
}

function emailSectionLabel(string $text): string
{
    return '<p style="font-size:12px;font-weight:600;color:#eb1b26;margin:24px 0 8px;text-transform:uppercase;letter-spacing:.12em;">' . e($text) . '</p>';
}

function emailRichText(?string $text): string
{
    $text = trim((string)$text);
    if ($text === '') {
        return '';
    }
    return '<p style="margin:0 0 14px;">' . nl2br(e($text)) . '</p>';
}

function emailShareNoteHtml(string $fromName, string $note): string
{
    $fromName = trim($fromName);
    $note = trim($note);
    if ($fromName === '' && $note === '') {
        return '';
    }
    $who = $fromName !== '' ? e($fromName) : 'A reader';
    $html = '<div style="background:#faf7f7;border-left:3px solid #eb1b26;padding:12px 14px;margin:0 0 22px;">'
        . '<p style="margin:0 0 6px;font-size:11px;color:#888;text-transform:uppercase;letter-spacing:.08em;">Shared with you</p>'
        . '<p style="margin:0;">' . $who . ' thought you would find this useful.</p>';
    if ($note !== '') {
        $html .= '<p style="margin:10px 0 0;font-style:italic;color:#333;">“' . e($note) . '”</p>';
    }
    return $html . '</div>';
}

function emailRangesTableHtml(array $ranges): string
{
    if (!$ranges) {
        return '';
    }
    $rows = '';
    foreach ($ranges as $r) {
        $rows .= '<tr>'
            . '<td style="padding:8px 10px;border-bottom:1px solid #eee;vertical-align:top;">' . e($r['stage_label'] ?? '') . '</td>'
            . '<td style="padding:8px 10px;border-bottom:1px solid #eee;vertical-align:top;">' . e($r['environment_label'] ?? '') . '</td>'
            . '<td style="padding:8px 10px;border-bottom:1px solid #eee;vertical-align:top;font-weight:600;">' . e($r['range_text'] ?? '') . '</td>'
            . '<td style="padding:8px 10px;border-bottom:1px solid #eee;vertical-align:top;color:#666;">' . e($r['notes'] ?? '') . '</td>'
            . '</tr>';
    }
    return emailSectionLabel('Recommended Ranges')
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:13px;">'
        . '<thead><tr style="text-align:left;color:#999;font-size:11px;text-transform:uppercase;">'
        . '<th style="padding:6px 10px;border-bottom:1px solid #ddd;">Stage</th>'
        . '<th style="padding:6px 10px;border-bottom:1px solid #ddd;">Environment</th>'
        . '<th style="padding:6px 10px;border-bottom:1px solid #ddd;">Range</th>'
        . '<th style="padding:6px 10px;border-bottom:1px solid #ddd;">Notes</th>'
        . '</tr></thead><tbody>' . $rows . '</tbody></table>';
}

/**
 * Designed HTML email matching the public article page: cover, intro, why,
 * science, formula, ranges, then “To read more, visit” + permalink.
 *
 * @param array{from_name?:string,note?:string} $opts
 * @return array{html:string,subject:string}
 */
function buildArticleShareEmail(array $article, array $ranges = [], array $opts = []): array
{
    require_once __DIR__ . '/mailer.php';
    $url = articlePermalink((string)$article['slug']);
    $subscribe = shareSubscribeUrl();
    $fromName = (string)($opts['from_name'] ?? '');
    $note = (string)($opts['note'] ?? '');

    $body = emailShareNoteHtml($fromName, $note);
    $body .= emailRichText($article['intro'] ?? '');

    if (!empty($article['why_text'])) {
        $body .= emailSectionLabel('Why it matters');
        $body .= emailRichText($article['why_text']);
    }

    $sci = [
        'Physical Mechanism'   => $article['physical_text'] ?? '',
        'Physiological Impact' => $article['physio_text'] ?? '',
        'Psychological Impact' => $article['psycho_text'] ?? '',
    ];
    $sciHtml = '';
    foreach ($sci as $label => $text) {
        if (trim((string)$text) === '') {
            continue;
        }
        $sciHtml .= '<p style="margin:16px 0 4px;font-size:14px;font-weight:700;color:#111;">' . e($label) . '</p>'
            . emailRichText($text);
    }
    if ($sciHtml !== '' || !empty($article['formula_text'])) {
        $body .= emailSectionLabel('The Science');
        if (!empty($article['formula_text'])) {
            $body .= '<div style="background:#f5f5f5;border-left:3px solid #eb1b26;padding:12px 14px;margin:8px 0 16px;font-family:Consolas,Monaco,monospace;font-size:14px;">'
                . e($article['formula_text']);
            if (!empty($article['formula_note'])) {
                $body .= '<div style="font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#666;margin-top:8px;">' . e($article['formula_note']) . '</div>';
            }
            $body .= '</div>';
        }
        $body .= $sciHtml;
    }

    $body .= emailRangesTableHtml($ranges);

    if (!empty($article['simulator_url'])) {
        $simLabel = trim((string)($article['simulator_label'] ?? '')) ?: 'Open the full live simulator';
        $body .= emailSectionLabel('Test it live');
        $body .= '<p style="margin:0 0 8px;">See this parameter in action, across every stage and environment, in the interactive simulator.</p>';
        $body .= emailButton((string)$article['simulator_url'], $simLabel);
    }

    $body .= emailReadMoreBlock($url, 'To read more, visit');
    $body .= '<p style="margin:8px 0 0;font-size:13px;color:#666;">Want new lighting guides in your inbox?</p>';
    $body .= emailButton($subscribe, 'Subscribe (free)');

    $title = (string)$article['title'];
    $preheader = firstWords((string)($article['intro'] ?? $article['excerpt'] ?? $title), 28);
    $html = siteEmailLayout($title, $body, [
        'preheader' => $preheader,
        'hero'      => !empty($article['image_url']) ? mediaAbsUrl($article['image_url']) : '',
        'hero_alt'  => $title,
        'eyebrow'   => 'Article' . (!empty($article['tag']) ? ' — ' . $article['tag'] : ''),
    ]);

    $subject = $fromName !== '' ? ($fromName . ' shared: ' . $title) : $title;
    return ['html' => $html, 'subject' => $subject];
}

/**
 * Designed HTML email for an event recap: description, gallery, then visit link.
 *
 * @param array{from_name?:string,note?:string} $opts
 * @return array{html:string,subject:string}
 */
function buildEventShareEmail(array $event, array $images = [], array $opts = []): array
{
    require_once __DIR__ . '/mailer.php';
    $url = eventPermalink((int)$event['id']);
    $subscribe = shareSubscribeUrl();
    $fromName = (string)($opts['from_name'] ?? '');
    $note = (string)($opts['note'] ?? '');
    $title = (string)$event['name'];
    $year = trim((string)($event['year'] ?? ''));

    $body = emailShareNoteHtml($fromName, $note);
    $body .= emailRichText($event['description'] ?? '');

    $shown = 0;
    foreach ($images as $i => $img) {
        if ($i === 0) {
            continue;
        }
        if ($shown >= 8) {
            break;
        }
        $src = mediaAbsUrl($img['image_path'] ?? '');
        if ($src === '') {
            continue;
        }
        $alt = trim((string)($img['caption'] ?? '')) ?: $title;
        $body .= '<img src="' . e($src) . '" alt="' . e($alt) . '" width="504" '
            . 'style="width:100%;max-width:504px;height:auto;display:block;margin:0 0 12px;border:0;">';
        $shown++;
    }

    $body .= emailReadMoreBlock($url, 'To read more, visit');
    $body .= emailButton($subscribe, 'Subscribe (free)');

    $html = siteEmailLayout($title, $body, [
        'preheader' => firstWords((string)($event['description'] ?? $title), 28),
        'hero'      => $images ? mediaAbsUrl($images[0]['image_path'] ?? '') : '',
        'hero_alt'  => $title,
        'eyebrow'   => 'Event' . ($year !== '' ? ' — ' . $year : ''),
    ]);

    $subject = $fromName !== '' ? ($fromName . ' shared: ' . $title) : $title;
    return ['html' => $html, 'subject' => $subject];
}

/**
 * Email every subscribed user that a new article is live — global
 * subscribers plus anyone specifically following this article's topic
 * (tag) — then mark it notified so the admin "Notify Subscribers" button
 * doesn't double-send. Each recipient gets exactly one email even if
 * they're both globally subscribed and following the topic.
 * Returns the number of emails sent.
 */
function notifySubscribers(array $article): int
{
    require_once __DIR__ . '/mailer.php';
    $pdo = db();

    $stmt = $pdo->prepare(
        'SELECT DISTINCT u.email, u.name, u.unsubscribe_token
         FROM users u
         LEFT JOIN topic_subscriptions t ON t.user_id = u.id AND t.topic = ?
         WHERE u.is_subscribed = 1 OR t.id IS NOT NULL'
    );
    $stmt->execute([$article['tag']]);
    $users = $stmt->fetchAll();

    // Range table rows for this article (same data shown on the admin edit screen).
    $stmt = $pdo->prepare('SELECT stage_label, environment_label, range_text, notes FROM article_ranges WHERE article_id = ? ORDER BY sort_order ASC, id ASC');
    $stmt->execute([$article['id']]);
    $ranges = $stmt->fetchAll();

    $url = articlePermalink($article['slug']);

    // --- Content blocks built once, reused for every recipient ---

    $imageHtml = '';
    if (!empty($article['image_url'])) {
        $imageHtml = '<img src="' . e(mediaAbsUrl($article['image_url'])) . '" alt="' . e($article['title']) . '" '
                   . 'style="width:100%;max-width:512px;height:auto;border-radius:6px;display:block;margin:0 0 20px;">';
    }

    $whyHtml = '';
    if (!empty($article['why_text'])) {
        $whyHtml = '<p style="font-size:13px;font-weight:600;color:#eb1b26;margin:20px 0 4px;text-transform:uppercase;letter-spacing:.04em;">Why it matters</p>'
                 . '<p>' . nl2br(e($article['why_text'])) . '</p>';
    }

    $formulaHtml = '';
    if (!empty($article['formula_text'])) {
        $formulaHtml = '<div style="background:#f5f5f5;border-left:3px solid #eb1b26;padding:10px 14px;margin:16px 0;font-family:monospace;font-size:14px;">'
                      . e($article['formula_text'])
                      . (!empty($article['formula_note']) ? '<div style="font-family:Arial,sans-serif;font-size:12px;color:#666;margin-top:6px;">' . e($article['formula_note']) . '</div>' : '')
                      . '</div>';
    }

    $rangesHtml = '';
    if ($ranges) {
        $rows = '';
        foreach ($ranges as $r) {
            $rows .= '<tr>'
                   . '<td style="padding:6px 10px;border-bottom:1px solid #eee;">' . e($r['stage_label']) . '</td>'
                   . '<td style="padding:6px 10px;border-bottom:1px solid #eee;">' . e($r['environment_label']) . '</td>'
                   . '<td style="padding:6px 10px;border-bottom:1px solid #eee;font-weight:600;">' . e($r['range_text']) . '</td>'
                   . '<td style="padding:6px 10px;border-bottom:1px solid #eee;color:#666;">' . e($r['notes'] ?? '') . '</td>'
                   . '</tr>';
        }
        $rangesHtml = '<p style="font-size:13px;font-weight:600;color:#eb1b26;margin:20px 0 4px;text-transform:uppercase;letter-spacing:.04em;">Recommended ranges</p>'
                    . '<table style="width:100%;border-collapse:collapse;font-size:13px;">'
                    . '<thead><tr style="text-align:left;color:#999;font-size:11px;text-transform:uppercase;">'
                    . '<th style="padding:6px 10px;">Stage</th><th style="padding:6px 10px;">Environment</th><th style="padding:6px 10px;">Range</th><th style="padding:6px 10px;">Notes</th>'
                    . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    $sent = 0;
    foreach ($users as $u) {
        $unsubUrl = publicSiteUrl('unsubscribe?token=' . urlencode($u['unsubscribe_token']));
        $body = '<p>Hi ' . e($u['name']) . ',</p>'
              . '<p>A new lighting guide just went live' . ($article['tag'] ? ' in <strong>' . e($article['tag']) . '</strong>' : '') . ':</p>'
              . $imageHtml
              . '<p style="font-size:17px;font-weight:bold;">' . e($article['title']) . '</p>'
              . '<p>' . e($article['excerpt']) . '</p>'
              . $whyHtml
              . $formulaHtml
              . $rangesHtml
              . '<p style="margin-top:20px;"><a href="' . e($url) . '" style="display:inline-block;background:#eb1b26;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;">Read it →</a></p>'
              . '<p style="font-size:11px;color:#999;">Don\'t want these emails? <a href="' . e($unsubUrl) . '">Unsubscribe</a>.</p>';
        if (sendMail($u['email'], 'New guide: ' . $article['title'], siteEmailLayout('New Lighting Guide Published', $body, [
            'preheader' => $article['title'] . ' — new lighting guide from Short Circuit Company.',
            'unsubscribe' => $unsubUrl,
        ]), ['category' => 'marketing', 'unsubscribe' => $unsubUrl])) {
            $sent++;
        }
    }

    $stmt = $pdo->prepare('UPDATE articles SET notified_at = NOW() WHERE id = ?');
    $stmt->execute([$article['id']]);

    return $sent;
}

/* ---------------------------------------------------------------
 * Roles & community-topic moderation
 * --------------------------------------------------------------- */

/** Fixed role list, lowest to highest power. `admin` = full admin / high board. */
function allRoles(): array
{
    return ['client', 'employee', 'leader', 'admin'];
}

function roleLabel(string $role): string
{
    $labels = ['client' => 'Client', 'employee' => 'Employee (SC)', 'leader' => 'Leader', 'admin' => 'Full Admin / High Board'];
    return $labels[$role] ?? ucfirst($role);
}

/**
 * All role_permissions rows keyed by role. `admin` is always forced to
 * every permission = 1 in the returned array even if the DB row was
 * edited down, so the top tier can never accidentally lock itself out.
 */
function getRolePermissions(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;

    $rows = db()->query('SELECT * FROM role_permissions')->fetchAll(PDO::FETCH_ASSOC);
    $byRole = [];
    foreach (allRoles() as $r) {
        $byRole[$r] = ['role' => $r, 'can_post_topics' => 0, 'can_moderate_topics' => 0, 'auto_publish_topics' => 0];
    }
    foreach ($rows as $row) {
        $byRole[$row['role']] = $row;
    }
    $byRole['admin']['can_post_topics']     = 1;
    $byRole['admin']['can_moderate_topics'] = 1;
    $byRole['admin']['auto_publish_topics'] = 1;

    $cache = $byRole;
    return $cache;
}

function roleCan(string $role, string $permission): bool
{
    $perms = getRolePermissions();
    return !empty($perms[$role][$permission]);
}

/** Whether this specific logged-in user's own topics should skip moderation. */
function userAutoPublishes(array $user): bool
{
    if (!empty($user['is_preapproved'])) return true;
    return roleCan($user['role'] ?? 'client', 'auto_publish_topics');
}

/** Make a unique slug for discussion_topics by appending -2, -3, ... on collision. */
function uniqueTopicSlug(string $title, int $excludeId = 0): string
{
    $base = slugify($title) ?: 'topic';
    $slug = $base;
    $i = 2;
    $pdo = db();
    while (true) {
        $stmt = $pdo->prepare('SELECT id FROM discussion_topics WHERE slug = ? AND id != ?');
        $stmt->execute([$slug, $excludeId]);
        if (!$stmt->fetch()) return $slug;
        $slug = $base . '-' . $i++;
    }
}

/** Distinct categories used by community topics so far, for the browse filter. */
function getDiscussionCategories(): array
{
    return db()->query("SELECT DISTINCT category FROM discussion_topics WHERE status = 'approved' AND category != '' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Email a topic's author once it's been accepted or rejected. Called
 * right after the status UPDATE from both the leader moderation queue
 * (public/moderate.php) and the admin dashboard (admin/topics.php).
 * Silently no-ops if the topic/author can't be found — moderation should
 * never fail just because a notification couldn't be sent.
 */
function notifyTopicDecision(int $topicId, string $decision, ?string $reason = null): bool
{
    require_once __DIR__ . '/mailer.php';

    $stmt = db()->prepare(
        'SELECT t.title, t.slug, u.name, u.email FROM discussion_topics t
         JOIN users u ON u.id = t.user_id WHERE t.id = ?'
    );
    $stmt->execute([$topicId]);
    $row = $stmt->fetch();
    if (!$row) return false;

    if ($decision === 'approved') {
        $url = topicPermalink($row['slug']);
        $body = '<p>Hi ' . e($row['name']) . ',</p>'
              . '<p>Your topic is now live on the Community page:</p>'
              . '<p style="font-size:17px;font-weight:bold;">' . e($row['title']) . '</p>'
              . '<p><a href="' . e($url) . '" style="display:inline-block;background:#eb1b26;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;">View it →</a></p>';
        return sendMail($row['email'], 'Your topic was accepted: ' . $row['title'], siteEmailLayout('Topic Accepted', $body, [
            'preheader' => 'Your community topic is now live on the Short Circuit lighting blog.',
        ]));
    }

    if ($decision === 'rejected') {
        $body = '<p>Hi ' . e($row['name']) . ',</p>'
              . '<p>Your topic wasn\'t accepted for the Community page:</p>'
              . '<p style="font-size:17px;font-weight:bold;">' . e($row['title']) . '</p>'
              . ($reason ? '<p><strong>Reason:</strong> ' . e($reason) . '</p>' : '')
              . '<p>You can edit and resubmit any time from your account page.</p>';
        return sendMail($row['email'], 'Your topic needs changes: ' . $row['title'], siteEmailLayout('Topic Not Accepted', $body, [
            'preheader' => 'An update on your community topic from Short Circuit Company.',
        ]));
    }

    return false;
}

/** Inline SVG icon set shared by the public site and the admin dashboard. */
function iconSvg(string $key): string
{
    $icons = [
        'cri' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="32" cy="32" r="22"/><path d="M32 10 A22 22 0 0 1 51 42"/><circle cx="32" cy="32" r="6" fill="currentColor" stroke="none"/></svg>',
        'cct' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M26 8h12v30a10 10 0 1 1-12 0V8z"/><path d="M26 18h12"/><circle cx="32" cy="46" r="5" fill="currentColor" stroke="none"/></svg>',
        'lux' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="32" cy="32" r="11"/><path d="M32 6v8M32 50v8M6 32h8M50 32h8M14 14l6 6M44 44l6 6M50 14l-6 6M20 44l-6 6"/></svg>',
        'lumens' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M32 8a16 16 0 0 0-9 29c2 1.5 3 3.5 3 6v3h12v-3c0-2.5 1-4.5 3-6a16 16 0 0 0-9-29z"/><path d="M26 54h12M28 60h8"/></svg>',
        'ugr' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M6 32s10-16 26-16 26 16 26 16-10 16-26 16S6 32 6 32z"/><circle cx="32" cy="32" r="7"/></svg>',
        'flicker' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M6 40l10-20 8 16 8-24 8 24 8-12 10 16"/></svg>',
        'uniformity' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3"><rect x="8" y="8" width="20" height="20"/><rect x="36" y="8" width="20" height="20" opacity=".4"/><rect x="8" y="36" width="20" height="20" opacity=".7"/><rect x="36" y="36" width="20" height="20" opacity=".55"/></svg>',
        'melanopic' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><circle cx="32" cy="32" r="24"/><path d="M32 18v14l10 6"/></svg>',
        'vertical' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><rect x="14" y="8" width="36" height="48" rx="2"/><path d="M32 48V16M26 22l6-6 6 6"/></svg>',
        'exposure' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M18 8h28M18 56h28M20 8c0 14 24 14 24 28s-24 14-24 28M44 8c0 14-24 14-24 28s24 14 24 28" opacity=".85"/></svg>',
        'standard' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M32 6l20 8v16c0 14-9 24-20 28C21 54 12 44 12 30V14z"/><path d="M24 32l6 6 12-12"/></svg>',
        'compare' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M32 8L8 20l24 12 24-12z"/><path d="M8 32l24 12 24-12M8 44l24 12 24-12"/></svg>',
        'xr' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="22" width="52" height="24" rx="8"/><circle cx="22" cy="34" r="5"/><circle cx="42" cy="34" r="5"/><path d="M27 34h10"/></svg>',
        'lux2' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><rect x="10" y="10" width="44" height="34" rx="3"/><path d="M18 44v6h28v-6M22 24l7 7 13-13"/></svg>',
        'school' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M6 24L32 12l26 12-26 12z"/><path d="M16 30v14c0 4 8 8 16 8s16-4 16-8V30"/></svg>',
        'dialux' => '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><rect x="8" y="14" width="48" height="36" rx="3"/><path d="M8 24h48"/><circle cx="20" cy="19" r="1.5" fill="currentColor" stroke="none"/><circle cx="26" cy="19" r="1.5" fill="currentColor" stroke="none"/><path d="M18 38l8-8 6 6 12-12"/></svg>',
    ];
    return $icons[$key] ?? $icons['standard'];
}

ensureFrontendSchema();