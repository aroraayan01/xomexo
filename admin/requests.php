<?php
/* Cancellation and return requests from customers. Approving a cancellation
   cancels the order (and puts confirmed stock back); approving a return is
   recorded on the order so the customer sees it. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$labels = ['open' => 'Open', 'approved' => 'Approved', 'declined' => 'Declined', 'done' => 'Completed'];

if (is_post()) {
    csrf_check();
    $r = q1('SELECT r.*, o.status order_status, o.ref, o.customer_id FROM order_requests r JOIN orders o ON o.id = r.order_id WHERE r.id = ?', [(int) post('id')]);
    $to = post('status');
    if ($r && array_key_exists($to, $labels)) {
        $note = mb_substr(post('note'), 0, 500);
        db()->beginTransaction();
        q("UPDATE order_requests SET status = ?, admin_note = ?, updated_at = datetime('now') WHERE id = ?", [$to, $note, $r['id']]);
        if ($r['type'] === 'cancel' && $to === 'approved' && $r['order_status'] !== 'cancelled') {
            if (in_array($r['order_status'], ['confirmed', 'shipped', 'delivered'], true)) {
                foreach (q('SELECT product_id, qty FROM order_items WHERE order_id = ? AND product_id IS NOT NULL', [$r['order_id']]) as $i) {
                    q('UPDATE products SET stock_qty = stock_qty + ? WHERE id = ? AND stock_qty IS NOT NULL', [(int) $i['qty'], $i['product_id']]);
                }
            }
            q("UPDATE orders SET status = 'cancelled', updated_at = datetime('now') WHERE id = ?", [$r['order_id']]);
            q("INSERT INTO order_events (order_id, status, note, user_id) VALUES (?, 'cancelled', ?, ?)", [$r['order_id'], $note ?: 'Cancelled at your request.', $u['id']]);
        } elseif ($to !== 'open') {
            $msg = ['approved' => 'Your return is approved. ', 'declined' => 'We could not accept this request. ', 'done' => 'Your request is complete. '][$to] ?? '';
            q('INSERT INTO order_events (order_id, status, note, user_id) VALUES (?, ?, ?, ?)', [$r['order_id'], $r['order_status'], trim(($r['type'] === 'return' ? $msg : '') . $note) ?: ucfirst($r['type']) . ' request: ' . strtolower($labels[$to]) . '.', $u['id']]);
        }
        db()->commit();
        if ($r['customer_id'] && ($c = q1('SELECT email, name, email_updates FROM customers WHERE id = ?', [$r['customer_id']])) && $c['email_updates'] && $to !== 'open') {
            notify_mail("Your {$r['type']} request for {$r['ref']}", 'Hello ' . ($c['name'] ?: '') . ",\n\nYour {$r['type']} request for order {$r['ref']} is " . strtolower($labels[$to]) . ".\n" . ($note ? "\n$note\n" : '') .
                "\nSee your order: " . cfg('site_url') . "/account.html#orders\n", $c['email']);
        }
        flash('Request updated.');
    }
    redirect('/admin/requests.php' . (get('s') ? '?s=' . urlencode(get('s')) : ''));
}

$s = array_key_exists(get('s'), $labels) ? get('s') : 'open';
$rows = q('SELECT r.*, o.ref, o.name, o.phone, o.status order_status, o.delivered_at FROM order_requests r JOIN orders o ON o.id = r.order_id WHERE r.status = ? ORDER BY r.id DESC LIMIT 300', [$s])->fetchAll();

portal_head('admin', 'Returns & cancellations', 'requests', $u);
?>
<h1>Returns &amp; cancellations</h1>
<div class="p-tabs"><?php foreach ($labels as $k => $v) echo '<a href="?s=' . $k . '"' . ($s === $k ? ' aria-current="page"' : '') . '>' . $v . ($k === 'open' ? ' (' . (int) qv("SELECT COUNT(*) FROM order_requests WHERE status = 'open'") . ')' : '') . '</a>'; ?></div>
<?php if (!$rows): ?><div class="p-empty"><p>Nothing here.</p></div><?php endif; ?>
<?php foreach ($rows as $r): ?>
  <div class="p-card">
    <div class="p-head"><h2><?= $r['type'] === 'cancel' ? 'Cancel' : 'Return' ?> &middot; <a class="p-link" href="/admin/order.php?ref=<?= h($r['ref']) ?>"><?= h($r['ref']) ?></a></h2><?= badge($r['order_status'], ORDER_STATUSES) ?></div>
    <p><b><?= h($r['reason']) ?></b><?= $r['details'] ? ' &middot; ' . h($r['details']) : '' ?></p>
    <p class="p-hint"><?= h($r['name']) ?>, <a class="p-link" href="https://wa.me/91<?= h($r['phone']) ?>" target="_blank" rel="noopener"><?= h($r['phone']) ?></a> &middot; asked <?= h(nice_date($r['created_at'])) ?><?= $r['delivered_at'] ? ' &middot; delivered ' . h(nice_date($r['delivered_at'])) : '' ?></p>
    <form method="post" class="p-form p-inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
      <label>Decision<select name="status"><?php foreach ($labels as $k => $v) echo '<option value="' . $k . '"' . ($k === $r['status'] ? ' selected' : '') . '>' . $v . '</option>'; ?></select></label>
      <label class="p-grow">Message to the customer<input name="note" value="<?= h($r['admin_note']) ?>" maxlength="500" placeholder="e.g. Pickup on Thursday. Refund within 7 working days of pickup."></label>
      <button class="p-btn" type="submit">Save</button>
    </form>
  </div>
<?php endforeach;
portal_foot($u);
