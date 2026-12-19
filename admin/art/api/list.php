<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();

$files = glob(SC_ARTICLES_DIR . '/*.md') ?: [];
$items = [];

// Staff with view_any / update_any see every file; others see free-standing drafts and the files of their own articles.
$seeAll = can('articles.view_any') || can('articles.update_any');
$owners = [];
if (!$seeAll) {
    foreach (db()->query('SELECT markdown_path, author_user_id FROM articles WHERE markdown_path IS NOT NULL')->fetchAll() as $r) {
        $owners[(string)$r['markdown_path']] = $r['author_user_id'] === null ? null : (int)$r['author_user_id'];
    }
}
$me = currentUserId();

foreach ($files as $path) {
    if (!$seeAll) {
        $rel = sc_article_relative_path(basename($path));
        if (array_key_exists($rel, $owners) && ($owners[$rel] === null || $owners[$rel] !== $me)) continue;
    }
    $content = file_get_contents($path);
    $title = basename($path, '.md');

    if (preg_match('/^#\s+(.+)$/mu', $content, $m)) {
        $title = trim($m[1]);
    }

    // Strip markdown syntax roughly for a plain-text preview
    $preview = preg_replace('/[#>*`_\-\|]/u', ' ', $content);
    $preview = preg_replace('/\s+/u', ' ', $preview);
    $preview = mb_substr(trim($preview), 0, 160);

    $items[] = [
        'filename' => basename($path),
        'title'    => $title,
        'preview'  => $preview,
        'modified' => date(DATE_ATOM, filemtime($path)),
        'size'     => filesize($path),
    ];
}

usort($items, fn($a, $b) => strcmp($b['modified'], $a['modified']));

sc_json(['ok' => true, 'items' => $items]);
