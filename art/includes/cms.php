<?php
/** CMS bridge for the standalone block editor. */
require_once __DIR__ . '/../../includes/functions.php';

if (session_status() === PHP_SESSION_NONE) session_start();

function sc_require_admin(): void
{
    if (empty($_SESSION['admin'])) sc_json(['error' => 'Admin login required'], 401);
}

function sc_article_relative_path(string $filename): string
{
    return 'art/articles/' . basename(sc_article_path($filename));
}

function sc_cms_article(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, slug, title, markdown_path FROM articles WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}
