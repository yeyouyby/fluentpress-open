/**
 * FluentPress — 评论区交互（原生 JS，无框架 / 无 jQuery）
 *
 * 后端契约（wp-plugin/fluentpress-core/handle/CommentHandler.php）：
 *   提交：POST admin-ajax.php  action=hfc_comment       nonce=hfc_comment
 *         字段 cid / parent / text / author / email / url / secret('1')
 *         返回 {code:0,msg,data:{id,status:'approved'|'moderation',author,secret,date}}
 *         错误 code：400 参数 / 403 未开放 / 409 重复 / 429 限流 / 500 其他
 *   点赞：POST admin-ajax.php  action=hfc_comment_like  nonce=hfc_comment_like
 *         字段 comment_id；返回 {code:0,data:{count}}；409=已赞（附 count）；429=限流
 *
 * 表情契约（沿用原主题 usr/OwO.json，见 _ref/原主题-theme/assets/js/origin/OwO.min.js）：
 *   { "<分组名>": { "name":"aru", "type":"image"|"emoticon",
 *                  "container":[{"icon":"despise","text":"鄙视"}] } }
 *   image    → 插入 " ::<name>:<icon>:: "，图片 <STATIC_PATH>img/emotion/<name>/<icon>.png
 *   emoticon → 直接插入 icon 文本
 *
 * 已注入的全局：libs/Enqueue.php → window.HF{ajax,themeUrl,nonce(hf_frontend),isSingular}
 *              component/header.php → window.LocalConst（文案 / STATIC_PATH / COOKIE_PATH…）
 *
 * 私密提交用服务端签发的 nonce，原生表单也有私密字段。
 *
 * 性能：全部事件委托（root 冒泡 + document 捕获），无轮询定时器。
 */
(function () {
  'use strict';

  var doc = document;
  var win = window;
  var signal = win.HFPjax && win.HFPjax.signal;
  var SVG_NS = 'http://www.w3.org/2000/svg';

  var root, form, textarea, parentField, postIdField, submitBtn, secretBox;
  var HF = win.HF || {};
  var LC = win.LocalConst || {};
  var CFG = win.HF_COMMENTS || {};

  var submitting = false;
  var likePending = Object.create(null);
  var replyState = null;
  var statusBox = null;
  var iconSeen = Object.create(null);
  var owo = { root: null, body: null, logo: null, open: false, data: null, loading: null, active: 0 };

  /* ================= 基础工具 ================= */

  function qs(sel, ctx) {
    return (ctx || root).querySelector(sel);
  }

  function qsa(sel, ctx) {
    return Array.prototype.slice.call((ctx || root).querySelectorAll(sel));
  }

  function closest(el, sel) {
    return el && el.closest ? el.closest(sel) : null;
  }

  function txt(key, fallback) {
    var v = LC[key];
    return typeof v === 'string' && v !== '' ? v : fallback;
  }

  function reduced() {
    return doc.documentElement.dataset.hfMotion === 'off'
      || !!(win.matchMedia && win.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  function scrollTo(el) {
    if (!el) return;
    el.scrollIntoView({ block: 'center', behavior: reduced() ? 'auto' : 'smooth' });
  }

  function ajaxUrl() {
    return CFG.ajax || HF.ajax || '/wp-admin/admin-ajax.php';
  }

  function staticPath() {
    return LC.STATIC_PATH || (HF.themeUrl ? HF.themeUrl + 'assets/' : '');
  }

  /**
   * 从主题为当前访问者签发的表单或页面配置中读取 nonce。
   */
  function nonceFor(action) {
    var fromForm = '';
    if (action === 'hfc_comment' && form) {
      var hidden = form.querySelector('input[name="hfc_comment_nonce"]');
      fromForm = form.getAttribute('data-hf-nonce') || (hidden ? hidden.value : '');
    }
    var list = [
      CFG.nonces && CFG.nonces[action],
      CFG[action],
      HF.comments && HF.comments.nonces && HF.comments.nonces[action],
      HF[action],
      fromForm,
      action === 'hfc_comment' ? LC.COMMENT_NONCE : LC.COMMENT_LIKE_NONCE
    ];
    for (var i = 0; i < list.length; i++) {
      if (typeof list[i] === 'string' && list[i] !== '') return list[i];
    }
    return '';
  }

  /** 统一请求：后端在非 2xx 时也返回 JSON，故先取文本再尝试解析 */
  function request(action, nonce, data) {
    var body = new URLSearchParams();
    body.set('action', action);
    body.set('nonce', nonce);
    Object.keys(data).forEach(function (k) {
      if (data[k] !== undefined && data[k] !== null) body.set(k, String(data[k]));
    });
    return fetch(ajaxUrl(), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: body.toString()
    }).then(function (res) {
      return res.text().then(function (raw) {
        var json = null;
        try {
          json = JSON.parse(raw);
        } catch (e) {
          json = null;
        }
        return { http: res.status, json: json, raw: raw };
      });
    });
  }

  /* ================= 图标（sprite 只含本请求用到的 symbol，缺失时按需补齐） ================= */

  function iconMarkup(name) {
    return '<svg class="hf-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24">'
      + '<use href="#hf-i-' + name + '"></use></svg>';
  }

  function ensureIcons(names) {
    if (!HF.themeUrl) return;
    names.forEach(function (name) {
      if (iconSeen[name]) return;
      iconSeen[name] = true;
      if (doc.getElementById('hf-i-' + name)) return;
      fetch(HF.themeUrl + 'assets/icons/' + name + '.svg', { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.text() : ''; })
        .then(function (svg) {
          if (!svg || doc.getElementById('hf-i-' + name)) return;
          var sprite = doc.querySelector('svg.hf-icon-sprite');
          if (!sprite) {
            sprite = doc.createElementNS(SVG_NS, 'svg');
            sprite.setAttribute('class', 'hf-icon-sprite');
            sprite.setAttribute('aria-hidden', 'true');
            sprite.setAttribute('width', '0');
            sprite.setAttribute('height', '0');
            doc.body.appendChild(sprite);
          }
          var sym = doc.createElementNS(SVG_NS, 'symbol');
          sym.setAttribute('id', 'hf-i-' + name);
          sym.setAttribute('viewBox', '0 0 24 24');
          sym.innerHTML = svg.replace(/^[\s\S]*?<svg[^>]*>/, '').replace(/<\/svg>\s*$/, '');
          sprite.appendChild(sym);
        })
        .catch(function () { /* 图标缺失不影响功能 */ });
    });
  }

  /* ================= aria-live 结果提示 ================= */

  function ensureStatus() {
    if (statusBox) return statusBox;
    var respond = qs('#respond');
    if (!respond) return null;
    statusBox = doc.createElement('div');
    statusBox.className = 'hf-comment-status';
    statusBox.setAttribute('role', 'status');
    statusBox.setAttribute('aria-live', 'polite');
    statusBox.setAttribute('aria-atomic', 'true');
    respond.insertBefore(statusBox, form || respond.firstChild);
    return statusBox;
  }

  function announce(kind, msg) {
    var box = ensureStatus();
    if (!box) return;
    var icon = kind === 'success' ? 'check' : kind === 'error' ? 'alert' : 'info';
    var cls = kind === 'success' ? 'hf-alert hf-alert--success'
      : kind === 'error' ? 'hf-alert hf-alert--error' : 'hf-alert';
    box.setAttribute('aria-live', kind === 'error' ? 'assertive' : 'polite');
    box.innerHTML = '<div class="' + cls + '">' + iconMarkup(icon) + '<span></span></div>';
    box.querySelector('span').textContent = msg;
    ensureIcons([icon]);
  }

  function clearStatus() {
    if (statusBox) {
      statusBox.innerHTML = '';
      statusBox.setAttribute('aria-live', 'polite');
    }
  }

  /* ================= 前端校验（不替代服务端校验） ================= */

  function setFieldError(input, msg) {
    if (!input) return;
    var group = closest(input, '.form-group') || input.parentNode;
    var err = group.querySelector('.hf-comment-field-error');
    if (!msg) {
      input.removeAttribute('aria-invalid');
      input.removeAttribute('aria-describedby');
      if (err) err.parentNode.removeChild(err);
      return;
    }
    if (!err) {
      err = doc.createElement('span');
      err.className = 'hf-comment-field-error';
      err.id = 'hf-err-' + (input.id || 'field');
      group.appendChild(err);
    }
    err.textContent = msg;
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('aria-describedby', err.id);
  }

  function emailRequired() {
    if (String(LC.COMMENT_NEED_EMAIL) === '1') return true;
    return !!qs('label[for="mail"] .required');
  }

  function validate() {
    var firstBad = null;
    function check(input, msg) {
      setFieldError(input, msg);
      if (msg && !firstBad) firstBad = input;
    }

    var text = textarea ? textarea.value.trim() : '';
    check(textarea, text === '' ? txt('COMMENT_CONTENT_INFO', '必须填写评论内容') : '');

    var author = qs('#author');
    if (author) {
      check(author, author.value.trim() === '' ? txt('COMMENT_NAME_INFO', '必须填写昵称或姓名') : '');
    }

    var mail = qs('#mail');
    if (mail) {
      var mv = mail.value.trim();
      if (mv === '') {
        check(mail, emailRequired() ? txt('COMMENT_EMAIL_INFO', '必须填写电子邮箱地址') : '');
      } else {
        check(mail, /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mv) ? '' : txt('COMMENT_EMAIL_LEGAL_INFO', '邮箱地址不合法'));
      }
    }

    var url = qs('#url');
    if (url) {
      var uv = url.value.trim();
      check(url, uv === '' || /^https?:\/\/[^\s]+\.[^\s]+/i.test(uv)
        ? '' : txt('COMMENT_URL_LEGAL_INFO', '网站或者博客地址不合法'));
    }

    if (firstBad) {
      firstBad.focus();
      scrollTo(firstBad);
    }
    return !firstBad;
  }

  /* ================= 提交 ================= */

  function setLoading(on) {
    if (!form) return;
    form.classList.toggle('is-loading', !!on);
    form.setAttribute('aria-busy', on ? 'true' : 'false');
    if (submitBtn) submitBtn.disabled = !!on;
  }

  function collect() {
    var data = {
      cid: postIdField ? postIdField.value : '',
      parent: parentField ? parentField.value || '0' : '0',
      text: textarea ? textarea.value : '',
      secret: secretBox && secretBox.checked ? '1' : '0'
    };
    var author = qs('#author');
    var mail = qs('#mail');
    var url = qs('#url');
    if (author) data.author = author.value.trim();
    if (mail) data.email = mail.value.trim();
    if (url) data.url = url.value.trim();
    return data;
  }

  function nativeSubmit() {
    // 表单内有 name="submit" 的按钮，会遮蔽 form.submit，故走原型方法
    HTMLFormElement.prototype.submit.call(form);
  }

  function submitForm() {
    if (!form || submitting) return;
    if (form.requestSubmit) form.requestSubmit(submitBtn || undefined);
    else if (submitBtn) submitBtn.click();
  }

  function resetAfterSubmit() {
    if (textarea) textarea.value = '';
    if (secretBox) {
      secretBox.checked = false;
      secretBox.setAttribute('aria-checked', 'false');
    }
    cancelReply(true);
    [textarea, qs('#author'), qs('#mail'), qs('#url')].forEach(function (el) {
      setFieldError(el, '');
    });
  }

  function onSubmit(ev) {
    if (!CFG.ajaxEnabled) return;
    ev.preventDefault();
    if (submitting) return;
    clearStatus();
    if (!validate()) {
      announce('error', txt('COMMENT_SUBMIT_ERROR', '提交失败，请重试！'));
      return;
    }

    var payload = collect();
    var nonce = nonceFor('hfc_comment');

    if (!nonce) {
      if (payload.secret === '1') {
        announce('error', txt('COMMENT_AJAX_ERROR', '私密评论的安全校验已过期，请刷新后重试。'));
        return;
      }
      setLoading(true);
      nativeSubmit();
      return;
    }

    submitting = true;
    setLoading(true);
    request('hfc_comment', nonce, payload)
      .then(function (res) {
        var j = res.json;
        if (!j || typeof j.code === 'undefined') {
          announce('error', res.http === 403 || res.raw === '-1' || res.raw === '0'
            ? '安全校验已过期，请刷新页面后重试'
            : txt('COMMENT_AJAX_ERROR', '评论请求失败') + '（HTTP ' + res.http + '）');
          return;
        }
        if (Number(j.code) !== 0) {
          var msg = j.msg || txt('COMMENT_SUBMIT_ERROR', '提交失败，请重试！');
          if (Number(j.code) === 429) msg += '（站点限流：请等待间隔后重试）';
          announce('error', msg);
          return;
        }
        var d = j.data || {};
        announce('success', j.msg || '评论成功');
        resetAfterSubmit();
        if (d.status === 'approved' && d.id) insertFromServer(d.id, payload);
        else insertLocal(d, payload, true);
      })
      .catch(function () {
        announce('error', txt('COMMENT_AJAX_ERROR', '评论请求失败') + '，请检查网络后重试');
      })
      .then(function () {
        submitting = false;
        setLoading(false);
      });
  }

  /* ================= 就地插入新评论 ================= */

  function syncCount() {
    var title = qs('.comments-title');
    if (!title) return;
    var n = qsa('#post-comment-list li.comment-body').length;
    var t = title.textContent.trim();
    title.textContent = /^\d/.test(t) ? t.replace(/^\d+/, String(n)) : n + ' 条评论';
  }

  function dropEmptyState() {
    var empty = qs('.hf-comment-empty');
    if (empty) empty.parentNode.removeChild(empty);
  }

  function markNew(li) {
    if (!li) return;
    li.classList.add('is-new');
    scrollTo(li);
  }

  /** 拉取服务端渲染片段，保证插入结构与服务端完全一致 */
  function insertFromServer(id, payload) {
    var base = win.location.href.split('#')[0];
    var url = base + (base.indexOf('?') >= 0 ? '&' : '?') + 'hf_frag=' + Date.now();
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { return r.ok ? r.text() : ''; })
      .then(function (html) {
        if (!html) throw new Error('empty');
        var frag = new DOMParser().parseFromString(html, 'text/html');
        var node = frag.getElementById('comment-' + id);
        if (!node) throw new Error('missing');
        placeServerNode(node, frag, id);
      })
      .catch(function () {
        insertLocal({ id: id, status: 'approved' }, payload, false);
      });
  }

  function placeServerNode(node, frag, id) {
    var live = qs('#post-comment-list');
    var list = qs('ol.comment-list');
    dropEmptyState();

    if (!list) {
      var fresh = frag.getElementById('post-comment-list');
      if (live && fresh) live.innerHTML = fresh.innerHTML;
      markNew(qs('#comment-' + id));
      return;
    }

    // 服务端可能因嵌套深度上限把回复放到别的层级，以片段里的真实父级为准
    var wrap = node.parentNode;
    var target = list;
    if (wrap && wrap.classList && wrap.classList.contains('comment-children')) {
      var hostLi = wrap.parentNode;
      var liveHost = hostLi && hostLi.id ? doc.getElementById(hostLi.id) : null;
      if (liveHost) {
        target = liveHost.querySelector(':scope > .comment-children');
        if (!target) {
          target = doc.createElement('ul');
          target.className = 'comment-children list-unstyled m-l-xxl';
          liveHost.appendChild(target);
        }
      }
    }
    var imported = doc.importNode(node, true);
    target.appendChild(imported);
    syncCount();
    markNew(imported);
  }

  function avatarFallback() {
    var img = qs('#post-comment-list a.comment-avatar img') || qs('.author-avatar');
    return img ? img.getAttribute('src') : '';
  }

  function appendLines(host, text) {
    String(text).split(/\r\n|\r|\n/).forEach(function (line, i) {
      if (i) host.appendChild(doc.createElement('br'));
      host.appendChild(doc.createTextNode(line));
    });
  }

  function chip(text) {
    var p = doc.createElement('p');
    p.className = 'commentReview';
    p.textContent = text;
    return p;
  }

  /**
   * 本地兜底节点：结构与 hf_comment_body() 一致。
   * 用于「等待审核」（服务端不渲染未审核评论）与片段拉取失败两种场景。
   */
  function insertLocal(data, payload, moderation) {
    var id = data.id || 'tmp-' + Date.now();
    var parent = String(payload.parent || '0');
    var author = data.author || payload.author || '';
    var live = qs('#post-comment-list');
    if (!live) return;
    dropEmptyState();

    var list = qs('ol.comment-list');
    if (!list) {
      var title = qs('.comments-title');
      if (!title) {
        title = doc.createElement('h4');
        title.className = 'comments-title';
        title.textContent = '0 条评论';
        live.appendChild(title);
      }
      list = doc.createElement('ol');
      list.className = 'comment-list';
      live.appendChild(list);
    }

    var target = list;
    if (parent !== '0') {
      var host = doc.getElementById('comment-' + parent);
      if (host) {
        target = host.querySelector(':scope > .comment-children');
        if (!target) {
          target = doc.createElement('ul');
          target.className = 'comment-children list-unstyled m-l-xxl';
          host.appendChild(target);
        }
      }
    }

    var li = doc.createElement('li');
    li.id = 'comment-' + id;
    li.className = 'comment-body ' + (target === list ? 'comment-parent' : 'comment-child')
      + ' comment-odd is-new' + (moderation ? ' is-moderation' : '');

    var card = doc.createElement('div');
    card.id = 'div-comment-' + id;
    card.className = 'comment-body';

    var avatar = doc.createElement('a');
    avatar.className = 'thumb-sm comment-avatar avatar';
    avatar.setAttribute('rel', 'nofollow');
    var img = doc.createElement('img');
    img.setAttribute('nogallery', '');
    img.className = 'img-40px photo img-square normal-shadow';
    img.loading = 'lazy';
    img.alt = author;
    img.src = avatarFallback();
    avatar.appendChild(img);

    var main = doc.createElement('div');
    main.className = 'comment-main';

    var meta = doc.createElement('div');
    meta.className = 'comment-meta';
    var vcard = doc.createElement('span');
    vcard.className = 'comment-author vcard';
    var fn = doc.createElement('b');
    fn.className = 'fn';
    fn.textContent = author;
    vcard.appendChild(fn);
    if (!moderation && data.id) {
      var star = doc.createElement('a');
      star.className = 'post-comment-star star_talk';
      star.setAttribute('data-coid', String(id));
      star.innerHTML = iconMarkup('heart') + '&nbsp;<span class="star_count"></span>';
      vcard.appendChild(star);
    }
    meta.appendChild(vcard);
    var metadata = doc.createElement('div');
    metadata.className = 'comment-metadata';
    var time = doc.createElement('time');
    time.className = 'format_time';
    time.textContent = data.date || '';
    metadata.appendChild(time);
    meta.appendChild(metadata);

    var content = doc.createElement('div');
    content.className = 'comment-content';
    var at = doc.createElement('span');
    at.className = 'comment-author-at';
    var atB = doc.createElement('b');
    if (moderation) atB.appendChild(chip('（评论审核中）'));
    if (parent !== '0') {
      var hostLi = doc.getElementById('comment-' + parent);
      var hostName = hostLi ? hostLi.querySelector('.comment-author .fn') : null;
      var a = doc.createElement('a');
      a.setAttribute('href', '#comment-' + parent);
      a.textContent = '@' + (hostName ? hostName.textContent.trim() : '');
      atB.appendChild(a);
    }
    at.appendChild(atB);
    var body = doc.createElement('div');
    body.className = 'comment-content-true';
    var raw = String(payload.text || '');
    if (payload.secret === '1') {
      body.appendChild(chip('（私密）'));
      raw = raw.replace(/\[\/?secret\]/g, '');
    }
    appendLines(body, raw);
    content.appendChild(at);
    content.appendChild(body);

    main.appendChild(meta);
    main.appendChild(content);

    if (!moderation && data.id) {
      var reply = doc.createElement('div');
      reply.className = 'comment-reply';
      var link = doc.createElement('a');
      link.className = 'comment-reply-link';
      link.setAttribute('rel', 'nofollow');
      link.setAttribute('href', '#respond');
      link.setAttribute('data-commentid', String(id));
      link.setAttribute('data-postid', String(payload.cid || ''));
      link.textContent = '回复';
      reply.appendChild(link);
      main.appendChild(reply);
    }

    card.appendChild(avatar);
    card.appendChild(main);
    li.appendChild(card);
    target.appendChild(li);
    ensureIcons(['heart']);
    syncCount();
    markNew(li);
  }

  /* ================= 点赞 ================= */

  function setLiked(star, on) {
    star.classList.toggle('is-liked', !!on);
    var svg = star.querySelector('.hf-icon');
    if (svg) svg.classList.toggle('starred', !!on);
    star.setAttribute('aria-pressed', on ? 'true' : 'false');
  }

  function setCount(el, n) {
    if (!el) return;
    var v = parseInt(n, 10);
    el.textContent = v > 0 ? String(v) : '';
  }

  function rememberLike(coid) {
    try {
      var name = 'extend_say_stars';
      var cur = doc.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
      var ids = cur ? decodeURIComponent(cur[1]).split(',') : [];
      if (ids.indexOf(String(coid)) >= 0) return;
      ids.push(String(coid));
      ids = ids.filter(function (v) { return v !== ''; }).slice(-200);
      doc.cookie = name + '=' + encodeURIComponent(ids.join(','))
        + ';path=' + (LC.COOKIE_PATH || '/') + ';max-age=31536000;samesite=Lax';
    } catch (e) { /* cookie 不可写时忽略 */ }
  }

  function onLike(star) {
    var coid = star.getAttribute('data-coid');
    if (!coid) return;
    var countEl = star.querySelector('.star_count');
    var prev = countEl ? parseInt(countEl.textContent, 10) || 0 : 0;

    if (star.classList.contains('is-liked') || star.querySelector('.hf-icon.starred')) {
      announce('info', txt('STAR_REPEAT', '您已点赞'));
      return;
    }
    if (likePending[coid]) return;

    var nonce = nonceFor('hfc_comment_like');
    if (!nonce) {
      announce('error', '点赞暂不可用：页面缺少 hfc_comment_like 安全令牌，请刷新或联系站长');
      return;
    }

    // 乐观更新
    likePending[coid] = true;
    star.classList.add('is-pending');
    setLiked(star, true);
    setCount(countEl, prev + 1);

    function rollback(msg) {
      setLiked(star, false);
      setCount(countEl, prev);
      announce('error', msg);
    }

    request('hfc_comment_like', nonce, { comment_id: coid })
      .then(function (res) {
        var j = res.json;
        var code = j ? Number(j.code) : -1;
        var count = j && j.data && typeof j.data.count !== 'undefined' ? j.data.count : null;
        if (code === 0) {
          setCount(countEl, count === null ? prev + 1 : count);
          rememberLike(coid);
          announce('success', txt('STAR_SUCCESS', '点赞成功'));
        } else if (code === 409) {
          // 服务端判定已赞：保留点赞态，用服务端计数纠正
          if (count !== null) setCount(countEl, count);
          rememberLike(coid);
          announce('info', (j && j.msg) || txt('STAR_REPEAT', '您已点赞'));
        } else if (!j && (res.http === 403 || res.raw === '-1')) {
          rollback('安全校验已过期，请刷新页面后重试');
        } else {
          rollback((j && j.msg) || txt('STAR_ERROR_NETWORK', '点赞请求失败'));
        }
      })
      .catch(function () {
        rollback(txt('STAR_ERROR_NETWORK', '点赞请求失败'));
      })
      .then(function () {
        delete likePending[coid];
        star.classList.remove('is-pending');
      });
  }

  /* ================= 回复 ================= */

  function startReply(link) {
    var id = link.getAttribute('data-commentid');
    if (!id || !textarea || !parentField) return;
    var li = closest(link, 'li.comment-body');
    var fn = li ? li.querySelector('.comment-author .fn') : null;
    var author = fn ? fn.textContent.trim() : '';

    if (replyState) cancelReply(true);

    var prefix = author ? '@' + author + ' ' : '';
    if (prefix && textarea.value.indexOf(prefix) !== 0) textarea.value = prefix + textarea.value;
    parentField.value = id;
    replyState = { id: id, prefix: prefix, heading: null };

    var title = qs('#reply-title');
    if (title && title.firstChild && title.firstChild.nodeType === 3) {
      replyState.heading = title.firstChild.nodeValue;
      title.firstChild.nodeValue = '回复给 ' + author + ' ';
    }
    var cancel = qs('#cancel-comment-reply-link');
    if (cancel) cancel.style.display = '';
    var respond = qs('#respond');
    if (respond) respond.classList.add('is-replying');

    scrollTo(respond);
    textarea.focus();
    try {
      textarea.setSelectionRange(textarea.value.length, textarea.value.length);
    } catch (e) { /* 忽略 */ }
    announce('info', author ? '正在回复 ' + author + '，取消回复可回到普通评论' : '正在回复该评论');
  }

  function cancelReply(silent) {
    var cancel = qs('#cancel-comment-reply-link');
    var respond = qs('#respond');
    if (replyState) {
      if (textarea && replyState.prefix && textarea.value.indexOf(replyState.prefix) === 0) {
        textarea.value = textarea.value.slice(replyState.prefix.length);
      }
      var title = qs('#reply-title');
      if (title && replyState.heading !== null && title.firstChild && title.firstChild.nodeType === 3) {
        title.firstChild.nodeValue = replyState.heading;
      }
      replyState = null;
    }
    if (parentField) parentField.value = '0';
    if (cancel) cancel.style.display = 'none';
    if (respond) respond.classList.remove('is-replying');
    if (!silent) {
      clearStatus();
      if (textarea) textarea.focus();
    }
  }

  /* ================= 表情面板 ================= */

  function pickInlineEmoji() {
    var cands = [CFG.emoji, CFG.owo, HF.emoji, LC.OWO, LC.EMOJI_DATA];
    for (var i = 0; i < cands.length; i++) {
      if (cands[i] && typeof cands[i] === 'object') return cands[i];
      if (typeof cands[i] === 'string' && cands[i].charAt(0) === '{') {
        try { return JSON.parse(cands[i]); } catch (e) { /* 继续 */ }
      }
    }
    var tag = doc.getElementById('hf-emoji-data');
    if (tag) {
      try { return JSON.parse(tag.textContent); } catch (e) { /* 继续 */ }
    }
    return null;
  }

  /** 按原 OwO 契约归一化为 [{label,type,items:[{text,insert,img}]}] */
  function normalizeEmoji(raw) {
    var packs = [];
    Object.keys(raw || {}).forEach(function (label) {
      var p = raw[label];
      if (!p || !p.container || !p.container.length) return;
      var type = p.type === 'image' ? 'image' : 'emoticon';
      var name = p.name || '';
      var items = [];
      p.container.forEach(function (it) {
        var icon = String(it && it.icon != null ? it.icon : '');
        var text = String(it && it.text != null ? it.text : icon);
        if (!icon) return;
        if (type === 'image' && name) {
          items.push({
            text: text,
            insert: ' ::' + name + ':' + icon + ':: ',
            img: staticPath() + 'img/emotion/' + name + '/' + icon + '.png'
          });
        } else {
          items.push({ text: text, insert: icon, img: '' });
        }
      });
      if (items.length) packs.push({ label: label, type: type, items: items });
    });
    return packs.length ? packs : null;
  }

  function loadEmoji() {
    if (owo.data) return Promise.resolve(owo.data);
    if (owo.loading) return owo.loading;
    var inline = pickInlineEmoji();
    if (inline) {
      owo.data = normalizeEmoji(inline);
      return Promise.resolve(owo.data);
    }
    var urls = [];
    if (CFG.emojiUrl) urls.push(CFG.emojiUrl);
    if (HF.themeUrl) {
      urls.push(HF.themeUrl + 'usr/OwO.json');
      urls.push(HF.themeUrl + 'assets/OwO.json');
    }
    owo.loading = urls.reduce(function (chain, url) {
      return chain.then(function (found) {
        if (found) return found;
        return fetch(url, { credentials: 'same-origin' })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (j) { return j && typeof j === 'object' ? j : null; })
          .catch(function () { return null; });
      });
    }, Promise.resolve(null)).then(function (j) {
      owo.loading = null;
      owo.data = j ? normalizeEmoji(j) : null;
      return owo.data;
    });
    return owo.loading;
  }

  function buildOwo() {
    var mount = qs('.OwO');
    if (!mount || owo.root) return;
    owo.root = mount;
    mount.innerHTML = '';

    var logo = doc.createElement('button');
    logo.type = 'button';
    logo.className = 'OwO-logo hf-btn hf-btn--subtle';
    logo.setAttribute('aria-expanded', 'false');
    logo.setAttribute('aria-controls', 'hf-owo-body');
    logo.innerHTML = iconMarkup('comment') + '<span class="OwOlogotext"></span>';
    logo.querySelector('.OwOlogotext').textContent = txt('EMOJI', '表情');

    var body = doc.createElement('div');
    body.className = 'OwO-body hf-card';
    body.id = 'hf-owo-body';
    body.hidden = true;

    var head = doc.createElement('div');
    head.className = 'OwO-title';
    var headText = doc.createElement('span');
    headText.textContent = txt('EMOJI', '表情');
    var close = doc.createElement('button');
    close.type = 'button';
    close.className = 'OwO-close hf-btn hf-btn--icon';
    close.setAttribute('aria-label', '关闭表情面板');
    close.innerHTML = iconMarkup('close');
    head.appendChild(headText);
    head.appendChild(close);

    var items = doc.createElement('div');
    items.className = 'OwO-items-wrap';
    var bar = doc.createElement('div');
    bar.className = 'OwO-bar';

    body.appendChild(head);
    body.appendChild(items);
    body.appendChild(bar);
    mount.appendChild(logo);
    mount.appendChild(body);

    owo.logo = logo;
    owo.body = body;
    owo.items = items;
    owo.bar = bar;
    ensureIcons(['comment', 'close']);
  }

  function renderOwo(packs) {
    owo.items.innerHTML = '';
    owo.bar.innerHTML = '';
    if (!packs) {
      var empty = doc.createElement('p');
      empty.className = 'OwO-empty';
      empty.textContent = '表情数据未配置：需要 PHP 侧注入表情 JSON（原主题 usr/OwO.json 契约）并放置 assets/img/emotion/ 图片。';
      owo.items.appendChild(empty);
      owo.bar.hidden = true;
      return;
    }
    owo.bar.hidden = false;
    var tabs = doc.createElement('ul');
    tabs.className = 'OwO-packages';
    packs.forEach(function (pack, idx) {
      var ul = doc.createElement('ul');
      ul.className = 'OwO-items OwO-items-' + (pack.type === 'image' ? 'image' : 'emoji')
        + (idx === 0 ? ' OwO-items-show' : '');
      ul.setAttribute('data-index', String(idx));
      pack.items.forEach(function (it) {
        var li = doc.createElement('li');
        li.className = 'OwO-item';
        li.setAttribute('role', 'button');
        li.setAttribute('tabindex', '0');
        li.setAttribute('title', it.text);
        li.setAttribute('aria-label', it.text);
        li.setAttribute('data-insert', it.insert);
        if (it.img) {
          var im = doc.createElement('img');
          im.src = it.img;
          im.alt = it.text;
          im.loading = 'lazy';
          im.setAttribute('nogallery', '');
          li.appendChild(im);
        } else {
          li.textContent = it.insert;
        }
        ul.appendChild(li);
      });
      owo.items.appendChild(ul);

      var tab = doc.createElement('li');
      tab.className = 'OwO-package' + (idx === 0 ? ' OwO-package-active' : '');
      tab.setAttribute('role', 'button');
      tab.setAttribute('tabindex', '0');
      tab.setAttribute('data-index', String(idx));
      tab.textContent = pack.label;
      tabs.appendChild(tab);
    });
    owo.bar.appendChild(tabs);
    owo.active = 0;
  }

  function selectPackage(tab) {
    var idx = tab.getAttribute('data-index');
    qsa('.OwO-package', owo.bar).forEach(function (t) {
      t.classList.toggle('OwO-package-active', t === tab);
    });
    qsa('.OwO-items', owo.items).forEach(function (ul) {
      ul.classList.toggle('OwO-items-show', ul.getAttribute('data-index') === idx);
    });
    owo.active = Number(idx) || 0;
  }

  function openOwo() {
    if (!owo.body) return;
    owo.open = true;
    owo.body.hidden = false;
    owo.logo.setAttribute('aria-expanded', 'true');
    if (owo.data || owo.rendered) {
      if (!owo.rendered) { renderOwo(owo.data); owo.rendered = true; }
      return;
    }
    var wait = doc.createElement('p');
    wait.className = 'OwO-empty';
    wait.textContent = '表情加载中……';
    owo.items.innerHTML = '';
    owo.items.appendChild(wait);
    loadEmoji().then(function (packs) {
      renderOwo(packs);
      owo.rendered = true;
    });
  }

  function closeOwo(focusBack) {
    if (!owo.body || !owo.open) return;
    owo.open = false;
    owo.body.hidden = true;
    owo.logo.setAttribute('aria-expanded', 'false');
    if (focusBack) owo.logo.focus();
  }

  function toggleOwo() {
    if (owo.open) closeOwo(true);
    else openOwo();
  }

  function insertAtCursor(str) {
    if (!textarea) return;
    var start = textarea.selectionStart;
    var end = textarea.selectionEnd;
    if (typeof start !== 'number' || typeof end !== 'number') {
      textarea.value += str;
    } else {
      textarea.value = textarea.value.slice(0, start) + str + textarea.value.slice(end);
      var pos = start + str.length;
      textarea.focus();
      textarea.setSelectionRange(pos, pos);
    }
    setFieldError(textarea, '');
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
  }

  /* ================= 空状态 / 表单小交互 ================= */

  function ensureEmptyState() {
    var live = qs('#post-comment-list');
    if (!live || qs('ol.comment-list') || qs('.hf-comment-empty')) return;
    var box = doc.createElement('div');
    box.className = 'hf-comment-empty';
    box.innerHTML = iconMarkup('comment') + '<span></span>';
    box.querySelector('span').textContent = '还没有评论，来说点什么吧';
    live.appendChild(box);
    ensureIcons(['comment']);
  }

  function toggleAuthorInfo() {
    var box = qs('#author_info');
    if (!box) return;
    box.classList.toggle('hide');
    if (!box.classList.contains('hide')) {
      var author = qs('#author');
      if (author) author.focus();
    }
  }

  /* ================= 事件绑定（全部委托） ================= */

  function bind() {
    // 捕获阶段先手：接管回复/取消，避免 WP comment-reply.js 搬动 #respond
    doc.addEventListener('click', function (ev) {
      var t = ev.target;
      if (!t || !t.closest) return;
      var reply = closest(t, '.comment-reply-link');
      if (reply && root.contains(reply)) {
        ev.preventDefault();
        ev.stopPropagation();
        startReply(reply);
        return;
      }
      var cancel = closest(t, '#cancel-comment-reply-link');
      if (cancel && root.contains(cancel)) {
        ev.preventDefault();
        ev.stopPropagation();
        cancelReply(false);
        return;
      }
      if (owo.open && owo.root && !owo.root.contains(t)) closeOwo(false);
    }, { capture: true, signal: signal });

    // Ctrl/Cmd+Enter 提交：捕获阶段拦截，屏蔽 textarea 内联 onkeydown 与核心表单监听
    doc.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && owo.open) {
        ev.preventDefault();
        ev.stopPropagation();
        closeOwo(true);
        return;
      }
      var enter = ev.key === 'Enter' || ev.keyCode === 13;
      if (!enter || !(ev.ctrlKey || ev.metaKey)) return;
      if (!ev.target || ev.target.id !== 'comment') return;
      ev.preventDefault();
      ev.stopPropagation();
      submitForm();
    }, { capture: true, signal: signal });

    root.addEventListener('click', function (ev) {
      var t = ev.target;
      if (!t || !t.closest) return;
      var hit;
      if ((hit = closest(t, '.post-comment-star'))) { ev.preventDefault(); onLike(hit); return; }
      if ((hit = closest(t, '.OwO-logo'))) { ev.preventDefault(); toggleOwo(); return; }
      if ((hit = closest(t, '.OwO-close'))) { ev.preventDefault(); closeOwo(true); return; }
      if ((hit = closest(t, '.OwO-item'))) { ev.preventDefault(); insertAtCursor(hit.getAttribute('data-insert') || ''); return; }
      if ((hit = closest(t, '.OwO-package'))) { ev.preventDefault(); selectPackage(hit); return; }
      if ((hit = closest(t, '.show_hide_div'))) { ev.preventDefault(); toggleAuthorInfo(); return; }
      if ((hit = closest(t, '.random_user_name'))) {
        ev.preventDefault();
        var author = qs('#author');
        if (author) { author.focus(); author.select(); }
        return;
      }
    });

    // 表情项 / 分组的键盘激活
    root.addEventListener('keydown', function (ev) {
      if (ev.key !== 'Enter' && ev.key !== ' ' && ev.key !== 'Spacebar') return;
      var hit = closest(ev.target, '.OwO-item, .OwO-package');
      if (!hit) return;
      ev.preventDefault();
      hit.click();
    });

    root.addEventListener('change', function (ev) {
      if (ev.target === secretBox) {
        secretBox.setAttribute('aria-checked', secretBox.checked ? 'true' : 'false');
      }
    });

    // 输入即清除该字段的错误态
    root.addEventListener('input', function (ev) {
      var t = ev.target;
      if (t && t.classList && t.classList.contains('form-control')) setFieldError(t, '');
    });

    if (form) form.addEventListener('submit', onSubmit);
  }

  /* ================= 启动 ================= */

  function boot() {
    root = doc.getElementById('comments');
    if (!root) return;
    form = qs('#comment_form');
    textarea = qs('#comment');
    parentField = qs('#comment_parent');
    postIdField = qs('#comment_post_ID');
    submitBtn = qs('#submit');
    secretBox = qs('#secret_comment_checkbox');

    if (secretBox) {
      secretBox.setAttribute('role', 'switch');
      secretBox.setAttribute('aria-checked', secretBox.checked ? 'true' : 'false');
      var wrap = qs('#secret_comment');
      var tip = wrap ? wrap.getAttribute('data-original-title') : '';
      if (tip) secretBox.setAttribute('aria-label', '私密评论：' + tip);
    }

    qsa('a.post-comment-star').forEach(function (star) {
      star.setAttribute('role', 'button');
      star.setAttribute('tabindex', '0');
      star.setAttribute('aria-pressed',
        star.classList.contains('is-liked') || star.querySelector('.hf-icon.starred') ? 'true' : 'false');
      if (!star.getAttribute('href')) star.setAttribute('href', '#');
      var label = star.querySelector('.star_count');
      star.setAttribute('aria-label', '点赞' + (label && label.textContent ? '（' + label.textContent + '）' : ''));
    });

    var random = qs('.random_user_name');
    if (random) {
      random.setAttribute('role', 'button');
      random.setAttribute('tabindex', '0');
      random.setAttribute('aria-label', '填写昵称');
    }

    ensureEmptyState();
    if (form) buildOwo();
    ensureIcons(['heart', 'check', 'alert', 'info', 'comment', 'close']);
    bind();
  }

  if (doc.readyState === 'loading') {
    doc.addEventListener('DOMContentLoaded', boot, { once: true });
  } else {
    boot();
  }
})();
