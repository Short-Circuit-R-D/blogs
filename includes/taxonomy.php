<?php
/**
 * Tags and categories: service layer used by the dashboard screens (and, in the next phase, the author forms).
 *
 *  - Functions that take an $actorId check the matching permission themselves (tags.create, categories.delete ...).
 *  - articleSetTags() / articleSetCategories() do NOT check "may this person touch this article": the calling page must
 *    (requireCanOwnOrAny / articles.categorize), exactly like the other page guards.
 *  - Everything returns ['ok' => bool, 'error' => ?string, ...].
 *  - articles.tag (old single-tag column) is kept equal to the primary tag so the current public pages keep working.
 */
require_once __DIR__ . '/rbac_admin.php';
require_once __DIR__ . '/settings.php';

/* ---------------------------------------------------------------- helpers */

function taxSlug(string $text, int $max = 60): string
{
    $t = trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower(trim($text))), '-');
    if ($t === '') $t = 'x-' . substr(md5($text), 0, 8);     // non-Latin names (e.g. Arabic) get a short stable slug
    return substr($t, 0, $max);
}

function taxUniqueSlug(string $table, string $base, int $ignoreId = 0): string
{
    $slug = $base;
    $i = 2;
    $st = db()->prepare("SELECT id FROM $table WHERE slug = ? AND id <> ?");
    while (true) {
        $st->execute([$slug, $ignoreId]);
        if (!$st->fetch()) return $slug;
        $slug = substr($base, 0, 55) . '-' . $i++;
    }
}

function taxCleanName(string $name, int $max): string
{
    $name = trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F<>]/u', '', $name)));
    return mb_substr($name, 0, $max);
}

function taxAudit(int $actorId, string $action, string $details): void
{
    rbacAudit($actorId, null, null, $action, null, $details);
}

/** "a, b ; c" or an array -> unique (case-insensitive) cleaned names, original order. */
function taxParseTagNames($input): array
{
    $parts = is_array($input) ? $input : preg_split('/[,;\n]+/u', (string)$input);
    $out = [];
    $seen = [];
    foreach ($parts as $p) {
        $n = taxCleanName((string)$p, 40);
        if ($n === '') continue;
        $k = mb_strtolower($n);
        if (isset($seen[$k])) continue;
        $seen[$k] = true;
        $out[] = $n;
    }
    return $out;
}

/* ---------------------------------------------------------------- tags */

function tagGet(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM tags WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function tagFindByName(string $name): ?array
{
    $st = db()->prepare('SELECT * FROM tags WHERE name = ?');
    $st->execute([$name]);
    return $st->fetch() ?: null;
}

/** Tags with how many articles use them. */
function tagsList(string $search = '', int $limit = 500): array
{
    $sql = 'SELECT t.*, (SELECT COUNT(*) FROM article_tags x WHERE x.tag_id = t.id) AS article_count,
                   (SELECT COUNT(*) FROM tag_follows f WHERE f.tag_id = t.id) AS follower_count
            FROM tags t';
    $args = [];
    if ($search !== '') { $sql .= ' WHERE t.name LIKE ?'; $args[] = '%' . addcslashes($search, '%_\\') . '%'; }
    $sql .= ' ORDER BY t.name LIMIT ' . (int)$limit;
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

function taxCreateTagRow(string $name, ?string $keywords, ?int $actorId): int
{
    $slug = taxUniqueSlug('tags', taxSlug($name));
    db()->prepare('INSERT INTO tags (name, slug, keywords, created_by) VALUES (?,?,?,?)')
        ->execute([$name, $slug, $keywords !== null && trim($keywords) !== '' ? mb_substr(trim($keywords), 0, 500) : null, $actorId ?: null]);
    return (int)db()->lastInsertId();
}

function tagCreate(int $actorId, string $name, ?string $keywords = null): array
{
    if (!userCan($actorId, 'tags.create')) return rbacResult(false, 'You do not have permission to create tags.');
    $name = taxCleanName($name, 40);
    if ($name === '') return rbacResult(false, 'A tag needs a name (max 40 characters).');
    if (tagFindByName($name)) return rbacResult(false, 'A tag with that name already exists.');
    $id = taxCreateTagRow($name, $keywords, $actorId);
    taxAudit($actorId, 'tag_created', $name);
    return rbacResult(true, null, ['tag_id' => $id]);
}

function tagUpdate(int $actorId, int $id, string $name, ?string $keywords, bool $active): array
{
    if (!userCan($actorId, 'tags.update')) return rbacResult(false, 'You do not have permission to edit tags.');
    $tag = tagGet($id);
    if (!$tag) return rbacResult(false, 'That tag does not exist.');
    $name = taxCleanName($name, 40);
    if ($name === '') return rbacResult(false, 'A tag needs a name (max 40 characters).');
    $dup = db()->prepare('SELECT id FROM tags WHERE name = ? AND id <> ?');
    $dup->execute([$name, $id]);
    if ($dup->fetch()) return rbacResult(false, 'Another tag already has that name. Use Merge to combine them.');

    $slug = $tag['slug'];
    if (mb_strtolower($name) !== mb_strtolower($tag['name'])) $slug = taxUniqueSlug('tags', taxSlug($name), $id);
    db()->prepare('UPDATE tags SET name = ?, slug = ?, keywords = ?, is_active = ? WHERE id = ?')
        ->execute([$name, $slug, $keywords !== null && trim($keywords) !== '' ? mb_substr(trim($keywords), 0, 500) : null, $active ? 1 : 0, $id]);
    taxSyncLegacyForTag($id);
    taxAudit($actorId, 'tag_updated', $tag['name'] . ' -> ' . $name);
    return rbacResult(true);
}

function taxArticleIdsForTag(int $tagId): array
{
    $st = db()->prepare('SELECT article_id FROM article_tags WHERE tag_id = ?');
    $st->execute([$tagId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

function taxSyncLegacyForTag(int $tagId): void
{
    foreach (taxArticleIdsForTag($tagId) as $aid) taxSyncLegacyTag($aid);
}

/** articles.tag = primary tag name ('Topic' = the old "no tag" placeholder). */
function taxSyncLegacyTag(int $articleId): void
{
    $st = db()->prepare('SELECT t.name FROM article_tags x JOIN tags t ON t.id = x.tag_id WHERE x.article_id = ? ORDER BY x.position, t.id LIMIT 1');
    $st->execute([$articleId]);
    $name = $st->fetchColumn();
    db()->prepare('UPDATE articles SET tag = ? WHERE id = ?')->execute([$name !== false ? $name : 'Topic', $articleId]);
}

function tagDelete(int $actorId, int $id): array
{
    if (!userCan($actorId, 'tags.delete')) return rbacResult(false, 'You do not have permission to delete tags.');
    $tag = tagGet($id);
    if (!$tag) return rbacResult(false, 'That tag does not exist.');
    $articles = taxArticleIdsForTag($id);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM tags WHERE id = ?')->execute([$id]);      // links and follows cascade
        foreach ($articles as $aid) taxSyncLegacyTag($aid);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[tags] delete failed: ' . $e->getMessage());
        return rbacResult(false, 'Could not delete the tag.');
    }
    taxAudit($actorId, 'tag_deleted', $tag['name'] . ' (' . count($articles) . ' articles)');
    return rbacResult(true, null, ['articles' => count($articles)]);
}

/** Merge one or more tags into another: articles, topics and followers move over, the merged tags disappear. */
function tagMerge(int $actorId, array $fromIds, int $intoId): array
{
    if (!userCan($actorId, 'tags.merge')) return rbacResult(false, 'You do not have permission to merge tags.');
    $into = tagGet($intoId);
    if (!$into) return rbacResult(false, 'The target tag does not exist.');
    $fromIds = array_values(array_unique(array_filter(array_map('intval', $fromIds), fn($i) => $i > 0 && $i !== $intoId)));
    if (!$fromIds) return rbacResult(false, 'Choose at least one other tag to merge into the target.');

    $pdo = db();
    $affected = [];
    $pdo->beginTransaction();
    try {
        foreach ($fromIds as $fid) {
            if (!tagGet($fid)) throw new RuntimeException('A selected tag no longer exists.');
            $affected = array_merge($affected, taxArticleIdsForTag($fid));
            $pdo->prepare('INSERT IGNORE INTO article_tags (article_id, tag_id, position, assigned_by) SELECT article_id, ?, position, ? FROM article_tags WHERE tag_id = ?')
                ->execute([$intoId, $actorId, $fid]);
            $pdo->prepare('INSERT IGNORE INTO topic_tags (topic_id, tag_id) SELECT topic_id, ? FROM topic_tags WHERE tag_id = ?')->execute([$intoId, $fid]);
            $pdo->prepare('INSERT IGNORE INTO tag_follows (user_id, tag_id, created_at) SELECT user_id, ?, created_at FROM tag_follows WHERE tag_id = ?')->execute([$intoId, $fid]);
            $pdo->prepare('DELETE FROM tags WHERE id = ?')->execute([$fid]);
        }
        foreach (array_unique($affected) as $aid) taxSyncLegacyTag((int)$aid);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return rbacResult(false, $e->getMessage());
    }
    taxAudit($actorId, 'tag_merged', count($fromIds) . ' tag(s) into ' . $into['name']);
    return rbacResult(true, null, ['moved_articles' => count(array_unique($affected))]);
}

function taxArticleTags(int $articleId): array
{
    $st = db()->prepare('SELECT t.* FROM article_tags x JOIN tags t ON t.id = x.tag_id WHERE x.article_id = ? ORDER BY x.position, t.id');
    $st->execute([$articleId]);
    return $st->fetchAll();
}

/**
 * Replace an article's tags. Respects dashboard settings:
 *   tags.min_per_article / tags.max_per_article  (min only when $enforceMin)
 *   tags.mode = free        -> new names create new tags
 *   tags.mode = controlled  -> new names need the tags.create permission, otherwise they are refused
 */
function articleSetTags(int $actorId, int $articleId, $names, bool $enforceMin = true): array
{
    $names = taxParseTagNames($names);
    $min = settingInt('tags.min_per_article', 1);
    $max = settingInt('tags.max_per_article', 8);
    if (count($names) > $max) return rbacResult(false, "An article can have at most $max tags.");
    if ($enforceMin && count($names) < $min) return rbacResult(false, "An article needs at least $min tag" . ($min === 1 ? '' : 's') . '.');

    $current = [];
    foreach (taxArticleTags($articleId) as $t) $current[(int)$t['id']] = true;

    $controlled = setting('tags.mode', 'free') === 'controlled';
    $ids = [];
    $created = [];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($names as $n) {
            $tag = tagFindByName($n);
            if ($tag) {
                if (!(int)$tag['is_active'] && !isset($current[(int)$tag['id']])) throw new RuntimeException("The tag '$n' is switched off.");
                $ids[] = (int)$tag['id'];
            } else {
                if ($controlled && !userCan($actorId, 'tags.create')) throw new RuntimeException("The tag '$n' does not exist and tags are on a controlled list. Pick an existing tag or ask someone who can create tags.");
                $ids[] = taxCreateTagRow($n, null, $actorId);
                $created[] = $n;
            }
        }
        $pdo->prepare('DELETE FROM article_tags WHERE article_id = ?' . ($ids ? ' AND tag_id NOT IN (' . implode(',', $ids) . ')' : ''))->execute([$articleId]);
        $ins = $pdo->prepare('INSERT INTO article_tags (article_id, tag_id, position, assigned_by) VALUES (?,?,?,?)
                              ON DUPLICATE KEY UPDATE position = VALUES(position)');
        foreach ($ids as $pos => $tid) $ins->execute([$articleId, $tid, min($pos, 255), $actorId ?: null]);
        taxSyncLegacyTag($articleId);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return rbacResult(false, $e->getMessage());
    }
    if ($created) taxAudit($actorId, 'tag_created', implode(', ', $created) . ' (while tagging article ' . $articleId . ')');
    return rbacResult(true, null, ['tag_ids' => $ids, 'created' => $created]);
}

/* ---------------------------------------------------------------- categories */

function categoryGet(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM categories WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function categoriesList(bool $activeOnly = false): array
{
    return db()->query(
        'SELECT c.*, (SELECT COUNT(*) FROM article_categories x WHERE x.category_id = c.id) AS article_count,
                (SELECT COUNT(*) FROM topic_categories y WHERE y.category_id = c.id) AS topic_count
         FROM categories c ' . ($activeOnly ? 'WHERE c.is_active = 1 ' : '') . 'ORDER BY c.sort_order, c.name'
    )->fetchAll();
}

function categoryCreate(int $actorId, string $name, ?string $description = null, int $sortOrder = 0): array
{
    if (!userCan($actorId, 'categories.create')) return rbacResult(false, 'You do not have permission to create categories.');
    $name = taxCleanName($name, 60);
    if ($name === '') return rbacResult(false, 'A category needs a name (max 60 characters).');
    $dup = db()->prepare('SELECT id FROM categories WHERE name = ?');
    $dup->execute([$name]);
    if ($dup->fetch()) return rbacResult(false, 'A category with that name already exists.');
    db()->prepare('INSERT INTO categories (name, slug, description, sort_order) VALUES (?,?,?,?)')
        ->execute([$name, taxUniqueSlug('categories', taxSlug($name, 80)), $description !== null && trim($description) !== '' ? mb_substr(trim($description), 0, 300) : null, $sortOrder]);
    $id = (int)db()->lastInsertId();
    taxAudit($actorId, 'category_created', $name);
    return rbacResult(true, null, ['category_id' => $id]);
}

function categoryUpdate(int $actorId, int $id, string $name, ?string $description, int $sortOrder, bool $active): array
{
    if (!userCan($actorId, 'categories.update')) return rbacResult(false, 'You do not have permission to edit categories.');
    $cat = categoryGet($id);
    if (!$cat) return rbacResult(false, 'That category does not exist.');
    $name = taxCleanName($name, 60);
    if ($name === '') return rbacResult(false, 'A category needs a name (max 60 characters).');
    $dup = db()->prepare('SELECT id FROM categories WHERE name = ? AND id <> ?');
    $dup->execute([$name, $id]);
    if ($dup->fetch()) return rbacResult(false, 'Another category already has that name.');
    $slug = mb_strtolower($name) !== mb_strtolower($cat['name']) ? taxUniqueSlug('categories', taxSlug($name, 80), $id) : $cat['slug'];
    db()->prepare('UPDATE categories SET name = ?, slug = ?, description = ?, sort_order = ?, is_active = ? WHERE id = ?')
        ->execute([$name, $slug, $description !== null && trim($description) !== '' ? mb_substr(trim($description), 0, 300) : null, $sortOrder, $active ? 1 : 0, $id]);
    taxAudit($actorId, 'category_updated', $cat['name'] . ' -> ' . $name);
    return rbacResult(true);
}

/**
 * Delete a category. If it is in use the caller MUST say what happens to the items:
 *   $mode = 'move'   -> they are moved to category $targetId
 *   $mode = 'remove' -> the category is taken off them (they become uncategorized)
 * Renaming instead of deleting is categoryUpdate().
 */
function categoryDelete(int $actorId, int $id, string $mode = '', ?int $targetId = null): array
{
    if (!userCan($actorId, 'categories.delete')) return rbacResult(false, 'You do not have permission to delete categories.');
    $cat = categoryGet($id);
    if (!$cat) return rbacResult(false, 'That category does not exist.');
    $articles = (int)db()->query('SELECT COUNT(*) FROM article_categories WHERE category_id = ' . (int)$id)->fetchColumn();
    $topics   = (int)db()->query('SELECT COUNT(*) FROM topic_categories WHERE category_id = ' . (int)$id)->fetchColumn();
    $inUse = $articles + $topics > 0;

    if ($inUse && !in_array($mode, ['move', 'remove'], true)) {
        return rbacResult(false, "This category is used by $articles article(s) and $topics topic(s). Choose to move them to another category, or remove the category from them.");
    }
    if ($inUse && $mode === 'move') {
        if (!$targetId || $targetId === $id || !categoryGet($targetId)) return rbacResult(false, 'Choose a different category to move them to.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($inUse && $mode === 'move') {
            // articles already in the target just lose the old link; the rest are re-pointed
            $pdo->prepare('UPDATE article_categories SET is_primary = 1
                           WHERE category_id = ? AND article_id IN (SELECT article_id FROM (SELECT article_id FROM article_categories WHERE category_id = ? AND is_primary = 1) p)')
                ->execute([$targetId, $id]);
            $pdo->prepare('INSERT IGNORE INTO article_categories (article_id, category_id, is_primary, assigned_by)
                           SELECT article_id, ?, is_primary, ? FROM article_categories WHERE category_id = ?')->execute([$targetId, $actorId, $id]);
            $pdo->prepare('INSERT IGNORE INTO topic_categories (topic_id, category_id, assigned_by)
                           SELECT topic_id, ?, ? FROM topic_categories WHERE category_id = ?')->execute([$targetId, $actorId, $id]);
        }
        $pdo->prepare('DELETE FROM article_categories WHERE category_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM topic_categories WHERE category_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM reviewer_category_scopes WHERE category_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[categories] delete failed: ' . $e->getMessage());
        return rbacResult(false, 'Could not delete the category.');
    }
    taxAudit($actorId, 'category_deleted', $cat['name'] . ($inUse ? " ($mode, $articles articles, $topics topics" . ($mode === 'move' ? ' -> ' . categoryGet((int)$targetId)['name'] : '') . ')' : ''));
    return rbacResult(true, null, ['articles' => $articles, 'topics' => $topics]);
}

function taxArticleCategories(int $articleId): array
{
    $st = db()->prepare('SELECT c.*, x.is_primary FROM article_categories x JOIN categories c ON c.id = x.category_id WHERE x.article_id = ? ORDER BY x.is_primary DESC, c.sort_order');
    $st->execute([$articleId]);
    return $st->fetchAll();
}

/** Categories the person may hand out: everything, or only their reviewer scope when they have one. */
function reviewerScopeIds(int $userId): array
{
    $st = db()->prepare('SELECT category_id FROM reviewer_category_scopes WHERE user_id = ?');
    $st->execute([$userId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

function categoryAllowedForUser(int $userId, int $categoryId): bool
{
    if (rbacIsSuper($userId)) return true;
    $scope = reviewerScopeIds($userId);
    return !$scope || in_array($categoryId, $scope, true);
}

/**
 * Replace an article's categories. The first id is the primary category.
 * Respects categories.max_per_article, active categories only, and the actor's reviewer scope.
 */
function articleSetCategories(int $actorId, int $articleId, array $categoryIds, bool $required = false): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $categoryIds), fn($i) => $i > 0)));
    $max = settingInt('categories.max_per_article', 1);
    if ($required && !$ids) return rbacResult(false, 'Choose a category before publishing.');
    if (count($ids) > $max) return rbacResult(false, $max === 1 ? 'Choose a single category.' : "Choose at most $max categories.");

    $current = array_map(fn($c) => (int)$c['id'], taxArticleCategories($articleId));
    foreach ($ids as $cid) {
        $c = categoryGet($cid);
        if (!$c) return rbacResult(false, 'A selected category no longer exists.');
        if (!(int)$c['is_active'] && !in_array($cid, $current, true)) return rbacResult(false, "The category '{$c['name']}' is switched off.");
        if (!categoryAllowedForUser($actorId, $cid) && !in_array($cid, $current, true)) {
            return rbacResult(false, "You are only allowed to use your assigned categories (not '{$c['name']}').");
        }
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM article_categories WHERE article_id = ?' . ($ids ? ' AND category_id NOT IN (' . implode(',', $ids) . ')' : ''))->execute([$articleId]);
        $ins = $pdo->prepare('INSERT INTO article_categories (article_id, category_id, is_primary, assigned_by) VALUES (?,?,?,?)
                              ON DUPLICATE KEY UPDATE is_primary = VALUES(is_primary), assigned_by = VALUES(assigned_by)');
        foreach ($ids as $pos => $cid) $ins->execute([$articleId, $cid, $pos === 0 ? 1 : 0, $actorId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[categories] set failed: ' . $e->getMessage());
        return rbacResult(false, 'Could not save the categories.');
    }
    return rbacResult(true, null, ['category_ids' => $ids]);
}

/* ---------------------------------------------------------------- category suggestions */

function suggestionDecide(int $actorId, int $suggestionId, string $decision, ?string $note = null): array
{
    if (!userCan($actorId, 'categories.review_suggestions')) return rbacResult(false, 'You do not have permission to review category suggestions.');
    $st = db()->prepare("SELECT * FROM category_suggestions WHERE id = ? AND status = 'pending'");
    $st->execute([$suggestionId]);
    $s = $st->fetch();
    if (!$s) return rbacResult(false, 'That suggestion was already handled.');

    if ($decision === 'accept') {
        $catId = (int)($s['category_id'] ?? 0);
        if (!$catId) {
            // a limited reviewer could create the category and then fail to assign it
            if (!rbacIsSuper($actorId) && reviewerScopeIds($actorId)) return rbacResult(false, 'Your account is limited to certain categories, so it cannot accept a new one.');
            $r = categoryCreate($actorId, (string)$s['new_name']);
            if (!$r['ok']) {
                $existing = db()->prepare('SELECT id FROM categories WHERE name = ?');
                $existing->execute([(string)$s['new_name']]);
                $catId = (int)$existing->fetchColumn();
                if (!$catId) return $r;                      // e.g. no categories.create permission
            } else {
                $catId = (int)$r['category_id'];
            }
        }
        // add it next to the article's current categories (never silently exceed the limit)
        $have = array_map(fn($c) => (int)$c['id'], taxArticleCategories((int)$s['article_id']));
        if (!in_array($catId, $have, true)) {
            $ids = array_merge($have, [$catId]);
            if (count($ids) > settingInt('categories.max_per_article', 1)) $ids = [$catId];   // single-category mode: the suggestion replaces it
            $r = articleSetCategories($actorId, (int)$s['article_id'], $ids);
            if (!$r['ok']) return $r;
        }
        $new = 'accepted';
    } elseif ($decision === 'reject') {
        $new = 'rejected';
    } else {
        return rbacResult(false, 'Unknown decision.');
    }
    db()->prepare('UPDATE category_suggestions SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?')
        ->execute([$new, $actorId, $note !== null ? mb_substr(trim($note), 0, 300) : null, $suggestionId]);
    return rbacResult(true);
}

/** Reject a suggestion that was already accepted: the category comes off the article (the category itself stays). */
function suggestionRevoke(int $actorId, int $suggestionId): array
{
    if (!userCan($actorId, 'categories.review_suggestions')) return rbacResult(false, 'You do not have permission to review category suggestions.');
    $st = db()->prepare("SELECT * FROM category_suggestions WHERE id = ? AND status = 'accepted'");
    $st->execute([$suggestionId]);
    $s = $st->fetch();
    if (!$s) return rbacResult(false, 'That suggestion is not accepted.');
    $catId = (int)($s['category_id'] ?? 0);
    if (!$catId) {
        $q = db()->prepare('SELECT id FROM categories WHERE name = ?');
        $q->execute([(string)$s['new_name']]);
        $catId = (int)$q->fetchColumn();
    }
    $have = array_map(fn($c) => (int)$c['id'], taxArticleCategories((int)$s['article_id']));
    if (in_array($catId, $have, true)) {
        $r = articleSetCategories($actorId, (int)$s['article_id'], array_values(array_diff($have, [$catId])));
        if (!$r['ok']) return $r;
    }
    db()->prepare("UPDATE category_suggestions SET status = 'rejected', decided_by = ?, decided_at = NOW() WHERE id = ?")->execute([$actorId, $suggestionId]);
    return rbacResult(true);
}

/** Remove a handled suggestion from the list. Articles and categories are not touched. */
function suggestionDelete(int $actorId, int $suggestionId): array
{
    if (!userCan($actorId, 'categories.review_suggestions')) return rbacResult(false, 'You do not have permission to review category suggestions.');
    db()->prepare("DELETE FROM category_suggestions WHERE id = ? AND status <> 'pending'")->execute([$suggestionId]);
    return rbacResult(true);
}

/* ---------------------------------------------------------------- keyword tag suggester (no AI) */

/** Words that never make a good tag on their own. */
function taxStopWords(): array
{
    static $w = null;
    return $w ??= array_flip(explode(' ', 'a an and are as at be by for from has have in is it its of on or that the this to was were will with your you we our not but can may more most other some such than then these those their there which who whom what when where how about into over under between also each any all'));
}

/**
 * Score active tags against a piece of writing: a hit of the tag name or one of its synonyms (tags.keywords)
 * counts 3x in the title, 2x in the summary, 1x in the body. Returns up to $limit [tag, score] pairs, best first.
 */
function suggestTags(string $title, string $excerpt, string $body, int $limit = 5, array $exclude = []): array
{
    $stop = taxStopWords();
    $zones = [[mb_strtolower($title), 3], [mb_strtolower($excerpt), 2], [mb_strtolower(mb_substr($body, 0, 60000)), 1]];
    $skip = array_flip(array_map('intval', $exclude));
    $scored = [];
    foreach (db()->query('SELECT id, name, keywords FROM tags WHERE is_active = 1') as $t) {
        if (isset($skip[(int)$t['id']])) continue;
        $terms = [mb_strtolower($t['name'])];
        foreach (preg_split('/[,;]+/u', (string)$t['keywords']) as $k) {
            $k = trim(mb_strtolower($k));
            if ($k !== '') $terms[] = $k;
        }
        $score = 0;
        foreach (array_unique($terms) as $term) {
            if (mb_strlen($term) < 2 || isset($stop[$term])) continue;
            $re = '/(?<![\p{L}\p{N}])' . preg_quote($term, '/') . '(?![\p{L}\p{N}])/u';
            foreach ($zones as [$text, $weight]) {
                if ($text !== '') $score += $weight * min(5, (int)preg_match_all($re, $text));
            }
        }
        if ($score >= 2) $scored[] = [$t, $score];
    }
    usort($scored, fn($a, $b) => $b[1] <=> $a[1] ?: strcmp($a[0]['name'], $b[0]['name']));
    return array_slice($scored, 0, $limit);
}

/** Title + summary + (the start of) the Markdown file of an existing article, for the suggester. */
function taxArticleText(array $article): array
{
    $body = (string)($article['intro'] ?? '') . ' ' . (string)($article['why_text'] ?? '');
    $path = (string)($article['markdown_path'] ?? '');
    if ($path !== '') {
        $full = dirname(__DIR__) . '/' . ltrim($path, '/');
        if (strpos(realpath($full) ?: '', realpath(dirname(__DIR__) . '/art/articles') ?: "\0") === 0 && is_file($full)) {
            $body .= ' ' . (string)file_get_contents($full, false, null, 0, 40000);
        }
    }
    return [(string)($article['title'] ?? ''), (string)($article['excerpt'] ?? ''), $body];
}

/**
 * Check, WITHOUT writing anything, that a tag list and category list would be accepted. Used before publishing so an
 * article never goes live and then fails on its tags/categories. Returns an error message or null.
 */
function taxPrecheck(int $actorId, $tagNames, array $categoryIds, bool $requireCategory): ?string
{
    $names = taxParseTagNames($tagNames);
    $min = settingInt('tags.min_per_article', 1);
    $max = settingInt('tags.max_per_article', 8);
    if (count($names) > $max) return "An article can have at most $max tags.";
    if (count($names) < $min) return "An article needs at least $min tag" . ($min === 1 ? '' : 's') . '.';
    if (setting('tags.mode', 'free') === 'controlled' && !userCan($actorId, 'tags.create')) {
        foreach ($names as $n) {
            $t = tagFindByName($n);
            if (!$t) return "The tag '$n' does not exist and tags are on a controlled list.";
            if (!(int)$t['is_active']) return "The tag '$n' is switched off.";
        }
    }
    $ids = array_values(array_unique(array_filter(array_map('intval', $categoryIds), fn($i) => $i > 0)));
    $maxC = settingInt('categories.max_per_article', 1);
    if ($requireCategory && settingBool('categories.required_for_publish', true) && !$ids) return 'Choose a category before publishing.';
    if (count($ids) > $maxC) return $maxC === 1 ? 'Choose a single category.' : "Choose at most $maxC categories.";
    foreach ($ids as $cid) {
        $c = categoryGet($cid);
        if (!$c) return 'A selected category no longer exists.';
        if (!(int)$c['is_active']) return "The category '{$c['name']}' is switched off.";
        if (!categoryAllowedForUser($actorId, $cid)) return "You are only allowed to use your assigned categories (not '{$c['name']}').";
    }
    return null;
}

/**
 * The classic admin article form still has ONE "tag" box. It is treated as the PRIMARY tag: it moves to the front, the
 * article's other tags stay. If the name is not allowed (controlled list, no tags.create) nothing changes and the old
 * articles.tag column is put back in step with the real tags.
 */
function taxApplyPrimaryTag(int $articleId, string $name): void
{
    $name = taxCleanName($name, 40);
    if ($name === '' || strtolower($name) === 'topic') return;
    $existing = array_column(taxArticleTags($articleId), 'name');
    if ($existing && strcasecmp($existing[0], $name) === 0) return;
    $names = [$name];
    foreach ($existing as $n) if (strcasecmp($n, $name) !== 0) $names[] = $n;
    $names = array_slice($names, 0, settingInt('tags.max_per_article', 8));
    $r = articleSetTags((int)(currentUserId() ?? 0), $articleId, $names, false);
    if (!$r['ok']) {
        error_log('[tags] primary tag from the article form was not applied: ' . $r['error']);
        taxSyncLegacyTag($articleId);
    }
}
