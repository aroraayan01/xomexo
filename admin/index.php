<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$n = fn($sql, $a = []) => (int) qv($sql, $a);
$stats = [
    ['New orders', $n("SELECT COUNT(*) FROM orders WHERE status = 'new'"), '/admin/orders.php?s=new'],
    ['Waiting for customer', $n("SELECT COUNT(*) FROM orders WHERE status = 'quoted'"), '/admin/orders.php?s=quoted'],
    ['To ship', $n("SELECT COUNT(*) FROM orders WHERE status = 'confirmed'"), '/admin/orders.php?s=confirmed'],
    ['Returns & cancellations', $n("SELECT COUNT(*) FROM order_requests WHERE status = 'open'"), '/admin/requests.php'],
    ['Reviews to check', $n("SELECT COUNT(*) FROM reviews WHERE status = 'pending'"), '/admin/reviews.php'],
    ['Products to review', $n("SELECT COUNT(*) FROM products WHERE status = 'pending'"), '/admin/products.php?s=pending'],
    ['Seller applications', $n("SELECT COUNT(*) FROM users WHERE role = 'seller' AND status = 'pending'"), '/admin/sellers.php?s=pending'],
    ['Live products', $n("SELECT COUNT(*) FROM products WHERE status = 'approved' AND active = 1"), '/admin/products.php?s=approved'],
];
$recent = q('SELECT o.*, (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) units FROM orders o ORDER BY o.id DESC LIMIT 8')->fetchAll();
$low = q("SELECT id, name, stock_qty FROM products WHERE stock_qty IS NOT NULL AND stock_qty <= 5 AND status = 'approved' AND active = 1 ORDER BY stock_qty LIMIT 8")->fetchAll();
// what the open stores still need (a country's own value or the shared one)
$setup = [];
foreach (active_countries() as $occ) foreach (['business_name' => 'registered business name', 'warehouse_address' => 'warehouse address'] + ($occ === 'in' ? ['grievance_name' => 'grievance officer'] : []) as $k => $label) {
    if (csetting($k, $occ) === '') $setup[$label] = $label;
}
$week = $n("SELECT COUNT(*) FROM orders WHERE created_at > datetime('now', '-7 days')");

portal_head('admin', 'Dashboard', 'index', $u);
?>
<h1>Dashboard</h1>
<p class="p-hint"><?= $week ?> order<?= $week === 1 ? '' : 's' ?> in the last 7 days.</p>
<?php if ($setup): ?><div class="flash flash--warn">Before you open: add your <?= h(implode(', ', $setup)) ?> in <a class="p-link" href="/admin/settings.php">Store settings</a>. They are shown to customers and sellers.</div><?php endif; ?>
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
<?php if ($low): ?><div class="p-card"><h2>Running low</h2><table class="p-table p-table--plain"><tbody><?php foreach ($low as $l) echo '<tr><td><a class="p-link" href="/admin/product.php?id=' . (int) $l['id'] . '">' . h($l['name']) . '</a></td><td>' . (int) $l['stock_qty'] . ' left</td></tr>'; ?></tbody></table></div><?php endif; ?>
<?php portal_foot($u);
