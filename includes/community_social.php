<?php
/** Community post types, like / dislike / reactions, and bare-link handling. */
const CQ_TYPES = ['idea' => 'Suggestion', 'tip' => 'Quick info', 'discussion' => 'Discussion', 'question' => 'Question'];
const CQ_REACTIONS = ['like' => '👍', 'dislike' => '👎', 'love' => '❤️', 'fire' => '🔥', 'clap' => '👏', 'idea' => '💡', 'laugh' => '😂', 'wow' => '😮'];

function cqType(?string $t): string { return isset(CQ_TYPES[$t ?? '']) ? $t : 'discussion'; }

/** Toggle one reaction. Like and dislike replace each other; emoji reactions stack. */
function cqReact(string $type, int $id, int $uid, string $r): array
{
    $fail = static fn(string $m): array => ['ok' => false, 'error' => $m];
    if (!cqReady() || !in_array($type, ['topic', 'post'], true) || !isset(CQ_REACTIONS[$r])) return $fail('Unknown reaction.');
    if (!cqCan($uid, 'community.vote')) return $fail('Your account cannot react.');
    $post = $type === 'post' ? cqPostById($id) : null;
    if ($type === 'post' && (!$post || $post['status'] !== 'visible')) return $fail('That reply was removed.');
    $topic = cqTopicById($post ? (int)$post['topic_id'] : $id);
    if (!$topic || $topic['status'] !== 'approved') return $fail('This post is not open.');
    if (!empty($topic['is_locked'])) return $fail('This discussion is locked.');
    $del = db()->prepare('DELETE FROM community_reactions WHERE target_type = ? AND target_id = ? AND user_id = ? AND reaction = ?');
    $del->execute([$type, $id, $uid, $r]);
    if ($del->rowCount() === 0) {
        if ($r === 'like' || $r === 'dislike') $del->execute([$type, $id, $uid, $r === 'like' ? 'dislike' : 'like']);
        db()->prepare('INSERT IGNORE INTO community_reactions (target_type, target_id, user_id, reaction) VALUES (?,?,?,?)')->execute([$type, $id, $uid, $r]);
    }
    return ['ok' => true, 'error' => null];
}

/** ['counts' => [reaction => n], 'mine' => [reaction => true]] */
function cqReactions(string $type, int $id, ?int $uid): array
{
    $out = ['counts' => [], 'mine' => []];
    if (!cqReady()) return $out;
    $st = db()->prepare('SELECT reaction, COUNT(*) AS n, SUM(user_id = ?) AS me FROM community_reactions WHERE target_type = ? AND target_id = ? GROUP BY reaction');
    $st->execute([(int)$uid, $type, $id]);
    foreach ($st->fetchAll() as $row) {
        $out['counts'][$row['reaction']] = (int)$row['n'];
        if ((int)$row['me'] > 0) $out['mine'][$row['reaction']] = true;
    }
    return $out;
}

/** Turn pasted http(s) addresses into links, leaving existing links and code alone. */
function cqLinkify(string $html): string
{
    $skip = 0;
    $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as &$p) {
        if (preg_match('~^<(/?)(a|code|pre)\b~i', $p, $m)) $skip += $m[1] === '' ? 1 : -1;
        elseif ($skip <= 0 && ($p[0] ?? '') !== '<')
            $p = preg_replace('~\bhttps?://[^\s<>"\']+(?<![.,;:!?)])~i', '<a href="$0" target="_blank" rel="nofollow ugc noopener noreferrer">$0</a>', $p);
    }
    return implode('', $parts);
}
