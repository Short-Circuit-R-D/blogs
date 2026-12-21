<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();
sc_require_csrf();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sc_json(['error' => 'POST only'], 405);
}

if (!isset($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
    sc_json(['error' => 'No image uploaded'], 400);
}

$file = $_FILES['image'];

$allowed = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/gif'  => 'gif',
    'image/webp' => 'webp',
    'image/svg+xml' => 'svg',
];

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime  = finfo_file($finfo, $file['tmp_name']);
finfo_close($finfo);

if (!isset($allowed[$mime])) {
    sc_json(['error' => 'Unsupported image type: ' . $mime], 415);
}

if ($file['size'] > 8 * 1024 * 1024) {
    sc_json(['error' => 'Image too large (max 8MB)'], 413);
}

$ext = $allowed[$mime];
$base = sc_safe_filename(pathinfo($file['name'], PATHINFO_FILENAME));
$suffix = '-' . substr(bin2hex(random_bytes(4)), 0, 8);

/**
 * Resize-on-upload: downscale to at most SC_IMAGE_MAX_EDGE px on the long edge and
 * store as WebP (keeps PNG transparency). Photos straight off a camera or Unsplash are
 * 4-6 MB; this brings them to roughly 100-300 KB.
 * Skipped (original stored untouched) for SVG and GIF (animation), when GD or WebP
 * support is missing, or if anything goes wrong - an upload never fails because of this.
 * Returns the stored file name, or null if the original should be used.
 */
const SC_IMAGE_MAX_EDGE = 1600;
const SC_IMAGE_WEBP_QUALITY = 82;

function sc_optimize_upload(string $tmp, string $mime, string $base, string $suffix): ?string
{
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return null;
    if (!extension_loaded('gd') || !function_exists('imagewebp')) return null;

    $info = @getimagesize($tmp);
    if (!$info || $info[0] < 1 || $info[1] < 1) return null;
    // Guard against decompression bombs: refuse to decode absurdly large pixel counts.
    if ($info[0] * $info[1] > 60000000) return null;

    $src = $mime === 'image/jpeg' ? @imagecreatefromjpeg($tmp)
         : ($mime === 'image/png' ? @imagecreatefrompng($tmp) : @imagecreatefromwebp($tmp));
    if (!$src) return null;

    // Respect camera orientation for JPEGs.
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $exif = @exif_read_data($tmp);
        $orientation = $exif['Orientation'] ?? 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $rot = @imagerotate($src, $angle, 0);
            if ($rot) { imagedestroy($src); $src = $rot; }
        }
    }

    $w = imagesx($src); $h = imagesy($src);
    $scale = min(1, SC_IMAGE_MAX_EDGE / max($w, $h));
    if ($scale < 1) {
        $resized = imagescale($src, max(1, (int)round($w * $scale)), max(1, (int)round($h * $scale)), IMG_BICUBIC);
        if ($resized) { imagedestroy($src); $src = $resized; }
    }
    imagepalettetotruecolor($src);
    imagealphablending($src, false);
    imagesavealpha($src, true);

    $name = $base . $suffix . '.webp';
    $dest = SC_UPLOADS_DIR . '/' . $name;
    $ok = @imagewebp($src, $dest, SC_IMAGE_WEBP_QUALITY);
    imagedestroy($src);
    if (!$ok || !is_file($dest) || filesize($dest) === 0) {
        if (is_file($dest)) @unlink($dest);
        return null;
    }
    return $name;
}

$name = sc_optimize_upload($file['tmp_name'], $mime, $base, $suffix);
if ($name === null) {
    // Fall back to storing the original file as uploaded.
    $name = $base . $suffix . '.' . $ext;
    $dest = SC_UPLOADS_DIR . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        sc_json(['error' => 'Could not save uploaded file'], 500);
    }
}

sc_json([
    'ok'  => true,
    // Stored path is relative to the public uploads root, which is exactly
    // what mediaSrc() expects (-> /uploads/articles/<name>).
    'url' => SC_UPLOADS_WEB_PREFIX . $name,
    'src' => '../../uploads/' . SC_UPLOADS_WEB_PREFIX . $name,
    'name' => $name,
]);
