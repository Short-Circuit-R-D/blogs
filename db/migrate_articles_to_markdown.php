<?php
/** Run once after migration_014_article_markdown.sql: php db/migrate_articles_to_markdown.php */
require_once __DIR__ . '/../includes/functions.php';

$dir = __DIR__ . '/../art/articles';
if (!is_dir($dir)) mkdir($dir, 0775, true);
$articles = db()->query('SELECT * FROM articles ORDER BY id')->fetchAll();
$update = db()->prepare('UPDATE articles SET markdown_path = ? WHERE id = ?');
foreach ($articles as $article) {
    $file = slugify((string)$article['slug']) . '-' . (int)$article['id'] . '.md';
    $parts = ['# ' . $article['title'], $article['intro']];
    foreach ([['Why it matters', 'why_text'], ['Physical mechanism', 'physical_text'], ['Physiological impact', 'physio_text'], ['Psychological impact', 'psycho_text']] as [$heading, $field]) if (!empty($article[$field])) $parts[] = '## ' . $heading . "\n\n" . $article[$field];
    if (!empty($article['formula_text'])) $parts[] = "```\n" . $article['formula_text'] . "\n```" . (!empty($article['formula_note']) ? "\n\n" . $article['formula_note'] : '');
    $rangeStmt = db()->prepare('SELECT stage_label, environment_label, range_text, notes FROM article_ranges WHERE article_id = ? ORDER BY sort_order, id');
    $rangeStmt->execute([$article['id']]);
    $ranges = $rangeStmt->fetchAll();
    if ($ranges) {
        $rows = ['## Recommended ranges', '| Stage | Environment | Recommended range | Notes |', '| --- | --- | --- | --- |'];
        foreach ($ranges as $range) $rows[] = '| ' . str_replace('|', '\\|', $range['stage_label']) . ' | ' . str_replace('|', '\\|', $range['environment_label']) . ' | ' . str_replace('|', '\\|', $range['range_text']) . ' | ' . str_replace('|', '\\|', $range['notes'] ?? '') . ' |';
        $parts[] = implode("\n", $rows);
    }
    if (!empty($article['simulator_url'])) $parts[] = '## Test it live' . "\n\n" . '[' . ($article['simulator_label'] ?: 'Open the full live simulator') . '](' . $article['simulator_url'] . ')';
    file_put_contents($dir . DIRECTORY_SEPARATOR . $file, implode("\n\n", $parts) . "\n", LOCK_EX);
    $update->execute(['art/articles/' . $file, $article['id']]);
    echo "Migrated {$article['slug']}\n";
}
