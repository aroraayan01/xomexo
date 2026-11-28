/* Xomexo — spin wheel, post-order scratch card, deal of the day, confetti.

   Honesty rules this file follows, and that should survive any edit:
   - The wheel lands on the segment it reports. The result is drawn by weight,
     then the rotation is calculated to stop on it.
   - Every prize is a real perk the business must honour. Prizes are kept in
     the customer's list with a code, and the code travels in their email.
   - The deal countdown runs to real local midnight, when the deal changes.
   - No prices or money amounts anywhere.

   The scratch card is a thank-you for ordering: it appears after the customer
   sends their list (or copies it for WhatsApp), and its prize is for their next
   order. One spin and one scratch card a day, held in the browser only; codes
   are checked by a person, one reward per order. */
(function () {
  'use strict';

  var REWARDS_KEY = 'xomexo.rewards.v1';
  var SPIN_KEY = 'xomexo.spin.v1';
  var SCRATCH_KEY = 'xomexo.scratch.v2';
  var SPIN_DAYS = 7, SCRATCH_DAYS = 30;
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var PRODUCTS = window.XOMEXO_PRODUCTS || [];

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function pad(n) { return String(n).padStart(2, '0'); }
  function today() { var d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function load(k, f) { try { var v = JSON.parse(localStorage.getItem(k)); return v == null ? f : v; } catch (e) { return f; } }
  function save(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } }
  function pick(list) {
    var total = list.reduce(function (n, x) { return n + x.w; }, 0), r = Math.random() * total;
    for (var i = 0; i < list.length; i++) { r -= list[i].w; if (r < 0) return i; }
    return list.length - 1;
  }
  function makeCode() {
    var a = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789', s = 'XO-';
    for (var i = 0; i < 4; i++) s += a[Math.floor(Math.random() * a.length)];
    return s;
  }
  function untilMidnight() {
    var now = new Date(), end = new Date(now); end.setHours(24, 0, 0, 0);
    var s = Math.max(0, Math.floor((end - now) / 1000));
    return { h: pad(Math.floor(s / 3600)), m: pad(Math.floor(s % 3600 / 60)), s: pad(s % 60), total: s };
  }
  function repaint() { if (window.XOMEXO) window.XOMEXO.repaint(); paintFab(); }
  function toast(m) { if (window.XOMEXO) window.XOMEXO.toast(m); }

  /* -------------------------------------------------------------- rewards */

  function rewards() {
    var now = Date.now();
    return load(REWARDS_KEY, []).filter(function (r) {
      return new Date(r.date + 'T00:00:00').getTime() + (r.days || SPIN_DAYS) * 864e5 > now;
    });
  }
  function addReward(label, source, days, note) {
    var rec = { label: label, code: makeCode(), source: source, date: today(), days: days, note: note || '' };
    var list = rewards(); list.push(rec); save(REWARDS_KEY, list);
    repaint();
    return rec;
  }
  function removeReward(code) {
    save(REWARDS_KEY, rewards().filter(function (r) { return r.code !== code; }));
    repaint();
  }
  window.XOMEXO_REWARDS = rewards;           // main.js shows these and puts them in the email
  window.XOMEXO_REMOVE_REWARD = removeReward;

  /* ------------------------------------------------------------ confetti */

  function confetti() {
    if (reduce) return;
    var c = document.createElement('canvas'), ctx = c.getContext('2d'), dpr = window.devicePixelRatio || 1;
    c.className = 'confetti'; document.body.appendChild(c);
    c.width = innerWidth * dpr; c.height = innerHeight * dpr; ctx.scale(dpr, dpr);
    var colors = ['#2340ff', '#ffd84d', '#ff2e88', '#12a150'];
    var bits = Array.from({ length: 140 }, function () {
      return { x: innerWidth / 2, y: innerHeight * 0.42, vx: (Math.random() - 0.5) * 15, vy: -Math.random() * 14 - 4,
        s: 6 + Math.random() * 6, r: Math.random() * 6, vr: (Math.random() - 0.5) * 0.4, c: colors[Math.floor(Math.random() * colors.length)] };
    });
    var t0 = performance.now();
    (function frame(t) {
      var age = t - t0; ctx.clearRect(0, 0, innerWidth, innerHeight);
      bits.forEach(function (b) {
        b.vy += 0.42; b.vx *= 0.99; b.x += b.vx; b.y += b.vy; b.r += b.vr;
        ctx.save(); ctx.translate(b.x, b.y); ctx.rotate(b.r); ctx.globalAlpha = Math.max(0, 1 - age / 2400);
        ctx.fillStyle = b.c; ctx.fillRect(-b.s / 2, -b.s / 4, b.s, b.s / 2); ctx.restore();
      });
      if (age < 2400) requestAnimationFrame(frame); else c.remove();
    })(t0);
  }

  /* --------------------------------------------------------------- modals */

  // One shared dialog shell for the wheel and the post-order scratch card.
  function dialog(id, inner) {
    var m = document.createElement('div');
    m.className = 'spin-modal';
    m.setAttribute('role', 'dialog');
    m.setAttribute('aria-modal', 'true');
    m.setAttribute('aria-labelledby', id);
    m.hidden = true;
    m.innerHTML = '<div class="spin-backdrop" data-modal-close></div><div class="spin-panel">' +
      '<button class="spin-x" type="button" data-modal-close aria-label="Close">&times;</button>' + inner + '</div>';
    document.body.appendChild(m);
    var last = null, busy = function () { return m.getAttribute('data-busy') === '1'; };
    function close() {
      if (busy()) return;
      m.classList.remove('is-open'); document.body.style.overflow = '';
      setTimeout(function () { m.hidden = true; }, 220);
      if (last && last.focus) last.focus();
    }
    m.addEventListener('click', function (e) { if (e.target.closest('[data-modal-close]')) close(); });
    m.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') close();
      if (e.key === 'Tab') {
        var f = $$('button, a[href]', m).filter(function (el) { return el.offsetParent !== null; });
        if (!f.length) return;
        if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
      }
    });
    return {
      el: m,
      open: function () {
        last = document.activeElement; m.hidden = false; document.body.style.overflow = 'hidden';
        requestAnimationFrame(function () { m.classList.add('is-open'); });
      },
      close: close
    };
  }

  /* ----------------------------------------------------------------- wheel */

  // Two short lines per segment: a 45-degree slice is ~80px wide where they sit.
  var WHEEL = [
    { l1: 'Free', l2: 'delivery',     text: 'Free delivery',               w: 22, win: true,  fill: '#2340ff', ink: '#ffffff' },
    { l1: 'Free gift', l2: 'wrap',    text: 'Free gift wrap',              w: 20, win: true,  fill: '#ffd84d', ink: '#1b1d29' },
    { l1: 'Mystery', l2: 'gift',      text: 'A free mystery gift',         w: 9,  win: true,  fill: '#ff2e88', ink: '#ffffff' },
    { l1: 'Priority', l2: 'dispatch', text: 'Priority dispatch',           w: 15, win: true,  fill: '#ffffff', ink: '#1b1d29' },
    { l1: 'Buy 2', l2: 'get 1 free',  text: 'Buy 2, get 1 free',           w: 7,  win: true,  fill: '#2340ff', ink: '#ffffff' },
    { l1: 'Thank-you', l2: 'card',    text: 'A handwritten thank-you card', w: 9, win: true,  fill: '#ffd84d', ink: '#1b1d29' },
    { l1: 'Try', l2: 'tomorrow',      text: 'So close',                    w: 12, win: false, fill: '#ff2e88', ink: '#ffffff' },
    { l1: 'Surprise', l2: 'add-on',   text: 'A free surprise add-on',      w: 6,  win: true,  fill: '#ffffff', ink: '#1b1d29' }
  ];
  var SEG = 360 / WHEEL.length;

  function pt(cx, cy, r, deg) { var a = deg * Math.PI / 180; return [cx + r * Math.sin(a), cy - r * Math.cos(a)]; }
  function wheelSVG(withText) {
    var cx = 160, cy = 160, r = 150, out = '<svg viewBox="0 0 320 320" aria-hidden="true">';
    WHEEL.forEach(function (s, i) {
      var a0 = i * SEG, p0 = pt(cx, cy, r, a0), p1 = pt(cx, cy, r, a0 + SEG);
      out += '<path d="M' + cx + ',' + cy + ' L' + p0[0].toFixed(2) + ',' + p0[1].toFixed(2) + ' A' + r + ',' + r + ' 0 0,1 ' + p1[0].toFixed(2) + ',' + p1[1].toFixed(2) + ' Z" fill="' + s.fill + '" stroke="#1b1d29" stroke-width="2"/>';
      if (withText) {
        out += '<g transform="rotate(' + (a0 + SEG / 2) + ' ' + cx + ' ' + cy + ')" fill="' + s.ink + '" text-anchor="middle" font-family="Poppins, sans-serif" font-weight="700">' +
          '<text x="' + cx + '" y="' + (cy - 104) + '" font-size="12">' + s.l1 + '</text>' +
          '<text x="' + cx + '" y="' + (cy - 89) + '" font-size="12">' + s.l2 + '</text></g>';
      }
    });
    out += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="#1b1d29" stroke-width="5"/>';
    for (var k = 0; k < WHEEL.length; k++) { var d = pt(cx, cy, r, k * SEG); out += '<circle cx="' + d[0].toFixed(2) + '" cy="' + d[1].toFixed(2) + '" r="4.5" fill="#ffd84d" stroke="#1b1d29" stroke-width="1.5"/>'; }
    out += '<circle cx="' + cx + '" cy="' + cy + '" r="28" fill="#1b1d29"/><circle cx="' + cx + '" cy="' + cy + '" r="19" fill="#ffd84d"/>' +
      '<text x="' + cx + '" y="' + (cy + 6) + '" text-anchor="middle" font-family="Poppins, sans-serif" font-size="16" font-weight="800" fill="#1b1d29">x</text></svg>';
    return out;
  }

  var spinDlg, wheelEl, spinBtn, spinResult, rotation = 0, spinning = false;

  function buildSpin() {
    spinDlg = dialog('spin-title',
      '<span class="sticker">Daily free spin</span>' +
      '<h2 id="spin-title">Spin &amp; Win</h2>' +
      '<p class="spin-sub">Free delivery, gift wrap, a mystery gift and more. One spin a day.</p>' +
      '<div class="wheel-wrap"><div class="wheel-pointer" aria-hidden="true"></div><div class="wheel" data-wheel>' + wheelSVG(true) + '</div></div>' +
      '<button class="btn btn--pink btn--block spin-go" type="button" data-spin-go>Spin the wheel</button>' +
      '<div class="spin-result" data-spin-result aria-live="polite"></div>' +
      '<p class="spin-terms">Prizes are saved in My List with a code and applied when we confirm your order. Valid ' + SPIN_DAYS + ' days, one reward per order.</p>');
    wheelEl = $('[data-wheel]', spinDlg.el);
    spinBtn = $('[data-spin-go]', spinDlg.el);
    spinResult = $('[data-spin-result]', spinDlg.el);
    spinBtn.addEventListener('click', spin);
  }

  function openSpin() {
    if (!spinDlg) buildSpin();
    spinDlg.open();
    var state = load(SPIN_KEY, null);
    if (state && state.date === today()) showSpun(state);
    else { spinResult.innerHTML = ''; spinBtn.hidden = false; spinBtn.disabled = false; spinBtn.textContent = 'Spin the wheel'; }
    (spinBtn.hidden ? $('.spin-x', spinDlg.el) : spinBtn).focus();
  }

  function spin() {
    if (spinning) return;
    var state = load(SPIN_KEY, null);
    if (state && state.date === today()) { showSpun(state); return; }
    spinning = true; spinDlg.el.setAttribute('data-busy', '1');
    spinBtn.disabled = true; spinBtn.textContent = 'Spinning…'; spinResult.innerHTML = '';

    var idx = pick(WHEEL);
    var landAt = idx * SEG + SEG / 2 + (Math.random() - 0.5) * (SEG - 14); // inside the segment, never on a line
    rotation = rotation - (rotation % 360) + 360 * (reduce ? 1 : 6) + (360 - landAt);
    wheelEl.style.transition = reduce ? 'transform .6s ease-out' : 'transform 5.4s cubic-bezier(.12,.67,.1,1)';
    wheelEl.style.transform = 'rotate(' + rotation + 'deg)';

    var done = false;
    function finish() {
      if (done) return; done = true; spinning = false; spinDlg.el.removeAttribute('data-busy');
      var prize = WHEEL[idx], rec = prize.win ? addReward(prize.text, 'Spin & Win', SPIN_DAYS) : null;
      var saved = { date: today(), idx: idx, code: rec ? rec.code : null };
      save(SPIN_KEY, saved);
      paintFab(); // after the save, so it reads the spin as used
      showSpun(saved, true);
      if (rec) confetti();
    }
    wheelEl.addEventListener('transitionend', finish, { once: true });
    setTimeout(finish, reduce ? 900 : 5800);
  }

  function showSpun(state, fresh) {
    var prize = WHEEL[state.idx];
    spinBtn.hidden = true;
    if (!fresh) { rotation = 360 - (state.idx * SEG + SEG / 2); wheelEl.style.transition = 'none'; wheelEl.style.transform = 'rotate(' + rotation + 'deg)'; }
    var t = untilMidnight();
    spinResult.innerHTML = prize.win
      ? '<div class="prize"><div><strong>' + (fresh ? 'You won: ' : 'Today you won: ') + prize.text + '</strong>' +
        '<span>Code <b class="code">' + state.code + '</b> is saved in My List.</span></div></div>' +
        '<div class="prize-actions"><a class="btn btn--blue btn--sm" href="products.html">Shop now</a><button class="btn btn--line btn--sm" type="button" data-open-list data-modal-close>View My List</button></div>' +
        '<p class="spin-next">Next spin in ' + t.h + 'h ' + t.m + 'm</p>'
      : '<div class="prize prize--miss"><div><strong>So close</strong><span>No prize this time. Come back tomorrow for another spin.</span></div></div>' +
        '<p class="spin-next">Next spin in ' + t.h + 'h ' + t.m + 'm</p>';
  }

  /* ------------------------------------------------- floating spin button */

  var fab;
  function buildFab() {
    fab = document.createElement('button');
    fab.type = 'button'; fab.className = 'fab'; fab.setAttribute('data-open-spin', '');
    fab.innerHTML = '<span class="fab-wheel">' + wheelSVG(false) + '</span><span class="fab-text" data-fab-text>Spin &amp; Win</span>';
    document.body.appendChild(fab);
    paintFab();
  }
  function paintFab() {
    if (!fab) return;
    var spun = (load(SPIN_KEY, null) || {}).date === today(), n = rewards().length;
    fab.classList.toggle('is-spun', spun);
    $('[data-fab-text]', fab).textContent = spun ? (n ? n + (n === 1 ? ' reward' : ' rewards') : 'Spin tomorrow') : 'Spin & Win';
    fab.setAttribute('aria-label', spun ? 'Your daily spin and rewards' : 'Spin the wheel to win a free gift');
  }

  /* ---------------------------------------------- post-order scratch card */

  var SCRATCH = [
    { text: 'A mystery gift in your next parcel', w: 20 },
    { text: 'Free delivery on your next order',   w: 30 },
    { text: 'Free gift wrapping on your next order', w: 25 },
    { text: 'Buy 2, get 1 free on your next order',  w: 10 },
    { text: 'A sweet surprise in your next parcel',  w: 15 }
  ];
  var orderDlg;

  // main.js calls this after the customer sends or copies their list.
  window.XOMEXO_AFTER_ORDER = function () {
    var state = load(SCRATCH_KEY, null);
    var fresh = !state || state.date !== today();
    if (fresh) { state = { date: today(), idx: pick(SCRATCH), revealed: false, code: null }; save(SCRATCH_KEY, state); }
    var prize = SCRATCH[state.idx];

    if (orderDlg) orderDlg.el.remove();
    orderDlg = dialog('order-title',
      '<h2 id="order-title">Thank you, your list is on its way</h2>' +
      '<p class="spin-sub">We reply within one working day with a quote and delivery date.</p>' +
      (fresh || !state.revealed
        ? '<p class="scratch-head">Here is a scratch card for your next order</p>' +
          '<div class="scratch" data-scratch><div class="scratch-prize" data-scratch-prize></div>' +
          '<canvas class="scratch-foil" data-scratch-foil role="img" aria-label="Scratch card. Drag across it to reveal your prize, or use the button below."></canvas></div>' +
          '<button class="link-btn" type="button" data-scratch-reveal>Reveal without scratching</button>'
        : '<div class="prize"><div><strong>Your scratch card today: ' + prize.text + '</strong><span>Code <b class="code">' + state.code + '</b> is saved in My List. One scratch card a day.</span></div></div>') +
      '<div class="prize-actions"><button class="btn btn--blue btn--sm" type="button" data-modal-close>Continue shopping</button>' +
      '<button class="btn btn--line btn--sm" type="button" data-clear-list data-modal-close>Clear my list</button></div>' +
      '<p class="spin-terms">Did your email app not open? Close this and use &ldquo;Copy list for WhatsApp&rdquo; in My List instead. Scratch card prizes are for your next order, valid ' + SCRATCH_DAYS + ' days, one reward per order.</p>');
    orderDlg.open();
    var box = $('[data-scratch]', orderDlg.el);
    if (box) setTimeout(function () { initScratch(box, state, prize); }, 60); // after layout, so the canvas has a size
    $('.spin-x', orderDlg.el).focus();
  };

  function initScratch(box, state, prize) {
    var canvas = $('[data-scratch-foil]', box), prizeEl = $('[data-scratch-prize]', box);
    var revealBtn = $('[data-scratch-reveal]', box.parentNode);

    function paintPrize() {
      prizeEl.innerHTML = '<strong>' + prize.text + '</strong>' +
        (state.revealed ? '<span>Code <b class="code">' + state.code + '</b> is saved in My List</span>' : '<span>Keep scratching…</span>');
    }
    function reveal(celebrate) {
      if (state.revealed) return;
      var rec = addReward(prize.text, 'Scratch card', SCRATCH_DAYS, 'next order');
      state.revealed = true; state.code = rec.code; save(SCRATCH_KEY, state);
      canvas.classList.add('is-gone'); box.classList.add('is-revealed');
      if (revealBtn) revealBtn.hidden = true;
      paintPrize();
      if (celebrate) confetti();
    }
    paintPrize();

    var ctx = canvas.getContext('2d'), dpr = window.devicePixelRatio || 1, w, h;
    var rect = box.getBoundingClientRect(); w = rect.width; h = rect.height;
    canvas.width = w * dpr; canvas.height = h * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var g = ctx.createLinearGradient(0, 0, w, h);
    g.addColorStop(0, '#b9bccb'); g.addColorStop(.35, '#eceef5'); g.addColorStop(.55, '#a9adbe'); g.addColorStop(1, '#dfe1ea');
    ctx.fillStyle = g; ctx.fillRect(0, 0, w, h);
    ctx.fillStyle = 'rgba(27,29,41,.07)';
    for (var y = 0; y < h; y += 20) for (var x = (y / 20 % 2) * 20; x < w; x += 40) ctx.fillRect(x, y, 20, 20);
    ctx.fillStyle = '#1b1d29'; ctx.font = '700 ' + Math.max(15, Math.min(22, w / 14)) + 'px Poppins, sans-serif';
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('SCRATCH HERE', w / 2, h / 2);

    var down = false, last = null, moves = 0;
    function cleared() { // sample every 8th pixel of the alpha channel
      var data = ctx.getImageData(0, 0, canvas.width, canvas.height).data, gone = 0, n = 0;
      for (var i = 3; i < data.length; i += 32) { n++; if (data[i] === 0) gone++; }
      return gone / n;
    }
    function scratchAt(x, y) {
      ctx.globalCompositeOperation = 'destination-out';
      ctx.lineWidth = 42; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
      ctx.beginPath(); ctx.moveTo(last ? last.x : x, last ? last.y : y); ctx.lineTo(x, y); ctx.stroke();
      last = { x: x, y: y };
      if (++moves % 6 === 0 && cleared() > 0.5) reveal(true);
    }
    function pos(e) { var r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    canvas.addEventListener('pointerdown', function (e) { down = true; last = null; canvas.setPointerCapture(e.pointerId); var p = pos(e); scratchAt(p.x, p.y); });
    canvas.addEventListener('pointermove', function (e) { if (down) { var p = pos(e); scratchAt(p.x, p.y); } });
    canvas.addEventListener('pointerup', function () { down = false; last = null; if (cleared() > 0.5) reveal(true); });
    canvas.addEventListener('pointercancel', function () { down = false; last = null; });
    if (revealBtn) revealBtn.addEventListener('click', function () { reveal(true); });
  }

  /* ------------------------------------------------------ deal of the day */

  function initDeal() {
    var el = $('[data-deal]'); if (!el || !PRODUCTS.length) return;
    // same pick for everyone on a given day; it changes at local midnight
    var day = Math.floor((Date.now() - new Date().getTimezoneOffset() * 6e4) / 864e5);
    var p = PRODUCTS[(day * 7) % PRODUCTS.length];
    var perk = 'Free gift wrap on this, today only';
    window.XOMEXO_DEAL = { id: p.id, perk: perk, date: today() };

    var clockHost = $('[data-deal-clock]');
    var clock = '<span class="deal-label">Ends in</span>' +
      '<span class="tick"><b data-h>00</b><i>hrs</i></span><span class="tick"><b data-m>00</b><i>min</i></span><span class="tick"><b data-s>00</b><i>sec</i></span>';
    el.innerHTML =
      '<a class="deal-media" href="product.html?id=' + p.id + '"><img src="' + p.img + '" alt="' + p.name + '" style="object-position:' + p.imgPos + '"><span class="deal-stamp">Deal of the day</span></a>' +
      '<div class="deal-body">' +
        '<h2>' + p.name + '</h2>' +
        '<p class="lede">' + p.blurb + '</p>' +
        '<p class="deal-perk">' + perk + '</p>' +
        (clockHost ? '' : '<div class="deal-clock" aria-label="Time left today">' + clock + '</div>') +
        '<div class="deal-actions"><button class="btn btn--blue" type="button" data-add="' + p.id + '" data-add-quiet>Add to list</button>' +
        '<a class="btn btn--line" href="product.html?id=' + p.id + '">See details</a></div>' +
      '</div>';
    if (clockHost) { clockHost.innerHTML = clock; clockHost.setAttribute('aria-label', 'Time left today'); }
    var scope = clockHost || el;
    var hh = $('[data-h]', scope), mm = $('[data-m]', scope), ss = $('[data-s]', scope);
    (function tick() {
      var t = untilMidnight(); hh.textContent = t.h; mm.textContent = t.m; ss.textContent = t.s;
      if (t.total === 0) { setTimeout(initDeal, 1200); return; }
      setTimeout(tick, 1000);
    })();
    if (window.XOMEXO) window.XOMEXO.repaint();
  }

  /* ----------------------------------------------------------------- init */

  document.addEventListener('DOMContentLoaded', function () {
    try { localStorage.removeItem('xomexo.scratch.v1'); } catch (e) {} // the old on-page card
    buildFab();
    $$('[data-mini-wheel]').forEach(function (el) { el.innerHTML = wheelSVG(false); });
    initDeal();
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-open-spin]')) { e.preventDefault(); openSpin(); }
      if (e.target.closest('[data-clear-list]') && window.XOMEXO) window.XOMEXO.clearList();
    });
    if (location.hash === '#spin') openSpin();
  });
})();
