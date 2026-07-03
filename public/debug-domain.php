<?php
/**
 * Debug domain mismatch for analytics
 * Delete after use!
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "<pre>";
echo "=== Analytics Domain Debug ===\n\n";

// Get all clients with their domains
$clients = \App\Models\Client::select('id', 'company_name', 'domain')->get();

echo "Clients in database:\n";
foreach ($clients as $client) {
    echo "  ID: {$client->id} | Name: {$client->company_name} | Domain: {$client->domain}\n";
}

echo "\n";
echo "Analytics URL: " . config('smartmailer.widget_analytics_url') . "\n\n";

// Test fetching analytics for first client
$firstClient = $clients->first();
if ($firstClient && $firstClient->domain) {
    echo "Testing analytics for: {$firstClient->domain}\n";

    $service = app(\App\Services\WidgetAnalyticsService::class);
    $data = $service->getAllAnalytics($firstClient->domain, '30');

    echo "API Error: " . ($data['error'] ? 'Yes' : 'No') . "\n";
    echo "Summary stats: " . json_encode($data['summary']['stats'] ?? []) . "\n";

    echo "\n--- Top Locations (raw) ---\n";
    echo json_encode($data['searches']['top_locations'] ?? [], JSON_PRETTY_PRINT) . "\n";

    echo "\n--- Top Property Types (raw) ---\n";
    echo json_encode($data['searches']['top_property_types'] ?? [], JSON_PRETTY_PRINT) . "\n";

    echo "\n--- First 3 Properties (with location) ---\n";
    $props = array_slice($data['properties']['properties'] ?? [], 0, 3);
    foreach ($props as $p) {
        echo "  Ref: {$p['property_ref']} | Location: " . ($p['location'] ?: 'EMPTY') . " | Type: " . ($p['property_type'] ?: 'EMPTY') . "\n";
    }
}

echo "\n=== Delete this file after debugging! ===\n";
echo "</pre>";
