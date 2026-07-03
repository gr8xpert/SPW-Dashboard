<?php
/**
 * Debug: Check analytics CSV contents
 * Delete after use!
 */

$SECRET_TOKEN = 'debug123';
if (($_GET['token'] ?? '') !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=debug123');
}

// Path to analytics data on smartpropertywidget.com server
// The analytics-track.php stores data at: __DIR__ . '/../data/analytics'
// Which is relative to the spw/php folder
$analyticsDir = __DIR__ . '/../spw/data/analytics';

// Also try alternative paths
$altPaths = [
    __DIR__ . '/../spw/data/analytics',
    __DIR__ . '/../../spw/data/analytics',
    '/home/smartpropertywidget/public_html/spw/data/analytics',
    dirname(__DIR__) . '/spw/data/analytics',
];

echo "<pre>";
echo "=== Analytics CSV Debug ===\n\n";

echo "Checking paths:\n";
foreach ($altPaths as $path) {
    $exists = is_dir($path) ? 'EXISTS' : 'not found';
    echo "  $path - $exists\n";
    if (is_dir($path)) {
        $analyticsDir = $path;
    }
}
echo "\n";

echo "<pre>";
echo "=== Analytics CSV Debug ===\n\n";

// List all CSV files
echo "CSV files in $analyticsDir:\n";
$files = glob($analyticsDir . '/*.csv');
foreach ($files as $file) {
    $size = filesize($file);
    $modified = date('Y-m-d H:i:s', filemtime($file));
    echo "  " . basename($file) . " - {$size} bytes - modified: {$modified}\n";
}

echo "\n";

// Get domain from query or use first file
$domain = $_GET['domain'] ?? null;
if ($domain) {
    $csvFile = $analyticsDir . '/' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $domain) . '.csv';
} else {
    $csvFile = $files[0] ?? null;
}

if (!$csvFile || !file_exists($csvFile)) {
    echo "No CSV file found.\n";
    exit;
}

echo "Reading: " . basename($csvFile) . "\n\n";

// Read last 20 events
$lines = file($csvFile);
$header = str_getcsv(array_shift($lines));
$lastEvents = array_slice($lines, -20);

echo "Last 20 events:\n";
echo str_repeat('-', 120) . "\n";

foreach ($lastEvents as $line) {
    $row = str_getcsv($line);
    if (count($row) < 5) continue;

    $timestamp = $row[0] ?? '';
    $category = $row[2] ?? '';
    $action = $row[3] ?? '';
    $propertyRef = $row[5] ?? '';
    $location = $row[6] ?? '';
    $propertyType = $row[8] ?? '';
    $filterData = $row[10] ?? '{}';

    // Parse filter_data for resource_type
    $data = json_decode($filterData, true) ?: [];
    $resourceType = $data['resource_type'] ?? '';

    $time = date('H:i:s', strtotime($timestamp));

    printf(
        "%s | %-10s | %-15s | Ref: %-12s | Loc: %-15s | Type: %-10s | Resource: %s\n",
        $time,
        $category,
        $action,
        $propertyRef ?: '-',
        $location ?: '-',
        $propertyType ?: '-',
        $resourceType ?: '-'
    );
}

echo "\n=== Check browser console for [RealtySoft] logs ===\n";
echo "=== Delete this file after debugging! ===\n";
echo "</pre>";
