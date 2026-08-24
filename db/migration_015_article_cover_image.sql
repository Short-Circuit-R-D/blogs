-- Main image is used on article cards; article_cover_url is used on the article page.
ALTER TABLE articles ADD COLUMN article_cover_url VARCHAR(500) DEFAULT NULL AFTER image_url;
