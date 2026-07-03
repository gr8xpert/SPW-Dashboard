<?php
/**
 * Deploy PDF Analytics Migration
 * Adds pdf_download to widget_analytics event_type enum
 *
 * Usage: https://yourdomain.com/deploy-pdf-analytics.php?token=YOUR_SECRET_TOKEN
 * DELETE THIS FILE AFTER RUNNING
 */

// Security token - change this before uploading
$SECRET_TOKEN = 'spw_deploy_2026_pdf';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    http_response_code(403);
    die('Access denied. Invalid token.');
}

// Load Laravel
require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

echo "<pre>";
echo "=== PDF Analytics Migration ===\n\n";

try {
    // Check if table exists
    if (!Schema::hasTable('widget_analytics')) {
        echo "ERROR: widget_analytics table does not exist.\n";
        exit(1);
    }

    // Check current enum values
    $currentEnum = DB::select("SHOW COLUMNS FROM widget_analytics WHERE Field = 'event_type'");
    echo "Current event_type column:\n";
    print_r($currentEnum);
    echo "\n";

    // Check if pdf_download already exists
    if ($currentEnum && strpos($currentEnum[0]->Type, 'pdf_download') !== false) {
        echo "SUCCESS: pdf_download already exists in enum. No changes needed.\n";
    } else {
        // Add pdf_download to enum
        echo "Adding pdf_download to event_type enum...\n";

        DB::statement("ALTER TABLE widget_analytics MODIFY COLUMN event_type ENUM('search', 'property_view', 'card_click', 'wishlist_add', 'inquiry', 'share', 'pdf_download')");

        echo "SUCCESS: pdf_download added to event_type enum.\n";
    }

    // Verify the change
    $newEnum = DB::select("SHOW COLUMNS FROM widget_analytics WHERE Field = 'event_type'");
    echo "\nUpdated event_type column:\n";
    print_r($newEnum);

    echo "\n=== Migration Complete ===\n";
    echo "\n⚠️  DELETE THIS FILE NOW for security!\n";

} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo "\nStack trace:\n" . $e->getTraceAsString() . "\n";
}

echo "</pre>";
