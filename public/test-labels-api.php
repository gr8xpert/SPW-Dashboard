<?php
/**
 * Test labels API response
 * Access: /test-labels-api.php?domain=example.com
 */

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

header('Content-Type: application/json');

$domain = $_GET['domain'] ?? null;

if (!$domain) {
    echo json_encode(['error' => 'Provide ?domain=example.com']);
    exit;
}

$client = \App\Models\Client::where('domain', $domain)->first();

if (!$client) {
    echo json_encode(['error' => 'Client not found for domain: ' . $domain]);
    exit;
}

$widgetConfig = $client->widget_config ?? [];
$priceRanges = $widgetConfig['priceRanges'] ?? null;

echo json_encode([
    'domain' => $domain,
    'client_id' => $client->id,
    'has_price_ranges' => $priceRanges !== null,
    'price_ranges' => $priceRanges,
], JSON_PRETTY_PRINT);
