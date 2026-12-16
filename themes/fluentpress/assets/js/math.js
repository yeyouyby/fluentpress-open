(function () {
  'use strict';

  function renderMath() {
    if (typeof window.renderMathInElement !== 'function') return;
    document.querySelectorAll('.entry-content').forEach(function (content) {
      window.renderMathInElement(content, {
        delimiters: [
          { left: '$$', right: '$$', display: true },
          { left: '\\[', right: '\\]', display: true },
          { left: '\\(', right: '\\)', display: false },
          { left: '$', right: '$', display: false }
        ],
        ignoredClasses: ['hfc-math-markdown'],
        trust: false,
        maxExpand: 500,
        maxSize: 24,
        throwOnError: false
      });
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renderMath, { once: true });
  } else {
    renderMath();
  }
})();
