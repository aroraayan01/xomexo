<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$n = fn($sql, $a = []) => (int) qv($sql, $a);
$stats = [
    ['New orders', $n("SELECT COUNT(*) FROM orders WHERE status = 'new'"), '/admin/orders.php?s=new'],
    ['Waiting for customer', $n("SELECT COUNT(*) FROM orders WHERE status = 'quoted'"), '/admin/orders.php?s=quoted'],
    ['To ship', $n("SELECT COUNT(*) FROM orders WHERE status = 'confirmed'"), '/admin/orders.php?s=confirmed'],
    ['Products to review', $n("SELECT COUNT(*) FROM products WHERE status = 'pending'"), '/admin/products.php?s=pending'],
    ['Seller applications', $n("SELECT COUNT(*) FROM users WHERE role = 'seller' AND status = 'pending'"), '/admin/sellers.php?s=pending'],
    ['Live products', $n("SELECT COUNT(*) FROM products WHERE status = 'approved' AND active = 1"), '/admin/products.php?s=approved'],
];
$recent = q('SELECT o.*, (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) units FROM orders o ORDER BY o.id DESC LIMIT 8')->fetchAll();
$week = $n("SELECT COUNT(*) FROM orders WHERE created_at > datetime('now', '-7 days')");

portal_head('admin', 'Dashboard', 'index', $u);
?>
<h1>Dashboard</h1>
<p class="p-hint"><?= $week ?> order<?= $week === 1 ? '' : 's' ?> in the last 7 days.</p>
<div class="p-stats">
  <?php foreach ($stats as [$label, $count, $href]) echo '<a class="p-stat' . ($count && $label !== 'Live products' ? ' p-stat--hot' : '') . '" href="' . $href . '"><b>' . $count . '</b><span>' . h($label) . '</span></a>'; ?>
</div>
<div class="p-card">
  <div class="p-head"><h2>Latest orders</h2><a class="p-link" href="/admin/orders.php">All orders</a></div>
  <?php if (!$recent): ?><p class="p-hint">No orders yet. They appear here as soon as a customer places one.</p><?php else: ?>
  <table class="p-table">
    <thead><tr><th>Order no.</th><th>Customer</th><th>Pincode</th><th>Units</th><th>Status</th><th>Placed</th></tr></thead>
    <tbody>
    <?php foreach ($recent as $o): ?>
      <tr><td><a class="p-link" href="/admin/order.php?ref=<?= h($o['ref']) ?>"><?= h($o['ref']) ?></a></td><td><?= h($o['name']) ?></td><td><?= h($o['pincode']) ?></td><td><?= (int) $o['units'] ?></td><td><?= badge($o['status'], ORDER_STATUSES) ?></td><td><?= h(nice_date($o['created_at'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php portal_foot($u);
