<?php
/**
 * OpenID Connect sign-in (Authorization Code flow + PKCE) against the Short Circuit identity provider.
 *
 * - No database tables or columns are added. State, nonce and the PKCE verifier live in the PHP session; the
 *   discovery document and signing keys are cached as small files in storage/.
 * - Settings come from config.php (define) or .env (OIDC_*). Nothing is enabled until OIDC_ISSUER, OIDC_CLIENT_ID and
 *   OIDC_CLIENT_SECRET are set, so installing these files changes nothing by itself.
 * - People are matched to the existing `users` table by e-mail. Roles from the "idp_roles" claim are only applied
 *   through an explicit OIDC_ROLE_MAP, additively, and never to a Super Admin role or to a role that opens the dashboard.
 * - The dashboard (admin/) keeps its own login; this only signs people in to the public site.
 */
require_once __DIR__ . '/functions.php';

/* ------------------------------------------------------------------ settings */

function oidcSetting(string $key, string $default = ''): string
{
    if (defined($key)) return trim((string)constant($key));
    $v = getenv($key);
    return $v === false ? $default : trim((string)$v);
}

function oidcList(string $raw): array
{
    return array_values(array_filter(preg_split('/[\s,;]+/', $raw) ?: [], 'strlen'));
}

/** "idp_role=local_role, other=local_role" or a JSON object -> ['idp_role' => 'local_role']. Keys are compared in lower case. */
function oidcParseRoleMap(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') return [];
    $map = [];
    $json = json_decode($raw, true);
    if (is_array($json)) {
        foreach ($json as $k => $v) { if (is_string($k) && is_string($v) && $v !== '') $map[strtolower(trim($k))] = strtolower(trim($v)); }
        return $map;
    }
    foreach (preg_split('/[,;]+/', $raw) ?: [] as $pair) {
        if (strpos($pair, '=') === false) continue;
        [$k, $v] = array_map('trim', explode('=', $pair, 2));
        if ($k !== '' && $v !== '') $map[strtolower($k)] = strtolower($v);
    }
    return $map;
}

/** Which provider the helpers below talk to: 'sc' (default) or 'google'. */
function oidcProvider(?string $set = null): string
{
    static $p = 'sc';
    if ($set !== null) $p = $set;
    return $p;
}

/** Google sign-in: off unless GOOGLE_LOGIN_ENABLED=1 and both keys are set. */
function googleEnabled(): bool
{
    return oidcSetting('GOOGLE_LOGIN_ENABLED', '0') === '1'
        && oidcSetting('GOOGLE_CLIENT_ID') !== '' && oidcSetting('GOOGLE_CLIENT_SECRET') !== '';
}

function googleConfig(): array
{
    return [
        'issuer'        => 'https://accounts.google.com',
        'client_id'     => oidcSetting('GOOGLE_CLIENT_ID'),
        'client_secret' => oidcSetting('GOOGLE_CLIENT_SECRET'),
        'redirect_uri'  => oidcSetting('GOOGLE_REDIRECT_URI') ?: publicSiteUrl('google_callback'),
        'scopes'        => ['openid', 'email', 'profile'],
        'token_auth'    => 'post',
        'algs'          => ['RS256'],
        'auto_create'   => oidcSetting('GOOGLE_AUTO_CREATE', '1') !== '0',
        'domains'       => array_map('strtolower', oidcList(oidcSetting('GOOGLE_ALLOWED_EMAIL_DOMAINS'))),
        'ca_bundle'     => oidcSetting('OIDC_CA_BUNDLE'),
        'override'      => array_fill_keys(['authorization_endpoint', 'token_endpoint', 'userinfo_endpoint', 'jwks_uri', 'end_session_endpoint'], ''),
    ];
}

function oidcConfig(): array
{
    if (oidcProvider() === 'google') return googleConfig();
    $scopes = oidcList(oidcSetting('OIDC_SCOPES', 'openid email idp_roles'));
    if (!in_array('openid', $scopes, true)) array_unshift($scopes, 'openid');
    return [
        'issuer'        => rtrim(oidcSetting('OIDC_ISSUER'), '/'),
        'client_id'     => oidcSetting('OIDC_CLIENT_ID'),
        'client_secret' => oidcSetting('OIDC_CLIENT_SECRET'),
        'redirect_uri'  => oidcSetting('OIDC_REDIRECT_URI') !== '' ? oidcSetting('OIDC_REDIRECT_URI') : publicSiteUrl('oidc_callback'),
        'scopes'        => $scopes,
        'token_auth'    => strtolower(oidcSetting('OIDC_TOKEN_AUTH', 'basic')) === 'post' ? 'post' : 'basic',
        'algs'          => array_map('strtoupper', oidcList(oidcSetting('OIDC_ALLOWED_ALGS', 'RS256 HS256'))),
        'auto_create'   => oidcSetting('OIDC_AUTO_CREATE', '1') !== '0',
        'domains'       => array_map('strtolower', oidcList(oidcSetting('OIDC_ALLOWED_EMAIL_DOMAINS'))),
        'employee_domains' => array_map('strtolower', oidcList(oidcSetting('OIDC_EMPLOYEE_DOMAINS'))),
        'role_map'      => oidcParseRoleMap(oidcSetting('OIDC_ROLE_MAP')),
        'end_session'   => oidcSetting('OIDC_END_SESSION', '0') === '1',
        'ca_bundle'     => oidcSetting('OIDC_CA_BUNDLE'),
        'label'         => oidcSetting('OIDC_BUTTON_LABEL', 'Sign in with Short Circuit account'),
        'override'      => [
            'authorization_endpoint' => oidcSetting('OIDC_AUTH_URL'),
            'token_endpoint'         => oidcSetting('OIDC_TOKEN_URL'),
            'userinfo_endpoint'      => oidcSetting('OIDC_USERINFO_URL'),
            'jwks_uri'               => oidcSetting('OIDC_JWKS_URL'),
            'end_session_endpoint'   => oidcSetting('OIDC_END_SESSION_URL'),
        ],
    ];
}

/** True only when the provider is fully configured (and not switched off with OIDC_ENABLED=0). */
function oidcEnabled(): bool
{
    if (oidcSetting('OIDC_ENABLED', '1') === '0') return false;
    $c = oidcConfig();
    return $c['issuer'] !== '' && $c['client_id'] !== '' && $c['client_secret'] !== '';
}

/* ------------------------------------------------------------------ small helpers */

function oidcB64uEncode(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }

function oidcB64uDecode(string $s): string
{
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4;
    if ($pad) $s .= str_repeat('=', 4 - $pad);
    $out = base64_decode($s, true);
    return $out === false ? '' : $out;
}

/** RFC 7636: BASE64URL(SHA256(verifier)). */
function oidcPkceChallenge(string $verifier): string { return oidcB64uEncode(hash('sha256', $verifier, true)); }

function oidcRandom(int $bytes = 32): string { return oidcB64uEncode(random_bytes($bytes)); }

/** https only (http is accepted for localhost during development). */
function oidcSafeUrl(string $url): bool
{
    $p = parse_url($url);
    if (!$p || empty($p['scheme']) || empty($p['host'])) return false;
    if (strtolower($p['scheme']) === 'https') return true;
    return strtolower($p['scheme']) === 'http' && in_array(strtolower($p['host']), ['localhost', '127.0.0.1', '::1'], true);
}

function oidcLog(string $event, string $detail = ''): void
{
    $dir = dirname(__DIR__) . '/storage/logs';
    if (!is_dir($dir) || !is_writable($dir)) return;
    $line = date('c') . ' ' . $event . ($detail !== '' ? ' ' . preg_replace('/\s+/', ' ', $detail) : '') . "\n";
    @file_put_contents($dir . '/oidc.log', $line, FILE_APPEND | LOCK_EX);
}

function oidcCacheFile(string $name): string
{
    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir) || !is_writable($dir)) $dir = sys_get_temp_dir();
    return $dir . '/oidc_' . md5(oidcConfig()['issuer']) . '_' . $name . '.json';
}

/** @return array{status:int,body:string,error:string} */
function oidcHttp(string $method, string $url, array $headers = [], ?string $body = null): array
{
    if (!oidcSafeUrl($url)) return ['status' => 0, 'body' => '', 'error' => 'Blocked: the address must use https.'];
    $ca = oidcConfig()['ca_bundle'];
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($ca !== '' && is_file($ca)) $opts[CURLOPT_CAINFO] = $ca;
        if ($body !== null) $opts[CURLOPT_POSTFIELDS] = $body;
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) return ['status' => 0, 'body' => '', 'error' => $err !== '' ? $err : 'The request failed.'];
        return ['status' => $status, 'body' => (string)$raw, 'error' => ''];
    }
    $http = ['method' => $method, 'header' => implode("\r\n", $headers), 'timeout' => 15, 'ignore_errors' => true, 'follow_location' => 0];
    if ($body !== null) $http['content'] = $body;
    $ssl = ['verify_peer' => true, 'verify_peer_name' => true];
    if ($ca !== '' && is_file($ca)) $ssl['cafile'] = $ca;
    $raw = @file_get_contents($url, false, stream_context_create(['http' => $http, 'ssl' => $ssl]));
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $status = (int)$m[1];
    if ($raw === false) return ['status' => $status, 'body' => '', 'error' => 'The request failed.'];
    return ['status' => $status, 'body' => (string)$raw, 'error' => ''];
}

/* ------------------------------------------------------------------ discovery and keys */

/** @return array{ok:bool,error:string,doc:array} */
function oidcDiscovery(bool $force = false): array
{
    $c = oidcConfig();
    $file = oidcCacheFile('discovery');
    $doc = null;
    if (!$force && is_file($file) && filemtime($file) > time() - 3600) {
        $d = json_decode((string)file_get_contents($file), true);
        if (is_array($d)) $doc = $d;
    }
    if ($doc === null) {
        $allOverridden = true;
        foreach (['authorization_endpoint', 'token_endpoint'] as $k) { if ($c['override'][$k] === '') $allOverridden = false; }
        if ($allOverridden && $c['override']['jwks_uri'] !== '') {
            $doc = [];
        } else {
            $r = oidcHttp('GET', $c['issuer'] . '/.well-known/openid-configuration', ['Accept: application/json']);
            if ($r['status'] !== 200) return ['ok' => false, 'error' => 'Could not read the provider settings (' . ($r['error'] !== '' ? $r['error'] : 'HTTP ' . $r['status']) . ').', 'doc' => []];
            $doc = json_decode($r['body'], true);
            if (!is_array($doc)) return ['ok' => false, 'error' => 'The provider returned unreadable settings.', 'doc' => []];
            @file_put_contents($file, json_encode($doc), LOCK_EX);
        }
    }
    foreach ($c['override'] as $k => $v) { if ($v !== '') $doc[$k] = $v; }
    foreach (['authorization_endpoint', 'token_endpoint'] as $k) {
        if (empty($doc[$k]) || !oidcSafeUrl((string)$doc[$k])) return ['ok' => false, 'error' => 'The provider settings are missing ' . $k . '.', 'doc' => []];
    }
    return ['ok' => true, 'error' => '', 'doc' => $doc];
}

/** Signing keys (JWKS), cached for an hour. */
function oidcJwks(array $disc, bool $force = false): array
{
    $file = oidcCacheFile('jwks');
    if (!$force && is_file($file) && filemtime($file) > time() - 3600) {
        $k = json_decode((string)file_get_contents($file), true);
        if (is_array($k)) return $k;
    }
    if (empty($disc['jwks_uri'])) return [];
    $r = oidcHttp('GET', (string)$disc['jwks_uri'], ['Accept: application/json']);
    if ($r['status'] !== 200) return [];
    $j = json_decode($r['body'], true);
    $keys = is_array($j['keys'] ?? null) ? $j['keys'] : [];
    if ($keys) @file_put_contents($file, json_encode($keys), LOCK_EX);
    return $keys;
}

/* ------------------------------------------------------------------ tokens */

function oidcAsn1Len(int $n): string
{
    if ($n < 128) return chr($n);
    $b = ltrim(pack('N', $n), "\0");
    return chr(0x80 | strlen($b)) . $b;
}

function oidcAsn1Int(string $bin): string
{
    $bin = ltrim($bin, "\0");
    if ($bin === '' || ord($bin[0]) > 127) $bin = "\0" . $bin;
    return "\x02" . oidcAsn1Len(strlen($bin)) . $bin;
}

/** RSA public key (JWK with n and e) -> PEM text for openssl_verify. */
function oidcRsaJwkToPem(array $jwk): ?string
{
    if (empty($jwk['n']) || empty($jwk['e'])) return null;
    $n = oidcB64uDecode((string)$jwk['n']);
    $e = oidcB64uDecode((string)$jwk['e']);
    if ($n === '' || $e === '') return null;
    $rsa = oidcAsn1Int($n) . oidcAsn1Int($e);
    $rsaSeq = "\x30" . oidcAsn1Len(strlen($rsa)) . $rsa;
    $bits = "\x03" . oidcAsn1Len(strlen($rsaSeq) + 1) . "\0" . $rsaSeq;
    $alg = hex2bin('300d06092a864886f70d0101010500');
    $body = $alg . $bits;
    $spki = "\x30" . oidcAsn1Len(strlen($body)) . $body;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** @return array{header:array,payload:array,input:string,sig:string}|null */
function oidcJwtParse(string $jwt): ?array
{
    $p = explode('.', $jwt);
    if (count($p) !== 3) return null;
    $h = json_decode(oidcB64uDecode($p[0]), true);
    $b = json_decode(oidcB64uDecode($p[1]), true);
    if (!is_array($h) || !is_array($b)) return null;
    return ['header' => $h, 'payload' => $b, 'input' => $p[0] . '.' . $p[1], 'sig' => oidcB64uDecode($p[2])];
}

/**
 * Check the token signature. $keys: JWKS keys to use; when null they are fetched from the provider (and re-fetched once if the key id is new).
 * @return array{ok:bool,error:string}
 */
function oidcVerifySignature(array $parts, array $cfg, ?array $keys, ?array $disc = null): array
{
    $alg = strtoupper((string)($parts['header']['alg'] ?? ''));
    if ($alg === '' || $alg === 'NONE' || !in_array($alg, $cfg['algs'], true)) return ['ok' => false, 'error' => 'The sign-in token uses an unsupported signature (' . ($alg ?: 'none') . ').'];
    if ($parts['sig'] === '') return ['ok' => false, 'error' => 'The sign-in token is not signed.'];

    if ($alg === 'HS256') {
        if ($cfg['client_secret'] === '') return ['ok' => false, 'error' => 'No client secret to check the token with.'];
        $calc = hash_hmac('sha256', $parts['input'], $cfg['client_secret'], true);
        return hash_equals($calc, $parts['sig']) ? ['ok' => true, 'error' => ''] : ['ok' => false, 'error' => 'The sign-in token signature is not valid.'];
    }
    if ($alg !== 'RS256') return ['ok' => false, 'error' => 'The sign-in token uses an unsupported signature (' . $alg . ').'];

    $kid = (string)($parts['header']['kid'] ?? '');
    $pick = function (array $list) use ($kid): ?array {
        $rsa = array_values(array_filter($list, function ($k) { return is_array($k) && ($k['kty'] ?? '') === 'RSA' && (($k['use'] ?? 'sig') === 'sig'); }));
        foreach ($rsa as $k) { if ($kid !== '' && ($k['kid'] ?? '') === $kid) return $k; }
        return ($kid === '' && count($rsa) === 1) ? $rsa[0] : null;
    };
    $fetched = false;
    if ($keys === null) { $keys = oidcJwks($disc ?? []); $fetched = true; }
    $key = $pick($keys);
    if ($key === null && !$fetched && $disc !== null) { $key = $pick(oidcJwks($disc, true)); }
    if ($key === null && $fetched && $disc !== null) { $key = $pick(oidcJwks($disc, true)); }
    if ($key === null) return ['ok' => false, 'error' => 'No matching signing key was found at the provider.'];
    $pem = oidcRsaJwkToPem($key);
    if ($pem === null || !function_exists('openssl_verify')) return ['ok' => false, 'error' => 'The signing key could not be used (is the PHP openssl extension on?).'];
    return openssl_verify($parts['input'], $parts['sig'], $pem, OPENSSL_ALGO_SHA256) === 1
        ? ['ok' => true, 'error' => '']
        : ['ok' => false, 'error' => 'The sign-in token signature is not valid.'];
}

/**
 * Validate an ID token: signature, issuer, audience, expiry and nonce.
 * $opts: now (int), keys (array, skips fetching), disc (discovery doc).
 * @return array{ok:bool,error:string,claims:array}
 */
function oidcValidateIdToken(string $jwt, array $cfg, string $nonce, array $opts = []): array
{
    $fail = function (string $m): array { return ['ok' => false, 'error' => $m, 'claims' => []]; };
    $parts = oidcJwtParse($jwt);
    if ($parts === null) return $fail('The sign-in token could not be read.');
    $sig = oidcVerifySignature($parts, $cfg, $opts['keys'] ?? null, $opts['disc'] ?? null);
    if (!$sig['ok']) return $fail($sig['error']);

    $c = $parts['payload'];
    $now = (int)($opts['now'] ?? time());
    $leeway = 60;
    $iss = rtrim((string)($c['iss'] ?? ''), '/');
    if ($iss === 'accounts.google.com') $iss = 'https://accounts.google.com';   // Google may omit the scheme
    if ($iss !== rtrim($cfg['issuer'], '/')) return $fail('The sign-in token comes from a different provider.');
    $aud = $c['aud'] ?? null;
    $audList = is_array($aud) ? $aud : [$aud];
    if (!in_array($cfg['client_id'], $audList, true)) return $fail('The sign-in token was issued for a different application.');
    if (count($audList) > 1 && ($c['azp'] ?? '') !== $cfg['client_id']) return $fail('The sign-in token was issued for a different application.');
    if (!isset($c['exp']) || (int)$c['exp'] + $leeway < $now) return $fail('The sign-in token has expired. Please try again.');
    if (isset($c['nbf']) && (int)$c['nbf'] - $leeway > $now) return $fail('The sign-in token is not valid yet.');
    if (isset($c['iat']) && (int)$c['iat'] - 300 > $now) return $fail('The sign-in token has a time in the future. Check the server clock.');
    if (empty($c['nonce']) || !is_string($c['nonce']) || !hash_equals($nonce, $c['nonce'])) return $fail('The sign-in did not match this browser session. Please try again.');
    if (empty($c['sub']) || !is_string($c['sub'])) return $fail('The sign-in token has no subject.');
    return ['ok' => true, 'error' => '', 'claims' => $c];
}

/* ------------------------------------------------------------------ the flow */

function oidcAuthorizeUrl(array $cfg, array $disc, string $state, string $nonce, string $challenge): string
{
    return $disc['authorization_endpoint'] . (strpos((string)$disc['authorization_endpoint'], '?') === false ? '?' : '&') . http_build_query([
        'response_type'         => 'code',
        'client_id'             => $cfg['client_id'],
        'redirect_uri'          => $cfg['redirect_uri'],
        'scope'                 => implode(' ', $cfg['scopes']),
        'state'                 => $state,
        'nonce'                 => $nonce,
        'code_challenge'        => $challenge,
        'code_challenge_method' => 'S256',
    ], '', '&', PHP_QUERY_RFC3986);
}

/** @return array{ok:bool,error:string,tokens:array} */
function oidcExchangeCode(array $cfg, array $disc, string $code, string $verifier): array
{
    $form = ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $cfg['redirect_uri'], 'code_verifier' => $verifier];
    $headers = ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'];
    if ($cfg['token_auth'] === 'post') {
        $form['client_id'] = $cfg['client_id'];
        $form['client_secret'] = $cfg['client_secret'];
    } else {
        $headers[] = 'Authorization: Basic ' . base64_encode(urlencode($cfg['client_id']) . ':' . urlencode($cfg['client_secret']));
        $form['client_id'] = $cfg['client_id'];
    }
    $r = oidcHttp('POST', (string)$disc['token_endpoint'], $headers, http_build_query($form, '', '&', PHP_QUERY_RFC3986));
    $data = json_decode($r['body'], true);
    if ($r['status'] !== 200 || !is_array($data)) {
        $why = is_array($data) ? (string)($data['error'] ?? '') : '';
        return ['ok' => false, 'error' => 'The provider did not accept the sign-in' . ($why !== '' ? ' (' . preg_replace('/[^a-z_ ]/i', '', $why) . ')' : ($r['error'] !== '' ? ' (' . $r['error'] . ')' : ' (HTTP ' . $r['status'] . ')')) . '.', 'tokens' => []];
    }
    if (empty($data['id_token']) || !is_string($data['id_token'])) return ['ok' => false, 'error' => 'The provider did not return an ID token. Is the openid scope allowed for this client?', 'tokens' => []];
    return ['ok' => true, 'error' => '', 'tokens' => $data];
}

function oidcUserInfo(array $disc, string $accessToken): array
{
    if (empty($disc['userinfo_endpoint']) || $accessToken === '') return [];
    $r = oidcHttp('GET', (string)$disc['userinfo_endpoint'], ['Authorization: Bearer ' . $accessToken, 'Accept: application/json']);
    $d = json_decode($r['body'], true);
    return ($r['status'] === 200 && is_array($d)) ? $d : [];
}

/**
 * The few things we need about the person, from the ID token claims and (when something is missing) the userinfo claims.
 * @return array{sub:string,email:string,email_verified:?bool,name:string,roles:array}
 */
function oidcIdentity(array $claims, array $userinfo = []): array
{
    $pick = function (string $k) use ($claims, $userinfo) { return $claims[$k] ?? $userinfo[$k] ?? null; };
    $email = strtolower(trim((string)($pick('email') ?? '')));
    $ver = $pick('email_verified');
    $ver = ($ver === null) ? null : (($ver === true || $ver === 'true' || $ver === 1 || $ver === '1'));
    $name = trim((string)($pick('name') ?? ''));
    if ($name === '') $name = trim(((string)($pick('given_name') ?? '')) . ' ' . ((string)($pick('family_name') ?? '')));
    if ($name === '') $name = trim((string)($pick('preferred_username') ?? ''));
    if ($name === '' && $email !== '') $name = explode('@', $email)[0];
    $roles = $pick('idp_roles') ?? $pick('roles') ?? [];
    if (is_string($roles)) $roles = oidcList($roles);
    $roles = array_values(array_filter(array_map(function ($r) { return strtolower(trim((string)$r)); }, is_array($roles) ? $roles : []), 'strlen'));
    return ['sub' => (string)($claims['sub'] ?? ''), 'email' => $email, 'email_verified' => $ver, 'name' => mb_substr($name, 0, 120), 'roles' => $roles];
}

/* ------------------------------------------------------------------ people and roles */

/**
 * Find the person by e-mail or create them, as a plain Client (the existing database trigger gives the matching role).
 * @return array{ok:bool,error:string,user?:array,created?:bool}
 */
function oidcFindOrCreateUser(array $id, array $cfg): array
{
    $email = $id['email'];
    if ($email === '' || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'error' => 'The provider did not share a valid e-mail address. Is the email scope allowed for this client?'];
    if ($id['email_verified'] === false) return ['ok' => false, 'error' => 'Your e-mail address is not verified at the provider yet.'];
    $domain = strtolower(substr(strrchr($email, '@'), 1));
    if ($cfg['domains'] && !in_array($domain, $cfg['domains'], true)) return ['ok' => false, 'error' => 'Sign-in with this e-mail domain is not allowed on this site.'];

    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $user = $st->fetch();
    $verified = $id['email_verified'] !== false;

    if ($user) {
        if (!(int)$user['is_active']) return ['ok' => false, 'error' => 'This account has been deactivated. Contact a Short Circuit admin.'];
        try {
            $pdo->prepare('UPDATE users SET name = CASE WHEN name = \'\' THEN ? ELSE name END, last_login_at = NOW(),
                           email_verified_at = CASE WHEN email_verified_at IS NULL AND ? = 1 THEN NOW() ELSE email_verified_at END WHERE id = ?')
                ->execute([$id['name'], $verified ? 1 : 0, (int)$user['id']]);
        } catch (Throwable $e) { /* older schema without these columns: signing in still works */ }
        return ['ok' => true, 'error' => '', 'user' => $user, 'created' => false];
    }
    if (!$cfg['auto_create']) return ['ok' => false, 'error' => 'No account exists for this e-mail. Ask a Short Circuit admin to create one.'];

    $token = bin2hex(random_bytes(24));
    try {
        $pdo->prepare('INSERT INTO users (name, email, role, password_hash, is_subscribed, unsubscribe_token, email_verified_at, last_login_at)
                       VALUES (?,?,\'client\',NULL,0,?,?,NOW())')
            ->execute([$id['name'], $email, $token, $verified ? date('Y-m-d H:i:s') : null]);
    } catch (Throwable $e) {
        try {
            $pdo->prepare('INSERT INTO users (name, email, role, password_hash, is_subscribed, unsubscribe_token) VALUES (?,?,\'client\',NULL,0,?)')
                ->execute([$id['name'], $email, $token]);
        } catch (Throwable $e2) {
            return ['ok' => false, 'error' => 'Your account could not be created. Please contact a Short Circuit admin.'];
        }
    }
    $newId = (int)$pdo->lastInsertId();
    // The trigger trg_users_default_role normally adds the Client role; make sure someone is never left without any role.
    $has = $pdo->prepare('SELECT COUNT(*) FROM user_roles WHERE user_id = ?');
    $has->execute([$newId]);
    if ((int)$has->fetchColumn() === 0) {
        $pdo->prepare("INSERT IGNORE INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug = 'client'")->execute([$newId]);
    }
    return ['ok' => true, 'error' => '', 'user' => ['id' => $newId, 'name' => $id['name'], 'email' => $email, 'role' => 'client', 'is_active' => 1], 'created' => true];
}

/** Optional: people whose e-mail domain is in OIDC_EMPLOYEE_DOMAINS become SC employees, exactly like the existing company login does. */
function oidcMarkEmployee(int $userId, string $email, array $cfg): bool
{
    $domain = strtolower(substr(strrchr($email, '@'), 1));
    if (!$cfg['employee_domains'] || !in_array($domain, $cfg['employee_domains'], true)) return false;
    $pdo = db();
    $pdo->prepare("UPDATE users SET role = 'employee' WHERE id = ? AND role = 'client'")->execute([$userId]);
    $pdo->prepare("INSERT IGNORE INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug = 'employee'")->execute([$userId]);
    return true;
}

/**
 * Apply OIDC_ROLE_MAP to the roles the provider reports. Additive only: nothing is ever removed.
 * A role that is a Super Admin role, or that holds admin.access (the dashboard), is never granted this way.
 * @return array{applied:array,skipped:array}
 */
function oidcApplyRoles(int $userId, array $idpRoles, array $map): array
{
    $out = ['applied' => [], 'skipped' => []];
    if (!$map || !$idpRoles) return $out;
    $pdo = db();
    foreach ($idpRoles as $r) {
        if (!isset($map[$r])) continue;
        $slug = $map[$r];
        $st = $pdo->prepare('SELECT id, is_superuser FROM roles WHERE slug = ?');
        $st->execute([$slug]);
        $role = $st->fetch();
        if (!$role) { $out['skipped'][] = $slug . ' (no such role)'; continue; }
        $dash = $pdo->prepare("SELECT COUNT(*) FROM role_grants g JOIN permissions p ON p.id = g.permission_id WHERE g.role_id = ? AND p.slug = 'admin.access'");
        $dash->execute([(int)$role['id']]);
        if ((int)$role['is_superuser'] === 1 || (int)$dash->fetchColumn() > 0) { $out['skipped'][] = $slug . ' (dashboard roles are never granted by the provider)'; continue; }
        $pdo->prepare('INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (?, ?)')->execute([$userId, (int)$role['id']]);
        $out['applied'][] = $slug;
    }
    return $out;
}

/** Where to send the browser to end the session at the provider too (only when OIDC_END_SESSION=1 and the provider supports it). */
function oidcLogoutUrl(?string $idTokenHint): ?string
{
    $cfg = oidcConfig();
    if (!$cfg['end_session']) return null;
    $d = oidcDiscovery();
    if (!$d['ok'] || empty($d['doc']['end_session_endpoint']) || !oidcSafeUrl((string)$d['doc']['end_session_endpoint'])) return null;
    $q = ['client_id' => $cfg['client_id'], 'post_logout_redirect_uri' => publicSiteUrl() . '/'];
    if ($idTokenHint) $q['id_token_hint'] = $idTokenHint;
    $u = (string)$d['doc']['end_session_endpoint'];
    return $u . (strpos($u, '?') === false ? '?' : '&') . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
}

/** Send the person back to the login page with a message (stored in the session, shown once). */
function oidcFail(string $message, string $logDetail = ''): void
{
    oidcLog('failed', $logDetail !== '' ? $logDetail : $message);
    $_SESSION['oidc_error'] = $message;
    redirect('login.php');
}

/** Only a local, relative path may be used as the page to return to. */
function oidcSafeNext($next): string
{
    if (!is_string($next)) return '';
    if ($next === '' || $next[0] === '/' || strpos($next, '\\') !== false || preg_match('#^[a-z][a-z0-9+.-]*:#i', $next) || !preg_match('#^[A-Za-z0-9_./?=&%-]+$#', $next)) return '';
    return $next;
}