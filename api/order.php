<?php
/* POST /api/order.php — place an order from the list drawer.
   Body: { items: [{id, qty, option}], address: {...} | addressId, payment, device, rewards: [code] }
   Returns { ref, applied: label|null, scratch: {code, label}|null }.
   There are no prices: we reply with the price and delivery date. */
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/customer.php';

$in = api_in();
$c = current_customer();
$device = device_id($in['device'] ?? '');

// light abuse limit: 10 orders an hour per IP
if ((int) qv("SELECT COUNT(*) FROM orders WHERE ip = ? AND created_at > datetime('now', '-1 hour')", [client_ip()]) >= 10) {
    json_out(['error' => 'Too many orders from this connection. Please try again later or write to ' . setting('support_email') . '.'], 429);
}

// delivery address: a saved one (signed in) or typed in
if ($c && !empty($in['addressId'])) {
    $addr = q1('SELECT name, phone, line, landmark, city, state, pincode, kind FROM addresses WHERE id = ? AND customer_id = ?', [(int) $in['addressId'], $c['id']]);
    if (!$addr) json_out(['error' => 'Please choose a delivery address.'], 422);
} else {
    [$addr, $err] = clean_address(is_array($in['address'] ?? null) ? $in['address'] : []);
    if ($err) json_out(['error' => $err], 422);
}
if (pincode_blocked($addr['pincode'])) json_out(['error' => 'Sorry, we do not deliver to ' . $addr['pincode'] . ' yet.'], 422);
$payment = array_key_exists((string) ($in['payment'] ?? ''), PAYMENTS) ? $in['payment'] : 'cod';

// items: must be live and in stock; options must be ones the product offers
$items = []; $problems = [];
foreach (array_slice(is_array($in['items'] ?? null) ? $in['items'] : [], 0, 50) as $it) {
    $qty = max(1, min(999, (int) ($it['qty'] ?? 1)));
    $p = q1("SELECT id, seller_id, name, options, in_stock, stock_qty, seller_price FROM products WHERE slug = ? AND status = 'approved' AND active = 1", [(string) ($it['id'] ?? '')]);
    if (!$p) continue;
    if (!$p['in_stock'] || ($p['stock_qty'] !== null && (int) $p['stock_qty'] < 1)) { $problems[] = $p['name'] . ' is out of stock'; continue; }
    if ($p['stock_qty'] !== null && $qty > (int) $p['stock_qty']) { $problems[] = 'only ' . $p['stock_qty'] . ' of ' . $p['name'] . ' left'; continue; }
    $chosen = is_array($it['option'] ?? null) ? $it['option'] : [];
    $parts = [];
    foreach (json_decode($p['options'], true) ?: [] as $opt) {
        $v = (string) ($chosen[$opt['name']] ?? '');
        if (!in_array($v, $opt['values'], true)) { $problems[] = 'choose a ' . strtolower($opt['name']) . ' for ' . $p['name']; continue 2; }
        $parts[] = $opt['name'] . ': ' . $v;
    }
    $items[] = ['product_id' => $p['id'], 'seller_id' => $p['seller_id'], 'name' => $p['name'], 'option' => implode(', ', $parts), 'qty' => $qty, 'seller_price' => $p['seller_price']];
}
if ($problems) json_out(['error' => 'Please check your list: ' . implode('; ', $problems) . '.'], 422);
if (!$items) json_out(['error' => 'Your list is empty, or those products are no longer available.'], 422);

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
$cid = $c ? (int) $c['id'] : null;

// one reward per order, and only a real, unused one that belongs to this browser or account
$applied = null;
$wanted = array_map(fn($x) => strtoupper((string) $x), is_array($in['rewards'] ?? null) ? $in['rewards'] : []);
foreach (open_rewards($device, $cid) as $r) {
    if (!$wanted || in_array($r['code'], $wanted, true)) { $applied = $r; break; }
}

$sale = current_sale_label();   // orders placed during a festival sale are quoted at sale prices
q('INSERT INTO orders (ref, customer_id, email, name, phone, line, landmark, city, state, pincode, payment, rewards, ip, sale) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
  [$ref, $cid, $c['email'] ?? '', $addr['name'], $addr['phone'], $addr['line'], $addr['landmark'], $addr['city'], $addr['state'], $addr['pincode'], $payment,
   json_encode($applied ? [['label' => $applied['label'], 'code' => $applied['code']]] : []), client_ip(), $sale]);
$oid = (int) $pdo->lastInsertId();
foreach ($items as $it) {
    q('INSERT INTO order_items (order_id, product_id, seller_id, name, option_text, qty, seller_price) VALUES (?,?,?,?,?,?,?)',
      [$oid, $it['product_id'], $it['seller_id'], $it['name'], $it['option'], $it['qty'], $it['seller_price']]);
}
if ($applied) q('UPDATE rewards SET used_order = ? WHERE code = ?', [$oid, $applied['code']]);
q("INSERT INTO order_events (order_id, status, note) VALUES (?, 'new', 'We have your order and will call or WhatsApp you with the price and delivery date within one working day.')", [$oid]);

// a scratch card for the next order: one a day per browser or account
$scratch = null;
$already = (int) qv("SELECT COUNT(*) FROM rewards WHERE source = 'scratch' AND created_at > datetime('now', '-1 day') AND ((device <> '' AND device = ?) OR (customer_id IS NOT NULL AND customer_id = ?))", [$device, $cid ?? -1]);
if (!$already && ($device !== '' || $cid)) {
    $pick = SCRATCH[weighted_pick(SCRATCH, 1)];
    $scratch = issue_reward($pick[0], 'scratch', $device, $cid, $oid, SCRATCH_DAYS);
}
$pdo->commit();

// remember a signed-in customer's payment choice
if ($c && $c['payment'] !== $payment) q('UPDATE customers SET payment = ? WHERE id = ?', [$payment, $cid]);

$lines = implode("\n", array_map(fn($i) => "- {$i['name']}" . ($i['option'] ? " ({$i['option']})" : '') . " x {$i['qty']}", $items));
$addrText = "{$addr['name']}\n{$addr['line']}" . ($addr['landmark'] ? ", near {$addr['landmark']}" : '') . "\n{$addr['city']}, {$addr['state']} - {$addr['pincode']}\nMobile: {$addr['phone']}";
notify_mail("New order $ref (" . count($items) . ' items)' . ($sale ? " - $sale" : ''), "New order $ref" . ($sale ? " (placed during the $sale: quote sale prices)" : '') . "\n\n$lines\n\nDeliver to:\n$addrText\n\nPayment: " . PAYMENTS[$payment] . "\n" .
    ($applied ? "Reward: {$applied['label']} ({$applied['code']})\n" : '') . "\nOpen it: " . cfg('site_url') . '/admin/order.php?ref=' . $ref . "\n");
if ($c && $c['email_updates']) {
    notify_mail("We have your order $ref", "Hello " . ($c['name'] ?: '') . ",\n\nThank you for your order $ref:\n\n$lines\n\n" . ($sale ? "It was placed during our $sale, so you get sale prices. " : '') . "We will call or WhatsApp you on {$addr['phone']} within one working day with the price and delivery date. Nothing is charged until you say yes.\n\nFollow it in My Orders: " . cfg('site_url') . "/account.html#orders\n\n" . setting('store_name') . "\n", $c['email']);
}

json_out(['ref' => $ref, 'sale' => $sale, 'applied' => $applied ? $applied['label'] : null, 'scratch' => $scratch ? reward_out($scratch) : null]);
