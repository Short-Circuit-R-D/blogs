/* Live cropper for <input type="file" data-crop="WIDTHxHEIGHT">. The file that gets uploaded is the crop. */
(function () {
  'use strict';
  var CDN = 'https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/';
  document.head.insertAdjacentHTML('beforeend', '<link rel="stylesheet" href="' + CDN + 'cropper.min.css">' +
    '<style>.sc-crop{margin:10px 0}.sc-crop img{display:block;max-width:100%}' +
    '.sc-crop .cropper-view-box{outline:3px dashed #eb1b26}.sc-crop.ok .cropper-view-box{outline-color:#22a447}' +
    '.sc-crop .cropper-line,.sc-crop .cropper-point{background:#eb1b26}.sc-crop.ok .cropper-line,.sc-crop.ok .cropper-point{background:#22a447}' +
    '.sc-crop p{font-size:12px;margin:6px 0 0}</style>');

  document.querySelectorAll('input[type=file][data-crop]').forEach(function (input) {
    var size = input.dataset.crop.split('x').map(Number), W = size[0], H = size[1];
    var box = document.createElement('div'), cropper, url, job = 0, busy = false;
    var label = input.closest('label') || input;
    label.after(box);

    input.addEventListener('change', function () {
      var file = input.files[0];
      job++; busy = false;
      if (cropper) { cropper.destroy(); cropper = null; }
      if (url) URL.revokeObjectURL(url);
      box.innerHTML = ''; box.className = '';
      if (!file || !/^image\/(jpeg|png|webp)$/.test(file.type)) return; // SVG is uploaded as it is
      if (!window.Cropper) { box.textContent = 'Cropper did not load; the whole image will be uploaded.'; return; }
      box.className = 'sc-crop';
      box.innerHTML = '<div><img alt="Crop preview"></div><p></p>';
      var img = box.querySelector('img'), info = box.querySelector('p');
      img.src = url = URL.createObjectURL(file);
      cropper = new window.Cropper(img, {
        aspectRatio: W / H, viewMode: 1, autoCropArea: 1, zoomable: false, rotatable: false, scalable: false,
        ready: apply, cropend: apply
      });

      function apply() {
        var d = cropper.getData(true), full = cropper.getImageData();
        var matched = d.width >= full.naturalWidth * 0.99 && d.height >= full.naturalHeight * 0.99;
        box.classList.toggle('ok', matched);
        info.textContent = (matched ? 'Matches the ideal shape. ' : 'Only the area inside the box will be uploaded. ') +
          'Ideal ' + W + '×' + H + ', selected ' + d.width + '×' + d.height + (d.width < W ? ' (smaller than ideal, may look soft).' : '.');
        var mine = ++job, width = Math.min(W, d.width);
        busy = true;
        cropper.getCroppedCanvas({ width: width, height: Math.round(width * H / W), imageSmoothingQuality: 'high' })
          .toBlob(function (blob) {
            if (mine !== job || !blob) return;
            var ext = blob.type === 'image/webp' ? 'webp' : 'png';
            var dt = new DataTransfer();
            dt.items.add(new File([blob], file.name.replace(/\.\w+$/, '') + '.' + ext, { type: blob.type }));
            input.files = dt.files; // does not fire "change" again
            busy = false;
          }, 'image/webp', 0.9);
      }
    });
    input.form.addEventListener('submit', function (e) {
      if (busy) { e.preventDefault(); alert('The crop is still being prepared. Try again in a second.'); }
    });
  });
})();
