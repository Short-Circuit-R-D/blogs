<?php
/**
 * Start of the "Sign in with Short Circuit account" flow: sends the browser to the identity provider.
 * Address: /oidc_login   (optional ?next=local/path to come back to)
 */
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/oidc.php';

if (!oidcEnabled()) {
    http_response_code(404);
    die('Page not found.');
}
if (currentUser()) redirect('account.php');

$cfg = oidcConfig();
$d = oidcDiscovery();
if (!$d['ok']) {
    oidcFail('Short Circuit sign-in is not reachable right now. Please try again later or use your e-mail and password.', 'discovery: ' . $d['error']);
}

$verifier  = oidcRandom(48);
$state     = oidcRandom(24);
$nonce     = oidcRandom(24);
$next      = oidcSafeNext($_GET['next'] ?? '');
if ($next === '' && !empty($_SESSION['post_login_redirect'])) $next = oidcSafeNext((string)$_SESSION['post_login_redirect']);

// Everything the callback needs is kept in the session only (no database).
$_SESSION['oidc'] = ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'at' => time(), 'next' => $next];

oidcLog('start');
header('Cache-Control: no-store');
header('Location: ' . oidcAuthorizeUrl($cfg, $d['doc'], $state, $nonce, oidcPkceChallenge($verifier)));
exit;
