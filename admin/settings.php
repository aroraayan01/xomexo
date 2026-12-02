<?php
/* Store details shown to customers (contact page, policies, grievance
   officer) and how the store runs (delivery time, returns, blocked postcodes).
   These are shared by every country; Admin > Countries can set a different
   value for one country. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');

$fields = [
    'Store' => [
        'store_name' => ['Store name', 'text', ''],
        'support_email' => ['Support email', 'email', 'Shown on the contact page and in emails.'],
        'support_phone' => ['Support phone', 'text', 'Optional. Shown on the contact page.'],
        'support_hours' => ['Support hours', 'text', ''],
    ],
    'Business (shown on the contact page and in the Terms)' => [
        'business_name' => ['Registered business name', 'text', 'Required by Indian e-commerce rules. A country can have its own under Countries.'],
        'business_address' => ['Registered address', 'textarea', ''],
        'gstin' => ['GSTIN', 'text', 'Optional.'],
    ],
    'Grievance officer or complaints contact (required in India)' => [
        'grievance_name' => ['Name', 'text', ''],
        'grievance_email' => ['Email', 'email', ''],
        'grievance_phone' => ['Phone', 'text', ''],
    ],
    'Bulk orders' => [
        'bulk_moq' => ['Bulk price from (pieces of one product)', 'number', 'The MOQ: colours and sizes of the same product count together. A product can set its own.'],
        'bulk_pct' => ['Bulk discount (%)', 'number', 'Off the retail price, in every store. 0 turns bulk prices off. A product can set its own.'],
    ],
    'Orders and delivery' => [
        'delivery_days' => ['Usual delivery time', 'text', 'Shown in the delivery check and the shipping policy, e.g. "4 to 7 working days".'],
        'return_days' => ['Return window (days after delivery)', 'number', 'Customers can request a return in My Orders within this many days.'],
        'blocked_pincodes' => ['Postcodes we do not deliver to (every country)', 'textarea', 'Separate with commas. A short prefix blocks a whole area: "744" blocks every code starting 744.'],
        'warehouse_address' => ['Warehouse address for sellers', 'textarea', 'Where sellers send stock for checking. Shown in the Seller Hub.'],
    ],
];

if (is_post()) {
    csrf_check();
    foreach ($fields as $group) foreach ($group as $key => [$label, $type]) {
        $v = mb_substr(post($key), 0, $type === 'textarea' ? 1000 : 200);
        if ($type === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) { flash($label . ' is not a valid email.', 'err'); continue; }
        if ($key === 'return_days') $v = (string) max(0, min(90, (int) $v));
        if ($key === 'bulk_moq') $v = (string) max(2, min(10000, (int) $v));
        if ($key === 'bulk_pct') $v = (string) max(0, min(90, (int) $v));
        if ($key === 'blocked_pincodes') $v = implode(', ', array_filter(array_map(fn($x) => preg_replace('/\D/', '', $x), explode(',', $v))));
        set_setting($key, $v);
    }
    flash('Settings saved.');
    redirect('/admin/settings.php');
}

portal_head('admin', 'Store settings', 'settings', $u);
?>
<h1>Store settings</h1>
<form method="post" class="p-form"><?= csrf_field() ?>
<?php foreach ($fields as $title => $group): ?>
  <div class="p-card"><h2><?= h($title) ?></h2><div class="p-grid">
  <?php foreach ($group as $key => [$label, $type, $hint]): $v = setting($key); ?>
    <label<?= $type === 'textarea' ? ' class="full"' : '' ?>><?= h($label) ?>
      <?= $type === 'textarea' ? '<textarea name="' . $key . '" rows="2">' . h($v) . '</textarea>' : '<input name="' . $key . '" type="' . $type . '" value="' . h($v) . '"' . ($type === 'number' ? ($key === 'bulk_moq' ? ' min="2" max="10000"' : ' min="0" max="90"') : '') . '>' ?>
      <?= $hint ? '<small>' . h($hint) . '</small>' : '' ?></label>
  <?php endforeach; ?>
  </div></div>
<?php endforeach; ?>
  <button class="p-btn" type="submit">Save settings</button>
</form>
<?php portal_foot($u);
