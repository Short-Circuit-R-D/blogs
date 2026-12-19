-- Admin forgot-password: one-time reset token columns on admin_users.
-- Safe to run twice; the app also adds these columns automatically on first use.
SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_users' AND COLUMN_NAME = 'reset_token_hash');
SET @s1 := IF(@c1 = 0, 'ALTER TABLE admin_users ADD COLUMN reset_token_hash VARCHAR(64) DEFAULT NULL', 'SELECT 1');
PREPARE p1 FROM @s1; EXECUTE p1; DEALLOCATE PREPARE p1;
SET @c2 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_users' AND COLUMN_NAME = 'reset_expires_at');
SET @s2 := IF(@c2 = 0, 'ALTER TABLE admin_users ADD COLUMN reset_expires_at DATETIME DEFAULT NULL', 'SELECT 1');
PREPARE p2 FROM @s2; EXECUTE p2; DEALLOCATE PREPARE p2;
