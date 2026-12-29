// Run against a demo WordPress site with the posts homepage, two or more
// rotating covers, several posts and a local quote collection.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import binary from '@sparticuz/chromium';

const site = new URL(process.env.FP_URL || 'http://localhost:8888/');
const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || await binary.executablePath(),
  args: [...binary.args.filter(arg => arg !== '--single-process'), '--disable-gpu'],
  headless: true,
});

try {
  for (const width of [320, 390, 768, 1024, 1440]) {
    const page = await browser.newPage({
      viewport: {width, height: 860}, isMobile: width < 768, hasTouch: width < 768,
      reducedMotion: width === 320 ? 'reduce' : 'no-preference', locale: 'zh-CN',
    });
    page.setDefaultTimeout(15000);
    const errors = [];
    let statsRequests = 0;
    page.on('request', request => {
      if (new URL(request.url()).searchParams.get('action') === 'hf_stats') statsRequests++;
    });
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => new URL(route.request().url()).origin === site.origin
      ? route.continue() : route.abort());
    await page.addInitScript(() => {
      window.playAttempts = 0;
      const play = HTMLMediaElement.prototype.play;
      HTMLMediaElement.prototype.play = function (...args) {
        if (this.tagName === 'AUDIO') window.playAttempts++;
        return play.apply(this, args);
      };
    });
    const q = selector => page.locator(selector);
    const fit = async () => {
      const [viewport, documentWidth, cover] = await page.evaluate(() => [
        document.documentElement.clientWidth, document.documentElement.scrollWidth,
        document.querySelector('.hf-home-intro').getBoundingClientRect().width,
      ]);
      assert.equal(viewport, width);
      assert.equal(documentWidth, width);
      assert.ok(Math.abs(cover - width) < 1, 'the cover should span the viewport');
    };
    await page.goto(site.href, {waitUntil: 'load'});
    await q('.hf-home-cover-controls').waitFor();
    await fit();
    assert.equal(await q('.hf-sky-nav').isVisible(), width >= 992);
    assert.equal(await q('#aside').isVisible(), false);
    assert.equal(await q('.hf-home-search:visible').count(), 0);
    if (await q('#global_player_toggle').isVisible() && await page.evaluate(() => window.HFPlayer?.state().visible)) {
      assert.ok(await page.evaluate(() => HFPlayer.state().mini && HFPlayer.state().paused));
      await q('#global_player_toggle').click();
      await q('.hf-player__collapse').click();
      assert.ok(await page.evaluate(() => HFPlayer.state().mini));
    }
    const stats = q('#statistic_pane');
    const hasStats = await stats.isVisible();
    assert.equal(statsRequests, 0, 'closed or hidden panels should not fetch statistics');
    if (hasStats) {
      if (width === 1024) await stats.focus();
      else await stats.hover();
      await q('#post-calendar .hf-cal__grid').waitFor();
      assert.equal(await q('.statistic-menu .loading-echart').count(), 0);
      assert.match(await q('.hf-cal__total').innerText(), /^\d+ 条动态$/);
      assert.ok(await q('.hf-cal__scroll').evaluate(el => el.scrollWidth <= el.clientWidth),
        'the latest days must fit without horizontal scrolling');
      assert.equal(await stats.getAttribute('aria-expanded'), 'false', 'no click needed');
      assert.equal(statsRequests, 1);
      await stats.blur();
      await page.mouse.move(1, 1);
      await q('.statistic-menu').waitFor({state: 'hidden'});
    }
    await q('[data-hf-cover-next]').click();
    await q('[data-hf-cover-choice="1"][aria-current=true]').waitFor({state: 'attached'});
    assert.equal(await q('[data-hf-scene-label]').textContent(),
      await q('[data-hf-cover-choice="1"]').getAttribute('aria-label'));
    await q('[data-hf-quote-next]').click();
    assert.equal(await q('[data-hf-quote]').nth(1).getAttribute('hidden'), null);
    const initial = await page.evaluate(() => {
      window.firstPlayer = window.HFPlayer;
      return {key: history.state.hfPjax, y: scrollY};
    });
    await q('.hf-home-intro__browse').click();
    await q('#header.is-scrolled').waitFor();
    const posts = q('.post-list > .single-post');
    const count = await posts.count();
    assert.ok(count > 0);
    for (const layout of ['list', 'cards']) {
      await q('[data-hf-view="' + layout + '"]').click();
      assert.equal(await q('.hf-home-stream').getAttribute('data-hf-layout'), layout);
      assert.equal(await posts.count(), count);
      await fit();
    }
    if (width === 390 || width === 1440) {
      const key = await page.evaluate(() => history.state?.hfPjax);
      assert.ok(key && key !== initial.key, 'reading shortcut needs its own history entry');
      // Capture the position after the browser brings the link into view.
      await page.evaluate(() => document.addEventListener('click', () => {
        window.articleStart = scrollY;
      }, {capture: true, once: true}));
      await posts.first().locator('.index-post-title a').first().click();
      await q('html:not(.hf-pjax-loading) #content main:not(.hf-home--night)').waitFor();
      assert.equal(await q('#aside .navi a[aria-current="page"][href="' + site.href + '"]').count(), 0);
      await page.goBack();
      await q('html:not(.hf-pjax-loading) .hf-home--night').waitFor();
      await page.waitForFunction(() => Math.abs(scrollY - window.articleStart) <= 5);
      assert.equal(await page.evaluate(() => history.state.hfPjax), key);
      await page.goBack();
      await page.waitForFunction(y => Math.abs(scrollY - y) <= 5, initial.y);
      assert.equal(await page.evaluate(() => history.state.hfPjax), initial.key);
      await page.goForward();
      await page.waitForFunction(() => Math.abs(scrollY - window.articleStart) <= 5);
      const category = q('.hf-home-topic').first();
      const url = await category.getAttribute('href');
      await category.click();
      await page.waitForURL(url);
      await q('html:not(.hf-pjax-loading) #content main:not(.hf-home--night)').waitFor();
      const selected = q('#aside .navi details[open] a[aria-current="page"]');
      assert.equal(await selected.first().getAttribute('href'), url);
      await page.goBack();
      await q('html:not(.hf-pjax-loading) .hf-home--night').waitFor();
      assert.equal(await q('.hf-sky-nav').count(), 1);
      assert.ok(await page.evaluate(() => Number.isFinite(window.articleStart) && window.HFPlayer === window.firstPlayer));
    }
    await page.evaluate(() => {
      document.querySelector('.hf-home-feature__title').textContent = 'Example'.repeat(22);
      document.querySelector('.index-post-title a').textContent = '长标题'.repeat(36);
      window.HFAppearance.setMode('dark');
    });
    await fit();
    if (hasStats) {
      await stats.hover();
      await q('#post-calendar .hf-cal__grid').waitFor();
    }
    assert.equal(statsRequests, hasStats ? 1 : 0, 'reuse statistics across page transitions');
    assert.equal(await page.evaluate(() => window.playAttempts), 0);
    assert.deepEqual(errors, []);
    await page.close();
    console.log('Home checks passed at', width);
  }
} finally {
  await browser.close();
}
