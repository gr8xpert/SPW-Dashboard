<?php
/**
 * Debug: Full analytics data flow test
 * DELETE AFTER USE!
 */

if (($_GET['token'] ?? '') !== 'debug123') {
    die('Access denied');
}

require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel
$app = require_once __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

// Handle a fake request to bootstrap everything
$response = $kernel->handle(
    $request = Illuminate\Http\Request::capture()
);

echo "<pre style='font-size: 14px;'>";
echo "=== FULL ANALYTICS DATA FLOW DEBUG ===\n\n";

// Get the analytics service
$analyticsService = app(\App\Services\WidgetAnalyticsService::class);

// Test domain
$domain = 'smartpropertywidget.com';
$period = '30';

echo "Testing domain: {$domain}\n";
echo "Period: {$period} days\n\n";

// Call the service exactly like the controller does
echo "=== Step 1: Call analyticsService->getAllAnalytics() ===\n";
$data = $analyticsService->getAllAnalytics($domain, $period);

echo "API returned error: " . (isset($data['error']) ? 'YES - ' . $data['error'] : 'NO') . "\n\n";

// Check properties data
echo "=== Step 2: Check properties data ===\n";
$propertiesData = $data['properties'] ?? [];
echo "data['properties'] exists: " . (!empty($propertiesData) ? 'YES' : 'NO') . "\n";
echo "data['properties'] keys: " . implode(', ', array_keys($propertiesData)) . "\n";

$rawProperties = $propertiesData['properties'] ?? [];
echo "data['properties']['properties'] count: " . count($rawProperties) . "\n\n";

if (count($rawProperties) > 0) {
    echo "First 3 properties:\n";
    foreach (array_slice($rawProperties, 0, 3) as $i => $p) {
        echo "  [{$i}] ref={$p['property_ref']}, views={$p['views']}, location={$p['location']}\n";
    }

    if (count($rawProperties) > 10) {
        echo "\nProperties 10-12 (should appear in 'All' tab):\n";
        foreach (array_slice($rawProperties, 10, 3) as $i => $p) {
            $idx = $i + 10;
            echo "  [{$idx}] ref={$p['property_ref']}, views={$p['views']}, location={$p['location']}\n";
        }
    }

    echo "\nLast 3 properties:\n";
    foreach (array_slice($rawProperties, -3) as $i => $p) {
        echo "  ref={$p['property_ref']}, views={$p['views']}, location={$p['location']}\n";
    }
}

// Simulate exactly what controller does
echo "\n=== Step 3: Simulate controller logic ===\n";
$allProperties = $data['properties']['properties'] ?? [];
$topProperties = array_slice($allProperties, 0, 10);

echo "allProperties count: " . count($allProperties) . "\n";
echo "topProperties count: " . count($topProperties) . "\n";

// Check what Blade would receive
echo "\n=== Step 4: What Blade template receives ===\n";
echo "Using: \$allProperties ?? \$topProperties ?? []\n";
$bladeData = $allProperties ?? $topProperties ?? [];
echo "Blade would iterate over: " . count($bladeData) . " properties\n";

// Check expected row classes
echo "\n=== Step 5: Expected row classes ===\n";
$topCount = 0;
$allCount = 0;
foreach ($bladeData as $index => $property) {
    if ($index >= 10) {
        $allCount++;
    } else {
        $topCount++;
    }
}
echo "Rows with class 'top-property' (index < 10): {$topCount}\n";
echo "Rows with class 'd-none all-property' (index >= 10): {$allCount}\n";
echo "Total rows in HTML: " . ($topCount + $allCount) . "\n";

// If only 10, investigate API response
if (count($allProperties) <= 10) {
    echo "\n=== PROBLEM: Only " . count($allProperties) . " properties! ===\n";
    echo "Investigating API response...\n\n";

    // Check the raw API URL being called
    $apiUrl = config('services.widget_analytics.url', 'https://smartpropertywidget.com/spw/php/analytics-api.php');
    echo "Analytics API URL: {$apiUrl}\n";

    // Try direct API call
    $directUrl = $apiUrl . '?endpoint=properties&domain=' . urlencode($domain) . '&period=' . $period;
    echo "Direct API call: {$directUrl}\n\n";

    $ch = curl_init($directUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    echo "HTTP Status: {$httpCode}\n";
    if ($response) {
        $apiData = json_decode($response, true);
        if ($apiData) {
            echo "API response keys: " . implode(', ', array_keys($apiData)) . "\n";
            if (isset($apiData['properties'])) {
                echo "API properties count: " . count($apiData['properties']) . "\n";
            }
            if (isset($apiData['total'])) {
                echo "API total: " . $apiData['total'] . "\n";
            }
        } else {
            echo "Failed to parse JSON. Raw response (first 500 chars):\n";
            echo substr($response, 0, 500) . "\n";
        }
    }
}

// Show searches data for locations/types
echo "\n=== Step 6: Search insights data ===\n";
$searchData = $data['searches'] ?? [];
echo "data['searches'] exists: " . (!empty($searchData) ? 'YES' : 'NO') . "\n";

if (!empty($searchData)) {
    echo "top_locations count: " . count($searchData['top_locations'] ?? []) . "\n";
    echo "top_property_types count: " . count($searchData['top_property_types'] ?? []) . "\n";

    if (!empty($searchData['top_locations'])) {
        echo "\nTop 5 locations:\n";
        $i = 0;
        foreach ($searchData['top_locations'] as $name => $count) {
            echo "  - {$name}: {$count}\n";
            if (++$i >= 5) break;
        }
    }
}

echo "\n=== DELETE THIS FILE AFTER USE ===\n";
echo "</pre>";

$kernel->terminate($request, $response);
