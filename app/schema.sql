-- Xomexo database (SQLite). Applied by db() in bootstrap.php whenever
-- PRAGMA user_version is behind SCHEMA_VERSION. Every statement must be safe to
-- run again (IF NOT EXISTS). Column changes to existing tables go in the
-- migrations list in bootstrap.php, not here.
-- Money is in minor units (cents, paise) of the row's currency. Seller prices
-- and payouts are the exception: whole rupees, as sellers are in India.

CREATE TABLE IF NOT EXISTS users (                 -- admins and sellers
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  role          TEXT NOT NULL CHECK (role IN ('admin', 'seller')),
  email         TEXT NOT NULL UNIQUE COLLATE NOCASE,
  password_hash TEXT NOT NULL,
  name          TEXT NOT NULL,
  phone         TEXT NOT NULL DEFAULT '',
  status        TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'active', 'suspended', 'rejected')),
  created_at    TEXT NOT NULL DEFAULT (datetime('now')),
  last_login    TEXT
);

CREATE TABLE IF NOT EXISTS sellers (
  user_id        INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
  business_name  TEXT NOT NULL,
  gstin          TEXT NOT NULL DEFAULT '',
  address        TEXT NOT NULL DEFAULT '',
  city           TEXT NOT NULL DEFAULT '',
  state          TEXT NOT NULL DEFAULT '',
  pincode        TEXT NOT NULL DEFAULT '',
  categories     TEXT NOT NULL DEFAULT '',
  review_note    TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS seller_payouts (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  seller_id  INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  amount     INTEGER NOT NULL,
  reference  TEXT NOT NULL DEFAULT '',             -- UTR / cheque no.
  note       TEXT NOT NULL DEFAULT '',
  paid_on    TEXT NOT NULL,
  created_by INTEGER,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS categories (
  id    TEXT PRIMARY KEY,
  name  TEXT NOT NULL,
  tint  TEXT NOT NULL DEFAULT '#eef1ff',
  sort  INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS products (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  slug         TEXT NOT NULL UNIQUE,
  seller_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,   -- NULL = Xomexo's own stock
  cat          TEXT NOT NULL REFERENCES categories(id),
  name         TEXT NOT NULL,
  blurb        TEXT NOT NULL DEFAULT '',
  details      TEXT NOT NULL DEFAULT '[]',                         -- JSON [[label, value], ...]
  options      TEXT NOT NULL DEFAULT '[]',                         -- JSON [{name: "Size", values: ["S", "M"]}]
  description  TEXT NOT NULL DEFAULT '',                           -- a paragraph for the product page
  highlights   TEXT NOT NULL DEFAULT '[]',                         -- JSON ["600gsm cotton", ...]
  img          TEXT NOT NULL DEFAULT '',                           -- main photo
  img_colour   TEXT NOT NULL DEFAULT '',                           -- the Colour value the main photo shows
  img_pos      TEXT NOT NULL DEFAULT '50% 50%',
  origin       TEXT NOT NULL DEFAULT 'India',                      -- country of origin
  tag          TEXT,                                               -- New | Trending | Gift pick
  status       TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('draft', 'pending', 'approved', 'rejected')),
  active       INTEGER NOT NULL DEFAULT 1,
  in_stock     INTEGER NOT NULL DEFAULT 1,
  stock_qty    INTEGER,                                            -- NULL = not counted
  seller_price INTEGER,                                            -- private: what the seller charges Xomexo
  bulk_moq     INTEGER,                                            -- bulk price from this many (NULL = store default)
  bulk_pct     INTEGER,                                            -- bulk discount in % (NULL = store default, 0 = no bulk price)
  review_note  TEXT NOT NULL DEFAULT '',
  sort         INTEGER NOT NULL DEFAULT 0,
  created_at   TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS product_images (        -- extra photos; products.img is the first
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id  INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
  img         TEXT NOT NULL,
  colour      TEXT NOT NULL DEFAULT '',            -- the Colour option value it shows; '' = any
  sort        INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS customers (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  email       TEXT NOT NULL UNIQUE COLLATE NOCASE,
  name        TEXT NOT NULL DEFAULT '',
  phone       TEXT NOT NULL DEFAULT '',
  payment     TEXT NOT NULL DEFAULT 'cod',
  email_updates INTEGER NOT NULL DEFAULT 1,
  created_at  TEXT NOT NULL DEFAULT (datetime('now')),
  last_login  TEXT
);

CREATE TABLE IF NOT EXISTS customer_codes (        -- one-time sign-in codes, stored hashed
  email       TEXT NOT NULL COLLATE NOCASE,
  code_hash   TEXT NOT NULL,
  attempts    INTEGER NOT NULL DEFAULT 0,
  ip          TEXT NOT NULL DEFAULT '',
  expires_at  TEXT NOT NULL,
  created_at  TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS customer_codes_email ON customer_codes(email);

CREATE TABLE IF NOT EXISTS addresses (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE CASCADE,
  name        TEXT NOT NULL,
  phone       TEXT NOT NULL,
  line        TEXT NOT NULL,
  landmark    TEXT NOT NULL DEFAULT '',
  city        TEXT NOT NULL,
  state       TEXT NOT NULL,
  pincode     TEXT NOT NULL,
  kind        TEXT NOT NULL DEFAULT 'Home',
  country     TEXT NOT NULL DEFAULT 'au',
  is_default  INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS wishlist (
  customer_id INTEGER NOT NULL REFERENCES customers(id) ON DELETE CASCADE,
  product_id  INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
  created_at  TEXT NOT NULL DEFAULT (datetime('now')),
  PRIMARY KEY (customer_id, product_id)
);

CREATE TABLE IF NOT EXISTS orders (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  ref          TEXT NOT NULL UNIQUE,
  country      TEXT NOT NULL DEFAULT 'au',
  currency     TEXT NOT NULL DEFAULT 'AUD',
  subtotal     INTEGER,                                            -- minor units, at the prices shown when ordered
  customer_id  INTEGER REFERENCES customers(id) ON DELETE SET NULL,
  email        TEXT NOT NULL DEFAULT '',
  name         TEXT NOT NULL,
  phone        TEXT NOT NULL,
  line         TEXT NOT NULL,
  landmark     TEXT NOT NULL DEFAULT '',
  city         TEXT NOT NULL,
  state        TEXT NOT NULL,
  pincode      TEXT NOT NULL,
  payment      TEXT NOT NULL DEFAULT 'cod',
  rewards      TEXT NOT NULL DEFAULT '[]',                         -- JSON [{label, code}] applied to this order
  sale         TEXT NOT NULL DEFAULT '',                           -- the festival sale running when it was placed
  status       TEXT NOT NULL DEFAULT 'new' CHECK (status IN ('new', 'quoted', 'confirmed', 'shipped', 'delivered', 'cancelled')),
  quote_total  INTEGER,                                            -- private until we tell the customer ourselves
  courier      TEXT NOT NULL DEFAULT '',
  awb          TEXT NOT NULL DEFAULT '',                           -- tracking number
  tracking_url TEXT NOT NULL DEFAULT '',
  admin_note   TEXT NOT NULL DEFAULT '',
  ip           TEXT NOT NULL DEFAULT '',
  created_at   TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at   TEXT NOT NULL DEFAULT (datetime('now')),
  delivered_at TEXT
);
CREATE INDEX IF NOT EXISTS orders_phone ON orders(phone);
CREATE INDEX IF NOT EXISTS orders_customer ON orders(customer_id);

CREATE TABLE IF NOT EXISTS order_items (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id     INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  product_id   INTEGER REFERENCES products(id) ON DELETE SET NULL,
  seller_id    INTEGER REFERENCES users(id) ON DELETE SET NULL,
  name         TEXT NOT NULL,
  option_text  TEXT NOT NULL DEFAULT '',                           -- e.g. "Size: M, Colour: Blue"
  unit_price   INTEGER,                                            -- minor units in the order's currency
  bulk         INTEGER NOT NULL DEFAULT 0,                         -- 1 = charged at the bulk price
  qty          INTEGER NOT NULL,
  seller_price INTEGER                                             -- snapshot, for seller statements
);

-- status history; "note" is shown to the customer, so keep it polite
CREATE TABLE IF NOT EXISTS order_events (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id   INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  status     TEXT NOT NULL,
  note       TEXT NOT NULL DEFAULT '',
  user_id    INTEGER,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS order_requests (        -- customer asks to cancel or return
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id    INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  type        TEXT NOT NULL CHECK (type IN ('cancel', 'return')),
  reason      TEXT NOT NULL,
  details     TEXT NOT NULL DEFAULT '',
  status      TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'approved', 'declined', 'done')),
  admin_note  TEXT NOT NULL DEFAULT '',
  created_at  TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at  TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS reviews (               -- only from customers whose order was delivered
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  product_id  INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
  customer_id INTEGER REFERENCES customers(id) ON DELETE SET NULL,
  order_id    INTEGER REFERENCES orders(id) ON DELETE SET NULL,
  name        TEXT NOT NULL,
  rating      INTEGER NOT NULL CHECK (rating BETWEEN 1 AND 5),
  title       TEXT NOT NULL DEFAULT '',
  body        TEXT NOT NULL DEFAULT '',
  status      TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'approved', 'rejected')),
  created_at  TEXT NOT NULL DEFAULT (datetime('now')),
  UNIQUE (product_id, customer_id)
);

CREATE TABLE IF NOT EXISTS rewards (               -- issued by the server, so codes cannot be made up
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  code        TEXT NOT NULL UNIQUE,
  label       TEXT NOT NULL,
  source      TEXT NOT NULL CHECK (source IN ('spin', 'scratch')),
  device      TEXT NOT NULL DEFAULT '',            -- random id kept in the customer's browser
  customer_id INTEGER REFERENCES customers(id) ON DELETE SET NULL,
  from_order  INTEGER REFERENCES orders(id) ON DELETE SET NULL,  -- scratch cards come from an order
  used_order  INTEGER REFERENCES orders(id) ON DELETE SET NULL,
  ip          TEXT NOT NULL DEFAULT '',
  created_at  TEXT NOT NULL DEFAULT (datetime('now')),
  expires_at  TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS rewards_device ON rewards(device);

CREATE TABLE IF NOT EXISTS spins (                 -- one spin a day per browser, misses included
  device      TEXT NOT NULL,
  day         TEXT NOT NULL,
  ip          TEXT NOT NULL DEFAULT '',
  segment     INTEGER NOT NULL,
  reward_id   INTEGER,
  PRIMARY KEY (device, day)
);

CREATE TABLE IF NOT EXISTS settings (
  key    TEXT PRIMARY KEY,
  value  TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS login_attempts (
  ip         TEXT NOT NULL,
  email      TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS login_attempts_ip ON login_attempts(ip, created_at);

CREATE TABLE IF NOT EXISTS festivals (             -- festive campaigns the storefront switches to by date
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  slug        TEXT NOT NULL UNIQUE,
  type        TEXT NOT NULL DEFAULT '',
  name        TEXT NOT NULL,
  country     TEXT NOT NULL DEFAULT 'in',                 -- which country's store shows it
  kind        TEXT NOT NULL DEFAULT 'festival' CHECK (kind IN ('festival', 'season')),  -- a season (shaadi) shows only when no festival does
  priority    INTEGER NOT NULL DEFAULT 50,
  show_from   TEXT NOT NULL,                       -- YYYY-MM-DD, India time
  day         TEXT,                                -- the festival itself
  show_until  TEXT NOT NULL,
  starts      TEXT,                                -- first day of the festival itself
  sale_from   TEXT,                                -- the sale: 15 days before it starts
  sale_until  TEXT,
  sale_headline TEXT NOT NULL DEFAULT '',
  sale_announce TEXT NOT NULL DEFAULT '',        -- {until} becomes the last sale day
  headline    TEXT NOT NULL DEFAULT '',
  announce    TEXT NOT NULL DEFAULT '',
  edit_title  TEXT NOT NULL DEFAULT '',
  link1_label TEXT NOT NULL DEFAULT '',
  link1_url   TEXT NOT NULL DEFAULT '',
  link2_label TEXT NOT NULL DEFAULT '',
  link2_url   TEXT NOT NULL DEFAULT '',
  image       TEXT NOT NULL DEFAULT '',
  products    TEXT NOT NULL DEFAULT '',             -- comma-separated product slugs for the festive edit
  active      INTEGER NOT NULL DEFAULT 1
);
CREATE INDEX IF NOT EXISTS festivals_dates ON festivals(show_from, show_until);

CREATE TABLE IF NOT EXISTS product_prices (        -- a price per currency, and per size when the size changes the price
  product_id  INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE,
  currency    TEXT NOT NULL,                       -- AUD, INR, USD
  variant     TEXT NOT NULL DEFAULT '',            -- the Size option value, or '' for one price
  price       INTEGER NOT NULL,                    -- minor units (cents, paise)
  compare_at  INTEGER,                             -- the old price, shown struck through
  PRIMARY KEY (product_id, currency, variant)
);
