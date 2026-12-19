<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();
sc_require_csrf();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_FILES['file'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded']);
    exit;
}

$file = $_FILES['file'];
if ($file['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Upload failed (error code ' . $file['error'] . ')']);
    exit;
}

$maxBytes = 25 * 1024 * 1024; // 25MB
if ($file['size'] > $maxBytes) {
    http_response_code(400);
    echo json_encode(['error' => 'File is larger than 25MB']);
    exit;
}

$origName = $file['name'];
$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

try {
    switch ($ext) {
        case 'md':
        case 'markdown':
        case 'txt':
            // Markdown/plain-text parsing already lives client-side
            // (markdownToBlocks in editor.js) — hand the raw text back
            // and let the editor parse it the same way a saved article is.
            echo json_encode([
                'kind' => 'markdown',
                'raw' => file_get_contents($file['tmp_name']),
                'title' => pathinfo($origName, PATHINFO_FILENAME),
            ]);
            break;

        case 'html':
        case 'htm':
            require_once __DIR__ . '/../includes/HtmlImporter.php';
            $importer = new \SC\HtmlImporter();
            $result = $importer->import(file_get_contents($file['tmp_name']));
            echo json_encode([
                'kind' => 'blocks',
                'blocks' => $result['blocks'],
                'title' => pathinfo($origName, PATHINFO_FILENAME),
            ]);
            break;

        case 'docx':
            require_once __DIR__ . '/../includes/DocxImporter.php';
            $importer = new \SC\DocxImporter();
            $result = $importer->import($file['tmp_name']);
            echo json_encode([
                'kind' => 'blocks',
                'blocks' => $result['blocks'],
                'title' => pathinfo($origName, PATHINFO_FILENAME),
            ]);
            break;

        case 'pdf':
            require_once __DIR__ . '/../vendor/autoload.php';
            require_once __DIR__ . '/../includes/PdfImporter.php';
            $importer = new \SC\PdfImporter();
            $result = $importer->import($file['tmp_name']);
            echo json_encode([
                'kind' => 'blocks',
                'blocks' => $result['blocks'],
                'title' => pathinfo($origName, PATHINFO_FILENAME),
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Unsupported file type: .' . $ext . ' (use .md, .html, .docx, or .pdf)']);
    }
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Import failed: ' . $e->getMessage()]);
}
