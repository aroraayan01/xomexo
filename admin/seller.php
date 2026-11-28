<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$labels = ['pending' => 'Applied', 'active' => 'Approved', 'suspended' => 'Suspended', 'rejected' => 'Not approved'];
$r = q1("SELECT u.*, s.* FROM users u JOIN sellers s ON s.user_id = u.id WHERE u.id = ? AND u.role = 'seller'", [(int) get('id')]);
if (!$r) { flash('Seller not found.', 'err'); redirect('/admin/sellers.php'); }

if (is_post()) {
    csrf_check();
    $to = post('status');
    if (array_key_exists($to, $labels) && $to !== $r['status']) {
        q('UPDATE users SET status = ? WHERE id = ?', [$to, $r['id']]);
        q('UPDATE sellers SET review_note = ? WHERE user_id = ?', [mb_substr(post('note'), 0, 500), $r['id']]);
        $msg = [
            'active' => "Good news: {$r['business_name']} is approved to sell on Xomexo. Your approved products are now on the store, and new ones go live as we approve them.",
            'rejected' => "Thank you for applying to sell on Xomexo. We are not able to approve {$r['business_name']} right now." . (post('note') ? "\n\n" . post('note') : ''),
            'suspended' => "Your Xomexo seller account for {$r['business_name']} is suspended, and your products are hidden from the store." . (post('note') ? "\n\n" . post('note') : ''),
        ][$to] ?? null;
        if ($msg) notify_mail('Your Xomexo seller account', $msg . "\n\nSeller Hub: " . cfg('site_url') . "/seller/\n", $r['email']);
        flash('Seller is now: ' . $labels[$to] . '.');
    }
    redirect('/admin/seller.php?id=' . (int) $r['id']);
}

$products = q('SELECT p.*, c.name cat_name FROM products p JOIN categories c ON c.id = p.cat WHERE p.seller_id = ? ORDER BY p.updated_at DESC', [$r['id']])->fetchAll();
$units = (int) qv('SELECT COALESCE(SUM(qty), 0) FROM order_items WHERE seller_id = ?', [$r['id']]);
$cats = array_filter(explode(',', $r['categories']));
$catNames = $cats ? q('SELECT name FROM categories WHERE id IN (' . implode(',', array_fill(0, count($cats), '?')) . ')', $cats)->fetchAll(PDO::FETCH_COLUMN) : [];

portal_head('admin', $r['business_name'], 'sellers', $u);
?>
<div class="p-head"><h1><?= h($r['business_name']) ?></h1><?= badge($r['status'], $labels) ?></div>
<p class="p-hint"><a class="p-link" href="/admin/sellers.php">Back to sellers</a></p>
<div class="p-cols">
  <div class="p-card"><h2>Business</h2>
    <dl class="p-dl">
      <dt>Contact</dt><dd><?= h($r['name']) ?></dd>
      <dt>Mobile</dt><dd><a class="p-link" href="tel:+91<?= h($r['phone']) ?>"><?= h($r['phone']) ?></a></dd>
      <dt>Email</dt><dd><a class="p-link" href="mailto:<?= h($r['email']) ?>"><?= h($r['email']) ?></a></dd>
      <dt>GSTIN</dt><dd><?= h($r['gstin'] ?: 'Not given') ?></dd>
      <dt>Pickup address</dt><dd><?= h($r['address'] . ', ' . $r['city'] . ', ' . $r['state'] . ' - ' . $r['pincode']) ?></dd>
      <dt>Sells</dt><dd><?= h($catNames ? implode(', ', $catNames) : 'Not given') ?></dd>
      <dt>Applied</dt><dd><?= h(nice_date($r['created_at'])) ?></dd>
      <dt>Last sign in</dt><dd><?= h(nice_date($r['last_login']) ?: 'Never') ?></dd>
      <dt>Units ordered</dt><dd><?= $units ?></dd>
    </dl>
  </div>
  <div class="p-card"><h2>Decision</h2>
    <form method="post" class="p-form">
      <?= csrf_field() ?>
      <label>Status<select name="status"><?php foreach ($labels as $k => $v) echo '<option value="' . $k . '"' . ($k === $r['status'] ? ' selected' : '') . '>' . $v . '</option>'; ?></select></label>
      <label>Note to the seller (emailed with the decision)<textarea name="note" rows="3" maxlength="500"><?= h($r['review_note']) ?></textarea></label>
      <button class="p-btn" type="submit">Save decision</button>
    </form>
    <p class="p-hint">Suspending a seller hides all their products from the store at once.</p>
  </div>
</div>
<div class="p-card"><h2>Products (<?= count($products) ?>)</h2>
  <?php if (!$products): ?><p class="p-hint">No products yet.</p><?php else: ?>
  <table class="p-table p-table--plain"><thead><tr><th></th><th>Product</th><th>Category</th><th>Seller price</th><th>Status</th></tr></thead><tbody>
  <?php foreach ($products as $p): ?>
    <tr><td><?php if ($p['img']) echo '<img class="p-thumb" src="/' . h($p['img']) . '" alt="" style="object-position:' . h($p['img_pos']) . '">'; ?></td><td><a class="p-link" href="/admin/product.php?id=<?= (int) $p['id'] ?>"><?= h($p['name']) ?></a></td><td><?= h($p['cat_name']) ?></td><td><?= rupees($p['seller_price'] === null ? null : (int) $p['seller_price']) ?></td><td><?= badge($p['status'], PRODUCT_STATUSES) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div>
<?php portal_foot($u);
