<?php
/* Preview a festival on the storefront without waiting for its dates:
     /?season=diwali-2027        (by slug)
     /?season-date=2027-10-25    (whatever would show on that day)
   The homepage script asks this endpoint, then dresses the page with it. */
require __DIR__ . '/../app/bootstrap.php';

$slug = get('slug');
$date = get('date');
if ($slug !== '') $f = q1('SELECT * FROM festivals WHERE slug = ?', [$slug]);
elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $f = season_for($date);
else json_out(['error' => 'Give a slug or a date.'], 400);
header('Cache-Control: no-store');
json_out(['season' => season_out($f ?: null)]);
