<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');

// quick approve / reject from the list
if (is_post()) {
    csrf_check();
    $id = (int) post('id');
    if (post('go') === 'approve') { q("UPDATE products SET status = 'approved', review_note = '', updated_at = datetime('now') WHERE id = ?", [$id]); flash('Product approved and live (if its seller is approved).'); }
    if (post('go') === 'hide') { q("UPDATE products SET active = 1 - active, updated_at = datetime('now') WHERE id = ?", [$id]); flash('Visibility changed.'); }
    redirect('/admin/products.php?' . http_build_query(['s' => get('s'), 'seller' => get('seller'), 'q' => get('q')]));
}

$s = array_key_exists(get('s'), PRODUCT_STATUSES) ? get('s') : '';
$seller = get('seller');
$term = get('q');
$where = []; $args = [];
if ($s) { $where[] = 'p.status = ?'; $args[] = $s; }
if ($seller === 'house') $where[] = 'p.seller_id IS NULL';
elseif ($seller !== '') { $where[] = 'p.seller_id = ?'; $args[] = (int) $seller; }
if ($term !== '') { $where[] = 'p.name LIKE ?'; $args[] = "%$term%"; }
$rows = q('SELECT p.*, c.name cat_name, s.business_name, u.status seller_status FROM products p JOIN categories c ON c.id = p.cat LEFT JOIN sellers s ON s.user_id = p.seller_id LEFT JOIN users u ON u.id = p.seller_id' .
          ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY CASE p.status WHEN 'pending' THEN 0 ELSE 1 END, p.sort, p.id DESC LIMIT 500", $args)->fetchAll();
$sellers = q("SELECT u.id, s.business_name FROM users u JOIN sellers s ON s.user_id = u.id WHERE u.role = 'seller' ORDER BY s.business_name")->fetchAll();

portal_head('admin', 'Products', 'products', $u);
?>
<div class="p-head"><h1>Products</h1><a class="p-btn" href="/admin/product.php">Add Xomexo product</a></div>
<form class="p-filters" method="get">
  <select name="s"><option value="">Any status</option><?php foreach (PRODUCT_STATUSES as $k => $v) echo '<option value="' . $k . '"' . ($s === $k ? ' selected' : '') . '>' . $v . '</option>'; ?></select>
  <select name="seller"><option value="">Any seller</option><option value="house"<?= $seller === 'house' ? ' selected' : '' ?>>Xomexo stock</option><?php foreach ($sellers as $x) echo '<option value="' . (int) $x['id'] . '"' . ($seller === (string) $x['id'] ? ' selected' : '') . '>' . h($x['business_name']) . '</option>'; ?></select>
  <input name="q" value="<?= h($term) ?>" placeholder="Product name">
  <button class="p-btn p-btn--line" type="submit">Filter</button>
</form>
<?php if (!$rows): ?><div class="p-empty"><p>No products match.</p></div><?php else: ?>
<table class="p-table">
  <thead><tr><th></th><th>Product</th><th>Seller</th><th>Seller price</th><th>Status</th><th>On store</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p):
      $onStore = $p['status'] === 'approved' && $p['active'] && ($p['seller_id'] === null || $p['seller_status'] === 'active'); ?>
    <tr>
      <td><?php if ($p['img']) echo '<img class="p-thumb" src="/' . h($p['img']) . '" alt="" style="object-position:' . h($p['img_pos']) . '">'; ?></td>
      <td><a class="p-link" href="/admin/product.php?id=<?= (int) $p['id'] ?>"><?= h($p['name']) ?></a><br><small><?= h($p['cat_name']) ?><?= $p['tag'] ? ' &middot; ' . h($p['tag']) : '' ?><?= $p['in_stock'] ? '' : ' &middot; out of stock' ?></small></td>
      <td><?= $p['seller_id'] ? '<a class="p-link" href="/admin/seller.php?id=' . (int) $p['seller_id'] . '">' . h($p['business_name']) . '</a>' . ($p['seller_status'] !== 'active' ? ' <small>(' . h($p['seller_status']) . ')</small>' : '') : 'Xomexo' ?></td>
      <td><?= rupees($p['seller_price'] === null ? null : (int) $p['seller_price']) ?></td>
      <td><?= badge($p['status'], PRODUCT_STATUSES) ?></td>
      <td><?= $onStore ? 'Yes' : 'No' ?></td>
      <td class="p-row-actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        <?php if ($p['status'] === 'pending') echo '<button class="p-btn p-btn--sm" name="go" value="approve">Approve</button>'; ?>
        <button class="p-btn p-btn--sm p-btn--line" name="go" value="hide"><?= $p['active'] ? 'Hide' : 'Show' ?></button></form></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif;
portal_foot($u);
