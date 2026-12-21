# Update 8: Community Q&A (Stack Overflow style)

Community was a list of questions with nowhere to answer. It is now a Q&A board:
**question → answers → threaded replies**, votes, an accepted answer, sorting/search, moderation. Backend first, then the design
(same SC brand tokens as the article pages, light and dark).

## Upload (overwrite)
```
includes/community_qa.php            NEW   all the Q&A rules
includes/functions.php               views can be recorded for topics
includes/settings.php                2 new settings (reply emails, posts per 5 min)
public/community_action.php          NEW   the one POST endpoint (answer, reply, vote, accept, edit, hide/restore, lock)
public/topics.php  topic.php  topic_new.php   rebuilt
public/partials_qa.php               NEW
public/partials_header.php           per-page stylesheets
public/moderate.php  upload_image.php   small changes
public/assets/css/community.css      NEW
public/assets/js/community.js        NEW
admin/topics.php                     small change
db/migration_030_community_qa.sql    NEW   (optional, see below)
tests/community_qa_selftest.php      NEW
```
Back up the database first.

## Database
Nothing to run by hand. The first Community page load creates the tables, columns and permissions (idempotent).
If your DB user cannot ALTER at runtime, run `db/migration_030_community_qa.sql` once in phpMyAdmin instead.

New permissions (Dashboard > Roles, same group as `topics.create`):
| permission | default |
|---|---|
| `community.answer` write answers/replies, edit/remove your own | everyone who has `topics.create` |
| `community.vote` vote (never on your own post) | everyone who has `topics.create` |
| `community.moderate_posts` hide/restore, lock, accept any answer | everyone who has `topics.moderate` |

Questions still go through the old review (`topics.create` / `topics.publish` / `topics.moderate`). Answers and replies go live at once.

## Rules built in
- Replies nest up to 5 levels (drawn indented to 3). Deeper replies attach beside the deepest one and tag the person (@name).
- Only the asker (or a moderator) accepts an answer; one accepted answer per question; it is always listed first.
- One vote per person per post; same vote again removes it; replies are up-vote only; no voting on your own content.
- Authors can edit/remove their own posts; only moderators restore. A removed answer that has replies stays as "removed" so the thread keeps its shape.
- Locked questions refuse answers, replies, votes and edits from members (moderators still can).
- Spam guard: 8 posts per 5 minutes per member (setting `community.posts_per_5min`), exact duplicates refused.
- Email to the asker on a new answer and to the person replied to (setting `community.notify_replies`, on by default).
- Search engines get `QAPage` structured data with the accepted answer.

## Test
`php tests/community_qa_selftest.php` on the TEST database (111 checks, cleans up after itself).
Then in the browser: ask → (moderator accepts at /moderate) → answer → reply to the reply → vote → accept → lock.

## Not done / decide later
- Notifications are email only (no bell). No tags beyond the single category. No reputation points yet.
- Admin dashboard has no screen for hidden posts; moderators do it on the question page.
