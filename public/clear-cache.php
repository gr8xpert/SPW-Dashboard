<?php
/**
 * Clear Laravel Cache
 * Access: /clear-cache.php?token=clear2026
 * DELETE THIS FILE AFTER USE!
 */

$SECRET_TOKEN = 'clear2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=clear2026');
}

header('Content-Type: text/plain');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "=== Clearing Laravel Cache ===\n\n";

try {
    \Illuminate\Support\Facades\Artisan::call('config:clear');
    echo "Config cache cleared\n";

    \Illuminate\Support\Facades\Artisan::call('route:clear');
    echo "Route cache cleared\n";

    \Illuminate\Support\Facades\Artisan::call('view:clear');
    echo "View cache cleared\n";

    \Illuminate\Support\Facades\Artisan::call('cache:clear');
    echo "Application cache cleared\n";

    echo "\n=== All caches cleared successfully! ===\n";
    echo "\nIMPORTANT: Delete this file (clear-cache.php) now!\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
