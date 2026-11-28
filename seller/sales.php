<?php
/* What the seller has sold, earned (their price x units on delivered orders),
   been paid, and is owed. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('seller');
$sid = (int) $u['id'];
$earned = (int) qv("SELECT COALESCE(SUM(i.qty * COALESCE(i.seller_price, 0)), 0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.seller_id = ? AND o.status = 'delivered'", [$sid]);
$pipeline = (int) qv("SELECT COALESCE(SUM(i.qty * COALESCE(i.seller_price, 0)), 0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.seller_id = ? AND o.status IN ('confirmed', 'shipped')", [$sid]);
$paid = (int) qv('SELECT COALESCE(SUM(amount), 0) FROM seller_payouts WHERE seller_id = ?', [$sid]);
$byProduct = q("SELECT i.name, SUM(CASE WHEN o.status = 'delivered' THEN i.qty ELSE 0 END) delivered, SUM(CASE WHEN o.status IN ('confirmed', 'shipped') THEN i.qty ELSE 0 END) open_units,
                  SUM(CASE WHEN o.status = 'delivered' THEN i.qty * COALESCE(i.seller_price, 0) ELSE 0 END) earned
                FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.seller_id = ? AND o.status IN ('confirmed', 'shipped', 'delivered')
                GROUP BY i.product_id, i.name ORDER BY delivered DESC, open_units DESC", [$sid])->fetchAll();
$payouts = q('SELECT * FROM seller_payouts WHERE seller_id = ? ORDER BY paid_on DESC, id DESC', [$sid])->fetchAll();

portal_head('seller', 'Sales & payouts', 'sales', $u);
?>
<h1>Sales &amp; payouts</h1>
<div class="p-stats">
  <div class="p-stat"><b><?= rupees($earned) ?: '&#8377;0' ?></b><span>Earned (delivered orders)</span></div>
  <div class="p-stat"><b><?= rupees($paid) ?: '&#8377;0' ?></b><span>Paid to you</span></div>
  <div class="p-stat p-stat--hot"><b><?= rupees($earned - $paid) ?: '&#8377;0' ?></b><span>Due to you</span></div>
  <div class="p-stat"><b><?= rupees($pipeline) ?: '&#8377;0' ?></b><span>On orders not yet delivered</span></div>
</div>
<p class="p-hint">You earn your price for each unit once the customer has received it. We pay by bank transfer or UPI; write to <?= h(setting('support_email')) ?> to set up or change your payout account.</p>
<div class="p-card"><h2>By product</h2>
  <?php if (!$byProduct): ?><p class="p-hint">No confirmed orders yet.</p><?php else: ?>
  <table class="p-table p-table--plain"><thead><tr><th>Product</th><th>Delivered</th><th>On the way</th><th>Earned</th></tr></thead><tbody>
  <?php foreach ($byProduct as $r) echo '<tr><td>' . h($r['name']) . '</td><td>' . (int) $r['delivered'] . '</td><td>' . (int) $r['open_units'] . '</td><td>' . rupees((int) $r['earned']) . '</td></tr>'; ?>
  </tbody></table><?php endif; ?>
</div>
<div class="p-card"><h2>Payouts</h2>
  <?php if (!$payouts): ?><p class="p-hint">No payouts yet.</p><?php else: ?>
  <table class="p-table p-table--plain"><thead><tr><th>Paid on</th><th>Amount</th><th>Reference</th><th>Note</th></tr></thead><tbody>
  <?php foreach ($payouts as $p) echo '<tr><td>' . h(date('j M Y', strtotime($p['paid_on']))) . '</td><td>' . rupees((int) $p['amount']) . '</td><td>' . h($p['reference']) . '</td><td>' . h($p['note']) . '</td></tr>'; ?>
  </tbody></table><?php endif; ?>
</div>
<?php portal_foot($u);
