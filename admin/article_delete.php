<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/article_markdown.php';
requireLogin();
requireCan('articles.delete_any');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $id = (int)($_POST['id'] ?? 0);
    if ($id) {
        $stmt = db()->prepare('SELECT image_url, article_cover_url, markdown_path FROM articles WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if ($row) {
            mediaUnlinkLocal($row['image_url'] ?? null);
            if (($row['article_cover_url'] ?? '') !== ($row['image_url'] ?? '')) mediaUnlinkLocal($row['article_cover_url'] ?? null);
            $markdownPath = articleMarkdownAbsolutePath($row['markdown_path'] ?? null);
            if ($markdownPath && is_file($markdownPath)) @unlink($markdownPath);
        }
        db()->prepare('DELETE FROM content_views WHERE content_type = ? AND content_id = ?')->execute(['article', $id]);
        db()->prepare('DELETE FROM articles WHERE id = ?')->execute([$id]);
    }
}
redirect('articles.php');
