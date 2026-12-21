<?php
/** Move one article up, down or to a typed position, then number the whole list 1..n. */
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('articles.update_any');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('articles.php');
csrfCheck();

$id  = (int)($_POST['id'] ?? 0);
$ids = array_map('intval', db()->query('SELECT id FROM articles ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_COLUMN));
$from = array_search($id, $ids, true);
if ($from !== false) {
    $move = $_POST['move'] ?? '';
    $to = $move === 'up' ? $from - 1 : ($move === 'down' ? $from + 1 : (int)($_POST['position'] ?? 0) - 1);
    $to = max(0, min(count($ids) - 1, $to));
    array_splice($ids, $from, 1);
    array_splice($ids, $to, 0, [$id]);
    $pdo = db();
    $pdo->beginTransaction();
    $up = $pdo->prepare('UPDATE articles SET sort_order = ? WHERE id = ?');
    foreach ($ids as $i => $articleId) $up->execute([$i + 1, $articleId]);
    $pdo->commit();
}
$status = $_POST['status'] ?? 'all';
redirect('articles.php' . (in_array($status, ['live', 'hidden'], true) ? '?status=' . $status : ''));
