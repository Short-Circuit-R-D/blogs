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

  /* ---------- voting ---------- */
  document.addEventListener('click', function (ev) {
    var btn = ev.target.closest('[data-qa-vote] button[data-value]');
    if (!btn || btn.disabled) return;
    var box = btn.closest('[data-qa-vote]');
    if (box.hasAttribute('data-guest')) { window.location.href = 'login.php'; return; }
    if (box.__busy) return;
    box.__busy = true;
    var fd = new FormData();
    fd.append('action', 'vote');
    fd.append('target', box.getAttribute('data-target'));
    fd.append('topic_id', box.getAttribute('data-topic'));
    if (box.getAttribute('data-target') === 'post') fd.append('post_id', box.getAttribute('data-id'));
    fd.append('value', btn.getAttribute('data-value'));
    fd.append('csrf', csrf);
    fetch('community_action.php', { method: 'POST', body: fd, credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Unexpected answer from the server.' }; }); })
      .then(function (j) {
        if (j && j.login) { window.location.href = 'login.php'; return; }
        if (!j || !j.ok) { toast((j && j.error) || 'Could not save your vote.'); return; }
        var score = $('[data-qa-score]', box);
        if (score) score.textContent = j.score;
        $$('button[data-value]', box).forEach(function (b) {
          var on = parseInt(b.getAttribute('data-value'), 10) === j.my;
          b.classList.toggle('on', on);
          b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
      })
      .catch(function () { toast('Network problem. Try again.'); })
      .then(function () { box.__busy = false; });
  });

  /* ---------- reply + edit toggles ---------- */
  function show(el, on) { if (!el) return; if (on) el.removeAttribute('hidden'); else el.setAttribute('hidden', ''); }

  document.addEventListener('click', function (ev) {
    var t;
    if ((t = ev.target.closest('[data-qa-reply]'))) {
      var f = document.getElementById('reply-form-' + t.getAttribute('data-qa-reply'));
      if (!f) return;
      var open = f.hasAttribute('hidden');
      show(f, open);
      if (open) { var ta = $('textarea', f); if (ta) { ta.focus(); } }
      return;
    }
    if ((t = ev.target.closest('[data-qa-reply-cancel]'))) {
      show(document.getElementById('reply-form-' + t.getAttribute('data-qa-reply-cancel')), false);
      return;
    }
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

  /* a reply form that came back with an error stays open */
  if (location.hash && /^#post-\d+$/.test(location.hash)) {
    var f = document.getElementById('reply-form-' + location.hash.slice(6));
    if (f && $('textarea', f) && $('textarea', f).value.trim() !== '') show(f, true);
  }
})();
