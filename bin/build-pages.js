// Builds the storefront pages, one version per country.
//   node bin/build-pages.js
// Australia (the default store) is written to the site root; every other
// country to c/<code>/ (c/in/, c/us/). .htaccess serves c/in/ on in.xomexo.com
// and c/us/ on us.xomexo.com, and bin/dev-router.php does the same locally
// with ?country=in. Edit this file, not the generated .html, then run it again.
// Prices, the catalogue, payment methods and address rules come from
// api/catalog.php at run time; this file holds the words and the layout.
const fs = require('fs');
const path = require('path');
const ROOT = path.join(__dirname, '..');
const V = 'p13';   // asset cache version: bump when CSS or JS changes
const YEAR = new Date().getFullYear();
const UPDATED = '2 December 2026';
// MULTI_STORE: true once more than one store is open: puts back the early redirect
// to the visitor's store and the country switch in the header and footer.
const MULTI_STORE = false;
const EARLY = "<script>/* send the visitor to their own country store before anything is drawn (see initStoreChooser in main.js) */\n(function () {\n  var h = location.hostname.toLowerCase(), sub = h.match(/^(au|in|us)\\.xomexo\\.com$/), bare = /^(www\\.)?xomexo\\.com$/.test(h);\n  if (!sub && !bare) return;\n  var q = new URLSearchParams(location.search);\n  if (q.has('xo-moved')) return;\n  var STORES = ['au', 'in', 'us'], forced = q.get('xo-detect');\n  var pick = forced ? null : (document.cookie.match(/(?:^|; )xo_pick=([a-z]{2})/) || [])[1];\n  if (STORES.indexOf(pick) < 0) pick = null;\n  var g = forced;\n  if (!g) {\n    var tz = ''; try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}\n    g = /^Asia\\/(Kolkata|Calcutta)$/.test(tz) ? 'in' : /^Australia\\//.test(tz) ? 'au'\n      : /^(America\\/(New_York|Chicago|Denver|Los_Angeles|Phoenix|Anchorage|Adak|Boise|Detroit|Juneau|Sitka|Yakutat|Nome|Metlakatla|Menominee|Indiana\\/.+|Kentucky\\/.+|North_Dakota\\/.+)|Pacific\\/Honolulu|US\\/.+)$/.test(tz) ? 'us' : 'other';\n  }\n  var to = null, why = '';\n  if (bare) { to = pick || (STORES.indexOf(g) > -1 ? g : 'au'); why = pick ? '' : (STORES.indexOf(g) > -1 ? 'auto' : 'other'); }\n  else if (!pick && STORES.indexOf(g) > -1 && g !== sub[1]) { to = g; why = 'auto'; }\n  if (!to) return;\n  q.delete('xo-detect'); q.delete('country');\n  if (why) q.set('xo-moved', why);\n  document.documentElement.style.visibility = 'hidden';\n  location.replace('https://' + to + '.xomexo.com' + location.pathname + (q.toString() ? '?' + q : '') + location.hash);\n})();</script>";
// Each store's public address. AU_ON_BARE_DOMAIN = true would make xomexo.com
// itself the Australian store's address (it was, before the subdomains existed).
const AU_ON_BARE_DOMAIN = false;
const hostFor = (cc) => (cc === 'au' && AU_ON_BARE_DOMAIN ? 'https://xomexo.com/' : 'https://' + cc + '.xomexo.com/');

// ------------------------------------------------------------ country copy
const C = {
  au: {
    lang: 'en-AU', flavour: 'australia', area: 'AU', name: 'Australia', cur: 'AUD',
    tagline: 'Leather, bedding and towels',
    announce: 'Every piece checked by hand',
    announceTail: 'Australia-wide delivery',
    heroImg: 'assets/img/cat/washed-cotton-duvet-cover-set-2.jpg', heroAlt: 'A bed made up in white washed cotton in a bright room',
    heroHead: 'Leather, linen and towels, checked by hand',
    metaDesc: 'Xomexo: leather bags and accessories, duvet covers and towels at fair prices, in Australian dollars with GST included. Every piece is checked by hand before it ships Australia-wide.',
    ogDesc: 'Leather goods, duvet covers and towels, checked by hand before they ship. Australia-wide delivery.',
    footerAbout: 'Leather goods, duvet covers and towels at fair prices. Every piece is checked by hand before it ships, Australia-wide.',
    footerPlace: 'Australia',
    pay: ['Visa', 'Mastercard', 'PayID', 'Bank transfer'],
    postal: 'postcode', Postal: 'Postcode', phone: 'Mobile number', city: 'Suburb',
    phoneAttrs: 'inputmode="tel" pattern="(\\+?61|0)?\\s?4[0-9 ]{8,11}" title="An Australian mobile, e.g. 0412 345 678" autocomplete="tel"',
    postalAttrs: 'inputmode="numeric" pattern="[0-9]{4}" maxlength="4" title="A 4-digit postcode" autocomplete="postal-code"',
    contactBy: 'email you', currency: 'Australian dollars', taxNote: 'Prices are in Australian dollars and include GST.',
    gifting: 'Gifting', giftingLede: 'Client and staff gifts, wedding parties and end-of-year thank-yous. Tell us what you need and we send a quote.',
    bulkExample: 'For example: 20 card holders and 20 Turkish towels, gift wrapped.',
    deliverWhere: 'We deliver to addresses across Australia, including PO boxes for small parcels. Remote areas can take a few days longer; we tell you when we confirm your order.',
    deliveryCharge: 'Delivery is worked out for your postcode and shown in your order confirmation, with the total, before you pay.',
    payHow: 'by card (Visa or Mastercard) through a secure payment link we email you, or by PayID or bank transfer',
    lawRights: 'Our goods come with guarantees that cannot be excluded under the Australian Consumer Law. You are entitled to a replacement or refund for a major failure and compensation for any other reasonably foreseeable loss or damage. You are also entitled to have the goods repaired or replaced if they fail to be of acceptable quality and the failure does not amount to a major failure.',
    lawGoverning: 'These terms are governed by the laws in force in Australia.',
    privacyLaw: 'It follows the Privacy Act 1988 and the Australian Privacy Principles.',
    privacyComplain: 'If you are not happy with how we handle a privacy concern, you can contact the Office of the Australian Information Commissioner (oaic.gov.au).',
    complaints: 'Complaints',
    returnsExtra: 'Change of mind: unused items in their original packing can be returned within the same window; we refund the item price once it is back with us, and the return postage is yours.',
  },
  in: {
    lang: 'en-IN', flavour: 'india', area: 'IN', name: 'India', cur: 'INR',
    tagline: 'Made for Indian homes',
    announce: 'Every piece checked by hand',
    announceTail: 'Cash on delivery across India',
    heroImg: 'assets/img/cat/cotton-percale-duvet-cover-set-1.jpg', heroAlt: 'A wooden bed made up in crisp cotton, warm morning light',
    heroHead: 'Made for Indian homes',
    metaDesc: 'Xomexo: leather bags and accessories, duvet covers and towels at honest prices. Every piece is checked by hand before it ships. Cash on delivery across India.',
    ogDesc: 'Leather goods, duvet covers and towels, checked by hand before they ship. Delivered across India.',
    footerAbout: 'Leather goods, duvet covers and towels for Indian homes, at honest prices. Every piece is checked by hand before it ships. Delivering all over India.',
    footerPlace: 'Proudly Indian',
    pay: ['UPI', 'Cards', 'Net Banking', 'Cash on Delivery'],
    postal: 'pincode', Postal: 'Pincode', phone: 'Mobile number', city: 'City',
    phoneAttrs: 'inputmode="numeric" pattern="[6-9][0-9]{9}" title="A 10-digit Indian mobile number" autocomplete="tel-national"',
    postalAttrs: 'inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" title="A 6-digit pincode" autocomplete="postal-code"',
    contactBy: 'call or WhatsApp you', currency: 'rupees', taxNote: 'Prices are in rupees and include GST.',
    gifting: 'Shaadi &amp; Gifting', giftingLede: 'Return gifts, office gifting, weddings and festivals. Tell us what you need and we send a bulk quote.',
    bulkExample: 'For example: 50 card holders and 50 hand towels.',
    deliverWhere: 'We deliver to most pincodes in India. Check yours on any product page; if we cannot reach it, we say so before you order.',
    deliveryCharge: 'Any delivery charge is confirmed with your order, before you pay, so there are no surprises at the door.',
    payHow: 'cash on delivery, or online by UPI, card or net banking through a payment link we send',
    lawRights: 'Nothing in these terms limits your rights under the Consumer Protection Act, 2019.',
    lawGoverning: 'These terms are governed by the laws of India.',
    privacyLaw: 'It is written for India and follows the Digital Personal Data Protection Act, 2023.',
    privacyComplain: '',
    complaints: 'Grievance officer',
    returnsExtra: '',
  },
  us: {
    lang: 'en-US', flavour: 'america', area: 'US', name: 'United States', cur: 'USD',
    tagline: 'Leather, bedding and towels',
    announce: 'Every piece checked by hand',
    announceTail: 'Shipping across the US',
    heroImg: 'assets/img/cat/washed-cotton-duvet-cover-set-2.jpg', heroAlt: 'A bed made up in white washed cotton in a bright room',
    heroHead: 'Leather, linen and towels, checked by hand',
    metaDesc: 'Xomexo: leather bags and accessories, duvet covers and towels at fair prices in US dollars. Every piece is checked by hand before it ships.',
    ogDesc: 'Leather goods, duvet covers and towels, checked by hand before they ship across the US.',
    footerAbout: 'Leather goods, duvet covers and towels at fair prices. Every piece is checked by hand before it ships across the US.',
    footerPlace: 'United States',
    pay: ['Visa', 'Mastercard', 'American Express'],
    postal: 'ZIP code', Postal: 'ZIP code', phone: 'Phone number', city: 'City',
    phoneAttrs: 'inputmode="tel" pattern="(\\+?1)?[\\s(-]*[2-9][0-9()\\s-]{9,13}" title="A 10-digit US phone number" autocomplete="tel"',
    postalAttrs: 'inputmode="numeric" pattern="[0-9]{5}" maxlength="5" title="A 5-digit ZIP code" autocomplete="postal-code"',
    contactBy: 'email you', currency: 'US dollars', taxNote: 'Prices are in US dollars. Sales tax, where it applies, is added in your order confirmation.',
    gifting: 'Gifting', giftingLede: 'Client and team gifts, wedding parties and holiday thank-yous. Tell us what you need and we send a quote.',
    bulkExample: 'For example: 20 card holders and 20 Turkish towels, gift wrapped.',
    deliverWhere: 'We ship to addresses in the 50 states and Washington, D.C. Alaska and Hawaii can take a few days longer; we tell you when we confirm your order.',
    deliveryCharge: 'Shipping is worked out for your ZIP code and shown in your order confirmation, with any sales tax and the total, before you pay.',
    payHow: 'by card through a secure payment link we email you',
    lawRights: 'Nothing in these terms limits any rights you have under the consumer protection laws of your state.',
    lawGoverning: 'These terms are governed by the laws of the United States and of the state in which you live, where those laws apply.',
    privacyLaw: 'If you live in a state with a consumer privacy law, such as California, you have the rights that law gives you, and you can use them by writing to us.',
    privacyComplain: '',
    complaints: 'Complaints',
    returnsExtra: 'Change of mind: unused items in their original packing can be returned within the same window; we refund the item price once it is back with us, and the return shipping is yours.',
  },
};
const ORDER = ['au', 'in', 'us'];

const only = (cc, codes, html) => (codes.split(' ').includes(cc) ? html : '');

// ------------------------------------------------------------------ chrome
function head(cc, { title, desc, canonical, noindex, home }) {
  const L = C[cc], host = hostFor(cc);
  return `<!DOCTYPE html>
<html lang="${L.lang}" data-country="${cc}" data-flavour="${L.flavour}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${title}</title>
<meta name="description" content="${desc}">
${noindex ? '<meta name="robots" content="noindex">' : `<link rel="canonical" href="${host}${canonical}">`}
${home ? `<meta property="og:title" content="Xomexo | ${L.tagline}">
<meta property="og:description" content="${L.ogDesc}">
<meta property="og:type" content="website">
<meta property="og:url" content="${host}">
<meta property="og:image" content="${host}${L.heroImg}">
` : ''}<meta name="theme-color" content="#ffffff">
<link rel="icon" href="assets/img/favicon.svg?v=${V}" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=${V}">
<link rel="stylesheet" href="assets/css/fun.css?v=${V}">
<link rel="stylesheet" href="assets/css/premium.css?v=${V}">
<script>document.documentElement.className += ' js';</script>
${MULTI_STORE ? EARLY : ''}
${home ? `<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@graph": [
    { "@type": "Organization", "name": "Xomexo", "url": "${host}", "logo": "${host}assets/img/favicon.svg", "email": "hello@xomexo.com", "areaServed": "${L.area}" },
    { "@type": "WebSite", "name": "Xomexo", "url": "${host}",
      "potentialAction": { "@type": "SearchAction", "target": "${host}products.html?q={search_term_string}", "query-input": "required name=search_term_string" } }
  ]
}
</script>
` : ''}</head>
<body>
`;
}

const CATS = [['leather', 'Leather Goods &amp; Accessories'], ['duvet-covers', 'Duvet Covers'], ['towels', 'Towels']];

function header(cc) {
  const L = C[cc];
  return `
<header class="header">
  <p class="announce"><span data-season-announce>${L.announce}</span> &middot; ${L.announceTail}</p>
  <div class="wrap header-row">
    <div class="hleft">
${only(cc, 'in', `      <button class="pin-chip" type="button" data-pin-chip aria-haspopup="dialog"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-6.5-6.1-6.5-11a6.5 6.5 0 0 1 13 0c0 4.9-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/></svg><span>Deliver to <b data-pin-label>your pincode</b></span></button>
`)}${MULTI_STORE ? `      <button class="ctry-btn" type="button" data-store-chooser aria-haspopup="dialog" title="Change country">${L.area} <span>${L.cur}</span></button>\n` : ''}      <nav class="hnav" aria-label="Main">
        <a href="products.html">Shop all</a>
        <a href="products.html?sort=new">New in</a>
      </nav>
    </div>
    <a class="logo" href="index.html" aria-label="Xomexo home">Xomexo<small>${L.tagline}</small></a>
    <div class="header-actions">
      <form class="search" action="products.html" role="search">
        <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
        <input type="search" name="q" placeholder="Search" aria-label="Search products">
      </form>
      <a class="icon" href="account.html"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8.5" r="4"/><path d="M4.5 20.5c1.2-3.8 4-5.5 7.5-5.5s6.3 1.7 7.5 5.5"/></svg><span class="label" data-acct-label>Sign in</span></a>
      <button class="icon" type="button" data-open-list><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1.2 12H6.2z"/><path d="M9 8V6.5a3 3 0 0 1 6 0V8"/></svg><span class="label">Bag</span><span class="list-count" data-list-count hidden>0</span></button>
    </div>
  </div>
  <nav class="catnav" aria-label="Categories"><div class="wrap catnav-row">
${CATS.map(([id, n]) => `    <a href="products.html?c=${id}">${n}</a>`).join('\n')}
    <a href="contact-us.html#bulk">${L.gifting}</a>
  </div></nav>
</header>
`;
}

function footer(cc) {
  const L = C[cc];
  return `
<footer class="footer">
  <div class="wrap">
    <div class="footer-grid">
      <div class="footer-about">
        <a class="logo" href="index.html">Xomexo<small>${L.tagline}</small></a>
        <p>${L.footerAbout}</p>
        <p><a class="link" href="mailto:hello@xomexo.com" data-store="support_email">hello@xomexo.com</a></p>
      </div>
      <div>
        <h4>Shop</h4>
        <ul>
          <li><a href="products.html?sort=new">New in</a></li>
${CATS.map(([id, n]) => `          <li><a href="products.html?c=${id}">${n}</a></li>`).join('\n')}
          <li><a href="contact-us.html#bulk">${cc === 'in' ? 'Gifting &amp; bulk orders' : 'Gifting and corporate orders'}</a></li>
        </ul>
      </div>
      <div>
        <h4>Help</h4>
        <ul>
          <li><a href="account.html">Track your order</a></li>
          <li><a href="returns.html">Returns &amp; refunds</a></li>
          <li><a href="shipping.html">${cc === 'us' ? 'Shipping' : 'Shipping &amp; delivery'}</a></li>
          <li><a href="contact-us.html#faq">FAQs</a></li>
          <li><a href="contact-us.html">Contact us</a></li>
        </ul>
      </div>
      <div>
        <h4>Xomexo</h4>
        <ul>
          <li><a href="about-us.html">Our story</a></li>
          <li><a href="account.html">My account</a></li>
${only(cc, 'in', `          <li><a href="seller/register.php">Sell on Xomexo</a></li>
`)}          <li><a href="#" data-open-spin>Spin &amp; Win</a></li>
          <li><a href="privacy.html">Privacy policy</a></li>
          <li><a href="terms.html">Terms of use</a></li>
          <li><a href="contact-us.html#grievance">${L.complaints}</a></li>
        </ul>
      </div>
    </div>
    <div class="footer-bottom">
      <span>&copy; <span data-year>${YEAR}</span> Xomexo &middot; ${L.footerPlace}${MULTI_STORE ? ` &middot; <button class="ctry-link" type="button" data-store-chooser>${L.name} (${L.cur}): change</button>` : ''}</span>
      <div class="pay">${L.pay.map((p) => `<span>${p}</span>`).join('')}</div>
    </div>
  </div>
</footer>

<div class="scrim" data-scrim></div>
<aside class="drawer" data-drawer aria-hidden="true" aria-labelledby="list-title">
  <div class="drawer-head">
    <h2 id="list-title">Your bag</h2>
    <button class="drawer-close" type="button" data-close-list aria-label="Close bag">&times;</button>
  </div>
  <div class="drawer-body" data-list-body></div>
  <form class="drawer-form" data-list-form hidden>
    <div data-checkout></div>
    <button class="btn btn--blue btn--block" type="submit">Place order</button>
${only(cc, 'in', `    <button class="btn btn--line btn--block btn--sm" type="button" data-copy-list>Copy list for WhatsApp</button>
`)}    <p class="form-note">We ${L.contactBy} within one working day to confirm your order${cc === 'in' ? ' and delivery date' : ', with delivery and a secure payment link'}. Nothing is charged until you say yes.</p>
  </form>
</aside>

<div class="toast" data-toast role="status" aria-live="polite"></div>

<script src="api/catalog.php"></script>
<script src="assets/js/account.js?v=${V}"></script>
<script src="assets/js/main.js?v=${V}"></script>
<script src="assets/js/fun.js?v=${V}"></script>
</body>
</html>
`;
}

// ------------------------------------------------------------------- pages
const field = (id, label, type, extra = '', full = false) =>
  `<div class="field-wrap${full ? ' field-wrap--full' : ''}"><label for="${id}">${label}</label><input class="field" id="${id}" name="${id}" type="${type}" ${extra}></div>`;
const crumbs = (name) => `<p class="crumbs"><a href="index.html">Home</a> &rsaquo; ${name}</p>`;
const pageHead = (name, h1, lede) => `  <section class="page-head">
    ${crumbs(name)}
    <h1>${h1}</h1>
    <p class="lede">${lede}</p>
  </section>`;

const PAGES = {
  'index.html': (cc, L) => ({
    title: `Xomexo | ${L.tagline}`, desc: L.metaDesc, canonical: '', home: true,
    main: `
<main class="home">

  <section class="hero" data-season-hero>
    <img src="${L.heroImg}" alt="${L.heroAlt}" data-season-img>
    <div class="hero-copy">
      <h1 data-season-headline>${L.heroHead}</h1>
      <p class="hero-links" data-season-links><a href="products.html?c=duvet-covers">Shop duvet covers</a><a href="products.html?c=leather">Shop leather</a></p>
    </div>
  </section>

  <section class="wrap sec">
    <h2 class="sec-title">Shop by category</h2>
    <nav class="cat-strip" data-cat-strip aria-label="Shop by category"></nav>
  </section>

  <section class="wrap sec" id="festive" data-season-edit hidden>
    <div class="sec-head"><h2 class="sec-title" data-season-edit-title>${cc === 'in' ? 'Festive edit' : 'The edit'}</h2><a class="text-link" href="products.html">View all</a></div>
    <div class="grid grid--4" data-season-products></div>
  </section>

  <section class="wrap sec">
    <div class="sec-head"><h2 class="sec-title">New in</h2><a class="text-link" href="products.html?sort=new">View all</a></div>
    <div class="grid grid--4" data-products="leather-weekender,french-linen-duvet-cover-set,everyday-bath-towel,leather-card-holder,washed-cotton-duvet-cover-set,turkish-towel,leather-tote,waffle-towel" data-limit="8"></div>
  </section>

  <section class="story">
    <img src="assets/img/cat/leather-bifold-wallet-1.jpg" alt="A leather wallet on a workbench beside an awl and edge tools" loading="lazy">
    <div class="story-copy">
      <h2>Checked by hand</h2>
      <p>Full-grain leather, stonewashed linen, long-staple cotton. We choose a short range of things made well, and then every piece is opened and inspected before it ships: the stitching and edges on leather, the seams and closures on a duvet cover, the weight and hems on a towel. If something is not right, it does not leave us.</p>
      <a class="text-link" href="contact-us.html#faq">How we check</a>
    </div>
  </section>

  <section class="wrap duo">
    <a class="duo-tile" href="products.html?c=leather">
      <img src="assets/img/cat/leather-weekender-2.jpg" alt="A tan leather weekender bag on a stone doorstep" loading="lazy">
      <span>Leather for travel</span>
    </a>
    <a class="duo-tile" href="products.html?c=towels">
      <img src="assets/img/cat/pool-stripe-beach-towel-1.jpg" alt="A blue and white striped towel on a sun lounger by a pool" loading="lazy">
      <span>${cc === 'in' ? 'Bath and pool towels' : 'Beach and pool towels'}</span>
    </a>
  </section>

  <div class="buti" aria-hidden="true"></div>
  <section class="signup-band">
    <h2>Get on the list</h2>
    <p>New arrivals and restocks, once a week at most.</p>
    <form data-mail-subject="Please add me to the Xomexo list">
      <label class="visually-hidden" for="nl-email">Email</label>
      <input id="nl-email" name="email" type="email" placeholder="Your email" required>
      <button class="btn btn--blue" type="submit">Sign up</button>
    </form>
  </section>

</main>`,
  }),

  'products.html': (cc, L) => ({
    title: 'All Products | Xomexo', canonical: 'products.html',
    desc: `Shop leather goods and accessories, duvet covers and towels at Xomexo. ${cc === 'in' ? 'Cash on delivery across India.' : L.taxNote}`,
    main: `
<main><div class="wrap">
  <section class="page-head">
    ${crumbs('Products')}
    <h1 data-listing-title>All Products</h1>
    <p class="lede">Leather, linen and cotton at fair prices. Every piece is checked by hand before it ships.</p>
  </section>
  <section class="panel">
    <div class="search-note" data-search-note hidden>
      <span>Showing results for &ldquo;<span data-search-term></span>&rdquo;</span>
      <button class="link" type="button" data-clear-search style="background:none;border:0;cursor:pointer">Clear search</button>
    </div>
    <div class="filters"><div data-pills style="display:contents"></div><span class="results" data-results></span></div>
    <div class="grid" data-listing></div>
  </section>
  <p class="bulk-line">Buying for a team or an event? <a href="contact-us.html#bulk">Ask for a quote &rsaquo;</a></p>
</div></main>`,
  }),

  'product.html': (cc, L) => ({
    title: 'Product | Xomexo', canonical: 'products.html',
    desc: `Product details at Xomexo. ${L.taxNote}`,
    main: `
<main><div class="wrap">
  <p class="crumbs" style="margin:0 0 10px"><a href="index.html">Home</a> &rsaquo; <a href="products.html" data-crumb-cat>Products</a> &rsaquo; <span data-crumb-name>Product</span></p>
  <section class="panel">
    <div class="pdp" data-pdp><noscript><p>Please turn on JavaScript to see this product, or <a class="link" href="products.html">browse all products</a>.</p></noscript></div>
  </section>
  <section class="panel" id="reviews" data-reviews></section>
  <section class="panel" data-related-section>
    <div class="panel-head"><h2>You may also like</h2><a class="view-all" href="products.html">See all</a></div>
    <div class="row" data-related></div>
  </section>
</div></main>`,
  }),

  'about-us.html': (cc, L) => ({
    title: 'About Us | Xomexo', canonical: 'about-us.html',
    desc: `Xomexo sells leather goods, duvet covers and towels, checked by hand, ${cc === 'in' ? 'delivering across India' : cc === 'au' ? 'delivering Australia-wide' : 'shipping across the US'}.`,
    main: `
<main><div class="wrap">
${pageHead('About Us', 'About Xomexo', 'Leather, bedding and towels at fair prices, checked by hand.')}
  <section class="panel"><div class="split">
    <div class="split-media"><img src="assets/img/cat/french-linen-duvet-cover-set-1.jpg" alt="Linen bedding in soft light" loading="lazy"></div>
    <div>
      <h2>Why we started</h2>
      <p>Good leather and good bedding should not need a luxury budget, and a fair price should not mean a gamble on what arrives. We keep a short range of things we would use ourselves, price them fairly, and open and check every one before it ships.</p>
      <h2>What we sell</h2>
      <p>Three things, done properly: leather bags, wallets and accessories; duvet covers in linen and cotton; and towels for the bath, the beach and the guest room.</p>
      <h2>How ordering works</h2>
      <p>No app to install. Add products to your bag and place your order at the prices shown. We ${L.contactBy} within one working day to confirm it${cc === 'in' ? ', and you can pay cash on delivery' : ', with delivery and a secure payment link'}.</p>
      <a class="btn btn--blue" href="products.html">Start Shopping</a>
    </div>
  </div></section>
  <section class="panel">
    <div class="panel-head"><h2>Why shop with us</h2></div>
    <div class="values">
      <div class="value"><h3>Quality checked</h3><p>Every item is inspected for material, finish and size before it is packed.</p></div>
      <div class="value"><h3>${cc === 'in' ? 'Cash on delivery' : 'Pay after we confirm'}</h3><p>${cc === 'in' ? 'Pay when your parcel arrives, or online by UPI or card.' : 'Nothing is charged until we have confirmed your order and you have said yes.'}</p></div>
      <div class="value"><h3>Rewards</h3><p>Spin the wheel once a day, and get a scratch card for your next order every time you order.</p></div>
    </div>
  </section>
</div></main>`,
  }),

  'contact-us.html': (cc, L) => ({
    title: 'Contact Us | Xomexo', canonical: 'contact-us.html',
    desc: 'Contact Xomexo for orders, product questions, returns and gifting orders. We reply within one working day.',
    main: `
<main><div class="wrap">
${pageHead('Contact Us', 'Contact Us', 'Orders, questions, returns or gifting enquiries. We reply within one working day.')}

  <section class="panel"><div class="contact-grid">
    <form data-mail-subject="Enquiry from ${cc}.xomexo.com">
      <div class="form-grid">
        ${field('c-name', 'Your name', 'text', 'autocomplete="name" required')}
        ${field('c-phone', L.phone + (cc === 'in' ? '' : ' (optional)'), 'tel', L.phoneAttrs + (cc === 'in' ? ' required' : ''))}
        ${field('c-email', 'Email', 'email', 'autocomplete="email"' + (cc === 'in' ? '' : ' required'))}
        ${field('c-pincode', L.Postal, 'text', L.postalAttrs)}
        <div class="field-wrap field-wrap--full"><label for="c-topic">Topic</label>
          <select class="field" id="c-topic" name="c-topic">
            <option>New order</option><option>Order I have placed</option><option>Product question</option><option>Quality issue</option>
            <option>Return or exchange</option><option>Spin &amp; Win or Scratch Card prize</option><option>Something else</option>
          </select></div>
        <div class="field-wrap field-wrap--full"><label for="c-message">Message</label><textarea class="field" id="c-message" name="c-message" required placeholder="Order number helps if you have one."></textarea></div>
        <div class="field-wrap field-wrap--full">
          <button class="btn btn--blue" type="submit">Send Message</button>
          <p class="form-note">Opens your email app with your message addressed to <span data-store="support_email">hello@xomexo.com</span>.</p>
        </div>
      </div>
    </form>
    <div>
      <div class="info-card"><h3>Track an order</h3><p><a href="account.html">Sign in or track with your order number</a></p></div>
      <div class="info-card"><h3>Email</h3><p><a href="mailto:hello@xomexo.com" data-store="support_email">hello@xomexo.com</a></p></div>
      <div class="info-card" data-store-row><h3>Phone</h3><p data-store="support_phone_display" data-store-hide></p></div>
      <div class="info-card"><h3>Hours</h3><p data-store="support_hours">Monday to Saturday, 10am to 7pm</p></div>
    </div>
  </div></section>

  <section class="panel" id="bulk"><div class="contact-grid">
    <div>
      <h2>${cc === 'in' ? 'Gifting and bulk orders' : 'Gifting and corporate orders'}</h2>
      <p class="lede">${L.giftingLede}</p>
      <ul class="bulk-list bulk-list--light"><li>Mix any products in one order</li><li>Gift wrapping on request</li><li>${cc === 'in' ? 'Delivery all over India' : cc === 'au' ? 'Delivery Australia-wide' : 'Shipping across the US'}</li></ul>
    </div>
    <form data-mail-subject="Gifting order enquiry">
      <div class="form-grid">
        ${field('b-name', 'Your name', 'text', 'autocomplete="name" required')}
        ${field('b-org', 'Company (optional)', 'text', 'autocomplete="organization"')}
        ${field('b-phone', L.phone, 'tel', L.phoneAttrs + ' required')}
        ${field('b-city', L.city, 'text', 'autocomplete="address-level2" required')}
        <div class="field-wrap field-wrap--full"><label for="b-needs">Products and quantities</label><textarea class="field" id="b-needs" name="b-needs" required placeholder="${L.bulkExample}"></textarea></div>
        ${field('b-date', 'Needed by (optional)', 'date', '', true)}
        <div class="field-wrap field-wrap--full"><button class="btn btn--blue" type="submit">Get a Quote</button></div>
      </div>
    </form>
  </div></section>

  <section class="panel" id="grievance">
    <div class="panel-head"><h2>${L.complaints}</h2></div>
    <p class="lede">${cc === 'in'
      ? 'If something has gone wrong and our support team has not sorted it out, write to our grievance officer. We acknowledge every complaint within 48 hours and aim to resolve it within one month.'
      : 'If something has gone wrong and our support team has not sorted it out, write to us here. We acknowledge every complaint within two working days and aim to resolve it within 30 days.'}</p>
    <dl class="kv">
      <div data-store-row><dt>Name</dt><dd data-store="grievance_name" data-store-hide></dd></div>
      <div><dt>Email</dt><dd data-store="grievance_email">hello@xomexo.com</dd></div>
      <div data-store-row><dt>Phone</dt><dd data-store="grievance_phone" data-store-hide></dd></div>
      <div data-store-row><dt>Business</dt><dd data-store="business_name" data-store-hide></dd></div>
      <div data-store-row><dt>Address</dt><dd data-store="business_address" data-store-hide></dd></div>
      <div data-store-row><dt>${cc === 'in' ? 'GSTIN' : cc === 'au' ? 'ABN' : 'EIN'}</dt><dd data-store="gstin" data-store-hide></dd></div>
    </dl>
  </section>

  <section class="panel" id="faq">
    <div class="panel-head"><h2>FAQs</h2></div>
    <div class="faq">
      <details open><summary>What does &ldquo;Xomexo Checked&rdquo; mean?</summary><div class="answer">A person has inspected that item before it was packed, using the checklist shown on its product page. Leather is checked for the grain, stitching, edges and hardware; duvet covers for the fabric, seams, buttons and size; towels for weight, hems and colour. If anything is not right, it does not leave us.</div></details>
      <details><summary>How do I place an order?</summary><div class="answer">Tap &ldquo;Add to bag&rdquo; on the products you want (choose a colour and size where there is one), open your bag, add your delivery address and tap Place order. We ${L.contactBy} within one working day to confirm it${cc === 'in' ? ' and give you a delivery date' : ', with delivery and a secure payment link'}. Nothing is charged until you say yes.</div></details>
      <details><summary>Are the prices final?</summary><div class="answer">${L.taxNote} ${L.deliveryCharge}</div></details>
      <details><summary>How can I pay?</summary><div class="answer">You can pay ${L.payHow}. We never ask for card details on this website or by phone.</div></details>
      <details><summary>${cc === 'in' ? 'Do you deliver all over India?' : cc === 'au' ? 'Where do you deliver?' : 'Where do you ship?'}</summary><div class="answer">${L.deliverWhere}</div></details>
      <details><summary>How do Spin &amp; Win and scratch card prizes work?</summary><div class="answer">You can spin the wheel once a day. After you place an order, you also get a scratch card, and its prize is for your next order. Every prize is saved to your rewards with a code, and it is added to your next order automatically. We apply one reward per order. Spin prizes are valid for 7 days, scratch card prizes for 30.</div></details>
      <details><summary>What if something is wrong with my order?</summary><div class="answer">Write to us within <span data-store="return_days">7</span> days of delivery with a photo and we will replace it or refund it. See our <a class="link" href="returns.html">returns policy</a>.</div></details>
      <details><summary>How should I care for leather?</summary><div class="answer">Keep it out of long, direct sun and away from heaters, wipe off spills with a dry cloth, and condition it with a leather balm two or three times a year. Full-grain leather darkens and softens with use; that is the patina, not a fault.</div></details>
      <details><summary>Do you take gifting and corporate orders?</summary><div class="answer">Yes, and you can mix products in one order. Use the form above.</div></details>
      <details><summary>Do I need an account?</summary><div class="answer">No. You can order as a guest and track the order with its number and your ${L.phone.toLowerCase()}. With an account (sign in with a code sent to your email) your orders, addresses and wishlist are saved and you can see them on any device.</div></details>
      <details><summary>How do I cancel or return?</summary><div class="answer">Open the order in My Account (or track it with your order number) and tap Cancel order or Return items. See our <a class="link" href="returns.html">returns policy</a>.</div></details>
    </div>
  </section>
</div></main>`,
  }),

  'account.html': () => ({
    title: 'My Account | Xomexo', noindex: true,
    desc: 'Your Xomexo account: orders, saved addresses, payment method, profile and rewards.',
    main: `
<main><div class="wrap">
  <section class="page-head">
    ${crumbs('My Account')}
    <h1 data-acct-hello>My Account</h1>
    <p class="lede" data-acct-lede>Your orders, addresses and wishlist, on any device.</p>
  </section>
  <div class="acct" data-account><noscript><p class="panel">Please turn on JavaScript to use your account.</p></noscript></div>
</div></main>`,
  }),

  'privacy.html': (cc, L) => ({
    title: 'Privacy Policy | Xomexo', canonical: 'privacy.html',
    desc: 'How Xomexo collects, uses and protects your personal information.',
    main: `
<main><div class="wrap">
${pageHead('Privacy Policy', 'Privacy Policy', 'Last updated ' + UPDATED + '.')}
  <section class="panel policy">
<p>This policy explains what <span data-store="store_name">Xomexo</span> collects when you use this website, why, and what you can ask us to do with it. ${L.privacyLaw}</p>
<h2>What we collect</h2>
<ul>
  <li><b>When you order:</b> your name, ${L.phone.toLowerCase()}, delivery address and the products you choose. If you are signed in, your email address too.</li>
  <li><b>Your account:</b> your email, name, ${L.phone.toLowerCase()}, saved addresses, wishlist, payment preference and order history.</li>
  <li><b>Rewards:</b> a random code kept in your browser so we can give you one spin a day, and the rewards you have won.</li>
  <li><b>Reviews:</b> what you write, with your first name.</li>
  <li><b>Security:</b> your IP address, used to stop abuse such as fake orders or repeated sign-in attempts.</li>
</ul>
<p><b>We never ask for</b> card numbers${cc === 'in' ? ', UPI PINs' : ''} or bank passwords on this website, and we do not store them. Card payments go through our payment provider's own secure page.</p>
<h2>Why we use it</h2>
<ul><li>To deliver your order and contact you about it.</li><li>To show your orders and saved details when you sign in.</li><li>To send order emails, if you have chosen to get them.</li><li>To prevent fraud and keep the site working.</li></ul>
<p>We do not sell your data and we do not use it for advertising by other companies.</p>
<h2>Who we share it with</h2>
<ul><li><b>Couriers</b> get your name, address and phone number to deliver your parcel.</li><li><b>Our payment provider</b> handles card payments on its own secure page.</li>${only(cc, 'in', '<li><b>Sellers</b> on Xomexo do not get your details: they send stock to us, and we pack and ship it.</li>')}<li><b>Authorities</b>, only when the law requires it.</li></ul>
${cc === 'in' ? '' : '<p>Our website and email are hosted by service providers who may store data outside your country. We only use providers that protect it to the standard this policy describes.</p>\n'}<h2>Cookies and browser storage</h2>
<p>We use one cookie to keep you signed in. Your browser also stores your bag, your last delivery address (if you order as a guest) and your rewards code. We do not use advertising or tracking cookies.</p>
<h2>How long we keep it</h2>
<p>We keep your account until you delete it. Order records are kept for as long as tax and accounting law requires, even after an account is deleted, but they are no longer linked to you.</p>
<h2>Your rights</h2>
<p>You can see and correct your details in My Account, and delete your account under My Account, Settings. To ask what we hold about you, or for anything else about your data, write to <span data-store="grievance_email">hello@xomexo.com</span>. ${L.privacyComplain}</p>
  </section>
</div></main>`,
  }),

  'terms.html': (cc, L) => ({
    title: 'Terms of Use | Xomexo', canonical: 'terms.html',
    desc: 'The terms for shopping on Xomexo.',
    main: `
<main><div class="wrap">
${pageHead('Terms of Use', 'Terms of Use', 'Last updated ' + UPDATED + '.')}
  <section class="panel policy">
<p>These terms apply when you use this website or order from <span data-store="store_name">Xomexo</span><span data-store-row>, run by <span data-store="business_name" data-store-hide></span></span>. By placing an order you agree to them.</p>
<h2>Prices and ordering</h2>
<p>${L.taxNote} When you place an order, we check it and ${L.contactBy} to confirm it, ${cc === 'in' ? 'with the delivery date and any delivery charge' : 'with the delivery cost and the total'}. The sale is agreed when you accept that confirmation${cc === 'in' ? '' : ' and pay'}. You can cancel at no cost before then. If a price on the website is clearly wrong, we tell you before anything is agreed.</p>
<h2>Payment</h2>
<p>You can pay ${L.payHow}. We never ask for card details${cc === 'in' ? ' or UPI PINs' : ''} on this website or by phone.</p>
<h2>Delivery, cancellations and returns</h2>
<p>See our <a class="link" href="shipping.html">shipping policy</a> and <a class="link" href="returns.html">returns policy</a>.</p>
<h2>Products</h2>
<p>${cc === 'in' ? 'Some products are our own and some are sold by independent sellers; each product page says who it is sold by. ' : ''}Every item is checked against the list on its product page before we ship it. Photos show the real product; leather is a natural material, so grain and colour vary a little from piece to piece, and colours can look slightly different from screen to screen.</p>
<h2 id="rewards">Spin &amp; Win and scratch cards</h2>
<ul><li>One spin per day per browser. Prizes are drawn by our server and shown exactly as won.</li><li>You get a scratch card when you place an order, at most one a day. Its prize is for your next order.</li><li>One reward applies per order. Rewards cannot be exchanged for cash or transferred.</li><li>Spin prizes are valid for 7 days and scratch card prizes for 30 days.</li><li>We may cancel rewards that come from misuse, such as fake orders.</li></ul>
<h2>Reviews</h2>
<p>Only customers whose order was delivered can review a product. We check reviews before they appear and remove anything abusive, false or unrelated, but we do not remove a review just because it is negative.</p>
<h2>Your account</h2>
<p>You sign in with a one-time code sent to your email. Keep access to your email safe; anyone with it can sign in as you.</p>
<h2>Your rights and the law</h2>
<p>${L.lawRights} ${L.lawGoverning}</p>
<h2>Contact</h2>
<p>Write to <span data-store="support_email">hello@xomexo.com</span>. For complaints, see <a class="link" href="contact-us.html#grievance">${L.complaints.toLowerCase()}</a>.</p>
  </section>
</div></main>`,
  }),

  'returns.html': (cc, L) => ({
    title: 'Returns and Refunds | Xomexo', canonical: 'returns.html',
    desc: 'How to cancel an order, return items and get a refund at Xomexo.',
    main: `
<main><div class="wrap">
${pageHead('Returns and Refunds', 'Returns and Refunds', 'Last updated ' + UPDATED + '.')}
  <section class="panel policy">
<h2>Cancelling an order</h2>
<p>You can cancel free of charge until your order is shipped. Open it in <a class="link" href="account.html">My Account</a> (or track it with your order number) and tap <b>Cancel order</b>.</p>
<h2>Returns</h2>
<p>If something is faulty, damaged, not as described, or the wrong item or size, you can return it within <b><span data-store="return_days">7</span> days</b> of delivery. Open the order and tap <b>Return items</b>, and tell us what is wrong. We may ask for a photo. We cover the return postage for these.</p>
${L.returnsExtra ? `<p>${L.returnsExtra}</p>\n` : ''}<ul><li>Items should be unused and in their original packing, with tags.</li><li>For hygiene, towels and duvet covers that have been used or washed can be returned only if they are faulty.</li><li>We arrange the pickup where our courier can reach; otherwise we tell you how to send it.</li></ul>
${cc === 'au' ? '<p>None of this limits your rights under the Australian Consumer Law: if a product has a major failure you can choose a refund or a replacement, whenever it shows up.</p>\n' : ''}<h2>Refunds</h2>
<p>Once we receive and check the item, we refund within 7 working days. Online payments go back to the same method.${cc === 'in' ? ' For cash on delivery orders we refund by UPI or bank transfer to an account you give us.' : ''} If you prefer, we can send a replacement instead.</p>
<h2>Questions</h2>
<p>Write to <span data-store="support_email">hello@xomexo.com</span> with your order number.</p>
  </section>
</div></main>`,
  }),

  'shipping.html': (cc, L) => ({
    title: (cc === 'us' ? 'Shipping' : 'Shipping and Delivery') + ' | Xomexo', canonical: 'shipping.html',
    desc: 'Where and how fast Xomexo delivers.',
    main: `
<main><div class="wrap">
${pageHead(cc === 'us' ? 'Shipping' : 'Shipping and Delivery', cc === 'us' ? 'Shipping' : 'Shipping and Delivery', 'Last updated ' + UPDATED + '.')}
  <section class="panel policy">
<h2>${cc === 'us' ? 'Where we ship' : 'Where we deliver'}</h2>
<p>${L.deliverWhere}</p>
<h2>How long it takes</h2>
<p>Usually <b><span data-store="delivery_days">4 to 7 working days</span></b> after you confirm the order. Every item is checked by us before it is packed. We give you the delivery date when we confirm your order.</p>
<h2>${cc === 'us' ? 'Shipping charges' : 'Delivery charges'}</h2>
<p>${L.deliveryCharge}</p>
<h2>Tracking</h2>
<p>When your order ships, its courier and tracking number appear in My Orders (or when you track it with your order number), and we email you if you have an account.</p>
${only(cc, 'in', `<h2>Cash on delivery</h2>
<p>Available on all orders. Please keep the exact amount ready if you can.</p>
`)}  </section>
</div></main>`,
  }),

  '404.html': () => ({
    title: 'Page Not Found | Xomexo', noindex: true,
    desc: 'This page could not be found.',
    main: `
<main><div class="wrap">
  <section class="panel" style="text-align:center;padding-block:48px">
    <h1>Page not found</h1>
    <p class="lede" style="margin-inline:auto">This page does not exist or has moved. Try a search instead.</p>
    <form class="search" action="products.html" role="search" style="margin:1.4rem auto;max-width:520px">
      <input type="search" name="q" placeholder="Search for products" aria-label="Search products">
      <button type="submit" aria-label="Search"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg></button>
    </form>
    <a class="btn btn--blue" href="products.html">Browse All Products</a>
  </section>
</div></main>`,
  }),
};

// "Coming soon" for a store that is not open yet (served by c/page.php)
function comingSoon(cc) {
  const L = C[cc];
  return `<!DOCTYPE html>
<html lang="${L.lang}" data-country="${cc}" data-flavour="${L.flavour}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Xomexo ${L.name} | Coming soon</title>
<meta name="description" content="Xomexo ${L.name} is coming soon: leather goods, duvet covers and towels, checked by hand.">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#ffffff">
<link rel="icon" href="/assets/img/favicon.svg?v=${V}" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600&family=Jost:wght@300;400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/style.css?v=${V}">
<link rel="stylesheet" href="/assets/css/premium.css?v=${V}">
</head>
<body class="soon-page">
<main class="soon">
  <p class="logo">Xomexo<small>${L.tagline}</small></p>
  <h1>Xomexo ${L.name} is coming soon</h1>
  <p class="soon-lede">Leather goods, duvet covers and towels, each one checked by hand before it ships. We are getting the ${L.name} store ready.</p>
  <a class="btn btn--blue" href="mailto:hello@xomexo.com?subject=${encodeURIComponent('Tell me when Xomexo ' + L.name + ' opens')}">Tell me when it opens</a>
  <div class="buti" aria-hidden="true"></div>
  <p class="soon-foot">&copy; ${YEAR} Xomexo &middot; <a href="mailto:hello@xomexo.com">hello@xomexo.com</a></p>
</main>
</body>
</html>
`;
}

// ------------------------------------------------------------------- write
let n = 0;
for (const cc of ORDER) {
  const dir = cc === 'au' ? ROOT : path.join(ROOT, 'c', cc);
  fs.mkdirSync(dir, { recursive: true });
  for (const [file, make] of Object.entries(PAGES)) {
    const p = make(cc, C[cc]);
    let out = head(cc, p) + header(cc) + '\n' + p.main.trim() + '\n' + footer(cc);
    out = out.replace(/\n{3,}/g, '\n\n');
    // the 404 is served for any missing path, including nested ones, so its links must be root-absolute
    if (p.noindex && file === '404.html') out = out.replace(/(href|src|action)="(?!https?:|mailto:|#|\/)/g, '$1="/');
    fs.writeFileSync(path.join(dir, file), out);
    n++;
  }
  if (cc !== 'au') { fs.writeFileSync(path.join(dir, 'coming-soon.html'), comingSoon(cc)); n++; }
  // each store's own sitemap and robots.txt (served per subdomain like the pages)
  const host = hostFor(cc);
  const urls = [['', 'weekly', '1.0'], ['products.html', 'weekly', '0.9'], ['about-us.html', 'yearly', '0.5'], ['contact-us.html', 'yearly', '0.6'],
    ['returns.html', 'yearly', '0.3'], ['shipping.html', 'yearly', '0.3'], ['privacy.html', 'yearly', '0.3'], ['terms.html', 'yearly', '0.3']];
  fs.writeFileSync(path.join(dir, 'sitemap.xml'), '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' +
    urls.map(([u, f, p]) => '  <url><loc>' + host + u + '</loc><changefreq>' + f + '</changefreq><priority>' + p + '</priority></url>').join('\n') + '\n</urlset>\n');
  fs.writeFileSync(path.join(dir, 'robots.txt'), 'User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /seller/\nDisallow: /api/\n\nSitemap: ' + host + 'sitemap.xml\n');
}
console.log('wrote ' + n + ' pages (' + ORDER.join(', ') + ')');
