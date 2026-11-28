<?php
/* Customers don't have server accounts; they are grouped here by mobile number
   from the orders they have placed. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$term = get('q');
$rows = q("SELECT phone, MAX(name) name, MAX(city) city, MAX(pincode) pincode, COUNT(*) orders,
             SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) delivered, MIN(created_at) first, MAX(created_at) last
           FROM orders" . ($term !== '' ? ' WHERE phone LIKE ? OR name LIKE ?' : '') . '
           GROUP BY phone ORDER BY last DESC LIMIT 500', $term !== '' ? ["%$term%", "%$term%"] : [])->fetchAll();

portal_head('admin', 'Customers', 'customers', $u);
?>
<div class="p-head"><h1>Customers</h1>
  <form class="p-search" method="get"><input name="q" value="<?= h($term) ?>" placeholder="Name or mobile"><button class="p-btn p-btn--line" type="submit">Search</button></form>
</div>
<p class="p-hint">Grouped by mobile number from orders. Customers keep their own account details in their browser.</p>
<?php if (!$rows): ?><div class="p-empty"><p>No customers yet.</p></div><?php else: ?>
<table class="p-table">
  <thead><tr><th>Name</th><th>Mobile</th><th>City</th><th>Orders</th><th>Delivered</th><th>First order</th><th>Last order</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= h($r['name']) ?></td><td><a class="p-link" href="/admin/orders.php?q=<?= h($r['phone']) ?>"><?= h($r['phone']) ?></a></td><td><?= h($r['city'] . ' ' . $r['pincode']) ?></td>
      <td><?= (int) $r['orders'] ?></td><td><?= (int) $r['delivered'] ?></td><td><?= h(nice_date($r['first'])) ?></td><td><?= h(nice_date($r['last'])) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif;
portal_foot($u);
