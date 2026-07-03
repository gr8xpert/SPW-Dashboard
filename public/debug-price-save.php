<?php
/**
 * Debug price ranges saving
 * Access: /debug-price-save.php?client_id=5
 */

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

header('Content-Type: application/json');

$clientId = $_GET['client_id'] ?? null;

if (!$clientId) {
    echo json_encode(['error' => 'Provide ?client_id=X']);
    exit;
}

$client = \App\Models\Client::find($clientId);

if (!$client) {
    echo json_encode(['error' => 'Client not found']);
    exit;
}

echo json_encode([
    'client_id' => $client->id,
    'company_name' => $client->company_name,
    'widget_config' => $client->widget_config,
    'has_price_ranges' => isset($client->widget_config['priceRanges']),
    'price_ranges' => $client->widget_config['priceRanges'] ?? null,
], JSON_PRETTY_PRINT);
