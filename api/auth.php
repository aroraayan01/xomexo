<?php
/* Customer sign in by email code.
   GET                         -> { customer|null }
   POST {action:'request', email}
   POST {action:'verify', email, code, device}  -> signs in
   POST {action:'logout'}                                                    */
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/customer.php';

if (!is_post()) {
    $c = current_customer();
    json_out(['customer' => $c ? customer_out($c) : null]);
}
$in = api_in();
$action = (string) ($in['action'] ?? '');
$email = strtolower(trim((string) ($in['email'] ?? '')));

if ($action === 'logout') {
    session_start_safe();
    unset($_SESSION['cid']);
    session_regenerate_id(true);
    json_out(['ok' => true]);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) json_out(['error' => 'Please enter a valid email address.'], 422);

if ($action === 'request') {
    q("DELETE FROM customer_codes WHERE expires_at < datetime('now', '-1 day')");
    $perEmail = (int) qv("SELECT COUNT(*) FROM customer_codes WHERE email = ? AND created_at > datetime('now', '-15 minutes')", [$email]);
    $perIp = (int) qv("SELECT COUNT(*) FROM customer_codes WHERE ip = ? AND created_at > datetime('now', '-1 hour')", [client_ip()]);
    if ($perEmail >= 3 || $perIp >= 10) json_out(['error' => 'Too many codes requested. Please wait a few minutes and try again.'], 429);
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    q("INSERT INTO customer_codes (email, code_hash, ip, expires_at) VALUES (?, ?, ?, datetime('now', '+10 minutes'))", [$email, hash('sha256', $email . '|' . $code), client_ip()]);
    notify_mail("$code is your Xomexo sign-in code",
        "Your Xomexo sign-in code is: $code\n\nIt works for 10 minutes. If you did not ask for it, you can ignore this email.\n\n" . cfg('site_url') . "\n", $email);
    // a dev machine cannot send mail; never on a production config
    json_out(cfg('production') ? ['ok' => true] : ['ok' => true, 'devCode' => $code]);
}

if ($action === 'verify') {
    $code = preg_replace('/\D/', '', (string) ($in['code'] ?? ''));
    $row = q1("SELECT rowid, * FROM customer_codes WHERE email = ? AND expires_at > datetime('now') ORDER BY rowid DESC LIMIT 1", [$email]);
    if (!$row || $row['attempts'] >= 5) json_out(['error' => 'That code has expired. Ask for a new one.'], 422);
    if (!hash_equals($row['code_hash'], hash('sha256', $email . '|' . $code))) {
        q('UPDATE customer_codes SET attempts = attempts + 1 WHERE rowid = ?', [$row['rowid']]);
        json_out(['error' => 'That code is not right. Check the email and try again.'], 422);
    }
    q('DELETE FROM customer_codes WHERE email = ?', [$email]);
    $c = q1('SELECT * FROM customers WHERE email = ?', [$email]);
    if (!$c) {
        q('INSERT INTO customers (email) VALUES (?)', [$email]);
        $c = q1('SELECT * FROM customers WHERE email = ?', [$email]);
    }
    q("UPDATE customers SET last_login = datetime('now') WHERE id = ?", [$c['id']]);
    // rewards won on this browser before signing in now belong to the account too
    if ($device = device_id($in['device'] ?? '')) q('UPDATE rewards SET customer_id = ? WHERE device = ? AND customer_id IS NULL', [$c['id'], $device]);
    session_start_safe();
    session_regenerate_id(true);
    $_SESSION['cid'] = (int) $c['id'];
    json_out(['customer' => customer_out($c), 'isNew' => $c['name'] === '']);
}

json_out(['error' => 'Unknown action'], 400);
