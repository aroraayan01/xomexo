<?php
/* GET ?pin=110017 -> { ok: bool, message } */
require __DIR__ . '/../app/bootstrap.php';
$pin = get('pin');
if (!preg_match('/^[1-9]\d{5}$/', $pin)) json_out(['ok' => false, 'message' => 'Enter a 6-digit pincode.']);
if (pincode_blocked($pin)) json_out(['ok' => false, 'message' => 'Sorry, we do not deliver to ' . $pin . ' yet.']);
json_out(['ok' => true, 'message' => 'Delivers to ' . $pin . ' in ' . setting('delivery_days') . '. Cash on delivery available.']);
