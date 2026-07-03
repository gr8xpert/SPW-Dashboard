<?php
/**
 * Debug script to test LocationGroupingService exactly like the admin page
 * Usage: debug-location-service.php?token=YOUR_SECRET&client_id=X
 */

$SECRET_TOKEN = 'spw2026debug';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied');
}

// Increase limits for this test
set_time_limit(120);
ini_set('max_execution_time', 120);

echo "<pre>";
echo "=== LocationGroupingService Debug ===\n\n";

echo "PHP max_execution_time: " . ini_get('max_execution_time') . " seconds\n";
echo "PHP memory_limit: " . ini_get('memory_limit') . "\n\n";

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($request = Illuminate\Http\Request::capture());

use App\Models\Client;
use App\Services\LocationGroupingService;
use App\Services\WidgetSubscriptionService;

$clientId = $_GET['client_id'] ?? null;

if (!$clientId) {
    echo "Available Clients:\n";
    $clients = Client::select('id', 'name', 'domain')->get();
    foreach ($clients as $c) {
        echo "  ?token={$SECRET_TOKEN}&client_id={$c->id} → {$c->name} ({$c->domain})\n";
    }
    exit;
}

$client = Client::find($clientId);
if (!$client) {
    die("Client not found");
}

echo "Client: {$client->name} ({$client->domain})\n";
echo "API URL: {$client->api_url}\n";
echo "API Key: " . ($client->api_key ? substr($client->api_key, 0, 20) . '...' : 'NOT SET') . "\n\n";

// Check the actual service file
$serviceFile = __DIR__ . '/../app/Services/LocationGroupingService.php';
$serviceContent = file_get_contents($serviceFile);

echo "=== Checking Service File ===\n";
if (strpos($serviceContent, '->timeout(60)') !== false) {
    echo "✓ timeout(60) found in service file\n";
} elseif (strpos($serviceContent, '->timeout(15)') !== false) {
    echo "✗ OLD timeout(15) still in service file - FILE NOT DEPLOYED!\n";
} else {
    echo "? Could not find timeout setting\n";
}

if (strpos($serviceContent, 'feedLocationCache') !== false) {
    echo "✓ feedLocationCache (request caching) found\n";
} else {
    echo "✗ feedLocationCache NOT found - FILE NOT DEPLOYED!\n";
}
echo "\n";

// Instantiate service
$subscriptionService = app(WidgetSubscriptionService::class);
$service = new LocationGroupingService($subscriptionService);

echo "=== Testing fetchFeedLocations() ===\n";
$startTime = microtime(true);

try {
    $result = $service->fetchFeedLocations($client);
    $elapsed = round(microtime(true) - $startTime, 2);

    if ($result === null) {
        echo "RESULT: null (API failed or no credentials)\n";
    } else {
        $count = count($result);
        echo "RESULT: {$count} locations in {$elapsed} seconds\n";
    }
} catch (Exception $e) {
    $elapsed = round(microtime(true) - $startTime, 2);
    echo "EXCEPTION after {$elapsed}s: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
}

echo "\n=== Testing getLocationsForAdmin() ===\n";
$startTime = microtime(true);

try {
    $result = $service->getLocationsForAdmin($client);
    $elapsed = round(microtime(true) - $startTime, 2);

    $count = count($result);
    echo "RESULT: {$count} locations in {$elapsed} seconds\n";

    if ($count > 0) {
        echo "\nFirst 2 locations:\n";
        print_r(array_slice($result, 0, 2));
    }
} catch (Exception $e) {
    $elapsed = round(microtime(true) - $startTime, 2);
    echo "EXCEPTION after {$elapsed}s: " . $e->getMessage() . "\n";
}

echo "\n=== Testing getUnmappedLocations() (should use cache) ===\n";
$startTime = microtime(true);

try {
    $result = $service->getUnmappedLocations($client);
    $elapsed = round(microtime(true) - $startTime, 2);

    $count = count($result);
    echo "RESULT: {$count} unmapped locations in {$elapsed} seconds\n";
    echo "(Should be nearly instant if caching works)\n";
} catch (Exception $e) {
    $elapsed = round(microtime(true) - $startTime, 2);
    echo "EXCEPTION after {$elapsed}s: " . $e->getMessage() . "\n";
}

echo "\n=== Done ===\n";
echo "</pre>";
