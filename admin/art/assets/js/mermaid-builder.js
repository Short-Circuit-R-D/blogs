/* In-diagram flowchart editor for ```mermaid blocks: type inside the shapes, connect and delete on the canvas. */
window.SCFlow = (function () {
  'use strict';
  var SHAPES = { box: ['▭ Box', '[', ']'], round: ['▢ Rounded', '(', ')'], circle: ['○ Circle', '((', '))'], diamond: ['◇ Decision', '{', '}'], pill: ['⬭ Start / end', '([', '])'],
    db: ['⛁ Database', '[(', ')]'], sub: ['‖ Subroutine', '[[', ']]'], hex: ['⬡ Hexagon', '{{', '}}'] };
  var lib, seq = 0;

  function mermaidLib() {
    return lib || (lib = new Promise(function (ok, fail) {
      function init() { window.mermaid.initialize({ startOnLoad: false, securityLevel: 'strict', suppressErrorRendering: true }); ok(window.mermaid); }
      if (window.mermaid) return init();
      var s = el('script', { src: 'https://cdn.jsdelivr.net/npm/mermaid@11.4.1/dist/mermaid.min.js', onload: init,
        onerror: function () { lib = null; s.remove(); fail(); } });
      document.head.appendChild(s);
    }));
  }
  function unq(t) { return t.replace(/#quot;/g, '"').replace(/<br\s*\/?>/g, '\n').trim(); }
  function q(t) { return '"' + (String(t).replace(/"/g, '#quot;').replace(/\n/g, '<br/>') || ' ') + '"'; }

  var ORDER = ['circle', 'pill', 'sub', 'db', 'hex', 'round', 'box', 'diamond']; // two-character openers first

  function parse(src) {
    var lines = src.split('\n').map(function (l) { return l.trim(); }).filter(Boolean), m;
    if (!lines.length) return { dir: 'TD', head: [], extra: [], nodes: [{ id: 'N1', shape: 'pill', text: 'Start' }, { id: 'N2', shape: 'diamond', text: 'Question?' }], edges: [{ from: 'N1', to: 'N2', label: '', arrow: '-->' }] };
    var g = { dir: '', head: [], extra: [], nodes: [], edges: [] }, byId = Object.create(null), rest;
    while (lines.length && /^%%/.test(lines[0])) g.head.push(lines.shift());
    if (!(m = (lines.shift() || '').match(/^(?:flowchart|graph)\s+(TD|TB|LR|RL|BT)\s*;?$/))) return null;
    g.dir = m[1];

    function take(re) { var x = rest.match(re); if (x) rest = rest.slice(x[0].length); return x; }
    function readNode() {
      var x = take(/^\s*(\w+)/);
      if (!x) return null;
      var id = x[1], n = byId[id];
      if (!n) { n = byId[id] = { id: id, shape: 'box', text: id }; g.nodes.push(n); }
      for (var i = 0; i < ORDER.length; i++) {
        var s = SHAPES[ORDER[i]];
        if (rest.indexOf(s[1]) !== 0) continue;
        var body = rest.slice(s[1].length), quoted = body.charAt(0) === '"';
        var end = quoted ? body.indexOf('"' + s[2], 1) : body.indexOf(s[2]);
        if (end < 0) return null;
        var text = body.slice(quoted ? 1 : 0, end);
        if (!quoted && /[\[\](){}"]/.test(text)) return null;
        n.shape = ORDER[i]; n.text = unq(text);
        rest = body.slice(end + s[2].length + (quoted ? 1 : 0));
        break;
      }
      if ((x = take(/^:::(\w+)/))) n.cls = x[1];
      return id;
    }
    function readGroup() {
      var ids = [];
      do { var id = readNode(); if (!id) return null; ids.push(id); } while (take(/^\s*&/));
      return ids;
    }
    function readLink() {
      var x;
      if ((x = take(/^\s*--\s+(.+?)\s+(-->|---)/))) return { arrow: x[2], label: x[1] };
      if ((x = take(/^\s*-\.\s+(.+?)\s+\.->/))) return { arrow: '-.->', label: x[1] };
      if ((x = take(/^\s*==\s+(.+?)\s+==>/))) return { arrow: '==>', label: x[1] };
      if ((x = take(/^\s*(<-->|-->|---|-\.->|-\.-|==>|===|--o|--x)(?:\s*\|([^|]*)\|)?/))) return { arrow: x[1], label: x[2] || '' };
      return null;
    }
    for (var i = 0; i < lines.length; i++) {
      if (/^(%%|(classDef|class|style|linkStyle|click)\s)/.test(lines[i])) { g.extra.push(lines[i]); continue; }
      rest = lines[i].replace(/;$/, '');
      var from = readGroup();
      if (!from) return null;
      while (rest.trim()) {
        var link = readLink(), to = link && readGroup();
        if (!to) return null; // subgraphs and other advanced syntax stay as text
        var label = unq(link.label.trim().replace(/^"(.*)"$/, '$1'));
        from.forEach(function (f) { to.forEach(function (t) { g.edges.push({ from: f, to: t, label: label, arrow: link.arrow }); }); });
        from = to;
      }
    }
    return g;
  }
  function write(g) {
    return g.head.concat(['flowchart ' + g.dir],
      g.nodes.map(function (n) { return '  ' + n.id + SHAPES[n.shape][1] + q(n.text) + SHAPES[n.shape][2] + (n.cls ? ':::' + n.cls : ''); }),
      g.edges.map(function (e) { return '  ' + e.from + ' ' + (e.arrow || '-->') + (e.label ? '|' + q(e.label) + '|' : '') + ' ' + e.to; }),
      g.extra.map(function (l) { return '  ' + l; })).join('\n');
  }
  function el(tag, props, kids) {
    var n = Object.assign(document.createElement(tag), props || {});
    (kids || []).forEach(function (k) { n.append(k); });
    return n;
  }
  function button(text, on, title) {
    return el('button', { type: 'button', textContent: text, title: title || '', onclick: on,
      onmousedown: function (e) { e.preventDefault(); } });
  }

  function build(block, onChange) {
    var box = el('div', { className: 'scf', draggable: false }), view = el('div', { className: 'scf-view', dir: 'ltr' });
    var g = parse(block.code || ''), timer, ticket = 0;
    ['mousedown', 'dragstart', 'keydown', 'paste'].forEach(function (t) { box.addEventListener(t, function (e) { e.stopPropagation(); }); });

    function render() {
      var mine = ++ticket;
      return mermaidLib().then(function (m) { return m.render('scf-' + (++seq), block.code); }).then(function (r) {
        if (mine !== ticket) return;
        stage.innerHTML = r.svg;
        if (g) { bind(); place(); }
      }).catch(function () { if (mine === ticket) stage.textContent = 'Could not draw the diagram. Check the text or your connection.'; });
    }
    function later() { clearTimeout(timer); timer = setTimeout(render, 250); }
    var stage = el('div', { className: 'scf-stage' });

    if (!g) {
      var ta = el('textarea', { value: block.code, rows: 8, dir: 'ltr' });
      ta.oninput = function () { block.code = ta.value; onChange(); later(); };
      view.append(stage);
      box.append(el('p', { textContent: 'This diagram was written by hand, so it is edited as text.' }), ta, view);
      render();
      return box;
    }
    if (!block.code) block.code = write(g);

    var sel = null, linking = null, history = [];
    var hint = el('span', { className: 'scf-hint' });
    var bar = el('div', { className: 'scf-bar', hidden: true });
    var edit = el('textarea', { className: 'scf-edit', hidden: true, dir: 'auto', rows: 1 });
    var HELP = 'Click a shape or arrow to type in it. Enter: done. Shift+Enter: new line. Tab: next shape.';
    hint.textContent = HELP;

    function save() { history.push(JSON.stringify(g)); if (history.length > 60) history.shift(); }
    function changed() { block.code = write(g); onChange(); }
    function node(id) { return g.nodes.filter(function (n) { return n.id === id; })[0]; }
    function newId() { var k = 1; while (node('N' + k)) k++; return 'N' + k; }
    function close() { sel = linking = null; bar.hidden = edit.hidden = true; hint.textContent = HELP; mark(); }
    function mark() {
      stage.querySelectorAll('.scf-on').forEach(function (x) { x.classList.remove('scf-on'); });
      if (sel && sel.dom) sel.dom.classList.add('scf-on');
    }
    function open(item) {
      sel = item; save();
      edit.value = item.node ? item.node.text : item.edge.label;
      edit.placeholder = item.node ? 'Type here' : 'Yes / No';
      edit.hidden = false;
      toolbar(); place();
      edit.focus(); edit.select();
    }
    function place() {
      if (!sel || !sel.dom) return;
      var v = view.getBoundingClientRect(), r = sel.dom.getBoundingClientRect();
      var cx = r.left - v.left + view.scrollLeft + r.width / 2, cy = r.top - v.top + view.scrollTop + r.height / 2;
      var w = sel.node ? Math.max(90, r.width * 0.8) : 110;
      edit.style.width = w + 'px';
      edit.rows = edit.value.split('\n').length;
      edit.style.left = Math.max(0, cx - w / 2) + 'px';
      edit.style.top = Math.max(0, cy - edit.offsetHeight / 2) + 'px';
      bar.style.left = Math.max(4, cx - bar.offsetWidth / 2) + 'px';
      var above = cy - r.height / 2 - bar.offsetHeight - 6;
      bar.style.top = (above >= 0 ? above : cy + Math.max(r.height, edit.offsetHeight) / 2 + 6) + 'px';
    }
    function toolbar() {
      bar.textContent = ''; bar.hidden = false;
      if (sel.node) {
        var n = sel.node, s = el('select');
        Object.keys(SHAPES).forEach(function (k) { s.add(new Option(SHAPES[k][0], k)); });
        s.value = n.shape;
        s.onchange = function () { save(); n.shape = s.value; changed(); render(); };
        bar.append(s,
          button('+ Next', function () { addAfter(n); }, 'Add a connected shape (Tab)'),
          button('↗ Connect', function () { linking = n.id; edit.hidden = bar.hidden = true; hint.textContent = 'Now click the shape this arrow points to. Esc cancels.'; view.focus(); }),
          button('Delete', function () {
            save();
            g.nodes.splice(g.nodes.indexOf(n), 1);
            g.edges = g.edges.filter(function (e) { return e.from !== n.id && e.to !== n.id; });
            changed(); close(); render();
          }));
      } else {
        var e = sel.edge;
        bar.append(
          button('⇄ Reverse', function () { save(); var t = e.from; e.from = e.to; e.to = t; changed(); close(); render(); }),
          button('Delete arrow', function () { save(); g.edges.splice(g.edges.indexOf(e), 1); changed(); close(); render(); }));
      }
    }
    function addAfter(prev) {
      save();
      var n = { id: newId(), shape: 'box', text: 'New step' };
      g.nodes.push(n);
      if (prev) g.edges.push({ from: prev.id, to: n.id, label: '' });
      close(); changed();
      render().then(function () {
        var dom = domFor(n.id);
        if (dom) open({ node: n, dom: dom });
      });
    }
    function domFor(id) {
      return Array.prototype.filter.call(stage.querySelectorAll('g.node'), function (d) {
        return (d.id.match(/flowchart-(\w+)-\d+$/) || [])[1] === id;
      })[0];
    }
    function hit(dom, item) {
      dom.style.cursor = 'pointer';
      dom.onclick = function (ev) {
        ev.stopPropagation();
        if (linking && item.node) {
          var from = linking, to = item.node.id;
          if (from === to) return;
          save(); g.edges.push({ from: from, to: to, label: '' });
          changed(); close(); render();
        } else if (!linking) { open(item); mark(); }
      };
    }
    function bind() {
      g.nodes.forEach(function (n) {
        var d = domFor(n.id);
        if (!d) return;
        hit(d, { node: n, dom: d });
        if (sel && sel.node === n) sel.dom = d;
      });
      var seen = {}, paths = Array.prototype.slice.call(stage.querySelectorAll('.edgePaths path'));
      g.edges.forEach(function (e) {
        var key = 'L_' + e.from + '_' + e.to + '_', i = seen[key] || 0;
        seen[key] = i + 1;
        var path = paths.filter(function (p) { return p.id.indexOf(key) > -1; })[i];
        if (!path) return;
        var label = stage.querySelector('.edgeLabels [data-id="' + path.id + '"]');
        var dom = e.label && label ? label : path, item = { edge: e, dom: dom };
        var wide = path.cloneNode(); // invisible thick copy: thin arrows are hard to click
        wide.removeAttribute('id'); wide.removeAttribute('marker-end');
        wide.setAttribute('class', ''); wide.setAttribute('style', 'stroke:transparent;stroke-width:16px;fill:none');
        path.parentNode.appendChild(wide);
        [wide, path, label].forEach(function (x) { if (x) hit(x, item); });
        if (sel && sel.edge === e) sel.dom = dom;
      });
      mark();
    }
    function undo() {
      var last = history.pop();
      while (last && last === JSON.stringify(g)) last = history.pop();
      if (!last) return;
      g = JSON.parse(last); close(); changed(); render();
    }

    edit.oninput = function () {
      if (sel.node) sel.node.text = edit.value; else sel.edge.label = edit.value;
      changed(); place(); later();
    };
    edit.onkeydown = function (ev) {
      if (ev.isComposing) return;
      if (ev.key === 'Escape' || (ev.key === 'Enter' && !ev.shiftKey)) { ev.preventDefault(); close(); render(); }
      else if (ev.key === 'Tab' && sel.node) { ev.preventDefault(); addAfter(sel.node); }
    };
    view.tabIndex = -1;
    view.onkeydown = function (ev) { if (ev.key === 'Escape') close(); };
    view.onclick = function (ev) { if (ev.target !== edit && !bar.contains(ev.target)) close(); };

    var dir = button('', function () { save(); g.dir = /LR|RL/.test(g.dir) ? 'TD' : 'LR'; label(); close(); changed(); render(); });
    function label() { dir.textContent = /LR|RL/.test(g.dir) ? '→ Left to right' : '↓ Top to bottom'; }
    label();
    view.append(stage, edit, bar);
    box.append(el('div', { className: 'scf-top' }, [button('+ Shape', function () { addAfter(null); }), dir,
      button('↶ Undo', function () { undo(); label(); }), hint]), view);
    render();
    return box;
  }

  document.head.appendChild(el('style', { textContent:
    '.scf-top{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin-bottom:8px}.scf-hint{font-size:11px;opacity:.7}' +
    '.scf button,.scf select{padding:5px 9px;border:1px solid #ccc;border-radius:4px;background:#fff;color:#111;font:inherit;font-size:12px;cursor:pointer}' +
    '.scf-view{position:relative;background:#fff;color:#111;border:1px dashed #ccc;border-radius:6px;padding:52px 12px;min-height:220px;overflow:auto}' +
    '.scf-stage{text-align:center}.scf-bar{position:absolute;display:flex;gap:4px;white-space:nowrap;background:#fff;padding:4px;border:1px solid #bbb;border-radius:6px;box-shadow:0 2px 8px #0002;z-index:3}' +
    '.scf-bar[hidden],.scf-edit[hidden]{display:none}' +
    '.scf-edit{position:absolute;box-sizing:border-box;text-align:center;resize:none;overflow:hidden;font:14px/1.4 sans-serif;padding:3px;border:2px solid #2563eb;border-radius:4px;background:#fff;color:#111;z-index:2}' +
    '.scf-on rect,.scf-on circle,.scf-on polygon,.scf-on>path,path.scf-on{stroke:#2563eb!important;stroke-width:3px!important}' +
    '.scf textarea:not(.scf-edit){width:100%;font-family:monospace}' }));
  return { build: build };
})();