(() => {
  'use strict';

  if (!window.fetch || !window.AbortController || !history.pushState) return;

  const contentSelector = '#content.app-content';
  const stylesSelector = 'link[rel="stylesheet"], style';
  const lateMathStyles = 'link#hfc-math-markdown-css, link#hfc-math-katex-css';
  const metadataSelector = 'link[rel="canonical"], meta[name="description"], meta[property^="og:"], meta[name^="twitter:"]';
  const pageScripts = new Set([
    'hf-home-quotes-js', 'hf-home-covers-js', 'hf-home-layout-js', 'hf-content-options-js',
    'hf-comments-js', 'hf-math-js', 'hf-reader-js', 'hfc-math-markdown-view-js'
  ]);
  const sharedLibraries = new Set(['comment-reply-js', 'hf-katex-js', 'hf-katex-auto-js', 'hfc-math-katex-js']);
  const coreMathScripts = new Map([
    ['hfc-math-katex-js', 'vendor/katex/katex.min.js'],
    ['hfc-math-markdown-view-js', 'js/math-markdown-view.js']
  ]);
  const coreAssets = window.LocalConst?.CORE_ASSETS_URL;
  const config = new Map([
    ['hf-local-const-js', 'LocalConst'], ['hf-design-system-js-extra', 'HF'],
    ['hf-comments-js-extra', 'HF_COMMENTS'], ['hf-reader-js-extra', 'HF_READER_LABELS']
  ]);
  const librarySources = new Map();
  const positions = new Map();
  let page = new AbortController();
  let pending;
  let commit = Promise.resolve();
  let current = location.href;
  let entry = String(Date.now());
  let nextEntry = 0;
  let shellScripts;

  window.HFPjax = { get signal() { return page.signal; } };

  function setBusy(busy) {
    document.documentElement.classList.toggle('hf-pjax-loading', busy);
    const content = document.querySelector(contentSelector);
    if (busy) content?.setAttribute('aria-busy', 'true');
    else content?.removeAttribute('aria-busy');
  }

  function cancelPendingNavigation() {
    if (!pending) return;
    pending.abort();
    pending = null;
    setBusy(false);
  }

  function trustedScripts(doc) {
    return Array.from(doc.scripts).filter(script => !script.type
      || /^(application\/(x-)?javascript|text\/(x-)?javascript|module|importmap)$/i.test(script.type));
  }

  function signature(scripts) {
    return scripts.filter(script => !pageScripts.has(script.id)
      && !sharedLibraries.has(script.id) && !config.has(script.id))
      .map(script => script.getAttribute('src') || script.textContent.trim()).join('\n');
  }

  function readSettings(doc) {
    const settings = {};
    for (const [id, name] of config) {
      const script = doc.getElementById(id);
      if (!script) continue;
      const code = script.textContent.replace(/^\s*\/\/# sourceURL=.*$/gm, '').trim();
      const prefix = id === 'hf-local-const-js' ? "window['LocalConst']" : 'var ' + name;
      const equal = code.indexOf('=');
      if (equal === -1 || code.slice(0, equal).trim() !== prefix || !code.endsWith(';')) {
        throw new Error('Unsupported page settings');
      }
      settings[name] = JSON.parse(code.slice(equal + 1, -1));
    }
    return settings;
  }

  function pageStyles(doc) {
    return [...doc.head.querySelectorAll(stylesSelector), ...doc.body.querySelectorAll(lateMathStyles)];
  }

  function loadStyles(doc, signal) {
    const old = pageStyles(document);
    const next = [];
    const added = [];
    const loads = [];
    for (const style of pageStyles(doc)) {
      const existing = old.find(item => item.isEqualNode(style));
      if (existing) {
        next.push(existing);
        continue;
      }
      const node = document.importNode(style, true);
      next.push(node);
      added.push(node);
      if (node.tagName === 'LINK') {
        loads.push(new Promise(resolve => {
          const timeout = setTimeout(done, 1000);
          function done() {
            clearTimeout(timeout);
            signal.removeEventListener('abort', done);
            resolve();
          }
          signal.addEventListener('abort', done, { once: true });
          node.addEventListener('load', done, { once: true });
          node.addEventListener('error', done, { once: true });
        }));
      }
      document.head.append(node);
    }
    return { added, loads, old, next };
  }

  function updateHead(doc, styles) {
    const { old, next } = styles;
    old.filter(node => !next.includes(node)).forEach(node => node.remove());
    let previous;
    for (const node of next) {
      if (node.parentNode !== document.head || (previous
        && (previous.compareDocumentPosition(node) & Node.DOCUMENT_POSITION_PRECEDING))) {
        document.head.insertBefore(node, previous ? previous.nextSibling : document.head.querySelector(stylesSelector));
      }
      previous = node;
    }
    document.title = doc.title;
    document.head.querySelectorAll(metadataSelector).forEach(node => node.remove());
    for (const node of doc.head.querySelectorAll(metadataSelector)) {
      document.head.append(document.importNode(node, true));
    }
  }

  function updateIcons(doc) {
    const currentSprite = document.querySelector('.hf-icon-sprite');
    const newSprite = doc.querySelector('.hf-icon-sprite');
    if (!newSprite) return;
    if (!currentSprite) {
      document.body.append(document.importNode(newSprite, true));
      return;
    }
    for (const icon of newSprite.querySelectorAll('symbol[id]')) {
      if (!document.getElementById(icon.id)) currentSprite.append(document.importNode(icon, true));
    }
  }

  function loadScript(source, signal) {
    const url = new URL(source.getAttribute('src'), location.href);
    const homeScript = document.getElementById('hf-pjax-js').src;
    const theme = new URL('../', homeScript);
    const coreFile = coreMathScripts.get(source.id);
    if (coreFile) {
      const expected = coreAssets && new URL(coreFile, coreAssets);
      if (!expected || url.origin !== expected.origin || url.pathname !== expected.pathname) {
        throw new Error('Unexpected FluentPress Core script location');
      }
    } else if (source.id === 'comment-reply-js') {
      if (url.origin !== location.origin || !/\/wp-includes\/js\/comment-reply(?:\.min)?\.js$/.test(url.pathname)) {
        throw new Error('Unexpected WordPress script location');
      }
    } else if (url.origin !== theme.origin || !url.pathname.startsWith(theme.pathname)) {
      throw new Error('Unexpected theme script location');
    }
    const shared = sharedLibraries.has(source.id);
    if (shared && librarySources.get(source.id) === url.href) return Promise.resolve();
    return new Promise((resolve, reject) => {
      const node = document.createElement('script');
      node.src = url.href;
      function cleanup() {
        signal.removeEventListener('abort', abort);
        node.remove();
      }
      function abort() { cleanup(); reject(new Error('Script load interrupted')); }
      node.addEventListener('load', () => {
        cleanup();
        if (shared) librarySources.set(source.id, url.href);
        resolve();
      }, { once: true });
      node.addEventListener('error', () => {
        cleanup();
        reject(new Error('Script load failed'));
      }, { once: true });
      if (signal.aborted) { abort(); return; }
      signal.addEventListener('abort', abort, { once: true });
      document.head.append(node);
    });
  }

  function fragment(url) {
    try { return document.getElementById(decodeURIComponent(url.hash.slice(1))); }
    catch (_) { return null; }
  }

  function savePosition() {
    positions.set(entry, [scrollX, scrollY]);
    if (positions.size > 100) positions.delete(positions.keys().next().value);
  }

  function applyPage(doc, nextContent, settings, scripts, styles, url, historyEntry, signal) {
    page.abort();
    page = new AbortController();
    window.HF_UI?.toggleDrawer(false, false);
    window.HF_UI?.closeDropdowns(null);
    document.querySelectorAll('.modal.in, .modal.show').forEach(modal => modal.classList.remove('in', 'show'));
    const content = document.importNode(nextContent, true);
    content.setAttribute('aria-busy', 'true');
    document.querySelector(contentSelector).replaceWith(content);
    // Carry WordPress's current link and expanded ancestors into the persistent drawer.
    const menu = document.querySelector('#aside .navi');
    const nextMenu = doc.querySelector('#aside .navi');
    if (menu && nextMenu && !nextMenu.querySelector('script')) {
      menu.replaceWith(document.importNode(nextMenu, true));
    }
    document.body.className = doc.body.className;
    document.body.classList.remove('skt-loading');
    updateIcons(doc);
    updateHead(doc, styles);
    for (const name of ['LocalConst', 'HF']) {
      if (settings[name]) Object.assign(window[name] || (window[name] = {}), settings[name]);
    }
    window.HF_COMMENTS = settings.HF_COMMENTS || {};
    if (settings.HF_READER_LABELS) window.HF_READER_LABELS = settings.HF_READER_LABELS;

    current = url.href;
    entry = historyEntry || String(Date.now()) + '-' + ++nextEntry;
    if (!historyEntry) history.pushState({ ...history.state, hfPjax: entry }, '', url);
    window.HF_UI?.mountPage();
    window.HFPlayer?.mountContent();
    return scripts.reduce((load, script) => load.then(() => loadScript(script, signal)), Promise.resolve())
      .then(() => {
        if (signal.aborted) throw new Error('Page navigation interrupted');
        const focus = fragment(url) || document.querySelector(contentSelector + ' main');
        const saved = historyEntry && positions.get(historyEntry);
        if (!historyEntry && focus && !focus.matches(':focus-within')) {
          if (!focus.hasAttribute('tabindex')) focus.tabIndex = -1;
          focus.focus({ preventScroll: true });
        }
        if (saved) window.scrollTo({ top: saved[1], left: saved[0], behavior: 'instant' });
        else if (fragment(url)) fragment(url).scrollIntoView({ behavior: 'instant' });
        else window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
        document.dispatchEvent(new CustomEvent('hf:navigate', { detail: { url: url.href } }));
      });
  }

  async function fetchPage(url, signal) {
    const options = { credentials: 'same-origin', headers: { Accept: 'text/html' }, signal };
    const response = await fetch(url, options);
    if ([502, 503, 504, 520, 521, 522, 523, 524, 525, 526, 527].includes(response.status)) {
      return fetch(url, { ...options, cache: 'reload' });
    }
    return response;
  }

  async function navigate(url, historyEntry) {
    pending?.abort();
    const request = new AbortController();
    pending = request;
    const timeout = setTimeout(() => request.abort('timeout'), 8000);
    setBusy(true);
    try {
      const response = await fetchPage(url, request.signal);
      const target = new URL(response.url || url);
      if (!response.ok || target.origin !== location.origin
        || !response.headers.get('Content-Type')?.includes('text/html')) throw new Error('Unsupported response');
      target.hash = url.hash;
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const content = doc.querySelector(contentSelector);
      const scripts = trustedScripts(doc);
      if (!content || !content.querySelector('main') || scripts.some(script => content.contains(script))
        || document.body.classList.contains('logged-in') !== doc.body.classList.contains('logged-in')
        || signature(scripts) !== shellScripts) throw new Error('Requires a full page navigation');
      const settings = readSettings(doc);
      const managed = scripts.filter(script => pageScripts.has(script.id) || sharedLibraries.has(script.id));
      commit = commit.catch(() => {}).then(async () => {
        if (pending !== request) return;
        const styles = loadStyles(doc, request.signal);
        await Promise.all(styles.loads);
        if (pending !== request) {
          styles.added.forEach(node => node.remove());
          return;
        }
        if (request.signal.aborted) throw new Error('Page navigation timed out');
        await applyPage(doc, content, settings, managed, styles, target, historyEntry, request.signal);
      });
      await commit;
    } catch (_) {
      if (pending === request) {
        if (location.href === url.href) location.reload();
        else if (historyEntry) location.replace(url.href);
        else location.assign(url.href);
      }
    } finally {
      clearTimeout(timeout);
      if (pending === request) {
        pending = null;
        setBusy(false);
      }
    }
  }

  function init() {
    if (!document.querySelector(contentSelector + ' main')) return;
    const scripts = trustedScripts(document);
    shellScripts = signature(scripts);
    for (const script of scripts) {
      if (sharedLibraries.has(script.id) && script.src) librarySources.set(script.id, script.src);
    }
    history.replaceState({ ...history.state, hfPjax: entry }, '');
    history.scrollRestoration = 'manual';
    savePosition();
    window.addEventListener('scroll', savePosition, { passive: true });
    document.addEventListener('click', event => {
      if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      const link = event.target instanceof Element && event.target.closest('a[href]');
      if (!link || !link.closest('#alllayout, #hf-reader-library')) return;
      if (link.matches('[download], [data-no-pjax], [data-toggle], [onclick], [rel~="external"], [rel~="alternate"]')
        || (link.target && link.target !== '_self')) return;
      const url = new URL(link.href, location.href);
      if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)
        || /\/(?:wp-[^/]+|feed|xmlrpc\.php)(?:\/|$)/i.test(url.pathname)
        || /\.[a-z0-9]{2,8}$/i.test(url.pathname) || url.searchParams.has('preview')) return;
      const present = new URL(current);
      savePosition();
      if (url.pathname === present.pathname && url.search === present.search) {
        cancelPendingNavigation();
        return;
      }
      event.preventDefault();
      navigate(url, null);
    });
    // Native fragment links (including the homepage's reading shortcut) create
    // their own history entry. Tag it without interfering with focus or scrolling.
    function trackFragment(url) {
      current = url.href;
      entry = String(Date.now()) + '-' + ++nextEntry;
      history.replaceState({ ...history.state, hfPjax: entry }, '');
    }
    window.addEventListener('popstate', event => {
      const url = new URL(location.href);
      const present = new URL(current);
      if (url.pathname === present.pathname && url.search === present.search) {
        cancelPendingNavigation();
        if (!event.state?.hfPjax) {
          trackFragment(url);
          return;
        }
        current = url.href;
        entry = event.state.hfPjax;
        const saved = positions.get(entry);
        if (saved) window.scrollTo({ top: saved[1], left: saved[0], behavior: 'instant' });
        return;
      }
      if (!event.state?.hfPjax) { location.reload(); return; }
      navigate(url, event.state.hfPjax);
    });
    window.addEventListener('hashchange', () => {
      if (pending || history.state?.hfPjax) return;
      const present = new URL(current);
      if (location.pathname === present.pathname && location.search === present.search) {
        trackFragment(new URL(location.href));
      }
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
  else init();
})();
