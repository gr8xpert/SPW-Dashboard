<?php
/**
 * Deploy: Add Location Hierarchy Types to Clients
 * Access: /deploy-location-hierarchy.php?token=loc2026
 *
 * Adds location_parent_type and location_child_type columns to clients table.
 * These allow dashboard admins to configure which location types to use
 * as parent/child in cascading location dropdowns.
 */

$SECRET_TOKEN = 'loc2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=loc2026');
}

header('Content-Type: text/plain');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "=== Deploy Location Hierarchy Types ===\n\n";

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

// Check if columns already exist
if (Schema::hasColumn('clients', 'location_parent_type')) {
    echo "Column 'location_parent_type' already exists. Skipping migration.\n";
} else {
    Schema::table('clients', function (Blueprint $table) {
        // Find the position after custom_feature_grouping_enabled
        $table->string('location_parent_type', 50)->default('municipality')->after('custom_feature_grouping_enabled');
        $table->string('location_child_type', 50)->default('city')->after('location_parent_type');
    });
    echo "Added columns: location_parent_type, location_child_type\n";
}

echo "\n=== Done ===\n";

// Show current schema
echo "\nClients table columns related to location:\n";
$columns = Schema::getColumnListing('clients');
foreach ($columns as $col) {
    if (str_contains($col, 'location') || str_contains($col, 'grouping')) {
        echo "  - {$col}\n";
    }
}

echo "\nYou can now configure location hierarchy types in the Widget Client edit form.\n";
echo "Default: Parent = municipality, Child = city\n";
