<?php
/* GET /api/order-status.php?ref=XO-...&phone=98...  — My Orders asks this for
   each order it remembers. The phone number has to match, so a guessed order
   number alone shows nothing. Returns status and the customer-facing notes. */
require __DIR__ . '/../app/bootstrap.php';

$ref = strtoupper(get('ref'));
$phone = get('phone');
if (!preg_match('/^XO-\d{6}-[A-Z0-9]{4}$/', $ref) || !preg_match('/^[6-9]\d{9}$/', $phone)) json_out(['error' => 'Not found'], 404);

$o = q1('SELECT id, status, created_at FROM orders WHERE ref = ? AND phone = ?', [$ref, $phone]);
if (!$o) json_out(['error' => 'Not found'], 404);

$events = q('SELECT status, note, created_at FROM order_events WHERE order_id = ? ORDER BY id', [$o['id']])->fetchAll();
json_out([
    'ref' => $ref,
    'status' => $o['status'],
    'label' => ORDER_STATUSES[$o['status']],
    'events' => array_map(fn($e) => ['label' => ORDER_STATUSES[$e['status']] ?? $e['status'], 'note' => $e['note'], 'at' => nice_date($e['created_at'])], $events),
]);
