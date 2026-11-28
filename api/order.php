<?php
/* POST /api/order.php  — a customer places an order request from the list
   drawer. Body (JSON): { items: [{id, qty}], address: {...}, payment, rewards: [{label, code}] }
   Returns { ref }. There are no prices: we reply with a quote. */
require __DIR__ . '/../app/bootstrap.php';

if (!is_post()) json_out(['error' => 'POST only'], 405);
$in = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($in)) json_out(['error' => 'Bad request'], 400);

// light abuse limit: 10 orders an hour per IP
if ((int) qv("SELECT COUNT(*) FROM orders WHERE ip = ? AND created_at > datetime('now', '-1 hour')", [client_ip()]) >= 10) {
    json_out(['error' => 'Too many orders from this connection. Please try again later or write to ' . cfg('notify_email') . '.'], 429);
}

$a = is_array($in['address'] ?? null) ? $in['address'] : [];
$s = fn($k, $max = 120) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
$addr = ['name' => $s('name', 80), 'phone' => $s('phone', 10), 'line' => $s('line', 200), 'landmark' => $s('landmark', 120),
         'city' => $s('city', 80), 'state' => $s('state', 60), 'pincode' => $s('pincode', 6)];
$errors = [];
if ($addr['name'] === '') $errors[] = 'name';
if (!preg_match('/^[6-9]\d{9}$/', $addr['phone'])) $errors[] = 'mobile number';
if ($addr['line'] === '') $errors[] = 'address';
if ($addr['city'] === '') $errors[] = 'city';
if (!in_array($addr['state'], STATES, true)) $errors[] = 'state';
if (!preg_match('/^[1-9]\d{5}$/', $addr['pincode'])) $errors[] = 'pincode';
if ($errors) json_out(['error' => 'Please check your ' . implode(', ', $errors) . '.'], 422);

$payment = array_key_exists((string) ($in['payment'] ?? ''), PAYMENTS) ? $in['payment'] : 'cod';

$items = [];
foreach (array_slice(is_array($in['items'] ?? null) ? $in['items'] : [], 0, 50) as $it) {
    $qty = max(1, min(999, (int) ($it['qty'] ?? 1)));
    $p = q1("SELECT id, seller_id, name FROM products WHERE slug = ? AND status = 'approved' AND active = 1", [(string) ($it['id'] ?? '')]);
    if ($p) $items[] = ['product_id' => $p['id'], 'seller_id' => $p['seller_id'], 'name' => $p['name'], 'qty' => $qty];
}
if (!$items) json_out(['error' => 'Your list is empty, or those products are no longer available.'], 422);

$rewards = [];
foreach (array_slice(is_array($in['rewards'] ?? null) ? $in['rewards'] : [], 0, 5) as $r) {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string) ($r['code'] ?? '')));
    if (preg_match('/^XO-[A-Z0-9]{4}$/', $code)) $rewards[] = ['label' => mb_substr((string) ($r['label'] ?? ''), 0, 80), 'code' => $code];
}

function new_ref(): string
{
    $alpha = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    do {
        $s = '';
        for ($i = 0; $i < 4; $i++) $s .= $alpha[random_int(0, strlen($alpha) - 1)];
        $ref = 'XO-' . date('ymd') . '-' . $s;
    } while (qv('SELECT 1 FROM orders WHERE ref = ?', [$ref]));
    return $ref;
}

$pdo = db();
$pdo->beginTransaction();
$ref = new_ref();
q('INSERT INTO orders (ref, name, phone, line, landmark, city, state, pincode, payment, rewards, ip) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
  [$ref, $addr['name'], $addr['phone'], $addr['line'], $addr['landmark'], $addr['city'], $addr['state'], $addr['pincode'], $payment, json_encode($rewards), client_ip()]);
$oid = (int) $pdo->lastInsertId();
foreach ($items as $it) q('INSERT INTO order_items (order_id, product_id, seller_id, name, qty) VALUES (?,?,?,?,?)', [$oid, $it['product_id'], $it['seller_id'], $it['name'], $it['qty']]);
q("INSERT INTO order_events (order_id, status, note) VALUES (?, 'new', 'We have your order request and will send a quote within one working day.')", [$oid]);
$pdo->commit();

$body = "New order request $ref\n\n" .
    implode("\n", array_map(fn($i) => "- {$i['name']} x {$i['qty']}", $items)) . "\n\n" .
    "Deliver to:\n{$addr['name']}\n{$addr['line']}" . ($addr['landmark'] ? ", near {$addr['landmark']}" : '') . "\n{$addr['city']}, {$addr['state']} - {$addr['pincode']}\nMobile: {$addr['phone']}\n\n" .
    'Payment: ' . PAYMENTS[$payment] . "\n" .
    ($rewards ? 'Rewards: ' . implode(', ', array_map(fn($r) => "{$r['label']} ({$r['code']})", $rewards)) . "\n" : '') .
    "\nOpen it: " . cfg('site_url') . '/admin/order.php?ref=' . $ref . "\n";
notify_mail("New order $ref (" . count($items) . ' items)', $body);

json_out(['ref' => $ref]);
