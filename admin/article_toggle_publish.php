<?php
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$isAjax = (
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'
    || stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false
);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if ($isAjax) {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
        exit;
    }
    redirect('articles');
}

if (!can('articles.publish')) {
    if ($isAjax) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'You do not have permission to publish or unpublish articles (articles.publish).']);
        exit;
    }
    permDeny('articles.publish');
}

csrfCheck();

$id = (int)($_POST['id'] ?? 0);
$nextState = isset($_POST['is_published']) ? ((int)$_POST['is_published'] ? 1 : 0) : null;

$stmt = db()->prepare('SELECT id, title, is_published FROM articles WHERE id = ?');
$stmt->execute([$id]);
$article = $stmt->fetch();

if (!$article) {
    if ($isAjax) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Article not found.']);
        exit;
    }
    redirect('articles');
}

$newPublished = $nextState !== null ? $nextState : ((int)$article['is_published'] ? 0 : 1);
db()->prepare('UPDATE articles SET is_published = ? WHERE id = ?')->execute([$newPublished, $id]);

if (function_exists('adminAuditLog')) {
    try {
        adminAuditLog(
            $newPublished ? 'article_published' : 'article_unpublished',
            (string)(currentAdmin()['username'] ?? 'admin'),
            'Article #' . $id . ' (' . $article['title'] . ') set to ' . ($newPublished ? 'Live' : 'Hidden')
        );
    } catch (Throwable $e) {
        // Never block the toggle response if audit logging fails.
    }
}

if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'           => true,
        'id'           => $id,
        'is_published' => $newPublished,
        'label'        => $newPublished ? 'Live' : 'Hidden',
    ]);
    exit;
}

redirect('articles');
