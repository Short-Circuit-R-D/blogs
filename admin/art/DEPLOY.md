# Deploying the PDF / Import / References update

This update adds real server-side PDF generation (mPDF) and multi-format
import (Markdown / HTML / DOCX / PDF). It needs two PHP extensions and one
`composer install` on your actual server — none of this can be pre-vendored
from my sandbox since it can't reach Packagist.

## 1. Requirements

- PHP >= 7.4 (8.x fine)
- Extensions: `gd`, `mbstring`, `zip`, `dom` (all standard on cPanel/XAMPP)
- Composer (if your host doesn't have it: https://getcomposer.org/download/)

## 2. Install dependencies

From the `art/` folder (where this app's `composer.json` lives):

```bash
composer install
```

This pulls in:
- `mpdf/mpdf` — the PDF engine (real font/spacing/line-height control, solid Arabic/RTL shaping)
- `smalot/pdfparser` — text extraction for PDF **imports** (not needed for PDF export)

It creates `art/vendor/autoload.php`, which `includes/PdfBuilder.php` and
`includes/PdfImporter.php` both `require_once` automatically — no extra
wiring needed once `composer install` has run.

**Note:** `autoload.php` at the project root (if present) was a temporary
hand-rolled autoloader used only for local sandbox testing before a real
`composer install` was available. It's not part of the deployed app — delete
it if it's still sitting in your uploads folder. The real autoloading comes
entirely from `vendor/autoload.php`.

## 3. File/folder permissions

`art/articles/` (the Markdown files) and the project's `uploads/articles/` (editor images)
need to be writable by PHP:

```bash
chmod -R 775 art/articles uploads/articles
```

Images are resized to 1600 px and saved as WebP on upload (needs the `gd` extension with WebP
support; otherwise the original file is stored).

## 4. What's new, where

| Feature | Files |
|---|---|
| Real PDF export (no `window.print()`) | `includes/PdfBuilder.php`, `api/export_pdf.php` |
| PDF Settings panel (font/size/line-height/spacing per block type) | `assets/js/editor.js` → `openPdfSettingsModal()` |
| Import: Markdown / HTML / DOCX / PDF | `api/import.php` + `includes/HtmlImporter.php`, `DocxImporter.php`, `PdfImporter.php` |
| Rich paste (Word/Docs/Notion → blocks) | `assets/js/editor.js` → `htmlToBlocksClient()` / `handleRichPaste()` |
| References block + link checker | `assets/js/editor.js` → `buildReferencesBlock()`; `api/check_link.php` |
| Insert Link (inline, with checker) | `assets/js/editor.js` → `openInsertLinkPopover()` |
| Article-level RTL/LTR toggle | topbar button; persisted as `<!-- dir: rtl -->` in the saved `.md` |

## 5. Quick smoke test after deploy

1. Open the app, write a heading + paragraph, click **Export PDF** — should
   download a real PDF (not open a print dialog).
2. Click **PDF Settings**, change a font size, export again — the change
   should be reflected in the output.
3. Click **Import**, upload a `.docx` you exported from Word/Google Docs —
   headings, bold/italic, links, lists, and tables should all come in as
   separate blocks.
4. Copy a chunk of a real Word document (Ctrl+A → Ctrl+C) and paste it into
   an empty paragraph block in the editor — it should expand into multiple
   correctly-typed blocks, not one flat paragraph.
5. Add a **References** block, put in a URL, hit **Check** — should show ✓
   or ✕ within a couple seconds.
6. Toggle **LTR/RTL**, write some Arabic text, save, refresh the article
   list, reload it — direction should persist.

7. **Lock-down check:** while logged out, `https://<site>/art/articles/cri-1.md` and
   `https://<site>/art/vendor/autoload.php` must both return **403**.
8. **CSRF check:** saving, uploading and deleting work in the editor. A POST to
   `/art/api/save.php` without the `X-CSRF-Token` header returns **403**.
9. **Link checker:** `http://127.0.0.1`, `http://169.254.169.254` and `http://localhost` are
   refused; a normal public URL shows ✓.

## 6. Known limitations (called out honestly, not hidden)

- **PDF text extraction (import) has no real structure to work with** — PDF
  has no semantic markup, so `PdfImporter.php` uses font/line heuristics
  (short title-case/all-caps lines → headings). It'll be right most of the
  time on Notion/Word "Export as PDF" output, but won't be perfect on
  complex/scanned layouts.
- **Word's page-level layout (headers, exact margins, pagination) can't be
  reproduced 1:1** in a block editor — that's a fundamentally different
  document model. What *does* transfer cleanly: headings, bold/italic/
  underline, links, lists, tables, and paragraph breaks.
- **List numbering vs bullets from DOCX** defaults to bullets on import,
  since reading Word's real `numbering.xml` format (ordered vs unordered)
  needs a heavier parse than this lightweight importer does. Flip it in the
  UI after import if needed.
