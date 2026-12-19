# Update 3: CSRF hardening

Upload `includes/auth.php` and `includes/auth_user.php` over the existing ones (keep a backup). No database change, no config change.

Why: the old form-token check accepted a form with NO token when the session had not created one yet (a fresh login that had not opened a form page). Now an empty or missing token is always rejected, on both admin forms and public forms.

Smoke test: log in, open Settings, save with no change -> works as before. Public login, contact and subscribe forms still work (they render their own token).

`tests/role_ui_tests.py` is the scripted role/forms test I ran (71 checks) against a local copy; it is not needed on the server.
