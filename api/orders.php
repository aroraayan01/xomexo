<?php
/* GET  -> the signed-in customer's orders (all devices)
   POST {action:'request', ref, type:'cancel'|'return', reason, details}
        works for a signed-in customer's own order, or for a guest who gives
        the order number and the mobile number used on it.                 */
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/customer.php';

if (!is_post()) {
    $c = api_customer();
    $rows = q('SELECT * FROM orders WHERE customer_id = ? ORDER BY id DESC LIMIT 100', [$c['id']])->fetchAll();
    json_out(['orders' => array_map('order_out', $rows)]);
}

$in = api_in();
if (($in['action'] ?? '') !== 'request') json_out(['error' => 'Unknown action'], 400);
$ref = strtoupper(trim((string) ($in['ref'] ?? '')));
$c = current_customer();
$o = $c ? q1('SELECT * FROM orders WHERE ref = ? AND customer_id = ?', [$ref, $c['id']]) : null;
if (!$o) $o = q1('SELECT * FROM orders WHERE ref = ? AND phone = ?', [$ref, trim((string) ($in['phone'] ?? ''))]);
if (!$o) json_out(['error' => 'We could not find that order.'], 404);

$type = ($in['type'] ?? '') === 'return' ? 'return' : 'cancel';
$reason = mb_substr(trim((string) ($in['reason'] ?? '')), 0, 120);
$details = mb_substr(trim((string) ($in['details'] ?? '')), 0, 1000);
$state = order_out($o, false);
if ($type === 'cancel' && !$state['canCancel']) json_out(['error' => 'This order can no longer be cancelled online. Please write to ' . setting('support_email') . '.'], 422);
if ($type === 'return' && !$state['canReturn']) json_out(['error' => 'Returns are open for ' . csetting('return_days', $o['country']) . ' days after delivery. Please write to ' . setting('support_email') . '.'], 422);
if ($reason === '') json_out(['error' => 'Please choose a reason.'], 422);

q('INSERT INTO order_requests (order_id, type, reason, details) VALUES (?, ?, ?, ?)', [$o['id'], $type, $reason, $details]);
notify_mail(ucfirst($type) . " request for {$o['ref']}", "{$o['name']} ({$o['phone']}) asked to $type order {$o['ref']}.\n\nReason: $reason\n" . ($details ? "Details: $details\n" : '') .
    "\nHandle it: " . cfg('site_url') . "/admin/requests.php\n");
json_out(['order' => order_out(q1('SELECT * FROM orders WHERE id = ?', [$o['id']]))]);
