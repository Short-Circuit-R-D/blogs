<div class="footer">
  <div class="footer-inner">
    <img src="https://shortcircuit.company/assets/img/logo-dark.svg" alt="Short Circuit Company" style="height:22px;width:auto;opacity:.85;">
    <p>© <?= date('Y') ?> Short Circuit Company — Lighting Standards Reference</p>
    <p><a href="contact">Contact Us</a></p>
  </div>
</div>
<?php
if (!function_exists('seoMarketingBodyHtml')) {
    require_once __DIR__ . '/../includes/seo.php';
}
echo seoMarketingBodyHtml();
?>
<script src="assets/js/site.js?v=<?= (int)@filemtime(__DIR__ . '/assets/js/site.js') ?>"></script>
<script src="assets/js/sc-rich.js?v=<?= (int)@filemtime(__DIR__ . '/assets/js/sc-rich.js') ?>"></script>
</body>
</html>
