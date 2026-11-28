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
date_default_timezone_set('Asia/Kolkata');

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

    $fresh = !is_file($path);
    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 5000; PRAGMA journal_mode = WAL;');
    if ($fresh || !$pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='products'")->fetchColumn()) {
        $pdo->exec((string) file_get_contents(__DIR__ . '/schema.sql'));
        seed_db($pdo);
    }
    return $pdo;
}

// First run: the categories and products the storefront started with.
function seed_db(PDO $pdo): void
{
    if ((int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn() > 0) return;
    $cats = json_decode((string) file_get_contents(__DIR__ . '/seed/categories.json'), true);
    $prods = json_decode((string) file_get_contents(__DIR__ . '/seed/products.json'), true);
    $pdo->beginTransaction();
    $c = $pdo->prepare('INSERT INTO categories (id, name, tint, sort) VALUES (?, ?, ?, ?)');
    foreach ($cats as $i => $cat) $c->execute([$cat['id'], $cat['name'], $cat['tint'], $i]);
    $p = $pdo->prepare('INSERT INTO products (slug, seller_id, cat, name, blurb, details, img, img_pos, tag, status, sort)
                        VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?, \'approved\', ?)');
    foreach ($prods as $i => $x) {
        $p->execute([$x['id'], $x['cat'], $x['name'], $x['blurb'], json_encode($x['details']), $x['img'], $x['imgPos'], $x['tag'] ?: null, $i]);
    }
    $pdo->commit();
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
function rupees(?int $n): string { return $n === null ? '' : '&#8377;' . number_format($n); }

function json_out($data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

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
const PAYMENTS = ['cod' => 'Cash on Delivery', 'upi' => 'UPI', 'link' => 'Card or Net Banking'];
const PRODUCT_STATUSES = ['draft' => 'Draft', 'pending' => 'Waiting for review', 'approved' => 'Live', 'rejected' => 'Changes needed'];
const TAGS = ['New', 'Trending', 'Gift pick'];
const STATES = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh',
    'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh',
    'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra',
    'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu',
    'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];

/* ---------------------------------------------------------------- sessions */

function session_start_safe(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('xo_portal');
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

function password_problem(string $p): ?string
{
    if (strlen($p) < 10) return 'Use at least 10 characters for the password.';
    return null;
}

/* ------------------------------------------------------------------ uploads */

// Re-encodes the photo with GD (which also strips anything hidden in it) to a
// JPEG no wider than 1200px. Returns the public path, or throws.
function save_upload(array $file): string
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
    $scale = min(1, 1200 / $w);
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
        ? ['index' => 'Dashboard', 'orders' => 'Orders', 'products' => 'Products', 'sellers' => 'Sellers', 'customers' => 'Customers', 'categories' => 'Categories', 'account' => 'My Account']
        : ['index' => 'Dashboard', 'products' => 'My Products', 'orders' => 'Orders', 'account' => 'Business Profile'];
    $label = $area === 'admin' ? 'Admin' : 'Seller Hub';
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="en-IN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow"><title>' . h($title) . ' | Xomexo ' . $label . '</title>';
    echo '<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">';
    echo '<link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="/assets/css/portal.css?v=p2"></head><body class="portal portal--' . h($area) . '">';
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
