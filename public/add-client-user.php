<?php
/**
 * Add User to Client
 *
 * GET: /add-client-user.php?token=adduser2026 (shows form)
 * POST: Creates the user
 *
 * DELETE THIS FILE AFTER USE or keep for admin utility
 */

$SECRET_TOKEN = 'adduser2026';

if (!isset($_GET['token']) || $_GET['token'] !== $SECRET_TOKEN) {
    die('Access denied. Use ?token=adduser2026');
}

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
$app = require_once $basePath . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$message = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clientId = $_POST['client_id'] ?? null;
    $name = $_POST['name'] ?? null;
    $email = $_POST['email'] ?? null;
    $password = $_POST['password'] ?? null;
    $role = $_POST['role'] ?? 'admin';

    if ($clientId && $name && $email && $password) {
        // Check if email already exists
        $existing = \App\Models\User::where('email', $email)->first();
        if ($existing) {
            $error = "User with email {$email} already exists!";
        } else {
            $client = \App\Models\Client::find($clientId);
            if ($client) {
                $user = \App\Models\User::create([
                    'client_id' => $clientId,
                    'name' => $name,
                    'email' => $email,
                    'password' => \Illuminate\Support\Facades\Hash::make($password),
                    'role' => $role,
                    'status' => 'active',
                ]);
                // Set email_verified_at separately (not in $fillable)
                $user->email_verified_at = now();
                $user->save();
                $message = "User created successfully! Email: {$email}, Password: {$password}";
            } else {
                $error = "Client ID {$clientId} not found!";
            }
        }
    } else {
        $error = "All fields are required!";
    }
}

// Get clients for dropdown
$clients = \App\Models\Client::select('id', 'company_name', 'domain')->orderBy('company_name')->get();

?>
<!DOCTYPE html>
<html>
<head>
    <title>Add Client User</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">Add User to Client</h5>
                </div>
                <div class="card-body">
                    <?php if ($message): ?>
                        <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
                    <?php endif; ?>
                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-3">
                            <label class="form-label">Client (Website)</label>
                            <select name="client_id" class="form-select" required>
                                <option value="">-- Select Client --</option>
                                <?php foreach ($clients as $client): ?>
                                    <option value="<?= $client->id ?>"><?= htmlspecialchars($client->company_name) ?> (<?= $client->domain ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Password</label>
                            <input type="text" name="password" class="form-control" required value="<?= bin2hex(random_bytes(4)) ?>">
                            <small class="text-muted">Auto-generated. Copy this before submitting!</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Role</label>
                            <select name="role" class="form-select">
                                <option value="admin">Admin (full access)</option>
                                <option value="user">User (limited access)</option>
                            </select>
                        </div>
                        <button type="submit" class="btn btn-primary">Create User</button>
                        <a href="/admin/clients" class="btn btn-outline-secondary">Back to Admin</a>
                    </form>
                </div>
            </div>
            <p class="text-center text-muted mt-3 small">Delete this file when not needed</p>
        </div>
    </div>
</div>
</body>
</html>
