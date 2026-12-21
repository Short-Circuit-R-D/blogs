<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/oidc.php';
$who = currentAdmin()['username'] ?? 'guest';
$wasOidc = !empty($_SESSION['admin_oidc']) || !empty($_SESSION['oidc_login']);
$hint = $_SESSION['oidc_id_token'] ?? ($_SESSION['admin_oidc_id_token'] ?? null);
adminAuditLog('logout', $who, 'Admin signed out');
$_SESSION = [];
session_destroy();

// Optional (OIDC_END_SESSION=1): also end the session at the identity provider when this admin signed in through it.
if ($wasOidc && oidcEnabled()) {
    $url = oidcLogoutUrl($hint);
    if ($url) {
        header('Location: ' . $url);
        exit;
    }
}
header('Location: ' . appRootBase() . '/');
