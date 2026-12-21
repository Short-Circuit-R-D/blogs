<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/admin_audit.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/rbac_admin.php';

require_once __DIR__ . '/session.php';

function currentAdmin(): ?array
{
    return $_SESSION['admin'] ?? null;
}

function requireLogin(): void
{
    if (!currentAdmin()) {
        adminAuditLog('admin_denied', 'guest', 'Opened an admin URL without a session');
        if (!empty($_SESSION['user'])) {   // signed in, but not staff: don't bounce between login pages
            http_response_code(403);
            die('Your account does not have dashboard access.');
        }
        header('Location: ' . appRootBase() . '/login');
        exit;
    }
    // The CMS login acts as its linked `users` row; link it once for sessions started before the permission engine.
    if (empty($_SESSION['admin']['user_id'])) {
        $st = db()->prepare('SELECT * FROM admin_users WHERE id = ?');
        $st->execute([(int)($_SESSION['admin']['id'] ?? 0)]);
        $row = $st->fetch();
        $lu = $row ? adminLinkedUser($row) : null;
        if (!$lu) { unset($_SESSION['admin']); redirect('login.php'); }
        $_SESSION['admin']['user_id'] = (int)$lu['id'];
    }
    // Every request: the account must still be allowed into the dashboard.
    if (!can('admin.access')) {
        permDeny('admin.access');
    }
    adminAuditCurrentRequest();
}

/** Simple per-session CSRF token for the admin forms. */
function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfCheck(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $token)) {
        http_response_code(400);
        die('Invalid or expired form submission. Go back and try again.');
    }
}
