<?php
/**
 * Idempotent PHP seeder for the Designer role.
 *
 * Usage (CLI):
 *   php db/seed_designer_role.php
 *
 * What it does:
 *   1. Ensures the granular permission `articles.manage_images` exists.
 *   2. Creates (or updates) the `designer` role with limited dashboard access:
 *      - admin.access           (open the dashboard)
 *      - articles.view_any      (view all articles and their Live/Hidden state)
 *      - articles.manage_images (upload main image & article cover ONLY)
 *      Explicitly does NOT grant edit text, publish/unpublish, reorder, or delete.
 *   3. Ensures `admin` and `editor` also hold `articles.manage_images` so they
 *      keep access to admin/article_images.php.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this seeder from the command line: php db/seed_designer_role.php');
}

require_once __DIR__ . '/../includes/functions.php';

$pdo = db();
$pdo->beginTransaction();

try {
    // 1. Ensure permission `articles.manage_images` exists.
    $pdo->prepare(
        "INSERT INTO permissions (slug, label, group_name, is_sensitive, sort_order)
         VALUES ('articles.manage_images', 'Upload article main image and cover', 'Articles', 0, 19)
         ON DUPLICATE KEY UPDATE
           label = VALUES(label),
           group_name = VALUES(group_name)"
    )->execute();

    // 2. Create or update the `designer` role.
    $pdo->prepare(
        "INSERT INTO roles (slug, name, description, level, is_system, is_superuser, created_by)
         VALUES (
           'designer',
           'Designer',
           'Views all articles and their Live/Hidden status, and uploads main & cover images only. Cannot edit text, change status, or delete articles.',
           50,
           0,
           0,
           NULL
         )
         ON DUPLICATE KEY UPDATE
           name = VALUES(name),
           description = VALUES(description)"
    )->execute();

    $roleIdStmt = $pdo->prepare('SELECT id FROM roles WHERE slug = ?');
    $roleIdStmt->execute(['designer']);
    $designerRoleId = (int)$roleIdStmt->fetchColumn();

    if (!$designerRoleId) {
        throw new RuntimeException('Failed to resolve designer role ID.');
    }

    // Desired exact permissions for Designer.
    $desired = ['admin.access', 'articles.view_any', 'articles.manage_images'];
    $in = implode(',', array_fill(0, count($desired), '?'));
    $permStmt = $pdo->prepare("SELECT id, slug FROM permissions WHERE slug IN ($in)");
    $permStmt->execute($desired);
    $permRows = $permStmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($permRows) !== count($desired)) {
        $found = array_column($permRows, 'slug');
        $missing = array_diff($desired, $found);
        throw new RuntimeException('Missing required permission(s): ' . implode(', ', $missing));
    }

    // Sync grants strictly so Designer never ends up with extra permissions.
    $permIds = array_map(fn($r) => (int)$r['id'], $permRows);
    $delIn = implode(',', array_fill(0, count($permIds), '?'));
    $pdo->prepare("DELETE FROM role_grants WHERE role_id = ? AND permission_id NOT IN ($delIn)")
        ->execute(array_merge([$designerRoleId], $permIds));

    $ins = $pdo->prepare('INSERT IGNORE INTO role_grants (role_id, permission_id, granted_by) VALUES (?, ?, NULL)');
    foreach ($permIds as $pid) {
        $ins->execute([$designerRoleId, $pid]);
    }

    // 3. Grant `articles.manage_images` to `admin` and `editor` as well.
    $pdo->exec(
        "INSERT IGNORE INTO role_grants (role_id, permission_id)
         SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'articles.manage_images'
          WHERE r.slug IN ('admin', 'editor')"
    );

    $pdo->commit();
    echo "Designer role seeded successfully (role_id={$designerRoleId}).\n";
    echo "Permissions granted: " . implode(', ', $desired) . "\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Seeder failed: " . $e->getMessage() . "\n");
    exit(1);
}
