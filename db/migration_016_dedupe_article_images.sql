-- Migration 016 -- remove duplicate article images
--
-- Two files in uploads/articles/ were byte-for-byte copies of another file and
-- have been deleted from the project:
--   "Office_(Unsplash) (1).jpg"  ->  kept: "Office_(Unsplash).jpg"
--   "3a28e6d8ce461bfd.png"       ->  kept: "Colour_Combinations_Chart.png"
--
-- RUN THIS BEFORE (or together with) deploying the cleaned uploads folder, so no
-- article is left pointing at a file that no longer exists.
--   mysql -u youruser -p your_db < migration_016_dedupe_article_images.sql
-- Safe to run more than once.

UPDATE articles SET image_url = 'articles/Office_(Unsplash).jpg'
 WHERE image_url IN ('articles/Office_(Unsplash) (1).jpg', 'uploads/articles/Office_(Unsplash) (1).jpg');
UPDATE articles SET article_cover_url = 'articles/Office_(Unsplash).jpg'
 WHERE article_cover_url IN ('articles/Office_(Unsplash) (1).jpg', 'uploads/articles/Office_(Unsplash) (1).jpg');

UPDATE articles SET image_url = 'articles/Colour_Combinations_Chart.png'
 WHERE image_url IN ('articles/3a28e6d8ce461bfd.png', 'uploads/articles/3a28e6d8ce461bfd.png');
UPDATE articles SET article_cover_url = 'articles/Colour_Combinations_Chart.png'
 WHERE article_cover_url IN ('articles/3a28e6d8ce461bfd.png', 'uploads/articles/3a28e6d8ce461bfd.png');

UPDATE tools SET image_url = 'articles/Office_(Unsplash).jpg'
 WHERE image_url IN ('articles/Office_(Unsplash) (1).jpg', 'uploads/articles/Office_(Unsplash) (1).jpg');
UPDATE tools SET image_url = 'articles/Colour_Combinations_Chart.png'
 WHERE image_url IN ('articles/3a28e6d8ce461bfd.png', 'uploads/articles/3a28e6d8ce461bfd.png');
