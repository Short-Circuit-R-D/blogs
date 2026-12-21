/* Community Q&A — voting, inline reply/edit forms, copy link. Plain JS, no dependencies. */
(function () {
  'use strict';
  var csrfEl = document.querySelector('input[name="csrf"]');
  var csrf = csrfEl ? csrfEl.value : '';

  function $(sel, root) { return (root || document).querySelector(sel); }
  function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

  function toast(msg, ok) {
    var t = document.createElement('div');
    t.className = 'qa-flash alert' + (ok ? ' alert-success' : '');
    t.setAttribute('role', 'status');
    t.textContent = msg;
    t.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:200;max-width:90vw;box-shadow:0 10px 24px rgba(0,0,0,.2);margin:0;';
    document.body.appendChild(t);
    setTimeout(function () { if (t.parentNode) t.parentNode.removeChild(t); }, 3200);
  }

  /* ---------- like, dislike, reactions ---------- */
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-react] button[name="reaction"]');
    if (!btn) return;
    ev.preventDefault();
    var form = btn.closest('form'), fd = new FormData(form);
    fd.append('reaction', btn.value);
    fetch('community_action.php', { method: 'POST', body: fd, credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.login) { location.href = 'login.php'; return; }
        if (!d.ok) { toast(d.error || 'Could not save your reaction.'); return; }
        form.outerHTML = d.html;
      })
      .catch(function () { toast('Network problem. Try again.'); });
  });

  /* ---------- reply + edit toggles ---------- */
  function show(el, on) { if (!el) return; if (on) el.removeAttribute('hidden'); else el.setAttribute('hidden', ''); }

  function setReplyTarget(id, name) {
    var form = $('#your-answer form'); if (!form) return;
    $('input[name="action"]', form).value = id ? 'reply' : 'answer';
    $('input[name="parent_id"]', form).value = id || 0;
    $('[data-qa-replying-name]', form).textContent = name || '';
    show($('[data-qa-replying]', form), !!id);
  }

  document.addEventListener('click', function (ev) {
    var t;
    /* Every reply is written in the one editor under the thread. */
    if ((t = ev.target.closest('[data-qa-reply]'))) {
      setReplyTarget(t.getAttribute('data-qa-reply'), t.getAttribute('data-qa-name'));
      var box = $('#your-answer textarea');
      if (box) { $('#your-answer').scrollIntoView({ behavior: 'smooth' }); box.focus({ preventScroll: true }); }
      return;
    }
    if (ev.target.closest('[data-qa-reply-cancel]')) { setReplyTarget('', ''); return; }
    if ((t = ev.target.closest('[data-qa-edit]'))) {
      var id = t.getAttribute('data-qa-edit');
      show($('[data-qa-edit-form="' + id + '"]'), true);
      show($('[data-qa-view="' + id + '"]'), false);
      var ta2 = $('[data-qa-edit-form="' + id + '"] textarea'); if (ta2) ta2.focus();
      return;
    }
    if ((t = ev.target.closest('[data-qa-edit-cancel]'))) {
      var id2 = t.getAttribute('data-qa-edit-cancel');
      show($('[data-qa-edit-form="' + id2 + '"]'), false);
      show($('[data-qa-view="' + id2 + '"]'), true);
      return;
    }
    if ((t = ev.target.closest('[data-qa-copy]'))) {
      var url = location.origin + location.pathname + location.search + '#' + t.getAttribute('data-qa-copy');
      var done = function () { toast('Link copied', true); };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(url).then(done, function () { window.prompt('Copy this link:', url); });
      else window.prompt('Copy this link:', url);
    }
  });

  /* ---------- confirm, double-submit guard, Ctrl+Enter ---------- */
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute && form.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { ev.preventDefault(); return; }
    if (form.__sent) { ev.preventDefault(); return; }
    form.__sent = true;
    $$('button[type="submit"]', form).forEach(function (b) { b.disabled = true; });
  });
  document.addEventListener('keydown', function (ev) {
    if ((ev.ctrlKey || ev.metaKey) && ev.key === 'Enter' && ev.target.tagName === 'TEXTAREA') {
      var f = ev.target.form;
      if (f && f.getAttribute('action') === 'community_action.php') {
        ev.preventDefault();
        if (typeof f.requestSubmit === 'function') f.requestSubmit(); else f.submit();
      }
    }
  });

  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    $$('form').forEach(function (f) { f.__sent = false; $$('button[type="submit"]', f).forEach(function (b) { b.disabled = false; }); });
  });

})();
