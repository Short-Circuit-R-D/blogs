<?php
/**
 * Permission engine. Code only ever asks "may this person do X?" (can / requireCan); roles are bundles of permissions.
 *
 *   effective = permissions of ALL the person's roles  + their (unexpired) "allow" overrides  - their (unexpired) "deny" overrides
 *   Super Admin (a role with is_superuser = 1) bypasses everything. Deactivated accounts have nothing. Unknown permission = no.
 *
 * Results are cached for one request; call permResetCache() after changing roles / grants / overrides.
 */
require_once __DIR__ . '/functions.php';

function &permStore(): array
{
    static $s = [];
    return $s;
}

function permResetCache(): void
{
    $s =& permStore();
    $s = [];
}

/** Every permission slug that exists in the database (typos in code are denied, not silently allowed). */
function permKnownSlugs(): array
{
    $s =& permStore();
    if (!isset($s['known'])) {
        $s['known'] = [];
        try {
            foreach (db()->query('SELECT slug FROM permissions')->fetchAll(PDO::FETCH_COLUMN) as $slug) $s['known'][$slug] = true;
        } catch (Throwable $e) { /* leave empty: everything denied */ }
    }
    return $s['known'];
}

/**
 * @return array{user_id:int, active:bool, super:bool, roles:array, perms:array<string,bool>}
 */
function permEffective(int $userId): array
{
    $s =& permStore();
    if (isset($s['eff'][$userId])) return $s['eff'][$userId];

    $out = ['user_id' => $userId, 'active' => false, 'super' => false, 'roles' => [], 'perms' => []];
    $pdo = db();

    $st = $pdo->prepare('SELECT is_active FROM users WHERE id = ?');
    $st->execute([$userId]);
    $row = $st->fetch();
    if (!$row || !(int)$row['is_active']) {
        return $s['eff'][$userId] = $out;
    }
    $out['active'] = true;

    $st = $pdo->prepare('SELECT r.* FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.level DESC, r.id');
    $st->execute([$userId]);
    $out['roles'] = $st->fetchAll();
    foreach ($out['roles'] as $r) {
        if ((int)$r['is_superuser'] === 1) $out['super'] = true;
    }

    if ($out['super']) {
        foreach (array_keys(permKnownSlugs()) as $slug) $out['perms'][$slug] = true;
        return $s['eff'][$userId] = $out;
    }

    $st = $pdo->prepare(
        'SELECT DISTINCT p.slug FROM user_roles ur
           JOIN role_grants g ON g.role_id = ur.role_id
           JOIN permissions p ON p.id = g.permission_id
          WHERE ur.user_id = ?'
    );
    $st->execute([$userId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $slug) $out['perms'][$slug] = true;

    $st = $pdo->prepare(
        'SELECT p.slug, o.effect FROM user_overrides o JOIN permissions p ON p.id = o.permission_id
          WHERE o.user_id = ? AND (o.expires_at IS NULL OR o.expires_at > NOW())'
    );
    $st->execute([$userId]);
    $overrides = $st->fetchAll();
    foreach ($overrides as $o) { if ($o['effect'] === 'allow') $out['perms'][$o['slug']] = true; }
    foreach ($overrides as $o) { if ($o['effect'] === 'deny')  unset($out['perms'][$o['slug']]); }   // deny always wins

    return $s['eff'][$userId] = $out;
}

function userCan(int $userId, string $slug): bool
{
    if ($userId <= 0) return false;
    if (!isset(permKnownSlugs()[$slug])) return false;
    $eff = permEffective($userId);
    return $eff['active'] && ($eff['super'] || isset($eff['perms'][$slug]));
}

/** The users.id of whoever is signed in to the public site (null = nobody). */
function publicUserId(): ?int
{
    $id = $_SESSION['user']['id'] ?? null;
    return $id ? (int)$id : null;
}

/**
 * The users.id that can() acts as. A dashboard (admin) session always wins; an admin session that has no linked user
 * yet resolves to nobody (it never falls back to a public account). Without an admin session, the public sign-in is used.
 * Public pages that act on behalf of the signed-in visitor should still ask userCan(publicUserId(), ...) explicitly,
 * so a browser that holds both sessions can never mix the two identities.
 */
function currentUserId(): ?int
{
    if (!empty($_SESSION['admin'])) {
        $id = $_SESSION['admin']['user_id'] ?? null;
        return $id ? (int)$id : null;
    }
    return publicUserId();
}

function can(string $slug): bool
{
    $uid = currentUserId();
    return $uid !== null && userCan($uid, $slug);
}

function permDeny(string $slug): void
{
    try {
        if (function_exists('adminAuditLog')) {
            adminAuditLog('permission_denied', (string)($_SESSION['admin']['username'] ?? 'guest'), 'Missing permission ' . $slug);
        }
    } catch (Throwable $e) { /* never block the 403 */ }
    http_response_code(403);
    $home = function_exists('appUrl') ? appUrl('admin/dashboard.php') : '/';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="robots" content="noindex"><title>No access</title></head>'
       . '<body style="font-family:system-ui,sans-serif;max-width:560px;margin:12vh auto;padding:0 20px;color:#222;">'
       . '<h1 style="margin-bottom:6px;">You do not have access to this</h1>'
       . '<p>Your account is missing the permission <code>' . htmlspecialchars($slug, ENT_QUOTES, 'UTF-8') . '</code>. '
       . 'Ask a Super Admin if you think you should have it.</p>'
       . '<p><a href="' . htmlspecialchars($home, ENT_QUOTES, 'UTF-8') . '">&larr; Back to the dashboard</a></p></body></html>';
    exit;
}

/** Page guard: signed in AND holds the permission. */
function requireCan(string $slug): void
{
    $uid = currentUserId();
    if ($uid === null) redirect('login.php');
    if (!userCan($uid, $slug)) permDeny($slug);
}

/** Own / any scope: base 'articles.update' means articles.update_any, or articles.update_own on your own item. */
function requireCanOwnOrAny(string $base, ?int $ownerUserId): void
{
    $uid = currentUserId();
    if ($uid === null) redirect('login.php');
    if (userCan($uid, $base . '_any')) return;
    if ($ownerUserId !== null && $ownerUserId === $uid && userCan($uid, $base . '_own')) return;
    permDeny($base . '_any');
}

/** Can $uid do $base on an item owned by $ownerUserId (non-redirecting version of the above). */
function userCanOwnOrAny(int $uid, string $base, ?int $ownerUserId): bool
{
    return userCan($uid, $base . '_any') || ($ownerUserId !== null && $ownerUserId === $uid && userCan($uid, $base . '_own'));
}

/**
 * The `users` row that a CMS login (admin_users) acts as. Created on first login if the merge never made one;
 * a brand-new link gets NO staff role, so it has no dashboard access until a Super Admin assigns one.
 */
function adminLinkedUser(array $adminRow): ?array
{
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM users WHERE legacy_admin_id = ?');
    $st->execute([(int)$adminRow['id']]);
    $u = $st->fetch();
    if ($u) return $u;

    $email = trim((string)($adminRow['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = 'admin-' . (int)$adminRow['id'] . '@admin.invalid';
    $chk = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $chk->execute([$email]);
    if ($chk->fetch()) $email = 'admin-' . (int)$adminRow['id'] . '@admin.invalid';

    $name = trim((string)($adminRow['name'] ?? '')) ?: (string)$adminRow['username'];
    $ins = $pdo->prepare(
        "INSERT INTO users (name, email, role, is_active, password_hash, is_subscribed, unsubscribe_token, username, legacy_admin_id)
         VALUES (?,?, 'client', 1, NULL, 0, ?, ?, ?)"
    );
    foreach ([substr((string)$adminRow['username'], 0, 190), null] as $uname) {   // second try without a username if it is taken
        try {
            $ins->execute([$name, $email, bin2hex(random_bytes(24)), $uname, (int)$adminRow['id']]);
            break;
        } catch (Throwable $e) {
            if ($uname === null) return null;
        }
    }
    $st->execute([(int)$adminRow['id']]);
    return $st->fetch() ?: null;
}
