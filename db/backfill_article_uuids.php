<?php
/**
 * Give every existing article a UUID (v4).
 * Run once after migration_017_article_uuid.sql:   php db/backfill_article_uuids.php
 * Safe to run again: it only touches rows whose uuid is still NULL and never
 * changes a UUID that already exists.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

require_once __DIR__ . '/../includes/functions.php';

$pdo = db();
if (!$pdo->query("SHOW COLUMNS FROM articles LIKE 'uuid'")->fetch()) {
    fwrite(STDERR, "articles.uuid does not exist yet. Run db/migration_017_article_uuid.sql first.\n");
    exit(1);
}

$ids = $pdo->query('SELECT id FROM articles WHERE uuid IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$update = $pdo->prepare('UPDATE articles SET uuid = ? WHERE id = ? AND uuid IS NULL');
$done = 0;

foreach ($ids as $id) {
    for ($try = 1; $try <= 5; $try++) {
        try {
            $update->execute([newUuidV4(), (int)$id]);
            $done += $update->rowCount();
            break;
        } catch (PDOException $e) {
            // 23000 = duplicate key (a UUID clash is astronomically unlikely, but retry cleanly).
            if ($e->getCode() !== '23000' || $try === 5) {
                fwrite(STDERR, "Article {$id}: " . $e->getMessage() . "\n");
                exit(1);
            }
        }
    }
}

$missing = (int)$pdo->query('SELECT COUNT(*) FROM articles WHERE uuid IS NULL')->fetchColumn();
$dupes = (int)$pdo->query('SELECT COUNT(*) FROM (SELECT uuid FROM articles WHERE uuid IS NOT NULL GROUP BY uuid HAVING COUNT(*) > 1) d')->fetchColumn();
echo "Backfilled: {$done}\nStill NULL: {$missing}\nDuplicate UUIDs: {$dupes}\n";
exit(($missing === 0 && $dupes === 0) ? 0 : 1);
