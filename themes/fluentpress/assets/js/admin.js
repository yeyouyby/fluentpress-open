/** Settings navigation and form feedback. The form stays usable without JavaScript. */
(function () {
  'use strict';

  const app = document.querySelector('.hf-settings--app');
  if (!app) return;

  const form = app.querySelector('.hf-settings__form');
  const search = app.querySelector('#hf-settings-search');
  const sections = [...app.querySelectorAll('.hf-group')];
  const links = [...app.querySelectorAll('[data-hf-section]')];
  if (!form || !search || !sections.length) return;

  const strings = (window.HF_ADMIN || {}).i18n || {};
  const sectionById = new Map(sections.map(section => [section.id, section]));
  const empty = app.querySelector('[data-hf-no-results]');
  const count = app.querySelector('[data-hf-search-count]');
  const saveStatus = app.querySelector('[data-hf-save-status]');
  const backup = app.querySelector('#hf-settings-backup');
  const clearButton = search.parentElement.querySelector('[data-hf-clear-search]');
  const preview = app.querySelector('[data-hf-preview]');
  const previewControls = app.querySelector('[data-hf-preview-controls]');
  const previewToggle = [...app.querySelectorAll('[data-hf-preview-mode]')];
  const replay = app.querySelector('[data-hf-preview-replay]');
  const scene = app.querySelector('.hf-settings__scene');
  const motionPreference = matchMedia('(prefers-reduced-motion: reduce)');
  const colorPreference = matchMedia('(prefers-color-scheme: dark)');
  const storageKey = 'hf-settings-section:' + window.location.pathname;
  const savedPalette = app.dataset.hfPalette;

  const index = new Map(sections.map(section => [
    section.id,
    [...section.querySelectorAll('.hf-field')].map(field => ({
      field,
      text: normalize(field.id + ' ' + field.textContent)
    }))
  ]));
  const fieldById = new Map([...index.values()].flat().map(({ field }) => [field.id, field]));

  let active = initialSection();
  let query = '';
  let dirty = false;
  let submitting = false;
  let firstInvalid = null;
  let previewMode = null;
  let stageAnimation;
  let groupAnimation;
  const initial = formFingerprint();

  search.closest('[data-hf-search-ui]').hidden = false;
  if (previewControls) previewControls.hidden = false;
  if (replay) replay.hidden = false;
  updateAppearance();
  redraw();

  function normalize(value) {
    return String(value).normalize('NFKC').toLowerCase().trim();
  }

  function initialSection() {
    const fragment = window.location.hash.slice(1);
    if (sectionById.has(fragment)) return fragment;
    const fieldSection = fieldById.get(fragment)?.closest('.hf-group');
    if (fieldSection) return fieldSection.id;
    try {
      const remembered = window.sessionStorage.getItem(storageKey);
      if (sectionById.has(remembered)) return remembered;
    } catch (_) {
      // Navigation remains available when storage is blocked.
    }
    return sections[0].id;
  }

  function formFingerprint() {
    return JSON.stringify([...new FormData(form)].filter(([name]) => name.startsWith('hf[')));
  }

  function guardNavigation(event) {
    event.preventDefault();
    event.returnValue = '';
  }

  function checkDirty() {
    const changed = formFingerprint() !== initial;
    if (changed === dirty) return;
    dirty = changed;
    saveStatus.textContent = dirty ? (strings.unsaved || '有未保存的更改') : '';
    saveStatus.classList.toggle('is-dirty', dirty);
    if (dirty) {
      window.addEventListener('beforeunload', guardNavigation);
    } else {
      window.removeEventListener('beforeunload', guardNavigation);
    }
  }

  function selectedOption(name) {
    return form.querySelector('input[name="hf[' + name + ']"]:checked');
  }

  function motionDuration() {
    const mode = app.dataset.hfAdminMotion;
    return motionPreference.matches || mode === 'off' ? 0 : mode === 'subtle' ? 125 : 245;
  }

  function updateAppearance() {
    const selected = selectedOption('accent_palette');
    const material = selectedOption('navigation_material');
    const motion = selectedOption('motion_setting');
    const palette = selected?.value || savedPalette;
    if (palette) {
      app.dataset.hfPalette = palette;
      document.documentElement.dataset.hfPalette = palette;
    }
    app.dataset.hfAdminMotion = motion?.value || 'auto';

    if (!preview) return;
    const theme = selectedOption('dark_setting')?.value;
    const scheme = previewMode || (theme === 'dark' || theme === 'light' ? theme : colorPreference.matches ? 'dark' : 'light');
    preview.dataset.hfPreviewScheme = scheme;
    if (material) preview.dataset.hfPreviewMaterial = material.value;
    previewToggle.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.hfPreviewMode === scheme)));

    [
      ['accent_palette', selected, '.hf-palette__label', '[data-hf-preview-palette]'],
      ['navigation_material', material, '.hf-radio__label', '[data-hf-preview-material-label]'],
      ['motion_setting', motion, '.hf-radio__label']
    ].forEach(([field, option, label, previewLabel]) => {
      const text = option?.closest('label')?.querySelector(label)?.textContent.trim();
      if (!text) return;
      const shortcut = app.querySelector('[data-hf-field="hf-field-' + field + '"] [data-hf-quick-value]');
      if (shortcut) shortcut.textContent = text;
      if (previewLabel) preview.querySelector(previewLabel).textContent = text;
    });

    if (replay) {
      replay.disabled = !motionDuration() || typeof scene?.animate !== 'function';
      if (replay.disabled) {
        replay.title = strings.motionReduced || '当前以静态效果显示。';
        if (stageAnimation) stageAnimation.cancel();
        if (groupAnimation) groupAnimation.cancel();
      } else {
        replay.removeAttribute('title');
      }
    }
  }

  function previewAnimation() {
    if (!motionDuration() || typeof scene?.animate !== 'function') return;
    if (stageAnimation) stageAnimation.cancel();
    const flyout = scene.querySelector('.hf-settings__scene-flyout');
    const offset = app.dataset.hfAdminMotion === 'subtle' ? '4px' : '11px';
    stageAnimation = flyout.animate([
      { transform: 'translateY(' + offset + ') scale(.96)', opacity: .25 },
      { transform: 'none', opacity: 1 }
    ], { duration: motionDuration() * 1.65, easing: 'cubic-bezier(.16,1,.3,1)' });
  }

  function redraw() {
    const terms = query ? query.split(/\s+/) : [];
    let hits = 0;

    sections.forEach(section => {
      const title = normalize(section.querySelector('.hf-group__title').textContent);
      let matchedInSection = 0;
      index.get(section.id).forEach(({ field, text }) => {
        const match = !terms.length || terms.every(term => text.includes(term) || title.includes(term));
        field.hidden = !match;
        if (match) matchedInSection++;
      });
      section.hidden = query ? matchedInSection === 0 : section.id !== active;
      hits += matchedInSection;
    });

    links.forEach(link => {
      if (!query && link.dataset.hfSection === active) {
        link.setAttribute('aria-current', 'location');
      } else {
        link.removeAttribute('aria-current');
      }
    });

    empty.hidden = !query || hits > 0;
    clearButton.hidden = !query;
    count.textContent = query ? (strings.matches || '找到 %d 项设置').replace('%d', String(hits)) : '';
  }

  function clearSearch(focus) {
    search.value = '';
    query = '';
    redraw();
    if (focus) search.focus();
  }

  function activate(id, reveal, changeFragment, fragment = id) {
    const section = sectionById.get(id);
    if (!section) return;
    const switched = active !== id;
    active = id;
    clearSearch(false);
    try {
      window.sessionStorage.setItem(storageKey, active);
    } catch (_) {
      // The current category stays active for this visit.
    }
    if (changeFragment && window.location.hash !== '#' + fragment) {
      window.history.pushState(null, '', '#' + fragment);
    }
    if (reveal) {
      const top = section.getBoundingClientRect().top;
      const margin = parseFloat(getComputedStyle(section).scrollMarginTop) || 0;
      if (top < margin || top > window.innerHeight * .7) section.scrollIntoView({ block: 'start' });
    }
    if (switched && motionDuration() && typeof section.animate === 'function') {
      if (groupAnimation) groupAnimation.cancel();
      const rise = app.dataset.hfAdminMotion === 'subtle' ? '3px' : '9px';
      groupAnimation = section.animate([{ opacity: .45, transform: 'translateY(' + rise + ')' },
        { opacity: 1, transform: 'none' }], { duration: motionDuration(), easing: 'cubic-bezier(.16,1,.3,1)' });
    }
  }

  function jumpToField(id, changeFragment, focus) {
    const field = fieldById.get(id);
    const section = field?.closest('.hf-group');
    if (!section) return;
    activate(section.id, false, changeFragment, id);
    field.scrollIntoView({ block: 'start' });
    if (focus) {
      const control = field.querySelector('input:checked') || field.querySelector('select, textarea, input:not([type="hidden"])');
      if (control) control.focus({ preventScroll: true });
    }
  }

  search.addEventListener('input', () => {
    query = normalize(search.value);
    redraw();
  });
  search.addEventListener('keydown', event => {
    if (event.key === 'Enter') event.preventDefault();
    if (event.key === 'Escape' && search.value) {
      event.preventDefault();
      clearSearch(true);
    }
  });

  window.addEventListener('keydown', event => {
    const target = event.target;
    if (event.key !== '/' || event.altKey || event.ctrlKey || event.metaKey || event.defaultPrevented ||
      !(target instanceof Element) || target.closest('input, textarea, select, [contenteditable]')) return;
    event.preventDefault();
    search.focus();
  });

  app.querySelector('.hf-settings__categories').addEventListener('keydown', event => {
    const index = links.indexOf(event.target);
    if (index < 0) return;
    const next = {
      ArrowDown: (index + 1) % links.length,
      ArrowUp: (index + links.length - 1) % links.length,
      Home: 0,
      End: links.length - 1
    }[event.key];
    if (next === undefined) return;
    event.preventDefault();
    links[next].focus();
  });

  app.addEventListener('click', event => {
    const clicked = event.target;
    if (!(clicked instanceof Element)) return;
    if (clicked.closest('[data-hf-clear-search]')) {
      clearSearch(true);
      return;
    }
    const scheme = clicked.closest('[data-hf-preview-mode]');
    if (scheme) {
      previewMode = scheme.dataset.hfPreviewMode;
      updateAppearance();
      previewAnimation();
      return;
    }
    if (clicked.closest('[data-hf-preview-replay]')) {
      previewAnimation();
      return;
    }
    const quickLink = clicked.closest('[data-hf-field]');
    if (quickLink && !(event.metaKey || event.ctrlKey || event.altKey || event.shiftKey)) {
      event.preventDefault();
      jumpToField(quickLink.dataset.hfField, true, true);
      return;
    }
    const link = clicked.closest('[data-hf-section], [data-hf-backup-link]');
    if (!link || event.metaKey || event.ctrlKey || event.altKey || event.shiftKey) return;
    event.preventDefault();
    if (link.hasAttribute('data-hf-backup-link')) {
      backup.open = true;
      backup.scrollIntoView({ block: 'start' });
      backup.querySelector('summary').focus({ preventScroll: true });
      return;
    }
    activate(link.dataset.hfSection, true, true);
  });

  window.addEventListener('hashchange', () => {
    const fragment = window.location.hash.slice(1);
    if (sectionById.has(fragment)) {
      activate(fragment, false, false);
    } else if (fieldById.has(fragment)) {
      jumpToField(fragment, false, false);
    } else if (!fragment) {
      activate(sections[0].id, false, false);
    } else if (fragment === backup.id) {
      backup.open = true;
    }
  });

  form.addEventListener('input', checkDirty);
  form.addEventListener('change', event => {
    const name = event.target.name;
    if (name === 'hf[dark_setting]') previewMode = null;
    if (['hf[accent_palette]', 'hf[navigation_material]', 'hf[dark_setting]', 'hf[motion_setting]'].includes(name)) {
      updateAppearance();
      previewAnimation();
    }
    checkDirty();
  });

  [motionPreference, colorPreference].forEach(preference => preference.addEventListener('change', updateAppearance));

  index.forEach(fields => fields.forEach(({ field }) => {
    const hint = field.querySelector('.hf-field__desc');
    if (!hint || !hint.id) return;
    field.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach(control => {
      if (!control.hasAttribute('aria-describedby')) control.setAttribute('aria-describedby', hint.id);
    });
  }));

  form.addEventListener('invalid', event => {
    const section = event.target.closest('.hf-group');
    if (firstInvalid || !section) return;
    firstInvalid = event.target;
    activate(section.id, false, false);
    window.setTimeout(() => {
      firstInvalid.focus();
      firstInvalid = null;
    }, 0);
  }, true);

  form.addEventListener('submit', event => {
    if (submitting) {
      event.preventDefault();
      return;
    }
    const action = event.submitter ? event.submitter.value : 'save';
    const message = {
      restore: strings.confirmRestore || '从备份恢复将覆盖当前设置。是否继续？',
      delete_backup: strings.confirmDelete || '删除备份后无法恢复。是否继续？',
      backup: dirty ? (strings.confirmBackup || '备份保存的是已生效设置。未保存的更改将丢失。是否继续？') : ''
    }[action];
    if (message && !window.confirm(message)) {
      event.preventDefault();
      return;
    }
    submitting = true;
    window.removeEventListener('beforeunload', guardNavigation);
    form.setAttribute('aria-busy', 'true');
    saveStatus.textContent = strings.saving || '正在处理，请稍候…';
  });

  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    submitting = false;
    dirty = false;
    form.removeAttribute('aria-busy');
    saveStatus.textContent = '';
    checkDirty();
  });

  if (window.location.hash === '#' + backup.id) backup.open = true;
  if (fieldById.has(window.location.hash.slice(1))) jumpToField(window.location.hash.slice(1), false, false);
  const notice = app.querySelector('#hf-settings-notice');
  if (notice) notice.focus({ preventScroll: true });
})();

// Keep the inputs editable even when the media dialog is unavailable.
(() => {
  if (!window.wp?.media || !window.HF_ADMIN) return;
  const strings = HF_ADMIN.i18n;
  for (const name of ['loginBackground', 'homeCoverImages']) {
    const input = document.getElementById(name + '-0');
    if (!input) continue;
    const multiple = name === 'homeCoverImages';
    const toolbar = document.createElement('div');
    toolbar.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;margin-top:8px';
    const previews = document.createElement('div');
    previews.style.cssText = 'display:flex;flex-wrap:wrap;gap:6px;margin-top:8px';
    input.after(toolbar, previews);
    const choose = document.createElement('button');
    const clear = document.createElement('button');
    choose.type = clear.type = 'button';
    choose.className = clear.className = 'hf-btn';
    choose.textContent = strings.chooseMedia;
    clear.textContent = strings.clearMedia;
    toolbar.append(choose, clear);
    const ids = () => input.value.trim().split(/[,， ]+/).filter(id => /^[1-9][0-9]*$/.test(id)).slice(0, multiple ? 8 : 1);
    function preview() {
      previews.replaceChildren();
      for (const id of ids()) {
        const model = wp.media.attachment(Number(id));
        const image = document.createElement('img');
        image.width = 82;
        image.height = 50;
        image.style.cssText = 'object-fit:cover;border-radius:5px';
        image.alt = '';
        previews.append(image);
        const draw = () => {
          const url = model.get('sizes')?.thumbnail?.url || model.get('url');
          if (url) image.src = url;
        };
        if (model.get('url')) draw();
        else model.fetch().done(draw).fail(() => image.remove());
      }
    }
    const update = value => {
      input.value = value;
      input.dispatchEvent(new Event('input', {bubbles:true}));
      input.dispatchEvent(new Event('change', {bubbles:true}));
    };
    choose.addEventListener('click', () => {
      const frame = wp.media({title:strings.chooseMedia, library:{type:'image'}, multiple, button:{text:strings.chooseMedia}});
      frame.on('open', () => {
        const selection = frame.state().get('selection');
        for (const id of ids()) selection.add(wp.media.attachment(Number(id)));
      });
      frame.on('select', () => {
        const list = frame.state().get('selection').pluck('id');
        if (list.length > 8) return window.alert(strings.tooManyImages);
        update(list.join(', '));
      });
      frame.open();
    });
    clear.addEventListener('click', () => update(''));
    input.addEventListener('change', preview);
    preview();
  }
})();
