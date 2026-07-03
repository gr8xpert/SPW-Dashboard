<?php
/**
 * Fix users created by admin that don't have email_verified_at set
 * Run once and delete: /fix-unverified-users.php?token=fix2026
 */

$SECRET_TOKEN = 'fix2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=fix2026');
}

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

header('Content-Type: text/plain');

// Find all users without email_verified_at
$users = \App\Models\User::whereNull('email_verified_at')->get();

echo "Found " . $users->count() . " unverified users:\n\n";

foreach ($users as $user) {
    echo "- {$user->email} (ID: {$user->id}, Role: {$user->role})\n";
}

if (isset($_GET['fix'])) {
    echo "\n--- FIXING ---\n\n";

    foreach ($users as $user) {
        $user->email_verified_at = now();
        $user->save();
        echo "✓ Verified: {$user->email}\n";
    }

    echo "\nDone! All users are now verified.\n";
    echo "DELETE THIS FILE after use!\n";
} else {
    echo "\n--- To fix, add &fix=1 to the URL ---\n";
}
