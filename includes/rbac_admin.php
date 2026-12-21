<?php
/**
 * Roles & permissions management (used by the dashboard screens). Every function checks the actor's own permission
 * and the safety rules itself, so a hand-crafted request can never do more than the screen would allow:
 *
 *  - nobody can grant a permission they do not hold themselves
 *  - nobody can manage a role (or a person) at or above their own level; Super Admin can manage everything
 *  - the last active Super Admin cannot be removed, demoted or deactivated
 *  - nobody changes their own roles or permissions
 *  - every change is written to permission_audit_log
 *
 * All functions return ['ok' => bool, 'error' => ?string, ...extra].
 */
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/settings.php';

function rbacResult(bool $ok, ?string $error = null, array $extra = []): array
{
    return ['ok' => $ok, 'error' => $error] + $extra;
}

/* ------------------------------------------------------------------ reads */

function rbacIsSuper(int $userId): bool
{
    return permEffective($userId)['super'];
}

/** Highest role level the person holds (0 = no roles). */
function rbacLevel(int $userId): int
{
    $max = 0;
    foreach (permEffective($userId)['roles'] as $r) $max = max($max, (int)$r['level']);
    return $max;
}

function rbacRole(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM roles WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function rbacRoleBySlug(string $slug): ?array
{
    $st = db()->prepare('SELECT * FROM roles WHERE slug = ?');
    $st->execute([$slug]);
    return $st->fetch() ?: null;
}

function rbacAllRoles(): array
{
    return db()->query(
        'SELECT r.*,
                (SELECT COUNT(*) FROM user_roles ur WHERE ur.role_id = r.id) AS user_count,
                (SELECT COUNT(*) FROM role_grants g WHERE g.role_id = r.id)  AS grant_count
           FROM roles r ORDER BY r.level DESC, r.id'
    )->fetchAll();
}

function rbacAllPermissions(): array
{
    return db()->query('SELECT id, slug, label, group_name, is_sensitive, sort_order FROM permissions ORDER BY sort_order, id')->fetchAll();
}

/** [role_id => [permission slug => true]] */
function rbacRolePermissionMatrix(): array
{
    $m = [];
    foreach (db()->query('SELECT g.role_id, p.slug FROM role_grants g JOIN permissions p ON p.id = g.permission_id') as $row) {
        $m[(int)$row['role_id']][$row['slug']] = true;
    }
    return $m;
}

function rbacUser(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM users WHERE id = ?');
    $st->execute([$id]);
    $u = $st->fetch();
    if (!$u) return null;
    unset($u['password_hash'], $u['invite_token_hash'], $u['reset_token_hash']);
    return $u;
}

function rbacUserRoleIds(int $userId): array
{
    $st = db()->prepare('SELECT role_id FROM user_roles WHERE user_id = ?');
    $st->execute([$userId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/* ------------------------------------------------------------------ audit */

function rbacAudit(?int $actorId, ?int $targetUserId, ?int $targetRoleId, string $action, ?string $permissionSlug = null, ?string $details = null): void
{
    try {
        $ip = function_exists('adminAuditClientIp') ? adminAuditClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        db()->prepare(
            'INSERT INTO permission_audit_log (actor_user_id, target_user_id, target_role_id, action, permission_slug, details, ip)
             VALUES (?,?,?,?,?,?,?)'
        )->execute([$actorId ?: null, $targetUserId ?: null, $targetRoleId ?: null, substr($action, 0, 40), $permissionSlug, $details, substr($ip, 0, 45)]);
    } catch (Throwable $e) { /* auditing must never break the action itself */ }
}

/* ----------------------------------------------------------------- guards */

/** null = the actor may manage this role; otherwise the reason. */
function rbacGuardRole(int $actorId, array $role): ?string
{
    if (rbacIsSuper($actorId)) return null;
    if ((int)$role['is_superuser'] === 1) return 'Only a Super Admin can manage the Super Admin role.';
    if ((int)$role['level'] >= rbacLevel($actorId)) return 'That role is at or above your own level.';
    return null;
}

/** null = the actor may manage this person (their roles / permissions); yourself is allowed through here. */
function rbacGuardTarget(int $actorId, int $targetId, bool $strict = false): ?string
{
    if ($actorId === $targetId) return null;
    if (rbacIsSuper($actorId)) return null;
    if (rbacIsSuper($targetId)) return 'Only a Super Admin can manage a Super Admin.';
    $t = rbacLevel($targetId);
    $a = rbacLevel($actorId);
    if ($strict ? $t >= $a : $t > $a) return 'That person has a role at or above your own level.';
    return null;
}

/** null = fine; otherwise the reason this person cannot be demoted / deactivated / removed (last Super Admin). */
function rbacGuardUserRemoval(int $actorId, int $targetId): ?string
{
    $eff = permEffective($targetId);
    if (!$eff['super'] || !$eff['active']) return null;
    $st = db()->prepare(
        'SELECT COUNT(DISTINCT ur.user_id) FROM user_roles ur
           JOIN roles r ON r.id = ur.role_id AND r.is_superuser = 1
           JOIN users u ON u.id = ur.user_id AND u.is_active = 1
          WHERE ur.user_id <> ?'
    );
    $st->execute([$targetId]);
    return (int)$st->fetchColumn() === 0 ? 'This is the last active Super Admin. Make someone else a Super Admin first.' : null;
}

/* ------------------------------------------------------------------ roles */

function rbacMaxLevelFor(int $actorId): int
{
    return rbacIsSuper($actorId) ? 99 : max(0, rbacLevel($actorId) - 1);
}

function rbacCreateRole(int $actorId, string $slug, string $name, string $description, int $level, array $permSlugs = []): array
{
    if (!userCan($actorId, 'roles.create')) return rbacResult(false, 'You do not have permission to create roles.');
    $slug = strtolower(trim($slug));
    $name = trim(preg_replace('/\s+/u', ' ', $name));
    $description = trim($description);
    if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $slug)) return rbacResult(false, 'The short name must be 2–40 characters: a–z, 0–9 and _, starting with a letter.');
    if ($name === '' || mb_strlen($name) > 80) return rbacResult(false, 'Give the role a name (up to 80 characters).');
    $max = rbacMaxLevelFor($actorId);
    if ($level < 1 || $level > $max) return rbacResult(false, 'The level must be between 1 and ' . $max . '.');
    if (rbacRoleBySlug($slug)) return rbacResult(false, 'A role with that short name already exists.');
    $st = db()->prepare('SELECT id FROM roles WHERE name = ?');
    $st->execute([$name]);
    if ($st->fetch()) return rbacResult(false, 'A role with that name already exists.');

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO roles (slug, name, description, level, is_system, is_superuser, created_by) VALUES (?,?,?,?,0,0,?)')
            ->execute([$slug, $name, mb_substr($description, 0, 300) ?: null, $level, $actorId]);
        $roleId = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return rbacResult(false, 'Could not create the role.');
    }
    rbacAudit($actorId, null, $roleId, 'role_created', null, $slug . ' (level ' . $level . ')');
    if ($permSlugs) {
        $r = rbacSetRolePermissions($actorId, $roleId, $permSlugs);
        if (!$r['ok']) return rbacResult(true, null, ['role_id' => $roleId, 'warning' => $r['error']]);
    }
    return rbacResult(true, null, ['role_id' => $roleId]);
}

function rbacUpdateRole(int $actorId, int $roleId, string $name, string $description, ?int $level): array
{
    if (!userCan($actorId, 'roles.update')) return rbacResult(false, 'You do not have permission to edit roles.');
    $role = rbacRole($roleId);
    if (!$role) return rbacResult(false, 'Role not found.');
    if ((int)$role['is_superuser'] === 1) return rbacResult(false, 'The Super Admin role cannot be edited.');
    if ($g = rbacGuardRole($actorId, $role)) return rbacResult(false, $g);

    $name = trim(preg_replace('/\s+/u', ' ', $name));
    if ($name === '' || mb_strlen($name) > 80) return rbacResult(false, 'Give the role a name (up to 80 characters).');
    $st = db()->prepare('SELECT id FROM roles WHERE name = ? AND id <> ?');
    $st->execute([$name, $roleId]);
    if ($st->fetch()) return rbacResult(false, 'Another role already has that name.');

    $newLevel = (int)$role['level'];
    if ($level !== null && !(int)$role['is_system'] && $level !== $newLevel) {
        $max = rbacMaxLevelFor($actorId);
        if ($level < 1 || $level > $max) return rbacResult(false, 'The level must be between 1 and ' . $max . '.');
        $newLevel = $level;
    }
    db()->prepare('UPDATE roles SET name = ?, description = ?, level = ? WHERE id = ?')
        ->execute([$name, mb_substr(trim($description), 0, 300) ?: null, $newLevel, $roleId]);
    permResetCache();
    rbacAudit($actorId, null, $roleId, 'role_updated', null, $role['slug']);
    return rbacResult(true);
}

function rbacSetRolePermissions(int $actorId, int $roleId, array $slugs): array
{
    if (!userCan($actorId, 'roles.manage_permissions')) return rbacResult(false, 'You do not have permission to change role permissions.');
    $role = rbacRole($roleId);
    if (!$role) return rbacResult(false, 'Role not found.');
    if ((int)$role['is_superuser'] === 1) return rbacResult(false, 'The Super Admin role always has every permission.');
    if ($g = rbacGuardRole($actorId, $role)) return rbacResult(false, $g);

    $known = [];
    foreach (rbacAllPermissions() as $p) $known[$p['slug']] = (int)$p['id'];
    $want = [];
    foreach ($slugs as $s) {
        $s = (string)$s;
        if (!isset($known[$s])) return rbacResult(false, 'Unknown permission: ' . $s);
        $want[$s] = true;
    }
    $have = rbacRolePermissionMatrix()[$roleId] ?? [];
    $added   = array_values(array_diff(array_keys($want), array_keys($have)));
    $removed = array_values(array_diff(array_keys($have), array_keys($want)));

    foreach ($added as $s) {
        if (!userCan($actorId, $s)) return rbacResult(false, 'You cannot give out "' . $s . '" because you do not hold it yourself.');
    }

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare('INSERT IGNORE INTO role_grants (role_id, permission_id, granted_by) VALUES (?,?,?)');
        foreach ($added as $s) $ins->execute([$roleId, $known[$s], $actorId]);
        $del = $pdo->prepare('DELETE FROM role_grants WHERE role_id = ? AND permission_id = ?');
        foreach ($removed as $s) $del->execute([$roleId, $known[$s]]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return rbacResult(false, 'Could not save the permissions.');
    }
    permResetCache();
    foreach ($added as $s)   rbacAudit($actorId, null, $roleId, 'grant_added', $s, $role['slug']);
    foreach ($removed as $s) rbacAudit($actorId, null, $roleId, 'grant_removed', $s, $role['slug']);
    return rbacResult(true, null, ['added' => $added, 'removed' => $removed]);
}

function rbacDeleteRole(int $actorId, int $roleId): array
{
    if (!userCan($actorId, 'roles.delete')) return rbacResult(false, 'You do not have permission to delete roles.');
    $role = rbacRole($roleId);
    if (!$role) return rbacResult(false, 'Role not found.');
    if ((int)$role['is_system'] || (int)$role['is_superuser']) return rbacResult(false, 'Built-in roles cannot be deleted.');
    if ($g = rbacGuardRole($actorId, $role)) return rbacResult(false, $g);
    $st = db()->prepare('SELECT COUNT(*) FROM user_roles WHERE role_id = ?');
    $st->execute([$roleId]);
    if ((int)$st->fetchColumn() > 0) return rbacResult(false, 'People still hold this role. Move them to another role first.');
    try {
        db()->prepare('DELETE FROM roles WHERE id = ?')->execute([$roleId]);
    } catch (Throwable $e) {
        return rbacResult(false, 'Could not delete the role (it is still in use).');
    }
    permResetCache();
    rbacAudit($actorId, null, null, 'role_deleted', null, $role['slug']);
    return rbacResult(true);
}

/* ------------------------------------------------------------ user roles */

function rbacSetUserRoles(int $actorId, int $targetId, array $roleIds): array
{
    if (!userCan($actorId, 'users.assign_roles')) return rbacResult(false, 'You do not have permission to assign roles.');
    if ($actorId === $targetId) return rbacResult(false, 'You cannot change your own roles.');
    if (!rbacUser($targetId)) return rbacResult(false, 'Person not found.');
    if ($g = rbacGuardTarget($actorId, $targetId, true)) return rbacResult(false, $g);

    $posted = array_values(array_unique(array_map('intval', $roleIds)));
    $all = [];
    foreach (rbacAllRoles() as $r) $all[(int)$r['id']] = $r;
    foreach ($posted as $rid) if (!isset($all[$rid])) return rbacResult(false, 'Unknown role.');

    $current = rbacUserRoleIds($targetId);
    $final = [];
    foreach ($all as $rid => $r) {
        $touchable = rbacGuardRole($actorId, $r) === null;
        $keep = $touchable ? in_array($rid, $posted, true) : in_array($rid, $current, true);   // roles above you stay as they are
        if ($keep) $final[] = $rid;
    }
    if (!$final) {
        $client = rbacRoleBySlug('client');
        if ($client) $final[] = (int)$client['id'];
    }

    $wasSuper = false; $willBeSuper = false;
    foreach ($current as $rid) if (isset($all[$rid]) && (int)$all[$rid]['is_superuser']) $wasSuper = true;
    foreach ($final as $rid)   if (isset($all[$rid]) && (int)$all[$rid]['is_superuser']) $willBeSuper = true;
    if ($wasSuper && !$willBeSuper && ($g = rbacGuardUserRemoval($actorId, $targetId))) return rbacResult(false, $g);

    $added   = array_values(array_diff($final, $current));
    $removed = array_values(array_diff($current, $final));
    if (!$added && !$removed) return rbacResult(true, null, ['added' => [], 'removed' => []]);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $ins = $pdo->prepare('INSERT IGNORE INTO user_roles (user_id, role_id, assigned_by) VALUES (?,?,?)');
        foreach ($added as $rid) $ins->execute([$targetId, $rid, $actorId]);
        $del = $pdo->prepare('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?');
        foreach ($removed as $rid) $del->execute([$targetId, $rid]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        return rbacResult(false, 'Could not save the roles.');
    }
    permResetCache();
    foreach ($added as $rid)   rbacAudit($actorId, $targetId, $rid, 'user_role_added', null, $all[$rid]['slug']);
    foreach ($removed as $rid) rbacAudit($actorId, $targetId, $rid, 'user_role_removed', null, $all[$rid]['slug']);
    return rbacResult(true, null, ['added' => $added, 'removed' => $removed]);
}

/* ------------------------------------------------- per-person overrides */

function rbacSetOverride(int $actorId, int $targetId, string $slug, string $effect, ?string $expiresAt = null, string $reason = ""): array
{
    if (!userCan($actorId, 'users.assign_permissions')) return rbacResult(false, 'You do not have permission to set custom permissions.');
    if ($actorId === $targetId) return rbacResult(false, 'You cannot change your own permissions.');
    if (!rbacUser($targetId)) return rbacResult(false, 'Person not found.');
    if ($g = rbacGuardTarget($actorId, $targetId, true)) return rbacResult(false, $g);
    if (rbacIsSuper($targetId)) return rbacResult(false, 'A Super Admin always has every permission.');
    if (!in_array($effect, ['allow', 'deny'], true)) return rbacResult(false, 'Choose allow or deny.');

    $st = db()->prepare('SELECT id FROM permissions WHERE slug = ?');
    $st->execute([$slug]);
    $pid = $st->fetchColumn();
    if (!$pid) return rbacResult(false, 'Unknown permission.');
    if ($effect === 'allow' && !userCan($actorId, $slug)) {
        return rbacResult(false, 'You cannot give out "' . $slug . '" because you do not hold it yourself.');
    }

    $exp = null;
    if ($expiresAt !== null && trim($expiresAt) !== '') {
        $ts = strtotime(str_replace('T', ' ', trim($expiresAt)));
        if ($ts === false) return rbacResult(false, 'That expiry date is not valid.');
        if ($ts <= time()) return rbacResult(false, 'The expiry must be in the future.');
        $exp = date('Y-m-d H:i:s', $ts);
    }

    db()->prepare(
        'INSERT INTO user_overrides (user_id, permission_id, effect, expires_at, reason, granted_by) VALUES (?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE effect = VALUES(effect), expires_at = VALUES(expires_at), reason = VALUES(reason), granted_by = VALUES(granted_by)'
    )->execute([$targetId, (int)$pid, $effect, $exp, mb_substr(trim($reason), 0, 255) ?: null, $actorId]);
    permResetCache();
    rbacAudit($actorId, $targetId, null, 'override_set', $slug, $effect . ($exp ? ' until ' . $exp : ''));
    return rbacResult(true);
}

function rbacClearOverride(int $actorId, int $targetId, string $slug): array
{
    if (!userCan($actorId, 'users.assign_permissions')) return rbacResult(false, 'You do not have permission to change custom permissions.');
    if ($actorId === $targetId) return rbacResult(false, 'You cannot change your own permissions.');
    if ($g = rbacGuardTarget($actorId, $targetId, true)) return rbacResult(false, $g);
    $st = db()->prepare('SELECT id FROM permissions WHERE slug = ?');
    $st->execute([$slug]);
    $pid = $st->fetchColumn();
    if (!$pid) return rbacResult(false, 'Unknown permission.');
    db()->prepare('DELETE FROM user_overrides WHERE user_id = ? AND permission_id = ?')->execute([$targetId, (int)$pid]);
    permResetCache();
    rbacAudit($actorId, $targetId, null, 'override_cleared', $slug, null);
    return rbacResult(true);
}
