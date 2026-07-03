<?php
/**
 * Debug Client Labels
 * Access: /debug-client-labels.php?token=debug2026
 */

$SECRET_TOKEN = 'debug2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=debug2026');
}

header('Content-Type: text/plain');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "=== Debug Client Labels ===\n\n";

// 1. Check default_labels table
echo "1. Checking default_labels table...\n";
try {
    $count = \App\Models\DefaultLabel::count();
    echo "   Total records: {$count}\n";

    // Group by language
    $byLang = \App\Models\DefaultLabel::selectRaw('language, COUNT(*) as cnt')
        ->groupBy('language')
        ->get();

    echo "   By language:\n";
    foreach ($byLang as $row) {
        echo "   - {$row->language}: {$row->cnt} labels\n";
    }

    // Show first 5 labels for en_US
    echo "\n   Sample en_US labels:\n";
    $samples = \App\Models\DefaultLabel::where('language', 'en_US')->limit(5)->get();
    foreach ($samples as $label) {
        echo "   - {$label->label_key} = {$label->label_value}\n";
    }
} catch (\Exception $e) {
    echo "   ERROR: " . $e->getMessage() . "\n";
}

// 2. Check client_label_overrides table
echo "\n2. Checking client_label_overrides table...\n";
try {
    $count = \App\Models\ClientLabelOverride::count();
    echo "   Total records: {$count}\n";
} catch (\Exception $e) {
    echo "   ERROR: " . $e->getMessage() . "\n";
}

// 3. Check first client
echo "\n3. Checking first client...\n";
$client = \App\Models\Client::first();
if ($client) {
    echo "   Client ID: {$client->id}\n";
    echo "   Company: {$client->company_name}\n";
    echo "   Default language: " . ($client->default_language ?? 'NULL') . "\n";

    // Test the LabelService
    echo "\n4. Testing LabelService for this client...\n";
    $labelService = new \App\Services\LabelService();
    $language = $client->default_language ?? 'en_US';

    $labels = $labelService->getLabelsWithMetadata($client->id, $language);
    echo "   Language: {$language}\n";
    echo "   Labels returned: " . count($labels) . "\n";

    if (count($labels) > 0) {
        echo "   First 3 labels:\n";
        $i = 0;
        foreach ($labels as $key => $data) {
            if ($i++ >= 3) break;
            echo "   - {$key} = {$data['current_value']} (overridden: " . ($data['is_overridden'] ? 'yes' : 'no') . ")\n";
        }
    }
} else {
    echo "   No clients found!\n";
}

// 5. Check if tables exist
echo "\n5. Checking database tables...\n";
$tables = ['default_labels', 'client_label_overrides'];
foreach ($tables as $table) {
    try {
        $exists = \Illuminate\Support\Facades\Schema::hasTable($table);
        echo "   - {$table}: " . ($exists ? 'EXISTS' : 'MISSING') . "\n";
    } catch (\Exception $e) {
        echo "   - {$table}: ERROR - " . $e->getMessage() . "\n";
    }
}

echo "\n=== Done ===\n";
