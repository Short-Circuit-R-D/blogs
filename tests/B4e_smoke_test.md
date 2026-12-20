# B4e smoke test (update 5): community pages on the permission engine

I could not run PHP in the environment where this update was written, so nothing below has been executed yet.
Run it on a COPY of the site first (your test copy with the demo accounts), then on live.

## 0. Before you start
- `php -l` every changed file (list in INSTALL-UPDATE-5.md). Any "Parse error" stops the update.
- Back up the database and the files.

## 1. What each role should be able to do
Taken from the `role_grants` of the test dump (the live database may differ; run migration_029 first).

| Role | topics.create | topics.update_own | topics.moderate | topics.publish | articles.create | articles.update_own | articles.publish | articles.review |
|---|---|---|---|---|---|---|---|---|
| Super Admin | yes | yes | yes | yes | yes | yes | yes | yes |
| Admin | yes | yes | yes | yes | yes | yes | yes | yes |
| Editor | yes | yes | - | - | yes | yes | yes | yes |
| Reviewer | - | - | - | - | - | - | - | yes |
| Leader | yes | - | - | - | yes | yes | - | - |
| Employee (SC) | yes | - | - | - | yes | yes | - | - |
| Author | yes | yes | - | - | yes | yes | - | - |
| Client | yes | - | - | - | - | - | - | - |
| High Board (site account) | yes | - | yes | yes | yes | yes | yes | - |

Expected behaviour for the roles you listed:

| Role | Post a topic | Edit own topic | Topic goes live | Moderate (/moderate) | Submit an article | Article goes live |
|---|---|---|---|---|---|---|
| Author | yes | yes | after review | 403 | yes | after review |
| Client | yes | NO (no topics.update_own) | after review | 403 | 403 | n/a |
| Employee (SC) | yes | NO | after review | 403 | yes | after review |
| High Board | yes | NO | immediately | yes | yes | immediately |
| Editor | yes | yes | after review | 403 | yes | immediately (articles.publish) |

"403" = the plain "Your account does not currently have permission" page. A signed-out visitor is sent to the login page instead.

## 2. Steps (do each as the person named, through the real login form)
1. **Topic, normal user (Author):** My Account > Post a New Topic > submit. Expect "pending", visible only to the author and to someone who can moderate. Open `topic.php?slug=...` signed out: 404.
2. **Moderation (High Board):** `/moderate` lists it > Accept. The author gets the email. Topic now visible signed out.
3. **Auto-publish (High Board):** post a topic. Expect it live at once.
4. **Client:** post a topic (works), then try `topic_new.php?id=<own topic>`: 403. My Account must not show an Edit link. `article_new.php`: 403 and no "My Articles" box.
5. **Article, normal user (Author):** Write an Article > Submit for Review. Check in the database: one new row in `articles` (is_published = 0, status = pending_review), one row in `article_revisions` (revision_no 1, is_initial 1, status pending), nothing new in `article_submissions`. The article must NOT be visible on the public site and NOT in `sitemap-articles.xml`.
6. **Edit while pending (Author):** My Account > Edit > change the text > resubmit. Same revision row updated, still pending.
7. **Review (Reviewer or Editor, dashboard):** Admin > Article Submissions shows it under Pending. Try "Request changes" with a note: the author gets the email, status shows "Changes requested" on My Account with the note, Edit link visible. Resubmit, then Approve with a tag and a category: article is live, `articles.live_revision_id` = that revision, file `art/articles/<slug>-<id>.md` exists, `article_reviews` has a row.
8. **Self review:** as the same person who wrote it (an Editor), Approve must be refused ("You cannot review your own submission") while `review.self_review_allowed` is off.
9. **Auto-publish article (Editor):** submit an article through the public form. It goes live at once (no review row) and already has the category picked on the form.
9b. **Category is mandatory (update 5b):** the form must refuse to submit without a category. In the review screen the author's category is pre-selected; Approve with no category selected must be refused. In the database, `SELECT * FROM article_categories WHERE article_id = <id>` has one row with `is_primary = 1` for every article you published through the form.
10. **Both sessions in one browser:** sign in to the dashboard as the Editor and to the public site as the Client in the same browser. As the Client page, `topic_new` must still treat you as the Client (topic belongs to the Client, article form is 403). Dashboard pages must still act as the Editor.
11. **Switches (Admin > Settings):**
    - `community.topics_enabled` OFF: `/topics`, `/topic?slug=`, `/topic_new`, `/moderate` return 404; the "Community" and "Moderate" menu links disappear; My Account has no "Community Topics" box; `sitemap-topics.xml` returns 404 and the file is deleted; `robots.txt` no longer lists it; the main sitemap has no topics. Article pages and article-topic following (`topic_subscribe`) keep working.
    - `community.articles_enabled` OFF: `article_new.php` returns 404; My Account has no "My Articles" box; upload stays allowed only for topic writers.
    - Turn both ON again and check everything returns.
12. **Image upload:** a Client can upload an image while writing a topic; an Author can while writing an article; someone with neither permission gets "Your account cannot upload images."

## 3. Database checks after step 5-7
```sql
SELECT id, slug, is_published, status, live_revision_id FROM articles ORDER BY id DESC LIMIT 5;
SELECT id, article_id, revision_no, is_initial, status FROM article_revisions ORDER BY id DESC LIMIT 5;
SELECT * FROM article_reviews ORDER BY id DESC LIMIT 5;
```
