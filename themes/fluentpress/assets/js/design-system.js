/**
 * FluentPress — 设计系统运行时（原生 ES2019+，无框架 / 无 jQuery / 无第三方库）
 *
 * 职责：
 *   1) 重用 appearance.js 的配色和日夜模式，并同步前台控件。
 *   2) Reveal 局部高光与滑块选中范围。
 *
 * 动效遵循 prefers-reduced-motion：减动效时 reveal 完全不启用。
 */
(function () {
  'use strict';

  var doc = document;
  var root = doc.documentElement;
  var appearance = window.HFAppearance;
  var darkQuery = window.matchMedia('(prefers-color-scheme: dark)');
  var motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  var lastMode = '';

  function resolvedTheme() {
    return appearance ? appearance.resolved() : (root.dataset.hfTheme || (darkQuery.matches ? 'dark' : 'light'));
  }

  function syncAppearance() {
    if (!appearance) return;
    appearance.refresh();
    var mode = appearance.mode();
    var palette = appearance.palette();
    var resolved = resolvedTheme();
    var motion = appearance.motion();
    var effectiveMotion = appearance.effectiveMotion();
    doc.querySelectorAll('[data-hf-theme-set]').forEach(function (item) {
      item.setAttribute('aria-pressed', String(item.dataset.hfThemeSet === mode));
    });
    doc.querySelectorAll('[data-hf-palette-select]').forEach(function (item) {
      item.setAttribute('aria-pressed', String(item.dataset.hfPaletteSelect === palette));
    });
    doc.querySelectorAll('[data-hf-motion-select]').forEach(function (item) {
      item.setAttribute('aria-pressed', String(item.dataset.hfMotionSelect === motion));
    });
    var key = mode + '/' + resolved + '/' + palette + '/' + motion + '/' + effectiveMotion;
    if (lastMode !== key) {
      lastMode = key;
      doc.dispatchEvent(new CustomEvent('hf:themechange', {
        detail: { mode: mode, resolved: resolved, palette: root.dataset.hfPalette, motion: effectiveMotion },
        bubbles: true
      }));
    }
  }

  function setTheme(value) {
    if (!appearance) return 'site';
    var mode = appearance.setMode(value);
    syncAppearance();
    return mode;
  }

  function setPalette(value) {
    if (!appearance) return 'site';
    var palette = appearance.setPalette(value);
    syncAppearance();
    return palette;
  }

  doc.addEventListener('click', function (event) {
    var element = event.target;
    if (!element || typeof element.closest !== 'function') return;
    var palette = element.closest('[data-hf-palette-select]');
    if (palette) {
      setPalette(palette.dataset.hfPaletteSelect);
      return;
    }
    var motion = element.closest('[data-hf-motion-select]');
    if (motion && appearance) {
      appearance.setMotion(motion.dataset.hfMotionSelect);
      syncAppearance();
      onMotionChange();
      return;
    }
    var mode = element.closest('[data-hf-theme-set]');
    if (mode) setTheme(mode.dataset.hfThemeSet);
  });

  if (typeof darkQuery.addEventListener === 'function') darkQuery.addEventListener('change', syncAppearance);
  else if (typeof darkQuery.addListener === 'function') darkQuery.addListener(syncAppearance);

  window.addEventListener('storage', function (event) {
    if (!appearance || (event.key !== null && ['hf-theme', 'hf-accent-palette', 'hf-motion'].indexOf(event.key) < 0)) return;
    appearance.reread();
    syncAppearance();
    onMotionChange();
  });

  if (appearance && appearance.scheduled) {
    window.setInterval(function () {
      if (!doc.hidden && appearance.mode() === 'site') syncAppearance();
    }, 30000);
    doc.addEventListener('visibilitychange', function () {
      if (!doc.hidden) syncAppearance();
    });
  }

  /* ---------- Reveal 高光 ---------- */

  var revealOn = !(motionQuery && motionQuery.matches);
  var pending = null;
  var rafId = 0;

  function resetReveal(el) {
    el.style.setProperty('--hf-reveal-x', '-100%');
    el.style.setProperty('--hf-reveal-y', '-100%');
  }

  function flushReveal() {
    rafId = 0;
    if (!pending) return;
    var job = pending;
    pending = null;
    var rect = job.el.getBoundingClientRect();
    if (!rect.width || !rect.height) return;
    job.el.style.setProperty('--hf-reveal-x', (job.x - rect.left).toFixed(1) + 'px');
    job.el.style.setProperty('--hf-reveal-y', (job.y - rect.top).toFixed(1) + 'px');
  }

  function trackReveal(ev) {
    if (!revealOn) return;
    var t = ev.target;
    if (!t || typeof t.closest !== 'function') return;
    var el = t.closest('.hf-reveal');
    if (!el) return;
    pending = { el: el, x: ev.clientX, y: ev.clientY };
    if (!rafId) rafId = window.requestAnimationFrame(flushReveal);
  }

  function leaveReveal(ev) {
    var t = ev.target;
    if (!t || typeof t.closest !== 'function') return;
    var el = t.closest('.hf-reveal');
    if (!el) return;
    var to = ev.relatedTarget;
    if (to && typeof el.contains === 'function' && el.contains(to)) return;
    resetReveal(el);
  }

  /* pointerover + pointermove 双监听：进入即定位，移动时 rAF 节流 */
  doc.addEventListener('pointerover', trackReveal, { passive: true });
  doc.addEventListener('pointermove', trackReveal, { passive: true });
  doc.addEventListener('pointerout', leaveReveal, { passive: true });
  doc.addEventListener('pointercancel', leaveReveal, { passive: true });

  function onMotionChange() {
    syncAppearance();
    revealOn = !motionQuery.matches && (!appearance || appearance.effectiveMotion() === 'full');
    if (revealOn) return;
    if (rafId) {
      window.cancelAnimationFrame(rafId);
      rafId = 0;
    }
    pending = null;
    var nodes = doc.querySelectorAll('.hf-reveal');
    for (var i = 0; i < nodes.length; i++) resetReveal(nodes[i]);
  }

  if (motionQuery) {
    if (typeof motionQuery.addEventListener === 'function') motionQuery.addEventListener('change', onMotionChange);
    else if (typeof motionQuery.addListener === 'function') motionQuery.addListener(onMotionChange);
  }

  /* ---------- Slider 已选段 ---------- */

  function syncSlider(el) {
    var min = parseFloat(el.min);
    var max = parseFloat(el.max);
    var val = parseFloat(el.value);
    if (!isFinite(min)) min = 0;
    if (!isFinite(max)) max = 100;
    if (!isFinite(val)) val = min;
    var pct = max > min ? ((val - min) / (max - min)) * 100 : 0;
    if (pct < 0) pct = 0;
    if (pct > 100) pct = 100;
    el.style.setProperty('--hf-slider-fill', pct.toFixed(2) + '%');
  }

  function syncSliders(scope) {
    var nodes = (scope || doc).querySelectorAll('input[type="range"].hf-slider');
    for (var i = 0; i < nodes.length; i++) syncSlider(nodes[i]);
  }

  doc.addEventListener(
    'input',
    function (ev) {
      var t = ev.target;
      if (t && t.matches && t.matches('input[type="range"].hf-slider')) syncSlider(t);
    },
    { passive: true }
  );

  doc.addEventListener(
    'change',
    function (ev) {
      var t = ev.target;
      if (t && t.matches && t.matches('input[type="range"].hf-slider')) syncSlider(t);
    },
    { passive: true }
  );

  /* ---------- 启动 ---------- */

  function ready() {
    syncAppearance();
    syncSliders(doc);
    onMotionChange();
  }

  if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', ready, { once: true });
  else ready();

  window.HF = window.HF || {};
  window.HF.setTheme = setTheme;
  window.HF.getTheme = function () { return appearance ? appearance.mode() : 'site'; };
  window.HF.setPalette = setPalette;
  window.HF.resolvedTheme = resolvedTheme;
  window.HF.syncSliders = syncSliders;
  window.HF.revealEnabled = function () {
    return revealOn;
  };
})();
