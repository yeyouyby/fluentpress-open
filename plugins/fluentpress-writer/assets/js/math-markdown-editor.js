(function (wp) {
  'use strict';

  const { registerBlockType } = wp.blocks;
  const { useBlockProps } = wp.blockEditor;
  const { createElement: h, useLayoutEffect, useRef } = wp.element;
  const { __ } = wp.i18n;
  const domain = 'fluentpress-writer';
  const translate = text => __(text, domain);
  const escaping = { '~': '~7E', '<': '~3C', '>': '~3E', '&': '~26', '[': '~5B', ']': '~5D' };
  const unescaping = { '~7E': '~', '~3C': '<', '~3E': '>', '~26': '&', '~5B': '[', '~5D': ']' };

  function decodeSource(value) {
    if (!value?.startsWith('v1:')) return null;
    const decoded = value.slice(3).replace(/~(?:7E|3C|3E|26|5B|5D)/g, token => unescaping[token]);
    return encodeSource(decoded) === value ? decoded : null;
  }

  function encodeSource(text) {
    return 'v1:' + text.replace(/[~<>&[\]]/g, char => escaping[char]);
  }

  // External changes such as revision restores can reset the canvas.
  // Local edits must retain the selection and undo stack.
  function Edit({ attributes, setAttributes }) {
    const source = decodeSource(attributes.encodedSource) ?? attributes.source ?? '';
    const host = useRef(null);
    const canvas = useRef(null);
    const latest = useRef(null);
    latest.current = { source, setAttributes };
    const block = useBlockProps({ className: 'hfc-writer fpw-block' });
    useLayoutEffect(() => {
      canvas.current = window.HFCWriterCanvas.mount(host.current, {
        source: latest.current.source,
        onChange(value) {
          latest.current.setAttributes({ encodedSource: encodeSource(value), source: '' });
        },
      });
      return () => {
        canvas.current.destroy();
        canvas.current = null;
      };
    }, []);
    useLayoutEffect(() => {
      if (canvas.current.getSource() !== source) canvas.current.setSource(source);
    }, [source]);
    return h('div', block, h('div', { ref: host, className: 'hfc-writer__paper' }));
  }

  registerBlockType('fluentpress-core/math-markdown', {
    apiVersion: 3,
    title: translate('Markdown 与 LaTeX'),
    description: translate('用可视化工具编辑 Markdown 正文和 LaTeX 数学公式。'),
    category: 'text',
    icon: 'editor-code',
    attributes: {
      source: { type: 'string', default: '' },
      encodedSource: { type: 'string', default: '' },
    },
    supports: { html: false },
    edit: Edit,
    save: () => null,
  });
})(window.wp);
