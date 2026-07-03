<?php
/**
 * Debug: Check analytics API response
 * Delete after use!
 */

require __DIR__ . '/../vendor/autoload.php';
$app = require_once __DIR__ . '/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$SECRET_TOKEN = 'debug123';
if (($_GET['token'] ?? '') !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=debug123');
}

echo "<pre>";
echo "=== Analytics API Debug ===\n\n";

// Get client domain
$client = \App\Models\Client::first();
echo "Client: {$client->company_name}\n";
echo "Domain: {$client->domain}\n\n";

// Get analytics URL
$baseUrl = config('smartmailer.widget_analytics_url');
echo "Analytics API URL: {$baseUrl}\n\n";

// Test the properties endpoint directly
$url = $baseUrl . '?action=properties&client_id=' . urlencode($client->domain) . '&period=week';
echo "Fetching: {$url}\n\n";

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_SSL_VERIFYPEER => false,
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "HTTP Code: {$httpCode}\n";
if ($error) {
    echo "cURL Error: {$error}\n";
}

echo "\nRaw Response (first 2000 chars):\n";
echo substr($response, 0, 2000) . "\n\n";

// Parse and show properties
$data = json_decode($response, true);
if ($data && isset($data['properties'])) {
    echo "=== Top 10 Properties ===\n";
    foreach (array_slice($data['properties'], 0, 10) as $prop) {
        $ref = $prop['property_ref'] ?? '-';
        $loc = $prop['location'] ?? 'EMPTY';
        $type = $prop['property_type'] ?? 'EMPTY';
        $views = $prop['views'] ?? 0;
        $pdfs = $prop['pdf_downloads'] ?? 0;
        echo "Ref: {$ref} | Location: {$loc} | Type: {$type} | Views: {$views} | PDFs: {$pdfs}\n";
    }

    // Search for specific property
    $searchRef = $_GET['search'] ?? 'SP0531';
    echo "\n=== Searching for: {$searchRef} ===\n";
    $found = false;
    foreach ($data['properties'] as $prop) {
        if (stripos($prop['property_ref'] ?? '', $searchRef) !== false) {
            echo "FOUND: " . json_encode($prop, JSON_PRETTY_PRINT) . "\n";
            $found = true;
        }
    }
    if (!$found) echo "Not found in properties list (may need more events)\n";
}

echo "\n=== Delete this file after debugging! ===\n";
echo "</pre>";
