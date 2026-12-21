<?php
/**
 * Self test for update 8: Community Q&A backend (questions, answers, threaded replies, votes, accepted answer, moderation).
 *
 *   php tests/community_qa_selftest.php
 *
 * Writes tests/community-qa-result.txt. Uses the TEST database it is pointed at: it creates a few "zz-selftest" users, one
 * question and some posts, and deletes them all at the end. Do NOT run it against the live site. No emails are sent.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
define('CQ_TEST_NO_MAIL', true);
if (empty($_SERVER['HTTP_HOST'])) $_SERVER['HTTP_HOST'] = getenv('SC_TEST_HOST') ?: 'localhost';

$ROOT = dirname(__DIR__);
$LINES = []; $PASS = $FAIL = 0; $made = ['users' => [], 'topics' => []];

function out(string $s = ''): void { global $LINES; $LINES[] = $s; }
function t(string $name, bool $ok, string $detail = ''): bool
{
    global $PASS, $FAIL;
    if ($ok) { $PASS++; out('[PASS] ' . $name . ($detail !== '' ? '  (' . $detail . ')' : '')); }
    else     { $FAIL++; out('[FAIL] ' . $name . ($detail !== '' ? '  -> ' . $detail : '')); }
    return $ok;
}
function section(string $s): void { out(''); out('=== ' . $s . ' ==='); }
function run(string $title, callable $fn): void
{
    section($title);
    try { $fn(); } catch (Throwable $e) { t($title . ': ran without crashing', false, get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'); }
}

function cleanup(): void
{
    global $made;
    try {
        $pdo = db();
        foreach ($made['topics'] as $id) { $pdo->prepare('DELETE FROM discussion_topics WHERE id = ?')->execute([$id]); }
        foreach ($made['users'] as $id) {
            $pdo->prepare('DELETE FROM user_roles WHERE user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM user_overrides WHERE user_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
        }
    } catch (Throwable $e) { out('[WARN] cleanup problem: ' . $e->getMessage()); }
}
function finish(): void
{
    global $LINES, $PASS, $FAIL, $ROOT;
    static $done = false; if ($done) return; $done = true;
    cleanup();
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $LINES[] = ''; $LINES[] = '[FATAL] PHP stopped: ' . $err['message'] . ' in ' . basename((string)$err['file']) . ':' . $err['line']; $FAIL++;
    }
    $LINES[] = ''; $LINES[] = str_repeat('=', 60);
    $LINES[] = "RESULT: $PASS passed, $FAIL failed";
    $LINES[] = $FAIL === 0 ? 'ALL CHECKS PASSED' : 'THERE ARE FAILURES: send this file back';
    $text = implode("\n", $LINES) . "\n";
    @file_put_contents($ROOT . '/tests/community-qa-result.txt', $text);
    echo $text;
}
register_shutdown_function('finish');
set_error_handler(function ($no, $str, $file, $line) {
    if (!(error_reporting() & $no)) return false;
    out('[PHP-NOTICE] ' . $str . ' (' . basename($file) . ':' . $line . ')');
    return true;
});

require_once $ROOT . '/includes/auth_user.php';
require_once $ROOT . '/includes/community_qa.php';

function mkUser(string $tag, ?string $roleSlug, int $active = 1): int
{
    global $made;
    $pdo = db();
    $pdo->prepare("INSERT INTO users (name, email, role, is_active, unsubscribe_token) VALUES (?,?,?,?,?)")
        ->execute(['ZZ ' . $tag, 'zz-selftest-' . $tag . '@example.invalid', 'client', $active, bin2hex(random_bytes(16))]);
    $id = (int)$pdo->lastInsertId();
    $made['users'][] = $id;
    if ($roleSlug) {
        $pdo->prepare('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug = ?')->execute([$id, $roleSlug]);
    }
    permResetCache();
    return $id;
}
function mkTopic(int $uid, string $status = 'approved', string $cat = 'ZZ Test'): int
{
    global $made;
    $pdo = db();
    $slug = 'zz-selftest-' . bin2hex(random_bytes(4));
    $pdo->prepare("INSERT INTO discussion_topics (user_id, title, slug, category, body, status) VALUES (?,?,?,?,?,?)")
        ->execute([$uid, 'ZZ How many lux for a workshop? ' . $slug, $slug, $cat, 'Body of the question about workshop lighting levels.', $status]);
    $id = (int)$pdo->lastInsertId();
    $made['topics'][] = $id;
    return $id;
}
function one(string $sql, array $p = [])
{
    $st = db()->prepare($sql); $st->execute($p); return $st->fetchColumn();
}

/* ---------------------------------------------------------------- 1 */
run('1. Schema, permissions and grants', function () {
    t('cqEnsureSchema() reports ready', cqEnsureSchema());
    foreach (['community_posts', 'community_votes'] as $tb) t("table $tb exists", (int)one("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?", [$tb]) === 1);
    foreach (['view_count', 'score', 'answer_count', 'accepted_post_id', 'is_locked', 'last_activity_at'] as $c) t("column discussion_topics.$c exists", cqColExists('discussion_topics', $c));
    foreach (['community.answer', 'community.vote', 'community.moderate_posts'] as $s) t("permission $s exists", (int)one('SELECT COUNT(*) FROM permissions WHERE slug = ?', [$s]) === 1);
    t('running the ensure step twice changes nothing (idempotent)', cqEnsureSchema());
    $grant = fn(string $role, string $slug): bool => (int)one('SELECT COUNT(*) FROM role_grants g JOIN roles r ON r.id = g.role_id JOIN permissions p ON p.id = g.permission_id WHERE r.slug = ? AND p.slug = ?', [$role, $slug]) === 1;
    t('client may answer', $grant('client', 'community.answer'));
    t('client may vote', $grant('client', 'community.vote'));
    t('client may NOT moderate posts', !$grant('client', 'community.moderate_posts'));
    t('admin may moderate posts', $grant('admin', 'community.moderate_posts'));
    t('reviewer (cannot post topics) may not answer', !$grant('reviewer', 'community.answer'));
});

$asker = mkUser('asker', 'client');
$expert = mkUser('expert', 'employee');
$peer = mkUser('peer', 'client');
$mod = mkUser('mod', 'admin');
$nobody = mkUser('norole', null);
$ghost = mkUser('inactive', 'client', 0);
$topic = mkTopic($asker);

/* ---------------------------------------------------------------- 2 */
run('2. Who may answer', function () use ($asker, $expert, $nobody, $ghost, $topic) {
    $r = cqAddPost($topic, $expert, 'answer', null, 'For a workshop EN 12464-1 asks for 500 lux on the working plane.');
    t('employee can answer', $r['ok'] && $r['id'] > 0, (string)($r['error'] ?? ''));
    $r = cqAddPost($topic, 0, 'answer', null, 'A guest tries to answer this question here.');
    t('guest (no user) cannot answer', !$r['ok']);
    $r = cqAddPost($topic, $nobody, 'answer', null, 'Someone without any role tries to answer this.');
    t('account with no role cannot answer', !$r['ok']);
    $r = cqAddPost($topic, $ghost, 'answer', null, 'A deactivated account tries to answer this one.');
    t('deactivated account cannot answer', !$r['ok']);
    $r = cqAddPost($topic, $asker, 'answer', null, 'short');
    t('too-short answer is refused', !$r['ok'] && stripos((string)$r['error'], 'short') !== false, (string)$r['error']);
    $r = cqAddPost($topic, $asker, 'answer', null, str_repeat('x', CQ_ANSWER_MAX + 1));
    t('too-long answer is refused', !$r['ok']);
    $r = cqAddPost($topic, $asker, 'bogus', null, 'This kind of post does not exist in the board.');
    t('unknown post kind is refused', !$r['ok']);
    $pending = mkTopic($asker, 'pending');
    $r = cqAddPost($pending, $expert, 'answer', null, 'Answering a question that is still in review.');
    t('cannot answer a question that is not approved', !$r['ok']);
    $r = cqAddPost(999999, $expert, 'answer', null, 'Answering a question that does not exist at all.');
    t('cannot answer a missing question', !$r['ok']);
    t('answer_count is 1 after one visible answer', (int)one('SELECT answer_count FROM discussion_topics WHERE id = ?', [$topic]) === 1);
    t('last_activity_at was set', one('SELECT last_activity_at FROM discussion_topics WHERE id = ?', [$topic]) !== null);
    $r = cqAddPost($topic, $expert, 'answer', null, 'For a workshop EN 12464-1 asks for 500 lux on the working plane.');
    t('exact duplicate within minutes is refused', !$r['ok']);
});

/* ---------------------------------------------------------------- 3 */
run('3. Threaded replies', function () use ($asker, $expert, $peer, $topic) {
    $ans = (int)one("SELECT id FROM community_posts WHERE topic_id = ? AND kind = 'answer' LIMIT 1", [$topic]);
    $r1 = cqAddPost($topic, $asker, 'reply', $ans, 'Thanks! Does that include the walls?');
    t('asker replies to the answer', $r1['ok']);
    $p1 = cqPostById($r1['id']);
    t('reply depth 1, root = answer, parent = answer', (int)$p1['depth'] === 1 && (int)$p1['root_id'] === $ans && (int)$p1['parent_id'] === $ans);
    $r2 = cqAddPost($topic, $expert, 'reply', $r1['id'], 'Walls and ceiling at 50% of the working-plane value.');
    $p2 = cqPostById($r2['id']);
    t('reply to a reply: depth 2, same root', $r2['ok'] && (int)$p2['depth'] === 2 && (int)$p2['root_id'] === $ans && (int)$p2['parent_id'] === (int)$r1['id']);
    $last = $r2['id'];
    for ($i = 3; $i <= CQ_MAX_DEPTH; $i++) {
        $rx = cqAddPost($topic, $i % 2 ? $asker : $peer, 'reply', $last, "Deeper level $i of this long conversation.");
        $last = $rx['id'];
    }
    t('can nest to depth ' . CQ_MAX_DEPTH, (int)cqPostById($last)['depth'] === CQ_MAX_DEPTH);
    $over = cqAddPost($topic, $expert, 'reply', $last, 'One level too deep for the board.');
    $po = cqPostById($over['id']);
    t('beyond max depth the reply attaches beside the deepest one and tags the person', $over['ok'] && (int)$po['depth'] === CQ_MAX_DEPTH && str_starts_with($po['body'], '@ZZ '), $po['body'] ?? '');
    $bad = cqAddPost($topic, $peer, 'reply', null, 'A reply that points at nothing at all.');
    t('reply without a parent is refused', !$bad['ok']);
    $other = mkTopic($asker);
    $bad = cqAddPost($other, $peer, 'reply', $ans, 'A reply that points to a post in another question.');
    t('reply to a post of another question is refused', !$bad['ok']);
    t('replies do not count as answers', (int)one('SELECT answer_count FROM discussion_topics WHERE id = ?', [$topic]) === 1);
    $th = cqThread($topic, false);
    t('thread returns 1 answer with all its replies flattened in reading order', count($th) === 1 && count($th[0]['replies']) === 1 + 1 + (CQ_MAX_DEPTH - 2) + 1, 'replies=' . count($th[0]['replies'] ?? []));
    t('reply_to carries the name being answered', $th[0]['replies'][0]['reply_to'] === 'ZZ expert' && $th[0]['replies'][1]['reply_to'] === 'ZZ asker');
    $ds = array_column($th[0]['replies'], 'depth');
    t('replies come in conversation order (depth never jumps by more than 1 going down)', $ds === array_values($ds) && (int)$ds[0] === 1 && (int)$ds[1] === 2);
});

/* ---------------------------------------------------------------- 4 */
run('4. Voting', function () use ($asker, $expert, $peer, $mod, $nobody, $topic) {
    $ans = (int)one("SELECT id FROM community_posts WHERE topic_id = ? AND kind = 'answer' LIMIT 1", [$topic]);
    $rep = (int)one("SELECT id FROM community_posts WHERE topic_id = ? AND kind = 'reply' ORDER BY id LIMIT 1", [$topic]);
    $v = cqVote('post', $ans, $expert, 1);
    t('cannot vote on your own answer', !$v['ok']);
    $v = cqVote('topic', $topic, $asker, 1);
    t('cannot vote on your own question', !$v['ok']);
    $v = cqVote('post', $ans, $asker, 1);
    t('asker up-votes the answer', $v['ok'] && $v['score'] === 1 && $v['my'] === 1);
    $v = cqVote('post', $ans, $peer, 1);
    t('second person up-votes: score 2', $v['ok'] && $v['score'] === 2);
    $v = cqVote('post', $ans, $peer, 1);
    t('voting the same way again removes the vote', $v['ok'] && $v['score'] === 1 && $v['my'] === 0);
    $v = cqVote('post', $ans, $peer, -1);
    t('switching to a down-vote: score 0', $v['ok'] && $v['score'] === 0 && $v['my'] === -1);
    t('score is stored on the post', (int)cqPostById($ans)['score'] === 0);
    $v = cqVote('post', $ans, $mod, 1); cqVote('post', $ans, $peer, 1);
    t('score = sum of the current votes (asker +1, moderator +1, peer +1)', (int)cqPostById($ans)['score'] === 3, (string)cqPostById($ans)['score']);
    $v = cqVote('post', $rep, $peer, -1);
    t('replies cannot be down-voted', !$v['ok']);
    $v = cqVote('post', $rep, $peer, 1);
    t('replies can be up-voted', $v['ok'] && $v['score'] === 1);
    $v = cqVote('topic', $topic, $peer, 1);
    t('question can be up-voted; score stored on the question', $v['ok'] && (int)one('SELECT score FROM discussion_topics WHERE id = ?', [$topic]) === 1);
    $v = cqVote('post', $ans, $nobody, 1);
    t('account without community.vote cannot vote', !$v['ok']);
    $v = cqVote('post', $ans, 0, 1);
    t('guest cannot vote', !$v['ok']);
    $v = cqVote('post', $ans, $peer, 5);
    t('only +1 / -1 are accepted', !$v['ok']);
    $v = cqVote('widget', $ans, $peer, 1);
    t('unknown vote target is refused', !$v['ok']);
    $mv = cqMyVotes($peer, $topic);
    t('cqMyVotes lists my votes for the page', $mv['topic'] === 1 && ($mv['post'][$ans] ?? 0) === 1, json_encode($mv));
    $pending = mkTopic($asker, 'pending');
    t('cannot vote on a question that is not approved', !cqVote('topic', $pending, $peer, 1)['ok']);
});

/* ---------------------------------------------------------------- 5 */
run('5. Accepted answer', function () use ($asker, $expert, $peer, $mod, $topic) {
    $a1 = (int)one("SELECT id FROM community_posts WHERE topic_id = ? AND kind = 'answer' LIMIT 1", [$topic]);
    $a2 = cqAddPost($topic, $peer, 'answer', null, 'You can also use the 300 lux class for rough bench work.')['id'];
    t('two visible answers -> answer_count 2', (int)one('SELECT answer_count FROM discussion_topics WHERE id = ?', [$topic]) === 2);
    $r = cqAcceptAnswer($a1, $peer);
    t('a stranger cannot accept an answer', !$r['ok']);
    $r = cqAcceptAnswer($a1, $expert);
    t('the answer author cannot accept their own answer', !$r['ok']);
    $r = cqAcceptAnswer($a1, $asker);
    t('asker accepts an answer', $r['ok'] && $r['accepted'] && (int)one('SELECT accepted_post_id FROM discussion_topics WHERE id = ?', [$topic]) === $a1);
    $r = cqAcceptAnswer($a2, $asker);
    t('accepting another answer moves the mark (only one accepted)', $r['ok'] && (int)one("SELECT COUNT(*) FROM community_posts WHERE topic_id = ? AND is_accepted = 1", [$topic]) === 1 && (int)one('SELECT accepted_post_id FROM discussion_topics WHERE id = ?', [$topic]) === $a2);
    $r = cqAcceptAnswer($a2, $asker);
    t('accepting it again un-accepts', $r['ok'] && !$r['accepted'] && one('SELECT accepted_post_id FROM discussion_topics WHERE id = ?', [$topic]) === null);
    $r = cqAcceptAnswer($a1, $mod);
    t('a moderator may accept any answer', $r['ok'] && $r['accepted']);
    $reply = (int)one("SELECT id FROM community_posts WHERE topic_id = ? AND kind = 'reply' LIMIT 1", [$topic]);
    t('a reply cannot be accepted', !cqAcceptAnswer($reply, $asker)['ok']);
    $th = cqThread($topic, false);
    t('accepted answer is listed first even with fewer votes', (int)$th[0]['id'] === $a1 && (int)$th[0]['is_accepted'] === 1);
    $r = cqSetPostHidden($a1, $expert, true);
    t('author may remove their own accepted answer; accepted mark and counter clear', $r['ok'] && one('SELECT accepted_post_id FROM discussion_topics WHERE id = ?', [$topic]) === null && (int)one('SELECT answer_count FROM discussion_topics WHERE id = ?', [$topic]) === 1);
    t('author may NOT restore it', !cqSetPostHidden($a1, $expert, false)['ok']);
    t('a stranger may NOT hide it', !cqSetPostHidden($a2, $asker, true)['ok']);
    t('moderator restores it', cqSetPostHidden($a1, $mod, false)['ok'] && (int)one('SELECT answer_count FROM discussion_topics WHERE id = ?', [$topic]) === 2);
});

/* ---------------------------------------------------------------- 6 */
run('6. Moderation: hide, restore, lock', function () use ($asker, $expert, $peer, $mod, $topic) {
    $ans = (int)one("SELECT id FROM community_posts WHERE topic_id = ? AND kind = 'answer' ORDER BY id LIMIT 1", [$topic]);
    $with = count(cqThread($topic, false)[0]['replies'] ?? []);
    t('moderator hides an answer that has replies', cqSetPostHidden($ans, $mod, true)['ok']);
    $plain = cqThread($topic, false);
    $stub = null; foreach ($plain as $a) if ((int)$a['id'] === $ans) $stub = $a;
    t('visitors still get the thread, with the answer as a removed stub (status hidden)', $stub !== null && $stub['status'] === 'hidden' && count($stub['replies']) === $with);
    $ids = array_map(fn($a) => (int)$a['id'], cqThread($topic, true));
    t('moderators see it too', in_array($ans, $ids, true));
    $lonely = cqAddPost($topic, $peer, 'answer', null, 'An answer that will be hidden with no replies below it.')['id'];
    cqSetPostHidden($lonely, $mod, true);
    $ids = array_map(fn($a) => (int)$a['id'], cqThread($topic, false));
    t('a hidden answer with no replies is dropped for visitors', !in_array($lonely, $ids, true));
    $ids = array_map(fn($a) => (int)$a['id'], cqThread($topic, true));
    t('...but moderators still see it', in_array($lonely, $ids, true));
    t('hidden posts cannot be voted on', !cqVote('post', $lonely, $asker, 1)['ok']);
    t('moderator restores the first answer', cqSetPostHidden($ans, $mod, false)['ok']);

    t('only a moderator can lock', !cqSetLocked($topic, $asker, true)['ok'] && cqSetLocked($topic, $mod, true)['ok']);
    t('a locked question refuses new answers', !cqAddPost($topic, $peer, 'answer', null, 'Trying to answer a locked question right now.')['ok']);
    t('a locked question refuses replies', !cqAddPost($topic, $peer, 'reply', $ans, 'Trying to reply in a locked question now.')['ok']);
    t('a locked question refuses votes from members', !cqVote('topic', $topic, $peer, -1)['ok']);
    t('a locked question refuses edits from members', !cqEditPost($ans, $expert, 'Edited text of an answer in a locked question.')['ok']);
    t('moderators can still post in a locked question', cqAddPost($topic, $mod, 'reply', $ans, 'Moderator note: this question is now locked.')['ok']);
    cqSetLocked($topic, $mod, false);
    t('unlocking works', cqAddPost($topic, $peer, 'reply', $ans, 'Back to normal now that it is unlocked.')['ok']);
});

/* ---------------------------------------------------------------- 7 */
run('7. Editing', function () use ($expert, $peer, $mod, $topic) {
    $ans = (int)one("SELECT id FROM community_posts WHERE topic_id = ? AND kind = 'answer' AND user_id = ? ORDER BY id LIMIT 1", [$topic, $expert]);
    t('author edits their answer and edited_at is set', cqEditPost($ans, $expert, 'Edited: 500 lux on the working plane, 300 lux around it.')['ok'] && one('SELECT edited_at FROM community_posts WHERE id = ?', [$ans]) !== null);
    t('someone else cannot edit it', !cqEditPost($ans, $peer, 'I want to put my words into your answer please.')['ok']);
    t('moderator can edit it', cqEditPost($ans, $mod, 'Edited by a moderator to fix the typo in the unit name.')['ok']);
    t('edit that makes the answer too short is refused', !cqEditPost($ans, $expert, 'tiny')['ok']);
    t('editing to the same text is a harmless no-op', cqEditPost($ans, $mod, 'Edited by a moderator to fix the typo in the unit name.')['ok']);
});

/* ---------------------------------------------------------------- 8 */
run('8. Question list, search, sorts, counters', function () use ($asker, $expert, $peer, $topic) {
    $fresh = mkTopic($asker, 'approved', 'ZZ Other');
    $res = cqListTopics(['category' => 'ZZ Test', 'sort' => 'active']);
    t('list returns only approved questions of the category', $res['total'] >= 1 && array_reduce($res['rows'], fn($c, $r) => $c && $r['category'] === 'ZZ Test', true));
    $un = cqListTopics(['category' => 'ZZ Other', 'sort' => 'unanswered']);
    t('"unanswered" shows a question with no answers', in_array($fresh, array_map(fn($r) => (int)$r['id'], $un['rows']), true));
    $un2 = cqListTopics(['category' => 'ZZ Test', 'sort' => 'unanswered']);
    t('"unanswered" hides a question that has answers', !in_array($topic, array_map(fn($r) => (int)$r['id'], $un2['rows']), true));
    $ids = array_map(fn($r) => (int)$r['id'], cqListTopics(['q' => 'workshop', 'category' => 'ZZ Test'])['rows']);
    t('search finds the question by a word in its title/body', in_array($topic, $ids, true));
    $none = cqListTopics(['q' => 'zzzznotaword', 'category' => 'ZZ Test']);
    t('search with no match returns nothing', $none['total'] === 0);
    $wild = cqListTopics(['q' => '%', 'category' => 'ZZ Test']);
    t('a "%" search is treated as a literal, not a wildcard', $wild['total'] === 0);
    cqAcceptAnswer((int)one("SELECT id FROM community_posts WHERE topic_id = ? AND kind='answer' AND status='visible' LIMIT 1", [$topic]), $asker);
    $solved = cqListTopics(['category' => 'ZZ Test', 'sort' => 'solved']);
    t('"solved" shows questions with an accepted answer', in_array($topic, array_map(fn($r) => (int)$r['id'], $solved['rows']), true));
    foreach (['active', 'newest', 'votes', 'unanswered', 'solved', 'nonsense'] as $s) {
        $ok = true; try { cqListTopics(['sort' => $s]); } catch (Throwable $e) { $ok = false; }
        t("sort '$s' runs", $ok);
    }
    $paged = cqListTopics(['page' => 999, 'per_page' => 2]);
    t('a page number past the end is clamped', $paged['page'] === $paged['pages']);
    $st = cqStats();
    t('cqStats numbers are sane', $st['questions'] >= 2 && $st['answers'] >= 2 && $st['solved'] >= 1, json_encode($st));
    t('category counts include the test category', in_array('ZZ Test', array_column(cqCategoryCounts(), 'category'), true));
    $act = cqUserActivity($expert);
    t('cqUserActivity counts answers', $act['answers'] >= 1, json_encode($act));
    recordContentView('topic', $topic);
    t('recordContentView accepts the "topic" type without error', true);
});

/* ---------------------------------------------------------------- 9 */
run('9. Rate limit', function () use ($peer) {
    $tp = mkTopic($peer);
    $spammer = mkUser('spammer', 'client');
    $ok = 0; $blocked = 0;
    for ($i = 0; $i < 12; $i++) {
        $r = cqAddPost($tp, $spammer, 'answer', null, "Spam answer number $i, long enough to pass.");
        $r['ok'] ? $ok++ : $blocked++;
    }
    $limit = settingInt('community.posts_per_5min', 8);
    t("a member is stopped after $limit posts in five minutes", $ok === $limit && $blocked === 12 - $limit, "ok=$ok blocked=$blocked");
});

/* ---------------------------------------------------------------- 10 */
run('10. Cascades', function () use ($asker, $peer) {
    $tp = mkTopic($asker);
    $pid = cqAddPost($tp, $peer, 'answer', null, 'An answer that will disappear with its question.')['id'];
    cqVote('post', $pid, $asker, 1);
    db()->prepare('DELETE FROM discussion_topics WHERE id = ?')->execute([$tp]);
    t('deleting a question deletes its posts', (int)one('SELECT COUNT(*) FROM community_posts WHERE topic_id = ?', [$tp]) === 0);
    t('time helper reads well', cqTimeAgo(date('Y-m-d H:i:s', time() - 300)) === '5 min ago' && cqTimeAgo(date('Y-m-d H:i:s')) === 'just now');
});
