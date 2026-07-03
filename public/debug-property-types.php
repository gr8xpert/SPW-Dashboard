<?php
/**
 * Debug script to test property types API with language parameter.
 * Usage: /debug-property-types.php?domain=example.com&lang=es_ES
 */

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->bootstrap();

use App\Services\WidgetSubscriptionService;
use Illuminate\Support\Facades\Http;

header('Content-Type: text/plain');

$domain = $_GET['domain'] ?? 'test.com';
$lang = $_GET['lang'] ?? 'es_ES';

echo "=== DEBUG PROPERTY TYPES WITH LANGUAGE ===\n\n";
echo "Domain: $domain\n";
echo "Language: $lang\n\n";

// Find client
$subscriptionService = app(WidgetSubscriptionService::class);
$client = $subscriptionService->findClientByDomain($domain);

if (!$client) {
    echo "ERROR: Client not found for domain: $domain\n";
    exit;
}

echo "Client found: {$client->name} (ID: {$client->id})\n";
echo "API URL: {$client->api_url}\n";
echo "Has Resales: " . ($client->resales_client_id ? 'Yes' : 'No') . "\n\n";

// Build API request
$apiUrl = null;
$headers = ['Accept' => 'application/json'];
$queryParam = '';

if ($client->resales_client_id && $client->resales_api_key) {
    $apiUrl = 'https://api.smartpropertywidget.com';
    $queryParam = '?_domain=' . urlencode($client->domain) . '&_lang=' . urlencode($lang);
} elseif ($client->api_url && $client->api_key) {
    $apiUrl = rtrim($client->api_url, '/');
    $headers['access_token'] = $client->api_key;
    $queryParam = '?lang=' . urlencode($lang);
}

$endpoint = '/v1/property_types';
$url = $apiUrl . $endpoint . $queryParam;

echo "API Request URL: $url\n\n";

try {
    $response = Http::withoutVerifying()
        ->timeout(15)
        ->withHeaders($headers)
        ->get($url);

    echo "HTTP Status: " . $response->status() . "\n\n";

    if ($response->successful()) {
        $data = $response->json();

        if (isset($data['data']) && is_array($data['data'])) {
            $types = $data['data'];
        } elseif (is_array($data) && !empty($data) && isset($data[0])) {
            $types = $data;
        } else {
            $types = [];
        }

        echo "=== PROPERTY TYPES (" . count($types) . ") ===\n";
        foreach (array_slice($types, 0, 10) as $type) {
            echo "- ID: {$type['id']}, Name: {$type['name']}\n";
        }

        if (count($types) > 10) {
            echo "... and " . (count($types) - 10) . " more\n";
        }
    } else {
        echo "API Error: " . $response->body() . "\n";
    }
} catch (\Exception $e) {
    echo "Exception: " . $e->getMessage() . "\n";
}
