(function (window) {
  'use strict';

  const translate = text => window.wp?.i18n?.__(text, 'fluentpress-writer') || text;
  const formulaLimit = 2048;

  function escaped(text, index) {
    let slashes = 0;
    while (index > 0 && text[--index] === '\\') slashes += 1;
    return slashes % 2 === 1;
  }

  function inlineMath(state, silent) {
    const { src, pos, posMax } = state;
    if (src[pos] !== '$' || src[pos + 1] === '$' || /\s/.test(src[pos + 1] || '') || escaped(src, pos)) return false;
    const last = Math.min(posMax, pos + formulaLimit + 2);
    for (let end = pos + 1; end < last; end += 1) {
      if (src[end] === '\n') return false;
      if (src[end] !== '$' || escaped(src, end)) continue;
      if (end === pos + 1 || /\s/.test(src[end - 1]) || /[\d$]/.test(src[end + 1] || '')) return false;
      if (!silent) state.push('hfc_inline_math', 'span', 0).content = src.slice(pos + 1, end);
      state.pos = end + 1;
      return true;
    }
    return false;
  }

  function displayMath(state, start, end, silent) {
    const line = index => state.src.slice(state.bMarks[index] + state.tShift[index], state.eMarks[index]);
    if (state.sCount[start] - state.blkIndent >= 4) return false;
    const marker = line(start).trim();
    if (!marker.startsWith('$$') || marker.startsWith('$$$')) return false;
    let formula = marker.slice(2);
    let next = start + 1;
    if (formula.endsWith('$$') && !escaped(formula, formula.length - 2)) {
      formula = formula.slice(0, -2).trim();
    } else if (formula === '') {
      const lines = [];
      while (next < end) {
        const candidate = line(next);
        const indentation = state.sCount[next] - state.blkIndent;
        if (candidate.trim() === '$$' && indentation < 4) break;
        if (indentation < 0 && candidate.trim() !== '') return false;
        lines.push(candidate);
        next += 1;
      }
      if (next === end) return false;
      formula = lines.join('\n').trim();
      next += 1;
    } else {
      return false;
    }
    if (formula === '') return false;
    if (silent) return true;
    const token = state.push('hfc_display_math', 'div', 0);
    token.block = true;
    token.map = [start, next];
    token.content = formula;
    state.line = next;
    return true;
  }

  function formulaMarkup(tex, display, escapeHtml) {
    const tag = display ? 'div' : 'span';
    const modifier = display ? ' hfc-mm-editor__math--display' : '';
    const mode = display ? ' data-hfc-display="1"' : '';
    return '<' + tag + ' class="hfc-mm-editor__math' + modifier + '" contenteditable="false"' + mode
      + ' data-hfc-tex="' + escapeHtml(tex) + '">' + escapeHtml(tex) + '</' + tag + '>';
  }

  const markdown = typeof window.markdownit === 'function' ? window.markdownit({ html: false }) : null;
  const turndown = typeof window.TurndownService === 'function'
    ? new window.TurndownService({ headingStyle: 'atx', codeBlockStyle: 'fenced', bulletListMarker: '-' }) : null;

  if (markdown && turndown) {
    markdown.inline.ruler.after('escape', 'hfc_inline_math', inlineMath);
    markdown.block.ruler.before('paragraph', 'hfc_display_math', displayMath, { alt: ['paragraph', 'reference', 'blockquote'] });
    markdown.renderer.rules.hfc_inline_math = (tokens, index) => formulaMarkup(tokens[index].content, false, markdown.utils.escapeHtml);
    markdown.renderer.rules.hfc_display_math = (tokens, index) => formulaMarkup(tokens[index].content, true, markdown.utils.escapeHtml) + '\n';

    if (window.turndownPluginGfm) turndown.use(window.turndownPluginGfm.gfm);
    turndown.addRule('fpw_strike', {
      filter: ['del', 's', 'strike'],
      replacement: text => '~~' + text + '~~',
    });
    turndown.addRule('fpw_cell', {
      filter: ['th', 'td'],
      replacement: (text, node) => (node.cellIndex === 0 ? '| ' : ' ')
        + text.replace(/\s*\n\s*/g, ' ').trim().replace(/(\\*)\|/g, (match, slashes) => slashes.length % 2 ? match : slashes + '\\|') + ' |',
    });
    turndown.addRule('hfc_formula', {
      filter: node => node.hasAttribute('data-hfc-tex'),
      replacement: (text, node) => {
        const tex = node.getAttribute('data-hfc-tex');
        return node.getAttribute('data-hfc-display') === '1' ? '\n\n$$\n' + tex + '\n$$\n\n' : '$' + tex + '$';
      },
    });
    turndown.addRule('hfc_visual_code', {
      filter: node => node.nodeName === 'PRE' && (!node.firstElementChild || node.firstElementChild.nodeName !== 'CODE'),
      replacement: (text, node) => {
        const code = node.textContent.replace(/\n$/, '');
        const longest = (code.match(/`+/g) || []).reduce((length, backticks) => Math.max(length, backticks.length), 2);
        const fence = '`'.repeat(longest + 1);
        return '\n\n' + fence + '\n' + code + '\n' + fence + '\n\n';
      },
    });
  }

  function paintFormula(node, interactive) {
    const tex = node.getAttribute('data-hfc-tex');
    if (interactive) {
      node.tabIndex = 0;
      node.setAttribute('role', 'button');
      node.setAttribute('aria-label', translate('编辑公式') + ' ' + tex);
    }
    if (window.katex && tex.length <= formulaLimit) {
      window.katex.render(tex, node, {
        displayMode: node.getAttribute('data-hfc-display') === '1',
        throwOnError: false,
        trust: false,
        strict: 'ignore',
        maxExpand: 500,
        maxSize: 15,
      });
    } else {
      node.textContent = tex;
    }
    node.setAttribute('data-hfc-painted', '');
  }

  function paintContent(element, source, interactive) {
    element.innerHTML = markdown.render(source);
    element.querySelectorAll('[data-hfc-tex]').forEach(node => paintFormula(node, interactive));
  }

  function serialize(element) {
    const snapshot = element.cloneNode(true);
    snapshot.querySelectorAll('[data-hfc-tex]').forEach(node => { node.textContent = node.getAttribute('data-hfc-tex'); });
    snapshot.querySelectorAll('th').forEach(cell => {
      if (cell.style.textAlign) cell.setAttribute('align', cell.style.textAlign);
    });
    return turndown.turndown(snapshot);
  }

  function makeFormula(document, tex, display, interactive) {
    const node = document.createElement(display ? 'div' : 'span');
    node.contentEditable = 'false';
    node.dataset.hfcTex = tex;
    if (display) node.dataset.hfcDisplay = '1';
    paintFormula(node, interactive);
    return node;
  }

  window.HFCMathMarkdownCodec = {
    available: Boolean(markdown && turndown),
    formulaLimit,
    headingLines: source => markdown.parse(source, {}).filter(token => token.type === 'heading_open').map(token => token.map[0]),
    formulaMarkup: (tex, display) => formulaMarkup(tex, display, markdown.utils.escapeHtml),
    paintContent,
    paintFormula,
    serialize,
    makeFormula,
  };
})(window);
