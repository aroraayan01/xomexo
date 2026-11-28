<?php
/* GET  ?id=slug -> { avg, count, stars: {5: n, ...}, reviews: [...], canReview }
   POST {id, rating, title, body} -> a review, held for moderation.
   Only customers whose order with this product was delivered can review,
   once per product, and every review is checked before it shows. */
require __DIR__ . '/../app/bootstrap.php';

$c = current_customer();
if (!is_post()) {
    $p = q1("SELECT id FROM products WHERE slug = ? AND status = 'approved'", [get('id')]);
    if (!$p) json_out(['error' => 'Not found'], 404);
    $rows = q("SELECT name, rating, title, body, created_at FROM reviews WHERE product_id = ? AND status = 'approved' ORDER BY id DESC LIMIT 100", [$p['id']])->fetchAll();
    $stars = array_fill_keys([5, 4, 3, 2, 1], 0);
    foreach ($rows as $r) $stars[(int) $r['rating']]++;
    $count = count($rows);
    json_out([
        'avg' => $count ? round(array_sum(array_column($rows, 'rating')) / $count, 1) : 0, 'count' => $count, 'stars' => $stars,
        'reviews' => array_map(fn($r) => ['name' => $r['name'], 'rating' => (int) $r['rating'], 'title' => $r['title'], 'body' => $r['body'], 'date' => date('j M Y', strtotime($r['created_at'] . ' UTC'))], $rows),
        'canReview' => $c ? can_review((int) $c['id'], (int) $p['id']) : false,
        'signedIn' => (bool) $c,
    ]);
}

function can_review(int $cid, int $pid): bool
{
    if (qv('SELECT 1 FROM reviews WHERE product_id = ? AND customer_id = ?', [$pid, $cid])) return false;
    return (bool) qv("SELECT 1 FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.customer_id = ? AND i.product_id = ? AND o.status = 'delivered'", [$cid, $pid]);
}

$c = api_customer();
$in = api_in();
$p = q1("SELECT id, name FROM products WHERE slug = ?", [(string) ($in['id'] ?? '')]);
if (!$p) json_out(['error' => 'That product is not available.'], 404);
if (!can_review((int) $c['id'], (int) $p['id'])) json_out(['error' => 'You can review a product after it has been delivered to you, once per product.'], 422);
$rating = (int) ($in['rating'] ?? 0);
$title = mb_substr(trim((string) ($in['title'] ?? '')), 0, 80);
$body = mb_substr(trim((string) ($in['body'] ?? '')), 0, 2000);
if ($rating < 1 || $rating > 5) json_out(['error' => 'Please choose a star rating.'], 422);
if (mb_strlen($body) < 10) json_out(['error' => 'Please write a few words about the product.'], 422);
$order = qv("SELECT o.id FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.customer_id = ? AND i.product_id = ? AND o.status = 'delivered' ORDER BY o.id DESC LIMIT 1", [$c['id'], $p['id']]);
$name = $c['name'] !== '' ? explode(' ', $c['name'])[0] : 'Xomexo customer';
q('INSERT INTO reviews (product_id, customer_id, order_id, name, rating, title, body) VALUES (?, ?, ?, ?, ?, ?, ?)', [$p['id'], $c['id'], $order, $name, $rating, $title, $body]);
notify_mail('New review to check: ' . $p['name'], "$rating stars: $title\n\n$body\n\nApprove or reject: " . cfg('site_url') . "/admin/reviews.php\n");
json_out(['ok' => true, 'message' => 'Thank you. Your review will appear once we have checked it.']);
