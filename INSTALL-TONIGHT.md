# Install checklist — Permissions + Article Categories

Total time: about 10 minutes. Nothing here changes `config.php`.

## 1. Back up (2 min)
- Download a copy of the current site files and export the database from phpMyAdmin.

## 2. Database (1 min)
- Import `db/migration_027_tag_position.sql` (phpMyAdmin → Import). It is safe to run twice.
- No other database change is needed.

## 3. Upload files (3 min)
- Upload the contents of this zip over the project, keeping the folder paths (`admin/`, `includes/`, `public/`).
- 3 new files in `includes/` (permissions.php, rbac_admin.php, settings.php) + 1 new file in `public/` (partials_category_chips.php).
- Do NOT overwrite `config.php`.

## 4. Smoke test (4 min)
1. Open `/admin/login.php` and sign in with your normal admin account → the dashboard opens.
2. Open Roles, Users, Settings, Categories, Tags → no errors.
3. Open `/articles`: category chips with counts appear above the topic chips; clicking one filters; the topic chips keep it.
4. Search by a title word, a category name (e.g. "comfort") and a word from inside an article body → results appear; multi-word searches need every word.
5. Open one article → category pills show under the title.
6. Optional: sign in as a non-Super account (e.g. an Editor) → pages outside its role show the "You do not have access" page.

## If something goes wrong
- Re-upload your backup files. The only database change (migration 027) is additive and harmless to keep.
- If you are locked out of the dashboard: in phpMyAdmin, table `user_roles`, make sure your linked user (users.legacy_admin_id = your admin_users.id) has the `super_admin` role.

## Known gaps (planned after delivery, not blocking)
- Community pages and the /art editor still use the old role system.
- Staff created in the old Staff screen cannot sign in until a Super Admin gives them a role.
- Existing articles are not auto-categorized (e.g. "Lumens"): use "Tag & categorize".
- config.php holds the real DB password and a Gmail app password: rotate both and do not share the file again.
