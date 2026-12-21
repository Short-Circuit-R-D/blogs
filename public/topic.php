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

$isMod = $ready && cqIsMod($meId);
$locked = !empty($topic['is_locked']);
$canVote = $ready && $approved && cqCan($meId, 'community.vote');
$canAnswer = $ready && $approved && cqCan($meId, 'community.answer') && (!$locked || $isMod);
$answerSort = in_array($_GET['sort'] ?? '', ['votes', 'newest', 'oldest'], true) ? $_GET['sort'] : 'votes';

$views = $approved ? recordContentView('topic', (int)$topic['id']) : (int)($topic['view_count'] ?? 0);
$thread = ($ready && $approved) ? cqThread((int)$topic['id'], $isMod, $answerSort) : [];
$mine = $ready ? cqMyVotes($meId, (int)$topic['id']) : ['topic' => 0, 'post' => []];
$liveAnswers = array_filter($thread, fn($a) => $a['status'] === 'visible');
$answerCount = count($liveAnswers);
$solved = !empty($topic['accepted_post_id']);

// A refused post keeps what the person typed
$draft = $_SESSION['cq_draft'] ?? null;
if ($draft && (int)($draft['topic'] ?? 0) === (int)$topic['id']) unset($_SESSION['cq_draft']); else $draft = null;

require_once __DIR__ . '/../includes/seo.php';
$pageTitle = $topic['title'];
$pageDescription = markdownPlainText((string)$topic['body'], 180);
$pageOgType = 'article';
$pageCanonical = topicPermalink($topic['slug']);
if (!$approved) $pageRobots = 'noindex, nofollow';

$ldAnswer = function (array $a) use ($topic): array {
    return [
        '@type' => 'Answer',
        'text' => markdownPlainText((string)$a['body'], 500),
        'dateCreated' => date('c', strtotime($a['created_at'])),
        'upvoteCount' => (int)$a['score'],
        'url' => cqPostUrl($topic, (int)$a['id']),
        'author' => ['@type' => 'Person', 'name' => $a['author_name']],
    ];
};
$question = [
    '@type' => 'Question',
    'name' => $topic['title'],
    'text' => $pageDescription,
    'answerCount' => $answerCount,
    'upvoteCount' => (int)$topic['score'],
    'dateCreated' => date('c', strtotime($topic['created_at'] ?? 'now')),
    'author' => ['@type' => 'Person', 'name' => $topic['author_name'] ?: 'Short Circuit community'],
];
$sug = [];
foreach (array_slice(array_values($liveAnswers), 0, 10) as $a) {
    if ((int)$a['is_accepted'] === 1) $question['acceptedAnswer'] = $ldAnswer($a); else $sug[] = $ldAnswer($a);
}
if ($sug) $question['suggestedAnswer'] = $sug;
$pageJsonLd = [
    seoBreadcrumbList([
        ['name' => 'Home', 'url' => publicSiteUrl()],
        ['name' => 'Community', 'url' => publicSiteUrl('topics')],
        ['name' => $topic['title'], 'url' => $pageCanonical],
    ]),
    ['@type' => 'QAPage', 'url' => $pageCanonical, 'inLanguage' => 'en', 'mainEntity' => $question],
];
$pageStyles = ['assets/css/community.css'];
include __DIR__ . '/partials_header.php';

/** One reply (flat list; indentation comes from depth). */
$renderReply = function (array $r) use ($topic, $meId, $isMod, $canVote, $canAnswer, $locked, $mine, $draft): void {
    $id = (int)$r['id'];
    $hidden = $r['status'] !== 'visible';
    $own = $meId !== null && (int)$r['user_id'] === $meId;
    $d = min((int)$r['depth'], CQ_SHOW_DEPTH);
    $canEdit = !$hidden && ($isMod || ($own && !$locked && cqCan($meId, 'community.answer')));
    $canRemove = !$hidden && ($isMod || ($own && !$locked));
    $openDraft = $draft && ($draft['kind'] ?? '') === 'reply' && (int)($draft['parent'] ?? 0) === $id;
    ?>
    <div class="qa-reply d<?= $d ?><?= $hidden ? ' is-hidden' : '' ?>" id="post-<?= $id ?>">
      <div class="qa-reply-main">
        <?= qaAvatar($r['author_name'], true) ?>
        <div>
          <div class="qa-reply-head">
            <strong><?= e($r['author_name']) ?></strong><?= qaTeamPill($r['author_role']) ?>
            <?php if ($r['reply_to'] !== '' && (int)$r['depth'] > 1): ?><span class="to"><?= qaIcon('reply') ?> <?= e($r['reply_to']) ?></span><?php endif; ?>
            <span><?= e(cqTimeAgo($r['created_at'])) ?><?= $r['edited_at'] ? ' · edited' : '' ?></span>
            <?php if ($hidden): ?><span class="qa-badge">Removed</span><?php endif; ?>
          </div>
          <?php if ($hidden && !$isMod): ?>
            <p class="qa-removed">This reply was removed.</p>
          <?php else: ?>
            <div class="qa-reply-body" data-qa-view="<?= $id ?>"><?= renderUserMarkdown((string)$r['body']) ?></div>
            <?php if ($canEdit): ?>
            <form class="qa-inline-form" method="post" action="community_action.php" data-qa-edit-form="<?= $id ?>" hidden>
              <?= qaHidden(['action' => 'edit', 'post_id' => $id]) ?>
              <textarea class="qa-textarea" name="body" maxlength="<?= CQ_REPLY_MAX ?>" required><?= e((string)$r['body']) ?></textarea>
              <div class="qa-form-row"><button class="qa-btn qa-btn-sm" type="submit">Save</button><button class="qa-btn qa-btn-sm qa-btn-quiet" type="button" data-qa-edit-cancel="<?= $id ?>">Cancel</button></div>
            </form>
            <?php endif; ?>
            <div class="qa-actions">
              <?php if (!$hidden): $my = (int)($mine['post'][$id] ?? 0); $dis = (!$canVote || $own || $locked) && !($meId === null); ?>
                <span data-qa-vote data-target="post" data-id="<?= $id ?>" data-topic="<?= (int)$topic['id'] ?>"<?= $meId === null ? ' data-guest="1"' : '' ?>>
                  <button type="button" class="qa-link qa-reply-score<?= $my === 1 ? ' on' : '' ?>" data-value="1" aria-pressed="<?= $my === 1 ? 'true' : 'false' ?>" title="<?= $own ? 'You cannot vote on your own reply' : 'Helpful' ?>"<?= $dis ? ' disabled' : '' ?>><?= qaIcon('up') ?><span data-qa-score><?= (int)$r['score'] ?></span></button>
                </span>
              <?php endif; ?>
              <?php if ($canAnswer && !$hidden): ?><button type="button" class="qa-link" data-qa-reply="<?= $id ?>"><?= qaIcon('reply') ?> Reply</button><?php endif; ?>
              <?php if ($canEdit): ?><button type="button" class="qa-link" data-qa-edit="<?= $id ?>"><?= qaIcon('edit') ?> Edit</button><?php endif; ?>
              <?php if ($canRemove): ?><?= qaActionForm('hide', ['post_id' => $id], 'Delete', 'trash', 'qa-link danger', 'Remove this reply?') ?><?php endif; ?>
              <?php if ($hidden && $isMod): ?><?= qaActionForm('restore', ['post_id' => $id], 'Restore', 'restore') ?><?php endif; ?>
              <button type="button" class="qa-link" data-qa-copy="post-<?= $id ?>"><?= qaIcon('link') ?> Link</button>
            </div>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($canAnswer && !$hidden): ?>
      <form class="qa-inline-form" method="post" action="community_action.php" id="reply-form-<?= $id ?>" data-qa-reply-form<?= $openDraft ? '' : ' hidden' ?>>
        <?= qaHidden(['action' => 'reply', 'topic_id' => (int)$topic['id'], 'parent_id' => $id]) ?>
        <textarea class="qa-textarea" name="body" maxlength="<?= CQ_REPLY_MAX ?>" placeholder="Reply to <?= e($r['author_name']) ?>…" required><?= $openDraft ? e((string)$draft['body']) : '' ?></textarea>
        <div class="qa-form-row"><button class="qa-btn qa-btn-sm" type="submit">Post reply</button><button class="qa-btn qa-btn-sm qa-btn-quiet" type="button" data-qa-reply-cancel="<?= $id ?>">Cancel</button><span class="qa-hint">Markdown works · <kbd>Ctrl</kbd>+<kbd>Enter</kbd> to post</span></div>
      </form>
      <?php endif; ?>
    </div>
    <?php
};
?>
<div class="wrap qa-wrap">
  <a href="topics.php" class="back-btn">← Back to Community</a>
  <?= qaFlash() ?>

  <?php if ($isMod && $approved): ?>
  <div class="qa-modbar"><span>Moderator tools</span>
    <?= $locked ? qaActionForm('unlock', ['topic_id' => (int)$topic['id']], 'Unlock question', 'unlock', 'qa-btn qa-btn-sm qa-btn-quiet') : qaActionForm('lock', ['topic_id' => (int)$topic['id']], 'Lock question', 'lock', 'qa-btn qa-btn-sm qa-btn-quiet', 'Lock this question? Members will not be able to answer, reply or vote.') ?>
  </div>
  <?php endif; ?>

  <div class="qa-shell">
  <div class="qa-main">
    <header class="qa-q-head">
      <div class="qa-q-badges">
        <a class="qa-cat" href="topics.php?category=<?= urlencode($topic['category']) ?>"><?= e($topic['category']) ?></a>
        <?php if ($solved): ?><span class="qa-badge solved"><?= qaIcon('check') ?> Solved</span><?php endif; ?>
        <?php if ($locked): ?><span class="qa-badge"><?= qaIcon('lock') ?> Locked</span><?php endif; ?>
        <?php if ($topic['status'] === 'pending'): ?><span class="qa-badge pending">Waiting for review</span><?php endif; ?>
        <?php if ($topic['status'] === 'rejected'): ?><span class="qa-badge rejected">Not accepted</span><?php endif; ?>
      </div>
      <h1><?= e($topic['title']) ?></h1>
      <div class="qa-q-meta">
        <span>Asked <strong><?= e(cqTimeAgo($topic['created_at'])) ?></strong></span>
        <?php if (!empty($topic['last_activity_at']) && $answerCount > 0): ?><span>Active <strong><?= e(cqTimeAgo($topic['last_activity_at'])) ?></strong></span><?php endif; ?>
        <span>Viewed <strong><?= number_format($views) ?></strong> time<?= $views === 1 ? '' : 's' ?></span>
      </div>
    </header>

    <?php if ($topic['status'] === 'pending'): ?>
      <div class="qa-banner pending"><?= qaIcon('clock') ?><span><strong>This question is waiting for review.</strong> It becomes public, and open for answers, once a moderator accepts it.</span></div>
    <?php elseif ($topic['status'] === 'rejected'): ?>
      <div class="qa-banner pending"><?= qaIcon('info') ?><span><strong>This question was not accepted.</strong> <?= !empty($topic['reject_reason']) ? e($topic['reject_reason']) . ' ' : '' ?>Edit it and send it again.</span></div>
    <?php endif; ?>
    <?php if ($locked && $approved): ?>
      <div class="qa-banner locked"><?= qaIcon('lock') ?><span><strong>Locked.</strong> This question is closed to new answers, replies and votes.</span></div>
    <?php endif; ?>

    <!-- The question -->
    <article class="qa-post qa-question" id="question">
      <div class="qa-rail">
        <?php if ($approved): ?><?= qaVoteRail('topic', (int)$topic['id'], (int)$topic['id'], (int)$topic['score'], (int)$mine['topic'], $meId !== null, $canVote, $isOwner, $locked) ?><?php endif; ?>
      </div>
      <div class="qa-body">
        <?= renderUserMarkdown((string)$topic['body']) ?>
        <div class="qa-foot">
          <div class="qa-actions">
            <?php if ($isOwner && publicCan('topics.update_own')): ?><a class="qa-link" href="topic_new.php?id=<?= (int)$topic['id'] ?>"><?= qaIcon('edit') ?> Edit question</a><?php endif; ?>
            <button type="button" class="qa-link" data-qa-copy="question"><?= qaIcon('link') ?> Share link</button>
          </div>
          <?= qaAuthorCard('asked', $topic['author_name'], $topic['author_role'], $topic['created_at']) ?>
        </div>
      </div>
    </article>

    <?php if ($approved): ?>
    <!-- Answers -->
    <div class="qa-answers-head" id="answers">
      <h2><?= $answerCount ?> Answer<?= $answerCount === 1 ? '' : 's' ?></h2>
      <?php if ($answerCount > 1): ?>
      <nav class="qa-sort" aria-label="Sort answers">
        <?php foreach (['votes' => 'Top voted', 'newest' => 'Newest', 'oldest' => 'Oldest'] as $k => $label): ?>
          <a class="<?= $answerSort === $k ? 'active' : '' ?>" href="<?= e(cqTopicUrl($topic['slug']) . ($k === 'votes' ? '' : '?sort=' . $k)) ?>#answers"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <?php endif; ?>
    </div>

    <?php if (!$thread): ?>
      <div class="qa-empty qa-no-answers">
        <h3>No answers yet</h3>
        <p>Know this one? Write the first answer below.</p>
      </div>
    <?php endif; ?>

    <?php foreach ($thread as $a):
        $aid = (int)$a['id'];
        $aHidden = $a['status'] !== 'visible';
        $aOwn = $meId !== null && (int)$a['user_id'] === $meId;
        $accepted = (int)$a['is_accepted'] === 1;
        $canAccept = !$aHidden && ($isOwner || $isMod);
        $aEdit = !$aHidden && ($isMod || ($aOwn && !$locked && cqCan($meId, 'community.answer')));
        $aRemove = !$aHidden && ($isMod || ($aOwn && !$locked));
        $stub = $aHidden && !$isMod;
    ?>
    <article class="qa-post qa-answer<?= $accepted ? ' accepted' : '' ?><?= $aHidden ? ($stub ? ' is-stub' : ' is-hidden') : '' ?>" id="post-<?= $aid ?>">
      <div class="qa-rail">
        <?php if (!$aHidden): ?>
          <?= qaVoteRail('post', $aid, (int)$topic['id'], (int)$a['score'], (int)($mine['post'][$aid] ?? 0), $meId !== null, $canVote, $aOwn, $locked) ?>
          <?php if ($canAccept): ?>
            <form method="post" action="community_action.php">
              <?= qaHidden(['action' => 'accept', 'post_id' => $aid]) ?>
              <button type="submit" class="qa-accept<?= $accepted ? ' on' : '' ?>" title="<?= $accepted ? 'Remove the accepted mark' : 'Mark as the answer that solved it' ?>" aria-label="<?= $accepted ? 'Unaccept this answer' : 'Accept this answer' ?>"><?= qaIcon('check') ?></button>
            </form>
          <?php elseif ($accepted): ?>
            <span class="qa-accept on" title="Accepted answer"><?= qaIcon('check') ?></span>
          <?php endif; ?>
        <?php endif; ?>
      </div>
      <div class="qa-body">
        <?php if ($stub): ?>
          <p class="qa-removed">This answer was removed.</p>
        <?php else: ?>
          <?php if ($accepted): ?><p class="qa-accepted-tag"><?= qaIcon('check') ?> Accepted answer</p><?php endif; ?>
          <?php if ($aHidden): ?><p class="qa-accepted-tag" style="color:var(--sc-text-muted);">Removed<?= $a['hidden_by'] ? ' by ' . e($a['hidden_by']) : '' ?> — only moderators see this</p><?php endif; ?>
          <div data-qa-view="<?= $aid ?>"><?= renderUserMarkdown((string)$a['body']) ?></div>
          <?php if ($aEdit): ?>
          <form class="qa-inline-form" method="post" action="community_action.php" data-qa-edit-form="<?= $aid ?>" hidden>
            <?= qaHidden(['action' => 'edit', 'post_id' => $aid]) ?>
            <textarea class="qa-textarea" name="body" rows="8" maxlength="<?= CQ_ANSWER_MAX ?>" required><?= e((string)$a['body']) ?></textarea>
            <div class="qa-form-row"><button class="qa-btn qa-btn-sm" type="submit">Save changes</button><button class="qa-btn qa-btn-sm qa-btn-quiet" type="button" data-qa-edit-cancel="<?= $aid ?>">Cancel</button><span class="qa-hint">Markdown works.</span></div>
          </form>
          <?php endif; ?>
          <div class="qa-foot">
            <div class="qa-actions">
              <?php if ($canAnswer && !$aHidden): ?><button type="button" class="qa-link" data-qa-reply="<?= $aid ?>"><?= qaIcon('reply') ?> Reply</button><?php endif; ?>
              <?php if ($aEdit): ?><button type="button" class="qa-link" data-qa-edit="<?= $aid ?>"><?= qaIcon('edit') ?> Edit</button><?php endif; ?>
              <?php if ($aRemove): ?><?= qaActionForm('hide', ['post_id' => $aid], 'Delete', 'trash', 'qa-link danger', 'Remove this answer?') ?><?php endif; ?>
              <?php if ($aHidden && $isMod): ?><?= qaActionForm('restore', ['post_id' => $aid], 'Restore', 'restore') ?><?php endif; ?>
              <button type="button" class="qa-link" data-qa-copy="post-<?= $aid ?>"><?= qaIcon('link') ?> Share link</button>
            </div>
            <?= qaAuthorCard('answered', $a['author_name'], $a['author_role'], $a['created_at'], $a['edited_at']) ?>
          </div>
        <?php endif; ?>

        <?php if ($a['replies'] || $canAnswer): ?>
        <div class="qa-replies">
          <?php if ($a['replies']): ?><p class="qa-replies-label"><?= count($a['replies']) ?> repl<?= count($a['replies']) === 1 ? 'y' : 'ies' ?></p><?php endif; ?>
          <?php foreach ($a['replies'] as $r) $renderReply($r); ?>
          <?php if ($canAnswer && !$aHidden):
              $openDraft = $draft && ($draft['kind'] ?? '') === 'reply' && (int)($draft['parent'] ?? 0) === $aid; ?>
          <form class="qa-inline-form" method="post" action="community_action.php" id="reply-form-<?= $aid ?>" data-qa-reply-form<?= $openDraft ? '' : ' hidden' ?>>
            <?= qaHidden(['action' => 'reply', 'topic_id' => (int)$topic['id'], 'parent_id' => $aid]) ?>
            <textarea class="qa-textarea" name="body" maxlength="<?= CQ_REPLY_MAX ?>" placeholder="Reply to <?= e($a['author_name']) ?>…" required><?= $openDraft ? e((string)$draft['body']) : '' ?></textarea>
            <div class="qa-form-row"><button class="qa-btn qa-btn-sm" type="submit">Post reply</button><button class="qa-btn qa-btn-sm qa-btn-quiet" type="button" data-qa-reply-cancel="<?= $aid ?>">Cancel</button><span class="qa-hint">Markdown works · <kbd>Ctrl</kbd>+<kbd>Enter</kbd> to post</span></div>
          </form>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>

    <!-- Write an answer -->
    <section class="qa-write" id="your-answer">
      <h2>Your answer</h2>
      <?php if ($canAnswer): ?>
        <?php require_once __DIR__ . '/partials_md_editor.php'; ?>
        <div class="qa-card">
          <p class="qa-write-tips">Answer the question that was asked. Give numbers, a standard, or a source when you can. Add images, tables and links from the toolbar.</p>
          <form method="post" action="community_action.php" novalidate>
            <?= qaHidden(['action' => 'answer', 'topic_id' => (int)$topic['id']]) ?>
            <?php scRenderMdEditor('body', ($draft && ($draft['kind'] ?? '') === 'answer') ? (string)$draft['body'] : '', 'answer-' . (int)$topic['id'] . '-u' . (int)$meId, CQ_ANSWER_MAX, 'Write your answer…'); ?>
            <div class="qa-form-row" style="margin-top:var(--space-md);">
              <button type="submit" class="qa-btn">Post your answer</button>
              <span class="qa-hint">Be respectful and keep it relevant to lighting.</span>
            </div>
          </form>
        </div>
      <?php elseif ($locked && !$isMod): ?>
        <div class="qa-banner locked"><?= qaIcon('lock') ?><span>This question is locked.</span></div>
      <?php elseif ($meId === null): ?>
        <div class="qa-cta">
          <p>Log in or create a free account to answer, reply and vote.</p>
          <a class="qa-btn" href="login.php">Log in</a>
          <a class="qa-btn qa-btn-ghost" href="subscribe?mode=signup">Create an account</a>
        </div>
      <?php else: ?>
        <div class="qa-banner"><?= qaIcon('info') ?><span>Your account cannot post answers right now. Contact a Short Circuit admin if you think this is wrong.</span></div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <aside class="qa-side" aria-label="About this question">
    <div class="qa-card tex-dark">
      <h3>This question</h3>
      <div class="qa-kpis">
        <div class="qa-kpi"><b><?= (int)$topic['score'] ?></b><span>Votes</span></div>
        <div class="qa-kpi"><b><?= $answerCount ?></b><span>Answers</span></div>
        <div class="qa-kpi"><b><?= number_format($views) ?></b><span>Views</span></div>
        <div class="qa-kpi"><b><?= $solved ? 'Yes' : 'No' ?></b><span>Solved</span></div>
      </div>
    </div>
    <div class="qa-card red-edge">
      <h3>Got a question too?</h3>
      <p class="qa-write-tips" style="margin-bottom:var(--space-sm);">Search first, then ask one clear question. Staff review it before it goes live.</p>
      <?php if (publicCan('topics.create')): ?><a class="qa-btn qa-btn-sm" href="topic_new.php"><?= qaIcon('plus') ?> Ask a question</a>
      <?php elseif ($meId === null): ?><a class="qa-btn qa-btn-sm" href="login.php">Log in to ask</a><?php endif; ?>
    </div>
  </aside>
  </div>
</div>
<script src="assets/js/community.js?v=<?= (int)@filemtime(__DIR__ . '/assets/js/community.js') ?>" defer></script>
<?php include __DIR__ . '/partials_footer.php'; ?>
