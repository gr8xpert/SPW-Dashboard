<?php
/**
 * Find PDF Events Across All Domains
 * Access: /find-pdf-events.php?token=find2026
 * DELETE THIS FILE AFTER USE!
 */

if (($_GET['token'] ?? '') !== 'find2026') {
    die('Access denied. Use ?token=find2026');
}

header('Content-Type: text/plain');

echo "=== Find PDF Events Across All Domains ===\n\n";

$dataDir = '/var/www/vhosts/smartpropertywidget.com/httpdocs/spw/data/analytics';

// Search all CSV files for PDF/resource events
foreach (glob($dataDir . '/*.csv') as $csvFile) {
    $domain = basename($csvFile, '.csv');
    $lines = file($csvFile);
    $pdfLines = [];

    foreach ($lines as $lineNum => $line) {
        if (stripos($line, 'resource') !== false) {
            $pdfLines[] = "Line $lineNum: " . trim($line);
        }
    }

    if (!empty($pdfLines)) {
        echo "=== $domain ===\n";
        echo count($pdfLines) . " resource events found:\n";
        // Show last 10
        foreach (array_slice($pdfLines, -10) as $line) {
            echo $line . "\n";
        }
        echo "\n";
    }
}

echo "=== Check Debug Log for Recent Events ===\n";
$debugLog = $dataDir . '/../analytics-debug.log';
if (file_exists($debugLog)) {
    $lines = file($debugLog);
    // Find lines with 'resource' or 'pdf'
    $relevant = [];
    foreach ($lines as $line) {
        if (stripos($line, 'resource') !== false || stripos($line, 'pdf') !== false) {
            $relevant[] = trim($line);
        }
    }
    echo "Found " . count($relevant) . " relevant log entries:\n";
    foreach (array_slice($relevant, -20) as $line) {
        echo $line . "\n";
    }
} else {
    echo "Debug log not found\n";
}

echo "\n=== Done ===\n";
