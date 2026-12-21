<?php
/**
 * Article review workflow on the revision tables (B6).
 *
 * One article row + one or more revisions:
 *   - A community submission is a NEW `articles` row (is_published = 0, status = 'pending_review') plus revision 1
 *     (is_initial = 1, status = 'pending'). Nothing is public until a revision is approved.
 *   - Approving a revision publishes it: the article row gets is_published = 1, status = 'published',
 *     live_revision_id = that revision, and the Markdown body is written to art/articles/ (same layout the Article Creator uses).
 *     The previously live revision becomes 'superseded'.
 *   - A reviewer can ask for changes (the author edits and resubmits) or reject.
 *
 * Every public query still reads articles.is_published, so this file keeps is_published in step with status.
 * It replaces publishArticleSubmission() / notifyArticleDecision() in community_content.php (article_submissions, LEGACY).
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/community_content.php';

/** True when the revision pipeline tables and columns exist (lets the code deploy before the migration). */
function awReady(): bool
{
    static $ready = null;
    if ($ready === null) {
        $ready = ccTableExists('article_revisions')
            && ccTableExists('article_reviews')
            && ccColumnExists('articles', 'status')
            && ccColumnExists('articles', 'live_revision_id')
            && ccColumnExists('articles', 'published_at');
    }
    return $ready;
}

/** One revision with its article and author, or null. */
function awGet(int $revisionId): ?array
{
    $st = db()->prepare(
        'SELECT r.*, a.slug AS article_slug, a.is_published AS article_is_published, a.status AS article_status,
                a.live_revision_id AS article_live_revision_id, a.markdown_path AS article_markdown_path,
                u.name AS author_name, u.email AS author_email
           FROM article_revisions r
           JOIN articles a ON a.id = r.article_id
           LEFT JOIN users u ON u.id = r.author_user_id
          WHERE r.id = ?'
    );
    $st->execute([$revisionId]);
    return $st->fetch() ?: null;
}

/** The most recent reviewer note on a revision (shown to the author), or null. */
function awLatestNote(int $revisionId): ?string
{
    $st = db()->prepare('SELECT note FROM article_reviews WHERE revision_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$revisionId]);
    $n = $st->fetchColumn();
    return ($n === false || $n === null || $n === '') ? null : (string)$n;
}

/** Active categories an author may pick on the public form. */
function awActiveCategories(): array
{
    try {
        return db()->query('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY sort_order, name')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** Category ids currently set on an article (primary first). */
function awCategoryIds(int $articleId): array
{
    $st = db()->prepare('SELECT category_id FROM article_categories WHERE article_id = ? ORDER BY is_primary DESC, category_id');
    $st->execute([$articleId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Give an unpublished article the one category its author picked (replaces any earlier pick). Runs inside the caller's transaction. */
function awApplyAuthorCategory(int $articleId, int $categoryId, int $userId): void
{
    $pdo = db();
    $c = $pdo->prepare('SELECT is_active FROM categories WHERE id = ?');
    $c->execute([$categoryId]);
    $row = $c->fetch();
    if (!$row || !(int)$row['is_active']) throw new RuntimeException('Please choose a category from the list.');
    $pdo->prepare('DELETE FROM article_categories WHERE article_id = ?')->execute([$articleId]);
    $pdo->prepare('INSERT INTO article_categories (article_id, category_id, is_primary, assigned_by) VALUES (?,?,1,?)')
        ->execute([$articleId, $categoryId, $userId > 0 ? $userId : null]);
}

/** The author's own edit of a live article that is still open (waiting, or sent back for changes), or null. */
function awOpenEdit(int $articleId, int $userId): ?array
{
    $st = db()->prepare(
        "SELECT * FROM article_revisions WHERE article_id = ? AND author_user_id = ? AND is_initial = 0
            AND status IN ('pending','changes_requested') ORDER BY id DESC LIMIT 1"
    );
    $st->execute([$articleId, $userId]);
    return $st->fetch() ?: null;
}

/**
 * What a live article says right now, for the edit form: the live revision when there is one, otherwise its Markdown file.
 * Returns null when the text is not kept as Markdown (an article built only from the old intro/why fields):
 * those are edited by staff in the dashboard.
 */
function awLiveContent(int $articleId): ?array
{
    $st = db()->prepare('SELECT title, excerpt, tag, markdown_path, live_revision_id FROM articles WHERE id = ? AND is_published = 1');
    $st->execute([$articleId]);
    $a = $st->fetch();
    if (!$a) return null;
    $md = null;
    if (!empty($a['live_revision_id'])) {
        $r = db()->prepare('SELECT markdown FROM article_revisions WHERE id = ?');
        $r->execute([(int)$a['live_revision_id']]);
        $v = $r->fetchColumn();
        if ($v !== false && trim((string)$v) !== '') $md = (string)$v;
    }
    if ($md === null && !empty($a['markdown_path'])) {
        $file = dirname(__DIR__) . '/art/articles/' . basename((string)$a['markdown_path']);
        if (is_file($file)) $md = (string)file_get_contents($file);
    }
    if ($md === null || trim($md) === '') return null;
    return ['title' => (string)$a['title'], 'excerpt' => (string)$a['excerpt'], 'markdown' => $md, 'tag_names' => (string)$a['tag']];
}

/**
 * The author edits their own LIVE article. The live text does not change here: this saves a new revision (version 2, 3, ...)
 * that waits for review. If the author already has an open edit of this article, that one is updated instead of adding another.
 * The page decides whether to publish it at once (articles.publish, or the setting review.edits_need_review turned off).
 * @return array{ok:bool,error:string,revision_id?:int,article_id?:int}
 */
function awSubmitEdit(int $articleId, int $userId, string $title, string $topic, string $excerpt, string $markdown): array
{
    if (!awReady()) return awResult(false, 'Article editing is not available yet (the review tables are missing).');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $a = $pdo->prepare('SELECT id, author_user_id, is_published FROM articles WHERE id = ? FOR UPDATE');
        $a->execute([$articleId]);
        $art = $a->fetch();
        if (!$art || !(int)$art['is_published']) { $pdo->rollBack(); return awResult(false, 'Only a published article can be edited this way.'); }
        if ($art['author_user_id'] === null || (int)$art['author_user_id'] !== $userId) { $pdo->rollBack(); return awResult(false, 'You can only edit your own articles here.'); }

        $o = $pdo->prepare(
            "SELECT id FROM article_revisions WHERE article_id = ? AND author_user_id = ? AND is_initial = 0
                AND status IN ('pending','changes_requested') ORDER BY id DESC LIMIT 1 FOR UPDATE"
        );
        $o->execute([$articleId, $userId]);
        $openId = (int)$o->fetchColumn();
        if ($openId > 0) {
            $pdo->prepare("UPDATE article_revisions SET title = ?, excerpt = ?, markdown = ?, tag_names = ?, status = 'pending', submitted_at = NOW(), decided_at = NULL WHERE id = ?")
                ->execute([$title, $excerpt, $markdown, $topic, $openId]);
            $revisionId = $openId;
        } else {
            $n = $pdo->prepare('SELECT COALESCE(MAX(revision_no), 0) + 1 FROM article_revisions WHERE article_id = ?');
            $n->execute([$articleId]);
            $no = (int)$n->fetchColumn();
            $pdo->prepare(
                "INSERT INTO article_revisions (article_id, revision_no, author_user_id, title, excerpt, markdown, tag_names, is_initial, status)
                 VALUES (?,?,?,?,?,?,?,0,'pending')"
            )->execute([$articleId, $no, $userId, $title, $excerpt, $markdown, $topic]);
            $revisionId = (int)$pdo->lastInsertId();
        }
        $pdo->commit();
        return awResult(true, '', ['revision_id' => $revisionId, 'article_id' => $articleId]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return awResult(false, 'Could not save your changes: ' . $e->getMessage());
    }
}

function awResult(bool $ok, string $error = '', array $extra = []): array
{
    return ['ok' => $ok, 'error' => $error] + $extra;
}

/**
 * A person submits a brand-new article. Creates the (not yet public) article row and revision 1.
 * $categoryId is the category the author picked (the public form always sends one; 0 only for migrated old submissions,
 * which then need a reviewer to choose one: an article is never published without a category).
 * @return array{ok:bool,error:string,revision_id?:int,article_id?:int}
 */
function awSubmitNew(int $userId, string $title, string $topic, string $excerpt, string $markdown, int $categoryId = 0): array
{
    if (!awReady()) return awResult(false, 'Article submissions are not available yet (the review tables are missing).');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $slug = ccUniqueArticleSlug($title);
        $withUuid = articleUuidColumnExists();
        $cols = ($withUuid ? 'uuid, ' : '') . 'slug, tag, icon, title, excerpt, intro, why_text, is_published, status, sort_order, author_user_id';
        $vals = array_merge(
            $withUuid ? [newUuidV4()] : [],
            [$slug, $topic, 'standard', $title, $excerpt, $excerpt, '', 0, 'pending_review', 0, $userId]
        );
        $ph = implode(',', array_fill(0, count($vals), '?'));
        $pdo->prepare("INSERT INTO articles ($cols) VALUES ($ph)")->execute($vals);
        $articleId = (int)$pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO article_revisions (article_id, revision_no, author_user_id, title, excerpt, markdown, tag_names, is_initial, status)
             VALUES (?,?,?,?,?,?,?,?,'pending')"
        )->execute([$articleId, 1, $userId, $title, $excerpt, $markdown, $topic, 1]);
        $revisionId = (int)$pdo->lastInsertId();
        if ($categoryId > 0) awApplyAuthorCategory($articleId, $categoryId, $userId);
        $pdo->commit();
        return awResult(true, '', ['revision_id' => $revisionId, 'article_id' => $articleId]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return awResult(false, 'Could not save your article: ' . $e->getMessage());
    }
}

/**
 * The author edits their own first version while it is waiting or after changes were requested; it goes back to the queue.
 * Only a revision that is not live yet can be edited this way.
 */
function awResubmit(int $revisionId, int $userId, string $title, string $topic, string $excerpt, string $markdown, int $categoryId = 0): array
{
    if (!awReady()) return awResult(false, 'Article submissions are not available yet (the review tables are missing).');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM article_revisions WHERE id = ? AND author_user_id = ? FOR UPDATE');
        $st->execute([$revisionId, $userId]);
        $rev = $st->fetch();
        if (!$rev) { $pdo->rollBack(); return awResult(false, 'Article not found.'); }
        if (!(int)$rev['is_initial'] || !in_array($rev['status'], ['pending', 'changes_requested'], true)) {
            $pdo->rollBack();
            return awResult(false, 'This article can no longer be edited.');
        }
        $a = $pdo->prepare('SELECT id, is_published FROM articles WHERE id = ? FOR UPDATE');
        $a->execute([(int)$rev['article_id']]);
        $art = $a->fetch();
        if (!$art || (int)$art['is_published'] === 1) { $pdo->rollBack(); return awResult(false, 'This article is already published.'); }

        $pdo->prepare(
            "UPDATE article_revisions SET title = ?, excerpt = ?, markdown = ?, tag_names = ?, status = 'pending',
                    submitted_at = NOW(), decided_at = NULL WHERE id = ?"
        )->execute([$title, $excerpt, $markdown, $topic, $revisionId]);
        $pdo->prepare("UPDATE articles SET title = ?, excerpt = ?, intro = ?, tag = ?, status = 'pending_review' WHERE id = ?")
            ->execute([$title, $excerpt, $excerpt, $topic, (int)$rev['article_id']]);
        if ($categoryId > 0) awApplyAuthorCategory((int)$rev['article_id'], $categoryId, $userId);
        $pdo->commit();
        return awResult(true, '', ['revision_id' => $revisionId, 'article_id' => (int)$rev['article_id']]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return awResult(false, 'Could not save your changes: ' . $e->getMessage());
    }
}

/**
 * Approve a pending revision and make it the live version.
 * $reviewerId = 0 means "auto-published" (the author holds articles.publish): no review row is written.
 * Refuses (and changes nothing) when the article has no category. Safe to call twice: an already approved revision returns ok.
 * @return array{ok:bool,error:string,article_id?:int}
 */
function awApprove(int $revisionId, int $reviewerId, ?string $note = null): array
{
    if (!awReady()) return awResult(false, 'The review tables are missing.');
    $pdo = db();
    $root = dirname(__DIR__);
    $dir = $root . '/art/articles';
    $file = null;          // file we wrote
    $hadOld = false;       // an existing file was overwritten (restore it on failure)
    $oldContent = null;
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM article_revisions WHERE id = ? FOR UPDATE');
        $st->execute([$revisionId]);
        $rev = $st->fetch();
        if (!$rev) { $pdo->rollBack(); return awResult(false, 'Version not found.'); }
        if ($rev['status'] === 'approved') { $pdo->commit(); return awResult(true, '', ['article_id' => (int)$rev['article_id']]); }
        if ($rev['status'] !== 'pending') { $pdo->rollBack(); return awResult(false, 'This version is no longer waiting for review.'); }

        $a = $pdo->prepare('SELECT * FROM articles WHERE id = ? FOR UPDATE');
        $a->execute([(int)$rev['article_id']]);
        $art = $a->fetch();
        if (!$art) { $pdo->rollBack(); return awResult(false, 'The article no longer exists.'); }
        $articleId = (int)$art['id'];

        // An article never goes live without a category (the author picks one on the form; a reviewer can change it).
        $cc = $pdo->prepare('SELECT COUNT(*) FROM article_categories WHERE article_id = ?');
        $cc->execute([$articleId]);
        if ((int)$cc->fetchColumn() < 1) { $pdo->rollBack(); return awResult(false, 'Choose a category before publishing.'); }

        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) { $pdo->rollBack(); return awResult(false, 'The article folder is not writable.'); }

        // Keep the existing file name for an article that already has one; the folder is forced, never taken from data.
        $name = !empty($art['markdown_path']) ? basename((string)$art['markdown_path']) : ((string)$art['slug'] . '-' . $articleId . '.md');
        if (!preg_match('/^[A-Za-z0-9._-]+\.md$/', $name)) $name = (string)$art['slug'] . '-' . $articleId . '.md';
        $file = $dir . '/' . $name;
        if (is_file($file)) { $hadOld = true; $oldContent = (string)file_get_contents($file); }
        $md = str_replace("\r\n", "\n", (string)$rev['markdown']);
        if (file_put_contents($file, rtrim($md) . "\n") === false) throw new RuntimeException('Could not write the article file.');

        $isFirst = (int)$rev['is_initial'] === 1 && (int)$art['is_published'] === 0;
        if ($isFirst) {
            $pdo->prepare(
                "UPDATE articles SET title = ?, excerpt = ?, intro = ?, markdown_path = ?, is_published = 1, status = 'published',
                        published_at = NOW(), live_revision_id = ? WHERE id = ?"
            )->execute([$rev['title'], $rev['excerpt'], $rev['excerpt'], 'art/articles/' . $name, $revisionId, $articleId]);
        } else {
            $pdo->prepare(
                "UPDATE articles SET title = ?, excerpt = ?, markdown_path = ?, is_published = 1, status = 'published',
                        published_at = COALESCE(published_at, NOW()), live_revision_id = ? WHERE id = ?"
            )->execute([$rev['title'], $rev['excerpt'], 'art/articles/' . $name, $revisionId, $articleId]);
        }
        $pdo->prepare("UPDATE article_revisions SET status = 'superseded' WHERE article_id = ? AND id <> ? AND status = 'approved'")
            ->execute([$articleId, $revisionId]);
        $pdo->prepare("UPDATE article_revisions SET status = 'approved', decided_at = NOW() WHERE id = ?")->execute([$revisionId]);
        if ($reviewerId > 0) {
            $pdo->prepare("INSERT INTO article_reviews (article_id, revision_id, reviewer_id, decision, note) VALUES (?,?,?,'approved',?)")
                ->execute([$articleId, $revisionId, $reviewerId, ($note !== null && $note !== '') ? mb_substr($note, 0, 500) : null]);
        }
        $pdo->commit();
        return awResult(true, '', ['article_id' => $articleId]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($file) {
            if ($hadOld) @file_put_contents($file, (string)$oldContent);
            elseif (is_file($file)) @unlink($file);
        }
        return awResult(false, 'Could not publish: ' . $e->getMessage());
    }
}

/**
 * A reviewer sends a pending revision back ('changes_requested') or turns it down ('rejected').
 * A first version that is not live also moves the article row to the same status; an edit of a live article leaves the live version alone.
 */
function awDecide(int $revisionId, int $reviewerId, string $decision, ?string $note = null): array
{
    if (!in_array($decision, ['changes_requested', 'rejected'], true)) return awResult(false, 'Unknown decision.');
    if (!awReady()) return awResult(false, 'The review tables are missing.');
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM article_revisions WHERE id = ? FOR UPDATE');
        $st->execute([$revisionId]);
        $rev = $st->fetch();
        if (!$rev) { $pdo->rollBack(); return awResult(false, 'Version not found.'); }
        if ($rev['status'] !== 'pending') { $pdo->rollBack(); return awResult(false, 'This version is no longer waiting for review.'); }

        $a = $pdo->prepare('SELECT id, is_published FROM articles WHERE id = ? FOR UPDATE');
        $a->execute([(int)$rev['article_id']]);
        $art = $a->fetch();

        $pdo->prepare('UPDATE article_revisions SET status = ?, decided_at = NOW() WHERE id = ?')->execute([$decision, $revisionId]);
        if ($art && (int)$art['is_published'] === 0) {
            $pdo->prepare('UPDATE articles SET status = ? WHERE id = ?')->execute([$decision, (int)$rev['article_id']]);
        }
        $pdo->prepare('INSERT INTO article_reviews (article_id, revision_id, reviewer_id, decision, note) VALUES (?,?,?,?,?)')
            ->execute([(int)$rev['article_id'], $revisionId, $reviewerId > 0 ? $reviewerId : null, $decision, ($note !== null && $note !== '') ? mb_substr($note, 0, 500) : null]);
        $pdo->commit();
        return awResult(true, '', ['article_id' => (int)$rev['article_id']]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return awResult(false, 'Could not save the decision: ' . $e->getMessage());
    }
}

/** Email the author about a decision ('approved', 'changes_requested' or 'rejected'). Never throws. */
function awNotify(int $revisionId, string $decision, ?string $note = null): bool
{
    try {
        require_once __DIR__ . '/mailer.php';
        $row = awGet($revisionId);
        if (!$row || empty($row['author_email'])) return false;
        $name = (string)($row['author_name'] ?? '');

        $isEdit = !(int)$row['is_initial'];
        if ($decision === 'approved') {
            $url = !empty($row['article_slug']) ? articlePermalink((string)$row['article_slug']) : publicSiteUrl();
            $body = '<p>Hi ' . e($name) . ',</p>'
                  . '<p>' . ($isEdit ? 'Your changes are now live:' : 'Your article is now published:') . '</p>'
                  . '<p style="font-size:17px;font-weight:bold;">' . e($row['title']) . '</p>'
                  . '<p><a href="' . e($url) . '" style="display:inline-block;background:#eb1b26;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;">Read it →</a></p>';
            return sendMail($row['author_email'], ($isEdit ? 'Your changes are live: ' : 'Your article was published: ') . $row['title'], siteEmailLayout($isEdit ? 'Changes Published' : 'Article Published', $body, [
                'preheader' => 'Your article is live on the Short Circuit lighting blog.',
            ]));
        }

        $final = $decision === 'rejected';
        $body = '<p>Hi ' . e($name) . ',</p>'
              . '<p>' . ($final ? ($isEdit ? 'Your changes were not accepted (the published article is unchanged):' : 'Your article was not accepted:') : 'Your article needs a few changes before it can be published:') . '</p>'
              . '<p style="font-size:17px;font-weight:bold;">' . e($row['title']) . '</p>'
              . ($note ? '<p><strong>Reviewer note:</strong> ' . e($note) . '</p>' : '')
              . ($final ? '' : '<p>You can edit it and resubmit from your account page.</p>');
        return sendMail($row['author_email'], ($final ? 'Your article was not accepted: ' : 'Your article needs changes: ') . $row['title'], siteEmailLayout($final ? 'Article Not Accepted' : 'Article Needs Changes', $body, [
            'preheader' => 'An update on your article from Short Circuit Company.',
        ]));
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Take a decided version back to 'pending', or delete its record. If it is the LIVE version, the previous approved
 * version goes back live; with none, the article is hidden.
 */
function awWithdraw(int $revisionId, bool $delete): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT r.*, a.live_revision_id, a.markdown_path FROM article_revisions r JOIN articles a ON a.id = r.article_id WHERE r.id = ? FOR UPDATE');
        $st->execute([$revisionId]);
        $rev = $st->fetch();
        if (!$rev) { $pdo->rollBack(); return awResult(false, 'Version not found.'); }
        $aid = (int)$rev['article_id'];
        if ((int)$rev['live_revision_id'] === $revisionId) {
            $p = $pdo->prepare("SELECT * FROM article_revisions WHERE article_id = ? AND id <> ? AND status IN ('superseded','approved') ORDER BY decided_at DESC, id DESC LIMIT 1");
            $p->execute([$aid, $revisionId]);
            $prev = $p->fetch();
            $path = dirname(__DIR__) . '/art/articles/' . basename((string)$rev['markdown_path']);
            if ($prev && is_file($path)) {
                $pdo->prepare('UPDATE articles SET title = ?, excerpt = ?, live_revision_id = ? WHERE id = ?')->execute([$prev['title'], $prev['excerpt'], $prev['id'], $aid]);
                $pdo->prepare("UPDATE article_revisions SET status = 'approved' WHERE id = ?")->execute([$prev['id']]);
                if (file_put_contents($path, rtrim(str_replace("\r\n", "\n", (string)$prev['markdown'])) . "\n") === false) throw new RuntimeException('Could not restore the previous file.');
            } else {
                $pdo->prepare('UPDATE articles SET is_published = 0, live_revision_id = NULL WHERE id = ?')->execute([$aid]);
            }
        }
        if ($delete) {
            $pdo->prepare('DELETE FROM article_reviews WHERE revision_id = ?')->execute([$revisionId]);
            $pdo->prepare('DELETE FROM article_revisions WHERE id = ?')->execute([$revisionId]);
        } else {
            $pdo->prepare("UPDATE article_revisions SET status = 'pending', decided_at = NULL WHERE id = ?")->execute([$revisionId]);
        }
        $pdo->commit();
        return awResult(true);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return awResult(false, 'Could not change the submission: ' . $e->getMessage());
    }
}
