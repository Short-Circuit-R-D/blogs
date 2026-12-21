<?php
/**
 * Small rendering helpers shared by the Community pages (topics.php, topic.php, topic_new.php, moderate.php).
 * Pure output: the rules live in includes/community_qa.php.
 */
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_qa.php';

function qaIcon(string $name): string
{
    $p = [
        'up'      => '<path d="M12 19V6"/><path d="M5 12l7-7 7 7"/>',
        'down'    => '<path d="M12 5v13"/><path d="M19 12l-7 7-7-7"/>',
        'check'   => '<path d="M20 6L9 17l-5-5"/>',
        'reply'   => '<path d="M9 17l-5-5 5-5"/><path d="M20 18v-2a4 4 0 0 0-4-4H4"/>',
        'edit'    => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>',
        'trash'   => '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/>',
        'restore' => '<path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/>',
        'link'    => '<path d="M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1"/><path d="M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/>',
        'lock'    => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'unlock'  => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/>',
        'plus'    => '<path d="M12 5v14"/><path d="M5 12h14"/>',
        'clock'   => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'info'    => '<circle cx="12" cy="12" r="9"/><path d="M12 8h.01"/><path d="M11 12h1v5h1"/>',
    ];
    $d = $p[$name] ?? '';
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/** Show (once) the message set by public/community_action.php after a redirect. */
function qaFlash(): string
{
    $f = $_SESSION['cq_flash'] ?? null;
    unset($_SESSION['cq_flash']);
    if (!$f || empty($f['text'])) return '';
    $cls = ($f['type'] ?? '') === 'ok' ? 'alert alert-success' : 'alert';
    return '<div class="qa-flash ' . $cls . '" role="status">' . e((string)$f['text']) . '</div>';
}

function qaAvatar(string $name, bool $small = false): string
{
    return '<span class="qa-avatar' . ($small ? ' sm' : '') . '" aria-hidden="true">' . e(cqInitial($name)) . '</span>';
}

function qaTeamPill(?string $legacyRole): string
{
    $l = cqTeamLabel($legacyRole);
    return $l !== '' ? ' <span class="qa-team">' . e($l) . '</span>' : '';
}

/**
 * Vote rail for a question or a post.
 * $target 'topic'|'post'. $can = may this person vote at all; $mine = their current vote; $isOwn = their own content.
 * $upOnly hides the down arrow (replies). Guests get the same buttons; the script sends them to the login page.
 */
function qaVoteRail(string $target, int $id, int $topicId, int $score, int $mine, bool $signedIn, bool $can, bool $isOwn, bool $locked, bool $upOnly = false): string
{
    $reason = '';
    if (!$signedIn) $reason = '';
    elseif ($isOwn) $reason = 'You cannot vote on your own post';
    elseif (!$can) $reason = 'Your account cannot vote';
    elseif ($locked) $reason = 'This question is locked';
    $dis = $reason !== '' ? ' disabled title="' . e($reason) . '"' : '';
    $guest = $signedIn ? '' : ' data-guest="1"';
    $h = '<div class="qa-vote-group" data-qa-vote data-target="' . e($target) . '" data-id="' . $id . '" data-topic="' . $topicId . '"' . $guest . '>';
    $h .= '<button type="button" class="qa-vote' . ($mine === 1 ? ' on' : '') . '" data-value="1" aria-label="Up-vote" aria-pressed="' . ($mine === 1 ? 'true' : 'false') . '"' . $dis . ($reason === '' ? ' title="This is useful"' : '') . '>' . qaIcon('up') . '</button>';
    $h .= '<div class="qa-score" data-qa-score aria-live="polite">' . $score . '</div>';
    if (!$upOnly) {
        $h .= '<button type="button" class="qa-vote' . ($mine === -1 ? ' on' : '') . '" data-value="-1" aria-label="Down-vote" aria-pressed="' . ($mine === -1 ? 'true' : 'false') . '"' . $dis . ($reason === '' ? ' title="This is not helpful"' : '') . '>' . qaIcon('down') . '</button>';
    }
    return $h . '</div>';
}

/** Author card shown at the bottom of a question/answer. */
function qaAuthorCard(string $label, string $name, ?string $role, ?string $created, ?string $edited = null): string
{
    $when = cqTimeAgo($created);
    return '<div class="qa-author">' . qaAvatar($name)
        . '<div class="qa-author-txt"><span>' . e($label) . ' ' . e($when) . ($edited ? ' · edited ' . e(cqTimeAgo($edited)) : '') . '</span>'
        . '<strong>' . e($name) . '</strong></div>' . qaTeamPill($role) . '</div>';
}

/** A hidden <form> input set used by every action button. */
function qaHidden(array $fields): string
{
    $h = '<input type="hidden" name="csrf" value="' . e(userCsrfToken()) . '">';
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    return $h;
}

/** A one-button POST form to community_action.php. */
function qaActionForm(string $action, array $fields, string $label, string $icon, string $class = 'qa-link', string $confirm = ''): string
{
    return '<form method="post" action="community_action.php"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . qaHidden(['action' => $action] + $fields)
        . '<button type="submit" class="' . e($class) . '">' . qaIcon($icon) . '<span>' . e($label) . '</span></button></form>';
}
