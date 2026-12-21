-- Only needed if the DB user cannot ALTER at runtime. Run once, after migration_030.
ALTER TABLE discussion_topics ADD COLUMN post_type VARCHAR(20) NOT NULL DEFAULT 'discussion';
CREATE TABLE IF NOT EXISTS community_reactions (
  target_type ENUM('topic','post') NOT NULL, target_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL,
  reaction VARCHAR(10) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (target_type, target_id, user_id, reaction),
  CONSTRAINT fk_creact_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO community_reactions (target_type, target_id, user_id, reaction)
  SELECT target_type, target_id, user_id, IF(value > 0, 'like', 'dislike') FROM community_votes;
