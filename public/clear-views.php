<?php
/**
 * Clear Laravel View Cache
 * Access: /clear-views.php?token=clear2026
 * DELETE THIS FILE AFTER USE!
 */

if (($_GET['token'] ?? '') !== 'clear2026') {
    die('Access denied. Use ?token=clear2026');
}

header('Content-Type: text/plain');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "=== Clearing All Caches ===\n\n";

try {
    \Illuminate\Support\Facades\Artisan::call('view:clear');
    echo "View cache cleared\n";

    \Illuminate\Support\Facades\Artisan::call('config:clear');
    echo "Config cache cleared\n";

    \Illuminate\Support\Facades\Artisan::call('cache:clear');
    echo "Application cache cleared\n";

    // Also clear compiled views manually
    $viewPath = storage_path('framework/views');
    $files = glob($viewPath . '/*.php');
    $count = count($files);
    foreach ($files as $file) {
        @unlink($file);
    }
    echo "Removed $count compiled view files\n";

    echo "\n=== All caches cleared! ===\n";
    echo "\nNow hard refresh your browser (Ctrl+Shift+R) and check the dashboard.\n";
    echo "\nDELETE THIS FILE NOW!\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
