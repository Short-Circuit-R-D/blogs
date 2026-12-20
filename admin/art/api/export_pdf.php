<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cms.php';
sc_require_editor_access();
sc_require_csrf();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);

if (!is_array($payload) || empty($payload['blocks'])) {
    http_response_code(400);
    echo json_encode(['error' => 'No article content supplied']);
    exit;
}

// Keep dependency failures as JSON so the browser never saves an HTML/PHP
// error page with a .pdf extension (which produces "Failed to load PDF").
if (!is_file(__DIR__ . '/../vendor/autoload.php')) {
    http_response_code(500);
    echo json_encode(['error' => 'PDF export is not installed. Run composer install on the server.']);
    exit;
}

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/PdfBuilder.php';

use SC\PdfBuilder;

$blocks = $payload['blocks'];
$title = trim($payload['title'] ?? 'Article');
$direction = ($payload['direction'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr';
$filename = trim($payload['filename'] ?? '');
$filename = $filename !== '' ? preg_replace('/[^a-zA-Z0-9\-_]/', '-', $filename) : 'article';

// Optional per-block-type typography overrides sent from the "PDF settings"
// panel in the editor — e.g. {"paragraph": {"size": 11, "lineHeight": 1.6}}
$typographyOverrides = is_array($payload['typography'] ?? null) ? $payload['typography'] : [];
$marginOverrides = is_array($payload['margins'] ?? null) ? $payload['margins'] : [];

try {
    $builder = new PdfBuilder([
        'direction' => $direction,
        'typography' => $typographyOverrides,
        'margins' => $marginOverrides,
        'pageFormat' => $payload['pageFormat'] ?? 'A4',
    ]);

    $pdfString = $builder->build($blocks, [
        'title' => $title,
        'direction' => $direction,
        'filename' => $filename . '.pdf',
        'generatedLabel' => date('Y-m-d H:i'),
    ], 'S');

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
    header('Content-Length: ' . strlen($pdfString));
    echo $pdfString;
} catch (\Throwable $e) {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'PDF generation failed: ' . $e->getMessage()]);
}
