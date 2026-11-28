<?php
/* Orders that include this seller's products. Sellers send stock to the
   Xomexo warehouse for checking, so they never see customer details. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('seller');
$rows = q("SELECT o.ref, o.status, o.created_at, i.name, i.option_text, i.qty
           FROM order_items i JOIN orders o ON o.id = i.order_id
           WHERE i.seller_id = ? AND o.status <> 'new'
           ORDER BY CASE o.status WHEN 'confirmed' THEN 0 WHEN 'quoted' THEN 1 ELSE 2 END, o.id DESC LIMIT 300", [$u['id']])->fetchAll();

portal_head('seller', 'Orders', 'orders', $u);
?>
<h1>Orders</h1>
<div class="p-card">
  <p><b>Confirmed</b> orders need stock from you. Pack each order with its order number written on the parcel and send it to:</p>
  <address class="p-address"><?= nl2br(h((string) setting('warehouse_address') ?: 'Address to be confirmed: write to ' . setting('support_email'))) ?></address>
  <p class="p-hint">We check every item, then pack and deliver it to the customer. "Quote sent" orders are not confirmed yet; no need to send those.</p>
</div>
<?php if (!$rows): ?>
  <div class="p-empty"><p>No orders for your products yet.</p></div>
<?php else: ?>
<table class="p-table">
  <thead><tr><th>Order no.</th><th>Product</th><th>Qty</th><th>Status</th><th>Placed</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr<?= $r['status'] === 'confirmed' ? ' class="p-row-hot"' : '' ?>>
      <td><b><?= h($r['ref']) ?></b></td><td><?= h($r['name']) ?><?= $r['option_text'] ? '<br><small>' . h($r['option_text']) . '</small>' : '' ?></td><td><?= (int) $r['qty'] ?></td>
      <td><?= $r['status'] === 'confirmed' ? '<span class="badge badge--confirmed">Send to Xomexo</span>' : badge($r['status'], ORDER_STATUSES) ?></td>
      <td><?= h(nice_date($r['created_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif;
portal_foot($u);
