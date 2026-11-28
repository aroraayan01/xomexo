<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/product-form.php';
$u = require_role('admin');
$p = null;
if (get('id') !== '') {
    $p = q1('SELECT p.*, s.business_name FROM products p LEFT JOIN sellers s ON s.user_id = p.seller_id WHERE p.id = ?', [(int) get('id')]);
    if (!$p) { flash('Product not found.', 'err'); redirect('/admin/products.php'); }
}
if (is_post()) {
    $before = $p['status'] ?? null;
    $id = product_save($p, 'admin', $u);
    if ($id) {
        $after = (string) qv('SELECT status FROM products WHERE id = ?', [$id]);
        // let the seller know when we approve or send back their product
        if ($p && $p['seller_id'] && $before !== $after && in_array($after, ['approved', 'rejected'], true)) {
            $email = (string) qv('SELECT email FROM users WHERE id = ?', [$p['seller_id']]);
            notify_mail($after === 'approved' ? 'Your product is live: ' . $p['name'] : 'Changes needed: ' . $p['name'],
                ($after === 'approved' ? "Your product \"{$p['name']}\" is approved and on the Xomexo store.\n" : "Your product \"{$p['name']}\" needs a few changes before it can go live:\n\n" . post('review_note') . "\n") .
                "\nSeller Hub: " . cfg('site_url') . "/seller/products.php\n", $email);
        }
        flash('Product saved.');
        redirect('/admin/products.php');
    }
}

portal_head('admin', $p ? 'Edit product' : 'Add product', 'products', $u);
echo '<div class="p-head"><h1>' . ($p ? h($p['name']) : 'Add a Xomexo product') . '</h1>' . ($p ? badge($p['status'], PRODUCT_STATUSES) : '') . '</div>';
if ($p) echo '<p class="p-hint">Seller: ' . ($p['seller_id'] ? '<a class="p-link" href="/admin/seller.php?id=' . (int) $p['seller_id'] . '">' . h($p['business_name']) . '</a>' : 'Xomexo stock') .
    ($p['status'] === 'approved' ? ' &middot; <a class="p-link" href="/product.html?id=' . h($p['slug']) . '" target="_blank" rel="noopener">View on store</a>' : '') . '</p>';
product_form($p, 'admin');
portal_foot($u);
