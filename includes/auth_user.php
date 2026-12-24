<?php
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/i18n.php';

require_once __DIR__ . '/session.php';
initSiteLang();

/** The logged-in site user (subscriber account), distinct from admin sessions. */
function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

function requireUserLogin(): void
{
    if (!currentUser()) {
        $_SESSION['post_login_redirect'] = $_SERVER['REQUEST_URI'] ?? 'index.php';
        redirect('login.php');
    }
}

/** Full, fresh row from `users` for the logged-in account (role, is_preapproved, etc.) — session only carries id/name/email. */
function currentUserFull(): ?array
{
    $u = currentUser();
    if (!$u) return null;
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$u['id']]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Require a public sign-in AND that the signed-in account holds $slug in the permission engine
 * (roles + per-person allow/deny overrides; see includes/permissions.php). Returns the full `users` row.
 * Always evaluated for the PUBLIC session user, never for a dashboard session that happens to share the browser.
 */
function requireUserCan(string $slug): array
{
    requireUserLogin();
    $full = currentUserFull();
    if (!$full || empty($full['is_active'])) {
        redirect('logout.php');
    }
    if (!userCan((int)$full['id'], $slug)) {
        http_response_code(403);
        die('Your account does not currently have permission to do this. Contact a Short Circuit admin if you believe this is wrong.');
    }
    return $full;
}

/** Non-redirecting check for the signed-in public visitor (false when nobody is signed in). */
function publicCan(string $slug): bool
{
    $id = publicUserId();
    return $id !== null && userCan($id, $slug);
}

/** Name of the most powerful role the person holds (for "decided by" labels). */
function userPrimaryRoleName(int $userId): string
{
    $eff = permEffective($userId);
    return !empty($eff['roles']) ? (string)$eff['roles'][0]['name'] : 'Member';
}

/** Dashboard setting community.topics_enabled: Community pages, links, forms and the topics sitemap. */
function communityTopicsEnabled(): bool
{
    return settingBool('community.topics_enabled', true);
}

/** Dashboard setting community.articles_enabled: the public "write an article" form and its links. */
function communityArticlesEnabled(): bool
{
    return settingBool('community.articles_enabled', true);
}

function communityNotFound(): void
{
    http_response_code(404);
    header('X-Robots-Tag: noindex');
    die('Page not found.');
}

function requireCommunityTopics(): void
{
    if (!communityTopicsEnabled()) communityNotFound();
}

function requireCommunityArticles(): void
{
    if (!communityArticlesEnabled()) communityNotFound();
}

/**
 * LEGACY (users.role + role_permissions). No page uses it after update 5; it is removed with the cleanup migration (B8).
 * Require login AND that the account's role currently has $permission on (per the admin cpanel).
 */
function requirePermission(string $permission): array
{
    requireUserLogin();
    $full = currentUserFull();
    if (!$full || empty($full['is_active'])) {
        redirect('logout.php');
    }
    if (!roleCan($full['role'], $permission)) {
        http_response_code(403);
        die('Your account role does not currently have this permission. Contact a Short Circuit admin if you believe this is wrong.');
    }
    return $full;
}

/** Shared CSRF helpers (same pattern as includes/auth.php, same $_SESSION). */
function userCsrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function userCsrfCheck(): void
{
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf']) || !hash_equals((string)$_SESSION['csrf'], $token)) {
        http_response_code(400);
        die('Invalid or expired form submission. Go back and try again.');
    }
}

function startUserSession(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'    => (int)$user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
    ];
}

function isScEmployee(?array $user = null): bool
{
    $user = $user ?? currentUserFull();
    return $user && ($user['role'] ?? '') === 'employee';
}
