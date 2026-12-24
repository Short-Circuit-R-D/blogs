-- Migration 032:
--   1. Homepage section toggle switches in site_settings
--   2. Rename 'client' role to 'user' (roles, users, role_permissions, trigger)
--   3. Add articles.manage_images & comments.manage permissions
--   4. Soft-delete columns for article_comments and community_posts
--   5. Bilingual AR/EN columns for articles

-- 1. Homepage section toggles
INSERT IGNORE INTO site_settings (setting_key, setting_value, value_type, label, description, group_name) VALUES
  ('home.show_hero',        '1', 'bool', 'Hero & Spotlight section',     'Show the top hero banner, search bar, featured article spotlight, and KPI strip.', 'homepage'),
  ('home.show_latest',      '1', 'bool', 'Featured & Latest Guides',     'Show the featured/latest articles grid on the homepage.',                          'homepage'),
  ('home.show_categories',  '1', 'bool', 'Browse by Category',           'Show the category cards grid on the homepage.',                                    'homepage'),
  ('home.show_standards',   '1', 'bool', 'Lighting Standards Reference', 'Show the dark standards cards band on the homepage.',                              'homepage'),
  ('home.show_terminology', '1', 'bool', 'Terminology Matrix',           'Show the cross-standard terminology table inside the Standards band.',             'homepage'),
  ('home.show_tools',       '1', 'bool', 'Lighting Design Tools',        'Show the tools grid section on the homepage.',                                     'homepage'),
  ('home.show_events',      '1', 'bool', 'Events & Exhibitions',         'Show the events carousel & photo galleries on the homepage.',                      'homepage');

-- 2. Rename 'client' role to 'user'
UPDATE roles
   SET slug = 'user',
       name = 'User',
       description = 'Site account: standard user.'
 WHERE slug = 'client';

ALTER TABLE users MODIFY role ENUM('user','client','employee','leader','admin') NOT NULL DEFAULT 'user';
UPDATE users SET role = 'user' WHERE role = 'client';
ALTER TABLE users MODIFY role ENUM('user','employee','leader','admin') NOT NULL DEFAULT 'user';

UPDATE role_permissions SET role = 'user' WHERE role = 'client';

DROP TRIGGER IF EXISTS trg_users_default_role;
CREATE TRIGGER trg_users_default_role AFTER INSERT ON users
FOR EACH ROW
  INSERT IGNORE INTO user_roles (user_id, role_id)
  SELECT NEW.id, r.id FROM roles r WHERE r.slug = IF(NEW.role = 'admin', 'high_board_member', NEW.role);

-- 3. New permissions
INSERT IGNORE INTO permissions (slug, label, group_name, is_sensitive, sort_order) VALUES
  ('articles.manage_images', 'Upload article main image and cover',                                           'Articles',  0, 19),
  ('comments.manage',        'Manage comments (hide active comments in articles & community chat)',            'Community', 1, 63);

UPDATE permissions
   SET label = 'Permanently delete any comment (Super Admin enforced)'
 WHERE slug = 'comments.delete_any';

-- Grant articles.manage_images to admin & editor
INSERT IGNORE INTO role_grants (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'articles.manage_images'
 WHERE r.slug IN ('admin', 'editor');

-- Grant comments.manage to admin by default (configurable for any role in Roles & Permissions UI)
INSERT IGNORE INTO role_grants (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'comments.manage'
 WHERE r.slug = 'admin';

-- Ensure standard users can delete their own comments (soft-delete)
INSERT IGNORE INTO role_grants (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.slug = 'comments.delete_own'
 WHERE r.slug IN ('user', 'employee', 'leader', 'author', 'reviewer', 'editor', 'admin');

-- 4. Comment soft-delete columns
ALTER TABLE article_comments
  ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER body,
  ADD COLUMN deleted_by INT(10) UNSIGNED NULL AFTER is_active,
  ADD COLUMN deleted_at DATETIME NULL AFTER deleted_by,
  ADD COLUMN deleted_reason VARCHAR(20) NULL AFTER deleted_at;

ALTER TABLE community_posts
  ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER status,
  ADD COLUMN deleted_by INT(10) UNSIGNED NULL AFTER hidden_at,
  ADD COLUMN deleted_reason VARCHAR(20) NULL AFTER deleted_by;

UPDATE community_posts SET is_active = IF(status = 'visible', 1, 0);

-- 5. Bilingual AR/EN columns for articles
ALTER TABLE articles
  ADD COLUMN title_ar VARCHAR(160) NULL AFTER title,
  ADD COLUMN excerpt_ar VARCHAR(300) NULL AFTER excerpt,
  ADD COLUMN tag_ar VARCHAR(40) NULL AFTER tag,
  ADD COLUMN intro_ar TEXT NULL AFTER intro,
  ADD COLUMN markdown_path_ar VARCHAR(500) NULL AFTER markdown_path,
  ADD COLUMN why_text_ar TEXT NULL AFTER why_text,
  ADD COLUMN physical_text_ar TEXT NULL AFTER physical_text,
  ADD COLUMN physio_text_ar TEXT NULL AFTER physio_text,
  ADD COLUMN psycho_text_ar TEXT NULL AFTER psycho_text,
  ADD COLUMN formula_note_ar VARCHAR(255) NULL AFTER formula_note,
  ADD COLUMN simulator_label_ar VARCHAR(120) NULL AFTER simulator_label;
