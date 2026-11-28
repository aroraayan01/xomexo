-- Xomexo database (SQLite). Created automatically on first use by db() in
-- bootstrap.php. Money is whole rupees and is never shown on the storefront.

CREATE TABLE IF NOT EXISTS users (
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
  img          TEXT NOT NULL DEFAULT '',
  img_pos      TEXT NOT NULL DEFAULT '50% 50%',
  tag          TEXT,                                               -- New | Trending | Gift pick
  status       TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('draft', 'pending', 'approved', 'rejected')),
  active       INTEGER NOT NULL DEFAULT 1,
  in_stock     INTEGER NOT NULL DEFAULT 1,
  seller_price INTEGER,                                            -- private: what the seller charges Xomexo
  review_note  TEXT NOT NULL DEFAULT '',
  sort         INTEGER NOT NULL DEFAULT 0,
  created_at   TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE IF NOT EXISTS orders (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  ref          TEXT NOT NULL UNIQUE,
  name         TEXT NOT NULL,
  phone        TEXT NOT NULL,
  line         TEXT NOT NULL,
  landmark     TEXT NOT NULL DEFAULT '',
  city         TEXT NOT NULL,
  state        TEXT NOT NULL,
  pincode      TEXT NOT NULL,
  payment      TEXT NOT NULL DEFAULT 'cod',
  rewards      TEXT NOT NULL DEFAULT '[]',                         -- JSON [{label, code}]
  status       TEXT NOT NULL DEFAULT 'new' CHECK (status IN ('new', 'quoted', 'confirmed', 'shipped', 'delivered', 'cancelled')),
  quote_total  INTEGER,                                            -- private until we tell the customer ourselves
  admin_note   TEXT NOT NULL DEFAULT '',
  ip           TEXT NOT NULL DEFAULT '',
  created_at   TEXT NOT NULL DEFAULT (datetime('now')),
  updated_at   TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS orders_phone ON orders(phone);

CREATE TABLE IF NOT EXISTS order_items (
  id          INTEGER PRIMARY KEY AUTOINCREMENT,
  order_id    INTEGER NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  product_id  INTEGER REFERENCES products(id) ON DELETE SET NULL,
  seller_id   INTEGER REFERENCES users(id) ON DELETE SET NULL,
  name        TEXT NOT NULL,
  qty         INTEGER NOT NULL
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

CREATE TABLE IF NOT EXISTS login_attempts (
  ip         TEXT NOT NULL,
  email      TEXT NOT NULL,
  created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
CREATE INDEX IF NOT EXISTS login_attempts_ip ON login_attempts(ip, created_at);
