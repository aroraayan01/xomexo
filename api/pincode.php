<?php
/* GET ?pin=2000 -> { ok: bool, message }: can we deliver to this postcode (pincode, ZIP) in this country? */
require __DIR__ . '/../app/bootstrap.php';
$C = country();
$pin = get('pin');
if (!preg_match('/^' . $C['postal']['pattern'] . '$/', $pin)) json_out(['ok' => false, 'message' => 'Enter ' . lcfirst($C['postal']['hint']) . '.']);
if (pincode_blocked($pin)) json_out(['ok' => false, 'message' => 'Sorry, we do not deliver to ' . $pin . ' yet.']);
json_out(['ok' => true, 'message' => 'Delivers to ' . $pin . ' in ' . csetting('delivery_days') . '.' . (isset($C['payments']['cod']) ? ' Cash on delivery available.' : '')]);
