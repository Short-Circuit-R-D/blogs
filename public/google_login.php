<?php
/** Starts "Sign in with Google". Address: /google_login (optional ?next=local/path) */
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/oidc.php';

if (!googleEnabled()) { http_response_code(404); die('Page not found.'); }
if (currentUser()) redirect('account.php');

oidcProvider('google');
$d = oidcDiscovery();
if (!$d['ok']) oidcFail('Google sign-in is not reachable right now. Please try again later.', 'google discovery: ' . $d['error']);

$verifier = oidcRandom(48);
$state    = oidcRandom(24);
$nonce    = oidcRandom(24);
$next     = oidcSafeNext($_GET['next'] ?? '');
if ($next === '' && !empty($_SESSION['post_login_redirect'])) $next = oidcSafeNext((string)$_SESSION['post_login_redirect']);
$_SESSION['google_oidc'] = ['state' => $state, 'nonce' => $nonce, 'verifier' => $verifier, 'at' => time(), 'next' => $next];

header('Cache-Control: no-store');
header('Location: ' . oidcAuthorizeUrl(oidcConfig(), $d['doc'], $state, $nonce, oidcPkceChallenge($verifier)));
exit;
