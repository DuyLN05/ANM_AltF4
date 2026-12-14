<?php
declare(strict_types=1);
// Optional PHP development server: php -S 127.0.0.1:8080 server-router.php
// XAMPP/Apache uses .htaccess instead. Do not serve the directory with php -S alone.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit;
}
$path = rawurldecode((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/'));
if ($path === '/' || $path === '/index.php') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    require __DIR__ . '/index.php';
    return true;
}
$file = realpath(__DIR__ . $path);
$assetRoot = realpath(__DIR__ . '/assets');
if (str_starts_with($path, '/assets/') && $file && $assetRoot
    && str_starts_with($file, $assetRoot . DIRECTORY_SEPARATOR) && is_file($file)
    && preg_match('/\.(?:css|js|svg|png|webp|jpg|ico)$/i', $file)) {
    return false;
}
http_response_code(404);
header('X-Content-Type-Options: nosniff');
echo 'Không tìm thấy trang.';
return true;
