# Phase 3 — role editor, tags, categories, review with categories, settings

**Install after Phase 1 and Phase 2.** Several files here replace the Phase 2 versions of the same name
(`admin/roles.php`, `partials_header.php`, `dashboard.php`, `users.php`, `user_edit.php`, `article_submissions.php`).
Tested on MariaDB 10.11 + PHP 8.3 with your real schema and sample data: 57 tag/category service tests, 53 Phase 3
browser-level tests, and the 51 + 42 Phase 2 tests re-run on top (all passing). Not tested: your real data, your live
hosting, real email sending.

## Install (cPanel)
1. Back up the database and the current PHP files.
2. phpMyAdmin → Import `db/migration_027_tag_position.sql` (adds the tag order column; safe to re-run).
3. Upload `includes/` and `admin/` over the project.
4. Sign in as Super Admin. New menu items appear for whoever has the permission: **Tags, Categories, Suggestions,
   Tag & categorize, Settings**, and **Roles** is now an editor.

## What you can do now
- **Roles & permissions (Roles):** create a role (name, short name, level), tick any of the 69 permissions in groups,
  rename, delete (custom roles with nobody in them). Built-in roles can be edited except Super Admin. You can only tick
  permissions you hold yourself, and only manage roles below your own level.
- **Per-person permissions (Users → Permissions):** add a custom allow or deny with an optional expiry date and reason, see
  exactly what the person can do and why (role / custom / result), and set a **reviewer scope** (no ticks = all categories).
- **Tags:** create, rename, switch off, merge several into one, delete; synonyms feed the automatic suggestions.
  Renaming or merging updates every article that uses the tag.
- **Categories:** create, rename, reorder, switch off, and a **delete wizard**: a category in use cannot be deleted until you
  choose to move its articles to another category or remove it from them (the database refuses otherwise).
- **Tag & categorize (existing articles):** a work list of articles without a category / without tags, with one-click tag
  suggestions from the article text (no AI) and category choices; saves 20 at a time.
- **Review queue (Article submissions):** the reviewer now sets the **tags and the category** when approving. Everything is
  checked before publishing, so nothing goes live without them: tag min/max, category required, one or several categories,
  reviewer scope. Reviewers cannot approve their own submission.
- **Suggestions:** inbox where category suggestions are accepted (a new name creates the category) or ignored.
- **Settings:** tag min/max, free vs controlled tags, tag suggestions on/off, categories per article, category required,
  suggestions on/off, community switches, self-review, edits-need-review, API token lifetime. Changes apply immediately.
  (The community and edits-need-review switches are stored now; they start doing something in Phase 4.)

## Things to know
- The classic **admin article form** still has a single "tag" box. It now means the article's **primary tag**: it moves to the
  front of the article's tags and the other tags stay. In controlled-list mode a tag you are not allowed to create is ignored.
- The old `articles.tag` column is kept equal to the primary tag, so the public site (filter chips, topic follows, search)
  works exactly as before.
- The review queue still reads the existing `article_submissions` table, because the author-side form is not changed yet.
  "Request changes", edit requests that leave the live article untouched, the author's tag picker and category suggestion
  box, and public category/tag pages come in **Phase 4** — the script that moves old submissions into revisions moves
  there too, since it only makes sense together with that form.
- Scoped reviewers can only assign categories inside their scope. Hiding pending items by suggested category starts once
  authors can suggest a category (Phase 4); until then scoped reviewers still see all pending submissions.
- Existing articles are not auto-categorized: use **Tag & categorize**.

## Rollback
Restore the PHP files and database from your backup. (Migration 027 only adds a column and an index.)
