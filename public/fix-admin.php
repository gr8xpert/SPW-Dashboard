<?php
/**
 * Emergency Admin Fix
 * Access: /fix-admin.php?token=emergency2026
 */

$SECRET_TOKEN = 'emergency2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=emergency2026');
}

header('Content-Type: text/plain');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

echo "=== Emergency Admin Fix ===\n\n";

// Clear any impersonation sessions
echo "Step 1: Clear all sessions...\n";
try {
    \Illuminate\Support\Facades\DB::table('sessions')->truncate();
    echo "  Sessions cleared.\n\n";
} catch (\Exception $e) {
    echo "  Could not clear sessions (table may not exist): " . $e->getMessage() . "\n\n";
}

// List all users
echo "Step 2: List all users...\n";
$users = \App\Models\User::withoutGlobalScopes()->get();
foreach ($users as $user) {
    echo "  ID: {$user->id} | {$user->email} | Role: {$user->role} | Client ID: " . ($user->client_id ?? 'NULL') . " | Verified: " . ($user->email_verified_at ? 'Yes' : 'No') . "\n";
}

echo "\n";

// Find super admin
$superAdmin = \App\Models\User::withoutGlobalScopes()->where('role', 'super_admin')->first();

if (!$superAdmin) {
    echo "Step 3: No super_admin found! Looking for any admin...\n";
    $superAdmin = \App\Models\User::withoutGlobalScopes()->whereIn('role', ['admin', 'webmaster'])->first();
}

if ($superAdmin) {
    echo "Step 3: Found admin user: {$superAdmin->email} (Role: {$superAdmin->role})\n";

    // Fix the admin user
    $superAdmin->role = 'super_admin';
    $superAdmin->email_verified_at = $superAdmin->email_verified_at ?? now();
    $superAdmin->status = 'active';
    $superAdmin->save();

    echo "  Fixed: Role set to super_admin, email verified, status active.\n\n";
} else {
    echo "Step 3: No admin user found at all!\n\n";
}

// Show first client
$client = \App\Models\Client::first();
if ($client) {
    echo "Step 4: First client found: {$client->company_name} (ID: {$client->id})\n";

    // Make sure super admin has this client
    if ($superAdmin && !$superAdmin->client_id) {
        $superAdmin->client_id = $client->id;
        $superAdmin->save();
        echo "  Associated super_admin with client ID: {$client->id}\n";
    }
}

echo "\n=== Done ===\n";
echo "Now try logging in again at: /login\n";
echo "\n** DELETE THIS FILE AFTER USE **\n";
