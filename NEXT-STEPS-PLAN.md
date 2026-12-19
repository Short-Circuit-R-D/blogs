# Articles platform: plan for the next steps

Status key: DONE / NEXT / LATER
Updated 14 November 2026 after checking the plan against `blogs2.zip` and the database dump. B4a to B4d and the core of B6 written in update 5 (not yet run: no PHP was available). Update 5/5b/6 passed the self test on 14 November (151 checks). Update 7 adds live-article editing and the /art permissions.

## Phase A: Verification (the "not yet tested" items) - DONE
- A1. Sign in as editor, reviewer, author, admin through the real login form, open pages, check the 403 page and the menu. DONE (editor, reviewer, author, admin, super admin)
- A2. Submit the admin forms: settings, create/edit role, assign roles, per-person overrides (allow, deny, expiry), reviewer scope. DONE
- A3. Escalation and safety: admin granting Super Admin, self-promotion, last Super Admin, deactivation takes effect at once. DONE
- A4. Result: 71 of 71 checks pass. One real bug found and fixed (CSRF accepted an empty token) -> sc-update-3.zip.
- A5. Still only you can test: the same screens on the live server and cPanel. NEXT (yours)

## Phase B: Security and access gaps
- B1. Login attempt limit on /admin/login (5 tries / 15 min per username, 30 per IP). DONE (update 4, confirmed in admin/login.php)
- B2. Role picker when creating staff in the old Staff screen. DONE (update 4, confirmed in admin/admin_edit.php)
- B3. Authors and `admin.access`. DONE (decision, no code change)
  - Decision: Authors do NOT get `admin.access`. Dashboard roles stay Super Admin, Admin, Editor, Reviewer.
  - Why: an Author has no staff login (`admin_users` row), so the dashboard could not open for them anyway.
  - Consequence: Authors write only through the public article form (`public/article_new.php`). That form still uses the old `users.role` check, so Authors cannot really use the new permissions until B4 is done.
  - Check: confirm on the live database that no Author-type account was given `admin.access` by an override.
- B4. Community pages move to the new permission engine. WRITTEN in update 5 (B4a to B4d); B4e and your own testing NEXT
  - B4a. DONE (written). `currentUserId()` falls back to the public sign-in; admin session wins. Public pages use `userCan(publicUserId(), ...)` explicitly.
  - B4b. DONE (written). Both switches are read: 404 pages, hidden links and forms, topics sitemap not generated (file deleted, URL 404, out of robots.txt).
  - B4c. DONE (written). `topic_new` -> `topics.create` (edit own -> `topics.update_own`), `moderate` and unapproved view -> `topics.moderate`, auto-publish -> `topics.publish`. `topic_subscribe` left as a sign-in check (it follows article topics, not Community topics). Also moved: `account`, `upload_image`, header menu.
  - B4d. DONE (written). Decision: submissions go to the revision tables. `article_new` -> `articles.create`; `articles.publish` publishes at once. Pre-approved users carried over by migration_029 as allow overrides.
  - B4e. NEXT (yours): run `tests/B4e_smoke_test.md` on the test copy, then live. Also run migration_029 and `db/migrate_submissions_to_revisions.php` (INSTALL-UPDATE-5.md).
- B5. /art editor moves to the new permission engine. WRITTEN in update 7 (needs your test)
  - Every endpoint needs `articles.create`, `update_own` or `update_any` (Reviewer is out). Saving a CMS article needs `update_any`, or `update_own` on your own. Editing a LIVE article there also needs `articles.publish` (otherwise use the Edit form on the site, which is reviewed). Listing/opening files: staff with `view_any`/`update_any` see all, others see drafts and their own. Deleting free-standing drafts: `delete_any` or `update_any`.
  - Known limit: free-standing draft files have no owner, so anyone allowed into the editor can open or overwrite another person's free-standing draft. Only linked article files are protected per owner.
  - Dashboard sessions created before update 7 may need one sign-out/sign-in so the session carries the staff user id.

## Phase C: Content and data
- C1. Bulk-categorize the existing articles. NEXT
  - The screen already exists: Admin > article_taxonomy (filters "needs categories" and "needs tags").
  - Run `SELECT * FROM v_articles_missing_categories;` on the live database to see how many are left. In the test dump every live article already has a category.
- C2. Fill the remaining category descriptions. In the dump all five are still empty; check the live server.
- C3. Re-check the Phase 3 plan items not yet compared against the build (needs your go-ahead to re-read the plan file). LATER

## Open questions from update 5
- Q1. ANSWERED: editing stays modular (permission `topics.update_own` / `articles.update_own`, given per role), and an edit by a role that cannot publish needs approval again. Topics already behave this way. Editing a LIVE article as a new reviewed revision is still to build (B6).
- Q2. ANSWERED and built (update 5b): an article never goes live without a category. The public form requires one, the review screen preselects it, and `awApprove()` refuses to publish without one, including auto-publish. Still open: staff publishing from `admin/article_edit` when `categories.required_for_publish` is switched off.

## Phase B2: Fallout items found while documenting (new)
- B6. Review workflow. DECIDED: revision pipeline. Written in update 5: `includes/article_workflow.php` and the review screen `admin/article_submissions.php` (new articles and revisions, approve / request changes / reject, notes, emails). Update 7 adds authors editing their LIVE article: a new version (2, 3, ...) that waits for review while the live text stays as it is; people with `articles.publish`, or the setting `review.edits_need_review` turned off, publish their edit at once. Still open: public queries still read `is_published` (kept in step), `v_review_queue` is not used, no side-by-side comparison on the review screen. WRITTEN (needs your test)
- B7. API: `api_keys` is empty and the API still uses one shared `API_TOKEN`; the per-key JWT design is not built. LATER
- B8. Legacy cleanup once B4 and B6 are tested on live (deprecated functions are already marked in `community_content.php` and `auth_user.php`): `users.role`, `role_permissions`, `article_submissions`, `topic_subscriptions`, `articles.tag`, `articles.is_published` via migration_026. LATER
- B9. `tag_follows` has a table but no PHP yet (replaces `topic_subscriptions`). LATER

## Phase D: Release hygiene
- D1. Keep a dated backup before each upload and one file list per update (already in each INSTALL file). ONGOING
- D2. Remove test accounts if you created any on live. ONGOING
- D3. After delivery: rotate secrets again if config.php was shared once more. ONGOING

## Phase E: Diagrams (after B4 and its fallout are finished)
- E1. Permission decision flow (active? super admin? roles + allow - deny, unknown slug denied).
- E2. Article lifecycle as built (submission, review, revision, live) once B6 is decided.
- E3. Refresh the system map and the two table diagrams in the documentation if B4/B6 change them.
