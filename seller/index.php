<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('seller');
$s = q1('SELECT * FROM sellers WHERE user_id = ?', [$u['id']]);
$counts = [];
foreach (q('SELECT status, COUNT(*) n FROM products WHERE seller_id = ? GROUP BY status', [$u['id']]) as $r) $counts[$r['status']] = (int) $r['n'];
$toSend = (int) qv("SELECT COALESCE(SUM(i.qty), 0) FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.seller_id = ? AND o.status = 'confirmed'", [$u['id']]);
$low = q("SELECT id, name, stock_qty FROM products WHERE seller_id = ? AND stock_qty IS NOT NULL AND stock_qty <= 5 AND status = 'approved' ORDER BY stock_qty", [$u['id']])->fetchAll();
$rejected = q("SELECT id, name, review_note FROM products WHERE seller_id = ? AND status = 'rejected' ORDER BY updated_at DESC LIMIT 5", [$u['id']])->fetchAll();

portal_head('seller', 'Dashboard', 'index', $u);
?>
<h1>Namaste, <?= h(explode(' ', $u['name'])[0]) ?></h1>
<?php if ($u['status'] === 'pending'): ?>
  <div class="flash flash--warn"><b>Your account is being reviewed.</b> You can add products and save them now. They go live once we approve <?= h($s['business_name'] ?? 'your business') ?>, usually within 2 working days.</div>
<?php endif; ?>
<div class="p-stats">
  <a class="p-stat" href="/seller/products.php?s=approved"><b><?= $counts['approved'] ?? 0 ?></b><span>Live products</span></a>
  <a class="p-stat" href="/seller/products.php?s=pending"><b><?= $counts['pending'] ?? 0 ?></b><span>Waiting for review</span></a>
  <a class="p-stat" href="/seller/products.php?s=rejected"><b><?= $counts['rejected'] ?? 0 ?></b><span>Changes needed</span></a>
  <a class="p-stat" href="/seller/orders.php"><b><?= $toSend ?></b><span>Units to send us</span></a>
</div>
<?php if ($low): ?>
<div class="p-card"><h2>Running low</h2><p class="p-hint">Update the stock count when you restock, so customers can keep ordering.</p>
  <?php foreach ($low as $l) echo '<p><a class="p-link" href="/seller/product.php?id=' . (int) $l['id'] . '">' . h($l['name']) . '</a> &middot; ' . (int) $l['stock_qty'] . ' left</p>'; ?>
</div>
<?php endif; ?>
<?php if ($rejected): ?>
<div class="p-card"><h2>Products that need changes</h2>
  <?php foreach ($rejected as $r): ?>
    <p><a class="p-link" href="/seller/product.php?id=<?= (int) $r['id'] ?>"><?= h($r['name']) ?></a> &middot; <?= h($r['review_note'] ?: 'See the note on the product.') ?></p>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="p-card"><h2>Getting started</h2>
  <ol class="p-list">
    <li><a class="p-link" href="/seller/product.php">Add a product</a> with a clear, real photo and honest details.</li>
    <li>We review it. If something needs changing, you will see our note here.</li>
    <li>When a customer confirms an order, it shows under <a class="p-link" href="/seller/orders.php">Orders</a>. Send the stock to our warehouse; we check, pack and deliver it.</li>
  </ol>
</div>
<?php portal_foot($u);
