<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_admin();

$files = glob(SC_ARTICLES_DIR . '/*.md') ?: [];
$items = [];

foreach ($files as $path) {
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
