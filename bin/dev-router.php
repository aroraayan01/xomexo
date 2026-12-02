<?php
/* Local preview with PHP's built-in server (it ignores .htaccess):
     php -S 127.0.0.1:8140 bin/dev-router.php
   Mirrors what .htaccess does on the server: blocks app/ and bin/, maps
   /admin/ and /seller/ to index.php, and /products to products.html.
   Country stores: add ?country=in (or us) once; it is remembered in a cookie,
   and pages come from c/in/ the way in.xomexo.com gets them. ?country=au goes back. */
$root = realpath(__DIR__ . '/..');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');

if (preg_match('#^/(app|bin)(/|$)#', $path) || preg_match('#\.(sqlite|sql|md|json)$#', $path)) { http_response_code(403); exit('Forbidden'); }
if (preg_match('#^/uploads/.*\.php#i', $path)) { http_response_code(403); exit('Forbidden'); }

// the server-built pages, as .htaccess routes them
$routes = ['#^/product/([a-z0-9-]+)/?$#' => ['product.php', 'slug'], '#^/product\.html$#' => ['product.php', null],
           '#^/category/([a-z0-9-]+)/?$#' => ['shop.php', 'c'], '#^/products(\.html)?$#' => ['shop.php', null],
           '#^/sitemap\.xml$#' => ['sitemap.php', null], '#^/robots\.txt$#' => ['robots.php', null]];
foreach ($routes as $re => [$script, $param]) {
    if (preg_match($re, $path, $m)) {
        if ($param) $_GET[$param] = $m[1];
        chdir($root);
        require $root . '/' . $script;
        return true;
    }
}

$file = $root . $path;
$mapped = false;
if (is_dir($file)) {
    foreach (['index.html', 'index.php'] as $idx) if (is_file(rtrim($file, '/') . '/' . $idx)) { $file = rtrim($file, '/') . '/' . $idx; $mapped = true; break; }
}
if (!is_file($file) && is_file($file . '.html')) { $file .= '.html'; $mapped = true; }
$cc = strtolower((string) ($_GET['country'] ?? $_COOKIE['xo_country'] ?? 'au'));
if (isset($_GET['country']) && preg_match('/^[a-z]{2}$/', $cc)) setcookie('xo_country', $cc, ['path' => '/', 'samesite' => 'Lax']);
// a storefront page at the site root (index.html, products.html ...) goes through
// c/page.php, which picks this store's version and dresses it for the season, as .htaccess does
if ((dirname($file) === $root && str_ends_with($file, '.html')) || (!is_file($file) && preg_match('#^/[a-z0-9-]*(\.html)?$#', $path))) {
    $_GET['xo_page'] = is_file($file) ? basename($file) : '404.html';
    chdir($root . '/c');
    require $root . '/c/page.php';
    return true;
}
if (!is_file($file)) { http_response_code(404); exit('Not found'); }

if (str_ends_with($file, '.php')) {
    $_SERVER['SCRIPT_FILENAME'] = $file;
    $_SERVER['SCRIPT_NAME'] = substr($file, strlen($root));
    chdir(dirname($file));
    require $file;
    return true;
}
if ($mapped && str_ends_with($file, '.html')) { // mapped (directory index or .html): send it ourselves
    header('Content-Type: text/html; charset=utf-8');
    readfile($file);
    return true;
}
return false; // let the built-in server send the static file
