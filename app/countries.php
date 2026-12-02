<?php
/* Countries Xomexo can sell in. Each runs on its own subdomain
   (au.xomexo.com, in.xomexo.com, us.xomexo.com) with its own currency,
   address format, payment methods, festival calendar and "flavour" (India
   keeps its Indian touches; others get the neutral version).
   Which countries are switched on is a setting (Admin > Countries); a
   country only makes sense once its prices are set. Money is stored in
   minor units (cents, paise). */

const COUNTRIES = [
    'au' => [
        'name' => 'Australia', 'currency' => 'AUD', 'symbol' => 'A$', 'locale' => 'en-AU', 'flavour' => 'neutral', 'tz' => 'Australia/Sydney',
        'phone' => ['label' => 'Mobile number', 'pattern' => '0?4\d{8}', 'hint' => 'An Australian mobile, e.g. 0412 345 678', 'maxlength' => 10, 'dial' => '+61'],
        'postal' => ['label' => 'Postcode', 'pattern' => '\d{4}', 'hint' => 'A 4-digit postcode', 'maxlength' => 4, 'chip' => 'Deliver to'],
        'city_label' => 'Suburb', 'state_label' => 'State', 'landmark_label' => 'Unit, building or company (optional)', 'tax_label' => 'ABN',
        'states' => ['Australian Capital Territory', 'New South Wales', 'Northern Territory', 'Queensland', 'South Australia', 'Tasmania', 'Victoria', 'Western Australia'],
        'payments' => ['card' => 'Card (payment link after we confirm)', 'payid' => 'PayID or bank transfer'],
        'tax_note' => 'Prices include GST.',
        'delivery' => 'Australia-wide delivery',
        'tagline' => 'Leather, bedding and towels',
    ],
    'in' => [
        'name' => 'India', 'currency' => 'INR', 'symbol' => '₹', 'locale' => 'en-IN', 'flavour' => 'india', 'tz' => 'Asia/Kolkata',
        'phone' => ['label' => 'Mobile number', 'pattern' => '[6-9]\d{9}', 'hint' => 'A 10-digit Indian mobile number', 'maxlength' => 10, 'dial' => '+91'],
        'postal' => ['label' => 'Pincode', 'pattern' => '[1-9]\d{5}', 'hint' => 'A 6-digit pincode', 'maxlength' => 6, 'chip' => 'Deliver to'],
        'city_label' => 'Town or city', 'state_label' => 'State', 'landmark_label' => 'Landmark (optional)', 'tax_label' => 'GSTIN',
        'states' => ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh',
            'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand',
            'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha',
            'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'],
        'payments' => ['cod' => 'Cash on Delivery', 'upi' => 'UPI', 'link' => 'Card or Net Banking'],
        'tax_note' => 'Prices include GST.',
        'delivery' => 'Delivery across India, cash on delivery',
        'tagline' => 'Made for Indian homes',
    ],
    'us' => [
        'name' => 'United States', 'currency' => 'USD', 'symbol' => 'US$', 'locale' => 'en-US', 'flavour' => 'neutral', 'tz' => 'America/New_York',
        'phone' => ['label' => 'Phone number', 'pattern' => '[2-9]\d{9}', 'hint' => 'A 10-digit US phone number', 'maxlength' => 10, 'dial' => '+1'],
        'postal' => ['label' => 'ZIP code', 'pattern' => '\d{5}', 'hint' => 'A 5-digit ZIP code', 'maxlength' => 5, 'chip' => 'Ship to'],
        'city_label' => 'City', 'state_label' => 'State', 'landmark_label' => 'Apartment, suite or company (optional)', 'tax_label' => 'EIN',
        'states' => ['Alabama', 'Alaska', 'Arizona', 'Arkansas', 'California', 'Colorado', 'Connecticut', 'Delaware', 'District of Columbia', 'Florida',
            'Georgia', 'Hawaii', 'Idaho', 'Illinois', 'Indiana', 'Iowa', 'Kansas', 'Kentucky', 'Louisiana', 'Maine', 'Maryland', 'Massachusetts', 'Michigan',
            'Minnesota', 'Mississippi', 'Missouri', 'Montana', 'Nebraska', 'Nevada', 'New Hampshire', 'New Jersey', 'New Mexico', 'New York',
            'North Carolina', 'North Dakota', 'Ohio', 'Oklahoma', 'Oregon', 'Pennsylvania', 'Rhode Island', 'South Carolina', 'South Dakota', 'Tennessee',
            'Texas', 'Utah', 'Vermont', 'Virginia', 'Washington', 'West Virginia', 'Wisconsin', 'Wyoming'],
        'payments' => ['card' => 'Card (payment link after we confirm)'],
        'tax_note' => 'Sales tax, if any, is added at confirmation.',
        'delivery' => 'Shipping across the US',
        'tagline' => 'Leather, bedding and towels',
    ],
];
const DEFAULT_COUNTRY = 'au';
// The store the bare domain (xomexo.com, www) serves itself. Australia, until
// au.xomexo.com exists; then set it to '' and turn the redirect in .htaccess
// back on (and AU_ON_BARE_DOMAIN in bin/build-pages.js off).
const BARE_DOMAIN_COUNTRY = 'au';

function active_countries(): array
{
    $on = array_filter(array_map('trim', explode(',', setting('countries_active') ?: DEFAULT_COUNTRY)));
    return array_values(array_intersect(array_keys(COUNTRIES), $on)) ?: [DEFAULT_COUNTRY];
}

// The country this request is for: the subdomain (au.xomexo.com); the bare
// domain's own store on the live site; on a dev machine ?country=xx
// (remembered in a cookie); else the default.
function current_country(): string
{
    static $cc = null;
    if ($cc !== null) return $cc;
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (preg_match('/^([a-z]{2})\.[a-z0-9-]+\.[a-z.]+$/', $host, $m) && isset(COUNTRIES[$m[1]])) return $cc = $m[1];
    if (cfg('production') && BARE_DOMAIN_COUNTRY !== '') return $cc = BARE_DOMAIN_COUNTRY;
    $q = strtolower(get('country'));
    if (isset(COUNTRIES[$q])) { setcookie('xo_country', $q, ['path' => '/', 'samesite' => 'Lax']); return $cc = $q; }
    $c = strtolower((string) ($_COOKIE['xo_country'] ?? ''));
    if (isset(COUNTRIES[$c])) return $cc = $c;
    return $cc = (string) (cfg('dev_country') ?: DEFAULT_COUNTRY);
}
function country(?string $code = null): array { return COUNTRIES[$code ?? current_country()] + ['code' => $code ?? current_country()]; }
function currency_for(string $cc): string { return COUNTRIES[$cc]['currency']; }

// "A$45.00" style, for emails and admin (the storefront formats in the browser)
function money(?int $minor, string $currency): string
{
    if ($minor === null) return '';
    $sym = ['AUD' => 'A$', 'INR' => '₹', 'USD' => 'US$'][$currency] ?? ($currency . ' ');
    $dec = $currency === 'INR' && $minor % 100 === 0 ? 0 : 2;
    return $sym . number_format($minor / 100, $dec);
}

// The public part of a country's settings, for the storefront script
function country_public(string $cc): array
{
    $c = COUNTRIES[$cc];
    return ['code' => $cc, 'name' => $c['name'], 'currency' => $c['currency'], 'locale' => $c['locale'], 'flavour' => $c['flavour'],
            'phone' => $c['phone'], 'postal' => $c['postal'], 'cityLabel' => $c['city_label'], 'stateLabel' => $c['state_label'], 'landmarkLabel' => $c['landmark_label'], 'taxLabel' => $c['tax_label'], 'symbol' => $c['symbol'],
            'states' => $c['states'], 'payments' => $c['payments'], 'taxNote' => $c['tax_note'], 'delivery' => $c['delivery'], 'tagline' => $c['tagline'],
            'active' => in_array($cc, active_countries(), true)];
}

// The storefront address of a country's store: https://in.xomexo.com/ from
// any xx.xomexo.com, or ?country=in on a dev machine.
function country_url(string $cc, string $path = '/'): string
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (preg_match('/^(?:[a-z]{2}\.|www\.)?([a-z0-9-]+\.[a-z.]+)$/', $host, $m) && !preg_match('/^(localhost|127\.|\d+\.)/', $m[1])) {
        return 'https://' . ($cc === BARE_DOMAIN_COUNTRY ? '' : $cc . '.') . $m[1] . $path;
    }
    return $path . (str_contains($path, '?') ? '&' : '?') . 'country=' . $cc;
}

// A phone number for display: +61 412 345 678
function phone_display(string $phone, string $cc): string
{
    $d = preg_replace('/\D/', '', $phone);
    if ($cc === 'au' && strlen($d) === 10) return '+61 ' . substr($d, 1, 3) . ' ' . substr($d, 4, 3) . ' ' . substr($d, 7);
    if ($cc === 'in' && strlen($d) === 10) return '+91 ' . substr($d, 0, 5) . ' ' . substr($d, 5);
    if ($cc === 'us' && strlen($d) === 10) return '+1 (' . substr($d, 0, 3) . ') ' . substr($d, 3, 3) . '-' . substr($d, 6);
    return $phone;
}
