import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import binary from '@sparticuz/chromium';
import { readFile } from 'node:fs/promises';

const browser = await chromium.launch({
  executablePath: process.env.CHROMIUM_PATH || await binary.executablePath(),
  args: binary.args.filter(arg => arg !== '--single-process'),
  headless: true,
});
try {
  const page = await browser.newPage();
  page.setDefaultTimeout(4000);
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.route('**/*', route => route.abort());
  await page.setContent('<!doctype html><html lang="zh-CN"><meta charset="utf-8"><div class="hfc-writer"></div></html>');
  const base = 'plugins/fluentpress-core/assets/';
  for (const path of ['css/writer.css', 'vendor/katex/katex.min.css']) await page.addStyleTag({path: base + path});
  for (const path of [
    'vendor/markdown/markdown-it.min.js','vendor/markdown/turndown.js','vendor/markdown/turndown-plugin-gfm.js',
    'vendor/katex/katex.min.js','js/math-markdown-codec.js','js/writer-canvas.js',
  ]) await page.addScriptTag({path: base + path});
  const initial = '## 速度\n\n示例 $v=x/t$ 与 `$code$`。\n\n```js\n## 代码\n```\n\n### 结论\n\n$$\n\\frac{1}{2}\n$$';
  await page.evaluate(source => {
    window.canvas = HFCWriterCanvas.mount(document.querySelector('.hfc-writer'), {source, onChange() {}});
  }, initial);
  const click = name => page.getByRole('button', {name, exact: true}).click();
  const value = () => page.evaluate(() => canvas.getSource());
  const reset = source => page.evaluate(s => canvas.setSource(s), source);
  const paper = page.locator('.hfc-writing-canvas__body');
  const field = page.locator('.hfc-writing-canvas__source');
  assert.equal(await paper.locator('.katex').count(), 2);
  assert.equal(await paper.locator('code .katex').count(), 0);
  const preview = page.locator('.hfc-writing-canvas__preview');
  await paper.locator('h2').evaluate(h => {
    const selection = document.getSelection();
    selection.setBaseAndExtent(h.firstChild, 0, h.firstChild, 2);
    document.dispatchEvent(new Event('selectionchange'));
  });
  await click('预览');
  assert.equal(await preview.locator('.katex').count(), 2);
  assert.equal(await preview.evaluate(el => el.isContentEditable), false);
  assert.equal(await value(), initial);
  await click('可视化');
  assert.equal(await page.evaluate(() => document.getSelection().toString()), '速度');
  await click('Markdown 源码');
  assert.equal(await field.inputValue(), initial);
  await field.evaluate(e => e.setSelectionRange(3,5));
  await click('预览');
  await click('Markdown 源码');
  assert.deepEqual(await field.evaluate(e => [e.selectionStart, e.selectionEnd]), [3,5]);
  await click('大纲');
  assert.equal(await page.locator('.hfc-writing-canvas__outline button').count(), 2);
  await click('结论');
  assert.equal(await field.evaluate(e => e.selectionStart), initial.indexOf('### 结论'));
  await click('查找替换');
  await page.getByLabel(/^查找源码/).fill('速度');
  await page.getByLabel('替换为').fill('位移$&');
  await click('全部替换');
  assert.equal(await value(), initial.replace('速度', () => '位移$&'));
  await click('取消');
  await field.press('Control+z');
  assert.equal(await value(), initial);
  await field.press('Control+Shift+z');
  assert.match(await value(), /位移\$&/);
  await field.evaluate(e => e.setSelectionRange(3,5));
  await field.press('Control+b');
  assert.match(await value(), /\*\*位移\*\*/);
  await click('可视化');
  await paper.locator('[data-hfc-tex]').first().click();
  await page.getByLabel('LaTeX 公式', {exact:true}).filter({visible:true}).last().fill('a^2+b^2=c^2');
  await click('保存公式');
  assert.match(await value(), /\$a\^2\+b\^2=c\^2\$/);
  assert.ok((await value()).includes('`$code$`'));
  assert.match(await value(), /\\frac\{1\}\{2\}/);
  await reset('第一段');
  await paper.click();
  await page.keyboard.press('End');
  await page.keyboard.press('Control+/');
  await page.getByPlaceholder(/输入名称筛选/).fill('表格');
  await page.keyboard.press('Enter');
  await page.getByLabel(/^列数/).fill('2');
  await page.getByLabel(/^正文行数/).fill('2');
  await click('插入表格');
  assert.equal(await paper.locator('td').count(), 4);
  await page.keyboard.insertText('甲|乙');
  await paper.locator('td').last().click();
  await page.keyboard.press('Tab');
  assert.equal(await paper.locator('td').count(), 6);
  await click('表格');
  await click('右侧加列');
  assert.equal(await paper.locator('td').count(), 9);
  await click('表格');
  await click('下方加行');
  assert.equal(await paper.locator('td').count(), 12);
  await click('表格');
  await click('删除行');
  await click('表格');
  await click('删除列');
  assert.equal(await paper.locator('td').count(), 6);
  await click('Markdown 源码');
  assert.ok((await value()).includes('甲\\|乙'),await value());
  await click('可视化');
  assert.equal(await paper.locator('td').count(), 6, await value());
  assert.equal(await paper.locator('th').first().textContent(), '甲|乙');
  const downloaded = page.waitForEvent('download');
  await click('导出 .md');
  const file = await downloaded;
  assert.equal(await readFile(await file.path(), 'utf8'),await value());
  await reset('## 样例\n\n~~删除线~~ **粗体** $x$');
  await paper.click();
  await page.keyboard.press('End');
  await page.keyboard.insertText('。');
  assert.ok((await value()).includes('~~删除线~~'));
  for (const width of [320,390,768,1366]) {
    await page.setViewportSize({width, height:800});
    for (const name of ['Markdown 源码','预览','可视化']) {
      await click(name);
      assert.equal(await preview.isVisible(), name === '预览' || (name === 'Markdown 源码' && width > 780));
      assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true, width + name);
    }
  }
  await click('Markdown 源码');
  await reset(('## 段落\n\n正文与 $x$。\n\n').repeat(70));
  await field.evaluate(e => { e.scrollTop = e.scrollHeight; });
  await page.waitForFunction(() => document.querySelector('.hfc-writing-canvas__preview').scrollTop > 0);
  await click('预览');
  await reset('## 外部修订');
  await click('可视化');
  assert.equal(await paper.locator('h2').innerText(), '外部修订');
  await page.addScriptTag({path: base + 'js/math-markdown-view.js'});
  await page.evaluate(() => {
    const article = document.createElement('article');
    article.className = 'hfc-math-markdown';
    article.innerHTML = '<span data-hfc-tex="x^2"></span>';
    document.body.append(article);
    document.dispatchEvent(new Event('hf:navigate'));
    document.dispatchEvent(new Event('fluentpress:render'));
  });
  assert.equal(await page.locator('article .katex').count(), 1);
  assert.deepEqual(errors, []);
  console.log('Editor checks passed');
} finally {
  await browser.close();
}
