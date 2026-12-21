<?php
require_once __DIR__ . '/../includes/auth_user.php';
require_once __DIR__ . '/../includes/oidc.php';

$wasOidc = !empty($_SESSION['oidc_login']);
$hint = isset($_SESSION['oidc_id_token']) ? (string)$_SESSION['oidc_id_token'] : null;
unset($_SESSION['user'], $_SESSION['oidc_login'], $_SESSION['oidc_id_token'],
      $_SESSION['admin'], $_SESSION['admin_local'], $_SESSION['admin_oidc'], $_SESSION['admin_oidc_id_token']);

// Optional (OIDC_END_SESSION=1): also end the session at the identity provider when this person signed in through it.
if ($wasOidc && oidcEnabled()) {
    $url = oidcLogoutUrl($hint);
    if ($url) {
        header('Location: ' . $url);
        exit;
    }
}
redirect('index.php');
