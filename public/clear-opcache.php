<?php
// DELETE THIS FILE after use!
$token = $_GET['token'] ?? '';
if ($token !== 'spwdebug2026') {
    http_response_code(403);
    echo 'Forbidden';
    exit;
}

if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "OPcache cleared successfully.\n";
} else {
    echo "OPcache not enabled.\n";
}

if (function_exists('apcu_clear_cache')) {
    apcu_clear_cache();
    echo "APCu cache cleared.\n";
}

// Also clear Laravel compiled/cached files
$basePath = __DIR__ . '/..';
$cacheFiles = glob($basePath . '/bootstrap/cache/*.php');
foreach ($cacheFiles as $file) {
    if (basename($file) !== '.gitignore') {
        @unlink($file);
        echo "Deleted: " . basename($file) . "\n";
    }
}

echo "\nDone. Now re-test the inquiry form.";
