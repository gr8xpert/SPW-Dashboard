<?php
/**
 * Manually verify user email
 * Access: /verify-user-email.php?token=verify2026&email=user@example.com
 * DELETE THIS FILE AFTER USE
 */

$SECRET_TOKEN = 'verify2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=verify2026&email=user@example.com');
}

$email = $_GET['email'] ?? null;

if (!$email) {
    die('Please provide email parameter: ?token=verify2026&email=user@example.com');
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

echo "User found: {$user->name} ({$user->email})\n";
echo "Current email_verified_at: " . ($user->email_verified_at ?? 'NULL') . "\n\n";

if ($user->email_verified_at) {
    echo "Email already verified!\n";
} else {
    $user->email_verified_at = now();
    $user->save();
    echo "Email verified successfully!\n";
}

echo "\nNow you can login or impersonate this user.\n";
echo "\n** DELETE THIS FILE AFTER USE **\n";
