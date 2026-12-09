<?php
declare(strict_types=1);

$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH) ?: '/';

// Block direct HTTP access to private files and folders
if (preg_match('#^/(\.env|\.env\.example|\.htaccess|storage|lib|sync\.php|router\.php|README\.md)(/|$)#i', $path)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden';
    exit;
}

$fullPath = __DIR__ . $path;
if ($path !== '/' && is_file($fullPath) && !str_ends_with(strtolower($path), '.php')) {
    return false;
}

if ($path === '/api/products' || $path === '/api/products.php') {
    require __DIR__ . '/api/products.php';
    exit;
}

if ($path === '/api/sync' || $path === '/api/sync.php') {
    require __DIR__ . '/api/sync.php';
    exit;
}

if ($path === '/api/order' || $path === '/api/order.php') {
    require __DIR__ . '/api/order.php';
    exit;
}

if ($path === '/api/enquiry' || $path === '/api/enquiry.php') {
    require __DIR__ . '/api/enquiry.php';
    exit;
}

if ($path === '/' || $path === '/index.php') {
    require __DIR__ . '/index.php';
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo '404 Not Found';
