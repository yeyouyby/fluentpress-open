// Dedicated local SQLite copy only. Enable anonymous AJAX comments, block external HTTP,
// intercept wp_mail, and use an empty rate-limit window. The test deletes its own post.
// FP_WP_ROOT=/path/to/wordpress FP_URL=http://127.0.0.1:8888/ node tests/comments.mjs
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { setTimeout as wait } from 'node:timers/promises';
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import binary from '@sparticuz/chromium';

assert.match(process.env.FP_URL || '', /^http:\/\/127\.0\.0\.1:\d+\/?$/);
const origin = new URL(process.env.FP_URL).origin;
const run = randomBytes(8).toString('hex');
const helper = fileURLToPath(new URL('fixtures/comments.php', import.meta.url));
function fixture(operation, ...args) {
  return execFileSync(process.env.FP_PHP || 'php', [helper, operation, run, ...args], { encoding: 'utf8' });
}

const errors = [];
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || await binary.executablePath(),
  args: [...binary.args.filter(arg => arg !== '--single-process'), '--disable-gpu'],
});
let site;

async function reader(width) {
  const p = await browser.newPage({
    viewport: { width, height: width === 390 ? 844 : 900 },
    hasTouch: width === 390, isMobile: width === 390, serviceWorkers: 'block',
  });
  p.setDefaultTimeout(12000);
  p.on('pageerror', e => errors.push(e.message));
  await p.route('**/*', r => new URL(r.request().url()).origin === origin ? r.continue() : r.abort());
  assert.equal((await p.goto(site.url)).status(), 200);
  return p;
}

async function ajax(page, button, action) {
  const [res] = await Promise.all([
    page.waitForResponse(r => r.request().method() === 'POST'
      && new URL(r.url()).pathname.endsWith('/admin-ajax.php')
      && new URLSearchParams(r.request().postData()).get('action') === action),
    button.click(),
  ]);
  assert.equal(res.status(), 200, action);
  const { code, data } = await res.json();
  assert.equal(code, 0, action);
  return data;
}

const star = (p, i) => p.locator('a.post-comment-star[data-coid="' + site.ids[i] + '"]');

async function verifyCounts(page, expected) {
  for (const [i, count] of expected.entries()) {
    assert.equal(await star(page, i).locator('.star_count').innerText(), count ? String(count) : '');
  }
}

async function privateComment(page, i) {
  const secret = page.locator('#secret_comment_checkbox');
  const label = page.locator('.secret_comment_label');
  const control = page.locator('.secret_comment_check .i-switch');
  assert.equal(await label.getAttribute('for'), 'secret_comment_checkbox');
  assert.equal(await secret.isChecked(), false);
  for (const [target, state] of [[label, true], [control, false], [control, true], [label, false], [label, true]]) {
    if (i) await target.tap();
    else await target.click();
    assert.equal(await secret.isChecked(), state);
    assert.equal(await secret.getAttribute('aria-checked'), String(state));
  }
  const content = 'Private ' + run + '-' + i;
  await page.fill('#author', 'Reader ' + i);
  await page.fill('#mail', 'reader-' + run + '-' + i + '@example.invalid');
  await page.fill('#comment', content);
  const { id, status, secret: privateFlag } = await ajax(page, page.locator('#comment_form #submit'), 'hfc_comment');
  assert.equal(status, 'approved');
  assert.equal(privateFlag, true);
  await page.locator('#comment-' + id).waitFor();
  await page.reload();
  assert.ok((await page.locator('#comment-' + id).innerText()).includes(content));
  return { id, content };
}

try {
  site = JSON.parse(fixture('seed'));
  assert.equal(new URL(site.url).origin, origin);
  const desktop = await reader(1440);
  const first = await privateComment(desktop, 0);
  const lastSubmission = Date.now();
  const mobile = await reader(390);
  assert.ok(!(await mobile.content()).includes(first.content));
  console.log('PASS desktop private comment, label, switch and fresh guest');
  await verifyCounts(desktop, [0, 7, 2, 3, 0]);
  for (const [index, count, page] of [[0, 1, desktop], [1, 8, mobile], [3, 4, desktop]]) {
    if (index) await wait(4200); // Three-second transient plus WordPress's integer-second boundary.
    const result = await ajax(page, star(page, index), 'hfc_comment_like');
    assert.equal(result.count, count);
    assert.equal(await star(page, index).locator('.star_count').innerText(), String(count));
  }
  const expected = [1, 8, 2, 4, 0];
  for (const page of [desktop, mobile]) {
    await page.reload();
    await verifyCounts(page, expected);
  }
  console.log('PASS likes for missing, legacy, current, mixed and zero metadata');
  await wait(Math.max(0, lastSubmission + (Math.max(15, site.interval) + 1) * 1000 - Date.now()));
  const second = await privateComment(mobile, 1);
  const guest = await reader(1440);
  const html = await guest.content();
  await verifyCounts(guest, expected);
  const rows = JSON.parse(fixture('read', String(site.post)));
  for (const { id, content } of [first, second]) {
    assert.equal(rows[id][2], true);
    assert.ok(!html.includes(content));
  }
  assert.deepEqual(site.ids.map(id => rows[id].slice(0, 2)), [
    [null, '1'], ['7', '8'], [null, '2'], ['21', '4'], ['10', '0'],
  ]);
  assert.deepEqual(errors, []);
  console.log('PASS mobile private comment, database flags and counts, independent guest');
} finally {
  await browser.close();
  if (site) fixture('remove', String(site.post));
}
