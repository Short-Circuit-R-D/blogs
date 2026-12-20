/* SC article import — fills the "Write an Article" form from a package made by pdf2md.py
 * (article.md + images/ inside a .zip, or a bare .md). Images are uploaded through the
 * normal upload_image.php endpoint, so they get the same checks, WebP conversion and limits
 * as images added from the editor toolbar. Nothing is published until you press the form button. */
(function () {
  'use strict';

  /* ---------- pure helpers (also used by the tests) ---------- */
  function parseFrontMatter(text) {
    text = String(text).replace(/^\uFEFF/, '').replace(/\r\n/g, '\n');
    var fm = {}, body = text;
    var m = text.match(/^---[ \t]*\n([\s\S]*?)\n---[ \t]*(?:\n|$)/);
    if (m) {
      m[1].split('\n').forEach(function (line) {
        var k = line.match(/^([A-Za-z_][\w-]*)\s*:\s*(.*)$/);
        if (k) fm[k[1].toLowerCase()] = k[2].trim();
      });
      body = text.slice(m[0].length);
    }
    return { meta: fm, body: body.replace(/^\n+/, '') };
  }

  function imagePaths(md) {
    var seen = [], re = /!\[[^\]]*\]\(([^\s)]+)/g, m;
    while ((m = re.exec(md))) {
      if (!/^(https?:)?\/\//i.test(m[1]) && seen.indexOf(m[1]) < 0) seen.push(m[1]);
    }
    return seen;
  }

  function replaceImagePath(md, from, to) {
    return md.split('](' + from).join('](' + to);
  }

  function norm(s) { return String(s || '').toLowerCase().replace(/[^a-z0-9\u0600-\u06ff]+/g, ' ').trim(); }

  window.SCImport = { parseFrontMatter: parseFrontMatter, imagePaths: imagePaths, replaceImagePath: replaceImagePath };
  if (typeof document === 'undefined') return;

  /* ---------- UI ---------- */
  var MIME = { png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', gif: 'image/gif', webp: 'image/webp' };

  function init(root) {
    var form = root.closest('form');
    var ed = document.querySelector('[data-scmd]');
    if (!form || !ed) return;
    var file = root.querySelector('input[type=file]');
    var pick = root.querySelector('[data-pick]');
    var status = root.querySelector('[data-status]');
    var uploadUrl = ed.dataset.uploadUrl, csrf = ed.dataset.csrf;
    var $ = function (sel) { return form.querySelector(sel); };

    function say(msg, kind) { status.textContent = msg; status.className = 'scimp-status' + (kind ? ' ' + kind : ''); }

    function upload(blob, name) {
      var fd = new FormData();
      fd.append('image', new File([blob], name, { type: blob.type }));
      return fetch(uploadUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-Token': csrf }, credentials: 'same-origin' })
        .then(function (r) { return r.json().catch(function () { return { error: 'Upload failed.' }; }); })
        .then(function (j) { if (j && j.ok) return j.url; throw new Error((j && j.error) || 'Upload failed.'); });
    }

    async function run(f) {
      if (!f) return;
      var lower = f.name.toLowerCase(), md = '', images = {};
      try {
        say('Reading ' + f.name + '…');
        if (/\.zip$/.test(lower)) {
          if (!window.JSZip) throw new Error('JSZip did not load. Reload the page and try again.');
          var zip = await JSZip.loadAsync(f);
          var mdEntry = null;
          Object.keys(zip.files).forEach(function (p) {
            if (zip.files[p].dir) return;
            if (/(^|\/)article\.md$/i.test(p) && (!mdEntry || p.length < mdEntry.length)) mdEntry = p;
          });
          if (!mdEntry) Object.keys(zip.files).forEach(function (p) { if (!mdEntry && /\.md$/i.test(p) && !zip.files[p].dir) mdEntry = p; });
          if (!mdEntry) throw new Error('No article.md inside the zip.');
          md = await zip.files[mdEntry].async('string');
          var base = mdEntry.replace(/[^/]*$/, '');
          var names = Object.keys(zip.files);
          for (var i = 0; i < names.length; i++) {
            var p = names[i], ext = (p.split('.').pop() || '').toLowerCase();
            if (zip.files[p].dir || !MIME[ext]) continue;
            var raw = await zip.files[p].async('uint8array');
            var rel = base && p.indexOf(base) === 0 ? p.slice(base.length) : p;
            images[rel] = new Blob([raw], { type: MIME[ext] });
          }
        } else if (/\.(md|markdown|txt)$/.test(lower)) {
          md = await f.text();
        } else {
          throw new Error('Choose the .zip made by pdf2md (or a .md file).');
        }

        var parsed = parseFrontMatter(md), body = parsed.body, meta = parsed.meta;
        if (!body.trim()) throw new Error('The article body is empty.');

        var ta = $('textarea[name=content]');
        if (ta && ta.value.trim() && !window.confirm('The editor already has text. Replace it with the imported article?')) {
          say('Import cancelled.');
          return;
        }

        var paths = imagePaths(body), done = 0, problems = [];
        for (var k = 0; k < paths.length; k++) {
          var pth = paths[k];
          var blob = images[pth] || images[pth.replace(/^\.?\//, '')];
          if (!blob) {
            var bn = pth.split('/').pop();
            Object.keys(images).forEach(function (key) { if (!blob && key.split('/').pop() === bn) blob = images[key]; });
          }
          if (!blob) { problems.push(pth + ' (not in the package)'); continue; }
          say('Uploading image ' + (k + 1) + ' of ' + paths.length + '…');
          try {
            var url = await upload(blob, pth.split('/').pop());
            body = replaceImagePath(body, pth, url);
            done++;
          } catch (e) { problems.push(pth + ' (' + e.message + ')'); }
        }

        // fill the form
        var t = $('input[name=title]'); if (t && meta.title) { t.value = meta.title; t.dispatchEvent(new Event('input', { bubbles: true })); }
        var s = $('textarea[name=excerpt], input[name=excerpt]'); if (s && meta.summary) { s.value = meta.summary; s.dispatchEvent(new Event('input', { bubbles: true })); }
        var tp = $('input[name=topic]'); if (tp && meta.topic) { tp.value = meta.topic; tp.dispatchEvent(new Event('input', { bubbles: true })); }
        var catNote = '';
        var sel = $('select[name=category_id]');
        if (sel) {
          var want = norm(meta.category), hit = null;
          if (want) Array.prototype.forEach.call(sel.options, function (o) { if (!hit && o.value && norm(o.textContent) === want) hit = o; });
          if (hit) sel.value = hit.value;
          else catNote = ' Pick the category.';
        }
        if (ta) { ta.value = body; ta.dispatchEvent(new Event('input', { bubbles: true })); }

        var msg = 'Imported “' + (meta.title || f.name) + '”: ' + done + ' of ' + paths.length + ' image(s) uploaded.' + catNote +
                  ' Check the preview, then press the button below.';
        if (problems.length) { say(msg + ' Problems: ' + problems.join('; '), 'warn'); }
        else say(msg, 'ok');
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
      } catch (e) {
        say(e.message || 'Import failed.', 'err');
      }
    }

    pick.addEventListener('click', function () { file.click(); });
    file.addEventListener('change', function () { run(file.files[0]); file.value = ''; });
    ['dragover', 'dragenter'].forEach(function (ev) { root.addEventListener(ev, function (e) { e.preventDefault(); root.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { root.addEventListener(ev, function () { root.classList.remove('over'); }); });
    root.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer.files[0]) run(e.dataTransfer.files[0]); });
  }

  function boot() { Array.prototype.forEach.call(document.querySelectorAll('[data-scimport]'), init); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
