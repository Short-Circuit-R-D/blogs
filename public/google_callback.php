<?php
/** Google sends the browser back here. Register https://your-site/google_callback as the redirect URI. */
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/oidc.php';

if (!googleEnabled()) { http_response_code(404); die('Page not found.'); }
header('Cache-Control: no-store');
oidcProvider('google');

$o = $_SESSION['google_oidc'] ?? null;
unset($_SESSION['google_oidc']);   // one use only
if (!is_array($o) || time() - (int)$o['at'] > 600) oidcFail('Your sign-in took too long. Please try again.', 'google: no state');
if (!hash_equals((string)$o['state'], (string)($_GET['state'] ?? ''))) oidcFail('The sign-in could not be verified. Please try again.', 'google: state mismatch');
$code = (string)($_GET['code'] ?? '');
if (!empty($_GET['error']) || $code === '') oidcFail('Google sign-in was cancelled.', 'google: no code');

$cfg = oidcConfig();
$d = oidcDiscovery();
if (!$d['ok']) oidcFail('Google sign-in is not reachable right now.', 'google discovery: ' . $d['error']);
$ex = oidcExchangeCode($cfg, $d['doc'], $code, (string)$o['verifier']);
if (!$ex['ok']) oidcFail($ex['error'], 'google token: ' . $ex['error']);
$val = oidcValidateIdToken((string)$ex['tokens']['id_token'], $cfg, (string)$o['nonce'], ['disc' => $d['doc']]);
if (!$val['ok']) oidcFail($val['error'], 'google id_token: ' . $val['error']);

$claims = $val['claims'];
$identity = oidcIdentity($claims);
if ($identity['email_verified'] !== true) oidcFail('Your Google e-mail address is not verified.');

// Google is only authoritative for Gmail and Google Workspace addresses. Never open an existing account for any other.
if (!preg_match('/@(gmail|googlemail)\.com$/', $identity['email']) && empty($claims['hd'])) {
    $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
    $st->execute([$identity['email']]);
    if ($st->fetchColumn()) oidcFail('This account cannot be opened with Google. Please use your password.', 'google: non-authoritative e-mail');
}

$found = oidcFindOrCreateUser($identity, $cfg);
if (!$found['ok']) oidcFail($found['error'], 'google user: ' . $found['error']);
startUserSession($found['user']);
oidcLog('ok', 'google user=' . (int)$found['user']['id']);

$next = oidcSafeNext((string)($o['next'] ?? ''));
unset($_SESSION['post_login_redirect']);
redirect($next !== '' ? $next : 'account.php');
