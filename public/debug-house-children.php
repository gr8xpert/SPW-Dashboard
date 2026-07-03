<?php
/**
 * Debug House Children Order
 */

header('Content-Type: application/json');

$domain = $_GET['domain'] ?? 'smartpropertywidget.com';

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

use App\Models\Client;
use App\Models\ClientDisplayPreference;
use Illuminate\Support\Facades\Http;

$client = Client::where('domain', $domain)->first();

// Fetch from CRM
$response = Http::withoutVerifying()
    ->timeout(15)
    ->withHeaders(['access_token' => $client->api_key, 'Accept' => 'application/json'])
    ->get(rtrim($client->api_url, '/') . '/v1/property_types');

$items = $response->json()['data'] ?? $response->json();

// Get preferences
$prefs = ClientDisplayPreference::where('client_id', $client->id)
    ->where('item_type', 'property_type')
    ->get()
    ->keyBy('item_id');

// Find House (id 9) children
$houseChildren = [];
foreach ($items as $item) {
    if ($item['parent_id'] === 9 || $item['parent_id'] === '9') {
        $id = (string) $item['id'];
        $pref = $prefs->get($id);
        $houseChildren[] = [
            'id' => $id,
            'name' => $item['name'],
            'sort_order_in_db' => $pref ? $pref->sort_order : 'NO_PREF',
        ];
    }
}

// Sort by sort_order (as the API should do)
$sorted = $houseChildren;
usort($sorted, function($a, $b) {
    $orderA = is_numeric($a['sort_order_in_db']) ? $a['sort_order_in_db'] : 9999;
    $orderB = is_numeric($b['sort_order_in_db']) ? $b['sort_order_in_db'] : 9999;
    return $orderA <=> $orderB;
});

echo json_encode([
    'parent' => 'House (id: 9)',
    'children_from_crm_order' => $houseChildren,
    'children_after_sort_order' => $sorted,
    'note' => 'If "children_after_sort_order" shows correct order, the DB is correct. Check if API applies this.',
], JSON_PRETTY_PRINT);
