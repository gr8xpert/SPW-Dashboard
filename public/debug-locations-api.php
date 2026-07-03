<?php
/**
 * Debug script to test location API for a specific client
 * Usage: debug-locations-api.php?token=YOUR_SECRET&client_id=X
 */

$SECRET_TOKEN = 'spw2026debug';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied');
}

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$kernel->handle($request = Illuminate\Http\Request::capture());

use App\Models\Client;
use Illuminate\Support\Facades\Http;

$clientId = $_GET['client_id'] ?? null;

if (!$clientId) {
    // List all clients
    echo "<h2>Available Clients:</h2>";
    $clients = Client::select('id', 'name', 'domain', 'api_url')->get();
    foreach ($clients as $c) {
        echo "<a href='?token={$SECRET_TOKEN}&client_id={$c->id}'>{$c->id}: {$c->name} ({$c->domain})</a><br>";
    }
    exit;
}

$client = Client::find($clientId);

if (!$client) {
    die("Client not found");
}

echo "<h2>Testing Location API for: {$client->name}</h2>";
echo "<pre>";

echo "Domain: {$client->domain}\n";
echo "API URL: {$client->api_url}\n";
echo "API Key: " . substr($client->api_key ?? '', 0, 20) . "...\n";
echo "Resales Client ID: {$client->resales_client_id}\n";
echo "\n--- Starting API Test ---\n\n";

$apiUrl = null;
$headers = ['Accept' => 'application/json'];
$queryParam = '';

if ($client->resales_client_id && $client->resales_api_key) {
    $apiUrl = 'https://api.smartpropertywidget.com';
    $queryParam = '?_domain=' . urlencode($client->domain);
    echo "Using Resales API\n";
} elseif ($client->api_url && $client->api_key) {
    $apiUrl = rtrim($client->api_url, '/');
    $headers['access_token'] = $client->api_key;
    $queryParam = '';
    echo "Using CRM API\n";
} else {
    die("No API credentials configured!");
}

$endpoints = ['/v2/location', '/v1/location'];

foreach ($endpoints as $endpoint) {
    $url = $apiUrl . $endpoint . $queryParam;
    echo "\n--- Testing: {$url} ---\n";

    $startTime = microtime(true);

    try {
        echo "Sending request (timeout: 60s)...\n";

        $response = Http::withoutVerifying()
            ->connectTimeout(10)
            ->timeout(60)
            ->withHeaders($headers)
            ->get($url);

        $elapsed = round(microtime(true) - $startTime, 2);

        echo "Response received in {$elapsed} seconds\n";
        echo "HTTP Status: {$response->status()}\n";

        if ($response->successful()) {
            $json = $response->json();

            if (isset($json['data']) && is_array($json['data'])) {
                $count = count($json['data']);
                echo "SUCCESS! Found {$count} locations in 'data' array\n";
                echo "First 3 locations:\n";
                echo json_encode(array_slice($json['data'], 0, 3), JSON_PRETTY_PRINT);
            } elseif (is_array($json) && !empty($json) && isset($json[0])) {
                $count = count($json);
                echo "SUCCESS! Found {$count} locations in root array\n";
                echo "First 3 locations:\n";
                echo json_encode(array_slice($json, 0, 3), JSON_PRETTY_PRINT);
            } else {
                echo "WARNING: Unexpected response structure\n";
                echo json_encode($json, JSON_PRETTY_PRINT);
            }
            break; // Stop on first success
        } else {
            echo "FAILED: HTTP {$response->status()}\n";
            echo "Body: " . substr($response->body(), 0, 500) . "\n";
        }
    } catch (\Exception $e) {
        $elapsed = round(microtime(true) - $startTime, 2);
        echo "EXCEPTION after {$elapsed} seconds:\n";
        echo get_class($e) . ": " . $e->getMessage() . "\n";
    }
}

echo "\n--- Test Complete ---\n";
echo "</pre>";
