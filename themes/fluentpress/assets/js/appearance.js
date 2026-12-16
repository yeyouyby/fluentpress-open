/* Apply the site defaults and the visitor's preferences before loading styles. */
(function (config) {
  'use strict';

  var root = document.documentElement;
  var modeKey = 'hf-theme';
  var paletteKey = 'hf-accent-palette';
  var motionKey = 'hf-motion';
  var motions = ['full', 'subtle', 'off'];
  var reduceQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
  var modes = ['site', 'system', 'light', 'dark'];
  var darkQuery = window.matchMedia('(prefers-color-scheme: dark)');
  var formatter;
  var offset = /^([+-])(\d{2}):(\d{2})$/.exec(config.timezone);
  if (!offset) {
    try {
      formatter = new Intl.DateTimeFormat('en-GB', { timeZone: config.timezone, hour: 'numeric', hourCycle: 'h23' });
    } catch (error) {
      formatter = null;
    }
  }

  function read(key, allowed, fallback) {
    try {
      var value = window.localStorage.getItem(key);
      return allowed.indexOf(value) >= 0 ? value : fallback;
    } catch (error) {
      return fallback;
    }
  }

  function write(key, value) {
    try {
      if (value === 'site') window.localStorage.removeItem(key);
      else window.localStorage.setItem(key, value);
    } catch (error) {
      // The current page still reflects the visitor's selection.
    }
  }

  var mode = read(modeKey, modes, 'site');
  var palette = read(paletteKey, config.palettes, 'site');
  var motion = read(motionKey, motions, 'site');

  function effectiveMotion() {
    if (reduceQuery.matches) return 'off';
    if (motion !== 'site') return motion;
    return motions.indexOf(config.motion) >= 0 ? config.motion : 'full';
  }

  function siteHour() {
    var now = new Date();
    if (offset) {
      var minutes = (+offset[2] * 60 + +offset[3]) * (offset[1] === '-' ? -1 : 1);
      return new Date(now.getTime() + minutes * 60000).getUTCHours();
    }
    return formatter ? parseInt(formatter.format(now), 10) : now.getUTCHours();
  }

  function effectiveMode() {
    if (mode !== 'site') return mode;
    if (config.mode === 'auto') return 'system';
    if (config.mode === 'light' || config.mode === 'dark') return config.mode;
    if (config.mode === 'compatible' && darkQuery.matches) return 'dark';
    var hour = siteHour();
    var isDark = config.day !== config.night && (config.night < config.day
      ? hour >= config.night && hour < config.day
      : hour >= config.night || hour < config.day);
    return isDark ? 'dark' : 'light';
  }

  function resolvedMode() {
    var active = effectiveMode();
    return active === 'system' ? (darkQuery.matches ? 'dark' : 'light') : active;
  }

  function refresh() {
    var active = effectiveMode();
    if (active === 'system') root.removeAttribute('data-hf-theme');
    else root.setAttribute('data-hf-theme', active);
    root.setAttribute('data-hf-palette', palette === 'site' ? config.palette : palette);
    root.setAttribute('data-hf-motion', effectiveMotion());
    var metas = document.querySelectorAll('[data-hf-theme-color]');
    for (var i = 0; i < metas.length; i++) {
      var chosen = active === 'system' ? metas[i].dataset.hfThemeColor : active;
      metas[i].content = metas[i].getAttribute('data-hf-color-' + chosen);
    }
  }

  window.HFAppearance = {
    mode: function () { return mode; },
    palette: function () { return palette; },
    motion: function () { return motion; },
    effectiveMotion: effectiveMotion,
    resolved: resolvedMode,
    setMode: function (value) {
      mode = modes.indexOf(value) >= 0 ? value : 'site';
      write(modeKey, mode);
      refresh();
      return mode;
    },
    setPalette: function (value) {
      palette = config.palettes.indexOf(value) >= 0 ? value : 'site';
      write(paletteKey, palette);
      refresh();
      return palette;
    },
    setMotion: function (value) {
      motion = motions.indexOf(value) >= 0 ? value : 'site';
      write(motionKey, motion);
      refresh();
      return motion;
    },
    reread: function () {
      mode = read(modeKey, modes, 'site');
      palette = read(paletteKey, config.palettes, 'site');
      motion = read(motionKey, motions, 'site');
      refresh();
    },
    refresh: refresh,
    scheduled: config.mode === 'time' || config.mode === 'compatible'
  };
  refresh();
})(window.HF_APPEARANCE);
