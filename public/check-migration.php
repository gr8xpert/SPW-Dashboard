<?php
/**
 * Check if location hierarchy migration ran
 * Access: /check-migration.php?token=check2026
 */

if ($_GET['token'] !== 'check2026') die('Access denied');

header('Content-Type: text/plain');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

echo "=== Checking Migration Status ===\n\n";

// Check if columns exist
$hasParent = Schema::hasColumn('clients', 'location_parent_type');
$hasChild = Schema::hasColumn('clients', 'location_child_type');

echo "Column 'location_parent_type': " . ($hasParent ? "EXISTS" : "MISSING") . "\n";
echo "Column 'location_child_type': " . ($hasChild ? "EXISTS" : "MISSING") . "\n";

if (!$hasParent || !$hasChild) {
    echo "\n*** MIGRATION NOT RUN! ***\n";
    echo "Visit: /deploy-location-hierarchy.php?token=loc2026\n";
} else {
    echo "\n=== Migration OK ===\n";

    // Check a sample client
    $client = DB::table('clients')->first();
    if ($client) {
        echo "\nSample client values:\n";
        echo "  location_parent_type: " . ($client->location_parent_type ?? 'NULL') . "\n";
        echo "  location_child_type: " . ($client->location_child_type ?? 'NULL') . "\n";
        echo "  owner_email: " . ($client->owner_email ?? 'NULL') . "\n";
    }
}

echo "\n=== Owner Email Check ===\n";
$clientsWithEmail = DB::table('clients')->whereNotNull('owner_email')->where('owner_email', '!=', '')->count();
echo "Clients with owner_email set: {$clientsWithEmail}\n";
