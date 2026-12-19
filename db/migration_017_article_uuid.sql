-- Migration 017 -- public UUID for every article
--
-- Adds articles.uuid (RFC 4122 version 4, generated in PHP). The integer id stays
-- the primary key used by comments, ranges and the editor; the UUID is only the
-- permanent public identifier (opened later via /a/{uuid}).
--
-- RUN ORDER (important):
--   1. mysql -u youruser -p your_db < migration_017_article_uuid.sql
--   2. php db/backfill_article_uuids.php        (fills the existing articles)
--   3. deploy / keep the new code
-- The new code also works if step 1 has not run yet (it just skips the UUID),
-- so deploying in the "wrong" order never breaks article creation.
--
-- Run ONCE: MySQL has no "ADD COLUMN IF NOT EXISTS", a second run errors with
-- "Duplicate column name 'uuid'" and changes nothing.
-- Fresh installs from db/schema.sql already have the column: skip this file.
--
-- The column stays NULL-able on purpose until the backfill is verified:
--   SELECT COUNT(*) FROM articles WHERE uuid IS NULL;      -- must be 0
-- (a UNIQUE index allows several NULLs, so the migration itself is safe).

ALTER TABLE articles ADD COLUMN uuid CHAR(36) DEFAULT NULL AFTER id;
ALTER TABLE articles ADD UNIQUE KEY uq_articles_uuid (uuid);
