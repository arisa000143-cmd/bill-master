<?php

declare(strict_types=1);

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Route API requests to API front controller
if (str_starts_with($uriPath, '/api/')) {
    require __DIR__ . '/api/index.php';
    exit;
}

// Serve uploaded files safely
if (str_starts_with($uriPath, '/uploads/')) {
    $safeRel = str_replace('..', '', $uriPath);
    $file = __DIR__ . '/../storage' . $safeRel;
    if (is_file($file)) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        header('Content-Type: ' . ($finfo->file($file) ?: 'application/octet-stream'));
        readfile($file);
        exit;
    }
    http_response_code(404);
    exit('Not found');
}

// Serve Web / PWA static files from ../../web
$webRoot = realpath(__DIR__ . '/../../web');
if ($webRoot !== false) {
    $target = $uriPath === '/' ? '/index.html' : $uriPath;
    $candidate = realpath($webRoot . $target);
    if ($candidate !== false && str_starts_with($candidate, $webRoot) && is_file($candidate)) {
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        $mimeMap = [
            'html' => 'text/html; charset=utf-8',
            'css' => 'text/css; charset=utf-8',
            'js' => 'application/javascript; charset=utf-8',
            'json' => 'application/json; charset=utf-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'ico' => 'image/x-icon',
            'webmanifest' => 'application/manifest+json',
        ];
        header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
        readfile($candidate);
        exit;
    }

    // SPA fallback to index.html
    $index = $webRoot . '/index.html';
    if (is_file($index)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($index);
        exit;
    }
}

http_response_code(200);
header('Content-Type: application/json');
echo json_encode(['app' => 'BILL MASTER', 'status' => 'API running']);
