/** Reader-controlled layout. Posts and links are usable before this file loads. */
(() => {
  const stream = document.querySelector('.hf-home-stream');
  const signal = window.HFPjax?.signal;
  const header = document.getElementById('header');
  const source = document.querySelector('#aside .navi');
  if (header && document.querySelector('.hf-home--night')) {
    const updateHeader = () => header.classList.toggle('is-scrolled', window.scrollY > 16);
    updateHeader();
    window.addEventListener('scroll', updateHeader, { passive: true, signal });
    signal?.addEventListener('abort', () => header.classList.remove('is-scrolled'), { once: true });

    // Keep the complete navigation in the drawer, even for large custom menus.
    if (source && CSS.supports('selector(:has(*))')) {
      const nav = source.cloneNode(true);
      nav.className = 'navi hf-sky-nav';
      nav.querySelectorAll('[id]').forEach(node => node.removeAttribute('id'));
      nav.querySelectorAll(':scope > .nav > .line').forEach(node => node.remove());
      Array.from(nav.querySelectorAll(':scope > .nav > li')).slice(5).forEach(node => node.remove());
      nav.querySelectorAll('details[open]').forEach(node => { node.open = false; });
      const branches = nav.querySelectorAll(':scope > .nav > li > details');
      const closeOthers = target => {
        branches.forEach(branch => {
          if (branch.open && !branch.contains(target)) branch.open = false;
        });
      };
      const dismiss = event => closeOthers(event.target);
      document.addEventListener('click', dismiss, { signal });
      document.addEventListener('focusin', dismiss, { signal });
      nav.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const branch = event.target.closest('details[open]');
        if (!branch) return;
        branch.open = false;
        branch.querySelector('summary').focus();
      });
      header.querySelector('#header_left')?.after(nav);
      signal?.addEventListener('abort', () => nav.remove(), { once: true });
    }
  }

  const group = stream?.querySelector('.hf-stream-views');
  if (!group) return;
  const buttons = Array.from(group.querySelectorAll('[data-hf-view]'));
  const cards = Array.from(stream.querySelectorAll('.post-list > .single-post'));
  if (!cards.length) return;

  const key = 'hf-home-layout';
  const reduce = matchMedia('(prefers-reduced-motion: reduce)');
  const active = new Set();
  const seen = new WeakSet();
  const canMove = () => !reduce.matches && document.documentElement.dataset.hfMotion === 'full'
    && typeof Element.prototype.animate === 'function';
  let observer;

  const topics = stream.querySelector('.hf-home-topics');
  if (topics && 'ResizeObserver' in window) {
    const items = Array.from(topics.querySelectorAll('.hf-home-topic'));
    const toggle = topics.querySelector('.hf-topic-toggle');
    let firstHidden = -1;
    const expand = expanded => {
      toggle.setAttribute('aria-expanded', String(expanded));
      toggle.setAttribute('aria-label', expanded ? toggle.dataset.collapse : toggle.dataset.expand);
      topics.classList.toggle('is-folded', !toggle.hidden && !expanded);
      items.forEach((item, index) => {
        item.hidden = !expanded && firstHidden >= 0 && index >= firstHidden;
      });
    };
    // Measure actual line breaks with the current font, including translated names.
    const breakAt = () => items.findIndex(item => item.offsetTop !== items[0].offsetTop);
    const measure = () => {
      const expanded = toggle.getAttribute('aria-expanded') === 'true';
      const focused = document.activeElement;
      items.forEach(item => { item.hidden = false; });
      toggle.hidden = true;
      if (breakAt() !== -1) toggle.hidden = false;
      firstHidden = toggle.hidden ? -1 : breakAt();
      expand(!toggle.hidden && (expanded || items.includes(focused)));
      if (focused === toggle) (toggle.hidden ? items[0] : toggle)?.focus({ preventScroll: true });
    };
    toggle.addEventListener('click', event => {
      const open = toggle.getAttribute('aria-expanded') !== 'true';
      expand(open);
      if (open && !event.detail) items[firstHidden]?.focus({ preventScroll: true });
    });
    topics.addEventListener('keydown', event => {
      if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
        expand(false);
        toggle.focus({ preventScroll: true });
      }
    });
    let width = topics.clientWidth;
    const resize = new ResizeObserver(() => {
      if (width === topics.clientWidth) return;
      width = topics.clientWidth;
      measure();
    });
    resize.observe(topics);
    signal?.addEventListener('abort', () => resize.disconnect(), { once: true });
    document.fonts?.ready.then(measure);
    measure();
  }

  function stop() {
    active.forEach(animation => animation.cancel());
    active.clear();
  }

  function reveal(card, order) {
    seen.add(card);
    observer?.unobserve(card);
    if (card.contains(document.activeElement)) return;
    const animation = card.animate([
      { opacity: .45, translate: '0 12px' },
      { opacity: 1, translate: '0 0' },
    ], { duration: 330, delay: Math.min(4, order) * 45, fill: 'backwards', easing: 'cubic-bezier(.1,.8,.3,1)' });
    active.add(animation);
    animation.onfinish = animation.oncancel = () => active.delete(animation);
  }

  function motionChanged() {
    if (!canMove()) {
      stop();
      observer?.disconnect();
      observer = null;
    } else if (!observer && 'IntersectionObserver' in window) {
      observer = new IntersectionObserver(entries => {
        if (!canMove()) return;
        let order = 0;
        entries.forEach(entry => {
          if (entry.isIntersecting && !seen.has(entry.target)) reveal(entry.target, order++);
        });
      });
      cards.forEach(card => {
        if (!seen.has(card)) observer.observe(card);
      });
    }
  }

  function layout(value, remember = false) {
    const view = value === 'list' ? 'list' : 'cards';
    if (stream.dataset.hfLayout === view) return;
    stop();
    stream.dataset.hfLayout = view;
    buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.hfView === view)));
    if (!remember) return;
    try { localStorage.setItem(key, view); } catch (_) { /* Storage is optional. */ }
    if (!canMove()) return;
    cards.filter(card => {
      const rect = card.getBoundingClientRect();
      return rect.bottom > 0 && rect.top < innerHeight;
    }).forEach(reveal);
  }

  buttons.forEach((button, index) => {
    button.addEventListener('click', () => layout(button.dataset.hfView, true));
    button.addEventListener('keydown', event => {
      const last = buttons.length - 1;
      let next;
      switch (event.key) {
        case 'ArrowLeft': next = index ? index - 1 : last; break;
        case 'ArrowRight': next = index === last ? 0 : index + 1; break;
        case 'Home': next = 0; break;
        case 'End': next = last; break;
        default: return;
      }
      event.preventDefault();
      buttons[next].focus({ preventScroll: true });
      layout(buttons[next].dataset.hfView, true);
    });
  });

  let saved;
  try { saved = localStorage.getItem(key); } catch (_) { /* Keep default. */ }
  layout(saved);
  group.hidden = false;
  window.addEventListener('storage', event => {
    if (event.key === key || event.key === null) layout(event.newValue);
  }, { signal });
  document.addEventListener('hf:themechange', motionChanged, { signal });
  if (reduce.addEventListener) reduce.addEventListener('change', motionChanged, { signal });
  else {
    reduce.addListener(motionChanged);
    signal?.addEventListener('abort', () => reduce.removeListener(motionChanged), { once: true });
  }
  signal?.addEventListener('abort', () => observer?.disconnect(), { once: true });
  motionChanged();
})();
