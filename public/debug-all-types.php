<?php
/**
 * Debug ALL Property Types with Parent Info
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

// Group by parent
$roots = [];
$children = [];

foreach ($items as $item) {
    $id = (string) $item['id'];
    $parentId = $item['parent_id'];
    $pref = $prefs->get($id);

    $info = [
        'id' => $id,
        'name' => $item['name'],
        'parent_id' => $parentId,
        'parent_id_type' => gettype($parentId),
        'is_root' => ($parentId === false || $parentId === null || $parentId === 0),
        'sort_order' => $pref ? $pref->sort_order : 'NO_PREF',
    ];

    if ($parentId === false || $parentId === null || $parentId === 0) {
        $roots[] = $info;
    } else {
        $children[$parentId][] = $info;
    }
}

// Sort roots by sort_order
usort($roots, function($a, $b) {
    $orderA = is_numeric($a['sort_order']) ? $a['sort_order'] : 9999;
    $orderB = is_numeric($b['sort_order']) ? $b['sort_order'] : 9999;
    return $orderA <=> $orderB;
});

echo json_encode([
    'total_items' => count($items),
    'root_count' => count($roots),
    'roots_sorted_by_preference' => $roots,
    'children_by_parent' => $children,
], JSON_PRETTY_PRINT);
