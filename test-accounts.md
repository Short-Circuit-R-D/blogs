# Test accounts (local test copy only)

## What I found in the database dump
There are **no passwords to give you**. The dump stores only password hashes, and for the demo people the hash is empty:

| id | Name | Public login (email) | Staff username | Role | Password in the dump |
|---|---|---|---|---|---|
| 1 | admin | admin@admin.invalid | admin | Super Admin | a hash exists; the original password is not in any file I have |
| 2 | Bakr | demo.super@demo.invalid | demo.super | Super Admin | none (empty) |
| 3 | Omar Nabil | demo.editor@demo.invalid | demo.editor | Editor | none (empty) |
| 4 | Dr. Mona Adel | demo.reviewer@demo.invalid | demo.reviewer | Reviewer | none (empty) |
| 5 | Sara Hassan | demo.author@demo.invalid | n/a | Author | none (empty) |
| 6 | Layla Hassan | demo.client@demo.invalid | n/a | Client | none (empty) |
| 7 | Khaled Samir | demo.khaled@demo.invalid | n/a | Author | none (empty) |
| 8 | Nour Ali | demo.nour@demo.invalid | n/a | Author | none (empty) |

So nobody except `admin` can log in yet, which is why no test article could be submitted.
Also: only `admin` has a staff login (`admin_users` row). The demo editor, reviewer and super admin have no dashboard login until you create one (step 2).

How the two logins work:
- **Public site** (`/login`): the **email** from the table + password.
- **Dashboard** (`/admin/login`): the **staff username** + password, and the staff account must have a confirmed email.

## Step 1: give the demo people a public-site password (password: `Test12345`)
Run in phpMyAdmin > SQL, on the TEST copy only:

```sql
UPDATE users
   SET password_hash = '$2b$10$AwL3M7fucnHxWIFkCj.6yeckPT7T3IgBmApiaul3Y0uk36HHST6Ue'
 WHERE email LIKE 'demo.%@demo.invalid'
   AND password_hash IS NULL;
```

Then log in at the public login page with, for example, `demo.author@demo.invalid` / `Test12345` (Sara, an Author).

## Step 2: give Editor, Reviewer and Super Admin a dashboard login (same password)
```sql
INSERT INTO admin_users (username, password_hash, name, email, is_active, email_verified_at)
SELECT username, '$2b$10$AwL3M7fucnHxWIFkCj.6yeckPT7T3IgBmApiaul3Y0uk36HHST6Ue', name, email, 1, NOW()
  FROM users
 WHERE username IN ('demo.super', 'demo.editor', 'demo.reviewer')
   AND username NOT IN (SELECT username FROM admin_users);

UPDATE users u
  JOIN admin_users a ON a.username = u.username
   SET u.legacy_admin_id = a.id
 WHERE u.username IN ('demo.super', 'demo.editor', 'demo.reviewer')
   AND u.legacy_admin_id IS NULL;
```

Then log in at `/admin/login` with `demo.editor` / `Test12345`, `demo.reviewer` / `Test12345` or `demo.super` / `Test12345`.

## Optional: roles for the rest of the smoke test
There is no demo Employee or High Board account. To test them, give two of the Authors those roles (test copy only):

```sql
-- Khaled (id 7) becomes an Employee, Nour (id 8) becomes High Board
UPDATE user_roles SET role_id = (SELECT id FROM roles WHERE slug = 'employee')          WHERE user_id = 7;
UPDATE user_roles SET role_id = (SELECT id FROM roles WHERE slug = 'high_board_member') WHERE user_id = 8;
```

## Optional: a known password for the original `admin`
```sql
UPDATE users       SET password_hash = '$2b$10$AwL3M7fucnHxWIFkCj.6yeckPT7T3IgBmApiaul3Y0uk36HHST6Ue' WHERE id = 1;
UPDATE admin_users SET password_hash = '$2b$10$AwL3M7fucnHxWIFkCj.6yeckPT7T3IgBmApiaul3Y0uk36HHST6Ue' WHERE id = 1;
```

## Notes
- These are test-only logins with a weak, known password. Do not run any of this on the live database.
- The `demo.invalid` addresses cannot receive email, so invitation and password-reset emails will not arrive. That is why the passwords are set directly.
- Five wrong passwords on a username lock it for 15 minutes. To clear it: `DELETE FROM login_attempts;`
