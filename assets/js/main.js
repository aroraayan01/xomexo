/* Xomexo — storefront behaviour. No framework, no build step.

   One script for every country store. The catalogue, prices (in this store's
   currency, minor units), payment methods and address rules arrive from
   api/catalog.php as window.XOMEXO_*. Customers fill a bag and place an order
   (POST /api/order.php) at the prices shown; we confirm it, with delivery, and
   nothing is charged until they say yes. If the server cannot be reached, the
   order opens in their email app instead. */
(function () {
  'use strict';

  var PRODUCTS = window.XOMEXO_PRODUCTS || [];
  var CATS = window.XOMEXO_CATEGORIES || [];
  var STORE = window.XOMEXO_STORE || {};
  var LIST_KEY = 'xomexo.list.v2';
  var INBOX = STORE.support_email || 'hello@xomexo.com';
  var A = function () { return window.XOMEXO_ACCOUNT; };
  var COUNTRY = window.XOMEXO_COUNTRY || { code: 'au', currency: 'AUD', postal: { label: 'Postcode', pattern: '\\d{4}', maxlength: 4, hint: 'A 4-digit postcode' }, taxNote: '', stores: [] };
  var INDIA = COUNTRY.code === 'in';
  function money(minor) { return A() ? A().money(minor) : String(minor / 100); }
  // the price of a product with these options chosen: [price, compareAt]
  function priceOf(p, opt) {
    if (p.prices) { var v = opt && opt.Size; return v && p.prices[v] ? p.prices[v] : null; }
    return [p.price, p.compareAt];
  }
  // Bulk: from p.bulk.moq pieces of a product (colours and sizes together) every
  // piece is the retail price less p.bulk.pct %. Same sum as bulk_price() in PHP.
  function bulkPrice(price, pct) {
    var v = price * (100 - pct) / 100;
    return COUNTRY.currency === 'INR' ? Math.round(v / 100) * 100 : Math.round(v);
  }
  function productQty(lines, id) { return lines.reduce(function (n, l) { return n + (l.id === id ? l.qty : 0); }, 0); }
  // what one piece of a bag line costs, bulk included: { unit, retail, bulk: bool }
  function linePrice(lines, l) {
    var p = byId(l.id), pr = priceOf(p, l.opt); if (!pr) return null;
    var bulk = !!(p.bulk && productQty(lines, l.id) >= p.bulk.moq);
    return { unit: bulk ? bulkPrice(pr[0], p.bulk.pct) : pr[0], retail: pr[0], bulk: bulk };
  }
  function priceHTML(price, compare) {
    return '<span class="price"><b>' + esc(money(price)) + '</b>' + (compare && compare > price ? ' <s>' + esc(money(compare)) + '</s>' : '') + '</span>';
  }
  var POSTAL_PATTERN = COUNTRY.postal.pattern.replace(/\\d/g, '[0-9]');

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function byId(id) { return PRODUCTS.filter(function (p) { return p.id === id; })[0] || null; }
  function cat(id) { return CATS.filter(function (c) { return c.id === id; })[0] || { id: id, name: id, tint: '#f4f5f9' }; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function mailto(subject, body) {
    return 'mailto:' + INBOX + '?subject=' + encodeURIComponent(subject) + '&body=' + encodeURIComponent(body.replace(/\n/g, '\r\n'));
  }
  function rewards() { return window.XOMEXO_REWARDS ? window.XOMEXO_REWARDS() : []; }
  function starsHTML(r) {
    var s = ''; for (var i = 1; i <= 5; i++) s += '<span class="star' + (r >= i - 0.25 ? ' is-on' : (r >= i - 0.75 ? ' is-half' : '')) + '">&#9733;</span>';
    return '<span class="stars" aria-hidden="true">' + s + '</span>';
  }
  function ratingLine(p) { return p.reviews ? '<span class="rating">' + starsHTML(p.rating) + '<b>' + p.rating.toFixed(1) + '</b> <small>(' + p.reviews + ')</small></span>' : ''; }
  var HEART = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-9C1.4 7.9 3.4 4.5 6.8 4.5c2 0 3.4 1.1 5.2 3 1.8-1.9 3.2-3 5.2-3 3.4 0 5.4 3.4 4 6.5C19 15.6 12 20 12 20z"/></svg>';

  // "Xomexo Checked": what is inspected before dispatch, per category. Each
  // line is a promise to the customer; the business has to actually do it.
  var QC = {
    leather:        ['Grain and colour checked against the photo', 'Stitching and edges inspected', 'Zips, buckles and hardware tested', 'Packed to arrive in shape'],
    'duvet-covers': ['Fabric checked for flaws', 'Seams, buttons and corner ties inspected', 'Size measured against the label', 'Folded and packed clean'],
    towels:         ['Weight and pile checked', 'Hems and hanging loops inspected', 'Colour matches the photo', 'Folded and packed clean']
  };
  var QC_DEFAULT = ['Material and finish inspected', 'Size checked', 'Packed safely'];

  /* ----------------------------------------------------------------- list */
  // A line is { id, qty, opt: { Size: 'M' } }; the same product in two sizes is two lines.

  function lineKey(l) { return l.id + '|' + JSON.stringify(l.opt || {}); }
  function optText(opt) { return Object.keys(opt || {}).map(function (k) { return k + ': ' + opt[k]; }).join(', '); }
  function readList() {
    try { return (JSON.parse(localStorage.getItem(LIST_KEY)) || []).filter(function (l) { return byId(l.id); }); }
    catch (e) { return []; }
  }
  function writeList(lines) {
    try { localStorage.setItem(LIST_KEY, JSON.stringify(lines)); } catch (e) { /* private mode */ }
    paintList(lines);
  }
  function addToList(id, qty, quiet, opt) {
    var p = byId(id); if (!p) return;
    if (!p.inStock) { toast(p.name + ' is out of stock'); return; }
    var line = { id: id, qty: qty || 1, opt: opt || {} };
    var lines = readList(), hit = lines.filter(function (l) { return lineKey(l) === lineKey(line); })[0];
    if (hit) hit.qty += line.qty; else lines.push(line);
    writeList(lines);
    if (!quiet) toast(p.name + (opt && Object.keys(opt).length ? ' (' + optText(opt) + ')' : '') + ' added to your bag');
    var c = $('[data-list-count]');
    if (c) { c.classList.remove('bump'); void c.offsetWidth; c.classList.add('bump'); }
  }
  function setQty(key, delta) {
    var lines = readList();
    lines.forEach(function (l) { if (lineKey(l) === key) l.qty = Math.min(999, l.qty + delta); });
    writeList(lines.filter(function (l) { return l.qty > 0; }));
  }
  function removeLine(key) { writeList(readList().filter(function (l) { return lineKey(l) !== key; })); }

  function paintList(lines) {
    lines = lines || readList();
    var count = lines.reduce(function (n, l) { return n + l.qty; }, 0);
    $$('[data-list-count]').forEach(function (el) { el.textContent = count; el.hidden = !count; });

    $$('[data-add]').forEach(function (b) {
      if (b.hasAttribute('data-add-quiet')) return;
      var inList = lines.some(function (l) { return l.id === b.getAttribute('data-add'); });
      b.classList.toggle('is-added', inList);
      b.textContent = inList ? 'In your bag' : 'Add to bag';
    });

    var body = $('[data-list-body]'), form = $('[data-list-form]');
    if (!body) return;
    var rw = rewards();
    var rewardsHTML = rw.length ? '<div class="list-rewards"><p class="list-rewards-title">Your rewards</p>' +
      rw.map(function (r) {
        return '<div class="reward"><div><strong>' + esc(r.label) + '</strong><small>' + esc(r.source) + ' &middot; Code ' + esc(r.code) + ' &middot; till ' + esc(r.until) + '</small></div></div>';
      }).join('') + '<p class="list-rewards-note">One reward is added to this order automatically.</p></div>' : '';
    if (!lines.length) {
      body.innerHTML = rewardsHTML + '<div class="list-empty"><p><strong>Your bag is empty.</strong></p>' +
        '<p>Add anything you like and order everything in one go.</p>' +
        '<a class="btn btn--blue btn--sm" href="/products.html">Browse products</a></div>';
      if (form) form.hidden = true;
      return;
    }
    if (form) form.hidden = false;
    var subtotal = 0;
    body.innerHTML = rewardsHTML + lines.map(function (l) {
      var p = byId(l.id), key = esc(lineKey(l)), lp = linePrice(lines, l);
      if (lp) subtotal += lp.unit * l.qty;
      var have = productQty(lines, l.id), first = lines.filter(function (x) { return x.id === l.id; })[0] === l;
      var bulkNote = !p.bulk || !first ? '' : lp && lp.bulk ? '<small class="line-bulk is-on">Bulk price: ' + p.bulk.pct + '% off</small>'
        : have >= Math.ceil(p.bulk.moq / 2) ? '<small class="line-bulk">Add ' + (p.bulk.moq - have) + ' more for the bulk price (' + p.bulk.pct + '% off)</small>' : '';
      return '<div class="line">' +
        '<img src="/' + esc(lineImage(p, l.opt)) + '" alt="" style="object-position:' + esc(p.imgPos) + '">' +
        '<div><h4>' + esc(p.name) + '</h4>' + (optText(l.opt) ? '<small class="line-opt">' + esc(optText(l.opt)) + '</small>' : '') +
          (lp ? '<small class="line-price">' + esc(money(lp.unit * l.qty)) + (l.qty > 1 ? ' (' + esc(money(lp.unit)) + ' each)' : '') + (lp.bulk ? ' <s>' + esc(money(lp.retail * l.qty)) + '</s>' : '') + '</small>' : '') + bulkNote +
          (p.inStock ? '' : '<small class="line-oos">Out of stock now</small>') +
          '<span class="line-qty"><button type="button" data-qty-dec="' + key + '" aria-label="One fewer">−</button>' +
          '<span>' + l.qty + '</span>' +
          '<button type="button" data-qty-inc="' + key + '" aria-label="One more">+</button></span></div>' +
        '<button type="button" class="line-remove" data-remove="' + key + '">Remove</button>' +
        '</div>';
    }).join('') +
      '<div class="bag-total"><span>Items</span><b>' + esc(money(subtotal)) + '</b></div>' +
      '<p class="bag-note">' + esc(COUNTRY.taxNote || '') + ' ' + (INDIA ? 'Any delivery charge is confirmed with your order.' : 'Delivery is confirmed with your order, before you pay.') + '</p>';
  }
  // the photo of the colour chosen, if there is one
  function lineImage(p, opt) {
    var c = opt && opt.Colour, i = c && p.imageColours ? p.imageColours.indexOf(c) : -1;
    return i > -1 ? p.images[i] : p.img;
  }

  // "Copy list for WhatsApp": a plain list to ask us about; not an order
  function listAsText(lines, order) {
    var text = 'Hello ' + (STORE.store_name || 'Xomexo') + ',\n\n' + (order && order.ref ? 'Order request ' + order.ref + '\n\n' : '') +
      (order ? 'I would like to order:\n\n' : 'I have a question about:\n\n') +
      lines.map(function (l, i) {
        var p = byId(l.id), lp = linePrice(lines, l);
        return (i + 1) + '. ' + p.name + (optText(l.opt) ? ' (' + optText(l.opt) + ')' : '') + '  x ' + l.qty + (lp ? '  ' + money(lp.unit * l.qty) + (lp.bulk ? ' (bulk price)' : '') : '') + '\n   ' + location.origin + '/product.html?id=' + p.id;
      }).join('\n') + '\n';
    if (order && order.address) {
      var a = order.address;
      text += '\nDeliver to:\n' + a.name + '\n' + a.line + (a.landmark ? (INDIA ? ', near ' : ', ') + a.landmark : '') + '\n' + a.city + ', ' + a.state + ' ' + a.pincode + '\nPhone: ' + a.phone + '\n';
    }
    if (order && A()) text += '\nPayment: ' + A().paymentLabel(order.payment) + '\n';
    return text + '\nThank you';
  }

  /* ------------------------------------------------------------- checkout */

  // Delivery address and payment inside the list drawer. Signed in: saved
  // addresses from the account. Guest: a form, filled with their last address.
  function paintCheckout() {
    var host = $('[data-checkout]'), acc = A(); if (!host || !acc) return;
    var st = acc.state, c = st.customer, saved = c ? st.addresses : [];
    var def = saved.filter(function (x) { return x.is_default; })[0] || saved[0];
    var addrs = saved.map(function (x) {
      return '<label class="co-addr"><input type="radio" name="addr" value="' + x.id + '"' + (def && def.id === x.id ? ' checked' : '') + '>' +
        '<span><b>' + esc(x.name) + '</b> ' + esc(acc.addrLine(x)) + '<small>' + esc(x.phone) + '</small></span></label>';
    }).join('');
    var prefill = c ? { name: c.name, phone: c.phone } : (acc.lastAddress() || {});
    var pay = c ? c.payment : ((acc.lastAddress() || {}).payment || (acc.PAYMENTS[0] || {}).id);
    host.innerHTML = '<p class="co-title">Delivery address</p>' +
      (addrs ? addrs + '<label class="co-addr"><input type="radio" name="addr" value="new"><span><b>Deliver to a new address</b></span></label>' : '') +
      '<div class="co-new" data-co-new' + (addrs ? ' hidden' : '') + '>' + acc.addressFields(prefill, 'co') +
        (c ? '<label class="check"><input type="checkbox" name="saveAddr" checked> Save this address to my account</label>'
           : '<p class="form-note"><a class="link" href="/account.html#signin">Sign in</a> to save addresses and see your orders on any device.</p>') + '</div>' +
      '<p class="co-title">Payment method</p><select class="field" name="payment" aria-label="Payment method">' +
        acc.PAYMENTS.map(function (p) { return '<option value="' + p.id + '"' + (pay === p.id ? ' selected' : '') + '>' + p.label + '</option>'; }).join('') +
      '</select><p class="form-note co-pay-note">You pay only after we confirm your order.</p>';
    syncNewAddress();
  }
  function syncNewAddress() {
    var box = $('[data-co-new]'); if (!box) return;
    var pick = $('[name="addr"]:checked'), useNew = !$('[name="addr"]') || !pick || pick.value === 'new';
    box.hidden = !useNew;
    $$('input, select', box).forEach(function (el) { el.disabled = !useNew; });
  }

  function placeOrder(form) {
    var acc = A(), lines = readList(), btn = $('[type="submit"]', form);
    if (!form.reportValidity()) return;
    var pick = $('[name="addr"]:checked', form), payload = { items: lines.map(function (l) { return { id: l.id, qty: l.qty, option: l.opt }; }),
      payment: form.elements.payment.value, device: acc.device(), rewards: rewards().map(function (r) { return r.code; }) };
    var address = null, saveNew = false;
    if (pick && pick.value !== 'new') { payload.addressId = Number(pick.value); address = acc.state.addresses.filter(function (x) { return String(x.id) === pick.value; })[0]; }
    else { address = acc.readAddress($('[data-co-new]', form)); payload.address = address; saveNew = form.elements.saveAddr && form.elements.saveAddr.checked; }

    btn.disabled = true; btn.textContent = 'Placing order…';
    var before = saveNew ? acc.api('account.php', { action: 'address-save', address: address }).then(function (d) { acc.setState(d); }).catch(function () {}) : Promise.resolve();
    before.then(function () { return acc.api('order.php', payload); }).then(function (r) {
      if (!acc.state.customer) {
        acc.saveLastAddress(Object.assign({}, address, { payment: payload.payment }));
        acc.rememberGuestOrder(r.ref, address.phone);
      }
      writeList([]);
      closeList();
      document.dispatchEvent(new CustomEvent('xo:ordered', { detail: r }));
      if (window.XOMEXO_AFTER_ORDER) window.XOMEXO_AFTER_ORDER(r);
    }).catch(function (err) {
      if (err instanceof TypeError) { // no server: email the order so it is not lost
        location.href = mailto('Order request', listAsText(lines, { address: address, payment: payload.payment }));
        toast('Could not reach our server, so your email app is opening with the order instead.');
      } else toast(err.message);
    }).then(function () { btn.disabled = false; btn.textContent = 'Place order'; });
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
    toastTimer = setTimeout(function () { el.classList.remove('is-open'); }, 3000);
  }

  /* ---------------------------------------------------------------- cards */

  function cardHTML(p, withBtn) {
    var href = '/product.html?id=' + p.id;
    var btn = !withBtn ? '' : !p.inStock ? '<button class="add-btn" type="button" disabled>Out of stock</button>'
      : p.options.length ? '<a class="add-btn add-btn--link" href="' + href + '">Choose ' + esc(p.options.map(function (o) { return o.name.toLowerCase(); }).join(' and ')) + '</a>'
      : '<button class="add-btn" type="button" data-add="' + p.id + '">Add to bag</button>';
    return '<article class="card' + (p.inStock ? '' : ' card--oos') + '">' +
      '<a class="card-media" href="' + href + '">' +
        '<img src="/' + esc(p.img) + '" alt="' + esc(p.name) + '" loading="lazy" style="object-position:' + esc(p.imgPos) + '">' +
        (p.inStock ? '' : '<span class="card-oos">Out of stock</span>') +
      '</a>' +
      '<div class="card-body">' +
        '<h3 class="card-name"><a href="' + href + '">' + esc(p.name) + '</a></h3>' +
        '<span class="card-spec">' + esc(p.details[0] ? p.details[0][1] : '') + '</span>' +
        '<span class="card-price">' + (p.prices ? '<span class="from">From</span> ' : '') + priceHTML(p.price, p.compareAt) + '</span>' +
        (p.bulk ? '<span class="card-bulk">Bulk: ' + p.bulk.pct + '% off from ' + p.bulk.moq + ' pieces</span>' : '') +
        ratingLine(p) +
        '<span class="qc" title="Inspected before dispatch"><svg class="tick-ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg>Quality checked</span>' +
        btn +
      '</div></article>';
  }
  function render(el, list, withBtn) { el.innerHTML = list.map(function (p) { return cardHTML(p, withBtn); }).join(''); }

  /* product rows: data-products="id,id" | data-products-cat="kitchen" | data-products-tag="New" | data-products-all */
  function initRows() {
    $$('[data-products], [data-products-cat], [data-products-tag], [data-products-all]').forEach(function (el) {
      var list = PRODUCTS;
      if (el.hasAttribute('data-products')) {
        list = el.getAttribute('data-products').split(',').map(byId).filter(Boolean);
        // fill a short hand-picked row with the newest live products
        if (list.length < 6) list = list.concat(PRODUCTS.filter(function (p) { return list.indexOf(p) < 0; }).sort(function (a, b) { return a.added < b.added ? 1 : -1; })).slice(0, 9);
      }
      if (el.hasAttribute('data-products-cat')) list = PRODUCTS.filter(function (p) { return p.cat === el.getAttribute('data-products-cat'); });
      if (el.hasAttribute('data-products-tag')) list = PRODUCTS.filter(function (p) { return p.tag === el.getAttribute('data-products-tag'); });
      render(el, list.slice(0, Number(el.getAttribute('data-limit')) || list.length));
    });
  }

  function initCats() {
    $$('[data-cats]').forEach(function (el) {
      el.innerHTML = CATS.map(function (c) {
        var items = PRODUCTS.filter(function (p) { return p.cat === c.id; }), lead = items[0];
        return '<a class="cat" href="/products.html?c=' + c.id + '" style="background:' + c.tint + '">' +
          '<div class="cat-img"><img src="/' + esc(lead.img) + '" alt="" loading="lazy" style="object-position:' + esc(lead.imgPos) + '"></div>' +
          '<h3>' + esc(c.name) + '</h3><span>' + items.length + (items.length === 1 ? ' product' : ' products') + '</span></a>';
      }).join('');
    });
  }

  // a clearer photo for each category than its first product's
  var CAT_PHOTO = { leather: 'assets/img/cat/leather-tote-1.jpg', 'duvet-covers': 'assets/img/cat/washed-cotton-duvet-cover-set-3.jpg', towels: 'assets/img/cat/everyday-bath-towel-2.jpg' };
  function initCatStrip() {
    $$('[data-cat-strip]').forEach(function (el) {
      el.innerHTML = CATS.map(function (c) {
        var lead = PRODUCTS.filter(function (p) { return p.cat === c.id; })[0];
        return '<a href="/products.html?c=' + c.id + '"><span class="arch" style="background:' + c.tint + '"><img src="/' + esc(CAT_PHOTO[c.id] || lead.img) + '" alt="" loading="lazy" style="object-position:' + esc(CAT_PHOTO[c.id] ? '50% 50%' : lead.imgPos) + '"></span>' + esc(c.name) + '</a>';
      }).join('');
    });
  }

  /* -------------------------------------------------------- listing page */

  function initListing() {
    var grid = $('[data-listing]'); if (!grid) return;
    var pills = $('[data-pills]'), count = $('[data-results]'), note = $('[data-search-note]');
    var params = new URLSearchParams(location.search);
    var state = { c: params.get('c') || 'all', q: (params.get('q') || '').trim(), sort: params.get('sort') || 'relevance', stock: params.get('stock') === '1', rated: params.get('rated') === '1' };
    if (state.c !== 'all' && !CATS.some(function (c) { return c.id === state.c; })) state.c = 'all';

    pills.innerHTML = '<button class="pill" type="button" data-cat="all">All</button>' +
      CATS.map(function (c) { return '<button class="pill" type="button" data-cat="' + c.id + '">' + esc(c.name) + '</button>'; }).join('');
    var tools = document.createElement('div');
    tools.className = 'list-tools';
    tools.innerHTML = '<label class="check"><input type="checkbox" data-f-stock' + (state.stock ? ' checked' : '') + '> In stock only</label>' +
      '<label class="check"><input type="checkbox" data-f-rated' + (state.rated ? ' checked' : '') + '> 4 stars and up</label>' +
      '<label class="sort">Sort by <select data-sort>' +
        [['relevance', 'Relevance'], ['new', 'Newest first'], ['price', 'Price, low to high'], ['price-desc', 'Price, high to low'], ['rating', 'Top rated'], ['name', 'Name A to Z']].map(function (o) {
          return '<option value="' + o[0] + '"' + (state.sort === o[0] ? ' selected' : '') + '>' + o[1] + '</option>';
        }).join('') + '</select></label>';
    pills.parentNode.parentNode.insertBefore(tools, grid);

    var searchBox = $('.search input'); if (searchBox && state.q) searchBox.value = state.q;
    function score(p, q) {
      if (!q) return 1;
      var name = p.name.toLowerCase(), hay = (p.name + ' ' + p.blurb + ' ' + cat(p.cat).name + ' ' + p.details.map(function (d) { return d[1]; }).join(' ') + ' ' + (p.soldBy ? p.soldBy.name : '')).toLowerCase();
      var words = q.toLowerCase().split(/\s+/).filter(Boolean), s = 0;
      for (var i = 0; i < words.length; i++) {
        var w = words[i].replace(/s$/, '');            // "bottles" finds "bottle"
        if (hay.indexOf(w) < 0) return 0;
        s += name.indexOf(w) > -1 ? 3 : 1;
      }
      return s;
    }

    function apply() {
      var list = PRODUCTS.map(function (p) { return { p: p, s: score(p, state.q) }; }).filter(function (x) {
        return x.s > 0 && (state.c === 'all' || x.p.cat === state.c) && (!state.stock || x.p.inStock) && (!state.rated || (x.p.rating || 0) >= 4);
      });
      list.sort(function (a, b) {
        if (state.sort === 'new') return a.p.added < b.p.added ? 1 : a.p.added > b.p.added ? -1 : 0;
        if (state.sort === 'rating') return (b.p.rating || 0) - (a.p.rating || 0) || b.p.reviews - a.p.reviews;
        if (state.sort === 'name') return a.p.name.localeCompare(b.p.name);
        if (state.sort === 'price') return a.p.price - b.p.price;
        if (state.sort === 'price-desc') return b.p.price - a.p.price;
        return b.s - a.s || (b.p.inStock - a.p.inStock);
      });
      list = list.map(function (x) { return x.p; });
      $$('button', pills).forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-cat') === state.c); });
      $$('.catnav a').forEach(function (a) {
        var href = a.getAttribute('href'), m = href.match(/[?&]c=([a-z0-9-]+)/);
        var id = m ? m[1] : (/products\.html$/.test(href) ? 'all' : null);
        if (id === null) return;
        if (id === state.c && !state.q) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
      });
      count.textContent = list.length + (list.length === 1 ? ' product' : ' products');
      note.hidden = !state.q;
      if (state.q) $('[data-search-term]').textContent = state.q;
      $('[data-listing-title]').textContent = state.q ? 'Search results' : (state.c === 'all' ? 'All products' : cat(state.c).name);
      if (list.length) render(grid, list, true);
      else grid.innerHTML = '<div class="empty"><h3>' + (state.q ? 'Nothing matched “' + esc(state.q) + '”' : 'No products match these filters') + '</h3>' +
        '<p>Try a simpler word or fewer filters, or tell us what you are looking for and we will try to find it.</p>' +
        '<a class="btn btn--blue btn--sm" href="/contact-us.html">Ask us to find it</a></div>';
      paintList();
      var qs = new URLSearchParams();
      if (state.c !== 'all') qs.set('c', state.c);
      if (state.q) qs.set('q', state.q);
      if (state.sort !== 'relevance') qs.set('sort', state.sort);
      if (state.stock) qs.set('stock', '1');
      if (state.rated) qs.set('rated', '1');
      history.replaceState(null, '', location.pathname + (qs.toString() ? '?' + qs : ''));
    }
    pills.addEventListener('click', function (e) { var b = e.target.closest('[data-cat]'); if (!b) return; state.c = b.getAttribute('data-cat'); apply(); });
    tools.addEventListener('change', function (e) {
      if (e.target.matches('[data-sort]')) state.sort = e.target.value;
      if (e.target.matches('[data-f-stock]')) state.stock = e.target.checked;
      if (e.target.matches('[data-f-rated]')) state.rated = e.target.checked;
      apply();
    });
    var clear = $('[data-clear-search]');
    if (clear) clear.addEventListener('click', function () { state.q = ''; if (searchBox) searchBox.value = ''; apply(); });
    apply();
  }

  /* -------------------------------------------------------- product page */

  function initProduct() {
    var root = $('[data-pdp]'); if (!root) return null;
    var p = byId(new URLSearchParams(location.search).get('id'));
    if (!p) {
      document.title = 'Product not found | ' + (STORE.store_name || 'Xomexo');
      root.outerHTML = '<div class="empty"><h3>We could not find that product</h3>' +
        '<p>It may have sold out or moved. Everything we have is in the shop.</p>' +
        '<a class="btn btn--blue btn--sm" href="/products.html">See all products</a></div>';
      var rel0 = $('[data-related-section]'); if (rel0) rel0.hidden = true;
      return null;
    }

    var c = cat(p.cat), qty = 1, chosen = {}, bulkMode = false;
    var maxQty = p.fewLeft || 999;
    document.title = p.name + ' | ' + (STORE.store_name || 'Xomexo');
    $('[data-crumb-cat]').textContent = c.name;
    $('[data-crumb-cat]').href = '/products.html?c=' + c.id;
    $('[data-crumb-name]').textContent = p.name;
    var ask = mailto('Question about ' + p.name, 'Hello,\n\nI have a question about the ' + p.name + ':\n' + location.href + '\n\n\n\nMy ' + COUNTRY.postal.label.toLowerCase() + ': ');

    var stock = !p.inStock ? '<p class="stock stock--out">Out of stock</p>'
      : p.fewLeft ? '<p class="stock stock--low">Only ' + p.fewLeft + ' left</p>' : '<p class="stock">In stock</p>';
    root.innerHTML =
      '<div class="pdp-media">' +
        '<div class="pdp-main"><img src="/' + esc(p.images[0]) + '" alt="' + esc(p.name) + '" style="object-position:' + esc(p.imgPos) + '" data-main-img>' +
          '<button class="wish-btn" type="button" data-wish="' + esc(p.id) + '" aria-label="Save to wishlist">' + HEART + '</button></div>' +
        (p.images.length > 1 ? '<div class="pdp-thumbs">' + p.images.map(function (src, i) {
          return '<button type="button" data-thumb="' + esc(src) + '"' + (i === 0 ? ' aria-current="true"' : '') + '><img src="/' + esc(src) + '" alt="Photo ' + (i + 1) + '"></button>';
        }).join('') + '</div>' : '') +
      '</div>' +
      '<div class="pdp-info">' +
        '<a class="kicker" href="/products.html?c=' + c.id + '">' + esc(c.name) + '</a>' +
        '<h1>' + esc(p.name) + '</h1>' +
        (p.reviews ? '<a class="pdp-rating" href="#reviews">' + ratingLine(p) + '</a>' : '') +
        '<p class="pdp-price" data-pdp-price></p>' +
        '<p class="lede">' + esc(p.blurb) + '</p>' +
        '<details class="qc-line"><summary><svg class="tick-ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg><span><b>Xomexo Checked</b> &middot; inspected before dispatch</span><span class="qc-more">What we check</span></summary>' +
          '<ul class="qc-list">' + (QC[p.cat] || QC_DEFAULT).map(function (q) { return '<li>' + esc(q) + '</li>'; }).join('') + '</ul></details>' +
        p.options.map(function (o, i) {
          return '<div class="opt" data-opt="' + esc(o.name) + '"><p class="opt-name">' + esc(o.name) + ': <b data-opt-val>Choose</b></p><div class="opt-values">' +
            o.values.map(function (v) {
              var sw = o.swatches && o.swatches[v];
              return '<button type="button" class="opt-pill' + (sw ? ' opt-pill--swatch' : '') + '" data-opt-pick="' + esc(v) + '">' +
                (sw ? '<span class="swatch" style="background:' + esc(sw) + '"></span>' : '') + esc(v) + '</button>';
            }).join('') + '</div></div>';
        }).join('') +
        stock +
        (p.bulk ? '<div class="buy-mode" role="radiogroup" aria-label="Retail or bulk">' +
          '<button type="button" role="radio" aria-checked="true" data-buy-mode="retail"><b>Retail</b><small>Any quantity</small></button>' +
          '<button type="button" role="radio" aria-checked="false" data-buy-mode="bulk"><b>Bulk</b><small>' + p.bulk.moq + '+ pieces, ' + p.bulk.pct + '% off</small></button></div>' +
          '<p class="bulk-help" data-bulk-help hidden>Bulk price from ' + p.bulk.moq + ' pieces. Colours and sizes count together, so you can mix them. Need a larger order, your logo or gift wrap? <a class="link" href="/contact-us.html#bulk">Ask for a quote</a>.</p>' : '') +
        '<div class="buy">' +
          '<div class="qty"><button type="button" data-pdp-qty="-1" aria-label="One fewer">−</button><span data-pdp-qty-val>1</span><button type="button" data-pdp-qty="1" aria-label="One more">+</button></div>' +
          '<button class="btn btn--sun" type="button" data-pdp-add' + (p.inStock ? '' : ' disabled') + '>' + (p.inStock ? 'Add to bag' : 'Out of stock') + '</button>' +
        '</div>' +
        '<form class="pin-check" data-pin-check><label for="pin-in">Check delivery</label><div><input class="field" id="pin-in" name="pin" inputmode="numeric" pattern="' + esc(POSTAL_PATTERN) + '" maxlength="' + COUNTRY.postal.maxlength + '" placeholder="Enter ' + esc(COUNTRY.postal.label.toLowerCase()) + '" required><button class="btn btn--line btn--sm" type="submit">Check</button></div><p class="pin-out" data-pin-out aria-live="polite"></p></form>' +
        (p.description || p.highlights.length ? '<div class="pdp-about">' + (p.description ? '<p>' + esc(p.description) + '</p>' : '') +
          (p.highlights.length ? '<ul class="pdp-highlights">' + p.highlights.map(function (h) { return '<li>' + esc(h) + '</li>'; }).join('') + '</ul>' : '') + '</div>' : '') +
        '<ul class="specs">' + p.details.map(function (d) { return '<li><span>' + esc(d[0]) + '</span><span>' + esc(d[1]) + '</span></li>'; }).join('') +
          (p.origin ? '<li><span>Country of origin</span><span>' + esc(p.origin) + '</span></li>' : '') + '</ul>' +
        '<p class="sold-by">Sold by <b>' + esc(p.soldBy ? p.soldBy.name : (STORE.store_name || 'Xomexo')) + '</b>' + (p.soldBy && p.soldBy.place ? ', ' + esc(p.soldBy.place) : '') +
          ' &middot; Checked and shipped by ' + esc(STORE.store_name || 'Xomexo') + '</p>' +
        '<p class="pdp-links"><a class="link" href="' + ask + '">Ask about this product</a> &middot; <a class="link" href="/returns.html">' + esc(STORE.return_days || '7') + '-day returns</a></p>' +
        '<div class="pdp-note"><strong>How ordering works:</strong> ' + (INDIA
          ? 'add what you need to your bag and place your order. We call or WhatsApp you within one working day to confirm it and give you a delivery date. Cash on delivery is available.'
          : 'add what you need to your bag and place your order. We email you within one working day to confirm it, with delivery and a secure payment link. Nothing is charged until you say yes.') + '</div>' +
      '</div>';

    // the price for the size chosen ("From" until a size is picked), and the photos for the colour chosen
    function paintPrice() {
      var pr = priceOf(p, chosen), el = $('[data-pdp-price]', root), bulk = p.bulk && (bulkMode || qty >= p.bulk.moq);
      if (bulk) {
        var base = pr || [p.price];
        el.innerHTML = (pr ? '' : '<span class="from">From</span> ') + '<span class="price"><b>' + esc(money(bulkPrice(base[0], p.bulk.pct))) + '</b> <s>' + esc(money(base[0])) + '</s></span>' +
          ' <span class="each">each, bulk price' + (pr ? ' &middot; ' + esc(money(bulkPrice(base[0], p.bulk.pct) * qty)) + ' for ' + qty : '') + '</span>';
      } else el.innerHTML = pr ? priceHTML(pr[0], pr[1]) : '<span class="from">From</span> ' + priceHTML(p.price, p.compareAt);
    }
    function setMode(bulk) {
      bulkMode = !!bulk;
      $$('[data-buy-mode]', root).forEach(function (b) { b.setAttribute('aria-checked', String((b.getAttribute('data-buy-mode') === 'bulk') === bulkMode)); });
      var help = $('[data-bulk-help]', root); if (help) help.hidden = !bulkMode;
      qty = bulkMode ? Math.max(qty, Math.min(p.bulk.moq, maxQty)) : (qty >= (p.bulk ? p.bulk.moq : Infinity) ? 1 : qty);
      $('[data-pdp-qty-val]', root).textContent = qty;
      paintPrice();
    }
    function paintPhotos() {
      var c = chosen.Colour, list = p.images.map(function (src, i) { return { src: src, colour: (p.imageColours || [])[i] || '' }; });
      if (c && list.some(function (x) { return x.colour === c; })) list = list.filter(function (x) { return x.colour === c || x.colour === ''; });
      $('[data-main-img]', root).src = '/' + list[0].src;
      var thumbs = $('.pdp-thumbs', root);
      if (thumbs) thumbs.innerHTML = list.length > 1 ? list.map(function (x, i) {
        return '<button type="button" data-thumb="' + esc(x.src) + '"' + (i === 0 ? ' aria-current="true"' : '') + '><img src="/' + esc(x.src) + '" alt="Photo ' + (i + 1) + '"></button>';
      }).join('') : '';
    }
    paintPrice();
    if (p.imageColours && p.imageColours.some(Boolean)) paintPhotos();   // start with the first colour's photos, not every colour's

    function sync() { var w = $('[data-wish]', root); if (w) w.classList.toggle('is-on', !!(A() && A().state.wishlist.indexOf(p.id) > -1)); }
    document.addEventListener('xo:account', sync); sync();

    root.addEventListener('click', function (e) {
      var t;
      if ((t = e.target.closest('[data-buy-mode]'))) { setMode(t.getAttribute('data-buy-mode') === 'bulk'); return; }
      if ((t = e.target.closest('[data-pdp-qty]'))) {
        var step = Number(t.getAttribute('data-pdp-qty')), min = bulkMode ? p.bulk.moq : 1;
        qty = Math.max(Math.min(min, maxQty), Math.min(maxQty, qty + step));
        $('[data-pdp-qty-val]').textContent = qty;
        paintPrice(); return; }
      if ((t = e.target.closest('[data-thumb]'))) {
        $('[data-main-img]', root).src = '/' + t.getAttribute('data-thumb');
        $$('[data-thumb]', root).forEach(function (b) { b.setAttribute('aria-current', b === t); });
        return;
      }
      if ((t = e.target.closest('[data-opt-pick]'))) {
        var box = t.closest('[data-opt]'), name = box.getAttribute('data-opt');
        chosen[name] = t.getAttribute('data-opt-pick');
        $$('[data-opt-pick]', box).forEach(function (b) { b.setAttribute('aria-pressed', b === t); });
        $('[data-opt-val]', box).textContent = chosen[name];
        box.classList.remove('opt--missing');
        if (name === 'Size') paintPrice();
        if (name === 'Colour') paintPhotos();
        return;
      }
      if (e.target.closest('[data-wish]')) { if (A()) A().toggleWish(p.id); return; }
      if (e.target.closest('[data-pdp-add]')) {
        var missing = p.options.filter(function (o) { return !chosen[o.name]; });
        if (missing.length) {
          missing.forEach(function (o) { var b = $('[data-opt="' + o.name.replace(/"/g, '') + '"]', root); if (b) b.classList.add('opt--missing'); });
          toast('Please choose a ' + missing[0].name.toLowerCase()); return;
        }
        addToList(p.id, qty, false, Object.assign({}, chosen));
      }
    });
    $('[data-pin-check]', root).addEventListener('submit', function (e) {
      e.preventDefault(); var f = e.target, out = $('[data-pin-out]', f);
      if (!f.reportValidity()) return;
      fetch('/api/pincode.php?pin=' + encodeURIComponent(f.elements.pin.value)).then(function (r) { return r.json(); })
        .then(function (d) { out.textContent = d.message; out.className = 'pin-out ' + (d.ok ? 'is-ok' : 'is-bad'); })
        .catch(function () { out.textContent = 'Could not check right now. Please try again in a moment.'; });
    });

    initReviews(p);
    var rel = $('[data-related]');
    if (rel) render(rel, PRODUCTS.filter(function (x) { return x.cat === p.cat && x.id !== p.id; })
      .concat(PRODUCTS.filter(function (x) { return x.cat !== p.cat; })).slice(0, 6));

    var ld = { '@context': 'https://schema.org', '@type': 'Product', name: p.name, image: p.images.map(function (i) { return location.origin + '/' + i; }),
      description: p.description || p.blurb, brand: { '@type': 'Brand', name: STORE.store_name || 'Xomexo' }, category: c.name,
      offers: { '@type': 'Offer', price: (p.price / 100).toFixed(2), priceCurrency: COUNTRY.currency, url: location.href,
        availability: p.inStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock' } };
    if (p.origin) ld.countryOfOrigin = p.origin;
    if (p.reviews) ld.aggregateRating = { '@type': 'AggregateRating', ratingValue: p.rating, reviewCount: p.reviews };
    var s = document.createElement('script'); s.type = 'application/ld+json'; s.textContent = JSON.stringify(ld); document.head.appendChild(s);
    return p;
  }

  function initReviews(p) {
    var host = $('[data-reviews]'); if (!host) return;
    fetch('/api/reviews.php?id=' + encodeURIComponent(p.id)).then(function (r) { return r.json(); }).then(function (d) {
      var bars = d.count ? [5, 4, 3, 2, 1].map(function (n) {
        var pct = Math.round((d.stars[n] || 0) * 100 / d.count);
        return '<div class="rv-bar"><span>' + n + ' star</span><span class="rv-track"><span style="width:' + pct + '%"></span></span><span>' + pct + '%</span></div>';
      }).join('') : '';
      host.innerHTML = '<div class="panel-head"><h2>Customer reviews</h2></div>' +
        '<div class="rv-wrap"><div class="rv-summary">' +
          (d.count ? '<p class="rv-avg">' + starsHTML(d.avg) + ' <b>' + d.avg.toFixed(1) + ' out of 5</b></p><p class="acct-note">' + d.count + ' verified review' + (d.count === 1 ? '' : 's') + '</p>' + bars
                   : '<p><b>No reviews yet.</b></p>') +
          '<p class="acct-note">Only customers who received this product can review it. ' +
            (d.canReview ? '<a class="link" href="/account.html#orders">Write your review</a>' : d.signedIn ? 'You can review it once it is delivered to you.' : '<a class="link" href="/account.html#signin">Sign in</a> to review products you have bought.') + '</p>' +
        '</div><div class="rv-list">' + (d.reviews.length ? d.reviews.map(function (r) {
          return '<article class="rv"><p class="rv-head">' + starsHTML(r.rating) + ' <b>' + esc(r.title || '') + '</b></p>' +
            '<p class="rv-meta">' + esc(r.name) + ' &middot; ' + esc(r.date) + ' &middot; <span class="rv-verified">Verified purchase</span></p><p>' + esc(r.body) + '</p></article>';
        }).join('') : '') + '</div></div>';
    }).catch(function () { host.hidden = true; });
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
        location.href = mailto(form.getAttribute('data-mail-subject'), 'Hello,\n\n' + lines.join('\n') + '\n\nThank you');
        toast('Opening your email app…');
      });
    });
  }

  /* Festivals and seasons: the server says what to dress up for today
     (window.XOMEXO_SEASON, from Admin > Festivals & seasons). Any page element
     can opt in with data-season-* hooks; with no festival it stays as written.
     Preview any festival with ?season=diwali-2027 or ?season-date=2027-10-25. */
  function applySeason(s, preview) {
    if (!s) return;
    document.documentElement.setAttribute('data-season', s.type || s.slug);
    document.documentElement.setAttribute('data-season-mode', s.mode || 'festival');
    var live = (s.products || []).map(byId).filter(Boolean).slice(0, 8);
    var fixUrl = function (u) { return u === '#festive' && !live.length ? '/products.html' : u; };
    $$('[data-season-hero]').forEach(function (hero) {
      var img = $('[data-season-img]', hero), h = $('[data-season-headline]', hero), sub = $('[data-season-sub]', hero), links = $('[data-season-links]', hero);
      if (img && s.image) { img.src = '/' + s.image; img.alt = s.name; img.style.objectPosition = '50% 50%'; }
      if (h) h.textContent = s.headline || s.name;
      if (sub) sub.textContent = s.announce || '';
      if (links && s.links && s.links.length) {
        var tpl = $$('a', links);
        links.innerHTML = '';
        s.links.forEach(function (l, i) {
          var a = (tpl[Math.min(i, tpl.length - 1)] || document.createElement('a')).cloneNode(false);
          a.textContent = l[0]; a.setAttribute('href', fixUrl(l[1])); links.appendChild(a);
        });
      }
    });
    $$('[data-season-announce]').forEach(function (el) { if (s.announce) el.textContent = s.announce; });
    $$('[data-season-edit]').forEach(function (sec) {
      var grid = $('[data-season-products]', sec), title = $('[data-season-edit-title]', sec);
      if (!live.length || !grid) { sec.hidden = true; return; }
      if (title) title.textContent = s.editTitle || s.name;
      render(grid, live, grid.hasAttribute('data-with-btn'));
      sec.hidden = false;
      paintList();
    });
    if (preview) toast('Previewing ' + (s.mode === 'sale' ? 'the ' + s.name + ' sale' : s.name) + ' (' + (s.day || s.until).slice(0, 4) + ')');
  }
  function initSeason() {
    var q = new URLSearchParams(location.search), slug = q.get('season'), date = q.get('season-date');
    if (!slug && !date) { applySeason(window.XOMEXO_SEASON, false); return; }
    fetch('/api/season.php?' + (slug ? 'slug=' + encodeURIComponent(slug) : 'date=' + encodeURIComponent(date)))
      .then(function (r) { return r.json(); })
      .then(function (d) { if (d.season) applySeason(d.season, true); else toast('No festival for that preview'); })
      .catch(function () { applySeason(window.XOMEXO_SEASON, false); });
  }

  // store details from Settings, wherever a page asks for them
  function initStoreFields() {
    $$('[data-store]').forEach(function (el) {
      var v = STORE[el.getAttribute('data-store')];
      if (v) el.textContent = v; else if (el.hasAttribute('data-store-hide')) (el.closest('[data-store-row]') || el).hidden = true;
    });
  }

  /* "Deliver to" pincode chip in the header, as Indian stores do. The pincode
     is remembered on this device and fills the delivery check on product pages. */
  var PIN_KEY = 'xomexo.pin.v1';
  function savedPin() { try { return JSON.parse(localStorage.getItem(PIN_KEY)) || null; } catch (e) { return null; } }
  function initPinChip() {
    var chip = $('[data-pin-chip]'); if (!chip) return;
    var label = $('[data-pin-label]', chip), pop = null;
    function paint() {
      var s = savedPin();
      label.textContent = s ? s.pin : 'your pincode';
      chip.classList.toggle('is-bad', !!(s && !s.ok));
      chip.title = s ? s.message : 'Check delivery to your pincode';
    }
    function close() { if (pop) { pop.remove(); pop = null; chip.setAttribute('aria-expanded', 'false'); } }
    chip.addEventListener('click', function (e) {
      e.stopPropagation();
      if (pop) { close(); return; }
      pop = document.createElement('form');
      pop.className = 'pin-pop'; pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', 'Delivery pincode');
      var s = savedPin();
      pop.innerHTML = '<p class="pin-pop-title">Where should we deliver?</p>' +
        '<div><input class="field" name="pin" inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" placeholder="6-digit pincode" required value="' + (s ? esc(s.pin) : '') + '">' +
        '<button class="btn btn--blue btn--sm" type="submit">Apply</button></div><p class="pin-out" data-pin-msg>' + (s ? esc(s.message) : 'We deliver to most of India, with cash on delivery.') + '</p>';
      chip.parentNode.appendChild(pop); chip.setAttribute('aria-expanded', 'true');
      pop.elements.pin.focus();
      pop.addEventListener('click', function (ev) { ev.stopPropagation(); });
      pop.addEventListener('submit', function (ev) {
        ev.preventDefault(); if (!pop.reportValidity()) return;
        var pin = pop.elements.pin.value, msg = $('[data-pin-msg]', pop);
        fetch('/api/pincode.php?pin=' + encodeURIComponent(pin)).then(function (r) { return r.json(); }).then(function (d) {
          try { localStorage.setItem(PIN_KEY, JSON.stringify({ pin: pin, ok: d.ok, message: d.message })); } catch (e2) {}
          msg.textContent = d.message; msg.className = 'pin-out ' + (d.ok ? 'is-ok' : 'is-bad');
          paint(); if (d.ok) setTimeout(close, 1200);
        }).catch(function () { msg.textContent = 'Could not check right now. Please try again.'; });
      });
    });
    document.addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    paint();
    var pdpPin = $('#pin-in'), s0 = savedPin();
    if (pdpPin && s0) { pdpPin.value = s0.pin; var out = $('[data-pin-out]'); if (out) { out.textContent = s0.message; out.className = 'pin-out ' + (s0.ok ? 'is-ok' : 'is-bad'); } }
  }

  // "Chat on WhatsApp", shown only when a support phone is set in Store settings
  function initWhatsApp() {
    if (!INDIA) return;   // an Indian habit; other stores show the phone on the contact page
    var phone = String(STORE.support_phone || '').replace(/\D/g, '').slice(-10);
    if (!/^[6-9]\d{9}$/.test(phone) || $('.wa-float')) return;
    var a = document.createElement('a');
    a.className = 'wa-float'; a.href = 'https://wa.me/91' + phone + '?text=' + encodeURIComponent('Hello, I have a question about Xomexo');
    a.target = '_blank'; a.rel = 'noopener'; a.setAttribute('aria-label', 'Chat with us on WhatsApp');
    a.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 0 0-7.7 13.6L3 21l4.5-1.2A9 9 0 1 0 12 3z"/><path d="M8.8 8.2c.2-.4.4-.4.7-.4h.5c.2 0 .4 0 .6.5l.7 1.6c.1.2 0 .4-.1.6l-.5.6c-.1.1-.2.3 0 .5.5.9 1.3 1.7 2.3 2.2.2.1.4.1.5 0l.6-.7c.2-.2.4-.2.6-.1l1.6.8c.2.1.4.2.4.4 0 .5-.2 1.2-.8 1.5-.6.4-1.6.5-3.3-.3a8.3 8.3 0 0 1-3.6-3.6c-.6-1.3-.5-2.2-.2-2.8z"/></svg>';
    document.body.appendChild(a);
  }

  /* Country stores. Each country has its own store on its own subdomain
     (au., in., us.xomexo.com). The visitor's country is guessed from their
     device's time zone (no location lookup, nothing leaves the browser):
       - xomexo.com sends everyone on to their store (or the one they chose
         before; Australia when the guess is another country);
       - on a first visit to a store, a visitor from another store's country
         is taken there and asked whether to stay (with the other stores listed);
       - a visitor from a country we do not deliver to is asked to choose.
     Nothing is remembered until the visitor answers; then their choice is kept
     for a year across every xomexo.com store (cookie xo_pick). The header and
     footer switches reopen the chooser.
     Test a guess with ?xo-detect=in (or us, au, gb). */
  var STORE_COOKIE = 'xo_pick';   // set only when the visitor chooses (answers "Stay in ...?", picks a store)
  function place(name) { return name === 'United States' ? 'the United States' : name; }   // "delivery in the United States"
  var TZ_US = /^(America\/(New_York|Chicago|Denver|Los_Angeles|Phoenix|Anchorage|Adak|Boise|Detroit|Juneau|Sitka|Yakutat|Nome|Metlakatla|Menominee|Indiana\/.+|Kentucky\/.+|North_Dakota\/.+)|Pacific\/Honolulu|US\/.+)$/;
  function guessCountry() {
    var forced = new URLSearchParams(location.search).get('xo-detect');
    if (forced) return (COUNTRY.all || []).some(function (x) { return x.code === forced.toLowerCase(); }) ? forced.toLowerCase() : 'other';
    var tz = '';
    try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
    if (/^Asia\/(Kolkata|Calcutta)$/.test(tz)) return 'in';
    if (/^Australia\//.test(tz)) return 'au';
    if (TZ_US.test(tz)) return 'us';
    if (tz) return 'other';
    var lang = (navigator.language || '').toLowerCase();
    return lang === 'en-in' || lang.indexOf('hi') === 0 ? 'in' : lang === 'en-au' ? 'au' : 'other';
  }
  function chosenStore() {
    var m = document.cookie.match(/(?:^|; )xo_pick=([a-z]{2})/);
    if (m) return m[1];
    try { return localStorage.getItem('xomexo.pick.v1'); } catch (e) { return null; }
  }
  function rememberStore(cc) {
    var shared = /(^|\.)xomexo\.com$/.test(location.hostname) ? '; domain=.xomexo.com' : '';
    document.cookie = STORE_COOKIE + '=' + cc + '; path=/; max-age=31536000; samesite=lax' + shared + (location.protocol === 'https:' ? '; secure' : '');
    try { localStorage.setItem('xomexo.pick.v1', cc); } catch (e) {}
  }
  var chooser = null;
  function closeChooser() {
    if (!chooser) return;
    chooser.remove(); chooser = null;
    document.body.style.overflow = '';
    rememberStore(COUNTRY.code);   // closing it means staying here
  }
  function openChooser(guess, moved) {
    if (chooser) return;
    var all = COUNTRY.all || [], here = COUNTRY.code;
    var g = all.filter(function (x) { return x.code === guess; })[0];
    var lede = '';
    if (moved) lede = 'It looks like you are in ' + esc(place(COUNTRY.name)) + ', so we have brought you to Xomexo ' + esc(COUNTRY.name) + ': prices in ' + esc(COUNTRY.currency) + ', delivery in ' + esc(place(COUNTRY.name)) + '. Shopping for somewhere else? Choose its store below.';
    else if (g && g.code !== here && g.open) lede = 'It looks like you are in ' + esc(place(g.name)) + '. Xomexo ' + esc(g.name) + ' shows prices in ' + esc(g.currency) + ' and delivers there.';
    else if (g && g.code !== here) lede = 'It looks like you are in ' + esc(place(g.name)) + '. Xomexo ' + esc(g.name) + ' opens soon. Until then, this store delivers within ' + esc(place(COUNTRY.name)) + ' only.';
    else if (guess === 'other') lede = 'We deliver to the countries below. Choose the store for where your order is going.';
    else lede = 'Each country has its own store, prices and delivery. Choose where your order is going.';
    var rows = all.map(function (x) {
      var status = x.code === here ? '<span class="ctry-here">You are here</span>'
        : x.open ? '<a class="btn btn--line btn--sm" href="' + esc(storeHref(x)) + '" data-pick="' + esc(x.code) + '">Go to store</a>'
        : '<span class="ctry-act"><span class="ctry-soon">Opening soon</span> <a class="link" href="mailto:' + esc(INBOX) + '?subject=' + encodeURIComponent('Tell me when Xomexo ' + x.name + ' opens') + '">Tell me when it opens</a></span>';
      return '<li class="ctry-row' + (x.code === guess ? ' is-guess' : '') + '"><span class="ctry-name"><b>' + esc(x.name) + '</b><small>' + esc(x.currency) + '</small></span>' + status + '</li>';
    }).join('');
    var go = g && g.code !== here && g.open ? '<a class="btn btn--blue btn--block" href="' + esc(storeHref(g)) + '" data-pick="' + esc(g.code) + '">Go to Xomexo ' + esc(g.name) + '</a>' : '';
    chooser = document.createElement('div');
    chooser.className = 'ctry-scrim';
    chooser.innerHTML = '<div class="ctry-pop" role="dialog" aria-modal="true" aria-labelledby="ctry-title">' +
      '<button class="drawer-close" type="button" data-ctry-close aria-label="Close">&times;</button>' +
      '<h2 id="ctry-title">' + (moved ? 'Stay in Xomexo ' + esc(COUNTRY.name) + '?' : 'Choose your store') + '</h2><p class="ctry-lede">' + lede + '</p>' +
      (moved ? '<button class="btn btn--blue btn--block" type="button" data-ctry-close>Yes, stay in Xomexo ' + esc(COUNTRY.name) + '</button>' : '') +
      '<ul class="ctry-list' + (moved ? ' ctry-list--after' : '') + '">' + rows + '</ul>' + go +
      (moved ? '' : '<button class="btn btn--line btn--block" type="button" data-ctry-close>Stay on Xomexo ' + esc(COUNTRY.name) + '</button>') + '</div>';
    document.body.appendChild(chooser);
    document.body.style.overflow = 'hidden';
    var first = moved ? $('.btn--blue[data-ctry-close]', chooser) : ($('[data-pick]', chooser) || $('[data-ctry-close]', chooser)); if (first) first.focus();
    chooser.addEventListener('click', function (e) {
      var pick = e.target.closest('[data-pick]');
      if (pick) { rememberStore(pick.getAttribute('data-pick')); return; }   // the link carries on to that store
      if (e.target === chooser || e.target.closest('[data-ctry-close]')) closeChooser();
    });
  }
  function openStore(cc) { return (COUNTRY.all || []).filter(function (x) { return x.code === cc && x.open; })[0] || null; }
  // the same page in another store: https://in.xomexo.com/products.html?c=towels (or ?country=in on a dev machine)
  function storeHref(x, extra) {
    var q = new URLSearchParams(location.search);
    ['xo-detect', 'xo-moved', 'country'].forEach(function (k) { q.delete(k); });
    if (extra) q.set('xo-moved', extra);
    var path = location.pathname + (q.toString() ? '?' + q : '') + location.hash;
    if (/^https?:/.test(x.url)) return x.url.replace(/\/$/, '') + path;
    q.set('country', x.code);   // dev: the store comes from ?country=
    return location.pathname + '?' + q + location.hash;
  }
  function initStoreChooser() {
    document.addEventListener('click', function (e) { if (e.target.closest('[data-store-chooser]')) { e.preventDefault(); openChooser(guessCountry()); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeChooser(); });
    if (!COUNTRY.all || (COUNTRY.stores || []).length < 2) return;   // one store open: nothing to choose
    var params = new URLSearchParams(location.search), forced = params.has('xo-detect');
    if (params.has('xo-moved')) {   // we brought them here: ask (nothing is remembered until they answer)
      var why = params.get('xo-moved');
      params.delete('xo-moved');
      history.replaceState(null, '', location.pathname + (params.toString() ? '?' + params : '') + location.hash);
      setTimeout(function () { if (why === 'other') openChooser('other'); else openChooser(COUNTRY.code, true); }, 300);
      return;
    }
    var bare = /^(www\.)?xomexo\.com$/i.test(location.hostname);
    var chosen = forced ? null : openStore(chosenStore());
    var guess = guessCountry(), guessed = openStore(guess);
    // On the live site the inline script in each page's <head> makes these moves
    // before anything is drawn; this is the same rule, for dev machines and as a fallback.
    if (bare) {   // xomexo.com: on to the visitor's own store, and ask there
      var to = chosen || guessed || openStore(COUNTRY.code);
      if (to) location.replace(storeHref(to, chosen ? '' : (guessed ? 'auto' : 'other')));
      return;
    }
    if (chosen) return;                                            // they chose before: stay wherever they are now
    if (guessed && guessed.code !== COUNTRY.code) { location.replace(storeHref(guessed, 'auto')); return; }
    if (guess === COUNTRY.code) return;                            // already in their own store: nothing to ask
    setTimeout(function () { openChooser(guess); }, 400);          // a country we do not deliver to: ask
  }

  window.XOMEXO = { repaint: function () { paintList(); }, toast: toast, openList: openList, closeList: closeList, clearList: function () { writeList([]); }, add: addToList };

  /* ----------------------------------------------------------------- init */

  document.addEventListener('DOMContentLoaded', function () {
    try { ['xomexo.cart.v1', 'xomexo.bag.v1', 'manteau.bag.v1', 'xomexo.list.v1'].forEach(function (k) { localStorage.removeItem(k); }); } catch (e) {}

    initStoreChooser();   // first: it may send the visitor to their own store, and it reads the address before the listing tidies it
    initCatStrip();
    initCats();
    initRows();
    initSeason();
    initListing();
    initProduct();
    initForms();
    initStoreFields();
    initPinChip();
    initWhatsApp();
    paintList();
    $$('[data-year]').forEach(function (el) { el.textContent = new Date().getFullYear(); });

    document.addEventListener('click', function (e) {
      var t;
      if ((t = e.target.closest('[data-add]'))) { addToList(t.getAttribute('data-add'), 1); return; }
      if (e.target.closest('[data-open-list]')) { openList(); return; }
      if (e.target.closest('[data-close-list]') || e.target.closest('[data-scrim]')) { closeList(); return; }
      if ((t = e.target.closest('[data-qty-inc]'))) { setQty(t.getAttribute('data-qty-inc'), 1); return; }
      if ((t = e.target.closest('[data-qty-dec]'))) { setQty(t.getAttribute('data-qty-dec'), -1); return; }
      if ((t = e.target.closest('[data-remove]'))) { removeLine(t.getAttribute('data-remove')); return; }
      if (e.target.closest('[data-copy-list]')) {
        var text = listAsText(readList(), null);
        if (navigator.clipboard) navigator.clipboard.writeText(text).then(function () { toast('List copied. Paste it into WhatsApp to ask us about it.'); }, function () { toast('Could not copy. Please use Place order instead.'); });
      }
    });
    document.addEventListener('change', function (e) { if (e.target.name === 'addr') syncNewAddress(); });
    // the drawer may have been opened before the account loaded
    document.addEventListener('xo:account', function () { var d = $('[data-drawer]'); if (d && d.classList.contains('is-open') && !$('[data-co-new] input:focus')) paintCheckout(); });
    document.addEventListener('xo:rewards', function () { paintList(); });

    var listForm = $('[data-list-form]');
    if (listForm) listForm.addEventListener('submit', function (e) { e.preventDefault(); placeOrder(listForm); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeList(); });
  });
})();
