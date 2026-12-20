# Lighting Technical Data — CMS

A PHP + MySQL content system for the public "Lighting Technical Data" reference
page: parameter articles, standards, a tools carousel, and an events/booth
photo gallery (LedEXPO 1/2/3 and beyond) — all editable from a small admin
dashboard, no code changes needed to add content.

## What's inside

```
blogs/                         ← project root (Apache rewrites everything to public/)
├── .htaccess                  ← pretty URLs; blocks config.php / .env; passes /admin, /art, /api through
├── config.php                 ← DB credentials, site URL, mail settings (reads .env)
├── .env.example               ← copy to .env on the server; never commit or zip the real .env
├── public/                    ← what visitors see
│   ├── index.php              ← landing page: hero, latest articles, standards, tools, events
│   ├── articles.php           ← paginated "All Articles" with search
│   ├── article.php            ← one article: hero (cover image), Markdown body, comments, prev/next
│   ├── search.php, topics.php / topic.php / topic_new.php, moderate.php
│   ├── register.php, login.php, sc-login.php, account.php, subscribe.php, unsubscribe.php
│   ├── contact.php, event.php, share-email.php, sitemap.php, robots.php
│   └── assets/                ← css/site.css (SC brand system) + js/site.js
├── admin/                     ← CMS dashboard (login required; separate admin_users table)
│   ├── dashboard.php, login.php / logout.php, confirm.php (admin invite link)
│   ├── articles.php / article_edit.php (UUID link + related-articles picker) / article_delete.php / article_images.php
│   ├── standards*.php, tools*.php, events*.php, topics*.php
│   ├── users*.php, admins*.php, roles.php, contacts.php / contact_view.php
│   └── assets/                ← admin.css / admin.js + DataTables
├── art/                       ← Article Creator: block editor that writes the Markdown article files
│   ├── index.php              ← editor host page (admin session required)
│   ├── api/                   ← save, load, list, delete, upload, import, export_pdf, check_link
│   ├── includes/              ← config.php, cms.php (CMS bridge + CSRF), importers, PdfBuilder
│   ├── assets/                ← editor.js (blocks <-> Markdown) + style.css
│   ├── articles/              ← one .md file per article  ({slug}-{id}.md)
│   ├── vendor/                ← Composer: mPDF, FPDI, smalot/pdfparser
│   └── .htaccess              ← only index.php, api/ and assets/ are reachable over HTTP
├── includes/                  ← shared PHP: functions.php, article_markdown.php (renderer), article_links.php (related articles),
│                                auth*.php, mailer.php, seo.php, admin_audit.php, api.php, sitemap_build.php
├── api/                       ← versioned JSON API (/api/v1) — see api/README.md
├── db/                        ← schema.sql, seed_content.sql, migrations 002–018,
│                                migrate_articles_to_markdown.php, backfill_article_uuids.php
├── uploads/                   ← public media, web-writable
│   ├── articles/              ← article images (editor uploads + dashboard covers)
│   └── events/                ← event booth photos
└── storage/logs/              ← admin audit logs (blocked from the web by .htaccess)
```

Other files in the root: `AGENTS.md` and `CODEX_WORKFLOW.md` are model-routing /
workflow notes for AI-assisted development, not site documentation;
`WEBSITE.md` is the product description of the live site.

## Setup

1. **Create the database and tables**
   ```
   mysql -u youruser -p your_db < db/schema.sql
   ```
   This also creates a default admin account:
   - username: `admin`
   - password: `changeme123`

   **Change this password immediately** — there's no in-app "change password"
   screen yet, so update it directly:
   ```sql
   UPDATE admin_users SET password_hash = '<new hash>' WHERE username = 'admin';
   ```
   Generate `<new hash>` in a PHP shell with `password_hash('yourNewPassword', PASSWORD_DEFAULT)`.

2. **(Optional) Load starter content**
   ```
   mysql -u youruser -p your_db < db/seed_content.sql
   ```
   This migrates the 10 lighting-parameter articles (including the new
   Lumens article), the EN 12464-1 and comparison-guide articles, five
   standards, the cross-standard terminology matrix, and five tools
   (LuxSCale, SChools, XR, DIALux, Relux) from the original static page.
   Skip it if you'd rather start empty and add everything from the
   dashboard.

   **Upgrading a database that already ran the original `seed_content.sql`?**
   Don't re-run it (you'd get duplicate-slug errors). Instead run the two
   migration files in order:
   ```
   mysql -u youruser -p your_db < db/migration_002_science_depth.sql
   mysql -u youruser -p your_db < db/migration_002_seed.sql
   ```
   The first adds the new columns/table; the second fills in the science
   content for the articles it covers (CRI, CCT, Lux, UGR, Flicker), adds
   the Lumens article, and seeds the terminology matrix — without
   touching any edits you've already made in the dashboard.

   Either way, finish with:
   ```
   mysql -u youruser -p your_db < db/migration_003_image_urls.sql
   mysql -u youruser -p your_db < db/migration_004_users_search.sql
   mysql -u youruser -p your_db < db/migration_005_topic_subscriptions.sql
   ```
   `migration_003` adds the `image_url` column to `articles` and `tools`
   (safe to run even on a fresh DB from `schema.sql`, which already has the
   column) and fills in an on-brand placeholder image for each existing row
   so nothing looks broken — see **Images** below for how to replace them.
   `migration_004` adds the public `users` table (accounts + email
   subscriptions), full-text article search, and notify-on-publish
   tracking. `migration_005` adds per-topic follows on top of that — see
   **Accounts & Subscriptions** and **Search** below.

3. **Fill in `config.php`** with your real DB host/name/user/password, the
   site's base URL, and (for email) `MAIL_FROM_ADDRESS`/`MAIL_FROM_NAME` —
   see **Email Notifications** below if `mail()` isn't reliable on your host.

4. **Make `uploads/` web-writable** (e.g. `chmod 775 uploads uploads/events`)
   so the dashboard can save event booth photos.

5. Point your web server's document root at this folder (or a subfolder of
   it), then visit:
   - `/admin/login.php` — the dashboard
   - `/public/index.php` — the live page

### Migrations in order

Run these on an existing database, in this order (all are safe to re-run unless noted):

| File | What it does |
|---|---|
| `migration_002_science_depth.sql`, `migration_002_seed.sql` | Science columns, terminology matrix, Lumens article |
| `migration_003_image_urls.sql` (`migration_003_images.sql` is the older variant of the same change; use one) | `image_url` on articles and tools |
| `migration_004_users_search.sql` … `migration_011_admin_users_profile.sql` | Accounts, topic follows, roles, comments, audit log, contact messages, admin profiles |
| `migration_012_admin_invite.sql` **and** `migration_012_article_local_images.sql` | Two unrelated files share number 012 (admin invite links; local article cover images). They touch different tables, so either order works. Run both. The numbers are kept as-is so existing environments still match their history. |
| `migration_013_content_views.sql` | Unique-device view counts |
| `migration_014_article_markdown.sql` | `articles.markdown_path` |
| `php db/migrate_articles_to_markdown.php` | One-off: writes each article's DB fields to `art/articles/{slug}-{id}.md` |
| `migration_015_article_cover_image.sql` | `articles.article_cover_url` |
| `migration_016_dedupe_article_images.sql` | Repoints two deleted duplicate images to the copies that remain. **Run before deploying the cleaned `uploads/articles/`.** |
| `migration_017_article_uuid.sql` then `php db/backfill_article_uuids.php` | `articles.uuid` (public, permanent, v4). **Run the migration once**, then the backfill (safe to re-run). Opens `/a/{uuid}`, a 301 to `/article/{slug}`. |
| `migration_018_article_links.sql` | `article_links` table: two-way related articles (max 6 per article). Run once; re-running is harmless. |

## Article Creator and Markdown articles

Article bodies are **Markdown files**, not database text. The database keeps the
metadata (slug, title, tag, excerpt, intro, cover images, `markdown_path`); the
body lives in `art/articles/{slug}-{id}.md`.

### Editing flow

1. **Dashboard → Articles → Edit content** opens `/art/?article_id=ID` (CMS admins only).
2. The editor loads the `.md` file and turns it into draggable blocks
   (H1/H2/H3, paragraph, quote, code, list, image, table, divider, references).
3. **Save** writes the file back and keeps `articles.markdown_path` in sync.
   The **title belongs to the dashboard**: saving the body never changes
   `articles.title`.
4. `public/article.php` reads the file and renders it with
   `includes/article_markdown.php`. If an article has no `.md` yet, the page falls back to the
   legacy DB fields (why / physical / physio / psycho / ranges).

The editor can also import `.md`, `.html`, `.docx` and `.pdf`, export a PDF, toggle
LTR/RTL, and check links (admin-only, SSRF-hardened: public hosts on ports 80/443 only).

### Standard article template

```
# Title                      (the leading H1 is hidden on the page; the hero shows the dashboard title)
Intro paragraph.
## Why it matters
## Physical mechanism        (optional)
## Physiological impact      (optional)
## Psychological impact      (optional)
## Recommended ranges        (table: Stage | Environment | Recommended range | Notes)
## Test it live              (link to the SChools simulator)
```

### Supported syntax

`#` `##` `###`, paragraphs, `---`, fenced code, `>` quotes, tables, flat lists,
`**bold**`, `*italic*`, `[text](https://…)`, images, a References block, and the RTL flag.
Any later `# H1` in the body is shown as an H2 (the page keeps a single `<h1>`).
Not supported: inline `` `code` ``, nested lists, `####`, strikethrough, footnotes, raw HTML,
and a literal `|` or line break inside a table cell (use `\|`).

- **Images:** `![alt](articles/name.webp "optional caption"){width=60 align=left}`
  (`align` = left / center / right; `width` = 10–100, a percentage of the text column). Paths are relative to `uploads/`;
  external `http(s)` images also work. Other schemes (`javascript:`, `data:`) are never rendered.
- **References:** a line `[References]` followed by `- [label](https://…)` lines renders as a
  numbered "References" section.
- **Arabic / RTL:** the first line `<!-- dir: rtl -->` switches the article to right-to-left and
  the IBM Plex Sans Arabic font (Bold headlines, Medium subheads, Regular body), per
  [SCbrand](https://shortcircuit.company/SCbrand).

### Images and uploads

Editor uploads go to `uploads/articles/` and are stored in the Markdown as
`articles/<name>`. On upload, JPEG/PNG/WebP images are scaled to at most **1600 px** on the
long edge and saved as **WebP** (SVG and GIF are stored untouched; if the PHP GD extension
is missing the original is stored). Keep originals out of the repo.

### Security notes for `/art`

- `art/.htaccess` denies direct access to `articles/`, `includes/`, `vendor/` and any
  `.md/.json/.lock/.env` file. Only `index.php`, `api/` and `assets/` are served.
- Every `/art/api` write endpoint (save, delete, upload, import, export PDF) requires an admin
  session **and** the `X-CSRF-Token` header (token is printed into `art/index.php`).
- Never put `.env` in a zip or commit it (it is in `.gitignore`).

## Using the dashboard

- **Articles** — one per lighting topic (a parameter, a standard explainer,
  or a comparison guide). Each has a title, excerpt, intro, a "why it
  matters" callout, an optional "The Science" deep-dive (physical
  mechanism, an optional formula + explanation, physiological impact,
  psychological impact — each shown as its own tab on the article page,
  and hidden entirely if you leave all three blank), a repeatable
  Stage/Environment/Range/Notes table, and a link to the full live
  simulator (kept separate — no simulator logic is embedded on this page,
  it just links out, e.g. to the SChools tool).
- **Standards** — a code (e.g. `EN 12464-1`), name, region, description, and
  a link to the official standard document.
- **Terminology Matrix** — a single-screen table mapping each parameter
  (CCT, CRI, Flicker, Glare, Lux, Lumen) to how EN 12464-1, ISO 8995-1 /
  CIE S 008, ANSI / IES, and WELL v2 each name it. Shown on the public page
  right after the Standards section.
- **Tools** — the bottom carousel. Mark a tool "Industry tool" (DIALux,
  Relux, ...) or leave it unchecked for your own tools (LuxSCale, SChools,
  XR). No API details are ever shown here — just a name, one-line
  description, and a link.
- **Events** — LedEXPO 1/2/3 come pre-seeded (2023/2024/2025). Open any
  event and upload booth photos (multiple at once); add as many future
  events as you like from the same screen.

## Images (articles & tools)

Article cards, the article hero, and the tools carousel used to show a
fixed set of inline SVG icons. They now show a real **Image URL** field
instead — paste a link to any hosted image (your own CDN, an uploads
folder, Google Drive share link exported as a direct image URL, etc.) and
it appears immediately, no deploy needed.

Leave it blank and the design adapts on purpose rather than looking
broken: article cards and the article hero switch to a bold typographic
layout (title + tag on a black/red gradient, no image container), and
the tools carousel falls back to the old icon. Both are intentional
"cover or no cover" layouts, not a placeholder state — publish an article
with or without an image and either one looks finished.

- Edit it from **Admin → Articles/Tools → Edit** — there's a live preview
  next to the field.
- After `migration_003_image_urls.sql`, every article and tool already has
  an on-brand `placehold.co` placeholder (SC red `#EB1B26`, labelled with
  the topic) so the grid looks complete on day one. Swap any of them out
  whenever you have real photography, product renders, or software
  screenshots — just paste the new URL and save, or clear the field to
  switch that row to the no-cover typographic layout instead.
- Recommended sizes: **800×450** (or any 16:9) for article cards/hero,
  **640×420** for tools — both are shown with `object-fit: cover`, so any
  image works but those ratios crop the cleanest.

Everything has a `sort_order` field and a `Published` checkbox, so you can
stage content before it goes live and control the order it appears in.

## Accounts & Subscriptions

Visitors can create an account (`/public/register.php`) and opt in to an
email whenever a new lighting guide is published. It's intentionally
lightweight — no email verification step, no password reset flow yet —
just enough to run subscriptions honestly:

- `/public/login.php` / `logout.php` / `account.php` — log in, and toggle
  the "email me on new guides" preference any time from the account page.
- **Topic follows**: a visitor can also follow one topic (an article's
  tag — CRI, Comfort, Standard, etc.) without subscribing to everything.
  The bell icon next to any topic chip on `/public/articles.php` or
  `/public/search.php`, or the follow banner on the article page itself,
  toggles it — no page reload, just a redirect back to where you were.
  `account.php` lists and lets you unfollow topics too. **Publishing an
  article and clicking Notify Subscribers emails both** the site-wide
  subscribers **and** anyone following that article's specific tag, with
  each person emailed once even if they qualify both ways.
- Every notification email includes a one-click unsubscribe link
  (`/public/unsubscribe.php?token=…`) that works without logging in, and
  flips `is_subscribed` off — standard email-compliance practice. (It
  only affects the site-wide toggle; topic follows are managed
  separately from `account.php`.)
- **Admin → Articles → Edit** shows a **Notify Subscribers** button for
  any published article. It emails everyone currently subscribed and
  records `notified_at`, so you can see at a glance whether an article's
  already been announced (and re-send deliberately if you need to).
- Accounts are a separate `users` table/session from the `admin_users`
  dashboard login — a site visitor account can never reach `/admin`.

## Roles & Community Topics

Every account has one of four roles: **Client**, **Employee (SC)**,
**Leader**, and **Full Admin / High Board** (the `admin_users` dashboard
login — always the top tier, always has every permission).

- **`/admin/roles.php`** is the cpanel: three checkboxes per role — can
  post a topic, can moderate (accept/reject) topics, and whether that
  role's topics skip review and auto-publish. No code changes needed.
- **`/admin/users.php` → Edit** lets you mark one specific account
  **Pre-approved**, so its topics always auto-publish regardless of what
  its role is set to — handy for a trusted client or a specific employee
  without changing the whole role.
- A user with posting on submits from **`/public/topic_new.php`**
  (linked from `account.php`). If their role/account isn't set to
  auto-publish, it lands as `pending` until someone accepts it.
- If **Leader → "can moderate"** is on, leaders see a **Moderate** link
  in the site nav and review the queue at **`/public/moderate.php`** —
  they only ever see and act on topics, nothing else in the account
  system. Turn that toggle off and moderation is admin-only, at
  **`/admin/topics.php`**, which also gives full CRUD (create/edit/
  delete any topic, from any status) for the High Board.
- `account.php` shows each user their own topic list and its current
  status (pending / approved / rejected, with the rejection reason if
  given).

Run `migration_006_roles_and_topics.sql` once against an existing
database to add this (fresh installs already get it via `schema.sql`).

## Search

`/public/search.php` and the new `/public/articles.php` (the paginated
"All Articles" page) share the same search: real full-text search over
article title/excerpt/intro/tag (MySQL `FULLTEXT` + `MATCH…AGAINST`, with
an automatic `LIKE` fallback for short queries or older MySQL versions
that can't use it), paginated 12 per page.

The search page also has a **Fixtures** tab — this is a **front-end stub
only**, built and wired up (tab, search box, result panel) but with
nothing behind it yet, exactly as requested. To go live later, point
`searchFixtures()` in `includes/functions.php` at the Short Circuit
fixtures API instead of returning the stub array; it already documents
the expected return shape, and `search.php` needs no changes.

## Email Notifications

`includes/mailer.php` wraps everything in one `sendMail()` function, used
for welcome emails, new-article notifications, and topic accept/reject
decisions. It sends via **PHPMailer/SMTP** whenever `SMTP_HOST` is filled
in in `config.php`, and automatically falls back to PHP's built-in
`mail()` if `SMTP_HOST` is left blank — every caller of `sendMail()`
stays the same either way.

To turn SMTP on:

1. Install PHPMailer once, from the project root:
   ```
   composer require phpmailer/phpmailer
   ```
   This creates `vendor/` — `config.php` auto-loads it if it exists, no
   further wiring needed.
2. Fill in `SMTP_HOST`, `SMTP_PORT`, `SMTP_SECURE`, `SMTP_USER`, and
   `SMTP_PASS` in `config.php`. For Gmail: `smtp.gmail.com`, port `587`,
   `tls`, and an **App Password** (not your normal Gmail password —
   generate one at myaccount.google.com/apppasswords, requires 2FA on).
3. Set `SMTP_DEBUG` to `true` temporarily if a send fails, to print the
   raw SMTP conversation in the response/error log — then set it back to
   `false`.

If `sendMail()` fails it logs to PHP's error log (`error_log()`) and
returns `false` — callers already treat a failed send as non-fatal
(e.g. `notifySubscribers()` just returns a lower count), so a bad SMTP
config won't break registration, moderation, or article publishing.

## Design

The site's background is intentionally never a flat color block — `body`
and every large dark surface (header, footer, article/card typographic
heroes, the formula box) carry a faint grid + diagonal hairline texture
in the brand red, at low enough opacity to stay out of the way of text.
It's all CSS (two reusable rules, `.tex-dark`/`.tex-light`, plus the
per-element background-image declarations) — no image assets, so it
costs nothing extra to load and adapts automatically between light/dark
mode.

## Notes

- Passwords are hashed with PHP's `password_hash()` (bcrypt) and checked
  with `password_verify()`.
- All dashboard forms and all `/art/api` write requests are protected with a per-session CSRF token.
- Uploaded images are renamed to random filenames on save; a `.htaccess`
  inside `uploads/` blocks PHP execution there as a safety net.
- The public pages only ever query `is_published = 1` rows, so hiding
  something in the dashboard removes it from the live page immediately.
