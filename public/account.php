<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_content.php';

requireUserLogin();
$user = currentUser();

$stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$user['id']]);
$row = $stmt->fetch();
if (!$row) redirect('logout.php');

$saved = false;
$error = null;
$phoneDial = '20';
$phoneNumber = '';
if (!empty($row['phone'])) {
    $parts = splitPhone($row['phone']);
    $phoneDial = $parts['dial'];
    $phoneNumber = $parts['number'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    userCsrfCheck();
    $subscribe = isset($_POST['subscribe']) ? 1 : 0;
    $phoneDial = preg_replace('/\D+/', '', (string)($_POST['phone_cc'] ?? '20')) ?: '20';
    $phoneNumber = ltrim(preg_replace('/\D+/', '', (string)($_POST['phone_number'] ?? '')), '0');
    $phone = formatPhoneE164($phoneDial, $phoneNumber);
    $country = phoneCountryByDial($phoneDial);

    if ($phoneNumber !== '' && $phone === false) {
        $error = $country
            ? 'Check the mobile number: ' . phoneLengthHint($country)
            : 'Choose a country code and enter a valid mobile number.';
        $row['profession'] = $_POST['profession'] ?? ($row['profession'] ?? '');
        $row['profession_other'] = $_POST['profession_other'] ?? ($row['profession_other'] ?? '');
        $row['company'] = $_POST['company'] ?? ($row['company'] ?? '');
    } else {
        $phone = $phone ?: null;
        if (($row['role'] ?? '') === 'employee') {
            $professionParsed = [
                'profession' => $row['profession'] ?? null,
                'profession_other' => $row['profession_other'] ?? null,
                'error' => null,
            ];
        } elseif (trim((string)($_POST['profession'] ?? '')) === '') {
            $professionParsed = [
                'profession' => $row['profession'] ?? null,
                'profession_other' => $row['profession_other'] ?? null,
                'error' => null,
            ];
        } else {
            $professionParsed = parseSubscribeProfession($_POST);
        }
        if ($professionParsed['error']) {
            $error = $professionParsed['error'];
        } else {
            $company = substr(trim($_POST['company'] ?? ''), 0, 160);
            $company = $company !== '' ? $company : null;
            $stmt = db()->prepare('UPDATE users SET is_subscribed = ?, phone = ?, profession = ?, profession_other = ?, company = ? WHERE id = ?');
            $stmt->execute([
                $subscribe, $phone,
                $professionParsed['profession'], $professionParsed['profession_other'],
                $company, $user['id'],
            ]);
            $row['is_subscribed'] = $subscribe;
            $row['phone'] = $phone;
            $row['profession'] = $professionParsed['profession'];
            $row['profession_other'] = $professionParsed['profession_other'];
            $row['company'] = $company;
            $saved = true;
        }
    }
}

$followedTopics = getUserSubscribedTopics((int)$user['id']);
$allTopics      = getArticleTopics();

require_once __DIR__ . '/../includes/article_workflow.php';

$accId = (int)$row['id'];
$topicsOn = communityTopicsEnabled();
$canPost = $topicsOn && userCan($accId, 'topics.create');
$canModerate = $topicsOn && userCan($accId, 'topics.moderate');
$autoPublish = userCan($accId, 'topics.publish');
$canEditTopics = userCan($accId, 'topics.update_own');

$myTopics = db()->prepare('SELECT * FROM discussion_topics WHERE user_id = ? ORDER BY created_at DESC LIMIT 20');
$myTopics->execute([$row['id']]);
$myTopics = $myTopics->fetchAll();

$canArticles = communityArticlesEnabled() && awReady() && userCan($accId, 'articles.create');
$autoPublishArticles = userCan($accId, 'articles.publish');
$canEditOwnArticles = userCan($accId, 'articles.update_own');
$editsGoLive = $autoPublishArticles || !settingBool('review.edits_need_review', true);
$mySubs = [];
if ($canArticles) {
    $q = db()->prepare(
        "SELECT r.id, r.article_id, r.is_initial, r.revision_no, r.title,
                CASE WHEN r.is_initial = 1 AND r.status = 'superseded' THEN 'approved' ELSE r.status END AS status,
                r.submitted_at AS created_at, a.slug AS article_slug, a.is_published AS article_live,
                (SELECT v.note FROM article_reviews v WHERE v.revision_id = r.id ORDER BY v.id DESC LIMIT 1) AS reject_reason
           FROM article_revisions r JOIN articles a ON a.id = r.article_id
          WHERE r.author_user_id = ? AND (r.is_initial = 1 OR r.status IN ('pending','changes_requested','rejected'))
          ORDER BY r.submitted_at DESC LIMIT 30"
    );
    $q->execute([$accId]);
    $mySubs = $q->fetchAll();
}

$statusBadge = [
    'pending'           => '<span class="badge-pending">Pending review</span>',
    'approved'          => '<span class="badge-ok">Approved</span>',
    'rejected'          => '<span class="badge-off">Rejected</span>',
    'changes_requested' => '<span class="badge-pending">Changes requested</span>',
];

$initialsSource = trim((string)($row['name'] ?: $row['email']));
$avatarInitial = function_exists('mb_substr') ? mb_substr($initialsSource, 0, 1) : substr($initialsSource, 0, 1);

$profLabel = '';
if (($row['role'] ?? '') !== 'employee') {
    $profLabel = (string)subscribeProfessionLabel($row['profession'] ?? null, $row['profession_other'] ?? null);
}

$pageTitle = 'My Account';
$pageRobots = 'noindex, nofollow';
include __DIR__ . '/partials_header.php';
?>
<div class="wrap section" style="border-top:none;">
  <?php if (userCan($accId, 'admin.access')): ?>
    <p><a class="btn" href="<?= e(appUrl('admin/dashboard.php')) ?>">Go to Dashboard</a></p>
  <?php endif; ?>
  <div class="profile-shell">

    <!-- Profile hero header -->
    <section class="profile-hero">
      <div class="profile-hero-main">
        <div class="profile-avatar" aria-hidden="true"><?= e($avatarInitial) ?></div>
        <div class="profile-identity">
          <span class="profile-role-pill"><?= e(roleLabel($row['role'])) ?></span>
          <h1><?= e($row['name']) ?></h1>
          <p class="profile-submeta">
            <?= e($row['email']) ?>
            <?= $profLabel !== '' ? ' · ' . e($profLabel) : '' ?>
            <?= !empty($row['company']) ? ' · ' . e($row['company']) : '' ?>
          </p>
        </div>
      </div>
      <div class="profile-hero-actions">
        <?php if ($canModerate): ?>
          <a href="moderate.php" class="profile-logout-btn">Moderation queue →</a>
        <?php endif; ?>
        <a href="logout.php" class="profile-logout-btn">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
          Log out
        </a>
      </div>
    </section>

    <?php if (($row['role'] ?? '') === 'employee'): ?>
      <div class="alert alert-success" style="margin:0;">Signed in with Short Circuit credentials. Staff features follow your Employee (SC) role.</div>
    <?php endif; ?>
    <?php if ($saved): ?><div class="alert alert-success" style="margin:0;">Your profile &amp; email preferences have been saved.</div><?php endif; ?>
    <?php if (!empty($error)): ?><div class="alert" style="margin:0;"><?= e($error) ?></div><?php endif; ?>
    <?php if (!empty($_GET['article_submitted'])): ?><div class="alert alert-success" style="margin:0;">Article submitted. You will get an email when it has been reviewed.</div><?php endif; ?>
    <?php if (!empty($_GET['edit_submitted'])): ?><div class="alert alert-success" style="margin:0;">Your changes were sent for review. The published article stays live until approved.</div><?php endif; ?>

    <!-- Quick summary stats -->
    <div class="profile-stats">
      <div class="profile-stat">
        <div class="profile-stat-num"><?= count($followedTopics) ?></div>
        <div class="profile-stat-label">Followed Topics</div>
      </div>
      <div class="profile-stat">
        <div class="profile-stat-num"><?= count($myTopics) ?></div>
        <div class="profile-stat-label">My Topics</div>
      </div>
      <div class="profile-stat">
        <div class="profile-stat-num"><?= count($mySubs) ?></div>
        <div class="profile-stat-label">My Articles</div>
      </div>
      <div class="profile-stat">
        <div class="profile-stat-num" style="color:<?= !empty($row['is_subscribed']) ? '#1e9e5a' : 'var(--sc-text-muted)' ?>;"><?= !empty($row['is_subscribed']) ? 'ON' : 'OFF' ?></div>
        <div class="profile-stat-label">Email Updates</div>
      </div>
    </div>

    <div class="profile-grid">
      <!-- Left column: Articles, Community Topics, Followed Topics -->
      <div class="profile-col">

        <?php if ($canArticles): ?>
        <section class="profile-card">
          <div class="profile-card-head">
            <h2 class="profile-card-title">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
              My Articles
            </h2>
            <a href="article_new.php" class="profile-cta-sm">+ Write Article</a>
          </div>
          <p class="profile-sub-note">
            <?= $autoPublishArticles ? 'Your articles publish immediately.' : 'Articles are reviewed by a Short Circuit admin before they are published.' ?>
          </p>

          <?php if ($mySubs): ?>
            <div class="profile-item-list">
              <?php foreach ($mySubs as $s): ?>
              <div class="profile-item">
                <div class="profile-item-body">
                  <?php if ($s['status'] === 'approved' && $s['article_slug']): ?>
                    <a class="profile-item-title" href="<?= e(articleUrl($s['article_slug'])) ?>"><?= e($s['title']) ?></a>
                  <?php else: ?>
                    <span class="profile-item-title"><?= e($s['title']) ?></span>
                  <?php endif; ?>
                  <div class="profile-item-meta">
                    <span><?= e(date('M j, Y', strtotime($s['created_at']))) ?></span>
                    <?php if (!(int)$s['is_initial']): ?><span class="pill">Edit</span><?php endif; ?>
                    <?php if ((int)$s['is_initial'] && in_array($s['status'], ['pending', 'changes_requested'], true)): ?>
                      <a href="article_new.php?id=<?= (int)$s['id'] ?>">Edit draft →</a>
                    <?php endif; ?>
                    <?php if (!(int)$s['is_initial'] && in_array($s['status'], ['pending', 'changes_requested'], true)): ?>
                      <a href="article_new.php?article=<?= (int)$s['article_id'] ?>">Edit revision →</a>
                    <?php endif; ?>
                    <?php if ((int)$s['is_initial'] && $s['status'] === 'approved' && (int)$s['article_live'] && $canEditOwnArticles): ?>
                      <a href="article_new.php?article=<?= (int)$s['article_id'] ?>">Edit<?= $editsGoLive ? '' : ' (reviewed)' ?> →</a>
                    <?php endif; ?>
                  </div>
                  <?php if (in_array($s['status'], ['changes_requested', 'rejected'], true) && $s['reject_reason']): ?>
                    <div class="profile-item-note"><strong>Reviewer note:</strong> <?= e($s['reject_reason']) ?></div>
                  <?php endif; ?>
                </div>
                <div><?= $statusBadge[$s['status']] ?? e($s['status']) ?></div>
              </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="profile-empty">You haven't written any articles yet. Click <strong>+ Write Article</strong> to start your first draft.</div>
          <?php endif; ?>
        </section>
        <?php endif; ?>

        <?php if ($topicsOn): ?>
        <section class="profile-card">
          <div class="profile-card-head">
            <h2 class="profile-card-title">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              Community Topics
            </h2>
            <?php if ($canPost): ?><a href="topic_new.php" class="profile-cta-sm">+ New Topic</a><?php endif; ?>
          </div>
          <p class="profile-sub-note">
            <?php if ($canPost): ?>
              <?= $autoPublish
                  ? 'Your topics publish immediately — no review needed.'
                  : 'New topics are reviewed before they go live on the Community page.' ?>
            <?php else: ?>
              Your role doesn't currently have posting enabled. Contact a Short Circuit admin if you think this is wrong.
            <?php endif; ?>
          </p>

          <?php if ($myTopics): ?>
            <div class="profile-item-list">
              <?php foreach ($myTopics as $t): ?>
              <div class="profile-item">
                <div class="profile-item-body">
                  <?php if ($t['status'] === 'approved'): ?>
                    <a class="profile-item-title" href="topic.php?slug=<?= e($t['slug']) ?>"><?= e($t['title']) ?></a>
                  <?php else: ?>
                    <span class="profile-item-title"><?= e($t['title']) ?></span>
                  <?php endif; ?>
                  <div class="profile-item-meta">
                    <span><?= e(date('M j, Y', strtotime($t['created_at']))) ?></span>
                    <?php if ($canEditTopics): ?><a href="topic_new.php?id=<?= (int)$t['id'] ?>">Edit →</a><?php endif; ?>
                  </div>
                  <?php if ($t['status'] === 'rejected' && $t['reject_reason']): ?>
                    <div class="profile-item-note"><strong>Note:</strong> <?= e($t['reject_reason']) ?></div>
                  <?php endif; ?>
                </div>
                <div><?= $statusBadge[$t['status']] ?? e($t['status']) ?></div>
              </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="profile-empty">No community topics submitted yet.</div>
          <?php endif; ?>
        </section>
        <?php endif; ?>

        <section class="profile-card">
          <div class="profile-card-head">
            <h2 class="profile-card-title">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
              Topics You Follow
            </h2>
            <span class="pill"><?= count($followedTopics) ?> active</span>
          </div>
          <p class="profile-sub-note">Click any topic to follow or unfollow it. You'll only receive emails for topics you follow (unless full newsletter updates are switched on).</p>
          <div class="topic-chip-row" style="margin-top:4px;">
            <?php foreach ($allTopics as $t): $isFollowed = in_array($t, $followedTopics, true); ?>
              <form method="post" action="topic_subscribe.php" class="topic-follow-form">
                <input type="hidden" name="topic" value="<?= e($t) ?>">
                <input type="hidden" name="return" value="account.php">
                <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">
                <button type="submit" class="topic-chip topic-chip-toggle<?= $isFollowed ? ' active' : '' ?>">
                  <?= $isFollowed ? '✓ ' : '+ ' ?><?= e($t) ?>
                </button>
              </form>
            <?php endforeach; ?>
          </div>
        </section>
      </div>

      <!-- Right column: Profile & Email Preferences -->
      <aside class="profile-col">
        <section class="profile-card">
          <div class="profile-card-head">
            <h2 class="profile-card-title">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
              Profile &amp; Preferences
            </h2>
          </div>

          <div class="auth-card">
            <form method="post" novalidate class="js-phone-form">
              <input type="hidden" name="csrf" value="<?= e(userCsrfToken()) ?>">

              <?php if (($row['role'] ?? '') === 'employee'): ?>
              <label>Role
                <input type="text" value="Employee (SC)" disabled>
              </label>
              <?php else: ?>
              <label>Profession / Role
                <select name="profession" id="professionSelect">
                  <option value="" disabled <?= empty($row['profession']) ? 'selected' : '' ?>>Select your role</option>
                  <?php foreach (subscribeProfessions() as $key => $label): ?>
                    <option value="<?= e($key) ?>" <?= ($row['profession'] ?? '') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
              <label class="js-profession-other"<?= ($row['profession'] ?? '') === 'other' ? '' : ' hidden' ?>>
                Specify role
                <input type="text" name="profession_other" value="<?= e((string)($row['profession_other'] ?? '')) ?>" maxlength="120" placeholder="Specify role">
              </label>
              <?php endif; ?>

              <label>Company <span class="hint">(optional)</span>
                <input type="text" name="company" value="<?= e((string)($row['company'] ?? '')) ?>" maxlength="160" placeholder="Your company name">
              </label>

              <?php include __DIR__ . '/partials_phone_field.php'; ?>

              <label class="profile-switch-row">
                <span class="switch-text">Email me when any new lighting guide is published</span>
                <span class="profile-switch">
                  <input type="checkbox" name="subscribe" <?= $row['is_subscribed'] ? 'checked' : '' ?>>
                  <span class="profile-switch-slider"></span>
                </span>
              </label>

              <button type="submit" class="auth-submit auth-submit-lg">Save Preferences</button>
            </form>
          </div>
        </section>
      </aside>
    </div>

  </div>
</div>
<?php include __DIR__ . '/partials_footer.php'; ?>
