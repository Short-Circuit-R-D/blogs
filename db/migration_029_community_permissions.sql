-- Update 5 (B4): community pages move to the permission engine (can / userCan).
-- DATA ONLY: no table or column changes. Idempotent: every statement is INSERT IGNORE, so running it twice changes nothing more.
-- Make a database backup first. Run it once on the live database (phpMyAdmin > SQL).
--
-- Why: the public site used to read users.role + role_permissions. From update 5 it reads roles / role_grants / user_roles /
-- user_overrides. Accounts that were created before the permission engine may have no user_roles row yet and would lose
-- every community permission, so this file carries the old rules across.

-- 1) Site accounts with no role yet get the role that matches their old users.role.
--    (staff logins linked to admin_users are left alone: they get roles only from a Super Admin)
--    Old 'admin' (shown as "Full Admin / High Board" on the site) becomes High Board. Check the result in step 5.
INSERT IGNORE INTO user_roles (user_id, role_id, assigned_by)
SELECT u.id, r.id, NULL
  FROM users u
  JOIN roles r ON r.slug = CASE u.role
        WHEN 'client'   THEN 'client'
        WHEN 'employee' THEN 'employee'
        WHEN 'leader'   THEN 'leader'
        WHEN 'admin'    THEN 'high_board_member'
       END
 WHERE u.legacy_admin_id IS NULL
   AND NOT EXISTS (SELECT 1 FROM user_roles ur WHERE ur.user_id = u.id);

-- 2) Carry the old tick-boxes of Roles > (Client / Employee / Leader) over to the new roles. ADD ONLY: nothing is removed,
--    so a permission someone already has in the new system stays.
--      can_post_topics -> topics.create     can_moderate_topics -> topics.moderate
--      auto_publish_topics -> topics.publish   can_post_articles -> articles.create
INSERT IGNORE INTO role_grants (role_id, permission_id, granted_by)
SELECT r.id, p.id, NULL
  FROM role_permissions rp
  JOIN roles r ON r.slug = rp.role
  JOIN permissions p ON (
        (rp.can_post_topics     = 1 AND p.slug = 'topics.create')
     OR (rp.can_moderate_topics = 1 AND p.slug = 'topics.moderate')
     OR (rp.auto_publish_topics = 1 AND p.slug = 'topics.publish')
     OR (rp.can_post_articles   = 1 AND p.slug = 'articles.create'))
 WHERE rp.role IN ('client', 'employee', 'leader');

-- 3) Pre-approved people (users.is_preapproved = 1) used to skip review. They keep that through a permanent per-person allow.
--    An existing override for the same person and permission (even a deny) is never replaced.
INSERT IGNORE INTO user_overrides (user_id, permission_id, effect, expires_at, reason, granted_by)
SELECT u.id, p.id, 'allow', NULL, 'Migrated from the pre-approved flag (update 5)', NULL
  FROM users u
  JOIN permissions p ON p.slug IN ('topics.publish', 'articles.publish')
 WHERE u.is_preapproved = 1
   AND u.legacy_admin_id IS NULL;

-- 4) Checks (run these SELECTs by hand, they change nothing):
--    a) accounts that still have no role (should be 0 rows, except staff logins):
--       SELECT id, name, email, role FROM users WHERE id NOT IN (SELECT user_id FROM user_roles);
--    b) who can now publish without review (look for anyone you did not expect):
--       SELECT u.id, u.name, r.name AS role FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
--        JOIN role_grants g ON g.role_id = r.id JOIN permissions p ON p.id = g.permission_id AND p.slug IN ('topics.publish','articles.publish');
--       SELECT o.user_id, p.slug FROM user_overrides o JOIN permissions p ON p.id = o.permission_id
--        WHERE o.effect = 'allow' AND p.slug IN ('topics.publish','articles.publish');
-- 5) Old 'admin' accounts moved to High Board (can moderate and publish topics and publish articles, no dashboard access):
--       SELECT id, name, email FROM users WHERE role = 'admin' AND legacy_admin_id IS NULL;
