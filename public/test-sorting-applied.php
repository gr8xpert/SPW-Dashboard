<?php
/**
 * Test if sorting is being applied
 */

ini_set('display_errors', 0);
header('Content-Type: application/json');

$domain = $_GET['domain'] ?? 'smartpropertywidget.com';

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$client = \App\Models\Client::where('domain', $domain)->first();

if (!$client) {
    echo json_encode(['error' => 'Client not found']);
    exit;
}

// Get raw CRM data
$crmResponse = \Illuminate\Support\Facades\Http::withoutVerifying()
    ->timeout(15)
    ->withHeaders(['access_token' => $client->api_key, 'Accept' => 'application/json'])
    ->get(rtrim($client->api_url, '/') . '/v1/property_types');

$crmItems = $crmResponse->json()['data'] ?? $crmResponse->json();

// Get House children from CRM (parent_id = 9)
$crmHouseChildren = [];
foreach ($crmItems as $item) {
    if ($item['parent_id'] === 9) {
        $crmHouseChildren[] = ['id' => (string)$item['id'], 'name' => $item['name']];
    }
}

// Get preferences
$prefs = \App\Models\ClientDisplayPreference::where('client_id', $client->id)
    ->where('item_type', 'property_type')
    ->whereIn('item_id', ['10', '11', '12', '13', '14'])
    ->orderBy('sort_order')
    ->get();

$expectedOrder = $prefs->pluck('item_id')->toArray();
$crmOrder = array_column($crmHouseChildren, 'id');

echo json_encode([
    'crm_house_children' => $crmHouseChildren,
    'crm_order' => $crmOrder,
    'expected_order_from_prefs' => $expectedOrder,
    'match' => $crmOrder === $expectedOrder,
], JSON_PRETTY_PRINT);
