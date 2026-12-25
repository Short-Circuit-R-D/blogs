<?php
/** CMS bridge for the standalone block editor. */
require_once __DIR__ . '/../../../includes/functions.php';
require_once __DIR__ . '/../../../includes/permissions.php';
require_once __DIR__ . '/../../../includes/settings.php';

require_once __DIR__ . '/../../../includes/session.php';

function sc_require_admin(): void
{
    if (empty($_SESSION['admin'])) sc_json(['error' => 'Admin login required'], 401);
}

/*
 * What a dashboard login may do in the editor (permission engine, B5). The acting person is the staff user linked to the
 * admin session (currentUserId()). The slugs used: articles.create, articles.update_own, articles.update_any,
 * articles.view_any, articles.delete_any, articles.publish.
 */

/** May this login open the editor at all? */
function sc_can_use_editor(): bool
{
    return can('articles.create') || can('articles.update_own') || can('articles.update_any');
}

/** Every editor endpoint: signed in to the dashboard AND allowed to use the editor (JSON 401 / 403 otherwise). */
function sc_require_editor_access(): void
{
    sc_require_admin();
    if (!sc_can_use_editor()) {
        sc_json(['error' => 'Your account is not allowed to use the Article Creator.'], 403);
    }
}

/**
 * May this login change the text of this CMS article? Needs articles.update_any, or articles.update_own on your own article.
 * A LIVE article only changes after review, so editing it here also needs articles.publish
 * (unless the dashboard setting review.edits_need_review is off). Everyone else uses the Edit form on the public site.
 */
function sc_can_edit_article(array $article): bool
{
    $uid = currentUserId();
    if ($uid === null) return false;
    $owner = (isset($article['author_user_id']) && $article['author_user_id'] !== null) ? (int)$article['author_user_id'] : null;
    if (!userCanOwnOrAny($uid, 'articles.update', $owner)) return false;
    if (!empty($article['is_published']) && settingBool('review.edits_need_review', true) && !userCan($uid, 'articles.publish')) return false;
    return true;
}

/** Why sc_can_edit_article() said no, for the error message. */
function sc_edit_denied_message(array $article): string
{
    if (!empty($article['is_published']) && settingBool('review.edits_need_review', true) && !can('articles.publish')) {
        return 'This article is live, and changes to a live article are reviewed first. Edit it from My Account on the site (it is sent to a reviewer), or ask someone who may publish.';
    }
    return 'You are not allowed to edit this article.';
}

/** The CMS article whose Markdown file is $filename, or null when the file is a free-standing draft. */
function sc_cms_article_by_file(string $filename): ?array
{
    $rel = sc_article_relative_path($filename);
    $stmt = db()->prepare('SELECT id, uuid, slug, title, title_ar, markdown_path, markdown_path_ar, author_user_id, is_published FROM articles WHERE markdown_path = ? OR markdown_path_ar = ? LIMIT 1');
    $stmt->execute([$rel, $rel]);
    return $stmt->fetch() ?: null;
}

/**
 * May this login read this file? Staff with articles.view_any or update_any read everything; others read free-standing drafts
 * and the files of their own articles.
 */
function sc_can_read_file(string $filename): bool
{
    if (can('articles.view_any') || can('articles.update_any')) return true;
    $a = sc_cms_article_by_file($filename);
    if ($a === null) return sc_can_use_editor();
    $uid = currentUserId();
    return $uid !== null && $a['author_user_id'] !== null && (int)$a['author_user_id'] === $uid;
}

/**
 * CSRF protection for the editor's write endpoints.
 * The token lives in the admin session, is printed into art/index.php, and the
 * editor sends it back as the X-CSRF-Token header on every POST.
 */
function sc_csrf_token(): string
{
    if (empty($_SESSION['sc_art_csrf']) || !is_string($_SESSION['sc_art_csrf'])) {
        $_SESSION['sc_art_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['sc_art_csrf'];
}

function sc_require_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['sc_art_csrf'] ?? '';
    if (!is_string($sent) || $sent === '' || !is_string($expected) || $expected === '' || !hash_equals($expected, $sent)) {
        sc_json(['error' => 'Invalid or missing security token. Reload the editor and try again.'], 403);
    }
}

function sc_article_relative_path(string $filename): string
{
    return 'art/articles/' . basename(sc_article_path($filename));
}

function sc_cms_article(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, uuid, slug, title, title_ar, tag, tag_ar, excerpt, excerpt_ar, markdown_path, markdown_path_ar, author_user_id, is_published FROM articles WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * Same as sc_cms_article() but looked up by the article's public UUID.
 * Validated with a strict v4 regex before it reaches SQL; unknown/invalid -> null.
 * (Admin-only: the editor host page already requires an admin session.)
 */
function sc_cms_article_by_uuid(string $uuid): ?array
{
    $uuid = strtolower(trim($uuid));
    if (!isUuid($uuid) || !articleUuidColumnExists()) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, uuid, slug, title, title_ar, tag, tag_ar, excerpt, excerpt_ar, markdown_path, markdown_path_ar, author_user_id, is_published FROM articles WHERE uuid = ?');
    $stmt->execute([$uuid]);
    return $stmt->fetch() ?: null;
}


/** A slug no other article uses (same rule as ccUniqueArticleSlug, kept here so /art does not load the community code). */
function sc_unique_slug(string $title, string $fallback = 'article'): string
{
    $base = substr(slugify($title), 0, 70);
    if ($base === '' || isUuidV4($base)) $base = slugify($fallback);
    if ($base === '' || isUuidV4($base)) $base = 'article';
    $slug = $base;
    $i = 2;
    $stmt = db()->prepare('SELECT id FROM articles WHERE slug = ?');
    while (true) {
        $stmt->execute([$slug]);
        if (!$stmt->fetch()) return $slug;
        $slug = $base . '-' . $i++;
    }
}

/** Working title of a Markdown body: its first "# " heading, or ''. */
function sc_md_title(string $md): string
{
    $md = preg_replace('/^---\n.*?\n---\n?/s', '', str_replace("\r\n", "\n", $md));
    return preg_match('/^#\s+(.+)$/mu', $md, $m) ? trim($m[1]) : '';
}

/** First plain paragraph of a Markdown body, cut to $max characters (used as the first excerpt). */
function sc_md_excerpt(string $md, int $max = 280): string
{
    $md = preg_replace('/^---\n.*?\n---\n?/s', '', str_replace("\r\n", "\n", $md));
    foreach (preg_split('/\n{2,}/', $md) as $para) {
        $para = trim(preg_replace('/^:::.*$/m', '', $para));
        if ($para === '' || preg_match('/^(#|>|```|\||!\[|[-*+]\s|\d+\.\s|---)/u', $para)) continue;
        $para = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/u', '$1', $para);
        $para = trim(preg_replace('/[*_`~]+|\s+/u', ' ', $para));
        if ($para === '') continue;
        return mb_strlen($para) > $max ? rtrim(mb_substr($para, 0, $max - 1)) . '…' : $para;
    }
    return '';
}

/** The fields the Details panel edits, as JSON-ready data. */
function sc_article_meta(array $a): array
{
    $full = db()->prepare('SELECT id, uuid, slug, title, title_ar, tag, tag_ar, excerpt, excerpt_ar, markdown_path, markdown_path_ar, is_published FROM articles WHERE id = ?');
    $full->execute([(int)$a['id']]);
    $r = $full->fetch() ?: $a;
    require_once __DIR__ . '/../../../includes/taxonomy.php';
    $cats = [];
    if (can('articles.categorize')) {
        $current = array_map(fn($c) => (int)$c['id'], taxArticleCategories((int)$r['id']));
        foreach (categoriesList(false) as $c) {
            $cid = (int)$c['id'];
            if (!(int)$c['is_active'] && !in_array($cid, $current, true)) continue;
            $cats[] = ['id' => $cid, 'name' => (string)$c['name'], 'checked' => in_array($cid, $current, true),
                       'allowed' => categoryAllowedForUser((int)currentUserId(), $cid)];
        }
    }
    return [
        'categories'       => $cats,
        'max_categories'   => settingInt('categories.max_per_article', 1),
        'article_id'       => (int)$r['id'],
        'uuid'             => (string)($r['uuid'] ?? ''),
        'slug'             => (string)$r['slug'],
        'title'            => (string)$r['title'],
        'title_ar'         => (string)($r['title_ar'] ?? ''),
        'tag'              => (string)($r['tag'] ?? ''),
        'tag_ar'           => (string)($r['tag_ar'] ?? ''),
        'excerpt'          => (string)($r['excerpt'] ?? ''),
        'excerpt_ar'       => (string)($r['excerpt_ar'] ?? ''),
        'markdown_path'    => (string)($r['markdown_path'] ?? ''),
        'markdown_path_ar' => (string)($r['markdown_path_ar'] ?? ''),
        'is_published'     => (int)$r['is_published'],
        'can_publish'      => can('articles.publish'),
    ];
}
