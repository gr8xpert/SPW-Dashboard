<?php
/**
 * Test Widget Labels Endpoint (simulates what widget calls)
 * Access: /test-widget-labels-endpoint.php?domain=liontrust.es
 */

header('Content-Type: text/plain');

$domain = $_GET['domain'] ?? 'liontrust.es';
$lang = $_GET['lang'] ?? 'en_US';

// Call the actual widget API endpoint
$url = "https://sm.smartpropertywidget.com/api/v1/widget/labels?domain=" . urlencode($domain) . "&lang=" . urlencode($lang);

echo "Calling: {$url}\n\n";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: {$httpCode}\n\n";

$data = json_decode($response, true);

if ($data) {
    echo "Total labels returned: " . count($data) . "\n\n";

    // Check specific labels
    $testKeys = ['search_listing_type', 'search_listing_type_all', 'search_location', 'search_button'];
    echo "Test labels:\n";
    foreach ($testKeys as $key) {
        $value = $data[$key] ?? '(not found)';
        echo "  - {$key} = {$value}\n";
    }
} else {
    echo "Response:\n";
    echo $response;
}
