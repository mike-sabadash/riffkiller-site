/* Order status / confirmation / delivery page. The order is found by its secret link only. */
(function () {
  'use strict';
  var app = document.getElementById('app');
  var T = window.T || function (s, v) { if (v) Object.keys(v).forEach(function (k) { s = s.split('{' + k + '}').join(v[k]); }); return s; };
  var LOC = window.RC_LANG === 'ru' ? 'ru-RU' : 'en-US';
  var q = new URLSearchParams(location.search);
  var token = q.get('t') || '';
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function day(iso) { return iso ? new Date(iso).toLocaleDateString(LOC, { weekday: 'long', month: 'long', day: 'numeric' }) : ''; }
  var IH = (function () { try { return localStorage.getItem('rc_internal') === '1' ? { 'X-RC-Internal': '1' } : {}; } catch (e) { return {}; } })();
  function post(body) {
    return fetch('/api/order.php', { method: 'POST', headers: Object.assign({ 'Content-Type': 'application/json' }, IH), body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (d) { if (!r.ok) throw d; return d; }); });
  }
  var brand = '<a class="checkout__brand" translate="no" href="/">Riff <span>Check</span></a>';

  if (!/^[a-f0-9]{48}$/.test(token)) { app.innerHTML = brand + '<h1 class="checkout__title">Order not found</h1><p>Open the link from your email to see your order.</p>'; return; }

  function load() {
    return fetch('/api/order.php?t=' + token).then(function (r) { return r.json().then(function (d) { if (!r.ok) throw d; return d; }); });
  }

  // Returning from a card payment page: confirm with the provider from the server, then show the result.
  var first = (q.get('return') || q.get('paid')) ? post({ action: 'check', token: token }) : load();
  first.then(render).catch(function (d) {
    app.innerHTML = brand + '<h1 class="checkout__title">Order not found</h1><p>' + esc((d && d.error) || 'Check the link in your email.') + '</p>';
  });

  var pollTimer = null;
  function render(o) {
    var title, body = '', s = o.stage;
    var steps = [['Order placed', true], ['Payment confirmed', !!o.paidAt], ['Mike is reviewing your riff', o.production !== 'NOT_STARTED' && o.production !== 'READY_FOR_REVIEW' && !!o.paidAt],
      ['Feedback delivered', s === 'delivered']];
    var nowIdx = s === 'delivered' ? 3 : (o.paidAt ? (steps[2][1] ? 2 : 1) : 0);
    var timeline = '<ol class="status-steps">' + steps.map(function (st, i) {
      return '<li class="' + (i < nowIdx || (i === nowIdx && s === 'delivered') ? 'is-done' : (i === nowIdx ? 'is-now' : '')) + '">' + esc(st[0]) + '</li>';
    }).join('') + '</ol>';
    var summary = '<dl class="checkout__summary"><div><dt>Order</dt><dd>' + esc(o.number) + '</dd></div><div><dt>Riff</dt><dd>' + esc(o.riff) + '</dd></div>'
      + '<div><dt>Email</dt><dd>' + esc(o.email) + '</dd></div>'
      + (o.paidAt ? '<div><dt>Payment</dt><dd>' + esc(o.amount) + ' — ' + esc(T('confirmed')) + (o.testMode ? ' ' + esc(T('(test)')) : '') + '</dd></div>' : '')
      + (o.dueAt && s !== 'delivered' ? '<div><dt>Expected by</dt><dd>' + esc(day(o.dueAt)) + '</dd></div>' : '') + '</dl>';
    var keep = '<p class="fine">' + esc(T('Keep this page\'s link — it\'s how you get back to your order.')) + ' ' + (o.paidAt ? esc(T('It was also sent to {email}.', { email: o.email })) : '') + '</p>';

    switch (s) {
      case 'in_progress':
        title = q.get('paid') || q.get('return') ? 'Your Riff Check is on its way.' : 'Your Riff Check is in progress';
        body = (q.get('paid') || q.get('return') ? '<p>' + esc(T('Thanks, {name}. Your payment is confirmed and your video is with me. I\'ll record your personal feedback and email you when it\'s ready.', { name: o.name })) + '</p>' : '<p>Your payment is confirmed and your video is in my queue.</p>') + summary + timeline + keep;
        break;
      case 'awaiting_payment':
        title = o.type === 'custom' ? 'Good news — I can check this riff' : 'Complete your payment';
        body = (o.ownerMessage ? '<p class="notice">' + esc(o.ownerMessage) + '</p>' : '')
          + (q.get('payment') === 'failed' ? '<p class="notice notice--err">The payment didn\'t go through. Nothing was charged — you can try again.</p>' : '')
          + (q.get('return') ? '<p class="notice">Waiting for the payment confirmation… This page updates by itself.</p>' : '')
          + summary + '<p>' + esc(T('Price:')) + ' <strong>' + esc(o.amount) + '</strong></p>' + methodPicker(o) + '<div class="checkout__actions"><button class="btn" id="pay">' + esc(T('Pay {price}', { price: o.amount })) + '</button></div><p class="err" id="payErr"></p>' + keep;
        break;
      case 'awaiting_approval':
        title = 'Your request is with me';
        body = '<p>' + esc(T('Thanks, {name}. I\'ll look at your riff and reply by email, usually within two business days. You won\'t be charged unless you accept.', { name: o.name })) + '</p>'
          + (o.ownerMessage ? '<div class="notice"><strong>My question:</strong><br>' + esc(o.ownerMessage) + '</div>' + replyBox() : '') + summary + keep;
        break;
      case 'needs_clarification':
        title = 'I need one thing from you';
        body = (o.ownerMessage ? '<div class="notice">' + esc(o.ownerMessage) + '</div>' : '') + replyBox()
          + '<p class="fine">If I asked for a new video, keep it to 1 minute or less and paste a link in your answer (Google Drive, Dropbox or an unlisted YouTube video).</p>' + summary + timeline;
        break;
      case 'delivered':
        title = 'Your Riff Check is ready';
        body = '<p>' + esc(T('Here\'s your personal feedback, {name}.', { name: o.name })) + '</p>'
          + '<div class="player"><video controls playsinline preload="metadata" src="' + esc(o.response.url) + '"></video></div>'
          + (o.response.message ? '<p class="notice">' + esc(o.response.message) + '</p>' : '')
          + '<div class="checkout__actions"><a class="btn btn--ghost" href="' + esc(o.response.download) + '">Download the video</a><a class="btn" href="/#order">Send your next riff</a></div>' + summary;
        break;
      case 'upload_video':
        title = 'Payment confirmed — now send your video';
        body = '<p>' + esc(T('Thanks, {name}. Record the riff once or twice — up to 1 minute, both hands in the frame, the guitar clearly audible — and upload it here within {days} days.', { name: o.name, days: o.videoDays || 7 })) + '</p>'
          + uploader() + '<p class="fine">' + esc(T('Your Riff Check arrives within 3 business days after your video reaches me.')) + '</p>' + summary + keep;
        break;
      case 'needs_video':
        title = 'Your video needs another try';
        body = '<p class="notice notice--warn">' + esc((o.video && o.video.error) || 'The video could not be used.') + '</p>'
          + (o.canReplaceVideo && o.paidAt ? '<p>Please record it again and upload the new take here.</p>' + uploader() : '<p>Please record it again and paste a link below (Google Drive, Dropbox or an unlisted YouTube video).</p>' + replyBox()) + summary;
        break;
      case 'ready_to_submit':
        title = 'Almost there';
        body = '<p>Your video is uploaded. Finish your order on the form.</p><a class="btn" href="/#order">Back to the form</a>';
        break;
      case 'declined':
        title = 'About your request';
        body = '<p>I can\'t take this riff, sorry.' + (o.ownerMessage ? '</p><p class="notice">' + esc(o.ownerMessage) : '') + '</p><p>Nothing was charged. You\'re welcome to <a href="/#order">pick a riff from my list</a>.</p>';
        break;
      case 'refunded':
        title = 'This order was refunded';
        body = '<p>Your payment was returned. Refunds usually reach your card within 5–10 business days.</p>' + summary;
        break;
      default:
        title = 'Order ' + esc(o.number);
        body = summary;
    }
    app.innerHTML = brand + (o.testMode ? '<p class="checkout__mode">Test mode — no money is charged</p>' : '') + '<h1 class="checkout__title">' + esc(T(title)) + '</h1>' + body;
    wire(o);
    clearTimeout(pollTimer);
    if (s === 'awaiting_payment' && q.get('return')) pollTimer = setTimeout(function () { post({ action: 'check', token: token }).then(render); }, 8000);
  }

  function methodPicker(o) {
    var m = o.paymentMethods || [];
    if (m.length < 2) return '';
    return '<fieldset class="methods" id="methods"><legend class="label" style="margin-bottom:8px">Pay with</legend>' + m.map(function (x, i) {
      return '<label class="method"><input type="radio" name="method" value="' + esc(x.id) + '"' + (i ? '' : ' checked') + '> <span>' + esc(x.label) + '</span></label>';
    }).join('') + '</fieldset>';
  }
  function uploader() {
    return '<div class="field"><input type="file" id="vid" accept="video/*" hidden><button class="btn" id="pickVid" type="button">Choose video</button></div>'
      + '<p class="fine" id="vidState" aria-live="polite"></p><p class="err" id="vidErr"></p>';
  }
  // Chunked upload, same API as the order form (the server checks the file by its content).
  function uploadFile(file, done) {
    var st = document.getElementById('vidState'), er = document.getElementById('vidErr');
    er.textContent = '';
    if (file.size > 200 * 1048576) { er.textContent = T('The limit is 200 MB — trim the video to the riff or record at 1080p.'); done(); return; }
    var base = '/api/upload.php?t=' + token;
    function j(r) { return r.json().then(function (d) { if (!r.ok) throw d; return d; }); }
    st.textContent = T('Uploading… {p}%', { p: 0 });
    fetch(base + '&op=begin', { method: 'POST', headers: Object.assign({ 'Content-Type': 'application/json' }, IH), body: JSON.stringify({ size: file.size, type: file.type || '' }) }).then(j).then(function (b) {
      var off = 0, size = b.chunk || 8388608;
      function next() {
        if (off >= file.size) return fetch(base + '&op=finish&asset=' + b.assetId, { method: 'POST', headers: Object.assign({ 'Content-Type': 'application/json' }, IH), body: '{}' }).then(j);
        var end = Math.min(file.size, off + size);
        return fetch(base + '&op=chunk&asset=' + b.assetId + '&offset=' + off, { method: 'PUT', body: file.slice(off, end) }).then(j).then(function (r) {
          off = r.received; st.textContent = T('Uploading… {p}%', { p: Math.floor(100 * off / file.size) }); return next();
        });
      }
      return next();
    }).then(function (d) {
      if (d.status === 'VALID') { st.textContent = T('Uploaded and checked.'); load().then(render); }
      else { st.textContent = ''; er.textContent = d.error || T('This video could not be used. Please choose another one.'); done(); }
    }).catch(function (d) { st.textContent = ''; er.textContent = (d && d.error) || T('The upload stopped. Check your connection and try again.'); done(); });
  }
  function replyBox() {
    return '<div class="field"><label for="reply">Your answer</label><textarea id="reply" maxlength="500"></textarea></div><button class="btn btn--ghost" id="sendReply">Send answer</button><p class="err" id="replyErr"></p>';
  }
  function wire(o) {
    var pick = document.getElementById('pickVid'), vid = document.getElementById('vid');
    if (pick && vid) {
      pick.addEventListener('click', function () { vid.click(); });
      vid.addEventListener('change', function () { if (!vid.files[0]) return; pick.disabled = true; uploadFile(vid.files[0], function () { pick.disabled = false; vid.value = ''; }); });
    }
    var pay = document.getElementById('pay');
    if (pay) pay.addEventListener('click', function () {
      pay.disabled = true;
      var m = document.querySelector('input[name=method]:checked');
      post({ action: 'pay', token: token, method: m ? m.value : null }).then(function (d) { location.href = d.url; })
        .catch(function (d) { pay.disabled = false; document.getElementById('payErr').textContent = d.error === 'full' ? 'This week\'s slots just filled up. Leave your email on the main page to hear when one opens.' : (d.error || 'Something went wrong. Try again.'); });
    });
    var send = document.getElementById('sendReply');
    if (send) send.addEventListener('click', function () {
      send.disabled = true;
      post({ action: 'reply', token: token, text: document.getElementById('reply').value }).then(function () {
        send.outerHTML = '<p class="notice notice--ok">Sent. I\'ll get back to you by email.</p>';
      }).catch(function (d) { send.disabled = false; document.getElementById('replyErr').textContent = d.error || 'Could not send. Try again.'; });
    });
  }
})();
