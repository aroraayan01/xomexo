<?php
/* POST {action:'toggle', id: slug} -> { saved: bool, wishlist: [slug] }  (signed in) */
require __DIR__ . '/../app/bootstrap.php';
$c = api_customer();
$in = api_in();
$pid = qv("SELECT id FROM products WHERE slug = ? AND status = 'approved'", [(string) ($in['id'] ?? '')]);
if (!$pid) json_out(['error' => 'That product is not available.'], 404);
if (qv('SELECT 1 FROM wishlist WHERE customer_id = ? AND product_id = ?', [$c['id'], $pid])) {
    q('DELETE FROM wishlist WHERE customer_id = ? AND product_id = ?', [$c['id'], $pid]);
    $saved = false;
} else {
    if ((int) qv('SELECT COUNT(*) FROM wishlist WHERE customer_id = ?', [$c['id']]) >= 200) json_out(['error' => 'Your wishlist is full.'], 422);
    q('INSERT INTO wishlist (customer_id, product_id) VALUES (?, ?)', [$c['id'], $pid]);
    $saved = true;
}
json_out(['saved' => $saved, 'wishlist' => q('SELECT p.slug FROM wishlist w JOIN products p ON p.id = w.product_id WHERE w.customer_id = ? ORDER BY w.created_at DESC', [$c['id']])->fetchAll(PDO::FETCH_COLUMN)]);
