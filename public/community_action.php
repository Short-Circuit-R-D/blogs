<?php
/**
 * One POST endpoint for everything that changes a Community question page:
 *   answer, reply, vote, accept, edit, hide, restore, lock, unlock
 * Plain forms get a redirect back to the question (with a flash message); fetch() calls (header X-Requested-With)
 * get JSON. Every action checks the signed-in PUBLIC account's permissions inside includes/community_qa.php.
 */
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_qa.php';

requireCommunityTopics();   // 404 while the Community switch is off

$wantsJson = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
          || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

function cqRespond(bool $wantsJson, array $payload, int $status = 200, ?string $redirectTo = null): void
{
    if ($wantsJson) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if (!empty($payload['error'])) $_SESSION['cq_flash'] = ['type' => 'error', 'text' => (string)$payload['error']];
    elseif (!empty($payload['flash'])) $_SESSION['cq_flash'] = ['type' => 'ok', 'text' => (string)$payload['flash']];
    redirect($redirectTo ?: 'topics.php');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') redirect('topics.php');

$action  = (string)($_POST['action'] ?? '');
$topicId = (int)($_POST['topic_id'] ?? 0);
$postId  = (int)($_POST['post_id'] ?? 0);

// Where to go back to: the question page, never an address taken from the request.
$topic = $topicId ? cqTopicById($topicId) : null;
if (!$topic && $postId) {
    $p = cqPostById($postId);
    if ($p) { $topicId = (int)$p['topic_id']; $topic = cqTopicById($topicId); }
}
$back = $topic ? cqTopicUrl($topic['slug']) : 'topics.php';

// CSRF (form field or header)
$token = (string)($_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($token === '' || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $token)) {
    cqRespond($wantsJson, ['ok' => false, 'error' => 'This page expired. Reload it and try again.'], 400, $back);
}

// Signed in?
$uid = publicUserId();
$full = $uid ? currentUserFull() : null;
if (!$uid || !$full || empty($full['is_active'])) {
    if ($wantsJson) cqRespond(true, ['ok' => false, 'error' => 'Sign in to take part.', 'login' => true], 401);
    $_SESSION['post_login_redirect'] = $back;
    redirect('login.php');
}
if (!cqReady()) cqRespond($wantsJson, ['ok' => false, 'error' => 'Community is being upgraded. Try again in a minute.'], 503, $back);
if (!$topic) cqRespond($wantsJson, ['ok' => false, 'error' => 'That question was not found.'], 404, 'topics.php');
$uid = (int)$uid;

switch ($action) {
    case 'answer':
    case 'reply':
        $parent = $action === 'reply' ? (int)($_POST['parent_id'] ?? 0) : null;
        $r = cqAddPost($topicId, $uid, $action, $parent, (string)($_POST['body'] ?? ''));
        if (!$r['ok']) {
            // Keep what they typed so a refused post is not lost.
            $_SESSION['cq_draft'] = ['topic' => $topicId, 'kind' => $action, 'parent' => $parent, 'body' => (string)($_POST['body'] ?? '')];
            cqRespond($wantsJson, ['ok' => false, 'error' => $r['error']], 422, $back . '#' . ($action === 'answer' ? 'your-answer' : 'post-' . (int)$parent));
        }
        unset($_SESSION['cq_draft']);
        cqRespond($wantsJson, ['ok' => true, 'id' => $r['id'], 'flash' => $action === 'answer' ? 'Reply posted.' : 'Reply posted.'], 200, $back . '#post-' . $r['id']);
        break;

    case 'react':
        $type = (string)($_POST['target'] ?? '');
        if ($type === 'post' && (int)(cqPostById($postId)['topic_id'] ?? 0) !== $topicId) $postId = 0;
        $id = $type === 'post' ? $postId : $topicId;
        $r = cqReact($type, $id, $uid, (string)($_POST['reaction'] ?? ''));
        if ($r['ok']) { require_once __DIR__ . '/partials_qa.php'; $r['html'] = qaReactBar($type, $id, $topicId, $uid); }
        cqRespond($wantsJson, $r, $r['ok'] ? 200 : 422, $back . ($type === 'post' ? '#post-' . $postId : ''));
        break;

    case 'edit':
        $r = cqEditPost($postId, $uid, (string)($_POST['body'] ?? ''));
        $r['flash'] = $r['ok'] ? 'Saved.' : null;
        if ($r['ok']) {
            $r['html'] = cqLinkify(renderUserMarkdown((string)(cqPostById($postId)['body'] ?? '')));
        }
        cqRespond($wantsJson, $r, $r['ok'] ? 200 : 422, $back . '#post-' . $postId);
        break;

    case 'hide':
    case 'restore':
        $r = cqSetPostHidden($postId, $uid, $action === 'hide');
        $r['flash'] = $r['ok'] ? ($action === 'hide' ? 'Comment deleted.' : 'Comment restored.') : null;
        cqRespond($wantsJson, $r, $r['ok'] ? 200 : 403, $back . '#post-' . $postId);
        break;

    case 'hard_delete':
        $r = cqHardDeletePost($postId, $uid);
        $r['flash'] = $r['ok'] ? 'Comment permanently deleted.' : null;
        cqRespond($wantsJson, $r, $r['ok'] ? 200 : 403, $back . '#answers');
        break;

    case 'lock':
    case 'unlock':
        $r = cqSetLocked($topicId, $uid, $action === 'lock');
        $r['flash'] = $r['ok'] ? ($action === 'lock' ? 'Discussion locked.' : 'Discussion unlocked.') : null;
        cqRespond($wantsJson, $r, $r['ok'] ? 200 : 403, $back);
        break;

    default:
        cqRespond($wantsJson, ['ok' => false, 'error' => 'Unknown action.'], 400, $back);
}
