/* Xomexo — customer accounts and the API client.

   Customers sign in with a one-time code sent to their email (no passwords).
   Signed in, their addresses, orders, wishlist and rewards live on the server
   and follow them to any device. Guests can still order, and can track an
   order with its number and the phone number used on it.

   Payment is a preference, not a stored card: this site never asks for card
   numbers, UPI PINs or bank details. */
(function () {
  'use strict';

  var DEVICE_KEY = 'xomexo.device.v1';
  var LAST_ADDR_KEY = 'xomexo.lastaddr.v1';     // a guest's last address, to save retyping
  var GUEST_ORDERS_KEY = 'xomexo.guestorders.v1';

  // This store's country (api/catalog.php): its states, payment methods and phone and postcode formats.
  var COUNTRY = window.XOMEXO_COUNTRY || { code: 'au', currency: 'AUD', locale: 'en-AU', states: [], payments: { card: 'Card' },
    phone: { label: 'Mobile number', pattern: '0?4\\d{8}', hint: 'An Australian mobile', maxlength: 10 }, postal: { label: 'Postcode', pattern: '\\d{4}', hint: 'A 4-digit postcode', maxlength: 4 },
    cityLabel: 'Suburb', stateLabel: 'State', landmarkLabel: 'Unit, building or company (optional)' };
  var INDIA = COUNTRY.code === 'in';
  var STATES = COUNTRY.states;
  var PAY_NOTES = {
    cod: 'Pay in cash when your parcel arrives.',
    upi: 'We send a UPI payment request once we confirm your order. Pay from any UPI app.',
    link: 'We send a secure payment link once we confirm your order.',
    card: 'We email you a secure payment link once we confirm your order, with delivery and the total.',
    payid: 'We email you our PayID and bank details once we confirm your order.'
  };
  var PAYMENTS = Object.keys(COUNTRY.payments).map(function (id) { return { id: id, label: COUNTRY.payments[id], note: PAY_NOTES[id] || '' }; });
  var CANCEL_REASONS = ['Ordered by mistake', 'Found it cheaper elsewhere', 'Delivery takes too long', 'Want to change the items', 'Other'];
  var RETURN_REASONS = ['Damaged or faulty', 'Not as shown in the photo', 'Wrong item or size', 'Quality not as expected', 'Changed my mind', 'Other'];
  // phone numbers may be typed with spaces or a country code; the server tidies them
  var PHONE = 'inputmode="tel" maxlength="16" title="' + COUNTRY.phone.hint + '"';
  var PIN = 'inputmode="numeric" pattern="' + COUNTRY.postal.pattern.replace(/\\d/g, '[0-9]') + '" maxlength="' + COUNTRY.postal.maxlength + '" title="' + COUNTRY.postal.hint + '"';
  var PHONE_LABEL = COUNTRY.phone.label;

  // A price in this store's currency: minor units (cents, paise) to "A$45" / "₹1,299"
  function money(minor, currency) {
    if (minor == null) return '';
    currency = currency || COUNTRY.currency;
    var whole = minor % 100 === 0;
    try {
      return new Intl.NumberFormat(currency === 'INR' ? 'en-IN' : currency === 'USD' ? 'en-US' : 'en-AU', { style: 'currency', currency: currency,
        currencyDisplay: currency === COUNTRY.currency ? 'narrowSymbol' : 'symbol', minimumFractionDigits: whole ? 0 : 2, maximumFractionDigits: 2 }).format(minor / 100);
    } catch (e) { return currency + ' ' + (minor / 100).toFixed(whole ? 0 : 2); }
  }

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function load(k, f) { try { var v = JSON.parse(localStorage.getItem(k)); return v == null ? f : v; } catch (e) { return f; } }
  function save(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } }
  function toast(m) { if (window.XOMEXO) window.XOMEXO.toast(m); }
  function product(id) { return (window.XOMEXO_PRODUCTS || []).filter(function (p) { return p.id === id; })[0]; }
  function store(k) { return (window.XOMEXO_STORE || {})[k] || ''; }

  /* ---------------------------------------------------------- API client */

  function device() {
    var d = load(DEVICE_KEY, '');
    if (!/^[a-f0-9]{32}$/.test(d)) {
      var b = new Uint8Array(16); window.crypto.getRandomValues(b);
      d = Array.prototype.map.call(b, function (x) { return ('0' + x.toString(16)).slice(-2); }).join('');
      save(DEVICE_KEY, d);
    }
    return d;
  }
  function api(path, body) {
    var opts = { credentials: 'same-origin' };
    if (body) opts = { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-Xomexo': '1' }, body: JSON.stringify(body) };
    return fetch('/api/' + path, opts).then(function (res) {
      return res.json().catch(function () { return {}; }).then(function (d) {
        if (!res.ok) { var e = new Error(d.error || 'Something went wrong. Please try again.'); e.status = res.status; e.data = d; throw e; }
        return d;
      });
    });
  }

  var state = { ready: false, customer: null, addresses: [], wishlist: [] };
  function emit() { paintHeader(); document.dispatchEvent(new CustomEvent('xo:account')); }
  function setState(d) {
    if ('customer' in d) state.customer = d.customer;
    if (d.addresses) state.addresses = d.addresses;
    if (d.wishlist) state.wishlist = d.wishlist;
    emit();
  }
  function refresh() {
    return api('auth.php').then(function (d) {
      state.customer = d.customer;
      if (!d.customer) { state.addresses = []; state.wishlist = []; return; }
      return api('account.php').then(function (a) { state.addresses = a.addresses; state.wishlist = a.wishlist; state.customer = a.customer; });
    }).catch(function () { /* offline or no server: behave as a guest */ })
      .then(function () { state.ready = true; emit(); });
  }

  function addrLine(x) {
    return [x.line, x.landmark ? (INDIA ? 'near ' : '') + x.landmark : '', x.city, (x.state || '') + ' ' + x.pincode].filter(function (s) { return String(s).trim(); }).join(', ');
  }
  function paymentLabel(id) { return (PAYMENTS.filter(function (p) { return p.id === id; })[0] || PAYMENTS[0]).label; }

  // Field names are fixed so readAddress() can read them from any container.
  function addressFields(v, prefix) {
    v = v || {}; prefix = prefix || 'ad';
    function f(name, label, attrs, full, value) {
      return '<div class="field-wrap' + (full ? ' field-wrap--full' : '') + '"><label for="' + prefix + '-' + name + '">' + label + '</label>' +
        '<input class="field" id="' + prefix + '-' + name + '" name="' + name + '" value="' + esc(value) + '" ' + attrs + '></div>';
    }
    return '<div class="form-grid addr-fields">' +
      f('name', 'Full name', 'autocomplete="name" required maxlength="80"', false, v.name) +
      f('phone', PHONE_LABEL, PHONE + ' autocomplete="tel" required', false, v.phone) +
      f('line', INDIA ? 'Flat, house no., building, street' : 'Street address', 'autocomplete="address-line1" required maxlength="200"', true, v.line) +
      f('landmark', COUNTRY.landmarkLabel, 'autocomplete="address-line2" maxlength="120"', true, v.landmark) +
      f('pincode', COUNTRY.postal.label, PIN + ' autocomplete="postal-code" required', false, v.pincode) +
      f('city', COUNTRY.cityLabel, 'autocomplete="address-level2" required maxlength="80"', false, v.city) +
      '<div class="field-wrap"><label for="' + prefix + '-state">' + COUNTRY.stateLabel + '</label><select class="field" id="' + prefix + '-state" name="state" autocomplete="address-level1" required>' +
        '<option value="">Select</option>' + STATES.map(function (s) { return '<option' + (s === v.state ? ' selected' : '') + '>' + s + '</option>'; }).join('') + '</select></div>' +
      '<div class="field-wrap"><span class="label">Address type</span><div class="kind">' +
        ['Home', 'Work'].map(function (k) { return '<label><input type="radio" name="kind" value="' + k + '"' + ((v.kind || 'Home') === k ? ' checked' : '') + '> ' + k + '</label>'; }).join('') +
      '</div></div></div>';
  }
  function readAddress(root, id) {
    function val(n) { var el = root.querySelector('[name="' + n + '"]'); return el ? el.value.trim() : ''; }
    var kind = root.querySelector('[name="kind"]:checked');
    return { id: id || null, name: val('name'), phone: val('phone'), line: val('line'), landmark: val('landmark'),
      pincode: val('pincode'), city: val('city'), state: val('state'), kind: kind ? kind.value : 'Home' };
  }

  function toggleWish(slug) {
    if (!state.customer) { location.href = '/account.html?next=' + encodeURIComponent(location.pathname + location.search) + '#signin'; return; }
    api('wishlist.php', { action: 'toggle', id: slug }).then(function (d) {
      setState({ wishlist: d.wishlist });
      toast(d.saved ? 'Saved to your wishlist' : 'Removed from your wishlist');
    }).catch(function (e) { toast(e.message); });
  }

  window.XOMEXO_ACCOUNT = {
    state: state, api: api, device: device, refresh: refresh, setState: setState,
    addressFields: addressFields, readAddress: readAddress, addrLine: addrLine,
    PAYMENTS: PAYMENTS, paymentLabel: paymentLabel, money: money, COUNTRY: COUNTRY, toggleWish: toggleWish, esc: esc,
    lastAddress: function () { return load(LAST_ADDR_KEY, null); },
    saveLastAddress: function (a) { save(LAST_ADDR_KEY, a); },
    rememberGuestOrder: function (ref, phone) { var l = load(GUEST_ORDERS_KEY, []); l.unshift({ ref: ref, phone: phone }); save(GUEST_ORDERS_KEY, l.slice(0, 20)); }
  };

  function paintHeader() {
    var name = state.customer && state.customer.name ? state.customer.name.split(' ')[0] : '';
    $$('[data-acct-label]').forEach(function (el) { el.textContent = state.customer ? (name ? 'Hi, ' + name : 'Account') : 'Sign in'; });
  }

  /* ------------------------------------------------------ order cards */

  function orderCard(o, guestPhone) {
    var items = (o.items || []).map(function (i) {
      return '<div class="order-item">' +
        (i.img ? '<img src="/' + esc(i.img) + '" alt="" style="object-position:' + esc(i.imgPos) + '">' : '<span class="order-noimg"></span>') +
        '<div>' + (i.id ? '<a href="/product.html?id=' + esc(i.id) + '">' + esc(i.name) + '</a>' : '<span>' + esc(i.name) + '</span>') +
        '<small>' + (i.option ? esc(i.option) + ' &middot; ' : '') + 'Qty ' + i.qty + (i.price != null ? ' &middot; ' + esc(money(i.price * i.qty, o.currency)) + (i.bulk ? ' (bulk price)' : '') : '') + '</small>' +
        (i.reviewable ? '<button class="link-btn" type="button" data-review="' + esc(i.id) + '" data-review-name="' + esc(i.name) + '">Write a review</button>' : '') +
        '</div></div>';
    }).join('');
    var last = o.events[o.events.length - 1] || {};
    var req = o.request ? '<p class="order-req">Your ' + (o.request.type === 'cancel' ? 'cancellation' : 'return') + ' request: <b>' +
      ({ open: 'we are looking at it', approved: 'approved', declined: 'declined', done: 'completed' }[o.request.status] || o.request.status) + '</b>' +
      (o.request.note ? ' &middot; ' + esc(o.request.note) : '') + '</p>' : '';
    return '<article class="order" data-order="' + esc(o.ref) + '"' + (guestPhone ? ' data-guest-phone="' + esc(guestPhone) + '"' : '') + '>' +
      '<header class="order-head"><div><span>Order placed</span><b>' + esc(o.placed) + '</b></div>' +
        '<div><span>Payment</span><b>' + esc(o.payment) + '</b></div>' +
        (o.total != null || o.subtotal != null ? '<div><span>' + (o.total != null ? 'Total' : 'Items') + '</span><b>' + esc(money(o.total != null ? o.total : o.subtotal, o.currency)) + '</b></div>' : '') +
        (o.address ? '<div><span>Deliver to</span><b>' + esc(o.address.name) + ', ' + esc(o.address.pincode) + '</b></div>' : '') +
        '<div class="order-ref"><span>Order no.</span><b>' + esc(o.ref) + '</b></div></header>' +
      (o.sale ? '<p class="order-sale">Placed during the ' + esc(o.sale) + '</p>' : '') +
      '<div class="order-status"><span class="status status--' + esc(o.status) + '">' + esc(o.label) + '</span>' +
        (last.note ? '<span class="status-note">' + esc(last.note) + '</span>' : '') + '</div>' +
      (o.tracking ? '<p class="order-track">Shipped with <b>' + esc(o.tracking.courier || 'our courier') + '</b> &middot; Tracking no. <b>' + esc(o.tracking.awb) + '</b>' +
        (o.tracking.url ? ' &middot; <a href="' + esc(o.tracking.url) + '" target="_blank" rel="noopener">Track parcel</a>' : '') + '</p>' : '') +
      req +
      '<details class="order-timeline"><summary>Order history</summary><ul>' + o.events.map(function (e) {
        return '<li><b>' + esc(e.label) + '</b> <small>' + esc(e.at) + '</small>' + (e.note ? '<p>' + esc(e.note) + '</p>' : '') + '</li>';
      }).join('') + '</ul></details>' +
      '<div class="order-items">' + items + '</div>' +
      '<div class="order-actions">' +
        ((o.items || []).length ? '<button class="btn btn--sun btn--sm" type="button" data-reorder>Order again</button>' : '') +
        (o.canCancel ? '<button class="btn btn--line btn--sm" type="button" data-request="cancel">Cancel order</button>' : '') +
        (o.canReturn ? '<button class="btn btn--line btn--sm" type="button" data-request="return">Return items</button>' : '') +
        '<a class="btn btn--line btn--sm" href="mailto:' + esc(store('support_email') || 'hello@xomexo.com') + '?subject=' + encodeURIComponent('About my order ' + o.ref) + '">Get help</a>' +
      '</div><div class="order-form" data-order-form></div></article>';
  }

  function requestForm(type) {
    var reasons = type === 'cancel' ? CANCEL_REASONS : RETURN_REASONS;
    return '<form class="mini-form" data-request-form="' + type + '"><h4>' + (type === 'cancel' ? 'Cancel this order' : 'Return items') + '</h4>' +
      '<label class="field-wrap"><span class="label">Reason</span><select class="field" name="reason" required><option value="">Select a reason</option>' +
        reasons.map(function (r) { return '<option>' + r + '</option>'; }).join('') + '</select></label>' +
      '<label class="field-wrap"><span class="label">' + (type === 'return' ? 'What is wrong? (we may ask for a photo)' : 'Anything else? (optional)') + '</span><textarea class="field" name="details" rows="2" maxlength="1000"' + (type === 'return' ? ' required' : '') + '></textarea></label>' +
      '<div class="form-actions"><button class="btn btn--blue btn--sm" type="submit">Send request</button><button class="btn btn--line btn--sm" type="button" data-form-cancel>Keep order</button></div></form>';
  }
  function reviewForm(id, name) {
    return '<form class="mini-form" data-review-form="' + esc(id) + '"><h4>Review: ' + esc(name) + '</h4>' +
      '<div class="star-pick" role="radiogroup" aria-label="Rating">' + [5, 4, 3, 2, 1].map(function (n) {
        return '<input type="radio" name="rating" value="' + n + '" id="rv-' + esc(id) + '-' + n + '" required><label for="rv-' + esc(id) + '-' + n + '" title="' + n + ' stars">&#9733;</label>';
      }).join('') + '</div>' +
      '<label class="field-wrap"><span class="label">Headline</span><input class="field" name="title" maxlength="80" placeholder="Sum it up in a few words"></label>' +
      '<label class="field-wrap"><span class="label">Your review</span><textarea class="field" name="body" rows="3" maxlength="2000" required minlength="10" placeholder="What did you like or not like? How is the quality?"></textarea></label>' +
      '<div class="form-actions"><button class="btn btn--blue btn--sm" type="submit">Submit review</button><button class="btn btn--line btn--sm" type="button" data-form-cancel>Cancel</button></div></form>';
  }

  // order actions work the same on My Orders and on a tracked guest order
  function wireOrders(scope, reload) {
    scope.addEventListener('click', function (e) {
      var t, card = e.target.closest('[data-order]'); if (!card) return;
      var box = $('[data-order-form]', card);
      if ((t = e.target.closest('[data-request]'))) { box.innerHTML = requestForm(t.getAttribute('data-request')); $('select', box).focus(); return; }
      if ((t = e.target.closest('[data-review]'))) { box.innerHTML = reviewForm(t.getAttribute('data-review'), t.getAttribute('data-review-name')); return; }
      if (e.target.closest('[data-form-cancel]')) { box.innerHTML = ''; return; }
      if (e.target.closest('[data-reorder]')) {
        var added = 0;
        $$('.order-item a', card).forEach(function (a) {
          var id = new URLSearchParams(a.getAttribute('href').split('?')[1]).get('id'), p = product(id);
          if (p && p.inStock && !(p.options && p.options.length) && window.XOMEXO) { window.XOMEXO.add(id, 1, true); added++; }
        });
        if (added && window.XOMEXO) window.XOMEXO.openList(); else toast('Those products are not available to add straight away. Open them to choose options.');
      }
    });
    scope.addEventListener('submit', function (e) {
      var form = e.target, card = form.closest('[data-order]'); if (!card) return;
      e.preventDefault(); if (!form.reportValidity()) return;
      var btn = $('[type="submit"]', form); btn.disabled = true;
      var req = form.hasAttribute('data-request-form')
        ? api('orders.php', { action: 'request', ref: card.getAttribute('data-order'), phone: card.getAttribute('data-guest-phone') || '', type: form.getAttribute('data-request-form'), reason: form.elements.reason.value, details: form.elements.details.value })
            .then(function () { toast('Request sent. We will get back to you within one working day.'); })
        : api('reviews.php', { id: form.getAttribute('data-review-form'), rating: Number((form.querySelector('[name=rating]:checked') || {}).value), title: form.elements.title.value, body: form.elements.body.value })
            .then(function (d) { toast(d.message); });
      req.then(reload).catch(function (err) { toast(err.message); btn.disabled = false; });
    });
  }

  /* ------------------------------------------------------- account page */

  var SECTIONS = [
    { id: 'orders', label: 'My Orders' }, { id: 'wishlist', label: 'Wishlist' }, { id: 'addresses', label: 'Addresses' },
    { id: 'payments', label: 'Payment Methods' }, { id: 'rewards', label: 'My Rewards' }, { id: 'profile', label: 'Profile' },
    { id: 'settings', label: 'Settings' }
  ];

  function initPage() {
    var root = $('[data-account]'); if (!root) return;
    var hello = $('[data-acct-hello]'), lede = $('[data-acct-lede]');

    function render() {
      root.classList.toggle('acct--plain', !(state.ready && state.customer && state.customer.name));
      if (!state.ready) { root.innerHTML = '<div class="acct-loading">Loading your account…</div>'; return; }
      if (!state.customer) return renderSignedOut();
      if (!state.customer.name) return renderWelcome();
      var next = new URLSearchParams(location.search).get('next');
      if (next && /^\/[A-Za-z0-9._\/?=&%-]*$/.test(next) && next.indexOf('//') !== 0) { location.replace(next); return; }
      if (hello) hello.textContent = 'Hello, ' + state.customer.name.split(' ')[0];
      if (lede) lede.textContent = 'Signed in as ' + state.customer.email + '. Your orders, addresses and wishlist are saved to your account.';
      if (!$('.acct-nav', root)) {
        root.innerHTML = '<nav class="acct-nav" aria-label="Account sections">' +
          SECTIONS.map(function (s) { return '<a href="#' + s.id + '" data-sec="' + s.id + '">' + s.label + '</a>'; }).join('') +
          '</nav><div class="acct-body" data-acct-body></div>';
      }
      show();
    }

    /* signed out: sign in by code, or track an order */
    function renderSignedOut() {
      if (hello) hello.textContent = 'Sign in';
      if (lede) lede.textContent = 'Sign in to see your orders on any device, save addresses and keep a wishlist. New here? Signing in creates your account.';
      var guest = load(GUEST_ORDERS_KEY, []);
      root.innerHTML = '<div class="acct-split">' +
        '<section class="acct-box" id="signin"><h2>Sign in or create an account</h2>' +
          '<form data-signin-email class="mini-form"><label class="field-wrap"><span class="label">Email address</span><input class="field" name="email" type="email" autocomplete="email" required maxlength="120"></label>' +
          '<button class="btn btn--blue btn--block" type="submit">Send me a code</button>' +
          '<p class="form-note">We email you a 6-digit code. No password to remember.</p></form>' +
          '<form data-signin-code class="mini-form" hidden><p class="acct-note" data-code-note></p>' +
          '<label class="field-wrap"><span class="label">6-digit code</span><input class="field code-field" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>' +
          '<button class="btn btn--blue btn--block" type="submit">Sign in</button>' +
          '<button class="link-btn" type="button" data-code-back>Use a different email</button></form></section>' +
        '<section class="acct-box"><h2>Track an order</h2><p class="acct-note">No account? Use your order number and the ' + PHONE_LABEL.toLowerCase() + ' you ordered with.</p>' +
          '<form data-track class="mini-form"><label class="field-wrap"><span class="label">Order number</span><input class="field" name="ref" placeholder="XO-261128-ABCD" required pattern="[Xx][Oo]-[0-9]{6}-[A-Za-z0-9]{4}"></label>' +
          '<label class="field-wrap"><span class="label">' + PHONE_LABEL + '</span><input class="field" name="phone" ' + PHONE + ' required></label>' +
          '<button class="btn btn--line btn--block" type="submit">Track order</button></form>' +
          (guest.length ? '<p class="acct-note">Orders placed on this device:</p><div class="guest-orders">' + guest.map(function (g) {
            return '<button class="link-btn" type="button" data-track-ref="' + esc(g.ref) + '" data-track-phone="' + esc(g.phone) + '">' + esc(g.ref) + '</button>';
          }).join('') + '</div>' : '') +
        '</section></div><div data-tracked></div>';
      var emailForm = $('[data-signin-email]', root), codeForm = $('[data-signin-code]', root), email = '';
      emailForm.addEventListener('submit', function (e) {
        e.preventDefault(); if (!emailForm.reportValidity()) return;
        email = emailForm.elements.email.value.trim();
        var b = $('button', emailForm); b.disabled = true; b.textContent = 'Sending…';
        api('auth.php', { action: 'request', email: email }).then(function () {
          emailForm.hidden = true; codeForm.hidden = false;
          $('[data-code-note]', codeForm).textContent = 'We sent a code to ' + email + '. It works for 10 minutes. Check your spam folder if it is not there in a minute.';
          codeForm.elements.code.focus();
        }).catch(function (err) { toast(err.message); }).then(function () { b.disabled = false; b.textContent = 'Send me a code'; });
      });
      codeForm.addEventListener('submit', function (e) {
        e.preventDefault(); if (!codeForm.reportValidity()) return;
        var b = $('[type=submit]', codeForm); b.disabled = true;
        api('auth.php', { action: 'verify', email: email, code: codeForm.elements.code.value, device: device() }).then(function () {
          toast('You are signed in'); root.innerHTML = ''; return refresh();
        }).catch(function (err) { toast(err.message); b.disabled = false; });
      });
      $('[data-code-back]', root).addEventListener('click', function () { codeForm.hidden = true; emailForm.hidden = false; emailForm.elements.email.focus(); });
      var tracked = $('[data-tracked]', root);
      function track(ref, phone) {
        api('order-status.php?ref=' + encodeURIComponent(ref.toUpperCase()) + '&phone=' + encodeURIComponent(phone)).then(function (o) {
          tracked.innerHTML = '<div class="acct-box acct-tracked"><h2>Order ' + esc(o.ref) + '</h2>' + orderCard(o, phone) + '</div>';
          tracked.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }).catch(function (err) { toast(err.message); });
      }
      $('[data-track]', root).addEventListener('submit', function (e) {
        e.preventDefault(); var f = e.target; if (!f.reportValidity()) return;
        track(f.elements.ref.value.trim(), f.elements.phone.value.trim());
      });
      $$('[data-track-ref]', root).forEach(function (b) { b.addEventListener('click', function () { track(b.getAttribute('data-track-ref'), b.getAttribute('data-track-phone')); }); });
      wireOrders(tracked, function () { var c = $('[data-order]', tracked); if (c) track(c.getAttribute('data-order'), c.getAttribute('data-guest-phone')); });
      if (location.hash === '#signin') emailForm.elements.email.focus();
    }

    /* first sign in: ask for a name */
    function renderWelcome() {
      if (hello) hello.textContent = 'Welcome to Xomexo';
      if (lede) lede.textContent = 'Signed in as ' + state.customer.email + '.';
      root.innerHTML = '<section class="acct-box acct-box--narrow"><h2>Tell us your name</h2>' +
        '<form class="mini-form" data-welcome><label class="field-wrap"><span class="label">Full name</span><input class="field" name="name" autocomplete="name" required maxlength="80"></label>' +
        '<label class="field-wrap"><span class="label">' + PHONE_LABEL + ' (for delivery)</span><input class="field" name="phone" ' + PHONE + ' autocomplete="tel"></label>' +
        '<button class="btn btn--blue btn--block" type="submit">Continue</button></form></section>';
      var f = $('[data-welcome]', root); f.elements.name.focus();
      f.addEventListener('submit', function (e) {
        e.preventDefault(); if (!f.reportValidity()) return;
        api('account.php', { action: 'profile', name: f.elements.name.value, phone: f.elements.phone.value }).then(function (d) { root.innerHTML = ''; setState(d); }).catch(function (err) { toast(err.message); });
      });
    }

    /* signed in: one section at a time */
    function current() { var h = location.hash.slice(1); return SECTIONS.some(function (s) { return s.id === h; }) ? h : 'orders'; }
    function show() {
      var sec = current(), body = $('[data-acct-body]', root); if (!body) return;
      $$('[data-sec]', root).forEach(function (a) {
        if (a.getAttribute('data-sec') !== sec) { a.removeAttribute('aria-current'); return; }
        a.setAttribute('aria-current', 'page');
        var nav = a.parentNode;
        if (nav.scrollWidth > nav.clientWidth) nav.scrollLeft = a.offsetLeft - (nav.clientWidth - a.offsetWidth) / 2;
      });
      SHOW[sec](body);
    }
    window.addEventListener('hashchange', function () { if (state.customer && state.customer.name) show(); });

    var SHOW = {
      orders: function (body) {
        body.innerHTML = '<h2>My Orders</h2><div class="acct-loading">Loading your orders…</div>';
        api('orders.php').then(function (d) {
          body.innerHTML = '<h2>My Orders</h2>' + (d.orders.length
            ? '<p class="acct-note">Every order on your account, from any device, with the latest update from us.</p>' + d.orders.map(function (o) { return orderCard(o); }).join('')
            : '<div class="acct-empty"><p><strong>No orders yet.</strong></p><p>When you place an order, it shows up here with its status and tracking.</p><a class="btn btn--blue btn--sm" href="/products.html">Start shopping</a></div>');
        }).catch(function (err) { body.innerHTML = '<h2>My Orders</h2><p class="acct-note">' + esc(err.message) + '</p>'; });
      },

      wishlist: function (body) {
        var items = state.wishlist.map(product).filter(Boolean);
        body.innerHTML = '<h2>Wishlist</h2>' + (items.length
          ? '<div class="wish-grid">' + items.map(function (p) {
              return '<div class="wish-item"><a href="/product.html?id=' + esc(p.id) + '"><img src="/' + esc(p.img) + '" alt="" style="object-position:' + esc(p.imgPos) + '"><span>' + esc(p.name) + '</span></a>' +
                (p.inStock ? (p.options && p.options.length ? '<a class="btn btn--sun btn--sm" href="/product.html?id=' + esc(p.id) + '">Choose options</a>' : '<button class="btn btn--sun btn--sm" type="button" data-wish-add="' + esc(p.id) + '">Add to list</button>') : '<span class="acct-note">Out of stock</span>') +
                '<button class="link-btn" type="button" data-wish-remove="' + esc(p.id) + '">Remove</button></div>';
            }).join('') + '</div>'
          : '<div class="acct-empty"><p><strong>Your wishlist is empty.</strong></p><p>Tap the heart on any product to save it for later.</p><a class="btn btn--blue btn--sm" href="/products.html">Browse products</a></div>');
      },

      addresses: function (body) {
        body.innerHTML = '<h2>Addresses</h2><div class="addr-grid">' +
          '<button class="addr-card addr-card--add" type="button" data-addr-edit=""><span class="plus">+</span>Add address</button>' +
          state.addresses.map(function (x) {
            return '<div class="addr-card">' + (x.is_default ? '<span class="addr-default">Default</span>' : '') +
              '<p><b>' + esc(x.name) + '</b> <span class="addr-kind">' + esc(x.kind) + '</span></p><p>' + esc(addrLine(x)) + '</p><p>' + PHONE_LABEL.replace(' number', '') + ': ' + esc(x.phone) + '</p>' +
              '<div class="addr-actions"><button type="button" data-addr-edit="' + x.id + '">Edit</button><button type="button" data-addr-remove="' + x.id + '">Remove</button>' +
              (x.is_default ? '' : '<button type="button" data-addr-default="' + x.id + '">Set as default</button>') + '</div></div>';
          }).join('') + '</div>';
      },

      payments: function (body) {
        var cur = state.customer.payment;
        body.innerHTML = '<h2>Payment Methods</h2><p class="acct-note">Choose how you would like to pay. It is filled in for you at checkout, and you pay only after we confirm your order.</p>' +
          '<form class="pay-list" data-pay-form>' + PAYMENTS.map(function (p) {
            return '<label class="pay-opt"><input type="radio" name="payment" value="' + p.id + '"' + (cur === p.id ? ' checked' : '') + '><span><b>' + p.label + '</b><small>' + p.note + '</small></span></label>';
          }).join('') + '</form><p class="acct-safe">We never ask for card numbers' + (INDIA ? ', UPI PINs' : '') + ' or bank passwords on this website.</p>';
      },

      rewards: function (body) {
        var rw = window.XOMEXO_REWARDS ? window.XOMEXO_REWARDS() : [];
        body.innerHTML = '<h2>My Rewards</h2>' + (rw.length
          ? '<p class="acct-note">One reward is added to your next order automatically. Codes are checked when we confirm the order.</p><div class="reward-list">' + rw.map(function (r) {
              return '<div class="reward-row"><div><b>' + esc(r.label) + '</b><small>' + esc(r.source) + ' &middot; valid till ' + esc(r.until) + '</small></div><span class="code">' + esc(r.code) + '</span></div>';
            }).join('') + '</div>'
          : '<div class="acct-empty"><p><strong>No rewards right now.</strong></p><p>Spin the wheel once a day, and get a scratch card when you place an order.</p>' + (store('spin_enabled') === '1' ? '<button class="btn btn--blue btn--sm" type="button" data-open-spin>Spin &amp; Win</button>' : '') + '</div>');
      },

      profile: function (body) {
        var c = state.customer;
        body.innerHTML = '<h2>Profile</h2><form class="form-grid acct-form" data-profile-form>' +
          '<div class="field-wrap"><label for="pf-name">Full name</label><input class="field" id="pf-name" name="name" autocomplete="name" value="' + esc(c.name) + '" required maxlength="80"></div>' +
          '<div class="field-wrap"><label for="pf-phone">' + PHONE_LABEL + '</label><input class="field" id="pf-phone" name="phone" ' + PHONE + ' autocomplete="tel" value="' + esc(c.phone) + '"></div>' +
          '<div class="field-wrap field-wrap--full"><label>Email</label><input class="field" value="' + esc(c.email) + '" disabled><small class="form-note">You sign in with this email. To change it, write to ' + esc(store('support_email')) + '.</small></div>' +
          '<label class="check field-wrap--full"><input type="checkbox" name="emailUpdates"' + (c.emailUpdates ? ' checked' : '') + '> Email me order confirmations and updates</label>' +
          '<div class="field-wrap--full"><button class="btn btn--blue" type="submit">Save changes</button></div></form>';
      },

      settings: function (body) {
        body.innerHTML = '<h2>Settings</h2>' +
          '<div class="setting"><div><b>Sign out</b><p>Sign out of your account on this device.</p></div><button class="btn btn--line btn--sm" type="button" data-signout>Sign out</button></div>' +
          '<div class="setting"><div><b>Your data</b><p>We keep your name, email, phone number, addresses, wishlist and orders to deliver to you. See our <a class="link" href="/privacy.html">Privacy Policy</a>.</p></div></div>' +
          '<div class="setting"><div><b>Delete my account</b><p>Deletes your account, saved addresses and wishlist. Orders you have placed stay on our records for tax and accounts, but are no longer linked to you. This cannot be undone.</p></div>' +
          '<button class="btn btn--line btn--sm" type="button" data-delete-account>Delete account</button></div>';
      }
    };

    function editAddress(id) {
      var body = $('[data-acct-body]', root), x = state.addresses.filter(function (y) { return String(y.id) === String(id); })[0];
      body.innerHTML = '<h2>' + (x ? 'Edit address' : 'Add a new address') + '</h2><form data-addr-form>' +
        addressFields(x || { name: state.customer.name, phone: state.customer.phone }, 'ad') +
        '<label class="check"><input type="checkbox" name="makeDefault"' + (!x || x.is_default ? ' checked' : '') + '> Make this my default address</label>' +
        '<div class="form-actions"><button class="btn btn--blue" type="submit">Save address</button><a class="btn btn--line" href="#addresses" data-addr-cancel>Cancel</a></div></form>';
      var form = $('[data-addr-form]', body);
      form.addEventListener('submit', function (e) {
        e.preventDefault(); if (!form.reportValidity()) return;
        api('account.php', { action: 'address-save', address: readAddress(form, x ? x.id : null), makeDefault: form.elements.makeDefault.checked })
          .then(function (d) { form.remove(); setState(d); toast('Address saved'); show(); }).catch(function (err) { toast(err.message); });
      });
      $('#ad-name', body).focus();
    }

    root.addEventListener('click', function (e) {
      var t;
      if ((t = e.target.closest('[data-addr-edit]'))) { editAddress(t.getAttribute('data-addr-edit')); return; }
      if (e.target.closest('[data-addr-cancel]')) { e.preventDefault(); show(); return; }
      if ((t = e.target.closest('[data-addr-remove]'))) {
        if (confirm('Remove this address?')) api('account.php', { action: 'address-delete', id: Number(t.getAttribute('data-addr-remove')) }).then(function (d) { setState(d); toast('Address removed'); show(); }).catch(function (err) { toast(err.message); });
        return;
      }
      if ((t = e.target.closest('[data-addr-default]'))) { api('account.php', { action: 'address-default', id: Number(t.getAttribute('data-addr-default')) }).then(function (d) { setState(d); toast('Default address updated'); show(); }); return; }
      if ((t = e.target.closest('[data-wish-remove]'))) { toggleWish(t.getAttribute('data-wish-remove')); return; }
      if ((t = e.target.closest('[data-wish-add]'))) { if (window.XOMEXO) window.XOMEXO.add(t.getAttribute('data-wish-add'), 1); return; }
      if (e.target.closest('[data-signout]')) { api('auth.php', { action: 'logout' }).then(function () { toast('You are signed out'); history.replaceState(null, '', location.pathname); root.innerHTML = ''; refresh(); }); return; }
      if (e.target.closest('[data-delete-account]')) {
        if (!confirm('Delete your account, addresses and wishlist? This cannot be undone.')) return;
        api('account.php', { action: 'delete-account' }).then(function () { toast('Your account has been deleted'); history.replaceState(null, '', location.pathname); root.innerHTML = ''; refresh(); }).catch(function (err) { toast(err.message); });
      }
    });
    root.addEventListener('change', function (e) {
      if (e.target.closest('[data-pay-form]')) api('account.php', { action: 'payment', payment: e.target.value }).then(function (d) { setState(d); toast('Payment method saved'); }).catch(function (err) { toast(err.message); });
    });
    root.addEventListener('submit', function (e) {
      var form = e.target.closest('[data-profile-form]'); if (!form) return;
      e.preventDefault(); if (!form.reportValidity()) return;
      api('account.php', { action: 'profile', name: form.elements.name.value, phone: form.elements.phone.value, emailUpdates: form.elements.emailUpdates.checked })
        .then(function (d) { setState(d); toast('Profile saved'); }).catch(function (err) { toast(err.message); });
    });
    wireOrders(root, function () { if (current() === 'orders') show(); });

    // repaint when sign-in state or wishlist changes; never wipe a form the customer is typing in
    document.addEventListener('xo:account', function () {
      if (!state.customer || !state.customer.name || !$('[data-acct-body]', root)) { if (!$('form[data-signin-code]:not([hidden])', root)) render(); return; }
      if (['wishlist', 'addresses', 'payments'].indexOf(current()) > -1 && !$('form[data-addr-form]', root)) show();
    });
    document.addEventListener('xo:rewards', function () { if (current() === 'rewards' && $('[data-acct-body]', root)) show(); });
    render();
  }

  document.addEventListener('DOMContentLoaded', function () {
    try { ['xomexo.account.v1', 'xomexo.orders.v1'].forEach(function (k) { localStorage.removeItem(k); }); } catch (e) {} // the old browser-only account
    device();
    initPage();
    refresh();
  });
})();
