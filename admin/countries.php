<?php
/* Countries: which country stores are open (au.xomexo.com, in.xomexo.com,
   us.xomexo.com), and the store details that differ from one country to the
   next (phone, registered business, tax number, delivery time). Anything left
   empty here uses the value from Store settings. */
require __DIR__ . '/../app/bootstrap.php';
$u = require_role('admin');

$fields = [
    'support_phone' => ['Support phone', 'text', 'Shown on the contact page. In India it also turns on the WhatsApp button.'],
    'support_hours' => ['Support hours', 'text', 'In this country\'s time.'],
    'business_name' => ['Registered business name', 'text', ''],
    'business_address' => ['Registered address', 'textarea', ''],
    'gstin' => ['Tax number', 'text', 'GSTIN in India, ABN in Australia, EIN in the US. Optional.'],
    'grievance_name' => ['Grievance officer or complaints contact', 'text', 'Required for online stores in India.'],
    'grievance_email' => ['Complaints email', 'email', ''],
    'grievance_phone' => ['Complaints phone', 'text', ''],
    'delivery_days' => ['Usual delivery time', 'text', 'e.g. "3 to 6 business days".'],
    'return_days' => ['Return window (days after delivery)', 'number', ''],
    'blocked_pincodes' => ['Postcodes we do not deliver to', 'textarea', 'Separate with commas. A prefix blocks an area: "08" blocks every postcode starting 08.'],
    'warehouse_address' => ['Warehouse address', 'textarea', 'Where returns go.'],
];

// how many live products have a full price in each currency
function priced_count(string $currency): int
{
    return (int) qv("SELECT COUNT(DISTINCT p.id) FROM products p JOIN product_prices pp ON pp.product_id = p.id AND pp.currency = ? WHERE p.status = 'approved' AND p.active = 1", [$currency]);
}

if (is_post()) {
    csrf_check();
    if (post('go') === 'open') {
        $on = array_values(array_intersect(array_keys(COUNTRIES), (array) ($_POST['open'] ?? [])));
        if (!$on) { flash('Keep at least one country open.', 'err'); redirect('/admin/countries.php'); }
        set_setting('countries_active', implode(',', $on));
        flash('Saved. Open: ' . implode(', ', array_map(fn($c) => COUNTRIES[$c]['name'], $on)) . '.');
        redirect('/admin/countries.php');
    }
    $cc = post('cc');
    if (!isset(COUNTRIES[$cc])) redirect('/admin/countries.php');
    foreach ($fields as $key => [$label, $type]) {
        $v = mb_substr(post($key), 0, $type === 'textarea' ? 1000 : 200);
        if ($type === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) { flash($label . ' is not a valid email.', 'err'); continue; }
        if ($key === 'return_days' && $v !== '') $v = (string) max(0, min(90, (int) $v));
        if ($key === 'blocked_pincodes') $v = implode(', ', array_filter(array_map(fn($x) => preg_replace('/[^0-9A-Za-z]/', '', $x), explode(',', $v))));
        set_setting($key . '@' . $cc, $v);
    }
    flash(COUNTRIES[$cc]['name'] . ' saved.');
    redirect('/admin/countries.php?cc=' . $cc . '#details');
}

$cc = isset(COUNTRIES[get('cc')]) ? get('cc') : active_countries()[0];
$open = active_countries();
portal_head('admin', 'Countries', 'countries', $u);
?>
<h1>Countries</h1>
<p class="p-hint">Each country has its own store on its own address, in its own currency, with its own festival calendar. A product shows in a country only once it has a price in that currency (set prices on each product). Visitors to a store that is not open are sent to an open one; signed-in admins can still look around it.</p>

<form method="post" class="p-card"><?= csrf_field() ?><h2>Open stores</h2>
  <table class="p-table p-table--plain"><thead><tr><th>Open</th><th>Store</th><th>Address</th><th>Currency</th><th>Products priced</th><th>Festivals</th></tr></thead><tbody>
  <?php foreach (COUNTRIES as $k => $c): $n = priced_count($c['currency']); ?>
    <tr><td><input type="checkbox" name="open[]" value="<?= $k ?>"<?= in_array($k, $open, true) ? ' checked' : '' ?> aria-label="Open the <?= h($c['name']) ?> store"></td>
      <td><b><?= h($c['name']) ?></b></td>
      <td><a class="p-link" href="<?= h(country_url($k)) ?>" target="_blank" rel="noopener"><?= h(preg_replace('#^https?://#', '', country_url($k))) ?></a></td>
      <td><?= h($c['currency']) ?></td>
      <td><?= $n ?><?= $n ? '' : ' <small>(set prices before opening)</small>' ?></td>
      <td><a class="p-link" href="/admin/festivals.php?cc=<?= $k ?>"><?= (int) qv('SELECT COUNT(*) FROM festivals WHERE country = ? AND active = 1 AND show_until >= date(\'now\')', [$k]) ?> coming up</a></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <button class="p-btn" name="go" value="open">Save open stores</button>
</form>

<div class="p-tabs" id="details"><?php foreach (COUNTRIES as $k => $c) echo '<a href="?cc=' . $k . '#details"' . ($k === $cc ? ' aria-current="page"' : '') . '>' . h($c['name']) . '</a>'; ?></div>
<form method="post" class="p-form p-card"><?= csrf_field() ?><input type="hidden" name="cc" value="<?= $cc ?>">
  <h2><?= h(COUNTRIES[$cc]['name']) ?> store details</h2>
  <p class="p-hint">Leave a field empty to use the one in Store settings (shown in grey).</p>
  <div class="p-grid">
  <?php foreach ($fields as $key => [$label, $type, $hint]): $v = setting($key . '@' . $cc); $shared = setting($key); ?>
    <label<?= $type === 'textarea' ? ' class="full"' : '' ?>><?= h($label) ?>
      <?= $type === 'textarea' ? '<textarea name="' . $key . '" rows="2" placeholder="' . h($shared) . '">' . h($v) . '</textarea>'
                                : '<input name="' . $key . '" type="' . $type . '" value="' . h($v) . '" placeholder="' . h($shared) . '"' . ($type === 'number' ? ' min="0" max="90"' : '') . '>' ?>
      <?= $hint ? '<small>' . h($hint) . '</small>' : '' ?></label>
  <?php endforeach; ?>
  </div>
  <button class="p-btn" type="submit">Save <?= h(COUNTRIES[$cc]['name']) ?></button>
</form>
<?php portal_foot($u);
