/* Renders .sc-math (KaTeX) and ```mermaid blocks wherever they appear, including live previews. */
(function () {
  'use strict';
  var libs = {}, svgCache = {}, n = 0;
  function load(src) {
    return libs[src] || (libs[src] = new Promise(function (ok, fail) {
      var s = document.createElement('script'); s.src = src; s.onload = ok;
      s.onerror = function () { delete libs[src]; fail(); };
      document.head.appendChild(s);
    }));
  }
  var KATEX = 'https://cdnjs.cloudflare.com/ajax/libs/KaTeX/0.16.11/';
  function math(el) {
    el.setAttribute('data-done', '1');
    if (!document.getElementById('katex-css')) {
      var l = document.createElement('link'); l.id = 'katex-css'; l.rel = 'stylesheet'; l.href = KATEX + 'katex.min.css';
      document.head.appendChild(l);
    }
    load(KATEX + 'katex.min.js').then(function () {
      // a middle dot inside \text{} is an error in KaTeX, so move it out as \cdot
      var tex = el.textContent.replace(/\\text\{([^{}]*)\}/g, function (m, t) {
        return '\\text{' + t.split('·').join('}{\\cdot}\\text{') + '}';
      });
      window.katex.render(tex, el, { displayMode: el.classList.contains('sc-math-block'), throwOnError: false });
    });
  }
  function diagram(code) {
    code.setAttribute('data-done', '1');
    var pre = code.parentNode, src = code.textContent, box = document.createElement('div');
    box.className = 'sc-mermaid'; box.dir = 'ltr'; box.style.cssText = 'text-align:center;overflow-x:auto;margin:16px 0';
    if (svgCache[src]) { box.innerHTML = svgCache[src]; pre.replaceWith(box); return; }
    load('https://cdn.jsdelivr.net/npm/mermaid@11.4.1/dist/mermaid.min.js').then(function () {
      window.mermaid.initialize({ startOnLoad: false, securityLevel: 'strict', suppressErrorRendering: true });
      return window.mermaid.render('sc-mmd-' + (++n), src);
    }).then(function (r) {
      box.innerHTML = svgCache[src] = r.svg;
      if (pre.isConnected) pre.replaceWith(box);
    }).catch(function () { pre.title = 'Mermaid: check the diagram syntax'; }); // source stays visible
  }
  function scan() {
    document.querySelectorAll('.sc-math:not([data-done])').forEach(math);
    document.querySelectorAll('pre > code.language-mermaid:not([data-done])').forEach(diagram);
  }
  new MutationObserver(scan).observe(document.documentElement, { childList: true, subtree: true });
  scan();
})();
