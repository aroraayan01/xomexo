/* Xomexo — front-end behaviour. No framework, no build step.

   There are deliberately no prices. Customers build a list, send it to
   hello@xomexo.com from their own email app (a mailto link, so there is no
   backend to run), and we reply with a quote and delivery time for their
   pincode. The contact and newsletter forms work the same way. */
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
  var TAGS = {
    'New':       { text: 'NEW',         cls: 'chip--new' },
    'Trending':  { text: 'TRENDING', cls: 'chip--trending' },
    'Gift pick': { text: 'GIFT PICK', cls: 'chip--gift' }
  };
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
  function tagChip(tag) {
    if (!tag) return '';
    var t = TAGS[tag] || { text: tag, cls: '' };
    return '<span class="chip ' + t.cls + '">' + esc(t.text) + '</span>';
  }

  /* ----------------------------------------------------------------- list */

  function readList() {
    try { return (JSON.parse(localStorage.getItem(LIST_KEY)) || []).filter(function (l) { return byId(l.id); }); }
    catch (e) { return []; }
  }
  function writeList(lines) {
    try { localStorage.setItem(LIST_KEY, JSON.stringify(lines)); } catch (e) { /* private mode */ }
    paintList(lines);
  }
  function addToList(id, qty) {
    var p = byId(id); if (!p) return;
    var lines = readList(), hit = lines.filter(function (l) { return l.id === id; })[0];
    if (hit) hit.qty += qty || 1; else lines.push({ id: id, qty: qty || 1 });
    writeList(lines);
    toast(p.name + ' added to your list');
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
      b.textContent = inList ? 'Added to list ✓' : 'Add to list';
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
        '<p>' + (rw.length ? 'Add some products and your reward is applied when we confirm your order.' : 'Add anything you like and send us the whole list in one go.') + '</p>' +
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

  function listAsText(lines, who) {
    var text = 'Hello Xomexo,\n\nPlease send me a quote and delivery time for:\n\n' +
      lines.map(function (l, i) {
        var p = byId(l.id);
        return (i + 1) + '. ' + p.name + '  x ' + l.qty + '\n   ' + location.origin + '/product.html?id=' + p.id;
      }).join('\n') + '\n';
    var rw = rewards();
    if (rw.length) text += '\nRewards to apply (one per order):\n' +
      rw.map(function (r) { return '- ' + r.label + ' (code ' + r.code + ')'; }).join('\n') + '\n';
    var deal = window.XOMEXO_DEAL;
    if (deal && lines.some(function (l) { return l.id === deal.id; })) {
      text += '\nDeal of the day (' + deal.date + '): ' + byId(deal.id).name + ', ' + deal.perk.charAt(0).toLowerCase() + deal.perk.slice(1) + '\n';
    }
    if (who) text += '\nName: ' + who.name + '\nPhone: ' + who.phone + '\nPincode: ' + who.pincode + '\n';
    return text + '\nThank you';
  }

  /* --------------------------------------------------------------- drawer */

  function openList() {
    var d = $('[data-drawer]'); if (!d) return;
    paintList();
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

  function cardHTML(p) {
    var href = 'product.html?id=' + p.id;
    return '<article class="card reveal">' +
      '<a class="card-media" href="' + href + '">' +
        tagChip(p.tag) +
        '<img src="' + p.img + '" alt="' + esc(p.name) + '" loading="lazy" style="object-position:' + p.imgPos + '">' +
      '</a>' +
      '<div class="card-body">' +
        '<span class="card-cat">' + esc(cat(p.cat).name) + '</span>' +
        '<h3 class="card-name"><a href="' + href + '">' + esc(p.name) + '</a></h3>' +
        '<span class="card-spec">' + esc(p.details[0][1]) + '</span>' +
        '<span class="qc" title="Inspected before dispatch"><svg class="tick-ico" viewBox="0 0 16 16" aria-hidden="true"><path d="M3.5 8.5l3 3 6-7"/></svg>Xomexo Checked</span>' +
        '<p class="card-blurb">' + esc(p.blurb) + '</p>' +
        '<button class="btn btn--sm btn--block add-btn" type="button" data-add="' + p.id + '">Add to list</button>' +
      '</div></article>';
  }

  function render(el, list) {
    el.innerHTML = list.map(cardHTML).join('');
    reveal(el);
  }

  /* product rows: data-products="id,id" | data-products-cat="kitchen" | data-products-tag="New" */
  function initRows() {
    $$('[data-products], [data-products-cat], [data-products-tag]').forEach(function (el) {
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
        return '<a class="cat reveal" href="products.html?c=' + c.id + '" style="background:' + c.tint + '">' +
          '<div class="cat-img"><img src="' + lead.img + '" alt="" loading="lazy" style="object-position:' + lead.imgPos + '"></div>' +
          '<h3>' + esc(c.name) + '</h3><span>' + items.length + (items.length === 1 ? ' product' : ' products') + '</span></a>';
      }).join('');
      reveal(el);
    });
  }

  /* round category icons across the top of the homepage */
  function initCatStrip() {
    $$('[data-cat-strip]').forEach(function (el) {
      el.innerHTML =
        '<button type="button" data-open-spin><span class="cat-dot cat-dot--ico" style="background:#ffe3ef;color:#e0126f"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 3.5v17M3.5 12h17M6 6l12 12M18 6L6 18"/></svg></span>Spin &amp; Win</button>' +
        '<a href="#deal"><span class="cat-dot cat-dot--ico" style="background:#ffe9e9;color:#e8323c"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 3L5 13.5h6L10 21l9-11h-6z"/></svg></span>Today&rsquo;s Deal</a>' +
        CATS.map(function (c) {
          var lead = PRODUCTS.filter(function (p) { return p.cat === c.id; })[0];
          return '<a href="products.html?c=' + c.id + '"><span class="cat-dot" style="background:' + c.tint + '"><img src="' + lead.img + '" alt="" loading="lazy" style="object-position:' + lead.imgPos + '"></span>' + esc(c.name) + '</a>';
        }).join('') +
        '<a href="products.html"><span class="cat-dot cat-dot--ico" style="background:#e3eaff;color:#2340ff"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.2"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.2"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.2"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.2"/></svg></span>All Products</a>';
    });
  }

  /* banner carousel: scroll-snap track, dots, arrows, auto-advance */
  function initCarousel() {
    $$('[data-carousel]').forEach(function (root) {
      var track = $('.slides', root), slides = $$('.slide', root), dots = $('.car-dots', root);
      if (!track || slides.length < 2) return;
      var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches, i = 0, timer = null;
      dots.innerHTML = slides.map(function (_, n) { return '<button type="button" aria-label="Show banner ' + (n + 1) + '"></button>'; }).join('');
      var dotEls = $$('button', dots);
      function show(n) { i = (n + slides.length) % slides.length; track.scrollTo({ left: slides[i].offsetLeft - track.offsetLeft, behavior: reduce ? 'auto' : 'smooth' }); }
      function mark() {
        var n = Math.round(track.scrollLeft / track.clientWidth);
        i = Math.max(0, Math.min(slides.length - 1, n));
        dotEls.forEach(function (d, k) { d.setAttribute('aria-current', k === i); });
      }
      function play() { if (!reduce) { stop(); timer = setInterval(function () { show(i + 1); }, 5000); } }
      function stop() { clearInterval(timer); timer = null; }
      track.addEventListener('scroll', function () { window.requestAnimationFrame(mark); }, { passive: true });
      dotEls.forEach(function (d, k) { d.addEventListener('click', function () { show(k); play(); }); });
      var prev = $('.car-arrow--prev', root), next = $('.car-arrow--next', root);
      if (prev) prev.addEventListener('click', function () { show(i - 1); play(); });
      if (next) next.addEventListener('click', function () { show(i + 1); play(); });
      root.addEventListener('mouseenter', stop); root.addEventListener('mouseleave', play);
      root.addEventListener('focusin', stop); root.addEventListener('focusout', play);
      document.addEventListener('visibilitychange', function () { document.hidden ? stop() : play(); });
      mark(); play();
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

      if (list.length) render(grid, list);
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
      '<div class="pdp-media">' + tagChip(p.tag) +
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
        '<div class="pdp-note"><strong>How ordering works:</strong> add what you need to your list and send it to us. We reply within one working day with a quote and delivery time for your pincode. Cash on delivery is available.</div>' +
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

  /* --------------------------------------------------------------- reveal */

  var io = 'IntersectionObserver' in window ? new IntersectionObserver(function (es) {
    es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } });
  }, { rootMargin: '0px 0px -5% 0px' }) : null;

  function reveal(root) {
    $$('.reveal', root || document).forEach(function (n, i) {
      if (!io) { n.classList.add('is-in'); return; }
      n.style.transitionDelay = (i % 4) * 60 + 'ms';
      io.observe(n);
    });
  }

  // the fun layer (fun.js) repaints the list and raises toasts through this
  window.XOMEXO = { repaint: function () { paintList(); }, toast: toast, openList: openList, clearList: function () { writeList([]); } };

  /* ----------------------------------------------------------------- init */

  document.addEventListener('DOMContentLoaded', function () {
    // retired keys from the sites that lived on this domain before
    try { ['xomexo.cart.v1', 'xomexo.bag.v1', 'manteau.bag.v1'].forEach(function (k) { localStorage.removeItem(k); }); } catch (e) {}

    initCatStrip();
    initCarousel();
    initCats();
    initRows();
    initListing();
    var pdpQty = initProduct();
    initForms();
    paintList();
    reveal();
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
        var text = listAsText(readList());
        if (navigator.clipboard) navigator.clipboard.writeText(text).then(function () { toast('List copied. Paste it into WhatsApp or email.'); if (window.XOMEXO_AFTER_ORDER) setTimeout(window.XOMEXO_AFTER_ORDER, 400); }, function () { toast('Could not copy. Please use Send instead.'); });
        return;
      }
    });

    var listForm = $('[data-list-form]');
    if (listForm) listForm.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!listForm.reportValidity()) return;
      var who = { name: listForm.elements.name.value.trim(), phone: listForm.elements.phone.value.trim(), pincode: listForm.elements.pincode.value.trim() };
      location.href = mailto('Quote request (' + readList().length + ' items)', listAsText(readList(), who));
      toast('Opening your email app with your list…');
      if (window.XOMEXO_AFTER_ORDER) setTimeout(function () { closeList(); window.XOMEXO_AFTER_ORDER(); }, 700);
    });

    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeList(); });
  });
})();
