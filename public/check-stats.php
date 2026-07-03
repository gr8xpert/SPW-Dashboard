<?php
/**
 * Check Stats File Content
 * Access: /check-stats.php?token=check2026&domain=witos327.sg-host.com
 * DELETE THIS FILE AFTER USE!
 */

if (($_GET['token'] ?? '') !== 'check2026') {
    die('Access denied. Use ?token=check2026');
}

header('Content-Type: text/plain');

$domain = $_GET['domain'] ?? 'witos327.sg-host.com';
$month = date('Y-m');

echo "=== Check Stats for $domain ===\n\n";

// Path to analytics data
$dataDir = '/var/www/vhosts/smartpropertywidget.com/httpdocs/spw/data/analytics';
$statsFile = $dataDir . '/stats_' . $domain . '_' . $month . '.json';

echo "Stats file: $statsFile\n";
echo "Exists: " . (file_exists($statsFile) ? 'YES' : 'NO') . "\n\n";

if (file_exists($statsFile)) {
    echo "=== Raw File Content ===\n";
    $content = file_get_contents($statsFile);
    echo $content . "\n\n";

    echo "=== Parsed Stats ===\n";
    $data = json_decode($content, true);
    if ($data) {
        foreach ($data as $date => $stats) {
            echo "$date:\n";
            foreach ($stats as $key => $value) {
                if (is_array($value)) {
                    echo "  $key: " . json_encode($value) . "\n";
                } else {
                    echo "  $key: $value\n";
                }
            }
        }
    }
} else {
    echo "Stats file does not exist!\n";

    // Check what files DO exist
    echo "\n=== Available stats files ===\n";
    foreach (glob($dataDir . '/stats_*.json') as $file) {
        echo basename($file) . "\n";
    }
}

echo "\n=== Check CSV for recent PDF events ===\n";
$csvFile = $dataDir . '/' . $domain . '.csv';
if (file_exists($csvFile)) {
    $lines = file($csvFile);
    $pdfLines = [];
    foreach ($lines as $line) {
        if (stripos($line, 'resource') !== false || stripos($line, 'pdf') !== false) {
            $pdfLines[] = trim($line);
        }
    }
    if (empty($pdfLines)) {
        echo "No PDF/resource events found in CSV\n";
    } else {
        echo "Found " . count($pdfLines) . " PDF/resource events:\n";
        foreach (array_slice($pdfLines, -5) as $line) {
            echo $line . "\n";
        }
    }
} else {
    echo "CSV file not found\n";
}

echo "\n=== Done ===\n";
