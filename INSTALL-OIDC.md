# Sign in with the Short Circuit identity provider (OpenID Connect)

Adds an optional "Sign in with Short Circuit account" button. **No database tables or columns are added**, the dashboard login is untouched, and nothing changes until you fill in the OIDC settings (blank = feature off, button hidden).
Not run by me (no PHP here): run `php -l` on the PHP files, then `tests\run_oidc_test.bat`.

## Files
New: `includes/oidc.php`, `public/oidc_login.php`, `public/oidc_callback.php`, `tests/oidc_selftest.php`, `tests/run_oidc_test.bat`
Edited: `public/login.php` (button + shows sign-in errors), `public/sc-login.php` (button), `public/logout.php` (optional sign-out at the provider), `.env.example` (new commented settings)
Not sent: `config.php` and `.env` (they hold your secrets). You add the lines yourself, below.

## 1. Register the client at the provider (your screenshot)
| Field | Value |
|---|---|
| Client semantic name | a readable name such as `Short Circuit Articles` (you typed the site address; a name is clearer) |
| Redirect URIs | `https://blogs.shortcircuit.company/oidc_callback` and, for testing on your PC, `http://localhost/blogs-developing/oidc_callback` (only if the provider allows http for localhost) |
| Post-logout redirect URIs | `https://blogs.shortcircuit.company/` (only needed if you turn on `OIDC_END_SESSION`) |
| Allowed scopes | `openid`, `email`, `idp_roles`. Add `profile` if the provider offers it, so the person's name arrives, and set `OIDC_SCOPES=openid email profile idp_roles` |
| First-party application | fine to tick: it only skips the consent screen |

After you press Register, the provider shows a client id and a client secret. Copy them straight into `.env` (never into chat, e-mail or a zip).

## 2. Add the settings to `.env` on the server (and on your PC for testing)
```
OIDC_ISSUER=https://<the provider's address, exactly as in its discovery document>
OIDC_CLIENT_ID=<from the provider>
OIDC_CLIENT_SECRET=<from the provider>
OIDC_ALLOWED_EMAIL_DOMAINS=shortcircuit.company
```
Everything else has a safe default. The full list is in `.env.example`. The values can also be `define('OIDC_...', '...')` lines in `config.php`.

Optional settings worth knowing:
- `OIDC_ROLE_MAP=idp_author=author,idp_editor=editor` turns provider roles into local roles. **Additive only**; a Super Admin role or any role that opens the dashboard is never granted this way. Without a map, provider roles are ignored.
- `OIDC_EMPLOYEE_DOMAINS=shortcircuit.company` makes those people SC employees, like the existing company login does.
- `OIDC_AUTO_CREATE=0` stops new accounts being created (only existing people can sign in).
- `OIDC_TOKEN_AUTH=post` if the provider wants the secret in the form body instead of a Basic header.
- `OIDC_END_SESSION=1` also ends the provider session on logout.
- `OIDC_CA_BUNDLE=C:\xampp2\php\extras\ssl\cacert.pem` only if curl on your PC cannot verify https.

## 3. Test
1. `tests\run_oidc_test.bat` (offline: tokens, PKCE, people, roles). Then `tests\run_oidc_test.bat --discover` once OIDC_ISSUER is set: it reads the provider's settings and checks scopes, keys and signing algorithms. Send me `oidc-test-result.txt`.
2. Open `/login`: the button appears. Click it, sign in at the provider, and you land on My Account. Failures return to `/login` with a message; technical detail goes to `storage/logs/oidc.log` (no tokens or secrets).

## How it works
Authorization Code flow with PKCE, state and nonce. State, nonce and the PKCE verifier live in the PHP session. The ID token is checked for signature (RS256 or HS256), issuer, audience, expiry and nonce. The person is matched to `users` by e-mail; a new person becomes a Client (the existing trigger adds the role), has no password and is not subscribed to mailings. Discovery and keys are cached for an hour in `storage/`.

## Things to confirm with whoever runs the provider
1. The exact issuer address (it must equal `iss` in the tokens) and that it publishes `/.well-known/openid-configuration`.
2. That `idp_roles` arrives as a list in the ID token or at the userinfo address, and what the role names are.
3. The token signing algorithm (RS256 expected) and whether it wants the secret as Basic or in the form.
4. That `email_verified` is sent or that e-mails are always verified.

## Not included
- Dashboard (admin/) sign-in through the provider: staff keep their password login. It can be added later through `users.legacy_admin_id`.
- Provider algorithms other than RS256 and HS256 (for example ES256), refresh tokens, back-channel logout.
- Removing a local role when it is removed at the provider (roles are only added).

## Undo
Blank the `OIDC_*` settings (the button disappears), or delete the three new PHP files and put back the three edited ones.
