(function (window) {
  'use strict';

  const codec = window.HFCMathMarkdownCodec;
  const prefix = 'hfc-writing-canvas';
  const mathSelector = '[data-hfc-tex]';
  const blockWithInlineContent = /^(P|H[1-6]|DIV)$/;
  const maxHistory = 40;

  // Inline strokes inherit the system foreground and work offline in block iframes.
  const strokes = {
    pen: 'M4 17 16 5a2.8 2.8 0 0 1 4 4L8 21H3zM14 7l4 4M4 10V4m-3 3h6M16 19h5',
    list: 'M8 6h13M8 12h13M8 18h13M3 6h.5M3 12h.5M3 18h.5',
    plus: 'M12 4v16M4 12h16',
    save: 'M5 3h11l5 5v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2ZM8 3v6h8V3M7 21v-7h10v7',
    send: 'm3 4 18 8-18 8 3-8zM6 12h8',
    focus: 'M4 10V4h6m4 0h6v6m0 4v6h-6m-4 0H4v-6',
    shrink: 'M10 4v6H4m16 0h-6V4M4 14h6v6m4 0v-6h6',
    system: 'M21 12a9 9 0 1 1-18 0 9 9 0 1 1 18 0ZM12 3v18m3-17v16m3-14v12',
    light: 'M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0ZM12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5',
    dark: 'M20.9 14A9 9 0 0 1 10 3.1 9 9 0 1 0 20.9 14Z',
    visual: 'm4 16 12-12a2.8 2.8 0 0 1 4 4L8 20l-5 1zM14 6l4 4',
    source: 'm7 6-6 6 6 6m10-12 6 6-6 6M14 4l-4 16',
    preview: 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7ZM15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0Z',
    command: 'M9 9V6a3 3 0 1 0-3 3h12a3 3 0 1 0-3-3v12a3 3 0 1 0 3-3H6a3 3 0 1 0 3 3z',
    outline: 'M4 4v14m0-12h15M4 12h6m3 0h8M4 18h6m3 0h5',
    search: 'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0Zm-2 5 6 6',
    download: 'M12 3v12m-5-5 5 5 5-5M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3',
    undo: 'M9 5 3 11l6 6M4 11h10q7 0 7 8',
    redo: 'm15 5 6 6-6 6m5-6H10q-7 0-7 8',
    paragraph: 'M19 4h-9a5 5 0 0 0 0 10h1M11 4v16M16 4v16',
    h2: 'M3 5v14M12 5v14m-9-7h9m4 1a2.5 2.5 0 1 1 5 0c0 2-5 3.7-5 6h5',
    h3: 'M3 5v14M12 5v14m-9-7h9m4-1h5l-3 3.5a2.4 2.4 0 1 1-2 4',
    bold: 'M7 4v16h7a4 4 0 0 0 0-8H7h6a4 4 0 0 0 0-8z',
    italic: 'M11 4h8M5 20h8M15 4 9 20',
    strike: 'M17 7c-1-4-10-4-10 .6 0 2.3 2 3.4 5 4.4 3 1 5 2 5 4 0 5-9 5-11 1M3 12h18',
    ordered: 'M10 6h11M10 12h11M10 18h11M3 5l2-1v5m-2 6c1-2 4-2 3 .5L3 19h4',
    quote: 'M9 5C5 7 3 10 3 15v3h7v-7H5m15-6c-4 2-6 5-6 10v3h7v-7h-5',
    link: 'M9 14 15 8m-4-1 2-2a4.25 4.25 0 0 1 6 6l-2 2m-4 4-2 2a4.25 4.25 0 0 1-6-6l2-2',
    media: 'M5 4h14q2 0 2 2v12q0 2-2 2H5q-2 0-2-2V6q0-2 2-2ZM3 17l5-5 4 4 3-3 6 6M17 9a1.5 1.5 0 1 1-3 0 1.5 1.5 0 1 1 3 0Z',
    table: 'M5 4h14q2 0 2 2v12q0 2-2 2H5q-2 0-2-2V6q0-2 2-2ZM3 9h18M3 14.5h18M10 9v11',
    line: 'M2 12h20M7 6h10M7 18h10',
    math: 'M19 7V4H5l8 8-8 8h14v-3',
  };
  function icon(doc, name) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = doc.createElementNS(ns, 'svg');
    const path = doc.createElementNS(ns, 'path');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    svg.setAttribute('class', 'hfc-writer-icon');
    path.setAttribute('d', strokes[name]);
    path.setAttribute('fill', 'none');
    path.setAttribute('stroke', 'currentColor');
    path.setAttribute('stroke-width', name === 'bold' ? '2.9' : '1.75');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    svg.append(path);
    return svg;
  }

  function mount(host, options) {
    const doc = host.ownerDocument;
    const surface = doc.defaultView;
    const lifetime = new surface.AbortController();
    const parts = name => prefix + '__' + name;
    function element(tag, name, value) {
      const node = doc.createElement(tag);
      if (name) node.className = parts(name);
      if (value) node.textContent = value;
      return node;
    }
    function button(text, action, group) {
      const node = element('button', 'tool', text);
      node.type = 'button';
      node.addEventListener('mousedown', event => event.preventDefault());
      node.addEventListener('click', action);
      if (group) group.append(node);
      return node;
    }

    const root = element('div');
    root.className = prefix;
    const modeBar = element('div', 'modes');
    modeBar.setAttribute('role', 'group');
    modeBar.setAttribute('aria-label', '编辑模式');
    const tabs = element('div', 'tabs');
    const utilities = element('div', 'utilities');
    modeBar.append(tabs, utilities);
    function tool(label, glyph, action, group, caption = '', hint = label) {
      const control = button(label, action, group);
      control.setAttribute('aria-label', label);
      control.title = hint;
      control.replaceChildren(icon(doc, glyph));
      if (caption) control.append(element('span', 'caption', caption));
      return control;
    }
    const visual = tool('可视化', 'visual', () => showMode('visual'), tabs, '可视化');
    const markdown = tool('Markdown 源码', 'source', () => showMode('source'), tabs, '源码');
    const read = tool('预览', 'preview', () => showMode('preview'), tabs, '预览', '预览当前正文，无需保存');
    const quick = tool('命令', 'command', commands, utilities, '命令', '快捷命令 (Ctrl + /)');
    if (codec?.available) tool('大纲', 'outline', showOutline, utilities, '大纲');
    tool('查找替换', 'search', findReplace, utilities, '查找替换', '查找替换 (Ctrl + Shift + H)');
    tool('导出 .md', 'download', exportFile, utilities, '导出 .md');
    const toolbar = element('div', 'bar');
    toolbar.setAttribute('role', 'toolbar');
    toolbar.setAttribute('aria-label', '正文排版');
    const panel = element('div', 'panel');
    panel.hidden = true;
    const paper = element('div', 'paper');
    const body = element('div', 'body');
    body.contentEditable = 'true';
    body.setAttribute('role', 'textbox');
    body.setAttribute('aria-label', '文章正文');
    body.setAttribute('aria-multiline', 'true');
    body.dataset.placeholder = '开始写文章…';
    const sourceView = element('div', 'source-view');
    const sourceField = element('textarea', 'source');
    sourceField.setAttribute('aria-label', 'Markdown 源码');
    sourceField.placeholder = '输入 Markdown 和 LaTeX';
    sourceField.spellcheck = false;
    const sourcePreview = element('div', 'preview');
    sourcePreview.setAttribute('role', 'region');
    sourcePreview.setAttribute('aria-label', 'Markdown 排版预览');
    sourcePreview.tabIndex = 0;
    sourceView.append(sourceField, sourcePreview);
    paper.append(body);
    root.append(modeBar, toolbar, panel);
    if (options.titleField) root.append(options.titleField);
    root.append(paper, sourceView);
    host.append(root);
    const block = host.closest('.fpw-block');
    if (block) {
      const scheme = surface.matchMedia('(prefers-color-scheme: dark)');
      const updateScheme = () => block.classList.toggle('hfc-writer--dark', scheme.matches);
      scheme.addEventListener('change', updateScheme, {signal: lifetime.signal});
      updateScheme();
    }

    let source = String(options.source || '');
    let mode;
    // Leave the editable DOM and its Range intact for a round trip through preview.
    let returnToBody = false;
    let bookmark = null;
    let lastTyping = 0;
    let applyingTool = false;
    const undo = [];
    const redo = [];
    const groups = Array.from({ length: 5 }, () => toolbar.appendChild(element('div', 'tool-group')));
    const back = tool('撤销', 'undo', () => restoreHistory(undo, redo), groups[0], '', '撤销 (Ctrl + Z)');
    const forward = tool('重做', 'redo', () => restoreHistory(redo, undo), groups[0], '', '重做 (Ctrl + Shift + Z)');
    const formats = [
      ['段落', 'paragraph', 'formatBlock', 'p'], ['标题 2', 'h2', 'formatBlock', 'h2'], ['标题 3', 'h3', 'formatBlock', 'h3'],
      ['加粗', 'bold', 'bold'], ['斜体', 'italic', 'italic'], ['删除线', 'strike', 'strikeThrough'],
      ['无序列表', 'list', 'insertUnorderedList'], ['有序列表', 'ordered', 'insertOrderedList'],
      ['引用', 'quote', 'formatBlock', 'blockquote'], ['代码块', 'source', 'formatBlock', 'pre'],
    ];
    const toggles = new Map();
    formats.forEach(([label, glyph, command, value], index) => {
      const hint = {bold: '加粗 (Ctrl + B)', italic: '斜体 (Ctrl + I)'}[command];
      const format = tool(label, glyph, () => runFormat(command, value), groups[index < 3 ? 1 : index < 6 ? 2 : 3], '', hint);
      format.setAttribute('aria-pressed', 'false');
      toggles.set(format, () => command === 'formatBlock' ? doc.queryCommandValue(command) === value : doc.queryCommandState(command));
    });
    tool('链接', 'link', openLink, groups[4], '', '链接 (Ctrl + K)');
    if (typeof window.wp?.media === 'function') tool('媒体库', 'media', chooseImage, groups[4]);
    tool('表格', 'table', tableTools, groups[4], '', '插入表格，或将光标放在单元格内增删行列');
    tool('分隔线', 'line', () => addBlock(element('hr')), groups[4]);
    tool('插入公式', 'math', () => openFormula(), groups[4], '公式', '插入 LaTeX 公式');
    const stats = element('div', 'stats');
    const count = element('span', 'count');
    const position = element('span', 'position');
    stats.append(count, position);
    root.append(stats);

    function updatePosition() {
      if (mode !== 'source') return;
      const start = sourceField.value.slice(0, sourceField.selectionStart);
      position.textContent = '行 ' + start.split('\n').length + '，列 ' + (start.length - start.lastIndexOf('\n'));
    }

    function syncHistoryButtons() {
      const length = (source.match(/\S/gu) || []).length;
      count.textContent = length.toLocaleString() + ' 字符';
      count.title = 'Markdown 源码的非空白字符数';
      if (mode === 'source') updatePosition();
      else position.textContent = length ? '预计阅读 ' + Math.ceil(length / 400) + ' 分钟' : '';
      back.disabled = undo.length === 0;
      forward.disabled = redo.length === 0;
    }

    function paint(destination, value, interactive) {
      if (!codec?.available) {
        destination.textContent = value;
        return;
      }
      codec.paintContent(destination, value, interactive);
      destination.querySelectorAll(mathSelector).forEach(node => {
        node.classList.add(parts('atom'));
        if (node.dataset.hfcDisplay) node.classList.add(parts('atom--display'));
      });
    }

    function showMode(next, focus = true) {
      if (next === mode) return;
      closePanel(false);
      lastTyping = 0;
      mode = next;
      root.dataset.mode = mode;
      quick.hidden = paper.hidden = toolbar.hidden = mode !== 'visual';
      sourceView.hidden = mode === 'visual';
      sourceField.hidden = mode !== 'source';
      visual.setAttribute('aria-pressed', String(mode === 'visual'));
      markdown.setAttribute('aria-pressed', String(mode === 'source'));
      read.setAttribute('aria-pressed', String(mode === 'preview'));
      if (options.titleField) options.titleField.readOnly = mode === 'preview';
      if (mode === 'visual') {
        if (!returnToBody) {
          bookmark = null;
          paint(body, source, true);
        }
        if (focus) setCaret(activeRange());
      } else {
        if (sourceField.value !== source) sourceField.value = source;
        paint(sourcePreview, source, false);
        sourcePreview.scrollTop = 0;
        if (mode === 'source') syncPreview();
        if (focus) (mode === 'preview' ? sourcePreview : sourceField).focus({preventScroll: true});
      }
      returnToBody = mode === 'visual' || (mode === 'preview' && returnToBody);
      syncHistoryButtons();
    }

    function change(next, isTyping = false) {
      if (next === source) return;
      const now = Date.now();
      if (!isTyping || now - lastTyping > 700 || redo.length) {
        undo.push(source);
        if (undo.length > maxHistory) undo.shift();
      }
      lastTyping = isTyping ? now : 0;
      redo.length = 0;
      source = next;
      if (mode === 'source') {
        paint(sourcePreview, source, false);
        syncPreview();
      }
      syncHistoryButtons();
      options.onChange(source);
    }

    function restoreHistory(from, to) {
      if (!from.length) return;
      closePanel(false);
      to.push(source);
      source = from.pop();
      lastTyping = 0;
      if (mode === 'visual') {
        paint(body, source, true);
        setCaret(endRange());
      } else {
        sourceField.value = source;
        paint(sourcePreview, source, false);
        sourceField.focus();
      }
      syncHistoryButtons();
      options.onChange(source);
    }

    function endRange() {
      const range = doc.createRange();
      range.selectNodeContents(body);
      range.collapse(false);
      return range;
    }

    function currentSelection() {
      const selection = doc.getSelection();
      if (!selection?.rangeCount) return null;
      const range = selection.getRangeAt(0);
      return body.contains(range.commonAncestorContainer) ? range : null;
    }

    function rememberSelection() {
      const range = currentSelection();
      if (!range) return;
      bookmark = range.cloneRange();
      toggles.forEach((isActive, control) => {
        control.setAttribute('aria-pressed', String(isActive()));
      });
    }

    function setCaret(range) {
      body.focus({ preventScroll: true });
      const selection = doc.getSelection();
      selection.removeAllRanges();
      selection.addRange(range);
      bookmark = range.cloneRange();
    }

    function activeRange() {
      return bookmark && body.contains(bookmark.commonAncestorContainer) ? bookmark.cloneRange() : endRange();
    }

    function avoidAtom(range) {
      const closestAtom = node => (node.nodeType === 1 ? node : node.parentElement)?.closest(mathSelector);
      const start = closestAtom(range.startContainer);
      const end = closestAtom(range.endContainer);
      if (range.collapsed && start) {
        range.setStartAfter(start);
        range.collapse(true);
      } else {
        if (start) range.setStartBefore(start);
        if (end) range.setEndAfter(end);
      }
      return range;
    }

    function saveBody(isTyping = false) {
      change(codec.serialize(body), isTyping);
      rememberSelection();
    }

    function runFormat(command, value) {
      setCaret(avoidAtom(activeRange()));
      applyingTool = true;
      try {
        doc.execCommand('styleWithCSS', false, false);
        doc.execCommand(command, false, value || null);
      } finally {
        applyingTool = false;
      }
      saveBody();
    }

    function placeAfter(node) {
      const range = doc.createRange();
      range.setStartAfter(node);
      range.collapse(true);
      setCaret(range);
    }

    function placeInline(node, range) {
      if (range.startContainer !== body) {
        range.insertNode(node);
        return;
      }
      const paragraph = element('p');
      paragraph.append(node);
      range.insertNode(paragraph);
    }

    function placeBlock(node, range) {
      let section = range.startContainer;
      while (section !== body && section.parentNode !== body) section = section.parentNode;
      if (section === body) {
        range.insertNode(node);
        return;
      }
      if (!blockWithInlineContent.test(section.nodeName) || section.matches(mathSelector)) {
        section.after(node);
        return;
      }
      range.setEnd(section, section.childNodes.length);
      const tail = range.extractContents();
      section.after(node);
      if (tail.textContent || tail.querySelector('img,[data-hfc-tex],br')) {
        const next = section.cloneNode(false);
        next.append(tail);
        node.after(next);
      }
      if (!section.textContent && !section.querySelector('img,[data-hfc-tex]')) section.remove();
    }

    function addBlock(node) {
      const range = avoidAtom(activeRange());
      range.collapse(false);
      placeBlock(node, range);
      focusFollowing(node);
      saveBody();
    }

    function focusFollowing(node) {
      let next = node.nextElementSibling;
      if (!next) {
        next = element('p');
        next.append(element('br'));
        node.after(next);
      }
      const range = doc.createRange();
      if (next.matches(mathSelector)) range.setStartBefore(next);
      else range.setStart(next, 0);
      range.collapse(true);
      setCaret(range);
    }

    function selectCell(cell) {
      const range = doc.createRange();
      range.selectNodeContents(cell);
      setCaret(range);
    }

    function newRow(table, index) {
      const row = (table.tBodies[0] || table.createTBody()).insertRow(index);
      for (let i = 0; i < table.rows[0].cells.length; i++) row.insertCell().append(element('br'));
      return row;
    }

    function newTable() {
      function size(max) {
        const input = element('input');
        Object.assign(input, {type: 'number', min: '1', max: String(max), value: '3', required: true});
        return input;
      }
      const width = size(20);
      const height = size(100);
      openPanel('插入表格', width, [label('列数（1–20）', width), label('正文行数（1–100）', height)], '插入表格', () => {
        const table = element('table');
        const header = table.createTHead().insertRow();
        for (let i = 1; i <= width.valueAsNumber; i++) header.append(element('th', null, '列名 ' + i));
        for (let i = 0; i < height.valueAsNumber; i++) newRow(table, -1);
        const range = avoidAtom(activeRange());
        range.collapse(false);
        closePanel(false);
        placeBlock(table, range);
        selectCell(header.cells[0]);
        saveBody();
      });
    }

    function tableTools() {
      const node = activeRange().startContainer;
      const cell = (node.nodeType === 1 ? node : node.parentElement)?.closest('td,th');
      if (!cell || !body.contains(cell)) return newTable();
      const table = cell.closest('table');
      const row = cell.parentElement.rowIndex;
      const col = cell.cellIndex;
      const controls = element('div', 'formula-actions');
      function edit(title, operation, disabled = false) {
        const control = button(title, () => {
          if (!body.contains(cell)) return closePanel();
          closePanel(false);
          const target = operation();
          if (target) selectCell(target);
          saveBody();
        }, controls);
        control.disabled = disabled;
        return control;
      }
      const first = edit('下方加行', () => newRow(table, row).cells[col]);
      edit('右侧加列', () => {
        for (const current of table.rows) {
          const next = element(current.rowIndex ? 'td' : 'th');
          next.append(element('br'));
          current.cells[col].after(next);
        }
        return table.rows[row].cells[col + 1];
      });
      edit('删除行', () => {
        table.deleteRow(row);
        return table.rows[Math.min(row, table.rows.length - 1)].cells[col];
      }, !row || table.rows.length <= 2);
      edit('删除列', () => {
        for (const current of table.rows) current.deleteCell(col);
        return table.rows[row].cells[Math.min(col, table.rows[row].cells.length - 1)];
      }, table.rows[0].cells.length <= 1);
      edit('删除表格', () => {
        focusFollowing(table);
        table.remove();
      });
      openPanel('表格操作', first, [controls], '新建表格', newTable);
    }

    function chooseImage() {
      const range = avoidAtom(activeRange());
      const frame = window.wp.media({
        title: '从媒体库插入图片', button: { text: '插入图片' }, library: { type: 'image' }, multiple: false,
      });
      frame.on('select', () => {
        const image = frame.state().get('selection').first()?.toJSON();
        if (lifetime.signal.aborted || !image || !/^https?:\/\/[^\s\\]+$/i.test(image.url) || mode !== 'visual') return;
        const img = element('img');
        img.alt = image.alt || '';
        img.src = image.url;
        range.collapse(false);
        placeInline(img, range);
        placeAfter(img);
        saveBody();
      });
      frame.open();
    }

    function exportFile() {
      const name = (options.getTitle?.() || '').replace(/[\\/:*?"<>|\x00-\x1f]/g, '-').trim().slice(0, 90);
      const url = URL.createObjectURL(new Blob([source], {type: 'text/markdown;charset=utf-8'}));
      const link = element('a');
      link.href = url;
      link.download = (name || 'article') + '.md';
      link.click();
      window.setTimeout(() => URL.revokeObjectURL(url), 15000);
    }

    function commands() {
      if (mode !== 'visual') return;
      const query = element('input');
      query.type = 'search';
      query.placeholder = '输入名称筛选，用 ↑ ↓ 选择，回车执行';
      const list = element('div', 'outline');
      const choices = [...toolbar.querySelectorAll('button')].filter(item => !item.disabled);
      let matches;
      let index;
      function choose() {
        const target = matches[index];
        if (!target) return;
        closePanel();
        target.click();
      }
      function highlight() {
        Array.from(list.children).forEach((item, i) => {
          item.setAttribute('aria-pressed', String(i === index));
          if (i === index) item.scrollIntoView({block: 'nearest'});
        });
      }
      function filter() {
        const term = query.value.trim();
        matches = choices.filter(item => item.getAttribute('aria-label').includes(term));
        list.replaceChildren();
        index = 0;
        matches.forEach((item, i) => {
          button(item.getAttribute('aria-label'), () => { index = i; choose(); }, list);
        });
        if (!matches.length) list.textContent = '没有匹配的命令';
        submit.disabled = !matches.length;
        highlight();
      }
      const submit = openPanel('快捷命令', query, [label('快捷命令', query), list], '执行', choose);
      query.addEventListener('input', filter);
      query.addEventListener('keydown', event => {
        if (event.isComposing || !matches.length || !['ArrowDown','ArrowUp'].includes(event.key)) return;
        event.preventDefault();
        index = (index + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
        highlight();
      });
      filter();
    }

    function showOutline() {
      const list = element('div', 'outline');
      const target = mode === 'visual' ? body : sourcePreview;
      const headings = [...target.querySelectorAll('h1,h2,h3,h4,h5,h6')];
      const lines = mode === 'source' ? codec.headingLines(source) : [];
      headings.forEach((heading, index) => {
        const title = heading.cloneNode(true);
        title.querySelectorAll(mathSelector).forEach(item => { item.textContent = item.dataset.hfcTex; });
        const entry = button(title.textContent.trim() || '无标题', () => {
          closePanel(false);
          if (mode === 'source') {
            const start = source.split('\n').slice(0, lines[index]).reduce((n, line) => n + line.length + 1, 0);
            sourceField.focus();
            sourceField.setSelectionRange(start, start);
            sourceField.scrollTop = Math.max(0, lines[index] * parseFloat(surface.getComputedStyle(sourceField).lineHeight) - 80);
          } else if (mode === 'visual') {
            const range = doc.createRange();
            range.selectNodeContents(heading);
            range.collapse(true);
            setCaret(range);
          }
          if (mode !== 'source') heading.scrollIntoView({block: 'center'});
        }, list);
        entry.style.paddingInlineStart = (.6 + (Number(heading.tagName[1]) - 1) * .85) + 'rem';
      });
      if (!headings.length) list.textContent = '使用标题样式后，这里会列出文章大纲。';
      const close = openPanel('文章大纲', list, [list], '关闭大纲', closePanel);
      close.nextElementSibling.remove();
      (list.firstElementChild || close).focus();
    }

    function findReplace() {
      const selected = mode === 'source'
        ? sourceField.value.substring(sourceField.selectionStart, sourceField.selectionEnd)
        : mode === 'visual' ? activeRange().toString() : '';
      showMode('source', false);
      const query = element('input');
      query.value = selected.split('\n')[0].slice(0, 250);
      query.required = true;
      const replacement = element('input');
      const summary = element('span');
      summary.setAttribute('role', 'status');
      const actions = element('div', 'formula-actions');
      let previous = -1;
      function locate(start) {
        const term = query.value;
        let index = term ? source.indexOf(term, start) : -1;
        if (index < 0 && term) index = source.indexOf(term);
        previous = index;
        if (index < 0) {
          summary.textContent = term ? '没有找到匹配内容' : '请输入查找内容';
          return;
        }
        const before = source.slice(0, index);
        const line = before.split('\n').length;
        summary.textContent = '第 ' + line + ' 行 · 共 ' + (source.split(term).length - 1) + ' 处';
        sourceField.focus({preventScroll: true});
        sourceField.setSelectionRange(index, index + term.length);
        sourceField.scrollTop = Math.max(0, (line - 2) * parseFloat(surface.getComputedStyle(sourceField).lineHeight));
      }
      button('替换当前', () => {
        if (previous < 0 || !source.startsWith(query.value, previous)) return locate(0);
        sourceField.setRangeText(replacement.value, previous, previous + query.value.length, 'end');
        change(sourceField.value);
        locate(previous + replacement.value.length);
      }, actions);
      button('全部替换', () => {
        if (!query.value) return locate(0);
        const fragments = source.split(query.value);
        sourceField.value = fragments.join(replacement.value);
        change(sourceField.value);
        previous = -1;
        summary.textContent = '已替换 ' + (fragments.length - 1) + ' 处，可撤销';
      }, actions);
      query.addEventListener('input', () => { previous = -1; summary.textContent = ''; });
      openPanel('源码查找与替换', query, [
        label('查找源码（区分大小写，包含代码与公式）', query), label('替换为', replacement), actions, summary,
      ], '查找下一个', () => locate(previous < 0 ? 0 : previous + query.value.length));
      query.select();
    }

    function wrapSelection(mark) {
      const start = sourceField.selectionStart;
      const end = sourceField.selectionEnd;
      const selected = sourceField.value.slice(start, end);
      sourceField.setRangeText(mark + selected + mark, start, end, 'end');
      sourceField.setSelectionRange(start + mark.length, end + mark.length);
      change(sourceField.value);
    }

    function closePanel(restore = true) {
      panel.replaceChildren();
      panel.hidden = true;
      if (restore) {
        if (mode === 'source') sourceField.focus();
        else if (mode === 'preview') sourcePreview.focus({preventScroll: true});
        else setCaret(avoidAtom(activeRange()));
      }
    }

    function label(text, control) {
      const node = element('label', 'field', text);
      node.append(control);
      return node;
    }

    function openPanel(title, field, controls, submitText, action) {
      const form = element('form', 'formula');
      form.setAttribute('aria-label', title);
      const actions = element('div', 'formula-actions');
      const submit = button(submitText, () => {}, actions);
      submit.type = 'submit';
      submit.classList.add(parts('tool--primary'));
      button('取消', () => closePanel(), actions);
      form.append(...controls, actions);
      form.addEventListener('submit', event => {
        event.preventDefault();
        action();
      });
      form.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !event.isComposing) {
          event.stopPropagation();
          event.preventDefault();
          closePanel();
        }
      });
      panel.replaceChildren(form);
      panel.hidden = false;
      field.focus();
      return submit;
    }

    function openFormula(existing = null) {
      const text = element('textarea');
      text.rows = 3;
      text.maxLength = codec.formulaLimit;
      text.dir = 'ltr';
      text.spellcheck = false;
      text.value = existing?.dataset.hfcTex || '';
      const placement = element('select');
      const inline = element('option', null, '行内');
      inline.value = 'inline';
      const display = element('option', null, '独立成行');
      display.value = 'display';
      placement.append(inline, display);
      placement.value = existing?.dataset.hfcDisplay ? 'display' : 'inline';
      const preview = element('div', 'formula-preview');
      preview.setAttribute('aria-label', '公式预览');
      const issue = element('div', 'formula-issue');
      issue.setAttribute('role', 'status');
      const control = openPanel('LaTeX 公式', text, [
        label('LaTeX 公式', text), label('公式位置', placement), preview, issue,
      ], existing ? '保存公式' : '插入公式', () => {
        if (control.disabled) return;
        const node = codec.makeFormula(doc, text.value.trim(), placement.value === 'display', true);
        node.classList.add(parts('atom'));
        const standalone = Boolean(node.dataset.hfcDisplay);
        if (standalone) node.classList.add(parts('atom--display'));
        const range = avoidAtom(activeRange());
        if (existing && body.contains(existing)) {
          if (Boolean(existing.dataset.hfcDisplay) === standalone) {
            existing.replaceWith(node);
          } else if (standalone) {
            range.setStartBefore(existing);
            range.collapse(true);
            existing.remove();
            placeBlock(node, range);
          } else {
            const paragraph = element('p');
            paragraph.append(node);
            existing.replaceWith(paragraph);
          }
        } else {
          if (standalone) {
            range.collapse(false);
            placeBlock(node, range);
          } else {
            range.deleteContents();
            placeInline(node, range);
          }
        }
        closePanel(false);
        if (standalone) focusFollowing(node);
        else placeAfter(node);
        saveBody();
      });
      function updatePreview() {
        const value = text.value.trim();
        const standalone = placement.value === 'display';
        const multiline = !standalone && /\r|\n/.test(value);
        preview.replaceChildren();
        let message = multiline ? '多行公式请选择独立成行。' : '';
        if (value && !multiline) {
          const sample = codec.makeFormula(doc, value, standalone, false);
          preview.append(sample);
          if (sample.querySelector('.katex-error')) message = '这个公式暂时无法排版，请检查 LaTeX 语法。';
        }
        issue.textContent = message;
        preview.hidden = !value || multiline;
        control.disabled = !value || Boolean(message);
      }
      text.addEventListener('input', updatePreview);
      placement.addEventListener('change', updatePreview);
      updatePreview();
    }

    function openLink() {
      const range = avoidAtom(activeRange());
      const title = element('input');
      title.value = range.toString();
      const address = element('input');
      address.inputMode = 'url';
      const issue = element('div', 'formula-issue');
      issue.setAttribute('role', 'status');
      openPanel('插入链接', address, [
        label('链接文本', title), label('链接地址', address), issue,
      ], '添加链接', () => {
        const url = address.value.trim();
        if (!/^(?:https?:\/\/|mailto:|tel:|\/(?!\/)|\.\.?\/|#)/i.test(url) || /[\s\\]/.test(url)) {
          issue.textContent = '请输入有效的网址、邮箱链接或站内路径。';
          return;
        }
        const link = element('a', null, title.value.trim() || url);
        link.setAttribute('href', url);
        range.deleteContents();
        placeInline(link, range);
        closePanel(false);
        placeAfter(link);
        saveBody();
      });
    }

    function activateFormula(event) {
      const node = event.target.closest(mathSelector);
      if (node && body.contains(node)) {
        event.preventDefault();
        openFormula(node);
      } else if (event.type === 'click' && event.target.closest('a')) {
        event.preventDefault();
      }
    }

    body.addEventListener('input', event => {
      if (!panel.hidden && !applyingTool) closePanel(false);
      if (!applyingTool) saveBody(event.inputType?.startsWith('insert') && event.inputType !== 'insertFromPaste');
    });
    body.addEventListener('click', activateFormula);
    doc.addEventListener('selectionchange', () => {
      if (mode === 'visual' && panel.hidden) rememberSelection();
    }, {signal: lifetime.signal});
    body.addEventListener('mouseup', rememberSelection);
    body.addEventListener('keyup', rememberSelection);
    sourcePreview.addEventListener('click', event => {
      if (event.target.closest('a')) event.preventDefault();
    });
    sourceField.addEventListener('paste', event => event.stopPropagation());
    body.addEventListener('paste', event => {
      event.stopPropagation();
      event.preventDefault();
      doc.execCommand('insertText', false, event.clipboardData?.getData('text/plain') || '');
      saveBody();
    });
    body.addEventListener('drop', event => { event.stopPropagation(); event.preventDefault(); });
    body.addEventListener('keydown', event => {
      if (event.isComposing) return;
      if (event.target.matches(mathSelector) && (event.key === 'Enter' || event.key === ' ')) {
        activateFormula(event);
      } else if (event.key === 'Tab' && event.target === body) {
        const cell = currentSelection()?.startContainer;
        const current = (cell?.nodeType === 1 ? cell : cell?.parentElement)?.closest('td,th');
        if (!current) return;
        const cells = Array.from(current.closest('table').querySelectorAll('td,th'));
        const next = cells[cells.indexOf(current) + (event.shiftKey ? -1 : 1)];
        if (event.shiftKey && !next) return;
        event.preventDefault();
        if (next) return selectCell(next);
        selectCell(newRow(current.closest('table'), -1).cells[0]);
        saveBody();
      }
    });
    root.addEventListener('keydown', event => {
      if (event.isComposing) return;
      if (event.target === body || event.target === sourceField || panel.contains(event.target)) {
        // Let the nested editor handle its own keyboard commands.
        if (!event.metaKey && !event.ctrlKey && ['Enter', 'Backspace', 'Delete', 'ArrowUp', 'ArrowDown'].includes(event.key)) event.stopPropagation();
        if ((event.ctrlKey || event.metaKey) && ['b','i','k','z','y'].includes(event.key.toLowerCase())) event.stopPropagation();
      }
      if (event.key === 'Escape' && !panel.hidden) {
        event.preventDefault();
        return closePanel();
      }
      if (!(event.ctrlKey || event.metaKey) || event.altKey) return;
      const key = event.key.toLowerCase();
      if (panel.contains(event.target)) return;
      if (key === 'h' && event.shiftKey) {
        event.preventDefault();
        return findReplace();
      }
      if (mode === 'preview') return;
      if (mode === 'visual' && key === '/') {
        event.preventDefault();
        event.stopPropagation();
        rememberSelection();
        return commands();
      }
      if (!event.shiftKey && (key === 'b' || key === 'i')) {
        event.preventDefault();
        if (mode === 'source') wrapSelection(key === 'b' ? '**' : '*');
        else {
          rememberSelection();
          runFormat(key === 'b' ? 'bold' : 'italic');
        }
        return;
      }
      if (mode === 'visual' && key === 'k') {
        event.preventDefault();
        rememberSelection();
        return openLink();
      }
      if (!['z', 'y'].includes(key)) return;
      event.preventDefault();
      if (key === 'y' || event.shiftKey) restoreHistory(redo, undo);
      else restoreHistory(undo, redo);
    });
    sourceField.addEventListener('input', () => {
      if (!panel.hidden) closePanel(false);
      change(sourceField.value, true);
    });
    sourceField.addEventListener('selectionchange', updatePosition);
    function syncPreview() {
      if (mode !== 'source') return;
      const extent = sourceField.scrollHeight - sourceField.clientHeight;
      sourcePreview.scrollTop = extent > 0 ? (sourcePreview.scrollHeight - sourcePreview.clientHeight) * sourceField.scrollTop / extent : 0;
    }
    sourceField.addEventListener('scroll', syncPreview);
    visual.disabled = read.disabled = !codec?.available;
    if (!codec?.available) root.classList.add(parts('plain'));
    if (!codec?.available) sourcePreview.hidden = true;
    showMode(codec?.available ? 'visual' : 'source', false);

    return {
      destroy() {
        lifetime.abort();
        root.remove();
      },
      getSource: () => source,
      setSource: value => {
        source = String(value || '');
        returnToBody = mode === 'visual';
        undo.length = redo.length = 0;
        lastTyping = 0;
        closePanel(false);
        if (mode === 'visual') paint(body, source, true);
        else {
          sourceField.value = source;
          paint(sourcePreview, source, false);
        }
        bookmark = null;
        syncHistoryButtons();
      },
      focus: () => mode === 'visual' ? setCaret(activeRange()) : (mode === 'preview' ? sourcePreview : sourceField).focus(),
    };
  }

  window.HFCWriterCanvas = { mount, icon };
})(window);
