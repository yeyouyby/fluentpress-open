// SPDX-License-Identifier: AGPL-3.0-only
(() => {
  const root = document.documentElement;
  const find = selector => document.querySelector(selector);
  function preference(name, options, apply) {
    const button = document.getElementById(name);
    if (!button) return;
    const key = 'fpo.' + name;
    let index = 0;
    try { index = Math.max(0, options.indexOf(localStorage.getItem(key))); } catch {}
    button.hidden = false;
    apply(button,options[index]);
    button.addEventListener('click', () => {
      index = (index + 1) % options.length;
      apply(button,options[index]);
      try { localStorage.setItem(key,options[index]); } catch {}
    });
  }
  preference('tone',['auto','light','dark'],(button,value) => {
    root.dataset.tone = value;
    button.textContent = {auto:'跟随系统',light:'浅色',dark:'深色'}[value];
    button.setAttribute('aria-label','切换配色，当前为' + button.textContent);
  });
  const feed = find('.feed');
  if (feed) preference('layout',['grid','list'],(button,value) => {
    feed.dataset.layout = value;
    button.textContent = value === 'grid' ? '紧凑列表' : '图文网格';
  });
  find('.finder')?.addEventListener('toggle',event => {
    if (event.target.open) event.target.querySelector('input[type=search]')?.focus();
  });
  const prose = find('.prose');
  if (!prose) return;
  const outline = find('.outline');
  const headings = [...prose.querySelectorAll('h2,h3')];
  if (headings.length) {
    outline.hidden = false;
    headings.forEach((heading,i) => {
      let id = 'section-' + (i + 1);
      while (!heading.id && document.getElementById(id)) id += '-';
      if (!heading.id) heading.id = id;
      const item = document.createElement('a');
      item.href = '#' + encodeURIComponent(heading.id);
      item.dataset.level = heading.tagName;
      item.textContent = heading.textContent;
      outline.querySelector('nav').append(item);
    });
  }
  const progress = find('#progress');
  function read() {
    const rect = prose.getBoundingClientRect();
    progress.style.transform = 'scaleX(' + Math.min(1,Math.max(0,(innerHeight-rect.top)/Math.max(1,rect.height))) + ')';
  }
  read();
  addEventListener('scroll',read,{passive:true});
  addEventListener('resize',read);
  new ResizeObserver(read).observe(prose);
})();
