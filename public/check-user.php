<?php
/**
 * Check and fix user client association
 * Access: /check-user.php?token=verify2026&email=user@example.com
 * To fix: /check-user.php?token=verify2026&email=user@example.com&client_id=1
 */

$SECRET_TOKEN = 'verify2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied');
}

$email = $_GET['email'] ?? null;
$clientId = $_GET['client_id'] ?? null;

if (!$email) {
    die('Please provide email: ?token=verify2026&email=user@example.com');
}

header('Content-Type: text/plain');

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$user = \App\Models\User::where('email', $email)->first();

if (!$user) {
    echo "User not found: {$email}\n";
    exit;
}

echo "=== User Info ===\n";
echo "ID: {$user->id}\n";
echo "Name: {$user->name}\n";
echo "Email: {$user->email}\n";
echo "Role: {$user->role}\n";
echo "Client ID: " . ($user->client_id ?? 'NULL') . "\n";
echo "Email Verified: " . ($user->email_verified_at ? 'Yes' : 'No') . "\n";
echo "Status: " . ($user->status ?? 'active') . "\n";

if ($user->client_id) {
    $client = \App\Models\Client::find($user->client_id);
    if ($client) {
        echo "\n=== Associated Client ===\n";
        echo "Client ID: {$client->id}\n";
        echo "Company: {$client->company_name}\n";
        echo "Domain: {$client->domain}\n";
        echo "Status: {$client->status}\n";
    }
}

// Fix client_id if provided
if ($clientId) {
    $client = \App\Models\Client::find($clientId);
    if ($client) {
        $user->client_id = $clientId;
        $user->save();
        echo "\n=== FIXED ===\n";
        echo "User now associated with client: {$client->company_name} (ID: {$clientId})\n";
    } else {
        echo "\n=== ERROR ===\n";
        echo "Client ID {$clientId} not found!\n";
    }
}

// List available clients
echo "\n=== Available Clients ===\n";
$clients = \App\Models\Client::select('id', 'company_name', 'domain')->limit(10)->get();
foreach ($clients as $c) {
    echo "ID: {$c->id} - {$c->company_name} ({$c->domain})\n";
}

echo "\nTo fix: ?token=verify2026&email={$email}&client_id=X\n";
echo "\n** DELETE THIS FILE AFTER USE **\n";
