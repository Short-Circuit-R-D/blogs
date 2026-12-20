<?php
/**
 * Start of "Sign in with Short Circuit account" for the DASHBOARD.
 * Address: /admin/oidc_login
 * Uses the same redirect URI as the public site (/oidc_callback), so nothing new has to be registered at the provider.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/oidc.php';
require_once __DIR__ . '/../includes/oidc_admin.php';

$GLOBALS['oidc_purpose'] = 'admin';

if (!oidcAdminEnabled()) {
    redirect('login.php');
}
if (currentAdmin()) {
    redirect('dashboard.php');
}

$ip = function_exists('adminAuditClientIp') ? adminAuditClientIp() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
if (adminThrottleBlocked('admin-oidc-ip', $ip, 30, 900)) {
    oidcFail('Too many failed attempts. Please wait 15 minutes and try again.', 'admin: ip locked');
}

$cfg = oidcConfig();
$d = oidcDiscovery();
if (!$d['ok']) {
    oidcFail('Short Circuit sign-in is not reachable right now. Please try again later or use your username and password.', 'discovery: ' . $d['error']);
}

$verifier = oidcRandom(48);
$state    = oidcRandom(24);
$nonce    = oidcRandom(24);

// Session only (no database). purpose=admin tells /oidc_callback to sign in the dashboard instead of the public site.
$_SESSION['oidc'] = ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'at' => time(), 'next' => '', 'purpose' => 'admin'];

oidcLog('start', 'admin');
adminAuditLog('login_oidc_start', 'guest', 'Started dashboard sign-in with the Short Circuit account');
header('Cache-Control: no-store');
header('Location: ' . oidcAuthorizeUrl($cfg, $d['doc'], $state, $nonce, oidcPkceChallenge($verifier)));
exit;
