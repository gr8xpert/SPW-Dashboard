<?php
/**
 * Force PHP to reload controller file
 * DELETE AFTER USE!
 */

if (($_GET['token'] ?? '') !== 'debug123') {
    die('Access denied');
}

echo "<pre>";
echo "=== Force PHP Reload ===\n\n";

$controllerPath = dirname(__DIR__) . '/app/Http/Controllers/Client/WidgetDashboardController.php';

echo "Target: {$controllerPath}\n\n";

// Method 1: OPcache invalidate
echo "=== Method 1: OPcache ===\n";
if (function_exists('opcache_invalidate')) {
    $result = opcache_invalidate($controllerPath, true);
    echo "opcache_invalidate: " . ($result ? 'SUCCESS' : 'FAILED or not cached') . "\n";
} else {
    echo "opcache_invalidate: NOT AVAILABLE\n";
}

if (function_exists('opcache_reset')) {
    $result = opcache_reset();
    echo "opcache_reset: " . ($result ? 'SUCCESS' : 'FAILED') . "\n";
} else {
    echo "opcache_reset: NOT AVAILABLE\n";
}

if (function_exists('opcache_get_status')) {
    $status = @opcache_get_status(false);
    if ($status) {
        echo "OPcache enabled: " . ($status['opcache_enabled'] ? 'YES' : 'NO') . "\n";
        echo "Cached scripts: " . ($status['opcache_statistics']['num_cached_scripts'] ?? 'N/A') . "\n";
    } else {
        echo "OPcache status: NOT AVAILABLE\n";
    }
}

// Method 2: Touch the file to update mtime
echo "\n=== Method 2: Touch file ===\n";
$oldMtime = filemtime($controllerPath);
clearstatcache(true, $controllerPath);
touch($controllerPath);
clearstatcache(true, $controllerPath);
$newMtime = filemtime($controllerPath);
echo "Old mtime: " . date('Y-m-d H:i:s', $oldMtime) . "\n";
echo "New mtime: " . date('Y-m-d H:i:s', $newMtime) . "\n";
echo "Touch: " . ($newMtime > $oldMtime ? 'SUCCESS' : 'SAME') . "\n";

// Method 3: Clear Laravel compiled files
echo "\n=== Method 3: Laravel cache ===\n";
$basePath = dirname(__DIR__);

// Delete compiled views
$viewsPath = $basePath . '/storage/framework/views';
$count = 0;
foreach (glob($viewsPath . '/*.php') as $file) {
    unlink($file);
    $count++;
}
echo "Deleted compiled views: {$count}\n";

// Delete bootstrap cache
$bootstrapCache = $basePath . '/bootstrap/cache';
foreach (['config.php', 'routes-v7.php', 'services.php', 'packages.php'] as $cacheFile) {
    $path = $bootstrapCache . '/' . $cacheFile;
    if (file_exists($path)) {
        unlink($path);
        echo "Deleted: {$cacheFile}\n";
    }
}

// Method 4: Invalidate all PHP files in the controller directory
echo "\n=== Method 4: Invalidate all controllers ===\n";
$controllersDir = dirname($controllerPath);
$invalidated = 0;
foreach (glob($controllersDir . '/*.php') as $file) {
    if (function_exists('opcache_invalidate')) {
        opcache_invalidate($file, true);
        $invalidated++;
    }
}
echo "Invalidated {$invalidated} controller files\n";

// Method 5: Check realpath cache
echo "\n=== Method 5: Realpath cache ===\n";
clearstatcache(true);
echo "clearstatcache: DONE\n";
if (function_exists('realpath_cache_size')) {
    echo "Realpath cache size: " . realpath_cache_size() . " bytes\n";
}

echo "\n=== NOW REFRESH THE ANALYTICS PAGE ===\n";
echo "Use Ctrl+Shift+R for hard refresh\n";
echo "\nDELETE THIS FILE AFTER USE!\n";
echo "</pre>";
