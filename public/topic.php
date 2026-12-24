<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_content.php';
require_once __DIR__ . '/../includes/community_qa.php';
require_once __DIR__ . '/partials_qa.php';

requireCommunityTopics();   // 404 while the Community switch is off
$ready = cqReady();

$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug === '') redirect('topics.php');
$topic = cqTopicBySlug($slug);
if (!$topic) redirect('topics.php');
$topic += ['score' => 0, 'view_count' => 0, 'answer_count' => 0, 'accepted_post_id' => null, 'is_locked' => 0, 'last_activity_at' => null];   // before the upgrade has run

$meId = publicUserId();
$isOwner = $meId !== null && $meId === (int)$topic['user_id'];
$approved = $topic['status'] === 'approved';

// Only the author or someone who may moderate topics can view a question that isn't approved yet.
if (!$approved && !$isOwner && !publicCan('topics.moderate')) {
    http_response_code(404);
    die('Topic not found.');
}

$isSuper = $ready && cqIsSuper($meId);
$isMod = $ready && cqIsMod($meId);
$locked = !empty($topic['is_locked']);
$canAnswer = $ready && $approved && cqCan($meId, 'community.answer') && (!$locked || $isMod);
$answerSort = in_array($_GET['sort'] ?? '', ['oldest', 'newest', 'liked'], true) ? $_GET['sort'] : 'oldest';
$views = $approved ? recordContentView('topic', (int)$topic['id']) : (int)($topic['view_count'] ?? 0);
$thread = ($ready && $approved) ? cqThread((int)$topic['id'], $isSuper, $answerSort) : [];
$answerCount = 0;
foreach ($thread as $a) foreach (array_merge([$a], $a['replies']) as $x) if ($x['status'] === 'visible') $answerCount++;
$type = cqType($topic['post_type'] ?? null);

// A refused post keeps what the person typed
$draft = $_SESSION['cq_draft'] ?? null;
if ($draft && (int)($draft['topic'] ?? 0) === (int)$topic['id']) unset($_SESSION['cq_draft']); else $draft = null;

require_once __DIR__ . '/../includes/seo.php';
$pageTitle = $topic['title'];
$pageDescription = markdownPlainText((string)$topic['body'], 180);
$pageOgType = 'article';
$pageCanonical = topicPermalink($topic['slug']);
if (!$approved) $pageRobots = 'noindex, nofollow';

$pageJsonLd = [
    seoBreadcrumbList([
        ['name' => 'Home', 'url' => publicSiteUrl()],
        ['name' => 'Community', 'url' => publicSiteUrl('topics')],
        ['name' => $topic['title'], 'url' => $pageCanonical],
    ]),
    ['@type' => 'DiscussionForumPosting', 'url' => $pageCanonical, 'headline' => $topic['title'], 'text' => $pageDescription,
     'datePublished' => date('c', strtotime($topic['created_at'] ?? 'now')), 'commentCount' => $answerCount,
     'author' => ['@type' => 'Person', 'name' => $topic['author_name'] ?: 'Short Circuit community']],
];
$pageStyles = ['assets/css/community.css'];
include __DIR__ . '/partials_header.php';

require_once __DIR__ . '/partials_md_editor.php';

/** One reply at any depth (flat list; indentation comes from depth). */
$renderReply = function (array $r) use ($topic, $meId, $isSuper, $isMod, $canAnswer, $locked, $draft): void {
    $id = (int)$r['id'];
    $hidden = $r['status'] !== 'visible' || (int)($r['is_active'] ?? 1) !== 1;
    $own = $meId !== null && (int)$r['user_id'] === $meId;
    $d = min((int)$r['depth'], CQ_SHOW_DEPTH);
    $canEdit = !$hidden && ($isMod || ($own && !$locked && cqCan($meId, 'community.answer')));
    $canRemove = !$hidden && ($isSuper || $isMod || ($own && !$locked));
    $openDraft = $draft && ($draft['kind'] ?? '') === 'reply' && (int)($draft['parent'] ?? 0) === $id;
    ?>
    <div class="qa-reply d<?= $d ?><?= $hidden ? ' is-hidden' : '' ?>" id="post-<?= $id ?>">
      <div class="qa-reply-main">
        <?php if ($hidden && !$isSuper): ?>
          <div>
            <p class="qa-removed"><?= e(function_exists('t') ? t('comment.removed_stub', 'This comment was deleted.') : 'This comment was deleted.') ?></p>
          </div>
        <?php else: ?>
        <?= qaAvatar($r['author_name'], true) ?>
        <div>
          <div class="qa-reply-head">
            <strong><?= e($r['author_name']) ?></strong><?= qaTeamPill($r['author_role']) ?>
            <?php if ($r['reply_to'] !== '' && (int)$r['depth'] > 0): ?><span class="to"><?= qaIcon('reply') ?> <?= e($r['reply_to']) ?></span><?php endif; ?>
            <span><?= e(cqTimeAgo($r['created_at'])) ?><?= $r['edited_at'] ? ' · edited' : '' ?></span>
            <?php if ($hidden): ?><span class="qa-badge">Hidden (Super Admin only)<?= !empty($r['deleted_reason']) ? ' · ' . e($r['deleted_reason']) : '' ?></span><?php endif; ?>
          </div>
            <div class="qa-reply-body" data-qa-view="<?= $id ?>"><?= cqLinkify(renderUserMarkdown((string)$r['body'])) ?></div>
            <?php if ($canEdit): ?>
            <form class="qa-inline-form" method="post" action="community_action.php" data-qa-edit-form="<?= $id ?>" hidden>
              <?= qaHidden(['action' => 'edit', 'post_id' => $id]) ?>
              <?php scRenderMdEditor('body', (string)$r['body'], 'edit-post-' . $id, CQ_REPLY_MAX); ?>
              <div class="qa-form-row"><button class="qa-btn qa-btn-sm" type="submit">Save</button><button class="qa-btn qa-btn-sm qa-btn-quiet" type="button" data-qa-edit-cancel="<?= $id ?>">Cancel</button></div>
            </form>
            <?php endif; ?>
            <div class="qa-actions">
              <?php if (!$hidden) echo qaReactBar('post', $id, (int)$topic['id'], $meId); ?>
              <?php if ($canAnswer && !$hidden): ?><button type="button" class="qa-link" data-qa-reply="<?= $id ?>" data-qa-name="<?= e($r['author_name']) ?>"><?= qaIcon('reply') ?> Reply</button><?php endif; ?>
              <?php if ($canEdit): ?><button type="button" class="qa-link" data-qa-edit="<?= $id ?>"><?= qaIcon('edit') ?> Edit</button><?php endif; ?>
              <?php if ($canRemove): ?><?= qaActionForm('hide', ['post_id' => $id], 'Delete', 'trash', 'qa-link danger', 'Delete this comment? It will be hidden from everyone except Super Admin.') ?><?php endif; ?>
              <?php if ($hidden && $isSuper): ?><?= qaActionForm('restore', ['post_id' => $id], 'Restore', 'restore') ?><?php endif; ?>
              <?php if ($isSuper): ?><?= qaActionForm('hard_delete', ['post_id' => $id], 'Delete permanently', 'trash', 'qa-link danger', 'Permanently delete this comment and its replies? This cannot be undone.') ?><?php endif; ?>
              <button type="button" class="qa-link" data-qa-copy="post-<?= $id ?>"><?= qaIcon('link') ?> Link</button>
            </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <?php
};
?>
<div class="wrap qa-wrap">
  <a href="topics.php" class="back-btn">← Back to Community</a>
  <?= qaFlash() ?>

  <?php if ($isMod && $approved): ?>
  <div class="qa-modbar"><span>Moderator tools</span>
    <?= $locked ? qaActionForm('unlock', ['topic_id' => (int)$topic['id']], 'Unlock discussion', 'unlock', 'qa-btn qa-btn-sm qa-btn-quiet') : qaActionForm('lock', ['topic_id' => (int)$topic['id']], 'Lock discussion', 'lock', 'qa-btn qa-btn-sm qa-btn-quiet', 'Lock this discussion? Members will not be able to reply or react.') ?>
  </div>
  <?php endif; ?>

  <div class="qa-shell">
  <div class="qa-main">
    <header class="qa-q-head">
      <div class="qa-q-badges">
        <span class="qa-badge sc-type"><?= e(CQ_TYPES[$type]) ?></span>
        <a class="qa-cat" href="topics.php?category=<?= urlencode($topic['category']) ?>"><?= e($topic['category']) ?></a>
        <?php if ($locked): ?><span class="qa-badge"><?= qaIcon('lock') ?> Locked</span><?php endif; ?>
        <?php if ($topic['status'] === 'pending'): ?><span class="qa-badge pending">Waiting for review</span><?php endif; ?>
        <?php if ($topic['status'] === 'rejected'): ?><span class="qa-badge rejected">Not accepted</span><?php endif; ?>
      </div>
      <h1><?= e($topic['title']) ?></h1>
      <div class="qa-q-meta">
        <span>Posted <strong><?= e(cqTimeAgo($topic['created_at'])) ?></strong></span>
        <?php if (!empty($topic['last_activity_at']) && $answerCount > 0): ?><span>Last reply <strong><?= e(cqTimeAgo($topic['last_activity_at'])) ?></strong></span><?php endif; ?>
        <span>Viewed <strong><?= number_format($views) ?></strong> time<?= $views === 1 ? '' : 's' ?></span>
      </div>
    </header>

    <?php if ($topic['status'] === 'pending'): ?>
      <div class="qa-banner pending"><?= qaIcon('clock') ?><span><strong>This post is waiting for review.</strong> It becomes public, and open for replies, once a moderator accepts it.</span></div>
    <?php elseif ($topic['status'] === 'rejected'): ?>
      <div class="qa-banner pending"><?= qaIcon('info') ?><span><strong>This post was not accepted.</strong> <?= !empty($topic['reject_reason']) ? e($topic['reject_reason']) . ' ' : '' ?>Edit it and send it again.</span></div>
    <?php endif; ?>
    <?php if ($locked && $approved): ?>
      <div class="qa-banner locked"><?= qaIcon('lock') ?><span><strong>Locked.</strong> This discussion is closed to new replies and reactions.</span></div>
    <?php endif; ?>

    <!-- The question -->
    <article class="qa-post qa-question" id="question">
      <div class="qa-body">
        <?= cqLinkify(renderUserMarkdown((string)$topic['body'])) ?>
        <?php if ($approved) echo qaReactBar('topic', (int)$topic['id'], (int)$topic['id'], $meId); ?>
        <div class="qa-foot">
          <div class="qa-actions">
            <?php if ($isOwner && publicCan('topics.update_own')): ?><a class="qa-link" href="topic_new.php?id=<?= (int)$topic['id'] ?>"><?= qaIcon('edit') ?> Edit post</a><?php endif; ?>
            <button type="button" class="qa-link" data-qa-copy="question"><?= qaIcon('link') ?> Share link</button>
          </div>
          <?= qaAuthorCard('posted', $topic['author_name'], $topic['author_role'], $topic['created_at']) ?>
        </div>
      </div>
    </article>

    <?php if ($approved): ?>
    <div class="qa-answers-head" id="answers">
      <h2><?= $answerCount ?> repl<?= $answerCount === 1 ? 'y' : 'ies' ?></h2>
      <?php if (count($thread) > 1): ?>
      <nav class="qa-sort" aria-label="Sort replies">
        <?php foreach (['oldest' => 'Oldest', 'newest' => 'Newest', 'liked' => 'Most liked'] as $k => $label): ?>
          <a class="<?= $answerSort === $k ? 'active' : '' ?>" href="<?= e(cqTopicUrl($topic['slug']) . '?sort=' . $k) ?>#answers"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <?php endif; ?>
    </div>
    <?php foreach ($thread as $a): ?>
      <div class="qa-card sc-thread">
        <?php $renderReply(['reply_to' => ''] + $a); foreach ($a['replies'] as $r) $renderReply($r); ?>
      </div>
    <?php endforeach; ?>

    <!-- Write an answer -->
    <section class="qa-write" id="your-answer">
      <h2>Join the discussion</h2>
      <?php if ($canAnswer): ?>
        <?php require_once __DIR__ . '/partials_md_editor.php'; ?>
        <div class="qa-card">
          <form method="post" action="community_action.php" novalidate>
            <?php $replyTo = ($draft && ($draft['kind'] ?? '') === 'reply') ? (int)($draft['parent'] ?? 0) : 0; ?>
            <?= qaHidden(['action' => $replyTo ? 'reply' : 'answer', 'topic_id' => (int)$topic['id'], 'parent_id' => $replyTo]) ?>
            <p class="qa-replying" data-qa-replying<?= $replyTo ? '' : ' hidden' ?>><span>Replying to <strong data-qa-replying-name><?= $replyTo ? 'comment #' . $replyTo : '' ?></strong></span> <button type="button" class="qa-link" data-qa-reply-cancel>Cancel</button></p>
            <?php scRenderMdEditor('body', $draft ? (string)$draft['body'] : '', 'answer-' . (int)$topic['id'] . '-u' . (int)$meId, CQ_ANSWER_MAX, 'Share your view, an experience or a link…'); ?>
            <div class="qa-form-row" style="margin-top:var(--space-md);">
              <button type="submit" class="qa-btn">Post reply</button>
              <span class="qa-hint">Be respectful and keep it relevant to lighting.</span>
            </div>
          </form>
        </div>
      <?php elseif ($locked && !$isMod): ?>
        <div class="qa-banner locked"><?= qaIcon('lock') ?><span>This discussion is locked.</span></div>
      <?php elseif ($meId === null): ?>
        <div class="qa-cta">
          <p>Log in or create a free account to reply and react.</p>
          <a class="qa-btn" href="login.php">Log in</a>
          <a class="qa-btn qa-btn-ghost" href="subscribe?mode=signup">Create an account</a>
        </div>
      <?php else: ?>
        <div class="qa-banner"><?= qaIcon('info') ?><span>Your account cannot post replies right now. Contact a Short Circuit admin if you think this is wrong.</span></div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <aside class="qa-side" aria-label="Community">
    <div class="qa-card red-edge">
      <h3>Something to share?</h3>
      <p class="qa-write-tips">A suggestion, a small piece of information or a question worth discussing.</p>
      <?php if (publicCan('topics.create')): ?><a class="qa-btn qa-btn-sm" href="topic_new.php"><?= qaIcon('plus') ?> New post</a>
      <?php elseif ($meId === null): ?><a class="qa-btn qa-btn-sm" href="login.php">Log in to post</a><?php endif; ?>
    </div>
  </aside>
  </div>
</div>
<script src="assets/js/community.js?v=<?= (int)@filemtime(__DIR__ . '/assets/js/community.js') ?>" defer></script>
<?php include __DIR__ . '/partials_footer.php'; ?>
