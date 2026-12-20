/** Rotate the decorative homepage art without blocking the reading interface. */
(() => {
  const hero = document.querySelector('[data-hf-home-covers]');
  const signal = window.HFPjax?.signal;
  if (!hero) return;

  let image = hero.querySelector('[data-hf-cover-active]');
  const controls = hero.querySelector('[data-hf-cover-controls]');
  const toggle = controls.querySelector('[data-hf-cover-toggle]');
  const choices = Array.from(controls.querySelectorAll('[data-hf-cover-choice]'));
  const status = hero.querySelector('[data-hf-cover-status]');
  const images = JSON.parse(hero.querySelector('[data-hf-cover-items]').textContent);
  const reduction = window.matchMedia('(prefers-reduced-motion: reduce)');
  const forcedColors = window.matchMedia('(forced-colors: active)');
  const root = document.documentElement;
  const interval = 12000;
  let current = 0;
  let target = null;
  let timer;
  let request = 0;
  let paused = false;
  let hovered = false;
  let inView = !('IntersectionObserver' in window);
  let pointerIntent = null;
  let transition = null;
  let swipeStart = null;
  const failed = new Set();

  function quiet() {
    return reduction.matches || forcedColors.matches || root.dataset.hfMotion === 'off' || root.dataset.hfMotion === 'subtle';
  }

  function running() {
    return !quiet() && !paused && !hovered && !document.hidden && inView;
  }

  function schedule() {
    if (signal?.aborted) return;
    clearTimeout(timer);
    controls.removeAttribute('data-timing');
    const motionOff = quiet();
    if (motionOff) transition?.cancel();
    toggle.hidden = motionOff;
    toggle.setAttribute('aria-label', paused ? hero.dataset.coverPlayLabel : hero.dataset.coverPauseLabel);
    toggle.querySelector('[data-hf-cover-play-icon]').hidden = !paused;
    toggle.querySelector('[data-hf-cover-pause-icon]').hidden = paused;
    if (target === null && running() && failed.size < images.length - 1) {
      controls.setAttribute('data-timing', '');
      timer = setTimeout(() => move(1), interval);
    }
  }

  function findNext(step) {
    let index = target ?? current;
    for (let count = 1; count < images.length; ++count) {
      index = (index + step + images.length) % images.length;
      if (!failed.has(index)) return index;
    }
    return current;
  }

  function place(next, index, manual) {
    transition?.cancel();
    const previous = image;
    previous.removeAttribute('data-hf-cover-active');
    next.setAttribute('data-hf-cover-active', '');
    previous.after(next);
    image = next;
    current = index;
    const label = controls.querySelector('[data-hf-scene-label]');
    if (label) label.textContent = images[index].label;
    choices.forEach((button, i) => button.setAttribute('aria-current', String(i === current)));
    if (!quiet() && typeof next.animate === 'function') {
      transition = next.animate([
        { opacity: 0, transform: 'scale(1.035)' },
        { opacity: 1, transform: 'scale(1)' },
      ], { duration: 550, easing: 'cubic-bezier(.2,.65,.25,1)' });
      transition.finished.catch(() => {}).finally(() => previous.remove());
    } else {
      previous.remove();
    }
    if (manual) status.textContent = images[index].label;
  }

  function move(step, manual = false) {
    selectCover(findNext(step), manual);
  }

  function selectCover(index, manual) {
    if (manual) paused = true;
    if (index === current) {
      request += 1;
      target = null;
      schedule();
      return;
    }
    target = index;
    const generation = ++request;
    schedule();

    const item = images[index];
    const next = document.createElement('img');
    next.className = image.className;
    next.alt = '';
    next.width = item.width;
    next.height = item.height;
    next.decoding = 'async';
    next.sizes = image.sizes;
    next.addEventListener('load', async () => {
      if (generation !== request) return;
      if (typeof next.decode === 'function') await next.decode().catch(() => {});
      if (generation !== request) return;
      target = null;
      if (manual || running()) place(next, index, manual);
      schedule();
    }, { once: true });
    next.addEventListener('error', () => {
      if (generation !== request) return;
      target = null;
      failed.add(index);
      choices[index].disabled = true;
      schedule();
    }, { once: true });
    if (item.srcset) next.srcset = item.srcset;
    next.src = item.src;
  }

  controls.querySelector('[data-hf-cover-prev]').addEventListener('click', () => move(-1, true));
  controls.querySelector('[data-hf-cover-next]').addEventListener('click', () => move(1, true));
  choices.forEach((button, index) => {
    button.addEventListener('click', () => selectCover(index, true));
  });
  hero.addEventListener('touchstart', event => {
    const onControl = event.target.closest('a, button, input, form');
    swipeStart = !onControl && event.touches.length === 1 ? event.touches[0] : null;
  }, { passive: true });
  hero.addEventListener('touchcancel', () => { swipeStart = null; });
  hero.addEventListener('touchend', event => {
    if (!swipeStart) return;
    const end = event.changedTouches[0];
    const dx = end.clientX - swipeStart.clientX;
    const dy = end.clientY - swipeStart.clientY;
    swipeStart = null;
    if (Math.abs(dx) >= 48 && Math.abs(dx) > 2 * Math.abs(dy)) move(dx < 0 ? 1 : -1, true);
  }, { passive: true });
  controls.addEventListener('keydown', event => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    move(event.key === 'ArrowRight' ? 1 : -1, true);
  });
  toggle.addEventListener('pointerdown', () => { pointerIntent = !paused; });
  toggle.addEventListener('pointercancel', () => { pointerIntent = null; });
  toggle.addEventListener('click', event => {
    paused = event.detail && pointerIntent !== null ? pointerIntent : !paused;
    pointerIntent = null;
    schedule();
  });

  hero.addEventListener('focusin', event => {
    if (!hero.contains(event.relatedTarget)) {
      paused = true;
      schedule();
    }
  });
  hero.addEventListener('pointerenter', event => {
    if (event.pointerType === 'mouse') {
      hovered = true;
      schedule();
    }
  });
  hero.addEventListener('pointerleave', () => {
    hovered = false;
    schedule();
  });
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(([entry]) => {
      inView = entry.isIntersecting;
      schedule();
    });
    observer.observe(hero);
    signal?.addEventListener('abort', () => observer.disconnect(), { once: true });
  }
  document.addEventListener('visibilitychange', schedule, { signal });
  [reduction, forcedColors].forEach(preference => {
    if (preference.addEventListener) preference.addEventListener('change', schedule, { signal });
    else {
      preference.addListener(schedule);
      signal?.addEventListener('abort', () => preference.removeListener(schedule), { once: true });
    }
  });
  const motionObserver = new MutationObserver(schedule);
  motionObserver.observe(root, { attributeFilter: ['data-hf-motion'] });
  signal?.addEventListener('abort', () => {
    clearTimeout(timer);
    motionObserver.disconnect();
  }, { once: true });
  controls.hidden = false;
  schedule();
})();
