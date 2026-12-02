<?php
/* Helpers shared by the customer-facing API endpoints. */

// Checks an address against the rules of the country it is for (phone and
// postcode formats, states). Returns [address, error or null].
function clean_address(array $a, ?string $cc = null): array
{
    $cc = $cc ?? current_country();
    $C = COUNTRIES[$cc];
    $s = fn($k, $max) => mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
    $phone = preg_replace('/\D/', '', (string) ($a['phone'] ?? ''));
    $dial = ltrim($C['phone']['dial'], '+');
    if (strlen($phone) > 10 && str_starts_with($phone, $dial)) $phone = substr($phone, strlen($dial));   // +61 412..., +91 98...
    if ($cc === 'au' && strlen($phone) === 9 && $phone[0] === '4') $phone = '0' . $phone;               // 412 345 678
    $addr = ['name' => $s('name', 80), 'phone' => substr($phone, 0, 12), 'line' => $s('line', 200), 'landmark' => $s('landmark', 120),
             'city' => $s('city', 80), 'state' => $s('state', 60), 'pincode' => strtoupper($s('pincode', 10)), 'kind' => $s('kind', 10) === 'Work' ? 'Work' : 'Home',
             'country' => $cc];
    $bad = [];
    if ($addr['name'] === '') $bad[] = 'name';
    if (!preg_match('/^' . $C['phone']['pattern'] . '$/', $addr['phone'])) $bad[] = strtolower($C['phone']['label']);
    if ($addr['line'] === '') $bad[] = 'address';
    if ($addr['city'] === '') $bad[] = strtolower($C['city_label']);
    if (!in_array($addr['state'], $C['states'], true)) $bad[] = strtolower($C['state_label']);
    if (!preg_match('/^' . $C['postal']['pattern'] . '$/', $addr['pincode'])) $bad[] = strtolower($C['postal']['label']);
    return [$addr, $bad ? 'Please check the ' . implode(', ', $bad) . '.' : null];
}

function customer_out(array $c): array
{
    return ['name' => $c['name'], 'email' => $c['email'], 'phone' => $c['phone'], 'payment' => $c['payment'], 'emailUpdates' => (bool) $c['email_updates']];
}

// Saved addresses in this country's store (an Indian address is no use in the Australian store)
function customer_addresses(int $cid, ?string $cc = null): array
{
    return q('SELECT id, name, phone, line, landmark, city, state, pincode, kind, is_default FROM addresses WHERE customer_id = ? AND country = ? ORDER BY is_default DESC, id',
             [$cid, $cc ?? current_country()])->fetchAll();
}

// Everything My Orders shows for one order.
function order_out(array $o, bool $full = true): array
{
    $items = q('SELECT i.name, i.qty, i.option_text, i.unit_price, i.bulk, i.product_id, p.slug, p.img, p.img_pos FROM order_items i LEFT JOIN products p ON p.id = i.product_id WHERE i.order_id = ?', [$o['id']])->fetchAll();
    $events = q('SELECT status, note, created_at FROM order_events WHERE order_id = ? ORDER BY id', [$o['id']])->fetchAll();
    $req = q1('SELECT type, status, admin_note FROM order_requests WHERE order_id = ? ORDER BY id DESC LIMIT 1', [$o['id']]);
    $cc = $o['country'] ?? 'in';
    $returnDays = (int) csetting('return_days', $cc);
    $canReturn = $o['status'] === 'delivered' && $o['delivered_at'] && strtotime($o['delivered_at'] . ' UTC') > time() - $returnDays * 86400;
    $cur = $o['currency'] ?? 'INR';
    // the total we confirmed (with delivery) once the order is past "received"; until then the item total
    $total = $o['quote_total'] !== null && $o['status'] !== 'new' ? (int) $o['quote_total'] : null;
    $out = [
        'ref' => $o['ref'], 'status' => $o['status'], 'label' => ORDER_STATUSES[$o['status']], 'placed' => nice_date($o['created_at']),
        'payment' => PAYMENTS[$o['payment']] ?? $o['payment'], 'sale' => $o['sale'] ?? '', 'currency' => $cur,
        'subtotal' => $o['subtotal'] !== null ? (int) $o['subtotal'] : null, 'total' => $total,
        'events' => array_map(fn($e) => ['label' => ORDER_STATUSES[$e['status']] ?? $e['status'], 'note' => $e['note'], 'at' => nice_date($e['created_at'])], $events),
        'tracking' => $o['awb'] !== '' ? ['courier' => $o['courier'], 'awb' => $o['awb'], 'url' => $o['tracking_url']] : null,
        'request' => $req ? ['type' => $req['type'], 'status' => $req['status'], 'note' => $req['admin_note']] : null,
        'canCancel' => in_array($o['status'], ['new', 'quoted', 'confirmed'], true) && (!$req || $req['status'] === 'declined'),
        'canReturn' => $canReturn && (!$req || $req['status'] === 'declined'),
    ];
    if ($full) {
        $out['address'] = ['name' => $o['name'], 'line' => $o['line'], 'landmark' => $o['landmark'], 'city' => $o['city'], 'state' => $o['state'], 'pincode' => $o['pincode'], 'phone' => $o['phone']];
        $out['items'] = array_map(fn($i) => ['name' => $i['name'], 'qty' => (int) $i['qty'], 'option' => $i['option_text'], 'price' => $i['unit_price'] !== null ? (int) $i['unit_price'] : null, 'bulk' => (bool) $i['bulk'],
            'id' => $i['slug'], 'img' => $i['img'], 'imgPos' => $i['img_pos'],
            'reviewable' => $o['status'] === 'delivered' && $i['product_id'] && !empty($o['customer_id']) &&
                !qv('SELECT 1 FROM reviews WHERE product_id = ? AND customer_id = ?', [$i['product_id'], $o['customer_id']])], $items);
    }
    return $out;
}

// A product's prices in one currency: ['' => [price, compare]] or ['Queen' => [...], 'King' => [...]].
function product_prices(int $productId, string $currency): array
{
    $out = [];
    foreach (q('SELECT variant, price, compare_at FROM product_prices WHERE product_id = ? AND currency = ?', [$productId, $currency]) as $r) {
        $out[$r['variant']] = [(int) $r['price'], $r['compare_at'] !== null ? (int) $r['compare_at'] : null];
    }
    return $out;
}
// The price of one line: the chosen size's price if sizes are priced, else the one price.
function line_price(array $prices, array $chosen): ?array
{
    foreach ($chosen as $name => $value) if (isset($prices[(string) $value])) return $prices[(string) $value];
    return $prices[''] ?? null;
}
