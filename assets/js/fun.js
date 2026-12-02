/* Xomexo — Spin & Win, the post-order scratch card, rewards, confetti.

   Honesty rules this file follows, and that should survive any edit:
   - The server decides the spin (api/spin.php) and issues every reward code,
     so codes cannot be made up and the wheel shows exactly what was won. The
     browser only animates the wheel to the segment the server returned.
   - Every prize is a real perk the business must honour, one per order.
   - The scratch card is a thank-you for a placed order: api/order.php issues
     it and returns it; scratching only reveals it. Its prize is for the next
     order. Rewards are perks (free delivery, gift wrap), never money amounts. */
(function () {
  'use strict';

  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var STORE = window.XOMEXO_STORE || {};
  var SPIN_DAYS = 7, SCRATCH_DAYS = 30;

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function pad(n) { return String(n).padStart(2, '0'); }
  function untilMidnight() {
    var now = new Date(), end = new Date(now); end.setHours(24, 0, 0, 0);
    var s = Math.max(0, Math.floor((end - now) / 1000));
    return { h: pad(Math.floor(s / 3600)), m: pad(Math.floor(s % 3600 / 60)) };
  }
  function toast(m) { if (window.XOMEXO) window.XOMEXO.toast(m); }
  function acc() { return window.XOMEXO_ACCOUNT; }

  /* -------------------------------------------------------------- rewards */

  var myRewards = [];
  function loadRewards() {
    if (!acc()) return;
    acc().api('rewards.php?device=' + acc().device()).then(function (d) {
      myRewards = d.rewards || [];
      document.dispatchEvent(new CustomEvent('xo:rewards'));
    }).catch(function () {});
  }
  window.XOMEXO_REWARDS = function () { return myRewards; };

  /* ------------------------------------------------------------ confetti */

  function confetti() {
    if (reduce) return;
    var c = document.createElement('canvas'), ctx = c.getContext('2d'), dpr = window.devicePixelRatio || 1;
    c.className = 'confetti'; document.body.appendChild(c);
    c.width = innerWidth * dpr; c.height = innerHeight * dpr; ctx.scale(dpr, dpr);
    var colors = ['#1c1b1b', '#d9d3ca', '#a7a29b', '#f5f3f0'];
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

  // Same eight segments, same order, as WHEEL in app/bootstrap.php.
  var WHEEL = [
    { l1: 'Free', l2: 'delivery',     fill: '#1c1b1b', ink: '#ffffff' },
    { l1: 'Free gift', l2: 'wrap',    fill: '#d9d3ca', ink: '#1c1b1b' },
    { l1: 'Mystery', l2: 'gift',      fill: '#f5f3f0', ink: '#1c1b1b' },
    { l1: 'Priority', l2: 'dispatch', fill: '#ffffff', ink: '#1b1d29' },
    { l1: 'Buy 2', l2: 'get 1 free',  fill: '#1c1b1b', ink: '#ffffff' },
    { l1: 'Thank-you', l2: 'card',    fill: '#d9d3ca', ink: '#1c1b1b' },
    { l1: 'Try', l2: 'tomorrow',      fill: '#f5f3f0', ink: '#1c1b1b' },
    { l1: 'Surprise', l2: 'add-on',   fill: '#ffffff', ink: '#1b1d29' }
  ];
  var SEG = 360 / WHEEL.length;

  function pt(cx, cy, r, deg) { var a = deg * Math.PI / 180; return [cx + r * Math.sin(a), cy - r * Math.cos(a)]; }
  function wheelSVG(withText) {
    var cx = 160, cy = 160, r = 148, out = '<svg viewBox="0 0 320 320" aria-hidden="true">';
    out += '<circle cx="' + cx + '" cy="' + cy + '" r="' + (r + 10) + '" fill="#1c1b1b"/>';
    WHEEL.forEach(function (s, i) {
      var a0 = i * SEG, p0 = pt(cx, cy, r, a0), p1 = pt(cx, cy, r, a0 + SEG);
      out += '<path d="M' + cx + ',' + cy + ' L' + p0[0].toFixed(2) + ',' + p0[1].toFixed(2) + ' A' + r + ',' + r + ' 0 0,1 ' + p1[0].toFixed(2) + ',' + p1[1].toFixed(2) + ' Z" fill="' + s.fill + '" stroke="#e7e4df" stroke-width="1"/>';
      if (withText) {
        out += '<g transform="rotate(' + (a0 + SEG / 2) + ' ' + cx + ' ' + cy + ')" fill="' + s.ink + '" text-anchor="middle" font-family="Roboto, Arial, sans-serif" font-weight="500">' +
          '<text x="' + cx + '" y="' + (cy - 104) + '" font-size="12">' + s.l1 + '</text>' +
          '<text x="' + cx + '" y="' + (cy - 89) + '" font-size="12">' + s.l2 + '</text></g>';
      }
    });
    out += '<circle cx="' + cx + '" cy="' + cy + '" r="24" fill="#ffffff" stroke="#1c1b1b" stroke-width="4"/>' +
      '<text x="' + cx + '" y="' + (cy + 6) + '" text-anchor="middle" font-family="Roboto, Arial, sans-serif" font-size="17" font-weight="700" fill="#1c1b1b">x</text></svg>';
    return out;
  }

  var spinDlg, wheelEl, spinBtn, spinResult, rotation = 0, spinning = false;

  function buildSpin() {
    spinDlg = dialog('spin-title',
      '<h2 id="spin-title">Spin &amp; Win</h2>' +
      '<p class="spin-sub">Free delivery, gift wrap, a mystery gift and more. One spin a day.</p>' +
      '<div class="wheel-wrap"><div class="wheel-pointer" aria-hidden="true"></div><div class="wheel" data-wheel>' + wheelSVG(true) + '</div></div>' +
      '<button class="btn btn--blue btn--block spin-go" type="button" data-spin-go>Spin the wheel</button>' +
      '<div class="spin-result" data-spin-result aria-live="polite"></div>' +
      '<p class="spin-terms">Prizes are saved to your rewards with a code and added to your next order. Valid ' + SPIN_DAYS + ' days, one reward per order. <a class="link" href="/terms.html#rewards">Terms</a></p>');
    wheelEl = $('[data-wheel]', spinDlg.el);
    spinBtn = $('[data-spin-go]', spinDlg.el);
    spinResult = $('[data-spin-result]', spinDlg.el);
    spinBtn.addEventListener('click', spin);
  }

  function openSpin() {
    if (STORE.spin_enabled !== '1') { toast('Spin & Win is paused right now.'); return; }
    if (!spinDlg) buildSpin();
    spinDlg.open();
    spinResult.innerHTML = ''; spinBtn.hidden = false; spinBtn.disabled = true; spinBtn.textContent = 'Loading…';
    acc().api('spin.php?device=' + acc().device()).then(function (d) {
      if (d.spun) showSpun(d, false);
      else { spinBtn.disabled = false; spinBtn.textContent = 'Spin the wheel'; spinBtn.focus(); }
    }).catch(function (e) { spinBtn.textContent = 'Spin the wheel'; spinBtn.disabled = false; toast(e.message); });
  }

  function spin() {
    if (spinning) return;
    spinning = true; spinDlg.el.setAttribute('data-busy', '1');
    spinBtn.disabled = true; spinBtn.textContent = 'Spinning…'; spinResult.innerHTML = '';
    // start turning at once; land when the server has answered
    wheelEl.style.transition = 'none';
    acc().api('spin.php', { device: acc().device() }).then(function (d) {
      var landAt = d.segment * SEG + SEG / 2 + (Math.random() - 0.5) * (SEG - 14); // inside the segment, never on a line
      rotation = rotation - (rotation % 360) + 360 * (reduce ? 1 : 6) + (360 - landAt);
      void wheelEl.offsetWidth;
      wheelEl.style.transition = reduce ? 'transform .6s ease-out' : 'transform 5.4s cubic-bezier(.12,.67,.1,1)';
      wheelEl.style.transform = 'rotate(' + rotation + 'deg)';
      var done = false;
      function finish() {
        if (done) return; done = true; spinning = false; spinDlg.el.removeAttribute('data-busy');
        showSpun(d, true);
        if (d.reward) { confetti(); loadRewards(); }
      }
      wheelEl.addEventListener('transitionend', finish, { once: true });
      setTimeout(finish, reduce ? 900 : 5800);
    }).catch(function (e) {
      spinning = false; spinDlg.el.removeAttribute('data-busy');
      spinBtn.disabled = false; spinBtn.textContent = 'Spin the wheel'; toast(e.message);
    });
  }

  function showSpun(d, fresh) {
    spinBtn.hidden = true;
    if (!fresh) { rotation = 360 - (d.segment * SEG + SEG / 2); wheelEl.style.transition = 'none'; wheelEl.style.transform = 'rotate(' + rotation + 'deg)'; }
    var t = untilMidnight();
    spinResult.innerHTML = d.reward
      ? '<div class="prize"><div><strong>' + (fresh ? 'You won: ' : 'Today you won: ') + esc(d.reward.label) + '</strong>' +
        '<span>Code <b class="code">' + esc(d.reward.code) + '</b> is saved to your rewards and added to your next order.</span></div></div>' +
        '<div class="prize-actions"><a class="btn btn--blue btn--sm" href="/products.html">Shop now</a><button class="btn btn--line btn--sm" type="button" data-open-list data-modal-close>View bag</button></div>' +
        '<p class="spin-next">Next spin in ' + t.h + 'h ' + t.m + 'm</p>'
      : '<div class="prize prize--miss"><div><strong>So close</strong><span>No prize this time. Come back tomorrow for another spin.</span></div></div>' +
        '<p class="spin-next">Next spin in ' + t.h + 'h ' + t.m + 'm</p>';
  }

  /* ---------------------------------------------- post-order scratch card */

  var orderDlg;
  // main.js calls this with the order response: { ref, applied, scratch }
  window.XOMEXO_AFTER_ORDER = function (r) {
    r = r || {};
    if (orderDlg) orderDlg.el.remove();
    orderDlg = dialog('order-title',
      '<h2 id="order-title">Thank you, we have your order</h2>' +
      '<p class="spin-sub">' + (r.ref ? 'Order no. <b>' + esc(r.ref) + '</b>. ' : '') + (window.XOMEXO_COUNTRY && window.XOMEXO_COUNTRY.code === 'in'
          ? 'We will call or WhatsApp you within one working day to confirm it and give you a delivery date.'
          : 'We will email you within one working day to confirm it, with delivery and a secure payment link. Nothing is charged until you say yes.') +
        (r.subtotal != null && window.XOMEXO_ACCOUNT ? ' Items: ' + esc(window.XOMEXO_ACCOUNT.money(r.subtotal, r.currency)) + '.' : '') +
        (r.applied ? ' Your reward is on this order: ' + esc(r.applied) + '.' : '') + '</p>' +
      (r.scratch
        ? '<p class="scratch-head">Here is a scratch card for your next order</p>' +
          '<div class="scratch" data-scratch><div class="scratch-prize" data-scratch-prize></div>' +
          '<canvas class="scratch-foil" data-scratch-foil role="img" aria-label="Scratch card. Drag across it to reveal your prize, or use the button below."></canvas></div>' +
          '<button class="link-btn" type="button" data-scratch-reveal>Reveal without scratching</button>'
        : '') +
      '<div class="prize-actions"><button class="btn btn--blue btn--sm" type="button" data-modal-close>Continue shopping</button>' +
      '<a class="btn btn--line btn--sm" href="/account.html#orders">' + (acc() && acc().state.customer ? 'My Orders' : 'Track this order') + '</a></div>' +
      (r.scratch ? '<p class="spin-terms">Scratch card prizes are for your next order, valid ' + SCRATCH_DAYS + ' days, one reward per order. One scratch card a day.</p>' : ''));
    orderDlg.open();
    var box = $('[data-scratch]', orderDlg.el);
    if (box) setTimeout(function () { initScratch(box, r.scratch); }, 60); // after layout, so the canvas has a size
    $('.spin-x', orderDlg.el).focus();
    loadRewards();
  };

  function initScratch(box, prize) {
    var canvas = $('[data-scratch-foil]', box), prizeEl = $('[data-scratch-prize]', box);
    var revealBtn = $('[data-scratch-reveal]', box.parentNode), revealed = false;
    prizeEl.innerHTML = '<strong>' + esc(prize.label) + '</strong><span>Code <b class="code">' + esc(prize.code) + '</b> is saved to your rewards</span>';
    function reveal(celebrate) {
      if (revealed) return; revealed = true;
      canvas.classList.add('is-gone'); box.classList.add('is-revealed');
      if (revealBtn) revealBtn.hidden = true;
      if (celebrate) confetti();
    }

    var ctx = canvas.getContext('2d'), dpr = window.devicePixelRatio || 1;
    var rect = box.getBoundingClientRect(), w = rect.width, h = rect.height;
    canvas.width = w * dpr; canvas.height = h * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    var g = ctx.createLinearGradient(0, 0, w, h);
    g.addColorStop(0, '#b9bccb'); g.addColorStop(.35, '#eceef5'); g.addColorStop(.55, '#a9adbe'); g.addColorStop(1, '#dfe1ea');
    ctx.fillStyle = g; ctx.fillRect(0, 0, w, h);
    ctx.fillStyle = 'rgba(27,29,41,.07)';
    for (var y = 0; y < h; y += 20) for (var x = (y / 20 % 2) * 20; x < w; x += 40) ctx.fillRect(x, y, 20, 20);
    ctx.fillStyle = '#1b1d29'; ctx.font = '700 ' + Math.max(15, Math.min(22, w / 14)) + 'px Roboto, Arial, sans-serif';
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

  /* ----------------------------------------------------------------- init */

  document.addEventListener('DOMContentLoaded', function () {
    try { ['xomexo.scratch.v1', 'xomexo.scratch.v2', 'xomexo.spin.v1', 'xomexo.rewards.v1'].forEach(function (k) { localStorage.removeItem(k); }); } catch (e) {} // browser-made rewards
    if (STORE.spin_enabled !== '1') $$('[data-open-spin]').forEach(function (el) { (el.closest('.spin-strip') || el).hidden = true; });
    $$('[data-mini-wheel]').forEach(function (el) { el.innerHTML = wheelSVG(false); });
    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-open-spin]')) { e.preventDefault(); openSpin(); }
    });
    document.addEventListener('xo:account', function (e) { if (acc() && acc().state.ready) loadRewards(); });
    if (location.hash === '#spin') openSpin();
  });
})();
