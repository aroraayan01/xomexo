<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('seller');
$filter = array_key_exists(get('s'), PRODUCT_STATUSES) ? get('s') : '';
$rows = q('SELECT p.*, c.name cat_name FROM products p JOIN categories c ON c.id = p.cat WHERE p.seller_id = ?' . ($filter ? ' AND p.status = ?' : '') . ' ORDER BY p.updated_at DESC',
          $filter ? [$u['id'], $filter] : [$u['id']])->fetchAll();

portal_head('seller', 'My Products', 'products', $u);
?>
<div class="p-head"><h1>My Products</h1><a class="p-btn" href="/seller/product.php">Add product</a></div>
<div class="p-tabs">
  <a href="/seller/products.php"<?= $filter === '' ? ' aria-current="page"' : '' ?>>All</a>
  <?php foreach (PRODUCT_STATUSES as $k => $v) echo '<a href="?s=' . $k . '"' . ($filter === $k ? ' aria-current="page"' : '') . '>' . $v . '</a>'; ?>
</div>
<?php if (!$rows): ?>
  <div class="p-empty"><p>No products here yet.</p><a class="p-btn" href="/seller/product.php">Add your first product</a></div>
<?php else: ?>
<table class="p-table">
  <thead><tr><th></th><th>Product</th><th>Category</th><th>Your price</th><th>Stock</th><th>Status</th><th>Updated</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p): ?>
    <tr>
      <td><?php if ($p['img']) echo '<img class="p-thumb" src="/' . h($p['img']) . '" alt="" style="object-position:' . h($p['img_pos']) . '">'; ?></td>
      <td><a class="p-link" href="/seller/product.php?id=<?= (int) $p['id'] ?>"><?= h($p['name']) ?></a></td>
      <td><?= h($p['cat_name']) ?></td>
      <td><?= rupees($p['seller_price'] === null ? null : (int) $p['seller_price']) ?></td>
      <td><?= $p['in_stock'] ? 'In stock' : 'Out of stock' ?></td>
      <td><?= badge($p['status'], PRODUCT_STATUSES) ?></td>
      <td><?= h(nice_date($p['updated_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif;
portal_foot($u);
