<?php
/** One endpoint for the on/off switches (and tag delete) in the admin lists. key = "type:id" or "tags:id:delete". */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/taxonomy.php';
requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('dashboard.php');
csrfCheck();

$map = [ // type => [column, list page]
    'tools'      => ['is_published', 'tools.php'],
    'events'     => ['is_published', 'events.php'],
    'standards'  => ['is_published', 'standards.php'],
    'tags'       => ['is_active', 'tags.php'],
    'categories' => ['is_active', 'categories.php'],
];
[$type, $id, $op] = array_pad(explode(':', (string)($_POST['key'] ?? ''), 3), 3, '');
$id = (int)$id;
if (!isset($map[$type]) || $id <= 0) redirect('dashboard.php');
[$column, $page] = $map[$type];

if ($type === 'tags' && $op === 'delete') {
    requireCan('tags.delete');
    $r = tagDelete((int)currentUserId(), $id);
    $_SESSION['admin_flash'] = $r['ok'] ? 'Tag deleted.' : $r['error'];
} else {
    requireCan($type . '.update');
    db()->prepare("UPDATE $type SET $column = 1 - $column WHERE id = ?")->execute([$id]); // both names come from $map
}
// Back to the same list, keeping its filter.
$ref = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_QUERY);
redirect($page . ($ref ? '?' . preg_replace('/[^A-Za-z0-9_=&%+.-]/', '', $ref) : ''));
