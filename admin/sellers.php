<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$labels = ['pending' => 'Applied', 'active' => 'Approved', 'suspended' => 'Suspended', 'rejected' => 'Not approved'];
$s = array_key_exists(get('s'), $labels) ? get('s') : '';
$rows = q("SELECT u.*, s.business_name, s.city, s.state,
             (SELECT COUNT(*) FROM products p WHERE p.seller_id = u.id AND p.status = 'approved') live,
             (SELECT COUNT(*) FROM products p WHERE p.seller_id = u.id AND p.status = 'pending') pending
           FROM users u JOIN sellers s ON s.user_id = u.id WHERE u.role = 'seller'" . ($s ? ' AND u.status = ?' : '') .
          " ORDER BY CASE u.status WHEN 'pending' THEN 0 ELSE 1 END, u.id DESC", $s ? [$s] : [])->fetchAll();

portal_head('admin', 'Sellers', 'sellers', $u);
?>
<div class="p-head"><h1>Sellers</h1><a class="p-link" href="/seller/register.php" target="_blank" rel="noopener">Seller application form</a></div>
<div class="p-tabs">
  <a href="/admin/sellers.php"<?= $s === '' ? ' aria-current="page"' : '' ?>>All</a>
  <?php foreach ($labels as $k => $v) echo '<a href="?s=' . $k . '"' . ($s === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>'; ?>
</div>
<?php if (!$rows): ?><div class="p-empty"><p>No sellers here yet. Share the application form: <?= h(cfg('site_url')) ?>/seller/register.php</p></div><?php else: ?>
<table class="p-table">
  <thead><tr><th>Business</th><th>Contact</th><th>Location</th><th>Live</th><th>To review</th><th>Status</th><th>Applied</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><a class="p-link" href="/admin/seller.php?id=<?= (int) $r['id'] ?>"><?= h($r['business_name']) ?></a></td><td><?= h($r['name']) ?><br><small><?= h($r['phone']) ?></small></td>
      <td><?= h($r['city'] . ', ' . $r['state']) ?></td><td><?= (int) $r['live'] ?></td><td><?= (int) $r['pending'] ?></td><td><?= badge($r['status'], $labels) ?></td><td><?= h(nice_date($r['created_at'])) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif;
portal_foot($u);
