<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_content.php';
require_once __DIR__ . '/../includes/article_workflow.php';
require_once __DIR__ . '/partials_md_editor.php';

requireCommunityArticles();                    // 404 while the article switch is off

// ?article=NN edits your own LIVE article (the change is a new version that is reviewed first);
// ?id=NN edits your own first version while it waits for review or changes were requested; no parameter = a new article.
$editArticleId = isset($_GET['article']) ? (int)$_GET['article'] : (isset($_POST['article_id']) ? (int)$_POST['article_id'] : 0);
$isLiveEdit = $editArticleId > 0;
$me = requireUserCan($isLiveEdit ? 'articles.update_own' : 'articles.create');
$meId = (int)$me['id'];
if (!awReady()) {
    http_response_code(503);
    die('Article submissions are not available yet. Please try again later.');
}
$autoPublish = userCan($meId, 'articles.publish');   // may publish without review
// A change to a live article goes live at once for people who may publish, or when the dashboard setting says edits need no review.
$editGoesLive = $autoPublish || !settingBool('review.edits_need_review', true);

const ARTICLE_MD_MAX = 200000;

$editId = $isLiveEdit ? 0 : (isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0));
$existing = null;
$liveArticle = null;
$openEdit = null;
$liveText = null;
if ($isLiveEdit) {
    $st = db()->prepare('SELECT id, slug, title, author_user_id, is_published FROM articles WHERE id = ?');
    $st->execute([$editArticleId]);
    $liveArticle = $st->fetch();
    if (!$liveArticle || (int)$liveArticle['is_published'] !== 1 || $liveArticle['author_user_id'] === null || (int)$liveArticle['author_user_id'] !== $meId) {
        http_response_code(404);
        die('Article not found.');
    }
    $openEdit = awOpenEdit($editArticleId, $meId);
    $liveText = $openEdit ?: awLiveContent($editArticleId);
    if (!$liveText) {
        http_response_code(404);
        die('This article was written in the staff editor and cannot be edited here. Please contact a Short Circuit admin.');
    }
} elseif ($editId) {
    $existing = awGet($editId);
    if (!$existing || (int)$existing['author_user_id'] !== $meId) { http_response_code(404); die('Article not found.'); }
    if (!userCanOwnOrAny($meId, 'articles.update', (int)$existing['author_user_id'])) {
        http_response_code(403);
        die('Your account does not currently have permission to edit articles.');
    }
    if (!(int)$existing['is_initial']) {
        redirect('article_new.php?article=' . (int)$existing['article_id']);   // an edit of a live article
    }
    if ((int)$existing['article_is_published'] === 1 || !in_array($existing['status'], ['pending', 'changes_requested'], true)) {
        redirect('account.php');
    }
}

$src     = $liveText ?: $existing;
$title   = $src['title'] ?? '';
$topic   = $src['tag_names'] ?? '';
$excerpt = $src['excerpt'] ?? '';
$md      = $src['markdown'] ?? '';
$reviewerNote = $openEdit ? awLatestNote((int)$openEdit['id']) : ($existing ? awLatestNote((int)$existing['id']) : null);
$categoryChoices = awActiveCategories();
$categoryId = $existing ? (awCategoryIds((int)$existing['article_id'])[0] ?? 0) : 0;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();
    $title   = trim($_POST['title'] ?? '');
    $topic   = trim($_POST['topic'] ?? '');
    $excerpt = trim(preg_replace('/\s+/', ' ', (string)($_POST['excerpt'] ?? '')));
    $md      = str_replace("\r\n", "\n", trim($_POST['content'] ?? ''));
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $validCategory = false;
    foreach ($categoryChoices as $cc) { if ((int)$cc['id'] === $categoryId) { $validCategory = true; break; } }

    if (!$isLiveEdit && !$categoryChoices) {
        $error = 'Article submissions are paused: no categories are set up yet. Please try again later.';
    } elseif (!$isLiveEdit && !$validCategory) {
        $error = 'Please choose a category for your article.';
    } elseif ($title === '' || $excerpt === '' || $md === '') {
        $error = 'Please add a title, a short summary and the article content.';
    } elseif (mb_strlen($title) > 160) {
        $error = 'Title is too long (max 160 characters).';
    } elseif (mb_strlen($excerpt) > 300) {
        $error = 'The summary is too long (max 300 characters).';
    } elseif (mb_strlen($topic) > 40) {
        $error = 'Topic is too long (max 40 characters).';
    } elseif (mb_strlen($md) > ARTICLE_MD_MAX) {
        $error = 'Your article is too long.';
    } elseif (mb_strlen($md) < 200) {
        $error = 'Your article is very short. Write at least a few paragraphs before submitting.';
    } else {
        $topicVal = $topic !== '' ? $topic : 'Community';
        if ($isLiveEdit) {
            // A new version of a live article. The live text stays as it is until this version is approved.
            $saved = awSubmitEdit($editArticleId, $meId, $title, $topicVal, $excerpt, $md);
            if (!$saved['ok']) {
                $error = $saved['error'];
            } elseif ($editGoesLive) {
                $res = awApprove((int)$saved['revision_id'], 0);
                if ($res['ok']) redirect(articleUrl((string)$liveArticle['slug']));
                redirect('account.php?edit_submitted=1');    // saved, but could not go live: it waits for review
            } else {
                redirect('account.php?edit_submitted=1');
            }
        } else {
            $saved = $existing
                ? awResubmit((int)$existing['id'], $meId, $title, $topicVal, $excerpt, $md, $categoryId)
                : awSubmitNew($meId, $title, $topicVal, $excerpt, $md, $categoryId);
            if (!$saved['ok']) {
                $error = $saved['error'];
            } elseif ($autoPublish) {
                // articles.publish: the first version goes live at once (no reviewer, so no review row is written).
                $res = awApprove((int)$saved['revision_id'], 0);
                if ($res['ok']) {
                    $s = db()->prepare('SELECT slug FROM articles WHERE id = ?');
                    $s->execute([(int)$saved['article_id']]);
                    redirect(articleUrl((string)$s->fetchColumn()));
                }
                // Saved, but publishing failed: it simply waits in the review queue.
                redirect('account.php?article_submitted=1');
            } else {
                redirect('account.php?article_submitted=1');
            }
        }
    }
}

$topics = [];
try { $topics = getArticleTopics(); } catch (Throwable $e) {}

$isEditing = $isLiveEdit || $existing;
$pageTitle = $isEditing ? 'Edit Article' : 'Write an Article';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/partials_header.php';
?>
<div class="wrap section compose-wrap" style="border-top:none;">
  <a href="account.php" class="back-btn">← Back to My Account</a>

  <div class="compose-head">
    <div>
      <p class="eyebrow"><?= $isLiveEdit ? 'Edit Published Article' : ($existing ? 'Revise Submission' : 'New Article') ?></p>
      <h1 class="section-title" style="margin-bottom:6px;"><?= $isEditing ? 'Edit Article' : 'Write an Article' ?></h1>
      <p class="section-sub" style="margin-bottom:0;">
        <?php if ($isLiveEdit): ?>
          <?= $editGoesLive
                ? 'This article is live. Your changes will be published immediately.'
                : 'This article is live. Your changes are sent to a reviewer; the published version stays online until approved.' ?>
        <?php else: ?>
          <?= $autoPublish
                ? 'Your account can publish articles immediately without waiting for review.'
                : 'A Short Circuit editor reviews your article before publishing. Your name is credited as the author.' ?>
        <?php endif; ?>
      </p>
    </div>
    <div class="compose-head-badges">
      <?php if (($isLiveEdit && $editGoesLive) || (!$isLiveEdit && $autoPublish)): ?>
        <span class="compose-badge compose-badge-live">Publishes immediately</span>
      <?php else: ?>
        <span class="compose-badge compose-badge-review">Reviewed before publish</span>
      <?php endif; ?>
    </div>
  </div>

  <?php if (($openEdit ?: $existing) && ($openEdit ?: $existing)['status'] === 'changes_requested' && $reviewerNote): ?>
    <div class="alert"><strong>Changes requested by reviewer:</strong> <?= e($reviewerNote) ?></div>
  <?php endif; ?>

  <div class="compose-card">
    <?php if ($error): ?><div class="alert" style="margin:0 0 18px;"><?= e($error) ?></div><?php endif; ?>
    <form method="post" novalidate id="articleComposeForm">
      <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
      <?php if ($isLiveEdit): ?><input type="hidden" name="article_id" value="<?= (int)$editArticleId ?>"><?php elseif ($existing): ?><input type="hidden" name="id" value="<?= (int)$existing['id'] ?>"><?php endif; ?>

      <?php include __DIR__ . '/partials_article_import.php'; ?>

      <label>
        <span class="compose-label-row">
          <span>Title <span class="hint">(required)</span></span>
          <span class="compose-counter" id="titleCharCount">0 / 160</span>
        </span>
        <input type="text" class="compose-title" name="title" value="<?= e($title) ?>" maxlength="160" data-char-counter="titleCharCount" required autofocus placeholder="A clear, specific headline">
      </label>

      <div class="compose-row">
        <?php if (!$isLiveEdit): ?>
        <label>
          <span>Category <span class="hint">(required)</span></span>
          <select name="category_id" required>
            <option value="" <?= $categoryId ? '' : 'selected' ?> disabled>Choose a category…</option>
            <?php foreach ($categoryChoices as $cc): ?>
              <option value="<?= (int)$cc['id'] ?>" <?= (int)$cc['id'] === (int)$categoryId ? 'selected' : '' ?>><?= e($cc['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <?php else: ?>
        <div>
          <span style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;">Category</span>
          <div class="compose-readonly-cat">Managed by editors for published articles</div>
        </div>
        <?php endif; ?>

        <label>
          <span class="compose-label-row">
            <span>Topic <span class="hint">(pick one or type your own)</span></span>
            <span class="compose-counter" id="topicCharCount">0 / 40</span>
          </span>
          <input type="text" name="topic" value="<?= e($topic) ?>" maxlength="40" data-char-counter="topicCharCount" placeholder="Community" list="article-topics">
          <datalist id="article-topics"><?php foreach ($topics as $t): ?><option value="<?= e($t) ?>"><?php endforeach; ?></datalist>
        </label>
      </div>

      <label>
        <span class="compose-label-row">
          <span>Summary <span class="hint">(1–2 sentences shown on article cards &amp; search results)</span></span>
          <span class="compose-counter" id="excerptCharCount">0 / 300</span>
        </span>
        <textarea name="excerpt" rows="2" maxlength="300" data-char-counter="excerptCharCount" required placeholder="Briefly explain what readers will learn from this article…"><?= e($excerpt) ?></textarea>
      </label>

      <div>
        <div class="compose-label-row" style="margin-bottom:6px;">
          <span style="font-size:13px;font-weight:600;">Article body <span class="hint" style="font-weight:400;">(Markdown with live preview)</span></span>
          <span class="compose-counter" id="bodyMinStatus">Min 200 characters</span>
        </div>
        <?php scRenderMdEditor('content', $md, 'article-' . ($isLiveEdit ? 'edit' . (int)$editArticleId : ($existing ? (int)$existing['id'] : 'new')) . '-u' . (int)$me['id'], ARTICLE_MD_MAX, 'Start writing. Use headings to structure it, add images and tables from the toolbar, and finish with a References list…'); ?>
      </div>

      <div class="compose-actions">
        <p class="compose-note" id="composeDraftNote">Draft is automatically saved on this device while you write.</p>
        <div class="compose-actions-btns">
          <a href="account.php" class="btn-secondary" style="text-decoration:none;padding:10px 18px;">Cancel</a>
          <button type="submit" class="auth-submit" style="width:auto;padding:11px 26px;"><?= $isLiveEdit ? ($editGoesLive ? 'Publish Changes →' : 'Submit Changes for Review →') : ($autoPublish ? 'Publish Article →' : 'Submit for Review →') ?></button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var bodyTa = document.querySelector('#articleComposeForm textarea[name="content"]');
  var statusEl = document.getElementById('bodyMinStatus');
  if (!bodyTa || !statusEl) return;
  function syncBodyLen() {
    var len = bodyTa.value.trim().length;
    if (len >= 200) {
      statusEl.textContent = len.toLocaleString() + ' chars · Ready';
      statusEl.className = 'compose-counter is-ok';
    } else {
      statusEl.textContent = len + ' / 200 min chars';
      statusEl.className = 'compose-counter is-warn';
    }
  }
  bodyTa.addEventListener('input', syncBodyLen);
  syncBodyLen();
});
</script>
<?php include __DIR__ . '/partials_footer.php'; ?>
