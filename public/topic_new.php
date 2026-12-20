<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_content.php';
require_once __DIR__ . '/partials_md_editor.php';

requireCommunityTopics();                     // 404 while the Community switch is off
$me = requireUserCan('topics.create');
$meId = (int)$me['id'];
$autoPublish = userCan($meId, 'topics.publish');   // may publish without review

const TOPIC_BODY_MAX = 50000; // characters; column is TEXT (64 KB)

// ?id=NN edits one of your own topics (it goes back through review unless your account auto-publishes).
$editId = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
$existing = null;
if ($editId) {
    if (!userCan($meId, 'topics.update_own')) {
        http_response_code(403);
        die('Your account does not currently have permission to edit topics.');
    }
    $stmt = db()->prepare('SELECT * FROM discussion_topics WHERE id = ? AND user_id = ?');
    $stmt->execute([$editId, $me['id']]);
    $existing = $stmt->fetch();
    if (!$existing) { http_response_code(404); die('Topic not found.'); }
}

$title    = $existing['title'] ?? '';
$category = $existing['category'] ?? '';
$body     = $existing['body'] ?? '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();
    $title    = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $body     = str_replace("\r\n", "\n", trim($_POST['body'] ?? ''));
    $cat      = $category !== '' ? $category : 'General';

    if ($title === '' || $body === '') {
        $error = 'Please add a title and some content.';
    } elseif (mb_strlen($title) > 160) {
        $error = 'Title is too long (max 160 characters).';
    } elseif (mb_strlen($cat) > 60) {
        $error = 'Category is too long (max 60 characters).';
    } elseif (mb_strlen($body) > TOPIC_BODY_MAX) {
        $error = 'Your topic is too long (max ' . number_format(TOPIC_BODY_MAX) . ' characters).';
    } else {
        $status = $autoPublish ? 'approved' : 'pending';
        $decidedBy = $autoPublish ? 'Auto-published' : null;
        $decidedAt = $autoPublish ? date('Y-m-d H:i:s') : null;

        if ($existing) {
            $slug = $existing['slug']; // keep the URL stable
            db()->prepare(
                'UPDATE discussion_topics SET title=?, category=?, body=?, status=?, reject_reason=NULL, decided_by=?, decided_at=? WHERE id=? AND user_id=?'
            )->execute([$title, $cat, $body, $status, $decidedBy, $decidedAt, $existing['id'], $me['id']]);
        } else {
            $slug = uniqueTopicSlug($title);
            db()->prepare(
                'INSERT INTO discussion_topics (user_id, title, slug, category, body, status, decided_by, decided_at) VALUES (?,?,?,?,?,?,?,?)'
            )->execute([$me['id'], $title, $slug, $cat, $body, $status, $decidedBy, $decidedAt]);
        }
        redirect($autoPublish ? 'topic.php?slug=' . urlencode($slug) : 'account.php?posted=1');
    }
}

$cats = [];
try { $cats = getDiscussionCategories(); } catch (Throwable $e) {}

$pageTitle = $existing ? 'Edit Topic' : 'Post a New Topic';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/partials_header.php';
?>
<div class="wrap section compose-wrap" style="border-top:none;">
  <a href="account.php" class="back-btn">← Back to My Account</a>
  <p class="eyebrow">Community</p>
  <h2 class="section-title"><?= $existing ? 'Edit Topic' : 'Post a New Topic' ?></h2>
  <p class="section-sub">
    <?= $autoPublish
          ? 'Your account publishes topics immediately.'
          : 'A Short Circuit leader or admin reviews your topic before it appears on the Community page.' ?>
    <?= $existing ? ' Saving sends it back through that process.' : '' ?>
  </p>

  <div class="compose-card">
    <?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
      <?php if ($existing): ?><input type="hidden" name="id" value="<?= (int)$existing['id'] ?>"><?php endif; ?>

      <label>Title
        <input type="text" class="compose-title" name="title" value="<?= e($title) ?>" maxlength="160" required autofocus placeholder="What do you want to discuss?">
      </label>
      <label>Category <span class="hint">(e.g. Standards, Fixtures, Site Question)</span>
        <input type="text" name="category" value="<?= e($category) ?>" maxlength="60" placeholder="General" list="topic-cats">
        <datalist id="topic-cats"><?php foreach ($cats as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
      </label>

      <div>
        <div class="hint" style="font-size:13px;margin-bottom:6px;font-weight:500;">Content</div>
        <?php scRenderMdEditor('body', $body, 'topic-' . ($existing ? (int)$existing['id'] : 'new') . '-u' . (int)$me['id'], TOPIC_BODY_MAX, 'Describe your question or idea. Add images, links, lists and tables from the toolbar…'); ?>
      </div>

      <div class="compose-actions">
        <button type="submit" class="auth-submit" style="width:auto;padding:12px 26px;"><?= $autoPublish ? 'Publish Topic' : 'Submit for Review' ?></button>
        <a href="account.php" class="btn-secondary" style="text-decoration:none;padding:11px 18px;">Cancel</a>
        <p class="compose-note">Be respectful and keep it relevant to lighting. Links open in a new tab.</p>
      </div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
