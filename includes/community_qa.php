<?php
/**
 * Community Q&A: question (discussion_topics) -> answers -> threaded replies, votes, accepted answer.
 * Short Circuit Company
 *
 * Tables:  community_posts (answers + replies in one table), community_votes, and extra columns on discussion_topics.
 * Rules:   questions still go through the existing review (topics.create / topics.publish / topics.moderate).
 *          Answers and replies go live at once (like Stack Overflow); moderators can hide them afterwards.
 * Permissions (created by cqEnsureSchema() or db/migration_030_community_qa.sql):
 *          community.answer          write answers and replies, edit/remove your own
 *          community.vote            vote (never on your own content)
 *          community.moderate_posts  hide/restore anyone's post, lock a question, accept any answer
 * Every function returns data or ['ok' => bool, 'error' => ?string, ...]; none of them echo or exit.
 */
require_once __DIR__ . '/community_content.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/settings.php';

const CQ_ANSWER_MIN = 10;
const CQ_ANSWER_MAX = 20000;
const CQ_REPLY_MIN  = 2;
const CQ_REPLY_MAX  = 3000;
const CQ_MAX_DEPTH  = 5;   // deepest stored reply level; deeper replies attach to the same parent as the deepest one
const CQ_SHOW_DEPTH = 3;   // indentation steps drawn on screen

/* ------------------------------------------------------------------ schema (self-healing) */

function cqColExists(string $table, string $column): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $column]);
    return (int)$st->fetchColumn() > 0;
}

/**
 * Creates whatever db/migration_030_community_qa.sql would. Idempotent; the "is everything there" check is one query,
 * so it is cheap to call at the top of every Community page. Returns true when the Q&A tables are usable.
 */
function cqEnsureSchema(): bool
{
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $pdo = db();
        $row = $pdo->query(
            "SELECT
               (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('community_posts','community_votes')) AS t,
               (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'discussion_topics'
                   AND COLUMN_NAME IN ('view_count','score','answer_count','accepted_post_id','is_locked','last_activity_at')) AS c,
               (SELECT COUNT(*) FROM permissions WHERE slug IN ('community.answer','community.vote','community.moderate_posts')) AS p"
        )->fetch();
        if ((int)$row['t'] === 2 && (int)$row['c'] === 6 && (int)$row['p'] === 3) return $ready = true;

        $cols = [
            'view_count'       => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'score'            => 'INT NOT NULL DEFAULT 0',
            'answer_count'     => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'accepted_post_id' => 'INT UNSIGNED DEFAULT NULL',
            'is_locked'        => 'TINYINT(1) NOT NULL DEFAULT 0',
            'last_activity_at' => 'DATETIME DEFAULT NULL',
        ];
        $addedActivity = false;
        foreach ($cols as $name => $ddl) {
            if (!cqColExists('discussion_topics', $name)) {
                $pdo->exec("ALTER TABLE discussion_topics ADD COLUMN $name $ddl");
                if ($name === 'last_activity_at') $addedActivity = true;
            }
        }
        if ($addedActivity) {
            $pdo->exec('UPDATE discussion_topics SET last_activity_at = COALESCE(decided_at, created_at) WHERE last_activity_at IS NULL');
            try { $pdo->exec('ALTER TABLE discussion_topics ADD KEY idx_topic_activity (status, last_activity_at), ADD KEY idx_topic_score (status, score)'); } catch (Throwable $e) { /* keys already there */ }
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS community_posts (
               id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
               topic_id INT UNSIGNED NOT NULL,
               user_id INT UNSIGNED NOT NULL,
               kind ENUM('answer','reply') NOT NULL DEFAULT 'answer',
               parent_id INT UNSIGNED DEFAULT NULL,
               root_id INT UNSIGNED DEFAULT NULL,
               depth TINYINT UNSIGNED NOT NULL DEFAULT 0,
               body TEXT NOT NULL,
               score INT NOT NULL DEFAULT 0,
               is_accepted TINYINT(1) NOT NULL DEFAULT 0,
               status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
               hidden_by VARCHAR(120) DEFAULT NULL,
               hidden_at DATETIME DEFAULT NULL,
               edited_at DATETIME DEFAULT NULL,
               created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
               KEY idx_post_topic (topic_id, kind, status),
               KEY idx_post_root (root_id),
               KEY idx_post_parent (parent_id),
               KEY idx_post_user (user_id, created_at),
               CONSTRAINT fk_cpost_topic FOREIGN KEY (topic_id) REFERENCES discussion_topics(id) ON DELETE CASCADE,
               CONSTRAINT fk_cpost_user  FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS community_votes (
               id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
               target_type ENUM('topic','post') NOT NULL,
               target_id INT UNSIGNED NOT NULL,
               user_id INT UNSIGNED NOT NULL,
               value TINYINT NOT NULL,
               created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
               UNIQUE KEY uq_vote (target_type, target_id, user_id),
               KEY idx_vote_user (user_id),
               CONSTRAINT fk_cvote_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        // Permissions, in the same dashboard group as topics.create.
        $grp = $pdo->query("SELECT group_name FROM permissions WHERE slug = 'topics.create'")->fetchColumn() ?: 'Community';
        $ins = $pdo->prepare('INSERT IGNORE INTO permissions (slug, label, group_name, is_sensitive, sort_order) VALUES (?,?,?,?,?)');
        $ins->execute(['community.answer', 'Answer questions and reply in Community', $grp, 0, 20]);
        $ins->execute(['community.vote', 'Vote on questions, answers and replies', $grp, 0, 21]);
        $ins->execute(['community.moderate_posts', 'Hide/restore answers and replies, lock questions, accept any answer', $grp, 1, 22]);
        // Add-only grants: whoever may ask may answer and vote; whoever moderates topics moderates posts.
        $pdo->exec(
            "INSERT IGNORE INTO role_grants (role_id, permission_id, granted_by)
             SELECT g.role_id, np.id, NULL FROM role_grants g
               JOIN permissions op ON op.id = g.permission_id AND op.slug = 'topics.create'
               JOIN permissions np ON np.slug IN ('community.answer','community.vote')"
        );
        $pdo->exec(
            "INSERT IGNORE INTO role_grants (role_id, permission_id, granted_by)
             SELECT g.role_id, np.id, NULL FROM role_grants g
               JOIN permissions op ON op.id = g.permission_id AND op.slug = 'topics.moderate'
               JOIN permissions np ON np.slug = 'community.moderate_posts'"
        );
        permResetCache();
        return $ready = true;
    } catch (Throwable $e) {
        return $ready = false;
    }
}

function cqReady(): bool
{
    return cqEnsureSchema();
}

/* ------------------------------------------------------------------ small helpers */

function cqCan(?int $uid, string $slug): bool
{
    return $uid !== null && $uid > 0 && userCan($uid, $slug);
}

function cqIsMod(?int $uid): bool
{
    return cqCan($uid, 'community.moderate_posts');
}

function cqNormalizeBody(string $s): string
{
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? $s;
    return trim($s);
}

function cqLen(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function cqInitial(string $name): string
{
    $name = trim($name);
    if ($name === '') return '?';
    return function_exists('mb_strtoupper') ? mb_strtoupper(mb_substr($name, 0, 1)) : strtoupper(substr($name, 0, 1));
}

/** "just now", "12 min ago", "3 days ago", or a date after a month. */
function cqTimeAgo(?string $datetime): string
{
    $t = $datetime ? strtotime($datetime) : false;
    if (!$t) return '';
    $d = time() - $t;
    if ($d < 45) return 'just now';
    if ($d < 3600) { $m = max(1, (int)round($d / 60)); return $m . ' min ago'; }
    if ($d < 86400) { $h = (int)round($d / 3600); return $h . ' hour' . ($h === 1 ? '' : 's') . ' ago'; }
    if ($d < 86400 * 30) { $n = (int)round($d / 86400); return $n . ' day' . ($n === 1 ? '' : 's') . ' ago'; }
    return date('M j, Y', $t);
}

/** Short label for staff, shown next to a name: Short Circuit team members stand out from visitors. */
function cqTeamLabel(?string $legacyRole): string
{
    return in_array($legacyRole, ['employee', 'leader', 'admin'], true) ? 'SC Team' : '';
}

function cqTopicById(int $id): ?array
{
    $st = db()->prepare('SELECT t.*, u.name AS author_name, u.role AS author_role FROM discussion_topics t JOIN users u ON u.id = t.user_id WHERE t.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function cqTopicBySlug(string $slug): ?array
{
    $st = db()->prepare('SELECT t.*, u.name AS author_name, u.role AS author_role FROM discussion_topics t JOIN users u ON u.id = t.user_id WHERE t.slug = ?');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

function cqPostById(int $id): ?array
{
    $st = db()->prepare('SELECT p.*, u.name AS author_name FROM community_posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Site-relative link to a question (works with the page's <base href>). */
function cqTopicUrl(string $slug): string
{
    return 'topic/' . rawurlencode($slug);
}

/** Anchor-friendly absolute link to a post inside its question (emails). */

function cqPostUrl(array $topic, int $postId): string
{
    return topicPermalink($topic['slug']) . '#post-' . $postId;
}

/** Recompute answer_count and drop an accepted answer that no longer exists or is hidden. */
function cqRecountTopic(int $topicId, bool $bumpActivity = false): void
{
    $pdo = db();
    $pdo->prepare("UPDATE discussion_topics SET answer_count = (SELECT COUNT(*) FROM community_posts WHERE topic_id = ? AND kind = 'answer' AND status = 'visible') WHERE id = ?")
        ->execute([$topicId, $topicId]);
    $pdo->prepare(
        "UPDATE discussion_topics t SET t.accepted_post_id = NULL
          WHERE t.id = ? AND t.accepted_post_id IS NOT NULL
            AND NOT EXISTS (SELECT 1 FROM community_posts p WHERE p.id = t.accepted_post_id AND p.status = 'visible' AND p.is_accepted = 1)"
    )->execute([$topicId]);
    if ($bumpActivity) {
        $pdo->prepare('UPDATE discussion_topics SET last_activity_at = NOW() WHERE id = ?')->execute([$topicId]);
    }
}

/** Bump a question's "active" time (e.g. when a moderator accepts it). Safe before the upgrade has run. */
function cqTouchTopic(int $topicId): void
{
    try {
        if (cqReady()) db()->prepare('UPDATE discussion_topics SET last_activity_at = NOW() WHERE id = ?')->execute([$topicId]);
    } catch (Throwable $e) {}
}

function cqRateLimited(int $uid): bool
{
    $max = max(1, settingInt('community.posts_per_5min', 8));
    $st = db()->prepare('SELECT COUNT(*) FROM community_posts WHERE user_id = ? AND created_at > (NOW() - INTERVAL 5 MINUTE)');
    $st->execute([$uid]);
    return (int)$st->fetchColumn() >= $max;
}

/* ------------------------------------------------------------------ writing: answers and replies */

/**
 * Add an answer ($kind 'answer', no parent) or a reply ($kind 'reply', $parentId = the post being replied to).
 * @return array{ok:bool, error:?string, id:int}
 */
function cqAddPost(int $topicId, int $uid, string $kind, ?int $parentId, string $rawBody): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m, 'id' => 0];
    if (!cqReady()) return $fail('Community is being upgraded. Try again in a minute.');
    if (!in_array($kind, ['answer', 'reply'], true)) return $fail('Unknown post type.');
    if (!cqCan($uid, 'community.answer')) return $fail('Your account is not allowed to answer or reply in Community.');

    $topic = cqTopicById($topicId);
    if (!$topic || $topic['status'] !== 'approved') return $fail('This question is not open for answers.');
    $mod = cqIsMod($uid);
    if (!empty($topic['is_locked']) && !$mod) return $fail('This question is locked. No new answers or replies.');

    $body = cqNormalizeBody($rawBody);
    $min = $kind === 'answer' ? CQ_ANSWER_MIN : CQ_REPLY_MIN;
    $max = $kind === 'answer' ? CQ_ANSWER_MAX : CQ_REPLY_MAX;
    if (cqLen($body) < $min) return $fail($kind === 'answer'
        ? 'Your answer is too short. Explain it in at least ' . $min . ' characters.'
        : 'Write a little more before you post your reply.');
    if (cqLen($body) > $max) return $fail('That is too long (max ' . number_format($max) . ' characters).');

    $rootId = null; $depth = 0; $pid = null;
    if ($kind === 'reply') {
        $parent = $parentId ? cqPostById($parentId) : null;
        if (!$parent || (int)$parent['topic_id'] !== $topicId) return $fail('The post you are replying to was not found.');
        if ($parent['status'] !== 'visible' && !$mod) return $fail('You cannot reply to a removed post.');
        if ((int)$parent['depth'] >= CQ_MAX_DEPTH) {
            // Too deep: attach next to the deepest reply and tag who it is for.
            $body = '@' . $parent['author_name'] . ' ' . $body;
            $parent = cqPostById((int)$parent['parent_id']) ?: $parent;
        }
        $pid = (int)$parent['id'];
        $rootId = $parent['kind'] === 'answer' ? (int)$parent['id'] : (int)$parent['root_id'];
        $depth = (int)$parent['depth'] + 1;
    } else {
        $parentId = null;
    }

    if (cqRateLimited($uid) && !$mod) return $fail('You are posting very quickly. Wait a few minutes and try again.');
    $dup = db()->prepare("SELECT COUNT(*) FROM community_posts WHERE user_id = ? AND topic_id = ? AND body = ? AND created_at > (NOW() - INTERVAL 10 MINUTE)");
    $dup->execute([$uid, $topicId, $body]);
    if ((int)$dup->fetchColumn() > 0) return $fail('You already posted exactly this a moment ago.');

    $pdo = db();
    $pdo->prepare('INSERT INTO community_posts (topic_id, user_id, kind, parent_id, root_id, depth, body) VALUES (?,?,?,?,?,?,?)')
        ->execute([$topicId, $uid, $kind, $pid, $rootId, $depth, $body]);
    $id = (int)$pdo->lastInsertId();
    cqRecountTopic($topicId, true);

    cqNotify($topic, cqPostById($id), $kind === 'reply' ? cqPostById((int)$pid) : null);
    return ['ok' => true, 'error' => null, 'id' => $id];
}

/** Email whoever was answered/replied to. Never throws, never blocks posting. */
function cqNotify(array $topic, ?array $post, ?array $parent): void
{
    if (!$post || defined('CQ_TEST_NO_MAIL') || !settingBool('community.notify_replies', true)) return;
    try {
        require_once __DIR__ . '/mailer.php';
        $targetUserId = $parent ? (int)$parent['user_id'] : (int)$topic['user_id'];
        if ($targetUserId === (int)$post['user_id']) return;
        $st = db()->prepare('SELECT name, email FROM users WHERE id = ? AND is_active = 1');
        $st->execute([$targetUserId]);
        $to = $st->fetch();
        if (!$to || !filter_var($to['email'], FILTER_VALIDATE_EMAIL) || str_ends_with($to['email'], '@admin.invalid')) return;

        $isReply = $post['kind'] === 'reply';
        $url = cqPostUrl($topic, (int)$post['id']);
        $excerpt = markdownPlainText((string)$post['body'], 220);
        $body = '<p>Hi ' . e($to['name']) . ',</p>'
              . '<p><strong>' . e($post['author_name']) . '</strong> ' . ($isReply ? 'replied to your ' . ($parent && $parent['kind'] === 'answer' ? 'answer' : 'reply') : 'answered your question') . ' in:</p>'
              . '<p style="font-size:17px;font-weight:bold;">' . e($topic['title']) . '</p>'
              . '<blockquote style="margin:0 0 16px;padding:10px 14px;border-left:4px solid #eb1b26;background:#f5f5f5;">' . e($excerpt) . '</blockquote>'
              . '<p><a href="' . e($url) . '" style="display:inline-block;background:#eb1b26;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none;">Open the conversation →</a></p>';
        sendMail($to['email'], ($isReply ? 'New reply: ' : 'New answer: ') . $topic['title'], siteEmailLayout($isReply ? 'New Reply' : 'New Answer', $body, [
            'preheader' => $post['author_name'] . ' ' . ($isReply ? 'replied' : 'answered') . ' on the Short Circuit Community.',
        ]));
    } catch (Throwable $e) { /* a failed email must never break posting */ }
}

/** @return array{ok:bool, error:?string} */
function cqEditPost(int $postId, int $uid, string $rawBody): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m];
    $post = cqPostById($postId);
    if (!$post) return $fail('Post not found.');
    $mod = cqIsMod($uid);
    $own = (int)$post['user_id'] === $uid && cqCan($uid, 'community.answer');
    if (!$own && !$mod) return $fail('You can only edit your own posts.');
    $topic = cqTopicById((int)$post['topic_id']);
    if (!$topic) return $fail('Question not found.');
    if (!empty($topic['is_locked']) && !$mod) return $fail('This question is locked.');
    if ($post['status'] !== 'visible' && !$mod) return $fail('This post was removed.');

    $body = cqNormalizeBody($rawBody);
    $min = $post['kind'] === 'answer' ? CQ_ANSWER_MIN : CQ_REPLY_MIN;
    $max = $post['kind'] === 'answer' ? CQ_ANSWER_MAX : CQ_REPLY_MAX;
    if (cqLen($body) < $min) return $fail('That is too short.');
    if (cqLen($body) > $max) return $fail('That is too long (max ' . number_format($max) . ' characters).');
    if ($body === $post['body']) return ['ok' => true, 'error' => null];

    db()->prepare('UPDATE community_posts SET body = ?, edited_at = NOW() WHERE id = ?')->execute([$body, $postId]);
    db()->prepare('UPDATE discussion_topics SET last_activity_at = NOW() WHERE id = ?')->execute([(int)$post['topic_id']]);
    return ['ok' => true, 'error' => null];
}

/**
 * Hide ($hide = true) or restore a post. The author may remove their own post; only moderators restore.
 * Hiding an answer clears its accepted mark. Replies under a hidden post stay visible (the thread keeps its shape).
 * @return array{ok:bool, error:?string}
 */
function cqSetPostHidden(int $postId, int $uid, bool $hide): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m];
    $post = cqPostById($postId);
    if (!$post) return $fail('Post not found.');
    $mod = cqIsMod($uid);
    $own = (int)$post['user_id'] === $uid && cqCan($uid, 'community.answer');
    if ($hide) {
        if (!$mod && !$own) return $fail('You can only remove your own posts.');
        if (!$mod) {
            $t = cqTopicById((int)$post['topic_id']);
            if ($t && !empty($t['is_locked'])) return $fail('This question is locked.');
        }
    } elseif (!$mod) {
        return $fail('Only a moderator can restore a post.');
    }
    $actor = $uid;
    $name = db()->prepare('SELECT name FROM users WHERE id = ?');
    $name->execute([$uid]);
    $label = (string)($name->fetchColumn() ?: 'User ' . $actor);

    if ($hide) {
        db()->prepare("UPDATE community_posts SET status = 'hidden', is_accepted = 0, hidden_by = ?, hidden_at = NOW() WHERE id = ?")
            ->execute([mb_substr($label . ($mod ? ' (moderator)' : ''), 0, 120), $postId]);
    } else {
        db()->prepare("UPDATE community_posts SET status = 'visible', hidden_by = NULL, hidden_at = NULL WHERE id = ?")->execute([$postId]);
    }
    cqRecountTopic((int)$post['topic_id']);
    return ['ok' => true, 'error' => null];
}

/** @return array{ok:bool, error:?string, locked:bool} */
function cqSetLocked(int $topicId, int $uid, bool $lock): array
{
    if (!cqIsMod($uid)) return ['ok' => false, 'error' => 'Only a moderator can lock a question.', 'locked' => !$lock];
    db()->prepare('UPDATE discussion_topics SET is_locked = ? WHERE id = ?')->execute([$lock ? 1 : 0, $topicId]);
    return ['ok' => true, 'error' => null, 'locked' => $lock];
}

/**
 * Mark an answer as the accepted one (the asker or a moderator). Accepting the accepted answer again un-accepts it.
 * @return array{ok:bool, error:?string, accepted:bool}
 */
function cqAcceptAnswer(int $postId, int $uid): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m, 'accepted' => false];
    $post = cqPostById($postId);
    if (!$post || $post['kind'] !== 'answer' || $post['status'] !== 'visible') return $fail('Only a visible answer can be accepted.');
    $topic = cqTopicById((int)$post['topic_id']);
    if (!$topic) return $fail('Question not found.');
    $isAsker = (int)$topic['user_id'] === $uid;
    if (!$isAsker && !cqIsMod($uid)) return $fail('Only the person who asked can accept an answer.');

    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ((int)$post['is_accepted'] === 1) {
            $pdo->prepare('UPDATE community_posts SET is_accepted = 0 WHERE id = ?')->execute([$postId]);
            $pdo->prepare('UPDATE discussion_topics SET accepted_post_id = NULL WHERE id = ?')->execute([(int)$topic['id']]);
            $accepted = false;
        } else {
            $pdo->prepare("UPDATE community_posts SET is_accepted = 0 WHERE topic_id = ? AND kind = 'answer'")->execute([(int)$topic['id']]);
            $pdo->prepare('UPDATE community_posts SET is_accepted = 1 WHERE id = ?')->execute([$postId]);
            $pdo->prepare('UPDATE discussion_topics SET accepted_post_id = ?, last_activity_at = NOW() WHERE id = ?')->execute([$postId, (int)$topic['id']]);
            $accepted = true;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return $fail('Could not save that. Try again.');
    }
    return ['ok' => true, 'error' => null, 'accepted' => $accepted];
}

/* ------------------------------------------------------------------ voting */

/**
 * Vote on a question ('topic') or an answer/reply ('post'). $value 1 or -1; voting the same way again removes the vote.
 * Replies take up-votes only. Nobody votes on their own content.
 * @return array{ok:bool, error:?string, score:int, my:int}
 */
function cqVote(string $type, int $id, int $uid, int $value): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m, 'score' => 0, 'my' => 0];
    if (!cqReady()) return $fail('Community is being upgraded.');
    if (!in_array($type, ['topic', 'post'], true) || !in_array($value, [1, -1], true)) return $fail('Bad vote.');
    if (!cqCan($uid, 'community.vote')) return $fail('Your account is not allowed to vote.');

    if ($type === 'topic') {
        $row = cqTopicById($id);
        if (!$row || $row['status'] !== 'approved') return $fail('Question not found.');
        $ownerId = (int)$row['user_id']; $topicId = (int)$row['id']; $locked = !empty($row['is_locked']);
    } else {
        $row = cqPostById($id);
        if (!$row || $row['status'] !== 'visible') return $fail('Post not found.');
        $t = cqTopicById((int)$row['topic_id']);
        if (!$t || $t['status'] !== 'approved') return $fail('Question not found.');
        if ($row['kind'] === 'reply' && $value < 0) return $fail('Replies can only be up-voted.');
        $ownerId = (int)$row['user_id']; $topicId = (int)$t['id']; $locked = !empty($t['is_locked']);
    }
    if ($ownerId === $uid) return $fail('You cannot vote on your own post.');
    if ($locked && !cqIsMod($uid)) return $fail('This question is locked.');

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT id, value FROM community_votes WHERE target_type = ? AND target_id = ? AND user_id = ? FOR UPDATE');
        $st->execute([$type, $id, $uid]);
        $existing = $st->fetch();
        $my = $value;
        if ($existing && (int)$existing['value'] === $value) {
            $pdo->prepare('DELETE FROM community_votes WHERE id = ?')->execute([(int)$existing['id']]);
            $my = 0;
        } elseif ($existing) {
            $pdo->prepare('UPDATE community_votes SET value = ?, created_at = NOW() WHERE id = ?')->execute([$value, (int)$existing['id']]);
        } else {
            $pdo->prepare('INSERT INTO community_votes (target_type, target_id, user_id, value) VALUES (?,?,?,?)')->execute([$type, $id, $uid, $value]);
        }
        $sum = $pdo->prepare('SELECT COALESCE(SUM(value), 0) FROM community_votes WHERE target_type = ? AND target_id = ?');
        $sum->execute([$type, $id]);
        $score = (int)$sum->fetchColumn();
        $table = $type === 'topic' ? 'discussion_topics' : 'community_posts';
        $pdo->prepare("UPDATE $table SET score = ? WHERE id = ?")->execute([$score, $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return $fail('Could not save your vote. Try again.');
    }
    return ['ok' => true, 'error' => null, 'score' => $score, 'my' => $my];
}

/** The signed-in person's votes on one question page: ['topic' => 1|-1|0, 'post' => [postId => 1|-1]]. */
function cqMyVotes(?int $uid, int $topicId): array
{
    $out = ['topic' => 0, 'post' => []];
    if (!$uid || !cqReady()) return $out;
    $st = db()->prepare("SELECT value FROM community_votes WHERE target_type = 'topic' AND target_id = ? AND user_id = ?");
    $st->execute([$topicId, $uid]);
    $out['topic'] = (int)($st->fetchColumn() ?: 0);
    $st = db()->prepare(
        "SELECT v.target_id, v.value FROM community_votes v JOIN community_posts p ON p.id = v.target_id
          WHERE v.target_type = 'post' AND v.user_id = ? AND p.topic_id = ?"
    );
    $st->execute([$uid, $topicId]);
    foreach ($st->fetchAll() as $r) $out['post'][(int)$r['target_id']] = (int)$r['value'];
    return $out;
}

/* ------------------------------------------------------------------ reading: the thread of one question */

/**
 * All answers of a question with their reply threads.
 * $answerSort: 'votes' (default; accepted answer always first), 'newest', 'oldest'.
 * Each answer gets 'replies' = flat list in reading order, every reply with 'depth' (1 = reply to the answer) and 'reply_to' (name).
 * Hidden posts are dropped, except that a hidden post with visible replies under it stays as a "removed" stub, and moderators see everything.
 */
function cqThread(int $topicId, bool $isMod, string $answerSort = 'votes'): array
{
    if (!cqReady()) return [];
    $st = db()->prepare(
        'SELECT p.*, u.name AS author_name, u.role AS author_role FROM community_posts p
           JOIN users u ON u.id = p.user_id WHERE p.topic_id = ? ORDER BY p.created_at ASC, p.id ASC'
    );
    $st->execute([$topicId]);
    $all = [];
    $children = [];
    foreach ($st->fetchAll() as $r) {
        $r['id'] = (int)$r['id'];
        $all[$r['id']] = $r;
        if ($r['parent_id'] !== null) $children[(int)$r['parent_id']][] = $r['id'];
    }

    // Does this post, or anything under it, stay visible?
    $keeps = [];
    $subtreeVisible = function (int $id) use (&$subtreeVisible, &$keeps, $all, $children): bool {
        if (isset($keeps[$id])) return $keeps[$id];
        $alive = $all[$id]['status'] === 'visible';
        foreach ($children[$id] ?? [] as $c) { if ($subtreeVisible($c)) $alive = true; }
        return $keeps[$id] = $alive;
    };

    $answers = [];
    foreach ($all as $id => $p) {
        if ($p['kind'] !== 'answer') continue;
        if (!$isMod && !$subtreeVisible($id)) continue;
        $p['replies'] = [];
        $walk = function (int $parentId) use (&$walk, &$p, $all, $children, $isMod, $subtreeVisible): void {
            foreach ($children[$parentId] ?? [] as $cid) {
                $c = $all[$cid];
                if (!$isMod && !$subtreeVisible($cid)) continue;
                $c['reply_to'] = $all[$parentId]['author_name'] ?? '';
                $p['replies'][] = $c;
                $walk($cid);
            }
        };
        $walk($id);
        $answers[] = $p;
    }

    usort($answers, static function (array $a, array $b) use ($answerSort): int {
        // A removed stub never outranks a live answer.
        $av = $a['status'] === 'visible' ? 0 : 1; $bv = $b['status'] === 'visible' ? 0 : 1;
        if ($av !== $bv) return $av <=> $bv;
        if ((int)$a['is_accepted'] !== (int)$b['is_accepted']) return (int)$b['is_accepted'] <=> (int)$a['is_accepted'];
        if ($answerSort === 'newest') return [$b['created_at'], $b['id']] <=> [$a['created_at'], $a['id']];
        if ($answerSort === 'oldest') return [$a['created_at'], $a['id']] <=> [$b['created_at'], $b['id']];
        return [(int)$b['score'], $a['created_at'], $a['id']] <=> [(int)$a['score'], $b['created_at'], $b['id']];
    });
    return $answers;
}

/* ------------------------------------------------------------------ reading: the question list */

/**
 * @param array{category?:string, sort?:string, q?:string, page?:int, per_page?:int} $f
 * sort: 'active' (default), 'newest', 'votes', 'unanswered', 'solved'
 * @return array{rows:array, total:int, pages:int, page:int}
 */
function cqListTopics(array $f): array
{
    $category = trim((string)($f['category'] ?? ''));
    $sort = (string)($f['sort'] ?? 'active');
    $q = trim((string)($f['q'] ?? ''));
    $page = max(1, (int)($f['page'] ?? 1));
    $per = max(1, min(50, (int)($f['per_page'] ?? 15)));

    $where = "t.status = 'approved'";
    $params = [];
    if ($category !== '') { $where .= ' AND t.category = ?'; $params[] = $category; }
    if ($sort === 'unanswered') $where .= ' AND t.answer_count = 0';
    if ($sort === 'solved') $where .= ' AND t.accepted_post_id IS NOT NULL';
    foreach (array_slice(searchWords($q), 0, 6) as $w) {
        $where .= ' AND (t.title LIKE ? OR t.body LIKE ?)';
        $like = '%' . likeEscape($w) . '%';
        $params[] = $like; $params[] = $like;
    }
    $order = match ($sort) {
        'newest'     => 't.created_at DESC, t.id DESC',
        'votes'      => 't.score DESC, t.created_at DESC',
        'unanswered' => 't.created_at DESC, t.id DESC',
        default      => 'COALESCE(t.last_activity_at, t.created_at) DESC, t.id DESC',
    };

    $cnt = db()->prepare("SELECT COUNT(*) FROM discussion_topics t WHERE $where");
    $cnt->execute($params);
    $total = (int)$cnt->fetchColumn();
    $pages = max(1, (int)ceil($total / $per));
    $page = min($page, $pages);

    $st = db()->prepare(
        "SELECT t.id, t.title, t.slug, t.category, t.body, t.created_at, t.score, t.view_count, t.answer_count, t.accepted_post_id, t.is_locked,
                COALESCE(t.last_activity_at, t.created_at) AS active_at, u.name AS author_name, u.role AS author_role
           FROM discussion_topics t JOIN users u ON u.id = t.user_id
          WHERE $where ORDER BY $order LIMIT ? OFFSET ?"
    );
    $i = 1;
    foreach ($params as $p) $st->bindValue($i++, $p);
    $st->bindValue($i++, $per, PDO::PARAM_INT);
    $st->bindValue($i++, ($page - 1) * $per, PDO::PARAM_INT);
    $st->execute();
    return ['rows' => $st->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
}

/** Sidebar numbers. */
function cqStats(): array
{
    $out = ['questions' => 0, 'answers' => 0, 'solved' => 0, 'unanswered' => 0];
    try {
        $r = db()->query(
            "SELECT COUNT(*) AS q, COALESCE(SUM(answer_count),0) AS a, COALESCE(SUM(accepted_post_id IS NOT NULL),0) AS s, COALESCE(SUM(answer_count = 0),0) AS u
               FROM discussion_topics WHERE status = 'approved'"
        )->fetch();
        $out = ['questions' => (int)$r['q'], 'answers' => (int)$r['a'], 'solved' => (int)$r['s'], 'unanswered' => (int)$r['u']];
    } catch (Throwable $e) {}
    return $out;
}

/** [['category' => 'Standards', 'n' => 4], ...] for approved questions, biggest first. */
function cqCategoryCounts(): array
{
    try {
        return db()->query("SELECT category, COUNT(*) AS n FROM discussion_topics WHERE status = 'approved' AND category != '' GROUP BY category ORDER BY n DESC, category ASC")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** Counts a person has earned, for the account page and the author byline. */
function cqUserActivity(int $uid): array
{
    $out = ['questions' => 0, 'answers' => 0, 'accepted' => 0];
    try {
        $st = db()->prepare("SELECT COUNT(*) FROM discussion_topics WHERE user_id = ? AND status = 'approved'");
        $st->execute([$uid]);
        $out['questions'] = (int)$st->fetchColumn();
        if (cqReady()) {
            $st = db()->prepare("SELECT COUNT(*), COALESCE(SUM(is_accepted),0) FROM community_posts WHERE user_id = ? AND kind = 'answer' AND status = 'visible'");
            $st->execute([$uid]);
            [$out['answers'], $out['accepted']] = array_map('intval', $st->fetch(PDO::FETCH_NUM));
        }
    } catch (Throwable $e) {}
    return $out;
}
