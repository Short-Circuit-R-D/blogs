<?php
// Legacy redirect: the Article Creator now lives inside /admin/art/.
// Only art/articles/*.md remains here so database markdown_path values stay valid.
$qs = $_SERVER['QUERY_STRING'] ?? '';
$target = '../admin/art/' . ($qs !== '' ? '?' . $qs : '');
header('Location: ' . $target, true, 302);
exit;
