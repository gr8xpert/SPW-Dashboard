<?php
/**
 * Deploy script for Inquiries table migration
 * Run with: https://sm.smartpropertywidget.com/deploy-inquiries.php?token=YOUR_TOKEN
 * Delete this file after deployment!
 */

$SECRET_TOKEN = 'spw-deploy-2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    http_response_code(403);
    die('Access denied');
}

// Bootstrap Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

echo "<pre>";
echo "=== Deploy Inquiries Table ===\n\n";

// Check if table already exists
if (Schema::hasTable('inquiries')) {
    echo "Table 'inquiries' already exists.\n";
} else {
    echo "Running migration...\n";

    try {
        Artisan::call('migrate', [
            '--path' => 'database/migrations/2026_03_14_000001_create_inquiries_table.php',
            '--force' => true,
        ]);
        echo Artisan::output();
        echo "\nMigration completed successfully!\n";
    } catch (Exception $e) {
        echo "Error: " . $e->getMessage() . "\n";
    }
}

// Clear caches
echo "\nClearing caches...\n";
Artisan::call('config:clear');
echo Artisan::output();
Artisan::call('route:clear');
echo Artisan::output();

echo "\n=== Done ===\n";
echo "\nREMEMBER: Delete this file after deployment!\n";
echo "</pre>";
