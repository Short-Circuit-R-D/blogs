<form id="sc-toggle-form" method="post" action="status_toggle.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"></form>
  </main>
</div>
<div class="admin-toast" id="adminToast" role="status" aria-live="polite" hidden></div>
<script src="assets/jszip.min.js"></script>
<script src="assets/pdfmake.min.js"></script>
<script src="assets/vfs_fonts.min.js"></script>
<script src="assets/datatables.min.js"></script>
<script src="assets/admin.js?v=<?= (int)@filemtime(__DIR__ . '/assets/admin.js') ?>"></script>
</body>
</html>
