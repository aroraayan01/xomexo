<?php
/* The storefront catalogue as a script: every page loads
       <script src="api/catalog.php"></script>
   and gets window.XOMEXO_CATEGORIES, window.XOMEXO_PRODUCTS,
   window.XOMEXO_STORE (public store details from Settings),
   window.XOMEXO_COUNTRY (this store's country: currency, address format,
   payment methods) and window.XOMEXO_SEASON (today's festival or season in
   this country, or null).
   Only approved, active products from active sellers that have a price in
   this country's currency appear. Prices are in minor units (cents, paise). */
require __DIR__ . '/../app/bootstrap.php';

$cc = current_country();
$C = country();
$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
header('Content-Type: application/javascript; charset=utf-8');

// A country that is not switched on yet sends shoppers to one that is; admins
// (signed in on that subdomain) can still look around.
if (!in_array($cc, active_countries(), true) && !current_user()) {
    header('Cache-Control: no-store');
    echo 'location.replace(' . json_encode(country_url(active_countries()[0], '/'), $flags) . ");\n";
    exit;
}

require __DIR__ . '/../app/catalog.php';
[$cats, $products] = catalog($cc);

$store = [];
foreach (['store_name', 'support_email', 'spin_enabled'] as $k) $store[$k] = setting($k);
foreach (COUNTRY_SETTINGS as $k) if (!in_array($k, ['warehouse_address', 'blocked_pincodes'], true)) $store[$k] = csetting($k);
$store['support_phone_display'] = $store['support_phone'] !== '' ? phone_display($store['support_phone'], $cc) : '';
$store['wheel'] = array_map(fn($w) => $w[0], WHEEL);

$country = country_public($cc);
$country['stores'] = array_map(fn($x) => ['code' => $x, 'name' => COUNTRIES[$x]['name'], 'currency' => COUNTRIES[$x]['currency'], 'url' => country_url($x)], active_countries());
// every store, open or not, for the store chooser (closed ones show as opening soon)
$country['all'] = array_map(fn($x) => ['code' => $x, 'name' => COUNTRIES[$x]['name'], 'currency' => COUNTRIES[$x]['currency'], 'symbol' => COUNTRIES[$x]['symbol'],
                                         'open' => in_array($x, active_countries(), true), 'url' => country_url($x)], array_keys(COUNTRIES));

// public for a minute; not on a dev machine, where the country comes from a cookie rather than the address
header(cfg('production') ? 'Cache-Control: public, max-age=60' : 'Cache-Control: no-store');
echo 'window.XOMEXO_COUNTRY=' . json_encode($country, $flags) . ";\n";
echo 'window.XOMEXO_CATEGORIES=' . json_encode($cats, $flags) . ";\n";
echo 'window.XOMEXO_PRODUCTS=' . json_encode($products, $flags) . ";\n";
echo 'window.XOMEXO_STORE=' . json_encode($store, $flags) . ";\n";
// the festival or season to dress the homepage for today (null on ordinary days)
echo 'window.XOMEXO_SEASON=' . json_encode(season_out(season_for()), $flags) . ";\n";
