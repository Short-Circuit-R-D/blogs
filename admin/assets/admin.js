document.addEventListener('DOMContentLoaded', () => {
  initAdminNav();
  initAdminTables();
  initRelatedPicker();
  initPublishToggles();
  initCopyButtons();
});

let toastTimer = null;
function showAdminToast(message, type = 'ok') {
  const el = document.getElementById('adminToast');
  if (!el) return;
  el.textContent = message;
  el.className = 'admin-toast is-visible ' + (type === 'error' ? 'is-error' : 'is-ok');
  el.hidden = false;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => {
    el.classList.remove('is-visible');
    setTimeout(() => { el.hidden = true; }, 220);
  }, 2600);
}

function initPublishToggles() {
  document.addEventListener('submit', async (e) => {
    const form = e.target.closest('form.pub-toggle-form');
    if (!form) return;
    e.preventDefault();

    const btn = form.querySelector('.pub-toggle-btn');
    const labelEl = form.querySelector('.pub-label');
    const stateInput = form.querySelector('input[name="is_published"]');
    const td = form.closest('td');
    const viewLink = form.closest('tr') ? form.closest('tr').querySelector('.js-view-live-link') : null;
    if (!btn || !stateInput) return;

    btn.disabled = true;
    try {
      const res = await fetch(form.action, {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'fetch' },
        body: new FormData(form),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        throw new Error(data.error || 'Could not update publish status.');
      }

      const isLive = Number(data.is_published) === 1;
      btn.classList.toggle('is-live', isLive);
      btn.setAttribute('aria-pressed', isLive ? 'true' : 'false');
      btn.title = isLive ? 'Published — click to hide' : 'Hidden draft — click to publish';
      if (labelEl) labelEl.textContent = isLive ? 'Live' : 'Hidden';
      stateInput.value = isLive ? '0' : '1';
      if (td) {
        td.setAttribute('data-order', isLive ? '1' : '0');
        td.setAttribute('data-search', isLive ? 'Live Published' : 'Hidden Draft');
      }
      if (viewLink) {
        viewLink.hidden = !isLive;
      }

      // Keep filter tab counters in sync when present
      updateFilterCounts(isLive ? 1 : -1);

      showAdminToast(isLive ? 'Article is now Live.' : 'Article is now Hidden.');
    } catch (err) {
      showAdminToast(err.message || 'Update failed.', 'error');
    } finally {
      btn.disabled = false;
    }
  });
}

function updateFilterCounts(liveDelta) {
  const liveEl = document.querySelector('[data-count-for="live"]');
  const hiddenEl = document.querySelector('[data-count-for="hidden"]');
  if (liveEl) liveEl.textContent = String(Math.max(0, (parseInt(liveEl.textContent, 10) || 0) + liveDelta));
  if (hiddenEl) hiddenEl.textContent = String(Math.max(0, (parseInt(hiddenEl.textContent, 10) || 0) - liveDelta));
}

function initCopyButtons() {
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-copy]');
    if (!btn) return;
    const val = btn.getAttribute('data-copy') || '';
    if (!val) return;
    try {
      await navigator.clipboard.writeText(val);
    } catch (_) {
      const ta = document.createElement('textarea');
      ta.value = val;
      document.body.appendChild(ta);
      ta.select();
      document.execCommand('copy');
      ta.remove();
    }
    showAdminToast('UUID copied to clipboard.');
  });
}

function initAdminNav() {
  const nav = document.getElementById('adminNav');
  const btn = document.getElementById('adminMenuBtn');
  const backdrop = document.getElementById('adminBackdrop');
  if (!nav || !btn) return;

  function close() {
    nav.classList.remove('is-open');
    document.body.classList.remove('admin-nav-open');
    btn.setAttribute('aria-expanded', 'false');
    if (backdrop) backdrop.hidden = true;
  }

  function open() {
    nav.classList.add('is-open');
    document.body.classList.add('admin-nav-open');
    btn.setAttribute('aria-expanded', 'true');
    if (backdrop) backdrop.hidden = false;
  }

  btn.addEventListener('click', () => {
    nav.classList.contains('is-open') ? close() : open();
  });
  if (backdrop) backdrop.addEventListener('click', close);
  nav.querySelectorAll('a').forEach((a) => a.addEventListener('click', close));
  window.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
}

function initAdminTables() {
  if (typeof DataTable === 'undefined') return;

  document.querySelectorAll('table.admin-table').forEach((table) => {
    if (table.hasAttribute('data-no-dt') || table.closest('.dt-container') || table.classList.contains('dataTable')) return;

    const isFormGrid = table.closest('form') && table.querySelector('input[type="checkbox"]');
    const lastCol = Math.max(0, table.querySelectorAll('thead th').length - 1);

    const options = isFormGrid
      ? {
          paging: false,
          searching: false,
          info: false,
          ordering: false,
          autoWidth: false,
        }
      : {
          pageLength: 10,
          lengthMenu: [10, 25, 50, 100],
          order: [],
          stateSave: table.hasAttribute('data-state-save'),
          autoWidth: false,
          columnDefs: [{ orderable: false, targets: lastCol }],
          layout: {
            topStart: ['pageLength', { buttons: exportButtons() }],
            topEnd: 'search',
          },
          language: {
            search: 'Search:',
            lengthMenu: 'Show _MENU_',
            info: 'Showing _START_ to _END_ of _TOTAL_',
            infoEmpty: 'No records',
            emptyTable: 'No records yet.',
            zeroRecords: 'No matching records.',
          },
        };

    new DataTable(table, options);
  });
}

function exportTitle() {
  const h1 = document.querySelector('.admin-main h1');
  return (h1 && h1.textContent.trim()) || document.title;
}

function exportFilename() {
  return exportTitle().toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'export';
}

function exportButtons() {
  const exportOptions = {
    columns: ':not(:last-child)',
    format: {
      body(data, _row, _col, node) {
        if (node) return (node.textContent || '').replace(/\s+/g, ' ').trim();
        return String(data).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
      },
    },
  };

  return [
    { extend: 'copy',  text: 'Copy',  title: exportTitle, filename: exportFilename, exportOptions },
    { extend: 'csv',   text: 'CSV',   title: exportTitle, filename: exportFilename, exportOptions, bom: true },
    { extend: 'excel', text: 'Excel', title: exportTitle, filename: exportFilename, exportOptions },
    { extend: 'pdf',   text: 'PDF',   title: exportTitle, filename: exportFilename, exportOptions, orientation: 'landscape', pageSize: 'A4' },
    { extend: 'print', text: 'Print', title: exportTitle, exportOptions },
  ];
}

/* ---- Related articles picker (admin/article_edit.php) ----
   Search, chips with a remove button, drag to reorder (▲ ▼ buttons for keyboard/touch).
   Writes hidden related_ids[] inputs in the chosen order. Titles are set with textContent only. */
function initRelatedPicker() {
  const panel = document.getElementById('relatedPanel');
  const dataEl = document.getElementById('relatedData');
  if (!panel || !dataEl) return;

  let data;
  try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }

  const max = parseInt(panel.dataset.max, 10) || 6;
  const byId = new Map(data.choices.map((c) => [c.id, c]));
  let selected = data.selected.filter((id) => byId.has(id)).slice(0, max);

  const chips = document.getElementById('relatedChips');
  const inputs = document.getElementById('relatedInputs');
  const search = document.getElementById('relatedSearch');
  const results = document.getElementById('relatedResults');
  const count = document.getElementById('relatedCount');
  let dragFrom = -1;

  function el(tag, cls, text) {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
  }

  function move(from, to) {
    if (to < 0 || to >= selected.length || from === to) return;
    const [id] = selected.splice(from, 1);
    selected.splice(to, 0, id);
    render();
  }

  function remove(id) {
    selected = selected.filter((x) => x !== id);
    render();
  }

  function add(id) {
    if (selected.length >= max || selected.includes(id) || !byId.has(id)) return;
    selected.push(id);
    search.value = '';
    render();
    search.focus();
  }

  function renderChips() {
    chips.textContent = '';
    selected.forEach((id, i) => {
      const c = byId.get(id);
      const li = el('li', 'related-chip');
      li.draggable = true;
      li.dataset.index = String(i);
      li.appendChild(el('span', 'related-grip', '⠿'));
      li.appendChild(el('span', 'related-chip-title', c.title));
      if (!c.published) li.appendChild(el('span', 'badge-off', 'Draft'));

      const up = el('button', 'related-btn', '▲'); up.type = 'button'; up.title = 'Move up'; up.setAttribute('aria-label', 'Move up');
      up.disabled = i === 0; up.addEventListener('click', () => move(i, i - 1));
      const down = el('button', 'related-btn', '▼'); down.type = 'button'; down.title = 'Move down'; down.setAttribute('aria-label', 'Move down');
      down.disabled = i === selected.length - 1; down.addEventListener('click', () => move(i, i + 1));
      const rm = el('button', 'related-btn related-remove', '✕'); rm.type = 'button'; rm.title = 'Remove'; rm.setAttribute('aria-label', 'Remove ' + c.title);
      rm.addEventListener('click', () => remove(id));
      li.append(up, down, rm);

      li.addEventListener('dragstart', (e) => { dragFrom = i; li.classList.add('is-dragging'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', String(i)); });
      li.addEventListener('dragend', () => { dragFrom = -1; li.classList.remove('is-dragging'); chips.querySelectorAll('.is-over').forEach((n) => n.classList.remove('is-over')); });
      li.addEventListener('dragover', (e) => { if (dragFrom < 0) return; e.preventDefault(); li.classList.add('is-over'); });
      li.addEventListener('dragleave', () => li.classList.remove('is-over'));
      li.addEventListener('drop', (e) => { e.preventDefault(); const from = dragFrom; dragFrom = -1; move(from, i); });
      chips.appendChild(li);
    });
    if (!selected.length) chips.appendChild(el('li', 'related-empty', 'No related articles yet.'));
  }

  function renderInputs() {
    inputs.textContent = '';
    selected.forEach((id) => {
      const h = document.createElement('input');
      h.type = 'hidden'; h.name = 'related_ids[]'; h.value = String(id);
      inputs.appendChild(h);
    });
  }

  function matches() {
    const q = search.value.trim().toLowerCase();
    return data.choices
      .filter((c) => !selected.includes(c.id) && (q === '' || c.title.toLowerCase().includes(q) || c.slug.toLowerCase().includes(q)))
      .slice(0, 8);
  }

  function renderResults() {
    const full = selected.length >= max;
    search.disabled = full;
    search.placeholder = full ? 'Maximum of ' + max + ' reached. Remove one to add another.' : 'Search articles by title or slug…';
    results.textContent = '';
    const list = full ? [] : matches();
    if (!list.length || document.activeElement !== search) { results.hidden = true; return; }
    list.forEach((c) => {
      const li = el('li');
      const b = el('button', 'related-result');
      b.type = 'button';
      b.appendChild(el('span', 'related-result-title', c.title));
      b.appendChild(el('code', '', c.slug));
      if (!c.published) b.appendChild(el('span', 'badge-off', 'Draft'));
      b.addEventListener('mousedown', (e) => { e.preventDefault(); add(c.id); });
      li.appendChild(b);
      results.appendChild(li);
    });
    results.hidden = false;
  }

  function render() {
    renderChips();
    renderInputs();
    count.textContent = selected.length + ' / ' + max;
    renderResults();
  }

  search.addEventListener('input', renderResults);
  search.addEventListener('focus', renderResults);
  search.addEventListener('blur', () => { results.hidden = true; });
  search.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') { e.preventDefault(); const first = matches()[0]; if (first) add(first.id); }
    if (e.key === 'Escape') { results.hidden = true; }
  });
  render();
}
