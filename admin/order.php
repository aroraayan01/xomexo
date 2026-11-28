<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$o = q1('SELECT * FROM orders WHERE ref = ?', [strtoupper(get('ref'))]);
if (!$o) { flash('Order not found.', 'err'); redirect('/admin/orders.php'); }

if (is_post()) {
    csrf_check();
    $status = array_key_exists(post('status'), ORDER_STATUSES) ? post('status') : $o['status'];
    $note = mb_substr(post('note'), 0, 500);
    $total = post('quote_total') === '' ? null : max(0, (int) post('quote_total'));
    q("UPDATE orders SET status = ?, quote_total = ?, admin_note = ?, updated_at = datetime('now') WHERE id = ?", [$status, $total, mb_substr(post('admin_note'), 0, 2000), $o['id']]);
    if ($status !== $o['status'] || $note !== '') q('INSERT INTO order_events (order_id, status, note, user_id) VALUES (?, ?, ?, ?)', [$o['id'], $status, $note, $u['id']]);
    flash('Order updated.');
    redirect('/admin/order.php?ref=' . urlencode($o['ref']));
}

$items = q('SELECT i.*, p.slug, p.img, p.img_pos, s.business_name FROM order_items i LEFT JOIN products p ON p.id = i.product_id LEFT JOIN sellers s ON s.user_id = i.seller_id WHERE i.order_id = ?', [$o['id']])->fetchAll();
$events = q('SELECT e.*, u.name who FROM order_events e LEFT JOIN users u ON u.id = e.user_id WHERE e.order_id = ? ORDER BY e.id DESC', [$o['id']])->fetchAll();
$rewards = json_decode($o['rewards'], true) ?: [];
$past = (int) qv('SELECT COUNT(*) FROM orders WHERE phone = ? AND id <> ?', [$o['phone'], $o['id']]);
$wa = 'https://wa.me/91' . $o['phone'];

portal_head('admin', 'Order ' . $o['ref'], 'orders', $u);
?>
<div class="p-head"><h1>Order <?= h($o['ref']) ?></h1><?= badge($o['status'], ORDER_STATUSES) ?></div>
<p class="p-hint">Placed <?= h(nice_date($o['created_at'])) ?> &middot; <a class="p-link" href="/admin/orders.php">Back to orders</a></p>
<div class="p-cols">
  <div>
    <div class="p-card"><h2>Items</h2>
      <table class="p-table p-table--plain"><thead><tr><th></th><th>Product</th><th>Seller</th><th>Qty</th></tr></thead><tbody>
      <?php foreach ($items as $i): ?>
        <tr><td><?php if ($i['img']) echo '<img class="p-thumb" src="/' . h($i['img']) . '" alt="" style="object-position:' . h($i['img_pos']) . '">'; ?></td>
          <td><?= $i['slug'] ? '<a class="p-link" href="/product.html?id=' . h($i['slug']) . '" target="_blank" rel="noopener">' . h($i['name']) . '</a>' : h($i['name']) ?></td>
          <td><?= h($i['business_name'] ?? 'Xomexo') ?></td><td><b><?= (int) $i['qty'] ?></b></td></tr>
      <?php endforeach; ?>
      </tbody></table>
      <?php if ($rewards): ?><p><b>Rewards to apply (one per order):</b> <?= h(implode(', ', array_map(fn($r) => $r['label'] . ' (' . $r['code'] . ')', $rewards))) ?></p><?php endif; ?>
    </div>
    <div class="p-card"><h2>Update</h2>
      <form method="post" class="p-form">
        <?= csrf_field() ?>
        <div class="p-grid">
          <label>Status<select name="status"><?php foreach (ORDER_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($k === $o['status'] ? ' selected' : '') . '>' . $v . '</option>'; ?></select></label>
          <label>Quoted total (&#8377;)<input name="quote_total" type="number" min="0" value="<?= h($o['quote_total']) ?>"><small>For your records. Tell the customer the quote yourself, by phone or WhatsApp.</small></label>
          <label class="full">Message for the customer<textarea name="note" rows="2" maxlength="500" placeholder="e.g. Quote sent on WhatsApp. Reply YES to confirm."></textarea><small>Shown in the customer's My Orders with the new status.</small></label>
          <label class="full">Private notes<textarea name="admin_note" rows="3"><?= h($o['admin_note']) ?></textarea></label>
        </div>
        <button class="p-btn" type="submit">Save</button>
      </form>
    </div>
  </div>
  <div>
    <div class="p-card"><h2>Customer</h2>
      <p><b><?= h($o['name']) ?></b><br><?= h($o['line']) ?><?= $o['landmark'] ? ', near ' . h($o['landmark']) : '' ?><br><?= h($o['city'] . ', ' . $o['state'] . ' - ' . $o['pincode']) ?></p>
      <p>Mobile: <a class="p-link" href="tel:+91<?= h($o['phone']) ?>"><?= h($o['phone']) ?></a> &middot; <a class="p-link" href="<?= h($wa) ?>" target="_blank" rel="noopener">WhatsApp</a></p>
      <p>Payment: <b><?= h(PAYMENTS[$o['payment']] ?? $o['payment']) ?></b></p>
      <p class="p-hint"><?= $past ? $past . ' earlier order' . ($past === 1 ? '' : 's') . ' from this number. <a class="p-link" href="/admin/orders.php?q=' . h($o['phone']) . '">See them</a>' : 'First order from this number.' ?></p>
    </div>
    <div class="p-card"><h2>History</h2>
      <ul class="p-timeline"><?php foreach ($events as $e) echo '<li><b>' . h(ORDER_STATUSES[$e['status']] ?? $e['status']) . '</b> <span>' . h(nice_date($e['created_at'])) . ($e['who'] ? ' &middot; ' . h($e['who']) : '') . '</span>' . ($e['note'] ? '<p>' . h($e['note']) . '</p>' : '') . '</li>'; ?></ul>
    </div>
  </div>
</div>
<?php portal_foot($u);
