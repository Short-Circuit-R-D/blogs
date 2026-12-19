-- migration_027_tag_position.sql
-- Keeps the author's tag order. Position 0 is the article's primary tag, which is also mirrored into the old
-- articles.tag column so the current public pages (filter chips, topic follows, search) keep working unchanged.
-- Safe to re-run. Requires migration_021.

ALTER TABLE article_tags ADD COLUMN IF NOT EXISTS position TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER tag_id;
ALTER TABLE article_tags ADD KEY IF NOT EXISTS idx_article_tags_pos (article_id, position);

-- Existing rows: position 0 = the tag that matches the article's current articles.tag, the rest follow.
UPDATE article_tags atg
JOIN articles a ON a.id = atg.article_id
JOIN tags t ON t.id = atg.tag_id AND t.name = a.tag
SET atg.position = 0;
