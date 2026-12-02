<?php
/* The signed-in customer's account.
   GET -> { customer, addresses, wishlist: [slug] }
   POST {action: 'profile' | 'address-save' | 'address-delete' | 'address-default' | 'delete-account', ...} */
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/customer.php';

$c = api_customer();
$cid = (int) $c['id'];
function account_state(int $cid): array
{
    $c = q1('SELECT * FROM customers WHERE id = ?', [$cid]);
    return ['customer' => customer_out($c), 'addresses' => customer_addresses($cid),
            'wishlist' => q('SELECT p.slug FROM wishlist w JOIN products p ON p.id = w.product_id WHERE w.customer_id = ? ORDER BY w.created_at DESC', [$cid])->fetchAll(PDO::FETCH_COLUMN)];
}
if (!is_post()) json_out(account_state($cid));

$in = api_in();
switch ((string) ($in['action'] ?? '')) {
    case 'profile':
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 80);
        $phone = trim((string) ($in['phone'] ?? ''));
        if ($name === '') json_out(['error' => 'Please add your name.'], 422);
        $P = country()['phone'];
        if ($phone !== '' && !preg_match('/^' . $P['pattern'] . '$/', preg_replace('/\D/', '', $phone))) json_out(['error' => 'Please enter ' . lcfirst($P['hint']) . '.'], 422);
        $payment = array_key_exists((string) ($in['payment'] ?? ''), country()['payments']) ? $in['payment'] : $c['payment'];
        $updates = array_key_exists('emailUpdates', $in) ? (int) (bool) $in['emailUpdates'] : (int) $c['email_updates'];
        q('UPDATE customers SET name = ?, phone = ?, payment = ?, email_updates = ? WHERE id = ?', [$name, $phone, $payment, $updates, $cid]);
        break;

    case 'payment':
        if (!array_key_exists((string) ($in['payment'] ?? ''), country()['payments'])) json_out(['error' => 'Choose a payment method.'], 422);
        q('UPDATE customers SET payment = ? WHERE id = ?', [$in['payment'], $cid]);
        break;

    case 'address-save':
        [$addr, $err] = clean_address(is_array($in['address'] ?? null) ? $in['address'] : []);
        if ($err) json_out(['error' => $err], 422);
        $id = (int) ($in['address']['id'] ?? 0);
        $count = (int) qv('SELECT COUNT(*) FROM addresses WHERE customer_id = ? AND country = ?', [$cid, current_country()]);
        if ($id && qv('SELECT 1 FROM addresses WHERE id = ? AND customer_id = ?', [$id, $cid])) {
            q('UPDATE addresses SET name=?, phone=?, line=?, landmark=?, city=?, state=?, pincode=?, kind=?, country=? WHERE id = ?', array_merge(array_values($addr), [$id]));
        } else {
            if ($count >= 20) json_out(['error' => 'You can save up to 20 addresses.'], 422);
            q('INSERT INTO addresses (name, phone, line, landmark, city, state, pincode, kind, country, customer_id) VALUES (?,?,?,?,?,?,?,?,?,?)', array_merge(array_values($addr), [$cid]));
            $id = (int) db()->lastInsertId();
        }
        if (!empty($in['makeDefault']) || $count === 0) {
            q('UPDATE addresses SET is_default = (id = ?) WHERE customer_id = ? AND country = ?', [$id, $cid, current_country()]);
        }
        if ($c['name'] === '') q('UPDATE customers SET name = ? WHERE id = ?', [$addr['name'], $cid]);
        if ($c['phone'] === '') q('UPDATE customers SET phone = ? WHERE id = ?', [$addr['phone'], $cid]);
        json_out(account_state($cid) + ['savedId' => $id]);

    case 'address-delete':
        $id = (int) ($in['id'] ?? 0);
        $wasDefault = (int) qv('SELECT is_default FROM addresses WHERE id = ? AND customer_id = ?', [$id, $cid]);
        q('DELETE FROM addresses WHERE id = ? AND customer_id = ?', [$id, $cid]);
        if ($wasDefault) q('UPDATE addresses SET is_default = 1 WHERE id = (SELECT id FROM addresses WHERE customer_id = ? AND country = ? ORDER BY id LIMIT 1)', [$cid, current_country()]);
        break;

    case 'address-default':
        $id = (int) ($in['id'] ?? 0);
        if (qv('SELECT 1 FROM addresses WHERE id = ? AND customer_id = ?', [$id, $cid])) q('UPDATE addresses SET is_default = (id = ?) WHERE customer_id = ? AND country = ?', [$id, $cid, current_country()]);
        break;

    case 'delete-account':
        // orders stay (the business needs them) but lose the link to the account
        db()->beginTransaction();
        q('UPDATE orders SET customer_id = NULL WHERE customer_id = ?', [$cid]);
        q('DELETE FROM customers WHERE id = ?', [$cid]);
        db()->commit();
        session_start_safe(); unset($_SESSION['cid']); session_regenerate_id(true);
        json_out(['deleted' => true]);

    default:
        json_out(['error' => 'Unknown action'], 400);
}
json_out(account_state($cid));
