# Xomexo — everyday essentials, delivered across India

Static storefront for **xomexo.com**. Plain HTML, CSS and vanilla JS. No build
step, no dependencies, no server-side code.

Xomexo is the value brand. The luxury leather house that used to live on this
domain is **Xavier Manteau**, now in its own repo, `aroraayan01/xavier-manteau`.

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

## No prices, by design

The site never shows a price. Customers add products to **My list**, enter a
name, mobile number and pincode, and **Send my list** opens their email app with
the whole list addressed to `hello@xomexo.com`. We reply with a quote and a
delivery time for their pincode. "Copy list instead" puts the same text on the
clipboard for WhatsApp.

It is a working order flow with nothing to host: the mailbox already exists,
with SPF, DKIM and DMARC published. The contact, bulk-order and sign-up forms
work the same way.

## My Account

`account.html` (with `assets/js/account.js`) has My Orders, Addresses,
Payment Methods, Profile, My Rewards and Settings, laid out like a normal
store account. There is still **no server and no login**: everything is saved
in the customer's own browser, the page says so, and nothing reaches us until
they send an order. Settings has "Clear my data".

- **Checkout** (in the My List drawer) offers the saved addresses, or a new
  address (saved to the account unless unticked), plus the payment method. The
  order email carries an order number like `XO-261128-K7QP`, the full
  delivery address and the payment method.
- **My Orders** lists what was sent from this browser, with Order again and
  Ask about this order. It has no status: replies and updates come from us by
  email or WhatsApp.
- **Payment Methods is a preference, never a stored card.** The site never asks
  for card numbers, UPI PINs or bank details. The three options are promises
  the business must keep: Cash on Delivery; a UPI request sent with the quote;
  a card / net banking payment link sent with the quote (needs a payment-link
  provider such as Razorpay or Cashfree before launch).
- Real logins (an account that follows the customer across devices) would need
  a backend; this version is device-only on purpose.

## Play and win

A spin wheel (a "Spin & Win" link in the category bar, a slim strip on the
homepage and the footer) and a scratch card that appears **only after the
customer sends or copies their list**, both in `assets/js/fun.js` and `assets/css/fun.css`.
The look is copied from how Amazon.in and Meesho build a shop page (see the
design rule below).

Rules that file follows, and that must survive edits:

- **The wheel is not rigged.** The prize is drawn by weight, then the rotation
  is calculated to stop inside that segment, never on a line. What the customer
  sees is what they get.
- **Every prize is a real perk you must honour.** It goes onto the customer's
  list with a code like `XO-7K2Q`, and the code is in the email they send you
  under "Rewards to apply (one per order)". Prizes: free delivery, free gift
  wrap, a mystery gift, priority dispatch, buy 2 get 1, a handwritten card, a
  surprise add-on, a sweet in the parcel. One wheel slot is a try-again.
- **No money amounts**, in keeping with the no-prices rule.
- **The scratch card follows an order.** After Send my list (or Copy), a
  thank-you screen shows the card, and its prize is for the customer's *next*
  order, because the current email has already gone. One card a day; a second
  order that day shows the card already won.
- One spin a day and one scratch card a day, held in the browser only.
  Clearing storage gets another go, so codes are checked by a person and capped
  at one reward per order. Spin prizes expire after 7 days, scratch prizes
  after 30.
- No fake viewer counts, fake stock levels or fake reviews.

Edit prize odds in the `WHEEL` and `SCRATCH` arrays (`w` is the weight).

## Pages

| File | What it is |
|---|---|
| `index.html` | One photo banner, one-line trust strip, arch category photos, Trending rail, slim Spin & Win strip, Products for you grid, one bulk-order line. Kept deliberately short: the owner found a busier front page "too crowded" |
| `products.html` | All products, with category filter and search (`?c=kitchen`, `?q=bottle`, or both) |
| `product.html` | Product detail by `?id=`, with quantity, Add to list, Ask about this product, related items |
| `about-us.html` | About the store |
| `contact-us.html` | Contact form, bulk-order form, FAQ |
| `account.html` | My Account (noindex). Links are root-absolute like the 404 |
| `404.html` | Not found, with search. Links are root-absolute because it is served for nested paths too |

## Where to edit things

- **Products and categories** — `assets/js/products.js`. `imgPos` is the CSS
  `object-position` used when a photo is cropped square.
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
- **Header, footer and the list drawer** are identical on all seven pages. They
  are copied from `index.html` into the other pages, so a change to any of
  them must be made on every page.
- **Photos** — `assets/img/p/`.

## Caching: bump the version when you change CSS or JS

`.htaccess` caches CSS and JS for 7 days. Every page links them as
`?v=x8` (style.css, fun.css, main.js, fun.js, account.js, products.js, favicon). When you
change one of those files, bump it to `x9` in all seven pages, or returning visitors keep
the old file.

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

**Every deploy after that:**

```bash
su - grapme -c 'cd ~/public_html/xomexo.com && git pull'
```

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

- **Xomexo Checked**: every item really is inspected against the checklist
  shown for its category before it is packed. This is the brand's core
  promise; if it is not true, the brand is worse than having no promise.
- Cash on delivery, and UPI / card / net banking
- 7-day returns
- Delivery to every pincode in India
- Replies within one working day, Monday to Saturday 10am to 7pm
- "New products every week"
- Product specifications (sizes, materials, capacities) are representative,
  not measured from stock
- Privacy policy and terms pages, which the footer links to
