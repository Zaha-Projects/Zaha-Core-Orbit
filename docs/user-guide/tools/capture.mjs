// Screenshots for the Movement user guide (plan Revision 20). Run by run.sh inside the Playwright container:
//   node capture.mjs --list            every use case id, one per line
//   node capture.mjs --env UC-09       "<booking mode> <joining enabled>" for that use case
//   node capture.mjs UC-09             capture one use case (the database was just restored from the seeded snapshot)
// Output: /out/images/UC-xx/step-nn-<name>[-mobile].png and /out/log.jsonl (one line per screenshot, plus findings).
import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';
import { CASES } from './cases.mjs';

const BASE = process.env.BASE_URL ?? 'http://mvg-app:8000';
const OUT = process.env.OUT_DIR ?? '/out';
const FROZEN = new Date('2026-12-15T06:00:00Z'); // Tue 2026-12-15 09:00 Asia/Amman
const PASSWORD = 'Demo@2026';
export const USERS = {
  employee: 'employee@movement-demo.test', employee2: 'employee2@movement-demo.test', requester: 'requester@movement-demo.test',
  supervisor: 'supervisor@movement-demo.test', manager: 'manager@movement-demo.test', driver: 'driver@movement-demo.test',
  driver2: 'driver2@movement-demo.test', driver3: 'driver3@movement-demo.test', executive: 'executive@movement-demo.test', admin: 'admin@movement-demo.test',
};

const arg = process.argv[2];
if (arg === '--list') {
  console.log(Object.keys(CASES).filter((k) => !CASES[k].hidden).join('\n'));
  process.exit(0);
}
if (arg === '--env') {
  const c = CASES[process.argv[3]];
  console.log(`${c?.mode ?? 'auto_confirm'} ${c?.joining ?? 'true'}`);
  process.exit(0);
}
const ucId = arg;
const uc = CASES[ucId];
if (!uc) {
  console.error(`unknown use case ${ucId}`);
  process.exit(2);
}

// A case may write into another use case's folder (e.g. a second server setting for the same use case), continuing
// its step numbers from firstStep.
const dir = uc.dir ?? ucId;
fs.mkdirSync(path.join(OUT, 'images', dir), { recursive: true });
const logFile = path.join(OUT, 'log.jsonl');
const log = (entry) => fs.appendFileSync(logFile, JSON.stringify({ uc: dir, run: ucId, ...entry }) + '\n');

// CDN responses recorded at image build time (cdn.har), served by URL. Playwright's own HAR replay left some
// responses hanging, so the entries are read here and fulfilled directly.
const CDN = new Map();
for (const { request, response } of JSON.parse(fs.readFileSync('/tools/cdn.har', 'utf8')).log.entries) {
  const headers = {};
  for (const h of response.headers) {
    const name = h.name.toLowerCase();
    if (['content-type', 'location', 'access-control-allow-origin', 'cache-control'].includes(name)) headers[name] = h.value;
  }
  headers['access-control-allow-origin'] ??= '*';
  const c = response.content ?? {};
  const body = c.text === undefined ? Buffer.alloc(0) : Buffer.from(c.text, c.encoding === 'base64' ? 'base64' : 'utf8');
  CDN.set(request.url, { status: response.status, headers, body });
}

const browser = await chromium.launch();

/** A logged-in page for a demo user. mobile: 390 px wide. */
async function as(user, { mobile = false } = {}) {
  const context = await browser.newContext({
    baseURL: BASE,
    viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 900 },
    deviceScaleFactor: mobile ? 2 : 1,
    isMobile: mobile,
    hasTouch: mobile,
    locale: 'ar-JO',
    timezoneId: 'Asia/Amman',
  });
  // Playwright gives the most recently registered route priority, so the catch-all goes first: anything outside the
  // app is blocked, Google Maps embeds get a neutral placeholder (they cannot load offline; noted in the guide), and
  // the CDN files come from the HAR recorded at image build time. Nothing leaves the internal network.
  await context.route(/^https?:\/\/(?!mvg-app)/, (route) => route.abort());
  await context.route(/^https:\/\/(www\.|maps\.)?google\.[a-z.]+\/maps/, (route) => route.fulfill({
    contentType: 'text/html; charset=utf-8',
    body: '<html dir="rtl"><body style="margin:0;display:flex;align-items:center;justify-content:center;height:100vh;background:#e9eef2;font:15px sans-serif;color:#567">معاينة خرائط Google (لا تُحمَّل في بيئة التصوير)</body></html>',
  }));
  await context.route(/^https:\/\/(cdn\.jsdelivr\.net|cdnjs\.cloudflare\.com|fonts\.googleapis\.com|fonts\.gstatic\.com)\//, (route) => {
    const hit = CDN.get(route.request().url());
    if (!hit) return route.abort();
    return route.fulfill(hit);
  });
  // Phones only: the committed public/assets/theme/css/Style.min.css predates the mobile guard in Style.css (the
  // sidebar margin is never reset below 992 px, so RTL pages sit 230 px off-screen). The project's asset build
  // (npm run prod, mix.minify) regenerates it from Style.css; serve Style.css so phone shots show the built layout.
  // Recorded as a UI finding; application files are not changed.
  if (mobile) {
    await context.route(/\/assets\/theme\/css\/Style\.min\.css/, async (route) => {
      const response = await route.fetch({ url: route.request().url().replace('Style.min.css', 'Style.css') });
      return route.fulfill({ response });
    });
  }
  const page = await context.newPage();
  // Some pages keep a request open (notification polling), so navigations wait for the DOM, not the load event.
  const goto = page.goto.bind(page);
  page.goto = (url, options = {}) => goto(url, { waitUntil: 'domcontentloaded', ...options });
  await page.clock.setFixedTime(FROZEN);
  // Native confirm() dialogs: accepted, unless withConfirm() asked to record the message first.
  page.dialogMode = 'accept';
  page.lastDialog = null;
  page.on('dialog', async (d) => {
    page.lastDialog = d.message();
    if (page.dialogMode === 'record') await d.dismiss(); else await d.accept();
  });
  const consoleErrors = [];
  page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });
  page.on('response', (r) => { if (r.status() >= 500 && r.url().startsWith(BASE)) consoleErrors.push(`HTTP ${r.status()} ${r.url()}`); });
  page.on('requestfailed', (r) => { if (!/google\.[a-z.]+\/maps/.test(r.url())) consoleErrors.push(`failed ${r.url()}`); });
  page.consoleErrors = consoleErrors;
  page.user = user;
  page.mobile = mobile;
  await page.goto('/login');
  await page.fill('#email', USERS[user]);
  await page.fill('#password', PASSWORD);
  await Promise.all([page.waitForURL((u) => !u.pathname.startsWith('/login'), { waitUntil: 'domcontentloaded' }), page.locator('form[action$="/login"] button[type=submit]').click()]);
  return page;
}

async function settle(page) {
  await page.waitForLoadState('domcontentloaded').catch(() => {});
  await page.waitForLoadState('networkidle', { timeout: 4000 }).catch(() => {});
  await page.evaluate(() => document.fonts.ready).catch(() => {});
  await page.waitForTimeout(250);
}

/**
 * Annotate and save one step.
 * marks: [{ target: locator | selector, n?: number, box?: true }] → a numbered badge (and a highlight box) per target.
 * full: full-page screenshot; clip: a locator to crop to (with margin).
 */
let stepNo = 0;
async function shot(page, name, { marks = [], full = false, clip = null, note = '', again = false } = {}) {
  // again: the same step number as the previous shot (a mobile twin of a desktop step).
  if (!again) stepNo++;
  await settle(page);
  // An open date picker or a focused field would cover the page: close and blur them first.
  await page.evaluate(() => {
    document.querySelectorAll('.flatpickr-calendar.open').forEach((c) => c.classList.remove('open'));
    if (document.activeElement && document.activeElement !== document.body) document.activeElement.blur();
  }).catch(() => {});
  // Boxes are stored in document coordinates (or viewport coordinates for elements inside a fixed container, such as
  // the sidebar), because measuring the next mark may scroll the page.
  const boxes = [];
  const labels = {};
  for (const [i, m] of marks.entries()) {
    const loc = typeof m.target === 'string' ? page.locator(m.target).first() : m.target;
    await loc.scrollIntoViewIfNeeded().catch(() => {});
    const b = await loc.boundingBox().catch(() => null);
    if (!b) {
      log({ finding: 'annotation-target-missing', step: stepNo, name, target: String(m.target) });
      continue;
    }
    const where = await loc.evaluate((el) => {
      let fixed = false;
      for (let e = el; e && e !== document.body; e = e.parentElement) {
        if (getComputedStyle(e).position === 'fixed') { fixed = true; break; }
      }
      return { fixed, sx: window.scrollX, sy: window.scrollY };
    }).catch(() => ({ fixed: false, sx: 0, sy: 0 }));
    boxes.push({
      x: b.x + (where.fixed ? 0 : where.sx), y: b.y + (where.fixed ? 0 : where.sy), width: b.width, height: b.height,
      fixed: where.fixed, n: m.n ?? i + 1, box: m.box !== false,
    });
    // What the numbered element says (its label, button text or first line), for writing the guide text.
    labels[m.n ?? i + 1] = await loc.evaluate((el) => {
      const label = el.id ? document.querySelector(`label[for="${el.id}"]`)?.innerText : null;
      const text = (label || el.innerText || el.value || el.placeholder || el.getAttribute('aria-label') || '').trim();
      return text.replace(/\s+/g, ' ').slice(0, 160);
    }).catch(() => '');
  }
  if (boxes.length) {
    await page.evaluate(({ boxes, scrollTo }) => {
      for (const b of boxes) {
        const wrap = document.createElement('div');
        wrap.className = 'guide-mark';
        wrap.style.cssText = `position:${b.fixed ? 'fixed' : 'absolute'};left:${b.x - 4}px;top:${b.y - 4}px;width:${b.width + 8}px;height:${b.height + 8}px;z-index:2147483646;pointer-events:none;${b.box ? 'border:3px solid #e8590c;border-radius:6px;box-shadow:0 0 0 2px rgba(255,255,255,.8);' : ''}`;
        const badge = document.createElement('div');
        badge.textContent = b.n;
        // RTL page: the badge sits on the box's top-right corner, where a reader's eye starts. Kept inside the page
        // when the box touches its edge (e.g. sidebar items).
        const right = b.x + b.width + 18 > document.documentElement.clientWidth ? '2px' : '-14px';
        const top = b.y < 18 ? '2px' : '-14px';
        badge.style.cssText = `position:absolute;top:${top};right:${right};` + 'width:28px;height:28px;border-radius:50%;background:#e8590c;color:#fff;font:700 16px/28px Arial,sans-serif;text-align:center;box-shadow:0 1px 3px rgba(0,0,0,.4)';
        wrap.appendChild(badge);
        document.body.appendChild(wrap);
      }
      // Viewport shots: show all scrolling marks if they fit, otherwise start at the first one.
      if (scrollTo) {
        const flow = boxes.filter((b) => !b.fixed);
        if (flow.length) {
          const top = Math.min(...flow.map((b) => b.y)) - 40;
          const bottom = Math.max(...flow.map((b) => b.y + b.height)) + 20;
          const room = window.innerHeight;
          window.scrollTo(0, Math.max(0, bottom - top <= room ? top - (room - (bottom - top)) / 2 : top));
        }
      }
    }, { boxes, scrollTo: !full && !clip });
  }
  const file = `step-${String(stepNo).padStart(2, '0')}-${name}${page.mobile ? '-mobile' : ''}.png`;
  const rel = `images/${dir}/${file}`;
  const options = { path: path.join(OUT, rel), fullPage: full };
  if (clip) {
    const loc = typeof clip === 'string' ? page.locator(clip).first() : clip;
    const b = await loc.boundingBox();
    if (b) {
      const vp = page.viewportSize();
      options.clip = { x: Math.max(0, b.x - 16), y: Math.max(0, b.y - 16), width: Math.min(vp.width, b.width + 32), height: b.height + 32 };
      options.fullPage = true;
    }
  }
  await page.screenshot(options);
  await page.evaluate(() => document.querySelectorAll('.guide-mark').forEach((e) => e.remove()));
  await audit(page, rel);
  const texts = await page.evaluate(() => ({
    title: (document.querySelector('main h1, main h2, h1, h2')?.innerText ?? '').trim(),
    alerts: [...document.querySelectorAll('.alert, .invalid-feedback, [data-join-refusal]')]
      .filter((e) => e.offsetParent !== null && e.innerText.trim())
      .map((e) => e.innerText.trim().replace(/\s+/g, ' ').slice(0, 300)),
  })).catch(() => ({}));
  log({ step: stepNo, file: rel, user: page.user, mobile: page.mobile, mode: process.env.BOOKING_MODE, joining: process.env.JOINING, url: page.url().replace(BASE, ''), note, marks: boxes.map((b) => b.n), labels, ...texts });
  return rel;
}

/** Automatic findings: untranslated keys, Latin-only labels, horizontal overflow, console and server errors. */
async function audit(page, rel) {
  const result = await page.evaluate(() => {
    const text = document.body.innerText;
    const keys = [...new Set(text.match(/\b(movement|app|validation|auth)\.[a-z_]+(\.[a-z_]+)+\b/g) ?? [])];
    const overflow = document.documentElement.scrollWidth - window.innerWidth;
    const labels = [...document.querySelectorAll('button, a.btn, label, th, .nav-link, .badge, h1, h2, h3, h4, h5, .form-text, .alert')]
      .map((e) => e.innerText.trim()).filter((t) => t && /[A-Za-z]{3,}/.test(t) && !/[؀-ۿ]/.test(t) && !/^(MV|MT|DEMO|DL)-|@|https?:|CSV|PDF|Google|^English$|^AR$|^EN$/.test(t));
    return { keys, overflow, labels: [...new Set(labels)].slice(0, 15) };
  });
  if (result.keys.length) log({ finding: 'untranslated-key', file: rel, keys: result.keys });
  if (result.labels.length) log({ finding: 'latin-only-label', file: rel, labels: result.labels });
  if (result.overflow > 2) log({ finding: 'horizontal-overflow', file: rel, px: result.overflow });
  if (page.consoleErrors.length) log({ finding: 'console-or-server-error', file: rel, errors: page.consoleErrors.splice(0) });
}

/**
 * Run an action that navigates (click, form.submit()) and wait for the new document. waitForLoadState() alone would
 * resolve at once on the page that is already loaded.
 */
async function navigating(page, action) {
  const nav = page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 20000 }).catch(() => null);
  await action();
  await nav;
  await settle(page);
}

/** Submit a form via its button and wait for the next page. */
async function submit(page, button) {
  const loc = typeof button === 'string' ? page.locator(button).first() : button;
  await navigating(page, () => loc.click());
}

/** Accept a SweetAlert2 confirmation if one appears (shot first when asked). */
async function confirmDialog(page, shotName = null, marks = []) {
  const popup = page.locator('.swal2-popup');
  if (await popup.isVisible({ timeout: 1500 }).catch(() => false)) {
    if (shotName) await shot(page, shotName, { marks });
    await navigating(page, () => page.locator('.swal2-confirm').click());
    return true;
  }
  return false;
}

/**
 * A button guarded by a native confirm(): click once and dismiss to read the message, draw a replica of the browser's
 * dialog with that exact text and capture it, then click again and accept. Browser dialogs are not part of the page,
 * so the replica is labelled as such in the guide.
 */
async function withConfirm(page, button, name, { marks = [] } = {}) {
  const loc = typeof button === 'string' ? page.locator(button).first() : button;
  page.dialogMode = 'record';
  page.lastDialog = null;
  await loc.click();
  await page.waitForTimeout(400);
  page.dialogMode = 'accept';
  const message = page.lastDialog;
  if (message) {
    await page.evaluate((message) => {
      const veil = document.createElement('div');
      veil.className = 'guide-dialog';
      veil.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:2147483645;display:flex;align-items:flex-start;justify-content:center;padding-top:90px';
      const box = document.createElement('div');
      box.dir = 'rtl';
      box.style.cssText = 'background:#fff;border-radius:10px;min-width:380px;max-width:520px;padding:22px 24px 16px;box-shadow:0 10px 30px rgba(0,0,0,.3);font:15px Cairo,sans-serif;color:#222';
      const title = document.createElement('div');
      title.textContent = location.host + ' يقول';
      title.style.cssText = 'font-weight:700;margin-bottom:10px';
      const text = document.createElement('div');
      text.textContent = message;
      text.style.cssText = 'margin-bottom:18px;line-height:1.7;white-space:pre-wrap';
      const row = document.createElement('div');
      row.style.cssText = 'display:flex;gap:8px;justify-content:flex-start';
      for (const [label, css] of [['موافق', 'background:#0b57d0;color:#fff'], ['إلغاء', 'background:#fff;color:#0b57d0;border:1px solid #c4c7c5']]) {
        const b = document.createElement('span');
        b.textContent = label;
        b.style.cssText = css + ';padding:6px 18px;border-radius:18px;font-weight:600';
        row.appendChild(b);
      }
      box.append(title, text, row);
      veil.appendChild(box);
      document.body.appendChild(veil);
    }, message);
    await shot(page, name, { marks, note: 'confirm-replica: ' + message });
    await page.evaluate(() => document.querySelectorAll('.guide-dialog').forEach((e) => e.remove()));
  } else {
    log({ finding: 'no-confirm-dialog', name });
  }
  await navigating(page, () => loc.click());
  return message;
}

try {
  stepNo = (uc.firstStep ?? 1) - 1;
  await uc.run({ as, shot, submit, navigating, confirmDialog, withConfirm, settle, log, BASE });
} catch (e) {
  log({ finding: 'capture-error', error: String(e?.stack ?? e).slice(0, 2000) });
  console.error(e);
  process.exitCode = 1;
} finally {
  await browser.close();
}
