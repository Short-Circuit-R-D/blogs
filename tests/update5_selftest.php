<?php
/**
 * Self test for updates 5, 5b, 6 and 7 (community permissions, article revision workflow, editing live articles, /art editor permissions, switches, sitemap, pages).
 *
 *   php tests/update5_selftest.php                 (from the project folder)
 *   php tests/update5_selftest.php --base=http://localhost/blogs-developing
 *
 * Writes tests/test-result.txt. Send that file back.
 *
 * It uses the TEST database it is pointed at: it creates a few "ZZ SelfTest" articles and one temporary permission
 * override, then removes them again, and it switches the two community settings off and on and puts them back.
 * Do NOT run it against the live site. No emails are sent. No passwords or secrets are printed.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }

$ROOT = dirname(__DIR__);
$LINES = [];
$PASS = $FAIL = $WARN = 0;
$created = ['articles' => [], 'files' => [], 'override' => null];
$origSettings = [];
$pdo = null;

function out(string $s = ''): void { global $LINES; $LINES[] = $s; }
function t(string $name, bool $ok, string $detail = ''): bool
{
    global $PASS, $FAIL;
    if ($ok) { $PASS++; out('[PASS] ' . $name . ($detail !== '' ? '  (' . $detail . ')' : '')); }
    else     { $FAIL++; out('[FAIL] ' . $name . ($detail !== '' ? '  -> ' . $detail : '')); }
    return $ok;
}
function warn(string $name, string $detail = ''): void { global $WARN; $WARN++; out('[WARN] ' . $name . ($detail !== '' ? '  -> ' . $detail : '')); }
function info(string $s): void { out('[INFO] ' . $s); }
function section(string $s): void { out(''); out('=== ' . $s . ' ==='); }

function cleanup(): void
{
    global $created, $pdo, $origSettings;
    try {
        if ($pdo) {
            if (!empty($created['override'])) {
                [$u, $p] = $created['override'];
                $pdo->prepare('DELETE FROM user_overrides WHERE user_id = ? AND permission_id = ?')->execute([$u, $p]);
                $created['override'] = null;
                if (function_exists('permResetCache')) permResetCache();
            }
            foreach ($created['articles'] as $id) {
                $pdo->prepare('UPDATE articles SET live_revision_id = NULL WHERE id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM article_reviews WHERE article_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM article_revisions WHERE article_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM article_categories WHERE article_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM articles WHERE id = ?')->execute([$id]);
            }
            $created['articles'] = [];
        }
        foreach ($created['files'] as $f) { if (is_file($f)) @unlink($f); }
        $created['files'] = [];
        if (function_exists('settingSet')) {
            foreach ($origSettings as $k => $v) { settingSet($k, $v, null); }
            $origSettings = [];
        }
    } catch (Throwable $e) {
        out('[WARN] cleanup problem: ' . $e->getMessage());
    }
}

function finish(): void
{
    global $LINES, $PASS, $FAIL, $WARN, $ROOT;
    static $done = false;
    if ($done) return;
    $done = true;
    cleanup();
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $LINES[] = '';
        $LINES[] = '[FATAL] PHP stopped: ' . $err['message'] . ' in ' . basename((string)$err['file']) . ':' . $err['line'];
        $FAIL++;
    }
    $LINES[] = '';
    $LINES[] = str_repeat('=', 60);
    $LINES[] = "RESULT: $PASS passed, $FAIL failed, $WARN warnings";
    $LINES[] = $FAIL === 0 ? 'ALL CHECKS PASSED' : 'THERE ARE FAILURES: send this file back';
    $text = implode("\n", $LINES) . "\n";
    @file_put_contents($ROOT . '/tests/test-result.txt', $text);
    echo $text;
    echo "\nSaved to: " . $ROOT . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . "test-result.txt\n";
}
register_shutdown_function('finish');

set_error_handler(function ($no, $str, $file, $line) {
    if (!(error_reporting() & $no)) return false;
    out('[PHP-NOTICE] ' . $str . ' (' . basename($file) . ':' . $line . ')');
    return true;
});

function run(string $title, callable $fn): void
{
    section($title);
    try { $fn(); }
    catch (Throwable $e) { t($title . ': ran without crashing', false, get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'); }
}

function http(string $url): array
{
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 10, 'ignore_errors' => true,
        'follow_location' => 0, 'max_redirects' => 0, 'header' => "User-Agent: sc-selftest\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    $h = $http_response_header ?? [];
    if ($body === false && !$h) return ['code' => 0, 'location' => '', 'body' => ''];
    $code = 0;
    if (!empty($h[0]) && preg_match('#\s(\d{3})\s#', $h[0], $m)) $code = (int)$m[1];
    $loc = '';
    foreach ($h as $line) { if (stripos($line, 'Location:') === 0) $loc = trim(substr($line, 9)); }
    return ['code' => $code, 'location' => $loc, 'body' => (string)$body];
}

$BASE = 'http://localhost/blogs-developing';
foreach ($argv ?? [] as $a) { if (strpos($a, '--base=') === 0) $BASE = rtrim(substr($a, 7), '/'); }

out('Short Circuit articles platform: self test for updates 5, 5b, 6 and 7');
out('Date: ' . date('Y-m-d H:i:s') . '   PHP ' . PHP_VERSION . '   OS ' . PHP_OS_FAMILY);

/* ---------------------------------------------------------------- 1 */
run('1. Environment and files', function () use ($ROOT) {
    t('PHP 7.4 or newer', version_compare(PHP_VERSION, '7.4.0', '>='), PHP_VERSION);
    foreach (['pdo_mysql', 'mbstring', 'json'] as $ext) t("PHP extension $ext", extension_loaded($ext));
    $need = ['includes/permissions.php', 'includes/auth_user.php', 'includes/article_workflow.php', 'includes/community_content.php',
        'includes/sitemap_build.php', 'includes/settings.php', 'public/topics.php', 'public/topic.php', 'public/topic_new.php',
        'public/moderate.php', 'public/article_new.php', 'public/account.php', 'public/upload_image.php', 'public/partials_header.php',
        'admin/article_submissions.php', 'db/migration_029_community_permissions.sql'];
    foreach ($need as $f) t("file exists: $f", is_file($ROOT . '/' . $f));
    if (is_file($ROOT . '/public/assets/css/site-fixes.css')) t('update 6 stylesheet present', true);
    else warn('public/assets/css/site-fixes.css missing', 'update 6 (UI fixes) not uploaded yet');
    t('art/articles folder is writable', is_dir($ROOT . '/art/articles') ? is_writable($ROOT . '/art/articles') : @mkdir($ROOT . '/art/articles', 0775, true));
});

/* ---------------------------------------------------------------- 2 */
run('2. Code checks (reading the files)', function () use ($ROOT) {
    $must = [
        'public/topics.php' => ['requireCommunityTopics'],
        'public/topic.php' => ['requireCommunityTopics', "publicCan('topics.moderate')"],
        'public/topic_new.php' => ['requireCommunityTopics', "requireUserCan('topics.create')", "'topics.publish'"],
        'public/moderate.php' => ['requireCommunityTopics', "requireUserCan('topics.moderate')"],
        'public/article_new.php' => ['requireCommunityArticles', "'articles.create'", 'awSubmitNew', 'awSubmitEdit', 'category_id'],
        'public/account.php' => ["'topics.create'", "'articles.create'"],
        'public/upload_image.php' => ['communityTopicsEnabled', 'communityArticlesEnabled'],
        'public/partials_header.php' => ['communityTopicsEnabled'],
        'admin/article_submissions.php' => ['awApprove', 'awDecide', 'article_revisions'],
        'includes/permissions.php' => ['function publicUserId'],
        'includes/article_workflow.php' => ['Choose a category before publishing', 'function awSubmitEdit', 'function awLiveContent'],
        'art/includes/cms.php' => ['function sc_can_edit_article', 'function sc_require_editor_access'],
        'art/api/save.php' => ['sc_require_editor_access', 'sc_can_edit_article'],
        'art/api/delete.php' => ['sc_require_editor_access', 'delete_any'],
        'art/api/load.php' => ['sc_can_read_file'],
    ];
    foreach ($must as $f => $needles) {
        $s = (string)@file_get_contents($ROOT . '/' . $f);
        foreach ($needles as $n) t("$f contains $n", strpos($s, $n) !== false);
    }
    $forbidden = ['requirePermission(', 'roleCan(', 'userAutoPublishes(', 'userCanSubmitArticles(', 'userArticlesAutoPublish(', 'publishArticleSubmission(', 'FROM article_submissions'];
    $files = array_merge(glob($ROOT . '/public/*.php') ?: [], [$ROOT . '/admin/article_submissions.php']);
    $bad = [];
    foreach ($files as $f) {
        $s = (string)file_get_contents($f);
        foreach ($forbidden as $n) if (strpos($s, $n) !== false) $bad[] = basename($f) . ' uses ' . $n;
    }
    t('no public page or review screen still uses the legacy permission code', !$bad, implode('; ', $bad));
    $open = [];
    foreach (glob($ROOT . '/art/api/*.php') ?: [] as $f) {
        if (strpos((string)file_get_contents($f), 'sc_require_admin();') !== false) $open[] = basename($f);
    }
    t('every /art endpoint checks permissions (none uses the bare admin-session check)', !$open, implode(', ', $open));
});

/* ---------------------------------------------------------------- load app */
$loaded = false;
try {
    require_once $ROOT . '/includes/functions.php';
    require_once $ROOT . '/includes/auth_user.php';
    require_once $ROOT . '/includes/community_content.php';
    require_once $ROOT . '/includes/article_workflow.php';
    require_once $ROOT . '/includes/sitemap_build.php';
    $pdo = db();
    $loaded = true;
} catch (Throwable $e) {
    section('Loading the application');
    t('application loads and connects to the database', false, $e->getMessage());
}

if ($loaded) {

/* ---------------------------------------------------------------- 3 */
run('3. Database', function () use ($pdo) {
    info('database: ' . (string)$pdo->query('SELECT DATABASE()')->fetchColumn());
    foreach (['articles', 'article_revisions', 'article_reviews', 'article_categories', 'categories', 'users', 'roles', 'permissions',
              'role_grants', 'user_roles', 'user_overrides', 'site_settings'] as $tb) {
        t("table $tb exists", ccTableExists($tb));
    }
    foreach ([['articles', 'status'], ['articles', 'live_revision_id'], ['articles', 'published_at'], ['articles', 'markdown_path'], ['users', 'legacy_admin_id']] as [$tb, $col]) {
        t("column $tb.$col exists", ccColumnExists($tb, $col));
    }
    t('awReady() says the review pipeline is ready', awReady());
    $slugs = ['topics.create', 'topics.update_own', 'topics.moderate', 'topics.publish', 'articles.create', 'articles.update_own', 'articles.publish', 'articles.review'];
    $have = $pdo->query('SELECT slug FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
    foreach ($slugs as $s) t("permission $s exists", in_array($s, $have, true));
    $noRole = (int)$pdo->query('SELECT COUNT(*) FROM users u WHERE u.legacy_admin_id IS NULL AND NOT EXISTS (SELECT 1 FROM user_roles ur WHERE ur.user_id = u.id)')->fetchColumn();
    if ($noRole === 0) t('every site account has a role', true); else warn("$noRole site account(s) have no role", 'run db/migration_029_community_permissions.sql');
    $cats = (int)$pdo->query('SELECT COUNT(*) FROM categories WHERE is_active = 1')->fetchColumn();
    t('at least one active category exists (needed to submit articles)', $cats > 0, "$cats active");
    $noCat = (int)$pdo->query('SELECT COUNT(*) FROM articles a WHERE a.is_published = 1 AND NOT EXISTS (SELECT 1 FROM article_categories c WHERE c.article_id = a.id)')->fetchColumn();
    if ($noCat === 0) t('every published article has a category', true); else warn("$noCat published article(s) have no category", 'Admin > article_taxonomy > filter "needs categories"');
});

/* ---------------------------------------------------------------- 4 */
run('4. Who can do what (permission engine)', function () use ($pdo) {
    $slugs = ['topics.create', 'topics.update_own', 'topics.moderate', 'topics.publish', 'articles.create', 'articles.update_own', 'articles.publish', 'articles.review'];
    $expect = [
        'author'            => [1,1,0,0,1,1,0,0],
        'client'            => [1,0,0,0,0,0,0,0],
        'employee'          => [1,0,0,0,1,1,0,0],
        'leader'            => [1,0,0,0,1,1,0,0],
        'editor'            => [1,1,0,0,1,1,1,1],
        'reviewer'          => [0,0,0,0,0,0,0,1],
        'high_board_member' => [1,0,1,1,1,1,1,0],
        'admin'             => [1,1,1,1,1,1,1,1],
        'super_admin'       => [1,1,1,1,1,1,1,1],
    ];
    $users = $pdo->query('SELECT u.id, u.name, GROUP_CONCAT(r.slug) AS roles FROM users u LEFT JOIN user_roles ur ON ur.user_id = u.id LEFT JOIN roles r ON r.id = ur.role_id WHERE u.is_active = 1 GROUP BY u.id ORDER BY u.id LIMIT 40')->fetchAll();
    out('columns: ' . implode(' ', array_map(function ($s) { return str_replace(['topics.', 'articles.'], ['t.', 'a.'], $s); }, $slugs)) . '   (1 = allowed)');
    foreach ($users as $u) {
        $row = [];
        foreach ($slugs as $s) $row[] = userCan((int)$u['id'], $s) ? 1 : 0;
        $roles = (string)($u['roles'] ?? '');
        out(sprintf('  #%-3d %-18s %-22s %s', $u['id'], mb_substr((string)$u['name'], 0, 18), $roles !== '' ? $roles : '(no role)', implode(' ', $row)));
        if ($roles !== '' && strpos($roles, ',') === false && isset($expect[$roles])) {
            if ($row === $expect[$roles]) t("{$u['name']} ($roles) matches the test sheet", true);
            else warn("{$u['name']} ($roles) differs from the test sheet", 'expected ' . implode(' ', $expect[$roles]) . ', roles were edited in Admin > Roles?');
        }
    }
    $any = $users ? (int)$users[0]['id'] : 0;
    if ($any) t('an unknown permission slug is denied', userCan($any, 'no.such.permission') === false);

    $authorId = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.slug = 'author' AND u.is_active = 1 ORDER BY u.id LIMIT 1")->fetchColumn();
    $permId = (int)$pdo->query("SELECT id FROM permissions WHERE slug = 'articles.create'")->fetchColumn();
    if ($authorId && $permId && userCan($authorId, 'articles.create')) {
        global $created;
        $pdo->prepare("INSERT INTO user_overrides (user_id, permission_id, effect, reason) VALUES (?,?,'deny','selftest')")->execute([$authorId, $permId]);
        $created['override'] = [$authorId, $permId];
        permResetCache();
        t('a per-person DENY beats the role', userCan($authorId, 'articles.create') === false);
        $pdo->prepare('DELETE FROM user_overrides WHERE user_id = ? AND permission_id = ?')->execute([$authorId, $permId]);
        $created['override'] = null;
        permResetCache();
        t('after removing the deny the permission is back', userCan($authorId, 'articles.create') === true);
    } else {
        warn('override test skipped', 'no active Author with articles.create found');
    }
});

/* ---------------------------------------------------------------- 5 */
run('5. Which person is acting (B4a)', function () {
    $old = $_SESSION ?? [];
    $_SESSION = [];
    t('nobody signed in: no user id', currentUserId() === null && publicUserId() === null);
    $_SESSION = ['user' => ['id' => 5]];
    t('public sign-in only: resolves the public user', currentUserId() === 5 && publicUserId() === 5);
    $_SESSION = ['admin' => ['user_id' => 3]];
    t('dashboard session only: resolves the staff user, no public user', currentUserId() === 3 && publicUserId() === null);
    $_SESSION = ['admin' => ['user_id' => 3], 'user' => ['id' => 5]];
    t('both sessions: the dashboard session wins', currentUserId() === 3 && publicUserId() === 5);
    $_SESSION = ['admin' => ['username' => 'x'], 'user' => ['id' => 5]];
    t('dashboard session with no linked user never falls back to the public user', currentUserId() === null);
    $_SESSION = $old;
});

/* ---------------------------------------------------------------- 6 */
run('6. Article workflow (submit, review, publish) with test articles', function () use ($pdo, $ROOT) {
    global $created;
    if (!awReady()) { t('review pipeline ready', false, 'tables missing'); return; }
    $authorId = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.slug = 'author' AND u.is_active = 1 ORDER BY u.id LIMIT 1")->fetchColumn();
    $reviewerId = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.slug IN ('reviewer','editor','super_admin') AND u.is_active = 1 ORDER BY FIELD(r.slug,'reviewer','editor','super_admin'), u.id LIMIT 1")->fetchColumn();
    $catId = (int)$pdo->query('SELECT id FROM categories WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if (!$authorId || !$reviewerId || !$catId) { warn('workflow test skipped', "needs an Author user ($authorId), a reviewer ($reviewerId) and an active category ($catId)"); return; }
    $stamp = date('His');
    $md = "# Self test\n\nThis is the body of a test article.";
    $art = function (int $id) use ($pdo) { $s = $pdo->prepare('SELECT * FROM articles WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: []; };
    $rev = function (int $id) use ($pdo) { $s = $pdo->prepare('SELECT * FROM article_revisions WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: []; };
    $count = function (string $sql, array $p) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return (int)$s->fetchColumn(); };

    // A: submit WITHOUT category
    $a = awSubmitNew($authorId, "ZZ SelfTest A $stamp", 'SelfTest', 'Short summary A', $md, 0);
    if (!t('A: author submits a new article', $a['ok'], $a['error'] ?? '')) return;
    $created['articles'][] = (int)$a['article_id'];
    $A = $art((int)$a['article_id']); $rA = $rev((int)$a['revision_id']);
    t('A: article is hidden and waiting (is_published 0, status pending_review)', (int)$A['is_published'] === 0 && $A['status'] === 'pending_review');
    t('A: revision 1 is the initial pending version', (int)$rA['revision_no'] === 1 && (int)$rA['is_initial'] === 1 && $rA['status'] === 'pending');
    $res = awApprove((int)$a['revision_id'], 0);
    t('A: publishing without a category is REFUSED', !$res['ok'] && stripos($res['error'], 'category') !== false, $res['error'] ?? '');
    $A = $art((int)$a['article_id']);
    t('A: still hidden after the refused publish', (int)$A['is_published'] === 0);
    $file = $ROOT . '/art/articles/' . $A['slug'] . '-' . $A['id'] . '.md';
    $created['files'][] = $file;
    t('A: no article file was written by the refused publish', !is_file($file));

    // B: someone else cannot edit it
    $res = awResubmit((int)$a['revision_id'], $reviewerId, 'Hacked', 'x', 'x', 'x', $catId);
    t('B: another person cannot edit the author\'s submission', !$res['ok']);

    // C: author adds a category and resubmits
    $res = awResubmit((int)$a['revision_id'], $authorId, "ZZ SelfTest A $stamp", 'SelfTest', 'Short summary A', $md, $catId);
    t('C: author resubmits with a category', $res['ok'], $res['error'] ?? '');
    t('C: exactly one primary category row was saved', $count('SELECT COUNT(*) FROM article_categories WHERE article_id = ? AND category_id = ? AND is_primary = 1', [(int)$a['article_id'], $catId]) === 1);

    // D: reviewer approves
    $res = awApprove((int)$a['revision_id'], $reviewerId, 'looks good');
    t('D: reviewer approves and publishes', $res['ok'], $res['error'] ?? '');
    $A = $art((int)$a['article_id']); $rA = $rev((int)$a['revision_id']);
    t('D: article is live (is_published 1, status published)', (int)$A['is_published'] === 1 && $A['status'] === 'published');
    t('D: live_revision_id points to the approved revision', (int)$A['live_revision_id'] === (int)$a['revision_id']);
    t('D: published_at is set', !empty($A['published_at']));
    t('D: revision is approved with a decision time', $rA['status'] === 'approved' && !empty($rA['decided_at']));
    t('D: markdown file exists and has the text', is_file($file) && strpos((string)file_get_contents($file), 'body of a test article') !== false, (string)($A['markdown_path'] ?? ''));
    t('D: one review row (approved, with the reviewer and note)', $count("SELECT COUNT(*) FROM article_reviews WHERE revision_id = ? AND decision = 'approved' AND reviewer_id = ? AND note = 'looks good'", [(int)$a['revision_id'], $reviewerId]) === 1);
    t('D: the article is visible to the public query', $count('SELECT COUNT(*) FROM articles WHERE id = ? AND is_published = 1', [(int)$a['article_id']]) === 1);
    $res = awApprove((int)$a['revision_id'], $reviewerId);
    t('D: approving twice is harmless (no second review row)', $res['ok'] && $count('SELECT COUNT(*) FROM article_reviews WHERE revision_id = ?', [(int)$a['revision_id']]) === 1);
    $res = awDecide((int)$a['revision_id'], $reviewerId, 'rejected', 'late');
    t('D: an approved version cannot be rejected afterwards', !$res['ok']);

    // E: changes requested -> resubmit -> rejected (final)
    $b = awSubmitNew($authorId, "ZZ SelfTest B $stamp", 'SelfTest', 'Short summary B', $md, $catId);
    if (!t('E: second article submitted with a category', $b['ok'], $b['error'] ?? '')) return;
    $created['articles'][] = (int)$b['article_id'];
    $res = awDecide((int)$b['revision_id'], $reviewerId, 'changes_requested', 'please fix the intro');
    t('E: reviewer requests changes', $res['ok'], $res['error'] ?? '');
    $B = $art((int)$b['article_id']); $rB = $rev((int)$b['revision_id']);
    t('E: article and revision both show changes_requested', $B['status'] === 'changes_requested' && $rB['status'] === 'changes_requested');
    t('E: the author can read the reviewer note', awLatestNote((int)$b['revision_id']) === 'please fix the intro');
    $res = awResubmit((int)$b['revision_id'], $authorId, "ZZ SelfTest B $stamp", 'SelfTest', 'Short summary B', $md . "\n\nMore.", $catId);
    t('E: author edits and resubmits after changes were requested', $res['ok'], $res['error'] ?? '');
    $B = $art((int)$b['article_id']); $rB = $rev((int)$b['revision_id']);
    t('E: it is back in the queue (pending / pending_review)', $B['status'] === 'pending_review' && $rB['status'] === 'pending');
    $res = awDecide((int)$b['revision_id'], $reviewerId, 'rejected', 'not suitable');
    t('E: reviewer rejects it', $res['ok'], $res['error'] ?? '');
    $res = awResubmit((int)$b['revision_id'], $authorId, 'x', 'x', 'x', 'x', $catId);
    t('E: a rejected article cannot be edited again (final)', !$res['ok']);
    t('E: a rejected article is not public', $count('SELECT COUNT(*) FROM articles WHERE id = ? AND is_published = 1', [(int)$b['article_id']]) === 0);

    // F: auto-publish path (reviewer id 0) still needs a category
    $c = awSubmitNew($authorId, "ZZ SelfTest C $stamp", 'SelfTest', 'Short summary C', $md, $catId);
    if (t('F: third article submitted with a category', $c['ok'], $c['error'] ?? '')) {
        $created['articles'][] = (int)$c['article_id'];
        $C0 = $art((int)$c['article_id']);
        $created['files'][] = $ROOT . '/art/articles/' . $C0['slug'] . '-' . $C0['id'] . '.md';
        $res = awApprove((int)$c['revision_id'], 0);
        t('F: auto-publish (no reviewer) publishes it', $res['ok'], $res['error'] ?? '');
        t('F: auto-publish writes no review row', $count('SELECT COUNT(*) FROM article_reviews WHERE revision_id = ?', [(int)$c['revision_id']]) === 0);
    }
    $d = awSubmitNew($authorId, "ZZ SelfTest D $stamp", 'SelfTest', 'Short summary D', $md, 0);
    if (t('F: fourth article submitted with NO category', $d['ok'], $d['error'] ?? '')) {
        $created['articles'][] = (int)$d['article_id'];
        $res = awApprove((int)$d['revision_id'], 0);
        t('F: auto-publish cannot skip the category', !$res['ok']);
    }
    $res = awApprove(999999999, 0);
    t('F: approving a version that does not exist fails cleanly', !$res['ok']);
});

/* ---------------------------------------------------------------- 6b */
run('6b. Editing a LIVE article (new version, reviewed first)', function () use ($pdo, $ROOT) {
    global $created;
    if (!awReady()) { t('review pipeline ready', false); return; }
    $q1 = function (string $sql) use ($pdo) { return (int)$pdo->query($sql)->fetchColumn(); };
    $authorId = $q1("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.slug = 'author' AND u.is_active = 1 ORDER BY u.id LIMIT 1");
    $reviewerId = $q1("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.slug IN ('reviewer','editor','super_admin') AND u.is_active = 1 ORDER BY FIELD(r.slug,'reviewer','editor','super_admin'), u.id LIMIT 1");
    $catId = $q1('SELECT id FROM categories WHERE is_active = 1 ORDER BY id LIMIT 1');
    if (!$authorId || !$reviewerId || !$catId) { warn('live edit test skipped', 'needs an Author, a reviewer and an active category'); return; }
    $stamp = date('His');
    $art = function (int $id) use ($pdo) { $s = $pdo->prepare('SELECT * FROM articles WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: []; };
    $rev = function (int $id) use ($pdo) { $s = $pdo->prepare('SELECT * FROM article_revisions WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: []; };
    $count = function (string $sql, array $p) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return (int)$s->fetchColumn(); };

    $oldMd = "# Original\n\nThis is the ORIGINAL text of the live article.";
    $e = awSubmitNew($authorId, "ZZ SelfTest E $stamp", 'SelfTest', 'Original summary', $oldMd, $catId);
    if (!t('setup: article submitted', $e['ok'], $e['error'] ?? '')) return;
    $aid = (int)$e['article_id']; $created['articles'][] = $aid;
    $E0 = $art($aid);
    $file = $ROOT . '/art/articles/' . $E0['slug'] . '-' . $E0['id'] . '.md';
    $created['files'][] = $file;
    $r = awApprove((int)$e['revision_id'], $reviewerId);
    if (!t('setup: article approved and live', $r['ok'], $r['error'] ?? '')) return;
    $live = awLiveContent($aid);
    t('the edit form can read the live text', $live !== null && strpos($live['markdown'], 'ORIGINAL text') !== false);

    $newMd = "# Changed\n\nThis is the CHANGED text proposed by the author.";
    $x = awSubmitEdit($aid, $authorId, "ZZ SelfTest E $stamp edited", 'SelfTest', 'Changed summary', $newMd);
    if (!t('author saves an edit of the live article', $x['ok'], $x['error'] ?? '')) return;
    $rx = $rev((int)$x['revision_id']);
    t('the edit is version 2, not the first version, and pending', (int)$rx['revision_no'] === 2 && (int)$rx['is_initial'] === 0 && $rx['status'] === 'pending');
    $A = $art($aid);
    t('the live article is unchanged while the edit waits (title, summary, public)', $A['title'] === "ZZ SelfTest E $stamp" && $A['excerpt'] === 'Original summary' && (int)$A['is_published'] === 1 && $A['status'] === 'published');
    $fileNow = is_file($file) ? (string)file_get_contents($file) : '';
    t('the live article file still has the ORIGINAL text', strpos($fileNow, 'ORIGINAL text') !== false && strpos($fileNow, 'CHANGED text') === false);
    $open = awOpenEdit($aid, $authorId);
    t('awOpenEdit finds the waiting edit', $open && (int)$open['id'] === (int)$x['revision_id']);

    $x2 = awSubmitEdit($aid, $authorId, "ZZ SelfTest E $stamp edited", 'SelfTest', 'Changed summary 2', $newMd . "\n\nMore.");
    t('a second save updates the same edit (no extra version)', $x2['ok'] && (int)$x2['revision_id'] === (int)$x['revision_id'] && $count('SELECT COUNT(*) FROM article_revisions WHERE article_id = ? AND is_initial = 0', [$aid]) === 1);
    $r2 = awSubmitEdit($aid, $reviewerId, 'Hacked', 'x', 'x', 'x');
    t("another person cannot edit someone else's live article here", !$r2['ok']);

    $d = awDecide((int)$x['revision_id'], $reviewerId, 'changes_requested', 'tighten the intro');
    t('reviewer asks for changes on the edit', $d['ok'], $d['error'] ?? '');
    $A = $art($aid);
    t('the live article stays published when an edit is sent back', (int)$A['is_published'] === 1 && $A['status'] === 'published');
    t('the author can read the note on the edit', awLatestNote((int)$x['revision_id']) === 'tighten the intro');
    $o2 = awOpenEdit($aid, $authorId);
    t('an edit that needs changes is still open for the author', $o2 && $o2['status'] === 'changes_requested');
    $x3 = awSubmitEdit($aid, $authorId, "ZZ SelfTest E $stamp edited", 'SelfTest', 'Changed summary 3', $newMd . "\n\nMore.\n\nEven more.");
    t('author resubmits the same edit (back to pending)', $x3['ok'] && (int)$x3['revision_id'] === (int)$x['revision_id'] && $rev((int)$x['revision_id'])['status'] === 'pending');

    $ap = awApprove((int)$x['revision_id'], $reviewerId, 'ok');
    t('reviewer approves the edit', $ap['ok'], $ap['error'] ?? '');
    $A = $art($aid);
    t('the live title and summary now show the edit', $A['title'] === "ZZ SelfTest E $stamp edited" && $A['excerpt'] === 'Changed summary 3');
    $fileNow = is_file($file) ? (string)file_get_contents($file) : '';
    t('the live article file now has the CHANGED text', strpos($fileNow, 'CHANGED text') !== false && strpos($fileNow, 'Even more') !== false);
    t('live_revision_id points to the edit', (int)$A['live_revision_id'] === (int)$x['revision_id']);
    t('the first version is kept as history (superseded)', $rev((int)$e['revision_id'])['status'] === 'superseded');
    t('the edit is approved', $rev((int)$x['revision_id'])['status'] === 'approved');
    $live = awLiveContent($aid);
    t('the edit form now starts from the new text', $live !== null && strpos($live['markdown'], 'CHANGED text') !== false);

    $y = awSubmitEdit($aid, $authorId, "ZZ SelfTest E $stamp edited", 'SelfTest', 'Third', "# Third\n\nThird version text.");
    t('a later edit becomes version 3', $y['ok'] && (int)$rev((int)$y['revision_id'])['revision_no'] === 3, $y['error'] ?? '');
    $rj = awDecide((int)$y['revision_id'], $reviewerId, 'rejected', 'no');
    t('rejecting an edit leaves the live article untouched', $rj['ok'] && $art($aid)['excerpt'] === 'Changed summary 3' && (int)$art($aid)['is_published'] === 1);
    t('a rejected edit is no longer open', awOpenEdit($aid, $authorId) === null);
    $z = awSubmitEdit($aid, $authorId, "ZZ SelfTest E $stamp edited", 'SelfTest', 'Fourth', "# Fourth\n\nFourth version text.");
    t('after a rejection a fresh edit becomes version 4', $z['ok'] && (int)$rev((int)$z['revision_id'])['revision_no'] === 4);

    $h = awSubmitNew($authorId, "ZZ SelfTest F $stamp", 'SelfTest', 'Never published', $oldMd, $catId);
    if ($h['ok']) {
        $created['articles'][] = (int)$h['article_id'];
        $bad = awSubmitEdit((int)$h['article_id'], $authorId, 'x', 'x', 'x', 'x');
        t('an unpublished article cannot be edited as a live edit', !$bad['ok']);
    }
});

/* ---------------------------------------------------------------- 7 */
run('7. The two switches and the sitemap (B4b)', function () use ($pdo) {
    global $origSettings;
    $origSettings['community.topics_enabled'] = settingBool('community.topics_enabled', true);
    $origSettings['community.articles_enabled'] = settingBool('community.articles_enabled', true);
    info('starting values: topics ' . ($origSettings['community.topics_enabled'] ? 'ON' : 'OFF') . ', articles ' . ($origSettings['community.articles_enabled'] ? 'ON' : 'OFF'));
    $locs = function (string $type): array { preg_match_all('#<loc>([^<]*)</loc>#', sitemapXmlFor($type), $m); return $m[1] ?? []; };
    $hasTopicsUrl = function (array $urls): bool { foreach ($urls as $u) { if (preg_match('#/topics?(/|\?|$)|topic\.php|/topic/#', $u)) return true; } return false; };

    $r = settingSet('community.topics_enabled', true, null);
    t('turn topics ON', !empty($r['ok']), $r['error'] ?? '');
    settingResetCache();
    t('communityTopicsEnabled() is true', communityTopicsEnabled() === true);
    t('pages sitemap lists the Community page', $hasTopicsUrl($locs('pages')));

    $r = settingSet('community.topics_enabled', false, null);
    t('turn topics OFF', !empty($r['ok']), $r['error'] ?? '');
    settingResetCache();
    t('communityTopicsEnabled() is false', communityTopicsEnabled() === false);
    t('topics sitemap is empty', count($locs('topics')) === 0);
    t('pages sitemap no longer lists the Community page', !$hasTopicsUrl($locs('pages')));
    t('main sitemap has no topics URLs', !$hasTopicsUrl($locs('all')));

    $r = settingSet('community.articles_enabled', false, null);
    settingResetCache();
    t('turn articles OFF: communityArticlesEnabled() is false', !empty($r['ok']) && communityArticlesEnabled() === false);

    $wantT = $origSettings['community.topics_enabled'];
    $wantA = $origSettings['community.articles_enabled'];
    settingSet('community.topics_enabled', $wantT, null);
    settingSet('community.articles_enabled', $wantA, null);
    settingResetCache();
    $origSettings = [];
    t('both settings are back to their starting values', communityTopicsEnabled() === $wantT && communityArticlesEnabled() === $wantA);
});

/* ---------------------------------------------------------------- 8 */
run('8. Real pages over HTTP (needs Apache running), base ' . $BASE, function () use ($BASE) {
    global $origSettings;
    $probe = http($BASE . '/robots.txt');
    if ($probe['code'] === 0) { warn('HTTP tests skipped', 'could not reach ' . $BASE . ' (start Apache, or pass --base=http://localhost/your-folder)'); return; }
    t('robots.txt answers 200', $probe['code'] === 200, 'HTTP ' . $probe['code']);

    $origSettings['community.topics_enabled'] = settingBool('community.topics_enabled', true);
    $origSettings['community.articles_enabled'] = settingBool('community.articles_enabled', true);
    settingSet('community.topics_enabled', true, null);
    settingSet('community.articles_enabled', true, null);

    $g = function (string $path) use ($BASE): array { return http($BASE . '/' . ltrim($path, '/')); };
    $r = $g('articles'); t('articles list opens (200)', $r['code'] === 200, 'HTTP ' . $r['code']);
    $r = $g('topics'); t('topics list opens when Community is ON (200)', $r['code'] === 200, 'HTTP ' . $r['code']);
    $r = $g('login'); t('login page opens (200)', $r['code'] === 200, 'HTTP ' . $r['code']);
    $r = $g('public/article_new.php'); t('article form sends a signed-out visitor to login (302)', $r['code'] === 302 && stripos($r['location'], 'login') !== false, 'HTTP ' . $r['code'] . ' ' . $r['location']);
    $r = $g('public/moderate.php'); t('moderation page sends a signed-out visitor to login (302)', $r['code'] === 302, 'HTTP ' . $r['code']);
    $r = $g('robots.txt'); t('robots.txt lists the topics sitemap when ON', strpos($r['body'], 'sitemap-topics.xml') !== false);
    $r = $g('sitemap-topics.xml'); t('topics sitemap opens when ON (200)', $r['code'] === 200 && strpos($r['body'], '<urlset') !== false, 'HTTP ' . $r['code']);
    $r = $g('art/api/list.php'); t('/art file list refuses a signed-out visitor (401)', $r['code'] === 401, 'HTTP ' . $r['code']);
    $r = $g('art/index.php'); t('/art editor page refuses a signed-out visitor (401)', $r['code'] === 401, 'HTTP ' . $r['code']);
    $r = $g('sitemap.xml'); t('main sitemap opens (200)', $r['code'] === 200 && strpos($r['body'], '<urlset') !== false, 'HTTP ' . $r['code']);

    settingSet('community.topics_enabled', false, null);
    settingResetCache();
    foreach (['topics' => 'topics list', 'public/topic.php?slug=x' => 'single topic', 'public/topic_new.php' => 'new topic form', 'public/moderate.php' => 'moderation page', 'sitemap-topics.xml' => 'topics sitemap'] as $p => $label) {
        $r = $g($p); t("Community OFF: $label returns 404", $r['code'] === 404, 'HTTP ' . $r['code']);
    }
    $r = $g('robots.txt'); t('Community OFF: robots.txt no longer lists the topics sitemap', strpos($r['body'], 'sitemap-topics.xml') === false);
    $r = $g('articles'); t('Community OFF: articles list still works (200)', $r['code'] === 200, 'HTTP ' . $r['code']);

    settingSet('community.topics_enabled', true, null);
    settingSet('community.articles_enabled', false, null);
    settingResetCache();
    $r = $g('public/article_new.php'); t('Articles OFF: article form returns 404', $r['code'] === 404, 'HTTP ' . $r['code']);
    $r = $g('topics'); t('Articles OFF: topics still work (200)', $r['code'] === 200, 'HTTP ' . $r['code']);

    settingSet('community.topics_enabled', $origSettings['community.topics_enabled'], null);
    settingSet('community.articles_enabled', $origSettings['community.articles_enabled'], null);
    $origSettings = [];
    settingResetCache();
    info('both settings restored to their starting values');
});

/* ---------------------------------------------------------------- 9 */
run('9. /art editor permissions (B5)', function () use ($pdo, $ROOT) {
    global $created, $origSettings;
    require_once $ROOT . '/art/includes/config.php';
    require_once $ROOT . '/art/includes/cms.php';
    $q1 = function (string $slug) use ($pdo) { return (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.slug = " . $pdo->quote($slug) . " AND u.is_active = 1 ORDER BY u.id LIMIT 1")->fetchColumn(); };
    $sara = $q1('author'); $omar = $q1('editor'); $mona = $q1('reviewer');
    $khaled = (int)$pdo->query("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.slug = 'author' AND u.is_active = 1 AND u.id <> " . (int)$sara . " ORDER BY u.id LIMIT 1")->fetchColumn();
    $catId = (int)$pdo->query('SELECT id FROM categories WHERE is_active = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if (!$sara || !$omar || !$mona || !$khaled || !$catId) { warn('/art permission test skipped', 'needs an Author, a second Author, an Editor, a Reviewer and a category'); return; }
    $old = $_SESSION ?? [];
    $as = function (int $uid) { $_SESSION = ['admin' => ['user_id' => $uid, 'username' => 'selftest']]; permResetCache(); };

    $as($mona);
    t('Reviewer cannot use the Article Creator', sc_can_use_editor() === false);
    $as($sara);
    t('Author (articles.create / update_own) can open the editor', sc_can_use_editor() === true);
    $as($omar);
    t('Editor can open the editor', sc_can_use_editor() === true);

    $g = awSubmitNew($sara, 'ZZ SelfTest G ' . date('His'), 'SelfTest', 'Summary G', "# G\n\nBody of article G.", $catId);
    if (!t('setup: article by the Author', $g['ok'], $g['error'] ?? '')) { $_SESSION = $old; return; }
    $created['articles'][] = (int)$g['article_id'];
    $aid = (int)$g['article_id'];
    $a = sc_cms_article($aid);
    $as($sara);   t('unpublished article: its Author may edit it', sc_can_edit_article($a) === true);
    $as($khaled); t('unpublished article: another Author may NOT', sc_can_edit_article($a) === false);
    $as($omar);   t('unpublished article: Editor (update_any) may', sc_can_edit_article($a) === true);
    $as($mona);   t('unpublished article: Reviewer may NOT', sc_can_edit_article($a) === false);

    $res = awApprove((int)$g['revision_id'], $omar);
    if (!t('setup: article published', $res['ok'], $res['error'] ?? '')) { $_SESSION = $old; return; }
    $a = sc_cms_article($aid);
    $created['files'][] = $ROOT . '/art/articles/' . basename((string)$a['markdown_path']);
    $as($sara);   t('LIVE article: its Author may NOT change it in the editor (needs review)', sc_can_edit_article($a) === false);
    t('...and the message points to the Edit form on the site', stripos(sc_edit_denied_message($a), 'reviewed') !== false);
    $as($omar);   t('LIVE article: Editor (can publish) may', sc_can_edit_article($a) === true);

    $origSettings['review.edits_need_review'] = settingBool('review.edits_need_review', true);
    settingSet('review.edits_need_review', false, null); settingResetCache();
    $as($sara);   t('edits_need_review OFF: the Author may edit her live article', sc_can_edit_article($a) === true);
    settingSet('review.edits_need_review', true, null); settingResetCache();
    unset($origSettings['review.edits_need_review']);

    $file = basename((string)$a['markdown_path']);
    $as($omar);   t('Editor (view_any) can read the article file', sc_can_read_file($file) === true);
    $as($sara);   t('the Author can read her own article file', sc_can_read_file($file) === true);
    $as($khaled); t("another Author cannot read someone else's article file", sc_can_read_file($file) === false);
    $as($khaled); t('a free-standing draft is readable by anyone who may use the editor', sc_can_read_file('zz-no-such-draft.md') === true);
    $as($mona);   t('Reviewer cannot read free-standing drafts here', sc_can_read_file('zz-no-such-draft.md') === false);
    $_SESSION = [];
    permResetCache();
    t('no dashboard session: nobody may use the editor', sc_can_use_editor() === false);
    $_SESSION = $old;
    permResetCache();
});

} // $loaded

out('');
out('Reminder: this run created and removed its own "ZZ SelfTest" articles. If a crash left any behind, delete them in Admin > Articles.');
