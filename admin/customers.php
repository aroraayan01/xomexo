<?php
/* Customers: accounts (signed in with email) and guests (grouped by mobile). */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$tab = get('t') === 'guests' ? 'guests' : 'accounts';
$term = get('q');
$like = "%$term%";

if ($tab === 'accounts') {
    $rows = q("SELECT c.*, (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id) orders,
                 (SELECT MAX(created_at) FROM orders o WHERE o.customer_id = c.id) last_order,
                 (SELECT COUNT(*) FROM addresses a WHERE a.customer_id = c.id) addrs,
                 (SELECT COUNT(*) FROM wishlist w WHERE w.customer_id = c.id) wish
               FROM customers c" . ($term !== '' ? ' WHERE c.email LIKE ? OR c.name LIKE ? OR c.phone LIKE ?' : '') . ' ORDER BY c.id DESC LIMIT 500',
              $term !== '' ? [$like, $like, $like] : [])->fetchAll();
} else {
    $rows = q("SELECT phone, MAX(name) name, MAX(city) city, MAX(pincode) pincode, COUNT(*) orders,
                 SUM(CASE WHEN status = 'delivered' THEN 1 ELSE 0 END) delivered, MIN(created_at) first, MAX(created_at) last
               FROM orders WHERE customer_id IS NULL" . ($term !== '' ? ' AND (phone LIKE ? OR name LIKE ?)' : '') . '
               GROUP BY phone ORDER BY last DESC LIMIT 500', $term !== '' ? [$like, $like] : [])->fetchAll();
}

portal_head('admin', 'Customers', 'customers', $u);
?>
<div class="p-head"><h1>Customers</h1>
  <form class="p-search" method="get"><input type="hidden" name="t" value="<?= h($tab) ?>"><input name="q" value="<?= h($term) ?>" placeholder="Name, email or mobile"><button class="p-btn p-btn--line" type="submit">Search</button></form>
</div>
<div class="p-tabs">
  <a href="?t=accounts"<?= $tab === 'accounts' ? ' aria-current="page"' : '' ?>>Accounts (<?= (int) qv('SELECT COUNT(*) FROM customers') ?>)</a>
  <a href="?t=guests"<?= $tab === 'guests' ? ' aria-current="page"' : '' ?>>Guest orders</a>
  <a href="/admin/export.php?what=customers" style="margin-left:auto">Download accounts (CSV)</a>
</div>
<?php if (!$rows): ?><div class="p-empty"><p>No customers here yet.</p></div>
<?php elseif ($tab === 'accounts'): ?>
<table class="p-table">
  <thead><tr><th>Name</th><th>Email</th><th>Mobile</th><th>Orders</th><th>Addresses</th><th>Wishlist</th><th>Joined</th><th>Last sign in</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= h($r['name'] ?: '(not set)') ?></td><td><a class="p-link" href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a></td><td><?= $r['phone'] ? '<a class="p-link" href="/admin/orders.php?q=' . h($r['phone']) . '">' . h($r['phone']) . '</a>' : '' ?></td>
      <td><?= (int) $r['orders'] ?></td><td><?= (int) $r['addrs'] ?></td><td><?= (int) $r['wish'] ?></td><td><?= h(nice_date($r['created_at'])) ?></td><td><?= h(nice_date($r['last_login'])) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php else: ?>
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
