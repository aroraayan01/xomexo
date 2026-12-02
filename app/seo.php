<?php
/* Server-rendered pages for search engines and link previews.
   Product pages (/product/<slug>) and category pages (/category/<id>,
   /products.html) start from the built page for this country and fill in the
   title, description, canonical address, social card, structured data and the
   content itself, so it is all in the HTML before any script runs. main.js
   then takes over, exactly as on every other page. */

require_once __DIR__ . '/catalog.php';

// https://au.xomexo.com (or the dev site address)
function store_base(?string $cc = null): string
{
    $u = country_url($cc ?? current_country());
    return str_starts_with($u, 'http') ? rtrim($u, '/') : rtrim((string) cfg('site_url'), '/');
}

// A store that is not open shows its "Coming soon" page (admins can look around)
function store_gate(string $cc): void
{
    if (in_array($cc, active_countries(), true) || current_user()) return;
    $soon = XO_ROOT . '/c/' . $cc . '/coming-soon.html';
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-store');
    readfile(is_file($soon) ? $soon : XO_ROOT . '/404.html');
    exit;
}

// The built page for this country (Australia's at the root, the others in c/)
function store_template(string $file, string $cc): string
{
    return (string) file_get_contents($cc === DEFAULT_COUNTRY ? XO_ROOT . '/' . $file : XO_ROOT . '/c/' . $cc . '/' . $file);
}

// "$45", "$38.25", "₹2,799": as the storefront shows prices
function shop_money(int $minor, string $currency): string
{
    $sym = ['AUD' => '$', 'USD' => '$', 'INR' => '₹'][$currency] ?? $currency . ' ';
    return $sym . number_format($minor / 100, $minor % 100 === 0 ? 0 : 2);
}

function redirect_permanent(string $url): never
{
    header('Location: ' . $url, true, 301);
    exit;
}

/* Fills a built page. $o: title, description, canonical (absolute URL),
   image (absolute URL), type (og:type), noindex (bool), jsonld (list of
   arrays), replace (list of [regex, literal text or fn(match)] for the body). */
function render_page(string $html, array $o): string
{
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG;
    $sub = function (string $re, string $to) use (&$html) { $html = preg_replace($re, str_replace(['\\', '$'], ['\\\\', '\\$'], $to), $html, 1); };
    if (isset($o['title'])) $sub('#<title>.*?</title>#s', '<title>' . h($o['title']) . '</title>');
    if (isset($o['description'])) {
        $sub('#<meta name="description" content="[^"]*">#', '<meta name="description" content="' . h($o['description']) . '">');
        $sub('#<meta property="og:description" content="[^"]*">#', '<meta property="og:description" content="' . h($o['description']) . '">');
    }
    if (isset($o['title'])) $sub('#<meta property="og:title" content="[^"]*">#', '<meta property="og:title" content="' . h($o['title']) . '">');
    if (!empty($o['noindex'])) {
        $sub('#<link rel="canonical" href="[^"]*">#', '<meta name="robots" content="noindex, follow">');
    } elseif (isset($o['canonical'])) {
        $sub('#<link rel="canonical" href="[^"]*">#', '<link rel="canonical" href="' . h($o['canonical']) . '">');
    }
    if (isset($o['canonical'])) $sub('#<meta property="og:url" content="[^"]*">#', '<meta property="og:url" content="' . h($o['canonical']) . '">');
    if (isset($o['image'])) $sub('#<meta property="og:image" content="[^"]*">#', '<meta property="og:image" content="' . h($o['image']) . '">');
    if (isset($o['type'])) $sub('#<meta property="og:type" content="[^"]*">#', '<meta property="og:type" content="' . h($o['type']) . '">');
    $ld = '';
    foreach ($o['jsonld'] ?? [] as $j) $ld .= '<script type="application/ld+json">' . json_encode($j, $flags) . "</script>\n";
    if ($ld !== '') $html = str_replace('</head>', $ld . '</head>', $html);
    $html = dress_for_season($html, current_country());
    foreach ($o['replace'] ?? [] as [$re, $to]) {   // $to: literal text, or a function of the match
        if ($to instanceof Closure) $html = preg_replace_callback($re, $to, $html, 1); else $sub($re, $to);
    }
    return $html;
}

function breadcrumbs_ld(array $trail): array   // [[name, url], ...]
{
    return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => array_map(fn($t, $i) =>
        ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $t[0], 'item' => $t[1]], $trail, array_keys($trail))];
}

// A product card, as main.js draws it (main.js redraws the grid once it runs)
function card_html(array $p, string $currency): string
{
    $href = '/product/' . rawurlencode($p['id']);
    return '<article class="card"><a class="card-media" href="' . h($href) . '"><img src="/' . h($p['img']) . '" alt="' . h($p['name']) . '" loading="lazy" style="object-position:' . h($p['imgPos']) . '"></a>' .
        '<div class="card-body"><h3 class="card-name"><a href="' . h($href) . '">' . h($p['name']) . '</a></h3>' .
        '<span class="card-spec">' . h($p['details'][0][1] ?? '') . '</span>' .
        '<span class="card-price">' . ($p['prices'] ? '<span class="from">From</span> ' : '') . '<span class="price"><b>' . h(shop_money($p['price'], $currency)) . '</b></span></span></div></article>';
}

/* Today's festival or season, applied on the server so the page arrives
   already dressed: the colours, the notice at the top and, on the homepage,
   the banner photo, headline and links. Without this the plain page showed
   for a moment before main.js switched it. main.js still applies previews
   (?season=, ?season-date=). */
function dress_for_season(string $html, string $cc): string
{
    $s = season_out(season_for(null, $cc));
    if (!$s) return $html;
    $html = preg_replace_callback('#<html ([^>]*)>#', fn($m) => '<html ' . $m[1] . ' data-season="' . h($s['type'] ?: $s['slug']) . '" data-season-mode="' . h($s['mode']) . '">', $html, 1);
    if ($s['announce'] !== '') $html = preg_replace_callback('#<span data-season-announce>[^<]*</span>#', fn() => '<span data-season-announce>' . h($s['announce']) . '</span>', $html, 1);
    if (str_contains($html, 'data-season-hero')) {
        [, $products] = catalog($cc);
        $live = array_intersect($s['products'], array_column($products, 'id'));
        $href = fn($u) => $u === '#festive' && !$live ? '/products.html' : ($u[0] === '#' || $u[0] === '/' || str_starts_with($u, 'http') ? $u : '/' . $u);
        $links = implode('', array_map(fn($l) => '<a href="' . h($href($l[1])) . '">' . h($l[0]) . '</a>', $s['links']));
        $html = preg_replace_callback('#<img src="[^"]*" alt="[^"]*" data-season-img#', fn() => '<img src="/' . h($s['image']) . '" alt="' . h($s['name']) . '" style="object-position:50% 50%" data-season-img', $html, 1);
        $html = preg_replace_callback('#<h1 data-season-headline>[^<]*</h1>#', fn() => '<h1 data-season-headline>' . h($s['headline'] ?: $s['name']) . '</h1>', $html, 1);
        if ($links !== '') $html = preg_replace_callback('#<p class="hero-links" data-season-links>.*?</p>#s', fn() => '<p class="hero-links" data-season-links>' . $links . '</p>', $html, 1);
    }
    return $html;
}

// A short, plain introduction for each category page
function category_intro(string $cat, string $cc): string
{
    $where = ['au' => 'delivered Australia-wide', 'in' => 'delivered across India', 'us' => 'shipped across the US'][$cc] ?? '';
    return [
        'leather' => 'Bags, wallets, belts and small leather goods in full-grain leather, and a few leather pieces for the home. Every piece is checked by hand before it ships, ' . $where . '.',
        'duvet-covers' => 'Duvet cover sets in French linen, washed cotton and cotton percale, each with two matching pillowcases, in Queen, King and Super King. Checked by hand, ' . $where . '.',
        'towels' => 'Bath towels, hand towels, face washers and beach towels in cotton terry, waffle and Turkish flat weave. Checked by hand, ' . $where . '.',
    ][$cat] ?? 'Checked by hand before it ships, ' . $where . '.';
}
