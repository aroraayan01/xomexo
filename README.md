# Xomexo — leather goods, duvet covers and towels, one store per country

Storefront, **Seller Hub** and **Admin** for **xomexo.com**. The shop pages are
plain HTML, CSS and vanilla JS; the back end is plain PHP 8.2 with SQLite. No
framework and no Composer. The only build step is `node bin/build-pages.js`,
which writes each country's version of the pages.

**Three categories only:** leather goods and accessories, duvet covers, towels.
The catalogue (22 products, `app/seed/catalogue.json`, photos in
`assets/img/cat/`) comes from the Wattle & Weave project, without its
made-up reviews.

## Countries

Each country is its own store on its own subdomain, in its own currency:

| Store | Address | Currency | Look | Pages |
|---|---|---|---|---|
| Australia (default) | au.xomexo.com | AUD, GST included | neutral | site root |
| India | in.xomexo.com | INR | Indian touches (madder red, block-print border, pincode chip, WhatsApp, shaadi season) | `c/in/` |
| United States | us.xomexo.com | USD, sales tax added at confirmation | neutral | `c/us/` |

- **Australia is the main store and the only one open** (schema v8). xomexo.com
  goes straight to au.xomexo.com (a 302 in `.htaccess`), with no country
  detection and no country switch. in.xomexo.com and us.xomexo.com show a plain
  "Coming soon" page (`c/page.php` serves `c/<code>/coming-soon.html` while the
  store is closed; signed-in admins see the real store).
- **To open India or the US later:** set its prices, tick it in Admin > Countries,
  and set `MULTI_STORE = true` in `bin/build-pages.js` and rebuild. That brings
  back the visitor's-store detection, the "Stay in ...?" question and the
  country switch in the header and footer (all still in the code).
- **India and US prices** started from the Australian ones at the ECB rate of
  1 Dec 2026 (1 AUD = 61.507 INR = 0.66494 USD), rounded to shop prices
  (₹2,799, $29). They are starting points: set real ones per product in Admin.

- **Country config** is `app/countries.php`: currency, phone and postcode
  formats, states, payment methods (Australia: card link, PayID; India: COD,
  UPI, card or net banking; US: card link), tax note.
- **Words and layout per country** are in `bin/build-pages.js` (the `C`
  table and the page templates). Edit it, not the generated `.html`, and run
  `node bin/build-pages.js`. It also writes each store's `sitemap.xml` and
  `robots.txt`.
- **Store details per country** (phone, registered business, tax number,
  delivery time, blocked postcodes): Admin > Countries. Empty fields fall back
  to Store settings.
- **Festivals per country:** each store has its own calendar
  (`festivals.country`). Australia: all four seasons (summer, autumn, winter,
  spring, so something always shows), Christmas, the Boxing Day sale, New
  Year's Day, Valentine's, Easter, Mother's and Father's Day, the EOFY sale and
  Black Friday, each with its own banner photo (`assets/img/fest/au-*.jpg`,
  Unsplash License: photo-1701220313406, 1608755728617, 1704230100753,
  1623362036080, 1774533818422, 1645428996445, 1577217534079, 1644258676710,
  1780307456082, 1574376407492, 1674475762960, 1753319775952). US: New Year, Valentine's, Easter, Mother's Day, the Memorial
  Day sale, Father's Day, the Fourth of July sale, the Labor Day sale,
  Thanksgiving, Black Friday, Christmas. India keeps its calendar.
- **Finding the right store:** the browser guesses the country from the device time zone (no location service, nothing sent anywhere).
  - xomexo.com sends everyone to their store (Australia when we do not deliver to their country).
  - On a first visit to a store, a visitor from another store's country is taken to theirs, on the same page, and asked "Stay in Xomexo India?" (Yes, stay, or Go to another store). Their store is the default until they pick another.
  - A visitor from a country we do not deliver to sees "Choose your store".
  - Nothing is remembered until the visitor answers; their answer is kept a year in the `xo_pick` cookie on `.xomexo.com` and respected everywhere. The header (`AU AUD`) and footer reopen the chooser.
  - On the live site the move happens in a small inline script at the top of every page (`EARLY` in `bin/build-pages.js`), before anything is drawn; main.js has the same rule for dev machines.
  - xomexo.com asks every visitor it moves, Australians included.
  - Test with `?xo-detect=in` (or `us`, `au`, `gb`).
- **Locally** add `?country=in` once (it is remembered in a cookie);
  `bin/dev-router.php` then serves `c/in/`, the way `.htaccess` does for
  in.xomexo.com.

Xomexo is the value brand. The luxury leather house that used to live on this
domain is **Xavier Manteau**, now in its own repo, `aroraayan01/xavier-manteau`.

> **This is the `premium` branch**: the same store, back end and features as
> `main`, with an "affordable luxury" look modelled on Zara Home and Nicobar:
> white page, full-bleed photography, a letter-spaced XOMEXO wordmark, Jost
> type, black and stone only, square edges, outline buttons, a light footer,
> "bag" instead of "list", and no Spin & Win on the homepage (still in the
> footer). Indian touches after Fabindia and Jaypore: Cormorant Garamond for big
> headlines, deep madder red as the one accent, a thin block-print border, a
> "Deliver to" pincode chip in the header, a WhatsApp chat button (appears
> once a support phone is set in Store settings), shaadi-season framing and
> Indian textiles in the banner. All of the look is in `assets/css/premium.css` (loaded last) plus a
> new `index.html`; editorial photos are in `assets/img/ed/` (Unsplash
> License: photo-1610701596061, 1543874911, 1785064038559, 1793788702542,
> 1624881961477). Only one of `main` and `premium` should be deployed.

## The brand idea

**Xomexo = good quality at budget prices.** Like Meesho, but without the
gamble on what arrives. The site repeats one tagline so the name picks up that
meaning: **Sasta bhi, Badhiya bhi** ("cheap, and excellent too"). It sits under
the logo, in the page titles, at the front of the ticker and on the first
banner.

The proof is **Xomexo Checked**, kept quiet the way Amazon does its trust
lines: a small grey line with a blue tick on each product card, and on each
product page one collapsed line ("Xomexo Checked · inspected before dispatch")
that opens to a short checklist for that category (`QC` in
`assets/js/main.js`). No badges, seals or coloured boxes; the owner asked for
it to be subtle. Cards also show each product's material, which budget sites
usually leave out.

Brand colours stay Xomexo's own blue, deliberately not Meesho's purple.

## Prices and ordering

Prices are shown, in each store's currency. They live in `product_prices`
(minor units: cents, paise), one per currency, or one per size when the size
changes the price (towels, duvet covers). Set them on each product in Admin;
a product appears in a country only once it has a price there, for every size.
"Was" prices show struck through.

Customers fill the **bag** (colour and size where there are any; choosing a
colour shows that colour's photos) and tap **Place order**. The order is saved
at the prices shown (`orders.subtotal`, `order_items.unit_price`), an email
goes to `hello@xomexo.com`, and we confirm it within one working day: in
Australia and the US by email with delivery and a payment link, in India by
call or WhatsApp. Nothing is charged until the customer says yes. Admin enters
the final **Total to pay** (items plus delivery, less any reward); the customer
sees it in My Orders. If the server cannot be reached, the order opens in the
customer's email app instead, so it is never lost.

Seller prices (what a seller charges Xomexo) stay whole rupees and private.

### Bulk buying

Every product has a bulk price: from its MOQ (minimum order quantity) every
piece is the retail price less a discount. Colours and sizes of the same
product count together, so 12 white and 8 stone towels make 20. The store's
terms are under Store settings, Bulk orders (starting at 20 pieces, 15% off;
0% turns bulk off); each product can set its own under Prices, Bulk price.
The product page has a Retail / Bulk choice, the bag switches lines to the
bulk price as soon as a product reaches its MOQ (and says how many more are
needed when it is close), and the order is charged the same way
(`bulk_price()` in bootstrap.php and `bulkPrice()` in main.js round the
same: cents, or whole rupees). Bulk lines are marked in the order, the admin
email ("New BULK order") and My Orders. Larger or custom orders still go
through the gifting form on the contact page.

### Search engines

- **Addresses:** products at `/product/<slug>`, categories at
  `/category/<id>`, everything at `/products.html`. Old `product.html?id=`
  and `products.html?c=` links move there permanently (301). Every page is
  https only (301 from http), and xomexo.com sends visitors to au.xomexo.com.
- **Every page arrives dressed for the day:** `c/page.php` serves every storefront page (each store's built version) with today's festival or season already applied (colours, notice, homepage banner), so nothing switches after loading (`dress_for_season()` in `app/seo.php`).
- **Built on the server:** `product.php` and `shop.php` take the built page
  and fill in the title, description, canonical address, social card and the
  content (name, price, description, details; the category's products), so
  search engines and link previews see it all without running scripts.
  main.js then takes over. Helpers are in `app/seo.php`; the catalogue they
  share with the storefront script is `app/catalog.php`.
- **Structured data:** Product with its price (or price range over sizes),
  stock, condition, return policy, material and rating (once there are
  reviews), and breadcrumbs on product pages; breadcrumbs and an item list on
  category pages; Organization and WebSite (with search) on the homepage.
- **Titles:** "Leather Goods, Duvet Covers & Towels | Xomexo Australia" on the
  homepage; "<product> | <category> | Xomexo Australia";
  "<category> | Xomexo Australia".
- **`/sitemap.xml`** (`sitemap.php`) lists the live catalogue, so new
  products appear by themselves; **`/robots.txt`** (`robots.php`) keeps out
  the portals, the API, the account page and search results. A store that is
  not open has an empty sitemap and robots.txt that keeps everything out.
- **Search results** (`?q=`), unknown products and unknown categories are
  noindex; the last two answer 404.
- **After deploying, once:** add au.xomexo.com to Google Search Console and
  Bing Webmaster Tools (an HTML tag or DNS record from each), and submit
  `https://au.xomexo.com/sitemap.xml` in both.

### Each country's look

One house style with each country's own accent and border, after its
culture (`html[data-flavour]` in `assets/css/premium.css`):

- **India:** madder red, a block-print buti border, the pincode chip and WhatsApp.
- **Australia:** eucalyptus green and a gum-leaf sprig border.
- **United States:** heritage navy and a patchwork quilt's sawtooth border.

Festival and holiday colours take over the accent while one is on.

## Back end: Seller Hub and Admin

| Where | What |
|---|---|
| `/seller/` | Seller Hub. Apply (`/seller/register.php`), sign in, add products (photos, options such as size and colour, stock count, country of origin), bulk upload from CSV, see orders to send in, sales and payout statement, low-stock list, business profile |
| `/admin/` | Admin. Dashboard (with a setup checklist and low stock), orders (status, customer message, courier and tracking, private notes, quoted total, packing slip, customer email), returns and cancellations queue, products (approve, send back, hide, edit, add Xomexo's own), review moderation, sellers, seller payouts, customers (accounts and guests), rewards (look up any code, pause Spin & Win), reports (orders per day, best sellers, by seller, by area), CSV exports, categories, store settings, admins |
| `api/catalog.php` | The live catalogue as a script (`window.XOMEXO_PRODUCTS`); every page loads it |
| `api/order.php` | Place an order (JSON POST) |
| `api/order-status.php` | Track an order without an account: order number + the mobile used on it |
| `api/auth.php`, `account.php`, `orders.php`, `wishlist.php`, `reviews.php`, `spin.php`, `rewards.php`, `pincode.php` | Customer sign-in by email code, account, orders and requests, wishlist, reviews, Spin & Win, rewards, delivery check. State-changing calls must be JSON POSTs with `X-Xomexo: 1` (doubles as CSRF protection) |
| `app/` | Bootstrap (config, DB, sessions, CSRF, auth, layout), schema, product form, seed data. Blocked from the web |
| `bin/` | `create-admin.php` (CLI), `dev-router.php` (local preview). Blocked from the web |
| `uploads/p/` | Product photos. Re-encoded to JPEG on upload; nothing in there can run as code |

How it fits together:

- **Sellers** apply and start as "pending". They can add products right away,
  but nothing is on the store until an admin approves the seller **and** each
  product. Any change a seller makes sends the product back for review (hidden
  until approved). Suspending a seller hides all their products at once.
- **Sellers never see customers.** Every item is checked by Xomexo before
  dispatch, so a confirmed order tells the seller what to send to the
  warehouse (`warehouse_address` in config), with the order number only.
- **Orders**: Received, Quote sent, Confirmed, Shipped, Delivered, Cancelled.
  The "message for the customer" saved with a status change appears in the
  customer's My Orders.
- **Emails** (PHP `mail()`, from `hello@xomexo.com`): new order and new
  seller application to the store; approval or "changes needed" to sellers.
- **Security**: passwords hashed with `password_hash`; sessions are
  HttpOnly/SameSite; every form has a CSRF token; sign-in is rate limited;
  the database must sit outside the website folder (the app refuses to run
  otherwise); `app/`, `bin/`, `.sql`, `.md` and SQLite files are blocked.
- **The database is created on first use** from `app/schema.sql`, seeded with
  the original 24 products and 6 categories (`app/seed/`). From then on the
  database is the only source of products; edit them in Admin.

Local preview:

```
cp app/config.sample.php app/config.php     # set db_path outside the repo, production => false
php -S 127.0.0.1:8140 bin/dev-router.php
php bin/create-admin.php you@example.com "Your Name"
```

## Festivals and seasons

The homepage dresses itself by date (India time) for Indian festivals:
the banner photo and headline, its links, the notice at the top (premium
look), and a festive edit of up to 8 products. Ordinary days show the
normal homepage.

- **Admin, Festivals & seasons** lists what shows today and next, and lets
  you add, edit, preview, switch off, or "Copy to next year" (copies arrive
  switched off, because festival dates move every year).
- Seeded from `app/seed/festivals.json` with 40 campaigns, Nov 2026 to Jan
  2029: Black Friday (week before to Cyber Monday), Christmas, New Year, Lohri/Sankranti/Pongal, Eid al-Fitr, Holi,
  Baisakhi/Vishu/Bihu, Eid al-Adha, Raksha Bandhan, Independence Day,
  Janmashtami, Ganesh Chaturthi, Onam, Navratri/Durga Puja/Dussehra, Karwa
  Chauth, Diwali, and the shaadi seasons (Nov to Feb, mid-Apr to Jun).
- **A sale before every festival:** the 15 days before it starts (Diwali:
  before Dhanteras; Navratri: before day one) show "The Diwali sale ... till
  26 Oct". Orders placed during a sale are tagged with it (admin order page,
  order list, emails) so you quote sale prices. What the sale gives is your
  call: the site only says "special prices on every order".
- **Which one shows when two collide:** a festival on its own days always
  shows (a Holi sale never covers Eid itself); otherwise the **bigger
  festival** gets the spot (size: Diwali 100, Navratri 90, Holi 85, Eid al-Fitr
  and Rakhi 80, Christmas 75, Ganesh 70, Black Friday 65, New Year/Sankranti/
  Onam/Eid al-Adha 60, Janmashtami 55, Karwa Chauth/Baisakhi 50, Independence
  Day 45), then the nearer day. The shaadi season shows only when nothing
  else does.
- **Check the dates each year.** Hindu festivals follow the lunar calendar and
  can differ by a day between regional calendars; Eid depends on the moon.
  The seed uses the date most calendars agree on.
- **On its own day a festival always shows, and only it.** Rule 1 of the
  ordering in `season_for()`.
- **Coverage** (checked day by day): about 45% of the year is a sale (166
  days in 2027 and in 2028), plus 36 festival days, about 115 shaadi-season
  days and 46 to 51 ordinary days. The longest stretch without a sale is mid
  May to late July.
- **Festival themes:** each festival has an accent colour and a soft tint
  (`html[data-season=...]` in style.css): Diwali gold, Navratri marigold, Holi
  pink, Eid emerald, Rakhi red, Christmas pine, Ganesh saffron, Black Friday
  black, New Year midnight, Sankranti sky blue, Onam leaf green, Janmashtami
  peacock blue, Karwa Chauth rose, Baisakhi wheat, Independence Day saffron,
  shaadi season sindoor.
- **Preview** any festival: `/?season=diwali-2027`, or whatever would show on
  a day: `/?season-date=2027-10-25`.
- Pages opt in with `data-season-hero`, `data-season-img`,
  `data-season-headline`, `data-season-sub`, `data-season-links`,
  `data-season-announce`, `data-season-edit` (+ `data-season-edit-title`,
  `data-season-products`). Logic in `season_for()` (app/bootstrap.php) and
  `initSeason()` (assets/js/main.js). Photos in `assets/img/fest/`
  (Unsplash License).

## My Account

`account.html` + `assets/js/account.js`. Customers **sign in with a 6-digit
code sent to their email** (no passwords; a first sign-in creates the account).
Signed in, everything lives on the server and follows them to any device:
My Orders, Wishlist, Addresses, Payment Methods, My Rewards, Profile, Settings
(sign out, delete account). Guests can still order and use **Track an order**
with the order number and the mobile number they ordered with.

- **My Orders**: status history, courier and tracking link, Cancel order (until
  shipped), Return items (within the return window after delivery), Write a
  review (delivered items only), Order again, Get help.
- **Checkout** (in the My List drawer): saved addresses or a new one (saved to
  the account), and the payment method. Guests get their last address filled in.
- **Payment Methods is a preference, never a stored card.** The site never asks
  for card numbers, UPI PINs or bank details.
- On a dev config (`production => false`) the sign-in API also returns the
  code, because a dev machine cannot send mail. Never on production.

## Play and win

Spin & Win (category bar, a slim homepage strip, the footer) and a scratch card
after every placed order. `assets/js/fun.js` draws them; **the server decides
them** (`api/spin.php`, `api/order.php`; prize lists and odds in `WHEEL` and
`SCRATCH` in `app/bootstrap.php`). Rules that must survive edits:

- **The server picks the prize and issues the code**, so codes cannot be made
  up, and the wheel animates to exactly the segment the server chose. Admin,
  Rewards can look up any code; one that is not there is not real.
- One spin per browser per day (and at most 3 per IP), misses included. One
  scratch card per day, issued only with a real order, for the *next* order.
- **One reward per order**, applied automatically and shown on the order and
  the packing slip. Spin prizes last 7 days, scratch prizes 30.
- Every prize is a real perk the business must honour. No money amounts.
- Admin can pause Spin & Win (Rewards page); the site then hides it.
- No fake viewer counts, fake stock levels or fake reviews. "Only N left" shows
  only when the stock count is real and low.

## Pages

| File | What it is |
|---|---|
| `index.html` | One photo banner, one-line trust strip, arch category photos, Trending rail, slim Spin & Win strip, Products for you grid, one bulk-order line. Kept deliberately short: the owner found a busier front page "too crowded" |
| `products.html` | All products: category, search, sort (newest, top rated, name), in-stock and 4-star filters (`?c=kitchen&q=bottle&sort=new&stock=1`) |
| `product.html` | Product detail by `?id=`: photo gallery, options, stock, Sold by, country of origin, pincode check, wishlist, verified reviews, related items |
| `about-us.html` | About the store |
| `contact-us.html` | Contact form, bulk-order form, grievance officer, FAQ |
| `privacy.html`, `terms.html`, `returns.html`, `shipping.html` | Policies. Store details in them (business name, return days, delivery time, grievance officer) come from Admin, Store settings |
| `account.html` | My Account (noindex). Links are root-absolute like the 404 |
| `seller/*.php`, `admin/*.php` | Seller Hub and Admin (see Back end) |
| `404.html` | Not found, with search. Links are root-absolute because it is served for nested paths too |

## Where to edit things

- **Products and categories** — in Admin (`/admin/products.php`,
  `/admin/categories.php`). `app/seed/` is only the first-run data.
- **Colours and type** — the `:root` block in `assets/css/style.css`. Brand
  blue `#2340ff` for the wordmark and links, Amazon-style yellow `#ffd814` for
  Add to list, on a light grey page. Roboto only.
- **Design rule:** copy real patterns from Amazon.in and Meesho, and check
  against them before adding anything. The owner rejected, in turn, a calm
  airy landing page, a chunky outlined "designer" skin, emoji, a loud quality
  seal, and then a Flipkart-style build with gradient banners, a ticker, a
  pulsing floating button and boxed promise tiles ("looks weird"). What reads
  as real: a plain wordmark, photo-led tiles, one thin trust line, plain cards
  with no badges, short sales copy (a little Hinglish).
  Avoid small labels above every heading, clever taglines, pastel bento tiles
  and essay-style copy. **No emoji anywhere**, in copy or as icons: the owner
  reads them as an AI tell. Icons are small inline SVG line drawings.
- **Header, footer, the bag drawer and every page's words** come from
  `bin/build-pages.js`. Change them there and rebuild; hand edits to the
  `.html` files are lost on the next build.
- **Photos** — `assets/img/p/`.

## Caching: bump the version when you change CSS or JS

`.htaccess` caches CSS and JS for 7 days. Every page links them as
`?v=p6` (style.css, fun.css, premium.css, main.js, fun.js, account.js,
favicon). When you change one of those files, bump `V` at the top of
`bin/build-pages.js` and rebuild, or returning visitors keep the old file.

This matters more than usual here: Xavier Manteau used the same paths, so the
version tag is what stops yesterday's visitors loading its cached stylesheet
over Xomexo's pages.

## Old URLs and redirect loops

Browsers cache 301s permanently, and Xavier Manteau redirected
`shop → collections`, `about → maison` and `contact → services`. Xomexo
therefore uses page names that were never part of a redirect (`products`,
`about-us`, `contact-us`), and `.htaccess` sends every old name one way into
them. **Do not rename these pages to `shop`, `about` or `contact`** or anyone
with a cached redirect will loop.

## Deploying

Served from `/home/grapme/public_html/xomexo.com` on the cPanel box, a git
checkout. `.htaccess` already carries cPanel's PHP handler block, so pulls do
not abort on it.

**First deploy only** — the docroot currently holds Xavier Manteau, which has
unrelated history, so a pull will refuse. Reset onto this repo instead:

```bash
su - grapme -c 'cd ~/public_html/xomexo.com && git fetch origin && git reset --hard origin/main'
```

That swaps the tracked files and deletes Xavier Manteau's. It leaves untracked
files alone, so `.well-known`, `cgi-bin`, `.user.ini` and `php.ini` survive.

**Back end, once** (after the first pull). The database lives outside the
docroot, in `/home/grapme/xomexo-data`:

```bash
su - grapme -c 'mkdir -p ~/xomexo-data && chmod 750 ~/xomexo-data'
su - grapme -c 'cd ~/public_html/xomexo.com && cp app/config.sample.php app/config.php'
# edit app/config.php: warehouse_address (and notify_email if it should differ)
su - grapme -c 'cd ~/public_html/xomexo.com && /opt/cpanel/ea-php82/root/usr/bin/php bin/create-admin.php YOUR@EMAIL "Your Name"'
```

The last command prints a one-time admin password. The PHP build needs
`pdo_sqlite`, `gd`, `mbstring` and `fileinfo`, which ea-php82 normally has
(check with `/opt/cpanel/ea-php82/root/usr/bin/php -m`).

**Country subdomains, once.** In cPanel (Domains), add `au.xomexo.com`,
`in.xomexo.com` and `us.xomexo.com` with the **same document root** as
xomexo.com (`public_html/xomexo.com`), point their DNS at the server, and run
AutoSSL. `.htaccess` does the rest. The database moves itself to version 5
on the first request: existing orders, addresses and festivals become India's,
the old house products are hidden (not deleted), and the three-category
catalogue is added with Australian prices.

**Every deploy after that:**

```bash
su - grapme -c 'cd ~/public_html/xomexo.com && git pull'
```

`app/config.php`, `uploads/p/` and the database are not in git, so pulls never
touch them. Back up `~/xomexo-data` and `uploads/p`.

The server cannot reach its own HTTPS domains, so check the live site from
anywhere else.

## Photography

Unsplash stock (free for commercial use), plus product shots recovered from the
retired handicrafts site. Three candidates were rejected: earbuds that were
plainly Apple AirPods Pro, lipsticks printed with the Tower 28 brand, and a
Miffy plush (licensed character).

## Confirm before trading

These are written as ordinary store policy, but none of them has been set up
yet. Each is a promise to a customer:

- **Store settings** (Admin): registered business name and address, grievance
  officer (name, email, phone), warehouse address. The dashboard nags until
  they are filled. As far as we know, India's e-commerce rules require the
  grievance officer and business details; get this checked.
- **Xomexo Checked**: every item really is inspected against its checklist
  before packing. The brand's core promise.
- The policy pages (Privacy, Terms, Returns, Shipping) are drafts written for
  this store; have them read by someone who knows Indian consumer and data
  law before launch. They promise: cancel free until shipped, returns within
  the return window, refunds within 7 working days of receiving the item,
  grievances acknowledged in 48 hours and resolved within a month.
- Cash on delivery, and UPI / card / net banking (the card option promises a
  payment link: needs Razorpay, Cashfree or similar)
- Delivery to the pincodes not blocked in Settings, in the stated time
- Replies within one working day
- Sellers are paid their price for delivered units; record payouts in Admin
- Product specifications (sizes, materials, capacities) are representative,
  not measured from stock
