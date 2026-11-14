<?php

// 1. Force production environment defaults when running on Vercel Serverless
$_ENV['APP_ENV'] = $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'production';

// 2. Redirect Laravel storage & caches to Vercel's writable /tmp directory
$storagePath = '/tmp/storage';
$_ENV['APP_STORAGE'] = $storagePath;
$_ENV['VIEW_COMPILED_PATH'] = $storagePath . '/framework/views';
$_ENV['APP_CONFIG_CACHE'] = $storagePath . '/framework/config.php';
$_ENV['APP_ROUTES_CACHE'] = $storagePath . '/framework/routes.php';
$_ENV['APP_SERVICES_CACHE'] = $storagePath . '/framework/services.php';
$_ENV['APP_PACKAGES_CACHE'] = $storagePath . '/framework/packages.php';

// 3. Ensure required temporary directories exist inside /tmp
$dirs = [
    $storagePath . '/framework/views',
    $storagePath . '/framework/sessions',
    $storagePath . '/framework/cache/data',
    $storagePath . '/logs',
];

foreach ($dirs as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

require __DIR__ . '/../public/index.php';
