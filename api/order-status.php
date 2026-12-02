<?php
/* GET /api/order-status.php?ref=XO-...&phone=98...  — Track an order without
   signing in. The phone number has to match, so a guessed order number alone
   shows nothing. */
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/customer.php';

$ref = strtoupper(get('ref'));
$phone = preg_replace('/\D/', '', get('phone'));
if (current_country() === 'au' && strlen($phone) === 9 && $phone[0] === '4') $phone = '0' . $phone;
if (!preg_match('/^XO-\d{6}-[A-Z0-9]{4}$/', $ref) || !preg_match('/^\d{9,12}$/', $phone)) json_out(['error' => 'We could not find that order. Check the order number and mobile number.'], 404);
$o = q1('SELECT * FROM orders WHERE ref = ? AND phone = ?', [$ref, $phone]);
if (!$o) json_out(['error' => 'We could not find that order. Check the order number and mobile number.'], 404);
json_out(order_out($o));
