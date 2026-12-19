<?php
/**
 * "Import from PDF package" box for the article form.
 * Include inside the <form>, above the Title field:   include __DIR__ . '/partials_article_import.php';
 * Needs the Markdown editor on the same page (it reads its upload URL + CSRF token).
 */
?>
<style>
  .scimp{border:1.5px dashed var(--sc-border,#dcdcdc);border-radius:10px;padding:15px 18px;margin:0;background:var(--sc-surface,#f5f5f5);font-family:var(--font-body,'Poppins',sans-serif);transition:border-color .15s,background .15s}
  .scimp:hover,.scimp.over{border-color:var(--sc-red,#eb1b26);background:rgba(235,27,38,.04)}
  .scimp-row{display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between}
  .scimp-copy{display:flex;align-items:center;gap:12px;flex:1;min-width:220px}
  .scimp-icon{width:38px;height:38px;border-radius:9px;background:rgba(235,27,38,.12);color:var(--sc-red,#eb1b26);display:flex;align-items:center;justify-content:center;flex-shrink:0}
  .scimp strong{font-size:14px;display:block;color:var(--sc-text,#111)}
  .scimp .hint{font-size:12px;color:var(--sc-text-muted,#666);margin:2px 0 0;line-height:1.4}
  .scimp-btn{display:inline-flex;align-items:center;gap:7px;background:var(--sc-black,#000);color:#fff;border:0;border-radius:8px;padding:9px 16px;font:600 12px var(--font-body,sans-serif);text-transform:uppercase;letter-spacing:.05em;cursor:pointer;border-bottom:3px solid var(--sc-red,#eb1b26);transition:background .15s}
  .scimp-btn:hover{background:#222}
  .scimp-status{font-size:13px;margin:10px 0 0}
  .scimp-status:empty{display:none}
  .scimp-status.ok{color:#1a7f37}.scimp-status.warn{color:#9a6700}.scimp-status.err{color:var(--sc-dark-red,#a40e16)}
  body.dark .scimp{background:#1a1a1a;border-color:#333}
  body.dark .scimp:hover,body.dark .scimp.over{background:rgba(235,27,38,.1);border-color:var(--sc-red,#eb1b26)}
  body.dark .scimp-btn{background:#2a2a2a}
  body.dark .scimp-status.ok{color:#7be3a8}
  body.dark .scimp-status.warn{color:#fbd38d}
  body.dark .scimp-status.err{color:#ff9ba0}
</style>
<div class="scimp" data-scimport>
  <div class="scimp-row">
    <div class="scimp-copy">
      <span class="scimp-icon" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
      </span>
      <div>
        <strong>Import from PDF package (.zip) or Markdown (.md)</strong>
        <p class="hint">Drop your <code>pdf2md</code> zip here — title, summary, topic, category, body, and images fill in automatically.</p>
      </div>
    </div>
    <button type="button" class="scimp-btn" data-pick>Choose File</button>
  </div>
  <input type="file" accept=".zip,.md,.markdown" hidden>
  <p class="scimp-status" data-status role="status"></p>
</div>
<script src="assets/js/jszip.min.js" defer></script>
<script src="assets/js/sc-article-import.js?v=<?= (int)@filemtime(__DIR__ . '/assets/js/sc-article-import.js') ?>" defer></script>
