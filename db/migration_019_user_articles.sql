-- Migration 019 — community article submissions (user-written, admin-approved)
--
-- Run ONCE:  mysql -u youruser -p your_db < migration_019_user_articles.sql
-- Uses IF NOT EXISTS where MariaDB/MySQL 8 allow it (same style as migration_006).
-- The new PHP code degrades gracefully until this has run (article pages show
-- "not enabled"; topics keep working).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS article_submissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(160) NOT NULL,
  topic VARCHAR(40) NOT NULL DEFAULT 'Community',
  excerpt VARCHAR(300) NOT NULL,
  markdown MEDIUMTEXT NOT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  reject_reason VARCHAR(300) DEFAULT NULL,
  decided_by VARCHAR(120) DEFAULT NULL,
  decided_at DATETIME DEFAULT NULL,
  article_id INT UNSIGNED DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_sub_status (status),
  KEY idx_sub_user (user_id),
  CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Which roles may submit articles (toggle on admin > Roles & Permissions).
ALTER TABLE role_permissions ADD COLUMN IF NOT EXISTS can_post_articles TINYINT(1) NOT NULL DEFAULT 0;
UPDATE role_permissions SET can_post_articles = 1 WHERE role IN ('employee','leader','admin');

-- Author of a published article (for the byline).
ALTER TABLE articles ADD COLUMN IF NOT EXISTS author_user_id INT UNSIGNED DEFAULT NULL;
