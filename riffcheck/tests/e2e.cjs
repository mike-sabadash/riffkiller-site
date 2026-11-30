// Riff Check end-to-end: a customer on an iPhone orders, pays (test checkout), the owner delivers in the admin.
// Usage: BASE=http://127.0.0.1:8099 ADMIN_PW=... VIDEO=/path/take.mp4 OUT=/tmp/shots node riffcheck/tests/e2e.cjs
const { chromium, devices } = require(process.env.PW || 'playwright-core');
const fs = require('fs');
const BASE = process.env.BASE || 'http://127.0.0.1:8099';
const OUT = process.env.OUT || '/tmp/rc-shots';
fs.mkdirSync(OUT, { recursive: true });
const shot = (p, n, full = false) => p.screenshot({ path: `${OUT}/${n}.png`, fullPage: full });
const must = (c, m) => { if (!c) throw new Error('FAILED: ' + m); console.log('  ✓ ' + m); };

(async () => {
  const b = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN });
  const phone = await b.newContext({ ...devices['iPhone 13'] });
  const p = await phone.newPage();
  const errors = [];
  p.on('pageerror', e => errors.push(e.message));
  p.on('console', m => { if (m.type() === 'error' && !/favicon|sample\.mp4|mike\.jpg|404/.test(m.text())) errors.push(m.text()); });

  await p.goto(BASE + '/?utm_source=instagram', { waitUntil: 'networkidle' });
  await shot(p, '01-phone-hero');
  await shot(p, '02-phone-full', true);
  must(await p.locator('#slots b').textContent().then(t => /slots? left/.test(t)), 'real slot count shown');
  must(await p.locator('.riff').count() >= 3, 'catalog riffs listed');

  await p.click('.hero [data-cta=hero]');
  await p.locator('#bands').screenshot({ path: `${OUT}/02-phone-band-cards.png` });
  const band = p.getByRole('button', { name: 'Jimi Hendrix', exact: true });
  await band.click();
  must(await band.getAttribute('aria-pressed') === 'true', 'band card indicates selection');
  await band.locator('img').evaluate(img => img.decode());
  must(await p.locator('.riff:visible').first().textContent().then(t => t.includes('Jimi Hendrix')), 'band card filters the riff list');
  await p.locator('#bands').screenshot({ path: `${OUT}/02-phone-band-selected.png` });
  await p.locator('[data-next]').first().click();
  must(await p.locator('[data-err=riffId]').textContent() !== '', 'step 1 asks to choose a riff');
  await p.locator('.riff:visible').nth(1).click();
  await p.locator('.step[data-step="1"] [data-next]').click();
  await p.fill('#fName', 'John');
  await p.fill('#fEmail', 'john@example.com');
  await p.fill('#fProblem', 'My palm muting sounds messy and I rush the end of the riff.');
  await p.locator('.step[data-step="2"] [data-next]').click();
  await p.click('#pick');
  must(await p.locator('[data-err=consent]').textContent() !== '', 'upload blocked until consent');
  for (const n of ['own', 'format', 'privacy']) await p.check(`input[name="consent.${n}"]`);
  await shot(p, '03-phone-video-step');
  await p.setInputFiles('#fileInput', process.env.VIDEO);
  await p.waitForSelector('#fileBox.file--ok', { timeout: 60000 });
  must(/Uploaded and checked/.test(await p.locator('#fileMeta').textContent()), 'video uploaded and validated by server');
  await shot(p, '04-phone-uploaded');
  await p.click('#toReview');
  await p.waitForSelector('.step[data-step="4"]:not([hidden])');
  await shot(p, '05-phone-review');
  must(/Pay \$29/.test(await p.locator('#submitBtn').textContent()), 'pay button shows server price');
  must(await p.locator('#discountBtn').count() === 0, 'only one price: no $5 button');
  await p.click('#submitBtn');
  await p.waitForURL(/\/pay\/mock\.php/);
  await shot(p, '06-phone-test-checkout');
  await p.click('button[value=pay]');
  await p.waitForURL(/order\.html\?t=.*paid=1/);
  await p.waitForSelector('h1.checkout__title');
  must(/on its way/.test(await p.locator('h1').textContent()), 'confirmation page: "Your Riff Check is on its way."');
  await shot(p, '07-phone-confirmed');
  const orderUrl = p.url().replace('&paid=1', '');

  // Owner
  const desk = await b.newContext({ viewport: { width: 1360, height: 900 } });
  const a = await desk.newPage();
  await a.goto(BASE + '/admin/');
  await a.fill('#pw', 'wrong-password');
  await a.click('button');
  must(/Wrong password/.test(await a.content()), 'admin refuses a wrong password');
  await a.fill('#pw', process.env.ADMIN_PW);
  await a.click('button');
  await a.waitForSelector('.adm-table');
  await shot(a, '08-admin-orders');
  await a.click('.adm-table a');
  await a.waitForSelector('.adm-card video');
  await a.click('button:has-text("Reviewing")');
  await a.waitForSelector('#respFile');
  await a.setInputFiles('#respFile', process.env.VIDEO);
  await a.waitForSelector('button:has-text("Deliver to customer")', { timeout: 60000 });
  await shot(a, '09-admin-order', true);
  a.on('dialog', d => d.accept());
  await a.click('button:has-text("Deliver to customer")');
  await a.waitForSelector('text=Delivered.');
  must(true, 'owner uploaded the response and delivered');
  const outbox = await desk.newPage();
  await outbox.goto(BASE + '/admin/?p=outbox');
  must(/Your Riff Check is ready/.test(await outbox.content()), 'delivery email recorded');
  await outbox.goto(BASE + '/admin/?p=stats');
  await shot(outbox, '10-admin-stats');

  // Customer gets the video
  await p.goto(orderUrl, { waitUntil: 'networkidle' });
  must(/ready/.test(await p.locator('h1').textContent()), 'customer sees "Your Riff Check is ready"');
  const vsrc = await p.locator('.player video').getAttribute('src');
  const vr = await p.request.get(BASE + vsrc, { headers: { Range: 'bytes=0-99' } });
  must(vr.status() === 206, 'video streams with Range (iPhone Safari)');
  await shot(p, '11-phone-delivered');
  const leak = await p.request.get(BASE + '/admin/media.php?asset=1');
  must(leak.status() === 403, 'customer video is not reachable without the admin session');

  // Russian
  await p.goto(BASE + '/?lang=ru', { waitUntil: 'networkidle' });
  must((await p.locator('h1').textContent()).includes('видеоразбор'), 'Russian version via ?lang=ru');
  must((await p.locator('.riff__meta').first().textContent()).includes('Основной рифф'), 'dynamic riff list translated');
  await shot(p, '12-phone-ru', true);
  await p.goto(BASE + '/', { waitUntil: 'networkidle' });
  must((await p.locator('h1').textContent()).includes('видеоразбор'), 'language choice remembered');
  // The header language menu was removed in PR #127 (owner to confirm); switch via the link if there is one, else via ?lang=en.
  if (await p.locator('[data-lang-switch], .top__menu-panel a[lang="en"]').count()) await p.locator('[data-lang-switch], .top__menu-panel a[lang="en"]').first().click({ force: true });
  else await p.goto(BASE + '/?lang=en');
  await p.waitForLoadState('networkidle');
  must((await p.locator('h1').textContent()).includes('My video review.'), 'switch back to English');

  // Desktop look
  const d = await desk.newPage();
  await d.goto(BASE + '/', { waitUntil: 'networkidle' });
  await d.waitForTimeout(3200);
  await shot(d, '13-desktop-hero');
  await shot(d, '14-desktop-full', true);

  // Pay now, upload the video later (phone)
  const lp = await phone.newPage();
  await lp.goto(BASE + '/', { waitUntil: 'networkidle' });
  await lp.evaluate(() => sessionStorage.clear());
  await lp.goto(BASE + '/#order', { waitUntil: 'networkidle' });
  await lp.locator('.riff:visible').nth(2).click();
  await lp.locator('.step[data-step="1"] [data-next]').click();
  await lp.fill('#fName', 'Lee');
  await lp.fill('#fEmail', 'lee@example.com');
  await lp.fill('#fProblem', 'I want feedback but have not recorded yet.');
  await lp.locator('.step[data-step="2"] [data-next]').click();
  for (const n of ['own', 'format', 'privacy']) await lp.check(`input[name="consent.${n}"]`);
  await lp.click('#payLater');
  await lp.waitForSelector('.step[data-step="4"]:not([hidden])');
  must(/after paying/.test(await lp.locator('#summary').textContent()), 'review says the video comes after paying');
  await shot(lp, '15-phone-pay-later-review');
  await lp.click('#submitBtn');
  await lp.waitForURL(/\/pay\/mock\.php/);
  await lp.click('button[value=pay]');
  await lp.waitForURL(/order\.html\?t=.*paid=1/);
  await lp.waitForSelector('#pickVid');
  must(/now send your video/.test(await lp.locator('h1').textContent()), 'after paying: upload step on the order page');
  await shot(lp, '16-phone-upload-after-pay');
  await lp.setInputFiles('#vid', process.env.VIDEO);
  await lp.waitForFunction(() => /on its way|in progress/i.test(document.querySelector('h1').textContent), null, { timeout: 60000 });
  must(/Expected by/.test(await lp.locator('.checkout__summary').textContent()), 'after the upload: due date shown');
  await shot(lp, '17-phone-video-after-pay');

  must(errors.length === 0, 'no JavaScript errors' + (errors.length ? ': ' + errors.join(' | ') : ''));
  await b.close();
  console.log('E2E passed');
})().catch(e => { console.error(e.message); process.exit(1); });
