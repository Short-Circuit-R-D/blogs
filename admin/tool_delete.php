<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();
requireCan('tools.delete');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        db()->prepare('DELETE FROM tools WHERE id = ?')->execute([$id]);
    }
}
redirect('tools.php');
