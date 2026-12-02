<?php
/* Xomexo back end: config, database, sessions, CSRF, auth, layout, helpers.
   Plain PHP 8.2 (the server runs ea-php82), no framework, no Composer.
   Every page in /admin, /seller and /api starts with:
       require __DIR__ . '/../app/bootstrap.php';                              */

declare(strict_types=1);

const XO_ROOT = __DIR__ . '/..';

/* ------------------------------------------------------------------ config */

function cfg(string $key)
{
    static $c = null;
    if ($c === null) {
        $file = __DIR__ . '/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('Xomexo is not configured yet: copy app/config.sample.php to app/config.php.');
        }
        $c = require $file;
    }
    return $c[$key] ?? null;
}

if (cfg('production')) {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}
require __DIR__ . '/countries.php';
// dates (order refs, "today" for festivals) follow the country this request is for
date_default_timezone_set(COUNTRIES[current_country()]['tz']);

/* ---------------------------------------------------------------- database */

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $path = (string) cfg('db_path');
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
        throw new RuntimeException('Cannot create the data folder ' . $dir);
    }
    // refuse to keep the database anywhere it could be downloaded
    $site = realpath(XO_ROOT);
    $real = realpath($dir);
    if ($site && $real && str_starts_with($real . DIRECTORY_SEPARATOR, $site . DIRECTORY_SEPARATOR)) {
        http_response_code(500);
        exit('The database folder is inside the website. Set db_path in app/config.php to a folder outside it.');
    }

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL;');
    migrate($pdo);
    return $pdo;
}

// Bump SCHEMA_VERSION when schema.sql gains tables; put column changes to
// existing tables in $migrations under the version that introduces them.
const SCHEMA_VERSION = 8;   // 3: festivals, 4: festival sales, 5: countries and prices, 6: India and US open, 7: bulk prices, 8: Australia only, its own festival photos
function migrate(PDO $pdo): void
{
    $v = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    if ($v >= SCHEMA_VERSION) return;
    $migrations = [
        4 => ['ALTER TABLE festivals ADD COLUMN starts TEXT', 'ALTER TABLE festivals ADD COLUMN sale_from TEXT', 'ALTER TABLE festivals ADD COLUMN sale_until TEXT',
              "ALTER TABLE festivals ADD COLUMN sale_headline TEXT NOT NULL DEFAULT ''", "ALTER TABLE festivals ADD COLUMN sale_announce TEXT NOT NULL DEFAULT ''",
              "ALTER TABLE orders ADD COLUMN sale TEXT NOT NULL DEFAULT ''",
              'DELETE FROM festivals'],   // the calendar was rebuilt with sales; it had never been deployed, so reseed
        // Countries: everything before this was the India store, so existing rows default to India.
        5 => ["ALTER TABLE products ADD COLUMN description TEXT NOT NULL DEFAULT ''", "ALTER TABLE products ADD COLUMN highlights TEXT NOT NULL DEFAULT '[]'",
              "ALTER TABLE products ADD COLUMN img_colour TEXT NOT NULL DEFAULT ''", "ALTER TABLE product_images ADD COLUMN colour TEXT NOT NULL DEFAULT ''",
              "ALTER TABLE addresses ADD COLUMN country TEXT NOT NULL DEFAULT 'in'",
              "ALTER TABLE orders ADD COLUMN country TEXT NOT NULL DEFAULT 'in'", "ALTER TABLE orders ADD COLUMN currency TEXT NOT NULL DEFAULT 'INR'",
              'ALTER TABLE orders ADD COLUMN subtotal INTEGER', 'ALTER TABLE order_items ADD COLUMN unit_price INTEGER',
              "ALTER TABLE festivals ADD COLUMN country TEXT NOT NULL DEFAULT 'in'",
              'UPDATE orders SET quote_total = quote_total * 100 WHERE quote_total IS NOT NULL',   // whole rupees -> paise, like every other amount now
              'DELETE FROM festivals'],   // reseeded with a calendar per country
        // every country store opens (the owner's call, 2026-12-02); INR and USD prices are added below
        6 => ["UPDATE settings SET value = 'au,in,us' WHERE key = 'countries_active'"],
        7 => ['ALTER TABLE products ADD COLUMN bulk_moq INTEGER', 'ALTER TABLE products ADD COLUMN bulk_pct INTEGER', 'ALTER TABLE order_items ADD COLUMN bulk INTEGER NOT NULL DEFAULT 0'],
        // Australia is the main store and the only one open (the owner's call, 2026-12-02); its calendar is reseeded with its own photos and four seasons
        8 => ["UPDATE settings SET value = 'au' WHERE key = 'countries_active'", "DELETE FROM festivals WHERE country = 'au'",
              "UPDATE products SET description = REPLACE(description, 'Our most popular towel. ', '') WHERE slug = 'everyday-bath-towel'"],   // a claim a new store cannot make
    ];
    $pdo->exec((string) file_get_contents(__DIR__ . '/schema.sql'));
    for ($n = $v + 1; $n <= SCHEMA_VERSION; $n++) foreach ($migrations[$n] ?? [] as $sql) {
        // a fresh database already has the column from schema.sql
        try { $pdo->exec($sql); } catch (PDOException $e) { if (stripos($e->getMessage(), 'duplicate column') === false) throw $e; }
    }
    seed_db($pdo);
    if ($v < 6) seed_missing_prices($pdo);
    if ($v > 0 && $v < 8) seed_festivals($pdo, 'au');
    $pdo->exec('PRAGMA user_version = ' . SCHEMA_VERSION);
}

// First run (and the move to countries): the festival calendars and the catalogue.
function seed_db(PDO $pdo): void
{
    if ((int) $pdo->query('SELECT COUNT(*) FROM festivals')->fetchColumn() === 0) seed_festivals($pdo);
    if ((int) $pdo->query('SELECT COUNT(*) FROM product_prices')->fetchColumn() === 0) seed_catalogue($pdo);
}

// The festival calendars from seed/festivals.json: every country, or one.
function seed_festivals(PDO $pdo, ?string $only = null): void
{
    $f = $pdo->prepare('INSERT INTO festivals (slug, country, type, name, kind, priority, show_from, day, show_until, headline, announce, edit_title,
                          link1_label, link1_url, link2_label, link2_url, image, products, starts, sale_from, sale_until, sale_headline, sale_announce)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach (json_decode((string) file_get_contents(__DIR__ . '/seed/festivals.json'), true) as $x) {
        if ($only !== null && $x['country'] !== $only) continue;
        $f->execute([$x['slug'], $x['country'], $x['type'], $x['name'], $x['kind'], $x['priority'], $x['show_from'], $x['day'], $x['show_until'], $x['headline'],
                     $x['announce'], $x['edit_title'], $x['link1_label'], $x['link1_url'], $x['link2_label'], $x['link2_url'], $x['image'], $x['products'],
                     $x['starts'], $x['sale_from'], $x['sale_until'], $x['sale_headline'], $x['sale_announce']]);
    }
}

// Prices from seed/catalogue.json that a product does not have yet (a new
// currency). Never overwrites a price set in Admin.
function seed_missing_prices(PDO $pdo): void
{
    $data = json_decode((string) file_get_contents(__DIR__ . '/seed/catalogue.json'), true);
    $price = $pdo->prepare('INSERT OR IGNORE INTO product_prices (product_id, currency, variant, price, compare_at) SELECT id, ?, ?, ?, ? FROM products WHERE slug = ?');
    foreach ($data['products'] as $x) foreach ($x['prices'] as $currency => $byVariant) {
        if ((int) $pdo->query('SELECT COUNT(*) FROM product_prices pp JOIN products p ON p.id = pp.product_id WHERE p.slug = ' . $pdo->quote($x['slug']) . ' AND pp.currency = ' . $pdo->quote($currency))->fetchColumn()) continue;
        foreach ($byVariant as $variant => $pr) $price->execute([$currency, $variant, $pr['price'], $pr['compare'], $x['slug']]);
    }
}

// The three-category range (leather goods, duvet covers, towels) from
// seed/catalogue.json, with prices in every currency. Xomexo's own products from the
// earlier range are hidden, not deleted, so old orders still show them; seller
// products stay as they are but only appear in a country once they have a
// price in its currency. Safe to run again: products are matched by slug.
function seed_catalogue(PDO $pdo): void
{
    $data = json_decode((string) file_get_contents(__DIR__ . '/seed/catalogue.json'), true);
    $pdo->beginTransaction();
    $pdo->exec('UPDATE categories SET sort = sort + 100 WHERE sort < 100');
    $c = $pdo->prepare('INSERT INTO categories (id, name, tint, sort) VALUES (?, ?, ?, ?) ON CONFLICT(id) DO UPDATE SET name = excluded.name, tint = excluded.tint, sort = excluded.sort');
    foreach ($data['categories'] as $i => $cat) $c->execute([$cat['id'], $cat['name'], $cat['tint'], $i]);
    $pdo->exec('UPDATE products SET active = 0 WHERE seller_id IS NULL');
    $p = $pdo->prepare("INSERT INTO products (slug, seller_id, cat, name, blurb, description, highlights, details, options, img, img_colour, origin, tag, status, active, sort)
                        VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', ?, 'approved', 1, ?)
                        ON CONFLICT(slug) DO UPDATE SET cat = excluded.cat, name = excluded.name, blurb = excluded.blurb, description = excluded.description,
                          highlights = excluded.highlights, details = excluded.details, options = excluded.options, img = excluded.img, img_colour = excluded.img_colour,
                          origin = excluded.origin, tag = excluded.tag, status = 'approved', active = 1, sort = excluded.sort, updated_at = datetime('now')");
    $img = $pdo->prepare('INSERT INTO product_images (product_id, img, colour, sort) VALUES (?, ?, ?, ?)');
    $price = $pdo->prepare('INSERT OR REPLACE INTO product_prices (product_id, currency, variant, price, compare_at) VALUES (?, ?, ?, ?, ?)');
    foreach ($data['products'] as $i => $x) {
        $first = $x['images'][0];
        $p->execute([$x['slug'], $x['cat'], $x['name'], $x['blurb'], $x['description'], json_encode($x['highlights']), json_encode($x['details']),
                     json_encode($x['options']), $first['src'], $first['colour'], $x['tag'], $i]);
        $id = (int) $pdo->query('SELECT id FROM products WHERE slug = ' . $pdo->quote($x['slug']))->fetchColumn();
        $pdo->exec('DELETE FROM product_images WHERE product_id = ' . $id);
        foreach (array_slice($x['images'], 1) as $n => $im) $img->execute([$id, $im['src'], $im['colour'], $n]);
        foreach ($x['prices'] as $currency => $byVariant) foreach ($byVariant as $variant => $pr) $price->execute([$id, $currency, $variant, $pr['price'], $pr['compare']]);
    }
    $pdo->commit();
}

/* --------------------------------------------------------------- festivals */

// The festival or season a country's store should dress up for on a given
// local date (each country has its own calendar).
// Each festival runs a sale for the 15 days before it starts (sale_from to
// sale_until), then its own days (starts to show_until). When two collide:
//   1. a festival beats a season (shaadi season, summer);
//   1b. the festival whose own day it is always shows that day, and only it;
//   2. a festival on its own days beats another festival's sale, so a Holi
//      sale never covers Eid itself;
//   3. otherwise the bigger festival (higher priority) gets the spot;
//   4. then the one whose day is nearest.
// Returns null on ordinary days. The row gains 'mode': 'sale' or 'festival'.
function season_for(?string $date = null, ?string $cc = null): ?array
{
    $cc = $cc ?? current_country();
    $date = $date ?: (new DateTime('now', new DateTimeZone(COUNTRIES[$cc]['tz'])))->format('Y-m-d');
    $row = q("SELECT f.*, CASE WHEN f.sale_from IS NOT NULL AND ? BETWEEN f.sale_from AND f.sale_until THEN 'sale' ELSE 'festival' END mode
              FROM festivals f WHERE f.active = 1 AND f.country = ? AND f.show_from <= ? AND f.show_until >= ?
              ORDER BY CASE f.kind WHEN 'festival' THEN 0 ELSE 1 END,
                       CASE WHEN ? IN (f.day, f.starts) AND NOT (f.sale_from IS NOT NULL AND ? BETWEEN f.sale_from AND f.sale_until) THEN 0 ELSE 1 END,
                       CASE WHEN f.sale_from IS NOT NULL AND ? BETWEEN f.sale_from AND f.sale_until THEN 1 ELSE 0 END,
                       f.priority DESC,
                       CASE WHEN f.day IS NULL THEN 99999 ELSE ABS(julianday(f.day) - julianday(?)) END, f.id
              LIMIT 1", [$date, $cc, $date, $date, $date, $date, $date, $date])->fetch();
    return $row ?: null;
}
function season_out(?array $f): ?array
{
    if (!$f) return null;
    $sale = ($f['mode'] ?? '') === 'sale';
    $until = $sale ? $f['sale_until'] : $f['show_until'];
    $nice = date('j M', strtotime((string) $until));
    $out = ['slug' => $f['slug'], 'type' => $f['type'], 'name' => $f['name'], 'kind' => $f['kind'], 'day' => $f['day'], 'starts' => $f['starts'],
            'mode' => $sale ? 'sale' : 'festival', 'until' => $until,
            'headline' => $sale && $f['sale_headline'] !== '' ? $f['sale_headline'] : $f['headline'],
            'announce' => str_replace('{until}', $nice, $sale && $f['sale_announce'] !== '' ? $f['sale_announce'] : $f['announce']),
            'editTitle' => $sale ? ($f['sale_headline'] !== '' ? $f['sale_headline'] : $f['name'] . ' sale') : ($f['edit_title'] ?: $f['name']),
            'image' => $f['image'],
            'links' => array_values(array_filter([[$sale ? 'Shop the sale' : $f['link1_label'], $f['link1_url']], [$f['link2_label'], $f['link2_url']]], fn($l) => $l[0] !== '' && $l[1] !== '')),
            'products' => array_values(array_filter(array_map('trim', explode(',', $f['products'])))) ];
    return $out;
}
// What to record on an order placed today: "Diwali sale" while one runs.
function current_sale_label(?string $cc = null): string
{
    $s = season_for(null, $cc);
    if (!$s || $s['mode'] !== 'sale') return '';
    $h = $s['sale_headline'] !== '' ? preg_replace('/^The /', '', $s['sale_headline']) : $s['name'] . ' sale';
    return $h;
}

/* ------------------------------------------------------------------- bulk */

// Bulk buying: a product bought in at least its MOQ (all its colours and sizes
// together) is charged its bulk price, the retail price less its discount.
// Each product can set its own MOQ and discount; otherwise the store's apply.
// Returns ['moq' => int, 'pct' => int] or null when the product has no bulk price.
function bulk_terms(array $product): ?array
{
    $moq = $product['bulk_moq'] !== null && $product['bulk_moq'] !== '' ? (int) $product['bulk_moq'] : (int) setting('bulk_moq');
    $pct = $product['bulk_pct'] !== null && $product['bulk_pct'] !== '' ? (int) $product['bulk_pct'] : (int) setting('bulk_pct');
    return $moq >= 2 && $pct > 0 && $pct < 100 ? ['moq' => $moq, 'pct' => $pct] : null;
}
// The bulk price of one unit, in minor units; rupees round to the whole rupee.
// main.js does the same sum (bulkPrice), so the bag and the order agree.
function bulk_price(int $price, int $pct, string $currency): int
{
    $v = $price * (100 - $pct) / 100;
    return (int) ($currency === 'INR' ? round($v / 100) * 100 : round($v));
}

/* ---------------------------------------------------------------- settings */

// Store details the admin edits under Settings. Defaults until they are saved.
const SETTING_DEFAULTS = [
    'store_name'        => 'Xomexo',
    'support_email'     => 'hello@xomexo.com',
    'support_phone'     => '',
    'support_hours'     => 'Monday to Saturday, 10am to 7pm',
    'business_name'     => '',
    'business_address'  => '',
    'gstin'             => '',
    'grievance_name'    => '',
    'grievance_email'   => 'hello@xomexo.com',
    'grievance_phone'   => '',
    'warehouse_address' => '',
    'delivery_days'     => '4 to 7 working days',
    'return_days'       => '7',
    'blocked_pincodes'  => '',            // comma separated; a prefix like "744" blocks 744xxx
    'spin_enabled'      => '1',
    'countries_active'  => 'au',          // comma separated country codes (Admin > Countries); Australia is the main store
    'bulk_moq'          => '20',          // bulk price from this many of one product (colours and sizes together)
    'bulk_pct'          => '15',          // bulk discount in %; 0 turns bulk prices off
];
function setting(string $key): string
{
    static $all = null;
    if ($all === null) $all = q('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    $v = $all[$key] ?? null;
    if ($v === null && $key === 'warehouse_address') $v = (string) cfg('warehouse_address');
    return (string) ($v ?? SETTING_DEFAULTS[$key] ?? '');
}
// A store detail for one country: its own value (Admin > Countries) if set, else the shared one.
const COUNTRY_SETTINGS = ['support_phone', 'support_hours', 'business_name', 'business_address', 'gstin', 'grievance_name', 'grievance_email', 'grievance_phone',
                          'warehouse_address', 'delivery_days', 'return_days', 'blocked_pincodes'];
function csetting(string $key, ?string $cc = null): string
{
    $own = setting($key . '@' . ($cc ?? current_country()));
    return $own !== '' ? $own : setting($key);
}
function set_setting(string $key, string $value): void
{
    q('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
}
// true when we do not deliver to this pincode
function pincode_blocked(string $pin, ?string $cc = null): bool
{
    foreach (array_filter(array_map('trim', explode(',', csetting('blocked_pincodes', $cc)))) as $prefix) {
        if ($prefix !== '' && str_starts_with($pin, $prefix)) return true;
    }
    return false;
}

function q(string $sql, array $args = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st;
}
function q1(string $sql, array $args = []): ?array
{
    $row = q($sql, $args)->fetch();
    return $row === false ? null : $row;
}
function qv(string $sql, array $args = [])
{
    return q($sql, $args)->fetchColumn();
}

/* ----------------------------------------------------------------- helpers */

function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function post(string $k, string $d = ''): string { return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : $d; }
function get(string $k, string $d = ''): string { return isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : $d; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function client_ip(): string { return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function nice_date(?string $sql): string { return $sql ? date('j M Y, g:i a', strtotime($sql . ' UTC')) : ''; }
function rupees(?int $n): string { return $n === null ? '' : '&#8377;' . number_format($n); }   // seller prices and payouts

function json_out($data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

// fputcsv with the escape argument spelled out (PHP 8.4 wants it explicit)
function csv_put($fh, array $row): void { fputcsv($fh, $row, ',', '"', ''); }

function slugify(string $s): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $s) ?? '', '-'));
    return $s !== '' ? substr($s, 0, 60) : 'item';
}

function notify_mail(string $subject, string $body, ?string $to = null): void
{
    $to = $to ?: (string) cfg('notify_email');
    $from = (string) cfg('from_email');
    $headers = "From: Xomexo <$from>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
    @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-f' . $from);
}

const ORDER_STATUSES = [
    'new'       => 'Received',
    'quoted'    => 'Quote sent',
    'confirmed' => 'Confirmed',
    'shipped'   => 'Shipped',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled',
];
// every payment method's label, for orders from any country (each country offers its own: COUNTRIES[..]['payments'])
const PAYMENTS = COUNTRIES['in']['payments'] + COUNTRIES['au']['payments'] + COUNTRIES['us']['payments'];
const PRODUCT_STATUSES = ['draft' => 'Draft', 'pending' => 'Waiting for review', 'approved' => 'Live', 'rejected' => 'Changes needed'];
const TAGS = ['New', 'Trending', 'Gift pick'];
const STATES = [   // India: seller addresses
    'Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh',
    'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh',
    'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra',
    'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu',
    'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];

/* ---------------------------------------------------------------- sessions */

function session_start_safe(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('xo_sess');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function csrf_token(): string
{
    session_start_safe();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_check(): void
{
    if (!hash_equals(csrf_token(), post('csrf'))) {
        http_response_code(400);
        exit('This form expired. Go back, reload the page and try again.');
    }
}

function flash(string $msg, string $type = 'ok'): void { session_start_safe(); $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): string
{
    session_start_safe();
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) $out .= '<div class="flash flash--' . h($type) . '">' . h($msg) . '</div>';
    unset($_SESSION['flash']);
    return $out;
}

/* -------------------------------------------------------------------- auth */

function current_user(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    session_start_safe();
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $u = q1('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']]);
        if (!$u || $u['status'] === 'suspended' || $u['status'] === 'rejected') { $u = null; unset($_SESSION['uid']); }
    }
    return $u;
}

function require_role(string $role): array
{
    $u = current_user();
    if (!$u || $u['role'] !== $role) redirect('/' . $role . '/login.php');
    if ($role === 'admin' && $u['status'] !== 'active') redirect('/admin/login.php');
    return $u;
}

// returns null on success, or an error message
function attempt_login(string $email, string $password, string $role): ?string
{
    $ip = client_ip();
    q("DELETE FROM login_attempts WHERE created_at < datetime('now', '-1 day')");
    $recent = (int) qv("SELECT COUNT(*) FROM login_attempts WHERE (ip = ? OR email = ?) AND created_at > datetime('now', '-15 minutes')", [$ip, strtolower($email)]);
    if ($recent >= 8) return 'Too many attempts. Please wait 15 minutes and try again.';

    $u = q1('SELECT * FROM users WHERE email = ? AND role = ?', [$email, $role]);
    if (!$u || !password_verify($password, $u['password_hash'])) {
        q('INSERT INTO login_attempts (ip, email) VALUES (?, ?)', [$ip, strtolower($email)]);
        return 'That email and password do not match.';
    }
    if ($u['status'] === 'suspended') return 'This account is suspended. Write to ' . cfg('notify_email') . '.';
    if ($u['status'] === 'rejected') return 'This application was not approved. Write to ' . cfg('notify_email') . ' with any questions.';
    if ($role === 'admin' && $u['status'] !== 'active') return 'This admin account is not active.';

    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    session_start_safe();
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $u['id'];
    q("UPDATE users SET last_login = datetime('now') WHERE id = ?", [$u['id']]);
    return null;
}

function logout(): void
{
    session_start_safe();
    $_SESSION = [];
    session_regenerate_id(true);
    session_destroy();
}

/* --------------------------------------------- customers and the JSON API */

// Customers sign in with a one-time code sent to their email; no passwords.
function current_customer(): ?array
{
    static $c = false;
    if ($c !== false) return $c;
    session_start_safe();
    $c = !empty($_SESSION['cid']) ? q1('SELECT * FROM customers WHERE id = ?', [$_SESSION['cid']]) : null;
    if (!$c) unset($_SESSION['cid']);
    return $c;
}

// Every state-changing API call must be a JSON POST carrying X-Xomexo: 1.
// A cross-site form cannot set either, so this doubles as CSRF protection.
function api_in(): array
{
    if (!is_post()) json_out(['error' => 'POST only'], 405);
    if (stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0 || ($_SERVER['HTTP_X_XOMEXO'] ?? '') !== '1') {
        json_out(['error' => 'Bad request'], 400);
    }
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) json_out(['error' => 'Bad request'], 400);
    return $in;
}
function api_customer(): array
{
    $c = current_customer();
    if (!$c) json_out(['error' => 'Please sign in again.', 'signedOut' => true], 401);
    return $c;
}
function device_id($v): string
{
    $v = (string) $v;
    return preg_match('/^[a-f0-9]{32}$/', $v) ? $v : '';
}

/* ----------------------------------------------------------------- rewards */

// The wheel, server side. The browser draws the same eight segments in the
// same order (fun.js WHEEL); the server picks the segment, so prizes are real.
const WHEEL = [
    ['Free delivery', 22, true],
    ['Free gift wrap', 20, true],
    ['A free mystery gift', 9, true],
    ['Priority dispatch', 15, true],
    ['Buy 2, get 1 free', 7, true],
    ['A handwritten thank-you card', 9, true],
    ['So close', 12, false],
    ['A free surprise add-on', 6, true],
];
const SCRATCH = [
    ['A mystery gift in your next parcel', 20],
    ['Free delivery on your next order', 30],
    ['Free gift wrapping on your next order', 25],
    ['Buy 2, get 1 free on your next order', 10],
    ['A sweet surprise in your next parcel', 15],
];
const SPIN_DAYS = 7;
const SCRATCH_DAYS = 30;

function weighted_pick(array $list, int $weightAt): int
{
    $total = array_sum(array_column($list, $weightAt));
    $r = random_int(1, $total);
    foreach ($list as $i => $x) { $r -= $x[$weightAt]; if ($r <= 0) return $i; }
    return count($list) - 1;
}
function reward_code(): string
{
    $alpha = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    do {
        $s = 'XO-';
        for ($i = 0; $i < 4; $i++) $s .= $alpha[random_int(0, strlen($alpha) - 1)];
    } while (qv('SELECT 1 FROM rewards WHERE code = ?', [$s]));
    return $s;
}
function issue_reward(string $label, string $source, string $device, ?int $customer, ?int $fromOrder, int $days): array
{
    $code = reward_code();
    q("INSERT INTO rewards (code, label, source, device, customer_id, from_order, ip, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, datetime('now', ?))",
      [$code, $label, $source, $device, $customer, $fromOrder, client_ip(), '+' . $days . ' days']);
    return q1('SELECT * FROM rewards WHERE code = ?', [$code]);
}
// rewards this browser or this signed-in customer can still use
function open_rewards(string $device, ?int $customer): array
{
    if ($device === '' && !$customer) return [];
    return q("SELECT code, label, source, expires_at FROM rewards
              WHERE used_order IS NULL AND expires_at > datetime('now') AND ((device <> '' AND device = ?) OR (customer_id IS NOT NULL AND customer_id = ?))
              ORDER BY id", [$device, $customer ?? -1])->fetchAll();
}
function reward_out(array $r): array
{
    return ['code' => $r['code'], 'label' => $r['label'], 'source' => $r['source'] === 'spin' ? 'Spin & Win' : 'Scratch card',
            'until' => date('j M Y', strtotime($r['expires_at'] . ' UTC') - 1)];
}

function password_problem(string $p): ?string
{
    if (strlen($p) < 10) return 'Use at least 10 characters for the password.';
    return null;
}

/* ------------------------------------------------------------------ uploads */

// Re-encodes the photo with GD (which also strips anything hidden in it) to a
// JPEG no wider than $maxWidth (1200px for products, 2000px for banners). Returns the public path, or throws.
function save_upload(array $file, int $maxWidth = 1200): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('The photo did not upload. Try again.');
    if ($file['size'] > 6 * 1024 * 1024) throw new RuntimeException('The photo is larger than 6 MB.');
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $img = match ($type) {
        'image/jpeg' => @imagecreatefromjpeg($file['tmp_name']),
        'image/png'  => @imagecreatefrompng($file['tmp_name']),
        'image/webp' => @imagecreatefromwebp($file['tmp_name']),
        default => false,
    };
    if (!$img) throw new RuntimeException('Upload a JPG, PNG or WebP photo.');
    $w = imagesx($img); $hgt = imagesy($img);
    if ($w < 400 || $hgt < 400) throw new RuntimeException('The photo is too small. Use one at least 400 x 400 pixels.');
    $scale = min(1, $maxWidth / $w);
    $out = imagecreatetruecolor((int) round($w * $scale), (int) round($hgt * $scale));
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
    imagecopyresampled($out, $img, 0, 0, 0, 0, imagesx($out), imagesy($out), $w, $hgt);
    $dir = (string) cfg('upload_dir');
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $name = bin2hex(random_bytes(10)) . '.jpg';
    imagejpeg($out, $dir . '/' . $name, 84);
    imagedestroy($img); imagedestroy($out);
    return rtrim((string) cfg('upload_url'), '/') . '/' . $name;
}

/* ------------------------------------------------------------------- layout */

function portal_head(string $area, string $title, string $active = '', ?array $user = null): void
{
    $nav = $area === 'admin'
        ? ['index' => 'Dashboard', 'orders' => 'Orders', 'requests' => 'Returns & cancellations', 'products' => 'Products', 'reviews' => 'Reviews',
           'sellers' => 'Sellers', 'payouts' => 'Seller payouts', 'customers' => 'Customers', 'rewards' => 'Rewards', 'reports' => 'Reports',
           'categories' => 'Categories', 'festivals' => 'Festivals & seasons', 'countries' => 'Countries', 'settings' => 'Store settings', 'account' => 'Admins & password']
        : ['index' => 'Dashboard', 'products' => 'My Products', 'upload' => 'Bulk upload', 'orders' => 'Orders', 'sales' => 'Sales & payouts', 'account' => 'Business Profile'];
    $label = $area === 'admin' ? 'Admin' : 'Seller Hub';
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="en-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow"><title>' . h($title) . ' | Xomexo ' . $label . '</title>';
    echo '<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">';
    echo '<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="/assets/css/portal.css?v=p3"></head><body class="portal portal--' . h($area) . '">';
    echo '<header class="p-top"><a class="p-logo" href="/' . $area . '/">xomexo <span>' . $label . '</span></a>';
    if ($user) {
        echo '<div class="p-user"><span>' . h($user['name']) . '</span><a href="/" target="_blank" rel="noopener">View store</a>';
        echo '<form method="post" action="/' . $area . '/logout.php">' . csrf_field() . '<button type="submit">Sign out</button></form></div>';
    }
    echo '</header>';
    if ($user) {
        echo '<div class="p-shell"><nav class="p-nav">';
        foreach ($nav as $k => $v) echo '<a href="/' . $area . '/' . ($k === 'index' ? '' : $k . '.php') . '"' . ($k === $active ? ' aria-current="page"' : '') . '>' . h($v) . '</a>';
        echo '</nav><main class="p-main">';
    } else {
        echo '<main class="p-auth">';
    }
    echo flashes();
}

function portal_foot(?array $user = null): void
{
    echo $user ? '</main></div>' : '</main>';
    echo '</body></html>';
}

function badge(string $status, array $labels): string
{
    return '<span class="badge badge--' . h($status) . '">' . h($labels[$status] ?? $status) . '</span>';
}
