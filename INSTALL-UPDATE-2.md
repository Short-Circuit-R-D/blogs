# Update 2: categories-first home page + admin forgot-password

Assumes the previous update (permissions + categories) is already installed.
Nothing here touches `config.php`.

## 1. Back up (1 min)
Copy the current `includes/functions.php`, `admin/login.php`, `public/index.php`, `public/assets/css/site.css`.

## 2. Upload (1 min)
Upload this zip's contents over the project, keeping folder paths. 7 files:
- includes/functions.php (changed)
- admin/login.php (changed: "Forgot password?" link)
- admin/forgot.php, admin/reset.php (new)
- public/index.php, public/assets/css/site.css (changed)
- db/migration_028_admin_password_reset.sql (optional; the app adds the two columns by itself on first use)

## 3. Put an email on your admin account (2 min) - required for the reset to work
In the dump I tested, the `admin` account has no email, so there is nowhere to send the link. In phpMyAdmin, SQL tab:

    UPDATE admin_users SET email = 'your-real-email@example.com' WHERE username = 'admin';

Use an address you can open. If your live database already has an email on that account, skip this.

## 4. Use it
1. Open `/admin/login` and click **Forgot password?** (or go to `/admin/forgot`).
2. Enter `admin` (or the email). You get the same message whether or not the account exists.
3. Open the emailed link (valid 60 minutes, one use), choose a password of 8+ characters, then log in.
Limits: 3 requests per username and 8 per IP per hour. Every step is written to the admin audit log.

## 5. Home page
`/` now shows one card per category (name, description if set, article count, two newest titles). A card opens `/articles?category=...`. The last card, "All Articles", opens the full list, which still has search and the category/topic chips.
Categories with no published articles are hidden. Card text comes from the category Description field in Admin > Categories.

## If something goes wrong
Re-upload the backed-up files. The two new columns are harmless to keep.
Locked out and the email does not arrive: check `SMTP_PASS`/spam first (same mailer as the invite emails). Last resort, in phpMyAdmin: `UPDATE admin_users SET password_hash = '<hash>' WHERE username='admin';` using a bcrypt hash generated with any PHP `password_hash()` snippet.
