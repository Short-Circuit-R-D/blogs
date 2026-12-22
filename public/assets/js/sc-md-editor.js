/* SC Markdown Editor — shared by the community topic and article pages.
   Writes the SAME Markdown dialect the admin Article Creator (/art) writes and
   includes/article_markdown.php renders, so the live preview matches the site.
   Short Circuit Company · brand ref: https://shortcircuit.company/SCbrand */
(function () {
  'use strict';

  /* ---------- preview renderer (port of includes/article_markdown.php) ---------- */
  function esc(s) {
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }
  function unesc(s) {
    return String(s).replace(/&#039;/g, "'").replace(/&quot;/g, '"').replace(/&gt;/g, '>').replace(/&lt;/g, '<').replace(/&amp;/g, '&');
  }
  function makeRenderer(uploadsBase) {
    function imgSrc(raw) {
      var url = unesc(raw).trim();
      if (!url) return null;
      if (/^https?:\/\/\S+$/i.test(url)) return url;
      if (/^[a-z][a-z0-9+.-]*:/i.test(url) || url.indexOf('//') === 0) return null;
      var p;
      try { p = decodeURIComponent(url); } catch (e) { p = url; }
      p = p.replace(/\\/g, '/').replace(/^\/+/, '');
      var m = p.match(/^uploads\/articles\/([^/]+)$/) || p.match(/^articles\/([^/]+)$/) || p.match(/^uploads\/([^/]+)$/);
      if (!m) return null;
      var f = m[1];
      if (f.indexOf('..') !== -1 || !/^[\p{L}\p{N}._ ()~+-]+$/u.test(f) || !/\.(jpe?g|png|gif|webp|svg|avif)$/i.test(f)) return null;
      return uploadsBase + 'articles/' + encodeURIComponent(f);
    }
    function inline(text) {
      var t = esc(text), codes = [], math = [];
      t = t.replace(/`([^`\n]+)`/g, function (m, c) { codes.push(c); return '\u0000' + (codes.length - 1) + '\u0000'; });
      t = t.replace(/(^|[^\\$])\$(?![\s$])([^$\n]*?[^\s\\$])\$(?!\d)/g, function (m, pre, tex) { math.push(tex); return pre + '\u0001' + (math.length - 1) + '\u0001'; });
      t = t.replace(/!\[([^\]]*)\]\(([^\s)]+)\)/g, function (m, alt, url) {
        var s = imgSrc(url);
        return s === null ? m : '<img src="' + esc(s) + '" alt="' + alt + '">';
      });
      t = t.replace(/(^|[^!])\[([^\]]*)\]\((https?:\/\/[^\s)]+)\)/g, function (m, pre, label, url) {
        return pre + '<a href="' + esc(unesc(url)) + '" target="_blank" rel="nofollow ugc noopener noreferrer">' + label + '</a>';
      });
      t = t.replace(/\*\*(.+?)\*\*/gs, '<strong>$1</strong>');
      t = t.replace(/(^|[^*])\*(?!\*)(.+?)\*(?!\*)/gs, '$1<em>$2</em>');
      t = t.replace(/\u0000(\d+)\u0000/g, function (m, i) { return '<code>' + codes[+i] + '</code>'; });
      t = t.replace(/\u0001(\d+)\u0001/g, function (m, i) { return '<span class="sc-math" dir="ltr">' + math[+i] + '</span>'; });
      return t.replace(/\n/g, '<br>');
    }
    function attrs(raw) {
      var cls = 'img-align-center', style = '', m;
      raw = raw || '';
      if ((m = raw.match(/(?:^|\s)align=(left|center|right)(?=\s|$)/i))) cls = 'img-align-' + m[1].toLowerCase();
      if ((m = raw.match(/(?:^|\s)width=(\d{1,3})(?=\s|$)/))) {
        var w = Math.max(10, Math.min(100, +m[1]));
        if (w < 100) style = 'width:' + w + '%';
      }
      return [cls, style];
    }
    return function render(md) {
      md = md.replace(/\r\n/g, '\n');
      var rtl = /^<!--\s*dir:\s*rtl\s*-->/i.test(md);
      md = md.replace(/^<!--\s*dir:\s*(?:rtl|ltr)\s*-->\s*/i, '');
      var L = md.split('\n'), out = [], i = 0, n = L.length, m;
      while (i < n) {
        var line = L[i];
        if (line.trim() === '') { i++; continue; }
        if ((m = line.match(/^:::style((?: (?:size|font|color|align)=[a-z]+)+)\s*$/))) {
          var inner = []; i++;
          while (i < n && !/^:::\s*$/.test(L[i])) inner.push(L[i++]);
          if (i < n) i++;
          var cls = m[1].trim().split(/\s+/).map(function (a) { return 'sc-' + a.replace('=', '-'); }).join(' ');
          out.push('<div class="sc-st ' + cls + '">' + makeRenderer(uploadsBase)(inner.join('\n')) + '</div>'); continue;
        }
        if ((m = line.match(/^\s*\$\$(.*)$/))) {
          var tex = [m[1]]; i++;
          while (!/\$\$\s*$/.test(tex[tex.length - 1]) && i < n) tex.push(L[i++]);
          out.push('<div class="sc-math sc-math-block" dir="ltr">' + esc(tex.join('\n').replace(/\$\$\s*$/, '').trim()) + '</div>'); continue;
        }
        if (/^#{1,4}\s*$/.test(line)) { i++; continue; }
        if ((m = line.match(/^(#{1,4})\s+(.+)$/))) { var lv = Math.max(2, m[1].length); out.push('<h' + lv + '>' + inline(m[2]) + '</h' + lv + '>'); i++; continue; }
        if (/^(-{3,}|\*{3,}|_{3,})\s*$/.test(line)) { out.push('<hr>'); i++; continue; }
        if ((m = line.match(/^```(\S*)\s*$/))) {
          var code = []; i++;
          while (i < n && !/^```\s*$/.test(L[i])) code.push(L[i++]);
          if (i < n) i++;
          out.push('<pre><code class="language-' + esc(m[1]) + '">' + esc(code.join('\n')) + '</code></pre>'); continue;
        }
        if (/^>\s?/.test(line)) {
          var q = [];
          while (i < n && /^>\s?/.test(L[i])) q.push(L[i++].replace(/^>\s?/, ''));
          out.push('<blockquote>' + inline(q.join('\n')) + '</blockquote>'); continue;
        }
        if ((m = line.match(/^!\[([^\]]*)\]\(([^\s)]+)(?:\s+"([^"]*)")?\)(?:\{([^}]*)\})?\s*$/)) && imgSrc(esc(m[2])) !== null) {
          var a = attrs(m[4]);
          out.push('<figure class="' + a[0] + '"' + (a[1] ? ' style="' + a[1] + '"' : '') + '><img src="' + esc(imgSrc(esc(m[2]))) + '" alt="' + esc(m[1]) + '">' + (m[3] ? '<figcaption>' + esc(m[3]) + '</figcaption>' : '') + '</figure>');
          i++; continue;
        }
        if (line.indexOf('|') !== -1 && i + 1 < n && /^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?\s*$/.test(L[i + 1])) {
          var cells = function (r) { return r.replace(/^[ \t|]+|[ \t|]+$/g, '').split('|').map(function (c) { return c.trim(); }); };
          var heads = cells(line), rows = []; i += 2;
          while (i < n && L[i].trim() !== '' && L[i].indexOf('|') !== -1) rows.push(cells(L[i++]));
          var cell = function (c, tag) { return '<' + tag + '>' + inline(c.replace(/\\\|/g, '|')) + '</' + tag + '>'; };
          out.push('<div class="article-markdown-table"><table><thead><tr>' + heads.map(function (c) { return cell(c, 'th'); }).join('') + '</tr></thead><tbody>' +
            rows.map(function (r) { return '<tr>' + r.map(function (c) { return cell(c, 'td'); }).join('') + '</tr>'; }).join('') + '</tbody></table></div>');
          continue;
        }
        if (/^\[References\]\s*$/i.test(line)) {
          var refs = []; i++;
          while (i < n && (m = L[i].match(/^\s*[-*+]\s+(.+)$/))) {
            var tt = m[1].trim(), lm;
            if ((lm = tt.match(/^\[([^\]]*)\]\(\s*(https?:\/\/[^\s)]+)\s*\)$/))) refs.push('<li><a href="' + esc(lm[2]) + '" target="_blank" rel="nofollow ugc noopener noreferrer">' + esc(lm[1] || lm[2]) + '</a></li>');
            else if ((lm = tt.match(/^\[([^\]]*)\]\(\s*\)$/))) refs.push('<li>' + esc(lm[1]) + '</li>');
            else refs.push('<li>' + inline(tt) + '</li>');
            i++;
          }
          if (refs.length) out.push('<section class="article-references"><h2>' + (rtl ? 'المراجع' : 'References') + '</h2><ol>' + refs.join('') + '</ol></section>');
          continue;
        }
        if ((m = line.match(/^\s*([-*+]|\d+\.)\s+(.+)$/))) {
          var ordered = /\.$/.test(m[1]), items = [], pat = ordered ? /^\s*\d+\.\s+(.+)$/ : /^\s*[-*+]\s+(.+)$/, it;
          while (i < n && (it = L[i].match(pat))) { items.push('<li>' + inline(it[1]) + '</li>'); i++; }
          out.push((ordered ? '<ol>' : '<ul>') + items.join('') + (ordered ? '</ol>' : '</ul>')); continue;
        }
        var para = [];
        while (i < n && L[i].trim() !== '' && !/^:::|^\s*\$\$|^(#{1,4})\s+|^```|^>\s?|^(-{3,}|\*{3,}|_{3,})\s*$|^\[References\]\s*$|^\s*([-*+]|1\.)\s+\S/i.test(L[i])) para.push(L[i++]);
        if (!para.length) para.push(L[i++]);
        out.push('<p>' + inline(para.join('\n')) + '</p>');
      }
      return '<div class="article-markdown' + (rtl ? ' article-markdown-rtl' : '') + '"' + (rtl ? ' dir="rtl"' : '') + '>' + out.join('\n') + '</div>';
    };
  }

  /* ---------- controlled text styles ---------- */
  var STYLES = [
    ['size', 'Size', [['sm', 'Small'], ['lg', 'Large'], ['xl', 'Extra large']]],
    ['font', 'Font', [['poppins', 'Poppins'], ['anton', 'Anton'], ['arabic', 'IBM Plex Arabic']]],
    ['color', 'Color', [['red', 'SC Red'], ['darkred', 'Dark red'], ['grey', 'Grey']]],
    ['align', 'Align', [['left', 'Left'], ['center', 'Center'], ['right', 'Right'], ['justify', 'Justify']]]
  ];
  function styleSelect(def, value, onPick) {
    var s = document.createElement('select'); s.className = 'sc-style-select'; s.title = def[1];
    s.add(new Option(def[1], ''));
    def[2].forEach(function (o) { s.add(new Option(o[1], o[0])); });
    s.value = value || '';
    s.addEventListener('change', function () { onPick(def[0], s.value); });
    return s;
  }
  function styleOpen(st) {
    var a = STYLES.filter(function (d) { return st[d[0]]; }).map(function (d) { return d[0] + '=' + st[d[0]]; });
    return a.length ? ':::style ' + a.join(' ') : '';
  }

  /* ---------- UI helpers ---------- */
  function h(tag, cls, html) { var el = document.createElement(tag); if (cls) el.className = cls; if (html != null) el.innerHTML = html; return el; }
  var ICON = {
    bold: '<b>B</b>', italic: '<i>I</i>', code: '&lt;/&gt;', link: '<svg viewBox="0 0 24 24"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></svg>',
    image: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M4 18l5-5 4 4 3-3 4 4"/></svg>',
    table: '<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 10h18M3 15h18M10 4v16"/></svg>',
    ul: '<svg viewBox="0 0 24 24"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1" fill="currentColor"/><circle cx="4.5" cy="12" r="1" fill="currentColor"/><circle cx="4.5" cy="18" r="1" fill="currentColor"/></svg>',
    ol: '<svg viewBox="0 0 24 24"><path d="M10 6h10M10 12h10M10 18h10"/><text x="2" y="8" font-size="7" fill="currentColor" stroke="none">1</text><text x="2" y="14" font-size="7" fill="currentColor" stroke="none">2</text><text x="2" y="20" font-size="7" fill="currentColor" stroke="none">3</text></svg>',
    quote: '<svg viewBox="0 0 24 24"><path d="M5 17v-4c0-3 1.5-5 4-6M14 17v-4c0-3 1.5-5 4-6"/></svg>',
    codeblock: '<svg viewBox="0 0 24 24"><path d="M8 8l-4 4 4 4M16 8l4 4-4 4M13.5 6l-3 12"/></svg>',
    hr: '<svg viewBox="0 0 24 24"><path d="M3 12h18"/></svg>',
    refs: '<svg viewBox="0 0 24 24"><path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM8 8h7M8 12h7"/></svg>',
    rtl: '<b>RTL</b>'
  };

  function init(root) {
    var ta = root.querySelector('textarea');
    if (!ta || root.dataset.ready) return;
    root.dataset.ready = '1';
    var uploadUrl = root.dataset.uploadUrl || '', csrf = root.dataset.csrf || '';
    var render = makeRenderer(root.dataset.uploadsBase || '/uploads/');
    var draftKey = 'scmd:' + (root.dataset.draftKey || location.pathname);
    var maxLen = parseInt(root.dataset.maxlen || '0', 10);

    ta.classList.add('scmd-source');
    var bar = h('div', 'scmd-bar'), tools = h('div', 'scmd-tools'), modes = h('div', 'scmd-modes');
    var panes = h('div', 'scmd-panes'), prev = h('div', 'scmd-preview');
    var foot = h('div', 'scmd-foot'), count = h('span', 'scmd-count'), hint = h('span', 'scmd-hint', 'Drop or paste images straight into the editor');
    var banner = h('div', 'scmd-banner'); banner.hidden = true;
    ta.parentNode.insertBefore(bar, ta); bar.appendChild(tools); bar.appendChild(modes);
    ta.parentNode.insertBefore(banner, ta);
    ta.parentNode.insertBefore(panes, ta); panes.appendChild(ta); panes.appendChild(prev);
    foot.appendChild(count); foot.appendChild(hint); root.appendChild(foot);

    /* ----- text helpers ----- */
    function sel() { return { s: ta.selectionStart, e: ta.selectionEnd, v: ta.value }; }
    function put(text, s, e, selStart, selEnd) {
      ta.focus(); ta.setSelectionRange(s, e);
      if (!document.execCommand || !document.execCommand('insertText', false, text)) { ta.setRangeText(text, s, e, 'end'); }
      ta.setSelectionRange(selStart != null ? selStart : s + text.length, selEnd != null ? selEnd : (selStart != null ? selStart : s + text.length));
      update();
    }
    function wrap(pre, post, ph) {
      var x = sel(), chosen = x.v.slice(x.s, x.e) || ph;
      put(pre + chosen + post, x.s, x.e, x.s + pre.length, x.s + pre.length + chosen.length);
    }
    function lineStart(v, p) { return v.lastIndexOf('\n', p - 1) + 1; }
    function prefixLines(fn) {
      var x = sel(), a = lineStart(x.v, x.s), b = x.v.indexOf('\n', x.e); if (b === -1) b = x.v.length;
      var block = x.v.slice(a, b).split('\n').map(fn).join('\n');
      put(block, a, b, a, a + block.length);
    }
    function block(md, selectInner) {
      var x = sel(), before = x.v.slice(0, x.s), after = x.v.slice(x.e);
      var lead = before === '' ? '' : (/\n\n$/.test(before) ? '' : (/\n$/.test(before) ? '\n' : '\n\n'));
      var trail = after === '' ? '\n' : (/^\n\n/.test(after) ? '' : (/^\n/.test(after) ? '\n' : '\n\n'));
      var start = x.s + lead.length;
      put(lead + md + trail, x.s, x.e, selectInner ? start + selectInner[0] : null, selectInner ? start + selectInner[1] : null);
    }
    function heading(level) {
      var pre = '#'.repeat(level) + ' ';
      prefixLines(function (l) { return pre + l.replace(/^#{1,4}\s+/, ''); });
    }

    /* ----- dialogs ----- */
    function dialog(title, bodyEl, okLabel, onOk) {
      var d = h('dialog', 'scmd-dialog');
      var head = h('div', 'scmd-dlg-head'); head.appendChild(h('strong', '', title));
      var x = h('button', 'scmd-dlg-x', '×'); x.type = 'button'; head.appendChild(x);
      var actions = h('div', 'scmd-dlg-actions');
      var cancel = h('button', 'scmd-btn', 'Cancel'); cancel.type = 'button';
      var ok = h('button', 'scmd-btn scmd-btn-primary', okLabel); ok.type = 'button';
      actions.appendChild(cancel); actions.appendChild(ok);
      d.appendChild(head); d.appendChild(bodyEl); d.appendChild(actions);
      document.body.appendChild(d);
      function close() { if (d.open) d.close(); d.remove(); ta.focus(); }
      x.onclick = cancel.onclick = close;
      d.addEventListener('cancel', function (ev) { ev.preventDefault(); close(); });
      ok.onclick = function () { if (onOk() !== false) close(); };
      d.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' && ev.target.tagName === 'INPUT' && ev.target.type !== 'file') { ev.preventDefault(); ok.click(); } });
      if (d.showModal) d.showModal(); else d.setAttribute('open', '');
      var first = d.querySelector('input:not([type=file]):not([type=range])'); if (first) first.focus();
      return d;
    }
    function field(label, input) { var l = h('label', 'scmd-field'); l.appendChild(h('span', '', label)); l.appendChild(input); return l; }
    function input(type, ph, val) { var i = h('input'); i.type = type || 'text'; if (ph) i.placeholder = ph; if (val) i.value = val; return i; }

    function linkDialog() {
      var x = sel(), wrapEl = h('div', 'scmd-dlg-body');
      var text = input('text', 'Link text', x.v.slice(x.s, x.e)), url = input('url', 'https://');
      wrapEl.appendChild(field('Text', text)); wrapEl.appendChild(field('Web address (https://…)', url));
      var err = h('p', 'scmd-err'); wrapEl.appendChild(err);
      dialog('Insert link', wrapEl, 'Insert link', function () {
        var u = url.value.trim();
        if (!/^https?:\/\/[^\s)]+$/i.test(u)) { err.textContent = 'Enter a full address starting with http:// or https://'; return false; }
        var t = (text.value.trim() || u).replace(/[\[\]]/g, '');
        put('[' + t + '](' + u + ')', x.s, x.e);
      });
    }

    function upload(file) {
      return new Promise(function (resolve, reject) {
        if (!uploadUrl) return reject(new Error('Uploads are not available here.'));
        if (!/^image\/(jpeg|png|gif|webp)$/.test(file.type)) return reject(new Error('Use a JPG, PNG, GIF or WebP image.'));
        if (file.size > 5 * 1024 * 1024) return reject(new Error('Image is too large (max 5 MB).'));
        var fd = new FormData(); fd.append('image', file);
        fetch(uploadUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf }, credentials: 'same-origin' })
          .then(function (r) { return r.json().catch(function () { return { error: 'Upload failed.' }; }); })
          .then(function (j) { j && j.ok ? resolve(j) : reject(new Error((j && j.error) || 'Upload failed.')); })
          .catch(function () { reject(new Error('Network error while uploading.')); });
      });
    }
    function imageMd(url, alt, cap, width, align) {
      var at = []; if (width && width !== 100) at.push('width=' + width); if (align && align !== 'center') at.push('align=' + align);
      return '![' + (alt || '').replace(/[\[\]]/g, '') + '](' + url + (cap ? ' "' + cap.replace(/"/g, "'") + '"' : '') + ')' + (at.length ? '{' + at.join(' ') + '}' : '');
    }

    function imageDialog(preFile) {
      var x = sel(), body = h('div', 'scmd-dlg-body'), stored = '', previewUrl = '';
      var drop = h('div', 'scmd-drop', '<strong>Drop an image here</strong><span>or click to browse · JPG, PNG, GIF, WebP · max 5 MB</span>');
      var file = h('input'); file.type = 'file'; file.accept = 'image/jpeg,image/png,image/gif,image/webp'; file.hidden = true;
      var thumb = h('img', 'scmd-thumb'); thumb.hidden = true;
      var status = h('p', 'scmd-err');
      var urlIn = input('url', 'or paste an image address (https://…)');
      var alt = input('text', 'Describe the image (for screen readers)'), cap = input('text', 'Optional caption');
      var width = h('input'); width.type = 'range'; width.min = 20; width.max = 100; width.step = 5; width.value = 100;
      var wv = h('output', '', '100%'); width.oninput = function () { wv.textContent = width.value + '%'; };
      var wRow = h('div', 'scmd-range'); wRow.appendChild(width); wRow.appendChild(wv);
      var align = 'center', aRow = h('div', 'scmd-seg');
      ['left', 'center', 'right'].forEach(function (a) {
        var b = h('button', a === 'center' ? 'on' : '', a[0].toUpperCase() + a.slice(1)); b.type = 'button';
        b.onclick = function () { align = a; Array.prototype.forEach.call(aRow.children, function (c) { c.classList.toggle('on', c === b); }); };
        aRow.appendChild(b);
      });
      function doUpload(f) {
        status.textContent = 'Uploading…'; status.className = 'scmd-err scmd-ok';
        upload(f).then(function (j) {
          stored = j.url; previewUrl = j.src || ''; thumb.src = previewUrl; thumb.hidden = false; urlIn.value = '';
          if (!alt.value) alt.value = f.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ');
          status.textContent = 'Uploaded ✓';
        }).catch(function (e) { status.className = 'scmd-err'; status.textContent = e.message; });
      }
      drop.onclick = function () { file.click(); };
      file.onchange = function () { if (file.files[0]) doUpload(file.files[0]); };
      ['dragover', 'dragenter'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
      ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.remove('over'); }); });
      drop.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer.files[0]) doUpload(e.dataTransfer.files[0]); });
      body.appendChild(drop); body.appendChild(file); body.appendChild(thumb); body.appendChild(status); body.appendChild(field('Image address', urlIn));
      body.appendChild(field('Alt text', alt)); body.appendChild(field('Caption', cap));
      body.appendChild(field('Width', wRow)); body.appendChild(field('Alignment', aRow));
      dialog('Insert image', body, 'Insert image', function () {
        var u = stored || urlIn.value.trim();
        if (!u || (!stored && !/^https?:\/\/[^\s)]+$/i.test(u))) { status.className = 'scmd-err'; status.textContent = 'Upload an image or paste an https:// address.'; return false; }
        block(imageMd(u, alt.value.trim(), cap.value.trim(), +width.value, align));
      });
      if (preFile) doUpload(preFile);
    }

    function tableDialog() {
      var body = h('div', 'scmd-dlg-body'), cols = input('number', '', '3'), rows = input('number', '', '2');
      cols.min = rows.min = 1; cols.max = 8; rows.max = 20;
      var g = h('div', 'scmd-grid2'); g.appendChild(field('Columns', cols)); g.appendChild(field('Rows', rows)); body.appendChild(g);
      dialog('Insert table', body, 'Insert table', function () {
        var c = Math.max(1, Math.min(8, +cols.value || 3)), r = Math.max(1, Math.min(20, +rows.value || 2)), i, j, heads = [], sep = [], lines = [];
        for (i = 1; i <= c; i++) { heads.push('Column ' + i); sep.push('---'); }
        lines.push('| ' + heads.join(' | ') + ' |', '| ' + sep.join(' | ') + ' |');
        for (j = 0; j < r; j++) lines.push('| ' + heads.map(function () { return '   '; }).join(' | ') + ' |');
        block(lines.join('\n'));
      });
    }

    /* ----- toolbar ----- */
    function btn(icon, title, fn, cls) {
      var b = h('button', 'scmd-t' + (cls ? ' ' + cls : ''), icon); b.type = 'button'; b.title = title; b.setAttribute('aria-label', title);
      b.addEventListener('mousedown', function (e) { e.preventDefault(); }); b.addEventListener('click', fn); return b;
    }
    function sep() { tools.appendChild(h('span', 'scmd-sep')); }
    var hsel = h('select', 'scmd-heading');
    hsel.innerHTML = '<option value="">Heading…</option><option value="2">Heading 1</option><option value="3">Heading 2</option><option value="4">Heading 3</option><option value="p">Normal text</option>';
    hsel.title = 'Heading level';
    hsel.onchange = function () {
      if (hsel.value === 'p') prefixLines(function (l) { return l.replace(/^#{1,4}\s+/, ''); });
      else if (hsel.value) heading(+hsel.value);
      hsel.value = '';
    };
    tools.appendChild(hsel); sep();
    tools.appendChild(btn(ICON.bold, 'Bold (Ctrl+B)', function () { wrap('**', '**', 'bold text'); }));
    tools.appendChild(btn(ICON.italic, 'Italic (Ctrl+I)', function () { wrap('*', '*', 'italic text'); }));
    tools.appendChild(btn(ICON.code, 'Inline code', function () { wrap('`', '`', 'code'); })); sep();
    tools.appendChild(btn(ICON.link, 'Link (Ctrl+K)', linkDialog));
    tools.appendChild(btn(ICON.image, 'Image', function () { imageDialog(); })); sep();
    tools.appendChild(btn(ICON.ul, 'Bulleted list', function () { prefixLines(function (l) { return '- ' + l.replace(/^\s*([-*+]|\d+\.)\s+/, ''); }); }));
    tools.appendChild(btn(ICON.ol, 'Numbered list', function () { var n = 0; prefixLines(function (l) { return (++n) + '. ' + l.replace(/^\s*([-*+]|\d+\.)\s+/, ''); }); }));
    tools.appendChild(btn(ICON.quote, 'Quote', function () { prefixLines(function (l) { return '> ' + l.replace(/^>\s?/, ''); }); })); sep();
    tools.appendChild(btn(ICON.codeblock, 'Code block', function () { var x = sel(), c = x.v.slice(x.s, x.e) || 'code here'; block('```\n' + c + '\n```', [4, 4 + c.length]); }));
    tools.appendChild(btn(ICON.table, 'Table', tableDialog));
    tools.appendChild(btn(ICON.hr, 'Divider', function () { block('---'); }));
    tools.appendChild(btn(ICON.refs, 'References list', function () { block('[References]\n- [Source title](https://example.com)', [14, 26]); }));

    var rtlBtn = btn(ICON.rtl, 'Right-to-left text (Arabic)', function () {
      var has = /^<!--\s*dir:\s*rtl\s*-->/i.test(ta.value);
      ta.value = has ? ta.value.replace(/^<!--\s*dir:\s*rtl\s*-->\s*/i, '') : '<!-- dir: rtl -->\n' + ta.value;
      update();
    }, 'scmd-rtl');
    tools.appendChild(rtlBtn);

    var mode = window.innerWidth >= 960 ? 'split' : 'write';
    ['write', 'split', 'preview'].forEach(function (m) {
      var b = h('button', 'scmd-mode', m[0].toUpperCase() + m.slice(1)); b.type = 'button'; b.dataset.mode = m;
      b.onclick = function () { setMode(m); }; modes.appendChild(b);
    });
    function setMode(m) {
      mode = m; root.dataset.mode = m;
      Array.prototype.forEach.call(modes.children, function (b) { b.classList.toggle('on', b.dataset.mode === m); });
      if (m !== 'write') renderPreview();
    }

    /* ----- paste / drop / keys ----- */
    function insertUploaded(f) {
      hint.textContent = 'Uploading image…';
      upload(f).then(function (j) { var x = sel(); put(imageMd(j.url, f.name.replace(/\.[^.]+$/, '').replace(/[-_]+/g, ' ')), x.s, x.e); hint.textContent = 'Image added'; })
        .catch(function (e) { hint.textContent = e.message; });
    }
    ta.addEventListener('paste', function (e) {
      var items = (e.clipboardData && e.clipboardData.files) || [];
      if (items.length && /^image\//.test(items[0].type)) { e.preventDefault(); insertUploaded(items[0]); return; }
      var txt = e.clipboardData && e.clipboardData.getData('text');
      var x = sel();
      if (txt && /^https?:\/\/\S+$/.test(txt.trim()) && x.e > x.s) { e.preventDefault(); put('[' + x.v.slice(x.s, x.e).replace(/[\[\]]/g, '') + '](' + txt.trim() + ')', x.s, x.e); }
    });
    ['dragover', 'dragenter'].forEach(function (ev) { ta.addEventListener(ev, function (e) { if (e.dataTransfer && Array.prototype.some.call(e.dataTransfer.types || [], function (t) { return t === 'Files'; })) { e.preventDefault(); panes.classList.add('drop'); } }); });
    ['dragleave', 'drop'].forEach(function (ev) { ta.addEventListener(ev, function () { panes.classList.remove('drop'); }); });
    ta.addEventListener('drop', function (e) { var f = e.dataTransfer && e.dataTransfer.files[0]; if (f && /^image\//.test(f.type)) { e.preventDefault(); insertUploaded(f); } });
    ta.addEventListener('keydown', function (e) {
      var k = e.key.toLowerCase();
      if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey) {
        if (k === 'b') { e.preventDefault(); wrap('**', '**', 'bold text'); }
        else if (k === 'i') { e.preventDefault(); wrap('*', '*', 'italic text'); }
        else if (k === 'k') { e.preventDefault(); linkDialog(); }
      } else if (e.key === 'Enter' && !e.shiftKey && !e.ctrlKey && !e.metaKey && ta.selectionStart === ta.selectionEnd) {
        var x = sel(), ls = lineStart(x.v, x.s), cur = x.v.slice(ls, x.s), m = cur.match(/^(\s*)([-*+]|(\d+)\.)\s+(.*)$/);
        if (!m) return;
        e.preventDefault();
        if (m[4] === '') { put('', ls, x.s); return; }
        var next = m[3] ? (parseInt(m[3], 10) + 1) + '.' : m[2];
        put('\n' + m[1] + next + ' ', x.s, x.e);
      }
    });

    /* Style the paragraph(s) around the cursor. */
    function applyStyle(key, value) {
      var v = ta.value, a = ta.selectionStart, b = ta.selectionEnd;
      var s = v.lastIndexOf('\n\n', a - 1); s = s < 0 ? 0 : s + 2;
      var e = v.indexOf('\n\n', b); e = e < 0 ? v.length : e;
      var lines = v.slice(s, e).replace(/\n+$/, '').split('\n'), st = {};
      if (/^:::style /.test(lines[0])) {
        lines.shift().slice(9).split(' ').forEach(function (p) { var kv = p.split('='); st[kv[0]] = kv[1]; });
        if (lines[lines.length - 1] === ':::') lines.pop();
      }
      st[key] = value;
      var open = styleOpen(st), body = lines.join('\n');
      put(open ? open + '\n' + body + '\n:::' : body, s, e);
    }
    STYLES.forEach(function (def) {
      tools.appendChild(styleSelect(def, '', function (k, val) { applyStyle(k, val); }));
    });

    /* ----- preview, counter, draft ----- */
    var timer = null;
    function renderPreview() {
      var v = ta.value;
      prev.innerHTML = v.trim() ? render(v) : '<p class="scmd-empty">Your formatted article appears here as you type.</p>';
    }
    function update() {
      rtlBtn.classList.toggle('on', /^<!--\s*dir:\s*rtl\s*-->/i.test(ta.value));
      var words = (ta.value.match(/\S+/g) || []).length;
      count.textContent = words + ' words · ' + ta.value.length.toLocaleString() + (maxLen ? ' / ' + maxLen.toLocaleString() : '') + ' characters';
      count.classList.toggle('over', !!maxLen && ta.value.length > maxLen);
      clearTimeout(timer);
      timer = setTimeout(function () { if (mode !== 'write') renderPreview(); try { localStorage.setItem(draftKey, ta.value); } catch (e) {} }, 180);
    }
    ta.addEventListener('input', update);
    var form = ta.form;
    if (form) form.addEventListener('submit', function () { try { localStorage.removeItem(draftKey); } catch (e) {} window.onbeforeunload = null; });
    ta.addEventListener('input', function () { window.onbeforeunload = function () { return ''; }; }, { once: true });

    try {
      var saved = localStorage.getItem(draftKey);
      if (saved && saved.trim() && !ta.value.trim()) {
        banner.hidden = false; banner.innerHTML = 'You have an unsaved draft on this device. ';
        var r = h('button', 'scmd-link', 'Restore it'); r.type = 'button';
        r.onclick = function () { ta.value = saved; banner.hidden = true; update(); renderPreview(); };
        var d = h('button', 'scmd-link', 'Discard'); d.type = 'button';
        d.onclick = function () { localStorage.removeItem(draftKey); banner.hidden = true; };
        banner.appendChild(r); banner.appendChild(d);
      }
    } catch (e) {}

    /* ----- syntax help ----- */
    var help = h('details', 'scmd-help');
    help.innerHTML = '<summary>Formatting guide</summary><div class="scmd-help-grid">' +
      '<div><code># Heading</code><span>Section heading (## and ### for smaller)</span></div>' +
      '<div><code>**bold**  *italic*  `code`</code><span>Inline styles</span></div>' +
      '<div><code>[text](https://…)</code><span>Link</span></div>' +
      '<div><code>![alt](image "caption"){width=60 align=left}</code><span>Image with caption, width %, alignment</span></div>' +
      '<div><code>- item   1. item</code><span>Bulleted / numbered list</span></div>' +
      '<div><code>&gt; quote</code><span>Quote</span></div>' +
      '<div><code>| A | B |<br>| --- | --- |</code><span>Table</span></div>' +
      '<div><code>[References]<br>- [Title](https://…)</code><span>Numbered source list</span></div></div>';
    root.appendChild(help);

    setMode(mode); update();
  }

  function boot() { Array.prototype.forEach.call(document.querySelectorAll('[data-scmd]'), init); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
  window.SCMD = { styles: STYLES, styleSelect: styleSelect, styleOpen: styleOpen, init: init, makeRenderer: makeRenderer };
})();
