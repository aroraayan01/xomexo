<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$o = q1('SELECT * FROM orders WHERE ref = ?', [strtoupper(get('ref'))]);
if (!$o) { flash('Order not found.', 'err'); redirect('/admin/orders.php'); }
$cur = $o['currency'];
$oc = COUNTRIES[$o['country']] ?? COUNTRIES['in'];

// stock moves when an order is confirmed, and comes back if a confirmed order is cancelled
function move_stock(int $orderId, int $sign): void
{
    foreach (q('SELECT product_id, qty FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$orderId]) as $i) {
        q('UPDATE products SET stock_qty = MAX(0, stock_qty + ?) WHERE id = ? AND stock_qty IS NOT NULL', [$sign * (int) $i['qty'], $i['product_id']]);
    }
}

if (is_post()) {
    csrf_check();
    $old = $o['status'];
    $status = array_key_exists(post('status'), ORDER_STATUSES) ? post('status') : $old;
    $note = mb_substr(post('note'), 0, 500);
    $total = post('quote_total') === '' ? null : max(0, (int) round((float) str_replace(',', '', post('quote_total')) * 100));
    $url = post('tracking_url');
    if ($url !== '' && !preg_match('#^https?://#i', $url)) $url = '';
    db()->beginTransaction();
    q("UPDATE orders SET status = ?, quote_total = ?, admin_note = ?, courier = ?, awb = ?, tracking_url = ?, updated_at = datetime('now'),
         delivered_at = CASE WHEN ? = 'delivered' AND delivered_at IS NULL THEN datetime('now') ELSE delivered_at END WHERE id = ?",
      [$status, $total, mb_substr(post('admin_note'), 0, 2000), mb_substr(post('courier'), 0, 60), mb_substr(post('awb'), 0, 60), mb_substr($url, 0, 300), $status, $o['id']]);
    $wasCommitted = in_array($old, ['confirmed', 'shipped', 'delivered'], true);
    $isCommitted = in_array($status, ['confirmed', 'shipped', 'delivered'], true);
    if (!$wasCommitted && $isCommitted) move_stock((int) $o['id'], -1);
    if ($wasCommitted && $status === 'cancelled') move_stock((int) $o['id'], 1);
    if ($status !== $old || $note !== '') q('INSERT INTO order_events (order_id, status, note, user_id) VALUES (?, ?, ?, ?)', [$o['id'], $status, $note, $u['id']]);
    db()->commit();

    // tell the customer, if they have an account with email updates on
    if (($status !== $old || $note !== '') && $o['customer_id'] && post('email_customer') === '1') {
        $c = q1('SELECT email, name, email_updates FROM customers WHERE id = ?', [$o['customer_id']]);
        if ($c && $c['email_updates']) {
            $o2 = q1('SELECT * FROM orders WHERE id = ?', [$o['id']]);
            notify_mail("Your order {$o['ref']}: " . ORDER_STATUSES[$status],
                'Hello ' . ($c['name'] ?: '') . ",\n\nYour order {$o['ref']} is now: " . ORDER_STATUSES[$status] . ".\n" . ($note ? "\n$note\n" : '') .
                ($o2['awb'] !== '' && $status === 'shipped' ? "\nCourier: {$o2['courier']}\nTracking number: {$o2['awb']}\n" . ($o2['tracking_url'] ? "Track it: {$o2['tracking_url']}\n" : '') : '') .
                "\nSee your order: " . cfg('site_url') . "/account.html#orders\n\n" . setting('store_name') . "\n", $c['email']);
        }
    }
    flash('Order updated.');
    redirect('/admin/order.php?ref=' . urlencode($o['ref']));
}

$items = q('SELECT i.*, p.slug, p.img, p.img_pos, p.stock_qty, s.business_name FROM order_items i LEFT JOIN products p ON p.id = i.product_id LEFT JOIN sellers s ON s.user_id = i.seller_id WHERE i.order_id = ?', [$o['id']])->fetchAll();
$events = q('SELECT e.*, u.name who FROM order_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.order_id = ? ORDER BY e.id DESC', [$o['id']])->fetchAll();
$requests = q('SELECT * FROM order_requests WHERE order_id = ? ORDER BY id DESC', [$o['id']])->fetchAll();
$rewards = json_decode($o['rewards'], true) ?: [];
$past = (int) qv('SELECT COUNT(*) FROM orders WHERE phone = ? AND id <> ?', [$o['phone'], $o['id']]);
$cust = $o['customer_id'] ? q1('SELECT email, email_updates FROM customers WHERE id = ?', [$o['customer_id']]) : null;
$sellerTotal = 0;
foreach ($items as $i) $sellerTotal += (int) $i['seller_price'] * (int) $i['qty'];

portal_head('admin', 'Order ' . $o['ref'], 'orders', $u);
?>
<div class="p-head"><h1>Order <?= h($o['ref']) ?></h1><?= badge($o['status'], ORDER_STATUSES) ?></div>
<p class="p-hint"><b><?= h($oc['name']) ?> store</b> &middot; <?= $o['sale'] ? '<span class="badge badge--quoted">' . h($o['sale']) . '</span> ' : '' ?>Placed <?= h(nice_date($o['created_at'])) ?> &middot; <a class="p-link" href="/admin/orders.php">Back to orders</a></p>
<?php foreach ($requests as $r) if ($r['status'] === 'open') echo '<div class="flash flash--warn"><b>Customer asked to ' . h($r['type']) . ':</b> ' . h($r['reason']) . ($r['details'] ? ' &middot; ' . h($r['details']) : '') . ' &middot; <a class="p-link" href="/admin/requests.php">Handle it</a></div>'; ?>
<div class="p-cols">
  <div>
    <div class="p-card"><h2>Items</h2>
      <table class="p-table p-table--plain"><thead><tr><th></th><th>Product</th><th>Seller</th><th>Seller price</th><th>Qty</th><th>Price</th></tr></thead><tbody>
      <?php foreach ($items as $i): ?>
        <tr><td><?php if ($i['img']) echo '<img class="p-thumb" src="/' . h($i['img']) . '" alt="" style="object-position:' . h($i['img_pos']) . '">'; ?></td>
          <td><?= $i['slug'] ? '<a class="p-link" href="/product.html?id=' . h($i['slug']) . '" target="_blank" rel="noopener">' . h($i['name']) . '</a>' : h($i['name']) ?>
            <?= $i['option_text'] ? '<br><small>' . h($i['option_text']) . '</small>' : '' ?><?= $i['bulk'] ? ' <span class="badge badge--quoted">Bulk price</span>' : '' ?><?= $i['stock_qty'] !== null ? '<br><small>' . (int) $i['stock_qty'] . ' in stock</small>' : '' ?></td>
          <td><?= h($i['business_name'] ?? 'Xomexo') ?></td><td><?= rupees($i['seller_price'] === null ? null : (int) $i['seller_price']) ?></td><td><b><?= (int) $i['qty'] ?></b></td><td><?= $i['unit_price'] !== null ? h(money((int) $i['unit_price'] * (int) $i['qty'], $cur)) . ((int) $i['qty'] > 1 ? '<br><small>' . h(money((int) $i['unit_price'], $cur)) . ' each</small>' : '') : '' ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
      <?php if ($o['subtotal'] !== null): ?><p><b>Items: <?= h(money((int) $o['subtotal'], $cur)) ?></b> <small>at the prices shown when ordered (<?= h($oc['tax_note']) ?>), before delivery and any reward</small></p><?php endif; ?>
      <?php if ($sellerTotal): ?><p class="p-hint">Cost from sellers for this order: <?= rupees($sellerTotal) ?></p><?php endif; ?>
      <?php if ($rewards): ?><p><b>Reward on this order:</b> <?= h(implode(', ', array_map(fn($r) => $r['label'] . ' (' . $r['code'] . ')', $rewards))) ?></p><?php endif; ?>
    </div>
    <div class="p-card"><h2>Update</h2>
      <form method="post" class="p-form">
        <?= csrf_field() ?>
        <div class="p-grid">
          <label>Status<select name="status"><?php foreach (ORDER_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($k === $o['status'] ? ' selected' : '') . '>' . $v . '</option>'; ?></select><small>Confirming takes the units out of stock; cancelling a confirmed order puts them back.</small></label>
          <label>Total to pay (<?= h($cur) ?>)<input name="quote_total" inputmode="decimal" value="<?= $o['quote_total'] !== null ? h(number_format((int) $o['quote_total'] / 100, 2, '.', '')) : '' ?>" placeholder="<?= $o['subtotal'] !== null ? h(number_format((int) $o['subtotal'] / 100, 2, '.', '')) : '' ?>"><small>Items plus delivery, less any reward. The customer sees it in My Orders once the order is past Received.</small></label>
          <label>Courier<input name="courier" value="<?= h($o['courier']) ?>" placeholder="e.g. Delhivery" maxlength="60"></label>
          <label>Tracking number<input name="awb" value="<?= h($o['awb']) ?>" maxlength="60"></label>
          <label class="full">Tracking link<input name="tracking_url" type="url" value="<?= h($o['tracking_url']) ?>" placeholder="https://..."></label>
          <label class="full">Message for the customer<textarea name="note" rows="2" maxlength="500" placeholder="<?= $o['country'] === 'in' ? 'e.g. Price sent on WhatsApp. Reply YES to confirm.' : 'e.g. Payment link sent to your email.' ?>"></textarea><small>Shown in the customer's order history with the new status.</small></label>
          <label class="p-check full"><input type="checkbox" name="email_customer" value="1"<?= $cust && $cust['email_updates'] ? ' checked' : ' disabled' ?>> Email the customer about this update<?= $cust ? '' : ' (guest order: no email on file)' ?></label>
          <label class="full">Private notes<textarea name="admin_note" rows="3"><?= h($o['admin_note']) ?></textarea></label>
        </div>
        <button class="p-btn" type="submit">Save</button>
      </form>
    </div>
  </div>
  <div>
    <div class="p-card"><h2>Customer</h2>
      <p><b><?= h($o['name']) ?></b><br><?= h($o['line']) ?><?= $o['landmark'] ? ', near ' . h($o['landmark']) : '' ?><br><?= h($o['city'] . ', ' . $o['state'] . ' ' . $o['pincode']) ?><br><?= h($oc['name']) ?></p>
      <?php $intl = ltrim($oc['phone']['dial'], '+') . ltrim($o['phone'], '0'); ?>
      <p>Phone: <a class="p-link" href="tel:+<?= h($intl) ?>"><?= h(phone_display($o['phone'], $o['country'])) ?></a> &middot; <a class="p-link" href="https://wa.me/<?= h($intl) ?>" target="_blank" rel="noopener">WhatsApp</a></p>
      <?php if ($cust): ?><p>Account: <a class="p-link" href="mailto:<?= h($cust['email']) ?>"><?= h($cust['email']) ?></a></p><?php else: ?><p class="p-hint">Guest order</p><?php endif; ?>
      <p>Payment: <b><?= h(PAYMENTS[$o['payment']] ?? $o['payment']) ?></b></p>
      <p class="p-hint"><?= $past ? $past . ' earlier order' . ($past === 1 ? '' : 's') . ' from this number. <a class="p-link" href="/admin/orders.php?q=' . h($o['phone']) . '">See them</a>' : 'First order from this number.' ?></p>
      <p><a class="p-link" href="/admin/invoice.php?ref=<?= h($o['ref']) ?>" target="_blank" rel="noopener">Print packing slip</a></p>
    </div>
    <div class="p-card"><h2>History</h2>
      <ul class="p-timeline"><?php foreach ($events as $e) echo '<li><b>' . h(ORDER_STATUSES[$e['status']] ?? $e['status']) . '</b> <span>' . h(nice_date($e['created_at'])) . ($e['who'] ? ' &middot; ' . h($e['who']) : '') . '</span>' . ($e['note'] ? '<p>' . h($e['note']) . '</p>' : '') . '</li>'; ?></ul>
    </div>
  </div>
</div>
<?php portal_foot($u);
