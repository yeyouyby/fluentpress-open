(() => {
  const panel = document.querySelector('[data-hf-quotes]');
  const signal = window.HFPjax?.signal;
  if (!panel) return;

  const figures = Array.from(panel.querySelectorAll('[data-hf-quote]'));
  const controls = panel.querySelector('[data-hf-quote-controls]');
  const toggle = panel.querySelector('[data-hf-quote-toggle]');
  const playIcon = toggle.querySelector('[data-hf-quote-play]');
  const pauseIcon = toggle.querySelector('[data-hf-quote-pause]');
  const status = panel.querySelector('[data-hf-quote-status]');
  const copy = panel.querySelector('[data-hf-quote-copy]');
  const feedback = panel.querySelector('[data-hf-quote-feedback]');
  const reduction = window.matchMedia('(prefers-reduced-motion: reduce)');
  const root = document.documentElement;
  let position = 0;
  let paused = false;
  let hovering = false;
  let inView = !('IntersectionObserver' in window);
  let timer;
  let toggleIntent = null;
  let feedbackTimer;

  if (figures.length < 2) return;

  function quietMotion() {
    return reduction.matches || ['off', 'subtle'].includes(root.dataset.hfMotion);
  }

  function schedule() {
    if (signal?.aborted) return;
    clearTimeout(timer);
    const quiet = quietMotion();
    const stopped = quiet || paused;
    toggle.hidden = quiet;
    toggle.setAttribute('aria-label', stopped ? panel.dataset.playLabel : panel.dataset.pauseLabel);
    playIcon.hidden = !stopped;
    pauseIcon.hidden = stopped;

    if (!stopped && !hovering && !document.hidden && inView) {
      timer = setTimeout(() => change(1), 10000);
    }
  }

  function currentText() {
    const figure = figures[position];
    const text = figure.querySelector('[data-hf-quote-text]').textContent.trim();
    const credit = figure.querySelector('[data-hf-quote-credit]')?.textContent.trim();
    return credit ? `${text}\n— ${credit}` : text;
  }

  function change(step, manual = false) {
    feedback.hidden = true;
    figures[position].hidden = true;
    position = (position + step + figures.length) % figures.length;
    panel.setAttribute('data-hf-quote-animate', '');
    figures[position].hidden = false;
    if (manual) {
      paused = true;
      status.textContent = currentText();
    }
    schedule();
  }

  panel.querySelector('[data-hf-quote-prev]').addEventListener('click', () => change(-1, true));
  panel.querySelector('[data-hf-quote-next]').addEventListener('click', () => change(1, true));
  toggle.addEventListener('pointerdown', () => { toggleIntent = !paused; });
  toggle.addEventListener('pointercancel', () => { toggleIntent = null; });
  toggle.addEventListener('click', (event) => {
    paused = event.detail && toggleIntent !== null ? toggleIntent : !paused;
    toggleIntent = null;
    schedule();
  });

  controls.addEventListener('keydown', (event) => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    event.preventDefault();
    change(event.key === 'ArrowRight' ? 1 : -1, true);
  });

  if (navigator.clipboard?.writeText) {
    copy.hidden = false;
    copy.addEventListener('click', async () => {
      clearTimeout(feedbackTimer);
      try {
        await navigator.clipboard.writeText(currentText());
        status.textContent = panel.dataset.copySuccess;
      } catch {
        status.textContent = panel.dataset.copyError;
      }
      feedback.textContent = status.textContent;
      feedback.hidden = false;
      feedbackTimer = setTimeout(() => { feedback.hidden = true; }, 2300);
    });
  }

  panel.addEventListener('focusin', (event) => {
    if (panel.contains(event.relatedTarget)) return;
    paused = true;
    schedule();
  });
  panel.addEventListener('pointerenter', (event) => {
    if (event.pointerType !== 'mouse') return;
    hovering = true;
    schedule();
  });
  panel.addEventListener('pointerleave', () => {
    hovering = false;
    schedule();
  });

  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(([entry]) => {
      inView = entry.isIntersecting;
      schedule();
    }, { threshold: 0.5 });
    observer.observe(panel);
    signal?.addEventListener('abort', () => observer.disconnect(), { once: true });
  }

  document.addEventListener('visibilitychange', schedule, { signal });
  if (reduction.addEventListener) reduction.addEventListener('change', schedule, { signal });
  else {
    reduction.addListener(schedule);
    signal?.addEventListener('abort', () => reduction.removeListener(schedule), { once: true });
  }
  const motionObserver = new MutationObserver(schedule);
  motionObserver.observe(root, { attributeFilter: ['data-hf-motion'] });
  signal?.addEventListener('abort', () => {
    clearTimeout(timer);
    clearTimeout(feedbackTimer);
    motionObserver.disconnect();
  }, { once: true });
  controls.hidden = false;
  schedule();
})();
