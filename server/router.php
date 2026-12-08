<?php

declare(strict_types=1);

$rawPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$path = rawurldecode($rawPath);

if ($path === '/api' || str_starts_with($path, '/api/')) {
    require __DIR__ . '/public/index.php';
    return true;
}

$clientRoot = realpath(__DIR__ . '/../client');
if ($clientRoot === false) {
    http_response_code(500);
    echo 'Client directory not found';
    return true;
}

$relative = $path === '/' ? '/index.html' : $path;
$candidate = realpath($clientRoot . $relative);

if ($candidate === false || !str_starts_with($candidate, $clientRoot . DIRECTORY_SEPARATOR) || !is_file($candidate)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not Found';
    return true;
}

$mimeTypes = [
    'html' => 'text/html; charset=utf-8',
    'css' => 'text/css; charset=utf-8',
    'js' => 'application/javascript; charset=utf-8',
    'json' => 'application/json; charset=utf-8',
    'svg' => 'image/svg+xml',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif' => 'image/gif',
    'ico' => 'image/x-icon',
    'md' => 'text/markdown; charset=utf-8',
];

$ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
readfile($candidate);
return true;
