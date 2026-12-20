# Dashboard sign-in with the Short Circuit account (OIDC)

No database changes. Copy the files over the project (same paths).

New: `includes/oidc_admin.php`, `admin/oidc_login.php`
Edited: `includes/oidc.php` (oidcFail knows the admin flow), `public/oidc_callback.php` (admin branch), `admin/login.php` (button + error), `admin/logout.php` (optional provider sign-out), `admin/assets/admin.css` (button style), `.env.example` (OIDC_ADMIN_LOGIN)

Nothing to register at the provider: the admin flow reuses `https://blogs.shortcircuit.company/oidc_callback`.

Rules: the provider's verified e-mail must match an existing, active CMS login (`admin_users.email`, or the e-mail of the `users` row linked by `legacy_admin_id`), and that person must still hold `admin.access`. Nothing is created and no roles are granted. Password login is unchanged. `OIDC_ADMIN_LOGIN=0` hides the button.

Test: `php -l` on the 6 PHP files, open `/admin/login`, click the button, sign in with an e-mail that exists on a CMS admin. Failures return to `/admin/login` with a message; detail is in `storage/logs/oidc.log` and the admin audit log.
