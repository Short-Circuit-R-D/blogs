<?php
/**
 * Related articles (two-way). Table: article_links (db/migration_018_article_links.sql).
 *
 * A link between A and B is stored as two rows (A->B and B->A) so reads are a
 * plain "WHERE article_id = ?" and each article keeps its own order.
 * Rules live here (older MySQL ignores CHECK): no self-link, target must exist,
 * no duplicates, max ARTICLE_RELATED_MAX per article, integer ids only.
 */
require_once __DIR__ . '/functions.php';

const ARTICLE_RELATED_MAX = 6;

/** Whether article_links exists yet. Lets the code ship before migration_018 runs. */
function articleLinksTableExists(): bool
{
    static $exists = null;
    if ($exists === null) {
        try {
            $exists = (bool)db()->query("SHOW TABLES LIKE 'article_links'")->fetch();
        } catch (Throwable $e) {
            $exists = false;
        }
    }
    return $exists;
}

/**
 * Related articles of one article, in the editor's order.
 * Public pages pass $publishedOnly = true so a draft is never exposed.
 * One JOIN query; returns full article rows (slug, title, excerpt, tag, images, is_published).
 */
function getRelatedArticles(int $articleId, bool $publishedOnly = true): array
{
    if ($articleId <= 0 || !articleLinksTableExists()) {
        return [];
    }
    $sql = 'SELECT a.*, l.sort_order AS link_order
              FROM article_links l
              JOIN articles a ON a.id = l.related_article_id
             WHERE l.article_id = ?'
         . ($publishedOnly ? ' AND a.is_published = 1' : '')
         . ' ORDER BY l.sort_order ASC, l.id ASC';
    $stmt = db()->prepare($sql);
    $stmt->execute([$articleId]);
    $rows = $stmt->fetchAll();
    return $publishedOnly ? array_slice($rows, 0, ARTICLE_RELATED_MAX) : $rows;
}

/** Turn raw form/API input into a clean ordered list of positive, unique integer ids. */
function relatedIdsFromInput($raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $v) {
        if (is_int($v) || (is_string($v) && ctype_digit($v))) {
            $n = (int)$v;
            if ($n > 0 && !in_array($n, $out, true)) {
                $out[] = $n;
            }
        }
    }
    return $out;
}

/**
 * Validate a list of related ids for $selfId (0 = article not created yet).
 * Throws InvalidArgumentException with a human-readable message.
 */
function validateRelatedIds(PDO $pdo, array $ids, int $selfId): array
{
    $ids = relatedIdsFromInput($ids);
    if ($selfId > 0 && in_array($selfId, $ids, true)) {
        throw new InvalidArgumentException('An article cannot be related to itself.');
    }
    if (count($ids) > ARTICLE_RELATED_MAX) {
        throw new InvalidArgumentException('An article can have at most ' . ARTICLE_RELATED_MAX . ' related articles.');
    }
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM articles WHERE id IN ($in)");
        $stmt->execute($ids);
        if ((int)$stmt->fetchColumn() !== count($ids)) {
            throw new InvalidArgumentException('One of the related articles no longer exists.');
        }
    }
    return $ids;
}

/**
 * Replace the related list of $articleId with $relatedIds (in this order), keeping
 * every link two-way. MUST be called inside the caller's transaction so a failed
 * save leaves the old links intact. Throws on invalid input or a full target.
 */
function setArticleRelations(PDO $pdo, int $articleId, array $relatedIds): void
{
    if (!$pdo->inTransaction()) {
        throw new LogicException('setArticleRelations() must run inside the caller\'s transaction.');
    }
    if ($articleId <= 0) {
        throw new InvalidArgumentException('Invalid article id.');
    }
    $ids = validateRelatedIds($pdo, $relatedIds, $articleId);

    $stmt = $pdo->prepare('SELECT related_article_id FROM article_links WHERE article_id = ?');
    $stmt->execute([$articleId]);
    $current = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    // 1. Removed links: delete both directions.
    $removed = array_values(array_diff($current, $ids));
    if ($removed) {
        $in = implode(',', array_fill(0, count($removed), '?'));
        $pdo->prepare("DELETE FROM article_links WHERE article_id = ? AND related_article_id IN ($in)")
            ->execute(array_merge([$articleId], $removed));
        $pdo->prepare("DELETE FROM article_links WHERE related_article_id = ? AND article_id IN ($in)")
            ->execute(array_merge([$articleId], $removed));
    }

    // 2. Mirror rows (X -> A) for every kept/added link; refuse if X is already full.
    $hasMirror = $pdo->prepare('SELECT 1 FROM article_links WHERE article_id = ? AND related_article_id = ?');
    $count = $pdo->prepare('SELECT COUNT(*) FROM article_links WHERE article_id = ?');
    $nextOrder = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM article_links WHERE article_id = ?');
    $title = $pdo->prepare('SELECT title FROM articles WHERE id = ?');
    $addMirror = $pdo->prepare('INSERT INTO article_links (article_id, related_article_id, sort_order) VALUES (?,?,?)');
    foreach ($ids as $x) {
        $hasMirror->execute([$x, $articleId]);
        if ($hasMirror->fetchColumn()) {
            continue;
        }
        $count->execute([$x]);
        if ((int)$count->fetchColumn() >= ARTICLE_RELATED_MAX) {
            $title->execute([$x]);
            throw new InvalidArgumentException('"' . (string)$title->fetchColumn() . '" already has ' . ARTICLE_RELATED_MAX . ' related articles. Remove one there first.');
        }
        $nextOrder->execute([$x]);
        $addMirror->execute([$x, $articleId, (int)$nextOrder->fetchColumn()]);
    }

    // 3. This article's own rows, in the chosen order.
    $upsert = $pdo->prepare('INSERT INTO article_links (article_id, related_article_id, sort_order) VALUES (?,?,?) ON DUPLICATE KEY UPDATE sort_order = ?');
    foreach ($ids as $pos => $x) {
        $upsert->execute([$articleId, $x, $pos, $pos]);
    }
}
