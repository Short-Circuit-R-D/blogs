<?php
/**
 * Move article_submissions (LEGACY) into the revision tables (B4d / B6).
 *
 *   php db/migrate_submissions_to_revisions.php           shows what WOULD happen (changes nothing)
 *   php db/migrate_submissions_to_revisions.php --apply   does it
 *
 * What happens to each old submission:
 *   pending  -> a not-yet-public article + revision 1 'pending'              (shows up in Admin > Article Submissions)
 *   rejected -> a not-yet-public article + revision 1 'changes_requested'    (the old "rejected" meant "edit and resubmit";
 *               the old reject reason becomes the reviewer note; the author can edit it again from My Account)
 *   approved -> the article already exists: it gets revision 1 'approved' and becomes the live revision (history only)
 *
 * Safe to run again: a pending/rejected submission is marked by setting its article_id; an approved one is skipped when its
 * article already has revisions. The article_submissions table itself is never deleted here (that is B8).
 * Take a database backup before --apply.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/community_content.php';
require_once __DIR__ . '/../includes/article_workflow.php';

$apply = in_array('--apply', $argv ?? [], true);
$pdo = db();

if (!ccTableExists('article_submissions')) { echo "No article_submissions table: nothing to do.\n"; exit(0); }
if (!awReady()) { fwrite(STDERR, "The review tables (article_revisions, article_reviews) or articles.status / live_revision_id are missing. Apply the review migration first.\n"); exit(1); }

echo $apply ? "APPLYING\n" : "DRY RUN (add --apply to change the database)\n";

$subs = $pdo->query('SELECT * FROM article_submissions ORDER BY id')->fetchAll();
$counts = ['pending' => 0, 'rejected' => 0, 'approved' => 0, 'skipped' => 0, 'failed' => 0];

foreach ($subs as $s) {
    $id = (int)$s['id'];
    $status = (string)$s['status'];

    if ($status === 'approved') {
        $aid = (int)($s['article_id'] ?? 0);
        $has = $pdo->prepare('SELECT COUNT(*) FROM article_revisions WHERE article_id = ?');
        $has->execute([$aid]);
        if ($aid <= 0 || (int)$has->fetchColumn() > 0) { $counts['skipped']++; continue; }
        $art = $pdo->prepare('SELECT id FROM articles WHERE id = ?');
        $art->execute([$aid]);
        if (!$art->fetch()) { echo "  #$id approved, article $aid no longer exists: skipped\n"; $counts['skipped']++; continue; }
        echo "  #$id approved -> history revision for article $aid\n";
        if ($apply) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    "INSERT INTO article_revisions (article_id, revision_no, author_user_id, title, excerpt, markdown, tag_names, is_initial, status, submitted_at, decided_at)
                     VALUES (?,?,?,?,?,?,?,?, 'approved', ?, ?)"
                )->execute([$aid, 1, (int)$s['user_id'], $s['title'], $s['excerpt'], $s['markdown'], $s['topic'], 1, $s['created_at'], $s['decided_at'] ?: $s['created_at']]);
                $rid = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE articles SET live_revision_id = ? WHERE id = ? AND live_revision_id IS NULL')->execute([$rid, $aid]);
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                echo "    FAILED: " . $e->getMessage() . "\n"; $counts['failed']++; continue;
            }
        }
        $counts['approved']++;
        continue;
    }

    if (!empty($s['article_id'])) { $counts['skipped']++; continue; }   // already moved
    if (!in_array($status, ['pending', 'rejected'], true)) { $counts['skipped']++; continue; }

    echo "  #$id $status -> new article + revision ('" . mb_substr((string)$s['title'], 0, 50) . "')\n";
    if (!$apply) { $counts[$status]++; continue; }

    $res = awSubmitNew((int)$s['user_id'], (string)$s['title'], (string)$s['topic'], (string)$s['excerpt'], (string)$s['markdown']);
    if (!$res['ok']) { echo "    FAILED: " . $res['error'] . "\n"; $counts['failed']++; continue; }
    $rid = (int)$res['revision_id'];
    $aid = (int)$res['article_id'];
    try {
        $pdo->prepare('UPDATE article_revisions SET submitted_at = ? WHERE id = ?')->execute([$s['created_at'], $rid]);
        $pdo->prepare('UPDATE articles SET created_at = ? WHERE id = ?')->execute([$s['created_at'], $aid]);
        if ($status === 'rejected') {
            $d = awDecide($rid, 0, 'changes_requested', $s['reject_reason'] ?: null);
            if (!$d['ok']) throw new RuntimeException($d['error']);
        }
        $pdo->prepare('UPDATE article_submissions SET article_id = ? WHERE id = ?')->execute([$aid, $id]);   // marks it as moved
        $counts[$status]++;
    } catch (Throwable $e) {
        echo "    FAILED while finishing: " . $e->getMessage() . " (article $aid / revision $rid was created; check it by hand)\n";
        $counts['failed']++;
    }
}

echo "\n" . ($apply ? 'Moved' : 'Would move') . ": pending {$counts['pending']}, rejected {$counts['rejected']}, approved(history) {$counts['approved']}. Skipped {$counts['skipped']}. Failed {$counts['failed']}.\n";
exit($counts['failed'] === 0 ? 0 : 1);
