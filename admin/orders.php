<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$s = array_key_exists(get('s'), ORDER_STATUSES) ? get('s') : '';
$term = get('q');
$where = []; $args = [];
if ($s) { $where[] = 'o.status = ?'; $args[] = $s; }
if ($term !== '') { $where[] = '(o.ref LIKE ? OR o.phone LIKE ? OR o.name LIKE ? OR o.pincode = ?)'; array_push($args, "%$term%", "%$term%", "%$term%", $term); }
$rows = q('SELECT o.*, (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) units FROM orders o' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY o.id DESC LIMIT 500', $args)->fetchAll();

portal_head('admin', 'Orders', 'orders', $u);
?>
<div class="p-head"><h1>Orders</h1>
  <form class="p-search" method="get"><?php if ($s) echo '<input type="hidden" name="s" value="' . h($s) . '">'; ?><input name="q" value="<?= h($term) ?>" placeholder="Order no., name, mobile or pincode"><button class="p-btn p-btn--line" type="submit">Search</button></form>
</div>
<div class="p-tabs">
  <a href="/admin/orders.php"<?= $s === '' ? ' aria-current="page"' : '' ?>>All</a>
  <?php foreach (ORDER_STATUSES as $k => $v) echo '<a href="?s=' . $k . '"' . ($s === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>'; ?>
</div>
<?php if (!$rows): ?><div class="p-empty"><p>No orders match.</p></div><?php else: ?>
<table class="p-table">
  <thead><tr><th>Order no.</th><th>Store</th><th>Customer</th><th>Phone</th><th>City</th><th>Units</th><th>Items</th><th>Payment</th><th>Status</th><th>Placed</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $o): ?>
    <tr><td><a class="p-link" href="/admin/order.php?ref=<?= h($o['ref']) ?>"><?= h($o['ref']) ?></a></td><td><?= h(strtoupper($o['country'])) ?></td><td><?= h($o['name']) ?></td><td><?= h($o['phone']) ?></td><td><?= h($o['city'] . ' ' . $o['pincode']) ?></td>
      <td><?= (int) $o['units'] ?></td><td><?= $o['subtotal'] !== null ? h(money((int) $o['subtotal'], $o['currency'])) : '' ?></td><td><?= h(PAYMENTS[$o['payment']] ?? $o['payment']) ?></td><td><?= badge($o['status'], ORDER_STATUSES) ?><?= $o['sale'] ? '<br><small>' . h($o['sale']) . '</small>' : '' ?></td><td><?= h(nice_date($o['created_at'])) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif;
portal_foot($u);
