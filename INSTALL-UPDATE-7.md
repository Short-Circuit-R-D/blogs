# Update 7: editing live articles (B6) and /art editor permissions (B5)

Not run by me (no PHP here). Run `php -l` on each changed file, then `tests\run_update5_tests.bat` (the self test now has sections 6b and 9 for this update).

## Files (upload over update 5 / 5b / 6; keep update 6's `public/partials_header.php`)
- `includes/article_workflow.php`, `public/article_new.php`, `public/account.php`, `admin/article_submissions.php`
- `art/includes/cms.php`, `art/index.php`, `art/api/save.php`, `delete.php`, `load.php`, `list.php`, `upload.php`, `import.php`, `export_pdf.php`, `check_link.php`
- `tests/update5_selftest.php`, `tests/run_update5_tests.bat`, `NEXT-STEPS-PLAN.md`
- No database change.

## Editing a live article
- My Account > My Articles: a published article now has an **Edit** link. It opens `article_new.php?article=ID` with the live text.
- Saving creates version 2, 3, ... of that article. **The published text does not change** until the version is approved.
- Roles with `articles.publish` (Editor, High Board, Admin, Super Admin), or everyone when Admin > Settings > "Edits to live articles need review" is off, publish their edit at once. Everyone else sends it to the review queue (Admin > Article Submissions shows it as "Edit . version N"; tags and category are pre-filled from the live article).
- A second save updates the same open edit. If a reviewer asks for changes, the author edits that same version again. A rejected edit is final; a new edit starts a new version.
- Who may edit is modular: `articles.update_own` per role (Author, Employee, Leader, Editor, High Board have it in the test data). Tick or untick it in Admin > Roles.
- Only articles whose text is kept as Markdown can be edited here (all community articles, and articles opened once in the /art editor). Older articles built from the intro/why fields are edited by staff in the dashboard.

## /art editor permissions (B5)
| Action | Needs |
|---|---|
| Open the editor, upload images, import, export PDF, link check | `articles.create`, `articles.update_own` or `articles.update_any` (Reviewer cannot) |
| Save a CMS article | `update_any`, or `update_own` on your own article |
| Save a LIVE article | the above AND `articles.publish` (or the review setting off) |
| Save a new free-standing draft | `articles.create` or `update_any` |
| List / open files | `view_any` or `update_any` sees all; others see free-standing drafts and their own articles' files |
| Delete a free-standing draft | `articles.delete_any` or `update_any` (files linked to an article are still refused) |

Known limit: free-standing drafts have no owner. Anyone allowed into the editor can open or overwrite another person's free-standing draft.
Staff who were signed in to the dashboard before this update may need to sign out and in once.

## Manual check (5 minutes)
1. As Sara: My Account > open her published article > Edit > change a sentence > Submit Changes for Review. The public article still shows the old sentence.
2. As the Reviewer in Admin > Article Submissions: the item shows "Edit . version 2". Approve. The public article shows the new sentence; Sara gets the "changes are live" email.
3. As the Editor, edit a published article in the same way: Publish Changes, live at once.
4. In /art as the Editor, open a live article and save: allowed. As the Reviewer, open /art: refused.
