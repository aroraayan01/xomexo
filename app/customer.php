<?php
/* Helpers shared by the customer-facing API endpoints. */

function clean_address(array $a): array
{
    $s = fn($k, $max) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
    $addr = ['name' => $s('name', 80), 'phone' => $s('phone', 10), 'line' => $s('line', 200), 'landmark' => $s('landmark', 120),
             'city' => $s('city', 80), 'state' => $s('state', 60), 'pincode' => $s('pincode', 6), 'kind' => $s('kind', 10) === 'Work' ? 'Work' : 'Home'];
    $bad = [];
    if ($addr['name'] === '') $bad[] = 'name';
    if (!preg_match('/^[6-9]\d{9}$/', $addr['phone'])) $bad[] = 'mobile number';
    if ($addr['line'] === '') $bad[] = 'address';
    if ($addr['city'] === '') $bad[] = 'city';
    if (!in_array($addr['state'], STATES, true)) $bad[] = 'state';
    if (!preg_match('/^[1-9]\d{5}$/', $addr['pincode'])) $bad[] = 'pincode';
    return [$addr, $bad ? 'Please check the ' . implode(', ', $bad) . '.' : null];
}

function customer_out(array $c): array
{
    return ['name' => $c['name'], 'email' => $c['email'], 'phone' => $c['phone'], 'payment' => $c['payment'], 'emailUpdates' => (bool) $c['email_updates']];
}

function customer_addresses(int $cid): array
{
    return q('SELECT id, name, phone, line, landmark, city, state, pincode, kind, is_default FROM addresses WHERE customer_id = ? ORDER BY is_default DESC, id', [$cid])->fetchAll();
}

// Everything My Orders shows for one order.
function order_out(array $o, bool $full = true): array
{
    $items = q('SELECT i.name, i.qty, i.option_text, i.product_id, p.slug, p.img, p.img_pos FROM order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.order_id = ?', [$o['id']])->fetchAll();
    $events = q('SELECT status, note, created_at FROM order_events WHERE order_id = ? ORDER BY id', [$o['id']])->fetchAll();
    $req = q1('SELECT type, status, admin_note FROM order_requests WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o['id']]);
    $returnDays = (int) setting('return_days');
    $canReturn = $o['status'] === 'delivered' && $o['delivered_at'] && strtotime($o['delivered_at'] . ' UTC') > time() - $returnDays * 86400;
    $out = [
        'ref' => $o['ref'], 'status' => $o['status'], 'label' => ORDER_STATUSES[$o['status']], 'placed' => nice_date($o['created_at']),
        'payment' => PAYMENTS[$o['payment']] ?? $o['payment'], 'sale' => $o['sale'] ?? '',
        'events' => array_map(fn($e) => ['label' => ORDER_STATUSES[$e['status']] ?? $e['status'], 'note' => $e['note'], 'at' => nice_date($e['created_at'])], $events),
        'tracking' => $o['awb'] !== '' ? ['courier' => $o['courier'], 'awb' => $o['awb'], 'url' => $o['tracking_url']] : null,
        'request' => $req ? ['type' => $req['type'], 'status' => $req['status'], 'note' => $req['admin_note']] : null,
        'canCancel' => in_array($o['status'], ['new', 'quoted', 'confirmed'], true) && (!$req || $req['status'] === 'declined'),
        'canReturn' => $canReturn && (!$req || $req['status'] === 'declined'),
    ];
    if ($full) {
        $out['address'] = ['name' => $o['name'], 'line' => $o['line'], 'landmark' => $o['landmark'], 'city' => $o['city'], 'state' => $o['state'], 'pincode' => $o['pincode'], 'phone' => $o['phone']];
        $out['items'] = array_map(fn($i) => ['name' => $i['name'], 'qty' => (int) $i['qty'], 'option' => $i['option_text'], 'id' => $i['slug'], 'img' => $i['img'], 'imgPos' => $i['img_pos'],
            'reviewable' => $o['status'] === 'delivered' && $i['product_id'] && !empty($o['customer_id']) &&
                !qv('SELECT 1 FROM reviews WHERE product_id = ? AND customer_id = ?', [$i['product_id'], $o['customer_id']])], $items);
    }
    return $out;
}
