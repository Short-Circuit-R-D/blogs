/* =========================================================
   SC Article Creator
   Short Circuit Company — block-based article editor
   Storage format: plain Markdown (.md)
   ========================================================= */

/* CSRF: every write request carries the session token (see art/index.php). */
function scCsrfHeaders(extra) {
  const meta = document.querySelector('meta[name="csrf-token"]');
  return Object.assign({ 'X-CSRF-Token': meta ? meta.content : '' }, extra || {});
}

(() => {
  'use strict';

  /* ---------------------------------------------------------
     State
     --------------------------------------------------------- */
  const state = {
    blocks: [],          // [{id, type, ...fields}]
    currentFile: null,    // filename currently loaded, or null = new/unsaved
    dirty: false,
    importMeta: null,     // {title, summary, topic} read from an imported zip's front matter, used when Save creates the article
    direction: 'ltr',     // 'ltr' | 'rtl' — whole-article text direction
    pdfTypography: loadPdfTypography(), // per-block-type PDF overrides {size, lineHeight, spaceAfter}
  };

  const PDF_TYPO_STORAGE_KEY = 'sc-article-creator-pdf-typography';
  function loadPdfTypography() {
    try {
      const raw = window.localStorage.getItem(PDF_TYPO_STORAGE_KEY);
      return raw ? JSON.parse(raw) : {};
    } catch (_) { return {}; }
  }
  function savePdfTypography() {
    try { window.localStorage.setItem(PDF_TYPO_STORAGE_KEY, JSON.stringify(state.pdfTypography)); } catch (_) {}
  }

  let idCounter = 0;
  const newId = () => 'b' + (++idCounter) + '-' + Math.random().toString(36).slice(2, 7);

  /* ---------------------------------------------------------
     DOM refs
     --------------------------------------------------------- */
  const $canvas = document.getElementById('sc-canvas');
  const $fileList = document.getElementById('sc-file-list');
  const $filenameInput = document.getElementById('sc-filename-input');
  const $toast = document.getElementById('sc-toast');
  const $btnSave = document.getElementById('sc-btn-save');
  const $btnDetails = document.getElementById('sc-btn-details');
  const $btnNew = document.getElementById('sc-btn-new');
  const $btnRefresh = document.getElementById('sc-btn-refresh');
  const $btnExportPdf = document.getElementById('sc-btn-export-pdf');
  const $btnImport = document.getElementById('sc-btn-import');
  const $importFileInput = document.getElementById('sc-import-file-input');
  const $btnDirection = document.getElementById('sc-btn-direction');
  const $btnPdfSettings = document.getElementById('sc-btn-pdf-settings');

  /* ---------------------------------------------------------
     Toast helper
     --------------------------------------------------------- */
  let toastTimer = null;
  function toast(msg, isError = false) {
    $toast.textContent = msg;
    $toast.classList.toggle('sc-toast-error', isError);
    $toast.classList.add('sc-toast-show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => $toast.classList.remove('sc-toast-show'), 2600);
  }

  function markDirty() {
    state.dirty = true;
  }

  /* ---------------------------------------------------------
     Block factories (default data per type)
     --------------------------------------------------------- */
  function createBlock(type) {
    const base = { id: newId(), type };
    switch (type) {
      case 'h1': return { ...base, text: '' };
      case 'h2': return { ...base, text: '' };
      case 'h3': return { ...base, text: '' };
      case 'paragraph': return { ...base, text: '' };
      case 'quote': return { ...base, text: '' };
      case 'mermaid': return { ...base, type: 'code', code: '', lang: 'mermaid' };
      case 'code': return { ...base, code: '', lang: '' };
      case 'list': return { ...base, ordered: false, items: [''] };
      case 'image': return { ...base, src: '', alt: '', caption: '', width: 100, align: 'center' };
      case 'table': return { ...base, headers: ['Column 1', 'Column 2'], rows: [['', '']] };
      case 'divider': return { ...base, };
      case 'reference': return { ...base, items: [{ text: '', url: '', status: null }] };
      default: return { ...base, text: '' };
    }
  }

  const BLOCK_LABELS = {
    h1: 'Heading 1', h2: 'Heading 2', h3: 'Heading 3',
    paragraph: 'Paragraph', quote: 'Quote', code: 'Code block',
    list: 'List', image: 'Image', table: 'Table', divider: 'Divider',
    reference: 'References',
  };

  const TEXT_BLOCK_TYPES = ['h1', 'h2', 'h3', 'paragraph', 'quote']; // eligible for "Insert Link"

  function isBlockEmpty(block) {
    switch (block.type) {
      case 'h1': case 'h2': case 'h3': case 'paragraph': case 'quote':
        return !block.text || !block.text.trim();
      case 'code': return !block.code || !block.code.trim();
      case 'list': return !block.items.some((it) => it && it.trim());
      case 'reference': return !block.items.some((it) => it && (it.text || it.url));
      default: return false;
    }
  }

  /* ---------------------------------------------------------
     Rendering
     --------------------------------------------------------- */
  /* Writer view: the site's Markdown writer/previewer as an alternative to the block canvas. */
  let view = 'blocks';
  try { view = localStorage.getItem('sc-art-view') === 'writer' ? 'writer' : 'blocks'; } catch (_) {}
  let writer = null; // { ta, initial, key }

  function mountWriter() {
    const host = document.getElementById('sc-writer');
    host.innerHTML = '';
    const root = document.createElement('div');
    root.className = 'scmd';
    // One draft per article AND language (or per loose file), so EN and AR never restore into each other.
    const key = 'admin-art-' + (window.SC_ARTICLE_ID || ('file-' + (state.currentFile || 'new'))) + '-' + (window.SC_ARTICLE_LANG || 'en');
    Object.assign(root.dataset, { uploadUrl: 'api/upload.php', uploadsBase: window.SC_UPLOADS_BASE.replace(/articles\/$/, ''),
      csrf: document.querySelector('meta[name="csrf-token"]').content, draftKey: key });
    const ta = document.createElement('textarea');
    ta.value = state.blocks.length ? blocksToMarkdown(state.blocks) : '';
    if (state.direction === 'rtl' && ta.value && !/^<!--\s*dir:/i.test(ta.value)) ta.value = '<!-- dir: rtl -->\n' + ta.value;
    root.appendChild(ta);
    host.appendChild(root);
    window.SCMD.init(root);
    writer = { ta, initial: ta.value, key: 'scmd:' + key };
    ta.addEventListener('input', markDirty);
  }

  /** Bring text typed in the writer back into the blocks. */
  function syncWriter() {
    if (view !== 'writer' || !writer || writer.ta.value === writer.initial) return;
    state.blocks = markdownToBlocks(writer.ta.value);
    writer.initial = writer.ta.value;
    markDirty();
  }

  function applyView() {
    document.body.classList.toggle('sc-view-writer', view === 'writer');
    document.querySelectorAll('[data-view]').forEach((b) => b.classList.toggle('on', b.dataset.view === view));
  }

  function setView(next) {
    if (next === view) return;
    syncWriter();
    view = next;
    try { localStorage.setItem('sc-art-view', view); } catch (_) {}
    applyView();
    render();
  }

  function render() {
    closeInsertLinkPopover();
    if (view === 'writer') { mountWriter(); return; }
    $canvas.innerHTML = '';
    $canvas.dir = state.direction === 'rtl' ? 'rtl' : 'ltr';
    $canvas.classList.toggle('rtl', state.direction === 'rtl');
    if ($btnDirection) $btnDirection.textContent = state.direction === 'rtl' ? 'RTL' : 'LTR';

    if (state.blocks.length === 0) {
      const empty = document.createElement('div');
      empty.className = 'sc-canvas-empty';
      empty.innerHTML = `<strong>Drag a block here</strong> to start writing —<br>headings, paragraphs, images, tables and more.`;
      $canvas.appendChild(empty);
      $canvas.appendChild(buildDropIndicatorTarget());
      return;
    }

    let figureCounter = 0;
    state.blocks.forEach((block) => {
      if (block.type === 'image') figureCounter++;
      $canvas.appendChild(buildBlockElement(block, figureCounter));
    });
  }

  function buildDropIndicatorTarget() {
    // invisible full-height drop catcher when canvas is empty
    const el = document.createElement('div');
    el.style.minHeight = '40px';
    return el;
  }

  function buildBlockElement(block, figureNumber) {
    const wrap = document.createElement('div');
    wrap.className = 'sc-block sc-block-type-' + block.type;
    wrap.dataset.id = block.id;

    // drag handle
    const handle = document.createElement('div');
    handle.className = 'sc-block-handle';
    handle.setAttribute('draggable', 'true');
    handle.title = 'Drag to reorder';
    handle.textContent = '⠿';
    handle.addEventListener('dragstart', (e) => {
      e.dataTransfer.setData('application/sc-block-id', block.id);
      e.dataTransfer.effectAllowed = 'move';
      wrap.classList.add('sc-dragging');
      try { e.dataTransfer.setDragImage(wrap, 20, 20); } catch (_) {}
    });
    handle.addEventListener('dragend', () => wrap.classList.remove('sc-dragging'));
    wrap.appendChild(handle);

    // label
    const label = document.createElement('div');
    label.className = 'sc-block-label';
    label.textContent = BLOCK_LABELS[block.type] || block.type;
    wrap.appendChild(label);

    // toolbar
    wrap.appendChild(buildBlockToolbar(block));

    // content
    const content = buildBlockContent(block, figureNumber);
    const st = block.style || {};
    const holder = document.createElement('div');
    holder.className = 'sc-st ' + Object.keys(st).filter((k) => st[k]).map((k) => `sc-${k}-${st[k]}`).join(' ');
    holder.appendChild(content);
    wrap.appendChild(holder);

    return wrap;
  }

  function buildBlockToolbar(block) {
    const bar = document.createElement('div');
    bar.className = 'sc-block-toolbar';

    const up = mkToolBtn('↑', 'Move up', () => moveBlock(block.id, -1));
    const down = mkToolBtn('↓', 'Move down', () => moveBlock(block.id, 1));
    const dup = mkToolBtn('⧉', 'Duplicate', () => duplicateBlock(block.id));
    const del = mkToolBtn('✕', 'Delete', () => deleteBlock(block.id));

    if (TEXT_BLOCK_TYPES.includes(block.type)) {
      const link = mkToolBtn('🔗', 'Insert link at cursor', null);
      // mousedown (not click) + preventDefault so the contenteditable's
      // text selection survives the button press — click would blur the
      // field first and lose the caret position we need to insert into.
      link.addEventListener('mousedown', (e) => {
        e.preventDefault();
        openInsertLinkPopover(block, link);
      });
      bar.appendChild(link);
    }

    window.SCMD.styles.forEach((def) => {
      bar.appendChild(window.SCMD.styleSelect(def, (block.style || {})[def[0]], (k, v) => {
        block.style = Object.assign({}, block.style, { [k]: v });
        markDirty();
        render();
      }));
    });
    bar.append(up, down, dup, del);
    return bar;
  }

  function mkToolBtn(symbol, title, onClick) {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = symbol;
    b.title = title;
    b.addEventListener('click', onClick);
    return b;
  }

  function buildBlockContent(block, figureNumber) {
    const holder = document.createElement('div');

    switch (block.type) {
      case 'h1': case 'h2': case 'h3':
        holder.appendChild(editableText(block, 'text', `sc-${block.type}`, `Heading text…`, false));
        break;

      case 'paragraph':
        holder.appendChild(editableText(block, 'text', 'sc-paragraph', 'Write a paragraph…', true));
        break;

      case 'quote':
        holder.appendChild(editableText(block, 'text', 'sc-quote', 'Quote text…', true));
        break;

      case 'code':
        holder.appendChild(buildCodeBlock(block));
        break;

      case 'list':
        holder.appendChild(buildListBlock(block));
        break;

      case 'image':
        holder.appendChild(buildImageBlock(block, figureNumber));
        break;

      case 'table':
        holder.appendChild(buildTableBlock(block));
        break;

      case 'divider':
        holder.appendChild(document.createElement('hr')).className = 'sc-divider';
        break;

      case 'reference':
        holder.appendChild(buildReferencesBlock(block));
        break;
    }
    return holder;
  }

  function editableText(block, field, cls, placeholder, multiline) {
    const el = document.createElement(multiline ? 'div' : 'div');
    el.className = cls;
    el.contentEditable = 'true';
    el.dataset.placeholder = placeholder;
    el.innerText = block[field] || '';
    el.addEventListener('input', () => {
      block[field] = el.innerText;
      markDirty();
    });
    el.addEventListener('paste', (e) => {
      e.preventDefault();
      if (handleRichPaste(e, block)) return;
      const text = (e.clipboardData || window.clipboardData).getData('text/plain');
      document.execCommand('insertText', false, text);
    });
    return el;
  }

  /* ---------------------------------------------------------
     Rich paste — Ctrl+A/copy from Word, Google Docs, or Notion and
     paste directly into any text block. If the clipboard carries an
     HTML payload (which Word/Docs/Notion always attach alongside
     plain text), it's parsed into the same block structure the
     server-side DOCX/HTML importers produce, and spliced into the
     article in place — instead of collapsing everything to plain text.
     --------------------------------------------------------- */
  function handleRichPaste(e, block) {
    const dt = e.clipboardData || window.clipboardData;
    if (!dt) return false;
    const html = dt.getData('text/html');
    if (!html || !/<[a-z][\s\S]*>/i.test(html)) return false; // plain-text-only clipboard

    const newBlocks = htmlToBlocksClient(html);
    if (!newBlocks.length) return false; // nothing usable extracted — let plain-text path handle it

    // A single small inline-ish result (e.g. copying one bolded word) reads
    // better merged inline than as a block replacement.
    if (newBlocks.length === 1 && ['paragraph', 'h1', 'h2', 'h3'].includes(newBlocks[0].type) && isBlockEmpty(block) === false) {
      insertMarkdownAtCaret(document.activeElement, newBlocks[0].text, null);
      block.text = document.activeElement.innerText;
      markDirty();
      return true;
    }

    const idx = state.blocks.findIndex((b) => b.id === block.id);
    if (isBlockEmpty(block)) {
      state.blocks.splice(idx, 1, ...newBlocks);
    } else {
      state.blocks.splice(idx + 1, 0, ...newBlocks);
    }
    markDirty();
    render();
    toast(`Pasted ${newBlocks.length} block${newBlocks.length > 1 ? 's' : ''} from rich content`);
    return true;
  }

  let clientImportIdCounter = 0;
  function clientImportId() { return 'p' + (++clientImportIdCounter) + '-' + Math.random().toString(36).slice(2, 6); }

  /** Client-side mirror of includes/HtmlImporter.php — turns clipboard/pasted
   *  HTML (Word, Google Docs, Notion) into the editor's block array. */
  function htmlToBlocksClient(html) {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const body = doc.body || doc.documentElement;
    const blocks = [];
    walkHtmlNode(body, blocks);
    return blocks;

    function walkHtmlNode(node, blocks) {
      Array.from(node.childNodes).forEach((child) => {
        if (child.nodeType !== 1) return; // ELEMENT_NODE
        const tag = child.tagName.toLowerCase();

        if (/^h[1-6]$/.test(tag)) {
          const level = Math.min(3, parseInt(tag.slice(1), 10));
          const text = inlineHtml(child);
          if (text.trim()) blocks.push({ id: clientImportId(), type: 'h' + level, text });
          return;
        }
        if (tag === 'p') {
          const text = inlineHtml(child);
          if (text.trim()) blocks.push({ id: clientImportId(), type: 'paragraph', text });
          return;
        }
        if (tag === 'blockquote') {
          const text = inlineHtml(child);
          if (text.trim()) blocks.push({ id: clientImportId(), type: 'quote', text });
          return;
        }
        if (tag === 'pre') {
          const codeEl = child.querySelector('code');
          const code = codeEl ? codeEl.textContent : child.textContent;
          blocks.push({ id: clientImportId(), type: 'code', lang: '', code });
          return;
        }
        if (tag === 'ul' || tag === 'ol') {
          const items = Array.from(child.children)
            .filter((li) => li.tagName.toLowerCase() === 'li')
            .map((li) => inlineHtml(li))
            .filter((t) => t.trim());
          if (items.length) blocks.push({ id: clientImportId(), type: 'list', ordered: tag === 'ol', items });
          return;
        }
        if (tag === 'table') {
          blocks.push(tableToBlockClient(child));
          return;
        }
        if (tag === 'hr') {
          blocks.push({ id: clientImportId(), type: 'divider' });
          return;
        }
        if (tag === 'img') {
          const src = child.getAttribute('src');
          if (src) blocks.push({ id: clientImportId(), type: 'image', src, alt: child.getAttribute('alt') || '', caption: '', width: 100, align: 'center' });
          return;
        }
        if (['div', 'section', 'article', 'main', 'figure', 'span'].includes(tag)) {
          walkHtmlNode(child, blocks); // transparent container — recurse
          return;
        }
        if (child.hasChildNodes()) walkHtmlNode(child, blocks);
      });
    }

    function tableToBlockClient(table) {
      const trs = Array.from(table.querySelectorAll('tr'));
      let headers = [];
      const rows = [];
      trs.forEach((tr, ri) => {
        const cells = Array.from(tr.children)
          .filter((c) => ['td', 'th'].includes(c.tagName.toLowerCase()))
          .map((c) => inlineHtml(c));
        if (!cells.length) return;
        if (ri === 0) headers = cells; else rows.push(cells);
      });
      if (!rows.length) rows.push(new Array(Math.max(1, headers.length)).fill(''));
      return { id: clientImportId(), type: 'table', headers: headers.length ? headers : ['Column 1'], rows };
    }

    /** Inline content within one block-level element -> the app's lightweight markdown. */
    function inlineHtml(node) {
      let out = '';
      node.childNodes.forEach((child) => {
        if (child.nodeType === 3) { out += child.textContent; return; } // TEXT_NODE
        if (child.nodeType !== 1) return;
        const tag = child.tagName.toLowerCase();
        const inner = inlineHtml(child);
        switch (tag) {
          case 'strong': case 'b': out += `**${inner}**`; break;
          case 'em': case 'i': out += `*${inner}*`; break;
          case 'u': out += `__${inner}__`; break;
          case 'a': {
            const href = child.getAttribute('href');
            out += href ? `[${inner}](${href})` : inner;
            break;
          }
          case 'br': out += '\n'; break;
          case 'li': out += '• ' + inner + '\n'; break;
          default: out += inner;
        }
      });
      return out;
    }
  }

  function buildCodeBlock(block) {
    if (block.lang === 'mermaid' && window.SCFlow) return window.SCFlow.build(block, markDirty);
    const wrap = document.createElement('div');

    const langInput = document.createElement('input');
    langInput.type = 'text';
    langInput.placeholder = 'language (optional, e.g. php, js)';
    langInput.value = block.lang || '';
    langInput.style.cssText = 'font-size:11px;margin-bottom:6px;padding:4px 8px;border:1px solid var(--sc-grey);border-radius:3px;width:220px;';
    langInput.addEventListener('input', () => { block.lang = langInput.value.trim(); markDirty(); });

    const code = document.createElement('pre');
    code.className = 'sc-code';
    code.contentEditable = 'true';
    code.dataset.placeholder = 'Paste or type code…';
    code.innerText = block.code || '';
    code.addEventListener('input', () => { block.code = code.innerText; markDirty(); });
    code.addEventListener('paste', (e) => {
      e.preventDefault();
      const text = (e.clipboardData || window.clipboardData).getData('text/plain');
      document.execCommand('insertText', false, text);
    });

    wrap.append(langInput, code);
    return wrap;
  }

  function buildListBlock(block) {
    const wrap = document.createElement('div');

    const toggle = document.createElement('div');
    toggle.className = 'sc-table-controls';
    const orderedBtn = document.createElement('button');
    orderedBtn.type = 'button';
    orderedBtn.textContent = block.ordered ? '☑ Numbered' : '☐ Numbered';
    orderedBtn.addEventListener('click', () => {
      block.ordered = !block.ordered;
      markDirty();
      render();
    });
    toggle.appendChild(orderedBtn);
    wrap.appendChild(toggle);

    const list = document.createElement(block.ordered ? 'ol' : 'ul');
    list.className = 'sc-list';

    block.items.forEach((item, idx) => {
      const li = document.createElement('li');
      li.contentEditable = 'true';
      li.dataset.placeholder = 'List item…';
      li.innerText = item;
      li.addEventListener('input', () => {
        block.items[idx] = li.innerText;
        markDirty();
      });
      li.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
          e.preventDefault();
          block.items.splice(idx + 1, 0, '');
          markDirty();
          render();
          focusListItem(block.id, idx + 1);
        } else if (e.key === 'Backspace' && li.innerText === '' && block.items.length > 1) {
          e.preventDefault();
          block.items.splice(idx, 1);
          markDirty();
          render();
          focusListItem(block.id, Math.max(0, idx - 1));
        }
      });
      list.appendChild(li);
    });

    wrap.appendChild(list);

    const addBtn = document.createElement('button');
    addBtn.type = 'button';
    addBtn.textContent = '+ Add item';
    addBtn.style.cssText = 'margin-top:8px;font-size:11px;border:1px solid var(--sc-grey);background:#fff;border-radius:3px;padding:5px 10px;cursor:pointer;';
    addBtn.addEventListener('click', () => {
      block.items.push('');
      markDirty();
      render();
      focusListItem(block.id, block.items.length - 1);
    });
    wrap.appendChild(addBtn);

    return wrap;
  }

  function focusListItem(blockId, idx) {
    const blockEl = $canvas.querySelector(`.sc-block[data-id="${blockId}"]`);
    if (!blockEl) return;
    const items = blockEl.querySelectorAll('li');
    if (items[idx]) {
      items[idx].focus();
      placeCaretAtEnd(items[idx]);
    }
  }

  function placeCaretAtEnd(el) {
    const range = document.createRange();
    range.selectNodeContents(el);
    range.collapse(false);
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
  }

  /* Module-level state for the corner drag-resize handle. Kept outside
     buildImageBlock so we only ever attach ONE pair of window listeners
     (see init()), instead of stacking a new pair on every re-render. */
  let imgResizeDrag = null; // { block, frame, widthLabel, widthSlider, containerWidth, startX, startWidth }

  /* The .md file stores uploaded images relative to the public uploads root
     ("articles/name.jpg"). The editor page lives at /admin/art/, so the browser
     must reach them via ../../uploads/articles/. Legacy "uploads/name.jpg" paths
     written by older versions of the editor are mapped to the same folder. */
  function previewSrc(src) {
    src = String(src || '').trim();
    if (!src || /^(https?:)?\/\//i.test(src) || /^(data:image\/|blob:)/i.test(src)) return src;
    const base = window.SC_UPLOADS_BASE || '../../uploads/articles/';
    let m;
    if ((m = src.match(/^\/?uploads\/articles\/(.+)$/))) return base + m[1];
    if ((m = src.match(/^\/?articles\/(.+)$/))) return base + m[1];
    if ((m = src.match(/^\/?uploads\/([^/]+)$/))) return base + m[1];
    return src;
  }

  function buildImageBlock(block, figureNumber) {
    if (typeof block.width !== 'number') block.width = 100;
    if (!block.align) block.align = 'center';

    const wrap = document.createElement('div');
    wrap.className = 'sc-image-block sc-img-align-' + block.align;

    if (block.src) {
      // --- figure (the part that actually ends up in the article) ---
      const figure = document.createElement('figure');
      figure.className = 'sc-image-frame';
      figure.style.width = block.width + '%';

      const img = document.createElement('img');
      img.src = previewSrc(block.src);
      img.alt = block.alt || '';
      figure.appendChild(img);

      const handle = document.createElement('div');
      handle.className = 'sc-image-resize-handle';
      handle.title = 'Drag to resize';
      handle.addEventListener('mousedown', (e) => {
        e.preventDefault();
        imgResizeDrag = {
          block, frame: figure, widthLabel: null, widthSlider: null,
          containerWidth: wrap.getBoundingClientRect().width || 1,
          startX: e.clientX,
          startWidth: block.width,
        };
        document.body.style.cursor = 'ew-resize';
      });
      figure.appendChild(handle);

      const captionRow = document.createElement('figcaption');
      captionRow.className = 'sc-image-caption-row';
      const figLabel = document.createElement('span');
      figLabel.className = 'sc-figure-label';
      figLabel.textContent = 'Figure ' + (figureNumber || 1) + '.';
      const captionText = document.createElement('span');
      captionText.className = 'sc-image-caption';
      captionText.contentEditable = 'true';
      captionText.dataset.placeholder = 'Add a figure caption (optional)…';
      captionText.innerText = block.caption || '';
      captionText.addEventListener('input', () => { block.caption = captionText.innerText; markDirty(); });
      captionText.addEventListener('paste', (e) => {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text/plain');
        document.execCommand('insertText', false, text);
      });
      captionRow.append(figLabel, captionText);
      figure.appendChild(captionRow);

      wrap.appendChild(figure);

      // --- editor-only controls (never exported to PDF) ---
      const controls = document.createElement('div');
      controls.className = 'sc-image-controls';

      const alignRow = document.createElement('div');
      alignRow.className = 'sc-image-align-buttons';
      [['left', '⇤ Left'], ['center', '↔ Center'], ['right', 'Right ⇥']].forEach(([val, label]) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = label;
        b.className = 'sc-img-align-btn' + (block.align === val ? ' sc-active' : '');
        b.addEventListener('click', () => { block.align = val; markDirty(); render(); });
        alignRow.appendChild(b);
      });
      controls.appendChild(alignRow);

      const widthRow = document.createElement('div');
      widthRow.className = 'sc-image-width-row';
      const widthLabel = document.createElement('span');
      widthLabel.className = 'sc-image-width-label';
      widthLabel.textContent = block.width + '% width';
      const widthSlider = document.createElement('input');
      widthSlider.type = 'range';
      widthSlider.min = '15';
      widthSlider.max = '100';
      widthSlider.step = '1';
      widthSlider.value = block.width;
      widthSlider.addEventListener('input', () => {
        block.width = parseInt(widthSlider.value, 10);
        figure.style.width = block.width + '%';
        widthLabel.textContent = block.width + '% width';
        markDirty();
      });
      widthSlider.addEventListener('change', () => render());
      widthRow.append(widthLabel, widthSlider);
      controls.appendChild(widthRow);

      wrap.appendChild(controls);

      const replaceRow = document.createElement('div');
      replaceRow.className = 'sc-image-meta-row';
      const replaceBtn = document.createElement('button');
      replaceBtn.type = 'button';
      replaceBtn.className = 'sc-image-replace-btn';
      replaceBtn.textContent = 'Replace image';
      replaceBtn.addEventListener('click', () => pickImageFile(block));
      replaceRow.appendChild(replaceBtn);
      wrap.appendChild(replaceRow);

      const altRow = document.createElement('input');
      altRow.type = 'text';
      altRow.placeholder = 'Alt text (for accessibility & SEO)';
      altRow.value = block.alt || '';
      altRow.className = 'sc-image-alt-input';
      altRow.addEventListener('input', () => { block.alt = altRow.value; markDirty(); });
      wrap.appendChild(altRow);

    } else {
      const drop = document.createElement('div');
      drop.className = 'sc-image-drop';
      drop.textContent = 'Drop an image here, or click to browse';
      drop.addEventListener('click', () => pickImageFile(block));
      drop.addEventListener('dragover', (e) => {
        e.preventDefault();
        e.stopPropagation();
        drop.classList.add('sc-drop-armed');
      });
      drop.addEventListener('dragleave', () => drop.classList.remove('sc-drop-armed'));
      drop.addEventListener('drop', (e) => {
        e.preventDefault();
        e.stopPropagation();
        drop.classList.remove('sc-drop-armed');
        const files = e.dataTransfer.files;
        if (files && files.length) uploadImageIntoBlock(block, files[0]);
      });
      wrap.appendChild(drop);
    }

    return wrap;
  }

  function pickImageFile(block) {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/*';
    input.addEventListener('change', () => {
      if (input.files && input.files[0]) uploadImageIntoBlock(block, input.files[0]);
    });
    input.click();
  }

  async function uploadImageIntoBlock(block, file) {
    toast('Uploading image…');
    try {
      const fd = new FormData();
      fd.append('image', file);
      const res = await fetch('api/upload.php', { method: 'POST', headers: scCsrfHeaders(), body: fd });
      const data = await res.json();
      if (!res.ok || data.error) throw new Error(data.error || 'Upload failed');
      block.src = data.url;
      if (!block.alt) block.alt = file.name.replace(/\.[^.]+$/, '');
      markDirty();
      render();
      toast('Image uploaded');
    } catch (err) {
      toast(err.message || 'Image upload failed', true);
    }
  }


  function buildTableBlock(block) {
    const wrap = document.createElement('div');
    wrap.className = 'sc-table-wrap';

    const table = document.createElement('table');
    table.className = 'sc-table';

    const thead = document.createElement('thead');
    const headRow = document.createElement('tr');
    block.headers.forEach((h, ci) => {
      const th = document.createElement('th');
      th.contentEditable = 'true';
      th.dataset.placeholder = 'Header';
      th.innerText = h;
      th.addEventListener('input', () => { block.headers[ci] = th.innerText; markDirty(); });
      headRow.appendChild(th);
    });
    thead.appendChild(headRow);
    table.appendChild(thead);

    const tbody = document.createElement('tbody');
    block.rows.forEach((row, ri) => {
      const tr = document.createElement('tr');
      row.forEach((cell, ci) => {
        const td = document.createElement('td');
        td.contentEditable = 'true';
        td.dataset.placeholder = '';
        td.innerText = cell;
        td.addEventListener('input', () => { block.rows[ri][ci] = td.innerText; markDirty(); });
        tr.appendChild(td);
      });
      tbody.appendChild(tr);
    });
    table.appendChild(tbody);
    wrap.appendChild(table);

    const controls = document.createElement('div');
    controls.className = 'sc-table-controls';
    controls.append(
      mkTableCtrlBtn('+ Row', () => {
        block.rows.push(block.headers.map(() => ''));
        markDirty(); render();
      }),
      mkTableCtrlBtn('+ Column', () => {
        block.headers.push('Column ' + (block.headers.length + 1));
        block.rows.forEach((r) => r.push(''));
        markDirty(); render();
      }),
      mkTableCtrlBtn('− Row', () => {
        if (block.rows.length > 1) { block.rows.pop(); markDirty(); render(); }
      }),
      mkTableCtrlBtn('− Column', () => {
        if (block.headers.length > 1) {
          block.headers.pop();
          block.rows.forEach((r) => r.pop());
          markDirty(); render();
        }
      })
    );
    wrap.appendChild(controls);

    return wrap;
  }

  function mkTableCtrlBtn(label, onClick) {
    const b = document.createElement('button');
    b.type = 'button';
    b.textContent = label;
    b.addEventListener('click', onClick);
    return b;
  }

  /* ---------------------------------------------------------
     References block — a numbered list of {text, url}, each with
     a live link checker (api/check_link.php).
     --------------------------------------------------------- */
  function buildReferencesBlock(block) {
    const wrap = document.createElement('div');
    wrap.className = 'sc-refs-block';

    if (!Array.isArray(block.items) || !block.items.length) block.items = [{ text: '', url: '', status: null }];

    const list = document.createElement('div');
    list.className = 'sc-refs-list';

    block.items.forEach((ref, idx) => {
      if (typeof ref === 'string') block.items[idx] = ref = { text: ref, url: '', status: null };
      const row = document.createElement('div');
      row.className = 'sc-ref-row';

      const num = document.createElement('span');
      num.className = 'sc-ref-num';
      num.textContent = '[' + (idx + 1) + ']';

      const textInput = document.createElement('input');
      textInput.type = 'text';
      textInput.className = 'sc-ref-text';
      textInput.placeholder = 'Reference title / label';
      textInput.value = ref.text || '';
      textInput.addEventListener('input', () => { ref.text = textInput.value; markDirty(); });

      const urlInput = document.createElement('input');
      urlInput.type = 'text';
      urlInput.className = 'sc-ref-url';
      urlInput.placeholder = 'https://…';
      urlInput.value = ref.url || '';
      urlInput.addEventListener('input', () => { ref.url = urlInput.value; ref.status = null; statusEl.className = 'sc-ref-status'; statusEl.textContent = ''; markDirty(); });

      const statusEl = document.createElement('span');
      statusEl.className = 'sc-ref-status' + (ref.status ? ' sc-ref-status-' + ref.status : '');
      statusEl.textContent = ref.status === 'ok' ? '✓' : ref.status === 'bad' ? '✕' : '';
      statusEl.title = ref.statusMsg || '';

      const checkBtn = document.createElement('button');
      checkBtn.type = 'button';
      checkBtn.className = 'sc-ref-check-btn';
      checkBtn.textContent = 'Check';
      checkBtn.addEventListener('click', async () => {
        if (!ref.url || !ref.url.trim()) { toast('Enter a URL first', true); return; }
        checkBtn.disabled = true;
        checkBtn.textContent = '…';
        const result = await checkLinkUrl(ref.url.trim());
        ref.status = result.ok ? 'ok' : 'bad';
        ref.statusMsg = result.message || '';
        statusEl.className = 'sc-ref-status sc-ref-status-' + ref.status;
        statusEl.textContent = ref.status === 'ok' ? '✓' : '✕';
        statusEl.title = ref.statusMsg;
        checkBtn.disabled = false;
        checkBtn.textContent = 'Check';
        markDirty();
      });

      const delBtn = document.createElement('button');
      delBtn.type = 'button';
      delBtn.className = 'sc-ref-del-btn';
      delBtn.textContent = '✕';
      delBtn.title = 'Remove reference';
      delBtn.addEventListener('click', () => {
        block.items.splice(idx, 1);
        if (!block.items.length) block.items.push({ text: '', url: '', status: null });
        markDirty();
        render();
      });

      row.append(num, textInput, urlInput, statusEl, checkBtn, delBtn);
      list.appendChild(row);
    });

    wrap.appendChild(list);

    const addBtn = document.createElement('button');
    addBtn.type = 'button';
    addBtn.className = 'sc-ref-add-btn';
    addBtn.textContent = '+ Add reference';
    addBtn.addEventListener('click', () => {
      block.items.push({ text: '', url: '', status: null });
      markDirty();
      render();
    });
    wrap.appendChild(addBtn);

    return wrap;
  }

  /** Shared link-checker call used by both the References block and the
   *  inline "Insert Link" popover. Hits api/check_link.php. */
  async function checkLinkUrl(url) {
    try {
      const res = await fetch('api/check_link.php?url=' + encodeURIComponent(url));
      const data = await res.json();
      return data;
    } catch (err) {
      return { ok: false, message: 'Could not reach the link checker' };
    }
  }

  /* ---------------------------------------------------------
     Insert Link popover — inserts [text](url) markdown at the
     caret position inside a text block's contenteditable field.
     --------------------------------------------------------- */
  let activeLinkPopover = null;
  let savedCaretRange = null;

  function closeInsertLinkPopover() {
    if (activeLinkPopover) {
      activeLinkPopover.remove();
      activeLinkPopover = null;
    }
    document.removeEventListener('mousedown', outsideLinkPopoverHandler, true);
  }

  function outsideLinkPopoverHandler(e) {
    if (activeLinkPopover && !activeLinkPopover.contains(e.target)) closeInsertLinkPopover();
  }

  function openInsertLinkPopover(block, anchorBtn) {
    closeInsertLinkPopover();

    const editableEl = document.activeElement;
    const sel = window.getSelection();
    savedCaretRange = (sel && sel.rangeCount) ? sel.getRangeAt(0).cloneRange() : null;
    const selectedText = savedCaretRange ? savedCaretRange.toString() : '';

    const pop = document.createElement('div');
    pop.className = 'sc-link-popover';

    const textInput = document.createElement('input');
    textInput.type = 'text';
    textInput.placeholder = 'Link text';
    textInput.value = selectedText;

    const urlInput = document.createElement('input');
    urlInput.type = 'text';
    urlInput.placeholder = 'https://…';

    const statusRow = document.createElement('div');
    statusRow.className = 'sc-link-popover-status';

    const btnRow = document.createElement('div');
    btnRow.className = 'sc-link-popover-buttons';

    const verifyBtn = document.createElement('button');
    verifyBtn.type = 'button';
    verifyBtn.textContent = 'Verify link';
    verifyBtn.addEventListener('click', async () => {
      if (!urlInput.value.trim()) { statusRow.textContent = 'Enter a URL first'; statusRow.className = 'sc-link-popover-status sc-ref-status-bad'; return; }
      verifyBtn.disabled = true;
      verifyBtn.textContent = 'Checking…';
      const result = await checkLinkUrl(urlInput.value.trim());
      statusRow.textContent = result.message || (result.ok ? 'Link looks good' : 'Link unreachable');
      statusRow.className = 'sc-link-popover-status ' + (result.ok ? 'sc-ref-status-ok' : 'sc-ref-status-bad');
      verifyBtn.disabled = false;
      verifyBtn.textContent = 'Verify link';
    });

    const insertBtn = document.createElement('button');
    insertBtn.type = 'button';
    insertBtn.className = 'sc-btn-primary-mini';
    insertBtn.textContent = 'Insert';
    insertBtn.addEventListener('click', () => {
      const text = textInput.value.trim() || urlInput.value.trim();
      const url = urlInput.value.trim();
      if (!url) { statusRow.textContent = 'URL is required'; statusRow.className = 'sc-link-popover-status sc-ref-status-bad'; return; }
      insertMarkdownAtCaret(editableEl, `[${text}](${url})`, savedCaretRange);
      block[block.type === 'list' ? 'items' : 'text'] = editableEl.innerText;
      markDirty();
      closeInsertLinkPopover();
    });

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.textContent = 'Cancel';
    cancelBtn.addEventListener('click', closeInsertLinkPopover);

    btnRow.append(verifyBtn, cancelBtn, insertBtn);
    pop.append(textInput, urlInput, statusRow, btnRow);
    document.body.appendChild(pop);

    const rect = anchorBtn.getBoundingClientRect();
    pop.style.top = (window.scrollY + rect.bottom + 6) + 'px';
    let left = window.scrollX + rect.left;
    const maxLeft = window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 12;
    pop.style.left = Math.max(12, Math.min(left, maxLeft)) + 'px';

    activeLinkPopover = pop;
    urlInput.focus();
    setTimeout(() => document.addEventListener('mousedown', outsideLinkPopoverHandler, true), 0);
  }

  /** Insert `markdown` text at a saved Range inside `el` (a contenteditable),
   *  falling back to appending at the end if the range is missing/stale. */
  function insertMarkdownAtCaret(el, markdown, range) {
    el.focus();
    const sel = window.getSelection();
    sel.removeAllRanges();
    if (range && el.contains(range.startContainer)) {
      sel.addRange(range);
    } else {
      const r = document.createRange();
      r.selectNodeContents(el);
      r.collapse(false);
      sel.addRange(r);
    }
    document.execCommand('insertText', false, markdown);
  }

  /* ---------------------------------------------------------
     Block operations
     --------------------------------------------------------- */
  function insertBlock(type, index) {
    const block = createBlock(type);
    state.blocks.splice(index, 0, block);
    markDirty();
    render();
    return block;
  }

  function moveBlock(id, delta) {
    const idx = state.blocks.findIndex((b) => b.id === id);
    if (idx === -1) return;
    const newIdx = idx + delta;
    if (newIdx < 0 || newIdx >= state.blocks.length) return;
    const [b] = state.blocks.splice(idx, 1);
    state.blocks.splice(newIdx, 0, b);
    markDirty();
    render();
  }

  function duplicateBlock(id) {
    const idx = state.blocks.findIndex((b) => b.id === id);
    if (idx === -1) return;
    const copy = JSON.parse(JSON.stringify(state.blocks[idx]));
    copy.id = newId();
    state.blocks.splice(idx + 1, 0, copy);
    markDirty();
    render();
  }

  function deleteBlock(id) {
    state.blocks = state.blocks.filter((b) => b.id !== id);
    markDirty();
    render();
  }

  function reorderBlock(draggedId, targetId, placeAfter) {
    const fromIdx = state.blocks.findIndex((b) => b.id === draggedId);
    if (fromIdx === -1) return;
    const [b] = state.blocks.splice(fromIdx, 1);
    let toIdx = state.blocks.findIndex((bl) => bl.id === targetId);
    if (toIdx === -1) toIdx = state.blocks.length;
    if (placeAfter) toIdx += 1;
    state.blocks.splice(toIdx, 0, b);
    markDirty();
    render();
  }

  /* ---------------------------------------------------------
     Canvas drag & drop (palette -> canvas, and block reorder)
     --------------------------------------------------------- */
  function setupCanvasDnD() {
    $canvas.addEventListener('dragover', (e) => {
      e.preventDefault();
      // Must match the source's effectAllowed, otherwise the browser cancels the drop.
      e.dataTransfer.dropEffect = e.dataTransfer.types.includes('application/sc-block-id') ? 'move' : 'copy';
      $canvas.classList.add('sc-drop-armed');
      updateDropIndicator(e.clientY);
    });

    $canvas.addEventListener('dragleave', (e) => {
      if (!$canvas.contains(e.relatedTarget)) {
        $canvas.classList.remove('sc-drop-armed');
        clearDropIndicators();
      }
    });

    $canvas.addEventListener('drop', (e) => {
      e.preventDefault();
      $canvas.classList.remove('sc-drop-armed');
      const target = clearDropIndicators();

      // Dropping OS image files directly onto empty canvas area
      if (e.dataTransfer.files && e.dataTransfer.files.length && !e.dataTransfer.getData('application/sc-block-id') && !e.dataTransfer.getData('application/sc-new-block')) {
        const idx = target ? computeInsertIndex(target) : state.blocks.length;
        Array.from(e.dataTransfer.files).forEach((file, i) => {
          if (file.type.startsWith('image/')) {
            const block = createBlock('image');
            state.blocks.splice(idx + i, 0, block);
            uploadImageIntoBlock(block, file);
          }
        });
        markDirty();
        render();
        return;
      }

      const newType = e.dataTransfer.getData('application/sc-new-block');
      const draggedId = e.dataTransfer.getData('application/sc-block-id');

      const idx = target ? computeInsertIndex(target) : state.blocks.length;

      if (newType) {
        insertBlock(newType, idx);
      } else if (draggedId) {
        const fromIdx = state.blocks.findIndex((b) => b.id === draggedId);
        if (fromIdx === -1) return;
        const [b] = state.blocks.splice(fromIdx, 1);
        let insertAt = idx;
        if (fromIdx < idx) insertAt -= 1;
        state.blocks.splice(insertAt, 0, b);
        markDirty();
        render();
      }
    });
  }

  let lastIndicatorEl = null;
  let lastIndicatorPos = null; // 'before' | 'after'

  function updateDropIndicator(clientY) {
    clearIndicatorClasses();
    const blockEls = Array.from($canvas.querySelectorAll('.sc-block'));
    if (blockEls.length === 0) return;

    // Insert before the first block whose middle is below the pointer (works for tall blocks too).
    const next = blockEls.find((el) => { const r = el.getBoundingClientRect(); return clientY < r.top + r.height / 2; });
    const closest = next || blockEls[blockEls.length - 1];
    const closestPos = next ? 'before' : 'after';

    if (closest) {
      closest.classList.add(closestPos === 'before' ? 'sc-drop-target-before' : 'sc-drop-target-after');
      lastIndicatorEl = closest;
      lastIndicatorPos = closestPos;
    }
  }

  function clearIndicatorClasses() {
    $canvas.querySelectorAll('.sc-drop-target-before, .sc-drop-target-after')
      .forEach((el) => el.classList.remove('sc-drop-target-before', 'sc-drop-target-after'));
  }

  function clearDropIndicators() {
    const result = lastIndicatorEl ? { el: lastIndicatorEl, pos: lastIndicatorPos } : null;
    clearIndicatorClasses();
    lastIndicatorEl = null;
    lastIndicatorPos = null;
    return result;
  }

  function computeInsertIndex(target) {
    const id = target.el.dataset.id;
    let idx = state.blocks.findIndex((b) => b.id === id);
    if (idx === -1) return state.blocks.length;
    if (target.pos === 'after') idx += 1;
    return idx;
  }

  function setupPaletteDnD() {
    document.querySelectorAll('.sc-palette-item').forEach((item) => {
      item.setAttribute('draggable', 'true');
      item.addEventListener('dragstart', (e) => {
        e.dataTransfer.setData('application/sc-new-block', item.dataset.type);
        e.dataTransfer.effectAllowed = 'copy';
      });
      // click also inserts at the end, for non-drag users / mobile
      item.addEventListener('click', () => {
        insertBlock(item.dataset.type, state.blocks.length);
        toast(BLOCK_LABELS[item.dataset.type] + ' added');
      });
    });
  }

  /* ---------------------------------------------------------
     Markdown serialization
     --------------------------------------------------------- */
  function mdEscapeCell(text) {
    return String(text || '').replace(/\|/g, '\\|').replace(/\n/g, ' ');
  }

  function blocksToMarkdown(blocks) {
    const parts = [];
    blocks.forEach((b) => {
      const start = parts.length;
      switch (b.type) {
        case 'h1': parts.push(`# ${b.text || ''}`); break;
        case 'h2': parts.push(`## ${b.text || ''}`); break;
        case 'h3': parts.push(`### ${b.text || ''}`); break;
        case 'paragraph': parts.push(`${b.text || ''}`); break;
        case 'quote':
          parts.push((b.text || '').split('\n').map((l) => `> ${l}`).join('\n'));
          break;
        case 'code':
          parts.push('```' + (b.lang || '') + '\n' + (b.code || '') + '\n```');
          break;
        case 'list': {
          const lines = b.items.map((item, i) => b.ordered ? `${i + 1}. ${item}` : `- ${item}`);
          parts.push(lines.join('\n'));
          break;
        }
        case 'image': {
          const alt = (b.alt || '').replace(/[\[\]]/g, '');
          const cap = b.caption ? ` "${b.caption.replace(/"/g, '\\"')}"` : '';
          const attrs = [];
          if (typeof b.width === 'number' && b.width !== 100) attrs.push(`width=${b.width}`);
          if (b.align && b.align !== 'center') attrs.push(`align=${b.align}`);
          const attrStr = attrs.length ? `{${attrs.join(' ')}}` : '';
          parts.push(`![${alt}](${b.src || ''}${cap})${attrStr}`);
          break;
        }
        case 'table': {
          const head = `| ${b.headers.map(mdEscapeCell).join(' | ')} |`;
          const sep = `| ${b.headers.map(() => '---').join(' | ')} |`;
          const rows = b.rows.map((r) => `| ${r.map(mdEscapeCell).join(' | ')} |`);
          parts.push([head, sep, ...rows].join('\n'));
          break;
        }
        case 'divider': parts.push('---'); break;
        case 'reference': {
          const items = (b.items || []).filter((r) => r && (r.text || r.url));
          if (items.length) {
            const lines = items.map((r) => `- [${(r.text || r.url || '').replace(/[\[\]]/g, '')}](${r.url || ''})`);
            parts.push(['[References]', ...lines].join('\n'));
          }
          break;
        }
      }
      const open = window.SCMD.styleOpen(b.style || {});
      if (open && parts.length > start) parts.push(`${open}\n${parts.splice(start).join('\n\n')}\n:::`);
    });
    let md = parts.join('\n\n') + '\n';
    if (state.direction === 'rtl') md = '<!-- dir: rtl -->\n' + md;
    return md;
  }

  /* ---------------------------------------------------------
     Markdown parsing (custom md -> blocks)
     --------------------------------------------------------- */
  function markdownToBlocks(md) {
    let raw = (md || '').replace(/\r\n/g, '\n');
    const dirMatch = raw.match(/^<!--\s*dir:\s*(rtl|ltr)\s*-->\n?/i);
    state.direction = dirMatch ? dirMatch[1].toLowerCase() : 'ltr';
    if (dirMatch) raw = raw.slice(dirMatch[0].length);

    const lines = raw.split('\n');
    const blocks = [];
    let i = 0;

    const isBlank = (l) => l.trim() === '';

    while (i < lines.length) {
      const line = lines[i];

      if (isBlank(line)) { i++; continue; }

      const sm = line.match(/^:::style ((?:\w+=\w+ ?)+)$/);
      if (sm) {
        const inner = [];
        for (i++; i < lines.length && !/^:::\s*$/.test(lines[i]); i++) inner.push(lines[i]);
        i++;
        const style = Object.fromEntries(sm[1].trim().split(' ').map((p) => p.split('=')));
        const dir = state.direction;
        markdownToBlocks(inner.join('\n')).forEach((x) => blocks.push(Object.assign(x, { style })));
        state.direction = dir;
        continue;
      }

      // Heading
      let m = line.match(/^(#{1,6})\s+(.*)$/);
      if (m) {
        const level = Math.min(3, m[1].length);
        blocks.push({ id: newId(), type: `h${level}`, text: m[2].trim() });
        i++;
        continue;
      }

      // Divider
      if (/^(-{3,}|\*{3,}|_{3,})\s*$/.test(line)) {
        blocks.push({ id: newId(), type: 'divider' });
        i++;
        continue;
      }

      // Image (its own line) — optional trailing {width=NN align=left|center|right}
      m = line.match(/^!\[([^\]]*)\]\(([^\s)]+)(?:\s+"([^"]*)")?\)(?:\{([^}]*)\})?\s*$/);
      if (m) {
        const imgBlock = {
          id: newId(), type: 'image', alt: m[1], src: m[2], caption: m[3] || '',
          width: 100, align: 'center',
        };
        if (m[4]) {
          const wMatch = m[4].match(/width=(\d+)/);
          const aMatch = m[4].match(/align=(left|center|right)/);
          if (wMatch) imgBlock.width = Math.max(15, Math.min(100, parseInt(wMatch[1], 10)));
          if (aMatch) imgBlock.align = aMatch[1];
        }
        blocks.push(imgBlock);
        i++;
        continue;
      }

      // Fenced code block
      m = line.match(/^```(\w*)\s*$/);
      if (m) {
        const lang = m[1] || '';
        const codeLines = [];
        i++;
        while (i < lines.length && !/^```\s*$/.test(lines[i])) {
          codeLines.push(lines[i]);
          i++;
        }
        i++; // skip closing fence
        blocks.push({ id: newId(), type: 'code', lang, code: codeLines.join('\n') });
        continue;
      }

      // Blockquote
      if (/^>\s?/.test(line)) {
        const quoteLines = [];
        while (i < lines.length && /^>\s?/.test(lines[i])) {
          quoteLines.push(lines[i].replace(/^>\s?/, ''));
          i++;
        }
        blocks.push({ id: newId(), type: 'quote', text: quoteLines.join('\n') });
        continue;
      }

      // Table (header line with |, separator line with ---)
      if (/\|/.test(line) && i + 1 < lines.length && /^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/.test(lines[i + 1])) {
        const parseRow = (rowLine) => rowLine
          .trim()
          .replace(/^\|/, '')
          .replace(/\|$/, '')
          .split('|')
          .map((c) => c.trim().replace(/\\\|/g, '|'));

        const headers = parseRow(line);
        i += 2; // skip header + separator
        const rows = [];
        while (i < lines.length && /\|/.test(lines[i]) && !isBlank(lines[i])) {
          rows.push(parseRow(lines[i]));
          i++;
        }
        if (rows.length === 0) rows.push(headers.map(() => ''));
        blocks.push({ id: newId(), type: 'table', headers, rows });
        continue;
      }

      // References block: "[References]" header followed by "- [text](url)" lines
      if (/^\[References\]\s*$/i.test(line)) {
        i++;
        const items = [];
        const refRe = /^\s*[-*+]\s+\[([^\]]*)\]\(([^\s)]*)\)\s*$/;
        while (i < lines.length && refRe.test(lines[i])) {
          const m = lines[i].match(refRe);
          items.push({ text: m[1], url: m[2], status: null });
          i++;
        }
        if (!items.length) items.push({ text: '', url: '', status: null });
        blocks.push({ id: newId(), type: 'reference', items });
        continue;
      }

      // List (unordered or ordered), consecutive lines
      if (/^\s*([-*+]|\d+\.)\s+/.test(line)) {
        const ordered = /^\s*\d+\.\s+/.test(line);
        const items = [];
        const re = ordered ? /^\s*\d+\.\s+(.*)$/ : /^\s*[-*+]\s+(.*)$/;
        while (i < lines.length && re.test(lines[i])) {
          items.push(lines[i].match(re)[1]);
          i++;
        }
        blocks.push({ id: newId(), type: 'list', ordered, items });
        continue;
      }

      // Paragraph: gather until blank line or a line starting a new block type
      const paraLines = [];
      while (i < lines.length && !isBlank(lines[i]) && !/^:::/.test(lines[i]) &&
        !/^(#{1,6})\s+/.test(lines[i]) &&
        !/^```/.test(lines[i]) &&
        !/^>\s?/.test(lines[i]) &&
        !/^(-{3,}|\*{3,}|_{3,})\s*$/.test(lines[i]) &&
        !/^!\[[^\]]*\]\(/.test(lines[i]) &&
        !/^\[References\]\s*$/i.test(lines[i]) &&
        !/^\s*([-*+]|\d+\.)\s+/.test(lines[i])) {
        paraLines.push(lines[i]);
        i++;
      }
      if (paraLines.length) {
        blocks.push({ id: newId(), type: 'paragraph', text: paraLines.join('\n') });
      } else {
        i++; // safety: avoid infinite loop on unrecognized line
      }
    }

    return blocks;
  }

  /* ---------------------------------------------------------
     PDF export — server-side, via includes/PdfBuilder.php (mPDF).
     Every block is rendered with explicit font/size/line-height/
     spacing rules (see PdfBuilder's $typography table), overridable
     from the "PDF Settings" panel below. No browser print dialog.
     --------------------------------------------------------- */
  async function exportArticlePdf() {
    syncWriter();
    if (!state.blocks.length) {
      toast('Add some content before exporting', true);
      return;
    }
    const h1 = state.blocks.find((b) => b.type === 'h1');
    const title = (h1 && h1.text ? h1.text : ($filenameInput.value || 'Untitled Article')).trim() || 'Untitled Article';
    const filename = ($filenameInput.value || 'article').trim().replace(/[^a-zA-Z0-9\-_]/g, '-') || 'article';

    toast('Generating PDF…');
    try {
      const res = await fetch('api/export_pdf.php', {
        method: 'POST',
        headers: scCsrfHeaders({ 'Content-Type': 'application/json' }),
        body: JSON.stringify({
          blocks: state.blocks,
          title,
          direction: state.direction,
          filename,
          typography: state.pdfTypography,
        }),
      });
      if (!res.ok) {
        let msg = 'PDF generation failed';
        try { const err = await res.json(); msg = err.error || msg; } catch (_) {}
        throw new Error(msg);
      }
      const blob = await res.blob();
      const url = URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = filename + '.pdf';
      document.body.appendChild(a);
      a.click();
      a.remove();
      URL.revokeObjectURL(url);
      toast('PDF downloaded');
    } catch (err) {
      toast(err.message || 'PDF export failed', true);
    }
  }

  /* ---------------------------------------------------------
     PDF Settings panel — per-block-type overrides (size, line
     height, space after) sent as `typography` on every export.
     Mirrors includes/PdfBuilder.php's $typography table.
     --------------------------------------------------------- */
  const PDF_TYPO_BLOCK_TYPES = [
    ['h1', 'Heading 1'], ['h2', 'Heading 2'], ['h3', 'Heading 3'],
    ['paragraph', 'Paragraph'], ['quote', 'Quote'], ['code', 'Code'],
    ['list', 'List'], ['table', 'Table'], ['reference', 'References'],
  ];

  function openPdfSettingsModal() {
    closePdfSettingsModal();
    const overlay = document.createElement('div');
    overlay.className = 'sc-modal-overlay';
    overlay.id = 'sc-pdf-settings-overlay';

    const modal = document.createElement('div');
    modal.className = 'sc-modal';

    const header = document.createElement('div');
    header.className = 'sc-modal-header';
    header.innerHTML = `<h3>PDF Settings</h3><p>Fine-tune font size, line height &amp; spacing per block type. Leave blank to use the default.</p>`;
    modal.appendChild(header);

    const grid = document.createElement('div');
    grid.className = 'sc-pdf-settings-grid';
    grid.innerHTML = `
      <div class="sc-pdf-settings-row sc-pdf-settings-head">
        <span>Block type</span><span>Size (pt)</span><span>Line height</span><span>Space after (mm)</span>
      </div>`;

    PDF_TYPO_BLOCK_TYPES.forEach(([type, label]) => {
      const overrides = state.pdfTypography[type] || {};
      const row = document.createElement('div');
      row.className = 'sc-pdf-settings-row';

      const nameEl = document.createElement('span');
      nameEl.textContent = label;

      const sizeInput = mkPdfSettingInput(overrides.size, '10.5', (v) => setPdfTypoField(type, 'size', v));
      const lhInput = mkPdfSettingInput(overrides.lineHeight, '1.55', (v) => setPdfTypoField(type, 'lineHeight', v));
      const spInput = mkPdfSettingInput(overrides.spaceAfter, '3.2', (v) => setPdfTypoField(type, 'spaceAfter', v));

      row.append(nameEl, sizeInput, lhInput, spInput);
      grid.appendChild(row);
    });
    modal.appendChild(grid);

    const footer = document.createElement('div');
    footer.className = 'sc-modal-footer';
    const resetBtn = document.createElement('button');
    resetBtn.type = 'button';
    resetBtn.className = 'sc-btn sc-btn-ghost';
    resetBtn.textContent = 'Reset to defaults';
    resetBtn.addEventListener('click', () => {
      state.pdfTypography = {};
      savePdfTypography();
      openPdfSettingsModal(); // re-render fresh
    });
    const doneBtn = document.createElement('button');
    doneBtn.type = 'button';
    doneBtn.className = 'sc-btn sc-btn-primary';
    doneBtn.textContent = 'Done';
    doneBtn.addEventListener('click', closePdfSettingsModal);
    footer.append(resetBtn, doneBtn);
    modal.appendChild(footer);

    overlay.appendChild(modal);
    overlay.addEventListener('mousedown', (e) => { if (e.target === overlay) closePdfSettingsModal(); });
    document.body.appendChild(overlay);
  }

  function mkPdfSettingInput(value, placeholder, onChange) {
    const input = document.createElement('input');
    input.type = 'number';
    input.step = '0.1';
    input.placeholder = placeholder;
    if (value !== undefined && value !== null) input.value = value;
    input.addEventListener('input', () => onChange(input.value));
    return input;
  }

  function setPdfTypoField(type, field, rawValue) {
    if (!state.pdfTypography[type]) state.pdfTypography[type] = {};
    const v = parseFloat(rawValue);
    if (rawValue === '' || isNaN(v)) {
      delete state.pdfTypography[type][field];
      if (!Object.keys(state.pdfTypography[type]).length) delete state.pdfTypography[type];
    } else {
      state.pdfTypography[type][field] = v;
    }
    savePdfTypography();
  }

  function closePdfSettingsModal() {
    const existing = document.getElementById('sc-pdf-settings-overlay');
    if (existing) existing.remove();
  }


  /* ---------------------------------------------------------
     File operations
     --------------------------------------------------------- */
  async function refreshFileList() {
    try {
      const res = await fetch('api/list.php');
      const data = await res.json();
      if (!res.ok || data.error) throw new Error(data.error || 'Could not list articles');
      renderFileList(data.items);
    } catch (err) {
      $fileList.innerHTML = `<div class="sc-empty-files">Could not load articles: ${escapeHtml(err.message)}</div>`;
    }
  }

  function renderFileList(items) {
    $fileList.innerHTML = '';
    if (!items.length) {
      $fileList.innerHTML = `<div class="sc-empty-files">No saved articles yet. Write something and hit Save.</div>`;
      return;
    }
    items.forEach((item) => {
      const el = document.createElement('div');
      el.className = 'sc-file-item' + (item.filename === state.currentFile ? ' sc-file-active' : '');
      const date = new Date(item.modified);
      el.innerHTML = `
        <button class="sc-file-delete" title="Delete">✕</button>
        <div class="sc-file-title">${escapeHtml(item.title)}</div>
        <div class="sc-file-meta"><span>${escapeHtml(item.filename)}</span><span>${date.toLocaleDateString()}</span></div>
        <div class="sc-file-preview">${escapeHtml(item.preview)}</div>
      `;
      el.addEventListener('click', (e) => {
        if (e.target.closest('.sc-file-delete')) return;
        loadArticle(item.filename);
      });
      el.querySelector('.sc-file-delete').addEventListener('click', async (e) => {
        e.stopPropagation();
        if (!confirm(`Delete "${item.title}"? This cannot be undone.`)) return;
        await deleteArticle(item.filename);
      });
      $fileList.appendChild(el);
    });
  }

  function escapeHtml(s) {
    return String(s || '').replace(/[&<>"']/g, (c) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
  }

  async function loadArticle(filename) {
    if (state.dirty && !confirm('Discard unsaved changes and load this article?')) return;
    try {
      const res = await fetch('api/load.php?file=' + encodeURIComponent(filename));
      const data = await res.json();
      if (res.status === 404 && window.SC_ARTICLE_ID) {
        state.blocks = [];
        state.currentFile = null;
        state.dirty = false;
        state.direction = window.SC_ARTICLE_LANG === 'ar' ? 'rtl' : 'ltr';
        $filenameInput.value = filename.replace(/\.md$/i, '');
        syncLangUi();
        render();
        if (window.SC_ARTICLE_LANG === 'ar') {
          toast('No Arabic version yet — write, paste or import it here, then click Save.');
        }
        return;
      }
      if (!res.ok || data.error) throw new Error(data.error || 'Could not load article');
      state.blocks = markdownToBlocks(data.content);
      state.currentFile = data.filename;
      state.dirty = false;
      state.importMeta = null;
      if (data.lang) window.SC_ARTICLE_LANG = data.lang;
      if (window.SC_ARTICLE_LANG === 'ar') state.direction = 'rtl';
      if (data.article_id) {
        bindArticle({ article_id: data.article_id, uuid: data.article_uuid || '' }, data.lang);
      } else {
        unbindArticle();   // a loose file must never inherit the previous article's id (Save would overwrite that article)
      }
      $filenameInput.value = data.filename.replace(/\.md$/i, '');
      render();
      refreshFileList();
      toast('Loaded ' + data.filename);
    } catch (err) {
      toast(err.message || 'Failed to load article', true);
    }
  }

  async function saveArticle() {
    const name = ($filenameInput.value || '').trim();
    if (!name) {
      toast('Give the article a title/filename first', true);
      $filenameInput.focus();
      return;
    }
    const content = view === 'writer' && writer ? writer.ta.value : blocksToMarkdown(state.blocks);
    if (!confirmLanguage(content)) return;
    try {
      const res = await fetch('api/save.php', {
        method: 'POST',
        headers: scCsrfHeaders({ 'Content-Type': 'application/json' }),
        body: JSON.stringify({
          filename: name,
          current_file: state.currentFile,
          content,
          article_id: window.SC_ARTICLE_ID || null,
          lang: window.SC_ARTICLE_LANG || 'en',
          meta: window.SC_ARTICLE_ID ? null : state.importMeta,
        }),
      });
      const data = await res.json();
      if (!res.ok || data.error) throw new Error(data.error || 'Save failed');
      state.currentFile = data.filename;
      state.dirty = false;
      if (writer) { try { localStorage.removeItem(writer.key); } catch (_) {} window.onbeforeunload = null; }
      $filenameInput.value = data.filename.replace(/\.md$/i, '');
      if (data.article) bindArticle(data.article, data.lang || window.SC_ARTICLE_LANG);
      refreshFileList();
      if (data.created) {
        state.importMeta = null;
        toast('Saved as a draft article. Set its title, tag and excerpt, then publish.');
        openDetailsModal();
      } else {
        toast('Saved (' + String(data.lang || window.SC_ARTICLE_LANG || 'en').toUpperCase() + ') as ' + data.filename);
      }
    } catch (err) {
      toast(err.message || 'Save failed', true);
    }
  }

  /* ---------------------------------------------------------
     Article binding + Details panel (title, slug, tag, excerpt, publish)
     --------------------------------------------------------- */
  /* The EN/AR links and the Save label must always describe the article that is open NOW,
     not the one the page was first loaded with. */
  function syncLangUi() {
    const box = document.getElementById('sc-lang-switch');
    const lang = window.SC_ARTICLE_LANG === 'ar' ? 'ar' : 'en';
    const id = window.SC_ARTICLE_ID;
    if (box) {
      box.hidden = !id;
      const uuid = state.article && state.article.uuid;
      const base = uuid ? '?article=' + encodeURIComponent(uuid) : '?article_id=' + id;
      box.querySelectorAll('a[data-lang]').forEach((a) => {
        const on = a.dataset.lang === lang;
        if (id) a.setAttribute('href', base + '&lang=' + a.dataset.lang);
        a.classList.toggle('sc-btn-primary', on);
        a.classList.toggle('sc-btn-ghost', !on);
      });
    }
    if ($btnSave) $btnSave.textContent = 'Save ' + lang.toUpperCase();
  }

  /* Asks before saving text that clearly belongs to the other language. */
  function confirmLanguage(content) {
    const text = content.replace(/```[\s\S]*?```/g, ' ').replace(/<!--[\s\S]*?-->/g, ' ')
      .replace(/\]\([^)]*\)/g, ']').replace(/https?:\/\/\S+/g, ' ');
    const ar = (text.match(/[\u0621-\u064A]/g) || []).length;
    const en = (text.match(/[A-Za-z]/g) || []).length;
    if (ar + en < 40) return true;
    const share = ar / (ar + en);
    if ((window.SC_ARTICLE_LANG || 'en') === 'ar') {
      return share > 0.2 || confirm('You are saving to the ARABIC version, but the text is mostly English.\nSave anyway?');
    }
    return share < 0.5 || confirm('You are saving to the ENGLISH version, but the text is mostly Arabic.\nSave anyway?');
  }

  function bindArticle(a, lang) {
    state.article = a;
    window.SC_ARTICLE_ID = a.article_id;
    const useLang = lang === 'ar' ? 'ar' : (lang === 'en' ? 'en' : (window.SC_ARTICLE_LANG || 'en'));
    window.SC_ARTICLE_LANG = useLang;
    syncLangUi();
    try {
      const q = (a.uuid ? '?article=' + encodeURIComponent(a.uuid) : '?article_id=' + a.article_id) + (useLang === 'ar' ? '&lang=ar' : '');
      history.replaceState(null, '', location.pathname + q);
    } catch (_) { /* non-critical */ }
  }

  function unbindArticle() {
    state.article = null;
    state.importMeta = null;
    window.SC_ARTICLE_ID = null;
    window.SC_ARTICLE_FILE = null;
    window.SC_ARTICLE_LANG = 'en';   // a new or loose document must not inherit the last article's language
    syncLangUi();
    try { history.replaceState(null, '', location.pathname); } catch (_) { /* non-critical */ }
  }

  function closeDetailsModal() {
    const o = document.getElementById('sc-details-overlay');
    if (o) o.remove();
  }

  async function openDetailsModal() {
    closeDetailsModal();
    if (!window.SC_ARTICLE_ID) {
      toast('Save the article first, then set its details.', true);
      return;
    }
    let a;
    try {
      const res = await fetch('api/meta.php?article_id=' + encodeURIComponent(window.SC_ARTICLE_ID));
      const data = await res.json();
      if (!res.ok || data.error) throw new Error(data.error || 'Could not load details');
      a = data.article;
      state.article = a;
    } catch (err) {
      toast(err.message || 'Could not load details', true);
      return;
    }

    const overlay = document.createElement('div');
    overlay.className = 'sc-modal-overlay';
    overlay.id = 'sc-details-overlay';
    const modal = document.createElement('div');
    modal.className = 'sc-modal';
    modal.innerHTML = `
      <div class="sc-modal-header">
        <h3>Article details</h3>
        <p>These show on the article cards and the public page. The article stays hidden until you tick Published${a.can_publish ? '' : ' (needs the publish permission)'}.</p>
      </div>
      <div class="sc-details-form">
        <label>Title (English)<input type="text" id="sc-d-title" maxlength="160"></label>
        <label>Title (Arabic / العربية)<input type="text" id="sc-d-title-ar" dir="rtl" maxlength="160" placeholder="عنوان المقال بالعربية"></label>
        <label>Slug <small>(the URL part; leave blank to build it from the title)</small><input type="text" id="sc-d-slug" maxlength="80"></label>
        <label>Tag / topic (English)<input type="text" id="sc-d-tag" maxlength="40"></label>
        <label>Tag / topic (Arabic)<input type="text" id="sc-d-tag-ar" dir="rtl" maxlength="40" placeholder="موضوع"></label>
        <label>Excerpt (English) <small>(short summary, max 300 characters)</small><textarea id="sc-d-excerpt" rows="2" maxlength="300"></textarea></label>
        <label>Excerpt (Arabic / الملخص) <small>(max 300 characters)</small><textarea id="sc-d-excerpt-ar" dir="rtl" rows="2" maxlength="300" placeholder="ملخص قصير يظهر في بطاقة المقال"></textarea></label>
        <div id="sc-d-cats" class="sc-d-cats" hidden><span>Categories</span></div>
        <label class="sc-details-check"><input type="checkbox" id="sc-d-pub"> Published (visible on the public site)</label>
        <div class="sc-details-err" id="sc-d-err" hidden></div>
      </div>
      <div class="sc-modal-footer">
        <button type="button" class="sc-btn sc-btn-outline" id="sc-d-cancel">Close</button>
        <button type="button" class="sc-btn sc-btn-primary" id="sc-d-save">Save details</button>
      </div>`;
    overlay.appendChild(modal);
    document.body.appendChild(overlay);

    const $ = (id) => modal.querySelector(id);
    $('#sc-d-title').value = a.title || '';
    $('#sc-d-title-ar').value = a.title_ar || '';
    $('#sc-d-slug').value = a.slug || '';
    $('#sc-d-tag').value = (a.tag && a.tag.toLowerCase() !== 'topic') ? a.tag : '';
    $('#sc-d-tag-ar').value = a.tag_ar || '';
    $('#sc-d-excerpt').value = a.excerpt || '';
    $('#sc-d-excerpt-ar').value = a.excerpt_ar || '';
    $('#sc-d-pub').checked = !!a.is_published;
    $('#sc-d-pub').disabled = !a.can_publish;
    const $cats = $('#sc-d-cats');
    (a.categories || []).forEach((c) => {
      const l = document.createElement('label');
      const i = document.createElement('input');
      i.type = a.max_categories > 1 ? 'checkbox' : 'radio';
      i.name = 'sc-d-cat'; i.value = c.id; i.checked = c.checked; i.disabled = !c.allowed && !c.checked;
      l.append(i, ' ' + c.name);
      $cats.appendChild(l);
      $cats.hidden = false;
    });

    overlay.addEventListener('mousedown', (e) => { if (e.target === overlay) closeDetailsModal(); });
    $('#sc-d-cancel').addEventListener('click', closeDetailsModal);
    $('#sc-d-save').addEventListener('click', async () => {
      const err = $('#sc-d-err');
      err.hidden = true;
      try {
        const res = await fetch('api/meta.php', {
          method: 'POST',
          headers: scCsrfHeaders({ 'Content-Type': 'application/json' }),
          body: JSON.stringify({
            article_id: window.SC_ARTICLE_ID,
            title: $('#sc-d-title').value,
            title_ar: $('#sc-d-title-ar').value,
            slug: $('#sc-d-slug').value,
            tag: $('#sc-d-tag').value,
            tag_ar: $('#sc-d-tag-ar').value,
            excerpt: $('#sc-d-excerpt').value,
            excerpt_ar: $('#sc-d-excerpt-ar').value,
            is_published: $('#sc-d-pub').checked ? 1 : 0,
            category_ids: $cats.hidden ? null : Array.from($cats.querySelectorAll('input:checked'), (i) => Number(i.value)),
          }),
        });
        const data = await res.json();
        if (!res.ok || data.error) throw new Error(data.error || 'Could not save details');
        state.article = data.article;
        closeDetailsModal();
        toast(data.article.is_published ? 'Details saved. The article is published.' : 'Details saved (still a draft).');
      } catch (e) {
        err.textContent = e.message || 'Could not save details';
        err.hidden = false;
      }
    });
    $('#sc-d-title').focus();
  }

  // When opened from a CMS article, load its linked Markdown document instead
  // of making an editor user find it in the saved-file list.
  if (window.SC_ARTICLE_FILE) {
    window.addEventListener('DOMContentLoaded', () => loadArticle(window.SC_ARTICLE_FILE));
  }

  async function deleteArticle(filename) {
    try {
      const res = await fetch('api/delete.php', {
        method: 'POST',
        headers: scCsrfHeaders({ 'Content-Type': 'application/json' }),
        body: JSON.stringify({ filename }),
      });
      const data = await res.json();
      if (!res.ok || data.error) throw new Error(data.error || 'Delete failed');
      if (filename === state.currentFile) {
        state.currentFile = null;
      }
      toast('Deleted ' + filename);
      refreshFileList();
    } catch (err) {
      toast(err.message || 'Delete failed', true);
    }
  }

  function startNewArticle() {
    if (state.dirty && !confirm('Discard unsaved changes and start a new article?')) return;
    state.blocks = [];
    state.currentFile = null;
    state.dirty = false;
    state.direction = 'ltr';
    unbindArticle();
    $filenameInput.value = '';
    render();
  }

  /* ---------------------------------------------------------
     Import — Markdown / HTML / DOCX / PDF, via api/import.php.
     Covers Notion (export as Markdown/HTML/PDF), Google Docs
     (Publish to web / .docx export), and plain Word documents.
     --------------------------------------------------------- */
  function triggerImportPicker() {
    $importFileInput.value = '';
    $importFileInput.click();
  }

  /* ---------------------------------------------------------
     ZIP package import: article.md (or any .md) + images/ folder.
     Images are uploaded through api/upload.php and the relative
     paths in the markdown are rewritten to the returned URLs.
     --------------------------------------------------------- */
  async function readZipPackage(file) {
    if (!window.JSZip) throw new Error('JSZip did not load. Reload the page and try again.');
    const zip = await JSZip.loadAsync(file);
    const names = Object.keys(zip.files).filter(
      (p) => !zip.files[p].dir && !/(^|\/)(__MACOSX\/|\.)/.test(p)
    );
    let mdPath = null;
    names.forEach((p) => {
      if (/(^|\/)article\.md$/i.test(p) && (!mdPath || p.length < mdPath.length)) mdPath = p;
    });
    if (!mdPath) mdPath = names.find((p) => /\.(md|markdown)$/i.test(p));
    if (!mdPath) throw new Error('No .md file inside the zip.');

    let md = (await zip.files[mdPath].async('string')).replace(/\r\n/g, '\n');
    const base = mdPath.replace(/[^/]*$/, '');
    const MIME = {
      png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg',
      gif: 'image/gif', webp: 'image/webp', svg: 'image/svg+xml',
    };

    // strip YAML front matter (markdownToBlocks does not) and keep the title
    let title = '';
    let meta = null;
    const fm = md.match(/^---\n([\s\S]*?)\n---\n?/);
    if (fm) {
      const fmVal = (re) => { const m = fm[1].match(re); return m ? m[1].trim().replace(/^["']|["']$/g, '') : ''; };
      title = fmVal(/^title:\s*(.+)$/m);
      meta = {
        title,
        summary: fmVal(/^(?:summary|excerpt|description):\s*(.+)$/m),
        topic: fmVal(/^(?:topic|tag|category):\s*(.+)$/m),
      };
      md = md.slice(fm[0].length);
    }

    const refs = [...new Set([...md.matchAll(/!\[[^\]]*\]\(([^\s)]+)/g)].map((m) => m[1]))]
      .filter((r) => !/^(https?:)?\/\//i.test(r) && !r.startsWith('data:'));

    const problems = [];
    for (let i = 0; i < refs.length; i++) {
      const ref = refs[i];
      let clean = ref;
      try { clean = decodeURIComponent(ref); } catch (e) { /* keep raw */ }
      clean = clean.replace(/^\.?\//, '');
      const entry = zip.files[base + clean] ? base + clean
        : names.find((p) => p.split('/').pop() === clean.split('/').pop());
      const ext = entry ? entry.split('.').pop().toLowerCase() : '';
      if (!entry || !MIME[ext]) { problems.push(ref); continue; }

      toast('Uploading image ' + (i + 1) + ' of ' + refs.length + '…');
      const raw = await zip.files[entry].async('uint8array');
      const fd = new FormData();
      fd.append('image', new File([raw], entry.split('/').pop(), { type: MIME[ext] }));
      const res = await fetch('api/upload.php', { method: 'POST', headers: scCsrfHeaders(), body: fd });
      const data = await res.json();
      if (!res.ok || data.error) throw new Error(ref + ': ' + (data.error || 'upload failed'));
      md = md.split('](' + ref).join('](' + data.url);
    }
    return { md, title, meta, problems };
  }

  async function handleImportFile(file) {
    toast('Importing ' + file.name + '…');
    try {
      let data;
      if (/\.zip$/i.test(file.name)) {
        const pkg = await readZipPackage(file);
        data = { kind: 'markdown', raw: pkg.md, title: pkg.title || file.name.replace(/\.zip$/i, ''), meta: pkg.meta };
        if (pkg.problems.length) toast('Missing images: ' + pkg.problems.join(', '), true);
      } else {
        const fd = new FormData();
        fd.append('file', file);
        const res = await fetch('api/import.php', { method: 'POST', headers: scCsrfHeaders(), body: fd });
        data = await res.json();
        if (!res.ok || data.error) throw new Error(data.error || 'Import failed');
      }

      let importedBlocks;
      if (data.kind === 'markdown') {
        importedBlocks = markdownToBlocks(data.raw); // also picks up any dir: frontmatter
      } else {
        importedBlocks = (data.blocks || []).map((b) => ({ ...b, id: newId() }));
      }

      if (!importedBlocks.length) {
        toast('Nothing importable was found in that file', true);
        return;
      }

      const replace = state.blocks.length === 0 || confirm(
        `Import "${data.title || file.name}" as ${importedBlocks.length} block(s)?\n\nOK = replace current article\nCancel = append to the end`
      );
      if (replace) {
        state.blocks = importedBlocks;
        state.currentFile = null;
        state.importMeta = data.meta || null;   // never keep the previous zip's title
      } else {
        state.blocks.push(...importedBlocks);
      }
      if (!$filenameInput.value.trim() && data.title) $filenameInput.value = data.title;

      markDirty();
      render();
      toast('Imported ' + file.name);
    } catch (err) {
      toast(err.message || 'Import failed', true);
    }
  }

  /* ---------------------------------------------------------
     Init
     --------------------------------------------------------- */
  function init() {
    setupPaletteDnD();
    setupCanvasDnD();

    $btnSave.addEventListener('click', saveArticle);
    if ($btnDetails) $btnDetails.addEventListener('click', openDetailsModal);
    $btnNew.addEventListener('click', startNewArticle);
    $btnRefresh.addEventListener('click', refreshFileList);
    if ($btnExportPdf) $btnExportPdf.addEventListener('click', exportArticlePdf);

    if ($btnImport) $btnImport.addEventListener('click', triggerImportPicker);
    if ($importFileInput) $importFileInput.addEventListener('change', () => {
      if ($importFileInput.files && $importFileInput.files[0]) handleImportFile($importFileInput.files[0]);
    });

    if ($btnDirection) $btnDirection.addEventListener('click', () => {
      syncWriter();
      state.direction = state.direction === 'rtl' ? 'ltr' : 'rtl';
      markDirty();
      render();
    });

    if ($btnPdfSettings) $btnPdfSettings.addEventListener('click', openPdfSettingsModal);

    // Single global drag handler for the image resize handles (see buildImageBlock).
    window.addEventListener('mousemove', (e) => {
      if (!imgResizeDrag) return;
      const d = imgResizeDrag;
      const deltaPct = ((e.clientX - d.startX) / d.containerWidth) * 100;
      let newWidth = Math.round(d.startWidth + deltaPct);
      newWidth = Math.max(15, Math.min(100, newWidth));
      d.block.width = newWidth;
      d.frame.style.width = newWidth + '%';
      markDirty();
    });
    window.addEventListener('mouseup', () => {
      if (imgResizeDrag) {
        imgResizeDrag = null;
        document.body.style.cursor = '';
        render();
      }
    });

    window.addEventListener('beforeunload', (e) => {
      if (state.dirty) { e.preventDefault(); e.returnValue = ''; }
    });

    document.querySelectorAll('[data-view]').forEach((b) => b.addEventListener('click', () => setView(b.dataset.view)));
    applyView();
    syncLangUi();
    render();
    refreshFileList();
  }

  document.addEventListener('DOMContentLoaded', init);
})();
