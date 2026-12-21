-- Update 8: Community becomes a Q&A board (question -> answers -> threaded replies, votes, accepted answer).
-- Make a database backup first. Run once on the live database (phpMyAdmin > SQL).
--
-- You do NOT have to run this by hand: the site creates all of this on the first Community page load
-- (includes/community_qa.php -> cqEnsureSchema(), idempotent). This file is the same thing in plain SQL,
-- for people who prefer to run migrations themselves or whose DB user cannot ALTER at runtime.
-- If you run it yourself, run it ONCE (ADD COLUMN has no IF NOT EXISTS on MySQL).

SET NAMES utf8mb4;

-- 1) Counters and state on the question (existing table discussion_topics)
ALTER TABLE discussion_topics
  ADD COLUMN view_count       INT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN score            INT NOT NULL DEFAULT 0,
  ADD COLUMN answer_count     INT UNSIGNED NOT NULL DEFAULT 0,
  ADD COLUMN accepted_post_id INT UNSIGNED DEFAULT NULL,
  ADD COLUMN is_locked        TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN last_activity_at DATETIME DEFAULT NULL;

UPDATE discussion_topics SET last_activity_at = COALESCE(decided_at, created_at) WHERE last_activity_at IS NULL;

ALTER TABLE discussion_topics
  ADD KEY idx_topic_activity (status, last_activity_at),
  ADD KEY idx_topic_score (status, score);

-- 2) Answers and replies in ONE table.
--    kind = 'answer' : a direct answer to the question (parent_id and root_id are NULL)
--    kind = 'reply'  : a reply to an answer or to another reply
--                      parent_id = the post being replied to, root_id = the answer the whole thread hangs off,
--                      depth = 1 for a reply to an answer, 2 for a reply to that reply, ... (shown indented up to 3)
CREATE TABLE IF NOT EXISTS community_posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  topic_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  kind ENUM('answer','reply') NOT NULL DEFAULT 'answer',
  parent_id INT UNSIGNED DEFAULT NULL,
  root_id INT UNSIGNED DEFAULT NULL,
  depth TINYINT UNSIGNED NOT NULL DEFAULT 0,
  body TEXT NOT NULL,
  score INT NOT NULL DEFAULT 0,
  is_accepted TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('visible','hidden') NOT NULL DEFAULT 'visible',
  hidden_by VARCHAR(120) DEFAULT NULL,
  hidden_at DATETIME DEFAULT NULL,
  edited_at DATETIME DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_post_topic (topic_id, kind, status),
  KEY idx_post_root (root_id),
  KEY idx_post_parent (parent_id),
  KEY idx_post_user (user_id, created_at),
  CONSTRAINT fk_cpost_topic FOREIGN KEY (topic_id) REFERENCES discussion_topics(id) ON DELETE CASCADE,
  CONSTRAINT fk_cpost_user  FOREIGN KEY (user_id)  REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3) One vote per person per question/post (+1 or -1). Changing your mind updates the same row.
CREATE TABLE IF NOT EXISTS community_votes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  target_type ENUM('topic','post') NOT NULL,
  target_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  value TINYINT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_vote (target_type, target_id, user_id),
  KEY idx_vote_user (user_id),
  CONSTRAINT fk_cvote_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4) New permissions (Dashboard > Roles shows them under the same group as topics.create).
INSERT IGNORE INTO permissions (slug, label, group_name, is_sensitive, sort_order)
SELECT 'community.answer', 'Answer questions and reply in Community', COALESCE(MAX(group_name), 'Community'), 0, 20 FROM permissions WHERE slug = 'topics.create';
INSERT IGNORE INTO permissions (slug, label, group_name, is_sensitive, sort_order)
SELECT 'community.vote', 'Vote on questions, answers and replies', COALESCE(MAX(group_name), 'Community'), 0, 21 FROM permissions WHERE slug = 'topics.create';
INSERT IGNORE INTO permissions (slug, label, group_name, is_sensitive, sort_order)
SELECT 'community.moderate_posts', 'Hide/restore answers and replies, lock questions, accept any answer', COALESCE(MAX(group_name), 'Community'), 1, 22 FROM permissions WHERE slug = 'topics.create';

-- 5) Who gets them: everyone who may already post a question may answer and vote;
--    everyone who may moderate topics may moderate answers and replies. ADD ONLY - nothing is removed.
INSERT IGNORE INTO role_grants (role_id, permission_id, granted_by)
SELECT g.role_id, np.id, NULL FROM role_grants g
  JOIN permissions op ON op.id = g.permission_id AND op.slug = 'topics.create'
  JOIN permissions np ON np.slug IN ('community.answer', 'community.vote');
INSERT IGNORE INTO role_grants (role_id, permission_id, granted_by)
SELECT g.role_id, np.id, NULL FROM role_grants g
  JOIN permissions op ON op.id = g.permission_id AND op.slug = 'topics.moderate'
  JOIN permissions np ON np.slug = 'community.moderate_posts';

-- Checks (change nothing):
--   SELECT p.slug, COUNT(*) AS roles FROM role_grants g JOIN permissions p ON p.id = g.permission_id WHERE p.slug LIKE 'community.%' GROUP BY p.slug;
--   SELECT COUNT(*) FROM community_posts;
