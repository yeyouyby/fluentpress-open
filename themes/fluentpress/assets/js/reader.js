/* Reader bookmarks and positions are kept in this browser, scoped to the site path. */
(function () {
  'use strict';

  const library = document.getElementById('hf-reader-library');
  if (!library || typeof library.showModal !== 'function') return;

  const signal = window.HFPjax?.signal;
  const labels = window.HF_READER_LABELS || {};
  const base = library.dataset.hfReaderBase || '/';
  const key = 'hf-reader-library:v1:' + base;
  const resumeHash = '#hf-reader-resume';
  const savedLimit = 100;
  const recentLimit = 20;
  const minimum = 5;
  const shelf = document.querySelector('.hf-reader-shelf');
  const tools = document.querySelector('.hf-reader-tools');
  const content = document.getElementById('md_fp_origin');
  const readingMode = document.getElementById('morphing-content');
  const line = document.querySelector('.hf-reader-progressline');
  const close = library.querySelector('[data-hf-reader-close]');
  const clear = library.querySelector('[data-hf-reader-clear]');
  const confirmClear = library.querySelector('[data-hf-reader-confirm]');
  const list = library.querySelector('[data-hf-reader-list]');
  const item = library.querySelector('[data-hf-reader-item]');
  const live = library.querySelector('[data-hf-reader-live]');
  const recent = library.querySelector('[data-hf-reader-recent]');
  let storageAvailable = true;
  let entries = [];
  let opener;
  let timer;
  let pendingPosition = null;
  let frame;
  let tracking = false;

  function safePath(value) {
    if (typeof value !== 'string' || value.length > 2048 || value[0] !== '/' || value[1] === '/' ||
        /[\x00-\x20\x7f\\]/.test(value)) return '';
    try {
      const url = new URL(value, window.location.origin);
      if (url.origin === window.location.origin && url.pathname.startsWith(base)) {
        return url.pathname + url.search;
      }
    } catch (error) {
      return '';
    }
    return '';
  }

  function entry(value) {
    if (!value || typeof value.id !== 'string' || !/^[1-9]\d{0,19}$/.test(value.id)) return null;
    const path = safePath(value.path);
    if (!path || typeof value.title !== 'string') return null;
    return {
      id: value.id,
      path: path,
      title: value.title.slice(0, 200),
      progress: Number.isFinite(value.progress) ? Math.min(100, Math.max(0, Math.round(value.progress))) : 0,
      saved: value.saved === true
    };
  }

  const current = tools && content ? entry({
    id: tools.dataset.hfReaderPost,
    path: tools.dataset.hfReaderPath,
    title: tools.dataset.hfReaderTitle
  }) : null;

  function bounded(records) {
    let saved = 0;
    let recent = 0;
    return records.filter((post) => post.saved ? saved++ < savedLimit : recent++ < recentLimit);
  }

  function refresh() {
    let stored;
    try {
      stored = window.localStorage.getItem(key);
    } catch (error) {
      storageAvailable = false;
      return;
    }
    storageAvailable = true;
    try {
      const parsed = stored && stored.length <= 480000 ? JSON.parse(stored) : [];
      const seen = new Set();
      entries = Array.isArray(parsed) ? bounded(parsed.slice(0, savedLimit + recentLimit).map(entry).filter((post) => {
        if (!post || seen.has(post.id)) return false;
        seen.add(post.id);
        return post.saved || post.progress >= minimum;
      })) : [];
    } catch (error) {
      entries = [];
    }
  }

  function write(next) {
    entries = bounded(next);
    try {
      if (entries.length) window.localStorage.setItem(key, JSON.stringify(entries));
      else window.localStorage.removeItem(key);
      storageAvailable = true;
    } catch (error) {
      storageAvailable = false;
    }
  }

  function readCurrent() {
    return current && entries.find((post) => post.id === current.id);
  }

  function resumable(post) {
    return post.progress >= minimum && post.progress < 100;
  }

  function format(template, value) {
    return template ? template.replace('%s', String(value)).replace('%%', '%') : String(value);
  }

  function bindResume(anchor, post) {
    anchor.href = post.path + resumeHash;
  }

  function renderLibrary(saved, resume) {
    const focused = document.activeElement;
    const focusedId = focused?.dataset.hfReaderRemove;
    if (resume) {
      bindResume(recent.querySelector('[data-hf-reader-recent-link]'), resume);
      recent.querySelector('[data-hf-reader-recent-title]').textContent = resume.title;
      recent.querySelector('[data-hf-reader-recent-progress]').textContent = format(labels.progress, resume.progress);
    }
    recent.hidden = !resume;
    const rows = document.createDocumentFragment();
    saved.forEach((post) => {
      const row = item.content.cloneNode(true);
      const anchor = row.querySelector('a');
      const remove = row.querySelector('button');
      anchor.href = post.path;
      anchor.querySelector('span').textContent = post.title;
      anchor.querySelector('small').textContent = post.progress ? format(labels.progress, post.progress) : '';
      remove.dataset.hfReaderRemove = post.id;
      if (labels.remove) remove.setAttribute('aria-label', labels.remove + ' · ' + post.title);
      rows.append(row);
    });
    list.replaceChildren(rows);
    if (focusedId && library.open) {
      const next = list.querySelector('[data-hf-reader-remove="' + focusedId + '"]') ||
        list.querySelector('[data-hf-reader-remove]') || close;
      next.focus();
    }
    library.querySelector('[data-hf-reader-empty]').hidden = saved.length > 0;
    clear.hidden = !entries.length || !confirmClear.hidden;
    const status = library.querySelector('[data-hf-reader-storage-status]');
    if (!status.dataset.hfReaderDefault) status.dataset.hfReaderDefault = status.textContent;
    status.textContent = storageAvailable ? status.dataset.hfReaderDefault : labels.unavailable;
  }

  function renderShelf(saved, resume) {
    if (!shelf) return;
    const anchor = shelf.querySelector('[data-hf-reader-shelf-resume]');
    if (resume) {
      bindResume(anchor, resume);
      anchor.querySelector('[data-hf-reader-shelf-title]').textContent = resume.title;
      anchor.querySelector('progress').value = resume.progress;
    }
    anchor.hidden = !resume;
    shelf.hidden = !resume && !saved.length;
    const count = shelf.querySelector('[data-hf-reader-count]');
    if (!count.dataset.hfReaderDefault) count.dataset.hfReaderDefault = count.textContent;
    count.textContent = saved.length ? format(labels.count, saved.length) : count.dataset.hfReaderDefault;
  }

  function renderToolbar() {
    if (!current) return;
    const post = readCurrent();
    const bookmark = tools.querySelector('[data-hf-reader-save]');
    bookmark.setAttribute('aria-pressed', post?.saved ? 'true' : 'false');
    bookmark.querySelector('span').textContent = post?.saved ? labels.saved : labels.save;
    const resume = tools.querySelector('[data-hf-reader-resume]');
    resume.hidden = !post || !resumable(post);
    if (post && resumable(post)) {
      resume.setAttribute('aria-label', labels.resume + ' · ' + format(labels.progress, post.progress));
    }
  }

  function render() {
    const saved = entries.filter((post) => post.saved);
    const resume = entries.find(resumable);
    renderShelf(saved, resume);
    renderToolbar();
    if (library.open) renderLibrary(saved, resume);
  }

  function forgetUnavailable() {
    if (!library.hasAttribute('data-hf-reader-unavailable')) return;
    const page = new URL(window.location.href);
    const kept = entries.filter((post) => {
      const saved = new URL(post.path, page.origin);
      return saved.pathname.replace(/\/$/, '') !== page.pathname.replace(/\/$/, '') ||
        Array.from(saved.searchParams).some(([name, value]) => page.searchParams.get(name) !== value);
    });
    if (kept.length !== entries.length) write(kept);
  }

  function saveCurrent(changes) {
    if (!current) return;
    if (storageAvailable) refresh();
    const existing = readCurrent();
    const post = Object.assign({}, current, existing, changes, {
      id: current.id, path: current.path, title: current.title
    });
    if (Object.hasOwn(changes, 'saved')) {
      const notice = tools.querySelector('[data-hf-reader-toolbar-status]');
      const full = post.saved && !existing?.saved && entries.filter((item) => item.saved).length >= savedLimit;
      notice.textContent = full ? labels.full : '';
      notice.hidden = !full;
      if (full) return;
    }
    const next = entries.filter((value) => value.id !== current.id);
    if (post.saved || post.progress >= minimum) next.unshift(post);
    write(next);
    render();
  }

  function removeBookmark(id) {
    if (storageAvailable) refresh();
    write(entries.map((post) => post.id === id ? Object.assign({}, post, { saved: false }) : post)
      .filter((post) => post.saved || post.progress >= minimum));
    render();
  }

  function revealLibrary(button) {
    if (library.open) return;
    opener = button;
    if (storageAvailable) refresh();
    library.showModal();
    document.documentElement.classList.add('hf-reader-library-open');
    render();
    close.focus();
  }

  function dismissConfirmation() {
    confirmClear.hidden = true;
    clear.hidden = !entries.length;
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button) return;
    if (button.hasAttribute('data-hf-reader-open')) revealLibrary(button);
    else if (button.hasAttribute('data-hf-reader-close')) library.close();
    else if (button.hasAttribute('data-hf-reader-save')) saveCurrent({ saved: !readCurrent()?.saved });
    else if (button.hasAttribute('data-hf-reader-resume')) jumpToSaved();
    else if (button.hasAttribute('data-hf-reader-remove')) removeBookmark(button.dataset.hfReaderRemove);
    else if (button.hasAttribute('data-hf-reader-clear')) {
      clear.hidden = true;
      confirmClear.hidden = false;
      confirmClear.querySelector('[data-hf-reader-cancel]').focus();
    } else if (button.hasAttribute('data-hf-reader-cancel')) {
      dismissConfirmation();
      clear.focus();
    } else if (button.hasAttribute('data-hf-reader-confirm-clear')) {
      window.clearTimeout(timer);
      pendingPosition = null;
      tracking = false;
      write([]);
      dismissConfirmation();
      live.textContent = labels.cleared || '';
      render();
      close.focus();
    }
  }, { signal });

  library.addEventListener('click', (event) => {
    if (event.target === library) library.close();
  }, { signal });

  library.addEventListener('close', () => {
    dismissConfirmation();
    document.documentElement.classList.remove('hf-reader-library-open');
    if (opener?.isConnected && opener.getClientRects().length) opener.focus();
  }, { signal });

  window.addEventListener('storage', (event) => {
    if (event.key !== key && event.key !== null) return;
    refresh();
    forgetUnavailable();
    render();
  }, { signal });

  function measuringFrame() {
    const pane = readingMode && readingMode.classList.contains('is-open') && readingMode.contains(content) ? readingMode : null;
    const viewport = pane ? pane.clientHeight : window.innerHeight;
    const bounds = content.getBoundingClientRect();
    const marker = Math.min(116, viewport / 5);
    return {
      pane,
      start: bounds.top - (pane ? pane.getBoundingClientRect().top : 0) - marker,
      range: Math.max(Math.min(bounds.height, 110), bounds.height - viewport + marker, 1)
    };
  }

  function position() {
    const view = measuringFrame();
    return Math.min(100, Math.max(0, Math.round((-view.start / view.range) * 100)));
  }

  function flushPosition() {
    if (pendingPosition === null) return;
    window.clearTimeout(timer);
    const next = pendingPosition;
    pendingPosition = null;
    const previous = readCurrent();
    if ((!previous && next < minimum) || previous?.progress === next) return;
    saveCurrent({ progress: next });
  }

  function paintPosition(save) {
    const progress = position();
    tools.querySelector('progress').value = progress;
    tools.querySelector('.hf-reader-tools__value').textContent = progress + '%';
    if (line) {
      line.hidden = progress <= 0 || progress >= 100;
      line.style.setProperty('--hf-reader-progress', progress + '%');
    }
    if (!save || library.open) return;
    pendingPosition = progress;
    window.clearTimeout(timer);
    timer = window.setTimeout(flushPosition, 350);
  }

  function jumpToSaved() {
    const post = readCurrent();
    if (!post || !resumable(post)) return;
    const view = measuringFrame();
    const scrolling = view.pane || window;
    const top = (view.pane ? view.pane.scrollTop : window.scrollY) + view.start + view.range * post.progress / 100;
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const motion = document.documentElement.dataset.hfMotion;
    scrolling.scrollTo({ top: Math.max(0, top), behavior: reduce || motion === 'off' || motion === 'subtle' ? 'instant' : 'smooth' });
    // A jump to a saved position should never rewrite that position by itself.
    tracking = false;
  }

  function queuePosition() {
    if (frame) return;
    frame = window.requestAnimationFrame(() => {
      frame = 0;
      paintPosition(tracking);
    });
  }

  function scrollIntent(event) {
    if (event.type === 'keydown' && ![' ', 'PageDown', 'PageUp', 'Home', 'End', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
    if (!library.open) tracking = true;
  }

  refresh();
  forgetUnavailable();
  document.querySelectorAll('.hf-reader-nav').forEach((nav) => { nav.hidden = false; });
  if (current) {
    tools.hidden = false;
    window.addEventListener('scroll', queuePosition, { passive: true, signal });
    readingMode?.addEventListener('scroll', queuePosition, { passive: true });
    window.addEventListener('resize', queuePosition, { passive: true, signal });
    window.addEventListener('load', queuePosition, { once: true, signal });
    ['wheel', 'touchmove', 'pointerdown', 'keydown'].forEach((type) => {
      window.addEventListener(type, scrollIntent, { passive: true, signal });
    });
    window.addEventListener('pagehide', flushPosition, { signal });
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) flushPosition();
    }, { signal });
    queuePosition();
    if (window.location.hash === resumeHash) {
      window.requestAnimationFrame(() => {
        jumpToSaved();
        window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search);
      });
    }
  }
  signal?.addEventListener('abort', () => {
    window.cancelAnimationFrame(frame);
    window.clearTimeout(timer);
    flushPosition();
    if (library.open) {
      library.close();
      document.documentElement.classList.remove('hf-reader-library-open');
    }
  }, { once: true });
  render();
})();
