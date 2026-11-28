/* Xomexo — My Account: profile, saved addresses, payment preference, order
   history, rewards, and the delivery details used at checkout.

   There is no server and no login. Everything here is stored in the
   customer's own browser (localStorage) so they don't have to type it again,
   and nothing reaches us until they send an order. The account page says so.

   Payment is a preference, not a stored card: this site never asks for card
   numbers, UPI PINs or bank details. Payment happens after the customer
   accepts our quote. */
(function () {
  'use strict';

  var KEY = 'xomexo.account.v1';
  var ORDERS_KEY = 'xomexo.orders.v1';

  var STATES = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh',
    'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh',
    'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra',
    'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu',
    'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];

  // Each of these is a promise about how the business takes payment.
  var PAYMENTS = [
    { id: 'cod',  label: 'Cash on Delivery',    note: 'Pay in cash when your parcel arrives.' },
    { id: 'upi',  label: 'UPI',                 note: 'We send a UPI payment request with your quote. Pay from any UPI app.' },
    { id: 'link', label: 'Card or Net Banking', note: 'We send a secure payment link with your quote.' }
  ];

  var PHONE = 'inputmode="numeric" pattern="[6-9][0-9]{9}" maxlength="10" title="A 10-digit Indian mobile number"';
  var PIN = 'inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" title="A 6-digit Indian pincode"';

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function load(k, f) { try { var v = JSON.parse(localStorage.getItem(k)); return v == null ? f : v; } catch (e) { return f; } }
  function save(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } }
  function toast(m) { if (window.XOMEXO) window.XOMEXO.toast(m); }
  function uid() { return Math.random().toString(36).slice(2, 9); }
  function pad(n) { return String(n).padStart(2, '0'); }

  /* ------------------------------------------------------------ storage */

  function acct() {
    var a = load(KEY, {}) || {};
    a.profile = a.profile || {};
    a.addresses = a.addresses || [];
    a.payment = a.payment || 'cod';
    return a;
  }
  function setAcct(a) { save(KEY, a); paintHeader(); }

  function saveAddress(addr, makeDefault) {
    var a = acct();
    if (addr.id && a.addresses.some(function (x) { return x.id === addr.id; })) {
      a.addresses = a.addresses.map(function (x) { return x.id === addr.id ? addr : x; });
    } else { addr.id = uid(); a.addresses.push(addr); }
    if (makeDefault || !a.defaultId || a.addresses.length === 1) a.defaultId = addr.id;
    // the first address also fills an empty profile
    if (!a.profile.name) a.profile.name = addr.name;
    if (!a.profile.phone) a.profile.phone = addr.phone;
    setAcct(a);
    return addr;
  }
  function removeAddress(id) {
    var a = acct();
    a.addresses = a.addresses.filter(function (x) { return x.id !== id; });
    if (a.defaultId === id) a.defaultId = a.addresses[0] ? a.addresses[0].id : null;
    setAcct(a);
  }
  function defaultAddress() {
    var a = acct();
    return a.addresses.filter(function (x) { return x.id === a.defaultId; })[0] || a.addresses[0] || null;
  }
  function addrLine(x) {
    return [x.line, x.landmark ? 'near ' + x.landmark : '', x.city, (x.state || '') + ' ' + x.pincode].filter(function (s) { return String(s).trim(); }).join(', ');
  }
  function paymentLabel(id) { return (PAYMENTS.filter(function (p) { return p.id === id; })[0] || PAYMENTS[0]).label; }

  function orders() { return load(ORDERS_KEY, []); }
  function recordOrder(o) { var list = orders(); list.unshift(o); save(ORDERS_KEY, list.slice(0, 50)); }
  function newRef() {
    var d = new Date(), a = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789', s = '';
    for (var i = 0; i < 4; i++) s += a[Math.floor(Math.random() * a.length)];
    return 'XO-' + String(d.getFullYear()).slice(2) + pad(d.getMonth() + 1) + pad(d.getDate()) + '-' + s;
  }

  /* ---------------------------------------------------- address form */

  // Field names are fixed so readAddress() can read them from any container.
  function addressFields(v, prefix) {
    v = v || {}; prefix = prefix || 'ad';
    function f(name, label, attrs, full, value) {
      return '<div class="field-wrap' + (full ? ' field-wrap--full' : '') + '"><label for="' + prefix + '-' + name + '">' + label + '</label>' +
        '<input class="field" id="' + prefix + '-' + name + '" name="' + name + '" value="' + esc(value) + '" ' + attrs + '></div>';
    }
    return '<div class="form-grid addr-fields">' +
      f('name', 'Full name', 'autocomplete="name" required', false, v.name) +
      f('phone', 'Mobile number', PHONE + ' autocomplete="tel-national" required', false, v.phone) +
      f('line', 'Flat, house no., building, street', 'autocomplete="address-line1" required', true, v.line) +
      f('landmark', 'Landmark (optional)', 'autocomplete="address-line2"', true, v.landmark) +
      f('pincode', 'Pincode', PIN + ' autocomplete="postal-code" required', false, v.pincode) +
      f('city', 'Town or city', 'autocomplete="address-level2" required', false, v.city) +
      '<div class="field-wrap"><label for="' + prefix + '-state">State</label><select class="field" id="' + prefix + '-state" name="state" autocomplete="address-level1" required>' +
        '<option value="">Select</option>' + STATES.map(function (s) { return '<option' + (s === v.state ? ' selected' : '') + '>' + s + '</option>'; }).join('') + '</select></div>' +
      '<div class="field-wrap"><span class="label">Address type</span><div class="kind">' +
        ['Home', 'Work'].map(function (k) { return '<label><input type="radio" name="kind" value="' + k + '"' + ((v.kind || 'Home') === k ? ' checked' : '') + '> ' + k + '</label>'; }).join('') +
      '</div></div>' +
    '</div>';
  }
  function readAddress(root, id) {
    function val(n) { var el = root.querySelector('[name="' + n + '"]'); return el ? el.value.trim() : ''; }
    var kind = root.querySelector('[name="kind"]:checked');
    return { id: id || null, name: val('name'), phone: val('phone'), line: val('line'), landmark: val('landmark'),
      pincode: val('pincode'), city: val('city'), state: val('state'), kind: kind ? kind.value : 'Home' };
  }

  window.XOMEXO_ACCOUNT = {
    PAYMENTS: PAYMENTS, acct: acct, setAcct: setAcct, addressFields: addressFields, readAddress: readAddress,
    saveAddress: saveAddress, defaultAddress: defaultAddress, addrLine: addrLine, paymentLabel: paymentLabel,
    orders: orders, recordOrder: recordOrder, newRef: newRef, esc: esc
  };

  /* ------------------------------------------------------ header label */

  function paintHeader() {
    var name = (acct().profile.name || '').split(' ')[0];
    $$('[data-acct-label]').forEach(function (el) { el.textContent = name ? 'Hi, ' + name : 'Account'; });
  }

  /* ------------------------------------------------------- account page */

  var SECTIONS = [
    { id: 'orders',    label: 'My Orders' },
    { id: 'addresses', label: 'Addresses' },
    { id: 'payments',  label: 'Payment Methods' },
    { id: 'profile',   label: 'Profile' },
    { id: 'rewards',   label: 'My Rewards' },
    { id: 'settings',  label: 'Settings' }
  ];

  function product(id) { return (window.XOMEXO_PRODUCTS || []).filter(function (p) { return p.id === id; })[0]; }
  function niceDate(iso) { return new Date(iso).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }); }

  function initPage() {
    var root = $('[data-account]'); if (!root) return;
    root.innerHTML = '<nav class="acct-nav" aria-label="Account sections">' +
      SECTIONS.map(function (s) { return '<a href="#' + s.id + '" data-sec="' + s.id + '">' + s.label + '</a>'; }).join('') +
      '</nav><div class="acct-body" data-acct-body></div>';
    var body = $('[data-acct-body]', root);

    function current() { var h = location.hash.slice(1); return SECTIONS.some(function (s) { return s.id === h; }) ? h : 'orders'; }
    function show() {
      var sec = current();
      $$('[data-sec]', root).forEach(function (a) {
        if (a.getAttribute('data-sec') !== sec) { a.removeAttribute('aria-current'); return; }
        a.setAttribute('aria-current', 'page');
        var nav = a.parentNode; // on phones the tabs scroll sideways; keep the active one in view
        if (nav.scrollWidth > nav.clientWidth) nav.scrollLeft = a.offsetLeft - (nav.clientWidth - a.offsetWidth) / 2;
      });
      body.innerHTML = RENDER[sec]();
      if (sec === 'orders') loadStatuses(body);
      var hello = $('[data-acct-hello]'), name = acct().profile.name;
      if (hello) hello.textContent = name ? 'Hello, ' + name.split(' ')[0] : 'My Account';
    }
    window.addEventListener('hashchange', show);

    var RENDER = {
      orders: function () {
        var list = orders();
        if (!list.length) return '<h2>My Orders</h2><div class="acct-empty"><p><strong>No orders yet.</strong></p><p>When you place an order, it shows up here so you can see it again or order the same things.</p><a class="btn btn--blue btn--sm" href="products.html">Start shopping</a></div>';
        return '<h2>My Orders</h2><p class="acct-note">Orders placed from this browser, with the latest update from us.</p>' +
          list.map(function (o) {
            var items = o.items.map(function (l) { var p = product(l.id); return p ? { p: p, qty: l.qty } : null; }).filter(Boolean);
            return '<article class="order">' +
              '<header class="order-head"><div><span>Order sent</span><b>' + niceDate(o.date) + '</b></div>' +
                '<div><span>Payment</span><b>' + esc(paymentLabel(o.payment)) + '</b></div>' +
                (o.address ? '<div><span>Deliver to</span><b>' + esc(o.address.name) + ', ' + esc(o.address.pincode) + '</b></div>' : '') +
                '<div class="order-ref"><span>Order no.</span><b>' + esc(o.ref) + '</b></div></header>' +
              '<div class="order-status" data-status-ref="' + esc(o.ref) + '" data-status-phone="' + esc(o.address ? o.address.phone : '') + '"></div>' +
              '<div class="order-items">' + items.map(function (x) {
                return '<a href="product.html?id=' + x.p.id + '"><img src="' + x.p.img + '" alt="" style="object-position:' + x.p.imgPos + '"><span>' + esc(x.p.name) + '<small>Qty ' + x.qty + '</small></span></a>';
              }).join('') + '</div>' +
              '<div class="order-actions"><button class="btn btn--sun btn--sm" type="button" data-reorder="' + esc(o.ref) + '">Order again</button>' +
                '<a class="btn btn--line btn--sm" href="mailto:hello@xomexo.com?subject=' + encodeURIComponent('About my order ' + o.ref) + '">Ask about this order</a></div>' +
            '</article>';
          }).join('');
      },

      addresses: function () {
        var a = acct();
        return '<h2>Addresses</h2><div class="addr-grid">' +
          '<button class="addr-card addr-card--add" type="button" data-addr-edit=""><span class="plus">+</span>Add address</button>' +
          a.addresses.map(function (x) {
            var def = x.id === a.defaultId;
            return '<div class="addr-card">' + (def ? '<span class="addr-default">Default</span>' : '') +
              '<p><b>' + esc(x.name) + '</b> <span class="addr-kind">' + esc(x.kind || 'Home') + '</span></p>' +
              '<p>' + esc(addrLine(x)) + '</p><p>Mobile: ' + esc(x.phone) + '</p>' +
              '<div class="addr-actions"><button type="button" data-addr-edit="' + x.id + '">Edit</button>' +
                '<button type="button" data-addr-remove="' + x.id + '">Remove</button>' +
                (def ? '' : '<button type="button" data-addr-default="' + x.id + '">Set as default</button>') + '</div></div>';
          }).join('') + '</div>';
      },

      payments: function () {
        var a = acct();
        return '<h2>Payment Methods</h2><p class="acct-note">Choose how you would like to pay. We add it to every order you place, and you pay only after you accept our quote.</p>' +
          '<form class="pay-list" data-pay-form>' + PAYMENTS.map(function (p) {
            return '<label class="pay-opt"><input type="radio" name="payment" value="' + p.id + '"' + (a.payment === p.id ? ' checked' : '') + '>' +
              '<span><b>' + p.label + '</b><small>' + p.note + '</small></span></label>';
          }).join('') + '</form>' +
          '<p class="acct-safe">We never ask for card numbers, UPI PINs or bank passwords on this website.</p>';
      },

      profile: function () {
        var p = acct().profile;
        return '<h2>Profile</h2><form class="form-grid acct-form" data-profile-form>' +
          '<div class="field-wrap"><label for="pf-name">Full name</label><input class="field" id="pf-name" name="name" autocomplete="name" value="' + esc(p.name) + '" required></div>' +
          '<div class="field-wrap"><label for="pf-phone">Mobile number</label><input class="field" id="pf-phone" name="phone" ' + PHONE + ' autocomplete="tel-national" value="' + esc(p.phone) + '" required></div>' +
          '<div class="field-wrap field-wrap--full"><label for="pf-email">Email (optional)</label><input class="field" id="pf-email" name="email" type="email" autocomplete="email" value="' + esc(p.email) + '"></div>' +
          '<div class="field-wrap--full"><button class="btn btn--blue" type="submit">Save changes</button></div></form>';
      },

      rewards: function () {
        var rw = window.XOMEXO_REWARDS ? window.XOMEXO_REWARDS() : [];
        if (!rw.length) return '<h2>My Rewards</h2><div class="acct-empty"><p><strong>No rewards right now.</strong></p><p>Spin the wheel once a day, and get a scratch card every time you place an order.</p><button class="btn btn--blue btn--sm" type="button" data-open-spin>Spin &amp; Win</button></div>';
        return '<h2>My Rewards</h2><p class="acct-note">Your codes are added to the next order you place. We apply one reward per order.</p><div class="reward-list">' +
          rw.map(function (r) {
            var until = new Date(new Date(r.date + 'T00:00:00').getTime() + (r.days || 7) * 864e5 - 1);
            return '<div class="reward-row"><div><b>' + esc(r.label) + '</b><small>' + esc(r.source || 'Reward') + ' &middot; valid till ' + niceDate(until.toISOString()) + '</small></div><span class="code">' + esc(r.code) + '</span></div>';
          }).join('') + '</div>';
      },

      settings: function () {
        return '<h2>Settings</h2>' +
          '<div class="setting"><div><b>Where your details are kept</b><p>Your profile, addresses, orders and rewards are saved in this browser on this device only. They reach us only inside an order you place.</p></div></div>' +
          '<div class="setting"><div><b>Clear my data</b><p>Removes your profile, addresses, order history, list and rewards from this browser. This cannot be undone.</p></div>' +
          '<button class="btn btn--line btn--sm" type="button" data-clear-all>Clear my data</button></div>';
      }
    };

    // ask the server where each order is; orders it does not know stay quiet
    function loadStatuses(scope) {
      $$('[data-status-ref]', scope).forEach(function (el) {
        var ref = el.getAttribute('data-status-ref'), phone = el.getAttribute('data-status-phone');
        if (!phone) return;
        fetch('/api/order-status.php?ref=' + encodeURIComponent(ref) + '&phone=' + encodeURIComponent(phone))
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (d) {
            if (!d) return;
            var last = d.events[d.events.length - 1] || {};
            el.innerHTML = '<span class="status status--' + esc(d.status) + '">' + esc(d.label) + '</span>' +
              (last.note ? '<span class="status-note">' + esc(last.note) + '</span>' : '') + '<small>' + esc(last.at || '') + '</small>';
          }).catch(function () {});
      });
    }

    // address editor replaces the grid while open
    function editAddress(id) {
      var a = acct(), x = a.addresses.filter(function (y) { return y.id === id; })[0];
      body.innerHTML = '<h2>' + (x ? 'Edit address' : 'Add a new address') + '</h2>' +
        '<form data-addr-form>' + addressFields(x || { name: a.profile.name, phone: a.profile.phone }, 'ad') +
        '<label class="check"><input type="checkbox" name="makeDefault"' + (!x || x.id === a.defaultId ? ' checked' : '') + '> Make this my default address</label>' +
        '<div class="form-actions"><button class="btn btn--blue" type="submit">Save address</button><a class="btn btn--line" href="#addresses" data-addr-cancel>Cancel</a></div></form>';
      var form = $('[data-addr-form]', body);
      form.addEventListener('submit', function (e) {
        e.preventDefault(); if (!form.reportValidity()) return;
        saveAddress(readAddress(form, x ? x.id : null), form.elements.makeDefault.checked);
        toast('Address saved'); show();
      });
      $('#ad-name', body).focus();
    }

    root.addEventListener('click', function (e) {
      var t;
      if ((t = e.target.closest('[data-addr-edit]'))) { editAddress(t.getAttribute('data-addr-edit')); return; }
      if (e.target.closest('[data-addr-cancel]')) { e.preventDefault(); show(); return; }
      if ((t = e.target.closest('[data-addr-remove]'))) { if (confirm('Remove this address?')) { removeAddress(t.getAttribute('data-addr-remove')); toast('Address removed'); show(); } return; }
      if ((t = e.target.closest('[data-addr-default]'))) { var a = acct(); a.defaultId = t.getAttribute('data-addr-default'); setAcct(a); toast('Default address updated'); show(); return; }
      if ((t = e.target.closest('[data-reorder]'))) {
        var o = orders().filter(function (x) { return x.ref === t.getAttribute('data-reorder'); })[0];
        if (o && window.XOMEXO) { o.items.forEach(function (l) { if (product(l.id)) window.XOMEXO.add(l.id, l.qty, true); }); window.XOMEXO.openList(); }
        return;
      }
      if (e.target.closest('[data-clear-all]')) {
        if (!confirm('Clear your profile, addresses, orders, list and rewards from this browser? This cannot be undone.')) return;
        try { Object.keys(localStorage).filter(function (k) { return k.indexOf('xomexo.') === 0; }).forEach(function (k) { localStorage.removeItem(k); }); } catch (err) {}
        if (window.XOMEXO) window.XOMEXO.repaint();
        paintHeader(); toast('Your data has been cleared'); show();
      }
    });
    root.addEventListener('change', function (e) {
      if (e.target.closest('[data-pay-form]')) { var a = acct(); a.payment = e.target.value; setAcct(a); toast('Payment method saved'); }
    });
    root.addEventListener('submit', function (e) {
      var form = e.target.closest('[data-profile-form]'); if (!form) return;
      e.preventDefault(); if (!form.reportValidity()) return;
      var a = acct();
      a.profile = { name: form.elements.name.value.trim(), phone: form.elements.phone.value.trim(), email: form.elements.email.value.trim() };
      setAcct(a); toast('Profile saved'); show();
    });
    show();
  }

  document.addEventListener('DOMContentLoaded', function () { paintHeader(); initPage(); });
})();
