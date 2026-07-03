<?php
/**
 * Find SP0531 in analytics data
 * DELETE AFTER USE!
 */

if (($_GET['token'] ?? '') !== 'debug123') {
    die('Access denied');
}

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo "<pre>";
echo "=== Finding SP0531 ===\n\n";

$analyticsService = app(\App\Services\WidgetAnalyticsService::class);
$domain = 'smartpropertywidget.com';

// Check all time periods
foreach (['7', '30', '90', 'all'] as $period) {
    echo "=== Period: {$period} ===\n";
    $data = $analyticsService->getAllAnalytics($domain, $period);

    $allProperties = $data['properties']['properties'] ?? [];
    echo "Total properties: " . count($allProperties) . "\n";

    // Search for SP0531
    $found = false;
    foreach ($allProperties as $prop) {
        $ref = strtoupper($prop['property_ref'] ?? '');
        if (strpos($ref, 'SP0531') !== false || strpos($ref, 'SP 0531') !== false) {
            echo "FOUND: " . json_encode($prop) . "\n";
            $found = true;
        }
    }

    if (!$found) {
        // Search for any property starting with SP
        $spProperties = array_filter($allProperties, fn($p) => stripos($p['property_ref'] ?? '', 'SP') === 0);
        echo "Properties starting with 'SP': " . count($spProperties) . "\n";
        foreach (array_slice($spProperties, 0, 5) as $p) {
            echo "  - {$p['property_ref']}: views={$p['views']}, pdfs={$p['pdf_downloads']}\n";
        }
    }
    echo "\n";
}

// Direct API call to check raw data
echo "=== Direct API Check ===\n";
$apiUrl = 'https://smartpropertywidget.com/spw/php/analytics-api.php';
$url = $apiUrl . '?endpoint=properties&domain=' . urlencode($domain) . '&period=all';
echo "URL: {$url}\n";

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$apiResponse = curl_exec($ch);
curl_close($ch);

$apiData = json_decode($apiResponse, true);
if ($apiData && isset($apiData['properties'])) {
    echo "API returned " . count($apiData['properties']) . " properties\n";

    // Search in API response
    foreach ($apiData['properties'] as $prop) {
        $ref = strtoupper($prop['property_ref'] ?? '');
        if (strpos($ref, 'SP') === 0) {
            echo "  - {$prop['property_ref']}: views={$prop['views']}, pdfs={$prop['pdf_downloads']}\n";
        }
    }
} else {
    echo "API Error or no properties\n";
}

echo "\nDELETE THIS FILE AFTER USE!\n";
echo "</pre>";
