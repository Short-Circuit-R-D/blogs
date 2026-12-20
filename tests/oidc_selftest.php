<?php
/**
 * Self test for the OpenID Connect sign-in. Works offline (it builds its own signed tokens), so it does not need the
 * identity provider to exist yet.
 *
 *   php tests/oidc_selftest.php            offline checks + provisioning checks on the TEST database
 *   php tests/oidc_selftest.php --discover also contacts the provider's discovery address (needs OIDC_ISSUER set)
 *   php tests/oidc_selftest.php --no-db    skip the database checks
 *
 * Writes tests/oidc-test-result.txt. No secrets are printed. Do not run it against the live database.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only.\n"); }
$ROOT = dirname(__DIR__);
$LINES = []; $PASS = $FAIL = $WARN = 0; $cleanup = [];
function out($s = '') { global $LINES; $LINES[] = $s; }
function t($name, $ok, $detail = '') { global $PASS, $FAIL; if ($ok) { $PASS++; out('[PASS] ' . $name . ($detail !== '' ? '  (' . $detail . ')' : '')); } else { $FAIL++; out('[FAIL] ' . $name . ($detail !== '' ? '  -> ' . $detail : '')); } return (bool)$ok; }
function warn($name, $detail = '') { global $WARN; $WARN++; out('[WARN] ' . $name . ($detail !== '' ? '  -> ' . $detail : '')); }
function section($s) { out(''); out('=== ' . $s . ' ==='); }
function finish() {
    global $LINES, $PASS, $FAIL, $WARN, $ROOT, $cleanup;
    static $done = false; if ($done) return; $done = true;
    foreach ($cleanup as $fn) { try { $fn(); } catch (Throwable $e) { $LINES[] = '[WARN] cleanup: ' . $e->getMessage(); } }
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) { $LINES[] = '[FATAL] ' . $err['message'] . ' in ' . basename($err['file']) . ':' . $err['line']; $FAIL++; }
    $LINES[] = ''; $LINES[] = str_repeat('=', 60);
    $LINES[] = "RESULT: $PASS passed, $FAIL failed, $WARN warnings";
    $LINES[] = $FAIL === 0 ? 'ALL CHECKS PASSED' : 'THERE ARE FAILURES: send this file back';
    $text = implode("\n", $LINES) . "\n";
    @file_put_contents($ROOT . '/tests/oidc-test-result.txt', $text);
    echo $text . "\nSaved to: " . $ROOT . DIRECTORY_SEPARATOR . "tests" . DIRECTORY_SEPARATOR . "oidc-test-result.txt\n";
}
register_shutdown_function('finish');
set_error_handler(function ($no, $str, $file, $line) { if (!(error_reporting() & $no)) return false; out('[PHP-NOTICE] ' . $str . ' (' . basename($file) . ':' . $line . ')'); return true; });
function run($title, $fn) { section($title); try { $fn(); } catch (Throwable $e) { t($title . ': ran without crashing', false, get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'); } }

$discover = in_array('--discover', $argv ?? [], true);
$noDb = in_array('--no-db', $argv ?? [], true);
out('Short Circuit articles platform: OpenID Connect self test');
out('Date: ' . date('Y-m-d H:i:s') . '   PHP ' . PHP_VERSION . '   OS ' . PHP_OS_FAMILY);

run('1. Files', function () use ($ROOT) {
    foreach (['includes/oidc.php', 'public/oidc_login.php', 'public/oidc_callback.php', 'public/login.php', 'public/sc-login.php', 'public/logout.php'] as $f) t("file exists: $f", is_file($ROOT . '/' . $f));
    foreach (['public/login.php' => 'oidcEnabled', 'public/sc-login.php' => 'oidcEnabled', 'public/logout.php' => 'oidcLogoutUrl'] as $f => $needle) t("$f is wired to the OIDC code", strpos((string)@file_get_contents($ROOT . '/' . $f), $needle) !== false);
    t('PHP extension openssl (needed for RS256)', extension_loaded('openssl'));
    t('PHP extension curl or allow_url_fopen', extension_loaded('curl') || (bool)ini_get('allow_url_fopen'));
});

require_once $ROOT . '/includes/functions.php';
require_once $ROOT . '/includes/oidc.php';

run('2. Current configuration (names only, no secrets)', function () {
    foreach (['OIDC_ISSUER', 'OIDC_CLIENT_ID'] as $k) out(sprintf('  %-22s %s', $k, oidcSetting($k) !== '' ? oidcSetting($k) : '(not set)'));
    out(sprintf('  %-22s %s', 'OIDC_CLIENT_SECRET', oidcSetting('OIDC_CLIENT_SECRET') !== '' ? 'set (' . strlen(oidcSetting('OIDC_CLIENT_SECRET')) . ' characters)' : '(not set)'));
    $c = oidcConfig();
    out('  redirect URI to register : ' . $c['redirect_uri']);
    out('  scopes                   : ' . implode(' ', $c['scopes']));
    out('  allowed e-mail domains   : ' . ($c['domains'] ? implode(', ', $c['domains']) : '(any)'));
    out('  employee domains         : ' . ($c['employee_domains'] ? implode(', ', $c['employee_domains']) : '(none)'));
    out('  role map                 : ' . ($c['role_map'] ? json_encode($c['role_map']) : '(none: roles from the provider are not applied)'));
    out('  feature is               : ' . (oidcEnabled() ? 'ON' : 'OFF (blank settings keep the site exactly as it was)'));
    t('the redirect URI uses https (or localhost while developing)', oidcSafeUrl($c['redirect_uri']), $c['redirect_uri']);
});

run('3. Small building blocks', function () {
    t('PKCE challenge matches the RFC 7636 example', oidcPkceChallenge('dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk') === 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM');
    $bin = random_bytes(37);
    t('base64url round trip', oidcB64uDecode(oidcB64uEncode($bin)) === $bin && strpbrk(oidcB64uEncode($bin), '+/=') === false);
    t('random values are long and different', strlen(oidcRandom(32)) >= 40 && oidcRandom() !== oidcRandom());
    t('role map: pairs', oidcParseRoleMap('IDP_Author = author, idp_ed=editor') === ['idp_author' => 'author', 'idp_ed' => 'editor']);
    t('role map: JSON', oidcParseRoleMap('{"A":"Author"}') === ['a' => 'author']);
    t('role map: empty', oidcParseRoleMap('') === []);
    t('https addresses are accepted', oidcSafeUrl('https://id.example.com/x'));
    t('plain http is refused for other hosts', !oidcSafeUrl('http://id.example.com/x'));
    t('plain http is accepted for localhost', oidcSafeUrl('http://localhost/x'));
    t('next page: a local path is accepted', oidcSafeNext('article_new.php?id=5') === 'article_new.php?id=5');
    t('next page: other sites are refused', oidcSafeNext('https://evil.example/') === '' && oidcSafeNext('//evil.example') === '' && oidcSafeNext('/etc/passwd') === '' && oidcSafeNext(['x']) === '');
    $cfg = ['client_id' => 'cid', 'redirect_uri' => 'https://blogs.example.com/oidc_callback', 'scopes' => ['openid', 'email', 'idp_roles']];
    $u = oidcAuthorizeUrl($cfg, ['authorization_endpoint' => 'https://id.example.com/authorize'], 'ST', 'NO', 'CH');
    parse_str((string)parse_url($u, PHP_URL_QUERY), $q);
    t('authorize URL carries code flow, PKCE S256, state, nonce, scopes', ($q['response_type'] ?? '') === 'code' && ($q['code_challenge_method'] ?? '') === 'S256' && ($q['state'] ?? '') === 'ST' && ($q['nonce'] ?? '') === 'NO' && ($q['scope'] ?? '') === 'openid email idp_roles' && ($q['redirect_uri'] ?? '') === $cfg['redirect_uri']);
});

run('4. ID token checks (signed here, no provider needed)', function () {
    $secret = 'test-secret-' . bin2hex(random_bytes(8));
    $cfg = ['issuer' => 'https://id.example.com', 'client_id' => 'cid', 'client_secret' => $secret, 'algs' => ['RS256', 'HS256']];
    $now = 1800000000;
    $base = ['iss' => 'https://id.example.com', 'aud' => 'cid', 'sub' => 'u1', 'exp' => $now + 600, 'iat' => $now, 'nonce' => 'N1', 'email' => 'a@example.com'];
    $mk = function (array $claims, string $alg = 'HS256', ?string $key = null, array $hdr = []) use ($secret) {
        $h = oidcB64uEncode(json_encode($hdr + ['alg' => $alg, 'typ' => 'JWT']));
        $p = oidcB64uEncode(json_encode($claims));
        $sig = $alg === 'HS256' ? hash_hmac('sha256', "$h.$p", $key ?? $secret, true) : '';
        return "$h.$p." . oidcB64uEncode($sig);
    };
    $ok = function ($jwt, $nonce = 'N1', $c = null, $extra = []) use ($cfg, $now) { return oidcValidateIdToken($jwt, $c ?? $cfg, $nonce, ['now' => $now] + $extra); };
    t('HS256: a good token is accepted', $ok($mk($base))['ok']);
    t('HS256: signed with a wrong secret is refused', !$ok($mk($base, 'HS256', 'wrong'))['ok']);
    $parts = explode('.', $mk($base)); $parts[1] = oidcB64uEncode(json_encode(['sub' => 'admin'] + $base));
    t('HS256: a tampered payload is refused', !$ok(implode('.', $parts))['ok']);
    t('alg "none" is refused', !$ok($mk($base, 'none'))['ok']);
    t('wrong issuer is refused', !$ok($mk(['iss' => 'https://evil.example'] + $base))['ok']);
    t('wrong audience is refused', !$ok($mk(['aud' => 'other'] + $base))['ok']);
    t('several audiences without a matching azp are refused', !$ok($mk(['aud' => ['cid', 'x']] + $base))['ok']);
    t('several audiences with azp = this client are accepted', $ok($mk(['aud' => ['cid', 'x'], 'azp' => 'cid'] + $base))['ok']);
    t('an expired token is refused', !$ok($mk(['exp' => $now - 3600] + $base))['ok']);
    t('a token within the 60 second leeway is accepted', $ok($mk(['exp' => $now - 30] + $base))['ok']);
    t('a wrong nonce is refused', !$ok($mk($base), 'OTHER')['ok']);
    t('a missing nonce is refused', !$ok($mk(array_diff_key($base, ['nonce' => 1])))['ok']);
    t('a missing subject is refused', !$ok($mk(array_diff_key($base, ['sub' => 1])))['ok']);
    t('garbage is refused', !$ok('not.a.jwt')['ok'] && !$ok('x')['ok']);

    if (!function_exists('openssl_pkey_new')) { warn('RS256 checks skipped', 'openssl extension is off'); return; }
    $res = @openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    if (!$res) {
        foreach ([dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', dirname(PHP_BINARY) . '/openssl.cnf', 'C:/xampp2/apache/conf/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf'] as $cnf) {
            if (is_file($cnf)) { $res = @openssl_pkey_new(['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); if ($res) break; }
        }
    }
    if (!$res) { warn('RS256 checks skipped', 'this PHP could not create a test key (openssl.cnf not found); HS256 checks above still ran'); return; }
    $det = openssl_pkey_get_details($res);
    $jwk = ['kty' => 'RSA', 'kid' => 'k1', 'use' => 'sig', 'alg' => 'RS256', 'n' => oidcB64uEncode($det['rsa']['n']), 'e' => oidcB64uEncode($det['rsa']['e'])];
    $other = ['kid' => 'k2'] + $jwk;
    $mkRs = function (array $claims, array $hdr = ['kid' => 'k1']) use ($res) {
        $h = oidcB64uEncode(json_encode($hdr + ['alg' => 'RS256', 'typ' => 'JWT']));
        $p = oidcB64uEncode(json_encode($claims));
        openssl_sign("$h.$p", $sig, $res, OPENSSL_ALGO_SHA256);
        return "$h.$p." . oidcB64uEncode($sig);
    };
    t('RS256: a good token is accepted (key built from the JWK)', $ok($mkRs($base), 'N1', null, ['keys' => [$jwk]])['ok']);
    $parts = explode('.', $mkRs($base)); $parts[1] = oidcB64uEncode(json_encode(['sub' => 'admin'] + $base));
    t('RS256: a tampered payload is refused', !$ok(implode('.', $parts), 'N1', null, ['keys' => [$jwk]])['ok']);
    $res2 = @openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + (isset($cnf) ? ['config' => $cnf] : []));
    if ($res2) {
        $d2 = openssl_pkey_get_details($res2);
        $jwk2 = ['kid' => 'k1'] + ['n' => oidcB64uEncode($d2['rsa']['n']), 'e' => oidcB64uEncode($d2['rsa']['e'])] + $jwk;
        t('RS256: a token checked against another key is refused', !$ok($mkRs($base), 'N1', null, ['keys' => [$jwk2]])['ok']);
    }
    t('RS256: an unknown key id is refused', !$ok($mkRs($base, ['kid' => 'zzz']), 'N1', null, ['keys' => [$jwk]])['ok']);
    t('RS256: the right key is picked among several', $ok($mkRs($base, ['kid' => 'k2']), 'N1', null, ['keys' => [$jwk, $other]])['ok']);
    $csOnly = $cfg; $csOnly['algs'] = ['HS256'];
    t('RS256 is refused when only HS256 is allowed', !$ok($mkRs($base), 'N1', $csOnly, ['keys' => [$jwk]])['ok']);
});

run('5. People and roles (test database)', function () use ($noDb, &$cleanup) {
    if ($noDb) { out('[INFO] skipped (--no-db)'); return; }
    try { $pdo = db(); } catch (Throwable $e) { warn('database checks skipped', 'could not connect: ' . $e->getMessage()); return; }
    $email = 'zz-oidc-selftest-' . date('His') . '@example.invalid';
    $cleanup[] = function () use ($pdo) { $pdo->exec("DELETE FROM users WHERE email LIKE 'zz-oidc-selftest-%@example.invalid'"); };
    $cfg = oidcConfig(); $cfg['auto_create'] = true; $cfg['domains'] = []; $cfg['employee_domains'] = [];
    $id = ['sub' => 's1', 'email' => $email, 'email_verified' => true, 'name' => 'ZZ OIDC Test', 'roles' => ['idp_author', 'idp_boss', 'idp_nothing']];

    $r = oidcFindOrCreateUser($id, $cfg);
    if (!t('a new person is created on first sign-in', $r['ok'] && !empty($r['created']), $r['error'] ?? '')) return;
    $uid = (int)$r['user']['id'];
    $row = $pdo->query('SELECT * FROM users WHERE id = ' . $uid)->fetch();
    t('created as a Client without a password and NOT subscribed to mailings', $row['role'] === 'client' && $row['password_hash'] === null && (int)$row['is_subscribed'] === 0);
    $roles = $pdo->query('SELECT r.slug FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ' . $uid)->fetchAll(PDO::FETCH_COLUMN);
    t('the new person has the Client role', in_array('client', $roles, true), implode(',', $roles));
    $again = oidcFindOrCreateUser($id, $cfg);
    t('signing in again finds the same person (no duplicate)', $again['ok'] && empty($again['created']) && (int)$again['user']['id'] === $uid);
    $up = oidcFindOrCreateUser(['email' => strtoupper($email)] + $id, $cfg);
    t('the e-mail match ignores upper/lower case', $up['ok'] && (int)$up['user']['id'] === $uid);

    $pdo->exec("UPDATE users SET is_active = 0 WHERE id = $uid");
    t('a deactivated account is refused', !oidcFindOrCreateUser($id, $cfg)['ok']);
    $pdo->exec("UPDATE users SET is_active = 1 WHERE id = $uid");
    t('an unverified e-mail is refused', !oidcFindOrCreateUser(['email_verified' => false] + $id, $cfg)['ok']);
    t('a missing e-mail is refused', !oidcFindOrCreateUser(['email' => ''] + $id, $cfg)['ok']);
    $cd = $cfg; $cd['domains'] = ['shortcircuit.company'];
    t('the domain allow-list refuses other domains', !oidcFindOrCreateUser($id, $cd)['ok']);
    $cn = $cfg; $cn['auto_create'] = false;
    t('with auto-create off, an unknown person is refused', !oidcFindOrCreateUser(['email' => 'zz-oidc-selftest-none@example.invalid'] + $id, $cn)['ok']);

    // roles: only what the map allows, never dashboard or super admin roles
    $slugs = $pdo->query("SELECT slug FROM roles WHERE slug IN ('author','super_admin')")->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('author', $slugs, true) && in_array('super_admin', $slugs, true)) {
        $none = oidcApplyRoles($uid, $id['roles'], []);
        t('with no role map nothing is applied', !$none['applied']);
        $map = ['idp_author' => 'author', 'idp_boss' => 'super_admin'];
        $res = oidcApplyRoles($uid, $id['roles'], $map);
        t('a mapped normal role is applied', in_array('author', $res['applied'], true));
        t('a Super Admin role is refused even when mapped', !in_array('super_admin', $res['applied'], true) && count($res['skipped']) >= 1, implode('; ', $res['skipped']));
        $has = $pdo->query("SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = $uid AND r.slug = 'super_admin'")->fetchColumn();
        t('the person did not get Super Admin', (int)$has === 0);
        $admin = $pdo->query("SELECT r.slug FROM roles r JOIN role_grants g ON g.role_id = r.id JOIN permissions p ON p.id = g.permission_id WHERE p.slug = 'admin.access' AND r.is_superuser = 0 LIMIT 1")->fetchColumn();
        if ($admin) { $res2 = oidcApplyRoles($uid, ['x'], ['x' => $admin]); t("a role that opens the dashboard ($admin) is refused", !in_array($admin, $res2['applied'], true)); }
        $res3 = oidcApplyRoles($uid, ['idp_author'], ['idp_author' => 'author']);
        t('applying the same role twice is harmless', (int)$pdo->query("SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = $uid AND r.slug = 'author'")->fetchColumn() === 1);
    } else { warn('role mapping checks skipped', 'roles author / super_admin not found'); }

    $ce = $cfg; $ce['employee_domains'] = ['example.invalid'];
    t('employee domains mark the person as an SC employee', oidcMarkEmployee($uid, $email, $ce) && $pdo->query("SELECT role FROM users WHERE id = $uid")->fetchColumn() === 'employee');
    t('other domains are not marked as employees', !oidcMarkEmployee($uid, 'x@other.test', $ce));
});

run('6. The provider (only with --discover)', function () use ($discover) {
    if (!$discover) { out('[INFO] skipped. Run with --discover once OIDC_ISSUER is set.'); return; }
    if (oidcSetting('OIDC_ISSUER') === '') { warn('discovery skipped', 'OIDC_ISSUER is not set'); return; }
    $d = oidcDiscovery(true);
    if (!t('the provider settings can be read from the discovery address', $d['ok'], $d['error'])) return;
    $doc = $d['doc'];
    foreach (['issuer', 'authorization_endpoint', 'token_endpoint', 'jwks_uri', 'userinfo_endpoint', 'end_session_endpoint'] as $k) out(sprintf('  %-24s %s', $k, $doc[$k] ?? '(not published)'));
    t('the issuer in the discovery document matches OIDC_ISSUER', rtrim((string)($doc['issuer'] ?? ''), '/') === oidcConfig()['issuer'], (string)($doc['issuer'] ?? ''));
    if (isset($doc['code_challenge_methods_supported'])) t('PKCE S256 is supported', in_array('S256', (array)$doc['code_challenge_methods_supported'], true));
    else warn('the provider does not list PKCE support', 'normally fine; PKCE is sent anyway');
    if (isset($doc['scopes_supported'])) foreach (oidcConfig()['scopes'] as $s) { if (in_array($s, (array)$doc['scopes_supported'], true)) t("scope $s is supported", true); else warn("scope $s is not in the provider's list", 'check the client registration'); }
    if (isset($doc['id_token_signing_alg_values_supported'])) {
        $common = array_intersect(oidcConfig()['algs'], array_map('strtoupper', (array)$doc['id_token_signing_alg_values_supported']));
        t('the provider signs tokens with an algorithm we accept', (bool)$common, implode(',', $common) ?: 'provider offers: ' . implode(',', (array)$doc['id_token_signing_alg_values_supported']));
    }
    $jw = oidcJwks($doc, true);
    t('the signing keys can be downloaded', count($jw) > 0, count($jw) . ' key(s)');
});
