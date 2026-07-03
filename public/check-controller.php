<?php
/**
 * Check controller file on server
 * DELETE AFTER USE!
 */

if (($_GET['token'] ?? '') !== 'debug123') {
    die('Access denied');
}

echo "<pre>";
$controllerPath = dirname(__DIR__) . '/app/Http/Controllers/Client/WidgetDashboardController.php';

echo "Controller path: {$controllerPath}\n";
echo "Exists: " . (file_exists($controllerPath) ? 'YES' : 'NO') . "\n";
echo "Size: " . filesize($controllerPath) . " bytes\n";
echo "Modified: " . date('Y-m-d H:i:s', filemtime($controllerPath)) . "\n\n";

$content = file_get_contents($controllerPath);

// Check for key markers
echo "=== Key Markers ===\n";
echo "Has 'allProperties' variable: " . (strpos($content, '$allProperties') !== false ? 'YES' : 'NO') . "\n";
echo "Has 'debugInfo' variable: " . (strpos($content, '$debugInfo') !== false ? 'YES' : 'NO') . "\n";
echo "Passes 'allProperties' in compact: " . (strpos($content, "'allProperties'") !== false ? 'YES' : 'NO') . "\n";

echo "\n=== Lines 100-120 (early return) ===\n";
$lines = explode("\n", $content);
for ($i = 99; $i < min(120, count($lines)); $i++) {
    echo ($i + 1) . ": " . $lines[$i] . "\n";
}

echo "\n=== Lines 140-180 (main return) ===\n";
for ($i = 139; $i < min(185, count($lines)); $i++) {
    echo ($i + 1) . ": " . $lines[$i] . "\n";
}

echo "\n=== File hash (to compare versions) ===\n";
echo "MD5: " . md5($content) . "\n";

echo "\nDELETE THIS FILE AFTER USE!\n";
echo "</pre>";
