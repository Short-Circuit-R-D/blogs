-- The body of every article is stored in a Markdown file.  This column holds
-- a project-relative, validated path such as "art/articles/cri.md".
ALTER TABLE articles ADD COLUMN markdown_path VARCHAR(500) DEFAULT NULL AFTER excerpt;
