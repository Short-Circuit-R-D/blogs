<?php
/**
 * One-time removal of the old CMS Staff system. Command line only.
 *   php db/remove_cms_staff.php                          check only, changes nothing
 *   php db/remove_cms_staff.php --apply                  move passwords, drop admin_users, delete old files
 *   php db/remove_cms_staff.php --super=you@domain.com   give an existing user Super Admin first
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/permissions.php';

$pdo = db();
$root = dirname(__DIR__);
$apply = in_array('--apply', $argv, true);
$opt = getopt('', ['super:']);
// getopt stops at the first non-option, so read --super= directly as well.
foreach ($argv as $a) if (strpos($a, '--super=') === 0) $opt['super'] = substr($a, 8);

$has = function (string $table, ?string $col = null) use ($pdo): bool {
    $sql = 'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?';
    $args = [$table];
    if ($col !== null) { $sql .= ' AND COLUMN_NAME = ?'; $args[] = $col; }
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return (int)$st->fetchColumn() > 0;
};

if (!empty($opt['super'])) {
    $st = $pdo->prepare('SELECT id FROM users WHERE email = ? AND is_active = 1');
    $st->execute([$opt['super']]);
    $uid = (int)$st->fetchColumn();
    if (!$uid) exit("No active user with that email. Create the account first.\n");
    $pdo->prepare("INSERT IGNORE INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug = 'super_admin'")->execute([$uid]);
    echo "Super Admin given to {$opt['super']}.\n";
}

// Old logins that are linked to a user: what moves to the user row.
$moves = [];
if ($has('admin_users') && $has('users', 'legacy_admin_id')) {
    $rows = $pdo->query('SELECT u.id, u.email, u.password_hash AS user_pw, a.username, a.email AS admin_email, a.password_hash AS admin_pw, a.is_active
                         FROM users u JOIN admin_users a ON a.id = u.legacy_admin_id')->fetchAll();
    $taken = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
    foreach ($rows as $r) {
        $email = $r['email'];
        if (substr($email, -8) === '.invalid' && filter_var((string)$r['admin_email'], FILTER_VALIDATE_EMAIL)
            && substr((string)$r['admin_email'], -8) !== '.invalid') {
            $taken->execute([$r['admin_email']]);
            if (!(int)$taken->fetchColumn()) $email = $r['admin_email'];
        }
        // A placeholder account was never used on the public site, so the CMS password is the one the person knows.
        $unused = substr($r['email'], -8) === '.invalid' || (string)$r['user_pw'] === '';
        $pw = $unused && $r['is_active'] ? $r['admin_pw'] : null;
        $moves[] = ['id' => (int)$r['id'], 'username' => $r['username'], 'email' => $email, 'pw' => $pw];
        echo "Old login '{$r['username']}' -> signs in as {$email}" . ($pw ? ' (keeps the old CMS password)' : '') . "\n";
    }
}

// Old logins with no user row yet (never signed in): attach by email, or create the user.
if ($has('admin_users') && $has('users', 'legacy_admin_id')) {
    $rows = $pdo->query('SELECT a.* FROM admin_users a LEFT JOIN users u ON u.legacy_admin_id = a.id WHERE u.id IS NULL')->fetchAll();
    $find = $pdo->prepare('SELECT id, email, password_hash FROM users WHERE email = ?');
    foreach ($rows as $a) {
        $email = trim((string)($a['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $email = 'admin-' . (int)$a['id'] . '@admin.invalid';
        $find->execute([$email]);
        $u = $find->fetch();
        $active = !empty($a['is_active']);
        $moves[] = ['id' => $u ? (int)$u['id'] : null, 'username' => $a['username'], 'email' => $u ? $u['email'] : $email,
                    'pw' => $active && (!$u || (string)$u['password_hash'] === '') ? $a['password_hash'] : null,
                    'name' => trim((string)($a['name'] ?? '')) ?: $a['username'], 'active' => $active ? 1 : 0];
        echo "Old login '{$a['username']}' -> " . ($u ? 'attached to existing user ' : 'NEW user (no role yet) ') . $email . "\n";
    }
}

// Lock-out guard: someone must still be able to get in as Super Admin.
$supers = $pdo->query("SELECT u.id, u.email, u.password_hash, u.role FROM users u
                       JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
                       WHERE r.slug = 'super_admin' AND u.is_active = 1")->fetchAll();
$ok = [];
foreach ($supers as $s) {
    $email = $s['email'];
    $pw = $s['password_hash'];
    foreach ($moves as $m) if ($m['id'] === (int)$s['id']) { $email = $m['email']; $pw = $m['pw'] ?: $pw; }
    echo "Super Admin: {$email}" . ($pw ? ' (has a password)' : ' (no password: company sign-in only)') . "\n";
    if (substr($email, -8) !== '.invalid') $ok[] = $email;
}
if (!$ok && !in_array('--force', $argv, true)) {
    exit("\nSTOPPED, nothing was removed: no active Super Admin has a real email.\n"
       . "Create your account (or pick an existing one) and run with --super=you@domain.com\n"
       . "(--force skips this check, for a local test copy only.)\n");
}
if (!$apply) exit("\nCheck only. Back up the database, then run again with --apply\n");

if ($has('admin_users')) {
    $file = $root . '/storage/admin_users_backup_' . date('Ymd_His') . '.json';
    $data = json_encode($pdo->query('SELECT * FROM admin_users')->fetchAll(PDO::FETCH_ASSOC), JSON_PRETTY_PRINT);
    if (file_put_contents($file, $data) === false) exit("Cannot write a backup into storage/. Nothing was removed.\n");
    echo "Backup: {$file}\n";
}
if (!$has('users', 'reset_token_hash')) $pdo->exec('ALTER TABLE users ADD COLUMN reset_token_hash VARCHAR(64) DEFAULT NULL');
if (!$has('users', 'reset_expires_at')) $pdo->exec('ALTER TABLE users ADD COLUMN reset_expires_at DATETIME DEFAULT NULL');

$up = $pdo->prepare('UPDATE users SET email = ?, password_hash = COALESCE(?, password_hash) WHERE id = ?');
$un = $pdo->prepare("UPDATE IGNORE users SET username = ? WHERE id = ? AND (username IS NULL OR username = '')");
$add = $pdo->prepare("INSERT INTO users (name, email, role, is_active, password_hash, is_subscribed, unsubscribe_token) VALUES (?,?,'client',?,?,0,?)");
$client = $pdo->prepare("INSERT IGNORE INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug = 'client'");
foreach ($moves as $m) {
    if ($m['id'] === null) {
        $add->execute([$m['name'], $m['email'], $m['active'], $m['pw'], bin2hex(random_bytes(24))]);
        $m['id'] = (int)$pdo->lastInsertId();
        $client->execute([$m['id']]);
    }
    $up->execute([$m['email'], $m['pw'], $m['id']]);
    $un->execute([$m['username'], $m['id']]); // the old username keeps working on the login page
}

if ($has('users', 'legacy_admin_id')) $pdo->exec('ALTER TABLE users DROP COLUMN legacy_admin_id');
$pdo->exec('DROP TABLE IF EXISTS admin_users');
echo "Database cleaned.\n";

foreach (['admin/admins.php', 'admin/admin_edit.php', 'admin/admin_delete.php', 'admin/admin_resend.php', 'admin/confirm.php',
          'admin/forgot.php', 'admin/reset.php', 'admin/oidc_login.php', 'includes/oidc_admin.php',
          'db/migration_011_admin_users_profile.sql', 'db/migration_012_admin_invite.sql',
          'db/migration_028_admin_password_reset.sql', 'INSTALL-OIDC-ADMIN.md'] as $f) {
    if (is_file("$root/$f")) echo (@unlink("$root/$f") ? 'Deleted ' : 'COULD NOT DELETE ') . $f . "\n";
}
echo "Done.\n";
