<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_admin();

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
$name = $base . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '.' . $ext;
$dest = SC_UPLOADS_DIR . '/' . $name;

if (!move_uploaded_file($file['tmp_name'], $dest)) {
    sc_json(['error' => 'Could not save uploaded file'], 500);
}

sc_json([
    'ok'  => true,
    'url' => 'uploads/' . $name,
    'name' => $name,
]);
