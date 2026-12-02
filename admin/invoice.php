<?php
/* Printable packing slip for one order: address label, items with options,
   and the quality checklist to tick while packing. No prices. */
require __DIR__ . '/../app/bootstrap.php';
require_role('admin');
$o = q1('SELECT * FROM orders WHERE ref = ?', [strtoupper(get('ref'))]);
if (!$o) { http_response_code(404); exit('Order not found'); }
$items = q('SELECT i.*, p.cat, COALESCE(s.business_name, ?) seller FROM order_items i LEFT JOIN products p ON p.id = i.product_id LEFT JOIN sellers s ON s.user_id = i.seller_id WHERE i.order_id = ?', [setting('store_name'), $o['id']])->fetchAll();
$rewards = json_decode($o['rewards'], true) ?: [];
header('Cache-Control: no-store');
?><!DOCTYPE html><html lang="en-IN"><head><meta charset="utf-8"><title>Packing slip <?= h($o['ref']) ?></title><meta name="robots" content="noindex">
<style>
  body { font: 13px/1.45 Arial, sans-serif; color: #000; margin: 24px; }
  h1 { font-size: 20px; margin: 0; } h2 { font-size: 14px; margin: 18px 0 6px; }
  .top { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #000; padding-bottom: 10px; }
  .label { border: 2px dashed #000; padding: 12px 14px; margin-top: 14px; font-size: 15px; max-width: 380px; }
  table { width: 100%; border-collapse: collapse; margin-top: 6px; } th, td { border: 1px solid #999; padding: 6px 8px; text-align: left; vertical-align: top; }
  th { background: #eee; } .box { display: inline-block; width: 12px; height: 12px; border: 1px solid #000; margin-right: 6px; vertical-align: -2px; }
  .muted { color: #555; } @media print { .noprint { display: none; } body { margin: 10mm; } }
</style></head><body>
<p class="noprint"><button onclick="print()">Print</button></p>
<div class="top"><div><h1><?= h(setting('store_name')) ?></h1><div class="muted"><?= h(setting('business_name')) ?><?= setting('gstin') ? ' &middot; GSTIN ' . h(setting('gstin')) : '' ?></div></div>
  <div style="text-align:right"><b>Order <?= h($o['ref']) ?></b><br><?= h(nice_date($o['created_at'])) ?><br>Payment: <?= h(PAYMENTS[$o['payment']] ?? $o['payment']) ?></div></div>
<div class="label"><b>Deliver to</b><br><?= h($o['name']) ?><br><?= h($o['line']) ?><?= $o['landmark'] ? ', near ' . h($o['landmark']) : '' ?><br><?= h($o['city'] . ', ' . $o['state'] . ' ' . $o['pincode']) ?><br><?= h(COUNTRIES[$o['country']]['name'] ?? '') ?><br>Mobile: <?= h($o['phone']) ?></div>
<h2>Items</h2>
<table><thead><tr><th>Packed</th><th>Product</th><th>Option</th><th>Qty</th><th>From</th></tr></thead><tbody>
<?php foreach ($items as $i) echo '<tr><td><span class="box"></span></td><td>' . h($i['name']) . '</td><td>' . h($i['option_text']) . '</td><td><b>' . (int) $i['qty'] . '</b></td><td>' . h($i['seller']) . '</td></tr>'; ?>
</tbody></table>
<?php if ($rewards): ?><h2>Reward to include</h2><p><?= h(implode(', ', array_map(fn($r) => $r['label'] . ' (' . $r['code'] . ')', $rewards))) ?></p><?php endif; ?>
<h2>Quality check before packing</h2>
<p><span class="box"></span>Matches the photo and the option ordered &nbsp; <span class="box"></span>No damage, chips, stains or loose stitching &nbsp; <span class="box"></span>Size checked &nbsp; <span class="box"></span>Packed to survive the journey</p>
<p class="muted">Checked by: ____________________ &nbsp; Date: ____________</p>
</body></html>
