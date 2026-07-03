<?php
/**
 * Debug Italian Labels Issue
 * Access: /debug-italian-labels.php?token=debug2026&domain=marbellaluxrealestate.com
 */

$SECRET_TOKEN = 'debug2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=debug2026&domain=your-domain.com');
}

header('Content-Type: text/plain');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$domain = $_GET['domain'] ?? 'marbellaluxrealestate.com';

echo "=== Debug Italian Labels for: {$domain} ===\n\n";

// 1. Find client by domain
echo "1. Finding client by domain...\n";
$client = \App\Models\Client::where('domain', $domain)->first();

if (!$client) {
    // Try without www
    $client = \App\Models\Client::where('domain', 'www.' . $domain)->first();
}
if (!$client) {
    // Try with www stripped
    $domain = preg_replace('/^www\./', '', $domain);
    $client = \App\Models\Client::where('domain', $domain)->first();
}

if (!$client) {
    die("   ERROR: Client not found for domain: {$domain}\n");
}

echo "   Client ID: {$client->id}\n";
echo "   Company: {$client->company_name}\n";
echo "   Domain: {$client->domain}\n";
echo "   Default Language: " . ($client->default_language ?? 'NULL (defaults to en_US)') . "\n\n";

// 2. Check what Italian labels exist in defaults
echo "2. Checking default_labels for Italian...\n";
$itLabels = \App\Models\DefaultLabel::where('language', 'it_IT')->count();
echo "   it_IT labels: {$itLabels}\n";

$itShortLabels = \App\Models\DefaultLabel::where('language', 'it')->count();
echo "   it (short code) labels: {$itShortLabels}\n";

// Sample Italian defaults
echo "\n   Sample Italian default labels (it_IT):\n";
$samples = \App\Models\DefaultLabel::where('language', 'it_IT')
    ->whereIn('label_key', ['ibi_tax', 'detail_ibi_tax', 'available', 'search'])
    ->get();
foreach ($samples as $label) {
    echo "   - {$label->label_key} = \"{$label->label_value}\"\n";
}

// 3. Check client overrides for Italian
echo "\n3. Checking client_label_overrides for this client...\n";
$allOverrides = \App\Models\ClientLabelOverride::where('client_id', $client->id)->get();
echo "   Total overrides for this client: " . $allOverrides->count() . "\n";

// Group by language
$byLang = $allOverrides->groupBy('language');
echo "   By language:\n";
foreach ($byLang as $lang => $items) {
    echo "   - {$lang}: " . $items->count() . " overrides\n";
}

// Show Italian overrides specifically
echo "\n   Italian (it_IT) overrides:\n";
$itOverrides = \App\Models\ClientLabelOverride::where('client_id', $client->id)
    ->where('language', 'it_IT')
    ->get();

if ($itOverrides->isEmpty()) {
    echo "   NONE FOUND!\n";
} else {
    foreach ($itOverrides as $override) {
        echo "   - {$override->label_key} = \"{$override->label_value}\"\n";
    }
}

// Check for 'it' (short code) overrides
echo "\n   Italian (it - short code) overrides:\n";
$itShortOverrides = \App\Models\ClientLabelOverride::where('client_id', $client->id)
    ->where('language', 'it')
    ->get();

if ($itShortOverrides->isEmpty()) {
    echo "   NONE FOUND!\n";
} else {
    foreach ($itShortOverrides as $override) {
        echo "   - {$override->label_key} = \"{$override->label_value}\"\n";
    }
}

// 4. Test the LabelService merge
echo "\n4. Testing LabelService.getMergedLabels()...\n";
$labelService = new \App\Services\LabelService();

// Test with it_IT
$mergedItIT = $labelService->getMergedLabels($client->id, 'it_IT');
echo "   getMergedLabels(client_id, 'it_IT'):\n";
echo "   - ibi_tax = \"" . ($mergedItIT['ibi_tax'] ?? 'NOT FOUND') . "\"\n";
echo "   - detail_ibi_tax = \"" . ($mergedItIT['detail_ibi_tax'] ?? 'NOT FOUND') . "\"\n";

// Test with 'it' (short code)
$mergedIt = $labelService->getMergedLabels($client->id, 'it');
echo "\n   getMergedLabels(client_id, 'it'):\n";
echo "   - ibi_tax = \"" . ($mergedIt['ibi_tax'] ?? 'NOT FOUND') . "\"\n";
echo "   - detail_ibi_tax = \"" . ($mergedIt['detail_ibi_tax'] ?? 'NOT FOUND') . "\"\n";

// Test with 'it-IT' (hyphenated - common web format)
$mergedItHyphen = $labelService->getMergedLabels($client->id, 'it-IT');
echo "\n   getMergedLabels(client_id, 'it-IT') [hyphenated]:\n";
echo "   - ibi_tax = \"" . ($mergedItHyphen['ibi_tax'] ?? 'NOT FOUND') . "\"\n";
echo "   - detail_ibi_tax = \"" . ($mergedItHyphen['detail_ibi_tax'] ?? 'NOT FOUND') . "\"\n";

// 5. Simulate what the widget API would return
echo "\n5. Simulating widget API call...\n";
echo "   URL: /api/v1/widget/labels?domain={$domain}&lang=it_IT\n";

$subscriptionService = app(\App\Services\WidgetSubscriptionService::class);
$foundClient = $subscriptionService->findClientByDomain($domain);

if ($foundClient) {
    echo "   Client found via WidgetSubscriptionService: YES (ID: {$foundClient->id})\n";
    $labels = $labelService->getMergedLabels($foundClient->id, 'it_IT');
    echo "   Labels returned: " . count($labels) . "\n";
    echo "   ibi_tax value: \"" . ($labels['ibi_tax'] ?? 'NOT FOUND') . "\"\n";
} else {
    echo "   Client found via WidgetSubscriptionService: NO\n";
}

// 6. Check English overrides for comparison
echo "\n6. English (en_US) overrides for comparison...\n";
$enOverrides = \App\Models\ClientLabelOverride::where('client_id', $client->id)
    ->where('language', 'en_US')
    ->limit(5)
    ->get();

if ($enOverrides->isEmpty()) {
    echo "   No English overrides\n";
} else {
    foreach ($enOverrides as $override) {
        echo "   - {$override->label_key} = \"{$override->label_value}\"\n";
    }
}

echo "\n=== Debug Complete ===\n";
