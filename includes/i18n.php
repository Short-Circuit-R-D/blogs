<?php
/**
 * Bilingual AR / EN localization helper.
 *
 * Resolution order:
 *   1. ?lang=ar|en query parameter (persisted to session + 1-year cookie)
 *   2. $_SESSION['site_lang']
 *   3. $_COOKIE['site_lang']
 *   4. 'en' (default)
 */

function initSiteLang(): string
{
    static $lang = null;
    if ($lang !== null) {
        return $lang;
    }

    $chosen = null;
    if (isset($_GET['lang']) && is_string($_GET['lang'])) {
        $q = strtolower(trim($_GET['lang']));
        if ($q === 'ar' || $q === 'en') {
            $chosen = $q;
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['site_lang'] = $chosen;
            }
            if (!headers_sent()) {
                setcookie('site_lang', $chosen, [
                    'expires'  => time() + 31536000,
                    'path'     => '/',
                    'samesite' => 'Lax',
                ]);
            }
        }
    }

    if ($chosen === null && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['site_lang'])) {
        $s = strtolower((string)$_SESSION['site_lang']);
        if ($s === 'ar' || $s === 'en') $chosen = $s;
    }

    if ($chosen === null && !empty($_COOKIE['site_lang'])) {
        $c = strtolower((string)$_COOKIE['site_lang']);
        if ($c === 'ar' || $c === 'en') $chosen = $c;
    }

    $lang = $chosen ?? 'en';
    return $lang;
}

function currentLang(): string
{
    return initSiteLang();
}

function isRtl(): bool
{
    return currentLang() === 'ar';
}

function i18nMessages(string $lang): array
{
    static $cache = [];
    if (!isset($cache[$lang])) {
        $file = __DIR__ . '/lang/' . ($lang === 'ar' ? 'ar' : 'en') . '.php';
        $cache[$lang] = is_file($file) ? (array)require $file : [];
    }
    return $cache[$lang];
}

/** Translate a UI key, falling back to English, then $fallback, then $key. */
function t(string $key, ?string $fallback = null): string
{
    $lang = currentLang();
    $msgs = i18nMessages($lang);
    if (array_key_exists($key, $msgs)) {
        return (string)$msgs[$key];
    }
    if ($lang !== 'en') {
        $en = i18nMessages('en');
        if (array_key_exists($key, $en)) {
            return (string)$en[$key];
        }
    }
    return $fallback ?? $key;
}

/** Build a URL that stays on the current page while switching language. */
function langSwitchUrl(string $targetLang): string
{
    $targetLang = $targetLang === 'ar' ? 'ar' : 'en';
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $parts = parse_url($uri);
    $path = $parts['path'] ?? '/';
    $params = [];
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $params);
    }
    $params['lang'] = $targetLang;
    $qs = http_build_query($params);
    return $path . ($qs !== '' ? '?' . $qs : '');
}

/** Return the Arabic value when AR is active and non-empty; otherwise return the base (EN) field. */
function localizedField(array $row, string $field): string
{
    if (currentLang() === 'ar') {
        $ar = trim((string)($row[$field . '_ar'] ?? ''));
        if ($ar !== '') {
            return (string)$row[$field . '_ar'];
        }
    }
    return (string)($row[$field] ?? '');
}

/** Pick the right Markdown body for the current language (with graceful EN fallback). */
function localizedArticleMarkdown(array $article): string
{
    if (!function_exists('articleMarkdownAbsolutePath')) {
        require_once __DIR__ . '/article_markdown.php';
    }
    if (currentLang() === 'ar' && !empty($article['markdown_path_ar'])) {
        $p = articleMarkdownAbsolutePath((string)$article['markdown_path_ar']);
        if ($p && is_file($p)) {
            return (string)file_get_contents($p);
        }
    }
    $enPath = articleMarkdownAbsolutePath($article['markdown_path'] ?? null);
    return ($enPath && is_file($enPath)) ? (string)file_get_contents($enPath) : '';
}

/** True when an article row has Arabic metadata filled in. */
function articleHasArabic(array $article): bool
{
    return trim((string)($article['title_ar'] ?? '')) !== ''
        && trim((string)($article['excerpt_ar'] ?? '')) !== '';
}
