<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_content.php';
require_once __DIR__ . '/../includes/community_qa.php';
require_once __DIR__ . '/partials_md_editor.php';
require_once __DIR__ . '/partials_qa.php';

requireCommunityTopics();                     // 404 while the Community switch is off
$me = requireUserCan('topics.create');
$meId = (int)$me['id'];
$autoPublish = userCan($meId, 'topics.publish');   // may publish without review

const TOPIC_BODY_MAX = 50000; // characters; column is TEXT (64 KB)

// ?id=NN edits one of your own questions (it goes back through review unless your account auto-publishes).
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
$type     = cqType($_POST['post_type'] ?? $existing['post_type'] ?? null);
$body     = $existing['body'] ?? '';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();
    $title    = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $body     = str_replace("\r\n", "\n", trim($_POST['body'] ?? ''));
    $cat      = $category !== '' ? $category : 'General';

    if ($title === '' || $body === '') {
        $error = 'Please add a title and some details.';
    } elseif (mb_strlen($title) < 10) {
        $error = 'Make the title a little more specific (at least 10 characters).';
    } elseif (mb_strlen($title) > 160) {
        $error = 'Title is too long (max 160 characters).';
    } elseif (mb_strlen($cat) > 60) {
        $error = 'Category is too long (max 60 characters).';
    } elseif (mb_strlen($body) > TOPIC_BODY_MAX) {
        $error = 'Your post is too long (max ' . number_format(TOPIC_BODY_MAX) . ' characters).';
    } else {
        $status = $autoPublish ? 'approved' : 'pending';
        $decidedBy = $autoPublish ? 'Auto-published' : null;
        $decidedAt = $autoPublish ? date('Y-m-d H:i:s') : null;
        $ready = cqReady();   // adds the Q&A columns the first time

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
            if ($ready) {
                db()->prepare('UPDATE discussion_topics SET last_activity_at = NOW() WHERE id = ?')->execute([(int)db()->lastInsertId()]);
            }
        }
        if ($ready) db()->prepare('UPDATE discussion_topics SET post_type = ? WHERE slug = ?')->execute([$type, $slug]);
        redirect($autoPublish ? cqTopicUrl($slug) : 'account.php?posted=1');
    }
}

$cats = [];
try { $cats = getDiscussionCategories(); } catch (Throwable $e) {}

$pageTitle = $existing ? 'Edit your post' : 'New post';
$pageRobots = 'noindex, nofollow';
$pageStyles = ['assets/css/community.css'];
include __DIR__ . '/partials_header.php';
?>
<div class="wrap qa-wrap">
  <a href="topics.php" class="back-btn">← Back to Community</a>
  <section class="qa-hero">
    <div>
      <p class="eyebrow">Community</p>
      <h1><?= $existing ? 'Edit your post' : 'New post' ?></h1>
      <p><?= $autoPublish
            ? 'Your account publishes posts immediately.'
            : 'A Short Circuit moderator reviews your post before it appears on the Community page.' ?>
         <?= $existing ? ' Saving sends it back through that process.' : '' ?></p>
    </div>
  </section>

  <div class="qa-shell">
    <div class="qa-main">
      <div class="qa-ask-card">
        <?php if ($error): ?><div class="alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" novalidate>
          <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
          <?php if ($existing): ?><input type="hidden" name="id" value="<?= (int)$existing['id'] ?>"><?php endif; ?>

          <div class="qa-field">
            <label for="qa-type">What are you posting?</label>
            <select id="qa-type" class="qa-input" name="post_type">
              <?php foreach (CQ_TYPES as $k => $label): ?><option value="<?= $k ?>"<?= $type === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="qa-field">
            <label for="qa-title">Title</label>
            <span class="qa-hint">Say in one line what the post is about.</span>
            <input id="qa-title" type="text" class="qa-input qa-input-lg" name="title" value="<?= e($title) ?>" maxlength="160" required autofocus
                   placeholder="e.g. What illuminance does EN 12464-1 require for a CNC workshop?">
          </div>

          <div class="qa-field">
            <label for="qa-cat">Category</label>
            <span class="qa-hint">Pick one or type your own (Standards, Fixtures, Controls, Site question…).</span>
            <input id="qa-cat" type="text" class="qa-input" name="category" value="<?= e($category) ?>" maxlength="60" placeholder="General" list="topic-cats" autocomplete="off">
            <datalist id="topic-cats"><?php foreach ($cats as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
            <?php if ($cats): ?>
            <div class="qa-chip-pick" data-qa-cat-pick>
              <?php foreach (array_slice($cats, 0, 8) as $c): ?><button type="button" data-cat="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>

          <div class="qa-field">
            <span class="lbl">Details</span>
            <span class="qa-hint">Explain the idea or information. Paste links, numbers or a photo if they help.</span>
            <?php scRenderMdEditor('body', $body, 'topic-' . ($existing ? (int)$existing['id'] : 'new') . '-u' . $meId, TOPIC_BODY_MAX, 'Write your post. Add images, links, lists and tables from the toolbar…'); ?>
          </div>

          <div class="qa-ask-actions">
            <button type="submit" class="qa-btn"><?= $autoPublish ? 'Publish post' : 'Submit for review' ?></button>
            <a href="<?= $existing ? e(cqTopicUrl($existing['slug'])) : 'topics.php' ?>" class="qa-btn qa-btn-quiet">Cancel</a>
            <span class="qa-hint">Be respectful and keep it relevant to lighting.</span>
          </div>
        </form>
      </div>
    </div>

    <aside class="qa-side" aria-label="Tips">
      <div class="qa-card red-edge">
        <h3>A good post</h3>
        <ol class="qa-steps">
          <li><span><strong>Search first.</strong> It may already be answered.</span></li>
          <li><span><strong>One idea</strong> per post, with a clear title.</span></li>
          <li><span><strong>Show your context:</strong> room size, standard, fixture, what you measured.</span></li>
          <li><span><strong>Come back</strong> and mark the answer that solved it.</span></li>
        </ol>
      </div>
    </aside>
  </div>
</div>
<script>
(function () {
  var wrap = document.querySelector('[data-qa-cat-pick]');
  var input = document.getElementById('qa-cat');
  if (!wrap || !input) return;
  function sync() { Array.prototype.forEach.call(wrap.querySelectorAll('button'), function (b) { b.classList.toggle('on', b.getAttribute('data-cat') === input.value.trim()); }); }
  wrap.addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return; input.value = b.getAttribute('data-cat'); sync(); });
  input.addEventListener('input', sync); sync();
})();
</script>
<?php include __DIR__ . '/partials_footer.php'; ?>
