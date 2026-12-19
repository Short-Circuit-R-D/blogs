# Update 5: community pages on the permission engine (B4a to B4d, and the core of B6)

Decision used: community article submissions go into the revision tables (`articles` + `article_revisions` + `article_reviews`).
**Not tested by running PHP** (no PHP in the environment that wrote it). It was checked by reading the code, a bracket check of every file and a duplicate-function check. Run `php -l` and `tests/B4e_smoke_test.md` before live.

## What changed
- **B4a** `includes/permissions.php`: `currentUserId()` now falls back to the public sign-in. The dashboard session always wins. A dashboard session without a linked user never falls back to a public account. New `publicUserId()`. Public pages use `userCan(publicUserId(), ...)` on purpose, so a browser holding both sessions can never mix identities.
- **B4b** the two switches are read now: `includes/auth_user.php` (`communityTopicsEnabled()`, `communityArticlesEnabled()`, `requireCommunityTopics()`, `requireCommunityArticles()`). Topics off: `topics`, `topic`, `topic_new`, `moderate` return 404, menu links and the My Account box disappear, the topics sitemap is not generated (file deleted, URL 404, removed from robots.txt and the main sitemap). Articles off: `article_new` returns 404 and the My Account box disappears. The dashboard screens are not affected by these two public switches.
- **B4c** topic pages: `topic_new` needs `topics.create` (editing your own topic needs `topics.update_own`); auto-publish = `topics.publish`; `moderate` and viewing someone else's unapproved topic need `topics.moderate`. `topic_subscribe` is unchanged: it follows article topics (not Community topics), it only needs a sign-in and is not tied to the Community switch. Also moved: `upload_image`, the menu in `partials_header`, and `account`.
- **B4d / B6** `public/article_new.php` needs `articles.create` and writes a new `articles` row (not public, `status = pending_review`) plus revision 1. `articles.publish` publishes at once. `includes/article_workflow.php` is new (`awSubmitNew`, `awResubmit`, `awApprove`, `awDecide`, `awNotify`). `admin/article_submissions.php` now reviews revisions: Approve & Publish, Request changes, Reject.
- Legacy functions (`requirePermission`, `roleCan`, `userCanSubmitArticles`, `publishArticleSubmission`, ...) are still in the code, marked deprecated, and no page calls them. They go in B8.

## Behaviour changes you should know about
1. **Editing own topics now needs `topics.update_own`.** In the test dump only Super Admin, Admin, Editor and Author have it. Client, Employee, Leader and High Board can post but no longer edit their own topics. If you want that back, tick `topics.update_own` for those roles in Admin > Roles.
2. **Who moderates is now decided by `topics.moderate`.** In the test dump only Super Admin, Admin and High Board have it. A "Leader" who moderated before loses it unless the live Roles tick-box carried over (migration_029, step 2, does this).
3. **Auto-published articles get no category** (same as before). The reviewer screen sets tags and category; auto-publish has no reviewer. They show up in `v_articles_missing_categories` and in Admin > article_taxonomy (C1).
4. **Old "rejected" submissions become "changes requested"**, because the old rejection meant "edit and resubmit". A new "Reject" is final (the author cannot edit it).
5. Editing an already published community article (a revision 2) is not offered to authors yet. The review screen can approve such revisions (for example the one in the test dump), and approving one rewrites the article's Markdown file.

## Install (in this order)
1. Back up the database and the site files (D1).
2. Upload the files in this zip over the site (same paths). Files: `includes/permissions.php`, `includes/auth_user.php`, `includes/article_workflow.php` (new), `includes/community_content.php`, `includes/sitemap_build.php`, `public/robots.php`, `public/sitemap.php`, `public/topics.php`, `public/topic.php`, `public/topic_new.php`, `public/moderate.php`, `public/article_new.php`, `public/account.php`, `public/upload_image.php`, `public/partials_header.php`, `admin/article_submissions.php`, `db/migration_029_community_permissions.sql` (new), `db/migrate_submissions_to_revisions.php` (new), `tests/B4e_smoke_test.md` (new).
3. Run `db/migration_029_community_permissions.sql` once (phpMyAdmin). Then run its check queries at the bottom. Look at who can publish without review, and at the old "admin" accounts that became High Board.
4. Move old submissions: `php db/migrate_submissions_to_revisions.php` (dry run, changes nothing), read the list, then `php db/migrate_submissions_to_revisions.php --apply`. If you have no terminal in cPanel, ask me for a web-run version.
5. Run `tests/B4e_smoke_test.md`.

Do step 3 and 4 BEFORE people use the site on the new files, or accounts created before the permission engine can lose posting rights and old pending submissions will not show in the review queue.

## Roll back
Put the old files back. The migration only adds rows (INSERT IGNORE), the revision script only adds rows and sets `article_submissions.article_id` on moved pending/rejected rows. The old pages read `article_submissions`, so reset those markers first if you roll back: `UPDATE article_submissions SET article_id = NULL WHERE status IN ('pending','rejected');` (then the moved articles stay as hidden rows, delete them in Admin > Articles if you do not want them).

## Update 5b (category is mandatory)
Changed files: `includes/article_workflow.php`, `public/article_new.php`, `admin/article_submissions.php`, `tests/B4e_smoke_test.md`, `NEXT-STEPS-PLAN.md`. Upload them over update 5. No new migration. The public article form now has a required Category; the review screen pre-selects it and saves category and tags first; `awApprove()` refuses to publish without a category, so auto-publish cannot skip it either. Old migrated submissions have no category, so a reviewer must pick one when approving.
