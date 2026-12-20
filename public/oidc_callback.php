<?php
/**
 * Where the identity provider sends the browser back to (register this address as the redirect URI):
 *   https://your-site/oidc_callback
 * Checks state, swaps the code for tokens, validates the ID token, then signs the person in to the existing site account.
 */
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/oidc.php';

if (!oidcEnabled()) {
    http_response_code(404);
    die('Page not found.');
}
header('Cache-Control: no-store');

$o = $_SESSION['oidc'] ?? null;
unset($_SESSION['oidc']);                       // one use only
$GLOBALS['oidc_purpose'] = (is_array($o) && ($o['purpose'] ?? '') === 'admin') ? 'admin' : '';   // errors go back to the right login page

if (!is_array($o) || empty($o['state']) || (time() - (int)($o['at'] ?? 0)) > 600) {
    oidcFail('Your sign-in took too long or was started in a different browser. Please try again.', 'no valid state in session');
}
$state = (string)($_GET['state'] ?? '');
if ($state === '' || !hash_equals((string)$o['state'], $state)) {
    oidcFail('The sign-in could not be verified. Please try again.', 'state mismatch');
}
if (!empty($_GET['error'])) {
    $code = preg_replace('/[^a-z_]/i', '', (string)$_GET['error']);
    oidcFail($code === 'access_denied' ? 'The sign-in was cancelled.' : 'The Short Circuit sign-in was refused (' . $code . ').', 'provider error ' . $code);
}
$code = (string)($_GET['code'] ?? '');
if ($code === '') oidcFail('The sign-in did not return a code. Please try again.', 'no code');

$cfg = oidcConfig();
$d = oidcDiscovery();
if (!$d['ok']) oidcFail('Short Circuit sign-in is not reachable right now. Please try again later.', 'discovery: ' . $d['error']);

$ex = oidcExchangeCode($cfg, $d['doc'], $code, (string)$o['verifier']);
if (!$ex['ok']) oidcFail($ex['error'], 'token exchange: ' . $ex['error']);

$val = oidcValidateIdToken((string)$ex['tokens']['id_token'], $cfg, (string)$o['nonce'], ['disc' => $d['doc']]);
if (!$val['ok']) oidcFail($val['error'], 'id_token: ' . $val['error']);

// E-mail, name and roles may be in the ID token or only at the userinfo address, depending on the provider.
$userinfo = [];
$claims = $val['claims'];
if (empty($claims['email']) || (!isset($claims['idp_roles']) && in_array('idp_roles', $cfg['scopes'], true))) {
    $userinfo = oidcUserInfo($d['doc'], (string)($ex['tokens']['access_token'] ?? ''));
    if (isset($userinfo['sub']) && $userinfo['sub'] !== $claims['sub']) $userinfo = [];   // never mix in another person's data
}
$identity = oidcIdentity($claims, $userinfo);

// Started from the dashboard login (admin/oidc_login): match a CMS admin account, never create or change anyone.
if ($GLOBALS['oidc_purpose'] === 'admin') {
    require_once __DIR__ . '/../includes/oidc_admin.php';
    $adm = oidcAdminSignIn($identity, $cfg);
    if (!$adm['ok']) oidcFail($adm['error'], 'admin: ' . $adm['detail'] . ' (' . $identity['email'] . ')');
    oidcAdminStartSession($adm['admin'], $adm['linked_id'], !empty($ex['tokens']['id_token']) ? (string)$ex['tokens']['id_token'] : null);
    oidcLog('ok', 'admin=' . (int)$adm['admin']['id'] . ' ' . $identity['email']);
    redirect(appRootBase() . '/admin/dashboard.php');
}

$found = oidcFindOrCreateUser($identity, $cfg);
if (!$found['ok']) oidcFail($found['error'], 'user: ' . $found['error'] . ' (' . $identity['email'] . ')');
$user = $found['user'];

$marked = oidcMarkEmployee((int)$user['id'], $identity['email'], $cfg);
$roles  = oidcApplyRoles((int)$user['id'], $identity['roles'], $cfg['role_map']);

startUserSession($user);
$_SESSION['oidc_login'] = true;
if (!empty($ex['tokens']['id_token'])) $_SESSION['oidc_id_token'] = (string)$ex['tokens']['id_token'];

oidcLog('ok', 'user=' . (int)$user['id'] . ' ' . $identity['email'] . ($found['created'] ? ' created' : '')
    . ($marked ? ' employee' : '')
    . ($roles['applied'] ? ' roles+=' . implode(',', $roles['applied']) : '')
    . ($roles['skipped'] ? ' roles-skipped=' . implode(',', $roles['skipped']) : ''));

$next = oidcSafeNext((string)($o['next'] ?? ''));
unset($_SESSION['post_login_redirect']);
redirect($next !== '' ? $next : 'account.php');
