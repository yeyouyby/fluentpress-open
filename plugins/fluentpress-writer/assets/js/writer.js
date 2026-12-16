(function (window, document) {
  'use strict';

  const root = document.getElementById('hfc-writer');
  const data = document.getElementById('hfc-writer-data');
  if (!root || !data) return;

  const translate = text => window.wp?.i18n?.__(text, 'fluentpress-writer') ?? text;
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

  const topbar = element('header', 'topbar');
  const identity = element('div', 'identity');
  const heading = element('h1', 'heading', '独立写作编辑器');
  const navigation = element('nav', 'navigation');
  navigation.setAttribute('aria-label', translate('文章导航'));
  const postList = element('a', 'post-list', '文章列表');
  const newPost = element('a', 'new-post', '新建文章');
  linkAddress(postList, settings.postListUrl);
  navigation.append(postList, newPost);
  identity.append(heading, navigation);

  const actions = element('div', 'actions');
  const save = button('secondary', '保存草稿');
  const publish = button('primary', '发布文章');
  actions.append(save, publish);
  topbar.append(identity, actions);

  const paper = element('div', 'paper');
  const title = element('input', 'title');
  title.type = 'text';
  title.value = settings.title || '';
  title.placeholder = translate('文章标题');
  title.setAttribute('aria-label', translate('文章标题'));
  const host = element('div', 'canvas-host');
  paper.append(title, host);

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
  footer.append(status, notice, preview, native);

  root.classList.add('hfc-writer');
  root.replaceChildren(topbar, paper, footer);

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
    save.textContent = translate(article.status === 'draft' ? '保存草稿' : '保存更新');
    status.textContent = translate(dirty ? '修改未保存' : article.postId ? statuses[article.status] || '已保存' : '新文章');
    status.dataset.dirty = String(dirty);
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

      if (title.value === snapshot.title) title.value = result.title;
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

  title.addEventListener('input', update);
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
