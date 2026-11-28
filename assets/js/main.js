/* Xomexo — front-end behaviour. No framework, no build step.

   There are deliberately no prices. Customers build a list and place an
   order (POST /api/order.php); we call or WhatsApp them with the price and
   delivery date. If the server cannot be reached, the order opens in their
   email app instead. The contact and bulk forms are still mailto links. */
(function () {
  'use strict';

  var PRODUCTS = window.XOMEXO_PRODUCTS || [];
  var CATS = window.XOMEXO_CATEGORIES || [];
  var LIST_KEY = 'xomexo.list.v1';
  var INBOX = 'hello@xomexo.com';

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function byId(id) { return PRODUCTS.filter(function (p) { return p.id === id; })[0] || null; }
  function cat(id) { return CATS.filter(function (c) { return c.id === id; })[0] || { id: id, name: id, tint: '#f4f5f9' }; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function mailto(subject, body) {
    return 'mailto:' + INBOX + '?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(body.replace(/\n/g, '\r\n'));
  }
  // prizes from the spin wheel and scratch card, kept by fun.js
  function rewards() { return window.XOMEXO_REWARDS ? window.XOMEXO_REWARDS() : []; }
  // "Xomexo Checked": what is inspected before dispatch, per category. Each
  // line is a promise to the customer; the business has to actually do it.
  var QC = {
    kitchen: ['Food-safe material', 'No chips, cracks or leaks', 'Lids and seals tested', 'Packed to survive the journey'],
    home:    ['Stitching and finish inspected', 'Colour matches the photo', 'Size measured', 'Packed to survive the journey'],
    beauty:  ['Material and bristles checked', 'Sealed and hygienic', 'Size checked', 'Packed safely'],
    desk:    ['Paper and binding checked', 'Writes smoothly', 'Size measured', 'Packed flat'],
    fashion: ['Stitching and zips checked', 'Material checked', 'Size measured', 'Packed safely'],
    kids:    ['Child-safe materials', 'No loose or sharp parts', 'Stitching checked', 'Packed safely']
  };
  /* ----------------------------------------------------------------- list */

  function readList() {
    try { return (JSON.parse(localStorage.getItem(LIST_KEY)) || []).filter(function (l) { return byId(l.id); }); }
    catch (e) { return []; }
  }
  function writeList(lines) {
    try { localStorage.setItem(LIST_KEY, JSON.stringify(lines)); } catch (e) { /* private mode */ }
    paintList(lines);
  }
  function addToList(id, qty, quiet) {
    var p = byId(id); if (!p) return;
    var lines = readList(), hit = lines.filter(function (l) { return l.id === id; })[0];
    if (hit) hit.qty += qty || 1; else lines.push({ id: id, qty: qty || 1 });
    writeList(lines);
    if (!quiet) toast(p.name + ' added to your list');
    var c = $('[data-list-count]');
    if (c) { c.classList.remove('bump'); void c.offsetWidth; c.classList.add('bump'); }
  }
  function setQty(id, delta) {
    var lines = readList();
    lines.forEach(function (l) { if (l.id === id) l.qty += delta; });
    writeList(lines.filter(function (l) { return l.qty > 0; }));
  }
  function removeLine(id) { writeList(readList().filter(function (l) { return l.id !== id; })); }

  function paintList(lines) {
    lines = lines || readList();
    var count = lines.reduce(function (n, l) { return n + l.qty; }, 0);
    $$('[data-list-count]').forEach(function (el) { el.textContent = count; el.hidden = !count; });

    // reflect state on every add button on the page
    $$('[data-add]').forEach(function (b) {
      var inList = lines.some(function (l) { return l.id === b.getAttribute('data-add'); });
      if (b.hasAttribute('data-add-quiet')) return;
      b.classList.toggle('is-added', inList);
      b.textContent = inList ? 'In your list' : 'Add to list';
    });

    var body = $('[data-list-body]'), form = $('[data-list-form]');
    if (!body) return;
    var rw = rewards();
    var rewardsHTML = rw.length ? '<div class="list-rewards"><p class="list-rewards-title">Your rewards</p>' +
      rw.map(function (r) {
        return '<div class="reward"><div><strong>' + esc(r.label) + '</strong>' +
          '<small>' + esc(r.source || 'Reward') + (r.note ? ', for your ' + esc(r.note) : '') + ' &middot; Code ' + esc(r.code) + '</small></div>' +
          '<button type="button" class="line-remove" data-remove-reward="' + esc(r.code) + '">Remove</button></div>';
      }).join('') + '</div>' : '';
    if (!lines.length) {
      body.innerHTML = rewardsHTML + '<div class="list-empty"><p><strong>Your list is empty.</strong></p>' +
        '<p>' + (rw.length ? 'Add some products and your reward is applied when we confirm your order.' : 'Add anything you like and order everything in one go.') + '</p>' +
        '<a class="btn btn--blue btn--sm" href="products.html">Browse products</a></div>';
      if (form) form.hidden = true;
      return;
    }
    if (form) form.hidden = false;
    body.innerHTML = rewardsHTML + lines.map(function (l) {
      var p = byId(l.id);
      return '<div class="line">' +
        '<img src="' + p.img + '" alt="" style="object-position:' + p.imgPos + '">' +
        '<div><h4>' + esc(p.name) + '</h4>' +
          '<span class="line-qty"><button type="button" data-qty-dec="' + p.id + '" aria-label="One fewer">−</button>' +
          '<span>' + l.qty + '</span>' +
          '<button type="button" data-qty-inc="' + p.id + '" aria-label="One more">+</button></span></div>' +
        '<button type="button" class="line-remove" data-remove="' + p.id + '">Remove</button>' +
        '</div>';
    }).join('');
  }

  function listAsText(lines, order) {
    var A = window.XOMEXO_ACCOUNT;
    var text = 'Hello Xomexo,\n\n' + (order ? 'Order request ' + order.ref + '\n\n' : '') +
      'Please send me a quote and delivery time for:\n\n' +
      lines.map(function (l, i) {
        var p = byId(l.id);
        return (i + 1) + '. ' + p.name + '  x ' + l.qty + '\n   ' + location.origin + '/product.html?id=' + p.id;
      }).join('\n') + '\n';
    var rw = rewards();
    if (rw.length) text += '\nRewards to apply (one per order):\n' +
      rw.map(function (r) { return '- ' + r.label + ' (code ' + r.code + ')'; }).join('\n') + '\n';
    if (order && order.address) {
      var a = order.address;
      text += '\nDeliver to:\n' + a.name + '\n' + a.line + (a.landmark ? ', near ' + a.landmark : '') + '\n' +
        a.city + ', ' + a.state + ' - ' + a.pincode + '\nMobile: ' + a.phone + '\n';
    }
    if (order && A) text += '\nPayment: ' + A.paymentLabel(order.payment) + '\n';
    return text + '\nThank you';
  }

  /* ------------------------------------------------------------- checkout */

  // Delivery address and payment, inside the list drawer. Saved addresses come
  // from My Account (account.js); a new address can be saved there as it is used.
  function paintCheckout() {
    var host = $('[data-checkout]'), A = window.XOMEXO_ACCOUNT; if (!host || !A) return;
    var acct = A.acct(), def = A.defaultAddress();
    var addrs = acct.addresses.map(function (x) {
      return '<label class="co-addr"><input type="radio" name="addr" value="' + x.id + '"' + (def && def.id === x.id ? ' checked' : '') + '>' +
        '<span><b>' + esc(x.name) + '</b> ' + esc(A.addrLine(x)) + '<small>Mobile: ' + esc(x.phone) + '</small></span></label>';
    }).join('');
    host.innerHTML = '<p class="co-title">Delivery address</p>' +
      (addrs ? addrs + '<label class="co-addr"><input type="radio" name="addr" value="new"><span><b>Deliver to a new address</b></span></label>' : '') +
      '<div class="co-new" data-co-new' + (addrs ? ' hidden' : '') + '>' + A.addressFields({ name: acct.profile.name, phone: acct.profile.phone }, 'co') +
        '<label class="check"><input type="checkbox" name="saveAddr" checked> Save this address to My Account</label></div>' +
      '<p class="co-title">Payment method</p><select class="field" name="payment" aria-label="Payment method">' +
        A.PAYMENTS.map(function (p) { return '<option value="' + p.id + '"' + (acct.payment === p.id ? ' selected' : '') + '>' + p.label + '</option>'; }).join('') +
      '</select><p class="form-note co-pay-note">You pay only after you accept our quote.</p>';
    syncNewAddress();
  }
  // the new-address fields are only required (and enabled) when they are in use
  function syncNewAddress() {
    var box = $('[data-co-new]'); if (!box) return;
    var pick = $('[name="addr"]:checked'), useNew = !pick || pick.value === 'new' || !$('[name="addr"]');
    box.hidden = !useNew;
    $$('input, select', box).forEach(function (el) { el.disabled = !useNew; });
  }
  // what the customer picked; validate=false for "Copy" (best effort)
  function checkoutOrder(validate) {
    var A = window.XOMEXO_ACCOUNT, form = $('[data-list-form]');
    if (!A || !form) return null;
    if (validate && !form.reportValidity()) return false;
    var pick = $('[name="addr"]:checked', form), address = null;
    if (pick && pick.value !== 'new') address = A.acct().addresses.filter(function (x) { return x.id === pick.value; })[0] || null;
    else {
      var box = $('[data-co-new]', form), filled = box && $$('[required]', box).every(function (el) { return el.value.trim() && el.checkValidity(); });
      if (filled) {
        address = A.readAddress(box);
        if (form.elements.saveAddr && form.elements.saveAddr.checked) address = A.saveAddress(address);
      }
    }
    var payment = form.elements.payment ? form.elements.payment.value : 'cod';
    var acct = A.acct(); acct.payment = payment; A.setAcct(acct); // remember the choice
    return { ref: null, date: new Date().toISOString(), address: address, payment: payment };
  }
  function recordOrder(order, via) {
    var A = window.XOMEXO_ACCOUNT; if (!A || !order) return;
    order.items = readList().map(function (l) { return { id: l.id, qty: l.qty }; });
    order.via = via;
    A.recordOrder(order);
  }

  /* --------------------------------------------------------------- drawer */

  function openList() {
    var d = $('[data-drawer]'); if (!d) return;
    paintList();
    paintCheckout();
    d.classList.add('is-open'); d.setAttribute('aria-hidden', 'false');
    $('[data-scrim]').classList.add('is-open');
    document.body.style.overflow = 'hidden';
    var close = $('.drawer-close', d); if (close) close.focus();
  }
  function closeList() {
    var d = $('[data-drawer]'); if (!d) return;
    d.classList.remove('is-open'); d.setAttribute('aria-hidden', 'true');
    $('[data-scrim]').classList.remove('is-open');
    document.body.style.overflow = '';
  }

  /* ---------------------------------------------------------------- toast */

  var toastTimer;
  function toast(msg) {
    var el = $('[data-toast]'); if (!el) return;
    el.textContent = msg; el.classList.add('is-open');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.classList.remove('is-open'); }, 2600);
  }

  /* ---------------------------------------------------------------- cards */

  // Plain marketplace card: photo, name, one spec, the quiet quality line.
  // The Add button only appears where people compare and pick (the listing).
  function cardHTML(p, withBtn) {
    var href = 'product.html?id=' + p.id;
    return '<article class="card">' +
      '<a class="card-media" href="' + href + '">' +
        '<img src="' + p.img + '" alt="' + esc(p.name) + '" loading="lazy" style="object-position:' + p.imgPos + '">' +
      '</a>' +
      '<div class="card-body">' +
        '<h3 class="card-name"><a href="' + href + '">' + esc(p.name) + '</a></h3>' +
        '<span class="card-spec">' + esc(p.details[0][1]) + '</span>' +
        '<span class="qc" title="Inspected before dispatch"><svg class="tick-ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg>Quality checked</span>' +
        (withBtn ? '<button class="add-btn" type="button" data-add="' + p.id + '">Add to list</button>' : '') +
      '</div></article>';
  }

  function render(el, list, withBtn) {
    el.innerHTML = list.map(function (p) { return cardHTML(p, withBtn); }).join('');
  }

  /* product rows: data-products="id,id" | data-products-cat="kitchen" | data-products-tag="New" | data-products-all */
  function initRows() {
    $$('[data-products], [data-products-cat], [data-products-tag], [data-products-all]').forEach(function (el) {
      var list = PRODUCTS;
      if (el.hasAttribute('data-products')) list = el.getAttribute('data-products').split(',').map(byId).filter(Boolean);
      if (el.hasAttribute('data-products-cat')) list = PRODUCTS.filter(function (p) { return p.cat === el.getAttribute('data-products-cat'); });
      if (el.hasAttribute('data-products-tag')) list = PRODUCTS.filter(function (p) { return p.tag === el.getAttribute('data-products-tag'); });
      var limit = Number(el.getAttribute('data-limit')) || list.length;
      render(el, list.slice(0, limit));
    });
  }

  /* category tiles, each showing its first product's photo */
  function initCats() {
    $$('[data-cats]').forEach(function (el) {
      el.innerHTML = CATS.map(function (c) {
        var items = PRODUCTS.filter(function (p) { return p.cat === c.id; });
        var lead = items[0];
        return '<a class="cat" href="products.html?c=' + c.id + '" style="background:' + c.tint + '">' +
          '<div class="cat-img"><img src="' + lead.img + '" alt="" loading="lazy" style="object-position:' + lead.imgPos + '"></div>' +
          '<h3>' + esc(c.name) + '</h3><span>' + items.length + (items.length === 1 ? ' product' : ' products') + '</span></a>';
      }).join('');
    });
  }

  /* category tiles across the top of the homepage: arch-topped photos */
  var ARCH_PHOTO = { desk: 'hardbound-notebook', fashion: 'everyday-backpack' }; // clearer than the first product
  function initCatStrip() {
    $$('[data-cat-strip]').forEach(function (el) {
      el.innerHTML = CATS.map(function (c) {
        var lead = byId(ARCH_PHOTO[c.id]) || PRODUCTS.filter(function (p) { return p.cat === c.id; })[0];
        return '<a href="products.html?c=' + c.id + '"><span class="arch" style="background:' + c.tint + '"><img src="' + lead.img + '" alt="" loading="lazy" style="object-position:' + lead.imgPos + '"></span>' + esc(c.name) + '</a>';
      }).join('');
    });
  }

  /* -------------------------------------------------------- listing page */

  function initListing() {
    var grid = $('[data-listing]'); if (!grid) return;
    var pills = $('[data-pills]'), count = $('[data-results]'), note = $('[data-search-note]');
    var params = new URLSearchParams(location.search);
    var state = { c: params.get('c') || 'all', q: (params.get('q') || '').trim() };
    if (state.c !== 'all' && !CATS.some(function (c) { return c.id === state.c; })) state.c = 'all';

    pills.innerHTML = '<button class="pill" type="button" data-cat="all">All</button>' +
      CATS.map(function (c) { return '<button class="pill" type="button" data-cat="' + c.id + '">' + esc(c.name) + '</button>'; }).join('');

    var searchBox = $('.search input'); if (searchBox && state.q) searchBox.value = state.q;

    function matches(p, q) {
      if (!q) return true;
      var hay = (p.name + ' ' + p.blurb + ' ' + cat(p.cat).name + ' ' + p.details.map(function (d) { return d[1]; }).join(' ')).toLowerCase();
      return q.toLowerCase().split(/\s+/).every(function (w) { return hay.indexOf(w) > -1; });
    }

    function apply() {
      var list = PRODUCTS.filter(function (p) { return (state.c === 'all' || p.cat === state.c) && matches(p, state.q); });
      $$('button', pills).forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-cat') === state.c); });
      $$('.catnav a').forEach(function (a) {
        var href = a.getAttribute('href'), m = href.match(/[?&]c=([a-z]+)/);
        var id = m ? m[1] : (href === 'products.html' ? 'all' : null);
        if (id === null) return;
        if (id === state.c && !state.q) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
      });
      count.textContent = list.length + (list.length === 1 ? ' product' : ' products');
      note.hidden = !state.q;
      if (state.q) $('[data-search-term]').textContent = state.q;
      $('[data-listing-title]').textContent = state.q ? 'Search results' : (state.c === 'all' ? 'All products' : cat(state.c).name);

      if (list.length) render(grid, list, true);
      else grid.innerHTML = '<div class="empty"><h3>Nothing matched “' + esc(state.q) + '”</h3>' +
        '<p>Try a simpler word, or tell us what you are looking for and we will try to find it.</p>' +
        '<a class="btn btn--blue btn--sm" href="contact-us.html">Ask us to find it</a></div>';

      var qs = new URLSearchParams();
      if (state.c !== 'all') qs.set('c', state.c);
      if (state.q) qs.set('q', state.q);
      history.replaceState(null, '', location.pathname + (qs.toString() ? '?' + qs : ''));
    }

    pills.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cat]'); if (!b) return;
      state.c = b.getAttribute('data-cat'); apply();
    });
    var clear = $('[data-clear-search]');
    if (clear) clear.addEventListener('click', function () {
      state.q = ''; if (searchBox) searchBox.value = ''; apply();
    });
    apply();
  }

  /* -------------------------------------------------------- product page */

  function initProduct() {
    var root = $('[data-pdp]'); if (!root) return;
    var p = byId(new URLSearchParams(location.search).get('id'));

    if (!p) {
      document.title = 'Product not found | Xomexo';
      root.outerHTML = '<div class="empty"><h3>We could not find that product</h3>' +
        '<p>It may have sold out or moved. Everything we have is in the shop.</p>' +
        '<a class="btn btn--blue btn--sm" href="products.html">See all products</a></div>';
      var rel0 = $('[data-related-section]'); if (rel0) rel0.hidden = true;
      return;
    }

    var c = cat(p.cat), qty = 1;
    document.title = p.name + ' | Xomexo';
    $('[data-crumb-cat]').textContent = c.name;
    $('[data-crumb-cat]').href = 'products.html?c=' + c.id;
    $('[data-crumb-name]').textContent = p.name;

    var ask = mailto('Question about ' + p.name,
      'Hello Xomexo,\n\nI have a question about the ' + p.name + ':\n' + location.href + '\n\n\n\nMy pincode: ');

    root.innerHTML =
      '<div class="pdp-media">' +
        '<img src="' + p.img + '" alt="' + esc(p.name) + '" style="object-position:' + p.imgPos + '"></div>' +
      '<div class="pdp-info">' +
        '<a class="kicker" href="products.html?c=' + c.id + '">' + esc(c.name) + '</a>' +
        '<h1>' + esc(p.name) + '</h1>' +
        '<p class="lede">' + esc(p.blurb) + '</p>' +
        '<details class="qc-line"><summary><svg class="tick-ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg><span><b>Xomexo Checked</b> &middot; inspected before dispatch</span><span class="qc-more">What we check</span></summary>' +
          '<ul class="qc-list">' + (QC[p.cat] || []).map(function (q) { return '<li>' + esc(q) + '</li>'; }).join('') + '</ul></details>' +
        '<ul class="specs">' + p.details.map(function (d) {
          return '<li><span>' + esc(d[0]) + '</span><span>' + esc(d[1]) + '</span></li>';
        }).join('') + '</ul>' +
        '<div class="buy">' +
          '<div class="qty"><button type="button" data-pdp-qty="-1" aria-label="One fewer">−</button><span data-pdp-qty-val>1</span><button type="button" data-pdp-qty="1" aria-label="One more">+</button></div>' +
          '<button class="btn btn--blue" type="button" data-add="' + p.id + '" data-add-quiet data-add-pdp>Add to list</button>' +
        '</div>' +
        '<p><a class="btn btn--line btn--block" href="' + ask + '">Ask about this product</a></p>' +
        '<div class="pdp-note"><strong>How ordering works:</strong> add what you need to your list and place your order. We call or WhatsApp you within one working day with the price and delivery date for your pincode. Cash on delivery is available.</div>' +
      '</div>';

    root.addEventListener('click', function (e) {
      var b = e.target.closest('[data-pdp-qty]'); if (!b) return;
      qty = Math.max(1, Math.min(99, qty + Number(b.getAttribute('data-pdp-qty'))));
      $('[data-pdp-qty-val]').textContent = qty;
    });

    var rel = $('[data-related]');
    if (rel) render(rel, PRODUCTS.filter(function (x) { return x.cat === p.cat && x.id !== p.id; })
      .concat(PRODUCTS.filter(function (x) { return x.cat !== p.cat; })).slice(0, 4));

    // structured data without an offer: there is no price to state
    var ld = document.createElement('script');
    ld.type = 'application/ld+json';
    ld.textContent = JSON.stringify({ '@context': 'https://schema.org', '@type': 'Product', name: p.name,
      image: location.origin + '/' + p.img, description: p.blurb, brand: { '@type': 'Brand', name: 'Xomexo' }, category: c.name });
    document.head.appendChild(ld);
    return function getQty() { return qty; };
  }

  /* ---------------------------------------------------- mailto forms */

  function initForms() {
    $$('form[data-mail-subject]').forEach(function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!form.reportValidity()) return;
        var lines = $$('[name]', form).filter(function (f) { return f.value.trim(); }).map(function (f) {
          var label = form.querySelector('label[for="' + f.id + '"]');
          return (label ? label.textContent : f.name) + ': ' + f.value.trim();
        });
        location.href = mailto(form.getAttribute('data-mail-subject'), 'Hello Xomexo,\n\n' + lines.join('\n') + '\n\nThank you');
        toast('Opening your email app…');
      });
    });
  }

  // the fun layer (fun.js) repaints the list and raises toasts through this
  window.XOMEXO = {
    repaint: function () { paintList(); }, toast: toast, openList: openList, clearList: function () { writeList([]); },
    add: addToList
  };

  /* ----------------------------------------------------------------- init */

  document.addEventListener('DOMContentLoaded', function () {
    // retired keys from the sites that lived on this domain before
    try { ['xomexo.cart.v1', 'xomexo.bag.v1', 'manteau.bag.v1'].forEach(function (k) { localStorage.removeItem(k); }); } catch (e) {}

    initCatStrip();
    initCats();
    initRows();
    initListing();
    var pdpQty = initProduct();
    initForms();
    paintList();
    $$('[data-year]').forEach(function (el) { el.textContent = new Date().getFullYear(); });

    document.addEventListener('click', function (e) {
      var add = e.target.closest('[data-add]');
      if (add) { addToList(add.getAttribute('data-add'), add.hasAttribute('data-add-pdp') && pdpQty ? pdpQty() : 1); return; }
      if (e.target.closest('[data-open-list]')) { openList(); return; }
      if (e.target.closest('[data-close-list]') || e.target.closest('[data-scrim]')) { closeList(); return; }
      var inc = e.target.closest('[data-qty-inc]'); if (inc) { setQty(inc.getAttribute('data-qty-inc'), 1); return; }
      var dec = e.target.closest('[data-qty-dec]'); if (dec) { setQty(dec.getAttribute('data-qty-dec'), -1); return; }
      var rm = e.target.closest('[data-remove]'); if (rm) { removeLine(rm.getAttribute('data-remove')); return; }
      var rr = e.target.closest('[data-remove-reward]'); if (rr) { if (window.XOMEXO_REMOVE_REWARD) window.XOMEXO_REMOVE_REWARD(rr.getAttribute('data-remove-reward')); return; }
      if (e.target.closest('[data-copy-list]')) {
        var text = listAsText(readList(), null);
        if (navigator.clipboard) navigator.clipboard.writeText(text).then(function () {
          toast('List copied. Paste it into WhatsApp to ask us about it.');
        }, function () { toast('Could not copy. Please use Place order instead.'); });
        return;
      }
    });
    document.addEventListener('change', function (e) { if (e.target.name === 'addr') syncNewAddress(); });

    var listForm = $('[data-list-form]');
    if (listForm) listForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var order = checkoutOrder(true); if (order === false) return;
      if (!order || !order.address) { toast('Please add a delivery address.'); return; }
      var lines = readList(), btn = $('[type="submit"]', listForm);
      btn.disabled = true; btn.textContent = 'Placing order…';
      fetch('/api/order.php', {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ items: lines, address: order.address, payment: order.payment,
          rewards: rewards().map(function (r) { return { label: r.label, code: r.code }; }) })
      }).then(function (res) {
        return res.json().catch(function () { return {}; }).then(function (data) { return { ok: res.ok, data: data }; });
      }).then(function (r) {
        if (!r.ok || !r.data.ref) throw new Error(r.data.error || 'Something went wrong. Please try again.');
        order.ref = r.data.ref;
        recordOrder(order, 'web');
        writeList([]);
        closeList();
        if (window.XOMEXO_AFTER_ORDER) window.XOMEXO_AFTER_ORDER(order.ref);
      }).catch(function (err) {
        // the server could not take it: fall back to email so the order is not lost
        if (err instanceof TypeError) {
          order.ref = (window.XOMEXO_ACCOUNT ? window.XOMEXO_ACCOUNT.newRef() : '');
          location.href = mailto('Order request ' + order.ref, listAsText(lines, order));
          toast('Could not reach our server, so your email app is opening with the order instead.');
        } else toast(err.message);
      }).then(function () { btn.disabled = false; btn.textContent = 'Place order'; });
    });

    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeList(); });
  });
})();
