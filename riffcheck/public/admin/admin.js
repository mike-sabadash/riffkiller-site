/* Admin: marks this browser as the owner's (visits not counted on the landing), chunked upload of the response video. */
try { localStorage.setItem('rc_internal', '1'); } catch (e) { /* private mode */ }
(function () {
  var box = document.getElementById('respUpload');
  if (!box) return;
  var input = document.getElementById('respFile'), bar = document.getElementById('respBar'), msg = document.getElementById('respMsg');
  var order = box.dataset.order, csrf = box.dataset.csrf;
  function call(op, q, body, raw) {
    return fetch('/admin/upload.php?order=' + order + '&op=' + op + (q || ''), {
      method: raw ? 'PUT' : 'POST', headers: { 'X-CSRF': csrf, 'Content-Type': raw ? 'application/octet-stream' : 'application/json' },
      body: raw || JSON.stringify(body || {}), credentials: 'same-origin'
    }).then(function (r) { return r.json().then(function (d) { if (!r.ok) throw d; return d; }); });
  }
  input.addEventListener('change', function () {
    var f = input.files[0]; if (!f) return;
    input.disabled = true; msg.textContent = 'Uploading…';
    call('begin', '', { size: f.size, type: f.type }).then(function (d) {
      var asset = d.assetId, chunk = d.chunk;
      function next(off, tries) {
        if (off >= f.size) {
          msg.textContent = 'Checking the video…';
          return call('finish', '&asset=' + asset).then(function (r) {
            if (r.status === 'VALID') { msg.textContent = 'Uploaded. Reloading…'; location.reload(); }
            else { msg.textContent = r.error || 'The video could not be used.'; input.disabled = false; }
          });
        }
        return call('chunk', '&asset=' + asset + '&offset=' + off, null, f.slice(off, Math.min(f.size, off + chunk))).then(function (r) {
          bar.style.width = (100 * r.received / f.size).toFixed(1) + '%';
          return next(r.received, 0);
        }).catch(function (e) {
          if (tries < 4) return new Promise(function (ok) { setTimeout(ok, 2000 * (tries + 1)); }).then(function () { return next(off, tries + 1); });
          throw e;
        });
      }
      return next(0, 0);
    }).catch(function (e) { msg.textContent = (e && e.error) || 'Upload failed. Try again.'; input.disabled = false; });
  });
})();
