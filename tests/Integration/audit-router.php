<?php

use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;

$base = dirname(__DIR__, 2);
$public = realpath($base.'/public');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (str_starts_with($path, '/storage/')) {
    $root = realpath(getenv('LARAVEL_STORAGE_PATH').'/app/public');
    $file = $root ? realpath($root.'/'.substr($path, 9)) : false;
    if ($file && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file)) {
        header('Content-Type: '.mime_content_type($file));
        readfile($file);
    } else {
        http_response_code(404);
    }

    return;
}
$static = realpath($public.$path);
if ($path !== '/' && $static && str_starts_with($static, $public.DIRECTORY_SEPARATOR) && is_file($static)) {
    return false;
}
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->afterResolving(Vite::class, function ($vite) use ($app): void {
    $vite->useHotFile($app->storagePath('no-live-vite-hot-file'));
});
$app->handleRequest(Request::capture());
