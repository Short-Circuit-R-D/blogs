/* Point-and-click flowchart editor for ```mermaid blocks. Rendering is done by sc-rich.js. */
window.SCFlow = (function () {
  'use strict';
  var SHAPES = { box: ['Box', '[', ']'], round: ['Rounded', '(', ')'], circle: ['Circle', '((', '))'], diamond: ['Diamond (decision)', '{', '}'], pill: ['Start / end', '([', '])'] };

  function parse(src) {
    var lines = src.split('\n').map(function (l) { return l.trim(); }).filter(Boolean), m;
    if (!lines.length) return { dir: 'TD', nodes: [{ id: 'N1', shape: 'pill', text: 'Start' }, { id: 'N2', shape: 'diamond', text: 'Question?' }], edges: [{ from: 'N1', to: 'N2', label: '' }] };
    if (!(m = lines[0].match(/^(?:flowchart|graph) (TD|LR)$/))) return null;
    var g = { dir: m[1], nodes: [], edges: [] };
    for (var i = 1; i < lines.length; i++) {
      if ((m = lines[i].match(/^(\w+)(\(\(|\(\[|\(|\[|\{)"(.*)"(\)\)|\]\)|\)|\]|\})$/))) {
        var shape = Object.keys(SHAPES).filter(function (k) { return SHAPES[k][1] === m[2] && SHAPES[k][2] === m[4]; })[0];
        if (!shape) return null;
        g.nodes.push({ id: m[1], shape: shape, text: m[3].replace(/#quot;/g, '"') });
      } else if ((m = lines[i].match(/^(\w+) --> (?:\|"(.*)"\| )?(\w+)$/))) {
        g.edges.push({ from: m[1], to: m[3], label: (m[2] || '').replace(/#quot;/g, '"') });
      } else return null; // hand-written syntax: edit as text so nothing is lost
    }
    return g;
  }
  function q(t) { return '"' + String(t).replace(/"/g, '#quot;') + '"'; }
  function write(g) {
    return ['flowchart ' + g.dir].concat(
      g.nodes.map(function (n) { return '  ' + n.id + SHAPES[n.shape][1] + q(n.text || ' ') + SHAPES[n.shape][2]; }),
      g.edges.map(function (e) { return '  ' + e.from + ' --> ' + (e.label ? '|' + q(e.label) + '| ' : '') + e.to; })).join('\n');
  }
  function el(tag, props, kids) {
    var n = Object.assign(document.createElement(tag), props || {});
    (kids || []).forEach(function (k) { n.appendChild(k); });
    return n;
  }
  function select(options, value, on) {
    var s = el('select');
    options.forEach(function (o) { s.add(new Option(o[1], o[0])); });
    s.value = value; s.onchange = function () { on(s.value); };
    return s;
  }
  function input(value, hint, on) {
    var i = el('input', { type: 'text', value: value, placeholder: hint, dir: 'auto' });
    i.oninput = function () { on(i.value); };
    return i;
  }
  function button(text, on) { return el('button', { type: 'button', textContent: text, onclick: on }); }

  function build(block, onChange) {
    var box = el('div', { className: 'scf' }), form = el('div'), view = el('div', { className: 'scf-view' }), timer;
    var g = parse(block.code || '');
    function preview() {
      clearTimeout(timer);
      timer = setTimeout(function () {
        view.textContent = '';
        view.appendChild(el('pre', {}, [el('code', { className: 'language-mermaid', textContent: block.code })]));
      }, 350);
    }
    function changed() { block.code = write(g); onChange(); preview(); }
    function names() { return g.nodes.map(function (n, i) { return [n.id, (i + 1) + '. ' + n.text]; }); }
    function draw() {
      form.textContent = '';
      form.appendChild(el('div', { className: 'scf-row' }, [select([['TD', 'Top to bottom'], ['LR', 'Left to right']], g.dir, function (v) { g.dir = v; changed(); })]));
      form.appendChild(el('strong', { textContent: 'Shapes' }));
      g.nodes.forEach(function (n, i) {
        var text = input(n.text, 'Text inside the shape', function (v) { n.text = v; changed(); });
        text.onchange = draw; // refresh the names in the connection lists
        form.appendChild(el('div', { className: 'scf-row' }, [el('span', { textContent: (i + 1) + '.' }),
          select(Object.keys(SHAPES).map(function (k) { return [k, SHAPES[k][0]]; }), n.shape, function (v) { n.shape = v; changed(); }), text,
          button('✕', function () {
            g.nodes.splice(i, 1);
            g.edges = g.edges.filter(function (e) { return e.from !== n.id && e.to !== n.id; });
            changed(); draw();
          })]));
      });
      form.appendChild(button('+ Add shape', function () {
        var k = 1; while (g.nodes.some(function (n) { return n.id === 'N' + k; })) k++;
        var last = g.nodes[g.nodes.length - 1];
        g.nodes.push({ id: 'N' + k, shape: 'box', text: 'New step' });
        if (last) g.edges.push({ from: last.id, to: 'N' + k, label: '' });
        changed(); draw();
      }));
      form.appendChild(el('strong', { textContent: 'Arrows' }));
      g.edges.forEach(function (e, i) {
        form.appendChild(el('div', { className: 'scf-row' }, [
          select(names(), e.from, function (v) { e.from = v; changed(); }), el('span', { textContent: '→' }),
          select(names(), e.to, function (v) { e.to = v; changed(); }),
          input(e.label, 'Arrow text (Yes / No)', function (v) { e.label = v; changed(); }),
          button('✕', function () { g.edges.splice(i, 1); changed(); draw(); })]));
      });
      form.appendChild(button('+ Add arrow', function () {
        if (!g.nodes.length) return;
        g.edges.push({ from: g.nodes[0].id, to: g.nodes[g.nodes.length - 1].id, label: '' });
        changed(); draw();
      }));
    }
    if (g) {
      if (!block.code) block.code = write(g);
      draw();
    } else {
      var ta = el('textarea', { value: block.code, rows: 8, dir: 'ltr' });
      ta.style.cssText = 'width:100%;font-family:monospace';
      ta.oninput = function () { block.code = ta.value; onChange(); preview(); };
      form.append(el('p', { textContent: 'This diagram was written by hand, so it is edited as text.' }), ta);
    }
    box.append(form, view);
    preview();
    return box;
  }

  document.head.appendChild(el('style', { textContent: '.scf-row{display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin:6px 0}' +
    '.scf strong{display:block;margin-top:10px}.scf select,.scf input,.scf button{padding:5px 8px;border:1px solid #ccc;border-radius:4px;background:#fff;color:#111;font:inherit;font-size:12px}' +
    '.scf input{flex:1;min-width:140px}.scf button{cursor:pointer}.scf-view{margin-top:12px;background:#fff;color:#111;border:1px dashed #ccc;border-radius:6px;padding:8px;min-height:80px;overflow:auto}' }));
  return { build: build };
})();
