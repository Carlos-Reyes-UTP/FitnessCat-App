<?php

/**
 * Router para `php artisan serve`.
 *
 * Igual que el router por defecto de Laravel, pero sirve los archivos estáticos
 * de public/ con cabeceras de caché (ETag, Last-Modified y Cache-Control).
 * Los assets de Vite (/build/*) tienen hash en el nombre, así que son inmutables.
 * Así el navegador no vuelve a descargar CSS, JS ni fuentes en cada navegación
 * y no se producen saltos de layout al cambiar de página.
 */

$publicPath = getcwd();

$uri = urldecode(
    parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? ''
);

$archivo = $uri !== '/' ? realpath($publicPath.$uri) : false;
$publicReal = realpath($publicPath);

if (
    $archivo !== false &&
    is_file($archivo) &&
    str_starts_with($archivo, $publicReal.DIRECTORY_SEPARATOR)
) {
    $extension = strtolower(pathinfo($archivo, PATHINFO_EXTENSION));

    $mimes = [
        'css' => 'text/css; charset=UTF-8',
        'js' => 'text/javascript; charset=UTF-8',
        'mjs' => 'text/javascript; charset=UTF-8',
        'json' => 'application/json',
        'map' => 'application/json',
        'woff2' => 'font/woff2',
        'woff' => 'font/woff',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'ico' => 'image/x-icon',
        'webmanifest' => 'application/manifest+json',
        'txt' => 'text/plain; charset=UTF-8',
        'xml' => 'application/xml',
        'html' => 'text/html; charset=UTF-8',
        'htm' => 'text/html; charset=UTF-8',
        'pdf' => 'application/pdf',
    ];

    if (isset($mimes[$extension])) {
        $mime = $mimes[$extension];
    } else {
        $mime = function_exists('mime_content_type')
            ? (mime_content_type($archivo) ?: 'application/octet-stream')
            : 'application/octet-stream';
    }

    $mtime = filemtime($archivo);
    $tamano = filesize($archivo);
    $etag = '"'.md5($mtime.'|'.$tamano).'"';
    $cacheControl = str_starts_with($uri, '/build/')
        ? 'public, max-age=31536000, immutable'
        : 'public, max-age=3600';

    header('Content-Type: '.$mime);
    header('Cache-Control: '.$cacheControl);
    header('ETag: '.$etag);
    header('Last-Modified: '.gmdate('D, d M Y H:i:s', $mtime).' GMT');

    $ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? '';
    $ifModifiedSince = $_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '';

    $sinCambios = trim($ifNoneMatch) === $etag
        || ($ifModifiedSince !== '' && strtotime($ifModifiedSince) >= $mtime);

    if ($sinCambios) {
        http_response_code(304);
        return true;
    }

    header('Content-Length: '.$tamano);

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        readfile($archivo);
    }

    return true;
}

require_once $publicPath.'/index.php';
