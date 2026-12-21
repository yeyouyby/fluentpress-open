/**
 * 组件交互 —— 原主题依赖 bootstrap/mdui 的 data-* 行为，此处用原生事件委托实现。
 * 覆盖：dropdown / tab / collapse / data-toggle-class DSL / ui-toggle-class /
 *       移动抽屉 / 返回顶部 / 模态关闭 / 原生 tooltip 兜底。
 */
(function () {
  'use strict';

  var SEL_DROPDOWN = '[data-toggle="dropdown"]';
  var SEL_TAB = '[data-toggle="tab"]';
  var SEL_COLLAPSE = '[data-toggle="collapse"]';
  var SEL_MODAL = '[data-toggle="modal"]';
  var modalOpener = null;
  var settings = window.LocalConst || {};
  var drawer = document.getElementById('aside');
  var drawerTrigger = document.querySelector('.aside-toggle');
  var drawerWidth = window.matchMedia('(max-width: 991px)');

  function targetElement(target) {
    if (!target || target.charAt(0) !== '#') return null;
    return document.getElementById(target.slice(1));
  }

  function modalControls(modal) {
    var selectors = 'a[href], button, input, select, textarea, details > summary:first-of-type, [tabindex]';
    return qsa(selectors, modal).filter(function (control) {
      return control.tabIndex >= 0 && !control.disabled && control.getClientRects().length > 0
        && !control.closest('details:not([open]) > :not(summary)')
        && window.getComputedStyle(control).visibility === 'visible';
    });
  }

  function visibleModal() {
    return document.querySelector('.modal.in, .modal.show, .modal:target');
  }

  function closeModal(modal, restoreFocus) {
    modal.classList.remove('in', 'show');
    if (location.hash === '#' + modal.id) {
      history.replaceState(history.state, '', location.pathname + location.search);
    }
    if (restoreFocus && modalOpener && modalOpener.isConnected) {
      modalOpener.focus();
    }
    modalOpener = null;
  }

  function openModal(trigger) {
    var modal = targetElement(trigger.getAttribute('data-target') || trigger.hash);
    if (!modal || !modal.classList.contains('modal')) return false;
    var alreadyOpen = visibleModal();
    if (alreadyOpen && alreadyOpen !== modal) closeModal(alreadyOpen, false);
    modalOpener = trigger;
    modal.classList.add('in');
    var first = modal.querySelector('input[type="search"]') || modalControls(modal)[0] || modal;
    first.focus();
    return true;
  }

  function qsa(sel, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(sel));
  }

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined && text !== null) n.textContent = String(text);
    return n;
  }

  function closeDropdowns(except) {
    qsa('.dropdown.open').forEach(function (d) {
      if (d !== except) {
        d.classList.remove('open');
        var t = d.querySelector(SEL_DROPDOWN);
        if (t) t.setAttribute('aria-expanded', 'false');
      }
    });
  }

  function toggleDropdown(trigger) {
    var wrap = trigger.closest('.dropdown');
    if (!wrap) return;
    var willOpen = !wrap.classList.contains('open');
    closeDropdowns(wrap);
    wrap.classList.toggle('open', willOpen);
    trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
  }

  function activateTab(link) {
    var target = link.getAttribute('data-target') || link.getAttribute('href');
    var pane = targetElement(target);
    if (!pane) return;

    var list = link.closest('.nav, [role="tablist"]');
    if (list) {
      qsa('[data-toggle="tab"]', list).forEach(function (a) {
        var on = a === link;
        a.classList.toggle('active', on);
        a.setAttribute('aria-selected', on ? 'true' : 'false');
        if (a.getAttribute('role') === 'tab') a.tabIndex = on ? 0 : -1;
        if (a.parentElement) a.parentElement.classList.toggle('active', on);
      });
    }
    var container = pane.parentElement;
    if (container) {
      qsa('.tab-pane', container).forEach(function (p) {
        var on = p === pane;
        p.classList.toggle('active', on);
        p.classList.toggle('in', on);
      });
    }
  }

  function toggleCollapse(trigger) {
    var target = trigger.getAttribute('data-target');
    var pane = target ? document.querySelector(target) : trigger.nextElementSibling;
    if (!pane) return;
    var open = !pane.classList.contains('in');
    pane.classList.toggle('in', open);
    pane.classList.toggle('collapse-open', open);
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  /** 原主题 DSL：".settings=active, .settings-icon=animate-spin-span, .tocify-mobile-panel=false" */
  function applyToggleClass(spec) {
    if (!spec) return;
    spec.split(',').forEach(function (part) {
      var kv = part.split('=');
      if (kv.length !== 2) return;
      var sel = kv[0].trim();
      var cls = kv[1].trim();
      qsa(sel).forEach(function (el) {
        if (cls === 'false') {
          el.classList.remove('active', 'open', 'in', 'show');
          el.setAttribute('aria-hidden', 'true');
        } else if (cls === 'true') {
          el.classList.add('active');
          el.setAttribute('aria-hidden', 'false');
        } else {
          var on = !el.classList.contains(cls);
          el.classList.toggle(cls, on);
          if (el.hasAttribute('aria-hidden')) el.setAttribute('aria-hidden', on ? 'false' : 'true');
        }
      });
    });
  }

  function usesDrawer() {
    return drawerWidth.matches || (CSS.supports('selector(:has(*))') && !!document.querySelector('.hf-home--night'));
  }

  function isDrawerOpen() {
    return drawer && usesDrawer() && drawer.classList.contains('off-screen');
  }

  function toggleDrawer(force, moveFocus) {
    if (!drawer || !drawerTrigger) return;
    var wasOpen = drawer.classList.contains('off-screen');
    var open = usesDrawer() && (typeof force === 'boolean' ? force : !wasOpen);
    drawer.classList.toggle('off-screen', open);
    drawerTrigger.setAttribute('aria-expanded', String(open));
    if (moveFocus && open !== wasOpen) {
      var control = open ? drawer.querySelector('[data-hf-aside-dismiss]') : drawerTrigger;
      if (control) control.focus({ preventScroll: true });
      if (open && control && document.activeElement !== control) {
        window.requestAnimationFrame(function () {
          window.requestAnimationFrame(function () {
            if (isDrawerOpen() && (document.activeElement === drawerTrigger || document.activeElement === document.body)) {
              control.focus({ preventScroll: true });
            }
          });
        });
      }
    }
  }

  if (drawer && drawerTrigger) {
    document.documentElement.classList.add('hf-drawer-ready');
    drawerTrigger.setAttribute('role', 'button');
    toggleDrawer(location.hash === '#aside', false);
    var resetDrawer = function () { toggleDrawer(false, false); };
    if (drawerWidth.addEventListener) drawerWidth.addEventListener('change', resetDrawer);
    else drawerWidth.addListener(resetDrawer);
  }

  document.addEventListener('click', function (ev) {
    var t = ev.target;
    if (!(t instanceof Element)) return;

    if (drawerTrigger && t.closest('.aside-toggle') === drawerTrigger) {
      ev.preventDefault();
      toggleDrawer(!isDrawerOpen(), true);
      closeDropdowns(null);
      return;
    }

    if (t.closest('[data-hf-aside-dismiss]')) {
      ev.preventDefault();
      toggleDrawer(false, true);
      closeDropdowns(null);
      return;
    }

    var modalTrigger = t.closest(SEL_MODAL);
    if (modalTrigger && openModal(modalTrigger)) {
      ev.preventDefault();
      return;
    }

    var modal = visibleModal();
    var close = t.closest('[data-dismiss="modal"]');
    if (modal && (t === modal || (close && modal.contains(close)))) {
      ev.preventDefault();
      closeModal(modal, true);
      return;
    }

    var dd = t.closest(SEL_DROPDOWN);
    if (dd) {
      ev.preventDefault();
      toggleDropdown(dd);
      return;
    }

    var tab = t.closest(SEL_TAB);
    if (tab) {
      ev.preventDefault();
      activateTab(tab);
      return;
    }

    var col = t.closest(SEL_COLLAPSE);
    if (col) {
      ev.preventDefault();
      toggleCollapse(col);
      return;
    }

    var tc = t.closest('[data-toggle-class]');
    if (tc) {
      ev.preventDefault();
      applyToggleClass(tc.getAttribute('data-toggle-class'));
      return;
    }

    var ut = t.closest('[ui-toggle-class]');
    if (ut) {
      ev.preventDefault();
      var cls = ut.getAttribute('ui-toggle-class');
      var sel = ut.getAttribute('target');
      var targets = sel ? qsa(sel) : [];
      if (!targets.length) targets = [document.getElementById('aside')].filter(Boolean);
      targets.forEach(function (el) { el.classList.toggle(cls); });
      return;
    }

    if (t.closest('.off-screen-toggle')) {
      ev.preventDefault();
      toggleDrawer(false, true);
      return;
    }

    if (t.closest('.topButton')) {
      ev.preventDefault();
      var reduced = document.documentElement.dataset.hfMotion !== 'full'
        || window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      window.scrollTo({ top: 0, behavior: !reduced && settings.SMOOTH_SCROLL ? 'smooth' : 'auto' });
      return;
    }

    if (!t.closest('.dropdown')) closeDropdowns(null);
  });

  document.addEventListener('keydown', function (ev) {
    var modal = visibleModal();
    var target = ev.target instanceof Element ? ev.target : null;
    var formControl = target && target.closest('input, textarea, select, [contenteditable]');
    if (ev.key === ' ' && target && target === drawerTrigger) {
      ev.preventDefault();
      toggleDrawer(!isDrawerOpen(), true);
      return;
    }
    if (ev.key === '/' && !modal && !formControl && !ev.altKey && !ev.metaKey && !ev.ctrlKey && !ev.isComposing) {
      var search = qsa('[data-toggle="modal"][aria-controls="search_modal"]').find(function (control) {
        return control.getClientRects().length > 0;
      }) || document.getElementById('search_input');
      if (search) {
        ev.preventDefault();
        if (search.matches('input')) search.focus();
        else openModal(search);
      }
      return;
    }
    if (ev.key === 'ArrowDown' && target && target.matches(SEL_DROPDOWN)) {
      var parent = target.closest('.dropdown');
      if (!parent) return;
      ev.preventDefault();
      if (!parent.classList.contains('open')) toggleDropdown(target);
      var first = modalControls(parent.querySelector('.dropdown-menu') || parent).filter(function (control) {
        return control !== target;
      })[0];
      if (first) first.focus();
      return;
    }
    if (ev.key === 'Escape') {
      if (modal) {
        ev.preventDefault();
        closeModal(modal, true);
      } else {
        var activeDropdown = target && target.closest('.dropdown.open');
        var trigger = activeDropdown && activeDropdown.querySelector(SEL_DROPDOWN);
        closeDropdowns(null);
        if (trigger) {
          ev.preventDefault();
          trigger.focus();
        } else if (isDrawerOpen()) {
          ev.preventDefault();
          toggleDrawer(false, true);
        }
      }
      return;
    }

    var focusContainer = modal || (isDrawerOpen() ? drawer : null);
    if (ev.key === 'Tab' && focusContainer) {
      var controls = modalControls(focusContainer);
      var first = controls[0] || focusContainer;
      var last = controls[controls.length - 1] || focusContainer;
      var active = document.activeElement;
      if (!focusContainer.contains(active) || (ev.shiftKey ? active === first : active === last)) {
        ev.preventDefault();
        (ev.shiftKey ? last : first).focus();
      }
      return;
    }

    var tab = ev.target instanceof Element && ev.target.closest('[role="tab"][data-toggle="tab"]');
    var list = tab && tab.closest('[role="tablist"]');
    if (!list || ['ArrowLeft', 'ArrowRight', 'Home', 'End'].indexOf(ev.key) === -1) return;
    var tabs = qsa('[role="tab"][data-toggle="tab"]', list);
    var index = tabs.indexOf(tab);
    if (ev.key === 'Home') index = 0;
    else if (ev.key === 'End') index = tabs.length - 1;
    else index = (index + (ev.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
    ev.preventDefault();
    activateTab(tabs[index]);
    tabs[index].focus();
  });

  qsa('[role="tablist"] [role="tab"][data-toggle="tab"]').forEach(function (tab) {
    var selected = tab.getAttribute('aria-selected') === 'true' || tab.classList.contains('active');
    tab.tabIndex = selected ? 0 : -1;
  });

  qsa('[data-hf-avatar] > img').forEach(function (image) {
    function useFallback() {
      var fallback = image.parentElement.querySelector('.hf-avatar-fallback');
      if (!fallback) return;
      image.hidden = true;
      fallback.hidden = false;
    }
    image.addEventListener('error', useFallback, { once: true });
    if (image.complete && image.naturalWidth === 0) useFallback();
  });

  // data-original-title 是原主题的 tooltip 文案，降级为原生 title 保证可访问
  qsa('[data-original-title]').forEach(function (el) {
    if (!el.getAttribute('title')) {
      el.setAttribute('title', el.getAttribute('data-original-title'));
    }
  });

  /** 倒计时：读 data-hf-countdown（Unix 秒），原生驱动，页面隐藏时停表 */
  function initCountdowns(signal) {
    var nodes = qsa('[data-hf-countdown]');
    if (!nodes.length) return;
    var items = nodes.map(function (el) {
      return { el: el, end: parseInt(el.getAttribute('data-hf-countdown'), 10) || 0, done: false };
    });
    function paint() {
      var now = Math.floor(Date.now() / 1000);
      items.forEach(function (it) {
        if (it.done) return;
        var left = Math.max(0, it.end - now);
        var v = {
          days: Math.floor(left / 86400),
          hours: Math.floor((left % 86400) / 3600),
          minutes: Math.floor((left % 3600) / 60),
          seconds: left % 60
        };
        Object.keys(v).forEach(function (k) {
          var span = it.el.querySelector('.span-' + k);
          if (span && span.textContent !== String(v[k])) span.textContent = String(v[k]);
        });
        if (left === 0) it.done = true;
      });
    }
    paint();
    var timer = null;
    function start() {
      if (timer || items.every(function (i) { return i.done; })) return;
      timer = setInterval(function () {
        paint();
        if (items.every(function (i) { return i.done; })) stop();
      }, 1000);
    }
    function stop() {
      if (timer) { clearInterval(timer); timer = null; }
    }
    document.addEventListener('visibilitychange', function () {
      if (document.hidden) stop(); else { paint(); start(); }
    }, { signal: signal });
    if (signal) signal.addEventListener('abort', stop, { once: true });
    start();
  }

  /** The sidebar and the inline reader use the same chapter anchors. */
  function initToc(signal) {
    var box = document.getElementById('toc');
    var panel = document.querySelector('[data-hf-chapters]');
    var content = document.getElementById('md_fp_origin') || document.querySelector('.entry-content');
    if ((!box && !panel) || !content) return;

    var used = new Set();
    var heads = [];
    qsa('h2, h3, h4', content).forEach(function (heading, i) {
      if (!heading.textContent.trim() || heading.closest('[hidden], .hf-locked')) return;
      if (!heading.id) {
        var id = 'hf-h-' + i;
        while (document.getElementById(id)) id += '-section';
        heading.id = id;
      }
      if (used.has(heading.id)) return;
      used.add(heading.id);
      if (!heading.hasAttribute('tabindex')) heading.tabIndex = -1;
      heads.push(heading);
    });
    if (!heads.length) {
      var section = document.getElementById('tag_toc_body');
      if (section) section.hidden = true;
      return;
    }

    var active = -1;
    var links = [];
    var current = panel && panel.querySelector('[data-hf-chapters-current]');
    var copy = panel && panel.querySelector('[data-hf-chapters-copy]');
    var status = panel && panel.querySelector('[data-hf-chapters-status]');
    var reader = document.getElementById('morphing-content');
    var header = document.getElementById('header');
    var toolbar = document.getElementById('wpadminbar');

    function fragmentHeading() {
      return heads.find(function (heading) {
        return '#' + encodeURIComponent(heading.id) === window.location.hash;
      });
    }

    function updateChapterCopy() {
      if (copy) copy.disabled = !fragmentHeading() && active === -1;
    }

    function render(container) {
      var list = el('ul', 'hf-toc');
      var stack = [];
      var view = heads.map(function (heading) {
        var level = Number(heading.tagName.charAt(1));
        while (stack.length && level <= stack[stack.length - 1].level) stack.pop();
        var parent = stack[stack.length - 1];
        if (parent && !parent.list) {
          parent.list = el('ul', 'hf-toc__sub');
          parent.item.appendChild(parent.list);
        }
        var item = el('li', 'hf-toc__item');
        var link = el('a', 'hf-toc__link', heading.textContent.trim());
        link.href = '#' + encodeURIComponent(heading.id);
        item.appendChild(link);
        (parent ? parent.list : list).appendChild(item);
        stack.push({ level: level, item: item, list: null });
        return link;
      });
      container.replaceChildren(list);
      links.push(view);
    }

    if (box) render(box);
    if (panel) {
      render(panel.querySelector('[data-hf-chapters-list]'));
      panel.hidden = false;
      if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        panel.querySelector('[data-hf-chapters-actions]').hidden = false;
        copy.addEventListener('click', function () {
          var heading = fragmentHeading() || heads[active];
          if (!heading) return;
          var url = new URL(window.location.href);
          url.hash = '#' + encodeURIComponent(heading.id);
          navigator.clipboard.writeText(url.href).then(function () {
            status.textContent = copy.dataset.success;
          }, function () {
            status.textContent = copy.dataset.error;
          });
        });
      }
      updateChapterCopy();
    }

    function spy() {
      var best = -1;
      var readerBounds = reader && reader.contains(content) ? reader.getBoundingClientRect() : null;
      var headerBounds = header && header.getBoundingClientRect();
      var toolbarBottom = toolbar ? Math.max(0, toolbar.getBoundingClientRect().bottom) : 0;
      var line = readerBounds ? readerBounds.top + 96
        : (headerBounds ? Math.max(headerBounds.height + toolbarBottom, headerBounds.bottom) : 68 + toolbarBottom) + 32;
      heads.some(function (heading, i) {
        if (!heading.getClientRects().length) return false;
        if (heading.getBoundingClientRect().top > line) return true;
        best = i;
        return false;
      });
      var scroller = readerBounds ? reader : document.scrollingElement;
      if (scroller && scroller.scrollTop + scroller.clientHeight >= scroller.scrollHeight - 2) {
        // The last chapter may stay below the reading line at the end of the page.
        var target = fragmentHeading();
        var end = readerBounds ? readerBounds.bottom : window.innerHeight;
        if (target && target.getBoundingClientRect().top < end) {
          best = Math.max(best, heads.indexOf(target));
        }
      }
      if (best === active) return;
      links.forEach(function (view) {
        if (active !== -1) {
          view[active].classList.remove('is-active');
          view[active].removeAttribute('aria-current');
        }
        if (best !== -1) {
          view[best].classList.add('is-active');
          view[best].setAttribute('aria-current', 'location');
        }
      });
      active = best;
      if (panel) {
        current.hidden = best === -1;
        current.textContent = best === -1 ? '' : heads[best].textContent.trim();
        updateChapterCopy();
        status.textContent = '';
      }
    }
    var ticking = false;
    function scheduleSpy() {
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(function () { spy(); ticking = false; });
    }
    window.addEventListener('scroll', scheduleSpy, { passive: true, signal: signal });
    window.addEventListener('resize', scheduleSpy, { passive: true, signal: signal });
    window.addEventListener('hashchange', function () {
      updateChapterCopy();
      scheduleSpy();
    }, { signal: signal });
    if (reader) reader.addEventListener('scroll', scheduleSpy, { passive: true });

    // Script-generated fragments may not exist when the browser first processes the address.
    var initial = fragmentHeading();
    if (initial && /^hf-h-\d+(?:-section)*$/.test(initial.id)) {
      requestAnimationFrame(function () {
        initial.scrollIntoView({ behavior: 'instant' });
        scheduleSpy();
      });
    }
    spy();
  }

  /**
   * 代码高亮 —— 原主题内置 19 语言高亮库未移植。
   * 这里做无依赖的轻量着色（注释/字符串/数字/关键字），不引入 highlight.js。
   */
  var KEYWORDS = /\b(function|return|if|else|for|while|do|switch|case|break|continue|new|class|extends|public|private|protected|static|const|let|var|import|export|from|default|try|catch|finally|throw|async|await|yield|def|elif|lambda|None|True|False|null|true|false|undefined|this|self|echo|print|require|include|use|namespace|interface|trait|enum|struct|impl|fn|mut|match|type|package|func|defer|go|select|struct)\b/g;

  function highlightCode() {
    qsa('.entry-content pre > code, .entry-content pre').forEach(function (block) {
      if (block.dataset.hlDone) return;
      var codeEl = block.tagName === 'CODE' ? block : block.querySelector('code');
      var target = codeEl || block;
      if (target.querySelector('code')) return;
      var text = target.textContent;
      if (!text || text.length > 20000) return;
      target.dataset.hlDone = '1';
      // 单遍扫描，按优先级切分；全部用 DOM 节点 + textContent 构造，不解析标记
      var re = /(\/\*[\s\S]*?\*\/|\/\/[^\n]*|#[^\n]*|<!--[\s\S]*?-->)|("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|`(?:\\.|[^`\\])*`)|(\b\d+(?:\.\d+)?\b)/g;
      var frag = document.createDocumentFragment();
      var last = 0;
      var m;
      function appendPlain(s) {
        var re2 = new RegExp(KEYWORDS.source, 'g');
        var pos = 0;
        var k;
        while ((k = re2.exec(s)) !== null) {
          if (k.index > pos) frag.appendChild(document.createTextNode(s.slice(pos, k.index)));
          frag.appendChild(span('hl-k', k[0]));
          pos = k.index + k[0].length;
        }
        if (pos < s.length) frag.appendChild(document.createTextNode(s.slice(pos)));
      }
      function span(cls, text) {
        var n = document.createElement('span');
        n.className = cls;
        n.textContent = text;
        return n;
      }
      while ((m = re.exec(text)) !== null) {
        appendPlain(text.slice(last, m.index));
        frag.appendChild(span(m[1] ? 'hl-c' : (m[2] ? 'hl-s' : 'hl-n'), m[0]));
        last = m.index + m[0].length;
      }
      appendPlain(text.slice(last));
      target.textContent = '';
      target.appendChild(frag);
    });
  }

  /**
   * 文章工具：字号循环 / 朗读 / 阅读模式。
   * 原主题这三个按钮依赖未移植的库，一直是死按钮；这里用原生能力实现。
   */
  function initArticleTools(signal) {
    var content = document.querySelector('.entry-content');
    if (!content) return;

    // 字号循环：14 → 16 → 18 → 20 → 14，持久化
    var SIZES = [14, 16, 18, 20];
    var sizeBtn = document.querySelector('.plus-font-size');
    function applySize(px) {
      content.style.fontSize = px + 'px';
      content.style.lineHeight = '1.75';
      if (sizeBtn) sizeBtn.setAttribute('title', '字号 ' + px + 'px，点击切换');
    }
    var saved = 0;
    try { saved = parseInt(localStorage.getItem('hf-article-fs') || '0', 10); } catch (e) {}
    if (SIZES.indexOf(saved) >= 0) applySize(saved);
    if (sizeBtn) {
      sizeBtn.addEventListener('click', function () {
        var cur = parseInt(content.style.fontSize, 10) || SIZES[0];
        var next = SIZES[(SIZES.indexOf(cur) + 1) % SIZES.length];
        applySize(next);
        try { localStorage.setItem('hf-article-fs', String(next)); } catch (e) {}
      });
    }

    // 朗读：Web Speech API，不支持时隐藏按钮而不是留死按钮
    var speechBtn = document.querySelector('.speech-button');
    if (speechBtn) {
      if (!('speechSynthesis' in window) || typeof SpeechSynthesisUtterance !== 'function') {
        speechBtn.hidden = true;
      } else {
        var speaking = false;
        function stopSpeech() {
          window.speechSynthesis.cancel();
          speaking = false;
          speechBtn.setAttribute('aria-pressed', 'false');
          speechBtn.classList.remove('is-active');
        }
        speechBtn.addEventListener('click', function () {
          if (speaking) { stopSpeech(); return; }
          var text = content.textContent.replace(/\s+/g, ' ').trim().slice(0, 8000);
          if (!text) return;
          var u = new SpeechSynthesisUtterance(text);
          u.lang = document.documentElement.lang || 'zh-CN';
          u.rate = 1;
          u.onend = stopSpeech;
          u.onerror = stopSpeech;
          window.speechSynthesis.cancel();
          window.speechSynthesis.speak(u);
          speaking = true;
          speechBtn.setAttribute('aria-pressed', 'true');
          speechBtn.classList.add('is-active');
        });
        window.addEventListener('pagehide', stopSpeech, { signal: signal });
        if (signal) signal.addEventListener('abort', function () {
          if (speaking) stopSpeech();
        }, { once: true });
      }
    }

    // 阅读模式：复用主题已渲染的 #morphing-content 容器（原靠未移植的 morphing 库填充）
    var readBtn = document.querySelector('.read_mode');
    var readBox = document.getElementById('morphing-content');
    if (readBtn && readBox) {
      var marker = document.createComment('reader-content');
      var slot = readBox.querySelector('#morphing-content-real_origin');
      var bar = el('div', 'hf-read-bar');
      var closeBtn = el('button', 'hf-btn hf-btn--subtle', '退出阅读');
      var readOpen = false;
      var previousOverflow = '';
      var pageShell = document.getElementById('alllayout');
      if (pageShell && pageShell.contains(readBox)) pageShell = null;
      closeBtn.type = 'button';
      bar.appendChild(closeBtn);
      readBox.insertBefore(bar, readBox.firstChild);

      function toggleRead(open) {
        if (open === readOpen || !slot) return;
        readOpen = open;
        if (open) {
          content.before(marker);
          slot.appendChild(content);
          previousOverflow = document.body.style.overflow;
          document.body.style.overflow = 'hidden';
        } else {
          marker.replaceWith(content);
          document.body.style.overflow = previousOverflow;
        }
        if (pageShell) pageShell.inert = open;
        readBox.classList.toggle('hidden', !open);
        readBox.classList.toggle('is-open', open);
        readBtn.setAttribute('aria-pressed', open ? 'true' : 'false');
        (open ? closeBtn : readBtn).focus();
      }

      closeBtn.addEventListener('click', function () { toggleRead(false); });
      readBtn.addEventListener('click', function () { toggleRead(!readOpen); });
      readBox.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Tab' || !readOpen) return;
        var controls = modalControls(readBox);
        var first = controls[0];
        var last = controls[controls.length - 1];
        if (ev.shiftKey ? document.activeElement === first : document.activeElement === last) {
          ev.preventDefault();
          (ev.shiftKey ? last : first).focus();
        }
      });
      document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && readOpen) toggleRead(false);
      }, { signal: signal });
      if (signal) signal.addEventListener('abort', function () { toggleRead(false); }, { once: true });
      if (settings.AUTO_READ_MODE) toggleRead(true);
    } else if (readBtn) {
      readBtn.hidden = true;
    }
  }

  /** 导航当前项：菜单路径由 WP 输出 current-menu-item，降级路径在此按路径标记 */
  function markCurrentNav() {
    var here = location.pathname.replace(/\/+$/, '') || '/';
    qsa('.navi .nav .is-current, .navi .nav .is-current-parent').forEach(function (item) {
      item.classList.remove('is-current', 'is-current-parent');
    });
    qsa('.navi .nav a[href]').forEach(function (a) {
      var href = a.getAttribute('href');
      if (!href || href.charAt(0) === '#') return;
      var url;
      try { url = new URL(a.href, location.origin); } catch (e) { return; }
      // Plain WordPress permalinks share a pathname with the homepage.
      if (url.origin !== location.origin || (url.pathname.replace(/\/+$/, '') || '/') !== here
        || url.search !== location.search) return;
      var li = a.closest('li');
      if (li) li.classList.add('is-current');
      // 子项命中时，父级也标记，便于展开与视觉定位
      var parent = li ? li.parentElement.closest('li') : null;
      if (parent) parent.classList.add('is-current-parent');
    });
  }

  function mountPage() {
    var signal = window.HFPjax && window.HFPjax.signal;
    initCountdowns(signal);
    initToc(signal);
    if (settings.THEME_HIGHLIGHT_CODE) highlightCode();
    initArticleTools(signal);
    markCurrentNav();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountPage, { once: true });
  } else {
    mountPage();
  }

  window.HF_UI = {
    closeDropdowns: closeDropdowns,
    toggleDrawer: toggleDrawer,
    activateTab: activateTab,
    mountPage: mountPage
  };
})();
