<?php
/**
 * Community content helpers: Markdown rendering for user-written topics and
 * articles, article-submission permissions, publishing and notifications.
 * Short Circuit Company
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/article_markdown.php';

/** Whether a column exists (cached) — lets the code deploy before the migration runs. */
function ccColumnExists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (!isset($cache[$key])) {
        try {
            $stmt = db()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $stmt->execute([$table, $column]);
            $cache[$key] = (int)$stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            $cache[$key] = false;
        }
    }
    return $cache[$key];
}

function ccTableExists(string $table): bool
{
    static $cache = [];
    if (!isset($cache[$table])) {
        try {
            $stmt = db()->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
            $stmt->execute([$table]);
            $cache[$table] = (int)$stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            $cache[$table] = false;
        }
    }
    return $cache[$table];
}

/**
 * Render user-written Markdown to HTML with the site's article renderer.
 * Every link a visitor wrote is marked nofollow/ugc so community posts can't be
 * used for link spam. (The renderer already HTML-escapes all text.)
 */
function renderUserMarkdown(string $markdown): string
{
    ob_start();
    renderArticleMarkdown($markdown);
    $html = (string)ob_get_clean();
    return str_replace('rel="noopener noreferrer"', 'rel="nofollow ugc noopener noreferrer"', $html);
}

/** Plain-text version of Markdown for meta descriptions and excerpts. */
function markdownPlainText(string $markdown, int $max = 180): string
{
    $t = preg_replace('/<!--[\s\S]*?-->|^:::.*$/m', ' ', $markdown) ?? $markdown;
    $t = preg_replace('/!\[[^\]]*\]\([^)]*\)(\{[^}]*\})?/', ' ', $t) ?? $t;
    $t = preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $t) ?? $t;
    $t = preg_replace('/^```.*$/m', ' ', $t) ?? $t;
    $t = preg_replace('/^\s*(#{1,4}|>|[-*+]|\d+\.|\|)\s*/m', '', $t) ?? $t;
    $t = preg_replace('/[*`|_]+|^-{3,}$/m', '', $t) ?? $t;
    $t = trim(preg_replace('/\s+/', ' ', $t) ?? $t);
    return function_exists('mb_substr') ? mb_substr($t, 0, $max) : substr($t, 0, $max);
}

/**
 * @deprecated LEGACY (users.role + role_permissions). Replaced by userCan($id, 'articles.create'); unused since update 5, removed in B8.
 * Admin always may; other roles follow role_permissions.can_post_articles (toggle on the admin Roles page).
 */
function userCanSubmitArticles(array $user): bool
{
    if (($user['role'] ?? '') === 'admin') return true;
    if (!ccColumnExists('role_permissions', 'can_post_articles') || !ccTableExists('article_submissions')) return false;
    try {
        $stmt = db()->prepare('SELECT can_post_articles FROM role_permissions WHERE role = ?');
        $stmt->execute([$user['role'] ?? 'client']);
        return (int)$stmt->fetchColumn() === 1;
    } catch (Throwable $e) {
        return false;
    }
}

/** @deprecated LEGACY. Replaced by userCan($id, 'articles.publish'); unused since update 5, removed in B8. Pre-approved users (and admins) skip review for articles. */
function userArticlesAutoPublish(array $user): bool
{
    return !empty($user['is_preapproved']) || ($user['role'] ?? '') === 'admin';
}

function ccUniqueArticleSlug(string $title): string
{
    $base = substr(slugify($title), 0, 70);
    if ($base === '' || isUuidV4($base)) $base = 'community-article';
    $slug = $base;
    $i = 2;
    $stmt = db()->prepare('SELECT id FROM articles WHERE slug = ?');
    while (true) {
        $stmt->execute([$slug]);
        if (!$stmt->fetch()) return $slug;
        $slug = $base . '-' . $i++;
    }
}

/**
 * @deprecated LEGACY (article_submissions). Replaced by awApprove() in includes/article_workflow.php; unused since update 5, removed in B8.
 * Turn an approved submission into a live article: row in `articles` plus its
 * Markdown file in art/articles/ (the same layout the Article Creator uses).
 * Returns ['ok' => bool, 'article_id' => int, 'error' => string].
 */
function publishArticleSubmission(int $submissionId, string $decidedBy): array
{
    $pdo = db();
    $root = dirname(__DIR__);
    $dir = $root . '/art/articles';
    $file = null;
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM article_submissions WHERE id = ? FOR UPDATE');
        $stmt->execute([$submissionId]);
        $sub = $stmt->fetch();
        if (!$sub) { $pdo->rollBack(); return ['ok' => false, 'article_id' => 0, 'error' => 'Submission not found.']; }
        if ($sub['status'] === 'approved' && !empty($sub['article_id'])) { $pdo->commit(); return ['ok' => true, 'article_id' => (int)$sub['article_id'], 'error' => '']; }
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) { $pdo->rollBack(); return ['ok' => false, 'article_id' => 0, 'error' => 'The article folder is not writable.']; }

        $slug = ccUniqueArticleSlug((string)$sub['title']);
        $withUuid = articleUuidColumnExists();
        $withAuthor = ccColumnExists('articles', 'author_user_id');
        $cols = ($withUuid ? 'uuid, ' : '') . 'slug, tag, icon, title, excerpt, intro, why_text, is_published, sort_order' . ($withAuthor ? ', author_user_id' : '');
        $vals = array_merge(
            $withUuid ? [newUuidV4()] : [],
            [$slug, $sub['topic'] ?: 'Community', 'standard', $sub['title'], $sub['excerpt'], $sub['excerpt'], '', 1, 0],
            $withAuthor ? [(int)$sub['user_id']] : []
        );
        $ph = implode(',', array_fill(0, count($vals), '?'));
        $pdo->prepare("INSERT INTO articles ($cols) VALUES ($ph)")->execute($vals);
        $articleId = (int)$pdo->lastInsertId();

        $name = $slug . '-' . $articleId . '.md';
        $file = $dir . '/' . $name;
        $md = str_replace("\r\n", "\n", (string)$sub['markdown']);
        if (file_put_contents($file, rtrim($md) . "\n") === false) {
            throw new RuntimeException('Could not write the article file.');
        }
        $pdo->prepare('UPDATE articles SET markdown_path = ? WHERE id = ?')->execute(['art/articles/' . $name, $articleId]);
        $pdo->prepare("UPDATE article_submissions SET status = 'approved', reject_reason = NULL, decided_by = ?, decided_at = NOW(), article_id = ? WHERE id = ?")
            ->execute([$decidedBy, $articleId, $submissionId]);
        $pdo->commit();
        return ['ok' => true, 'article_id' => $articleId, 'error' => ''];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($file && is_file($file)) @unlink($file);
        return ['ok' => false, 'article_id' => 0, 'error' => 'Could not publish: ' . $e->getMessage()];
    }
}

/** @deprecated LEGACY. Replaced by awNotify() in includes/article_workflow.php; unused since update 5, removed in B8. Email the author when an article submission is accepted or rejected. Never throws. */
function notifyArticleDecision(int $submissionId, string $decision, ?string $reason = null): bool
{
    try {
        require_once __DIR__ . '/mailer.php';
        $stmt = db()->prepare(
            'SELECT s.title, s.article_id, u.name, u.email FROM article_submissions s JOIN users u ON u.id = s.user_id WHERE s.id = ?'
        );
        $stmt->execute([$submissionId]);
        $row = $stmt->fetch();
        if (!$row) return false;

        if ($decision === 'approved') {
            $a = db()->prepare('SELECT slug FROM articles WHERE id = ?');
            $a->execute([(int)$row['article_id']]);
            $slug = (string)$a->fetchColumn();
            $url = $slug !== '' ? articlePermalink($slug) : publicSiteUrl();
            $body = '<p>Hi ' . e($row['name']) . ',</p>'
                  . '<p>Your article is now published:</p>'
                  . '<p style="font-size:17px;font-weight:bold;">' . e($row['title']) . '</p>'
                  . '<p><a href="' . e($url) . '" style="display:inline-block;background:#eb1b26;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;">Read it →</a></p>';
            return sendMail($row['email'], 'Your article was published: ' . $row['title'], siteEmailLayout('Article Published', $body, [
                'preheader' => 'Your article is live on the Short Circuit lighting blog.',
            ]));
        }
        $body = '<p>Hi ' . e($row['name']) . ',</p>'
              . '<p>Your article wasn\'t accepted yet:</p>'
              . '<p style="font-size:17px;font-weight:bold;">' . e($row['title']) . '</p>'
              . ($reason ? '<p><strong>Reason:</strong> ' . e($reason) . '</p>' : '')
              . '<p>You can edit it and resubmit from your account page.</p>';
        return sendMail($row['email'], 'Your article needs changes: ' . $row['title'], siteEmailLayout('Article Not Accepted', $body, [
            'preheader' => 'An update on your article from Short Circuit Company.',
        ]));
    } catch (Throwable $e) {
        return false;
    }
}
