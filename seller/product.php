<?php
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/product-form.php';
$u = require_role('seller');
$p = null;
if (get('id') !== '') {
    $p = q1('SELECT * FROM products WHERE id = ? AND seller_id = ?', [(int) get('id'), $u['id']]);
    if (!$p) { http_response_code(404); flash('That product was not found.', 'err'); redirect('/seller/products.php'); }
}
if (is_post()) {
    if (post('go') === 'delete' && $p) {
        csrf_check();
        q('DELETE FROM products WHERE id = ? AND seller_id = ? AND id NOT IN (SELECT product_id FROM order_items WHERE product_id IS NOT NULL)', [$p['id'], $u['id']]);
        if (qv('SELECT 1 FROM products WHERE id = ?', [$p['id']])) {
            q("UPDATE products SET active = 0, updated_at = datetime('now') WHERE id = ?", [$p['id']]);
            flash('This product has orders, so it was hidden from the store instead of deleted.');
        } else flash('Product deleted.');
        redirect('/seller/products.php');
    }
    $id = product_save($p, 'seller', $u);
    if ($id) {
        flash(post('go') === 'draft' ? 'Draft saved.' : 'Sent for review. We will check it soon; until then it is not on the store.');
        redirect('/seller/products.php');
    }
    // keep what they typed
    $p = array_merge($p ?? ['id' => null, 'img' => '', 'status' => 'draft', 'tag' => null, 'active' => 1, 'sort' => 0, 'review_note' => ''], [
        'name' => post('name'), 'cat' => post('cat'), 'blurb' => post('blurb'), 'seller_price' => post('seller_price'),
        'img_pos' => post('img_pos'), 'in_stock' => post('in_stock') === '1' ? 1 : 0, 'origin' => post('origin'), 'stock_qty' => post('stock_qty'),
        'options' => json_encode(array_map(fn($n, $v) => ['name' => (string) $n, 'values' => array_map('trim', explode(',', (string) $v))], (array) ($_POST['on'] ?? []), (array) ($_POST['ov'] ?? []))),
        'details' => json_encode(array_map(null, (array) ($_POST['dl'] ?? []), (array) ($_POST['dv'] ?? []))),
    ]);
}

portal_head('seller', $p && $p['id'] ? 'Edit product' : 'Add product', 'products', $u);
echo '<div class="p-head"><h1>' . ($p && $p['id'] ? h($p['name']) : 'Add a product') . '</h1>' . ($p && $p['id'] ? badge($p['status'], PRODUCT_STATUSES) : '') . '</div>';
if ($p && $p['status'] === 'approved') echo '<p class="p-hint">This product is live. If you change it, it goes back for review and is hidden from the store until we approve it again.</p>';
product_form($p, 'seller');
if ($p && $p['id']) {
    echo '<form method="post" class="p-danger" onsubmit="return confirm(\'Delete this product?\')">' . csrf_field() . '<button class="p-btn p-btn--danger" type="submit" name="go" value="delete">Delete product</button></form>';
}
portal_foot($u);
