(() => {
  'use strict';

  function render() {
    if (!window.katex) return;
    document.querySelectorAll('.hfc-math-markdown [data-hfc-tex]').forEach(node => {
      const source = node.dataset.hfcTex;
      if (!source || source.length > 2048 || node.classList.contains('hfc-math-markdown__formula--rendered')) return;
      const display = node.dataset.hfcDisplay === '1';
      try {
        window.katex.render(source, node, {
          displayMode: display,
          throwOnError: true,
          trust: false,
          strict: 'ignore',
          maxExpand: 500,
          maxSize: 15,
        });
        node.classList.add('hfc-math-markdown__formula--rendered');
      } catch {
        const delimiter = display ? '$$' : '$';
        node.textContent = delimiter + source + delimiter;
      }
    });
  }

  // Partial navigation can replace an already loaded article without a page reload.
  const opts = window.HFPjax?.signal ? {signal: window.HFPjax.signal} : {};
  document.addEventListener('hf:navigate', render, opts);
  document.addEventListener('fluentpress:render', render, opts);
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', render, { once: true });
  } else {
    render();
  }
})();
