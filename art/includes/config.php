<?php
/**
 * SC Article Creator - shared config
 * Short Circuit Company
 */

define('SC_ROOT', dirname(__DIR__));
define('SC_ARTICLES_DIR', SC_ROOT . '/articles');
define('SC_UPLOADS_DIR', SC_ROOT . '/uploads');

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
