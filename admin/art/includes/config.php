<?php
/**
 * SC Article Creator - shared config
 * Short Circuit Company
 */

define('SC_ROOT', dirname(__DIR__));
define('SC_PROJECT_ROOT', dirname(SC_ROOT, 2));
// Markdown files stay in <project root>/art/articles/ so existing database
// articles.markdown_path values ("art/articles/<file>.md") and public pages
// keep working without any migration.
define('SC_ARTICLES_DIR', SC_PROJECT_ROOT . '/art/articles');
// Editor images live in the SAME folder the public site serves from:
//   <project root>/uploads/articles/  ->  https://site/uploads/articles/...
// SC_UPLOADS_ROOT is the public uploads folder (what mediaSrc() maps to);
// SC_UPLOADS_DIR is where the editor writes. The path stored in the .md file
// is "articles/<name>", i.e. relative to SC_UPLOADS_ROOT (what mediaSrc() expects).
define('SC_UPLOADS_ROOT', SC_PROJECT_ROOT . '/uploads');
define('SC_UPLOADS_DIR', SC_UPLOADS_ROOT . '/articles');
define('SC_UPLOADS_WEB_PREFIX', 'articles/');

// Make sure storage folders exist
if (!is_dir(SC_ARTICLES_DIR)) {
    mkdir(SC_ARTICLES_DIR, 0775, true);
}
if (!is_dir(SC_UPLOADS_DIR)) {
    mkdir(SC_UPLOADS_DIR, 0775, true);
}

/**
 * Send a JSON response and stop execution.
 */
function sc_json($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Turn an arbitrary article title into a safe filename (no extension).
 * Keeps unicode letters (so Arabic titles stay readable) but strips
 * anything that could be used for path traversal.
 */
function sc_safe_filename(string $name): string
{
    $name = trim($name);
    $name = preg_replace('/[\/\\\\]+/u', '-', $name);   // no slashes
    $name = preg_replace('/\.\.+/', '.', $name);         // no ".."
    $name = preg_replace('/[^\p{L}\p{N}\-_ ]+/u', '', $name); // safe charset
    $name = preg_replace('/\s+/u', '-', $name);
    $name = trim($name, '-_');
    if ($name === '') {
        $name = 'untitled-' . date('Ymd-His');
    }
    return mb_substr($name, 0, 120);
}

/**
 * Resolve a filename to a real path inside SC_ARTICLES_DIR, refusing
 * anything that would escape the folder.
 */
function sc_article_path(string $filename): string
{
    $filename = basename($filename); // strips any directory component
    if (!preg_match('/\.md$/i', $filename)) {
        $filename .= '.md';
    }
    $path = SC_ARTICLES_DIR . '/' . $filename;
    $real = realpath(dirname($path));
    if ($real === false || strpos($real, realpath(SC_ARTICLES_DIR)) !== 0) {
        sc_json(['error' => 'Invalid file path'], 400);
    }
    return $path;
}
