<?php
/**
 * Idempotent CLI runner for migration_032 + Designer role seeder.
 * Usage: php db/apply_upgrade_032.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once __DIR__ . '/../includes/functions.php';

$pdo = db();

function colExists(PDO $pdo, string $table, string $col): bool
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $col]);
    return (int)$st->fetchColumn() > 0;
}

// 1. Homepage settings
$settings = [
    ['home.show_hero',        '1', 'bool', 'Hero & Spotlight section',     'Show the top hero banner, search bar, featured article spotlight, and KPI strip.', 'homepage'],
    ['home.show_latest',      '1', 'bool', 'Featured & Latest Guides',     'Show the featured/latest articles grid on the homepage.',                          'homepage'],
    ['home.show_categories',  '1', 'bool', 'Browse by Category',           'Show the category cards grid on the homepage.',                                    'homepage'],
    ['home.show_standards',   '1', 'bool', 'Lighting Standards Reference', 'Show the dark standards cards band on the homepage.',                              'homepage'],
    ['home.show_terminology', '1', 'bool', 'Terminology Matrix',           'Show the cross-standard terminology table inside the Standards band.',             'homepage'],
    ['home.show_tools',       '1', 'bool', 'Lighting Design Tools',        'Show the tools grid section on the homepage.',                                     'homepage'],
    ['home.show_events',      '1', 'bool', 'Events & Exhibitions',         'Show the events carousel & photo galleries on the homepage.',                      'homepage'],
];
$insSet = $pdo->prepare('INSERT IGNORE INTO site_settings (setting_key, setting_value, value_type, label, description, group_name) VALUES (?,?,?,?,?,?)');
foreach ($settings as $row) $insSet->execute($row);
echo "[OK] Homepage settings ensured.\n";

// 2. Rename client role to user
$pdo->exec("UPDATE roles SET slug = 'user', name = 'User', description = 'Site account: standard user.' WHERE slug = 'client'");

$colType = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'")->fetchColumn();
if (is_string($colType) && str_contains($colType, "'client'")) {
    $pdo->exec("ALTER TABLE users MODIFY role ENUM('user','client','employee','leader','admin') NOT NULL DEFAULT 'user'");
    $pdo->exec("UPDATE users SET role = 'user' WHERE role = 'client'");
    $pdo->exec("ALTER TABLE users MODIFY role ENUM('user','employee','leader','admin') NOT NULL DEFAULT 'user'");
    echo "[OK] users.role enum migrated from 'client' to 'user'.\n";
} else {
    $pdo->exec("UPDATE users SET role = 'user' WHERE role = 'client'");
    echo "[OK] users.role already uses 'user'.\n";
}

$pdo->exec("UPDATE role_permissions SET role = 'user' WHERE role = 'client'");

$pdo->exec('DROP TRIGGER IF EXISTS trg_users_default_role');
$pdo->exec(
    "CREATE TRIGGER trg_users_default_role AFTER INSERT ON users
     FOR EACH ROW
       INSERT IGNORE INTO user_roles (user_id, role_id)
       SELECT NEW.id, r.id FROM roles r WHERE r.slug = IF(NEW.role = 'admin', 'high_board_member', NEW.role)"
);
echo "[OK] roles, role_permissions, and trg_users_default_role updated to 'user'.\n";

// 3. Permissions
$pdo->exec(
    "INSERT IGNORE INTO permissions (slug, label, group_name, is_sensitive, sort_order) VALUES
      ('articles.manage_images', 'Upload article main image and cover',                                        'Articles',  0, 19),
      ('comments.manage',        'Manage comments (hide active comments in articles & community chat)',         'Community', 1, 63)"
);
$pdo->exec("UPDATE permissions SET label = 'Permanently delete any comment (Super Admin enforced)' WHERE slug = 'comments.delete_any'");
$pdo->exec(
    "INSERT IGNORE INTO role_grants (role_id, permission_id)
     SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'comments.manage'
      WHERE r.slug = 'admin'"
);
$pdo->exec(
    "INSERT IGNORE INTO role_grants (role_id, permission_id)
     SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'comments.delete_own'
      WHERE r.slug IN ('user', 'employee', 'leader', 'author', 'reviewer', 'editor', 'admin')"
);
echo "[OK] Permissions ensured.\n";

// 4. Comment soft-delete columns
$acCols = [
    'is_active'      => "TINYINT(1) NOT NULL DEFAULT 1 AFTER body",
    'deleted_by'     => "INT(10) UNSIGNED NULL AFTER is_active",
    'deleted_at'     => "DATETIME NULL AFTER deleted_by",
    'deleted_reason' => "VARCHAR(20) NULL AFTER deleted_at",
];
foreach ($acCols as $col => $def) {
    if (!colExists($pdo, 'article_comments', $col)) {
        $pdo->exec("ALTER TABLE article_comments ADD COLUMN $col $def");
    }
}

$cpCols = [
    'is_active'      => "TINYINT(1) NOT NULL DEFAULT 1 AFTER status",
    'deleted_by'     => "INT(10) UNSIGNED NULL AFTER hidden_at",
    'deleted_reason' => "VARCHAR(20) NULL AFTER deleted_by",
];
foreach ($cpCols as $col => $def) {
    if (!colExists($pdo, 'community_posts', $col)) {
        $pdo->exec("ALTER TABLE community_posts ADD COLUMN $col $def");
    }
}
$pdo->exec("UPDATE community_posts SET is_active = IF(status = 'visible', 1, 0)");
echo "[OK] Soft-delete columns ensured on article_comments and community_posts.\n";

// 5. Bilingual AR/EN columns for articles
$arCols = [
    'title_ar'           => "VARCHAR(160) NULL AFTER title",
    'excerpt_ar'         => "VARCHAR(300) NULL AFTER excerpt",
    'tag_ar'             => "VARCHAR(40) NULL AFTER tag",
    'intro_ar'           => "TEXT NULL AFTER intro",
    'markdown_path_ar'   => "VARCHAR(500) NULL AFTER markdown_path",
    'why_text_ar'        => "TEXT NULL AFTER why_text",
    'physical_text_ar'   => "TEXT NULL AFTER physical_text",
    'physio_text_ar'     => "TEXT NULL AFTER physio_text",
    'psycho_text_ar'     => "TEXT NULL AFTER psycho_text",
    'formula_note_ar'    => "VARCHAR(255) NULL AFTER formula_note",
    'simulator_label_ar' => "VARCHAR(120) NULL AFTER simulator_label",
];
foreach ($arCols as $col => $def) {
    if (!colExists($pdo, 'articles', $col)) {
        $pdo->exec("ALTER TABLE articles ADD COLUMN $col $def");
    }
}
echo "[OK] Arabic columns ensured on articles.\n";

// 6. Run Designer role seeder
require __DIR__ . '/seed_designer_role.php';
