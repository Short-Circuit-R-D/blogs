<?php
/**
 * Image upload for signed-in community writers (topics + articles).
 * POST multipart "image" with X-CSRF-Token header -> JSON {ok, url, src}.
 * `url` is what goes in the Markdown (relative to /uploads/), `src` is the browser preview URL.
 */
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/community_content.php';

function upJson(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') upJson(['error' => 'POST only'], 405);

$full = currentUserFull();
if (!$full || empty($full['is_active'])) upJson(['error' => 'Please sign in again.'], 401);
$upId = (int)$full['id'];
$mayWriteTopics   = communityTopicsEnabled()   && (userCan($upId, 'topics.create') || userCan($upId, 'community.answer'));   // asking or answering
$mayWriteArticles = communityArticlesEnabled() && userCan($upId, 'articles.create');
if (!$mayWriteTopics && !$mayWriteArticles) upJson(['error' => 'Your account cannot upload images.'], 403);

$sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sent) || $sent === '' || !hash_equals($_SESSION['csrf'] ?? '', $sent)) {
    upJson(['error' => 'Session expired. Reload the page and try again.'], 403);
}

if (!isset($_FILES['image']) || !is_array($_FILES['image']) || ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    upJson(['error' => 'No image received (it may exceed the server upload limit).'], 400);
}
$file = $_FILES['image'];
if (!is_uploaded_file($file['tmp_name'])) upJson(['error' => 'Invalid upload.'], 400);
if ($file['size'] > 5 * 1024 * 1024) upJson(['error' => 'Image is too large (max 5 MB).'], 413);

// No SVG for community uploads: an SVG served from our domain can carry script.
$allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = (string)finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);
if (!isset($allowed[$mime])) upJson(['error' => 'Use a JPG, PNG, GIF or WebP image.'], 415);
$info = @getimagesize($file['tmp_name']);
if (!$info || $info[0] < 1 || $info[1] < 1) upJson(['error' => 'That file is not a valid image.'], 415);

$dir = dirname(__DIR__) . '/uploads/articles';
if (!is_dir($dir) && !@mkdir($dir, 0775, true)) upJson(['error' => 'Upload folder is not writable.'], 500);

// Simple abuse guard: at most 30 uploads per user per hour.
$prefix = 'u' . (int)$full['id'] . '-';
$recent = 0;
foreach (glob($dir . '/' . $prefix . '*') ?: [] as $f) {
    if (@filemtime($f) > time() - 3600) $recent++;
}
if ($recent >= 30) upJson(['error' => 'Upload limit reached. Try again in a little while.'], 429);

$base = $prefix . bin2hex(random_bytes(6));
$name = null;

// Downscale to 1600px and store as WebP when GD allows (skipped for GIF to keep animation).
if ($mime !== 'image/gif' && extension_loaded('gd') && function_exists('imagewebp') && $info[0] * $info[1] <= 60000000) {
    $src = $mime === 'image/jpeg' ? @imagecreatefromjpeg($file['tmp_name'])
         : ($mime === 'image/png' ? @imagecreatefrompng($file['tmp_name']) : @imagecreatefromwebp($file['tmp_name']));
    if ($src) {
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($file['tmp_name']);
            $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
            if ($angle) { $rot = @imagerotate($src, $angle, 0); if ($rot) { imagedestroy($src); $src = $rot; } }
        }
        $w = imagesx($src); $h = imagesy($src);
        $scale = min(1, 1600 / max($w, $h));
        if ($scale < 1) {
            $res = imagescale($src, max(1, (int)round($w * $scale)), max(1, (int)round($h * $scale)), IMG_BICUBIC);
            if ($res) { imagedestroy($src); $src = $res; }
        }
        imagepalettetotruecolor($src);
        imagealphablending($src, false);
        imagesavealpha($src, true);
        $dest = $dir . '/' . $base . '.webp';
        $ok = @imagewebp($src, $dest, 82);
        imagedestroy($src);
        if ($ok && is_file($dest) && filesize($dest) > 0) {
            $name = $base . '.webp';
        } elseif (is_file($dest)) {
            @unlink($dest);
        }
    }
}
if ($name === null) {
    $name = $base . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) upJson(['error' => 'Could not save the image.'], 500);
}

upJson(['ok' => true, 'url' => 'articles/' . $name, 'src' => mediaSrc('articles/' . $name)]);
