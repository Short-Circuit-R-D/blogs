# Update 9: Community discussions (replaces the Q&A logic of update 8)
Install update 8 first. Back up the database, then upload these files over the old ones.
Tables update on the first Community page load (or run db/migration_031_community_discussion.sql).
Delete tests/community_qa_selftest.php: it tests the removed voting and accepted answers.
