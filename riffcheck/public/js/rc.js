/* Riff Check landing + order form. Plain JS, no build step. The server re-checks everything. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var KEY = 'rc_draft_v1';
  var T = window.T || function (s, v) { if (v) Object.keys(v).forEach(function (k) { s = s.split('{' + k + '}').join(v[k]); }); return s; };
  var LOC = window.RC_LANG === 'ru' ? 'ru-RU' : 'en-US';
  var state = { type: 'catalog', step: 1, token: null, number: null, asset: null, uploaded: false, config: null, method: null, file: null, later: false };

  var promo = $('[data-promo-start][data-promo-end]');
  if (promo) {
    var now = Date.now();
    if (now >= Date.parse(promo.dataset.promoStart) && now < Date.parse(promo.dataset.promoEnd)) {
      fetch('/api/promo.php', { cache: 'no-store' }).then(function (r) {
        if (!r.ok) throw new Error('Promo flag unavailable');
        return r.json();
      }).then(function (flag) { promo.hidden = flag.enabled !== true; }).catch(function () { promo.hidden = true; });
    }
  }

  // ---- small helpers ------------------------------------------------------
  // Owner / agent visits are not counted: open the site once with ?me=1 (?me=0 undoes it); the admin sets it too.
  var INTERNAL = (function () {
    try {
      if (/[?&]me=1\b/.test(location.search)) localStorage.setItem('rc_internal', '1');
      if (/[?&]me=0\b/.test(location.search)) localStorage.removeItem('rc_internal');
      return localStorage.getItem('rc_internal') === '1';
    } catch (e) { return false; }
  })();
  function api(url, body, method) {
    var h = body ? { 'Content-Type': 'application/json' } : {};
    if (INTERNAL) h['X-RC-Internal'] = '1';
    return fetch(url, {
      method: method || (body ? 'POST' : 'GET'),
      headers: h,
      body: body ? JSON.stringify(body) : undefined
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) { d.__status = r.status; if (!r.ok) throw d; return d; });
    });
  }
  function utm() {
    var q = new URLSearchParams(location.search), out = {};
    ['source', 'medium', 'campaign'].forEach(function (k) {
      var v = q.get('utm_' + k) || sessionStorage.getItem('rc_utm_' + k) || '';
      if (q.get('utm_' + k)) sessionStorage.setItem('rc_utm_' + k, v);
      out[k] = v;
    });
    if (!out.source && /instagram/i.test(navigator.userAgent)) out.source = 'instagram';
    if (!out.source && /FBAN|FBAV/i.test(navigator.userAgent)) out.source = 'facebook';
    return out;
  }
  var source = utm().source;
  function track(name) {
    if (INTERNAL) return;
    try {
      var body = JSON.stringify({ action: 'event', name: name, source: source });
      if (navigator.sendBeacon) navigator.sendBeacon('/api/misc.php', new Blob([body], { type: 'application/json' }));
      else fetch('/api/misc.php', { method: 'POST', body: body, headers: { 'Content-Type': 'application/json' }, keepalive: true });
    } catch (e) { /* counting must never break the page */ }
  }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fmtMB(b) { return (b / 1048576).toFixed(b > 104857600 ? 0 : 1) + ' MB'; }
  function fmtDur(s) { s = Math.round(s); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); }
  function save() {
    try {
      sessionStorage.setItem(KEY, JSON.stringify({
        type: state.type, token: state.token, number: state.number, uploaded: state.uploaded, later: state.later,
        riffId: ($('input[name=riffId]:checked') || {}).value || '',
        f: formValues()
      }));
    } catch (e) { /* private mode */ }
  }
  function formValues() {
    var f = {};
    $$('#orderForm input[name], #orderForm textarea[name]').forEach(function (el) {
      if (el.type === 'checkbox') f[el.name] = el.checked; else if (el.type !== 'radio') f[el.name] = el.value;
    });
    return f;
  }

  // ---- header, CTA, counters ---------------------------------------------
  var top = $('#top');
  window.addEventListener('scroll', function () { top.classList.toggle('is-scrolled', window.scrollY > 8); }, { passive: true });
  track('landing_viewed');
  $$('[data-cta]').forEach(function (a) { a.addEventListener('click', function () { track('cta_clicked'); }); });

  // Real photo / sample appear only once Mike has uploaded them.
  var photo = $('#authorPhoto');
  if (photo) { photo.onload = function () { photo.hidden = false; }; if (photo.complete && photo.naturalWidth) photo.hidden = false; }
  fetch('/media/sample.mp4', { method: 'HEAD' }).then(function (r) { if (r.ok) $('#sampleSlot').hidden = false; }).catch(function () {});
  var sv = $('#sampleSlot video'); if (sv) sv.addEventListener('play', function () { track('sample_played'); }, { once: true });

  // ---- config --------------------------------------------------------------
  api('/api/config.php').then(function (c) {
    state.config = c;
    $$('[data-price]').forEach(function (el) { el.textContent = c.price; });
    $$('[data-days]').forEach(function (el) { el.textContent = c.turnaroundDays; });
    $$('[data-maxmb]').forEach(function (el) { el.textContent = c.maxUploadMb; });
    if (c.testMode) $('#testBanner').hidden = false;
    var slots = $('#slots');
    if (!c.accepting) slots.textContent = 'I\'m not taking new orders right now.';
    else if (c.open) slots.innerHTML = '<b>' + esc(T(c.slotsLeft === 1 ? '{n} slot left' : '{n} slots left', { n: c.slotsLeft })) + '</b> ' + esc(T('this week'));
    else slots.textContent = T('This week\'s slots are taken. Next opening: {d}.', { d: new Date(c.nextOpen + 'T12:00:00Z').toLocaleDateString(LOC, { weekday: 'long', month: 'short', day: 'numeric' }) });
    renderRiffs(c.riffs);
    renderMethods(c.paymentMethods || []);
    restore();
    if (!c.accepting) showFull(false);
    else if (!c.open && !state.token) showFull(true);
  }).catch(function () {
    $('#slots').textContent = '';
    $('#orderBox').insertAdjacentHTML('afterbegin', '<p class="notice notice--err">The order form could not load. Check your connection and refresh the page.</p>');
  });

  function showFull(customOpen) {
    var c = state.config, box = $('#fullBox');
    var when = new Date(c.nextOpen + 'T12:00:00Z').toLocaleDateString(LOC, { weekday: 'long', month: 'long', day: 'numeric' });
    box.innerHTML = '<p class="notice notice--warn">' + esc(c.accepting ? T('This week\'s Riff Check slots are all taken. New slots open on {d}.', { d: when }) : T('I\'m not taking new orders right now.')) + '</p>'
      + '<p>Leave your email and I\'ll tell you when you can send your riff.</p>'
      + '<form id="waitForm"><input type="email" required placeholder="you@example.com" aria-label="Email" autocomplete="email"><button class="btn" type="submit">' + esc(T('Notify me')) + '</button></form><p class="err" id="waitErr"></p>'
      + (customOpen ? '<p class="fine">Custom riff requests are still open — they don\'t use a slot until I accept them. <a href="#" id="customAnyway">Send a custom request</a></p>' : '');
    box.hidden = false;
    $('#orderForm').hidden = true;
    $('#waitForm').addEventListener('submit', function (e) {
      e.preventDefault();
      var email = $('#waitForm input').value.trim();
      api('/api/misc.php', { action: 'waitlist', email: email }).then(function () {
        box.innerHTML = '<p class="notice notice--ok">Thanks — I\'ll email you when a slot opens.</p>';
      }).catch(function (d) { $('#waitErr').textContent = d.error || 'Something went wrong. Try again.'; });
    });
    var ca = $('#customAnyway');
    if (ca) ca.addEventListener('click', function (e) { e.preventDefault(); box.hidden = true; $('#orderForm').hidden = false; setType('custom'); $$('.seg button')[0].disabled = true; });
  }

  // Riffs grouped by band, in the catalog's order; bands with fewer than 3 riffs go to "More classics".
  function renderRiffs(riffs) {
    var list = $('#riffList'), bands = $('#bands'), rail = $('#catalogRail');
    if (!riffs.length) { rail.hidden = true; list.insertAdjacentHTML('beforeend', '<p class="notice">The list is being updated. Send a custom request for now.</p>'); return; }
    var count = {}, order = [];
    riffs.forEach(function (r) { if (!count[r.artist]) { count[r.artist] = 0; order.push(r.artist); } count[r.artist]++; });
    var group = function (r) { return count[r.artist] >= 3 ? r.artist : 'More classics'; };
    var groups = [];
    order.forEach(function (a) { var g = count[a] >= 3 ? a : 'More classics'; if (groups.indexOf(g) < 0) groups.push(g); });
    if (groups.indexOf('More classics') >= 0) { groups.splice(groups.indexOf('More classics'), 1); groups.push('More classics'); }
    var covers = new Map([
      ['Led Zeppelin', '/img/bands/led-zeppelin.jpg'],
      ['Deep Purple', '/img/bands/deep-purple.jpg'],
      ['Black Sabbath', '/img/bands/black-sabbath.jpg'],
      ['The Rolling Stones', '/img/bands/rolling-stones.jpg'],
      ['AC/DC', '/img/bands/ac-dc.jpg'],
      ['Jimi Hendrix', '/img/bands/jimi-hendrix.jpg']
    ]);
    groups.forEach(function (g, i) {
      var src = covers.get(g) || '/img/take-1.webp';
      bands.insertAdjacentHTML('beforeend',
        '<button type="button" class="band" aria-pressed="' + (i === 0) + '" data-group="' + esc(g) + '">'
        + '<img class="band__cover" src="' + src + '" width="480" height="270" alt="" loading="lazy" decoding="async">'
        + '<span class="band__name">' + esc(T(g)) + '</span></button>');
    });
    riffs.forEach(function (r) {
      var other = group(r) === 'More classics';
      list.insertAdjacentHTML('beforeend',
        '<label class="riff" data-group="' + esc(group(r)) + '"' + (group(r) === groups[0] ? '' : ' hidden') + '><input type="radio" name="riffId" value="' + r.id + '">'
        + '<span class="riff__title">' + esc(other ? r.artist + ' — ' + r.title : r.title) + '</span>'
        + '<span class="riff__meta">' + esc(other ? T(r.section || 'Main riff') : r.artist + ' · ' + T(r.section || 'Main riff')) + '</span>'
        + (r.difficulty ? '<span class="riff__lvl">' + esc(T(r.difficulty)) + '</span>' : '') + '</label>');
    });
    bands.addEventListener('click', function (e) {
      var b = e.target.closest('.band'); if (!b) return;
      if (b.getAttribute('aria-pressed') === 'true') return;
      var headerBottom = top.getBoundingClientRect().bottom;
      var offset = $('#catalog').getBoundingClientRect().top - headerBottom;
      if (getComputedStyle(rail).position === 'sticky' && offset < -1) {
        window.scrollBy({ top: offset, behavior: 'instant' });
      }
      $$('.band', bands).forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); });
      $$('.riff', list).forEach(function (l) { l.hidden = l.dataset.group !== b.dataset.group; });
    });
    list.addEventListener('change', function () { clearErr('riffId'); track('riff_selected'); save(); });
    initCatalogScroll(bands, rail);
  }

  function initCatalogScroll(bands, rail) {
    var arrows = $$('.bands__arrow', rail);
    function updateArrows() {
      arrows[0].disabled = bands.scrollLeft <= 1;
      arrows[1].disabled = bands.scrollLeft + bands.clientWidth >= bands.scrollWidth - 1;
    }
    arrows.forEach(function (button, i) {
      button.addEventListener('click', function () {
        var motion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        bands.scrollBy({ left: bands.clientWidth * (i === 0 ? -.85 : .85), behavior: motion ? 'instant' : 'smooth' });
      });
    });
    bands.addEventListener('scroll', updateArrows, { passive: true });
    new ResizeObserver(updateArrows).observe(bands);
  }
  function showGroupOf(input) {
    var g = input.closest('.riff').dataset.group;
    $$('.band').forEach(function (x) { x.setAttribute('aria-pressed', String(x.dataset.group === g)); });
    $$('.riff').forEach(function (l) { l.hidden = l.dataset.group !== g; });
  }

  function renderMethods(methods) {
    var box = $('#methods');
    state.method = methods.length ? methods[0].id : null;
    if (methods.length < 2) return;
    var notes = { lava: 'Visa, Mastercard and more', usdt_trc20: 'Crypto, Tron network', mock: 'Simulated' };
    methods.forEach(function (m, i) {
      box.insertAdjacentHTML('beforeend', '<label class="method"><input type="radio" name="method" value="' + esc(m.id) + '"' + (i === 0 ? ' checked' : '') + '> <span>' + esc(m.label) + '</span><small>' + esc(notes[m.id] || '') + '</small></label>');
    });
    box.hidden = false;
    box.addEventListener('change', function (e) { state.method = e.target.value; });
  }

  // ---- steps ---------------------------------------------------------------
  function setType(t) {
    state.type = t;
    $$('.seg button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.type === t)); });
    $$('[data-when]').forEach(function (el) { el.hidden = el.dataset.when !== t; });
    save();
  }
  $$('.seg button').forEach(function (b) { b.addEventListener('click', function () { if (!state.token) setType(b.dataset.type); }); });

  function go(n) {
    state.step = n;
    $$('.step').forEach(function (s) { s.hidden = +s.dataset.step !== n; });
    $$('#progress li').forEach(function (li) {
      var p = +li.dataset.p;
      li.className = p < n ? 'is-done' : (p === n ? 'is-now' : '');
      if (p === n) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current');
    });
    if (n === 4) renderSummary();
    var box = $('#orderBox');
    if (box.getBoundingClientRect().top < 0) box.scrollIntoView({ behavior: 'smooth', block: 'start' });
    var first = $('.step[data-step="' + n + '"] h3'); if (first) { first.setAttribute('tabindex', '-1'); first.focus({ preventScroll: true }); }
    if (n === 1 && !state.started) { state.started = true; }
  }

  function setErr(name, msg) {
    var p = $('[data-err="' + name + '"]'); if (p) p.textContent = msg || '';
    var el = $('[name="' + name + '"]'); if (el && el.classList) el.classList.toggle('is-invalid', !!msg);
  }
  function clearErr(name) { setErr(name, ''); }
  $$('#orderForm input, #orderForm textarea').forEach(function (el) {
    el.addEventListener('input', function () { clearErr(el.name); save(); });
  });
  $$('#consents input').forEach(function (el) {
    el.addEventListener('change', function () { if ($$('#consents input:checked').length === 3) clearErr('consent'); });
  });
  var prob = $('#fProblem');
  prob.addEventListener('input', function () { $('#pCount').textContent = prob.value.length; });

  function validate(step) {
    var ok = true, v = formValues();
    function need(name, cond, msg) { if (!cond) { setErr(name, msg); ok = false; } else clearErr(name); }
    if (step === 1) {
      if (state.type === 'catalog') need('riffId', !!$('input[name=riffId]:checked'), 'Choose a riff from the list.');
      else {
        need('custom.artist', v['custom.artist'].trim(), 'Enter the artist.');
        need('custom.title', v['custom.title'].trim(), 'Enter the song.');
        need('custom.reference_url', /\S+\.\S+/.test(v['custom.reference_url']), 'Add a link to the original recording or a video.');
      }
    }
    if (step === 2) {
      need('name', v.name.trim(), 'Enter your first name.');
      need('email', /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v.email.trim()), 'Enter a valid email address.');
      need('problem', v.problem.trim().length >= 10, 'Tell me a little about what is not working (at least a few words).');
    }
    if (step === 3) {
      var all = v['consent.own'] && v['consent.format'] && v['consent.privacy'];
      need('consent', all, 'Please confirm all three points.');
    }
    if (!ok) { var bad = $('.is-invalid, .err:not(:empty)'); if (bad) bad.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    return ok;
  }

  $$('[data-next]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!validate(state.step)) return;
      if (state.step === 1) track('order_started');
      if (state.step === 2) track('details_entered');
      go(state.step + 1); save();
    });
  });
  $$('[data-back]').forEach(function (b) { b.addEventListener('click', function () { go(state.step - 1); }); });

  // ---- order creation (right before the upload, after consent) ------------
  function payload() {
    var v = formValues();
    return {
      action: 'create', type: state.type, riffId: +(($('input[name=riffId]:checked') || {}).value || 0),
      custom: { artist: v['custom.artist'], title: v['custom.title'], section: v['custom.section'], reference_url: v['custom.reference_url'], timecode: v['custom.timecode'] },
      name: v.name, email: v.email, problem: v.problem, website: v.website, lang: window.RC_LANG || 'en',
      consent: { own: v['consent.own'], format: v['consent.format'], privacy: v['consent.privacy'] }, marketing: !!v.marketing,
      utm: utm()
    };
  }
  function ensureOrder() {
    if (state.token) return Promise.resolve();
    return api('/api/order.php', payload()).then(function (d) {
      state.token = d.token; state.number = d.number; save();
      $$('.seg button').forEach(function (b) { b.disabled = true; });
    }).catch(function (d) {
      if (d.error === 'full') { showFull(true); throw d; }
      if (d.fields) {
        Object.keys(d.fields).forEach(function (k) { setErr(k, d.fields[k]); });
        var stepOf = { riffId: 1, 'custom.artist': 1, 'custom.title': 1, 'custom.reference_url': 1, name: 2, email: 2, problem: 2 };
        var first = Object.keys(d.fields).map(function (k) { return stepOf[k] || 3; }).sort()[0];
        if (first < 3) go(first);
      }
      throw d;
    });
  }

  // ---- upload: resumable chunks with retry --------------------------------
  var fileInput = $('#fileInput'), drop = $('#drop');
  $('#pick').addEventListener('click', function () { if (validate(3)) fileInput.click(); });
  $('#replace').addEventListener('click', function () { if (validate(3)) fileInput.click(); });
  fileInput.addEventListener('change', function () { if (fileInput.files[0]) startUpload(fileInput.files[0]); fileInput.value = ''; });
  ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('is-over'); }); });
  ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.remove('is-over'); }); });
  drop.addEventListener('drop', function (e) { var f = e.dataTransfer.files[0]; if (f && validate(3)) startUpload(f); });
  $('#retry').addEventListener('click', function () { if (state.file) resume(); });

  function uiFile(name, meta, pct, kind) {
    $('#drop').hidden = true; $('#fileBox').hidden = false;
    $('#fileName').textContent = name; $('#fileMeta').innerHTML = meta;
    $('#fileBar').style.width = (pct || 0) + '%';
    $('#fileBox').className = 'file' + (kind ? ' file--' + kind : '');
  }
  function uploadErr(msg) { $('#uploadErr').textContent = msg ? T(msg) : ''; }

  function startUpload(file) {
    uploadErr(''); $('#toReview').disabled = true; state.uploaded = false; save();
    var max = (state.config ? state.config.maxUploadMb : 200) * 1048576;
    if (file.size > max) { uploadErr(T('This file is {size}. The limit is {max} — trim the video to the riff or record at 1080p.', { size: fmtMB(file.size), max: fmtMB(max) })); return; }
    if (file.type && !/^video\//.test(file.type)) { uploadErr('That doesn\'t look like a video. Please choose an MP4, MOV or WebM file.'); return; }
    state.file = file;
    uiFile(file.name, fmtMB(file.size) + ' — ' + T('checking…'), 0);
    // A quick local length check saves an upload; the server checks again.
    var url = URL.createObjectURL(file), v = document.createElement('video');
    var proceed = function () { URL.revokeObjectURL(url); begin(file); };
    v.preload = 'metadata'; v.muted = true;
    v.onloadedmetadata = function () {
      var maxDuration = state.config && state.config.maxDurationSeconds || 60;
      if (isFinite(v.duration) && v.duration > maxDuration) { URL.revokeObjectURL(url); uiFile(file.name, fmtMB(file.size) + ' — ' + fmtDur(v.duration), 0, 'bad'); uploadErr('Please keep your video to 1 minute or less — just the riff.'); return; }
      proceed();
    };
    v.onerror = proceed;   // some formats can't be previewed in the browser; the server decides
    setTimeout(function () { if (v.readyState === 0) { v.onloadedmetadata = v.onerror = null; proceed(); } }, 2500);
    v.src = url;
  }

  function begin(file) {
    ensureOrder().then(function () {
      return api('/api/upload.php?t=' + state.token + '&op=begin', { size: file.size, type: file.type || '' });
    }).then(function (d) {
      state.asset = d.assetId; state.chunk = d.chunk; state.offset = 0; save();
      return sendFrom(0);
    }).catch(function (d) {
      if (d && d.error && d.error !== 'full') uploadErr(d.error);
      else if (!d || !d.error) uploadErr('Connection problem. Check your internet and press Retry.');
      $('#retry').hidden = !state.asset;
    });
  }

  function resume() {
    uploadErr(''); $('#retry').hidden = true;
    api('/api/upload.php?t=' + state.token + '&op=status&asset=' + state.asset).then(function (d) {
      if (d.status !== 'UPLOADING') return begin(state.file);
      return sendFrom(d.received);
    }).catch(function () { uploadErr('Still offline. Press Retry when you\'re connected.'); $('#retry').hidden = false; });
  }

  function sendFrom(offset) {
    var file = state.file, size = file.size, chunk = state.chunk || 8388608;
    return new Promise(function (resolve, reject) {
      var tries = 0;
      function next(off) {
        if (off >= size) return finish().then(resolve, reject);
        var end = Math.min(size, off + chunk);
        var xhr = new XMLHttpRequest();
        xhr.open('PUT', '/api/upload.php?t=' + state.token + '&op=chunk&asset=' + state.asset + '&offset=' + off);
        xhr.setRequestHeader('Content-Type', 'application/octet-stream');
        xhr.upload.onprogress = function (e) { var pct = Math.min(99, ((off + e.loaded) / size) * 100); uiFile(file.name, fmtMB(size) + ' — ' + T('uploading {p}%', { p: Math.floor(pct) }), pct); };
        xhr.onload = function () {
          var d = {}; try { d = JSON.parse(xhr.responseText); } catch (e) { /* ignore */ }
          if (xhr.status === 200) { tries = 0; next(d.received); }
          else if (xhr.status >= 500 && tries < 3) { tries++; setTimeout(function () { next(off); }, 1500 * tries); }
          else { uploadErr(d.error || 'Upload failed.'); $('#retry').hidden = false; reject(d); }
        };
        xhr.onerror = function () {
          if (tries < 4) { tries++; setTimeout(function () { next(off); }, 2000 * tries); return; }
          uploadErr('The connection dropped. Press Retry — the upload continues where it stopped.'); $('#retry').hidden = false; reject({});
        };
        xhr.send(file.slice(off, end));
      }
      next(offset);
    });
  }

  function finish() {
    uiFile(state.file.name, fmtMB(state.file.size) + ' — ' + T('checking the video…'), 100);
    return api('/api/upload.php?t=' + state.token + '&op=finish&asset=' + state.asset, {}).then(function (d) {
      if (d.status === 'VALID') {
        state.uploaded = true; save();
        uiFile(state.file.name, '<span class="ok">' + esc(T('Uploaded and checked')) + '</span> — ' + fmtDur(d.duration) + ', ' + fmtMB(state.file.size), 100, 'ok');
        $('#toReview').disabled = false;
      } else {
        uiFile(state.file.name, fmtMB(state.file.size), 100, 'bad');
        uploadErr(d.error || 'This video could not be used. Please choose another one.');
      }
    });
  }

  // ---- review & submit ---------------------------------------------------
  function riffLabel() {
    if (state.type === 'custom') { var v = formValues(); return v['custom.artist'] + ' — ' + v['custom.title'] + (v['custom.section'] ? ' (' + v['custom.section'] + ')' : ''); }
    var r = $('input[name=riffId]:checked'); return r ? r.parentNode.querySelector('.riff__title').textContent + ' (' + r.parentNode.querySelector('.riff__meta').textContent + ')' : '';
  }
  function renderSummary() {
    var v = formValues(), c = state.config || { price: '$49', turnaroundDays: 3 };
    var rows = [['Riff', riffLabel()], ['Name', v.name], ['Email', v.email], ['Your note', v.problem], ['Video', state.uploaded ? (state.file ? state.file.name : 'uploaded') : 'You\'ll upload it after paying, within 7 days'],
      ['Price', state.type === 'custom' ? 'After I review your request' : c.price], ['Delivery', state.uploaded ? T('Within {n} business days of payment', { n: c.turnaroundDays }) : T('Within {n} business days after your video arrives', { n: c.turnaroundDays })]];
    $('#summary').innerHTML = rows.map(function (r) { return '<div><dt>' + esc(T(r[0])) + '</dt><dd>' + esc(T(r[1])) + '</dd></div>'; }).join('');
    var btn = $('#submitBtn');
    if (state.type === 'custom') {
      btn.textContent = T('Request a Riff Check'); $('#methods').hidden = true;
      $('#fine').textContent = T('No payment now. I\'ll reply by email, usually within two business days.');
    } else {
      btn.textContent = T('Pay {price}', { price: c.price });
      $('#methods').hidden = $$('#methods input').length < 2;
      $('#fine').textContent = T(c.testMode ? 'Test mode — no money will be charged.' : 'You\'ll pay on a secure payment page. Full refund if I can\'t review your video.');
    }
  }
  function submitCheckout() {
    var btn = this; $('#submitBtn').disabled = true; $('#submitErr').textContent = '';
    var label = btn.textContent; btn.textContent = T('One moment…');
    api('/api/order.php', { action: 'submit', token: state.token, method: state.method, publish: !!formValues().publish, videoLater: !state.uploaded && state.later }).then(function (d) {
      try { localStorage.setItem('rc_last_order', state.token); } catch (e) { /* ignore */ }
      sessionStorage.removeItem(KEY);
      location.href = d.url;
    }).catch(function (d) {
      $('#submitBtn').disabled = false; btn.textContent = label;
      if (d.error === 'full') { showFull(true); return; }
      $('#submitErr').textContent = d.error || 'Something went wrong. Your order is saved — try again in a moment.';
    });
  }
  $('#submitBtn').addEventListener('click', submitCheckout);
  // Pay before the video (catalog only): the order is created now, the upload link comes by email.
  var later = $('#payLater');
  if (later) later.addEventListener('click', function () {
    if (!validate(3)) return;
    later.disabled = true;
    ensureOrder().then(function () { state.later = true; save(); track('video_later'); go(4); })
      .catch(function () { /* errors are shown by ensureOrder */ }).then(function () { later.disabled = false; });
  });

  // ---- restore a draft after a reload --------------------------------------
  function restore() {
    var d; try { d = JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch (e) { d = null; }
    if (!d) return;
    setType(d.type || 'catalog');
    Object.keys(d.f || {}).forEach(function (k) {
      var el = $('#orderForm [name="' + k + '"]'); if (!el) return;
      if (el.type === 'checkbox') el.checked = !!d.f[k]; else el.value = d.f[k];
    });
    if (d.riffId) { var r = $('input[name=riffId][value="' + d.riffId + '"]'); if (r) { r.checked = true; showGroupOf(r); } }
    $('#pCount').textContent = prob.value.length;
    if (d.token) {
      state.token = d.token; state.number = d.number; state.later = !!d.later;
      $$('.seg button').forEach(function (b) { b.disabled = true; });
      api('/api/order.php?t=' + d.token).then(function (o) {
        if (o.commercial !== 'DRAFT') { sessionStorage.removeItem(KEY); location.href = '/order.html?t=' + d.token; return; }
        if (o.upload === 'VALID') {
          state.uploaded = true; state.file = { name: 'Your video', size: 0 };
          uiFile(T('Your video'), '<span class="ok">' + esc(T('Uploaded and checked')) + '</span>' + (o.video && o.video.duration ? ' — ' + fmtDur(o.video.duration) : ''), 100, 'ok');
          $('#toReview').disabled = false;
        }
        go(3);
      }).catch(function () { sessionStorage.removeItem(KEY); state.token = null; });
    }
  }
})();

;document.addEventListener("DOMContentLoaded", function () { var link = document.querySelector(".back-to-hero"), hero = document.getElementById("hero"); if (!link || !hero) return; if (document.documentElement.lang === "ru") link.setAttribute("aria-label", "Наверх"); link.addEventListener("click", function(e) { e.preventDefault(); window.scrollTo({top:0, behavior:window.matchMedia("(prefers-reduced-motion: reduce)").matches ? "instant" : "smooth"}); }); function sync() { link.hidden = hero.getBoundingClientRect().bottom > 64; } window.addEventListener("scroll", sync, {passive:true}); window.addEventListener("resize", sync); sync(); });

;document.addEventListener("DOMContentLoaded", function () {
  var accents = Array.from(document.querySelectorAll(".section__title em"));
  if (!accents.length || !window.CSS || !CSS.supports("background-clip", "text") && !CSS.supports("-webkit-background-clip", "text")) return;
  var pending = false;
  function update() {
    pending = false;
    var height = window.innerHeight || document.documentElement.clientHeight;
    accents.forEach(function (el) {
      var rect = el.getBoundingClientRect();
      var p = Math.max(0, Math.min(1, (height - rect.top) / (height * 0.67)));
      p = p * p * (3 - 2 * p);
      el.style.setProperty("--accent-progress", (p * 100).toFixed(2) + "%");
      el.classList.add("accent-reveal");
    });
  }
  function schedule() { if (!pending) { pending = true; window.requestAnimationFrame(update); } }
  window.addEventListener("scroll", schedule, {passive:true});
  window.addEventListener("resize", schedule);
  update();
});

;document.addEventListener("DOMContentLoaded", function () { var step = document.querySelector('.step[data-step="1"]'), nav = step && step.querySelector(".nav"), rail = step && step.querySelector(".catalog__rail"); if (!nav || !rail) return; var pending = false; function sync() { pending = false; var r = rail.getBoundingClientRect(), header = document.querySelector(".top"), top = header ? header.getBoundingClientRect().bottom : 0; nav.classList.toggle("rc-nav-sticky", !step.hidden && rail.getClientRects().length > 0 && r.top <= Math.max(top + 1, window.innerHeight * 0.55) && step.getBoundingClientRect().bottom > top + nav.offsetHeight); } function schedule() { if (!pending) { pending = true; requestAnimationFrame(sync); } } window.addEventListener("scroll", schedule, {passive:true}); window.addEventListener("resize", schedule); step.addEventListener("click", schedule); sync(); });

document.addEventListener("DOMContentLoaded", function () {
  document.querySelectorAll(".faq details").forEach(function (details) {
    var summary = details.querySelector("summary"), p = details.querySelector("p");
    if (!summary || !p || !details.animate) return;
    var animation, target = details.open;
    summary.addEventListener("click", function (event) {
      if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
      event.preventDefault();
      var start = details.getBoundingClientRect().height, opacity = details.open ? Number(getComputedStyle(p).opacity) : 0;
      if (animation) animation.cancel();
      target = !target;
      details.open = true;
      details.style.overflow = "hidden";
      details.style.height = "";
      var end = target ? details.getBoundingClientRect().height : summary.getBoundingClientRect().height;
      var motion = details.animate([{height:start+"px"},{height:end+"px"}],{duration:320,easing:"cubic-bezier(.25,.8,.25,1)",fill:"both"});
      var fade = p.animate([{opacity:opacity},{opacity:target?1:0}],{duration:320,easing:"ease-in-out",fill:"both"});
      animation = {cancel:function(){motion.cancel();fade.cancel();}};
      details.classList.toggle("rc-faq-closing", !target);
      motion.onfinish = function () {
        details.open = target;
        details.classList.remove("rc-faq-closing");
        details.style.overflow = "";
        motion.cancel(); fade.cancel(); animation = null;
      };
    });
  });
});
