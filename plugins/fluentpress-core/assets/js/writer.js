(function (window, document) {
  'use strict';

  const root = document.getElementById('hfc-writer');
  const data = document.getElementById('hfc-writer-data');
  if (!root || !data) return;

  const translate = text => window.wp?.i18n?.__(text, 'fluentpress-core') ?? text;
  const settings = JSON.parse(data.textContent);
  if (!window.HFCWriterCanvas) {
    root.textContent = translate('写作编辑器资源未能加载，请刷新页面。');
    return;
  }

  function element(tag, name, text) {
    const node = document.createElement(tag);
    node.className = 'hfc-writer__' + name;
    if (text) node.textContent = translate(text);
    return node;
  }

  function button(style, text) {
    const node = element('button', 'button hfc-writer__button--' + style, text);
    node.type = 'button';
    return node;
  }

  function siteAddress(value) {
    if (!value || typeof value !== 'string') return null;
    try {
      const address = new URL(value, window.location.href);
      return ['http:', 'https:'].includes(address.protocol) ? address : null;
    } catch (error) {
      return null;
    }
  }

  function linkAddress(link, value) {
    const address = siteAddress(value);
    link.hidden = !address;
    if (address) link.href = address.href;
    else link.removeAttribute('href');
  }

  const icon = name => window.HFCWriterCanvas.icon(document, name);
  function iconOnly(control, symbol, label) {
    control.title = translate(label);
    control.setAttribute('aria-label', control.title);
    control.replaceChildren(icon(symbol));
  }
  const topbar = element('header', 'topbar');
  const identity = element('div', 'identity');
  const heading = element('h1', 'heading', 'FluentPress 写作');
  const mark = element('span', 'mark');
  mark.append(icon('pen'));
  heading.prepend(mark);
  const navigation = element('nav', 'navigation');
  navigation.setAttribute('aria-label', translate('文章导航'));
  const postList = element('a', 'post-list', '文章列表');
  const newPost = element('a', 'new-post', '新建文章');
  linkAddress(postList, settings.postListUrl);
  iconOnly(postList, 'list', '文章列表');
  iconOnly(newPost, 'plus', '新建文章');
  navigation.append(postList, newPost);
  identity.append(heading, navigation);

  const actions = element('div', 'actions');
  const save = button('secondary', '保存草稿');
  const publish = button('primary', '发布文章');
  const appearance = button('plain', '');
  const focus = button('plain', '');
  const themes = ['system', 'light', 'dark'];
  const labels = ['跟随系统', '浅色', '深色'];
  let themeIndex = 0;
  const prefersDark = window.matchMedia('(prefers-color-scheme: dark)');
  prefersDark.addEventListener('change', showAppearance);
  function showAppearance() {
    const theme = themes[themeIndex];
    const dark = theme === 'dark' || (theme === 'system' && prefersDark.matches);
    root.dataset.theme = theme;
    root.classList.toggle('hfc-writer--dark', dark);
    document.body.classList.toggle('hfc-writing-dark', dark);
    iconOnly(appearance, theme, '外观 · ' + labels[themeIndex] + '，切换至' + labels[(themeIndex + 1) % 3]);
  }
  try { themeIndex = Math.max(0, themes.indexOf(localStorage.getItem('hfc.writer.theme'))); } catch {}
  showAppearance();
  appearance.addEventListener('click', () => {
    themeIndex = (themeIndex + 1) % 3;
    showAppearance();
    try { localStorage.setItem('hfc.writer.theme', themes[themeIndex]); } catch {}
  });
  document.body.classList.add('hfc-writing-page');
  function focusMode(active) {
    document.documentElement.classList.toggle('hfc-writing-focus', active);
    focus.setAttribute('aria-pressed', String(active));
    iconOnly(focus, active ? 'shrink' : 'focus', active ? '退出专注模式' : '专注模式');
  }
  focusMode(false);
  focus.addEventListener('click', () => focusMode(focus.getAttribute('aria-pressed') !== 'true'));
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !event.isComposing && !event.defaultPrevented &&
        root.contains(event.target) && !root.querySelector('.hfc-writing-canvas__panel:not([hidden])')) focusMode(false);
  });
  const saveLabel = element('span', 'save-label');
  save.replaceChildren(icon('save'), saveLabel);
  publish.prepend(icon('send'));
  actions.append(appearance, focus, save, publish);
  topbar.append(identity, actions);

  const paper = element('div', 'paper');
  const title = element('textarea', 'title');
  title.rows = 1;
  title.value = settings.title || '';
  title.placeholder = translate('文章标题');
  title.setAttribute('aria-label', translate('文章标题'));
  const host = element('div', 'canvas-host');
  paper.append(host);

  const footer = element('footer', 'footer');
  const status = element('span', 'status');
  const notice = element('span', 'notice');
  notice.setAttribute('role', 'status');
  notice.setAttribute('aria-atomic', 'true');
  const preview = element('a', 'preview', '查看已保存版本');
  preview.target = '_blank';
  preview.rel = 'noopener';
  const native = element('a', 'native', 'WordPress 编辑器');
  linkAddress(preview, settings.previewUrl);
  linkAddress(native, settings.editUrl);
  identity.append(status);
  footer.append(preview, native);

  root.classList.add('hfc-writer');
  root.replaceChildren(topbar, notice, paper, footer);

  const statuses = {
    draft: '草稿',
    pending: '待审核',
    publish: '已发布',
    private: '私密文章',
    future: '计划发布',
  };
  let article = {
    postId: Number(settings.postId || 0),
    title: title.value,
    source: settings.source || '',
    status: settings.status || 'draft',
    version: settings.version || '',
  };
  let currentSource = article.source;
  let saving = false;
  const saveAddress = siteAddress(settings.saveUrl);
  const canSave = saveAddress?.origin === window.location.origin && Boolean(settings.nonce);
  const editor = window.HFCWriterCanvas.mount(host, {
    source: currentSource,
    titleField: title,
    getTitle: () => title.value,
    onChange(source) {
      currentSource = source;
      update();
    },
  });

  function changed() {
    return title.value !== article.title || currentSource !== article.source;
  }

  function readyToSave() {
    return Boolean(title.value.trim() || currentSource.trim());
  }

  function mayPublish() {
    return settings.canPublish && ['draft', 'pending'].includes(article.status);
  }

  function warnBeforeLeaving(event) {
    event.preventDefault();
    event.returnValue = '';
  }

  function update() {
    const dirty = changed();
    const hasContent = readyToSave();
    save.disabled = saving || !canSave || !dirty || !hasContent;
    publish.hidden = !mayPublish();
    publish.disabled = saving || !canSave || !hasContent;
    saveLabel.textContent = translate(article.status === 'draft' ? '保存草稿' : '保存更新');
    status.textContent = translate(dirty ? '修改未保存' : article.postId ? statuses[article.status] || '已保存' : '新文章');
    status.dataset.dirty = String(dirty);
    if (dirty && !saving && notice.dataset.kind === 'success') report('', '');
    linkAddress(newPost, article.postId ? settings.newUrl : null);
    if (dirty) window.addEventListener('beforeunload', warnBeforeLeaving);
    else window.removeEventListener('beforeunload', warnBeforeLeaving);
  }

  function report(message, kind) {
    notice.dataset.kind = kind;
    notice.textContent = message;
  }

  async function saveArticle(intent) {
    if (saving || !canSave || !readyToSave()) return;
    if (intent === 'publish' ? !mayPublish() : !changed()) return;

    const snapshot = { title: title.value, source: editor.getSource() };
    saving = true;
    update();
    report(translate(intent === 'publish' ? '正在发布…' : '正在保存…'), 'busy');
    try {
      const response = await window.fetch(saveAddress.href, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        redirect: 'error',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': settings.nonce },
        body: JSON.stringify({ id: article.postId, version: article.version, intent, ...snapshot }),
      });
      const result = await response.json().catch(() => null);
      if (!response.ok) {
        throw new Error(typeof result?.message === 'string' ? result.message : translate('保存失败，请重试。'));
      }
      if (!result || !Number.isSafeInteger(result.postId) || result.postId <= 0 ||
          typeof result.version !== 'string' || typeof result.status !== 'string' ||
          typeof result.source !== 'string' || typeof result.title !== 'string') {
        throw new Error(translate('未收到完整的保存结果。当前内容仍在编辑器中。'));
      }

      if (title.value === snapshot.title) { title.value = result.title; fitTitle(); }
      if (editor.getSource() === snapshot.source && snapshot.source !== result.source) {
        currentSource = result.source;
        editor.setSource(result.source);
      }
      article = result;
      linkAddress(preview, result.previewUrl);
      linkAddress(native, result.editUrl);
      const writerAddress = siteAddress(result.writerUrl);
      if (writerAddress?.origin === window.location.origin && writerAddress.href !== window.location.href) {
        window.history.replaceState(window.history.state, '', writerAddress.href);
      }
      const saved = translate(intent === 'publish' && result.status === 'publish' ? '文章已发布。' : '文章已保存。');
      report(changed() ? saved + ' ' + translate('随后编辑的内容尚未保存。') : saved, 'success');
    } catch (error) {
      report(error instanceof Error && error.message ? error.message : translate('保存失败，请重试。'), 'error');
    } finally {
      saving = false;
      update();
    }
  }

  function fitTitle() {
    title.style.height = 'auto';
    title.style.height = title.scrollHeight + 'px';
  }
  title.addEventListener('input', event => {
    if (!event.isComposing) title.value = title.value.replace(/[\r\n]+/g, ' ');
    fitTitle();
    update();
  });
  window.addEventListener('resize', fitTitle);
  if (window.ResizeObserver) new ResizeObserver(fitTitle).observe(topbar);
  document.fonts?.ready.then(fitTitle);
  fitTitle();
  title.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.isComposing) {
      event.preventDefault();
      editor.focus();
    }
  });
  save.addEventListener('click', () => saveArticle('save'));
  publish.addEventListener('click', () => saveArticle('publish'));
  document.addEventListener('keydown', event => {
    if ((event.metaKey || event.ctrlKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 's') {
      event.preventDefault();
      saveArticle('save');
    }
  });
  update();
  if (!canSave) report(translate('保存接口暂不可用。当前内容可以继续编辑。'), 'error');
})(window, document);
