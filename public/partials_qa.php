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

/** Like, dislike and reactions for a post or a reply. A plain form, so it also works without JavaScript. */
function qaReactBar(string $type, int $id, int $topicId, ?int $uid): string
{
    $r = cqReactions($type, $id, $uid);
    $btn = static function (string $k) use ($r): string {
        $n = $r['counts'][$k] ?? 0; $on = isset($r['mine'][$k]);
        return '<button class="sc-react' . ($on ? ' on' : '') . '" name="reaction" value="' . $k . '" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="' . $k . '">' . CQ_REACTIONS[$k] . ($n ? ' <b>' . $n . '</b>' : '') . '</button>';
    };
    $used = ''; $more = '';
    foreach (array_keys(CQ_REACTIONS) as $k) {
        if ($k === 'like' || $k === 'dislike') continue;
        if (!empty($r['counts'][$k])) $used .= $btn($k); else $more .= $btn($k);
    }
    return '<form class="sc-reacts" method="post" action="community_action.php" data-react>'
        . qaHidden(['action' => 'react', 'target' => $type, 'topic_id' => $topicId, 'post_id' => $type === 'post' ? $id : 0])
        . $btn('like') . $btn('dislike') . $used
        . ($more !== '' ? '<details><summary class="sc-react" aria-label="Add a reaction">☺+</summary><span>' . $more . '</span></details>' : '')
        . '</form>';
}
