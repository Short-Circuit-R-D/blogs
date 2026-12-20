# Update 4: admin login limit + role when creating staff

Needs updates 1-3 installed. Upload over existing files (back up first). No database or config change.
- admin/login.php: 5 wrong passwords for one username, or 30 from one IP, lock sign-in for 15 minutes. A correct login clears the count. "Forgot password?" still works while locked.
- admin/admin_edit.php: "New CMS Admin" now has a required Role picker. You only see roles below your own level. The role is applied at creation, so the person can sign in after confirming the invite. If you cannot assign roles, the form tells you a Super Admin must.
- includes/functions.php: includes the lock helpers (also contains everything from update 2).

Smoke test: 1) wrong password 5 times on a test username, 6th shows "Too many failed attempts". 2) Admin > Staff > New: pick Editor, send invite, confirm from the email, sign in, dashboard opens.

Note: anyone who knows a username can lock that account for 15 minutes by typing wrong passwords. Super Admins can wait it out or clear it in phpMyAdmin: `DELETE FROM login_attempts;`
