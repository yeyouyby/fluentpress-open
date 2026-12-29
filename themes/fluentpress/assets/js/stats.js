/**
 * 统计图表渲染 —— 原生 SVG/DOM，不依赖 ECharts。
 * 统计面板首次展开时取一次数据，之后复用；失败可重试。
 * 所有文本走 textContent，避免把数据当 HTML 注入。
 */
(function () {
  'use strict';

  var CFG = window.HF_STATS || null;
  var state = { loaded: false, loading: false };
  var SVG_NS = 'http://www.w3.org/2000/svg';

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined && text !== null) n.textContent = String(text);
    return n;
  }

  function svg(tag, attrs) {
    var n = document.createElementNS(SVG_NS, tag);
    Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, String(attrs[k])); });
    return n;
  }

  function mount(id, node) {
    var box = document.getElementById(id);
    if (!box) return;
    var cell = box.closest('.statistic-cell');
    if (cell) {
      var loading = cell.querySelector('.loading-echart');
      if (loading) loading.remove();
    }
    box.textContent = '';
    box.classList.remove('hide');
    box.appendChild(node);
  }

  function emptyBox(msg) {
    return el('div', 'hf-stat-empty', msg);
  }

  /* ---------- 动态日历：周列 × 7 天热力图 ---------- */
  function renderCalendar(d) {
    var i18n = CFG.i18n;
    if (!d || !Array.isArray(d.series) || !d.series.length) return emptyBox(i18n.empty);
    var activityUnit = i18n.activityUnit || i18n.items;
    var counts = {};
    var total = 0;
    d.series.forEach(function (row) {
      counts[row[0]] = row[1];
      total += row[1];
    });
    if (total === 0) return emptyBox(i18n.empty);

    var max = Math.max(1, d.max || 1);
    var wrap = el('div', 'hf-cal');
    var grid = el('div', 'hf-cal__grid');
    grid.setAttribute('role', 'img');
    grid.setAttribute('aria-label', i18n.posts + ' / ' + i18n.comments + ' ' + total);

    var first = new Date(d.range[0] + 'T00:00:00');
    var last = new Date(d.range[1] + 'T00:00:00');
    // 对齐到周首（周一），使每列为一周
    var cursor = new Date(first);
    var shift = (cursor.getDay() + 6) % 7;
    cursor.setDate(cursor.getDate() - shift);

    var months = el('div', 'hf-cal__months');
    var scroll = el('div', 'hf-cal__scroll');
    var lastMonth = -1;
    var week = 0;
    while (cursor <= last) {
      var col = el('div', 'hf-cal__week');
      var startMonth = week === 0 ? first.getMonth() : -1;
      for (var i = 0; i < 7; i++) {
        var key = cursor.getFullYear() + '-' +
          String(cursor.getMonth() + 1).padStart(2, '0') + '-' +
          String(cursor.getDate()).padStart(2, '0');
        var inRange = cursor >= first && cursor <= last;
        var n = inRange ? (counts[key] || 0) : 0;
        var cell = el('span', 'hf-cal__day');
        if (!inRange) {
          cell.classList.add('is-out');
        } else {
          var level = n === 0 ? 0 : Math.min(4, Math.ceil((n / max) * 4));
          cell.setAttribute('data-level', String(level));
          cell.setAttribute('title', key + ' · ' + n + ' ' + activityUnit);
          if (cursor.getDate() === 1) startMonth = cursor.getMonth();
        }
        col.appendChild(cell);
        cursor.setDate(cursor.getDate() + 1);
      }
      // 月份标签按周列序号定位，和下面的热力图共用同一套列宽与同一个滚动容器，
      // 否则标签是等距 flex 行，滚动时与格子完全错位。
      if (startMonth >= 0 && startMonth !== lastMonth) {
        var lab = el('span', 'hf-cal__month', (startMonth + 1) + '月');
        lab.style.gridColumn = String(week + 1);
        months.appendChild(lab);
        lastMonth = startMonth;
      }
      grid.appendChild(col);
      week++;
    }
    months.style.gridTemplateColumns = 'repeat(' + week + ', 10px)';
    scroll.appendChild(months);
    scroll.appendChild(grid);
    wrap.appendChild(scroll);

    var legend = el('div', 'hf-cal__legend');
    legend.appendChild(el('span', 'hf-cal__legend-label', '少'));
    for (var l = 0; l <= 4; l++) {
      var sw = el('span', 'hf-cal__day');
      sw.setAttribute('data-level', String(l));
      legend.appendChild(sw);
    }
    legend.appendChild(el('span', 'hf-cal__legend-label', '多'));
    legend.appendChild(el('span', 'hf-cal__total', total + ' ' + activityUnit));
    wrap.appendChild(legend);
    return wrap;
  }

  /* ---------- 分类雷达图 ---------- */
  function renderRadar(d) {
    if (!d || !Array.isArray(d.indicator) || d.indicator.length < 3) {
      return emptyBox(CFG.i18n.empty);
    }
    var names = d.indicator.map(function (x) { return x.name; });
    var vals = d.series || [];
    var max = Math.max(1, Math.max.apply(null, vals.concat([1])));
    var size = 220, cx = size / 2, cy = size / 2, r = 74;
    var s = svg('svg', { viewBox: '0 0 ' + size + ' ' + size, class: 'hf-radar', role: 'img' });
    var n = names.length;
    function pt(i, ratio) {
      var a = (Math.PI * 2 * i) / n - Math.PI / 2;
      return [cx + Math.cos(a) * r * ratio, cy + Math.sin(a) * r * ratio];
    }
    [0.25, 0.5, 0.75, 1].forEach(function (ratio) {
      var pts = [];
      for (var i = 0; i < n; i++) pts.push(pt(i, ratio).join(','));
      s.appendChild(svg('polygon', { points: pts.join(' '), class: 'hf-radar__ring' }));
    });
    var vpts = [];
    for (var i = 0; i < n; i++) {
      var ratio = Math.max(0.02, (vals[i] || 0) / max);
      vpts.push(pt(i, ratio).join(','));
      var edge = pt(i, 1);
      s.appendChild(svg('line', { x1: cx, y1: cy, x2: edge[0], y2: edge[1], class: 'hf-radar__axis' }));
      var lp = pt(i, 1.16);
      var t = svg('text', { x: lp[0], y: lp[1], class: 'hf-radar__label', 'text-anchor': 'middle', 'dominant-baseline': 'middle' });
      t.textContent = names[i];
      s.appendChild(t);
    }
    s.appendChild(svg('polygon', { points: vpts.join(' '), class: 'hf-radar__area' }));
    return s;
  }

  /* ---------- 柱状图（发布统计 / 分类统计 / 标签统计） ---------- */
  function renderBars(d, opts) {
    if (!d) return emptyBox(CFG.i18n.empty);
    var labels = [], vals = [], colors = null;
    if (opts.mode === 'months') {
      labels = d.xAxis || [];
      vals = d.series || [];
    } else if (opts.mode === 'objects') {
      (d.indicator || []).forEach(function (x) { labels.push(x.name); vals.push(x.value); });
      colors = d.color || null;
    } else {
      labels = d.indicator || [];
      vals = d.series || [];
    }
    if (!labels.length || !vals.some(function (v) { return v > 0; })) {
      return emptyBox(CFG.i18n.empty);
    }
    var max = Math.max.apply(null, vals.concat([1]));
    var list = el('div', 'hf-bars' + (opts.vertical ? ' hf-bars--v' : ''));
    labels.forEach(function (name, i) {
      var row = el('div', 'hf-bars__row');
      var lab = el('span', 'hf-bars__label', name);
      lab.setAttribute('title', name);
      var track = el('span', 'hf-bars__track');
      var bar = el('span', 'hf-bars__bar');
      var pct = Math.round(((vals[i] || 0) / max) * 100);
      if (opts.vertical) {
        bar.style.height = pct + '%';
      } else {
        bar.style.width = pct + '%';
      }
      if (colors && colors[i]) bar.style.background = colors[i];
      track.appendChild(bar);
      var num = el('span', 'hf-bars__value', vals[i] || 0);
      row.appendChild(lab);
      row.appendChild(track);
      row.appendChild(num);
      row.setAttribute('title', name + ' · ' + (vals[i] || 0) + ' ' + CFG.i18n.items);
      list.appendChild(row);
    });
    return list;
  }

  function renderAll(data) {
    mount('post-calendar', renderCalendar(data.calendar));
    mount('category-radar', renderRadar(data.radar));
    mount('posts-chart', renderBars(data.posts, { mode: 'months', vertical: false }));
    mount('categories-chart', renderBars(data.categories, { mode: 'objects' }));
    mount('tags-chart', renderBars(data.tags, { mode: 'plain' }));
  }

  function fail() {
    ['post-calendar', 'category-radar', 'posts-chart', 'categories-chart', 'tags-chart'].forEach(function (id) {
      var box = document.getElementById(id);
      if (!box) return;
      var cell = box.closest('.statistic-cell');
      if (cell) {
        var loading = cell.querySelector('.loading-echart');
        if (loading) loading.remove();
      }
      box.textContent = '';
      box.classList.remove('hide');
      var wrap = el('div', 'hf-stat-empty');
      wrap.appendChild(el('span', null, CFG.i18n.failed + ' '));
      var retry = el('button', 'hf-btn hf-btn--subtle', '重试');
      retry.type = 'button';
      retry.addEventListener('click', load);
      wrap.appendChild(retry);
      box.appendChild(wrap);
    });
  }

  function load() {
    if (!CFG || state.loaded || state.loading) return;
    state.loading = true;
    var url = CFG.api + '?action=' + encodeURIComponent(CFG.action);
    fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('http ' + r.status)); })
      .then(function (j) {
        if (!j || !j.success || !j.data) throw new Error('bad payload');
        renderAll(j.data);
        state.loaded = true;
        state.loading = false;
      })
      .catch(function () { state.loading = false; fail(); });
  }

  function bindPanel() {
    var trigger = document.getElementById('statistic_pane');
    if (!trigger) return;
    // 与 CSS 的 .dropdown:hover 和 :focus-within 一致。顶栏在 PJAX 跳转时保留。
    var panel = trigger.closest('.dropdown') || trigger;
    panel.addEventListener('mouseenter', load);
    panel.addEventListener('focusin', load);
    trigger.addEventListener('click', load);
    // defer 脚本执行前，鼠标可能已经停在统计入口上。
    if (panel.matches(':hover, :focus-within, .open')) load();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindPanel, { once: true });
  } else {
    bindPanel();
  }
  window.HF_STATS_RENDER = load;
})();
