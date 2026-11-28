<?php
/* CSV downloads: ?what=orders|items|customers|products [&days=30] */
require __DIR__ . '/../app/bootstrap.php';
require_role('admin');
$days = max(1, min(3650, (int) get('days', '30')));
$since = date('Y-m-d H:i:s', time() - $days * 86400);
$what = get('what');

$sets = [
    'orders' => ['SELECT o.ref, datetime(o.created_at, \'+330 minutes\') placed_ist, o.status, o.name, o.phone, o.email, o.line, o.landmark, o.city, o.state, o.pincode, o.payment, o.quote_total, o.courier, o.awb,
                    (SELECT SUM(qty) FROM order_items WHERE order_id = o.id) units, o.rewards, o.admin_note FROM orders o WHERE o.created_at > ? ORDER BY o.id', [$since]],
    'items' => ['SELECT o.ref, datetime(o.created_at, \'+330 minutes\') placed_ist, o.status, i.name product, i.option_text, i.qty, COALESCE(s.business_name, \'Xomexo\') seller, i.seller_price
                 FROM order_items i JOIN orders o ON o.id = i.order_id LEFT JOIN sellers s ON s.user_id = i.seller_id WHERE o.created_at > ? ORDER BY o.id', [$since]],
    'customers' => ['SELECT c.email, c.name, c.phone, datetime(c.created_at, \'+330 minutes\') joined_ist, (SELECT COUNT(*) FROM orders WHERE customer_id = c.id) orders, c.email_updates FROM customers c ORDER BY c.id', []],
    'products' => ['SELECT p.slug, p.name, c.name category, COALESCE(s.business_name, \'Xomexo\') seller, p.status, p.active, p.in_stock, p.stock_qty, p.seller_price, p.origin
                    FROM products p JOIN categories c ON c.id = p.cat LEFT JOIN sellers s ON s.user_id = p.seller_id ORDER BY p.id', []],
];
if (!isset($sets[$what])) { http_response_code(404); exit('Unknown export'); }

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="xomexo-' . $what . '-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the rupee sign and Hindi names correctly
$st = q($sets[$what][0], $sets[$what][1]);
$first = true;
while ($row = $st->fetch()) {
    if ($first) { csv_put($out, array_keys($row)); $first = false; }
    // a cell starting with = + - @ would run as a formula in Excel
    csv_put($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $row));
}
if ($first) csv_put($out, ['no rows']);
fclose($out);
