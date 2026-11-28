/* Xomexo — the fun layer: spin wheel, scratch card, deal of the day, confetti.

   Honesty rules this file follows, and that should survive any edit:
   - The wheel lands on the segment it reports. The result is drawn by weight,
     then the rotation is calculated to stop on it.
   - Every prize is a real perk the business must honour. Prizes are added to
     the customer's list with a code, and the code travels in their email.
   - The deal countdown runs to real local midnight, when the deal really
     changes. Nothing resets to fake urgency.
   - No prices or money amounts: the site shows none, by the owner's choice.

   One spin and one scratch per day, enforced in localStorage only. That is a
   courtesy limit, not security; codes are checked by a person when the order
   is confirmed ("one reward per order"). */
(function () {
  'use strict';

  var REWARDS_KEY = 'xomexo.rewards.v1';
  var SPIN_KEY = 'xomexo.spin.v1';
  var SCRATCH_KEY = 'xomexo.scratch.v1';
  var REWARD_DAYS = 7;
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
    var cutoff = Date.now() - REWARD_DAYS * 864e5;
    return load(REWARDS_KEY, []).filter(function (r) { return new Date(r.date + 'T00:00:00').getTime() >= cutoff; });
  }
  function addReward(prize, source) {
    var rec = { emoji: prize.emoji, label: prize.text, code: makeCode(), source: source, date: today() };
    var list = rewards(); list.push(rec); save(REWARDS_KEY, list);
    repaint();
    return rec;
  }
  function removeReward(code) {
    save(REWARDS_KEY, rewards().filter(function (r) { return r.code !== code; }));
    repaint();
  }
  // main.js reads these to show rewards in the list and put them in the email
  window.XOMEXO_REWARDS = rewards;
  window.XOMEXO_REMOVE_REWARD = removeReward;

  /* ------------------------------------------------------------ confetti */

  function confetti() {
    if (reduce) return;
    var c = document.createElement('canvas'), ctx = c.getContext('2d'), dpr = window.devicePixelRatio || 1;
    c.className = 'confetti'; document.body.appendChild(c);
    c.width = innerWidth * dpr; c.height = innerHeight * dpr; ctx.scale(dpr, dpr);
    var colors = ['#2340ff', '#ffd84d', '#ff2e88', '#19c37d', '#ffffff'];
    var bits = Array.from({ length: 160 }, function () {
      return { x: innerWidth / 2, y: innerHeight * 0.42, vx: (Math.random() - 0.5) * 16, vy: -Math.random() * 15 - 4,
        s: 6 + Math.random() * 7, r: Math.random() * 6, vr: (Math.random() - 0.5) * 0.4, c: colors[Math.floor(Math.random() * colors.length)] };
    });
    var t0 = performance.now();
    (function frame(t) {
      var age = t - t0; ctx.clearRect(0, 0, innerWidth, innerHeight);
      bits.forEach(function (b) {
        b.vy += 0.42; b.vx *= 0.99; b.x += b.vx; b.y += b.vy; b.r += b.vr;
        ctx.save(); ctx.translate(b.x, b.y); ctx.rotate(b.r); ctx.globalAlpha = Math.max(0, 1 - age / 2600);
        ctx.fillStyle = b.c; ctx.fillRect(-b.s / 2, -b.s / 4, b.s, b.s / 2); ctx.restore();
      });
      if (age < 2600) requestAnimationFrame(frame); else c.remove();
    })(t0);
  }

  /* ----------------------------------------------------------------- wheel */

  // Short two-line labels: a 45-degree segment is only ~70px wide where they sit.
  var WHEEL = [
    { emoji: '\u{1F69A}', l1: 'Free', l2: 'delivery',   text: 'Free delivery',          w: 22, win: true,  fill: '#2340ff', ink: '#ffffff' },
    { emoji: '\u{1F380}', l1: 'Free gift', l2: 'wrap',  text: 'Free gift wrap',         w: 20, win: true,  fill: '#ffd84d', ink: '#0f1020' },
    { emoji: '\u{1F381}', l1: 'Mystery', l2: 'gift',    text: 'A free mystery gift',    w: 9,  win: true,  fill: '#ff2e88', ink: '#ffffff' },
    { emoji: '⚡',    l1: 'Fast', l2: 'dispatch',   text: 'Priority dispatch',      w: 15, win: true,  fill: '#ffffff', ink: '#0f1020' },
    { emoji: '\u{1F6CD}️', l1: 'Buy 2', l2: 'get 1', text: 'Buy 2, get 1 free',    w: 7,  win: true,  fill: '#2340ff', ink: '#ffffff' },
    { emoji: '\u{1F48C}', l1: 'Thank-you', l2: 'card',  text: 'A handwritten thank-you card', w: 9, win: true, fill: '#ffd84d', ink: '#0f1020' },
    { emoji: '\u{1F340}', l1: 'Try', l2: 'tomorrow',    text: 'So close',               w: 12, win: false, fill: '#ff2e88', ink: '#ffffff' },
    { emoji: '✨',    l1: 'Surprise', l2: 'add-on', text: 'A free surprise add-on', w: 6,  win: true,  fill: '#ffffff', ink: '#0f1020' }
  ];
  var SEG = 360 / WHEEL.length;

  function pt(cx, cy, r, deg) {
    var a = deg * Math.PI / 180;
    return (cx + r * Math.sin(a)).toFixed(2) + ',' + (cy - r * Math.cos(a)).toFixed(2);
  }
  function wheelSVG(withText) {
    var cx = 160, cy = 160, r = 150, out = '<svg viewBox="0 0 320 320" aria-hidden="true">';
    WHEEL.forEach(function (s, i) {
      var a0 = i * SEG, a1 = a0 + SEG;
      out += '<path d="M' + cx + ',' + cy + ' L' + pt(cx, cy, r, a0) + ' A' + r + ',' + r + ' 0 0,1 ' + pt(cx, cy, r, a1) + ' Z" fill="' + s.fill + '" stroke="#0f1020" stroke-width="3"/>';
      if (withText) {
        out += '<g transform="rotate(' + (a0 + SEG / 2) + ' ' + cx + ' ' + cy + ')" fill="' + s.ink + '" text-anchor="middle" font-family="Archivo, sans-serif">' +
          '<text x="' + cx + '" y="' + (cy - 112) + '" font-size="22">' + s.emoji + '</text>' +
          '<text x="' + cx + '" y="' + (cy - 88) + '" font-size="11" font-weight="800">' + s.l1 + '</text>' +
          '<text x="' + cx + '" y="' + (cy - 75) + '" font-size="11" font-weight="800">' + s.l2 + '</text></g>';
      }
    });
    out += '<circle cx="' + cx + '" cy="' + cy + '" r="' + r + '" fill="none" stroke="#0f1020" stroke-width="6"/>';
    for (var k = 0; k < WHEEL.length; k++) out += '<circle cx="' + pt(cx, cy, r, k * SEG).split(',')[0] + '" cy="' + pt(cx, cy, r, k * SEG).split(',')[1] + '" r="5" fill="#ffd84d" stroke="#0f1020" stroke-width="2"/>';
    out += '<circle cx="' + cx + '" cy="' + cy + '" r="30" fill="#0f1020"/><circle cx="' + cx + '" cy="' + cy + '" r="20" fill="#ffd84d"/>' +
      '<text x="' + cx + '" y="' + (cy + 6) + '" text-anchor="middle" font-family="Archivo, sans-serif" font-size="16" font-weight="900" fill="#0f1020">x</text></svg>';
    return out;
  }

  var modal, wheelEl, spinBtn, resultEl, rotation = 0, spinning = false, lastFocus = null;

  function buildModal() {
    modal = document.createElement('div');
    modal.className = 'spin-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-labelledby', 'spin-title');
    modal.hidden = true;
    modal.innerHTML =
      '<div class="spin-backdrop" data-spin-close></div>' +
      '<div class="spin-panel">' +
        '<button class="spin-x" type="button" data-spin-close aria-label="Close">&times;</button>' +
        '<span class="sticker sticker--pink">Daily free spin</span>' +
        '<h2 id="spin-title">Spin &amp; win \u{1F389}</h2>' +
        '<p class="spin-sub">Free delivery, gift wrap, mystery gifts and more. One spin a day.</p>' +
        '<div class="wheel-wrap"><div class="wheel-pointer" aria-hidden="true"></div><div class="wheel" data-wheel>' + wheelSVG(true) + '</div></div>' +
        '<button class="btn btn--pink btn--block spin-go" type="button" data-spin-go>Spin the wheel</button>' +
        '<div class="spin-result" data-spin-result aria-live="polite"></div>' +
        '<p class="spin-terms">Prizes go onto your list with a code and are applied when we confirm your order. Valid ' + REWARD_DAYS + ' days, one reward per order.</p>' +
      '</div>';
    document.body.appendChild(modal);
    wheelEl = $('[data-wheel]', modal);
    spinBtn = $('[data-spin-go]', modal);
    resultEl = $('[data-spin-result]', modal);
    spinBtn.addEventListener('click', spin);
    modal.addEventListener('click', function (e) { if (e.target.closest('[data-spin-close]')) closeSpin(); });
    modal.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeSpin();
      if (e.key === 'Tab') { // keep focus inside the dialog
        var f = $$('button, a[href]', modal).filter(function (el) { return el.offsetParent !== null; });
        if (!f.length) return;
        if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
      }
    });
  }

  function openSpin() {
    if (!modal) buildModal();
    lastFocus = document.activeElement;
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(function () { modal.classList.add('is-open'); });
    var state = load(SPIN_KEY, null);
    if (state && state.date === today()) showSpun(state);
    else { resultEl.innerHTML = ''; spinBtn.hidden = false; spinBtn.disabled = false; }
    spinBtn.hidden ? $('.spin-x', modal).focus() : spinBtn.focus();
  }
  function closeSpin() {
    if (!modal || spinning) return;
    modal.classList.remove('is-open');
    document.body.style.overflow = '';
    setTimeout(function () { modal.hidden = true; }, 250);
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }

  function spin() {
    if (spinning) return;
    var state = load(SPIN_KEY, null);
    if (state && state.date === today()) { showSpun(state); return; }
    spinning = true; spinBtn.disabled = true; spinBtn.textContent = 'Spinning…'; resultEl.innerHTML = '';

    var idx = pick(WHEEL);
    var landAt = idx * SEG + SEG / 2 + (Math.random() - 0.5) * (SEG - 14); // somewhere inside the segment, never on a line
    var base = rotation - (rotation % 360);
    rotation = base + 360 * (reduce ? 1 : 6) + (360 - landAt);
    wheelEl.style.transition = reduce ? 'transform .6s ease-out' : 'transform 5.4s cubic-bezier(.12,.67,.1,1)';
    wheelEl.style.transform = 'rotate(' + rotation + 'deg)';

    var done = false;
    function finish() {
      if (done) return; done = true; spinning = false;
      var prize = WHEEL[idx], rec = prize.win ? addReward(prize, 'wheel') : null;
      var saved = { date: today(), idx: idx, code: rec ? rec.code : null };
      save(SPIN_KEY, saved);
      paintFab(); // after the save: addReward repainted it while the spin still read as unused
      showSpun(saved, true);
      if (rec) confetti();
    }
    wheelEl.addEventListener('transitionend', finish, { once: true });
    setTimeout(finish, reduce ? 900 : 5800); // in case transitionend never fires
  }

  function showSpun(state, fresh) {
    var prize = WHEEL[state.idx];
    spinBtn.hidden = true;
    if (!fresh) { rotation = 360 - (state.idx * SEG + SEG / 2); wheelEl.style.transition = 'none'; wheelEl.style.transform = 'rotate(' + rotation + 'deg)'; }
    var t = untilMidnight();
    resultEl.innerHTML = prize.win
      ? '<div class="prize"><span class="prize-emoji">' + prize.emoji + '</span><div><strong>' + (fresh ? 'You won: ' : 'Today you won: ') + prize.text + '!</strong>' +
        '<span>Code <b class="code">' + state.code + '</b> is on your list.</span></div></div>' +
        '<div class="prize-actions"><a class="btn btn--blue btn--sm" href="products.html">Shop now</a><button class="btn btn--line btn--sm" type="button" data-open-list data-spin-close>View my list</button></div>' +
        '<p class="spin-next">Next spin in ' + t.h + 'h ' + t.m + 'm</p>'
      : '<div class="prize prize--miss"><span class="prize-emoji">' + prize.emoji + '</span><div><strong>So close!</strong><span>No prize this time. Come back tomorrow for another spin.</span></div></div>' +
        '<p class="spin-next">Next spin in ' + t.h + 'h ' + t.m + 'm</p>';
  }

  /* ------------------------------------------------- floating spin button */

  var fab;
  function buildFab() {
    fab = document.createElement('button');
    fab.type = 'button';
    fab.className = 'fab';
    fab.setAttribute('data-open-spin', '');
    fab.innerHTML = '<span class="fab-wheel">' + wheelSVG(false) + '</span><span class="fab-text" data-fab-text>Spin &amp; win</span>';
    document.body.appendChild(fab);
    paintFab();
  }
  function paintFab() {
    if (!fab) return;
    var spun = (load(SPIN_KEY, null) || {}).date === today();
    var n = rewards().length;
    fab.classList.toggle('is-spun', spun);
    $('[data-fab-text]', fab).textContent = spun ? (n ? n + (n === 1 ? ' reward' : ' rewards') + ' \u{1F381}' : 'Spin tomorrow') : 'Spin & win';
    fab.setAttribute('aria-label', spun ? 'Your daily spin' : 'Spin the wheel to win a free gift');
  }

  /* --------------------------------------------------------- scratch card */

  var SCRATCH = [
    { emoji: '\u{1F381}', text: 'A mystery gift in your parcel', w: 20 },
    { emoji: '\u{1F69A}', text: 'Free delivery',                 w: 30 },
    { emoji: '\u{1F380}', text: 'Free gift wrapping',            w: 25 },
    { emoji: '\u{1F6CD}️', text: 'Buy 2, get 1 free',       w: 10 },
    { emoji: '\u{1F36C}', text: 'A sweet surprise in your box',  w: 15 }
  ];

  function initScratch() {
    var box = $('[data-scratch]'); if (!box) return;
    var canvas = $('[data-scratch-foil]', box), prizeEl = $('[data-scratch-prize]', box);
    var revealBtn = $('[data-scratch-reveal]');
    var state = load(SCRATCH_KEY, null);
    if (!state || state.date !== today()) { state = { date: today(), idx: pick(SCRATCH), revealed: false, code: null }; save(SCRATCH_KEY, state); }
    var prize = SCRATCH[state.idx];

    function paintPrize() {
      prizeEl.innerHTML = '<span class="prize-emoji">' + prize.emoji + '</span><strong>' + prize.text + '</strong>' +
        (state.revealed ? '<span>Code <b class="code">' + state.code + '</b> is on your list</span>' : '<span>Keep scratching&hellip;</span>');
    }
    function reveal(celebrate) {
      if (state.revealed) return;
      var rec = addReward(prize, 'scratch');
      state.revealed = true; state.code = rec.code; save(SCRATCH_KEY, state);
      canvas.classList.add('is-gone'); box.classList.add('is-revealed');
      if (revealBtn) revealBtn.hidden = true;
      paintPrize();
      if (celebrate) confetti();
      toast(prize.emoji + ' ' + prize.text + ' added to your list');
    }

    paintPrize();
    if (state.revealed) { canvas.classList.add('is-gone'); box.classList.add('is-revealed'); if (revealBtn) revealBtn.hidden = true; return; }

    var ctx = canvas.getContext('2d'), dpr = window.devicePixelRatio || 1, w, h;
    function paintFoil() {
      var rect = box.getBoundingClientRect(); w = rect.width; h = rect.height;
      canvas.width = w * dpr; canvas.height = h * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      var g = ctx.createLinearGradient(0, 0, w, h);
      g.addColorStop(0, '#b9bccb'); g.addColorStop(.35, '#eceef5'); g.addColorStop(.55, '#a9adbe'); g.addColorStop(1, '#dfe1ea');
      ctx.globalCompositeOperation = 'source-over'; ctx.fillStyle = g; ctx.fillRect(0, 0, w, h);
      ctx.fillStyle = 'rgba(15,16,32,.08)';
      for (var y = -10; y < h; y += 22) for (var x = (y / 22 % 2) * 22; x < w; x += 44) ctx.fillRect(x, y, 22, 22);
      ctx.fillStyle = '#0f1020'; ctx.font = '900 ' + Math.max(16, Math.min(26, w / 13)) + 'px Archivo, sans-serif';
      ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('✨ SCRATCH HERE ✨', w / 2, h / 2);
    }
    paintFoil();

    var down = false, last = null, moves = 0;
    function scratchAt(x, y) {
      ctx.globalCompositeOperation = 'destination-out';
      ctx.lineWidth = 46; ctx.lineCap = 'round'; ctx.lineJoin = 'round';
      ctx.beginPath(); ctx.moveTo(last ? last.x : x, last ? last.y : y); ctx.lineTo(x, y); ctx.stroke();
      last = { x: x, y: y };
      if (++moves % 6 === 0 && cleared() > 0.5) reveal(true);
    }
    function cleared() { // sample every 8th pixel of the alpha channel
      var data = ctx.getImageData(0, 0, canvas.width, canvas.height).data, gone = 0, n = 0;
      for (var i = 3; i < data.length; i += 32) { n++; if (data[i] === 0) gone++; }
      return gone / n;
    }
    function pos(e) { var r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    canvas.addEventListener('pointerdown', function (e) { down = true; last = null; canvas.setPointerCapture(e.pointerId); var p = pos(e); scratchAt(p.x, p.y); });
    canvas.addEventListener('pointermove', function (e) { if (!down) return; var p = pos(e); scratchAt(p.x, p.y); });
    canvas.addEventListener('pointerup', function () { down = false; last = null; if (cleared() > 0.5) reveal(true); });
    canvas.addEventListener('pointercancel', function () { down = false; last = null; });
    if (revealBtn) revealBtn.addEventListener('click', function () { reveal(true); });
    window.addEventListener('resize', function () { if (!state.revealed) paintFoil(); });
  }

  /* ------------------------------------------------------ deal of the day */

  function initDeal() {
    var el = $('[data-deal]'); if (!el || !PRODUCTS.length) return;
    // Same pick for everyone on a given day; it changes at local midnight.
    var day = Math.floor((Date.now() - new Date().getTimezoneOffset() * 6e4) / 864e5);
    var p = PRODUCTS[(day * 7) % PRODUCTS.length];
    var perk = 'Free gift wrap on this, today only';
    window.XOMEXO_DEAL = { id: p.id, perk: perk, date: today() };

    // the timer lives in the panel's red header bar when the page provides one
    var clockHost = $('[data-deal-clock]');
    var clock = '<span class="deal-label">Ends in</span>' +
      '<span class="tick"><b data-h>00</b><i>hrs</i></span><span class="tick"><b data-m>00</b><i>min</i></span><span class="tick"><b data-s>00</b><i>sec</i></span>';
    el.innerHTML =
      '<a class="deal-media" href="product.html?id=' + p.id + '"><img src="' + p.img + '" alt="' + p.name + '" style="object-position:' + p.imgPos + '"><span class="deal-stamp">Deal of the day</span></a>' +
      '<div class="deal-body">' +
        '<h2>' + p.name + '</h2>' +
        '<p class="lede">' + p.blurb + '</p>' +
        '<p class="deal-perk">\u{1F380} ' + perk + '</p>' +
        (clockHost ? '' : '<div class="deal-clock" aria-label="Time left today">' + clock + '</div>') +
        '<div class="deal-actions"><button class="btn btn--blue" type="button" data-add="' + p.id + '" data-add-quiet>Add to list</button>' +
        '<a class="btn btn--line" href="product.html?id=' + p.id + '">See details</a></div>' +
      '</div>';
    if (clockHost) { clockHost.innerHTML = clock; clockHost.setAttribute('aria-label', 'Time left today'); }
    var scope = clockHost || el;
    var hh = $('[data-h]', scope), mm = $('[data-m]', scope), ss = $('[data-s]', scope);
    (function tick() {
      var t = untilMidnight(); hh.textContent = t.h; mm.textContent = t.m; ss.textContent = t.s;
      if (t.total === 0) { setTimeout(initDeal, 1200); return; } // a new day: draw the new deal
      setTimeout(tick, 1000);
    })();
    if (window.XOMEXO) window.XOMEXO.repaint();
  }

  /* ---------------------------------------------------- small mini-wheel */

  function initMiniWheels() {
    $$('[data-mini-wheel]').forEach(function (el) { el.innerHTML = wheelSVG(false); });
  }

  /* ----------------------------------------------------------------- init */

  document.addEventListener('DOMContentLoaded', function () {
    buildFab();
    initMiniWheels();
    initScratch();
    initDeal();
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-open-spin]')) { e.preventDefault(); openSpin(); }
    });
    if (location.hash === '#spin') openSpin();
  });
})();
