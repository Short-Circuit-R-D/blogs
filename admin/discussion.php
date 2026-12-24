<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/community_content.php';
require_once __DIR__ . '/../includes/community_qa.php';
requireLogin();
if (!can('topics.moderate') && !can('comments.manage') && !isSuperAdminUser(currentUserId())) {
    permDeny('comments.manage');
}
$meId = (int)currentUserId();
$isSuper = isSuperAdminUser($meId);
$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$topic = $id ? cqTopicById($id) : null;
if (!$topic) redirect('topics.php');
$ready = cqReady();

/** A post and every reply under it. */
function dcTree(PDO $pdo, int $topicId, int $postId): array
{
    $st = $pdo->prepare('SELECT id, parent_id FROM community_posts WHERE topic_id = ?');
    $st->execute([$topicId]);
    $all = $st->fetchAll();
    $ids = in_array($postId, array_map('intval', array_column($all, 'id')), true) ? [$postId] : [];
    for ($i = 0; $i < count($ids); $i++) {
        foreach ($all as $p) if ((int)$p['parent_id'] === $ids[$i] && !in_array((int)$p['id'], $ids, true)) $ids[] = (int)$p['id'];
    }
    return $ids;
}
function dcPurge(PDO $pdo, string $type, array $ids): void
{
    if (!$ids) return;
    $in = implode(',', array_map('intval', $ids));
    foreach (['community_reactions', 'community_votes'] as $t) {
        try { $pdo->exec("DELETE FROM $t WHERE target_type = '$type' AND target_id IN ($in)"); } catch (PDOException $e) { /* table not installed */ }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $action = (string)($_POST['action'] ?? '');
    $postId = (int)($_POST['post_id'] ?? 0);
    if ($action === 'delete_topic') {
        requireCan('topics.delete_any');
        $pdo->beginTransaction();
        if ($ready) {
            $st = $pdo->prepare('SELECT id FROM community_posts WHERE topic_id = ?');
            $st->execute([$id]);
            dcPurge($pdo, 'post', $st->fetchAll(PDO::FETCH_COLUMN));
            dcPurge($pdo, 'topic', [$id]);
            $pdo->prepare('DELETE FROM community_posts WHERE topic_id = ?')->execute([$id]);
        }
        $pdo->prepare('DELETE FROM discussion_topics WHERE id = ?')->execute([$id]);
        $pdo->commit();
        redirect('topics.php');
    }
    if ($ready && ($action === 'lock' || $action === 'unlock')) {
        $pdo->prepare('UPDATE discussion_topics SET is_locked = ? WHERE id = ?')->execute([$action === 'lock' ? 1 : 0, $id]);
    }
    if ($ready && $action === 'hide') {
        cqSetPostHidden($postId, $meId, true);
    }
    if ($ready && $action === 'restore') {
        if (!$isSuper) permDeny('comments.delete_any');
        cqSetPostHidden($postId, $meId, false);
    }
    if ($ready && $action === 'delete_post') {
        if (!$isSuper) permDeny('comments.delete_any');
        cqHardDeletePost($postId, $meId);
    }
    redirect('discussion.php?id=' . $id);
}

$posts = [];
if ($ready) {
    $sql = $isSuper
        ? 'SELECT p.*, u.name AS author_name FROM community_posts p LEFT JOIN users u ON u.id = p.user_id WHERE p.topic_id = ? ORDER BY p.id'
        : "SELECT p.*, u.name AS author_name FROM community_posts p LEFT JOIN users u ON u.id = p.user_id WHERE p.topic_id = ? AND p.status = 'visible' AND p.is_active = 1 ORDER BY p.id";
    $st = $pdo->prepare($sql);
    $st->execute([$id]);
    $posts = $st->fetchAll();
}
function dcButton(int $id, string $action, string $label, int $postId = 0, string $confirm = '', bool $danger = false): void
{
    echo '<form method="post"' . ($confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\')"' : '') . '>'
        . '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="post_id" value="' . $postId . '"><input type="hidden" name="action" value="' . $action . '">'
        . '<button class="action-btn' . ($danger ? ' action-btn-danger' : '') . '">' . e($label) . '</button></form>';
}

$pageTitle = 'Discussion';
$activeNav = 'topics';
include __DIR__ . '/partials_header.php';
?>
<p class="page-sub"><a href="topics">← All discussions</a></p>
<article class="sub-card">
  <h3><?= e($topic['title']) ?></h3>
  <div class="sub-preview"><?= renderUserMarkdown((string)$topic['body']) ?></div>
  <div class="row-actions" style="display:flex;gap:8px;margin-top:12px;">
    <a class="action-btn" href="topic/<?= $id ?>">Edit</a>
    <?php if ($ready) dcButton($id, empty($topic['is_locked']) ? 'lock' : 'unlock', empty($topic['is_locked']) ? 'Lock replies' : 'Unlock replies'); ?>
    <?php if (can('topics.delete_any')) dcButton($id, 'delete_topic', 'Delete whole discussion', 0, 'Delete this discussion with all its replies? This cannot be undone.', true); ?>
  </div>
</article>
<h3>Replies (<?= count($posts) ?>)</h3>
<?php foreach ($posts as $p): $pid = (int)$p['id']; $hidden = $p['status'] === 'hidden'; ?>
<article class="sub-card" id="p<?= $pid ?>"<?= $hidden ? ' style="opacity:.6"' : '' ?>>
  <p class="sub-meta"><strong><?= e($p['author_name'] ?? 'Deleted user') ?></strong> · #<?= $pid ?><?php if (!empty($p['parent_id'])): ?> · reply to <a href="#p<?= (int)$p['parent_id'] ?>">#<?= (int)$p['parent_id'] ?></a><?php endif; ?><?= $hidden ? ' · Hidden' : '' ?></p>
  <div class="sub-preview"><?= renderUserMarkdown((string)$p['body']) ?></div>
  <div style="display:flex;gap:8px;margin-top:8px;">
    <?php if (!$hidden): ?>
      <?php dcButton($id, 'hide', 'Hide / deactivate', $pid, 'Hide this reply? Only Super Admin will be able to see it.'); ?>
    <?php elseif ($isSuper): ?>
      <?php dcButton($id, 'restore', 'Restore', $pid); ?>
    <?php endif; ?>
    <?php if ($isSuper) dcButton($id, 'delete_post', 'Delete permanently with replies', $pid, 'Permanently delete this reply and everything under it? This cannot be undone.', true); ?>
  </div>
</article>
<?php endforeach; ?>
<?php include __DIR__ . '/partials_footer.php'; ?>
