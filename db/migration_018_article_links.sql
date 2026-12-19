-- Migration 018 -- related articles (two-way links between articles)
--
-- Each link is stored as TWO mirrored rows (A->B and B->A), written in one
-- transaction by includes/article_links.php. Reads stay a simple
-- "WHERE article_id = ?" and each side keeps its own order.
--
-- Run ONCE after migration_017: mysql -u youruser -p your_db < migration_018_article_links.sql
-- (IF NOT EXISTS makes a second run harmless.)
-- Fresh installs from db/schema.sql already have this table: skip this file.
--
-- The "no self-link" and "max 6 per article" rules live in PHP: older MySQL
-- ignores CHECK constraints, so they are not relied on here.
-- The code also works if this migration has not run yet (it just hides the feature).
--
-- Rollback: DROP TABLE article_links;

CREATE TABLE IF NOT EXISTS article_links (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  article_id INT UNSIGNED NOT NULL,
  related_article_id INT UNSIGNED NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_article_pair (article_id, related_article_id),
  KEY idx_related (related_article_id),
  CONSTRAINT fk_link_a FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE,
  CONSTRAINT fk_link_b FOREIGN KEY (related_article_id) REFERENCES articles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
