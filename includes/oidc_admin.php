<?php
/**
 * Dashboard (admin/) sign-in through the Short Circuit identity provider.
 *
 * - No database tables or columns are added.
 * - The provider only PROVES who the person is (verified e-mail). It never creates a dashboard account and never
 *   grants roles: the e-mail must already belong to a CMS admin login (admin_users.email, or the e-mail of the
 *   `users` row linked to it through legacy_admin_id), that login must be active, and the linked person must still
 *   hold the admin.access permission. Everything after sign-in (roles, permissions, audit) is the normal dashboard.
 * - Password login stays available. Switch this off with OIDC_ADMIN_LOGIN=0.
 */
require_once __DIR__ . '/oidc.php';
require_once __DIR__ . '/admin_audit.php';

function oidcAdminEnabled(): bool
{
    return oidcEnabled() && oidcSetting('OIDC_ADMIN_LOGIN', '1') !== '0';
}

/**
 * Find the CMS admin login that belongs to the provider identity and check it may sign in.
 * @return array{ok:bool,error:string,detail:string,admin?:array,linked_id?:int}
 */
function oidcAdminSignIn(array $id, array $cfg): array
{
    $fail = function (string $detail, string $msg = 'This Short Circuit account is not linked to a dashboard login. Ask a Super Admin to add your e-mail to your CMS account.') {
        $ip = function_exists('adminAuditClientIp') ? adminAuditClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
        adminThrottleHit('admin-oidc-ip', $ip, 30, 900);
        adminAuditLog('login_fail', 'guest', 'Failed dashboard OIDC sign-in: ' . $detail);
        return ['ok' => false, 'error' => $msg, 'detail' => $detail];
    };

    $email = $id['email'];
    if ($email === '' || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return $fail('no valid e-mail', 'The provider did not share a valid e-mail address. Is the email scope allowed for this client?');
    }
    if ($id['email_verified'] === false) {
        return $fail('e-mail not verified at provider', 'Your e-mail address is not verified at the provider yet.');
    }
    $domain = strtolower(substr(strrchr($email, '@'), 1));
    if ($cfg['domains'] && !in_array($domain, $cfg['domains'], true)) {
        return $fail('domain not allowed', 'Sign-in with this e-mail domain is not allowed on this site.');
    }

    ensureAdminUsersSchema();
    $pdo = db();

    // 1) CMS login whose own e-mail matches.
    $st = $pdo->prepare('SELECT id, username, name, email, is_active, email_verified_at FROM admin_users WHERE LOWER(email) = ?');
    $st->execute([$email]);
    $rows = $st->fetchAll();
    if (count($rows) > 1) return $fail('more than one CMS login uses this e-mail', 'More than one dashboard login uses this e-mail. Ask a Super Admin to fix it.');

    $admin = $rows[0] ?? null;

    // 2) Otherwise the public account with this e-mail that is linked to a CMS login.
    if (!$admin) {
        $st = $pdo->prepare('SELECT legacy_admin_id FROM users WHERE email = ? AND legacy_admin_id IS NOT NULL LIMIT 1');
        try { $st->execute([$email]); } catch (Throwable $e) { return $fail('users.legacy_admin_id missing'); }
        $lid = (int)($st->fetchColumn() ?: 0);
        if ($lid > 0) {
            $st = $pdo->prepare('SELECT id, username, name, email, is_active, email_verified_at FROM admin_users WHERE id = ?');
            $st->execute([$lid]);
            $admin = $st->fetch() ?: null;
        }
    }
    if (!$admin) return $fail('no CMS login for this e-mail');

    if (empty($admin['is_active'])) {
        return $fail('deactivated CMS login', 'This admin account has been deactivated.');
    }
    // The provider has verified the e-mail; if it did not say so explicitly, the CMS confirmation must already exist.
    if (empty($admin['email_verified_at']) && $id['email_verified'] !== true) {
        return $fail('unconfirmed CMS login', 'This account must confirm the one-time link sent to its email before opening the dashboard.');
    }

    $linked = adminLinkedUser($admin);
    if (!$linked || !userCan((int)$linked['id'], 'admin.access')) {
        return $fail('no admin.access', 'This account does not have dashboard access. Ask a Super Admin to give it a staff role.');
    }
    return ['ok' => true, 'error' => '', 'detail' => '', 'admin' => $admin, 'linked_id' => (int)$linked['id']];
}

/** Same session the password login builds, plus a marker so logout can also end the provider session. */
function oidcAdminStartSession(array $admin, int $linkedUserId, ?string $idToken): void
{
    session_regenerate_id(true);
    $_SESSION['admin'] = [
        'user_id'  => $linkedUserId,
        'id'       => (int)$admin['id'],
        'username' => $admin['username'],
        'name'     => $admin['name'] ?? '',
        'email'    => $admin['email'] ?? '',
    ];
    $_SESSION['admin_oidc'] = true;
    if ($idToken) $_SESSION['admin_oidc_id_token'] = $idToken;

    $ip = function_exists('adminAuditClientIp') ? adminAuditClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    adminThrottleClear('admin-login-user', (string)$admin['username']);
    adminThrottleClear('admin-oidc-ip', $ip);
    adminAuditLog('login_success', (string)$admin['username'], 'Admin signed in with the Short Circuit account (OIDC)');
}
