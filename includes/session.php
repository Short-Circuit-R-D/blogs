<?php
/** One session for the whole site: long-lived cookie, and dashboard access derived from the public sign-in. */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/permissions.php';

const SC_SESSION_DAYS = 30; // signed out after this many days without a visit

if (session_status() === PHP_SESSION_NONE) {
    $life = SC_SESSION_DAYS * 86400;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    // Own folder, so other sites on the same server cannot clean our sessions after their shorter lifetime.
    $dir = __DIR__ . '/../storage/sessions';
    if ((is_dir($dir) || @mkdir($dir, 0700, true)) && is_writable($dir)) {
        session_save_path($dir);
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    }
    ini_set('session.gc_maxlifetime', (string)$life);
    ini_set('session.use_strict_mode', '1');
    $cookie = ['path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'];
    session_set_cookie_params(['lifetime' => $life] + $cookie);
    session_start();
    // Sliding expiry: every visit pushes the cookie forward.
    if (!headers_sent() && isset($_COOKIE[session_name()])) {
        setcookie(session_name(), session_id(), ['expires' => time() + $life] + $cookie);
    }
    scSyncAdminSession();
}

/** Give (or take away) the dashboard session according to who is signed in on the public site. */
function scSyncAdminSession(): void
{
    $u = $_SESSION['user'] ?? null;
    if (!$u) {
        unset($_SESSION['admin']);
        return;
    }
    try {
        // Users + roles decide. Any active account with admin.access gets the dashboard.
        if (!userCan((int)$u['id'], 'admin.access')) {
            unset($_SESSION['admin']);
            return;
        }
        $_SESSION['admin'] = ['user_id' => (int)$u['id'], 'username' => $u['email'], 'name' => $u['name'], 'email' => $u['email']];
    } catch (Throwable $e) {
        error_log('[session] admin sync: ' . $e->getMessage());
        unset($_SESSION['admin']);
    }
}
