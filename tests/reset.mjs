// Use a disposable, loopback-only SQLite WordPress installation, external HTTP
// blocked and pre_wp_mail short-circuited. FP_WP_ROOT and FP_URL must point to it.
// FP_PHP and CHROMIUM_PATH are optional. No mail or third-party services required.
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { setTimeout as wait } from 'node:timers/promises';
import { chromium } from 'playwright-core';
import binary from '@sparticuz/chromium';

if (!process.env.FP_WP_ROOT || !/^http:\/\/127\.0\.0\.1:\d+\/?$/.test(process.env.FP_URL || '')) {
  throw new Error('Use FP_WP_ROOT and FP_URL for an isolated local WordPress test site.');
}
const site = new URL(process.env.FP_URL);
const run = randomBytes(8).toString('hex');
const helper = fileURLToPath(new URL('fixtures/reset.php', import.meta.url));
// Never print reset URLs or passwords, including on a failed navigation or assertion.
function fixture(operation) {
  try {
    return execFileSync(process.env.FP_PHP || 'php', [helper, operation, run], {
      encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'],
    }).trim();
  } catch {
    throw new Error('Local subscriber fixture failed at ' + operation + '. Check the demo site settings.');
  }
}

const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || await binary.executablePath(),
  args: [...binary.args.filter(arg => arg !== '--single-process'), '--disable-gpu'],
  headless: true,
});
const login = 'fpreset' + run;

async function exercise(width, mode) {
  const label = width + ' ' + mode;
  const noJS = mode === 'no-js';
  const page = await browser.newPage({
    viewport: { width, height: 844 }, hasTouch: width < 768, isMobile: width < 768,
    javaScriptEnabled: !noJS, serviceWorkers: 'block',
  });
  page.setDefaultTimeout(9000);
  page.on('dialog', dialog => dialog.accept());
  let stage = 'start', strengthRequests = 0, pendingGenerate = false, errors = 0;
  page.on('pageerror', () => errors++);
  await page.route('**/*', async route => {
    const url = new URL(route.request().url());
    if (url.origin !== site.origin) return route.abort();
    if (/\/zxcvbn(?:\.min)?\.js$/.test(url.pathname)) {
      strengthRequests++;
      if (mode === 'blocked') return route.abort();
      if (mode === 'slow') await wait(1200);
    }
    if (mode === 'pending' && url.pathname.endsWith('/admin-ajax.php')
        && new URLSearchParams(route.request().postData()).get('action') === 'generate-password') {
      pendingGenerate = true;
      await wait(1200);
    }
    return route.continue();
  });
  try {
    stage = 'reset page';
    const reset = new URL('wp-login.php', site);
    reset.search = new URLSearchParams({action: 'rp', key: fixture('key'), login});
    const value = randomBytes(22).toString('hex') + 'Rc!8';
    if (mode === 'prefill') {
      // Model browser autofill before a footer script can initialize the form.
      await page.addInitScript(password => {
        const observer = new MutationObserver(() => {
          const field = document.querySelector('#resetpassform #pass1');
          if (!field) return;
          field.value = password;
          observer.disconnect();
        });
        observer.observe(document, {childList: true, subtree: true});
      }, value);
    }
    await page.goto(reset.href, {waitUntil: 'domcontentloaded'});
    const pass = page.locator('#pass1');
    if (mode === 'automatic') {
      stage = 'default suggestion';
      await page.waitForFunction(() => document.querySelector('#pass1')?.value.length > 0);
      const suggestion = await pass.inputValue();
      stage = 'regenerate';
      await page.locator('#pass-strength-result.strong, #pass-strength-result.good').waitFor();
      await page.locator('.wp-generate-pw').click();
      await page.waitForFunction(previous => {
        const field = document.querySelector('#pass1');
        return field.value && field.value !== previous;
      }, suggestion);
    }
    if (mode === 'pending') {
      stage = 'request a fresh suggestion';
      await page.locator('.wp-generate-pw').click();
    }
    if (mode === 'automatic') {
      stage = 'visibility toggle';
      const toggle = page.locator('.wp-hide-pw');
      await toggle.click();
      if (await pass.getAttribute('type') !== 'password') throw new Error();
      await toggle.click();
      if (await pass.getAttribute('type') !== 'text') throw new Error();
      stage = 'weak password consent';
      await pass.fill('abc');
      if (await page.locator('#wp-submit').isEnabled()) throw new Error();
      await page.locator('#pw-weak').check();
      if (!(await page.locator('#wp-submit').isEnabled())) throw new Error();
    }
    stage = 'type password';
    if (mode !== 'prefill') await pass.fill(value);
    if (noJS) await page.locator('#pass2').fill(value);
    stage = 'preserve typed value';
    if (!noJS) await page.waitForTimeout(2200);
    if (await pass.inputValue() !== value) throw new Error();
    if (mode === 'prefill' && await pass.getAttribute('type') !== 'password') throw new Error();
    if (mode === 'pending' && (!pendingGenerate || await page.locator('.wp-generate-pw').isDisabled())) throw new Error();
    stage = 'exercise strength loading';
    if (['slow', 'blocked'].includes(mode) && !strengthRequests) throw new Error();
    if (mode === 'slow' || mode === 'automatic') {
      stage = 'strength meter';
      await page.locator('#pass-strength-result.strong').waitFor();
      if (await page.locator('#pw-weak').isChecked()) throw new Error();
    }
    if (mode === 'blocked') {
      stage = 'confirm unknown strength';
      if (await page.locator('#wp-submit').isEnabled()) throw new Error();
      await page.locator('#pw-weak').check();
    }
    stage = 'save password';
    await page.locator('#wp-submit').click();
    await page.locator('.reset-pass a').waitFor();
    stage = 'sign in with saved value';
    await page.goto(new URL('wp-login.php', site).href);
    await page.waitForTimeout(650); // WordPress defers initial focus on the login screen.
    await page.locator('#user_login').fill(login);
    await page.locator('#user_pass').fill(value);
    await page.locator('#wp-submit').click();
    await page.waitForURL(url => url.pathname !== '/wp-login.php');
    if (!(await page.context().cookies()).some(c => c.name.startsWith('wordpress_logged_in_'))) throw new Error();
    stage = 'uncaught browser errors';
    if (errors) throw new Error();
    console.log('PASS', label);
  } catch {
    console.error('FAIL', label, stage);
    process.exitCode = 1;
  } finally {
    await page.close();
  }
}

try {
  fixture('create');
  try {
    for (const width of [1440, 390]) {
      for (const mode of ['slow', 'automatic', 'pending', 'blocked', 'no-js', 'prefill']) await exercise(width, mode);
    }
  } finally {
    fixture('delete');
  }
} finally {
  await browser.close();
}
