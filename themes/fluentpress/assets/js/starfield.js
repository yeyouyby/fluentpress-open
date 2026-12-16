/**
 * 动态星空 —— 单 canvas 画星点与随机流星，叠在亚克力层之下。
 * 性能约束：DPR 上限 1.5、30fps 节流、alpha 分桶合并绘制、页面隐藏即停、
 * 减动效只画静态一帧且不生成流星。颜色全部读 tokens.css 的 --hf-* 变量。
 */
(function () {
  'use strict';

  var root = document.documentElement;
  if (!root.classList.contains('hf-starfield')) return;

  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
  var systemLight = window.matchMedia('(prefers-color-scheme: light)');
  var DPR_CAP = 1.5;
  var FRAME_MS = 1000 / 30;
  var BUCKETS = 10;
  var TAU = Math.PI * 2;

  var space = document.createElement('div');
  space.id = 'hf-space';
  space.setAttribute('aria-hidden', 'true');
  var canvas = document.createElement('canvas');
  canvas.id = 'hf-starfield';
  space.appendChild(canvas);
  document.body.insertBefore(space, document.body.firstChild);

  var ctx = canvas.getContext('2d');
  if (!ctx) return;

  var W = 0;
  var H = 0;
  var stars = [];
  var meteors = [];
  var groups = [];
  for (var b = 0; b < BUCKETS; b++) groups.push([]);

  var starRGB = '255,255,255';
  var meteorRGB = '255,255,255';
  var raf = 0;
  var last = 0;
  // 未启动前不排流星：resize 的首帧是静态帧，不该凭空冒出一条流星
  var nextMeteor = Infinity;
  var running = false;

  function animationAllowed() {
    return !reduce.matches && (!root.dataset.hfMotion || root.dataset.hfMotion === 'full');
  }

  function rand(a, b) {
    return a + Math.random() * (b - a);
  }

  function readColors() {
    var cs = getComputedStyle(root);
    starRGB = (cs.getPropertyValue('--hf-star-rgb') || '255,255,255').trim();
    meteorRGB = (cs.getPropertyValue('--hf-meteor-rgb') || starRGB).trim();
  }

  function seed() {
    var count = Math.round(Math.min(320, Math.max(90, (W * H) / 6000)));
    stars = [];
    for (var i = 0; i < count; i++) {
      var bright = Math.random() < 0.12;
      stars.push({
        x: Math.random() * W,
        y: Math.random() * H,
        r: bright ? rand(1.1, 1.7) : rand(0.4, 1),
        a: bright ? rand(0.5, 0.9) : rand(0.18, 0.55),
        amp: rand(0.12, 0.4),
        sp: rand(0.0004, 0.0016),
        ph: Math.random() * TAU,
        vx: rand(-0.0022, -0.0006),
        vy: rand(0.0006, 0.0024)
      });
    }
  }

  function drift(dt) {
    for (var i = 0; i < stars.length; i++) {
      var s = stars[i];
      s.x += s.vx * dt;
      s.y += s.vy * dt;
      if (s.x < -2) s.x += W + 4;
      if (s.y > H + 2) s.y -= H + 4;
    }
  }

  function drawStars(t) {
    var i;
    var g;
    for (i = 0; i < BUCKETS; i++) groups[i].length = 0;

    for (i = 0; i < stars.length; i++) {
      var s = stars[i];
      var a = s.a + Math.sin(t * s.sp + s.ph) * s.amp;
      if (a < 0.04) continue;
      if (a > 1) a = 1;
      groups[Math.min(BUCKETS - 1, (a * BUCKETS) | 0)].push(s);
    }

    for (i = 0; i < BUCKETS; i++) {
      g = groups[i];
      if (!g.length) continue;
      ctx.fillStyle = 'rgba(' + starRGB + ',' + ((i + 0.5) / BUCKETS).toFixed(2) + ')';
      ctx.beginPath();
      for (var j = 0; j < g.length; j++) {
        var p = g[j];
        ctx.moveTo(p.x + p.r, p.y);
        ctx.arc(p.x, p.y, p.r, 0, TAU);
      }
      ctx.fill();
    }
  }

  function spawnMeteor(t) {
    var toRight = Math.random() < 0.5;
    var ang = rand(0.38, 0.62);
    var speed = rand(0.55, 0.95);
    meteors.push({
      x: toRight ? rand(-0.1, 0.55) * W : rand(0.45, 1.1) * W,
      y: rand(-0.05, 0.35) * H,
      dx: (toRight ? 1 : -1) * Math.cos(ang) * speed,
      dy: Math.sin(ang) * speed,
      born: t,
      life: rand(700, 1300),
      len: rand(90, 190),
      w: rand(1.1, 2)
    });
  }

  function drawMeteors(t) {
    for (var i = meteors.length - 1; i >= 0; i--) {
      var m = meteors[i];
      var age = t - m.born;
      if (age >= m.life) {
        meteors.splice(i, 1);
        continue;
      }
      var p = age / m.life;
      var fade = p < 0.18 ? p / 0.18 : p > 0.72 ? (1 - p) / 0.28 : 1;
      var hx = m.x + m.dx * age;
      var hy = m.y + m.dy * age;
      var sp = Math.sqrt(m.dx * m.dx + m.dy * m.dy);
      var tx = hx - (m.dx / sp) * m.len;
      var ty = hy - (m.dy / sp) * m.len;

      var grad = ctx.createLinearGradient(tx, ty, hx, hy);
      grad.addColorStop(0, 'rgba(' + meteorRGB + ',0)');
      grad.addColorStop(0.75, 'rgba(' + meteorRGB + ',' + (0.28 * fade).toFixed(3) + ')');
      grad.addColorStop(1, 'rgba(' + meteorRGB + ',' + (0.9 * fade).toFixed(3) + ')');
      ctx.strokeStyle = grad;
      ctx.lineWidth = m.w;
      ctx.lineCap = 'round';
      ctx.beginPath();
      ctx.moveTo(tx, ty);
      ctx.lineTo(hx, hy);
      ctx.stroke();

      ctx.fillStyle = 'rgba(' + meteorRGB + ',' + (0.95 * fade).toFixed(3) + ')';
      ctx.beginPath();
      ctx.arc(hx, hy, m.w * 0.9, 0, TAU);
      ctx.fill();
    }
  }

  function draw(t) {
    ctx.clearRect(0, 0, W, H);
    drawStars(t);
    if (!animationAllowed()) return;
    if (t >= nextMeteor) {
      spawnMeteor(t);
      if (Math.random() < 0.22) spawnMeteor(t);
      nextMeteor = t + rand(4000, 11000);
    }
    drawMeteors(t);
  }

  function frame(t) {
    raf = requestAnimationFrame(frame);
    if (t - last < FRAME_MS) return;
    var dt = last ? Math.min(80, t - last) : FRAME_MS;
    last = t;
    drift(dt);
    draw(t);
  }

  function start() {
    if (running || !animationAllowed() || document.hidden) return;
    running = true;
    last = 0;
    nextMeteor = performance.now() + rand(1200, 4000);
    raf = requestAnimationFrame(frame);
  }

  function stop() {
    if (!running) return;
    running = false;
    cancelAnimationFrame(raf);
  }

  function resize() {
    var dpr = Math.min(window.devicePixelRatio || 1, DPR_CAP);
    // 用固定层自己的盒子量取尺寸：window.innerWidth 含滚动条宽度，
    // 而 inset:0 的固定层不含，直接用 innerWidth 会把画布横向压扁十几个像素。
    W = space.clientWidth || window.innerWidth;
    H = space.clientHeight || window.innerHeight;
    canvas.width = Math.round(W * dpr);
    canvas.height = Math.round(H * dpr);
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    seed();
    meteors.length = 0;
    draw(performance.now());
  }

  var resizeTimer = 0;
  window.addEventListener('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(resize, 150);
  }, { passive: true });

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) stop();
    else start();
  });

  function onMotionChange() {
    if (!animationAllowed()) {
      stop();
      meteors.length = 0;
      draw(performance.now());
    } else {
      start();
    }
  }

  function onColorChange() {
    readColors();
    draw(performance.now());
  }

  if (reduce.addEventListener) {
    reduce.addEventListener('change', onMotionChange);
    systemLight.addEventListener('change', onColorChange);
  }

  document.addEventListener('hf:themechange', function (event) {
    readColors();
    if (!event.detail || event.detail.motion !== 'full') onMotionChange();
    else {
      draw(performance.now());
      start();
    }
  });

  readColors();
  resize();
  start();
})();