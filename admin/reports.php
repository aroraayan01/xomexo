<?php
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');
$days = in_array((int) get('days'), [7, 30, 90, 365], true) ? (int) get('days') : 30;
$since = "datetime('now', '-$days days')";

$byDay = [];
for ($i = $days - 1; $i >= 0; $i--) $byDay[date('Y-m-d', strtotime("-$i days"))] = 0;
foreach (q("SELECT date(created_at, '+330 minutes') d, COUNT(*) n FROM orders WHERE created_at > $since GROUP BY d") as $r) if (isset($byDay[$r['d']])) $byDay[$r['d']] = (int) $r['n'];
$max = max(1, max($byDay));
$status = q("SELECT status, COUNT(*) n FROM orders WHERE created_at > $since GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$total = array_sum($status);
$top = q("SELECT i.name, SUM(i.qty) units, COUNT(DISTINCT i.order_id) orders FROM order_items i JOIN orders o ON o.id = i.order_id WHERE o.created_at > $since AND o.status <> 'cancelled' GROUP BY i.product_id, i.name ORDER BY units DESC LIMIT 10")->fetchAll();
$sellers = q("SELECT COALESCE(s.business_name, 'Xomexo') seller, SUM(i.qty) units, SUM(i.qty * COALESCE(i.seller_price, 0)) cost FROM order_items i JOIN orders o ON o.id = i.order_id LEFT JOIN sellers s ON s.user_id = i.seller_id WHERE o.created_at > $since AND o.status <> 'cancelled' GROUP BY i.seller_id ORDER BY units DESC LIMIT 10")->fetchAll();
// by currency: an AUD order and an INR order do not add up
$quoted = q("SELECT currency, SUM(COALESCE(quote_total, subtotal, 0)) total FROM orders WHERE created_at > $since AND status IN ('confirmed', 'shipped', 'delivered') GROUP BY currency")->fetchAll(PDO::FETCH_KEY_PAIR);
$newCustomers = (int) qv("SELECT COUNT(*) FROM customers WHERE created_at > $since");
$pins = q("SELECT substr(pincode, 1, 3) zone, MAX(city) city, COUNT(*) n FROM orders WHERE created_at > $since GROUP BY zone ORDER BY n DESC LIMIT 8")->fetchAll();
$conv = $total ? round(100 * (($status['confirmed'] ?? 0) + ($status['shipped'] ?? 0) + ($status['delivered'] ?? 0)) / $total) : 0;

portal_head('admin', 'Reports', 'reports', $u);
?>
<div class="p-head"><h1>Reports</h1>
  <div class="p-tabs p-tabs--inline"><?php foreach ([7, 30, 90, 365] as $d) echo '<a href="?days=' . $d . '"' . ($d === $days ? ' aria-current="page"' : '') . '>' . ($d === 365 ? '1 year' : $d . ' days') . '</a>'; ?></div>
</div>
<div class="p-stats">
  <div class="p-stat"><b><?= $total ?></b><span>Orders</span></div>
  <div class="p-stat"><b><?= $conv ?>%</b><span>Confirmed after quote</span></div>
  <div class="p-stat"><b><?= $quoted ? h(implode(' + ', array_map(fn($c, $t) => money((int) $t, $c), array_keys($quoted), $quoted))) : '0' ?></b><span>Value of confirmed orders</span></div>
  <div class="p-stat"><b><?= $newCustomers ?></b><span>New accounts</span></div>
</div>
<div class="p-card"><div class="p-head"><h2>Orders per day</h2><a class="p-link" href="/admin/export.php?what=orders&amp;days=<?= $days ?>">Download orders (CSV)</a></div>
  <div class="p-bars" style="--n: <?= count($byDay) ?>"><?php foreach ($byDay as $d => $n) echo '<span title="' . h(date('j M', strtotime($d))) . ': ' . $n . ' order' . ($n === 1 ? '' : 's') . '"><i style="height:' . round(100 * $n / $max) . '%"></i></span>'; ?></div>
  <p class="p-hint"><?= h(date('j M', strtotime(array_key_first($byDay)))) ?> to today &middot; busiest day: <?= max($byDay) ?> order<?= max($byDay) === 1 ? '' : 's' ?></p>
</div>
<div class="p-cols">
  <div class="p-card"><h2>Best sellers</h2>
    <?php if (!$top): ?><p class="p-hint">No orders in this period.</p><?php else: ?>
    <table class="p-table p-table--plain"><thead><tr><th>Product</th><th>Units</th><th>Orders</th></tr></thead><tbody>
    <?php foreach ($top as $t) echo '<tr><td>' . h($t['name']) . '</td><td>' . (int) $t['units'] . '</td><td>' . (int) $t['orders'] . '</td></tr>'; ?>
    </tbody></table><?php endif; ?>
  </div>
  <div class="p-card"><h2>Orders by status</h2>
    <table class="p-table p-table--plain"><tbody>
    <?php foreach (ORDER_STATUSES as $k => $v) echo '<tr><td>' . badge($k, ORDER_STATUSES) . '</td><td>' . (int) ($status[$k] ?? 0) . '</td></tr>'; ?>
    </tbody></table>
  </div>
</div>
<div class="p-cols">
  <div class="p-card"><h2>By seller</h2>
    <?php if (!$sellers): ?><p class="p-hint">No orders in this period.</p><?php else: ?>
    <table class="p-table p-table--plain"><thead><tr><th>Seller</th><th>Units</th><th>Cost from seller</th></tr></thead><tbody>
    <?php foreach ($sellers as $s) echo '<tr><td>' . h($s['seller']) . '</td><td>' . (int) $s['units'] . '</td><td>' . rupees((int) $s['cost']) . '</td></tr>'; ?>
    </tbody></table><?php endif; ?>
  </div>
  <div class="p-card"><h2>Where orders come from</h2>
    <?php if (!$pins): ?><p class="p-hint">No orders in this period.</p><?php else: ?>
    <table class="p-table p-table--plain"><thead><tr><th>Postcode area</th><th>Orders</th></tr></thead><tbody>
    <?php foreach ($pins as $p) echo '<tr><td>' . h($p['zone']) . 'xxx &middot; ' . h($p['city']) . '</td><td>' . (int) $p['n'] . '</td></tr>'; ?>
    </tbody></table><?php endif; ?>
  </div>
</div>
<?php portal_foot($u);
