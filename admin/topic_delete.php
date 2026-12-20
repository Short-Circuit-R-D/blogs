<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('topics.delete_any');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        db()->prepare('DELETE FROM discussion_topics WHERE id = ?')->execute([$id]);
    }
}
redirect('topics.php');
